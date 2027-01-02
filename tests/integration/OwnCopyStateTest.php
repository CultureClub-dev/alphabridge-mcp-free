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

	/** A person puts everything live, to the end of the click; or, where the case says so, is told that there is nothing to take over. */
	private static function puts_live( bool $something = true ): void {
		$phase = static function (): array {
			wp_cache_delete( Put::OPTION, 'options' );
			return (array) ( ( (array) get_option( Put::OPTION, array() ) )[0] ?? array() );
		};
		$text = static fn( $said ): string => is_wp_error( $said ) ? $said->get_error_message() : (string) $said;
		$said = Put::step( '', '', true );
		for ( $n = 0; $n < 60 && 'check' === ( $phase()['phase'] ?? '' ); $n++ ) {
			$said = Put::step( '', '', true );
		}
		if ( ! $something ) {
			self::assertSame( array( array(), 1 ), array( $phase(), preg_match( '/^(?:No new pages, posts or media on the copy yet\.|Nothing changed for your visitors\.)/', is_wp_error( $said ) ? '' : $said ) ), $text( $said ) );
			return;
		}
		self::assertSame( 'confirm', $phase()['phase'] ?? '', $text( $said ) );
		$said = Put::step( 'go', $phase()['print'], true );
		for ( $n = 0; $n < 200 && 'take' === ( $phase()['phase'] ?? '' ) && empty( $phase()['stop'] ); $n++ ) {
			$said = Put::step( '', '', true );
		}
		self::assertSame( 'done', $phase()['phase'] ?? '', $text( $said ) );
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
		global $wpdb;
		self::sql( "UPDATE {$wpdb->options} SET option_value = '/%postname%/' WHERE option_name = 'permalink_structure'" );
		wp_cache_flush();
		$GLOBALS['wp_rewrite']->init();
		$this->undo[] = static fn() => $GLOBALS['wp_rewrite']->init();
		flush_rewrite_rules( false );
		$id = self::page( 'a-page', 'See <a href="' . self::LIVE . '/a-page/">this page</a> and <a href="' . self::LIVE . '/2026/11/05/">that day</a>.' );
		$this->arrives();
		self::assertSame( 'clone', Pairs::find_live( Anchor::active()['source_id'], 'post', (string) $id )['base_origin'] );
		self::fetch();
		self::assertSame( array( array(), 0 ), array( self::changes(), self::number() ) );

		// Its rules go, as each time WordPress or a plugin has them written anew.
		self::sql( "DELETE FROM abs1_options WHERE option_name = 'rewrite_rules'" );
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
		self::puts_live( false );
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
		self::puts_live( false );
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

	/** A plugin with this version lies in this folder. */
	private static function plugin( string $dir, string $version ): void {
		is_dir( $dir ) || mkdir( $dir );
		file_put_contents( $dir . '/it-own.php', "<?php\n/*\nPlugin Name: It own\nVersion: $version\n*/\n" );
	}

	/** A plugin updated here before the copy got its files, and once more after. */
	public function testAPluginThisSiteUpdatedMeanwhileIsNoChangeOfTheCopy(): void {
		$here         = WP_PLUGIN_DIR . '/it-own';
		$this->undo[] = static fn() => AB_MCP_IT_Process::remove_tree( $here );
		self::plugin( $here, '1.0' );
		$links = $this->workers()['files'];
		$this->arrives(
			static fn() => self::plugin( $here, '2.0' ),
			static fn() => self::plugin( $here, '3.0' ),
			array(
				'files' => static function () use ( $links ): array {
					$said  = $links();
					$there = self::folder( '/wp-content/plugins/it-own' );
					unlink( $there );
					self::plugin( $there, '2.0' );
					return $said;
				},
			)
		);
		self::fetch();
		self::assertSame( array( array(), 0 ), array( self::changes(), self::number() ) );
		self::assertSame( 'changed_live', self::entries()['environment|plugin|it-own']['result'] );

		// Somebody puts the one before on the copy.
		self::plugin( self::folder( '/wp-content/plugins/it-own' ), '1.0' );
		self::fetch();
		self::assertArrayHasKey( 'environment|plugin|it-own', self::changes() );
	}

	/** The plugins this site runs, as somebody switches them. */
	private static function runs( ?callable $change = null ): array {
		$is = static fn(): array => (array) self::row( 'active_plugins' );
		if ( null !== $change ) {
			$new = array_values( $change( $is() ) );
			sort( $new );
			self::sql( $GLOBALS['wpdb']->prepare( "UPDATE {$GLOBALS['wpdb']->options} SET option_value = %s WHERE option_name = 'active_plugins'", serialize( $new ) ) );
			wp_cache_flush();
		}
		return $is();
	}

	/** A plugin switched here before the copy got its rows, and switched back after: no click switches it once more. */
	public function testAPluginThisSiteSwitchedMeanwhileStaysAsThisSiteHasItNow(): void {
		foreach ( array( 'it-own', 'it-own-2' ) as $name ) {
			$here         = WP_PLUGIN_DIR . '/' . $name;
			$this->undo[] = static fn() => AB_MCP_IT_Process::remove_tree( $here );
			self::plugin( $here, '1.0' );
		}
		$first = array( 'it-own/it-own.php', 'it-own-2/it-own.php' );
		$then  = self::runs( static fn( array $runs ): array => array_merge( $runs, array( $first[1] ) ) );
		$links = $this->workers()['files'];
		$this->arrives(
			static fn() => self::runs( static fn( array $runs ): array => array_merge( array_diff( $runs, $first ), array( $first[0] ) ) ),
			null,
			array(
				'files' => static function () use ( $links ): array {
					$said = $links();
					foreach ( array( 'it-own', 'it-own-2' ) as $name ) {
						unlink( self::folder( '/wp-content/plugins/' . $name ) );
						self::plugin( self::folder( '/wp-content/plugins/' . $name ), '1.0' );
					}
					return $said;
				},
			)
		);
		self::assertSame( array( $first[0] ), array_values( array_intersect( (array) self::row( 'active_plugins', 'abs1_' ), $first ) ), 'the copy has them the other way round' );
		self::runs( static fn(): array => $then );
		self::fetch();
		// The second fetching finds what the first one noted.
		self::fetch();
		$of = static fn( string $name ): array => array_intersect_key( self::entries()[ "environment|plugin|$name" ], array( 'action' => 1, 'result' => 1, 'parts' => 1 ) );
		foreach ( array( 'it-own', 'it-own-2' ) as $name ) {
			self::assertNotSame( 'changed_on_staging', $of( $name )['parts']['activation'] ?? null, $name . ' ' . wp_json_encode( $of( $name ) ) );
			self::assertNotContains( $of( $name )['action'] ?? '', array( 'take_over', 'remove' ), $name );
			$pair = Pairs::find_live( Anchor::active()['source_id'], 'plugin', $name );
			self::assertIsArray( Pairs::part_bases( $pair, 'activation' ), "$name has a base for its switch" );
		}
		self::puts_live( false );
		self::assertSame( $then, self::runs() );
	}

	/** Each way to write an address or a folder the copy has as its own and the takeover reads as a text, by the name of its page. */
	private static function spellings(): array {
		$root = rtrim( ABSPATH, '/' );
		return array(
			'in-capitals'      => 'HTTPS://LIVE.EXAMPLE.COM/X',
			'percent-encoded'  => 'redirect=https%3A%2F%2Flive.example.com%2Fx',
			'in-small-letters' => 'https://example.org/?u=https%3a%2f%2flive.example.com%2fx',
			'json-in-json'     => 'x {"j":"{\"u\":\"https:\\\\\/\\\\\/live.example.com\\\\\/a\"}"}',
			'a-folder'         => "It lies in $root/wp-content/x.txt.",
		);
	}

	/** What is written in a way only the copy reads is no change; changed there, it goes live only where nothing in it leads to the copy. */
	public function testNothingThatLeadsToTheCopyEverGoesLive(): void {
		global $wpdb;
		$pages = self::spellings() + array(
			'an-address' => 'See ' . self::LIVE . '/a-page/ first.',
			'a-mention'  => 'The folder is called /staging here.',
		);
		$ids   = array();
		foreach ( $pages as $name => $content ) {
			$ids[ $name ] = self::page( $name, 'x' );
			$wpdb->update( $wpdb->posts, array( 'post_content' => $content ), array( 'ID' => $ids[ $name ] ) );
		}
		wp_cache_flush();
		$here = static fn(): array => array_map( static fn( int $id ): ?string => self::content( $id ), $ids );
		$this->arrives();
		foreach ( self::spellings() as $name => $content ) {
			self::assertMatchesRegularExpression( '/staging/', (string) self::content( $ids[ $name ], 'abs1_' ), $name );
		}
		self::fetch();
		self::assertSame( array( array(), 0 ), array( self::changes(), self::number() ) );
		self::puts_live( false );
		self::assertSame( $pages, $here(), 'byte for byte' );

		foreach ( $ids as $id ) {
			self::writes_there( $id, self::content( $id, 'abs1_' ) . ' A word.' );
		}
		self::fetch();
		self::puts_live();
		self::assertSame( array_replace( $pages, array( 'an-address' => $pages['an-address'] . ' A word.', 'a-mention' => $pages['a-mention'] . ' A word.' ) ), $here() );
		self::assertStringContainsString( 'it contains something a click does not take over', html_entity_decode( wp_strip_all_tags( \AB_MCP_Transfer_View::html( Transfer::view() ) ) ) );

		$plan = \AB_MCP_Sync_Refs::plan( array(), array( self::LIVE . '/staging' => self::LIVE ) );
		$root = rtrim( ABSPATH, '/' );
		foreach ( array( self::LIVE . '/staging', '//live.example.com/staging/x', 'https:&#47;&#47;live.example.com&#47;staging', 'https:\\u002f\\u002flive.example.com\\u002fstaging', array( 'a' => array( self::LIVE . '/staging/' ) ), "$root/staging", str_replace( '/', '\\/', "$root/staging/x" ) ) as $n => $value ) {
			self::assertTrue( \AB_MCP_Sync_Refs::leads_to_own_copy( $value, $plan ), (string) $n );
		}
		foreach ( array( self::LIVE . '/staging-2/', self::LIVE . '/a/staging', '/staging/x', 'staging', "$root/staging-2", 'https://live.example.com.example.org/staging' ) as $n => $value ) {
			self::assertFalse( \AB_MCP_Sync_Refs::leads_to_own_copy( $value, $plan ), (string) $n );
		}

		// A widget and a setting of the theme, as AlphaBridge Pro has them rewritten.
		$missing = static function ( string $text ) use ( $plan ): array {
			$own     = $plan;
			$changed = false;
			\AB_MCP_Sync_Refs::rewrite_widget( 'text', array( 'title' => 'A', 'text' => $text ), $own, $changed );
			return array( $own['missing'], \AB_MCP_Sync_Refs::rewrite_theme( 'theme_mods_it', 'footer_note', $text, array(), array( 'new' => array(), 'gone' => array() ), $plan )['missing'] );
		};
		$copy = array( array( 'space' => 'address', 'id' => 0 ) );
		self::assertSame( array( $copy, $copy ), $missing( "Path $root/staging/wp-content/uploads/" ) );
		self::assertSame( array( array(), array() ), $missing( 'See ' . self::LIVE . '/staging/a-page/ in /staging-2.' ) );
	}

	/* ------------------------------------ the files of the uploads */

	/** These files lie in the uploads of this site, and the worker that brings them into the copy. */
	private function uploads( array $files ): array {
		$here  = WP_CONTENT_DIR . '/uploads/';
		$names = array_unique( array_map( static fn( string $file ): string => explode( '/', $file )[0], $files ) );
		foreach ( $files as $file ) {
			is_dir( dirname( $here . $file ) ) || mkdir( dirname( $here . $file ), 0755, true );
			file_put_contents( $here . $file, "File $file" );
		}
		$this->undo[] = static fn() => array_map( static fn( string $name ) => AB_MCP_IT_Process::remove_tree( $here . $name ), $names );
		$links        = $this->workers()['files'];
		return array(
			'files' => static function () use ( $links, $files, $here ): array {
				$said = $links();
				foreach ( $files as $file ) {
					$there = self::folder( '/wp-content/uploads/' . $file );
					is_dir( dirname( $there ) ) || mkdir( dirname( $there ), 0755, true );
					copy( $here . $file, $there );
				}
				return $said;
			},
		);
	}

	/** Those of these files that have no pair. */
	private static function unpaired( array $files ): array {
		return array_values( array_filter( $files, static fn( string $file ): bool => ! isset( self::pairs()[ 'upload|' . $file ] ) ) );
	}

	/** The order with a copy that arrived, at the beginning of the step under test. */
	private function at_state( array $with ): void {
		self::click();
		$this->to( 'report', $with );
		self::assertSame( 'waits', $this->turn( $with ) );
		self::until_it_arrived();
		$this->to( 'state', array( 'state' => null ) + $with );
	}

	/** A file that protects a folder comes into the uploads of this site between two requests, or is there only while the pairs of its files are made. */
	#[\PHPUnit\Framework\Attributes\TestWith( array( true ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( false ) )]
	public function testEveryFileOfTheUploadsHasItsPairWhateverComesInBetween( bool $stays ): void {
		$files = array();
		foreach ( array( 'it-a', 'it-b' ) as $folder ) {
			for ( $n = 1; $n <= 4; $n++ ) {
				$files[] = "$folder/list-$n.css";
			}
		}
		$with = self::whole( $this->uploads( $files ) + array( 'open' => null ) );
		$this->at_state( $with );
		$guard = WP_CONTENT_DIR . '/uploads/it-a/index.php';
		$seen  = array();
		$hook  = static function ( $name, $was, $is ) use ( $guard, $stays, &$seen ): void {
			if ( Pickup::OPTION !== $name || 'pairs' !== ( $is['stage'] ?? '' ) || ! is_array( $is['paired'] ) ) {
				return;
			}
			$units = ! isset( $is['paired']['start'] ) && ! empty( $is['paired']['units'] );
			if ( ! isset( $seen['came'] ) && $units && ( ! $stays || ! empty( $is['paired']['unit'] ) ) ) {
				$seen['came'] = file_put_contents( $guard, '<?php' );
			} elseif ( ! $stays && isset( $seen['came'] ) && ! isset( $seen['went'] ) && ! $units ) {
				$seen['went'] = unlink( $guard );
			}
		};
		add_action( 'updated_option', $hook, 10, 3 );
		$this->undo[]  = static fn() => remove_action( 'updated_option', $hook, 10 );
		$at            = 0;
		Pickup::$clock = static function () use ( &$at ): float {
			$at += 2;
			return (float) $at;
		};
		$this->to( 'open', $with );
		self::assertSame( $stays ? array( 'came' ) : array( 'came', 'went' ), array_keys( $seen ) );
		self::assertSame( array(), self::unpaired( $stays ? array_slice( $files, 4 ) : $files ) );
	}

	/** The time is short where the copy lists its images: what it could not count is no end, and the next request asks anew. */
	public function testTheCopyStaysShutUntilItCountedItsImages(): void {
		global $wpdb;
		$files = array( 'it-a/list-1.css', 'it-a/list-2.css' );
		$with  = self::whole( $this->uploads( $files ) + array( 'open' => null ) );
		foreach ( array( 1, 2 ) as $n ) {
			$id = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => "Image $n" ), "2026/11/image-$n.png" );
			wp_update_attachment_metadata( $id, array( 'width' => 1, 'height' => 1, 'file' => "2026/11/image-$n.png" ) );
		}
		$this->at_state( $with );
		// What runs in the copy: its plugins take ten seconds of the twenty, each image some, and a page of the list has one.
		$takes = self::folder( '/wp-content/it-takes.txt' );
		file_put_contents( $takes, '12' );
		self::in_copy( 'add_action( "rest_api_init", static function () {
			require_once AB_MCP_DIR . "includes/sync/class-sync-env.php";
			$GLOBALS["ab_it_at"]    = 0.0;
			AB_MCP_Sync_Env::$clock = static fn() => microtime( true ) + $GLOBALS["ab_it_at"];
			$calls = new class() {
				public function __call( $name, $args ) {
					$GLOBALS["ab_it_at"] += "option" === $name && "active_plugins" === $args[0] ? 10 : 0;
					if ( "attached" === $name ) {
						$GLOBALS["ab_it_at"] += (float) file_get_contents( ' . var_export( $takes, true ) . ' );
						$args[1]              = 1;
					}
					return ( new AB_MCP_Sync_Env_Calls() )->$name( ...$args );
				}
			};
			( new ReflectionProperty( "AB_MCP_Sync_Env", "naht_sync_env" ) )->setValue( null, $calls );
		} );' );
		$codes = array();
		for ( $n = 0; $n < 30 && ( Copy::state()['at']['again'] ?? 0 ) < 2; $n++ ) {
			$codes[] = $this->turn( $with );
		}
		self::assertSame( array( array( 'waits' ), 'state', 2, $files ), array( array_values( array_unique( $codes ) ), Copy::state()['step'], Copy::state()['at']['again'] ?? null, self::unpaired( $files ) ) );
		file_put_contents( $takes, '4' );
		$this->to( 'open', $with );
		self::assertSame( array(), self::unpaired( $files ) );
	}

	/* ------------------------------------ a page somebody removed there */

	public function testAPageSomebodyRemovedOnTheCopyIsNamed(): void {
		$id = self::page( 'removed-there', 'A' );
		$this->arrives();
		$GLOBALS['wpdb']->update( 'abs1_posts', array( 'post_status' => 'trash', 'post_name' => 'removed-there__trashed' ), array( 'ID' => $id ) );
		self::fetch();
		self::assertSame( array( "post|page|$id" ), array_keys( self::changes() ) );
		self::assertSame( 'deleted_on_staging', self::entries()[ "post|page|$id" ]['result'] );
	}

	/* ------------------------------------------- wherever a request ends */

	/** Every pair of the copy, by kind and name: what each side had. */
	private static function pairs(): array {
		$out = array();
		foreach ( $GLOBALS['wpdb']->get_results( 'SELECT kind, live_ref, staging_ref, state, base_live, base_staging, base_extra FROM `' . \AB_MCP_Sync_Schema::table( 'pairs' ) . '` ORDER BY kind, live_ref', ARRAY_A ) as $pair ) { // phpcs:ignore WordPress.DB -- a table of the plugin.
			$out[ $pair['kind'] . '|' . $pair['live_ref'] ] = $pair;
		}
		return $out;
	}

	/**
	 * The request ends in every stage of the fetching, twice in the pairs; the
	 * copy gives no answer for its plugins twice; the files of the uploads
	 * take several requests; and another administrator goes on. The pairs are
	 * those of a fetching nothing happened to.
	 */
	public function testWhereverARequestEndsTheSamePairsStandInTheEnd(): void {
		$id      = self::page( 'a-page', 'A' );
		$uploads = WP_CONTENT_DIR . '/uploads/it-own';
		mkdir( $uploads, 0755, true );
		$this->undo[] = static fn() => AB_MCP_IT_Process::remove_tree( $uploads );
		for ( $n = 1; $n <= 6; $n++ ) {
			file_put_contents( "$uploads/list-$n.css", "File $n" );
		}
		$links = $this->workers()['files'];
		$with  = self::whole( array(
			'files' => static function () use ( $links, $uploads ): array {
				$said = $links();
				mkdir( self::folder( '/wp-content/uploads/it-own' ), 0755, true );
				array_map( static fn( string $file ): bool => copy( $file, self::folder( '/wp-content/uploads/it-own/' . basename( $file ) ) ), (array) glob( $uploads . '/*' ) );
				return $said;
			},
			'open'  => null,
		) );
		self::click();
		$this->to( 'report', $with );
		self::assertSame( 'waits', $this->turn( $with ) );
		self::until_it_arrived();
		$this->to( 'state', array( 'state' => null ) + $with );
		$began = self::row( Start::OPTION );
		$to_end = function () use ( $with ): array {
			$codes = array();
			for ( $n = 0; $n < 90 && 'open' !== Copy::state()['step']; $n++ ) {
				$codes[] = $this->turn( $with );
				// After five that ended the order holds, and goes on with the next click.
				self::assertContains( end( $codes ), array( 'waits', 'error', 'no_state', 'no_worker' ), (string) wp_json_encode( $codes ) );
			}
			self::assertSame( 'open', Copy::state()['step'], (string) wp_json_encode( $codes ) );
			return $codes;
		};
		$to_end();
		$whole = self::pairs();
		self::assertArrayHasKey( 'upload|it-own/list-6.css', $whole );
		self::assertArrayHasKey( "post|$id", $whole );

		// As before that step.
		self::sql( 'DELETE FROM `' . \AB_MCP_Sync_Schema::table( 'pairs' ) . '`' );
		Pickup::cancel();
		update_option( Start::OPTION, $began, false );
		self::put( static fn( array $order ): array => array( 'step' => 'state', 'at' => array_intersect_key( $order['at'], array_flip( Copy::KEPT ) ) ) + $order );

		$ended = array();
		$ends  = function ( $name, $was, $is = null ) use ( &$ended ): void {
			$is = is_array( $is ) ? $is : $was;
			if ( Pickup::OPTION !== $name || ! is_array( $is ) || empty( $is['arrival'] ) ) {
				return;
			}
			$stage = (string) $is['stage'];
			$limit = 'pairs' === $stage ? 2 : 1;
			if ( 'done' !== $stage && ( 'pairs' !== $stage || ! empty( $is['paired']['begun'] ) ) && ( $ended[ $stage ] ?? 0 ) < $limit ) {
				$ended[ $stage ] = ( $ended[ $stage ] ?? 0 ) + 1;
				throw new \RuntimeException( 'The request ends.' );
			}
		};
		add_action( 'updated_option', $ends, 10, 3 );
		add_action( 'added_option', $ends, 10, 2 );
		$silent     = 0;
		$this->says = static function ( string $url, array $args ) use ( &$silent ) {
			$order = json_decode( (string) self::row( Pickup::OPTION_ORDER ), true );
			if ( 'env' !== ( $order['purpose'] ?? '' ) || $silent >= 2 || false === strpos( $url, 'order=' ) ) {
				return null;
			}
			++$silent;
			wp_remote_request( self::address() . substr( $url, strlen( self::LIVE ) ), array( 'reject_unsafe_urls' => false ) + $args );
			return new WP_Error( 'http_request_failed', 'No answer.' );
		};
		$at            = 0;
		Pickup::$clock = static function () use ( &$at ): float {
			$at += 2;
			return (float) $at;
		};
		try {
			for ( $n = 0; $n < 60 && ( $ended['pairs'] ?? 0 ) < 1; $n++ ) {
				$this->turn( $with );
			}
			$other = wp_insert_user( array( 'user_login' => 'grace', 'user_pass' => wp_generate_password(), 'user_email' => 'grace@example.com', 'role' => 'administrator' ) );
			wp_set_current_user( $other );
			self::put_at( static fn( array $at ): array => array( 'again' => 0 ) + array_diff_key( $at, array( 'try' => true ) ) );
			self::assertSame( array( 'waits', 'waits' ), array( $this->turn( $with ), $this->turn( $with ) ), 'the first one may go on still' );
			$is = self::row( Pickup::OPTION );
			self::sql( $GLOBALS['wpdb']->prepare( "UPDATE {$GLOBALS['wpdb']->options} SET option_value = %s WHERE option_name = %s", serialize( array( 'at' => time() - 700 ) + $is ), Pickup::OPTION ) );
			$codes = $to_end();
		} finally {
			remove_action( 'updated_option', $ends, 10 );
			remove_action( 'added_option', $ends, 10 );
			$this->says    = null;
			Pickup::$clock = null;
		}
		self::assertSame( array( 2, 2 ), array( $ended['pairs'], $silent ), (string) wp_json_encode( array( $ended, $codes ) ) );
		self::assertSame( $whole, self::pairs() );

		// A file this site deletes now was deleted here; it is nothing new of the copy.
		self::assertSame( 'done', $this->turn( self::whole() ) );
		unlink( "$uploads/list-3.css" );
		self::fetch();
		self::assertSame( array( array(), 'deleted_live' ), array( self::changes(), self::entries()['environment|upload|it-own/list-3.css']['result'] ) );
	}

	/** The server ends the request five times while it waits for the copy: nothing of what it did is stored, and yet the next one counts it. */
	public function testARequestThatEndsAtTheSamePlaceEachTimeDoesNotGoOnForever(): void {
		$with = self::whole( array( 'open' => null ) );
		$this->at_state( $with );
		self::assertSame( 'waits', $this->turn( $with ) );
		$row        = null;
		$waited     = array();
		$this->says = static function ( string $url, array $args ) use ( &$row, &$waited ) {
			$row      = self::one( $GLOBALS['wpdb']->prepare( "SELECT option_value FROM {$GLOBALS['wpdb']->options} WHERE option_name = %s", Copy::OPTION ) );
			$waited[] = $args['timeout'];
			throw new \RuntimeException( 'The request ends.' );
		};
		$codes = array();
		for ( $n = 0; $n < 5; $n++ ) {
			$codes[] = $this->turn( $with );
			// As it was while that one waited.
			self::sql( $GLOBALS['wpdb']->prepare( "UPDATE {$GLOBALS['wpdb']->options} SET option_value = %s WHERE option_name = %s", $row, Copy::OPTION ) );
		}
		$codes[] = $this->turn( $with );
		self::assertSame( array( 'error', 'error', 'error', 'error', 'error', 'no_state' ), $codes );
		self::assertSame( array( 5, true, true ), array( count( $waited ), max( $waited ) <= Arrive::REQUEST, min( $waited ) > Arrive::REQUEST / 2 ), (string) wp_json_encode( $waited ) );

		// The next click counts from the beginning. A package that is not the first thing of a request had less time than one: only the next request counts it.
		$asked      = 0;
		$this->says = static function ( string $url ) use ( &$asked ) {
			return false !== strpos( $url, 'order=' ) && ++$asked > 1 ? new WP_Error( 'http_request_failed', 'No answer.' ) : null;
		};
		$again = array();
		for ( $n = 0; $n < 3; $n++ ) {
			self::assertSame( 'waits', $this->turn( $with ) );
			$again[] = Copy::state()['at']['again'];
		}
		self::assertSame( array( 0, 0, 1 ), $again );
		$this->says = null;
		$this->to( 'open', $with );
		self::assertArrayNotHasKey( 'try', Copy::state()['at'] );
	}
}
