<?php
/**
 * The page «Staging» as in the picture (O1, part 3): the one box before
 * «Make a staging copy» and the agreement it records, the card of the
 * state, the card «AlphaBridge Pro» and «More settings».
 *
 * What must hold:
 *
 * - R4 (H3): «Make a staging copy» without the box prepares nothing: no
 *   mark, no secret, the role stays; the note says what to do and where.
 *   A form whose box showed another wording than the one in force (an
 *   older tab) is refused the same way and says to open the page again.
 *   With the box, the agreement is stored first, not bound to any copy,
 *   then prepare() runs as before, then the agreement is bound to the end
 *   of the preparation prepare() returns (B1 of the order after Prüfstelle
 *   1). Where prepare() refuses, the agreement stays unbound and holds for
 *   no copy.
 * - The way «saving fails»: where the agreement does not read back, no
 *   copy is prepared, and the note names the page and to try again later.
 *   Where it is saved but cannot be bound, the preparation stays as it is,
 *   the page does not say «Ready until …» but that the consent could not
 *   be saved, with the way (A1 of Codex at the end of the branch).
 * - The binding (A2): under the lock of the preparation, to the end AND
 *   the secret of the preparation that stands, so two preparations of one
 *   second are told apart; the late binding of a preparation that another
 *   replaced binds nothing.
 * - The agreement has a row of its own, not autoloaded (A3): saving it
 *   never writes the settings back, so a switch-off of write access at the
 *   same moment holds.
 * - «Your staging copy is ready» only once the first fetch is done with
 *   all its steps (A5); its id and that of the card of the state lead to
 *   «Staging» (C). Ready is a state of the pair, not of the account: a
 *   second administrator sees the copy that the first fetched as ready
 *   (the Stoppfall after Codex).
 * - The box carries the sentence of the Terms of Use without a paid
 *   licence and not with one (E2, F3), the line about statutory rights and
 *   the link to the terms (B3); «Other ways» stays and asks for no box.
 * - T6: the page from top to bottom: heading, one sentence, the marker,
 *   the card of the state, the card «AlphaBridge Pro» (free only), the
 *   section «Takeover», the open swaps, «More settings» folded, with the
 *   card «Staging» in it and the boxes of add-ons at its end; it opens
 *   after a form of its own.
 * - T7 on «Staging»: the free edition sees the card «AlphaBridge Pro» once
 *   with both prices; pro, agency and trial do not see it.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Admin;
use AB_MCP_Site_Mode;
use AB_MCP_Staging;
use AB_MCP_Tool_Registry;
use AbTestExit;
use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

require_once __DIR__ . '/../includes/class-page-cache.php';
require_once __DIR__ . '/../includes/class-preview-protection.php';
require_once __DIR__ . '/../includes/class-staging-gate.php';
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
final class StagingPageTest extends TestCase {

	use SyncTrustSites;

	const LIVE = 'https://www.example.com';

	/** The mark of a preparation (AB_MCP_Sync_Copy::OPTION_MARK). */
	const MARK = 'ab_mcp_sync_copy_mark';

	/** The secret of a preparation (AB_MCP_Sync_Copy::OPTION_SECRET). */
	const SECRET = 'ab_mcp_sync_copy';

	/** The row of the agreement (AB_MCP_Site_Mode::OPT_COPY_CONSENT). */
	const CONSENT = 'ab_mcp_copy_consent';

	protected function setUp(): void {
		require_once __DIR__ . '/../includes/sync/class-sync-order.php';
		require_once __DIR__ . '/../includes/sync/class-sync-copy.php';
		ab_test_reset();
		$GLOBALS['wpdb'] = new \AbTestSyncWpdb();
		ab_test_add_user( 3 );
		$GLOBALS['ab_test_current_user'] = 3;
		$GLOBALS['ab_test_can']          = static fn(): bool => true;
		$_GET                            = array();
		$_POST                           = array();
		$_REQUEST                        = array();
		$this->on( 'live' );
		update_option( 'home', self::LIVE ); // The row home own() reads.
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		unset( $_SERVER['REQUEST_METHOD'] );
	}

	/* ------------------------------------------------------------ helpers */

	private static function registry(): AB_MCP_Tool_Registry {
		$r = new AB_MCP_Tool_Registry();
		$r->set_current_group( 'content', 'Posts & Pages' );
		$r->register( 'wp_list_posts', array( 'description' => 'List posts.' ) );
		return $r;
	}

	private static function page(): string {
		ob_start();
		( new AB_MCP_Admin( self::registry() ) )->render_staging();
		return (string) ob_get_clean();
	}

	/** @param mixed ...$args */
	private static function admin( string $method, ...$args ): string {
		$m = new ReflectionMethod( AB_MCP_Admin::class, $method );
		ob_start();
		$out    = $m->isStatic() ? $m->invoke( null, ...$args ) : $m->invoke( new AB_MCP_Admin(), ...$args );
		$echoed = (string) ob_get_clean();
		return $echoed . ( is_string( $out ) ? $out : '' );
	}

	private static function xpath( string $html ): DOMXPath {
		$doc = new DOMDocument();
		$doc->loadHTML( '<!doctype html><meta charset="utf-8"><body>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		return new DOMXPath( $doc );
	}

	private static function text( string $html ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES ) ) );
	}

	/** The form of «Make a staging copy» as the page draws it: its fields. */
	private static function fields(): array {
		$x    = self::xpath( self::page() );
		$form = $x->query( '//form[.//input[@name="action"][@value="ab_mcp_staging_copy"]]' );
		self::assertSame( 1, $form->length, 'One form of «Make a staging copy».' );
		$out = array();
		foreach ( $x->query( './/input', $form->item( 0 ) ) as $in ) {
			$out[ $in->getAttribute( 'name' ) ] = $in->getAttribute( 'value' );
		}
		return $out;
	}

	/**
	 * Prüft, a staging copy without a protected store says on top of its page
	 * «Staging», and under «Takeover» in the place of the sentence that sends
	 * the person to the host, what they can do there; the button «Make a
	 * staging copy», which a copy does not have, is not named. A copy with a
	 * store says nothing, nor does the live site here (its button does).
	 * Sonst: red at 18d7cadd, the live site sends the person to a page that
	 * says «Ask the host …», folded away.
	 */
	public function testACopyWithoutAProtectedStoreSaysOnTopOfItsPageWhatThePersonCanDo(): void {
		\AB_MCP_Transfer::load();
		$proof  = new \ReflectionProperty( \AB_MCP_Protected_Store::class, 'proof' );
		$folder = 'This site has no protected folder yet, so nothing can be taken over from it. What you can do: in the file manager of your hosting, create a folder named ab-mcp-store next to the folder WordPress is in (not inside it) and give it write permission. Then try again on the live site.';
		$inside = 'Nothing can be taken over from this site yet: the server has no place here that visitors cannot read. What you can do: in the settings of your hosting, block web access to folders whose name begins with ab-mcp-store. Then try again on the live site.';
		$takes  = 'Your live site gets its changes from here. To put them live, open AlphaBridge → Staging on your live site and click Put this state live there.';
		$this->paired();
		$this->on( 'staging' );
		$page = static function (): array {
			$html = self::page();
			$text = self::text( str_replace( '<', ' <', $html ) );
			return array( substr_count( $text, 'What you can do: ' ), strpos( $text, 'What you can do: ' ) < strpos( $text, 'More settings' ), $text );
		};
		try {
			foreach ( array( 'not_writable' => $folder, 'foreign' => $folder, 'docroot' => $inside ) as $found => $sentence ) {
				$proof->setValue( null, array( 'available' => false, 'where' => null, 'checked' => 0, 'reason' => 'none', 'findings' => array( 'outside' => $found, 'uploads' => 'served' ), 'message' => 'Ask the host.' ) );
				list( $n, $top, $text ) = $page();
				self::assertSame( array( 2, true, 2 ), array( $n, $top, substr_count( $text, $sentence ) ), $found . ': ' . $text );
				self::assertStringNotContainsString( 'Ask the host.', $text, $found );
				self::assertStringNotContainsString( 'Make a staging copy again', $text, $found );
				self::assertStringNotContainsString( $takes, $text, 'Not both at once: ' . $found );
			}
			// The folder in the uploads is there and takes no file: no rule for the web helps.
			$proof->setValue( null, array( 'available' => false, 'where' => null, 'checked' => 0, 'reason' => 'none', 'findings' => array( 'outside' => 'docroot', 'uploads' => 'not_writable' ), 'message' => 'Ask the host.' ) );
			list( $n, , $text ) = $page();
			self::assertSame( array( 2, 2 ), array( $n, substr_count( $text, 'Nothing can be taken over from this site yet: its storage is full or cannot be written. What you can do: free some space, for example by deleting files you no longer need, or give its protected folder (ab-mcp-store) write permission. Then try again on the live site.' ) ), $text );
			self::assertStringNotContainsString( 'block web access', $text );
			self::assertStringNotContainsString( $takes, $text );
			$proof->setValue( null, array( 'available' => true, 'where' => 'outside', 'checked' => 0, 'reason' => null, 'findings' => array(), 'message' => null ) );
			self::assertSame( 0, $page()[0] );
			self::assertStringContainsString( $takes, $page()[2] );
			$proof->setValue( null, array( 'available' => false, 'where' => null, 'checked' => 0, 'reason' => 'moved', 'findings' => array(), 'message' => 'Call it again.' ) );
			self::assertSame( 0, $page()[0], 'Another reason keeps its own sentence.' );
			$this->on( 'live' );
			$proof->setValue( null, array( 'available' => false, 'where' => null, 'checked' => 0, 'reason' => 'none', 'findings' => array( 'outside' => 'docroot', 'uploads' => 'served' ), 'message' => 'Its own sentence.' ) );
			self::assertStringNotContainsString( 'Then try again on the live site.', $page()[2] );
		} finally {
			$proof->setValue( null, null );
		}
	}

	/**
	 * The form sent to its handler as a POST: where it lands and what the
	 * section «Takeover» says then.
	 *
	 * @return array{0:string,1:array{ok:bool,text:string,code:string}|false}
	 */
	private static function click( array $post ): array {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = $post;
		$_REQUEST                  = $post;
		try {
			( new AB_MCP_Admin( self::registry() ) )->handle_staging_copy();
			self::fail( 'The handler ended without a redirect.' );
		} catch ( AbTestExit $exit ) {
			self::assertSame( 'redirect', $exit->kind, $exit->detail );
			return array( $exit->detail, get_transient( \AB_MCP_Transfer::OUTCOME . '3' ) );
		} finally {
			$_POST    = array();
			$_REQUEST = array();
		}
	}

	/** Both sites paired, the key of the staging site confirmed, on the live site: the print of the pair. */
	private function fetchable(): string {
		require_once __DIR__ . '/../includes/sync/class-sync-pickup.php';
		$this->paired();
		$this->anchored();
		$this->on( 'live' );
		$print = \AB_MCP_Sync_Anchor::pair_print();
		self::assertIsString( $print );
		return $print;
	}

	/** The one fetch this site keeps (AB_MCP_Sync_Pickup::OPTION): of the administrator 3 for the pair, done, changed by $over; null for none. */
	private static function fetched( ?array $over, string $print ): void {
		if ( null === $over ) {
			delete_option( \AB_MCP_Sync_Pickup::OPTION );
			return;
		}
		update_option( \AB_MCP_Sync_Pickup::OPTION, array_replace( array( 'user' => 3, 'pair' => $print, 'stage' => 'done', 'packages' => array(), 'code' => '', 'at' => time() ), $over ), false );
	}

	/** Nothing of a preparation: no mark, no secret, the role as it was. */
	private static function assertNothingPrepared( string $case ): void {
		self::assertFalse( get_option( self::MARK ), $case . ': no mark.' );
		self::assertSame( 'none', \AB_MCP_Sync_Copy::state()['state'], $case . ': nothing waits for a copy.' );
		self::assertNull( AB_MCP_Staging::record()['role'], $case . ': the role stays open.' );
	}

	/* ----------------------------------------------- R4: the box (H3) */

	public function testWithoutTheBoxNothingIsPreparedAndTheNoteSaysWhere(): void {
		$fields = self::fields();
		self::assertArrayHasKey( 'copy_consent', $fields, 'The box stands in the form (red before: no box).' );
		unset( $fields['copy_consent'] );

		[ $to, $said ] = self::click( $fields );
		self::assertSame( 'https://example.test/wp-admin/admin.php?page=alphabridge-staging&ab_notice=transfer#ab-staging-transfer', $to );
		self::assertNothingPrepared( 'Without the box' );
		self::assertFalse( $said['ok'] );
		self::assertSame( 'No staging copy was prepared: tick the box above the button on the page AlphaBridge → Staging, then click Make a staging copy again.', $said['text'] );
		self::assertNull( AB_MCP_Site_Mode::copy_consent(), 'No agreement recorded.' );
	}

	public function testAFormWithAnotherWordingIsRefusedAndSaysToOpenThePageAgain(): void {
		$fields = self::fields();
		foreach ( array(
			'an older tab, without the fields' => array( 'notice_version' => null, 'notice_hash' => null ),
			'another version'                  => array( 'notice_version' => '3' ),
			'another wording'                  => array( 'notice_hash' => str_repeat( 'a', 64 ) ),
		) as $case => $change ) {
			$post = array_filter( array_merge( $fields, $change ), static fn( $v ): bool => null !== $v );
			[ , $said ] = self::click( $post );
			self::assertNothingPrepared( $case );
			self::assertSame( 'No staging copy was prepared: the text of the box has changed since this page was loaded. Open the page AlphaBridge → Staging again, tick the box and click Make a staging copy.', $said['text'], $case );
		}
		// The licence changes between loading and sending: the box showed
		// the sentence of the Terms of Use, the site needs it no more.
		add_filter( 'ab_mcp_site_edition', static fn(): string => 'pro' );
		[ , $said ] = self::click( $fields );
		self::assertNothingPrepared( 'After the licence changed' );
		self::assertStringContainsString( 'Open the page AlphaBridge → Staging again', $said['text'] );
		self::assertNull( AB_MCP_Site_Mode::copy_consent() );
	}

	public function testWithTheBoxTheAgreementIsRecordedThenTheCopyPreparedThenBoundToIt(): void {
		$fields = self::fields();
		self::assertSame( '1', $fields['copy_consent'] );
		self::assertSame( AB_MCP_Site_Mode::NOTICE_VERSION, $fields['notice_version'] );
		self::assertSame( AB_MCP_Site_Mode::copy_notice_hash(), $fields['notice_hash'] );

		$before = time();
		[ , $said ] = self::click( $fields );
		self::assertTrue( $said['ok'], $said['text'] );
		self::assertStringStartsWith( 'Ready until ', $said['text'], 'As before: the sentence of prepare().' );
		self::assertSame( 'waiting', \AB_MCP_Sync_Copy::state()['state'], 'As before: prepared.' );
		$until = (int) get_option( self::MARK )['until'];

		$record = AB_MCP_Site_Mode::copy_consent();
		self::assertIsArray( $record );
		self::assertSame( 3, $record['user_id'] );
		self::assertGreaterThanOrEqual( $before, $record['time'] );
		self::assertSame( AB_MCP_Site_Mode::NOTICE_VERSION, $record['notice_version'] );
		self::assertSame( AB_MCP_Site_Mode::copy_notice_hash(), $record['notice_hash'] );
		self::assertSame( 'I agree to the Terms of Use (version of 7 October 2026). My AI can change the copy at once, at my own risk; not everything can be undone.', $record['checkbox_text'], 'The wording as shown.' );
		self::assertSame( "Your statutory rights and the liability rules of the Terms of Use remain unaffected.\nKeeping a current backup is up to me.", $record['notice_text'] );
		self::assertSame( 'I agree to the Terms of Use (version of 7 October 2026).', $record['terms_text'] );
		self::assertSame( array( 'en_US', 'free', true, AB_MCP_Site_Mode::TERMS_VERSION ), array( $record['locale'], $record['edition'], $record['terms_agreed'], $record['terms_version'] ) );
		self::assertSame( $until, $record['until'], 'Bound to the end of the preparation prepare() returned.' );
		$secret = (string) get_option( self::SECRET )['secret'];
		self::assertSame( $record, AB_MCP_Site_Mode::copy_consent( $until, $secret ), 'The seam for F: the agreement of this preparation, by its end and its secret.' );
		self::assertNull( AB_MCP_Site_Mode::copy_consent( $until + 1, $secret ), 'And of no other.' );
		self::assertNull( AB_MCP_Site_Mode::copy_consent( 0, $secret ), 'Nor of none.' );
		self::assertStringNotContainsString( $secret, serialize( $record ), 'The record keeps no secret, only a mark of it.' );
		self::assertFalse( $GLOBALS['ab_test_autoload'][ self::CONSENT ], 'A row of its own, not autoloaded (A3).' );

		$log = array_values( array_filter( (array) get_option( \AB_MCP_Audit_Log::OPTION, array() ), static fn( $e ): bool => 'staging_copy' === ( $e['tool'] ?? '' ) ) );
		self::assertCount( 1, $log, 'The agreement is in the log.' );
		self::assertStringContainsString( 'notice version ' . AB_MCP_Site_Mode::NOTICE_VERSION, $log[0]['message'] );
		self::assertStringContainsString( 'terms of use ' . AB_MCP_Site_Mode::TERMS_VERSION . ' agreed', $log[0]['message'] );

		self::assertFalse( AB_MCP_Site_Mode::is_full(), 'The box does not switch write access of this site on.' );
	}

	public function testWhereTheAgreementIsNotSavedNoCopyIsPrepared(): void {
		$fields = self::fields();
		// The database refuses the write of the agreement: the row stays as it was.
		add_filter( 'pre_update_option_' . self::CONSENT, static fn( $value, $old ) => $old, 10, 2 );

		[ , $said ] = self::click( $fields );
		self::assertNothingPrepared( 'Saving failed' );
		self::assertFalse( $said['ok'] );
		self::assertSame( 'No staging copy was prepared: your agreement could not be saved, because the database of this site is not accepting changes at the moment. Try again later on the page AlphaBridge → Staging.', $said['text'] );
		self::assertNull( AB_MCP_Site_Mode::copy_consent() );
	}

	public function testWherePrepareRefusesTheAgreementHoldsForNoCopy(): void {
		$fields = self::fields();
		[ , $said ] = self::click( $fields );
		$until      = (int) get_option( self::MARK )['until'];
		$secret     = (string) get_option( self::SECRET )['secret'];
		self::assertSame( $until, AB_MCP_Site_Mode::copy_consent()['until'] );

		// A new run asks for the box anew; where prepare() refuses it (here:
		// multisite), the new agreement replaces the old one and is bound to
		// nothing, so no agreement holds for a copy any more.
		$GLOBALS['ab_test_multisite'] = true;
		[ , $said ] = self::click( $fields );
		self::assertFalse( $said['ok'] );
		$record = AB_MCP_Site_Mode::copy_consent();
		self::assertIsArray( $record, 'Recorded before prepare().' );
		self::assertSame( 0, $record['until'], 'Bound to nothing.' );
		self::assertNull( AB_MCP_Site_Mode::copy_consent( $until, $secret ), 'The old preparation has no agreement any more.' );
	}

	/* ------------------------- after Codex at the end of the branch */

	public function testWhereTheBindingFailsThePageDoesNotSayReady(): void {
		$fields = self::fields();
		// The agreement saves, its binding does not read back (a write of
		// the bound record refused): before A1 the page said «Ready until …».
		$refuse = static fn( $value, $old ) => is_array( $value ) && ( ( $value['until'] ?? 0 ) > 0 || ( $value['copy_consent']['until'] ?? 0 ) > 0 ) ? $old : $value;
		add_filter( 'pre_update_option_' . self::CONSENT, $refuse, 10, 2 );
		add_filter( 'pre_update_option_ab_mcp_options', $refuse, 10, 2 ); // Where the agreement was a key of the settings (before).

		[ , $said ] = self::click( $fields );
		self::assertFalse( $said['ok'], 'Not «Ready until …» (red before).' );
		self::assertSame( 'Your agreement could not be saved. Try again on AlphaBridge → Staging.', $said['text'] );
		self::assertSame( 'waiting', \AB_MCP_Sync_Copy::state()['state'], 'The preparation stays as it is.' );
		self::assertSame( 0, AB_MCP_Site_Mode::copy_consent()['until'], 'The agreement holds for no copy.' );
	}

	public function testTheBindingNamesThePreparationThatStandsUnderItsLock(): void {
		[ , $said ] = self::click( self::fields() );
		self::assertTrue( $said['ok'], $said['text'] );
		$prep = get_option( self::SECRET );
		self::assertNull( AB_MCP_Site_Mode::copy_consent( $prep['until'] ), 'The end alone names no preparation: two of one second share it (red before).' );
		self::assertNull( AB_MCP_Site_Mode::copy_consent( $prep['until'], str_repeat( 'b', 64 ) ), 'Another preparation of the same second.' );
		self::assertIsArray( AB_MCP_Site_Mode::copy_consent( $prep['until'], $prep['secret'] ) );
		self::assertFalse( get_option( \AB_MCP_Sync_Copy::OPTION_LOCK ), 'The lock of the preparation is free again.' );

		// Two clicks overlap: the second prepares after the first, and the
		// first binds last. It binds nothing; the agreement of the
		// preparation that stands stays bound to it.
		ab_test_add_user( 4 );
		$first  = AB_MCP_Site_Mode::record_copy_consent( 3 );
		$one    = \AB_MCP_Sync_Copy::prepare( 3 );
		$second = AB_MCP_Site_Mode::record_copy_consent( 4 );
		$two    = \AB_MCP_Sync_Copy::prepare( 4 );
		self::assertTrue( AB_MCP_Site_Mode::bind_copy_consent( $second, $two['until'] ) );
		self::assertFalse( AB_MCP_Site_Mode::bind_copy_consent( $first, $one['until'] ), 'Its preparation no longer stands (red before: it wrote its record over).' );
		$now = get_option( self::SECRET );
		self::assertSame( 4, AB_MCP_Site_Mode::copy_consent( $now['until'], $now['secret'] )['user_id'] );
	}

	public function testSavingTheAgreementNeverWritesTheSettingsBack(): void {
		AB_MCP_Site_Mode::switch_to_full( 3, AB_MCP_Site_Mode::SOURCE_CODE );
		self::assertTrue( AB_MCP_Site_Mode::is_full() );
		// Another request switches write access off while this one saves
		// the agreement: its write lands between the read and the write of
		// the agreement.
		$off = static function ( $value ) {
			static $once = false;
			if ( ! $once ) {
				$once = true;
				$GLOBALS['ab_test_options']['ab_mcp_options']['site_mode'] = AB_MCP_Site_Mode::READ;
			}
			return $value;
		};
		add_filter( 'pre_update_option_ab_mcp_options', $off ); // Where the agreement was a key of the settings (before).
		add_filter( 'pre_update_option_' . self::CONSENT, $off );
		AB_MCP_Site_Mode::record_copy_consent( 3 );
		self::assertFalse( AB_MCP_Site_Mode::is_full(), 'The switch-off holds (red before: the older settings came back with write access on).' );
		self::assertArrayNotHasKey( 'copy_consent', (array) get_option( 'ab_mcp_options' ), 'Not a key of the settings.' );
		self::assertSame( 3, get_option( self::CONSENT )['user_id'], 'In its own row.' );
	}

	/* ----------------------------------------- the box: wording, links */

	public function testTheBoxCarriesTheTermsWithoutAPaidLicenceTheRightsAndTheLink(): void {
		$x    = self::xpath( self::page() );
		$form = $x->query( '//form[.//input[@value="ab_mcp_staging_copy"]]' )->item( 0 );
		self::assertNotNull( $form );
		$box = $x->query( './/input[@type="checkbox"][@name="copy_consent"]', $form );
		self::assertSame( 1, $box->length, 'One box.' );
		self::assertTrue( $box->item( 0 )->hasAttribute( 'required' ) );
		self::assertSame( AB_MCP_Site_Mode::copy_checkbox_text(), trim( $x->query( './/label[.//input[@name="copy_consent"]]', $form )->item( 0 )->textContent ) );
		self::assertStringContainsString( 'Your statutory rights and the liability rules of the Terms of Use remain unaffected.', $form->textContent );
		$link = $x->query( './/a[@href="https://alphabridge-mcp.com/terms"]', $form );
		self::assertSame( 1, $link->length, 'The link to the Terms of Use stays at the box (B3).' );
		self::assertStringStartsWith( 'Read the Terms of Use', trim( $link->item( 0 )->textContent ) );
		self::assertSame( '_blank', $link->item( 0 )->getAttribute( 'target' ) );
		// The box stands above the button.
		self::assertLessThan( strpos( $form->ownerDocument->saveHTML( $form ), 'ab-place__go' ), strpos( $form->ownerDocument->saveHTML( $form ), 'copy_consent' ) );

		// «Other ways» stays beside it and asks for no box.
		$other = $x->query( '//a[normalize-space(.)="Other ways"]' );
		self::assertSame( 1, $other->length );
		self::assertSame( '#ab-staging-trust', $other->item( 0 )->getAttribute( 'href' ) );
		self::assertSame( 0, $x->query( '//*[@id="ab-staging-trust"]//input[@name="copy_consent"]' )->length );

		// With a paid licence the box does not carry the terms (E2, F3).
		add_filter( 'ab_mcp_site_edition', static fn(): string => 'pro' );
		self::assertSame( 'My AI can change the copy at once, at my own risk; not everything can be undone.', AB_MCP_Site_Mode::copy_checkbox_text() );
		[ , $said ] = self::click( self::fields() );
		self::assertTrue( $said['ok'], $said['text'] );
		$record = AB_MCP_Site_Mode::copy_consent();
		self::assertSame( array( false, '', '', 'pro' ), array( $record['terms_agreed'], $record['terms_version'], $record['terms_text'], $record['edition'] ) );
	}

	public function testTheBoxReadsGermanFromItsWordingNotFromGettext(): void {
		$GLOBALS['ab_test_locale'] = 'de_CH';
		self::assertSame( 'Ich bin mit den Nutzungsbedingungen (Fassung vom 7. Oktober 2026) einverstanden. Meine KI kann die Kopie sofort ändern, auf mein eigenes Risiko; nicht alles lässt sich rückgängig machen.', AB_MCP_Site_Mode::copy_checkbox_text() );
		$GLOBALS['ab_test_locale'] = 'en_US';
	}

	/* ------------------------------------------------- T6: the page */

	public function testThePageFromTopToBottom(): void {
		$GLOBALS['ab_test_actions'] = array();
		add_action(
			'ab_mcp_admin_boxes_staging',
			static function () {
				echo '<div id="addon-staging"></div>'; // phpcs:ignore
			}
		);
		$html = self::page();
		$x    = self::xpath( $html );

		$top = array();
		foreach ( $x->query( '/html/body/div/*' ) as $el ) {
			$top[] = $el->nodeName . ( $el->getAttribute( 'class' ) ? '.' . $el->getAttribute( 'class' ) : '' );
		}
		self::assertSame( array( 'h1.ab-title', 'p.ab-lead', 'hr.wp-header-end', 'div.ab-main' ), $top );
		self::assertSame( 'Try changes on a private copy first. Put them live when you like them.', trim( $x->query( '//p[@class="ab-lead"]' )->item( 0 )->textContent ) );

		$order = array();
		foreach ( $x->query( '/html/body/div/div[@class="ab-main"]/*' ) as $el ) {
			$order[] = $el->getAttribute( 'id' ) ?: $el->getAttribute( 'class' );
		}
		// The open swaps stand before «More settings» where something is
		// open or not known (AdminPagesTest); here none is open. The section
		// «Takeover» with the fetching folds under «More settings» since P
		// (F2 A): «Put this state live» in the card takes its place.
		self::assertSame( array( 'ab-staging-place', 'ab-card ab-procard', 'ab-moreset ab-moreset--staging' ), $order, 'The card of the state, Pro, «More settings» (red before: «Takeover» above it).' );

		$card = $x->query( '//section[@id="ab-staging-place"]' )->item( 0 );
		self::assertSame( 'Make a staging copy', trim( $x->query( './/h2', $card )->item( 0 )->textContent ) );
		self::assertStringContainsString( 'A private twin of this site. Your AI works there. Nothing changes here until you say so.', self::text( $card->ownerDocument->saveHTML( $card ) ) );
		self::assertSame( 1, $x->query( './/button[contains(@class, "ab-btn--big")][normalize-space(.)="Make a staging copy"]', $card )->length, 'The big button.' );

		$more = $x->query( '//details[contains(@class, "ab-moreset--staging")]' )->item( 0 );
		self::assertFalse( $more->hasAttribute( 'open' ), 'Folded (14a).' );
		self::assertSame( 'More settings', trim( $x->query( './summary', $more )->item( 0 )->textContent ) );
		self::assertSame( 1, $x->query( './section[@id="ab-staging-card"]', $more )->length, 'The card «Staging» in it, with its id.' );
		self::assertSame( array( 'summary', 'ab-staging-transfer', 'ab-staging-card' ), array_map( static fn( $el ): string => 'summary' === $el->nodeName ? 'summary' : ( $el->getAttribute( 'id' ) ?: $el->getAttribute( 'class' ) ), array_slice( iterator_to_array( $x->query( './*', $more ) ), 0, 3 ) ), 'The section «Takeover» first in it (P, F2 A).' );
		self::assertSame( 0, $x->query( '//*[@id="ab-staging-transfer"][not(ancestor::details[contains(@class, "ab-moreset--staging")])]' )->length, 'Not outside «More settings».' );
		foreach ( array( 'Fetch the state from staging', 'Put all live', 'Undo all' ) as $name ) {
			foreach ( $x->query( '/html/body/div/div[@class="ab-main"]/*[not(self::details)]' ) as $el ) {
				self::assertStringNotContainsString( $name, $el->textContent, $name . ': only under «More settings» (H3).' );
			}
		}
		self::assertSame( 'addon-staging', $x->query( './*[last()]', $more )->item( 0 )->getAttribute( 'id' ), 'The boxes of add-ons at its end.' );
		foreach ( array( 'ab_mcp_staging', 'ab_mcp_staging_first', 'ab_mcp_staging_code' ) as $action ) {
			self::assertSame( 1, $x->query( '//input[@name="action"][@value="' . $action . '"]' )->length, $action . ': once on the page.' );
			self::assertSame( 1, $x->query( './/input[@name="action"][@value="' . $action . '"]', $more )->length, $action . ': under «More settings».' );
		}

		foreach ( array( 'staging_saved', 'preview_off', 'staging_first_saved', 'staging_trust_sync_key_role' ) as $notice ) {
			$_GET = array( 'ab_notice' => $notice );
			self::assertTrue( self::xpath( self::page() )->query( '//details[contains(@class, "ab-moreset--staging")]' )->item( 0 )->hasAttribute( 'open' ), 'Open after a form of its own: ' . $notice );
		}
		$_GET = array( 'ab_notice' => 'transfer' );
		self::assertFalse( self::xpath( self::page() )->query( '//details[contains(@class, "ab-moreset--staging")]' )->item( 0 )->hasAttribute( 'open' ), 'Folded after «Make a staging copy»: its outcome stands at «Takeover».' );

		// With the confirmed key the form of the fetching stands in it too, before the section.
		$_GET = array();
		$this->fetchable();
		$x    = self::xpath( self::page() );
		$more = $x->query( '//details[contains(@class, "ab-moreset--staging")]' )->item( 0 );
		self::assertSame( array( 'summary', 'ab-staging-pickup', 'ab-staging-transfer' ), array_map( static fn( $el ): string => 'summary' === $el->nodeName ? 'summary' : ( $el->getAttribute( 'id' ) ?: $el->getAttribute( 'class' ) ), array_slice( iterator_to_array( $x->query( './*', $more ) ), 0, 3 ) ), 'The fetching and the section «Takeover» with every form under «More settings» (P, F2 A).' );
		self::assertSame( 1, $x->query( './/form[.//input[@name="action"][@value="ab_mcp_transfer_pickup"]]', $more )->length );
		foreach ( array( 'Fetch the state from staging', 'Put all live', 'Undo all' ) as $name ) {
			foreach ( $x->query( '/html/body/div/div[@class="ab-main"]/*[not(self::details)]' ) as $el ) {
				self::assertStringNotContainsString( $name, $el->textContent, $name . ': only under «More settings» (H3).' );
			}
		}
	}

	/* ------------------------------- «Your staging copy is ready» (B3) */

	public function testTheCopyIsReadyOnlyOnceItsKeyIsConfirmedAndTheFirstFetchIsDone(): void {
		$print = $this->fetchable();
		$pair  = array( 'partner_url' => 'https://staging.example.com' );
		$ready = static function ( array $transfer, $pair, ?array $fetch = array() ) use ( $print ): string {
			self::fetched( $fetch, $print );
			return self::admin( 'copy_ready_html', $transfer, $pair );
		};

		$html = $ready( array( 'anchored' => true, 'report' => array( 'done' => true ) ), $pair );
		self::assertStringContainsString( 'Your staging copy is ready', self::text( $html ) );
		self::assertStringContainsString( 'https://staging.example.com', self::text( $html ), 'With the address of the copy.' );
		self::assertStringContainsString( 'Look at it and let your AI work there.', self::text( $html ) );
		$x    = self::xpath( $html );
		$open = $x->query( '//a[starts-with(normalize-space(.), "Open the copy")]' );
		self::assertSame( 1, $open->length );
		self::assertSame( array( 'https://staging.example.com', '_blank' ), array( $open->item( 0 )->getAttribute( 'href' ), $open->item( 0 )->getAttribute( 'target' ) ), 'The copy, in a new tab.' );

		foreach ( array(
			'the first fetch not done' => array( array( 'anchored' => true, 'report' => array( 'done' => false ) ), $pair ),
			'nothing fetched'          => array( array( 'anchored' => true, 'report' => null ), $pair ),
			'a report that failed'     => array( array( 'anchored' => true, 'report' => array( 'error' => 'x' ) ), $pair ),
			'the key not confirmed'    => array( array( 'anchored' => false, 'report' => array( 'done' => true ) ), $pair ),
			'no pair'                  => array( array( 'anchored' => true, 'report' => array( 'done' => true ) ), null ),
			// The report is done, the same fetch goes on (A5, red before).
			'Continue fetching'        => array( array( 'anchored' => true, 'report' => array( 'done' => true ) ), $pair, array( 'stage' => 'objects' ) ),
			'pairing goes on'          => array( array( 'anchored' => true, 'report' => array( 'done' => true ) ), $pair, array( 'stage' => 'pairs' ) ),
			'a later step failed'      => array( array( 'anchored' => true, 'report' => array( 'done' => true ) ), $pair, array( 'stage' => 'media', 'code' => 'ab_mcp_sync_pickup_store' ) ),
			'done with a code'         => array( array( 'anchored' => true, 'report' => array( 'done' => true ) ), $pair, array( 'code' => 'ab_mcp_sync_pickup_store' ) ),
			'a fetch of an old pair'   => array( array( 'anchored' => true, 'report' => array( 'done' => true ) ), $pair, array( 'pair' => str_repeat( '0', 64 ) ) ),
			'nobody fetched'           => array( array( 'anchored' => true, 'report' => array( 'done' => true ) ), $pair, null ),
		) as $case => $args ) {
			self::assertSame( '', $ready( ...$args ), $case );
		}
	}

	public function testASecondAdministratorSeesTheCopyTheFirstFetchedAsReady(): void {
		$print = $this->fetchable();
		self::fetched( array(), $print ); // The administrator 3 fetched it with all its steps.
		$m    = new ReflectionMethod( AB_MCP_Admin::class, 'transfer_pickup_html' );
		$open = static function () use ( $m ): array {
			$transfer = array(
				'anchored' => true,
				'report'   => array( 'done' => true ),
				'outcome'  => null,
				'open'     => null,
			);
			$x        = self::xpath( (string) $m->invokeArgs( new AB_MCP_Admin(), array( &$transfer ) ) );
			return array_map( static fn( $a ): string => $a->getAttribute( 'href' ), iterator_to_array( $x->query( '//section[contains(@class, "ab-ready")]//a[starts-with(normalize-space(.), "Open the copy")]' ) ) );
		};
		self::assertSame( array( 'https://staging.example.com' ), $open(), 'The administrator who fetched.' );
		ab_test_add_user( 4 );
		$GLOBALS['ab_test_current_user'] = 4;
		self::assertSame( array( 'https://staging.example.com' ), $open(), 'A second administrator sees the same copy ready (red before: no card).' );
		// A fetch of the pair that goes on now, whoever began it: neither sees the card.
		self::fetched( array( 'user' => 4, 'stage' => 'objects' ), $print );
		foreach ( array( 4, 3 ) as $user ) {
			$GLOBALS['ab_test_current_user'] = $user;
			self::assertSame( array(), $open(), 'A fetch that goes on, seen by ' . $user . '.' );
		}
	}

	/* ---------------------------------------------- C: the anchors */

	public function testTheCardOfTheStateAndTheCardReadyLeadToStaging(): void {
		foreach ( array( 'ab-staging-place', 'ab-ready-title' ) as $anchor ) {
			self::assertSame( 'https://example.test/wp-admin/admin.php?page=alphabridge-staging#' . $anchor, \AB_MCP_Guidance::settings_url( $anchor ), $anchor . ' (red before: «AI Connection»).' );
		}
		// Every id of the page with the card of the state is in the table.
		$x = self::xpath( self::page() );
		self::assertSame( 1, $x->query( '//*[@id="ab-staging-place"]' )->length );
		foreach ( $x->query( '//*[@id]' ) as $el ) {
			self::assertContains( $el->getAttribute( 'id' ), \AB_MCP_Guidance::STAGING_ANCHORS );
		}
		self::fetched( array(), $this->fetchable() );
		$ready = self::xpath( self::admin( 'copy_ready_html', array( 'anchored' => true, 'report' => array( 'done' => true ) ), array( 'partner_url' => 'https://staging.example.com' ) ) );
		self::assertSame( array( 'ab-ready-title' ), array_map( static fn( $el ) => $el->getAttribute( 'id' ), iterator_to_array( $ready->query( '//*[@id]' ) ) ) );
	}

	/**
	 * Prüft: a live site with its copy has the card «Show the copy to
	 * someone» on this page (R2), after the big card about Pro and outside
	 * everything that folds; the card «Your staging copy is ready» sends
	 * nobody to the copy for it any more; without a copy there is no such
	 * card, and under it the restore points of the copy. After a click the
	 * answer stands in the card, not on top of the page, and «More settings»
	 * stays folded.
	 * Sonst: whoever just made the copy does not find how to show it.
	 */
	public function testTheCardThatSharesTheCopyStandsOnThePageOfTheLiveSite(): void {
		self::assertStringNotContainsString( 'ab-share', self::page(), 'No copy yet.' );
		self::fetched( array(), $this->fetchable() );
		self::assertStringNotContainsString( 'Show the copy to someone', self::admin( 'copy_ready_html', array( 'anchored' => true, 'report' => array( 'done' => true ) ), array( 'partner_url' => 'https://staging.example.com' ) ) );
		$_GET  = array( 'ab_notice' => 'share_nothing' );
		$x     = self::xpath( self::page() );
		$order = array_map( static fn( $el ): string => $el->getAttribute( 'id' ) ?: $el->getAttribute( 'class' ), iterator_to_array( $x->query( '//div[@class="ab-main"]/*' ) ) );
		self::assertSame( array( 'ab-card ab-procard', 'ab-copy-share', 'ab-restore-points', 'ab-moreset ab-moreset--staging' ), array_slice( $order, -4 ) );
		self::assertSame( 1, $x->query( '//section[@id="ab-copy-share"]//*[contains(., "Nothing was changed.")][self::p]' )->length );
		self::assertSame( 1, $x->query( '//p[contains(., "Nothing was changed.")]' )->length, 'Once on the page.' );
		self::assertFalse( $x->query( '//details[contains(@class, "ab-moreset--staging")]' )->item( 0 )->hasAttribute( 'open' ) );
	}

	/**
	 * Prüft: where the copy is not connected any more, the card that leads
	 * back to it stands first, above «Make a staging copy» and its button
	 * that replaces the copy; every other card stays in its place. Where the
	 * copy is connected, or that is not sure, the page keeps its order.
	 * Sonst: the person makes the copy anew and loses the work on it, though
	 * a code would have brought it back.
	 */
	public function testTheCardThatLeadsBackToTheCopyStandsAboveTheOneThatReplacesIt(): void {
		$print = $this->fetchable();
		self::fetched( array(), $print );
		$order = static function ( string $code ) use ( $print ): array {
			update_option( \AB_MCP_Sync_Pickup::OPTION_BOARD, array( 'pair' => $print, 'asked' => time(), 'code' => $code, 'unclear' => false, 'points_unclear' => false, 'at' => 0, 'board' => null, 'share_password' => '' ), false );
			$x = self::xpath( self::page() );
			self::assertSame( 1, $x->query( '//*[@id="ab-staging-place"]//button[normalize-space(.)="Make a staging copy"]' )->length, $code );
			self::assertSame( 'key' === $code || 'role' === $code ? 1 : 0, $x->query( '//section[@id="ab-copy-share"][@data-ab-lost]' )->length, $code );
			return array_map( static fn( $el ): string => $el->getAttribute( 'id' ) ?: $el->getAttribute( 'class' ), iterator_to_array( $x->query( '//div[@class="ab-main"]/*' ) ) );
		};
		foreach ( array( '', 'no_connection', 'no_answer' ) as $code ) {
			self::assertSame( array( 'ab-staging-place', 'ab-card ab-procard', 'ab-copy-share', 'ab-restore-points', 'ab-moreset ab-moreset--staging' ), $order( $code ), 'As it was: ' . $code );
		}
		foreach ( array( 'key', 'role' ) as $code ) {
			self::assertSame( array( 'ab-copy-share', 'ab-staging-place', 'ab-card ab-procard', 'ab-moreset ab-moreset--staging' ), $order( $code ), $code );
		}
	}

	/* ------------------------------------ a staging copy without its key */

	/** The staging copy, paired by the form or by the report of a copy an hour ago; what is wrong with its key. */
	private function keyless( string $source, string $how ): void {
		$this->on( 'staging' );
		$record                   = \AB_MCP_Settings::get( AB_MCP_Staging::KEY, array() );
		$record['pair']['source'] = $source;
		$record['pair']['at']     = time() - 3600;
		\AB_MCP_Settings::set( AB_MCP_Staging::KEY, $record );
		if ( 'there' === $how ) {
			// The report of a copy stores its key first, then the pair.
			update_option( \AB_MCP_Sync_Key::OPTION_SOURCE, array( 'created' => time() - 3600 ) + get_option( \AB_MCP_Sync_Key::OPTION_SOURCE ), false );
		} elseif ( 'gone' === $how ) {
			delete_option( \AB_MCP_Sync_Key::OPTION_SOURCE );
		} elseif ( 'no private part' === $how ) {
			delete_option( \AB_MCP_Sync_Key::OPTION_SECRET );
		} elseif ( 'spoilt' === $how ) {
			update_option( \AB_MCP_Sync_Key::OPTION_SOURCE, 'spoilt', false );
		} elseif ( 'unread' === $how ) {
			// The database does not answer for it: the cache reads as none, the row as an error.
			delete_option( \AB_MCP_Sync_Key::OPTION_SOURCE );
			require_once __DIR__ . '/support/wpdb-options-fake.php';
			$GLOBALS['wpdb']           = new \wpdb();
			$GLOBALS['wpdb']->unread[] = \AB_MCP_Sync_Key::OPTION_SOURCE;
		}
	}

	/** The cards of the page above «More settings», each with its id or class and its text. */
	private static function cards( DOMXPath $x ): array {
		$out = array();
		foreach ( $x->query( '//div[@class="ab-main"]/*[not(self::details)]' ) as $el ) {
			$out[ $el->getAttribute( 'id' ) ?: $el->getAttribute( 'class' ) ] = trim( (string) preg_replace( '/\s+/u', ' ', $el->textContent ) );
		}
		return $out;
	}

	public static function keysGone(): array {
		return array(
			'paired by the form'            => array( AB_MCP_Staging::SOURCE_FORM, 'gone' ),
			'on the first day of the copy'  => array( AB_MCP_Staging::SOURCE_COPY, 'gone' ),
			'its private part alone'        => array( AB_MCP_Staging::SOURCE_FORM, 'no private part' ),
		);
	}

	/**
	 * Prüft, one case for each: a staging copy whose key is missing says so on
	 * top of its page, with the button that makes it; after the click its
	 * pairing code stands in sight, not folded away.
	 * Sonst: the live site sends the person here, and the page says nothing
	 * of the key, or that the copy is connected, and sends them back.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'keysGone' )]
	public function testACopyWithoutItsKeySaysSoOnTopAndMakesItThere( string $source, string $how ): void {
		$this->fetchable();
		$this->keyless( $source, $how );
		$x     = self::xpath( self::page() );
		$cards = self::cards( $x );
		self::assertSame( 'ab-staging-place', array_key_first( $cards ) );
		self::assertSame( 'This staging site has no key yet. The production site takes changes over only from a staging site whose key a person confirmed there.Make the key', $cards['ab-staging-place'] );
		$form = $x->query( '//*[@id="ab-staging-place"]//form[@method="post"][.//button[normalize-space(.)="Make the key"]]' );
		self::assertSame( 1, $form->length );
		self::assertSame( 'ab_mcp_staging_key', $x->query( './/input[@name="action"]', $form->item( 0 ) )->item( 0 )->getAttribute( 'value' ) );

		$_REQUEST = $_POST = array( '_wpnonce' => $x->query( './/input[@name="_wpnonce"]', $form->item( 0 ) )->item( 0 )->getAttribute( 'value' ) );
		try {
			( new AB_MCP_Admin( self::registry() ) )->handle_staging_key();
			self::fail( 'The handler ended without an answer.' );
		} catch ( \AbTestExit $exit ) {
			self::assertStringEndsWith( 'page=alphabridge-staging&ab_notice=staging_key_made#ab-staging-trust', $exit->detail );
		}
		$_GET = array( 'ab_notice' => 'staging_key_made' );
		$x    = self::xpath( self::page() );
		$code = $x->query( '//*[@id="ab-staging-trust"]//button[@data-copy]' );
		self::assertSame( 1, $code->length );
		self::assertTrue( $code->item( 0 )->getAttribute( 'data-copy' ) === \AB_MCP_Sync_Key::pairing_code() );
		self::assertSame( 0, $x->query( 'ancestor::details[not(@open)]', $code->item( 0 ) )->length, 'In sight, nothing folded around it.' );
		self::assertStringNotContainsString( 'has no key yet', implode( ' ', self::cards( $x ) ) );
	}

	/**
	 * Prüft: a copy that has its key keeps its page as it was, on the first
	 * day the word that it is connected included; one whose key does not read
	 * is not said to have none.
	 * Sonst: the person makes a new key where the old one is fine, and the
	 * live site loses the copy.
	 */
	public function testACopyWithItsKeyOrOneThatDoesNotReadKeepsItsPage(): void {
		$this->fetchable();
		foreach ( array( 'there', 'spoilt', 'unread' ) as $how ) {
			$stores = $this->stores;
			foreach ( array( AB_MCP_Staging::SOURCE_FORM, AB_MCP_Staging::SOURCE_COPY ) as $source ) {
				$this->keyless( $source, $how );
				$cards = self::cards( self::xpath( self::page() ) );
				self::assertStringNotContainsString( 'Make the key', implode( ' ', $cards ), $how );
				self::assertStringNotContainsString( 'has no key yet', implode( ' ', $cards ), $how );
				self::assertSame( AB_MCP_Staging::SOURCE_COPY === $source ? 'This copy is connected to ' . self::LIVE . '. Open the Staging page there now, so pages are paired while both sites are still the same.Open the Staging page of the live site ↗ (opens in a new tab)' : null, $cards['ab-staging-place'] ?? null, $how );
			}
			$GLOBALS['wpdb'] = new \AbTestSyncWpdb();
			$this->here      = '';
			$this->stores    = $stores;
		}
	}

	/** What the person clicks on the first day of a copy: whether its key is gone before, the action. */
	public static function newKeys(): array {
		return array(
			'Make the key'  => array( 'gone', 'staging_key', 'staging_key_made' ),
			'Renew the key' => array( 'there', 'staging_key_renew', 'staging_key_renewed' ),
		);
	}

	/**
	 * Prüft, one case for each: on the first day of a copy, after a new key
	 * was made here, the pairing code its live site needs stands on top of its
	 * page, with the sentence that says where to paste it and the way there;
	 * not that the copy is connected. After that day the place is empty, as it
	 * was.
	 * Sonst: the copy says it is connected while its live site knows only its
	 * old key, and the code stands far below.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'newKeys' )]
	public function testACopyWithANewKeyShowsItsPairingCodeOnTopNotThatItIsConnected( string $how, string $action, string $notice ): void {
		$this->fetchable();
		$this->keyless( AB_MCP_Staging::SOURCE_COPY, $how );
		$old                       = \AB_MCP_Sync_Key::pairing_code();
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_REQUEST                  = $_POST = array( '_wpnonce' => 'nonce-ab_mcp_' . $action );
		try {
			( new AB_MCP_Admin( self::registry() ) )->{'handle_' . $action}();
			self::fail( 'The handler ended without an answer.' );
		} catch ( \AbTestExit $exit ) {
			self::assertStringEndsWith( 'page=alphabridge-staging&ab_notice=' . $notice . '#ab-staging-trust', $exit->detail );
		}
		$x     = self::xpath( self::page() );
		$cards = self::cards( $x );
		self::assertSame( 'ab-staging-place', array_key_first( $cards ) );
		self::assertSame( 'Copy this code and paste it on the live site ' . self::LIVE . ', on its page AlphaBridge → Staging, then click Save and fetch.CopyOpen the Staging page of the live site ↗ (opens in a new tab)', $cards['ab-staging-place'] );
		self::assertStringNotContainsString( 'This copy is connected to', implode( ' ', $cards ) );
		$code = $x->query( '//*[@id="ab-staging-place"]//button[@data-copy]' );
		self::assertSame( 1, $code->length );
		self::assertTrue( $code->item( 0 )->getAttribute( 'data-copy' ) === \AB_MCP_Sync_Key::pairing_code() && \AB_MCP_Sync_Key::pairing_code() !== $old, 'The code of the new key.' );
		self::assertSame( self::LIVE . '/?ab_mcp_open=staging', $x->query( '//*[@id="ab-staging-place"]//a' )->item( 0 )->getAttribute( 'href' ), 'Over the entry of the live site, wherever WordPress lies there.' );

		$record               = \AB_MCP_Settings::get( AB_MCP_Staging::KEY, array() );
		$record['pair']['at'] = time() - DAY_IN_SECONDS - 1;
		\AB_MCP_Settings::set( AB_MCP_Staging::KEY, $record );
		self::assertArrayNotHasKey( 'ab-staging-place', self::cards( self::xpath( self::page() ) ), 'For its first day.' );
	}

	/**
	 * Prüft: a copy that has just reported says that it is connected, also
	 * where its key and its pair were stored in the same second.
	 * Sonst: a fresh copy asks for a code its live site does not need.
	 */
	public function testACopyThatJustReportedSaysThatItIsConnected(): void {
		$this->fetchable();
		$this->keyless( AB_MCP_Staging::SOURCE_COPY, 'there' );
		foreach ( array( 0, 1 ) as $earlier ) {
			$at = AB_MCP_Staging::record()['pair']['at'];
			update_option( \AB_MCP_Sync_Key::OPTION_SOURCE, array( 'created' => $at - $earlier ) + get_option( \AB_MCP_Sync_Key::OPTION_SOURCE ), false );
			self::assertStringStartsWith( 'This copy is connected to ' . self::LIVE . '.', self::cards( self::xpath( self::page() ) )['ab-staging-place'] );
		}
	}

	/* --------------------------------------------- T7 on «Staging» */

	public function testAFreeSiteSeesTheCardProOnceAndAPaidOneDoesNot(): void {
		$x = self::xpath( self::page() );
		self::assertSame( 1, $x->query( '//*[contains(@class, "ab-procard")][not(ancestor::*[contains(@class, "ab-procard")])]' )->length, 'Once on «Staging» (red before: none).' );
		self::assertSame( 0, $x->query( '//section[@id="ab-staging-card"]//*[contains(@class, "ab-procard")]' )->length, 'Beside the card «Staging», not in it.' );
		$text = self::text( self::page() );
		self::assertStringContainsString( '$99/year', $text );
		self::assertStringContainsString( '$19/month', $text );
		foreach ( array( 'pro', 'agency', 'trial' ) as $edition ) {
			$GLOBALS['ab_test_filters'] = array();
			add_filter( 'ab_mcp_site_edition', static fn(): string => $edition );
			self::assertStringNotContainsString( 'ab-procard', self::page(), $edition );
		}
	}
}
