<?php
/**
 * Uninstall handler.
 *
 * Runs when the plugin is deleted from the WordPress admin. Transient state is
 * always cleared; templates and settings are only removed when the site owner
 * opted in via Image Generator → Settings → Remove Data on Uninstall.
 *
 * Images already added to the Media Library are never touched: they are regular
 * attachments that posts and pages may still reference.
 *
 * @package ArtificialImageGenerator
 * @since 1.5.0
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit; // Exit if accessed directly.

/**
 * Remove the plugin data for a single site.
 *
 * @since 1.5.0
 * @return void
 */
function aimg_uninstall_site() {
	global $wpdb;

	// Queued admin notices and AI usage counters are never worth keeping.
	delete_option( 'aimg_flash_notices' );
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_aimg\_flash\_notices\_%' OR option_name LIKE '\_transient\_timeout\_aimg\_flash\_notices\_%' OR option_name LIKE '\_transient\_aimg\_ai\_usage\_%' OR option_name LIKE '\_transient\_timeout\_aimg\_ai\_usage\_%' OR option_name LIKE '\_transient\_aimg\_kick\_%' OR option_name LIKE '\_transient\_timeout\_aimg\_kick\_%' OR option_name LIKE '\_transient\_aimg\_previews\_%' OR option_name LIKE '\_transient\_timeout\_aimg\_previews\_%' OR option_name LIKE '\_transient\_aimg\_stock\_%' OR option_name LIKE '\_transient\_timeout\_aimg\_stock\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	// Pending background jobs would otherwise fire with no handler.
	foreach ( array( 'aimg_generate_featured_image', 'aimg_migrate_templates', 'aimg_bulk_batch', 'aimg_make_social_image', 'aimg_product_category_image' ) as $aimg_hook ) {
		wp_unschedule_hook( $aimg_hook );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( $aimg_hook );
		}
	}
	delete_post_meta_by_key( '_aimg_generation_job' );
	delete_option( 'aimg_bulk_run' );
	delete_option( 'aimg_bulk_lock' );
	delete_option( 'aimg_install_starter' );
	delete_option( 'aimg_setup_pending' );
	delete_option( 'aimg_review_bulk_done' );
	delete_option( 'aimg_installed_time' );
	delete_transient( 'aimg_sidebar_counts' );
	delete_metadata( 'user', 0, 'aimg_notice_review_request_dismissed', '', true );
	delete_metadata( 'user', 0, 'aimg_notice_review_request_reminded_until', '', true );
	delete_metadata( 'user', 0, 'aimg_dismissed_prompts', '', true );

	$settings    = get_option( 'aimg_settings', array() );
	$remove_data = is_array( $settings ) && isset( $settings['remove_data'] ) ? $settings['remove_data'] : 'no';

	if ( 'yes' !== $remove_data ) {
		return;
	}

	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}aimg_log" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	delete_option( 'aimg_log_db_version' );

	// Delete every template. Post meta is removed along with the post.
	$templates = get_posts(
		array(
			'post_type'      => 'aimg_template',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);

	// The plugin isn't loaded during uninstall, so its delete hooks don't run.
	$upload_dir = wp_upload_dir();

	foreach ( $templates as $template_id ) {
		$preview = (string) get_post_meta( $template_id, '_aimg_preview_image_url', true );

		if ( empty( $upload_dir['error'] ) && 0 === strpos( $preview, trailingslashit( $upload_dir['baseurl'] ) ) ) {
			$relative = substr( $preview, strlen( trailingslashit( $upload_dir['baseurl'] ) ) );

			if ( false === strpos( $relative, '..' ) ) {
				wp_delete_file( trailingslashit( $upload_dir['basedir'] ) . $relative );
			}
		}

		wp_delete_post( $template_id, true );
	}

	// Uploaded fonts: only the files the plugin recorded, only inside its own folder.
	$fonts_folder = wp_normalize_path( trailingslashit( $upload_dir['basedir'] ) . 'aimg-fonts/' );
	foreach ( (array) get_option( 'aimg_uploaded_fonts', array() ) as $font ) {
		$path = is_array( $font ) && isset( $font[1] ) ? wp_normalize_path( trailingslashit( $upload_dir['basedir'] ) . ltrim( $font[1], '/' ) ) : '';

		if ( '' !== $path && empty( $upload_dir['error'] ) && 0 === strpos( $path, $fonts_folder ) && false === strpos( $path, '..' ) ) {
			wp_delete_file( $path );
		}
	}

	// Social images are not attachments; nothing else uses them.
	$social_folder = trailingslashit( $upload_dir['basedir'] ) . 'aimg-social';
	if ( empty( $upload_dir['error'] ) && is_dir( $social_folder ) ) {
		foreach ( (array) glob( $social_folder . '/*.jpg' ) as $social_file ) {
			wp_delete_file( $social_file );
		}
		@rmdir( $social_folder ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Stays when something else is in it.
	}
	delete_post_meta_by_key( '_aimg_social_image' );
	// What an edited image was made from (_aimg_original) stays, so its original can still be restored after a reinstall.
	delete_post_meta_by_key( '_aimg_optimise_skipped' );
	delete_metadata( 'term', 0, '_aimg_archive_image', '', true );
	delete_metadata( 'user', 0, '_aimg_archive_image', '', true );

	delete_option( 'aimg_uploaded_fonts' );
	delete_option( 'aimg_settings' );
	delete_option( 'aimg_version' );
	delete_option( 'aimg_templates_migrated' );
}

if ( is_multisite() ) {
	$aimg_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $aimg_site_ids as $aimg_site_id ) {
		switch_to_blog( $aimg_site_id );
		aimg_uninstall_site();
		restore_current_blog();
	}
} else {
	aimg_uninstall_site();
}
