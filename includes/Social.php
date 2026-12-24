<?php

namespace ArtificialImageGenerator;

use ArtificialImageGenerator\Rendering\GdRenderer;
use ArtificialImageGenerator\Rendering\Hybrid;
use ArtificialImageGenerator\Templates\MergeTags;
use ArtificialImageGenerator\Templates\Repository;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * Social sharing images: a 1200×630 image per post, drawn from one template.
 *
 * The files live in uploads/aimg-social/, not in the Media Library. A post's image is made when
 * it is published or updated; for older posts it is made in the background after the first visit.
 *
 * @since 2.1.0
 * @package ArtificialImageGenerator
 */
class Social {

	const WIDTH  = 1200;
	const HEIGHT = 630;

	/**
	 * Post meta with the image: `file` (relative to uploads) and `key`.
	 *
	 * @var string
	 */
	const META = '_aimg_social_image';

	/**
	 * Background job hook.
	 *
	 * @var string
	 */
	const HOOK = 'aimg_make_social_image';

	/**
	 * Folder inside uploads.
	 *
	 * @var string
	 */
	const FOLDER = 'aimg-social';

	/**
	 * Constructor.
	 *
	 * @since 2.1.0
	 */
	public function __construct() {
		add_action( 'before_delete_post', array( __CLASS__, 'delete' ) );

		if ( ! self::enabled() ) {
			return;
		}

		add_action( self::HOOK, array( __CLASS__, 'generate' ) );
		// After GenerateImages, so the featured image can be part of the design.
		add_action( 'wp_after_insert_post', array( __CLASS__, 'on_save' ), 20 );

		new Compat\Seo();
	}

	/**
	 * Whether social images are turned on and can be drawn.
	 *
	 * @since 2.1.0
	 * @return bool
	 */
	public static function enabled() {
		return 'yes' === aimg_get_settings( 'social_images', 'no' ) && self::template_id() && aimg_can_render();
	}

	/**
	 * Template social images are drawn from.
	 *
	 * @since 2.1.0
	 * @return int 0 when none is chosen or it can no longer be used.
	 */
	public static function template_id() {
		$id = absint( aimg_get_settings( 'social_template', 0 ) );

		return $id && 'publish' === get_post_status( $id ) && 'aimg_template' === get_post_type( $id ) ? $id : 0;
	}

	/**
	 * Whether a post gets a social image.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @since 2.1.0
	 * @return bool
	 */
	public static function applies( $post_id ) {
		$post    = get_post( $post_id );
		$applies = $post
			&& 'publish' === $post->post_status
			&& '' === $post->post_password
			&& isset( Generator::get_post_types()[ $post->post_type ] )
			&& is_post_type_viewable( $post->post_type )
			&& '' !== aimg_get_plain_title( $post_id );

		/**
		 * Filter whether a post gets a social image.
		 *
		 * @param bool $applies Whether it does.
		 * @param int  $post_id Post ID.
		 *
		 * @since 2.1.0
		 */
		return (bool) apply_filters( 'aimg_social_image_applies', $applies, $post_id );
	}

	/**
	 * Make the image when a post is published or updated.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @since 2.1.0
	 * @return void
	 */
	public static function on_save( $post_id ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! self::applies( $post_id ) || self::is_current( $post_id ) ) {
			return;
		}

		// An import saves many posts in one request.
		if ( defined( 'WP_IMPORTING' ) && WP_IMPORTING ) {
			self::schedule( $post_id );
			return;
		}

		self::generate( $post_id );
	}

	/**
	 * A post's social image.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @since 2.1.0
	 * @return array|false `url`, `width` and `height`, or false while there is none.
	 */
	public static function get( $post_id ) {
		if ( ! self::enabled() || ! self::applies( $post_id ) ) {
			return false;
		}

		if ( ! self::is_current( $post_id ) ) {
			self::schedule( $post_id );
		}

		$path  = self::path( $post_id );
		$image = '' === $path ? false : array(
			'url'    => aimg_upload_url( $path ),
			'width'  => self::WIDTH,
			'height' => self::HEIGHT,
		);

		/**
		 * Filter a post's social image.
		 *
		 * @param array|false $image   `url`, `width` and `height`, or false.
		 * @param int         $post_id Post ID.
		 *
		 * @since 2.1.0
		 */
		return apply_filters( 'aimg_social_image', $image, $post_id );
	}

	/**
	 * Draw and store a post's social image.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @since 2.1.0
	 * @return string|\WP_Error Path of the file.
	 */
	public static function generate( $post_id ) {
		$template_id = self::template_id();

		if ( ! $template_id || ! self::applies( $post_id ) ) {
			return new \WP_Error( 'aimg_social_off', __( 'This post gets no social image.', 'artificial-image-generator' ) );
		}

		$title = aimg_get_plain_title( $post_id );
		/** This filter is documented in includes/Generator.php */
		$document = apply_filters( 'aimg_template_document', Repository::get_document( $template_id ), $template_id, $title );

		if ( Hybrid::document_is_remote( $document ) ) {
			return new \WP_Error( 'aimg_remote_layers', __( 'This template uses a stock photo or AI image layer. Choose a template without those layers for social images.', 'artificial-image-generator' ) );
		}

		$image = GdRenderer::render( $document, MergeTags::values( $post_id, array( 'title' => $title ) ), $post_id );
		$path  = $image ? self::write( self::fit( $image ), $post_id ) : '';

		if ( '' === $path ) {
			return new \WP_Error( 'aimg_generation_failed', __( 'The social image could not be created.', 'artificial-image-generator' ) );
		}

		$previous = self::path( $post_id );

		update_post_meta(
			$post_id,
			self::META,
			array(
				'file' => self::FOLDER . '/' . basename( $path ),
				'key'  => self::key( $post_id ),
			)
		);

		if ( '' !== $previous && basename( $previous ) !== basename( $path ) ) {
			wp_delete_file( $previous );
		}

		return $path;
	}

	/**
	 * Delete a post's social image.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @since 2.1.0
	 * @return void
	 */
	public static function delete( $post_id ) {
		$path = self::path( $post_id );

		if ( '' !== $path ) {
			wp_delete_file( $path );
			delete_post_meta( $post_id, self::META );
		}
	}

	/**
	 * Path of the stored file.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return string '' when there is none.
	 */
	private static function path( $post_id ) {
		$data = get_post_meta( $post_id, self::META, true );
		$file = is_array( $data ) && ! empty( $data['file'] ) ? basename( $data['file'] ) : '';
		$path = '' !== $file ? wp_upload_dir( null, false )['basedir'] . '/' . self::FOLDER . '/' . $file : '';

		return '' !== $path && file_exists( $path ) ? $path : '';
	}

	/**
	 * Whether the stored image still matches the post and the template.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return bool
	 */
	private static function is_current( $post_id ) {
		$data = get_post_meta( $post_id, self::META, true );

		return is_array( $data ) && isset( $data['key'] ) && self::key( $post_id ) === $data['key'] && '' !== self::path( $post_id );
	}

	/**
	 * Fingerprint of everything the image is made from.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return string
	 */
	private static function key( $post_id ) {
		$template_id = self::template_id();

		return md5( $template_id . '|' . get_post_meta( $template_id, Repository::META, true ) . '|' . get_post( $post_id )->post_modified_gmt . '|' . get_the_title( $post_id ) . '|' . get_post_thumbnail_id( $post_id ) );
	}

	/**
	 * Make the image in the background.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return void
	 */
	private static function schedule( $post_id ) {
		if ( ! wp_next_scheduled( self::HOOK, array( (int) $post_id ) ) ) {
			wp_schedule_single_event( time(), self::HOOK, array( (int) $post_id ) );
		}
	}

	/**
	 * Fit an image into 1200×630. A little is cropped when the shape is close; otherwise the
	 * whole image is kept, over an enlarged and blurred copy of itself.
	 *
	 * @param \GdImage|resource $image Image; destroyed when a new one is returned.
	 *
	 * @since 2.1.0
	 * @return \GdImage|resource
	 */
	public static function fit( $image ) {
		$width  = imagesx( $image );
		$height = imagesy( $image );

		if ( self::WIDTH === $width && self::HEIGHT === $height ) {
			return $image;
		}

		$cover   = max( self::WIDTH / $width, self::HEIGHT / $height );
		$contain = min( self::WIDTH / $width, self::HEIGHT / $height );
		$canvas  = imagecreatetruecolor( self::WIDTH, self::HEIGHT );

		self::place( $canvas, $image, $cover );

		if ( $contain / $cover < 0.9 ) {
			// Blurring a small copy and enlarging it is far quicker than blurring the full size.
			$small = imagescale( $canvas, 120, 63 );
			for ( $i = 0; $i < 12; $i++ ) {
				imagefilter( $small, IMG_FILTER_GAUSSIAN_BLUR );
			}
			imagefilter( $small, IMG_FILTER_BRIGHTNESS, -30 );
			// imagescale() interpolates when enlarging; imagecopyresampled() would leave visible blocks.
			$large = imagescale( $small, self::WIDTH, self::HEIGHT, IMG_BICUBIC );
			imagecopy( $canvas, $large, 0, 0, 0, 0, self::WIDTH, self::HEIGHT );
			imagedestroy( $large );
			imagedestroy( $small );
			self::place( $canvas, $image, $contain );
		}

		imagedestroy( $image );

		return $canvas;
	}

	/**
	 * Draw an image in the middle of the canvas.
	 *
	 * @param \GdImage|resource $canvas Canvas.
	 * @param \GdImage|resource $image  Image.
	 * @param float             $scale  Scale.
	 *
	 * @return void
	 */
	private static function place( $canvas, $image, $scale ) {
		$width  = (int) round( imagesx( $image ) * $scale );
		$height = (int) round( imagesy( $image ) * $scale );

		imagecopyresampled( $canvas, $image, (int) floor( ( self::WIDTH - $width ) / 2 ), (int) floor( ( self::HEIGHT - $height ) / 2 ), 0, 0, $width, $height, imagesx( $image ), imagesy( $image ) );
	}

	/**
	 * Write the JPEG. The name changes with every version, as networks cache images by URL.
	 *
	 * @param \GdImage|resource $image   Image; destroyed.
	 * @param int               $post_id Post ID.
	 *
	 * @return string Path, or '' on failure.
	 */
	private static function write( $image, $post_id ) {
		$uploads = wp_upload_dir( null, false );
		$folder  = $uploads['basedir'] . '/' . self::FOLDER;
		$saved   = false;
		$path    = $folder . '/' . (int) $post_id . '-' . strtolower( wp_generate_password( 8, false ) ) . '.jpg';

		if ( empty( $uploads['error'] ) && wp_mkdir_p( $folder ) ) {
			$saved = imagejpeg( $image, $path, 85 );
		}

		imagedestroy( $image );

		return $saved ? $path : '';
	}
}
