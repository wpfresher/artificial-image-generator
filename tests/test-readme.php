<?php
/**
 * The WordPress.org readme.
 *
 * @package ArtificialImageGenerator
 */

/**
 * WordPress.org cuts off sections that are too long.
 */
class Test_Readme extends AIMG_TestCase {

	/**
	 * Words per section. WordPress.org shows custom sections as part of the description.
	 *
	 * @return array
	 */
	private function words() {
		$own    = array( 'Installation', 'Frequently Asked Questions', 'Screenshots', 'Changelog', 'Upgrade Notice' );
		$readme = file_get_contents( dirname( __DIR__ ) . '/readme.txt' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$parts  = preg_split( '/^==\s*([^=].*?)\s*==\s*$/m', str_replace( "\r\n", "\n", $readme ), -1, PREG_SPLIT_DELIM_CAPTURE );
		$count  = count( $parts );
		$words  = array( 'Description' => 0 );

		for ( $i = 1; $i < $count; $i += 2 ) {
			$name           = in_array( $parts[ $i ], $own, true ) ? $parts[ $i ] : 'Description';
			$words[ $name ] = ( $words[ $name ] ?? 0 ) + count( preg_split( '/\s+/', trim( $parts[ $i + 1 ] ), -1, PREG_SPLIT_NO_EMPTY ) );
		}

		return $words;
	}

	/**
	 * Sections stay under the limits.
	 */
	public function test_section_lengths() {
		$limits = array(
			'Description'                => 2500,
			'Installation'               => 2500,
			'Screenshots'                => 2500,
			'Frequently Asked Questions' => 5000,
			'Changelog'                  => 5000,
		);
		$words  = $this->words();

		foreach ( $limits as $section => $limit ) {
			$this->assertGreaterThan( 0, $words[ $section ] );
			$this->assertLessThan( $limit, $words[ $section ], $section );
		}
	}
}
