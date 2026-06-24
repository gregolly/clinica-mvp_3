<?php
/**
 * Agendamento: formulário, status e a ponte com o Pacote_Service.
 *
 * Regra de status:
 *   agendado / confirmado / faltou / cancelado  -> garante SEM consumo
 *   compareceu                                   -> consome 1 (FIFO) ou marca avulso
 *
 * O consumo é idempotente, então salvar várias vezes não duplica baixa.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Clinica_Meta_Agendamento {

	const STATUS = array(
		'agendado'   => 'Agendado',
		'confirmado' => 'Confirmado',
		'compareceu' => 'Compareceu',
		'faltou'     => 'Faltou',
		'cancelado'  => 'Cancelado',
	);

	const CORES = array(
		'agendado'   => '#2271b1',
		'confirmado' => '#7c3aed',
		'compareceu' => '#1a7f37',
		'faltou'     => '#b32d2e',
		'cancelado'  => '#8c8f94',
	);

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'metaboxes' ) );
		add_action( 'save_post_clinica_agend', array( __CLASS__, 'salvar' ), 10, 2 );
		add_action( 'admin_notices', array( __CLASS__, 'aviso_consumo' ) );

		add_filter( 'manage_clinica_agend_posts_columns', array( __CLASS__, 'colunas' ) );
		add_action( 'manage_clinica_agend_posts_custom_column', array( __CLASS__, 'coluna_valor' ), 10, 2 );
	}

	public static function metaboxes() {
		add_meta_box(
			'clinica_agend_form',
			'Agendamento',
			array( __CLASS__, 'render' ),
			'clinica_agend',
			'normal',
			'high'
		);
	}

	public static function render( $post ) {
		wp_nonce_field( 'clinica_agend', 'clinica_agend_nonce' );

		$cliente_id = get_post_meta( $post->ID, '_cliente_id', true );
		$proc_id    = get_post_meta( $post->ID, '_procedimento_id', true );
		$prof_id    = get_post_meta( $post->ID, '_profissional_id', true );
		$data_hora  = get_post_meta( $post->ID, '_data_hora', true );
		list( $data_br, $hora_val ) = Clinica_Data::iso_para_br_datahora( $data_hora );
		$status     = get_post_meta( $post->ID, '_status', true ) ?: 'agendado';
		$obs        = get_post_meta( $post->ID, '_obs', true );

		$clientes = Clinica_CPTs::opcoes( 'clinica_cliente' );
		$procs    = Clinica_CPTs::opcoes( 'clinica_proc' );
		$profs    = Clinica_CPTs::opcoes( 'clinica_prof' );

		// Aviso de saldo do pacote para o par cliente+procedimento selecionado.
		$saldo_info = '';
		if ( Clinica_Modulos::ativo( 'pacotes' ) && $cliente_id && $proc_id ) {
			$ativos = Clinica_Pacote_Service::pacotes_ativos( $cliente_id, $proc_id );
			if ( $ativos ) {
				$saldo_info = 'Pacote ativo: ' . Clinica_Pacote_Service::saldo( $ativos[0]->ID ) . ' sessão(ões) restante(s).';
			} else {
				$saldo_info = 'Sem pacote ativo para este procedimento — será atendimento avulso.';
			}
		}
		?>
		<table class="form-table clinica-form">
			<tr>
				<th><label for="clinica_agend_cliente">Cliente</label></th>
				<td>
					<select id="clinica_agend_cliente" name="clinica_agend_cliente" class="regular-text" required>
						<option value="">— selecione —</option>
						<?php foreach ( $clientes as $id => $nome ) : ?>
							<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $cliente_id, $id ); ?>><?php echo esc_html( $nome ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th><label for="clinica_agend_proc">Procedimento</label></th>
				<td>
					<select id="clinica_agend_proc" name="clinica_agend_proc" class="regular-text" required>
						<option value="">— selecione —</option>
						<?php foreach ( $procs as $id => $nome ) : ?>
							<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $proc_id, $id ); ?>><?php echo esc_html( $nome ); ?></option>
						<?php endforeach; ?>
					</select>
					<?php if ( $saldo_info ) : ?>
						<p class="description"><?php echo esc_html( $saldo_info ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th><label for="clinica_agend_prof">Profissional</label></th>
				<td>
					<select id="clinica_agend_prof" name="clinica_agend_prof" class="regular-text">
						<option value="">— selecione —</option>
						<?php foreach ( $profs as $id => $nome ) : ?>
							<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $prof_id, $id ); ?>><?php echo esc_html( $nome ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th><label for="clinica_agend_data">Data e hora</label></th>
				<td>
					<input type="text" id="clinica_agend_data" name="clinica_agend_data"
						value="<?php echo esc_attr( $data_br ); ?>"
						placeholder="dd/mm/aaaa" maxlength="10" style="width:130px"
						data-clinica-mask="data" inputmode="numeric" required>
					<select id="clinica_agend_hora" name="clinica_agend_hora" required>
						<?php echo Clinica_Data::opcoes_hora( $hora_val ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					</select>
				</td>
			</tr>
			<tr>
				<th><label for="clinica_agend_status">Status</label></th>
				<td>
					<select id="clinica_agend_status" name="clinica_agend_status">
						<?php foreach ( self::STATUS as $val => $rotulo ) : ?>
							<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $status, $val ); ?>><?php echo esc_html( $rotulo ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description">Marcar <strong>Compareceu</strong> consome 1 sessão do pacote (se houver).</p>
				</td>
			</tr>
			<tr>
				<th><label for="clinica_agend_obs">Observação</label></th>
				<td><textarea id="clinica_agend_obs" name="clinica_agend_obs" rows="2" class="large-text"><?php echo esc_textarea( $obs ); ?></textarea></td>
			</tr>
		</table>
		<?php
	}

	public static function salvar( $post_id, $post ) {
		if ( ! isset( $_POST['clinica_agend_nonce'] ) ||
			 ! wp_verify_nonce( $_POST['clinica_agend_nonce'], 'clinica_agend' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$cliente_id = (int) ( $_POST['clinica_agend_cliente'] ?? 0 );
		$proc_id    = (int) ( $_POST['clinica_agend_proc'] ?? 0 );
		$prof_id    = (int) ( $_POST['clinica_agend_prof'] ?? 0 );
		$data_hora  = Clinica_Data::br_para_iso_datahora(
			$_POST['clinica_agend_data'] ?? '',
			$_POST['clinica_agend_hora'] ?? ''
		);
		$status     = sanitize_text_field( $_POST['clinica_agend_status'] ?? 'agendado' );
		$obs        = sanitize_textarea_field( $_POST['clinica_agend_obs'] ?? '' );

		if ( ! array_key_exists( $status, self::STATUS ) ) {
			$status = 'agendado';
		}

		update_post_meta( $post_id, '_cliente_id', $cliente_id );
		update_post_meta( $post_id, '_procedimento_id', $proc_id );
		update_post_meta( $post_id, '_profissional_id', $prof_id );
		update_post_meta( $post_id, '_data_hora', $data_hora );
		update_post_meta( $post_id, '_status', $status );
		update_post_meta( $post_id, '_obs', $obs );

		// Título legível.
		$titulo = trim( sprintf(
			'%s · %s · %s',
			$cliente_id ? get_the_title( $cliente_id ) : 'Cliente',
			$proc_id ? get_the_title( $proc_id ) : 'Procedimento',
			$data_hora ? date_i18n( 'd/m H:i', strtotime( $data_hora ) ) : ''
		) );
		remove_action( 'save_post_clinica_agend', array( __CLASS__, 'salvar' ), 10 );
		wp_update_post( array( 'ID' => $post_id, 'post_title' => $titulo ) );
		add_action( 'save_post_clinica_agend', array( __CLASS__, 'salvar' ), 10, 2 );

		// Aplica a regra de consumo (idempotente) — só se o módulo Pacotes estiver ativo.
		if ( Clinica_Modulos::ativo( 'pacotes' ) ) {
			$resultado = Clinica_Pacote_Service::aplicar_status( $post_id, $status );
			if ( in_array( $resultado['status'], array( 'avulso', 'consumido', 'estornado' ), true ) ) {
				set_transient( 'clinica_consumo_' . get_current_user_id(), $resultado, 30 );
			}
		}
	}

	public static function aviso_consumo() {
		$key = 'clinica_consumo_' . get_current_user_id();
		$res = get_transient( $key );
		if ( ! $res ) {
			return;
		}
		delete_transient( $key );

		$map = array(
			'consumido' => array( 'success', 'Sessão consumida do pacote. Saldo restante: ' . ( $res['saldo'] ?? '?' ) . '.' ),
			'estornado' => array( 'info', 'Consumo estornado — a sessão voltou para o pacote. Saldo: ' . ( $res['saldo'] ?? '?' ) . '.' ),
			'avulso'    => array( 'warning', 'Sem pacote ativo: registrado como atendimento avulso (nenhuma sessão consumida).' ),
		);
		if ( empty( $map[ $res['status'] ] ) ) {
			return;
		}
		list( $tipo, $msg ) = $map[ $res['status'] ];
		echo '<div class="notice notice-' . esc_attr( $tipo ) . ' is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
	}

	public static function colunas( $cols ) {
		unset( $cols['date'] );
		$cols['clinica_quando']  = 'Quando';
		$cols['clinica_status']  = 'Status';
		return $cols;
	}

	public static function coluna_valor( $col, $post_id ) {
		if ( 'clinica_quando' === $col ) {
			$dh = get_post_meta( $post_id, '_data_hora', true );
			echo $dh ? esc_html( date_i18n( 'd/m/Y H:i', strtotime( $dh ) ) ) : '—';
		}
		if ( 'clinica_status' === $col ) {
			$s   = get_post_meta( $post_id, '_status', true ) ?: 'agendado';
			$cor = self::CORES[ $s ] ?? '#666';
			echo '<span class="clinica-status-tag" style="background:' . esc_attr( $cor ) . '">' . esc_html( self::STATUS[ $s ] ?? $s ) . '</span>';
		}
	}
}
