/* global jQuery, ajaxurl */
( function ( $ ) {
	'use strict';

	$( document ).on( 'click', '.clinica-pgto-btn', function ( e ) {
		e.preventDefault();
		var $btn = $( this );
		var dados = {
			action:    'clinica_fin_pagamento',
			nonce:     $( '#clinica-pg-nonce' ).val(),
			pacote_id: $btn.data( 'pacote' ),
			valor:     $( '#clinica-pg-valor' ).val(),
			data:      $( '#clinica-pg-data' ).val(),
			forma:     $( '#clinica-pg-forma' ).val()
		};

		if ( ! dados.valor ) {
			window.alert( 'Informe o valor do pagamento.' );
			return;
		}

		$btn.prop( 'disabled', true );
		$.post( ajaxurl, dados )
			.done( function ( resp ) {
				if ( resp && resp.success ) {
					$( '#clinica-pg-recebido' ).text( resp.data.recebido );
					$( '#clinica-pg-areceber' ).text( resp.data.areceber ).css( 'color', resp.data.areceber_cor );
					$( '#clinica-pg-lista' ).append(
						'<li>' + resp.data.pg_data + ' · ' + resp.data.pg_valor +
						' <span class="description">' + resp.data.pg_forma + '</span></li>'
					);
					$( '#clinica-pg-valor' ).val( '' );
					$( '#clinica-pg-msg' ).text( 'Pagamento registrado.' ).show();
				} else {
					window.alert( resp && resp.data && resp.data.msg ? resp.data.msg : 'Erro ao registrar.' );
				}
			} )
			.fail( function () {
				window.alert( 'Erro de comunicação ao registrar o pagamento.' );
			} )
			.always( function () {
				$btn.prop( 'disabled', false );
			} );
	} );
} )( jQuery );
