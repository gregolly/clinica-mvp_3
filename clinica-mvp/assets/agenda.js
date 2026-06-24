/* global ClinicaAgenda, FullCalendar */
( function () {
	'use strict';

	var calendar;

	function preencherSelect( el, itens, vazioLabel ) {
		el.innerHTML = '';
		if ( vazioLabel ) {
			var opt = document.createElement( 'option' );
			opt.value = '';
			opt.textContent = vazioLabel;
			el.appendChild( opt );
		}
		itens.forEach( function ( item ) {
			var o = document.createElement( 'option' );
			o.value = item.id;
			o.textContent = item.nome;
			el.appendChild( o );
		} );
	}

	function preencherStatus( el ) {
		el.innerHTML = '';
		Object.keys( ClinicaAgenda.status ).forEach( function ( val ) {
			var o = document.createElement( 'option' );
			o.value = val;
			o.textContent = ClinicaAgenda.status[ val ];
			el.appendChild( o );
		} );
	}

	// Define o horário no <select>; se não existir na grade (ex.: horário antigo),
	// injeta a opção para não se perder.
	function definirHora( valor ) {
		var sel = document.getElementById( 'cm-hora' );
		valor = valor || '';
		if ( valor ) {
			var existe = Array.prototype.some.call( sel.options, function ( o ) {
				return o.value === valor;
			} );
			if ( ! existe ) {
				var opt = new Option( valor, valor );
				sel.add( opt, sel.options[1] || null );
			}
		}
		sel.value = valor;
	}

	function abrirModal( dados ) {
		document.getElementById( 'cm-id' ).value = dados.id || '';
		document.getElementById( 'cm-cliente' ).value = dados.cliente || '';
		document.getElementById( 'cm-proc' ).value = dados.proc || '';
		document.getElementById( 'cm-prof' ).value = dados.prof || '';
		document.getElementById( 'cm-data' ).value = dados.data || '';
		definirHora( dados.hora || '' );
		document.getElementById( 'cm-status' ).value = dados.status || 'agendado';
		document.getElementById( 'clinica-modal-title' ).textContent = dados.id ? 'Editar agendamento' : 'Novo agendamento';

		var abrir = document.getElementById( 'cm-abrir' );
		if ( dados.id ) {
			abrir.style.display = '';
			abrir.onclick = function () {
				window.open( ClinicaAgenda.editBase + dados.id, '_blank' );
			};
		} else {
			abrir.style.display = 'none';
		}

		var wa = document.getElementById( 'cm-wa' );
		if ( dados.wa ) {
			wa.style.display = '';
			wa.href = dados.wa;
		} else {
			wa.style.display = 'none';
			wa.removeAttribute( 'href' );
		}

		document.getElementById( 'cm-saldo' ).textContent = '';
		document.getElementById( 'clinica-modal' ).style.display = 'flex';
	}

	function fecharModal() {
		document.getElementById( 'clinica-modal' ).style.display = 'none';
	}

	function ajax( action, dados ) {
		var body = new URLSearchParams();
		body.append( 'action', action );
		body.append( 'nonce', ClinicaAgenda.nonce );
		Object.keys( dados ).forEach( function ( k ) {
			body.append( k, dados[ k ] );
		} );
		return fetch( ClinicaAgenda.ajax, {
			method: 'POST',
			credentials: 'same-origin',
			body: body
		} ).then( function ( r ) { return r.json(); } );
	}

	function salvarEvento() {
		var dados = {
			id: document.getElementById( 'cm-id' ).value,
			cliente: document.getElementById( 'cm-cliente' ).value,
			proc: document.getElementById( 'cm-proc' ).value,
			prof: document.getElementById( 'cm-prof' ).value,
			data: document.getElementById( 'cm-data' ).value,
			hora: document.getElementById( 'cm-hora' ).value,
			status: document.getElementById( 'cm-status' ).value
		};
		if ( ! dados.cliente || ! dados.proc || ! dados.data || ! dados.hora ) {
			alert( 'Cliente, procedimento, data e hora são obrigatórios.' );
			return;
		}
		ajax( 'clinica_salvar_evento', dados ).then( function ( resp ) {
			if ( ! resp.success ) {
				alert( resp.data && resp.data.msg ? resp.data.msg : 'Erro ao salvar.' );
				return;
			}
			var c = resp.data.consumo;
			if ( c && c.status === 'avulso' ) {
				avisar( 'Sem pacote ativo: registrado como avulso.' );
			} else if ( c && c.status === 'consumido' ) {
				avisar( 'Sessão consumida. Saldo: ' + c.saldo + '.' );
			}
			fecharModal();
			calendar.refetchEvents();
		} );
	}

	function avisar( msg ) {
		var el = document.getElementById( 'cm-saldo' );
		// Como o modal já fechou, usamos um alerta leve no topo do calendário.
		var bar = document.createElement( 'div' );
		bar.className = 'clinica-toast';
		bar.textContent = msg;
		document.querySelector( '.clinica-agenda-wrap' ).prepend( bar );
		setTimeout( function () { bar.remove(); }, 4000 );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		var el = document.getElementById( 'clinica-calendar' );
		if ( ! el || typeof FullCalendar === 'undefined' ) {
			return;
		}

		preencherSelect( document.getElementById( 'cm-cliente' ), ClinicaAgenda.clientes, '— selecione —' );
		preencherSelect( document.getElementById( 'cm-proc' ), ClinicaAgenda.procs, '— selecione —' );
		preencherSelect( document.getElementById( 'cm-prof' ), ClinicaAgenda.profs.map( function ( p ) {
			return { id: p.id, nome: p.nome };
		} ), '— selecione —' );
		preencherStatus( document.getElementById( 'cm-status' ) );

		calendar = new FullCalendar.Calendar( el, {
			initialView: 'timeGridWeek',
			locale: 'pt-br',
			firstDay: 1,
			nowIndicator: true,
			slotMinTime: ClinicaAgenda.slotMin || '06:00:00',
			slotMaxTime: ClinicaAgenda.slotMax || '22:00:00',
			headerToolbar: {
				left: 'prev,next today',
				center: 'title',
				right: 'dayGridMonth,timeGridWeek,timeGridDay'
			},
			buttonText: { today: 'hoje', month: 'mês', week: 'semana', day: 'dia' },
			events: function ( info, success, failure ) {
				var prof = document.getElementById( 'clinica-filtro-prof' ).value;
				ajax( 'clinica_eventos', { prof: prof } ).then( function ( resp ) {
					if ( resp.success ) {
						success( resp.data );
					} else {
						failure();
					}
				} );
			},
			dateClick: function ( info ) {
				abrirModal( {
					data: formatarDataBR( info.date ),
					hora: formatarHora( info.date )
				} );
			},
			eventClick: function ( info ) {
				var p = info.event.extendedProps;
				abrirModal( {
					id: info.event.id,
					cliente: p.cliente,
					proc: p.proc,
					prof: p.prof,
					status: p.status,
					wa: p.wa,
					data: info.event.start ? formatarDataBR( info.event.start ) : '',
					hora: info.event.start ? formatarHora( info.event.start ) : ''
				} );
			}
		} );
		calendar.render();

		document.getElementById( 'clinica-filtro-prof' ).addEventListener( 'change', function () {
			calendar.refetchEvents();
		} );
		document.getElementById( 'cm-salvar' ).addEventListener( 'click', salvarEvento );
		document.getElementById( 'cm-fechar' ).addEventListener( 'click', fecharModal );

		// Garante a máscara dd/mm/aaaa no campo do modal.
		if ( window.clinicaAplicarMascaraData ) {
			window.clinicaAplicarMascaraData( document.getElementById( 'cm-data' ) );
		}
	} );

	function pad2( n ) { return ( n < 10 ? '0' : '' ) + n; }

	function formatarDataBR( date ) {
		return pad2( date.getDate() ) + '/' + pad2( date.getMonth() + 1 ) + '/' + date.getFullYear();
	}

	function formatarHora( date ) {
		return pad2( date.getHours() ) + ':' + pad2( date.getMinutes() );
	}
} )();
