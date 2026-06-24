<?php
/**
 * Inteligência — painel com indicadores que viram decisão:
 *  - Procedimentos que mais vendem (volume e faturamento).
 *  - Faturamento por profissional.
 *  - Taxa de retorno de clientes.
 * Tudo derivado dos atendimentos "compareceu" no período + valor do procedimento.
 * Observação: este faturamento é por atendimento (não é o caixa do Financeiro).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Clinica_Relatorios_Page {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
	}

	public static function menu() {
		add_submenu_page(
			'edit.php?post_type=clinica_cliente',
			'Inteligência',
			'Inteligência',
			'edit_posts',
			'clinica-relatorios',
			array( __CLASS__, 'render' )
		);
	}

	private static function periodo() {
		$hoje = current_time( 'Y-m-d' );
		$de   = isset( $_GET['de'] ) ? sanitize_text_field( wp_unslash( $_GET['de'] ) ) : date( 'Y-m-01', strtotime( $hoje ) );
		$ate  = isset( $_GET['ate'] ) ? sanitize_text_field( wp_unslash( $_GET['ate'] ) ) : $hoje;
		if ( strpos( $de, '/' ) !== false ) {
			$de = Clinica_Data::br_para_iso_data( $de ) ?: date( 'Y-m-01', strtotime( $hoje ) );
		}
		if ( strpos( $ate, '/' ) !== false ) {
			$ate = Clinica_Data::br_para_iso_data( $ate ) ?: $hoje;
		}
		return array( $de, $ate );
	}

	public static function render() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( 'Sem permissão.' );
		}
		list( $de, $ate ) = self::periodo();
		$svc    = 'Clinica_Financeiro_Service';
		$atend  = Clinica_Relatorios_Service::atendimentos( $de, $ate );
		$precos = Clinica_Relatorios_Service::precos();

		$por_proc   = array(); // proc_id => [n, fat]
		$por_prof   = array(); // prof_id => fat
		$por_cli    = array(); // cliente_id => n
		$fat_total  = 0.0;
		foreach ( $atend as $a ) {
			$preco = isset( $precos[ (int) $a->proc ] ) ? $precos[ (int) $a->proc ] : 0;
			$fat_total += $preco;

			$pr = (int) $a->proc;
			if ( ! isset( $por_proc[ $pr ] ) ) {
				$por_proc[ $pr ] = array( 'n' => 0, 'fat' => 0.0 );
			}
			$por_proc[ $pr ]['n']++;
			$por_proc[ $pr ]['fat'] += $preco;

			$pf = (int) $a->prof;
			$por_prof[ $pf ] = ( isset( $por_prof[ $pf ] ) ? $por_prof[ $pf ] : 0 ) + $preco;

			$cl = (int) $a->cliente;
			if ( $cl ) {
				$por_cli[ $cl ] = ( isset( $por_cli[ $cl ] ) ? $por_cli[ $cl ] : 0 ) + 1;
			}
		}

		// Taxa de retorno: dos clientes atendidos no período, quantos vieram +1x.
		$base_cli   = count( $por_cli );
		$retornaram = 0;
		foreach ( $por_cli as $n ) {
			if ( $n >= 2 ) {
				$retornaram++;
			}
		}
		$taxa = $base_cli > 0 ? round( $retornaram / $base_cli * 100 ) : 0;

		self::ordenar_qtd( $por_proc );
		arsort( $por_prof );
		?>
		<div class="wrap clinica-fin">
			<h1>Inteligência</h1>
			<p class="description">Indicadores dos atendimentos com status <strong>Compareceu</strong> no período. O faturamento aqui é por atendimento (valor do procedimento), não o caixa do Financeiro.</p>

			<form method="get" class="clinica-fin-filtro">
				<input type="hidden" name="post_type" value="clinica_cliente">
				<input type="hidden" name="page" value="clinica-relatorios">
				<label>De
					<input type="text" name="de" value="<?php echo esc_attr( Clinica_Data::iso_para_br_data( $de ) ); ?>" placeholder="dd/mm/aaaa" maxlength="10" data-clinica-mask="data" inputmode="numeric" style="width:120px">
				</label>
				<label>Até
					<input type="text" name="ate" value="<?php echo esc_attr( Clinica_Data::iso_para_br_data( $ate ) ); ?>" placeholder="dd/mm/aaaa" maxlength="10" data-clinica-mask="data" inputmode="numeric" style="width:120px">
				</label>
				<button class="button">Filtrar</button>
			</form>

			<div class="clinica-rel-cards" style="display:flex;gap:12px;flex-wrap:wrap;margin:14px 0">
				<div class="card" style="border:1px solid #ccd0d4;border-radius:6px;padding:10px 14px;min-width:150px">
					<span class="description">Atendimentos</span><br><strong style="font-size:18px"><?php echo count( $atend ); ?></strong>
				</div>
				<div class="card" style="border:1px solid #ccd0d4;border-radius:6px;padding:10px 14px;min-width:150px">
					<span class="description">Faturamento (atendimentos)</span><br><strong style="font-size:18px"><?php echo esc_html( $svc::formata_brl( $fat_total ) ); ?></strong>
				</div>
				<div class="card" style="border:1px solid #ccd0d4;border-radius:6px;padding:10px 14px;min-width:150px">
					<span class="description">Clientes atendidos</span><br><strong style="font-size:18px"><?php echo (int) $base_cli; ?></strong>
				</div>
				<div class="card" style="border:1px solid #ccd0d4;border-radius:6px;padding:10px 14px;min-width:150px">
					<span class="description">Taxa de retorno</span><br><strong style="font-size:18px"><?php echo (int) $taxa; ?>%</strong>
					<br><span class="description"><?php echo (int) $retornaram; ?> de <?php echo (int) $base_cli; ?> voltaram (≥2x)</span>
				</div>
			</div>

			<?php if ( empty( $atend ) ) : ?>
				<p>Nenhum atendimento com status "Compareceu" no período.</p>
			<?php else : ?>
				<div class="clinica-fin-cols" style="display:flex;gap:24px;flex-wrap:wrap">
					<div style="flex:1;min-width:320px">
						<h2>Procedimentos que mais vendem</h2>
						<table class="widefat"><thead><tr><th>Procedimento</th><th style="text-align:right">Qtd</th><th style="text-align:right">Faturamento</th></tr></thead><tbody>
						<?php foreach ( $por_proc as $pid => $d ) :
							$nome = $pid ? get_the_title( $pid ) : 'Sem procedimento'; ?>
							<tr>
								<td><?php echo esc_html( $nome ); ?></td>
								<td style="text-align:right"><?php echo (int) $d['n']; ?></td>
								<td style="text-align:right"><?php echo esc_html( $svc::formata_brl( $d['fat'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody></table>
					</div>

					<div style="flex:1;min-width:320px">
						<h2>Faturamento por profissional</h2>
						<table class="widefat"><thead><tr><th>Profissional</th><th style="text-align:right">Faturamento</th></tr></thead><tbody>
						<?php foreach ( $por_prof as $pid => $fat ) :
							$nome = $pid ? get_the_title( $pid ) : 'Sem profissional'; ?>
							<tr>
								<td><?php echo esc_html( $nome ); ?></td>
								<td style="text-align:right"><?php echo esc_html( $svc::formata_brl( $fat ) ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody></table>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/** Ordena [id => ['n'=>..,'fat'=>..]] por quantidade desc, preservando chaves. */
	private static function ordenar_qtd( &$arr ) {
		uasort( $arr, function ( $a, $b ) {
			return $b['n'] <=> $a['n'];
		} );
	}
}
