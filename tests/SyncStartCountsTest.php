<?php
/**
 * When a line of the state a staging copy began from is the base of a pair
 * (AB_MCP_Sync_Start::counts(), the one place that decides it), and which
 * settings get a pair at all (AB_MCP_Sync_Option_Schema::EVERYDAY).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Sync_Option_Schema;
use AB_MCP_Sync_Pickup;
use AB_MCP_Sync_Proposal;
use AB_MCP_Sync_Start;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/sync/class-sync-option-schema.php';
require_once __DIR__ . '/../includes/sync/class-sync-post-writer.php';
require_once __DIR__ . '/../includes/sync/class-sync-proposal.php';
require_once __DIR__ . '/../includes/sync/class-sync-pickup.php';
require_once __DIR__ . '/../includes/sync/class-sync-start.php';

final class SyncStartCountsTest extends TestCase {

	/** A line of an inventory. */
	private static function line( string $kind, array $identity, string $status = 'publish' ): array {
		return array( 'kind' => $kind, 'ref' => '7', 'identity' => $identity, 'post_status' => $status );
	}

	/** The line of the state for it, as AB_MCP_Sync_Start::of() reads it. */
	private static function was( array $line, ?string $hash = 'x', string $ref = '7' ): array {
		return AB_MCP_Sync_Start::is( $line ) + array( 'ref' => $ref, 'hash' => $hash, 'instances' => null );
	}

	public static function cases(): array {
		$page  = array( 'post_type' => 'page', 'post_name' => 'team', 'language' => 'de' );
		$part  = array( 'post_type' => 'wp_template_part', 'post_name' => 'header', 'theme' => 'eins' );
		$one   = self::line( 'post', $page );
		$named = self::line( 'post', $part );
		$with  = static fn( array $of, array $over, string $status = 'publish' ): array => self::line( 'post', $over + $of, $status );
		return array(
			'the same on both'                   => array( true, self::was( $one ), $one, $one ),
			'renamed on both'                    => array( true, self::was( $one ), $with( $page, array( 'post_name' => 'wir' ) ), $with( $page, array( 'post_name' => 'uns' ) ) ),
			'gone on the live site'              => array( true, self::was( $one ), $one, null ),
			'in the trash on the live site'      => array( true, self::was( $one ), $one, $with( $page, array( 'post_name' => 'team__trashed' ), 'trash' ) ),
			'gone on the copy'                   => array( false, self::was( $one ), null, $one ),
			'in the trash on the copy'           => array( false, self::was( $one ), $with( $page, array(), 'trash' ), $one ),
			'another type on the copy'           => array( false, self::was( $one ), $with( $page, array( 'post_type' => 'post' ) ), $one ),
			'another type on the live site'      => array( false, self::was( $one ), $one, $with( $page, array( 'post_type' => 'post' ) ) ),
			'another language on the live site'  => array( false, self::was( $one ), $one, $with( $page, array( 'language' => 'fr' ) ) ),
			'not read whole then'                => array( false, self::was( $one, null ), $one, $one ),
			'a type of a plugin'                 => array( false, self::was( $with( $page, array( 'post_type' => 'product' ) ) ), $with( $page, array( 'post_type' => 'product' ) ), null ),
			'a template part, the same'          => array( true, self::was( $named ), $named, $named ),
			'a template part, renamed'           => array( false, self::was( $named ), $with( $part, array( 'post_name' => 'kopf' ) ), $named ),
			'a template part, of another theme'  => array( false, self::was( $named ), $named, $with( $part, array( 'theme' => 'zwei' ) ) ),
			'a template part in the trash there' => array( true, self::was( $named ), $named, $with( $part, array( 'post_name' => 'header__trashed' ), 'trash' ) ),
		);
	}

	/**
	 * Prüft: the state is the base only where the copy still has the very
	 * object, and the live site has it as well or deleted it.
	 * Sonst: the copy writes over another object of the live site, or a page
	 * deleted there comes back.
	 */
	#[DataProvider( 'cases' )]
	public function testTheStateIsTheBaseOnlyOfTheSameObject( bool $counts, array $was, ?array $copy, ?array $live ): void {
		self::assertSame( $counts, AB_MCP_Sync_Start::counts( $was, $copy, $live ) );
	}

	/**
	 * Prüft: the front page of the copy is another page than that of the live
	 * site, and the two pages swapped their addresses on the copy: by its
	 * name the setting names the same page on both sites, by its number not,
	 * and the number counts.
	 * Sonst: the changed front page passes for the same and stays on the copy.
	 */
	public function testAFrontPageChangedWithSwappedAddressesIsNotTheSame(): void {
		$front = static fn( int $page ): array => array(
			'kind'     => 'option',
			'ref'      => 'page_on_front',
			'hash'     => hash( 'sha256', 'page_on_front ' . $page ),
			'mapped'   => hash( 'sha256', 'page_on_front start' ),
			'complete' => true,
			'places'   => array(),
		);
		self::assertTrue( AB_MCP_Sync_Proposal::alike( $front( 8 ), $front( 7 ) ), 'The case: the same by the name.' );
		self::assertFalse( AB_MCP_Sync_Start::alike( $front( 8 ), $front( 7 ), $front( 7 ) ) );
		self::assertTrue( AB_MCP_Sync_Start::alike( $front( 7 ), $front( 7 ), $front( 7 ) ) );
		self::assertFalse( AB_MCP_Sync_Start::alike( array( 'complete' => false ) + $front( 7 ), $front( 7 ), $front( 7 ) ), 'Not read whole.' );
		self::assertFalse( AB_MCP_Sync_Start::alike( $front( 7 ), null, $front( 7 ) ), 'Gone here.' );
	}

	/**
	 * Prüft: a page both sites gave a new image, each its own under the same
	 * new number: the same by the number and not by the name, so not the
	 * same. Unchanged on both sites since the copy was made, a page is the
	 * same without a form by the names; and so is one both sites changed to
	 * the same by the number and by the names.
	 * Sonst: the image of the copy stays there without a word; or a page
	 * nobody touched counts as changed on both.
	 */
	public function testTheSameNewNumberIsNoProofOfTheSameObject(): void {
		$page = static fn( string $hash, ?string $mapped ): array => array( 'kind' => 'post', 'ref' => '4', 'hash' => hash( 'sha256', $hash ), 'mapped' => $mapped, 'complete' => true );
		$was  = $page( 'image none', null );
		self::assertFalse( AB_MCP_Sync_Start::alike( $page( 'image 9', 'dort.jpg' ), $page( 'image 9', 'hier.jpg' ), $was ) );
		self::assertTrue( AB_MCP_Sync_Start::alike( $page( 'image none', null ), $page( 'image none', null ), $was ) );
		self::assertTrue( AB_MCP_Sync_Start::alike( $page( 'image 9', 'neu.jpg' ), $page( 'image 9', 'neu.jpg' ), $was ) );
		self::assertFalse( AB_MCP_Sync_Start::alike( $page( 'image 9', null ), $page( 'image 9', null ), $was ), 'Nothing says that they are.' );
	}

	/**
	 * Prüft: a setting a person sets in everyday work gets a pair; the form
	 * of the addresses, a setting of a plugin and a theme mod never; every
	 * name of the list is a setting the takeover knows.
	 * Sonst: what a tool that copies sites sets by itself goes live.
	 */
	public function testOnlySettingsOfEverydayWorkGetAPair(): void {
		$takes = static fn( string $name, string $kind = 'option' ): bool => AB_MCP_Sync_Pickup::takes( $kind, '', $name );
		self::assertSame( array( true, true ), array( $takes( 'blogdescription' ), $takes( 'page_on_front' ) ) );
		foreach ( array( 'permalink_structure', 'category_base', 'tag_base', 'blog_public', 'siteurl', 'home', 'wpstg_settings', 'auto_update_core_major' ) as $name ) {
			self::assertFalse( $takes( $name ), $name );
		}
		self::assertFalse( $takes( 'eins/header_textcolor', 'theme_mod' ) );
		self::assertSame( array(), array_diff( AB_MCP_Sync_Option_Schema::EVERYDAY, array_keys( AB_MCP_Sync_Option_Schema::CORE ) ) );
	}
}
