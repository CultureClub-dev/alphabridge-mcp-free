<?php
/**
 * The mail addresses at the domain of a staging copy («klick-mailadressen»):
 * a copy plugin that rewrites the address of the site rewrites «@domain» as
 * well, so the copy says info@staging.shop.example.com where the live site
 * says info@shop.example.com. Read on the copy and written on the live site
 * they are the addresses of the live site: only the whole domain, only in
 * that direction, in texts, blocks, serialized values and JSON; what one
 * side leaves alone the other leaves alone too. One rule for both
 * (AB_MCP_Sync_Canon::mail_cuts()), so the form the copy sends is the form
 * the live site reads after the write. Tags are read with the HTML API of
 * the core: tests/integration/PutLiveMailTest.php.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Sync_Canon;
use AB_MCP_Sync_Refs;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/sync/class-sync-refs.php';

final class SyncMailDomainTest extends TestCase {

	private const COPY = 'https://staging.shop.example.com';
	private const LIVE = 'https://www.shop.example.com';

	/** The context of the copy as its export reads it, or of the live site. */
	private static function ctx( bool $copy, string $from = self::COPY, string $to = self::LIVE ): array {
		$rule = $copy ? AB_MCP_Sync_Canon::mail_rule( $from, $to ) : null;
		return ( null === $rule ? array() : array( 'mail' => $rule ) ) + AB_MCP_Sync_Canon::context( array( $from, $to ), static fn() => false );
	}

	/** The form of a stored value, as JSON. */
	private static function form( string $raw, bool $copy ): string {
		$acc = AB_MCP_Sync_Canon::acc();
		return AB_MCP_Sync_Canon::encode( AB_MCP_Sync_Canon::value( $raw, self::ctx( $copy ), $acc, 'post', 'meta:x' ) );
	}

	/** The form of post content, as JSON. */
	private static function content_form( string $raw, bool $copy ): string {
		$acc = AB_MCP_Sync_Canon::acc();
		return AB_MCP_Sync_Canon::encode( AB_MCP_Sync_Refs::content( $raw, self::ctx( $copy ), $acc, 'post', 'c' ) );
	}

	private static function plan( string $from = self::COPY, string $to = self::LIVE ): array {
		return AB_MCP_Sync_Refs::plan( array(), array( $from => $to ) );
	}

	/* ------------------------------------------------------- the domain */

	public static function texts(): array {
		return array(
			'an address'                    => array( 'info@staging.shop.example.com', 'info@shop.example.com' ),
			'in a sentence'                 => array( 'Mail: info@staging.shop.example.com.', 'Mail: info@shop.example.com.' ),
			'two of them'                   => array( 'a@staging.shop.example.com, b@staging.shop.example.com;', 'a@shop.example.com, b@shop.example.com;' ),
			'in capitals'                   => array( 'Info@STAGING.Shop.Example.Com', 'Info@shop.example.com' ),
			'in guillemets'                 => array( '«info@staging.shop.example.com»', '«info@shop.example.com»' ),
			'a full stop and a guillemet'   => array( '«An info@staging.shop.example.com.»', '«An info@shop.example.com.»' ),
			'a full stop and a bracket'     => array( '(An info@staging.shop.example.com.)', '(An info@shop.example.com.)' ),
			'a bracket and a full stop'     => array( '(info@staging.shop.example.com).', '(info@shop.example.com).' ),
			'a comma'                       => array( 'An info@staging.shop.example.com, gern', 'An info@shop.example.com, gern' ),
			'at the end of a line'          => array( "info@staging.shop.example.com\r\ninfo@staging.shop.example.com.\n", "info@shop.example.com\r\ninfo@shop.example.com.\n" ),
			'before the end of a link'      => array( 'info@staging.shop.example.com</a>', 'info@shop.example.com</a>' ),
			'before a quote'                => array( '"info@staging.shop.example.com"', '"info@shop.example.com"' ),
			'before a dash'                 => array( 'info@staging.shop.example.com – Büro', 'info@shop.example.com – Büro' ),
			'„in low quotes“'               => array( '„info@staging.shop.example.com“', '„info@shop.example.com“' ),
			'with a query'                  => array( 'mailto:info@staging.shop.example.com?subject=Hallo', 'mailto:info@shop.example.com?subject=Hallo' ),
			'before an escape of an address' => array( 'mailto:a@staging.shop.example.com%2Cb@staging.shop.example.com', 'mailto:a@shop.example.com%2Cb@shop.example.com' ),
			'a domain under it'             => array( 'info@mail.staging.shop.example.com', null ),
			'with www.'                     => array( 'info@www.staging.shop.example.com', null ),
			'a longer domain'               => array( 'info@staging.shop.example.com.au', null ),
			'a domain that goes on'         => array( 'info@staging.shop.example.common info@staging.shop.example.com-x.example info@staging.shop.example.com_x', null ),
			'another domain'                => array( 'info@other.example.com', null ),
			'the domain of the live site'   => array( 'info@shop.example.com', null ),
			'a dot is a dot'                => array( 'info@stagingxshop.example.com', null ),
			'without an @'                  => array( 'staging.shop.example.com', null ),
		);
	}

	#[DataProvider( 'texts' )]
	public function testTheWholeDomainOfTheCopyIsReadAndWrittenAsThatOfTheLiveSite( string $copy, ?string $live ): void {
		$live    = $live ?? $copy;
		$plan    = self::plan();
		$changed = false;
		self::assertSame( $live, AB_MCP_Sync_Canon::text( $copy, self::ctx( true ) ), 'Read on the copy.' );
		self::assertSame( $live, AB_MCP_Sync_Refs::rewrite_text( $copy, $plan, array(), $changed ), 'Written on the live site.' );
		self::assertSame( $live !== $copy, $changed );
		self::assertSame( $copy, AB_MCP_Sync_Canon::text( $copy, self::ctx( false ) ), 'Read on the live site: as it stands there.' );
	}

	public static function sites(): array {
		return array(
			'ports and folders do not count'  => array( 'http://staging.example.com:8080/copy', 'https://example.com/shop', 'info@staging.example.com', 'info@example.com' ),
			'www. of the copy does not count' => array( 'https://www.staging.example.com', 'https://example.com', 'info@staging.example.com', 'info@example.com' ),
			'an address in capitals'          => array( 'https://Staging.Example.com', 'https://WWW.Example.com', 'info@staging.example.com', 'info@example.com' ),
			'a copy in a folder'              => array( 'https://example.com/staging', 'https://example.com', 'info@example.com', null ),
			'another port only'               => array( 'https://example.com:8443', 'https://example.com', 'info@example.com', null ),
			'www. only'                       => array( 'https://www.example.com', 'https://example.com', 'info@www.example.com info@example.com', null ),
			'a site without an address'       => array( '', 'https://example.com', 'info@example.com info@', null ),
			'a live site without an address'  => array( 'https://staging.example.com', '', 'info@staging.example.com', null ),
		);
	}

	#[DataProvider( 'sites' )]
	public function testTheDomainsComeFromTheAddressesOfTheTwoSites( string $from, string $to, string $copy, ?string $live ): void {
		$plan    = self::plan( $from, $to );
		$changed = false;
		self::assertSame( null === $live, null === AB_MCP_Sync_Canon::mail_rule( $from, $to ) );
		self::assertSame( $live ?? $copy, AB_MCP_Sync_Canon::text( $copy, self::ctx( true, $from, $to ) ) );
		self::assertSame( $live ?? $copy, AB_MCP_Sync_Refs::rewrite_text( $copy, $plan, array(), $changed ) );
		self::assertSame( null !== $live, $changed );
	}

	public static function international(): array {
		return array(
			'a domain in either spelling'     => array( 'https://staging.bücher.example.com', 'https://bücher.example.com', 'info@staging.xn--bcher-kva.example.com', 'info@xn--bcher-kva.example.com' ),
			'the umlauts in capitals'         => array( 'https://STAGING.BÜCHER.example.com', 'https://xn--bcher-kva.example.com', 'info@staging.xn--bcher-kva.example.com', 'info@xn--bcher-kva.example.com' ),
			'the two spellings of one'        => array( 'https://bücher.example.com', 'https://www.xn--bcher-kva.example.com', 'info@xn--bcher-kva.example.com', null ),
		);
	}

	#[DataProvider( 'international' )]
	#[RequiresPhpExtension( 'intl' )]
	public function testAnInternationalDomainIsOneInEitherSpelling( string $from, string $to, string $copy, ?string $live ): void {
		$this->testTheDomainsComeFromTheAddressesOfTheTwoSites( $from, $to, $copy, $live );
	}

	/* -------------------------------------------------------- the values */

	public static function values(): array {
		$mail = 'info@shop.example.com';
		$copy = 'info@staging.shop.example.com';
		$data = static fn( string $m ) => array( 'to' => $m, 'text' => 'Schreiben Sie an ' . $m . '.', 'n' => 3, 'list' => array( $m, 'x' ) );
		return array(
			'a text'                     => array( 'An ' . $copy . ' oder ' . self::COPY . '/kontakt/', 'An ' . $mail . ' oder ' . self::LIVE . '/kontakt/' ),
			'the address right after it' => array( $copy . ' ' . self::COPY . ' ' . $copy, $mail . ' ' . self::LIVE . ' ' . $mail ),
			'a serialized value'         => array( serialize( $data( $copy ) ), serialize( $data( $mail ) ) ),
			'one inside another'         => array( serialize( array( 'in' => serialize( $data( $copy ) ) ) ), serialize( array( 'in' => serialize( $data( $mail ) ) ) ) ),
			'JSON as WordPress writes it' => array( (string) json_encode( $data( $copy ) ), (string) json_encode( $data( $mail ) ) ),
			'JSON in a serialized value' => array( serialize( array( 'j' => (string) json_encode( $data( $copy ) ) ) ), serialize( array( 'j' => (string) json_encode( $data( $mail ) ) ) ) ),
		);
	}

	#[DataProvider( 'values' )]
	public function testAValueStaysValidAndTheFormOfTheCopyIsThatOfWhatIsWritten( string $copy, string $live ): void {
		$plan    = self::plan();
		$changed = false;
		$written = AB_MCP_Sync_Refs::rewrite_value( $copy, $plan, $changed );
		self::assertSame( $live, $written );
		self::assertTrue( $changed );
		self::assertSame( array(), $plan['missing'] );
		self::assertSame( self::form( $written, false ), self::form( $copy, true ), 'What the copy sends is what the live site reads after the write.' );
	}

	public function testBlocksAreWrittenByTheirAttributesAndTheirText(): void {
		$content = static fn( string $m ) => '<!-- wp:acme/contact {"mail":"' . $m . '","link":"mailto:' . $m . '","deep":{"to":["' . $m . '"]}} -->' . "\nMail: " . $m . "\n" . '<!-- /wp:acme/contact -->' . "\n\n" . 'Klassisch: ' . $m;
		$copy    = $content( 'info@staging.shop.example.com' );
		$live    = $content( 'info@shop.example.com' );
		$out     = AB_MCP_Sync_Refs::rewrite_content( $copy, self::plan() );
		self::assertSame( array( $live, true, array() ), array( $out['content'], $out['changed'], $out['missing'] ) );
		self::assertSame( self::content_form( $live, false ), self::content_form( $copy, true ) );
		self::assertNotSame( self::content_form( $live, false ), self::content_form( $copy, false ), 'Without the direction the two differ.' );
	}

	public function testBothSitesTakeTheSameOfTwoHitsThatOverlap(): void {
		// A copy in a folder that is named like an account of its host.
		$from = 'https://preview.example.com/anna@preview.example.com';
		$to   = 'https://example.com';
		$raw  = $from . '/kontakt/ anna@preview.example.com';
		$live = $to . '/kontakt/ anna@example.com';
		$plan = self::plan( $from, $to );
		$done = false;
		self::assertSame( $live, AB_MCP_Sync_Refs::rewrite_text( $raw, $plan, array(), $done ) );
		self::assertSame( AB_MCP_Sync_Canon::text( $live, self::ctx( false, $from, $to ) ), AB_MCP_Sync_Canon::text( $raw, self::ctx( true, $from, $to ) ) );
	}

	/* ------------------------------------------------------ the limits */

	public static function untouched(): array {
		$copy = 'info@staging.shop.example.com';
		return array(
			'JSON nobody of the core writes so' => array( "{ \"mail\" : \"$copy\" }" ),
			'a key of a serialized array'       => array( serialize( array( $copy => 'x' ) ) ),
			'a serialized value in JSON'        => array( (string) json_encode( array( 'set' => serialize( array( 'to' => $copy ) ) ) ) ),
			'umlauts in the address itself'     => array( 'info@staging.bücher.example.com' ),
			'a key of JSON'                     => array( (string) json_encode( array( $copy => 'x' ) ) ),
		);
	}

	#[DataProvider( 'untouched' )]
	public function testWhatTheWriteLeavesAloneTheReadLeavesAloneToo( string $raw ): void {
		$plan    = self::plan();
		$changed = false;
		self::assertSame( $raw, AB_MCP_Sync_Refs::rewrite_value( $raw, $plan, $changed ) );
		self::assertSame( self::form( $raw, false ), self::form( $raw, true ) );
	}

	public static function untouched_blocks(): array {
		$copy = 'info@staging.shop.example.com';
		return array(
			'the term objects of a block'      => array( '<!-- wp:latest-posts {"categories":[{"id":0,"value":"' . $copy . '"}]} /-->' ),
			'a serialized value in a block'    => array( '<!-- wp:acme/form ' . json_encode( array( 'set' => serialize( array( 'to' => $copy ) ) ) ) . ' /-->' ),
		);
	}

	#[DataProvider( 'untouched_blocks' )]
	public function testWhatTheWriteOfABlockLeavesAloneTheReadLeavesAloneToo( string $raw ): void {
		self::assertSame( $raw, AB_MCP_Sync_Refs::rewrite_content( $raw, self::plan() )['content'] );
		self::assertSame( self::content_form( $raw, false ), self::content_form( $raw, true ) );
	}

	public function testTheLiveSiteHasNoTraceOfTheRule(): void {
		// Its context makes the print of its index of identities.
		self::assertArrayNotHasKey( 'mail', AB_MCP_Sync_Canon::context( array( self::LIVE, self::COPY ) ) );
		self::assertSame( 'canon/1', AB_MCP_Sync_Canon::VERSION );
	}
}
