<?php
/**
 * Social sharing images.
 *
 * @package ArtificialImageGenerator
 */

use ArtificialImageGenerator\Compat\Seo;
use ArtificialImageGenerator\Social;

/**
 * Making, refreshing and printing social images.
 *
 * @covers \ArtificialImageGenerator\Social
 * @covers \ArtificialImageGenerator\Compat\Seo
 */
class Test_Social extends AIMG_TestCase {

	/**
	 * Template ID.
	 *
	 * @var int
	 */
	private $template;

	/**
	 * Turn social images on.
	 */
	public function set_up() {
		parent::set_up();

		$this->template = $this->create_template();
		$this->set_settings(
			array(
				'is_post_thumbnail' => 'no',
				'social_images'     => 'yes',
				'social_template'   => $this->template,
			)
		);
		new Social();
	}

	/**
	 * Remove the files.
	 */
	public function tear_down() {
		foreach ( (array) glob( wp_upload_dir()['basedir'] . '/' . Social::FOLDER . '/*.jpg' ) as $file ) {
			unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		}

		parent::tear_down();
	}

	/**
	 * Path of a post's image.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return string
	 */
	private function file( $post_id ) {
		return wp_upload_dir()['basedir'] . '/' . get_post_meta( $post_id, Social::META, true )['file'];
	}

	/**
	 * Publishing makes a 1200×630 JPEG; an update replaces it; deleting the post removes it.
	 */
	public function test_life_cycle() {
		$post = self::factory()->post->create( array( 'post_title' => 'First' ) );
		$file = $this->file( $post );
		$size = getimagesize( $file );

		$this->assertSame( array( 1200, 630, 'image/jpeg' ), array( $size[0], $size[1], $size['mime'] ) );
		$this->assertStringEndsWith( basename( $file ), Social::get( $post )['url'] );

		wp_update_post(
			array(
				'ID'         => $post,
				'post_title' => 'Second',
			)
		);
		$this->assertNotSame( $file, $this->file( $post ) );
		$this->assertFileDoesNotExist( $file );

		$file = $this->file( $post );
		wp_delete_post( $post, true );
		$this->assertFileDoesNotExist( $file );
	}

	/**
	 * Drafts, protected posts and turned-off settings get none.
	 */
	public function test_posts_without_an_image() {
		$draft  = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$secret = self::factory()->post->create( array( 'post_password' => 'x' ) );

		$this->assertFalse( Social::get( $draft ) );
		$this->assertFalse( Social::get( $secret ) );
		$this->assertSame( '', get_post_meta( $draft, Social::META, true ) );

		$post = self::factory()->post->create();
		$this->set_settings( array( 'social_images' => 'no' ) );
		$this->assertFalse( Social::get( $post ) );
	}

	/**
	 * An older post is queued on its first view, and again when the template changes.
	 */
	public function test_older_posts_are_made_in_the_background() {
		$post = self::factory()->post->create();
		Social::delete( $post );

		$this->assertFalse( Social::get( $post ) );
		$this->assertNotFalse( wp_next_scheduled( Social::HOOK, array( $post ) ) );

		do_action( Social::HOOK, $post );
		wp_clear_scheduled_hook( Social::HOOK, array( $post ) );
		$url = Social::get( $post )['url'];
		$this->assertFalse( wp_next_scheduled( Social::HOOK, array( $post ) ) );

		$document                         = \ArtificialImageGenerator\Templates\Repository::get_document( $this->template );
		$document['canvas']['background'] = '#ff0000';
		\ArtificialImageGenerator\Templates\Repository::save_document( $this->template, $document );

		$this->assertSame( $url, Social::get( $post )['url'] );
		$this->assertNotFalse( wp_next_scheduled( Social::HOOK, array( $post ) ) );
	}

	/**
	 * A portrait design is kept whole; one close to the shape fills the canvas.
	 */
	public function test_fit() {
		$portrait = imagecreatetruecolor( 400, 800 );
		imagefilledrectangle( $portrait, 0, 0, 399, 799, imagecolorallocate( $portrait, 0, 0, 255 ) );
		imagefilledrectangle( $portrait, 0, 0, 399, 20, imagecolorallocate( $portrait, 255, 0, 0 ) );

		$fitted = Social::fit( $portrait );
		$this->assertSame( array( 1200, 630 ), array( imagesx( $fitted ), imagesy( $fitted ) ) );
		$top = imagecolorsforindex( $fitted, imagecolorat( $fitted, 600, 3 ) );
		$this->assertGreaterThan( 200, $top['red'], 'The top edge of the design is still there.' );
	}

	/**
	 * Without an SEO plugin, the tags are printed on single posts only.
	 */
	public function test_own_tags() {
		$post = self::factory()->post->create( array( 'post_title' => 'A "quoted" title' ) );

		$this->go_to( get_permalink( $post ) );
		ob_start();
		Seo::print_tags();
		$html = ob_get_clean();

		$this->assertStringContainsString( '<meta property="og:image" content="' . esc_url( Social::get( $post )['url'] ) . '" />', $html );
		$this->assertStringContainsString( 'A &quot;quoted&quot; title', $html );
		$this->assertStringContainsString( 'summary_large_image', $html );

		$this->go_to( home_url( '/' ) );
		ob_start();
		Seo::print_tags();
		$this->assertSame( '', ob_get_clean() );

		$this->go_to( get_permalink( $post ) );
		add_filter( 'aimg_social_tags_handled', '__return_true' );
		ob_start();
		Seo::print_tags();
		$this->assertSame( '', ob_get_clean() );
	}

	/**
	 * Rank Math counts only once it prints sharing tags, which it does not do before its setup.
	 */
	public function test_rank_math_before_setup() {
		$this->assertFalse( Seo::has_seo_plugin() );

		add_action( 'rank_math/opengraph/facebook', '__return_null' );
		$this->assertTrue( Seo::has_seo_plugin() );
	}

	/**
	 * SEO plugins get the image, unless the post has one chosen by hand.
	 */
	public function test_seo_plugins() {
		$post = self::factory()->post->create();
		$url  = Social::get( $post )['url'];
		$this->go_to( get_permalink( $post ) );

		$presentation = (object) array(
			'model'             => (object) array(
				'open_graph_image_source' => 'featured-image',
				'twitter_image_source'    => 'featured-image',
			),
			'open_graph_images' => array(),
			'twitter_image'     => '',
		);
		$this->assertSame( $url, Seo::yoast( clone $presentation )->open_graph_images[0]['url'] );

		$presentation->model->open_graph_image_source = 'set-by-user';
		$this->assertSame( array(), Seo::yoast( $presentation )->open_graph_images );

		$own = array( 'url' => 'https://example.org/own.jpg' );
		$this->assertSame( $url, Seo::rank_math_facebook( $own )['url'] );
		$this->assertSame( $url, Seo::rank_math_twitter( $own )['url'] );
		update_post_meta( $post, 'rank_math_facebook_image_id', 5 );
		$this->assertSame( $own, Seo::rank_math_facebook( $own ) );

		$this->assertSame( $url, Seo::aioseo_facebook( array( 'og:type' => 'article' ) )['og:image'] );
		$this->assertSame( array(), Seo::aioseo_twitter( array() ) );

		$this->assertStringContainsString( $url, Seo::seopress_facebook( '' ) );
		update_post_meta( $post, '_seopress_social_fb_img', 'https://example.org/own.jpg' );
		$this->assertSame( 'own', Seo::seopress_facebook( 'own' ) );
		$this->assertSame( 'own', Seo::seopress_twitter( 'own' ) );
	}
}
