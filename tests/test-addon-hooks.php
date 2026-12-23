<?php
/**
 * Hooks add-ons use for stock libraries and image effects.
 *
 * @package ArtificialImageGenerator
 */

use ArtificialImageGenerator\Admin\Settings;
use ArtificialImageGenerator\Rendering\Canvas;
use ArtificialImageGenerator\Rendering\Paint;
use ArtificialImageGenerator\Stock\AggregateInterface;
use ArtificialImageGenerator\Stock\Importer;
use ArtificialImageGenerator\Stock\Photo;
use ArtificialImageGenerator\Stock\Provider;
use ArtificialImageGenerator\Stock\Registry;
use ArtificialImageGenerator\Templates\Schema;

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound, Squiz.Commenting.FunctionComment.Missing, Universal.Files.SeparateFunctionsFromOO.Mixed

/**
 * A library without a key, with one CC BY photo.
 */
class AIMG_Keyless_Library extends Provider {
	public function get_id() {
		return 'keyless';
	}
	public function get_label() {
		return 'Keyless';
	}
	public function get_signup_url() {
		return '';
	}
	public function get_hosts() {
		return array( 'photos.example.org' );
	}
	public function key_mode() {
		return 'none';
	}
	public function search( $query, $args = array() ) {
		return array(
			'total'  => 1,
			'pages'  => 1,
			'photos' => array( $this->get_photo( 'a1' ) ),
		);
	}
	public function get_photo( $id ) {
		return new Photo(
			array(
				'id'          => $id,
				'provider'    => 'keyless',
				'description' => 'A photo',
				'license'     => 'CC BY 4.0',
				'license_url' => 'https://creativecommons.org/licenses/by/4.0/',
				'urls'        => array( 'regular' => 'https://photos.example.org/a.png' ),
			)
		);
	}
	public function get_attribution( Photo $photo ) {
		return 'Credit ' . $photo->license;
	}
}

/**
 * A provider that searches the other one.
 */
class AIMG_Aggregate_Library extends AIMG_Keyless_Library implements AggregateInterface {
	public function get_id() {
		return 'all';
	}
	public function resolve( $photo_id ) {
		return 0 === strpos( $photo_id, 'keyless-' ) ? array( 'keyless', substr( $photo_id, 8 ) ) : null;
	}
}

/**
 * Add-on hooks.
 */
class Test_Addon_Hooks extends AIMG_TestCase {

	public function set_up() {
		parent::set_up();
		add_filter(
			'aimg_stock_providers',
			function ( $providers ) {
				return $providers + array(
					'keyless' => new AIMG_Keyless_Library(),
					'all'     => new AIMG_Aggregate_Library(),
				);
			}
		);
		Registry::reset();
	}

	public function tear_down() {
		remove_all_filters( 'aimg_stock_providers' );
		Registry::reset();
		parent::tear_down();
	}

	/**
	 * A library without a key is ready, gets no key field, and never outranks one with a key.
	 */
	public function test_keyless_library() {
		$this->assertTrue( Registry::get( 'keyless' )->is_configured() );
		$this->assertFalse( Registry::get( 'pexels' )->is_configured() );
		$this->assertNotContains( 'keyless_key', wp_list_pluck( Settings::schema()['fields'], 'id' ) );
		$this->assertContains( 'pexels_key', wp_list_pluck( Settings::schema()['fields'], 'id' ) );

		$this->assertSame( 'keyless', Registry::get_default()->get_id() );
		$this->set_settings( array( 'pexels_key' => 'k' ) );
		$this->assertSame( 'pexels', Registry::get_default()->get_id() );
	}

	/**
	 * A photo found through a combined search is imported as its own library's photo, once.
	 * Its license is saved, and a CC BY credit is shown even when credits are turned off.
	 */
	public function test_aggregate_import_and_license() {
		$this->set_settings( array( 'stock_attribution' => 'no' ) );
		add_filter(
			'pre_http_request',
			function ( $pre, $args ) {
				file_put_contents( $args['filename'], base64_decode( self::PNG ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
				return array(
					'headers'  => array(),
					'body'     => '',
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
					'filename' => $args['filename'],
				);
			},
			10,
			2
		);

		$id = Importer::import( 'all', 'keyless-a1' );

		$this->assertSame( 'keyless:a1', get_post_meta( $id, Importer::KEY_META, true ) );
		$this->assertSame( $id, Importer::find( 'all', 'keyless-a1' ) );
		$this->assertSame( $id, Importer::import( 'keyless', 'a1' ) );
		$this->assertSame( 'CC BY 4.0', get_post_meta( $id, Importer::DATA_META, true )['license'] );
		$this->assertSame( 'Credit CC BY 4.0', get_post( $id )->post_excerpt );
	}

	/**
	 * Effects of an add-on are kept, cleaned and drawn with the canvas at hand.
	 */
	public function test_image_effects() {
		$this->assertArrayNotHasKey( 'effects', Schema::adjustments( array( 'blur' => 2 ) ) );

		$adjust = Schema::adjustments( array( 'effects' => array( 'tint' => '<b>#ff0000</b>' ) ) );
		$this->assertSame( array( 'tint' => '#ff0000' ), $adjust['effects'] );

		$image  = imagecreatetruecolor( 4, 4 );
		$canvas = new Canvas( $image, 4, 4 );
		$seen   = array();
		add_action(
			'aimg_image_effects',
			function ( $image, $effects, $canvas ) use ( &$seen ) {
				$seen = array( $effects['tint'], $canvas->width );
			},
			10,
			3
		);
		Paint::adjust( $image, $adjust, $canvas );
		$this->assertSame( array( '#ff0000', 4 ), $seen );
	}

	/**
	 * The keyword filter also reaches the image window, for people who can edit the post.
	 */
	public function test_keywords_for_a_post() {
		$post = self::factory()->post->create( array( 'post_title' => 'Balcony tomatoes' ) );
		add_filter(
			'aimg_stock_keywords',
			function () {
				return 'smart words';
			}
		);
		$query = array(
			'title'   => 'Balcony tomatoes',
			'post_id' => $post,
		);

		$request = new WP_REST_Request( 'GET', '/aimg/v1/stock/keywords' );
		$request->set_query_params( $query );

		$this->assertSame( 'smart words', rest_do_request( $request )->get_data()['query'] );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertSame( 'balcony tomatoes', rest_do_request( $request )->get_data()['query'] );
	}
}
