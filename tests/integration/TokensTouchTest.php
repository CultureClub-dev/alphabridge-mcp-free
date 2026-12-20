<?php
/**
 * The connections «Remove old connections» removed stay removed while an AI
 * request stamps the last-used time of its connection (GitHub-Codex at
 * 0c9a5d16, includes/class-settings.php:962), against MariaDB on site A,
 * after a host pushed its staging copy to it:
 *
 * - An AI request that read the list before the click (the options
 *   WordPress loaded at its start) and writes its time after the click
 *   brings none of the removed connections back.
 * - A click between the read and the write of touch_token() finds the
 *   lock of the list held: it removes nothing and says so (left_out_busy),
 *   never «removed»; the next click removes them, and the next time
 *   written leaves them removed.
 * - The same for the acknowledgement of «Staging first» an AI request
 *   writes in the gate (AB_MCP_Settings::update_token_fields()), and for a
 *   connection made over OAuth (add_token()).
 * - An acknowledgement while another holds the lock lets the call run and
 *   is not noted: the next call is asked again.
 * - A change of the role under the lock (the report of a staging copy)
 *   takes the «no more» back on the list as stored
 *   (AB_MCP_Staging_Gate::clear_never_marks()).
 * - A connection made over OAuth while the click cleans up (add_token()
 *   has read the list, the click comes before it writes) brings none of
 *   the removed connections back: the click finds the lock held and says
 *   so (GitHub-Codex at b4076aa8, A).
 * - A «no more» asked for the role the site had before a change of the
 *   role that finished between the question and the lock is not noted;
 *   the next call is asked again (GitHub-Codex at b4076aa8, B).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Admin;
use AB_MCP_Auth;
use AB_MCP_IT_Sites;
use AB_MCP_Settings;
use AB_MCP_Staging;
use AB_MCP_Staging_Gate;
use AB_MCP_Sync_Copy;
use AB_MCP_Sync_Order;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class TokensTouchTest extends TestCase {

	protected function setUp(): void {
		AB_MCP_IT_Sites::reset( 'a' );
		wp_set_current_user( (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'] );
	}

	protected function tearDown(): void {
		remove_all_filters( 'pre_update_option_' . AB_MCP_Settings::OPT_TOKENS );
		AB_MCP_Auth::verify_token( '' );
		foreach ( array( 'alloptions', 'notoptions', AB_MCP_Settings::OPT_TOKENS, AB_MCP_Settings::OPT_OPTIONS ) as $key ) {
			wp_cache_delete( $key, 'options' );
		}
	}

	/**
	 * Site A after a host pushed its staging copy to it: the record of the
	 * copy (role staging, its pair naming this site, the mark of the copy),
	 * the connection of the setup and two made on the copy, which do not
	 * apply here; one connection made here since, which applies.
	 *
	 * @return array{0:string[],1:string} The hashes of those that do not apply, the token made here.
	 */
	private static function pushed(): array {
		$copy    = hash( 'sha256', 'ab-mcp-site|staging.example.test' );
		$options = get_option( AB_MCP_Settings::OPT_OPTIONS, array() );
		$options = is_array( $options ) ? $options : array();

		$options[ AB_MCP_Settings::KEY_STAGING ] = array(
			'role'                => array( 'value' => 'staging' ),
			'pair'                => array(
				'partner_url'  => (string) get_option( 'home' ),
				'partner_role' => 'production',
			),
			AB_MCP_Settings::MARK => $copy,
			'bind'                => 'copy',
		);
		update_option( AB_MCP_Settings::OPT_OPTIONS, $options );
		self::assertNotSame( '', AB_MCP_Settings::push_id(), 'The pair proves the push.' );

		$user   = (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'];
		$tokens = AB_MCP_Settings::get_tokens();
		foreach ( array( 'Made on the copy', 'Claude on the copy' ) as $label ) {
			$tokens[] = array(
				'hash'                => hash( 'sha256', $label ),
				'prefix'              => 'abm_copy',
				'user_id'             => $user,
				'label'               => $label,
				'scope'               => 'full',
				'expires'             => 0,
				'created'             => time() - DAY_IN_SECONDS,
				'last_used'           => 0,
				AB_MCP_Settings::MARK => $copy,
			);
		}
		update_option( AB_MCP_Settings::OPT_TOKENS, $tokens );
		$gone = array_column( $tokens, 'hash' );
		$live = AB_MCP_Settings::add_token( $user, 'Made here after the push' );
		self::assertTrue( AB_MCP_Settings::tokens_left_out() );
		self::assertSame( array_merge( $gone, array( hash( 'sha256', $live ) ) ), array_keys( self::stored() ) );
		return array( $gone, $live );
	}

	/**
	 * The connections as the row holds them, past every cache.
	 *
	 * @return array<string,int> Hash => last_used, in stored order.
	 */
	private static function stored(): array {
		return array_map( 'intval', array_column( self::rows(), 'last_used', 'hash' ) );
	}

	/**
	 * The entries as the row holds them, past every cache.
	 *
	 * @return array<int,array> In stored order.
	 */
	private static function rows(): array {
		$row = AB_MCP_IT_Sites::option_row( 'a', AB_MCP_Settings::OPT_TOKENS );
		self::assertNotNull( $row, 'No row ab_mcp_tokens.' );
		$list = unserialize( (string) $row['option_value'], array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- the row as WordPress stores it.
		self::assertIsArray( $list );
		return $list;
	}

	/**
	 * The stored entry of a connection, past every cache.
	 *
	 * @param string $hash Token hash.
	 * @return array
	 */
	private static function entry( string $hash ): array {
		$entries = array_column( self::rows(), null, 'hash' );
		self::assertArrayHasKey( $hash, $entries, 'The connection made here is not stored.' );
		return $entries[ $hash ];
	}

	/**
	 * An AI request of the connection made here begins: WordPress loads the
	 * options, the token lets it in (verify_token()); its time was written a
	 * minute ago, so the request writes none (touch_token()).
	 *
	 * @param string $live The token made here.
	 * @return array<string,mixed> The options in the cache of the request.
	 */
	private static function ai_request( string $live ): array {
		$tokens = AB_MCP_Settings::get_tokens();
		foreach ( $tokens as $i => $entry ) {
			if ( hash( 'sha256', $live ) === $entry['hash'] ) {
				$tokens[ $i ]['last_used'] = time() - MINUTE_IN_SECONDS;
			}
		}
		update_option( AB_MCP_Settings::OPT_TOKENS, $tokens );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( AB_MCP_Settings::OPT_TOKENS, 'options' );
		self::assertSame( (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'], AB_MCP_Auth::verify_token( $live ) );
		self::assertCount( 4, AB_MCP_Settings::get_tokens() );
		return self::cache();
	}

	/**
	 * The options of this request as the cache holds them.
	 *
	 * @return array<string,mixed>
	 */
	private static function cache(): array {
		return array(
			'alloptions'                => wp_cache_get( 'alloptions', 'options' ),
			AB_MCP_Settings::OPT_TOKENS => wp_cache_get( AB_MCP_Settings::OPT_TOKENS, 'options' ),
		);
	}

	/**
	 * The request goes on with the options it loaded at its start.
	 *
	 * @param array<string,mixed> $request cache() of the request.
	 */
	private static function resume( array $request ): void {
		foreach ( $request as $key => $value ) {
			if ( false === $value ) {
				wp_cache_delete( $key, 'options' );
			} else {
				wp_cache_set( $key, $value, 'options' );
			}
		}
	}

	/** «Remove old connections», clicked: the notice it went back with. */
	private static function click(): string {
		$die      = static fn() => static function ( $message ) {
			throw new RuntimeException( 'die:' . ( is_wp_error( $message ) ? $message->get_error_message() : (string) $message ) );
		};
		$redirect = static function ( $location ) {
			throw new RuntimeException( (string) $location );
		};
		$before = $_SERVER['REQUEST_METHOD'] ?? null;
		add_filter( 'wp_die_handler', $die );
		add_filter( 'wp_redirect', $redirect );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array(
			'_wpnonce' => wp_create_nonce( 'ab_mcp_tokens_left_out' ),
			'action'   => 'ab_mcp_tokens_left_out',
		);
		$_REQUEST                  = $_POST;
		$end                       = 'the click ended without a redirect';
		try {
			( new AB_MCP_Admin() )->handle_tokens_left_out();
		} catch ( RuntimeException $e ) {
			$end = $e->getMessage();
		} finally {
			remove_filter( 'wp_die_handler', $die );
			remove_filter( 'wp_redirect', $redirect );
			$_POST    = array();
			$_REQUEST = array();
			if ( null === $before ) {
				unset( $_SERVER['REQUEST_METHOD'] );
			} else {
				$_SERVER['REQUEST_METHOD'] = $before;
			}
		}
		parse_str( (string) wp_parse_url( $end, PHP_URL_QUERY ), $query );
		return isset( $query['ab_notice'] ) && is_string( $query['ab_notice'] ) ? $query['ab_notice'] : $end;
	}

	public function testAnAiRequestThatReadTheListBeforeTheClickBringsNoRemovedConnectionBack(): void {
		list( $gone, $live ) = self::pushed();
		$hash                = hash( 'sha256', $live );

		// The AI request: the options WordPress loaded at its start.
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( AB_MCP_Settings::OPT_TOKENS, 'options' );
		self::assertCount( count( $gone ) + 1, AB_MCP_Settings::get_tokens() );
		$request = self::cache();

		// The click, in another request.
		self::assertSame( 'left_out_removed', self::click() );
		self::assertSame( array( $hash ), array_keys( self::stored() ) );

		// The AI request goes on and writes the time of its connection.
		self::resume( $request );
		AB_MCP_Settings::touch_token( $hash );

		$stored = self::stored();
		self::assertSame( array( $hash ), array_keys( $stored ), 'The AI request brought removed connections back.' );
		self::assertGreaterThan( 0, $stored[ $hash ], 'The time of the connection made here was not written.' );
	}

	public function testAClickBetweenTheReadAndTheWriteOfTheAiRequestRemovesNothingAndSaysSo(): void {
		list( $gone, $live ) = self::pushed();
		$hash                = hash( 'sha256', $live );
		$notice              = null;
		add_filter(
			'pre_update_option_' . AB_MCP_Settings::OPT_TOKENS,
			static function ( $value ) use ( &$notice ) {
				if ( null === $notice ) {
					$notice = '';
					$notice = self::click();
				}
				return $value;
			}
		);
		AB_MCP_Settings::touch_token( $hash );
		remove_all_filters( 'pre_update_option_' . AB_MCP_Settings::OPT_TOKENS );

		$stored = self::stored();
		if ( 'left_out_removed' === $notice ) {
			self::assertSame( array( $hash ), array_keys( $stored ), 'The click said «removed», and the AI request brought them back.' );
		}
		self::assertSame( 'left_out_busy', $notice, 'The click while the AI request writes.' );
		self::assertSame( array_merge( $gone, array( $hash ) ), array_keys( $stored ), 'The click that said «busy» removed something.' );
		self::assertGreaterThan( 0, $stored[ $hash ], 'The time of the connection made here was not written.' );

		// The next click removes them; a later time written leaves them removed.
		self::assertSame( 'left_out_removed', self::click() );
		self::assertSame( array( $hash ), array_keys( self::stored() ) );
		$tokens                   = AB_MCP_Settings::get_tokens();
		$tokens[0]['last_used']   = 1;
		update_option( AB_MCP_Settings::OPT_TOKENS, $tokens );
		AB_MCP_Settings::touch_token( $hash );
		$stored = self::stored();
		self::assertSame( array( $hash ), array_keys( $stored ) );
		self::assertGreaterThan( 1, $stored[ $hash ] );
	}

	public function testTheAcknowledgementOfAnAiRequestThatReadTheListBeforeTheClickBringsNoRemovedConnectionBack(): void {
		list( , $live ) = self::pushed();
		$hash           = hash( 'sha256', $live );
		$request        = self::ai_request( $live );

		// The click, in another request.
		self::assertSame( 'left_out_removed', self::click() );
		self::assertSame( array( $hash ), array_keys( self::stored() ) );

		// The AI request goes on: the person chose to go ahead on this site,
		// and the gate notes it in the entry of the connection.
		self::resume( $request );
		self::assertTrue( AB_MCP_Staging_Gate::gate( 'wp_update_post', array(), array( AB_MCP_Staging_Gate::PARAM => true ) ) );

		self::assertSame( array( $hash ), array_keys( self::stored() ), 'The acknowledgement of the AI request brought removed connections back.' );
		self::assertGreaterThan( 0, (int) ( self::entry( $hash )[ AB_MCP_Staging_Gate::FIELD_ACK ] ?? 0 ), 'The acknowledgement was not noted.' );
	}

	public function testAConnectionMadeOverOauthAfterTheClickBringsNoRemovedConnectionBack(): void {
		list( , $live ) = self::pushed();
		$hash           = hash( 'sha256', $live );

		// The request of the token endpoint: the options WordPress loaded at its start.
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( AB_MCP_Settings::OPT_TOKENS, 'options' );
		self::assertCount( 4, AB_MCP_Settings::get_tokens() );
		$request = self::cache();

		self::assertSame( 'left_out_removed', self::click() );

		self::resume( $request );
		$made = AB_MCP_Settings::add_token( (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'], 'Claude · OAuth', 'full', 0, 'client-1' );

		self::assertSame( array( $hash, hash( 'sha256', $made ) ), array_keys( self::stored() ), 'The new connection brought removed connections back.' );
	}

	public function testAnAcknowledgementWhileAnotherHoldsTheLockLetsTheCallRunAndIsAskedAgainNextTime(): void {
		list( , $live ) = self::pushed();
		$hash           = hash( 'sha256', $live );
		self::ai_request( $live );

		$lock = AB_MCP_Sync_Order::lock( AB_MCP_Sync_Copy::OPTION_LOCK, AB_MCP_Sync_Copy::LOCK_TTL );
		self::assertNotNull( $lock );
		try {
			self::assertTrue( AB_MCP_Staging_Gate::gate( 'wp_update_post', array(), array( AB_MCP_Staging_Gate::PARAM => true ) ), 'The person chose to go ahead: the call runs.' );
		} finally {
			AB_MCP_Sync_Order::unlock( AB_MCP_Sync_Copy::OPTION_LOCK, $lock );
		}
		self::assertArrayNotHasKey( AB_MCP_Staging_Gate::FIELD_ACK, self::entry( $hash ), 'Noted while another held the lock.' );
		self::assertCount( 4, self::stored(), 'Nothing else changed.' );

		// Not noted, so the next call is asked again; then it is noted.
		self::assertIsArray( AB_MCP_Staging_Gate::gate( 'wp_update_post', array(), array() ) );
		self::assertTrue( AB_MCP_Staging_Gate::gate( 'wp_update_post', array(), array( AB_MCP_Staging_Gate::PARAM => true ) ) );
		self::assertGreaterThan( 0, (int) ( self::entry( $hash )[ AB_MCP_Staging_Gate::FIELD_ACK ] ?? 0 ) );
		self::assertTrue( AB_MCP_Staging_Gate::gate( 'wp_update_post', array(), array() ), 'Noted: the next call runs.' );
	}

	public function testAChangeOfTheRoleUnderTheLockTakesTheNoMoreBackOnTheListAsStored(): void {
		list( , $live ) = self::pushed();
		$hash           = hash( 'sha256', $live );
		self::assertTrue( AB_MCP_Settings::update_token_fields( $hash, array( AB_MCP_Staging_Gate::FIELD_NEVER => array( 'at' => time() ) ) ) );

		// The report of a staging copy: the options WordPress loaded at its start.
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( AB_MCP_Settings::OPT_TOKENS, 'options' );
		self::assertCount( 4, AB_MCP_Settings::get_tokens() );
		$request = self::cache();

		self::assertSame( 'left_out_removed', self::click() );

		// It changes the role under the lock (AB_MCP_Staging::save_locked()).
		self::resume( $request );
		$lock = AB_MCP_Sync_Order::lock( AB_MCP_Sync_Copy::OPTION_LOCK, AB_MCP_Sync_Copy::LOCK_TTL );
		self::assertNotNull( $lock );
		try {
			AB_MCP_Staging_Gate::on_role_changed();
		} finally {
			AB_MCP_Sync_Order::unlock( AB_MCP_Sync_Copy::OPTION_LOCK, $lock );
		}

		self::assertSame( array( $hash ), array_keys( self::stored() ), 'The change of the role brought removed connections back.' );
		self::assertArrayNotHasKey( AB_MCP_Staging_Gate::FIELD_NEVER, self::entry( $hash ), 'The «no more» stayed.' );
	}

	public function testAConnectionMadeOverOauthWhileTheClickCleansUpBringsNoRemovedConnectionBack(): void {
		list( $gone, $live ) = self::pushed();
		$hash                = hash( 'sha256', $live );
		$notice              = null;
		// The token endpoint has read the list and made the entry; the click
		// comes, in another request, the moment before add_token() writes.
		add_filter(
			'pre_update_option_' . AB_MCP_Settings::OPT_TOKENS,
			static function ( $value ) use ( &$notice ) {
				if ( null === $notice ) {
					$notice = '';
					$notice = self::click();
				}
				return $value;
			}
		);
		$made = AB_MCP_Settings::add_token( (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'], 'Claude · OAuth', 'full', 0, 'client-1' );
		remove_all_filters( 'pre_update_option_' . AB_MCP_Settings::OPT_TOKENS );
		$new = hash( 'sha256', $made );

		$stored = self::stored();
		self::assertArrayHasKey( $new, $stored, 'The new connection was not stored.' );
		if ( 'left_out_removed' === $notice ) {
			self::assertSame( array( $hash, $new ), array_keys( $stored ), 'The click said «removed», and the new connection brought them back.' );
		}
		self::assertSame( 'left_out_busy', $notice, 'The click while the new connection is written.' );
		self::assertSame( array_merge( $gone, array( $hash, $new ) ), array_keys( $stored ), 'The click that said «busy» removed something.' );

		// The next click removes them; the new connection stays.
		self::assertSame( 'left_out_removed', self::click() );
		self::assertSame( array( $hash, $new ), array_keys( self::stored() ) );
	}

	public function testANoMoreAskedForTheRoleBeforeAChangeOfTheRoleIsNotNoted(): void {
		$admin = (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'];
		self::assertIsArray( AB_MCP_Staging::save( AB_MCP_Staging::ROLE_PRODUCTION, '', null, $admin, AB_MCP_Staging::SOURCE_FORM ) );
		$live = AB_MCP_Settings::add_token( $admin, 'Claude' );
		$hash = hash( 'sha256', $live );
		// Asked before, longer ago than ACK_DAYS: the gate asks again and offers «no more».
		self::assertTrue( AB_MCP_Settings::update_token_fields( $hash, array( AB_MCP_Staging_Gate::FIELD_ACK => time() - ( AB_MCP_Staging_Gate::ACK_DAYS + 1 ) * DAY_IN_SECONDS ) ) );
		self::assertSame( $admin, AB_MCP_Auth::verify_token( $live ) );
		self::assertIsArray( AB_MCP_Staging_Gate::gate( 'wp_update_post', array(), array() ) );

		// The person answers «no more» for the site as production site; the
		// role changes in another request the moment before the gate takes
		// the lock of the connections.
		$changed = false;
		$filter  = static function ( $query ) use ( &$changed, $admin ) {
			if ( ! $changed && 0 === strpos( (string) $query, 'INSERT IGNORE' ) && false !== strpos( (string) $query, AB_MCP_Sync_Copy::OPTION_LOCK ) ) {
				$changed = true;
				self::assertIsArray( AB_MCP_Staging::save( AB_MCP_Staging::ROLE_UNCONFIRMED, '', null, $admin, AB_MCP_Staging::SOURCE_FORM ) );
			}
			return $query;
		};
		add_filter( 'query', $filter );
		try {
			$answer = AB_MCP_Staging_Gate::gate(
				'wp_update_post',
				array(),
				array(
					AB_MCP_Staging_Gate::PARAM          => true,
					AB_MCP_Staging_Gate::PARAM_REMINDER => AB_MCP_Staging_Gate::REMINDER_NEVER,
				)
			);
		} finally {
			remove_filter( 'query', $filter );
		}
		self::assertTrue( $answer, 'The person chose to go ahead: the call runs.' );
		self::assertTrue( $changed, 'The role was not changed between the question and the lock.' );
		self::assertSame( AB_MCP_Staging::ROLE_UNCONFIRMED, AB_MCP_Staging::role() );

		self::assertArrayNotHasKey( AB_MCP_Staging_Gate::FIELD_NEVER, self::entry( $hash ), 'The «no more» asked for the role before the change was noted.' );
		self::assertIsArray( AB_MCP_Staging_Gate::gate( 'wp_update_post', array(), array() ), 'The next call is asked again.' );
	}
}
