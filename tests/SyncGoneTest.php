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

use AB_MCP_Settings;
use AB_MCP_Staging;
use AB_MCP_Sync_Gone;
use AB_MCP_Sync_Identity;
use AB_MCP_Sync_Rows;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/SyncIdentitySites.php';
require_once __DIR__ . '/SyncTrustSites.php';
require_once __DIR__ . '/sync-run-stubs.php';

/** In its own processes: the stand-in takes the name wpdb, which other tests give one of their own. */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[\PHPUnit\Framework\Attributes\PreserveGlobalState( false )]
final class SyncGoneTest extends TestCase {

	use SyncTrustSites;

	/** When the pages of the cases were laid into the trash. */
	private const AT = '2026-09-21 10:00:00';

	protected function setUp(): void {
		require_once __DIR__ . '/support/wpdb-options-fake.php';
		require_once __DIR__ . '/../includes/sync/class-sync-order.php';
		require_once __DIR__ . '/../includes/sync/class-sync-gone.php';
		require_once __DIR__ . '/../includes/sync/class-sync-export.php';
		ab_test_reset();
		$GLOBALS['wpdb']        = self::database();
		$GLOBALS['ab_test_can'] = static fn(): bool => true;
		$this->paired();
		$this->on( 'staging' );
	}

	/* ------------------------------------------------------------ helpers */

	/** The database of a site: the rows of its options (support/wpdb-options-fake.php), and what the note and the lines ask of a post. */
	private static function database(): \wpdb {
		return new class() extends \wpdb {
			public $prefix             = 'wp_';
			public $posts              = 'wp_posts';
			public $terms              = 'wp_terms';
			public $term_taxonomy      = 'wp_term_taxonomy';
			public $term_relationships = 'wp_term_relationships';
			public $last_result        = array();
			/** @var array<int,string> The posts that are there, by number: their type. */
			public $there = array();
			/** @var array<int,array> The terms that are there, by number: taxonomy, term_taxonomy_id. */
			public $named = array();
			public $postmeta = 'wp_postmeta';
			/** @var array<int,string[]>|null The names of the fields of a post; null where they do not read. */
			public $fields = array();
			/** @var array<int,int> The menu of an item. */
			public $menus = array();
			/** @var array<int,string> The language of a post, as Polylang keeps it. */
			public $languages = array();
			/** @var callable|null Asked before each statement (its text, its values). */
			public $before = null;

			public function get_var( $sql ) {
				$this->asked( $sql );
				return parent::get_var( $sql );
			}

			public function query( $sql ) {
				list( $query, $args ) = $this->asked( $sql );
				$this->last_error     = '';
				if ( str_contains( $query, 'FROM wp_term_relationships AS tr' ) ) {
					$rows = isset( $this->languages[ $args[0] ] ) ? array( array( 'term_taxonomy_id' => 7, 'term_order' => 0, 'term_id' => 7, 'taxonomy' => 'language', 'slug' => $this->languages[ $args[0] ] ) ) : array();
					$rows = isset( $this->menus[ $args[0] ] ) ? array( array( 'term_taxonomy_id' => $this->menus[ $args[0] ], 'term_order' => 0, 'term_id' => $this->menus[ $args[0] ], 'taxonomy' => 'nav_menu', 'slug' => 'haupt' ) ) : $rows;
				} elseif ( str_contains( $query, 'WHERE t.term_id = %d AND tt.taxonomy = BINARY %s' ) ) {
					list( $taxonomy, $ttid ) = $this->named[ $args[0] ] ?? array( '', 0 );
					$rows                    = $taxonomy === $args[1] ? array( array_fill_keys( \AB_MCP_Sync_Rows::TERM_COLUMNS, '0' ) + array( 'term_id' => $args[0] ) ) : array();
					$rows                    = array_map( static fn( array $row ): array => array_merge( $row, array( 'term_taxonomy_id' => $ttid ) ), $rows );
				} elseif ( str_starts_with( $query, 'SELECT term_id AS id FROM wp_term_taxonomy WHERE term_id IN (' ) ) {
					$rows = array_map( static fn( int $id ): array => array( 'id' => (string) $id ), array_keys( array_intersect_key( $this->named, array_flip( $args[0] ) ) ) );
				} elseif ( str_contains( $query, 'FROM wp_postmeta WHERE post_id = %d' ) ) {
					if ( null === $this->fields ) {
						$this->last_error = 'gone away';
						return false;
					}
					$rows = array_map( static fn( string $key ): array => array( 'meta_id' => '1', 'meta_key' => $key, 'meta_value' => 'x' ), $this->fields[ $args[0] ] ?? array() );
				} elseif ( str_contains( $query, 'FROM information_schema.TABLES' ) ) {
					$rows = array();
				} elseif ( str_starts_with( $query, 'SELECT ID AS id, post_type, post_status FROM wp_posts WHERE ID IN (' ) ) {
					$rows = array();
					foreach ( array_intersect_key( $this->there, array_flip( $args[0] ) ) as $id => $type ) {
						$rows[] = array( 'id' => (string) $id, 'post_type' => $type, 'post_status' => 'publish' );
					}
				} else {
					return parent::query( $sql );
				}
				$this->last_result = array_map( static fn( $row ) => (object) $row, $rows );
				return count( $rows );
			}

			private function asked( string $sql ): array {
				list( $query, $args ) = explode( "\0", $sql, 2 );
				$args                 = json_decode( $args, true );
				if ( null !== $this->before ) {
					( $this->before )( $query, $args );
				}
				return array( $query, $args );
			}
		};
	}

	/** A post WordPress deletes for good, as wp_delete_post() tells of it: before the first of its rows goes, and once its own row is gone. */
	private static function deleted( int $id, string $status = 'trash', string $type = 'page', string $at = self::AT, bool $announced = true ): void {
		$post = (object) array( 'ID' => $id, 'post_type' => $type, 'post_status' => $status, 'post_modified_gmt' => $at, 'post_title' => 'Geheimer Titel', 'post_name' => 'geheim__trashed', 'post_content' => 'Geheim.' );
		if ( $announced ) {
			AB_MCP_Sync_Gone::before( $id, $post );
		}
		if ( isset( $GLOBALS['wpdb'] ) ) {
			$GLOBALS['wpdb']->languages = array(); // Its terms go before its row.
		}
		AB_MCP_Sync_Gone::deleted( $id, $post );
	}

	/** The row of the notes; null without one. */
	private static function row(): ?string {
		return $GLOBALS['ab_test_options'][ AB_MCP_Sync_Gone::OPTION ] ?? null;
	}

	/** The numbers noted, in the order of the row. */
	private static function noted(): array {
		return null === self::row() ? array() : array_keys( json_decode( (string) self::row(), true )['gone'] );
	}

	/* --------------------------------------------------------------- cases */

	/**
	 * Prüft: a page or a post deleted for good out of the trash is noted with
	 * its type, its language and the time its row had there, and no word of
	 * it. Not: one deleted past the trash, in whatever status, an automatic
	 * draft, a revision, an image, a type of a plugin.
	 * Sonst: a page a plugin or an import took away without a person goes
	 * from the live site.
	 */
	public function testOnlyAPageOrAPostDeletedOutOfTheTrashIsNoted(): void {
		$GLOBALS['wpdb']->languages = array( 5 => 'de' );
		self::deleted( 5 );
		self::deleted( 6, 'trash', 'post', '0000-00-00 00:00:00' );
		self::assertSame( array( 5 => array( 'page', 'de', strtotime( self::AT . ' UTC' ) ), 6 => array( 'post', '', 0 ) ), json_decode( (string) self::row(), true )['gone'] );
		self::assertStringNotContainsStringIgnoringCase( 'geheim', (string) self::row() );
		$was = self::row();
		foreach ( array( 'publish', 'draft', 'private', 'future', 'auto-draft' ) as $i => $status ) {
			self::deleted( 10 + $i, $status );
		}
		self::deleted( 20, 'inherit', 'revision' );
		self::deleted( 21, 'trash', 'product' );
		self::deleted( 22, 'trash', 'attachment', self::AT, false );
		self::assertSame( $was, self::row() );
	}

	/**
	 * Prüft: an entry of a type of its own deleted out of the trash is noted with
	 * the plugin of its type, and its line names it as the one that lay there
	 * does. The note of one a visitor sent in says none, so that it is never the
	 * one of the live site. One whose fields do not read or whose plugin is off has
	 * no note.
	 * Sonst: the live site cannot tell what a visitor wrote, or what another plugin
	 * shows, from what the person made.
	 */
	public function testAnEntryOfATypeOfItsOwnIsNotedWithItsPluginAndOneAVisitorSentInWithNone(): void {
		$seen = new \ReflectionProperty( \AB_MCP_Sync_Types::class, 'seen' );
		$seen->setValue( null, array( 'type' => array( 'wpm-testimonial' => array( 'strong-testimonials' ) ) ) );
		$GLOBALS['ab_test_viewable'] = array( 'wpm-testimonial' );
		$GLOBALS['wpdb']->fields     = array( 7 => array( 'client_name' ), 8 => array( 'client_name', 'submit_date' ) );
		self::deleted( 7, 'trash', 'wpm-testimonial' );
		self::deleted( 8, 'trash', 'wpm-testimonial' );
		$GLOBALS['wpdb']->fields = null;
		self::deleted( 9, 'trash', 'wpm-testimonial' );
		$GLOBALS['wpdb']->fields = array();
		self::assertSame( array( 7, 8 ), self::noted() );
		$lines = AB_MCP_Sync_Gone::lines( array(), null, null, true );
		self::assertSame( array( 'strong-testimonials', '' ), array( $lines[0]['identity']['theme'], $lines[1]['identity']['theme'] ) );
		self::assertSame( array( 'post_type' => 'wpm-testimonial', 'post_name' => '7 __trashed', 'theme' => 'strong-testimonials', 'language' => '' ), array_replace( array_flip( array( 'post_type', 'post_name', 'theme', 'language' ) ), $lines[0]['identity'] ) );
		$seen->setValue( null, array() );
		self::deleted( 10, 'trash', 'wpm-testimonial' );
		self::assertSame( array( 7, 8 ), self::noted() );
	}

	/**
	 * Prüft: only a single site confirmed as the staging copy of a live site
	 * notes; not the live site, not one whose role nobody confirmed, not one
	 * without the value its packages are bound to, not a network. Notes made
	 * for another pair, or on the copy this one was cloned from anew, do not
	 * hold: the first note of now takes their place.
	 * Sonst: the list of one copy says of another that its pages were deleted.
	 */
	public function testTheNotesHoldForThisCopyAndItsPairOnly(): void {
		$staging = AB_MCP_Settings::get( AB_MCP_Staging::KEY );
		$with    = static function ( array $raw ): array {
			AB_MCP_Settings::set( AB_MCP_Staging::KEY, $raw );
			unset( $GLOBALS['ab_test_options'][ AB_MCP_Sync_Gone::OPTION ] );
			self::deleted( 5 );
			return self::noted();
		};
		self::assertSame( array( 5 ), $with( $staging ) );
		self::assertSame( array(), $with( array_diff_key( $staging, array( 'bind' => 0 ) ) ) );
		self::assertSame( array(), $with( array_diff_key( $staging, array( 'pair' => 0 ) ) ) );
		self::assertSame( array(), $with( array_diff_key( $staging, array( 'role' => 0 ) ) ) );
		$GLOBALS['ab_test_multisite'] = true;
		self::assertSame( array(), $with( $staging ) );
		$GLOBALS['ab_test_multisite'] = false;
		$this->on( 'live' );
		self::deleted( 5 );
		self::assertNull( self::row() );
		$this->on( 'staging' );

		self::assertSame( array( 5 ), $with( $staging ) );
		foreach ( array( array( 'bind' => str_repeat( 'a', 32 ) ), array( AB_MCP_Settings::COPY => array( 'id' => str_repeat( 'b', 32 ) ) ) ) as $i => $new ) {
			$staging = $new + $staging;
			AB_MCP_Settings::set( AB_MCP_Staging::KEY, $staging );
			self::deleted( 6 + $i );
			self::assertSame( array( 6 + $i ), self::noted() );
		}
		self::deleted( 9 );
		self::assertSame( array( 7, 9 ), self::noted() );
	}

	/**
	 * Prüft: a page that came back with its number and is then deleted past
	 * the trash is noted no more, and one deleted out of the trash again has
	 * the time of now; the others stay.
	 * Sonst: an earlier note speaks for a deletion that does not count.
	 */
	public function testAnotherDeletionOfTheSameNumberTakesTheNoteAway(): void {
		foreach ( array( 5, 6, 7 ) as $id ) {
			self::deleted( $id );
		}
		self::deleted( 5, 'publish' );
		self::deleted( 6, 'trash', 'product' );
		self::assertSame( array( 7 ), self::noted() );
		self::deleted( 7, 'trash', 'page', '2026-09-22 10:00:00' );
		self::assertSame( array( 'page', '', strtotime( '2026-09-22 10:00:00 UTC' ) ), json_decode( (string) self::row(), true )['gone'][7] );
		self::deleted( 7, 'draft' );
		self::assertNull( self::row(), 'None left: no row.' );
	}

	/**
	 * Prüft: of 501 the newest 500 are noted.
	 * Sonst: the row grows without an end, or the newest is not kept.
	 */
	public function testTheOldestOfMoreThanFiveHundredGoes(): void {
		foreach ( range( 1, 501 ) as $id ) {
			self::deleted( $id );
		}
		self::assertSame( range( 2, 501 ), self::noted() );
	}

	/**
	 * Prüft: whatever fails, the deletion goes on without a word: a database
	 * that refuses to read or to write, one that throws, a post that says
	 * nothing of itself; and what was noted before stays as it was.
	 * Sonst: a person cannot empty the trash of her copy.
	 */
	public function testNoNoteStopsADeletion(): void {
		self::deleted( 5 );
		$was = self::row();
		foreach ( array( 'SELECT option_value', 'UPDATE', 'SELECT tr.' ) as $what ) {
			$GLOBALS['wpdb']->before = static function ( string $query ) use ( $what ): void {
				if ( str_starts_with( $query, $what ) ) {
					throw new \RuntimeException( 'Gone away.' );
				}
			};
			self::deleted( 6 );
			self::assertSame( $was, self::row(), $what );
		}
		$GLOBALS['wpdb']->before = null;
		$GLOBALS['wpdb']->unread = array( AB_MCP_Sync_Gone::OPTION );
		self::deleted( 6 );
		$GLOBALS['wpdb']->unread = array();
		AB_MCP_Sync_Gone::before( 6, null );
		AB_MCP_Sync_Gone::deleted( 6, null );
		self::assertSame( $was, self::row() );
		unset( $GLOBALS['wpdb'] );
		self::deleted( 8, 'publish' );
	}

	/**
	 * Prüft: where another request writes its note in between, for the first
	 * note and for a later one, both are kept; where one does so again and
	 * again, this one is left and theirs stay. The notes deleted within the
	 * deletion of a page, as WordPress does with its revisions, change
	 * nothing of it.
	 * Sonst: a note writes over that of another request.
	 */
	public function testTwoRequestsAtOnceKeepBothNotes(): void {
		$other = static function ( int $id, int $times ): void {
			$GLOBALS['wpdb']->before = static function ( string $query ) use ( &$id, &$times ): void {
				if ( $times > 0 && ( str_starts_with( $query, 'INSERT' ) || str_starts_with( $query, 'UPDATE' ) ) ) {
					--$times;
					$list                 = null === self::row() ? array( 'for' => self::$bound, 'gone' => array() ) : json_decode( (string) self::row(), true );
					$list['gone'][ $id++ ] = array( 'page', '', 1 );
					$GLOBALS['ab_test_options'][ AB_MCP_Sync_Gone::OPTION ] = json_encode( $list );
				}
			};
		};
		self::deleted( 1 );
		self::$bound = json_decode( (string) self::row(), true )['for'];
		unset( $GLOBALS['ab_test_options'][ AB_MCP_Sync_Gone::OPTION ] );
		$other( 100, 1 );
		self::deleted( 5 );
		self::assertSame( array( 100, 5 ), self::noted(), 'The first of both.' );
		$other( 200, 1 );
		self::deleted( 6 );
		self::assertSame( array( 100, 5, 200, 6 ), self::noted() );
		$other( 300, 9 );
		self::deleted( 7 );
		self::assertSame( array( 100, 5, 200, 6, 300, 301 ), self::noted(), 'Two tries.' );
		$GLOBALS['wpdb']->before = null;

		$page = (object) array( 'ID' => 8, 'post_type' => 'page', 'post_status' => 'trash', 'post_modified_gmt' => self::AT );
		AB_MCP_Sync_Gone::before( 8, $page );
		self::deleted( 9, 'inherit', 'revision' );
		AB_MCP_Sync_Gone::deleted( 8, $page );
		self::assertSame( 8, array_reverse( self::noted() )[0] );
	}

	/** The numbers of the lines of a package read from one cursor to another, beside these posts already in it. */
	private static function lines( ?array $from = null, ?array $to = null, int ...$packed ): array {
		$packed = array_map( static fn( int $id ): array => array( 'kind' => 'post', 'ref' => (string) $id ), $packed );
		return array_map( 'intval', array_column( AB_MCP_Sync_Gone::lines( array_merge( array( array( 'kind' => 'custom_css', 'ref' => 'thema' ) ), $packed ), $from, $to, true ), 'ref' ) );
	}

	/**
	 * Prüft: the line of a page deleted out of the trash says what its line
	 * said while it lay there: its number, type and language, trash, and the
	 * time its row had there, only where the order announced it and the row
	 * had one. The import of the live site takes it. Its address is one
	 * WordPress gives no post, so it is never the one of another page nor of a
	 * draft without an address.
	 * Sonst: the live site refuses the whole package, or offers another page.
	 */
	public function testTheLineIsTheOneOfAPageInTheTrash(): void {
		require_once __DIR__ . '/../includes/sync/class-sync-import.php';
		$GLOBALS['wpdb']->languages = array( 5 => 'de' );
		self::deleted( 5 );
		self::deleted( 6, 'trash', 'post', '0000-00-00 00:00:00' );
		list( $page, $post ) = AB_MCP_Sync_Gone::lines( array(), null, null, true );
		$at                  = array( 'modified' => strtotime( self::AT . ' UTC' ) );
		self::assertSame( array( 'kind' => 'post', 'ref' => '5', 'identity' => array( 'language' => 'de', 'post_name' => '5 __trashed', 'post_type' => 'page', 'theme' => '' ), 'status' => 'z8', 'locks' => array(), 'post_status' => 'trash' ) + $at, array_intersect_key( $page, array_flip( array( 'kind', 'ref', 'identity', 'status', 'locks', 'post_status', 'modified' ) ) ) );
		self::assertSame( array( 'language' => '', 'post_name' => '6 __trashed', 'post_type' => 'post', 'theme' => '' ), $post['identity'] );
		self::assertArrayNotHasKey( 'modified', $post );
		$plain = AB_MCP_Sync_Gone::lines( array(), null, null, false );
		self::assertSame( array( array_diff_key( $page, $at ), $post ), $plain );
		$takes = new \ReflectionMethod( \AB_MCP_Sync_Import::class, 'line_shaped' );
		foreach ( array( $page, $post, $plain[0] ) as $line ) {
			self::assertTrue( $takes->invoke( null, $line ) );
		}
	}

	/**
	 * Prüft: each note goes into the one package that read the place of its
	 * number: after its beginning, up to its end; where the posts end in it,
	 * all above. None into a package of the index of identities only, nor
	 * into one of other kinds.
	 * Sonst: a number comes twice or beside a package that holds every post,
	 * and the live site refuses the whole fetching.
	 */
	public function testANoteGoesIntoThePackageThatReadItsNumber(): void {
		foreach ( array( 15, 5, 10 ) as $id ) {
			self::deleted( $id );
		}
		$post = static fn( ?int $after ): array => array( 'kind' => 'post', 'inner' => null === $after ? null : array( 'after' => $after ) );
		$term = array( 'kind' => 'term', 'inner' => null );
		self::assertSame( array( 15, 5, 10 ), self::lines() );
		self::assertSame( array(), self::lines( null, $post( null ) ) );
		self::assertSame( array(), self::lines( $post( null ), $post( null ) ) );
		self::assertSame( array( 5 ), self::lines( $post( null ), $post( 5 ) ) );
		self::assertSame( array( 10 ), self::lines( $post( 5 ), $post( 10 ) ) );
		self::assertSame( array( 15 ), self::lines( $post( 10 ), $term ) );
		self::assertSame( array( 15 ), self::lines( $post( 12 ), null ) );
		self::assertSame( array(), self::lines( $term, null ) );
		self::assertSame( array(), self::lines( $term, array( 'kind' => 'term', 'inner' => array( 'after' => 7 ) ) ) );
		self::assertSame( array( 15, 5, 10 ), self::noted() );
	}

	/**
	 * Prüft: a post that is there again, of whatever type, is never said to
	 * be deleted, and its note goes; one the package read before it was
	 * deleted comes once. Where the posts do not read, there is no line, and
	 * the notes stay for the next package.
	 * Sonst: a page a person brought back on the copy goes from the live site.
	 */
	public function testWhatIsThereHasNoNoteAndNoNumberComesTwice(): void {
		foreach ( array( 5, 6, 7, 8 ) as $id ) {
			self::deleted( $id );
		}
		$GLOBALS['wpdb']->before = static function ( string $query ): void {
			if ( str_contains( $query, 'FROM wp_posts' ) ) {
				throw new \RuntimeException( 'Gone away.' );
			}
		};
		self::assertSame( array(), self::lines() );
		self::assertSame( array( 5, 6, 7, 8 ), self::noted() );
		$GLOBALS['wpdb']->before = null;
		$GLOBALS['wpdb']->there  = array( 5 => 'page', 6 => 'product' );
		self::assertSame( array( 8 ), self::lines( null, null, 7 ) );
		self::assertSame( array( 7, 8 ), self::noted() );
		$GLOBALS['wpdb']->there = array( 7 => 'page', 8 => 'page' );
		self::assertSame( array(), self::lines() );
		self::assertNull( self::row() );
	}

	/**
	 * Prüft: a line goes only into a package of an account that may edit the
	 * contents of others of this type, as for a post that is there; none for a
	 * type this site does not know. The notes stay, and an account that may
	 * gets their lines.
	 * Sonst: a package names what its account may not read on the copy.
	 */
	public function testALineIsForAnAccountThatMayEditTheContentsOfOthers(): void {
		self::deleted( 5 );
		self::deleted( 6, 'trash', 'post' );
		$was                    = self::row();
		$GLOBALS['ab_test_can'] = static fn( string $cap ): bool => 'edit_others_posts' !== $cap;
		self::assertSame( array(), self::lines() );
		self::assertSame( $was, self::row() );
		$GLOBALS['ab_test_can'] = static fn(): bool => true;
		self::assertSame( array( 5, 6 ), self::lines() );
		$unknown = str_replace( '"page"', '"event"', (string) $was );
		$GLOBALS['ab_test_options'][ AB_MCP_Sync_Gone::OPTION ] = $unknown;
		self::assertSame( array( 6 ), self::lines() );
		self::assertSame( $unknown, self::row() );
	}

	/**
	 * Prüft: whatever fails, a package is made, without lines: the row of the
	 * notes does not read, or its database is gone; notes of another pair; no
	 * notes; and where only their change is refused, the lines hold.
	 * Sonst: the person cannot fetch the state of her copy.
	 */
	public function testNoNoteStopsAPackage(): void {
		self::assertSame( array(), self::lines() );
		self::deleted( 5 );
		self::deleted( 6 );
		$GLOBALS['wpdb']->unread = array( AB_MCP_Sync_Gone::OPTION );
		self::assertSame( array(), self::lines() );
		$GLOBALS['wpdb']->unread = array();
		$GLOBALS['wpdb']->there  = array( 5 => 'page' );
		$GLOBALS['wpdb']->before = static function ( string $query ): void {
			if ( str_starts_with( $query, 'UPDATE' ) ) {
				$GLOBALS['ab_test_options'][ AB_MCP_Sync_Gone::OPTION ] .= ' ';
			}
		};
		self::assertSame( array( 6 ), self::lines() );
		$GLOBALS['wpdb']->before = null;
		$staging                 = AB_MCP_Settings::get( AB_MCP_Staging::KEY );
		AB_MCP_Settings::set( AB_MCP_Staging::KEY, array( 'bind' => str_repeat( 'a', 32 ) ) + $staging );
		self::assertSame( array(), self::lines() );
		AB_MCP_Settings::set( AB_MCP_Staging::KEY, $staging );
		unset( $GLOBALS['wpdb'] );
		self::assertSame( array(), self::lines() );
	}

	/**
	 * Prüft: the tool wp_delete_post with force deletes past the trash on the
	 * word of a person: the page it deleted is noted with the time of now, one
	 * WordPress did not delete is not, nor is another one deleted before it,
	 * an automatic draft or a type of a plugin. One that lay in the trash
	 * keeps the time it had there.
	 * Sonst: what a person had deleted on the copy stays live; or a page goes
	 * that nobody asked for.
	 */
	public function testThePageTheToolDeletedForGoodIsNoted(): void {
		$tool = static function ( int $id ) {
			ab_test_add_post( $id, array( 'post_type' => 'page', 'post_status' => 'publish' ) );
			return \AB_MCP_Tools_Content::delete_post( array( 'id' => $id, 'force' => true ) );
		};
		$GLOBALS['ab_test_can'] = static fn(): bool => true;

		self::deleted( 5, 'publish' );
		$GLOBALS['ab_test_delete_refused'] = true;
		self::assertSame( 'ab_mcp_delete_failed', $tool( 5 )->get_error_code() );
		$GLOBALS['ab_test_delete_refused'] = false;
		self::assertSame( array(), self::noted() );
		$now = time();
		self::assertSame( array( 'deleted' => true, 'permanent' => true, 'id' => 5 ), $tool( 5 ) );
		$note = json_decode( (string) self::row(), true )['gone'][5];
		self::assertSame( array( 'page', '' ), array_slice( $note, 0, 2 ) );
		self::assertGreaterThanOrEqual( $now, $note[2] );

		self::deleted( 6, 'publish' );
		$tool( 7 );
		$tool( 6 );
		self::deleted( 8, 'auto-draft' );
		$tool( 8 );
		self::deleted( 9, 'publish', 'product' );
		$tool( 9 );
		self::assertSame( array( 5 ), self::noted() );
		self::deleted( 10 );
		$tool( 10 );
		self::assertSame( strtotime( self::AT . ' UTC' ), json_decode( (string) self::row(), true )['gone'][10][2] );
	}

	/** A menu item WordPress deletes, in this menu, naming nothing or an object: kind and number. */
	private static function item_gone( int $id, int $menu, string $type = 'custom', int $of = 0 ): void {
		$GLOBALS['wpdb']->menus = array( $id => $menu );
		ab_test_add_post( $id, array( 'post_type' => 'nav_menu_item', 'post_status' => 'publish' ) );
		update_post_meta( $id, '_menu_item_type', $type );
		update_post_meta( $id, '_menu_item_object_id', (string) $of );
		self::deleted( $id, 'publish', 'nav_menu_item' );
	}

	/** A term WordPress deletes; $within runs once its rows are gone, as its callback for the menu items. */
	private static function term_gone( int $id, int $ttid, string $taxonomy = 'category', ?callable $within = null ): void {
		$GLOBALS['wpdb']->named = array( $id => array( $taxonomy, $ttid ) );
		AB_MCP_Sync_Gone::before_term( $id, $taxonomy );
		$GLOBALS['wpdb']->named = array();
		null === $within || $within();
		AB_MCP_Sync_Gone::deleted_term( $id );
	}

	/**
	 * Prüft: of the notes of plugins and themes only a key made of a SHA-256
	 * goes into a package.
	 * Sonst: whatever stands in the row of a copy goes over the line.
	 */
	public function testOnlyTheKeyOfAPluginOrThemeIsGiven(): void {
		self::deleted( 5 );
		$row = json_decode( (string) self::row(), true );
		$key = AB_MCP_Sync_Gone::unit_key( 'plugin', 'akismet' );
		foreach ( array( $key, 'akismet', strtoupper( $key ), $key . 'a', '7' ) as $one ) {
			$row['gone'][ $one ] = array( 'unit', '', 1 );
		}
		$GLOBALS['ab_test_options'][ AB_MCP_Sync_Gone::OPTION ] = wp_json_encode( $row );
		self::assertSame( array( $key ), AB_MCP_Sync_Gone::units() );
	}

	/**
	 * Prüft: a menu item and a term are noted where a person who may do it
	 * deletes them, the item with its menus, the term by its term_taxonomy_id
	 * under a key of its own. Not: without the right, in a run of this
	 * plugin, before WordPress is up, a term of another taxonomy. An item
	 * WordPress deletes with a page out of the trash or with a term is noted
	 * where that one is, without a person too, and not with a page that is
	 * not noted.
	 * Sonst: what an import or a run took away goes from the live site; or
	 * the item of a page WordPress deletes after thirty days stays there.
	 */
	public function testAMenuItemAndATermAreNotedWhereAPersonDeletesThem(): void {
		require_once __DIR__ . '/../includes/sync/class-sync-guard.php';
		self::deleted( 5 );
		self::item_gone( 6, 3 );
		self::term_gone( 5, 40 );
		$gone = json_decode( (string) self::row(), true )['gone'];
		self::assertSame( array( 5, 6, 't5' ), array_keys( $gone ) );
		self::assertSame( array( array( 'nav_menu_item', '', array( 3 ) ), array( 'category', '', 40 ) ), array( array( $gone[6][0], $gone[6][1], $gone[6][3] ), array( $gone['t5'][0], $gone['t5'][1], $gone['t5'][3] ) ) );

		$was = self::noted();
		self::term_gone( 7, 41, 'product_cat' );
		foreach ( array( 'right', 'run', 'init' ) as $without ) {
			$GLOBALS['ab_test_can']         = static fn(): bool => 'right' !== $without;
			\AB_MCP_Sync_Guard::$owner      = 'run' === $without;
			$GLOBALS['ab_test_did']['init'] = 'init' === $without ? 0 : 1;
			self::item_gone( 8, 3 );
			self::term_gone( 8, 42 );
			self::assertSame( $was, self::noted(), $without );
		}
		$page = static function ( int $id, string $status ): void {
			$post = (object) array( 'ID' => $id, 'post_type' => 'page', 'post_status' => $status, 'post_modified_gmt' => self::AT );
			AB_MCP_Sync_Gone::before( $id, $post );
			self::item_gone( $id + 1, 3, 'post_type', $id );
			AB_MCP_Sync_Gone::deleted( $id, $post );
		};
		$page( 20, 'trash' );
		$page( 30, 'publish' );
		self::assertSame( array( 5, 6, 't5', 21, 20 ), self::noted(), 'No person: with the page out of the trash only.' );
		$GLOBALS['ab_test_did']['init'] = 1;
		self::term_gone( 50, 60, 'post_tag', static fn() => self::item_gone( 51, 3, 'taxonomy', 50 ) );
		self::assertSame( array( 5, 6, 't5', 21, 20, 51, 't50' ), self::noted() );
	}

	/**
	 * Prüft: a term goes into the package that read the place of its
	 * term_taxonomy_id, not of its number, a menu item into the one that read
	 * its number among the items, not among the menus; the import of the live
	 * site takes both lines. One that is there again has none.
	 * Sonst: a line lies beside a package that holds the kind whole, and the
	 * live site refuses the whole fetching.
	 */
	public function testATermGoesByItsTaxonomyNumberAndAMenuItemByThePlaceOfTheItems(): void {
		require_once __DIR__ . '/../includes/sync/class-sync-import.php';
		$GLOBALS['ab_test_way']['taxonomies'] = array( 'category' => (object) array( 'cap' => (object) array( 'delete_terms' => 'manage_categories' ) ) );
		self::term_gone( 5, 40 );
		self::item_gone( 6, 3 );
		$term  = static fn( ?int $after ): array => array( 'kind' => 'term', 'inner' => null === $after ? null : array( 'after' => $after ) );
		$menu  = static fn( string $part, int $after ): array => array( 'kind' => 'menu', 'inner' => array( 'part' => $part, 'after' => $after ) );
		self::assertSame( array( 5, 6 ), self::lines() );
		self::assertSame( array(), self::lines( null, $term( 39 ) ) );
		self::assertSame( array( 5 ), self::lines( $term( 39 ), $term( 40 ) ) );
		self::assertSame( array( 5 ), self::lines( $term( 39 ), $menu( 'menus', 90 ) ) );
		self::assertSame( array(), self::lines( $term( 40 ), $menu( 'items', 5 ) ) );
		self::assertSame( array( 6 ), self::lines( $menu( 'menus', 90 ), $menu( 'items', 6 ) ) );
		self::assertSame( array( 6 ), self::lines( $menu( 'items', 5 ), null ) );
		self::assertSame( array(), self::lines( $menu( 'items', 6 ), null ) );
		$takes = new \ReflectionMethod( \AB_MCP_Sync_Import::class, 'line_shaped' );
		foreach ( AB_MCP_Sync_Gone::lines( array(), null, null, true ) as $line ) {
			self::assertTrue( $takes->invoke( null, $line ), $line['kind'] );
			self::assertSame( 'trash', $line['post_status'] );
		}
		$GLOBALS['wpdb']->named = array( 5 => array( 'category', 40 ) );
		$GLOBALS['wpdb']->there = array( 5 => 'page' );
		self::assertSame( array( 6 ), self::lines() );
		self::assertSame( array( 6 ), self::noted(), 'The post 5 is another object than the term 5.' );
	}

	/**
	 * Prüft: a menu the person deletes on the menu screen is noted with the
	 * SHA-256 of its slug, alone or in the list there; one deleted elsewhere, or
	 * on the screen of another menu, is not. Its line goes into the package that read its
	 * place among the menus, not among their items, and the import takes it.
	 * Sonst: an import on the copy speaks for the person, or a line lies beside
	 * a package that holds the kind whole.
	 */
	public function testAMenuIsNotedOnlyWhereThePersonDeletesThisOne(): void {
		require_once __DIR__ . '/../includes/sync/class-sync-import.php';
		$GLOBALS['ab_test_way']['taxonomies'] = array( 'nav_menu' => (object) array( 'cap' => (object) array( 'delete_terms' => 'edit_theme_options' ) ) );
		$GLOBALS['ab_test_did']['init']       = 1;
		self::term_gone( 4, 14, 'nav_menu' );
		self::assertSame( array(), self::noted(), 'Not on the menu screen.' );
		$GLOBALS['ab_test_is_admin'] = true;
		$GLOBALS['pagenow']          = 'nav-menus.php';
		$_REQUEST                    = array( 'action' => 'delete', 'menu' => '5' );
		self::term_gone( 4, 14, 'nav_menu' );
		self::assertSame( array(), self::noted(), 'The screen deletes another one.' );
		self::term_gone( 5, 15, 'nav_menu' );
		$_REQUEST = array( 'action' => 'delete_menus', 'delete_menus' => array( '6' ) );
		self::term_gone( 6, 16, 'nav_menu' );
		$_REQUEST = array();
		self::assertSame( array( 't5', 't6' ), self::noted() );
		$menu = static fn( string $part, int $after ): array => array( 'kind' => 'menu', 'inner' => array( 'part' => $part, 'after' => $after ) );
		self::assertSame( array( 5, 6 ), self::lines() );
		self::assertSame( array( 5 ), self::lines( null, $menu( 'menus', 15 ) ) );
		self::assertSame( array( 6 ), self::lines( $menu( 'menus', 15 ), $menu( 'items', 3 ) ) );
		self::assertSame( array(), self::lines( $menu( 'items', 3 ), null ) );
		$takes = new \ReflectionMethod( \AB_MCP_Sync_Import::class, 'line_shaped' );
		foreach ( AB_MCP_Sync_Gone::lines( array(), null, null, true ) as $line ) {
			self::assertTrue( $takes->invoke( null, $line ) );
			self::assertSame( array( 'menu', 'trash', 'nav_menu' ), array( $line['kind'], $line['post_status'], $line['identity']['taxonomy'] ) );
			self::assertSame( $line['ref'] . ' ' . hash( 'sha256', '0' ) . ' __trashed', $line['identity']['slug'] );
		}
	}

	/** @var string What the notes of the staging site are bound to. */
	private static $bound = '';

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
			$one[ $id ] = AB_MCP_Sync_Rows::language_now( $id );
			$all[ $id ] = AB_MCP_Sync_Identity::language( 'post', $id, $ctx ) ?? '?';
		}
		self::assertSame( array( 1 => '', 'de', '?', 'fr', '?', 'it', 'it', '?', '', '' ), $one );
		self::assertSame( $all, $one, 'By the rule of the index.' );
		foreach ( array( '/term_relationships/', '/information_schema/', '/icl_translations` WHERE/' ) as $fail ) {
			$GLOBALS['wpdb']->fail = $fail;
			self::assertNull( AB_MCP_Sync_Rows::language_now( 6 ), $fail );
		}
		AB_MCP_Sync_Identity::reset();
	}
}
