<?php

namespace ArtificialImageGenerator\Optimise;

use ArtificialImageGenerator\Templates\Schema;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * Cropping, resizing and the focal point, which decides what stays in view in cropped image sizes.
 *
 * @since 2.2.0
 * @package ArtificialImageGenerator
 */
class Crop {

	/**
	 * Focal point of the image whose sizes are being made, as { x, y } 0–1.
	 *
	 * @var array|null
	 */
	private static $focal = null;

	/**
	 * Constructor.
	 *
	 * @since 2.2.0
	 */
	public function __construct() {
		add_filter( 'intermediate_image_sizes_advanced', array( __CLASS__, 'start' ), 10, 3 );
		add_filter( 'wp_generate_attachment_metadata', array( __CLASS__, 'stop' ), 1 );
		add_filter( 'image_resize_dimensions', array( __CLASS__, 'dimensions' ), 10, 6 );
	}

	/**
	 * Clean a crop box.
	 *
	 * @param mixed $crop Box as { x, y, w, h }, 0–1.
	 *
	 * @since 2.2.0
	 * @return array|null Null when it keeps the whole image.
	 */
	public static function sanitize_crop( $crop ) {
		if ( ! is_array( $crop ) || ! isset( $crop['x'], $crop['y'], $crop['w'], $crop['h'] ) ) {
			return null;
		}

		$x = round( Schema::number( $crop['x'], 0, 0.99 ), 5 );
		$y = round( Schema::number( $crop['y'], 0, 0.99 ), 5 );

		$clean = array(
			'x' => $x,
			'y' => $y,
			'w' => round( Schema::number( $crop['w'], 0.01, 1 - $x ), 5 ),
			'h' => round( Schema::number( $crop['h'], 0.01, 1 - $y ), 5 ),
		);

		return $clean['w'] >= 0.999 && $clean['h'] >= 0.999 ? null : $clean;
	}

	/**
	 * Clean a focal point.
	 *
	 * @param mixed $focal Point as { x, y }, 0–1.
	 *
	 * @since 2.2.0
	 * @return array|null Null for the center.
	 */
	public static function sanitize_focal( $focal ) {
		if ( ! is_array( $focal ) || ! isset( $focal['x'], $focal['y'] ) ) {
			return null;
		}

		$clean = array(
			'x' => round( Schema::number( $focal['x'], 0, 1 ), 4 ),
			'y' => round( Schema::number( $focal['y'], 0, 1 ), 4 ),
		);

		return abs( $clean['x'] - 0.5 ) < 0.001 && abs( $clean['y'] - 0.5 ) < 0.001 ? null : $clean;
	}

	/**
	 * Crop an image and scale it down.
	 *
	 * @param \GdImage|resource $image Image; destroyed when a new one is returned.
	 * @param array|null        $crop  Clean crop box.
	 * @param int               $width Largest width, 0 for no limit.
	 *
	 * @since 2.2.0
	 * @return \GdImage|resource
	 */
	public static function draw( $image, $crop, $width ) {
		$sw   = imagesx( $image );
		$sh   = imagesy( $image );
		$crop = $crop ? $crop : array(
			'x' => 0,
			'y' => 0,
			'w' => 1,
			'h' => 1,
		);
		$x    = (int) min( $sw - 1, round( $crop['x'] * $sw ) );
		$y    = (int) min( $sh - 1, round( $crop['y'] * $sh ) );
		$w    = (int) max( 1, min( $sw - $x, round( $crop['w'] * $sw ) ) );
		$h    = (int) max( 1, min( $sh - $y, round( $crop['h'] * $sh ) ) );
		$to_w = $width ? min( $width, $w ) : $w;
		$to_h = (int) max( 1, round( $h * $to_w / $w ) );

		if ( $to_w === $sw && $to_h === $sh ) {
			return $image;
		}

		$new = imagecreatetruecolor( $to_w, $to_h );
		imagealphablending( $new, false );
		imagesavealpha( $new, true );
		imagecopyresampled( $new, $image, 0, 0, $x, $y, $to_w, $to_h, $w, $h );
		imagedestroy( $image );

		return $new;
	}

	/**
	 * The focal point of an image, as a point of the file it uses now.
	 *
	 * @param int $attachment_id Attachment ID.
	 *
	 * @since 2.2.0
	 * @return array|null
	 */
	public static function focal( $attachment_id ) {
		if ( ! Editor::is_edited( $attachment_id ) ) {
			return null;
		}

		$edits = Editor::edits( $attachment_id );
		$focal = $edits['focal'];
		$crop  = $edits['crop'];

		if ( ! $focal || ! $crop ) {
			return $focal;
		}

		return array(
			'x' => Schema::number( ( $focal['x'] - $crop['x'] ) / $crop['w'], 0, 1 ),
			'y' => Schema::number( ( $focal['y'] - $crop['y'] ) / $crop['h'], 0, 1 ),
		);
	}

	/**
	 * Remember the focal point before WordPress makes the sizes of an image, whoever asked for them.
	 *
	 * @param array $sizes         Sizes.
	 * @param array $metadata      Metadata.
	 * @param int   $attachment_id Attachment ID.
	 *
	 * @since 2.2.0
	 * @return array Sizes.
	 */
	public static function start( $sizes, $metadata = array(), $attachment_id = 0 ) {
		self::$focal = $attachment_id ? self::focal( $attachment_id ) : null;

		return $sizes;
	}

	/**
	 * Forget the focal point once the sizes are made.
	 *
	 * @param array $metadata Metadata.
	 *
	 * @since 2.2.0
	 * @return array Metadata.
	 */
	public static function stop( $metadata ) {
		self::$focal = null;

		return $metadata;
	}

	/**
	 * Cut a cropped size around the focal point.
	 *
	 * @param array|null $output Dimensions, or null to let WordPress work them out.
	 * @param int        $orig_w Width of the image.
	 * @param int        $orig_h Height of the image.
	 * @param int        $dest_w Wanted width.
	 * @param int        $dest_h Wanted height.
	 * @param bool|array $crop   Whether to crop.
	 *
	 * @since 2.2.0
	 * @return array|null
	 */
	public static function dimensions( $output, $orig_w, $orig_h, $dest_w, $dest_h, $crop ) {
		// A size registered with its own crop position, e.g. array( 'left', 'top' ), keeps it.
		if ( null !== $output || ! self::$focal || ! $crop || is_array( $crop ) || ! $dest_w || ! $dest_h ) {
			return $output;
		}

		$new_w = min( $dest_w, $orig_w );
		$new_h = min( $dest_h, $orig_h );

		if ( (int) $new_w === (int) $orig_w && (int) $new_h === (int) $orig_h ) {
			return $output;
		}

		$ratio  = max( $new_w / $orig_w, $new_h / $orig_h );
		$crop_w = (int) round( $new_w / $ratio );
		$crop_h = (int) round( $new_h / $ratio );
		$x      = (int) max( 0, min( $orig_w - $crop_w, round( self::$focal['x'] * $orig_w - $crop_w / 2 ) ) );
		$y      = (int) max( 0, min( $orig_h - $crop_h, round( self::$focal['y'] * $orig_h - $crop_h / 2 ) ) );

		return array( 0, 0, $x, $y, (int) $new_w, (int) $new_h, $crop_w, $crop_h );
	}
}
