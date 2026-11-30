/**
 * Linked lists: choosing a name fills the next list, down to the model and its years.
 * Shared by the parts finder and the product editor.
 *
 * A group holds selects marked data-fit-level in order; the last one also has data-fit-last and holds model IDs,
 * with the years of each model in data-years. An optional select marked data-fit-year gets those years.
 */
( function () {
	'use strict';

	var config = window.drovneFitmentCascadeConfig || {};
	var cache = {};

	function option( value, label ) {
		var model = document.createElement( 'option' );
		model.value = value;
		model.textContent = label;
		return model;
	}

	function reset( select, label ) {
		select.innerHTML = '';
		select.appendChild( option( '', label ) );
	}

	function load( path ) {
		var key = JSON.stringify( path );
		if ( cache[ key ] ) {
			return Promise.resolve( cache[ key ] );
		}
		var query = path
			.map( function ( name ) {
				return 'path[]=' + encodeURIComponent( name );
			} )
			.join( '&' );
		var url = config.url + ( config.url.indexOf( '?' ) === -1 ? '?' : '&' ) + query;
		return fetch( url, { credentials: 'same-origin', headers: { Accept: 'application/json' } } )
			.then( function ( response ) {
				if ( ! response.ok ) {
					throw new Error( String( response.status ) );
				}
				return response.json();
			} )
			.then( function ( list ) {
				cache[ key ] = list;
				return list;
			} );
	}

	/**
	 * Wires one group.
	 *
	 * @param {Element}  root    Element that holds the selects.
	 * @param {Function} changed Called after any change, once the lists are settled.
	 */
	function cascade( root, changed ) {
		var levels = Array.prototype.slice.call( root.querySelectorAll( '[data-fit-level]' ) );
		var year = root.querySelector( '[data-fit-year]' );
		var notify = changed || function () {};

		if ( ! levels.length ) {
			return;
		}

		function fillYears() {
			if ( ! year ) {
				return;
			}
			var last = levels[ levels.length - 1 ];
			var chosen = last.options[ last.selectedIndex ];
			var years = [];
			if ( chosen && chosen.value ) {
				try {
					years = JSON.parse( chosen.getAttribute( 'data-years' ) || '[]' );
				} catch ( e ) {
					years = [];
				}
			}
			reset( year, config.any );
			years.forEach( function ( value ) {
				year.appendChild( option( value, value ) );
			} );
			year.disabled = ! years.length;
		}

		function choose( index ) {
			for ( var i = index + 1; i < levels.length; i++ ) {
				reset( levels[ i ], config.choose );
				levels[ i ].disabled = true;
			}
			fillYears();
			notify();

			var select = levels[ index ];
			var next = levels[ index + 1 ];
			if ( ! next || ! select.value ) {
				return;
			}

			var path = levels.slice( 0, index + 1 ).map( function ( model ) {
				return model.value;
			} );
			var last = index + 1 === levels.length - 1;
			root.classList.add( 'is-loading' );
			next.classList.add( 'is-pending' );
			load( path )
				.then( function ( list ) {
					list.forEach( function ( model ) {
						if ( last ) {
							var entry = option( model.id, model.name );
							entry.setAttribute( 'data-years', JSON.stringify( model.years || [] ) );
							next.appendChild( entry );
						} else {
							next.appendChild( option( model, model ) );
						}
					} );
					next.disabled = ! list.length;
					// A single choice is no choice: take it and go on to the next level.
					if ( 1 === list.length ) {
						next.value = next.options[ 1 ].value;
						choose( index + 1 );
					}
				} )
				.catch( function () {
					window.alert( config.error ); // eslint-disable-line no-alert
				} )
				.then( function () {
					root.classList.remove( 'is-loading' );
					next.classList.remove( 'is-pending' );
				} );
		}

		levels.forEach( function ( select, index ) {
			select.addEventListener( 'change', function () {
				choose( index );
			} );
		} );
	}

	window.drovneFitmentCascade = cascade;
} )();
