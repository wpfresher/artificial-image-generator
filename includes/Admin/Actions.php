<?php

namespace ArtificialImageGenerator\Admin;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * Template export, a download the template list links to. The other list
 * actions go through the REST API.
 *
 * @since 1.0.0
 * @since 2.0.0 Only export.
 * @package ArtificialImageGenerator/Admin
 */
class Actions {

	/**
	 * Actions constructor.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		add_action( 'admin_post_aimg_export_template', array( __CLASS__, 'export' ) );
	}

	/**
	 * URL that downloads a template as JSON, not HTML-escaped.
	 *
	 * @param int $template_id Template ID.
	 *
	 * @since 2.0.0
	 * @return string
	 */
	public static function export_url( $template_id ) {
		return add_query_arg(
			array(
				'action'   => 'aimg_export_template',
				'template' => (int) $template_id,
				'_wpnonce' => wp_create_nonce( 'aimg_export_template_' . (int) $template_id ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Download a template as JSON.
	 *
	 * @since 2.0.0
	 * @return void
	 */
	public static function export() {
		$template_id = isset( $_GET['template'] ) ? absint( $_GET['template'] ) : 0;

		check_admin_referer( 'aimg_export_template_' . $template_id );

		if ( ! current_user_can( \ArtificialImageGenerator\Templates\RestController::capability() ) || ! aimg_get_template( $template_id ) ) {
			wp_die( esc_html__( 'You do not have permission to export this template.', 'artificial-image-generator' ), 403 );
		}

		$data = \ArtificialImageGenerator\Templates\Repository::export( $template_id );
		$name = sanitize_file_name( ( '' !== $data['title'] ? sanitize_title( $data['title'] ) : 'template' ) . '.json' );

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		echo wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		exit;
	}
}
