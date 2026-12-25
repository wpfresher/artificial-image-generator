<?php
/**
 * Converting, cropping, watermarking and restoring images.
 *
 * @package ArtificialImageGenerator
 */

use ArtificialImageGenerator\Optimise\Content;
use ArtificialImageGenerator\Optimise\Crop;
use ArtificialImageGenerator\Optimise\Editor;
use ArtificialImageGenerator\Optimise\RestController;
use ArtificialImageGenerator\Optimise\Watermark;
use ArtificialImageGenerator\Rendering\Images;

/**
 * Edits are drawn from the original, which is kept.
 *
 * @covers \ArtificialImageGenerator\Optimise\Editor
 * @covers \ArtificialImageGenerator\Optimise\Crop
 * @covers \ArtificialImageGenerator\Optimise\Content
 * @covers \ArtificialImageGenerator\Optimise\Watermark
 * @covers \ArtificialImageGenerator\Optimise\RestController
 */
class Test_Optimise extends AIMG_TestCase {

	/**
	 * Create a real image attachment: red on the left half, noisy blue on the right.
	 *
	 * @param string $name   File name; its extension decides the format.
	 * @param int    $width  Width.
	 * @param int    $height Height.
	 *
	 * @return int Attachment ID.
	 */
	private function create_image( $name = 'photo.png', $width = 800, $height = 400 ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$image = imagecreatetruecolor( $width, $height );
		imagefilledrectangle( $image, 0, 0, intdiv( $width, 2 ) - 1, $height, imagecolorallocate( $image, 220, 20, 20 ) );
		mt_srand( 7 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_seeding_mt_srand -- The same noise every time.

		for ( $x = intdiv( $width, 2 ); $x < $width; $x++ ) {
			for ( $y = 0; $y < $height; $y++ ) {
				imagesetpixel( $image, $x, $y, 0x0000B4 + mt_rand( 0, 60 ) + ( mt_rand( 0, 40 ) << 8 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_mt_rand
			}
		}

		$uploads = wp_upload_dir();
		$path    = trailingslashit( $uploads['path'] ) . wp_unique_filename( $uploads['path'], $name );

		if ( 'png' === pathinfo( $name, PATHINFO_EXTENSION ) ) {
			imagepng( $image, $path );
		} else {
			imagejpeg( $image, $path, 95 );
		}
		imagedestroy( $image );

		$id = self::factory()->attachment->create_object( $path, 0, array( 'post_mime_type' => wp_get_image_mime( $path ) ) );
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $path ) );

		return $id;
	}

	/**
	 * Color of a pixel as array( red, green, blue ).
	 *
	 * @param string $file Path.
	 * @param float  $x    Horizontal position, 0–1.
	 * @param float  $y    Vertical position, 0–1.
	 *
	 * @return int[]
	 */
	private function pixel( $file, $x, $y ) {
		$image = Images::load( $file );
		$rgb   = imagecolorsforindex( $image, imagecolorat( $image, (int) ( $x * ( imagesx( $image ) - 1 ) ), (int) ( $y * ( imagesy( $image ) - 1 ) ) ) );
		imagedestroy( $image );

		return array( $rgb['red'], $rgb['green'], $rgb['blue'] );
	}

	/**
	 * Converting keeps the original in place, and restoring brings back exactly what was there.
	 */
	public function test_convert_and_restore() {
		$id       = $this->create_image();
		$original = get_attached_file( $id );
		$hash     = md5_file( $original );
		$metadata = wp_get_attachment_metadata( $id );

		$this->assertTrue( Editor::apply( $id, array( 'format' => 'webp' ) ) );

		$edited = get_attached_file( $id );
		$this->assertSame( 'image/webp', get_post_mime_type( $id ) );
		$this->assertSame( 'image/webp', wp_get_image_mime( $edited ) );
		$this->assertLessThan( filesize( $original ), filesize( $edited ) );
		$this->assertSame( $hash, md5_file( $original ) );
		$this->assertStringEndsWith( '.webp', wp_get_attachment_metadata( $id )['sizes']['thumbnail']['file'] );
		$this->assertFalse( path_is_absolute( get_post_meta( $id, '_wp_attached_file', true ) ) );

		foreach ( $metadata['sizes'] as $size ) {
			$this->assertFileExists( path_join( dirname( $original ), $size['file'] ) );
		}

		$this->assertTrue( Editor::restore( $id ) );
		$this->assertSame( $original, get_attached_file( $id ) );
		$this->assertSame( 'image/png', get_post_mime_type( $id ) );
		$this->assertEquals( $metadata, wp_get_attachment_metadata( $id ) );
		$this->assertFileDoesNotExist( $edited );
		$this->assertFalse( Editor::is_edited( $id ) );
		$this->assertWPError( Editor::restore( $id ) );
	}

	/**
	 * A conversion that would not make the file smaller changes nothing and is not offered again.
	 */
	public function test_larger_file_is_not_used() {
		$id = $this->create_png_attachment( 'tiny.png' );
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, get_attached_file( $id ) ) );
		$file = get_attached_file( $id );

		$args = array(
			'task'     => 'convert',
			'scope'    => 'all',
			'format'   => 'webp',
			'quality'  => 82,
			'after'    => 0,
			'per_page' => 50,
		);
		$this->assertContains( $id, RestController::pending( $args )['ids'] );

		$result = Editor::apply(
			$id,
			array(
				'format'  => 'jpeg',
				'quality' => 100,
			)
		);
		$this->assertWPError( $result );
		$this->assertSame( 'aimg_not_smaller', $result->get_error_code() );
		$this->assertSame( $file, get_attached_file( $id ) );
		$this->assertFalse( Editor::is_edited( $id ) );

		update_post_meta( $id, Editor::SKIPPED, 'webp:82' );
		$this->assertNotContains( $id, RestController::pending( $args )['ids'] );
		$this->assertContains( $id, RestController::pending( array( 'quality' => 60 ) + $args )['ids'] );
	}

	/**
	 * A crop and a width are applied to the original, not to the last result.
	 */
	public function test_crop_and_resize_start_from_the_original() {
		$id   = $this->create_image();
		$left = array(
			'x' => 0,
			'y' => 0,
			'w' => 0.5,
			'h' => 1,
		);

		$this->assertTrue(
			Editor::apply(
				$id,
				array(
					'crop'  => $left,
					'width' => 200,
				)
			)
		);
		$metadata = wp_get_attachment_metadata( $id );
		$this->assertSame( array( 200, 200 ), array( $metadata['width'], $metadata['height'] ) );
		$this->assertGreaterThan( 200, $this->pixel( get_attached_file( $id ), 0.95, 0.5 )[0] );
		$first = get_attached_file( $id );

		$this->assertTrue(
			Editor::apply(
				$id,
				array(
					'crop'  => array( 'x' => 0.5 ) + $left,
					'width' => 0,
				)
			)
		);
		$metadata = wp_get_attachment_metadata( $id );
		$this->assertSame( array( 400, 400 ), array( $metadata['width'], $metadata['height'] ) );
		$this->assertLessThan( 60, $this->pixel( get_attached_file( $id ), 0.05, 0.5 )[0] );
		$this->assertFileDoesNotExist( $first );

		// Taking the last edit away is a restore.
		$this->assertTrue( Editor::apply( $id, array( 'crop' => null ) ) );
		$this->assertFalse( Editor::is_edited( $id ) );
		$this->assertSame( 800, wp_get_attachment_metadata( $id )['width'] );
	}

	/**
	 * Images are never made larger.
	 */
	public function test_width_never_enlarges() {
		$id = $this->create_image();

		$this->assertTrue(
			Editor::apply(
				$id,
				array(
					'width'  => 5000,
					'format' => 'webp',
				)
			)
		);
		$this->assertSame( 800, wp_get_attachment_metadata( $id )['width'] );
	}

	/**
	 * Cropped sizes are cut around the focal point, also when another plugin makes them again.
	 */
	public function test_focal_point_decides_cropped_sizes() {
		$id     = $this->create_image();
		$folder = dirname( get_attached_file( $id ) );
		$bytes  = md5_file( get_attached_file( $id ) );

		$this->assertTrue(
			Editor::apply(
				$id,
				array(
					'focal' => array(
						'x' => 0.1,
						'y' => 0.5,
					),
				)
			)
		);

		// The image itself is an exact copy.
		$this->assertSame( $bytes, md5_file( get_attached_file( $id ) ) );

		$thumb = path_join( $folder, wp_get_attachment_metadata( $id )['sizes']['thumbnail']['file'] );
		$this->assertSame( array( 150, 150 ), array_slice( getimagesize( $thumb ), 0, 2 ) );
		$this->assertGreaterThan( 200, $this->pixel( $thumb, 0.95, 0.5 )[0] );

		$again = path_join( $folder, wp_generate_attachment_metadata( $id, get_attached_file( $id ) )['sizes']['thumbnail']['file'] );
		$this->assertGreaterThan( 200, $this->pixel( $again, 0.95, 0.5 )[0] );

		// Another image is not affected.
		$other = $this->create_image( 'other.png' );
		$thumb = path_join( $folder, wp_get_attachment_metadata( $other )['sizes']['thumbnail']['file'] );
		$this->assertLessThan( 60, $this->pixel( $thumb, 0.95, 0.5 )[0] );
	}

	/**
	 * The focal point is a point of the original; a crop moves it.
	 */
	public function test_focal_point_follows_the_crop() {
		$id = $this->create_image();
		Editor::apply(
			$id,
			array(
				'focal' => array(
					'x' => 0.75,
					'y' => 0.5,
				),
				'crop'  => array(
					'x' => 0.5,
					'y' => 0,
					'w' => 0.5,
					'h' => 1,
				),
			)
		);

		$this->assertEqualsWithDelta( 0.5, Crop::focal( $id )['x'], 0.01 );
	}

	/**
	 * A watermark is drawn once, and images with an older one are found again.
	 */
	public function test_watermark() {
		$id = $this->create_image();

		$result = Editor::apply( $id, array( 'watermark' => true ) );
		$this->assertWPError( $result );
		$this->assertSame( 'aimg_no_watermark', $result->get_error_code() );

		$settings = array(
			'watermark_type'     => 'text',
			'watermark_text'     => 'AIMG',
			'watermark_position' => 'left-center',
			'watermark_size'     => 40,
			'watermark_opacity'  => 100,
		);
		$this->set_settings( $settings );
		$before = md5_file( get_attached_file( $id ) );

		$this->assertTrue( Editor::apply( $id, array( 'watermark' => true ) ) );
		$first = md5_file( get_attached_file( $id ) );
		$this->assertNotSame( $before, $first );

		// Nothing is drawn away from the mark.
		$this->assertSame( array( 220, 20, 20 ), $this->pixel( get_attached_file( $id ), 0.02, 0.02 ) );

		$this->assertTrue( Editor::apply( $id, array( 'watermark' => true ) ) );
		$this->assertSame( $first, md5_file( get_attached_file( $id ) ), 'The mark is drawn on the original, not on top of the last one.' );

		$args = array(
			'task'     => 'watermark',
			'scope'    => 'all',
			'format'   => '',
			'quality'  => 82,
			'after'    => 0,
			'per_page' => 50,
		);
		$this->assertNotContains( $id, RestController::pending( $args )['ids'] );

		$this->set_settings( array( 'watermark_text' => 'New' ) + $settings );
		$this->assertContains( $id, RestController::pending( $args )['ids'] );
	}

	/**
	 * A logo keeps its transparency, and the logo itself is never offered for a watermark.
	 */
	public function test_logo_watermark() {
		$logo  = $this->create_image( 'logo.png', 100, 100 );
		$photo = $this->create_image( 'under-logo.jpg' );
		$this->set_settings(
			array(
				'watermark_type'     => 'logo',
				'watermark_logo'     => $logo,
				'watermark_position' => 'center-center',
				'watermark_opacity'  => 100,
				'watermark_size'     => 20,
			)
		);

		$this->assertTrue( Watermark::is_ready() );
		$this->assertTrue( Editor::apply( $photo, array( 'watermark' => true ) ) );
		$this->assertGreaterThan( 180, $this->pixel( get_attached_file( $photo ), 0.45, 0.5 )[0] );
		$this->assertNotContains(
			$logo,
			RestController::pending(
				array(
					'task'     => 'watermark',
					'scope'    => 'all',
					'format'   => '',
					'quality'  => 82,
					'after'    => 0,
					'per_page' => 100,
				)
			)['ids']
		);
	}

	/**
	 * Animated images are refused; GD would keep the first frame only.
	 */
	public function test_animated_png_is_refused() {
		$id    = $this->create_png_attachment( 'moving.png' );
		$file  = get_attached_file( $id );
		$bytes = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$chunk = 'acTL' . pack( 'NN', 2, 0 );
		file_put_contents( $file, substr( $bytes, 0, 33 ) . pack( 'N', 8 ) . $chunk . pack( 'N', crc32( $chunk ) ) . substr( $bytes, 33 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions

		$result = Editor::apply( $id, array( 'format' => 'webp' ) );
		$this->assertWPError( $result );
		$this->assertSame( 'aimg_animated', $result->get_error_code() );
	}

	/**
	 * Posts that link to the original show the edited file, without being changed.
	 */
	public function test_content_shows_the_edited_file() {
		$id     = $this->create_image();
		$url    = wp_get_attachment_url( $id );
		$medium = wp_get_attachment_image_url( $id, 'medium' );
		$html   = '<a href="' . $url . '"><img class="wp-image-' . $id . '" src="' . $medium . '" width="300" height="150" alt=""></a><img src="' . $url . '" alt="">';

		$this->assertSame( $html, Content::replace( $html ) );

		Editor::apply(
			$id,
			array(
				'format' => 'webp',
				'crop'   => array(
					'x' => 0,
					'y' => 0,
					'w' => 0.5,
					'h' => 1,
				),
			)
		);

		$new = Content::replace( $html );
		$this->assertStringContainsString( 'src="' . wp_get_attachment_image_url( $id, 'medium' ) . '"', $new );
		$this->assertStringContainsString( 'href="' . wp_get_attachment_url( $id ) . '"', $new );
		$this->assertStringContainsString( 'width="300" height="300"', $new );
		// Without the wp-image class there is no telling which image it is.
		$this->assertStringContainsString( '<img src="' . $url . '" alt="">', $new );

		$this->assertStringContainsString( 'srcset=', apply_filters( 'the_content', $html ) );
	}

	/**
	 * An edited file a post links to stays when the image changes again, and goes with the attachment.
	 */
	public function test_linked_files_are_kept_until_the_attachment_is_deleted() {
		$id       = $this->create_image( 'linked-picture.png' );
		$original = get_attached_file( $id );
		Editor::apply( $id, array( 'format' => 'webp' ) );
		$webp  = get_attached_file( $id );
		$sizes = wp_list_pluck( wp_get_attachment_metadata( $id )['sizes'], 'file' );
		$html  = '<img class="wp-image-' . $id . '" src="' . wp_get_attachment_url( $id ) . '" alt="">';
		self::factory()->post->create( array( 'post_content' => $html ) );

		$this->assertTrue( Editor::restore( $id ) );
		$this->assertFileExists( $webp );
		$this->assertStringContainsString( wp_basename( $original ), Content::replace( $html ) );

		Editor::apply( $id, array( 'width' => 300 ) );
		$small = get_attached_file( $id );

		wp_delete_attachment( $id, true );
		$this->assertFileDoesNotExist( $original );
		$this->assertFileDoesNotExist( $webp );
		$this->assertFileDoesNotExist( $small );

		foreach ( $sizes as $size ) {
			$this->assertFileDoesNotExist( path_join( dirname( $original ), $size ) );
			$this->assertFileDoesNotExist( path_join( dirname( $original ), str_replace( '.webp', '.png', $size ) ) );
		}
	}

	/**
	 * When something else replaces the file, that file is the new original.
	 */
	public function test_file_replaced_by_something_else() {
		$id = $this->create_image();
		Editor::apply( $id, array( 'format' => 'webp' ) );
		$other = $this->create_image( 'replacement.jpg', 640, 480 );

		update_attached_file( $id, get_attached_file( $other ) );
		wp_update_attachment_metadata( $id, wp_get_attachment_metadata( $other ) );
		wp_update_post(
			array(
				'ID'             => $id,
				'post_mime_type' => 'image/jpeg',
			)
		);

		$this->assertFalse( Editor::is_edited( $id ) );
		$this->assertTrue( Editor::apply( $id, array( 'width' => 320 ) ) );
		$this->assertSame( 240, wp_get_attachment_metadata( $id )['height'] );
		$this->assertTrue( Editor::restore( $id ) );
		$this->assertSame( 640, wp_get_attachment_metadata( $id )['width'] );
	}

	/**
	 * The routes check who is asking, and change, show and restore an image.
	 */
	public function test_rest_routes() {
		$id    = $this->create_image();
		$route = '/aimg/v1/optimise/' . $id;

		$response = $this->rest( 'POST', $route, array( 'format' => 'webp' ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $response->get_data()['edited'] );
		$this->assertSame( 'WEBP', $response->get_data()['format'] );
		$this->assertSame( 'png', $response->get_data()['original']['format'] );
		$this->assertGreaterThan( $response->get_data()['bytes'], $response->get_data()['original']['bytes'] );

		$list = $this->rest(
			'GET',
			'/aimg/v1/optimise',
			array(
				'task'  => 'restore',
				'scope' => 'all',
			)
		)->get_data();
		$this->assertContains( $id, $list['ids'] );

		$this->assertFalse( $this->rest( 'DELETE', $route )->get_data()['edited'] );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertSame( 403, $this->rest( 'POST', $route, array( 'format' => 'webp' ) )->get_status() );
		$this->assertSame( 403, $this->rest( 'GET', '/aimg/v1/optimise', array( 'task' => 'convert' ) )->get_status() );
	}

	/**
	 * Settings are kept inside their limits.
	 */
	public function test_settings_are_sanitized() {
		$clean = ArtificialImageGenerator\Admin\Settings::sanitize_settings(
			array(
				'optimise_format'    => 'gif',
				'optimise_quality'   => 500,
				'watermark_type'     => 'logo',
				'watermark_logo'     => 999999,
				'watermark_position' => 'nowhere',
				'watermark_opacity'  => 0,
				'watermark_color'    => '#FFF',
			)
		);

		$this->assertSame( 'webp', $clean['optimise_format'] );
		$this->assertSame( 100, $clean['optimise_quality'] );
		$this->assertSame( 0, $clean['watermark_logo'] );
		$this->assertSame( 'bottom-right', $clean['watermark_position'] );
		$this->assertSame( 5, $clean['watermark_opacity'] );
		$this->assertSame( '#ffffff', $clean['watermark_color'] );
	}
}
