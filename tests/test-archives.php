<?php
/**
 * Term and author images, and WooCommerce products.
 *
 * @package ArtificialImageGenerator
 */

use ArtificialImageGenerator\Archives;
use ArtificialImageGenerator\Compat\WooCommerce;

/**
 * Archive images.
 *
 * @covers \ArtificialImageGenerator\Archives
 * @covers \ArtificialImageGenerator\Compat\WooCommerce
 */
class Test_Archives extends AIMG_TestCase {

	/**
	 * A term gets an image named after it; the getter, shortcode and binding find it on the archive.
	 */
	public function test_term_image() {
		$this->create_template();
		$term = self::factory()->category->create( array( 'name' => 'Fruit &amp; Veg' ) );

		$this->assertSame( 0, aimg_get_term_image_id( $term ) );

		$id = Archives::generate_for_term( $term );
		$this->assertSame( $id, aimg_get_term_image_id( $term ) );
		$this->assertSame( 'Fruit & Veg', get_post_meta( $id, '_wp_attachment_image_alt', true ) );
		$this->assertSame( '1', get_post_meta( $id, '_aimg_generated', true ) );

		self::factory()->post->create( array( 'post_category' => array( $term ) ) );
		$this->go_to( get_term_link( $term ) );
		$this->assertSame( $id, aimg_get_archive_image_id() );
		$this->assertStringContainsString( 'alt="Fruit &amp; Veg"', do_shortcode( '[aimg_archive_image]' ) );

		if ( function_exists( 'register_block_bindings_source' ) ) {
			$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( 'aimg/archive-image' );
			$html    = do_blocks( $pattern['content'] );
			$this->assertStringContainsString( wp_get_attachment_image_url( $id, 'large' ), $html );
			$this->assertStringContainsString( 'Fruit &amp; Veg', $html );
		}

		wp_delete_attachment( $id, true );
		$this->assertSame( 0, aimg_get_term_image_id( $term ) );
		$this->assertSame( '', do_shortcode( '[aimg_archive_image]' ) );
	}

	/**
	 * An author gets an image; the chosen archive template is used.
	 */
	public function test_author_image() {
		$this->create_template();
		$chosen = $this->create_template(
			array(
				'width'  => 300,
				'height' => 300,
			)
		);
		$this->set_settings( array( 'archive_template' => $chosen ) );

		$id = Archives::generate_for_author( $this->admin_id );
		$this->assertSame( $id, aimg_get_author_image_id( $this->admin_id ) );
		$this->assertSame( 300, wp_get_attachment_metadata( $id )['height'] );
	}

	/**
	 * Without a template, or for a term that has no archive, there is an error.
	 */
	public function test_errors() {
		$term = self::factory()->category->create();
		$this->assertSame( 'aimg_no_template', Archives::generate_for_term( $term )->get_error_code() );

		$this->create_template();
		$menu = wp_create_nav_menu( 'Menu' );
		$this->assertSame( 'aimg_no_term', Archives::generate_for_term( $menu )->get_error_code() );
	}

	/**
	 * A product's automatic image waits until WooCommerce has saved the product's own data.
	 */
	public function test_product_image_waits_for_woocommerce() {
		register_post_type(
			'product',
			array(
				'public'   => true,
				'show_ui'  => true,
				'supports' => array( 'title', 'thumbnail' ),
			)
		);
		$this->create_template();
		$this->set_settings( array( 'auto_post_types' => array( 'product' => array( 'enabled' => 'yes' ) ) ) );
		new WooCommerce();

		$save = function ( $own_image ) {
			do_action( 'woocommerce_before_product_object_save' );
			$id = self::factory()->post->create( array( 'post_type' => 'product' ) );
			$this->assertFalse( has_post_thumbnail( $id ) );

			if ( $own_image ) {
				update_post_meta( $id, '_thumbnail_id', $own_image );
			}

			$product = $this->getMockBuilder( stdClass::class )->addMethods( array( 'get_id' ) )->getMock();
			$product->method( 'get_id' )->willReturn( $id );
			do_action( 'woocommerce_after_product_object_save', $product );

			return $id;
		};

		$own = $this->create_png_attachment();
		$this->assertSame( $own, (int) get_post_thumbnail_id( $save( $own ) ) );
		$this->assertTrue( has_post_thumbnail( $save( 0 ) ) );
		$this->assertTrue( has_post_thumbnail( self::factory()->post->create( array( 'post_type' => 'product' ) ) ) );

		unregister_post_type( 'product' );
	}

	/**
	 * A product without an image shows its category's; one with an image keeps it.
	 */
	public function test_category_image_for_products() {
		register_post_type( 'product', array( 'public' => true ) );
		register_taxonomy( 'product_cat', 'product', array( 'public' => true ) );
		$this->create_template();

		$term    = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		$post    = self::factory()->post->create( array( 'post_type' => 'product' ) );
		$product = $this->getMockBuilder( stdClass::class )->addMethods( array( 'get_id' ) )->getMock();
		$product->method( 'get_id' )->willReturn( $post );
		wp_set_object_terms( $post, $term, 'product_cat' );

		$this->assertSame( '', WooCommerce::image_id( '', $product ) );
		$this->assertNotFalse( wp_next_scheduled( WooCommerce::HOOK, array( $term ) ) );

		add_filter(
			'aimg_archive_image_id',
			function ( $image_id, $type, $id ) use ( $term ) {
				return 'term' === $type && $id === $term ? 77 : $image_id;
			},
			10,
			3
		);
		$this->assertSame( 77, WooCommerce::image_id( '', $product ) );
		$this->assertSame( 5, WooCommerce::image_id( 5, $product ) );

		set_current_screen( 'edit-product' );
		$this->assertSame( '', WooCommerce::image_id( '', $product ) );
		set_current_screen( 'front' );

		unregister_taxonomy( 'product_cat' );
		unregister_post_type( 'product' );
	}
}
