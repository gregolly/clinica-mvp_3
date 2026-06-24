/* Clínica MVP — máscaras de entrada (data, valor, telefone) no padrão brasileiro.
 * Uso: <input data-clinica-mask="data|valor|telefone"> */
( function () {
	'use strict';

	function soDigitos( v ) { return ( v || '' ).replace( /\D/g, '' ); }

	// dd/mm/aaaa
	function mascaraData( v ) {
		var d = soDigitos( v ).slice( 0, 8 );
		var out = d.slice( 0, 2 );
		if ( d.length >= 3 ) { out += '/' + d.slice( 2, 4 ); }
		if ( d.length >= 5 ) { out += '/' + d.slice( 4, 8 ); }
		return out;
	}

	// 1.000,00  (baseado em centavos: os dois últimos dígitos são os centavos)
	function mascaraValor( v ) {
		var d = soDigitos( v ).replace( /^0+(?=\d)/, '' );
		while ( d.length < 3 ) { d = '0' + d; }
		var cents = d.slice( -2 );
		var inteiro = d.slice( 0, -2 ).replace( /\B(?=(\d{3})+(?!\d))/g, '.' );
		return inteiro + ',' + cents;
	}

	// (dd) 9 9999-9999 (celular) ou (dd) 9999-9999 (fixo)
	function mascaraTelefone( v ) {
		var d = soDigitos( v ).slice( 0, 11 );
		if ( ! d ) { return ''; }
		var out = '(' + d.slice( 0, 2 );
		if ( d.length >= 2 ) { out += ') '; }
		if ( d.length <= 10 ) {
			if ( d.length > 2 ) { out += d.slice( 2, 6 ); }
			if ( d.length > 6 ) { out += '-' + d.slice( 6, 10 ); }
		} else {
			out += d.slice( 2, 3 );
			if ( d.length > 3 ) { out += ' ' + d.slice( 3, 7 ); }
			if ( d.length > 7 ) { out += '-' + d.slice( 7, 11 ); }
		}
		return out;
	}

	var mascaras = { data: mascaraData, valor: mascaraValor, telefone: mascaraTelefone };

	function aplicar( el ) {
		if ( ! el || el.dataset.clinicaMaskOn ) { return; }
		var fn = mascaras[ el.getAttribute( 'data-clinica-mask' ) ];
		if ( ! fn ) { return; }
		el.dataset.clinicaMaskOn = '1';
		if ( el.value ) { el.value = fn( el.value ); } // formata valor inicial
		el.addEventListener( 'input', function () {
			var distFim = el.value.length - el.selectionStart;
			el.value = fn( el.value );
			var pos = el.value.length - distFim;
			if ( pos >= 0 && pos <= el.value.length ) {
				el.selectionStart = el.selectionEnd = pos;
			}
		} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		document.querySelectorAll( 'input[data-clinica-mask]' ).forEach( aplicar );
	} );

	// Exposto para campos criados dinamicamente (ex.: modal da agenda).
	window.clinicaAplicarMascara = aplicar;
	window.clinicaAplicarMascaraData = aplicar; // compatibilidade
} )();
