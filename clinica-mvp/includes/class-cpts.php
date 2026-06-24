<?php
/**
 * Registro dos Custom Post Types, agrupados por módulo.
 *
 * Cada módulo registra apenas os seus tipos:
 *  - clientes (core): clinica_cliente, clinica_proc (procedimento)
 *  - pacotes:         clinica_pacote
 *  - agenda:          clinica_prof (profissional), clinica_agend (agendamento)
 *  - fotos:           clinica_foto
 *
 * Clinica_Modulos decide quais grupos chamar, conforme os módulos ativos.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Clinica_CPTs {

	/** Registra todos (usado como fallback). */
	public static function registrar() {
		self::registrar_clientes();
		self::registrar_pacotes();
		self::registrar_agenda();
		self::registrar_fotos();
	}

	/* ----------------------------- Clientes (core) ----------------------- */

	public static function registrar_clientes() {
		register_post_type( 'clinica_cliente', array(
			'labels'       => array(
				'name'          => 'Clientes',
				'singular_name' => 'Cliente',
				'add_new'       => 'Novo cliente',
				'add_new_item'  => 'Novo cliente',
				'edit_item'     => 'Editar cliente',
				'search_items'  => 'Buscar clientes',
				'not_found'     => 'Nenhum cliente encontrado',
				'menu_name'     => 'Clientes',
			),
			'public'          => false,
			'show_ui'         => true,
			'show_in_menu'    => true,
			'menu_icon'       => 'dashicons-id',
			'menu_position'   => 26,
			'supports'        => array( 'title' ),
			'capability_type' => 'post',
		) );

		register_post_type( 'clinica_proc', array(
			'labels'       => array(
				'name'          => 'Procedimentos',
				'singular_name' => 'Procedimento',
				'add_new_item'  => 'Novo procedimento',
				'menu_name'     => 'Procedimentos',
			),
			'public'          => false,
			'show_ui'         => true,
			'show_in_menu'    => 'edit.php?post_type=clinica_cliente',
			'supports'        => array( 'title' ),
			'capability_type' => 'post',
		) );
	}

	/* ----------------------------- Pacotes ------------------------------- */

	public static function registrar_pacotes() {
		register_post_type( 'clinica_pacote', array(
			'labels'       => array(
				'name'          => 'Pacotes',
				'singular_name' => 'Pacote',
				'add_new'       => 'Vender pacote',
				'add_new_item'  => 'Vender pacote',
				'edit_item'     => 'Editar pacote',
				'menu_name'     => 'Pacotes',
			),
			'public'          => false,
			'show_ui'         => true,
			'show_in_menu'    => 'edit.php?post_type=clinica_cliente',
			'menu_icon'       => 'dashicons-tickets-alt',
			'supports'        => array( 'title' ),
			'capability_type' => 'post',
		) );
	}

	/* ----------------------------- Agenda -------------------------------- */

	public static function registrar_produtos() {
		register_post_type( 'clinica_produto', array(
			'labels'       => array(
				'name'          => 'Estoque',
				'singular_name' => 'Produto',
				'add_new_item'  => 'Novo produto',
				'edit_item'     => 'Editar produto',
				'search_items'  => 'Buscar produtos',
				'menu_name'     => 'Estoque',
			),
			'public'          => false,
			'show_ui'         => true,
			'show_in_menu'    => 'edit.php?post_type=clinica_cliente',
			'supports'        => array( 'title' ),
			'capability_type' => 'post',
		) );
	}

	public static function registrar_agenda() {
		register_post_type( 'clinica_prof', array(
			'labels'       => array(
				'name'          => 'Profissionais',
				'singular_name' => 'Profissional',
				'add_new_item'  => 'Novo profissional',
				'menu_name'     => 'Profissionais',
			),
			'public'          => false,
			'show_ui'         => true,
			'show_in_menu'    => 'edit.php?post_type=clinica_cliente',
			'supports'        => array( 'title' ),
			'capability_type' => 'post',
		) );

		register_post_type( 'clinica_agend', array(
			'labels'       => array(
				'name'          => 'Agendamentos',
				'singular_name' => 'Agendamento',
				'add_new_item'  => 'Novo agendamento',
				'edit_item'     => 'Editar agendamento',
				'menu_name'     => 'Agendamentos',
			),
			'public'          => false,
			'show_ui'         => true,
			'show_in_menu'    => 'edit.php?post_type=clinica_cliente',
			'supports'        => array( 'title' ),
			'capability_type' => 'post',
		) );
	}

	/* ----------------------------- Fotos --------------------------------- */

	public static function registrar_fotos() {
		register_post_type( 'clinica_foto', array(
			'labels'       => array(
				'name'          => 'Fotos',
				'singular_name' => 'Registro fotográfico',
				'add_new'       => 'Novo registro',
				'add_new_item'  => 'Novo registro fotográfico',
				'edit_item'     => 'Editar registro fotográfico',
				'menu_name'     => 'Fotos',
			),
			'public'          => false,
			'show_ui'         => true,
			'show_in_menu'    => 'edit.php?post_type=clinica_cliente',
			'menu_icon'       => 'dashicons-camera',
			'supports'        => array( 'title' ),
			'capability_type' => 'post',
		) );
	}

	/* ----------------------------- Helpers ------------------------------- */

	/** Lista simples [ID => Nome] de um CPT, ordenada por título. */
	public static function opcoes( $post_type ) {
		$posts = get_posts( array(
			'post_type'      => $post_type,
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
			'post_status'    => 'publish',
		) );
		$out = array();
		foreach ( $posts as $p ) {
			$out[ $p->ID ] = $p->post_title;
		}
		return $out;
	}
}
