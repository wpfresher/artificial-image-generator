<?php

namespace ArtificialImageGenerator\Admin;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * The main admin class.
 *
 * @since 1.0.0
 * @package ArtificialImageGenerator/Admin
 */
class Admin {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_menu', array( $this, 'add_pro_menu' ), 99 );
		add_filter( 'plugin_action_links_' . plugin_basename( AIMG_FILE ), array( __CLASS__, 'action_links' ) );
		add_action( 'load-toplevel_page_image-generator', array( $this, 'handle_list_table_actions' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'in_admin_header', array( $this, 'render_header' ) );
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );
		add_action(
			'aimg_generated_image',
			function () {
				delete_transient( 'aimg_sidebar_counts' );
			}
		);
	}

	/**
	 * The plugin page being viewed: 'templates', 'studio', 'settings' or ''.
	 *
	 * @since 1.9.0
	 * @return string
	 */
	public static function current_page() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$id     = $screen ? $screen->id : '';

		if ( 'toplevel_page_image-generator' === $id ) {
			return self::is_add_screen() || self::is_edit_screen() ? 'studio' : 'templates';
		}

		if ( Bulk::HOOK === $id ) {
			return 'bulk';
		}

		if ( Setup::HOOK === $id ) {
			return 'setup';
		}

		if ( Settings::HOOK === $id ) {
			return 'settings';
		}

		/**
		 * Filter the plugin page of an admin screen, so add-on pages get the plugin header and styles.
		 *
		 * @param string $page      Page slug, or '' for screens outside the plugin.
		 * @param string $screen_id Screen ID.
		 *
		 * @since 1.9.3
		 */
		return (string) apply_filters( 'aimg_current_page', '', $id );
	}

	/**
	 * Mark plugin pages for the header styles.
	 *
	 * @param string $classes Body classes.
	 *
	 * @since 1.9.0
	 * @return string
	 */
	public function body_class( $classes ) {
		return self::current_page() ? $classes . ' aimg-admin' : $classes;
	}

	/**
	 * Print the plugin header above the notices on every plugin page.
	 *
	 * @since 1.9.0
	 * @return void
	 */
	public function render_header() {
		$page = self::current_page();

		if ( ! $page ) {
			return;
		}

		$nav = array(
			'templates' => array( __( 'Templates', 'artificial-image-generator' ), admin_url( 'admin.php?page=image-generator' ) ),
			'studio'    => array( __( 'Add New', 'artificial-image-generator' ), admin_url( 'admin.php?page=image-generator&add' ) ),
			'bulk'      => array( __( 'Bulk Generate', 'artificial-image-generator' ), admin_url( 'admin.php?page=aimg-bulk' ) ),
			'settings'  => array( __( 'Settings', 'artificial-image-generator' ), admin_url( 'admin.php?page=aimg-settings' ) ),
		);

		/**
		 * Filter the plugin header navigation.
		 *
		 * @param array  $nav  Items as slug => [ label, url ].
		 * @param string $page Current page slug.
		 *
		 * @since 1.9.0
		 */
		$nav   = (array) apply_filters( 'aimg_admin_nav', $nav, $page );
		$links = self::links( 'header' );

		include __DIR__ . '/views/header.php';
	}

	/**
	 * Pro, documentation, support and review links.
	 *
	 * @param string $campaign Where the Pro link is shown.
	 *
	 * @since 1.9.0
	 * @return array
	 */
	public static function links( $campaign ) {
		return array(
			'pro'     => self::pro_url( $campaign ),
			'docs'    => 'https://beautifulplugins.com/docs/image-generator/',
			'support' => 'https://beautifulplugins.com/support/',
			'review'  => 'https://wordpress.org/support/plugin/artificial-image-generator/reviews/#new-post',
		);
	}

	/**
	 * Print the sidebar of the plugin pages.
	 *
	 * @since 1.9.3
	 * @return void
	 */
	public static function sidebar() {
		include __DIR__ . '/views/sidebar.php';
	}

	/**
	 * Numbers for the sidebar: templates, generated images and published posts without a
	 * featured image (the default Bulk Generate filters). Cached for five minutes.
	 *
	 * @since 1.9.3
	 * @return array{templates:int, images:int, missing:int}
	 */
	public static function sidebar_counts() {
		$counts = get_transient( 'aimg_sidebar_counts' );

		if ( is_array( $counts ) ) {
			return $counts;
		}

		$templates = wp_count_posts( 'aimg_template' );
		$images    = new \WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'meta_key'       => '_aimg_generated', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'fields'         => 'ids',
				'posts_per_page' => 1,
			)
		);
		$missing   = new \WP_Query( array_merge( \ArtificialImageGenerator\Bulk\Runner::query_args( \ArtificialImageGenerator\Bulk\Runner::sanitize_args( array() ) ), array( 'posts_per_page' => 1 ) ) );
		$counts    = array(
			'templates' => (int) $templates->publish + (int) $templates->draft,
			'images'    => (int) $images->found_posts,
			'missing'   => (int) $missing->found_posts,
		);

		set_transient( 'aimg_sidebar_counts', $counts, 5 * MINUTE_IN_SECONDS );

		return $counts;
	}

	/**
	 * Add admin menu.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function add_menu() {
		add_menu_page(
			__( 'Image Generator', 'artificial-image-generator' ),
			__( 'Image Generator', 'artificial-image-generator' ),
			'manage_options',
			'image-generator',
			null,
			'dashicons-format-image',
			26
		);

		add_submenu_page(
			'image-generator',
			__( 'Image Templates', 'artificial-image-generator' ),
			__( 'Image Templates', 'artificial-image-generator' ),
			'manage_options',
			'image-generator',
			array( $this, 'img_templates_page' ),
		);
	}

	/**
	 * Add the "Upgrade to Pro" menu item while Image Generator Pro is not active.
	 *
	 * @since 1.8.0
	 * @return void
	 */
	public function add_pro_menu() {
		if ( defined( 'AIMG_PRO_VERSION' ) ) {
			return;
		}

		add_submenu_page(
			'image-generator',
			__( 'Upgrade to Pro', 'artificial-image-generator' ),
			'<span style="color:#00ed77;"><span class="dashicons dashicons-star-filled" style="font-size:17px"></span> ' . esc_html__( 'Upgrade to Pro', 'artificial-image-generator' ) . '</span>',
			'manage_options',
			self::pro_url( 'admin-menu' )
		);
	}

	/**
	 * Settings and "Go Pro" links on the Plugins screen.
	 *
	 * @param array $links Action links.
	 *
	 * @since 1.8.0
	 * @return array
	 */
	public static function action_links( $links ) {
		$own = array(
			'settings' => sprintf( '<a href="%1$s">%2$s</a>', esc_url( admin_url( 'admin.php?page=aimg-settings' ) ), esc_html__( 'Settings', 'artificial-image-generator' ) ),
		);

		if ( ! defined( 'AIMG_PRO_VERSION' ) ) {
			$links['go_pro'] = sprintf( '<a href="%1$s" target="_blank" style="color:#39b54a;font-weight:bold;">%2$s</a>', esc_url( self::pro_url( 'plugin-action' ) ), esc_html__( 'Go Pro', 'artificial-image-generator' ) );
		}

		return array_merge( $own, $links );
	}

	/**
	 * User meta with the Pro prompts a user dismissed.
	 *
	 * @var string
	 */
	const DISMISSED_PROMPTS = 'aimg_dismissed_prompts';

	/**
	 * Contextual Pro prompts: id => link campaign.
	 *
	 * @var array
	 */
	const PRO_PROMPTS = array(
		'bulk_schedule' => 'bulk-schedule',
		'studio_layers' => 'studio-layers',
		'ai_spend_cap'  => 'ai-spend-cap',
	);

	/**
	 * Link for a Pro prompt, or '' when Pro is active or the user dismissed it.
	 *
	 * @param string $id Prompt ID from PRO_PROMPTS.
	 *
	 * @since 1.9.3
	 * @return string
	 */
	public static function pro_prompt_url( $id ) {
		if ( defined( 'AIMG_PRO_VERSION' ) || ! isset( self::PRO_PROMPTS[ $id ] ) ) {
			return '';
		}
		if ( in_array( $id, (array) get_user_meta( get_current_user_id(), self::DISMISSED_PROMPTS, true ), true ) ) {
			return '';
		}

		return self::pro_url( self::PRO_PROMPTS[ $id ] );
	}

	/**
	 * Image Generator Pro page, with where the link was clicked.
	 *
	 * @param string $campaign Link location.
	 *
	 * @since 1.8.0
	 * @return string
	 */
	public static function pro_url( $campaign ) {
		return add_query_arg(
			array(
				'utm_source'   => 'plugin',
				'utm_medium'   => 'link',
				'utm_campaign' => sanitize_key( $campaign ),
				'utm_id'       => 'artificial-image-generator',
			),
			'https://beautifulplugins.com/plugins/image-generator-pro/'
		);
	}

	/**
	 * Render image templates page.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function img_templates_page() {
		$edit     = self::is_edit_screen();
		$template = ! empty( $edit ) ? aimg_get_template( $edit ) : '';

		if ( ! empty( $edit ) && empty( $template ) ) {
			wp_safe_redirect( remove_query_arg( 'edit' ) );
			exit();
		}

		if ( self::is_add_screen() ) {
			include __DIR__ . '/views/add-img-template.php';
		} elseif ( $edit ) {
			include __DIR__ . '/views/edit-img-template.php';
		} else {
			$search    = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only search.
			$templates = array_filter(
				aimg_get_templates(
					array(
						'post_status' => array( 'publish', 'draft' ),
						's'           => $search,
						'orderby'     => 'date',
						'order'       => 'DESC',
					)
				)
			);
			include __DIR__ . '/views/img-templates.php';
		}
	}

	/**
	 * The bulk action picked in either bulk-actions dropdown.
	 *
	 * @since 1.9.0
	 * @return string
	 */
	private static function bulk_action() {
		foreach ( array( 'action', 'action2' ) as $key ) {
			$action = isset( $_REQUEST[ $key ] ) ? sanitize_key( wp_unslash( $_REQUEST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The nonce is checked before acting.
			if ( '' !== $action && '-1' !== $action ) {
				return $action;
			}
		}

		return '';
	}

	/**
	 * Check whether current page is add screen or not.
	 *
	 * @since 1.0.0
	 * @return bool True if add screen, false otherwise.
	 */
	public static function is_add_screen() {
		return filter_input( INPUT_GET, 'add' ) !== null;
	}

	/**
	 * Check whether current page is edit screen or not.
	 *
	 * @since 1.0.0
	 * @return false|int The ID if edit screen, false otherwise.
	 */
	public static function is_edit_screen() {
		return filter_input( INPUT_GET, 'edit', FILTER_VALIDATE_INT );
	}

	/**
	 * Handle list table actions.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function handle_list_table_actions() {

		if ( ! current_user_can( 'manage_options' ) ) {
			artificial_image_generator()->flash_notice( esc_html__( 'You do not have permission to perform this action.', 'artificial-image-generator' ), 'error' );
			$redirect_url = remove_query_arg( array( 'action', 'action2', 'ids', '_wpnonce', '_wp_http_referer' ) );
			wp_safe_redirect( $redirect_url );
			exit;
		}

		if ( 'delete' === self::bulk_action() ) {
			check_admin_referer( 'bulk-templates' );

			$ids       = isset( $_GET['ids'] ) ? map_deep( wp_unslash( $_GET['ids'] ), 'intval' ) : array();
			$ids       = wp_parse_id_list( $ids );
			$performed = 0;

			foreach ( $ids as $id ) {
				$template = aimg_get_template( $id );
				if ( $template && wp_delete_post( $template->ID, true ) ) {
					++$performed;
				}
			}

			if ( ! empty( $performed ) ) {
				// translators: %s: number of accounts.
				artificial_image_generator()->flash_notice( sprintf( esc_html__( '%s item(s) deleted successfully.', 'artificial-image-generator' ), number_format_i18n( $performed ) ) );
			}

			if ( ! headers_sent() ) {
				// Redirect to avoid resubmission.
				$redirect_url = remove_query_arg( array( 'action', 'action2', 'ids', '_wpnonce', '_wp_http_referer' ) );
				wp_safe_redirect( $redirect_url );
				exit;
			}
		}
	}

	/**
	 * Enqueue admin scripts and styles.
	 *
	 * @param string $hook The current admin page hook.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function enqueue_scripts( $hook ) {
		if ( 'toplevel_page_image-generator' !== $hook ) {
			if ( self::current_page() ) {
				wp_enqueue_style( 'aimg-admin', AIMG_ASSETS_URL . 'css/admin.css', array(), aimg_asset_version( 'css/admin.css' ) );
			}

			return;
		}

		wp_enqueue_style( 'aimg-admin', AIMG_ASSETS_URL . 'css/admin.css', array(), aimg_asset_version( 'css/admin.css' ) );

		if ( self::is_add_screen() || self::is_edit_screen() ) {
			wp_enqueue_media();
			$this->enqueue_studio();
		}
	}

	/**
	 * Hex colors from the theme's palette (theme.json), for color swatches.
	 *
	 * @since 1.7.0
	 * @return string[]
	 */
	private static function theme_palette() {
		if ( ! function_exists( 'wp_get_global_settings' ) ) {
			return array();
		}

		$palette = wp_get_global_settings( array( 'color', 'palette' ) );
		$colors  = array();

		foreach ( array( 'custom', 'theme', 'default' ) as $origin ) {
			foreach ( isset( $palette[ $origin ] ) ? (array) $palette[ $origin ] : array() as $entry ) {
				$color = isset( $entry['color'] ) ? \ArtificialImageGenerator\Templates\Schema::color( $entry['color'] ) : '';
				if ( $color && ! in_array( $color, $colors, true ) ) {
					$colors[] = $color;
				}
			}
		}

		return array_slice( $colors, 0, 16 );
	}

	/**
	 * Enqueue the Template Studio and the data it starts with.
	 *
	 * @since 1.7.0
	 * @return void
	 */
	private function enqueue_studio() {
		wp_enqueue_style( 'aimg-template-studio', AIMG_URL . 'assets/css/template-studio.css', array( 'wp-components' ), aimg_asset_version( 'css/template-studio.css' ) );
		wp_enqueue_script(
			'aimg-template-studio',
			AIMG_URL . 'assets/js/template-studio.js',
			array( 'wp-element', 'wp-components', 'wp-data', 'wp-api-fetch', 'wp-i18n', 'wp-hooks', 'wp-dom-ready' ),
			aimg_asset_version( 'js/template-studio.js' ),
			true
		);
		wp_set_script_translations( 'aimg-template-studio', 'artificial-image-generator', AIMG_PATH . 'languages' );

		$template = null;
		$edit     = self::is_edit_screen();

		if ( $edit ) {
			$response = rest_do_request( new \WP_REST_Request( 'GET', '/aimg/v1/templates/' . (int) $edit ) );
			$template = $response->is_error() ? null : $response->get_data();
		}

		$logo = (int) get_theme_mod( 'custom_logo' );
		$icon = (int) get_option( 'site_icon' );

		$data = array(
			'template'      => $template,
			'starter'       => \ArtificialImageGenerator\Templates\Schema::starter(),
			'capabilities'  => \ArtificialImageGenerator\Rendering\Capabilities::all(),
			'settings'      => array(
				'bgColor'   => (string) aimg_get_settings( 'default_bg_color', '#008000' ),
				'textColor' => (string) aimg_get_settings( 'default_text_color', '#ffffff' ),
				'palette'   => self::theme_palette(),
			),
			'starters'      => array_map(
				function ( $id, $starter ) {
					return array(
						'id'       => $id,
						'label'    => $starter[0],
						'document' => $starter[1],
					);
				},
				array_keys( \ArtificialImageGenerator\Templates\Starters::all() ),
				\ArtificialImageGenerator\Templates\Starters::all()
			),
			'listUrl'       => admin_url( 'admin.php?page=image-generator' ),
			'editUrl'       => admin_url( 'admin.php?page=image-generator&edit=' ),
			'dynamicImages' => array(
				'site_logo' => $logo ? (string) wp_get_attachment_image_url( $logo, 'large' ) : '',
				'site_icon' => $icon ? (string) wp_get_attachment_image_url( $icon, 'large' ) : '',
				'stock'     => \ArtificialImageGenerator\Rendering\Hybrid::sample_url(),
				'ai'        => \ArtificialImageGenerator\Rendering\Hybrid::sample_url(),
			),
			'sampleTags'    => \ArtificialImageGenerator\Templates\MergeTags::samples(),
			'proLayersUrl'  => self::pro_prompt_url( 'studio_layers' ),
		);

		wp_add_inline_script( 'aimg-template-studio', 'window.aimgStudio = ' . wp_json_encode( $data ) . ';', 'before' );

		/**
		 * Fires after the Template Studio is enqueued, to enqueue scripts that add layer types
		 * with the JS filter `aimg.studio.layerTypes`. Make them depend on `aimg-template-studio`.
		 *
		 * @since 1.7.1
		 */
		do_action( 'aimg_enqueue_template_studio' );
	}
}
