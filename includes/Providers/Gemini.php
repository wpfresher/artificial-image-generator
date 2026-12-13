<?php

namespace ArtificialImageGenerator\Providers;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * Google Gemini image models (Nano Banana) through the Gemini API's Interactions endpoint.
 *
 * Each request returns one image, so several images mean several requests.
 *
 * @since 1.9.3
 * @package ArtificialImageGenerator
 */
class Gemini implements ProviderInterface {

	/**
	 * Aspect ratio for each size key.
	 *
	 * @var array
	 */
	const RATIOS = array(
		'square'    => '1:1',
		'landscape' => '3:2',
		'portrait'  => '2:3',
	);

	/**
	 * Output resolution for each quality key.
	 *
	 * @var array
	 */
	const IMAGE_SIZES = array(
		'auto'   => '1K',
		'low'    => '1K',
		'medium' => '2K',
		'high'   => '2K',
		'xhigh'  => '4K',
		'max'    => '4K',
	);

	/**
	 * API revision the request and response shapes follow.
	 *
	 * @var string
	 */
	const API_REVISION = '2026-05-20';

	/**
	 * Provider ID.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'gemini';
	}

	/**
	 * Human-readable name.
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Google Gemini', 'artificial-image-generator' );
	}

	/**
	 * Models, as ID => label. Only models without an announced shutdown date.
	 *
	 * @return array
	 */
	public function get_models() {
		return array(
			'gemini-nano-banana-3'        => __( 'Nano Banana 3 (recommended)', 'artificial-image-generator' ),
			'gemini-nano-banana-2.1'      => __( 'Nano Banana 2.1 (fast)', 'artificial-image-generator' ),
			'gemini-3.1-flash-lite-image' => __( 'Nano Banana 2 Lite (fastest, lowest cost)', 'artificial-image-generator' ),
			'gemini-3-pro-image'          => __( 'Nano Banana Pro (best text and detail)', 'artificial-image-generator' ),
		);
	}

	/**
	 * Default model.
	 *
	 * @return string
	 */
	public function get_default_model() {
		return 'gemini-nano-banana-3';
	}

	/**
	 * Most images per generation; each one is its own request.
	 *
	 * @param string $model Model ID.
	 *
	 * @return int
	 */
	public function get_max_images( $model ) {
		return 4;
	}

	/**
	 * Whether an API key is available.
	 *
	 * @return bool
	 */
	public function is_configured() {
		return '' !== $this->get_api_key();
	}

	/**
	 * API key, preferring the AIMG_GEMINI_KEY constant.
	 *
	 * @return string
	 */
	public function get_api_key() {
		if ( defined( 'AIMG_GEMINI_KEY' ) && AIMG_GEMINI_KEY ) {
			return (string) AIMG_GEMINI_KEY;
		}

		return (string) aimg_get_settings( 'gemini_key', '' );
	}

	/**
	 * Build the request body.
	 *
	 * @param string $prompt Prompt.
	 * @param array  $args   Generation arguments.
	 *
	 * @return array
	 */
	public function get_request_body( $prompt, $args ) {
		return array(
			'model'           => $args['model'],
			'input'           => $prompt,
			'response_format' => array(
				'type'         => 'image',
				'mime_type'    => 'image/png',
				'aspect_ratio' => isset( self::RATIOS[ $args['size'] ] ) ? self::RATIOS[ $args['size'] ] : self::RATIOS['square'],
				'image_size'   => isset( self::IMAGE_SIZES[ $args['quality'] ] ) ? self::IMAGE_SIZES[ $args['quality'] ] : self::IMAGE_SIZES['auto'],
			),
		);
	}

	/**
	 * Generate images.
	 *
	 * @param string $prompt Prompt.
	 * @param array  $args   Generation arguments.
	 *
	 * @return Result[]|\WP_Error
	 */
	public function generate( $prompt, $args = array() ) {
		$api_key = $this->get_api_key();

		if ( '' === $api_key ) {
			return new \WP_Error(
				'aimg_no_api_key',
				__( 'No Gemini API key configured. Please add your API key on the Image Generator settings page.', 'artificial-image-generator' ),
				array( 'status' => 400 )
			);
		}

		$args = wp_parse_args(
			$args,
			array(
				'model'   => (string) aimg_get_settings( 'gemini_model', '' ),
				'size'    => 'square',
				'quality' => 'auto',
				'n'       => 1,
			)
		);

		if ( ! isset( $this->get_models()[ $args['model'] ] ) ) {
			$args['model'] = $this->get_default_model();
		}

		/** This filter is documented in includes/Providers/OpenAI.php */
		$body = apply_filters( 'aimg_generate_request_body', $this->get_request_body( $prompt, $args ), $prompt );

		/**
		 * Filter the Gemini API endpoint.
		 *
		 * @param string $endpoint API endpoint URL.
		 * @param string $prompt   Prompt.
		 *
		 * @since 1.9.3
		 */
		$endpoint = apply_filters( 'aimg_gemini_endpoint', 'https://generativelanguage.googleapis.com/v1beta/interactions', $prompt );

		$request = array(
			/** This filter is documented in includes/Providers/OpenAI.php */
			'timeout' => (int) apply_filters( 'aimg_generate_timeout', 180, $args['model'], $args['quality'] ),
			'headers' => array(
				'x-goog-api-key' => $api_key,
				'Api-Revision'   => self::API_REVISION,
				'Content-Type'   => 'application/json',
			),
			'body'    => wp_json_encode( $body ),
		);

		$results = array();
		$count   = max( 1, min( (int) $args['n'], $this->get_max_images( $args['model'] ) ) );

		for ( $i = 0; $i < $count; $i++ ) {
			$result = $this->request( $endpoint, $request );

			if ( is_wp_error( $result ) ) {
				if ( empty( $results ) ) {
					return $result;
				}
				break;
			}

			$results[] = $result;
		}

		return $results;
	}

	/**
	 * Send one request and read the image from its response.
	 *
	 * @param string $endpoint Endpoint.
	 * @param array  $request  wp_remote_post() arguments.
	 *
	 * @return Result|\WP_Error
	 */
	private function request( $endpoint, $request ) {
		$response = \ArtificialImageGenerator\Http::request( 'POST', $endpoint, $request, $this->get_id() );

		if ( is_wp_error( $response ) ) {
			$message = $response->get_error_message();

			if ( false !== stripos( $message, 'timed out' ) || false !== stripos( $message, 'cURL error 28' ) ) {
				$message = __( 'The AI service did not respond in time. Please try again.', 'artificial-image-generator' );
			}

			return new \WP_Error( 'aimg_api_error', $message, array( 'status' => 504 ) );
		}

		$status  = (int) wp_remote_retrieve_response_code( $response );
		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $status >= 400 ) {
			$message = isset( $decoded['error']['message'] )
				? (string) $decoded['error']['message']
				: __( 'The image generation API returned an error.', 'artificial-image-generator' );

			return new \WP_Error(
				'aimg_api_error',
				$message,
				array(
					'status'      => 429 === $status ? 429 : 502,
					'retry_after' => isset( $response['retry_after'] ) ? (int) $response['retry_after'] : 0,
				)
			);
		}

		foreach ( isset( $decoded['steps'] ) && is_array( $decoded['steps'] ) ? $decoded['steps'] : array() as $step ) {
			if ( ! isset( $step['type'], $step['content'] ) || 'model_output' !== $step['type'] || ! is_array( $step['content'] ) ) {
				continue;
			}

			foreach ( $step['content'] as $block ) {
				if ( isset( $block['type'], $block['data'] ) && 'image' === $block['type'] ) {
					$data = (string) base64_decode( (string) $block['data'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Image payload returned by the API.

					if ( '' !== $data ) {
						return new Result( array( 'data' => $data ) );
					}
				}
			}
		}

		return new \WP_Error( 'aimg_no_image', __( 'No image returned by the API. The prompt may have been blocked by the service\'s safety filters.', 'artificial-image-generator' ), array( 'status' => 502 ) );
	}
}
