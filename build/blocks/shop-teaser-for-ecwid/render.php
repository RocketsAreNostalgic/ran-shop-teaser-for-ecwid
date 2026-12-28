<?php
/**
 * Template that WordPress includes to render the ran/shop-teaser-for-ecwid block.
 *
 * @package RAN_Shop_Teaser_For_Ecwid
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Block attributes, which WordPress defines before it includes this file.
 *
 * @var array<string, mixed> $attributes
 */

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The renderer escapes dynamic values and returns complete block markup.
echo \RAN\ShopTeaserForEcwid\Commerce\Rendering\EcwidProductGrid::render( $attributes );
