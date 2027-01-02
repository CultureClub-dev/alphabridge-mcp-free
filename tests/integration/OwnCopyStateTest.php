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
		for ( $n = 0; $n < 4 && 'done' !== $code = $this->turn( self::whole( $with ) ); $n++ ) {
			self::assertSame( 'waits', $code, 'an answer that came too late' );
		}
		self::assertSame( 'done', $code );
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

	/** What this PHP says in the copy, in a request of its own, with its plugins and as the administrator. */
	private static function there( string $code ) {
		$file = self::in_copy( 'isset( $_GET["it_there"] ) && add_action( "init", static function () { wp_set_current_user( ' . self::admin() . ' ); $said = ( static function () { ' . $code . ' } )(); header( "Content-Type: application/json" ); echo wp_json_encode( $said ); exit; }, PHP_INT_MAX );' );
		$said = wp_remote_get( self::LIVE . '/staging/index.php?it_there=1', array( 'timeout' => 60, 'redirection' => 0 ) );
		$body = (string) wp_remote_retrieve_body( $said );
		unlink( $file );
		self::assertSame( 200, wp_remote_retrieve_response_code( $said ), $body );
		return json_decode( $body, true );
	}

	/** This site has names in its addresses, as most have. */
	private function with_names_in_its_addresses(): void {
		global $wpdb;
		self::sql( "UPDATE {$wpdb->options} SET option_value = '/%postname%/' WHERE option_name = 'permalink_structure'" );
		wp_cache_flush();
		$GLOBALS['wp_rewrite']->init();
		$this->undo[] = static fn() => $GLOBALS['wp_rewrite']->init();
		flush_rewrite_rules( false );
	}

	/* ------------------------------------- nothing, where nobody did a thing */

	public function testACopyNobodyChangedHasNothingToTakeOver(): void {
		$this->with_names_in_its_addresses();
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

	/** A plugin that came along and that somebody deleted there, on its page of plugins. */
	public function testAPluginSomebodyDeletedOnTheCopyIsNamedAndStaysHere(): void {
		$here         = WP_PLUGIN_DIR . '/it-own';
		$this->undo[] = static fn() => AB_MCP_IT_Process::remove_tree( $here );
		self::plugin( $here, '1.0' );
		$this->arrives( null, null, $this->as_files( 'it-own' ) );
		self::assertTrue( self::there( 'require_once ABSPATH . "wp-admin/includes/plugin.php"; require_once ABSPATH . "wp-admin/includes/file.php"; return delete_plugins( array( "it-own/it-own.php" ) );' ) );
		self::assertDirectoryDoesNotExist( self::folder( '/wp-content/plugins/it-own' ) );
		self::fetch();
		self::assertSame( array( 'environment|plugin|it-own' => 'deleted_on_staging keep' ), self::changes() );
		self::puts_live( false );
		self::assertFileExists( $here . '/it-own.php' );
	}

	/** The worker that brings these plugins into the copy as files of its own, as the real one does. */
	private function as_files( string ...$names ): array {
		$links = $this->workers()['files'];
		return array(
			'files' => static function () use ( $links, $names ): array {
				$said = $links();
				foreach ( $names as $name ) {
					unlink( self::folder( "/wp-content/plugins/$name" ) );
					self::plugin( self::folder( "/wp-content/plugins/$name" ), '1.0' );
				}
				return $said;
			},
		);
	}

	/** A plugin that is a link on this site, changed on the copy: nothing is ever written through the link. */
	public function testAPluginThatIsALinkHereIsNeverWrittenThrough(): void {
		$elsewhere    = AB_MCP_IT_Process::temp_dir();
		$here         = WP_PLUGIN_DIR . '/it-own';
		$this->undo[] = static fn() => AB_MCP_IT_Process::remove_tree( $elsewhere );
		$this->undo[] = static fn() => unlink( $here );
		self::plugin( $elsewhere . '/it-own', '1.0' );
		self::assertTrue( symlink( $elsewhere . '/it-own', $here ) );
		$page = self::page( 'a-page', 'A' );
		$this->arrives( null, null, $this->as_files( 'it-own' ) );
		self::fetch();
		self::assertSame( array( array(), 0 ), array( self::changes(), self::number() ) );

		$was = self::as_it_is( array( $here, "$elsewhere/it-own", "$elsewhere/it-own/it-own.php" ) );
		self::plugin( self::folder( '/wp-content/plugins/it-own' ), '2.0' );
		file_put_contents( self::folder( '/wp-content/plugins/it-own/more.php' ), '<?php' );
		self::writes_there( $page, 'A word.' );
		self::fetch();
		self::assertSame( 'locked', self::entries()['environment|plugin|it-own']['action'] );
		self::puts_live();
		self::assertSame( array( 'A word.', $was ), array( self::content( $page ), self::as_it_is( array_keys( $was ) ) ) );
		self::assertSame( array( '.', '..', 'it-own.php' ), scandir( "$elsewhere/it-own" ) );
	}

	/** These files and folders as they are: what each is, its rights, when it was written and what it says, by path. */
	private static function as_it_is( array $paths ): array {
		clearstatcache();
		$out = array();
		foreach ( $paths as $path ) {
			$is           = lstat( $path );
			$out[ $path ] = array( $is['mode'], $is['mtime'], $is['ino'], is_link( $path ) ? readlink( $path ) : ( is_file( $path ) && is_readable( $path ) ? sha1_file( $path ) : '' ) );
		}
		return $out;
	}

	/* ------------------------------------ what somebody made or changed there */

	/** A new page with a new image and a link to another new page; and a word written into a field, a widget and a setting of the theme. */
	public function testWhatSomebodyMadeOnTheCopyArrivesWithTheAddressesOfThisSite(): void {
		global $wpdb;
		$this->with_names_in_its_addresses();
		$uploads      = WP_CONTENT_DIR . '/uploads';
		$there        = is_dir( $uploads );
		$this->undo[] = static fn() => $there || AB_MCP_IT_Process::remove_tree( $uploads );
		$see          = 'See <a href="' . self::LIVE . '/a-page/">this page</a> first.';
		$capital      = 'HTTPS://LIVE.EXAMPLE.COM/X';
		$ids          = array();
		foreach ( array( 'a-page' => $see, 'in-capitals' => $capital ) as $name => $note ) {
			$ids[ $name ] = self::page( $name, 'x' );
			update_post_meta( $ids[ $name ], 'it_note', $note );
		}
		update_option( 'widget_block', array( 2 => array( 'content' => "<p>$see</p>" ), '_multiwidget' => 1 ) );
		update_option( 'sidebars_widgets', array( 'wp_inactive_widgets' => array(), 'sidebar-1' => array( 'block-2' ), 'array_version' => 3 ) );
		set_theme_mod( 'it_footer', $see );
		// WordPress notes in the same row that there is no additional CSS, where somebody asks for it.
		$rows = static fn(): array => array( self::row( 'widget_block' ), self::row( 'sidebars_widgets' ), array_diff_key( self::row( 'theme_mods_' . get_stylesheet() ), array( 'custom_css_post_id' => 0 ) ) );
		$was  = $rows();
		$this->arrives();
		self::fetch();
		self::assertSame( array( array(), 0 ), array( self::changes(), self::number() ) );

		// What is new here meanwhile has the numbers of what will be new there.
		self::page( 'new-here', 'x' );
		self::page( 'new-here-too', 'x' );
		$new = self::there( '
			require_once ABSPATH . "wp-admin/includes/image.php";
			$file   = wp_upload_bits( "it-new.png", null, base64_decode( "iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==" ) );
			$image  = wp_insert_attachment( array( "post_mime_type" => "image/png", "post_title" => "It new", "post_status" => "inherit" ), $file["file"] );
			wp_update_attachment_metadata( $image, wp_generate_attachment_metadata( $image, $file["file"] ) );
			$second = wp_insert_post( array( "post_type" => "page", "post_status" => "publish", "post_name" => "it-second", "post_title" => "It second", "post_content" => "The second." ) );
			$first  = wp_insert_post( wp_slash( array( "post_type" => "page", "post_status" => "publish", "post_name" => "it-first", "post_title" => "It first", "post_content" => "<!-- wp:image {\"id\":$image} --><figure class=\"wp-block-image\"><img src=\"" . $file["url"] . "\" alt=\"\" class=\"wp-image-$image\"/></figure><!-- /wp:image --><p><a href=\"" . get_permalink( $second ) . "\">The second</a></p>" ) ) );
			foreach ( ' . var_export( array_values( $ids ), true ) . ' as $id ) {
				update_post_meta( $id, "it_note", wp_slash( get_post_meta( $id, "it_note", true ) . " A word." ) );
			}
			$blocks                = get_option( "widget_block" );
			$blocks[2]["content"] .= "<p>A word.</p>";
			update_option( "widget_block", $blocks );
			set_theme_mod( "it_footer", get_theme_mod( "it_footer" ) . " A word." );
			return array( "content" => get_post( $first )->post_content, "notes" => array( get_post_meta( ' . $ids['a-page'] . ', "it_note", true ), get_post_meta( ' . $ids['in-capitals'] . ', "it_note", true ) ) );
		' );
		self::assertSame( 2, substr_count( $new['content'], self::LIVE . '/staging/' ), $new['content'] );
		self::fetch();
		self::puts_live();
		wp_cache_flush();
		$first  = get_page_by_path( 'it-first' );
		$second = get_page_by_path( 'it-second' );
		self::assertSame( array( 'publish', 'publish', 'The second.' ), array( $first->post_status ?? null, $second->post_status ?? null, $second->post_content ?? null ) );
		self::assertSame( 1, preg_match( '~^<!-- wp:image \{"id":(\d+)\} --><figure class="wp-block-image"><img src="(' . preg_quote( self::LIVE, '~' ) . '/wp-content/uploads/[0-9/]*it-new\.png)" alt="" class="wp-image-\1"/></figure><!-- /wp:image --><p><a href="' . preg_quote( self::LIVE, '~' ) . '/\\?page_id=' . $second->ID . '">The second</a></p>\z~', $first->post_content, $is ), $first->post_content );
		self::assertSame( array( $is[2], true ), array( self::LIVE . '/wp-content/uploads/' . get_post_meta( (int) $is[1], '_wp_attached_file', true ), is_file( (string) get_attached_file( (int) $is[1] ) ) ) );
		self::assertSame( array( "$see A word.", $capital ), array( get_post_meta( $ids['a-page'], 'it_note', true ), get_post_meta( $ids['in-capitals'], 'it_note', true ) ) );
		// A widget and a setting of the theme are AlphaBridge Pro's: here they stay on the copy, and are named.
		self::assertSame( $was, $rows() );
		self::assertSame( array(), preg_grep( '~/staging~i', array_map( 'serialize', $wpdb->get_results( "SELECT post_content, post_title, guid FROM {$wpdb->posts} UNION SELECT meta_key, meta_value, '' FROM {$wpdb->postmeta}", ARRAY_N ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the names of two tables.
		self::fetch();
		$left = implode( ' ', array_keys( self::changes() ) );
		foreach ( array( 'widget_area|', 'theme_mod|', 'post|page|' . $ids['in-capitals'] ) as $one ) {
			self::assertStringContainsString( $one, $left );
		}
	}

	/* ------------------------------------- what never comes into the copy */

	/**
	 * With every real file: what stays away from the copy is not deleted there,
	 * counts nowhere, and is the same here after a click on everything, in what
	 * it says, its time and its rights. So is the setup of WordPress, and the
	 * access to a store of pictures, also where somebody fills one in there.
	 */
	public function testWhatNeverCameIntoTheCopyIsNotDeletedThereAndStaysAsItIs(): void {
		if ( 0 === posix_geteuid() ) {
			self::markTestSkipped( 'Root reads every folder.' );
		}
		// A server of its own: that of every case would take the folders of this copy for those of the next one, whose are links.
		$server = $this->served();
		$this->has_names( WP_CONTENT_DIR . '/mu-plugins', $server );
		$this->says = static fn( string $url, array $args ) => wp_remote_request( $server . substr( $url, strlen( self::LIVE ) ), array( 'reject_unsafe_urls' => false ) + $args );
		$made      = array( WP_CONTENT_DIR . '/uploads', ABSPATH . 'it-shop', ABSPATH . 'it-private.sql' );
		$elsewhere = AB_MCP_IT_Process::temp_dir();
		foreach ( $made as $path ) {
			self::assertFileDoesNotExist( $path );
		}
		$this->undo[] = static function () use ( $made, $elsewhere ): void {
			is_dir( $made[0] . '/it-closed' ) && chmod( $made[0] . '/it-closed', 0755 );
			array_map( array( AB_MCP_IT_Process::class, 'remove_tree' ), array( ...$made, $elsewhere ) );
		};
		$files = array(
			'wp-content/uploads/it-guarded/.htaccess'    => "Require all denied\n",
			'wp-content/uploads/it-guarded/customer.png' => 'A picture',
			'wp-content/uploads/it-guarded/backup.sql'   => 'INSERT',
			'wp-content/uploads/it-open/.env'            => 'KEY=none',
			'wp-content/uploads/it-open/list.sql.zip'    => 'A private list',
			'wp-content/uploads/it-open/list.css'        => 'Goes along',
			'wp-content/uploads/it-closed/list.css'      => 'Not read',
			'it-shop/wp-load.php'                        => '<?php',
			'it-shop/wp-includes/version.php'            => '<?php',
			'it-shop/wp-config.php'                      => '<?php // Its own.',
			'it-private.sql'                             => 'INSERT',
		);
		foreach ( $files as $path => $text ) {
			is_dir( dirname( ABSPATH . $path ) ) || mkdir( dirname( ABSPATH . $path ), 0755, true );
			file_put_contents( ABSPATH . $path, $text );
			touch( ABSPATH . $path, 1700000000 + crc32( $path ) % 1000000 );
		}
		chmod( ABSPATH . 'wp-content/uploads/it-open/.env', 0600 );
		file_put_contents( "$elsewhere/file.css", 'Not of this site' );
		self::assertTrue( symlink( "$elsewhere/file.css", $made[0] . '/it-open/link.css' ) );
		self::assertTrue( symlink( $elsewhere, $made[0] . '/it-link' ) );
		chmod( $made[0] . '/it-closed', 0 );
		$paths = array_diff( array_map( static fn( string $path ): string => ABSPATH . $path, array_keys( $files ) ), array( $made[0] . '/it-closed/list.css' ) );
		$paths = array_merge( $paths, array( "$elsewhere/file.css", $made[0] . '/it-closed', $made[0] . '/it-open/link.css', $made[0] . '/it-link' ) );
		$was   = self::as_it_is( $paths );

		// Both sites ask for the checksums of WordPress, and get them for three of its files.
		$sums = array();
		foreach ( array( 'wp-load.php', 'wp-admin/index.php', 'wp-admin/setup-config.php' ) as $path ) {
			$sums[ $path ] = md5_file( ABSPATH . $path );
		}
		$file = WP_CONTENT_DIR . '/mu-plugins/it-sums.php';
		file_put_contents( $file, '<?php
			add_action( "rest_api_init", "ab_it_sums" );
			function ab_it_sums() {
				if ( ! defined( "AB_MCP_DIR" ) ) {
					return; // wp-activate.php loads no plugin.
				}
				require_once AB_MCP_DIR . "includes/sync/class-sync-core-compare.php";
				( new ReflectionProperty( "AB_MCP_Sync_Core_Compare", "naht_sync_core_compare" ) )->setValue( null, new class() {
					public function get() {
						return array( "response" => array( "code" => 200 ), "body" => ' . var_export( wp_json_encode( array( 'checksums' => $sums ) ), true ) . ' );
					}
					public function __call( $name, $args ) {
						return ( new AB_MCP_Sync_Core_Compare_Calls() )->$name( ...$args );
					}
				} );
			}' );
		require $file;
		\ab_it_sums();
		$this->undo[] = static fn() => \AB_MCP_Sync_Core_Compare::forget();

		// The access to a store of pictures: one this site has, one only the copy will have.
		update_option( 'aws_settings', array( 'access-key-id' => 'example' ) );
		$page = self::page( 'a-page', 'A' );
		wp_cache_flush();
		$this->arrives( null, null, array( 'files' => array( \AB_MCP_Own_Copy_Files::class, 'run' ) ) );
		foreach ( $files as $path => $text ) {
			self::assertSame( 'Goes along' === $text, file_exists( self::folder( "/$path" ) ), $path );
		}
		self::assertSame( array( true, false ), array( is_file( self::folder( '/wp-admin/index.php' ) ), file_exists( self::folder( '/wp-admin/setup-config.php' ) ) ) );
		self::fetch();
		self::assertSame( array( array(), 0 ), array( self::changes(), self::number() ) );
		$of = static fn( string $about ): array => array_filter( self::entries(), static fn( string $key ): bool => 0 === strpos( $key, $about ), ARRAY_FILTER_USE_KEY );
		self::assertSame( array( 'equal' ), array_column( $of( 'environment|core_files|' ), 'result' ), (string) wp_json_encode( $of( 'environment|core_files|' ) ) );
		self::assertSame( array( 'only_live' ), array_column( $of( 'option||aws_settings' ), 'result' ) );

		self::there( 'update_option( "aws_settings", array( "access-key-id" => "another" ) ); update_option( "sm_key_json", "another" ); return 1;' );
		self::writes_there( $page, 'A word.' );
		self::fetch();
		self::assertSame( array( "post|page|$page" => 'changed_on_staging take_over' ), self::changes() );
		self::assertSame( array( array( 'only_live' ), array() ), array( array_column( $of( 'option||aws_settings' ), 'result' ), $of( 'option||sm_key_json' ) ) );
		self::puts_live();
		self::assertSame( array( 'A word.', $was, array( 'access-key-id' => 'example' ), null ), array( self::content( $page ), self::as_it_is( $paths ), self::row( 'aws_settings' ), self::row( 'sm_key_json' ) ) );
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

	/** The copy gives no answer five times: the order holds with the copy shut, and the next click goes on. */
	public function testACopyThatGivesNoAnswerStaysShutAndTheNextClickGoesOn(): void {
		$with = self::whole( array( 'open' => null ) );
		$this->at_state( $with );
		$this->says = static fn( string $url ) => false !== strpos( $url, 'order=' ) ? new WP_Error( 'http_request_failed', 'No answer.' ) : null;
		$codes      = array();
		for ( $n = 0; $n < 12 && 'no_state' !== end( $codes ); $n++ ) {
			$codes[] = $this->turn( $with );
		}
		self::assertSame( array( 'waits', 'no_state' ), array_values( array_unique( $codes ) ), (string) wp_json_encode( $codes ) );
		self::assertSame( array( 'state', 503 ), array( Copy::state()['step'], self::ask( '/index.php' )['status'] ) );
		$this->says = null;
		$this->to( 'open', $with );
		self::assertSame( 'done', $this->turn( self::whole() ) );
		self::fetch();
		self::assertSame( array( array(), 0 ), array( self::changes(), self::number() ) );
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
