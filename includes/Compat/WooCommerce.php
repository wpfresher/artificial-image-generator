<?php

namespace ArtificialImageGenerator\Compat;

use ArtificialImageGenerator\Archives;
use ArtificialImageGenerator\GenerateImages;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * WooCommerce products: automatic images that survive WooCommerce's own saving order, and a
 * category image in place of the grey placeholder.
 *
 * @since 2.1.0
 * @package ArtificialImageGenerator\Compat
 */
class WooCommerce {

	/**
	 * Background job that makes a product category's image.
	 *
	 * @var string
	 */
	const HOOK = 'aimg_product_category_image';

	/**
	 * How many product saves are under way.
	 *
	 * @var int
	 */
	private static $saving = 0;

	/**
	 * Products whose image waits until WooCommerce is done.
	 *
	 * @var array
	 */
	private static $waiting = array();

	/**
	 * Constructor.
	 *
	 * @since 2.1.0
	 */
	public function __construct() {
		add_action( 'woocommerce_before_product_object_save', array( __CLASS__, 'before_save' ) );
		add_action( 'woocommerce_after_product_object_save', array( __CLASS__, 'after_save' ) );
		add_filter( 'aimg_auto_generate', array( __CLASS__, 'hold' ), 10, 2 );

		if ( 'yes' === aimg_get_settings( 'woo_category_images', 'no' ) ) {
			add_filter( 'woocommerce_product_get_image_id', array( __CLASS__, 'image_id' ), 10, 2 );
			add_action( self::HOOK, array( __CLASS__, 'generate_category_image' ) );
		}
	}

	/**
	 * Note that WooCommerce is saving a product.
	 *
	 * @since 2.1.0
	 * @return void
	 */
	public static function before_save() {
		++self::$saving;
	}

	/**
	 * Hold automatic images back during that save: WooCommerce stores the product's own image
	 * after the post, and clears a featured image it does not know.
	 *
	 * @param bool $generate Whether to generate.
	 * @param int  $post_id  Post ID.
	 *
	 * @since 2.1.0
	 * @return bool
	 */
	public static function hold( $generate, $post_id ) {
		if ( $generate && self::$saving > 0 && 'product' === get_post_type( $post_id ) ) {
			self::$waiting[ $post_id ] = true;

			return false;
		}

		return $generate;
	}

	/**
	 * Make the images that were held back.
	 *
	 * @param \WC_Product $product Product.
	 *
	 * @since 2.1.0
	 * @return void
	 */
	public static function after_save( $product ) {
		self::$saving = max( 0, self::$saving - 1 );
		$id           = $product->get_id();

		if ( 0 === self::$saving && isset( self::$waiting[ $id ] ) ) {
			unset( self::$waiting[ $id ] );
			GenerateImages::generate_thumbnails( $id );
		}
	}

	/**
	 * Show the category's image for a product without one, in the shop only.
	 *
	 * @param int|string  $image_id Attachment ID.
	 * @param \WC_Product $product  Product.
	 *
	 * @since 2.1.0
	 * @return int|string
	 */
	public static function image_id( $image_id, $product ) {
		if ( $image_id || ! self::is_shop_request() ) {
			return $image_id;
		}

		$terms = get_the_terms( $product->get_id(), 'product_cat' );

		if ( ! $terms || is_wp_error( $terms ) ) {
			return $image_id;
		}

		foreach ( $terms as $term ) {
			$category_image = Archives::term_image_id( $term->term_id );

			if ( $category_image ) {
				return $category_image;
			}
		}

		$term_id = (int) $terms[0]->term_id;

		if ( ! wp_next_scheduled( self::HOOK, array( $term_id ) ) ) {
			wp_schedule_single_event( time(), self::HOOK, array( $term_id ) );
		}

		return $image_id;
	}

	/**
	 * Whether a shopper is looking: a page, or WooCommerce's Store API that fills its blocks.
	 * The admin, exports and the management API must keep seeing that the product has no image.
	 *
	 * @return bool
	 */
	private static function is_shop_request() {
		if ( ( is_admin() && ! wp_doing_ajax() ) || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return false;
		}

		if ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST ) {
			return ! wp_doing_ajax();
		}

		return isset( $GLOBALS['wp']->query_vars['rest_route'] ) && 0 === strpos( ltrim( $GLOBALS['wp']->query_vars['rest_route'], '/' ), 'wc/store' );
	}

	/**
	 * Make a product category's image unless it has one by now.
	 *
	 * @param int $term_id Term ID.
	 *
	 * @since 2.1.0
	 * @return void
	 */
	public static function generate_category_image( $term_id ) {
		if ( ! Archives::term_image_id( $term_id ) ) {
			Archives::generate_for_term( $term_id );
		}
	}
}
