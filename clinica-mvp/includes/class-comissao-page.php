<?php
/**
 * Comissões — por período, mostra por profissional: nº de atendimentos,
 * faturamento (valor dos procedimentos atendidos) e a comissão devida.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Clinica_Comissao_Page {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
	}

	public static function menu() {
		add_submenu_page(
			'edit.php?post_type=clinica_cliente',
			'Comissões',
			'Comissões',
			'edit_posts',
			'clinica-comissoes',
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

		$por_prof = array();
		foreach ( $atend as $a ) {
			$pid = (int) $a->prof;
			if ( ! isset( $por_prof[ $pid ] ) ) {
				$por_prof[ $pid ] = array( 'n' => 0, 'fat' => 0.0 );
			}
			$por_prof[ $pid ]['n']++;
			$por_prof[ $pid ]['fat'] += isset( $precos[ (int) $a->proc ] ) ? $precos[ (int) $a->proc ] : 0;
		}
		?>
		<div class="wrap clinica-fin">
			<h1>Comissões</h1>
			<p class="description">Baseado nos atendimentos com status <strong>Compareceu</strong> no período, usando o valor de cada procedimento e a comissão de cada profissional.</p>

			<form method="get" class="clinica-fin-filtro">
				<input type="hidden" name="post_type" value="clinica_cliente">
				<input type="hidden" name="page" value="clinica-comissoes">
				<label>De
					<input type="text" name="de" value="<?php echo esc_attr( Clinica_Data::iso_para_br_data( $de ) ); ?>" placeholder="dd/mm/aaaa" maxlength="10" data-clinica-mask="data" inputmode="numeric" style="width:120px">
				</label>
				<label>Até
					<input type="text" name="ate" value="<?php echo esc_attr( Clinica_Data::iso_para_br_data( $ate ) ); ?>" placeholder="dd/mm/aaaa" maxlength="10" data-clinica-mask="data" inputmode="numeric" style="width:120px">
				</label>
				<button class="button">Filtrar</button>
			</form>

			<?php if ( empty( $por_prof ) ) : ?>
				<p>Nenhum atendimento com status "Compareceu" no período.</p>
			<?php else : ?>
				<table class="widefat" style="margin-top:10px">
					<thead><tr>
						<th>Profissional</th>
						<th style="text-align:right">Atendimentos</th>
						<th style="text-align:right">Faturamento</th>
						<th style="text-align:right">Comissão (%)</th>
						<th style="text-align:right">Comissão (R$)</th>
					</tr></thead>
					<tbody>
					<?php
					$tot_n = 0;
					$tot_fat = 0.0;
					$tot_com = 0.0;
					foreach ( $por_prof as $pid => $d ) :
						$nome = $pid ? get_the_title( $pid ) : 'Sem profissional';
						$perc = $pid ? (float) get_post_meta( $pid, '_comissao', true ) : 0;
						$com  = $d['fat'] * $perc / 100;
						$tot_n += $d['n'];
						$tot_fat += $d['fat'];
						$tot_com += $com;
						?>
						<tr>
							<td><?php echo esc_html( $nome ); ?></td>
							<td style="text-align:right"><?php echo (int) $d['n']; ?></td>
							<td style="text-align:right"><?php echo esc_html( $svc::formata_brl( $d['fat'] ) ); ?></td>
							<td style="text-align:right"><?php echo esc_html( rtrim( rtrim( number_format( $perc, 1, ',', '.' ), '0' ), ',' ) ); ?>%</td>
							<td style="text-align:right"><?php echo esc_html( $svc::formata_brl( $com ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
					<tfoot><tr style="font-weight:600">
						<td>Total</td>
						<td style="text-align:right"><?php echo (int) $tot_n; ?></td>
						<td style="text-align:right"><?php echo esc_html( $svc::formata_brl( $tot_fat ) ); ?></td>
						<td></td>
						<td style="text-align:right"><?php echo esc_html( $svc::formata_brl( $tot_com ) ); ?></td>
					</tr></tfoot>
				</table>
				<p class="description" style="margin-top:8px">Defina a comissão (%) de cada profissional no cadastro dele, e o valor de cada procedimento no cadastro do procedimento.</p>
			<?php endif; ?>
		</div>
		<?php
	}
}
