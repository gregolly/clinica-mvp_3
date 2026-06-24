<?php
/**
 * Agenda visual (FullCalendar) no painel admin.
 *
 * Endpoints AJAX:
 *   clinica_eventos      -> lista agendamentos no intervalo visível
 *   clinica_salvar_evento-> cria/atualiza um agendamento rápido
 *   clinica_set_status   -> muda status (dispara consumo/estorno via serviço)
 *
 * Filtro por profissional é client-side (recarrega os eventos com prof=ID).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Clinica_Agenda_Page {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'wp_ajax_clinica_eventos', array( __CLASS__, 'ajax_eventos' ) );
		add_action( 'wp_ajax_clinica_salvar_evento', array( __CLASS__, 'ajax_salvar_evento' ) );
		add_action( 'wp_ajax_clinica_set_status', array( __CLASS__, 'ajax_set_status' ) );
	}

	public static function menu() {
		$hook = add_submenu_page(
			'edit.php?post_type=clinica_cliente',
			'Agenda',
			'Agenda',
			'edit_posts',
			'clinica-agenda',
			array( __CLASS__, 'render' )
		);
		add_action( "load-{$hook}", array( __CLASS__, 'assets' ) );
	}

	public static function assets() {
		// FullCalendar via CDN (o servidor do cliente é quem busca).
		wp_enqueue_script( 'fullcalendar', 'https://cdn.jsdelivr.net/npm/fullcalendar@6.1.11/index.global.min.js', array(), '6.1.11', true );
		wp_enqueue_script(
			'clinica-agenda',
			CLINICA_MVP_URL . 'assets/agenda.js',
			array( 'fullcalendar', 'jquery' ),
			CLINICA_MVP_VERSION,
			true
		);

		$profs = array();
		foreach ( Clinica_CPTs::opcoes( 'clinica_prof' ) as $id => $nome ) {
			$profs[] = array(
				'id'   => $id,
				'nome' => $nome,
				'cor'  => get_post_meta( $id, '_cor', true ) ?: '#2271b1',
			);
		}

		wp_localize_script( 'clinica-agenda', 'ClinicaAgenda', array(
			'ajax'        => admin_url( 'admin-ajax.php' ),
			'nonce'       => wp_create_nonce( 'clinica_agenda' ),
			'profs'       => $profs,
			'clientes'    => self::map_opcoes( 'clinica_cliente' ),
			'procs'       => self::map_opcoes( 'clinica_proc' ),
			'status'      => Clinica_Meta_Agendamento::STATUS,
			'editBase'    => admin_url( 'post.php?action=edit&post=' ),
			'slotMin'     => sprintf( '%02d:00:00', Clinica_Data::HORA_INICIO ),
			'slotMax'     => sprintf( '%02d:00:00', Clinica_Data::HORA_FIM ),
		) );
	}

	private static function map_opcoes( $pt ) {
		$out = array();
		foreach ( Clinica_CPTs::opcoes( $pt ) as $id => $nome ) {
			$out[] = array( 'id' => $id, 'nome' => $nome );
		}
		return $out;
	}

	public static function render() {
		?>
		<div class="wrap clinica-agenda-wrap">
			<h1>Agenda</h1>
			<div class="clinica-agenda-toolbar">
				<label>Profissional:
					<select id="clinica-filtro-prof">
						<option value="">Todos</option>
						<?php foreach ( Clinica_CPTs::opcoes( 'clinica_prof' ) as $id => $nome ) : ?>
							<option value="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $nome ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<span class="clinica-legenda">
					<i style="background:#2271b1"></i>Agendado
					<i style="background:#7c3aed"></i>Confirmado
					<i style="background:#1a7f37"></i>Compareceu
					<i style="background:#b32d2e"></i>Faltou
					<i style="background:#8c8f94"></i>Cancelado
				</span>
			</div>
			<div id="clinica-calendar"></div>

			<!-- Modal simples de evento -->
			<div id="clinica-modal" class="clinica-modal" style="display:none">
				<div class="clinica-modal-inner">
					<h2 id="clinica-modal-title">Novo agendamento</h2>
					<input type="hidden" id="cm-id">
					<p><label>Cliente<br><select id="cm-cliente"></select></label></p>
					<p><label>Procedimento<br><select id="cm-proc"></select></label></p>
					<p><label>Profissional<br><select id="cm-prof"></select></label></p>
					<p><label>Data/hora<br>
						<input type="text" id="cm-data" placeholder="dd/mm/aaaa" maxlength="10"
							data-clinica-mask="data" inputmode="numeric" style="width:130px">
						<select id="cm-hora"><?php echo Clinica_Data::opcoes_hora( '' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></select>
					</label></p>
					<p id="cm-status-wrap"><label>Status<br><select id="cm-status"></select></label></p>
					<p id="cm-saldo" class="description"></p>
					<p class="clinica-modal-actions">
						<button class="button button-primary" id="cm-salvar">Salvar</button>
						<a class="button clinica-wa" id="cm-wa" target="_blank" rel="noopener" style="display:none">Lembrar no WhatsApp</a>
						<button class="button" id="cm-abrir" style="display:none">Abrir ficha</button>
						<button class="button-link" id="cm-fechar">Cancelar</button>
					</p>
				</div>
			</div>
		</div>
		<?php
	}

	/* ------------------------------- AJAX -------------------------------- */

	private static function checar_nonce() {
		if ( ! check_ajax_referer( 'clinica_agenda', 'nonce', false ) || ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'msg' => 'Permissão negada.' ), 403 );
		}
	}

	public static function ajax_eventos() {
		self::checar_nonce();

		$prof_filtro = (int) ( $_GET['prof'] ?? 0 );

		$meta = array();
		if ( $prof_filtro ) {
			$meta[] = array( 'key' => '_profissional_id', 'value' => $prof_filtro );
		}

		$posts = get_posts( array(
			'post_type'      => 'clinica_agend',
			'posts_per_page' => -1,
			'post_status'    => 'publish',
			'meta_query'     => $meta,
		) );

		$eventos = array();
		foreach ( $posts as $p ) {
			$dh = get_post_meta( $p->ID, '_data_hora', true );
			if ( ! $dh ) {
				continue;
			}
			$status  = get_post_meta( $p->ID, '_status', true ) ?: 'agendado';
			$cli     = (int) get_post_meta( $p->ID, '_cliente_id', true );
			$proc    = (int) get_post_meta( $p->ID, '_procedimento_id', true );
			$prof    = (int) get_post_meta( $p->ID, '_profissional_id', true );
			$cor     = Clinica_Meta_Agendamento::CORES[ $status ] ?? '#2271b1';

			$wa = '';
			if ( $cli ) {
				list( $dia_br, $hora_br ) = Clinica_Data::iso_para_br_datahora( $dh );
				$msg = sprintf(
					'Olá %s, tudo bem? Aqui é da %s, confirmando seu horário em %s às %s. Qualquer coisa, é só avisar.',
					get_the_title( $cli ),
					get_bloginfo( 'name' ),
					$dia_br,
					$hora_br
				);
				$wa = Clinica_Whatsapp::link( $cli, $msg );
			}

			$eventos[] = array(
				'id'    => $p->ID,
				'title' => ( $cli ? get_the_title( $cli ) : '—' ) . ' · ' . ( $proc ? get_the_title( $proc ) : '—' ),
				'start' => $dh,
				'color' => $cor,
				'extendedProps' => array(
					'cliente' => $cli,
					'proc'    => $proc,
					'prof'    => $prof,
					'status'  => $status,
					'wa'      => $wa,
				),
			);
		}

		wp_send_json_success( $eventos );
	}

	public static function ajax_salvar_evento() {
		self::checar_nonce();

		$id      = (int) ( $_POST['id'] ?? 0 );
		$cliente = (int) ( $_POST['cliente'] ?? 0 );
		$proc    = (int) ( $_POST['proc'] ?? 0 );
		$prof    = (int) ( $_POST['prof'] ?? 0 );
		$dh      = Clinica_Data::br_para_iso_datahora(
			$_POST['data'] ?? '',
			$_POST['hora'] ?? ''
		);
		$status  = sanitize_text_field( $_POST['status'] ?? 'agendado' );

		if ( ! array_key_exists( $status, Clinica_Meta_Agendamento::STATUS ) ) {
			$status = 'agendado';
		}
		if ( ! $cliente || ! $proc || ! $dh ) {
			wp_send_json_error( array( 'msg' => 'Cliente, procedimento e data/hora são obrigatórios.' ) );
		}

		// Validação de propriedade: verificar se o usuário tem permissão para editar os posts relacionados
		if ( $id && ! current_user_can( 'edit_post', $id ) ) {
			wp_send_json_error( array( 'msg' => 'Permissão negada para editar este agendamento.' ), 403 );
		}
		if ( $cliente && ! current_user_can( 'edit_post', $cliente ) ) {
			wp_send_json_error( array( 'msg' => 'Permissão negada: cliente inválido.' ), 403 );
		}
		if ( $proc && ! current_user_can( 'edit_post', $proc ) ) {
			wp_send_json_error( array( 'msg' => 'Permissão negada: procedimento inválido.' ), 403 );
		}
		if ( $prof && ! current_user_can( 'edit_post', $prof ) ) {
			wp_send_json_error( array( 'msg' => 'Permissão negada: profissional inválido.' ), 403 );
		}

		$titulo = sprintf(
			'%s · %s · %s',
			get_the_title( $cliente ),
			get_the_title( $proc ),
			date_i18n( 'd/m H:i', strtotime( $dh ) )
		);

		if ( $id ) {
			wp_update_post( array( 'ID' => $id, 'post_title' => $titulo ) );
		} else {
			$id = wp_insert_post( array(
				'post_type'   => 'clinica_agend',
				'post_status' => 'publish',
				'post_title'  => $titulo,
			) );
		}
		if ( is_wp_error( $id ) || ! $id ) {
			wp_send_json_error( array( 'msg' => 'Falha ao salvar.' ) );
		}

		update_post_meta( $id, '_cliente_id', $cliente );
		update_post_meta( $id, '_procedimento_id', $proc );
		update_post_meta( $id, '_profissional_id', $prof );
		update_post_meta( $id, '_data_hora', $dh );
		update_post_meta( $id, '_status', $status );

		$resultado = Clinica_Modulos::ativo( 'pacotes' )
			? Clinica_Pacote_Service::aplicar_status( $id, $status )
			: array( 'status' => 'sem_pacotes' );

		wp_send_json_success( array( 'id' => $id, 'consumo' => $resultado ) );
	}

	public static function ajax_set_status() {
		self::checar_nonce();

		$id     = (int) ( $_POST['id'] ?? 0 );
		$status = sanitize_text_field( $_POST['status'] ?? '' );

		if ( ! $id || ! array_key_exists( $status, Clinica_Meta_Agendamento::STATUS ) ) {
			wp_send_json_error( array( 'msg' => 'Dados inválidos.' ) );
		}

		// Validação de propriedade: verificar permissão para editar o agendamento
		if ( ! current_user_can( 'edit_post', $id ) ) {
			wp_send_json_error( array( 'msg' => 'Permissão negada para alterar este agendamento.' ), 403 );
		}

		update_post_meta( $id, '_status', $status );
		$resultado = Clinica_Modulos::ativo( 'pacotes' )
			? Clinica_Pacote_Service::aplicar_status( $id, $status )
			: array( 'status' => 'sem_pacotes' );

		wp_send_json_success( array(
			'status'  => $status,
			'cor'     => Clinica_Meta_Agendamento::CORES[ $status ] ?? '#2271b1',
			'consumo' => $resultado,
		) );
	}
}
