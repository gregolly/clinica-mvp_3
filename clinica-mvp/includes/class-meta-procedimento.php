<?php
/**
 * Valor do procedimento — base para comissão e relatórios.
 * (Procedimento no MVP era só o nome; aqui ganha um preço opcional.)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Clinica_Meta_Procedimento {

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'metabox' ) );
		add_action( 'save_post_clinica_proc', array( __CLASS__, 'salvar' ) );
		add_filter( 'manage_clinica_proc_posts_columns', array( __CLASS__, 'coluna' ) );
		add_action( 'manage_clinica_proc_posts_custom_column', array( __CLASS__, 'coluna_valor' ), 10, 2 );
	}

	public static function metabox() {
		add_meta_box( 'clinica_proc_preco', 'Valor do procedimento', array( __CLASS__, 'render' ), 'clinica_proc', 'side', 'high' );
	}

	public static function render( $post ) {
		wp_nonce_field( 'clinica_proc_salvar', 'clinica_proc_nonce' );
		$preco = get_post_meta( $post->ID, '_preco', true );
		$val   = ( '' !== $preco && null !== $preco ) ? number_format( (float) $preco, 2, ',', '.' ) : '';
		echo '<p><label>Valor (R$)<br><input type="text" name="clinica_proc_preco" value="' . esc_attr( $val ) . '" class="widefat" placeholder="0,00" data-clinica-mask="valor" inputmode="numeric"></label></p>';
		echo '<p class="description">Usado para calcular comissão e faturamento nos relatórios.</p>';
	}

	public static function salvar( $post_id ) {
		if ( ! isset( $_POST['clinica_proc_nonce'] ) || ! wp_verify_nonce( $_POST['clinica_proc_nonce'], 'clinica_proc_salvar' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		update_post_meta( $post_id, '_preco', Clinica_Financeiro_Service::parse_valor( $_POST['clinica_proc_preco'] ?? '' ) );
	}

	public static function coluna( $cols ) {
		$cols['preco'] = 'Valor';
		return $cols;
	}

	public static function coluna_valor( $col, $post_id ) {
		if ( 'preco' === $col ) {
			$p = get_post_meta( $post_id, '_preco', true );
			echo ( '' !== $p && null !== $p ) ? esc_html( Clinica_Financeiro_Service::formata_brl( $p ) ) : '—';
		}
	}
}
