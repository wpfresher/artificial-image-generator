<?php

namespace ArtificialImageGenerator;

use ArtificialImageGenerator\Templates\MergeTags;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * File names and titles of new images, from the patterns in the settings.
 *
 * @since 2.1.0
 * @package ArtificialImageGenerator
 */
class Naming {

	/**
	 * File name for a new image, without extension.
	 *
	 * @param string $title   Title of the image; `{title}` when it belongs to no post.
	 * @param int    $post_id Post the image is for, or 0.
	 *
	 * @since 2.1.0
	 * @return string '' when no pattern is set.
	 */
	public static function filename( $title, $post_id = 0 ) {
		$text = self::fill( 'image_filename_pattern', $title, $post_id );
		$name = sanitize_title( $text );

		// Titles in other scripts come back percent-encoded, which cannot be used in a file name.
		if ( false !== strpos( $name, '%' ) ) {
			$name = sanitize_file_name( mb_strtolower( preg_replace( '/[\s_]+/u', '-', $text ) ) );
		}

		return trim( mb_substr( $name, 0, 80 ), '-.' );
	}

	/**
	 * Media Library title for a new image.
	 *
	 * @param string $title   Title it would get without a pattern.
	 * @param int    $post_id Post the image is for, or 0.
	 *
	 * @since 2.1.0
	 * @return string
	 */
	public static function title( $title, $post_id = 0 ) {
		$text = self::fill( 'image_title_pattern', $title, $post_id );

		return '' !== $text ? $text : $title;
	}

	/**
	 * Fill in a pattern.
	 *
	 * @param string $setting Setting that holds the pattern.
	 * @param string $title   Image title.
	 * @param int    $post_id Post ID, or 0.
	 *
	 * @return string
	 */
	private static function fill( $setting, $title, $post_id ) {
		$pattern = trim( (string) aimg_get_settings( $setting, '' ) );

		if ( '' === $pattern ) {
			return '';
		}

		$post_title = $post_id ? aimg_get_plain_title( $post_id ) : '';
		$values     = MergeTags::values( $post_id, array( 'title' => '' !== $post_title ? $post_title : (string) $title ) );
		$text       = MergeTags::replace( $pattern, $values, $post_id );

		// An empty tag must not leave its separator behind.
		return trim( preg_replace( '/\s+/u', ' ', $text ), " \t\n\r-|–—·," );
	}

	/**
	 * Rename a file in uploads to the pattern, before it becomes an attachment.
	 *
	 * @param string $filepath Absolute path.
	 * @param string $title    Image title.
	 * @param int    $post_id  Post ID, or 0.
	 *
	 * @since 2.1.0
	 * @return string The new path, or the old one when there is nothing to rename.
	 */
	public static function rename( $filepath, $title, $post_id = 0 ) {
		$name = self::filename( $title, $post_id );

		if ( '' === $name || '' === aimg_upload_url( $filepath ) ) {
			return $filepath;
		}

		$folder = dirname( $filepath );
		$file   = $name . '.' . pathinfo( $filepath, PATHINFO_EXTENSION );

		if ( basename( $filepath ) === $file ) {
			return $filepath;
		}

		$target = trailingslashit( $folder ) . wp_unique_filename( $folder, $file );

		return @rename( $filepath, $target ) ? $target : $filepath; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename -- Falls back to the old name.
	}
}
