<?php

namespace ArtificialImageGenerator\Providers;

use ArtificialImageGenerator\Http;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * Short text answers from OpenAI or Gemini, optionally about an image.
 *
 * Used for alt text; add-ons can use it for other small text jobs.
 *
 * @since 2.1.0
 * @package ArtificialImageGenerator\Providers
 */
class TextClient {

	/**
	 * Text model of each service. Both must be free of a shutdown date on the deprecation pages.
	 *
	 * @var array
	 */
	const MODELS = array(
		'openai' => 'gpt-6-luna',
		'gemini' => 'gemini-3.8-flash',
	);

	/**
	 * Service to use: the chosen AI service when it can write text, else the first one with a key.
	 *
	 * @since 2.1.0
	 * @return string `openai`, `gemini` or ''.
	 */
	public static function service() {
		$chosen = (string) aimg_get_settings( 'ai_provider', 'openai' );

		foreach ( array_unique( array_merge( array( $chosen ), array_keys( self::MODELS ) ) ) as $id ) {
			if ( isset( self::MODELS[ $id ] ) && '' !== self::key( $id ) ) {
				return $id;
			}
		}

		return '';
	}

	/**
	 * API key of a service.
	 *
	 * @param string $service Service ID.
	 *
	 * @return string
	 */
	private static function key( $service ) {
		$provider = 'gemini' === $service ? new Gemini() : new OpenAI();

		return $provider->get_api_key();
	}

	/**
	 * Ask for a short text.
	 *
	 * @param string $instructions What to do.
	 * @param string $input        Text to work on.
	 * @param array  $image        Optional. `data` (bytes) and `mime` of an image to look at.
	 *
	 * @since 2.1.0
	 * @return string|\WP_Error Plain text on one line.
	 */
	public static function ask( $instructions, $input, $image = array() ) {
		$service = self::service();

		if ( '' === $service ) {
			return new \WP_Error( 'aimg_no_text_key', __( 'Add an OpenAI or Gemini API key under Image Generator → Settings → AI Service first.', 'artificial-image-generator' ), array( 'status' => 400 ) );
		}

		$encoded = ! empty( $image['data'] ) ? base64_encode( $image['data'] ) : ''; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Image payload for the API.
		$mime    = isset( $image['mime'] ) ? (string) $image['mime'] : 'image/jpeg';

		if ( 'gemini' === $service ) {
			$url     = 'https://generativelanguage.googleapis.com/v1beta/interactions';
			$headers = array(
				'x-goog-api-key' => self::key( $service ),
				'Api-Revision'   => Gemini::API_REVISION,
			);
			$parts   = array(
				array(
					'type' => 'text',
					'text' => $input,
				),
			);

			if ( '' !== $encoded ) {
				$parts[] = array(
					'type'      => 'image',
					'data'      => $encoded,
					'mime_type' => $mime,
				);
			}

			$body = array(
				'model'              => self::MODELS['gemini'],
				'system_instruction' => $instructions,
				'input'              => $parts,
				'generation_config'  => array( 'thinking_level' => 'low' ),
				'store'              => false,
			);
		} else {
			$url     = 'https://api.openai.com/v1/responses';
			$headers = array( 'Authorization' => 'Bearer ' . self::key( $service ) );
			$parts   = array(
				array(
					'type' => 'input_text',
					'text' => $input,
				),
			);

			if ( '' !== $encoded ) {
				$parts[] = array(
					'type'      => 'input_image',
					'image_url' => 'data:' . $mime . ';base64,' . $encoded,
					'detail'    => 'low',
				);
			}

			$body = array(
				'model'             => self::MODELS['openai'],
				'reasoning'         => array( 'effort' => 'none' ),
				'max_output_tokens' => 400,
				'instructions'      => $instructions,
				'input'             => array(
					array(
						'role'    => 'user',
						'content' => $parts,
					),
				),
				'store'             => false,
			);
		}

		/**
		 * Filter the request for a short AI text, such as alt text.
		 *
		 * @param array  $body    Request body.
		 * @param string $service `openai` or `gemini`.
		 *
		 * @since 2.1.0
		 */
		$body = apply_filters( 'aimg_text_request', $body, $service );

		$response = Http::request(
			'POST',
			$url,
			array(
				'timeout' => 60,
				'headers' => array_merge( $headers, array( 'Content-Type' => 'application/json' ) ),
				'body'    => wp_json_encode( $body ),
			),
			$service
		);

		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'aimg_api_error', $response->get_error_message(), array( 'status' => 504 ) );
		}

		$status  = (int) wp_remote_retrieve_response_code( $response );
		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $status >= 400 ) {
			return new \WP_Error(
				'aimg_api_error',
				isset( $decoded['error']['message'] ) ? (string) $decoded['error']['message'] : __( 'The AI service returned an error.', 'artificial-image-generator' ),
				array(
					'status'      => 429 === $status ? 429 : 502,
					'retry_after' => isset( $response['retry_after'] ) ? (int) $response['retry_after'] : 0,
				)
			);
		}

		$text = self::output( is_array( $decoded ) ? $decoded : array(), $service );

		return '' !== $text ? $text : new \WP_Error( 'aimg_no_text', __( 'The AI service returned no text. The image may have been blocked by its safety filters.', 'artificial-image-generator' ), array( 'status' => 502 ) );
	}

	/**
	 * Text of a response.
	 *
	 * @param array  $decoded Decoded response.
	 * @param string $service Service ID.
	 *
	 * @return string
	 */
	private static function output( $decoded, $service ) {
		$steps = 'gemini' === $service ? 'steps' : 'output';
		$type  = 'gemini' === $service ? 'text' : 'output_text';
		$text  = '';

		foreach ( isset( $decoded[ $steps ] ) && is_array( $decoded[ $steps ] ) ? $decoded[ $steps ] : array() as $step ) {
			if ( 'gemini' === $service && ( ! isset( $step['type'] ) || 'model_output' !== $step['type'] ) ) {
				continue;
			}

			foreach ( isset( $step['content'] ) && is_array( $step['content'] ) ? $step['content'] : array() as $part ) {
				if ( isset( $part['type'], $part['text'] ) && $type === $part['type'] ) {
					$text .= $part['text'];
				}
			}
		}

		return trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $text ) ) );
	}
}
