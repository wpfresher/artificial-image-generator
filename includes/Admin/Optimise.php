<?php

namespace ArtificialImageGenerator\Admin;

use ArtificialImageGenerator\Optimise\Editor;
use ArtificialImageGenerator\Optimise\Watermark;
use ArtificialImageGenerator\Templates\Schema;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * The Optimize Images page, and the "Edit image" button in the Media Library.
 *
 * @since 2.2.0
 * @package ArtificialImageGenerator\Admin
 */
class Optimise {

	/**
	 * Screen ID of the page.
	 *
	 * @var string
	 */
	const HOOK = 'image-generator_page_aimg-optimise';

	/**
	 * Constructor.
	 *
	 * @since 2.2.0
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_filter( 'attachment_fields_to_edit', array( $this, 'edit_field' ), 12, 2 );
		add_action( 'wp_enqueue_media', array( $this, 'enqueue_editor' ) );
	}

	/**
	 * Add the page under the plugin menu.
	 *
	 * @since 2.2.0
	 * @return void
	 */
	public function add_page() {
		add_submenu_page(
			'image-generator',
			__( 'Optimize Images', 'artificial-image-generator' ),
			__( 'Optimize Images', 'artificial-image-generator' ),
			'manage_options',
			'aimg-optimise',
			array( $this, 'render' )
		);
	}

	/**
	 * Enqueue the app on the page, and the editor on an attachment's edit screen.
	 *
	 * @param string $hook Page hook.
	 *
	 * @since 2.2.0
	 * @return void
	 */
	public function enqueue_scripts( $hook ) {
		$screen = get_current_screen();

		if ( $screen && 'attachment' === $screen->id ) {
			$this->enqueue_editor();
		}

		if ( self::HOOK !== $hook || ! file_exists( AIMG_ASSETS_PATH . 'js/optimise.asset.php' ) ) {
			return;
		}

		$asset = include AIMG_ASSETS_PATH . 'js/optimise.asset.php';

		wp_enqueue_script( 'aimg-optimise', AIMG_ASSETS_URL . 'js/optimise.js', array_merge( $asset['dependencies'], array( 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n', 'wp-url', 'wp-dom-ready', 'wp-hooks' ) ), $asset['version'], true );
		wp_set_script_translations( 'aimg-optimise', 'artificial-image-generator', AIMG_PATH . 'languages' );
		wp_enqueue_style( 'aimg-optimise', AIMG_ASSETS_URL . 'css/optimise.css', array( 'wp-components' ), aimg_asset_version( 'css/optimise.css' ) );

		wp_add_inline_script(
			'aimg-optimise',
			'window.aimgOptimise = ' . wp_json_encode(
				array(
					'formats'        => array_intersect_key( Schema::output_formats(), array_flip( array( 'webp', 'avif' ) ) ),
					'format'         => aimg_get_settings( 'optimise_format', 'webp' ),
					'quality'        => Editor::quality(),
					'watermarkReady' => Watermark::is_ready(),
					'settingsUrl'    => admin_url( 'admin.php?page=aimg-settings&tab=optimise' ),
				)
			) . ';',
			'before'
		);

		/**
		 * Fires after the Optimize Images app is enqueued, to enqueue scripts that use its JS filter
		 * (`aimg.optimise.panels`). Make them depend on `aimg-optimise`.
		 *
		 * @since 2.2.0
		 */
		do_action( 'aimg_enqueue_optimise' );
	}

	/**
	 * Render the app root.
	 *
	 * @since 2.2.0
	 * @return void
	 */
	public function render() {
		?>
		<div class="wrap aimg-page">
			<div class="aimg-layout">
			<div id="aimg-optimise" class="aimg-layout__main">
				<h1><?php esc_html_e( 'Optimize Images', 'artificial-image-generator' ); ?></h1>
				<div class="notice notice-info inline">
					<p><?php esc_html_e( 'Loading… If this message does not go away, make sure JavaScript is enabled and reload the page.', 'artificial-image-generator' ); ?></p>
				</div>
			</div>
			<?php Admin::sidebar(); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Add the edit button to an image's details.
	 *
	 * @param array    $fields Fields.
	 * @param \WP_Post $post   Attachment.
	 *
	 * @since 2.2.0
	 * @return array
	 */
	public function edit_field( $fields, $post ) {
		if ( ! isset( Editor::types()[ $post->post_mime_type ] ) || ! current_user_can( 'upload_files' ) || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $fields;
		}

		$fields['aimg_edit'] = array(
			'label' => __( 'Optimize', 'artificial-image-generator' ),
			'input' => 'html',
			'html'  => sprintf(
				'<button type="button" class="button button-small aimg-edit-button" data-id="%1$d">%2$s</button>%3$s',
				$post->ID,
				esc_html__( 'Crop, convert or watermark', 'artificial-image-generator' ),
				Editor::is_edited( $post->ID ) ? ' <span class="aimg-badge">' . esc_html__( 'Edited, original kept', 'artificial-image-generator' ) . '</span>' : ''
			),
		);

		return $fields;
	}

	/**
	 * Load the editor wherever the media window opens.
	 *
	 * @since 2.2.0
	 * @return void
	 */
	public function enqueue_editor() {
		if ( ! current_user_can( 'upload_files' ) ) {
			return;
		}

		wp_enqueue_script( 'aimg-image-editor', AIMG_ASSETS_URL . 'js/image-editor.js', array( 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n', 'wp-hooks' ), aimg_asset_version( 'js/image-editor.js' ), true );
		wp_set_script_translations( 'aimg-image-editor', 'artificial-image-generator', AIMG_PATH . 'languages' );
		wp_enqueue_style( 'aimg-image-editor', AIMG_ASSETS_URL . 'css/image-editor.css', array( 'wp-components' ), aimg_asset_version( 'css/image-editor.css' ) );

		/**
		 * Fires after the image editor is enqueued, e.g. to add tools with the JS filter
		 * `aimg.editor.tools` from a script that depends on `aimg-image-editor`.
		 *
		 * @since 2.2.0
		 */
		do_action( 'aimg_enqueue_image_editor' );
	}
}
