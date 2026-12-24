<?php
/**
 * «Put this state live» with the fields of Advanced Custom Fields, the free
 * edition («klick-acf»): on a real copy (PutLiveCopyTest) a person changes a
 * field and clicks once. ACF is the stand-in of fixtures/acf-meta-caps.php
 * on both sites, on the copy through a must-use plugin of its own.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Sites;
use AB_MCP_Sync_Pickup;
use AB_MCP_Sync_Start;
use AB_MCP_Transfer;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/trait-sync-media-helpers.php';
require_once __DIR__ . '/PutLiveTest.php';
require_once __DIR__ . '/PutLiveCopyTest.php';
require_once __DIR__ . '/fixtures/acf-meta-caps.php';

final class PutLiveAcfTest extends TestCase {

	use SyncMediaHelpers {
		setUp as private media_set_up;
		tearDown as private media_tear_down;
	}

	private const LIVE = 'Live. Your visitors see it now.';

	protected function setUp(): void {
		self::acf_off();
		self::copy( 'leave_copy' );
		$this->media_set_up();
		AB_MCP_Transfer::load();
		require_once AB_MCP_DIR . 'includes/sync/class-sync-start.php';
	}

	protected function tearDown(): void {
		\AB_MCP_Sync_Proposal::$limit = null;
		AB_MCP_Sync_Start::$clock     = null;
		AB_MCP_Sync_Pickup::$clock    = null;
		AB_MCP_Sync_Pickup::cancel();
		self::acf_off();
		foreach ( array( 'map_meta_cap', 'user_has_cap', 'auth_post_meta_text' ) as $hook ) {
			remove_all_filters( $hook );
		}
		kses_init();
		self::copy( 'leave_copy' );
		$this->media_tear_down();
	}

	/* ------------------------------------------------------------ helpers */

	/** A helper of PutLiveCopyTest, by its name. */
	private static function copy( string $helper, ...$args ) {
		return ( new \ReflectionMethod( PutLiveCopyTest::class, $helper ) )->invoke( null, ...$args );
	}

	/** The must-use plugin that is ACF on site B. */
	private static function mu(): string {
		return AB_MCP_IT_Sites::docroot( 'b' ) . '/wp-content/mu-plugins/ab-it-acf.php';
	}

	/** No ACF on either site: no field known, no right denied. */
	private static function acf_off(): void {
		unset( $GLOBALS['ab_it_acf'], $GLOBALS['ab_it_acf_right'], $GLOBALS['ab_it_acf_pro'] );
		remove_filter( 'map_meta_cap', 'acf_map_post_meta_caps' );
		class_exists( 'AB_MCP_Sync_Acf', false ) && \AB_MCP_Sync_Acf::forget();
		if ( is_file( self::mu() ) ) {
			unlink( self::mu() );
		}
	}

	/** ACF on the live site, with these fields (key => type, name, …). */
	private static function acf_a( array $fields ): void {
		\AB_MCP_Sync_Acf::forget();
		$GLOBALS['ab_it_acf'] = $fields;
		add_filter( 'map_meta_cap', 'acf_map_post_meta_caps', 10, 4 );
	}

	/** ACF on the copy, with these fields. */
	private static function acf_b( array $fields ): void {
		wp_mkdir_p( dirname( self::mu() ) );
		self::assertNotFalse( file_put_contents( self::mu(), "<?php\nrequire_once " . var_export( __DIR__ . '/fixtures/acf-meta-caps.php', true ) . ";\n\$GLOBALS['ab_it_acf'] = " . var_export( $fields, true ) . ";\nadd_filter( 'map_meta_cap', 'acf_map_post_meta_caps', 10, 4 );\n" ) );
	}

	/** The field group of the copy exported there and imported on the live site, as ACF does it: with its keys. */
	private static function brought( array $fields ): void {
		self::acf_a( $fields );
	}

	/** A field as ACF stores it at a post: its value and the reference beside it. */
	private static function field( string $name, $value ): array {
		return array( $name => $value, '_' . $name => 'field_' . $name );
	}

	/** Fields of a post of the copy set there, as ACF writes them. */
	private static function set_b( int $id, array $meta ): void {
		$steps = array();
		foreach ( $meta as $key => $value ) {
			$steps[] = array( 'op' => 'update_meta', 'post' => $id, 'key' => $key, 'value' => $value );
		}
		self::b( $steps );
	}

	/** A page of A with these fields: its id. */
	private static function page( string $name, array $meta, string $content = 'Wie am Anfang.' ): int {
		$id = self::copy( 'page_a', $name, $content );
		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, $key, wp_slash( $value ) );
		}
		return $id;
	}

	/** The copy made, with ACF and these fields there, and an image only the live site has, so that new numbers part. */
	private static function copied( array $acf ): void {
		self::copy( 'a_copy' );
		self::acf_b( $acf );
		self::image( 'a', 'nur-live.jpg', array( 9, 9, 9 ) );
	}

	/** The id of a public page of A by its name; 0 for none. */
	private static function found( string $name ): int {
		wp_cache_flush();
		$ids = get_posts( array( 'name' => $name, 'post_type' => 'page', 'post_status' => 'publish', 'fields' => 'ids' ) );
		return (int) ( $ids[0] ?? 0 );
	}

	/** Why the click left a post of the copy behind: its lock and the field it names, by its id there. */
	private static function refused(): array {
		$out = array();
		foreach ( self::copy( 'click' )['refused'] ?? array() as $key => $why ) {
			$out[ (int) substr( (string) $key, 5 ) ] = $why['lock'] . ' ' . ( $why['facts']['field'] ?? '' );
		}
		return $out;
	}

	/** A field of a post of A now, past every cache. */
	private static function field_a( int $id, string $name ): string {
		wp_cache_flush();
		return (string) get_post_meta( $id, $name, true );
	}

	/** The file of the image a field of a post of A names. */
	private static function image_a( int $id, string $name ): string {
		return basename( (string) get_attached_file( (int) self::field_a( $id, $name ) ) );
	}

	/** An image of one site: its id. */
	private static function image( string $site, string $name, array $rgb ): int {
		$bytes = self::jpeg( 60, 40, $rgb );
		return 'a' === $site ? self::upload_a( $name, 'image/jpeg', $bytes, array(), $name ) : self::upload_b( $name, 'image/jpeg', $bytes, array(), $name );
	}

	/* -------------------------------------------------------------- cases */

	/**
	 * Prüft, the whole way of a person: on the copy another, new image in an
	 * image field, a gallery with it and a mail address in a text field, one
	 * click. The live site has a new image of its own by then, with the same
	 * number. Live is the image of the copy, in the field and in the gallery,
	 * and the mail address of the live site; the reference of each field is
	 * as it was; «Undo» brings the old values back.
	 * Sonst: red at 988a5326, nothing of the page goes live: ACF denies every
	 * other tool its fields. Or the click shows the other image, whose number
	 * is that of the copy.
	 */
	public function testAnImageInAFieldOfAcfGoesLiveAsTheImageOfTheCopy(): void {
		$acf = array(
			'field_bild' => array( 'type' => 'image', 'name' => 'bild' ),
			'field_text' => array( 'type' => 'wysiwyg', 'name' => 'text' ),
		);
		self::acf_a( $acf );
		$old  = self::image( 'a', 'alt.jpg', array( 20, 20, 20 ) );
		$text = static fn( int $image, string $mail ): string => '<p>Schreiben Sie an <a href="mailto:' . $mail . '">' . $mail . '</a>.</p>' . "\n" . '[gallery ids="' . $image . '"]';
		$page = self::copy( 'page_a', 'team' );
		$was  = self::field( 'bild', (string) $old ) + self::field( 'text', $text( $old, 'info@127.0.0.1' ) );
		foreach ( $was as $key => $value ) {
			update_post_meta( $page, $key, wp_slash( $value ) );
		}
		self::copy( 'a_copy' );
		self::acf_b( $acf );
		$here  = self::image( 'a', 'hier.jpg', array( 20, 90, 200 ) );
		$there = self::image( 'b', 'dort.jpg', array( 200, 90, 20 ) );
		self::assertSame( $here, $there, 'The case: one number, two images.' );
		self::set_b( $page, array( 'bild' => (string) $there, 'text' => $text( $there, 'info@kopie.example' ) ) );

		$said = self::copy( 'first_click' );
		self::assertSame( 'dort.jpg', self::image_a( $page, 'bild' ), 'The image of the copy is live; the click said: ' . $said . ' ' . wp_json_encode( self::copy( 'click' ) ) );
		self::assertSame( $text( (int) self::field_a( $page, 'bild' ), 'info@127.0.0.1' ), self::field_a( $page, 'text' ) );
		self::assertSame( array( 'field_bild', 'field_text' ), array( self::field_a( $page, '_bild' ), self::field_a( $page, '_text' ) ) );
		self::assertSame( self::LIVE, $said );
		self::copy( 'undone' );
		self::assertSame( $was, array_combine( array_keys( $was ), array_map( static fn( string $key ): string => self::field_a( $page, $key ), array_keys( $was ) ) ), '«Undo» brings everything back.' );
	}

	/** One field of each type the takeover brings (key => type, name). */
	private static function every_type(): array {
		$out = array();
		foreach ( array( 'text', 'textarea', 'wysiwyg', 'image', 'file', 'post_object', 'select', 'checkbox', 'radio', 'button_group', 'number', 'range', 'email', 'url', 'link', 'oembed', 'true_false', 'date_picker', 'date_time_picker', 'time_picker', 'color_picker', 'google_map' ) as $type ) {
			$out[ 'field_' . $type ] = array( 'type' => $type, 'name' => $type );
		}
		return $out + array(
			'field_gruppe'      => array( 'type' => 'group', 'name' => 'gruppe' ),
			'field_gruppe_team' => array( 'type' => 'relationship', 'name' => 'team', 'parent' => 'field_gruppe' ),
		);
	}

	/**
	 * Prüft, a field of each type the takeover brings, changed at a page both
	 * sites have and set at a new one, with a new image, a new file and a new
	 * page only the copy has: both pages are live with every value, each
	 * number and address the one of the live site; a group and its empty field
	 * go along; «Undo» brings the old values back and lays the new pages into
	 * the trash.
	 * Sonst: a type stays behind or goes live with the number of the copy.
	 */
	public function testEveryTypeOfAFieldOfAcfTheTakeoverBringsGoesLive(): void {
		$acf = self::every_type();
		self::acf_a( $acf );
		$was = array();
		foreach ( $acf as $key => $field ) {
			$was[ 'gruppe_team' === substr( $key, 6 ) ? 'gruppe_team' : $field['name'] ]       = '';
			$was[ '_' . ( 'gruppe_team' === substr( $key, 6 ) ? 'gruppe_team' : $field['name'] ) ] = $key;
		}
		$old = self::page( 'alt', $was );
		self::copied( $acf );
		$image = self::image( 'b', 'dort.jpg', array( 200, 90, 20 ) );
		$goal  = self::on_b( self::args( 'page', 'ziel', 'Das Ziel.' ) );
		$site  = PutLiveCopyTest::COPY;
		$now   = static fn( int $image, int $page, string $site ): array => array(
			'text'             => 'Siehe ' . $site . '/?page_id=' . $page,
			'textarea'         => (string) wp_json_encode( array( 'link' => $site . '/a' ) ),
			'wysiwyg'          => '<img class="wp-image-' . $image . '" src="' . $site . '/a.jpg"> [gallery ids="' . $image . '"]',
			'image'            => (string) $image,
			'file'             => (string) $image,
			'post_object'      => (string) $page,
			'select'           => 'rot',
			'checkbox'         => array( 'rot', 'blau' ),
			'radio'            => 'ja',
			'button_group'     => 'links',
			'number'           => '9999.5',
			'range'            => '0',
			'email'            => 'info@' . wp_parse_url( $site, PHP_URL_HOST ),
			'url'              => $site . '/?page_id=' . $page,
			'link'             => array( 'title' => 'Mehr', 'url' => $site . '/?page_id=' . $page, 'target' => '' ),
			'oembed'           => 'https://example.org/video/12',
			'true_false'       => '1',
			'date_picker'      => '20261224',
			'date_time_picker' => '2026-12-24 18:00:00',
			'time_picker'      => '18:00:00',
			'color_picker'     => '#445566',
			'google_map'       => array( 'address' => 'Bern', 'lat' => 46.9, 'lng' => 7.4, 'zoom' => (int) $image ),
		);
		$there = $now( $image, $goal, $site );
		self::set_b( $old, $there );
		self::on_b( self::args( 'page', 'neu', 'Neu auf der Kopie.', array( 'meta_input' => $there + $was ) ) );

		$said = self::copy( 'first_click' );
		self::assertSame( self::LIVE, $said );
		self::assertSame( array(), self::refused() );
		$new = self::found( 'neu' );
		$to  = self::found( 'ziel' );
		self::assertGreaterThan( 0, $new * $to, 'The new pages are live.' );
		foreach ( array( $old, $new ) as $id ) {
			$shown = (int) get_post_meta( $id, 'image', true );
			self::assertSame( 'dort.jpg', self::image_a( $id, 'image' ) );
			self::assertNotSame( $image, $shown, 'The case: the numbers part.' );
			$want = $now( $shown, $to, AB_MCP_IT_Sites::url( 'a' ) );
			$want['google_map']['zoom'] = $image;
			foreach ( $want as $key => $value ) {
				self::assertSame( $value, get_post_meta( $id, $key, true ), $id . ' ' . $key );
			}
			foreach ( preg_grep( '/^_/', array_keys( $was ) ) as $key ) {
				self::assertSame( $was[ $key ], get_post_meta( $id, $key, true ) );
			}
		}
		self::copy( 'undone' );
		foreach ( $was as $key => $value ) {
			self::assertSame( $value, self::field_a( $old, $key ), 'undone ' . $key );
		}
		self::assertSame( array( 0, 0 ), array( self::found( 'neu' ), self::found( 'ziel' ) ) );
	}

	/** A category of one site by its slug: its id. */
	private static function term( string $site, string $slug, string $name ): int {
		if ( 'a' === $site ) {
			return (int) wp_insert_term( $name, 'category', array( 'slug' => $slug ) )['term_id'];
		}
		return (int) self::b( array( array( 'op' => 'insert_term', 'name' => $name, 'taxonomy' => 'category', 'args' => array( 'slug' => $slug ), 'as' => 'term' ) ) )['term'];
	}

	/** The slug of the category a field of a post of A names. */
	private static function term_a( int $id, string $name ): string {
		$term = get_term( (int) self::field_a( $id, $name ), 'category' );
		return $term instanceof \WP_Term ? $term->slug : '';
	}

	/** The slugs of the categories a post of A is in. */
	private static function terms_a( int $id ): array {
		wp_cache_flush();
		return wp_get_object_terms( $id, 'category', array( 'fields' => 'slugs' ) );
	}

	/** A group with an image and a password, in it a group with one field of each kind that names something or holds a text. */
	private const GROUPS = array(
		'field_box'    => array( 'type' => 'group', 'name' => 'box' ),
		'field_foto'   => array( 'type' => 'image', 'name' => 'foto', 'parent' => 'field_box', 'label' => 'Foto' ),
		'field_geheim' => array( 'type' => 'password', 'name' => 'geheim', 'parent' => 'field_box' ),
		'field_innen'  => array( 'type' => 'group', 'name' => 'innen', 'parent' => 'field_box' ),
		'field_bild'   => array( 'type' => 'image', 'name' => 'bild', 'parent' => 'field_innen' ),
		'field_verw'   => array( 'type' => 'post_object', 'name' => 'verw', 'parent' => 'field_innen' ),
		'field_text'   => array( 'type' => 'wysiwyg', 'name' => 'text', 'parent' => 'field_innen' ),
		'field_wahl'   => array( 'type' => 'select', 'name' => 'wahl', 'parent' => 'field_innen' ),
		'field_rubrik' => array( 'type' => 'taxonomy', 'name' => 'rubrik', 'taxonomy' => 'category', 'field_type' => 'select', 'parent' => 'field_innen' ),
		'field_reihe'  => array( 'type' => 'repeater', 'name' => 'reihe', 'parent' => 'field_innen' ),
		'field_zelle'  => array( 'type' => 'image', 'name' => 'zelle', 'parent' => 'field_reihe' ),
	);

	/** The rows of GROUPS as ACF stores them: the names of the groups before the name of a field. */
	private static function in_groups( array $values ): array {
		$out = array( 'box' => '', '_box' => 'field_box', 'box_innen' => '', '_box_innen' => 'field_innen' );
		foreach ( $values as $name => $value ) {
			$out[ $name ]       = $value;
			$out[ '_' . $name ] = 'field_' . preg_replace( '/^box_(innen_)?/', '', $name );
		}
		return $out;
	}

	/**
	 * Prüft, a field in a group, and in a group in a group, goes live as the
	 * same field outside of one: at a page both sites have and at a new one,
	 * with a new image, a new page and a category of the copy whose numbers
	 * are others there. Each number is the one of the live site; «Undo» brings
	 * the old values back. A password in a group stays with its page, also
	 * beside a changed image; unchanged beside a changed text it holds nothing.
	 * Sonst: red at eb99549b, every page with a changed field in a group stays
	 * on the copy; or an image goes live with the number of the copy.
	 */
	public function testAFieldInAGroupOfAcfGoesLiveAsOutsideOfOne(): void {
		self::acf_a( self::GROUPS );
		$first = (string) self::image( 'a', 'alt.jpg', array( 20, 20, 20 ) );
		$goal  = (string) self::page( 'altziel', array() );
		$old   = (string) self::term( 'a', 'alt', 'Alt' );
		$was   = self::in_groups( array( 'box_foto' => $first, 'box_innen_bild' => $first, 'box_innen_verw' => $goal, 'box_innen_text' => 'Alt', 'box_innen_wahl' => 'rot', 'box_innen_rubrik' => $old ) );
		$pass  = self::in_groups( array( 'box_foto' => $first, 'box_geheim' => 'offen' ) );
		$page  = self::page( 'team', $was );
		$held  = self::page( 'geheim', $pass );
		$still = self::page( 'still', $pass );
		self::copied( self::GROUPS );
		self::term( 'a', 'nur-live', 'Nur live' );
		self::term( 'a', 'rezepte', 'Rezepte' );
		$term  = self::term( 'b', 'rezepte', 'Rezepte' );
		$image = self::image( 'b', 'dort.jpg', array( 200, 90, 20 ) );
		$to    = self::on_b( self::args( 'page', 'ziel', 'Das Ziel.' ) );
		$there = self::in_groups( array( 'box_foto' => (string) $image, 'box_innen_bild' => (string) $image, 'box_innen_verw' => (string) $to, 'box_innen_text' => '[gallery ids="' . $image . '"]', 'box_innen_wahl' => 'blau', 'box_innen_rubrik' => (string) $term ) );
		self::set_b( $page, $there );
		self::set_b( $held, array( 'box_foto' => (string) $image, 'box_geheim' => 'neu' ) );
		self::copy( 'edited', array( $still => 'Neu.' ) );
		self::on_b( self::args( 'page', 'neu', 'Neu.', array( 'meta_input' => $there ) ) );

		$said = self::copy( 'first_click' );
		self::assertSame( self::LIVE, $said, (string) wp_json_encode( self::copy( 'click' ) ) );
		self::assertSame( array( $held => '*:meta_refused box_geheim' ), self::refused() );
		foreach ( array( $page, self::found( 'neu' ) ) as $id ) {
			$shown = self::field_a( $id, 'box_innen_bild' );
			self::assertNotSame( (string) $image, $shown, 'The case: the numbers part.' );
			self::assertSame( array( 'dort.jpg', 'dort.jpg', (string) self::found( 'ziel' ), '[gallery ids="' . $shown . '"]', 'blau', 'rezepte' ), array( self::image_a( $id, 'box_foto' ), self::image_a( $id, 'box_innen_bild' ), self::field_a( $id, 'box_innen_verw' ), self::field_a( $id, 'box_innen_text' ), self::field_a( $id, 'box_innen_wahl' ), self::term_a( $id, 'box_innen_rubrik' ) ), 'Post ' . $id );
			self::assertNotSame( (string) $term, self::field_a( $id, 'box_innen_rubrik' ), 'The case: the category has another number.' );
			foreach ( preg_grep( '/^_/', array_keys( $was ) ) as $key ) {
				self::assertSame( $was[ $key ], self::field_a( $id, $key ) );
			}
		}
		self::assertSame( array( $first, 'offen', 'Neu.' ), array( self::field_a( $held, 'box_foto' ), self::field_a( $held, 'box_geheim' ), self::copy( 'text_a', $still ) ) );
		self::copy( 'undone' );
		foreach ( $was as $key => $value ) {
			self::assertSame( $value, self::field_a( $page, $key ), 'undone ' . $key );
		}
		self::assertSame( 0, self::found( 'neu' ) );
	}

	/**
	 * Prüft, what holds a page at a field in a group: a row of a repeater in
	 * one; an image that is gone on the copy, by the label of the field; a
	 * field an older AlphaBridge on the other site still reads as one the
	 * takeover does not bring. The page stays as it was there.
	 * Sonst: a number the takeover cannot place goes live.
	 */
	public function testAFieldInAGroupHoldsItsPageWhereItsNumberIsNotKnown(): void {
		self::acf_a( self::GROUPS );
		$rows = array( 'box_innen_reihe' => '1', '_box_innen_reihe' => 'field_reihe', 'box_innen_reihe_0_zelle' => '7', '_box_innen_reihe_0_zelle' => 'field_zelle' );
		$ids  = array( 'reihe' => self::page( 'reihe', self::in_groups( array() ) + $rows ), 'weg' => self::page( 'weg', self::in_groups( array( 'box_foto' => '' ) ) ) );
		self::copied( self::GROUPS );
		self::set_b( $ids['reihe'], array( 'box_innen_reihe_0_zelle' => '8' ) );
		self::set_b( $ids['weg'], array( 'box_foto' => '99999' ) );
		self::copy( 'first_click' );
		self::assertSame( array( $ids['reihe'] => '*:meta_refused box_innen_reihe_0_zelle', $ids['weg'] => 'post:field_unmapped box_foto' ), self::refused() );
		self::assertSame( 'Foto', self::copy( 'click' )['refused'][ 'post|' . $ids['weg'] ]['facts']['label'] ?? null );
		self::assertSame( array( '7', '' ), array( self::field_a( $ids['reihe'], 'box_innen_reihe_0_zelle' ), self::field_a( $ids['weg'], 'box_foto' ) ) );
		// The mark an AlphaBridge before this one gave the same field.
		$form = array( 'meta' => array( array( '_box_foto', array( '~acf' => array( 'field_foto', 'other' ) ) ) ) );
		self::assertSame( array( 'box_foto', true ), \AB_MCP_Sync_Acf::apart( $form, \AB_MCP_Sync_Acf::fields( array( array( 'key' => '_box_foto', 'value' => 'field_foto' ) ), 'page' ) ) );
	}

	/**
	 * Prüft, a field that names one category, with «Save Terms», which puts
	 * the post in that category as well: at a post both sites have and at a
	 * new one the field and the category of the post are the same one after
	 * the click, by its number of the live site, and the old one of both after
	 * «Undo». A category only the copy has holds its post, and so does the
	 * number of a tag, which is no category there.
	 * Sonst: red at eb99549b, every such post stays; or a field names another
	 * category than the post is in.
	 */
	public function testAFieldOfAcfThatNamesACategoryAgreesWithTheCategoryOfItsPost(): void {
		$acf = array( 'field_rubrik' => array( 'type' => 'taxonomy', 'name' => 'rubrik', 'taxonomy' => 'category', 'field_type' => 'radio', 'save_terms' => 1 ) );
		self::acf_a( $acf );
		$old = self::term( 'a', 'alt', 'Alt' );
		$ids = array();
		foreach ( array( 'eins', 'zwei', 'drei' ) as $name ) {
			$ids[ $name ] = (int) wp_insert_post( self::args( 'post', $name, 'Alt.', array( 'post_category' => array( $old ), 'meta_input' => self::field( 'rubrik', (string) $old ) ) ) );
		}
		self::copied( $acf );
		self::term( 'a', 'nur-live', 'Nur live' );
		self::term( 'a', 'rezepte', 'Rezepte' );
		$term = self::term( 'b', 'rezepte', 'Rezepte' );
		$new  = self::term( 'b', 'frisch', 'Frisch' );
		$tag  = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'Marke', 'taxonomy' => 'post_tag', 'as' => 'term' ) ) )['term'];
		foreach ( array( 'eins' => $term, 'zwei' => $new, 'drei' => $tag ) as $name => $id ) {
			self::set_b( $ids[ $name ], array( 'rubrik' => (string) $id ) );
			if ( 'drei' !== $name ) {
				self::b( array( array( 'op' => 'set_terms', 'post' => $ids[ $name ], 'terms' => array( $id ), 'taxonomy' => 'category' ) ) );
			}
		}
		self::on_b( self::args( 'post', 'neu', 'Neu.', array( 'post_category' => array( $term ), 'meta_input' => self::field( 'rubrik', (string) $term ) ) ) );

		$said = self::copy( 'first_click' );
		self::assertSame( self::LIVE, $said, (string) wp_json_encode( self::copy( 'click' ) ) );
		$neu = (int) ( get_posts( array( 'name' => 'neu', 'post_type' => 'post', 'post_status' => 'publish', 'fields' => 'ids' ) )[0] ?? 0 );
		foreach ( array( $ids['eins'], $neu ) as $id ) {
			self::assertSame( array( 'rezepte', array( 'rezepte' ) ), array( self::term_a( $id, 'rubrik' ), self::terms_a( $id ) ), 'Post ' . $id );
			self::assertNotSame( (string) $term, self::field_a( $id, 'rubrik' ), 'The case: another number.' );
		}
		foreach ( array( 'zwei', 'drei' ) as $name ) {
			self::assertSame( array( 'alt', array( 'alt' ) ), array( self::term_a( $ids[ $name ], 'rubrik' ), self::terms_a( $ids[ $name ] ) ), $name );
		}
		self::assertSame( array( $ids['drei'] => 'post:field_unmapped rubrik' ), self::refused() );
		self::assertSame( array( 'post “Zwei”' ), self::copy( 'stayed' )['This needs category “frisch”, which the click does not put live. If it is not on the live site yet, create it there yourself. Then click Put this state live again.'] ?? null );
		self::copy( 'undone' );
		self::assertSame( array( 'alt', array( 'alt' ) ), array( self::term_a( $ids['eins'], 'rubrik' ), self::terms_a( $ids['eins'] ) ) );
		self::assertSame( 'trash', get_post_status( $neu ) );
	}

	/** The names of the posts a list in a field of a post of A names, in its order. */
	private static function names_a( int $id, string $name ): array {
		wp_cache_flush();
		return array_map( static fn( $one ): string => is_numeric( $one ) ? (string) get_post_field( 'post_name', (int) $one ) : (string) $one, (array) get_post_meta( $id, $name, true ) );
	}

	/**
	 * Prüft, «Related posts» of a page, the whole way of a person: three
	 * pages in the field, one of them new on the copy, whose number is by then
	 * another page of the live site. One click: the new page is live, and the
	 * field names the three, in the order of the copy and as texts, as ACF
	 * stores them; also at a page that is new itself. «Undo» brings the old
	 * list back and takes the new pages away.
	 * Sonst: red at 44d3c6d1, the page stays on the copy; or the live site
	 * shows a page there nobody chose.
	 */
	public function testRelatedPostsOfAcfGoLiveWithTheNewPageOfTheCopyAmongThem(): void {
		$acf = array(
			'field_team' => array( 'type' => 'relationship', 'name' => 'team' ),
			'field_mehr' => array( 'type' => 'post_object', 'name' => 'mehr', 'multiple' => 1 ),
		);
		self::acf_a( $acf );
		$one  = self::page( 'eins', array() );
		$two  = self::page( 'zwei', array() );
		$was  = self::field( 'team', array( (string) $one ) ) + self::field( 'mehr', '' );
		$page = self::page( 'team', $was );
		self::copied( $acf );
		$here  = self::page( 'fremd', array() );
		$three = self::on_b( self::args( 'page', 'drei', 'Neu auf der Kopie.', array( 'import_id' => $here ) ) );
		self::assertSame( $here, $three, 'The case: one number, two pages.' );
		$list = array( (string) $two, (string) $three, (string) $one );
		self::set_b( $page, self::field( 'team', $list ) + self::field( 'mehr', array( (string) $three, (string) $two ) ) );
		self::on_b( self::args( 'page', 'neu', 'Neu.', array( 'meta_input' => self::field( 'team', $list ) ) ) );

		$said = self::copy( 'first_click' );
		self::assertSame( self::LIVE, $said, (string) wp_json_encode( self::copy( 'click' ) ) );
		self::assertSame( array(), self::refused() );
		foreach ( array( $page, self::found( 'neu' ) ) as $id ) {
			self::assertSame( array( 'zwei', 'drei', 'eins' ), self::names_a( $id, 'team' ), 'Post ' . $id );
			self::assertSame( array( (string) $two, (string) self::found( 'drei' ), (string) $one ), get_post_meta( $id, 'team', true ) );
			self::assertSame( 'field_team', self::field_a( $id, '_team' ) );
		}
		self::assertSame( array( 'drei', 'zwei' ), self::names_a( $page, 'mehr' ) );
		self::assertSame( 'fremd', get_post_field( 'post_name', $here ) );
		self::copy( 'undone' );
		wp_cache_flush();
		self::assertSame( array( array( (string) $one ), '' ), array( get_post_meta( $page, 'team', true ), get_post_meta( $page, 'mehr', true ) ) );
		self::assertSame( array( 0, 0 ), array( self::found( 'neu' ), self::found( 'drei' ) ) );
	}

	/**
	 * Prüft, a list goes live whole or not at all: with one page that stays on
	 * the copy itself, with one the copy deleted, with one in the trash of the
	 * live site, or with a word instead of a number, its page stays as it is
	 * there. The same deleted page in a list nobody changed, also where the
	 * live site has another page under its number, holds nothing beside a
	 * changed text. And the writer itself, asked past the plan, refuses a list
	 * with one page that has no counterpart, or one in the trash.
	 * Sonst: a shorter list goes live, or one with a page nobody chose; or a
	 * list nobody touched keeps a page on the copy.
	 */
	public function testAListOfAcfGoesLiveWholeOrNotAtAll(): void {
		$acf = array( 'field_team' => array( 'type' => 'relationship', 'name' => 'team' ) );
		self::acf_a( $acf );
		$one  = (string) self::page( 'eins', array() );
		$gone = (string) self::page( 'weg', array() );
		$bin  = (string) self::page( 'tonne', array() );
		$ids  = array();
		foreach ( array( 'bleibt' => array( $one ), 'geloescht' => array( $one ), 'korb' => array( $one ), 'wort' => array( $one ), 'still' => array( $one, $gone ), 'still-fremd' => array( $one, '9100' ) ) as $name => $list ) {
			$ids[ $name ] = self::page( $name, self::field( 'team', $list ) );
		}
		self::copied( $acf );
		self::b( array( array( 'op' => 'delete_post', 'post' => (int) $gone ) ) );
		self::assertSame( 9100, wp_insert_post( self::args( 'page', 'fremd', 'Nur live.', array( 'import_id' => 9100 ) ) ) );
		$shut = self::on_b( self::args( 'page', 'zu', 'Neu.', array( 'post_password' => 'geheim' ) ) );
		self::set_b( $ids['bleibt'], array( 'team' => array( $one, (string) $shut ) ) );
		self::set_b( $ids['geloescht'], array( 'team' => array( $gone, $one ) ) );
		self::set_b( $ids['wort'], array( 'team' => array( $one, '7 Seiten' ) ) );
		self::set_b( $ids['korb'], array( 'team' => array( $bin, $one ) ) );
		wp_trash_post( (int) $bin );
		self::copy( 'edited', array( $ids['still'] => 'Neu.', $ids['still-fremd'] => 'Neu.' ) );

		$said = self::copy( 'first_click' );
		self::assertSame( self::LIVE, $said, (string) wp_json_encode( self::copy( 'click' ) ) );
		self::assertSame( array( $ids['geloescht'] => 'post:field_unmapped team', $ids['wort'] => '*:reference_spelling ' ), self::refused() );
		$stays = (string) wp_json_encode( self::copy( 'stayed' ), JSON_UNESCAPED_UNICODE );
		self::assertStringContainsString( 'page “Bleibt”', $stays );
		self::assertStringContainsString( 'page “Korb”', $stays );
		foreach ( array( 'bleibt', 'geloescht', 'korb', 'wort' ) as $name ) {
			self::assertSame( array( $one ), get_post_meta( $ids[ $name ], 'team', true ), $name );
		}
		self::assertSame( array( 'Neu.', 'Neu.' ), array( self::copy( 'text_a', $ids['still'] ), self::copy( 'text_a', $ids['still-fremd'] ) ) );
		self::assertSame( array( array( $one, $gone ), array( $one, '9100' ) ), array( get_post_meta( $ids['still'], 'team', true ), get_post_meta( $ids['still-fremd'], 'team', true ) ) );

		$two  = (string) self::page( 'zwei', array() );
		$line = \AB_MCP_Sync_Db_Kinds::for_pair( 'post' )->export( array( array( 'ref' => self::page( 'liste', self::field( 'team', array( $two, $one ) ) ), 'source' => \AB_MCP_Sync_Inventory::source( array( home_url(), PutLiveCopyTest::COPY ) ) ) ) )[0];
		$to   = static fn( array $map ) => \AB_MCP_Staging_Gate::as_person( static fn() => \AB_MCP_Sync_Post_Writer::target_of( $line, array( 'op' => 'create' ), array( 'map' => array( 'post' => $map ), 'addresses' => array(), 'now' => time() ) ) );
		self::assertSame( array( array( $one, $two ) ), $to( array( (int) $two => (int) $one, (int) $one => (int) $two ) )['meta']['team'] );
		self::assertWPErrorLock( 'post:field_unmapped', $to( array( (int) $one => (int) $one ) ) );
		self::assertWPErrorLock( 'post:field_unmapped', $to( array( (int) $one => (int) $one, (int) $two => (int) $bin ) ) );
	}

	/**
	 * Prüft, fields that keep each other (bidirectional), where ACF writes the
	 * other page as well: a page both sites have and a new one name each other
	 * on the live site after one click, by their numbers there, and the old
	 * values are back after «Undo». Where the other page stays on the copy for
	 * a reason of its own, the one that goes names it, and it stays as it was.
	 * Sonst: red at a90e2d39, every such page stays; or one names a page the
	 * copy has under that number.
	 */
	public function testFieldsOfAcfThatKeepEachOtherGoLiveOnBothPages(): void {
		$acf = array( 'field_paar' => array( 'type' => 'relationship', 'name' => 'paar', 'bidirectional' => 1, 'bidirectional_target' => array( 'field_paar' ) ) );
		self::acf_a( $acf );
		$ids = array();
		foreach ( array( 'anna', 'berta', 'dora' ) as $name ) {
			$ids[ $name ] = self::page( $name, self::field( 'paar', '' ) );
		}
		self::copied( $acf );
		$ids['clara'] = self::on_b( self::args( 'page', 'clara', 'Neu.' ) );
		foreach ( array( 'anna' => 'clara', 'clara' => 'anna', 'berta' => 'dora', 'dora' => 'berta' ) as $name => $other ) {
			self::set_b( $ids[ $name ], self::field( 'paar', array( (string) $ids[ $other ] ) ) );
		}
		self::copy( 'edited', array( $ids['dora'] => 'Neu. <script>alert(1)</script>' ) );

		$said = self::copy( 'first_click' );
		self::assertSame( self::LIVE, $said, (string) wp_json_encode( self::copy( 'click' ) ) );
		$new = self::found( 'clara' );
		self::assertNotSame( $ids['clara'], $new, 'The case: the numbers part.' );
		self::assertSame( array( array( 'clara' ), array( 'anna' ), array( 'dora' ), array( '' ) ), array( self::names_a( $ids['anna'], 'paar' ), self::names_a( $new, 'paar' ), self::names_a( $ids['berta'], 'paar' ), self::names_a( $ids['dora'], 'paar' ) ) );
		self::copy( 'undone' );
		self::assertSame( array( '', '', 0 ), array( self::field_a( $ids['anna'], 'paar' ), self::field_a( $ids['berta'], 'paar' ), self::found( 'clara' ) ) );
	}

	/**
	 * Prüft, the other fields that name something in a list or beside other
	 * texts: several categories, stored as numbers and as texts, a link to a
	 * page by its number or by an address, several of both, and an icon from
	 * the media library, of the set of WordPress and by its address. At a page
	 * both sites have and at a new one, with a new image, page and category
	 * number of the copy, each names the same thing on the live site, in the
	 * type and order it had; «Undo» brings the old values back. A category
	 * only the copy has, beside one both have, holds its page and is named to
	 * the person; so does an icon whose image is gone.
	 * Sonst: red at a90e2d39, each such page stays; or an address or a number
	 * of the copy goes live, or a list without its new category.
	 */
	public function testCategoriesPageLinksAndIconsOfAcfGoLiveAsWhatTheyName(): void {
		$acf = array(
			'field_themen'  => array( 'type' => 'taxonomy', 'name' => 'themen', 'taxonomy' => 'category', 'field_type' => 'checkbox' ),
			'field_seite'   => array( 'type' => 'page_link', 'name' => 'seite' ),
			'field_adresse' => array( 'type' => 'page_link', 'name' => 'adresse' ),
			'field_seiten'  => array( 'type' => 'page_link', 'name' => 'seiten', 'multiple' => 1 ),
			'field_symbol'  => array( 'type' => 'icon_picker', 'name' => 'symbol' ),
			'field_zeichen' => array( 'type' => 'icon_picker', 'name' => 'zeichen' ),
			'field_datei'   => array( 'type' => 'icon_picker', 'name' => 'datei' ),
		);
		self::acf_a( $acf );
		$old  = self::term( 'a', 'alt', 'Alt' );
		$was  = array();
		foreach ( $acf as $field ) {
			$was += self::field( $field['name'], '' );
		}
		$was  = array( 'themen' => array( $old ) ) + $was;
		$page = self::page( 'team', $was );
		$held = array( 'thema' => self::page( 'thema', $was ), 'symbol' => self::page( 'symbol', $was ) );
		self::copied( $acf );
		self::term( 'a', 'nur-live', 'Nur live' );
		self::term( 'a', 'rezepte', 'Rezepte' );
		$term  = self::term( 'b', 'rezepte', 'Rezepte' );
		$fresh = self::term( 'b', 'frisch', 'Frisch' );
		$image = self::image( 'b', 'dort.jpg', array( 200, 90, 20 ) );
		$goal  = self::on_b( self::args( 'page', 'ziel', 'Das Ziel.' ) );
		$now   = static fn( int $term, int $goal, int $image, string $site ): array => array(
			'themen'  => array( (string) $term, $old ),
			'seite'   => (string) $goal,
			'adresse' => $site . '/?page_id=' . $goal,
			'seiten'  => array( $site . '/?page_id=' . $goal, (string) $goal, 'https://example.org/archiv/' ),
			'symbol'  => array( 'type' => 'media_library', 'value' => (string) $image ),
			'zeichen' => array( 'type' => 'dashicons', 'value' => 'dashicons-admin-home' ),
			'datei'   => array( 'type' => 'url', 'value' => $site . '/zeichen.png' ),
		);
		$there = $now( $term, $goal, $image, PutLiveCopyTest::COPY );
		self::set_b( $page, $there );
		self::on_b( self::args( 'page', 'neu', 'Neu.', array( 'meta_input' => $there + $was ) ) );
		self::set_b( $held['thema'], array( 'themen' => array( $old, $fresh ) ) );
		self::set_b( $held['symbol'], array( 'symbol' => array( 'type' => 'media_library', 'value' => '99999' ) ) );

		$said = self::copy( 'first_click' );
		self::assertSame( self::LIVE, $said, (string) wp_json_encode( self::copy( 'click' ) ) );
		self::assertSame( array( $held['symbol'] => 'post:field_unmapped symbol' ), self::refused() );
		foreach ( array( $page, self::found( 'neu' ) ) as $id ) {
			$shown = get_post_meta( $id, 'symbol', true );
			self::assertSame( 'dort.jpg', basename( (string) get_attached_file( (int) $shown['value'] ) ) );
			$want = $now( (int) get_term_by( 'slug', 'rezepte', 'category' )->term_id, self::found( 'ziel' ), (int) $shown['value'], AB_MCP_IT_Sites::url( 'a' ) );
			self::assertNotSame( array( $there['themen'], $there['seite'], $there['symbol'] ), array( $want['themen'], $want['seite'], $want['symbol'] ), 'The case: the numbers part.' );
			foreach ( $want as $key => $value ) {
				self::assertSame( $value, get_post_meta( $id, $key, true ), $id . ' ' . $key );
			}
		}
		self::assertSame( array( 'page “Thema”' ), self::copy( 'stayed' )['This needs category “frisch”, which the click does not put live. If it is not on the live site yet, create it there yourself. Then click Put this state live again.'] ?? null );
		self::assertSame( array( array( $old ), '' ), array( get_post_meta( $held['thema'], 'themen', true ), self::field_a( $held['symbol'], 'symbol' ) ) );
		self::copy( 'undone' );
		wp_cache_flush();
		foreach ( $was as $key => $value ) {
			self::assertSame( $value, get_post_meta( $page, $key, true ), 'undone ' . $key );
		}
		self::assertSame( 0, self::found( 'neu' ) );
	}

	/** Fields of the cases below, beside those of every_type(). */
	private const MORE = array(
		'field_team'   => array( 'type' => 'user', 'name' => 'team', 'multiple' => 1, 'label' => 'Unser <b>Team</b>' ),
		'field_zugang' => array( 'type' => 'password', 'name' => 'zugang' ),
		'field_mehr'   => array( 'type' => 'gallery', 'name' => 'mehr' ),
	);

	/** A block of ACF in a group, as ACF Pro writes one. */
	private const BLOCK = '<!-- wp:group --><div class="wp-block-group"><!-- wp:acf/karte {"name":"acf/karte","data":{"bild":7,"_bild":"field_x"}} /--></div><!-- /wp:group -->';

	/**
	 * Prüft, one click over many pages. What the takeover does not bring stays
	 * on the copy where it was changed, each with its reason: a type it does
	 * not know, a password (also an emptied one), a number that is a new image
	 * of the copy, a field without its reference, a value that is no number in
	 * an image field, a page of a type of a plugin, a block of ACF; a new page
	 * with one of them is not even made. The same fields unchanged beside a
	 * changed text hold nothing back, and a field emptied there is empty live.
	 * Sonst: a changed field goes live wrong, or one nobody touched keeps the
	 * work on a page on the copy.
	 */
	public function testAFieldOfAcfTheTakeoverDoesNotBringStaysOnlyWhereItWasChanged(): void {
		$acf = self::every_type() + self::MORE;
		self::acf_a( $acf );
		$type = self::field( 'post_object', (string) wp_insert_post( array( 'post_type' => 'acme_team', 'post_title' => 'Anna', 'post_status' => 'publish' ) ) );
		$team = self::field( 'team', array( '1', '2' ) );
		$pass = self::field( 'zugang', 'offen' );
		$ids  = array();
		foreach ( array(
			'team-neu'   => $team,
			'team-still' => $team,
			'team-leer'  => $team,
			'pass-neu'   => $pass,
			'pass-still' => $pass,
			'pass-leer'  => $pass,
			'mehr'       => self::field( 'mehr', '' ),
			'auswahl'    => self::field( 'select', 'rot' ),
			'text-zahl'  => self::field( 'text', '1' ),
			'ohne'       => array( 'text' => 'Alt' ),
			'bild-wort'  => self::field( 'image', '' ),
			'typ-neu'    => self::field( 'post_object', '' ),
			'typ-still'  => $type,
			'block-neu'  => array(),
		) as $name => $meta ) {
			$ids[ $name ] = self::page( $name, $meta );
		}
		$ids['block-still'] = self::page( 'block-still', self::field( 'text', 'Alt' ), self::BLOCK );
		self::copied( $acf );
		$image = self::image( 'b', 'dort.jpg', array( 200, 90, 20 ) );
		foreach ( array(
			'team-neu'    => array( 'team' => array( '1', '3' ) ),
			'team-leer'   => array( 'team' => '' ),
			'pass-neu'    => array( 'zugang' => 'neu' ),
			'pass-leer'   => array( 'zugang' => '' ),
			'mehr'        => array( 'mehr' => array( (string) $image ) ),
			'auswahl'     => array( 'select' => (string) $image ),
			'text-zahl'   => array( 'text' => (string) $image ),
			'ohne'        => array( 'text' => 'Neu' ),
			'bild-wort'   => array( 'image' => '7 Bilder' ),
			'typ-neu'     => array( 'post_object' => $type['post_object'] ),
			'block-still' => array( 'text' => 'Neu' ),
		) as $name => $meta ) {
			self::set_b( $ids[ $name ], $meta );
		}
		$free = array( 'team-still', 'pass-still', 'typ-still' );
		self::copy( 'edited', array_fill_keys( array_map( static fn( string $name ): int => $ids[ $name ], $free ), 'Neu.' ) + array( $ids['block-neu'] => self::BLOCK ) );
		$new = array();
		foreach ( array(
			'neu-team' => $team,
			'neu-pass' => self::field( 'zugang', '' ),
			'neu-leer' => self::field( 'team', '' ) + self::field( 'image', '' ) + self::field( 'gruppe', '' ) + array( 'gruppe_team' => '', '_gruppe_team' => 'field_gruppe_team' ),
		) as $name => $meta ) {
			$new[ $name ] = self::on_b( self::args( 'page', $name, 'Neu.', array( 'meta_input' => $meta ) ) );
		}

		$said = self::copy( 'first_click' );
		self::assertSame( self::LIVE, $said );
		$want = array(
			$ids['team-neu']  => '*:meta_refused team',
			$ids['pass-neu']  => '*:meta_refused zugang',
			$ids['pass-leer'] => '*:meta_refused zugang',
			$ids['mehr']      => '*:meta_refused mehr',
			$ids['auswahl']   => '*:possible_reference select',
			$ids['text-zahl'] => '*:possible_reference text',
			$ids['ohne']      => '*:meta_refused text',
			$ids['bild-wort'] => '*:reference_spelling ',
			$ids['typ-neu']   => 'post:field_unmapped post_object',
			$ids['block-neu'] => '*:meta_without_rule ',
			$new['neu-team']  => 'post:create_with_object_meta ',
			$new['neu-pass']  => 'post:create_with_object_meta ',
		);
		$got  = self::refused();
		ksort( $want );
		ksort( $got );
		self::assertSame( $want, $got );
		self::assertSame( 'Unser Team', self::copy( 'click' )['refused'][ 'post|' . $ids['team-neu'] ]['facts']['label'] ?? null, 'The person reads the field by its label.' );
		self::assertSame( array( '1', '2' ), get_post_meta( $ids['team-neu'], 'team', true ) );
		self::assertSame( array( '', 'offen', 'offen', 'rot', 'Neu', '' ), array( self::field_a( $ids['team-leer'], 'team' ), self::field_a( $ids['pass-neu'], 'zugang' ), self::field_a( $ids['pass-leer'], 'zugang' ), self::field_a( $ids['auswahl'], 'select' ), self::field_a( $ids['block-still'], 'text' ), self::field_a( $ids['bild-wort'], 'image' ) ) );
		foreach ( $free as $name ) {
			self::assertSame( 'Neu.', self::copy( 'text_a', $ids[ $name ] ), $name );
		}
		self::assertSame( 'field_gruppe', self::field_a( self::found( 'neu-leer' ), '_gruppe' ) );
		self::assertSame( array( 0, 0 ), array( self::found( 'neu-team' ), self::found( 'neu-pass' ) ) );
		self::assertSame( array( 'privacy-policy' ), array_column( get_posts( array( 'post_type' => 'page', 'post_status' => 'draft' ) ), 'post_name' ), 'No draft is left but the one WordPress was installed with.' );
	}

	/**
	 * Prüft, a field the two sites do not read alike: ACF switched off on the
	 * live site, or on the copy, or the field an image on one and a text on
	 * the other. Each page with one stays as it is on the live site, also
	 * where only its text was changed; the plain page after them goes live.
	 * Sonst: the number of an image of the copy goes live as a text; or the
	 * click ends at the first such page, because the whole of it does not read
	 * as its target.
	 */
	#[TestWith( array( 'live' ) )]
	#[TestWith( array( 'copy' ) )]
	#[TestWith( array( 'type' ) )]
	public function testAFieldBothSitesDoNotReadAlikeHoldsItsPageAndNoOther( string $apart ): void {
		$acf   = array(
			'field_bild' => array( 'type' => 'image', 'name' => 'bild' ),
			'field_text' => array( 'type' => 'text', 'name' => 'text' ),
		);
		$other = array(
			'field_bild' => array( 'type' => 'text', 'name' => 'bild' ),
			'field_text' => array( 'type' => 'number', 'name' => 'text' ),
		);
		self::acf_a( $acf );
		$old  = self::image( 'a', 'alt.jpg', array( 20, 20, 20 ) );
		$bild = self::page( 'bild', self::field( 'bild', (string) $old ) );
		$text = self::page( 'text', self::field( 'text', 'Alt' ) );
		$zart = self::page( 'zart', array() );
		self::copied( 'copy' === $apart ? array() : ( 'type' === $apart ? $other : $acf ) );
		$image = self::image( 'b', 'dort.jpg', array( 200, 90, 20 ) );
		self::set_b( $bild, array( 'bild' => (string) $image ) );
		self::copy( 'edited', array( $text => 'Neu.', $zart => 'Neu.' ) );
		if ( 'live' === $apart ) {
			$mu = file_get_contents( self::mu() );
			self::acf_off();
			file_put_contents( self::mu(), $mu );
		}
		self::assertSame( self::LIVE, self::copy( 'first_click' ) );
		self::assertSame( array( $bild => '*:possible_reference bild', $text => '*:meta_without_rule text' ), self::refused() );
		self::assertSame( array( (string) $old, 'Wie am Anfang.', 'Neu.' ), array( self::field_a( $bild, 'bild' ), self::copy( 'text_a', $text ), self::copy( 'text_a', $zart ) ) );
	}

	/**
	 * Prüft, the way the list names: the person makes a field group on the copy
	 * and fills it at two pages. Both stay, under one sentence that names the
	 * field; the group exported there and imported on the live site, the next
	 * click takes both live.
	 * Sonst: the way does not help, or it stands there once for each page.
	 */
	public function testTheFieldGroupBroughtToTheLiveSiteLetsItsPagesGo(): void {
		$acf = array( 'field_text' => array( 'type' => 'text', 'name' => 'text', 'label' => 'Untertitel' ) );
		self::acf_a( array() );
		$ids = array( self::page( 'eins', array() ), self::page( 'zwei', array() ) );
		self::copied( $acf );
		foreach ( $ids as $id ) {
			self::set_b( $id, self::field( 'text', 'Neu ' . $id ) );
		}
		self::copy( 'first_click' );
		self::assertSame( array( $ids[0] => '*:meta_without_rule text', $ids[1] => '*:meta_without_rule text' ), self::refused() );
		$says  = 'The copy and the live site read the field “text” of Advanced Custom Fields differently, so this stays on the copy. Bring AlphaBridge to the same version on both sites. If it is the same already: Advanced Custom Fields must be active on both sites, with the same field group: export it under ACF → Tools on the site where it is up to date (usually the copy) and import it on the other one. The import replaces the group there, so if it has changes of its own, export it first. Then click Put this state live again.';
		$lines = self::copy( 'stayed' )[ $says ] ?? array();
		sort( $lines );
		self::assertSame( array( 'page “Eins”', 'page “Zwei”' ), $lines );
		self::assertSame( '', self::field_a( $ids[0], 'text' ) );
		self::brought( $acf );
		self::copy( 'asked' );
		self::assertSame( self::LIVE, self::copy( 'yes' ) );
		self::assertSame( array( 'Neu ' . $ids[0], 'field_text', 'Neu ' . $ids[1], 'field_text' ), array( self::field_a( $ids[0], 'text' ), self::field_a( $ids[0], '_text' ), self::field_a( $ids[1], 'text' ), self::field_a( $ids[1], '_text' ) ) );
		self::assertArrayNotHasKey( $says, self::copy( 'stayed' ) );
	}

	/** A field group with one field in the database of a site, as the editor or the import of ACF stores it, by the user with the id. */
	private static function group_in( string $site, string $label, int $by, int $was = 0 ): int {
		$row = static fn( string $type, string $key, string $title, string $name, array $set ): array => array( 'post_type' => $type, 'post_status' => 'publish', 'comment_status' => 'closed', 'ping_status' => 'closed', 'post_author' => $by, 'post_title' => $title, 'post_name' => $key, 'post_excerpt' => $name, 'post_content' => serialize( $set ) );
		$put = static fn( array $args ): int => 'a' === $site ? (int) wp_insert_post( wp_slash( $args ) ) : (int) self::b( array( array( 'op' => 'insert_post', 'args' => $args, 'as' => 'id' ) ) )['id'];
		$id  = $put( $row( 'acf-field-group', 'group_ab', 'AB', 'ab', array( 'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'page' ) ) ), 'position' => 'normal' ) ) );
		return $put( array( 'post_parent' => $id ) + $row( 'acf-field', 'field_text', $label, 'text', array( 'type' => 'text', 'required' => 0 ) ) );
	}

	/**
	 * Prüft, a field group made on the copy and brought to the live site by
	 * hand, as the sentence of its pages says it: before that the list names
	 * the group and its field; after the import, which gives both other
	 * numbers, another date and another author, nothing of them counts or
	 * stands in the list. Set up another way on the copy since, the field is
	 * named again, and the group is not.
	 * Sonst: red at 789e510d, the group and each of its fields stay in the
	 * list for good, with the advice to do what the person just did.
	 */
	public function testTheFieldGroupBroughtToTheLiveSiteIsNoChangeOfTheCopy(): void {
		$name = static fn( string $type, string $label ) => register_post_type( $type, array( 'public' => false, 'labels' => array( 'singular_name' => $label ) ) );
		$name( 'acf-field-group', 'Field Group' );
		$name( 'acf-field', 'Field' );
		try {
			self::page( 'eins', array() );
			self::copied( array() );
			$field = self::group_in( 'b', 'Untertitel', 1 );
			$named = static function (): array {
				self::copy( 'fetched' );
				$put = AB_MCP_Transfer::entrance( (string) \AB_MCP_Sync_Anchor::active()['source_id'] )['unpaired']['put'];
				return array( array_values( preg_grep( '/^Field/', array_merge( array(), ...array_values( self::copy( 'stayed' ) ) ) ) ), count( preg_grep( '/^post\|/', array_keys( $put['names'] ) ) ), $put['stay'] );
			};
			list( $list, $count, $stay ) = $named();
			sort( $list );
			self::assertSame( array( array( 'Field Group “group_ab”', 'Field “field_text”' ), 2 ), array( $list, $count ) );
			// The import on the live site: another number, a later time, another person.
			sleep( 1 );
			self::page( 'inzwischen', array() );
			self::group_in( 'a', 'Untertitel', (int) wp_insert_user( array( 'user_login' => 'ab-it-import', 'user_pass' => wp_generate_password(), 'role' => 'administrator' ) ) );
			self::assertSame( array( array(), 0, $stay - 2 ), $named(), 'As it was brought.' );
			self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $field, 'post_title' => 'Zweiter Titel' ) ) ) );
			self::assertSame( array( array( 'Field “Untertitel”' ), 1, $stay - 1 ), $named(), 'Set up another way on the copy.' );
		} finally {
			unregister_post_type( 'acf-field-group' );
			unregister_post_type( 'acf-field' );
		}
	}

	/**
	 * Prüft, «Undo» of a click that changed a field, set one a page did not
	 * have, took one away and made a new page, to which a plugin of the live
	 * site added a field of its own: with ACF as it was, with ACF switched off
	 * since, with the field group deleted since, and with the old image and
	 * the page its fields name, also in a list, gone since. The old values and
	 * references are back, and the new page is in the trash. Where a person
	 * chose another image since, the value and its reference both stay, and so
	 * does each new page she changed, if only in the reference of a field.
	 * Sonst: the new page stays public, a value stays without its reference,
	 * or the work of a person goes.
	 */
	#[TestWith( array( 'as it was' ) )]
	#[TestWith( array( 'off' ) )]
	#[TestWith( array( 'group gone' ) )]
	#[TestWith( array( 'targets gone' ) )]
	public function testUndoBringsTheFieldsOfAcfBackWhateverBecameOfAcf( string $since ): void {
		$acf = array(
			'field_bild'  => array( 'type' => 'image', 'name' => 'bild' ),
			'field_text'  => array( 'type' => 'text', 'name' => 'text' ),
			'field_weg'   => array( 'type' => 'text', 'name' => 'weg' ),
			'field_alt'   => array( 'type' => 'image', 'name' => 'alt' ),
			'field_mehr'  => array( 'type' => 'post_object', 'name' => 'mehr' ),
			'field_liste' => array( 'type' => 'relationship', 'name' => 'liste' ),
			'field_intro' => array( 'type' => 'textarea', 'name' => 'intro' ),
		);
		self::acf_a( $acf );
		$old   = self::image( 'a', 'alt.jpg', array( 20, 20, 20 ) );
		$goal  = self::page( 'ziel', array() );
		$page  = self::page( 'team', self::field( 'text', 'Alt' ) + self::field( 'weg', 'Bleibt' ) );
		$later = self::page( 'spaeter', self::field( 'text', 'Alt' ) );
		self::copied( $acf );
		$image = self::image( 'b', 'dort.jpg', array( 200, 90, 20 ) );
		$steps = array();
		foreach ( array( $page, $later ) as $id ) {
			foreach ( self::field( 'bild', (string) $image ) + array( 'text' => 'Neu' ) as $key => $value ) {
				$steps[] = array( 'op' => 'update_meta', 'post' => $id, 'key' => $key, 'value' => $value );
			}
		}
		foreach ( array( 'weg', '_weg' ) as $key ) {
			$steps[] = array( 'op' => 'delete_meta', 'post' => $page, 'key' => $key );
		}
		self::b( $steps );
		$names = self::field( 'alt', (string) $old ) + self::field( 'mehr', (string) $goal ) + self::field( 'liste', array( (string) $goal, (string) $page ) );
		self::on_b( self::args( 'page', 'neu', 'Neu.', array( 'meta_input' => $names + self::field( 'bild', (string) $image ) + self::field( 'text', 'Neu [gallery ids="' . $image . '"]' ) ) ) );
		self::on_b( self::args( 'page', 'neu2', 'Neu.', array( 'meta_input' => $names ) ) );
		self::on_b( self::args( 'page', 'neu3', 'Neu.' ) );
		$keys = array( 'bild', '_bild', 'text', '_text', 'weg', '_weg' );
		$now  = static fn(): array => array_map( static fn( string $key ): string => self::field_a( $page, $key ), $keys );
		$was  = $now();
		$own  = static function ( $id, $post ) {
			if ( 0 === strpos( $post->post_title, 'Neu' ) ) {
				update_post_meta( $id, 'intro', 'Von der Live-Site.' );
				update_post_meta( $id, '_intro', 'field_intro' );
			}
		};
		add_action( 'save_post_page', $own, 10, 2 );
		try {
			self::assertSame( self::LIVE, self::copy( 'first_click' ) );
		} finally {
			remove_action( 'save_post_page', $own );
		}
		self::assertSame( array(), self::refused() );
		self::assertSame( array( 'field_bild', 'Neu', 'field_text', '', '' ), array_slice( $now(), 1 ) );
		$new  = self::found( 'neu' );
		$kept = self::found( 'neu2' );
		$ref  = self::found( 'neu3' );
		self::assertSame( array( 'dort.jpg', 'alt.jpg', 'Von der Live-Site.', 'Von der Live-Site.' ), array( self::image_a( $new, 'bild' ), self::image_a( $new, 'alt' ), self::field_a( $new, 'intro' ), self::field_a( $kept, 'intro' ) ) );

		// What a person does on the live site since.
		$other = (string) self::image( 'a', 'andere.jpg', array( 9, 90, 9 ) );
		update_post_meta( $later, 'bild', $other );
		update_post_meta( $kept, 'alt', $other );
		update_post_meta( $ref, '_intro', 'field_text' );
		if ( 'off' === $since ) {
			self::acf_off();
		} elseif ( 'group gone' === $since ) {
			self::acf_a( array() );
		} elseif ( 'targets gone' === $since ) {
			self::assertNotFalse( wp_delete_attachment( $old, true ) );
			self::assertNotFalse( wp_trash_post( $goal ) );
		}
		self::copy( 'undone' );
		self::assertSame( $was, $now() );
		self::assertFalse( metadata_exists( 'post', $page, 'bild' ) );
		self::assertSame( array( 0, $kept, $other ), array( self::found( 'neu' ), self::found( 'neu2' ), self::field_a( $kept, 'alt' ) ), 'The new page is in the trash, the one she changed is not.' );
		self::assertSame( array( $ref, 'field_text' ), array( self::found( 'neu3' ), self::field_a( $ref, '_intro' ) ), 'Nor one where she changed only the reference of a field the live site made.' );
		self::assertSame( array( $other, 'field_bild', 'Alt' ), array( self::field_a( $later, 'bild' ), self::field_a( $later, '_bild' ), self::field_a( $later, 'text' ) ), 'The image a person chose since keeps its reference.' );
	}

	/**
	 * Prüft, the value of a field and its reference are judged as one thing,
	 * whichever of the two changed. Only the reference changed: to an image
	 * field, where the copy deleted the image of that number, or to a type the
	 * takeover does not bring; an image that is in the trash of the live site;
	 * a value of the copy beside a reference only the live site has, changed
	 * or the same. Each page stays as it is, its text too. A field that became
	 * another one of the same name goes live, and «Undo» brings the old one
	 * back.
	 * Sonst: a number shows an image nobody chose, or a page is written half
	 * and then does not read as its target.
	 */
	public function testAFieldGoesLiveOnlyWithBothItsRowsFromOneSite(): void {
		$acf = array(
			'field_zahl'  => array( 'type' => 'number', 'name' => 'bild' ),
			'field_bild'  => array( 'type' => 'image', 'name' => 'bild' ),
			'field_lose'  => array( 'type' => 'text', 'name' => 'team' ),
			'field_team'  => array( 'type' => 'user', 'name' => 'team' ),
			'field_kurz'  => array( 'type' => 'text', 'name' => 'titel' ),
			'field_lang'  => array( 'type' => 'textarea', 'name' => 'titel' ),
			'field_intro' => array( 'type' => 'textarea', 'name' => 'intro' ),
		);
		self::acf_a( $acf );
		$gone  = (string) self::image( 'a', 'weg.jpg', array( 20, 20, 20 ) );
		$trash = (string) self::image( 'a', 'korb.jpg', array( 40, 20, 20 ) );
		$was   = array(
			'bild-weg' => array( 'bild' => $gone, '_bild' => 'field_zahl' ),
			'art'      => array( 'team' => 'Fünf', '_team' => 'field_lose' ),
			'korb'     => self::field( 'bild', '' ),
			'fremd'    => array(),
			'gleich'   => array( 'intro' => 'Gleich' ),
			'titel'    => array( 'titel' => 'Alt', '_titel' => 'field_kurz' ),
		);
		$ids   = array();
		foreach ( $was as $name => $meta ) {
			$ids[ $name ] = self::page( $name, $meta );
		}
		self::copied( $acf );
		// On the live site: an image in its trash, and a field a plugin gave two pages there.
		global $wpdb;
		$wpdb->update( $wpdb->posts, array( 'post_status' => 'trash' ), array( 'ID' => (int) $trash ) );
		clean_post_cache( (int) $trash );
		foreach ( array( 'fremd' => 'Live', 'gleich' => 'Gleich' ) as $name => $value ) {
			$was[ $name ] = self::field( 'intro', $value );
			foreach ( $was[ $name ] as $key => $one ) {
				update_post_meta( $ids[ $name ], $key, $one );
			}
		}
		self::b( array( array( 'op' => 'delete_post', 'post' => (int) $gone ) ) );
		self::copy( 'edited', array_fill_keys( $ids, 'Neu.' ) );
		foreach ( array(
			'bild-weg' => array( '_bild' => 'field_bild' ),
			'art'      => array( '_team' => 'field_team' ),
			'korb'     => array( 'bild' => $trash ),
			'fremd'    => array( 'intro' => 'Von der Kopie' ),
			'titel'    => array( 'titel' => 'Neu', '_titel' => 'field_lang' ),
		) as $name => $meta ) {
			self::set_b( $ids[ $name ], $meta );
		}

		$said = self::copy( 'first_click' );
		self::assertSame( self::LIVE, $said, (string) wp_json_encode( self::copy( 'click' ) ) );
		$now = static function ( string $name ) use ( $ids, $was ): array {
			return array( 'text' => self::copy( 'text_a', $ids[ $name ] ) ) + array_combine( array_keys( $was[ $name ] ), array_map( static fn( string $key ): string => self::field_a( $ids[ $name ], $key ), array_keys( $was[ $name ] ) ) );
		};
		self::assertSame( array( 'text' => 'Neu.', 'titel' => 'Neu', '_titel' => 'field_lang' ), $now( 'titel' ) );
		foreach ( array( 'bild-weg', 'art', 'korb', 'fremd', 'gleich' ) as $name ) {
			self::assertSame( array( 'text' => 'Wie am Anfang.' ) + $was[ $name ], $now( $name ), $name );
		}
		$want = array(
			$ids['bild-weg'] => 'post:field_unmapped bild',
			$ids['art']      => '*:meta_refused team',
			$ids['korb']     => 'post:field_unmapped bild',
			$ids['fremd']    => '*:meta_refused intro',
			$ids['gleich']   => '*:meta_refused intro',
		);
		$got  = self::refused();
		ksort( $want );
		ksort( $got );
		self::assertSame( $want, $got );
		self::copy( 'undone' );
		self::assertSame( array( 'text' => 'Wie am Anfang.' ) + $was['titel'], $now( 'titel' ) );
	}

	/**
	 * Prüft, who may write the value of a field ACF denies: the person at the
	 * click, where ACF alone says no, also beside a filter of another plugin
	 * that says none; never where the site says no as well, however it says
	 * it, never an assistant, a person without the right ACF asks for, with
	 * ACF Pro, at an image, or for a field whose reference nobody read. After
	 * each question, also one a filter ends with an error, the hooks are the
	 * ones before, in their order.
	 * Sonst: the click writes past a no of the live site.
	 */
	public function testOnlyTheNoOfAcfAloneGivesWayAndOnlyToThePersonAtTheClick(): void {
		$image = self::image( 'a', 'alt.jpg', array( 20, 20, 20 ) );
		$page  = self::page( 'team', self::field( 'text', 'Alt' ) );
		$no    = 'do_not_allow';
		$has   = static fn( array $caps ): bool => in_array( $no, $caps, true );
		$at    = static fn( callable $then ) => static fn( $caps, $cap ) => 1 === preg_match( '/_post_meta\z/', (string) $cap ) ? $then( $caps ) : $caps;
		$may   = static fn( string $op = 'edit', ?int $id = null, string $ref = 'field_text' ) => \AB_MCP_Staging_Gate::as_person( static fn(): bool => \AB_MCP_Sync_Acf_Right::may( $id ?? $page, 'text', $op, $ref ) );
		$cases = array(
			'ACF alone'                               => array( true, array() ),
			'another filter without a no'             => array( true, array( array( 'map_meta_cap', 20, $at( static fn( $caps ) => array_merge( $caps, array( 'exist' ) ) ) ) ) ),
			'the list replaced by a no'               => array( false, array( array( 'map_meta_cap', 20, $at( static fn( $caps ) => array( $no ) ) ) ) ),
			'a no where there is none yet'            => array( false, array( array( 'map_meta_cap', 20, $at( static fn( $caps ) => $has( $caps ) ? $caps : array_merge( $caps, array( $no ) ) ) ) ) ),
			'a no of its own because ACF says one'    => array( false, array( array( 'map_meta_cap', 20, $at( static fn( $caps ) => $has( $caps ) ? array( $no ) : $caps ) ) ) ),
			'a second no after ACF'                   => array( false, array( array( 'map_meta_cap', 20, $at( static fn( $caps ) => array_merge( $caps, array( $no ) ) ) ) ) ),
			'a no before ACF'                         => array( false, array( array( 'map_meta_cap', 5, $at( static fn( $caps ) => array_merge( $caps, array( $no ) ) ) ) ) ),
			'a right of its own'                      => array( false, array( array( 'map_meta_cap', 20, $at( static fn( $caps ) => array_merge( $caps, array( 'eigenes_recht' ) ) ) ) ) ),
			'the right taken away (user_has_cap)'     => array( false, array( array( 'user_has_cap', 10, static fn( $all, $caps, $args ) => 'edit_post_meta' === $args[0] ? array() : $all ) ) ),
			'a rule of the field (auth_post_meta)'    => array( false, array( array( 'auth_post_meta_text', 10, '__return_false' ) ) ),
		);
		self::acf_a( array( 'field_text' => array( 'type' => 'text', 'name' => 'text' ) ) );
		foreach ( $cases as $case => list( $want, $hooks ) ) {
			foreach ( $hooks as list( $hook, $rank, $callback ) ) {
				add_filter( $hook, $callback, $rank, 4 );
			}
			$before = $GLOBALS['wp_filter']['map_meta_cap'];
			$order  = $before->callbacks;
			self::assertSame( $want, $may(), $case );
			self::assertSame( $before, $GLOBALS['wp_filter']['map_meta_cap'], $case );
			self::assertSame( $order, $before->callbacks, $case );
			foreach ( $hooks as list( $hook, $rank, $callback ) ) {
				remove_filter( $hook, $callback, $rank );
			}
		}
		self::assertSame( array( true, true, true ), array( $may( 'add' ), $may( 'delete' ), $may() ) );
		self::assertFalse( \AB_MCP_Sync_Acf_Right::may( $page, 'text', 'edit', 'field_text' ), 'Not the person at the click.' );
		self::assertSame( array( false, false ), array( $may( 'edit', $image ), $may( 'edit', null, '' ) ), 'An image; no reference.' );
		$GLOBALS['ab_it_acf_pro'] = true;
		self::assertFalse( $may(), 'ACF Pro.' );
		unset( $GLOBALS['ab_it_acf_pro'] );
		$GLOBALS['ab_it_acf_right'] = 'manage_everything';
		self::assertFalse( $may(), 'The right of ACF.' );
		unset( $GLOBALS['ab_it_acf_right'] );

		// A filter that throws at the second question.
		$asked = 0;
		$throw = static function ( $caps, $cap ) use ( &$asked ) {
			if ( 'edit_post_meta' === $cap && 2 === ++$asked ) {
				throw new \RuntimeException( 'Fehler im Filter.' );
			}
			return $caps;
		};
		add_filter( 'map_meta_cap', $throw, 20, 2 );
		$before = $GLOBALS['wp_filter']['map_meta_cap'];
		$order  = $before->callbacks;
		try {
			$may();
			self::fail( 'The filter threw nothing.' );
		} catch ( \RuntimeException $e ) {
			self::assertSame( 'Fehler im Filter.', $e->getMessage() );
		}
		self::assertSame( $before, $GLOBALS['wp_filter']['map_meta_cap'] );
		self::assertSame( $order, $before->callbacks );
		remove_filter( 'map_meta_cap', $throw, 20 );

		// A filter that asks within for another field, or for another operation: ACF answers it as ever.
		update_post_meta( $page, 'anderes', 'Alt' );
		update_post_meta( $page, '_anderes', 'field_anderes' );
		$inner = array();
		$asks  = static function ( $caps, $cap, $user, $args ) use ( &$inner, $page, $image ) {
			if ( array( 'edit_post_meta', array( $page, 'text' ) ) === array( $cap, $args ) ) {
				$inner[] = array( current_user_can( 'edit_post_meta', $page, 'anderes' ), current_user_can( 'delete_post_meta', $page, 'text' ), current_user_can( 'edit_post_meta', $image, 'text' ) );
			}
			return $caps;
		};
		add_filter( 'map_meta_cap', $asks, 20, 4 );
		self::assertTrue( $may() );
		remove_filter( 'map_meta_cap', $asks, 20 );
		self::assertGreaterThan( 1, count( $inner ) );
		self::assertSame( array( array( false, false, false ) ), array_values( array_unique( $inner, SORT_REGULAR ) ) );

		// On the way back only for the pair of name and field the click read, by the reference that goes back with it.
		$state = static fn( array $meta ): array => array( 'row' => array( 'post_type' => 'page' ), 'terms' => array(), 'meta' => array_map( static fn( string $key, string $value ): array => array( 'key' => $key, 'value' => $value ), array_keys( $meta ), $meta ) );
		$back  = static fn( array $was, array $read ) => \AB_MCP_Staging_Gate::as_person( static fn() => \AB_MCP_Sync_Post_Writer::restore_right( 'meta:text', $page, $state( $was ), $state( self::field( 'text', 'Neu' ) ) + $read ) );
		$read  = array( 'text' => array( 'field_text', 'content' ) );
		self::assertTrue( $back( self::field( 'text', 'Alt' ), array( 'acf' => $read, 'acf_was' => $read ) ) );
		self::assertTrue( $back( array(), array( 'acf' => $read ) ), 'A field the click set.' );
		foreach ( array(
			'nothing read'      => array( self::field( 'text', 'Alt' ), array() ),
			'none before'       => array( self::field( 'text', 'Alt' ), array( 'acf' => $read, 'acf_was' => array() ) ),
			'another field'     => array( self::field( 'text', 'Alt' ), array( 'acf' => $read, 'acf_was' => array( 'text' => array( 'field_anderes', 'content' ) ) ) ),
			'one of no reading' => array( self::field( 'text', 'Alt' ), array( 'acf' => $read, 'acf_was' => array( 'text' => array( 'field_text', 'unknown' ) ) ) ),
			'another name'      => array( self::field( 'text', 'Alt' ), array( 'acf' => array( 'anderes' => $read['text'] ), 'acf_was' => array( 'anderes' => $read['text'] ) ) ),
		) as $case => list( $was, $with ) ) {
			self::assertIsString( $back( $was, $with ), $case );
		}

		// Hooked at rank 0, which is a hook as well; under another name it is none this knows.
		remove_filter( 'map_meta_cap', 'acf_map_post_meta_caps' );
		add_filter( 'map_meta_cap', 'acf_map_post_meta_caps', 0, 4 );
		self::assertTrue( $may() );
		remove_filter( 'map_meta_cap', 'acf_map_post_meta_caps', 0 );
		$named = static fn( ...$args ) => acf_map_post_meta_caps( ...$args );
		add_filter( 'map_meta_cap', $named, 10, 4 );
		self::assertFalse( $may() );
	}

	/**
	 * Prüft, a new page with a field of ACF, taken over by an assistant and by
	 * the person at the click: the assistant is refused before anything is
	 * made, the person is not.
	 * Sonst: an assistant writes what ACF keeps from every other tool.
	 */
	public function testAnAssistantIsRefusedANewPageWithAFieldOfAcf(): void {
		self::acf_a( array( 'field_text' => array( 'type' => 'text', 'name' => 'text' ) ) );
		$page   = self::page( 'team', self::field( 'text', 'Neu' ) );
		$home   = home_url();
		$source = \AB_MCP_Sync_Inventory::source( array( $home, 'https://kopie.example' ) );
		$line   = \AB_MCP_Sync_Db_Kinds::for_pair( 'post' )->export( array( array( 'ref' => $page, 'source' => $source ) ) )[0];
		$try    = static fn() => \AB_MCP_Sync_Post_Writer::target_of( $line, array( 'op' => 'create' ), array( 'map' => array(), 'addresses' => array(), 'now' => time() ) );
		$said   = $try();
		self::assertWPErrorLock( 'post:create_with_object_meta', $said );
		$mine = \AB_MCP_Staging_Gate::as_person( $try );
		self::assertIsArray( $mine, is_wp_error( $mine ) ? $mine->get_error_message() : '' );
		self::assertSame( 'edit_post_meta', \AB_MCP_Sync_Post_Writer::ops_right( 'post', $page, 'text', array( 'edit' ), 'field_text' ) );
	}

	/** A refusal with this lock. */
	private static function assertWPErrorLock( string $lock, $said ): void {
		self::assertTrue( is_wp_error( $said ) );
		self::assertSame( $lock, $said->get_error_data()['lock']['key'] ?? null, $said->get_error_message() );
	}

	/**
	 * Prüft, the note of the editor that a field changed (_acf_changed), which
	 * stays at a new page of the copy and which ACF of the live site deletes
	 * as the draft of the click is published: the page is live, and a new
	 * comparison finds nothing left.
	 * Sonst: the page counts as changed by another hand and stays a draft.
	 */
	public function testTheNoteOfTheEditorOfAcfIsNoPartOfAPage(): void {
		$acf = array( 'field_text' => array( 'type' => 'text', 'name' => 'text' ) );
		self::acf_a( $acf );
		self::copied( $acf );
		self::on_b( self::args( 'page', 'neu', 'Neu.', array( 'meta_input' => self::field( 'text', 'Neu' ) + array( '_acf_changed' => '1' ) ) ) );
		$delete = static fn( $id ) => delete_post_meta( $id, '_acf_changed' );
		add_action( 'save_post_page', $delete );
		try {
			self::assertSame( self::LIVE, self::copy( 'first_click' ) );
		} finally {
			remove_action( 'save_post_page', $delete );
		}
		self::assertSame( array( 'Neu', '' ), array( self::field_a( self::found( 'neu' ), 'text' ), self::field_a( self::found( 'neu' ), '_acf_changed' ) ) );
		$print = self::copy( 'click' )['print'];
		self::copy( 'fetched' );
		$click = self::copy( 'asked' );
		self::assertSame( array( 'done', $print ), array( $click['phase'], $click['print'] ), 'Nothing is left for a click.' );
	}

	/**
	 * Prüft, a click of a person whose account may not write unfiltered HTML
	 * (DISALLOW_UNFILTERED_HTML, a network), which ACF itself would take out of
	 * the value: a field with a frame of another site, in a text and in a
	 * choice, holds its page as the content of a post does; plain HTML goes
	 * live, and so does a page whose field with a frame nobody changed. (A
	 * script holds a page of every account, by the form of the copy.)
	 * Sonst: the click brings to the live site what WordPress takes out of
	 * everything else this account writes.
	 */
	public function testAFrameInAFieldOfAcfStaysOnTheCopyWithoutTheRightToUnfilteredHtml(): void {
		$acf = array(
			'field_text' => array( 'type' => 'wysiwyg', 'name' => 'text' ),
			'field_wahl' => array( 'type' => 'checkbox', 'name' => 'wahl' ),
		);
		self::acf_a( $acf );
		$bad = '<p>Neu</p><iframe src="https://example.org/karte"></iframe>';
		$ids = array();
		foreach ( array( 'text', 'wahl', 'sauber', 'still' ) as $name ) {
			$ids[ $name ] = self::page( $name, self::field( 'text', 'still' === $name ? $bad : 'Alt' ) + self::field( 'wahl', array( 'alt' ) ) );
		}
		self::copied( $acf );
		self::set_b( $ids['text'], array( 'text' => $bad ) );
		self::set_b( $ids['wahl'], array( 'wahl' => array( 'neu', $bad ) ) );
		self::set_b( $ids['sauber'], array( 'text' => '<p>Neu &amp; <strong>gut</strong></p>', 'wahl' => array( 'neu' ) ) );
		self::copy( 'edited', array( $ids['still'] => 'Neu.' ) );
		add_filter( 'map_meta_cap', static fn( $caps, $cap ) => 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps, 10, 2 );
		kses_init();
		self::assertSame( self::LIVE, self::copy( 'first_click' ) );
		self::assertSame( array( $ids['text'] => 'post:sanitizer ', $ids['wahl'] => 'post:sanitizer ' ), self::refused() );
		self::assertSame( array( 'Alt', '<p>Neu &amp; <strong>gut</strong></p>', 'Neu.' ), array( self::field_a( $ids['text'], 'text' ), self::field_a( $ids['sauber'], 'text' ), self::copy( 'text_a', $ids['still'] ) ) );
		self::assertSame( array( array( 'alt' ), array( 'neu' ) ), array( get_post_meta( $ids['wahl'], 'wahl', true ), get_post_meta( $ids['sauber'], 'wahl', true ) ) );
	}
}
