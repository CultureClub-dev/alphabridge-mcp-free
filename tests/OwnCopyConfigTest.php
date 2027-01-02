<?php
/**
 * The wp-config.php of a staging copy this site makes of itself and its
 * folder, line by line (AB_MCP_Own_Copy_Config, AB_MCP_Own_Copy_Dir): one
 * place writes to the folder, no name of a file there makes the web server
 * give out its text, the guard ends every request but that of this site, and
 * of the constants of this site only plain ones go along. The file is run
 * here as WordPress runs it, with a stand-in for WordPress behind it.
 * On real folders, a real database and over HTTP:
 * tests/integration/OwnCopyConfigTest.php.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Own_Copy_Config as Config;
use AB_MCP_Own_Copy_Dir as Dir;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

require_once __DIR__ . '/sync-run-stubs.php';
require_once __DIR__ . '/../includes/copy/class-own-copy-config.php';

final class OwnCopyConfigTest extends TestCase {

	private const ORDER = array(
		'id'     => '0123456789abcdef0123456789abcdef',
		'name'   => 'staging',
		'url'    => 'https://example.com/staging',
		'prefix' => 'abs1_',
	);

	/** A password with everything a text in PHP could trip over. */
	private const PASSWORD = "it'\\' \\\\ \$x {\$y} ?> <?php \"ä\"\n// ü\\";

	/** @var string A folder of the case. */
	private $folder = '';

	protected function setUp(): void {
		ab_test_reset();
		$GLOBALS['wpdb'] = (object) array( 'prefix' => 'wp_' );
		$this->folder    = sys_get_temp_dir() . '/ab-own-copy-' . bin2hex( random_bytes( 6 ) );
		mkdir( $this->folder );
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
		foreach ( (array) glob( $this->folder . '/*' ) as $file ) {
			unlink( (string) $file );
		}
		rmdir( $this->folder );
	}

	/** What a method of these classes gives that only they call. */
	private static function of( string $class, string $method, ...$args ) {
		return ( new ReflectionMethod( $class, $method ) )->invoke( Dir::class === $class ? new Dir( self::ORDER ) : null, ...$args );
	}

	/** What a request with this header, or with none, gets: the code of its answer and what WordPress says, null where it does not load. */
	private function request( ?string $header, string $before = '' ): array {
		file_put_contents( $this->folder . '/wp-config.php', self::of( Config::class, 'text', self::ORDER, array( 'DB_PASSWORD' => var_export( self::PASSWORD, true ), Dir::MARK => "'" . self::ORDER['id'] . "'" ) ) );
		file_put_contents( $this->folder . '/wp-settings.php', '<?php echo json_encode( array( "password" => ' . var_export( hash( 'sha256', self::PASSWORD ), true ) . ' === hash( "sha256", DB_PASSWORD ), "mark" => AB_MCP_OWN_COPY, "prefix" => $table_prefix, "here" => __DIR__ . "/" === ABSPATH, "header" => isset( $_SERVER["HTTP_X_AB_MCP_COPY"] ), "ssl" => $_SERVER["HTTPS"] ?? "", "dropin" => ( current( $GLOBALS["wp_filter"]["enable_loading_object_cache_dropin"] )[0]["function"] )( true ) ) );' );
		file_put_contents( $this->folder . '/request.php', '<?php register_shutdown_function( static function () { echo "\n", (int) http_response_code(); } ); ' . ( null === $header ? '' : '$_SERVER["HTTP_X_AB_MCP_COPY"] = ' . var_export( $header, true ) . ';' ) . $before . ' require __DIR__ . "/wp-config.php";' );
		exec( escapeshellarg( PHP_BINARY ) . ' -d display_errors=1 ' . escapeshellarg( $this->folder . '/request.php' ), $out, $status );
		self::assertSame( 0, $status );
		$code = (int) array_pop( $out );
		return array( $code, array( '' ) === $out || array() === $out ? null : json_decode( implode( "\n", $out ), true ) );
	}

	/** Each text of a wp-config.php: what goes along of it, and the names of the rest. */
	private static function constants( string $text ): array {
		$said = self::of( Config::class, 'constants', "<?php\n" . $text );
		return array( $said['go'], array_map( static fn( string $name ): string => "\0" === $name[0] ? '?' : $name, array_keys( $said['left'] ) ) );
	}

	/* --------------------------------------------------------- the folder */

	public function testOnlyOnePlaceWritesToTheFolder(): void {
		$found = array();
		foreach ( (array) glob( __DIR__ . '/../includes/copy/*.php' ) as $file ) {
			foreach ( token_get_all( (string) file_get_contents( (string) $file ) ) as $token ) {
				if ( is_array( $token ) && T_STRING === $token[0] && 1 === preg_match( '/^(?:fopen|fwrite|fputs|ftruncate|file_put_contents|tempnam|touch|rename|copy|link|symlink|unlink|mkdir|rmdir|ch(?:mod|own|grp)|move_uploaded_file|wp_mkdir_p|WP_Filesystem|insert_with_markers|ZipArchive)\z/i', $token[1] ) ) {
					$found[ basename( (string) $file ) ][] = $token[1];
				}
			}
		}
		self::assertSame( array( 'class-own-copy-dir.php' ), array_keys( $found ) );
		sort( $found['class-own-copy-dir.php'] );
		self::assertSame( array( 'chmod', 'chmod', 'chmod', 'chmod', 'chmod', 'chmod', 'chmod', 'fopen', 'fopen', 'fopen', 'ftruncate', 'fwrite', 'fwrite', 'mkdir', 'mkdir', 'rename', 'rename', 'rmdir', 'rmdir', 'touch', 'unlink', 'unlink', 'unlink' ), $found['class-own-copy-dir.php'] );
	}

	/** So the web server runs the one of a PHP file, as it runs the file. */
	#[TestWith( array( 'wp-config.php', '.php' ) )]
	#[TestWith( array( 'wp-includes/load.php', '.php' ) )]
	#[TestWith( array( 'a.b/image.min.JPG', '.JPG' ) )]
	#[TestWith( array( '.htaccess', '.htaccess' ) )]
	#[TestWith( array( 'a.b/LICENSE', '' ) )]
	#[TestWith( array( 'a.b/One. And a name of more than a sentence, which ends with no kind at all', '' ) )]
	public function testTheNameBesideAPlaceEndsAsTheOneThere( string $path, string $end ): void {
		$names = array( self::of( Dir::class, 'beside', $path ), self::of( Dir::class, 'beside', $path ) );
		self::assertNotSame( $names[0], $names[1] );
		self::assertSame( dirname( ABSPATH . 'staging/' . $path ), dirname( $names[0] ) );
		self::assertMatchesRegularExpression( '/^\.ab-mcp-' . self::ORDER['id'] . '-[0-9a-f]{32}' . preg_quote( $end, '/' ) . '\z/', basename( $names[0] ) );
		self::assertFalse( self::of( Dir::class, 'is_not_beside', basename( $names[0] ) ) );
		self::assertTrue( self::of( Dir::class, 'is_not_beside', str_replace( self::ORDER['id'], str_repeat( 'f', 32 ), basename( $names[0] ) ) ), 'the one of another order is none of this' );
	}

	/** The badge is a line of the file, not what a value says. */
	public function testTheIdInAValueIsNoBadge(): void {
		$line = "define( '" . Dir::MARK . "', '" . self::ORDER['id'] . "' );\n";
		self::assertTrue( self::of( Dir::class, 'named_in', "<?php\n" . $line ) );
		self::assertFalse( self::of( Dir::class, 'named_in', "<?php\ndefine( 'X', " . var_export( "\n" . $line, true ) . " );\n" ) );
		self::assertFalse( self::of( Dir::class, 'named_in', "<?php\n// " . $line ) );
		self::assertFalse( self::of( Dir::class, 'named_in', "<?php\n" . str_replace( '0123', '3210', $line ) ) );
	}

	/* ----------------------------------------------------------- the file */

	public function testWithoutTheKeyNothingLoads(): void {
		$key = Config::key( self::ORDER );
		foreach ( array( null, '', '0', self::ORDER['id'], hash( 'sha256', $key ), $key . ' ', strtoupper( $key ) . 'x' ) as $n => $header ) {
			self::assertSame( array( 503, null ), $this->request( $header ), "header $n" );
		}
	}

	public function testWithTheKeyItLoadsWithItsOwnValues(): void {
		$own = array( 'password' => true, 'mark' => self::ORDER['id'], 'prefix' => 'abs1_', 'here' => true, 'header' => false, 'ssl' => '', 'dropin' => false );
		self::assertSame( array( 0, $own ), $this->request( Config::key( self::ORDER ) ) );
		self::assertSame( array( 0, array( 'ssl' => 'on' ) + $own ), array_map( static fn( $said ) => is_array( $said ) ? array( 'ssl' => $said['ssl'] ) + $said : $said, $this->request( Config::key( self::ORDER ), '$_SERVER["HTTP_X_FORWARDED_PROTO"] = "https";' ) ) );
		self::assertSame( array( 0, null ), $this->request( Config::key( self::ORDER ), 'define( "DOING_CRON", true );' ), 'no task runs' );
	}

	/** It is another one for each order and each site, and the file does not have it. */
	public function testTheKeyIsOfThisOrderAndNotInTheFile(): void {
		$key = Config::key( self::ORDER );
		self::assertTrue( $key !== Config::key( array( 'id' => str_repeat( 'f', 32 ) ) + self::ORDER ) );
		$this->request( null );
		self::assertFalse( strpos( (string) file_get_contents( $this->folder . '/wp-config.php' ), $key ) );
		$GLOBALS['ab_test_salt'] = 'other';
		$other                   = Config::key( self::ORDER );
		unset( $GLOBALS['ab_test_salt'] );
		self::assertTrue( $key !== $other );
	}

	/** Whatever this site has, its copy has no names in its addresses until somebody takes these lines away; they stand right below the guard. */
	public function testItsAddressesHaveNoNamesFromTheBeginning(): void {
		$text = self::of( Config::class, 'text', self::ORDER, array( Dir::MARK => "'" . self::ORDER['id'] . "'" ) );
		self::assertStringContainsString( "\n" . Config::READY . Config::PLAIN . "\$GLOBALS['wp_filter']['pre_option_permalink_structure'][10][] = array(", $text );
		self::assertSame( 1, substr_count( $text, 'permalink_structure' ) );
		self::assertStringContainsString( "header( '" . Config::SIGN . ': ' . Config::sign( self::ORDER ) . "' );", $text );
		self::assertMatchesRegularExpression( '/^[0-9a-f]{12}\z/', Config::sign( self::ORDER ) );
		self::assertNotSame( Config::sign( self::ORDER ), Config::sign( array( 'id' => str_repeat( 'f', 32 ) ) ) );
	}

	/* ------------------------------------------------------ the constants */

	public function testAPlainValueGoesAlongWhereThisSiteHasIt(): void {
		$values = array( 'OC_TEXT' => 'a "text"', 'OC_NUMBER' => 1024, 'OC_HEX' => 255, 'OC_MINUS' => -1, 'OC_FLOAT' => -0.5, 'OC_YES' => true, 'OC_NO' => false, 'OC_EMPTY' => '', 'OC_OTHER' => 'now', 'OC_TWICE' => 'two', 'OC_SUM' => 3 );
		foreach ( $values as $name => $value ) {
			define( $name, $value );
		}
		$text = "define( 'OC_TEXT', 'a \"text\"' ); DEFINE(\"OC_NUMBER\",1_024);\n\\define( 'OC_HEX', 0xff );\n/* a */ define( /* b */ 'OC_MINUS', - 1 ); # c\ndefine( 'OC_FLOAT', -.5 );\n"
			. "if ( ! defined( 'OC_YES' ) ) { define( 'OC_YES', TRUE ); }\ndefine( 'OC_NO', false );\ndefine( 'OC_EMPTY', '' );\n";
		self::assertSame( array( array_slice( $values, 0, 8 ), array() ), self::constants( $text ) );
		$other = "// define( 'OC_TEXT', 'a' );\n\$a = \"define( 'OC_TEXT', 'a' );\";\ndefine( 'OC_OTHER', 'then' );\ndefine( 'OC_NONE', 1 );\ndefine( 'OC_SUM', 1 + 2 );\ndefine( 'OC_YES', 1 );\ndefine( \$name, 1 );\ndefine( 'OC_TEXT', getenv( 'X' ) ?: 'a \"text\"' );\ndefine( 'OC_NUMBER', '1024' );\ndefine( 'OC_EMPTY', null );\ndefine(";
		self::assertSame( array( array(), array( 'OC_OTHER', 'OC_NONE', 'OC_SUM', 'OC_YES', '?', 'OC_TEXT', 'OC_NUMBER', 'OC_EMPTY', '?' ) ), array( self::constants( $other )[0], self::constants( $other )[1] ) );
		self::assertSame( array( array( 'OC_TWICE' => 'two' ), array() ), self::constants( "if ( \$a ) { define( 'OC_TWICE', 'one' ); } else { define( 'OC_TWICE', 'two' ); }" ) );
	}

	#[TestWith( array( 'WP_MEMORY_LIMIT', '256M', true ) )]
	#[TestWith( array( 'WP_POST_REVISIONS', 5, true ) )]
	#[TestWith( array( 'DISALLOW_FILE_EDIT', true, true ) )]
	#[TestWith( array( 'WP_DEBUG_LOG', true, true ) )]
	#[TestWith( array( 'WP_DEBUG_LOG', 'debug.txt', false ) )]
	#[TestWith( array( 'A_PLUGIN_KEY', 'abc', true ) )]
	#[TestWith( array( 'A_PLUGIN_DIR', 'a/b', false ) )]
	#[TestWith( array( 'A_PLUGIN_DIR', 'C:\\b', false ) )]
	#[TestWith( array( 'A_HOST', 'WWW.Example.com', false ) )]
	#[TestWith( array( 'A_HOST', 'mail.example.com', false ) )]
	#[TestWith( array( 'A_HOST', 'example.org', true ) )]
	#[TestWith( array( 'A_TABLE', 'WP_people', false ) )]
	#[TestWith( array( 'DB_SOMETHING', 1, false ) )]
	#[TestWith( array( 'WP_ENVIRONMENT_TYPE', 'production', false ) )]
	#[TestWith( array( 'AB_MCP_OWN_COPY', 'x', false ) )]
	#[TestWith( array( 'WP_HOME', 'x', false ) )]
	#[TestWith( array( 'WP_SITEURL', 'x', false ) )]
	#[TestWith( array( 'WP_CONTENT_DIR', 'x', false ) )]
	#[TestWith( array( 'WP_PLUGIN_URL', 'x', false ) )]
	#[TestWith( array( 'WPMU_PLUGIN_DIR', 'x', false ) )]
	#[TestWith( array( 'UPLOADS', 'files', false ) )]
	#[TestWith( array( 'WP_TEMP_DIR', 'x', false ) )]
	#[TestWith( array( 'WP_LANG_DIR', 'x', false ) )]
	#[TestWith( array( 'RELOCATE', true, false ) )]
	#[TestWith( array( 'CUSTOM_USER_TABLE', 'people', false ) )]
	#[TestWith( array( 'CUSTOM_USER_META_TABLE', 'people', false ) )]
	#[TestWith( array( 'COOKIE_DOMAIN', 'x', false ) )]
	#[TestWith( array( 'COOKIEHASH', 'x', false ) )]
	#[TestWith( array( 'ADMIN_COOKIE_PATH', 'x', false ) )]
	#[TestWith( array( 'WP_CACHE', true, false ) )]
	#[TestWith( array( 'WPCACHEHOME', 'x', false ) )]
	#[TestWith( array( 'WP_CACHE_KEY_SALT', 'x', false ) )]
	#[TestWith( array( 'WP_REDIS_DATABASE', 0, false ) )]
	#[TestWith( array( 'S3_UPLOADS_BUCKET', 'x', false ) )]
	#[TestWith( array( 'AS3CF_PROVIDER', 'x', false ) )]
	#[TestWith( array( 'FTP_BASE', 'x', false ) )]
	#[TestWith( array( 'FTP_USER', 'x', false ) )]
	#[TestWith( array( 'FS_METHOD', 'direct', false ) )]
	#[TestWith( array( 'FS_CHMOD_DIR', 493, false ) )]
	#[TestWith( array( 'AUTH_KEY', 'x', false ) )]
	#[TestWith( array( 'SECURE_AUTH_SALT', 'x', false ) )]
	#[TestWith( array( 'LOGGED_IN_KEY', 'x', false ) )]
	#[TestWith( array( 'NONCE_SALT', 'x', false ) )]
	#[TestWith( array( 'SECRET_KEY', 'x', false ) )]
	#[TestWith( array( 'SECRET_SALT', 'x', false ) )]
	#[TestWith( array( 'WP_ALLOW_MULTISITE', true, false ) )]
	#[TestWith( array( 'DOMAIN_CURRENT_SITE', 'x', false ) )]
	#[TestWith( array( 'DISABLE_WP_CRON', false, false ) )]
	#[TestWith( array( 'ALTERNATE_WP_CRON', true, false ) )]
	#[TestWith( array( 'WP_CRON_LOCK_TIMEOUT', 60, false ) )]
	public function testWhichConstantsGoAlong( string $name, $value, bool $goes ): void {
		update_option( 'home', 'https://www.example.com/shop' );
		update_option( 'siteurl', 'https://www.example.com/shop' );
		self::assertSame( $goes, self::of( Config::class, 'goes', $name, $value ) );
	}
}
