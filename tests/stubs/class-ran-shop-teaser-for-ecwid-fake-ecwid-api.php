<?php
/**
 * Stand-in for the official Ecwid plugin's API class.
 *
 * @package RAN_Shop_Teaser_For_Ecwid
 */

/**
 * Returns a controlled result in place of the Ecwid plugin's product search.
 */
class RAN_Shop_Teaser_For_Ecwid_Fake_Ecwid_Api {
	/**
	 * Result of the next search. The Ecwid plugin returns false when it fails.
	 *
	 * @var object|false
	 */
	public static $result = false;

	/**
	 * Result to give once the products cache has been cleared, or null to keep the one above.
	 *
	 * @var object|null
	 */
	public static $latest_result = null;

	/**
	 * Seconds that the last search would have waited for Ecwid.
	 *
	 * @var int
	 */
	public static $timeout = 0;

	/**
	 * Stand in for the Ecwid plugin's method that marks its saved products as out of date.
	 *
	 * @return void
	 */
	public static function invalidate_products_cache_from() {
		self::$result = self::$latest_result ?? self::$result;
	}

	/**
	 * Search products, ignoring the search parameters.
	 *
	 * @return object|false
	 */
	public function search_products() {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress applies this filter to every request.
		self::$timeout = apply_filters( 'http_request_args', array( 'timeout' => 10 ), 'https://app.ecwid.com/' )['timeout'];

		return self::$result;
	}
}
