<?php
/**
 * Starters, duplicate, export and template list actions (M3.3).
 *
 * @package ArtificialImageGenerator
 */

use ArtificialImageGenerator\Rendering\GdRenderer;
use ArtificialImageGenerator\Templates\Repository;
use ArtificialImageGenerator\Templates\Starters;

/**
 * @covers \ArtificialImageGenerator\Templates\Starters
 * @covers \ArtificialImageGenerator\Templates\Repository
 */
class Test_Template_Library extends AIMG_TestCase {

	public function test_every_starter_renders() {
		$starters = Starters::all();

		$this->assertCount( 10, $starters );

		foreach ( $starters as $id => $starter ) {
			$this->assertNotEmpty( $starter[0], $id );
			$this->assertNotEmpty( $starter[1]['layers'], $id );

			$image = GdRenderer::render( $starter[1], array( 'title' => 'A starter title that wraps onto more than one line' ) );
			$this->assertNotFalse( $image, $id );
			$this->assertSame( 1200, imagesx( $image ), $id );
		}
	}

	public function test_duplicating_a_1_x_template_creates_a_studio_copy() {
		$template = $this->create_template(
			array(
				'bg_colors'        => '#123456',
				'overlay_position' => 'top-left',
			)
		);

		$copy = Repository::duplicate( $template );

		$this->assertIsInt( $copy );
		$this->assertSame( 'draft', get_post_status( $copy ) );
		$this->assertSame( 'Test template (copy)', get_the_title( $copy ) );
		$this->assertTrue( Repository::has_document( $copy ) );
		$this->assertSame( Repository::get_document( $template ), Repository::get_document( $copy ) );
		$this->assertNotEmpty( get_post_meta( $copy, '_aimg_preview_image_url', true ) );
	}

	public function test_duplicating_a_studio_template_copies_the_document() {
		$template = $this->create_template();
		Repository::save_document( $template, Starters::all()['magazine'][1] );

		$response = $this->rest( 'POST', '/aimg/v1/templates/' . $template . '/duplicate' );

		$this->assertSame( 201, $response->get_status() );
		$this->assertTrue( $response->get_data()['hasDocument'] );
		$this->assertSame( Repository::get_document( $template ), $response->get_data()['document'] );
	}

	public function test_export_is_portable() {
		$template = $this->create_template();
		$export   = Repository::export( $template );

		$this->assertSame( 2, $export['aimgTemplate'] );
		$this->assertSame( 'Test template', $export['title'] );
		$this->assertSame( 'background', $export['document']['layers'][0]['type'] );
	}

	public function test_imported_documents_are_sanitized() {
		$data = $this->rest(
			'POST',
			'/aimg/v1/templates/sanitize',
			array(
				'document' => array(
					'layers' => array(
						array( 'type' => '<script>' ),
						array( 'type' => 'text' ),
					),
				),
			)
		)->get_data();

		$this->assertSame( array( 'text' ), wp_list_pluck( $data['document']['layers'], 'type' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 403, $this->rest( 'POST', '/aimg/v1/templates/sanitize', array( 'document' => array() ) )->get_status() );
	}

	public function test_library_lists_drafts_and_the_default() {
		$template = $this->create_template();
		$draft    = $this->create_template();
		wp_update_post(
			array(
				'ID'          => $draft,
				'post_status' => 'draft',
			)
		);

		$data = $this->rest( 'GET', '/aimg/v1/templates/library' )->get_data();

		$this->assertEqualsCanonicalizing( array( $template, $draft ), wp_list_pluck( $data['items'], 'id' ) );
		$this->assertTrue( $data['canSetDefault'] );
		$this->assertStringContainsString( 'action=aimg_export_template', $data['items'][0]['exportUrl'] );
	}

	public function test_default_template_is_set_and_cleared() {
		$template = $this->create_template();
		$draft    = $this->create_template();
		wp_update_post(
			array(
				'ID'          => $draft,
				'post_status' => 'draft',
			)
		);

		$this->assertSame( 200, $this->rest( 'POST', '/aimg/v1/templates/' . $template . '/default' )->get_status() );
		$this->assertSame( $template, (int) aimg_get_settings( 'default_template_id' ) );

		$this->assertSame( 400, $this->rest( 'POST', '/aimg/v1/templates/' . $draft . '/default' )->get_status() );

		$this->rest( 'DELETE', '/aimg/v1/templates/' . $template . '/default' );
		$this->assertSame( 0, (int) aimg_get_settings( 'default_template_id' ) );
	}

	public function test_list_actions_need_permission() {
		$template = $this->create_template();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->assertSame( 403, $this->rest( 'GET', '/aimg/v1/templates/library' )->get_status() );
		$this->assertSame( 403, $this->rest( 'POST', '/aimg/v1/templates/' . $template . '/default' )->get_status() );
		$this->assertSame( 403, $this->rest( 'DELETE', '/aimg/v1/templates/' . $template )->get_status() );
		$this->assertNotNull( get_post( $template ) );
	}
}
