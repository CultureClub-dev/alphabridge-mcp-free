<?php
/**
 * E-6 of «Einrichtung» (part K4a): the place of the button on the page
 * «Staging» says where the site stands and the one next step, with its way;
 * the checklist, next_step() and wp_staging_status say the same step.
 *
 * What must hold:
 *
 * - Every state of the place has its sentence and its way: L0 (none) and L3
 *   (expired) the button «Make a staging copy», L1 (waiting) when the copy
 *   connects, the copy (copy_connecting, copy_trying, copy_used,
 *   copy_expired, same_db) a sentence with a way and never «Make a staging
 *   copy», the pair without a confirmed key (no_key, key_prepared,
 *   no_https) the jump to Other ways; the staging site the way to its live
 *   site (R), and after its report the sentence of M1 with the link to the
 *   page «Staging» of the live site. The live site says the same once the
 *   report has come (connected).
 * - The place reads the state from the site: none, the pair without a key,
 *   the prepared key, the staging site of a form and of a copy.
 * - Points 1 and 2 of the checklist name the button first; a fifth point
 *   key_confirmed stands only for a production site with a pair. After the
 *   key, next_step() names «Put this state live», also where the
 *   check would come next; wp_staging_status says the same.
 * - The notice after «Save» names the next step.
 * - K4b: while the live site waits (L1) its place looks again (the look of
 *   free#190), then the sentence with «Check again» stands.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Admin;
use AB_MCP_Staging;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

require_once __DIR__ . '/../includes/class-page-cache.php';
require_once __DIR__ . '/../includes/class-preview-protection.php';
require_once __DIR__ . '/../includes/tools/class-tools-staging.php';
require_once __DIR__ . '/sync-run-stubs.php';
require_once __DIR__ . '/SyncTrustSites.php';
require_once __DIR__ . '/sync-stubs.php';

/**
 * In its own processes: the classes of the copy and of the order load only
 * here, so the other tests of the page see the plugin as before.
 */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[\PHPUnit\Framework\Attributes\PreserveGlobalState( false )]
final class StagingPlaceTest extends TestCase {

	use SyncTrustSites;

	const LIVE = 'https://www.example.com';

	protected function setUp(): void {
		require_once __DIR__ . '/../includes/sync/class-sync-order.php';
		require_once __DIR__ . '/../includes/sync/class-sync-grant.php';
		require_once __DIR__ . '/../includes/sync/class-sync-copy.php';
		ab_test_reset();
		$GLOBALS['wpdb'] = new \AbTestSyncWpdb();
		ab_test_add_user( 3 );
		$GLOBALS['ab_test_current_user'] = 3;
		$GLOBALS['ab_test_can']          = static fn(): bool => true;
		$_GET                            = array();
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
		$_GET = array();
	}

	/** @param mixed ...$args */
	private static function admin( string $method, ...$args ) {
		$m = new ReflectionMethod( AB_MCP_Admin::class, $method );
		ob_start();
		$out    = $m->isStatic() ? $m->invoke( null, ...$args ) : $m->invoke( new AB_MCP_Admin(), ...$args );
		$echoed = (string) ob_get_clean();
		return is_string( $out ) ? $echoed . $out : ( '' === $echoed ? $out : $echoed );
	}

	private static function lage( string $state, string $address = '', int $until = 0, int $at = 0 ): array {
		return array(
			'state'   => $state,
			'until'   => $until,
			'address' => $address,
			'at'      => $at,
		);
	}

	private static function text( string $html ): string {
		return trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES ) ) );
	}

	/* ------------------------------------------------- the place, per state */

	/** @return array<string,array{0:array,1:string,2:string}> state, sentence, way (a form action or the link). */
	public static function places(): array {
		$until = 1893456000; // 2030-01-01 00:00 UTC.
		return array(
			'L0 none'            => array( self::lage( 'none' ), 'Make a staging copy here first, then make the copy with the staging function of your host or with a staging plugin within 24 hours: it connects by itself as soon as it runs at its new address.', 'button|#ab-staging-trust' ),
			'taking'             => array( self::lage( 'taking' ) + array( 'objects' => 1200, 'parts' => 7 ), 'Do not make the copy yet. AlphaBridge first notes what this site looks like now (1200 items so far), so that your changes on the copy can go live later. This page goes on by itself.', 'go_on' ),
			'stopped'            => array( self::lage( 'stopped' ) + array( 'objects' => 0, 'parts' => 3 ), 'Do not make the copy yet: AlphaBridge has not finished noting what this site looks like now. Click Go on, and it continues where it stopped.', 'go_on' ),
			'L1 waiting'         => array( self::lage( 'waiting', '', $until ), 'Ready until 2030-01-01 00:00. Make the copy now with the staging function of your host or with a staging plugin: it connects by itself as soon as it runs at its new address.', '#ab-staging' ),
			'L3 expired'         => array( self::lage( 'expired' ), 'No copy reported in time: the copy connects by itself only within 24 hours after the click. Make a staging copy again, then make the copy.', 'button|#ab-staging-trust' ),
			'unread'             => array( self::lage( 'unread' ), 'Where the staging copy stands could not be read: the database did not answer. Open this page again in a minute. If it stays so, the database of this site does not answer at the moment; try again later.', '#ab-staging' ),
			'K2 copy connecting' => array( self::lage( 'copy_connecting', self::LIVE, $until ), 'Connecting with https://www.example.com by itself.', '' ),
			'K2 copy trying'     => array( self::lage( 'copy_trying', self::LIVE, $until, $until - 120 ), 'No confirmation from https://www.example.com yet. Last try: 2029-12-31 23:58. It keeps trying until 2030-01-01 00:00; or use Other ways.', '#ab-staging' ),
			'K2 copy used'       => array( self::lage( 'copy_used', self::LIVE, $until ), 'The live site https://www.example.com already took a report of this preparation, with a key this copy does not keep, so it does not connect by itself. Use Other ways: save this site as its staging site with the address of the live site, copy the pairing code it then shows, and paste it on the live site, on its page AlphaBridge → Staging, with Save and fetch.', '#ab-staging' ),
			'B10 copy address'   => array( self::lage( 'copy_address', self::LIVE, $until ), 'This copy cannot reach https://www.example.com by itself: it needs a public https address. Use Other ways to connect it with a key.', '#ab-staging' ),
			'live without https' => array( self::lage( 'copy_address', 'http://www.example.com', $until ), 'The live site http://www.example.com has no https address, and the two sites connect over https only. Switch on https there, then use Other ways to connect this copy with a key.', '#ab-staging' ),
			'K2 copy expired'    => array( self::lage( 'copy_expired', self::LIVE, $until ), 'This copy did not connect with https://www.example.com in time, so it does not connect by itself. Prepare a new copy on the live site and copy it again, or connect this site with the pairing code under Other ways.', '#ab-staging' ),
			'K2 same database'   => array( self::lage( 'same_db', self::LIVE, $until ), 'This address uses the database of the live site, or its address is set outside the database, so it does not connect by itself. Connect it with the pairing code under Other ways.', '#ab-staging' ),
			'no key'             => array( self::lage( 'no_key', 'https://staging.example.com' ), 'The staging site https://staging.example.com is paired with this site, but its key is not confirmed here yet: copy the pairing code from its page AlphaBridge → Staging, paste it under Other ways and click Save and fetch. Make a staging copy to replace the staging site https://staging.example.com: the new copy takes its place as soon as it reports; until then https://staging.example.com stays paired with this site.', 'button|#ab-staging-trust' ),
			'key prepared'       => array( self::lage( 'key_prepared', 'https://staging.example.com' ), 'The key of the staging site https://staging.example.com is prepared, not confirmed: compare its fingerprint under Other ways and confirm it. Make a staging copy to replace the staging site https://staging.example.com: the new copy takes its place as soon as it reports; until then https://staging.example.com stays paired with this site.', 'button|#ab-staging-trust' ),
			'no https'           => array( self::lage( 'no_https', 'http://staging.example.com' ), 'Fetching works only over https, and the address of the staging site http://staging.example.com is not an https:// address: switch on https for the staging site in the settings of its hosting, then copy its new pairing code from its page AlphaBridge → Staging, paste it under Other ways and click Save and fetch. Make a staging copy to replace the staging site http://staging.example.com: the new copy takes its place as soon as it reports; until then http://staging.example.com stays paired with this site.', 'button|#ab-staging-trust' ),
			'B9 replace'         => array( self::lage( 'replace', 'https://staging.example.com' ), 'Make a staging copy to replace the staging site https://staging.example.com: the new copy takes its place as soon as it reports; until then https://staging.example.com stays paired with this site.', 'button|#ab-staging-trust' ),
			'M1 the copy'        => array( self::lage( 'staging_copy', self::LIVE ), 'This copy is connected to https://www.example.com. Open the Staging page there now, so pages are paired while both sites are still the same.', 'https://www.example.com/wp-admin/admin.php?page=alphabridge-staging' ),
			'M1 the live site'   => array( self::lage( 'connected', 'https://staging.example.com', $until ), 'The copy https://staging.example.com reported and its key is confirmed here; that the copy keeps it is not confirmed yet. Fetch its state now, so pages are paired while both sites are still the same. Make a staging copy to replace the staging site https://staging.example.com: the new copy takes its place as soon as it reports; until then https://staging.example.com stays paired with this site.', 'button|#ab-staging-trust' ),
		);
	}

	#[DataProvider( 'places' )]
	public function testEachPlaceSaysItsSentenceWithItsWay( array $lage, string $sentence, string $way ): void {
		$html = self::admin( 'place_html', $lage );
		self::assertStringContainsString( $sentence, self::text( $html ), $lage['state'] );
		if ( str_starts_with( $way, 'button' ) ) {
			self::assertStringContainsString( 'name="action" value="ab_mcp_staging_copy"', $html, 'The button posts to its handler.' );
			self::assertStringContainsString( 'name="_wpnonce"', $html, 'With its nonce.' );
			// Since O1 (H3): the one box before the big button, everywhere it stands.
			self::assertMatchesRegularExpression( '#<input type="checkbox" class="ab-place__consent" name="copy_consent" value="1" required>.*<button class="ab-btn ab-btn--big ab-place__go">Make a staging copy</button>#s', $html );
			self::assertStringContainsString( 'href="' . ( explode( '|', $way )[1] ?? '#ab-staging' ) . '"', $html, 'Other ways beside it.' );
		} elseif ( 'go_on' === $way ) {
			self::assertStringContainsString( '<button class="ab-btn" name="step" value="go_on">Go on</button>', $html );
			self::assertStringNotContainsString( 'copy_consent', $html );
			self::assertSame( 'taking' === $lage['state'], str_contains( $html, 'data-ab-auto="start:7:1200"' ), 'It goes on by itself only where no step was refused; its mark moves with every part kept.' );
		} elseif ( '' !== $way ) {
			self::assertStringContainsString( 'href="' . $way . '"', $html, 'Its way.' );
			self::assertStringNotContainsString( 'ab_mcp_staging_copy', $html, 'No button where it is not the next step.' );
		}
		if ( str_starts_with( $lage['state'], 'copy_' ) || 'same_db' === $lage['state'] || str_starts_with( $lage['state'], 'staging_' ) ) {
			self::assertStringNotContainsString( 'Make a staging copy', $html, 'A copy never says «Make a staging copy».' );
		}
	}

	/** @return array<string,array{0:array,1:string}> What the proof found, the sentence beside the button. */
	public static function stores(): array {
		$found = static fn( string $reason, array $findings = array() ): array => array(
			'available' => false,
			'reason'    => $reason,
			'findings'  => $findings,
			'message'   => 'Its own sentence.',
		);
		$folder = 'This site has no protected folder yet, so nothing can be taken over from a copy. What you can do: in the file manager of your hosting, create a folder named ab-mcp-store next to the folder WordPress is in (not inside it) and give it write permission. Then click Make a staging copy again.';
		return array(
			'not writable'         => array( $found( 'none', array( 'outside' => 'not_writable', 'uploads' => 'served' ) ), $folder ),
			'of another'           => array( $found( 'none', array( 'outside' => 'foreign', 'uploads' => 'served' ) ), $folder ),
			'inside the web root'  => array( $found( 'none', array( 'outside' => 'docroot', 'uploads' => 'served' ) ), 'Nothing can be taken over from a copy on this site yet: the server has no place here that visitors cannot read. What you can do: in the settings of your hosting, block web access to folders whose name begins with ab-mcp-store. Then click Make a staging copy again.' ),
			'takes no file'        => array( $found( 'none', array( 'outside' => 'docroot', 'uploads' => 'not_writable' ) ), 'This site cannot take anything over from a copy yet: its storage is full or cannot be written. What you can do: free some space, for example by deleting files you no longer need, or give its protected folder (ab-mcp-store) write permission. Then click Make a staging copy again.' ),
			'no document root'     => array( $found( 'no_document_root', array( 'outside' => 'not_writable' ) ), 'Its own sentence.' ),
			'no id'                => array( $found( 'no_id' ), 'Its own sentence.' ),
			'moved in the request' => array( $found( 'moved' ), 'Its own sentence.' ),
		);
	}

	/**
	 * Prüft, a live site without a protected store says beside the button
	 * the one thing the person can do where it helps, and nobody to ask.
	 * Sonst: the folder is advised where it would lie in the web.
	 */
	#[DataProvider( 'stores' )]
	public function testWithoutAProtectedStoreTheButtonSaysWhatThePersonCanDo( array $store, string $sentence ): void {
		self::assertSame( $sentence, self::admin( 'store_way', $store ) );
	}

	/**
	 * Prüft, the copy says apart why it could not store a package: no folder
	 * visitors cannot read (store_none), or a write that failed (store_full),
	 * also where the folder it has takes no file;
	 * anything else of the store, as a lock just held, is neither. The live
	 * site has a sentence of its own for each.
	 * Sonst: red at 18d7cadd, one sentence for all, which named a full storage
	 * where a folder was missing.
	 */
	public function testTheCopySaysApartWhyItCouldNotStoreItsState(): void {
		\AB_MCP_Transfer::load();
		require_once __DIR__ . '/../includes/sync/class-sync-pickup.php';
		$proof   = new \ReflectionProperty( \AB_MCP_Protected_Store::class, 'proof' );
		$refusal = new ReflectionMethod( \AB_MCP_Sync_Order::class, 'refusal' );
		$code    = static fn( \WP_Error $error ): string => (string) $refusal->invoke( null, $error )->get_data()['refused'];
		$none    = static function ( string $reason, array $found = array( 'outside' => 'docroot', 'uploads' => 'served' ) ) use ( $proof ): \WP_Error {
			$proof->setValue( null, array( 'available' => false, 'where' => null, 'reason' => $reason, 'findings' => $found, 'message' => 'No store.' ) );
			return \AB_MCP_Protected_Store::refusal();
		};
		try {
			self::assertSame(
				array( 'store_none', 'failed', 'store_full', 'failed', 'quota' ),
				array( $code( $none( 'none' ) ), $code( $none( 'moved' ) ), $code( new \WP_Error( 'ab_mcp_store_write', 'x' ) ), $code( new \WP_Error( 'ab_mcp_store_lock', 'x' ) ), $code( new \WP_Error( 'ab_mcp_store_quota', 'x' ) ) )
			);
			// The folder in the uploads takes no file, and one beside WordPress would lie in the web: no folder is missing.
			self::assertSame( 'store_full', $code( $none( 'none', array( 'outside' => 'docroot', 'uploads' => 'not_writable' ) ) ) );
			self::assertSame( 'store_none', $code( $none( 'none', array( 'outside' => 'not_writable', 'uploads' => 'not_writable' ) ) ), 'A folder beside WordPress helps.' );
		} finally {
			$proof->setValue( null, null );
		}
		self::assertSame(
			array(
				'store_none' => 'The staging site could not store its state: it has no folder that visitors cannot read. Open AlphaBridge → Staging on the staging site. It says there what to do. Then try again.',
				'store_full' => 'The staging site could not store its state: its storage is full or cannot be written. Free some space there, for example by deleting files you no longer need, or give its protected folder (ab-mcp-store) write permission. Then try again.',
			),
			array_map( static fn( string $one ): string => \AB_MCP_Sync_Pickup::said( $one )->get_error_message(), array( 'store_none' => 'store_none', 'store_full' => 'store_full' ) )
		);
		self::assertSame( array( 'store_none', 'store_full' ), array_values( array_intersect( \AB_MCP_Sync_Order::CODES, array( 'store', 'store_none', 'store_full' ) ) ), 'The live site knows both, and no other.' );
	}

	/**
	 * Prüft, the filter of WP Staging: exactly three routes of ours pass its
	 * login, with their methods and only on a staging site; every other route
	 * keeps the answer it had, true or false. Where WordPress serves another
	 * route than the one the filter is asked about, or names none, nothing
	 * passes.
	 * Sonst: red at its commit before, none passes; or one more is readable
	 * without a login; red at be7f8c7b, a route of ours in the address lets
	 * the one in rest_route through, which WordPress serves.
	 */
	public function testOnlyThreeRoutesOfOursPassTheLoginOfWpStagingAndOnlyOnACopy(): void {
		$ours   = array( '/alphabridge/v1/staging-order GET', '/alphabridge/v1/staging-package GET', '/alphabridge/v1/mcp POST', '/alphabridge/v1/mcp GET' );
		$others = array( '/alphabridge/v1/staging-order POST', '/alphabridge/v1/staging-package DELETE', '/alphabridge/v1/mcp DELETE', '/alphabridge/v1/staging-order/ GET', '/ALPHABRIDGE/v1/staging-order GET', '/alphabridge/v1/staging-order-of GET', '/alphabridge/v1/staging-key GET', '/alphabridge/v1/staging-pair GET', '/alphabridge/v1/staging-copy POST', '/alphabridge/v1/mcp/abc POST', '/alphabridge/v1/oauth/token POST', '/alphabridge/v1 GET', '/wp/v2/posts GET', '/batch/v1 POST', '/ GET', ' GET' );
		$passed = static function ( array $asked, bool $was ): array {
			$out = array();
			foreach ( $asked as $one ) {
				list( $route, $_SERVER['REQUEST_METHOD'] ) = explode( ' ', $one );
				$GLOBALS['wp']                             = (object) array( 'query_vars' => array( 'rest_route' => $route ) );
				$out[ $one ]                               = \AB_MCP_Sync_Copy::behind_login( $was, $route );
			}
			return $out;
		};
		$kept   = $GLOBALS['wp'] ?? null;
		try {
			self::assertSame( array_fill_keys( $ours, false ), $passed( $ours, false ), 'Not on a site without a role.' );
			$this->paired();
			$this->on( 'staging' );
			self::assertSame( array_fill_keys( $ours, true ), $passed( $ours, false ) );
			self::assertSame( array_fill_keys( $others, false ), $passed( $others, false ) );
			self::assertSame( array_fill_keys( $others, true ), $passed( $others, true ), 'What WP Staging lets through stays let through.' );
			self::assertFalse( \AB_MCP_Sync_Copy::behind_login( false, array( $ours[0] ) ) );
			$_SERVER['REQUEST_METHOD'] = 'GET';
			$served                    = static function ( $wp ): bool {
				$GLOBALS['wp'] = $wp;
				return \AB_MCP_Sync_Copy::behind_login( false, '/alphabridge/v1/staging-order' );
			};
			$serves = static fn( array $vars ): object => (object) array( 'query_vars' => $vars );
			self::assertSame(
				array( true, true, false, false, false, false, false ),
				array_map( $served, array( $serves( array( 'rest_route' => '/alphabridge/v1/staging-order' ) ), $serves( array( 'rest_route' => '/alphabridge/v1/staging-order/' ) ), $serves( array( 'rest_route' => '/wp/v2/users' ) ), $serves( array( 'rest_route' => '/alphabridge/v1/mcp' ) ), $serves( array( 'rest_route' => array( '/alphabridge/v1/staging-order' ) ) ), $serves( array() ), null ) ),
				'Only the route WordPress serves.'
			);
			$this->on( 'live' );
			self::assertSame( array_fill_keys( $ours, false ), $passed( $ours, false ), 'Never on the live site.' );
		} finally {
			unset( $_SERVER['REQUEST_METHOD'] );
			$GLOBALS['wp'] = $kept;
		}
	}

	public function testThePlaceReadsWhereTheSiteStands(): void {
		$this->on( 'live' );
		self::assertSame( 'none', self::admin( 'place_lage' )['state'], 'A fresh site: L0.' );
		$transfer = array();
		$m        = new ReflectionMethod( AB_MCP_Admin::class, 'transfer_pickup_html' );
		self::assertStringContainsString( 'value="ab_mcp_staging_copy"', (string) $m->invokeArgs( new AB_MCP_Admin(), array( &$transfer ) ), 'Before: the place was empty.' );

		$this->paired();
		self::assertSame( array( 'no_key', 'https://staging.example.com' ), array_values( array_intersect_key( self::admin( 'place_lage' ), array_flip( array( 'state', 'address' ) ) ) ) );
		$code = $this->code();
		$this->on( 'live' );
		$prepared = \AB_MCP_Sync_Anchor::prepare_from_code( $code, 3 );
		self::assertIsArray( $prepared );
		self::assertSame( 'key_prepared', self::admin( 'place_lage' )['state'] );

		// B9 of the fix: beside the staging site of an active anchor the button
		// stands, with the sentence that a new copy replaces it once it
		// reports; after the click the place waits and looks again.
		self::assertIsArray( \AB_MCP_Sync_Anchor::confirm( $prepared['fingerprint'], 3 ) );
		$html = (string) $m->invokeArgs( new AB_MCP_Admin(), array( &$transfer ) );
		self::assertStringContainsString( 'value="ab_mcp_staging_copy"', $html, 'B9: the button beside an active anchor (red before: none).' );
		self::assertStringContainsString( 'Make a staging copy to replace the staging site https://staging.example.com: the new copy takes its place as soon as it reports; until then https://staging.example.com stays paired with this site.', self::text( $html ) );
		update_option( 'home', self::LIVE ); // The row home own() reads.
		self::assertIsArray( \AB_MCP_Sync_Copy::prepare( 3 ) );
		$html = (string) $m->invokeArgs( new AB_MCP_Admin(), array( &$transfer ) );
		self::assertSame( 'waiting', \AB_MCP_Sync_Copy::state()['state'] );
		self::assertStringContainsString( 'data-ab-auto-look="0"', $html, 'B9: waiting, with the look.' );
		self::assertStringNotContainsString( 'value="ab_mcp_staging_copy"', $html, 'No second click while it waits.' );

		$this->on( 'staging' );
		self::assertNull( self::admin( 'place_lage' ), 'R: the staging site of a form; its key and the way stand under «Key of this staging site».' );
		$record                   = \AB_MCP_Settings::get( AB_MCP_Staging::KEY, array() );
		$record['pair']['source'] = AB_MCP_Staging::SOURCE_COPY;
		\AB_MCP_Settings::set( AB_MCP_Staging::KEY, $record );
		self::assertSame( array( 'staging_copy', self::LIVE ), array( self::admin( 'place_lage' )['state'], self::admin( 'place_lage' )['address'] ), 'M1: the staging site of a copy.' );
		$record['pair']['at'] = time() - DAY_IN_SECONDS - 1;
		\AB_MCP_Settings::set( AB_MCP_Staging::KEY, $record );
		self::assertNull( self::admin( 'place_lage' ), 'For its first day.' );
	}

	/* ---------------------------- K4b: while the live site waits, it looks */

	/**
	 * T-1 of part K4b: while the live site waits for its copy the place
	 * carries the mark of the look of free#190 (admin.js look(): the page
	 * reloads after 1, 5, then 15 minutes, five times), on a form of the
	 * script only: no field, no button, no nonce, nothing it could send.
	 * What it hides meanwhile and shows after the five times: the sentence
	 * with «Check again», a link (GET) on this page, never «reload». A new
	 * click counts anew (the key follows the end); no other place looks.
	 */
	public function testWhileTheLiveSiteWaitsThePlaceLooksAgainThenCheckAgainStands(): void {
		$until = 1893456000; // 2030-01-01 00:00 UTC.
		$html  = self::admin( 'place_html', self::lage( 'waiting', '', $until ) );
		self::assertSame( 1, preg_match( '#<form data-ab-auto-key="([0-9a-f]{20})" data-ab-auto-look="0">(.*?)</form>#s', $html, $form ), 'The mark of the look (red before K4b): ' . $html );
		self::assertDoesNotMatchRegularExpression( '#<(input|button|select|textarea)\b|_wpnonce|action=|method=#', $form[0], 'Nothing it could send.' );
		self::assertSame( 1, preg_match( '#^<p class="ab-note" data-ab-auto-hide>(.*) <a href="([^"]+)">Check again</a></p>$#s', $form[2], $line ), 'The sentence and its link, hidden while the page looks: ' . $form[2] );
		self::assertSame( 'The copy has not reported yet (ready until 2030-01-01 00:00). Once the copy runs at its new address, use Check again, and fetching begins by itself.', $line[1] );
		self::assertSame( admin_url( 'admin.php?page=alphabridge-staging' ), $line[2], 'Check again: this page, a GET.' );
		self::assertStringNotContainsStringIgnoringCase( 'reload', self::text( $html ), 'Never «reload».' );
		self::assertStringContainsString( 'Ready until 2030-01-01 00:00.', self::text( $html ), 'The sentence of L1 stays.' );

		$again = self::admin( 'place_html', self::lage( 'waiting', '', $until + 60 ) );
		self::assertSame( 1, preg_match( '#data-ab-auto-key="([0-9a-f]{20})"#', $again, $other ) );
		self::assertNotSame( $form[1], $other[1], 'A new click: a new count.' );
		foreach ( array( 'none', 'expired', 'connected', 'no_key', 'copy_connecting', 'staging_copy' ) as $state ) {
			self::assertStringNotContainsString( 'data-ab-auto', self::admin( 'place_html', self::lage( $state, self::LIVE, $until ) ), $state . ' does not look.' );
		}
	}

	/* --------------------------------------- checklist, next step, the tool */

	public function testTheChecklistNamesTheButtonAndAFifthPointForTheKey(): void {
		$out = AB_MCP_Staging::report( false );
		self::assertStringContainsString( '«Make a staging copy»', self::item( $out['checklist'], 'role_confirmed' )['steps'] );
		AB_MCP_Staging::save( 'production', '', null, 3, 'form' );
		$item = self::item( AB_MCP_Staging::report( false )['checklist'], 'staging_connected' );
		self::assertStringStartsWith( '1. Click «Make a staging copy» on the page AlphaBridge → Staging.', $item['steps'] );
		self::assertCount( 4, AB_MCP_Staging::report( false )['checklist'], 'No fifth point without a pair.' );

		// B12 of the fix: a copy with the role it inherited and no pair says
		// where it stands in the checklist too (M3), never «Make a staging
		// copy»; a confirmation the copy wrote is «by the copy itself».
		update_option( 'home', home_url() );
		update_option(
			\AB_MCP_Sync_Copy::OPTION_MARK,
			array(
				'origin' => bin2hex( 'https://alt.example.com' ),
				'until'  => time() + 60,
				'word'   => 'used',
			),
			true
		);
		$copy = AB_MCP_Staging::report( false );
		self::assertStringStartsWith( 'The live site https://alt.example.com already took a report of this preparation', self::item( $copy['checklist'], 'staging_connected' )['steps'], 'B12 (red before: «1. Click «Make a staging copy»…»).' );
		self::assertStringNotContainsString( 'Make a staging copy', (string) wp_json_encode( array( $copy['checklist'], $copy['next_step'] ) ) );
		delete_option( \AB_MCP_Sync_Copy::OPTION_MARK );
		$record                   = AB_MCP_Staging::record();
		$record['role']['source'] = AB_MCP_Staging::SOURCE_COPY;
		self::assertStringEndsWith( ' by the copy itself.', self::admin( 'staging_status_text', $record ), 'B12: the copy confirmed it (red before: on the page).' );

		$this->paired();
		$out = AB_MCP_Staging::report( false );
		self::assertSame( array( 'role_confirmed', 'staging_connected', 'protection_on_staging', 'pair_set', 'key_confirmed' ), array_column( $out['checklist'], 'id' ) );
		$key = self::item( $out['checklist'], 'key_confirmed' );
		self::assertFalse( $key['done'] );
		self::assertSame( AB_MCP_Staging::NEXT_CHECK, AB_MCP_Staging::next_item( $out['checklist'] )['kind'], 'The check first: a staging site that does not answer stays the next step.' );
		$items         = $out['checklist'];
		$items[1]['done'] = true;
		unset( $items[1]['check'] );
		self::assertSame( $key, AB_MCP_Staging::next_item( $items )['item'], 'Once it answers, the key is the next step.' );
		self::assertStringStartsWith( $key['finding'] . ' ' . $key['steps'], AB_MCP_Staging::next_step( $items, 'production', $out['pair'] ) );
		self::assertSame( $out['next_step'], \AB_MCP_Tools_Staging::staging_status( array() )['next_step'], 'The tool says the same.' );

		$this->on( 'staging' );
		self::assertCount( 4, AB_MCP_Staging::report( false )['checklist'], 'No fifth point on the staging site.' );
	}

	public function testAfterTheKeyTheNextStepIsToPutTheStateLive(): void {
		$this->paired();
		$this->anchored();
		$out = AB_MCP_Staging::report( false );
		self::assertTrue( self::item( $out['checklist'], 'key_confirmed' )['done'] );
		self::assertSame( AB_MCP_Staging::NEXT_IN_PLACE, AB_MCP_Staging::next_item( $out['checklist'] )['kind'], 'Not the check: the key proves the staging site answered.' );
		self::assertSame( 'The staging site https://staging.example.com is paired with this site. Make the changes there. Once they are approved, open AlphaBridge → Staging on this site and click «Put this state live».', $out['next_step'] );
		self::assertStringNotContainsString( 'in place', $out['next_step'] );
		self::assertSame( $out['next_step'], \AB_MCP_Tools_Staging::staging_status( array() )['next_step'] );
	}

	public function testTheNoticeAfterSaveNamesTheNextStep(): void {
		AB_MCP_Staging::save( 'production', '', null, 3, 'form' );
		$_GET['ab_notice'] = 'staging_saved';
		$html              = self::admin( 'notice' );
		self::assertStringContainsString( 'Saved: the role of this site, the address of the other site and the host. Next step: Staging site there and answering, marked in the checklist below.', self::text( $html ) );
	}

	private static function item( array $items, string $id ): array {
		foreach ( $items as $item ) {
			if ( $id === $item['id'] ) {
				return $item;
			}
		}
		self::fail( 'No item ' . $id );
	}
}
