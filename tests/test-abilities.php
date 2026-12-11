<?php
/**
 * Abilities for AI agents.
 *
 * @package ArtificialImageGenerator
 */

/**
 * @covers \ArtificialImageGenerator\Abilities
 */
class Test_Abilities extends AIMG_TestCase {

	/**
	 * HTTP requests attempted during a test.
	 *
	 * @var string[]
	 */
	private $http = array();

	public function set_up() {
		parent::set_up();

		if ( ! function_exists( 'wp_get_ability' ) ) {
			$this->markTestSkipped( 'The Abilities API needs WordPress 6.9 or later.' );
		}

		$this->http = array();
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				$this->http[] = $url;
				return new WP_Error( 'blocked', 'blocked' );
			},
			1,
			3
		);
	}

	public function test_abilities_are_registered() {
		foreach ( array( 'list-templates', 'render-template', 'generate-featured-image' ) as $name ) {
			$this->assertInstanceOf( 'WP_Ability', wp_get_ability( 'image-generator/' . $name ), $name );
		}
	}

	public function test_list_templates_needs_upload_files() {
		$this->create_template();
		$ability = wp_get_ability( 'image-generator/list-templates' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertWPError( $ability->execute() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$templates = $ability->execute();
		$this->assertIsArray( $templates );
		$this->assertCount( 1, $templates );
	}

	public function test_render_template_adds_a_generated_image() {
		$template = $this->create_template();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$result = wp_get_ability( 'image-generator/render-template' )->execute(
			array(
				'template_id' => $template,
				'tags'        => array( 'title' => 'Hello agents' ),
			)
		);

		$this->assertIsArray( $result );
		$this->assertSame( $template, $result['template_id'] );
		$this->assertSame( '1', get_post_meta( $result['attachment_id'], '_aimg_generated', true ) );
		$this->assertSame( array(), $this->http, 'Rendering never calls out.' );
	}

	public function test_generate_featured_image_checks_the_post() {
		$this->create_template();
		$post    = self::factory()->post->create( array( 'post_title' => 'An agent asked' ) );
		$ability = wp_get_ability( 'image-generator/generate-featured-image' );

		$this->setExpectedIncorrectUsage( 'WP_Ability::execute' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
		$this->assertWPError( $ability->execute( array( 'post_id' => $post ) ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$result = $ability->execute( array( 'post_id' => $post ) );

		$this->assertSame( 'done', $result['status'] );
		$this->assertSame( get_post_thumbnail_id( $post ), $result['attachment_id'] );
	}
}
