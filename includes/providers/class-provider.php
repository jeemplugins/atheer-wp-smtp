<?php
/**
 * Base mailer provider.
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP\Providers;

defined( 'ABSPATH' ) || exit;

/**
 * A way of delivering email: SMTP, or an email service's API.
 */
abstract class Provider {

	/**
	 * Machine name, e.g. "brevo".
	 *
	 * @return string
	 */
	abstract public function slug();

	/**
	 * Display name.
	 *
	 * @return string
	 */
	abstract public function label();

	/**
	 * One-line description shown in the setup wizard.
	 *
	 * @return string
	 */
	abstract public function description();

	/**
	 * Settings fields this provider needs, keyed by setting key.
	 *
	 * @return array<string, array>
	 */
	abstract public function fields();

	/**
	 * Setting keys that must be filled in before this provider can send.
	 *
	 * @return string[]
	 */
	public function required_fields() {
		return array();
	}

	/**
	 * Labels of required settings that are missing.
	 *
	 * @param array $settings Effective settings.
	 * @return string[]
	 */
	public function missing_fields( array $settings ) {
		$missing = array();
		$fields  = $this->fields();
		foreach ( $this->required_fields() as $key ) {
			if ( ! isset( $settings[ $key ] ) || '' === trim( (string) $settings[ $key ] ) ) {
				$missing[] = isset( $fields[ $key ]['label'] ) ? $fields[ $key ]['label'] : $key;
			}
		}
		return $missing;
	}

	/**
	 * DNS advice for the domain check.
	 *
	 * @param array $settings Settings.
	 * @return array{spf?: string[], dkim?: string[], spf_domain?: string} SPF includes the
	 *               provider needs, DKIM selectors it uses, and the domain SPF applies to
	 *               when it is not the From domain.
	 */
	public function dns_hints( array $settings ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Used by subclasses.
		return array();
	}
}
