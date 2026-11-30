/**
 * Product page: opens the Compatibility tab from the notice and filters its table.
 */
( function () {
	'use strict';

	document.addEventListener( 'click', function ( event ) {
		var link = event.target.closest( '[data-drovne-fitment-open-tab]' );
		if ( ! link ) {
			return;
		}
		var tab = document.querySelector( '#tab-title-drovne_fitment a' );
		var panel = document.getElementById( 'tab-drovne_fitment' );
		if ( tab ) {
			event.preventDefault();
			tab.click();
		}
		if ( panel ) {
			event.preventDefault();
			panel.scrollIntoView( { behavior: 'smooth', block: 'start' } );
		}
	} );

	document.querySelectorAll( '[data-drovne-fitment-search]' ).forEach( function ( input ) {
		var wrap = input.closest( '.drovne-fitment-tab' );
		var rows = wrap.querySelectorAll( '[data-drovne-fitment-table] tbody tr' );
		var empty = wrap.querySelector( '[data-drovne-fitment-empty]' );

		input.addEventListener( 'input', function () {
			var words = input.value.toLowerCase().split( /\s+/ ).filter( Boolean );
			var shown = 0;
			rows.forEach( function ( row ) {
				var text = row.textContent.toLowerCase();
				var match = words.every( function ( word ) {
					return text.indexOf( word ) !== -1;
				} );
				row.hidden = ! match;
				shown += match ? 1 : 0;
			} );
			empty.hidden = shown > 0;
		} );
	} );
} )();
