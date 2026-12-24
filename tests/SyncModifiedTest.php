<?php
/**
 * «Datum», part D1: the time of the last save of a post or an image across
 * the boundary of the two sites, as a whole number modified on the open
 * lines of the inventory, only where the order announced it.
 *
 * R4-1: AB_MCP_Sync_Rows::modified_at() takes the stored value only where
 * it is exactly Y-m-d H:i:s, not the zero date, a time after 1970 and that
 * time written back in UTC is the value; anything else is no date.
 * PA-9 (Unit): (a) the old import against the new export: every line made
 * without the announcement, of the inventory and of a package of objects,
 * stays inside the 21 fields LINE_FIELDS had at 14580918 (a literal);
 * (b) with the announcement: the readers of a page and an image give the
 * date beside the form, an open line carries it, a held line and a line of
 * a package of objects never, two versions apart only in the date have the
 * same hash, mapped and mapped_possible, the new import takes a line with
 * and without it and refuses it as text or negative; (e) a stored value
 * that is no date: the line has no field, the import takes it, the line
 * beside it keeps its own.
 * M2: the date stays out of compared() and out of the pair its line makes
 * (AB_MCP_Sync_Pickup::same(), the bases are its hash).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Sync_Canon;
use AB_MCP_Sync_Export;
use AB_MCP_Sync_Import;
use AB_MCP_Sync_Inventory;
use AB_MCP_Sync_Kind_Attachment;
use AB_MCP_Sync_Kind_Post;
use AB_MCP_Sync_Kinds;
use AB_MCP_Sync_Pickup;
use AB_MCP_Sync_Proposal;
use AB_MCP_Sync_Push;
use AB_MCP_Sync_Rows;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;

require_once __DIR__ . '/site-info-stubs.php';
require_once __DIR__ . '/sync-run-stubs.php';
require_once __DIR__ . '/sync-stubs.php';
require_once __DIR__ . '/../includes/sync/class-sync-import.php';
require_once __DIR__ . '/../includes/sync/class-sync-db-kinds.php';
require_once __DIR__ . '/../includes/sync/class-sync-push.php';
require_once __DIR__ . '/../includes/sync/class-sync-pickup.php';

final class SyncModifiedTest extends TestCase {

	/** The fields of a line LINE_FIELDS names at 14580918, before «Datum»: what an older import takes. */
	const OLD_FIELDS = array( 'b9', 'canon', 'complete', 'hash', 'identity', 'instances', 'kind', 'locks', 'mapped', 'mapped_possible', 'meta', 'possible', 'post_status', 'reason_code', 'ref', 'refs', 'size', 'status', 'target', 'twin', 'unread' );

	/** A stored time and its Unix time (gmmktime( 8, 0, 0, 10, 1, 2026 )). */
	const AT = '2026-10-01 08:00:00';

	protected function setUp(): void {
		AB_MCP_Sync_Kinds::reset();
	}

	protected function tearDown(): void {
		AB_MCP_Sync_Kinds::reset();
		AB_MCP_Sync_Proposal::forget();
		( new ReflectionProperty( AB_MCP_Sync_Inventory::class, 'ctx' ) )->setValue( null, null );
	}

	/* ----------------------------------------------------------- R4-1 */

	/** @return array<string,array{0:mixed,1:int}> */
	public static function storedValues(): array {
		return array(
			'a time'                => array( self::AT, gmmktime( 8, 0, 0, 10, 1, 2026 ) ),
			'the first second'      => array( '1970-01-01 00:00:01', 1 ),
			'empty'                 => array( '', 0 ),
			'the zero date'         => array( '0000-00-00 00:00:00', 0 ),
			'30 February'           => array( '2026-02-30 10:00:00', 0 ),
			'the year 1969'         => array( '1969-12-31 23:59:59', 0 ),
			'the epoch'             => array( '1970-01-01 00:00:00', 0 ),
			'without seconds'       => array( '2026-10-01 08:00', 0 ),
			'with a T'              => array( '2026-10-01T08:00:00', 0 ),
			'a space before'        => array( ' ' . self::AT, 0 ),
			'a line break after'    => array( self::AT . "\n", 0 ),
			'a zone after'          => array( self::AT . ' UTC', 0 ),
			'hour 24'               => array( '2026-10-01 24:00:00', 0 ),
			'month 13'              => array( '2026-13-01 08:00:00', 0 ),
			'unreadable'            => array( 'gestern', 0 ),
			'null'                  => array( null, 0 ),
			'the number of it'      => array( gmmktime( 8, 0, 0, 10, 1, 2026 ), 0 ),
			'digits of another set' => array( '２０２６-10-01 08:00:00', 0 ),
		);
	}

	/**
	 * Sonst: without any check the empty value gives the time of now and the
	 * zero date a negative number; without (4) 30 February gives the 2nd of
	 * March; without (3) 1969 gives -1.
	 */
	#[DataProvider( 'storedValues' )]
	public function testTheStoredTimeIsADateOnlyWhereItIsOne( $raw, int $expected ): void {
		self::assertSame( $expected, AB_MCP_Sync_Rows::modified_at( $raw ) );
	}

	/* ------------------------------------------------- PA-9 (b) readers */

	public function testTheReadersOfAPageAndAnImageGiveTheDateBesideTheFormAndTheHashStays(): void {
		$at = gmmktime( 8, 0, 0, 10, 1, 2026 );
		foreach ( array( 'page' => array( self::class, 'read_post' ), 'image' => array( self::class, 'read_attachment' ) ) as $case => $read ) {
			$one   = $read( self::AT );
			$other = $read( '2026-11-02 09:30:00' );
			self::assertSame( $at, $one['modified'] ?? null, $case . ': the time of the last save beside the form.' );
			self::assertSame( gmmktime( 9, 30, 0, 11, 2, 2026 ), $other['modified'] ?? null, $case );
			self::assertSame( $one['form'], $other['form'], $case . ': the date is not in the form.' );
			self::assertSame( $one['hash'], $other['hash'], $case . ': nor in its hash.' );
			self::assertSame( array_diff_key( $one, array( 'modified' => 0 ) ), array_diff_key( $other, array( 'modified' => 0 ) ), $case . ': and nothing else differs.' );
			self::assertArrayNotHasKey( 'modified', $one['form']['row'], $case );
			// The inventory keeps it beside its hashes, its mapped forms the same.
			self::with_context();
			$a = AB_MCP_Sync_Inventory::entry( $one );
			$b = AB_MCP_Sync_Inventory::entry( $other );
			self::assertSame( $at, $a['modified'] ?? null, $case );
			foreach ( array( 'hash', 'mapped', 'mapped_possible' ) as $field ) {
				self::assertSame( $a[ $field ], $b[ $field ], $case . ': ' . $field );
			}
			self::assertIsString( $a['mapped'], $case . ': mapped is computed, not null on both.' );
		}
	}

	/* ---------------------------------------------- PA-9 (b) the line */

	/**
	 * Sonst (red before «Datum»): the line never carries the field, and the
	 * import refuses a line that does.
	 */
	public function testWithTheAnnouncementOnlyALineCarriesTheDateAndTheImportTakesItWithAndWithout(): void {
		$at    = gmmktime( 8, 0, 0, 10, 1, 2026 );
		$entry = AB_MCP_Sync_Inventory::entry( self::read_post( self::AT ) );
		$with  = AB_MCP_Sync_Export::line( $entry, true );
		self::assertSame( $at, $with['modified'] ?? null, 'Announced: the open line carries the date.' );
		self::assertArrayNotHasKey( 'modified', AB_MCP_Sync_Export::line( $entry, false ) );
		self::assertArrayNotHasKey( 'modified', AB_MCP_Sync_Export::line( $entry ), 'Without the announcement, as before.' );
		self::assertSame( AB_MCP_Sync_Export::line( $entry ), array_diff_key( $with, array( 'modified' => 0 ) ), 'Nothing else changes.' );
		// The image of this test is held: without a database its uploads do
		// not read (a lock of the credential check, uploads:upload_path).
		// Its reader gave the date, and its held line carries it and nothing else («klick-nie-stumm»).
		$image = AB_MCP_Sync_Inventory::entry( self::read_attachment( self::AT ) );
		self::assertSame( $at, $image['modified'] ?? null );
		self::assertTrue( AB_MCP_Sync_Export::credential_locked( $image['locks'] ) );
		self::assertSame( AB_MCP_Sync_Export::line( $image ) + array( 'modified' => $at ), AB_MCP_Sync_Export::line( $image, true ), 'A held line carries its date and nothing else.' );
		self::assertArrayNotHasKey( 'modified', AB_MCP_Sync_Export::line( $image ), 'Not announced: none.' );
		$mixed = array( 'credentials' => array( 'b9' => array(), 'mixed' => array( array( 'unit' => 'post_content', 'fields' => array( 'api_key' ) ) ) ) ) + $entry;
		$held  = AB_MCP_Sync_Export::line( $mixed, true );
		self::assertSame( array( 'kind', 'ref', 'identity', 'status', 'locks', 'modified' ), array_keys( $held ), 'A page a credential holds.' );
		// Never what the live site could not tell from a page: one WordPress made for the editor, one in the trash without a name; nor one whose name is a credential.
		$named = static fn( string $name ): array => array( 'identity' => array( 'post_name' => $name ) + $entry['identity'] );
		foreach ( array( 'auto-draft' => array( 'post_status' => 'auto-draft' ), 'trash' => array( 'post_status' => 'trash' ) + $named( '' ), 'b9' => array( 'status' => 'b9' ), 'no status' => array( 'status' => null ) ) as $case => $over ) {
			self::assertArrayNotHasKey( 'modified', AB_MCP_Sync_Export::line( $over + $mixed, true ), $case );
		}
		self::assertSame( $at, AB_MCP_Sync_Export::line( array( 'post_status' => 'trash' ) + $named( 'team__trashed' ) + $mixed, true )['modified'] ?? null, 'Its name says that it is in the trash.' );
		// A package of objects: never.
		$object = AB_MCP_Sync_Export::object_line( self::read_post( self::AT ) + array( 'content' => array() ) );
		self::assertArrayHasKey( 'form', $object );
		self::assertArrayNotHasKey( 'modified', $object, 'No date in a package of objects.' );

		// The new import: with and without the field; not as text or negative; on a held line nothing beside it.
		self::assertTrue( self::shaped( $with ), 'With the date.' );
		self::assertTrue( self::shaped( AB_MCP_Sync_Export::line( $entry ) ), 'Without it: never required.' );
		self::assertTrue( self::shaped( array( 'modified' => 0 ) + $with ) );
		foreach ( array( 'as text' => (string) $at, 'negative' => -1, 'a fraction' => 1.5, 'true' => true, 'null' => null ) as $case => $value ) {
			self::assertFalse( self::shaped( array( 'modified' => $value ) + $with ), 'Refused ' . $case . '.' );
		}
		$held = AB_MCP_Sync_Export::line( $image, true );
		self::assertTrue( self::shaped( $held ), 'The held line of the image with its date.' );
		self::assertTrue( self::shaped( AB_MCP_Sync_Export::line( $image ) ), 'And without, as an older copy sends it.' );
		self::assertFalse( self::shaped( array( 'modified' => (string) $at ) + $held ), 'Refused as text on it too.' );
		self::assertFalse( self::shaped( $held + array( 'hash' => str_repeat( 'a', 64 ) ) ), 'A held line with a hash is no line of this site.' );
	}

	/* ------------------------------------------ PA-9 (a) the old import */

	/**
	 * Sonst: line() lays the date on without the announcement, and an older
	 * import refuses every such line (a field it has no place for).
	 */
	public function testEveryLineMadeWithoutTheAnnouncementStaysInsideTheFieldsOfTheOldImport(): void {
		$results = array(
			'page'         => self::read_post( self::AT ),
			'image (held)' => self::read_attachment( self::AT ),
		);
		foreach ( $results as $case => $result ) {
			self::assertArrayHasKey( 'modified', $result, $case . ': the reader gave the date.' );
			$line = AB_MCP_Sync_Export::line( AB_MCP_Sync_Inventory::entry( $result ) );
			self::assertSame( array(), array_values( array_diff( array_keys( $line ), self::OLD_FIELDS ) ), $case . ': the line of the inventory.' );
			$object = AB_MCP_Sync_Export::object_line( $result + array( 'content' => array() ) );
			self::assertSame( array(), array_values( array_diff( array_keys( array_diff_key( $object, array( 'form' => 0, 'content' => 0 ) ) ), self::OLD_FIELDS ) ), $case . ': the line of a package of objects, without form and content.' );
		}
	}

	/* ------------------------------------------ PA-9 (e) the stored time */

	/** @return array<string,array{0:string}> */
	public static function noDate(): array {
		return array(
			'empty'         => array( '' ),
			'the zero date' => array( '0000-00-00 00:00:00' ),
			'30 February'   => array( '2026-02-30 10:00:00' ),
			'the year 1969' => array( '1969-12-31 23:59:59' ),
			'unreadable'    => array( 'gestern' ),
		);
	}

	/**
	 * Sonst: empty and the zero date go through a conversion without a
	 * check, 30 February without (4), 1969 without (3).
	 */
	#[DataProvider( 'noDate' )]
	public function testAStoredValueThatIsNoDateLeavesTheFieldOutOfItsLineAlone( string $raw ): void {
		$result = self::read_post( $raw );
		self::assertArrayNotHasKey( 'modified', $result );
		$line = AB_MCP_Sync_Export::line( AB_MCP_Sync_Inventory::entry( $result ), true );
		self::assertArrayHasKey( 'hash', $line, 'An open line.' );
		self::assertArrayNotHasKey( 'modified', $line, 'No field on this line.' );
		self::assertTrue( self::shaped( $line ), 'The import takes it.' );
		$next = AB_MCP_Sync_Export::line( AB_MCP_Sync_Inventory::entry( self::read_post( self::AT ) ), true );
		self::assertSame( gmmktime( 8, 0, 0, 10, 1, 2026 ), $next['modified'] ?? null, 'The line beside it keeps its own.' );
		self::assertSame( $line['hash'], $next['hash'], 'The same form.' );
		// The reader of an image alike.
		self::assertArrayNotHasKey( 'modified', self::read_attachment( $raw ) );
		self::assertArrayHasKey( 'modified', self::read_attachment( self::AT ) );
	}

	/* ------------------------------------------------------------- M2 */

	/**
	 * Sonst: the field goes into compared() (the hashes of this site a plan
	 * binds) or into the pair its line makes.
	 */
	public function testTheDateStaysOutOfTheComparisonAndOfThePairItsLineMakes(): void {
		self::with_context();
		$staging = AB_MCP_Sync_Export::line( AB_MCP_Sync_Inventory::entry( self::read_post( self::AT ) ), true );
		$bare    = array_diff_key( $staging, array( 'modified' => 0 ) );
		self::assertArrayHasKey( 'modified', $staging );

		// compared(): the lines of the report as the stand-in of the store gives them.
		$compared = static function ( array $line ): array {
			$store = new class( $line ) {
				/** @var array The line of the file. */
				private $line;
				public function __construct( array $line ) {
					$this->line = $line;
				}
				public function get( $space, $gid, $name, $sha ) {
					unset( $space, $gid, $name, $sha );
					return (string) wp_json_encode( array( 'data' => array( $this->line ) ) );
				}
			};
			( new ReflectionProperty( AB_MCP_Sync_Proposal::class, 'naht_sync_proposal' ) )->setValue( null, $store );
			$found = array(
				'gid'   => 'g1',
				'parts' => array(
					array(
						'b9'    => 0,
						'files' => array(
							array(
								'name' => 'f1',
								'sha'  => 's1',
							),
						),
					),
				),
			);
			return ( new ReflectionMethod( AB_MCP_Sync_Push::class, 'compared' ) )->invoke( null, $found, null, array(), array() );
		};
		$with = $compared( $staging );
		self::assertSame( array( "post\0" . '7' => $staging['hash'] ), $with );
		self::assertSame( $compared( $bare ), $with, 'compared() with and without the date.' );

		// The pair its line makes (stage pairs): the same decision, its bases the hashes.
		$entry = array(
			'kind'     => 'post',
			'subtype'  => 'page',
			'action'   => 'pair',
			'proposal' => 'equal',
			'staging'  => array( 'ref' => '7' ),
			'live'     => array( 'ref' => '12' ),
		);
		$live  = array( 'ref' => '12', 'places' => array() ) + $bare;
		$now   = array(
			'hash'     => $live['hash'],
			'identity' => $live['identity'],
			'status'   => 'publish',
		);
		$same  = AB_MCP_Sync_Pickup::same( $entry, array( 'places' => array() ) + $staging, $live, $now, false );
		self::assertSame( 'active', $same );
		self::assertSame( $same, AB_MCP_Sync_Pickup::same( $entry, array( 'places' => array() ) + $bare, $live, $now, false ), 'The pair with and without the date.' );
	}

	/* ---------------------------------------------------------- helpers */

	/** The context of the inventory, as AB_MCP_Sync_Inventory sets it for a reading. */
	private static function with_context(): void {
		( new ReflectionProperty( AB_MCP_Sync_Inventory::class, 'ctx' ) )->setValue( null, self::ctx() );
	}

	/** The context of a reading of this site. */
	private static function ctx(): array {
		return AB_MCP_Sync_Canon::context(
			array( 'https://staging.test' ),
			static function ( int $id ): string {
				return 'user' . $id;
			}
		);
	}

	/** A page (post 7) read by its reader, stored with $modified_gmt. */
	private static function read_post( string $modified_gmt ): array {
		$rows = array(
			'row'  => self::row( '7', 'page', $modified_gmt ),
			'meta' => array(),
			'tax'  => array(),
		);
		return ( new ReflectionMethod( AB_MCP_Sync_Kind_Post::class, 'canonical_of' ) )->invoke( null, 7, $rows, array( 'ctx' => self::ctx() ) );
	}

	/** An image (attachment 9) read by its reader, stored with $modified_gmt. */
	private static function read_attachment( string $modified_gmt ): array {
		$rows = array(
			'row'  => array( 'post_mime_type' => 'image/jpeg' ) + self::row( '9', 'attachment', $modified_gmt ),
			'meta' => array(
				array(
					'meta_id' => 1,
					'key'     => '_wp_attached_file',
					'value'   => '2026/10/bild.jpg',
				),
			),
			'tax'  => array(),
		);
		return ( new ReflectionMethod( AB_MCP_Sync_Kind_Attachment::class, 'attachment_of' ) )->invoke( null, 9, $rows, array( 'ctx' => self::ctx() ) );
	}

	/** A row of the posts table, as it holds it. */
	private static function row( string $id, string $type, string $modified_gmt ): array {
		return array(
			'ID'                    => $id,
			'post_author'           => '1',
			'post_date'             => '2026-10-01 10:00:00',
			'post_date_gmt'         => '2026-10-01 08:00:00',
			'post_content'          => 'Inhalt.',
			'post_title'            => 'Titel',
			'post_excerpt'          => '',
			'post_status'           => 'attachment' === $type ? 'inherit' : 'publish',
			'comment_status'        => 'closed',
			'ping_status'           => 'closed',
			'post_password'         => '',
			'post_name'             => 'titel',
			'to_ping'               => '',
			'pinged'                => '',
			'post_modified'         => $modified_gmt,
			'post_modified_gmt'     => $modified_gmt,
			'post_content_filtered' => '',
			'post_parent'           => '0',
			'guid'                  => 'https://staging.test/?p=' . $id,
			'menu_order'            => '0',
			'post_type'             => $type,
			'post_mime_type'        => '',
			'comment_count'         => '0',
		);
	}

	/** Whether the import takes a line of the inventory (line_shaped()). */
	private static function shaped( array $line ): bool {
		return ( new ReflectionMethod( AB_MCP_Sync_Import::class, 'line_shaped' ) )->invoke( null, $line );
	}
}
