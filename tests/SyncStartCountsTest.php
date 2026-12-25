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
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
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

	/**
	 * Prüft, one value on both sites and an object behind it on one of them
	 * only: a setting of the theme is no change of the copy, as nobody set
	 * it; a setting of WordPress (the category of posts by mail) is left to
	 * the comparison, as before.
	 * Sonst: the card is silent about a setting of WordPress it named so far.
	 */
	public function testBehindTheValueOnlyASettingOfTheThemeIsLookedAt(): void {
		$line = static fn( string $kind, string $ref, array $refs ): array => array( 'kind' => $kind, 'ref' => $ref, 'complete' => true, 'hash' => 'x' ) + ( array() === $refs ? array() : array( 'refs' => $refs ) );
		$both = static fn( array $refs ): array => array( $line( 'theme_mod', 'eins/custom_logo', $refs ), $line( 'option', 'default_email_category', $refs ) );
		self::assertSame( array( 'theme_mod|eins/custom_logo' => true ), AB_MCP_Sync_Start::as_began( '', $both( array( array( 'id' => 5 ) ) ), $both( array() ) ) );
	}

	/**
	 * Prüft, a copy of an older version sends what WordPress notes in the
	 * settings of a theme for itself (sidebars_widgets) as a setting: it is no
	 * change of the copy, whether this site has a state or not.
	 * Sonst: red at 566b2a89, the card names it until the copy is updated.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function testWhatAThemeNotesForItselfIsNoChangeAlsoFromAnOlderCopy(): void {
		require_once __DIR__ . '/../includes/sync/class-sync-order.php'; // As in testWhatAClickNamedIsKeptForItsSourceOnly().
		$line = static fn( string $name ): array => array( 'kind' => 'theme_mod', 'ref' => 'eins/' . $name, 'identity' => array( 'name' => 'theme_mods_eins', 'theme_mod' => $name ), 'complete' => true, 'hash' => 'x' );
		self::assertSame( array( 'theme_mod|eins/sidebars_widgets' => true ), AB_MCP_Sync_Start::as_began( '', array( $line( 'sidebars_widgets' ), $line( 'zz_farbe' ) ), array() ) );
	}

	/**
	 * Prüft, when a state tells of each setting in an option of a theme: with
	 * the settings of that option, or without any; not where the option did
	 * not read then, nor that setting, nor where a version before noted it as
	 * one option.
	 * Sonst: after an update of the plugin a colour only the live site changed
	 * is called a change of the copy.
	 */
	public function testAStateTellsOfASettingOnlyWhereItsOptionWasReadThen(): void {
		$key   = "theme_mod\0option:astra-settings/zz";
		$tells = static fn( ?array $state ): bool => ( new \ReflectionMethod( AB_MCP_Sync_Start::class, 'tells' ) )->invoke( null, $state, 'astra-settings', $key );
		$other = array( "theme_mod\0eins/zz" => array( 'hash' => 'x' ) );
		self::assertTrue( $tells( $other ), 'No settings then.' );
		self::assertTrue( $tells( $other + array( "theme_mod\0option:astra-settings/mehr" => array( 'hash' => 'x' ) ) ), 'Another one then.' );
		self::assertTrue( $tells( array( $key => array( 'hash' => 'x' ) ) ) );
		self::assertFalse( $tells( null ), 'No state.' );
		self::assertFalse( $tells( array( $key => array( 'hash' => null ) ) ), 'Held then.' );
		self::assertFalse( $tells( $other + array( "theme_mod\0option:astra-settings" => array( 'hash' => null ) ) ), 'It did not read then.' );
		self::assertFalse( $tells( $other + array( "option\0astra-settings" => array( 'hash' => 'x' ) ) ), 'One option then.' );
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
	 * Prüft: with the entrance into the trash of the live site (AB_MCP_Sync_Out)
	 * a page in the trash of the copy counts as well, where it is still the
	 * very same one and of a type the entrance takes; every other case stays
	 * as it is without it.
	 * Sonst: a page a person deleted before the first fetching has no pair
	 * and never goes; or another object goes in its place.
	 */
	public function testWithTheEntranceIntoTheTrashAPageInTheTrashOfTheCopyCountsToo(): void {
		require_once __DIR__ . '/../includes/sync/class-sync-engine.php';
		$takes = new class() {
			public static function takes( $kind, $subtype ) {
				return 'page' === $subtype;
			}
			public static function take_out( $live_id ) {
				throw new \LogicException( 'Counting takes nothing out.' );
			}
		};
		self::assertTrue( \AB_MCP_Sync_Out::admit( get_class( $takes ) ) );
		try {
			foreach ( self::cases() as $case => list( $counts, $was, $copy, $live ) ) {
				self::assertSame( $counts || 'in the trash on the copy' === $case, AB_MCP_Sync_Start::counts( $was, $copy, $live ), $case );
			}
			$page  = array( 'post_type' => 'page', 'post_name' => 'team', 'language' => 'de' );
			$trash = static fn( array $over ): array => self::line( 'post', $over + $page, 'trash' );
			$was   = self::was( self::line( 'post', $page ) );
			self::assertTrue( AB_MCP_Sync_Start::counts( $was, $trash( array( 'post_name' => 'team__trashed' ) ), null ), 'Its address in the trash is another.' );
			self::assertFalse( AB_MCP_Sync_Start::counts( $was, $trash( array( 'post_type' => 'post' ) ), null ), 'Another type there.' );
			$post = array( 'post_type' => 'post' ) + $page;
			self::assertFalse( AB_MCP_Sync_Start::counts( self::was( self::line( 'post', $post ) ), $trash( $post ), null ), 'A type the entrance does not take.' );
		} finally {
			\AB_MCP_Sync_Out::admit( null );
		}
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

	/** A page a click may not read, last saved at $at. */
	private static function shut( ?int $at, array $over = array(), string $lock = '*:script' ): array {
		return $over + array( 'kind' => 'post', 'ref' => '7', 'identity' => array( 'post_type' => 'page', 'post_name' => 'leistungen' ), 'locks' => array( array( 'key' => $lock ) ) ) + ( null === $at ? array() : array( 'modified' => $at ) );
	}

	/** What locked() says of one line of each site: why, and the ref on this site; null for nothing. */
	private static function why( ?array $copy, ?array $live, ?array $state, array $told = array(), array $pairs = array() ): ?array {
		$out = array_filter( AB_MCP_Sync_Start::locked( null === $copy ? array() : array( $copy ), null === $live ? array() : array( $live ), $pairs, $state, $told ) );
		return array() === $out ? null : array( current( $out )['why'], current( $out )['live']['ref'] ?? null );
	}

	/** The state of a page last saved at $at, null as one of before the times kept it. */
	private static function then( ?int $at ): array {
		return array( "post\0" . '7' => self::was( self::shut( $at ), null ) + array( 'modified' => $at ), "post\0" . '1' => array( 'modified' => 1 ) );
	}

	public static function shutCases(): array {
		$name  = static fn( string $name, string $type = 'page' ): array => array( 'identity' => array( 'post_type' => $type, 'post_name' => $name ) );
		$open  = static fn( int $at ): array => array( 'locks' => array(), 'hash' => 'x', 'complete' => true, 'post_status' => 'publish' ) + self::shut( $at );
		$other = array( "post\0" . '1' => array( 'modified' => 1 ) );
		$pair  = array( array( 'kind' => 'post', 'staging_ref' => '7', 'live_ref' => '70' ) );
		$image = array( 'kind' => 'attachment', 'identity' => array( 'post_type' => 'attachment', 'file' => 'haus.svg' ) );
		$tongue = static fn( string $language ): array => array( 'identity' => array( 'post_type' => 'page', 'post_name' => 'leistungen', 'language' => $language ) );
		$area  = static fn( ?int $at ): array => self::shut( $at, array( 'kind' => 'widget_area', 'ref' => 'sidebar-1', 'identity' => array( 'area' => 'sidebar-1' ) ) );
		$began = static fn( ?int $at ): array => array( "widget_area\0sidebar-1" => array( 'modified' => $at ) );
		return array(
			// With the state the copy began from.
			'changed'                                => array( array( 'locked', '7' ), self::shut( 200 ), self::shut( 100 ), self::then( 100 ) ),
			'changed, protected by a password'       => array( array( 'password', '7' ), self::shut( 200, array(), 'post:password_protected' ), self::shut( 100 ), self::then( 100 ) ),
			'changed, with a password in it'         => array( array( 'locked', '7' ), self::shut( 200, array(), '*:credential_field' ), self::shut( 100 ), self::then( 100 ) ),
			'changed, and here before it was named'  => array( array( 'locked', '7' ), self::shut( 200 ), self::shut( 300 ), self::then( 100 ) ),
			'unchanged'                              => array( null, self::shut( 100 ), self::shut( 100 ), self::then( 100 ) ),
			'changed only here'                      => array( null, self::shut( 100 ), self::shut( 300 ), self::then( 100 ) ),
			'the script only on the copy'            => array( array( 'locked', '7' ), self::shut( 200 ), $open( 100 ), self::then( 100 ) ),
			'the script taken out on the copy'       => array( array( 'locked', '7' ), $open( 200 ), self::shut( 100 ), self::then( 100 ) ),
			'a lock that is none of a credential'    => array( null, self::shut( 200, array(), 'post:status' ), $open( 100 ), self::then( 100 ) ),
			'new'                                    => array( array( 'locked', null ), self::shut( 200 ), null, $other ),
			'new, its number another page here'      => array( array( 'locked', null ), self::shut( 200 ), self::shut( 300, $name( 'andere' ) ), $other ),
			'new, made here by hand since'           => array( null, self::shut( 200 ), self::shut( 300, array( 'ref' => '70' ) ), $other ),
			'new, made here, saved there again'      => array( array( 'locked', null ), self::shut( 400 ), self::shut( 300, array( 'ref' => '70' ) ), $other ),
			// In another language it is another page; where one site does not say the language, nothing tells.
			'new, in German, a French one here since' => array( array( 'locked', null ), self::shut( 200, $tongue( 'de' ) ), self::shut( 300, array( 'ref' => '70' ) + $tongue( 'fr' ) ), $other ),
			'new, in German, made here by hand'      => array( null, self::shut( 200, $tongue( 'de' ) ), self::shut( 300, array( 'ref' => '70' ) + $tongue( 'de' ) ), $other ),
			'new, in German, here without a language' => array( array( 'locked', null ), self::shut( 200, $tongue( 'de' ) ), self::shut( 300, array( 'ref' => '70' ) ), $other ),
			'new, a language neither site reads'     => array( array( 'locked', null ), self::shut( 200, $tongue( '?' ) ), self::shut( 300, array( 'ref' => '70' ) + $tongue( '?' ) ), $other ),
			// Another page of the same name under another parent or in another language: there when the copy was made, or made by a click.
			'new, a page of its name here before'    => array( array( 'locked', null ), self::shut( 200 ), self::shut( 300, array( 'ref' => '70' ) ), $other + array( "post\0" . '70' => array( 'modified' => 100 ) ) ),
			'new, a page of its name by a click'     => array( array( 'locked', null ), self::shut( 200 ), self::shut( 300, array( 'ref' => '70' ) ), $other, array( array( 'kind' => 'post', 'staging_ref' => '90', 'live_ref' => '70' ) ) ),
			'no state: a page of its name here'      => array( array( 'locked', null ), self::shut( 200 ), self::shut( 300, array( 'ref' => '70' ) ), null ),
			'made here after the state, then copied' => array( null, self::shut( 200 ), self::shut( 200 ), $other ),
			'new, a post of its name here'           => array( array( 'locked', null ), self::shut( 200 ), self::shut( 300, array( 'ref' => '70' ) + $name( 'leistungen', 'post' ) ), $other ),
			'new, two without a name'                => array( array( 'locked', null ), self::shut( 200, $name( '' ) ), self::shut( 300, array( 'ref' => '70' ) + $name( '' ) ), $other ),
			'saved here before the site was copied'  => array( null, self::shut( 200 ), self::shut( 200 ), self::then( 100 ) ),
			'new, in the trash there again'          => array( null, self::shut( 200, $name( 'leistungen__trashed' ) ), null, $other ),
			'deleted here, unchanged there'          => array( null, self::shut( 100 ), null, self::then( 100 ) ),
			'deleted here, changed there'            => array( array( 'gone', null ), self::shut( 200 ), null, self::then( 100 ) ),
			'in the trash here, changed there'       => array( array( 'gone', '7' ), self::shut( 200 ), self::shut( 150, $name( 'leistungen__trashed' ) ), self::then( 100 ) ),
			'in the trash there'                     => array( array( 'removed', '7' ), self::shut( 200, $name( 'leistungen__trashed' ) ), self::shut( 100 ), self::then( 100 ) ),
			'in the trash on both'                   => array( null, self::shut( 200, $name( 'leistungen__trashed' ) ), self::shut( 150, $name( 'leistungen__trashed' ) ), self::then( 100 ) ),
			'an image'                               => array( array( 'locked', '7' ), self::shut( 200, $image ), self::shut( 100, $image ), array( "attachment\0" . '7' => array( 'modified' => 100 ) ) ),
			// Its pair says which page it is here, not its number.
			'changed since a click made it here'     => array( array( 'locked', '70' ), self::shut( 200 ), self::shut( 100, array( 'ref' => '70' ) ), $other, $pair ),
			'as a click made it here'                => array( null, self::shut( 90 ), self::shut( 100, array( 'ref' => '70' ) ), $other, $pair ),
			'as a click took it, a script here since' => array( null, $open( 200 ), self::shut( 300 ), self::then( 100 ), array( array( 'live_ref' => '7', 'base_staging' => 'x' ) + $pair[0] ) ),
			'changed since, a script here since'     => array( array( 'locked', '7' ), $open( 200 ), self::shut( 300 ), self::then( 100 ), array( array( 'live_ref' => '7', 'base_staging' => 'y' ) + $pair[0] ) ),
			// Without one, or with one of before the times: only what is certain.
			'no state: saved there last'             => array( array( 'locked', '7' ), self::shut( 200 ), self::shut( 100 ), null ),
			'no state: saved here last'              => array( null, self::shut( 200 ), self::shut( 300 ), null ),
			'no state: the same'                     => array( null, self::shut( 100 ), self::shut( 100 ), null ),
			'no state: nothing here'                 => array( array( 'locked', null ), self::shut( 200 ), null, null ),
			'no state: a post here'                  => array( array( 'locked', null ), self::shut( 200 ), self::shut( 300, $name( 'neues', 'post' ) ), null ),
			'no state: another name here'            => array( array( 'locked', null ), self::shut( 200 ), self::shut( 100, $name( 'andere' ) ), null ),
			'no state: in the trash here'            => array( null, self::shut( 200 ), self::shut( 100, $name( 'leistungen__trashed' ) ), null ),
			'no state: in the trash there'           => array( null, self::shut( 200, $name( 'leistungen__trashed' ) ), self::shut( 100 ), null ),
			'no state: the live date does not read'  => array( null, self::shut( 200 ), self::shut( null ), null ),
			'a state without its time'               => array( array( 'locked', '7' ), self::shut( 200 ), self::shut( 100 ), self::then( null ) ),
			'a state without its time, saved here'   => array( null, self::shut( 200 ), self::shut( 300 ), self::then( null ) ),
			'a state without its time, deleted here' => array( null, self::shut( 200 ), null, self::then( null ) ),
			// A copy of an older version sends no time.
			'an older copy, changed or not'          => array( null, self::shut( null ), self::shut( 100 ), self::then( 100 ) ),
			'an older copy, new'                     => array( null, self::shut( null ), null, $other ),
			// A widget area: its name says which it is, and it has a time only once a person saved it.
			'widgets, saved there first'             => array( array( 'locked', 'sidebar-1' ), $area( 200 ), $area( null ), $began( null ) ),
			'widgets, saved there again'             => array( array( 'locked', 'sidebar-1' ), $area( 200 ), $area( 100 ), $began( 100 ) ),
			'widgets, never saved'                   => array( null, $area( null ), $area( null ), $began( null ) ),
			'widgets, as they were'                  => array( null, $area( 100 ), $area( 100 ), $began( 100 ) ),
			'widgets, as they were, saved here'      => array( null, $area( 100 ), $area( 300 ), $began( 100 ) ),
			'widgets, saved only here'               => array( null, $area( null ), $area( 300 ), $began( null ) ),
			'widgets, saved here before named'       => array( array( 'locked', 'sidebar-1' ), $area( 200 ), $area( 300 ), $began( null ) ),
			'widgets, an area this site has not'     => array( null, $area( 200 ), null, $began( 100 ) ),
			'widgets, in an area empty here'         => array( array( 'locked', 'footer' ), array( 'ref' => 'footer', 'identity' => array( 'area' => 'footer' ) ) + $area( 200 ), null, $other ),
			'widgets, in one empty here, no state'   => array( array( 'locked', 'footer' ), array( 'ref' => 'footer', 'identity' => array( 'area' => 'footer' ) ) + $area( 200 ), null, null ),
			'widgets, no state'                      => array( array( 'locked', 'sidebar-1' ), $area( 200 ), $area( null ), null ),
			'widgets, no state, saved here last'     => array( null, $area( 200 ), $area( 300 ), null ),
			'widgets, no state, not here'            => array( null, $area( 200 ), null, null ),
			'widgets, the state knows no such area'  => array( array( 'locked', 'sidebar-1' ), $area( 200 ), $area( 100 ), $other ),
			// What a plugin writes by itself.
			'a new order'                            => array( null, self::shut( 200, $name( 'order-1', 'shop_order' ) ), null, $other ),
			'a new product'                          => array( array( 'locked', null ), self::shut( 200, $name( 'ware', 'product' ) ), null, $other ),
		);
	}

	/**
	 * Prüft, one case for each: what a person changed or made on the copy and
	 * no click may read is named, with the reason, and nothing else is.
	 * Sonst: the page stays on the copy and nobody says it, or the list names
	 * a page nobody changed.
	 */
	#[DataProvider( 'shutCases' )]
	public function testWhatNoClickMayReadIsNamedOnlyWhereItWasChangedOnTheCopy( ?array $says, ?array $copy, ?array $live, ?array $state, array $pairs = array() ): void {
		$GLOBALS['ab_test_viewable'] = array( 'product' );
		// The theme here has this area, and nobody ever put a widget into it.
		$GLOBALS['wp_registered_sidebars'] = array( 'footer' => array( 'name' => 'Fusszeile' ) );
		try {
			self::assertSame( $says, self::why( $copy, $live, $state, array(), $pairs ) );
		} finally {
			unset( $GLOBALS['wp_registered_sidebars'] );
		}
	}

	/**
	 * Prüft: the person follows the list and makes the change on the live
	 * site: the page is named no more, also not by the report after that. She
	 * changes it on the copy once more: named again. One the live site saved
	 * before it was ever named: named by every report until a click named it
	 * (0 in told), then no more, until the copy saves it again.
	 * Sonst: the list tells her for ever to do what she did.
	 */
	public function testWhatThePersonMadeOnTheLiveSiteAsWellIsNamedNoMore(): void {
		$told  = array();
		$named = static function ( int $copy, int $live ) use ( &$told ): bool {
			return array() !== array_filter( AB_MCP_Sync_Start::locked( array( self::shut( $copy ) ), array( self::shut( $live ) ), array(), self::then( 100 ), $told ) );
		};
		self::assertTrue( $named( 200, 100 ), 'Changed on the copy.' );
		self::assertSame( array( 'post|7' => 100 ), $told );
		self::assertTrue( $named( 200, 100 ), 'Still.' );
		self::assertFalse( $named( 200, 300 ), 'Made here as well.' );
		self::assertFalse( $named( 200, 300 ), 'And by the next report.' );
		AB_MCP_Sync_Start::locked( array( self::shut( null ) ), array( self::shut( 300 ) ), array(), self::then( 100 ), $told );
		self::assertFalse( $named( 200, 300 ), 'A report without the times (an AI makes it) forgets nothing.' );
		self::assertTrue( $named( 400, 300 ), 'Changed on the copy once more.' );
		self::assertFalse( $named( 400, 500 ), 'Made here once more.' );
		self::assertFalse( $named( 100, 500 ), 'A page as it was when the copy was made.' );
		self::assertSame( array(), $told, 'Nothing is kept for it.' );

		self::assertTrue( $named( 200, 300 ), 'Saved here before it was named.' );
		self::assertTrue( $named( 200, 300 ), 'The second report of the same fetching.' );
		$told['post|7'] = 0;
		self::assertFalse( $named( 200, 300 ), 'A click named it.' );
		self::assertTrue( $named( 400, 300 ), 'Changed on the copy once more.' );
		self::assertTrue( $named( 400, 300 ), 'Not saved here since.' );
	}

	/**
	 * Prüft: what a click named is kept as named, of its source only
	 * (said()), also where only the times of the state are left (used()).
	 * Sonst: a change it named is named by the next click again.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function testWhatAClickNamedIsKeptForItsSourceOnly(): void {
		// In a process of its own: with this class loaded the cards of other tests ask it who switched the fetching on.
		require_once __DIR__ . '/../includes/sync/class-sync-order.php';
		$had = $GLOBALS['ab_test_options'] ?? array();
		try {
			// As used() leaves it.
			$GLOBALS['ab_test_options'][ AB_MCP_Sync_Start::OPTION ] = array( 'source_id' => 's1', 'dates' => 'g1', 'told' => array( 'post|7' => 100, 'post|8' => 100 ) );
			AB_MCP_Sync_Start::said( 's2', array( 'post|8' => array() ) );
			AB_MCP_Sync_Start::said( 's1', array( 'post|7' => array(), 'post|9' => array() ) );
			self::assertSame( array( 'post|7' => 0, 'post|8' => 100 ), $GLOBALS['ab_test_options'][ AB_MCP_Sync_Start::OPTION ]['told'] );
		} finally {
			$GLOBALS['ab_test_options'] = $had;
		}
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
