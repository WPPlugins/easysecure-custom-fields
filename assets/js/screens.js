( function () {
	'use strict';

	var list = document.getElementById( 'escfs-list' ),
		search = document.getElementById( 'escfs-search' ),
		none = document.getElementById( 'escfs-none' ),
		sourceButtons = document.querySelectorAll( '.escfs-src' ),
		statusButtons = document.querySelectorAll( '.escfs-status' ),
		source = '',
		status = '';

	// Generated PHP code on the Tools screen: copy it with one click.
	var copyButton = document.getElementById( 'escf-copy-php' ),
		codeArea = document.getElementById( 'escf-php-code' );

	if ( copyButton && codeArea ) {
		copyButton.addEventListener( 'click', function () {
			var done = document.getElementById( 'escf-copy-done' );

			function shown() {
				if ( done ) {
					done.hidden = false;
				}
			}

			codeArea.select();

			if ( navigator.clipboard && navigator.clipboard.writeText ) {
				navigator.clipboard.writeText( codeArea.value ).then( shown, function () {
					document.execCommand( 'copy' );
					shown();
				} );
			} else {
				document.execCommand( 'copy' );
				shown();
			}
		} );
	}

	if ( ! list ) {
		return;
	}

	// Bulk actions: select all (only what is showing), a count, and a confirmation before deleting.
	var bulk = document.getElementById( 'escfs-bulk' ),
		selectAll = document.getElementById( 'escfs-select-all' ),
		bulkCount = document.getElementById( 'escfs-bulk-count' ),
		bulkAction = document.getElementById( 'escfs-bulk-action' );

	function boxes() {
		return Array.prototype.slice.call( list.querySelectorAll( '.escfs-item:not([hidden]) input[name=\'keys[]\']' ) );
	}

	function updateCount() {
		var ticked = list.querySelectorAll( 'input[name=\'keys[]\']:checked' ).length;

		if ( bulkCount ) {
			bulkCount.textContent = ticked ? ticked + ' selected' : '';
		}
	}

	if ( bulk ) {
		if ( selectAll ) {
			selectAll.addEventListener( 'change', function () {
				boxes().forEach( function ( box ) {
					box.checked = selectAll.checked;
				} );
				updateCount();
			} );
		}

		list.addEventListener( 'change', updateCount );

		bulk.addEventListener( 'submit', function ( event ) {
			if ( bulkAction && bulkAction.value === 'delete' && ! window.confirm( 'Delete the selected field groups? Saved values are kept.' ) ) { // eslint-disable-line no-alert
				event.preventDefault();
			}
		} );
	}
	/**
	 * Shows the field groups that match the search text, the chosen source and the chosen status.
	 */
	function apply() {
		var needle = search ? search.value.trim().toLowerCase() : '',
			visible = 0;

		Array.prototype.forEach.call( list.children, function ( item ) {
			var match = ( ! needle || item.getAttribute( 'data-search' ).indexOf( needle ) !== -1 ) &&
				( ! source || item.getAttribute( 'data-source' ) === source ) &&
				( status === '' || item.getAttribute( 'data-active' ) === status );

			item.hidden = ! match;

			if ( match ) {
				visible++;
			}
		} );

		if ( none ) {
			none.hidden = visible > 0;
		}
	}

	function wire( buttons, attribute, set ) {
		Array.prototype.forEach.call( buttons, function ( button ) {
			button.addEventListener( 'click', function () {
				set( button.getAttribute( attribute ) );

				Array.prototype.forEach.call( buttons, function ( other ) {
					other.classList.toggle( 'is-active', other === button );
				} );

				apply();
			} );
		} );
	}

	if ( search ) {
		search.addEventListener( 'input', apply );
	}

	wire( sourceButtons, 'data-source', function ( value ) {
		source = value;
	} );
	wire( statusButtons, 'data-active', function ( value ) {
		status = value;
	} );
}() );