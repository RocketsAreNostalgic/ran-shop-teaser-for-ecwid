<?php
/**
 * Product repository caching and fallback tests.
 *
 * @package RAN_Shop_Teaser_For_Ecwid
 */

use RAN\ShopTeaserForEcwid\Commerce\Ecwid\ProductRepository;

require_once dirname( __DIR__ ) . '/stubs/class-ran-shop-teaser-for-ecwid-fake-ecwid-api.php';

/**
 * Checks caching, fallbacks and empty categories against stand-in Ecwid answers.
 */
class RAN_Shop_Teaser_For_Ecwid_Product_Repository_Test extends WP_UnitTestCase {
	const ATTRIBUTES = array(
		'categoryId' => 7,
		'limit'      => 4,
	);

	/**
	 * Response returned for Ecwid product requests.
	 *
	 * @var array<string,mixed>|WP_Error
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
			class_alias( RAN_Shop_Teaser_For_Ecwid_Fake_Ecwid_Api::class, 'Ecwid_Api_V3' );
			class_alias( RAN_Shop_Teaser_For_Ecwid_Fake_Ecwid_Api::class, 'EcwidPlatform' );
		}

		RAN_Shop_Teaser_For_Ecwid_Fake_Ecwid_Api::$result        = false;
		RAN_Shop_Teaser_For_Ecwid_Fake_Ecwid_Api::$latest_result = null;

		add_filter(
			'ran_shop_teaser_for_ecwid_store_id',
			static function () {
				return 123;
			}
		);
		add_filter(
			'ran_shop_teaser_for_ecwid_token',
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
	 * Keep products for five minutes, even if a saved block or an editor that's still open has the old setting.
	 *
	 * @return void
	 */
	public function test_products_are_always_kept_for_five_minutes() {
		global $wpdb;
		$this->response = $this->product_response();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$requests = array(
			'block'   => static function () {
				return do_blocks( '<!-- wp:ran/shop-teaser-for-ecwid {"categoryId":1,"cacheTtl":86400} /-->' );
			},
			'preview' => static function () {
				$request = new WP_REST_Request( 'POST', '/ran-shop-teaser-for-ecwid/v1/preview' );
				$request->set_body_params(
					array(
						'categoryId' => 2,
						'cacheTtl'   => 86400,
					)
				);

				return (string) wp_json_encode( rest_do_request( $request )->get_data() );
			},
		);

		foreach ( $requests as $name => $request ) {
			$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%ran_shop_teaser_for_ecwid_fresh_%'" );
			$this->assertStringContainsString( 'Poster', $request(), $name );

			$expires = (int) $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name LIKE '%transient_timeout_ran_shop_teaser_for_ecwid_fresh_%'" );
			$this->assertEqualsWithDelta( time() + 5 * MINUTE_IN_SECONDS, $expires, 5, $name );
		}
	}

	/**
	 * Descriptions that Ecwid may have for a photo of a product named "Poster", and the ones to use.
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	public function photo_descriptions() {
		return array(
			'none'             => array( '', '' ),
			'same as the name' => array( 'Poster', '' ),
			'different'        => array( 'A sailboat at dusk', 'A sailboat at dusk' ),
		);
	}

	/**
	 * Leave a photo's description empty when it would only repeat the product's name.
	 *
	 * @dataProvider photo_descriptions
	 *
	 * @param string $description Description from Ecwid.
	 * @param string $expected Description to use.
	 * @return void
	 */
	public function test_photo_description_does_not_repeat_the_name( $description, $expected ) {
		$this->response = $this->product_response();
		$answer         = json_decode( $this->response['body'], true );

		$answer['items'][0]['media'] = array( 'images' => array( array( 'alt' => $description ) ) );
		$this->response['body']      = (string) wp_json_encode( $answer );

		$html = do_blocks( '<!-- wp:ran/shop-teaser-for-ecwid {"categoryId":7} /-->' );
		$this->assertStringContainsString( 'alt="' . $expected . '"', $html );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$request = new WP_REST_Request( 'POST', '/ran-shop-teaser-for-ecwid/v1/preview' );
		$request->set_param( 'categoryId', 7 );
		$this->assertSame( $expected, rest_do_request( $request )->get_data()['products'][0]['image_alt'] );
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
	 * Supply one backup product, named after the reason, for every category except 8.
	 *
	 * @param array<int,array<string,mixed>> $products Backup products.
	 * @param array<string,mixed>            $query Normalized query.
	 * @param array<string,mixed>            $attributes Block attributes.
	 * @param string                         $reason Why the filter is running.
	 * @return array<int,array<string,mixed>>
	 */
	public function backup_products( $products, $query, $attributes, $reason ) {
		return 8 === $query['category'] ? $products : array(
			array(
				'name'      => 'Backup, ' . $reason,
				'image_url' => 'https://example.com/backup.jpg',
				'url'       => 'https://example.com/backup/',
			),
		);
	}

	/**
	 * Ecwid answers that leave the grid empty, and the reason the filter should get.
	 *
	 * @return array<string,array{0:string,1:int,2:string}>
	 */
	public function empty_grids() {
		return array(
			'outage'         => array( '', 503, 'unavailable' ),
			'empty category' => array( '{"items":[],"total":0}', 200, 'empty' ),
			'sold out'       => array( '{"items":[{"id":1,"name":"Poster","inStock":false,"imageUrl":"https://example.com/poster.jpg","url":"https://example.com/poster/"}],"total":1}', 200, 'empty' ),
		);
	}

	/**
	 * Show backup products whenever the grid would be empty, and never save them.
	 *
	 * @dataProvider empty_grids
	 *
	 * @param string $body Response body.
	 * @param int    $status HTTP status code.
	 * @param string $reason Expected reason.
	 * @return void
	 */
	public function test_backup_products_fill_an_empty_grid( $body, $status, $reason ) {
		add_filter( 'ran_shop_teaser_for_ecwid_backup_products', array( $this, 'backup_products' ), 10, 4 );
		$repository     = new ProductRepository();
		$this->response = $this->response( $body, $status );

		// The second answer comes from the saved result of the first.
		for ( $view = 1; $view <= 2; $view++ ) {
			$result = $repository->get_product_cards( self::ATTRIBUTES );
			$this->assertSame( 'backup-products', $result['source'] );
			$this->assertSame( array( 'Backup, ' . $reason ), wp_list_pluck( $result['products'], 'name' ) );
		}

		$this->assertSame( array(), $repository->get_product_cards( array( 'categoryId' => 8 ) + self::ATTRIBUTES )['products'] );

		remove_filter( 'ran_shop_teaser_for_ecwid_backup_products', array( $this, 'backup_products' ) );
		$this->assertSame( array(), $repository->get_product_cards( self::ATTRIBUTES )['products'] );

		add_filter( 'ran_shop_teaser_for_ecwid_backup_products', array( $this, 'backup_products' ), 10, 4 );
		$this->response = $this->product_response();
		$this->assertSame( array( 'Poster' ), wp_list_pluck( $repository->refresh_product_cards( self::ATTRIBUTES )['products'], 'name' ) );
	}

	/**
	 * Mistakes that code supplying backup products could make.
	 *
	 * @return array<string,array{0:mixed}>
	 */
	public function mistakes() {
		$card = array(
			'name'      => 'Backup',
			'image_url' => 'https://example.com/backup.jpg',
			'url'       => 'https://example.com/backup/',
		);

		return array(
			'nothing'           => array( null ),
			'text'              => array( 'Backup' ),
			'an object'         => array( (object) $card ),
			'one bare product'  => array( $card ),
			'a missing address' => array( array( array_diff_key( $card, array( 'url' => '' ) ) ) ),
			'a list as a name'  => array( array( array( 'name' => array( 'Backup' ) ) + $card ) ),
			'disabled'          => array( array( array( 'enabled' => false ) + $card ) ),
			'an object as name' => array( array( array( 'name' => new stdClass() ) + $card ) ),
		);
	}

	/**
	 * Leave the grid empty when supplied products can't be used.
	 *
	 * @dataProvider mistakes
	 *
	 * @param mixed $supplied What the code returns.
	 * @return void
	 */
	public function test_unusable_backup_products_leave_the_grid_empty( $supplied ) {
		add_filter(
			'ran_shop_teaser_for_ecwid_backup_products',
			static function () use ( $supplied ) {
				return $supplied;
			}
		);
		$this->response = $this->response( '{"items":[],"total":0}' );

		$result = ( new ProductRepository() )->get_product_cards( self::ATTRIBUTES );

		$this->assertSame( array(), $result['products'] );
		$this->assertStringContainsString( 'no products to show', $result['message'] );
	}

	/**
	 * Show no more backup products than the block's limit, without counting ones that can't be used.
	 *
	 * @return void
	 */
	public function test_backup_products_respect_the_limit() {
		add_filter(
			'ran_shop_teaser_for_ecwid_backup_products',
			static function () {
				$cards = array( array( 'name' => 'No address' ) );

				for ( $number = 1; $number <= 6; $number++ ) {
					$cards[] = array(
						'name'      => 'Backup ' . $number,
						'image_url' => 'https://example.com/backup.jpg',
						'url'       => 'https://example.com/backup/',
					);
				}

				return $cards;
			}
		);
		$this->response = $this->response( '{"items":[],"total":0}' );

		$result = ( new ProductRepository() )->get_product_cards( self::ATTRIBUTES );

		$this->assertSame( array( 'Backup 1', 'Backup 2', 'Backup 3', 'Backup 4' ), wp_list_pluck( $result['products'], 'name' ) );
	}

	/**
	 * Never show disabled products, and show sold-out ones only when the block shows unavailable products.
	 *
	 * @return void
	 */
	public function test_disabled_products_never_show() {
		$url = '';
		add_filter(
			'pre_http_request',
			static function ( $response, $args, $request_url ) use ( &$url ) {
				$url = $request_url;

				return $response;
			},
			20,
			3
		);
		$items = array();

		foreach ( array( array( 'Off', false, true ), array( 'Off and sold out', false, false ), array( 'Sold out', true, false ), array( 'Poster', true, true ) ) as $index => $product ) {
			$items[] = array(
				'id'       => $index + 1,
				'name'     => $product[0],
				'enabled'  => $product[1],
				'inStock'  => $product[2],
				'imageUrl' => 'https://example.com/poster.jpg',
				'url'      => 'https://example.com/poster/',
			);
		}

		$this->response = $this->response( (string) wp_json_encode( array( 'items' => $items ) ) );
		$repository     = new ProductRepository();

		$this->assertSame( array( 'Poster' ), wp_list_pluck( $repository->get_product_cards( self::ATTRIBUTES )['products'], 'name' ) );

		$result = $repository->get_product_cards( array( 'showUnavailable' => true ) + self::ATTRIBUTES );
		$this->assertSame( array( 'Sold out', 'Poster' ), wp_list_pluck( $result['products'], 'name' ) );

		// Ecwid leaves disabled products out itself, so they don't use up the limit.
		$this->assertStringContainsString( 'enabled=true', $url );
		$this->assertStringNotContainsString( 'inStock', explode( '&responseFields', $url )[0] );
	}

	/**
	 * Show backup products in a block that was saved with the old switch turned off, and say so in the editor.
	 *
	 * @return void
	 */
	public function test_old_block_shows_backup_products_and_the_editor_says_so() {
		add_filter( 'ran_shop_teaser_for_ecwid_backup_products', array( $this, 'backup_products' ), 10, 4 );
		$this->response = $this->response( '{"items":[],"total":0}' );

		wp_set_current_user( 0 );
		$html = do_blocks( '<!-- wp:ran/shop-teaser-for-ecwid {"categoryId":7,"staticFallbackEnabled":false,"fallbackMode":"last-good-cache-static"} /-->' );
		$this->assertStringContainsString( 'Backup, empty', $html );
		$this->assertStringNotContainsString( 'supplied by code', $html );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$request = new WP_REST_Request( 'POST', '/ran-shop-teaser-for-ecwid/v1/preview' );
		$request->set_param( 'categoryId', 7 );
		$data = rest_do_request( $request )->get_data();
		$this->assertSame( 'Backup, empty', $data['products'][0]['name'] );
		$this->assertStringStartsWith( 'These products are backups, supplied by code on your site. This category', $data['message'] );

		// With `WP_DEBUG` on, people who can edit posts see the same message on the page.
		$this->assertStringContainsString( $data['message'], html_entity_decode( do_blocks( '<!-- wp:ran/shop-teaser-for-ecwid {"categoryId":7} /-->' ), ENT_QUOTES ) );

		// WordPress's own errors don't always end with a period, so the reason comes last.
		$this->response = new WP_Error( 'http_request_failed', 'Connection timed out' );
		$request->set_param( 'limit', 3 );
		$this->assertStringEndsWith( 'on your site. Direct Ecwid REST request failed: Connection timed out', rest_do_request( $request )->get_data()['message'] );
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

		add_filter( 'ran_shop_teaser_for_ecwid_token', '__return_empty_string', 20 );
		RAN_Shop_Teaser_For_Ecwid_Fake_Ecwid_Api::$result = json_decode( $answer );
		$result = $repository->refresh_product_cards( self::ATTRIBUTES );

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

		$this->response                                   = $this->response( '', 503 );
		RAN_Shop_Teaser_For_Ecwid_Fake_Ecwid_Api::$result = json_decode( '{"items":[],"total":0}' );

		$this->assertSame( 'last-good-cache', $repository->refresh_product_cards( self::ATTRIBUTES )['source'] );
	}

	/**
	 * Get the latest products on a refresh when the Ecwid plugin still holds old ones.
	 *
	 * @return void
	 */
	public function test_refresh_replaces_products_saved_by_the_ecwid_plugin() {
		$product = '{"items":[{"id":1,"name":"%s","imageUrl":"https://example.com/poster.jpg","url":"https://example.com/poster/"}],"total":1}';

		add_filter( 'ran_shop_teaser_for_ecwid_token', '__return_empty_string', 20 );
		RAN_Shop_Teaser_For_Ecwid_Fake_Ecwid_Api::$result        = json_decode( sprintf( $product, 'Old poster' ) );
		RAN_Shop_Teaser_For_Ecwid_Fake_Ecwid_Api::$latest_result = json_decode( sprintf( $product, 'New poster' ) );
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
		$this->assertSame( 3, RAN_Shop_Teaser_For_Ecwid_Fake_Ecwid_Api::$timeout );
		$this->assertFalse( has_filter( 'http_request_args' ) );

		set_current_screen( 'edit-post' );
		$repository->refresh_product_cards( self::ATTRIBUTES );
		$this->assertSame( 10, RAN_Shop_Teaser_For_Ecwid_Fake_Ecwid_Api::$timeout );
	}

	/**
	 * Say what's left to set up, without claiming that a request failed.
	 *
	 * @return void
	 */
	public function test_unfinished_setup_is_not_reported_as_a_failed_request() {
		add_filter( 'ran_shop_teaser_for_ecwid_token', '__return_empty_string', 20 );

		$this->assertStringStartsWith( 'Activate and configure', ( new ProductRepository() )->get_product_cards( self::ATTRIBUTES )['message'] );
	}

	/**
	 * Explain an empty category to editors and show visitors nothing.
	 *
	 * @return void
	 */
	public function test_empty_category_message_is_only_for_editors() {
		$this->response = $this->response( '{"items":[],"total":0}' );
		$block          = '<!-- wp:ran/shop-teaser-for-ecwid {"categoryId":7} /-->';

		wp_set_current_user( 0 );
		$this->assertSame( '', trim( do_blocks( $block ) ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertStringContainsString( 'no products to show', do_blocks( $block ) );
	}
}
