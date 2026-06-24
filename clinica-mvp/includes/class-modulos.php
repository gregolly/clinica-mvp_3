<?php
/**
 * Clinica_Modulos — liga/desliga funcionalidades conforme o contrato do cliente.
 *
 * Só os módulos ativos carregam (CPTs, menus, telas). A configuração fica numa
 * tela protegida pela capability 'clinica_gerenciar_modulos', concedida apenas
 * a quem ATIVA o plugin (você) — ou ao e-mail definido em CLINICA_VENDOR_EMAIL.
 *
 * IMPORTANTE (honestidade): num site que o cliente administra, um Administrador
 * pode reconceder capabilities ou editar arquivos. Esta trava IMPEDE o acesso
 * casual e some o menu para os demais, mas não é à prova de um admin determinado.
 * Controle real exige papel restrito (cliente sem conta de admin) ou hospedagem
 * própria (Multisite, você como Super Admin).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Clinica_Modulos {

	const OPTION = 'clinica_modulos';
	const CAP    = 'clinica_gerenciar_modulos';

	/** Catálogo de módulos. 'core' = sempre ligado; 'deps' = exige outros. */
	public static function definicoes() {
		return array(
			'clientes' => array(
				'label'     => 'Clientes',
				'descricao' => 'Cadastro de clientes e procedimentos. Base do sistema, sempre ativa.',
				'core'      => true,
				'deps'      => array(),
			),
			'pacotes' => array(
				'label'     => 'Pacotes',
				'descricao' => 'Venda e consumo de sessões (FIFO, estorno, a receber por pacote).',
				'core'      => false,
				'deps'      => array( 'clientes' ),
			),
			'agenda' => array(
				'label'     => 'Agenda',
				'descricao' => 'Profissionais e agendamento manual com calendário. Consome do pacote se o módulo Pacotes estiver ativo.',
				'core'      => false,
				'deps'      => array( 'clientes' ),
			),
			'fotos' => array(
				'label'     => 'Fotos antes/depois',
				'descricao' => 'Registro fotográfico com consentimento (LGPD).',
				'core'      => false,
				'deps'      => array( 'clientes' ),
			),
			'anamnese' => array(
				'label'     => 'Anamnese',
				'descricao' => 'Ficha de saúde do cliente (histórico, alergias, contraindicações) no cadastro.',
				'core'      => false,
				'deps'      => array( 'clientes' ),
			),
			'financeiro' => array(
				'label'     => 'Financeiro',
				'descricao' => 'Pagamentos, a receber, despesas e painel por período.',
				'core'      => false,
				'deps'      => array( 'clientes' ),
			),
			'operacao' => array(
				'label'     => 'Operação',
				'descricao' => 'Comissão por profissional e controle de estoque de produtos.',
				'core'      => false,
				'deps'      => array( 'clientes' ),
			),
			'relatorios' => array(
				'label'     => 'Inteligência (relatórios)',
				'descricao' => 'Painel: procedimentos que mais vendem, retorno de clientes e faturamento por profissional.',
				'core'      => false,
				'deps'      => array( 'clientes' ),
			),
		);
	}

	/** Estado salvo. Padrão (sem opção): tudo ligado — não quebra instalações existentes. */
	public static function salvos() {
		$o = get_option( self::OPTION, null );
		if ( ! is_array( $o ) ) {
			$o = array();
			foreach ( self::definicoes() as $id => $d ) {
				$o[ $id ] = true;
			}
		}
		return $o;
	}

	/** Um módulo está ativo? (core sempre; senão precisa estar ligado E ter as deps ativas) */
	public static function ativo( $id ) {
		$defs = self::definicoes();
		if ( ! isset( $defs[ $id ] ) ) {
			return false;
		}
		if ( ! empty( $defs[ $id ]['core'] ) ) {
			return true;
		}
		$salvos = self::salvos();
		if ( empty( $salvos[ $id ] ) ) {
			return false;
		}
		foreach ( $defs[ $id ]['deps'] as $dep ) {
			if ( ! self::ativo( $dep ) ) {
				return false;
			}
		}
		return true;
	}

	public static function salvar( array $ativos ) {
		$novo = array();
		foreach ( self::definicoes() as $id => $d ) {
			$novo[ $id ] = ! empty( $d['core'] ) ? true : in_array( $id, $ativos, true );
		}
		update_option( self::OPTION, $novo );
	}

	/* ---------------------------------------------------------------------
	 * Carregamento condicional
	 * ------------------------------------------------------------------- */

	/** Registra os CPTs dos módulos ativos (chamado no hook 'init'). */
	public static function registrar_cpts() {
		Clinica_CPTs::registrar_clientes(); // core
		if ( self::ativo( 'pacotes' ) ) {
			Clinica_CPTs::registrar_pacotes();
		}
		if ( self::ativo( 'agenda' ) ) {
			Clinica_CPTs::registrar_agenda();
		}
		if ( self::ativo( 'fotos' ) ) {
			Clinica_CPTs::registrar_fotos();
		}
		if ( self::ativo( 'operacao' ) ) {
			Clinica_CPTs::registrar_produtos();
		}
	}

	/** Inicializa as telas/metaboxes dos módulos ativos (no 'plugins_loaded'). */
	public static function boot() {
		Clinica_Meta_Cliente::init(); // core
		if ( self::ativo( 'pacotes' ) ) {
			Clinica_Meta_Pacote::init();
			Clinica_Resgate_Page::init();
		}
		if ( self::ativo( 'agenda' ) ) {
			Clinica_Meta_Profissional::init();
			Clinica_Meta_Agendamento::init();
			Clinica_Agenda_Page::init();
		}
		if ( self::ativo( 'fotos' ) ) {
			Clinica_Fotos::init();
		}
		if ( self::ativo( 'anamnese' ) ) {
			Clinica_Anamnese::init();
		}
		if ( self::ativo( 'financeiro' ) ) {
			Clinica_Financeiro_Page::init();
		}

		// Valor do procedimento é necessário para comissão e relatórios.
		if ( self::ativo( 'operacao' ) || self::ativo( 'relatorios' ) ) {
			Clinica_Meta_Procedimento::init();
		}
		if ( self::ativo( 'operacao' ) ) {
			Clinica_Estoque::init();
			Clinica_Comissao_Page::init();
		}
		if ( self::ativo( 'relatorios' ) ) {
			Clinica_Relatorios_Page::init();
		}

		// Exportação fica SEMPRE disponível (portabilidade de dados — não é
		// um módulo que o vendor possa desligar para prender o cliente).
		Clinica_Export::init();

		// Tela de configuração de módulos (sempre registrada; visível só ao vendor).
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_clinica_salvar_modulos', array( __CLASS__, 'handle_salvar' ) );
	}

	/* ---------------------------------------------------------------------
	 * Acesso do vendor
	 * ------------------------------------------------------------------- */

	/** Concede a capability ao usuário (usado na ativação). */
	public static function conceder_vendor( $user_id ) {
		$user = get_userdata( $user_id );
		if ( $user ) {
			$user->add_cap( self::CAP );
			update_option( 'clinica_vendor_user', (int) $user_id );
		}
	}

	/** Só o vendor enxerga e altera os módulos. */
	public static function eh_vendor() {
		// No Multisite, o "vendor" é o super admin da rede (você, que hospeda).
		// O administrador de cada subsite (a clínica) NÃO controla os módulos.
		if ( is_multisite() && is_super_admin() ) {
			return true;
		}
		if ( defined( 'CLINICA_VENDOR_EMAIL' ) ) {
			$u = wp_get_current_user();
			if ( $u && $u->exists() && strtolower( $u->user_email ) === strtolower( CLINICA_VENDOR_EMAIL ) ) {
				return true;
			}
		}
		return current_user_can( self::CAP );
	}

	/* ---------------------------------------------------------------------
	 * Tela
	 * ------------------------------------------------------------------- */

	public static function menu() {
		if ( ! self::eh_vendor() ) {
			return;
		}
		add_submenu_page(
			'edit.php?post_type=clinica_cliente',
			'Módulos',
			'Módulos',
			'read', // a visibilidade real é controlada por eh_vendor() acima
			'clinica-modulos',
			array( __CLASS__, 'render' )
		);
	}

	public static function render() {
		if ( ! self::eh_vendor() ) {
			wp_die( 'Sem permissão.' );
		}
		$salvos = self::salvos();
		if ( isset( $_GET['ok'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>Módulos atualizados.</p></div>';
		}
		?>
		<div class="wrap">
			<h1>Módulos</h1>
			<p class="description">Ative apenas o que o cliente contratou. Esta tela é visível somente para você.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'clinica_salvar_modulos' ); ?>
				<input type="hidden" name="action" value="clinica_salvar_modulos">
				<table class="widefat clinica-modulos">
					<thead><tr><th style="width:60px">Ativo</th><th>Módulo</th><th>Descrição</th></tr></thead>
					<tbody>
					<?php foreach ( self::definicoes() as $id => $d ) :
						$core    = ! empty( $d['core'] );
						$marcado = $core || ! empty( $salvos[ $id ] );
						?>
						<tr>
							<td>
								<input type="checkbox" name="modulos[]" value="<?php echo esc_attr( $id ); ?>"
									<?php checked( $marcado ); ?> <?php disabled( $core ); ?>>
								<?php if ( $core ) : ?>
									<input type="hidden" name="modulos[]" value="<?php echo esc_attr( $id ); ?>">
								<?php endif; ?>
							</td>
							<td><strong><?php echo esc_html( $d['label'] ); ?></strong>
								<?php echo $core ? ' <span class="description">(base)</span>' : ''; ?>
								<?php if ( ! empty( $d['deps'] ) ) : ?>
									<br><span class="description">requer: <?php echo esc_html( implode( ', ', $d['deps'] ) ); ?></span>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( $d['descricao'] ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<p><button class="button button-primary">Salvar módulos</button></p>
			</form>
		</div>
		<?php
	}

	public static function handle_salvar() {
		check_admin_referer( 'clinica_salvar_modulos' );
		if ( ! self::eh_vendor() ) {
			wp_die( 'Sem permissão.' );
		}
		$ativos = isset( $_POST['modulos'] ) && is_array( $_POST['modulos'] )
			? array_map( 'sanitize_key', $_POST['modulos'] )
			: array();
		self::salvar( $ativos );
		flush_rewrite_rules();
		wp_safe_redirect( admin_url( 'edit.php?post_type=clinica_cliente&page=clinica-modulos&ok=1' ) );
		exit;
	}
}
