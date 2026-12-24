<?php

namespace ArtificialImageGenerator\Compat;

use ArtificialImageGenerator\Social;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * Hands social images to the SEO plugin that prints the sharing tags, or prints them when none does.
 *
 * An image chosen by hand in the SEO plugin always wins.
 *
 * @since 2.1.0
 * @package ArtificialImageGenerator\Compat
 */
class Seo {

	/**
	 * Constructor.
	 *
	 * @since 2.1.0
	 */
	public function __construct() {
		add_filter( 'wpseo_frontend_presentation', array( __CLASS__, 'yoast' ) );
		add_filter( 'rank_math/opengraph/facebook/image_array', array( __CLASS__, 'rank_math_facebook' ) );
		add_filter( 'rank_math/opengraph/twitter/image_array', array( __CLASS__, 'rank_math_twitter' ) );
		add_filter( 'aioseo_facebook_tags', array( __CLASS__, 'aioseo_facebook' ) );
		add_filter( 'aioseo_twitter_tags', array( __CLASS__, 'aioseo_twitter' ) );
		add_filter( 'seopress_social_og_thumb', array( __CLASS__, 'seopress_facebook' ) );
		add_filter( 'seopress_social_twitter_card_thumb', array( __CLASS__, 'seopress_twitter' ) );
		add_action( 'wp_head', array( __CLASS__, 'print_tags' ), 5 );
	}

	/**
	 * Social image of the post being viewed.
	 *
	 * @return array|false
	 */
	private static function image() {
		return is_singular() ? Social::get( get_queried_object_id() ) : false;
	}

	/**
	 * Whether a plugin that prints its own sharing tags is active.
	 *
	 * @since 2.1.0
	 * @return bool
	 */
	public static function has_seo_plugin() {
		$active = false;

		foreach ( array( 'WPSEO_VERSION', 'AIOSEO_VERSION', 'SEOPRESS_VERSION', 'THE_SEO_FRAMEWORK_VERSION', 'SLIM_SEO_VER' ) as $constant ) {
			$active = $active || defined( $constant );
		}

		// Rank Math prints nothing until its setup is finished or skipped.
		$active = $active || has_action( 'rank_math/opengraph/facebook' );

		// Jetpack prints Open Graph tags on its own terms.
		$active = $active || ( class_exists( 'Jetpack' ) && has_action( 'wp_head', 'jetpack_og_tags' ) );

		/**
		 * Filter whether another plugin prints the sharing tags. Return true to stop Image Generator from printing its own.
		 *
		 * @param bool $active Whether one does.
		 *
		 * @since 2.1.0
		 */
		return (bool) apply_filters( 'aimg_social_tags_handled', $active );
	}

	/**
	 * Print the tags when no SEO plugin does.
	 *
	 * @since 2.1.0
	 * @return void
	 */
	public static function print_tags() {
		if ( self::has_seo_plugin() ) {
			return;
		}

		$image = self::image();

		if ( ! $image ) {
			return;
		}

		printf(
			'<meta property="og:image" content="%1$s" />' . "\n" . '<meta property="og:image:width" content="%2$d" />' . "\n" . '<meta property="og:image:height" content="%3$d" />' . "\n" . '<meta property="og:image:alt" content="%4$s" />' . "\n" . '<meta name="twitter:card" content="summary_large_image" />' . "\n" . '<meta name="twitter:image" content="%1$s" />' . "\n",
			esc_url( $image['url'] ),
			absint( $image['width'] ),
			absint( $image['height'] ),
			esc_attr( aimg_get_plain_title( get_queried_object_id() ) )
		);
	}

	/**
	 * Yoast SEO.
	 *
	 * @param object $presentation Yoast's presentation of the page.
	 *
	 * @since 2.1.0
	 * @return object
	 */
	public static function yoast( $presentation ) {
		$image = is_object( $presentation ) ? self::image() : false;

		if ( ! $image || empty( $presentation->model ) ) {
			return $presentation;
		}

		$model = $presentation->model;

		$og_on = ! isset( $presentation->context->open_graph_enabled ) || $presentation->context->open_graph_enabled;

		if ( $og_on && 'set-by-user' !== $model->open_graph_image_source ) {
			$presentation->open_graph_images = array( $image + array( 'type' => 'image/jpeg' ) );
		}

		// Without an own Twitter image, X falls back to og:image.
		if ( 'set-by-user' !== $model->twitter_image_source && '' !== (string) $presentation->twitter_image ) {
			$presentation->twitter_image = $image['url'];
		}

		return $presentation;
	}

	/**
	 * Rank Math, Facebook.
	 *
	 * @param array $attachment Image Rank Math is about to add.
	 *
	 * @since 2.1.0
	 * @return array
	 */
	public static function rank_math_facebook( $attachment ) {
		return self::rank_math( $attachment, array( 'rank_math_facebook_image_id' ) );
	}

	/**
	 * Rank Math, X.
	 *
	 * @param array $attachment Image Rank Math is about to add.
	 *
	 * @since 2.1.0
	 * @return array
	 */
	public static function rank_math_twitter( $attachment ) {
		return self::rank_math( $attachment, array( 'rank_math_twitter_image_id', 'rank_math_facebook_image_id' ) );
	}

	/**
	 * Replace Rank Math's image unless one of the meta keys holds a chosen one.
	 *
	 * @param array    $attachment Image.
	 * @param string[] $keys       Meta keys of chosen images.
	 *
	 * @return array
	 */
	private static function rank_math( $attachment, $keys ) {
		$image = self::image();

		return $image && ! self::has_meta( $keys ) ? array_merge( $image, array( 'type' => 'image/jpeg' ) ) : $attachment;
	}

	/**
	 * All in One SEO, Open Graph.
	 *
	 * @param array $tags Tags as name => content.
	 *
	 * @since 2.1.0
	 * @return array
	 */
	public static function aioseo_facebook( $tags ) {
		$image = $tags ? self::image() : false;

		if ( ! $image || self::aioseo_chosen( array( 'og_image_type' ) ) ) {
			return $tags;
		}

		$tags['og:image']            = $image['url'];
		$tags['og:image:secure_url'] = is_ssl() ? $image['url'] : '';
		$tags['og:image:width']      = $image['width'];
		$tags['og:image:height']     = $image['height'];

		return $tags;
	}

	/**
	 * All in One SEO, X.
	 *
	 * @param array $tags Tags as name => content.
	 *
	 * @since 2.1.0
	 * @return array
	 */
	public static function aioseo_twitter( $tags ) {
		$image = $tags ? self::image() : false;

		if ( $image && ! self::aioseo_chosen( array( 'twitter_image_type', 'og_image_type' ) ) ) {
			$tags['twitter:image'] = $image['url'];
		}

		return $tags;
	}

	/**
	 * Whether the post has an image source of its own in All in One SEO.
	 *
	 * @param string[] $fields Fields of its post data that name the source.
	 *
	 * @return bool
	 */
	private static function aioseo_chosen( $fields ) {
		if ( ! function_exists( 'aioseo' ) || ! isset( aioseo()->meta->metaData ) ) {
			return false;
		}

		$data = aioseo()->meta->metaData->getMetaData( get_queried_object() );

		foreach ( $fields as $field ) {
			if ( ! empty( $data->$field ) && 'default' !== $data->$field ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * SEOPress, Open Graph. It filters the finished tags.
	 *
	 * @param string $html Tags.
	 *
	 * @since 2.1.0
	 * @return string
	 */
	public static function seopress_facebook( $html ) {
		$image = self::image();

		if ( ! $image || self::has_meta( array( '_seopress_social_fb_img' ) ) ) {
			return $html;
		}

		return sprintf(
			'<meta property="og:image" content="%1$s">' . "\n" . '<meta property="og:image:width" content="%2$d">' . "\n" . '<meta property="og:image:height" content="%3$d">' . "\n",
			esc_url( $image['url'] ),
			absint( $image['width'] ),
			absint( $image['height'] )
		);
	}

	/**
	 * SEOPress, X.
	 *
	 * @param string $html Tag.
	 *
	 * @since 2.1.0
	 * @return string
	 */
	public static function seopress_twitter( $html ) {
		$image = self::image();

		return $image && ! self::has_meta( array( '_seopress_social_twitter_img', '_seopress_social_fb_img' ) )
			? sprintf( '<meta name="twitter:image" content="%s">', esc_url( $image['url'] ) )
			: $html;
	}

	/**
	 * Whether the post being viewed has a value in one of these meta keys.
	 *
	 * @param string[] $keys Meta keys.
	 *
	 * @return bool
	 */
	private static function has_meta( $keys ) {
		foreach ( $keys as $key ) {
			if ( get_post_meta( get_queried_object_id(), $key, true ) ) {
				return true;
			}
		}

		return false;
	}
}
