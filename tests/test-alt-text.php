<?php
/**
 * AI alt text.
 *
 * @package ArtificialImageGenerator
 */

use ArtificialImageGenerator\AltText;

/**
 * Alt text generation, its limits and its REST routes.
 *
 * @covers \ArtificialImageGenerator\AltText
 * @covers \ArtificialImageGenerator\Providers\TextClient
 */
class Test_Alt_Text extends AIMG_TestCase {

	/**
	 * Requests sent to the AI services.
	 *
	 * @var array
	 */
	private $requests = array();

	/**
	 * Answer text requests.
	 *
	 * @param string $text   Answer.
	 * @param int    $status HTTP status.
	 */
	private function stub_text( $text, $status = 200 ) {
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( $text, $status ) {
				$this->requests[] = array(
					'url'     => $url,
					'headers' => $args['headers'],
					'body'    => json_decode( $args['body'], true ),
				);

				if ( 200 !== $status ) {
					$body = array( 'error' => array( 'message' => 'Bad request' ) );
				} elseif ( false !== strpos( $url, 'openai' ) ) {
					$body = array(
						'output' => array(
							array(
								'type'    => 'message',
								'content' => array(
									array(
										'type' => 'output_text',
										'text' => $text,
									),
								),
							),
						),
					);
				} else {
					$body = array(
						'steps' => array(
							array(
								'type'    => 'thought',
								'content' => array(
									array(
										'type' => 'text',
										'text' => 'Thinking.',
									),
								),
							),
							array(
								'type'    => 'model_output',
								'content' => array(
									array(
										'type' => 'text',
										'text' => $text,
									),
								),
							),
						),
					);
				}

				return array(
					'headers'  => array(),
					'body'     => wp_json_encode( $body ),
					'response' => array(
						'code'    => $status,
						'message' => '',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			},
			10,
			3
		);
	}

	/**
	 * OpenAI gets the image and the title of the page it is on.
	 */
	public function test_openai_writes_alt_text() {
		$this->set_settings( array( 'api_key' => 'sk-test' ) );
		$this->stub_text( '"A red  balloon over a lake"' );

		$post = self::factory()->post->create( array( 'post_title' => 'Ballooning' ) );
		$id   = $this->create_png_attachment();
		wp_update_post(
			array(
				'ID'          => $id,
				'post_parent' => $post,
			)
		);

		$this->assertSame( 'A red balloon over a lake', AltText::generate( $id ) );
		$this->assertSame( 'A red balloon over a lake', get_post_meta( $id, AltText::META, true ) );

		$parts = $this->requests[0]['body']['input'][0]['content'];
		$this->assertSame( 'https://api.openai.com/v1/responses', $this->requests[0]['url'] );
		$this->assertStringContainsString( 'Ballooning', $parts[0]['text'] );
		$this->assertSame( 'data:image/png;base64,' . self::PNG, $parts[1]['image_url'] );
	}

	/**
	 * With only a Gemini key, Gemini is asked, and its thoughts are left out.
	 */
	public function test_gemini_writes_alt_text() {
		$this->set_settings( array( 'gemini_key' => 'g-test' ) );
		$this->stub_text( 'A cat' );

		$id = $this->create_png_attachment();

		$this->assertSame( 'A cat', AltText::generate( $id ) );
		$this->assertStringContainsString( 'generativelanguage.googleapis.com', $this->requests[0]['url'] );
		$this->assertSame( 'g-test', $this->requests[0]['headers']['x-goog-api-key'] );
		$this->assertSame( self::PNG, $this->requests[0]['body']['input'][1]['data'] );
	}

	/**
	 * Existing alt text is kept, without a request, unless Replace is chosen.
	 */
	public function test_existing_alt_text_is_kept() {
		$this->set_settings( array( 'api_key' => 'sk-test' ) );
		$this->stub_text( 'New' );

		$id = $this->create_png_attachment();
		update_post_meta( $id, AltText::META, 'Mine' );

		$this->assertSame( 'aimg_alt_exists', AltText::generate( $id )->get_error_code() );
		$this->assertSame( 'Mine', get_post_meta( $id, AltText::META, true ) );
		$this->assertCount( 0, $this->requests );

		$this->assertSame( 'New', AltText::generate( $id, true ) );
	}

	/**
	 * Alt text written by a person while the service answers is kept.
	 */
	public function test_alt_text_written_meanwhile_is_kept() {
		$this->set_settings( array( 'api_key' => 'sk-test' ) );
		$this->stub_text( 'New' );
		$id = $this->create_png_attachment();

		add_filter(
			'aimg_alt_text',
			function ( $alt ) use ( $id ) {
				update_post_meta( $id, AltText::META, 'Mine' );
				return $alt;
			}
		);

		$this->assertWPError( AltText::generate( $id ) );
		$this->assertSame( 'Mine', get_post_meta( $id, AltText::META, true ) );
	}

	/**
	 * Requests count towards the hourly limit.
	 */
	public function test_hourly_limit() {
		$this->set_settings(
			array(
				'api_key'         => 'sk-test',
				'ai_hourly_limit' => 1,
			)
		);
		$this->stub_text( 'Text' );

		$this->assertSame( 'Text', AltText::generate( $this->create_png_attachment() ) );
		$this->assertSame( 'aimg_rate_limited', AltText::generate( $this->create_png_attachment() )->get_error_code() );
		$this->assertCount( 1, $this->requests );
	}

	/**
	 * No key, a file that is not an image and a service error each say so and save nothing.
	 */
	public function test_errors() {
		$id = $this->create_png_attachment();
		$this->assertSame( 'aimg_no_text_key', AltText::generate( $id )->get_error_code() );

		$this->set_settings( array( 'api_key' => 'sk-test' ) );
		$this->stub_text( '', 400 );

		$pdf = self::factory()->attachment->create( array( 'post_mime_type' => 'application/pdf' ) );
		$this->assertSame( 'aimg_alt_not_image', AltText::generate( $pdf )->get_error_code() );

		$this->assertSame( 'Bad request', AltText::generate( $id )->get_error_message() );
		$this->assertFalse( AltText::has_alt( $id ) );
	}

	/**
	 * A far too long answer is cut at a word.
	 */
	public function test_long_answers_are_cut() {
		$this->set_settings( array( 'api_key' => 'sk-test' ) );
		$this->stub_text( str_repeat( 'wordy ', 60 ) );

		$alt = AltText::generate( $this->create_png_attachment() );

		$this->assertLessThanOrEqual( AltText::MAX_LENGTH + 1, mb_strlen( $alt ) );
		$this->assertStringEndsWith( 'wordy…', $alt );
	}

	/**
	 * Only images without alt text are listed, in pages by ID.
	 */
	public function test_missing_list() {
		$first  = $this->create_png_attachment();
		$filled = $this->create_png_attachment();
		$empty  = $this->create_png_attachment();
		self::factory()->attachment->create( array( 'post_mime_type' => 'application/pdf' ) );
		update_post_meta( $filled, AltText::META, 'Text' );
		update_post_meta( $empty, AltText::META, '' );

		$this->assertSame( array( $first, $empty ), AltText::missing()['ids'] );
		$this->assertSame( 2, AltText::missing( 0, 1 )['total'] );
		$this->assertSame( array( $empty ), AltText::missing( $first )['ids'] );
	}

	/**
	 * REST: authors may only write alt text for images they can edit.
	 */
	public function test_rest_permissions() {
		$this->set_settings( array( 'api_key' => 'sk-test' ) );
		$this->stub_text( 'Text' );
		$id = $this->create_png_attachment();
		wp_update_post(
			array(
				'ID'          => $id,
				'post_author' => $this->admin_id,
			)
		);

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertSame( 403, $this->rest( 'POST', "/aimg/v1/alt-text/$id" )->get_status() );

		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->rest( 'GET', '/aimg/v1/alt-text' )->get_status() );

		wp_set_current_user( $this->admin_id );
		$response = $this->rest( 'POST', "/aimg/v1/alt-text/$id" );
		$this->assertSame( 'Text', $response->get_data()['alt'] );
		$this->assertSame( 409, $this->rest( 'POST', "/aimg/v1/alt-text/$id" )->get_status() );
		$this->assertTrue( $this->rest( 'GET', '/aimg/v1/alt-text' )->get_data()['ready'] );
	}

	/**
	 * The Media Library grid can show images without alt text.
	 */
	public function test_media_library_filter() {
		$library = ( new ReflectionClass( \ArtificialImageGenerator\Admin\MediaLibrary::class ) )->newInstanceWithoutConstructor();

		$_REQUEST['query'] = array( 'aimg_generated' => 'no_alt' );
		$args              = $library->filter_grid_query( array( 'post_type' => 'attachment' ) );
		$this->assertSame( AltText::missing_meta_query(), $args['meta_query'] );

		$_REQUEST['query'] = array( 'aimg_generated' => '1' );
		$args              = $library->filter_grid_query( array( 'post_type' => 'attachment' ) );
		$this->assertSame( '_aimg_generated', $args['meta_key'] );
		unset( $_REQUEST['query'] );
	}
}
