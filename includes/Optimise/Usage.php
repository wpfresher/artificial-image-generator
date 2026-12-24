<?php

namespace ArtificialImageGenerator\Optimise;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * Where images are used. When in doubt an image counts as used: the answer decides what may be deleted.
 *
 * @since 2.2.0
 * @package ArtificialImageGenerator
 */
class Usage {

	/**
	 * Post meta that mentions attachments without using them.
	 *
	 * @var string
	 */
	const IGNORED_META = "'_wp_attached_file','_wp_attachment_metadata','_wp_attachment_backup_sizes','_edit_lock','_edit_last','_wp_old_slug','_aimg_original','_aimg_edits','_aimg_old_files','_aimg_generated_data','_aimg_social_image','_aimg_stock_data','_aimg_generation_job'";

	/**
	 * Whether anything on the site links to a file or one of its sizes.
	 *
	 * @param string $file    File, relative to uploads.
	 * @param int    $exclude Attachment to leave out.
	 *
	 * @since 2.2.0
	 * @return bool
	 */
	public static function file_is_linked( $file, $exclude = 0 ) {
		global $wpdb;

		$name = pathinfo( $file, PATHINFO_FILENAME );

		if ( '' === $name ) {
			return true;
		}

		$ignored = self::IGNORED_META;
		$full    = '%/' . $wpdb->esc_like( $name ) . '.%';
		$size    = '%/' . $wpdb->esc_like( $name ) . '-%';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- A constant list of meta keys.
		return $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type NOT IN ( 'revision', 'attachment' ) AND ( post_content LIKE %s OR post_content LIKE %s OR post_excerpt LIKE %s OR post_excerpt LIKE %s ) LIMIT 1", $full, $size, $full, $size ) )
			|| $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE post_id <> %d AND meta_key NOT IN ({$ignored}) AND ( meta_value LIKE %s OR meta_value LIKE %s ) LIMIT 1", $exclude, $full, $size ) )
			|| $wpdb->get_var( $wpdb->prepare( "SELECT term_id FROM {$wpdb->termmeta} WHERE meta_value LIKE %s OR meta_value LIKE %s LIMIT 1", $full, $size ) )
			|| $wpdb->get_var( $wpdb->prepare( "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_value LIKE %s OR meta_value LIKE %s LIMIT 1", $full, $size ) )
			|| $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name NOT LIKE %s AND option_name NOT LIKE %s AND ( option_value LIKE %s OR option_value LIKE %s ) LIMIT 1", '\_transient%', '\_site\_transient%', $full, $size ) )
			|| $wpdb->get_var( $wpdb->prepare( "SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE description LIKE %s OR description LIKE %s LIMIT 1", $full, $size ) );
		// phpcs:enable
	}

	/**
	 * Whether an image is used anywhere on the site.
	 *
	 * @param int $attachment_id Attachment ID.
	 *
	 * @since 2.2.0
	 * @return bool
	 */
	public static function is_used( $attachment_id ) {
		$attachment_id = absint( $attachment_id );
		$used          = ! $attachment_id || self::id_is_used( $attachment_id ) || self::is_in_attached_gallery( $attachment_id );

		if ( ! $used ) {
			$files = array_merge( array( Editor::original( $attachment_id )['file'], get_post_meta( $attachment_id, '_wp_attached_file', true ) ), wp_list_pluck( array_filter( (array) get_post_meta( $attachment_id, Editor::OLD_FILES, true ), 'is_array' ), 'file' ) );

			foreach ( array_unique( array_filter( $files ) ) as $file ) {
				if ( self::file_is_linked( $file, $attachment_id ) ) {
					$used = true;
					break;
				}
			}
		}

		/**
		 * Filter whether a generated image is in use, so the cleanup leaves it alone. Return true
		 * for images your plugin stores in its own tables.
		 *
		 * @param bool $used          Whether it is used.
		 * @param int  $attachment_id Attachment ID.
		 *
		 * @since 2.2.0
		 */
		return (bool) apply_filters( 'aimg_image_is_used', $used, $attachment_id );
	}

	/**
	 * Whether content, meta or an option refers to an image by its ID.
	 *
	 * Meta values and options are searched for the bare number, so an unrelated number that
	 * happens to match keeps the image too.
	 *
	 * @param int $id Attachment ID.
	 *
	 * @return bool
	 */
	private static function id_is_used( $id ) {
		global $wpdb;

		$ignored = self::IGNORED_META;
		$number  = "(^|[^0-9]){$id}([^0-9:]|$)"; // Not the length in a serialized s:12:"…".
		$content = "(wp-image-|attachment_|\"id\":|[iI]d\":|ids\":\\[([0-9]+,)*|(ids|include)=.([0-9]+, ?)*){$id}([^0-9]|$)";

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- A constant list of meta keys.
		return $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type NOT IN ( 'revision', 'attachment' ) AND post_content LIKE %s AND post_content REGEXP %s LIMIT 1", '%' . $id . '%', $content ) )
			|| $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE post_id <> %d AND meta_key NOT IN ({$ignored}) AND meta_value LIKE %s AND meta_value REGEXP %s LIMIT 1", $id, '%' . $id . '%', $number ) )
			|| $wpdb->get_var( $wpdb->prepare( "SELECT term_id FROM {$wpdb->termmeta} WHERE meta_value LIKE %s AND meta_value REGEXP %s LIMIT 1", '%' . $id . '%', $number ) )
			|| $wpdb->get_var( $wpdb->prepare( "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key NOT IN ( 'session_tokens' ) AND meta_value LIKE %s AND meta_value REGEXP %s LIMIT 1", '%' . $id . '%', $number ) )
			|| $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE ( option_name IN ( 'site_icon', 'site_logo', 'sidebars_widgets', 'aimg_settings' ) OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s ) AND option_value LIKE %s AND option_value REGEXP %s LIMIT 1", 'theme\_mods\_%', 'widget\_%', 'options\_%', '%' . $id . '%', $number ) );
		// phpcs:enable
	}

	/**
	 * Whether the post an image is attached to shows a gallery of its attached images.
	 *
	 * @param int $attachment_id Attachment ID.
	 *
	 * @return bool
	 */
	private static function is_in_attached_gallery( $attachment_id ) {
		$parent = get_post( (int) wp_get_post_parent_id( $attachment_id ) );

		return $parent && (int) $parent->ID !== (int) $attachment_id && has_shortcode( $parent->post_content, 'gallery' );
	}
}
