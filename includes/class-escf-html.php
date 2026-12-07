<?php
defined( 'ABSPATH' ) || exit;

/**
 * What HTML may leave the plugin. Everything the plugin returns to WordPress or prints for a field
 * goes through wp_kses() with one of these lists:
 *
 *   embed  Markup an outside oEmbed provider sends: a player frame, a quote, links and pictures.
 *   field  A field's printed value: what a post may hold, plus frames (map, video) and responsive images.
 *   block  A block's output, which can come from a theme template: "field", plus form controls and simple SVG.
 *
 * No list allows scripts, style elements, event handler attributes or srcdoc.
 */
final class ESCF_Html {

	/**
	 * Removes script and style elements with what is inside them. wp_kses() would drop the tags but
	 * leave their contents behind as visible text.
	 *
	 * @param mixed $html Markup.
	 * @return string
	 */
	public static function without_code( $html ) {
		return (string) preg_replace( '#<(script|style)\b[^>]*>.*?(</\1\s*>|$)#is', '', (string) $html );
	}

	/**
	 * Drops frames that do not point at a web address. Use it after wp_kses() on an outside provider's markup:
	 * when wp_kses() strips a bad protocol, what is left is a relative address that would load a page of this site.
	 *
	 * @param string $html Filtered markup.
	 * @return string
	 */
	public static function remote_frames_only( $html ) {
		return (string) preg_replace_callback(
			'#<iframe\b[^>]*>.*?</iframe>#is',
			function ( $frame ) {
				return preg_match( '#\ssrc=([\'"])(https?:)?//#i', $frame[0] ) ? $frame[0] : '';
			},
			(string) $html
		);
	}

	/**
	 * @param string $context embed, field or block.
	 * @return array Allowed elements and attributes, for wp_kses().
	 */
	public static function allowed( $context = 'field' ) {
		$any = array(
			'class'       => true,
			'id'          => true,
			'style'       => true,
			'title'       => true,
			'lang'        => true,
			'dir'         => true,
			'role'        => true,
			'aria-label'  => true,
			'aria-hidden' => true,
			'data-*'      => true,
		);

		$frame = $any + array(
			'src'             => true,
			'width'           => true,
			'height'          => true,
			'name'            => true,
			'frameborder'     => true,
			'allow'           => true,
			'allowfullscreen' => true,
			'loading'         => true,
			'referrerpolicy'  => true,
			'sandbox'         => true,
			'security'        => true,
			'scrolling'       => true,
			'marginwidth'     => true,
			'marginheight'    => true,
		);

		$picture = $any + array(
			'src'           => true,
			'srcset'        => true,
			'sizes'         => true,
			'alt'           => true,
			'width'         => true,
			'height'        => true,
			'loading'       => true,
			'decoding'      => true,
			'fetchpriority' => true,
		);

		if ( 'embed' === $context ) {
			$allowed = array(
				'iframe'     => $frame,
				'img'        => $picture,
				'a'          => $any + array( 'href' => true, 'target' => true, 'rel' => true ),
				'blockquote' => $any + array( 'cite' => true ),
				'video'      => $any + array( 'src' => true, 'width' => true, 'height' => true, 'controls' => true, 'poster' => true, 'preload' => true, 'playsinline' => true, 'loop' => true, 'muted' => true ),
				'audio'      => $any + array( 'src' => true, 'controls' => true, 'preload' => true, 'loop' => true ),
				'source'     => array( 'src' => true, 'type' => true ),
				'div'        => $any,
				'span'       => $any,
				'p'          => $any,
				'br'         => array(),
				'figure'     => $any,
				'figcaption' => $any,
				'cite'       => $any,
				'strong'     => $any,
				'em'         => $any,
			);
		} else {
			$allowed           = wp_kses_allowed_html( 'post' );
			$allowed['iframe'] = $frame;
			$allowed['img']    = array_merge( isset( $allowed['img'] ) ? $allowed['img'] : array(), $picture );

			if ( 'block' === $context ) {
				$shape = $any + array( 'd' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true, 'transform' => true, 'cx' => true, 'cy' => true, 'r' => true, 'rx' => true, 'ry' => true, 'x' => true, 'y' => true, 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true, 'points' => true, 'width' => true, 'height' => true );

				$allowed['form']     = $any + array( 'action' => true, 'method' => true, 'enctype' => true, 'novalidate' => true, 'target' => true, 'name' => true );
				$allowed['input']    = $any + array( 'type' => true, 'name' => true, 'value' => true, 'placeholder' => true, 'required' => true, 'checked' => true, 'disabled' => true, 'readonly' => true, 'min' => true, 'max' => true, 'step' => true, 'maxlength' => true, 'pattern' => true, 'autocomplete' => true );
				$allowed['select']   = $any + array( 'name' => true, 'required' => true, 'multiple' => true, 'disabled' => true );
				$allowed['option']   = $any + array( 'value' => true, 'selected' => true, 'disabled' => true );
				$allowed['optgroup'] = $any + array( 'label' => true );
				$allowed['picture']  = $any;
				$allowed['source']   = array( 'src' => true, 'srcset' => true, 'sizes' => true, 'media' => true, 'type' => true );
				$allowed['svg']      = $any + array( 'xmlns' => true, 'viewbox' => true, 'width' => true, 'height' => true, 'fill' => true, 'stroke' => true, 'focusable' => true );

				foreach ( array( 'path', 'g', 'circle', 'ellipse', 'rect', 'line', 'polyline', 'polygon' ) as $element ) {
					$allowed[ $element ] = $shape;
				}
			}
		}

		/**
		 * The HTML the plugin lets through. A theme whose block template needs another element adds it here.
		 *
		 * @param array  $allowed Elements and attributes, for wp_kses().
		 * @param string $context embed, field or block.
		 */
		return (array) apply_filters( 'escf/allowed_html', $allowed, $context );
	}
}
