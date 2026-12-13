<?php

namespace ArtificialImageGenerator\Admin;

use ArtificialImageGenerator\Log;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * REST routes of the generation log: `GET /log` and `DELETE /log`.
 *
 * @since 2.0.0
 * @package ArtificialImageGenerator\Admin
 */
class LogController {

	/**
	 * Register the routes.
	 *
	 * @param string $namespace_name REST namespace.
	 *
	 * @return void
	 */
	public function register_routes( $namespace_name ) {
		register_rest_route(
			$namespace_name,
			'/log',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => array(
						'status'   => array(
							'type'    => 'string',
							'enum'    => array( '', 'success', 'error' ),
							'default' => '',
						),
						'page'     => array(
							'type'    => 'integer',
							'minimum' => 1,
							'default' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 50,
						),
					),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'clear' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
			)
		);
	}

	/**
	 * Only administrators see the log.
	 *
	 * @return true|\WP_Error
	 */
	public function can_manage() {
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}

		return new \WP_Error( 'rest_forbidden', __( 'You do not have permission to see the generation log.', 'artificial-image-generator' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * Log entries, newest first.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response
	 */
	public function get( $request ) {
		return rest_ensure_response(
			Log::query(
				array(
					'status'   => (string) $request->get_param( 'status' ),
					'page'     => (int) $request->get_param( 'page' ),
					'per_page' => (int) $request->get_param( 'per_page' ),
				)
			)
		);
	}

	/**
	 * Empty the log.
	 *
	 * @return \WP_REST_Response
	 */
	public function clear() {
		Log::clear();

		return rest_ensure_response( Log::query() );
	}
}
