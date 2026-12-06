<?php
/**
 * Plugin Name:       Atheer SMTP
 * Plugin URI:        https://jeemplugins.com/atheer-smtp
 * Description:       Send WordPress email reliably through any SMTP server or an email provider API such as Brevo, SendGrid, Mailgun, Amazon SES or Postmark, or sign in with Google or Microsoft 365.
 * Version:           0.2.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            jeemplugins
 * Author URI:        https://jeemplugins.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       atheer-smtp
 *
 * @package Atheer_SMTP
 */

defined( 'ABSPATH' ) || exit;

define( 'ATHEER_SMTP_VERSION', '0.2.0' );
define( 'ATHEER_SMTP_FILE', __FILE__ );
define( 'ATHEER_SMTP_DIR', plugin_dir_path( __FILE__ ) );
define( 'ATHEER_SMTP_URL', plugin_dir_url( __FILE__ ) );
define( 'ATHEER_SMTP_BASENAME', plugin_basename( __FILE__ ) );

require_once ATHEER_SMTP_DIR . 'includes/autoload.php';

add_action( 'plugins_loaded', array( 'Atheer_SMTP\\Plugin', 'instance' ) );
