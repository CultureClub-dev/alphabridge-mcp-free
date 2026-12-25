<?php
/**
 * What the staging copy notes of a page or a post deleted there for good out
 * of its trash (AB_MCP_Sync_Gone), so that its packages name it as they did
 * while it lay there: which deletion counts, for which site, what the note
 * holds, and that no note stops a deletion or a package. The way to the live
 * site and back, with a database: tests/integration/SyncRemoveTest.php.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Sync_Identity;
use AB_MCP_Sync_Rows;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/SyncIdentitySites.php';

final class SyncGoneTest extends TestCase {

	/** The database of the process, put back after a case. */
	private $db;

	protected function setUp(): void {
		$this->db = $GLOBALS['wpdb'] ?? null;
		ab_test_reset();
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb'] = $this->db;
	}

	/**
	 * Prüft: the language of one post, read by itself, is the one its line in
	 * a package has, for no language, for Polylang and WPML, for both, and
	 * for more than one of either; where a table does not read it is not known.
	 * Sonst: the line of a page deleted for good is another object for the
	 * live site than the page, and even its hint of today goes.
	 */
	public function testTheLanguageOfOnePostIsTheOneItsLineHas(): void {
		$s = new SyncIdentitySite();
		foreach ( range( 1, 10 ) as $id ) {
			$s->post( $id, 'page', 'seite-' . $id );
		}
		$s->relate( 'language', 2, 700, 'de' );
		$s->relate( 'category', 2, 710, 'neues' );
		$s->relate( 'language', 3, 700, 'de' );
		$s->relate( 'language', 3, 701, 'en' );
		$s->relate( 'language', 4, 702, 'fr' );
		$s->relate( 'language', 5, 700, 'de' );
		$s->relate( 'language', 5, 703, 'de' );
		$s->relate( 'category', 9, 710, 'neues' );
		$rows = array( array( 4, 'post_page', 'es' ), array( 6, 'post_page', 'it' ), array( 7, 'post_page', 'it' ), array( 7, 'post_page', 'it' ), array( 8, 'post_page', 'it' ), array( 8, 'post_page', 'es' ), array( 9, 'tax_category', 'pt' ), array( 10, 'post_page', null ) );
		foreach ( $rows as $i => list( $id, $type, $code ) ) {
			$s->wpml[] = array( 'translation_id' => $i + 1, 'element_type' => $type, 'element_id' => $id, 'language_code' => $code );
		}
		$GLOBALS['wpdb'] = new SyncIdentityFakeWpdb( $s );
		$ctx             = array();
		AB_MCP_Sync_Identity::reset();
		$one = array();
		$all = array();
		foreach ( range( 1, 10 ) as $id ) {
			$one[ $id ] = AB_MCP_Sync_Rows::post_language( $id );
			$all[ $id ] = AB_MCP_Sync_Identity::language( 'post', $id, $ctx ) ?? '?';
		}
		self::assertSame( array( 1 => '', 'de', '?', 'fr', '?', 'it', 'it', '?', '', '' ), $one );
		self::assertSame( $all, $one, 'By the rule of the index.' );
		foreach ( array( '/term_relationships/', '/information_schema/', '/icl_translations` WHERE/' ) as $fail ) {
			$GLOBALS['wpdb']->fail = $fail;
			self::assertNull( AB_MCP_Sync_Rows::post_language( 6 ), $fail );
		}
		AB_MCP_Sync_Identity::reset();
	}
}
