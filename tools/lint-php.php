<?php
/**
 * Syntax-check every PHP file shipped with the plugin.
 *
 * @package RAN_Shop_Teaser_For_Ecwid
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- Standalone CLI process; WordPress and its filesystem API are not loaded.

$ran_shop_teaser_for_ecwid_root      = dirname( __DIR__ );
$ran_shop_teaser_for_ecwid_skip_dirs = array( '.git', 'node_modules', 'vendor' );
$ran_shop_teaser_for_ecwid_errors    = array();
$ran_shop_teaser_for_ecwid_iterator  = new RecursiveIteratorIterator(
	new RecursiveDirectoryIterator( $ran_shop_teaser_for_ecwid_root, FilesystemIterator::SKIP_DOTS )
);

foreach ( $ran_shop_teaser_for_ecwid_iterator as $ran_shop_teaser_for_ecwid_file ) {
	$ran_shop_teaser_for_ecwid_relative_path = ltrim( str_replace( $ran_shop_teaser_for_ecwid_root, '', $ran_shop_teaser_for_ecwid_file->getPathname() ), DIRECTORY_SEPARATOR );
	$ran_shop_teaser_for_ecwid_path_parts    = explode( DIRECTORY_SEPARATOR, $ran_shop_teaser_for_ecwid_relative_path );

	if ( array_intersect( $ran_shop_teaser_for_ecwid_skip_dirs, $ran_shop_teaser_for_ecwid_path_parts ) || 'php' !== $ran_shop_teaser_for_ecwid_file->getExtension() ) {
		continue;
	}

	$ran_shop_teaser_for_ecwid_process = proc_open(
		array( PHP_BINARY, '-l', $ran_shop_teaser_for_ecwid_file->getPathname() ),
		array(
			1 => array( 'pipe', 'w' ),
			2 => array( 'pipe', 'w' ),
		),
		$ran_shop_teaser_for_ecwid_pipes
	);

	if ( ! is_resource( $ran_shop_teaser_for_ecwid_process ) ) {
		$ran_shop_teaser_for_ecwid_errors[] = 'Could not start PHP lint for ' . $ran_shop_teaser_for_ecwid_relative_path;
		continue;
	}

	$ran_shop_teaser_for_ecwid_output      = stream_get_contents( $ran_shop_teaser_for_ecwid_pipes[1] ) . stream_get_contents( $ran_shop_teaser_for_ecwid_pipes[2] );
	$ran_shop_teaser_for_ecwid_exit_status = proc_close( $ran_shop_teaser_for_ecwid_process );

	if ( 0 !== $ran_shop_teaser_for_ecwid_exit_status ) {
		$ran_shop_teaser_for_ecwid_errors[] = trim( $ran_shop_teaser_for_ecwid_output );
	}
}

if ( $ran_shop_teaser_for_ecwid_errors ) {
	fwrite( STDERR, implode( PHP_EOL, $ran_shop_teaser_for_ecwid_errors ) . PHP_EOL );
	exit( 1 );
}

fwrite( STDOUT, "PHP syntax check passed.\n" );
