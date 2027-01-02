<?php
/**
 * What does not belong in a staging copy this site makes of itself, on a real
 * database (AB_MCP_Own_Copy_Left): nobody is logged in there, no access to
 * this site is one to the copy, and nothing that waits here runs there a
 * second time; what the copy needs to run and to report is there; and this
 * site is as it was. What a single row says: tests/OwnCopyLeftTest.php.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Auth;
use AB_MCP_IT_Sites;
use AB_MCP_Own_Copy as Copy;
use AB_MCP_Own_Copy_Check as Check;
use AB_MCP_Own_Copy_Db as Db;
use AB_MCP_Own_Copy_Rows as Rows;
use AB_MCP_Settings;
use AB_MCP_Site_Mode;
use AB_MCP_Sync_Copy;
use AB_MCP_Sync_Key;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use WP_Application_Passwords;
use WP_Session_Tokens;
use WP_User;

require_once __DIR__ . '/support/trait-own-copy-helpers.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

final class OwnCopyLeftTest extends TestCase {

	use OwnCopyHelpers;

	/** Options of this site only. */
	private const OPTIONS = array(
		'_transient_it',
		'_transient_timeout_it',
		'_site_transient_it',
		'_site_transient_timeout_it',
		'cron',
		'recovery_keys',
		'auth_key',
		'auth_salt',
		'logged_in_key',
		'logged_in_salt',
		'nonce_key',
		'nonce_salt',
		'secure_auth_key',
		'secure_auth_salt',
		'secret_key',
		'ab_mcp_tokens',
		'ab_mcp_oauth_clients',
		'ab_mcp_install_id',
		'ab_mcp_sync_source',
		'ab_mcp_sync_secret',
		'ab_mcp_sync_anchor',
		'ab_mcp_sync_copy_done',
		'ab_mcp_sync_copy_lock',
		'ab_mcp_pro_deploy',
		'ab_mcp_pro_undo_index',
		'ab_mcp_restore_points',
		'ab_mcp_of_a_later_version',
	);

	/* ------------------------------------------------------------ helpers */

	/** A row of the options of this site, in exactly this spelling; what was there is there again afterwards. */
	private function option( string $name, ?string $value = null ): void {
		global $wpdb;
		$was          = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->options} WHERE option_name = %s", $name ), ARRAY_A );
		$this->undo[] = static function () use ( $wpdb, $name, $was ): void {
			$wpdb->delete( $wpdb->options, array( 'option_name' => $name ) );
			if ( null !== $was ) {
				$wpdb->insert( $wpdb->options, $was );
			}
		};
		if ( null === $was ) {
			self::assertSame( 1, $wpdb->insert( $wpdb->options, array( 'option_name' => $name, 'option_value' => $value ?? "of $name", 'autoload' => 'off' ) ) );
			return;
		}
		self::assertNotFalse( $wpdb->update( $wpdb->options, array( 'option_name' => $name ) + ( null === $value ? array() : array( 'option_value' => $value ) ), array( 'option_id' => $was['option_id'] ) ) );
	}

	/** The value of an option of the copy; null for none, in any spelling. */
	private static function there( string $name ): ?string {
		global $wpdb;
		// wpdb gives null for an empty value and for none alike, but by the row.
		return $wpdb->get_row( $wpdb->prepare( 'SELECT option_value FROM abs1_options WHERE option_name = %s', $name ), ARRAY_N )[0] ?? null;
	}

	/** The numbers n from 0 to below this, in order, behind a FROM. */
	private static function numbers( int $below ): string {
		$ten = '( SELECT 0 AS d UNION ALL SELECT ' . implode( ' UNION ALL SELECT ', range( 1, 9 ) ) . ' )';
		return "( SELECT a.d + 10 * b.d + 100 * c.d + 1000 * e.d AS n FROM $ten a, $ten b, $ten c, $ten e ) AS numbers WHERE n < $below ORDER BY n";
	}

	private static function admin(): int {
		return (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'];
	}

	/** What the copy says of itself: with its tables and its address. */
	private static function in_copy( callable $run ) {
		global $wpdb;
		$own  = $wpdb->prefix;
		$home = static fn(): string => self::address() . '/staging';
		add_filter( 'option_home', $home, 99 );
		try {
			$wpdb->set_prefix( 'abs1_' );
			wp_cache_flush();
			wp_roles()->for_site();
			return $run();
		} finally {
			remove_filter( 'option_home', $home, 99 );
			$wpdb->set_prefix( $own );
			wp_cache_flush();
			wp_roles()->for_site();
		}
	}

	/** This site waits for its copy, as «Make a staging copy» leaves it. Its secret and its end. */
	private function prepared(): array {
		$until  = time() + 3600;
		$origin = bin2hex( AB_MCP_Sync_Key::site_form( self::address() ) );
		$secret = bin2hex( random_bytes( 32 ) );
		$this->option( AB_MCP_Sync_Copy::OPTION_MARK, serialize( array( 'origin' => $origin, 'until' => $until ) ) );
		$this->option( AB_MCP_Sync_Copy::OPTION_SECRET, serialize( array( 'secret' => $secret, 'origin' => $origin, 'user_id' => self::admin(), 'at' => time(), 'until' => $until, 'start' => '' ) ) );
		$this->option( AB_MCP_Site_Mode::OPT_COPY_CONSENT, '' );
		wp_cache_flush();
		$agreed = AB_MCP_Site_Mode::record_copy_consent( self::admin() );
		self::assertIsArray( $agreed );
		self::assertTrue( AB_MCP_Site_Mode::bind_copy_consent( $agreed, $until ) );
		return array( $secret, $until );
	}

	/* -------------------------------------------------- what stays away */

	public function testWhatIsOfThisSiteOnlyIsNotInTheCopy(): void {
		global $wpdb;
		foreach ( self::OPTIONS as $name ) {
			$this->option( $name );
		}
		$this->option( 'it_option' );
		$user         = (int) wp_insert_user( array( 'user_login' => 'it_left', 'user_pass' => 'x', 'user_email' => 'it_left@example.com' ) );
		$this->undo[] = static fn() => wp_delete_user( $user );
		foreach ( array( 'session_tokens', '_application_passwords', 'ab_mcp_staging_card_folded', 'it_meta' ) as $key ) {
			add_user_meta( $user, $key, array( 'of' => $key ) );
		}
		$wpdb->update( $wpdb->users, array( 'user_activation_key' => time() . ':$generic$key' ), array( 'ID' => $user ) );
		foreach ( array( 'ab_mcp_it_rows', 'woocommerce_sessions', 'woocommerce_api_keys', 'actionscheduler_claims' ) as $table ) {
			self::sql( 'INSERT INTO `' . $this->own( $table, '( id INT NOT NULL PRIMARY KEY, t TEXT )' ) . "` VALUES ( 1, 'a' ), ( 2, 'b' )" );
		}
		$read = array();
		$this->filter( 'query', static function ( string $sql ) use ( $wpdb, &$read ): string {
			if ( 1 === preg_match( "/^SELECT .* FROM `{$wpdb->prefix}(ab_mcp_\w+|woocommerce_\w+|actionscheduler_\w+)`/s", $sql, $m ) ) {
				$read[] = $m[1];
			}
			return $sql;
		} );
		self::at_rows();
		$live    = self::live();
		$figures = self::copied();
		self::assertSame( $live, self::live() );

		self::assertSame( array_fill_keys( self::OPTIONS, null ), array_combine( self::OPTIONS, array_map( array( self::class, 'there' ), self::OPTIONS ) ) );
		self::assertNull( self::there( Copy::OPTION ), 'the order of this site is none of the copy' );
		self::assertSame( 'of it_option', self::there( 'it_option' ) );
		$keys = $wpdb->get_col( "SELECT meta_key FROM abs1_usermeta WHERE user_id = $user" ); // phpcs:ignore WordPress.DB -- a number.
		self::assertSame( array( 'it_meta' ), array_values( array_intersect( array( 'session_tokens', '_application_passwords', 'ab_mcp_staging_card_folded', 'it_meta' ), $keys ) ) );
		$account = 'SELECT CONCAT( user_login, user_pass, user_email, user_registered ) FROM %s WHERE ID = ' . $user;
		self::assertSame( self::one( sprintf( $account, $wpdb->users ) ), self::one( sprintf( $account, 'abs1_users' ) ) );
		self::assertSame( '1', self::one( "SELECT COUNT(*) FROM abs1_users WHERE ID = $user AND user_activation_key = ''" ) );
		foreach ( array( 'ab_mcp_it_rows', 'woocommerce_sessions', 'woocommerce_api_keys', 'actionscheduler_claims' ) as $table ) {
			self::assertSame( self::made( $wpdb->prefix . $table ), self::made( "abs1_$table" ) );
			self::assertSame( '0', self::one( "SELECT COUNT(*) FROM abs1_$table" ), $table );
		}
		self::assertSame( array(), $read, 'a table of which nothing goes is not read' );
		$left = 0;
		foreach ( array( 'options', 'usermeta' ) as $table ) {
			$left += (int) self::one( "SELECT ( SELECT COUNT(*) FROM `{$wpdb->prefix}$table` ) - ( SELECT COUNT(*) FROM `abs1_$table` )" );
		}
		self::assertGreaterThan( count( self::OPTIONS ) + 3, $left );
		self::assertSame( $left, $figures['left'] );
	}

	/** The database finds an option in any spelling. */
	#[TestWith( array( 'AB_MCP_TOKENS' ) )]
	#[TestWith( array( 'AB_MCP_Sync_Copy' ) )]
	#[TestWith( array( 'Auth_Key' ) )]
	#[TestWith( array( 'Cron' ) )]
	#[TestWith( array( '_Transient_it' ) )]
	public function testInAnotherSpellingItStaysAwayToo( string $name ): void {
		global $wpdb;
		$this->option( $name );
		self::assertSame( $name, self::one( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name = %s", $name ) ) );
		self::at_rows();
		self::copied();
		self::assertTrue( null === self::there( $name ) );
	}

	public function testWhoIsLoggedInHereIsNotLoggedInToTheCopy(): void {
		$id           = self::admin();
		$until        = time() + 3600;
		$sessions     = WP_Session_Tokens::get_instance( $id );
		$token        = $sessions->create( $until );
		$this->undo[] = static fn() => WP_Session_Tokens::get_instance( $id )->destroy( $token );
		$cookie       = wp_generate_auth_cookie( $id, $until, 'logged_in', $token );
		self::assertSame( $id, wp_validate_auth_cookie( $cookie, 'logged_in' ) );
		self::at_rows();
		self::copied();
		self::in_copy( static function () use ( $id, $cookie ): void {
			self::assertInstanceOf( WP_User::class, get_userdata( $id ), 'the account is there' );
			self::assertFalse( wp_validate_auth_cookie( $cookie, 'logged_in' ) );
		} );
		self::assertSame( $id, wp_validate_auth_cookie( $cookie, 'logged_in' ) );
	}

	public function testNoAccessOfAnAiOrAnAppToThisSiteIsOneToTheCopy(): void {
		$id           = self::admin();
		$token        = AB_MCP_Settings::add_token( $id, 'it' );
		$this->undo[] = static function () use ( $token ): void {
			AB_MCP_Auth::verify_token( '' );
			AB_MCP_Settings::delete_token( hash( 'sha256', $token ) );
		};
		self::assertSame( $id, AB_MCP_Auth::verify_token( $token ) );
		self::assertFalse( AB_MCP_Auth::verify_token( '' ), 'this request goes on as the person' );
		list( , $item ) = WP_Application_Passwords::create_new_application_password( $id, array( 'name' => 'it' ) );
		$this->undo[]   = static fn() => WP_Application_Passwords::delete_application_password( $id, $item['uuid'] );
		self::at_rows();
		self::copied();
		self::in_copy( static function () use ( $id, $token ): void {
			self::assertFalse( AB_MCP_Auth::verify_token( $token ) );
			self::assertSame( array(), AB_MCP_Settings::get_tokens() );
			self::assertSame( array(), WP_Application_Passwords::get_user_application_passwords( $id ) );
		} );
	}

	/** In more than one window, with a key to read them by and without. */
	#[TestWith( array( 'PRIMARY KEY (action_id)' ) )]
	#[TestWith( array( 'KEY (action_id)' ) )]
	public function testATaskThatWaitsHereDoesNotWaitInTheCopy( string $key ): void {
		$table = $this->own( 'actionscheduler_actions', "( action_id BIGINT UNSIGNED NOT NULL, hook VARCHAR(191) NOT NULL, status VARCHAR(20) NOT NULL, schedule LONGTEXT, extended_args VARCHAR(8000), $key )" );
		self::sql( "INSERT INTO `$table` SELECT n, 'mail', ELT( n MOD 6 + 1, 'pending', 'complete', 'in-progress', 'failed', 'PENDING', 'canceled' ), CONCAT( 's', n ), NULL FROM " . self::numbers( 4500 ) );
		self::at_rows();
		self::copied( self::slowly( static function (): void {} ) );
		$there = $GLOBALS['wpdb']->get_results( 'SELECT action_id, status, schedule FROM abs1_actionscheduler_actions ORDER BY action_id', ARRAY_N );
		self::assertSame( array_map( static fn( int $n ): array => array( (string) $n, array( 1 => 'complete', 3 => 'failed', 5 => 'canceled' )[ $n % 6 ], "s$n" ), range( 1, 4499, 2 ) ), $there );
	}

	/** What stays away does not stop the copy, however large it is. */
	#[TestWith( array( '_transient_it', 525000 ) )]
	#[TestWith( array( '_transient_it', 2000000 ) )]
	#[TestWith( array( 'ab_mcp_restore_points', 2000000 ) )]
	public function testARowTooLargeForAPacketThatStaysAwayIsNoReasonToStop( string $name, int $bytes ): void {
		global $wpdb;
		$this->option( $name );
		self::sql( "UPDATE {$wpdb->options} SET option_value = REPEAT( 'a', $bytes ) WHERE option_name = '$name'" );
		$this->option( 'it_behind' );
		$this->server( 'max_allowed_packet', '1048576' );
		$this->connect_anew();
		self::at_rows();
		self::copied();
		self::assertTrue( null === self::there( $name ) );
		self::assertSame( 'of it_behind', self::there( 'it_behind' ) );
	}

	/** What stays away is not read into memory: only its names are. */
	public function testLargeRowsThatStayAwayTakeNoRoom(): void {
		global $wpdb;
		for ( $n = 0; $n < 30; $n++ ) {
			$this->option( "_transient_it_$n" );
		}
		self::sql( "UPDATE {$wpdb->options} SET option_value = REPEAT( 'a', 3000000 ) WHERE option_name LIKE '\\_transient\\_it\\_%'" );
		self::at_rows();
		$most = 0;
		self::copied( static function ( array $order, float $until ) use ( &$most ): array {
			gc_collect_cycles();
			memory_reset_peak_usage();
			$from = memory_get_usage();
			$said = Rows::run( $order, $until );
			$most = max( $most, memory_get_peak_usage() - $from );
			return $said;
		} );
		self::assertTrue( null === self::there( '_transient_it_29' ) );
		self::assertLessThan( 48 * 1024 * 1024, $most, 'of 90 MB' );
	}

	/** Each row of the options once, and none that stays away, where a request ends in the middle of them. */
	#[TestWith( array( 1 ) )]
	#[TestWith( array( 2 ) )]
	public function testARequestThatEndsInTheMiddleOfTheOptionsChangesNothingOfIt( int $window ): void {
		global $wpdb;
		$this->undo[] = static fn() => self::sql( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'it\\_many\\_%' OR option_name LIKE '\\_transient\\_it\\_many\\_%'" );
		self::sql( "INSERT INTO {$wpdb->options} ( option_name, option_value, autoload ) SELECT CONCAT( IF( n MOD 3 = 0, 'it_many_', '_transient_it_many_' ), n ), n, 'off' FROM " . self::numbers( 4500 ) );
		self::at_rows();
		$dies = static function ( array $order ) use ( $wpdb, $window ): array {
			$said = Rows::run( $order, 0.0 );
			if ( $wpdb->options === ( $said['at']['table'] ?? '' ) && $window * Rows::ROWS === $said['at']['here']['rows'] ) {
				throw new RuntimeException( 'The request ends here.' );
			}
			return $said;
		};
		self::stops( 'error', $dies );
		$figures = self::copied();
		$names   = $wpdb->get_col( "SELECT option_name FROM abs1_options WHERE option_name LIKE 'it\\_many\\_%' ORDER BY option_id" );
		self::assertSame( array_map( static fn( int $n ): string => "it_many_$n", range( 0, 4499, 3 ) ), $names );
		self::assertSame( '0', self::one( "SELECT COUNT(*) FROM abs1_options WHERE option_name LIKE '\\_transient\\_%'" ) );
		$left = 0;
		foreach ( array( 'options', 'usermeta' ) as $table ) {
			$left += (int) self::one( "SELECT ( SELECT COUNT(*) FROM `{$wpdb->prefix}$table` ) - ( SELECT COUNT(*) FROM `abs1_$table` )" );
		}
		self::assertSame( $left, $figures['left'], 'each is counted once' );
	}

	/* -------------------------------------------------- what goes along */

	public function testWhatTheCopyNeedsToRunIsThere(): void {
		global $wpdb;
		$this->option( AB_MCP_Settings::OPT_TOOLSTATE, serialize( array( 'wp_delete_post' => false ) ) );
		$abilities = array( 'ab_mcp_abilities_on', 'ab_mcp_pro_abilities_off', 'ab_mcp_pro_ability_allowlist', 'ab_mcp_pro_ability_blocklist' );
		foreach ( $abilities as $name ) {
			$this->option( $name, serialize( array( 'it/' . $name ) ) );
		}
		$settings = array( 'rate_limit_per_min' => 77, 'audit_enabled' => false, 'connector_url_auth_enabled' => true, 'modern_protocol' => false, 'oauth_cimd' => false, 'oauth_enabled' => false, 'own_abilities' => true, 'staging_first' => 'require' );
		$of_live  = array( 'staging' => array( 'role' => array( 'value' => 'production' ), 'bind' => 'x', 'site' => AB_MCP_Settings::this_site_mark() ), 'preview_protection' => array( 'on' => true, 'hash' => 'x' ), 'full_confirmation' => array( 'user_id' => 1 ), 'tool_state_legacy' => false, 'of_a_later_version' => 'x' );
		$this->option( AB_MCP_Settings::OPT_OPTIONS, serialize( $of_live + array( 'site_mode' => 'full' ) + $settings ) );
		wp_cache_flush();
		self::at_rows();
		self::copied();
		foreach ( array_merge( array( 'active_plugins', 'template', 'stylesheet', 'blogname', 'permalink_structure', 'db_version', 'ab_mcp_tool_state' ), $abilities ) as $name ) {
			self::assertSame( (string) self::one( "SELECT option_value FROM {$wpdb->options} WHERE option_name = '$name'" ), self::there( $name ), $name );
		}
		self::assertSame( array( self::address() . '/staging', self::address() . '/staging' ), array( self::there( 'siteurl' ), self::there( 'home' ) ) );
		self::assertNotNull( self::there( 'abs1_user_roles' ) );
		$kept = unserialize( (string) self::there( 'ab_mcp_options' ) );
		ksort( $kept );
		$goes = array( 'site_mode' => 'read' ) + $settings;
		ksort( $goes );
		self::assertSame( $goes, $kept );
		self::in_copy( static function () use ( $settings ): void {
			AB_MCP_Settings::maybe_upgrade();
			self::assertFalse( AB_MCP_Settings::get( AB_MCP_Settings::KEY_MODE_NOTICE, false ), 'the copy is no site updated from an old version' );
			self::assertSame( AB_MCP_Site_Mode::READ, AB_MCP_Site_Mode::get() );
			self::assertSame( $settings['rate_limit_per_min'], AB_MCP_Settings::get( 'rate_limit_per_min' ) );
		} );
	}

	/** The copy knows that it is one and has the agreement to its write access; it can report once it has the secret too, which goes by itself. */
	public function testTheCopyKnowsItselfAndCanReportOnceItHasTheSecret(): void {
		list( $secret, $until ) = $this->prepared();
		self::at_rows();
		self::copied();
		self::assertNull( self::there( AB_MCP_Sync_Copy::OPTION_SECRET ) );
		self::in_copy( static function (): void {
			self::assertSame( 'none', AB_MCP_Sync_Copy::claim() );
		} );
		$row = (string) self::one( $GLOBALS['wpdb']->prepare( "SELECT option_value FROM {$GLOBALS['wpdb']->options} WHERE option_name = %s", AB_MCP_Sync_Copy::OPTION_SECRET ) );
		self::assertSame( 'stop', Copy::go_on( Copy::state()['id'], array( 'config' => static fn( array $order ): array => array( 'done' => false, 'at' => array(), 'code' => ( new Db( $order ) )->put_secret( AB_MCP_Sync_Copy::OPTION_SECRET, $row ) . 'stop' ) ) )['code'] );
		self::in_copy( static function () use ( $secret, $until ): void {
			self::assertSame( 'address', AB_MCP_Sync_Copy::claim(), 'it has all to report with, but no public address in this test' );
			self::assertSame( 'is_copy', Check::run( array( 'at' => array(), 'name' => 'staging' ), 0.0 )['code'] );
			$agreed = AB_MCP_Site_Mode::copy_consent( $until, $secret, maybe_unserialize( (string) self::there( AB_MCP_Site_Mode::OPT_COPY_CONSENT ) ) );
			self::assertSame( self::admin(), $agreed['user_id'] ?? null );
		} );
	}

	/** The uploads of the copy are its own. */
	#[TestWith( array( 'upload_path', '', '' ) )]
	#[TestWith( array( 'upload_path', 'wp-content/uploads', 'wp-content/uploads' ) )]
	#[TestWith( array( 'upload_path', '{folder}/wp-content/uploads', '{folder}/staging/wp-content/uploads' ) )]
	#[TestWith( array( 'upload_path', '/it/elsewhere/uploads', null ) )]
	#[TestWith( array( 'upload_path', '../uploads', null ) )]
	#[TestWith( array( 'upload_path', '{folder}/../uploads', null ) )]
	#[TestWith( array( 'upload_url_path', '', '' ) )]
	#[TestWith( array( 'upload_url_path', '{url}/media', '{url}/staging/media' ) )]
	#[TestWith( array( 'upload_url_path', 'https://cdn.example.org/media', null ) )]
	public function testTheUploadsOfTheCopyAreNotThoseOfThisSite( string $name, string $live, ?string $copy ): void {
		$say = static fn( ?string $text ): ?string => null === $text ? null : strtr( $text, array( '{folder}' => rtrim( ABSPATH, '/' ), '{url}' => self::address() ) );
		$this->option( $name, $say( $live ) );
		self::at_rows();
		self::copied();
		self::assertSame( $say( $copy ), self::there( $name ) );
	}
}
