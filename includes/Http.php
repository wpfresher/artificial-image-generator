<?php

namespace ArtificialImageGenerator;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * Outbound requests to AI services and stock libraries, retried with backoff
 * when the service is busy (429) or briefly failing (500, 502, 503, 504).
 *
 * @since 2.0.0
 * @package ArtificialImageGenerator
 */
class Http {

	/**
	 * Status codes worth another try.
	 *
	 * @var int[]
	 */
	const RETRY_STATUS = array( 429, 500, 502, 503, 504 );

	/**
	 * Longest wait before a retry, in seconds. A longer Retry-After is not waited for.
	 *
	 * @var int
	 */
	const MAX_WAIT = 20;

	/**
	 * Send a request, retrying when the service is busy.
	 *
	 * @param string $method  GET or POST.
	 * @param string $url     URL.
	 * @param array  $args    wp_remote_request() arguments.
	 * @param string $service Service ID, for the filters.
	 *
	 * @return array|\WP_Error The last response. On a final 429 or 5xx its `retry_after` key holds the seconds the service asked for, or 0.
	 */
	public static function request( $method, $url, $args = array(), $service = '' ) {
		/**
		 * How many times to retry a busy or failing AI or stock request.
		 *
		 * @param int    $retries Retries. 0 turns retrying off.
		 * @param string $service Service ID.
		 * @param string $url     URL.
		 *
		 * @since 2.0.0
		 */
		$retries = max( 0, (int) apply_filters( 'aimg_http_retries', 2, $service, $url ) );
		$args    = array_merge( $args, array( 'method' => $method ) );
		$attempt = 0;

		while ( true ) {
			$response = wp_remote_request( $url, $args );

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$status      = (int) wp_remote_retrieve_response_code( $response );
			$retry_after = self::retry_after( wp_remote_retrieve_header( $response, 'retry-after' ) );

			if ( ! in_array( $status, self::RETRY_STATUS, true ) ) {
				return $response;
			}

			$response['retry_after'] = $retry_after;
			$wait                    = $retry_after ? $retry_after : min( self::MAX_WAIT, 2 ** $attempt );

			if ( $attempt >= $retries || $wait > self::MAX_WAIT ) {
				return $response;
			}

			/**
			 * Fires before a busy or failing request is retried.
			 *
			 * @param string $service Service ID.
			 * @param int    $status  HTTP status of the failed attempt.
			 * @param int    $wait    Seconds it waits.
			 * @param int    $attempt Retry number, from 1.
			 *
			 * @since 2.0.0
			 */
			do_action( 'aimg_http_retry', $service, $status, $wait, $attempt + 1 );

			self::sleep( $wait );
			++$attempt;
		}
	}

	/**
	 * Seconds asked for by a Retry-After header: a number or an HTTP date.
	 *
	 * @param string|array $header Header value.
	 *
	 * @return int 0 when there is none.
	 */
	public static function retry_after( $header ) {
		$header = trim( is_array( $header ) ? (string) reset( $header ) : (string) $header );

		if ( '' === $header ) {
			return 0;
		}

		if ( ctype_digit( $header ) ) {
			return (int) $header;
		}

		$time = strtotime( $header );

		return $time ? max( 0, $time - time() ) : 0;
	}

	/**
	 * Wait before a retry.
	 *
	 * @param int $seconds Seconds.
	 *
	 * @return void
	 */
	private static function sleep( $seconds ) {
		/**
		 * Short-circuit the wait before a retry, e.g. in tests.
		 *
		 * @param bool $skip    Skip the wait.
		 * @param int  $seconds Seconds.
		 *
		 * @since 2.0.0
		 */
		if ( $seconds > 0 && ! apply_filters( 'aimg_http_skip_wait', false, $seconds ) ) {
			sleep( $seconds );
		}
	}
}
