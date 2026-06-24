<?php
/**
 * Consultas compartilhadas por Comissões e Inteligência.
 * Base de tudo: atendimentos com status "compareceu" no período.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Clinica_Relatorios_Service {

	/** Atendimentos (status compareceu) no período, com proc/prof/cliente/data. */
	public static function atendimentos( $de, $ate ) {
		global $wpdb;
		$sql = "SELECT p.ID AS id,
				pr.meta_value AS proc,
				pf.meta_value AS prof,
				cl.meta_value AS cliente,
				dh.meta_value AS dh
			FROM {$wpdb->posts} p
			JOIN {$wpdb->postmeta} st ON st.post_id = p.ID AND st.meta_key = '_status' AND st.meta_value = 'compareceu'
			JOIN {$wpdb->postmeta} dh ON dh.post_id = p.ID AND dh.meta_key = '_data_hora'
			LEFT JOIN {$wpdb->postmeta} pr ON pr.post_id = p.ID AND pr.meta_key = '_procedimento_id'
			LEFT JOIN {$wpdb->postmeta} pf ON pf.post_id = p.ID AND pf.meta_key = '_profissional_id'
			LEFT JOIN {$wpdb->postmeta} cl ON cl.post_id = p.ID AND cl.meta_key = '_cliente_id'
			WHERE p.post_type = 'clinica_agend' AND p.post_status = 'publish'
			  AND dh.meta_value >= %s AND dh.meta_value <= %s";
		return $wpdb->get_results( $wpdb->prepare( $sql, $de, $ate . 'T23:59' ) );
	}

	/** Mapa id_procedimento => preço (float). */
	public static function precos() {
		$map = array();
		$ids = get_posts( array( 'post_type' => 'clinica_proc', 'posts_per_page' => -1, 'post_status' => 'publish', 'fields' => 'ids' ) );
		foreach ( $ids as $id ) {
			$map[ (int) $id ] = (float) get_post_meta( $id, '_preco', true );
		}
		return $map;
	}
}
