<?php
/**
 * File name and title patterns.
 *
 * @package ArtificialImageGenerator
 */

use ArtificialImageGenerator\Generator;
use ArtificialImageGenerator\Naming;

/**
 * Names of new images.
 *
 * @covers \ArtificialImageGenerator\Naming
 */
class Test_Naming extends AIMG_TestCase {

	/**
	 * Without patterns, nothing changes.
	 */
	public function test_defaults_are_unchanged() {
		$post = self::factory()->post->create( array( 'post_title' => 'Growing Tomatoes' ) );
		$this->create_template();
		$id = Generator::generate_template_for_post( $post );

		$this->assertStringStartsWith( 'growing-tomatoes-', basename( get_attached_file( $id ) ) );
		$this->assertSame( 'Growing Tomatoes', get_post( $id )->post_title );
	}

	/**
	 * Template images and AI images follow the patterns; the file and its record match.
	 */
	public function test_patterns() {
		$word = 'tomatoes' . strtolower( wp_generate_password( 8, false ) );
		update_option( 'blogname', 'Garden &amp; Co' );
		$this->set_settings(
			array(
				'image_filename_pattern' => '{title} {site_name}',
				'image_title_pattern'    => '{title} | {site_name}',
			)
		);
		$post = self::factory()->post->create( array( 'post_title' => "Growing $word" ) );
		$this->create_template();

		$id = Generator::generate_template_for_post( $post );
		$this->assertSame( "growing-$word-garden-co.png", basename( get_attached_file( $id ) ) );
		$this->assertFileExists( get_attached_file( $id ) );
		$this->assertSame( "Growing $word | Garden & Co", get_post( $id )->post_title );
		$this->assertSame( "Growing $word", get_post_meta( $id, '_wp_attachment_image_alt', true ) );

		$ai = Generator::sideload_bytes( base64_decode( self::PNG ), 'a prompt about vegetables', $post ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$this->assertSame( "growing-$word-garden-co-1.png", basename( get_attached_file( $ai ) ) );
		$this->assertSame( "Growing $word | Garden & Co", get_post( $ai )->post_title );
	}

	/**
	 * Empty tags leave no separators, and other scripts keep their letters.
	 */
	public function test_edge_cases() {
		$this->set_settings(
			array(
				'image_filename_pattern' => '{title}-{custom_field:none}',
				'image_title_pattern'    => '{custom_field:none}',
			)
		);

		$this->assertSame( 'hello', Naming::filename( 'Hello' ) );
		$this->assertSame( 'как-вырастить-томаты', Naming::filename( 'Как вырастить томаты' ) );
		$this->assertSame( 'Hello', Naming::title( 'Hello' ) );
	}
}
