<?php
// tests/bootstrap.php
$_tests_dir = getenv('WP_TESTS_DIR');
if ( ! $_tests_dir ) {
    $_tests_dir = sys_get_temp_dir() . '/wordpress-tests-lib';
}

if ( ! file_exists( $_tests_dir . '/includes/functions.php' ) ) {
    fwrite( STDERR, "Could not find WordPress tests files in ".$_tests_dir.".\n" );
    exit( 1 );
}

require_once $_tests_dir . '/includes/functions.php';

// Manually load the plugin being tested.
tests_add_filter( 'muplugins_loaded', function () {
    require dirname( __DIR__ ) . '/social-watermark-pro.php';
} );

require $_tests_dir . '/includes/bootstrap.php';

