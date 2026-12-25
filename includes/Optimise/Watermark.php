<?php

namespace ArtificialImageGenerator\Optimise;

use ArtificialImageGenerator\Rendering\Fonts;
use ArtificialImageGenerator\Rendering\Images;
use ArtificialImageGenerator\Rendering\Paint;
use ArtificialImageGenerator\Rendering\TextLayout;
use ArtificialImageGenerator\Templates\Schema;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * A text or logo drawn on images, set up under Settings → Optimize.
 *
 * @since 2.2.0
 * @package ArtificialImageGenerator
 */
class Watermark {

	/**
	 * Meta key of watermarked images: a hash of the watermark that is on them.
	 *
	 * @var string
	 */
	const META = '_aimg_watermarked';

	/**
	 * Font size text is measured at before it is scaled to the image.
	 *
	 * @var int
	 */
	const MEASURE_SIZE = 100;

	/**
	 * The watermark's settings.
	 *
	 * @since 2.2.0
	 * @return array
	 */
	public static function settings() {
		$text = trim( (string) aimg_get_settings( 'watermark_text', '' ) );

		return array(
			'type'     => Schema::choice( aimg_get_settings( 'watermark_type', '' ), array( '', 'text', 'logo' ) ),
			'text'     => '' !== $text ? $text : aimg_plain_text( get_bloginfo( 'name' ) ),
			'color'    => Schema::color( aimg_get_settings( 'watermark_color', '' ) ) ? Schema::color( aimg_get_settings( 'watermark_color', '' ) ) : '#ffffff',
			'logo'     => absint( aimg_get_settings( 'watermark_logo', 0 ) ),
			'position' => Schema::choice( aimg_get_settings( 'watermark_position', '' ), aimg_get_overlay_positions(), 'bottom-right' ),
			'opacity'  => (int) Schema::number( aimg_get_settings( 'watermark_opacity', 70 ), 5, 100 ),
			'size'     => (int) Schema::number( aimg_get_settings( 'watermark_size', 25 ), 5, 100 ),
		);
	}

	/**
	 * Whether a watermark is set up and can be drawn.
	 *
	 * @since 2.2.0
	 * @return bool
	 */
	public static function is_ready() {
		$settings = self::settings();

		if ( 'logo' === $settings['type'] ) {
			$file = $settings['logo'] ? (string) get_attached_file( $settings['logo'] ) : '';

			return '' !== $file && file_exists( $file );
		}

		return 'text' === $settings['type'] && '' !== $settings['text'] && aimg_can_render();
	}

	/**
	 * Identifies the current settings, so images with an older watermark can be found.
	 *
	 * @since 2.2.0
	 * @return string
	 */
	public static function hash() {
		return md5( (string) wp_json_encode( self::settings() ) );
	}

	/**
	 * Draw the watermark on an image.
	 *
	 * @param \GdImage|resource $image Image.
	 *
	 * @since 2.2.0
	 * @return void
	 */
	public static function draw( $image ) {
		$settings = self::settings();
		$width    = imagesx( $image );
		$height   = imagesy( $image );
		$margin   = (int) round( min( $width, $height ) * 0.03 );
		$box_w    = max( 1, $width - 2 * $margin );
		$box_h    = max( 1, $height - 2 * $margin );
		$wanted   = max( 1, (int) round( $box_w * $settings['size'] / 100 ) );
		$mark     = 'logo' === $settings['type'] ? self::logo( $settings, $wanted, $box_h ) : self::text( $settings, $wanted, $box_h );

		if ( ! $mark ) {
			return;
		}

		Paint::fade( $mark, $settings['opacity'] / 100 );
		list( $x, $y ) = Images::anchor( $settings['position'], $box_w, $box_h, imagesx( $mark ), imagesy( $mark ) );
		Paint::composite( $image, $mark, $margin + $x, $margin + $y );
		imagedestroy( $mark );
	}

	/**
	 * The logo, scaled.
	 *
	 * @param array $settings Settings.
	 * @param int   $width    Wanted width.
	 * @param int   $height   Largest height.
	 *
	 * @return \GdImage|resource|false
	 */
	private static function logo( $settings, $width, $height ) {
		$logo = Images::load( (string) get_attached_file( $settings['logo'] ) );

		if ( ! $logo ) {
			return false;
		}

		$placed = Images::place( $logo, $width, $height, 'contain' );
		imagedestroy( $logo );

		return $placed['image'];
	}

	/**
	 * The text with a soft shadow, so it can be read on light and dark images.
	 *
	 * @param array $settings Settings.
	 * @param int   $width    Wanted width.
	 * @param int   $height   Largest height.
	 *
	 * @return \GdImage|resource|false
	 */
	private static function text( $settings, $width, $height ) {
		$font     = Fonts::path( 'noto-sans-bold' );
		$measured = TextLayout::measure( $settings['text'], self::MEASURE_SIZE, $font );

		if ( $measured <= 0 ) {
			return false;
		}

		$size   = max( 6, min( self::MEASURE_SIZE * $width / $measured, $height * 0.6 ) );
		$box    = imagettfbbox( $size, 0, $font, $settings['text'] );
		$shadow = max( 1, (int) round( $size / 18 ) );
		$left   = min( $box[0], $box[6] );
		$top    = min( $box[5], $box[7] );
		$mark   = Paint::transparent( max( $box[2], $box[4] ) - $left + $shadow + 2, max( $box[1], $box[3] ) - $top + $shadow + 2 );

		imagettftext( $mark, $size, 0, $shadow - $left, $shadow - $top, Paint::color( $mark, '#000000', 0.5 ), $font, $settings['text'] );
		imagettftext( $mark, $size, 0, -$left, -$top, Paint::color( $mark, $settings['color'] ), $font, $settings['text'] );

		return $mark;
	}
}
