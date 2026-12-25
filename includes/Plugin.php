<?php

namespace ArtificialImageGenerator;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * The main plugin class.
 *
 * @since 1.0.0
 * @package ArtificialImageGenerator
 */
class Plugin {

	/**
	 * Plugin file path.
	 *
	 * @var string
	 * @since 1.0.0
	 */
	protected $file;

	/**
	 * Plugin version.
	 *
	 * @var string
	 * @since 1.0.0
	 */
	protected $version = '1.0.0';

	/**
	 * The single instance of the class.
	 *
	 * @var self
	 * @since 1.0.0
	 */
	public static $instance;

	/**
	 * Gets the single instance of the class.
	 * This method is used to create a new instance of the class.
	 *
	 * @param string $file The plugin file path.
	 * @param string $version The plugin version.
	 *
	 * @since 1.0.0
	 * @return static
	 */
	final public static function create( $file, $version = '1.0.0' ) {
		if ( null === self::$instance ) {
			self::$instance = new static( $file, $version );
		}

		return self::$instance;
	}

	/**
	 * Constructor.
	 *
	 * @param string $file The plugin file path.
	 * @param string $version The plugin version.
	 *
	 * @since 1.0.0
	 */
	protected function __construct( $file, $version ) {
		$this->file    = $file;
		$this->version = $version;
		$this->define_constants();
		$this->includes();
		$this->init_hooks();
	}

	/**
	 * Define plugin constants.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	protected function define_constants() {
		// Define the plugin version.
		if ( ! defined( 'AIMG_VERSION' ) ) {
			define( 'AIMG_VERSION', $this->version );
		}

		// Define the plugin file.
		if ( ! defined( 'AIMG_FILE' ) ) {
			define( 'AIMG_FILE', $this->file );
		}

		// Define the plugin path.
		if ( ! defined( 'AIMG_PATH' ) ) {
			define( 'AIMG_PATH', plugin_dir_path( AIMG_FILE ) );
		}

		// Define the plugin URL.
		if ( ! defined( 'AIMG_URL' ) ) {
			define( 'AIMG_URL', plugin_dir_url( AIMG_FILE ) );
		}

		// Define the plugin assets path.
		if ( ! defined( 'AIMG_ASSETS_PATH' ) ) {
			define( 'AIMG_ASSETS_PATH', AIMG_PATH . 'assets/' );
		}

		// Define the plugin assets URL.
		if ( ! defined( 'AIMG_ASSETS_URL' ) ) {
			define( 'AIMG_ASSETS_URL', AIMG_URL . 'assets/' );
		}

		// Version of the integration API in includes/Api.php. Raised only when
		// that contract changes; other plugins check this, not AIMG_VERSION.
		if ( ! defined( 'AIMG_API_VERSION' ) ) {
			define( 'AIMG_API_VERSION', Api::VERSION );
		}

		// Fallback title font size, in points, for templates saved without one.
		if ( ! defined( 'AIMG_DEFAULT_FONT_SIZE' ) ) {
			define( 'AIMG_DEFAULT_FONT_SIZE', 40 );
		}
	}

	/**
	 * Include the required files.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	protected function includes() {
		require_once __DIR__ . '/functions.php';
	}

	/**
	 * Initialize the plugin hooks.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	protected function init_hooks() {
		register_activation_hook( AIMG_FILE, array( $this, 'activate' ) );
		register_deactivation_hook( AIMG_FILE, array( $this, 'deactivate' ) );
		add_action( 'admin_notices', array( $this, 'display_flash_notices' ), 12 );
		add_action( 'init', array( $this, 'init' ), 0 );
		add_action( 'before_woocommerce_init', array( $this, 'declare_woocommerce_compatibility' ) );
	}

	/**
	 * Declare WooCommerce compatibility. The plugin never reads orders or the cart.
	 *
	 * @since 1.9.1
	 * @return void
	 */
	public function declare_woocommerce_compatibility() {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', AIMG_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', AIMG_FILE, true );
		}
	}

	/**
	 * Activate the plugin.
	 * This method is called when the plugin is activated.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function activate(): void {
		$fresh = false === get_option( 'aimg_version' );
		Templates\Installer::activated( $fresh );
		Admin\Setup::activated( $fresh );
		update_option( 'aimg_version', AIMG_VERSION );

		// Flash rewrite rules.
		flush_rewrite_rules();
	}

	/**
	 * Plugin deactivation
	 * This method is called when the plugin is deactivated.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function deactivate(): void {
		flush_rewrite_rules();
	}

	/**
	 * Add a flash notice.
	 *
	 * @param string  $notice Notice message.
	 * @param string  $type This can be "info", "warning", "error" or "success", "success" as default.
	 * @param boolean $dismissible Whether the notice is-dismissible or not.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function flash_notice( $notice = '', $type = 'success', $dismissible = true ) {
		$key              = $this->flash_notices_key();
		$notices          = get_transient( $key );
		$notices          = is_array( $notices ) ? $notices : array();
		$dismissible_text = ( $dismissible ) ? 'is-dismissible' : '';

		// Add new notice.
		$notices[] = array(
			'notice'      => wp_kses_post( $notice ),
			'type'        => sanitize_key( $type ),
			'dismissible' => $dismissible_text,
		);

		set_transient( $key, $notices, HOUR_IN_SECONDS );
	}

	/**
	 * Transient key holding the current user's flash notices.
	 *
	 * @since 1.5.4
	 * @return string
	 */
	protected function flash_notices_key() {
		return 'aimg_flash_notices_' . get_current_user_id();
	}

	/**
	 * Display and clear the current user's flash notices.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function display_flash_notices() {
		// Before 1.5.4 notices were stored site-wide for every user.
		if ( false !== get_option( 'aimg_flash_notices' ) ) {
			delete_option( 'aimg_flash_notices' );
		}

		$notices = get_transient( $this->flash_notices_key() );

		if ( ! is_array( $notices ) || empty( $notices ) ) {
			return;
		}

		delete_transient( $this->flash_notices_key() );

		foreach ( $notices as $notice ) {
			echo wp_kses_post(
				sprintf(
					'<div class="notice notice-%1$s %2$s"><p>%3$s</p></div>',
					esc_attr( $notice['type'] ),
					esc_attr( $notice['dismissible'] ),
					esc_html( $notice['notice'] ),
				)
			);
		}
	}

	/**
	 * Initialize the plugin.
	 * This method is used to initialize the plugin.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function init() {
		// Load common classes.
		new PostTypes();
		new GenerateImages();
		new Queue();
		new Bulk\Runner();
		new Templates\Migrator();
		new Log();
		new Social();
		new Archives();
		new Templates\Installer();
		new Optimise\Editor();
		new Optimise\Crop();
		new Optimise\Content();
		new RestAPI();
		new Abilities();

		if ( class_exists( 'WooCommerce' ) ) {
			new Compat\WooCommerce();
		}

		add_action( 'aimg_bulk_finished', array( Admin\ReviewRequest::class, 'record_bulk_run' ) );

		// Load the admin classes if it's an admin area.
		if ( is_admin() ) {
			new Admin\Admin();
			new Admin\Bulk();
			new Admin\Optimise();
			new Admin\Setup();
			new Admin\PostList();
			new Admin\Archives();
			new Admin\Settings();
			new Admin\Actions();
			new Admin\Editor();
			new Admin\MediaLibrary();
			new Admin\Notices();
			new Admin\ReviewRequest();
		}
	}
}
