<?php

namespace ArtificialImageGenerator\Admin;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * The Bulk Generate page.
 *
 * @since 1.9.1
 * @package ArtificialImageGenerator\Admin
 */
class Bulk {

	/**
	 * Screen ID of the page.
	 *
	 * @var string
	 */
	const HOOK = 'image-generator_page_aimg-bulk';

	/**
	 * User meta with the Pro prompts a user dismissed.
	 *
	 * @var string
	 */
	const DISMISSED_META = 'aimg_dismissed_prompts';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
	}

	/**
	 * Add the page under the plugin menu.
	 *
	 * @return void
	 */
	public function add_page() {
		add_submenu_page(
			'image-generator',
			__( 'Bulk Generate', 'artificial-image-generator' ),
			__( 'Bulk Generate', 'artificial-image-generator' ),
			/** This filter is documented in includes/Bulk/RestController.php */
			apply_filters( 'aimg_bulk_capability', 'manage_options' ),
			'aimg-bulk',
			array( $this, 'render' )
		);
	}

	/**
	 * Enqueue the app on the page.
	 *
	 * @param string $hook Page hook.
	 *
	 * @return void
	 */
	public function enqueue_scripts( $hook ) {
		if ( self::HOOK !== $hook || ! file_exists( AIMG_ASSETS_PATH . 'js/bulk.asset.php' ) ) {
			return;
		}

		$asset = include AIMG_ASSETS_PATH . 'js/bulk.asset.php';

		wp_enqueue_script( 'aimg-bulk', AIMG_ASSETS_URL . 'js/bulk.js', array_merge( $asset['dependencies'], array( 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n', 'wp-dom-ready', 'wp-hooks' ) ), $asset['version'], true );
		wp_set_script_translations( 'aimg-bulk', 'artificial-image-generator', AIMG_PATH . 'languages' );
		wp_enqueue_style( 'aimg-bulk', AIMG_ASSETS_URL . 'css/bulk.css', array( 'wp-components' ), aimg_asset_version( 'css/bulk.css' ) );
		wp_enqueue_style( 'aimg-admin', AIMG_ASSETS_URL . 'css/admin.css', array(), aimg_asset_version( 'css/admin.css' ) );

		wp_add_inline_script(
			'aimg-bulk',
			'window.aimgBulk = ' . wp_json_encode(
				array(
					'settingsUrl' => admin_url( 'admin.php?page=aimg-settings' ),
					'proTeaser'   => ! defined( 'AIMG_PRO_VERSION' ) && ! in_array( 'bulk_schedule', (array) get_user_meta( get_current_user_id(), self::DISMISSED_META, true ), true ),
					'proUrl'      => Admin::pro_url( 'bulk-schedule' ),
				)
			) . ';',
			'before'
		);

		/**
		 * Fires after the Bulk Generate app is enqueued, to enqueue scripts that use its JS filter
		 * (`aimg.bulk.panels`). Make them depend on `aimg-bulk`.
		 *
		 * @since 1.9.3
		 */
		do_action( 'aimg_enqueue_bulk' );
	}

	/**
	 * Render the app root.
	 *
	 * @return void
	 */
	public function render() {
		?>
		<div class="wrap aimg-page">
			<div class="aimg-layout">
			<div id="aimg-bulk" class="aimg-layout__main">
				<h1><?php esc_html_e( 'Bulk Generate', 'artificial-image-generator' ); ?></h1>
				<div class="notice notice-info inline">
					<p><?php esc_html_e( 'Loading… If this message does not go away, make sure JavaScript is enabled and reload the page.', 'artificial-image-generator' ); ?></p>
				</div>
			</div>
			<?php Admin::sidebar(); ?>
			</div>
		</div>
		<?php
	}
}
