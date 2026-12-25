<?php

namespace ArtificialImageGenerator\Optimise;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * Shows the edited version of images that posts link to by the address of an earlier file.
 *
 * Posts are never rewritten: the addresses are replaced while the page is made, and the earlier
 * files stay in place, so nothing breaks when the plugin is turned off.
 *
 * @since 2.2.0
 * @package ArtificialImageGenerator
 */
class Content {

	/**
	 * Constructor.
	 *
	 * @since 2.2.0
	 */
	public function __construct() {
		// After blocks are rendered (9), before WordPress adds srcset, width and height (12; 10 in older versions).
		add_filter( 'the_content', array( __CLASS__, 'replace' ), 9 );
		add_filter( 'widget_block_content', array( __CLASS__, 'replace' ), 9 );
	}

	/**
	 * Replace the addresses of earlier files.
	 *
	 * @param string $content Content.
	 *
	 * @since 2.2.0
	 * @return string
	 */
	public static function replace( $content ) {
		if ( ! is_string( $content ) || ! preg_match_all( '/<img\s[^>]*\bwp-image-(\d+)\b[^>]*>/i', $content, $matches ) ) {
			return $content;
		}

		$ids = array_unique( array_map( 'absint', $matches[1] ) );
		$map = array();

		if ( count( $ids ) > 1 ) {
			_prime_post_caches( $ids, false, true );
		}

		foreach ( $ids as $id ) {
			$map += self::map( $id );
		}

		if ( ! $map ) {
			return $content;
		}

		$content = preg_replace_callback(
			'/<img\s[^>]*\bwp-image-\d+\b[^>]*>/i',
			function ( $tag ) use ( $map ) {
				return self::replace_tag( $tag[0], $map );
			},
			$content
		);

		// Links to the full image, as galleries and lightboxes have.
		return preg_replace_callback(
			'/(<a\s[^>]*\bhref=["\'])([^"\']+)/i',
			function ( $link ) use ( $map ) {
				return $link[1] . ( isset( $map[ $link[2] ] ) ? $map[ $link[2] ][0] : $link[2] );
			},
			$content
		);
	}

	/**
	 * Replace the addresses in an image tag, and its height when the shape changed.
	 *
	 * @param string $tag Image tag.
	 * @param array  $map Replacements.
	 *
	 * @return string
	 */
	private static function replace_tag( $tag, $map ) {
		if ( ! preg_match( '/\ssrc=["\']([^"\']+)["\']/i', $tag, $src ) || ! isset( $map[ $src[1] ] ) ) {
			return $tag;
		}

		list( $url, $width, $height ) = $map[ $src[1] ];

		// WordPress adds a new srcset for the new address.
		$tag = str_replace( $src[0], ' src="' . esc_url( $url ) . '"', $tag );
		$tag = preg_replace( '/\s(srcset|sizes)=("[^"]*"|\'[^\']*\')/i', '', $tag );

		if ( $width && $height && preg_match( '/\swidth=["\']?(\d+)/i', $tag, $w ) && preg_match( '/\sheight=["\']?(\d+)/i', $tag ) ) {
			$tag = preg_replace( '/(\sheight=["\']?)\d+/i', '${1}' . max( 1, (int) round( (int) $w[1] * $height / $width ) ), $tag, 1 );
		}

		return $tag;
	}

	/**
	 * Addresses of an image's earlier files, as old => array( new, width, height ).
	 *
	 * @param int $id Attachment ID.
	 *
	 * @return array
	 */
	private static function map( $id ) {
		$versions = array_filter( (array) get_post_meta( $id, Editor::OLD_FILES, true ), 'is_array' );

		if ( Editor::is_edited( $id ) ) {
			$versions[] = Editor::original( $id );
		}

		$url      = $versions ? wp_get_attachment_url( $id ) : '';
		$metadata = $versions ? wp_get_attachment_metadata( $id ) : array();

		if ( ! $url || empty( $metadata['width'] ) ) {
			return array();
		}

		$base = trailingslashit( wp_upload_dir( null, false )['baseurl'] );
		$full = array( $url, (int) $metadata['width'], (int) $metadata['height'] );
		$map  = array();

		foreach ( $versions as $version ) {
			$folder = $base . ltrim( trailingslashit( dirname( $version['file'] ) ), './' );
			$found  = array( $folder . wp_basename( $version['file'] ) => $full );

			if ( ! empty( $version['metadata']['original_image'] ) ) {
				$found[ $folder . $version['metadata']['original_image'] ] = $full;
			}

			foreach ( (array) ( $version['metadata']['sizes'] ?? array() ) as $name => $size ) {
				$new = $metadata['sizes'][ $name ] ?? null;

				$found[ $folder . $size['file'] ] = $new ? array( path_join( dirname( $url ), $new['file'] ), (int) $new['width'], (int) $new['height'] ) : $full;
			}

			$map += $found;
		}

		// Posts can still hold the http address of a site that moved to https.
		foreach ( $map as $old => $new ) {
			$scheme = 0 === strpos( $old, 'https:' ) ? 'http' : 'https';

			$map[ set_url_scheme( $old, $scheme ) ] = $new;
		}

		return $map;
	}
}
