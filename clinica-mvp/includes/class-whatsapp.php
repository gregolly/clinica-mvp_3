<?php
/**
 * Monta links wa.me (WhatsApp) com mensagem pré-preenchida.
 * "De forma leve": não usa API — gera um link que a recepção clica e envia.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Clinica_Whatsapp {

	/** Número só com dígitos, com DDI 55 quando faltar. '' se não houver telefone. */
	public static function numero( $cliente_id ) {
		$num = preg_replace( '/\D/', '', (string) get_post_meta( $cliente_id, '_telefone_norm', true ) );
		if ( '' === $num ) {
			$num = preg_replace( '/\D/', '', (string) get_post_meta( $cliente_id, '_telefone', true ) );
		}
		if ( '' === $num ) {
			return '';
		}
		// Sem DDI (DDD + número = 10 ou 11 dígitos): prefixa 55.
		if ( strlen( $num ) <= 11 ) {
			$num = '55' . $num;
		}
		return $num;
	}

	/** URL wa.me com a mensagem pré-preenchida. '' se o cliente não tiver telefone. */
	public static function link( $cliente_id, $mensagem ) {
		$num = self::numero( $cliente_id );
		if ( '' === $num ) {
			return '';
		}
		// Sanitização da mensagem para prevenir XSS via parâmetros URL
		$mensagem_limpa = wp_strip_all_tags( $mensagem );
		return 'https://wa.me/' . $num . '?text=' . rawurlencode( $mensagem_limpa );
	}
}
