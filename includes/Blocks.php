<?php
/**
 * Block registration for RAN Shop Teaser for Ecwid.
 *
 * @package RAN_Shop_Teaser_For_Ecwid
 */

namespace RAN\ShopTeaserForEcwid;

use RAN\ShopTeaserForEcwid\Commerce\Ecwid\RestController;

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
		register_block_type( RAN_SHOP_TEASER_FOR_ECWID_PLUGIN_DIR . 'build/blocks/shop-teaser-for-ecwid' );

		if ( is_admin() ) {
			wp_add_inline_script(
				generate_block_asset_handle( 'ran/shop-teaser-for-ecwid', 'editorScript' ),
				'window.ranShopTeaserForEcwid = ' . wp_json_encode( array( 'canRefresh' => RestController::can_refresh() ) ) . ';',
				'before'
			);
		}
	}
}
