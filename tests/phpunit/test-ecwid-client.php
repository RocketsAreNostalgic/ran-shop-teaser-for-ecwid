<?php
/**
 * Direct Ecwid client tests.
 *
 * @package RAN_Shop_Teaser_For_Ecwid
 */

use RAN\ShopTeaserForEcwid\Commerce\Ecwid\Client;

/**
 * Checks what the API client says when it has no credentials.
 */
class RAN_Shop_Teaser_For_Ecwid_Ecwid_Client_Test extends WP_UnitTestCase {
	/**
	 * Force missing credentials without relying on an installed Ecwid plugin.
	 *
	 * @return int
	 */
	public function missing_store_id() {
		return 0;
	}

	/**
	 * Force missing credentials without relying on an installed Ecwid plugin.
	 *
	 * @return string
	 */
	public function missing_token() {
		return '';
	}

	/**
	 * Explain both supported credential sources before making a REST request.
	 *
	 * @return void
	 */
	public function test_missing_credentials_explains_both_supported_remedies() {
		add_filter( 'ran_shop_teaser_for_ecwid_store_id', array( $this, 'missing_store_id' ), PHP_INT_MAX );
		add_filter( 'ran_shop_teaser_for_ecwid_token', array( $this, 'missing_token' ), PHP_INT_MAX );

		$result = ( new Client() )->search_products( array() );

		remove_filter( 'ran_shop_teaser_for_ecwid_store_id', array( $this, 'missing_store_id' ), PHP_INT_MAX );
		remove_filter( 'ran_shop_teaser_for_ecwid_token', array( $this, 'missing_token' ), PHP_INT_MAX );

		$this->assertWPError( $result );
		$this->assertSame( 'ran_shop_teaser_for_ecwid_missing_credentials', $result->get_error_code() );
		$this->assertStringContainsString( 'Activate and configure the official Ecwid plugin', $result->get_error_message() );
		$this->assertStringContainsString( 'ran_shop_teaser_for_ecwid_store_id', $result->get_error_message() );
		$this->assertStringContainsString( 'ran_shop_teaser_for_ecwid_token', $result->get_error_message() );
	}

	/**
	 * Refuse redirects, and wait less on a visitor's page than in scheduled tasks and the admin area.
	 *
	 * @return void
	 */
	public function test_requests_refuse_redirects_and_limit_the_wait() {
		$requests = array();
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
			static function ( $response, $request ) use ( &$requests ) {
				$requests[] = $request;

				return new WP_Error( 'test', 'No answer.' );
			},
			10,
			2
		);

		( new Client() )->search_products( array() );
		add_filter( 'wp_doing_cron', '__return_true' );
		( new Client() )->search_products( array() );
		remove_filter( 'wp_doing_cron', '__return_true' );
		set_current_screen( 'edit-post' );
		( new Client() )->search_products( array() );

		$this->assertSame( array( 0, 0, 0 ), wp_list_pluck( $requests, 'redirection' ) );
		$this->assertSame( array( 3, 10, 10 ), wp_list_pluck( $requests, 'timeout' ) );
	}
}
