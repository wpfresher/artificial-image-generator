<?php
/**
 * Admin notices and offers.
 *
 * @package ArtificialImageGenerator
 */

use ArtificialImageGenerator\Admin\Notices;

/**
 * The offers shipped with the plugin.
 *
 * @covers \ArtificialImageGenerator\Admin\Notices
 */
class Test_Notices extends AIMG_TestCase {

	/**
	 * Every offer ends, links to the shop with its code, and is only for people who can buy.
	 */
	public function test_offers_are_complete() {
		$notices = new Notices();

		foreach ( $notices->get_notices() as $notice ) {
			$this->assertSame( 'promotional', $notice['type'] );
			$this->assertMatchesRegularExpression( '/^\d{4}-\d\d-\d\d$/', $notice['start_date'] );
			$this->assertGreaterThan( $notice['start_date'], $notice['end_date'] );
			wp_parse_str( wp_parse_url( $notice['button_url'], PHP_URL_QUERY ), $query );
			$this->assertStringContainsString( $query['discount'], $notice['description'] );
		}
	}

	/**
	 * An offer shows between its dates, to administrators, until it is dismissed.
	 */
	public function test_offer_dates_and_dismissal() {
		$notices = new Notices();
		$offer   = $notices->get_notices()[0];
		$running = array(
			'start_date' => wp_date( 'Y-m-d' ),
			'end_date'   => wp_date( 'Y-m-d' ),
		) + $offer;
		$ended   = array( 'end_date' => wp_date( 'Y-m-d', time() - DAY_IN_SECONDS ) ) + $running;
		$later   = array( 'start_date' => wp_date( 'Y-m-d', time() + DAY_IN_SECONDS ) ) + $running;

		wp_set_current_user( $this->admin_id );
		$this->assertTrue( $notices->should_display_notice( $running ) );
		$this->assertFalse( $notices->should_display_notice( $ended ) );
		$this->assertFalse( $notices->should_display_notice( $later ) );

		update_user_meta( $this->admin_id, Notices::OPTION_PREFIX . $offer['id'] . '_dismissed', 'yes' );
		$this->assertFalse( $notices->should_display_notice( $running ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertFalse( $notices->should_display_notice( $running ) );
	}
}
