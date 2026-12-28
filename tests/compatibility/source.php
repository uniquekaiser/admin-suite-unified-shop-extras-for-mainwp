<?php
/** Test the actual package source predicate in a licensed WordPress installation. */
use Synergetic\MainWPProducts\MainWP\PackageDelivery;

if ( ! defined( 'MAINWP_PACKAGE_FIXTURE' ) || 'local' !== wp_get_environment_type() ) {
	exit( 1 );
}
[ $slug, $version, $expect ] = $args;
$src = '/tmp/dashboard/wp-content/plugins/admin-suite-unified-shop-extras-for-mainwp/src/';
require_once $src . 'Release/PublisherCatalog.php';
require_once $src . 'MainWP/SiteInventory.php';
require_once $src . 'MainWP/PackageDelivery.php';
$source = PackageDelivery::proSource( $slug );
$expected = 'ready' === $expect ? [ 'directory' => WP_PLUGIN_DIR . '/' . $slug, 'version' => $version ] : null;
if ( $source !== $expected ) {
	WP_CLI::error( 'Pro source readiness mismatch for ' . $slug . ' (' . $expect . ')' );
}
WP_CLI::line( 'MAINWP_SOURCE_OK' );
