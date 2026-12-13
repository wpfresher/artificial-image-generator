<?php
/**
 * Retries and the generation log.
 *
 * @package ArtificialImageGenerator
 */

use ArtificialImageGenerator\Http;
use ArtificialImageGenerator\Log;

/**
 * @covers \ArtificialImageGenerator\Http
 * @covers \ArtificialImageGenerator\Log
 */
class Test_AIMG_Http_And_Log extends WP_UnitTestCase {

	/**
	 * Responses returned in order by the HTTP stub.
	 *
	 * @var array[]
	 */
	private $responses = array();

	/**
	 * Requests seen by the HTTP stub.
	 *
	 * @var int
	 */
	private $requests = 0;

	public function set_up() {
		parent::set_up();
		add_filter( 'aimg_http_skip_wait', '__return_true' );
		add_filter( 'pre_http_request', array( $this, 'stub' ), 10, 3 );
		Log::clear();
	}

	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'stub' ), 10 );
		remove_filter( 'aimg_http_skip_wait', '__return_true' );
		parent::tear_down();
	}

	public function stub() {
		++$this->requests;

		return array_shift( $this->responses );
	}

	private function response( $code, $headers = array() ) {
		return array(
			'headers'  => $headers,
			'body'     => '{}',
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	public function test_busy_requests_are_retried_until_they_succeed() {
		$this->responses = array( $this->response( 503 ), $this->response( 429 ), $this->response( 200 ) );

		$response = Http::request( 'GET', 'https://example.com/' );

		$this->assertSame( 200, wp_remote_retrieve_response_code( $response ) );
		$this->assertSame( 3, $this->requests );
	}

	public function test_retries_stop_after_the_limit() {
		$this->responses = array( $this->response( 500 ), $this->response( 500 ), $this->response( 500 ), $this->response( 200 ) );

		$response = Http::request( 'GET', 'https://example.com/' );

		$this->assertSame( 500, wp_remote_retrieve_response_code( $response ) );
		$this->assertSame( 3, $this->requests );
	}

	public function test_a_long_retry_after_is_not_waited_for() {
		$this->responses = array( $this->response( 429, array( 'retry-after' => '600' ) ), $this->response( 200 ) );

		$response = Http::request( 'GET', 'https://example.com/' );

		$this->assertSame( 429, wp_remote_retrieve_response_code( $response ) );
		$this->assertSame( 600, $response['retry_after'] );
		$this->assertSame( 1, $this->requests );
	}

	public function test_client_errors_are_not_retried() {
		$this->responses = array( $this->response( 401 ), $this->response( 200 ) );

		$this->assertSame( 401, wp_remote_retrieve_response_code( Http::request( 'GET', 'https://example.com/' ) ) );
		$this->assertSame( 1, $this->requests );
	}

	public function test_retry_after_reads_seconds_and_dates() {
		$this->assertSame( 5, Http::retry_after( '5' ) );
		$this->assertSame( 0, Http::retry_after( '' ) );
		$this->assertGreaterThan( 0, Http::retry_after( gmdate( 'D, d M Y H:i:s', time() + 60 ) . ' GMT' ) );
	}

	public function test_log_keeps_the_newest_entries() {
		add_filter(
			'aimg_log_keep',
			function () {
				return 3;
			}
		);

		for ( $i = 1; $i <= 5; $i++ ) {
			Log::add_error( new WP_Error( 'aimg_test_' . $i, 'Failed ' . $i ), array( 'source' => 'template' ) );
		}

		$log = Log::query();

		$this->assertSame( 3, $log['total'] );
		$this->assertSame( 'aimg_test_5', $log['items'][0]['code'] );
		$this->assertSame( 'error', $log['items'][0]['status'] );
		$this->assertSame(
			1,
			Log::query( array( 'per_page' => 1 ) )['items'][0]['id'] - Log::query(
				array(
					'per_page' => 1,
					'page'     => 2,
				)
			)['items'][0]['id']
		);
	}

	public function test_generated_images_are_logged() {
		$post  = self::factory()->post->create();
		$image = self::factory()->attachment->create_object( 'logged.png', $post, array( 'post_mime_type' => 'image/png' ) );

		ArtificialImageGenerator\Generator::mark_generated(
			$image,
			array(
				'source'      => 'template',
				'template_id' => 7,
			)
		);

		$item = Log::query()['items'][0];
		$this->assertSame( 'success', $item['status'] );
		$this->assertSame( $post, $item['post']['id'] );
		$this->assertSame( 7, $item['template_id'] );
	}

	public function test_only_admins_read_the_log() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 403, rest_do_request( new WP_REST_Request( 'GET', '/aimg/v1/log' ) )->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( 200, rest_do_request( new WP_REST_Request( 'GET', '/aimg/v1/log' ) )->get_status() );
	}
}
