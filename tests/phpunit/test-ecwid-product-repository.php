<?php
/**
 * Product repository caching and fallback tests.
 *
 * @package RAN_Ecwid_Shop_Teaser
 */

use RAN\EcwidShopTeaser\Commerce\Ecwid\ProductRepository;

require_once dirname( __DIR__ ) . '/stubs/class-ran-ecwid-shop-teaser-fake-ecwid-api.php';

/**
 * Checks caching, fallbacks and empty categories against stand-in Ecwid answers.
 */
class RAN_Ecwid_Shop_Teaser_Product_Repository_Test extends WP_UnitTestCase {
	const ATTRIBUTES = array(
		'categoryId' => 7,
		'limit'      => 4,
	);

	/**
	 * Response returned for Ecwid product requests.
	 *
	 * @var array<string,mixed>
	 */
	private $response;

	/**
	 * Supply credentials and replace the Ecwid API with a controlled response.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		if ( ! class_exists( 'Ecwid_Api_V3' ) ) {
			class_alias( RAN_Ecwid_Shop_Teaser_Fake_Ecwid_Api::class, 'Ecwid_Api_V3' );
			class_alias( RAN_Ecwid_Shop_Teaser_Fake_Ecwid_Api::class, 'EcwidPlatform' );
		}

		RAN_Ecwid_Shop_Teaser_Fake_Ecwid_Api::$result        = false;
		RAN_Ecwid_Shop_Teaser_Fake_Ecwid_Api::$latest_result = null;

		add_filter(
			'ran_ecwid_shop_teaser_store_id',
			static function () {
				return 123;
			}
		);
		add_filter(
			'ran_ecwid_shop_teaser_token',
			static function () {
				return 'test-token';
			}
		);
		add_filter(
			'pre_http_request',
			function () {
				return $this->response;
			}
		);
	}

	/**
	 * Build an Ecwid API response.
	 *
	 * @param string $body Response body.
	 * @param int    $status HTTP status code.
	 * @return array<string,mixed>
	 */
	private function response( $body, $status = 200 ) {
		return array(
			'headers'  => array(),
			'body'     => $body,
			'response' => array(
				'code'    => $status,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * Build a response with one product.
	 *
	 * @param bool $in_stock Whether the product is in stock.
	 * @return array<string,mixed>
	 */
	private function product_response( $in_stock = true ) {
		return $this->response(
			(string) wp_json_encode(
				array(
					'items' => array(
						array(
							'id'       => 1,
							'name'     => 'Poster',
							'enabled'  => true,
							'inStock'  => $in_stock,
							'imageUrl' => 'https://example.com/poster.jpg',
							'url'      => 'https://example.com/poster/',
						),
					),
					'total' => 1,
				)
			)
		);
	}

	/**
	 * Responses in which Ecwid has nothing for visitors to buy.
	 *
	 * @return array<string,array{0:bool}>
	 */
	public function empty_answers() {
		return array(
			'no products returned'  => array( false ),
			'only sold-out product' => array( true ),
		);
	}

	/**
	 * Remove sold-out products, including from the copy used when Ecwid fails.
	 *
	 * @dataProvider empty_answers
	 *
	 * @param bool $sold_out Whether Ecwid returns the sold-out product.
	 * @return void
	 */
	public function test_empty_category_replaces_the_last_good_products( $sold_out ) {
		$repository     = new ProductRepository();
		$this->response = $this->product_response();
		$this->assertCount( 1, $repository->refresh_product_cards( self::ATTRIBUTES )['products'] );

		$this->response = $sold_out ? $this->product_response( false ) : $this->response( '{"items":[],"total":0}' );
		$result         = $repository->refresh_product_cards( self::ATTRIBUTES );
		$this->assertSame( array(), $result['products'] );
		$this->assertStringContainsString( 'no products to show', $result['message'] );

		$cached = $repository->get_product_cards( self::ATTRIBUTES );
		$this->assertSame( 'fresh-cache', $cached['source'] );
		$this->assertSame( array(), $cached['products'] );
		$this->assertStringContainsString( 'no products to show', $cached['message'] );

		$this->response = $this->response( '', 503 );
		$this->assertSame( array(), $repository->refresh_product_cards( self::ATTRIBUTES )['products'] );
	}

	/**
	 * Requested times to keep products, and the times they should be kept.
	 *
	 * @return array<string,array{0:int,1:int}>
	 */
	public function cache_times() {
		return array(
			'too short' => array( 1, MINUTE_IN_SECONDS ),
			'allowed'   => array( 600, 600 ),
			'too long'  => array( WEEK_IN_SECONDS, DAY_IN_SECONDS ),
		);
	}

	/**
	 * Keep saved products for a minute at least and a day at most.
	 *
	 * @dataProvider cache_times
	 *
	 * @param int $requested Seconds in the block's settings.
	 * @param int $expected Seconds that products should be kept.
	 * @return void
	 */
	public function test_saved_products_expire_within_a_day( $requested, $expected ) {
		global $wpdb;
		$this->response = $this->product_response();

		( new ProductRepository() )->get_product_cards( array( 'cacheTtl' => $requested ) + self::ATTRIBUTES );

		$expires = (int) $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name REGEXP '^_transient_timeout_ran_ecwid_shop_teaser_fresh_[0-9a-f]{32}$'" );
		$this->assertEqualsWithDelta( time() + $expected, $expires, 5 );
	}

	/**
	 * Load products again instead of using a copy saved under the earlier name.
	 *
	 * @return void
	 */
	public function test_products_saved_under_the_earlier_name_are_not_used() {
		$query = array(
			'store_id'         => 123,
			'category'         => 7,
			'limit'            => 4,
			'show_unavailable' => false,
		);
		set_transient( 'ran_ecwid_shop_teaser_' . md5( (string) wp_json_encode( $query ) ), array( array( 'name' => 'Old poster' ) ), DAY_IN_SECONDS );
		$this->response = $this->product_response();

		$result = ( new ProductRepository() )->get_product_cards( self::ATTRIBUTES );

		$this->assertSame( 'ecwid', $result['source'] );
		$this->assertSame( 'Poster', $result['products'][0]['name'] );
	}

	/**
	 * Unusable Ecwid answers.
	 *
	 * @return array<string,array{0:string,1:int}>
	 */
	public function failures() {
		return array(
			'server error'     => array( '', 503 ),
			'invalid JSON'     => array( 'not json', 200 ),
			'no list of items' => array( '{"errorMessage":"Try later"}', 200 ),
		);
	}

	/**
	 * Keep showing the last good products when Ecwid fails.
	 *
	 * @dataProvider failures
	 *
	 * @param string $body Response body.
	 * @param int    $status HTTP status code.
	 * @return void
	 */
	public function test_failure_keeps_the_last_good_products( $body, $status ) {
		$repository     = new ProductRepository();
		$this->response = $this->product_response();
		$repository->refresh_product_cards( self::ATTRIBUTES );

		$this->response = $this->response( $body, $status );
		$result         = $repository->refresh_product_cards( self::ATTRIBUTES );

		$this->assertSame( 'last-good-cache', $result['source'] );
		$this->assertSame( 'Poster', $result['products'][0]['name'] );
	}

	/**
	 * Reserve filter-provided products for failures, not for an empty category.
	 *
	 * @return void
	 */
	public function test_empty_category_does_not_show_fallback_products() {
		add_filter(
			'ran_ecwid_shop_teaser_static_fallback_products',
			static function () {
				return array(
					array(
						'id'        => 9,
						'name'      => 'Fallback',
						'image_url' => 'https://example.com/fallback.jpg',
						'url'       => 'https://example.com/fallback/',
					),
				);
			}
		);
		$repository = new ProductRepository();

		$this->response = $this->response( '{"items":[],"total":0}' );
		$empty          = $repository->refresh_product_cards( self::ATTRIBUTES );
		$this->assertSame( array(), $empty['products'] );

		$this->response = $this->response( '', 503 );
		$failed         = $repository->refresh_product_cards( self::ATTRIBUTES );
		$this->assertSame( 'filter-fallback', $failed['source'] );
		$this->assertSame( array( 'Fallback' ), wp_list_pluck( $failed['products'], 'name' ) );
	}

	/**
	 * Answers from the Ecwid plugin when the direct request isn't available.
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	public function plugin_answers() {
		$sold_out = '{"id":1,"name":"Poster","enabled":true,"inStock":false,"imageUrl":"https://example.com/poster.jpg","url":"https://example.com/poster/"}';

		return array(
			'empty category'               => array( '{"items":[],"total":0}', 'ecwid' ),
			'whole category sold out'      => array( '{"items":[' . $sold_out . '],"total":1}', 'ecwid' ),
			'more products than the limit' => array( '{"items":[' . $sold_out . '],"total":9}', 'last-good-cache' ),
		);
	}

	/**
	 * Trust the Ecwid plugin only when its answer covers the whole category.
	 *
	 * @dataProvider plugin_answers
	 *
	 * @param string $answer Result from the Ecwid plugin.
	 * @param string $source Expected product source.
	 * @return void
	 */
	public function test_plugin_answer_is_used_when_direct_requests_are_off( $answer, $source ) {
		$repository     = new ProductRepository();
		$this->response = $this->product_response();
		$repository->refresh_product_cards( self::ATTRIBUTES );

		add_filter( 'ran_ecwid_shop_teaser_token', '__return_empty_string', 20 );
		RAN_Ecwid_Shop_Teaser_Fake_Ecwid_Api::$result = json_decode( $answer );
		$result                                       = $repository->refresh_product_cards( self::ATTRIBUTES );

		$this->assertSame( $source, $result['source'] );
		$this->assertCount( 'ecwid' === $source ? 0 : 1, $result['products'] );
	}

	/**
	 * Keep the last good products when a direct request fails, whatever the Ecwid plugin says.
	 *
	 * The plugin's answer can be out of date, and leaves out some unavailable products.
	 *
	 * @return void
	 */
	public function test_plugin_answer_does_not_hide_a_failed_direct_request() {
		$repository     = new ProductRepository();
		$this->response = $this->product_response();
		$repository->refresh_product_cards( self::ATTRIBUTES );

		$this->response                               = $this->response( '', 503 );
		RAN_Ecwid_Shop_Teaser_Fake_Ecwid_Api::$result = json_decode( '{"items":[],"total":0}' );

		$this->assertSame( 'last-good-cache', $repository->refresh_product_cards( self::ATTRIBUTES )['source'] );
	}

	/**
	 * Get the latest products on a refresh when the Ecwid plugin still holds old ones.
	 *
	 * @return void
	 */
	public function test_refresh_replaces_products_saved_by_the_ecwid_plugin() {
		$product = '{"items":[{"id":1,"name":"%s","imageUrl":"https://example.com/poster.jpg","url":"https://example.com/poster/"}],"total":1}';

		add_filter( 'ran_ecwid_shop_teaser_token', '__return_empty_string', 20 );
		RAN_Ecwid_Shop_Teaser_Fake_Ecwid_Api::$result        = json_decode( sprintf( $product, 'Old poster' ) );
		RAN_Ecwid_Shop_Teaser_Fake_Ecwid_Api::$latest_result = json_decode( sprintf( $product, 'New poster' ) );
		$repository = new ProductRepository();

		$this->assertSame( 'Old poster', $repository->get_product_cards( self::ATTRIBUTES )['products'][0]['name'] );
		$this->assertSame( 'New poster', $repository->refresh_product_cards( self::ATTRIBUTES )['products'][0]['name'] );
	}

	/**
	 * Limit how long the Ecwid plugin's own request can hold up a visitor's page.
	 *
	 * @return void
	 */
	public function test_ecwid_plugin_requests_are_short_on_public_pages() {
		$this->response = $this->product_response();
		$repository     = new ProductRepository();

		$repository->refresh_product_cards( self::ATTRIBUTES );
		$this->assertSame( 3, RAN_Ecwid_Shop_Teaser_Fake_Ecwid_Api::$timeout );
		$this->assertFalse( has_filter( 'http_request_args' ) );

		set_current_screen( 'edit-post' );
		$repository->refresh_product_cards( self::ATTRIBUTES );
		$this->assertSame( 10, RAN_Ecwid_Shop_Teaser_Fake_Ecwid_Api::$timeout );
	}

	/**
	 * Say what's left to set up, without claiming that a request failed.
	 *
	 * @return void
	 */
	public function test_unfinished_setup_is_not_reported_as_a_failed_request() {
		add_filter( 'ran_ecwid_shop_teaser_token', '__return_empty_string', 20 );

		$this->assertStringStartsWith( 'Activate and configure', ( new ProductRepository() )->get_product_cards( self::ATTRIBUTES )['message'] );
	}

	/**
	 * Explain an empty category to editors and show visitors nothing.
	 *
	 * @return void
	 */
	public function test_empty_category_message_is_only_for_editors() {
		$this->response = $this->response( '{"items":[],"total":0}' );
		$block          = '<!-- wp:ran/ecwid-shop-teaser {"categoryId":7} /-->';

		wp_set_current_user( 0 );
		$this->assertSame( '', trim( do_blocks( $block ) ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertStringContainsString( 'no products to show', do_blocks( $block ) );
	}
}
