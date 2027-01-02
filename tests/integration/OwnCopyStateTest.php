<?php
/**
 * What a staging copy this site makes of itself got is noted before its guard
 * goes (the step state, AB_MCP_Own_Copy_Arrive::state(),
 * AB_MCP_Sync_Pickup::arrival()): with two WordPress in one database, over
 * HTTP, the whole way from the click to the copy that is open, and then what a
 * person sees who fetches from it and puts its state live.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Process;
use AB_MCP_IT_Sites;
use AB_MCP_Own_Copy as Copy;
use AB_MCP_Own_Copy_Arrive as Arrive;
use AB_MCP_Own_Copy_Config as Config;
use AB_MCP_Put_Live as Put;
use AB_MCP_Sync_Anchor as Anchor;
use AB_MCP_Sync_Pairs as Pairs;
use AB_MCP_Sync_Pickup as Pickup;
use AB_MCP_Sync_Report as Report;
use AB_MCP_Sync_Start as Start;
use AB_MCP_Transfer as Transfer;
use PHPUnit\Framework\TestCase;
use WP_Error;

require_once __DIR__ . '/support/trait-own-copy-arrives.php';

final class OwnCopyStateTest extends TestCase {

	use OwnCopyArrives;

	private const ITS = 'The copy';

	/** The public name of this site. */
	private const LIVE = 'https://live.example.com';

	private const CONSENT = 'ab_mcp_copy_consent';

	protected function tearDown(): void {
		Pickup::$clock = null;
		Pickup::cancel();
		delete_option( Put::OPTION );
		$this->ends_here();
	}

	/* ------------------------------------------------------------ helpers */

	/** The order with every step, the one under test too. */
	private static function whole( array $with = array() ): array {
		return $with + array( 'state' => array( Arrive::class, 'state' ) );
	}

	/** The copy gets ready: $while runs once the state of this site is noted and before the copy has a row, $after once it has every one. */
	private function arrives( ?callable $while = null, ?callable $after = null, array $with = array() ): void {
		self::click();
		$this->to( 'tables', self::whole( $with ) );
		null === $while || $while();
		$this->to( 'report', self::whole( $with ) );
		null === $after || $after();
		// Where this server is busy, the request that has the copy report ends before it is answered: the next one comes later.
		for ( $n = 0; $n < 4 && null !== self::row( \AB_MCP_Sync_Copy::OPTION_MARK, 'abs1_' ); $n++ ) {
			$n > 0 && self::later();
			self::assertSame( 'waits', $this->turn( self::whole( $with ) ) );
			for ( $i = 0; $i < 150 && null !== self::row( \AB_MCP_Sync_Copy::OPTION_MARK, 'abs1_' ); $i++ ) {
				usleep( 100000 );
			}
		}
		$this->to( 'open', self::whole( $with ) );
		self::assertSame( 'done', $this->turn( self::whole( $with ) ) );
	}

	/** A person fetches, to the end. */
	private static function fetch(): void {
		wp_cache_flush();
		$said = Pickup::begin( true );
		for ( $n = 0; $n < 60 && is_string( $said ) && 'done' !== Pickup::state()['stage']; $n++ ) {
			$said = Pickup::go_on();
		}
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() : '' );
	}

	/** The entries of the report of the person, each by kind, subtype and ref on the copy, or here. */
	private static function entries(): array {
		$out = \AB_MCP_Staging_Gate::as_person( static function (): array {
			$found = Report::find( Report::mine(), Anchor::active()['source_id'] );
			self::assertIsArray( $found );
			$all = array();
			foreach ( $found['index']['parts'] as $part ) {
				$all = array_merge( $all, \AB_MCP_Sync_Proposal::read_part( $found['gid'], $part, Report::concurrent() ) );
			}
			return $all;
		} );
		self::assertIsArray( $out );
		$by = array();
		foreach ( $out as $entry ) {
			$ref = $entry['ref'] ?? $entry['staging']['ref'] ?? $entry['live']['ref'] ?? '';
			$by[ $entry['kind'] . '|' . ( $entry['subtype'] ?? '' ) . '|' . ( is_scalar( $ref ) ? $ref : wp_json_encode( $ref ) ) ] = $entry;
		}
		return $by;
	}

	/** What the report calls a change of the copy, and what it would write: its result and its action by entry. */
	private static function changes(): array {
		$out = array();
		foreach ( self::entries() as $key => $entry ) {
			// Of an option without a field of its own, the server and the tables nobody says anything.
			$named = ! in_array( $entry['kind'], array( 'option', 'environment' ), true ) && ( in_array( $entry['result'] ?? '', Transfer::COPY_CHANGED, true ) || in_array( $entry['action'] ?? '', array( 'take_over', 'create', 'choose', 'remove', 'delete', 'pair' ), true ) );
			if ( $named || Transfer::stayed( $entry ) > 0 ) {
				$out[ $key ] = ( $entry['result'] ?? '' ) . ' ' . ( $entry['action'] ?? '' );
			}
		}
		return $out;
	}

	/** How many changes the card says are only on the copy. */
	private static function number(): int {
		return (int) ( Transfer::view()['put']['n'] ?? 0 );
	}

	/** A person puts everything live: the last answer. */
	private static function puts_live(): array {
		$phase = static function (): array {
			wp_cache_delete( Put::OPTION, 'options' );
			return (array) ( ( (array) get_option( Put::OPTION, array() ) )[0] ?? array() );
		};
		$said = Put::step( '', '', true );
		for ( $n = 0; $n < 60 && 'check' === ( $phase()['phase'] ?? '' ); $n++ ) {
			$said = Put::step( '', '', true );
		}
		if ( 'confirm' !== ( $phase()['phase'] ?? '' ) ) {
			return array( is_wp_error( $said ) ? $said->get_error_message() : (string) $said );
		}
		$said = Put::step( 'go', $phase()['print'], true );
		for ( $n = 0; $n < 200 && 'take' === ( $phase()['phase'] ?? '' ) && empty( $phase()['stop'] ); $n++ ) {
			$said = Put::step( '', '', true );
		}
		self::assertSame( 'done', $phase()['phase'] ?? '', is_wp_error( $said ) ? $said->get_error_message() : (string) $said );
		return array( is_wp_error( $said ) ? $said->get_error_message() : (string) $said );
	}

	/** A page of this site. */
	private static function page( string $name, string $content, array $more = array() ): int {
		$id = wp_insert_post( wp_slash( $more + array( 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => $name, 'post_title' => $name, 'post_content' => $content ) ), true );
		self::assertIsInt( $id );
		return $id;
	}

	/** Somebody writes this into a page of this site. */
	private static function writes( int $id, string $content ): void {
		self::assertSame( $id, wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => $content ) ), true ) );
	}

	/** Somebody writes this into a page of the copy. */
	private static function writes_there( int $id, string $content ): void {
		global $wpdb;
		self::assertSame( 1, $wpdb->update( 'abs1_posts', array( 'post_content' => $content, 'post_modified' => current_time( 'mysql' ), 'post_modified_gmt' => current_time( 'mysql', true ) ), array( 'ID' => $id ) ) );
	}

	private static function content( int $id, string $prefix = '' ): ?string {
		return self::one( $GLOBALS['wpdb']->prepare( 'SELECT post_content FROM ' . ( '' === $prefix ? $GLOBALS['wpdb']->posts : $prefix . 'posts' ) . ' WHERE ID = %d', $id ) );
	}

	/* ------------------------------------- nothing, where nobody did a thing */

	public function testACopyNobodyChangedHasNothingToTakeOver(): void {
		$id = self::page( 'a-page', 'See <a href="' . self::LIVE . '/a-page/">this page</a>.' );
		$this->arrives();
		self::assertSame( 'clone', Pairs::find_live( Anchor::active()['source_id'], 'post', (string) $id )['base_origin'] );
		self::fetch();
		self::assertSame( array( array(), 0 ), array( self::changes(), self::number() ) );
	}

	/* ------------------------------ what this site changed while it was made */

	/** A page changed here before the copy got it, and again after: the later one is this site's alone. */
	public function testWhatThisSiteChangedWhileTheCopyWasMadeIsNoChangeOfTheCopy(): void {
		$twice = self::page( 'twice', 'A' );
		$once  = self::page( 'once', 'A' );
		$back  = self::page( 'and-back', 'A' );
		$this->arrives(
			static function () use ( $twice, $once, $back ): void {
				self::writes( $twice, 'B' );
				self::writes( $once, 'B' );
				self::writes( $back, 'B' );
			},
			static function () use ( $twice, $back ): void {
				self::writes( $twice, 'C' );
				self::writes( $back, 'A' );
			}
		);
		self::assertSame( array( 'B', 'B', 'B' ), array( self::content( $twice, 'abs1_' ), self::content( $once, 'abs1_' ), self::content( $back, 'abs1_' ) ) );
		self::fetch();
		self::assertSame( array( array(), 0 ), array( self::changes(), self::number() ) );
		self::assertSame( 'changed_live', self::entries()[ "post|page|$twice" ]['result'] );
		self::puts_live();
		self::assertSame( array( 'C', 'B', 'A' ), array( self::content( $twice ), self::content( $once ), self::content( $back ) ) );

		// Somebody puts the page on the copy back to what this site had before.
		self::writes_there( $once, 'A' );
		self::fetch();
		self::assertSame( array( "post|page|$once" => 'changed_on_staging take_over' ), self::changes() );
		self::assertSame( 1, self::number() );
		self::puts_live();
		self::assertSame( array( 'C', 'A' ), array( self::content( $twice ), self::content( $once ) ) );
	}

	/** A page made here before the copy got its rows, and then changed or deleted here; and one that lay in the trash then and is back. */
	public function testWhatThisSiteMadeMeanwhileNeverComesBackFromTheCopy(): void {
		$trash = self::page( 'from-the-trash', 'A' );
		self::assertNotFalse( wp_trash_post( $trash ) );
		$this->arrives(
			static function () use ( &$new, &$gone ): void {
				$new  = self::page( 'made-meanwhile', 'A' );
				$gone = self::page( 'gone-again', 'A' );
			},
			static function () use ( &$new, &$gone, $trash ): void {
				self::writes( $new, 'B' );
				self::assertNotFalse( wp_delete_post( $gone, true ) );
				self::assertNotFalse( wp_untrash_post( $trash ) );
				self::assertSame( $trash, wp_update_post( array( 'ID' => $trash, 'post_status' => 'publish' ) ) );
			}
		);
		self::assertSame( array( 'A', 'A', 'A' ), array( self::content( $new, 'abs1_' ), self::content( $gone, 'abs1_' ), self::content( $trash, 'abs1_' ) ) );
		self::fetch();
		self::assertSame( array( array(), 0 ), array( self::changes(), self::number() ) );
		self::puts_live();
		self::assertSame( array( 'B', null, 'A', 'publish' ), array( self::content( $new ), self::content( $gone ), self::content( $trash ), get_post_status( $trash ) ) );
	}

	/** A setting no click takes along: who puts it back on the copy to what this site had before is seen. */
	public function testASettingThisSiteChangedMeanwhileIsNoChangeUntilSomebodyChangesItOnTheCopy(): void {
		$to = static fn( string $is, string $table ): callable => static fn() => self::sql( $GLOBALS['wpdb']->prepare( "UPDATE $table SET option_value = %s WHERE option_name = 'category_base'", $is ) );
		$of = static fn(): int => Transfer::stayed( self::entries()['option||category_base'] );
		$here = $GLOBALS['wpdb']->options;
		$to( 'first', $here )();
		wp_cache_flush();
		$this->arrives( $to( 'second', $here ) );
		self::fetch();
		self::assertSame( array( 0, array() ), array( $of(), self::changes() ) );
		$to( 'first', 'abs1_options' )();
		self::fetch();
		self::assertSame( 1, $of() );
	}
}
