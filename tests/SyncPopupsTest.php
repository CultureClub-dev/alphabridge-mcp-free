<?php
/**
 * The rules of the popups of Popup Maker the takeover reads as objects
 * (AB_MCP_Sync_Popups), without a database. The click itself:
 * integration/PutLivePopupsTest.php.
 *
 * @package AlphaBridge_MCP
 */

declare(strict_types=1);

namespace AlphaBridge\Tests;

use AB_MCP_Sync_Canon;
use AB_MCP_Sync_Exclusions;
use AB_MCP_Sync_Kinds;
use AB_MCP_Sync_Popups;
use AB_MCP_Sync_Refs;
use AB_MCP_Sync_Start;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/answer-way-stubs.php';
require_once __DIR__ . '/shortcode-stubs.php';
require_once dirname( __DIR__ ) . '/includes/sync/class-sync-kinds.php';
require_once dirname( __DIR__ ) . '/includes/sync/class-sync-start.php';
require_once dirname( __DIR__ ) . '/includes/sync/class-sync-proposal.php';

final class SyncPopupsTest extends TestCase {

	protected function setUp(): void {
		add_shortcode( 'popup_trigger', '__return_empty_string' );
		AB_MCP_Sync_Exclusions::$reads = array( 'popups' );
	}

	protected function tearDown(): void {
		AB_MCP_Sync_Exclusions::$reads = null;
		remove_shortcode( 'popup_trigger' );
	}

	/** The form of the settings of a popup and what the walk noted. */
	private static function form( array $settings ): array {
		$acc = AB_MCP_Sync_Canon::acc();
		$out = AB_MCP_Sync_Popups::form( 'popup', 'popup_settings', serialize( $settings ), AB_MCP_Sync_Canon::context( array( 'https://example.com' ) ), $acc );
		return array( $out['~php'], $acc );
	}

	/** What the line of a popup with these settings says of it. */
	private static function said( array $settings, array $row = array(), array $meta = array() ): array {
		$rows = array();
		foreach ( $meta + array( 'enabled' => '1', 'popup_settings' => serialize( $settings ) ) as $key => $value ) {
			$rows[] = array( 'meta_id' => 1, 'key' => $key, 'value' => $value );
		}
		return AB_MCP_Sync_Popups::said( 57, $row + array( 'post_type' => 'popup', 'post_status' => 'publish', 'post_content' => '' ), $rows, false )['popup'] ?? array();
	}

	/** Prüft, a type is one of a popup only where Popup Maker runs and the live site announced it; else it is one nobody knows. */
	public function testAPopupIsReadAsOneOnlyWhereItIsAnnounced(): void {
		$key = static fn( string $type ): string => AB_MCP_Sync_Kinds::post_type( $type )['status'] . ' ' . AB_MCP_Sync_Kinds::post_type( $type )['key'];
		self::assertSame( array( 'open post_type:popup', 'open post_type:popup_theme' ), array_map( static fn( string $one ): string => preg_replace( '/^\S+/', 'open', $one ), array( $key( 'popup' ), $key( 'popup_theme' ) ) ) );
		self::assertStringStartsNotWith( 'locked', $key( 'popup' ) );
		AB_MCP_Sync_Exclusions::$reads = array();
		self::assertSame( array( 'locked post_type:*', 'locked post_type:*' ), array( $key( 'popup' ), $key( 'popup_theme' ) ) );
	}

	/** Prüft, what of the rows is each site's own is gone, a popup without the field enabled is on, and how old its data is. */
	public function testWhatIsEachSitesOwnIsNotRead(): void {
		$row  = static fn( string $key, string $value ): array => array( 'meta_id' => 1, 'key' => $key, 'value' => $value );
		$read = AB_MCP_Sync_Popups::rows( 'popup', array( $row( 'popup_open_count', '4' ), $row( 'data_version', '3' ), $row( 'popup_title', 'Hallo' ), $row( 'enabled', '' ), $row( '_pum_built_in', 'x' ) ), array( array( 'taxonomy' => 'popup_category' ), array( 'taxonomy' => 'category' ) ) );
		self::assertSame( array( array( 'popup_title' => 'Hallo', 'enabled' => '1' ), array( 'category' ), false ), array( array_column( $read['meta'], 'value', 'key' ), array_column( $read['tax'], 'taxonomy' ), $read['old'] ) );
		$old = static fn( string $type, array ...$rows ): bool => AB_MCP_Sync_Popups::rows( $type, $rows, array() )['old'];
		self::assertSame( array( true, false, true, false, true ), array( $old( 'popup', $row( 'data_version', '2' ) ), $old( 'popup' ), $old( 'popup', $row( 'popup_theme', '12' ) ), $old( 'popup_theme', $row( 'popup_theme_data_version', '3' ) ), $old( 'popup_theme', $row( 'popup_theme_data_version', '2' ) ) ) );
		self::assertSame( array(), AB_MCP_Sync_Popups::rows( 'popup_theme', array(), array() )['meta'], 'A theme has no switch.' );
	}

	/** Prüft, the theme and each page of a condition is a reference, also in a text; no other number is one, and the name of the theme is not compared. */
	public function testTheNumbersOfPagesAreReferencesAndNoOther(): void {
		list( $form, $acc ) = self::form(
			array(
				'theme_id'   => 23,
				'theme_slug' => 'hausfarbe',
				'zindex'     => '700',
				'triggers'   => array( array( 'type' => 'auto_open', 'settings' => array( 'delay' => '700' ) ) ),
				'conditions' => array( array( array( 'target' => 'page_selected', 'settings' => array( 'selected' => array( '12', '13' ) ) ), array( 'target' => 'post_ID', 'not_operand' => '1', 'settings' => array( 'selected' => '128,129' ) ) ) ),
			)
		);
		self::assertSame( array( 23, 12, 13, 128, 129 ), array_column( $acc['refs'], 'id' ) );
		self::assertSame( array( array(), array() ), array( $acc['possible'], $acc['locks'] ) );
		self::assertArrayNotHasKey( 'theme_slug', $form );
		self::assertCount( 2, $form['conditions'][0][1]['settings']['selected'], 'A text of numbers is read as a list.' );
		self::assertSame( '700', $form['zindex'] );
	}

	/** Prüft, what the click does not know stands in the form as it is stored, names nothing, and its line says so. */
	#[DataProvider( 'foreign' )]
	public function testWhatTheClickDoesNotKnowIsForeign( array $settings ): void {
		list( , $acc ) = self::form( $settings );
		self::assertSame( array( array(), array() ), array( $acc['refs'], $acc['possible'] ) );
		self::assertCount( 1, preg_grep( '/^other\|[0-9a-f]{16}\z/', self::said( $settings ) ) );
	}

	public static function foreign(): array {
		$condition = static fn( array $one ): array => array( array( 'conditions' => array( array( $one ) ) ) );
		return array(
			'term by number'      => $condition( array( 'target' => 'tax_category_ID', 'not_operand' => '1', 'settings' => array( 'selected' => '128' ) ) ),
			'tag by number'       => $condition( array( 'target' => 'tax_post_tag_ID', 'settings' => array( 'selected' => '5' ) ) ),
			'category'            => $condition( array( 'target' => 'tax_category_selected', 'settings' => array( 'selected' => array( '5' ) ) ) ),
			'posts in a category' => $condition( array( 'target' => 'post_w_category', 'settings' => array( 'selected' => array( '5' ) ) ) ),
			'template'            => $condition( array( 'target' => 'page_template', 'settings' => array( 'selected' => array( 'x.php' ) ) ) ),
			'type of its own'     => $condition( array( 'target' => 'portfolio_selected', 'settings' => array( 'selected' => array( '7' ) ) ) ),
			'preview'             => $condition( array( 'target' => 'url_contains', 'settings' => array( 'search' => 'a' ) ) ),
			'no number'           => $condition( array( 'target' => 'page_ID', 'settings' => array( 'selected' => '12, drei' ) ) ),
			'more than it knows'  => $condition( array( 'target' => 'is_404', 'weight' => '3' ) ),
			'no condition'        => $condition( array( 'settings' => array() ) ),
			'trigger on a form'   => array( array( 'triggers' => array( array( 'type' => 'form_submission', 'settings' => array( 'form' => 'wpforms_12' ) ) ) ) ),
			'trigger of another'  => array( array( 'triggers' => array( array( 'type' => 'exit_intent', 'settings' => array() ) ) ) ),
			'cookie on a form'    => array( array( 'cookies' => array( array( 'event' => 'form_submission', 'settings' => array( 'form' => 'contactform7_9' ) ) ) ) ),
			'a list that is none' => array( array( 'conditions' => 'alle' ) ),
		);
	}

	/** Prüft, what names nothing is known: each condition on the site, the two triggers, any form, and a popup without any of it. */
	public function testWhatNamesNothingIsKnown(): void {
		$conditions = array_map( static fn( string $one ): array => array( 'target' => $one, 'not_operand' => '0', 'settings' => array() ), array_merge( AB_MCP_Sync_Popups::EVERYWHERE, AB_MCP_Sync_Popups::NAMED, AB_MCP_Sync_Popups::IDS ) );
		$form       = static fn( string $is, string $of ): array => array( $is => 'form_submission', 'settings' => array( 'form' => $of ) );
		$said       = self::said( array( 'conditions' => array( $conditions ), 'triggers' => array( array( 'type' => 'click_open' ), $form( 'type', 'any' ), $form( 'type', 'pumsubform' ), $form( 'type', 'wpforms_any' ) ), 'cookies' => array( array( 'event' => 'manual' ), $form( 'event', 'any' ) ) ), array( 'post_status' => 'draft' ) );
		self::assertSame( array(), $said );
		self::assertSame( array( 'on' ), self::said( array() ) );
		self::assertSame( array(), self::said( array(), array(), array( 'enabled' => '0', 'popup_settings' => serialize( array() ) ) ) );
		self::assertSame( array( 'cta', 'on' ), self::said( array(), array( 'post_content' => '<!-- wp:popup-maker/cta-button {"ctaId":9} /-->' ) ) );
		self::assertSame( array( array( 'on', 'private' ), array( 'on', 'future' ) ), array( self::said( array(), array( 'post_status' => 'private' ) ), self::said( array(), array( 'post_status' => 'future' ) ) ), 'On, and seen by nobody yet.' );
	}

	/** Prüft, the head of a report says that the copy read its popups as before only where this site reads them as objects. */
	public function testACopyReadItsPopupsAsBeforeOnlyWhereThisSiteReadsThem(): void {
		$lines = array( array( 'identity' => array( 'post_type' => 'popup' ), 'locks' => array( array( 'key' => 'post_type:*' ) ) ) );
		self::assertTrue( AB_MCP_Sync_Popups::read_before( $lines ) );
		AB_MCP_Sync_Exclusions::$reads = array();
		self::assertFalse( AB_MCP_Sync_Popups::read_before( $lines ) );
	}

	/** Prüft, the widgets of this site that load a popup: each with its area, and the settings of a type are unpacked once. */
	public function testAWidgetThatLoadsAPopupHasItsArea(): void {
		$text  = static fn( string $of ): array => array( 'text' => '<a class="popmake-' . $of . '">Los</a>' );
		$rows  = array( 'widget_text' => serialize( array( 2 => $text( '57' ), 3 => $text( '57' ), 4 => $text( '58' ), 5 => $text( '57' ), '_multiwidget' => 1 ) ) );
		$areas = array( 'wp_inactive_widgets' => array( 'text-5' ), 'sidebar-1' => array( 'text-2', 'text-4', 'nav-9' ), 'footer' => array( 'text-3' ), 'array_version' => 3 );
		self::assertSame( array( 'widget:text-2' => 'sidebar-1', 'widget:text-3' => 'footer' ), AB_MCP_Sync_Popups::widget_places( 57, $areas, $rows ) );
	}

	/** Prüft, settings written for this site: each number that of its pair, a text of numbers with a comma and a space, what is foreign as it is; byte for byte where nothing changes; a page without a pair is missing. */
	public function testTheSettingsAreWrittenWithTheNumbersHere(): void {
		$settings = array( 'theme_id' => '', 'zindex' => '12', 'conditions' => array( array( array( 'target' => 'page_selected', 'settings' => array( 'selected' => array( '12' ) ) ), array( 'target' => 'page_ID', 'settings' => array( 'selected' => '12,13' ) ), array( 'target' => 'tax_category_ID', 'settings' => array( 'selected' => '12' ) ) ) ) );
		$raw      = serialize( $settings );
		$to       = static function ( array $map ) use ( $raw ): array {
			$plan    = AB_MCP_Sync_Refs::plan( array( 'post' => $map ), array() );
			$changed = false;
			return array( AB_MCP_Sync_Refs::rewrite_value( $raw, $plan, $changed, AB_MCP_Sync_Popups::rewriter( $raw ) ), $changed, array_column( $plan['missing'], 'id' ) );
		};
		$there = $settings;
		$there['conditions'][0][0]['settings']['selected'][0] = '40';
		$there['conditions'][0][1]['settings']['selected']    = '40, 41';
		self::assertSame( array( serialize( $there ), true, array() ), $to( array( 12 => 40, 13 => 41 ) ) );
		self::assertSame( array( $raw, false, array() ), $to( array( 12 => 12, 13 => 13 ) ) );
		self::assertSame( array( 13 ), $to( array( 12 => 12 ) )[2] );
		self::assertSame( array( 'conditions.0.0.settings.selected.0', 'conditions.0.1.settings.selected#0', 'conditions.0.1.settings.selected#1' ), array_keys( AB_MCP_Sync_Popups::named( 'popup', 'popup_settings', $raw ) ) );
		self::assertNull( AB_MCP_Sync_Popups::named( 'page', 'popup_settings', $raw ) );
	}

	/** Prüft, the note of its writer at a popup holds only while the popup is off as the writer left it, and one that visitors saw before counts as on. */
	public function testTheNoteOfTheWriterHoldsOnlyWhileThePopupIsOff(): void {
		$note = serialize( array( 'enabled' => array( '1' ), 'whole' => array( 'x' ), 'seen' => true ) );
		$rows = static function ( array $of ): array {
			return array_map( static fn( array $one ): array => array( 'meta_id' => 1, 'key' => $one[0], 'value' => $one[1] ), $of );
		};
		$is   = static fn( array ...$of ): bool => null !== AB_MCP_Sync_Popups::mark( $rows( $of ) );
		$off  = AB_MCP_Sync_Popups::OFF;
		self::assertSame( array( 'enabled' => array( '1' ), 'whole' => array( 'x' ), 'seen' => true, 'back' => false ), AB_MCP_Sync_Popups::mark( $rows( array( array( 'enabled', '0' ), array( $off, $note ) ) ) ) );
		self::assertSame( array( false, false, false, false, false ), array( $is( array( 'enabled', '1' ), array( $off, $note ) ), $is( array( $off, $note ) ), $is( array( 'enabled', '0' ) ), $is( array( 'enabled', '0' ), array( $off, 'x' ) ), $is( array( 'enabled', '0' ), array( $off, serialize( array( 'enabled' => array( '1' ) ) ) ) ) ) );
		$said = static fn( string $note ): array => self::said( array(), array(), array( 'enabled' => '0', $off => $note, 'popup_settings' => serialize( array() ) ) );
		self::assertSame( array( array( 'on' ), array(), array() ), array( $said( $note ), $said( str_replace( 's:1:"1"', 's:1:"0"', $note ) ), $said( str_replace( 'b:1', 'b:0', $note ) ) ) );
	}

	/** Prüft, held(): what keeps a popup on the copy and what does not. */
	#[TestWith( array( null, array( 'on' ), array( 'on' ), array() ) )]
	#[TestWith( array( 'popup_unread', array( 'on', 'other|a' ), array( 'on' ), array() ) )]
	#[TestWith( array( null, array( 'on', 'other|a' ), array( 'on', 'other|a', 'other|b' ), array() ) )]
	#[TestWith( array( 'popup_unread', array( 'on', 'other|a' ), array( 'other|a' ), array() ) )]
	#[TestWith( array( null, array( 'other|a' ), array( 'other|a' ), array() ) )]
	#[TestWith( array( 'popup_unread', array( 'on', 'other|a' ), array( 'on', 'private', 'other|a' ), array() ) )]
	#[TestWith( array( 'popup_unread', array( 'on', 'other|a' ), array( 'on', 'future', 'other|a' ), array() ) )]
	#[TestWith( array( 'popup_unread', array( 'on', 'future', 'other|a' ), array( 'on', 'private', 'other|a' ), array() ) )]
	#[TestWith( array( null, array( 'on', 'private', 'other|a' ), array( 'on', 'private', 'other|a' ), array() ) )]
	#[TestWith( array( null, array( 'on', 'private', 'other|a' ), array( 'on', 'other|a' ), array() ) )]
	#[TestWith( array( null, array( 'on' ), array( 'on', 'private' ), array() ) )]
	#[TestWith( array( 'popup_unread', array( 'on' ), array( 'old', 'on' ), array() ) )]
	#[TestWith( array( 'popup_unread', array( 'cta', 'on' ), array( 'cta', 'on' ), array() ) )]
	#[TestWith( array( null, array( 'on' ), array( 'on' ), array( 'menu_item:9' => 5 ) ) )]
	#[TestWith( array( 'menu_item:9', array( 'on', 'alone' ), array( 'on' ), array( 'menu_item:9' => 5 ) ) )]
	#[TestWith( array( null, array( 'on', 'alone', 'called|menu_item:9|5' ), array( 'on' ), array( 'menu_item:9' => 5 ) ) )]
	#[TestWith( array( 'menu_item:9', array( 'on', 'alone', 'called|menu_item:9|6' ), array( 'on' ), array( 'menu_item:9' => 5 ) ) )]
	#[TestWith( array( null, array( 'on', 'alone', 'called|post:30|6' ), array( 'on' ), array( 'post:90' => 5 ) ) )]
	#[TestWith( array( 'post:30', array( 'on', 'alone', 'called|post:30|5' ), array( 'on' ), array( 'post:30' => 5 ) ) )]
	#[TestWith( array( null, array( 'on', 'alone', 'called|widget:text-2|sidebar-1' ), array( 'on' ), array( 'widget:text-2' => 'sidebar-1' ) ) )]
	#[TestWith( array( 'widget:text-2', array( 'on', 'alone', 'called|widget:text-2|sidebar-1' ), array( 'on' ), array( 'widget:text-2' => 'footer' ) ) )]
	#[TestWith( array( 'widget:text-3', array( 'on', 'alone', 'called|widget:text-2|sidebar-1' ), array( 'on' ), array( 'widget:text-2' => 'sidebar-1', 'widget:text-3' => 'sidebar-1' ) ) )]
	#[TestWith( array( 'popup_unread', array( 'on', 'alone' ), array( 'on' ), null ) )]
	public function testWhatHoldsAPopup( ?string $why, array $there, array $here, ?array $places ): void {
		$read = AB_MCP_Sync_Popups::held( $there, $here, $places, array( 30 => 90 ) );
		self::assertSame( $why, $read['popup'] ?? $read['form'] ?? null );
	}

	/** Prüft, the state a version before noted proves a change of a popup only where one of the two sites is still as it says, or both are the same; one this version noted always does. */
	#[TestWith( array( true, 'a', 'a', 'x', false ) )]
	#[TestWith( array( true, 'b', 'a', 'a', false ) )]
	#[TestWith( array( false, 'b', 'c', 'x', false ) )]
	#[TestWith( array( true, 'b', 'c', 'x', true ) )]
	public function testAStateOfAVersionBeforeProvesNoChangeByItself( bool $counts, string $copy, string $live, string $was, bool $read ): void {
		$line = static fn( string $hash ): array => array( 'kind' => 'post', 'hash' => $hash, 'complete' => true, 'mapped' => $hash, 'locks' => array() );
		$ask  = new \ReflectionMethod( AB_MCP_Sync_Start::class, 'popup_counts' );
		self::assertSame( $counts, $ask->invoke( null, array( 'hash' => $was ) + ( $read ? array( 'read' => 'popups' ) : array() ), $line( $copy ), $line( $live ) ) );
		self::assertFalse( $ask->invoke( null, array( 'hash' => $was, 'read' => 'popups' ), array( 'locks' => array( array( 'key' => 'post_type:*' ) ) ) + $line( $copy ), $line( $live ) ), 'Read as before on the copy.' );
	}
}
