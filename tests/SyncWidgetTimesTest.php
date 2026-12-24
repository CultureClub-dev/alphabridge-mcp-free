<?php
/**
 * When a person last saved the widgets of an area (AB_MCP_Sync_Widget_Times):
 * which areas a stored option changed, and whose request counts. What
 * WordPress itself stores, by each of its screens, and the way of the time to
 * the live site: tests/integration/PutLiveCopyTest.php.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Sync_Guard;
use AB_MCP_Sync_Widget_Times;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/sync/class-sync-widget-times.php';

final class SyncWidgetTimesTest extends TestCase {

	/** What stands in the globals of the stubs before a case. */
	private array $had = array();

	protected function setUp(): void {
		foreach ( array( 'ab_test_options', 'ab_test_can', 'ab_test_did', 'ab_test_doing' ) as $name ) {
			$this->had[ $name ] = $GLOBALS[ $name ] ?? null;
		}
		$GLOBALS['ab_test_can']     = static fn( string $cap ): bool => 'edit_theme_options' === $cap;
		$GLOBALS['ab_test_options'] = array(
			'sidebars_widgets' => array(
				'wp_inactive_widgets' => array( 'text-9' ),
				'orphaned_widgets_1'  => array( 'text-9' ),
				'footer'              => array( 'text-2', 'custom_html-2' ),
				'sidebar-1'           => array( 'text-12' ),
				'array_version'       => 3,
			),
		);
	}

	protected function tearDown(): void {
		foreach ( $this->had as $name => $value ) {
			$GLOBALS[ $name ] = $value;
		}
	}

	/** The areas with a time after an option was stored. */
	private static function after( string $option, $old, $new ): array {
		unset( $GLOBALS['ab_test_options'][ AB_MCP_Sync_Widget_Times::OPTION ] );
		if ( 'sidebars_widgets' === $option ) {
			$GLOBALS['ab_test_options'][ $option ] = $new;
		}
		$from = time();
		AB_MCP_Sync_Widget_Times::stored( $option, $old, $new );
		$times = $GLOBALS['ab_test_options'][ AB_MCP_Sync_Widget_Times::OPTION ] ?? array();
		foreach ( $times as $at ) {
			self::assertTrue( is_int( $at ) && $at >= $from && $at <= time() );
		}
		return array_keys( $times );
	}

	/**
	 * Prüft: the areas that hold the widget whose settings changed, by type
	 * and number, those whose list changed, and no other; none for what
	 * nobody sees, for the same value and for any other option. The row is
	 * not autoloaded.
	 * Sonst: the list names an area nobody changed, or not the one changed.
	 */
	public function testTheAreasAStoredOptionChanged(): void {
		$text = static fn( string $two, string $nine, string $twelve ): array => array( 2 => array( 'text' => $two ), 9 => array( 'text' => $nine ), 12 => array( 'text' => $twelve ), '_multiwidget' => 1 );
		self::assertSame( array( 'footer' ), self::after( 'widget_text', $text( 'a', 'b', 'c' ), $text( 'x', 'b', 'c' ) ) );
		self::assertFalse( $GLOBALS['ab_test_autoload'][ AB_MCP_Sync_Widget_Times::OPTION ] ?? null );
		self::assertSame( array( 'sidebar-1' ), self::after( 'widget_text', $text( 'a', 'b', 'c' ), new \ArrayObject( $text( 'a', 'b', 'x' ) ) ), 'As the Customizer hands it.' );
		self::assertSame( array(), self::after( 'widget_text', $text( 'a', 'b', 'c' ), $text( 'a', 'x', 'c' ) ), 'An inactive widget.' );
		self::assertSame( array(), self::after( 'widget_text', $text( 'a', 'b', 'c' ), $text( 'a', 'b', 'c' ) ), 'The same.' );
		self::assertSame( array( 'footer' ), self::after( 'widget_custom_html', false, array( 2 => array( 'content' => 'x' ) ) ), 'Its first.' );
		self::assertSame( array(), self::after( 'widget_html', array(), array( 2 => array( 'content' => 'x' ) ) ), 'Another type.' );
		self::assertSame( array(), self::after( 'widgets_of_a_plugin', 1, 2 ) );
		self::assertSame( array(), self::after( 'blogname', 'a', 'b' ) );
		$was = $GLOBALS['ab_test_options']['sidebars_widgets'];
		self::assertSame( array( 'footer' ), self::after( 'sidebars_widgets', $was, array( 'footer' => array( 'custom_html-2', 'text-2' ), 'wp_inactive_widgets' => array() ) + $was ), 'Another order there.' );
		self::assertSame( array( 'new' ), self::after( 'sidebars_widgets', $was, $was + array( 'new' => array( 'text-3' ), 'empty' => array() ) ) );
	}

	/**
	 * Prüft: only a person who may edit widgets counts, once WordPress knows
	 * who asks; not a step of a takeover, nor WordPress as it switches the
	 * theme. The other areas keep their time, one
	 * that is gone loses it.
	 * Sonst: a plugin that counts in its widget at night passes for a person.
	 */
	public function testOnlyAPersonWhoMayEditWidgetsCounts(): void {
		$save = static fn(): array => self::after( 'widget_text', array(), array( 2 => array( 'text' => 'x' ) ) );
		self::assertSame( array( 'footer' ), $save() );
		$GLOBALS['ab_test_did'] = array( 'init' => 0 );
		self::assertSame( array(), $save(), 'Before WordPress knows who asks.' );
		$GLOBALS['ab_test_did'] = array();
		$GLOBALS['ab_test_doing'] = 'after_switch_theme';
		self::assertSame( array(), $save(), 'WordPress moves the widgets into the areas of another theme.' );
		$GLOBALS['ab_test_doing'] = '';
		$GLOBALS['ab_test_can'] = static fn(): bool => false;
		self::assertSame( array(), $save(), 'Nobody, or one who may not.' );
		$GLOBALS['ab_test_can'] = static fn(): bool => true;
		require_once __DIR__ . '/../includes/class-kses-guard.php';
		require_once __DIR__ . '/../includes/sync/class-sync-guard.php';
		AB_MCP_Sync_Guard::$owner = true;
		try {
			self::assertSame( array(), $save(), 'A step of a takeover.' );
		} finally {
			AB_MCP_Sync_Guard::$owner = false;
		}
		$GLOBALS['ab_test_options'][ AB_MCP_Sync_Widget_Times::OPTION ] = array( 'sidebar-1' => 5, 'gone' => 5 );
		AB_MCP_Sync_Widget_Times::stored( 'widget_text', array(), array( 2 => array( 'text' => 'x' ) ) );
		$times = $GLOBALS['ab_test_options'][ AB_MCP_Sync_Widget_Times::OPTION ];
		self::assertSame( array( array( 'footer', 'sidebar-1' ), 5 ), array( array_keys( $times ), $times['sidebar-1'] ) );
	}

	/**
	 * Prüft: what fails while the time is noted never reaches the person who
	 * saves their widgets.
	 * Sonst: a full disk of the database turns a saved widget into an error.
	 */
	public function testAFailureNeverReachesThePersonWhoSaves(): void {
		$GLOBALS['ab_test_can'] = static function (): bool {
			throw new \RuntimeException( 'refused' );
		};
		self::assertSame( array(), self::after( 'widget_text', array(), array( 2 => array( 'text' => 'x' ) ) ) );

		// What the database refuses is silent from the first read on, and as it was before after it.
		$had             = $GLOBALS['wpdb'] ?? null;
		$GLOBALS['wpdb'] = new class() {
			public bool $quiet = false;
			public function suppress_errors( $quiet = true ): bool {
				$was         = $this->quiet;
				$this->quiet = (bool) $quiet;
				return $was;
			}
		};
		$seen                       = array();
		$GLOBALS['ab_test_can']     = static function () use ( &$seen ): bool {
			$seen[] = $GLOBALS['wpdb']->quiet;
			return true;
		};
		try {
			self::assertSame( array( 'footer' ), self::after( 'widget_text', array(), array( 2 => array( 'text' => 'x' ) ) ) );
			self::assertSame( array( array( true ), false ), array( $seen, $GLOBALS['wpdb']->quiet ) );
		} finally {
			$GLOBALS['wpdb'] = $had;
		}
	}
}
