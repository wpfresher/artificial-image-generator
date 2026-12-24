<?php
/**
 * Cleaning up generated images nothing uses.
 *
 * @package ArtificialImageGenerator
 */

use ArtificialImageGenerator\Admin\Cleanup;
use ArtificialImageGenerator\Generator;
use ArtificialImageGenerator\Optimise\Usage;

/**
 * Only unused generated images are listed, and only those can be deleted.
 *
 * @covers \ArtificialImageGenerator\Admin\Cleanup
 * @covers \ArtificialImageGenerator\Optimise\Usage
 */
class Test_Cleanup extends AIMG_TestCase {

	/**
	 * Small numbers appear everywhere, so use IDs like those of a real site.
	 */
	public function set_up() {
		parent::set_up();
		wp_delete_post( wp_insert_post( array( 'import_id' => 100000 + wp_rand( 1, 9999 ), 'post_title' => 'x' ) ), true ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
	}

	/**
	 * Create a generated image that is two days old.
	 *
	 * @param string $name File name.
	 *
	 * @return int Attachment ID.
	 */
	private function create_generated( $name = 'generated-picture.png' ) {
		$id = $this->create_png_attachment( $name );
		Generator::mark_generated( $id );
		wp_update_post(
			array(
				'ID'            => $id,
				'post_date'     => gmdate( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS ),
				'post_date_gmt' => gmdate( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS ),
			)
		);

		return $id;
	}

	/**
	 * Unused images are listed; used, recent and uploaded ones are not.
	 */
	public function test_scan() {
		$unused   = $this->create_generated();
		$featured = $this->create_generated();
		$uploaded = $this->create_png_attachment( 'uploaded.png' );
		$recent   = $this->create_png_attachment( 'recent.png' );
		Generator::mark_generated( $recent );
		set_post_thumbnail( self::factory()->post->create(), $featured );

		$found = Cleanup::scan( 0 );
		$this->assertContains( $unused, $found['unused'] );
		$this->assertNotContains( $featured, $found['unused'] );
		$this->assertNotContains( $uploaded, $found['unused'] );
		$this->assertNotContains( $recent, $found['unused'] );
		$this->assertSame( 0, $found['next'] );
	}

	/**
	 * Every place an image can be used in counts.
	 *
	 * @dataProvider places
	 *
	 * @param callable $use Uses an image, given its ID and address.
	 */
	public function test_used( $use ) {
		$id = $this->create_generated();
		$this->assertFalse( Usage::is_used( $id ) );

		$use( $id, wp_get_attachment_url( $id ) );
		$this->assertTrue( Usage::is_used( $id ) );
	}

	/**
	 * Ways to use an image.
	 *
	 * @return array
	 */
	public function places() {
		$post = function ( $content ) {
			self::factory()->post->create( array( 'post_content' => $content ) );
		};

		return array(
			'image block'       => array(
				function ( $id ) use ( $post ) {
					$post( '<!-- wp:image {"id":' . $id . '} --><img class="wp-image-' . $id . '" src="https://cdn.example.org/x.png"><!-- /wp:image -->' );
				},
			),
			'media and text'    => array(
				function ( $id ) use ( $post ) {
					$post( '<!-- wp:media-text {"mediaId":' . $id . '} --><!-- /wp:media-text -->' );
				},
			),
			'gallery shortcode' => array(
				function ( $id ) use ( $post ) {
					$post( '[gallery ids="1,' . $id . '"]' );
				},
			),
			'address of a size' => array(
				function ( $id, $url ) use ( $post ) {
					$post( '<div style="background:url(' . str_replace( '.png', '-300x200.png', $url ) . ')"></div>' );
				},
			),
			'draft post'        => array(
				function ( $id, $url ) {
					self::factory()->post->create(
						array(
							'post_status'  => 'draft',
							'post_content' => $url,
						)
					);
				},
			),
			'page builder'      => array(
				function ( $id, $url ) {
					update_post_meta( self::factory()->post->create(), '_elementor_data', wp_slash( wp_json_encode( array( 'image' => array( 'url' => $url ) ) ) ) );
				},
			),
			'product gallery'   => array(
				function ( $id ) {
					update_post_meta( self::factory()->post->create(), '_product_image_gallery', '3,' . $id );
				},
			),
			'custom field'      => array(
				function ( $id ) {
					update_post_meta( self::factory()->post->create(), 'hero', (string) $id );
				},
			),
			'template'          => array(
				function ( $id ) {
					update_post_meta( self::factory()->post->create(), '_aimg_template_data', array( 'layers' => array( array( 'attachments' => array( $id ) ) ) ) );
				},
			),
			'category'          => array(
				function ( $id ) {
					update_term_meta( self::factory()->category->create(), 'thumbnail_id', $id );
				},
			),
			'user'              => array(
				function ( $id ) {
					update_user_meta( self::factory()->user->create(), '_aimg_archive_image', $id );
				},
			),
			'site logo'         => array(
				function ( $id ) {
					set_theme_mod( 'custom_logo', $id );
				},
			),
			'widget'            => array(
				function ( $id, $url ) {
					update_option( 'widget_text', array( 2 => array( 'text' => $url ) ) );
				},
			),
		);
	}

	/**
	 * Images of the post a gallery without IDs is in are shown by it.
	 */
	public function test_gallery_of_attached_images() {
		$id   = $this->create_generated();
		$post = self::factory()->post->create( array( 'post_content' => '[gallery]' ) );
		wp_update_post(
			array(
				'ID'          => $id,
				'post_parent' => $post,
			)
		);

		$this->assertTrue( Usage::is_used( $id ) );
	}

	/**
	 * Another ID that contains this one is not a match.
	 */
	public function test_longer_numbers_do_not_match() {
		$id = $this->create_generated();
		update_post_meta( self::factory()->post->create(), 'hero', $id . '7' );

		$this->assertFalse( Usage::is_used( $id ) );
	}

	/**
	 * Only unused generated images can be deleted, by administrators.
	 */
	public function test_delete() {
		$unused   = $this->create_generated();
		$used     = $this->create_generated();
		$uploaded = $this->create_png_attachment( 'mine.png' );
		$file     = get_attached_file( $unused );
		set_post_thumbnail( self::factory()->post->create(), $used );

		$this->assertSame( 409, $this->rest( 'DELETE', '/aimg/v1/cleanup/' . $used )->get_status() );
		$this->assertSame( 400, $this->rest( 'DELETE', '/aimg/v1/cleanup/' . $uploaded )->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 403, $this->rest( 'DELETE', '/aimg/v1/cleanup/' . $unused )->get_status() );
		$this->assertFileExists( $file );

		wp_set_current_user( $this->admin_id );
		$this->assertSame( 200, $this->rest( 'DELETE', '/aimg/v1/cleanup/' . $unused )->get_status() );
		$this->assertNull( get_post( $unused ) );
		$this->assertFileDoesNotExist( $file );
		$this->assertNotNull( get_post( $used ) );
		$this->assertNotNull( get_post( $uploaded ) );
	}
}
