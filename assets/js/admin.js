/**
 * Fitment admin page: confirms deletions, adds or removes levels in the settings and follows a running import.
 */
( function () {
	'use strict';

	var config = window.drovneFitmentAdmin || {};

	document.querySelectorAll( '[data-drovne-fitment-confirm]' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function ( event ) {
			if ( ! window.confirm( config.confirm ) ) { // eslint-disable-line no-alert
				event.preventDefault();
			}
		} );
	} );

	// Settings: levels are added and removed one at a time, from the end.
	var count = document.querySelector( '[data-drovne-fitment-level-count]' );
	var merge = document.querySelector( '[data-drovne-fitment-merge]' );
	var add = document.querySelector( '[data-drovne-fitment-level-add]' );
	var rows = Array.prototype.slice.call( document.querySelectorAll( '[data-drovne-fitment-level-row]' ) );

	function showLevels() {
		var wanted = Number( count.value );
		var fewer = wanted < Number( count.getAttribute( 'data-current' ) );
		rows.forEach( function ( row ) {
			var level = Number( row.getAttribute( 'data-drovne-fitment-level-row' ) );
			var remove = row.querySelector( '[data-drovne-fitment-level-remove]' );
			row.hidden = level > wanted;
			if ( remove ) {
				remove.hidden = level !== wanted;
			}
		} );
		add.hidden = wanted >= rows.length;
		if ( merge ) {
			merge.hidden = ! fewer;
			merge.querySelectorAll( '[data-drovne-fitment-merge-text]' ).forEach( function ( text ) {
				text.hidden = Number( text.getAttribute( 'data-drovne-fitment-merge-text' ) ) !== wanted;
			} );
			merge.querySelector( 'input[type="checkbox"]' ).required = fewer;
		}
	}

	function setLevels( value, focus ) {
		count.value = String( value );
		showLevels();
		var row = rows[ value - 1 ];
		if ( focus && row ) {
			row.querySelector( 'input[type="text"]' ).focus();
		}
	}

	if ( count && add ) {
		add.addEventListener( 'click', function () {
			setLevels( Math.min( rows.length, Number( count.value ) + 1 ), true );
		} );
		rows.forEach( function ( row ) {
			var remove = row.querySelector( '[data-drovne-fitment-level-remove]' );
			if ( remove ) {
				remove.addEventListener( 'click', function () {
					setLevels( Math.max( 1, Number( count.value ) - 1 ), false );
					( Number( count.value ) < rows.length ? add : rows[ 0 ].querySelector( 'input' ) ).focus();
				} );
			}
		} );
		showLevels();
	}

	var running = document.querySelector( '[data-drovne-fitment-import="running"]' );
	if ( ! running || ! window.wp || ! window.wp.apiFetch ) {
		return;
	}

	var bar = running.querySelector( '.drovne-fitment-progress span' );
	var meter = running.querySelector( '.drovne-fitment-progress' );

	function poll() {
		window.wp.apiFetch( { path: config.status } )
			.then( function ( state ) {
				if ( state.status !== 'running' ) {
					window.location.reload();
					return;
				}
				var percent = state.ready ? Math.floor( ( state.done / state.ready ) * 100 ) : 0;
				bar.style.width = percent + '%';
				meter.setAttribute( 'aria-valuenow', String( percent ) );
				window.setTimeout( poll, 3000 );
			} )
			.catch( function () {
				window.setTimeout( poll, 10000 );
			} );
	}

	window.setTimeout( poll, 3000 );
} )();
