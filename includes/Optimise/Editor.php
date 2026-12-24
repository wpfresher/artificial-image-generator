<?php

namespace ArtificialImageGenerator\Optimise;

use ArtificialImageGenerator\Rendering\GdRenderer;
use ArtificialImageGenerator\Rendering\Images;
use ArtificialImageGenerator\Templates\Schema;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * Changes to Media Library images: format, compression, crop, size, focal point and watermark.
 *
 * What was changed is kept as a list of edits (`_aimg_edits`), and every change draws the image
 * again from the original file. So nothing is compressed twice, a watermark never lands on top of
 * another one, and the original stays on disk, where links to it keep working, for a restore.
 *
 * @since 2.2.0
 * @package ArtificialImageGenerator
 */
class Editor {

	/**
	 * Meta key of the original: `file`, `mime` and `metadata`, and the `edited` file made from it.
	 *
	 * @var string
	 */
	const ORIGINAL = '_aimg_original';

	/**
	 * Meta key of the edits.
	 *
	 * @var string
	 */
	const EDITS = '_aimg_edits';

	/**
	 * Meta key of earlier edited files that content still links to, as a list of `file` and `metadata`.
	 *
	 * @var string
	 */
	const OLD_FILES = '_aimg_old_files';

	/**
	 * Meta key of the format and quality that did not make the file smaller, e.g. `webp:82`.
	 *
	 * @var string
	 */
	const SKIPPED = '_aimg_optimise_skipped';

	/**
	 * Constructor.
	 *
	 * @since 2.2.0
	 */
	public function __construct() {
		add_action( 'delete_attachment', array( __CLASS__, 'delete_files' ) );
	}

	/**
	 * Image types that can be edited, as MIME type => format.
	 *
	 * @since 2.2.0
	 * @return array
	 */
	public static function types() {
		$types = array(
			'image/jpeg' => 'jpeg',
			'image/png'  => 'png',
			'image/webp' => 'webp',
			'image/avif' => 'avif',
		);

		return array_intersect( $types, array_keys( Schema::output_formats() ) );
	}

	/**
	 * The edits of an image.
	 *
	 * @param int $attachment_id Attachment ID.
	 *
	 * @since 2.2.0
	 * @return array See sanitize().
	 */
	public static function edits( $attachment_id ) {
		return self::sanitize( self::is_edited( $attachment_id ) ? get_post_meta( $attachment_id, self::EDITS, true ) : array() );
	}

	/**
	 * Clean a list of edits.
	 *
	 * @param mixed $edits {
	 *     Edits.
	 *
	 *     @type string     $format    Output format, '' for the format of the original.
	 *     @type int        $quality   Quality for JPEG, WebP and AVIF, 1–100.
	 *     @type array|null $crop      Part of the original to keep, as { x, y, w, h } 0–1.
	 *     @type int        $width     Largest width in pixels, 0 for no limit.
	 *     @type array|null $focal     Point of the original kept in view in cropped sizes, as { x, y } 0–1.
	 *     @type bool       $watermark Whether to draw the watermark.
	 * }
	 *
	 * @since 2.2.0
	 * @return array
	 */
	public static function sanitize( $edits ) {
		$edits = is_array( $edits ) ? $edits : array();

		return array(
			'format'    => Schema::choice( $edits['format'] ?? '', array_merge( array( '' ), array_keys( Schema::output_formats() ) ) ),
			'quality'   => (int) Schema::number( $edits['quality'] ?? self::quality(), 1, 100 ),
			'crop'      => Crop::sanitize_crop( $edits['crop'] ?? null ),
			'width'     => ! empty( $edits['width'] ) ? (int) Schema::number( $edits['width'], 16, 10000 ) : 0,
			'focal'     => Crop::sanitize_focal( $edits['focal'] ?? null ),
			'watermark' => ! empty( $edits['watermark'] ),
		);
	}

	/**
	 * The quality to use when none is given.
	 *
	 * @since 2.2.0
	 * @return int
	 */
	public static function quality() {
		return (int) Schema::number( aimg_get_settings( 'optimise_quality', 82 ), 1, 100 );
	}

	/**
	 * Change an image.
	 *
	 * @param int   $attachment_id Attachment ID.
	 * @param array $changes       Edits to change (see sanitize()); the others stay as they are.
	 *
	 * @since 2.2.0
	 * @return true|\WP_Error
	 */
	public static function apply( $attachment_id, $changes ) {
		$attachment_id = absint( $attachment_id );
		$mime          = (string) get_post_mime_type( $attachment_id );

		if ( ! $attachment_id || ! isset( self::types()[ $mime ] ) ) {
			return new \WP_Error( 'aimg_not_editable', __( 'Only JPEG, PNG, WebP and AVIF images can be changed, when the server supports the format.', 'artificial-image-generator' ), array( 'status' => 400 ) );
		}

		$edits = self::sanitize( array_merge( self::edits( $attachment_id ), (array) $changes ) );

		if ( $edits['watermark'] && ! Watermark::is_ready() ) {
			return new \WP_Error( 'aimg_no_watermark', __( 'Set up a watermark under Settings → Optimize first.', 'artificial-image-generator' ), array( 'status' => 400 ) );
		}

		if ( self::is_empty( $edits ) ) {
			return self::is_edited( $attachment_id ) ? self::restore( $attachment_id ) : true;
		}

		self::forget_replaced( $attachment_id );

		$original = self::original( $attachment_id );
		$file     = self::absolute( $original['file'] );

		if ( '' === $original['file'] || ! file_exists( $file ) ) {
			return new \WP_Error( 'aimg_no_original', __( 'The original image file could not be found on this server.', 'artificial-image-generator' ), array( 'status' => 404 ) );
		}

		$format = '' !== $edits['format'] ? $edits['format'] : ( self::types()[ $original['mime'] ] ?? 'png' );
		$path   = self::draw( $file, $edits, $format );

		if ( is_wp_error( $path ) ) {
			return $path;
		}

		$only_format = ! $edits['crop'] && ! $edits['width'] && ! $edits['focal'] && ! $edits['watermark'];

		if ( $only_format && filesize( $path ) >= filesize( $file ) ) {
			wp_delete_file( $path );

			if ( ! self::is_edited( $attachment_id ) ) {
				update_post_meta( $attachment_id, self::SKIPPED, $format . ':' . $edits['quality'] );
			}

			return new \WP_Error( 'aimg_not_smaller', __( 'The new file would not be smaller, so the image was left as it is.', 'artificial-image-generator' ), array( 'status' => 409 ) );
		}

		return self::switch_file( $attachment_id, $original, $path, $edits );
	}

	/**
	 * Go back to the original file.
	 *
	 * @param int $attachment_id Attachment ID.
	 *
	 * @since 2.2.0
	 * @return true|\WP_Error
	 */
	public static function restore( $attachment_id ) {
		$original = get_post_meta( $attachment_id, self::ORIGINAL, true );

		if ( ! self::is_edited( $attachment_id ) ) {
			return new \WP_Error( 'aimg_not_edited', __( 'This image has no changes to undo.', 'artificial-image-generator' ), array( 'status' => 400 ) );
		}

		if ( ! file_exists( self::absolute( $original['file'] ) ) ) {
			return new \WP_Error( 'aimg_no_original', __( 'The original image file could not be found on this server.', 'artificial-image-generator' ), array( 'status' => 404 ) );
		}

		$replaced = self::current( $attachment_id );

		self::point_to( $attachment_id, $original );
		delete_post_meta( $attachment_id, self::ORIGINAL );
		delete_post_meta( $attachment_id, self::EDITS );
		delete_post_meta( $attachment_id, Watermark::META );
		self::retire( $attachment_id, $replaced );

		/**
		 * Fires after an edited image went back to its original file.
		 *
		 * @param int $attachment_id Attachment ID.
		 *
		 * @since 2.2.0
		 */
		do_action( 'aimg_restored_image', $attachment_id );

		return true;
	}

	/**
	 * Whether an image is edited. Not when its file was replaced later, e.g. by the WordPress image editor.
	 *
	 * @param int $attachment_id Attachment ID.
	 *
	 * @since 2.2.0
	 * @return bool
	 */
	public static function is_edited( $attachment_id ) {
		$original = get_post_meta( $attachment_id, self::ORIGINAL, true );

		return is_array( $original ) && ! empty( $original['file'] ) && get_post_meta( $attachment_id, '_wp_attached_file', true ) === ( $original['edited'] ?? '' );
	}

	/**
	 * The original of an image: `file` (inside uploads), `mime` and `metadata`.
	 *
	 * @param int $attachment_id Attachment ID.
	 *
	 * @since 2.2.0
	 * @return array
	 */
	public static function original( $attachment_id ) {
		return self::is_edited( $attachment_id ) ? get_post_meta( $attachment_id, self::ORIGINAL, true ) : self::current( $attachment_id );
	}

	/**
	 * Path of a file inside uploads.
	 *
	 * @param string $file Path, relative to uploads or absolute.
	 *
	 * @since 2.2.0
	 * @return string
	 */
	public static function absolute( $file ) {
		if ( path_is_absolute( $file ) ) {
			return $file;
		}

		return aimg_uploads_path( trailingslashit( wp_upload_dir( null, false )['basedir'] ) . $file );
	}

	/**
	 * Delete the original and earlier files along with their attachment.
	 *
	 * @param int $attachment_id Attachment ID.
	 *
	 * @since 2.2.0
	 * @return void
	 */
	public static function delete_files( $attachment_id ) {
		$versions = array_filter( (array) get_post_meta( $attachment_id, self::OLD_FILES, true ), 'is_array' );
		$original = get_post_meta( $attachment_id, self::ORIGINAL, true );

		if ( is_array( $original ) ) {
			$versions[] = $original;
		}

		foreach ( $versions as $version ) {
			if ( ! self::used_by_another( $attachment_id, $version['file'] ) ) {
				self::delete_version( $version );
			}
		}
	}

	/**
	 * Whether edits change nothing.
	 *
	 * @param array $edits Clean edits.
	 *
	 * @return bool
	 */
	private static function is_empty( $edits ) {
		return '' === $edits['format'] && ! $edits['crop'] && ! $edits['width'] && ! $edits['focal'] && ! $edits['watermark'];
	}

	/**
	 * The file an attachment uses now, in the shape of an original.
	 *
	 * @param int $attachment_id Attachment ID.
	 *
	 * @return array
	 */
	private static function current( $attachment_id ) {
		return array(
			'file'     => (string) get_post_meta( $attachment_id, '_wp_attached_file', true ),
			'mime'     => (string) get_post_mime_type( $attachment_id ),
			'metadata' => wp_get_attachment_metadata( $attachment_id, true ),
		);
	}

	/**
	 * Draw the edited image next to the original.
	 *
	 * @param string $file   Original file.
	 * @param array  $edits  Clean edits.
	 * @param string $format Output format.
	 *
	 * @return string|\WP_Error Path of the new file.
	 */
	private static function draw( $file, $edits, $format ) {
		$extension = 'jpeg' === $format ? 'jpg' : $format;
		$name      = preg_replace( '/-scaled$/', '', pathinfo( $file, PATHINFO_FILENAME ) );
		$path      = aimg_uploads_path( trailingslashit( dirname( $file ) ) . wp_unique_filename( dirname( $file ), $name . '.' . $extension ) );
		$failed    = new \WP_Error( 'aimg_cannot_write', __( 'The image could not be saved. Check that the uploads folder is writable and that the server supports the format.', 'artificial-image-generator' ), array( 'status' => 500 ) );

		// Only the focal point changes: the smaller sizes are cut again, the image itself stays the same.
		if ( '' === $edits['format'] && ! $edits['crop'] && ! $edits['width'] && ! $edits['watermark'] ) {
			return copy( $file, $path ) ? $path : $failed;
		}

		if ( self::is_animated( $file ) ) {
			return new \WP_Error( 'aimg_animated', __( 'Animated images cannot be changed: the animation would be lost.', 'artificial-image-generator' ), array( 'status' => 400 ) );
		}

		wp_raise_memory_limit( 'image' );

		if ( ! self::fits_in_memory( $file ) ) {
			return new \WP_Error( 'aimg_too_large', __( 'This image is too large for the memory PHP may use on this server.', 'artificial-image-generator' ), array( 'status' => 400 ) );
		}

		$image = Images::load( $file );

		if ( ! $image ) {
			return new \WP_Error( 'aimg_cannot_read', __( 'The image file could not be opened.', 'artificial-image-generator' ), array( 'status' => 400 ) );
		}

		imagepalettetotruecolor( $image );
		imagesavealpha( $image, true );

		$image = Crop::draw( $image, $edits['crop'], $edits['width'] );

		if ( $edits['watermark'] ) {
			Watermark::draw( $image );
		}

		$saved = GdRenderer::write( $image, $path, $format, $edits['quality'] );
		imagedestroy( $image );

		if ( ! $saved || ! file_exists( $path ) || ! filesize( $path ) ) {
			wp_delete_file( $path );

			return $failed;
		}

		$stat = stat( dirname( $path ) );
		chmod( $path, $stat['mode'] & 0000666 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Same permissions as wp_handle_upload() gives.

		return $path;
	}

	/**
	 * Make an attachment use an edited file.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param array  $original      Original.
	 * @param string $path          New file.
	 * @param array  $edits         Clean edits.
	 *
	 * @return true|\WP_Error
	 */
	private static function switch_file( $attachment_id, $original, $path, $edits ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$replaced = self::current( $attachment_id );
		$first    = ! self::is_edited( $attachment_id );
		$before   = get_post_meta( $attachment_id, self::EDITS, true );
		$quality  = function () use ( $edits ) {
			return $edits['quality'];
		};

		// wp_slash(): image metadata can hold backslashes.
		update_attached_file( $attachment_id, $path );
		$original['edited'] = (string) get_post_meta( $attachment_id, '_wp_attached_file', true );
		update_post_meta( $attachment_id, self::ORIGINAL, wp_slash( $original ) );
		update_post_meta( $attachment_id, self::EDITS, $edits );

		add_filter( 'big_image_size_threshold', '__return_false', 99 );
		add_filter( 'wp_editor_set_quality', $quality, 99 );

		$metadata = wp_generate_attachment_metadata( $attachment_id, $path );

		remove_filter( 'big_image_size_threshold', '__return_false', 99 );
		remove_filter( 'wp_editor_set_quality', $quality, 99 );

		if ( empty( $metadata['width'] ) || empty( $metadata['file'] ) ) {
			self::point_to( $attachment_id, $replaced );

			if ( $first ) {
				delete_post_meta( $attachment_id, self::ORIGINAL );
				delete_post_meta( $attachment_id, self::EDITS );
			} else {
				$original['edited'] = $replaced['file'];
				update_post_meta( $attachment_id, self::ORIGINAL, wp_slash( $original ) );
				update_post_meta( $attachment_id, self::EDITS, $before );
			}

			wp_delete_file( $path );

			return new \WP_Error( 'aimg_no_sizes', __( 'WordPress could not create the image sizes, so the image was left as it is.', 'artificial-image-generator' ), array( 'status' => 500 ) );
		}

		if ( ! empty( $original['metadata']['image_meta'] ) ) {
			$metadata['image_meta'] = $original['metadata']['image_meta'];
		}

		wp_update_attachment_metadata( $attachment_id, $metadata );
		self::set_mime( $attachment_id, (string) wp_get_image_mime( $path ) );
		delete_post_meta( $attachment_id, self::SKIPPED );

		if ( $edits['watermark'] ) {
			update_post_meta( $attachment_id, Watermark::META, Watermark::hash() );
		} else {
			delete_post_meta( $attachment_id, Watermark::META );
		}

		if ( ! $first ) {
			self::retire( $attachment_id, $replaced );
		}

		/**
		 * Fires after an image was converted, compressed, cropped, resized or watermarked.
		 *
		 * @param int   $attachment_id Attachment ID.
		 * @param array $edits         All edits of the image, see Optimise\Editor::sanitize().
		 *
		 * @since 2.2.0
		 */
		do_action( 'aimg_optimised_image', $attachment_id, $edits );

		return true;
	}

	/**
	 * Make an attachment use a file it had before.
	 *
	 * @param int   $attachment_id Attachment ID.
	 * @param array $version       `file`, `mime` and `metadata`.
	 *
	 * @return void
	 */
	private static function point_to( $attachment_id, $version ) {
		update_post_meta( $attachment_id, '_wp_attached_file', wp_slash( $version['file'] ) );

		if ( is_array( $version['metadata'] ) ) {
			wp_update_attachment_metadata( $attachment_id, $version['metadata'] );
		}

		self::set_mime( $attachment_id, $version['mime'] );
	}

	/**
	 * Set the MIME type of an attachment.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $mime          MIME type.
	 *
	 * @return void
	 */
	private static function set_mime( $attachment_id, $mime ) {
		if ( '' !== $mime && get_post_mime_type( $attachment_id ) !== $mime ) {
			wp_update_post(
				array(
					'ID'             => $attachment_id,
					'post_mime_type' => $mime,
				)
			);
		}
	}

	/**
	 * Delete an edited file that was replaced, or keep it when something still links to it.
	 *
	 * @param int   $attachment_id Attachment ID.
	 * @param array $version       `file` and `metadata`.
	 *
	 * @return void
	 */
	private static function retire( $attachment_id, $version ) {
		if ( Usage::file_is_linked( $version['file'], $attachment_id ) ) {
			self::keep( $attachment_id, $version );
		} else {
			self::delete_version( $version );
		}
	}

	/**
	 * Remember a file the attachment no longer uses.
	 *
	 * @param int   $attachment_id Attachment ID.
	 * @param array $version       `file` and `metadata`.
	 *
	 * @return void
	 */
	private static function keep( $attachment_id, $version ) {
		$old   = array_values( array_filter( (array) get_post_meta( $attachment_id, self::OLD_FILES, true ), 'is_array' ) );
		$old[] = $version;

		update_post_meta( $attachment_id, self::OLD_FILES, wp_slash( $old ) );
	}

	/**
	 * Start again from the current file when something else replaced the edited one.
	 *
	 * @param int $attachment_id Attachment ID.
	 *
	 * @return void
	 */
	private static function forget_replaced( $attachment_id ) {
		$original = get_post_meta( $attachment_id, self::ORIGINAL, true );

		if ( ! is_array( $original ) || self::is_edited( $attachment_id ) ) {
			return;
		}

		self::keep( $attachment_id, $original );
		delete_post_meta( $attachment_id, self::ORIGINAL );
		delete_post_meta( $attachment_id, self::EDITS );
		delete_post_meta( $attachment_id, Watermark::META );
	}

	/**
	 * Delete a file and its sizes, inside uploads only.
	 *
	 * @param array $version `file` and `metadata`.
	 *
	 * @return void
	 */
	private static function delete_version( $version ) {
		$uploads = wp_upload_dir( null, false );
		$file    = self::absolute( (string) $version['file'] );
		$files   = array( $file );

		if ( ! empty( $version['metadata']['original_image'] ) ) {
			$files[] = path_join( dirname( $file ), $version['metadata']['original_image'] );
		}

		foreach ( (array) ( $version['metadata']['sizes'] ?? array() ) as $size ) {
			if ( ! empty( $size['file'] ) ) {
				$files[] = path_join( dirname( $file ), wp_basename( $size['file'] ) );
			}
		}

		foreach ( array_unique( $files ) as $path ) {
			wp_delete_file_from_directory( $path, $uploads['basedir'] );
		}
	}

	/**
	 * Whether another attachment uses a file.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $file          File, relative to uploads.
	 *
	 * @return bool
	 */
	private static function used_by_another( $attachment_id, $file ) {
		global $wpdb;

		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s AND post_id <> %d LIMIT 1", $file, $attachment_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Whether a WebP or PNG file is animated; GD would keep only the first frame.
	 *
	 * @param string $file Path.
	 *
	 * @return bool
	 */
	private static function is_animated( $file ) {
		$head = (string) file_get_contents( $file, false, null, 0, 4096 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.

		if ( 'RIFF' === substr( $head, 0, 4 ) ) {
			return 'VP8X' === substr( $head, 12, 4 ) && ( ord( $head[20] ) & 2 );
		}

		return "\x89PNG" === substr( $head, 0, 4 ) && false !== strpos( $head, 'acTL' );
	}

	/**
	 * Whether two copies of an image fit in the memory left, about 5 bytes per pixel each.
	 *
	 * @param string $file Path.
	 *
	 * @return bool
	 */
	private static function fits_in_memory( $file ) {
		$size  = wp_getimagesize( $file );
		$limit = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );

		return ! $size || $limit <= 0 || $size[0] * $size[1] * 10 < $limit - memory_get_usage();
	}
}
