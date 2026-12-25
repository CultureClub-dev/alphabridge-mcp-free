<?php
/**
 * Z8 branch 9 (heikel/z8-inhalte) on two WordPress sites: the full kind
 * post, end to end through wp_site_push and wp_site_revert.
 * Site B is the staging site, in processes of its own; site A, this
 * process, the production site (as tests/integration/SyncRunTest.php).
 *
 * - Terms: their cases left with the kind term (branch 4 of the move); the
 *   helpers they shared with these stay in tests/integration/support/.
 * - The field rule of the post (decision 28): a protected key of a plugin
 *   equal on both sides stays untouched and no longer locks the post; one
 *   that differs locks it before anything is written, until a rule of the
 *   site (an auth filter) gives the right, then it goes over and back. A
 *   new post with a plain key goes; one whose right the new post refuses
 *   (map_meta_cap at the object, after it was made) stays as a rest.
 * - The slug: a new page whose slug a post in the trash holds is locked
 *   before anything is written (WordPress would rename the post in the
 *   trash).
 * - The builder lock (decision 31): a WPBakery page is locked in the
 *   report, a Kadence page goes over.
 * - No deletion (decisions 21, 22): no step and no step of the way back
 *   deletes or trashes a post, deletes a term or an option of the site.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Sites;
use AB_MCP_IT_Sync_Steps;
use AB_MCP_Protected_Store;
use AB_MCP_Sync_Anchor;
use AB_MCP_Sync_Backup;
use AB_MCP_Sync_Import;
use AB_MCP_Sync_Pairs;
use PHPUnit\Framework\TestCase;
use RuntimeException;

require_once __DIR__ . '/support/trait-sync-content-helpers.php';

final class SyncContentTest extends TestCase {

	// The date, the state, setUp and tearDown and the helpers of these cases
	// but on_a(), in a file of their own so that another class runs the cases
	// of the kind term with the same ones (tests/integration/support/).
	use SyncContentHelpers;

	/* ------------------------------------------------------------ helpers */

	/** A post of A, in this process. */
	private static function on_a( array $args ): int {
		$id = wp_insert_post( wp_slash( $args ), true );
		self::assertIsInt( $id, is_wp_error( $id ) ? $id->get_error_message() : '' );
		return $id;
	}

	/* ------------------------------------------------------------- terms */

	public function testAnObjectWithTheNameOfACredentialNeverLandsInAPackageOfObjects(): void {
		// B9 (decision 9) in the package of objects (the finding of the lead on
		// class-sync-export.php:437; branch 9). An option is named as a
		// credential as a whole: since branch 11 options go into a package of
		// objects, and one with the name of a credential is left out of it,
		// counted (credentials.names), its name and its value nowhere in it.
		// The kinds whose units can be (posts, terms) know B9 by their units:
		// a meta row whose key is the name of a credential is neither in the
		// form nor in the content of the line, and its value goes nowhere
		// into the package.
		self::pair();
		self::paired( self::staged() );
		$option = self::b(
			array(
				array( 'op' => 'update_option', 'name' => 'stripe_secret_key', 'value' => 'sk_live_51option' ),
				array(
					'op'          => 'export',
					'purpose'     => 'objects',
					'report_hash' => str_repeat( 'a', 64 ),
					'refs'        => array( array( 'kind' => 'option', 'ref' => 'stripe_secret_key' ) ),
					'as'          => 'package',
				),
			)
		)['package'];
		self::assertSame( 1, $option['credentials']['names'], (string) json_encode( $option['credentials'] ) );
		self::assertStringNotContainsString( 'sk_live_51option', (string) json_encode( $option ), 'No value of a credential in the package.' );
		self::assertStringNotContainsString( 'stripe_secret_key', (string) json_encode( $option ), 'Nor its name.' );
		self::clear_b();
		$post = self::on_b( self::page( 'pay', 'Pay here.', array( 'meta_input' => array( 'api_key' => 'sk_live_51postmeta', 'note' => 'x' ) ) ) );
		$term = self::term_b( 'Vault', 'category' );
		self::b( array( array( 'op' => 'add_term_meta', 'term' => $term, 'key' => 'api_key', 'value' => 'sk_live_51termmeta' ) ) );
		self::clear_b();
		$package = self::b(
			array(
				array(
					'op'          => 'export',
					'purpose'     => 'objects',
					'report_hash' => str_repeat( 'a', 64 ),
					'refs'        => array(
						array( 'kind' => 'post', 'ref' => (string) $post ),
						array( 'kind' => 'term', 'ref' => (string) $term ),
					),
					'as'          => 'package',
				),
			)
		)['package'];
		$taken = AB_MCP_Sync_Import::taken( self::import_package( $package, 'objects', str_repeat( 'a', 64 ) ), 'objects' );
		self::assertIsArray( $taken, is_wp_error( $taken ) ? $taken->get_error_message() : '' );
		self::assertCount( 2, $taken['lines'] );
		foreach ( $taken['lines'] as $line ) {
			self::assertSame( 'z8', $line['status'], 'With the status of the inventory, as the inventory gives it.' );
			self::assertArrayHasKey( 'hash', $line, 'Not held: the object goes, without its credential.' );
			self::assertNotContains( 'api_key', array_column( $line['content']['meta'], 0 ), $line['kind'] );
			self::assertNotContains( 'api_key', array_column( $line['form']['meta'], 0 ), $line['kind'] );
		}
		$all = json_encode( $taken );
		foreach ( array( 'sk_live_51option', 'sk_live_51postmeta', 'sk_live_51termmeta' ) as $secret ) {
			self::assertStringNotContainsString( $secret, (string) $all, 'No value of a credential in the package.' );
		}
	}

	/**
	 * Prüft, a package of objects with an option of a theme or plugin, a
	 * setting of the theme and the tagline: the value of the first two, which no
	 * takeover writes, is nowhere in it, nor in the packages of the inventory;
	 * both are in it with the hash of the inventory and none counts as gone; the
	 * tagline carries its value; the live site takes the package whole.
	 * Sonst: red at 2a3db685, the value goes along in form, of the option in
	 * content too.
	 */
	public function testTheValueOfALockedSettingIsNotInAPackageOfObjects(): void {
		self::pair();
		$word  = 'Zitronenfalter4711';
		$theme = (string) AB_MCP_IT_Sites::option_row( 'b', 'stylesheet' )['option_value'];
		self::b(
			array(
				array( 'op' => 'update_option', 'name' => 'zz_theme_settings', 'value' => array( 'farbe' => $word, 'rand' => 3 ) ),
				array( 'op' => 'theme_mod', 'name' => 'zz_farbe', 'value' => $word ),
				array( 'op' => 'update_option', 'name' => 'blogdescription', 'value' => 'Seit 1950' ),
			)
		);
		$wanted    = array( 'option|zz_theme_settings', 'theme_mod|' . $theme . '/zz_farbe', 'option|blogdescription' );
		$inventory = array();
		foreach ( self::staged() as $id ) {
			$inventory = array_merge( $inventory, AB_MCP_Sync_Import::taken( $id )['lines'] );
		}
		$name = static fn( array $line ): string => $line['kind'] . '|' . ( is_string( $line['ref'] ) ? $line['ref'] : '' );
		$had  = array_intersect_key( array_column( array_map( static fn( array $line ): array => array( $name( $line ), $line['hash'] ?? null ), $inventory ), 1, 0 ), array_flip( $wanted ) );
		self::assertCount( 3, array_filter( $had ), 'Each in the inventory, with its hash.' );
		self::assertStringNotContainsString( $word, (string) json_encode( $inventory, JSON_THROW_ON_ERROR ), 'Not in the inventory.' );

		self::clear_b();
		$package = self::b(
			array(
				array(
					'op'          => 'export',
					'purpose'     => 'objects',
					'report_hash' => str_repeat( 'a', 64 ),
					'refs'        => array_map( static fn( string $one ): array => array_combine( array( 'kind', 'ref' ), explode( '|', $one, 2 ) ), $wanted ),
					'as'          => 'package',
				),
			)
		)['package'];
		self::assertSame( array( 'count' => 0, 'objects' => array() ), $package['withheld'], 'None is gone.' );
		$taken = AB_MCP_Sync_Import::taken( self::import_package( $package, 'objects', str_repeat( 'a', 64 ) ), 'objects' );
		self::assertIsArray( $taken, is_wp_error( $taken ) ? $taken->get_error_message() : '' );
		self::assertSame( array( array(), 3 ), array( $taken['held'], count( $taken['lines'] ) ) );
		$lines = array_combine( array_map( $name, $taken['lines'] ), $taken['lines'] );
		self::assertStringNotContainsString( $word, (string) json_encode( $lines, JSON_THROW_ON_ERROR ), 'Not in the package of objects.' );
		self::assertSame( array( 'locked', 'locked', 'z8' ), array_map( static fn( string $one ): string => $lines[ $one ]['status'], $wanted ) );
		self::assertEquals( $had, array_map( static fn( array $line ): string => $line['hash'], $lines ), 'The hash of the inventory.' );
		self::assertSame( 'Seit 1950', $lines['option|blogdescription']['content']['row']['value'] );
	}

	/**
	 * Prüft, settings Astra and Kadence keep in options of their own, among
	 * them one with the name of a credential, one with a script, one with a
	 * credential in a field, and one whose name says nothing: no value of any
	 * is in the packages of the inventory, nor in a package of objects that
	 * asks for each of them and for the option itself. The one with the name
	 * of a credential is in none by its name either; the option itself is no
	 * object any more.
	 * Sonst: a key or a text of the copy leaves it in a package.
	 */
	public function testNoValueOfASettingInAnOptionOfAThemeIsInAPackage(): void {
		self::pair();
		$words = array( 'google_maps_api_key' => 'Zitronenfalter4711', 'zz-skript' => '<script>var a = "Admiral4712";</script>', 'zz-fach' => array( 'api_key' => 'Segelfalter4713', 'breite' => 'Kaisermantel4714' ), 'gmap_id' => 'Postillion4715', 'zz-farbe' => 'Perlmutt4716' );
		self::b(
			array(
				array( 'op' => 'update_option', 'name' => 'astra-settings', 'value' => $words ),
				array( 'op' => 'update_option', 'name' => 'astra-color-palettes', 'value' => array( 'palettes' => array( 'Trauermantel4717' ) ) ),
				array( 'op' => 'update_option', 'name' => 'kadence_global_palette', 'value' => '{"palette":[{"color":"Schachbrett4718"}]}' ),
			)
		);
		$none = static function ( $of, string $where ): void {
			$text = (string) json_encode( $of, JSON_THROW_ON_ERROR );
			foreach ( array( 'Zitronenfalter4711', 'Admiral4712', 'Segelfalter4713', 'Kaisermantel4714', 'Postillion4715', 'Perlmutt4716', 'Trauermantel4717', 'Schachbrett4718', 'google_maps_api_key' ) as $word ) {
				self::assertStringNotContainsString( $word, $text, $where );
			}
		};
		$lines = array();
		foreach ( self::staged() as $id ) {
			foreach ( AB_MCP_Sync_Import::taken( $id )['lines'] as $line ) {
				$lines[ $line['kind'] . '|' . ( is_string( $line['ref'] ?? null ) ? $line['ref'] : '' ) ] = $line;
			}
		}
		$none( $lines, 'The inventory.' );
		$hash = static fn( array $all ): array => array_map( static fn( array $line ): bool => isset( $line['hash'] ), array_filter( $all, static fn( string $key ): bool => 0 === strpos( $key, 'theme_mod|option:' ), ARRAY_FILTER_USE_KEY ) );
		$want = array( 'theme_mod|option:astra-settings/zz-skript' => false, 'theme_mod|option:astra-settings/zz-fach' => false, 'theme_mod|option:astra-settings/gmap_id' => true, 'theme_mod|option:astra-settings/zz-farbe' => true, 'theme_mod|option:astra-color-palettes' => true, 'theme_mod|option:kadence_global_palette' => true );
		self::assertEquals( $want, $hash( $lines ), 'What holds a script or a credential has no hash.' );

		self::clear_b();
		$refs    = array( array( 'kind' => 'option', 'ref' => 'astra-settings' ), array( 'kind' => 'theme_mod', 'ref' => 'option:astra-settings/google_maps_api_key' ), array( 'kind' => 'theme_mod', 'ref' => 'option:blogname/x' ) );
		$refs    = array_merge( $refs, array_map( static fn( string $one ): array => array_combine( array( 'kind', 'ref' ), explode( '|', $one, 2 ) ), array_keys( $want ) ) );
		$package = self::b( array( array( 'op' => 'export', 'purpose' => 'objects', 'report_hash' => str_repeat( 'a', 64 ), 'refs' => $refs, 'as' => 'package' ) ) )['package'];
		$taken   = AB_MCP_Sync_Import::taken( self::import_package( $package, 'objects', str_repeat( 'a', 64 ) ), 'objects' );
		self::assertIsArray( $taken, is_wp_error( $taken ) ? $taken->get_error_message() : '' );
		$none( $taken, 'The package of objects.' );
		self::assertEquals( $want, $hash( array_column( array_map( static fn( array $line ): array => array( $line['kind'] . '|' . $line['ref'], $line ), $taken['lines'] ), 1, 0 ) ) );
		self::assertSame( array( 'astra-settings', 'option:blogname/x' ), array_column( $package['withheld']['objects'], 'ref' ), 'No object.' );
	}

	/* ------------------------------------------------- the field rule */

	public function testATakeOverOfAPageDeletesNoRevisionOfItWhereTheSiteKeepsANumberOfThem(): void {
		// Branch 11 (the lead after Codex round 1, as A3 for the CSS): where
		// this site keeps a number of revisions (one here, as
		// WP_POST_REVISIONS = 1 would), wp_save_post_revision() deletes the
		// oldest as a post is saved. The page keeps every revision it has,
		// forward and on the way back (nothing is deleted in Z8).
		self::pair();
		$about_a = self::on_a( self::page( 'about', 'About us.' ) );
		wp_update_post( array( 'ID' => $about_a, 'post_content' => 'About us, once.' ) );
		wp_update_post( array( 'ID' => $about_a, 'post_content' => 'About us.' ) );
		self::on_b( self::page( 'about', 'About us.' ) );
		self::paired( self::staged() );
		$b_id = (int) self::entry( self::report( self::staged() )['all'], 'post:about' )['staging']['ref'];
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $b_id, 'post_content' => 'About us, new.' ) ) ) );
		$revisions = array_keys( wp_get_post_revisions( $about_a ) );
		sort( $revisions );
		self::assertGreaterThan( 1, count( $revisions ) );
		add_filter( 'wp_revisions_to_keep', static fn( $num, $post ) => 'page' === $post->post_type ? 1 : $num, 10, 2 );
		// And by the filter of the type, which the core asks after it (Codex
		// round 2 of branch 11, A7).
		add_filter( 'wp_page_revisions_to_keep', static fn() => 1 );
		$kept = static function () use ( $revisions ): array {
			global $wpdb;
			return array_map( 'intval', $wpdb->get_col( 'SELECT ID FROM ' . $wpdb->posts . ' WHERE ID IN (' . implode( ',', array_map( 'intval', $revisions ) ) . ') ORDER BY ID' ) );
		};
		$run    = self::begun( self::planned( array( 'post:about' ) )['args'] );
		$closed = self::finish( (int) $run['run_id'] );
		self::assertSame( 'closed_done', $closed['state'], json_encode( $closed ) );
		self::assertSame( 'About us, new.', get_post( $about_a )->post_content );
		self::assertSame( $revisions, $kept(), 'No revision of the page was deleted.' );
		$back = self::back( (int) $run['run_id'] );
		self::assertSame( 'closed_reverted', $back['state'], json_encode( $back ) );
		self::assertSame( $revisions, $kept(), 'Nor on the way back.' );
	}

	public function testAPluginKeyEqualOnBothSidesStaysUntouchedAndOneThatDiffersWaitsForARuleOfTheSite(): void {
		// Decision 28 (branch 9): a protected key of a plugin (_seo_title)
		// equal on both sides is no part of the step: the page goes over, the
		// row of the key untouched (before, any such key locked the page). A
		// value that differs where a rule of the site says no
		// (auth_post_meta__seo_title): the page is locked before anything is
		// written (*:meta_refused). Without that rule nobody decided
		// about the key, and it goes over and back with the right at the page
		// («klick-felder-ohne-regel»).
		self::pair();
		$about_a = self::on_a( self::page( 'about', 'About us.', array( 'meta_input' => array( '_seo_title' => 'About', 'note' => 'a' ) ) ) );
		self::on_b( self::page( 'about', 'About us.', array( 'meta_input' => array( '_seo_title' => 'About', 'note' => 'a' ) ) ) );
		self::paired( self::staged() );
		$b_id = (int) self::entry( self::report( self::staged() )['all'], 'post:about' )['staging']['ref'];
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $b_id, 'post_content' => 'About us, new.' ) ), array( 'op' => 'update_meta', 'post' => $b_id, 'key' => 'note', 'value' => 'b' ) ) );
		$seo_rows = AB_MCP_IT_Sites::rows( 'a', 'postmeta', array( 'post_id' => (string) $about_a, 'meta_key' => '_seo_title' ) );
		$run      = self::begun( self::planned( array( 'post:about' ) )['args'] );
		$closed   = self::finish( (int) $run['run_id'] );
		self::assertSame( 'closed_done', $closed['state'], json_encode( $closed ) );
		self::assertSame( array( 'row', 'meta:note' ), array_column( self::writes( self::run_status( (int) $run['run_id'] ) )[0]['parts']['parts'], 'part' ) );
		self::assertSame( array( 'b' ), self::meta_a( 'post', $about_a, 'note' ) );
		self::assertSame( $seo_rows, AB_MCP_IT_Sites::rows( 'a', 'postmeta', array( 'post_id' => (string) $about_a, 'meta_key' => '_seo_title' ) ), 'Untouched.' );
		// The plugin key changed on staging, a rule says no: locked before the first write.
		add_filter( 'auth_post_meta__seo_title', '__return_false' );
		self::b( array( array( 'op' => 'update_meta', 'post' => $b_id, 'key' => '_seo_title', 'value' => 'About, new' ) ) );
		$locked = self::begun( self::planned( array( 'post:about' ) )['args'] );
		$closed = self::finish( (int) $locked['run_id'] );
		self::assertSame( 'closed_aborted', $closed['state'], json_encode( $closed ) );
		self::assertStringContainsString( '*:meta_refused', self::check_message( self::run_status( (int) $locked['run_id'] ) ) );
		self::assertSame( array( 'About' ), self::meta_a( 'post', $about_a, '_seo_title' ), 'Nothing written.' );
		// Without the rule: the key goes over and back.
		remove_filter( 'auth_post_meta__seo_title', '__return_false' );
		$run    = self::begun( self::planned( array( 'post:about' ) )['args'] );
		$closed = self::finish( (int) $run['run_id'] );
		self::assertSame( 'closed_done', $closed['state'], json_encode( $closed ) );
		self::assertSame( array( 'About, new' ), self::meta_a( 'post', $about_a, '_seo_title' ) );
		$back = self::back( (int) $run['run_id'] );
		self::assertSame( 'closed_reverted', $back['state'], json_encode( $back ) );
		self::assertSame( array( 'About' ), self::meta_a( 'post', $about_a, '_seo_title' ) );
	}

	public function testAHookThatChangesAKeyEqualOnBothSidesWithTheRowDeviatesTheObjectAndTheWayBackLeavesIt(): void {
		// Codex round 1 on branch 9, A1: the note is equal on both sides, so
		// no part of the step (decision 28); a save_post hook of this site
		// changes it as the row is written. The request ends in the call of
		// the next part (the color), where it gets there. Before, only the
		// parts of the journal were compared around the row call: the row was
		// saved as the step's own, and the way back of the interrupted run
		// put the title back over an object another hand changed within the
		// step (decision A). Now the whole state read before and after the
		// row call is compared: the object deviates at the row, before the
		// next call, and the way back leaves everything.
		self::pair();
		$about_a = self::on_a( self::page( 'about', 'About us.', array( 'meta_input' => array( 'note' => 'same', 'color' => 'red' ) ) ) );
		self::on_b( self::page( 'about', 'About us.', array( 'meta_input' => array( 'note' => 'same', 'color' => 'red' ) ) ) );
		self::paired( self::staged() );
		$b_id = (int) self::entry( self::report( self::staged() )['all'], 'post:about' )['staging']['ref'];
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $b_id, 'post_title' => 'About us, new' ) ), array( 'op' => 'update_meta', 'post' => $b_id, 'key' => 'color', 'value' => 'blue' ) ) );
		$run    = self::begun( self::planned( array( 'post:about' ) )['args'] );
		$run_id = (int) $run['run_id'];
		$check  = self::gated( 'wp_site_push', array( 'action' => 'next', 'run_id' => $run_id ) );
		self::assertIsArray( $check, is_wp_error( $check ) ? $check->get_error_message() : '' );
		self::assertSame( 'done', $check['step']['state'], json_encode( $check ) );
		try {
			AB_MCP_IT_Sync_Steps::run(
				'a',
				array(
					array(
						'op'        => 'push',
						'args'      => array( 'action' => 'next', 'run_id' => $run_id ),
						'exit_at'   => 'updated_post_meta',
						'exit_key'  => 'color',
						'hook_meta' => array( 'post' => $about_a, 'key' => 'note', 'value' => 'hooked' ),
					),
				)
			);
		} catch ( RuntimeException $e ) {
			// The request ended in the call of the color (the build before).
			self::assertStringContainsString( 'gave no JSON', $e->getMessage() );
		}
		AB_MCP_Protected_Store::forget();
		wp_cache_flush();
		self::assertSame( array( 'hooked' ), self::meta_a( 'post', $about_a, 'note' ), 'The hook changed the note with the row.' );
		self::assertSame( 'About us, new', AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'ID' => (string) $about_a ) )[0]['post_title'] );
		if ( 'interrupted' !== self::run_status( $run_id )['state'] ) {
			self::finish( $run_id );
		}
		$back = self::back( $run_id );
		self::assertSame( 'About us, new', AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'ID' => (string) $about_a ) )[0]['post_title'], 'The way back leaves the row of the deviated object: ' . json_encode( $back ) );
		self::assertSame( array( 'hooked' ), self::meta_a( 'post', $about_a, 'note' ), 'The note stays as the hook set it.' );
		self::assertSame( array( 'red' ), self::meta_a( 'post', $about_a, 'color' ), 'The color was never written.' );
		$write = self::writes( self::run_status( $run_id ) )[0];
		self::assertSame( 'row', $write['parts']['object']['deviated']['part'], json_encode( $write ) );
		self::assertStringContainsString( 'changed the part meta:note besides it', $write['parts']['object']['deviated']['why'] );
	}

	public function testAPageBuilderKeyGoesBackOnlyWithTheRightToStoreUnfilteredHtml(): void {
		// GitHub Codex round 1 on free#138 (P2): a key of a page builder
		// (ab_mcp_builder_markup_meta_keys) is written forward only with
		// unfiltered_html (precheck()). The way back wrote it raw
		// (restore_meta()) with the post and meta rights alone, also where the
		// account had lost unfiltered_html since the run wrote
		// (DISALLOW_UNFILTERED_HTML). Now restore_right() asks it as forward:
		// without it the part is left with its value before and named; with
		// it the key goes back as before.
		$markup = static fn( $keys ) => array_merge( (array) $keys, array( 'hero_markup' ) );
		add_filter( 'ab_mcp_builder_markup_meta_keys', $markup );
		self::pair();
		$team_a  = self::on_a( self::page( 'team', 'Our team.', array( 'meta_input' => array( 'hero_markup' => 'grid one' ) ) ) );
		$about_a = self::on_a( self::page( 'about', 'About us.', array( 'meta_input' => array( 'hero_markup' => 'grid one' ) ) ) );
		self::on_b( self::page( 'team', 'Our team.', array( 'meta_input' => array( 'hero_markup' => 'grid one' ) ) ) );
		self::on_b( self::page( 'about', 'About us.', array( 'meta_input' => array( 'hero_markup' => 'grid one' ) ) ) );
		self::paired( self::staged() );
		$entries = self::report( self::staged() )['all'];
		foreach ( array( 'team', 'about' ) as $name ) {
			$b_id = (int) self::entry( $entries, 'post:' . $name )['staging']['ref'];
			self::b( array( array( 'op' => 'update_meta', 'post' => $b_id, 'key' => 'hero_markup', 'value' => 'grid two' ) ) );
		}
		// The ordinary way back, with the right: the key goes back.
		$run = self::begun( self::planned( array( 'post:team' ) )['args'] );
		self::assertSame( 'closed_done', self::finish( (int) $run['run_id'] )['state'] );
		self::assertSame( array( 'grid two' ), self::meta_a( 'post', $team_a, 'hero_markup' ) );
		$back = self::back( (int) $run['run_id'] );
		self::assertSame( 'closed_reverted', $back['state'], json_encode( $back ) );
		self::assertSame( array( 'grid one' ), self::meta_a( 'post', $team_a, 'hero_markup' ) );
		// The right taken away between the run and its way back.
		$run = self::begun( self::planned( array( 'post:about' ) )['args'] );
		self::assertSame( 'closed_done', self::finish( (int) $run['run_id'] )['state'] );
		self::assertSame( array( 'grid two' ), self::meta_a( 'post', $about_a, 'hero_markup' ) );
		$deny = static fn( $caps, $cap ) => 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps;
		add_filter( 'map_meta_cap', $deny, 10, 2 );
		$back = self::back( (int) $run['run_id'] );
		remove_filter( 'map_meta_cap', $deny, 10 );
		remove_filter( 'ab_mcp_builder_markup_meta_keys', $markup );
		self::assertSame( 'closed_findings', $back['state'], json_encode( $back ) );
		$parts = array();
		foreach ( $back['steps'] as $step ) {
			if ( 'revert' === $step['op'] ) {
				$parts = array_column( $step['result']['parts'], null, 'part' );
			}
		}
		self::assertSame( 'left', $parts['meta:hero_markup']['state'], json_encode( $parts ) );
		self::assertStringContainsString( 'write the page-builder meta key hero_markup of the post on this site (unfiltered_html)', $parts['meta:hero_markup']['note'] );
		self::assertSame( '"grid one"', $parts['meta:hero_markup']['value_before'] );
		self::assertSame( array( 'grid two' ), self::meta_a( 'post', $about_a, 'hero_markup' ), 'Nothing written without the right.' );
	}

	public function testANewPostWithAPlainKeyGoesAndOneWhoseRightTheNewPostRefusesStaysAsARest(): void {
		// Decision 28: a new post takes the keys whose right follows the right
		// at the post itself (branch 9: before, any meta locked a new post).
		// The right is asked at the post right before each call; where the
		// new post refuses it (a rule of the site, through map_meta_cap), the
		// call is not made, the object deviates and stays as a rest, its
		// pair residual (decision 28: a failure only after the object was
		// made).
		self::pair();
		self::paired( self::staged() );
		self::on_b( self::page( 'offer', 'An offer.', array( 'meta_input' => array( 'note' => 'x' ) ) ) );
		$run    = self::begun( self::planned( array( 'post:offer' ) )['args'] );
		$closed = self::finish( (int) $run['run_id'] );
		self::assertSame( 'closed_done', $closed['state'], json_encode( $closed ) );
		$offer = get_page_by_path( 'offer' );
		self::assertSame( array( 'x' ), self::meta_a( 'post', (int) $offer->ID, 'note' ) );
		// The right refused at the new post, taken away after the check asked
		// it there (at the draft, before its first field is written): only
		// the question right before the call finds that.
		self::on_b( self::page( 'deal', 'A deal.', array( 'meta_input' => array( 'note' => 'y' ) ) ) );
		$asked = 0;
		add_filter(
			'map_meta_cap',
			static function ( $caps, $cap, $user_id, $args ) use ( &$asked ) {
				if ( 'add_post_meta' !== $cap || 'note' !== ( $args[1] ?? null ) || (int) ( $args[0] ?? 0 ) < 1 ) {
					return $caps;
				}
				return ++$asked > 1 ? array( 'do_not_allow' ) : $caps;
			},
			10,
			4
		);
		$run    = self::begun( self::planned( array( 'post:deal' ) )['args'] );
		$closed = self::finish( (int) $run['run_id'] );
		self::assertSame( 'closed_findings', $closed['state'], json_encode( $closed ) );
		$step = self::writes( self::run_status( (int) $run['run_id'] ) )[0];
		self::assertSame( 'unclear', $step['state'], json_encode( $step ) );
		self::assertStringContainsString( 'add_post_meta refused', (string) json_encode( $step['parts'] ) );
		self::assertGreaterThan( 1, $asked, 'Asked at the check and again right before the call.' );
		$deal = get_page_by_path( 'deal' );
		self::assertIsObject( $deal, 'The page was made and stays.' );
		self::assertSame( array(), self::meta_a( 'post', (int) $deal->ID, 'note' ) );
		self::assertSame( (string) $deal->ID, $step['result']['rest']['live_ref'], 'Named as a rest.' );
		self::assertSame( 'residual', AB_MCP_Sync_Pairs::find_live( AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $deal->ID )['state'] );
	}

	/* ------------------------------------------------------- the slug */

	public function testANewPageWhoseSlugAPostInTheTrashHoldsIsLockedBeforeAnythingIsWritten(): void {
		// The slug (branch 9): wp_insert_post() would rename a post in the
		// trash with the slug (__trashed), a row of another post; the check
		// before the first write locks the new page instead
		// (post:slug_collision, with the post in the trash).
		self::pair();
		$trashed = self::on_a( self::page( 'promo', 'Old promo.', array( 'post_type' => 'post', 'post_status' => 'trash' ) ) );
		self::assertSame( 'promo', get_post_field( 'post_name', $trashed, 'raw' ) );
		self::paired( self::staged() );
		self::on_b( self::page( 'promo', 'The promo.' ) );
		$run    = self::begun( self::planned( array( 'post:promo' ) )['args'] );
		$closed = self::finish( (int) $run['run_id'] );
		self::assertSame( 'closed_aborted', $closed['state'], json_encode( $closed ) );
		$message = self::check_message( self::run_status( (int) $run['run_id'] ) );
		self::assertStringContainsString( 'post:slug_collision', $message );
		self::assertStringContainsString( sprintf( 'The post %d of this site lies in the trash', $trashed ), $message );
		self::assertSame( 'promo', AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'ID' => (string) $trashed ) )[0]['post_name'], 'The post in the trash keeps its slug.' );
		self::assertNull( get_page_by_path( 'promo' ), 'No page made.' );
	}

	/* ----------------------------------------------- the builder lock */

	public function testAWpBakeryPageIsLockedAndAKadencePageGoesOver(): void {
		// Decision 31: a page of a builder that is not released is locked in
		// the report (post:builder, Z8c) and no plan writes it; a page of a
		// released block library (Kadence) goes over.
		self::pair();
		self::paired( self::staged() );
		self::on_b( self::page( 'bakery', '[vc_row][vc_column]Hi[/vc_column][/vc_row]', array( 'meta_input' => array( '_wpb_vc_js_status' => 'true' ) ) ) );
		self::on_b( self::page( 'kadence', '<!-- wp:kadence/rowlayout {"uniqueID":"_a1"} --><div class="kb-row-layout-wrap">Hi</div><!-- /wp:kadence/rowlayout -->' ) );
		$planned = self::planned( array( 'post:kadence' ) );
		$bakery  = self::entry( $planned['report']['all'], 'post:bakery' );
		self::assertSame( 'locked', $bakery['action'], json_encode( $bakery ) );
		self::assertSame( 'post:builder', $bakery['locks'][0]['key'] );
		$refused = self::gated( 'wp_site_push', array_merge( $planned['args'], array( 'select' => array( (int) $bakery['n'] ) ) ) );
		self::assertInstanceOf( \WP_Error::class, $refused, 'A plan of the locked page writes nothing.' );
		$run    = self::begun( $planned['args'] );
		$closed = self::finish( (int) $run['run_id'] );
		self::assertSame( 'closed_done', $closed['state'], json_encode( $closed ) );
		$kadence = get_page_by_path( 'kadence' );
		self::assertIsObject( $kadence );
		self::assertStringContainsString( '<!-- wp:kadence/rowlayout', (string) get_post_field( 'post_content', $kadence->ID, 'raw' ) );
		self::assertNull( get_page_by_path( 'bakery' ) );
	}
}
