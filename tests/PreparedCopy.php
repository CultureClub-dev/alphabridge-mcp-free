<?php
/**
 * A staging copy for the unit tests, from the click «Make a staging copy» on
 * the live site to the copy that runs at its own address: the rows a click
 * leaves on the live site, then the same rows at the address of the copy, as
 * a host clones them.
 *
 * live() is the live site after the click, with the agreement of the box
 * bound to its preparation (AB_MCP_Site_Mode::bind_copy_consent()); copy()
 * moves its options to the address of the copy; answers() is the live site
 * as the copy meets it, which confirms the report with the secret both have.
 * Between two WordPress sites with a database the same is shown in
 * tests/integration (SyncCopyTest).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Settings;
use AB_MCP_Site_Mode;
use AB_MCP_Staging;
use AB_MCP_Sync_Copy;

require_once __DIR__ . '/../includes/class-page-cache.php';
require_once __DIR__ . '/../includes/class-preview-protection.php';
require_once __DIR__ . '/sync-run-stubs.php';

/** What the copy asks the database itself: the lock of its report, which is free. */
final class PreparedCopyDb {
	/** @var string */
	public $options = 'wp_options';

	/** @param mixed ...$args */
	public function prepare( $query, ...$args ) {
		unset( $args );
		return $query;
	}

	public function get_var( $query ) {
		unset( $query );
		return '1';
	}
}

trait PreparedCopy {

	private static string $live = 'https://www.example.test';

	private static string $copy = 'https://copy.example.test';

	/** A clean live site with its administrator 3; the classes of the copy load only here, so each test runs in a process of its own. */
	private static function live_site(): void {
		foreach ( array( 'key', 'grant', 'order', 'copy' ) as $class ) {
			require_once __DIR__ . '/../includes/sync/class-sync-' . $class . '.php';
		}
		ab_test_reset();
		ab_test_add_user( 3 );
		$GLOBALS['wpdb']                           = new PreparedCopyDb();
		$GLOBALS['ab_test_current_user']           = 3;
		$GLOBALS['ab_test_can']                    = static fn( string $cap ): bool => 'manage_options' === $cap;
		$GLOBALS['ab_test_options']['blog_public'] = '1';
		self::at( self::$live );
		self::assertIsArray( AB_MCP_Staging::save( 'production', '', null, 3, 'form' ) );
		add_filter( 'ab_mcp_outbound_addresses', static fn(): array => array( '93.184.215.14' ) );
		if ( ! \defined( 'WPMU_PLUGIN_DIR' ) ) {
			\define( 'WPMU_PLUGIN_DIR', sys_get_temp_dir() . '/ab-mcp-mu-plugins-' . getmypid() );
		}
	}

	/** The files and the database of a test go. */
	private static function gone(): void {
		unset( $GLOBALS['wpdb'] );
		foreach ( (array) glob( WPMU_PLUGIN_DIR . '/*' ) as $file ) {
			unlink( $file );
		}
		if ( is_dir( WPMU_PLUGIN_DIR ) ) {
			rmdir( WPMU_PLUGIN_DIR );
		}
	}

	/** The site runs at this address. */
	private static function at( string $address ): void {
		$GLOBALS['ab_test_options']['home'] = $address;
		$GLOBALS['ab_test_home']            = $address;
	}

	/**
	 * The click «Make a staging copy» on the live site, an hour ago.
	 *
	 * @param string $agreed bound: the box, bound to this preparation; unbound: its binding was not saved; other: bound to another preparation; none: no box.
	 * @return array The preparation as stored.
	 */
	private static function click( string $agreed = 'bound' ): array {
		$prep = array(
			'secret'  => bin2hex( random_bytes( 32 ) ),
			'origin'  => bin2hex( self::$live ),
			'user_id' => 3,
			'at'      => time() - 3600,
			'until'   => time() - 3600 + AB_MCP_Sync_Copy::TTL,
			'start'   => '',
		);
		update_option( AB_MCP_Sync_Copy::OPTION_MARK, array_intersect_key( $prep, array( 'origin' => 1, 'until' => 1 ) ), true );
		update_option( AB_MCP_Sync_Copy::OPTION_SECRET, $prep, false );
		if ( 'none' === $agreed ) {
			return $prep;
		}
		$record = AB_MCP_Site_Mode::record_copy_consent( 3 );
		self::assertIsArray( $record );
		if ( 'unbound' !== $agreed ) {
			self::assertTrue( AB_MCP_Site_Mode::bind_copy_consent( array( 'time' => $prep['at'] ) + $record, $prep['until'] ) );
		}
		if ( 'other' === $agreed ) {
			$prep['secret'] = bin2hex( random_bytes( 32 ) );
			update_option( AB_MCP_Sync_Copy::OPTION_SECRET, $prep, false );
		}
		return $prep;
	}

	/** The host copies the site: its options, at the address of the copy. */
	private static function cloned(): void {
		self::at( self::$copy );
	}

	/** The role and the pair the copy stores once the live site confirmed its report. */
	private static function connected(): void {
		self::assertIsArray( AB_MCP_Staging::save_locked( 'staging', self::$live, 'production', 3, AB_MCP_Staging::SOURCE_COPY ) );
	}

	/**
	 * From here on the rows are read past every cache from a database
	 * (AB_MCP_Sync_Order::row_read()): it answers from the options of the
	 * test and refuses the reads $refuses names, by the option and how often
	 * it was read by then, as with a lost connection. The class wpdb loads
	 * only here, in the process of the test.
	 *
	 * @param callable $refuses ( string $name, int $nth ): bool.
	 */
	private static function read_from_a_database( callable $refuses ): void {
		require_once __DIR__ . '/support/wpdb-lock-fake.php';
		$GLOBALS['wpdb'] = new class( $refuses ) extends \wpdb {
			/** @var string */
			public $last_error = '';
			/** @var array<string,int> */
			private array $read = array();
			/** @var callable */
			private $refuses;

			public function __construct( callable $refuses ) {
				$this->refuses = $refuses;
			}

			public function get_var( $query ) {
				$this->last_error = '';
				if ( 1 !== preg_match( "/WHERE option_name = '([^']*)'/", (string) $query, $m ) ) {
					return '1';
				}
				$this->read[ $m[1] ] = ( $this->read[ $m[1] ] ?? 0 ) + 1;
				if ( ( $this->refuses )( $m[1], $this->read[ $m[1] ] ) ) {
					$this->last_error = 'Lost connection to server during query';
					return null;
				}
				$stored = get_option( $m[1], null );
				return null === $stored ? null : (string) maybe_serialize( $stored );
			}

			public function query( $sql ) {
				unset( $sql );
				return 1;
			}
		};
	}

	/** The settings of the plugin as stored. */
	private static function stored( string $key ) {
		return $GLOBALS['ab_test_options'][ AB_MCP_Settings::OPT_OPTIONS ][ $key ] ?? null;
	}
}
