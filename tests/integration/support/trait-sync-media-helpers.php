<?php
/**
 * The setup and the helpers of tests/integration/SyncMediaTest.php, moved
 * here unchanged (Z8b branch 9, P1): both sites reset before and after each
 * case, the uploads of both sites in a root of these cases alone, B the
 * staging site of A, attachments made as the media library makes them,
 * packages of B taken over, the report, the plan, the run and the way back
 * through the gate of the plugin, rows of A read past every cache, the files
 * of the uploads of a site with their SHA-256, and the filters that record
 * every deletion. In a file of their own so that another class that runs
 * cases of the kind attachment (the replacer of media files and its seam,
 * SyncMediaReplaceTest and SyncMediaReplaceSeamTest) uses the same ones;
 * logo() and bytes_b() came with the replacer from Pro (U1 of branch 9).
 * args(), herbstfest() and piece() came unchanged from
 * SyncSinglePieceTest (T2 of the partial takeover), for the entrance of the
 * person too (SyncPieceEntranceTest, T1).
 *
 * The class that uses the trait extends PHPUnit\Framework\TestCase (the
 * helpers call self::assert...() and self::fail()) and runs in the
 * integration suite: site A in its process, site B in processes of its own.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Sites;
use AB_MCP_IT_Sync_Steps;
use AB_MCP_Protected_Store;
use AB_MCP_REST_Controller;
use AB_MCP_Staging;
use AB_MCP_Sync_Anchor;
use AB_MCP_Sync_Engine;
use AB_MCP_Sync_Exclusions;
use AB_MCP_Sync_Guard;
use AB_MCP_Sync_Import;
use AB_MCP_Sync_Push;
use AB_MCP_Sync_Report;
use AB_MCP_Sync_Resources;
use AB_MCP_Sync_Schema;
use AB_MCP_Tool_Registry;
use AB_MCP_Tools_Staging;
use ReflectionMethod;
use RuntimeException;

require_once AB_MCP_DIR . 'includes/sync/class-sync-import.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-pairs-tool.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-report.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-push.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-revert.php';
require_once AB_MCP_DIR . 'includes/tools/class-tools-staging.php';

trait SyncMediaHelpers {
	/**
	 * The uploads of both sites in these cases, relative to their WordPress
	 * (the option upload_path): a root of this class alone, made anew for
	 * each case and removed after it. The integration suite runs every class
	 * against the same two sites; another class may leave files in
	 * wp-content/uploads, and these cases neither assume those empty nor
	 * touch them (CI run 42480445606 of free#140). A filter that gives the
	 * uploads another folder would lock the media
	 * (AB_MCP_Sync_Media::uploads()); the option does not.
	 */
	private const UPLOADS = 'wp-content/uploads-medien';

	/** The date every object of these tests carries, on both sites. */
	private const DATE = '2026-10-01 10:00:00';

	/** A PDF of one empty page, as small as a reader opens it. */
	private const PDF = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/MediaBox[0 0 200 200]/Parent 2 0 R>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";

	/** The refusal of a package of media that packs no file, as wp_site_export gives it (make_media()). */
	private const MEDIA_NONE = 'No file of the attachments named could be packed: each was withheld (for example, this account may not read it, or it is no longer there), has a file list that does not read whole on this site (a file missing, a link, a path out of the uploads), or is more than one package carries. This message does not say which applies to which attachment. Check those attachments in the media library of this site. If this account lacks permission, retry with an account that may read the attachment. Its files must also be readable and fit in one package. For an attachment that exceeds the package limit, use the media library on the production site. Or pass others in refs.';

	/** @var string|null DOCUMENT_ROOT before the case. */
	private $docroot_before;

	/** @var array[] The deletions the filters of a case saw. */
	private $deletions = array();

	/** @var string[] The files of the uploads of A before the case. */
	private $files_before = array();

	/** @var callable|null The filter of user_has_cap a case added (only it is removed: the core has its own there). */
	private $caps_filter = null;

	protected function setUp(): void {
		AB_MCP_IT_Sites::reset( 'a' );
		AB_MCP_IT_Sites::reset( 'b' );
		self::wipe();
		// The root of this class on both sites, clear of what a case of it
		// left before (a run that ended early), never another's files.
		self::empty_uploads();
		self::remove_outside();
		update_option( 'upload_path', self::UPLOADS );
		wp_upload_dir( null, false, true );
		self::b( array( array( 'op' => 'update_option', 'name' => 'upload_path', 'value' => self::UPLOADS ) ) );
		$this->docroot_before     = $_SERVER['DOCUMENT_ROOT'] ?? null;
		$_SERVER['DOCUMENT_ROOT'] = AB_MCP_IT_Sites::docroot( 'a' );
		AB_MCP_Protected_Store::forget();
		AB_MCP_Sync_Schema::forget();
		AB_MCP_Sync_Guard::disarm();
		delete_option( AB_MCP_Sync_Guard::OPTION );
		delete_option( \AB_MCP_Change_Lock::OPTION );
		wp_set_current_user( self::admin() );
		self::assertIsArray( AB_MCP_Sync_Schema::install() );
		$this->deletions = array();
		require_once ABSPATH . 'wp-admin/includes/image.php';
	}

	protected function tearDown(): void {
		if ( null === $this->docroot_before ) {
			unset( $_SERVER['DOCUMENT_ROOT'] );
		} else {
			$_SERVER['DOCUMENT_ROOT'] = $this->docroot_before;
		}
		AB_MCP_Protected_Store::forget();
		AB_MCP_Sync_Guard::disarm();
		AB_MCP_Sync_Engine::$probe    = null;
		\AB_MCP_Sync_Attachment_Writer::$probe = null;
		AB_MCP_Sync_Resources::$probe = null;
		AB_MCP_Sync_Resources::$time  = null;
		delete_option( \AB_MCP_Change_Lock::OPTION );
		remove_all_filters( 'pre_delete_post' );
		remove_all_filters( 'pre_trash_post' );
		remove_all_filters( 'wp_delete_file' );
		remove_all_filters( 'upload_mimes' );
		remove_all_filters( 'mime_types' );
		remove_all_actions( 'delete_option' );
		remove_all_actions( 'add_attachment' );
		remove_all_filters( 'wp_check_filetype_and_ext' );
		self::remove_outside();
		if ( null !== $this->caps_filter ) {
			remove_filter( 'user_has_cap', $this->caps_filter );
			$this->caps_filter = null;
		}
		self::empty_uploads();
	}

	public static function tearDownAfterClass(): void {
		AB_MCP_IT_Sites::reset( 'a' );
		AB_MCP_IT_Sites::reset( 'b' );
		// The uploads as the sites have them again (the option is gone with
		// the reset): the cache of this process forgets this class's root.
		wp_upload_dir( null, false, true );
		self::wipe();
		self::empty_uploads();
		AB_MCP_Protected_Store::forget();
		AB_MCP_Sync_Schema::forget();
	}

	/* ------------------------------------------------------------ helpers */

	private static function admin(): int {
		return (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'];
	}

	private static function wipe(): void {
		$root = (string) AB_MCP_IT_Sites::state()['root'];
		self::remove_tree( $root . '/ab-mcp-store', $root );
	}

	/** The uploads root of this class on a site (UPLOADS). */
	private static function uploads_root( string $site ): string {
		return AB_MCP_IT_Sites::docroot( $site ) . '/' . self::UPLOADS;
	}

	/** The uploads root of this class removed on both sites, with all it holds (only this class writes there). */
	private static function empty_uploads(): void {
		$root = (string) AB_MCP_IT_Sites::state()['root'];
		foreach ( array( 'a', 'b' ) as $site ) {
			$uploads = self::uploads_root( $site );
			if ( is_dir( $uploads ) || is_link( $uploads ) ) {
				self::remove_tree( $uploads, $root );
			}
		}
	}

	/** The folder outside the uploads a case lets a link point to (a case that failed before its end leaves it). */
	private static function remove_outside(): void {
		$outside = AB_MCP_IT_Sites::docroot( 'a' ) . '/umweg-aussen';
		if ( is_dir( $outside ) ) {
			self::remove_tree( $outside, (string) AB_MCP_IT_Sites::state()['root'] );
		}
	}

	private static function remove_tree( string $path, string $root ): void {
		if ( 0 !== strpos( $path, $root . '/' ) ) {
			throw new RuntimeException( "Will not remove $path: it is not in AB_IT_ROOT." );
		}
		if ( is_link( $path ) || is_file( $path ) ) {
			unlink( $path );
			return;
		}
		if ( ! is_dir( $path ) ) {
			return;
		}
		foreach ( array_diff( (array) scandir( $path ), array( '.', '..' ) ) as $entry ) {
			self::remove_tree( $path . '/' . $entry, $root );
		}
		rmdir( $path );
	}

	/** Steps on site B. */
	private static function b( array $steps ): array {
		return AB_MCP_IT_Sync_Steps::run( 'b', $steps );
	}

	/** B the staging site of A, A the production site of B with B's key confirmed. */
	private static function pair(): void {
		$b = self::b(
			array(
				array( 'op' => 'write_access' ),
				array(
					'op'          => 'staging_save',
					'role'        => 'staging',
					'partner_url' => AB_MCP_IT_Sites::url( 'a' ),
					'source'      => 'form',
				),
				array(
					'op' => 'pairing_code',
					'as' => 'code',
				),
			)
		);
		\AB_MCP_Settings::set( \AB_MCP_Site_Mode::KEY, \AB_MCP_Site_Mode::FULL );
		$saved = AB_MCP_Staging::save( 'production', AB_MCP_IT_Sites::url( 'b' ), 'staging', self::admin(), 'form' );
		self::assertIsArray( $saved, is_wp_error( $saved ) ? $saved->get_error_message() : '' );
		$prepared = AB_MCP_Sync_Anchor::prepare_from_code( $b['code'], self::admin() );
		self::assertIsArray( $prepared, is_wp_error( $prepared ) ? $prepared->get_error_message() : '' );
		self::assertIsArray( AB_MCP_Sync_Anchor::confirm( $prepared['fingerprint'], self::admin() ) );
	}

	/** The bytes of a JPEG of one colour, the same on both sites. */
	private static function jpeg( int $w, int $h, array $rgb ): string {
		$gd = imagecreatetruecolor( $w, $h );
		imagefilledrectangle( $gd, 0, 0, $w, $h, imagecolorallocate( $gd, ...$rgb ) );
		ob_start();
		imagejpeg( $gd, null, 90 );
		return (string) ob_get_clean();
	}

	/** An attachment of B, as the media library makes it: its id. */
	private static function upload_b( string $name, string $mime, string $bytes, array $args = array(), ?string $alt = null ): int {
		$step = array(
			'op'    => 'upload',
			'name'  => $name,
			'mime'  => $mime,
			'bytes' => base64_encode( $bytes ),
			'args'  => $args,
			'as'    => 'id',
		);
		if ( null !== $alt ) {
			$step['alt'] = $alt;
		}
		return (int) self::b( array( $step ) )['id'];
	}

	/** An attachment of A, in this process, as the media library makes it. */
	private static function upload_a( string $name, string $mime, string $bytes, array $args = array(), ?string $alt = null, string $time = '2026/10' ): int {
		$up = wp_upload_bits( $name, null, $bytes, $time );
		self::assertFalse( $up['error'] );
		$id = wp_insert_attachment(
			wp_slash(
				array_merge(
					array(
						'post_mime_type' => $mime,
						'post_title'     => pathinfo( $name, PATHINFO_FILENAME ),
						'post_status'    => 'inherit',
						'post_date'      => self::DATE,
						'post_date_gmt'  => self::DATE,
					),
					$args
				)
			),
			$up['file'],
			0,
			true
		);
		self::assertIsInt( $id );
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $up['file'] ) );
		if ( null !== $alt ) {
			update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( $alt ) );
		}
		return $id;
	}

	/** A post of B. */
	private static function on_b( array $args ): int {
		return (int) self::b(
			array(
				array(
					'op'   => 'insert_post',
					'args' => $args,
					'as'   => 'post',
				),
			)
		)['post'];
	}

	/** B's packages of before removed (an account keeps three open exports at most). */
	private static function clear_b(): void {
		self::b( array( array( 'op' => 'store_cleanup', 'now' => time() + 2 * DAY_IN_SECONDS ) ) );
	}

	/** B packs its inventory and A takes it over: the package ids. */
	private static function staged(): array {
		self::clear_b();
		$ids    = array();
		$cursor = null;
		do {
			$step = array(
				'op'      => 'export',
				'purpose' => 'inventory',
				'as'      => 'package',
			);
			if ( null !== $cursor ) {
				$step['cursor'] = $cursor;
			}
			$package = self::b( array( $step ) )['package'];
			$cursor  = $package['cursor'];
			$ids[]   = self::import_package( $package, 'inventory', null );
		} while ( null !== $cursor && count( $ids ) < 50 );
		return $ids;
	}

	/** A package of B taken over here, chunk by chunk. */
	private static function import_package( array $package, string $purpose, ?string $report_hash ): string {
		$begin = array(
			'package_id' => $package['package_id'],
			'manifest'   => $package['manifest'],
			'purpose'    => $purpose,
		);
		if ( null !== $report_hash ) {
			$begin['report_hash'] = $report_hash;
		}
		$state = AB_MCP_Sync_Import::call( $begin );
		self::assertIsArray( $state, is_wp_error( $state ) ? $state->get_error_message() : '' );
		foreach ( range( 0, $package['chunks'] - 1 ) as $i ) {
			$data  = self::b(
				array(
					array(
						'op'         => 'export_chunk',
						'package_id' => $package['package_id'],
						'chunk'      => $i,
						'as'         => 'c',
					),
				)
			)['c']['data'];
			$state = AB_MCP_Sync_Import::call(
				array(
					'package_id' => $package['package_id'],
					'chunk'      => $i,
					'data'       => $data,
				)
			);
			self::assertIsArray( $state, is_wp_error( $state ) ? $state->get_error_message() : '' );
		}
		self::assertTrue( $state['complete'] );
		return (string) $package['package_id'];
	}

	/** B packs the objects (or the media) of a report and A takes them over: the package id. */
	private static function packed( string $purpose, string $report_hash, array $refs ): string {
		$package = self::b(
			array(
				array(
					'op'          => 'export',
					'purpose'     => $purpose,
					'report_hash' => $report_hash,
					'refs'        => $refs,
					'as'          => 'package',
				),
			)
		)['package'];
		self::assertSame( $purpose, $package['purpose'] ?? null, (string) json_encode( $package ) );
		return self::import_package( $package, $purpose, $report_hash );
	}

	/** The definition of a tool of the staging group. */
	private static function def( string $name ): array {
		$r = new AB_MCP_Tool_Registry();
		AB_MCP_Tools_Staging::register( $r );
		return $r->get( $name );
	}

	/**
	 * A tool through the gate of the plugin, in this process; Pro from the
	 * first call of wp_site_push or wp_site_revert on (AB_MCP_IT_Edition).
	 */
	private static function gated( string $name, array $a ) {
		\AB_MCP_IT_Edition::pro_for( $name );
		return AB_MCP_REST_Controller::run_tool( $name, self::def( $name ), $a );
	}

	/** Every entry of these categories of a fresh proposal paired. */
	private static function paired( array $ids, array $categories = array( 'equal' ) ): void {
		$answer = self::gated( 'wp_site_pairs', array( 'action' => 'propose', 'packages' => $ids ) );
		while ( is_array( $answer ) && false === $answer['done'] ) {
			$answer = self::gated( 'wp_site_pairs', array( 'action' => 'propose', 'proposal_id' => $answer['proposal_id'] ) );
		}
		self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '' );
		$args    = array(
			'action'      => 'confirm',
			'proposal_id' => $answer['proposal_id'],
			'categories'  => $categories,
		);
		$preview = self::gated( 'wp_site_pairs', $args );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		$done = self::gated( 'wp_site_pairs', $args + array( 'confirm_token' => $preview['confirm_token'] ) );
		self::assertIsArray( $done, is_wp_error( $done ) ? $done->get_error_message() : '' );
	}

	/** wp_site_diff in this process, worked out to its end and paged: every entry; with the packages of an environment where given. */
	private static function report( array $ids, array $environment = array() ): array {
		$answer = AB_MCP_Sync_Report::call( array( 'packages' => $ids ) + ( array() === $environment ? array() : array( 'environment' => $environment ) ) );
		$calls  = 1;
		while ( is_array( $answer ) && false === $answer['done'] ) {
			$answer = AB_MCP_Sync_Report::call( array( 'report_id' => $answer['report_id'] ) );
			++$calls;
			self::assertLessThan( 300, $calls );
		}
		self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '' );
		$all  = $answer['entries'];
		$page = $answer;
		while ( null !== $page['cursor'] ) {
			$page = AB_MCP_Sync_Report::call( array( 'report_id' => $answer['report_id'], 'cursor' => $page['cursor'] ) );
			self::assertIsArray( $page );
			$all = array_merge( $all, $page['entries'] );
		}
		$answer['all'] = $all;
		return $answer;
	}

	/** The entry of an object: a post by its slug ('post:about'), an attachment by its file ('attachment:2026/10/a.jpg'). */
	private static function entry( array $entries, string $name ): array {
		list( $kind, $key ) = explode( ':', $name, 2 );
		foreach ( $entries as $entry ) {
			foreach ( array( 'staging', 'live' ) as $side ) {
				$identity = $entry[ $side ]['identity'] ?? array();
				if ( $kind === $entry['kind'] && ( ( 'post' === $kind && ( $identity['post_name'] ?? null ) === $key ) || ( 'attachment' === $kind && ( $identity['file'] ?? null ) === $key ) ) ) {
					return $entry;
				}
			}
		}
		self::fail( "No entry for $name: " . json_encode( array_map( static fn( $e ) => array( $e['kind'], $e['result'], $e['staging']['identity'] ?? null ), $entries ) ) );
	}

	/** The report (with the packages of an environment where given), the packages and the arguments of a plan for these entries. */
	private static function planned( array $names, array $extra = array(), array $environment = array() ): array {
		$report = self::report( self::staged(), $environment );
		$select = array();
		$refs   = array();
		$media  = array();
		foreach ( $names as $name ) {
			$entry    = self::entry( $report['all'], $name );
			$select[] = (int) $entry['n'];
			if ( isset( $entry['staging']['ref'] ) ) {
				$refs[] = array(
					'kind' => $entry['kind'],
					'ref'  => (string) $entry['staging']['ref'],
				);
				if ( 'attachment' === $entry['kind'] ) {
					$media[] = array(
						'kind' => 'attachment',
						'ref'  => (string) $entry['staging']['ref'],
					);
				}
			}
		}
		self::clear_b();
		$packages = array( self::packed( 'objects', $report['report_hash'], $refs ) );
		if ( array() !== $media ) {
			$packages[] = self::packed( 'media', $report['report_hash'], $media );
		}
		return array(
			'report' => $report,
			'args'   => array(
				'action'    => 'plan',
				'report_id' => $report['report_id'],
				'select'    => $select,
				'packages'  => $packages,
			) + $extra,
		);
	}

	/** A plan confirmed in this process: the run. */
	private static function begun( array $args ): array {
		$preview = self::gated( 'wp_site_push', $args );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		self::assertTrue( $preview['confirm_required'] );
		$run = self::gated( 'wp_site_push', $args + array( 'confirm_token' => $preview['confirm_token'] ) );
		self::assertIsArray( $run, is_wp_error( $run ) ? $run->get_error_message() : '' );
		self::assertSame( 'open', $run['state'] );
		return $run;
	}

	/** The arguments of a post or page, the same on both sites but for $over. */
	private static function args( string $type, string $name, string $content, array $over = array() ): array {
		return array_merge(
			array(
				'post_type'     => $type,
				'post_status'   => 'publish',
				'post_title'    => ucfirst( $name ),
				'post_name'     => $name,
				'post_content'  => $content,
				'post_author'   => 1,
				'post_date'     => self::DATE,
				'post_date_gmt' => self::DATE,
			),
			$over
		);
	}

	/** The post of T2-1 on B: a new image in its contents and as featured image, under it; a new category. Their ids. */
	private static function herbstfest(): array {
		$image = self::upload_b( 'herbst.jpg', 'image/jpeg', self::jpeg( 1200, 800, array( 200, 120, 40 ) ), array( 'post_title' => 'Herbst' ), 'Laub im Herbst' );
		$term  = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'Neuigkeiten', 'taxonomy' => 'category', 'as' => 't' ) ) )['t'];
		$url   = AB_MCP_IT_Sites::url( 'b' ) . '/' . self::UPLOADS . '/2026/10/';
		$post  = self::on_b(
			self::args(
				'post',
				'herbstfest',
				'<!-- wp:paragraph --><p>Das Fest.</p><!-- /wp:paragraph -->' . "\n\n" . '<!-- wp:image {"id":' . $image . ',"sizeSlug":"large"} -->' . "\n" . '<figure class="wp-block-image size-large"><img src="' . $url . 'herbst-1024x683.jpg" alt="Laub im Herbst" class="wp-image-' . $image . '"/></figure>' . "\n" . '<!-- /wp:image -->',
				array( 'meta_input' => array( '_thumbnail_id' => $image ) )
			)
		);
		self::b(
			array(
				array( 'op' => 'set_terms', 'post' => $post, 'terms' => array( $term ), 'taxonomy' => 'category' ),
				array( 'op' => 'update_post', 'args' => array( 'ID' => $image, 'post_parent' => $post ) ),
			)
		);
		return array(
			'image' => $image,
			'term'  => $term,
			'post'  => $post,
		);
	}

	/** The run of the piece post:$name (as ran()) planned in the mode and begun, no step run: the run. */
	private static function piece( string $name, array $with = array(), bool $media = true ): array {
		$planned = self::planned( array_merge( array( 'post:' . $name ), $with ) );
		if ( ! $media ) {
			$planned['args']['packages'] = array_slice( $planned['args']['packages'], 0, 1 );
		}
		\AB_MCP_IT_Edition::pro();
		$plan = AB_MCP_Sync_Push::plan( $planned['args'], (int) self::entry( $planned['report']['all'], 'post:' . $name )['n'] );
		self::assertIsArray( $plan, is_wp_error( $plan ) ? $plan->get_error_message() . ' ' . json_encode( $plan->get_error_data() ) : '' );
		$run = ( new ReflectionMethod( AB_MCP_Sync_Push::class, 'begin' ) )->invoke( null, $plan );
		self::assertIsArray( $run, is_wp_error( $run ) ? $run->get_error_message() : '' );
		return $run;
	}

	/** Steps until the run is closed, at most $max. */
	private static function finish( int $run_id, int $max = 14 ): array {
		$answer = null;
		for ( $i = 0; $i < $max; $i++ ) {
			$answer = self::gated( 'wp_site_push', array( 'action' => 'next', 'run_id' => $run_id ) );
			self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '' );
			if ( in_array( $answer['state'], AB_MCP_Sync_Schema::CLOSED, true ) ) {
				return $answer;
			}
		}
		self::fail( 'The run did not close within ' . $max . ' steps: ' . json_encode( $answer ) );
	}

	/** The status of a run, its steps with their journals. */
	private static function run_status( int $run_id ): array {
		$status = self::gated( 'wp_site_push', array( 'action' => 'status', 'run_id' => $run_id ) );
		self::assertIsArray( $status, is_wp_error( $status ) ? $status->get_error_message() : '' );
		return $status;
	}

	/** The way back of a run, planned, confirmed and run to its close; $last the answer that closed it. */
	private static function back( int $run_id, ?array &$last = null ): array {
		$args    = array(
			'action' => 'plan',
			'run_id' => $run_id,
		);
		$preview = self::gated( 'wp_site_revert', $args );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		$begun = self::gated( 'wp_site_revert', $args + array( 'confirm_token' => $preview['confirm_token'] ) );
		self::assertIsArray( $begun, is_wp_error( $begun ) ? $begun->get_error_message() : '' );
		$answer = null;
		for ( $i = 0; $i < 14; $i++ ) {
			$answer = self::gated( 'wp_site_revert', array( 'action' => 'next', 'run_id' => (int) $begun['run_id'] ) );
			self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '' );
			if ( in_array( $answer['state'], AB_MCP_Sync_Schema::CLOSED, true ) ) {
				$last = $answer;
				return self::gated( 'wp_site_revert', array( 'action' => 'status', 'run_id' => (int) $begun['run_id'] ) );
			}
		}
		self::fail( 'The way back did not close.' );
	}

	/** The write steps of a status. */
	private static function writes( array $status ): array {
		return array_values( array_filter( $status['steps'], static fn( $s ) => 'write' === $s['op'] ) );
	}

	/** The message of the check before the first write. */
	private static function check_message( array $status ): string {
		foreach ( $status['steps'] as $step ) {
			if ( 'check' === $step['op'] ) {
				return (string) json_encode( $step['result'] );
			}
		}
		return '';
	}

	/** Every file of the uploads of a site: path => SHA-256. */
	private static function uploads_of( string $site ): array {
		$root = self::uploads_root( $site );
		$out  = array();
		if ( ! is_dir( $root ) ) {
			return $out;
		}
		$it = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $file ) {
			if ( $file->isFile() ) {
				$out[ substr( (string) $file->getPathname(), strlen( $root ) + 1 ) ] = hash_file( 'sha256', (string) $file->getPathname() );
			}
		}
		ksort( $out );
		return $out;
	}

	/** The attachment of A with this file (_wp_attached_file), read from the rows. */
	private static function attachment_a( string $file ): int {
		global $wpdb;
		$id = $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s", $file ) );
		self::assertNotNull( $id, "An attachment of A with the file $file." );
		return (int) $id;
	}

	/** A meta value of a post of A, read past every cache. */
	private static function meta_a( int $id, string $key ): array {
		return array_column( AB_MCP_IT_Sites::rows( 'a', 'postmeta', array( 'post_id' => (string) $id, 'meta_key' => $key ) ), 'meta_value' );
	}

	/** The row of a post of A, read past every cache. */
	private static function row_a( int $id ): array {
		$rows = AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'ID' => (string) $id ) );
		self::assertCount( 1, $rows, "Post $id of A." );
		return $rows[0];
	}

	/** Filters that record every deletion of a post, an option or a file of the site. */
	private function watch_deletions(): void {
		add_filter(
			'pre_delete_post',
			function ( $check, $post ) {
				$this->deletions[] = array( 'delete_post', (int) ( is_object( $post ) ? $post->ID : $post ) );
				return $check;
			},
			1,
			2
		);
		add_filter(
			'pre_trash_post',
			function ( $check, $post ) {
				$this->deletions[] = array( 'trash_post', (int) ( is_object( $post ) ? $post->ID : $post ) );
				return $check;
			},
			1,
			2
		);
		add_filter(
			'wp_delete_file',
			function ( $file ) {
				$this->deletions[] = array( 'delete_file', (string) $file );
				return $file;
			},
			1,
			1
		);
		add_action(
			'delete_option',
			function ( $option ) {
				if ( ! AB_MCP_Sync_Exclusions::option( (string) $option ) ) {
					$this->deletions[] = array( 'delete_option', (string) $option );
				}
			},
			1,
			1
		);
	}

	/** What wp_delete_attachment_files() would delete of an attachment of A, relative to the uploads, sorted. */
	private static function core_list( int $id ): array {
		$deleted = array();
		add_filter(
			'wp_delete_file',
			static function ( $file ) use ( &$deleted ) {
				$deleted[] = $file;
				return '';
			}
		);
		wp_delete_attachment_files( $id, wp_get_attachment_metadata( $id ), get_post_meta( $id, '_wp_attachment_backup_sizes', true ), get_attached_file( $id ) );
		remove_all_filters( 'wp_delete_file' );
		$base = (string) realpath( wp_get_upload_dir()['basedir'] );
		$out  = array();
		foreach ( $deleted as $file ) {
			$out[] = substr( (string) realpath( $file ), strlen( $base ) + 1 );
		}
		sort( $out );
		return $out;
	}

	/** The canonical form of an attachment of A, as the inventory reads it. */
	private static function canonical_a( int $id ): array {
		$kind = \AB_MCP_Sync_Db_Kinds::for_pair( 'attachment' );
		$read = $kind->canonical(
			array(
				'kind'   => 'attachment',
				'ref'    => (string) $id,
				'source' => \AB_MCP_Sync_Inventory::source( array( AB_MCP_IT_Sites::url( 'a' ), AB_MCP_IT_Sites::url( 'b' ) ) ),
			)
		);
		self::assertIsArray( $read );
		return $read;
	}

	/** The findings of the check before the first write of a run, by the staging ref of their object. */
	private static function findings( array $status ): array {
		$out = array();
		foreach ( $status['steps'] as $step ) {
			if ( 'check' === $step['op'] ) {
				foreach ( $step['result']['findings'] ?? array() as $finding ) {
					$out[ (string) ( $finding['staging_ref'] ?? '' ) ] = (string) $finding['message'];
				}
			}
		}
		return $out;
	}

	/** The logo, the same bytes on both sites, paired: the attachments and the paths of its list (from Pro's SyncMediaReplaceTest, U1 of Z8b branch 9). */
	private static function logo(): array {
		self::pair();
		$bytes = self::jpeg( 400, 300, array( 200, 80, 40 ) );
		$a     = self::upload_a( 'logo.jpg', 'image/jpeg', $bytes, array( 'post_title' => 'Logo' ) );
		$b     = self::upload_b( 'logo.jpg', 'image/jpeg', $bytes, array( 'post_title' => 'Logo' ) );
		self::assertSame( self::uploads_of( 'a' ), self::uploads_of( 'b' ), 'The same files on both sites.' );
		self::assertArrayHasKey( '2026/10/logo-150x150.jpg', self::uploads_of( 'a' ) );
		self::paired( self::staged() );
		return array( $a, $b );
	}

	/**
	 * A page of A whose content names every file now in its uploads by its
	 * name: since Z8b limit 9 an old size no row names goes into the backup
	 * of its step; a case that needs the old sizes where they are names them.
	 */
	private static function names_every_file_of_a(): void {
		self::assertIsInt( wp_insert_post( array( 'post_title' => 'Alle Dateien', 'post_status' => 'publish', 'post_type' => 'page', 'post_content' => implode( ' ', array_map( 'basename', array_keys( self::uploads_of( 'a' ) ) ) ) ) ) );
	}

	/** Other bytes at paths of the logo on staging (its meta as it was; from Pro's SyncMediaReplaceTest). */
	private static function bytes_b( array $paths ): void {
		$steps = array();
		foreach ( $paths as $n => $path ) {
			$steps[] = array(
				'op'    => 'put_file',
				'path'  => $path,
				'bytes' => base64_encode( self::jpeg( 400, 300, array( 40 + $n, 80, 200 ) ) ),
			);
		}
		self::b( $steps );
	}
}
