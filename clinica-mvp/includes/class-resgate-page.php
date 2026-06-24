<?php
/**
 * Lista de Resgate de pacotes — a "lista de ligação" da recepção.
 *  - Sessões a vencer: pacotes com saldo cuja validade está próxima.
 *  - Saldo parado: clientes com saldo que não agendam há um tempo.
 * Usa dados que já existem (saldo derivado, validade, telefone) e gera
 * um link de WhatsApp pronto para cada cliente.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Clinica_Resgate_Page {

	const DIAS_VENCER = 14;
	const DIAS_PARADO = 30;

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
	}

	public static function menu() {
		add_submenu_page(
			'edit.php?post_type=clinica_cliente',
			'Resgate de pacotes',
			'Resgate',
			'edit_posts',
			'clinica-resgate',
			array( __CLASS__, 'render' )
		);
	}

	/** Último agendamento (ISO) por cliente, numa query só (evita N+1). */
	private static function ultimos_agendamentos() {
		global $wpdb;
		$rows = $wpdb->get_results(
			"SELECT cli.meta_value AS cliente_id, MAX(dh.meta_value) AS ultima
			 FROM {$wpdb->posts} p
			 JOIN {$wpdb->postmeta} cli ON cli.post_id = p.ID AND cli.meta_key = '_cliente_id'
			 JOIN {$wpdb->postmeta} dh  ON dh.post_id  = p.ID AND dh.meta_key  = '_data_hora'
			 WHERE p.post_type = 'clinica_agend' AND p.post_status = 'publish'
			 GROUP BY cli.meta_value"
		);
		$map = array();
		foreach ( $rows as $r ) {
			$map[ (int) $r->cliente_id ] = $r->ultima;
		}
		return $map;
	}

	/** Pacotes com saldo > 0 e ainda dentro da validade. */
	private static function pacotes_com_saldo() {
		$ids = get_posts( array(
			'post_type'   => 'clinica_pacote',
			'post_status' => 'publish',
			'numberposts' => -1,
			'fields'      => 'ids',
		) );
		$svc  = 'Clinica_Pacote_Service';
		$list = array();
		foreach ( $ids as $pid ) {
			$saldo = $svc::saldo( $pid );
			if ( $saldo <= 0 || ! $svc::dentro_validade( $pid ) ) {
				continue;
			}
			$list[] = (object) array(
				'id'       => $pid,
				'cliente'  => (int) get_post_meta( $pid, '_cliente_id', true ),
				'proc'     => (int) get_post_meta( $pid, '_procedimento_id', true ),
				'saldo'    => $saldo,
				'total'    => $svc::total( $pid ),
				'validade' => get_post_meta( $pid, '_validade', true ),
				'ultimo'   => '',
			);
		}
		return $list;
	}

	public static function render() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( 'Sem permissão.' );
		}

		$dias_vencer = isset( $_GET['dv'] ) ? max( 1, (int) $_GET['dv'] ) : self::DIAS_VENCER;
		$dias_parado = isset( $_GET['dp'] ) ? max( 1, (int) $_GET['dp'] ) : self::DIAS_PARADO;

		$hoje        = current_time( 'Y-m-d' );
		$limite_venc = date( 'Y-m-d', strtotime( $hoje . ' +' . $dias_vencer . ' days' ) );
		$limite_par  = date( 'Y-m-d\TH:i', strtotime( $hoje . ' -' . $dias_parado . ' days' ) );

		$pacotes = self::pacotes_com_saldo();
		$ultimos = self::ultimos_agendamentos();

		$a_vencer = array();
		$parados  = array();
		foreach ( $pacotes as $p ) {
			$ult       = isset( $ultimos[ $p->cliente ] ) ? $ultimos[ $p->cliente ] : '';
			$p->ultimo = $ult; // preenche sempre — vale para as duas listas.
			if ( $p->validade && $p->validade <= $limite_venc ) {
				$a_vencer[] = $p;
			}
			if ( '' === $ult || $ult < $limite_par ) {
				$parados[] = $p;
			}
		}
		usort( $a_vencer, function ( $x, $y ) { return strcmp( (string) $x->validade, (string) $y->validade ); } );
		usort( $parados, function ( $x, $y ) { return strcmp( (string) $x->ultimo, (string) $y->ultimo ); } );

		// Pré-carrega clientes e procedimentos referenciados.
		$ids = array();
		foreach ( array_merge( $a_vencer, $parados ) as $p ) {
			$ids[] = $p->cliente;
			$ids[] = $p->proc;
		}
		$ids = array_unique( array_filter( $ids ) );
		if ( $ids && function_exists( '_prime_post_caches' ) ) {
			_prime_post_caches( $ids, false, false );
		}
		?>
		<div class="wrap clinica-resgate">
			<h1>Resgate de pacotes</h1>
			<p class="description">Clientes com sessões a vencer ou saldo parado — sua lista de contato para recuperar receita que ia se perder.</p>

			<form method="get" class="clinica-fin-filtro">
				<input type="hidden" name="post_type" value="clinica_cliente">
				<input type="hidden" name="page" value="clinica-resgate">
				<label>Vencer em até (dias)
					<input type="number" name="dv" value="<?php echo esc_attr( $dias_vencer ); ?>" min="1" style="width:90px">
				</label>
				<label>Parado há mais de (dias)
					<input type="number" name="dp" value="<?php echo esc_attr( $dias_parado ); ?>" min="1" style="width:90px">
				</label>
				<button class="button">Atualizar</button>
			</form>

			<h2>Sessões a vencer (próximos <?php echo esc_html( $dias_vencer ); ?> dias) — <?php echo count( $a_vencer ); ?></h2>
			<?php self::tabela( $a_vencer, 'vencer' ); ?>

			<h2 style="margin-top:28px">Saldo parado (sem agendar há mais de <?php echo esc_html( $dias_parado ); ?> dias) — <?php echo count( $parados ); ?></h2>
			<?php self::tabela( $parados, 'parado' ); ?>
		</div>
		<?php
	}

	private static function tabela( $itens, $tipo ) {
		if ( empty( $itens ) ) {
			echo '<p>Nenhum cliente nesta lista no momento.</p>';
			return;
		}
		$clinica = get_bloginfo( 'name' );

		echo '<table class="widefat clinica-resgate-tabela"><thead><tr>';
		echo '<th>Cliente</th><th>Telefone</th><th>Pacote</th><th>Saldo</th><th>Validade</th><th>Último agend.</th><th></th>';
		echo '</tr></thead><tbody>';
		foreach ( $itens as $p ) {
			$nome   = get_the_title( $p->cliente );
			$proc   = $p->proc ? get_the_title( $p->proc ) : 'pacote';
			$tel    = get_post_meta( $p->cliente, '_telefone', true );
			$val_br = $p->validade ? date_i18n( 'd/m/Y', strtotime( $p->validade ) ) : '—';
			$ult_br = ( ! empty( $p->ultimo ) ) ? date_i18n( 'd/m/Y', strtotime( $p->ultimo ) ) : 'nunca';

			if ( 'vencer' === $tipo ) {
				$msg = sprintf(
					'Olá %s, tudo bem? Aqui é da %s. Vi que seu pacote de %s ainda tem %d sessão(ões) e vence em %s. Quer agendar para não perder?',
					$nome, $clinica, $proc, $p->saldo, $val_br
				);
			} else {
				$msg = sprintf(
					'Olá %s, tudo bem? Aqui é da %s. Você ainda tem %d sessão(ões) do seu pacote de %s. Vamos agendar sua próxima sessão?',
					$nome, $clinica, $p->saldo, $proc
				);
			}
			$wa = Clinica_Whatsapp::link( $p->cliente, $msg );

			echo '<tr>';
			echo '<td><a href="' . esc_url( get_edit_post_link( $p->cliente ) ) . '">' . esc_html( $nome ) . '</a></td>';
			echo '<td>' . esc_html( $tel ?: '—' ) . '</td>';
			echo '<td>' . esc_html( $proc ) . '</td>';
			echo '<td>' . esc_html( $p->saldo . ' de ' . $p->total ) . '</td>';
			echo '<td>' . esc_html( $val_br ) . '</td>';
			echo '<td>' . esc_html( $ult_br ) . '</td>';
			echo '<td>';
			if ( $wa ) {
				echo '<a class="button button-small clinica-wa" target="_blank" rel="noopener" href="' . esc_url( $wa ) . '">WhatsApp</a>';
			} else {
				echo '<span class="description">sem telefone</span>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}
}
