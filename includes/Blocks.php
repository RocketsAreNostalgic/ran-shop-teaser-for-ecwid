<?php
/**
 * Block registration for RAN Shop Teaser for Ecwid.
 *
 * @package RAN_Ecwid_Shop_Teaser
 */

namespace RAN\EcwidShopTeaser;

use RAN\EcwidShopTeaser\Commerce\Ecwid\RestController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the block from its built files.
 */
final class Blocks {
	/**
	 * Register the block, and tell its editor script whether this person can refresh products.
	 *
	 * @return void
	 */
	public static function register(): void {
		register_block_type( RAN_ECWID_SHOP_TEASER_PLUGIN_DIR . 'build/blocks/ecwid-shop-teaser' );

		if ( is_admin() ) {
			wp_add_inline_script(
				generate_block_asset_handle( 'ran/ecwid-shop-teaser', 'editorScript' ),
				'window.ranEcwidShopTeaser = ' . wp_json_encode( array( 'canRefresh' => RestController::can_refresh() ) ) . ';',
				'before'
			);
		}
	}
}
