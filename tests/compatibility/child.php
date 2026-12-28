<?php
// Run a fresh WordPress request with the actual Child dispatcher and signature checks.
// CLI simulates TLS termination. There is no external transport in this test.
if ( PHP_SAPI !== 'cli' || ! preg_match( '~/tmp/child[0-9]+$~', getcwd() ) ) {
	exit( 1 );
}
$_SERVER['HTTP_HOST'] = basename( getcwd() ) . '.test';
$_SERVER['SERVER_NAME'] = $_SERVER['HTTP_HOST'];
$_SERVER['SERVER_PORT'] = 443;
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
parse_str( stream_get_contents( STDIN ), $_POST );
$_REQUEST = $_POST;
require getcwd() . '/index.php';
