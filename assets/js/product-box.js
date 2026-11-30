/**
 * Compatibility tab of the product editor: adds and removes rows, links the lists of each row.
 */
( function () {
	'use strict';

	var box = document.getElementById( 'drovne_fitment_product_data' );
	var counter = 0;

	if ( ! box ) {
		return;
	}

	function wire( row ) {
		if ( window.drovneFitmentCascade && row.matches( '[data-drovne-fitment-row]' ) && row.querySelector( '[data-fit-level]' ) ) {
			window.drovneFitmentCascade( row );
		}
	}

	function addRow( templateSelector, bodySelector ) {
		var template = box.querySelector( templateSelector );
		var body = box.querySelector( bodySelector );
		if ( ! template || ! body ) {
			return;
		}
		counter += 1;
		var holder = document.createElement( 'tbody' );
		holder.innerHTML = template.innerHTML.replace( /__i__/g, 'n' + Date.now() + counter ).trim();
		var row = holder.firstElementChild;
		body.appendChild( row );
		wire( row );
		var first = row.querySelector( 'select, input:not([type="hidden"])' );
		if ( first ) {
			first.focus();
		}
	}

	box.querySelectorAll( '[data-drovne-fitment-rows] [data-drovne-fitment-row]' ).forEach( wire );

	box.addEventListener( 'click', function ( event ) {
		if ( event.target.closest( '[data-drovne-fitment-add-row]' ) ) {
			addRow( '[data-drovne-fitment-row-template]', '[data-drovne-fitment-rows]' );
		} else if ( event.target.closest( '[data-drovne-fitment-add-code]' ) ) {
			addRow( '[data-drovne-fitment-code-template]', '[data-drovne-fitment-codes]' );
		} else if ( event.target.closest( '[data-drovne-fitment-remove]' ) ) {
			event.target.closest( '[data-drovne-fitment-row]' ).remove();
		}
	} );
} )();
