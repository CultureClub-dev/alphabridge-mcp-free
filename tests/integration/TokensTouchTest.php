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
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Admin;
use AB_MCP_IT_Sites;
use AB_MCP_Settings;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class TokensTouchTest extends TestCase {

	protected function setUp(): void {
		AB_MCP_IT_Sites::reset( 'a' );
		wp_set_current_user( (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'] );
	}

	protected function tearDown(): void {
		remove_all_filters( 'pre_update_option_' . AB_MCP_Settings::OPT_TOKENS );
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
		$row = AB_MCP_IT_Sites::option_row( 'a', AB_MCP_Settings::OPT_TOKENS );
		self::assertNotNull( $row, 'No row ab_mcp_tokens.' );
		$list = unserialize( (string) $row['option_value'], array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- the row as WordPress stores it.
		self::assertIsArray( $list );
		return array_map( 'intval', array_column( $list, 'last_used', 'hash' ) );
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
		$request = array(
			'alloptions'                => wp_cache_get( 'alloptions', 'options' ),
			AB_MCP_Settings::OPT_TOKENS => wp_cache_get( AB_MCP_Settings::OPT_TOKENS, 'options' ),
		);

		// The click, in another request.
		self::assertSame( 'left_out_removed', self::click() );
		self::assertSame( array( $hash ), array_keys( self::stored() ) );

		// The AI request goes on and writes the time of its connection.
		foreach ( $request as $key => $value ) {
			if ( false === $value ) {
				wp_cache_delete( $key, 'options' );
			} else {
				wp_cache_set( $key, $value, 'options' );
			}
		}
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
}
