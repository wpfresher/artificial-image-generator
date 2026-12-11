<?php

namespace ArtificialImageGenerator\Admin;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * Class Editor.
 *
 * Wires up the block editor integration: enqueues the editor script/style and
 * exposes the data the JS needs (REST endpoints, nonce, settings link, and
 * whether an API key is configured).
 *
 * @since 1.0.0
 * @package ArtificialImageGenerator\Admin
 */
class Editor {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Enqueue block editor assets.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function enqueue_assets() {
		wp_enqueue_style(
			'aimg-editor',
			AIMG_URL . 'assets/css/block-editor.css',
			array( 'wp-components' ),
			aimg_asset_version( 'css/block-editor.css' )
		);

		wp_enqueue_script(
			'aimg-editor',
			AIMG_URL . 'assets/js/block-editor.js',
			array(
				'wp-blocks',
				'wp-element',
				'wp-components',
				'wp-hooks',
				'wp-api-fetch',
				'wp-i18n',
				'wp-compose',
				'wp-block-editor',
				'wp-plugins',
				'wp-edit-post',
				'wp-data',
				'wp-html-entities',
			),
			aimg_asset_version( 'js/block-editor.js' ),
			true
		);

		// Make the script translatable.
		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( 'aimg-editor', 'artificial-image-generator' );
		}

		wp_localize_script( 'aimg-editor', 'aimgData', aimg_get_js_data() );

		/**
		 * Fires after the image modal script is enqueued, e.g. to add modal tabs
		 * with the JS filter `aimgModal.tabs` from a script that depends on wp-hooks.
		 *
		 * @param string $handle Handle of the modal script.
		 *
		 * @since 1.8.0
		 */
		do_action( 'aimg_enqueue_modal', 'aimg-editor' );
	}
}
