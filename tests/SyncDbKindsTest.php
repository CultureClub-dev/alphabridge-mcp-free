<?php
/**
 * The database kinds as contract A has them in this branch
 * (AB_MCP_Sync_Db_Kinds): each registers with exactly the entries
 * AB_MCP_Sync_Kinds::OWNERSHIP gives it, writes in phase 5, and answers every
 * method that writes or asks for the rights to write with
 * ab_mcp_sync_not_in_branch; the inventory's budget and the status of its
 * objects; the images the settings of a theme name (AB_MCP_Sync_Kind_Option::
 * leaf()). Reading against WordPress is tests/integration (SyncCanonTest,
 * SyncLocksTest).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Sync_Canon;
use AB_MCP_Sync_Db_Kinds;
use AB_MCP_Sync_Inventory;
use AB_MCP_Sync_Kind_Option;
use AB_MCP_Sync_Kind_Post;
use AB_MCP_Sync_Kinds;
use AB_MCP_Sync_Plugin_Settings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/sync/class-sync-db-kinds.php';

final class SyncDbKindsTest extends TestCase {

	protected function setUp(): void {
		AB_MCP_Sync_Kinds::reset();
	}

	protected function tearDown(): void {
		AB_MCP_Sync_Kinds::reset();
		AB_MCP_Sync_Inventory::$clock = null;
	}

	public function testEachKindRegistersWithWhatTheTableGivesIt(): void {
		self::assertTrue( AB_MCP_Sync_Db_Kinds::register_all() );
		self::assertTrue( AB_MCP_Sync_Db_Kinds::register_all(), 'Twice is once.' );
		$names = array();
		foreach ( AB_MCP_Sync_Kinds::all() as $kind ) {
			$names[] = $kind->kind();
			self::assertSame( 5, $kind->phase() );
		}
		self::assertSame( array( 'post', 'term', 'menu', 'widget_area', 'custom_css', 'option', 'attachment', 'plugin_settings', 'translations' ), $names );
		$claims = array();
		foreach ( AB_MCP_Sync_Kinds::all() as $kind ) {
			foreach ( $kind->responsibility() as $key ) {
				self::assertArrayNotHasKey( $key, $claims, "$key has one owner." );
				$claims[ $key ] = $kind->kind();
			}
		}
		foreach ( AB_MCP_Sync_Kinds::OWNERSHIP as $key => $entry ) {
			// The parts of the pairs of units belong to the kinds of the code
			// of the site (Z8b branches 5 and 6), no kind of the database.
			if ( isset( $entry['stage'] ) || null === $entry['kind'] || 0 === strpos( $key, 'part:' ) ) {
				continue;
			}
			self::assertSame( $entry['kind'], $claims[ $key ] ?? null, "$key belongs to a kind of this branch." );
		}
	}

	public function testWhatWritesIsNotInThisBranch(): void {
		foreach ( AB_MCP_Sync_Db_Kinds::all() as $kind ) {
			// The post kind writes since branch 8, the term kind since branch 9
			// (the term writer, in Pro), the attachment kind since branch 10
			// (AB_MCP_Sync_Attachment_Writer), the kinds of the structure of a
			// site since branch 11 (menus, widget areas, the additional CSS,
			// options): every kind exports its objects.
			if ( in_array( $kind->kind(), array( 'post', 'term', 'attachment', 'menu', 'widget_area', 'custom_css', 'option' ), true ) ) {
				self::assertSame( array(), $kind->export( array() ), 'The kind exports its objects (branches 8 and 9): ' . $kind->kind() );
				self::assertSame( 'ab_mcp_sync_object_invalid', $kind->export( array( 'x' ) )->get_error_code() );
			}
			// Every other method of the interface that would write answers
			// that the kind does not write, whatever the kind: the engine
			// writes through the writers registered (AB_MCP_Sync_Writers), never
			// through a kind (since branch 11 every kind exports, so the
			// methods are asked for each of them; the CI of free#141).
			foreach ( array(
				'rights'       => array( 'update', '1' ),
				'core_effects' => array( 'update' ),
				'fields'       => array(),
				'parts'        => array( array() ),
				'backup'       => array( array() ),
				'write'        => array( array() ),
				'read_back'    => array( array() ),
				'restore_part' => array( array() ),
				'post_write'   => array( array() ),
				'verify'       => array( array() ),
			) as $method => $args ) {
				$answer = $kind->$method( ...$args );
				self::assertInstanceOf( \WP_Error::class, $answer, $kind->kind() . "::$method" );
				self::assertSame( 'ab_mcp_sync_not_in_branch', $answer->get_error_code() );
				self::assertSame( $method, $answer->get_error_data()['method'] );
				self::assertStringContainsString( 'branch 8 of Z8', $answer->get_error_message() );
			}
			self::assertInstanceOf( \WP_Error::class, $kind->canonical( 'post 1' ), 'canonical() names the form it takes.' );
		}
	}

	public function testTheBudgetOfTheInventory(): void {
		$now                          = 1000.0;
		AB_MCP_Sync_Inventory::$clock = static function () use ( &$now ) {
			return $now;
		};
		$source = AB_MCP_Sync_Inventory::source( array(), 60 );
		self::assertSame( 1060.0, $source['deadline'] );
		self::assertFalse( AB_MCP_Sync_Inventory::out_of_time( $source ) );
		$now = 1059.9;
		self::assertFalse( AB_MCP_Sync_Inventory::out_of_time( $source ) );
		$now = 1060.0;
		self::assertTrue( AB_MCP_Sync_Inventory::out_of_time( $source ) );
		self::assertSame( 60, AB_MCP_Sync_Inventory::BUDGET );
		self::assertNull( $source['objects'], 'No bound of objects unless the source names one.' );
	}

	public function testASourceMayBoundTheObjectsOfAnInventory(): void {
		$base   = array( 'locks' => array() );
		$source = AB_MCP_Sync_Inventory::source( array(), 60, null, 2 );
		self::assertSame( 2, $source['objects'] );
		self::assertFalse( AB_MCP_Sync_Inventory::out_of_time( $source ) );
		AB_MCP_Sync_Inventory::entry( $base );
		self::assertFalse( AB_MCP_Sync_Inventory::out_of_time( $source ), 'One object of two.' );
		AB_MCP_Sync_Inventory::entry( $base );
		self::assertTrue( AB_MCP_Sync_Inventory::out_of_time( $source ), 'The bound reached, before the time.' );
		$unbound = AB_MCP_Sync_Inventory::source( array(), 60 );
		self::assertFalse( AB_MCP_Sync_Inventory::out_of_time( $unbound ), 'A source without a bound counts no objects.' );
		$again = AB_MCP_Sync_Inventory::source( array(), 60, null, 2 );
		self::assertFalse( AB_MCP_Sync_Inventory::out_of_time( $again ), 'A new source counts anew.' );
		self::assertSame( 1, AB_MCP_Sync_Inventory::source( array(), 60, null, 0 )['objects'], 'At least one object.' );
		self::assertFalse( AB_MCP_Sync_Inventory::out_of_time( 'no source' ) );
	}

	public function testTheStatusOfAnObjectOfTheInventory(): void {
		$base = array( 'form' => array( 'x' ), 'locks' => array() );
		self::assertSame( array( 'locks' => array(), 'mapped' => null, 'mapped_possible' => null, 'status' => 'z8' ), AB_MCP_Sync_Inventory::entry( $base ), 'Without a hash, no mapped form (Z8 branch 6).' );
		self::assertSame( 'locked', AB_MCP_Sync_Inventory::entry( array( 'locks' => array( array( 'key' => 'post:builder' ) ) ) + $base )['status'] );
		self::assertSame( 'z8', AB_MCP_Sync_Inventory::entry( array( 'status' => 'core' ) + $base )['status'] );
		self::assertSame( 'locked', AB_MCP_Sync_Inventory::entry( array( 'status' => 'core', 'locks' => array( array( 'key' => 'option:off_schema' ) ) ) + $base )['status'] );
		self::assertSame( 'locked', AB_MCP_Sync_Inventory::entry( array( 'status' => 'unclassified' ) + $base )['status'] );
		self::assertSame( 'locked', AB_MCP_Sync_Inventory::entry( array( 'status' => 'owner' ) + $base )['status'] );
		foreach ( array( 'b9', 'guarded', 'unreachable', 'unreadable' ) as $status ) {
			self::assertSame( $status, AB_MCP_Sync_Inventory::entry( array( 'status' => $status ) + $base )['status'] );
		}
	}

	/* ------------------------------------- credentials in each column */

	/** @return array<string,array{0:string,1:string,2:string}> column, value, field path. */
	public static function credentialColumns(): array {
		$values = array(
			'JSON'                  => array( '{"api_key":"probe"}', 'api_key' ),
			'serialized'            => array( 'a:1:{s:8:"password";s:5:"probe";}', 'password' ),
			'a block'               => array( '<!-- wp:acme/box {"token":"probe"} /-->', '[block:acme/box].token' ),
			'a shortcode'           => array( '[acme secret="probe"]', '[shortcode:acme].secret' ),
			'a shortcode, escaped'  => array( '[acme data=\'{\\"api_key\\":\\"probe\\"}\']', '[shortcode:acme].data.api_key' ),
			'a shortcode, position' => array( "[acme '{\"client_secret\":\"probe\"}']", '[shortcode:acme].0.client_secret' ),
		);
		$out = array();
		// Every column of the form a text can stand in (wp-admin/includes/schema.php).
		// post_password is a credential by its name (testAProtectedPostLocks()).
		foreach ( array( 'post_content', 'post_title', 'post_excerpt', 'post_status', 'comment_status', 'ping_status', 'post_name', 'post_content_filtered', 'post_type', 'post_mime_type' ) as $column ) {
			foreach ( $values as $what => list( $value, $field ) ) {
				$out[ $column . ', ' . $what ] = array( $column, $value, $field );
			}
		}
		return $out;
	}

	#[DataProvider( 'credentialColumns' )]
	public function testEachColumnOfAPostIsAUnitOfTheCredentialCheck( string $column, string $value, string $field ): void {
		$row = self::post_row();
		$ctx = AB_MCP_Sync_Canon::context(
			array( 'https://staging.test' ),
			static function ( int $id ) {
				return 'user' . $id;
			}
		);
		$acc = AB_MCP_Sync_Canon::acc();
		AB_MCP_Sync_Kind_Post::row_form( $row, $ctx, $acc );
		self::assertSame( array(), $acc['credentials']['mixed'], 'Clean without the value.' );
		$row[ $column ] = $value;
		$acc            = AB_MCP_Sync_Canon::acc();
		AB_MCP_Sync_Kind_Post::row_form( $row, $ctx, $acc );
		self::assertSame( array( array( 'unit' => $column, 'fields' => array( $field ) ) ), $acc['credentials']['mixed'] );
		self::assertContains( array( '*:credential_field', $column ), array_map( static fn( $l ) => array( $l['key'], $l['at'] ), $acc['locks'] ) );
	}

	public function testAProtectedPostLocks(): void {
		// Codex, round 16 (A2): post_password is a credential by its name.
		$ctx = AB_MCP_Sync_Canon::context( array( 'https://staging.test' ) );
		$row = self::post_row();
		$acc = AB_MCP_Sync_Canon::acc();
		AB_MCP_Sync_Kind_Post::row_form( $row, $ctx, $acc );
		self::assertSame( array(), $acc['locks'], 'Without a password.' );
		$row['post_password'] = 'demo-secret';
		$acc                  = AB_MCP_Sync_Canon::acc();
		AB_MCP_Sync_Kind_Post::row_form( $row, $ctx, $acc );
		self::assertSame( array( array( 'unit' => 'post_password', 'fields' => array( 'post_password' ) ) ), $acc['credentials']['mixed'] );
		$lock = array_values( array_filter( $acc['locks'], static fn( $l ) => 'post_password' === $l['at'] ) );
		self::assertSame( array( 'post:password_protected', 'Z8d' ), array( $lock[0]['key'], $lock[0]['stage'] ) );
		self::assertStringContainsString( 'by hand', $lock[0]['reason'] );
		// A column of another kind named so: a field.
		$acc = AB_MCP_Sync_Canon::acc();
		\AB_MCP_Sync_Credentials::column( $acc, 'term', 'api_key', 'x' );
		self::assertSame( array( '*:credential_field' ), array_column( $acc['locks'], 'key' ) );
	}

	/* ------------------------------ the images the settings of a theme name */

	/**
	 * A setting of a theme as the inventory reads it, on a site whose posts
	 * are $posts (id => type; null: the table does not answer) and whose
	 * attachments have $files (file => ids).
	 *
	 * @return array{0:mixed,1:array[],2:array} The form, the references (id, at), the accumulator.
	 */
	private static function theme_setting( string $row, string $key, $value, ?array $posts, array $files = array() ): array {
		$saved           = $GLOBALS['wpdb'] ?? null;
		$GLOBALS['wpdb'] = new class( $posts, $files ) {
			public $posts       = 'wp_posts';
			public $postmeta    = 'wp_postmeta';
			public $last_error  = '';
			public $last_result = array();
			private $types;
			private $files;
			public function __construct( ?array $types, array $files ) {
				$this->types = $types;
				$this->files = $files;
			}
			public function prepare( $query, ...$args ) {
				return vsprintf( $query, $args );
			}
			public function query( $sql ) {
				if ( null !== $this->types && false !== strpos( $sql, 'm.meta_value = BINARY ' ) ) {
					// What the query means against a database: SyncCanonTest.
					preg_match( '/m\.meta_value = BINARY (.*?) AND /s', $sql, $m );
					$this->last_result = array_map( static fn( $id ) => (object) array( 'post_id' => (string) $id ), $this->files[ $m[1] ] ?? array() );
					return count( $this->last_result );
				}
				if ( null === $this->types || 1 !== preg_match( '/^SELECT post_type FROM wp_posts WHERE ID = (\d+)$/', $sql, $m ) ) {
					return false;
				}
				$type              = $this->types[ (int) $m[1] ] ?? null;
				$this->last_result = null === $type ? array() : array( (object) array( 'post_type' => $type ) );
				return count( $this->last_result );
			}
		};
		try {
			$acc  = AB_MCP_Sync_Canon::acc();
			$form = AB_MCP_Sync_Canon::structure( $value, AB_MCP_Sync_Canon::context( array( 'https://live.test', 'https://kopie.test' ) ), $acc, 'option', 'theme_mod:' . $key, AB_MCP_Sync_Kind_Option::leaf( $row, $key, $acc, 'https://kopie.test/wp-content/uploads' ) );
			return array( $form, array_map( static fn( array $ref ): array => array( $ref['space'], $ref['id'], $ref['at'], $ref['strength'] ), $acc['refs'] ), $acc );
		} finally {
			$GLOBALS['wpdb'] = $saved;
		}
	}

	/** @return array<string,array{0:string,1:string,2:string[]}> The row, the setting, the path to its number. */
	public static function themeImages(): array {
		$out = array( 'the header image' => array( 'theme_mods_eins', 'header_image_data', array( 'attachment_id' ) ) );
		foreach ( array( 'custom_logo', 'header_video', 'header_sticky_logo', 'header_sticky_mobile_logo', 'transparent_header_logo', 'transparent_header_mobile_logo', 'mobile_logo' ) as $name ) {
			$out[ $name ] = array( 'theme_mods_eins-child', $name, array() );
		}
		return $out + array(
			'a background of Astra'               => array( 'astra-settings', 'footer-bg-obj', array( 'background-media' ) ),
			'a background of Astra, by the device' => array( 'astra-settings', 'site-layout-outside-bg-obj-responsive', array( 'desktop', 'background-media' ) ),
		);
	}

	#[DataProvider( 'themeImages' )]
	public function testANumberThatIsAnImageOfAThemeIsReadAsThatImage( string $row, string $key, array $path ): void {
		$at     = implode( '.', array_merge( array( 'theme_mod:' . $key ), $path ) );
		$with   = static function ( $value ) use ( $path ) {
			foreach ( array_reverse( $path ) as $name ) {
				$value = array( $name => $value, 'width' => 12 );
			}
			return $value;
		};
		$marker = $with( array( '~ref' => 'post', 'id' => 12 ) );
		$named  = array( array( 'post', 12, $at, 'strong' ) );
		self::assertSame( array( $marker, $named ), array_slice( self::theme_setting( $row, $key, $with( 12 ), array( 12 => 'attachment' ) ), 0, 2 ) );
		self::assertSame( array( $marker, $named ), array_slice( self::theme_setting( $row, $key, $with( '12' ), array( 12 => 'attachment' ) ), 0, 2 ), 'As text.' );
		// The image deleted, or the number of a page: the same form, so the setting has the same hash, and no reference.
		foreach ( array( array(), array( 12 => 'page' ) ) as $posts ) {
			list( $form, $refs, $acc ) = self::theme_setting( $row, $key, $with( 12 ), $posts );
			self::assertSame( array( $marker, array(), array(), array(), array() ), array( $form, $refs, $acc['locks'], $acc['spelling'], $acc['unread'] ) );
		}
		// What names no image stays as it is.
		foreach ( array( '', 0, '0', null, false, true, -1, '12px', 1.5, 'logo-2026.png' ) as $value ) {
			list( $form, $refs, $acc ) = self::theme_setting( $row, $key, $with( $value ), array( 12 => 'attachment' ) );
			self::assertSame( array( $with( $value ), array(), array(), array(), array() ), array( $form, $refs, $acc['locks'], $acc['spelling'], $acc['unread'] ), var_export( $value, true ) );
		}
		// A table that does not answer: not read whole, never «no image».
		self::assertSame( array( 'posts' ), self::theme_setting( $row, $key, $with( 12 ), null )[2]['unread'] );
	}

	public function testAnyOtherNumberOfAThemeStaysANumber(): void {
		$at = array( 12 => 'attachment' );
		foreach (
			array(
				array( 'theme_mods_eins', 'zz_breite', 12 ),
				array( 'theme_mods_eins', 'zz', array( 'custom_logo' => 12, 'attachment_id' => 12 ) ),
				array( 'theme_mods_eins', 'custom_logo', array( 'width' => 12 ) ),
				array( 'theme_mods_eins', 'header_image_data', array( 'height' => 12, 'more' => array( 'attachment_id' => 12 ) ) ),
				array( 'theme_mods_eins', 'footer-bg-obj', array( 'background-media' => 12 ) ),
				array( 'astra-settings', 'custom_logo', 12 ),
				array( 'astra-settings', 'zz-background-media', 12 ),
				array( 'zz_theme_settings', 'custom_logo', 12 ),
			) as list( $row, $key, $value )
		) {
			self::assertSame( array( $value, array() ), array_slice( self::theme_setting( $row, $key, $value, $at ), 0, 2 ), $row . ' ' . $key );
		}
	}

	/** @return array<string,array{0:string,1:int[]}> The text of the setting, the attachments it names. */
	public static function themeAddresses(): array {
		$up = '://kopie.test/wp-content/uploads/';
		return array(
			'a file of one attachment'         => array( 'https' . $up . '2026/12/grund.jpg', array( 12 ) ),
			'the same over http'               => array( 'http' . $up . '2026/12/grund.jpg', array( 12 ) ),
			'a file of two attachments'        => array( 'https' . $up . '2026/12/zweimal.jpg', array() ),
			'a smaller size of it'             => array( 'https' . $up . '2026/12/grund-300x200.jpg', array() ),
			'with a query'                     => array( 'https' . $up . '2026/12/grund.jpg?v=2', array( 12 ) ),
			'with a fragment'                  => array( 'https' . $up . '2026/12/grund.jpg#oben', array( 12 ) ),
			'a file of the theme'              => array( 'https://kopie.test/wp-content/themes/eins/2026/12/grund.jpg', array() ),
			'a folder that begins alike'       => array( 'https://kopie.test/wp-content/uploads-2/2026/12/grund.jpg', array() ),
			'another site'                     => array( 'https://cdn.test/wp-content/uploads/2026/12/grund.jpg', array() ),
			'an address inside a text'         => array( 'url(https' . $up . '2026/12/grund.jpg)', array() ),
			'the folder itself'                => array( 'https' . $up, array() ),
			'no address'                       => array( '2026/12/grund.jpg', array() ),
		);
	}

	#[DataProvider( 'themeAddresses' )]
	public function testAnAddressThatIsAnImageOfThisSiteNamesItAndStaysAnAddress( string $text, array $ids ): void {
		$files = array( '2026/12/grund.jpg' => array( 12 ), '2026/12/zweimal.jpg' => array( 12, 15 ), '' => array( 9 ) );
		$ctx   = AB_MCP_Sync_Canon::context( array( 'https://live.test', 'https://kopie.test' ) );
		foreach ( array( 'theme_mod:background_image' => array( 'background_image', $text ), 'theme_mod:zz.desktop.url' => array( 'zz', array( 'desktop' => array( 'url' => $text ) ) ) ) as $at => list( $key, $value ) ) {
			list( $form, $refs, $acc ) = self::theme_setting( 'theme_mods_eins', $key, $value, array( 12 => 'attachment', 15 => 'attachment' ), $files );
			$plain                     = AB_MCP_Sync_Canon::acc();
			self::assertSame( AB_MCP_Sync_Canon::structure( $value, $ctx, $plain, 'option', 'theme_mod:' . $key ), $form, 'The form of before.' );
			self::assertSame( array_map( static fn( int $id ): array => array( 'post', $id, $at, 'strong' ), $ids ), $refs );
			self::assertSame( array( $plain['locks'], $plain['spelling'], array() ), array( $acc['locks'], $acc['spelling'], $acc['unread'] ), 'No other lock.' );
		}
	}

	/** Where the uploads are is asked for every text that may be an address of one of their files. */
	#[TestWith( array( 'https://kopie.test/a.jpg', true ) )]
	#[TestWith( array( '/wp-content/uploads/2026/12/grund.jpg', true ) )]
	#[TestWith( array( array( 'desktop' => array( 'url' => '/wp-content/uploads/a.jpg' ) ), true ) )]
	#[TestWith( array( '{"url":"\\/wp-content\\/uploads\\/a.jpg"}', true ) )]
	#[TestWith( array( array( 'color' => '#ffffff', 'size' => 12 ), false ) )]
	public function testATextThatMayBeAnAddressIsOneFromTheRootAsWell( $value, bool $may ): void {
		self::assertSame( $may, ( new \ReflectionMethod( AB_MCP_Sync_Kind_Option::class, 'holds_address' ) )->invoke( null, $value ) );
	}

	public function testAnAddressWhoseImageCannotBeAskedIsNotReadWhole(): void {
		self::assertSame( array( 'postmeta' ), self::theme_setting( 'theme_mods_eins', 'background_image', 'https://kopie.test/wp-content/uploads/2026/12/grund.jpg', null )[2]['unread'] );
	}

	/** A row of a post as the table holds it. */
	private static function post_row(): array {
		return array(
			'ID'                    => '7',
			'post_author'           => '1',
			'post_date'             => '2026-10-01 10:00:00',
			'post_date_gmt'         => '2026-10-01 08:00:00',
			'post_content'          => '',
			'post_title'            => 'Titel',
			'post_excerpt'          => '',
			'post_status'           => 'publish',
			'comment_status'        => 'open',
			'ping_status'           => 'open',
			'post_password'         => '',
			'post_name'             => 'titel',
			'to_ping'               => '',
			'pinged'                => '',
			'post_modified'         => '2026-10-01 10:00:00',
			'post_modified_gmt'     => '2026-10-01 08:00:00',
			'post_content_filtered' => '',
			'post_parent'           => '0',
			'guid'                  => 'https://staging.test/?p=7',
			'menu_order'            => '0',
			'post_type'             => 'post',
			'post_mime_type'        => '',
			'comment_count'         => '0',
		);
	}

	/**
	 * Prüft: of the settings of a plugin a list goes to another website only in
	 * the field that holds one; a title that is a list stays.
	 * Sonst: the plugin gets a list where it reads a text, and the page breaks.
	 */
	public function testAListGoesOnlyInTheFieldThatHoldsOne(): void {
		$list = array( 'https://example.com/profil' );
		self::assertSame(
			array( true, false, true ),
			array( AB_MCP_Sync_Plugin_Settings::may_go( 'other_social_urls', $list ), AB_MCP_Sync_Plugin_Settings::may_go( 'homepage_title', $list ), AB_MCP_Sync_Plugin_Settings::may_go( 'homepage_title', $list[0] ) )
		);
	}
}
