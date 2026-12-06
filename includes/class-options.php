<?php
/**
 * Settings storage.
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP;

use Atheer_SMTP\Providers\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and saves plugin settings.
 *
 * Where a value comes from, highest priority first:
 * 1. A constant in wp-config.php, e.g. ATHEER_SMTP_SMTP_PASSWORD.
 * 2. On Multisite with the plugin network-activated: the network settings,
 *    unless the network allows sites to use their own and this site has.
 * 3. The site's own settings.
 * 4. Defaults.
 */
class Options {

	const OPTION          = 'atheer_smtp_settings';
	const NETWORK_OPTION  = 'atheer_smtp_network_settings';
	const CONSTANT_PREFIX = 'ATHEER_SMTP_';

	const SCOPE_SITE    = 'site';
	const SCOPE_NETWORK = 'network';

	/**
	 * Encryption helper.
	 *
	 * @var Crypto
	 */
	private $crypto;

	/**
	 * Provider registry.
	 *
	 * @var Registry
	 */
	private $registry;

	/**
	 * Constructor.
	 *
	 * @param Crypto   $crypto   Encryption helper.
	 * @param Registry $registry Provider registry.
	 */
	public function __construct( Crypto $crypto, Registry $registry ) {
		$this->crypto   = $crypto;
		$this->registry = $registry;
	}

	/**
	 * All field definitions: general fields plus every provider's fields.
	 *
	 * Each definition has: type (text|email|number|select|checkbox|secret),
	 * default, label, and optionally choices, help and group.
	 *
	 * @return array<string, array>
	 */
	public function fields() {
		$fields = array(
			'mailer'           => array(
				'type'    => 'select',
				'default' => '',
				'label'   => __( 'Mailer', 'atheer-smtp' ),
				'choices' => array( '' => __( 'Default (PHP mail)', 'atheer-smtp' ) ) + $this->registry->choices(),
				'group'   => 'general',
			),
			'from_email'       => array(
				'type'    => 'email',
				'default' => '',
				'label'   => __( 'From email', 'atheer-smtp' ),
				'help'    => __( 'The address emails are sent from. Use an address on a domain your mailer is allowed to send for.', 'atheer-smtp' ),
				'group'   => 'general',
			),
			'force_from_email' => array(
				'type'    => 'checkbox',
				'default' => true,
				'label'   => __( 'Always use this From email, even when another plugin sets its own', 'atheer-smtp' ),
				'group'   => 'general',
			),
			'from_name'        => array(
				'type'    => 'text',
				'default' => '',
				'label'   => __( 'From name', 'atheer-smtp' ),
				'group'   => 'general',
			),
			'force_from_name'  => array(
				'type'    => 'checkbox',
				'default' => false,
				'label'   => __( 'Always use this From name, even when another plugin sets its own', 'atheer-smtp' ),
				'group'   => 'general',
			),
			'return_path'      => array(
				'type'    => 'checkbox',
				'default' => true,
				'label'   => __( 'Send bounces to the From email (sets the Return-Path)', 'atheer-smtp' ),
				'group'   => 'general',
			),
		);

		$fields['log_enabled']        = array(
			'type'    => 'checkbox',
			'default' => true,
			'label'   => __( 'Keep a log of every email sent', 'atheer-smtp' ),
			'group'   => 'log',
		);
		$fields['log_store_body']     = array(
			'type'    => 'checkbox',
			'default' => true,
			'label'   => __( 'Save the content of each email, so it can be previewed and resent', 'atheer-smtp' ),
			'help'    => __( 'Security keys in links, such as password reset links, are always hidden.', 'atheer-smtp' ),
			'group'   => 'log',
		);
		$fields['log_retention_days'] = array(
			'type'    => 'number',
			'default' => 30,
			'min'     => 0,
			'max'     => 3650,
			'label'   => __( 'Delete log entries after (days)', 'atheer-smtp' ),
			'help'    => __( 'Use 0 to keep them forever.', 'atheer-smtp' ),
			'group'   => 'log',
		);

		$fields['backup_mailer']       = array(
			'type'    => 'select',
			'default' => '',
			'label'   => __( 'Backup mailer', 'atheer-smtp' ),
			'choices' => array( '' => __( 'None', 'atheer-smtp' ) ) + $this->registry->choices(),
			'help'    => __( 'Used straight away when the main mailer fails. Choose a different mailer from the main one, and fill in its settings below.', 'atheer-smtp' ),
			'group'   => 'delivery',
		);
		$fields['retry_attempts']      = array(
			'type'    => 'number',
			'default' => 2,
			'min'     => 0,
			'max'     => 5,
			'label'   => __( 'Retry failed emails', 'atheer-smtp' ),
			'help'    => __( 'How many more times to try a failed email: after 5 minutes, 15 minutes, 1 hour, 3 hours and 6 hours. Use 0 for no retries. Needs the email log, with content saved.', 'atheer-smtp' ),
			'group'   => 'delivery',
		);
		$fields['alert_email']         = array(
			'type'        => 'emails',
			'default'     => '',
			'label'       => __( 'Email alerts to', 'atheer-smtp' ),
			'placeholder' => 'you@example.com',
			'help'        => __( 'Separate several addresses with commas. Sent through the backup mailer too, when there is one.', 'atheer-smtp' ),
			'group'       => 'alerts',
		);
		$fields['alert_slack_webhook'] = array(
			'type'    => 'secret',
			'default' => '',
			'label'   => __( 'Slack webhook URL', 'atheer-smtp' ),
			'help'    => __( 'In Slack, create an app with an incoming webhook for the channel to post to.', 'atheer-smtp' ),
			'group'   => 'alerts',
		);
		$fields['alert_teams_webhook'] = array(
			'type'    => 'secret',
			'default' => '',
			'label'   => __( 'Microsoft Teams webhook URL', 'atheer-smtp' ),
			'help'    => __( 'In Teams, use the Workflows app: "Post to a channel when a webhook request is received".', 'atheer-smtp' ),
			'group'   => 'alerts',
		);
		$fields['alert_webhook']       = array(
			'type'    => 'secret',
			'default' => '',
			'label'   => __( 'Other webhook URL', 'atheer-smtp' ),
			'help'    => __( 'Receives a JSON POST for each failed email, for tools such as Zapier, Make or your own app.', 'atheer-smtp' ),
			'group'   => 'alerts',
		);
		$fields['summary_enabled']     = array(
			'type'    => 'checkbox',
			'default' => false,
			'label'   => __( 'Email a weekly summary of sent and failed emails', 'atheer-smtp' ),
			'group'   => 'alerts',
		);
		$fields['summary_email']       = array(
			'type'    => 'emails',
			'default' => '',
			'label'   => __( 'Send the summary to', 'atheer-smtp' ),
			'help'    => __( 'Leave blank to use the site admin email.', 'atheer-smtp' ),
			'group'   => 'alerts',
		);

		foreach ( $this->registry->all() as $provider ) {
			foreach ( $provider->fields() as $key => $field ) {
				$field['group'] = $provider->slug();
				$fields[ $key ] = $field;
			}
		}

		return $fields;
	}

	/**
	 * Defaults for every field.
	 *
	 * @return array<string, mixed>
	 */
	public function defaults() {
		return wp_list_pluck( $this->fields(), 'default' );
	}

	/**
	 * Whether the plugin is network-activated on a Multisite install.
	 *
	 * @return bool
	 */
	public function is_network_active() {
		if ( ! is_multisite() ) {
			return false;
		}
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return is_plugin_active_for_network( ATHEER_SMTP_BASENAME );
	}

	/**
	 * Whether network admins let each site use its own settings.
	 *
	 * @return bool
	 */
	public function sites_may_override() {
		$network = get_site_option( self::NETWORK_OPTION, array() );
		return is_array( $network ) && ! empty( $network['allow_site_override'] );
	}

	/**
	 * Whether the current site's admins may edit settings for this site.
	 *
	 * @return bool
	 */
	public function site_settings_editable() {
		return ! $this->is_network_active() || $this->sites_may_override();
	}

	/**
	 * The scope whose stored settings are in effect for the current site.
	 *
	 * @return string One of the SCOPE_* constants.
	 */
	public function active_scope() {
		if ( ! $this->is_network_active() ) {
			return self::SCOPE_SITE;
		}
		if ( $this->sites_may_override() ) {
			$site = get_option( self::OPTION, array() );
			if ( is_array( $site ) && ! empty( $site['mailer'] ) ) {
				return self::SCOPE_SITE;
			}
		}
		return self::SCOPE_NETWORK;
	}

	/**
	 * Raw stored values for a scope (secrets still encrypted).
	 *
	 * @param string $scope Scope.
	 * @return array
	 */
	public function stored( $scope ) {
		$value = self::SCOPE_NETWORK === $scope
			? get_site_option( self::NETWORK_OPTION, array() )
			: get_option( self::OPTION, array() );

		return is_array( $value ) ? $value : array();
	}

	/**
	 * Effective settings, with secrets decrypted.
	 *
	 * @param string|null $scope Scope to read, or null for the one in effect.
	 * @return array<string, mixed>
	 */
	public function get_all( $scope = null ) {
		if ( null === $scope ) {
			$scope = $this->active_scope();
		}

		$fields   = $this->fields();
		$settings = array_merge( $this->defaults(), array_intersect_key( $this->stored( $scope ), $fields ) );

		foreach ( $fields as $key => $field ) {
			if ( $this->is_constant( $key ) ) {
				$settings[ $key ] = $this->cast( constant( $this->constant_name( $key ) ), $field );
			} elseif ( 'secret' === $field['type'] ) {
				$settings[ $key ] = $this->crypto->decrypt( (string) $settings[ $key ] );
			}
		}

		// Tells OAuth providers where their tokens are kept. Never saved.
		$settings['_scope'] = $scope;

		return $settings;
	}

	/**
	 * A single effective setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public function get( $key ) {
		$all = $this->get_all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Name of the wp-config.php constant that overrides a setting.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	public function constant_name( $key ) {
		return self::CONSTANT_PREFIX . strtoupper( $key );
	}

	/**
	 * Whether a setting is fixed by a wp-config.php constant.
	 *
	 * @param string $key Setting key.
	 * @return bool
	 */
	public function is_constant( $key ) {
		return defined( $this->constant_name( $key ) );
	}

	/**
	 * Whether a secret has a value saved (without revealing it).
	 *
	 * @param string $key   Setting key.
	 * @param string $scope Scope.
	 * @return bool
	 */
	public function has_secret( $key, $scope ) {
		$stored = $this->stored( $scope );
		return ! empty( $stored[ $key ] );
	}

	/**
	 * Sanitize and save submitted values.
	 *
	 * Only keys present in $input are changed. A blank secret keeps the saved
	 * one, and settings fixed by constants are never written.
	 *
	 * @param array  $input Submitted values (unslashed).
	 * @param string $scope Scope to save to.
	 * @return array The stored values.
	 */
	public function save( array $input, $scope ) {
		$fields = $this->fields();
		$stored = $this->stored( $scope );

		foreach ( $fields as $key => $field ) {
			if ( $this->is_constant( $key ) ) {
				unset( $stored[ $key ] );
				continue;
			}

			if ( 'checkbox' === $field['type'] ) {
				// Checkboxes are only saved when their group was on the form.
				if ( isset( $input['_groups'] ) && in_array( $field['group'], (array) $input['_groups'], true ) ) {
					$stored[ $key ] = ! empty( $input[ $key ] );
				}
				continue;
			}

			if ( ! array_key_exists( $key, $input ) ) {
				continue;
			}

			if ( 'secret' === $field['type'] ) {
				$value = trim( (string) $input[ $key ] );
				if ( '' !== $value ) {
					$stored[ $key ] = $this->crypto->encrypt( $value );
				}
				continue;
			}

			$stored[ $key ] = $this->sanitize( $input[ $key ], $field );
		}

		if ( ! empty( $input['_clear'] ) ) {
			foreach ( (array) $input['_clear'] as $key ) {
				if ( isset( $fields[ $key ] ) && 'secret' === $fields[ $key ]['type'] ) {
					unset( $stored[ $key ] );
				}
			}
		}

		if ( self::SCOPE_NETWORK === $scope ) {
			if ( isset( $input['_groups'] ) && in_array( 'network', (array) $input['_groups'], true ) ) {
				$stored['allow_site_override'] = ! empty( $input['allow_site_override'] );
			}
			update_site_option( self::NETWORK_OPTION, $stored );
		} else {
			update_option( self::OPTION, $stored, false );
		}

		return $stored;
	}

	/**
	 * Remove a saved secret.
	 *
	 * @param string $key   Setting key.
	 * @param string $scope Scope.
	 */
	public function clear_secret( $key, $scope ) {
		$stored = $this->stored( $scope );
		unset( $stored[ $key ] );
		if ( self::SCOPE_NETWORK === $scope ) {
			update_site_option( self::NETWORK_OPTION, $stored );
		} else {
			update_option( self::OPTION, $stored, false );
		}
	}

	/**
	 * Sanitize one submitted value.
	 *
	 * @param mixed $value Raw value.
	 * @param array $field Field definition.
	 * @return mixed
	 */
	public function sanitize( $value, array $field ) {
		$value = is_scalar( $value ) ? (string) $value : '';

		switch ( $field['type'] ) {
			case 'email':
				return sanitize_email( $value );
			case 'number':
				$number = absint( $value );
				if ( isset( $field['min'] ) && $number < $field['min'] ) {
					$number = (int) $field['default'];
				}
				if ( isset( $field['max'] ) && $number > $field['max'] ) {
					$number = (int) $field['default'];
				}
				return $number;
			case 'select':
				return array_key_exists( $value, $field['choices'] ) ? $value : $field['default'];
			case 'emails':
				$valid = array_filter( array_map( 'sanitize_email', explode( ',', $value ) ) );
				return implode( ', ', array_unique( $valid ) );
			case 'host':
				// Host names and IP addresses only: letters, digits, dots, dashes, colons (IPv6), brackets.
				return preg_replace( '/[^A-Za-z0-9.\-:\[\]]/', '', sanitize_text_field( $value ) );
			default:
				return sanitize_text_field( $value );
		}
	}

	/**
	 * Cast a constant's value to the field's type.
	 *
	 * @param mixed $value Constant value.
	 * @param array $field Field definition.
	 * @return mixed
	 */
	private function cast( $value, array $field ) {
		switch ( $field['type'] ) {
			case 'checkbox':
				return (bool) $value;
			case 'number':
				return (int) $value;
			default:
				return (string) $value;
		}
	}
}
