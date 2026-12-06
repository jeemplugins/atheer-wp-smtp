<?php
/**
 * Amazon SES.
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP\Providers;

use Atheer_SMTP\Aws_Signer;
use Atheer_SMTP\Message;

defined( 'ABSPATH' ) || exit;

/**
 * Sends the complete MIME message through the Amazon SES v2 API.
 *
 * @link https://docs.aws.amazon.com/ses/latest/APIReference-V2/API_SendEmail.html
 */
class Amazon_Ses extends Api_Provider {

	/**
	 * Fixed time for signing, used by tests. 0 means now.
	 *
	 * @var int
	 */
	public $sign_time = 0;

	/**
	 * {@inheritDoc}
	 */
	public function slug() {
		return 'ses';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label() {
		return 'Amazon SES';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'Low-cost, high-volume email from AWS.', 'atheer-smtp' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function fields() {
		return array(
			'ses_access_key_id'     => array(
				'type'    => 'text',
				'default' => '',
				'label'   => __( 'Access key ID', 'atheer-smtp' ),
				'help'    => __( 'Create an IAM user that is only allowed ses:SendEmail and ses:SendRawEmail.', 'atheer-smtp' ),
			),
			'ses_secret_access_key' => array(
				'type'    => 'secret',
				'default' => '',
				'label'   => __( 'Secret access key', 'atheer-smtp' ),
			),
			'ses_region'            => array(
				'type'    => 'select',
				'default' => 'us-east-1',
				'label'   => __( 'Region', 'atheer-smtp' ),
				'choices' => self::regions(),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function required_fields() {
		return array( 'ses_access_key_id', 'ses_secret_access_key', 'ses_region' );
	}

	/**
	 * Build the HTTP request for a message.
	 *
	 * @param Message $message  Message.
	 * @param array   $settings Effective settings.
	 * @return array{url: string, headers: array<string, string>, body: string}
	 */
	public function build_request( Message $message, array $settings ) {
		$region = array_key_exists( $settings['ses_region'], self::regions() ) ? $settings['ses_region'] : 'us-east-1';
		// The SES API endpoint for the chosen region. Only email is sent here; no assets are loaded from it.
		$host = implode( '.', array( 'email', $region, 'amazonaws', 'com' ) );
		$url  = 'https://' . $host . '/v2/email/outbound-emails';

		$destination = array();
		foreach ( array(
			'to'  => 'ToAddresses',
			'cc'  => 'CcAddresses',
			'bcc' => 'BccAddresses',
		) as $prop => $key ) {
			if ( $message->$prop ) {
				$destination[ $key ] = array_map( array( Message::class, 'format_address' ), $message->$prop );
			}
		}

		$body = $this->json(
			array(
				'FromEmailAddress' => $message->from_email,
				'Destination'      => $destination,
				'Content'          => array(
					'Raw' => array( 'Data' => $this->base64( $message->raw ) ),
				),
			)
		);

		$signer  = new Aws_Signer( (string) $settings['ses_access_key_id'], (string) $settings['ses_secret_access_key'], $region, 'ses' );
		$headers = $signer->sign( 'POST', $url, array( 'content-type' => 'application/json' ), $body, $this->sign_time );

		return array(
			'url'     => $url,
			'headers' => $headers,
			'body'    => $body,
		);
	}

	/**
	 * Regions where SES is available.
	 *
	 * @return array<string, string>
	 */
	public static function regions() {
		$ids = array(
			'us-east-1',
			'us-east-2',
			'us-west-1',
			'us-west-2',
			'ca-central-1',
			'sa-east-1',
			'eu-west-1',
			'eu-west-2',
			'eu-west-3',
			'eu-central-1',
			'eu-central-2',
			'eu-north-1',
			'eu-south-1',
			'me-south-1',
			'me-central-1',
			'il-central-1',
			'af-south-1',
			'ap-south-1',
			'ap-south-2',
			'ap-northeast-1',
			'ap-northeast-2',
			'ap-northeast-3',
			'ap-southeast-1',
			'ap-southeast-2',
			'ap-southeast-3',
		);
		return array_combine( $ids, $ids );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $settings Settings.
	 * @return array
	 */
	public function dns_hints( array $settings ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Same advice whatever the settings.
		return array(
			// SES Easy DKIM selectors are random, and SPF only matters with a custom MAIL FROM domain.
			'spf'  => array(),
			'dkim' => array(),
		);
	}
}
