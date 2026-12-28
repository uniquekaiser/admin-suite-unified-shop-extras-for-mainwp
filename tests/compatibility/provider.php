<?php
/** Synthetic license responses. Only loaded in the network-isolated disposable child. */
if ( ! defined( 'MAINWP_PACKAGE_FIXTURE' ) || 'local' !== wp_get_environment_type() ) {
	exit;
}

add_filter(
	'pre_http_request',
	static function ( $response, $args, $url ) {
		if ( 'https://synergetic.dev/wp-json/licensor/product/active/1' !== $url ) {
			return $response;
		}
		update_option( 'as_mainwp_fixture_attempts', 1 + (int) get_option( 'as_mainwp_fixture_attempts' ), false );
		$cipher = static function ( string $value, string $password ): string {
			return base64_encode( openssl_encrypt( '11' . $value . '22', 'aes-256-cbc', hash( 'sha256', $password, true ), OPENSSL_RAW_DATA, substr( strtoupper( md5( $password ) ), 0, 16 ) ) );
		};
		$password = ( new ReflectionClass( Admin_Suite_Pro_Base::class ) )->getConstant( 'ENCRYPTION_KEY' );
		$raw = base64_decode( $args['body'], true );
		$body = openssl_decrypt( $raw, 'aes-256-cbc', hash( 'sha256', $password, true ), OPENSSL_RAW_DATA, substr( strtoupper( md5( $password ) ), 0, 16 ) );
		$payload = json_decode( substr( $body, 2, -2 ), true );
		$valid = 'qa-child@example.test' === ( $payload['email'] ?? null ) && site_url() === ( $payload['domain'] ?? null )
			&& 'fixture-activation-key' === ( $payload['license_key'] ?? null );
		$license = (object) [ 'is_valid' => true, 'expire_date' => '2099-12-31', 'support_end' => '2099-12-31' ];
		$reply = $valid
			? [ 'status' => true, 'msg' => 'fixture valid', 'data' => $cipher( serialize( $license ), site_url() ) ]
			: [ 'status' => false, 'msg' => 'fixture rejected', 'data' => null ];
		return [ 'headers' => [], 'body' => $cipher( wp_json_encode( $reply ), $password ), 'response' => [ 'code' => 200, 'message' => 'OK' ], 'cookies' => [] ];
	},
	10,
	3
);

add_filter( 'pre_http_request', static function ( $pre, $request, $url ) {
	if ( ! str_ends_with( (string) wp_parse_url( $url, PHP_URL_PATH ), '/product/active/2' ) ) {
		return $pre;
	}
	$crypt = static function ( string $password ): array {
		return [ hash( 'sha256', $password, true ), substr( strtoupper( md5( $password ) ), 0, 16 ) ];
	};
	// Mirror the product's shipped provider encoding with fixture credentials.
	$adapter = new ReflectionClass( Unified_Shop_Extras_Pro_Base::class );
	[$key, $iv] = $crypt( $adapter->getConstant( 'ENCRYPTION_KEY' ) );
	$decoded = openssl_decrypt( base64_decode( $request['body'], true ), 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
	$body = json_decode( substr( (string) $decoded, 2, -2 ), true );
	if ( 'fixture-provider-unavailable' === ( $body['license_key'] ?? '' ) ) {
		return new WP_Error( 'fixture_unavailable' );
	}
	$valid = 'fixture-activation-key' === ( $body['license_key'] ?? '' )
		&& 'qa-child@example.test' === ( $body['email'] ?? '' )
		&& site_url() === ( $body['domain'] ?? '' )
		&& 'unified-shop-extras' === ( $body['product_base'] ?? '' );
	$response = [ 'status' => $valid, 'msg' => 'Synthetic provider receipt' ];
	if ( $valid ) {
		[$key, $iv] = $crypt( site_url() );
		$record = (object) [ 'is_valid' => true, 'expire_date' => 'unlimited', 'license_title' => 'Fixture license' ];
		$response['data'] = base64_encode( openssl_encrypt( '00' . serialize( $record ) . '00', 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv ) );
	}

	return [ 'response' => [ 'code' => 200 ], 'body' => wp_json_encode( $response ) ];
}, 10, 3 );
