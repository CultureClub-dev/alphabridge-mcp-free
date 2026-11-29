<?php
/**
 * Closing the journal of the site address where the database refuses the
 * lock for changes (T28 of part 2a of the lock, A3): close() answers 'kept'
 * and the record stays, not 'busy', which would name a change that runs;
 * without the fault the record is closed. Against MariaDB on site A, as the
 * fault needs the filter query of wpdb, which the stubs of
 * tests/SiteAddressJournalTest.php do not have.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Change_Lock;
use AB_MCP_IT_Sites;
use AB_MCP_Site_Address_Journal;
use PHPUnit\Framework\TestCase;

/**
 * Class SiteAddressJournalCloseTest
 */
final class SiteAddressJournalCloseTest extends TestCase {

	protected function setUp(): void {
		AB_MCP_IT_Sites::reset( 'a' );
		self::forget();
	}

	protected function tearDown(): void {
		remove_all_filters( 'query' );
		AB_MCP_Change_Lock::release_all();
		delete_option( AB_MCP_Site_Address_Journal::OPTION );
		delete_option( AB_MCP_Change_Lock::OPTION );
		self::forget();
	}

	/** The caches of both options emptied. */
	private static function forget(): void {
		foreach ( array( AB_MCP_Site_Address_Journal::OPTION, AB_MCP_Change_Lock::OPTION, 'alloptions', 'notoptions' ) as $key ) {
			wp_cache_delete( $key, 'options' );
		}
	}

	public function testClosingTheRecordWhoseLockCannotBeTakenKeepsIt(): void {
		global $wpdb;
		$raw = (string) json_encode(
			array(
				'v'     => 1,
				'state' => 'rescue_incomplete',
				'old'   => array(
					'home'    => 'https://www.example.test',
					'siteurl' => 'https://www.example.test',
				),
				'new'   => array(
					'home'    => 'https://neu.example.test',
					'siteurl' => 'https://neu.example.test/wp',
				),
				'time'  => time() - 3600,
				'user'  => 1,
			)
		);
		update_option( AB_MCP_Site_Address_Journal::OPTION, $raw, false );
		// The first reading of the lock's row in claim() fails, as in T24/1.
		add_filter(
			'query',
			static function ( $sql ) {
				return 0 === strpos( (string) $sql, 'SELECT option_id, option_value FROM ' ) && false !== strpos( (string) $sql, AB_MCP_Change_Lock::OPTION ) ? 'SPOILT ' . $sql : $sql;
			}
		);
		$quiet = $wpdb->suppress_errors( true );
		try {
			$answer = AB_MCP_Site_Address_Journal::close( AB_MCP_Site_Address_Journal::fingerprint( $raw ) );
		} finally {
			$wpdb->suppress_errors( $quiet );
			remove_all_filters( 'query' );
		}
		self::assertSame( 'kept', $answer );
		self::assertSame( $raw, AB_MCP_IT_Sites::option_row( 'a', AB_MCP_Site_Address_Journal::OPTION )['option_value'] ?? null, 'The record stays.' );
		self::assertNull( AB_MCP_IT_Sites::option_row( 'a', AB_MCP_Change_Lock::OPTION ), 'No row of the lock.' );
		self::assertFalse( AB_MCP_Change_Lock::held() );

		// Without the fault: closed, the lock given back.
		self::forget();
		self::assertSame( 'closed', AB_MCP_Site_Address_Journal::close( AB_MCP_Site_Address_Journal::fingerprint( $raw ) ) );
		self::assertNull( AB_MCP_IT_Sites::option_row( 'a', AB_MCP_Site_Address_Journal::OPTION ) );
		self::assertNull( AB_MCP_IT_Sites::option_row( 'a', AB_MCP_Change_Lock::OPTION ) );
		self::assertFalse( AB_MCP_Change_Lock::held() );
	}
}
