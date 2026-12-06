<?php
/**
 * SPF, DKIM and DMARC checks.
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP;

use Atheer_SMTP\Providers\Provider;

defined( 'ABSPATH' ) || exit;

/**
 * Looks up the sending domain's DNS records and explains what to fix.
 *
 * Uses the server's own DNS resolver. No outside service is contacted.
 */
class Domain_Checker {

	const PASS = 'pass';
	const WARN = 'warn';
	const FAIL = 'fail';
	const INFO = 'info';

	/**
	 * DNS lookup: function ( string $name, string $type ) returning string[]
	 * (TXT strings, or MX host names).
	 *
	 * @var callable
	 */
	private $resolver;

	/**
	 * Constructor.
	 *
	 * @param callable|null $resolver DNS lookup, for tests. Defaults to dns_get_record().
	 */
	public function __construct( $resolver = null ) {
		$this->resolver = $resolver ? $resolver : array( $this, 'dns_lookup' );
	}

	/**
	 * Run every check.
	 *
	 * @param string        $domain   Domain in the From address.
	 * @param Provider|null $provider Mailer in use, for provider-specific advice.
	 * @param array         $settings Settings.
	 * @param string        $selector Extra DKIM selector to try.
	 * @return array<int, array{id: string, label: string, status: string, message: string, record: string, fix: string}>
	 */
	public function check( $domain, $provider, array $settings, $selector = '' ) {
		$domain = strtolower( trim( (string) $domain, ". \t\n\r\0\x0B" ) );
		$hints  = $provider ? $provider->dns_hints( $settings ) : array();

		$spf_domain = ! empty( $hints['spf_domain'] ) ? (string) $hints['spf_domain'] : $domain;

		return array(
			$this->check_spf( $spf_domain, isset( $hints['spf'] ) ? (array) $hints['spf'] : array(), $provider ),
			$this->check_dkim( $domain, isset( $hints['dkim'] ) ? (array) $hints['dkim'] : array(), $selector, $provider ),
			$this->check_dmarc( $domain ),
			$this->check_mx( $domain ),
		);
	}

	/**
	 * SPF: says which servers may send for the domain.
	 *
	 * @param string        $domain   Domain.
	 * @param string[]      $includes Includes the provider needs.
	 * @param Provider|null $provider Mailer.
	 * @return array
	 */
	public function check_spf( $domain, array $includes, $provider ) {
		$records = array_values(
			array_filter(
				$this->txt( $domain ),
				static function ( $txt ) {
					return 0 === stripos( ltrim( $txt ), 'v=spf1' );
				}
			)
		);

		$result = array(
			'id'      => 'spf',
			/* translators: %s: domain name. */
			'label'   => sprintf( __( 'SPF for %s', 'atheer-smtp' ), $domain ),
			'status'  => self::PASS,
			'message' => '',
			'record'  => implode( "\n", $records ),
			'fix'     => '',
		);

		$suggested = 'v=spf1 ' . ( $includes ? 'include:' . $includes[0] . ' ' : '' ) . '~all';

		if ( ! $records ) {
			$result['status']  = self::FAIL;
			$result['message'] = __( 'No SPF record was found. Receiving servers cannot tell which servers may send email for this domain, so your emails are more likely to land in spam.', 'atheer-smtp' );
			$result['fix']     = $includes
				/* translators: %s: DNS record value. */
				? sprintf( __( 'Add a TXT record on the domain with this value: %s', 'atheer-smtp' ), $suggested )
				: __( 'Add a TXT record on the domain that starts with v=spf1 and includes the servers you send through, as your email provider documents it. For example: v=spf1 include:spf.your-provider.com ~all', 'atheer-smtp' );
			return $result;
		}

		if ( count( $records ) > 1 ) {
			$result['status']  = self::FAIL;
			$result['message'] = __( 'There is more than one SPF record. Receiving servers then ignore SPF completely.', 'atheer-smtp' );
			$result['fix']     = __( 'Merge them into a single TXT record that starts with v=spf1.', 'atheer-smtp' );
			return $result;
		}

		$record = strtolower( $records[0] );

		if ( preg_match( '/(^|\s)\+?all(\s|$)/', $record ) && ! preg_match( '/[~?-]all(\s|$)/', $record ) ) {
			$result['status']  = self::FAIL;
			$result['message'] = __( 'The SPF record ends in "+all", which lets any server in the world send email as your domain.', 'atheer-smtp' );
			$result['fix']     = __( 'Change "+all" (or a bare "all") at the end to "~all".', 'atheer-smtp' );
			return $result;
		}

		$missing = array();
		foreach ( $includes as $include ) {
			if ( false === strpos( $record, 'include:' . strtolower( $include ) ) ) {
				$missing[] = $include;
			}
		}
		if ( $includes && count( $missing ) === count( $includes ) ) {
			$result['status']  = self::WARN;
			$result['message'] = sprintf(
				/* translators: 1: provider name, 2: SPF include value. */
				__( 'The SPF record does not include %1$s (include:%2$s), so emails it sends may fail SPF.', 'atheer-smtp' ),
				$provider ? $provider->label() : '',
				$includes[0]
			);
			$fixed         = preg_replace( '/\s([~?+-]?all)\b/i', ' include:' . $includes[0] . ' $1', $records[0], 1 );
			$result['fix'] = sprintf(
				/* translators: %s: DNS record value. */
				__( 'Change the record to: %s', 'atheer-smtp' ),
				$fixed === $records[0] ? $records[0] . ' include:' . $includes[0] : $fixed
			);
			return $result;
		}

		$lookups = preg_match_all( '/(^|\s)[+~?-]?(include:|a\b|a:|mx\b|mx:|ptr\b|ptr:|exists:|redirect=)/', $record );
		if ( $lookups > 10 ) {
			$result['status']  = self::WARN;
			$result['message'] = sprintf(
				/* translators: %d: number of DNS lookups. */
				__( 'The SPF record needs %d DNS lookups. The limit is 10, and above it SPF fails.', 'atheer-smtp' ),
				$lookups
			);
			$result['fix'] = __( 'Remove services you no longer use from the record.', 'atheer-smtp' );
			return $result;
		}

		$result['message'] = $includes
			? __( 'SPF is set up and includes your mailer.', 'atheer-smtp' )
			: __( 'An SPF record exists. Make sure it includes the server or service you send through.', 'atheer-smtp' );
		return $result;
	}

	/**
	 * DKIM: a signature that proves the email was not changed.
	 *
	 * @param string        $domain    Domain.
	 * @param string[]      $selectors Selectors the provider uses.
	 * @param string        $extra     Extra selector entered by the user.
	 * @param Provider|null $provider  Mailer.
	 * @return array
	 */
	public function check_dkim( $domain, array $selectors, $extra, $provider ) {
		$extra = strtolower( preg_replace( '/[^A-Za-z0-9._-]/', '', (string) $extra ) );
		if ( '' !== $extra ) {
			array_unshift( $selectors, $extra );
		}
		$selectors = array_values( array_unique( $selectors ) );

		$result = array(
			'id'      => 'dkim',
			/* translators: %s: domain name. */
			'label'   => sprintf( __( 'DKIM for %s', 'atheer-smtp' ), $domain ),
			'status'  => self::PASS,
			'message' => '',
			'record'  => '',
			'fix'     => '',
		);

		foreach ( $selectors as $selector ) {
			foreach ( $this->txt( $selector . '._domainkey.' . $domain ) as $txt ) {
				if ( false !== stripos( $txt, 'v=DKIM1' ) || preg_match( '/(^|;)\s*p=/i', $txt ) ) {
					$result['record']  = $selector . '._domainkey: ' . $txt;
					$result['message'] = sprintf(
						/* translators: %s: DKIM selector. */
						__( 'A DKIM key was found (selector "%s").', 'atheer-smtp' ),
						$selector
					);
					if ( preg_match( '/(^|;)\s*p=\s*(;|$)/i', $txt ) ) {
						$result['status']  = self::FAIL;
						$result['message'] = __( 'The DKIM key has been revoked (it is empty).', 'atheer-smtp' );
						$result['fix']     = __( 'Publish the current DKIM key from your mailer\'s dashboard.', 'atheer-smtp' );
					}
					return $result;
				}
			}
		}

		if ( ! $selectors ) {
			$result['status']  = self::INFO;
			$result['message'] = __( 'Your mailer uses its own DKIM selector name, so it cannot be guessed.', 'atheer-smtp' );
			$result['fix']     = __( 'Find the selector in your mailer\'s domain settings (the part before "._domainkey") and enter it below to check it.', 'atheer-smtp' );
			return $result;
		}

		$result['status']  = self::WARN;
		$result['message'] = sprintf(
			/* translators: %s: comma-separated selector names. */
			__( 'No DKIM key was found for the selectors tried (%s). Without DKIM, many providers send email to spam or reject it.', 'atheer-smtp' ),
			implode( ', ', $selectors )
		);
		$result['fix'] = $provider
			? sprintf(
				/* translators: %s: provider name. */
				__( 'In %s, open your domain settings and add the DKIM records it shows to your DNS. If you use a different selector, enter it below.', 'atheer-smtp' ),
				$provider->label()
			)
			: __( 'Turn on DKIM signing with your email provider and publish its key. If you know your selector, enter it below.', 'atheer-smtp' );
		return $result;
	}

	/**
	 * DMARC: tells receivers what to do when SPF and DKIM fail.
	 *
	 * @param string $domain Domain.
	 * @return array
	 */
	public function check_dmarc( $domain ) {
		$records = array_values(
			array_filter(
				$this->txt( '_dmarc.' . $domain ),
				static function ( $txt ) {
					return 0 === stripos( ltrim( $txt ), 'v=DMARC1' );
				}
			)
		);

		$result = array(
			'id'      => 'dmarc',
			/* translators: %s: domain name. */
			'label'   => sprintf( __( 'DMARC for %s', 'atheer-smtp' ), $domain ),
			'status'  => self::PASS,
			'message' => '',
			'record'  => implode( "\n", $records ),
			'fix'     => '',
		);

		if ( ! $records ) {
			$result['status']  = self::WARN;
			$result['message'] = __( 'No DMARC record was found. Gmail, Yahoo and Microsoft expect one, especially from domains that send a lot of email.', 'atheer-smtp' );
			/* translators: 1: DNS record name, 2: DNS record value. */
			$result['fix'] = sprintf( __( 'Add a TXT record named %1$s with this value to start in monitoring mode: %2$s', 'atheer-smtp' ), '_dmarc', 'v=DMARC1; p=none; rua=mailto:dmarc@' . $domain );
			return $result;
		}

		if ( count( $records ) > 1 ) {
			$result['status']  = self::FAIL;
			$result['message'] = __( 'There is more than one DMARC record, so receivers ignore DMARC.', 'atheer-smtp' );
			$result['fix']     = __( 'Keep a single TXT record at _dmarc.', 'atheer-smtp' );
			return $result;
		}

		$policy = preg_match( '/(^|;)\s*p\s*=\s*(none|quarantine|reject)/i', $records[0], $m ) ? strtolower( $m[2] ) : '';
		if ( '' === $policy ) {
			$result['status']  = self::FAIL;
			$result['message'] = __( 'The DMARC record has no valid policy (p=none, p=quarantine or p=reject).', 'atheer-smtp' );
			$result['fix']     = __( 'Add p=none to the record to start in monitoring mode.', 'atheer-smtp' );
		} elseif ( 'none' === $policy ) {
			$result['status']  = self::INFO;
			$result['message'] = __( 'DMARC is in monitoring mode (p=none). That meets the requirements; once your reports look clean, you can move to p=quarantine for more protection.', 'atheer-smtp' );
		} else {
			$result['message'] = sprintf(
				/* translators: %s: DMARC policy. */
				__( 'DMARC is set up with policy "%s".', 'atheer-smtp' ),
				$policy
			);
		}
		return $result;
	}

	/**
	 * MX: where replies and bounces for the domain go.
	 *
	 * @param string $domain Domain.
	 * @return array
	 */
	public function check_mx( $domain ) {
		$hosts = call_user_func( $this->resolver, $domain, 'MX' );

		return array(
			'id'      => 'mx',
			/* translators: %s: domain name. */
			'label'   => sprintf( __( 'Mail servers (MX) for %s', 'atheer-smtp' ), $domain ),
			'status'  => $hosts ? self::PASS : self::WARN,
			'message' => $hosts
				? __( 'The domain can receive replies.', 'atheer-smtp' )
				: __( 'The domain has no MX record, so replies to your From address cannot be delivered, and some receivers distrust the domain.', 'atheer-smtp' ),
			'record'  => implode( ', ', (array) $hosts ),
			'fix'     => $hosts ? '' : __( 'Use a From address on a domain that receives email, or add MX records for it.', 'atheer-smtp' ),
		);
	}

	/**
	 * TXT records for a name.
	 *
	 * @param string $name DNS name.
	 * @return string[]
	 */
	private function txt( $name ) {
		return array_map( 'strval', (array) call_user_func( $this->resolver, $name, 'TXT' ) );
	}

	/**
	 * Default DNS lookup.
	 *
	 * @param string $name DNS name.
	 * @param string $type TXT or MX.
	 * @return string[]
	 */
	public function dns_lookup( $name, $type ) {
		if ( ! function_exists( 'dns_get_record' ) || '' === $name ) {
			return array();
		}

		$records = @dns_get_record( $name, 'MX' === $type ? DNS_MX : DNS_TXT ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- dns_get_record() warns on NXDOMAIN, which is a normal answer here.
		if ( ! is_array( $records ) ) {
			return array();
		}

		$out = array();
		foreach ( $records as $record ) {
			if ( 'MX' === $type && isset( $record['target'] ) ) {
				$out[] = (string) $record['target'];
			} elseif ( 'TXT' === $type && isset( $record['type'] ) && 'TXT' === $record['type'] ) {
				// Long TXT records come in several strings that must be joined.
				$out[] = isset( $record['entries'] ) ? implode( '', (array) $record['entries'] ) : (string) $record['txt'];
			}
		}
		return $out;
	}
}
