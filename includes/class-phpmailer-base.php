<?php
/**
 * Picks the PHPMailer class to extend.
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'PHPMailer\PHPMailer\PHPMailer' ) && defined( 'WPINC' ) && file_exists( ABSPATH . WPINC . '/PHPMailer/PHPMailer.php' ) ) {
	require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
	require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
	require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
}

if ( ! class_exists( 'WP_PHPMailer', false ) && defined( 'WPINC' ) && file_exists( ABSPATH . WPINC . '/class-wp-phpmailer.php' ) ) {
	require_once ABSPATH . WPINC . '/class-wp-phpmailer.php';
}

// WordPress 6.8+ ships WP_PHPMailer, which translates PHPMailer's error messages. Keep that when it exists.
if ( class_exists( 'WP_PHPMailer', false ) ) {
	/**
	 * Base mailer class (WordPress 6.8 and later).
	 */
	class PHPMailer_Base extends \WP_PHPMailer {} // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound, Generic.Classes.DuplicateClassName.Found
} else {
	/**
	 * Base mailer class (before WordPress 6.8).
	 */
	class PHPMailer_Base extends \PHPMailer\PHPMailer\PHPMailer {} // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound, Generic.Classes.DuplicateClassName.Found
}
