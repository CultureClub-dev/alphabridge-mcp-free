<?php
/**
 * The edition of AlphaBridge in a test of the integration suite («KI nur mit
 * Pro», N7 of auftrag-bau-ki-pro.md, change 3 of Prüfstelle 1): in Free a
 * run of an AI assistant neither begins nor takes a step
 * (AB_MCP_Sync_AI_Run). A test that runs one over wp_site_push or
 * wp_site_revert, as an assistant does, sets the edition Pro from the first
 * of those calls on, over the preview, the confirmed call, every next and
 * step and the way back, and the extension of phpunit.xml.dist removes it
 * again after the test (at its beginning as well). Only then: a test that
 * reads a report or pairs (wp_site_diff, wp_site_pairs) or runs the way of
 * the person stays in Free, so the person is shown free there (risk 1 of the
 * plan). end() stands for the end of the licence within a test: from then on
 * no call sets Pro again in that test. Test code only; bootstrap.php
 * requires this file.
 *
 * @package AlphaBridge_MCP
 */

use PHPUnit\Event\Test\Finished;
use PHPUnit\Event\Test\FinishedSubscriber;
use PHPUnit\Event\Test\PreparationStarted;
use PHPUnit\Event\Test\PreparationStartedSubscriber;
use PHPUnit\Runner\Extension\Extension;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;

/**
 * Class AB_MCP_IT_Edition: Pro for the run of an assistant in a test, and the extension that removes it.
 */
final class AB_MCP_IT_Edition implements Extension {

	/** The tools that run a run of an assistant. */
	const RUN_TOOLS = array( 'wp_site_push', 'wp_site_revert' );

	/** @var bool Whether the licence ended in this test (end()). */
	private static $ended = false;

	/**
	 * Pro where $name runs a run of an assistant (RUN_TOOLS), for the rest
	 * of the test; the helpers gated() call it before the tool.
	 *
	 * @param string $name Tool name.
	 */
	public static function pro_for( string $name ): void {
		if ( in_array( $name, self::RUN_TOOLS, true ) ) {
			self::pro();
		}
	}

	/**
	 * Pro for the rest of the test, unless the licence ended in it: before a
	 * call of AB_MCP_Sync_Push or AB_MCP_Sync_Revert made in the test itself.
	 */
	public static function pro(): void {
		if ( ! self::$ended && ! has_filter( 'ab_mcp_site_edition', array( self::class, 'edition' ) ) ) {
			add_filter( 'ab_mcp_site_edition', array( self::class, 'edition' ) );
		}
	}

	/** The licence ends within the test: Free from here on, and no call sets Pro again. */
	public static function end(): void {
		self::$ended = true;
		remove_filter( 'ab_mcp_site_edition', array( self::class, 'edition' ) );
	}

	/** Free again and the end forgotten: at the beginning and at the end of each test. */
	public static function reset(): void {
		self::$ended = false;
		if ( function_exists( 'remove_filter' ) ) {
			remove_filter( 'ab_mcp_site_edition', array( self::class, 'edition' ) );
		}
	}

	/**
	 * The edition Pro reports with an active licence.
	 *
	 * @return string
	 */
	public static function edition(): string {
		return 'pro';
	}

	/**
	 * Subscribe the reset to the beginning and to the end of each test.
	 *
	 * @param Configuration       $configuration The configuration of the run.
	 * @param Facade              $facade        Where an extension subscribes.
	 * @param ParameterCollection $parameters    None are read.
	 */
	public function bootstrap( Configuration $configuration, Facade $facade, ParameterCollection $parameters ): void {
		$facade->registerSubscribers( new AB_MCP_IT_Edition_Begin(), new AB_MCP_IT_Edition_Reset() );
	}
}

/**
 * Class AB_MCP_IT_Edition_Begin: Free when the preparation of a test starts.
 */
final class AB_MCP_IT_Edition_Begin implements PreparationStartedSubscriber {

	/**
	 * A test begins (before its setUp()): Free.
	 *
	 * @param PreparationStarted $event The test that begins.
	 */
	public function notify( PreparationStarted $event ): void {
		AB_MCP_IT_Edition::reset();
	}
}

/**
 * Class AB_MCP_IT_Edition_Reset: Free after each prepared test.
 */
final class AB_MCP_IT_Edition_Reset implements FinishedSubscriber {

	/**
	 * A prepared test has finished (its tearDown() included): Free.
	 *
	 * @param Finished $event The test that finished.
	 */
	public function notify( Finished $event ): void {
		AB_MCP_IT_Edition::reset();
	}
}
