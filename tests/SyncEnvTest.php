<?php
/**
 * The environment of the report as far as a test without WordPress shows it
 * (AB_MCP_Sync_Env; Z8 decision 14, «Lesende Bestandsaufnahme der übrigen
 * Arten»; branch 7):
 *
 * - the walk of a root of files: depth first in one order, counted and
 *   summed, a link not followed, the attached paths apart, the top level a
 *   root leaves out, a folder that cannot be read, and the same counts over
 *   parts as in one go;
 * - the WordPress block of the .htaccess, the schema of a table without
 *   AUTO_INCREMENT and the prefix of the names of tables and constraints
 *   (never of a column, an index or a text), the value of a constant (a
 *   text that is not plain by its SHA-256 only), and no constant that holds
 *   a secret (NEVER, a name the redactor or ab_mcp_redact_keys redacts,
 *   also where the staging site shows it);
 * - the structure of a line of a package (each kind, each field, each type,
 *   the lists of refs);
 * - the comparison: only a must-use plugin, a drop-in and group U equal or
 *   differ by what was read; what is counted or summed is counted, contents
 *   not compared, with its stage, never equal; one side only, not compared
 *   with why; each lock with its reason and stage; group U and the drop-ins
 *   changed at the host; no hash in an entry.
 *
 * What WordPress gives (plugins, themes, tables, the report over two sites):
 * tests/integration/SyncEnvTest.php.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Redactor;
use AB_MCP_Sync_Env;
use PHPUnit\Framework\TestCase;
use RuntimeException;

require_once __DIR__ . '/site-info-stubs.php';
require_once __DIR__ . '/sync-stubs.php';
require_once __DIR__ . '/../includes/sync/class-sync-env.php';
require_once __DIR__ . '/../includes/sync/class-sync-decision.php';
require_once __DIR__ . '/../includes/class-preview-protection.php';
require_once __DIR__ . '/integration/support/class-test-abort.php';
require_once __DIR__ . '/integration/support/class-test-seam.php';

final class SyncEnvTest extends TestCase {

	/** @var string A folder of this test. */
	private $dir = '';

	protected function setUp(): void {
		ab_test_reset();
		$this->dir = sys_get_temp_dir() . '/ab-env-' . bin2hex( random_bytes( 6 ) );
		mkdir( $this->dir );
	}

	protected function tearDown(): void {
		\AB_MCP_Test_Seam::restore_all();
		if ( class_exists( 'AB_MCP_Sync_Push', false ) ) {
			\AB_MCP_Sync_Push::admit_code( null );
		}
		AB_MCP_Sync_Env::$clock = null;
		unset( $GLOBALS['ab_test_filters']['ab_mcp_redact_keys'] );
		if ( '' !== $this->dir && is_dir( $this->dir ) ) {
			self::remove( $this->dir );
		}
	}

	private static function remove( string $path ): void {
		if ( 0 !== strpos( $path, sys_get_temp_dir() . '/ab-env-' ) ) {
			throw new RuntimeException( "Will not remove $path." );
		}
		if ( is_link( $path ) || is_file( $path ) ) {
			unlink( $path );
			return;
		}
		chmod( $path, 0755 );
		foreach ( array_diff( (array) scandir( $path ), array( '.', '..' ) ) as $entry ) {
			self::remove( $path . '/' . $entry );
		}
		rmdir( $path );
	}

	private function file( string $rel, string $bytes ): void {
		$path = $this->dir . '/' . $rel;
		if ( ! is_dir( dirname( $path ) ) ) {
			mkdir( dirname( $path ), 0755, true );
		}
		file_put_contents( $path, $bytes );
	}

	private static function acc(): array {
		return array(
			'after'    => null,
			'attached' => 0,
			'bytes'    => 0,
			'files'    => 0,
			'skipped'  => 0,
		);
	}

	private static function none(): callable {
		return static fn() => false;
	}

	/* ------------------------------------------------------------ walk */

	public function testTheOrderOfTheWalkIsDepthFirstByStrcmpOfEachPart(): void {
		self::assertSame( -1, AB_MCP_Sync_Env::order( 'a/x', 'a-b' ), 'All of a before a-b: the parts, not the text («/» sorts after «-»).' );
		self::assertSame( 1, AB_MCP_Sync_Env::order( 'a-b', 'a/x' ) );
		self::assertSame( -1, AB_MCP_Sync_Env::order( 'a', 'a/x' ), 'A folder before what is in it.' );
		self::assertSame( 1, AB_MCP_Sync_Env::order( 'a/x', 'a' ) );
		self::assertSame( 0, AB_MCP_Sync_Env::order( 'a/b/c', 'a/b/c' ) );
		self::assertSame( -1, AB_MCP_Sync_Env::order( 'B', 'a' ), 'strcmp: upper case first.' );
		self::assertSame( -1, AB_MCP_Sync_Env::order( 'a/b/c', 'a/c' ) );
		self::assertSame( 1, AB_MCP_Sync_Env::order( 'b', 'a/z/z' ) );
	}

	public function testAWalkCountsAndSumsTheFilesOfARoot(): void {
		$this->file( 'a.txt', 'abc' );
		$this->file( 'sub/b.txt', 'hello' );
		$this->file( 'sub/deep/c.txt', '' );
		$acc = self::acc();
		self::assertSame( 'done', AB_MCP_Sync_Env::walk( $this->dir, null, $acc, PHP_INT_MAX, self::none() ) );
		self::assertSame( array( 3, 8, 0, 0 ), array( $acc['files'], $acc['bytes'], $acc['skipped'], $acc['attached'] ) );
		self::assertSame( 'sub', $acc['after'], 'The last path it counted to its end: the folder sub with all in it.' );
	}

	public function testAWalkFollowsNoLinkAndCountsItAsSkipped(): void {
		$this->file( 'a.txt', 'abc' );
		$this->file( 'outside/big.txt', str_repeat( 'x', 100 ) );
		mkdir( $this->dir . '/root' );
		symlink( $this->dir . '/outside', $this->dir . '/root/linked-dir' );
		symlink( $this->dir . '/a.txt', $this->dir . '/root/linked-file' );
		file_put_contents( $this->dir . '/root/own.txt', 'own' );
		$acc = self::acc();
		self::assertSame( 'done', AB_MCP_Sync_Env::walk( $this->dir . '/root', null, $acc, PHP_INT_MAX, self::none() ) );
		self::assertSame( array( 1, 3, 2 ), array( $acc['files'], $acc['bytes'], $acc['skipped'] ), 'A link to a folder or a file is neither followed nor summed.' );
	}

	public function testAWalkCountsTheAttachedPathsApart(): void {
		$this->file( '2026/10/photo.jpg', 'jpeg' );
		$this->file( '2026/10/photo-150x150.jpg', 'th' );
		$this->file( '2026/10/loose.pdf', 'pdf!' );
		$acc   = self::acc();
		$known = array(
			'2026/10/photo.jpg'         => true,
			'2026/10/photo-150x150.jpg' => true,
		);
		self::assertSame( 'done', AB_MCP_Sync_Env::walk( $this->dir, null, $acc, PHP_INT_MAX, self::none(), $known ) );
		self::assertSame( array( 1, 4, 2 ), array( $acc['files'], $acc['bytes'], $acc['attached'] ), 'Outside the file lists of attachments: the loose file only.' );
	}

	public function testAWalkLeavesOutWhatTheRootSkipsAtItsTopLevelOnly(): void {
		$this->file( 'fonts/a.woff2', 'font' );
		$this->file( 'keep/fonts/b.txt', 'kept' );
		$acc  = self::acc();
		$skip = static fn( string $dir, string $name ): bool => 'fonts' === $name;
		self::assertSame( 'done', AB_MCP_Sync_Env::walk( $this->dir, null, $acc, PHP_INT_MAX, $skip ) );
		self::assertSame( array( 1, 4 ), array( $acc['files'], $acc['bytes'] ), 'A folder fonts deeper down is counted.' );
	}

	public function testAWalkOverAFolderThatCannotBeReadIsUnreadable(): void {
		if ( 0 === posix_geteuid() ) {
			self::markTestSkipped( 'root reads every folder.' );
		}
		$this->file( 'open/a.txt', 'a' );
		$this->file( 'shut/b.txt', 'b' );
		chmod( $this->dir . '/shut', 0000 );
		$acc = self::acc();
		self::assertSame( 'unreadable', AB_MCP_Sync_Env::walk( $this->dir, null, $acc, PHP_INT_MAX, self::none() ) );
		$acc = self::acc();
		self::assertSame( 'unreadable', AB_MCP_Sync_Env::walk( $this->dir . '/missing', null, $acc, PHP_INT_MAX, self::none() ), 'A root that is not there to be read either.' );
	}

	public function testAWalkStoppedByTheClockGoesOnAfterTheLastPathWithTheSameCounts(): void {
		$expected_bytes = 0;
		foreach ( array( 'a', 'a-b', 'b', 'c/d', 'c/e/f', 'z' ) as $folder ) {
			for ( $i = 0; $i < 30; $i++ ) {
				$bytes = str_repeat( 'x', $i );
				$this->file( $folder . '/f' . sprintf( '%02d', $i ) . '.txt', $bytes );
				$expected_bytes += $i;
			}
		}
		$whole = self::acc();
		self::assertSame( 'done', AB_MCP_Sync_Env::walk( $this->dir, null, $whole, PHP_INT_MAX, self::none() ) );
		self::assertSame( array( 180, $expected_bytes ), array( $whole['files'], $whole['bytes'] ) );

		// Each look at the clock is a second later; a part has two.
		$now                    = 0;
		AB_MCP_Sync_Env::$clock = static function () use ( &$now ) {
			return (float) ++$now;
		};
		$acc   = self::acc();
		$parts = 0;
		$seen  = array();
		do {
			$deadline = $now + 2;
			$walked   = AB_MCP_Sync_Env::walk( $this->dir, $acc['after'], $acc, $deadline, self::none() );
			$seen[]   = $acc['after'];
			++$parts;
		} while ( 'stopped' === $walked && $parts < 100 );
		self::assertSame( 'done', $walked );
		self::assertGreaterThan( 1, $parts, 'Stopped by the clock at least once.' );
		self::assertSame( array( $whole['files'], $whole['bytes'], $whole['after'] ), array( $acc['files'], $acc['bytes'], $acc['after'] ), 'Over parts, each file counted once.' );
		self::assertSame( count( $seen ), count( array_unique( $seen ) ), 'Every part moved on.' );
	}

	public function testAWalkOverFoldersWithoutAFileMovesOnInEveryPart(): void {
		for ( $i = 0; $i < 200; $i++ ) {
			mkdir( $this->dir . sprintf( '/d%03d', $i ) );
		}
		$deep = $this->dir . '/e';
		for ( $i = 0; $i < 100; $i++ ) {
			$deep .= '/x';
		}
		mkdir( $deep, 0755, true );
		file_put_contents( $deep . '/f.txt', 'f' );
		// The clock always past the end of the part.
		AB_MCP_Sync_Env::$clock = static fn(): float => 10.0;
		$acc   = self::acc();
		$parts = 0;
		do {
			$walked = AB_MCP_Sync_Env::walk( $this->dir, $acc['after'], $acc, 1.0, self::none() );
			++$parts;
		} while ( 'stopped' === $walked && $parts < 50 );
		self::assertSame( 'done', $walked );
		self::assertGreaterThan( 2, $parts, 'A folder counted to its end is where the next part goes on.' );
		self::assertSame( array( 1, 1 ), array( $acc['files'], $acc['bytes'] ) );
	}

	public function testAWalkOverOneLargeFolderMovesOnInEveryPart(): void {
		for ( $i = 0; $i < 200; $i++ ) {
			$this->file( sprintf( 'big/f%03d.txt', $i ), 'x' );
		}
		AB_MCP_Sync_Env::$clock = static fn(): float => 10.0;
		$acc   = self::acc();
		$parts = 0;
		do {
			$walked = AB_MCP_Sync_Env::walk( $this->dir, $acc['after'], $acc, 1.0, self::none() );
			++$parts;
		} while ( 'stopped' === $walked && $parts < 50 );
		self::assertSame( 'done', $walked );
		self::assertGreaterThan( 2, $parts, 'The last file counted is where the next part goes on, also within one folder.' );
		self::assertSame( array( 200, 200 ), array( $acc['files'], $acc['bytes'] ) );
	}

	/* ----------------------------------------------------------- the host */

	public function testTheWordPressBlockOfTheHtaccessIsTheLinesBetweenItsMarkers(): void {
		$text = "# BEGIN Other\nRewriteRule x\n# END Other\n# BEGIN WordPress\r\nRewriteEngine On\r\nRewriteBase /\r\n# END WordPress\nafter\n";
		self::assertSame( "RewriteEngine On\nRewriteBase /", AB_MCP_Sync_Env::block( $text ), 'Without the ends of the lines, without the markers and what is around.' );
		self::assertNull( AB_MCP_Sync_Env::block( "RewriteEngine On\n" ), 'No block.' );
		self::assertNull( AB_MCP_Sync_Env::block( "# BEGIN WordPress\nRewriteEngine On\n" ), 'A block without its end is none.' );
		self::assertSame( '', AB_MCP_Sync_Env::block( "# BEGIN WordPress\n# END WordPress\n" ), 'An empty block is one.' );
		self::assertSame( 'a', AB_MCP_Sync_Env::block( "# END WordPress\n# BEGIN WordPress\na\n# END WordPress\n" ), 'An end before the beginning ends nothing.' );
		self::assertSame( 'a', AB_MCP_Sync_Env::block( "# BEGIN WordPress\na\n# END WordPress\n# BEGIN WordPress\nb\n# END WordPress\n" ), 'The first block.' );
	}

	public function testTheSchemaOfATableIsHashedWithoutItsPrefixAndAutoIncrement(): void {
		$a = "CREATE TABLE `wpa_log` (\n  `id` bigint(20) NOT NULL AUTO_INCREMENT,\n  PRIMARY KEY (`id`),\n  CONSTRAINT `wpa_log_fk` FOREIGN KEY (`id`) REFERENCES `wpa_posts` (`ID`)\n) ENGINE=InnoDB AUTO_INCREMENT=42 DEFAULT CHARSET=utf8mb4";
		$b = "CREATE TABLE `wpb_log` (\n  `id` bigint(20) NOT NULL AUTO_INCREMENT,\n  PRIMARY KEY (`id`),\n  CONSTRAINT `wpb_log_fk` FOREIGN KEY (`id`) REFERENCES `wpb_posts` (`ID`)\n) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4";
		self::assertSame( AB_MCP_Sync_Env::schema( $a, 'wpa_' ), AB_MCP_Sync_Env::schema( $b, 'wpb_' ), 'The same schema under two prefixes and counters.' );
		self::assertNotSame( AB_MCP_Sync_Env::schema( $a, 'wpa_' ), AB_MCP_Sync_Env::schema( str_replace( 'bigint(20)', 'int(11)', $b ), 'wpb_' ), 'Another column type is another schema.' );
		self::assertNotSame( AB_MCP_Sync_Env::schema( $a, 'wpa_' ), AB_MCP_Sync_Env::schema( $a, 'wpb_' ), 'Only the prefix of the site is taken out.' );
		self::assertMatchesRegularExpression( '/^[0-9a-f]{64}\z/', AB_MCP_Sync_Env::schema( $a, 'wpa_' ) );
	}

	public function testOnlyTheNamesOfTablesLoseThePrefixNeverAColumnOrAnIndex(): void {
		// A column of another name under another prefix: another schema
		// (GitHub-Codex, PR #136, P2: the prefix was taken out of every name).
		$staging = "CREATE TABLE `wp_events` (\n  `wp_id` bigint(20) NOT NULL,\n  KEY `wp_id` (`wp_id`)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
		$live    = "CREATE TABLE `live_events` (\n  `id` bigint(20) NOT NULL,\n  KEY `id` (`id`)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
		self::assertNotSame( AB_MCP_Sync_Env::schema( $staging, 'wp_' ), AB_MCP_Sync_Env::schema( $live, 'live_' ), 'A column wp_id is no column id, whatever the prefix.' );
		$same = "CREATE TABLE `live_events` (\n  `wp_id` bigint(20) NOT NULL,\n  KEY `wp_id` (`wp_id`)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
		self::assertSame( AB_MCP_Sync_Env::schema( $staging, 'wp_' ), AB_MCP_Sync_Env::schema( $same, 'live_' ), 'The same column and index under two prefixes: the same schema.' );
		// A foreign key: the table it references loses the prefix, the
		// columns after it do not.
		$fk = static fn( string $p, string $col ): string => "CREATE TABLE `{$p}log` (\n  `wp_id` bigint(20) NOT NULL,\n  KEY `wp_id` (`wp_id`),\n  CONSTRAINT `{$p}log_ibfk_1` FOREIGN KEY (`wp_id`) REFERENCES `{$p}events` (`$col`) ON DELETE CASCADE\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
		self::assertSame( AB_MCP_Sync_Env::schema( $fk( 'wp_', 'wp_id' ), 'wp_' ), AB_MCP_Sync_Env::schema( $fk( 'live_', 'wp_id' ), 'live_' ), 'A table of a plugin with a foreign key on another one: the same schema under two prefixes.' );
		self::assertNotSame( AB_MCP_Sync_Env::schema( $fk( 'wp_', 'wp_id' ), 'wp_' ), AB_MCP_Sync_Env::schema( $fk( 'live_', 'id' ), 'live_' ), 'The column a foreign key references keeps its name.' );
		// A text is no name: what a comment says stays as it is.
		$comment = static fn( string $p ): string => "CREATE TABLE `{$p}notes` (\n  `id` bigint(20) NOT NULL COMMENT 'REFERENCES `wp_events`'\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
		self::assertSame( AB_MCP_Sync_Env::schema( $comment( 'wp_' ), 'wp_' ), AB_MCP_Sync_Env::schema( $comment( 'live_' ), 'live_' ), 'The same comment on both sides: the same schema.' );
		// As MariaDB writes a comment: a quote doubled, a backslash escaped.
		$escaped = static fn( string $p ): string => "CREATE TABLE `{$p}notes` (\n  `id` int(11) DEFAULT NULL COMMENT 'it''s a \\\\ back REFERENCES `wp_events`'\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
		self::assertSame( AB_MCP_Sync_Env::schema( $escaped( 'wp_' ), 'wp_' ), AB_MCP_Sync_Env::schema( $escaped( 'live_' ), 'live_' ), 'A comment with a doubled quote and a backslash: the same schema.' );
	}

	public function testTheValueOfAConstantIsShownPlainOrByItsHashOnly(): void {
		self::assertTrue( AB_MCP_Sync_Env::constant_value( true ) );
		self::assertSame( 0, AB_MCP_Sync_Env::constant_value( 0 ) );
		self::assertNull( AB_MCP_Sync_Env::constant_value( null ) );
		self::assertSame( '256M', AB_MCP_Sync_Env::constant_value( '256M' ) );
		self::assertSame( 'utf8mb4_unicode_ci', AB_MCP_Sync_Env::constant_value( 'utf8mb4_unicode_ci' ) );
		self::assertSame( '', AB_MCP_Sync_Env::constant_value( '' ) );
		self::assertSame( '1.5', AB_MCP_Sync_Env::constant_value( 1.5 ), 'A float as its text: no float in a line.' );
		self::assertSame( 'sha256:' . hash( 'sha256', '/var/log/wp/debug.log' ), AB_MCP_Sync_Env::constant_value( '/var/log/wp/debug.log' ), 'A path by its SHA-256 only.' );
		self::assertSame( 'sha256:' . hash( 'sha256', str_repeat( 'a', 65 ) ), AB_MCP_Sync_Env::constant_value( str_repeat( 'a', 65 ) ), 'A text longer than 64 characters by its SHA-256 only.' );
		self::assertStringStartsWith( 'sha256:', (string) AB_MCP_Sync_Env::constant_value( array( 'a' => 1 ) ), 'Any other value by its SHA-256 only.' );
	}

	public function testNoConstantThatHoldsASecretIsShown(): void {
		self::assertSame( array(), array_intersect( AB_MCP_Sync_Env::CONSTANTS, AB_MCP_Sync_Env::NEVER ), 'None of the secrets in the list.' );
		foreach ( AB_MCP_Sync_Env::CONSTANTS as $name ) {
			self::assertTrue( AB_MCP_Sync_Env::shown( $name, array() ), $name . ' is no name of a credential.' );
			self::assertFalse( AB_MCP_Redactor::redacts_key( $name ), $name );
		}
		foreach ( AB_MCP_Sync_Env::NEVER as $name ) {
			self::assertFalse( AB_MCP_Sync_Env::shown( $name, array() ), $name . ' is never shown, also where a list would name it.' );
			self::assertFalse( AB_MCP_Sync_Env::shown( strtolower( $name ), array() ), $name . ' in any case.' );
		}
		self::assertFalse( AB_MCP_Sync_Env::shown( 'MY_API_KEY', array() ), 'A name the redactor redacts.' );
		self::assertFalse( AB_MCP_Sync_Env::shown( 'WP_DEBUG', array( 'wp_debug' ) ), 'A name of the rules of this site.' );
		self::assertContains( 'DB_CHARSET', AB_MCP_Sync_Env::CONSTANTS );
		foreach ( array( 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'DB_HOST', 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' ) as $secret ) {
			self::assertContains( $secret, AB_MCP_Sync_Env::NEVER, $secret );
		}
	}

	public function testTheConstantsShownLeaveOutWhatTheRulesOfThisSiteRedact(): void {
		$all = AB_MCP_Sync_Env::constants();
		self::assertSame( AB_MCP_Sync_Env::CONSTANTS, array_keys( $all ), 'Every constant of the list, in its order.' );
		foreach ( $all as $name => $shown ) {
			self::assertSame( array( 'defined', 'value' ), array_keys( $shown ), $name );
			self::assertSame( defined( $name ), $shown['defined'], $name );
			if ( ! $shown['defined'] ) {
				self::assertNull( $shown['value'], $name . ': no value where it is not defined.' );
			}
		}
		add_filter( 'ab_mcp_redact_keys', static fn( array $keys ): array => array_merge( $keys, array( 'WP_MEMORY_LIMIT' ) ) );
		$less = AB_MCP_Sync_Env::constants();
		self::assertArrayNotHasKey( 'WP_MEMORY_LIMIT', $less, 'ab_mcp_redact_keys: never read.' );
		self::assertCount( count( $all ) - 1, $less );
	}

	/* ---------------------------------------------------------- lines */

	/**
	 * The line of a unit as read() writes it: a folder read whole (a plugin
	 * with its main file running), changed by $over.
	 */
	private static function unit( string $env, string $ref, array $over = array() ): array {
		$line = array(
			'active'   => null,
			'bytes'    => 10,
			'complete' => true,
			'env'      => $env,
			'files'    => 2,
			'form'     => 'folder',
			'hash'     => str_repeat( 'a', 64 ),
			'lock'     => null,
			'mains'    => null,
			'mtime'    => null,
			'own'      => false,
			'ref'      => $ref,
			'sha256'   => null,
			'version'  => null,
			'cause'    => null,
		);
		if ( 'plugin' === $env ) {
			$line['mains']   = array( 'main.php' );
			$line['active']  = array( 'main.php' );
			$line['version'] = '2.0';
		}
		$line = array_replace( $line, $over );
		ksort( $line );
		return $line;
	}

	/** The line of a unit of one file. */
	private static function file_unit( string $env, string $ref, string $sha = 'b', array $over = array() ): array {
		return self::unit( $env, $ref, array( 'form' => 'file', 'files' => 1, 'bytes' => 3, 'hash' => str_repeat( $sha, 64 ), 'sha256' => str_repeat( 'f', 64 ), 'mtime' => 1700000000 ) + $over );
	}

	/** A line of each kind, as read() writes it. */
	private static function lines(): array {
		return array(
			'page'         => array( 'env' => 'page', 'files' => 'ab-files/1', 'last' => true, 'ref' => 'page', 'seq' => 1, 'walk' => str_repeat( 'a1', 16 ) ),
			'core'         => array( 'env' => 'core', 'ref' => 'wordpress', 'value' => '7.1.3' ),
			'core_files'   => array( 'cause' => null, 'checked' => 3338, 'complete' => true, 'differs' => 0, 'env' => 'core_files', 'missing' => 0, 'ref' => 'files' ),
			'plugin'       => self::unit( 'plugin', 'akismet' ),
			'theme'        => self::unit( 'theme', 'twentytwentyfive', array( 'version' => '1.2' ) ),
			'mu_plugin'    => self::file_unit( 'mu_plugin', 'loader.php' ),
			'language'     => self::file_unit( 'language', 'plugins/akismet-de_CH.mo' ),
			'font'         => self::file_unit( 'font', 'inter/inter.woff2' ),
			'upload'       => self::file_unit( 'upload', '2026/11/list.pdf' ),
			'entries'      => array( 'entries' => array( array( 'a.php', 3, str_repeat( 'c', 64 ), 1700000000 ) ), 'env' => 'entries', 'ref' => 'plugin:akismet#1', 'seq' => 1, 'unit' => 'plugin:akismet' ),
			'theme_choice' => array( 'env' => 'theme_choice', 'ref' => 'theme_choice', 'stylesheet' => 'child', 'template' => 'parent' ),
			'dropin'       => array( 'bytes' => null, 'env' => 'dropin', 'ref' => 'object-cache.php', 'sha256' => null ),
			'host'         => array( 'defined' => true, 'env' => 'host', 'ref' => 'php', 'value' => '8.3.1' ),
			'constant'     => array( 'defined' => false, 'env' => 'host', 'ref' => 'constant:WP_DEBUG', 'value' => null ),
			'table'        => array( 'env' => 'table', 'ref' => 'gf_form', 'rows' => 3, 'schema' => str_repeat( 'c', 64 ) ),
			'tables'       => array( 'complete' => true, 'count' => 1, 'env' => 'tables', 'ref' => 'tables' ),
			'files'        => array( 'attached' => 2, 'bytes' => 10, 'complete' => true, 'env' => 'files', 'files' => 1, 'ref' => 'uploads', 'skipped' => 0, 'why' => null ),
			'unfinished'   => array( 'attached' => 0, 'bytes' => 0, 'complete' => false, 'env' => 'files', 'files' => 0, 'ref' => 'uploads', 'skipped' => 0, 'why' => 'by_code' ),
			'attached'     => self::media( array( '2026/11' => array( '2026/11/photo.jpg' ) ) ),
			'not attached' => array( 'cause' => 'attachments_too_many', 'complete' => false, 'env' => 'attached', 'groups' => null, 'ref' => 'uploads', 'unsure' => null ),
		);
	}

	/**
	 * The line of the file lists of the attachments by folder (attached_line()),
	 * read whole: folder => its paths; the folders whose list is unsure.
	 */
	private static function media( array $folders, array $unsure = array() ): array {
		$groups = array();
		foreach ( $folders as $folder => $paths ) {
			sort( $paths, SORT_STRING );
			$groups[] = hash( 'sha256', (string) $folder ) . ':' . hash( 'sha256', implode( "\0", $paths ) );
		}
		sort( $groups, SORT_STRING );
		$open = array_map( static fn( string $folder ): string => hash( 'sha256', $folder ), $unsure );
		sort( $open, SORT_STRING );
		return array( 'cause' => null, 'complete' => true, 'env' => 'attached', 'groups' => $groups, 'ref' => 'uploads', 'unsure' => $open );
	}

	public function testALineOfEachKindHasItsShape(): void {
		foreach ( self::lines() as $name => $line ) {
			self::assertTrue( AB_MCP_Sync_Env::shaped( $line ), $name );
		}
		self::assertSame( array_keys( AB_MCP_Sync_Env::LINES ), array_values( array_unique( array_column( self::lines(), 'env' ) ) ), 'A line of every kind.' );
	}

	public function testALineWithAFieldMissingTooManyOrOfAnotherTypeIsNoLine(): void {
		foreach ( self::lines() as $name => $line ) {
			foreach ( array_keys( $line ) as $field ) {
				$less = $line;
				unset( $less[ $field ] );
				self::assertFalse( AB_MCP_Sync_Env::shaped( $less ), "$name without $field" );
			}
			self::assertFalse( AB_MCP_Sync_Env::shaped( $line + array( 'value_raw' => 'x' ) ), "$name with a field it has no place for" );
			self::assertFalse( AB_MCP_Sync_Env::shaped( $line + array( 'sha256' => str_repeat( 'd', 64 ), 'rows' => 1 ) ), "$name with a field of another kind" );
		}
		$wrong = array(
			array( 'page', 'seq', 0 ),
			array( 'page', 'seq', '1' ),
			array( 'page', 'walk', str_repeat( 'A1', 16 ) ),
			array( 'page', 'last', 1 ),
			array( 'page', 'ref', 'other' ),
			array( 'core', 'ref', 'php' ),
			array( 'core', 'value', 7 ),
			array( 'page', 'files', 'ab-files/2' ),
			array( 'core_files', 'ref', 'core' ),
			array( 'core_files', 'cause', 'unreachable' ),
			array( 'core_files', 'cause', 'secret' ),
			array( 'core_files', 'differs', -1 ),
			array( 'plugin', 'active', 'yes' ),
			array( 'plugin', 'active', array( '' ) ),
			array( 'plugin', 'active', array( 'a' => 'main.php' ) ),
			array( 'plugin', 'mains', array( "\xff" ) ),
			array( 'plugin', 'version', array( '1' ) ),
			array( 'plugin', 'ref', '' ),
			array( 'plugin', 'ref', "bad\x01name" ),
			array( 'plugin', 'ref', "\xff" ),
			array( 'plugin', 'ref', '*' ),
			array( 'plugin', 'form', 'tree' ),
			array( 'plugin', 'cause', 'secret' ),
			array( 'plugin', 'lock', 'code:other' ),
			array( 'plugin', 'complete', false ),
			array( 'plugin', 'lock', 'code:link' ),
			array( 'plugin', 'sha256', str_repeat( 'f', 64 ) ),
			array( 'plugin', 'own', null ),
			array( 'mu_plugin', 'sha256', str_repeat( 'B', 64 ) ),
			array( 'mu_plugin', 'bytes', -1 ),
			array( 'mu_plugin', 'hash', null ),
			array( 'mu_plugin', 'form', 'other' ),
			array( 'entries', 'ref', 'plugin:akismet#2' ),
			array( 'entries', 'unit', 'secret:akismet' ),
			array( 'entries', 'unit', 'plugin:' ),
			array( 'entries', 'seq', 0 ),
			array( 'entries', 'entries', array() ),
			array( 'entries', 'entries', array( array( 'a.php', 3, str_repeat( 'c', 64 ) ) ) ),
			array( 'entries', 'entries', array( array( '', 3, str_repeat( 'c', 64 ), 1 ) ) ),
			array( 'entries', 'entries', array( array( 'a.php', -3, str_repeat( 'c', 64 ), 1 ) ) ),
			array( 'entries', 'entries', array( array( 'a.php', 3, str_repeat( 'C', 64 ), 1 ) ) ),
			array( 'entries', 'entries', array_fill( 0, 501, array( 'a.php', 3, str_repeat( 'c', 64 ), 1 ) ) ),
			array( 'theme_choice', 'ref', 'theme' ),
			array( 'theme_choice', 'stylesheet', 3 ),
			array( 'dropin', 'ref', 'my-dropin.php' ),
			array( 'host', 'ref', 'secret' ),
			array( 'host', 'defined', false ),
			array( 'host', 'value', 1.5 ),
			array( 'constant', 'ref', 'constant:DB_PASSWORD' ),
			array( 'constant', 'value', 'x' ),
			array( 'table', 'rows', 1.0 ),
			array( 'table', 'schema', 'abc' ),
			array( 'tables', 'ref', 'all' ),
			array( 'tables', 'count', null ),
			array( 'files', 'ref', 'plugins' ),
			array( 'files', 'why', 'by_code' ),
			array( 'unfinished', 'why', null ),
			array( 'files', 'files', null ),
		);
		$lines = self::lines();
		foreach ( $wrong as list( $name, $field, $value ) ) {
			$line           = $lines[ $name ];
			$line[ $field ] = $value;
			self::assertFalse( AB_MCP_Sync_Env::shaped( $line ), "$name: $field " . var_export( $value, true ) );
		}
		$key = 'u' . str_repeat( 'a1', 32 );
		foreach ( array( array( array(), true ), array( array( $key ), true ), array( array( $key, 'akismet' ), false ), array( array( strtoupper( $key ) ), false ), array( array( $key . 'a' ), false ), array( array( 'a' => $key ), false ), array( $key, false ) ) as list( $gone, $is ) ) {
			self::assertSame( $is, AB_MCP_Sync_Env::shaped( $lines['page'] + array( 'gone' => $gone ) ), 'What was deleted there: ' . wp_json_encode( $gone ) );
		}
		self::assertFalse( AB_MCP_Sync_Env::shaped( array( 'env' => 'secret', 'ref' => 'x' ) ), 'A kind of line it does not know.' );
		self::assertFalse( AB_MCP_Sync_Env::shaped( array( 'env' => 'core', 'ref' => array( 'wordpress' ), 'value' => '7' ) ), 'A ref that is no text.' );
	}

	public function testANameThatIsNoPlainTextIsShownByItsSha256(): void {
		self::assertSame( 'akismet/akismet.php', AB_MCP_Sync_Env::name( 'akismet/akismet.php' ) );
		self::assertSame( 'sha256:' . hash( 'sha256', "\xffA" ), AB_MCP_Sync_Env::name( "\xffA" ), 'Not UTF-8.' );
		self::assertSame( 'sha256:' . hash( 'sha256', "a\n" ), AB_MCP_Sync_Env::name( "a\n" ), 'A control character.' );
		self::assertSame( str_repeat( 'a', 1024 ), AB_MCP_Sync_Env::name( str_repeat( 'a', 1024 ) ), 'As long as a line holds.' );
		self::assertSame( 'sha256:' . hash( 'sha256', str_repeat( 'a', 1025 ) ), AB_MCP_Sync_Env::name( str_repeat( 'a', 1025 ) ), 'Longer than a line holds.' );
		foreach ( array( "\xffA", str_repeat( 'a', 1025 ), str_repeat( 'é', 600 ) ) as $odd ) {
			self::assertSame( AB_MCP_Sync_Env::name( $odd ), AB_MCP_Sync_Env::name( AB_MCP_Sync_Env::name( $odd ) ), 'The form it gives is one a line holds as it is.' );
		}
		self::assertTrue( AB_MCP_Sync_Env::shaped( self::unit( 'plugin', AB_MCP_Sync_Env::name( "\xffA" ) ) ) );
	}

	public function testAVersionLongerThanALineHoldsIsKeptByItsSha256AndNotShown(): void {
		$long = str_repeat( '1.', 512 ) . '9';
		self::assertSame( 1025, strlen( $long ) );
		$this->file( 'plugins/long/long.php', "<?php\n/*\n * Plugin Name: Long\n * Version: $long\n */" );
		$this->file( 'themes/long/style.css', "/*\nTheme Name: Long\nVersion: $long\n*/" );
		$plugins = AB_MCP_Sync_Env::plugin_files( $this->dir . '/plugins' );
		$themes  = AB_MCP_Sync_Env::theme_dirs( array( $this->dir . '/themes' ) );
		self::assertSame( array( 'long/long.php' => 'sha256:' . hash( 'sha256', $long ) ), $plugins );
		self::assertSame( array( 'long' => 'sha256:' . hash( 'sha256', $long ) ), $themes );
		$plugin = self::unit( 'plugin', 'long', array( 'version' => $plugins['long/long.php'] ) );
		$theme  = self::unit( 'theme', 'long', array( 'version' => $themes['long'] ) );
		self::assertTrue( AB_MCP_Sync_Env::shaped( $plugin ), 'The line keeps its structure, so the package stays valid.' );
		self::assertTrue( AB_MCP_Sync_Env::shaped( $theme ) );
		$e = self::one( $plugin, $plugin );
		self::assertSame( array( 'equal', 'not shown', 'not shown' ), array( $e['result'], $e['staging']['version'], $e['live']['version'] ) );
		$e = self::one( $plugin, array( 'version' => '2.0', 'hash' => str_repeat( 'd', 64 ) ) + $plugin );
		self::assertSame( array( 'differs', array( 'files' ), 'not shown', '2.0' ), array( $e['result'], $e['differs'], $e['staging']['version'], $e['live']['version'] ) );
		self::assertStringNotContainsString( '1.1.1.1', (string) json_encode( $e ) );
		$wp = array( 'env' => 'core', 'ref' => 'wordpress', 'value' => AB_MCP_Sync_Env::name( $long ) );
		$e  = self::one( $wp, array( 'value' => '7.1.3' ) + $wp );
		self::assertSame( array( 'differs', 'not shown', '7.1.3' ), array( $e['result'], $e['staging']['value'], $e['live']['value'] ), 'A version of WordPress longer than a line holds: not shown either.' );
	}

	/* --------------------------------------------- names a credential holds */

	public function testANameWithACredentialWrittenIntoItIsHeld(): void {
		foreach ( array( 'password=', 'password=EXAMPLE_SECRET.php', 'my-plugin/api_key=EXAMPLE_SECRET.php', 'token%3DEXAMPLE_SECRET', base64_encode( 'password=EXAMPLE_SECRET' ) . '.php', '{"secret":"EXAMPLE_SECRET"}' ) as $name ) {
			self::assertSame( 'credential_field', AB_MCP_Sync_Env::held( $name ), $name );
		}
		self::assertSame( 'unreadable_name', AB_MCP_Sync_Env::held( str_repeat( '[', 80 ) . str_repeat( ']', 80 ) ), 'Deeper than the check reads.' );
		$nested = 'password=x';
		for ( $i = 0; $i < 8; $i++ ) {
			$nested = base64_encode( $nested );
		}
		self::assertSame( 'unreadable_name', AB_MCP_Sync_Env::held( $nested ), 'Deeper than the net reads.' );
		foreach ( array( 'akismet/akismet.php', 'reset-password/reset-password.php', 'woocommerce_api_keys', 'wp-oauth-server/wp-oauth.php', '2026/10/photo-150x150.jpg', 'gf_form', 'twentytwentyfive', 'secret-santa.php' ) as $name ) {
			self::assertNull( AB_MCP_Sync_Env::held( $name ), $name . ': an ordinary name, shown as it is.' );
		}
		self::assertNull( AB_MCP_Sync_Env::held( 'vault=1.php' ) );
		add_filter( 'ab_mcp_redact_keys', static fn( array $keys ): array => array_merge( $keys, array( 'vault' ) ) );
		self::assertSame( 'credential_field', AB_MCP_Sync_Env::held( 'vault=1.php' ), 'With the names of ab_mcp_redact_keys.' );
		self::assertSame( 'credential_field', AB_MCP_Sync_Env::held( 'vault=1.php', array( 'vault' ) ) );
		self::assertNull( AB_MCP_Sync_Env::held( 'vault=1.php', array() ), 'The names it is given.' );
	}

	/** A line of a held name, as read() writes it. */
	private static function held_mu( string $name, string $sha = 'a' ): array {
		$line = array( 'held' => 'credential_field' ) + self::file_unit( 'mu_plugin', AB_MCP_Sync_Env::hashed( $name ), $sha );
		ksort( $line );
		return $line;
	}

	public function testALineOfAHeldNameCarriesItsSha256AndWhyOnly(): void {
		$line = self::held_mu( 'password=EXAMPLE_SECRET.php' );
		self::assertTrue( AB_MCP_Sync_Env::shaped( $line ) );
		$table = array( 'env' => 'table', 'held' => 'unreadable_name', 'ref' => AB_MCP_Sync_Env::hashed( "\xff" ), 'rows' => 1, 'schema' => null );
		self::assertTrue( AB_MCP_Sync_Env::shaped( $table ) );
		foreach ( array( 'plugin', 'theme', 'language', 'font', 'upload' ) as $env ) {
			self::assertTrue( AB_MCP_Sync_Env::shaped( array( 'held' => 'credential_field' ) + self::unit( $env, AB_MCP_Sync_Env::hashed( 'x=y' ) ) ), $env );
		}
		$wrong = array(
			'its name as it is'    => array( 'ref' => 'password=EXAMPLE_SECRET.php' ) + $line,
			'a code it never gives' => array( 'held' => 'secret' ) + $line,
			'the code of a key'    => array( 'held' => 'credential_name' ) + $line,
			'held null'            => array( 'held' => null ) + $line,
		);
		foreach ( $wrong as $case => $bad ) {
			self::assertFalse( AB_MCP_Sync_Env::shaped( $bad ), $case );
		}
		self::assertFalse( AB_MCP_Sync_Env::shaped( array( 'env' => 'core', 'held' => 'credential_field', 'ref' => 'wordpress', 'value' => '7.1.3' ) ), 'Only a name of the site is held.' );
		self::assertFalse( AB_MCP_Sync_Env::shaped( array( 'bytes' => 1, 'env' => 'dropin', 'held' => 'credential_field', 'ref' => 'db.php', 'sha256' => null ) ) );
	}

	public function testAHeldNameIsOneEntryByItsSha256OnBothSidesAndShownNowhere(): void {
		$name = 'password=EXAMPLE_SECRET.php';
		$held = self::held_mu( $name );
		$e    = self::one( $held, $held );
		self::assertSame( array( 'mu_plugin', AB_MCP_Sync_Env::hashed( $name ), 'equal', 'credential_field' ), array( $e['subtype'], $e['ref'], $e['result'], $e['held'] ) );
		self::assertStringContainsString( 'held: credential_field', $e['words'] );
		self::assertSame( array(), array_intersect( array( 'held', 'hash', 'sha256', 'mtime' ), array_keys( $e['staging'] ) ), 'No held in a side, no hash.' );
		self::assertSame( 3, $e['staging']['bytes'] );
		$e = self::one( $held, self::held_mu( $name, 'b' ) );
		// Its action as of any must-use file without a pair: none since Z8b
		// branch 7 (FILES, F2), locked by its kind before.
		self::assertSame( array( 'differs', 'none' ), array( $e['result'], $e['action'] ), 'Its file compared by its SHA-256 still.' );

		// One site holds it by its rules, the other not: one entry, by its SHA-256.
		$plain = array( 'ref' => $name ) + $held;
		unset( $plain['held'] );
		foreach ( array( 'held on staging' => array( $held, $plain ), 'held here' => array( $plain, $held ) ) as $case => list( $s, $l ) ) {
			$out = AB_MCP_Sync_Env::compare( array( $s, self::whole() ), array( $l, self::whole() ) );
			self::assertCount( 1, $out['entries'], $case );
			self::assertSame( array( AB_MCP_Sync_Env::hashed( $name ), 'equal', 'credential_field' ), array( $out['entries'][0]['ref'], $out['entries'][0]['result'], $out['entries'][0]['held'] ), $case );
			self::assertStringNotContainsString( 'EXAMPLE_SECRET', (string) json_encode( $out ), $case );
		}
		$other = array( 'ref' => 'other.php' ) + $plain;
		$out   = AB_MCP_Sync_Env::compare( array( $held, self::whole() ), array( $other, self::whole() ) );
		self::assertSame( array( 'other.php', AB_MCP_Sync_Env::hashed( $name ) ), array_column( $out['entries'], 'ref' ), 'A line of another name stays as it is.' );
		$e = self::one( $held, null );
		self::assertSame( array( 'only_staging', 'credential_field' ), array( $e['result'], $e['held'] ) );
		self::assertArrayNotHasKey( 'held', self::one( self::plugin( '1' ), self::plugin( '1' ) ), 'An ordinary name: no held.' );

		// A table is decided by the environment itself: its held name the same way.
		$table = array( 'env' => 'table', 'held' => 'credential_field', 'ref' => AB_MCP_Sync_Env::hashed( 'abenv_token=x' ), 'rows' => 1, 'schema' => str_repeat( 'c', 64 ) );
		$list  = array( array( 'complete' => true, 'count' => 1, 'env' => 'tables', 'ref' => 'tables' ) );
		$e     = self::one( $table, $table, $list, $list );
		self::assertSame( array( 'counted', 'credential_field' ), array( $e['result'], $e['held'] ) );
		self::assertStringContainsString( 'held: credential_field', $e['words'] );
		self::assertSame( array( 'rows' => 1 ), $e['staging'], 'No held in a side, no hash.' );
	}

	public function testALineTheImportHeldIsShownByItsSha256(): void {
		$name  = 'vault=1.php';
		$line  = self::file_unit( 'mu_plugin', $name, 'a' );
		$other = self::plugin( '1' );
		self::assertNull( AB_MCP_Sync_Env::held_line( $line, array() ) );
		self::assertSame( 'credential_field', AB_MCP_Sync_Env::held_line( $line, array( 'vault' ) ), 'By the rules of this site.' );
		self::assertSame( 'credential_field', AB_MCP_Sync_Env::held_line( self::held_mu( 'x=1.php' ), array() ), 'Held on the staging site already.' );
		self::assertNull( AB_MCP_Sync_Env::held_line( array( 'env' => 'core', 'ref' => 'locale', 'value' => 'token=x' ), array() ), 'A ref of a fixed list is no name of the site.' );
		self::assertNull( AB_MCP_Sync_Env::held_line( array( 'ref' => AB_MCP_Sync_Env::hashed( 'long' ) ) + $line, array( 'vault' ) ), 'A name by its SHA-256 already.' );
		$list = array( array( 'mu_plugin', hash( 'sha256', \AB_MCP_Sync_Canon::encode( $name ) ), 'credential_field' ) );
		$here = AB_MCP_Sync_Env::held_here( array( $line, $other ), $list );
		$want = array( 'held' => 'credential_field', 'ref' => AB_MCP_Sync_Env::hashed( $name ) ) + $line;
		ksort( $want );
		self::assertSame( $want, $here[0] );
		self::assertTrue( AB_MCP_Sync_Env::shaped( $here[0] ) );
		self::assertSame( $other, $here[1], 'A line the list does not name stays.' );
		self::assertSame( array( $other ), AB_MCP_Sync_Env::held_here( array( $other ), array( array( 'plugin', hash( 'sha256', \AB_MCP_Sync_Canon::encode( 'other' ) ), 'credential_field' ) ) ) );
		self::assertSame( array( array( 'env' => 'core', 'ref' => 'locale', 'value' => 'x' ) ), AB_MCP_Sync_Env::held_here( array( array( 'env' => 'core', 'ref' => 'locale', 'value' => 'x' ) ), array( array( 'core', hash( 'sha256', \AB_MCP_Sync_Canon::encode( 'locale' ) ), 'credential_field' ) ) ), 'Only a name of the site.' );
	}

	public function testAConstantTheRulesOfThisSiteDoNotShowIsNotShownFromTheStagingSiteEither(): void {
		// The staging site shows it, this site redacts its name
		// (ab_mcp_redact_keys): its value is not shown here either (GitHub-Codex,
		// PR #136, P2), as constants() leaves it out here.
		$line  = array( 'defined' => true, 'env' => 'host', 'ref' => 'constant:WP_DEFAULT_THEME', 'value' => 'EXAMPLE_THEME_OF_STAGING' );
		$other = array( 'defined' => true, 'env' => 'host', 'ref' => 'constant:WP_DEBUG', 'value' => true );
		$php   = array( 'defined' => true, 'env' => 'host', 'ref' => 'php', 'value' => '8.3.1' );
		$named = self::plugin( '1' );
		$named['ref'] = 'constant:WP_DEFAULT_THEME';
		$here  = AB_MCP_Sync_Env::held_here( array( $line, $other, $php, $named ), array(), array( 'wp_default_theme' ) );
		self::assertSame( array_replace( $line, array( 'value' => 'not shown' ) ), $here[0], 'Defined, its value not shown.' );
		self::assertTrue( AB_MCP_Sync_Env::shaped( $here[0] ) );
		self::assertSame( array( $other, $php, $named ), array_slice( $here, 1 ), 'A constant this site shows, a value of the host and a name of the site stay.' );
		self::assertSame( array( $line ), AB_MCP_Sync_Env::held_here( array( $line ), array(), array() ), 'Without the rule, as it is.' );
		add_filter( 'ab_mcp_redact_keys', static fn( array $keys ): array => array_merge( $keys, array( 'WP_DEFAULT_THEME' ) ) );
		$here = AB_MCP_Sync_Env::held_here( array( $line ), array() );
		self::assertSame( 'not shown', $here[0]['value'], 'The rules of this site where none are given.' );
		$e = self::one( $here[0], null );
		self::assertSame( array( 'only_staging', array( 'defined' => true, 'value' => 'not shown' ) ), array( $e['result'], $e['staging'] ), 'Only on staging, as this site leaves it out.' );
		self::assertStringNotContainsString( 'EXAMPLE_THEME_OF_STAGING', (string) json_encode( $e ) );
	}

	public function testANameWithACredentialAfterAColonIsHeldAsOneAfterAnEqualsSign(): void {
		foreach ( array( 'password:EXAMPLE_SECRET.php', 'my-plugin/api_key:EXAMPLE_SECRET.php', 'token : EXAMPLE_SECRET', 'abenv_password:EXAMPLE_SECRET', 'keep/client_secret:EXAMPLE_SECRET/f.txt', '-password:EXAMPLE_SECRET.php', '.token:EXAMPLE_SECRET.php', base64_encode( 'password:EXAMPLE_SECRET' ) . '.php' ) as $name ) {
			self::assertSame( 'credential_field', AB_MCP_Sync_Env::held( $name ), $name );
		}
		foreach ( array( 'reset-password/reset-password.php', 'wp-oauth-server/wp-oauth-server.php', 'woocommerce_api_keys', 'password-protected/password-protected.php', 'note:EXAMPLE.php', 'a:b:c' ) as $name ) {
			self::assertNull( AB_MCP_Sync_Env::held( $name ), $name . ': an ordinary name, shown as it is.' );
		}
		self::assertNull( AB_MCP_Sync_Env::held( 'vault:EXAMPLE_SECRET.php', array() ) );
		self::assertSame( 'credential_field', AB_MCP_Sync_Env::held( 'vault:EXAMPLE_SECRET.php', array( 'vault' ) ), 'With the names of ab_mcp_redact_keys.' );
		// The net over a name of the inventory keeps its rule: there a title in
		// prose («Password: reset») is no field of a credential.
		self::assertNull( \AB_MCP_Sync_Net::over_name( 'password:EXAMPLE_SECRET', array() ) );
		self::assertSame( 'credential', \AB_MCP_Sync_Net::over_name( 'password:EXAMPLE_SECRET', array(), true ) );
	}

	public function testANameWithTheNameOfACredentialBeforeAnEqualsSignOrAColonIsHeldWhateverFollows(): void {
		$held = array(
			'note:password:EXAMPLE_SECRET.php',          // A colon before it (Codex, round 3 of branch 7, A).
			'password:;EXAMPLE_SECRET.php',              // A character after it that ends a value (round 3, A).
			'x.token = EXAMPLE_SECRET',                  // White space around it.
			'api_key:EXAMPLE_SECRET',                    // A folder (a theme).
			'api_key:EXAMPLE_SECRET/api.php',            // A folder (a plugin).
			'keep/note:password:EXAMPLE_SECRET/f.txt',   // A folder below a folder.
			'PASSWORD=EXAMPLE_SECRET',                   // Upper case, as the rest of the check reads it.
			'Password : EXAMPLE_SECRET',
			'accessToken:EXAMPLE_SECRET.php',            // In camelCase.
			'my-oauth-server:EXAMPLE_SECRET.php',        // The name of a credential inside the name before it.
			'password:',                                 // Nothing after it.
			'password=',
			'a=b:token=;EXAMPLE_SECRET',
			'xpassword:EXAMPLE_SECRET',                  // At any place in the name.
			'xpassWord:EXAMPLE_SECRET',                  // In lower case only.
			'password:x:b.php',                          // Not only at the last = or :.
			'keep/oauth_server:EXAMPLE_SECRET',          // The last word before it.
			'keep/oauth_server :x',
			'xpassWord :x',
			'my-auth:EXAMPLE_SECRET',                    // A name of EXTRA_NAMES.
			rawurlencode( 'password:;EXAMPLE_SECRET' ) . '.php', // Encoded, in every layer.
			base64_encode( 'note:password:EXAMPLE_SECRET' ) . '.php',
			'reset-password:guide.php',                  // An ordinary name held as well (fail closed, rare).
		);
		foreach ( $held as $name ) {
			self::assertSame( 'credential_field', AB_MCP_Sync_Env::held( $name, array() ), $name );
		}
		foreach ( array( 'reset-password', 'wp-oauth-server', 'woocommerce_api_keys', 'password-protected', 'note:EXAMPLE.php', 'my-token-plugin', 'a:b:c', 'password-x:EXAMPLE.php', 'tokens.php', 'akismet/akismet.php' ) as $name ) {
			self::assertNull( AB_MCP_Sync_Env::held( $name, array() ), $name . ': an ordinary name, shown as it is.' );
		}
		// The content check reads «&» with the decoder of the core only (on a
		// site: the integration suite); the net holds nothing in it.
		self::assertFalse( \AB_MCP_Sync_Net::keyed( 'R&D notes.pdf', array() ) );
		self::assertNull( \AB_MCP_Sync_Net::over_name( 'R&D notes.pdf', array(), true ) );
		// The names of ab_mcp_redact_keys, in the spellings the check reads alike.
		foreach ( array( 'note:vault:EXAMPLE_SECRET.php', 'vault:;EXAMPLE_SECRET', 'my-vault=EXAMPLE_SECRET', 'myVault : EXAMPLE_SECRET', 'MY_VAULT:x', 'my vault:x' ) as $name ) {
			self::assertNull( AB_MCP_Sync_Env::held( $name, array() ), $name );
			self::assertSame( 'credential_field', AB_MCP_Sync_Env::held( $name, array( 'vault', 'my_vault' ) ), $name . ': with the names of ab_mcp_redact_keys.' );
		}
		self::assertSame( 'credential_field', AB_MCP_Sync_Env::held( 'my vault:x', array( 'my_vault' ) ), 'A name of ab_mcp_redact_keys as normalize_key() reads the text before it.' );
		self::assertNull( AB_MCP_Sync_Env::held( 'vault-plugin/vault.php', array( 'vault' ) ), 'Without = or : after it, an ordinary name.' );
		self::assertNull( AB_MCP_Sync_Env::held( 'note:EXAMPLE.php', array( '' ) ), 'An empty name is no name of a credential.' );
		// The net over a name of the inventory keeps its rule.
		foreach ( array( 'note:password:EXAMPLE_SECRET', 'password:;EXAMPLE_SECRET', 'Password: reset' ) as $text ) {
			self::assertNull( \AB_MCP_Sync_Net::over_name( $text, array() ), $text );
			self::assertSame( 'credential', \AB_MCP_Sync_Net::over_name( $text, array(), true ), $text );
		}
	}

	public function testANameWithTheNameOfACredentialBeforeASemicolonOrAQuoteIsHeldWhateverFollows(): void {
		$held = array(
			'a:1:{s:8:"password";s:14:"EXAMPLE_SECRET";}.php', // Serialized: the content check reads it as clean.
			'a:1:{s:8:"password";s:14:"EXAMPLE_SECRET";}',
			'{"password" : "EXAMPLE_SECRET"}',                 // A quoted key, white space after it.
			"{'api_key' : 'EXAMPLE_SECRET'}.php",
			'password;EXAMPLE_SECRET.php',                     // A semicolon right after it.
			'x.token ; EXAMPLE_SECRET',
			'password"EXAMPLE_SECRET.php',
			"keep/client_secret'EXAMPLE_SECRET/f.txt",
			'note;password;EXAMPLE_SECRET.php',                // Each sign on its own.
			'keep/oauth_server"x',                             // The last word before it.
			base64_encode( 'a:1:{s:8:"password";s:14:"EXAMPLE_SECRET";}' ) . '.php', // Encoded, in every layer.
			'reset-password;v2.php',                           // Ordinary names held as well (fail closed, rare).
			"O'Reilly password's.pdf",
		);
		foreach ( $held as $name ) {
			self::assertSame( 'credential', \AB_MCP_Sync_Net::over_name( $name, array(), true ), $name . ': by the net.' );
			self::assertSame( 'credential_field', AB_MCP_Sync_Env::held( $name, array() ), $name );
		}
		self::assertTrue( \AB_MCP_Sync_Net::keyed( '<input name="password" value="EXAMPLE_SECRET">.php', array() ), 'A quoted name of a field of a form, whatever the content check reads.' );
		foreach ( array( 'reset-password', 'wp-oauth-server', 'woocommerce_api_keys', 'password-protected', 'my-token-plugin', 'note:EXAMPLE.php', 'password-x:EXAMPLE.php', 'note;EXAMPLE.php', "O'Reilly notes.pdf", 'say "hello".txt' ) as $name ) {
			self::assertFalse( \AB_MCP_Sync_Net::keyed( $name, array() ), $name );
			self::assertNull( AB_MCP_Sync_Env::held( $name, array() ), $name . ': an ordinary name, shown as it is.' );
		}
		self::assertFalse( \AB_MCP_Sync_Net::keyed( 'R&D notes.php', array() ) );
		self::assertNull( \AB_MCP_Sync_Net::over_name( 'R&D notes.php', array(), true ) );
		self::assertNull( AB_MCP_Sync_Env::held( 'vault;EXAMPLE_SECRET.php', array() ) );
		self::assertSame( 'credential_field', AB_MCP_Sync_Env::held( 'vault;EXAMPLE_SECRET.php', array( 'vault' ) ), 'With the names of ab_mcp_redact_keys.' );
		// The net over a name of the inventory keeps its rule, the rule of a
		// value: a sign after the name holds nothing there; a key of the
		// serialized format with a value counts in a value since branch 11b
		// (the steering, 09.11.2026), so in a name of the inventory as well.
		self::assertNull( \AB_MCP_Sync_Net::over_name( 'password;EXAMPLE_SECRET.php', array() ) );
		self::assertSame( 'credential', \AB_MCP_Sync_Net::over_name( 'a:1:{s:8:"password";s:14:"EXAMPLE_SECRET";}.php', array() ) );
	}

	public function testAPlaceHoldsNoNameOnlyTheSha256OfEachFolderAndOfTheWholePath(): void {
		self::assertNull( AB_MCP_Sync_Env::place( null ) );
		$place = AB_MCP_Sync_Env::place( 'password=/EXAMPLE_SECRET.php' );
		self::assertSame( array( hash( 'sha256', 'password=' ), hash( 'sha256', 'password=/EXAMPLE_SECRET.php' ) ), $place );
		$ordinary = AB_MCP_Sync_Env::place( '2026/10/photo.jpg' );
		self::assertSame( array( hash( 'sha256', '2026' ), hash( 'sha256', '2026/10' ), hash( 'sha256', '2026/10/photo.jpg' ) ), $ordinary, 'An ordinary path the same way.' );
		$table = AB_MCP_Sync_Env::place( 'abenv_password:EXAMPLE_SECRET', false );
		self::assertSame( array( hash( 'sha256', 'abenv_password:EXAMPLE_SECRET' ) ), $table, 'A table by the SHA-256 of its whole name.' );
		self::assertSame( array( hash( 'sha256', 'odd/table' ) ), AB_MCP_Sync_Env::place( 'odd/table', false ), 'A «/» in it as well.' );
		foreach ( array( 'EXAMPLE_SECRET', 'password', 'photo', '2026', 'odd' ) as $word ) {
			self::assertStringNotContainsString( $word, (string) json_encode( array( $place, $ordinary, $table ) ) );
		}
		$names = static function ( string $path ): array {
			return array(
				''          => array( 'a', 'password=' ),
				'password=' => array( 'EXAMPLE_SECRET.php', 'z.php' ),
			)[ $path ] ?? array();
		};
		self::assertSame( 'password=/EXAMPLE_SECRET.php', AB_MCP_Sync_Env::found( $place, $names ) );
		self::assertSame( 'password=', AB_MCP_Sync_Env::found( AB_MCP_Sync_Env::place( 'password=' ), $names ), 'A folder.' );
		self::assertNull( AB_MCP_Sync_Env::found( AB_MCP_Sync_Env::place( 'password=/gone.php' ), $names ), 'The entry gone since.' );
		self::assertNull( AB_MCP_Sync_Env::found( AB_MCP_Sync_Env::place( 'gone/z.php' ), $names ), 'Its folder gone since.' );
		self::assertNull( AB_MCP_Sync_Env::found( array( hash( 'sha256', 'password=/z.php' ) ), $names ), 'Each folder by its own SHA-256, not the whole path at the top.' );
		self::assertNull( AB_MCP_Sync_Env::found( array( hash( 'sha256', 'gone' ), hash( 'sha256', 'a' ) ), $names ), 'A folder gone: none, not a name of the same SHA-256 elsewhere.' );
		$tables = static fn() => array( 'abenv_a', 'abenv_password:EXAMPLE_SECRET', 'odd/table' );
		self::assertSame( 'abenv_password:EXAMPLE_SECRET', AB_MCP_Sync_Env::found( $table, $tables ) );
		self::assertSame( 'odd/table', AB_MCP_Sync_Env::found( AB_MCP_Sync_Env::place( 'odd/table', false ), $tables ) );
		self::assertNull( AB_MCP_Sync_Env::found( AB_MCP_Sync_Env::place( 'abenv_gone', false ), $tables ), 'A table gone since.' );
	}

	/** The names in a folder of this test, by strcmp(), as the walk reads them. */
	private function names_in(): callable {
		$dir = $this->dir;
		return static function ( string $rel ) use ( $dir ): array {
			$names = array_values( array_diff( (array) scandir( '' === $rel ? $dir : $dir . '/' . $rel ), array( '.', '..' ) ) );
			usort( $names, 'strcmp' );
			return $names;
		};
	}

	public function testAWalkOverPartsGoesOnFromItsPlaceByItsSha256AndNotWhereItIsGone(): void {
		for ( $i = 0; $i < 300; $i++ ) {
			$this->file( sprintf( 'password=/EXAMPLE_SECRET/%03d.txt', $i ), 'x' );
		}
		$this->file( 'a/x.txt', 'xx' );
		$this->file( 'z/y.txt', 'yyy' );
		$whole = self::acc();
		self::assertSame( 'done', AB_MCP_Sync_Env::walk( $this->dir, null, $whole, PHP_INT_MAX, self::none() ) );

		// Each look at the clock a second later, two seconds a part.
		$now                    = 0;
		AB_MCP_Sync_Env::$clock = static function () use ( &$now ) {
			return (float) ++$now;
		};
		$acc    = self::acc();
		$place  = null;
		$places = array();
		$parts  = 0;
		do {
			$after = null === $place ? null : AB_MCP_Sync_Env::found( $place, $this->names_in() );
			self::assertTrue( null === $place || null !== $after, 'Found again.' );
			$acc['after'] = $after;
			$walked       = AB_MCP_Sync_Env::walk( $this->dir, $after, $acc, $now + 2, self::none() );
			$place        = 'stopped' === $walked ? AB_MCP_Sync_Env::place( $acc['after'] ) : null;
			$places[]     = $place;
			++$parts;
		} while ( 'stopped' === $walked && $parts < 100 );
		self::assertSame( 'done', $walked );
		self::assertSame( array( $whole['files'], $whole['bytes'] ), array( $acc['files'], $acc['bytes'] ), 'Over parts, each file counted once.' );
		$inside = array_values( array_filter( $places, static fn( $p ) => is_array( $p ) && 3 === count( $p ) && hash( 'sha256', 'password=' ) === $p[0] ) );
		self::assertNotEmpty( $inside, 'Parts that stopped in that folder.' );
		self::assertStringNotContainsString( 'EXAMPLE_SECRET', (string) json_encode( $places ) );
		self::assertStringNotContainsString( '.txt', (string) json_encode( $places ), 'No name of an ordinary file either.' );

		// The file a part stopped at gone since: the place is found no more.
		$at = AB_MCP_Sync_Env::found( $inside[0], $this->names_in() );
		self::assertIsString( $at );
		unlink( $this->dir . '/' . $at );
		self::assertNull( AB_MCP_Sync_Env::found( $inside[0], $this->names_in() ) );
	}

	public function testAStateWithANameThatIsNoUtf8ReadsBackAsOneReadWrites(): void {
		$state = array(
			'after'    => AB_MCP_Sync_Env::place( "dir/\xffname.txt" ),
			'attached' => 0,
			'bytes'    => 3,
			'files'    => 1,
			'seq'      => 2,
			'skipped'  => 0,
			'step'     => 5,
			'walk'     => str_repeat( 'ab', 16 ),
		);
		$round = json_decode( \AB_MCP_Sync_Canon::encode( $state ), true );
		self::assertSame( $state, $round, 'The canonical form keeps it as it is: no part in the byte form.' );
		self::assertTrue( AB_MCP_Sync_Env::state_shaped( $round ) );
		self::assertSame( "dir/\xffname.txt", AB_MCP_Sync_Env::found( $round['after'], static fn( string $p ): array => '' === $p ? array( 'dir' ) : array( "\xffname.txt" ) ) );
	}

	public function testTheMainFilesOfAPluginAreHeldByTheRulesOfBothSites(): void {
		// GitHub-Codex on free#147, P1: the main files of a plugin and those
		// that run, held as the paths of entries and the theme that runs are.
		$name  = 'deploy_marker=EXAMPLE_SECRET.php';
		$line  = self::unit( 'plugin', 'shop', array( 'mains' => array( $name, 'main.php' ), 'active' => array( $name ) ) );
		self::assertSame( array( $line ), AB_MCP_Sync_Env::held_here( array( $line ), array(), array() ), 'Without the rule of this site, as it is.' );
		$here = AB_MCP_Sync_Env::held_here( array( $line ), array(), array( 'deploy_marker' ) );
		self::assertSame( array( AB_MCP_Sync_Env::hashed( $name ), 'main.php' ), $here[0]['mains'], 'The rule of this site holds a main file.' );
		self::assertSame( array( AB_MCP_Sync_Env::hashed( $name ) ), $here[0]['active'] );
		self::assertTrue( AB_MCP_Sync_Env::shaped( $here[0] ) );
		$entry = AB_MCP_Sync_Env::compare( array( $here[0], self::whole() ), array( $here[0], self::whole() ) )['entries'][0];
		self::assertSame( 'equal', $entry['result'] );
		self::assertStringNotContainsString( 'EXAMPLE_SECRET', (string) json_encode( $entry ), 'Not in the report.' );
		// A main file the staging site holds: held on this site before it is stored.
		$held = AB_MCP_Sync_Env::held_names( array( $here[0] ) );
		self::assertSame( array( AB_MCP_Sync_Env::hashed( $name ) => 'credential_field' ), $held );
		$there = AB_MCP_Sync_Env::held_there( array( $line ), $held );
		self::assertSame( array( array( AB_MCP_Sync_Env::hashed( $name ), 'main.php' ), array( AB_MCP_Sync_Env::hashed( $name ) ) ), array( $there[0]['mains'], $there[0]['active'] ) );
		self::assertStringNotContainsString( 'EXAMPLE_SECRET', (string) json_encode( $there ) );
	}

	public function testALineOfThisSiteWhoseNameTheStagingSiteHoldsIsHeldBeforeItIsStored(): void {
		$name    = 'vault=EXAMPLE_SECRET.php';
		$table   = 'abenv_vault=EXAMPLE_SECRET';
		$staging = array(
			self::held_mu( $name ),
			self::plugin( '1' ),
			array( 'env' => 'table', 'held' => 'unreadable_name', 'ref' => AB_MCP_Sync_Env::hashed( $table ), 'rows' => 1, 'schema' => null ),
			array( 'env' => 'core', 'ref' => 'locale', 'value' => 'de_CH' ),
			self::unit( 'plugin', AB_MCP_Sync_Env::name( "\xffA" ) ),
		);
		$held = AB_MCP_Sync_Env::held_names( $staging );
		$want = array(
			AB_MCP_Sync_Env::hashed( $name )  => 'credential_field',
			AB_MCP_Sync_Env::hashed( $table ) => 'unreadable_name',
		);
		ksort( $want, SORT_STRING );
		self::assertSame( $want, $held, 'The names the staging site holds, by their SHA-256 with why, in one order.' );
		self::assertSame( $held, AB_MCP_Sync_Env::held_names( array_reverse( $staging ) ), 'Whatever the order of the lines; a name by its SHA-256 that is no text is held by nothing.' );
		$mu   = self::file_unit( 'mu_plugin', $name, 'a' );
		$live = array(
			$mu,
			array( 'ref' => 'other.php' ) + $mu,
			self::unit( 'plugin', $name ),
			array( 'env' => 'table', 'ref' => $table, 'rows' => 2, 'schema' => null ),
			array( 'env' => 'core', 'ref' => 'locale', 'value' => 'de_CH' ),
			self::held_mu( 'x=1.php' ),
			array( 'held' => 'unreadable_name' ) + self::held_mu( $name ),
		);
		$out = AB_MCP_Sync_Env::held_there( $live, $held );
		$want = array( 'held' => 'credential_field', 'ref' => AB_MCP_Sync_Env::hashed( $name ) ) + $mu;
		ksort( $want );
		self::assertSame( $want, $out[0], 'By its SHA-256 with why, before it is stored.' );
		self::assertSame( $live[1], $out[1], 'Another name stays as it is.' );
		self::assertSame( array( 'credential_field', AB_MCP_Sync_Env::hashed( $name ) ), array( $out[2]['held'], $out[2]['ref'] ), 'The same name of another kind as well.' );
		self::assertSame( array( 'unreadable_name', AB_MCP_Sync_Env::hashed( $table ) ), array( $out[3]['held'], $out[3]['ref'] ) );
		self::assertSame( array_slice( $live, 4 ), array_slice( $out, 4 ), 'No name of the site, or held here already (for its own reason): as it is.' );
		$odd     = "\xffvault=EXAMPLE_SECRET.php";
		$dropin  = array( 'bytes' => 1, 'env' => 'dropin', 'ref' => 'db.php', 'sha256' => null );
		$by_hash = array( 'ref' => AB_MCP_Sync_Env::name( $odd ) ) + $mu;
		$there   = array(
			AB_MCP_Sync_Env::hashed( $odd )     => 'unreadable_name',
			AB_MCP_Sync_Env::hashed( 'db.php' ) => 'credential_field',
		);
		$out = AB_MCP_Sync_Env::held_there( array( $by_hash, $dropin ), $there );
		self::assertSame( array( 'unreadable_name', AB_MCP_Sync_Env::hashed( $odd ) ), array( $out[0]['held'] ?? null, $out[0]['ref'] ), 'A name by its SHA-256 already, held by it.' );
		self::assertSame( $dropin, $out[1], 'A drop-in is no name of the site.' );
		foreach ( $out as $line ) {
			self::assertTrue( AB_MCP_Sync_Env::shaped( $line ), (string) json_encode( $line ) );
		}
		self::assertStringNotContainsString( 'EXAMPLE_SECRET', (string) json_encode( $out ) );
		self::assertSame( $live, AB_MCP_Sync_Env::held_there( $live, array() ), 'Nothing held there: as it is.' );
	}

	public function testAStateIsOnlyOneReadWrites(): void {
		$state = array(
			'after'    => array( hash( 'sha256', 'gf_form' ) ),
			'attached' => 0,
			'bytes'    => 0,
			'files'    => 0,
			'seq'      => 2,
			'skipped'  => 0,
			'step'     => 1,
			'walk'     => str_repeat( 'ab', 16 ),
		);
		self::assertTrue( AB_MCP_Sync_Env::state_shaped( $state ) );
		self::assertTrue( AB_MCP_Sync_Env::state_shaped( array( 'after' => array( str_repeat( 'a', 64 ), str_repeat( 'c', 64 ), str_repeat( 'b', 64 ) ) ) + $state ) );
		self::assertTrue( AB_MCP_Sync_Env::state_shaped( array( 'after' => null ) + $state ) );
		$wrong = array(
			array( 'seq', 0 ),
			array( 'step', count( AB_MCP_Sync_Env::STEPS ) ),
			array( 'step', -1 ),
			array( 'walk', 'x' ),
			array( 'after', '' ),
			array( 'after', 3 ),
			array( 'after', 'gf_form' ),
			array( 'after', str_repeat( 'a', 64 ) ),
			array( 'after', array() ),
			array( 'after', array( 'gf_form' ) ),
			array( 'after', array( '' ) ),
			array( 'after', array( str_repeat( 'a', 63 ) ) ),
			array( 'after', array( str_repeat( 'a', 64 ) . "\n" ) ),
			array( 'after', array( str_repeat( 'A', 64 ) ) ),
			array( 'after', array( 'sha256:' . str_repeat( 'a', 64 ) ) ),
			array( 'after', array( 'a' => str_repeat( 'a', 64 ) ) ),
			array( 'after', array( 1 => str_repeat( 'a', 64 ) ) ),
			array( 'after', array( str_repeat( 'a', 64 ), 'b' ) ),
			array( 'after', array( array( 'sha256' => str_repeat( 'a', 64 ) ) ) ),
			array( 'after', array( array( '~b' => 'AA==' ) ) ),
			array( 'files', -1 ),
			array( 'bytes', '1' ),
		);
		foreach ( $wrong as list( $field, $value ) ) {
			$bad           = $state;
			$bad[ $field ] = $value;
			self::assertFalse( AB_MCP_Sync_Env::state_shaped( $bad ), $field . ' ' . var_export( $value, true ) );
		}
		$more          = $state;
		$more['extra'] = 1;
		self::assertFalse( AB_MCP_Sync_Env::state_shaped( $more ) );
		self::assertFalse( AB_MCP_Sync_Env::state_shaped( 'state' ) );
		$read = AB_MCP_Sync_Env::read( array( 'step' => 1 ), 60 );
		self::assertInstanceOf( \WP_Error::class, $read );
		self::assertSame( 'ab_mcp_sync_env_state', $read->get_error_code() );
	}

	/* --------------------------------------------------------- compare */

	/** The list of tables, read whole. */
	private static function whole(): array {
		return array( 'complete' => true, 'count' => 0, 'env' => 'tables', 'ref' => 'tables' );
	}

	/** One entry of a comparison of one line on each side (null: none), the lists of tables whole on both. */
	private static function one( ?array $s, ?array $l, array $more_s = array(), array $more_l = array() ): array {
		$whole   = array( array( 'complete' => true, 'count' => 0, 'env' => 'tables', 'ref' => 'tables' ) );
		// The file lists of the attachments read whole on both sides, none in
		// a folder of a unit (a line of $more_* takes its place).
		$staging = array_merge( array( self::media( array() ) ), null === $s ? array() : array( $s ), $whole, $more_s );
		$live    = array_merge( array( self::media( array() ) ), null === $l ? array() : array( $l ), $whole, $more_l );
		$out     = AB_MCP_Sync_Env::compare( $staging, $live );
		self::assertCount( 1, $out['entries'], json_encode( $out['entries'] ) );
		return $out['entries'][0];
	}

	/** A plugin shop, its files by the hash $hash, its main file running or not ($active null: not read). */
	private static function plugin( string $version, $active = true, string $hash = 'a' ): array {
		return self::unit(
			'plugin',
			'shop',
			array(
				'active'  => null === $active ? null : ( $active ? array( 'main.php' ) : array() ),
				'hash'    => str_repeat( $hash, 64 ),
				'version' => $version,
			)
		);
	}

	private static function lock_of( array $entry ): array {
		return array( $entry['locks'][0]['key'], $entry['locks'][0]['stage'] );
	}

	public function testAPluginWithTheSameFilesAndMainFilesRunningIsEqualWithoutAPair(): void {
		$e = self::one( self::plugin( '2.0' ), self::plugin( '2.0' ) );
		self::assertSame( array( 'environment', 'plugin', 'shop', 'equal', 'none' ), array( $e['kind'], $e['subtype'], $e['ref'], $e['result'], $e['action'] ) );
		self::assertArrayNotHasKey( 'locks', $e, 'What is equal is not locked.' );
		self::assertArrayNotHasKey( 'contents', $e, 'Compared by contents, never «counted».' );
		self::assertSame( array( 'main.php' ), $e['staging']['active'] );
		self::assertSame( array(), array_intersect( array( 'hash', 'sha256', 'mtime' ), array_keys( $e['staging'] ) ), 'No hash in an entry.' );
		$e = self::one( self::plugin( '2.0' ), self::plugin( '1.9' ) );
		self::assertSame( 'equal', $e['result'], 'The version says nothing; the files do (Z1).' );
	}

	public function testAPluginWhoseFilesOrMainFilesRunningDifferDiffersWithThePart(): void {
		$e = self::one( self::plugin( '2.0' ), self::plugin( '2.0', true, 'b' ) );
		self::assertSame( array( 'differs', array( 'files' ), 'none' ), array( $e['result'], $e['differs'], $e['action'] ) );
		self::assertArrayNotHasKey( 'locks', $e, 'Z8b branch 5: without a pair nothing says which side changed; no lock of a stage, the way is the pair (its words).' );
		self::assertStringContainsString( 'until a person confirms a common base for its pair', $e['words'] );
		$e = self::one( self::plugin( '2.0', true ), self::plugin( '2.0', false ) );
		self::assertSame( array( 'differs', array( 'activation' ) ), array( $e['result'], $e['differs'] ), 'Only which main files run (F7).' );
		self::assertStringContainsString( 'It differs in which of its main files run', $e['words'] );
		$e = self::one( self::plugin( '2.0', true ), self::plugin( '1.0', false, 'b' ) );
		self::assertSame( array( 'files', 'activation' ), $e['differs'] );
	}

	public function testAUnitOnOneSideOnly(): void {
		$e = self::one( self::plugin( '2.0' ), null );
		self::assertSame( array( 'only_staging', 'create', null ), array( $e['result'], $e['action'], $e['live'] ), 'Z8b branch 5: a plugin only the staging site has is made here by the swap of the code (F5).' );
		self::assertArrayNotHasKey( 'locks', $e );
		$e = self::one( self::unit( 'theme', 't' ), null );
		self::assertSame( array( 'only_staging', 'create' ), array( $e['result'], $e['action'] ), 'A theme as well.' );
		$e = self::one( self::file_unit( 'mu_plugin', 'a.php' ), null );
		self::assertSame( array( 'only_staging', 'create' ), array( $e['result'], $e['action'] ), 'Z8b branch 7: a must-use file only the staging site has is made here as well (FILES, F2).' );
		self::assertArrayNotHasKey( 'locks', $e );
		$e = self::one( self::file_unit( 'font', 'inter.woff2' ), null );
		self::assertSame( array( 'only_staging', 'create' ), array( $e['result'], $e['action'] ), 'Z8b branch 8: a font file only the staging site has is made here as well, its words name the order of the two runs.' );
		self::assertStringContainsString( \AB_MCP_Sync_Decision::FONT_ORDER, $e['words'] );
		$choice = array( 'env' => 'theme_choice', 'ref' => 'theme_choice', 'stylesheet' => 'child', 'template' => 'parent' );
		$e      = self::one( $choice, null );
		self::assertSame( array( 'only_staging', 'locked', array( 'env:theme_choice', 'Z8b' ) ), array( $e['result'], $e['action'], self::lock_of( $e ) ), 'A unit of another kind (neither SWAPPED nor FILES), the theme that runs, only on staging stays locked with the lock of its kind.' );
		$e = self::one( null, self::plugin( '2.0' ) );
		self::assertSame( array( 'only_live', 'keep', null ), array( $e['result'], $e['action'], $e['staging'] ) );
		self::assertArrayNotHasKey( 'locks', $e );
	}

	/** The pair of the plugin shop, active, with bases (E2). */
	private static function shop_pair(): array {
		$act = \AB_MCP_Sync_Decision::part_hash( 'plugin', 'activation', self::plugin( '2.0', true ) );
		return array(
			'id'           => 7,
			'kind'         => 'plugin',
			'staging_ref'  => 'shop',
			'live_ref'     => 'shop',
			'state'        => 'active',
			'canon'        => \AB_MCP_Sync_Canon::VERSION,
			'base_live'    => str_repeat( 'a', 64 ),
			'base_staging' => str_repeat( 'a', 64 ),
			'base_extra'   => array( 'parts' => array( 'activation' => array( 'live' => $act, 'staging' => $act ) ) ),
		);
	}

	/** The entries of a comparison by subtype:ref, the lists of tables whole on both sides. */
	private static function judged( array $staging, array $live, array $pairs = array() ): array {
		$out = array();
		// The file lists of the attachments as in one(), a line of the case first.
		foreach ( AB_MCP_Sync_Env::compare( array_merge( array( self::media( array() ) ), $staging, array( self::whole() ) ), array_merge( array( self::media( array() ) ), $live, array( self::whole() ) ), $pairs )['entries'] as $entry ) {
			$out[ $entry['subtype'] . ':' . $entry['ref'] ] = $entry;
		}
		return $out;
	}

	public function testAUnitOnOneSideIsOnlyThereOnlyWhereThatSideReadItWholeWithoutALock(): void {
		// Codex round 1, B3: the side that has it, read whole and not locked,
		// before «only there» or «removed».
		$unread = array( 'complete' => false, 'hash' => null, 'cause' => 'unreadable', 'files' => 0, 'bytes' => 0 ) + self::plugin( '2.0' );
		$linked = array( 'hash' => null, 'lock' => 'code:link', 'cause' => 'link', 'files' => 0, 'bytes' => 0 ) + self::plugin( '2.0' );
		$extra  = array( 'hash' => null, 'lock' => 'code:live_extra', 'cause' => 'vcs', 'files' => 0, 'bytes' => 0 ) + self::plugin( '2.0' );
		foreach ( array( 'without a pair' => array(), 'with an active pair' => array( self::shop_pair() ) ) as $case => $pairs ) {
			$e = self::judged( array( $unread ), array(), $pairs )['plugin:shop'];
			self::assertSame( array( 'not_compared', 'none', array() ), array( $e['result'], $e['action'], array_column( $e['locks'] ?? array(), 'key' ) ), "Not read whole on staging, $case." );
			self::assertSame( 'It could not be read whole on the staging site (a folder or file of it could not be read).', $e['why'] );
			$e = self::judged( array(), array( $unread ), $pairs )['plugin:shop'];
			self::assertSame( array( 'not_compared', 'none' ), array( $e['result'], $e['action'] ), "Not read whole here, $case." );
			self::assertStringContainsString( 'on this site', $e['why'] );
			$e = self::judged( array( $linked ), array(), $pairs )['plugin:shop'];
			self::assertSame( array( 'not_compared', 'locked', array( 'code:link' ) ), array( $e['result'], $e['action'], array_column( $e['locks'], 'key' ) ), "A link on staging, $case: its lock, never «only on staging» or removed." );
			$e = self::judged( array(), array( $extra ), $pairs )['plugin:shop'];
			self::assertSame( array( 'not_compared', 'locked', array( 'code:live_extra' ) ), array( $e['result'], $e['action'], array_column( $e['locks'], 'key' ) ), "A folder .git here, $case." );
		}
		$whole = self::judged( array( self::plugin( '2.0' ) ), array(), array( self::shop_pair() ) )['plugin:shop'];
		self::assertSame( array( 'deleted_live', 'none' ), array( $whole['result'], $whole['action'] ), 'Read whole without a lock: removed here, as before.' );
		$whole = self::judged( array(), array( self::plugin( '2.0' ) ) )['plugin:shop'];
		self::assertSame( array( 'only_live', 'keep' ), array( $whole['result'], $whole['action'] ) );
	}

	public function testAUnitRemovedOnOneSideAndChangedOnTheOtherIsAConflictWithTheRemoval(): void {
		// GitHub-Codex on free#147, P2: the side that has it against its own
		// bases before «removed» (TABLE, rows 3, 7, 8 and 9).
		$pair = array( self::shop_pair() );
		$e    = self::judged( array( self::plugin( '2.1', true, 'b' ) ), array(), $pair )['plugin:shop'];
		self::assertSame( array( 'deleted_live_changed_staging', 'keep', array( 'files' => 'deleted_live_changed_staging', 'activation' => 'deleted_live' ) ), array( $e['result'], $e['action'], $e['parts'] ), 'Removed here, its files changed on staging (row 9).' );
		self::assertStringContainsString( 'a conflict', $e['words'] );
		$e = self::judged( array(), array( self::plugin( '2.0', false ) ), $pair )['plugin:shop'];
		self::assertSame( array( 'deleted_against_changed_live', 'keep', array( 'files' => 'deleted_on_staging', 'activation' => 'deleted_against_changed_live' ) ), array( $e['result'], $e['action'], $e['parts'] ), 'Removed on staging, deactivated here (row 7).' );
		self::assertArrayNotHasKey( 'locks', $e );
		$e = self::judged( array(), array( self::plugin( '2.0' ) ), $pair )['plugin:shop'];
		self::assertSame( array( 'deleted_on_staging', 'remove', array() ), array( $e['result'], $e['action'], array_column( $e['locks'] ?? array(), 'key' ) ), 'Removed on staging, unchanged here (row 3): removed here as well (Z8b branch 6, T6-F2-3).' );
		$e = self::judged( array( self::plugin( '2.0' ) ), array(), $pair )['plugin:shop'];
		self::assertSame( array( 'deleted_live', 'none' ), array( $e['result'], $e['action'] ), 'Removed here, unchanged on staging (row 8).' );
		// Each side against the base of that side: bases that differ by side.
		$apart                    = $pair;
		$apart[0]['base_live']    = str_repeat( 'c', 64 );
		$apart[0]['base_staging'] = str_repeat( 'a', 64 );
		self::assertSame( 'deleted_live', self::judged( array( self::plugin( '2.0', true, 'a' ) ), array(), $apart )['plugin:shop']['result'], 'Staging as its own base: unchanged.' );
		self::assertSame( 'deleted_on_staging', self::judged( array(), array( self::plugin( '2.0', true, 'c' ) ), $apart )['plugin:shop']['result'], 'This site as its own base: unchanged.' );
		$old            = $pair;
		$old[0]['canon'] = 'canon/0';
		self::assertStringContainsString( 'version canon/0', self::judged( array( self::plugin( '2.0' ) ), array(), $old )['plugin:shop']['why'], 'Bases of another version: not compared.' );
		$none = $pair;
		unset( $none[0]['base_extra'] );
		self::assertSame( 'Its pair holds no base of the part activation.', self::judged( array( self::plugin( '2.0' ) ), array(), $none )['plugin:shop']['why'] );
		self::assertSame( 'Which main files run could not be read on the staging site.', self::judged( array( self::plugin( '2.0', null ) ), array(), $pair )['plugin:shop']['why'] );
	}

	public function testAPartOfAPairWithoutABaseIsOpenAndTheOtherPartsAreJudgedByTheirOwn(): void {
		// Z8b branch 2b, Behebung 1, A1: a pair confirmed part by part; a part
		// without a base yet is open (not known which side changed it, nothing
		// of it taken over), and outranks a part kept apart or equal.
		$open = self::shop_pair();
		unset( $open['base_extra'] );
		$e = self::judged( array( self::plugin( '2.0' ) ), array( self::plugin( '2.0' ) ), array( $open ) )['plugin:shop'];
		self::assertSame( array( 'open', 'none', array( 'files' => 'equal', 'activation' => 'open' ) ), array( $e['result'], $e['action'], $e['parts'] ) );
		self::assertStringContainsString( 'no base yet', $e['words'] );
		$apart                 = $open;
		$apart['base_staging'] = str_repeat( 'b', 64 );
		$e                     = self::judged( array( self::plugin( '2.0', true, 'b' ) ), array( self::plugin( '2.0' ) ), array( $apart ) )['plugin:shop'];
		self::assertSame( array( 'open', array( 'files' => 'kept_apart', 'activation' => 'open' ) ), array( $e['result'], $e['parts'] ), 'Open before kept apart.' );
		$files                 = self::shop_pair();
		$files['base_live']    = \AB_MCP_Sync_Pairs::OPEN;
		$files['base_staging'] = \AB_MCP_Sync_Pairs::OPEN;
		$e                     = self::judged( array( self::plugin( '2.0', true, 'b' ) ), array( self::plugin( '2.0' ) ), array( $files ) )['plugin:shop'];
		self::assertSame( array( 'open', array( 'files' => 'open', 'activation' => 'equal' ) ), array( $e['result'], $e['parts'] ), 'The files open (OPEN in the columns): no base.' );
	}

	public function testAnActivePairOfAUnitIsProposedAgainWhereADecisionWaitsOrCanChange(): void {
		// Z8b branch 2b, Behebung 1, A1: an active pair whose part waits for a
		// decision of a person (open, kept apart, changed here, changed alike,
		// a conflict) or holds one that can change (live_base, so changed on
		// staging) is proposed again, part by part with the states of its
		// parts; any other is counted as paired.
		require_once dirname( __DIR__ ) . '/includes/sync/class-sync-unit-proposal.php';
		$pair  = self::shop_pair();
		$open  = $pair;
		unset( $open['base_extra'] );
		$apart                 = $pair;
		$apart['base_staging'] = str_repeat( 'b', 64 );
		$by_b                  = $pair + array();
		$by_b['base_extra']['modes'] = array( 'files' => 'live_base' );
		$by_eq                 = $pair;
		$by_eq['base_extra']['modes'] = array( 'files' => 'equal' );
		$cases = array(
			'open'                      => array( $open, 'a', 'a', array( 'files' => 'equal', 'activation' => 'open' ) ),
			'kept apart'                => array( $apart, 'b', 'a', array( 'files' => 'kept_apart', 'activation' => 'equal' ) ),
			'a conflict'                => array( $pair, 'b', 'c', array( 'files' => 'conflict', 'activation' => 'equal' ) ),
			'changed here'              => array( $pair, 'a', 'c', array( 'files' => 'changed_live', 'activation' => 'equal' ) ),
			'changed alike'             => array( $pair, 'b', 'b', array( 'files' => 'changed_alike', 'activation' => 'equal' ) ),
			'changed on staging by b'   => array( $by_b, 'b', 'a', array( 'files' => 'changed_on_staging', 'activation' => 'equal' ) ),
			'changed on staging, equal' => array( $by_eq, 'b', 'a', null ),
			'unchanged'                 => array( $pair, 'a', 'a', null ),
		);
		foreach ( $cases as $case => list( $p, $s, $l, $states ) ) {
			$out = \AB_MCP_Sync_Unit_Proposal::entries( array( self::plugin( '2.0', true, $s ), self::whole() ), array( self::plugin( '2.0', true, $l ), self::whole() ), array( $p ) );
			if ( null === $states ) {
				self::assertSame( array( array(), 1 ), array( $out['entries'], $out['paired'] ), $case . ': paired, not proposed again.' );
				continue;
			}
			self::assertSame( 0, $out['paired'], $case );
			self::assertCount( 1, $out['entries'], $case );
			self::assertSame( array( 'realign', 7, $states ), array( $out['entries'][0]['category'], $out['entries'][0]['pair']['id'], $out['entries'][0]['states'] ), $case );
		}
	}

	public function testAUnitWhoseFolderTheOtherSideDidNotListWholeIsNotCompared(): void {
		// Codex round 1, B4 (V1 of the pre-check): a folder of units a side
		// could not list says so, and a unit the other side has there is not
		// taken as only there, nor as removed.
		$root = self::unit( 'plugin', '*', array( 'form' => 'root', 'complete' => false, 'hash' => null, 'files' => 0, 'bytes' => 0, 'mains' => null, 'active' => null, 'version' => null, 'cause' => 'unreadable' ) );
		foreach ( array( 'without a pair' => array(), 'with an active pair' => array( self::shop_pair() ) ) as $case => $pairs ) {
			$all = self::judged( array( $root ), array( self::plugin( '2.0' ) ), $pairs );
			self::assertSame( array( 'not_compared', 'none' ), array( $all['plugin:shop']['result'], $all['plugin:shop']['action'] ), "The plugins of staging not listed, $case." );
			self::assertSame( 'Whether it is on the staging site is not known: the folder it would lie in could not be read whole there (a folder or file of it could not be read).', $all['plugin:shop']['why'] );
			self::assertSame( 'not_compared', $all['plugin:*']['result'], 'The folder itself says so.' );
			$all = self::judged( array( self::plugin( '2.0' ) ), array( $root ), $pairs );
			self::assertSame( array( 'not_compared', 'none' ), array( $all['plugin:shop']['result'], $all['plugin:shop']['action'] ), "The plugins here not listed, $case." );
			self::assertStringContainsString( 'on this site is not known', $all['plugin:shop']['why'] );
		}
		$moved = array( 'cause' => 'moved' ) + $root;
		self::assertStringContainsString( 'is gone since', self::judged( array( $moved ), array( self::plugin( '2.0' ) ) )['plugin:shop']['why'], 'Not listed to its end: the same.' );
		// A folder below a root of files that could not be read: the units
		// below it, and only those.
		$folder = self::unit( 'upload', '2024/05', array( 'form' => 'other', 'complete' => false, 'hash' => null, 'files' => 0, 'bytes' => 0, 'cause' => 'unreadable' ) );
		$all    = self::judged( array( $folder ), array( self::file_unit( 'upload', '2024/05/a.jpg' ), self::file_unit( 'upload', '2024/055.jpg' ), self::file_unit( 'upload', '2025/01/b.jpg' ), self::file_unit( 'upload', '2026/2024/05/c.jpg' ) ) );
		self::assertSame( 'not_compared', $all['upload:2024/05/a.jpg']['result'] );
		self::assertSame( array( 'only_live', 'only_live', 'only_live' ), array( $all['upload:2024/055.jpg']['result'], $all['upload:2025/01/b.jpg']['result'], $all['upload:2026/2024/05/c.jpg']['result'] ), 'Beside the folder, or its name further down: listed whole.' );
		self::assertSame( array( 'not_compared', 'none' ), array( $all['upload:2024/05']['result'], $all['upload:2024/05']['action'] ), 'The folder itself: not only on staging (B3).' );
	}

	public function testEveryPathOfAUnitIsInTheReportInPagesOfAHundred(): void {
		// Codex round 1, B5: past MAX_PATHS a list goes on in entries of their
		// own right after the entry, every path in its order.
		$c       = str_repeat( 'c', 64 );
		$d       = str_repeat( 'd', 64 );
		$s_files = array( array( 'main.php', 3, $c, 1 ) );
		$l_files = array( array( 'main.php', 3, $d, 1 ) );
		for ( $i = 1; $i <= 250; $i++ ) {
			$s_files[] = array( sprintf( 'new/%03d.php', $i ), 3, $c, 1 );
		}
		for ( $i = 1; $i <= 101; $i++ ) {
			$l_files[] = array( sprintf( 'data/%03d.csv', $i ), 3, $c, 1 );
		}
		usort( $s_files, static fn( $a, $b ) => strcmp( $a[0], $b[0] ) );
		usort( $l_files, static fn( $a, $b ) => strcmp( $a[0], $b[0] ) );
		$lines = static function ( array $line, array $files ): array {
			$line['files'] = count( $files );
			$out           = array( $line );
			foreach ( array_chunk( $files, AB_MCP_Sync_Env::PER_LINE ) as $i => $chunk ) {
				$out[] = array( 'entries' => $chunk, 'env' => 'entries', 'ref' => 'plugin:shop#' . ( $i + 1 ), 'seq' => $i + 1, 'unit' => 'plugin:shop' );
			}
			return $out;
		};
		$out = AB_MCP_Sync_Env::compare(
			array_merge( $lines( self::plugin( '2.0', true, 'a' ), $s_files ), array( self::whole() ) ),
			array_merge( $lines( self::plugin( '2.0', true, 'b' ), $l_files ), array( self::whole() ) )
		);
		$e = $out['entries'][0];
		self::assertSame( array( 'differs', 'none' ), array( $e['result'], $e['action'] ) );
		self::assertSame( array( 250, 101, 1, 3 ), array( $e['paths']['only_staging_count'], $e['paths']['only_live_count'], $e['paths']['differs_count'], $e['paths']['more'] ) );
		self::assertSame( array( 100, 100, 1 ), array( count( $e['paths']['only_staging'] ), count( $e['paths']['only_live'] ), count( $e['paths']['differs'] ) ), 'A hundred a list in the entry.' );
		self::assertStringContainsString( 'in the entries right after this one', $e['words'] );
		self::assertCount( 4, $out['entries'], 'The entry and its three entries of further paths.' );
		$more = array_slice( $out['entries'], 1 );
		self::assertSame( array( array( 'only_live', 101, 1 ), array( 'only_staging', 101, 100 ), array( 'only_staging', 201, 50 ) ), array_map( static fn( $m ) => array( $m['paths']['list'], $m['paths']['from'], count( $m['paths']['paths'] ) ), $more ) );
		foreach ( $more as $m ) {
			self::assertSame( array( 'environment', 'plugin', 'shop', 'more_paths', 'none' ), array( $m['kind'], $m['subtype'], $m['ref'], $m['result'], $m['action'] ) );
			self::assertArrayNotHasKey( 'locks', $m );
		}
		$every = array_merge( $e['paths']['only_staging'], $more[1]['paths']['paths'], $more[2]['paths']['paths'] );
		self::assertSame( array_values( array_filter( array_column( $s_files, 0 ), static fn( $p ) => 0 === strpos( $p, 'new/' ) ) ), $every, 'Every path only on staging, in its order, none twice.' );
		self::assertSame( array_column( array_slice( $l_files, 0, 101 ), 0 ), array_merge( $e['paths']['only_live'], $more[0]['paths']['paths'] ) );
		self::assertSame( array( 'differs' => 1, 'more_paths' => 3 ), $out['counts']['results'] );
		// At the limit: no entry of further paths.
		$out = AB_MCP_Sync_Env::compare(
			array_merge( $lines( self::plugin( '2.0', true, 'a' ), array_slice( $s_files, 0, 101 ) ), array( self::whole() ) ),
			array_merge( $lines( self::plugin( '2.0', true, 'b' ), array( array( 'main.php', 3, $d, 1 ) ) ), array( self::whole() ) )
		);
		self::assertCount( 1, $out['entries'] );
		self::assertArrayNotHasKey( 'more', $out['entries'][0]['paths'] );
		self::assertSame( 100, count( $out['entries'][0]['paths']['only_staging'] ) );
	}

	public function testAUnitNotReadWholeIsNotComparedWithWhy(): void {
		$e = self::one( self::plugin( '2.0', null ), self::plugin( '2.0' ) );
		self::assertSame( 'not_compared', $e['result'] );
		self::assertStringContainsString( 'the staging site', $e['why'] );
		$e = self::one( self::plugin( '2.0' ), array( 'complete' => false, 'hash' => null, 'cause' => 'changed' ) + self::plugin( '2.0' ) );
		self::assertSame( 'not_compared', $e['result'] );
		self::assertStringContainsString( 'this site', $e['why'] );
		self::assertStringContainsString( 'changed while it was read', $e['why'] );
		$e = self::one( array( 'complete' => false, 'hash' => null, 'cause' => 'too_large' ) + self::plugin( '2.0' ), self::plugin( '2.0' ) );
		self::assertStringContainsString( 'within one call', $e['why'], 'Too large for the hash of one call (F38).' );
		$core = array( 'env' => 'core', 'ref' => 'wordpress', 'value' => null );
		self::assertSame( 'not_compared', self::one( $core, $core )['result'], 'Two unread versions are not the same version.' );
		$root = self::unit( 'language', '*', array( 'form' => 'root', 'complete' => false, 'hash' => null, 'files' => 0, 'bytes' => 0, 'cause' => 'by_code' ) );
		$e    = self::one( $root, null );
		self::assertSame( array( 'not_compared', 'none' ), array( $e['result'], $e['action'] ) );
		self::assertStringContainsString( 'code decides', $e['why'] );
	}

	public function testAUnitThatHoldsWhatNoManifestHoldsIsLockedNeverCompared(): void {
		$extra = self::unit( 'plugin', 'shop', array( 'hash' => null, 'lock' => 'code:live_extra', 'cause' => 'vcs', 'files' => 0, 'bytes' => 0 ) );
		$e     = self::one( self::plugin( '2.0' ), $extra );
		self::assertSame( array( 'not_compared', 'locked', array( 'code:live_extra', 'Z8' ) ), array( $e['result'], $e['action'], self::lock_of( $e ) ) );
		$link = array( 'lock' => 'code:link', 'cause' => 'link' ) + $extra;
		$e    = self::one( $link, self::plugin( '2.0' ) );
		self::assertSame( array( 'code:link', 'Z8' ), self::lock_of( $e ) );
		$root = self::unit( 'theme', 'elsewhere', array( 'form' => 'other', 'hash' => null, 'lock' => 'code:theme_root', 'cause' => 'theme_root' ) );
		$e    = self::one( $root, $root );
		self::assertSame( array( 'locked', array( 'code:theme_root', 'Z8' ) ), array( $e['action'], self::lock_of( $e ) ), 'A theme of a further root (E2).' );
	}

	public function testAlphaBridgeItselfIsShownByItsVersionNeverTakenOver(): void {
		$own = self::unit( 'plugin', 'alphabridge-mcp', array( 'form' => 'own', 'own' => true, 'hash' => null, 'version' => '4.19.0', 'files' => 0, 'bytes' => 0 ) );
		$e   = self::one( $own, $own );
		self::assertSame( array( 'same_value', 'none' ), array( $e['result'], $e['action'] ) );
		$e = self::one( $own, array( 'version' => '4.18.0' ) + $own );
		self::assertSame( array( 'own_differs', 'locked', array( 'code:own', 'Z8' ) ), array( $e['result'], $e['action'], self::lock_of( $e ) ) );
		self::assertStringContainsString( 'same version of AlphaBridge', $e['locks'][0]['reason'] );
		$e = self::one( $own, null );
		self::assertSame( array( 'only_staging', 'locked', array( 'code:own', 'Z8' ) ), array( $e['result'], $e['action'], self::lock_of( $e ) ), 'On staging only (Pro there, not here): never created here either.' );
		self::assertCount( 1, $e['locks'], 'No lock of a takeover beside it.' );
		// GitHub-Codex on ed1e512: a version not read is never the same.
		$unknown = self::unit( 'mu_plugin', 'alphabridge-mcp', array( 'form' => 'own', 'own' => true, 'hash' => null, 'version' => null, 'files' => 0, 'bytes' => 0 ) );
		$e       = self::one( $unknown, $unknown );
		self::assertSame( array( 'not_compared', 'locked', array( 'code:own', 'Z8' ) ), array( $e['result'], $e['action'], self::lock_of( $e ) ), 'Both versions not read: not «the same».' );
		self::assertSame( 'The version of AlphaBridge itself could not be read on the staging site: it is not compared, and never taken over.', $e['why'] );
		$known = array( 'version' => '4.19.0' ) + $unknown;
		self::assertSame( 'not_compared', self::one( $known, $unknown )['result'], 'One not read.' );
		self::assertStringContainsString( 'on this site', self::one( $known, $unknown )['why'] );
		self::assertSame( 'same_value', self::one( $known, $known )['result'], 'Both read, the same.' );
	}

	public function testAFolderPluginWhoseMainFileHasItsNameRunsByItsFullReference(): void {
		// GitHub-Codex on f25da74: a folder loader.php with its main file
		// loader.php runs as loader.php/loader.php in active_plugins; a plugin
		// of one file by its own name.
		$this->file( 'plugins/loader.php/loader.php', "<?php\n/*\n * Plugin Name: Loader\n * Version: 1.0\n */\n" );
		$this->file( 'plugins/solo.php', "<?php\n/*\n * Plugin Name: Solo\n */\n" );
		$dir   = $this->dir . '/plugins';
		$lines = new \ReflectionMethod( AB_MCP_Sync_Env::class, 'unit_lines' );
		$line  = static function ( string $name, array $active ) use ( $dir, $lines ): array {
			$read = array( 'own' => false ) + \AB_MCP_Sync_File_Manifest::unit( $dir, $name, 'live', INF, true, 'plugin' );
			return $lines->invoke( null, 'plugin', $name, $read, array( 'mains' => AB_MCP_Sync_Env::plugin_files( $dir ), 'active' => $active ) )[0];
		};
		$runs = $line( 'loader.php', array( 'solo.php', 'loader.php/loader.php' ) );
		self::assertSame( array( 'folder', array( 'loader.php' ), array( 'loader.php' ), '1.0' ), array( $runs['form'], $runs['mains'], $runs['active'], $runs['version'] ), 'Its main file runs.' );
		$off = $line( 'loader.php', array( 'loader.php' ) );
		self::assertSame( array(), $off['active'], 'loader.php alone is no file of this folder.' );
		self::assertSame( array( array( 'solo.php' ), array( 'solo.php' ) ), array( $line( 'solo.php', array( 'solo.php' ) )['active'], $line( 'solo.php', array( 'solo.php' ) )['mains'] ), 'A plugin of one file by its own name.' );
		self::assertSame( array(), $line( 'solo.php', array( 'loader.php/loader.php' ) )['active'] );
		$e = self::one( $runs, $off );
		self::assertSame( array( 'differs', array( 'activation' ) ), array( $e['result'], $e['differs'] ), 'Running on one site, not on the other: never equal.' );
	}

	/**
	 * Prüft: Z8b limit 6 (Free). The line of a plugin carries requires: the
	 * plugins its main files name in their header Requires Plugins, each
	 * slug as WordPress takes it (lower case letters and digits in words
	 * joined by single hyphens), each once and sorted; [] where none names one; null where a head of
	 * them was not read whole, and in the line of any other kind. A line
	 * without the field (of a version before) is taken, as one without
	 * update_uri; the field of another type is no line.
	 * Sonst: before a run Pro knows the plugins the version of the staging
	 * site needs only from a package, never for a unit from wordpress.org,
	 * and activates an extension before its base plugin.
	 */
	public function testTheLineOfAPluginCarriesThePluginsItsMainFilesRequire(): void {
		$this->file( 'plugins/ext/ext.php', "<?php\n/*\n * Plugin Name: Ext\n * Requires Plugins: Basis, woo-commerce , basis, bad slug, -x,\n */\n" );
		$this->file( 'plugins/ext/more.php', "<?php\n/*\n * Plugin Name: More\n * Requires Plugins: alpha\n */\n" );
		$this->file( 'plugins/solo.php', "<?php\n/*\n * Plugin Name: Solo\n */\n" );
		$this->file( 'themes/t/style.css', "/*\nTheme Name: T\nRequires Plugins: basis\n*/" );
		$dir   = $this->dir . '/plugins';
		$mains = AB_MCP_Sync_Env::plugin_files( $dir );
		$ctx   = array(
			'mains'    => $mains,
			'active'   => array(),
			'requires' => AB_MCP_Sync_Env::requires_of( $dir, array_keys( $mains ) ),
		);
		$lines = new \ReflectionMethod( AB_MCP_Sync_Env::class, 'unit_lines' );
		$line  = static function ( string $kind, string $base, string $name, array $ctx ) use ( $lines ): array {
			$read = array( 'own' => false ) + \AB_MCP_Sync_File_Manifest::unit( $base, $name, 'live', INF, true, $kind );
			return $lines->invoke( null, $kind, $name, $read, $ctx )[0];
		};
		self::assertSame( array( 'alpha', 'basis', 'woo-commerce' ), $line( 'plugin', $dir, 'ext', $ctx )['requires'], 'Every main file, each slug once and sorted; what WordPress takes for no slug left out (Basis, bad slug, -x).' );
		self::assertSame( array(), $line( 'plugin', $dir, 'solo.php', $ctx )['requires'], 'None named.' );
		$less                                  = $ctx;
		$less['requires']['ext/more.php'] = null;
		self::assertNull( $line( 'plugin', $dir, 'ext', $less )['requires'], 'A head not read whole: not known, never none.' );
		unset( $less['requires'] );
		self::assertNull( $line( 'plugin', $dir, 'ext', $less )['requires'], 'Not read at all: not known.' );
		self::assertNull( $line( 'theme', $this->dir . '/themes', 't', array( 'versions' => array( 't' => null ) ) )['requires'], 'A theme: not read.' );
		self::assertTrue( AB_MCP_Sync_Env::shaped( $line( 'plugin', $dir, 'ext', $ctx ) + array( 'env' => 'plugin' ) ), 'The line as it is read has its shape.' );
		$plugin = self::unit( 'plugin', 'ext' );
		self::assertArrayNotHasKey( 'requires', $plugin );
		self::assertTrue( AB_MCP_Sync_Env::shaped( $plugin ), 'Without the field (a version before): taken.' );
		self::assertTrue( AB_MCP_Sync_Env::shaped( array( 'requires' => array( 'basis' ) ) + $plugin ) );
		self::assertTrue( AB_MCP_Sync_Env::shaped( array( 'requires' => null ) + $plugin ) );
		self::assertFalse( AB_MCP_Sync_Env::shaped( array( 'requires' => 'basis' ) + $plugin ), 'Of another type: no line.' );
		self::assertFalse( AB_MCP_Sync_Env::shaped( array( 'requires' => array( '' ) ) + $plugin ) );
	}

	public function testAFolderReadWholeWithoutAFileShowsTheFilesOfTheOtherSideAsOnlyThere(): void {
		// GitHub-Codex on f25da74: a must-use folder empty on staging, with
		// removed.php here: the report names the file, not only «differs».
		$c     = str_repeat( 'c', 64 );
		$empty = self::unit( 'mu_plugin', 'tools', array( 'files' => 0, 'bytes' => 0, 'hash' => str_repeat( 'e', 64 ) ) );
		$full  = self::unit( 'mu_plugin', 'tools', array( 'files' => 1, 'bytes' => 3, 'hash' => str_repeat( 'f', 64 ) ) );
		$of    = array( 'entries' => array( array( 'removed.php', 3, $c, 1 ) ), 'env' => 'entries', 'ref' => 'mu_plugin:tools#1', 'seq' => 1, 'unit' => 'mu_plugin:tools' );
		$e     = self::one( $empty, $full, array(), array( $of ) );
		self::assertSame( array( 'differs', array( 'files' ) ), array( $e['result'], $e['differs'] ) );
		self::assertSame(
			array(
				'differs'            => array(),
				'differs_count'      => 0,
				'only_live'          => array( 'removed.php' ),
				'only_live_count'    => 1,
				'only_staging'       => array(),
				'only_staging_count' => 0,
			),
			$e['paths'],
			'Only here, by its name and count.'
		);
		$e = self::one( $full, $empty, array( $of ) );
		self::assertSame( array( array( 'removed.php' ), 1 ), array( $e['paths']['only_staging'], $e['paths']['only_staging_count'] ), 'Only on staging, the other way round.' );
		// Only a folder read whole without a file, not locked nor held, has
		// an empty manifest; a line of entries of it after all is no manifest.
		$entries = new \ReflectionMethod( AB_MCP_Sync_Env::class, 'entries_of' );
		$files   = static function ( array $line, array $more = array() ) use ( $entries ): ?array {
			return $entries->invoke( null, array_merge( array( $line ), $more ), array( 'mu_plugin' => array( 'tools' => $line ) ) )['mu_plugin:tools'] ?? null;
		};
		self::assertSame( array(), $files( $empty ), 'Empty, read whole.' );
		foreach (
			array(
				'a file'          => array( 'form' => 'file' ),
				'not read whole'  => array( 'complete' => false ),
				'without a hash'  => array( 'hash' => null ),
				'locked'          => array( 'lock' => 'code:live_extra' ),
				'held'            => array( 'held' => 'credential' ),
				'with files'      => array( 'files' => 2 ),
			) as $why => $over
		) {
			self::assertNull( $files( array_replace( $empty, $over ) ), $why . ': no manifest.' );
		}
		self::assertNull( $files( $empty, array( $of ) ), 'A line of entries of it after all: no manifest (fail closed).' );
	}

	public function testThePathsOfAUnitWhoseFilesDifferAreShownNeverByMtime(): void {
		$s = self::plugin( '2.0', true, 'a' );
		$l = self::plugin( '2.0', true, 'b' );
		$entries = static function ( string $side, array $list ): array {
			return array( 'entries' => $list, 'env' => 'entries', 'ref' => 'plugin:shop#1', 'seq' => 1, 'unit' => 'plugin:shop' );
		};
		$c = str_repeat( 'c', 64 );
		$d = str_repeat( 'd', 64 );
		$s['files'] = 3;
		$l['files'] = 3;
		$out = AB_MCP_Sync_Env::compare(
			array( $s, $entries( 's', array( array( 'main.php', 3, $c, 1 ), array( 'new.php', 3, $c, 1 ), array( 'same.php', 3, $c, 1 ) ) ), self::whole() ),
			array( $l, $entries( 'l', array( array( 'data/export.csv', 3, $c, 9 ), array( 'main.php', 3, $d, 1 ), array( 'same.php', 3, $c, 9 ) ) ), self::whole() )
		);
		self::assertCount( 1, $out['entries'], 'The entries of a unit are no entry of their own.' );
		$e = $out['entries'][0];
		self::assertSame(
			array(
				'differs'            => array( 'main.php' ),
				'differs_count'      => 1,
				'only_live'          => array( 'data/export.csv' ),
				'only_live_count'    => 1,
				'only_staging'       => array( 'new.php' ),
				'only_staging_count' => 1,
			),
			$e['paths'],
			'same.php with another mtime is the same file.'
		);
		self::assertStringContainsString( 'into the backup', $e['words'], 'A path not in the new version (F47).' );
		$l['files'] = 4;
		$out        = AB_MCP_Sync_Env::compare(
			array( $s, $entries( 's', array( array( 'main.php', 3, $c, 1 ), array( 'new.php', 3, $c, 1 ), array( 'same.php', 3, $c, 1 ) ) ), self::whole() ),
			array( $l, $entries( 'l', array( array( 'data/export.csv', 3, $c, 9 ), array( 'main.php', 3, $d, 1 ), array( 'same.php', 3, $c, 9 ) ) ), self::whole() )
		);
		self::assertArrayNotHasKey( 'paths', $out['entries'][0], 'Not every file of a side at hand: no paths (fail closed).' );
	}

	/**
	 * Prüft (umgestellt, Z8b limit 13): with a pair and a base of its files,
	 * a plugin or theme whose files changed on both sides is a choice of a
	 * person (choose, its choices, no lock) where the entrance of the
	 * planning of the code is here; with its main files that run in
	 * conflict as well, locked with code:live_changed as before; without a
	 * pair, no choice.
	 * Sonst: a plugin that writes into its own folder is updated by hand only.
	 */
	public function testThePartsOfAUnitWithAPairAreJudgedEachAgainstItsOwnBase(): void {
		require_once dirname( __DIR__ ) . '/includes/sync/class-sync-push.php';
		\AB_MCP_Sync_Push::admit_code( SyncEnvTrialPlan::class );
		$base  = str_repeat( 'a', 64 );
		$act   = \AB_MCP_Sync_Decision::part_hash( 'plugin', 'activation', self::plugin( '2.0', true ) );
		$pair  = array(
			'id'           => 7,
			'kind'         => 'plugin',
			'staging_ref'  => 'shop',
			'live_ref'     => 'shop',
			'state'        => 'active',
			'canon'        => \AB_MCP_Sync_Canon::VERSION,
			'base_live'    => $base,
			'base_staging' => $base,
			'base_extra'   => array( 'parts' => array( 'activation' => array( 'live' => $act, 'staging' => $act ) ) ),
		);
		$judge = static function ( array $s, array $l ) use ( $pair ): array {
			return AB_MCP_Sync_Env::compare( array( $s, self::whole() ), array( $l, self::whole() ), array( $pair ) )['entries'][0];
		};
		$e = $judge( self::plugin( '2.0' ), self::plugin( '2.0' ) );
		self::assertSame( array( 'equal', array( 'files' => 'equal', 'activation' => 'equal' ), 7 ), array( $e['result'], $e['parts'], $e['pair']['id'] ) );
		$e = $judge( self::plugin( '2.1', true, 'b' ), self::plugin( '2.0' ) );
		self::assertSame( array( 'changed_on_staging', 'take_over' ), array( $e['result'], $e['action'] ), 'Z8b branch 5: the files changed on staging and unchanged here are what the swap takes over.' );
		self::assertArrayNotHasKey( 'locks', $e );
		$e = $judge( self::plugin( '2.0' ), self::plugin( '2.0', true, 'b' ) );
		self::assertSame( array( 'changed_live', 'keep' ), array( $e['result'], $e['action'] ) );
		// Z8b limit 13: the files changed on both sides, with a pair and a
		// base of its files: a person chooses (staging_wins goes into a run
		// of the code), no code:live_changed.
		$e = $judge( self::plugin( '2.1', true, 'b' ), self::plugin( '2.0', true, 'c' ) );
		self::assertSame( array( 'conflict', 'choose', array( 'staging_wins', 'keep_live', 'leave_open' ) ), array( $e['result'], $e['action'], $e['choices'] ?? null ), 'Changed on both sides, with its pair and base: the choice «staging wins» (limit 13).' );
		self::assertArrayNotHasKey( 'locks', $e, 'No code:live_changed, and no lock of the kind.' );
		$e = $judge( self::plugin( '2.1', true, 'b' ), self::plugin( '2.0', false ) );
		self::assertSame( array( 'files' => 'changed_on_staging', 'activation' => 'changed_live' ), $e['parts'], 'Each part against its own base (E2, F51).' );
		self::assertSame( array( 'changed_on_staging', 'take_over' ), array( $e['result'], $e['action'] ), 'The files go over; which main files run stays as this site has it.' );
		self::assertArrayNotHasKey( 'locks', $e, 'No conflict of the files: no code:live_changed, and no lock of the kind.' );
		// Only which main files run changed on staging: a step of its own,
		// switch (Z8b branch 6, T6-F2-1).
		$e = $judge( self::plugin( '2.0', false ), self::plugin( '2.0' ) );
		self::assertSame( array( 'files' => 'equal', 'activation' => 'changed_on_staging' ), $e['parts'] );
		self::assertSame( array( 'changed_on_staging', 'switch' ), array( $e['result'], $e['action'] ) );
		self::assertArrayNotHasKey( 'locks', $e );
		// The files changed on staging, the main files running in conflict:
		// nothing of the unit is taken over while a part of it is in conflict.
		$conflict                                     = $pair;
		$conflict['base_extra']['parts']['activation'] = array( 'live' => str_repeat( 'e', 64 ), 'staging' => str_repeat( 'f', 64 ) );
		$e = AB_MCP_Sync_Env::compare( array( self::plugin( '2.1', true, 'b' ), self::whole() ), array( self::plugin( '2.0', false ), self::whole() ), array( $conflict ) )['entries'][0];
		self::assertSame( array( 'files' => 'changed_on_staging', 'activation' => 'conflict' ), $e['parts'] );
		self::assertSame( array( 'conflict', 'locked', array( 'env:plugin', 'Z8b' ) ), array( $e['result'], $e['action'], self::lock_of( $e ) ) );
		// Limit 13: its files in conflict as well, while the main files that
		// run are in conflict: no choice, locked as before (code:live_changed
		// with its way); without a pair nothing says which side changed, so
		// there is no choice either.
		$e = AB_MCP_Sync_Env::compare( array( self::plugin( '2.1', true, 'b' ), self::whole() ), array( self::plugin( '2.0', false, 'c' ), self::whole() ), array( $conflict ) )['entries'][0];
		self::assertSame( array( 'files' => 'conflict', 'activation' => 'conflict' ), $e['parts'] );
		self::assertSame( array( 'conflict', 'locked', array( 'code:live_changed', 'env:plugin' ) ), array( $e['result'], $e['action'], array_column( $e['locks'], 'key' ) ) );
		self::assertStringContainsString( 'update it by hand in wp-admin', $e['locks'][0]['reason'], 'The way for a plugin that keeps writing into its folder (F46).' );
		self::assertArrayNotHasKey( 'choices', $e );
		$e = AB_MCP_Sync_Env::compare( array( self::plugin( '2.1', true, 'b' ), self::whole() ), array( self::plugin( '2.0', true, 'c' ), self::whole() ) )['entries'][0];
		self::assertSame( array( 'differs', 'none' ), array( $e['result'], $e['action'] ), 'Without a pair: no choice.' );
		self::assertArrayNotHasKey( 'choices', $e );
		$theme = array( 'id' => 9, 'kind' => 'theme', 'staging_ref' => 't', 'live_ref' => 't', 'base_extra' => null ) + $pair;
		$e     = AB_MCP_Sync_Env::compare( array( self::unit( 'theme', 't', array( 'hash' => str_repeat( 'b', 64 ) ) ), self::whole() ), array( self::unit( 'theme', 't', array( 'hash' => str_repeat( 'c', 64 ) ) ), self::whole() ), array( $theme ) )['entries'][0];
		self::assertSame( array( 'conflict', 'choose' ), array( $e['result'], $e['action'] ), 'A theme as well.' );
		// A must-use file whose files changed on staging: taken over as a
		// plugin is since Z8b branch 7 (FILES, F2); a font file as well
		// since Z8b branch 8.
		$mu = array( 'id' => 8, 'kind' => 'mu_plugin', 'staging_ref' => 'a.php', 'live_ref' => 'a.php', 'base_live' => str_repeat( 'b', 64 ), 'base_staging' => str_repeat( 'b', 64 ), 'base_extra' => null ) + $pair;
		$e  = AB_MCP_Sync_Env::compare( array( self::file_unit( 'mu_plugin', 'a.php', 'c' ), self::whole() ), array( self::file_unit( 'mu_plugin', 'a.php' ), self::whole() ), array( $mu ) )['entries'][0];
		self::assertSame( array( 'files' => 'changed_on_staging' ), $e['parts'] );
		self::assertSame( array( 'changed_on_staging', 'take_over' ), array( $e['result'], $e['action'] ) );
		self::assertArrayNotHasKey( 'locks', $e );
		$font = array( 'kind' => 'font', 'staging_ref' => 'inter.woff2', 'live_ref' => 'inter.woff2' ) + $mu;
		$e    = AB_MCP_Sync_Env::compare( array( self::file_unit( 'font', 'inter.woff2', 'c' ), self::whole() ), array( self::file_unit( 'font', 'inter.woff2' ), self::whole() ), array( $font ) )['entries'][0];
		self::assertSame( array( 'changed_on_staging', 'take_over' ), array( $e['result'], $e['action'] ) );
		self::assertArrayNotHasKey( 'locks', $e );
		// A theme has its files only: changed on staging, taken over.
		$theme = array( 'id' => 9, 'kind' => 'theme', 'staging_ref' => 't', 'live_ref' => 't', 'base_extra' => null ) + $pair;
		$e     = AB_MCP_Sync_Env::compare( array( self::unit( 'theme', 't', array( 'hash' => str_repeat( 'b', 64 ) ) ), self::whole() ), array( self::unit( 'theme', 't' ), self::whole() ), array( $theme ) )['entries'][0];
		self::assertSame( array( 'changed_on_staging', 'take_over' ), array( $e['result'], $e['action'] ) );
		$e = $judge( self::plugin( '2.0', false ), self::plugin( '2.0', false ) );
		self::assertSame( array( 'activation' => 'changed_alike' ), array_intersect_key( $e['parts'], array( 'activation' => 1 ) ) );
		$unclear = $judge( self::plugin( '2.0' ), self::plugin( '2.0' ) );
		$pair['state'] = 'unclear';
		$e = AB_MCP_Sync_Env::compare( array( self::plugin( '2.0' ), self::whole() ), array( self::plugin( '2.0' ), self::whole() ), array( $pair ) )['entries'][0];
		self::assertSame( 'not_compared', $e['result'] );
		self::assertStringContainsString( 'wp_site_pairs', $e['why'] );
		self::assertSame( 'equal', $unclear['result'] );
	}

	/**
	 * Prüft (Z8b limit 13, staging_wins only with the entrance of the code):
	 * without the entrance of the planning of the code (Free alone, or a Pro
	 * that puts none), a plugin or theme whose files alone changed on both
	 * sides since the base of its pair is offered no choice: it is locked as
	 * before limit 13 (code:live_changed with the way «update it by hand in
	 * wp-admin», and the lock of its kind), and the reason says what
	 * AlphaBridge Pro does with it.
	 * Sonst: the report offers staging_wins, which wp_site_push locks with a
	 * way (select) that leads into the same lock again.
	 */
	public function testWithoutTheEntranceOfTheCodeAUnitChangedOnBothSidesIsLockedWithTheWayByHand(): void {
		require_once dirname( __DIR__ ) . '/includes/sync/class-sync-push.php';
		\AB_MCP_Sync_Push::admit_code( null );
		$base = str_repeat( 'a', 64 );
		$act  = \AB_MCP_Sync_Decision::part_hash( 'plugin', 'activation', self::plugin( '2.0', true ) );
		$pair = array(
			'id'           => 7,
			'kind'         => 'plugin',
			'staging_ref'  => 'shop',
			'live_ref'     => 'shop',
			'state'        => 'active',
			'canon'        => \AB_MCP_Sync_Canon::VERSION,
			'base_live'    => $base,
			'base_staging' => $base,
			'base_extra'   => array( 'parts' => array( 'activation' => array( 'live' => $act, 'staging' => $act ) ) ),
		);
		$theme = array( 'id' => 9, 'kind' => 'theme', 'staging_ref' => 't', 'live_ref' => 't', 'base_extra' => null ) + $pair;
		$cases = array(
			'plugin' => array( array( self::plugin( '2.1', true, 'b' ), self::plugin( '2.0', true, 'c' ) ), $pair, 'env:plugin' ),
			'theme'  => array( array( self::unit( 'theme', 't', array( 'hash' => str_repeat( 'b', 64 ) ) ), self::unit( 'theme', 't', array( 'hash' => str_repeat( 'c', 64 ) ) ) ), $theme, 'env:theme' ),
		);
		foreach ( $cases as $kind => list( $sides, $its, $lock ) ) {
			$e = AB_MCP_Sync_Env::compare( array( $sides[0], self::whole() ), array( $sides[1], self::whole() ), array( $its ) )['entries'][0];
			self::assertSame( array( 'conflict', 'locked', array( 'code:live_changed', $lock ) ), array( $e['result'], $e['action'], array_column( $e['locks'] ?? array(), 'key' ) ), "$kind: locked as before limit 13." );
			self::assertArrayNotHasKey( 'choices', $e, "$kind: no choice without the entrance of the code." );
			self::assertSame( AB_MCP_Sync_Env::CODE_LOCKS['code:live_changed']['reason'] . ' ' . \AB_MCP_Sync_Decision::CHOICE_IN_PRO, $e['locks'][0]['reason'], "$kind: the reason as before, and the sentence on AlphaBridge Pro." );
			self::assertStringContainsString( 'update it by hand in wp-admin', $e['locks'][0]['reason'], "$kind: the way by hand (F46)." );
		}
		// With its main files that run in conflict as well: no choice in Pro
		// either, so the lock as before without the sentence on Pro.
		$conflict                                     = $pair;
		$conflict['base_extra']['parts']['activation'] = array( 'live' => str_repeat( 'e', 64 ), 'staging' => str_repeat( 'f', 64 ) );
		$e = AB_MCP_Sync_Env::compare( array( self::plugin( '2.1', true, 'b' ), self::whole() ), array( self::plugin( '2.0', false, 'c' ), self::whole() ), array( $conflict ) )['entries'][0];
		self::assertSame( AB_MCP_Sync_Env::CODE_LOCKS['code:live_changed']['reason'], $e['locks'][0]['reason'] );
	}

	public function testAUnitUnchangedOnBothSidesSinceBasesThatDifferIsNeverEqual(): void {
		// Codex, whole round over 4c66939..f25da74 (A): each side its own
		// base, each unchanged since, the files differ now: kept apart
		// (Frage F, c), never «equal», nothing to take over.
		$act  = \AB_MCP_Sync_Decision::part_hash( 'plugin', 'activation', self::plugin( '2.0', true ) );
		$pair = array(
			'id'           => 8,
			'kind'         => 'plugin',
			'staging_ref'  => 'shop',
			'live_ref'     => 'shop',
			'state'        => 'active',
			'canon'        => \AB_MCP_Sync_Canon::VERSION,
			'base_live'    => str_repeat( 'a', 64 ),
			'base_staging' => str_repeat( 'b', 64 ),
			'base_extra'   => array( 'parts' => array( 'activation' => array( 'live' => $act, 'staging' => $act ) ) ),
		);
		$judge = static function ( array $s, array $l ) use ( $pair ): array {
			return AB_MCP_Sync_Env::compare( array( $s, self::whole() ), array( $l, self::whole() ), array( $pair ) )['entries'][0];
		};
		$e = $judge( self::plugin( '1.1.0', true, 'b' ), self::plugin( '1.0.0', true, 'a' ) );
		self::assertSame( array( 'kept_apart', 'none', array( 'files' => 'kept_apart', 'activation' => 'equal' ), array( 'files' ) ), array( $e['result'], $e['action'], $e['parts'], $e['differs'] ) );
		self::assertArrayNotHasKey( 'locks', $e );
		self::assertStringStartsWith( 'Unchanged on both sides since the bases of its pair, which differ', $e['words'] );
		self::assertStringNotContainsString( 'Equal', $e['words'] );
		// Changed on staging since: changed_on_staging, as before.
		self::assertSame( 'changed_on_staging', $judge( self::plugin( '1.2.0', true, 'c' ), self::plugin( '1.0.0', true, 'a' ) )['result'] );
		// Both changed since, to the same files: changed alike, as before.
		self::assertSame( 'changed_alike', $judge( self::plugin( '1.2.0', true, 'c' ), self::plugin( '1.2.0', true, 'c' ) )['result'] );
		// One part kept apart, another changed on staging: the change leads.
		$e = $judge( self::plugin( '1.1.0', false, 'b' ), self::plugin( '1.0.0', true, 'a' ) );
		self::assertSame( array( 'changed_on_staging', array( 'files' => 'kept_apart', 'activation' => 'changed_on_staging' ) ), array( $e['result'], $e['parts'] ) );
	}

	public function testTheThemeThatRunsIsAUnitOfItsOwn(): void {
		$choice = array( 'env' => 'theme_choice', 'ref' => 'theme_choice', 'stylesheet' => 'child', 'template' => 'parent' );
		$e      = self::one( $choice, $choice );
		self::assertSame( array( 'theme_choice', 'equal', 'none' ), array( $e['subtype'], $e['result'], $e['action'] ) );
		$e = self::one( $choice, array( 'stylesheet' => 'other' ) + $choice );
		self::assertSame( array( 'differs', array( 'activation' ), 'locked', array( 'env:theme_choice', 'Z8b' ) ), array( $e['result'], $e['differs'], $e['action'], self::lock_of( $e ) ) );
		$e = self::one( $choice, array( 'template' => null ) + $choice );
		self::assertSame( 'not_compared', $e['result'] );
	}

	/** The entry of a unit of a comparison of one line on each side with its pair, the lists of tables whole on both. */
	private static function paired( array $s, array $l, array $pair ): array {
		return AB_MCP_Sync_Env::compare( array( $s, self::whole() ), array( $l, self::whole() ), array( $pair ) )['entries'][0];
	}

	/** The pair of the plugin shop, active, its files by the bases $live and $staging, its main file running by neither base. */
	private static function shop_off( string $live = 'a', string $staging = 'a' ): array {
		$off = \AB_MCP_Sync_Decision::part_hash( 'plugin', 'activation', self::plugin( '2.0', false ) );
		return array(
			'base_live'    => str_repeat( $live, 64 ),
			'base_staging' => str_repeat( $staging, 64 ),
			'base_extra'   => array( 'parts' => array( 'activation' => array( 'live' => $off, 'staging' => $off ) ) ),
		) + self::shop_pair();
	}

	/**
	 * Prüft: T6-F2-1 (Z8b branch 6, F2). A plugin active on staging and
	 * inactive here, its pair with bases of both parts and this site
	 * unchanged since, is offered: its part activation changed_on_staging,
	 * the action switch, no lock. So is a plugin deactivated on staging; its
	 * files stay with their own part (kept apart, changed here or alike), and
 * a path only here is not said to leave its place.
	 * Files changed on staging as well are the swap's (take_over); a part
	 * in conflict or without a base stays locked, and without a pair nothing
	 * says which side changed.
	 * Sonst: the activation stays locked (env:plugin), and the report offers
	 * nothing of it.
	 */
	public function testAPluginActivatedOnStagingIsOfferedWhereItsPairHasBases(): void {
		$e = self::paired( self::plugin( '2.0', true ), self::plugin( '2.0', false ), self::shop_off() );
		self::assertSame( array( 'changed_on_staging', array( 'files' => 'equal', 'activation' => 'changed_on_staging' ), 'switch' ), array( $e['result'], $e['parts'], $e['action'] ) );
		self::assertArrayNotHasKey( 'locks', $e );
		self::assertStringNotContainsString( 'Nothing of it is taken over', $e['words'] );
		self::assertSame( 'switch', self::paired( self::plugin( '2.0', false ), self::plugin( '2.0', true ), self::shop_pair() )['action'], 'Deactivated on staging.' );
		foreach ( array(
			'kept_apart'    => array( self::shop_off( 'c' ), 'a', 'c' ),
			'changed_live'  => array( self::shop_off(), 'a', 'b' ),
			'changed_alike' => array( self::shop_off(), 'b', 'b' ),
		) as $files => list( $pair, $s, $l ) ) {
			$e = self::paired( self::plugin( '2.0', true, $s ), self::plugin( '2.0', false, $l ), $pair );
			self::assertSame( array( array( 'files' => $files, 'activation' => 'changed_on_staging' ), 'switch' ), array( $e['parts'], $e['action'] ), "Files $files." );
		}
		// A file only here, its files changed here: the switch leaves the
		// files as they are, so no word of a path leaving its place.
		$c       = str_repeat( 'c', 64 );
		$of      = static fn( array $list ): array => array( 'entries' => $list, 'env' => 'entries', 'ref' => 'plugin:shop#1', 'seq' => 1, 'unit' => 'plugin:shop' );
		$s       = array( 'files' => 1 ) + self::plugin( '2.0', true );
		$l       = array( 'files' => 2 ) + self::plugin( '2.0', false, 'b' );
		$e       = AB_MCP_Sync_Env::compare( array( $s, $of( array( array( 'main.php', 3, $c, 1 ) ) ), self::whole() ), array( $l, $of( array( array( 'data/export.csv', 3, $c, 9 ), array( 'main.php', 3, $c, 1 ) ) ), self::whole() ), array( self::shop_off() ) )['entries'][0];
		self::assertSame( array( 'switch', array( 'data/export.csv' ) ), array( $e['action'], $e['paths']['only_live'] ) );
		self::assertStringNotContainsString( 'leaves its place', $e['words'], 'A switch moves no file.' );
		$e = self::paired( self::plugin( '2.1', true, 'b' ), self::plugin( '2.0', false ), self::shop_off() );
		self::assertSame( array( array( 'files' => 'changed_on_staging', 'activation' => 'changed_on_staging' ), 'take_over' ), array( $e['parts'], $e['action'] ), 'The files changed on staging as well: one entry, the swap.' );
		$conflict                                     = self::shop_off();
		$conflict['base_extra']['parts']['activation'] = array( 'live' => str_repeat( 'e', 64 ), 'staging' => str_repeat( 'f', 64 ) );
		$e = self::paired( self::plugin( '2.0', true ), self::plugin( '2.0', false ), $conflict );
		self::assertSame( array( 'conflict', 'locked', array( 'env:plugin', 'Z8b' ) ), array( $e['result'], $e['action'], self::lock_of( $e ) ), 'Changed on both sides, differently.' );
		$open = array( 'base_live' => null, 'base_staging' => null ) + self::shop_off();
		$e    = self::paired( self::plugin( '2.0', true ), self::plugin( '2.0', false ), $open );
		self::assertSame( array( array( 'files' => 'open', 'activation' => 'changed_on_staging' ), 'locked', array( 'env:plugin', 'Z8b' ) ), array( $e['parts'], $e['action'], self::lock_of( $e ) ), 'The files without a base.' );
		$e = self::one( self::plugin( '2.0', true ), self::plugin( '2.0', false ) );
		self::assertSame( array( 'differs', 'none' ), array( $e['result'], $e['action'] ), 'Without a pair: the way is the pair.' );
	}

	/**
	 * Prüft: T6-F2-2 (Z8b branch 6, F2). The theme that runs, changed on
	 * staging since the base of its pair and unchanged here, is offered
	 * (switch_theme, no lock); changed on both sides differently it is a
	 * conflict, locked, and nothing is offered; changed only here it is
	 * kept; without a pair it stays locked.
	 * Sonst: a switch of the theme on this site would be written over by
	 * the theme of staging.
	 */
	public function testTheThemeThatRunsChangedOnStagingIsOfferedAndAConflictIsNot(): void {
		$choice = array( 'env' => 'theme_choice', 'ref' => 'theme_choice', 'stylesheet' => 'child', 'template' => 'parent' );
		$other  = array( 'stylesheet' => 'other', 'template' => 'other' ) + $choice;
		$third  = array( 'stylesheet' => 'third', 'template' => 'third' ) + $choice;
		$base   = \AB_MCP_Sync_Decision::part_hash( 'theme_choice', 'activation', $choice );
		$pair   = array(
			'id'           => 12,
			'kind'         => 'theme_choice',
			'staging_ref'  => 'theme_choice',
			'live_ref'     => 'theme_choice',
			'base_live'    => $base,
			'base_staging' => $base,
			'base_extra'   => null,
		) + self::shop_pair();
		$e = self::paired( $other, $choice, $pair );
		self::assertSame( array( 'theme_choice', 'changed_on_staging', 'switch_theme' ), array( $e['subtype'], $e['result'], $e['action'] ) );
		self::assertArrayNotHasKey( 'locks', $e );
		$e = self::paired( $other, $third, $pair );
		self::assertSame( array( 'conflict', 'locked', array( 'env:theme_choice', 'Z8b' ) ), array( $e['result'], $e['action'], self::lock_of( $e ) ), 'Changed on both sides, differently: nothing is offered.' );
		self::assertSame( array( 'changed_live', 'keep' ), array_values( array_intersect_key( self::paired( $choice, $other, $pair ), array_flip( array( 'result', 'action' ) ) ) ), 'Changed here only: kept.' );
		self::assertSame( 'none', self::paired( $other, $other, $pair )['action'], 'Changed alike.' );
		self::assertSame( 'locked', self::one( $other, $choice )['action'], 'Without a pair.' );
	}

	/**
	 * Prüft: T6-F2-3 (Z8b branch 6, F2). A plugin or theme removed on
	 * staging since its pair was made and unchanged here is offered for
	 * removal (remove, no lock); changed here since, or its files kept apart
 * by a person (bases of the sides that differ), it is kept; a unit of
	 * another kind stays locked; a plugin only here without a pair, or
	 * whose pair is not active, is kept and never offered for removal (G2).
	 * Z8b limit 10 (Option A): a font file removed on staging and unchanged
	 * here is offered for removal as well, its words naming the way (only by
	 * its number, after its family and faces), never with font:no_remove.
	 * Sonst: a plugin installed only on this site would be offered for
	 * removal; a font removed on staging stays here for good.
	 */
	public function testAUnitRemovedOnStagingAndUnchangedHereIsOfferedForRemovalAndOneOnlyHereNever(): void {
		$pair = array( self::shop_pair() );
		$e    = self::judged( array(), array( self::plugin( '2.0' ) ), $pair )['plugin:shop'];
		self::assertSame( array( 'deleted_on_staging', array( 'files' => 'deleted_on_staging', 'activation' => 'deleted_on_staging' ), 'remove' ), array( $e['result'], $e['parts'], $e['action'] ) );
		self::assertArrayNotHasKey( 'locks', $e );
		$theme = array( 'id' => 9, 'kind' => 'theme', 'staging_ref' => 't', 'live_ref' => 't', 'base_extra' => null ) + self::shop_pair();
		self::assertSame( 'remove', self::judged( array(), array( self::unit( 'theme', 't' ) ), array( $theme ) )['theme:t']['action'], 'A theme as well.' );
		$e = self::judged( array(), array( self::plugin( '2.1', true, 'b' ) ), $pair )['plugin:shop'];
		self::assertSame( array( 'deleted_against_changed_live', 'keep' ), array( $e['result'], $e['action'] ), 'Changed here since: kept.' );
		$apart = array( 'base_staging' => str_repeat( 'c', 64 ) ) + self::shop_pair();
		$e     = self::judged( array(), array( self::plugin( '2.0' ) ), array( $apart ) )['plugin:shop'];
		self::assertSame( array( 'deleted_on_staging', 'keep' ), array( $e['result'], $e['action'] ), 'Its files kept apart by a person, unchanged here: kept, never removed.' );
		$mu = array( 'id' => 8, 'kind' => 'mu_plugin', 'staging_ref' => 'a.php', 'live_ref' => 'a.php', 'base_live' => str_repeat( 'b', 64 ), 'base_staging' => str_repeat( 'b', 64 ), 'base_extra' => null ) + self::shop_pair();
		$e  = self::judged( array(), array( self::file_unit( 'mu_plugin', 'a.php' ) ), array( $mu ) )['mu_plugin:a.php'];
		self::assertSame( array( 'deleted_on_staging', 'remove' ), array( $e['result'], $e['action'] ), 'Z8b branch 7: a must-use file is removed as well (FILES, F2).' );
		self::assertArrayNotHasKey( 'locks', $e );
		$font = array( 'kind' => 'font', 'staging_ref' => 'inter.woff2', 'live_ref' => 'inter.woff2' ) + $mu;
		$e    = self::judged( array(), array( self::file_unit( 'font', 'inter.woff2' ) ), array( $font ) )['font:inter.woff2'];
		self::assertSame( array( 'deleted_on_staging', 'remove' ), array( $e['result'], $e['action'] ), 'Z8b limit 10: a font file is removed only on the choice of a person by its number (Option A).' );
		self::assertArrayNotHasKey( 'locks', $e, 'No font:no_remove.' );
		self::assertStringContainsString( \AB_MCP_Sync_Decision::FONT_GONE, $e['words'], 'The words name the way: its number in select, never all=true, after its family and faces.' );
		foreach ( array( 'without a pair' => array(), 'its pair unclear' => array( array( 'state' => 'unclear' ) + self::shop_pair() ) ) as $case => $pairs ) {
			$e = self::judged( array(), array( self::plugin( '2.0' ) ), $pairs )['plugin:shop'];
			self::assertSame( array( 'only_live', 'keep' ), array( $e['result'], $e['action'] ), "Only here, $case: never removed (G2)." );
		}
	}

	/**
	 * Prüft: T6-F2-4, the report (Z8b branch 6, F2; L11 = A). The three
	 * operations of a unit besides its files are entries of their own,
	 * counted each under its action; each action has its place in
	 * ACTION_ORDER and none is take_over or create, so that a planning of the
	 * code that knows only the swap (Pro fef708e2, PLAN :289–:295) locks the
	 * entry by the action it reads and never swaps for it.
	 * Sonst: a planning of the code of an older Pro runs an activation, a
	 * theme or a removal as a swap of files, or the report counts it nowhere.
	 */
	public function testTheStepsOfTheUnitsAreActionsOfTheirOwnCountedEach(): void {
		$choice = array( 'env' => 'theme_choice', 'ref' => 'theme_choice', 'stylesheet' => 'child', 'template' => 'parent' );
		$base   = \AB_MCP_Sync_Decision::part_hash( 'theme_choice', 'activation', $choice );
		$pairs  = array(
			self::shop_off(),
			array( 'id' => 9, 'kind' => 'theme', 'staging_ref' => 't', 'live_ref' => 't', 'base_extra' => null ) + self::shop_pair(),
			array( 'id' => 12, 'kind' => 'theme_choice', 'staging_ref' => 'theme_choice', 'live_ref' => 'theme_choice', 'base_live' => $base, 'base_staging' => $base, 'base_extra' => null ) + self::shop_pair(),
		);
		$out    = AB_MCP_Sync_Env::compare(
			array( self::plugin( '2.0', true ), array( 'stylesheet' => 'other' ) + $choice, self::whole() ),
			array( self::plugin( '2.0', false ), self::unit( 'theme', 't' ), $choice, self::whole() ),
			$pairs
		);
		$actions = array();
		foreach ( $out['entries'] as $entry ) {
			$actions[ $entry['subtype'] . ':' . $entry['ref'] ] = $entry['action'];
		}
		self::assertSame( array( 'switch', 'remove', 'switch_theme' ), array( $actions['plugin:shop'], $actions['theme:t'], $actions['theme_choice:theme_choice'] ) );
		self::assertSame( array( 1, 1, 1 ), array( $out['counts']['actions']['switch'], $out['counts']['actions']['remove'], $out['counts']['actions']['switch_theme'] ), 'Each counted under its action.' );
		self::assertSame( array(), array_diff( \AB_MCP_Sync_Decision::UNIT_STEPS, \AB_MCP_Sync_Decision::ACTION_ORDER ), 'Each has its place in the order and in the counts of the report.' );
		self::assertSame( array(), array_intersect( \AB_MCP_Sync_Decision::UNIT_STEPS, array( 'take_over', 'create' ) ), 'Never an action a planning of the swap takes.' );
	}

	public function testWordPressAndTheLanguageAreShownOnlyAndTheCoreFilesComparedByTheirChecksums(): void {
		$wp = array( 'env' => 'core', 'ref' => 'wordpress', 'value' => '7.1.3' );
		$e  = self::one( $wp, $wp );
		self::assertSame( array( 'same_value', 'host' ), array( $e['result'], $e['action'] ) );
		self::assertArrayNotHasKey( 'locks', $e, 'Never taken over (A17): changed at the host.' );
		self::assertStringContainsString( 'wp_update_core', $e['words'] );
		$e = self::one( $wp, array( 'value' => '7.2' ) + $wp );
		self::assertSame( array( 'differs', array( 'value' ) ), array( $e['result'], $e['differs'] ) );
		$locale = array( 'env' => 'core', 'ref' => 'locale', 'value' => 'de_CH' );
		$e      = self::one( $locale, $locale );
		self::assertSame( array( 'same_value', 'none', 'de_CH', 'de_CH' ), array( $e['result'], $e['action'], $e['staging']['value'], $e['live']['value'] ), 'Both values shown, never equal.' );
		self::assertStringContainsString( 'Shown only', $e['words'] );
		$e = self::one( $locale, array( 'value' => 'en_US' ) + $locale );
		self::assertSame( array( 'differs', 'none' ), array( $e['result'], $e['action'] ), 'The option WPLANG is compared with the options: here shown only.' );
		self::assertArrayNotHasKey( 'locks', $e );
		$core = self::lines()['core_files'];
		$e    = self::one( $core, $core );
		self::assertSame( array( 'equal', 'host' ), array( $e['result'], $e['action'] ), 'Both as shipped (E18).' );
		$e = self::one( $core, array( 'differs' => 1 ) + $core );
		self::assertSame( array( 'differs', array( 'differs' ), 'host', 1 ), array( $e['result'], $e['differs'], $e['action'], $e['live']['differs'] ), 'One core file changed here (F17).' );
		self::assertStringContainsString( 're-install', strtolower( $e['words'] ) );
		$e = self::one( array( 'missing' => 2 ) + $core, $core );
		self::assertSame( array( 'differs', array( 'missing' ) ), array( $e['result'], $e['differs'] ) );
		$e = self::one( $core, array( 'complete' => false, 'checked' => 0, 'cause' => 'unreachable' ) + $core );
		self::assertSame( array( 'not_compared', 'host' ), array( $e['result'], $e['action'] ) );
		self::assertStringContainsString( 'api.wordpress.org was not reached', $e['why'] );
	}

	public function testAMustUseFileIsEqualOrDiffersByItsContents(): void {
		$mu = self::file_unit( 'mu_plugin', 'site.php', 'a' );
		$e  = self::one( $mu, $mu );
		self::assertSame( array( 'equal', 'none' ), array( $e['result'], $e['action'] ) );
		self::assertArrayNotHasKey( 'locks', $e );
		$e = self::one( $mu, self::file_unit( 'mu_plugin', 'site.php', 'b' ) );
		// Z8b branch 7 (FILES, F2): as a plugin, without a pair nothing says
		// which side changed; no lock of a stage, the way is the pair.
		self::assertSame( array( 'differs', array( 'files' ), 'none' ), array( $e['result'], $e['differs'], $e['action'] ) );
		self::assertArrayNotHasKey( 'locks', $e );
		self::assertStringContainsString( 'until a person confirms a common base for its pair', $e['words'] );
		self::assertSame( 3, $e['staging']['bytes'] );
		$e = self::one( $mu, null );
		self::assertSame( array( 'only_staging', 'create' ), array( $e['result'], $e['action'] ) );
	}

	public function testADropInIsEqualOrDiffersAndIsChangedAtTheHost(): void {
		$d = array( 'bytes' => 10, 'env' => 'dropin', 'ref' => 'object-cache.php', 'sha256' => str_repeat( 'a', 64 ) );
		$e = self::one( $d, $d );
		self::assertSame( array( 'equal', 'host' ), array( $e['result'], $e['action'] ), 'Equal by its SHA-256, and of group U: changed at the host.' );
		self::assertStringContainsString( 'Change this on the server or in the settings of your hosting', $e['words'] );
		$e = self::one( $d, array( 'sha256' => str_repeat( 'b', 64 ) ) + $d );
		self::assertSame( array( 'differs', array( 'contents' ), 'host' ), array( $e['result'], $e['differs'], $e['action'] ) );
		self::assertStringContainsString( 'Change this on the server or in the settings of your hosting', $e['words'] );
		self::assertArrayNotHasKey( 'locks', $e );
		$e = self::one( null, $d );
		self::assertSame( array( 'only_live', 'host' ), array( $e['result'], $e['action'] ) );
	}

	public function testTheValuesOfTheHostAreShownNeverEqualAndChangedAtTheHost(): void {
		$php = array( 'defined' => true, 'env' => 'host', 'ref' => 'php', 'value' => '8.3.1' );
		$e   = self::one( $php, $php );
		self::assertSame( array( 'same_value', 'host', '8.3.1', '8.3.1' ), array( $e['result'], $e['action'], $e['staging']['value'], $e['live']['value'] ), 'The same version on both sides: both shown, never equal.' );
		self::assertStringContainsString( 'not compared', $e['words'] );
		self::assertStringContainsString( 'Change this on the server or in the settings of your hosting', $e['words'] );
		self::assertArrayNotHasKey( 'differs', $e );
		$e = self::one( $php, array( 'value' => '8.2.0' ) + $php );
		self::assertSame( array( 'differs', array( 'value' ), 'host' ), array( $e['result'], $e['differs'], $e['action'] ) );
		self::assertSame( '8.3.1', $e['staging']['value'], 'A value of the host is shown.' );
		$debug = array( 'defined' => true, 'env' => 'host', 'ref' => 'constant:WP_DEBUG', 'value' => true );
		$none  = array( 'defined' => false, 'value' => null ) + $debug;
		$e     = self::one( $debug, $none );
		self::assertSame( array( 'differs', array( 'defined' ), 'host' ), array( $e['result'], $e['differs'], $e['action'] ) );
		self::assertSame( array( 'same_value', 'host' ), array_values( array_intersect_key( self::one( $none, $none ), array_flip( array( 'result', 'action' ) ) ) ), 'Not defined on both sides.' );
		$e = self::one( array( 'value' => false ) + $debug, $debug );
		self::assertSame( array( 'differs', array( 'value' ) ), array( $e['result'], $e['differs'] ) );
		$cache = array( 'defined' => true, 'env' => 'host', 'ref' => 'database', 'value' => null );
		$e     = self::one( $cache, array( 'value' => '11.4.2-MariaDB' ) + $cache );
		self::assertSame( array( 'not_compared', 'host' ), array( $e['result'], $e['action'] ) );
	}

	public function testAValueHeldByItsHashIsNotShown(): void {
		$h = array( 'defined' => true, 'env' => 'host', 'ref' => 'htaccess', 'value' => str_repeat( 'a', 64 ) );
		$e = self::one( $h, array( 'value' => 'absent' ) + $h );
		self::assertSame( array( 'differs', 'present', 'absent' ), array( $e['result'], $e['staging']['value'], $e['live']['value'] ) );
		$log = array( 'defined' => true, 'env' => 'host', 'ref' => 'constant:WP_DEBUG_LOG', 'value' => 'sha256:' . str_repeat( 'b', 64 ) );
		$e   = self::one( $log, $log );
		self::assertSame( array( 'same_value', 'not shown', 'host' ), array( $e['result'], $e['staging']['value'], $e['action'] ) );
		self::assertStringNotContainsString( str_repeat( 'b', 64 ), (string) json_encode( $e ) );
	}

	public function testATableWithTheSameRowsAndSchemaIsCountedNeverEqual(): void {
		$t    = array( 'env' => 'table', 'ref' => 'gf_form', 'rows' => 3, 'schema' => str_repeat( 'c', 64 ) );
		$list = array( array( 'complete' => true, 'count' => 1, 'env' => 'tables', 'ref' => 'tables' ) );
		$e    = self::one( $t, $t, $list, $list );
		self::assertSame( array( 'counted', 'locked', 'not compared', 'Z8d' ), array( $e['result'], $e['action'], $e['contents'], $e['stage'] ) );
		self::assertSame( array( 'env:table', 'Z8d' ), self::lock_of( $e ) );
		self::assertSame( array( 'rows' => 3 ), $e['live'], 'Its rows, not the hash of its schema.' );
		$e = self::one( $t, array( 'rows' => 4 ) + $t, $list, $list );
		self::assertSame( array( 'differs', array( 'rows' ) ), array( $e['result'], $e['differs'] ) );
		$e = self::one( $t, array( 'schema' => str_repeat( 'd', 64 ) ) + $t, $list, $list );
		self::assertSame( array( 'differs', array( 'schema' ) ), array( $e['result'], $e['differs'] ) );
		$e = self::one( null, $t, $list, $list );
		self::assertSame( array( 'only_live', 'locked' ), array( $e['result'], $e['action'] ) );
	}

	public function testTablesOfASideWhoseListWasNotReadWholeAreNotCompared(): void {
		$t       = array( 'env' => 'table', 'ref' => 'gf_form', 'rows' => 3, 'schema' => str_repeat( 'c', 64 ) );
		$whole   = array( 'complete' => true, 'count' => 1, 'env' => 'tables', 'ref' => 'tables' );
		$unread  = array( 'complete' => false, 'count' => 0 ) + $whole;
		$out = AB_MCP_Sync_Env::compare( array( $unread, $t ), array( $whole, $t ) );
		self::assertSame( array( 'not_compared', 'not_compared' ), array_column( $out['entries'], 'result' ), 'A list of the staging site not read whole.' );
		self::assertStringContainsString( 'the staging site', $out['entries'][0]['why'] );
		$out     = AB_MCP_Sync_Env::compare( array( $whole, $t ), array( $unread ) );
		$results = array_column( $out['entries'], 'result', 'ref' );
		self::assertSame( array( '*' => 'not_compared', 'gf_form' => 'not_compared' ), $results, 'Never only on staging where the list here was not read.' );
		self::assertStringContainsString( 'this site', $out['entries'][0]['why'] );
		$out = AB_MCP_Sync_Env::compare( array(), array( $whole ) );
		self::assertSame( array( 'not_compared' ), array_column( $out['entries'], 'result' ), 'Without a list of the staging site, also where neither names a table.' );
		self::assertStringContainsString( 'the staging site', $out['entries'][0]['why'] );
		self::assertSame( array(), AB_MCP_Sync_Env::compare( array( $whole ), array( $whole ) )['entries'], 'Both lists whole and no table: nothing to say.' );
	}

	public function testARootOfTheSameCountIsCountedNeverEqual(): void {
		$f = array( 'attached' => 0, 'bytes' => 10, 'complete' => true, 'env' => 'files', 'files' => 2, 'ref' => 'uploads', 'skipped' => 0, 'why' => null );
		$e = self::one( $f, $f );
		// Z8b branch 7 (Ü5), limit 12: the caches of builders, no stage compares them (Z8).
		self::assertSame( array( 'counted', 'locked', 'Z8' ), array( $e['result'], $e['action'], $e['stage'] ) );
		self::assertSame( array( 'env:upload_caches', 'Z8' ), self::lock_of( $e ) );
		self::assertArrayNotHasKey( 'why', $e['staging'] );
		$e = self::one( $f, array( 'files' => 3 ) + $f );
		self::assertSame( array( 'differs', array( 'files' ) ), array( $e['result'], $e['differs'] ) );
		$e = self::one( $f, array( 'bytes' => 11 ) + $f );
		self::assertSame( array( 'differs', array( 'bytes' ) ), array( $e['result'], $e['differs'] ) );
		$e = self::one( $f, array( 'skipped' => 5, 'attached' => 9 ) + $f );
		self::assertSame( 'counted', $e['result'], 'What was skipped or attached is shown, not compared.' );
	}

	public function testARootNotCountedToItsEndIsNotComparedWithWhy(): void {
		$f = array( 'attached' => 0, 'bytes' => 10, 'complete' => true, 'env' => 'files', 'files' => 2, 'ref' => 'uploads', 'skipped' => 0, 'why' => null );
		$e = self::one( $f, array( 'complete' => false, 'why' => 'by_code' ) + $f );
		self::assertSame( array( 'not_compared', 'locked' ), array( $e['result'], $e['action'] ) );
		self::assertStringContainsString( 'this site', $e['why'] );
		self::assertStringContainsString( 'code decides', $e['why'] );
		self::assertSame( 'by_code', $e['live']['why'] );
		$e = self::one( array( 'complete' => false, 'why' => 'attachments_too_many' ) + $f, $f );
		self::assertStringContainsString( 'the staging site', $e['why'] );
		self::assertStringContainsString( 'too many', $e['why'] );
	}

	public function testEachLockHasItsKeyArtStageAndReason(): void {
		$cases = array(
			'plugin'        => self::plugin( '1' ),
			'theme'         => self::unit( 'theme', 't' ),
			'theme_choice'  => array( 'env' => 'theme_choice', 'ref' => 'theme_choice', 'stylesheet' => 'a', 'template' => 'a' ),
			'mu_plugin'     => self::file_unit( 'mu_plugin', 'a.php' ),
			'language'      => self::file_unit( 'language', 'de_CH.mo' ),
			'font'          => self::file_unit( 'font', 'a.woff2' ),
			'upload'        => self::file_unit( 'upload', '2026/11/a.pdf' ),
			'table'         => array( 'env' => 'table', 'ref' => 'x', 'rows' => 1, 'schema' => str_repeat( 'a', 64 ) ),
			'files:uploads' => array( 'attached' => 0, 'bytes' => 1, 'complete' => true, 'env' => 'files', 'files' => 1, 'ref' => 'uploads', 'skipped' => 0, 'why' => null ),
		);
		self::assertSame( array_keys( AB_MCP_Sync_Env::LOCKS ), array_keys( $cases ), 'A case per lock.' );
		$tables = array( array( 'complete' => true, 'count' => 1, 'env' => 'tables', 'ref' => 'tables' ) );
		$want   = array(
			'plugin'        => array( 'env:plugin', 'A11', 'Z8b' ),
			'theme'         => array( 'env:theme', 'A11', 'Z8b' ),
			'theme_choice'  => array( 'env:theme_choice', 'A9', 'Z8b' ),
			'mu_plugin'     => array( 'env:mu_plugin', 'A21', 'Z8b' ),
			'language'      => array( 'env:languages', 'A21', 'Z8b' ),
			'font'          => array( 'env:fonts', 'A20', 'Z8b' ),
			'upload'        => array( 'env:upload_files', 'A22', 'Z8b' ),
			'table'         => array( 'env:table', 'A16', 'Z8d' ),
			'files:uploads' => array( 'env:upload_caches', 'A22', 'Z8' ),
		);
		foreach ( $cases as $key => $line ) {
			$lock = AB_MCP_Sync_Env::LOCKS[ $key ];
			self::assertSame( $want[ $key ], array( $lock['key'], $lock['art'], $lock['stage'] ), $key );
			self::assertNotSame( '', $lock['reason'] );
			// The file lists of the attachments read whole on both sides (M2 of branch 7).
			$out = AB_MCP_Sync_Env::compare( array( self::media( array() ), $line, $tables[0] ), array_merge( array( self::media( array() ) ), $tables ) );
			if ( in_array( $key, \AB_MCP_Sync_Decision::SWAPPED, true ) || in_array( $key, \AB_MCP_Sync_Decision::FILES, true ) ) {
				// Z8b branch 5: a plugin or theme only on staging is made here
				// by the swap of the code, and since Z8b branch 7 a file of the
				// site whose name the type rule admits (FILES); the lock of the
				// kind stays for what of it this version does not take over
				// (testThePartsOfAUnit…).
				self::assertSame( array( 'only_staging', 'create' ), array( $out['entries'][0]['result'], $out['entries'][0]['action'] ), $key );
				self::assertArrayNotHasKey( 'locks', $out['entries'][0], $key );
				self::assertSame( array(), $out['blocked'], $key );
				continue;
			}
			self::assertSame( array( 'only_staging', 'locked' ), array( $out['entries'][0]['result'], $out['entries'][0]['action'] ), $key );
			self::assertSame( array( array( 'key' => $lock['key'], 'stage' => $lock['stage'], 'reason' => $lock['reason'] ) ), $out['entries'][0]['locks'], $key );
			self::assertSame( array( array( 'key' => $lock['key'], 'stage' => $lock['stage'], 'reason' => $lock['reason'], 'entries' => 1 ) ), $out['blocked'], $key . ': blocked, with how many entries.' );
		}
		self::assertSame( array( 'code:live_extra', 'code:link', 'code:theme_root', 'code:own', 'code:live_changed', 'code:main_gone', 'files:code_in_uploads', 'files:language_type', 'font:file_type', 'font:no_fileinfo', 'font:no_remove', 'files:media_file', 'files:guarded_folder' ), array_keys( AB_MCP_Sync_Env::CODE_LOCKS ), 'Z8b branch 7: the two locks of the type rule (AB_MCP_Sync_File_Kind::admit()), and a file of an attachment on one side (M2); limit 12: a folder a file of the server guards on staging only.' );
		foreach ( AB_MCP_Sync_Env::CODE_LOCKS as $key => $lock ) {
			self::assertSame( 'Z8', $lock['stage'], $key . ': no stage lifts it, a person resolves it.' );
			self::assertStringContainsString( 'new report', $lock['reason'] . ( 'code:theme_root' === $key ? ' new report' : '' ), $key . ': with its way.' );
		}
	}

	public function testNothingCountedIsEverEqualAndNothingEqualIsLocked(): void {
		$tables = array( 'complete' => true, 'count' => 1, 'env' => 'tables', 'ref' => 'tables' );
		$lines  = array_values( array_filter( self::lines(), static fn( $l ) => 'page' !== $l['env'] && 'tables' !== $l['env'] && ( 'files' !== $l['env'] || $l['complete'] ) ) );
		$out    = AB_MCP_Sync_Env::compare( array_merge( $lines, array( $tables ) ), array_merge( $lines, array( $tables ) ) );
		foreach ( $out['entries'] as $entry ) {
			if ( in_array( $entry['subtype'], array( 'table', 'files', 'host', 'core' ), true ) ) {
				self::assertNotSame( 'equal', $entry['result'], $entry['subtype'] . ' ' . $entry['ref'] . ': counted or shown, never equal.' );
			}
			if ( 'equal' === $entry['result'] ) {
				self::assertContains( $entry['subtype'], array( 'plugin', 'theme', 'mu_plugin', 'language', 'font', 'upload', 'theme_choice', 'dropin', 'core_files' ), 'Equal only by contents.' );
				self::assertArrayNotHasKey( 'locks', $entry );
			}
			if ( in_array( $entry['subtype'], array( 'host', 'dropin', 'core_files' ), true ) ) {
				self::assertSame( 'host', $entry['action'], $entry['ref'] . ': changed at the host.' );
			}
		}
		self::assertStringNotContainsString( '"sha256"', (string) json_encode( $out ), 'No hash in an entry.' );
		self::assertStringNotContainsString( '"hash"', (string) json_encode( $out ) );
		self::assertStringNotContainsString( '"schema"', (string) json_encode( $out ) );
		self::assertStringNotContainsString( str_repeat( 'b', 64 ), (string) json_encode( $out ) );
	}

	public function testTheEntriesComeInTheOrderOfTheirKindThenByRef(): void {
		$tables = array( 'complete' => true, 'count' => 2, 'env' => 'tables', 'ref' => 'tables' );
		$lines  = array(
			$tables,
			array( 'env' => 'table', 'ref' => 'b', 'rows' => 1, 'schema' => str_repeat( 'a', 64 ) ),
			array( 'env' => 'table', 'ref' => 'A', 'rows' => 1, 'schema' => str_repeat( 'a', 64 ) ),
			self::plugin( '1' ),
			array( 'env' => 'core', 'ref' => 'wordpress', 'value' => '7.1.3' ),
			array( 'env' => 'page', 'files' => 'ab-files/1', 'last' => true, 'ref' => 'page', 'seq' => 1, 'walk' => str_repeat( 'a', 32 ) ),
		);
		$out = AB_MCP_Sync_Env::compare( $lines, array( $tables ) );
		self::assertSame( array( 'core:wordpress', 'plugin:shop', 'table:A', 'table:b' ), array_map( static fn( $e ) => $e['subtype'] . ':' . $e['ref'], $out['entries'] ), 'No page, no list of tables.' );
		self::assertSame( array( 'entries' => 4, 'results' => array( 'only_staging' => 4 ), 'actions' => array( 'create' => 1, 'host' => 1, 'locked' => 2 ) ), $out['counts'] );
	}

	public function testTheLoaderAndTheDropInsAreThoseOfWordPressAndThisPlugin(): void {
		self::assertSame( \AB_MCP_Preview_Protection::LOADER_FILE, AB_MCP_Sync_Env::LOADER );
		self::assertSame( array( 'advanced-cache.php', 'db.php', 'db-error.php', 'install.php', 'maintenance.php', 'object-cache.php', 'php-error.php', 'fatal-error-handler.php' ), AB_MCP_Sync_Env::DROPINS, 'The integration suite holds them against _get_dropins().' );
		$this->file( 'site.php', '<?php' );
		$this->file( 'sub/inner.php', '<?php' );
		self::assertSame( array( 'bytes' => 5, 'sha256' => hash( 'sha256', '<?php' ) ), AB_MCP_Sync_Env::file_hash( $this->dir . '/site.php' ) );
		self::assertSame( array( 'bytes' => null, 'sha256' => null ), AB_MCP_Sync_Env::file_hash( $this->dir . '/sub' ), 'A folder is no file.' );
	}

	public function testTheHeadOfAFileIsReadAsGetFileDataReadsIt(): void {
		$this->file( 'p.php', "<?php\n/**\n * Plugin Name: Shop */\n * Version:   2.1.0 \r * Author: x\n */" );
		self::assertSame( array( 'Plugin Name' => 'Shop', 'Version' => '2.1.0', 'Text Domain' => '' ), AB_MCP_Sync_Env::head( $this->dir . '/p.php', array( 'Plugin Name', 'Version', 'Text Domain' ) ), 'Without the end of the comment, a carriage return as a line end, a header it does not name empty.' );
		$this->file( 'q.php', '<?php // Version: 3 ?>' . str_repeat( 'x', 9000 ) . "\n * Plugin Name: Late" );
		self::assertSame( array( 'Version' => '3', 'Plugin Name' => '' ), AB_MCP_Sync_Env::head( $this->dir . '/q.php', array( 'Version', 'Plugin Name' ) ), 'Without the end of PHP; the first 8 KiB only.' );
		$this->file( 'r.php', " * version: 1\n * Version: 2" );
		self::assertSame( '1', AB_MCP_Sync_Env::head( $this->dir . '/r.php', array( 'Version' ) )['Version'], 'The first line that names it, in any case.' );
		self::assertSame( array( 'Version' => '' ), AB_MCP_Sync_Env::head( $this->dir . '/none.php', array( 'Version' ) ) );
	}

	public function testThePluginsAreFoundAsGetPluginsFindsThem(): void {
		$this->file( 'hello.php', "<?php\n/* Plugin Name: Hello\n * Version: 1.7 */" );
		$this->file( 'readme.php', "<?php\n// No plugin.\n" );
		$this->file( 'notes.txt', 'Plugin Name: Not PHP' );
		$this->file( 'shop/shop.php', "<?php\n/* Plugin Name: Shop */" );
		$this->file( 'shop/inc/deep.php', "<?php\n/* Plugin Name: Too deep */" );
		$this->file( 'shop/.hidden.php', "<?php\n/* Plugin Name: Hidden */" );
		$this->file( '.git/x.php', "<?php\n/* Plugin Name: Hidden folder */" );
		$this->file( 'b/b.php', "<?php\n/* Plugin Name: B\n * Version: 0.1 */" );
		mkdir( $this->dir . '/folder.php' );
		self::assertSame( array( 'b/b.php' => '0.1', 'hello.php' => '1.7', 'shop/shop.php' => null ), AB_MCP_Sync_Env::plugin_files( $this->dir ), 'Its top level and one level down, with a name; a version null without one.' );
		self::assertSame( array(), AB_MCP_Sync_Env::plugin_files( $this->dir . '/none' ) );
		self::assertSame( array(), AB_MCP_Sync_Env::plugin_files( '' ) );
	}

	public function testTheThemesAreFoundAsSearchThemeDirectoriesFindsThem(): void {
		$this->file( 'one/twentyten/style.css', "/*\nTheme Name: Twenty Ten\nVersion: 4.5\n*/" );
		$this->file( 'one/group/child/style.css', "/*\nTheme Name: Child\n*/" );
		$this->file( 'one/group/child/deeper/style.css', "/* Theme Name: Too deep */" );
		$this->file( 'one/.hidden/style.css', '/* Theme Name: Hidden */' );
		$this->file( 'one/empty/index.php', '<?php' );
		$this->file( 'one/style.css', '/* Theme Name: Not a folder */' );
		$this->file( 'two/twentyten/style.css', "/* Theme Name: Twenty Ten\nVersion: 9 */" );
		$this->file( 'two/other/style.css', "/* Theme Name: Other\nVersion: 1 */" );
		self::assertSame( array( 'group/child' => null, 'twentyten' => '4.5', 'other' => '1' ), AB_MCP_Sync_Env::theme_dirs( array( $this->dir . '/one/', $this->dir . '/two', $this->dir . '/none' ) ), 'A folder with style.css, else one level down; the first root wins.' );
	}

	public function testWithoutAPackageOfTheEnvironmentItIsOneEntryNotComparedWithTheWay(): void {
		$out = AB_MCP_Sync_Env::without();
		self::assertCount( 1, $out['entries'] );
		$e = $out['entries'][0];
		self::assertSame( array( 'environment', 'environment', 'not_compared', 'none' ), array( $e['kind'], $e['subtype'], $e['result'], $e['action'] ) );
		self::assertStringContainsString( 'purpose=env', $e['why'] );
		self::assertStringContainsString( 'environment', $e['why'] );
		self::assertSame( array(), $out['blocked'] );
	}

	public function testOnlyAUnitOfAKindTheSwapWritesIsTakenOverEvenWhereItsKindHasNoLock(): void {
		// unit_way(): the takeover is the swap of the code, which writes a
		// plugin or a theme (SWAPPED) and the files of the site (FILES). A
		// unit of another kind is never
		// taken over, also where no lock of its kind would hold it (every
		// kind of UNIT_KINDS has one today; the clause holds without it).
		$way   = new \ReflectionMethod( \AB_MCP_Sync_Decision::class, 'unit_way' );
		$entry = array(
			'kind'    => 'environment',
			'result'  => 'changed_on_staging',
			'action'  => 'none',
		);
		// Since Z8b branch 7 the files of the site are taken over as well
		// (FILES, F2), and since Z8b branch 8 a font file: the kinds no step
		// writes are the theme that runs (its own step, switch_theme) and
		// what is no unit.
		foreach ( array( 'theme_choice', 'dropin' ) as $kind ) {
			list( $got, $locks ) = $way->invoke( null, array( 'subtype' => $kind ) + $entry, $kind, array( 'files' => 'changed_on_staging' ), null );
			self::assertNotSame( 'take_over', $got['action'], $kind );
			self::assertSame( array(), $locks, $kind );
		}
		foreach ( array( 'plugin', 'mu_plugin', 'language', 'upload', 'font' ) as $kind ) {
			list( $got ) = $way->invoke( null, array( 'subtype' => $kind ) + $entry, $kind, array( 'files' => 'changed_on_staging' ), null );
			self::assertSame( 'take_over', $got['action'], $kind . ' is taken over.' );
		}
	}

	/* ------------------------------------- the files of the site (Z8b branch 7) */

	/** A must-use file, a language file and a file of the uploads, by kind. */
	private const SITE_FILES = array(
		'mu_plugin' => 'site.php',
		'language'  => 'plugins/shop-de_CH.mo',
		'upload'    => '2026/11/list.pdf',
	);

	/** The pair of a file of the site, active, its files by the base $base on both sides. */
	private static function site_file_pair( string $kind, string $ref, int $id, string $base = 'b' ): array {
		return array(
			'id'           => $id,
			'kind'         => $kind,
			'staging_ref'  => $ref,
			'live_ref'     => $ref,
			'state'        => 'active',
			'canon'        => \AB_MCP_Sync_Canon::VERSION,
			'base_live'    => str_repeat( $base, 64 ),
			'base_staging' => str_repeat( $base, 64 ),
			'base_extra'   => null,
		);
	}

	/**
	 * Prüft: T7-F2-1 (Z8b branch 7, F2; G1, Ü3). A must-use file, a language
	 * file .mo and a PDF in uploads/2026/11/, each with its pair and base:
	 * changed on staging, offered (take_over); only on staging, made
	 * (create); changed on both sides, locked (code:live_changed), nothing
	 * offered; only on this site, kept (keep), never touched, also where the
	 * type rule would refuse its name; removed on staging and changed here
	 * since, kept.
	 * Sonst: the files stay «locked», or a file only on this site is touched.
	 * Rotbeleg G1: with «null === $s ? 'keep' :» taken out of unit_item()
	 * (a unit on one side, without a pair), «only here» is red.
	 */
	public function testAFileOfTheSiteIsOfferedChangedMadeOrLockedAndOneOnlyHereIsKept(): void {
		// With the entrance of the code here, so that the choice of limit 13
		// is open at all: a file of the site in conflict stays locked all the
		// same (only a plugin or theme is offered a choice).
		require_once dirname( __DIR__ ) . '/includes/sync/class-sync-push.php';
		\AB_MCP_Sync_Push::admit_code( SyncEnvTrialPlan::class );
		$id = 20;
		foreach ( self::SITE_FILES as $kind => $ref ) {
			$pair = array( self::site_file_pair( $kind, $ref, ++$id ) );
			$key  = $kind . ':' . $ref;
			$e    = self::judged( array( self::file_unit( $kind, $ref, 'c' ) ), array( self::file_unit( $kind, $ref ) ), $pair )[ $key ];
			self::assertSame( array( 'changed_on_staging', 'take_over' ), array( $e['result'], $e['action'] ), "$kind: changed on staging, offered." );
			self::assertArrayNotHasKey( 'locks', $e, $kind );
			$e = self::judged( array( self::file_unit( $kind, $ref, 'c' ) ), array() )[ $key ];
			self::assertSame( array( 'only_staging', 'create' ), array( $e['result'], $e['action'] ), "$kind: only on staging, made." );
			self::assertArrayNotHasKey( 'locks', $e, $kind );
			$e = self::judged( array( self::file_unit( $kind, $ref, 'c' ) ), array( self::file_unit( $kind, $ref, 'd' ) ), $pair )[ $key ];
			self::assertSame( array( 'conflict', 'locked', 'code:live_changed' ), array( $e['result'], $e['action'], $e['locks'][0]['key'] ), "$kind: changed on both sides, nothing offered." );
			self::assertArrayNotHasKey( 'choices', $e, $kind );
			$e = self::judged( array(), array( self::file_unit( $kind, $ref ) ) )[ $key ];
			self::assertSame( array( 'only_live', 'keep' ), array( $e['result'], $e['action'] ), "$kind: only on this site, kept (G1)." );
			self::assertArrayNotHasKey( 'locks', $e, $kind );
			$e = self::judged( array(), array( self::file_unit( $kind, $ref, 'd' ) ), $pair )[ $key ];
			self::assertSame( array( 'deleted_against_changed_live', 'keep' ), array( $e['result'], $e['action'] ), "$kind: removed on staging, changed here since: kept." );
		}
		foreach ( array( 'upload' => '2026/11/x.php', 'language' => 'de_DE.php' ) as $kind => $ref ) {
			$e = self::judged( array(), array( self::file_unit( $kind, $ref ) ) )[ $kind . ':' . $ref ];
			self::assertSame( array( 'only_live', 'keep' ), array( $e['result'], $e['action'] ), "$ref: only on this site, kept, never locked." );
			self::assertArrayNotHasKey( 'locks', $e, $ref );
		}
	}

	/**
	 * Prüft: T7-F2-2 (Z8b branch 7, F2; G2). The type rule by name in the
	 * uploads (AB_MCP_Sync_File_Kind::admit()): x.php, x.phtml, x.php.jpg,
	 * .htaccess, .user.ini, web.config, a file without an ending and a type
	 * the account may not upload are refused (files:code_in_uploads), also
	 * for an account with unfiltered_upload or every right; a PDF and a JPG
	 * are free. In the report such a name is locked with its way where a
	 * takeover would write, with or without a pair; a held name as well, as
	 * the report does not know it. With the path of the file its content too.
	 * Sonst: PHP would come onto the live site over the uploads, with mere
	 * rights to upload.
	 * Rotbeleg G2: with «|| self::php_in( $name )» taken out of admit(),
	 * x.php.jpg is admitted (red).
	 */
	public function testTheTypeRuleByNameLocksCodeInTheUploadsWithItsWay(): void {
		$always  = array( '2026/11/x.php', '2026/11/x.phtml', '2026/11/x.php.jpg', '2026/11/X.PHP.JPG', '2026/11/x.php.', '2026/11/x.pht.png', '2026/11/x.phar', '.htaccess', '2026/11/.htaccess', '2026/11/.htpasswd', '2026/11/.user.ini', '2026/11/php.ini', 'web.config', '2026/11/README', '2026/11/x.svg', '2026/11/x.exe' );
		$account = array( '2026/11/x.html', '2026/11/x.js' );
		$free    = array( '2026/11/list.pdf', '2026/11/photo.jpg', '2026/11/Photo.JPEG' );
		$cases   = array(
			'no right'          => array( null, true ),
			'unfiltered_upload' => array( static fn( string $cap ): bool => in_array( $cap, array( 'upload_files', 'unfiltered_upload' ), true ), true ),
			// unfiltered_html lets WordPress upload html and js (get_allowed_mime_types()).
			'every right'       => array( static fn(): bool => true, false ),
		);
		foreach ( $cases as $case => list( $can, $html_refused ) ) {
			$GLOBALS['ab_test_can'] = $can;
			foreach ( $always as $ref ) {
				self::assertSame( 'files:code_in_uploads', \AB_MCP_Sync_File_Kind::admit( 'upload', $ref ), "$ref, $case." );
			}
			foreach ( $account as $ref ) {
				self::assertSame( $html_refused ? 'files:code_in_uploads' : null, \AB_MCP_Sync_File_Kind::admit( 'upload', $ref ), "$ref, $case." );
			}
			foreach ( $free as $ref ) {
				self::assertNull( \AB_MCP_Sync_File_Kind::admit( 'upload', $ref ), "$ref, $case." );
			}
		}
		$GLOBALS['ab_test_can'] = null;
		add_filter( 'upload_mimes', static fn( array $t ): array => array_diff_key( $t, array( 'pdf' => 1 ) ) );
		self::assertSame( 'files:code_in_uploads', \AB_MCP_Sync_File_Kind::admit( 'upload', '2026/11/list.pdf' ), 'A type this account may not upload (upload_mimes).' );
		unset( $GLOBALS['ab_test_filters']['upload_mimes'] );

		// In the report: locked with its way, where a takeover would write.
		$e = self::one( self::file_unit( 'upload', '2026/11/x.php.jpg' ), null );
		self::assertSame( array( 'only_staging', 'locked', array( 'files:code_in_uploads', 'Z8' ) ), array( $e['result'], $e['action'], self::lock_of( $e ) ) );
		self::assertStringContainsString( 'by hand (SFTP)', $e['locks'][0]['reason'], 'With its way.' );
		self::assertStringContainsString( 'unfiltered_upload lifts none of it', $e['locks'][0]['reason'] );
		self::assertStringContainsString( 'new report', $e['locks'][0]['reason'] );
		$pair = array( self::site_file_pair( 'upload', '2026/11/x.php.jpg', 30 ) );
		$e    = self::judged( array( self::file_unit( 'upload', '2026/11/x.php.jpg', 'c' ) ), array( self::file_unit( 'upload', '2026/11/x.php.jpg' ) ), $pair )['upload:2026/11/x.php.jpg'];
		self::assertSame( array( 'changed_on_staging', 'locked', array( 'files:code_in_uploads' ) ), array( $e['result'], $e['action'], array_column( $e['locks'], 'key' ) ), 'With a pair as well: never offered.' );
		$e = self::judged( array(), array( self::file_unit( 'upload', '2026/11/x.php.jpg' ) ), $pair )['upload:2026/11/x.php.jpg'];
		self::assertSame( array( 'deleted_on_staging', 'locked' ), array( $e['result'], $e['action'] ), 'Nor removed.' );
		$e = self::one( self::file_unit( 'upload', '2026/11/x.php.jpg' ), self::file_unit( 'upload', '2026/11/x.php.jpg' ) );
		self::assertSame( array( 'equal', 'none' ), array( $e['result'], $e['action'] ), 'Equal: nothing is written, nothing to lock.' );
		$held = array( 'held' => 'credential_field' ) + self::file_unit( 'upload', AB_MCP_Sync_Env::hashed( '2026/11/password=EXAMPLE.php' ) );
		ksort( $held );
		$e = self::one( $held, null );
		self::assertSame( array( 'only_staging', 'locked', 'files:code_in_uploads' ), array( $e['result'], $e['action'], $e['locks'][0]['key'] ), 'A held name: the report does not know it, so the rule cannot admit it.' );

		// With the path of the file (the stage of Pro): its content as well.
		$this->file( 'x.jpg', "<?php echo 1;\n" );
		$this->file( 'photo.jpg', "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00" );
		$this->file( 'list.pdf', "%PDF-1.4\n%\xe2\xe3\xcf\xd3\n1 0 obj\n<<>>\nendobj\n" );
		self::assertSame( 'files:code_in_uploads', \AB_MCP_Sync_File_Kind::admit( 'upload', '2026/11/x.jpg', $this->dir . '/x.jpg' ), 'PHP in x.jpg.' );
		self::assertNull( \AB_MCP_Sync_File_Kind::admit( 'upload', '2026/11/photo.jpg', $this->dir . '/photo.jpg' ) );
		self::assertNull( \AB_MCP_Sync_File_Kind::admit( 'upload', '2026/11/list.pdf', $this->dir . '/list.pdf' ) );
	}

	/**
	 * A style sheet in the uploads (rule R5 of «Ablage»). Prüft: WordPress
	 * reads its content as plain text and refuses it for every account, so
	 * the name is locked already, in the report where only the copy has it as
	 * well; where this server cannot read a type by the content, the name
	 * alone counts, as in WordPress. A script, whose content WordPress mostly
	 * knows, is asked by its content only.
	 * Sonst: the question announces files no run ever writes.
	 */
	public function testAStyleSheetInTheUploadsIsLockedByItsName(): void {
		$GLOBALS['ab_test_can'] = static fn(): bool => true;
		// As WordPress 7.1.3 (wp_get_mime_types()).
		add_filter( 'upload_mimes', static fn( array $t ): array => $t + array( 'css' => 'text/css' ) );
		try {
			foreach ( array( '2026/12/x.css', 'theme-styles/Post-7.CSS' ) as $ref ) {
				self::assertSame( 'files:code_in_uploads', \AB_MCP_Sync_File_Kind::admit( 'upload', $ref ), $ref );
				$e = self::one( self::file_unit( 'upload', $ref ), null );
				self::assertSame( array( 'only_staging', 'locked', array( 'files:code_in_uploads', 'Z8' ), 1 ), array( $e['result'], $e['action'], self::lock_of( $e ), \AB_MCP_Transfer::stayed( $e ) ), "$ref counts with what stays." );
			}
			self::assertNull( \AB_MCP_Sync_File_Kind::admit( 'upload', '2026/12/x.js' ) );
			\AB_MCP_Test_Seam::install( \AB_MCP_Sync_File_Kind::class, 'naht_sync_file_kind', \AB_MCP_Sync_File_Kind_Calls::class, array( array( 'method' => 'fileinfo', 'kind' => 'return', 'value' => false ) ) );
			self::assertNull( \AB_MCP_Sync_File_Kind::admit( 'upload', '2026/12/x.css' ), 'Without fileinfo WordPress takes it.' );
		} finally {
			\AB_MCP_Test_Seam::restore_all();
			unset( $GLOBALS['ab_test_filters']['upload_mimes'] );
			$GLOBALS['ab_test_can'] = null;
		}
	}

	/**
	 * Prüft: T7-F2-4 (Z8b branch 7, F2; Ü4, Ü5), since limit 12 of Z8b the
	 * caches of builders: what the root of the uploads counts (the caches,
	 * elementor/css) is locked with its reason and way (check the pages,
	 * let the builder write them anew) under a key of its own
	 * (env:upload_caches; the reason of env:uploads is stored as it was), of
	 * no stage (Z8), never offered; uploads moved by code (a filter, a
	 * network of sites): no unit of the uploads is read, and a file the
	 * other side has is not compared, so no file unit is offered.
	 * Sonst: the CSS of another post with the same ID would be overwritten,
	 * or the reason still says the folders of plugins are never taken over.
	 */
	public function testTheCachesOfTheUploadsAreCountedOnlyAndUploadsMovedByCodeOfferNoFile(): void {
		$f = array( 'attached' => 0, 'bytes' => 10, 'complete' => true, 'env' => 'files', 'files' => 2, 'ref' => 'uploads', 'skipped' => 0, 'why' => null );
		foreach ( array( 'the same' => $f, 'other files' => array( 'files' => 3, 'bytes' => 99 ) + $f ) as $case => $live ) {
			$e = self::one( $f, $live );
			self::assertSame( array( 'locked', array( 'env:upload_caches', 'Z8' ) ), array( $e['action'], self::lock_of( $e ) ), $case );
			self::assertStringContainsString( 'for each post by its ID (such as elementor/css)', $e['locks'][0]['reason'], $case );
			self::assertStringContainsString( 'Every other folder of uploads is compared file by file.', $e['locks'][0]['reason'], $case );
			self::assertStringContainsString( 'Check the pages on this site after the run', $e['locks'][0]['reason'], $case . ': with its way.' );
			self::assertStringNotContainsString( 'compared from', $e['words'], $case . ': no stage compares them.' );
			self::assertArrayNotHasKey( 'choices', $e, $case );
		}
		$GLOBALS['ab_test_multisite'] = true;
		self::assertSame( array( 'dir' => '', 'why' => 'by_code' ), AB_MCP_Sync_Env::unit_base( 'upload' ), 'Uploads moved by code: no unit of them is read.' );
		$GLOBALS['ab_test_multisite'] = false;
		$root = self::unit( 'upload', '*', array( 'form' => 'root', 'complete' => false, 'hash' => null, 'files' => 0, 'bytes' => 0, 'cause' => 'by_code' ) );
		$all  = self::judged( array( self::file_unit( 'upload', '2026/11/list.pdf' ) ), array( $root ) );
		self::assertSame( array( 'not_compared', 'none' ), array( $all['upload:2026/11/list.pdf']['result'], $all['upload:2026/11/list.pdf']['action'] ), 'Not offered.' );
		self::assertStringContainsString( 'code decides', $all['upload:2026/11/list.pdf']['why'] );
	}

	/**
	 * Prüft: T7-F2-5 (Z8b branch 7, F2; Fable 5). A must-use file, a language
	 * file and a file of the uploads are proposed for a pair
	 * (AB_MCP_Sync_Unit_Proposal::KINDS): equal as active, differing with the
	 * modes of their part files; the confirmation takes the base of the part
	 * files from each line (set_unit_base(), by unit_part()); with that pair
	 * the report offers a file changed on staging (take_over) and one removed
	 * on staging and unchanged here (remove), and does not propose it again.
	 * A name the type rule refuses is not paired, its lock beside it.
	 * Sonst: changed and removed files are never offered, only made.
	 */
	public function testAFileOfTheSiteIsProposedForAPairAndWithItsBaseOfferedForTakeoverAndRemoval(): void {
		require_once dirname( __DIR__ ) . '/includes/sync/class-sync-unit-proposal.php';
		$part = new \ReflectionMethod( \AB_MCP_Sync_Pairs::class, 'unit_part' );
		$id   = 40;
		foreach ( self::SITE_FILES as $kind => $ref ) {
			$line = self::file_unit( $kind, $ref );
			$out  = \AB_MCP_Sync_Unit_Proposal::entries( array( $line, self::whole() ), array( $line, self::whole() ), array() );
			self::assertCount( 1, $out['entries'], $kind );
			$one = $out['entries'][0];
			self::assertSame( array( 'equal', $kind, $ref, true, 'active', array( 'files' => 'equal' ) ), array( $one['category'], $one['kind'], $one['ref'], $one['unit'], $one['confirm'], $one['parts'] ), $kind );
			$one = \AB_MCP_Sync_Unit_Proposal::entries( array( self::file_unit( $kind, $ref, 'c' ), self::whole() ), array( $line, self::whole() ), array() )['entries'][0];
			self::assertSame( array( 'differs', 'modes', array( 'files' => 'differs' ) ), array( $one['category'], $one['confirm'], $one['parts'] ), $kind );
			self::assertSame( str_repeat( 'b', 64 ), $part->invoke( null, $kind, 'files', $line ), $kind . ': the base the confirmation sets.' );
			$pair = array( self::site_file_pair( $kind, $ref, ++$id ) );
			self::assertSame( 'take_over', self::judged( array( self::file_unit( $kind, $ref, 'c' ) ), array( $line ), $pair )[ $kind . ':' . $ref ]['action'], $kind );
			$e = self::judged( array(), array( $line ), $pair )[ $kind . ':' . $ref ];
			self::assertSame( array( 'deleted_on_staging', 'remove' ), array( $e['result'], $e['action'] ), $kind );
			$out = \AB_MCP_Sync_Unit_Proposal::entries( array( $line, self::whole() ), array( $line, self::whole() ), $pair );
			self::assertSame( array( array(), 1 ), array( $out['entries'], $out['paired'] ), $kind . ': paired, not proposed again.' );
		}
		$one = \AB_MCP_Sync_Unit_Proposal::entries( array( self::file_unit( 'upload', '2026/11/x.php', 'c' ), self::whole() ), array( self::file_unit( 'upload', '2026/11/x.php' ), self::whole() ), array() )['entries'][0];
		self::assertSame( array( 'not_compared', array( 'files:code_in_uploads' ) ), array( $one['category'], array_column( $one['locks'], 'key' ) ) );
	}

	/**
	 * Prüft: T7-F2-6 (Z8b branch 7, F2; Fable HOCH). In the folder of the
	 * languages only the language files of WordPress: .mo, .po, .json and
	 * .l10n.php are admitted; de_DE.php, x.php, x.phtml and any other file
	 * are refused (files:language_type) with its way. .l10n.php and every
	 * must-use file run (runs()), so a run releases them only by their
	 * number in accept (Pro); no other file of the site runs.
	 * Sonst: PHP would come onto the live site over the folder of the
	 * languages without a release.
	 */
	public function testInTheFolderOfTheLanguagesOnlyTheLanguageFilesOfWordPressAreAdmitted(): void {
		foreach ( array( 'de_DE.php', 'x.php', 'x.phtml', 'plugins/x.php', 'de_DE.mo.php', 'x.php.mo', 'x.phtml.po', 'x.txt', 'readme', '.mo', 'x.l10n.php.php', 'x.php.l10n.php' ) as $ref ) {
			self::assertSame( 'files:language_type', \AB_MCP_Sync_File_Kind::admit( 'language', $ref ), $ref );
		}
		foreach ( array( 'de_DE.mo', 'DE_DE.MO', 'plugins/akismet-de_CH.po', 'themes/x-de_CH.json', 'de_DE-0d1e2f.json', 'admin-de_CH.l10n.php', 'plugins/shop-de_CH.l10n.php' ) as $ref ) {
			self::assertNull( \AB_MCP_Sync_File_Kind::admit( 'language', $ref ), $ref );
		}
		self::assertNull( \AB_MCP_Sync_File_Kind::admit( 'mu_plugin', 'loader/x.php' ), 'A must-use file has no rule of its type: it runs.' );
		foreach ( array( array( 'mu_plugin', 'site.php' ), array( 'mu_plugin', 'loader' ), array( 'language', 'admin-de_CH.l10n.php' ), array( 'language', 'PLUGINS/X.L10N.PHP' ) ) as list( $kind, $ref ) ) {
			self::assertTrue( \AB_MCP_Sync_File_Kind::runs( $kind, $ref ), "$kind $ref" );
		}
		foreach ( array( array( 'language', 'de_DE.mo' ), array( 'language', 'de_DE.json' ), array( 'upload', '2026/11/x.l10n.php' ), array( 'font', 'x.woff2' ) ) as list( $kind, $ref ) ) {
			self::assertFalse( \AB_MCP_Sync_File_Kind::runs( $kind, $ref ), "$kind $ref" );
		}
		$e = self::one( self::file_unit( 'language', 'de_DE.php' ), null );
		self::assertSame( array( 'only_staging', 'locked', array( 'files:language_type', 'Z8' ) ), array( $e['result'], $e['action'], self::lock_of( $e ) ) );
		self::assertStringContainsString( 'by hand (SFTP)', $e['locks'][0]['reason'], 'With its way.' );
		self::assertSame( array( 'only_staging', 'create' ), array_values( array_intersect_key( self::one( self::file_unit( 'language', 'de_DE.mo' ), null ), array_flip( array( 'result', 'action' ) ) ) ) );
	}

	/**
	 * Prüft: (a) of the fix of branch 7 (Codex HOCH 1, Fable M2). A file of
	 * the uploads is a unit only outside the file lists of the attachments,
	 * so the side without its line may hold it as a file of an attachment:
	 * with its pair, removed on staging where staging now lists it in an
	 * attachment, it is not removed but locked (files:media_file, Z8) with
	 * its reason and way; the same where the file lists of a side were not
	 * read whole or not sent (a staging site of an earlier version). Only on
	 * staging where this site lists it in one, it is made since limit 11 of
	 * Z8b (G-7-1): the lists of its folder apart, both read whole, staging
	 * holds it outside its own, and whether a list here names its path the
	 * plan of Pro asks (named_by(), code:attached). Where the file lists of
	 * its folder are the same on both sides it is removed or made as before,
	 * also beside another folder whose lists differ; a file only on this
	 * site is kept, never locked.
	 * Sonst: the report offers to remove here a file staging still has, or a
	 * loose file of a month folder never comes while the media libraries
	 * differ (limit 11).
	 */
	public function testAFileOfTheUploadsThatMayBeAFileOfAnAttachmentOnOneSideIsNeitherMadeNorRemoved(): void {
		$ref  = '2026/11/list.pdf';
		$key  = 'upload:' . $ref;
		$pair = array( self::site_file_pair( 'upload', $ref, 40 ) );
		$here = self::media( array( '2026/11' => array( '2026/11/photo.jpg' ) ) );
		$with = self::media( array( '2026/11' => array( '2026/11/photo.jpg', $ref ) ) );
		$e    = self::judged( array( $with ), array( $here, self::file_unit( 'upload', $ref ) ), $pair )[ $key ];
		self::assertSame( array( 'deleted_on_staging', 'locked', array( array( 'files:media_file', 'Z8' ) ) ), array( $e['result'], $e['action'], array_map( static fn( array $l ): array => array( $l['key'], $l['stage'] ), $e['locks'] ) ), 'A file of an attachment on staging now: never removed here.' );
		self::assertStringContainsString( 'neither made nor removed', $e['locks'][0]['reason'] );
		self::assertStringContainsString( 'by hand (SFTP)', $e['locks'][0]['reason'], 'With its way.' );
		$e = self::judged( array( $here, self::file_unit( 'upload', $ref ) ), array( $with ) )[ $key ];
		self::assertSame( array( 'only_staging', 'create' ), array( $e['result'], $e['action'] ), 'Limit 11: the lists of its folder apart, read whole on both sides: made; Pro asks the lists here in its plan.' );
		self::assertArrayNotHasKey( 'locks', $e );
		$unread = array( 'cause' => 'attachments_unreadable', 'complete' => false, 'env' => 'attached', 'groups' => null, 'ref' => 'uploads', 'unsure' => null );
		foreach ( array( 'not read whole' => array( $unread ), 'not sent' => array() ) as $case => $staging ) {
			$all = AB_MCP_Sync_Env::compare( array_merge( $staging, array( self::whole() ) ), array( $here, self::file_unit( 'upload', $ref ), self::whole() ), $pair )['entries'];
			self::assertSame( array( 'locked', 'files:media_file' ), array( $all[0]['action'], $all[0]['locks'][0]['key'] ), "The file lists of staging $case: not removed." );
		}
		// The same file lists in its folder: removed or made as before.
		$other = self::media( array( '2026/11' => array( '2026/11/photo.jpg' ), '2026/12' => array( '2026/12/new.jpg' ) ) );
		$e     = self::judged( array( $other ), array( $here, self::file_unit( 'upload', $ref ) ), $pair )[ $key ];
		self::assertSame( array( 'deleted_on_staging', 'remove' ), array( $e['result'], $e['action'] ), 'Its folder alike, another folder apart: removed.' );
		self::assertArrayNotHasKey( 'locks', $e );
		$e = self::judged( array( $here, self::file_unit( 'upload', $ref ) ), array( $here ) )[ $key ];
		self::assertSame( array( 'only_staging', 'create' ), array( $e['result'], $e['action'] ), 'Made.' );
		$e = self::judged( array( $with ), array( $here, self::file_unit( 'upload', $ref ) ) )[ $key ];
		self::assertSame( array( 'only_live', 'keep' ), array( $e['result'], $e['action'] ), 'Only here: kept, never locked.' );
		self::assertArrayNotHasKey( 'locks', $e );
	}

	/**
	 * Prüft: (c) of the fix of branch 7 (Fable M1, second part): the folder
	 * of a kind of units that cannot be addressed on a site (is_dir() and
	 * file_exists() false: rights, open_basedir) is not read (its line of
	 * form root, unreadable), never empty; only where a folder above it
	 * lists without the way to it is the kind absent (no units, as a site
	 * without a must-use folder). A unit paired and unchanged on the other
	 * side is then not compared, neither removed nor made.
	 * Sonst: every paired unit of the kind shows as removed on staging, and
	 * the report offers to remove it here.
	 */
	public function testAFolderOfAKindThatCannotBeAddressedIsNotReadNeverEmpty(): void {
		if ( 0 === posix_geteuid() ) {
			self::markTestSkipped( 'root reads every folder.' );
		}
		$step  = new \ReflectionMethod( AB_MCP_Sync_Env::class, 'unit_step' );
		$lines = static function ( string $root ) use ( $step ): array {
			\AB_MCP_Test_Seam::install( \AB_MCP_Sync_File_Manifest::class, 'naht_sync_file_manifest', \AB_MCP_Sync_File_Manifest_Calls::class, array( array( 'method' => 'theme_root', 'kind' => 'return', 'value' => $root ) ) );
			$first = true;
			try {
				return $step->invokeArgs( null, array( 'theme', null, INF, 100, 'staging', &$first, true ) )['lines'];
			} finally {
				\AB_MCP_Test_Seam::restore_all();
			}
		};
		mkdir( $this->dir . '/shut' );
		chmod( $this->dir . '/shut', 0000 );
		$root = $lines( $this->dir . '/shut/themes' );
		self::assertSame( array( array( 'theme', '*', 'root', 'unreadable' ) ), array_map( static fn( array $l ): array => array( $l['env'], $l['ref'], $l['form'], $l['cause'] ), $root ), 'Not to be addressed: not read.' );
		self::assertSame( array(), $lines( $this->dir . '/themes' ), 'The folder above lists without it: absent.' );
		self::assertSame( array(), $lines( $this->dir . '/none/themes' ), 'A folder further up lists without the way to it: absent.' );
		$pair = array( 'id' => 9, 'kind' => 'theme', 'staging_ref' => 't', 'live_ref' => 't', 'state' => 'active', 'canon' => \AB_MCP_Sync_Canon::VERSION, 'base_live' => str_repeat( 'a', 64 ), 'base_staging' => str_repeat( 'a', 64 ), 'base_extra' => null );
		$e    = self::judged( $root, array( self::unit( 'theme', 't' ) ), array( $pair ) )['theme:t'];
		self::assertSame( array( 'not_compared', 'none' ), array( $e['result'], $e['action'] ), 'Paired and unchanged here: not removed.' );
		self::assertSame( 'remove', self::judged( array(), array( self::unit( 'theme', 't' ) ), array( $pair ) )['theme:t']['action'], 'Absent where read whole: removed as before (Z8b branch 6).' );
	}

	/** The line attached as attached_line() writes it from one page of the reverse map (AB_MCP_Sync_Media::reverse()). */
	private static function attached_of( array $page ): array {
		\AB_MCP_Test_Seam::install( AB_MCP_Sync_Env::class, 'naht_sync_env', \AB_MCP_Sync_Env_Calls::class, array( array( 'method' => 'attached', 'kind' => 'return', 'value' => $page ) ) );
		try {
			return ( new \ReflectionMethod( AB_MCP_Sync_Env::class, 'attached_line' ) )->invoke( null, INF );
		} finally {
			\AB_MCP_Test_Seam::restore_all();
		}
	}

	/**
	 * Prüft: (a') of the second fix of branch 7 (Codex, astra round of
	 * branch 7, point 1; the lead decided on an invariant, not a way). A path
	 * of a list of this site that does not map safely to a path under the
	 * uploads (here _wp_attached_file stored absolute) makes the list of its
	 * folder not complete (unsure in the line attached): a file of that
	 * folder this site has and staging lacks, with its pair, is not removed
	 * but locked (files:media_file) with its reason; one only on staging is
	 * not made; unsure on both sides, still locked. Another folder unsure
	 * leaves a file of a folder whose lists are alike removed as before.
	 * Sonst: the line calls the list complete while it leaves out a file of
	 * an attachment, and the report offers to remove that file here.
	 */
	public function testAPathOfAnAttachmentThatDoesNotMapSafelyLeavesTheListOfItsFolderNotComplete(): void {
		$base = '/srv/site/wp-content/uploads';
		$ref  = '2026/11/alt.jpg';
		$open = \AB_MCP_Sync_Media::unsure( $base . '/' . $ref, array( 'file' => $base . '/' . $ref ), '', $base );
		self::assertSame( array( $ref ), $open );
		$line = self::attached_of( array( 'paths' => array( '2026/11/photo.jpg' => array( 4 ) ), 'cursor' => null, 'complete' => true, 'unreadable' => array(), 'unsure' => $open ) );
		self::assertSame( self::media( array( '2026/11' => array( '2026/11/photo.jpg' ) ), array( '2026/11' ) ), $line, 'Its folder unsure; its list the paths that map.' );
		self::assertTrue( AB_MCP_Sync_Env::shaped( $line ) );
		$key  = 'upload:' . $ref;
		$pair = array( self::site_file_pair( 'upload', $ref, 41 ) );
		$here = self::media( array( '2026/11' => array( '2026/11/photo.jpg' ) ) );
		$e    = self::judged( array( $here ), array( $line, self::file_unit( 'upload', $ref ) ), $pair )[ $key ];
		self::assertSame( array( 'deleted_on_staging', 'locked', array( 'files:media_file' ) ), array( $e['result'], $e['action'], array_column( $e['locks'], 'key' ) ), 'Not mapped here, gone on staging: never removed here.' );
		self::assertStringContainsString( 'neither made nor removed', $e['locks'][0]['reason'] );
		$e = self::judged( array( $line, self::file_unit( 'upload', $ref ) ), array( $here ) )[ $key ];
		self::assertSame( array( 'only_staging', 'locked', 'files:media_file' ), array( $e['result'], $e['action'], $e['locks'][0]['key'] ), 'Not mapped on staging: never made here.' );
		$e = self::judged( array( $line ), array( $line, self::file_unit( 'upload', $ref ) ), $pair )[ $key ];
		self::assertSame( array( 'locked', 'files:media_file' ), array( $e['action'], $e['locks'][0]['key'] ), 'Unsure on both sides: still locked.' );
		$other = self::media( array( '2026/11' => array( '2026/11/photo.jpg' ) ), array( '2026/12' ) );
		$e     = self::judged( array( $here ), array( $other, self::file_unit( 'upload', $ref ) ), $pair )[ $key ];
		self::assertSame( array( 'deleted_on_staging', 'remove' ), array( $e['result'], $e['action'] ), 'Another folder unsure, its own alike: removed as before.' );
		self::assertArrayNotHasKey( 'locks', $e );
	}

	/**
	 * Prüft: (e) of the second fix of branch 7. The line attached is read
	 * only where it is asked for (read() with $attached, which wp_site_export
	 * takes from attachment_lists, default false): without it a part holds
	 * no kind of line a production site with 4.21.0 does not know (its
	 * LINES), each line in its shape, and the reading goes on with the next
	 * step; there a file of the uploads only staging has is locked with the
	 * way that names the parameter. With it the line is there, and a
	 * production site of this version with the same lists offers the file
	 * (create, no files:media_file).
	 * Sonst: a production site with 4.20.0 or 4.21.0 refuses every package
	 * of the environment of a staging site of this version, or the lock
	 * names no way to the lists.
	 */
	public function testTheFileListsOfTheAttachmentsAreReadOnlyWhereAskedFor(): void {
		$page = array( 'paths' => array( '2026/11/photo.jpg' => array( 4 ) ), 'cursor' => null, 'complete' => true, 'unreadable' => array(), 'unsure' => array() );
		\AB_MCP_Test_Seam::install( AB_MCP_Sync_Env::class, 'naht_sync_env', \AB_MCP_Sync_Env_Calls::class, array( array( 'method' => 'attached', 'kind' => 'return', 'value' => $page ) ) );
		AB_MCP_Sync_Env::$clock = static fn(): float => 1000.0;
		$step    = array_search( 'attached', AB_MCP_Sync_Env::STEPS, true );
		$state   = array( 'after' => null, 'attached' => 0, 'bytes' => 0, 'files' => 0, 'seq' => 1, 'skipped' => 0, 'step' => $step, 'walk' => str_repeat( 'ab', 16 ) );
		$without = AB_MCP_Sync_Env::read( $state, 0, 4000, 'staging', false );
		$with    = AB_MCP_Sync_Env::read( $state, 0, 4000, 'staging', true );
		\AB_MCP_Test_Seam::restore_all();
		// The kinds of lines of 4.21.0 (LINES at 1e1a527e); only attached is new since, the fields of the others are the same.
		$known = array( 'page', 'core', 'core_files', 'plugin', 'theme', 'mu_plugin', 'language', 'font', 'upload', 'entries', 'theme_choice', 'dropin', 'host', 'table', 'tables', 'files' );
		self::assertSame( array( 'attached' ), array_values( array_diff( array_keys( AB_MCP_Sync_Env::LINES ), $known ) ) );
		self::assertSame( array( 'page' ), array_column( $without['lines'], 'env' ), 'Not asked for: no line attached.' );
		foreach ( $without['lines'] as $line ) {
			self::assertContains( $line['env'], $known );
			self::assertTrue( AB_MCP_Sync_Env::shaped( $line ) );
		}
		self::assertSame( $step + 1, $without['state']['step'], 'The step passed, the reading goes on.' );
		self::assertSame( array( 'page', 'attached' ), array_column( $with['lines'], 'env' ), 'Asked for: the line attached.' );
		$lists = self::media( array( '2026/11' => array( '2026/11/photo.jpg' ) ) );
		self::assertSame( $lists, $with['lines'][1] );
		$ref = '2026/11/neu.pdf';
		$all = AB_MCP_Sync_Env::compare( array( self::file_unit( 'upload', $ref ), self::whole() ), array( $lists, self::whole() ) )['entries'];
		self::assertSame( array( 'only_staging', 'locked', 'files:media_file' ), array( $all[0]['result'], $all[0]['action'], $all[0]['locks'][0]['key'] ), 'Not sent: not made.' );
		self::assertStringContainsString( 'wp_site_export, purpose=env and attachment_lists=true', $all[0]['locks'][0]['reason'], 'With the way to the lists, the parameter by its name.' );
		self::assertStringContainsString( '4.22.0 or later', $all[0]['locks'][0]['reason'] );
		$e = self::judged( array( $with['lines'][1], self::file_unit( 'upload', $ref ) ), array( $lists ) )[ 'upload:' . $ref ];
		self::assertSame( array( 'only_staging', 'create' ), array( $e['result'], $e['action'] ), 'Sent, the same lists: made.' );
		self::assertArrayNotHasKey( 'locks', $e );
	}

	/**
	 * Prüft: limit 12 of Z8b (GD-7-1), Free side, the reading. A folder at
	 * the top of the uploads other than a year folder holds units as a year
	 * folder does (eigen/a.pdf, also deeper, and a folder of a builder
	 * beside its cache); a cache a builder writes per post ID
	 * (UPLOAD_CACHES, each with its source) is no unit; the root of the
	 * uploads counts the caches and nothing else (not the units, the year
	 * folders, the fonts nor the folders of AlphaBridge).
	 * Sonst: the files of the folder of a plugin are only counted and never
	 * taken over (rot: counted), or the CSS of a post of this site with the
	 * same ID is overwritten by that of another post.
	 */
	public function testAFolderAtTheTopOfTheUploadsHoldsUnitsAndACacheOfABuilderIsCountedOnly(): void {
		$shop = array( 'wc-logs', 'woocommerce_transient_files', 'woocommerce_uploads/reports', 'wc-imports', 'product-feeds' );
		self::assertSame( array( 'elementor/css', 'bb-plugin/cache', 'bricks/css', 'oxygen/css', 'generateblocks', 'uag-plugin/assets', ...$shop ), array_keys( AB_MCP_Sync_Env::UPLOAD_CACHES ) );
		foreach ( AB_MCP_Sync_Env::UPLOAD_CACHES as $cache => $source ) {
			self::assertMatchesRegularExpression( in_array( $cache, $shop, true ) ? '/^WooCommerce: /' : '/^[A-Z][A-Za-z ]+: .*\bID\b/', $source, $cache . ': with its source, a file per post ID or what WooCommerce writes by itself.' );
		}
		$this->file( 'eigen/a.pdf', 'pdf!' );
		$this->file( 'eigen/sub/b.pdf', 'pdf' );
		$this->file( 'elementor/css/post-12.css', 'css' );
		$this->file( 'elementor/custom-icons/set/x.svg', 'svg' );
		$this->file( 'generateblocks/style-12.css', 'gb' );
		$this->file( '2026/11/list.pdf', 'pdf' );
		$this->file( 'fonts/a.woff2', 'f' );
		$this->file( 'ab-mcp-undo/x.json', '{}' );
		$this->file( 'top.txt', 't' );
		$walk  = array( 'until' => INF, 'visited' => 0, 'last' => null );
		$args  = array( 'upload', $this->dir, null, array( 'attached' => array() ), &$walk );
		$units = iterator_to_array( ( new \ReflectionMethod( AB_MCP_Sync_Env::class, 'candidates' ) )->invokeArgs( null, $args ), false );
		self::assertSame( array( '2026/11/list.pdf', 'eigen/a.pdf', 'eigen/sub/b.pdf', 'elementor/custom-icons/set/x.svg', 'top.txt' ), array_column( $units, 0 ), 'Units in every folder but the caches (rot: eigen counted).' );
		self::assertSame( array( 'unit' ), array_values( array_unique( array_column( $units, 1 ) ) ) );
		$skip = ( new \ReflectionMethod( AB_MCP_Sync_Env::class, 'skip_of' ) )->invoke( null, 'uploads' );
		$acc  = self::acc();
		self::assertSame( 'done', AB_MCP_Sync_Env::walk( $this->dir, null, $acc, PHP_INT_MAX, $skip, null, true ) );
		self::assertSame( array( 2, 5 ), array( $acc['files'], $acc['bytes'] ), 'The root counts the two caches only.' );
	}

	/**
	 * What WooCommerce writes into the uploads by itself (its logs, the
	 * receipts that expire, the reports for download, the files given to an
	 * import, the lists for other channels, an export of the products until
	 * it is downloaded, the database of the countries) is no unit, only
	 * counted in the root, at its place and nowhere else; the files a
	 * product sells and those of the same name elsewhere are units. An entry
	 * of the media library is left to its site by the same places, in any
	 * spelling.
	 */
	public function testWhatWooCommerceWritesIntoTheUploadsByItselfIsCountedOnly(): void {
		$own   = array(
			'wc-logs/fatal-errors-2026-12-26-ab.log',
			'wc-logs/.htaccess',
			'woocommerce_transient_files/2026-12-27/ab',
			'woocommerce_uploads/reports/wc-customers-report-export-1.csv',
			'woocommerce_uploads/reports/wc-customers-report-export-1.csv.headers',
			'woocommerce_uploads/reports/.htaccess',
			'wc-product-export-26-12-2026-1.csv',
			'wc-product-export-26-12-2026-1.csv.headers',
			'wc-imports/product-list.csv',
			'wc-imports/.htaccess',
			'product-feeds/feed-2026-12-26.json',
			'woocommerce_uploads/Ab1-GeoLite2-Country.mmdb',
		);
		$units = array(
			'2026/12/wc-logs/bild.pdf',
			'2026/12/wc-product-export-1.csv',
			'2026/12/woocommerce_uploads/reports/a.csv',
			'Ab1-GeoLite2-Country.mmdb',
			'my-wc-product-export-1.csv',
			'shop/wc-imports/a.csv',
			'shop/wc-logs/a.log',
			'wc-product-export-1.csv.pdf',
			'wc-product-export-1.pdf',
			'wc-product-export-2.csv/a.pdf',
			'woocommerce_uploads/.htaccess',
			'woocommerce_uploads/2026/12/Ab1-GeoLite2-Country.mmdb',
			'woocommerce_uploads/2026/12/book.zip',
			'woocommerce_uploads/reports.pdf',
		);
		foreach ( array_merge( $own, $units ) as $path ) {
			$this->file( $path, 'xy' );
		}
		$walk = array( 'until' => INF, 'visited' => 0, 'last' => null );
		$args = array( 'upload', $this->dir, null, array( 'attached' => array() ), &$walk );
		$read = iterator_to_array( ( new \ReflectionMethod( AB_MCP_Sync_Env::class, 'candidates' ) )->invokeArgs( null, $args ), false );
		$refs = array_column( $read, 0 );
		sort( $refs );
		self::assertSame( $units, $refs );
		$skip = ( new \ReflectionMethod( AB_MCP_Sync_Env::class, 'skip_of' ) )->invoke( null, 'uploads' );
		$acc  = self::acc();
		self::assertSame( 'done', AB_MCP_Sync_Env::walk( $this->dir, null, $acc, PHP_INT_MAX, $skip, null, true ) );
		self::assertSame( array( count( $own ), 2 * count( $own ) ), array( $acc['files'], $acc['bytes'] ), 'The root counts these and nothing else.' );
		$left = static fn( string $path ): bool => \AB_MCP_Sync_Media::left_to_its_site( array( array( 'key' => '_edit_lock', 'value' => '1' ), array( 'key' => '_wp_attached_file', 'value' => $path ), array( 'key' => '_wp_attached_file', 'value' => 'x.jpg' ) ) );
		foreach ( array_merge( $own, array( 'WC-Imports/a.csv', 'elementor/css/scan.jpg' ) ) as $path ) {
			self::assertTrue( $left( $path ), 'An entry of the media library: ' . $path );
		}
		foreach ( array_merge( $units, array( '', 'wc-imports', '2026/12/neu.jpg' ) ) as $path ) {
			self::assertSame( 'wc-imports' === $path, $left( $path ), 'Any other entry: ' . $path );
		}
		self::assertFalse( \AB_MCP_Sync_Media::left_to_its_site( array() ), 'No file named.' );
	}

	/**
	 * Prüft: limit 12 of Z8b, Free side, the guard (Steuerung 07:35 (5)). A
	 * folder of the uploads (other than a year folder) where the staging
	 * site holds a file of the server (.htaccess, web.config, index.php)
	 * that this site does not hold the same (missing, or other contents) is
	 * locked whole (files:guarded_folder, Z8) with its reason and way: a
	 * file only on staging is not made, one changed there not taken over,
	 * also in a folder below it; the folder beside or above stays offered;
	 * the same file of the server on both sides guards nothing.
	 * Sonst: the downloads of a shop or the entries of forms would lie open
	 * on this site.
	 */
	public function testAFolderOfTheUploadsAFileOfTheServerGuardsOnStagingOnlyIsLockedWhole(): void {
		$guard = self::file_unit( 'upload', 'woocommerce_uploads/.htaccess', 'd' );
		$book  = 'woocommerce_uploads/2026/11/book.zip';
		$all   = self::judged( array( $guard, self::file_unit( 'upload', $book ) ), array() );
		self::assertSame( array( 'only_staging', 'locked', array( array( 'files:guarded_folder', 'Z8' ) ) ), array( $all[ 'upload:' . $book ]['result'], $all[ 'upload:' . $book ]['action'], array_map( static fn( array $l ): array => array( $l['key'], $l['stage'] ), $all[ 'upload:' . $book ]['locks'] ) ), 'Only on staging, guarded there: not made (rot: create).' );
		self::assertStringContainsString( 'plugin that owns the folder', $all[ 'upload:' . $book ]['locks'][0]['reason'], 'With its way.' );
		self::assertStringContainsString( 'new report', $all[ 'upload:' . $book ]['locks'][0]['reason'] );
		self::assertSame( 'locked', $all['upload:woocommerce_uploads/.htaccess']['action'] );
		$pair = array( self::site_file_pair( 'upload', $book, 50 ) );
		$e    = self::judged( array( $guard, self::file_unit( 'upload', $book, 'c' ) ), array( self::file_unit( 'upload', $book ) ), $pair )[ 'upload:' . $book ];
		self::assertSame( array( 'locked', array( 'files:guarded_folder' ) ), array( $e['action'], array_column( $e['locks'], 'key' ) ), 'Changed on staging, guarded there and not here: not taken over (rot: take_over).' );
		foreach ( array( 'other contents' => self::file_unit( 'upload', 'woocommerce_uploads/.htaccess', 'e' ), 'none' => null ) as $case => $here ) {
			$e = self::judged( array( $guard, self::file_unit( 'upload', $book ) ), null === $here ? array() : array( $here ) )[ 'upload:' . $book ];
			self::assertSame( 'files:guarded_folder', $e['locks'][0]['key'], 'Its file of the server here: ' . $case . '.' );
		}
		$e = self::judged( array( $guard, self::file_unit( 'upload', $book ) ), array( $guard ) )[ 'upload:' . $book ];
		self::assertSame( array( 'only_staging', 'create' ), array( $e['result'], $e['action'] ), 'The same file of the server here: made.' );
		self::assertArrayNotHasKey( 'locks', $e );
		$all = self::judged( array( self::file_unit( 'upload', 'gravity_forms/1-a/index.php' ), self::file_unit( 'upload', 'gravity_forms/1-a/deep/x.pdf' ), self::file_unit( 'upload', 'gravity_forms/y.pdf' ), self::file_unit( 'upload', 'wpforms/web.config' ), self::file_unit( 'upload', 'wpforms/z.pdf' ) ), array() );
		self::assertSame( 'files:guarded_folder', $all['upload:gravity_forms/1-a/deep/x.pdf']['locks'][0]['key'], 'index.php guards its folder and what lies below it.' );
		self::assertSame( 'files:guarded_folder', $all['upload:wpforms/z.pdf']['locks'][0]['key'], 'web.config as well.' );
		self::assertSame( array( 'only_staging', 'create' ), array( $all['upload:gravity_forms/y.pdf']['result'], $all['upload:gravity_forms/y.pdf']['action'] ), 'The folder above: made.' );
	}

	/**
	 * Prüft: limits 11 and 12 of Z8b, Free side, the file lists. In a folder
	 * at the top of the uploads other than a year folder (eigen/), a file
	 * removed on staging and unchanged here is kept, never removed (the
	 * working data of a plugin; its records here may name it); a file only
	 * on staging is made only where the file lists of the attachments of its
	 * folder are read whole and sent on both sides: not sent by staging, or
	 * unsure on one side (attached_line() also sums the folders other than
	 * the year folders), it stays locked (files:media_file), and two lists
	 * not there are never the same.
	 * Sonst: the run removes here a file a plugin of this site still uses
	 * (rot: remove), or makes a file over a file of an attachment whose list
	 * was not read whole (rot: create).
	 */
	public function testInAFolderOfAPluginAFileRemovedOnStagingIsKeptAndOneOnlyThereIsMadeOnlyWithTheListsOfBothSides(): void {
		$ref  = 'eigen/a.pdf';
		$key  = 'upload:' . $ref;
		$e    = self::judged( array(), array( self::file_unit( 'upload', $ref ) ), array( self::site_file_pair( 'upload', $ref, 60 ) ) )[ $key ];
		self::assertSame( array( 'deleted_on_staging', 'keep' ), array( $e['result'], $e['action'] ), 'Removed on staging, unchanged here: kept (rot: remove).' );
		self::assertArrayNotHasKey( 'locks', $e );
		$e = self::judged( array(), array( self::file_unit( 'upload', '2026/11/a.pdf' ) ), array( self::site_file_pair( 'upload', '2026/11/a.pdf', 61 ) ) )['upload:2026/11/a.pdf'];
		self::assertSame( 'remove', $e['action'], 'In a year folder: removed as before.' );
		$lines = self::media( array() );
		foreach ( array( 'not sent' => array(), 'not read whole' => array( array( 'cause' => 'attachments_unreadable', 'complete' => false, 'env' => 'attached', 'groups' => null, 'ref' => 'uploads', 'unsure' => null ) ) ) as $case => $staging ) {
			$all = AB_MCP_Sync_Env::compare( array_merge( $staging, array( self::file_unit( 'upload', $ref ), self::whole() ) ), array( $lines, self::whole() ) )['entries'];
			self::assertSame( array( 'only_staging', 'locked', 'files:media_file' ), array( $all[0]['result'], $all[0]['action'], $all[0]['locks'][0]['key'] ), "The list of staging $case: not made." );
			$all = AB_MCP_Sync_Env::compare( array_merge( $staging, array( self::file_unit( 'upload', $ref ), self::whole() ) ), array_merge( $staging, array( self::whole() ) ) )['entries'];
			self::assertSame( 'locked', $all[0]['action'], "On both sides $case: never the same." );
		}
		$unsure = self::attached_of( array( 'paths' => array( 'eigen/logo.png' => array( 4 ) ), 'cursor' => null, 'complete' => true, 'unreadable' => array(), 'unsure' => array( 'eigen/old.jpg' ) ) );
		self::assertSame( self::media( array( 'eigen' => array( 'eigen/logo.png' ) ), array( 'eigen' ) ), $unsure, 'The folder eigen summed, and unsure (rot: left out).' );
		$e = self::judged( array( $unsure, self::file_unit( 'upload', $ref ) ), array( $lines ) )[ $key ];
		self::assertSame( array( 'only_staging', 'locked', 'files:media_file' ), array( $e['result'], $e['action'], $e['locks'][0]['key'] ), 'Unsure on staging: not made (rot: create).' );
		$e = self::judged( array( self::file_unit( 'upload', $ref ) ), array( $unsure ) )[ $key ];
		self::assertSame( 'locked', $e['action'], 'Unsure here: not made either.' );
		$e = self::judged( array( self::file_unit( 'upload', $ref ) ), array( self::media( array( 'eigen' => array( 'eigen/logo.png' ) ) ) ) )[ $key ];
		self::assertSame( array( 'only_staging', 'create' ), array( $e['result'], $e['action'] ), 'Both read whole, apart: made.' );
	}

	/**
	 * Prüft: limit 11 of Z8b, Free side, after the Codex round on F1 (point
	 * 1). In a folder at the top of the uploads other than a year folder
	 * (eigen/), a file both sides have, changed on staging since its pair,
	 * is taken over only where the file lists of the attachments of its
	 * folder are read whole and sure on both sides: not sent by staging, not
	 * read whole on a side, or unsure on a side, it is locked
	 * (files:media_file) with its way; in a year folder as before.
	 * Sonst: the run overwrites here a file of an attachment whose list was
	 * not read (rot: take_over).
	 */
	public function testInAFolderOfAPluginAFileOnBothSidesIsTakenOverOnlyWithTheListsOfBothSides(): void {
		$ref  = 'eigen/a.pdf';
		$pair = array( self::site_file_pair( 'upload', $ref, 70 ) );
		$s    = self::file_unit( 'upload', $ref, 'c' );
		$l    = self::file_unit( 'upload', $ref );
		$e    = self::judged( array( $s ), array( $l ), $pair )[ 'upload:' . $ref ];
		self::assertSame( array( 'changed_on_staging', 'take_over' ), array( $e['result'], $e['action'] ), 'Both lists read whole and sure: taken over.' );
		$unread = array( 'cause' => 'attachments_unreadable', 'complete' => false, 'env' => 'attached', 'groups' => null, 'ref' => 'uploads', 'unsure' => null );
		$cases  = array(
			'not sent by staging'       => array( array(), array( self::media( array() ) ) ),
			'not read whole on staging' => array( array( $unread ), array( self::media( array() ) ) ),
			'not read whole here'       => array( array( self::media( array() ) ), array( $unread ) ),
			'unsure on staging'         => array( array( self::media( array(), array( 'eigen' ) ) ), array( self::media( array() ) ) ),
			'unsure here'               => array( array( self::media( array() ) ), array( self::media( array(), array( 'eigen' ) ) ) ),
		);
		foreach ( $cases as $case => $media ) {
			$all = AB_MCP_Sync_Env::compare( array_merge( $media[0], array( $s, self::whole() ) ), array_merge( $media[1], array( $l, self::whole() ) ), $pair )['entries'];
			$e   = array_column( $all, null, 'ref' )[ $ref ];
			self::assertSame( array( 'changed_on_staging', 'locked', array( 'files:media_file' ) ), array( $e['result'], $e['action'], array_column( $e['locks'] ?? array(), 'key' ) ), $case . ': not taken over (rot: take_over).' );
			self::assertStringContainsString( 'then make a new report', $e['locks'][0]['reason'], $case . ': with its way.' );
		}
		$year = '2026/11/a.pdf';
		$all  = AB_MCP_Sync_Env::compare( array( self::file_unit( 'upload', $year, 'c' ), self::whole() ), array( self::media( array() ), self::file_unit( 'upload', $year ), self::whole() ), array( self::site_file_pair( 'upload', $year, 71 ) ) )['entries'];
		self::assertSame( 'take_over', array_column( $all, null, 'ref' )[ $year ]['action'], 'In a year folder as before.' );
	}

	/**
	 * Prüft: limit 12 of Z8b, Free side, after the Codex round on F1 (point
	 * 2). A file of the server guards its folder wherever it lies under the
	 * uploads: below a year folder (2026/11/privat/.htaccess) its folder is
	 * locked whole, the month folder beside stays offered; the .htaccess of
	 * the top of the uploads, a unit now (the type rule locks it), guards
	 * every folder other than the year folders, not a year folder nor a file
	 * at the top, and the same one here guards nothing; the reading takes a
	 * file of the server as a unit before the file lists of the attachments
	 * (a list that names shop/web.config does not hide it), the .user.ini of
	 * the top stays left out (E1).
	 * Sonst: a private folder below a month folder, or every folder of a
	 * plugin under the .htaccess of the top, lies open here (rot: create), or
	 * a file list that names the guard hides it (rot: no unit).
	 */
	public function testAFileOfTheServerGuardsItsFolderBelowAYearFolderFromTheTopAndBeforeTheFileLists(): void {
		$all = self::judged( array( self::file_unit( 'upload', '2026/11/privat/.htaccess', 'd' ), self::file_unit( 'upload', '2026/11/privat/x.pdf' ), self::file_unit( 'upload', '2026/11/y.pdf' ) ), array() );
		$e   = $all['upload:2026/11/privat/x.pdf'];
		self::assertSame( array( 'only_staging', 'locked', array( 'files:guarded_folder' ) ), array( $e['result'], $e['action'], array_column( $e['locks'] ?? array(), 'key' ) ), 'Below a year folder: locked whole (rot: create).' );
		self::assertSame( 'create', $all['upload:2026/11/y.pdf']['action'], 'The month folder beside: made.' );
		$top  = self::file_unit( 'upload', '.htaccess', 'd' );
		$rest = array( self::file_unit( 'upload', 'eigen/a.pdf' ), self::file_unit( 'upload', 'eigen/sub/b.pdf' ), self::file_unit( 'upload', '2026/11/y.pdf' ), self::file_unit( 'upload', 'top.txt' ) );
		$all  = self::judged( array_merge( array( $top ), $rest ), array() );
		foreach ( array( 'eigen/a.pdf', 'eigen/sub/b.pdf' ) as $ref ) {
			self::assertSame( array( 'locked', array( 'files:guarded_folder' ) ), array( $all[ 'upload:' . $ref ]['action'], array_column( $all[ 'upload:' . $ref ]['locks'] ?? array(), 'key' ) ), $ref . ': guarded by the .htaccess of the top (rot: create).' );
		}
		self::assertStringContainsString( 'at the top of uploads', $all['upload:eigen/a.pdf']['locks'][0]['reason'], 'The reason names where the file lies.' );
		self::assertStringContainsString( 'or remove it on the staging site', $all['upload:eigen/a.pdf']['locks'][0]['reason'], 'With both ways.' );
		self::assertSame( array( 'create', 'create', 'locked' ), array( $all['upload:2026/11/y.pdf']['action'], $all['upload:top.txt']['action'], $all['upload:.htaccess']['action'] ), 'A year folder and the top as before; the .htaccess itself by the type rule.' );
		self::assertSame( 'create', self::judged( array_merge( array( $top ), $rest ), array( $top ) )['upload:eigen/a.pdf']['action'], 'The same .htaccess here: made.' );
		$this->file( '.htaccess', 'deny' );
		$this->file( '.user.ini', 'x' );
		$this->file( 'shop/web.config', '<x/>' );
		$this->file( 'shop/vertrag.pdf', 'pdf' );
		$this->file( '2026/11/privat/.htaccess', 'deny' );
		$walk  = array( 'until' => INF, 'visited' => 0, 'last' => null );
		$args  = array( 'upload', $this->dir, null, array( 'attached' => array( 'shop/web.config' => true, '2026/11/privat/.htaccess' => true ) ), &$walk );
		$units = iterator_to_array( ( new \ReflectionMethod( AB_MCP_Sync_Env::class, 'candidates' ) )->invokeArgs( null, $args ), false );
		self::assertSame( array( '.htaccess', '2026/11/privat/.htaccess', 'shop/vertrag.pdf', 'shop/web.config' ), array_column( $units, 0 ), 'Each file of the server a unit, also one a file list names; not the .user.ini of the top (rot: left out).' );
	}

	/**
	 * Prüft: the media path after limit 12 of Z8b (Steuerung 14.12. 10:03). An
	 * attachment whose files lie in a folder a file of the server guards on
	 * the staging site, and this site holds that file with other contents or
	 * not at all, is locked (attachment:guarded_folder) with its way, by the
	 * folders the comparison of the environment finds for the units
	 * (compare(), guarded()); the same file here: made. Without an
	 * environment the guard on staging is not known: a folder other than a
	 * year folder locks, a year folder stays offered. A takeover of a pair,
	 * which may change its rows only (title, alternative text, meta), is not
	 * locked in the report: whether a file of it is laid or written over in
	 * such a folder, the plan checks for every file of the attachment
	 * (Steuerung 14.12. 11:15 (c1), AB_MCP_Sync_Push::media_locks()).
	 * Sonst: its files would lie open here (rot: create); a new title of an
	 * image in such a folder could never go over (rot: locked).
	 */
	public function testAnAttachmentInAFolderAFileOfTheServerGuardsOnStagingAndNotHereIsLocked(): void {
		$guard   = self::file_unit( 'upload', 'woocommerce_uploads/.htaccess', 'd' );
		$guarded = static fn( array $here ): ?array => AB_MCP_Sync_Env::compare( array( self::media( array() ), $guard, self::whole() ), array_merge( array( self::media( array() ) ), $here, array( self::whole() ) ) )['guarded'] ?? null;
		$entry   = static function ( string $file, ?array $folders, bool $paired = false ): array {
			$line = array(
				'kind'     => 'attachment',
				'ref'      => '50',
				'identity' => array(
					'file'      => $file,
					'post_type' => 'attachment',
				),
				'status'   => 'z8',
				'locks'    => array(),
				'canon'    => 'canon/1',
				'hash'     => str_repeat( 'a', 64 ),
				'mapped'   => str_repeat( 'a', 64 ),
				'size'     => 10,
				'complete' => true,
				'unread'   => array(),
				'refs'     => array(),
				'possible' => array(),
				'b9'       => array(),
			);
			// Paired: this site holds it as at the base, staging changed it (take_over).
			$live = array( array_merge( $line, array( 'ref' => '60', 'hash' => str_repeat( 'b', 64 ), 'mapped' => str_repeat( 'b', 64 ) ) ) );
			$pair = array(
				'id'           => 1,
				'source_id'    => str_repeat( 'a', 32 ),
				'kind'         => 'attachment',
				'live_ref'     => '60',
				'staging_ref'  => '50',
				'state'        => 'active',
				'override'     => null,
				'canon'        => 'canon/1',
				'base_live'    => str_repeat( 'b', 64 ),
				'base_staging' => str_repeat( 'c', 64 ),
				'base_extra'   => null,
				'base_time'    => 100,
				'base_origin'  => 'proposal',
				'last_run'     => null,
				'updated'      => 100,
			);
			return \AB_MCP_Sync_Decision::report( array( $line ), $paired ? $live : array(), $paired ? array( $pair ) : array(), static fn(): bool => true, array(), $folders )['entries'][0];
		};
		$file = 'woocommerce_uploads/2026/12/x.pdf';
		$e    = $entry( $file, $guarded( array( self::file_unit( 'upload', 'woocommerce_uploads/.htaccess', 'e' ) ) ) );
		self::assertSame( array( 'locked', array( 'attachment:guarded_folder' ) ), array( $e['action'], array_column( $e['locks'] ?? array(), 'key' ) ), 'Other contents here: locked (rot: create).' );
		self::assertStringContainsString( 'the same file', $e['locks'][0]['reason'], 'With its way: the guard here first.' );
		self::assertStringContainsString( 'wp_site_diff', $e['locks'][0]['reason'], 'Then a new report.' );
		self::assertSame( 'locked', $entry( $file, $guarded( array() ) )['action'], 'None here: locked.' );
		self::assertSame( array( 'create', array() ), array( $entry( $file, $guarded( array( $guard ) ) )['action'], $entry( $file, $guarded( array( $guard ) ) )['locks'] ?? array() ), 'The same file here: made.' );
		self::assertSame( 'locked', $entry( $file, null )['action'], 'No environment: a folder other than a year folder locks.' );
		self::assertSame( 'create', $entry( '2026/12/y.pdf', null )['action'], 'A year folder stays offered.' );
		$taken = $entry( $file, $guarded( array() ), true );
		self::assertSame( array( 'take_over', array() ), array( $taken['action'], $taken['locks'] ?? array() ), 'A takeover of a pair: not locked in the report, the plan checks its files (rot: locked).' );
	}

	/**
	 * Prüft: limit 12 of Z8b, after the Codex round on F1 (point 4). A cache
	 * of a builder is known in any spelling of its path, as a file system
	 * that does not tell the cases apart may name it (bb-plugin/Cache,
	 * Elementor/CSS): no unit, and the root counts it; both checks alike.
	 * Sonst: the CSS of a post is a unit and taken over over the CSS of
	 * another post with the same ID (rot: unit), and counted nowhere.
	 */
	public function testACacheOfABuilderIsKnownInAnySpellingOfItsPath(): void {
		$this->file( 'bb-plugin/Cache/12-layout.css', 'css' );
		$this->file( 'Elementor/CSS/post-12.css', 'el' );
		$this->file( 'bb-plugin/icons/x.svg', 'svg' );
		$walk  = array( 'until' => INF, 'visited' => 0, 'last' => null );
		$args  = array( 'upload', $this->dir, null, array( 'attached' => array() ), &$walk );
		$units = iterator_to_array( ( new \ReflectionMethod( AB_MCP_Sync_Env::class, 'candidates' ) )->invokeArgs( null, $args ), false );
		self::assertSame( array( 'bb-plugin/icons/x.svg' ), array_column( $units, 0 ), 'No unit in a cache (rot: a unit each).' );
		$skip = ( new \ReflectionMethod( AB_MCP_Sync_Env::class, 'skip_of' ) )->invoke( null, 'uploads' );
		$acc  = self::acc();
		self::assertSame( 'done', AB_MCP_Sync_Env::walk( $this->dir, null, $acc, PHP_INT_MAX, $skip, null, true ) );
		self::assertSame( array( 2, 5 ), array( $acc['files'], $acc['bytes'] ), 'The root counts both caches (rot: none).' );
	}
}

/**
 * An entrance of the planning of the code for the report alone
 * (AB_MCP_Sync_Push::admit_code() takes it whole): the report asks only
 * whether one is here (AB_MCP_Sync_Push::chooses_code()), none of its
 * methods is called.
 */
final class SyncEnvTrialPlan {

	public static function of() {
		return null;
	}

	public static function step() {
		return null;
	}

	public static function shown() {
		return array();
	}

	public static function bind() {
		return null;
	}
}
