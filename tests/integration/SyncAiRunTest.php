<?php
/**
 * The run of an AI assistant only with AlphaBridge Pro («KI nur mit Pro»,
 * part 1: the push; auftrag-bau-ki-pro.md F1, F2, T1 to T6, with the changes
 * of Prüfstelle 1): in Free the person on the page AlphaBridge → Staging
 * takes over, and a connection (a token, the abilities adapter) begins no
 * run with wp_site_push and takes no step of a run it began under Pro;
 * status and abort go. Each refusal names the way of the person, with the
 * address of the page. The edition is read fail closed: only 'pro',
 * 'agency' and 'trial' (as AB_MCP_Option_Guard reads it).
 * Part 2, the way back (F3, N1, N2, N4, T7, T8): in Free a connection plans
 * no new way back with wp_site_revert and is given the way of the person as
 * it goes for the run; a way back begun under Pro ends, and an open run of
 * the way back is aborted.
 *
 * The edition is set here by each case itself (AB_MCP_IT_Edition, never
 * through the helpers that set it for a run of an assistant), so that a case
 * in Free stays in Free.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Ability_Broker;
use AB_MCP_Auth;
use AB_MCP_Guidance;
use AB_MCP_IT_Edition;
use AB_MCP_Own_Abilities;
use AB_MCP_REST_Controller;
use AB_MCP_Settings;
use AB_MCP_Staging_Gate;
use AB_MCP_Sync_AI_Run;
use AB_MCP_Sync_Push;
use AB_MCP_Sync_Revert;
use AB_MCP_Sync_Run;
use AB_MCP_Sync_Schema;
use AB_MCP_Transfer;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

require_once __DIR__ . '/support/trait-sync-content-helpers.php';

final class SyncAiRunTest extends TestCase {

	use SyncContentHelpers {
		tearDown as private content_tear_down;
	}

	/** The code of the refusal. */
	private const CODE = 'ab_mcp_sync_run_edition';

	protected function tearDown(): void {
		( new ReflectionProperty( AB_MCP_Auth::class, 'current_token_hash' ) )->setValue( null, '' );
		remove_all_filters( 'ab_mcp_site_edition' );
		$this->content_tear_down();
	}

	/* ------------------------------------------------------------ helpers */

	/** wp_site_push through the gate of the plugin as an assistant calls it, the edition as the case set it. */
	private static function push( array $a ) {
		return AB_MCP_REST_Controller::run_tool( 'wp_site_push', self::def( 'wp_site_push' ), $a );
	}

	/** wp_site_revert through the gate of the plugin as an assistant calls it, the edition as the case set it. */
	private static function revert( array $a ) {
		return AB_MCP_REST_Controller::run_tool( 'wp_site_revert', self::def( 'wp_site_revert' ), $a );
	}

	/** A run of the assistant on these entries, begun under Pro (Pro stays): its number. */
	private static function begun_under_pro( array $names ): int {
		AB_MCP_IT_Edition::pro();
		$args    = self::planned( $names )['args'];
		$preview = self::previewed( self::push( $args ), 'Pro' );
		$run     = self::push( $args + array( 'confirm_token' => $preview['confirm_token'] ) );
		self::assertIsArray( $run, is_wp_error( $run ) ? $run->get_error_message() : '' );
		return (int) $run['run_id'];
	}

	/** The way back of a run planned and confirmed over the tool: the answer of the begin. */
	private static function way_back_begun( int $run_id, string $why ): array {
		$args    = array( 'action' => 'plan', 'run_id' => $run_id );
		$preview = self::revert( $args );
		self::assertIsArray( $preview, $why . ': ' . ( is_wp_error( $preview ) ? $preview->get_error_code() . ' ' . $preview->get_error_message() : '' ) );
		$begun = self::revert( $args + array( 'confirm_token' => (string) ( $preview['confirm_token'] ?? '' ) ) );
		self::assertIsArray( $begun, $why . ': ' . ( is_wp_error( $begun ) ? $begun->get_error_code() . ' ' . $begun->get_error_message() : '' ) );
		return $begun;
	}

	/** wp_site_revert action=next until the way back is closed: its state. */
	private static function way_back_closed( int $run_id, string $why ): string {
		for ( $i = 0; $i < 14; $i++ ) {
			$answer = self::revert( array( 'action' => 'next', 'run_id' => $run_id ) );
			self::assertIsArray( $answer, $why . ': ' . ( is_wp_error( $answer ) ? $answer->get_error_code() . ' ' . $answer->get_error_message() : '' ) );
			if ( in_array( $answer['state'], AB_MCP_Sync_Schema::CLOSED, true ) ) {
				return (string) $answer['state'];
			}
		}
		self::fail( $why . ': the way back did not close.' );
	}

	/** The first step of a run of this operation still planned: its seq. */
	private static function planned_of( int $run_id, string $op ): int {
		foreach ( AB_MCP_Sync_Run::steps( $run_id ) as $step ) {
			if ( $op === $step['op'] && 'planned' === $step['state'] ) {
				return (int) $step['seq'];
			}
		}
		self::fail( "No step $op of run $run_id is planned." );
	}

	/** The runs of this site, closed ones as well. */
	private static function runs(): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM `' . AB_MCP_Sync_Schema::table( 'runs' ) . '`' ); // phpcs:ignore WordPress.DB
	}

	/** The message of the refusal of the edition, asserted as one. */
	private static function refused( $answer, string $why ): string {
		self::assertInstanceOf( \WP_Error::class, $answer, $why . ': ' . wp_json_encode( $answer ) );
		self::assertSame( self::CODE, $answer->get_error_code(), $why . ': ' . $answer->get_error_message() );
		return $answer->get_error_message();
	}

	/** A preview of wp_site_push, asserted as one. */
	private static function previewed( $answer, string $why ): array {
		self::assertIsArray( $answer, $why . ': ' . ( is_wp_error( $answer ) ? $answer->get_error_code() . ' ' . $answer->get_error_message() : '' ) );
		self::assertTrue( $answer['confirm_required'] ?? null, $why );
		self::assertMatchesRegularExpression( '/\S/', (string) ( $answer['confirm_token'] ?? '' ), $why );
		return $answer;
	}

	/**
	 * Pages the same on both sites and paired, changed on the staging site
	 * afterwards: their ids here by name.
	 */
	private static function changed( array $names ): array {
		self::pair();
		$here  = array();
		$there = array();
		foreach ( $names as $name ) {
			$args = self::page( $name, '<!-- wp:paragraph --><p>Eins</p><!-- /wp:paragraph -->' );
			$id   = wp_insert_post( wp_slash( $args ), true );
			self::assertIsInt( $id );
			$here[ $name ]  = $id;
			$there[ $name ] = self::on_b( $args );
		}
		self::paired( self::staged() );
		foreach ( $there as $id ) {
			self::b(
				array(
					array(
						'op'   => 'update_post',
						'args' => array(
							'ID'           => $id,
							'post_content' => '<!-- wp:paragraph --><p>Zwei</p><!-- /wp:paragraph -->',
						),
					),
				)
			);
		}
		return $here;
	}

	/** The content of a post of A, read anew. */
	private static function content_a( int $id ): string {
		clean_post_cache( $id );
		return (string) get_post( $id )->post_content;
	}

	/** The states of the write steps of a run, by seq. */
	private static function writes_of( int $run_id ): array {
		$out = array();
		foreach ( AB_MCP_Sync_Run::steps( $run_id ) as $step ) {
			if ( 'write' === $step['op'] ) {
				$out[ (int) $step['seq'] ] = $step['state'];
			}
		}
		return $out;
	}

	/** next until one more write step of the run is done than before. */
	private static function one_more_write( int $run_id ): void {
		$done = count( array_keys( self::writes_of( $run_id ), 'done', true ) );
		for ( $i = 0; $i < 8; $i++ ) {
			$answer = self::push( array( 'action' => 'next', 'run_id' => $run_id ) );
			self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '' );
			if ( count( array_keys( self::writes_of( $run_id ), 'done', true ) ) > $done ) {
				return;
			}
		}
		self::fail( 'No further write step was done.' );
	}

	/** A piece taken over by the person on the page («Take over»): its run, closed. */
	private static function person_took_over( string $name ): int {
		$made      = AB_MCP_Staging_Gate::as_person( static fn(): array => self::planned( array( $name ) ) );
		$report_id = (string) $made['report']['report_id'];
		$n         = (int) self::entry( $made['report']['all'], $name )['n'];
		$form      = AB_MCP_Staging_Gate::as_person( static fn() => AB_MCP_Sync_Push::plan_for_person( array( 'report_id' => $report_id, 'entry' => $n ) ) );
		self::assertIsArray( $form, is_wp_error( $form ) ? $form->get_error_message() : '' );
		$run_id = 0;
		$said   = AB_MCP_Transfer::take_over( $report_id, $n, (string) $form['form'], true, $run_id );
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_message() : '' );
		self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( $run_id )['state'], $said );
		return $run_id;
	}

	/** The write step of a run of one pair and the state of its way back as the page shows it. */
	private static function pair_form( int $run_id ): array {
		$seq   = (int) array_key_first( self::writes_of( $run_id ) );
		$forms = array_column( AB_MCP_Transfer::view( array( 'run' => $run_id ) )['run']['pairs'], 'plan_state', 'seq' );
		return array( $seq, (string) ( $forms[ $seq ] ?? '' ) );
	}

	/* ----------------------------------------------------------------- T1 */

	/**
	 * T1. Prüft: in Free a connection with a token, whose report of the
	 * paired production site is worked out, asks wp_site_push action=plan
	 * through the gate of the plugin: the refusal of the edition, without a
	 * token and without a run; its text has the address of the page
	 * «Staging», the buttons of the person, the way to pass it on, and
	 * neither a price nor a link to buy.
	 * Sonst (Rot): the preview with its confirm_token.
	 */
	public function testInFreeAConnectionWithATokenBeginsNoRunAndIsGivenTheWayOfThePerson(): void {
		( new ReflectionProperty( AB_MCP_Auth::class, 'current_token_hash' ) )->setValue( null, str_repeat( 'b', 64 ) );
		self::assertSame( 'token', AB_MCP_Staging_Gate::connection()['kind'] );
		self::changed( array( 'ueber' ) );
		$planned = self::planned( array( 'post:ueber' ) );
		self::assertFalse( has_filter( 'ab_mcp_site_edition' ), 'Free.' );

		$says = self::refused( self::push( $planned['args'] ), 'Free, a token' );
		self::assertSame( 0, self::runs(), 'No run.' );
		self::assertStringContainsString( ' ' . AB_MCP_Guidance::settings_url( '', 'staging' ) . ' ', $says, 'The address of the page: the button stands at its top.' );
		self::assertStringContainsString( 'AlphaBridge → Staging', $says );
		self::assertStringContainsString( 'clicks «Put this state live», reads what will go live and confirms with «Yes, put live»', $says, 'The button of the person.' );
		self::assertDoesNotMatchRegularExpression( '/Fetch the state from staging|Take over/', $says, 'No button under «More settings».' );
		self::assertStringContainsString( 'With AlphaBridge Pro, active with a licence, the AI assistant carries the takeover out itself.', $says );
		self::assertStringContainsString( 'Do not call this again in this edition; once it is done, read the changed objects to check the result.', $says, 'The closing sentence: no «try again».' );
		self::assertStringNotContainsString( 'try again', $says );
		self::assertDoesNotMatchRegularExpression( '/€|\$|CHF|price|buy|purchase|checkout|https?:\/\/(?!127\.0\.0\.1)/i', $says, 'No price and no link to buy.' );
	}

	/* --------------------------- «klick-nummern»: the inventory is whole */

	/**
	 * «klick-nummern», the way of the assistant. Prüft, with a copy without a
	 * single image and an inventory in several packages: a page with ordinary
	 * numbers in fields nobody knows goes live once every package is here.
	 * Without the last one, or one between, the page stays, and the answer
	 * names the field and the way, and claims no reference that is missing.
	 * Sonst: red at 155b08ff: each such page stays, whatever the assistant
	 * takes over, and is told of an object that is not there.
	 */
	public function testAPageWithOrdinaryNumbersGoesLiveOnceTheAssistantTookTheWholeSeries(): void {
		AB_MCP_IT_Edition::pro();
		$here  = self::changed( array( 'ueber' ) )['ueber'];
		$there = (int) \AB_MCP_IT_Sites::rows( 'b', 'posts', array( 'post_name' => 'ueber' ) )[0]['ID'];
		self::assertSame( array(), \AB_MCP_IT_Sites::rows( 'b', 'posts', array( 'post_type' => 'attachment' ) ) );
		self::b( array_map( static fn( string $key, string $value ): array => array( 'op' => 'update_meta', 'post' => $there, 'key' => $key, 'value' => $value ), array( 'gesehen', 'preis', 'sterne' ), array( '1734567890', '20', '5' ) ) );
		$ids = self::staged( 4 );
		self::assertGreaterThan( 3, count( $ids ) );
		foreach ( array( 'without the last' => array_slice( $ids, 0, -1 ), 'one between is missing' => array_merge( array_slice( $ids, 0, -2 ), array_slice( $ids, -1 ) ) ) as $what => $part ) {
			$run  = self::begun( self::planned( array( 'post:ueber' ), array(), $part )['args'] );
			$done = self::finish( (int) $run['run_id'] );
			self::assertSame( 'closed_aborted', $done['state'], $what );
			self::assertStringContainsString( 'Eins', self::content_a( $here ), $what );
			$found = $done['step']['result']['findings'][0];
			self::assertSame( array( '*:possible_reference', 'gesehen' ), array( $found['lock'], $found['facts']['field'] ), $what );
			self::assertStringContainsString( 'the report does not have every package of the inventory of the staging site, so it is open whether a number in the meta key gesehen names an object there (1734567890). Fetch the series from the first missing package on: ', $found['message'], $what );
			self::assertStringContainsString( 'Then call wp_site_diff with all packages of that one series and plan again', $found['message'], $what );
			self::assertDoesNotMatchRegularExpression( '/counterpart|equals the staging id/', $found['message'], $what );
		}
		$run = self::begun( self::planned( array( 'post:ueber' ), array(), $ids )['args'] );
		self::assertSame( 'closed_done', self::finish( (int) $run['run_id'] )['state'] );
		self::assertStringContainsString( 'Zwei', self::content_a( $here ) );
		self::assertSame( array( '1734567890', '20', '5' ), array_map( static fn( string $key ): string => get_post_meta( $here, $key, true ), array( 'gesehen', 'preis', 'sterne' ) ) );
	}

	/* ----------------------------------------------------------------- T2 */

	/**
	 * T2. Prüft: the edition is read fail closed: 'pro', 'agency' and 'trial'
	 * give the preview as before; an empty string, 'enterprise', true and an
	 * array give the refusal.
	 * Sonst (Rot): a cast to a string or a loose comparison lets true through.
	 */
	public function testTheEditionIsReadFailClosed(): void {
		self::changed( array( 'ueber' ) );
		$args = self::planned( array( 'post:ueber' ) )['args'];
		foreach ( array( 'pro', 'agency', 'trial' ) as $edition ) {
			add_filter( 'ab_mcp_site_edition', static fn() => $edition );
			self::previewed( self::push( $args ), $edition );
			remove_all_filters( 'ab_mcp_site_edition' );
		}
		foreach ( array( '' => '', 'enterprise' => 'enterprise', 'true' => true, 'an array' => array( 'pro' ), 'PRO' => 'PRO' ) as $name => $edition ) {
			add_filter( 'ab_mcp_site_edition', static fn() => $edition );
			self::refused( self::push( $args ), 'Edition ' . $name );
			remove_all_filters( 'ab_mcp_site_edition' );
		}
		self::assertSame( 0, self::runs() );
	}

	/* ----------------------------------------------------------------- T3 */

	/**
	 * T3. Prüft: the same plan through the abilities adapter
	 * (AB_MCP_Own_Abilities::execute(), the connection user) is refused the
	 * same way; wp_run_ability with the name of the ability of wp_site_push
	 * runs nothing, as before.
	 * Sonst (Rot): the lock holds for a token only, and the adapter plans.
	 */
	public function testInFreeTheAbilitiesAdapterBeginsNoRun(): void {
		self::changed( array( 'ueber' ) );
		$args = self::planned( array( 'post:ueber' ) )['args'];
		AB_MCP_Settings::set( AB_MCP_Own_Abilities::SETTING, true );
		self::assertSame( 'user', AB_MCP_Staging_Gate::connection()['kind'] );

		self::refused( AB_MCP_Own_Abilities::execute( 'wp_site_push', $args ), 'The adapter' );
		$own = AB_MCP_Ability_Broker::run(
			array(
				'name'  => AB_MCP_Own_Abilities::ability_name( 'wp_site_push' ),
				'input' => $args,
			)
		);
		self::assertInstanceOf( \WP_Error::class, $own );
		self::assertSame( 'ab_mcp_ability_own', $own->get_error_code(), $own->get_error_message() );
		self::assertSame( 0, self::runs(), 'No run.' );
	}

	/* ----------------------------------------------------------------- T4 */

	/**
	 * T4. Prüft: a preview made under Pro, then the licence ends: the call
	 * confirmed with its token is refused and makes no run; and a run begun
	 * under Pro is not given back to the same plan in Free (the replay of
	 * decision 15 lies behind the lock).
	 * Sonst (Rot): the lock stands in the preview alone, and the token of
	 * before begins the run.
	 */
	public function testATokenOfTheTimeWithTheLicenceBeginsNoRunAfterIt(): void {
		self::changed( array( 'ueber' ) );
		$args = self::planned( array( 'post:ueber' ) )['args'];
		AB_MCP_IT_Edition::pro();
		$preview = self::previewed( self::push( $args ), 'Pro' );
		AB_MCP_IT_Edition::end();
		self::refused( self::push( $args + array( 'confirm_token' => $preview['confirm_token'] ) ), 'The token of before' );
		self::assertSame( 0, self::runs(), 'No run.' );

		AB_MCP_IT_Edition::reset();
		AB_MCP_IT_Edition::pro();
		$preview = self::previewed( self::push( $args ), 'Pro again' );
		$run     = self::push( $args + array( 'confirm_token' => $preview['confirm_token'] ) );
		self::assertIsArray( $run, is_wp_error( $run ) ? $run->get_error_message() : '' );
		self::assertSame( 'open', $run['state'] );
		AB_MCP_IT_Edition::end();
		$again = self::push( $args + array( 'confirm_token' => $preview['confirm_token'] ) );
		self::refused( $again, 'The same plan, its run open' );
		self::refused( self::push( $args ), 'Its preview' );
		self::assertSame( 1, self::runs(), 'The run of before, no other.' );
	}

	/* ----------------------------------------------------------------- T5 */

	/**
	 * T5. Prüft: in Free the person is free: with the edition Free (no
	 * filter at all) the click of the person on the page («Take over» with
	 * its form, the switch of the person open) begins and closes its run,
	 * while the same account over the tool is refused; «Take this pair back»
	 * on the page takes the pair back to the end of its way back.
	 * Sonst (Rot): the condition hangs on the mode of one piece or on the
	 * head of call() instead of the connection, and the click is refused.
	 */
	public function testInFreeThePersonTakesOverAndBackOnThePage(): void {
		$here = self::changed( array( 'ueber' ) )['ueber'];
		self::assertFalse( has_filter( 'ab_mcp_site_edition' ), 'Free.' );
		$made = AB_MCP_Staging_Gate::as_person( static fn(): array => self::planned( array( 'post:ueber' ) ) );
		self::assertIsArray( $made );
		$report_id = (string) $made['report']['report_id'];
		$n         = (int) self::entry( $made['report']['all'], 'post:ueber' )['n'];
		$form      = AB_MCP_Staging_Gate::as_person( static fn() => AB_MCP_Sync_Push::plan_for_person( array( 'report_id' => $report_id, 'entry' => $n ) ) );
		self::assertIsArray( $form, is_wp_error( $form ) ? $form->get_error_message() : '' );

		self::refused( self::push( self::planned( array( 'post:ueber' ) )['args'] ), 'The same account over the tool' );
		$said = AB_MCP_Transfer::take_over( $report_id, $n, (string) $form['form'], true );
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_message() : '' );
		self::assertSame( 1, self::runs(), $said );
		$run = AB_MCP_Sync_Run::get( (int) $GLOBALS['wpdb']->get_var( 'SELECT MAX(run_id) FROM `' . AB_MCP_Sync_Schema::table( 'runs' ) . '`' ) ); // phpcs:ignore WordPress.DB
		self::assertSame( array( 'push', 'closed_done' ), array( $run['type'], $run['state'] ), $said );
		self::assertStringContainsString( 'Zwei', self::content_a( $here ) );

		$seq   = (int) array_key_first( self::writes_of( (int) $run['run_id'] ) );
		$forms = array_column( AB_MCP_Transfer::view( array( 'run' => (int) $run['run_id'] ) )['run']['pairs'], 'plan_state', 'seq' );
		$back  = AB_MCP_Transfer::take_back( (int) $run['run_id'], $seq, (string) ( $forms[ $seq ] ?? '' ), true );
		self::assertIsString( $back, is_wp_error( $back ) ? $back->get_error_message() : '' );
		self::assertStringStartsWith( 'Taken back', $back );
		$revert = AB_MCP_Sync_Run::get( (int) $GLOBALS['wpdb']->get_var( 'SELECT MAX(run_id) FROM `' . AB_MCP_Sync_Schema::table( 'runs' ) . '`' ) ); // phpcs:ignore WordPress.DB
		self::assertSame( 'revert', $revert['type'] );
		self::assertContains( $revert['state'], array( 'closed_reverted', 'closed_findings' ), $back );
		self::assertStringContainsString( 'Eins', self::content_a( $here ), $back );
	}

	/* ----------------------------------------------------------------- T6 */

	/**
	 * T6. Prüft: a run begun under Pro, one write step done, then the
	 * licence ends: next and step are refused with both ways (with Pro again
	 * next goes on; or action=abort, then the person takes the pairs back on
	 * the page), the run stays open, its next write step planned, nothing
	 * written; status answers. With Pro again next goes on. In Free abort
	 * closes it, and the person takes a written pair back on the page.
	 * Sonst (Rot): next writes the next object in Free.
	 */
	public function testARunOfTheAssistantStandsInFreeAndIsNotSilent(): void {
		$here = self::changed( array( 'ueber', 'kontakt', 'team' ) );
		$args = self::planned( array( 'post:ueber', 'post:kontakt', 'post:team' ) )['args'];
		AB_MCP_IT_Edition::pro();
		$preview = self::previewed( self::push( $args ), 'Pro' );
		$run     = self::push( $args + array( 'confirm_token' => $preview['confirm_token'] ) );
		self::assertIsArray( $run, is_wp_error( $run ) ? $run->get_error_message() : '' );
		$run_id = (int) $run['run_id'];
		self::one_more_write( $run_id );
		$writes = self::writes_of( $run_id );
		$before = array_map( static fn( int $id ): string => self::content_a( $id ), $here );

		AB_MCP_IT_Edition::end();
		$says = self::refused( self::push( array( 'action' => 'next', 'run_id' => $run_id ) ), 'next in Free' );
		self::assertStringContainsString( sprintf( 'Run %d', $run_id ), $says );
		self::assertStringContainsString( 'action=next', $says, 'The way with Pro again.' );
		self::assertStringContainsString( 'action=abort', $says, 'The way in Free.' );
		self::assertStringContainsString( AB_MCP_Guidance::settings_url( AB_MCP_Transfer::ANCHOR ), $says, 'The address of the page.' );
		self::assertStringNotContainsString( 'try again', $says );
		$planned = (int) array_search( 'planned', $writes, true );
		self::assertGreaterThan( 0, $planned, 'A write step is still planned.' );
		self::refused( self::push( array( 'action' => 'step', 'run_id' => $run_id, 'seq' => $planned ) ), 'step in Free' );
		self::assertSame( 'open', AB_MCP_Sync_Run::get( $run_id )['state'], 'The run stays open.' );
		self::assertSame( $writes, self::writes_of( $run_id ), 'No step moved.' );
		self::assertSame( $before, array_map( static fn( int $id ): string => self::content_a( $id ), $here ), 'Nothing written.' );
		$status = self::push( array( 'action' => 'status', 'run_id' => $run_id ) );
		self::assertIsArray( $status, is_wp_error( $status ) ? $status->get_error_message() : '' );
		self::assertSame( 'open', $status['state'] );

		AB_MCP_IT_Edition::reset();
		AB_MCP_IT_Edition::pro();
		self::one_more_write( $run_id );

		AB_MCP_IT_Edition::end();
		$closed = self::push( array( 'action' => 'abort', 'run_id' => $run_id ) );
		self::assertIsArray( $closed, is_wp_error( $closed ) ? $closed->get_error_message() : '' );
		self::assertSame( 'closed_aborted', AB_MCP_Sync_Run::get( $run_id )['state'] );
		$seq   = (int) array_search( 'done', self::writes_of( $run_id ), true );
		$forms = array_column( AB_MCP_Transfer::view( array( 'run' => $run_id ) )['run']['pairs'], 'plan_state', 'seq' );
		$back  = AB_MCP_Transfer::take_back( $run_id, $seq, (string) ( $forms[ $seq ] ?? '' ), true );
		self::assertIsString( $back, is_wp_error( $back ) ? $back->get_error_message() : '' );
		self::assertStringStartsWith( 'Taken back', $back );
	}

	/* ----------------------------------------------------------------- T7 */

	/**
	 * T7. Prüft: in Free wp_site_revert action=plan begins no new way back
	 * for a run of the assistant whose way back has not begun, and answers
	 * with the way of the person on the page «Staging» as it goes for the
	 * run (N4): open, first action=abort; interrupted, first «Close as
	 * checked»; closed, «Take this pair back» per pair from its steps; a
	 * closed run that wrote nothing, that there is nothing to take back.
	 * Each with the address of the page and the closing sentence without
	 * «try again»; no token and no run of the way back come of it.
	 * Sonst (Rot): the preview of the way back comes.
	 */
	public function testInFreeTheAssistantPlansNoNewWayBackAndIsGivenTheWayOfThePerson(): void {
		self::changed( array( 'ueber', 'kontakt', 'team' ) );
		$url    = AB_MCP_Guidance::settings_url( AB_MCP_Transfer::ANCHOR );
		$run_id = self::begun_under_pro( array( 'post:ueber', 'post:kontakt' ) );
		self::one_more_write( $run_id );
		AB_MCP_IT_Edition::end();
		$runs = self::runs();
		$plan = array( 'action' => 'plan', 'run_id' => $run_id );

		$says = self::refused( self::revert( $plan ), 'Open' );
		self::assertStringContainsString( sprintf( 'run %d', $run_id ), $says );
		self::assertStringContainsString( 'wp_site_push action=abort', $says, 'Open: first the abort.' );
		self::assertStringContainsString( '«Take this pair back»', $says );
		self::assertStringContainsString( $url, $says, 'The address of the page.' );
		self::assertStringContainsString( 'Do not call this again in this edition', $says );
		self::assertStringNotContainsString( 'try again', $says );
		self::assertSame( 'open', AB_MCP_Sync_Run::get( $run_id )['state'] );

		self::assertTrue( AB_MCP_Sync_Run::update_step( $run_id, self::planned_of( $run_id, 'write' ), array( 'state' => 'begun' ), 'planned' ) );
		$says = self::refused( self::revert( $plan ), 'Interrupted' );
		self::assertSame( 'interrupted', AB_MCP_Sync_Run::get( $run_id )['state'] );
		self::assertStringContainsString( '«Close as checked»', $says, 'Interrupted: first the close of the person.' );
		self::assertStringNotContainsString( 'action=abort', $says );
		self::assertStringContainsString( '«Take this pair back»', $says );
		self::assertStringContainsString( $url, $says );

		$done = AB_MCP_Transfer::close_checked( $run_id, (string) AB_MCP_Transfer::view()['interrupted']['print'], true );
		self::assertIsString( $done, is_wp_error( $done ) ? $done->get_error_message() : '' );
		$says = self::refused( self::revert( $plan ), 'Closed' );
		self::assertStringContainsString( '«Steps»', $says, 'Closed: its steps on the page.' );
		self::assertStringContainsString( '«Take this pair back»', $says );
		self::assertStringContainsString( $url, $says );
		self::assertSame( $runs, self::runs(), 'No run of the way back.' );

		AB_MCP_IT_Edition::reset();
		$empty = self::begun_under_pro( array( 'post:team' ) );
		AB_MCP_IT_Edition::end();
		self::assertIsArray( self::push( array( 'action' => 'abort', 'run_id' => $empty ) ) );
		self::assertStringContainsString( sprintf( 'No step of run %d wrote anything to take back so far.', $empty ), self::refused( self::revert( array( 'action' => 'plan', 'run_id' => $empty ) ), 'Nothing written' ) );
	}

	/* ----------------------------------------------------------------- T8 */

	/**
	 * T8. Prüft: a way back begun under Pro ends or is closed in Free (N1,
	 * N2): (a) the run reverting goes on with wp_site_revert action=next to
	 * closed_reverted or closed_findings; (b) interrupted on its way back,
	 * action=plan without steps leads it on (preview and token), then next
	 * to its close; (c) an open run of the way back (type revert) keeps the
	 * answer of its plan, is closed by wp_site_push action=abort as
	 * closed_aborted, and the answer names no wp_site_revert action=plan but
	 * the way of the person for the run that wrote; then the site takes a
	 * new run.
	 * Sonst (Rot): the lock is too broad (the run stays reverting, or the
	 * way back is not led on), or the abort sends the assistant to a call
	 * that is refused in Free.
	 */
	public function testAWayBackBegunUnderProEndsInFree(): void {
		self::changed( array( 'a1', 'a2', 'b1', 'b2', 'c1', 'c2' ) );
		$closed = array( 'closed_reverted', 'closed_findings' );

		$run_id = self::begun_under_pro( array( 'post:a1', 'post:a2' ) );
		self::one_more_write( $run_id );
		self::assertSame( 'reverting', self::way_back_begun( $run_id, '(a) Pro' )['state'] );
		AB_MCP_IT_Edition::end();
		self::assertContains( self::way_back_closed( $run_id, '(a)' ), $closed, '(a) reverting ends in Free.' );

		AB_MCP_IT_Edition::reset();
		$run_id = self::begun_under_pro( array( 'post:b1', 'post:b2' ) );
		self::one_more_write( $run_id );
		self::assertSame( 'reverting', self::way_back_begun( $run_id, '(b) Pro' )['state'] );
		self::assertTrue( AB_MCP_Sync_Run::update_step( $run_id, self::planned_of( $run_id, 'revert' ), array( 'state' => 'begun' ), 'planned' ) );
		AB_MCP_IT_Edition::end();
		self::assertSame( 'interrupted', AB_MCP_Sync_Run::settle( AB_MCP_Sync_Run::get( $run_id ) )['state'] );
		self::assertSame( 'reverting', self::way_back_begun( $run_id, '(b) Free, led on' )['state'] );
		self::assertContains( self::way_back_closed( $run_id, '(b)' ), $closed, '(b) led on and ended in Free.' );

		AB_MCP_IT_Edition::reset();
		$run_id = self::begun_under_pro( array( 'post:c1', 'post:c2' ) );
		self::finish( $run_id );
		$way = (int) self::way_back_begun( $run_id, '(c) Pro' )['run_id'];
		self::assertSame( array( 'revert', 'open' ), array( AB_MCP_Sync_Run::get( $way )['type'], AB_MCP_Sync_Run::get( $way )['state'] ) );
		AB_MCP_IT_Edition::end();
		$kept = self::revert( array( 'action' => 'plan', 'run_id' => $way ) );
		self::assertSame( 'ab_mcp_sync_revert_type', is_wp_error( $kept ) ? $kept->get_error_code() : null, '(c) A run of the way back keeps its answer.' );
		$aborted = self::push( array( 'action' => 'abort', 'run_id' => $way ) );
		self::assertIsArray( $aborted, is_wp_error( $aborted ) ? $aborted->get_error_message() : '' );
		self::assertSame( 'closed_aborted', AB_MCP_Sync_Run::get( $way )['state'] );
		self::assertStringNotContainsString( 'wp_site_revert action=plan', $aborted['next'], '(c) No call that is refused in Free.' );
		self::assertStringContainsString( sprintf( 'run %d', $run_id ), $aborted['next'], '(c) The run that wrote.' );
		self::assertStringContainsString( '«Take this pair back»', $aborted['next'] );
		self::assertNull( AB_MCP_Sync_Run::open_run(), 'The site takes a new run.' );
	}

	/* ----------------------------------------------------------------- T9 */

	/**
	 * T9 (part 3, the texts; N6). Prüft: in Free wp_site_push action=status
	 * and wp_staging_status answer as before, and where no run is open they
	 * name the takeover of the person on the page with its address, not
	 * action=plan; an open run of the assistant is named as standing (with
	 * Pro action=next, or action=abort), a closed one with the way of the
	 * person on the page («Steps»), never wp_site_revert action=plan; a run
	 * that is not there is named without action=plan. With Pro the words of
	 * before.
	 * Sonst (Rot): the old wording sends the assistant to a call Free
	 * refuses, or a lock at the head of call() hits status.
	 */
	public function testT9InFreeTheStatusNamesTheWayOfThePerson(): void {
		self::changed( array( 'ueber', 'kontakt' ) );
		$url  = AB_MCP_Guidance::settings_url( '', 'staging' );
		$none = self::push( array( 'action' => 'status' ) );
		self::assertIsArray( $none, is_wp_error( $none ) ? $none->get_error_message() : '' );
		self::assertSame( 'No run is open on this site. In this edition a takeover begins with the person on the page AlphaBridge → Staging: ' . $url, $none['next'] );
		$staging = AB_MCP_Transfer::status()['next'];
		self::assertSame( 'No run is open. In this edition the person puts the state of the staging site live on the page AlphaBridge → Staging with «Put this state live», which first shows what will go live; «Undo» there takes the last click back. The page: ' . $url, $staging );
		self::assertStringNotContainsString( '(wp_site_push)', $staging );
		$unknown = self::push( array( 'action' => 'status', 'run_id' => 999 ) );
		self::assertSame( 'ab_mcp_sync_run_unknown', is_wp_error( $unknown ) ? $unknown->get_error_code() : null );
		self::assertStringNotContainsString( 'action=plan', $unknown->get_error_message() );

		$run_id = self::begun_under_pro( array( 'post:ueber', 'post:kontakt' ) );
		self::one_more_write( $run_id );
		self::assertStringStartsWith( 'Go on with action=next', AB_MCP_Sync_Run::way( AB_MCP_Sync_Run::get( $run_id ) ), 'Pro: as before.' );
		AB_MCP_IT_Edition::end();
		$open = self::push( array( 'action' => 'status', 'run_id' => $run_id ) );
		self::assertIsArray( $open, is_wp_error( $open ) ? $open->get_error_message() : '' );
		self::assertSame( 'This run takes no step in this edition: with AlphaBridge Pro, active with a licence, action=next goes on; or action=abort closes it, as «Abort» in its row on the page AlphaBridge → Staging does.', $open['next'] );
		self::assertStringContainsString( 'This run takes no step in this edition', AB_MCP_Transfer::status()['next'] );
		$aborted = self::push( array( 'action' => 'abort', 'run_id' => $run_id ) );
		self::assertIsArray( $aborted, is_wp_error( $aborted ) ? $aborted->get_error_message() : '' );
		$closed = AB_MCP_Sync_Run::way( AB_MCP_Sync_Run::get( $run_id ) );
		self::assertStringStartsWith( sprintf( 'The run is closed. On the page AlphaBridge → Staging the person opens run %d with «Steps» in the list of runs.', $run_id ), $closed );
		self::assertStringNotContainsString( 'wp_site_revert action=plan', $closed );
		$next = self::revert( array( 'action' => 'next', 'run_id' => $run_id ) );
		self::assertInstanceOf( \WP_Error::class, $next );
		self::assertStringNotContainsString( 'action=plan', $next->get_error_message(), 'No way back is running: the way of the person.' );
		self::assertStringContainsString( '«Steps»', $next->get_error_message() );
	}

	/**
	 * Herkunft Person (the confirmation by Codex, part 3). Prüft: a run the
	 * person began on the page, open, is named to the WordPress adapter of
	 * the same account (wp_site_push action=status, wp_staging_status)
	 * without action=next, with the way on the page and its address, in
	 * Free and with Pro alike.
	 * Sonst (Rot): the status sends the assistant to action=next of a run
	 * only the page goes on with.
	 */
	public function testARunOfThePersonIsNamedWithItsWayOnThePage(): void {
		self::changed( array( 'ueber' ) );
		$url       = AB_MCP_Guidance::settings_url( AB_MCP_Transfer::ANCHOR );
		$made      = AB_MCP_Staging_Gate::as_person( static fn(): array => self::planned( array( 'post:ueber' ) ) );
		$report_id = (string) $made['report']['report_id'];
		$n         = (int) self::entry( $made['report']['all'], 'post:ueber' )['n'];
		$form      = AB_MCP_Staging_Gate::as_person( static fn() => AB_MCP_Sync_Push::plan_for_person( array( 'report_id' => $report_id, 'entry' => $n ) ) );
		self::assertIsArray( $form, is_wp_error( $form ) ? $form->get_error_message() : '' );
		$begun = AB_MCP_Transfer::begin_piece( $report_id, $n, (string) $form['form'], true );
		self::assertIsArray( $begun, is_wp_error( $begun ) ? $begun->get_error_message() : '' );
		$run_id = (int) $begun['run_id'];
		self::assertSame( 'open', AB_MCP_Sync_Run::get( $run_id )['state'] );
		foreach ( array( 'Free' => null, 'Pro' => 'pro' ) as $edition => $set ) {
			if ( null !== $set ) {
				AB_MCP_IT_Edition::pro();
			}
			$status = self::push( array( 'action' => 'status' ) );
			self::assertIsArray( $status, is_wp_error( $status ) ? $status->get_error_message() : '' );
			foreach ( array( 'status' => $status['next'], 'wp_staging_status' => AB_MCP_Transfer::status()['next'] ) as $where => $said ) {
				self::assertStringNotContainsString( 'action=next', $said, "$edition, $where" );
				self::assertStringContainsString( sprintf( 'Run %d was begun by a person on the page AlphaBridge → Staging and goes on there', $run_id ), $said, "$edition, $where" );
				self::assertStringContainsString( $url, $said, "$edition, $where" );
			}
		}
	}

	/* ------------------------------------------------- end of the branch */

	/**
	 * H1 (Codex at the end of the branch, 1). Prüft: a way back the person
	 * begins on the page belongs to the person (the switch of the person
	 * open, as a takeover): «Take this pair back» makes a run of the person;
	 * the WordPress adapter of the same account (connection user) is refused
	 * action=next on such a way back with its way on the page and writes
	 * nothing, its status names no action=next; the person goes on with it
	 * on the page to its end, as before.
	 * Sonst (Rot): the way back of the page carries the connection user of
	 * the adapter, and the AI takes the pair back in Free.
	 */
	public function testAWayBackOfThePersonGoesOnOnThePageOnly(): void {
		$here = self::changed( array( 'ueber', 'kontakt' ) );
		$url  = AB_MCP_Guidance::settings_url( AB_MCP_Transfer::ANCHOR );

		$run_id        = self::person_took_over( 'post:ueber' );
		[ $seq, $form ] = self::pair_form( $run_id );
		$back          = AB_MCP_Transfer::take_back( $run_id, $seq, $form, true );
		self::assertIsString( $back, is_wp_error( $back ) ? $back->get_error_message() : '' );
		self::assertStringStartsWith( 'Taken back', $back );
		$way = AB_MCP_Sync_Run::get( (int) $GLOBALS['wpdb']->get_var( 'SELECT MAX(run_id) FROM `' . AB_MCP_Sync_Schema::table( 'runs' ) . '`' ) ); // phpcs:ignore WordPress.DB
		self::assertSame( 'revert', $way['type'] );
		self::assertTrue( AB_MCP_Sync_AI_Run::of_person( $way ), 'The way back of «Take this pair back» is the person\'s.' );

		// Open, as the page begins it before it goes on with it.
		$run_id        = self::person_took_over( 'post:kontakt' );
		[ $seq, $form ] = self::pair_form( $run_id );
		$begun         = AB_MCP_Staging_Gate::as_person( static fn() => AB_MCP_Sync_Revert::begin_for_person( array( 'run_id' => $run_id, 'steps' => array( $seq ) ), $form, true ) );
		self::assertIsArray( $begun, is_wp_error( $begun ) ? $begun->get_error_message() : '' );
		$way  = (int) $begun['run_id'];
		$next = self::revert( array( 'action' => 'next', 'run_id' => $way ) );
		self::assertInstanceOf( \WP_Error::class, $next, 'The adapter goes on with no way back of the person.' );
		self::assertSame( 'ab_mcp_sync_run_foreign', $next->get_error_code() );
		self::assertStringContainsString( sprintf( 'Run %d is a way back a person began on the page AlphaBridge → Staging and goes on there', $way ), $next->get_error_message() );
		self::assertStringContainsString( $url, $next->get_error_message() );
		self::assertStringContainsString( 'Zwei', self::content_a( $here['kontakt'] ), 'The adapter wrote nothing back.' );
		$status = self::push( array( 'action' => 'status' ) );
		self::assertIsArray( $status, is_wp_error( $status ) ? $status->get_error_message() : '' );
		self::assertStringNotContainsString( 'action=next', $status['next'] );
		self::assertStringContainsString( sprintf( 'Run %d is a way back a person began', $way ), $status['next'] );

		$row = AB_MCP_Transfer::run_row( AB_MCP_Sync_Run::get( $way ), null );
		self::assertTrue( $row['go_on'], 'The person goes on with it on the page.' );
		self::assertNull( $row['checked'] );
		$said = AB_MCP_Transfer::go_on( $way );
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_message() : '' );
		self::assertStringStartsWith( 'Taken back', $said );
		self::assertStringContainsString( 'Eins', self::content_a( $here['kontakt'] ), $said );
	}

	/**
	 * M4 (Codex at the end of the branch, 4). Prüft: a way back of content
	 * begun under Pro over a token (reverting, no step of it run yet), then
	 * the licence ends and the token is gone: the page offers «Close as
	 * checked» in its row; the close writes nothing back, says what stays,
	 * and the site takes a new takeover again.
	 * Sonst (Rot): the person can neither go on with it, nor abort it, nor
	 * close it, and the one open run stays taken.
	 */
	public function testAWayBackWithoutItsConnectionIsClosedAsCheckedOnThePage(): void {
		$here  = self::changed( array( 'd1', 'd2' ) );
		$token = new ReflectionProperty( AB_MCP_Auth::class, 'current_token_hash' );
		$token->setValue( null, str_repeat( 'c', 64 ) );
		$run_id = self::begun_under_pro( array( 'post:d1', 'post:d2' ) );
		self::one_more_write( $run_id );
		self::assertSame( 'reverting', self::way_back_begun( $run_id, 'Pro, a token' )['state'] );
		AB_MCP_IT_Edition::end();
		$token->setValue( null, '' );
		$before = array_map( array( self::class, 'content_a' ), $here );

		$row = AB_MCP_Transfer::run_row( AB_MCP_Sync_Run::get( $run_id ), null );
		self::assertFalse( $row['go_on'] );
		self::assertFalse( $row['abort'] );
		self::assertIsString( $row['checked'], 'The page offers «Close as checked».' );
		$said = AB_MCP_Transfer::close_checked( $run_id, (string) $row['checked'], true );
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_message() : '' );
		self::assertStringStartsWith( sprintf( 'Run %d is closed as checked: nothing was put back', $run_id ), $said );
		self::assertSame( 'closed_checked', AB_MCP_Sync_Run::get( $run_id )['state'], $said );
		self::assertSame( $before, array_map( array( self::class, 'content_a' ), $here ), 'Nothing was written back.' );
		self::assertNull( AB_MCP_Sync_Run::open_run(), 'The one open run is free.' );
		$left = array_search( true, array_map( static fn( string $c ): bool => str_contains( $c, 'Eins' ), $before ), true );
		self::assertIsString( $left, 'A page the run did not write.' );
		self::person_took_over( 'post:' . $left );
	}
}
