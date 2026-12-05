<?php
/**
 * AWS Signature Version 4.
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP;

defined( 'ABSPATH' ) || exit;

/**
 * Signs requests to AWS APIs (used for Amazon SES) without the AWS SDK.
 *
 * @link https://docs.aws.amazon.com/IAM/latest/UserGuide/create-signed-request.html
 */
class Aws_Signer {

	/**
	 * Access key ID.
	 *
	 * @var string
	 */
	private $access_key;

	/**
	 * Secret access key.
	 *
	 * @var string
	 */
	private $secret_key;

	/**
	 * Region, e.g. us-east-1.
	 *
	 * @var string
	 */
	private $region;

	/**
	 * Service, e.g. ses.
	 *
	 * @var string
	 */
	private $service;

	/**
	 * Constructor.
	 *
	 * @param string $access_key Access key ID.
	 * @param string $secret_key Secret access key.
	 * @param string $region     Region.
	 * @param string $service    Service name.
	 */
	public function __construct( $access_key, $secret_key, $region, $service ) {
		$this->access_key = $access_key;
		$this->secret_key = $secret_key;
		$this->region     = $region;
		$this->service    = $service;
	}

	/**
	 * Sign a request and return the headers to send.
	 *
	 * @param string $method   HTTP method.
	 * @param string $url      Full URL (query strings are supported).
	 * @param array  $headers  Headers to sign (name => value). Host is added.
	 * @param string $body     Request body.
	 * @param int    $time     Unix time to sign with. Defaults to now.
	 * @return array<string, string> Headers including Authorization and X-Amz-Date.
	 */
	public function sign( $method, $url, array $headers, $body, $time = 0 ) {
		$time      = $time ? $time : time();
		$amz_date  = gmdate( 'Ymd\THis\Z', $time );
		$date      = gmdate( 'Ymd', $time );
		$parts     = wp_parse_url( $url );
		$path      = isset( $parts['path'] ) && '' !== $parts['path'] ? $parts['path'] : '/';
		$query     = isset( $parts['query'] ) ? $parts['query'] : '';
		$headers   = array_merge( array( 'host' => $parts['host'] ), $headers, array( 'x-amz-date' => $amz_date ) );
		$canonical = array();

		foreach ( $headers as $name => $value ) {
			$canonical[ strtolower( $name ) ] = preg_replace( '/\s+/', ' ', trim( (string) $value ) );
		}
		ksort( $canonical );

		$canonical_headers = '';
		foreach ( $canonical as $name => $value ) {
			$canonical_headers .= $name . ':' . $value . "\n";
		}
		$signed_headers = implode( ';', array_keys( $canonical ) );

		$canonical_request = implode(
			"\n",
			array(
				strtoupper( $method ),
				$this->encode_path( $path ),
				$this->canonical_query( $query ),
				$canonical_headers,
				$signed_headers,
				hash( 'sha256', $body ),
			)
		);

		$scope          = $date . '/' . $this->region . '/' . $this->service . '/aws4_request';
		$string_to_sign = "AWS4-HMAC-SHA256\n" . $amz_date . "\n" . $scope . "\n" . hash( 'sha256', $canonical_request );

		$key       = hash_hmac( 'sha256', $date, 'AWS4' . $this->secret_key, true );
		$key       = hash_hmac( 'sha256', $this->region, $key, true );
		$key       = hash_hmac( 'sha256', $this->service, $key, true );
		$key       = hash_hmac( 'sha256', 'aws4_request', $key, true );
		$signature = hash_hmac( 'sha256', $string_to_sign, $key );

		unset( $headers['host'] );
		$headers['X-Amz-Date'] = $amz_date;
		unset( $headers['x-amz-date'] );
		$headers['Authorization'] = sprintf(
			'AWS4-HMAC-SHA256 Credential=%s/%s, SignedHeaders=%s, Signature=%s',
			$this->access_key,
			$scope,
			$signed_headers,
			$signature
		);

		return $headers;
	}

	/**
	 * URI-encode each path segment.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	private function encode_path( $path ) {
		return implode( '/', array_map( 'rawurlencode', array_map( 'rawurldecode', explode( '/', $path ) ) ) );
	}

	/**
	 * Canonical query string: sorted, each key and value URI-encoded.
	 *
	 * @param string $query Raw query string.
	 * @return string
	 */
	private function canonical_query( $query ) {
		if ( '' === $query ) {
			return '';
		}
		$pairs = array();
		foreach ( explode( '&', $query ) as $pair ) {
			$bits    = explode( '=', $pair, 2 );
			$pairs[] = array( rawurlencode( rawurldecode( $bits[0] ) ), rawurlencode( rawurldecode( isset( $bits[1] ) ? $bits[1] : '' ) ) );
		}
		usort(
			$pairs,
			static function ( $a, $b ) {
				return strcmp( $a[0], $b[0] ) ? strcmp( $a[0], $b[0] ) : strcmp( $a[1], $b[1] );
			}
		);
		return implode(
			'&',
			array_map(
				static function ( $p ) {
					return $p[0] . '=' . $p[1];
				},
				$pairs
			)
		);
	}
}
