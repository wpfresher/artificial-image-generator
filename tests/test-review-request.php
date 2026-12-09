<?php
/**
 * Review request notice.
 *
 * @package ArtificialImageGenerator
 */

use ArtificialImageGenerator\Admin\Notices;
use ArtificialImageGenerator\Admin\ReviewRequest;

/**
 * Review request tests.
 */
class Test_Review_Request extends WP_UnitTestCase {

	/**
	 * Notices instance.
	 *
	 * @var Notices
	 */
	private $notices;

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'dashboard' );
		delete_transient( 'aimg_sidebar_counts' );
		delete_option( ReviewRequest::BULK_OPTION );
		update_option( ReviewRequest::INSTALLED_OPTION, time() - 8 * DAY_IN_SECONDS );
		new ReviewRequest();
		$this->notices = new Notices();
		add_filter( 'aimg_admin_notices', array( $this, 'without_offers' ), 5 );
	}

	public function tear_down() {
		remove_all_filters( 'aimg_admin_notices' );
		set_current_screen( 'front' );
		parent::tear_down();
	}

	/**
	 * Drop the dated sale notice, so tests don't depend on the date.
	 *
	 * @return array
	 */
	public function without_offers() {
		return array();
	}

	private function shows() {
		return in_array( 'review_request', wp_list_pluck( $this->notices->get_displayable_notices(), 'id' ), true );
	}

	private function make_images( $count ) {
		for ( $i = 0; $i < $count; $i++ ) {
			$id = self::factory()->attachment->create();
			update_post_meta( $id, '_aimg_generated', '1' );
		}
		delete_transient( 'aimg_sidebar_counts' );
	}

	public function test_not_shown_before_a_milestone() {
		$this->make_images( 9 );
		$this->assertFalse( $this->shows() );
	}

	public function test_shown_after_ten_images() {
		$this->make_images( 10 );
		$this->assertTrue( $this->shows() );
	}

	public function test_shown_after_a_bulk_run_of_five() {
		ReviewRequest::record_bulk_run(
			array(
				'status' => 'done',
				'done'   => 4,
			)
		);
		$this->assertFalse( $this->shows() );

		ReviewRequest::record_bulk_run(
			array(
				'status' => 'done',
				'done'   => 5,
			)
		);
		$this->assertTrue( $this->shows() );
	}

	public function test_never_in_the_first_week() {
		update_option( ReviewRequest::INSTALLED_OPTION, time() - 6 * DAY_IN_SECONDS );
		$this->make_images( 10 );
		$this->assertFalse( $this->shows() );
	}

	public function test_only_on_its_screens_and_for_admins() {
		$this->make_images( 10 );

		set_current_screen( 'edit-post' );
		$this->assertFalse( $this->shows() );

		set_current_screen( 'dashboard' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertFalse( $this->shows() );
	}

	public function test_dismissal_is_per_user() {
		$this->make_images( 10 );
		update_user_meta( get_current_user_id(), Notices::OPTION_PREFIX . 'review_request_dismissed', 'yes' );
		$this->assertFalse( $this->shows() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertTrue( $this->shows() );
	}

	public function test_hidden_next_to_an_offer() {
		$this->make_images( 10 );
		add_filter(
			'aimg_admin_notices',
			function ( $notices ) {
				$notices[] = array(
					'id'   => 'test_sale',
					'type' => 'promotional',
				);
				return $notices;
			}
		);

		$ids = wp_list_pluck( $this->notices->get_displayable_notices(), 'id' );
		$this->assertContains( 'test_sale', $ids );
		$this->assertNotContains( 'review_request', $ids );
	}
}
