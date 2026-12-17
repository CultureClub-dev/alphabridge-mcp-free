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
 *   key, next_step() names «Fetch the state from staging», also where the
 *   check would come next; wp_staging_status says the same.
 * - The notice after «Save» names the next step.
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
			'L0 none'            => array( self::lage( 'none' ), 'Make a staging copy here first, then make the copy with the staging function of your host or with a staging plugin within 24 hours: it connects by itself as soon as it runs at its new address.', 'button' ),
			'L1 waiting'         => array( self::lage( 'waiting', '', $until ), 'Ready until 2030-01-01 00:00. Make the copy now with the staging function of your host or with a staging plugin: it connects by itself as soon as it runs at its new address.', '#ab-staging' ),
			'L3 expired'         => array( self::lage( 'expired' ), 'No copy reported in time: the copy connects by itself only within 24 hours after the click. Make a staging copy again, then make the copy.', 'button' ),
			'unread'             => array( self::lage( 'unread' ), 'Where the staging copy stands could not be read: the database did not answer. Open this page again in a minute; if it stays so, ask the host to check the database of this site.', '#ab-staging' ),
			'K2 copy connecting' => array( self::lage( 'copy_connecting', self::LIVE, $until ), 'Connecting with https://www.example.com by itself.', '' ),
			'K2 copy trying'     => array( self::lage( 'copy_trying', self::LIVE, $until, $until - 120 ), 'No confirmation from https://www.example.com yet. Last try: 2029-12-31 23:58. It keeps trying until 2030-01-01 00:00; or use Other ways.', '#ab-staging' ),
			'K2 copy used'       => array( self::lage( 'copy_used', self::LIVE, $until ), 'The live site https://www.example.com has not confirmed this copy, so it does not connect by itself. Prepare a new copy on the live site and copy it again, or connect this site with the pairing code under Other ways.', '#ab-staging' ),
			'K2 copy expired'    => array( self::lage( 'copy_expired', self::LIVE, $until ), 'This copy did not connect with https://www.example.com in time, so it does not connect by itself. Prepare a new copy on the live site and copy it again, or connect this site with the pairing code under Other ways.', '#ab-staging' ),
			'K2 same database'   => array( self::lage( 'same_db', self::LIVE, $until ), 'This address uses the database of the live site, or its address is set outside the database, so it does not connect by itself. Connect it with the pairing code under Other ways.', '#ab-staging' ),
			'no key'             => array( self::lage( 'no_key', 'https://staging.example.com' ), 'The staging site https://staging.example.com is paired with this site, but its key is not confirmed here yet: fetch the key or enter its pairing code under Other ways, and confirm it.', '#ab-staging-trust' ),
			'key prepared'       => array( self::lage( 'key_prepared', 'https://staging.example.com' ), 'The key of the staging site https://staging.example.com is prepared, not confirmed: compare its fingerprint under Other ways and confirm it.', '#ab-staging-trust' ),
			'no https'           => array( self::lage( 'no_https', 'http://staging.example.com' ), 'The address of the staging site http://staging.example.com is not an https:// address: enter its pairing code under Other ways and confirm the key.', '#ab-staging-trust' ),
			'M1 the copy'        => array( self::lage( 'staging_copy', self::LIVE ), 'This copy is connected to https://www.example.com. Open the Staging page there now, so pages are paired while both sites are still the same.', 'https://www.example.com/wp-admin/admin.php?page=alphabridge-staging' ),
			'M1 the live site'   => array( self::lage( 'connected', 'https://staging.example.com', $until ), 'This site is connected to its staging copy https://staging.example.com. Fetch its state now, so pages are paired while both sites are still the same.', '' ),
		);
	}

	#[DataProvider( 'places' )]
	public function testEachPlaceSaysItsSentenceWithItsWay( array $lage, string $sentence, string $way ): void {
		$html = self::admin( 'place_html', $lage );
		self::assertStringContainsString( $sentence, self::text( $html ), $lage['state'] );
		if ( 'button' === $way ) {
			self::assertStringContainsString( 'name="action" value="ab_mcp_staging_copy"', $html, 'The button posts to its handler.' );
			self::assertStringContainsString( 'name="_wpnonce"', $html, 'With its nonce.' );
			self::assertMatchesRegularExpression( '#<button class="ab-btn">Make a staging copy</button>#', $html );
			self::assertStringContainsString( 'href="#ab-staging"', $html, 'Other ways beside it.' );
		} elseif ( '' !== $way ) {
			self::assertStringContainsString( 'href="' . $way . '"', $html, 'Its way.' );
			self::assertStringNotContainsString( 'ab_mcp_staging_copy', $html, 'No button where it is not the next step.' );
		}
		if ( str_starts_with( $lage['state'], 'copy_' ) || 'same_db' === $lage['state'] || str_starts_with( $lage['state'], 'staging_' ) ) {
			self::assertStringNotContainsString( 'Make a staging copy', $html, 'A copy never says «Make a staging copy».' );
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
		self::assertIsArray( \AB_MCP_Sync_Anchor::prepare_from_code( $code, 3 ) );
		self::assertSame( 'key_prepared', self::admin( 'place_lage' )['state'] );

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

	/* --------------------------------------- checklist, next step, the tool */

	public function testTheChecklistNamesTheButtonAndAFifthPointForTheKey(): void {
		$out = AB_MCP_Staging::report( false );
		self::assertStringContainsString( '«Make a staging copy»', self::item( $out['checklist'], 'role_confirmed' )['steps'] );
		AB_MCP_Staging::save( 'production', '', null, 3, 'form' );
		$item = self::item( AB_MCP_Staging::report( false )['checklist'], 'staging_connected' );
		self::assertStringStartsWith( '1. Click «Make a staging copy» on the page AlphaBridge → Staging.', $item['steps'] );
		self::assertCount( 4, AB_MCP_Staging::report( false )['checklist'], 'No fifth point without a pair.' );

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

	public function testAfterTheKeyTheNextStepIsToFetchTheState(): void {
		$this->paired();
		$this->anchored();
		$out = AB_MCP_Staging::report( false );
		self::assertTrue( self::item( $out['checklist'], 'key_confirmed' )['done'] );
		self::assertSame( AB_MCP_Staging::NEXT_IN_PLACE, AB_MCP_Staging::next_item( $out['checklist'] )['kind'], 'Not the check: the key proves the staging site answered.' );
		self::assertStringContainsString( 'Fetch the state from staging', $out['next_step'] );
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
