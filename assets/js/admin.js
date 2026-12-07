( function ( $ ) {
	'use strict';

	/* Event handlers are collected here and attached to a document by
	 * bindDocument(). The page's own document is bound at the end of this
	 * file; the block editor, which runs inside an iframe, binds its
	 * document too. */

	var handlers = [],
		boundDocuments = [];

	function on( events, selector, handler ) {
		handlers.push( [ events, selector, handler ] );
	}

	function bindDocument( doc ) {
		if ( $.inArray( doc, boundDocuments ) !== -1 ) {
			return;
		}

		boundDocuments.push( doc );

		$.each( handlers, function ( _, h ) {
			$( doc ).on( h[ 0 ], h[ 1 ], h[ 2 ] );
		} );
	}

	/* Conditional logic. Mirrors includes/class-escf-conditional.php. */

	function fieldValue( $field ) {
		var $checked, $select, chosen;

		switch ( $field.data( 'type' ) ) {
			case 'checkbox':
				return $field.find( 'input[type=checkbox]:checked' ).map( function () {
					return String( this.value );
				} ).get();
			case 'post_object':
			case 'page_link':
			case 'relationship':
			case 'taxonomy':
			case 'user':
				chosen = chosenIds( $field.find( '.escf-picker' ).first() );
				return $field.find( '.escf-picker' ).first().attr( 'data-multiple' ) === '1' ? chosen : ( chosen[ 0 ] || '' );
			case 'date':
				return String( ( $field.find( 'input.escf-date-alt' ).length ? $field.find( 'input.escf-date-alt' ) : $field.find( 'input' ).first() ).val() || '' );
			case 'button_group':
			case 'radio':
				$checked = $field.find( 'input[type=radio]:checked' );
				return $checked.length ? String( $checked.val() ) : '';
			case 'true_false':
				return $field.find( 'input[type=checkbox]' ).is( ':checked' ) ? '1' : '0';
			case 'select':
				$select = $field.find( 'select' );
				return $select.prop( 'multiple' )
					? $.grep( $select.val() || [], function ( v ) { return v !== ''; } )
					: String( $select.val() || '' );
			default:
				return String( $field.find( 'input:not([type=hidden]), textarea, input[type=hidden]' ).first().val() || '' );
		}
	}

	function isEmpty( actual ) {
		return actual === '' || ( $.isArray( actual ) && ! actual.length );
	}

	function equals( actual, expected ) {
		return $.isArray( actual ) ? $.inArray( expected, actual ) !== -1 : actual === expected;
	}

	function contains( actual, expected ) {
		if ( $.isArray( actual ) ) {
			return $.inArray( expected, actual ) !== -1;
		}

		return expected !== '' && actual.indexOf( expected ) !== -1;
	}

	function isNumeric( text ) {
		return /^[+-]?(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?$/i.test( $.trim( String( text ) ) );
	}

	/** Greater (direction 1) or less (-1) than, as numbers; any item of a list may pass. */
	function compareNumbers( actual, expected, direction ) {
		var items = $.isArray( actual ) ? actual : [ actual ];

		if ( ! isNumeric( expected ) ) {
			return false;
		}

		return items.some( function ( item ) {
			return isNumeric( item ) && ( direction > 0 ? parseFloat( item ) > parseFloat( expected ) : parseFloat( item ) < parseFloat( expected ) );
		} );
	}

	function matchesPattern( actual, expected ) {
		var re;

		try {
			re = new RegExp( expected, 'u' );
		} catch ( err ) {
			return false; // A pattern the browser cannot read never matches (the server decides on save).
		}

		return expected !== '' && ( $.isArray( actual ) ? actual : [ actual ] ).some( function ( item ) {
			return re.test( item );
		} );
	}

	function ruleMatches( rule, values ) {
		var actual = values.hasOwnProperty( rule.field ) ? values[ rule.field ] : '';

		switch ( rule.operator ) {
			case '!=':
				return ! equals( actual, rule.value );
			case 'empty':
				return isEmpty( actual );
			case '!empty':
				return ! isEmpty( actual );
			case 'contains':
				return contains( actual, rule.value );
			case '!contains':
				return ! contains( actual, rule.value );
			case '>':
				return compareNumbers( actual, rule.value, 1 );
			case '<':
				return compareNumbers( actual, rule.value, -1 );
			case 'matches':
				return matchesPattern( actual, rule.value );
			default:
				return equals( actual, rule.value );
		}
	}

	function passes( conditional, values ) {
		return conditional.some( function ( andGroup ) {
			return andGroup.every( function ( rule ) {
				return ruleMatches( rule, values );
			} );
		} );
	}

	function updateConditions( $container ) {
		var values = {};

		$container.children( '.escf-field' ).each( function () {
			values[ $( this ).data( 'name' ) ] = fieldValue( $( this ) );
		} );

		$container.children( '.escf-field[data-conditional]' ).each( function () {
			var $field = $( this );

			$field.toggleClass( 'escf-hidden', ! passes( $field.data( 'conditional' ), values ) );
		} );
	}

	on( 'change input', '.escf-fields', function () {
		updateConditions( $( this ) );
	} );

	/* Media picker for image and file fields. */

	/**
	 * Fills %1$s and %2$s in a translated message.
	 */
	function fmt( message, first, second ) {
		return String( message ).replace( '%1$s', first ).replace( '%2$s', second ).replace( '%2$d', second );
	}

	function limitsOf( $el ) {
		try {
			return JSON.parse( $el.attr( 'data-limits' ) || '{}' );
		} catch ( err ) {
			return {};
		}
	}

	/**
	 * Checks a picked media item against a field's limits.
	 *
	 * @return {string} A message, or an empty string when the item is allowed.
	 */
	function limitProblem( attachment, limits ) {
		var m = window.escfAdmin,
			name = attachment.filename || attachment.title || '',
			ext = String( name ).split( '.' ).pop().toLowerCase(),
			mb = attachment.filesizeInBytes ? attachment.filesizeInBytes / 1048576 : 0;

		if ( limits.ext && limits.ext.length && $.inArray( ext, limits.ext ) === -1 ) {
			return fmt( m.limitType, name, limits.ext.join( ', ' ) );
		}

		if ( mb && limits.minSize && mb < limits.minSize ) {
			return fmt( m.limitSmall, name, limits.minSize );
		}

		if ( mb && limits.maxSize && mb > limits.maxSize ) {
			return fmt( m.limitLarge, name, limits.maxSize );
		}

		if ( attachment.width && limits.minWidth && attachment.width < limits.minWidth ) {
			return fmt( m.limitNarrow, name, limits.minWidth );
		}

		if ( attachment.width && limits.maxWidth && attachment.width > limits.maxWidth ) {
			return fmt( m.limitWide, name, limits.maxWidth );
		}

		if ( attachment.height && limits.minHeight && attachment.height < limits.minHeight ) {
			return fmt( m.limitShort, name, limits.minHeight );
		}

		if ( attachment.height && limits.maxHeight && attachment.height > limits.maxHeight ) {
			return fmt( m.limitTall, name, limits.maxHeight );
		}

		return '';
	}

	/**
	 * The media library filter for a field: file types, and "uploaded to this post".
	 */
	function libraryOf( limits, isImage ) {
		var library = {},
			post = window.wp && wp.media && wp.media.view && wp.media.view.settings ? wp.media.view.settings.post : null;

		if ( limits.types && limits.types.length ) {
			library.type = limits.types;
		} else if ( isImage ) {
			library.type = 'image';
		}

		if ( limits.library === 'uploaded' && post && post.id ) {
			library.uploadedTo = post.id;
		}

		return library;
	}

	function previewUrl( attachment, size ) {
		if ( size && size !== 'full' && attachment.sizes && attachment.sizes[ size ] ) {
			return attachment.sizes[ size ].url;
		}

		return attachment.url;
	}

	function setMedia( $wrap, attachment ) {
		var $preview = $wrap.find( '.escf-media-preview' ).empty();

		$wrap.find( 'input[type=hidden]' ).val( attachment ? attachment.id : 0 );
		$wrap.toggleClass( 'has-value', !! attachment );

		if ( ! attachment ) {
			return;
		}

		if ( $wrap.data( 'kind' ) === 'image' ) {
			$preview.append( $( '<img>' ).attr( 'src', previewUrl( attachment, $wrap.attr( 'data-preview' ) ) ) );
		} else {
			$preview.append( $( '<a>' ).attr( { href: attachment.url, target: '_blank', rel: 'noopener' } ).text( attachment.filename ) );
		}
	}

	on( 'click', '.escf-media-select', function ( e ) {
		var $wrap = $( this ).closest( '.escf-media' ),
			isImage = $wrap.data( 'kind' ) === 'image',
			limits = limitsOf( $wrap ),
			frame = wp.media( {
				title: isImage ? window.escfAdmin.selectImage : window.escfAdmin.selectFile,
				button: { text: window.escfAdmin.use },
				multiple: false,
				library: libraryOf( limits, isImage )
			} );

		e.preventDefault();

		frame.on( 'select', function () {
			var attachment = frame.state().get( 'selection' ).first().toJSON(),
				problem = limitProblem( attachment, limits );

			if ( problem ) {
				window.alert( problem ); // eslint-disable-line no-alert
				return;
			}

			setMedia( $wrap, attachment );
			$wrap.closest( '.escf-fields' ).trigger( 'change' );
		} );

		frame.open();
	} );

	on( 'click', '.escf-media-remove', function ( e ) {
		e.preventDefault();
		setMedia( $( this ).closest( '.escf-media' ), null );
		$( this ).closest( '.escf-fields' ).trigger( 'change' );
	} );

/* Range value readout. */

	on( 'input', '.escf-field--range input[type=range]', function () {
		$( this ).siblings( '.escf-range-value' ).text( this.value );
	} );

	/* Repeater and flexible content rows. -------------------------------
	 *
	 * Rows are posted as escf[field][rowKey][subfield]. A new row's key is made
	 * up here and swapped into a <template> that the server printed, so no
	 * input ever needs renaming when rows are added, removed or dragged.
	 */

	var keyCounter = 0;

	function newKey() {
		return 'n' + ( keyCounter++ ) + Math.random().toString( 36 ).slice( 2, 6 );
	}

	/**
	 * How many rows of one flexible content layout a field already has.
	 */
	function layoutCount( $field, layout ) {
		return $field.children( '.escf-rows' ).children( '.escf-row' ).filter( function () {
			return $( this ).children( '.escf-row-body' ).children( 'input[name$="[_layout]"]' ).val() === layout;
		} ).length;
	}

	on( 'change', '.escf-layout-select', function () {
		refreshRows( $( this ).closest( '.escf-rows-field' ) );
	} );

	/**
	 * Shows the value of the chosen sub field beside the row number, so a closed row says what is in it.
	 */
	function updateSummaries( $field ) {
		var sub = $field.attr( 'data-collapsed' );

		if ( ! sub ) {
			return;
		}

		$field.children( '.escf-rows' ).children( '.escf-row' ).each( function () {
			var $row = $( this ),
				$title = $row.children( '.escf-row-bar' ).find( '.escf-row-title' ),
				$summary = $title.children( '.escf-row-summary' ),
				$input = $row.children( '.escf-row-body' ).find( ':input' ).filter( function () {
					return this.name && this.name.slice( -( sub.length + 2 ) ) === '[' + sub + ']' && this.type !== 'hidden';
				} ).first(),
				text = $input.length ? ( $input.is( 'select' ) ? $input.find( 'option:selected' ).text() : $input.val() ) : '';

			if ( ! $summary.length ) {
				$summary = $( '<span class="escf-row-summary">' ).appendTo( $title );
			}

			$summary.text( $.trim( String( text || '' ) ) ? ' · ' + $.trim( String( text ) ).slice( 0, 60 ) : '' );
		} );
	}

	on( 'input change', '.escf-rows-field[data-collapsed] :input', function () {
		$( this ).parents( '.escf-rows-field[data-collapsed]' ).each( function () {
			updateSummaries( $( this ) );
		} );
	} );

	/**
	 * Shows a page of rows at a time when the repeater has "rows per page". All rows stay in the form.
	 */
	function paginateRows( $field ) {
		var per = parseInt( $field.attr( 'data-per-page' ), 10 ) || 0,
			$rows = $field.children( '.escf-rows' ).children( '.escf-row' ),
			pages = per ? Math.max( 1, Math.ceil( $rows.length / per ) ) : 1,
			page = Math.min( Math.max( 1, $field.data( 'page' ) || 1 ), pages ),
			$pager = $field.children( '.escf-rows-pager' );

		if ( ! per ) {
			return;
		}

		$field.data( 'page', page );

		$rows.each( function ( index ) {
			$( this ).toggleClass( 'escf-row-paged-out', index < ( page - 1 ) * per || index >= page * per );
		} );

		if ( pages < 2 ) {
			$pager.remove();
			return;
		}

		if ( ! $pager.length ) {
			$pager = $( '<p class="escf-rows-pager">' ).append(
				$( '<button type="button" class="button button-small escf-page-prev">' ).text( '‹' ),
				$( '<span class="escf-page-label">' ),
				$( '<button type="button" class="button button-small escf-page-next">' ).text( '›' )
			).insertAfter( $field.children( '.escf-rows' ) );
		}

		$pager.children( '.escf-page-label' ).text( window.escfAdmin.pageOf.replace( '%1$d', page ).replace( '%2$d', pages ) );
		$pager.children( '.escf-page-prev' ).prop( 'disabled', page <= 1 );
		$pager.children( '.escf-page-next' ).prop( 'disabled', page >= pages );
	}

	on( 'click', '.escf-page-prev, .escf-page-next', function ( e ) {
		var $field = $( this ).closest( '.escf-rows-field' );

		e.preventDefault();
		$field.data( 'page', ( $field.data( 'page' ) || 1 ) + ( $( this ).hasClass( 'escf-page-next' ) ? 1 : -1 ) );
		paginateRows( $field );
	} );

	function refreshRows( $field ) {
		var $rows = $field.children( '.escf-rows' ).children( '.escf-row' ),
			min = parseInt( $field.attr( 'data-min' ), 10 ) || 0,
			max = parseInt( $field.attr( 'data-max' ), 10 ) || 0;

		$rows.each( function ( index ) {
			$( this ).children( '.escf-row-bar' ).find( '.escf-row-index' ).text( index + 1 );
		} );

		updateSummaries( $field );
		paginateRows( $field );

		var layout = $field.children( '.escf-rows-footer' ).find( '.escf-layout-select' ).val(),
			layoutMax = layout ? parseInt( $field.children( 'template[data-layout="' + layout + '"]' ).attr( 'data-max' ), 10 ) || 0 : 0;

		$field.children( '.escf-rows-footer' ).find( '.escf-add-row' ).prop( 'disabled', ( max > 0 && $rows.length >= max ) || ( layoutMax > 0 && layoutCount( $field, layout ) >= layoutMax ) );
		$rows.children( '.escf-row-bar' ).find( '.escf-row-remove' ).prop( 'disabled', $rows.length <= min );
	}

	function addRow( $field, layout ) {
		var depth = $field.attr( 'data-depth' ),
			max = parseInt( $field.attr( 'data-max' ), 10 ) || 0,
			$rows = $field.children( '.escf-rows' ),
			$template = layout
				? $field.children( 'template[data-layout="' + layout + '"]' )
				: $field.children( 'template.escf-row-template' ),
			$row;

		if ( ! $template.length || ( max && $rows.children( '.escf-row' ).length >= max ) ) {
			return;
		}

		if ( layout && ( parseInt( $template.attr( 'data-max' ), 10 ) || 0 ) && layoutCount( $field, layout ) >= parseInt( $template.attr( 'data-max' ), 10 ) ) {
			return;
		}

		$row = $( $.trim( $template[ 0 ].innerHTML.split( '__ESCFK' + depth + '__' ).join( newKey() ) ) );
		$rows.append( $row );
		$field.data( 'page', 100000 );
		initScope( $row );
		refreshRows( $field );
		$row.closest( '.escf-fields' ).trigger( 'change' );
	}

	on( 'click', '.escf-add-row', function ( e ) {
		var $field = $( this ).closest( '.escf-rows-field' );

		e.preventDefault();
		addRow( $field, $field.children( '.escf-rows-footer' ).find( '.escf-layout-select' ).val() );
	} );

	on( 'click', '.escf-row-remove', function ( e ) {
		var $row = $( this ).closest( '.escf-row' ),
			$field = $row.closest( '.escf-rows-field' ),
			$container = $row.closest( '.escf-fields' );

		e.preventDefault();
		$row.remove();
		refreshRows( $field );
		$container.trigger( 'change' );
	} );

	/**
	 * A rich text editor that starts while its box is hidden (another tab, a collapsed row, a closed
	 * accordion) cannot lay out its Visual view, so that view shows empty. Once the box can be seen,
	 * start such an editor again with the same toolbars, tabs and media button.
	 */
	function fixHiddenEditors( $scope ) {
		if ( ! window.tinymce || ! window.wp || ! wp.editor || ! wp.editor.initialize ) {
			return;
		}

		$scope.find( '.escf-field--wysiwyg textarea.wp-editor-area' ).each( function () {
			var id = this.id,
				editor = window.tinymce.get( id ),
				body, settings, quicktags, media;

			if ( ! editor || ! editor.initialized || editor.isHidden() || ! $( editor.getContainer() ).is( ':visible' ) ) {
				return;
			}

			body = editor.getBody();

			if ( ! body || body.getBoundingClientRect().height > 0 ) {
				return;
			}

			settings  = editor.settings || {};
			quicktags = $( '#qt_' + id + '_toolbar' ).length > 0;
			media     = $( '#wp-' + id + '-media-buttons' ).children().length > 0;

			wp.editor.remove( id );
			wp.editor.initialize( id, {
				tinymce: {
					toolbar1: settings.toolbar1,
					toolbar2: settings.toolbar2,
					toolbar3: settings.toolbar3,
					toolbar4: settings.toolbar4
				},
				quicktags: quicktags,
				mediaButtons: media
			} );
		} );
	}

	on( 'click', '.escf-row-toggle', function ( e ) {
		var $row = $( this ).closest( '.escf-row' );

		e.preventDefault();
		$row.toggleClass( 'is-collapsed' );
		$( this ).text( $row.hasClass( 'is-collapsed' ) ? window.escfAdmin.expand : window.escfAdmin.collapse );

		if ( ! $row.hasClass( 'is-collapsed' ) ) {
			fixHiddenEditors( $row );
		}
	} );

	/* Gallery. ---------------------------------------------------------- */

	function galleryCount( $gallery ) {
		return $gallery.find( '.escf-gallery-item' ).length;
	}

	function refreshGallery( $gallery ) {
		var max = parseInt( $gallery.attr( 'data-max' ), 10 ) || 0;

		$gallery.children( '.escf-gallery-add' ).prop( 'disabled', max > 0 && galleryCount( $gallery ) >= max );
	}

	/**
	 * Builds one gallery item, or returns null when it is already there, over the maximum, or outside the limits.
	 */
	function galleryItem( $gallery, attachment, pending ) {
		var max = parseInt( $gallery.attr( 'data-max' ), 10 ) || 0,
			exists = $gallery.find( 'input[type=hidden][name$="[]"]' ).filter( function () {
				return String( this.value ) === String( attachment.id );
			} ).length;

		if ( exists || ( max && galleryCount( $gallery ) + pending >= max ) ) {
			return null;
		}

		return $( '<li class="escf-gallery-item">' ).append(
			$( '<img>' ).attr( {
				src: previewUrl( attachment, $gallery.attr( 'data-preview' ) ),
				alt: ''
			} ),
			$( '<input type="hidden">' ).attr( 'name', $gallery.attr( 'data-name' ) + '[]' ).val( attachment.id ),
			$( '<button type="button" class="escf-gallery-remove">' ).attr( 'aria-label', 'Remove' ).text( '×' )
		);
	}

	on( 'click', '.escf-gallery-add', function ( e ) {
		var $gallery = $( this ).closest( '.escf-gallery' ),
			limits = limitsOf( $gallery ),
			frame = wp.media( {
				title: window.escfAdmin.selectImages,
				button: { text: window.escfAdmin.addImages },
				multiple: 'add',
				library: libraryOf( limits, true )
			} );

		e.preventDefault();

		frame.on( 'select', function () {
			var added = [],
				problems = [];

			frame.state().get( 'selection' ).each( function ( attachment ) {
				var json = attachment.toJSON(),
					problem = limitProblem( json, limits ),
					item;

				if ( problem ) {
					problems.push( problem );
					return;
				}

				item = galleryItem( $gallery, json, added.length );

				if ( item ) {
					added.push( item );
				}
			} );

			if ( added.length ) {
				$gallery.find( '.escf-gallery-items' )[ $gallery.attr( 'data-insert' ) === 'prepend' ? 'prepend' : 'append' ]( added );
			}

			if ( problems.length ) {
				window.alert( problems.join( '\n' ) ); // eslint-disable-line no-alert
			}

			refreshGallery( $gallery );
			$gallery.closest( '.escf-fields' ).trigger( 'change' );
		} );

		frame.open();
	} );

	on( 'click', '.escf-gallery-remove', function ( e ) {
		var $gallery = $( this ).closest( '.escf-gallery' );

		e.preventDefault();
		$( this ).closest( '.escf-gallery-item' ).remove();
		refreshGallery( $gallery );
		$gallery.closest( '.escf-fields' ).trigger( 'change' );
	} );

/* Pickers for post, page link, relationship, taxonomy and user fields. -- */

	var searchTimer = null;

	function chosenIds( $picker ) {
		return $picker.find( '.escf-picker-chosen > .escf-picker-item' ).map( function () {
			return String( $( this ).attr( 'data-id' ) );
		} ).get();
	}

	function pickerNote( $picker, text ) {
		var $note = $picker.children( '.escf-picker-note' );

		if ( ! text ) {
			$note.remove();
			return;
		}

		if ( ! $note.length ) {
			$note = $( '<p class="escf-picker-note">' ).insertBefore( $picker.children( '.escf-picker-search' ) );
		}

		$note.text( text );
	}

	function drawResults( $picker, data, append ) {
		var $results = $picker.find( '.escf-picker-results' ),
			chosen = chosenIds( $picker );

		$results.children( '.escf-picker-more, .escf-picker-empty' ).remove();

		if ( ! append ) {
			$results.empty();
		}

		$.each( data.items, function ( _, item ) {
			var taken = $.inArray( String( item.id ), chosen ) !== -1;

			$results.append(
				$( '<li class="escf-picker-result">' )
					.toggleClass( 'is-chosen', taken )
					.attr( { 'data-id': item.id, role: 'option' } )
					.data( 'item', item )
					.append( item.thumb ? $( '<img class="escf-picker-thumb" alt="">' ).attr( 'src', item.thumb ) : null, $( '<span class="escf-picker-title">' ).text( item.title ), $( '<span class="escf-picker-meta">' ).text( item.meta ) )
			);
		} );

		if ( ! $results.children( '.escf-picker-result' ).length ) {
			$results.append( $( '<li class="escf-picker-empty">' ).text( window.escfAdmin.noResults ) );
		}

		// A taxonomy field that allows new terms offers to create what was typed.
		var typed = $.trim( $picker.find( '.escf-picker-input' ).val() || '' ),
			same = $results.children( '.escf-picker-result' ).filter( function () {
				return $( this ).data( 'item' ).title.toLowerCase() === typed.toLowerCase();
			} ).length;

		if ( ! append && $picker.attr( 'data-create' ) === '1' && typed && ! same ) {
			$results.append( $( '<li class="escf-picker-create">' ).append( $( '<button type="button" class="button-link">' ).text( window.escfAdmin.addTerm.replace( '%s', typed ) ) ) );
		}

		if ( data.more ) {
			$results.append( $( '<li class="escf-picker-more">' ).append( $( '<button type="button" class="button-link">' ).text( window.escfAdmin.loadMore ) ) );
		}
	}

	function searchPicker( $picker, page ) {
		var $results = $picker.find( '.escf-picker-results' ),
			query = $.trim( $picker.find( '.escf-picker-input' ).val() || '' ),
			scope = $picker.attr( 'data-scope' ),
			type = $picker.find( '.escf-picker-type' ).val(),
			term = $picker.find( '.escf-picker-term' ).val(),
			token = ( $picker.data( 'searchToken' ) || 0 ) + 1;

		if ( type || term ) {
			try {
				scope = JSON.stringify( $.extend( JSON.parse( scope ), type ? { types: [ type ] } : {}, term ? { terms: [ term ] } : {} ) );
			} catch ( e ) {
				// Keep the field's own scope.
			}
		}

		$picker.data( 'searchToken', token );
		$picker.data( 'page', page );
		$results.prop( 'hidden', false );
		pickerNote( $picker, '' );

		if ( page === 1 ) {
			$results.html( $( '<li class="escf-picker-empty">' ).text( window.escfAdmin.searching ) );
		}

		$.post( window.escfAdmin.ajaxUrl, {
			action: 'escf_picker_search',
			nonce: window.escfAdmin.pickerNonce,
			kind: $picker.attr( 'data-kind' ),
			scope: scope,
			q: query,
			page: page
		} ).done( function ( response ) {
			if ( token !== $picker.data( 'searchToken' ) ) {
				return; // A newer search replaced this one.
			}

			if ( response && response.success ) {
				drawResults( $picker, response.data, page > 1 );
			} else {
				$results.html( $( '<li class="escf-picker-empty">' ).text( response && response.data && response.data.message ? response.data.message : window.escfAdmin.searchFailed ) );
			}
		} ).fail( function () {
			if ( token === $picker.data( 'searchToken' ) ) {
				$results.html( $( '<li class="escf-picker-empty">' ).text( window.escfAdmin.searchFailed ) );
			}
		} );
	}

	function addPickerItem( $picker, item ) {
		var multiple = $picker.attr( 'data-multiple' ) === '1',
			max = parseInt( $picker.attr( 'data-max' ), 10 ) || 0,
			$chosen = $picker.children( '.escf-picker-chosen' ),
			name = $picker.attr( 'data-name' ) + ( multiple ? '[]' : '' );

		if ( $.inArray( String( item.id ), chosenIds( $picker ) ) !== -1 ) {
			return;
		}

		if ( multiple && max && chosenIds( $picker ).length >= max ) {
			pickerNote( $picker, window.escfAdmin.maxReached );
			return;
		}

		if ( ! multiple ) {
			$chosen.empty();
		}

		pickerNote( $picker, '' );

		$chosen.append(
			$( '<li class="escf-picker-item">' ).attr( 'data-id', item.id ).append(
				$( '<span class="escf-picker-handle dashicons dashicons-menu" aria-hidden="true">' ),
				item.thumb ? $( '<img class="escf-picker-thumb" alt="">' ).attr( 'src', item.thumb ) : null,
				$( '<span class="escf-picker-text">' ).append(
					$( '<span class="escf-picker-title">' ).text( item.title ),
					$( '<span class="escf-picker-meta">' ).text( item.meta )
				),
				$( '<input type="hidden">' ).attr( 'name', name ).val( item.id ),
				$( '<button type="button" class="escf-picker-remove">' ).attr( 'aria-label', 'Remove' ).text( '×' )
			)
		);

		$picker.find( '.escf-picker-result[data-id="' + item.id + '"]' ).addClass( 'is-chosen' );
		$picker.closest( '.escf-fields' ).trigger( 'change' );
	}

	on( 'input', '.escf-picker-input', function () {
		var $picker = $( this ).closest( '.escf-picker' );

		clearTimeout( searchTimer );
		searchTimer = setTimeout( function () {
			searchPicker( $picker, 1 );
		}, 250 );
	} );

	on( 'focus click', '.escf-picker--search .escf-picker-input', function () {
		var $picker = $( this ).closest( '.escf-picker' ),
			$results = $picker.find( '.escf-picker-results' );

		if ( $results.prop( 'hidden' ) ) {
			if ( $results.children().length ) {
				$results.prop( 'hidden', false );
			} else {
				searchPicker( $picker, 1 );
			}
		}
	} );

	on( 'change', '.escf-picker-term', function () {
		searchPicker( $( this ).closest( '.escf-picker' ), 1 );
	} );

	on( 'change', '.escf-picker-type', function () {
		searchPicker( $( this ).closest( '.escf-picker' ), 1 );
	} );

	on( 'keydown', '.escf-picker-input', function ( e ) {
		if ( e.which === 13 ) {
			e.preventDefault(); // Enter must not save the post.
		} else if ( e.which === 27 && $( this ).closest( '.escf-picker' ).hasClass( 'escf-picker--search' ) ) {
			$( this ).closest( '.escf-picker' ).find( '.escf-picker-results' ).prop( 'hidden', true );
		}
	} );

	on( 'click', '.escf-picker-result', function () {
		var $picker = $( this ).closest( '.escf-picker' );

		if ( $( this ).hasClass( 'is-chosen' ) ) {
			return;
		}

		addPickerItem( $picker, $( this ).data( 'item' ) );

		if ( $picker.attr( 'data-multiple' ) !== '1' ) {
			$picker.find( '.escf-picker-results' ).prop( 'hidden', true );
			$picker.find( '.escf-picker-input' ).val( '' );
		}
	} );

	on( 'click', '.escf-picker-create button', function ( e ) {
		var $picker = $( this ).closest( '.escf-picker' ),
			$input = $picker.find( '.escf-picker-input' );

		e.preventDefault();

		$.post( window.escfAdmin.ajaxUrl, {
			action: 'escf_picker_create_term',
			nonce: window.escfAdmin.pickerNonce,
			taxonomy: $picker.attr( 'data-taxonomy' ),
			name: $.trim( $input.val() )
		} ).done( function ( response ) {
			if ( response && response.success ) {
				addPickerItem( $picker, response.data );
				$input.val( '' );
				$picker.find( '.escf-picker-results' ).prop( 'hidden', true ).empty();
			} else {
				pickerNote( $picker, response && response.data && response.data.message ? response.data.message : window.escfAdmin.searchFailed );
			}
		} ).fail( function () {
			pickerNote( $picker, window.escfAdmin.searchFailed );
		} );
	} );

	on( 'click', '.escf-picker-more button', function ( e ) {
		var $picker = $( this ).closest( '.escf-picker' );

		e.preventDefault();
		searchPicker( $picker, ( $picker.data( 'page' ) || 1 ) + 1 );
	} );

	on( 'click', '.escf-picker-remove', function ( e ) {
		var $picker = $( this ).closest( '.escf-picker' ),
			id = $( this ).closest( '.escf-picker-item' ).attr( 'data-id' );

		e.preventDefault();
		$( this ).closest( '.escf-picker-item' ).remove();
		$picker.find( '.escf-picker-result[data-id="' + id + '"]' ).removeClass( 'is-chosen' );
		pickerNote( $picker, '' );
		$picker.closest( '.escf-fields' ).trigger( 'change' );
	} );

	// Clicking elsewhere closes the drop-down of a single / multiple "search" picker.
	on( 'mousedown', 'body', function ( e ) {
		$( '.escf-picker--search' ).not( $( e.target ).closest( '.escf-picker' ) ).find( '.escf-picker-results' ).prop( 'hidden', true );
	} );

	/* Tabs and accordions drawn by ESCF_Form from "tab" and "accordion" fields. */

	/**
	 * Shows one tab of a tab bar. A list can have several bars (an endpoint starts a new one),
	 * so only the fields that belong to this bar's tabs are touched.
	 */
	function showTab( $nav, name ) {
		var $container = $nav.parent(),
			names = $nav.children( '.escf-tab-button' ).map( function () {
				return $( this ).attr( 'data-tab' );
			} ).get();

		$nav.children( '.escf-tab-button' ).each( function () {
			var active = $( this ).attr( 'data-tab' ) === name;

			$( this ).toggleClass( 'is-active', active ).attr( 'aria-selected', active ? 'true' : 'false' );
		} );

		$container.children( '.escf-field[data-tab]' ).each( function () {
			var tab = $( this ).attr( 'data-tab' );

			if ( $.inArray( tab, names ) !== -1 ) {
				$( this ).toggleClass( 'escf-tab-hidden', tab !== name );
			}
		} );

		fixHiddenEditors( $container );
	}

	function setAccordion( $header, open ) {
		var $container = $header.parent(),
			name = $header.attr( 'data-name' ),
			tab = $header.attr( 'data-tab' );

		$header.toggleClass( 'is-open', open ).find( '.escf-accordion-head' ).attr( 'aria-expanded', open ? 'true' : 'false' );

		$container.children( '.escf-field[data-accordion]' ).filter( function () {
			return $( this ).attr( 'data-accordion' ) === name && $( this ).attr( 'data-tab' ) === tab;
		} ).toggleClass( 'escf-accordion-closed', ! open );

		if ( open ) {
			fixHiddenEditors( $container );
		}
	}

	on( 'click', '.escf-tab-button', function ( e ) {
		e.preventDefault();
		showTab( $( this ).closest( '.escf-tabs-nav' ), $( this ).attr( 'data-tab' ) );
	} );

	on( 'click', '.escf-accordion-head', function ( e ) {
		var $header = $( this ).closest( '.escf-field--accordion' ),
			opening = ! $header.hasClass( 'is-open' );

		e.preventDefault();

		// Unless "multi expand" is on, opening one accordion closes the others beside it.
		if ( opening && $header.attr( 'data-multi' ) !== '1' ) {
			$header.siblings( '.escf-field--accordion.is-open' ).filter( function () {
				return $( this ).attr( 'data-tab' ) === $header.attr( 'data-tab' );
			} ).each( function () {
				setAccordion( $( this ), false );
			} );
		}

		setAccordion( $header, opening );
	} );

	function initLayout( $scope ) {
		$scope.find( '.escf-fields' ).addBack( '.escf-fields' ).each( function () {
			var $container = $( this );

			$container.children( '.escf-tabs-nav' ).each( function () {
				var $nav = $( this ),
					names = $nav.children( '.escf-tab-button' ).map( function () {
						return $( this ).attr( 'data-tab' );
					} ).get(),
					$error = $container.children( '.escf-field--error[data-tab]' ).filter( function () {
						return $.inArray( $( this ).attr( 'data-tab' ), names ) !== -1;
					} ).first();

				showTab( $nav, $error.length ? $error.attr( 'data-tab' ) : names[ 0 ] );
			} );

			$container.children( '.escf-field--accordion' ).each( function () {
				var $header = $( this ),
					name = $header.attr( 'data-name' ),
					hasError = $container.children( '.escf-field--error[data-accordion="' + name + '"]' ).length;

				setAccordion( $header, $header.attr( 'data-open' ) === '1' || hasError > 0 );
			} );
		} );

		// Date fields with their own display format use the jQuery UI date picker.
		$scope.find( '.escf-datepicker' ).each( function () {
			var $input = $( this );

			if ( $input.hasClass( 'hasDatepicker' ) || ! $.fn.datepicker ) {
				return;
			}

			$input.datepicker( {
				dateFormat: $input.attr( 'data-format' ),
				firstDay: parseInt( $input.attr( 'data-first-day' ), 10 ) || 0,
				altField: '#' + $input.attr( 'data-alt' ),
				altFormat: 'yy-mm-dd',
				changeMonth: true,
				changeYear: true,
				// The pop-up is one element every picker on the screen shares, so our look is applied only while ours is open.
				beforeShow: function () {
					$( '#ui-datepicker-div' ).addClass( 'escf-datepicker' );
				},
				onClose: function () {
					$( '#ui-datepicker-div' ).removeClass( 'escf-datepicker' );
				},
				onSelect: function () {
					var $dt = $input.closest( '.escf-datetime' );

					if ( $dt.length ) {
						syncDateTime( $dt );
					}

					$input.closest( '.escf-fields' ).trigger( 'change' );
				}
			} );

			$input.on( 'input', function () {
				if ( $.trim( this.value ) === '' ) {
					$( '#' + $input.attr( 'data-alt' ) ).val( '' );
					$input.closest( '.escf-fields' ).trigger( 'change' );
				}
			} );
		} );
	}
	/* Map field: keep the "Open in Google Maps" link in step with what is typed. */

	on( 'input', '.escf-map input', function () {
		var $map = $( this ).closest( '.escf-map' ),
			lat = $.trim( $map.find( 'input[name$="[lat]"]' ).val() ),
			lng = $.trim( $map.find( 'input[name$="[lng]"]' ).val() ),
			address = $.trim( $map.find( 'input[name$="[address]"]' ).val() );

		$map.find( '.escf-map-open' ).attr( 'href', 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent( lat && lng ? lat + ',' + lng : address ) );
	} );

	/* Checkbox: toggle all, and custom values. */

	on( 'change', '.escf-toggle-all-input', function () {
		$( this ).closest( '.escf-choices' ).find( 'input[type=checkbox]' ).not( this ).prop( 'checked', this.checked );
		$( this ).closest( '.escf-fields' ).trigger( 'change' );
	} );

	function addCustomChoice( $holder ) {
		var $input = $holder.find( '.escf-custom-input' ),
			text = $.trim( $input.val() ),
			name = $holder.attr( 'data-name' ),
			exists = $holder.closest( '.escf-choices' ).find( 'input[type=checkbox]' ).filter( function () {
				return this.value === text;
			} );

		if ( ! text ) {
			return;
		}

		if ( exists.length ) {
			exists.prop( 'checked', true );
		} else {
			$( '<label>' ).append( $( '<input type="checkbox" checked>' ).attr( 'name', name ).val( text ), document.createTextNode( ' ' + text ) ).insertBefore( $holder );
		}

		$input.val( '' ).trigger( 'focus' );
		$holder.closest( '.escf-fields' ).trigger( 'change' );
	}

	on( 'click', '.escf-custom-button', function ( e ) {
		e.preventDefault();
		addCustomChoice( $( this ).closest( '.escf-custom-add' ) );
	} );

	on( 'keydown', '.escf-custom-input', function ( e ) {
		if ( e.which === 13 ) {
			e.preventDefault();
			addCustomChoice( $( this ).closest( '.escf-custom-add' ) );
		}
	} );

	/* Radio: the "Other" choice posts what is typed beside it. */

	on( 'input', '.escf-radio-other-text', function () {
		var $radio = $( this ).siblings( 'input[type=radio]' );

		$radio.val( this.value ).prop( 'checked', true );
		$( this ).closest( '.escf-fields' ).trigger( 'change' );
	} );

	on( 'focusin', '.escf-radio-other-text', function () {
		$( this ).siblings( 'input[type=radio]' ).prop( 'checked', true );
	} );

	/* Colour with opacity: keep one value, "#rrggbb" or "rgba(r, g, b, a)". */

	function syncColor( $wrap ) {
		var hex, alpha, out, r, g, b;

		if ( ! $wrap || ! $wrap.length ) {
			return;
		}

		hex = $.trim( $wrap.find( '.escf-color-base' ).val() );
		alpha = parseFloat( $wrap.find( '.escf-alpha-range' ).val() );
		$wrap.find( '.escf-alpha-value' ).text( alpha );
		out = hex;

		if ( /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.test( hex ) ) {
			if ( hex.length === 4 ) {
				hex = '#' + hex.charAt( 1 ) + hex.charAt( 1 ) + hex.charAt( 2 ) + hex.charAt( 2 ) + hex.charAt( 3 ) + hex.charAt( 3 );
			}

			r = parseInt( hex.slice( 1, 3 ), 16 );
			g = parseInt( hex.slice( 3, 5 ), 16 );
			b = parseInt( hex.slice( 5, 7 ), 16 );
			out = alpha >= 1 ? hex : 'rgba(' + r + ', ' + g + ', ' + b + ', ' + alpha + ')';
		}

		$wrap.find( '.escf-color-value' ).val( out );
	}

	on( 'input change', '.escf-alpha-range, .escf-color-base', function () {
		syncColor( $( this ).closest( '.escf-color-alpha' ) );
		$( this ).closest( '.escf-fields' ).trigger( 'change' );
	} );

	/* Date time: a date picker plus a time box make one value. */

	function syncDateTime( $wrap ) {
		var date = $wrap.find( '.escf-date-alt' ).val(),
			time = $wrap.find( '.escf-time-part' ).val();

		$wrap.find( '.escf-datetime-value' ).val( date ? date + ' ' + ( time || '00:00' ) : '' );
	}

	on( 'input change blur', '.escf-datetime .escf-time-part, .escf-datetime .escf-datepicker', function () {
		var $wrap = $( this ).closest( '.escf-datetime' );

		// Let the date picker copy a typed date into its hidden field first.
		setTimeout( function () {
			syncDateTime( $wrap );
			$wrap.closest( '.escf-fields' ).trigger( 'change' );
		}, 0 );
	} );

	/* Time with its own display format: typed in that format, stored as H:i. */

	function pad( number ) {
		return ( number < 10 ? '0' : '' ) + number;
	}

	function formatTime( stored, format ) {
		var parts = stored.split( ':' ),
			h = parseInt( parts[ 0 ], 10 ),
			m = parseInt( parts[ 1 ], 10 ),
			h12 = h % 12 === 0 ? 12 : h % 12,
			out = '',
			i, ch;

		for ( i = 0; i < format.length; i++ ) {
			ch = format.charAt( i );

			if ( ch === '\\' ) {
				out += format.charAt( ++i );
			} else if ( ch === 'H' ) {
				out += pad( h );
			} else if ( ch === 'G' ) {
				out += h;
			} else if ( ch === 'h' ) {
				out += pad( h12 );
			} else if ( ch === 'g' ) {
				out += h12;
			} else if ( ch === 'i' ) {
				out += pad( m );
			} else if ( ch === 's' ) {
				out += '00';
			} else if ( ch === 'a' ) {
				out += h < 12 ? 'am' : 'pm';
			} else if ( ch === 'A' ) {
				out += h < 12 ? 'AM' : 'PM';
			} else {
				out += ch;
			}
		}

		return out;
	}

	function parseTime( text ) {
		var match = /^\s*(\d{1,2})(?::(\d{2}))?(?::\d{2})?\s*([ap])?\.?m?\.?\s*$/i.exec( text ),
			h, m, mer;

		if ( ! match ) {
			return null;
		}

		h = parseInt( match[ 1 ], 10 );
		m = match[ 2 ] ? parseInt( match[ 2 ], 10 ) : 0;
		mer = match[ 3 ] ? match[ 3 ].toLowerCase() : '';

		if ( m > 59 || ( mer && ( h < 1 || h > 12 ) ) || h > 23 ) {
			return null;
		}

		if ( mer === 'p' && h < 12 ) {
			h += 12;
		} else if ( mer === 'a' && h === 12 ) {
			h = 0;
		}

		return pad( h ) + ':' + pad( m );
	}

	on( 'change blur', '.escf-time-display', function () {
		var $hidden = $( this ).siblings( '.escf-time-value' ),
			stored = parseTime( this.value );

		if ( stored ) {
			$hidden.val( stored );
			this.value = formatTime( stored, $( this ).attr( 'data-format' ) );
		} else {
			$hidden.val( $.trim( this.value ) ); // Kept as typed, so the save reports it.
		}

		$( this ).closest( '.escf-fields' ).trigger( 'change' );
	} );

	/* Rich text that starts when clicked. */

	on( 'focusin click', '.escf-editor-lazy', function () {
		var $area = $( this ),
			$wrap = $area.closest( '.escf-editor-delay' ),
			tabs = $wrap.attr( 'data-tabs' ),
			basic = $wrap.attr( 'data-toolbar' ) === 'basic';

		if ( $area.data( 'started' ) || ! window.wp || ! wp.editor || ! wp.editor.initialize ) {
			return;
		}

		$area.data( 'started', true );
		$wrap.find( '.escf-editor-hint' ).remove();

		wp.editor.initialize( this.id, {
			tinymce: tabs === 'text' ? false : ( basic ? { toolbar1: 'bold,italic,link,bullist,numlist,undo,redo', toolbar2: '' } : true ),
			quicktags: tabs !== 'visual',
			mediaButtons: $wrap.attr( 'data-media' ) === '1'
		} );
	} );

	/* Stylised select: a searchable list, with chips for several values, and optional loading from the server. */

	function initSelectUi( $select ) {
		var multiple = $select[ 0 ].multiple,
			ajax = $select.attr( 'data-ajax' ),
			placeholder = $select.attr( 'data-placeholder' ) || '',
			canClear = ! multiple && $select.children( 'option[value=""]' ).length > 0,
			$wrap, $box, $drop, $search, $list, timer;

		if ( $select.data( 'ui' ) ) {
			return;
		}

		$select.data( 'ui', true ).hide();
		$wrap = $( '<div class="escf-ss">' ).insertAfter( $select );
		$box = $( '<div class="escf-ss-box" tabindex="0" role="combobox" aria-haspopup="listbox">' ).appendTo( $wrap );
		$drop = $( '<div class="escf-ss-drop" hidden>' ).appendTo( $wrap );
		$search = $( '<input type="search" class="escf-ss-search" autocomplete="off">' ).appendTo( $drop );
		$list = $( '<ul class="escf-ss-list" role="listbox">' ).appendTo( $drop );

		function selectedOptions() {
			return $select.find( 'option:selected' ).filter( function () {
				return this.value !== '';
			} );
		}

		function drawBox() {
			var $chosen = selectedOptions();

			$box.empty();

			if ( ! $chosen.length ) {
				$box.append( $( '<span class="escf-ss-placeholder">' ).text( placeholder ) );
				return;
			}

			$chosen.each( function () {
				var value = this.value,
					$tag = $( '<span class="escf-ss-tag">' ).text( $( this ).text() );

				if ( multiple || canClear ) {
					$tag.append( $( '<button type="button" class="escf-ss-x" aria-label="Remove">' ).text( '×' ).on( 'click', function ( e ) {
						e.stopPropagation();
						unchoose( value );
					} ) );
				}

				$box.append( multiple ? $tag : $tag.addClass( 'is-single' ) );
			} );
		}

		function unchoose( value ) {
			if ( multiple ) {
				$select.find( 'option' ).filter( function () {
					return this.value === String( value );
				} ).prop( 'selected', false );
			} else {
				$select.val( '' );
			}

			drawBox();
			$select.trigger( 'change' );
		}

		function choose( item ) {
			var $option = $select.find( 'option' ).filter( function () {
				return this.value === String( item.value );
			} );

			if ( ! $option.length ) {
				$option = $( '<option>' ).val( item.value ).text( item.label ).appendTo( $select );
			}

			if ( multiple ) {
				$option.prop( 'selected', ! $option.prop( 'selected' ) );
			} else {
				$select.val( item.value );
				close();
			}

			drawBox();
			drawList( items );
			$select.trigger( 'change' );
		}

		var items = [];

		function drawList( list ) {
			var picked = {};

			items = list;
			selectedOptions().each( function () {
				picked[ this.value ] = true;
			} );
			$list.empty();

			$.each( list, function ( _, item ) {
				$list.append( $( '<li role="option">' ).toggleClass( 'is-selected', !! picked[ item.value ] ).text( item.label ).on( 'mousedown', function ( e ) {
					e.preventDefault();
					choose( item );
				} ) );
			} );

			if ( ! list.length ) {
				$list.append( $( '<li class="escf-ss-empty">' ).text( window.escfAdmin.noResults ) );
			}
		}

		function load( query ) {
			var needle = query.toLowerCase();

			if ( ajax ) {
				$.post( window.escfAdmin.ajaxUrl, { action: 'escf_select_choices', nonce: window.escfAdmin.pickerNonce, field: ajax, q: query } ).done( function ( response ) {
					drawList( response && response.success ? response.data.items : [] );
				} ).fail( function () {
					drawList( [] );
				} );
				return;
			}

			drawList( $select.children( 'option' ).filter( function () {
				return this.value !== '' && ( ! needle || $( this ).text().toLowerCase().indexOf( needle ) !== -1 );
			} ).map( function () {
				return { value: this.value, label: $( this ).text() };
			} ).get() );
		}

		function open() {
			$drop.prop( 'hidden', false );
			$search.val( '' ).trigger( 'focus' );
			load( '' );
		}

		function close() {
			$drop.prop( 'hidden', true );
		}

		$box.on( 'click keydown', function ( e ) {
			if ( e.type === 'keydown' && e.which !== 13 && e.which !== 40 ) {
				return;
			}

			e.preventDefault();
			$drop.prop( 'hidden' ) ? open() : close();
		} );

		$search.on( 'input', function () {
			var query = this.value;

			clearTimeout( timer );
			timer = setTimeout( function () {
				load( query );
			}, ajax ? 250 : 0 );
		} ).on( 'keydown', function ( e ) {
			if ( e.which === 27 ) {
				close();
				$box.trigger( 'focus' );
			} else if ( e.which === 13 ) {
				e.preventDefault();

				if ( items.length ) {
					choose( items[ 0 ] );
				}
			}
		} );

		$( document ).on( 'mousedown', function ( e ) {
			if ( ! $( e.target ).closest( $wrap ).length ) {
				close();
			}
		} );

		drawBox();
	}

	/* Validation in the browser. The server (includes/class-escf-form.php) stays the authority; this
	 * checks the rules each field carries in data-rules, with the messages the server worded, so a
	 * mistake is caught before the page is sent. */

	var PATTERNS = {
		email: /^[^\s@]+@[^\s@]+\.[^\s@]+$/,
		url: /^[a-z][a-z0-9+.\-]*:\/\/[^\s\/]+/i,
		hex: /^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i,
		rgba: /^rgba?\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*(?:,\s*(0|1|0?\.\d+|1\.0+)\s*)?\)$/
	};

	/** The inputs that belong to a field itself, not to fields nested inside it. */
	function ownInputs( $field ) {
		return $field.find( ':input' ).filter( function () {
			return $( this ).closest( '.escf-field' )[ 0 ] === $field[ 0 ];
		} );
	}

	function plainText( html ) {
		return $.trim( String( html ).replace( /<[^>]*>/g, '' ).replace( /&nbsp;/g, ' ' ) );
	}

	/**
	 * What a field holds right now: whether it is empty, how many items it has, and its text.
	 */
	function currentValue( $field ) {
		var type = $field.attr( 'data-type' ),
			$inputs = ownInputs( $field ),
			$named = $inputs.filter( '[name]' ).not( '[type=button], [type=submit]' ),
			text = '',
			count = 0,
			editor, $first, chosen;

		switch ( type ) {
			case 'repeater':
			case 'flexible_content':
				count = $field.find( '.escf-rows' ).first().children( '.escf-row' ).length;
				return { empty: count === 0, count: count, text: '' };

			case 'gallery':
				count = $field.find( '.escf-gallery-item' ).length;
				return { empty: count === 0, count: count, text: '' };

			case 'image':
			case 'file':
				text = String( $field.find( '.escf-media input[type=hidden]' ).first().val() || '' );
				return { empty: text === '' || text === '0', count: text === '' || text === '0' ? 0 : 1, text: text };

			case 'checkbox':
				count = $inputs.filter( 'input[type=checkbox]:checked' ).filter( function () {
					return this.value !== '';
				} ).length;
				return { empty: count === 0, count: count, text: '' };

			case 'radio':
			case 'button_group':
				chosen = $inputs.filter( 'input[type=radio]:checked' ).first();
				text = chosen.length ? String( chosen.val() ) : '';
				return { empty: text === '', count: text === '' ? 0 : 1, text: text };

			case 'true_false':
				count = $inputs.filter( 'input[type=checkbox]' ).is( ':checked' ) ? 1 : 0;
				return { empty: count === 0, count: count, text: String( count ) };

			case 'select':
				chosen = $inputs.filter( 'select' ).first().val();
				chosen = $.isArray( chosen ) ? $.grep( chosen, function ( v ) { return v !== ''; } ) : ( chosen ? [ chosen ] : [] );
				return { empty: chosen.length === 0, count: chosen.length, text: chosen.join( ',' ) };

			case 'wysiwyg':
				$first = $inputs.filter( 'textarea' ).first();
				editor = window.tinymce && $first.length ? window.tinymce.get( $first.attr( 'id' ) ) : null;
				text = editor && ! editor.isHidden() ? editor.getContent() : String( $first.val() || '' );
				return { empty: plainText( text ) === '' && text.toLowerCase().indexOf( '<img' ) === -1, count: 0, text: text };

			case 'link':
				text = $.trim( String( $inputs.filter( '[name$="[url]"]' ).first().val() || '' ) );
				return { empty: text === '', count: 0, text: text };

			case 'google_map':
				$inputs.filter( ':text, [type=number], [type=hidden]' ).each( function () {
					text += $.trim( String( $( this ).val() || '' ) );
				} );
				return { empty: text === '', count: 0, text: text };
		}

		// Search-box pickers hold their choices as hidden inputs in a list.
		if ( $field.find( '.escf-picker' ).length ) {
			count = $field.find( '.escf-picker-item' ).length;
			return { empty: count === 0, count: count, text: '' };
		}

		$first = $named.first();
		text = $.trim( String( $first.val() || '' ) );

		if ( type === 'taxonomy' || type === 'post_object' || type === 'user' || type === 'page_link' || type === 'relationship' ) {
			count = $named.filter( function () {
				return ( this.type === 'checkbox' || this.type === 'radio' ) ? this.checked && this.value !== '' && this.value !== '0' : false;
			} ).length;
			chosen = $named.filter( 'select' ).first().val();

			if ( $named.filter( 'select' ).length ) {
				chosen = $.isArray( chosen ) ? $.grep( chosen, function ( v ) { return v !== ''; } ) : ( chosen ? [ chosen ] : [] );
				count = chosen.length;
			}

			return { empty: count === 0, count: count, text: '' };
		}

		return { empty: text === '', count: text === '' ? 0 : 1, text: text };
	}

	function validDate( text ) {
		var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec( text ),
			date;

		if ( ! m ) {
			return false;
		}

		date = new Date( parseInt( m[ 1 ], 10 ), parseInt( m[ 2 ], 10 ) - 1, parseInt( m[ 3 ], 10 ) );

		return date.getFullYear() === parseInt( m[ 1 ], 10 ) && date.getMonth() === parseInt( m[ 2 ], 10 ) - 1 && date.getDate() === parseInt( m[ 3 ], 10 );
	}

	function validTime( text ) {
		var m = /^(\d{2}):(\d{2})(?::(\d{2}))?$/.exec( text );

		return !! m && parseInt( m[ 1 ], 10 ) < 24 && parseInt( m[ 2 ], 10 ) < 60;
	}

	function formatOk( kind, text ) {
		var m;

		switch ( kind ) {
			case 'email':
				return PATTERNS.email.test( text );
			case 'url':
				return PATTERNS.url.test( text );
			case 'date':
				return validDate( text );
			case 'datetime':
				text = text.replace( 'T', ' ' );
				return /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/.test( text ) && validDate( text.slice( 0, 10 ) ) && validTime( text.slice( 11 ) );
			case 'time':
				return validTime( text );
			case 'hex':
				return PATTERNS.hex.test( text );
			case 'hexa':
				m = PATTERNS.rgba.exec( text );
				return PATTERNS.hex.test( text ) || ( !! m && Math.max( parseInt( m[ 1 ], 10 ), parseInt( m[ 2 ], 10 ), parseInt( m[ 3 ], 10 ) ) <= 255 );
		}

		return true;
	}

	/**
	 * The message for the first rule a field breaks, or an empty string.
	 */
	function fieldProblem( $field ) {
		var rules = $field.data( 'rules' ),
			value, number, re, length;

		if ( ! rules || $field.closest( '.escf-hidden' ).length ) {
			return ''; // Nothing to check, or hidden by conditional logic (the server skips it too).
		}

		value = currentValue( $field );

		if ( value.empty ) {
			return rules.required || '';
		}

		if ( rules.number ) {
			number = value.text;

			if ( ! /^-?(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?$/i.test( number ) ) {
				return rules.number;
			}

			if ( rules.min && parseFloat( number ) < parseFloat( rules.min[ 0 ] ) ) {
				return rules.min[ 1 ];
			}

			if ( rules.max && parseFloat( number ) > parseFloat( rules.max[ 0 ] ) ) {
				return rules.max[ 1 ];
			}
		}

		if ( rules.format && ! formatOk( rules.format, value.text ) ) {
			return rules.formatMessage || '';
		}

		length = Array.from( value.text ).length;

		if ( rules.minlength && length < rules.minlength[ 0 ] ) {
			return rules.minlength[ 1 ];
		}

		if ( rules.maxlength && length > rules.maxlength[ 0 ] ) {
			return rules.maxlength[ 1 ];
		}

		if ( rules.pattern ) {
			try {
				re = new RegExp( rules.pattern[ 0 ], 'u' );

				if ( ! re.test( value.text ) ) {
					return rules.pattern[ 1 ];
				}
			} catch ( err ) {
				// A pattern the browser cannot read is left to the server.
			}
		}

		if ( rules.minCount && value.count < rules.minCount[ 0 ] ) {
			return rules.minCount[ 1 ];
		}

		if ( rules.maxCount && value.count > rules.maxCount[ 0 ] ) {
			return rules.maxCount[ 1 ];
		}

		return '';
	}

	function clearProblem( $field ) {
		$field.removeClass( 'escf-field--error' ).children( '.escf-error' ).remove();
	}

	function showProblem( $field, message ) {
		clearProblem( $field );

		if ( message ) {
			$field.addClass( 'escf-field--error' );
			$( '<p class="escf-error escf-js-error" role="alert">' ).text( message ).insertAfter( $field.children( '.escf-input' ).first() );
		}
	}

	/**
	 * Checks every field with rules inside a part of the page.
	 *
	 * @param {jQuery}  $scope Where to look.
	 * @param {boolean} show   Whether to draw the messages under the fields.
	 * @param {Function} [only] Draws a message only for fields this returns true for.
	 * @return {Array} Problems, in page order: { $field, message }.
	 */
	function checkFields( $scope, show, only ) {
		var problems = [];

		$scope.find( '.escf-field[data-rules]' ).each( function () {
			var $field = $( this ),
				message = fieldProblem( $field );

			if ( message ) {
				problems.push( { $field: $field, message: message } );
			}

			if ( show && ( ! only || only( $field ) ) ) {
				showProblem( $field, message );
			}
		} );

		return problems;
	}

	/**
	 * Opens whatever hides a field: a closed tab or accordion, a collapsed row, another page of rows.
	 */
	function revealField( $field ) {
		$field.parents( '.escf-row' ).each( function () {
			var $row = $( this ),
				$rows = $row.closest( '.escf-rows-field' ),
				per = parseInt( $rows.attr( 'data-per-page' ), 10 ) || 0;

			$row.removeClass( 'is-collapsed' ).children( '.escf-row-bar' ).find( '.escf-row-toggle' ).text( window.escfAdmin.collapse );

			if ( per ) {
				$rows.data( 'page', Math.floor( $row.index() / per ) + 1 );
				paginateRows( $rows );
			}
		} );

		$field.add( $field.parents( '.escf-field' ) ).each( function () {
			var $wrap = $( this ),
				tab = $wrap.attr( 'data-tab' ),
				accordion = $wrap.attr( 'data-accordion' ),
				$container = $wrap.parent();

			if ( tab && $wrap.hasClass( 'escf-tab-hidden' ) ) {
				showTab( $container.children( '.escf-tabs-nav' ).first(), tab );
			}

			if ( accordion ) {
				setAccordion( $container.children( '.escf-field--accordion[data-name="' + accordion + '"]' ).first(), true );
			}
		} );
	}

	function focusField( $field ) {
		var $input;

		revealField( $field ); // Open its tab first, or nothing in it counts as visible.
		$input = ownInputs( $field ).filter( ':visible' ).not( '[type=hidden]' ).first();

		if ( $field[ 0 ].scrollIntoView ) {
			$field[ 0 ].scrollIntoView( { block: 'center' } );
		}

		if ( $input.length ) {
			$input.trigger( 'focus' );
		}
	}

	function validationNotice( $form, problems ) {
		var $notice = $form.children( '.escf-validation-notice' ),
			$list;

		if ( ! problems.length ) {
			$notice.remove();
			return;
		}

		if ( ! $notice.length ) {
			$notice = $( '<div class="notice notice-error escf-validation-notice" role="alert"><p><strong></strong></p><ul></ul></div>' ).prependTo( $form );
		}

		$notice.find( 'strong' ).text( window.escfAdmin.validationNotice );
		$list = $notice.find( 'ul' ).empty();

		$.each( problems.slice( 0, 8 ), function ( _, problem ) {
			$( '<li>' ).text( problem.message ).appendTo( $list );
		} );
	}

	// Checked before anything else sees the submit, so a refused form is not left half sent.
	document.addEventListener( 'submit', function ( event ) {
		var form = event.target,
			$form = $( form ),
			submitter = event.submitter,
			problems;

		if ( window.escfNoValidate || ! $form.find( '.escf-field[data-rules]' ).length ) {
			return;
		}

		// Saving a draft is never held up by a missing field.
		if ( submitter && ( submitter.id === 'save-post' || submitter.hasAttribute( 'data-escf-novalidate' ) ) ) {
			return;
		}

		problems = checkFields( $form, true );
		validationNotice( $form, problems );

		if ( problems.length ) {
			event.preventDefault();
			event.stopImmediatePropagation();
			focusField( problems[ 0 ].$field );
		}
	}, true );

	// Once a message is showing, it follows the field as it is corrected.
	on( 'input change', '.escf-field.escf-field--error', function ( event ) {
		var $field = $( event.target ).closest( '.escf-field[data-rules]' ),
			$form;

		if ( ! $field.length || ! $field.hasClass( 'escf-field--error' ) ) {
			return;
		}

		showProblem( $field, fieldProblem( $field ) );
		$form = $field.closest( 'form' );

		if ( $form.length ) {
			validationNotice( $form, checkFields( $form, false ) );
		}
	} );

	window.escfValidate = function ( $scope, show ) {
		return checkFields( $scope && $scope.length ? $scope : $( document.body ), !! show );
	};

	/* The block editor saves through its own buttons, so it is held by locking them while a
	 * post that is already live has a field with a problem. A draft can always be saved. */

	var editorState = { showAll: false, locked: false, timer: null, touched: [] };

	function editorStores() {
		try {
			if ( window.wp && wp.data && wp.data.select( 'core/editor' ) && wp.data.dispatch( 'core/editor' ).lockPostSaving ) {
				return { select: wp.data.select( 'core/editor' ), dispatch: wp.data.dispatch( 'core/editor' ), notices: wp.data.dispatch( 'core/notices' ) };
			}
		} catch ( err ) {
			return null;
		}

		return null;
	}

	function editorCheck() {
		var stores = editorStores(),
			status, live, problems;

		if ( ! stores || ! $( '.escf-field[data-rules]' ).length ) {
			return;
		}

		status = stores.select.getCurrentPostAttribute( 'status' );
		live = $.inArray( status, [ 'publish', 'future', 'private' ] ) !== -1;
		problems = checkFields( $( document.body ), true, function ( $field ) {
			return editorState.showAll || $field.data( 'escfTouched' );
		} );

		if ( problems.length && live ) {
			if ( ! editorState.locked ) {
				stores.dispatch.lockPostSaving( 'escf-validation' );
				editorState.locked = true;
			}

			stores.notices.createNotice( 'error', window.escfAdmin.validationEditor, {
				id: 'escf-validation',
				isDismissible: false,
				actions: [ {
					label: window.escfAdmin.showMe,
					onClick: function () {
						editorState.showAll = true;
						editorCheck();
						focusField( problems[ 0 ].$field );
					}
				} ]
			} );
		} else if ( editorState.locked ) {
			stores.dispatch.unlockPostSaving( 'escf-validation' );
			stores.notices.removeNotice( 'escf-validation' );
			editorState.locked = false;
		}
	}

	on( 'input change', '.escf-field[data-rules]', function ( event ) {
		var $field = $( event.target ).closest( '.escf-field[data-rules]' );

		if ( ! $( 'body' ).hasClass( 'block-editor-page' ) ) {
			return;
		}

		$field.data( 'escfTouched', true );
		clearTimeout( editorState.timer );
		editorState.timer = setTimeout( editorCheck, 400 );
	} );

	$( function () {
		var tries = 0,
			wait;

		if ( ! $( 'body' ).hasClass( 'block-editor-page' ) ) {
			return;
		}

		// The meta boxes arrive after the editor has started.
		wait = setInterval( function () {
			tries++;

			if ( $( '.escf-field[data-rules]' ).length || tries > 40 ) {
				clearInterval( wait );
				editorCheck();
			}
		}, 500 );
	} );

	/* Setup for everything inside a part of the page, including rows added later. */

	function initScope( $scope ) {
		$scope.find( '.escf-color-picker' ).addBack( '.escf-color-picker' ).each( function () {
			if ( ! $( this ).closest( '.wp-picker-container' ).length ) {
				$( this ).wpColorPicker( {
					change: function () {
						syncColor( $( this ).closest( '.escf-color-alpha' ) );
						$( this ).closest( '.escf-fields' ).trigger( 'change' );
					},
					clear: function () {
						syncColor( $( this ).closest( '.escf-color-alpha' ) );
					}
				} );
			}
		} );

		$scope.find( 'select.escf-select-ui' ).each( function () {
			initSelectUi( $( this ) );
		} );

		$scope.find( '.escf-rows' ).each( function () {
			var $field = $( this ).parent( '.escf-rows-field' );

			if ( ! $( this ).hasClass( 'ui-sortable' ) ) {
				$( this ).sortable( {
					items: '> .escf-row',
					handle: '> .escf-row-bar .escf-row-handle',
					axis: 'y',
					tolerance: 'pointer',
					update: function () {
						refreshRows( $field );
						$field.closest( '.escf-fields' ).trigger( 'change' );
					}
				} );
			}

			refreshRows( $field );
		} );

		$scope.find( '.escf-gallery-items' ).each( function () {
			var $gallery = $( this ).closest( '.escf-gallery' );

			if ( ! $( this ).hasClass( 'ui-sortable' ) ) {
				$( this ).sortable( {
					items: '> .escf-gallery-item',
					tolerance: 'pointer',
					update: function () {
						$gallery.closest( '.escf-fields' ).trigger( 'change' );
					}
				} );
			}

			refreshGallery( $gallery );
		} );

		$scope.find( '.escf-picker[data-multiple="1"] > .escf-picker-chosen' ).each( function () {
			var $picker = $( this ).parent();

			if ( ! $( this ).hasClass( 'ui-sortable' ) ) {
				$( this ).sortable( {
					items: '> .escf-picker-item',
					handle: '.escf-picker-handle',
					axis: 'y',
					tolerance: 'pointer',
					update: function () {
						$picker.closest( '.escf-fields' ).trigger( 'change' );
					}
				} );
			}
		} );

		$scope.find( '.escf-picker--list' ).addBack( '.escf-picker--list' ).each( function () {
			if ( ! $( this ).data( 'loaded' ) ) {
				$( this ).data( 'loaded', true );
				searchPicker( $( this ), 1 );
			}
		} );

		initLayout( $scope );

		$scope.find( '.escf-fields' ).addBack( '.escf-fields' ).each( function () {
			updateConditions( $( this ) );
		} );
	}

	// The block editor loads forms by script, then asks for them to be set up.
	window.escfInitScope = initScope;
	window.escfBindDocument = bindDocument;

	bindDocument( document );

	$( function () {
		initScope( $( document.body ) );
	} );
}( jQuery ) );
