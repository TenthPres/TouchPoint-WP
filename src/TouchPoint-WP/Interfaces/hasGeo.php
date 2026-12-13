<?php
/**
 * @package TouchPointWP
 */

namespace tp\TouchPointWP\Interfaces;

use tp\TouchPointWP\Geo;

if ( ! defined('ABSPATH')) {
	exit(1);
}


/**
 * For classes that have geographic attributes, or potential geographic attributes
 */
interface hasGeo
{

	/**
	 * Indicates whether a map of a *single* item can be displayed.
	 *
	 * @return bool
	 */
	public function hasGeo(): bool;

	/**
	 * Returns a Geo object, or null if not viable.
	 *
	 * @param string $type 'loc' for navigator location, or 'ip' for ip address location
     *
     * @see Geo
	 *
	 * @return ?Geo
	 */
	public function getGeo(string $type = "unknown"): ?Geo;

	/**
	 * Get the name of the location.
	 *
	 * @return ?string
	 */
	public function locationName(): ?string;
}