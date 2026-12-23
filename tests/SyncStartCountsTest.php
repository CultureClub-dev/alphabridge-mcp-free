<?php
/**
 * When a line of the state a staging copy began from is the base of a pair
 * (AB_MCP_Sync_Start::counts(), the one place that decides it), what a
 * person removed on the copy (removed(), the one place that says it), and which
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
require_once __DIR__ . '/../includes/sync/class-sync-db-kinds.php';
require_once __DIR__ . '/../includes/sync/class-sync-report.php';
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
	 * What a report says was removed: kind and ref of each.
	 *
	 * @param array[]  $was    Lines of the state, or of the bases of the pairs.
	 * @param array[]  $copy   The lines of the copy.
	 * @param array[]  $live   The lines of the live site.
	 * @param array    $unread What the package of the copy says beside «read whole» of kind:subtype; null: it does not name it.
	 * @param string[] $paired The refs on the live site a pair says, each with the ref on the copy.
	 */
	private static function removed( array $was, array $copy, array $live, array $unread = array(), array $paired = array() ): array {
		$had = array();
		foreach ( $was as $one ) {
			$had[ $one['kind'] . "\0" . $one['ref'] ] = array( 'ref' => (string) ( $paired[ $one['ref'] ] ?? $one['ref'] ), 'hash' => $one['hash'], 'paired' => isset( $paired[ $one['ref'] ] ) );
		}
		$complete = array();
		foreach ( $unread + array_fill_keys( array( 'post:page', 'post:post', 'post:product', 'post:wp_template', 'attachment:attachment', 'menu_item:', 'menu:nav_menu', 'term:category', 'widget_area:', 'custom_css:', 'option:' ), true ) as $key => $whole ) {
			$complete += null === $whole ? array() : array( str_replace( ':', "\0", $key ) => $whole );
		}
		return array_keys( AB_MCP_Sync_Start::removed( $had, array( 'lines' => $copy, 'complete' => $complete, 'whole' => array_fill_keys( array( 'post', 'attachment', 'menu', 'term', 'widget_area', 'custom_css', 'option' ), true ) ), $live ) );
	}

	/**
	 * Prüft: a page, a post, an image, a menu and its item the copy has no
	 * more, and a page in the trash there, were removed on the copy, by the
	 * state it began from and by their pairs alike. A changeset of the
	 * Customizer, withheld on every copy whose Customizer was used, changes
	 * nothing of it. By its pair also the last one of its type, one with
	 * another number there, and a page changed on the live site since: that
	 * it was on the copy, and is the same one here, its pair says.
	 * Sonst: the person removed it and reads nothing of it.
	 */
	public function testWhatTheCopyHasNoMoreWasRemovedThere(): void {
		$page = self::whole( 'post', array( 'post_type' => 'page', 'post_name' => 'team' ) );
		$all  = array(
			$page,
			array( 'ref' => '8' ) + self::whole( 'post', array( 'post_type' => 'post', 'post_name' => 'neues' ) ),
			array( 'ref' => '9' ) + self::whole( 'attachment', array( 'post_type' => 'attachment', 'file' => '2026/12/haus.jpg' ) ),
			array( 'ref' => '10' ) + self::whole( 'menu_item', array( 'menus' => array( 3 ) ) ),
			array( 'ref' => '3' ) + self::whole( 'menu', array( 'taxonomy' => 'nav_menu', 'slug' => 'haupt' ) ),
		);
		$was  = array_map( static fn( array $line ): array => self::was( $line, 'x', $line['ref'] ), $all );
		$gone = array( 'post|7', 'post|8', 'attachment|9', 'menu_item|10', 'menu|3' );
		$pair = array( '7' => '7', '8' => '8', '9' => '9', '10' => '10', '3' => '3' );
		$css  = array( 'post:customize_changeset' => false );
		foreach ( array( 'the state' => array(), 'its pair' => $pair ) as $by => $paired ) {
			self::assertSame( $gone, self::removed( $was, array(), $all, $css, $paired ), $by );
			self::assertSame( $gone, self::removed( $was, array( array( 'post_status' => 'trash' ) + $page ), $all, $css, $paired ), $by );
		}
		self::assertSame( array( 'post|7' ), self::removed( array( $was[0] ), array(), array( $page ), array( 'post:page' => null ), $pair ), 'The last page.' );
		self::assertSame( array( 'post|7' ), self::removed( array( $was[0] ), array( $page ), array( $page ), array(), array( '7' => '70' ) ), 'Its number there is another page of the copy.' );
		self::assertSame( array( 'post|7' ), self::removed( array( $was[0] ), array(), array( array( 'hash' => 'y' ) + $page ), array(), $pair ), 'Changed here.' );
	}

	/** A line of an inventory that was read whole. */
	private static function whole( string $kind, array $identity, string $status = 'publish' ): array {
		return self::line( $kind, $identity, $status ) + array( 'complete' => true, 'hash' => 'x' );
	}

	public static function kept(): array {
		$page  = array( 'post_type' => 'page', 'post_name' => 'team' );
		$one   = self::whole( 'post', $page );
		$was   = self::was( $one );
		$image = self::whole( 'attachment', array( 'post_type' => 'attachment', 'file' => 'haus.jpg' ) );
		$held  = static fn( string $kind ): array => array( array( 'kind' => $kind, 'held' => 'credential_name', 'ref_sha256' => hash( 'sha256', '"7"' ) ) );
		$other = static fn( string $kind, array $identity ): array => array( self::was( self::whole( $kind, $identity ) ), array(), self::whole( $kind, $identity ) );
		$cases = array(
			'there on the copy'                  => array( $was, array( $one ), $one ),
			'there with another address'         => array( $was, array( array( 'identity' => array( 'post_name' => 'unser-team' ) + $page, 'hash' => 'z' ) + $one ), $one ),
			'a kind not read whole'              => array( $was, array(), $one, array( 'post:page' => false ) ),
			'maybe a post withheld there'        => array( $was, array(), $one, array( 'post:post' => false ) ),
			'held there for a credential'        => array( $was, $held( 'post' ), $one ),
			'held there as another kind'         => array( $was, $held( 'attachment' ), $one ),
			'locked there'                       => array( $was, array( array( 'locks' => array( array( 'key' => 'post:locked' ) ) ) + $one ), $one ),
			'not readable there'                 => array( $was, array( array( 'identity' => array(), 'complete' => false, 'hash' => null, 'post_status' => null ) + $one ), $one ),
			'an auto-draft there'                => array( $was, array( array( 'post_status' => 'auto-draft' ) + $one ), $one ),
			'an image without its file'          => array( self::was( $image ), array( array( 'locks' => array( array( 'key' => 'attachment:missing_file' ) ) ) + $image ), $image ),
			'another image on the live site'     => array( self::was( $image ), array(), array( 'hash' => 'y' ) + $image ),
			'another kind with its number'       => array( $was, array( $image ), $one ),
			'another type with its number'       => array( $was, array( self::whole( 'post', array( 'post_type' => 'product' ) + $page, 'trash' ) ), $one ),
			'in the trash on the live site too'  => array( $was, array(), array( 'post_status' => 'trash' ) + $one ),
			'gone on the live site too'          => array( $was, array(), null ),
			'not readable on the live site'      => array( $was, array(), array( 'complete' => false ) + $one ),
			'a template'                         => $other( 'post', array( 'post_type' => 'wp_template', 'post_name' => 'home' ) ),
			'a type of a plugin'                 => $other( 'post', array( 'post_type' => 'product', 'post_name' => 'home' ) ),
			'a category'                         => $other( 'term', array( 'taxonomy' => 'category', 'slug' => 'neues' ) ),
			'a widget area'                      => $other( 'widget_area', array( 'name' => 'sidebar-1' ) ),
			'the additional CSS'                 => $other( 'custom_css', array( 'name' => 'eins' ) ),
			'a setting'                          => $other( 'option', array( 'name' => 'blogname' ) ),
		);
		$out   = array();
		foreach ( $cases as $case => $of ) {
			$out[ $case ]                 = $of;
			$out[ $case . ', by a pair' ] = $of + array( 3 => array(), 4 => array( '7' => '7' ) );
		}
		return $out + array(
			'not read whole then'            => array( self::was( $one, null ), array(), $one ),
			'changed on the live site since' => array( $was, array(), array( 'hash' => 'y' ) + $one ),
			'a type the package never names' => array( $was, array(), $one, array( 'post:page' => null ) ),
		);
	}

	/**
	 * Prüft, one case for each: what the copy only did not say, or says
	 * otherwise, never counts as removed there.
	 * Sonst: the person removes on the live site what the copy still has.
	 */
	#[DataProvider( 'kept' )]
	public function testWhatIsNotProvenRemovedIsNot( array $was, array $copy, ?array $live, array $unread = array(), array $paired = array() ): void {
		self::assertSame( array(), self::removed( array( $was ), $copy, null === $live ? array() : array( $live ), $unread, $paired ) );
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
	 * After the reading of the ways it fails on #227. Prüft: of an image
	 * whose file the copying tool left out this site reads nothing a second
	 * time, as the copy sends it: the list of its files is part of its form,
	 * so it could never be the same.
	 * Sonst: red at 988a5326, on a copy without the files of its uploads the
	 * first fetching reads every image of the live site twice.
	 */
	public function testAnImageWithoutItsFileOnTheCopyIsNotReadAsSent(): void {
		$image = self::whole( 'attachment', array( 'post_type' => 'attachment', 'file' => 'haus.jpg' ) );
		$copy  = array( 'hash' => 'y', 'locks' => array( array( 'key' => 'attachment:missing_file' ) ) ) + $image;
		$asks  = static fn( array $copy ): array => ( new \ReflectionMethod( AB_MCP_Sync_Pickup::class, 'to_ask' ) )->invoke(
			null,
			array( array( 'kind' => 'attachment', 'live' => array( 'ref' => '7' ), 'was' => self::was( $image ) ) ),
			array( 's' => array( "attachment\0" . '7' => $copy ), 'l' => array( "attachment\0" . '7' => $image ) )
		);
		self::assertSame( array(), $asks( $copy ) );
		self::assertSame( array( array( 'kind' => 'attachment', 'ref' => '7' ) ), $asks( array( 'locks' => array() ) + $copy ), 'One with its file is read.' );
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
