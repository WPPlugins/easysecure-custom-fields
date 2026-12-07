( function ( $ ) {
	'use strict';

	var $form = $( '#escf-types-form' );

	if ( ! $form.length ) {
		return;
	}

	var $singular = $form.find( '[data-escf-source]' ),
		$plural = $form.find( '[data-escf-plural]' ),
		$slug = $form.find( '[data-escf-slug="1"]' ),
		pluralTouched = !! $plural.val(),
		slugTouched = !! $slug.val(),
		autoFilling = false;

	function slugify( text, max ) {
		var sep = $slug.attr( 'data-escf-sep' ) || '_',
			edges = new RegExp( '^' + sep + '+|' + sep + '+$', 'g' );

		return String( text ).toLowerCase().replace( /[^a-z0-9]+/g, sep ).replace( edges, '' ).slice( 0, max );
	}

	// New items only: suggest the plural and the slug as the singular is typed.
	// Blocks have a title but no plural, so the slug follows the title directly.
	$singular.on( 'input', function () {
		if ( ! $plural.length && $slug.length && ! slugTouched ) {
			$slug.val( slugify( this.value, parseInt( $slug.attr( 'maxlength' ), 10 ) || 40 ) );
		}

		if ( $plural.length && ! pluralTouched ) {
			autoFilling = true;
			$plural.val( this.value ? this.value + 's' : '' ).trigger( 'input' );
			autoFilling = false;
		}
	} );

	$plural.on( 'input', function () {
		if ( ! autoFilling ) {
			pluralTouched = true;
		}

		if ( $slug.length && ! slugTouched ) {
			$slug.val( slugify( this.value, parseInt( $slug.attr( 'maxlength' ), 10 ) || 20 ) );
		}
	} );

	$slug.on( 'input', function () {
		slugTouched = true;
	} );

	// Labels: the grey wording follows the names typed above.
	function fillLabels() {
		var singular = $.trim( $singular.val() ),
			plural = $.trim( $plural.val() );

		$form.find( '[data-escf-template]' ).each( function () {
			var text = $( this ).attr( 'data-escf-template' );

			text = text.split( '{singular_lower}' ).join( singular.toLowerCase() );
			text = text.split( '{plural_lower}' ).join( plural.toLowerCase() );
			text = text.split( '{singular}' ).join( singular );
			text = text.split( '{plural}' ).join( plural );

			$( this ).attr( 'placeholder', text );
		} );
	}

	$singular.on( 'input', fillLabels );
	$plural.on( 'input', fillLabels );
}( jQuery ) );
