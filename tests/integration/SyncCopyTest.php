<?php
/**
 * The staging copy on the live site (part K1a of «Einrichtung»,
 * AB_MCP_Sync_Copy): the handler «Make a staging copy» and the route
 * alphabridge/v1/staging-copy of A, in this process.
 *
 * T-2 (rule 4 and the binding): over the route, without a preparation; with
 * one field changed each (to, from, source_id, key_id, public_key, tag); the
 * mac of an answer as the mac of a report; the own address as from; a live
 * site whose row home is not the origin though home_url() names it: each
 * word for word as a route WordPress does not know, the options table
 * unchanged. Past its end: the same, and the secret goes (H2). Preparing as
 * a GET, without the right, with a wrong nonce, with a token: no secret; on
 * a confirmed staging site (N2) and with the foreign row home (same_db): no
 * secret, the role as it was. The evidence in the same test: the unchanged
 * report is taken (ok with its mac, the receipt, the secret gone, read past
 * every cache); the same header again gives the same answer byte for byte,
 * another header with the same tag used with the proof. Multisite is not
 * run here (the suite has no network beside A and B).
 *
 * T-3 (part K1b: A3, A4, M2, M3, N1, H10): the anchor changes in single
 * rows, and before each an active anchor stands, the old one up to the pair,
 * the new one from it; an abort after (a) to (e) (the filter of the next
 * write throws, no undo runs) leaves one of the two, and the next report of
 * the same header ends with ok; a write that does not go through at (a) to
 * (d) is undone, silence, the secret stays; a row that does not read is
 * silence with the table unchanged; two reports of one preparation, the
 * lock held by hand, a new clone at the place of the paired copy (M2), no
 * report at all (M3 on the live site: the pair keeps its trust); the first
 * save on a copy keeps the key the live site confirmed and bind() (H10).
 *
 * T-1 (part K2a, two sites): A prepares, its tables go to B with the
 * address replaced over the options (as the staging tool of a host does;
 * measured as M1: secret, origin and account come over); B reports once,
 * from its own WordPress (bin/site-call.php, support/copy-site.php), and is
 * then the staging site of A with the source copy and the account of who
 * prepared it; its key is the active anchor of A (via copy), the secret,
 * the mark and the row of the try are gone on B, a second claim asks
 * nothing; nothing is fetched without a person (M1 of the Fable check
 * point: no pickup, no order on either site), and the manifest of the
 * first inventory B packs for its pair holds on A. Red before K2a: B stays
 * production.
 *
 * T-4 (part K2b): with a key a save by hand left (S2), B reports to a live
 * site that does not answer and to an answer without a valid mac, twice:
 * its table as it was but for the time of the try, no file, still
 * production; the place of B says it waits for A with the last try and the
 * way (M3), never «by itself» or «Make a staging copy». A second address on
 * the table of A (same_db): no request, the table byte for byte. The answer
 * of A lost: the same header once more, the same answer byte for byte, one
 * pair, one anchor; with SAVEQUERIES and a write that fails in the
 * database, the secret (raw, hex, base64) is in no log of wpdb, error_log,
 * address, answer or row of either site. The key stood without its role:
 * the next try meets used (the secret and the key go). Past its end the
 * receipt and the secret go with the first request, the mark of B keeps
 * the word expired until a person saves role or pair there. Red before
 * K2b: B shows the place of a live site.
 *
 * The copy arrives (F3): after its report B is closed for visitors over
 * HTTP and may be changed by the assistant, and A fetches from the private
 * B; where the process of B is killed right after its role, between private
 * and write access or before the end, the next request of B does the rest;
 * an answer without a valid mac leaves B open and without write access; and
 * the options of the finished B on A give A neither write access nor a
 * closed door.
 *
 * The address stored with http:// on sites that run over https
 * (support/class-test-http-row.php): A prepares, B reports, is private and
 * hidden from search engines; A stays the live site in a request without
 * https, and takes no report there; an address of another host or folder
 * than the row home names stays unclear. Where A runs over http only, the
 * button prepares nothing, and a copy prepared before sends nothing. In
 * every other case A runs over https (live_over_https()).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Admin;
use AB_MCP_Auth;
use AB_MCP_IT_Process;
use AB_MCP_IT_Sites;
use AB_MCP_Settings;
use AB_MCP_Site_Mode;
use AB_MCP_Staging;
use AB_MCP_Sync_Anchor;
use AB_MCP_Sync_Copy;
use AB_MCP_Sync_Manifest;
use AB_MCP_Sync_Key;
use AB_MCP_Sync_Order;
use AB_MCP_Sync_Start;
use AB_MCP_Test_Http_Row;
use AB_MCP_Transfer;
use LogicException;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;

require_once __DIR__ . '/support/class-test-http-row.php';

final class SyncCopyTest extends TestCase {

	private const SECRET = 'ab_mcp_sync_copy';

	/** The row of the try of a copy (part K2a). */
	private const TRY = 'ab_mcp_sync_copy_try';

	private const DONE = 'ab_mcp_sync_copy_done';

	/** The mark of a preparation, a row of its own (H4 of the confirmation). */
	private const MARK = 'ab_mcp_sync_copy_mark';

	private const ANCHOR = 'ab_mcp_sync_anchor';

	private const RETIRED = 'ab_mcp_sync_anchor_retired';

	/** The address of B as a copy (support/copy-site.php). */
	private const COPY = 'https://kopie.example';

	/** The rows of a fetch: the pickup of the live site, the orders of the staging site. */
	private const FETCH = array( 'ab_mcp_sync_pickup', 'ab_mcp_sync_pickup_order', 'ab_mcp_sync_order_on', 'ab_mcp_sync_order_made', 'ab_mcp_sync_order_seen' );

	/** The rows the change of the anchor writes, in its order (A3). */
	private const ROWS = array( self::ANCHOR, 'ab_mcp_options', self::DONE, self::RETIRED, self::SECRET );

	protected function setUp(): void {
		AB_MCP_IT_Sites::reset( 'a' );
		self::live_over_https();
		wp_set_current_user( (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'] );
	}

	protected function tearDown(): void {
		AB_MCP_Test_Http_Row::off();
		unset( $_SERVER['HTTPS'] );
		// The loader of the copy that made itself private is a file of B, which reset() leaves.
		$loader = AB_MCP_IT_Sites::docroot( 'b' ) . '/wp-content/mu-plugins/' . \AB_MCP_Preview_Protection::LOADER_FILE;
		if ( is_file( $loader ) ) {
			unlink( $loader );
		}
	}

	public static function tearDownAfterClass(): void {
		AB_MCP_IT_Sites::reset( 'a' );
	}

	public function testOnlyTheUnchangedReportOfAPreparedCopyIsTakenAndEveryOtherIsAnUnknownRoute(): void {
		$no = self::no_route();

		// Preparing only from the handler, as the person who clicked.
		$nonce = wp_create_nonce( 'ab_mcp_staging_copy' );
		$admin = get_current_user_id();
		$none  = static function ( string $case, array $ended, string $how ): void {
			self::assertSame( $how, $ended[0], $case . ': ' . implode( ':', $ended ) );
			self::assertNull( AB_MCP_Sync_Order::row_read( self::SECRET ), $case . ': no secret.' );
		};
		$editor = wp_insert_user(
			array(
				'user_login' => 'redaktion-k1a',
				'user_pass'  => wp_generate_password(),
				'role'       => 'editor',
			)
		);
		self::assertIsInt( $editor );
		wp_set_current_user( $editor );
		$none( 'without the right', self::clicked( array( '_wpnonce' => wp_create_nonce( 'ab_mcp_staging_copy' ) ) ), 'die' );
		wp_set_current_user( $admin );
		$none( 'as a GET', self::clicked( array( '_wpnonce' => $nonce ), 'GET' ), 'die' );
		$none( 'a wrong nonce', self::clicked( array( '_wpnonce' => wp_create_nonce( 'ab_mcp_staging_anchor' ) ) ), 'die' );
		$token = new ReflectionProperty( AB_MCP_Auth::class, 'current_token_hash' );
		$token->setValue( null, str_repeat( 'd', 64 ) );
		try {
			$none( 'with a token', self::clicked( array( '_wpnonce' => $nonce ) ), 'redirect' );
		} finally {
			$token->setValue( null, '' );
		}
		self::assertIsArray( AB_MCP_Staging::save( 'staging', '', null, $admin, 'form' ) );
		$none( 'a confirmed staging site (N2)', self::clicked( array( '_wpnonce' => $nonce ) ), 'redirect' );
		self::assertSame( 'staging', AB_MCP_Staging::role(), 'N2: the role stays.' );
		self::assertIsArray( AB_MCP_Staging::save( 'unconfirmed', '', null, $admin, 'form' ) );
		self::foreign_home(
			static function () use ( $none, $nonce ): void {
				$none( 'the row home foreign (same_db)', self::clicked( array( '_wpnonce' => $nonce ) ), 'redirect' );
			}
		);

		// Without a preparation.
		self::assertSame( array( 404, $no ), array_slice( self::report( self::claim( random_bytes( 32 ) ) ), 0, 2 ), 'without a preparation' );

		// The click: the role production confirmed, the secret stored.
		self::assertSame( 'redirect', self::clicked( array( '_wpnonce' => $nonce ) )[0] );
		self::assertSame( 'production', AB_MCP_Staging::role() );
		$key = self::key();

		$copy   = self::keypair();
		$cases  = array(
			'to'         => self::claim( $key, $copy, array( 'to' => 'https://andere-site.example' ) ),
			'from'       => self::claim( $key, $copy, array( 'from' => 'https://dritte-site.example' ) ),
			'source_id'  => self::claim( $key, $copy, array( 'source_id' => bin2hex( random_bytes( 16 ) ) ) ),
			'key_id'     => self::claim( $key, $copy, array( 'key_id' => bin2hex( random_bytes( 16 ) ) ) ),
			'public_key' => self::claim( $key, $copy, self::keypair() ),
			'tag'        => self::claim( $key, $copy, array( 'tag' => hash( 'sha256', 'x' ) ) ),
			'own address' => self::claim( $key, array( 'from' => self::live() ) + $copy ),
			'no https'   => self::claim( $key, array( 'from' => 'http://kopie.example' ) + $copy ),
		);
		$valid  = self::claim( $key, $copy );
		$answer = hash_hmac( 'sha256', 'ab-copy/1|answer|ok|' . hash( 'sha256', $valid ), $key );
		$cases['mac of an answer'] = self::claim( $key, $copy, array( 'mac' => $answer ) );
		$before = self::table();
		foreach ( $cases as $case => $header ) {
			self::assertSame( array( 404, $no ), array_slice( self::report( $header ), 0, 2 ), $case );
			self::assertSame( $before, self::table(), $case . ': the options table unchanged.' );
		}
		self::assertSame( array( 404, $no ), array_slice( self::report( $valid, array( 'x' => '1' ) ), 0, 2 ), 'another parameter' );
		self::foreign_home(
			function () use ( $valid, $no ): void {
				$foreign = self::table();
				self::assertSame( array( 404, $no ), array_slice( self::report( $valid ), 0, 2 ), 'the row home is not the origin' );
				self::assertSame( $foreign, self::table(), 'the row home: the options table unchanged.' );
			}
		);

		// The evidence: the unchanged report is taken.
		$ok = self::report( $valid );
		self::assertSame( 200, $ok[0], wp_json_encode( $ok[1] ) );
		self::assertSame( 'ok', $ok[1]['result'] );
		self::assertSame( hash( 'sha256', $valid ), $ok[1]['claim'] );
		self::assertTrue( hash_equals( $answer, (string) $ok[1]['mac'] ), 'The answer is bound to the report.' );
		self::assertNull( AB_MCP_Sync_Order::row_read( self::SECRET ), 'The secret is gone, read past every cache.' );
		self::assertIsString( AB_MCP_Sync_Order::row_read( self::DONE ), 'The receipt stands.' );
		self::assertSame( $ok, self::report( $valid ), 'The same header: the same answer, byte for byte.' );
		$other = self::claim( $key, self::keypair() );
		$used  = self::report( $other );
		self::assertSame( 200, $used[0] );
		self::assertSame( 'used', $used[1]['result'] );
		self::assertSame( hash_hmac( 'sha256', 'ab-copy/1|answer|used|' . self::live(), $key ), $used[1]['mac'] );

		// Past its end: silence, and the secret goes with the first request.
		self::assertSame( 'redirect', self::clicked( array( '_wpnonce' => $nonce ) )[0] );
		self::assertNull( AB_MCP_Sync_Order::row_read( self::DONE ), 'A new preparation: the old receipt is gone.' );
		$key   = self::key();
		$row   = get_option( self::SECRET );
		$row['until'] = time() - 1;
		AB_MCP_Sync_Key::store_secret( self::SECRET, $row );
		// H2: the first read of the secret (in tidy()) fails, the second reads
		// it: the coupling checks its end itself; no pair, no anchor.
		$was   = array( AB_MCP_Staging::record()['pair'], self::active(), null );
		$reads = 0;
		$first = static function ( $query ) use ( &$reads ) {
			return 0 === stripos( ltrim( (string) $query ), 'SELECT' ) && false !== strpos( (string) $query, "option_name = '" . self::SECRET . "'" ) && 1 === ++$reads ? 'SELECT option_value FROM ab_mcp_no_table' : $query;
		};
		add_filter( 'query', $first );
		try {
			$late = self::report( self::claim( $key, self::keypair() ) );
		} finally {
			remove_filter( 'query', $first );
		}
		self::assertSame( array( 404, $no ), array_slice( $late, 0, 2 ), 'past its end, its first read failing (H2)' );
		self::assertSame( $was, array( AB_MCP_Staging::record()['pair'], self::active(), AB_MCP_Sync_Order::row_read( self::DONE ) ), 'H2: no coupling; pair and anchor as they were.' );
		self::assertSame( array( 404, $no ), array_slice( self::report( self::claim( $key, self::keypair() ) ), 0, 2 ), 'past its end' );
		self::assertNull( AB_MCP_Sync_Order::row_read( self::SECRET ), 'past its end: the secret is gone.' );

		// K-2 of Beh-3: a receipt from before key_id beside the secret of a
		// new preparation, and the secret does not go: the receipt stays,
		// and no second copy couples.
		self::assertSame( 'redirect', self::clicked( array( '_wpnonce' => $nonce ) )[0] );
		$hex = str_repeat( 'a', 64 );
		AB_MCP_Sync_Key::store_secret( self::DONE, array( 'tag' => $hex, 'claim' => $hex, 'answer' => '{}', 'used' => $hex, 'from' => 'https://kopie-alt.example', 'until' => time() + HOUR_IN_SECONDS ) );
		$was  = array( AB_MCP_Staging::record()['pair'], self::active() );
		$keep = static function ( $query ) {
			return 0 === stripos( ltrim( (string) $query ), 'DELETE' ) && false !== strpos( (string) $query, "'" . self::SECRET . "'" ) ? 'SELECT 1 FROM ab_mcp_no_table' : $query;
		};
		add_filter( 'query', $keep );
		try {
			$kept = self::report( self::claim( self::key(), self::keypair() ) );
		} finally {
			remove_filter( 'query', $keep );
		}
		self::assertSame( array( 404, $no ), array_slice( $kept, 0, 2 ), 'K-2: the old receipt is past its end.' );
		self::assertIsString( AB_MCP_Sync_Order::row_read( self::SECRET ), 'K-2: the secret did not go.' );
		self::assertIsString( AB_MCP_Sync_Order::row_read( self::DONE ), 'K-2: so the receipt stays (red before: gone).' );
		self::assertSame( array( 404, $no ), array_slice( self::report( self::claim( self::key(), self::keypair() ) ), 0, 2 ), 'K-2: no second copy couples.' );
		self::assertSame( $was, array( AB_MCP_Staging::record()['pair'], self::active() ), 'K-2: pair and anchor as they were.' );
		self::assertSame( array( null, null ), array( AB_MCP_Sync_Order::row_read( self::SECRET ), AB_MCP_Sync_Order::row_read( self::DONE ) ), 'K-2: then both go.' );
	}

	public function testTheAnchorChangesInSingleRowsWithAnActiveAnchorAfterEachOfThem(): void {
		$no    = self::no_route();
		$nonce = wp_create_nonce( 'ab_mcp_staging_copy' );
		$admin = get_current_user_id();

		// The first copy couples: the pair with the source copy, its address
		// as save() stores it (N1), its key the active anchor.
		$old  = self::coupled( 'https://kopie-0.example', $nonce );
		$pair = AB_MCP_Staging::record()['pair'];
		self::assertSame( array( 'https://kopie-0.example', 'staging', 'copy', $admin ), array( $pair['partner_url'], $pair['partner_role'], $pair['source'], $pair['user_id'] ) );

		// The order: one row at a time; before each an active anchor, the old
		// one up to the pair, the new one from it.
		self::assertSame( 'redirect', self::clicked( array( '_wpnonce' => $nonce ) )[0] );
		$new  = self::keypair();
		$log  = array();
		$note = static function ( $option ) use ( &$log ) {
			if ( in_array( $option, self::ROWS, true ) ) {
				$log[] = array( $option, self::active() );
			}
		};
		foreach ( array( 'add_option', 'update_option', 'delete_option' ) as $hook ) {
			add_action( $hook, $note );
		}
		try {
			$ok = self::report( self::claim( self::key(), array( 'from' => 'https://kopie-1.example' ) + $new ) );
		} finally {
			foreach ( array( 'add_option', 'update_option', 'delete_option' ) as $hook ) {
				remove_action( $hook, $note );
			}
		}
		self::assertSame( 'ok', $ok[1]['result'] ?? null, $ok[2] );
		self::assertSame(
			array(
				array( self::ANCHOR, $old['key_id'] ),
				array( 'ab_mcp_options', $old['key_id'] ),
				array( self::DONE, $new['key_id'] ),
				array( self::RETIRED, $new['key_id'] ),
				array( self::ANCHOR, $new['key_id'] ),
				array( self::SECRET, $new['key_id'] ),
			),
			$log
		);
		self::assertTrue( AB_MCP_Sync_Anchor::retired( $old['key_id'] ), 'The key the new one replaces is retired.' );
		$old = $new;

		// An abort (no undo runs): after (a) the old anchor stands, from (b) on
		// the new one; the next report of the same header ends with ok.
		$n      = 1;
		$aborts = array(
			'(a)' => array( 'pre_update_option_ab_mcp_options', 1, false ),
			'(b)' => array( 'pre_update_option_' . self::DONE, 1, true ),
			'(c)' => array( 'pre_update_option_' . self::RETIRED, 1, true ),
			'(d)' => array( 'pre_update_option_' . self::ANCHOR, 2, true ),
			'(e)' => array( 'delete_option', 1, true ),
		);
		foreach ( $aborts as $after => list( $hook, $nth, $switched ) ) {
			$from = 'https://kopie-' . ( ++$n ) . '.example';
			self::assertSame( 'redirect', self::clicked( array( '_wpnonce' => $nonce ) )[0] );
			$new    = self::keypair();
			$header = self::claim( self::key(), array( 'from' => $from ) + $new );
			$calls  = 0;
			$stop   = static function ( $value ) use ( &$calls, $nth, $hook ) {
				if ( ( 'delete_option' !== $hook || self::SECRET === $value ) && ++$calls === $nth ) {
					throw new LogicException( 'abort' );
				}
				return $value;
			};
			add_filter( $hook, $stop );
			try {
				self::report( $header );
				self::fail( 'after ' . $after . ': the report ran through.' );
			} catch ( LogicException $e ) {
				self::assertSame( 'abort', $e->getMessage() );
			} finally {
				remove_filter( $hook, $stop );
			}
			self::assertSame( $switched ? $new['key_id'] : $old['key_id'], self::active(), 'after ' . $after . ': an active anchor.' );
			$again = self::report( $header );
			self::assertSame( 'ok', $again[1]['result'] ?? null, 'after ' . $after . ': ' . $again[2] );
			self::assertSame( $new['key_id'], self::active(), 'after ' . $after . ': the new anchor.' );
			self::assertSame( $from, AB_MCP_Staging::record()['pair']['partner_url'] );
			$old = $new;
		}

		// A write that does not go through at (a) to (d): undone, silence, the
		// secret stays; the same header later ends with ok.
		foreach ( array( '(a)' => self::ANCHOR, '(b)' => 'ab_mcp_options', '(c)' => self::DONE, '(d)' => self::RETIRED ) as $at => $option ) {
			$from = 'https://kopie-' . ( ++$n ) . '.example';
			self::assertSame( 'redirect', self::clicked( array( '_wpnonce' => $nonce ) )[0] );
			$new    = self::keypair();
			$header = self::claim( self::key(), array( 'from' => $from ) + $new );
			$record = AB_MCP_Staging::record();
			$keep   = static function ( $value, $before ) {
				unset( $value );
				return $before;
			};
			add_filter( 'pre_update_option_' . $option, $keep, 10, 2 );
			try {
				$refused = self::report( $header );
			} finally {
				remove_filter( 'pre_update_option_' . $option, $keep, 10 );
			}
			self::assertSame( array( 404, $no ), array_slice( $refused, 0, 2 ), $at );
			self::assertSame( $old['key_id'], self::active(), $at . ': the old anchor stands.' );
			self::assertSame( $record, AB_MCP_Staging::record(), $at . ': the pair as it was.' );
			self::assertNull( AB_MCP_Sync_Order::row_read( self::DONE ), $at . ': no receipt.' );
			self::assertIsString( AB_MCP_Sync_Order::row_read( self::SECRET ), $at . ': the secret stays.' );
			$again = self::report( $header );
			self::assertSame( 'ok', $again[1]['result'] ?? null, $at . ': ' . $again[2] );
			self::assertSame( $new['key_id'], self::active() );
			$old = $new;
		}

		// A row that does not read (its query fails): silence, the table unchanged.
		self::assertSame( 'redirect', self::clicked( array( '_wpnonce' => $nonce ) )[0] );
		$new    = self::keypair();
		$header = self::claim( self::key(), array( 'from' => 'https://kopie-' . ( ++$n ) . '.example' ) + $new );
		foreach ( array( self::DONE, self::SECRET, self::ANCHOR ) as $option ) {
			$before = self::table();
			$break  = static function ( $query ) use ( $option ) {
				return 0 === stripos( ltrim( (string) $query ), 'SELECT' ) && false !== strpos( (string) $query, "option_name = '" . $option . "'" ) ? 'SELECT option_value FROM ab_mcp_no_table' : $query;
			};
			add_filter( 'query', $break );
			try {
				$unread = self::report( $header );
			} finally {
				remove_filter( 'query', $break );
			}
			self::assertSame( array( 404, $no ), array_slice( $unread, 0, 2 ), $option . ' does not read' );
			self::assertSame( $before, self::table(), $option . ' does not read: the table unchanged.' );
			self::assertSame( $old['key_id'], self::active() );
		}
		self::assertSame( 'ok', self::report( $header )[1]['result'] ?? null );
		self::assertSame( $new['key_id'], self::active() );
		$old = $new;

		// B8: nothing is withdrawn before the new stands, and ok only on a
		// confirmed anchor. H3: an abort after (d), then the pair read stale
		// (a cache that missed the write): next stays, no ok; later ok.
		self::assertSame( 'redirect', self::clicked( array( '_wpnonce' => $nonce ) )[0] );
		$image  = get_option( 'ab_mcp_options' );
		$new    = self::keypair();
		$header = self::claim( self::key(), array( 'from' => 'https://kopie-' . ( ++$n ) . '.example' ) + $new );
		$calls  = 0;
		$stop   = static function ( $value ) use ( &$calls ) {
			if ( 2 === ++$calls ) {
				throw new LogicException( 'abort' );
			}
			return $value;
		};
		add_filter( 'pre_update_option_' . self::ANCHOR, $stop );
		try {
			self::report( $header );
			self::fail( 'H3: the report ran through.' );
		} catch ( LogicException $e ) {
			self::assertSame( 'abort', $e->getMessage() );
		} finally {
			remove_filter( 'pre_update_option_' . self::ANCHOR, $stop );
		}
		$stale = static fn() => $image;
		add_filter( 'option_ab_mcp_options', $stale );
		try {
			// A reader without the lock reads anchor and pair from the cache:
			// next waits for the new address, the pair read names the old
			// one, whose key is retired (d): neither holds for it.
			$seen         = self::active();
			$stale_answer = self::report( $header );
		} finally {
			remove_filter( 'option_ab_mcp_options', $stale );
		}
		self::assertNull( $seen, 'active() without a stand: neither the old anchor nor the new one on a pair read stale (red where it reads past the cache: the new one).' );
		self::assertSame( 'ok', $stale_answer[1]['result'] ?? null, 'H3: anchor and pair read once past every cache, not stale: ok (red before: no ok).' );
		self::assertIsString( AB_MCP_Sync_Order::row_read( self::DONE ), 'HOCH of the confirmation: the receipt stays (red before: gone, so a second copy could couple).' );
		self::assertSame( $new['key_id'], self::active(), 'H3: next became the anchor.' );
		self::assertSame( 'ok', self::report( $header )[1]['result'] ?? null, 'H3: later ok.' );
		self::assertSame( $new['key_id'], self::active() );
		$old = $new;

		// H5: an abort after (b) leaves next for the new address; a person
		// changes the pair, the pair read stale (the options as before the
		// copy), and the old key cannot be kept as retired: the pair stays,
		// and next still holds.
		$before_pair = get_option( 'ab_mcp_options' );
		self::assertSame( 'redirect', self::clicked( array( '_wpnonce' => $nonce ) )[0] );
		$new    = self::keypair();
		$from   = 'https://kopie-' . ( ++$n ) . '.example';
		$header = self::claim( self::key(), array( 'from' => $from ) + $new );
		$stop   = static function () {
			throw new LogicException( 'abort' );
		};
		add_filter( 'pre_update_option_' . self::DONE, $stop );
		try {
			self::report( $header );
			self::fail( 'H5: the report ran through.' );
		} catch ( LogicException $e ) {
			self::assertSame( 'abort', $e->getMessage() );
		} finally {
			remove_filter( 'pre_update_option_' . self::DONE, $stop );
		}
		self::assertSame( $new['key_id'], self::active(), 'H5: from (b) on the new anchor.' );
		$gone  = hash( 'sha256', $old['key_id'] );
		$keep  = static fn( $value, $before ) => in_array( $gone, (array) $value, true ) ? $before : $value;
		$stale = static fn() => $before_pair;
		add_filter( 'pre_update_option_' . self::RETIRED, $keep, 10, 2 );
		add_filter( 'option_ab_mcp_options', $stale );
		try {
			$refused = AB_MCP_Staging::save( 'production', 'https://anders.example', null, $admin, 'form' );
		} finally {
			remove_filter( 'pre_update_option_' . self::RETIRED, $keep, 10 );
			remove_filter( 'option_ab_mcp_options', $stale );
		}
		self::assertSame( 'ab_mcp_sync_anchor_revoke_failed', is_wp_error( $refused ) ? $refused->get_error_code() : '', 'H5' );
		self::assertSame( array( $from, $new['key_id'] ), array( AB_MCP_Staging::record()['pair']['partner_url'], self::active() ), 'H5: the pair stays, next holds, though the pair read stale (red before: next retired first).' );

		// H3 under the lock of a person: next still waits and holds on the
		// pair as stored, the pair read stale again; a confirmation (nothing
		// prepared) brings next to its end on the stand it reads under the
		// lock: next becomes the active part, the old key is retired.
		add_filter( 'option_ab_mcp_options', $stale );
		try {
			$confirmed = AB_MCP_Sync_Anchor::confirm( 'x', $admin );
		} finally {
			remove_filter( 'option_ab_mcp_options', $stale );
		}
		$anchor = maybe_unserialize( (string) AB_MCP_Sync_Order::row_read( self::ANCHOR ) );
		self::assertSame( 'ab_mcp_sync_anchor_nothing', is_wp_error( $confirmed ) ? $confirmed->get_error_code() : '', 'H3 of a confirmation' );
		self::assertSame( array( $new['key_id'], null, true ), array( $anchor['active']['key_id'] ?? null, $anchor['next'] ?? null, AB_MCP_Sync_Anchor::retired( $old['key_id'] ) ), 'H3 of a confirmation: next became the active part on the stand, though the pair read stale (red where settled() reads the cache: next goes).' );
		$old = $new;

		// M1: a new clone at the place of the paired copy (the same address),
		// and the pair is not written anew (the write keeps what was): the old
		// key is not retired, no ok; later ok.
		self::assertSame( 'redirect', self::clicked( array( '_wpnonce' => $nonce ) )[0] );
		$new    = self::keypair();
		$header = self::claim( self::key(), array( 'from' => $from ) + $new );
		$keep   = static fn( $value, $before ) => $before;
		add_filter( 'pre_update_option_ab_mcp_options', $keep, 10, 2 );
		try {
			$refused = self::report( $header );
		} finally {
			remove_filter( 'pre_update_option_ab_mcp_options', $keep, 10 );
		}
		self::assertSame( array( 404, $no ), array_slice( $refused, 0, 2 ), 'M1: no ok.' );
		self::assertSame( array( $old['key_id'], false ), array( self::active(), AB_MCP_Sync_Anchor::retired( $old['key_id'] ) ), 'M1: the old key stays the anchor.' );
		self::assertSame( 'ok', self::report( $header )[1]['result'] ?? null, 'M1: later ok.' );
		self::assertSame( $new['key_id'], self::active() );
		$old = $new;

		// M3: (d) does not go through, and the undo cannot remove the receipt:
		// the same header gets no ok while the old key is the anchor; the
		// receipt goes and the report is taken anew.
		self::assertSame( 'redirect', self::clicked( array( '_wpnonce' => $nonce ) )[0] );
		$new    = self::keypair();
		$header = self::claim( self::key(), array( 'from' => 'https://kopie-' . ( ++$n ) . '.example' ) + $new );
		$keep   = static fn( $value, $before ) => $before;
		$break  = static function ( $query ) {
			return 0 === stripos( ltrim( (string) $query ), 'DELETE' ) && false !== strpos( (string) $query, "'" . self::DONE . "'" ) ? 'DELETE FROM ab_mcp_no_table' : $query;
		};
		add_filter( 'pre_update_option_' . self::RETIRED, $keep, 10, 2 );
		add_filter( 'query', $break );
		try {
			$refused = self::report( $header );
		} finally {
			remove_filter( 'pre_update_option_' . self::RETIRED, $keep, 10 );
			remove_filter( 'query', $break );
		}
		self::assertSame( array( 404, $no ), array_slice( $refused, 0, 2 ), 'M3: undone, no ok.' );
		self::assertSame( $old['key_id'], self::active(), 'M3: the old anchor stands.' );
		self::assertIsString( AB_MCP_Sync_Order::row_read( self::DONE ), 'M3: the receipt stayed.' );
		self::assertSame( 'ok', self::report( $header )[1]['result'] ?? null, 'M3: ok only once the new key is the anchor.' );
		self::assertSame( $new['key_id'], self::active(), 'M3: the answer says the truth.' );

		// M3 at the same address (a new clone at the place of the paired
		// copy): next goes first, so the old anchor stands and the receipt
		// stays; ok only once the new key is the anchor.
		$old    = $new;
		$from   = AB_MCP_Staging::record()['pair']['partner_url'];
		$filter = static function () use ( $keep, $break ) {
			add_filter( 'pre_update_option_' . self::RETIRED, $keep, 10, 2 );
			add_filter( 'query', $break );
		};
		self::assertSame( 'redirect', self::clicked( array( '_wpnonce' => $nonce ) )[0] );
		$new    = self::keypair();
		$header = self::claim( self::key(), array( 'from' => $from ) + $new );
		$filter();
		try {
			$refused = self::report( $header );
		} finally {
			remove_filter( 'pre_update_option_' . self::RETIRED, $keep, 10 );
			remove_filter( 'query', $break );
		}
		self::assertSame( array( 404, $no ), array_slice( $refused, 0, 2 ), 'M3 at the same address: undone, no ok.' );
		self::assertSame( $old['key_id'], self::active(), 'M3 at the same address: the old anchor stands (red before: the new key held, its next left).' );
		self::assertIsString( AB_MCP_Sync_Order::row_read( self::DONE ), 'M3 at the same address: the receipt stayed.' );
		self::assertSame( 'ok', self::report( $header )[1]['result'] ?? null, 'M3 at the same address: later ok.' );
		self::assertSame( $new['key_id'], self::active() );
	}

	public function testTwoReportsTheLockByHandTheSamePlaceAndNoReport(): void {
		$no    = self::no_route();
		$nonce = wp_create_nonce( 'ab_mcp_staging_copy' );
		$admin = get_current_user_id();
		$old   = self::coupled( 'https://kopie-0.example', $nonce );

		// M3 on the live site: no report comes (the copy does not reach this
		// site): the place waits, and the pair keeps its trust.
		self::assertSame( 'redirect', self::clicked( array( '_wpnonce' => $nonce ) )[0] );
		self::assertSame( 'waiting', AB_MCP_Sync_Copy::state()['state'] );
		self::assertSame( 'https://kopie-0.example', AB_MCP_Staging::record()['pair']['partner_url'] );
		self::assertSame( $old['key_id'], self::active() );

		// Two reports of one preparation (two clones): the first couples, the
		// other is used and changes nothing.
		$key   = self::key();
		$first = self::keypair();
		self::assertSame( 'ok', self::report( self::claim( $key, array( 'from' => 'https://kopie-1.example' ) + $first ) )[1]['result'] ?? null );
		$after = array( self::active(), AB_MCP_Staging::record() );
		self::assertSame( 'used', self::report( self::claim( $key, array( 'from' => 'https://kopie-2.example' ) + self::keypair() ) )[1]['result'] ?? null );
		self::assertSame( $after, array( self::active(), AB_MCP_Staging::record() ), 'The second report changes nothing.' );
		self::assertSame( $first['key_id'], $after[0] );

		// The lock held by hand: silence, the table unchanged, and the pair
		// and the anchor are not written beside it (A4); free again: ok.
		self::assertSame( 'redirect', self::clicked( array( '_wpnonce' => $nonce ) )[0] );
		$new    = self::keypair();
		$header = self::claim( self::key(), array( 'from' => 'https://kopie-3.example' ) + $new );
		$lock   = AB_MCP_Sync_Order::lock( 'ab_mcp_sync_copy_lock', 30 );
		self::assertIsString( $lock );
		try {
			$before = self::table();
			self::assertSame( array( 404, $no ), array_slice( self::report( $header ), 0, 2 ), 'the lock held' );
			self::assertSame( $before, self::table(), 'the lock held: the table unchanged.' );
			foreach ( array(
				'save'    => AB_MCP_Staging::save( 'production', 'https://anders.example', null, $admin, 'form' ),
				'confirm' => AB_MCP_Sync_Anchor::confirm( 'x', $admin ),
				'remove'  => AB_MCP_Staging::remove_pair(),
			) as $what => $busy ) {
				self::assertSame( 'ab_mcp_staging_busy', is_wp_error( $busy ) ? $busy->get_error_code() : '', $what );
			}
			self::assertSame( $before, self::table(), 'the lock held: nothing written beside it.' );
		} finally {
			AB_MCP_Sync_Order::unlock( 'ab_mcp_sync_copy_lock', $lock );
		}
		self::assertSame( 'ok', self::report( $header )[1]['result'] ?? null );
		self::assertSame( $new['key_id'], self::active() );

		// M2: a new clone at the place of the paired copy couples: the pair
		// written anew (who prepared, the source copy, the time), its key
		// active, the old one retired.
		$other = wp_insert_user(
			array(
				'user_login' => 'admin-k1b',
				'user_pass'  => wp_generate_password(),
				'role'       => 'administrator',
			)
		);
		self::assertIsInt( $other );
		wp_set_current_user( $other );
		$was   = AB_MCP_Staging::record()['pair'];
		$clone = self::coupled( 'https://kopie-3.example', wp_create_nonce( 'ab_mcp_staging_copy' ) );
		$pair  = AB_MCP_Staging::record()['pair'];
		self::assertSame( array( 'https://kopie-3.example', 'copy', $other ), array( $pair['partner_url'], $pair['source'], $pair['user_id'] ) );
		self::assertSame( $admin, $was['user_id'] );
		self::assertGreaterThanOrEqual( $was['at'], $pair['at'] );
		self::assertTrue( AB_MCP_Sync_Anchor::retired( $new['key_id'] ), 'M2: the key of the old clone is retired.' );
		self::assertSame( $clone['key_id'], self::active() );

		// H1 (and M2 of Fable): a person changes the pair or the role, or
		// removes the pair, while a preparation waits: its secret and the mark
		// go first; the copy made before couples no more, the place no longer
		// waits, and what the person saved stays.
		$hand    = static fn() => AB_MCP_Staging::save( 'production', 'https://hand.example', null, $other, 'form' );
		$changes = array(
			'the pair confirmed' => array( static fn() => null, static fn() => AB_MCP_Staging::save( 'production', 'https://kopie-3.example', null, $other, 'form' ) ),
			'the row home unread' => array(
				static fn() => null,
				static function () use ( $other ) {
					$break = static fn( $query ) => 0 === stripos( ltrim( (string) $query ), 'SELECT' ) && false !== strpos( (string) $query, "option_name = 'home'" ) ? 'SELECT option_value FROM ab_mcp_no_table' : $query;
					add_filter( 'query', $break );
					try {
						return AB_MCP_Staging::save( 'production', 'https://hand-0.example', null, $other, 'form' );
					} finally {
						remove_filter( 'query', $break );
					}
				},
			),
			'the pair changed' => array( static fn() => null, $hand ),
			'the role changed' => array( static fn() => null, static fn() => AB_MCP_Staging::save( 'unconfirmed', '', null, $other, 'form' ) ),
			'the pair removed' => array( $hand, static fn() => AB_MCP_Staging::remove_pair() ),
		);
		foreach ( $changes as $what => list( $before, $change ) ) {
			$before();
			self::assertSame( 'redirect', self::clicked( array( '_wpnonce' => wp_create_nonce( 'ab_mcp_staging_copy' ) ) )[0] );
			$key = self::key();
			self::assertSame( 'waiting', AB_MCP_Sync_Copy::state()['state'], $what );
			$changed = $change();
			self::assertFalse( is_wp_error( $changed ), $what . ': ' . ( is_wp_error( $changed ) ? $changed->get_error_code() : '' ) );
			$record = AB_MCP_Staging::record();
			self::assertSame( array( null, null ), array( AB_MCP_Sync_Order::row_read( self::SECRET ), self::mark( 'a' ) ), $what . ': secret and mark withdrawn (H1).' );
			self::assertSame( 'none', AB_MCP_Sync_Copy::state()['state'], $what );
			self::assertStringNotContainsString( 'use Check again, and fetching begins by itself.', self::place()[0], $what . ': the place no longer waits.' );
			self::assertSame( array( 404, $no ), array_slice( self::report( self::claim( $key, array( 'from' => 'https://kopie-alt.example' ) ) ), 0, 2 ), $what . ': the copy made before couples no more.' );
			self::assertSame( $record, AB_MCP_Staging::record(), $what . ': what the person saved stays.' );
		}
	}

	public function testTheFirstSaveOnACopyKeepsTheKeyTheLiveSiteConfirmed(): void {
		$admin = get_current_user_id();
		self::assertIsArray( AB_MCP_Staging::save( 'staging', 'https://live.example', null, $admin, 'form' ) );
		// As a copy holds itself after its report was taken (part K2): role and
		// pair with the source copy, the key adopted.
		$raw                   = AB_MCP_Settings::get( AB_MCP_Staging::KEY );
		$raw['role']['source'] = 'copy';
		$raw['pair']['source'] = 'copy';
		AB_MCP_Settings::set( AB_MCP_Staging::KEY, $raw );
		self::assertSame( 'copy', AB_MCP_Staging::record()['role']['source'] );
		$key  = AB_MCP_Sync_Key::current();
		$bind = AB_MCP_Staging::bind();
		self::assertIsArray( $key );

		// A person saves the page: the source becomes the form; the key (the
		// live site confirmed it) and bind() stay (H10, S1).
		self::assertIsArray( AB_MCP_Staging::save( 'staging', 'https://live.example', null, $admin, 'form' ) );
		$record = AB_MCP_Staging::record();
		self::assertSame( array( 'form', 'form' ), array( $record['role']['source'], $record['pair']['source'] ) );
		self::assertSame( $key['key_id'], AB_MCP_Sync_Key::current()['key_id'] ?? null, 'The key the live site confirmed stays.' );
		self::assertSame( $bind, AB_MCP_Staging::bind(), 'A confirmation keeps bind().' );
	}

	public function testACloneReportsOnceAndIsTheStagingSiteOfItsLiveSiteWithTheKeyAnchoredThere(): void {
		$admin = (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'];
		AB_MCP_IT_Sites::reset( 'b' );
		try {
			self::assertSame( 'redirect', self::clicked( array( '_wpnonce' => wp_create_nonce( 'ab_mcp_staging_copy' ) ) )[0] );
			// K4b: while A waits, its place carries the look of free#190 and the sentence with «Check again».
			$waits = self::place()[0];
			self::assertStringContainsString( 'data-ab-auto-look="0"', $waits, 'A waits: its page looks again (red before K4b).' );
			self::assertStringContainsString( 'use Check again, and fetching begins by itself.', $waits );
			self::assertStringNotContainsString( 'data-ab-auto-open', $waits );
			self::cloned( self::COPY );
			$b = self::as_copy(
				array(
					array(
						'call' => 'AB_MCP_Test_Sync_Fetcher::for_sites',
						'as'   => 'fetcher',
					),
					array(
						'call' => 'AB_MCP_Sync_Copy::claim',
						'args' => array( '$fetcher' ),
						'as'   => 'word',
					),
					array(
						'call' => 'AB_MCP_Sync_Copy::claim',
						'args' => array( '$fetcher' ),
						'as'   => 'again',
					),
					array(
						'call' => 'AB_MCP_Staging::record',
						'as'   => 'record',
					),
					array(
						'call' => 'AB_MCP_Sync_Key::current',
						'as'   => 'key',
					),
				)
			);
			self::assertSame( 'staging', $b['record']['role']['value'] ?? null, 'B is the staging site of A (red before K2a: the copy stays production).' );
			self::assertSame( array( 'ok', 'none' ), array( $b['word'], $b['again'] ) );
			self::assertSame( array( self::live() . '/?rest_route=/alphabridge/v1/staging-copy' ), array_column( $b['fetcher']['calls'], 'url' ), 'One report, and the second claim asks nothing.' );
			$pair = $b['record']['pair'];
			self::assertSame( array( self::live(), 'production', 'copy', $admin ), array( $pair['partner_url'], $pair['partner_role'], $pair['source'], $pair['user_id'] ) );
			foreach ( array( 'ab_mcp_sync_copy', 'ab_mcp_sync_copy_try', self::MARK ) as $gone ) {
				self::assertNull( AB_MCP_IT_Sites::option_row( 'b', $gone ), $gone . ' is gone on B.' );
			}

			// On A, written by its server: the anchor is the key of B, via copy.
			wp_cache_flush();
			$active = AB_MCP_Sync_Anchor::active();
			self::assertIsArray( $b['key'] );
			self::assertSame( array( $b['key']['key_id'], 'copy', self::COPY ), array( $active['key_id'] ?? null, $active['via'] ?? null, $active['partner_url'] ?? null ) );

			// K4b: the next look of an open tab shows A connected and the form that fetches when the page opens.
			list( $open, $said ) = self::place();
			self::assertStringContainsString( 'The copy ' . self::COPY . ' reported and its key is confirmed here; that the copy keeps it is not confirmed yet.', $open, '4 of Beh-3: neutral, no «connected».' );
			self::assertStringContainsString( 'value="ab_mcp_staging_copy"', $open, 'M7: beside the copy that stands, the button of a new copy that replaces it (red before: none).' );
			self::assertStringContainsString( 'data-ab-auto-open', $open, 'With a tab open: fetching begins without a click (' . $said . ').' );
			self::assertStringNotContainsString( 'data-ab-auto-look', $open );

			// M1: nothing is fetched without a person, on either site (also not by drawing the page).
			foreach ( array( 'a', 'b' ) as $site ) {
				foreach ( self::FETCH as $row ) {
					self::assertNull( AB_MCP_IT_Sites::option_row( $site, $row ), $row . ' on ' . $site . ': no fetch without a person.' );
				}
			}

			// The first inventory B packs is taken on A.
			$package = self::as_copy(
				array(
					array(
						'call' => 'AB_MCP_Sync_Export::make_for_pair',
						'args' => array( 'inventory', null, null, array() ),
						'as'   => 'package',
					),
				),
				array( AB_MCP_DIR . 'includes/sync/class-sync-export.php' )
			)['package'];
			self::assertIsString( $package['package_id'] ?? null, wp_json_encode( $package ) );
			// Its manifest, signed with the adopted key, holds on A.
			$manifest = AB_MCP_Sync_Manifest::verify( $package['manifest'], array( 'purpose' => 'inventory' ) );
			self::assertIsArray( $manifest, is_wp_error( $manifest ) ? $manifest->get_error_message() : '' );
		} finally {
			AB_MCP_IT_Sites::reset( 'b' );
		}
	}

	public function testACopyWritesNothingBeforeAValidAnswerTakesALostAnswerOnceAndKeepsItsSecretOutOfEveryLog(): void {
		global $wpdb;
		$admin   = (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'];
		$answers = array( __DIR__ . '/support/copy-answers.php' );
		AB_MCP_IT_Sites::reset( 'b' );
		try {
			self::assertSame( 'redirect', self::clicked( array( '_wpnonce' => wp_create_nonce( 'ab_mcp_staging_copy' ) ) )[0] );
			$secret = self::key();
			$forms  = array(
				'raw'    => $secret,
				'hex'    => bin2hex( $secret ),
				'base64' => base64_encode( $secret ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- a form of the secret searched for.
				'b64'    => AB_MCP_Sync_Key::to_base64( $secret ),
			);
			self::cloned( self::COPY );
			// S2: a key a save by hand stored whose role did not arrive (renew() ran, set() not).
			$made = self::as_copy(
				array(
					array(
						'call' => 'remove_action',
						'args' => array( 'shutdown', array( 'AB_MCP_Sync_Copy', 'at_shutdown' ) ),
					),
					array(
						'call' => 'AB_MCP_Sync_Key::renew',
						'as'   => 'key',
					),
				)
			)['key'];
			self::assertIsString( $made['key_id'] ?? null );

			// B10: without a public https address the copy says why it cannot
			// report and the way, and asks nothing (red before: copy_connecting).
			$far = self::as_copy(
				array(
					array(
						'call' => 'remove_all_filters',
						'args' => array( 'ab_mcp_outbound_addresses' ),
					),
					array(
						'call' => 'AB_MCP_Sync_Copy::state',
						'as'   => 'lage',
					),
					array(
						'call' => 'AB_MCP_Sync_Copy::line',
						'args' => array( '$lage' ),
						'as'   => 'line',
					),
					array(
						'call' => 'AB_MCP_Test_Copy_Answers::silent',
						'as'   => 'silent',
					),
					array(
						'call' => 'AB_MCP_Sync_Copy::claim',
						'args' => array( '$silent' ),
						'as'   => 'word',
					),
				),
				$answers
			);
			self::assertSame( array( 'copy_address', 'address', array() ), array( $far['lage']['state'] ?? null, $far['word'], $far['silent']['calls'] ) );
			self::assertSame( 'This copy cannot reach ' . self::live() . ' by itself: it needs a public https address. Use Other ways to connect it with a key.', $far['line'] );

			// The live site does not answer: one header, three times (B13).
			$files = self::files( 'b' );
			$table = self::table( 'b' );
			$one   = self::as_copy(
				array(
					array(
						'call' => 'AB_MCP_Test_Copy_Answers::silent',
						'as'   => 'silent',
					),
					array(
						'call' => 'AB_MCP_Sync_Copy::state',
						'as'   => 'before',
					),
					array(
						'call' => 'AB_MCP_Sync_Copy::claim',
						'args' => array( '$silent' ),
						'as'   => 'word',
					),
					array(
						'call' => 'AB_MCP_Sync_Copy::state',
						'as'   => 'lage',
					),
					array(
						'call' => 'AB_MCP_Sync_Copy::line',
						'args' => array( '$lage' ),
						'as'   => 'line',
					),
					array(
						'call' => 'AB_MCP_Staging::treated_as',
						'as'   => 'treated',
					),
					array(
						'call' => 'AB_MCP_Sync_Key::current',
						'as'   => 'key',
					),
				),
				$answers
			);
			self::assertSame( 'copy_connecting', $one['before']['state'] ?? null, 'Before its first try the copy connects (red before K2b: the place of a live site, waiting).' );
			self::assertSame( array( 'unreached', 3 ), array( $one['word'], count( $one['silent']['calls'] ) ), 'B13: three tries.' );
			self::assertSame( array( $one['silent']['calls'][0]['header'] ), array_unique( array_column( $one['silent']['calls'], 'header' ) ), 'B13: one header.' );
			$try = (int) AB_MCP_IT_Sites::option_row( 'b', self::TRY )['option_value'];
			self::assertSame( array( 'copy_trying', self::live(), $try ), array( $one['lage']['state'], $one['lage']['address'], $one['lage']['at'] ?? null ) );
			// M3: the sentence with its reason and its way, never «by itself» or «Make a staging copy».
			self::assertStringStartsWith( 'No confirmation from ' . self::live() . ' yet. Last try: ', $one['line'] );
			self::assertStringEndsWith( '; or use Other ways.', $one['line'] );
			self::assertStringNotContainsString( 'by itself', $one['line'] );
			self::assertStringNotContainsString( 'staging copy', $one['line'] );
			// S2: that key is no proof; the copy stays production, with it. The
			// role cloned from A is not confirmed at the address of B (its mark
			// names A): B counts as the production site until its report (H1).
			self::assertSame( array( 'production', $made['key_id'] ), array( $one['treated'] ?? null, $one['key']['key_id'] ?? null ) );
			self::assertSame( self::without_try( $table ), self::without_try( self::table( 'b' ) ), 'Nothing before an answer: the table of B as it was, the time of the try aside.' );
			self::assertSame( $files, self::files( 'b' ), 'No file.' );

			// An answer without a valid mac, then again within a minute.
			self::aged();
			$table = self::table( 'b' );
			$two   = self::as_copy(
				array(
					array(
						'call' => 'AB_MCP_Test_Copy_Answers::forged',
						'as'   => 'forged',
					),
					array(
						'call' => 'AB_MCP_Sync_Copy::claim',
						'args' => array( '$forged' ),
						'as'   => 'word',
					),
					array(
						'call' => 'AB_MCP_Sync_Copy::claim',
						'args' => array( '$forged' ),
						'as'   => 'again',
					),
					array(
						'call' => 'AB_MCP_Staging::treated_as',
						'as'   => 'treated',
					),
				),
				$answers
			);
			self::assertSame( array( 'unreached', 'wait', 1, 'production' ), array( $two['word'], $two['again'], count( $two['forged']['calls'] ), $two['treated'] ?? null ) );
			self::assertSame( self::without_try( $table ), self::without_try( self::table( 'b' ) ), 'An answer without a valid mac changes nothing.' );
			self::assertSame( $files, self::files( 'b' ) );

			// same_db: a second address on the table of A (a filter on home_url), twice.
			$probe  = new class() {
				/** @var string[] */
				public $calls = array();
				public function get( $url, $args = array() ) {
					$this->calls[] = (string) $url;
					return new \WP_Error( 'ab_it_probe', 'No request here.' );
				}
			};
			$second = static fn( $url, $path ) => 'https://zweite.example' . $path;
			// M6: with the secret of A past its end, which tidy() would remove.
			$secret = AB_MCP_IT_Sites::option_row( 'a', self::SECRET );
			self::past( 'a', self::SECRET );
			$before = self::table();
			add_filter( 'home_url', $second, 10, 2 );
			try {
				$words = array( AB_MCP_Sync_Copy::claim( $probe ), AB_MCP_Sync_Copy::claim( $probe ), AB_MCP_Sync_Copy::state()['state'] );
			} finally {
				remove_filter( 'home_url', $second, 10 );
			}
			self::assertSame( array( 'same_db', 'same_db', 'same_db' ), $words );
			self::assertSame( array(), $probe->calls, 'same_db: no request.' );
			self::assertSame( $before, self::table(), 'same_db: the table of A byte for byte (M6: no lock, no tidy()).' );
			$wpdb->update( AB_MCP_IT_Sites::prefix( 'a' ) . 'options', array( 'option_value' => $secret['option_value'] ), array( 'option_name' => self::SECRET ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

			// The answer is lost: the same header once more meets the receipt.
			// B13: the second meets the lock of A held (silence), the third
			// the receipt; then B waits for its own lock. With SAVEQUERIES,
			// and the DELETE of the row of the try failing.
			self::aged();
			$kept  = array( AB_MCP_IT_Sites::option_row( 'b', 'ab_mcp_options' ), AB_MCP_IT_Sites::option_row( 'b', self::SECRET ), AB_MCP_IT_Sites::option_row( 'b', self::MARK ) );
			$logs  = self::logs();
			$three = self::as_copy(
				array(
					array(
						'call' => 'AB_MCP_Test_Copy_Answers::breaks',
						'args' => array( self::TRY ),
						'as'   => 'saved',
					),
					array(
						'call' => 'AB_MCP_Test_Copy_Answers::lossy',
						'args' => array( AB_MCP_IT_Sites::prefix( 'a' ) ),
						'as'   => 'lossy',
					),
					array(
						'call' => 'AB_MCP_Sync_Copy::claim',
						'args' => array( '$lossy' ),
						'as'   => 'word',
					),
					array(
						'call' => 'AB_MCP_Test_Copy_Answers::trail',
						'as'   => 'trail',
					),
					array(
						'call' => 'AB_MCP_Staging::record',
						'as'   => 'record',
					),
					array(
						'call' => 'AB_MCP_Sync_Key::current',
						'as'   => 'key',
					),
				),
				$answers
			);
			$calls = $three['lossy']['calls'];
			self::assertSame( array( true, 'ok', 'staging', 3 ), array( $three['saved'], $three['word'], $three['record']['role']['value'] ?? null, count( $calls ) ), 'B13 (red before: unreached after two).' );
			self::assertSame( array( $calls[0]['header'] ), array_unique( array_column( $calls, 'header' ) ), 'The same header each time.' );
			self::assertStringContainsString( 'rest_no_route', $three['lossy']['answers'][1], 'The lock of A held: silence.' );
			self::assertSame( $three['lossy']['answers'][0], $three['lossy']['answers'][2], 'The same answer byte for byte.' );
			self::assertStringContainsString( '"result":"ok"', $three['lossy']['answers'][2] );
			$pair = maybe_unserialize( (string) AB_MCP_IT_Sites::option_row( 'a', 'ab_mcp_options' )['option_value'] )[ AB_MCP_Staging::KEY ]['pair'] ?? array();
			wp_cache_flush();
			self::assertSame( array( $three['key']['key_id'], self::COPY, self::live() ), array( self::active(), $pair['partner_url'] ?? null, $three['record']['pair']['partner_url'] ?? null ), 'One pair, one anchor: the key of B.' );
			self::assertSame( 'connected', AB_MCP_Sync_Copy::state()['state'], 'B11: the receipt of the pair and the anchor that stand.' );
			// Protocol: the secret in no log, address, answer or row of either site.
			self::assertNotSame( array(), $three['trail']['queries'], 'SAVEQUERIES logged.' );
			self::assertStringContainsString( 'AB_IT_BROKEN', (string) wp_json_encode( $three['trail']['errors'] ), 'The write failed in the database.' );
			$seen = array(
				'the logs of wpdb on B'       => self::flat( $three['trail'] ),
				'the requests'                => self::flat( $calls ),
				'the answers'                 => self::flat( $three['lossy']['answers'] ),
				'error_log of A and B'        => self::logs( $logs ),
				'the options table of A'      => self::flat( self::table( 'a' ) ),
				'the options table of B'      => self::flat( self::table( 'b' ) ),
				'what claim() gave on B'      => self::flat( $three['word'] ),
			);
			self::assertStringContainsString( 'AB_IT_BROKEN', $seen['error_log of A and B'], 'error_log took the failed write.' );
			foreach ( $seen as $where => $text ) {
				foreach ( $forms as $form => $value ) {
					self::assertFalse( false !== strpos( $text, $value ), 'The secret (' . $form . ') is not in ' . $where . '.' );
				}
			}

			// S2, limit (b): the key stood, the role did not; the next try names
			// a new key and meets used: the secret and the key go, the mark stays.
			$wpdb->update( AB_MCP_IT_Sites::prefix( 'b' ) . 'options', array( 'option_value' => $kept[0]['option_value'] ), array( 'option_name' => 'ab_mcp_options' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->insert( AB_MCP_IT_Sites::prefix( 'b' ) . 'options', $kept[1] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->insert( AB_MCP_IT_Sites::prefix( 'b' ) . 'options', $kept[2] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->delete( AB_MCP_IT_Sites::prefix( 'b' ) . 'options', array( 'option_name' => self::TRY ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			// M4: the DELETE of the secret fails: the mark keeps no word, so the
			// next request tries again.
			$kept = self::as_copy(
				array(
					array(
						'call' => 'AB_MCP_Test_Copy_Answers::breaks',
						'args' => array( self::SECRET ),
						'as'   => 'saved',
					),
					array(
						'call' => 'AB_MCP_Test_Sync_Fetcher::for_sites',
						'as'   => 'fetcher',
					),
					array(
						'call' => 'AB_MCP_Sync_Copy::claim',
						'args' => array( '$fetcher' ),
						'as'   => 'word',
					),
				),
				$answers
			);
			self::assertSame( array( true, 'used' ), array( $kept['saved'], $kept['word'] ) );
			wp_cache_flush();
			self::assertSame( 'connected', AB_MCP_Sync_Copy::state()['state'], '4 of Beh-3: no lost; the receipt of B stands, and the place says neutrally that B reported.' );
			self::assertIsArray( AB_MCP_IT_Sites::option_row( 'b', self::SECRET ), 'M4: the secret did not go.' );
			self::assertNull( self::mark( 'b' )['word'] ?? null, 'M4: the mark keeps no word while the secret stays.' );
			self::aged();
			$four = self::as_copy(
				array(
					array(
						'call' => 'AB_MCP_Test_Sync_Fetcher::for_sites',
						'as'   => 'fetcher',
					),
					array(
						'call' => 'AB_MCP_Sync_Copy::claim',
						'args' => array( '$fetcher' ),
						'as'   => 'word',
					),
					array(
						'call' => 'AB_MCP_Sync_Copy::state',
						'as'   => 'lage',
					),
					array(
						'call' => 'AB_MCP_Sync_Key::current',
						'as'   => 'key',
					),
					array(
						'call' => 'AB_MCP_Staging::treated_as',
						'as'   => 'treated',
					),
				)
			);
			self::assertSame( array( 'used', 1, 'copy_used', null, 'production' ), array( $four['word'], count( $four['fetcher']['calls'] ), $four['lage']['state'], $four['key'], $four['treated'] ?? null ) );
			self::assertSame( array( null, 'used' ), array( AB_MCP_IT_Sites::option_row( 'b', self::SECRET ), self::mark( 'b' )['word'] ?? null ) );

			// Past its end the receipt of A goes with the first request.
			self::past( 'a', self::DONE );
			self::assertSame( 'expired', AB_MCP_Sync_Copy::state()['state'] );
			self::assertNull( AB_MCP_IT_Sites::option_row( 'a', self::DONE ) );

			// A receipt from before key_id (a32025da), still within its end,
			// counts as past it and goes (5 of Beh-3).
			$hex = str_repeat( 'a', 64 );
			AB_MCP_Sync_Key::store_secret( self::DONE, array( 'tag' => $hex, 'claim' => $hex, 'answer' => '{}', 'used' => $hex, 'from' => self::COPY, 'until' => time() + HOUR_IN_SECONDS ) );
			self::assertSame( 'expired', AB_MCP_Sync_Copy::state()['state'], '5 of Beh-3: past its end (red before: unread, and no button).' );
			self::assertNull( AB_MCP_IT_Sites::option_row( 'a', self::DONE ), '5 of Beh-3: and gone.' );

			// A new copy past its end: the secret goes on A and B with the
			// first request, the mark of B stays with the word expired, no
			// request; until a person saves role or pair on B (M3).
			self::assertSame( 'redirect', self::clicked( array( '_wpnonce' => wp_create_nonce( 'ab_mcp_staging_copy' ) ) )[0] );
			self::cloned( self::COPY );
			self::past( 'a', self::SECRET );
			self::past( 'b', self::SECRET );
			self::past( 'b', self::MARK );
			self::assertSame( 'expired', AB_MCP_Sync_Copy::state()['state'] );
			self::assertNull( AB_MCP_IT_Sites::option_row( 'a', self::SECRET ) );
			// M5: on the way of an ordinary request (at_shutdown()), not state().
			$five = self::as_copy(
				array(
					array(
						'call' => 'remove_action',
						'args' => array( 'shutdown', array( 'AB_MCP_Sync_Copy', 'at_shutdown' ) ),
					),
					array(
						'call' => 'AB_MCP_Sync_Copy::at_shutdown',
					),
					array(
						'call' => 'AB_MCP_Test_Copy_Answers::silent',
						'as'   => 'silent',
					),
					array(
						'call' => 'AB_MCP_Sync_Copy::claim',
						'args' => array( '$silent' ),
						'as'   => 'word',
					),
					array(
						'call' => 'AB_MCP_Sync_Copy::state',
						'as'   => 'lage',
					),
					array(
						'call' => 'get_option',
						'args' => array( self::SECRET ),
						'as'   => 'secret',
					),
					array(
						'call' => 'get_option',
						'args' => array( self::MARK, null ),
						'as'   => 'mark',
					),
					array(
						'call' => 'AB_MCP_Staging::save',
						'args' => array( 'staging', self::live(), null, $admin, 'form' ),
						'as'   => 'saved',
					),
					array(
						'call' => 'AB_MCP_Sync_Copy::state',
						'as'   => 'then',
					),
				),
				$answers
			);
			self::assertSame( array( 'none', array(), 'copy_expired', false, 'expired' ), array( $five['word'], $five['silent']['calls'], $five['lage']['state'], $five['secret'], $five['mark']['word'] ?? null ), 'M5: the first request past its end removes the secret.' );
			self::assertArrayHasKey( 'role_changed', $five['saved'], (string) wp_json_encode( $five['saved'] ) );
			self::assertSame( array( null, 'none' ), array( self::mark( 'b' ), $five['then']['state'] ), 'Saving role or pair on the copy removes its mark.' );

			// H4: while B waits for the answer, a person saves a pair on B by
			// hand; the answer ok then takes nothing: the pair stays.
			self::assertSame( 'redirect', self::clicked( array( '_wpnonce' => wp_create_nonce( 'ab_mcp_staging_copy' ) ) )[0] );
			self::cloned( self::COPY );
			$six = self::as_copy(
				array(
					array(
						'call' => 'AB_MCP_Test_Copy_Answers::meanwhile',
						'args' => array( 'https://anders-staging.example', $admin ),
						'as'   => 'meanwhile',
					),
					array(
						'call' => 'AB_MCP_Sync_Copy::claim',
						'args' => array( '$meanwhile' ),
						'as'   => 'word',
					),
					array(
						'call' => 'AB_MCP_Staging::record',
						'as'   => 'record',
					),
				),
				$answers
			);
			self::assertSame( array( 'none', 1, '"result":"ok"' ), array( $six['word'], count( $six['meanwhile']['calls'] ), substr( (string) ( $six['meanwhile']['answers'][0] ?? '' ), 1, 13 ) ), 'H4: A answered ok, B took nothing and sends no second header (4 of Beh-3; red before: 2).' );
			wp_cache_flush();
			self::assertSame( 'connected', AB_MCP_Sync_Copy::state()['state'], '4 of Beh-3: no lost; the place says neutrally that the copy reported.' );
			// B11: the receipt of the pair before says nothing once a person changed the pair.
			self::assertIsArray( AB_MCP_Staging::save( 'production', 'https://neu-staging.example', null, $admin, 'form' ) );
			self::assertSame( 'none', AB_MCP_Sync_Copy::state()['state'], 'B11 (red before: connected).' );
			$stored = maybe_unserialize( (string) AB_MCP_IT_Sites::option_row( 'b', 'ab_mcp_options' )['option_value'] )[ AB_MCP_Staging::KEY ] ?? array();
			self::assertSame( array( 'production', 'https://anders-staging.example', 'form' ), array( $stored['role']['value'] ?? null, $stored['pair']['partner_url'] ?? null, $stored['pair']['source'] ?? null ), 'H4: the pair saved by hand stays in the table of B, though B kept the options it read before (red before: the pair as B read it).' );
			self::assertSame( array( null, null ), array( AB_MCP_IT_Sites::option_row( 'b', self::SECRET ), self::mark( 'b' ) ), 'H4: secret and mark gone on B.' );

			// MITTEL of the confirmation: while B waits for the answer, a
			// younger preparation comes over B; the answer takes nothing, and
			// the younger secret stays with its mark.
			self::assertSame( 'redirect', self::clicked( array( '_wpnonce' => wp_create_nonce( 'ab_mcp_staging_copy' ) ) )[0] );
			self::cloned( self::COPY );
			$until = self::mark( 'b' )['until'] ?? 0;
			$seven = self::as_copy(
				array(
					array(
						'call' => 'AB_MCP_Test_Copy_Answers::younger',
						'as'   => 'younger',
					),
					array(
						'call' => 'AB_MCP_Sync_Copy::claim',
						'args' => array( '$younger' ),
						'as'   => 'word',
					),
				),
				$answers
			);
			self::assertSame( 'none', $seven['word'] );
			self::assertNotNull( AB_MCP_IT_Sites::option_row( 'b', self::SECRET ), 'The younger secret stays on B (red before: gone).' );
			self::assertSame( $until + 1, self::mark( 'b' )['until'] ?? null, 'Its mark stays.' );
		} finally {
			AB_MCP_IT_Sites::reset( 'b' );
		}
	}

	/** Prepare as the current user, with the box, and B is the clone of A at its own address. */
	private static function a_copy(): void {
		AB_MCP_IT_Sites::reset( 'b' );
		self::assertSame( 'redirect', self::clicked( array( '_wpnonce' => wp_create_nonce( 'ab_mcp_staging_copy' ) ) )[0] );
		self::cloned( self::COPY );
	}

	/** The calls of B that report with $answers, and what the person finds then. */
	private static function arrives( string $answers = 'AB_MCP_Test_Sync_Fetcher::for_sites' ): array {
		return array(
			array(
				'call' => $answers,
				'as'   => 'live',
			),
			array(
				'call' => 'AB_MCP_Sync_Copy::claim',
				'args' => array( '$live' ),
				'as'   => 'word',
			),
			array(
				'call' => 'AB_MCP_Staging::role',
				'as'   => 'role',
			),
			array(
				'call' => 'AB_MCP_Preview_Protection::summary',
				'as'   => 'private',
			),
			array(
				'call' => 'AB_MCP_Site_Mode::is_full',
				'as'   => 'writes',
			),
			array(
				'call' => 'AB_MCP_Site_Mode::full_since_text',
				'as'   => 'since',
			),
		);
	}

	/** What a visitor of B gets, over HTTP: the front page and the posts over REST. B answers there at its own address, so its options name that one for the time of the look. */
	private static function visitor_of_b(): array {
		global $wpdb;
		$table = AB_MCP_IT_Sites::prefix( 'b' ) . 'options';
		$home  = AB_MCP_IT_Sites::url( 'b' );
		$rows  = $wpdb->get_results( "SELECT option_id, option_value FROM `$table`", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$mark  = AB_MCP_Settings::site_mark( self::COPY );
		foreach ( $rows as $row ) {
			$new = is_serialized( $row['option_value'] ) ? serialize( self::replaced( unserialize( $row['option_value'] ), array( self::COPY => $home, $mark => AB_MCP_Settings::site_mark( $home ) ) ) ) : str_replace( self::COPY, $home, $row['option_value'] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize,WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- the copy at the address its server has.
			if ( $new !== $row['option_value'] ) {
				$wpdb->update( $table, array( 'option_value' => $new ), array( 'option_id' => $row['option_id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}
		$out = array();
		foreach ( array( '/', '/?rest_route=/wp/v2/posts' ) as $path ) {
			$out[] = (int) wp_remote_retrieve_response_code( wp_remote_get( $home . $path, array( 'redirection' => 0, 'timeout' => 20 ) ) );
		}
		foreach ( $rows as $row ) {
			$wpdb->update( $table, array( 'option_value' => $row['option_value'] ), array( 'option_id' => $row['option_id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return $out;
	}

	/** A value with every string of $with replaced in it. */
	private static function replaced( $value, array $with ) {
		if ( is_array( $value ) ) {
			return array_map( static fn( $part ) => self::replaced( $part, $with ), $value );
		}
		return is_string( $value ) ? strtr( $value, $with ) : $value;
	}

	/**
	 * Prüft: a copy that reports is closed for visitors and may be changed by
	 * the assistant, with the agreement given on the live site, and the live
	 * site fetches from the private copy; the live site stays open and
	 * without write access. The database of that copy on the live site
	 * changes neither.
	 * Sonst: the person has to set up the copy by hand, or a live site is
	 * closed or open to an assistant without a click there.
	 */
	public function testACopyThatReportsIsPrivateAndMayBeChangedAndTheLiveSiteFetchesFromIt(): void {
		global $wpdb;
		try {
			self::a_copy();
			self::assertSame( array( 200, 200 ), self::visitor_of_b(), 'Before its report the copy is as the live site.' );
			$b = self::as_copy( self::arrives() );
			self::assertSame( array( 'ok', 'staging', true, false, 'copy', true ), array( $b['word'], $b['role'], $b['private']['enabled'], $b['private']['shared'], $b['private']['set_by']['source'], $b['writes'] ) );
			self::assertStringContainsString( ' · agreed by ' . wp_get_current_user()->user_login . ' before the copy was made · ', $b['since'] );
			self::assertSame( array( 401, 401 ), self::visitor_of_b(), 'Closed for visitors, over REST too.' );
			self::assertNull( AB_MCP_IT_Sites::option_row( 'b', self::SECRET ) );

			wp_cache_flush();
			self::assertSame( array( false, false, '1' ), array( AB_MCP_Site_Mode::is_full(), \AB_MCP_Preview_Protection::is_on(), (string) get_option( 'blog_public' ) ), 'The live site stays as it is.' );
			$package = self::as_copy(
				array(
					array(
						'call' => 'AB_MCP_Sync_Export::make_for_pair',
						'args' => array( 'inventory', null, null, array() ),
						'as'   => 'package',
					),
				),
				array( AB_MCP_DIR . 'includes/sync/class-sync-export.php' )
			)['package'];
			self::assertIsArray( AB_MCP_Sync_Manifest::verify( $package['manifest'] ?? '', array( 'purpose' => 'inventory' ) ), 'The live site takes what the private copy packs.' );

			// A host puts the database of the copy over the live site: the
			// settings of B at A, with the address of A.
			$pushed = (string) AB_MCP_IT_Sites::option_row( 'b', 'ab_mcp_options' )['option_value'];
			$wpdb->update( $wpdb->options, array( 'option_value' => $pushed ), array( 'option_name' => 'ab_mcp_options' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update( $wpdb->options, array( 'option_value' => '0' ), array( 'option_name' => 'blog_public' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			wp_cache_flush();
			self::assertSame( array( false, true ), array( AB_MCP_Site_Mode::is_full(), AB_MCP_Site_Mode::carried_over() ), 'Write access is off on the live site, and its card says why.' );
			self::assertSame( array( false, true ), array( \AB_MCP_Preview_Protection::is_on(), \AB_MCP_Preview_Protection::kept_away() ), 'Open for visitors; the page says that search engines are still blocked.' );
			self::assertSame( 200, (int) wp_remote_retrieve_response_code( wp_remote_get( AB_MCP_IT_Sites::url( 'a' ) . '/' ) ) );
		} finally {
			AB_MCP_IT_Sites::reset( 'b' );
		}
	}

	/**
	 * Where the process of the copy is killed: the write of its settings that
	 * never comes, named by what it would hold, and what stands then (private,
	 * write access).
	 *
	 * @return array<string,array{0:string[],1:array{0:bool,1:bool}}>
	 */
	public static function kills(): array {
		return array(
			'after the role, before private'     => array( array( 'ab_mcp_options', 's:6:\"source\";s:4:\"copy\";s:4:\"turn\"' ), array( false, false ) ),
			'after private, before write access' => array( array( 'ab_mcp_options', 's:12:\"staging_copy\"' ), array( true, false ) ),
			'after write access, before the end' => array( array( 'ab_mcp_mode_history' ), array( true, true ) ),
		);
	}

	/**
	 * Prüft: wherever the process of the copy is killed once its role stands,
	 * a later request does the rest, with the key the live site confirmed and
	 * without a second report.
	 * Sonst: a copy stays open or without write access for good.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'kills' )]
	public function testACopyThatWasKilledOnItsWayArrivesWithALaterRequest( array $write, array $stands ): void {
		global $wpdb;
		$b = AB_MCP_IT_Sites::prefix( 'b' ) . 'options';
		try {
			self::a_copy();
			AB_MCP_IT_Process::abort(
				'b',
				array(
					'require' => array( __DIR__ . '/support/copy-site.php' ),
					'hooks'   => array(
						array(
							'hook'  => 'ab_it_the_copy_writes',
							'point' => 'on its way',
							'mode'  => 'no_shutdown',
						),
					),
					'queries' => array(
						array(
							'hook'     => 'ab_it_the_copy_writes',
							'starts'   => 'ab_mcp_mode_history' === $write[0] ? 'INSERT' : 'UPDATE',
							'contains' => $write,
						),
					),
					'calls'   => self::arrives(),
				)
			);
			$looks = array( 'AB_MCP_Staging::role', 'AB_MCP_Preview_Protection::is_on', 'AB_MCP_Site_Mode::is_full', 'AB_MCP_Sync_Key::current' );
			$quiet = array(
				'call' => 'remove_action',
				'args' => array( 'shutdown', array( 'AB_MCP_Sync_Copy', 'at_shutdown' ) ),
			);
			$found = self::as_copy( array_merge( array( $quiet ), array_map( static fn( string $call ): array => array( 'call' => $call, 'as' => $call ), $looks ) ) );
			self::assertSame( array( 'staging', $stands[0], $stands[1] ), array( $found[ $looks[0] ], $found[ $looks[1] ], $found[ $looks[2] ] ), 'What stands when it was killed.' );
			self::assertIsArray( AB_MCP_IT_Sites::option_row( 'b', self::SECRET ), 'The preparation stays.' );

			// A minute later; the lock of the killed process has run out.
			self::aged();
			$wpdb->update( $b, array( 'option_value' => ( time() - 1 ) . ':killed' ), array( 'option_name' => AB_MCP_Sync_Copy::OPTION_LOCK ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$then = self::as_copy( array_merge( self::arrives(), array( array( 'call' => 'AB_MCP_Sync_Key::current', 'as' => 'key' ) ) ) );
			self::assertSame( array( 'ok', 'staging', true, true ), array( $then['word'], $then['role'], $then['private']['enabled'], $then['writes'] ) );
			self::assertSame( array( array(), $found[ $looks[3] ] ), array( $then['live']['calls'], $then['key'] ), 'No second report, the same key.' );
			self::assertSame( '0', AB_MCP_IT_Sites::option_row( 'b', 'blog_public' )['option_value'] );
			foreach ( array( self::SECRET, self::MARK, self::TRY ) as $gone ) {
				self::assertNull( AB_MCP_IT_Sites::option_row( 'b', $gone ), $gone );
			}
			wp_cache_flush();
			self::assertSame( $then['key']['key_id'], self::active(), 'The key the live site confirmed.' );
		} finally {
			AB_MCP_IT_Sites::reset( 'b' );
		}
	}

	/**
	 * Prüft: a site its live site did not confirm as its copy stays open and
	 * without write access.
	 * Sonst: whoever answers in place of the live site closes it, or opens it
	 * to an assistant.
	 */
	public function testWithoutTheConfirmationOfTheLiveSiteTheCopyStaysAsItIs(): void {
		try {
			self::a_copy();
			$b = self::as_copy( self::arrives( 'AB_MCP_Test_Copy_Answers::forged' ), array( __DIR__ . '/support/copy-answers.php' ) );
			self::assertSame( array( 'unreached', 'unconfirmed', false, false ), array( $b['word'], $b['role'], $b['private']['enabled'], $b['writes'] ) );
			self::assertSame( '1', AB_MCP_IT_Sites::option_row( 'b', 'blog_public' )['option_value'] );
			self::assertSame( array( 200, 200 ), self::visitor_of_b() );
		} finally {
			AB_MCP_IT_Sites::reset( 'b' );
		}
	}

	/** What the rows home and siteurl of A and of B say where they say http://. */
	private const HTTP_LIVE = 'http://alte-adresse.example';

	private const HTTP_COPY = 'http://kopie.example';

	/**
	 * Prüft: both sites run over https while their rows say http://: the
	 * button prepares, the copy reports at the end of a request without a
	 * click, is the staging site of the live site at its https address,
	 * private and hidden from search engines, and what it packs holds on
	 * the live site; the live site stays open.
	 * Sonst: the button and the copy say that the address uses the database
	 * of the live site, and the person has to connect it by hand.
	 */
	public function testASiteStoredWithHttpThatRunsOverHttpsMakesACopyThatConnectsByItself(): void {
		$live = 'https://alte-adresse.example';
		$copy = 'https://kopie.example';
		AB_MCP_IT_Sites::reset( 'b' );
		try {
			self::rows_say( self::HTTP_LIVE );
			self::assertSame( $live, AB_MCP_Test_Http_Row::on( self::HTTP_LIVE ), 'WordPress gives https to a request over https.' );
			self::assertSame( 'redirect', self::clicked( array( '_wpnonce' => wp_create_nonce( 'ab_mcp_staging_copy' ) ) )[0] );
			self::assertSame( $live, hex2bin( self::mark( 'a' )['origin'] ?? '' ), 'The button prepares a copy of the https address.' );
			self::cloned( self::HTTP_COPY, self::HTTP_LIVE );

			$b = self::over_https_on_b(
				array(
					array(
						'call' => 'AB_MCP_Test_Http_Row::live',
						'args' => array( self::HTTP_LIVE ),
						'as'   => 'live',
					),
					array(
						'call' => 'AB_MCP_Sync_Copy::claim',
						'args' => array( '$live' ),
						'as'   => 'word',
					),
					array(
						'call' => 'AB_MCP_Staging::record',
						'as'   => 'record',
					),
					array(
						'call' => 'AB_MCP_Preview_Protection::summary',
						'as'   => 'private',
					),
					array(
						'call' => 'AB_MCP_Site_Mode::is_full',
						'as'   => 'writes',
					),
					array(
						'call' => 'AB_MCP_Sync_Export::make_for_pair',
						'args' => array( 'inventory', null, null, array() ),
						'as'   => 'package',
					),
				)
			);
			self::assertSame( array( 'ok', array( $live . '/?rest_route=/alphabridge/v1/staging-copy' ) ), array( $b['word'], $b['live']['calls'] ), 'One report, over https.' );
			self::assertSame( array( 'staging', $live, 'copy' ), array( $b['record']['role']['value'], $b['record']['pair']['partner_url'], $b['record']['pair']['source'] ) );
			self::assertSame( array( true, false, '0', true ), array( $b['private']['enabled'], $b['private']['shared'], $b['private']['blog_public'], $b['writes'] ), 'Private, hidden from search engines, and it may be changed.' );

			wp_cache_flush();
			$active = AB_MCP_Sync_Anchor::active();
			self::assertSame( array( 'copy', $copy ), array( $active['via'] ?? null, $active['partner_url'] ?? null ) );
			self::assertSame( 'connected', AB_MCP_Sync_Copy::state()['state'] );
			$manifest = AB_MCP_Sync_Manifest::verify( $b['package']['manifest'] ?? '', array( 'purpose' => 'inventory' ) );
			self::assertIsArray( $manifest, is_wp_error( $manifest ) ? $manifest->get_error_message() : '' );
			self::assertSame( array( false, '1' ), array( \AB_MCP_Preview_Protection::is_on(), (string) get_option( 'blog_public' ) ), 'The live site stays open.' );
		} finally {
			AB_MCP_Test_Http_Row::off();
			AB_MCP_IT_Sites::reset( 'b' );
		}
	}

	/**
	 * Prüft: the live site that prepared over https, in a request without
	 * https (cron, the command line, a call over http): its end of a request
	 * and its place change nothing, no report is taken there, and the copy
	 * connects over https afterwards. Past its end the preparation goes as
	 * on every live site.
	 * Sonst: the live site takes itself for the copy and removes the
	 * preparation, or a report is taken without https.
	 */
	public function testALiveSiteStoredWithHttpStaysTheLiveSiteWithoutHttps(): void {
		self::rows_say( self::HTTP_LIVE );
		AB_MCP_Test_Http_Row::on( self::HTTP_LIVE );
		self::assertSame( 'redirect', self::clicked( array( '_wpnonce' => wp_create_nonce( 'ab_mcp_staging_copy' ) ) )[0] );
		$report = self::claim( self::key(), array( 'to' => 'https://alte-adresse.example' ) );
		$before = self::table();

		self::assertSame( self::HTTP_LIVE, AB_MCP_Test_Http_Row::on( self::HTTP_LIVE, false ), 'WordPress gives the scheme of the row.' );
		AB_MCP_Sync_Copy::at_shutdown();
		self::assertSame( array( 'none', '', 'waiting' ), array( AB_MCP_Sync_Copy::claim(), AB_MCP_Sync_Copy::copy_line(), AB_MCP_Sync_Copy::state()['state'] ) );
		self::assertSame( array( 404, self::no_route() ), array_slice( self::report( $report ), 0, 2 ), 'No report without https.' );
		self::assertSame( $before, self::table(), 'The options table unchanged.' );

		AB_MCP_Test_Http_Row::on( self::HTTP_LIVE );
		self::assertSame( 'ok', self::report( $report )[1]['result'] ?? null, 'Over https the same report is taken.' );

		self::assertSame( 'redirect', self::clicked( array( '_wpnonce' => wp_create_nonce( 'ab_mcp_staging_copy' ) ) )[0] );
		self::past( 'a', self::SECRET );
		self::past( 'a', self::MARK );
		wp_cache_flush();
		AB_MCP_Test_Http_Row::on( self::HTTP_LIVE, false );
		AB_MCP_Sync_Copy::at_shutdown();
		self::assertArrayNotHasKey( 'word', self::mark( 'a' ) ?? array(), 'No word of a copy on the live site.' );
		self::assertSame( 'expired', AB_MCP_Sync_Copy::state()['state'] );
		self::assertSame( array( null, null ), array( AB_MCP_IT_Sites::option_row( 'a', self::SECRET ), self::mark( 'a' ) ) );
	}

	/**
	 * Prüft: the live site runs over http only: the click on «Make a staging
	 * copy» says so and prepares nothing. A copy of a preparation from
	 * before the button said so, over https with a row that says http://,
	 * sends nothing, its table stays as it is, and its place says that the
	 * live site has no https address.
	 * Sonst: the person makes a copy that cannot connect by itself; the
	 * report goes to the live site in clear text.
	 */
	public function testACopyOfASiteWithoutHttpsSendsNothing(): void {
		global $wpdb;
		$click = static function (): void {
			self::assertSame( 'redirect', self::clicked( array( '_wpnonce' => wp_create_nonce( 'ab_mcp_staging_copy' ) ) )[0] );
		};
		AB_MCP_IT_Sites::reset( 'b' );
		try {
			self::rows_say( self::HTTP_LIVE );
			AB_MCP_Test_Http_Row::on( self::HTTP_LIVE, false );
			$click();
			$said = get_transient( AB_MCP_Transfer::OUTCOME . get_current_user_id() );
			self::assertSame( array( 'ab_mcp_sync_copy_https', 'This site has no https address, and a staging copy connects over https only. Switch on https first, then make the copy.' ), array( $said['code'] ?? null, $said['text'] ?? null ) );
			self::assertSame( array( null, null, null, 'unconfirmed' ), array( AB_MCP_IT_Sites::option_row( 'a', self::SECRET ), self::mark( 'a' ), AB_MCP_IT_Sites::option_row( 'a', AB_MCP_Sync_Start::OPTION_TAKING ), AB_MCP_Staging::role() ), 'Nothing is prepared.' );

			AB_MCP_Test_Http_Row::on( self::HTTP_LIVE );
			$click();
			foreach ( array( self::SECRET, self::MARK ) as $name ) {
				$row = array( 'origin' => bin2hex( self::HTTP_LIVE ) ) + maybe_unserialize( AB_MCP_IT_Sites::option_row( 'a', $name )['option_value'] );
				$wpdb->update( $wpdb->options, array( 'option_value' => maybe_serialize( $row ) ), array( 'option_name' => $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
			wp_cache_flush();
			AB_MCP_Test_Http_Row::on( self::HTTP_LIVE, false );
			self::cloned( self::HTTP_COPY, self::HTTP_LIVE );
			// What WordPress and the plugin keep at the first request of any site.
			self::over_https_on_b(
				array(
					array(
						'call' => 'remove_action',
						'args' => array( 'shutdown', array( 'AB_MCP_Sync_Copy', 'at_shutdown' ) ),
					),
				)
			);
			$before = self::table( 'b' );
			$b      = self::over_https_on_b(
				array(
					array(
						'call' => 'AB_MCP_Test_Http_Row::live',
						'args' => array( self::HTTP_LIVE ),
						'as'   => 'live',
					),
					array(
						'call' => 'AB_MCP_Sync_Copy::claim',
						'args' => array( '$live' ),
						'as'   => 'word',
					),
					array(
						'call' => 'AB_MCP_Sync_Copy::copy_line',
						'as'   => 'line',
					),
				)
			);
			self::assertSame( array( 'address', array() ), array( $b['word'], $b['live']['calls'] ) );
			self::assertSame( 'The live site ' . self::HTTP_LIVE . ' has no https address, and the two sites connect over https only. Switch on https there, then use Other ways to connect this copy with a key.', $b['line'] );
			self::assertSame( $before, self::table( 'b' ), 'The options table of the copy unchanged.' );
		} finally {
			AB_MCP_Test_Http_Row::off();
			AB_MCP_IT_Sites::reset( 'b' );
		}
	}

	/**
	 * Prüft: a second website on the table of the live site, its address in
	 * wp-config.php (another host, or a folder of the same one), while the
	 * row home says http://: the button prepares nothing, no report is
	 * taken, and the table stays as it is.
	 * Sonst: the second website writes into the database of the live site.
	 */
	public function testAnotherHostOrFolderOnTheTableOfTheLiveSiteStaysUnclear(): void {
		self::rows_say( self::HTTP_LIVE );
		AB_MCP_Test_Http_Row::on( self::HTTP_LIVE );
		self::assertSame( 'redirect', self::clicked( array( '_wpnonce' => wp_create_nonce( 'ab_mcp_staging_copy' ) ) )[0] );
		$key    = self::key();
		$before = self::table();
		foreach ( array( 'https://zweite-adresse.example', self::HTTP_LIVE . '/kopie' ) as $second ) {
			$address = AB_MCP_Test_Http_Row::on( $second );
			self::assertSame( '', AB_MCP_Sync_Copy::own(), $address );
			$refused = AB_MCP_Sync_Copy::prepare( get_current_user_id() );
			self::assertSame( 'ab_mcp_sync_copy_same_db', is_wp_error( $refused ) ? $refused->get_error_code() : 'prepared', $address );
			self::assertSame( array( 'same_db', 'same_db' ), array( AB_MCP_Sync_Copy::claim(), AB_MCP_Sync_Copy::state()['state'] ), $address );
			foreach ( array( $address, 'https://alte-adresse.example' ) as $to ) {
				self::assertSame( 404, self::report( self::claim( $key, array( 'to' => $to ) ) )[0], $address . ': no report to ' . $to );
			}
			self::assertSame( $before, self::table(), $address . ': the options table unchanged.' );
		}
	}

	/* ------------------------------------------------------------ helpers */

	/** The rows home and siteurl of A say $address. */
	private static function rows_say( string $address ): void {
		global $wpdb;
		foreach ( array( 'home', 'siteurl' ) as $name ) {
			$wpdb->update( $wpdb->options, array( 'option_value' => $address ), array( 'option_name' => $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		wp_cache_flush();
	}

	/** Calls on B in a request over https while its rows say http://. */
	private static function over_https_on_b( array $calls ): array {
		array_unshift(
			$calls,
			array(
				'call' => 'AB_MCP_Test_Http_Row::on',
				'args' => array( self::HTTP_COPY ),
			)
		);
		return AB_MCP_IT_Process::calls(
			'b',
			array(
				'require' => array( __DIR__ . '/support/class-test-http-row.php', AB_MCP_DIR . 'includes/sync/class-sync-export.php' ),
				'calls'   => $calls,
			)
		)['results'];
	}

	/** The rows without the row of the try. */
	private static function without_try( array $rows ): array {
		return array_values( array_filter( $rows, static fn( array $row ): bool => self::TRY !== $row[0] ) );
	}

	/** The files below wp-content/uploads of a site and the files right in wp-content. */
	private static function files( string $site ): array {
		$content = AB_MCP_IT_Sites::docroot( $site ) . '/wp-content';
		$list    = (array) glob( $content . '/*' );
		if ( is_dir( $content . '/uploads' ) ) {
			foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $content . '/uploads', \FilesystemIterator::SKIP_DOTS ) ) as $file ) {
				$list[] = $file->getPathname() . ':' . $file->getSize();
			}
		}
		sort( $list );
		return $list;
	}

	/** The row of the try on B a minute and more ago. */
	private static function aged(): void {
		global $wpdb;
		$wpdb->update( AB_MCP_IT_Sites::prefix( 'b' ) . 'options', array( 'option_value' => (string) ( time() - 120 ) ), array( 'option_name' => self::TRY ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** The row $name of a site past its end: its until. */
	private static function past( string $site, string $name ): void {
		global $wpdb;
		$value          = maybe_unserialize( (string) AB_MCP_IT_Sites::option_row( $site, $name )['option_value'] );
		$value['until'] = time() - 1;
		$wpdb->update( AB_MCP_IT_Sites::prefix( $site ) . 'options', array( 'option_value' => maybe_serialize( $value ) ), array( 'option_name' => $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** The mark of a site as stored, or null. */
	private static function mark( string $site ): ?array {
		$row  = AB_MCP_IT_Sites::option_row( $site, self::MARK );
		$mark = null === $row ? null : maybe_unserialize( (string) $row['option_value'] );
		return is_array( $mark ) ? $mark : null;
	}

	/**
	 * The debug logs of A and B: their sizes now, or with $since what was
	 * written to them after it.
	 *
	 * @return array|string
	 */
	private static function logs( ?array $since = null ) {
		$out = array();
		foreach ( array( 'a', 'b' ) as $site ) {
			$file         = AB_MCP_IT_Sites::site( $site )['debug_log'];
			$size         = is_file( $file ) ? (int) filesize( $file ) : 0;
			$out[ $site ] = null === $since ? $size : (string) file_get_contents( $file, false, null, $since[ $site ] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		}
		return null === $since ? $out : implode( "\n", $out );
	}

	/** Every string in a value, joined. */
	private static function flat( $value ): string {
		if ( ! is_array( $value ) ) {
			return (string) $value;
		}
		$out = array();
		array_walk_recursive(
			$value,
			static function ( $item ) use ( &$out ) {
				$out[] = (string) $item;
			}
		);
		return implode( "\n", $out );
	}

	/**
	 * Every table of A becomes the table of B, as the staging tool of a host
	 * copies a site: the prefix in the names of the roles and of the
	 * capabilities, and the address of A ($from) replaced by $address over
	 * the options, serialized values unpacked and packed again.
	 */
	private static function cloned( string $address, ?string $from = null ): void {
		global $wpdb;
		$a    = AB_MCP_IT_Sites::prefix( 'a' );
		$b    = AB_MCP_IT_Sites::prefix( 'b' );
		$list = static fn( string $prefix ): array => $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $prefix ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $list( $b ) as $table ) {
			$wpdb->query( "DROP TABLE `$table`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		foreach ( $list( $a ) as $table ) {
			$copy = $b . substr( $table, strlen( $a ) );
			$wpdb->query( "CREATE TABLE `$copy` LIKE `$table`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "INSERT INTO `$copy` SELECT * FROM `$table`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		$wpdb->update( $b . 'options', array( 'option_name' => $b . 'user_roles' ), array( 'option_name' => $a . 'user_roles' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( "UPDATE `{$b}usermeta` SET meta_key = CONCAT(%s, SUBSTRING(meta_key, %d)) WHERE meta_key LIKE %s", $b, strlen( $a ) + 1, $wpdb->esc_like( $a ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$from    = null === $from ? array( self::live(), AB_MCP_IT_Sites::url( 'a' ) ) : $from;
		$replace = static function ( $value ) use ( &$replace, $from, $address ) {
			if ( is_array( $value ) ) {
				return array_map( $replace, $value );
			}
			return is_string( $value ) ? str_replace( $from, $address, $value ) : $value;
		};
		foreach ( $wpdb->get_results( "SELECT option_id, option_value FROM `{$b}options`", ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$new = is_serialized( $row['option_value'] ) ? serialize( $replace( unserialize( $row['option_value'] ) ) ) : $replace( $row['option_value'] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize,WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- the clone, as a search and replace does it.
			if ( $new !== $row['option_value'] ) {
				$wpdb->update( $b . 'options', array( 'option_value' => $new ), array( 'option_id' => $row['option_id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}
	}

	/** Calls on B as the copy (support/copy-site.php), in its own WordPress: their results. */
	private static function as_copy( array $calls, array $require = array() ): array {
		return AB_MCP_IT_Process::calls(
			'b',
			array(
				'require' => array_merge( array( __DIR__ . '/support/copy-site.php' ), $require ),
				'calls'   => $calls,
			)
		)['results'];
	}

	/** Prepare as the current user and couple a copy at $from: its key, the active anchor. */
	private static function coupled( string $from, string $nonce ): array {
		self::assertSame( 'redirect', self::clicked( array( '_wpnonce' => $nonce ) )[0] );
		$copy = self::keypair();
		$ok   = self::report( self::claim( self::key(), array( 'from' => $from ) + $copy ) );
		self::assertSame( 'ok', $ok[1]['result'] ?? null, $from . ': ' . $ok[2] );
		self::assertSame( $copy['key_id'], self::active(), $from . ': its key is the active anchor.' );
		return $copy;
	}

	/** The key id of the active anchor of A, or null. */
	private static function active(): ?string {
		$active = AB_MCP_Sync_Anchor::active();
		return null === $active ? null : $active['key_id'];
	}

	/** The address of A as the report names it: over https, as a copy reports to no other. */
	private static function live(): string {
		return 'https://' . substr( AB_MCP_Sync_Key::site_form( AB_MCP_IT_Sites::url( 'a' ) ), 7 );
	}

	/** A runs over https, as behind a proxy that ends TLS: its rows say so, and this process is a request over https (AB_MCP_Test_Sync_Fetcher asks its server so). Whoever calls it unsets $_SERVER['HTTPS'] at the end of the test. */
	private static function live_over_https(): void {
		self::rows_say( self::live() );
		$_SERVER['HTTPS'] = 'on';
	}

	/** The 32 bytes A stored, read past every cache. */
	private static function key(): string {
		$row = maybe_unserialize( (string) AB_MCP_Sync_Order::row_read( self::SECRET ) );
		self::assertIsArray( $row, 'The secret is stored.' );
		return (string) hex2bin( $row['secret'] );
	}

	/** A key of a copy: source_id, key_id, public_key. */
	private static function keypair(): array {
		$public = random_bytes( 32 );
		return array(
			'source_id'  => bin2hex( random_bytes( 16 ) ),
			'key_id'     => AB_MCP_Sync_Key::key_id( $public ),
			'public_key' => AB_MCP_Sync_Key::to_base64( $public ),
		);
	}

	/** The header of a report as a copy writes it; $over changes fields after the mac. */
	private static function claim( string $key, array $fields = array(), array $over = array() ): string {
		$data = array_merge(
			array(
				'format' => 'ab-copy/1',
				'to'     => self::live(),
				'from'   => 'https://kopie.example',
			),
			$fields + self::keypair()
		);
		$data = array(
			'format'     => $data['format'],
			'to'         => $data['to'],
			'from'       => $data['from'],
			'source_id'  => $data['source_id'],
			'key_id'     => $data['key_id'],
			'public_key' => $data['public_key'],
		);
		$data['tag'] = hash_hmac( 'sha256', 'ab-copy/1|tag|' . $data['to'], $key );
		$data['mac'] = hash_hmac( 'sha256', 'ab-copy/1|claim|' . implode( '|', $data ), $key );
		return base64_encode( (string) wp_json_encode( array_merge( $data, $over ), JSON_UNESCAPED_SLASHES ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- the header.
	}

	/** GET the route of A with the header: status, data, body. */
	private static function report( string $header, array $query = array() ): array {
		$request = new \WP_REST_Request( 'GET', '/alphabridge/v1/staging-copy' );
		$request->set_header( 'X-AlphaBridge-Copy', $header );
		$request->set_query_params( $query );
		$response = rest_do_request( $request );
		$data     = rest_get_server()->response_to_data( $response, false );
		return array( $response->get_status(), $data, wp_json_encode( $data ) );
	}

	/** What WordPress answers for a route it does not know, read on A. */
	private static function no_route(): array {
		$response = rest_do_request( new \WP_REST_Request( 'GET', '/alphabridge/v1/staging-nowhere' ) );
		return rest_get_server()->response_to_data( $response, false );
	}

	/** Every row of the options table of a site. */
	private static function table( string $site = 'a' ): array {
		global $wpdb;
		$options = AB_MCP_IT_Sites::prefix( $site ) . 'options';
		return $wpdb->get_results( "SELECT option_name, option_value FROM `$options` ORDER BY option_name", ARRAY_N ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the test reads the table.
	}

	/** Run with the row home of A foreign while home_url() (WP_HOME) still names A. */
	private static function foreign_home( callable $run ): void {
		global $wpdb;
		$home = (string) $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'home'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->update( $wpdb->options, array( 'option_value' => 'https://fremde-site.example' ), array( 'option_name' => 'home' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		try {
			self::assertSame( self::live(), AB_MCP_Sync_Key::site_form( home_url() ) );
			$run();
		} finally {
			$wpdb->update( $wpdb->options, array( 'option_value' => $home ), array( 'option_name' => 'home' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	/**
	 * The place of the button on the page «Staging» of A, as its admin sees
	 * it in wp-admin (part K4): with the document root of a web request, so
	 * the protected store is there (SyncContentHelpers); and what the page
	 * read where the fetching enters. Since P the form of the fetching
	 * stands under «More settings» (transfer_fetch_html()), after the top
	 * of the page, as render_staging() draws them.
	 *
	 * @return array{0:string,1:string} The HTML, the code the entrance said.
	 */
	private static function place(): array {
		wp_cache_flush();
		$before                   = $_SERVER['DOCUMENT_ROOT'] ?? null;
		$_SERVER['DOCUMENT_ROOT'] = AB_MCP_IT_Sites::docroot( 'a' );
		\AB_MCP_Protected_Store::forget();
		try {
			$transfer = \AB_MCP_Transfer::view();
			$html     = '';
			foreach ( array( 'transfer_pickup_html', 'transfer_fetch_html' ) as $part ) {
				$html .= (string) ( new \ReflectionMethod( AB_MCP_Admin::class, $part ) )->invokeArgs( new AB_MCP_Admin(), array( &$transfer ) );
			}
			return array( $html, (string) ( $transfer['entrance']['said']['code'] ?? '' ) );
		} finally {
			if ( null === $before ) {
				unset( $_SERVER['DOCUMENT_ROOT'] );
			} else {
				$_SERVER['DOCUMENT_ROOT'] = $before;
			}
			\AB_MCP_Protected_Store::forget();
		}
	}

	/**
	 * The form sent to its handler: how it ended (die or redirect) and with
	 * what. Since O1 (H3) «Make a staging copy» goes only with its one box,
	 * for the wording in force: the form sends both, as the page does.
	 */
	private static function clicked( array $post, string $method = 'POST' ): array {
		$post    += array(
			'copy_consent'   => '1',
			'notice_version' => AB_MCP_Site_Mode::NOTICE_VERSION,
			'notice_hash'    => AB_MCP_Site_Mode::copy_notice_hash(),
		);
		$die      = static fn() => static function ( $message ) {
			throw new RuntimeException( 'die:' . ( is_wp_error( $message ) ? $message->get_error_message() : (string) $message ) );
		};
		$redirect = static function ( $location ) {
			throw new RuntimeException( 'redirect:' . (string) $location );
		};
		$before = $_SERVER['REQUEST_METHOD'] ?? null;
		add_filter( 'wp_die_handler', $die );
		add_filter( 'wp_redirect', $redirect );
		$_SERVER['REQUEST_METHOD'] = $method;
		$_POST                     = $post;
		$_REQUEST                  = $post;
		try {
			( new AB_MCP_Admin() )->handle_staging_copy();
		} catch ( RuntimeException $e ) {
			return explode( ':', $e->getMessage(), 2 );
		} finally {
			remove_filter( 'wp_die_handler', $die );
			remove_filter( 'wp_redirect', $redirect );
			$_POST    = array();
			$_REQUEST = array();
			if ( null === $before ) {
				unset( $_SERVER['REQUEST_METHOD'] );
			} else {
				$_SERVER['REQUEST_METHOD'] = $before;
			}
		}
		self::fail( 'The handler ended without dying or a redirect.' );
	}
}
