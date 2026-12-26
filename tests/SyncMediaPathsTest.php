<?php
/**
 * The file list of an attachment worked out as wp_delete_attachment_files()
 * does (AB_MCP_Sync_Media::paths(), Z8 decision 26), one role at a time, and
 * the path rules: relative, no "..", no absolute start, no NUL, backslash
 * or control character; facts only for regular files under the uploads
 * without a link on the way; the reverse map of shared paths. Against the
 * core function itself in tests/integration/SyncMediaListTest.php.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Sync_Env;
use AB_MCP_Sync_Media;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/sync-canon-stubs.php';
require_once __DIR__ . '/site-info-stubs.php';
require_once __DIR__ . '/sync-stubs.php';
require_once __DIR__ . '/../includes/sync/class-sync-media.php';
require_once __DIR__ . '/../includes/sync/class-sync-env.php';

/**
 * A stream wrapper that counts the questions the file system functions ask it.
 */
final class SyncMediaProbeStream {
	/** @var int */
	public static $asked = 0;

	/** @var resource|null */
	public $context;

	public function url_stat( $path, $flags ) {
		++self::$asked;
		return false;
	}
}

/**
 * A $wpdb with a collation that tells upper from lower case, for named_by()
 * (GD-7-13): it answers the row of upload_path (none) and the two queries of
 * named_by() from the meta rows a test sets. LIKE compares byte for byte, a
 * "_" matches one byte, REPLACE() replaces bytes, and LOWER() writes the
 * letters A to Z in lower case as a binary collation does (utf8mb4_bin),
 * the I as ı as a Turkish one does (utf8mb4_tr_0900_as_cs), İ as i, and of
 * the letters beyond ASCII those the tests use (Ä Ö Ü Ş) in lower case. It
 * reads the conditions out of the prepared query and nothing else; that the
 * SQL runs is shown against MariaDB by the integration tests of named_by()
 * (SyncMediaTest).
 */
final class SyncMediaBinaryWpdb {
	public $options     = 'wp_options';
	public $posts       = 'wp_posts';
	public $postmeta    = 'wp_postmeta';
	public $last_error  = '';
	public $last_result = array();
	/** @var array<int,array{0:int,1:string,2:string}> In meta_id order: post_id, meta_key, meta_value. */
	public $meta = array();

	/** An attachment's rows: its file and its metadata with that file. */
	public function attach( int $id, string $file, array $meta = array() ): void {
		$this->meta[] = array( $id, '_wp_attached_file', $file );
		$this->meta[] = array( $id, '_wp_attachment_metadata', serialize( array( 'file' => $file ) + $meta ) );
	}

	public function esc_like( $text ) {
		return addcslashes( (string) $text, '_%\\' );
	}

	/** One pass, so a value put in is never read as a placeholder. */
	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$at = 0;
		return (string) preg_replace_callback(
			'/%[sd]/',
			static function ( $m ) use ( $args, &$at ) {
				$arg = $args[ $at++ ];
				return '%d' === $m[0] ? (string) (int) $arg : "'" . addslashes( (string) $arg ) . "'";
			},
			(string) $query
		);
	}

	/** The row of upload_path: none, so the uploads are WP_CONTENT_DIR/uploads. */
	public function query( $sql ) {
		$this->last_result = array();
		return 0;
	}

	/** The candidates: DISTINCT post_id of the rows one LIKE matches, beside except, after the cursor, ascending, up to the limit. */
	public function get_col( $sql ) {
		if ( 1 !== preg_match( '/ AND pm\.post_id != (\d+) AND pm\.post_id > (\d+) ORDER BY pm\.post_id ASC LIMIT (\d+)$/', (string) $sql, $page ) ) {
			return null;
		}
		// [LOWER( ][REPLACE( ]pm.meta_value[, 'a', 'b' )][ )] LIKE [LOWER( ]'pattern'
		preg_match_all( '/(LOWER\( )?(REPLACE\( )?pm\.meta_value(?:, \'(.)\', \'(.)\' \))?(?: \))? LIKE (LOWER\( )?\'((?:[^\'\\\\]|\\\\.)*)\'/', (string) $sql, $likes, PREG_SET_ORDER );
		$ids = array();
		foreach ( $this->meta as $row ) {
			if ( $row[0] === (int) $page[1] || $row[0] <= (int) $page[2] ) {
				continue;
			}
			foreach ( $likes as $like ) {
				$text    = '' === $like[2] ? $row[2] : str_replace( $like[3], $like[4], $row[2] );
				$text    = '' === $like[1] ? $text : self::lower( $text );
				$pattern = '' === $like[5] ? stripslashes( $like[6] ) : self::lower( stripslashes( $like[6] ) );
				if ( 1 === preg_match( self::like( $pattern ), $text ) ) {
					$ids[ $row[0] ] = (string) $row[0];
					break;
				}
			}
		}
		ksort( $ids );
		return array_slice( array_values( $ids ), 0, (int) $page[3] );
	}

	/** The rows of the candidates, in meta_id order. */
	public function get_results( $sql, $output = null ) {
		preg_match( '/WHERE post_id IN \( ([0-9, ]+) \)/', (string) $sql, $in );
		$want = array_map( 'intval', explode( ',', $in[1] ?? '' ) );
		$out  = array();
		foreach ( $this->meta as $row ) {
			if ( in_array( $row[0], $want, true ) ) {
				$out[] = array(
					'post_id'    => (string) $row[0],
					'meta_key'   => $row[1], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a row of the stand-in.
					'meta_value' => $row[2], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- a row of the stand-in.
				);
			}
		}
		return $out;
	}

	/** LOWER() as the class says: A to Z, I as ı, İ as i, Ä Ö Ü Ş. */
	private static function lower( string $text ): string {
		$map = array_combine( range( 'A', 'Z' ), range( 'a', 'z' ) );
		return strtr( $text, array( 'I' => "\u{0131}", "\u{0130}" => 'i', "\u{00C4}" => "\u{00E4}", "\u{00D6}" => "\u{00F6}", "\u{00DC}" => "\u{00FC}", "\u{015E}" => "\u{015F}" ) + $map );
	}

	/** A pattern of LIKE as a regular expression over bytes. */
	private static function like( string $pattern ): string {
		$out = '';
		for ( $i = 0, $n = strlen( $pattern ); $i < $n; $i++ ) {
			$c = $pattern[ $i ];
			if ( '\\' === $c && $i + 1 < $n ) {
				$out .= preg_quote( $pattern[ ++$i ], '/' );
			} elseif ( '%' === $c ) {
				$out .= '.*';
			} elseif ( '_' === $c ) {
				$out .= '.';
			} else {
				$out .= preg_quote( $c, '/' );
			}
		}
		return '/^' . $out . '$/s';
	}
}

final class SyncMediaPathsTest extends TestCase {

	private const BASE = '/srv/site/wp-content/uploads';

	/** @var string Temporary uploads folder. */
	private $dir = '';

	protected function tearDown(): void {
		if ( '' !== $this->dir && is_dir( $this->dir ) ) {
			$it = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $this->dir, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::CHILD_FIRST );
			foreach ( $it as $file ) {
				( $file->isDir() && ! $file->isLink() ) ? rmdir( $file->getPathname() ) : unlink( $file->getPathname() );
			}
			rmdir( $this->dir );
		}
	}

	private static function list_of( $attached, $meta, $backup = null ): array {
		$out = AB_MCP_Sync_Media::paths( $attached, $meta, $backup, self::BASE );
		$map = array();
		foreach ( $out['files'] as $file ) {
			$map[ $file['path'] ] = $file['roles'];
		}
		return array( $map, array_column( $out['problems'], 'problem', 'role' ) );
	}

	public function testEveryRoleTheCoreDeletes(): void {
		list( $files, $problems ) = self::list_of(
			'2026/11/bild-scaled.jpg',
			array(
				'file'                  => '2026/11/bild-scaled.jpg',
				'thumb'                 => 'bild-thumb.jpg',
				'sizes'                 => array(
					'thumbnail'    => array( 'file' => 'bild-150x150.jpg' ),
					'medium'       => array( 'file' => 'bild-300x200.jpg' ),
					'medium_large' => array( 'file' => 'bild-300x200.jpg' ),
					'broken'       => array( 'width' => 1 ),
				),
				'original_image'        => 'bild.jpg',
				'source_image'          => 'bild.heic',
				'animated_video'        => 'bild.mp4',
				'animated_video_poster' => 'bild-poster.jpg',
			),
			array(
				'full-orig'      => array( 'file' => 'bild-e1.jpg' ),
				'thumbnail-orig' => array( 'file' => 'bild-150x150-e1.jpg' ),
			)
		);
		self::assertSame( array(), $problems );
		self::assertSame(
			array(
				'2026/11/bild-thumb.jpg'          => array( 'thumb' ),
				'2026/11/bild-150x150.jpg'        => array( 'size:thumbnail' ),
				'2026/11/bild-300x200.jpg'        => array( 'size:medium', 'size:medium_large' ),
				'2026/11/bild.jpg'                => array( 'original_image' ),
				'2026/11/bild.heic'               => array( 'source_image' ),
				'2026/11/bild.mp4'                => array( 'animated_video' ),
				'2026/11/bild-poster.jpg'         => array( 'animated_video_poster' ),
				'2026/11/bild-e1.jpg'             => array( 'backup:full-orig' ),
				'2026/11/bild-150x150-e1.jpg'     => array( 'backup:thumbnail-orig' ),
				'2026/11/bild-scaled.jpg'         => array( 'file' ),
			),
			$files
		);
	}

	public function testTheBackupsStandBesideTheFileOfTheMetadataAsInTheCore(): void {
		list( $files ) = self::list_of( 'bild.jpg', array( 'file' => 'bild.jpg' ), array( 'full-orig' => array( 'file' => 'bild-e1.jpg' ) ) );
		self::assertSame( array( 'bild-e1.jpg' => array( 'backup:full-orig' ), 'bild.jpg' => array( 'file' ) ), $files, 'path_join( ".", … ) of the uploads folder itself.' );
		list( $files ) = self::list_of( '2026/11/a.jpg', array( 'file' => '2025/01/a.jpg' ), array( 'full-orig' => array( 'file' => 'a-e1.jpg' ) ) );
		self::assertArrayHasKey( '2025/01/a-e1.jpg', $files, 'The dirname of the metadata, not of _wp_attached_file.' );
		// Companions only as text, as the core takes them.
		list( $files ) = self::list_of( 'a.jpg', array( 'source_image' => array( 'x' ), 'animated_video' => 5 ) );
		self::assertSame( array( 'a.jpg' => array( 'file' ) ), $files );
	}

	public static function unsafe(): array {
		return array(
			'out of the uploads'  => array( 'a.jpg', array( 'sizes' => array( 'x' => array( 'file' => '../../wp-config.php' ) ) ), 'size:x' ),
			'an absolute size'    => array( 'a.jpg', array( 'thumb' => '/etc/passwd' ), 'thumb' ),
			'a backslash'         => array( 'a.jpg', array( 'original_image' => 'a\\b.jpg' ), 'original_image' ),
			'a NUL'               => array( 'a.jpg', array( 'source_image' => "a\0.jpg" ), 'source_image' ),
			'a control character' => array( 'a.jpg', array( 'animated_video' => "a\n.mp4" ), 'animated_video' ),
			'an absolute file'    => array( '/srv/site/wp-content/uploads/a.jpg', array( 'sizes' => array( 'thumbnail' => array( 'file' => 'a-150x150.jpg' ) ) ), 'file' ),
			'a drive'             => array( 'C:\\a.jpg', array(), 'file' ),
			'an empty file'       => array( '', array(), 'file' ),
		);
	}

	#[DataProvider( 'unsafe' )]
	public function testAPathOutsideTheRulesIsAProblemNotAFile( string $attached, array $meta, string $role ): void {
		list( $files, $problems ) = self::list_of( $attached, $meta );
		self::assertSame( 'unsafe', $problems[ $role ] ?? null );
		foreach ( array_keys( $files ) as $path ) {
			self::assertTrue( AB_MCP_Sync_Media::safe_path( $path ), $path );
		}
	}

	public function testAnAbsoluteAttachedFileListsNothingAndNamesOnlyItself(): void {
		$out = AB_MCP_Sync_Media::paths( '/srv/site/wp-content/uploads/a.jpg', array( 'thumb' => 'a-t.jpg', 'sizes' => array( 'thumbnail' => array( 'file' => 'a-150x150.jpg' ) ) ), null, self::BASE );
		self::assertSame( array(), $out['files'] );
		self::assertSame( array( array( 'path' => '/srv/site/wp-content/uploads/a.jpg', 'role' => 'file', 'problem' => 'unsafe' ) ), $out['problems'] );
	}

	/**
	 * Prüft: (a') of the second fix of branch 7 (Codex, astra round of
	 * branch 7, point 1). A path of a list stored absolute under the uploads
	 * (an import of old) does not map safely: paths() lists none of its
	 * files, and unsure() names each where the core finds it (the file, its
	 * sizes beside it; the backups beside an absolute metadata.file), so the
	 * list of their folder is not complete. A path the core maps under the
	 * uploads not even so (outside them, a name that is not plain) leaves no
	 * folder known (null). A list without such a path and an attachment
	 * without a file and backups name none.
	 * Sonst: the reverse map calls a list complete while it leaves out a file
	 * of an attachment, and the report offers to remove that file.
	 */
	public function testAPathThatDoesNotMapSafelyUnderTheUploadsLeavesItsFolderUnsure(): void {
		$meta = array(
			'file'  => self::BASE . '/2026/11/alt.jpg',
			'sizes' => array( 'thumbnail' => array( 'file' => 'alt-150x150.jpg' ) ),
		);
		self::assertSame( array(), AB_MCP_Sync_Media::paths( self::BASE . '/2026/11/alt.jpg', $meta, '', self::BASE )['files'], 'None of them in the list.' );
		$open = AB_MCP_Sync_Media::unsure( self::BASE . '/2026/11/alt.jpg', $meta, '', self::BASE );
		sort( $open );
		self::assertSame( array( '2026/11/alt-150x150.jpg', '2026/11/alt.jpg' ), $open, 'Stored absolute under the uploads: each file where the core finds it.' );
		$backup = array( 'full-1' => array( 'file' => 'alt-e1.jpg' ) );
		self::assertSame( array( '2026/11/alt-e1.jpg' ), AB_MCP_Sync_Media::unsure( '2026/11/alt.jpg', array( 'file' => self::BASE . '/2026/11/alt.jpg' ), $backup, self::BASE ), 'The backups beside an absolute metadata.file.' );
		self::assertNull( AB_MCP_Sync_Media::unsure( '/srv/other/alt.jpg', array(), '', self::BASE ), 'Outside the uploads: no folder known.' );
		self::assertNull( AB_MCP_Sync_Media::unsure( '2026/11/alt.jpg', array( 'sizes' => array( 'thumbnail' => array( 'file' => '../../alt.jpg' ) ) ), '', self::BASE ), 'A name that is not plain: no folder known.' );
		self::assertNull( AB_MCP_Sync_Media::unsure( '', array( 'file' => '2026/11/alt.jpg' ), $backup, self::BASE ), 'Without a file, with backups: not known.' );
		self::assertSame( array(), AB_MCP_Sync_Media::unsure( '2026/11/alt.jpg', array( 'sizes' => $meta['sizes'] ), '', self::BASE ), 'Every path relative: none.' );
		self::assertSame( array(), AB_MCP_Sync_Media::unsure( '', $meta, '', self::BASE ), 'Without a file and backups: the core deletes none.' );
	}

	public function testThePathRules(): void {
		foreach ( array( '2026/11/a.jpg', 'a.jpg', 'ä ö.jpg' ) as $ok ) {
			self::assertTrue( AB_MCP_Sync_Media::safe_path( $ok ), $ok );
		}
		foreach ( array( '', '/a.jpg', '../a.jpg', 'a/../b.jpg', 'a/./b.jpg', 'a//b.jpg', "a\0b", 'a\\b', "a\x1fb", "a\x7fb", 'C:/a.jpg', 'a/', '..' ) as $bad ) {
			self::assertFalse( AB_MCP_Sync_Media::safe_path( $bad ), json_encode( $bad ) );
		}
	}

	public function testFactsOnlyForRegularFilesUnderTheUploadsWithoutALink(): void {
		$this->dir = sys_get_temp_dir() . '/ab-sync-media-' . getmypid() . '-' . bin2hex( random_bytes( 4 ) );
		mkdir( $this->dir . '/uploads/2026', 0777, true );
		file_put_contents( $this->dir . '/uploads/2026/a.jpg', 'bild' );
		file_put_contents( $this->dir . '/outside.txt', 'geheim' );
		symlink( $this->dir . '/outside.txt', $this->dir . '/uploads/2026/link.jpg' );
		mkdir( $this->dir . '/real' );
		file_put_contents( $this->dir . '/real/b.jpg', 'b' );
		symlink( $this->dir . '/real', $this->dir . '/uploads/linked' );
		mkdir( $this->dir . '/uploads/2026/dir.jpg' );
		symlink( $this->dir . '/nowhere.jpg', $this->dir . '/uploads/2026/dangling.jpg' );
		$list  = array(
			'files'    => array(
				array( 'path' => '2026/a.jpg', 'roles' => array( 'file' ) ),
				array( 'path' => '2026/link.jpg', 'roles' => array( 'thumb' ) ),
				array( 'path' => 'linked/b.jpg', 'roles' => array( 'size:x' ) ),
				array( 'path' => '2026/dir.jpg', 'roles' => array( 'size:y' ) ),
				array( 'path' => '2026/gone.jpg', 'roles' => array( 'size:z' ) ),
				array( 'path' => '2026/dangling.jpg', 'roles' => array( 'size:w' ) ),
			),
			'problems' => array(),
		);
		$facts = AB_MCP_Sync_Media::facts( $list, $this->dir . '/uploads' );
		self::assertSame( array( array( 'path' => '2026/a.jpg', 'roles' => array( 'file' ), 'size' => 4, 'sha256' => hash( 'sha256', 'bild' ) ) ), $facts['files'] );
		self::assertSame( array( 'thumb' => 'link', 'size:x' => 'link', 'size:y' => 'not_file', 'size:z' => 'missing', 'size:w' => 'link' ), array_column( $facts['problems'], 'problem', 'role' ), 'A link that leads nowhere is a link, not a missing file.' );
	}

	public function testAStoredNameWithASchemeReachesNoStreamWrapper(): void {
		stream_wrapper_register( 'reviewprobe', SyncMediaProbeStream::class );
		SyncMediaProbeStream::$asked = 0;
		try {
			$meta = array(
				'file'   => '2026/11/a.jpg',
				'thumb'  => 'reviewprobe://host/thumb',
				'sizes'  => array( 'x' => array( 'file' => 'data:,secret' ) ),
				'source_image' => 'reviewprobe://host/source',
			);
			$backup = array( 'full-1' => array( 'file' => 'reviewprobe://host/secret' ) );
			$out    = AB_MCP_Sync_Media::paths( '2026/11/a.jpg', $meta, $backup, self::BASE );
			$asked  = SyncMediaProbeStream::$asked;
			$by_dir = AB_MCP_Sync_Media::paths( '2026/11/a.jpg', array( 'file' => 'reviewprobe://host/dir/a.jpg' ), array( 'full-1' => array( 'file' => 'b.jpg' ) ), self::BASE );
			$main   = AB_MCP_Sync_Media::paths( 'reviewprobe://host/a.jpg', array(), null, self::BASE );
			$data   = AB_MCP_Sync_Media::paths( 'data:a.jpg', array(), null, self::BASE );
			$in_dir = AB_MCP_Sync_Media::paths( '2026/11/a.jpg', array( 'file' => 'data:x/a.jpg' ), array( 'full-1' => array( 'file' => 'b.jpg' ) ), self::BASE );
			$asked += SyncMediaProbeStream::$asked;
		} finally {
			stream_wrapper_unregister( 'reviewprobe' );
		}
		self::assertSame( 0, $asked, 'No url_stat() before the lock.' );
		self::assertSame( array( 'thumb' => 'unsafe', 'size:x' => 'unsafe', 'source_image' => 'unsafe', 'backup:full-1' => 'unsafe' ), array_column( $out['problems'], 'problem', 'role' ) );
		self::assertSame( array( '2026/11/a.jpg' ), array_column( $out['files'], 'path' ) );
		self::assertSame( array( 'backup:full-1' => 'unsafe' ), array_column( $by_dir['problems'], 'problem', 'role' ) );
		self::assertSame( array( 'file' => 'unsafe' ), array_column( $main['problems'], 'problem', 'role' ) );
		self::assertSame( array( array(), array( 'file' => 'unsafe' ) ), array( $data['files'], array_column( $data['problems'], 'problem', 'role' ) ), 'A scheme without slashes as well.' );
		self::assertSame( array( array( '2026/11/a.jpg' ), array( 'backup:full-1' => 'unsafe' ) ), array( array_column( $in_dir['files'], 'path' ), array_column( $in_dir['problems'], 'problem', 'role' ) ), 'The file of the metadata, whose dirname the backups stand in.' );
	}

	public function testAFileThatCannotBeMeasuredLocksAsUnreadable(): void {
		$this->dir = sys_get_temp_dir() . '/ab-sync-media-' . getmypid() . '-' . bin2hex( random_bytes( 4 ) );
		mkdir( $this->dir . '/uploads/2026', 0777, true );
		file_put_contents( $this->dir . '/uploads/2026/a.jpg', 'bild' );
		file_put_contents( $this->dir . '/uploads/2026/closed.jpg', 'zu' );
		chmod( $this->dir . '/uploads/2026/closed.jpg', 0000 );
		self::assertFalse( is_readable( $this->dir . '/uploads/2026/closed.jpg' ), 'Not readable for this user (not root).' );
		$list  = array(
			'files'    => array(
				array( 'path' => '2026/a.jpg', 'roles' => array( 'file' ) ),
				array( 'path' => '2026/closed.jpg', 'roles' => array( 'thumb' ) ),
			),
			'problems' => array(),
		);
		$facts = AB_MCP_Sync_Media::facts( $list, $this->dir . '/uploads' );
		chmod( $this->dir . '/uploads/2026/closed.jpg', 0644 );
		self::assertSame( array( '2026/a.jpg' ), array_column( $facts['files'], 'path' ), 'No file without its size and hash.' );
		self::assertSame( array( array( 'path' => '2026/closed.jpg', 'role' => 'thumb', 'problem' => 'unreadable' ) ), $facts['problems'] );
		$acc = \AB_MCP_Sync_Canon::acc();
		AB_MCP_Sync_Media::note( $acc, $facts );
		self::assertSame( array( array( '*:unreadable_value', 'file:2026/closed.jpg' ) ), array_map( static fn( $l ) => array( $l['key'], $l['at'] ), $acc['locks'] ) );
	}

	public function testCodeDecidesTheUploadsFolderOnANetworkAndUnderAFilter(): void {
		ab_test_reset();
		$GLOBALS['ab_test_multisite'] = true;
		self::assertSame( array( 'dir' => '', 'problem' => 'by_code', 'cause' => 'multisite' ), AB_MCP_Sync_Media::uploads() );
		$GLOBALS['ab_test_multisite'] = false;
		// On upload_dir what WordPress answers counts (SyncSafeTest); here it answers nothing, so nothing is known.
		foreach ( AB_MCP_Sync_Media::UPLOAD_HOOKS as $hook ) {
			ab_test_reset();
			add_filter( $hook, 'strval' );
			self::assertSame( array( 'dir' => '', 'problem' => 'by_code', 'cause' => 'filter:' . $hook ), AB_MCP_Sync_Media::uploads(), $hook );
		}
		ab_test_reset();
		self::assertContains( 'option_upload_path', AB_MCP_Sync_Media::UPLOAD_HOOKS );
		self::assertContains( 'upload_dir', AB_MCP_Sync_Media::UPLOAD_HOOKS );
	}

	public function testTheUploadsFolderCodeDecidesLocksWithItsCause(): void {
		$acc = \AB_MCP_Sync_Canon::acc();
		AB_MCP_Sync_Media::note(
			$acc,
			array(
				'files'    => array(),
				'problems' => array( array( 'path' => '', 'role' => 'uploads', 'problem' => 'by_code', 'cause' => 'filter:upload_dir' ) ),
			)
		);
		self::assertSame( array( array( 'attachment:uploads_by_code', 'uploads:filter:upload_dir', 'Z8' ) ), array_map( static fn( $l ) => array( $l['key'], $l['at'], $l['stage'] ), $acc['locks'] ) );
	}

	public function testAPathTwoAttachmentsNameIsShared(): void {
		self::assertSame( array( 'a/t.jpg' => array( 3, 7 ) ), AB_MCP_Sync_Media::shared( array( 'a/t.jpg' => array( 7, 3, 7 ), 'a/x.jpg' => array( 3 ) ) ) );
		$acc = \AB_MCP_Sync_Canon::acc();
		AB_MCP_Sync_Media::note_shared( $acc, 3, array( 'files' => array( array( 'path' => 'a/t.jpg' ), array( 'path' => 'a/x.jpg' ) ) ), array( 'a/t.jpg' => array( 3, 7 ), 'a/x.jpg' => array( 3 ) ) );
		self::assertSame( array( 'attachment:shared_path' ), array_column( $acc['locks'], 'key' ) );
		self::assertSame( 'file:a/t.jpg', $acc['locks'][0]['at'] );
	}

	/**
	 * GD-7-13: on a host whose file system does not tell upper from lower
	 * case, 2026/11/Bild.JPG and 2026/11/bild.jpg are one file. named_by()
	 * names an attachment for every path its list names with the letters A
	 * to Z in another case, under its key as asked, each attachment once;
	 * every other byte counts as it is (Ä ä, ı I, ß SS, Möller Müller stay
	 * apart, the limit GRENZEN-MEDIEN.md names). The prefilter keeps such a
	 * name with a collation that tells the cases apart, a Turkish one too
	 * (the stand-in above). The folder still counts, and a path in its own
	 * case is named as before.
	 */
	public function testAnAttachmentNamingAPathInAnotherCaseIsNamedForItEvenUnderABinaryCollation(): void {
		$db = new SyncMediaBinaryWpdb();
		$db->attach( 11, '2026/11/Bild.JPG', array( 'sizes' => array( 'thumbnail' => array( 'file' => 'Bild-150x150.JPG' ) ), 'original_image' => 'BILD.jpg' ) );
		$db->attach( 12, "2026/11/\u{00DC}bersicht.jpg" );
		$db->attach( 13, '2026/11/INFO.PNG' );
		$db->attach( 14, "2026/11/Stra\u{00DF}e.jpg" );
		$db->attach( 15, '2026/10/Bild.jpg' );
		$db->attach( 16, '2026/11/Plan.pdf' );
		$db->attach( 17, "2026/11/\u{0131}\u{015F}\u{0131}k.png" );
		$db->attach( 18, "2026/11/M\u{00F6}ller.jpg" );
		$db->attach( 19, "2026/11/\u{00C4}nderung.pdf" );
		self::assertSame(
			array(
				'2026/11/bild.jpg'             => array( 11 ),
				'2026/11/BILD.JPG'             => array( 11 ),
				"2026/11/\u{00DC}BERSICHT.JPG" => array( 12 ),
				'2026/11/info.png'             => array( 13 ),
				"2026/11/STRA\u{00DF}E.JPG"    => array( 14 ),
				'2026/11/Plan.pdf'             => array( 16 ),
				"2026/11/\u{00C4}nderung.pdf"  => array( 19 ),
			),
			self::named_by_under( $db, array( '2026/11/bild.jpg', '2026/11/BILD.JPG', "2026/11/\u{00DC}BERSICHT.JPG", '2026/11/info.png', "2026/11/STRA\u{00DF}E.JPG", '2026/11/STRASSE.JPG', "2026/11/I\u{015E}IK.png", "2026/11/M\u{00FC}ller.jpg", '2026/11/Plan.pdf', "2026/11/\u{00C4}nderung.pdf", "2026/11/\u{00E4}NDERUNG.PDF" ), 100 ),
			'Each path asked with the attachments that name it, A to Z in any case, once each; Ä ä, ß SS, ı I and Möller Müller stay apart, 2026/10/Bild.jpg lies in another folder.'
		);
	}

	/**
	 * GD-7-13: a short name takes no other file into the prefilter. With the
	 * letters i, k, s and every character beyond ASCII left out, ski.jpg and
	 * ü.jpg matched every JPEG of the site: more candidates than the limit,
	 * null, and a step locked that no other attachment names. Asked whole,
	 * the name finds the one candidate that holds it, in another folder, and
	 * the answer is an empty list.
	 */
	public function testAShortNameTakesNoOtherFileIntoThePrefilter(): void {
		$db = new SyncMediaBinaryWpdb();
		foreach ( array( 'Bild', 'Logo', 'Plan', 'Team', 'Haus' ) as $at => $name ) {
			$db->attach( 21 + $at, '2026/11/' . $name . '.jpg' );
		}
		$db->attach( 26, '2026/10/SKI.jpg' );
		self::assertSame( array(), self::named_by_under( $db, array( '2026/11/ski.jpg', "2026/11/\u{00FC}.jpg" ), 3 ), 'No attachment names these paths, and not more than 3 candidates.' );
	}

	/**
	 * Prüft: the field guards of the inventory (guards_field(); Nachtrag am
	 * Bündelende (1), Steuerung 14.12. 12:43) gives out no name of a folder
	 * a credential holds (AB_MCP_Sync_Env::held(), as for a name of the
	 * inventory, AB_MCP_Sync_Env::path_name()): one such folder with a file
	 * of the server leaves the whole field out, the production site then
	 * locks as without it; without it the field names its folders.
	 * Sonst: the name of a folder with a secret in it would leave the staging
	 * site in the signed manifest (rot: the field with shop/password=geheim/).
	 */
	public function testAFolderWhoseNameACredentialHoldsLeavesTheFieldGuardsOutWhole(): void {
		ab_test_reset();
		if ( ! defined( 'WP_CONTENT_DIR' ) ) {
			define( 'WP_CONTENT_DIR', sys_get_temp_dir() . '/ab-mcp-test-content-' . getmypid() );
		}
		$root = WP_CONTENT_DIR . '/uploads';
		self::assertDirectoryDoesNotExist( $root );
		$this->dir = is_dir( WP_CONTENT_DIR ) ? $root : WP_CONTENT_DIR;
		mkdir( $root . '/shop/password=geheim', 0777, true );
		file_put_contents( $root . '/shop/.htaccess', "deny from all\n" );
		$before = $GLOBALS['wpdb'] ?? null;
		try {
			$GLOBALS['wpdb'] = new SyncMediaBinaryWpdb();
			$plain           = AB_MCP_Sync_Media::guards_field();
			file_put_contents( $root . '/shop/password=geheim/index.php', "<?php\n" );
			$held = AB_MCP_Sync_Media::guards_field();
		} finally {
			$GLOBALS['wpdb'] = $before;
		}
		self::assertSame( array( array( 'shop/', '.htaccess', hash( 'sha256', "deny from all\n" ) ) ), $plain, 'Without it: the folder named.' );
		self::assertNull( $held, 'A folder a credential holds: the field left out (rot: ' . json_encode( $held ) . ').' );
	}

	/**
	 * Prüft: the environment of a staging site whose line of the uploads
	 * carries no form of the capture of the guards (a version before limit
	 * 12, which named no guard outside the year folders), with an inventory
	 * without the field guards, locks every folder other than a year folder
	 * for the media path; with the form, or with the field, such a folder
	 * stays open where nothing guards it on staging; a year folder stays
	 * open in each case. The line of the uploads reads with the form and
	 * without it (shaped()).
	 * Sonst: the empty list of an older staging site counts as whole, and the
	 * download of a shop lands open here (Codex at the end of the Free
	 * bundle, HOCH; rot: the shop folder open without form and field).
	 */
	public function testAnOlderStagingWithoutTheFormOfItsGuardsAndWithoutTheFieldLocksTheFoldersOtherThanTheYearFolders(): void {
		$files = array( 'attached' => 0, 'bytes' => 0, 'complete' => true, 'env' => 'files', 'files' => 0, 'ref' => 'uploads', 'skipped' => 0, 'why' => null );
		$whole = array( 'complete' => true, 'count' => 0, 'env' => 'tables', 'ref' => 'tables' );
		$form  = $files + array( 'guards' => 1 );
		$of    = static function ( array $line, ?array $field ) use ( $whole, $form ): ?array {
			$env = AB_MCP_Sync_Env::compare( array( $line, $whole ), array( $form, $whole ) );
			return AB_MCP_Sync_Media::guarded_of( $env['guarded'], $field, $env['guards_known'] ?? true );
		};
		$shop = 'woocommerce_uploads/2026/12/a.zip';
		self::assertTrue( AB_MCP_Sync_Env::guards_path( $shop, $of( $files, null ) ), 'Older staging, no field: the shop folder locks.' );
		self::assertFalse( AB_MCP_Sync_Env::guards_path( '2026/12/a.jpg', $of( $files, null ) ), 'A year folder stays open.' );
		self::assertFalse( AB_MCP_Sync_Env::guards_path( $shop, $of( $form, null ) ), 'With the form: open where nothing guards it.' );
		self::assertFalse( AB_MCP_Sync_Env::guards_path( $shop, $of( $files, array() ) ), 'With the field: open where nothing guards it.' );
		self::assertTrue( AB_MCP_Sync_Env::shaped( $files ) && AB_MCP_Sync_Env::shaped( $form ), 'Both lines read.' );
		self::assertFalse( AB_MCP_Sync_Env::shaped( array( 'guards' => -1 ) + $files ), 'A form that is no count does not.' );
	}

	/**
	 * Prüft: the search of the names of old sizes in the rows goes in parts
	 * of ROWS_PART names, one query per table each, the time read before
	 * and after each query: where it is over, the names of the part it is
	 * in and of the parts after it count as named (they stay), the names of
	 * the parts searched whole as they were found.
	 * Sonst: on MariaDB, which reads the hint of the time as a comment, one
	 * query for every name runs for minutes, and the preview and the
	 * confirmation of a takeover hang (Prüfstelle 2 at the end of the Free
	 * bundle, 1; rot: one query of 45 names, none named).
	 */
	public function testTheSearchOfTheOldSizesGoesInPartsAndWhatItsTimeDoesNotReachStays(): void {
		$db     = new class() {
			public $posts         = 'wp_posts';
			public $postmeta      = 'wp_postmeta';
			public $options       = 'wp_options';
			public $term_taxonomy = 'wp_term_taxonomy';
			public $termmeta      = 'wp_termmeta';
			public $last_error    = '';
			/** @var int[] The names of each query. */
			public $asked = array();
			public function esc_like( $text ) {
				return (string) $text;
			}
			public function prepare( $query, $args ) {
				return (string) $query;
			}
			public $prefix = 'wp_';
			public function get_results( $query, $output ) {
				return array_map( static fn( $t ) => array( 't' => $t, 'c' => 'text' ), array( 'wp_posts', 'wp_postmeta', 'wp_options', 'wp_term_taxonomy', 'wp_termmeta' ) );
			}
			public function get_row( $query, $output ) {
				$names         = substr_count( (string) $query, ' AS h' );
				$this->asked[] = $names;
				SyncMediaPathsTest::$at += 1.0;
				return array_fill( 0, $names, '0' );
			}
		};
		$paths  = array();
		for ( $i = 1; $i <= 45; ++$i ) {
			$paths[] = sprintf( '2026/12/bild-%02d-300x200.jpg', $i );
		}
		if ( ! defined( 'ARRAY_N' ) ) {
			define( 'ARRAY_N', 'ARRAY_N' );
		}
		$before               = $GLOBALS['wpdb'] ?? null;
		self::$at             = 0.0;
		AB_MCP_Sync_Media::$clock = static fn(): float => self::$at;
		try {
			$GLOBALS['wpdb'] = $db;
			$named           = AB_MCP_Sync_Media::named_in_rows( $paths, array(), 6 );
		} finally {
			$GLOBALS['wpdb']          = $before;
			AB_MCP_Sync_Media::$clock = null;
		}
		self::assertSame( array( 20, 20, 20, 20, 20, 20 ), $db->asked, 'Parts of 20 names, one query per table (five); the time is over after the sixth.' );
		self::assertSame( array_slice( $paths, 20 ), $named, 'The names of the first part not named; those of the second and third stay.' );
	}

	/** @var float The clock of named_in_rows() in testTheSearchOfTheOldSizesGoesInPartsAndWhatItsTimeDoesNotReachStays(). */
	public static $at = 0.0;

	/**
	 * named_in_rows() against a stand-in of $wpdb that records each query
	 * and its arguments; with quote_identifier() where $ids (WordPress 6.2).
	 *
	 * @param bool $ids Whether the stand-in knows %i.
	 * @return object The stand-in after the search (schema, asked).
	 */
	private static function searched( bool $ids ): object {
		$plain = new class() {
			public $posts      = 'wp_posts';
			public $postmeta   = 'wp_postmeta';
			public $options    = 'wp_options';
			public $prefix     = 'wp_';
			public $last_error = '';
			public $schema     = '';
			public $asked      = array();
			public function esc_like( $text ) {
				return (string) $text;
			}
			public function prepare( $query, $args ) {
				$this->asked[] = array( (string) $query, $args );
				return (string) $query;
			}
			public function get_results( $query, $output ) {
				$this->schema = (string) $this->asked[ count( $this->asked ) - 1 ][0];
				return array_map( static fn( $t ) => array( 't' => $t, 'c' => 'feld%sname' ), array( 'wp_posts', 'wp_postmeta', 'wp_options' ) );
			}
			public function get_row( $query, $output ) {
				return array( '0' );
			}
		};
		$db     = $ids ? new class( $plain ) {
			public function __construct( private object $inner ) {}
			public function __get( $name ) {
				return $this->inner->$name;
			}
			public function quote_identifier( $name ) {
				return '`' . $name . '`';
			}
			public function __call( $name, $args ) {
				return $this->inner->$name( ...$args );
			}
		} : $plain;
		if ( ! defined( 'ARRAY_N' ) ) {
			define( 'ARRAY_N', 'ARRAY_N' );
		}
		$before = $GLOBALS['wpdb'] ?? null;
		try {
			$GLOBALS['wpdb'] = $db;
			self::assertSame( array(), AB_MCP_Sync_Media::named_in_rows( array( '2026/12/bild-300x200.jpg' ), array(), 6 ) );
		} finally {
			$GLOBALS['wpdb'] = $before;
		}
		return $plain;
	}

	/**
	 * Prüft: the search of the old sizes reads the columns of type json
	 * (MySQL) beside char, varchar and text (Codex on the tables of free#179).
	 * Sonst: an old size a plugin names only in a column of json is moved
	 * into the backup while it is still shown.
	 */
	public function testTheSearchOfTheOldSizesReadsColumnsOfJson(): void {
		self::assertStringContainsString( "'longtext', 'json' )", self::searched( false )->schema );
	}

	/**
	 * Prüft: where WordPress knows %i, every table and column of the search
	 * goes to prepare() as an identifier, none in the query itself; without
	 * it in backticks as before.
	 * Sonst: a name with %s in it is read by prepare() as a placeholder and
	 * the query of its table fails or searches something else.
	 */
	public function testTablesAndColumnsOfTheSearchGoToPrepareAsIdentifiers(): void {
		$asked = array_slice( self::searched( true )->asked, 1 );
		self::assertCount( 3, $asked, 'One query per table.' );
		self::assertSame( array( 'MAX( %i LIKE %s ) AS h0 FROM %i WHERE 1 = 1', array( 'feld%sname', '%bild-300x200.jpg%', 'wp_posts' ) ), array( substr( $asked[0][0], strpos( $asked[0][0], 'MAX(' ) ), $asked[0][1] ), 'The column and the table as %i, each with its argument.' );
		self::assertStringNotContainsString( '`', implode( "\n", array_column( $asked, 0 ) ), 'No name in backticks.' );
		$plain = array_slice( self::searched( false )->asked, 1 );
		self::assertSame( array( 'MAX( `feld%sname` LIKE %s ) AS h0 FROM `wp_posts` WHERE 1 = 1', array( '%bild-300x200.jpg%' ) ), array( substr( $plain[0][0], strpos( $plain[0][0], 'MAX(' ) ), $plain[0][1] ), 'Without %i: in backticks as before.' );
	}

	/**
	 * named_by() against the stand-in, the uploads under WP_CONTENT_DIR.
	 *
	 * @param string[] $paths Paths.
	 * @return array<string,int[]>|null
	 */
	private static function named_by_under( SyncMediaBinaryWpdb $db, array $paths, int $max ): ?array {
		ab_test_reset();
		if ( ! defined( 'WP_CONTENT_DIR' ) ) {
			define( 'WP_CONTENT_DIR', sys_get_temp_dir() . '/ab-mcp-test-content-' . getmypid() );
		}
		$before = $GLOBALS['wpdb'] ?? null;
		try {
			$GLOBALS['wpdb'] = $db;
			return AB_MCP_Sync_Media::named_by( $paths, 0, $max );
		} finally {
			$GLOBALS['wpdb'] = $before;
		}
	}
}
