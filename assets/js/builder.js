( function ( $ ) {
	'use strict';

	var cfg = window.escfBuilder,
		$root = $( '#escf-builder' ),
		$form = $( '#escf-builder-form' ),
		$json = $( '#escf-group-json' ),
		MAX_DEPTH = 3,
		RELATIONAL = [ 'post_object', 'page_link', 'relationship', 'taxonomy', 'user' ],
		i18n,
		state,
		closePopover = $.noop;

	if ( ! cfg || ! $root.length ) {
		return;
	}

	i18n = cfg.i18n;

	/* Examples shown as placeholders, so every box says what goes in it. -- */

	var EXAMPLES = {
		label: 'Event date',
		name: 'event_date',
		instructions: 'Shown under the label to help people fill this in',
		minlength: '3',
		maxlength: '80',
		pattern: '^[a-z]+$',
		rows: '4',
		min: '0',
		max: '100',
		step: '1',
		buttonLabel: 'Add team member',
		choiceValue: 'dogs',
		choiceLabel: 'Dogs',
		layoutLabel: 'Hero section',
		layoutKey: 'hero',
		width: '50',
		wrapperClass: 'highlight',
		condValue: '1',
		groupTitle: 'Event details',
		message: 'Fill in what you can. Leave the rest blank.',
		checkboxText: 'This listing is paid',
		locationValue: '42',
		groupDescription: 'Shown on event posts only. Ask the marketing team before renaming fields.'
	};

	// Per type: an example default value and an example placeholder.
	var DEFAULT_EXAMPLES = {
		text: 'Untitled', textarea: 'A short description', number: '10', range: '5', email: 'name@example.com',
		url: 'https://example.com', select: 'pro (the value, not the label)', checkbox: 'walk,groom (values, comma separated)',
		radio: 'm', button_group: 'a', true_false: '1 (ticked) or 0', date: '2026-12-25', date_time_picker: '2026-12-25 18:30',
		time_picker: '09:15', color: '#fe4164'
	};

	var PLACEHOLDER_EXAMPLES = {
		text: 'Spring sale', textarea: 'Write a short summary…', number: '25', email: 'name@example.com',
		url: 'https://example.com', password: 'Paste your API key', oembed: 'https://www.youtube.com/watch?v=…'
	};

	function eg( text ) {
		return i18n.eg + ' ' + text;
	}

	/* Helpers ---------------------------------------------------------- */

	/**
	 * Builds an element. Strings are always inserted as text, never as HTML.
	 */
	function el( tag, attrs, children ) {
		var $e = $( '<' + tag + '>' );

		$.each( attrs || {}, function ( key, value ) {
			if ( key === 'text' ) {
				$e.text( value );
			} else if ( key === 'class' ) {
				$e.addClass( value );
			} else if ( value !== null && value !== undefined && value !== false ) {
				$e.attr( key, value === true ? key : value );
			}
		} );

		$.each( [].concat( children || [] ), function ( _, child ) {
			if ( child === null || child === undefined || child === false ) {
				return;
			}

			$e.append( typeof child === 'string' ? document.createTextNode( child ) : child );
		} );

		return $e;
	}

	function icon( name ) {
		return el( 'span', { 'class': 'dashicons ' + name, 'aria-hidden': 'true' } );
	}

	function slug( text ) {
		return String( text ).toLowerCase().replace( /[^a-z0-9]+/g, '_' ).replace( /^_+|_+$/g, '' );
	}

	function blank( value ) {
		return value === undefined || value === null ? '' : value;
	}

	function button( text, onClick, className ) {
		return el( 'button', { type: 'button', 'class': className || 'button-link', text: text } ).on( 'click', function ( e ) {
			e.preventDefault();
			onClick.call( this );
		} );
	}

	function iconButton( name, title, onClick, className ) {
		return el( 'button', { type: 'button', 'class': 'escfb-iconbtn ' + ( className || '' ), title: title, 'aria-label': title }, [ icon( name ) ] ).on( 'click', function ( e ) {
			e.preventDefault();
			onClick.call( this );
		} );
	}

	function select( options, current, onChange ) {
		var $s = el( 'select' ),
			found = false;

		$.each( options, function ( _, option ) {
			if ( String( option.value ) === String( current ) ) {
				found = true;
			}
			$s.append( el( 'option', { value: option.value, text: option.label } ) );
		} );

		if ( ! found && current !== '' && current !== undefined ) {
			$s.append( el( 'option', { value: current, text: current } ) );
		}

		$s.val( current );

		return $s.on( 'change', function () {
			onChange( this.value );
		} );
	}

	function textInput( type, field, key, attrs ) {
		return el( 'input', $.extend( { type: type }, attrs ) )
			.val( blank( field[ key ] ) )
			.on( 'input', function () {
				field[ key ] = this.value;
			} );
	}

	function textArea( field, key, rows ) {
		return el( 'textarea', { rows: rows || 3 } )
			.val( blank( field[ key ] ) )
			.on( 'input', function () {
				field[ key ] = this.value;
			} );
	}

	/**
	 * A switch bound to a boolean property.
	 */
	function toggle( field, key, text ) {
		var $c = el( 'input', { type: 'checkbox' } ).prop( 'checked', !! field[ key ] ).on( 'change', function () {
			field[ key ] = this.checked;
		} );

		return el( 'label', { 'class': 'escfb-switch' }, [ $c, el( 'span', { 'class': 'escfb-slider' } ), text ? el( 'span', { 'class': 'escfb-switch-text', text: text } ) : null ] );
	}

	/**
	 * A row of tick boxes bound to an array property.
	 */
	function chips( field, key, options ) {
		var $wrap = el( 'div', { 'class': 'escfb-chips' } );

		if ( ! $.isArray( field[ key ] ) ) {
			field[ key ] = [];
		}

		$.each( options, function ( _, option ) {
			var $c = el( 'input', { type: 'checkbox' } ).prop( 'checked', $.inArray( option.value, field[ key ] ) !== -1 ).on( 'change', function () {
				var chosen = [];

				$wrap.find( 'input' ).each( function ( i ) {
					if ( this.checked ) {
						chosen.push( options[ i ].value );
					}
				} );

				field[ key ] = chosen;
			} );

			$wrap.append( el( 'label', { 'class': 'escfb-chip' }, [ $c, el( 'span', { text: option.label } ) ] ) );
		} );

		return $wrap;
	}

	/**
	 * A labelled control. `wide` makes it span the whole panel.
	 */
	function setting( label, $control, help, wide ) {
		return el( 'div', { 'class': 'escfb-setting' + ( wide ? ' is-wide' : '' ) }, [
			label ? el( 'label', { 'class': 'escfb-setting-label', text: label } ) : null,
			el( 'div', { 'class': 'escfb-setting-control' }, [ $control, help ? el( 'p', { 'class': 'description', text: help } ) : null ] )
		] );
	}

	/* State ------------------------------------------------------------ */

	function newField() {
		return {
			name: '', label: '', type: 'text', required: false, instructions: '', 'default': '',
			placeholder: '', width: 0, 'class': '', wrapper_id: '', allow_binding: false, choices: [], min: '', max: '', step: '',
			minlength: '', maxlength: '', pattern: '', rows: '', multiple: false, allow_null: false,
			message: '', layout: 'vertical', media_buttons: true, conditional: [],
			button_label: '', clone_group: '', sub_fields: [], layouts: [],
			post_types: [], taxonomy: '', roles: [], return_format: '', open: false,
			display: '', prefix_label: false, prefix_name: false, new_lines: '', prepend: '', append: '',
			allow_custom: false, save_custom: false, toggle_all: false, other_choice: false, save_other_choice: false, enable_opacity: false, ui: false, ajax: false, ui_on_text: '', ui_off_text: '', field_type: 'picker', elements: [], placement: 'top', delay: false, collapsed: '', pagination: false, rows_per_page: 20, clone_layout: 'block',
			create_terms: false, save_terms: false, load_terms: false, display_format: '', first_day: 1, multi_expand: false, endpoint: false, terms: [], clone_fields: [],
			
			library: 'all', mime_types: '', min_size: '', max_size: '', min_width: '', max_width: '', min_height: '', max_height: '', preview_size: 'thumbnail', insert: 'append',
			editor_tabs: 'all', toolbar: 'full', embed_width: '', embed_height: '', post_status: [], filters: [ 'search', 'post_type' ],
			_open: true, _auto: true, _tab: 'general'
		};
	}

	function wrap( items ) {
		return $.map( items, function ( item ) {
			return [ item ];
		} );
	}

	/**
	 * Gives a field loaded from the server every property the editor expects, at every level.
	 */
	function hydrate( field ) {
		var out = $.extend( newField(), field, { _open: false, _auto: false } );

		out.sub_fields = wrap( $.map( out.sub_fields || [], function ( sub ) {
			return [ hydrate( sub ) ];
		} ) );

		out.layouts = wrap( $.map( out.layouts || [], function ( layout ) {
			return [ {
				key: layout.key,
				label: layout.label,
				display: layout.display || '',
				min: layout.min === undefined ? '' : layout.min,
				max: layout.max === undefined ? '' : layout.max,
				sub_fields: wrap( $.map( layout.sub_fields || [], function ( sub ) {
					return [ hydrate( sub ) ];
				} ) ),
				_auto: false
			} ];
		} ) );

		return out;
	}

	function initState( group ) {
		return {
			title: group.title || '',
			position: group.position || 'normal',
			priority: group.priority || 'default',
			show_in_rest: !! group.show_in_rest,
			active: group.active === undefined ? true : !! group.active,
			menu_order: group.menu_order || 0,
			description: group.description || '',
			style: group.style || 'default',
			label_placement: group.label_placement || 'top',
			instruction_placement: group.instruction_placement || 'label',
			hide_on_screen: $.isArray( group.hide_on_screen ) ? group.hide_on_screen.slice() : [],
			fields: wrap( $.map( group.fields || [], function ( field ) {
				return [ hydrate( field ) ];
			} ) ),
			location: Array.isArray( group.location ) ? group.location : []
		};
	}

	/**
	 * Copies the state for posting, leaving out the editor's own bookkeeping (keys starting with _).
	 */
	function strip( value, key ) {
		if ( Array.isArray( value ) ) {
			return $.map( value, function ( item ) {
				return [ strip( item ) ];
			} );
		}

		if ( value && typeof value === 'object' ) {
			var out = {};

			$.each( value, function ( k, v ) {
				if ( k.charAt( 0 ) !== '_' ) {
					out[ k ] = strip( v, k );
				}
			} );

			return out;
		}

		return key === 'width' ? ( parseInt( value, 10 ) || 0 ) : value;
	}

	function serialize() {
		return {
			title: state.title,
			position: state.position,
			priority: state.priority,
			show_in_rest: state.show_in_rest,
			active: state.active,
			menu_order: parseInt( state.menu_order, 10 ) || 0,
			description: state.description,
			style: state.style,
			label_placement: state.label_placement,
			instruction_placement: state.instruction_placement,
			hide_on_screen: state.hide_on_screen,
			location: state.location,
			fields: strip( state.fields )
		};
	}

	/* Field type picker ------------------------------------------------ */

	function typeInfo( slugName ) {
		return cfg.types[ slugName ] || { label: slugName, category: 'basic', icon: 'dashicons-admin-generic', desc: '', stores: true, formats: [], settings: [] };
	}

	function categoryLabel( value ) {
		var found = '';

		$.each( cfg.categories, function ( _, category ) {
			if ( category.value === value ) {
				found = category.label;
			}
		} );

		return found;
	}

	/**
	 * Types that match a search, grouped in category order.
	 *
	 * @return {Array} [ { category, label, types: [ { value, info } ] } ]
	 */
	function matchingTypes( query, onlyCategory ) {
		var needle = $.trim( query ).toLowerCase(),
			groups = [];

		$.each( cfg.categories, function ( _, category ) {
			var types = [];

			if ( onlyCategory && onlyCategory !== category.value ) {
				return;
			}

			$.each( cfg.types, function ( value, info ) {
				var hay = ( info.label + ' ' + value + ' ' + info.desc + ' ' + category.label ).toLowerCase();

				if ( info.category === category.value && ( ! needle || hay.indexOf( needle ) !== -1 ) ) {
					types.push( { value: value, info: info } );
				}
			} );

			types.sort( function ( a, b ) {
				return a.info.label.localeCompare( b.info.label );
			} );

			if ( types.length ) {
				groups.push( { category: category.value, label: category.label, types: types } );
			}
		} );

		return groups;
	}

	function typeBadge( value ) {
		return el( 'span', { 'class': 'escfb-badge escfb-cat-' + typeInfo( value ).category }, [ icon( typeInfo( value ).icon ) ] );
	}

	/**
	 * The field type control: a button that opens a searchable, grouped list, plus a
	 * "Browse fields" button that opens a window with descriptions.
	 */
	function typePicker( field, onChange ) {
		var $wrap = el( 'div', { 'class': 'escfb-typepicker' } ),
			$button = el( 'button', { type: 'button', 'class': 'escfb-typebtn', 'aria-haspopup': 'listbox', 'aria-expanded': 'false' } ),
			$pop = null;

		function drawButton() {
			$button.empty().append(
				typeBadge( field.type ),
				el( 'span', { 'class': 'escfb-typebtn-label', text: typeInfo( field.type ).label } ),
				icon( 'dashicons-arrow-down-alt2 escfb-caret' )
			);
		}

		function close() {
			if ( $pop ) {
				$pop.remove();
				$pop = null;
			}

			$( document ).off( '.escfbpop' );
			$button.attr( 'aria-expanded', 'false' );
			closePopover = $.noop;
		}

		function choose( value ) {
			close();

			if ( value !== field.type ) {
				onChange( value );
			}
		}

		function open() {
			var $search = el( 'input', { type: 'search', 'class': 'escfb-pop-search', placeholder: i18n.searchTypes, 'aria-label': i18n.searchTypes, autocomplete: 'off' } ),
				$list = el( 'div', { 'class': 'escfb-pop-list', role: 'listbox' } );

			closePopover();

			function options() {
				return $list.find( '.escfb-opt' );
			}

			function activate( $option ) {
				options().removeClass( 'is-active' );
				$option.addClass( 'is-active' );

				if ( $option.length && $option[ 0 ].scrollIntoView ) {
					$option[ 0 ].scrollIntoView( { block: 'nearest' } );
				}
			}

			function draw() {
				var groups = matchingTypes( $search.val() );

				$list.empty();

				if ( ! groups.length ) {
					$list.append( el( 'p', { 'class': 'escfb-pop-empty', text: i18n.noTypes } ) );
					return;
				}

				$.each( groups, function ( _, group ) {
					$list.append( el( 'div', { 'class': 'escfb-pop-group', text: group.label } ) );

					$.each( group.types, function ( __, type ) {
						var $option = el( 'div', { 'class': 'escfb-opt' + ( type.value === field.type ? ' is-current' : '' ), role: 'option', 'data-type': type.value }, [
							typeBadge( type.value ),
							el( 'span', { 'class': 'escfb-opt-label', text: type.info.label } ),
							type.value === field.type ? icon( 'dashicons-yes escfb-tick' ) : null
						] );

						$option.on( 'mousedown', function ( e ) {
							e.preventDefault();
							choose( type.value );
						} ).on( 'mousemove', function () {
							activate( $option );
						} );

						$list.append( $option );
					} );
				} );

				activate( $list.find( '.escfb-opt.is-current' ).first().length && ! $search.val() ? $list.find( '.escfb-opt.is-current' ).first() : options().first() );
			}

			$pop = el( 'div', { 'class': 'escfb-pop' }, [ el( 'div', { 'class': 'escfb-pop-head' }, [ icon( 'dashicons-search' ), $search ] ), $list ] );
			$wrap.append( $pop );
			$button.attr( 'aria-expanded', 'true' );
			draw();
			$search.trigger( 'focus' );

			$search.on( 'input', draw ).on( 'keydown', function ( e ) {
				var $all = options(),
					index = $all.index( $all.filter( '.is-active' ) );

				if ( e.which === 40 ) {
					e.preventDefault();
					activate( $all.eq( Math.min( index + 1, $all.length - 1 ) ) );
				} else if ( e.which === 38 ) {
					e.preventDefault();
					activate( $all.eq( Math.max( index - 1, 0 ) ) );
				} else if ( e.which === 13 ) {
					e.preventDefault();
					if ( $all.filter( '.is-active' ).length ) {
						choose( $all.filter( '.is-active' ).attr( 'data-type' ) );
					}
				} else if ( e.which === 27 ) {
					e.preventDefault();
					close();
					$button.trigger( 'focus' );
				}
			} );

			$( document ).on( 'mousedown.escfbpop', function ( e ) {
				if ( ! $( e.target ).closest( $pop ).length && ! $( e.target ).closest( $button ).length ) {
					close();
				}
			} );

			closePopover = close;
		}

		$button.on( 'click', function ( e ) {
			e.preventDefault();

			if ( $pop ) {
				close();
			} else {
				open();
			}
		} );

		drawButton();

		return $wrap.append( $button, button( i18n.browseFields, function () {
			close();
			browseTypes( field, onChange );
		}, 'button escfb-browse' ).prepend( icon( 'dashicons-screenoptions' ) ) );
	}

	/**
	 * The "Browse fields" window: categories on the left, a card for every type.
	 */
	function browseTypes( field, onChange ) {
		var category = '',
			$search = el( 'input', { type: 'search', 'class': 'escfb-modal-search', placeholder: i18n.searchTypes, autocomplete: 'off' } ),
			$nav = el( 'ul', { 'class': 'escfb-modal-nav' } ),
			$grid = el( 'div', { 'class': 'escfb-modal-grid' } ),
			$modal,
			$backdrop;

		function close() {
			$( document ).off( 'keydown.escfbmodal' );
			$backdrop.remove();
		}

		function drawNav() {
			$nav.empty();

			$.each( [ { value: '', label: i18n.allTypes } ].concat( cfg.categories ), function ( _, item ) {
				var $item = el( 'li', { 'class': item.value === category ? 'is-active' : '' }, [ el( 'button', { type: 'button', text: item.label } ) ] );

				$item.on( 'click', function () {
					category = item.value;
					drawNav();
					drawGrid();
				} );

				$nav.append( $item );
			} );
		}

		function drawGrid() {
			var groups = matchingTypes( $search.val(), category );

			$grid.empty();

			if ( ! groups.length ) {
				$grid.append( el( 'p', { 'class': 'escfb-pop-empty', text: i18n.noTypes } ) );
				return;
			}

			$.each( groups, function ( _, group ) {
				$grid.append( el( 'h3', { 'class': 'escfb-modal-heading', text: group.label } ) );

				var $cards = el( 'div', { 'class': 'escfb-cards' } );

				$.each( group.types, function ( __, type ) {
					$cards.append( el( 'button', { type: 'button', 'class': 'escfb-card' + ( type.value === field.type ? ' is-current' : '' ) }, [
						typeBadge( type.value ),
						el( 'span', { 'class': 'escfb-card-text' }, [
							el( 'strong', { text: type.info.label } ),
							el( 'span', { text: type.info.desc } )
						] )
					] ).on( 'click', function () {
						close();

						if ( type.value !== field.type ) {
							onChange( type.value );
						}
					} ) );
				} );

				$grid.append( $cards );
			} );
		}

		$modal = el( 'div', { 'class': 'escfb-modal', role: 'dialog', 'aria-modal': 'true', 'aria-label': i18n.browseFields }, [
			el( 'div', { 'class': 'escfb-modal-head' }, [
				el( 'h2', { text: i18n.browseFields } ),
				$search,
				iconButton( 'dashicons-no-alt', i18n.closeBrowse, close, 'escfb-modal-close' )
			] ),
			el( 'div', { 'class': 'escfb-modal-body' }, [ $nav, $grid ] )
		] );

		$backdrop = el( 'div', { 'class': 'escfb-backdrop' }, [ $modal ] ).on( 'mousedown', function ( e ) {
			if ( e.target === this ) {
				close();
			}
		} );

		$( 'body' ).append( $backdrop );
		$( document ).on( 'keydown.escfbmodal', function ( e ) {
			if ( e.which === 27 ) {
				close();
			}
		} );

		$search.on( 'input', drawGrid );
		drawNav();
		drawGrid();
		$search.trigger( 'focus' );
	}

	/* Fields ----------------------------------------------------------- */

	/**
	 * One sortable list of fields with its Add button. Used for the group's
	 * own fields and, inside the panel of a repeater or layout, for sub fields.
	 */
	function renderFieldList( list, depth ) {
		var $wrap = el( 'div', { 'class': 'escfb-fieldlist' } ),
			$list = el( 'div', { 'class': 'escfb-list' } );

		$.each( list, function ( index, field ) {
			$list.append( renderField( field, list, index, depth ) );
		} );

		$list.sortable( {
			handle: '> .escfb-head .escfb-handle',
			axis: 'y',
			items: '> .escfb-field',
			tolerance: 'pointer',
			update: function () {
				var order = $list.children( '.escfb-field' ).map( function () {
						return $( this ).data( 'idx' );
					} ).get(),
					reordered = wrap( $.map( order, function ( i ) {
						return [ list[ i ] ];
					} ) );

				list.splice.apply( list, [ 0, list.length ].concat( reordered ) );
				render();
			}
		} );

		if ( list.length ) {
			$wrap.append( $list );
		}

		$wrap.append( button( i18n.addField, function () {
			var added = newField();

			added._focus = true;
			list.push( added );
			render();
		}, 'button button-secondary escfb-add' ).prepend( icon( 'dashicons-plus-alt2' ) ) );

		return $wrap;
	}

	function renderFields() {
		var count = state.fields.length,
			$card = el( 'section', { 'class': 'escfb-card-box escfb-fields-card' } ),
			$head = el( 'header', { 'class': 'escfb-card-head' }, [
				el( 'h2', { text: i18n.fields } ),
				el( 'span', { 'class': 'escfb-count', text: count === 1 ? i18n.fieldOne : i18n.fieldCount.replace( '%d', count ) } )
			] );

		$card.append( $head );

		if ( ! count ) {
			$card.append( el( 'div', { 'class': 'escfb-empty' }, [
				el( 'span', { 'class': 'escfb-empty-icon' }, [ icon( 'dashicons-plus-alt2' ) ] ),
				el( 'h3', { text: i18n.emptyTitle } ),
				el( 'p', { text: i18n.emptyText } ),
				button( i18n.addField, function () {
					var added = newField();

					added._focus = true;
					state.fields.push( added );
					render();
				}, 'button button-primary button-hero' )
			] ) );
		} else {
			$card.append( el( 'div', { 'class': 'escfb-card-body' }, [ renderFieldList( state.fields, 1 ) ] ) );
		}

		return $card;
	}

	function renderField( field, list, index, depth ) {
		var info = typeInfo( field.type ),
			$item = el( 'div', { 'class': 'escfb-field' + ( field._open ? ' is-open' : '' ) } ).data( 'idx', index ),
			$label = el( 'strong', { 'class': 'escfb-label', text: field.label || i18n.unnamed } ),
			$name = el( 'code', { 'class': 'escfb-name', text: field.name } ),
			refs = { $label: $label, $name: $name },
			$badges = el( 'span', { 'class': 'escfb-badges' } ),
			$head;

		if ( field.required && info.stores ) {
			$badges.append( el( 'span', { 'class': 'escfb-pill escfb-pill-required', text: i18n.badgeRequired } ) );
		}

		if ( field.conditional && field.conditional.length ) {
			$badges.append( el( 'span', { 'class': 'escfb-pill escfb-pill-logic', text: i18n.badgeLogic } ) );
		}

		$head = el( 'div', { 'class': 'escfb-head' }, [
			el( 'span', { 'class': 'escfb-handle dashicons dashicons-menu', title: i18n.dragToReorder } ),
			typeBadge( field.type ),
			el( 'span', { 'class': 'escfb-titles' }, [ $label, $name ] ),
			$badges,
			el( 'span', { 'class': 'escfb-type', text: info.label } ),
			el( 'span', { 'class': 'escfb-actions' }, [
				iconButton( field._open ? 'dashicons-arrow-up-alt2' : 'dashicons-edit', field._open ? i18n.close : i18n.edit, function () {
					field._open = ! field._open;
					render();
				} ),
				iconButton( 'dashicons-admin-page', i18n.duplicate, function () {
					var copy = $.extend( true, {}, field ),
						taken = $.map( list, function ( f ) { return f.name; } ),
						base = field.name || 'field',
						n = 2;

					copy.name = base + '_copy';
					while ( $.inArray( copy.name, taken ) !== -1 ) {
						copy.name = base + '_copy' + n++;
					}
					copy.label = ( field.label || '' ) + ' (copy)';
					copy._auto = false;
					copy._open = true;
					list.splice( index + 1, 0, copy );
					render();
				} ),
				iconButton( 'dashicons-trash', i18n.delete, function () {
					if ( window.confirm( i18n.confirmDelete ) ) {
						list.splice( index, 1 );
						render();
					}
				}, 'escfb-delete' )
			] )
		] );

		$head.on( 'click', function ( e ) {
			if ( $( e.target ).closest( '.escfb-actions, .escfb-handle' ).length ) {
				return;
			}

			field._open = ! field._open;
			render();
		} );

		$item.append( $head );

		if ( field._open ) {
			$item.append( renderPanel( field, list, depth, refs ) );
		}

		return $item;
	}

	function limitLabel( field, which ) {
		if ( field.type === 'gallery' ) {
			return which === 'min' ? i18n.minImages : i18n.maxImages;
		}

		if ( field.type === 'repeater' || field.type === 'flexible_content' ) {
			return which === 'min' ? i18n.minRows : i18n.maxRows;
		}

		if ( $.inArray( field.type, RELATIONAL ) !== -1 ) {
			return which === 'min' ? i18n.minItems : i18n.maxItems;
		}

		return which === 'min' ? i18n.min : i18n.max;
	}

	function isMulti( field ) {
		return field.type === 'checkbox' || ( field.type === 'select' && field.multiple );
	}

	/**
	 * Settings that belong to the type itself rather than to every field.
	 */
	function typeSettingKeys( info ) {
		return $.grep( info.settings, function ( key ) {
			return key !== 'default' && key !== 'placeholder';
		} );
	}

	/* What each type is for, in a sentence, shown under the type picker. */

	var HOWTO = {
		tab: 'Starts a new tab. Every field after this one, up to the next tab, appears inside it.',
		accordion: 'Starts a collapsible section. The fields after it, up to the next accordion or tab, are tucked inside.',
		message: 'Shows a note to the person filling in the form. It stores nothing.',
		repeater: 'Rows of the same fields that people can add, remove and reorder. Define the sub fields below.',
		flexible_content: 'Rows where each row picks one layout, and every layout has its own fields. Add the layouts below.',
		clone: 'Re-uses another field group here, either as one block or merged into this group.',
		group: 'Several fields kept together and stored as one value. Add the sub fields below.',
		select: 'A drop-down. List the choices below, one per line.',
		checkbox: 'Tick any number of choices. List the choices below, one per line.',
		radio: 'Pick exactly one choice. List the choices below, one per line.',
		button_group: 'Pick one choice from a row of buttons. List the choices below, one per line.',
		relationship: 'Search a list of posts and order the ones you pick.',
		post_object: 'Pick one or more posts, pages or custom posts.',
		page_link: 'Pick a page or post and use its address.',
		user: 'Pick one or more users, optionally limited to some roles.',
		taxonomy: 'Pick terms from one taxonomy.',
		google_map: 'An address with coordinates. The front end shows an embedded map.'
	};

	var CHOICE_TYPES = [ 'select', 'radio', 'button_group', 'checkbox' ],
		radioCounter = 0;

	/**
	 * A row of radio buttons bound to a string property.
	 */
	function radios( field, key, options, fallback ) {
		var group = 'escfb-r' + ( radioCounter++ ),
			current = field[ key ] || fallback,
			$wrap = el( 'div', { 'class': 'escfb-radios' } );

		$.each( options, function ( _, option ) {
			var $r = el( 'input', { type: 'radio', name: group } ).prop( 'checked', String( option.value ) === String( current ) ).on( 'change', function () {
				if ( this.checked ) {
					field[ key ] = option.value;
				}
			} );

			$wrap.append( el( 'label', { 'class': 'escfb-radio' }, [ $r, el( 'span', { text: option.label } ) ] ) );
		} );

		return $wrap;
	}

	/**
	 * A format control: radio buttons for the presets, plus a custom box for date and time types.
	 *
	 * @param {Object} field   The field being edited.
	 * @param {Object} info    Its type.
	 * @param {string} key     Which property to set: return_format or display_format.
	 * @param {Array}  formats The presets, { value, label }.
	 */
	function formatPicker( field, info, key, formats ) {
		var presets, group, custom, $custom, $wrap;

		key = key || 'return_format';
		formats = formats || info.formats;

		if ( ! info.openFormats ) {
			return radios( field, key, formats, formats[ 0 ].value );
		}

		presets = $.map( formats, function ( f ) {
			return f.value;
		} );
		group = 'escfb-r' + ( radioCounter++ );
		custom = field[ key ] && $.inArray( field[ key ], presets ) === -1;
		$wrap = el( 'div', { 'class': 'escfb-radios escfb-radios--stack' } );
		$custom = el( 'input', { type: 'text', placeholder: eg( 'd M Y' ), spellcheck: 'false', 'class': 'escfb-format-custom' } )
			.val( custom ? field[ key ] : '' )
			.prop( 'disabled', ! custom )
			.on( 'input', function () {
				field[ key ] = this.value;
			} );

		$.each( formats, function ( _, option ) {
			var checked = custom ? false : ( field[ key ] ? field[ key ] === option.value : option.value === formats[ 0 ].value );

			$wrap.append( el( 'label', { 'class': 'escfb-radio' }, [
				el( 'input', { type: 'radio', name: group } ).prop( 'checked', checked ).on( 'change', function () {
					field[ key ] = option.value;
					$custom.prop( 'disabled', true );
				} ),
				el( 'span', { text: option.label } )
			] ) );
		} );

		$wrap.append( el( 'label', { 'class': 'escfb-radio escfb-radio--custom' }, [
			el( 'input', { type: 'radio', name: group } ).prop( 'checked', !! custom ).on( 'change', function () {
				$custom.prop( 'disabled', false ).trigger( 'focus' );
				field[ key ] = $custom.val();
			} ),
			el( 'span', { text: i18n.formatCustom } ),
			$custom
		] ) );

		return $wrap;
	}

	/**
	 * A multi-select list of terms, for limiting which posts a picker offers.
	 */
	function termsPicker( field ) {
		var $s = el( 'select', { multiple: true, size: 6, 'class': 'escfb-terms' } );

		$.each( cfg.lists.terms, function ( _, term ) {
			$s.append( el( 'option', { value: term.value, text: term.label } ).prop( 'selected', $.inArray( term.value, field.terms ) !== -1 ) );
		} );

		return $s.on( 'change', function () {
			field.terms = $( this ).val() || [];
		} );
	}
	/* Choices as text: one per line, "value : Label". */

	function choicesToText( choices ) {
		return $.map( choices, function ( choice ) {
			if ( choice.value === '' && choice.label === '' ) {
				return null;
			}

			return choice.label === '' || choice.label === choice.value ? choice.value : choice.value + ' : ' + choice.label;
		} ).join( '\n' );
	}

	function textToChoices( text ) {
		return wrap( $.map( String( text ).split( /\r?\n/ ), function ( line ) {
			var at = line.indexOf( ':' ),
				value,
				label;

			if ( $.trim( line ) === '' ) {
				return null;
			}

			value = $.trim( at === -1 ? line : line.slice( 0, at ) );
			label = $.trim( at === -1 ? line : line.slice( at + 1 ) );

			return [ { value: value, label: label === '' ? value : label } ];
		} ) );
	}

	function choicesTextarea( field ) {
		return el( 'textarea', { rows: 5, spellcheck: 'false', 'class': 'escfb-choices-text', placeholder: eg( 'dogs : Dogs' ) + '\n' + eg( 'cats : Cats' ) } )
			.val( choicesToText( field.choices ) )
			.on( 'input', function () {
				field.choices = textToChoices( this.value );
			} );
	}

	function choiceOptions( field ) {
		return wrap( $.map( field.choices, function ( choice ) {
			return choice.value === '' ? null : [ { value: choice.value, label: choice.label || choice.value } ];
		} ) );
	}

	/**
	 * The default value control for a type: a pick-list of the choices for choice types,
	 * a switch for true / false, a date or time box for date types, otherwise text.
	 */
	function defaultControl( field ) {
		var t = field.type,
			current = String( blank( field[ 'default' ] ) ),
			options,
			proxy,
			$chips;

		if ( $.inArray( t, CHOICE_TYPES ) !== -1 ) {
			options = choiceOptions( field );

			if ( isMulti( field ) ) {
				proxy = { v: $.grep( $.map( current.split( ',' ), $.trim ), function ( s ) { return s !== ''; } ) };
				$chips = chips( proxy, 'v', options );

				return $chips.on( 'change', function () {
					field[ 'default' ] = proxy.v.join( ',' );
				} );
			}

			return select( [ { value: '', label: i18n.defaultNone } ].concat( options ), current, function ( value ) {
				field[ 'default' ] = value;
			} );
		}

		if ( t === 'true_false' ) {
			return el( 'label', { 'class': 'escfb-switch' }, [
				el( 'input', { type: 'checkbox' } ).prop( 'checked', current === '1' ).on( 'change', function () {
					field[ 'default' ] = this.checked ? '1' : '0';
				} ),
				el( 'span', { 'class': 'escfb-slider' } ),
				el( 'span', { 'class': 'escfb-switch-text', text: i18n.ticked } )
			] );
		}

		if ( t === 'date' || t === 'time_picker' ) {
			return el( 'input', { type: t === 'date' ? 'date' : 'time' } ).val( current ).on( 'input', function () {
				field[ 'default' ] = this.value;
			} );
		}

		if ( t === 'date_time_picker' ) {
			return el( 'input', { type: 'datetime-local' } ).val( current.replace( ' ', 'T' ) ).on( 'input', function () {
				field[ 'default' ] = this.value.replace( 'T', ' ' );
			} );
		}

		if ( t === 'number' || t === 'range' ) {
			return textInput( 'number', field, 'default', { step: 'any', placeholder: eg( DEFAULT_EXAMPLES[ t ] ) } );
		}

		return textInput( 'text', field, 'default', { placeholder: eg( DEFAULT_EXAMPLES[ t ] || EXAMPLES.condValue ) } );
	}

	/* Live preview: a rough picture of the field as people will meet it. */

	function pvInput( type, attrs ) {
		return el( 'input', $.extend( { type: type, disabled: true, 'class': 'escfb-pv-input' }, attrs ) );
	}

	function pvLabels( field ) {
		var labels = $.map( choiceOptions( field ), function ( o ) {
			return o.label;
		} );

		return labels.length ? labels : [ i18n.choiceOne, i18n.choiceTwo ];
	}

	function pvFaux( text ) {
		return el( 'div', { 'class': 'escfb-pv-sub' }, [ el( 'span', { 'class': 'escfb-pv-sublabel', text: text } ), el( 'span', { 'class': 'escfb-pv-bar' } ) ] );
	}

	function pvSubFields( subs ) {
		var $out = el( 'div', { 'class': 'escfb-pv-subs' } );

		$.each( subs.length ? subs : [ {}, {} ], function ( _, sub ) {
			$out.append( pvFaux( sub.label || i18n.subFieldSample ) );
		} );

		return $out;
	}

	function pvBody( field, info ) {
		var t = field.type,
			labels = pvLabels( field ),
			current = String( blank( field[ 'default' ] ) ),
			$box = el( 'div' ),
			attrs,
			cloneLabel = i18n.noGroup;

		switch ( t ) {
			case 'tab':
				return el( 'div', { 'class': 'escfb-pv-tabs' }, [ el( 'span', { 'class': 'is-active', text: field.label || i18n.unnamed } ), el( 'span', { text: '…' } ) ] );
			case 'accordion':
				return el( 'div', { 'class': 'escfb-pv-acc' }, [ el( 'strong', { text: field.label || i18n.unnamed } ), icon( 'dashicons-arrow-' + ( field.open ? 'up' : 'down' ) + '-alt2' ) ] );
			case 'message':
				return el( 'div', { 'class': 'escfb-pv-note', text: field.message || eg( EXAMPLES.message ) } );
			case 'textarea':
				return el( 'textarea', { rows: field.rows || 3, disabled: true, 'class': 'escfb-pv-input', placeholder: field.placeholder } ).val( current );
			case 'range':
				return el( 'div', { 'class': 'escfb-pv-range' }, [ pvInput( 'range' ), el( 'strong', { text: current || field.min || '0' } ) ] );
			case 'select':
				$box = el( 'select', { disabled: true, 'class': 'escfb-pv-input', multiple: !! field.multiple, size: field.multiple ? 3 : null } );
				if ( field.allow_null && ! field.multiple ) {
					$box.append( el( 'option', { text: '- Select -' } ) );
				}
				$.each( labels, function ( _, label ) {
					$box.append( el( 'option', { text: label } ) );
				} );
				return $box;
			case 'checkbox':
			case 'radio':
				$box = el( 'div', { 'class': 'escfb-pv-choices' + ( field.layout === 'horizontal' ? ' is-horizontal' : '' ) } );
				$.each( labels, function ( _, label ) {
					$box.append( el( 'label', {}, [ el( 'input', { type: t, disabled: true } ), ' ' + label ] ) );
				} );
				return $box;
			case 'button_group':
				$box = el( 'div', { 'class': 'escfb-pv-segment' } );
				$.each( labels, function ( i, label ) {
					$box.append( el( 'span', { 'class': i === 0 ? 'is-on' : '', text: label } ) );
				} );
				return $box;
			case 'true_false':
				return el( 'label', { 'class': 'escfb-switch' }, [ el( 'input', { type: 'checkbox', disabled: true } ), el( 'span', { 'class': 'escfb-slider' } ), el( 'span', { 'class': 'escfb-switch-text', text: field.message || '' } ) ] );
			case 'image':
			case 'file':
				return el( 'div', { 'class': 'escfb-pv-btn', text: t === 'image' ? i18n.selectImage : i18n.selectFile } );
			case 'gallery':
				return el( 'div', { 'class': 'escfb-pv-gallery' }, [ el( 'span' ), el( 'span' ), el( 'span' ), el( 'em', { text: i18n.addImages } ) ] );
			case 'wysiwyg':
				return el( 'div', { 'class': 'escfb-pv-editor' }, [ el( 'div', { 'class': 'escfb-pv-toolbar', text: field.toolbar === 'basic' ? 'B  I  “  ≡' : 'B  I  U  “  ≡  ⋮  ⌗  ✎' } ), el( 'div', { 'class': 'escfb-pv-editor-body', text: ( field.editor_tabs === 'text' ? 'HTML' : '' ) } ) ] );
			case 'link':
				return el( 'div', { 'class': 'escfb-pv-stack' }, [ pvInput( 'text', { placeholder: 'https://' } ), pvInput( 'text', { placeholder: 'Link text' } ) ] );
			case 'google_map':
				return el( 'div', { 'class': 'escfb-pv-stack' }, [ pvInput( 'text', { placeholder: 'Address' } ), el( 'div', { 'class': 'escfb-pv-pair' }, [ pvInput( 'text', { placeholder: 'Latitude' } ), pvInput( 'text', { placeholder: 'Longitude' } ) ] ) ] );
			case 'post_object':
			case 'page_link':
			case 'relationship':
			case 'taxonomy':
			case 'user':
				return el( 'div', { 'class': 'escfb-pv-stack' }, [
					el( 'div', { 'class': 'escfb-pv-chosen' }, [ icon( 'dashicons-' + ( t === 'user' ? 'admin-users' : ( t === 'taxonomy' ? 'category' : 'admin-post' ) ) ), el( 'span', { text: info.label } ), el( 'em', { text: '×' } ) ] ),
					pvInput( 'search', { placeholder: 'Search…' } )
				] );
			case 'group':
			case 'repeater':
				return el( 'div', { 'class': 'escfb-pv-rows escfb-pv-' + ( field.display || 'block' ) }, [
					el( 'div', { 'class': 'escfb-pv-row' }, [ t === 'repeater' ? el( 'span', { 'class': 'escfb-pv-rowno', text: '1' } ) : null, pvSubFields( field.sub_fields ) ] ),
					t === 'repeater' ? el( 'div', { 'class': 'escfb-pv-btn', text: field.button_label || i18n.addRow } ) : null
				] );
			case 'flexible_content':
				return el( 'div', { 'class': 'escfb-pv-rows' }, [
					el( 'div', { 'class': 'escfb-pv-row' }, [ el( 'span', { 'class': 'escfb-pv-rowno', text: field.layouts.length ? field.layouts[ 0 ].label || field.layouts[ 0 ].key : '…' } ), pvSubFields( field.layouts.length ? field.layouts[ 0 ].sub_fields : [] ) ] ),
					el( 'div', { 'class': 'escfb-pv-btn', text: field.button_label || i18n.addRow } )
				] );
			case 'clone':
				$.each( cfg.groups, function ( _, g ) {
					if ( g.value === field.clone_group ) {
						cloneLabel = i18n.fieldsFrom.replace( '%s', g.label );
					}
				} );
				return el( 'div', { 'class': 'escfb-pv-note', text: cloneLabel + ( field.display === 'seamless' ? ' (seamless)' : '' ) } );
			case 'color':
				return el( 'div', { 'class': 'escfb-pv-color' }, [ el( 'span', { 'class': 'escfb-pv-swatch', style: 'background:' + ( /^#[0-9a-f]{3,6}$/i.test( current ) ? current : '#fe4164' ) } ), pvInput( 'text', { value: current || '#fe4164' } ) ] );
			case 'date':
			case 'time_picker':
			case 'date_time_picker':
				return pvInput( t === 'date' ? 'date' : ( t === 'time_picker' ? 'time' : 'datetime-local' ), {} );
			case 'oembed':
				return el( 'div', { 'class': 'escfb-pv-stack' }, [ pvInput( 'text', { placeholder: field.placeholder || 'https://www.youtube.com/watch?v=…' } ), el( 'div', { 'class': 'escfb-pv-video', style: field.embed_width ? 'width:' + Math.min( field.embed_width, 360 ) + 'px' : null }, [ icon( 'dashicons-controls-play' ) ] ) ] );
			default:
				attrs = { placeholder: field.placeholder || '', value: current };
				$box = pvInput( t === 'number' ? 'number' : ( t === 'password' ? 'password' : 'text' ), attrs );

				if ( field.prepend || field.append ) {
					return el( 'div', { 'class': 'escfb-pv-group' }, [ field.prepend ? el( 'span', { text: field.prepend } ) : null, $box, field.append ? el( 'span', { text: field.append } ) : null ] );
				}

				return $box;
		}
	}

	function buildPreview( field, info ) {
		var $box = el( 'div', { 'class': 'escfb-pv' } ),
			shows = field.type !== 'tab' && field.type !== 'accordion' && field.type !== 'message';

		if ( shows ) {
			$box.append( el( 'div', { 'class': 'escfb-pv-label' }, [ field.label || i18n.unnamed, field.required && info.stores ? el( 'span', { 'class': 'escfb-pv-req', text: ' *' } ) : null ] ) );

			if ( field.instructions ) {
				$box.append( el( 'div', { 'class': 'escfb-pv-help', text: field.instructions } ) );
			}
		}

		return $box.append( pvBody( field, info ) );
	}

	/**
	 * Which tab each setting of a field type is on, and in what order, as in ACF PRO.
	 * g = General, v = Validation, p = Presentation. A setting a type has that is not listed here
	 * keeps its default tab and is drawn after the listed ones, so nothing can go missing.
	 */
	var TAB_LAYOUT = {
		text: { g: [ 'default' ], v: [ 'minlength', 'maxlength', 'pattern' ], p: [ 'placeholder', 'affix' ] },
		email: { g: [ 'default' ], p: [ 'placeholder', 'affix' ] },
		url: { g: [ 'default' ], p: [ 'placeholder' ] },
		password: { v: [ 'minlength', 'maxlength' ], p: [ 'placeholder', 'affix' ] },
		textarea: { g: [ 'default' ], v: [ 'minlength', 'maxlength' ], p: [ 'rows', 'placeholder', 'new_lines' ] },
		number: { g: [ 'default' ], v: [ 'min', 'max' ], p: [ 'placeholder', 'step', 'affix' ] },
		range: { g: [ 'default' ], v: [ 'min', 'max' ], p: [ 'step', 'affix' ] },
		wysiwyg: { g: [ 'default' ], p: [ 'editor_tabs', 'toolbar', 'media_buttons', 'delay', 'rows' ] },
		image: { g: [ 'formats', 'library' ], v: [ 'limits', 'mime' ], p: [ 'preview_size' ] },
		file: { g: [ 'formats', 'library' ], v: [ 'limits', 'mime' ] },
		gallery: { g: [ 'formats', 'library' ], v: [ 'min', 'max', 'limits', 'mime' ], p: [ 'insert', 'preview_size' ] },
		select: { g: [ 'choices', 'default', 'formats', 'multiple' ], v: [ 'allow_null' ], p: [ 'select_ui' ] },
		checkbox: { g: [ 'choices', 'default', 'formats' ], v: [ 'custom' ], p: [ 'layout', 'toggle_all' ] },
		radio: { g: [ 'choices', 'default', 'formats' ], v: [ 'allow_null', 'other' ], p: [ 'layout' ] },
		button_group: { g: [ 'choices', 'default', 'formats' ], v: [ 'allow_null' ], p: [ 'layout' ] },
		true_false: { g: [ 'message', 'default' ], p: [ 'tf_ui' ] },
		link: { g: [ 'formats' ] },
		post_object: { g: [ 'post_types', 'post_status', 'terms', 'formats', 'multiple' ], v: [ 'allow_null', 'min', 'max' ] },
		page_link: { g: [ 'post_types', 'post_status', 'terms', 'formats', 'multiple' ], v: [ 'allow_null', 'min', 'max' ] },
		relationship: { g: [ 'post_types', 'post_status', 'terms', 'filters', 'formats' ], v: [ 'min', 'max' ], p: [ 'elements' ] },
		taxonomy: { g: [ 'taxonomy', 'term_options', 'formats', 'appearance', 'multiple' ], v: [ 'allow_null', 'min', 'max' ] },
		user: { g: [ 'roles', 'formats', 'multiple' ], v: [ 'allow_null', 'min', 'max' ] },
		date: { g: [ 'formats', 'first_day', 'default' ] },
		date_time_picker: { g: [ 'formats', 'default' ] },
		time_picker: { g: [ 'formats', 'default' ] },
		color: { g: [ 'default', 'opacity', 'formats' ] },
		google_map: {},
		group: { g: [ 'sub_fields', 'display' ] },
		repeater: { g: [ 'sub_fields', 'display', 'pagination' ], v: [ 'min', 'max' ], p: [ 'collapsed', 'button_label' ] },
		flexible_content: { g: [ 'layouts' ], p: [ 'min', 'max', 'button_label' ] },
		clone: { g: [ 'clone_group', 'clone_fields', 'display', 'clone_layout', 'prefixes' ] },
		accordion: { g: [ 'open', 'multi_expand', 'endpoint' ] },
		tab: { g: [ 'placement', 'endpoint' ] },
		message: { g: [ 'message' ] },
		oembed: { g: [ 'embed' ], p: [ 'placeholder' ] }
	};

	/* The field panel -------------------------------------------------- */

	function renderPanel( field, list, depth, refs ) {
		var info = typeInfo( field.type ),
			has = function ( key ) {
				return $.inArray( key, info.settings ) !== -1;
			},
			tab = field._tab || 'general',
			tabs = [ [ 'general', i18n.tabGeneral ] ],
			$panel = el( 'div', { 'class': 'escfb-panel' } ),
			$tabs = el( 'div', { 'class': 'escfb-tabs', role: 'tablist' } ),
			$body = el( 'div', { 'class': 'escfb-grid' } ),
			$name,
			$labelInput,
			$preview,
			$defaultHolder,
			howto,
			R,
			plan,
			mapped = {};

		// A group or clone is never "empty", so there is nothing to validate on the field itself.
		if ( info.stores && field.type !== 'group' && field.type !== 'clone' ) {
			tabs.push( [ 'validation', i18n.tabValidation ] );
		}

		tabs.push( [ 'presentation', i18n.tabPresentation ], [ 'logic', i18n.tabLogic ] );

		if ( ! $.grep( tabs, function ( t ) { return t[ 0 ] === tab; } ).length ) {
			tab = 'general';
		}

		$.each( tabs, function ( _, item ) {
			$tabs.append( el( 'button', { type: 'button', role: 'tab', 'class': 'escfb-tab' + ( item[ 0 ] === tab ? ' is-active' : '' ), text: item[ 1 ] } ).on( 'click', function () {
				field._tab = item[ 0 ];
				render();
			} ) );
		} );

		/* The settings of a field, one renderer each. TAB_LAYOUT says which tab and in what order. */

		R = {
			sub_fields: { tab: 'general', draw: function () {
				if ( has( 'sub_fields' ) ) {
					$body.append( setting( i18n.subFields, depth >= MAX_DEPTH
						? el( 'p', { 'class': 'description', text: i18n.nestingLimit } )
						: renderFieldList( field.sub_fields, depth + 1 ), null, true ) );
				}
			} },

			layouts: { tab: 'general', draw: function () {
				if ( has( 'layouts' ) ) {
					$body.append( setting( i18n.layouts, depth >= MAX_DEPTH
						? el( 'p', { 'class': 'description', text: i18n.nestingLimit } )
						: layoutsEditor( field, depth ), null, true ) );
				}
			} },

			message: { tab: 'general', draw: function () {
				if ( has( 'message' ) ) {
					if ( field.type === 'message' ) {
						$body.append( setting( i18n.messageBody, textArea( field, 'message', 4 ).attr( 'placeholder', eg( EXAMPLES.message ) ), i18n.messageHelp, true ) );
						$body.append( setting( i18n.newLines, radios( field, 'new_lines', [
							{ value: 'br', label: i18n.newLinesBr },
							{ value: 'wpautop', label: i18n.newLinesAuto },
							{ value: 'none', label: i18n.newLinesNone }
						], 'br' ), null, true ) );
					} else {
						$body.append( setting( i18n.message, textInput( 'text', field, 'message', { placeholder: eg( EXAMPLES.checkboxText ) } ), null, true ) );
					}
				}
			} },

			choices: { tab: 'general', draw: function () {
				if ( has( 'choices' ) ) {
					$body.append( setting( i18n.choices, choicesTextarea( field ), i18n.choicesHelp, true ) );
				}
			} },

			multiple: { tab: 'general', draw: function () {
				if ( has( 'multiple' ) ) {
					$body.append( setting( i18n.multiple, toggle( field, 'multiple', i18n.multiple ).find( 'input' ).on( 'change', render ).end() ) );
				}
			} },

			allow_null: { tab: 'general', draw: function () {
				if ( has( 'allow_null' ) ) {
					$body.append( setting( i18n.allowNull, toggle( field, 'allow_null', i18n.allowNull ) ) );
				}
			} },

			'default': { tab: 'general', draw: function () {
				if ( has( 'default' ) ) {
					$defaultHolder = el( 'div' ).append( defaultControl( field ) );
					$body.append( setting( isMulti( field ) ? i18n.defaultMulti : i18n.default, $defaultHolder, i18n.defaultHelp, true ) );
				}
			} },

			formats: { tab: 'general', draw: function () {
				if ( has( 'display_format' ) && info.displayFormats.length ) {
					$body.append( el( 'div', { 'class': 'escfb-setting is-wide escfb-two' }, [
						el( 'div', {}, [ el( 'div', { 'class': 'escfb-setting-label', text: i18n.displayFormat } ), formatPicker( field, info, 'display_format', info.displayFormats ), el( 'p', { 'class': 'description', text: i18n.displayFormatHelp } ) ] ),
						el( 'div', {}, [ el( 'div', { 'class': 'escfb-setting-label', text: i18n.returnFormat } ), formatPicker( field, info, 'return_format', info.formats ), el( 'p', { 'class': 'description', text: i18n.returnValueHelp } ) ] )
					] ) );
				} else if ( has( 'return_format' ) && info.formats.length ) {
					$body.append( setting( $.inArray( field.type, CHOICE_TYPES ) !== -1 ? i18n.returnValue : i18n.returnFormat, formatPicker( field, info ), i18n.returnValueHelp, true ) );
				}
			} },

			first_day: { tab: 'general', draw: function () {
				if ( has( 'first_day' ) && field.display_format ) {
					$body.append( setting( i18n.firstDay, select( [
						{ value: 0, label: i18n.daySun }, { value: 1, label: i18n.dayMon }, { value: 2, label: i18n.dayTue },
						{ value: 3, label: i18n.dayWed }, { value: 4, label: i18n.dayThu }, { value: 5, label: i18n.dayFri }, { value: 6, label: i18n.daySat }
					], field.first_day, function ( value ) {
						field.first_day = parseInt( value, 10 );
					} ) ) );
				}
			} },

			new_lines: { tab: 'general', draw: function () {
				if ( has( 'new_lines' ) && field.type === 'textarea' ) {
					$body.append( setting( i18n.newLines, radios( field, 'new_lines', [
						{ value: '', label: i18n.newLinesAsTyped },
						{ value: 'br', label: i18n.newLinesBr },
						{ value: 'wpautop', label: i18n.newLinesAuto },
						{ value: 'none', label: i18n.newLinesNone }
					], '' ), null, true ) );
				}
			} },

			toggle_all: { tab: 'general', draw: function () {
				if ( has( 'toggle_all' ) ) {
					$body.append( setting( '', toggle( field, 'toggle_all', i18n.toggleAll ) ) );
				}
			} },

			custom: { tab: 'general', draw: function () {
				if ( has( 'allow_custom' ) ) {
					$body.append( setting( '', toggle( field, 'allow_custom', i18n.allowCustom ).find( 'input' ).on( 'change', render ).end(), i18n.allowCustomHelp ) );

					if ( field.allow_custom && has( 'save_custom' ) ) {
						$body.append( setting( '', toggle( field, 'save_custom', i18n.saveCustom ), i18n.saveCustomHelp ) );
					}
				}
			} },

			other: { tab: 'general', draw: function () {
				if ( has( 'other_choice' ) ) {
					$body.append( setting( '', toggle( field, 'other_choice', i18n.otherChoice ).find( 'input' ).on( 'change', render ).end(), i18n.otherChoiceHelp ) );

					if ( field.other_choice && has( 'save_other_choice' ) ) {
						$body.append( setting( '', toggle( field, 'save_other_choice', i18n.saveOther ), i18n.saveCustomHelp ) );
					}
				}
			} },

			opacity: { tab: 'general', draw: function () {
				if ( has( 'enable_opacity' ) ) {
					$body.append( setting( '', toggle( field, 'enable_opacity', i18n.opacity ), i18n.opacityHelp ) );
				}
			} },

			select_ui: { tab: 'general', draw: function () {
				if ( has( 'ui' ) && field.type === 'select' ) {
					$body.append( setting( '', toggle( field, 'ui', i18n.selectUi ).find( 'input' ).on( 'change', render ).end() ) );

					if ( field.ui && has( 'ajax' ) ) {
						$body.append( setting( '', toggle( field, 'ajax', i18n.selectAjax ), i18n.selectAjaxHelp ) );
					}
				}
			} },

			tf_ui: { tab: 'general', draw: function () {
				if ( has( 'ui' ) && field.type === 'true_false' ) {
					$body.append( setting( '', toggle( field, 'ui', i18n.tfUi ).find( 'input' ).on( 'change', render ).end() ) );

					if ( field.ui ) {
						$body.append( el( 'div', { 'class': 'escfb-setting is-wide escfb-two' }, [
							el( 'div', {}, [ el( 'div', { 'class': 'escfb-setting-label', text: i18n.tfOn }, [] ), textInput( 'text', field, 'ui_on_text', { placeholder: eg( 'Yes' ) } ) ] ),
							el( 'div', {}, [ el( 'div', { 'class': 'escfb-setting-label', text: i18n.tfOff }, [] ), textInput( 'text', field, 'ui_off_text', { placeholder: eg( 'No' ) } ) ] )
						] ) );
					}
				}
			} },

			appearance: { tab: 'general', draw: function () {
				if ( has( 'field_type' ) ) {
					$body.append( setting( i18n.termAppearance, select( [
						{ value: 'picker', label: i18n.termPicker },
						{ value: 'checkbox', label: i18n.termCheckbox },
						{ value: 'radio', label: i18n.termRadio },
						{ value: 'select', label: i18n.termSelect },
						{ value: 'multi_select', label: i18n.termMulti }
					], field.field_type, function ( value ) {
						field.field_type = value;
						render();
					} ), null, true ) );
				}
			} },

			elements: { tab: 'general', draw: function () {
				if ( has( 'elements' ) ) {
					$body.append( setting( i18n.elementsLabel, chips( field, 'elements', [ { value: 'featured_image', label: i18n.elementThumb } ] ), null, true ) );
				}
			} },

			placement: { tab: 'general', draw: function () {
				if ( has( 'placement' ) ) {
					$body.append( setting( i18n.tabPlacement, radios( field, 'placement', [
						{ value: 'top', label: i18n.tabTop },
						{ value: 'left', label: i18n.tabLeft }
					], 'top' ) ) );
				}
			} },

			delay: { tab: 'general', draw: function () {
				if ( has( 'delay' ) ) {
					$body.append( setting( '', toggle( field, 'delay', i18n.delayInit ), i18n.delayHelp ) );
				}
			} },

			collapsed: { tab: 'general', draw: function () {
				if ( has( 'collapsed' ) ) {
					$body.append( setting( i18n.collapsedLabel, select( [ { value: '', label: i18n.collapsedNone } ].concat( $.map( field.sub_fields, function ( sub ) {
						return sub.name ? [ { value: sub.name, label: sub.label || sub.name } ] : [];
					} ) ), field.collapsed, function ( value ) {
						field.collapsed = value;
					} ), i18n.collapsedHelp ) );
				}
			} },

			pagination: { tab: 'general', draw: function () {
				if ( has( 'pagination' ) ) {
					$body.append( setting( '', toggle( field, 'pagination', i18n.paginate ).find( 'input' ).on( 'change', render ).end() ) );

					if ( field.pagination ) {
						$body.append( setting( i18n.perPage, textInput( 'number', field, 'rows_per_page', { min: 1, max: 200, placeholder: eg( '20' ) } ) ) );
					}
				}
			} },

			clone_layout: { tab: 'general', draw: function () {
				if ( has( 'clone_layout' ) ) {
					$body.append( setting( i18n.cloneLayoutLabel, radios( field, 'clone_layout', [
						{ value: 'block', label: i18n.displayBlock },
						{ value: 'table', label: i18n.displayTable },
						{ value: 'row', label: i18n.displayRow }
					], 'block' ), null, true ) );
				}
			} },

			library: { tab: 'general', draw: function () {
				if ( has( 'library' ) ) {
					$body.append( setting( i18n.mediaLibrary, select( [
						{ value: 'all', label: i18n.libAll },
						{ value: 'uploaded', label: i18n.libUploaded }
					], field.library, function ( value ) {
						field.library = value;
					} ), i18n.libHelp, true ) );
				}
			} },

			mime: { tab: 'general', draw: function () {
				if ( has( 'mime_types' ) ) {
					$body.append( setting( i18n.mimeTypes, textInput( 'text', field, 'mime_types', { spellcheck: 'false', placeholder: eg( 'jpg, png, pdf' ) } ), i18n.mimeTypesHelp, true ) );
				}
			} },

			limits: { tab: 'general', draw: function () {
				function pair( labelA, keyA, exampleA, labelB, keyB, exampleB ) {
					return el( 'div', { 'class': 'escfb-setting is-wide escfb-two' }, [
						el( 'div', {}, [ el( 'div', { 'class': 'escfb-setting-label', text: labelA } ), textInput( 'number', field, keyA, { min: 0, step: 'any', placeholder: eg( exampleA ) } ) ] ),
						el( 'div', {}, [ el( 'div', { 'class': 'escfb-setting-label', text: labelB } ), textInput( 'number', field, keyB, { min: 0, step: 'any', placeholder: eg( exampleB ) } ) ] )
					] );
				}

				if ( has( 'min_size' ) ) {
					$body.append( pair( i18n.minSize, 'min_size', '0.5', i18n.maxSize, 'max_size', '5' ) );
				}

				if ( has( 'min_width' ) ) {
					$body.append( pair( i18n.minWidth, 'min_width', '800', i18n.maxWidth, 'max_width', '4000' ) );
					$body.append( pair( i18n.minHeight, 'min_height', '600', i18n.maxHeight, 'max_height', '3000' ) );
				}

				if ( has( 'min_size' ) ) {
					$body.append( el( 'p', { 'class': 'description escfb-setting is-wide', text: i18n.limitsHelp } ) );
				}
			} },

			preview_size: { tab: 'general', draw: function () {
				if ( has( 'preview_size' ) ) {
					$body.append( setting( i18n.previewSize, select( [
						{ value: 'thumbnail', label: i18n.previewThumb },
						{ value: 'medium', label: i18n.previewMedium },
						{ value: 'large', label: i18n.previewLarge },
						{ value: 'full', label: i18n.previewFull }
					], field.preview_size, function ( value ) {
						field.preview_size = value;
					} ), i18n.previewHelp ) );
				}
			} },

			insert: { tab: 'general', draw: function () {
				if ( has( 'insert' ) ) {
					$body.append( setting( i18n.insertLabel, select( [
						{ value: 'append', label: i18n.insertAppend },
						{ value: 'prepend', label: i18n.insertPrepend }
					], field.insert, function ( value ) {
						field.insert = value;
					} ) ) );
				}
			} },

			post_types: { tab: 'general', draw: function () {
				if ( has( 'post_types' ) ) {
					$body.append( setting( i18n.postTypes, chips( field, 'post_types', cfg.lists.post_types ), i18n.postTypesHelp, true ) );
				}
			} },

			post_status: { tab: 'general', draw: function () {
				if ( has( 'post_status' ) ) {
					$body.append( setting( i18n.postStatus, chips( field, 'post_status', cfg.lists.statuses ), i18n.postStatusHelp, true ) );
				}
			} },

			terms: { tab: 'general', draw: function () {
				if ( has( 'terms' ) ) {
					$body.append( setting( i18n.termsFilter, termsPicker( field ), i18n.termsFilterHelp, true ) );
				}
			} },

			filters: { tab: 'general', draw: function () {
				if ( has( 'filters' ) ) {
					$body.append( setting( i18n.filtersLabel, chips( field, 'filters', [ { value: 'search', label: i18n.filterSearch }, { value: 'post_type', label: i18n.filterType }, { value: 'taxonomy', label: i18n.filterTerm } ] ), i18n.filtersHelp, true ) );
				}
			} },

			taxonomy: { tab: 'general', draw: function () {
				if ( has( 'taxonomy' ) ) {
					$body.append( setting( i18n.taxonomyLabel, select( [ { value: '', label: i18n.taxonomySelect } ].concat( cfg.lists.taxonomies ), field.taxonomy, function ( value ) {
						field.taxonomy = value;
					} ) ) );
				}
			} },

			term_options: { tab: 'general', draw: function () {
				if ( has( 'create_terms' ) ) {
					$body.append( setting( i18n.createTerms, toggle( field, 'create_terms', i18n.createTerms ), i18n.createTermsHelp ) );
					$body.append( setting( i18n.saveTerms, toggle( field, 'save_terms', i18n.saveTerms ), i18n.saveTermsHelp ) );
					$body.append( setting( i18n.loadTerms, toggle( field, 'load_terms', i18n.loadTerms ), i18n.loadTermsHelp ) );
				}
			} },

			roles: { tab: 'general', draw: function () {
				if ( has( 'roles' ) ) {
					$body.append( setting( i18n.rolesLabel, chips( field, 'roles', cfg.lists.roles ), i18n.rolesHelp, true ) );
				}
			} },

			open: { tab: 'general', draw: function () {
				if ( has( 'open' ) ) {
					$body.append( setting( i18n.openByDefault, toggle( field, 'open', i18n.openByDefault ) ) );
				}
			} },

			multi_expand: { tab: 'general', draw: function () {
				if ( has( 'multi_expand' ) ) {
					$body.append( setting( i18n.multiExpand, toggle( field, 'multi_expand', i18n.multiExpand ), i18n.multiExpandHelp ) );
				}
			} },

			endpoint: { tab: 'general', draw: function () {
				if ( has( 'endpoint' ) ) {
					$body.append( setting( i18n.endpoint, toggle( field, 'endpoint', i18n.endpoint ), field.type === 'tab' ? i18n.tabEndpointHelp : i18n.accordionEndpointHelp ) );
				}
			} },

			editor_tabs: { tab: 'general', draw: function () {
				if ( has( 'editor_tabs' ) ) {
					$body.append( setting( i18n.editorTabs, radios( field, 'editor_tabs', [
						{ value: 'all', label: i18n.tabsAll },
						{ value: 'visual', label: i18n.tabsVisual },
						{ value: 'text', label: i18n.tabsText }
					], 'all' ) ) );
				}
			} },

			toolbar: { tab: 'general', draw: function () {
				if ( has( 'toolbar' ) ) {
					$body.append( setting( i18n.toolbar, radios( field, 'toolbar', [
						{ value: 'full', label: i18n.toolbarFull },
						{ value: 'basic', label: i18n.toolbarBasic }
					], 'full' ) ) );
				}
			} },

			media_buttons: { tab: 'general', draw: function () {
				if ( has( 'media_buttons' ) ) {
					$body.append( setting( i18n.mediaButtons, toggle( field, 'media_buttons', i18n.mediaButtons ) ) );
				}
			} },

			embed: { tab: 'general', draw: function () {
				if ( has( 'embed_width' ) ) {
					$body.append( setting( i18n.embedWidth, textInput( 'number', field, 'embed_width', { min: 100, max: 2000, placeholder: eg( '560' ) } ), i18n.pixelsHelp ) );
					$body.append( setting( i18n.embedHeight, textInput( 'number', field, 'embed_height', { min: 100, max: 2000, placeholder: eg( '315' ) } ), i18n.pixelsHelp ) );
				}
			} },

			button_label: { tab: 'general', draw: function () {
				if ( has( 'button_label' ) ) {
					$body.append( setting( i18n.buttonLabel, textInput( 'text', field, 'button_label', { placeholder: eg( EXAMPLES.buttonLabel ) } ) ) );
				}
			} },

			display: { tab: 'general', draw: function () {
				if ( has( 'display' ) ) {
					if ( field.type === 'clone' ) {
						$body.append( setting( i18n.cloneDisplay, radios( field, 'display', [
							{ value: 'group', label: i18n.cloneAsGroup },
							{ value: 'seamless', label: i18n.cloneSeamless }
						], 'group' ).on( 'change', render ), i18n.cloneDisplayHelp, true ) );
					} else {
						$body.append( setting( i18n.display, radios( field, 'display', [
							{ value: 'block', label: i18n.displayBlock },
							{ value: 'table', label: i18n.displayTable },
							{ value: 'row', label: i18n.displayRow }
						], 'block' ), i18n.displayHelp, true ) );
					}
				}
			} },

			clone_group: { tab: 'general', draw: function () {
				if ( has( 'clone_group' ) ) {
					$body.append( setting( i18n.cloneGroup, select(
						[ { value: '', label: i18n.cloneSelect } ].concat( cfg.groups ),
						field.clone_group,
						function ( value ) {
							field.clone_group = value;
							field.clone_fields = [];
							render();
						}
					), i18n.cloneHelp, true ) );
				}
			} },

			clone_fields: { tab: 'general', draw: function () {
				if ( has( 'clone_fields' ) && field.clone_group ) {
					$.each( cfg.groups, function ( _, g ) {
						if ( g.value === field.clone_group && g.fields.length ) {
							$body.append( setting( i18n.cloneFields, chips( field, 'clone_fields', g.fields ), i18n.cloneFieldsHelp, true ) );
						}
					} );
				}
			} },

			prefixes: { tab: 'general', draw: function () {
				if ( has( 'prefix_label' ) && field.display === 'seamless' ) {
					$body.append( setting( i18n.prefixLabel, toggle( field, 'prefix_label', i18n.prefixLabel ), i18n.prefixLabelHelp ) );
					$body.append( setting( i18n.prefixName, toggle( field, 'prefix_name', i18n.prefixName ), i18n.prefixNameHelp ) );
				}
			} },

			minlength: { tab: 'validation', draw: function () {
				if ( has( 'minlength' ) ) {
					$body.append( setting( i18n.minlength, textInput( 'number', field, 'minlength', { min: 0, placeholder: eg( EXAMPLES.minlength ) } ), i18n.minlengthHelp ) );
				}
			} },

			maxlength: { tab: 'validation', draw: function () {
				if ( has( 'maxlength' ) ) {
					$body.append( setting( i18n.maxlength, textInput( 'number', field, 'maxlength', { min: 0, placeholder: eg( EXAMPLES.maxlength ) } ), i18n.maxlengthHelp ) );
				}
			} },

			pattern: { tab: 'validation', draw: function () {
				if ( has( 'pattern' ) ) {
					$body.append( setting( i18n.pattern, textInput( 'text', field, 'pattern', { spellcheck: 'false', placeholder: eg( EXAMPLES.pattern ) } ), i18n.patternHelp, true ) );
				}
			} },

			min: { tab: 'validation', draw: function () {
				if ( has( 'min' ) ) {
					$body.append( setting( limitLabel( field, 'min' ), textInput( 'number', field, 'min', { step: 'any', placeholder: eg( EXAMPLES.min ) } ), i18n.minHelp ) );
				}
			} },

			max: { tab: 'validation', draw: function () {
				if ( has( 'max' ) ) {
					$body.append( setting( limitLabel( field, 'max' ), textInput( 'number', field, 'max', { step: 'any', placeholder: eg( EXAMPLES.max ) } ), i18n.maxHelp ) );
				}
			} },

			step: { tab: 'validation', draw: function () {
				if ( has( 'step' ) ) {
					$body.append( setting( i18n.step, textInput( 'number', field, 'step', { step: 'any', placeholder: eg( EXAMPLES.step ) } ), i18n.stepHelp ) );
				}
			} },

			placeholder: { tab: 'presentation', draw: function () {
				if ( has( 'placeholder' ) ) {
					$body.append( setting( i18n.placeholder, textInput( 'text', field, 'placeholder', { placeholder: eg( PLACEHOLDER_EXAMPLES[ field.type ] || PLACEHOLDER_EXAMPLES.text ) } ), i18n.placeholderHelp, true ) );
				}
			} },

			affix: { tab: 'presentation', draw: function () {
				if ( has( 'prepend' ) ) {
					$body.append( setting( i18n.prepend, textInput( 'text', field, 'prepend', { placeholder: eg( '$' ) } ), i18n.prependHelp ) );
					$body.append( setting( i18n.append, textInput( 'text', field, 'append', { placeholder: eg( 'kg' ) } ), i18n.appendHelp ) );
				}
			} },

			rows: { tab: 'presentation', draw: function () {
				if ( has( 'rows' ) ) {
					$body.append( setting( i18n.rows, textInput( 'number', field, 'rows', { min: 1, placeholder: eg( EXAMPLES.rows ) } ), field.type === 'wysiwyg' ? i18n.rowsHelpEditor : i18n.rowsHelp ) );
				}
			} },

			layout: { tab: 'presentation', draw: function () {
				if ( has( 'layout' ) ) {
					$body.append( setting( i18n.layout, radios( field, 'layout', [
						{ value: 'vertical', label: i18n.vertical },
						{ value: 'horizontal', label: i18n.horizontal }
					], 'vertical' ), null, true ) );
				}
			} }
		};

		// Draw the settings a type lists for a tab, in order, then any it has that the list does not mention.
		plan = TAB_LAYOUT[ field.type ] || {};

		$.each( [ 'g', 'v', 'p' ], function ( _, key ) {
			$.each( plan[ key ] || [], function ( __, name ) {
				mapped[ name ] = true;
			} );
		} );

		function place( names ) {
			$.each( names || [], function ( _, name ) {
				if ( R[ name ] ) {
					R[ name ].draw();
				}
			} );
		}

		function placeRest( which ) {
			$.each( R, function ( name, renderer ) {
				if ( renderer.tab === which && ! mapped[ name ] ) {
					renderer.draw();
				}
			} );
		}

		/* General: type, label, name, then what this type needs, as in ACF. */

		if ( tab === 'general' ) {
			$labelInput = textInput( 'text', field, 'label', { placeholder: eg( EXAMPLES.label ) } ).on( 'input', function () {
				refs.$label.text( field.label || i18n.unnamed );

				if ( field._auto ) {
					field.name = slug( field.label );
					$name.val( field.name );
					refs.$name.text( field.name );
				}
			} );

			$name = textInput( 'text', field, 'name', { spellcheck: 'false', placeholder: eg( EXAMPLES.name ) } ).on( 'input', function () {
				field._auto = false;
				refs.$name.text( field.name );
			} );

			if ( field._focus ) {
				delete field._focus;
				setTimeout( function () {
					$labelInput.trigger( 'focus' );
				}, 0 );
			}

			$body.append( setting( i18n.fieldType, typePicker( field, function ( value ) {
				field.type = value;
				render();
			} ), null, true ) );
			$body.append( setting( i18n.label, $labelInput ) );
			$body.append( setting( i18n.name, $name, i18n.nameHelp ) );

			howto = HOWTO[ field.type ] || info.desc;

			if ( howto ) {
				$body.append( el( 'p', { 'class': 'escfb-howto escfb-setting is-wide', text: howto } ) );
			}

			place( plan.g );
			placeRest( 'general' );

			$preview = el( 'div', { 'class': 'escfb-preview' } );
			$preview.append( buildPreview( field, info ) );
			$body.append( el( 'div', { 'class': 'escfb-setting is-wide' }, [ el( 'div', { 'class': 'escfb-setting-label', text: i18n.preview } ), $preview ] ) );

			if ( cfg.groupKey && list === state.fields && cfg.moveTargets && cfg.moveTargets.length ) {
				$body.append( moveControl( field ) );
			}

			if ( has( 'display_format' ) ) {
				$body.on( 'change', function ( e ) {
					if ( $( e.target ).is( 'input[type=radio]' ) && $( e.target ).closest( '.escfb-two' ).length ) {
						render();
					}
				} );
			}

			// Keep the preview and the default control in step with what is typed.
			$body.on( 'input change click', function ( e ) {
				if ( $defaultHolder && $( e.target ).closest( '.escfb-choices-text' ).length ) {
					$defaultHolder.empty().append( defaultControl( field ) );
				}

				$preview.empty().append( buildPreview( field, info ) );
			} );
		}

		/* Validation: required first, then the limits of this type. */

		if ( tab === 'validation' ) {
			$body.append( setting( i18n.required, toggle( field, 'required', i18n.requiredToggle ), i18n.requiredHelp, true ) );

			place( plan.v );
			placeRest( 'validation' );
		}

		/* Presentation: instructions, what this type shows, then the wrapper. */

		if ( tab === 'presentation' ) {
			if ( info.stores ) {
				$body.append( setting( i18n.instructions, textInput( 'text', field, 'instructions', { placeholder: eg( EXAMPLES.instructions ) } ), i18n.instructionsHelp, true ) );
			}

			place( plan.p );
			placeRest( 'presentation' );

			$body.append( setting( i18n.width, textInput( 'number', field, 'width', { min: 0, max: 100, placeholder: eg( EXAMPLES.width ) } ), i18n.widthHelp ) );
			$body.append( setting( i18n.wrapperClass, textInput( 'text', field, 'class', { placeholder: eg( EXAMPLES.wrapperClass ) } ), i18n.classHelp ) );
			$body.append( setting( i18n.wrapperId, textInput( 'text', field, 'wrapper_id', { spellcheck: 'false', placeholder: eg( 'hero-title' ) } ), i18n.wrapperIdHelp ) );

			if ( info.bindable ) {
				$body.append( setting( '', toggle( field, 'allow_binding', i18n.allowBinding ), i18n.allowBindingHelp, true ) );
			}
		}

		if ( tab === 'logic' ) {
			$body.append( setting( '', conditionalEditor( field, list ), null, true ) );
		}

		return $panel.append( $tabs, $body );
	}

	/**
	 * Flexible content layouts: each has a label, a key and its own sub fields.
	 */
	function layoutsEditor( field, depth ) {
		var $wrap = el( 'div', { 'class': 'escfb-layouts' } );

		$.each( field.layouts, function ( index, layout ) {
			var $key,
				$label = el( 'input', { type: 'text', placeholder: i18n.layoutLabel + ' ' + eg( EXAMPLES.layoutLabel ) } ).val( blank( layout.label ) ).on( 'input', function () {
					layout.label = this.value;

					if ( layout._auto ) {
						layout.key = slug( layout.label );
						$key.val( layout.key );
					}
				} );

			$key = el( 'input', { type: 'text', placeholder: i18n.layoutKey + ' ' + eg( EXAMPLES.layoutKey ), spellcheck: 'false' } ).val( blank( layout.key ) ).on( 'input', function () {
				layout._auto = false;
				layout.key = this.value;
			} );

			$wrap.append( el( 'div', { 'class': 'escfb-layout' }, [
				el( 'div', { 'class': 'escfb-layout-head' }, [
					icon( 'dashicons-layout' ),
					$label,
					$key,
					iconButton( 'dashicons-trash', i18n.removeLayout, function () {
						field.layouts.splice( index, 1 );
						render();
					}, 'escfb-delete' )
				] ),
				el( 'div', { 'class': 'escfb-layout-opts' }, [
					el( 'label', {}, [ el( 'span', { text: i18n.display } ), select( [
						{ value: 'block', label: i18n.displayBlock },
						{ value: 'table', label: i18n.displayTable },
						{ value: 'row', label: i18n.displayRow }
					], layout.display || 'block', function ( value ) {
						layout.display = value;
					} ) ] ),
					el( 'label', {}, [ el( 'span', { text: i18n.layoutMin } ), textInput( 'number', layout, 'min', { min: 0, placeholder: eg( '1' ) } ) ] ),
					el( 'label', {}, [ el( 'span', { text: i18n.layoutMax } ), textInput( 'number', layout, 'max', { min: 0, placeholder: eg( '4' ) } ) ] )
				] ),
				renderFieldList( layout.sub_fields, depth + 1 )
			] ) );
		} );

		$wrap.append( button( i18n.addLayout, function () {
			field.layouts.push( { key: '', label: '', display: '', min: '', max: '', sub_fields: [], _auto: true } );
			render();
		}, 'button button-secondary' ).prepend( icon( 'dashicons-plus-alt2' ) ) );

		return $wrap;
	}

	/* Conditional logic ------------------------------------------------ */

	function conditionOperators() {
		return [
			{ value: '==', label: i18n.isEqual },
			{ value: '!=', label: i18n.isNotEqual },
			{ value: 'empty', label: i18n.isEmpty },
			{ value: '!empty', label: i18n.isNotEmpty },
			{ value: 'contains', label: i18n.contains },
			{ value: '!contains', label: i18n.notContains },
			{ value: '>', label: i18n.greaterThan },
			{ value: '<', label: i18n.lessThan },
			{ value: 'matches', label: i18n.matchesPattern }
		];
	}

	/** An example for the value box that suits the operator. */
	function conditionExample( operator ) {
		if ( operator === '>' || operator === '<' ) {
			return eg( '18' );
		}

		if ( operator === 'matches' ) {
			return eg( '^[A-Z]{3}$' );
		}

		return eg( EXAMPLES.condValue );
	}

	function otherFields( field, list ) {
		var options = [ { value: '', label: i18n.selectField } ];

		$.each( list, function ( _, other ) {
			if ( other !== field && other.name && typeInfo( other.type ).stores ) {
				options.push( { value: other.name, label: ( other.label || other.name ) + ' (' + other.name + ')' } );
			}
		} );

		return options;
	}

	function conditionalEditor( field, list ) {
		var $wrap = el( 'div', { 'class': 'escfb-cond' } );

		function newRule() {
			return { field: '', operator: '==', value: '' };
		}

		function draw() {
			var $enable = el( 'input', { type: 'checkbox' } ).prop( 'checked', field.conditional.length > 0 ).on( 'change', function () {
				field.conditional = this.checked ? [ [ newRule() ] ] : [];
				draw();
			} );

			$wrap.empty().append( el( 'label', { 'class': 'escfb-switch' }, [ $enable, el( 'span', { 'class': 'escfb-slider' } ), el( 'span', { 'class': 'escfb-switch-text', text: i18n.enableCond } ) ] ) );

			$.each( field.conditional, function ( gi, group ) {
				var $group = el( 'div', { 'class': 'escfb-cond-group' } );

				if ( gi > 0 ) {
					$wrap.append( el( 'p', { 'class': 'escfb-or', text: i18n.orGroup } ) );
				}

				$.each( group, function ( ri, rule ) {
					var $value = el( 'input', { type: 'text', placeholder: i18n.condValue + ' ' + conditionExample( rule.operator ) } ).val( rule.value ).on( 'input', function () {
						rule.value = this.value;
					} );

					$group.append( el( 'div', { 'class': 'escfb-rule' }, [
						select( otherFields( field, list ), rule.field, function ( value ) {
							rule.field = value;
						} ),
						select( conditionOperators(), rule.operator, function ( value ) {
							rule.operator = value;
							$value.attr( 'placeholder', i18n.condValue + ' ' + conditionExample( value ) );
							$value.toggle( value !== 'empty' && value !== '!empty' );
						} ),
						$value.toggle( rule.operator !== 'empty' && rule.operator !== '!empty' ),
						iconButton( 'dashicons-no-alt', i18n.remove, function () {
							group.splice( ri, 1 );
							if ( ! group.length ) {
								field.conditional.splice( gi, 1 );
							}
							draw();
						}, 'escfb-delete' )
					] ) );
				} );

				$group.append( button( i18n.and, function () {
					group.push( newRule() );
					draw();
				}, 'button button-small' ) );

				$wrap.append( $group );
			} );

			if ( field.conditional.length ) {
				$wrap.append( button( i18n.addOrGroup, function () {
					field.conditional.push( [ newRule() ] );
					draw();
				}, 'button button-small' ) );
				$wrap.append( el( 'p', { 'class': 'description', text: i18n.condHint } ) );
			}
		}

		draw();

		return $wrap;
	}

	/**
	 * "Move to another group": posts the saved field to the server.
	 */
	function moveControl( field ) {
		var target = '',
			$select = select( [ { value: '', label: i18n.moveSelect } ].concat( cfg.moveTargets ), '', function ( value ) {
				target = value;
			} ),
			$button = button( i18n.moveButton, function () {
				var $form;

				if ( ! target ) {
					return;
				}

				if ( ! field.name || field._auto ) {
					window.alert( i18n.moveNoName ); // eslint-disable-line no-alert
					return;
				}

				if ( ! window.confirm( i18n.moveConfirm ) ) { // eslint-disable-line no-alert
					return;
				}

				$form = el( 'form', { method: 'post', action: cfg.moveUrl } ).append(
					el( 'input', { type: 'hidden', name: 'action', value: 'escf_move_field' } ),
					el( 'input', { type: 'hidden', name: '_wpnonce', value: cfg.moveNonce } ),
					el( 'input', { type: 'hidden', name: 'key', value: cfg.groupKey } ),
					el( 'input', { type: 'hidden', name: 'field', value: field.name } ),
					el( 'input', { type: 'hidden', name: 'target', value: target } )
				).appendTo( document.body );

				$form[ 0 ].submit();
			}, 'button' );

		return setting( i18n.moveLabel, el( 'div', { 'class': 'escfb-move' }, [ $select, $button ] ), i18n.moveHelp, true );
	}

	/* Location rules --------------------------------------------------- */

	function renderLocation() {
		var $section = el( 'section', { 'class': 'escfb-card-box' } ),
			$body = el( 'div', { 'class': 'escfb-card-body escfb-location' } );

		function newRule() {
			var first = cfg.locationParams[ 0 ].value,
				values = cfg.locationValues[ first ] || [];

			return { param: first, operator: '==', value: values.length ? values[ 0 ].value : '' };
		}

		function valueControl( rule ) {
			var values = cfg.locationValues[ rule.param ] || [];

			if ( ! values.length ) {
				return el( 'input', { type: 'text', placeholder: i18n.condValue + ' ' + eg( EXAMPLES.locationValue ) } ).val( rule.value ).on( 'input', function () {
					rule.value = this.value;
				} );
			}

			return select( values, rule.value, function ( value ) {
				rule.value = value;
			} );
		}

		function draw() {
			$body.empty().append( el( 'p', { 'class': 'escfb-showif', text: i18n.showIf } ) );

			$.each( state.location, function ( gi, group ) {
				var $group = el( 'div', { 'class': 'escfb-cond-group' } );

				if ( gi > 0 ) {
					$body.append( el( 'p', { 'class': 'escfb-or', text: i18n.orGroup } ) );
				}

				$.each( group, function ( ri, rule ) {
					$group.append( el( 'div', { 'class': 'escfb-rule escfb-rule--stack' }, [
						select( cfg.locationParams, rule.param, function ( value ) {
							var values = cfg.locationValues[ value ] || [];

							rule.param = value;
							rule.value = values.length ? values[ 0 ].value : '';
							draw();
						} ),
						el( 'div', { 'class': 'escfb-rule-row' }, [
							select( [ { value: '==', label: i18n.is }, { value: '!=', label: i18n.isNot } ], rule.operator, function ( value ) {
								rule.operator = value;
							} ),
							valueControl( rule ),
							iconButton( 'dashicons-no-alt', i18n.remove, function () {
								group.splice( ri, 1 );
								if ( ! group.length ) {
									state.location.splice( gi, 1 );
								}
								draw();
							}, 'escfb-delete' )
						] )
					] ) );
				} );

				$group.append( button( i18n.and, function () {
					group.push( newRule() );
					draw();
				}, 'button button-small' ) );

				$body.append( $group );
			} );

			$body.append( button( i18n.addOrGroup, function () {
				state.location.push( [ newRule() ] );
				draw();
			}, 'button button-secondary' ) );
			$body.append( el( 'p', { 'class': 'description', text: i18n.locationNote } ) );
		}

		draw();
		$section.append( el( 'header', { 'class': 'escfb-card-head' }, [ el( 'h2', { text: i18n.location } ) ] ), $body );

		return $section;
	}

	/* Page ------------------------------------------------------------- */

	function renderTitle() {
		return el( 'div', { 'class': 'escfb-title' }, [
			el( 'input', { type: 'text', name: 'escf_title_display', placeholder: i18n.groupTitle + ' ' + eg( EXAMPLES.groupTitle ), 'aria-label': i18n.groupTitle, required: true, 'class': 'escfb-title-input' } )
				.val( state.title )
				.on( 'input', function () {
					state.title = this.value;
				} )
		] );
	}

	function renderSettings() {
		var $section = el( 'section', { 'class': 'escfb-card-box' } ),
			$body = el( 'div', { 'class': 'escfb-card-body escfb-stack' } );

		$body.append( setting( '', toggle( state, 'active', i18n.active ), i18n.activeHelp ) );
		$body.append( setting( i18n.style, select( [
			{ value: 'default', label: i18n.styleStandard },
			{ value: 'seamless', label: i18n.styleSeamless }
		], state.style, function ( value ) {
			state.style = value;
		} ) ) );
		$body.append( setting( i18n.position, select( [
			{ value: 'after_title', label: i18n.posAfterTitle },
			{ value: 'normal', label: i18n.posNormal },
			{ value: 'side', label: i18n.posSide },
			{ value: 'advanced', label: i18n.posAdvanced }
		], state.position, function ( value ) {
			state.position = value;
		} ), i18n.posAfterTitleHelp ) );
		$body.append( setting( i18n.priority, select( [
			{ value: 'high', label: i18n.prioHigh },
			{ value: 'default', label: i18n.prioDefault },
			{ value: 'low', label: i18n.prioLow }
		], state.priority, function ( value ) {
			state.priority = value;
		} ) ) );
		$body.append( setting( i18n.labelPlacement, select( [
			{ value: 'top', label: i18n.labelTop },
			{ value: 'left', label: i18n.labelLeft }
		], state.label_placement, function ( value ) {
			state.label_placement = value;
		} ) ) );
		$body.append( setting( i18n.instrPlacement, select( [
			{ value: 'label', label: i18n.instrLabel },
			{ value: 'field', label: i18n.instrField }
		], state.instruction_placement, function ( value ) {
			state.instruction_placement = value;
		} ) ) );
		$body.append( setting( i18n.menuOrder, textInput( 'number', state, 'menu_order', { min: -9999, max: 9999, step: 1, placeholder: eg( '0' ) } ), i18n.menuOrderHelp ) );
		$body.append( setting( i18n.description, textArea( state, 'description', 2 ).attr( 'placeholder', eg( EXAMPLES.groupDescription ) ), i18n.descriptionHelp ) );
		$body.append( setting( i18n.hideOnScreen, chips( state, 'hide_on_screen', $.map( i18n.hideItems, function ( label, value ) {
			return [ { value: value, label: label } ];
		} ) ), i18n.hideOnScreenHelp, true ) );
		$body.append( setting( '', toggle( state, 'show_in_rest', i18n.showInRest ), i18n.showInRestHelp ) );

		return $section.append( el( 'header', { 'class': 'escfb-card-head' }, [ el( 'h2', { text: i18n.settings } ) ] ), $body );
	}

	function renderSaveBar() {
		return el( 'div', { 'class': 'escfb-savebar' }, [
			el( 'a', { href: cfg.cancelUrl, 'class': 'button button-large', text: i18n.cancel } ),
			el( 'button', { type: 'submit', 'class': 'button button-primary button-large', text: i18n.save } )
		] );
	}

	function render() {
		var scroll = $( window ).scrollTop();

		closePopover();
		$root.empty().append(
			renderTitle(),
			el( 'div', { 'class': 'escfb-layout' }, [
				el( 'div', { 'class': 'escfb-main' }, [ renderFields() ] ),
				el( 'aside', { 'class': 'escfb-side' }, [ renderLocation(), renderSettings() ] )
			] ),
			renderSaveBar()
		);
		$( window ).scrollTop( scroll );
	}

	state = initState( cfg.group );
	render();

	$form.on( 'submit', function () {
		$json.val( JSON.stringify( serialize() ) );
	} );
}( jQuery ) );
