<?php
/**
 * Conversão entre o formato brasileiro (exibido na tela) e o ISO (armazenado).
 *
 * REGRA: a UI fala dd/mm/aaaa; o banco guarda aaaa-mm-dd (ou aaaa-mm-ddTHH:MM).
 * O ISO é obrigatório no armazenamento porque a validade e a ordenação FIFO
 * comparam datas como texto — só funciona com aaaa-mm-dd.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Clinica_Data {

	/**
	 * Janela de atendimento da clínica — fonte única usada pela lista de
	 * horários do agendamento E pela grade do calendário. Altere aqui e os
	 * dois lugares acompanham.
	 */
	const HORA_INICIO = 6;   // 06:00
	const HORA_FIM    = 22;  // 22:00
	const HORA_PASSO  = 15;  // intervalo entre horários, em minutos

	/** "19/06/2026" -> "2026-06-19" (ou '' se inválido/vazio). */
	public static function br_para_iso_data( $br ) {
		$br = trim( (string) $br );
		if ( '' === $br ) {
			return '';
		}
		$d      = DateTime::createFromFormat( '!d/m/Y', $br );
		$errors = DateTime::getLastErrors();
		if ( ! $d || ( $errors && ( $errors['warning_count'] || $errors['error_count'] ) ) ) {
			return '';
		}
		return $d->format( 'Y-m-d' );
	}

	/** "2026-06-19" -> "19/06/2026" (ou '' se vazio). */
	public static function iso_para_br_data( $iso ) {
		$iso = trim( (string) $iso );
		if ( '' === $iso ) {
			return '';
		}
		$ts = strtotime( substr( $iso, 0, 10 ) );
		return $ts ? date( 'd/m/Y', $ts ) : '';
	}

	/**
	 * Combina data BR + hora ("19/06/2026", "14:30") -> "2026-06-19T14:30".
	 * Hora vazia vira 00:00. Data inválida -> ''.
	 */
	public static function br_para_iso_datahora( $data_br, $hora = '' ) {
		$iso_data = self::br_para_iso_data( $data_br );
		if ( '' === $iso_data ) {
			return '';
		}
		$hora = trim( (string) $hora );
		if ( ! preg_match( '/^\d{1,2}:\d{2}$/', $hora ) ) {
			$hora = '00:00';
		}
		// Normaliza para HH:MM.
		list( $h, $m ) = array_pad( explode( ':', $hora ), 2, '00' );
		$hora          = sprintf( '%02d:%02d', (int) $h, (int) $m );
		return $iso_data . 'T' . $hora;
	}

	/** "2026-06-19T14:30" -> ["19/06/2026", "14:30"]. */
	public static function iso_para_br_datahora( $iso ) {
		$iso = trim( (string) $iso );
		if ( '' === $iso ) {
			return array( '', '' );
		}
		$ts = strtotime( $iso );
		if ( ! $ts ) {
			return array( '', '' );
		}
		return array( date( 'd/m/Y', $ts ), date( 'H:i', $ts ) );
	}

	/**
	 * Opções <option> de horário (de 06:00 a 22:00, de 15 em 15 min).
	 * Se $selecionada não estiver na grade (horário antigo), injeta-a para não se perder.
	 */
	public static function opcoes_hora( $selecionada = '' ) {
		$selecionada = trim( (string) $selecionada );
		$slots = array();
		for ( $m = self::HORA_INICIO * 60; $m <= self::HORA_FIM * 60; $m += self::HORA_PASSO ) {
			$slots[] = sprintf( '%02d:%02d', intdiv( $m, 60 ), $m % 60 );
		}
		$out = '<option value="">--:--</option>';
		if ( '' !== $selecionada && ! in_array( $selecionada, $slots, true ) ) {
			$out .= '<option value="' . esc_attr( $selecionada ) . '" selected>' . esc_html( $selecionada ) . '</option>';
		}
		foreach ( $slots as $s ) {
			$out .= '<option value="' . esc_attr( $s ) . '"' . ( $s === $selecionada ? ' selected' : '' ) . '>' . esc_html( $s ) . '</option>';
		}
		return $out;
	}
}
