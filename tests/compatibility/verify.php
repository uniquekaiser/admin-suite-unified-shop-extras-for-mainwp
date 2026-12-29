<?php
/** Exercise the packaged connector's binder, native Dashboard signer and real Child. */
use MainWP\Dashboard\MainWP_Connect;
use MainWP\Dashboard\MainWP_DB;
use Synergetic\MainWPProducts\MainWP\ProductRequest;
use Synergetic\MainWPProducts\MainWP\SiteInventory;

if ( ! defined( 'MAINWP_PACKAGE_FIXTURE' ) || 'local' !== wp_get_environment_type() ) {
	exit( 1 );
}
[ $dir, $slug, $version, $mode ] = $args;
$product = preg_replace( '/-lite$/', '', $slug );
$prefix = 'synergetic_' . str_replace( '-', '_', $product );
$pro = $slug === $product;
$eligible = 'normal' === $mode;
$edition = $pro ? 'pro' : 'lite';
$check = static function ( $ok, $message ) {
	if ( ! $ok ) {
		WP_CLI::error( $message );
	}
};
wp_set_current_user( 1 );
foreach ( [ 'list-sites', 'get-status', 'onboard-site', 'get-setting', 'update-setting' ] as $name ) {
	$check( wp_get_ability( 'synergetic-mainwp-products/' . $name ) !== null, 'Missing ability ' . $name );
}
$child = (object) [
	'id' => 1,
	'url' => 'https://' . $dir . '.test',
	'adminname' => 'qa_admin',
	'privkey' => base64_encode( file_get_contents( '/tmp/key.pem' ) ),
];
MainWP_DB::instance()->update_website_option( $child, 'support_advanced_sign', 1 );
$sign = static function ( $operation, $value = '', $checksum = '', $advanced = true ) use ( $child, $product ) {
	$bind = static fn( $data ) => 'settings' === $operation
		? ProductRequest::settings( $data, $product, $value, $checksum )
		: ( in_array( $operation, [ 'list_modules_v1', 'set_module_v1', 'get_field_v1', 'update_field_v1' ], true )
			? ProductRequest::management( $data, $product, $operation, $value )
			: ProductRequest::bind( $data, $product, $operation, $value ) );
	add_filter( 'mainwp_get_post_data_authed', $bind );
	try {
		parse_str( MainWP_Connect::get_post_data_authed( $child, 'extra_execution', [], [ 'verify_signature' => $advanced ] ), $post );
		return $post;
	} finally {
		remove_filter( 'mainwp_get_post_data_authed', $bind );
	}
};
$send = static function ( $post ) use ( $prefix, $dir, $check ) {
	$proc = proc_open( [ PHP_BINARY, '-d', 'memory_limit=512M', '/inputs/child.php' ],
		[ [ 'pipe', 'r' ], [ 'pipe', 'w' ], STDERR ], $io, '/tmp/' . $dir );
	fwrite( $io[0], http_build_query( $post ) );
	fclose( $io[0] );
	$body = stream_get_contents( $io[1] );
	fclose( $io[1] );
	$check( 0 === proc_close( $proc ), 'WordPress Child process failed' );
	if ( ! preg_match( '~<mainwp>([^<]+)</mainwp>~', $body, $capture ) ) {
		return [];
	}
	$raw = base64_decode( $capture[1], true );
	$check( is_string( $raw ) && ! str_contains( $raw, 'fixture-activation-key' ) && ! str_contains( $raw, 'qa-child@example.test' ), 'Credential leak' );
	$response = json_decode( $raw, true, 24, JSON_THROW_ON_ERROR );
	return $response[ $prefix ] ?? [];
};
$status = static function () use ( $sign, $send, $check, $edition, $product, $version ) {
	$reply = $send( $sign( 'status_v1' ) );
	$data = $reply['result'] ?? [];
	$inventory = [ 'active_edition' => $edition, $edition => [ 'version' => $version ] ];
	$check( null !== SiteInventory::normalizeStatus( $data, $product, $inventory, time() ), 'Unusable signed status: ' . ( $reply['code'] ?? 'missing or incompatible' ) );
	return $data;
};
$data = $status();
if ( 'unified-shop-extras' === $product ) {
	$check( $eligible === $data['woocommerce_eligible'], 'WooCommerce eligibility mismatch' );
}
$check( $data['capabilities']['license_activation'] === ( $pro && $eligible ), 'Incorrect license capability' );
$license = static fn() => $sign( 'activate_license_v1', 'fixture-activation-key' );
$read = static fn() => $send( $sign( 'settings', null ) );
if ( ! $pro || ! $eligible ) {
	$check( str_ends_with( $send( $license() )['code'] ?? '', '_activation_unavailable' ), 'Expected activation refusal' );
	$check( 'mainwp_setting_unavailable' === ( $read()['code'] ?? '' ), 'Expected setting refusal' );
	$check( $status()['license'] === $data['license'], 'Refused activation changed license' );
	WP_CLI::line( 'MAINWP_REFUSAL_OK' );
	return;
}
$unsigned = $license();
unset( $unsigned['mainwpsignature'], $unsigned['mainwpsignature_adv'], $unsigned['data_signature'] );
$check( empty( $send( $unsigned )['result'] ), 'Unsigned activation accepted' );
$child->adminname = 'qa_subscriber';
$check( empty( $send( $license() )['result'] ), 'Subscriber activation accepted' );
$child->adminname = 'qa_admin';
$legacy = $sign( 'activate_license_v1', 'fixture-activation-key', '', false );
$check( str_ends_with( $send( $legacy )['code'] ?? '', '_forbidden' ), 'Legacy signature accepted' );
$tampered = $license();
$tampered[ $prefix . '_license_key' ] = 'fixture-altered';
$check( str_ends_with( $send( $tampered )['code'] ?? '', '_invalid_binding' ), 'Payload binding missing' );
$check( ! $status()['license']['entitlement_active'], 'Refusal changed entitlement' );
$invalid = $send( $sign( 'activate_license_v1', 'fixture-refused' ) );
$check( str_ends_with( $invalid['code'] ?? '', '_license_rejected' ), 'Provider rejection missing' );
$check( ! $status()['license']['entitlement_active'], 'Rejected key granted entitlement' );
$valid = $license();
$reply = $send( $valid );
$check( ! empty( $reply['result']['license']['entitlement_active'] ), 'Synthetic activation failed: ' . ( $reply['code'] ?? 'unknown' ) );
$check( empty( $send( $valid )['result'] ), 'Signed activation replay accepted' );
$check( str_ends_with( $send( $license() )['code'] ?? '', '_existing_license' ), 'Existing license overwritten' );
$check( $status()['license']['entitlement_active'], 'No independent entitlement' );
$before = $read();
$field = 'admin-suite' === $product ? 'enable_row_actions' : 'sale_price_polish';
$check( ( $before['result']['field'] ?? null ) === $field, 'Missing pilot setting: ' . ( $before['code'] ?? 'unknown' ) );
$original = $before['result']['value'];
$changed = $sign( 'settings', ! $original, $before['result']['checksum'] );
$changed[ $prefix . '_setting' ] = 'unexpected';
$check( str_ends_with( $send( $changed )['code'] ?? '', '_invalid_binding' ), 'Modified setting accepted' );
$check( $read() === $before, 'Refused setting changed state' );
$write = static fn( $value, $current ) => $send( $sign( 'settings', $value, $current['result']['checksum'] ) );
$check( ( $write( ! $original, $before )['result']['value'] ?? null ) === ! $original, 'Setting update failed' );
$check( 'mainwp_setting_stale' === ( $write( $original, $before )['code'] ?? '' ), 'Stale write accepted' );
$after = $read();
$check( $after['result']['value'] === ! $original, 'Changed setting not persisted' );
$write( $original, $after );
$check( ( $read()['result']['value'] ?? null ) === $original, 'Setting restore failed' );
if ( method_exists( ProductRequest::class, 'management' ) ) {
	$list = static fn() => $send( $sign( 'list_modules_v1' ) );
	$reply = $list();
	// Earlier stable products have no module contract. Never downgrade a current candidate.
	if ( isset( $reply['result'] ) || getenv( 'MAINWP_REQUIRE_MODULES' ) ) {
		$module = $product === 'admin-suite' ? 'content-duplicator' : 'product-presentation';
		$check( true === ( $reply['result']['modules'][ $module ]['enabled'] ?? null ), 'Missing module: ' . ( $reply['code'] ?? 'unavailable' ) );
		$off = $module . ':0:' . $reply['result']['checksum'];
		$tampered = $sign( 'set_module_v1', $off );
		$tampered[ $prefix . '_setting' ] = 'unknown:0:' . $reply['result']['checksum'];
		$check( empty( $send( $tampered )['ok'] ) && $list() === $reply, 'Module binding failure' );
		$check( ! empty( $send( $sign( 'set_module_v1', $off ) )['ok'] ), 'Module disable failed' );
		$disabled = $list()['result'];
		$check( false === $disabled['modules'][ $module ]['enabled'], 'Module not disabled' );
		$check( empty( $send( $sign( 'set_module_v1', $off ) )['ok'] ), 'Stale module write' );
		$send( $sign( 'set_module_v1', $module . ':1:' . $disabled['checksum'] ) );
		$check( $list() === $reply, 'Module not restored' );
		$check( empty( $send( $sign( 'get_field_v1', 'license_key' ) )['ok'] ), 'Nonportable read' );
		foreach ( $reply['result']['modules'][ $module ]['fields'] as $field ) {
			$current = $send( $sign( 'get_field_v1', $field ) )['result'] ?? [];
			$check( is_bool( $current['value'] ?? null ) && $current['field'] === $field, 'Unsupported advertised field ' . $field );
			$changed = $send( $sign( 'update_field_v1', $field . ':' . (int) ! $current['value'] . ':' . $current['checksum'] ) );
			$check( ( $changed['result']['value'] ?? null ) === ! $current['value'], 'Named update failed ' . $field );
			$send( $sign( 'update_field_v1', $field . ':' . (int) $current['value'] . ':' . $changed['result']['checksum'] ) );
			$check( ( $send( $sign( 'get_field_v1', $field ) )['result']['value'] ?? null ) === $current['value'], 'Named restore failed ' . $field );
		}
		WP_CLI::line( 'MODULES_OK' );
	}
}
WP_CLI::line( 'MAINWP_PRO_OK' );
