<?php
/**
 * Clinica_Pacote_Service — a regra de negócio central do MVP.
 *
 * Princípios:
 *  - SALDO É DERIVADO. Nunca guardamos "consumidas". O saldo é
 *        total_sessoes - SUM(consumos) + SUM(estornos)
 *    calculado a partir da tabela de movimentações. Isso dá auditoria
 *    (sei qual agendamento consumiu qual sessão) e estorno corretos.
 *  - IDEMPOTÊNCIA. consumir() e estornar() podem ser chamados várias vezes
 *    para o mesmo agendamento sem efeito duplicado. Resolve o caso da
 *    recepcionista que clica "compareceu" → "faltou" → "compareceu".
 *  - NÃO BLOQUEIA. Sem pacote ativo, o atendimento vira "avulso" e é só
 *    registrado. Quem decide bloquear é a recepção, não o software.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Clinica_Pacote_Service {

	private static function tabela() {
		global $wpdb;
		return $wpdb->prefix . CLINICA_MVP_TABELA_MOV;
	}

	/* ---------------------------------------------------------------------
	 * Saldo
	 * ------------------------------------------------------------------- */

	/** Sessões consumidas líquidas (consumos - estornos) de um pacote. */
	public static function consumidas( $pacote_id ) {
		global $wpdb;
		$t = self::tabela();
		$valor = $wpdb->get_var( $wpdb->prepare(
			"SELECT COALESCE( SUM( CASE
					WHEN tipo = 'consumo' THEN quantidade
					WHEN tipo = 'estorno' THEN -quantidade
					ELSE 0 END ), 0 )
			 FROM {$t} WHERE pacote_id = %d",
			$pacote_id
		) );
		return (int) $valor;
	}

	public static function total( $pacote_id ) {
		return (int) get_post_meta( $pacote_id, '_total_sessoes', true );
	}

	/** Saldo restante = total - consumidas líquidas. */
	public static function saldo( $pacote_id ) {
		return self::total( $pacote_id ) - self::consumidas( $pacote_id );
	}

	/** Pacote está dentro da validade? (sem validade = sempre válido) */
	public static function dentro_validade( $pacote_id ) {
		$validade = get_post_meta( $pacote_id, '_validade', true );
		if ( empty( $validade ) ) {
			return true;
		}
		return $validade >= current_time( 'Y-m-d' );
	}

	/* ---------------------------------------------------------------------
	 * Seleção FIFO
	 * ------------------------------------------------------------------- */

	/**
	 * Pacotes do cliente para um procedimento que ainda têm saldo e estão
	 * dentro da validade, ordenados FIFO: vence primeiro → consome primeiro.
	 *
	 * @return WP_Post[]
	 */
	public static function pacotes_ativos( $cliente_id, $procedimento_id ) {
		if ( ! $cliente_id || ! $procedimento_id ) {
			return array();
		}

		$posts = get_posts( array(
			'post_type'      => 'clinica_pacote',
			'posts_per_page' => -1,
			'post_status'    => 'publish',
			'meta_query'     => array(
				array( 'key' => '_cliente_id', 'value' => $cliente_id ),
				array( 'key' => '_procedimento_id', 'value' => $procedimento_id ),
			),
		) );

		$ativos = array();
		foreach ( $posts as $p ) {
			if ( self::saldo( $p->ID ) <= 0 ) {
				continue;
			}
			if ( ! self::dentro_validade( $p->ID ) ) {
				continue;
			}
			$ativos[] = $p;
		}

		// FIFO por validade (vazio = futuro distante), desempate por criação.
		usort( $ativos, function ( $a, $b ) {
			$va = get_post_meta( $a->ID, '_validade', true ) ?: '9999-12-31';
			$vb = get_post_meta( $b->ID, '_validade', true ) ?: '9999-12-31';
			if ( $va === $vb ) {
				return strcmp( $a->post_date, $b->post_date );
			}
			return strcmp( $va, $vb );
		} );

		return $ativos;
	}

	/* ---------------------------------------------------------------------
	 * Consumo / Estorno (idempotentes)
	 * ------------------------------------------------------------------- */

	/** Há consumo líquido ativo para este agendamento? */
	private static function consumo_ativo_saldo( $agendamento_id ) {
		global $wpdb;
		$t = self::tabela();
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COALESCE( SUM( CASE
					WHEN tipo = 'consumo' THEN quantidade
					WHEN tipo = 'estorno' THEN -quantidade
					ELSE 0 END ), 0 )
			 FROM {$t} WHERE agendamento_id = %d",
			$agendamento_id
		) );
	}

	private static function registrar_mov( $pacote_id, $agendamento_id, $tipo, $qtd = 1, $obs = '' ) {
		global $wpdb;
		$wpdb->insert(
			self::tabela(),
			array(
				'pacote_id'      => $pacote_id,
				'agendamento_id' => $agendamento_id ?: null,
				'tipo'           => $tipo,
				'quantidade'     => $qtd,
				'data'           => current_time( 'mysql' ),
				'observacao'     => $obs,
			),
			array( '%d', '%d', '%s', '%d', '%s', '%s' )
		);
		return $wpdb->insert_id;
	}

	/**
	 * Consome 1 sessão para um agendamento. Idempotente: se este agendamento
	 * já tem consumo ativo, não faz nada.
	 *
	 * @return array status: ja_consumido | avulso | consumido
	 */
	public static function consumir( $agendamento_id ) {
		if ( self::consumo_ativo_saldo( $agendamento_id ) > 0 ) {
			return array( 'status' => 'ja_consumido' );
		}

		$cliente_id = (int) get_post_meta( $agendamento_id, '_cliente_id', true );
		$proc_id    = (int) get_post_meta( $agendamento_id, '_procedimento_id', true );

		$ativos = self::pacotes_ativos( $cliente_id, $proc_id );
		if ( empty( $ativos ) ) {
			// Sem pacote → avulso. NÃO bloqueia.
			return array( 'status' => 'avulso' );
		}

		$pacote = $ativos[0]; // FIFO
		self::registrar_mov( $pacote->ID, $agendamento_id, 'consumo', 1 );

		return array(
			'status'    => 'consumido',
			'pacote_id' => $pacote->ID,
			'saldo'     => self::saldo( $pacote->ID ),
		);
	}

	/**
	 * Estorna o consumo de um agendamento (quando deixa de ser "compareceu").
	 * Idempotente: se não há consumo ativo, não faz nada.
	 *
	 * @return array status: nada_a_estornar | estornado
	 */
	public static function estornar( $agendamento_id ) {
		if ( self::consumo_ativo_saldo( $agendamento_id ) <= 0 ) {
			return array( 'status' => 'nada_a_estornar' );
		}

		global $wpdb;
		$t         = self::tabela();
		$pacote_id = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT pacote_id FROM {$t}
			 WHERE agendamento_id = %d AND tipo = 'consumo'
			 ORDER BY id DESC LIMIT 1",
			$agendamento_id
		) );

		if ( ! $pacote_id ) {
			return array( 'status' => 'nada_a_estornar' );
		}

		self::registrar_mov( $pacote_id, $agendamento_id, 'estorno', 1, 'Estorno automático por mudança de status' );

		return array(
			'status'    => 'estornado',
			'pacote_id' => $pacote_id,
			'saldo'     => self::saldo( $pacote_id ),
		);
	}

	/**
	 * Aplica a regra de status: só "compareceu" consome; qualquer outro
	 * status garante que não há consumo (estorna se houver).
	 */
	public static function aplicar_status( $agendamento_id, $novo_status ) {
		if ( 'compareceu' === $novo_status ) {
			return self::consumir( $agendamento_id );
		}
		return self::estornar( $agendamento_id );
	}

	/* ---------------------------------------------------------------------
	 * Histórico de movimentações de um pacote (para auditoria/ficha).
	 * ------------------------------------------------------------------- */
	public static function movimentacoes( $pacote_id ) {
		global $wpdb;
		$t = self::tabela();
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$t} WHERE pacote_id = %d ORDER BY id ASC",
			$pacote_id
		) );
	}
}
