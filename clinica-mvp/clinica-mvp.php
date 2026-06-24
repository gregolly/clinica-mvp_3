<?php
/**
 * Plugin Name: Clínica MVP
 * Description: Gestão mínima para clínica de estética — cadastro de clientes, controle de pacotes (venda e consumo de sessões) e agenda manual.
 * Version: 0.5.0
 * Author: —
 * Text Domain: clinica-mvp
 *
 * Filosofia do MVP:
 *  - O coração é o controle de pacotes. Consumo de sessão é registrado em uma
 *    tabela de MOVIMENTAÇÕES (não em um contador), o que dá auditoria, estorno
 *    e idempotência de graça.
 *  - Telefone é usado para BUSCA e ALERTA DE DUPLICATA, nunca como chave.
 *    A identidade real do cliente é o post_id do WordPress.
 *  - Pacote esgotado AVISA, não bloqueia (evita agendamento-fantasma na recepção).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Acesso direto bloqueado.
}

define( 'CLINICA_MVP_VERSION', '0.5.0' );
define( 'CLINICA_MVP_DB_VERSION', 2 );
define( 'CLINICA_MVP_PATH', plugin_dir_path( __FILE__ ) );
define( 'CLINICA_MVP_URL', plugin_dir_url( __FILE__ ) );
define( 'CLINICA_MVP_TABELA_MOV', 'clinica_movimentacoes' );
define( 'CLINICA_MVP_TABELA_FIN', 'clinica_financeiro' );

require_once CLINICA_MVP_PATH . 'includes/class-cpts.php';
require_once CLINICA_MVP_PATH . 'includes/class-modulos.php';
require_once CLINICA_MVP_PATH . 'includes/class-data.php';
require_once CLINICA_MVP_PATH . 'includes/class-pacote-service.php';
require_once CLINICA_MVP_PATH . 'includes/class-financeiro-service.php';
require_once CLINICA_MVP_PATH . 'includes/class-meta-cliente.php';
require_once CLINICA_MVP_PATH . 'includes/class-meta-pacote.php';
require_once CLINICA_MVP_PATH . 'includes/class-meta-profissional.php';
require_once CLINICA_MVP_PATH . 'includes/class-meta-agendamento.php';
require_once CLINICA_MVP_PATH . 'includes/class-agenda-page.php';
require_once CLINICA_MVP_PATH . 'includes/class-financeiro-page.php';
require_once CLINICA_MVP_PATH . 'includes/class-export.php';
require_once CLINICA_MVP_PATH . 'includes/class-fotos.php';
require_once CLINICA_MVP_PATH . 'includes/class-whatsapp.php';
require_once CLINICA_MVP_PATH . 'includes/class-resgate-page.php';
require_once CLINICA_MVP_PATH . 'includes/class-anamnese.php';
require_once CLINICA_MVP_PATH . 'includes/class-meta-procedimento.php';
require_once CLINICA_MVP_PATH . 'includes/class-estoque.php';
require_once CLINICA_MVP_PATH . 'includes/class-relatorios-service.php';
require_once CLINICA_MVP_PATH . 'includes/class-comissao-page.php';
require_once CLINICA_MVP_PATH . 'includes/class-relatorios-page.php';

/**
 * Cria/atualiza as tabelas do plugin.
 *  - movimentações: saldo de pacotes derivado (consumo/estorno).
 *  - financeiro: receitas e despesas, base do painel financeiro.
 */
function clinica_mvp_criar_tabelas() {
	global $wpdb;
	$charset_collate = $wpdb->get_charset_collate();
	$mov = $wpdb->prefix . CLINICA_MVP_TABELA_MOV;
	$fin = $wpdb->prefix . CLINICA_MVP_TABELA_FIN;

	$sql_mov = "CREATE TABLE {$mov} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		pacote_id BIGINT UNSIGNED NOT NULL,
		agendamento_id BIGINT UNSIGNED DEFAULT NULL,
		tipo VARCHAR(20) NOT NULL,
		quantidade INT NOT NULL DEFAULT 1,
		data DATETIME NOT NULL,
		observacao TEXT NULL,
		PRIMARY KEY  (id),
		KEY pacote_id (pacote_id),
		KEY agendamento_id (agendamento_id)
	) {$charset_collate};";

	$sql_fin = "CREATE TABLE {$fin} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		tipo VARCHAR(10) NOT NULL,
		categoria VARCHAR(40) NOT NULL,
		valor DECIMAL(10,2) NOT NULL DEFAULT 0,
		data DATE NOT NULL,
		forma VARCHAR(30) NULL,
		cliente_id BIGINT UNSIGNED DEFAULT NULL,
		pacote_id BIGINT UNSIGNED DEFAULT NULL,
		agendamento_id BIGINT UNSIGNED DEFAULT NULL,
		observacao TEXT NULL,
		created_at DATETIME NOT NULL,
		PRIMARY KEY  (id),
		KEY tipo (tipo),
		KEY data (data),
		KEY pacote_id (pacote_id),
		KEY cliente_id (cliente_id)
	) {$charset_collate};";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql_mov );
	dbDelta( $sql_fin );

	update_option( 'clinica_mvp_db_version', CLINICA_MVP_DB_VERSION );
}

function clinica_mvp_ativar() {
	clinica_mvp_criar_tabelas();
	// Quem ativa o plugin (você) recebe o controle dos módulos.
	Clinica_Modulos::conceder_vendor( get_current_user_id() );
	Clinica_Modulos::registrar_cpts();
	flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'clinica_mvp_ativar' );

/**
 * Upgrade para instalações que já tinham o plugin: cria tabelas novas
 * (ex.: financeiro) sem precisar reativar.
 */
add_action( 'admin_init', function () {
	if ( (int) get_option( 'clinica_mvp_db_version', 0 ) < CLINICA_MVP_DB_VERSION ) {
		clinica_mvp_criar_tabelas();
	}
} );

function clinica_mvp_desativar() {
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'clinica_mvp_desativar' );

/**
 * Inicialização.
 */
add_action( 'init', array( 'Clinica_Modulos', 'registrar_cpts' ) );

add_action( 'plugins_loaded', function () {
	Clinica_Modulos::boot();
} );

/**
 * CSS/JS do admin.
 */
add_action( 'admin_enqueue_scripts', function ( $hook ) {
	wp_enqueue_style(
		'clinica-mvp-admin',
		CLINICA_MVP_URL . 'assets/admin.css',
		array(),
		CLINICA_MVP_VERSION
	);
	wp_enqueue_script(
		'clinica-mvp-mask',
		CLINICA_MVP_URL . 'assets/mask.js',
		array(),
		CLINICA_MVP_VERSION,
		true
	);
} );
