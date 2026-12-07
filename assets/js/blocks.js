/**
 * Editor side of EasySecure Custom Fields blocks. Written without JSX so it needs no build step.
 *
 * Each block shows the same form a meta box would. The form's HTML and the
 * clean-up of what is typed in it both come from PHP over the REST API; this
 * file only moves the HTML in, watches for changes and keeps the result in
 * the block's `data` attribute. The front end is rendered by PHP.
 */
( function ( wp, $ ) {
	'use strict';

	var cfg = window.escfBlocks;

	if ( ! cfg || ! wp || ! wp.blocks ) {
		return;
	}

	var el = wp.element.createElement,
		useState = wp.element.useState,
		useEffect = wp.element.useEffect,
		useRef = wp.element.useRef,
		apiFetch = wp.apiFetch,
		editor = wp.blockEditor,
		components = wp.components,
		i18n = cfg.i18n;

	function request( route, data ) {
		return apiFetch( { path: '/easysecure-custom-fields/v1/' + route, method: 'POST', data: data } );
	}

	function makeEdit( block ) {
		return function Edit( props ) {
			var mode = props.attributes.mode,
				holder = useRef( null ),
				previewState = useState( '' ),
				errorState = useState( [] ),
				loadingState = useState( true ),
				latest = useRef( props ),
				blockProps = editor.useBlockProps( { className: 'escf-block-edit' } );

			latest.current = props;

			// Load the form each time the block switches to editing.
			useEffect( function () {
				var cancelled = false;

				if ( mode !== 'edit' || ! holder.current ) {
					return undefined;
				}

				loadingState[ 1 ]( true );

				request( 'block-form', { block: block.name, values: props.attributes.data, uid: props.clientId } ).then( function ( response ) {
					if ( cancelled || ! holder.current ) {
						return;
					}

					holder.current.innerHTML = response.html;

					// The editor canvas can be an iframe: its document needs the field handlers too.
					window.escfBindDocument( holder.current.ownerDocument );

					// The colour picker can't run inside the iframe, so those fields stay plain hex inputs.
					if ( holder.current.ownerDocument !== document ) {
						$( holder.current ).find( '.escf-color-picker' ).removeClass( 'escf-color-picker' ).attr( 'placeholder', '#rrggbb' );
					}

					window.escfInitScope( $( holder.current ) );
					loadingState[ 1 ]( false );
				} );

				return function () {
					cancelled = true;
				};
			}, [ mode ] );

			// Send what was typed for cleaning, then keep the result as the block's data.
			useEffect( function () {
				var $holder = $( holder.current ),
					timer;

				function sync() {
					request( 'block-values', { block: block.name, form: $holder.find( ':input' ).serialize() } ).then( function ( response ) {
						latest.current.setAttributes( { data: response.values } );
						errorState[ 1 ]( response.errors );
					} );
				}

				function queue() {
					clearTimeout( timer );
					timer = setTimeout( sync, 400 );
				}

				$holder.on( 'input change', queue );

				return function () {
					clearTimeout( timer );
					$holder.off( 'input change', queue );
				};
			}, [] );

			// Fetch the front-end HTML for the preview.
			useEffect( function () {
				var cancelled = false;

				if ( mode !== 'preview' ) {
					return undefined;
				}

				loadingState[ 1 ]( true );

				request( 'block-preview', { block: block.name, values: props.attributes.data } ).then( function ( response ) {
					if ( ! cancelled ) {
						previewState[ 1 ]( response.html );
						loadingState[ 1 ]( false );
					}
				} );

				return function () {
					cancelled = true;
				};
			}, [ mode ] );

			return el( 'div', blockProps, [
				el( editor.BlockControls, { key: 'controls', group: 'block' },
					el( components.ToolbarButton, {
						icon: mode === 'edit' ? 'visibility' : 'edit',
						label: mode === 'edit' ? i18n.preview : i18n.edit,
						text: mode === 'edit' ? i18n.preview : i18n.edit,
						onClick: function () {
							props.setAttributes( { mode: mode === 'edit' ? 'preview' : 'edit' } );
						}
					} )
				),
				el( 'div', { key: 'title', className: 'escf-block-title' }, block.title ),
				loadingState[ 0 ] ? el( 'p', { key: 'loading', className: 'escf-block-loading' }, i18n.loading ) : null,
				// The form is filled in by script; React never renders children here, so it leaves them alone.
				el( 'div', { key: 'form', ref: holder, className: 'escf-block-form', style: { display: mode === 'edit' ? '' : 'none' } } ),
				mode === 'preview' ? el( 'div', { key: 'preview', className: 'escf-block-preview', dangerouslySetInnerHTML: { __html: previewState[ 0 ] } } ) : null,
				errorState[ 0 ].length && mode === 'edit'
					? el( 'ul', { key: 'errors', className: 'escf-block-errors' }, errorState[ 0 ].map( function ( message, index ) {
						return el( 'li', { key: index }, message );
					} ) )
					: null
			] );
		};
	}

	$.each( cfg.blocks, function ( _, block ) {
		wp.blocks.registerBlockType( block.name, {
			apiVersion: 2,
			title: block.title,
			description: block.description,
			category: block.category,
			icon: block.icon,
			keywords: block.keywords,
			attributes: {
				data: { type: 'object', 'default': {} },
				mode: { type: 'string', 'default': 'edit' }
			},
			supports: { html: false },
			edit: makeEdit( block ),
			save: function () {
				return null;
			}
		} );
	} );
}( window.wp, window.jQuery ) );
