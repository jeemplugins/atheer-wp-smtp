<?php
/**
 * Any SMTP server.
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP\Providers;

defined( 'ABSPATH' ) || exit;

/**
 * Sends through any SMTP server using WordPress's bundled PHPMailer.
 */
class Smtp extends Provider {

	/**
	 * {@inheritDoc}
	 */
	public function slug() {
		return 'smtp';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label() {
		return __( 'Other SMTP', 'atheer-smtp' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'Any SMTP server: your host, Zoho, Gmail or Microsoft 365 app passwords, and more.', 'atheer-smtp' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function fields() {
		return array(
			'smtp_host'       => array(
				'type'        => 'host',
				'default'     => '',
				'label'       => __( 'SMTP host', 'atheer-smtp' ),
				'placeholder' => 'smtp.example.com',
			),
			'smtp_encryption' => array(
				'type'    => 'select',
				'default' => 'tls',
				'label'   => __( 'Encryption', 'atheer-smtp' ),
				'choices' => array(
					'tls'  => __( 'TLS (STARTTLS, usually port 587)', 'atheer-smtp' ),
					'ssl'  => __( 'SSL (usually port 465)', 'atheer-smtp' ),
					'none' => __( 'None (not recommended)', 'atheer-smtp' ),
				),
			),
			'smtp_port'       => array(
				'type'    => 'number',
				'default' => 587,
				'min'     => 1,
				'max'     => 65535,
				'label'   => __( 'Port', 'atheer-smtp' ),
			),
			'smtp_autotls'    => array(
				'type'    => 'checkbox',
				'default' => true,
				'label'   => __( 'Upgrade to TLS automatically when the server offers it', 'atheer-smtp' ),
			),
			'smtp_auth'       => array(
				'type'    => 'checkbox',
				'default' => true,
				'label'   => __( 'Log in to the server (authentication)', 'atheer-smtp' ),
			),
			'smtp_username'   => array(
				'type'    => 'text',
				'default' => '',
				'label'   => __( 'Username', 'atheer-smtp' ),
			),
			'smtp_password'   => array(
				'type'    => 'secret',
				'default' => '',
				'label'   => __( 'Password', 'atheer-smtp' ),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function required_fields() {
		return array( 'smtp_host', 'smtp_port' );
	}

	/**
	 * Point PHPMailer at the SMTP server.
	 *
	 * @param \PHPMailer\PHPMailer\PHPMailer $mailer   Mailer.
	 * @param array                          $settings Effective settings.
	 */
	public function configure( $mailer, array $settings ) {
		$mailer->isSMTP();
		$mailer->Host        = (string) $settings['smtp_host']; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		$mailer->Port        = (int) $settings['smtp_port']; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		$mailer->SMTPSecure  = in_array( $settings['smtp_encryption'], array( 'ssl', 'tls' ), true ) ? $settings['smtp_encryption'] : ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		$mailer->SMTPAutoTLS = 'none' === $settings['smtp_encryption'] ? ! empty( $settings['smtp_autotls'] ) : true; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		$mailer->SMTPAuth    = ! empty( $settings['smtp_auth'] ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		$mailer->Timeout     = 20; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.

		if ( $mailer->SMTPAuth ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
			$mailer->Username = (string) $settings['smtp_username']; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
			$mailer->Password = (string) $settings['smtp_password']; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		}
	}
}
