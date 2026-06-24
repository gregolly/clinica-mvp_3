/* global jQuery, wp */
( function ( $ ) {
	'use strict';

	function idsDoCampo( $hidden ) {
		var v = ( $hidden.val() || '' ).trim();
		return v ? v.split( ',' ).filter( Boolean ) : [];
	}

	// A seleção do wp.media já traz os dados do anexo (inclusive as URLs das
	// miniaturas). Renderizamos direto daqui — sem fetch e sem esperar evento,
	// que era a causa das miniaturas em branco.
	function urlMiniatura( a ) {
		if ( a.sizes ) {
			if ( a.sizes.thumbnail ) { return a.sizes.thumbnail.url; }
			if ( a.sizes.medium ) { return a.sizes.medium.url; }
			if ( a.sizes.full ) { return a.sizes.full.url; }
		}
		return a.url || a.icon || '';
	}

	function adicionarThumb( $thumbs, id, url ) {
		$thumbs.find( '.clinica-vazio' ).remove();
		$( '<img class="clinica-thumb removivel" title="clique para remover">' )
			.attr( 'data-id', id )
			.attr( 'src', url )
			.appendTo( $thumbs );
	}

	function placeholderSeVazio( $thumbs ) {
		if ( ! $thumbs.find( '.clinica-thumb' ).length ) {
			$thumbs.html( '<span class="description clinica-vazio">—</span>' );
		}
	}

	$( document ).on( 'click', '.clinica-foto-add', function ( e ) {
		e.preventDefault();
		var target = $( this ).data( 'target' );
		var titulo = $( this ).data( 'titulo' ) || 'Selecionar fotos';
		var $hidden = $( '#' + target );
		var $thumbs = $( '.clinica-fotos-thumbs[data-target="' + target + '"]' );

		var frame = wp.media( {
			title: titulo,
			button: { text: 'Usar estas fotos' },
			multiple: true,
			library: { type: 'image' }
		} );

		// Ao abrir, deixa marcadas as fotos que já estão no registro — assim dá
		// para somar novas (ou desmarcar) sem perder as atuais, e fica claro que
		// é possível selecionar várias de uma vez.
		frame.on( 'open', function () {
			var selecao = frame.state().get( 'selection' );
			idsDoCampo( $hidden ).forEach( function ( id ) {
				var att = wp.media.attachment( id );
				att.fetch();
				selecao.add( att );
			} );
		} );

		// A seleção do modal é a fonte da verdade: reconstrói campo e miniaturas
		// a partir de tudo que ficou marcado (entram as novas, saem as desmarcadas).
		frame.on( 'select', function () {
			var sel = frame.state().get( 'selection' ).toJSON();
			var ids = [];
			$thumbs.empty();
			sel.forEach( function ( a ) {
				var sid = String( a.id );
				ids.push( sid );
				adicionarThumb( $thumbs, sid, urlMiniatura( a ) );
			} );
			$hidden.val( ids.join( ',' ) );
			placeholderSeVazio( $thumbs );
		} );

		frame.open();
	} );

	// Remover miniatura ao clicar.
	$( document ).on( 'click', '.clinica-fotos-thumbs .clinica-thumb.removivel', function () {
		var id = String( $( this ).data( 'id' ) );
		var $thumbs = $( this ).closest( '.clinica-fotos-thumbs' );
		var $hidden = $( '#' + $thumbs.data( 'target' ) );
		var atuais = idsDoCampo( $hidden ).filter( function ( x ) { return x !== id; } );
		$hidden.val( atuais.join( ',' ) );
		$( this ).remove();
		placeholderSeVazio( $thumbs );
	} );
} )( jQuery );
