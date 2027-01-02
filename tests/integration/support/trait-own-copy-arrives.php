<?php
/**
 * What the cases of a staging copy that gets ready by itself share
 * (OwnCopyFolder): this site and its copy in one folder of it, both under a
 * public https name (https-names.php), and an order that goes on request by
 * request (turn(), to()); then a person who fetches from it and what the
 * report says (fetch(), changes()). The class that uses it says the public name of this
 * site (LIVE), the row of the agreement (CONSENT) and what the copy is called
 * (ITS).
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
use AB_MCP_Own_Copy_Rows as Rows;
use AB_MCP_Own_Copy_Tables as Tables;
use AB_MCP_Protected_Store as Store;
use AB_MCP_Site_Mode as Mode;
use AB_MCP_Sync_Anchor as Anchor;
use AB_MCP_Sync_Copy as Sync;
use AB_MCP_Sync_Pickup as Pickup;
use AB_MCP_Sync_Report as Report;
use AB_MCP_Sync_Start as Start;
use AB_MCP_Transfer as Transfer;

require_once __DIR__ . '/trait-own-copy-stands.php';
require_once AB_MCP_DIR . 'includes/copy/class-own-copy-arrive.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-start.php';

trait OwnCopyArrives {

	use OwnCopyFolder {
		setUp as private begins_here;
		tearDown as private ends_here;
	}
	use OwnCopyStands;

	/** @var callable|null What answers in the place of the copy, by address and arguments; null from it: the copy. */
	private $says = null;

	protected function setUp(): void {
		global $wpdb;
		$this->begins_here();
		self::assertFileDoesNotExist( self::beside() );
		$uploads      = WP_CONTENT_DIR . '/uploads';
		$there        = is_dir( $uploads );
		$server       = $_SERVER;
		$this->undo[] = static function () use ( $uploads, $there, $server ): void {
			$_SERVER = $server;
			foreach ( array_merge( array( self::beside() ), (array) glob( $uploads . '/ab-mcp-store-*' ), $there ? array() : array( $uploads ) ) as $path ) {
				AB_MCP_IT_Process::remove_tree( (string) $path );
			}
			AB_MCP_IT_Sites::reset( 'a' );
			Store::forget();
			Start::$clock = null;
		};
		$_SERVER = array( 'DOCUMENT_ROOT' => AB_MCP_IT_Sites::docroot( 'a' ), 'HTTPS' => 'on', 'HTTP_HOST' => 'live.example.com' ) + $_SERVER;
		Store::forget();
		// Under its name this site is another host than the one of both here, which every case may ask anyway.
		defined( 'WP_ACCESSIBLE_HOSTS' ) || define( 'WP_ACCESSIBLE_HOSTS', '127.0.0.1' );
		$this->has_names( WP_CONTENT_DIR . '/mu-plugins' );
		foreach ( array( 'option_home', 'option_siteurl' ) as $hook ) {
			$this->filter( $hook, static fn(): string => self::LIVE );
		}
		$this->filter( 'ab_mcp_outbound_addresses', static fn(): array => array( '93.184.215.14' ) );
		$here = self::address();
		$goes = function ( $answer, $args, $url ) use ( $here ) {
			if ( 0 !== strpos( $url, self::LIVE . '/' ) ) {
				return $answer;
			}
			$said = null === $this->says ? null : ( $this->says )( $url, $args );
			return $said ?? wp_remote_request( $here . substr( $url, strlen( self::LIVE ) ), array( 'reject_unsafe_urls' => false ) + $args );
		};
		add_filter( 'pre_http_request', $goes, 10, 3 );
		$this->undo[] = static fn() => remove_filter( 'pre_http_request', $goes, 10 );
		self::sql( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name IN ( 'home', 'siteurl' )", self::LIVE ) );
		wp_cache_flush();
		$this->web_server( 'nginx' );
	}

	protected function tearDown(): void {
		$this->ends_here();
	}

	/** The folder beside this site. */
	private static function beside(): string {
		return dirname( AB_MCP_IT_Sites::docroot( 'a' ) ) . '/ab-mcp-store';
	}

	/** A must-use plugin of the WordPress with this folder for it, this site or its copy: its name, and that both are on the web, at this address here. */
	private function has_names( string $dir, ?string $here = null ): void {
		$made = ! is_dir( $dir ) && mkdir( $dir, 0755, true );
		file_put_contents( $dir . '/it-names.php', '<?php $ab_it_names = ' . var_export( array( self::LIVE => $here ?? self::address() ), true ) . '; $ab_it_name = ' . var_export( self::LIVE, true ) . " . ( 'staging' === basename( ABSPATH ) ? '/staging' : '' ); require " . var_export( __DIR__ . '/https-names.php', true ) . ';' );
		if ( 0 !== strpos( $dir, self::folder( '/' ) ) ) {
			$this->undo[] = static function () use ( $dir, $made ): void {
				array_map( 'unlink', (array) glob( $dir . '/*.php' ) );
				$made && rmdir( $dir );
			};
		}
	}

	private static function admin(): int {
		return (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'];
	}

	/** The box and the click. */
	private static function click(): array {
		self::assertSame( array( 'state' => 'running', 'code' => '' ), Copy::begin() );
		self::assertIsArray( Mode::record_copy_consent( self::admin() ) );
		return Copy::state();
	}

	/** A worker for every step; the check is done, the files are mostly links, and what the copy got is not fetched (OwnCopyStateTest does). */
	private function workers( array $with = array() ): array {
		return $with + array(
			'check'   => static fn(): array => array( 'done' => true, 'at' => array(), 'code' => '' ),
			'prepare' => array( Arrive::class, 'prepare' ),
			'tables'  => array( Tables::class, 'run' ),
			'rows'    => array( Rows::class, 'run' ),
			'config'  => array( Config::class, 'run' ),
			'files'   => function (): array {
				self::linked();
				$this->has_names( self::folder( '/wp-content/mu-plugins' ) );
				return array( 'done' => true, 'at' => array(), 'code' => '' );
			},
			'report'  => array( Arrive::class, 'report' ),
			'state'   => static fn(): array => array( 'done' => true, 'at' => array(), 'code' => '' ),
			'open'    => array( Arrive::class, 'open' ),
		);
	}

	/** One request: the order goes on. Its code, or its state where it has none. */
	private function turn( array $with = array() ): string {
		wp_cache_flush();
		$said = Copy::go_on( Copy::state()['id'], $this->workers( $with ) );
		wp_cache_flush();
		return '' === $said['code'] ? $said['state'] : $said['code'];
	}

	/** Requests until the order stands at the beginning of this step; where they wait or their time is used up, the next one goes on. */
	private function to( string $step, array $with = array() ): array {
		$later = array_fill_keys( array_slice( Copy::STEPS, (int) array_search( $step, Copy::STEPS, true ) ), null );
		for ( $n = 0; $n < 30; $n++ ) {
			$code = $this->turn( $later + $with );
			if ( 'no_worker' === $code ) {
				self::assertSame( $step, Copy::state()['step'] );
				return Copy::state();
			}
			self::assertContains( $code, array( 'waits', 'running' ), (string) wp_json_encode( array_diff_key( Copy::state(), array( 'figures' => '' ) ) ) );
		}
		self::fail( "The order does not get to $step." );
	}

	/** What of the order is new, as somebody had it stored. */
	private static function put( callable $with ): void {
		global $wpdb;
		self::assertSame( 1, $wpdb->update( $wpdb->options, array( 'option_value' => json_encode( $with( Copy::state() ) ) ), array( 'option_name' => Copy::OPTION ) ) );
		wp_cache_flush();
	}

	/** What of at is new. */
	private static function put_at( callable $with ): void {
		self::put( static fn( array $order ): array => array( 'at' => $with( $order['at'] ) ) + $order );
	}

	/** Every time the order and the copy have noted lies this much further back. */
	private static function later( int $seconds = 100 ): void {
		self::put_at( static function ( array $at ) use ( $seconds ): array {
			foreach ( array( 'since', 'called' ) as $name ) {
				if ( isset( $at[ $name ] ) ) {
					$at[ $name ] -= $seconds;
				}
			}
			return $at;
		} );
		if ( array() !== self::names( 'abs1_options' ) ) {
			self::sql( "UPDATE abs1_options SET option_value = option_value - $seconds WHERE option_name = 'ab_mcp_sync_copy_try'" );
			self::sql( "UPDATE abs1_options SET option_value = '1:dead' WHERE option_name = 'ab_mcp_sync_copy_lock'" );
		}
	}

	/** A row of the options of this site, or of the copy, as it is stored. */
	private static function row( string $name, string $prefix = '' ) {
		$table = '' === $prefix ? $GLOBALS['wpdb']->options : $prefix . 'options';
		$value = self::one( $GLOBALS['wpdb']->prepare( "SELECT option_value FROM $table WHERE option_name = %s", $name ) );
		return null === $value ? null : maybe_unserialize( $value );
	}

	/** Until it is so, as the copy does its part in a request of its own. */
	private static function until( callable $is, string $what ): void {
		for ( $n = 0; $n < 300; $n++ ) {
			if ( $is() ) {
				wp_cache_flush();
				return;
			}
			usleep( 100000 );
		}
		self::fail( "Never: $what." );
	}

	/** The copy has done all it does by itself. */
	private static function until_it_arrived(): void {
		self::until( static fn(): bool => null === self::row( Sync::OPTION_MARK, 'abs1_' ), 'the copy arrived' );
	}

	/** The order, with a copy that reported and did all it does by itself. */
	private function reported(): array {
		self::click();
		$this->to( 'report' );
		self::assertSame( 'waits', $this->turn() );
		self::until_it_arrived();
		return Copy::state();
	}

	/** A must-use plugin of the copy, before every other one. */
	private static function in_copy( string $code ): string {
		$file = self::folder( '/wp-content/mu-plugins/000-it.php' );
		file_put_contents( $file, '<?php ' . $code );
		return $file;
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

	/** A web server of this site with four processes, its own and three it makes: its address. It may put a request behind one that runs although another process is free. */
	private function served(): string {
		$free = stream_socket_server( 'tcp://127.0.0.1:0' );
		$here = (string) stream_socket_get_name( $free, false );
		fclose( $free );
		$root   = AB_MCP_IT_Sites::docroot( 'a' );
		$log    = dirname( $root ) . '/run/it-two.log';
		$server = proc_open( array( PHP_BINARY, '-d', 'opcache.enable=0', '-d', 'opcache.enable_cli=0', '-S', $here, '-t', $root, dirname( __DIR__ ) . '/bin/router.php' ), array( array( 'file', '/dev/null', 'r' ), array( 'file', $log, 'a' ), array( 'file', $log, 'a' ) ), $pipes, null, array( 'PHP_CLI_SERVER_WORKERS' => '3' ) + getenv() );
		self::assertIsResource( $server );
		$pid          = (int) proc_get_status( $server )['pid'];
		$this->undo[] = static function () use ( $server, $pid, $log ): void {
			exec( "pgrep -P $pid", $workers );
			foreach ( array_merge( array( $pid ), array_map( 'intval', $workers ) ) as $one ) {
				posix_kill( $one, SIGTERM );
			}
			proc_close( $server );
			is_file( $log ) && unlink( $log );
		};
		self::until( static fn(): bool => ! is_wp_error( wp_remote_get( "http://$here/wp-includes/css/buttons.css" ) ), 'the server answers' );
		return "http://$here";
	}
}
