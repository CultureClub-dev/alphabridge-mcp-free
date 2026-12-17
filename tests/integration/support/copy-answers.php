<?php
/**
 * Answers of the live site as a staging copy meets them, for a child
 * process of SyncCopyTest (T-4, part K2b of «Einrichtung»; the 'require'
 * of its plan, beside support/copy-site.php). Test code only.
 *
 * silent(): the live site does not answer (a transport error, every time).
 * forged(): an answer with status 200 and the claim of the header, its mac
 * not made with the secret; the live site is not asked. lossy(): the report
 * goes to site A (AB_MCP_Test_Sync_Fetcher), the first answer is lost on
 * the way back (kept in $answers, a transport error for the copy); the
 * second meets the lock of A held (its row in the table of A, so A answers
 * with silence); the third goes through, and then the lock of the copy is
 * held for a second, so the copy waits for it (B13 of the fix).
 * meanwhile(): before the report goes to site A, a person saves a pair on
 * the copy by hand (H4 of the fix), as in another request: this one keeps
 * the options it had read (H4 of the confirmation); a second request goes
 * through as it is. younger(): before the report goes to site A, a younger
 * preparation of the live site comes over the copy (a new clone): another
 * secret and its mark. breaks(): SAVEQUERIES on, and the DELETE of the row
 * named fails in the database (its command made invalid before it is
 * sent), so its message and the logs of wpdb carry the command. trail():
 * what wpdb logged in this process.
 *
 * @package AlphaBridge_MCP
 */

require_once __DIR__ . '/class-test-sync-fetcher.php';

/**
 * Class AB_MCP_Test_Copy_Answers
 */
final class AB_MCP_Test_Copy_Answers {

	/** The start of a command made invalid (breaks()). */
	const BROKEN = 'AB_IT_BROKEN ';

	/** @var array<int,array{url:string,header:string}> Every request, in order. */
	public $calls = array();

	/** @var string[] The bodies the live site gave, a lost one too. */
	public $answers = array();

	/** @var string silent, forged, lossy or meanwhile. */
	private $mode;

	/** @var array{0:string,1:int} The pair a person saves meanwhile, and who. */
	private $hand = array( '', 0 );

	/** @var string The table prefix of site A (lossy()). */
	private $prefix = '';

	/**
	 * @param string $mode See the head of the file.
	 */
	private function __construct( $mode ) {
		$this->mode = $mode;
	}

	/** @return self */
	public static function silent() {
		return new self( 'silent' );
	}

	/** @return self */
	public static function younger() {
		return new self( 'younger' );
	}

	/** @return self */
	public static function forged() {
		return new self( 'forged' );
	}

	/**
	 * @param string $prefix The table prefix of site A.
	 * @return self
	 */
	public static function lossy( $prefix ) {
		$answers         = new self( 'lossy' );
		$answers->prefix = (string) $prefix;
		return $answers;
	}

	/**
	 * @param string $partner The staging site the person pairs the copy with.
	 * @param int    $user_id Who.
	 * @return self
	 */
	public static function meanwhile( $partner, $user_id ) {
		$answers       = new self( 'meanwhile' );
		$answers->hand = array( (string) $partner, (int) $user_id );
		return $answers;
	}

	/**
	 * As AB_MCP_Outbound::get() for AB_MCP_Sync_Copy::claim().
	 *
	 * @param string $url  Address.
	 * @param array  $args Request arguments.
	 * @return array|WP_Error
	 */
	public function get( $url, array $args = array() ) {
		$header        = isset( $args['headers'][ AB_MCP_Sync_Copy::HEADER ] ) ? (string) $args['headers'][ AB_MCP_Sync_Copy::HEADER ] : '';
		$this->calls[] = array(
			'url'    => (string) $url,
			'header' => $header,
		);
		if ( 'silent' === $this->mode ) {
			return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
		}
		if ( 'forged' === $this->mode ) {
			return array(
				'headers'  => array(),
				'body'     => (string) wp_json_encode(
					array(
						'result' => 'ok',
						'claim'  => hash( 'sha256', $header ),
						'mac'    => str_repeat( '0', 64 ),
					)
				),
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
			);
		}
		global $wpdb;
		$count = count( $this->calls );
		if ( 'meanwhile' === $this->mode && 1 === $count ) {
			$read = wp_cache_get( 'alloptions', 'options' );
			AB_MCP_Staging::save( AB_MCP_Staging::ROLE_PRODUCTION, $this->hand[0], null, $this->hand[1], AB_MCP_Staging::SOURCE_FORM );
			wp_cache_set( 'alloptions', $read, 'options' );
		}
		if ( 'younger' === $this->mode && 1 === $count ) {
			$prep           = get_option( AB_MCP_Sync_Copy::OPTION_SECRET );
			$prep['secret'] = bin2hex( random_bytes( 32 ) );
			++$prep['until'];
			AB_MCP_Sync_Key::store_secret( AB_MCP_Sync_Copy::OPTION_SECRET, $prep );
			if ( defined( 'AB_MCP_Sync_Copy::OPTION_MARK' ) ) { // Before the fix the mark was in the settings.
				$mark = get_option( AB_MCP_Sync_Copy::OPTION_MARK );
				++$mark['until'];
				update_option( AB_MCP_Sync_Copy::OPTION_MARK, $mark, true );
			}
		}
		$held = 'lossy' === $this->mode && 2 === $count;
		if ( $held ) {
			$wpdb->replace( $this->prefix . 'options', array( 'option_name' => AB_MCP_Sync_Copy::OPTION_LOCK, 'option_value' => ( time() + 30 ) . ':held', 'autoload' => 'no' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		$response = AB_MCP_Test_Sync_Fetcher::for_sites()->get( $url, $args );
		if ( $held ) {
			$wpdb->delete( $this->prefix . 'options', array( 'option_name' => AB_MCP_Sync_Copy::OPTION_LOCK ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		if ( 'lossy' === $this->mode && 3 === $count ) {
			$wpdb->replace( $wpdb->options, array( 'option_name' => AB_MCP_Sync_Copy::OPTION_LOCK, 'option_value' => ( time() + 1 ) . ':held', 'autoload' => 'no' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		$this->answers[] = is_wp_error( $response ) ? 'wp_error:' . $response->get_error_code() : (string) wp_remote_retrieve_body( $response );
		return 'lossy' === $this->mode && 1 === $count ? new WP_Error( 'http_request_failed', 'The answer was lost on its way back.' ) : $response;
	}

	/**
	 * SAVEQUERIES on, and the DELETE of the option $name fails.
	 *
	 * @param string $name Option name.
	 * @return bool Whether wpdb logs the queries.
	 */
	public static function breaks( $name ) {
		if ( ! defined( 'SAVEQUERIES' ) ) {
			define( 'SAVEQUERIES', true );
		}
		add_filter(
			'query',
			static function ( $query ) use ( $name ) {
				return 0 === strpos( ltrim( $query ), 'DELETE' ) && false !== strpos( $query, "'" . $name . "'" ) ? self::BROKEN . $query : $query;
			}
		);
		return SAVEQUERIES;
	}

	/**
	 * What wpdb logged in this process.
	 *
	 * @return array{queries:string[],last_query:string,last_error:string,errors:array}
	 */
	public static function trail() {
		global $wpdb;
		return array(
			'queries'    => array_map( static fn( $entry ) => (string) $entry[0], is_array( $wpdb->queries ) ? $wpdb->queries : array() ),
			'last_query' => (string) $wpdb->last_query,
			'last_error' => (string) $wpdb->last_error,
			'errors'     => isset( $GLOBALS['EZSQL_ERROR'] ) && is_array( $GLOBALS['EZSQL_ERROR'] ) ? $GLOBALS['EZSQL_ERROR'] : array(),
		);
	}
}
