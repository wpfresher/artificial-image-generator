<?php

namespace ArtificialImageGenerator\Admin;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * Asks for a WordPress.org review once Image Generator has done real work: 10 generated
 * images or a finished bulk run of 5 or more, and never in the first week.
 *
 * @since 1.9.3
 * @package ArtificialImageGenerator\Admin
 */
class ReviewRequest {

	/**
	 * Days after install before the request may appear.
	 *
	 * @var int
	 */
	const MIN_DAYS = 7;

	/**
	 * Generated images that make the request due.
	 *
	 * @var int
	 */
	const MIN_IMAGES = 10;

	/**
	 * Images a finished bulk run must have made.
	 *
	 * @var int
	 */
	const MIN_BULK = 5;

	/**
	 * Option that records a successful bulk run.
	 *
	 * @var string
	 */
	const BULK_OPTION = 'aimg_review_bulk_done';

	/**
	 * Option with the install time.
	 *
	 * @var string
	 */
	const INSTALLED_OPTION = 'aimg_installed_time';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_filter( 'aimg_admin_notices', array( $this, 'add_notice' ) );
	}

	/**
	 * Add the review request to the admin notices.
	 *
	 * @param array $notices Notices.
	 *
	 * @return array
	 */
	public function add_notice( $notices ) {
		$notices[] = array(
			'id'               => 'review_request',
			'type'             => 'info',
			'title'            => __( 'Enjoying Image Generator?', 'artificial-image-generator' ),
			'description'      => __( 'Your posts are getting their featured images. A short review on WordPress.org helps other people find the plugin and keeps it free.', 'artificial-image-generator' ),
			'button_text'      => __( 'Leave a review', 'artificial-image-generator' ),
			'button_url'       => Admin::links( 'review' )['review'],
			'dismiss_on_click' => true,
			'remind_text'      => __( 'Maybe later', 'artificial-image-generator' ),
			'remind_days'      => 14,
			'dismiss_text'     => __( 'I already did', 'artificial-image-generator' ),
			'hide_with_offers' => true,
			'screens'          => array( 'dashboard', 'plugins', 'toplevel_page_image-generator', 'image-generator_page_aimg-bulk', 'image-generator_page_aimg-settings' ),
			'condition'        => array( __CLASS__, 'is_due' ),
		);

		return $notices;
	}

	/**
	 * Whether the request should appear. Not inside the Template Studio.
	 *
	 * @return bool
	 */
	public static function is_due() {
		if ( Admin::is_add_screen() || Admin::is_edit_screen() ) {
			return false;
		}

		if ( time() < self::installed_time() + self::MIN_DAYS * DAY_IN_SECONDS ) {
			return false;
		}

		return get_option( self::BULK_OPTION ) || self::count_images() >= self::MIN_IMAGES;
	}

	/**
	 * Remember a bulk run that made enough images.
	 *
	 * @param array $run The finished run.
	 *
	 * @return void
	 */
	public static function record_bulk_run( $run ) {
		if ( (int) ( $run['done'] ?? 0 ) >= self::MIN_BULK && 'done' === ( $run['status'] ?? '' ) ) {
			update_option( self::BULK_OPTION, 1, false );
		}
	}

	/**
	 * Install time, recorded the first time it is needed.
	 *
	 * @return int
	 */
	public static function installed_time() {
		$installed = (int) get_option( self::INSTALLED_OPTION, 0 );

		if ( ! $installed ) {
			$installed = time();
			update_option( self::INSTALLED_OPTION, $installed, false );
		}

		return $installed;
	}

	/**
	 * Number of generated images (from the sidebar counts, cached for five minutes).
	 *
	 * @return int
	 */
	public static function count_images() {
		return (int) Admin::sidebar_counts()['images'];
	}
}
