/**
 * Model finder: wires the linked lists and enables the button once a model is chosen.
 */
( function () {
	'use strict';

	if ( ! window.drovneFitmentCascade ) {
		return;
	}

	document.querySelectorAll( '[data-drovne-fitment-finder]' ).forEach( function ( form ) {
		var last = form.querySelector( '[data-fit-last]' );
		var submit = form.querySelector( 'button[type="submit"]' );

		window.drovneFitmentCascade( form, function () {
			submit.disabled = ! last.value;
		} );

		form.addEventListener( 'submit', function () {
			var year = form.querySelector( '[data-fit-year]' );
			// An empty year would only add "drovne_fitment_year=" to the address.
			if ( year && ! year.value ) {
				year.disabled = true;
			}
		} );
	} );
} )();
