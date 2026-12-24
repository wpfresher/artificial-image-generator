<?php

namespace ArtificialImageGenerator\Admin;

use ArtificialImageGenerator\AltText;
use ArtificialImageGenerator\Generator;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * Class MediaLibrary.
 *
 * Wires up the Media Library integration: enqueues the generator script/style
 * on the Media Library (upload.php) and Add New Media (media-new.php) screens so
 * the same "Generate Image" modal used in the block editor is available there.
 *
 * @since 1.4.0
 * @package ArtificialImageGenerator\Admin
 */
class MediaLibrary {

	/**
	 * Query variable of the "Made by Image Generator" filter.
	 *
	 * @var string
	 */
	const QUERY_VAR = 'aimg_generated';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'restrict_manage_posts', array( $this, 'list_filter' ) );
		add_action( 'pre_get_posts', array( $this, 'filter_list_query' ) );
		add_filter( 'ajax_query_attachments_args', array( $this, 'filter_grid_query' ) );
		add_filter( 'attachment_fields_to_edit', array( $this, 'source_field' ), 10, 2 );
		add_filter( 'attachment_fields_to_edit', array( $this, 'alt_field' ), 11, 2 );
		add_action( 'wp_enqueue_media', array( $this, 'enqueue_alt_text' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_on_attachment' ) );
	}

	/**
	 * Enqueue assets on the Media Library and Add New Media screens.
	 *
	 * @param string $hook The current admin page hook.
	 *
	 * @since 1.4.0
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		if ( ! in_array( $hook, array( 'upload.php', 'media-new.php' ), true ) ) {
			return;
		}

		if ( ! current_user_can( 'upload_files' ) ) {
			return;
		}

		wp_enqueue_style(
			'aimg-media-library',
			AIMG_URL . 'assets/css/media-library.css',
			array( 'wp-components' ),
			aimg_asset_version( 'css/media-library.css' )
		);

		wp_enqueue_script(
			'aimg-media-library',
			AIMG_URL . 'assets/js/media-library.js',
			array(
				'wp-element',
				'wp-components',
				'wp-hooks',
				'wp-api-fetch',
				'wp-i18n',
				'wp-data',
				'wp-html-entities',
				'media-views',
			),
			aimg_asset_version( 'js/media-library.js' ),
			true
		);

		// Make the script translatable.
		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( 'aimg-media-library', 'artificial-image-generator' );
		}

		wp_localize_script( 'aimg-media-library', 'aimgData', aimg_get_js_data() );

		/**
		 * Fires after the image modal script is enqueued, e.g. to add modal tabs
		 * with the JS filter `aimgModal.tabs` from a script that depends on wp-hooks.
		 *
		 * @param string $handle Handle of the modal script.
		 *
		 * @since 1.8.0
		 */
		do_action( 'aimg_enqueue_modal', 'aimg-media-library' );
	}

	/**
	 * "Made by Image Generator" filter in the list view.
	 *
	 * @param string $post_type Post type of the list.
	 *
	 * @since 1.9.3
	 * @return void
	 */
	public function list_filter( $post_type ) {
		if ( 'attachment' !== $post_type ) {
			return;
		}

		$current = isset( $_GET[ self::QUERY_VAR ] ) ? sanitize_key( wp_unslash( $_GET[ self::QUERY_VAR ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A list filter.
		?>
		<label for="aimg-generated-filter" class="screen-reader-text"><?php esc_html_e( 'Filter by Image Generator', 'artificial-image-generator' ); ?></label>
		<select name="<?php echo esc_attr( self::QUERY_VAR ); ?>" id="aimg-generated-filter">
			<option value=""><?php esc_html_e( 'All sources', 'artificial-image-generator' ); ?></option>
			<option value="1" <?php selected( '1', $current ); ?>><?php esc_html_e( 'Made by Image Generator', 'artificial-image-generator' ); ?></option>
			<option value="no_alt" <?php selected( 'no_alt', $current ); ?>><?php esc_html_e( 'Missing alt text', 'artificial-image-generator' ); ?></option>
		</select>
		<?php
	}

	/**
	 * Apply the filter to the list view's query.
	 *
	 * @param \WP_Query $query Query.
	 *
	 * @since 1.9.3
	 * @return void
	 */
	public function filter_list_query( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() || 'attachment' !== $query->get( 'post_type' ) || empty( $_GET[ self::QUERY_VAR ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A list filter.
			return;
		}

		foreach ( self::filter_args( sanitize_key( wp_unslash( $_GET[ self::QUERY_VAR ] ) ) ) as $key => $value ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A list filter.
			$query->set( $key, $value );
		}
	}

	/**
	 * Apply the filter to the grid view's AJAX query.
	 *
	 * @param array $args Query arguments.
	 *
	 * @since 1.9.3
	 * @return array
	 */
	public function filter_grid_query( $args ) {
		$query = isset( $_REQUEST['query'] ) ? (array) wp_unslash( $_REQUEST['query'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Core checks the request; only one key is read.

		if ( ! empty( $query[ self::QUERY_VAR ] ) && is_scalar( $query[ self::QUERY_VAR ] ) ) {
			$args = array_merge( $args, self::filter_args( sanitize_key( $query[ self::QUERY_VAR ] ) ) );
		}

		return $args;
	}

	/**
	 * Show where a generated image came from in the attachment details.
	 *
	 * @param array    $fields Attachment fields.
	 * @param \WP_Post $post   Attachment.
	 *
	 * @since 1.9.3
	 * @return array
	 */
	public function source_field( $fields, $post ) {
		if ( ! get_post_meta( $post->ID, Generator::GENERATED_META, true ) ) {
			return $fields;
		}

		$fields['aimg_source'] = array(
			'label' => __( 'Made by', 'artificial-image-generator' ),
			'input' => 'html',
			'html'  => '<span class="aimg-badge">' . esc_html( sprintf( /* translators: %s: Template, AI or Stock */ __( 'Image Generator: %s', 'artificial-image-generator' ), PostList::source_label( $post->ID ) ) ) . '</span>',
		);

		return $fields;
	}

	/**
	 * Query arguments for a value of the filter.
	 *
	 * @param string $value `1` for generated images, `no_alt` for images without alt text.
	 *
	 * @since 2.1.0
	 * @return array
	 */
	private static function filter_args( $value ) {
		if ( 'no_alt' === $value ) {
			return array(
				'post_mime_type' => 'image',
				'meta_query'     => AltText::missing_meta_query(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			);
		}

		return array( 'meta_key' => Generator::GENERATED_META ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
	}

	/**
	 * Add the alt text button to an image's details.
	 *
	 * @param array    $fields Fields.
	 * @param \WP_Post $post   Attachment.
	 *
	 * @since 2.1.0
	 * @return array
	 */
	public function alt_field( $fields, $post ) {
		if ( ! in_array( $post->post_mime_type, AltText::MIME_TYPES, true ) || ! current_user_can( 'edit_post', $post->ID ) || ! aimg_user_can_use_ai() ) {
			return $fields;
		}

		$has_alt = AltText::has_alt( $post->ID );

		$fields['aimg_alt'] = array(
			'label' => __( 'AI alt text', 'artificial-image-generator' ),
			'input' => 'html',
			'html'  => sprintf(
				'<button type="button" class="button button-small aimg-alt-button" data-id="%1$d" data-replace="%2$d">%3$s</button> <span class="aimg-alt-status" role="status"></span>',
				$post->ID,
				$has_alt ? 1 : 0,
				$has_alt ? esc_html__( 'Replace alt text', 'artificial-image-generator' ) : esc_html__( 'Write alt text', 'artificial-image-generator' )
			),
		);

		return $fields;
	}

	/**
	 * Load the button's script wherever the media window opens.
	 *
	 * @since 2.1.0
	 * @return void
	 */
	public function enqueue_alt_text() {
		if ( ! current_user_can( 'upload_files' ) || ! aimg_user_can_use_ai() ) {
			return;
		}

		wp_enqueue_script( 'aimg-alt-text', AIMG_ASSETS_URL . 'js/alt-text.js', array( 'wp-api-fetch', 'wp-i18n' ), aimg_asset_version( 'js/alt-text.js' ), true );
		wp_set_script_translations( 'aimg-alt-text', 'artificial-image-generator', AIMG_PATH . 'languages' );
	}

	/**
	 * Load it on the edit screen of an attachment too.
	 *
	 * @since 2.1.0
	 * @return void
	 */
	public function enqueue_on_attachment() {
		$screen = get_current_screen();

		if ( $screen && 'attachment' === $screen->id ) {
			$this->enqueue_alt_text();
		}
	}
}
