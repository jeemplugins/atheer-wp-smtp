<?php
/**
 * Delivery error.
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown by a provider when an email could not be delivered.
 */
class Send_Exception extends \RuntimeException {
}
