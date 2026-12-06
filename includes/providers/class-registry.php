<?php
/**
 * Provider registry.
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP\Providers;

defined( 'ABSPATH' ) || exit;

/**
 * Knows every available provider.
 */
class Registry {

	/**
	 * Providers keyed by slug.
	 *
	 * @var array<string, Provider>|null
	 */
	private $providers = null;

	/**
	 * All providers, keyed by slug.
	 *
	 * @return array<string, Provider>
	 */
	public function all() {
		if ( null === $this->providers ) {
			$list = array( new Smtp(), new Brevo(), new Sendgrid(), new Mailgun(), new Amazon_Ses(), new Postmark(), new Gmail(), new Microsoft() );

			/**
			 * Filters the list of available mailer providers.
			 *
			 * @param Provider[] $list Provider instances.
			 */
			$list = apply_filters( 'atheer_smtp_providers', $list );

			$this->providers = array();
			foreach ( $list as $provider ) {
				if ( $provider instanceof Provider ) {
					$this->providers[ $provider->slug() ] = $provider;
				}
			}
		}
		return $this->providers;
	}

	/**
	 * One provider.
	 *
	 * @param string $slug Slug.
	 * @return Provider|null
	 */
	public function get( $slug ) {
		$all = $this->all();
		return isset( $all[ $slug ] ) ? $all[ $slug ] : null;
	}

	/**
	 * Slug => label, for select fields.
	 *
	 * @return array<string, string>
	 */
	public function choices() {
		return array_map(
			static function ( Provider $provider ) {
				return $provider->label();
			},
			$this->all()
		);
	}
}
