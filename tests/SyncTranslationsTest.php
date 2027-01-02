<?php
/**
 * AB_MCP_Sync_Translations: which texts of a table of TranslatePress are in the
 * list of a bundle, and which of them go (no WordPress, no database but the
 * stand-in of the rows read).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Sync_Canon;
use AB_MCP_Sync_Decision;
use AB_MCP_Sync_Import;
use AB_MCP_Sync_Translations;
use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/sync/class-sync-import.php';
require_once dirname( __DIR__ ) . '/includes/sync/class-sync-export.php';
require_once dirname( __DIR__ ) . '/includes/sync/class-sync-db-kinds.php';
require_once dirname( __DIR__ ) . '/includes/sync/class-sync-translations.php';
require_once dirname( __DIR__ ) . '/includes/sync/class-sync-decision.php';

if ( ! function_exists( 'trp_sanitize_string' ) ) {
	/** As TranslatePress 3.4.5 cleans a translation: no script, no octets. */
	function trp_sanitize_string_of_the_case( $text ) {
		return trim( (string) preg_replace( array( '/<script\b[^>]*>(.*?)<\/script>/is', '/%[a-f0-9]{2}/i' ), '', (string) $text ) );
	}
	eval( 'function trp_sanitize_string( $text ) { return \AlphaBridge\Tests\trp_sanitize_string_of_the_case( $text ); }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- the function of the plugin, in the global namespace.
}

final class SyncTranslationsTest extends TestCase {

	/** A row of the table. */
	private static function row( string $original, ?string $translated, int $status = 2, ?int $block = 0 ): array {
		return array( 'id' => '1', 'original' => $original, 'translated' => $translated, 'status' => (string) $status, 'block_type' => null === $block ? null : (string) $block );
	}

	private static function key( string $original ): string {
		return substr( md5( $original ), 0, 16 );
	}

	/** What the list says of the rows: the values of the texts, h for one that never goes, and the originals that go. */
	private static function of( array $rows, bool $copy = true ): array {
		$is = AB_MCP_Sync_Translations::listed( $rows, AB_MCP_Sync_Canon::context( array( 'https://live.test', 'https://copy.test' ) ) + ( $copy ? array( 'copy' => true ) : array() ) );
		return array( array_map( static fn( string $one ): string => AB_MCP_Sync_Translations::held( $one ) ? 'h' : $one, $is['texts'] ), array_values( $is['pairs'] ) );
	}

	/** Prüft: one a person translated goes, by the hash of its translation; a machine's, a similar one's, an open and an emptied one are in no list. */
	public function testOnlyWhatAPersonTranslatedIsInTheList(): void {
		self::assertSame( array( array( self::key( 'Bank' ) => substr( md5( 'bench' ), 0, 8 ) ), array( array( 'Bank', 'bench' ) ) ), self::of( array( self::row( 'Bank', 'bench' ), self::row( 'Haus', 'house', 1 ), self::row( 'Dach', 'roof', 3 ), self::row( 'Tür', null, 0 ), self::row( 'Tor', '', 2 ) ) ) );
		self::assertSame( array( array( self::key( 'Bank' ) => substr( md5( 'bench' ), 0, 8 ) ), array( array( 'Bank', 'bench' ) ) ), self::of( array( self::row( 'Bank', 'bench', 2, null ) ) ), 'a row without a type of block' );
	}

	/** Prüft: «Bank» and «bank» are two texts, though the database takes them for one. */
	public function testGreatAndSmallLettersAreTwoTexts(): void {
		self::assertCount( 2, self::of( array( self::row( 'Bank', 'bench' ), self::row( 'bank', 'bank' ) ) )[1] );
	}

	/** Prüft: what never goes is in the list all the same, so that nobody takes it for a text without a translation. */
	public function testWhatNeverGoesIsHeld(): void {
		$long = str_repeat( 'a', AB_MCP_Sync_Translations::LONGEST + 1 );
		foreach ( array(
			'a block'               => array( self::row( 'Bank', 'bench', 2, 1 ) ),
			'a block once'          => array( self::row( 'Bank', 'bench', 2, 2 ) ),
			'a block beside it'     => array( self::row( 'Bank', 'bench' ), self::row( 'Bank', null, 0, 1 ) ),
			'twice by hand'         => array( self::row( 'Bank', 'bench' ), self::row( 'Bank', 'bank' ) ),
			'an address'            => array( self::row( 'Mehr auf https://x.test/bank', 'more' ) ),
			'a path'                => array( self::row( '/bank/', '/bench/' ) ),
			'an anchor'             => array( self::row( '#bank', '#bench' ) ),
			'a mail address'        => array( self::row( 'mailto:bank@x.test', 'mailto:bench@x.test' ) ),
			'a number to call'      => array( self::row( 'tel:+41441234567', 'tel:+41441234568' ) ),
			'too long'              => array( self::row( $long, 'a' ) ),
			'cleaned by the plugin' => array( self::row( 'Bank', 'bench %20 here' ) ),
			'no UTF-8'              => array( self::row( "Ban\xff", 'bench' ) ),
		) as $case => $rows ) {
			$is = self::of( $rows );
			self::assertSame( array( array( 'h' ), array() ), array( array_values( $is[0] ), $is[1] ), $case );
		}
		self::assertCount( 1, self::of( array( self::row( 'Hotel: Zimmer frei', 'Hotel: vacancies' ) ) )[1], 'a word that ends in tel' );
	}

	/** Prüft: a text with a key of a service is in no list of the copy, its neighbours are; on the live site it is held, so that the copy never replaces it. */
	public function testATextWithACredentialLeavesTheCopyNowhere(): void {
		$secret = 'sk_live_' . '51HxYzAbCdEfGhIjKlMnOpQrStUvWxYz';
		$rows   = array( self::row( 'Bank', 'bench' ), self::row( 'Schlüssel', $secret ), self::row( 'Haus', 'house' ) );
		$is     = self::of( $rows );
		self::assertSame( array( 2, 2 ), array( count( $is[0] ), count( $is[1] ) ) );
		self::assertStringNotContainsString( $secret, serialize( $is ) );
		self::assertSame( 'h', self::of( $rows, false )[0][ self::key( 'Schlüssel' ) ] );
		// What two say only together is asked as well: the name of a key and its value.
		self::assertSame( array( array(), array() ), self::of( array( self::row( 'Token', 'abc123def456' ) ) ) );
	}

	/** Prüft: the list reads back as it was written, also with keys of digits alone; any other is none. */
	public function testTheListReadsBackOrIsNone(): void {
		$texts = array( '1234567890123456' => 'x1234567', '0123456789abcdef' => '89abcdef', 'ffffffffffffffff' => '00000000' );
		$list  = AB_MCP_Sync_Translations::packed( $texts );
		ksort( $texts, SORT_STRING );
		self::assertSame( $texts, AB_MCP_Sync_Translations::unpacked( $list ) );
		self::assertSame( array(), AB_MCP_Sync_Translations::unpacked( '' ) );
		foreach ( array( substr( $list, 1 ), $list . $list, strtoupper( $list ), substr( $list, 24 ) . substr( $list, 0, 24 ), str_repeat( '?', 24 ), null, array() ) as $other ) {
			self::assertNull( AB_MCP_Sync_Translations::unpacked( $other ) );
		}
	}

	/** Prüft: a ref names a bundle of a language and nothing else. */
	public function testARefNamesABundle(): void {
		$ref = AB_MCP_Sync_Translations::ref( 'de_DE', 'en_US', 'a' );
		self::assertSame( array( 'main' => 'de_DE', 'language' => 'en_US', 'bundle' => 'a' ), AB_MCP_Sync_Translations::of( $ref ) );
		foreach ( array( $ref . 'b', $ref . "\n", 'polylang/de_DE/en_US/a', 'translatepress-multilingual/de_DE/../a', 7, null ) as $other ) {
			self::assertNull( AB_MCP_Sync_Translations::of( $other ) );
		}
	}

	/** Prüft: the package of a copy is taken with the list on a line of this kind, and refused with it on another, with a list that is none, or with a ref its identity does not name. */
	public function testALineOfAPackageHasAListOnlyWhereItIsOne(): void {
		$line   = array( 'kind' => 'translations', 'ref' => AB_MCP_Sync_Translations::ref( 'de_DE', 'en_US', 'a' ), 'status' => 'z8', 'locks' => array(), 'identity' => array( 'plugin' => 'translatepress-multilingual', 'main' => 'de_DE', 'language' => 'en_US', 'bundle' => 'a', 'machine' => false ), 'texts' => str_repeat( 'a', 24 ) );
		$shaped = static fn( array $with ): bool => ( new \ReflectionMethod( AB_MCP_Sync_Import::class, 'line_shaped' ) )->invoke( null, $with + $line );
		self::assertTrue( $shaped( array() ) );
		self::assertFalse( $shaped( array( 'texts' => 'bench' ) ) );
		self::assertFalse( $shaped( array( 'ref' => AB_MCP_Sync_Translations::ref( 'de_DE', 'en_US', 'b' ) ) ) );
		self::assertFalse( $shaped( array( 'kind' => 'option', 'ref' => 'blogname', 'identity' => array( 'name' => 'blogname' ) ) ) );
	}

	/** Prüft: a copy names them only while it answers an order that announced them; the live site always reads its own. */
	public function testACopyNamesThemOnlyToALiveSiteThatTakesThem(): void {
		$copy = array( 'ctx' => array( 'copy' => true ) );
		$told = static fn(): array => array( AB_MCP_Sync_Translations::told( $copy ), AB_MCP_Sync_Translations::told( array( 'ctx' => array() ) ) );
		self::assertSame( array( false, true ), $told() );
		self::assertSame( array( true, true ), AB_MCP_Sync_Translations::for_order( true, $told ) );
		self::assertSame( array( false, true ), AB_MCP_Sync_Translations::for_order( '1', $told ) );
		self::assertSame( array( false, true ), $told() );
	}

	/** Prüft: what becomes of a text says what each site did to it since both began: only the work of a person on the copy goes, and never over what this site did itself. */
	public function testWhatBecomesOfEachText(): void {
		list( $a, $b, $c, $x, $y ) = array( 'aaaaaaaa', 'bbbbbbbb', 'cccccccc', 'x1111111', 'x2222222' );
		foreach ( array(
			'new, and nobody had one here'             => array( $b, null, null, 'goes' ),
			'changed, and this site has it as it was'  => array( $b, $a, $a, 'goes' ),
			'changed, and this site changed it'        => array( $b, $c, $a, 'stays' ),
			'changed, and this site emptied it'        => array( $b, null, $a, 'stays' ),
			'new, and this site has another by now'    => array( $b, $c, null, 'stays' ),
			'nobody knows what it began as'            => array( $b, $a, '????????', 'stays' ),
			'nobody knows, and this site has none'     => array( $b, null, '????????', 'stays' ),
			'the same on both'                         => array( $b, $b, $a, null ),
			'not touched, changed here'                => array( $a, $c, $a, null ),
			'not touched, emptied here'                => array( $a, null, $a, null ),
			'removed on the copy'                      => array( null, $a, $a, null ),
			'never goes, new on the copy'              => array( $x, null, null, 'held' ),
			'never goes here'                          => array( $b, $x, $x, 'held' ),
			'never goes, not touched'                  => array( $x, $y, $x, null ),
		) as $case => $of ) {
			$lists = array_map( static fn( $value ): array => null === $value ? array() : array( '1234567890123456' => $value ), array_slice( $of, 0, 3 ) );
			self::assertSame( null === $of[3] ? array() : array( 1234567890123456 => $of[3] ), AB_MCP_Sync_Translations::compare( ...$lists ), $case );
		}
	}

	/** Prüft: what is the same on both is what they begin from, also where both have none; the rest stays as it was, and without one of before a text that differs is unknown. */
	public function testWhatBothBeganFromFollowsWhatIsTheSame(): void {
		$copy = array( 'same' => 'aaaaaaaa', 'other' => 'bbbbbbbb', 'new' => 'cccccccc', 'open' => 'dddddddd' );
		$live = array( 'same' => 'aaaaaaaa', 'other' => 'eeeeeeee', 'here' => 'ffffffff' );
		$open = static fn( string $key ): bool => 'open' === $key;
		$is   = AB_MCP_Sync_Translations::began( $copy, $live, null, $open );
		ksort( $is );
		self::assertSame( array( 'open' => '????????', 'other' => '????????', 'same' => 'aaaaaaaa' ), $is );
		self::assertSame( array( 'other' => 'stays', 'new' => 'goes', 'open' => 'stays' ), AB_MCP_Sync_Translations::compare( $copy, $live, $is ) );
		// With one of before, nobody asks for the open ones, and what both lost is forgotten.
		$is = AB_MCP_Sync_Translations::began( $copy, $live, array( 'same' => '00000000', 'other' => 'eeeeeeee', 'gone' => '11111111' ), static fn() => self::fail( 'asked' ) );
		ksort( $is );
		self::assertSame( array( 'other' => 'eeeeeeee', 'same' => 'aaaaaaaa' ), $is );
		self::assertSame( array( 'other' => 'goes', 'new' => 'goes', 'open' => 'goes' ), AB_MCP_Sync_Translations::compare( $copy, $live, $is ) );
	}

	/** A line of a bundle, or a pair of it. */
	private static function side( array $texts, bool $pair = false ): array {
		$ref  = AB_MCP_Sync_Translations::ref( 'de_DE', 'en_US', '1' );
		$list = AB_MCP_Sync_Translations::packed( $texts );
		return $pair
			? array( 'id' => 7, 'kind' => 'translations', 'live_ref' => $ref, 'staging_ref' => $ref, 'state' => 'active', 'canon' => AB_MCP_Sync_Canon::VERSION, 'base_live' => hash( 'sha256', 'l' ), 'base_staging' => hash( 'sha256', 's' ), 'base_origin' => 'clone', 'override' => null, 'last_run' => null, 'base_extra' => array( 'texts' => $list ) )
			: array( 'kind' => 'translations', 'ref' => $ref, 'status' => 'z8', 'locks' => array(), 'complete' => true, 'canon' => AB_MCP_Sync_Canon::VERSION, 'hash' => hash( 'sha256', $list ), 'identity' => array( 'plugin' => 'translatepress-multilingual', 'main' => 'de_DE', 'language' => 'en_US', 'bundle' => '1', 'machine' => false ), 'refs' => array(), 'texts' => $list );
	}

	/** Prüft: in the report a bundle is taken over where a text goes and never a choice; it says how many go and stay, with three keys at most; one only a single site names is no entry, for nothing was removed. */
	public function testTheReportTakesABundleWhereATextGoes(): void {
		$keys   = array_map( static fn( int $i ): string => '100000000000000' . $i, range( 0, 5 ) );
		$copy   = array_fill_keys( $keys, 'aaaaaaaa' );
		$live   = array_fill_keys( array_slice( $keys, 1, 4 ), 'bbbbbbbb' ) + array( $keys[5] => 'x1111111' );
		$report = static fn( array $s, array $l, array $pair ): array => array_map( static fn( array $one ): array => array( $one['action'], $one['result'], $one['texts'] ?? null, $one['locks'] ?? array() ), AB_MCP_Sync_Decision::report( $s, $l, array( $pair ), static fn(): bool => true )['entries'] );
		self::assertSame( array( array( 'take_over', 'changed_on_staging', array( 'goes' => 1, 'stays' => 4, 'held' => 1, 'keys' => array_slice( $keys, 1, 3 ) ), array() ) ), $report( array( self::side( $copy ) ), array( self::side( $live ) ), self::side( array(), true ) ) );
		self::assertSame( array( array( 'none', 'equal', array( 'goes' => 0, 'stays' => 0, 'held' => 0, 'keys' => array() ), array() ) ), $report( array( self::side( $copy ) ), array( self::side( $live ) ), self::side( $copy, true ) ) );
		self::assertSame( array(), $report( array(), array( self::side( $live ) ), self::side( $live, true ) ) );
		self::assertSame( array(), $report( array( self::side( $copy ) ), array(), self::side( $live, true ) ) );
	}

	/** Prüft: whether the copy has translations in a language this site has no bundle of, also those of a machine; nothing where it sends none at all. */
	public function testALanguageOnlyTheCopyHasIsFound(): void {
		$here  = self::side( array() );
		$there = static fn( array $texts, bool $machine ): array => array( 'ref' => AB_MCP_Sync_Translations::ref( 'de_DE', 'fr_FR', '1' ), 'identity' => array( 'machine' => $machine ) ) + self::side( $texts );
		$text  = array( '1000000000000000' => 'aaaaaaaa' );
		self::assertNull( AB_MCP_Sync_Translations::lacking( array( array( 'kind' => 'post', 'ref' => '7' ) ), array( $here ) ) );
		self::assertFalse( AB_MCP_Sync_Translations::lacking( array( self::side( $text ), $there( array(), false ) ), array( $here ) ) );
		self::assertTrue( AB_MCP_Sync_Translations::lacking( array( self::side( $text ), $there( $text, false ) ), array( $here ) ) );
		self::assertTrue( AB_MCP_Sync_Translations::lacking( array( self::side( $text ), $there( array(), true ) ), array( $here ) ) );
	}
}
