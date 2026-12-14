/**
 * Geo Block settings screen: country search, selection counter and inline hints.
 */
( function () {
	'use strict';

	var config = window.geobAdmin || {};
	var strings = config.strings || {};

	var select = document.getElementById( 'geob-countries' );
	var filter = document.getElementById( 'geob-country-filter' );
	var counter = document.getElementById( 'geob-selected-count' );
	var warning = document.getElementById( 'geob-empty-warning' );

	function selectedCount() {
		if ( ! select ) {
			return 0;
		}

		return select.selectedOptions ? select.selectedOptions.length : 0;
	}

	function modeValue() {
		var checked = document.querySelector( 'input[name="geob_settings[mode]"]:checked' );

		return checked ? checked.value : '';
	}

	function updateCounter() {
		var count = selectedCount();

		if ( counter && strings.selected ) {
			counter.textContent = strings.selected.replace( '%d', String( count ) );
		}

		if ( warning ) {
			warning.hidden = ! ( 'allow' === modeValue() && 0 === count );
		}
	}

	function applyFilter() {
		if ( ! select || ! filter ) {
			return;
		}

		var term = filter.value.trim().toLowerCase();
		var options = select.querySelectorAll( 'option' );

		Array.prototype.forEach.call( options, function ( option ) {
			var text = option.textContent.toLowerCase();
			option.hidden = '' !== term && -1 === text.indexOf( term );
		} );

		var groups = select.querySelectorAll( 'optgroup' );

		Array.prototype.forEach.call( groups, function ( group ) {
			var visible = Array.prototype.some.call( group.querySelectorAll( 'option' ), function ( option ) {
				return ! option.hidden;
			} );

			group.hidden = ! visible;
		} );
	}

	if ( select ) {
		select.addEventListener( 'change', updateCounter );

		Array.prototype.forEach.call(
			document.querySelectorAll( 'input[name="geob_settings[mode]"]' ),
			function ( radio ) {
				radio.addEventListener( 'change', updateCounter );
			}
		);

		updateCounter();
	}

	if ( filter ) {
		filter.addEventListener( 'input', applyFilter );
	}
} )();
