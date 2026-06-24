<?php
/**
 * Clinica_Financeiro_Service — entradas, saídas e agregações.
 *
 * Igual à decisão dos pacotes: dados que se somam e se filtram por período
 * vivem em TABELA própria (wp_clinica_financeiro), não em post_meta. Isso
 * deixa o painel (recebido/despesas/resultado por mês) rápido e correto.
 *
 * Cada linha é um lançamento: tipo 'receita' ou 'despesa'.
 *  - Pagamento de pacote   -> receita, categoria 'pacote', com pacote_id/cliente_id
 *  - Receita avulsa        -> receita, categoria livre
 *  - Despesa               -> despesa, categoria (aluguel, produtos, comissão, ...)
 *
 * "A receber" de um pacote = valor do pacote − receitas já lançadas para ele.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Clinica_Financeiro_Service {

	const CATEGORIAS_DESPESA = array(
		'aluguel'   => 'Aluguel',
		'produtos'  => 'Produtos / insumos',
		'salario'   => 'Salário',
		'comissao'  => 'Comissão',
		'marketing' => 'Marketing',
		'impostos'  => 'Impostos / taxas',
		'equipamento' => 'Equipamento',
		'outros'    => 'Outros',
	);

	const FORMAS = array(
		'dinheiro' => 'Dinheiro',
		'pix'      => 'Pix',
		'debito'   => 'Cartão de débito',
		'credito'  => 'Cartão de crédito',
		'boleto'   => 'Boleto',
		'transferencia' => 'Transferência',
		'outro'    => 'Outro',
	);

	private static function tabela() {
		global $wpdb;
		return $wpdb->prefix . CLINICA_MVP_TABELA_FIN;
	}

	/** Converte "1.234,56" ou "1234.56" em float. */
	public static function parse_valor( $bruto ) {
		$s = trim( (string) $bruto );
		if ( '' === $s ) {
			return 0.0;
		}
		$s = preg_replace( '/[^\d,.\-]/', '', $s );
		// Se tem vírgula, assume formato BR (ponto = milhar, vírgula = decimal).
		if ( strpos( $s, ',' ) !== false ) {
			$s = str_replace( '.', '', $s );
			$s = str_replace( ',', '.', $s );
		}
		return round( (float) $s, 2 );
	}

	public static function formata_brl( $valor ) {
		return 'R$ ' . number_format( (float) $valor, 2, ',', '.' );
	}

	/* ----------------------------- Escrita ------------------------------- */

	public static function registrar( $args ) {
		global $wpdb;
		$dados = wp_parse_args( $args, array(
			'tipo'           => 'receita',
			'categoria'      => 'outros',
			'valor'          => 0,
			'data'           => current_time( 'Y-m-d' ),
			'forma'          => '',
			'cliente_id'     => null,
			'pacote_id'      => null,
			'agendamento_id' => null,
			'observacao'     => '',
		) );

		if ( ! in_array( $dados['tipo'], array( 'receita', 'despesa' ), true ) ) {
			return 0;
		}
		$valor = (float) $dados['valor'];
		if ( $valor <= 0 ) {
			return 0;
		}

		$wpdb->insert( self::tabela(), array(
			'tipo'           => $dados['tipo'],
			'categoria'      => substr( sanitize_key( $dados['categoria'] ), 0, 40 ),
			'valor'          => $valor,
			'data'           => $dados['data'],
			'forma'          => substr( sanitize_text_field( $dados['forma'] ), 0, 30 ),
			'cliente_id'     => $dados['cliente_id'] ?: null,
			'pacote_id'      => $dados['pacote_id'] ?: null,
			'agendamento_id' => $dados['agendamento_id'] ?: null,
			'observacao'     => sanitize_textarea_field( $dados['observacao'] ),
			'created_at'     => current_time( 'mysql' ),
		), array( '%s','%s','%f','%s','%s','%d','%d','%d','%s','%s' ) );

		return $wpdb->insert_id;
	}

	public static function excluir( $id ) {
		global $wpdb;
		return $wpdb->delete( self::tabela(), array( 'id' => (int) $id ), array( '%d' ) );
	}

	/* ----------------------------- Leitura ------------------------------- */

	public static function recebido_pacote( $pacote_id ) {
		global $wpdb;
		$t = self::tabela();
		return (float) $wpdb->get_var( $wpdb->prepare(
			"SELECT COALESCE(SUM(valor),0) FROM {$t}
			 WHERE pacote_id = %d AND tipo = 'receita'",
			$pacote_id
		) );
	}

	public static function a_receber_pacote( $pacote_id ) {
		$valor    = (float) get_post_meta( $pacote_id, '_valor', true );
		$recebido = self::recebido_pacote( $pacote_id );
		$saldo    = $valor - $recebido;
		return $saldo > 0 ? $saldo : 0.0;
	}

	public static function pagamentos_pacote( $pacote_id ) {
		global $wpdb;
		$t = self::tabela();
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$t} WHERE pacote_id = %d AND tipo = 'receita' ORDER BY data ASC, id ASC",
			$pacote_id
		) );
	}

	/** Total a receber somando todos os pacotes (ponto no tempo, não período). */
	public static function a_receber_total() {
		$d = self::a_receber_total_detalhe();
		return $d['total'];
	}

	/** Total + quantos pacotes estão em aberto (para o painel explicar a origem). */
	public static function a_receber_total_detalhe() {
		$pacotes = get_posts( array(
			'post_type'      => 'clinica_pacote',
			'posts_per_page' => -1,
			'post_status'    => 'publish',
			'fields'         => 'ids',
		) );
		$total = 0.0;
		$qtd   = 0;
		foreach ( $pacotes as $pid ) {
			$ar = self::a_receber_pacote( $pid );
			if ( $ar > 0 ) {
				$total += $ar;
				$qtd++;
			}
		}
		return array( 'total' => $total, 'qtd' => $qtd );
	}

	/** Resumo do período [de, ate] (ambos ISO 'Y-m-d', inclusivos). */
	public static function resumo( $de, $ate ) {
		global $wpdb;
		$t = self::tabela();
		$receita = (float) $wpdb->get_var( $wpdb->prepare(
			"SELECT COALESCE(SUM(valor),0) FROM {$t} WHERE tipo='receita' AND data BETWEEN %s AND %s",
			$de, $ate
		) );
		$despesa = (float) $wpdb->get_var( $wpdb->prepare(
			"SELECT COALESCE(SUM(valor),0) FROM {$t} WHERE tipo='despesa' AND data BETWEEN %s AND %s",
			$de, $ate
		) );
		$ar = self::a_receber_total_detalhe();
		return array(
			'recebido'      => $receita,
			'despesas'      => $despesa,
			'resultado'     => $receita - $despesa,
			'a_receber'     => $ar['total'],
			'a_receber_qtd' => $ar['qtd'],
		);
	}

	/** Menor e maior data de lançamento existentes (para o período padrão). */
	public static function intervalo_dados() {
		global $wpdb;
		$t   = self::tabela();
		$min = $wpdb->get_var( "SELECT MIN(data) FROM {$t}" );
		$max = $wpdb->get_var( "SELECT MAX(data) FROM {$t}" );
		return array( $min, $max );
	}

	public static function lancamentos( $de, $ate, $tipo = '', $categoria = '', $limit = 0, $offset = 0 ) {
		global $wpdb;
		$t   = self::tabela();
		$sql = "SELECT * FROM {$t} WHERE data BETWEEN %s AND %s";
		$par = array( $de, $ate );
		if ( in_array( $tipo, array( 'receita', 'despesa' ), true ) ) {
			$sql  .= ' AND tipo = %s';
			$par[] = $tipo;
		}
		if ( '' !== $categoria ) {
			$sql  .= ' AND categoria = %s';
			$par[] = $categoria;
		}
		$sql .= ' ORDER BY data DESC, id DESC';
		if ( $limit > 0 ) {
			$sql  .= ' LIMIT %d OFFSET %d';
			$par[] = (int) $limit;
			$par[] = (int) $offset;
		}
		return $wpdb->get_results( $wpdb->prepare( $sql, $par ) );
	}

	/** Conta os lançamentos do período (para a paginação). */
	public static function contar_lancamentos( $de, $ate, $tipo = '', $categoria = '' ) {
		global $wpdb;
		$t   = self::tabela();
		$sql = "SELECT COUNT(*) FROM {$t} WHERE data BETWEEN %s AND %s";
		$par = array( $de, $ate );
		if ( in_array( $tipo, array( 'receita', 'despesa' ), true ) ) {
			$sql  .= ' AND tipo = %s';
			$par[] = $tipo;
		}
		if ( '' !== $categoria ) {
			$sql  .= ' AND categoria = %s';
			$par[] = $categoria;
		}
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, $par ) );
	}

	/** Soma o valor dos lançamentos filtrados (para o subtotal). */
	public static function soma_lancamentos( $de, $ate, $tipo = '', $categoria = '' ) {
		global $wpdb;
		$t   = self::tabela();
		$sql = "SELECT COALESCE(SUM(valor),0) FROM {$t} WHERE data BETWEEN %s AND %s";
		$par = array( $de, $ate );
		if ( in_array( $tipo, array( 'receita', 'despesa' ), true ) ) {
			$sql  .= ' AND tipo = %s';
			$par[] = $tipo;
		}
		if ( '' !== $categoria ) {
			$sql  .= ' AND categoria = %s';
			$par[] = $categoria;
		}
		return (float) $wpdb->get_var( $wpdb->prepare( $sql, $par ) );
	}

	/** Categorias de receita (as de despesa estão em CATEGORIAS_DESPESA). */
	const CATEGORIAS_RECEITA = array(
		'pacote' => 'Pagamento de pacote',
		'avulso' => 'Receita avulsa',
	);

	public static function rotulo_categoria( $cat ) {
		if ( isset( self::CATEGORIAS_DESPESA[ $cat ] ) ) {
			return self::CATEGORIAS_DESPESA[ $cat ];
		}
		return self::CATEGORIAS_RECEITA[ $cat ] ?? ucfirst( $cat );
	}

	/** Despesas agrupadas por categoria no período. */
	public static function despesas_por_categoria( $de, $ate ) {
		global $wpdb;
		$t = self::tabela();
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT categoria, SUM(valor) AS total FROM {$t}
			 WHERE tipo='despesa' AND data BETWEEN %s AND %s
			 GROUP BY categoria ORDER BY total DESC",
			$de, $ate
		) );
	}
}
