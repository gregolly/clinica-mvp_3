<?php
/**
 * Pacote: tela de venda e resumo de consumo.
 *
 * O total de sessões é imutável depois de salvo (vira a base do saldo).
 * Correções de saldo devem vir de movimentações, não de editar o total —
 * mas no MVP deixamos o total editável e apenas avisamos.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Clinica_Meta_Pacote {

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'metaboxes' ) );
		add_action( 'save_post_clinica_pacote', array( __CLASS__, 'salvar' ), 10, 2 );
		add_filter( 'manage_clinica_pacote_posts_columns', array( __CLASS__, 'colunas' ) );
		add_action( 'manage_clinica_pacote_posts_custom_column', array( __CLASS__, 'coluna_valor' ), 10, 2 );
	}

	public static function metaboxes() {
		add_meta_box(
			'clinica_pacote_venda',
			'Dados do pacote',
			array( __CLASS__, 'render_venda' ),
			'clinica_pacote',
			'normal',
			'high'
		);
		add_meta_box(
			'clinica_pacote_saldo',
			'Consumo',
			array( __CLASS__, 'render_saldo' ),
			'clinica_pacote',
			'side',
			'high'
		);
	}

	public static function render_venda( $post ) {
		wp_nonce_field( 'clinica_pacote', 'clinica_pacote_nonce' );

		$cliente_id = get_post_meta( $post->ID, '_cliente_id', true );
		$proc_id    = get_post_meta( $post->ID, '_procedimento_id', true );
		$total      = get_post_meta( $post->ID, '_total_sessoes', true );
		$valor      = get_post_meta( $post->ID, '_valor', true );
		$validade   = get_post_meta( $post->ID, '_validade', true );

		// Validade padrão sugerida: +6 meses, se vazio e for novo.
		if ( empty( $validade ) ) {
			$validade = date( 'Y-m-d', strtotime( '+6 months', current_time( 'timestamp' ) ) );
		}

		$clientes = Clinica_CPTs::opcoes( 'clinica_cliente' );
		$procs    = Clinica_CPTs::opcoes( 'clinica_proc' );
		?>
		<table class="form-table clinica-form">
			<tr>
				<th><label for="clinica_pacote_cliente">Cliente</label></th>
				<td>
					<select id="clinica_pacote_cliente" name="clinica_pacote_cliente" class="regular-text" required>
						<option value="">— selecione —</option>
						<?php foreach ( $clientes as $id => $nome ) : ?>
							<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $cliente_id, $id ); ?>>
								<?php echo esc_html( $nome ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th><label for="clinica_pacote_proc">Procedimento</label></th>
				<td>
					<select id="clinica_pacote_proc" name="clinica_pacote_proc" class="regular-text" required>
						<option value="">— selecione —</option>
						<?php foreach ( $procs as $id => $nome ) : ?>
							<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $proc_id, $id ); ?>>
								<?php echo esc_html( $nome ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th><label for="clinica_pacote_total">Total de sessões</label></th>
				<td><input type="number" min="1" id="clinica_pacote_total" name="clinica_pacote_total"
					value="<?php echo esc_attr( $total ); ?>" class="small-text" required></td>
			</tr>
			<tr>
				<th><label for="clinica_pacote_valor">Valor total (R$)</label></th>
				<td><input type="text" id="clinica_pacote_valor" name="clinica_pacote_valor"
					value="<?php echo esc_attr( '' !== $valor && null !== $valor ? number_format( (float) $valor, 2, ',', '.' ) : '' ); ?>"
					class="regular-text" placeholder="0,00" data-clinica-mask="valor" inputmode="numeric"></td>
			</tr>
			<tr>
				<th><label for="clinica_pacote_validade">Validade</label></th>
				<td><input type="text" id="clinica_pacote_validade" name="clinica_pacote_validade"
					value="<?php echo esc_attr( Clinica_Data::iso_para_br_data( $validade ) ); ?>"
					placeholder="dd/mm/aaaa" maxlength="10" class="regular-text"
					data-clinica-mask="data" inputmode="numeric"></td>
			</tr>
		</table>
		<?php
	}

	public static function render_saldo( $post ) {
		$total  = Clinica_Pacote_Service::total( $post->ID );
		$consum = Clinica_Pacote_Service::consumidas( $post->ID );
		$saldo  = $total - $consum;
		$pct    = $total > 0 ? round( ( $consum / $total ) * 100 ) : 0;

		echo '<div class="clinica-saldo-box">';
		echo '<div class="clinica-bar"><span style="width:' . esc_attr( $pct ) . '%"></span></div>';
		echo '<p><strong>' . esc_html( $saldo ) . '</strong> de ' . esc_html( $total ) . ' restantes</p>';
		echo '</div>';

		$movs = Clinica_Pacote_Service::movimentacoes( $post->ID );
		if ( $movs ) {
			echo '<details><summary>Histórico (' . count( $movs ) . ')</summary><ul class="clinica-mov">';
			foreach ( $movs as $m ) {
				$rotulo = ( 'consumo' === $m->tipo ) ? '−1 consumo' : '+1 estorno';
				echo '<li>' . esc_html( date_i18n( 'd/m/Y H:i', strtotime( $m->data ) ) ) . ' · ' . esc_html( $rotulo );
				if ( $m->agendamento_id ) {
					echo ' <a href="' . esc_url( get_edit_post_link( $m->agendamento_id ) ) . '">#' . (int) $m->agendamento_id . '</a>';
				}
				echo '</li>';
			}
			echo '</ul></details>';
		}
	}

	public static function salvar( $post_id, $post ) {
		if ( ! isset( $_POST['clinica_pacote_nonce'] ) ||
			 ! wp_verify_nonce( $_POST['clinica_pacote_nonce'], 'clinica_pacote' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$cliente_id = (int) ( $_POST['clinica_pacote_cliente'] ?? 0 );
		$proc_id    = (int) ( $_POST['clinica_pacote_proc'] ?? 0 );
		$total      = max( 1, (int) ( $_POST['clinica_pacote_total'] ?? 1 ) );
		$valor      = Clinica_Financeiro_Service::parse_valor( $_POST['clinica_pacote_valor'] ?? '' );
		$validade   = Clinica_Data::br_para_iso_data( $_POST['clinica_pacote_validade'] ?? '' );

		update_post_meta( $post_id, '_cliente_id', $cliente_id );
		update_post_meta( $post_id, '_procedimento_id', $proc_id );
		update_post_meta( $post_id, '_total_sessoes', $total );
		update_post_meta( $post_id, '_valor', $valor );
		update_post_meta( $post_id, '_validade', $validade );

		// Título legível: "Cliente — Procedimento (Nx)".
		$titulo = trim( sprintf(
			'%s — %s (%dx)',
			$cliente_id ? get_the_title( $cliente_id ) : 'Cliente',
			$proc_id ? get_the_title( $proc_id ) : 'Procedimento',
			$total
		) );
		// Evita loop infinito de save_post.
		remove_action( 'save_post_clinica_pacote', array( __CLASS__, 'salvar' ), 10 );
		wp_update_post( array( 'ID' => $post_id, 'post_title' => $titulo ) );
		add_action( 'save_post_clinica_pacote', array( __CLASS__, 'salvar' ), 10, 2 );
	}

	public static function colunas( $cols ) {
		unset( $cols['date'] );
		$cols['clinica_restantes'] = 'Restantes';
		$cols['clinica_validade']  = 'Validade';
		$cols['date']              = 'Venda';
		return $cols;
	}

	public static function coluna_valor( $col, $post_id ) {
		if ( 'clinica_restantes' === $col ) {
			$total = Clinica_Pacote_Service::total( $post_id );
			$saldo = Clinica_Pacote_Service::saldo( $post_id );
			echo '<strong>' . esc_html( $saldo ) . '</strong> / ' . esc_html( $total );
		}
		if ( 'clinica_validade' === $col ) {
			$v = get_post_meta( $post_id, '_validade', true );
			if ( ! $v ) {
				echo '—';
				return;
			}
			$exp = $v < current_time( 'Y-m-d' );
			echo esc_html( date_i18n( 'd/m/Y', strtotime( $v ) ) );
			if ( $exp ) {
				echo ' <span class="clinica-tag-exp">expirado</span>';
			}
		}
	}
}
