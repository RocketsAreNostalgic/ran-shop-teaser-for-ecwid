<?php
/**
 * Constants that PHPStan can't see, because the plugin or WordPress sets them at runtime.
 *
 * @package RAN_Shop_Teaser_For_Ecwid
 */

define( 'RAN_SHOP_TEASER_FOR_ECWID_PLUGIN_DIR', dirname( __DIR__, 2 ) . '/' );
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress core constant, missing from the stubs.
define( 'MINUTE_IN_SECONDS', 60 );
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress core constant, missing from the stubs.
define( 'DAY_IN_SECONDS', 86400 );
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress core constant, missing from the stubs.
define( 'WEEK_IN_SECONDS', 604800 );
