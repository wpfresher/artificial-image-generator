<?php

namespace ArtificialImageGenerator;

use ArtificialImageGenerator\Providers\TextClient;
use ArtificialImageGenerator\Rendering\Images;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * AI alt text for Media Library images.
 *
 * @since 2.1.0
 * @package ArtificialImageGenerator
 */
class AltText {

	/**
	 * Meta key WordPress stores alt text in.
	 *
	 * @var string
	 */
	const META = '_wp_attachment_image_alt';

	/**
	 * Longest alt text kept, in characters.
	 *
	 * @var int
	 */
	const MAX_LENGTH = 160;

	/**
	 * Image types alt text can be written for. AVIF is sent as a JPEG copy.
	 *
	 * @var string[]
	 */
	const MIME_TYPES = array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif' );

	/**
	 * Write alt text for an image.
	 *
	 * @param int  $attachment_id Attachment ID.
	 * @param bool $replace       Replace alt text the image already has.
	 *
	 * @since 2.1.0
	 * @return string|\WP_Error The saved alt text.
	 */
	public static function generate( $attachment_id, $replace = false ) {
		$attachment_id = absint( $attachment_id );

		if ( ! $attachment_id || ! in_array( get_post_mime_type( $attachment_id ), self::MIME_TYPES, true ) ) {
			return new \WP_Error( 'aimg_alt_not_image', __( 'Alt text can be written for JPEG, PNG, WebP, GIF and AVIF images only.', 'artificial-image-generator' ), array( 'status' => 400 ) );
		}

		if ( ! $replace && self::has_alt( $attachment_id ) ) {
			return new \WP_Error( 'aimg_alt_exists', __( 'This image already has alt text.', 'artificial-image-generator' ), array( 'status' => 409 ) );
		}

		if ( '' === TextClient::service() ) {
			return TextClient::ask( '', '' );
		}

		$image = self::image( $attachment_id );

		if ( is_wp_error( $image ) ) {
			return $image;
		}

		$quota = aimg_consume_ai_quota();

		if ( is_wp_error( $quota ) ) {
			return $quota;
		}

		$alt = TextClient::ask( self::instructions( $attachment_id ), self::context( $attachment_id ), $image );

		if ( is_wp_error( $alt ) ) {
			Log::add_error(
				$alt,
				array(
					'post_id'  => $attachment_id,
					'source'   => 'alt',
					'provider' => TextClient::service(),
					'model'    => TextClient::MODELS[ TextClient::service() ],
				)
			);

			return $alt;
		}

		$alt = self::clean( $alt );

		/**
		 * Filter AI alt text before it is saved. Return '' to save nothing.
		 *
		 * @param string $alt           Alt text.
		 * @param int    $attachment_id Attachment ID.
		 *
		 * @since 2.1.0
		 */
		$alt = sanitize_text_field( (string) apply_filters( 'aimg_alt_text', $alt, $attachment_id ) );

		if ( '' === $alt ) {
			return new \WP_Error( 'aimg_no_text', __( 'No alt text was written for this image.', 'artificial-image-generator' ), array( 'status' => 502 ) );
		}

		// Someone may have written one while the service was answering.
		wp_cache_delete( $attachment_id, 'post_meta' );

		if ( ! $replace && self::has_alt( $attachment_id ) ) {
			return new \WP_Error( 'aimg_alt_exists', __( 'This image already has alt text.', 'artificial-image-generator' ), array( 'status' => 409 ) );
		}

		update_post_meta( $attachment_id, self::META, wp_slash( $alt ) );

		return $alt;
	}

	/**
	 * Whether an image has alt text.
	 *
	 * @param int $attachment_id Attachment ID.
	 *
	 * @since 2.1.0
	 * @return bool
	 */
	public static function has_alt( $attachment_id ) {
		return '' !== trim( (string) get_post_meta( $attachment_id, self::META, true ) );
	}

	/**
	 * Meta query for images without alt text.
	 *
	 * @since 2.1.0
	 * @return array
	 */
	public static function missing_meta_query() {
		return array(
			'relation' => 'OR',
			array(
				'key'     => self::META,
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'   => self::META,
				'value' => '',
			),
		);
	}

	/**
	 * Images without alt text, oldest first.
	 *
	 * @param int $after Only images with a higher ID.
	 * @param int $limit Most IDs to return.
	 *
	 * @since 2.1.0
	 * @return array `ids` and `total` (all that are left, from `$after` on).
	 */
	public static function missing( $after = 0, $limit = 20 ) {
		$from = function ( $where ) use ( $after ) {
			global $wpdb;

			return $where . $wpdb->prepare( " AND {$wpdb->posts}.ID > %d", $after );
		};

		add_filter( 'posts_where', $from );

		$query = new \WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => self::MIME_TYPES,
				'posts_per_page' => max( 1, (int) $limit ),
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'fields'         => 'ids',
				'meta_query'     => self::missing_meta_query(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			)
		);

		remove_filter( 'posts_where', $from );

		return array(
			'ids'   => array_map( 'intval', $query->posts ),
			'total' => (int) $query->found_posts,
		);
	}

	/**
	 * What the AI service is asked to do.
	 *
	 * @param int $attachment_id Attachment ID.
	 *
	 * @return string
	 */
	private static function instructions( $attachment_id ) {
		$instructions = sprintf(
			'You write alt text for images on a website. Describe what the image shows, for someone who cannot see it, in one plain sentence of at most 125 characters. Write in the language of this locale: %s. If the image has a few clearly readable words, include them. Do not start with "Image of" or "Picture of", do not guess who a person is, do not add quotes, hashtags or keywords. The context only tells you what the page is about; never describe something that is not in the image. Reply with the alt text only.',
			get_locale()
		);

		/**
		 * Filter the instructions for writing alt text.
		 *
		 * @param string $instructions  Instructions, in English.
		 * @param int    $attachment_id Attachment ID.
		 *
		 * @since 2.1.0
		 */
		return (string) apply_filters( 'aimg_alt_text_instructions', $instructions, $attachment_id );
	}

	/**
	 * Context for the image: the title of the public post it belongs to.
	 *
	 * @param int $attachment_id Attachment ID.
	 *
	 * @return string
	 */
	private static function context( $attachment_id ) {
		$parent = (int) wp_get_post_parent_id( $attachment_id );
		$title  = $parent && 'publish' === get_post_status( $parent ) ? aimg_get_plain_title( $parent ) : '';

		return '' !== $title ? 'Context, the page the image is on: ' . $title : 'There is no context for this image.';
	}

	/**
	 * A copy of the image small enough to send.
	 *
	 * @param int $attachment_id Attachment ID.
	 *
	 * @return array|\WP_Error `data` and `mime`.
	 */
	private static function image( $attachment_id ) {
		$file  = (string) get_attached_file( $attachment_id );
		$sized = image_get_intermediate_size( $attachment_id, 'large' );

		if ( ! $sized ) {
			$sized = image_get_intermediate_size( $attachment_id, 'medium_large' );
		}

		if ( $sized && ! empty( $sized['file'] ) && file_exists( path_join( dirname( $file ), $sized['file'] ) ) ) {
			$file = path_join( dirname( $file ), $sized['file'] );
		}

		if ( '' === $file || ! file_exists( $file ) ) {
			return new \WP_Error( 'aimg_alt_no_file', __( 'The image file could not be found on this server.', 'artificial-image-generator' ), array( 'status' => 404 ) );
		}

		if ( filesize( $file ) > 10 * MB_IN_BYTES ) {
			return new \WP_Error( 'aimg_alt_too_large', __( 'The image file is too large to send to the AI service.', 'artificial-image-generator' ), array( 'status' => 400 ) );
		}

		$mime = wp_get_image_mime( $file );

		if ( 'image/avif' === $mime ) {
			return self::as_jpeg( $file );
		}

		return array(
			'data' => (string) file_get_contents( $file ), // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
			'mime' => $mime ? $mime : 'image/jpeg',
		);
	}

	/**
	 * A JPEG copy of an image the AI services cannot read.
	 *
	 * @param string $file Path.
	 *
	 * @return array|\WP_Error `data` and `mime`.
	 */
	private static function as_jpeg( $file ) {
		$image = Images::load( $file );

		if ( ! $image ) {
			return new \WP_Error( 'aimg_alt_not_image', __( 'The image file could not be opened.', 'artificial-image-generator' ), array( 'status' => 400 ) );
		}

		ob_start();
		imagejpeg( $image, null, 85 );
		$data = (string) ob_get_clean();
		imagedestroy( $image );

		return array(
			'data' => $data,
			'mime' => 'image/jpeg',
		);
	}

	/**
	 * Tidy the answer: no quotes around it, cut at a word when it is far too long.
	 *
	 * @param string $alt Answer.
	 *
	 * @return string
	 */
	private static function clean( $alt ) {
		$alt = trim( aimg_plain_text( $alt ), " \t\n\r\"" );
		$alt = preg_replace( '/^[“”«»]+|[“”«»]+$/u', '', $alt );

		if ( mb_strlen( $alt ) > self::MAX_LENGTH ) {
			$alt = mb_substr( $alt, 0, self::MAX_LENGTH );
			$alt = rtrim( preg_replace( '/\s+\S*$/u', '', $alt ), ' ,;:–-' ) . '…';
		}

		return $alt;
	}

	/**
	 * Register the REST routes.
	 *
	 * @param string $namespace_name REST namespace.
	 *
	 * @since 2.1.0
	 * @return void
	 */
	public static function register_routes( $namespace_name ) {
		register_rest_route(
			$namespace_name,
			'/alt-text',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'handle_missing' ),
				'permission_callback' => array( __CLASS__, 'can_list' ),
				'args'                => array(
					'after'    => array(
						'type'    => 'integer',
						'minimum' => 0,
						'default' => 0,
					),
					'per_page' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 100,
						'default' => 20,
					),
				),
			)
		);

		register_rest_route(
			$namespace_name,
			'/alt-text/(?P<id>\d+)',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_generate' ),
				'permission_callback' => array( __CLASS__, 'can_generate' ),
				'args'                => array(
					'replace' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
	}

	/**
	 * Whether the current user may list images without alt text.
	 *
	 * @since 2.1.0
	 * @return bool|\WP_Error
	 */
	public static function can_list() {
		return current_user_can( 'upload_files' ) && aimg_user_can_use_ai() ? true : self::forbidden();
	}

	/**
	 * Whether the current user may write alt text for an image.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @since 2.1.0
	 * @return bool|\WP_Error
	 */
	public static function can_generate( $request ) {
		$id = absint( $request['id'] );

		return 'attachment' === get_post_type( $id ) && current_user_can( 'edit_post', $id ) && aimg_user_can_use_ai() ? true : self::forbidden();
	}

	/**
	 * Permission error.
	 *
	 * @return \WP_Error
	 */
	private static function forbidden() {
		return new \WP_Error( 'rest_forbidden', __( 'You do not have permission to write alt text with AI.', 'artificial-image-generator' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * List images without alt text.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @since 2.1.0
	 * @return \WP_REST_Response
	 */
	public static function handle_missing( $request ) {
		$missing          = self::missing( (int) $request['after'], (int) $request['per_page'] );
		$missing['ready'] = '' !== TextClient::service();

		return rest_ensure_response( $missing );
	}

	/**
	 * Write alt text for one image.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @since 2.1.0
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function handle_generate( $request ) {
		$id  = absint( $request['id'] );
		$alt = self::generate( $id, (bool) $request['replace'] );

		if ( is_wp_error( $alt ) ) {
			return $alt;
		}

		return rest_ensure_response(
			array(
				'id'    => $id,
				'alt'   => $alt,
				'title' => aimg_get_plain_title( $id ),
				'thumb' => (string) wp_get_attachment_image_url( $id, 'thumbnail' ),
			)
		);
	}
}
