<?php
/**
 * Profissional: no MVP é só nome (título) + uma cor para a agenda.
 * Sem login, sem detecção de conflito de horário — isso fica para depois.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Clinica_Meta_Profissional {

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'metaboxes' ) );
		add_action( 'save_post_clinica_prof', array( __CLASS__, 'salvar' ), 10, 2 );
	}

	public static function metaboxes() {
		add_meta_box(
			'clinica_prof_cor',
			'Cor na agenda',
			array( __CLASS__, 'render' ),
			'clinica_prof',
			'side',
			'high'
		);
	}

	public static function render( $post ) {
		wp_nonce_field( 'clinica_prof', 'clinica_prof_nonce' );
		$cor = get_post_meta( $post->ID, '_cor', true ) ?: '#2271b1';
		echo '<p><input type="color" name="clinica_prof_cor" value="' . esc_attr( $cor ) . '"> ';
		echo '<span class="description">Usada como referência visual (a agenda colore por status no MVP).</span></p>';

		if ( Clinica_Modulos::ativo( 'operacao' ) ) {
			$com = get_post_meta( $post->ID, '_comissao', true );
			echo '<p><label>Comissão (%)<br><input type="number" name="clinica_prof_comissao" value="' . esc_attr( $com ) . '" min="0" max="100" step="0.5" style="width:90px"></label>';
			echo '<br><span class="description">Aplicada sobre o valor dos procedimentos atendidos (módulo Operação).</span></p>';
		}
	}

	public static function salvar( $post_id ) {
		if ( ! isset( $_POST['clinica_prof_nonce'] ) ||
			 ! wp_verify_nonce( $_POST['clinica_prof_nonce'], 'clinica_prof' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$cor = sanitize_hex_color( $_POST['clinica_prof_cor'] ?? '' ) ?: '#2271b1';
		update_post_meta( $post_id, '_cor', $cor );

		if ( Clinica_Modulos::ativo( 'operacao' ) && isset( $_POST['clinica_prof_comissao'] ) ) {
			$c = (float) str_replace( ',', '.', $_POST['clinica_prof_comissao'] );
			$c = max( 0, min( 100, $c ) );
			update_post_meta( $post_id, '_comissao', $c );
		}
	}
}
