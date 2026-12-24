<?php

namespace ArtificialImageGenerator\Stock;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * A provider that searches other libraries. Its photos are imported, credited
 * and recognized as photos of the library they come from.
 *
 * @since 2.1.0
 * @package ArtificialImageGenerator
 */
interface AggregateInterface extends ProviderInterface {

	/**
	 * The library and photo ID behind one of this provider's photo IDs.
	 *
	 * @param string $photo_id Photo ID.
	 *
	 * @return string[]|null Provider ID and photo ID, or null when unknown.
	 */
	public function resolve( $photo_id );
}
