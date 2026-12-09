<?php
/**
 * Google Gemini provider.
 *
 * @package ArtificialImageGenerator
 */

use ArtificialImageGenerator\Admin\Settings;
use ArtificialImageGenerator\Generator;
use ArtificialImageGenerator\Providers\Gemini;
use ArtificialImageGenerator\Providers\Registry;

/**
 * @covers \ArtificialImageGenerator\Providers\Gemini
 */
class Test_Gemini extends AIMG_TestCase {

	/**
	 * Requests sent to the Gemini API.
	 *
	 * @var array
	 */
	private $requests = array();

	/**
	 * Tear down each test.
	 */
	public function tear_down() {
		Registry::reset();
		parent::tear_down();
	}

	/**
	 * Answer Gemini requests with an image, an error or a text-only reply.
	 *
	 * @param int    $status HTTP status.
	 * @param string $reply  'image' or 'text'.
	 */
	private function stub_gemini( $status = 200, $reply = 'image' ) {
		$this->requests = array();

		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( $status, $reply ) {
				if ( false === strpos( $url, 'generativelanguage.googleapis.com' ) ) {
					return $pre;
				}

				$this->requests[] = $args;

				$content = 'image' === $reply
					? array(
						array(
							'type' => 'text',
							'text' => 'Here you go.',
						),
						array(
							'type'      => 'image',
							'mime_type' => 'image/png',
							'data'      => self::PNG,
						),
					)
					: array(
						array(
							'type' => 'text',
							'text' => 'I cannot draw that.',
						),
					);

				$data = 200 === $status
					? array(
						'id'    => 'int-1',
						'steps' => array(
							array( 'type' => 'user_input' ),
							array(
								'type'    => 'model_output',
								'content' => $content,
							),
						),
					)
					: array( 'error' => array( 'message' => 'API key not valid. Please pass a valid API key.' ) );

				return array(
					'headers'  => array(),
					'body'     => wp_json_encode( $data ),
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

	public function test_gemini_is_registered_next_to_openai() {
		$this->assertSame( array( 'openai', 'gemini' ), array_keys( Registry::all() ) );
		$this->assertSame( array( 'openai', 'gemini' ), array_keys( Settings::get_providers() ) );
	}

	public function test_openai_stays_the_default_provider() {
		$this->assertSame( 'openai', Registry::get()->get_id() );
		$this->assertSame( 'openai', Settings::values()['ai_provider'] );
	}

	public function test_request_maps_shape_and_quality() {
		$body = ( new Gemini() )->get_request_body(
			'a cat',
			array(
				'model'   => 'gemini-nano-banana-3',
				'size'    => 'landscape',
				'quality' => 'high',
				'n'       => 1,
			)
		);

		$this->assertSame(
			array(
				'model'           => 'gemini-nano-banana-3',
				'input'           => 'a cat',
				'response_format' => array(
					'type'         => 'image',
					'mime_type'    => 'image/png',
					'aspect_ratio' => '3:2',
					'image_size'   => '2K',
				),
			),
			$body
		);
	}

	public function test_generates_one_request_per_image_and_imports_them() {
		$this->set_settings(
			array(
				'ai_provider'  => 'gemini',
				'gemini_key'   => 'AIza-test',
				'gemini_model' => 'gemini-3-pro-image',
			)
		);
		$this->stub_gemini();

		$ids = Generator::generate_ai( 'a cat', array( 'n' => 2 ) );

		$this->assertCount( 2, $ids );
		$this->assertCount( 2, $this->requests );
		$this->assertSame( 'AIza-test', $this->requests[0]['headers']['x-goog-api-key'] );
		$this->assertSame( 'gemini-3-pro-image', json_decode( $this->requests[0]['body'], true )['model'] );

		$data = get_post_meta( $ids[0], '_aimg_generated_data', true );
		$this->assertSame( 'gemini', $data['provider'] );
		$this->assertSame( 'gemini-3-pro-image', $data['model'] );
	}

	public function test_unknown_or_retired_models_fall_back_to_the_default() {
		$this->set_settings(
			array(
				'ai_provider'  => 'gemini',
				'gemini_key'   => 'AIza-test',
				'gemini_model' => 'imagen-4.0-generate-001',
			)
		);
		$this->stub_gemini();

		Generator::generate_ai( 'a cat' );

		$this->assertSame( 'gemini-nano-banana-3', json_decode( $this->requests[0]['body'], true )['model'] );
	}

	public function test_api_errors_are_passed_on() {
		$this->set_settings( array( 'gemini_key' => 'AIza-bad' ) );
		$this->stub_gemini( 400 );

		$result = ( new Gemini() )->generate( 'a cat' );

		$this->assertWPError( $result );
		$this->assertSame( 'API key not valid. Please pass a valid API key.', $result->get_error_message() );
	}

	public function test_a_reply_without_an_image_is_an_error() {
		$this->set_settings( array( 'gemini_key' => 'AIza-test' ) );
		$this->stub_gemini( 200, 'text' );

		$result = ( new Gemini() )->generate( 'a cat' );

		$this->assertWPError( $result );
		$this->assertSame( 'aimg_no_image', $result->get_error_code() );
	}

	public function test_no_key_means_not_configured() {
		$this->assertFalse( ( new Gemini() )->is_configured() );
		$this->assertWPError( ( new Gemini() )->generate( 'a cat' ) );
	}

	public function test_settings_keep_the_saved_key_and_validate_choices() {
		$this->set_settings( array( 'gemini_key' => 'AIza-saved' ) );

		$clean = Settings::sanitize_settings(
			array(
				'ai_provider'     => 'gemini',
				'gemini_model'    => 'not-a-model',
				'gemini_key'      => '',
				'gemini_key_form' => '1',
			)
		);

		$this->assertSame( 'gemini', $clean['ai_provider'] );
		$this->assertSame( 'gemini-nano-banana-3', $clean['gemini_model'] );
		$this->assertSame( 'AIza-saved', $clean['gemini_key'] );

		$this->assertSame( 'openai', Settings::sanitize_settings( array( 'ai_provider' => 'nope' ) )['ai_provider'] );
	}

	public function test_secret_is_never_sent_to_the_browser() {
		$this->set_settings( array( 'gemini_key' => 'AIza-secret-1234' ) );

		$this->assertSame( '', Settings::values()['gemini_key'] );
		$this->assertSame( '••••••••1234', Settings::secrets()['gemini_key']['masked'] );
	}
}
