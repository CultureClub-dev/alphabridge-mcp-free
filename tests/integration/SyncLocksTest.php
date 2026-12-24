<?php
/**
 * What locks an object of the database kinds, against WordPress 7.1.3:
 *
 * - the builder release list (decision 31): WPBakery, Divi 4 and Divi 5
 *   pages are locked, Kadence and the other released block libraries not;
 * - the credential check (decision 9): a meta row or option named like a
 *   credential is B9, counted and out of the form; a field inside a
 *   serialized value, a JSON text or a list of name and value makes the
 *   unit mixed and locks its object;
 * - a possible reference (decision 12) locks where its number is the
 *   staging id of an object in the scope with another live id, and only
 *   there;
 * - a value with a PHP object locks, without a class being made;
 * - the menu, its items and a widget area read by their schemas.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Sites;
use AB_MCP_IT_Sync_Steps;
use AB_MCP_Sync_Db_Kinds;
use AB_MCP_Sync_Field_Refs;
use AB_MCP_Sync_Inventory;
use AB_MCP_Sync_Option_Schema;
use AB_MCP_Sync_Post_Writer;
use AB_MCP_Sync_Refs;
use PHPUnit\Framework\TestCase;

/**
 * A class whose __wakeup() counts: what makes an object of a stored value
 * runs it.
 */
final class SyncWakeupProbe {
	/** @var int */
	public static $woken = 0;

	public function __wakeup() {
		++self::$woken;
	}
}

final class SyncLocksTest extends TestCase {

	protected function setUp(): void {
		AB_MCP_IT_Sites::reset( 'a' );
		wp_set_current_user( (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'] );
	}

	public static function tearDownAfterClass(): void {
		wp_set_current_user( 0 );
		AB_MCP_IT_Sites::reset( 'a' );
	}

	/** The canonical result of an object by its pair kind and ref, as the inventory names it. */
	private static function canon( string $pair, $ref ): array {
		$result = self::canonical( $pair, $ref );
		self::assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		return $result;
	}

	/** @return array|\WP_Error */
	private static function canonical( string $pair, $ref ) {
		$kind = AB_MCP_Sync_Db_Kinds::for_pair( $pair );
		self::assertNotNull( $kind, "No kind has $pair." );
		return $kind->canonical(
			array(
				'kind'   => $pair,
				'ref'    => (string) $ref,
				'source' => AB_MCP_Sync_Inventory::source( AB_MCP_IT_Sync_Steps::addresses() ),
			)
		);
	}

	private static function post( string $content, array $meta = array() ): int {
		$id = wp_insert_post(
			array(
				'post_title'   => 'Sperre',
				'post_content' => $content,
				'post_status'  => 'publish',
				'post_type'    => 'page',
			),
			true
		);
		self::assertIsInt( $id );
		foreach ( $meta as $key => $value ) {
			add_post_meta( $id, $key, wp_slash( $value ) );
		}
		return $id;
	}

	/** @return string[] The builders a result is locked for. */
	private static function builders( array $result ): array {
		$out = array();
		foreach ( $result['locks'] as $lock ) {
			if ( 'post:builder' === $lock['key'] ) {
				$out[] = explode( ':', $lock['at'] )[1];
			}
		}
		sort( $out );
		return $out;
	}

	/* ---------------------------------------------------------- builder */

	public function testBuildersOtherThanTheSixBlockLibrariesAreLocked(): void {
		$cases = array(
			'wpbakery'       => array( '[vc_row][vc_column][vc_column_text]Text[/vc_column_text][/vc_column][/vc_row]', array( '_wpb_vc_js_status' => 'true' ), array( 'wpbakery' ) ),
			'divi4'          => array( '[et_pb_section][et_pb_row][/et_pb_row][/et_pb_section]', array( '_et_pb_use_builder' => 'on' ), array( 'divi4' ) ),
			'divi5'          => array( '<!-- wp:divi/section --><div></div><!-- /wp:divi/section -->', array(), array( 'divi5' ) ),
			'elementor'      => array( '<p>copy</p>', array( '_elementor_edit_mode' => 'builder', '_elementor_data' => '[{"id":"a1b2c3d","elType":"widget","widgetType":"shortcode"}]' ), array( 'elementor' ) ),
			'elementor, a page the takeover brings' => array( '<p>copy</p>', array( '_elementor_edit_mode' => 'builder', '_elementor_data' => '[{"id":"a1b2c3d","elType":"widget","widgetType":"heading"}]' ), array() ),
			'kadence'        => array( '<!-- wp:kadence/rowlayout {"uniqueID":"_a1"} --><div></div><!-- /wp:kadence/rowlayout -->', array(), array() ),
			'spectra'        => array( '<!-- wp:uagb/container {"block_id":"a1"} --><div></div><!-- /wp:uagb/container -->', array(), array() ),
			'generateblocks' => array( '<!-- wp:generateblocks/container {"uniqueId":"a1"} --><div></div><!-- /wp:generateblocks/container -->', array(), array() ),
			'stackable'      => array( '<!-- wp:stackable/columns {"uniqueId":"a1"} --><div></div><!-- /wp:stackable/columns -->', array(), array() ),
			'otter'          => array( '<!-- wp:themeisle-blocks/button {"id":"a1"} --><div></div><!-- /wp:themeisle-blocks/button -->', array(), array() ),
			'coblocks'       => array( '<!-- wp:coblocks/accordion --><div></div><!-- /wp:coblocks/accordion -->', array(), array() ),
			'core blocks'    => array( '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->', array(), array() ),
		);
		foreach ( $cases as $what => list( $content, $meta, $locked ) ) {
			$result = self::canon( 'post', self::post( $content, $meta ) );
			self::assertSame( $locked, self::builders( $result ), $what );
			if ( array() !== $locked ) {
				self::assertSame( 'Z8c', $result['locks'][0]['stage'], $what );
			}
		}
	}

	public function testTheMarkersAreMatchedOnTheRowsAsDetectAllMatchesThem(): void {
		global $wpdb;
		// Meta values as stored, for each meta marker of every signature.
		$values   = array( 'on', 'true', 'builder', 'active', 'enabled', 'bricks', 'off', '', '0', 'i:0;', 'i:1;', 'b:0;', 'a:0:{}', 'a:1:{i:0;i:1;}', 's:2:"on";', 'a:1:{s:1:"x";}', '{"tree_json_string":""}', '{"tree_json_string":"{}"}' );
		$contents = array( '', '<p>Text</p>', '[vc_row][vc_column]x[/vc_column][/vc_row]', '[et_pb_section][/et_pb_section]', '<!-- wp:divi/section --><div></div><!-- /wp:divi/section -->', '[et_pb_section][/et_pb_section]<!-- wp:divi/section --><div></div><!-- /wp:divi/section -->', '<!-- wp:divi/layout {"x":1} /-->', '[section][row][col]x[/col][/row][/section]', '[fusion_builder_container][/fusion_builder_container]', '[av_section][/av_section]', '<!-- wp:kadence/rowlayout --><div></div><!-- /wp:kadence/rowlayout -->' );
		$keys     = array();
		foreach ( \AB_MCP_Builders::signatures() as $sig ) {
			foreach ( array_merge( $sig['markers'], $sig['unless'] ) as $m ) {
				if ( isset( $m['meta'] ) ) {
					$keys[ $m['meta'] ] = true;
				}
				if ( isset( $m['content'] ) ) {
					$contents[] = '<div>' . $m['content'] . '</div>';
				}
				if ( isset( $m['content_prefix'] ) ) {
					$contents[] = $m['content_prefix'] . 'x';
				}
			}
		}
		$cases = array();
		foreach ( array_unique( $contents ) as $content ) {
			$cases[] = array( $content, array() );
		}
		foreach ( array_keys( $keys ) as $key ) {
			foreach ( $values as $value ) {
				$cases[] = array( '', array( array( $key, $value ) ) );
			}
			$cases[] = array( '', array( array( $key, '' ), array( $key, 'on' ) ) );
		}
		$seen = array();
		foreach ( $cases as list( $content, $meta ) ) {
			$id = self::post( $content );
			foreach ( $meta as list( $key, $value ) ) {
				$wpdb->insert( $wpdb->postmeta, array( 'post_id' => $id, 'meta_key' => $key, 'meta_value' => $value ) );
			}
			wp_cache_delete( $id, 'post_meta' );
			$want = array_column( \AB_MCP_Builders::detect_all( get_post( $id ) ), 'id' );
			$have = array_keys( \AB_MCP_Sync_Builder_Lock::detected( \AB_MCP_Sync_Rows::post( $id ), \AB_MCP_Sync_Rows::meta( 'post', $id ) ) );
			self::assertSame( $want, $have, wp_json_encode( array( $content, $meta ) ) );
			foreach ( $want as $builder ) {
				$seen[ $builder ] = true;
			}
		}
		self::assertGreaterThan( 25, count( $seen ), 'Most signatures were matched at least once: ' . implode( ', ', array_keys( $seen ) ) );
	}

	/* ------------------------------------------------------ credentials */

	public function testANameOfACredentialIsB9AndAFieldInsideLocks(): void {
		$id     = self::post(
			'<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->',
			array(
				'api_key'          => 'sk_live_123',
				'ab_it[token]'     => 'demo-secret',
				'ab_it[title]'     => 'x',
				'ab_it_settings'   => array( 'title' => 'x', 'clientSecret' => 'geheim' ),
				'ab_it_json'       => '{"service":{"access_token":"abc"}}',
				'ab_it_fields'     => array( array( 'name' => 'smtp_pass', 'value' => 'pw' ), array( 'name' => 'title', 'value' => 'ok' ) ),
				'ab_it_harmless'   => array( 'hasPassword' => true, 'token_count' => 3 ),
				'ab_it_deep'       => str_repeat( '[', 66 ) . '{"api_key":"y"}' . str_repeat( ']', 66 ),
				// Shortcodes ten deep: only the credential check reads them.
				'ab_it_nested'     => '[s1][s2][s3][s4][s5][s6][s7][s8][s9][s10 token="y"][/s10][/s9][/s8][/s7][/s6][/s5][/s4][/s3][/s2][/s1]',
				'ab_it_literal'    => json_encode( json_encode( array( 'api_key' => 'y' ) ) ),
			)
		);
		$result = self::canon( 'post', $id );
		self::assertEqualsCanonicalizing( array( 'meta:api_key', 'meta:ab_it[token]' ), $result['credentials']['b9'] );
		$keys = array_column( $result['form']['meta'], 0 );
		self::assertNotContains( 'api_key', $keys, 'A B9 row is not in the form.' );
		self::assertNotContains( 'ab_it[token]', $keys, 'By a part in brackets as well.' );
		self::assertContains( 'ab_it[title]', $keys, 'An ordinary name in brackets is.' );
		self::assertStringNotContainsString( 'demo-secret', json_encode( $result ) );
		self::assertStringNotContainsString( 'sk_live_123', json_encode( $result ), 'Nor its value anywhere in the result.' );
		$mixed = array_column( $result['credentials']['mixed'], 'fields', 'unit' );
		self::assertSame(
			array(
				'meta:ab_it_fields'   => array( '0.smtp_pass' ),
				'meta:ab_it_json'     => array( 'service.access_token' ),
				'meta:ab_it_literal'  => array( 'api_key' ),
				'meta:ab_it_settings' => array( 'clientSecret' ),
			),
			$mixed
		);
		self::assertSame( array( 'meta:ab_it_fields', 'meta:ab_it_json', 'meta:ab_it_literal', 'meta:ab_it_settings' ), array_column( array_filter( $result['locks'], static fn( $l ) => '*:credential_field' === $l['key'] ), 'at' ) );
		self::assertSame( array( 'meta:ab_it_deep', 'meta:ab_it_nested' ), array_column( array_filter( $result['locks'], static fn( $l ) => '*:unreadable_value' === $l['key'] ), 'at' ), 'Deeper than the check reads: locked, never clean.' );

		// Decision 9 for the attributes of blocks, a released library too.
		$kadence = self::canon( 'post', self::post( '<!-- wp:kadence/rowlayout {"uniqueID":"_a1","settings":{"api_key":"sk_live_789"}} --><div></div><!-- /wp:kadence/rowlayout -->' ) );
		self::assertSame( array( array( 'unit' => 'post_content', 'fields' => array( '[block:kadence/rowlayout].settings.api_key' ) ) ), $kadence['credentials']['mixed'] );
		self::assertSame( array( '*:credential_field' ), array_column( $kadence['locks'], 'key' ) );
		self::assertStringNotContainsString( 'sk_live_789', json_encode( array( $kadence['credentials'], $kadence['locks'] ) ) );

		update_option( 'ab_it_service_api_key', 'sk_live_456' );
		$entry = self::canon( 'option', 'ab_it_service_api_key' );
		self::assertNull( $entry['hash'], 'A B9 option is never hashed.' );
		self::assertSame( 'b9', $entry['status'] );
	}

	public function testAKeyOfACredentialLocksWhereverTheTextHoldsIt(): void {
		self::assertFalse( shortcode_exists( 'ab_it_outer' ) || shortcode_exists( 'ab_it_inner' ), 'Neither tag is registered.' );
		foreach ( array(
			'[[ab_it_outer] [ab_it_inner api_key="example-only"] [/ab_it_outer]]',
			'<!--  wp:paragraph {"api_key":"dummy-secret"} /-->',
			'<p>Text <!-- token=abc --></p>',
		) as $content ) {
			$result = self::canon( 'post', self::post( $content ) );
			self::assertContains( array( '*:credential_field', 'post_content' ), array_map( static fn( $l ) => array( $l['key'], $l['at'] ), $result['locks'] ), $content );
			self::assertStringNotContainsString( 'example-only', json_encode( array( $result['credentials'], $result['locks'] ) ) );
		}
	}

	public function testTheTextColumnsOfTermsMenuItemsAndCssAreUnitsOfTheCredentialCheck(): void {
		$mixed = static function ( array $result ): array {
			return array_column( $result['credentials']['mixed'], 'fields', 'unit' );
		};
		$term = wp_insert_term( 'Begriff', 'category', array( 'description' => '[acme_form api_key="sk_live_1"]' ) );
		self::assertSame( array( 'description' => array( '[shortcode:acme_form].api_key' ) ), $mixed( self::canon( 'term', $term['term_id'] ) ) );
		$menu = wp_create_nav_menu( 'Menü Zugang' );
		self::assertSame( array(), $mixed( self::canon( 'menu', $menu ) ) );
		wp_update_term( $menu, 'nav_menu', array( 'description' => '{"client_secret":"x"}' ) );
		self::assertSame( array( 'description' => array( 'client_secret' ) ), $mixed( self::canon( 'menu', $menu ) ) );
		$item = wp_update_nav_menu_item( $menu, 0, array( 'menu-item-type' => 'custom', 'menu-item-title' => 'Link', 'menu-item-url' => 'https://example.test/', 'menu-item-status' => 'publish', 'menu-item-description' => '<!-- wp:acme/box {"token":"x"} /-->' ) );
		self::assertSame( array( 'post_content' => array( '[block:acme/box].token' ) ), $mixed( self::canon( 'menu_item', $item ) ) );
		wp_update_custom_css_post( '/* [acme_css password="x"] */ body{color:red}' );
		$css = self::canon( 'custom_css', get_stylesheet() );
		self::assertSame( array( 'post_content' => array( '[shortcode:acme_css].password' ) ), $mixed( $css ) );
		self::assertContains( '*:credential_field', array_column( $css['locks'], 'key' ) );
	}

	/* ----------------------------------------------- possible reference */

	public function testAWholeNumberWithoutASchemaLocksWhereItEqualsAMovedId(): void {
		$target = self::post( '<!-- wp:paragraph --><p>Ziel</p><!-- /wp:paragraph -->' );
		$id     = self::post(
			'<!-- wp:paragraph --><p>Seite 12 von 30</p><!-- /wp:paragraph -->' . "\n" . '<!-- wp:acme/related {"post":' . $target . ',"count":3} /-->' . "\n" . '<!-- wp:heading {"level":2} --><h2>Kopf</h2><!-- /wp:heading -->' . "\n" . '<!-- wp:paragraph --><p>[contact-form-7 id="' . $target . '"]</p><!-- /wp:paragraph -->',
			array(
				'ab_it_related' => (string) $target,
				'ab_it_json'    => '{"box":{"post":' . $target . '}}',
				'ab_it_nested'  => json_encode( array( 'outer' => json_encode( array( 'target' => $target ) ) ) ),
			)
		);
		$result = self::canon( 'post', $id );
		$values = array_column( $result['possible'], 'value', 'at' );
		self::assertSame( $target, $values['post_content:acme/related.post'] );
		self::assertSame( 3, $values['post_content:acme/related.count'] );
		self::assertSame( $target, $values['post_content:core/paragraph:shortcode:contact-form-7.id'] );
		self::assertSame( $target, $values['meta:ab_it_related'] );
		self::assertSame( $target, $values['meta:ab_it_json.box.post'], 'A number in JSON in a meta value.' );
		self::assertSame( $target, $values['meta:ab_it_nested.outer.target'], 'A number in JSON in a JSON text in a meta value.' );
		self::assertCount( 6, $result['possible'], 'Not the number in the text, not the level of the core heading.' );

		// Staging id $target, live id another: locked; the same id: not.
		$locked = AB_MCP_Sync_Refs::lock_possible( $result, array( 'post' => array( $target => $target + 1000 ) ) );
		self::assertContains( '*:possible_reference', array_column( $locked['locks'], 'key' ) );
		self::assertCount( 5, $locked['possible_hits'] );
		$new = AB_MCP_Sync_Refs::lock_possible( $result, array( 'post' => array( $target => null ) ) );
		self::assertContains( '*:possible_reference', array_column( $new['locks'], 'key' ), 'An object without a live id yet.' );
		$same = AB_MCP_Sync_Refs::lock_possible( $result, array( 'post' => array( $target => $target ), 'term' => array( 3 => 3 ) ) );
		self::assertSame( array(), $same['possible_hits'] );
		$term = AB_MCP_Sync_Refs::lock_possible( $result, array( 'term' => array( 3 => 9 ) ) );
		self::assertSame( array( 'term' ), array_values( array_unique( array_column( $term['possible_hits'], 'space' ) ) ), 'Both ID spaces are asked.' );
	}

	/* --------------------------------- numbers in the fields of plugins */

	/** An attachment of A with this file in its row of meta, no file on disk. */
	private static function image( string $file, array $meta = array() ): int {
		$id = wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_title' => $file, 'post_status' => 'inherit', 'meta_input' => $meta ), $file );
		self::assertGreaterThan( 0, $id );
		return $id;
	}

	/**
	 * «klick-nummern». Prüft each field that names one object by its id, in a
	 * post and in an attachment: a strong reference in the canonical form
	 * where its target is there and fits, a plain value where it is gone, of
	 * another type or none (empty, 0, -1), a lock in another spelling; and
	 * what the writer makes of it: the id of the counterpart, 0 for one the
	 * run makes before, the lock without one or where the counterpart does
	 * not fit.
	 * Sonst: a field goes live with the number of the copy.
	 */
	public function testAFieldThatNamesAnObjectIsReadAndWrittenAsAReference(): void {
		$image  = self::image( '2026/10/eins.jpg' );
		$other  = self::image( '2026/10/zwei.jpg' );
		$page   = self::post( 'Seite.' );
		$term   = (int) wp_insert_term( 'Eins', 'category' )['term_id'];
		$second = (int) wp_insert_term( 'Zwei', 'category' )['term_id'];
		$tag    = (int) wp_insert_term( 'Marke', 'post_tag' )['term_id'];
		$fields = array(
			'rank_math_facebook_image_id'     => array( 'post', $image, $other, $page ),
			'rank_math_twitter_image_id'      => array( 'post', $image, $other, $page ),
			'_yoast_wpseo_opengraph-image-id' => array( 'post', $image, $other, $page ),
			'_yoast_wpseo_twitter-image-id'   => array( 'post', $image, $other, $page ),
			'rank_math_primary_category'      => array( 'term', $term, $second, $tag ),
			'_yoast_wpseo_primary_category'   => array( 'term', $term, $second, $tag ),
		);
		$write = static function ( string $key, string $value, array $refs, array $map, array $pending = array() ) {
			$numbers = array();
			$got     = AB_MCP_Sync_Post_Writer::number_of( $key, $value, array( 'refs' => $refs ), array(), compact( 'map', 'pending' ), $numbers );
			return array( is_wp_error( $got ) ? $got->get_error_data()['lock']['key'] : $got, isset( $numbers[ $key ]['refusal'] ) ? $numbers[ $key ]['refusal']->get_error_data()['lock']['key'] : null );
		};
		foreach ( $fields as $key => list( $space, $id, $there, $wrong ) ) {
			foreach ( array( 'post' => self::post( 'Text.' ), 'attachment' => self::image( '2026/10/' . md5( $key ) . '.jpg' ) ) as $kind => $of ) {
				$read = static function ( string $value ) use ( $kind, $of, $key ): array {
					update_post_meta( $of, $key, $value );
					$got  = self::canon( $kind, $of );
					$meta = array_column( $got['form']['meta'], 1, 0 );
					return array( $meta[ $key ], array_values( array_filter( $got['refs'], static fn( array $ref ): bool => 'meta:' . $key === $ref['at'] ) ), array_values( array_diff( array_column( $got['locks'], 'key' ), array( 'attachment:missing_file' ) ) ) );
				};
				$refs = array( array( 'space' => $space, 'id' => $id, 'at' => 'meta:' . $key, 'strength' => 'strong' ) );
				self::assertSame( array( array( '~ref' => $space, 'id' => $id ), $refs, array() ), $read( (string) $id ), "$kind $key" );
				foreach ( array( (string) $wrong, '987654', '', '0', '-1' ) as $none ) {
					self::assertSame( array( $none, array(), array() ), $read( $none ), "$kind $key: $none" );
				}
				self::assertSame( array( '*:reference_spelling' ), $read( $id . ',' . $there )[2], "$kind $key" );
			}
			self::assertSame( array( (string) $there, null ), $write( $key, (string) $id, $refs, array( $space => array( $id => $there ) ) ), $key );
			self::assertSame( array( '0', null ), $write( $key, (string) $id, $refs, array(), array( $space => array( $id => true ) ) ), $key );
			self::assertSame( array( 'post:field_unmapped', null ), $write( $key, (string) $id, $refs, array() ), $key );
			self::assertSame( array( 'post:field_unmapped', null ), $write( $key, (string) $id, $refs, array( $space => array( $id => $wrong ) ) ), $key );
			self::assertSame( array( '987654', 'post:field_unmapped' ), $write( $key, '987654', array(), array() ), $key );
			self::assertSame( array( '*:reference_spelling', null ), $write( $key, $id . ',' . $there, array(), array() ), $key );
			self::assertSame( array( '-1', null ), $write( $key, '-1', array(), array() ), $key );
		}
	}

	/**
	 * «klick-nummern». Prüft the numbers the plan keeps for a step: those of
	 * fields nobody knows that are the id of a post, an image, a term or a
	 * menu of the copy, each with its type and address, one a credential
	 * reduced without them; not an item of a menu, not a number of a field
	 * that is known, plain or never goes over.
	 * Sonst: the step does not know that a number names something new.
	 */
	public function testThePlanKeepsWhatANumberNamesOnTheCopy(): void {
		$line    = static fn( string $kind, string $ref, array $identity ): array => compact( 'kind', 'ref', 'identity' );
		$objects = AB_MCP_Sync_Field_Refs::objects(
			array(
				$line( 'post', '5', array( 'post_type' => 'page', 'post_name' => 'neu' ) ),
				$line( 'attachment', '6', array( 'post_type' => 'attachment', 'file' => '2026/10/neu.jpg' ) ),
				\AB_MCP_Sync_Proposal::reduced( $line( 'post', '7', array() ), 'credential' ),
				$line( 'term', '5', array( 'taxonomy' => 'category', 'slug' => 'neues' ) ),
				$line( 'menu', '9', array( 'taxonomy' => 'nav_menu', 'slug' => 'haupt' ) ),
				$line( 'menu_item', '11', array() ),
			),
			true
		);
		$named   = static fn( string $type, string $name ): array => compact( 'type', 'name' );
		$hits    = AB_MCP_Sync_Field_Refs::hits( array( array( 'a', '5, 6,7,9' ), array( 'b', '11,12' ), array( '_thumbnail_id', '6' ), array( 'rank_math_facebook_image_id', '6' ), array( 'rank_math_seo_score', '5' ), array( '_edit_last', '5' ) ), $objects );
		self::assertSame(
			array(
				'whole' => true,
				'at'    => array(
					'post' => array( 5 => $named( 'page', 'neu' ), 6 => $named( 'attachment', '2026/10/neu.jpg' ), 7 => $named( '', '' ) ),
					'term' => array( 5 => $named( 'category', 'neues' ), 9 => $named( 'nav_menu', 'haupt' ) ),
				),
			),
			$hits
		);
		self::assertSame( array(), AB_MCP_Sync_Field_Refs::hits( array( array( 'b', '11,12' ), array( '_thumbnail_id', '6' ), array( 'rank_math_facebook_image_id', '6' ), array( 'rank_math_seo_score', '5' ), array( '_edit_last', '5' ) ), $objects )['at'] );
	}

	/**
	 * «klick-nummern». Prüft what a number in a field nobody knows is asked,
	 * in this order: its active pair, whose object must be here still, in a
	 * status its writer writes, asked once for all numbers of a value; the
	 * object with that number here, by
	 * its type and address, an image by its file, a term by its taxonomy and
	 * slug; one without a name is never the same; with a list that is not
	 * whole a number nothing says is the same stays; a row that does not read
	 * decides nothing.
	 * Sonst: a foreign number goes live, or that of an old object stays.
	 */
	public function testANumberIsAskedByItsPairThenByTheObjectHere(): void {
		$page  = self::post( 'Seite.' );
		$name  = get_post( $page )->post_name;
		$image = self::image( '2026/10/eins.jpg' );
		$term  = (int) wp_insert_term( 'Eins', 'category' )['term_id'];
		self::assertNotSame( '', $name );
		$stays = static fn( int $n, ?array $hit, string $space = 'post', array $map = array(), bool $whole = true ): ?int => is_array( $got = AB_MCP_Sync_Field_Refs::stays( (string) $n, array( 'whole' => $whole, 'at' => null === $hit ? array() : array( $space => array( $n => array( 'type' => $hit[0], 'name' => $hit[1] ) ) ) ), $map ) ) ? count( $got ) : null;
		self::assertSame( 0, $stays( $page, array( 'page', $name ) ), 'The same old object.' );
		self::assertSame( 1, $stays( $page, array( 'page', 'anders' ) ) );
		self::assertSame( 1, $stays( $page, array( 'post', $name ) ) );
		self::assertSame( 1, $stays( $page, array( '', '' ) ), 'Held by a credential.' );
		self::assertSame( 0, $stays( $image, array( 'attachment', '2026/10/eins.jpg' ) ) );
		self::assertSame( 1, $stays( $image, array( 'attachment', '2026/10/zwei.jpg' ) ) );
		self::assertSame( 0, $stays( $term, array( 'category', 'eins' ), 'term' ) );
		self::assertSame( 1, $stays( $term, array( 'category', 'zwei' ), 'term' ) );
		self::assertSame( 1, $stays( $term, array( 'post_tag', 'eins' ), 'term' ) );
		self::assertSame( 1, $stays( $page, array( 'page', $name ), 'post', array( 'post' => array( $page => $image ) ) ), 'Its pair says another.' );
		self::assertSame( 0, $stays( $page, array( 'page', 'anders' ), 'post', array( 'post' => array( $page => $page ) ) ), 'Its pair says the same.' );
		$pairs = static fn( array $ids, string $space = 'post' ): array => array( $space => array_combine( $ids, $ids ) );
		self::assertSame( 1, $stays( 987654, array( 'attachment', '2026/10/eins.jpg' ), 'post', $pairs( array( 987654 ) ) ), 'Its pair says the same, the object is gone here.' );
		self::assertSame( 0, $stays( $term, array( 'category', 'anders' ), 'term', $pairs( array( $term ), 'term' ) ) );
		self::assertSame( 1, $stays( 987654, array( 'category', 'eins' ), 'term', $pairs( array( 987654 ), 'term' ) ) );
		self::assertSame( 1, $stays( 987654, null, 'post', $pairs( array( 987654 ) ), false ) );
		// A pair counts by itself, also where the inventory does not hold its object; that of an item of a menu names nothing a field holds.
		self::assertSame( 1, $stays( 987654, null, 'post', array( 'post' => array( 987654 => $page ) ) ) );
		self::assertSame( 0, $stays( $page, null, 'post', $pairs( array( $page ) ) ) );
		$item = (int) wp_update_nav_menu_item( (int) wp_create_nav_menu( 'Haupt' ), 0, array( 'menu-item-title' => 'Eins', 'menu-item-url' => 'https://example.org/', 'menu-item-status' => 'publish' ) );
		self::assertSame( 0, $stays( 987654, null, 'post', array( 'post' => array( 987654 => $item ) ) ) );
		// Its object here counts in a status its writer writes, and in no other.
		foreach ( array( 'publish' => 0, 'draft' => 0, 'private' => 0, 'pending' => 0, 'future' => 0, 'trash' => 1, 'auto-draft' => 1, 'inherit' => 1, 'unbekannt' => 1 ) as $status => $expected ) {
			$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_status' => $status ), array( 'ID' => $page ) );
			self::assertSame( $expected, $stays( $page, array( 'page', $name ), 'post', $pairs( array( $page ) ) ), $status );
		}
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_status' => 'publish' ), array( 'ID' => $page ) );
		foreach ( array( 'private' => 0, 'trash' => 1, 'publish' => 1, 'inherit' => 0 ) as $status => $expected ) {
			$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_status' => $status ), array( 'ID' => $image ) );
			self::assertSame( $expected, $stays( $image, array( 'attachment', '2026/10/eins.jpg' ), 'post', $pairs( array( $image ) ) ), 'An image: ' . $status );
		}
		$named = array_fill_keys( array( $page, $image, 987654, 987655 ), array( 'type' => 'attachment', 'name' => 'a' ) );
		$asked = $GLOBALS['wpdb']->num_queries;
		self::assertSame( array( 987654, 987655 ), array_column( AB_MCP_Sync_Field_Refs::stays( implode( ',', array_keys( $named ) ), array( 'whole' => true, 'at' => array( 'post' => $named ) ), $pairs( array_keys( $named ) ) ), 'id' ) );
		self::assertSame( 1, $GLOBALS['wpdb']->num_queries - $asked, 'Asked once for all of them.' );
		self::assertSame( 0, $stays( 987654, null ), 'No object of the copy.' );
		self::assertSame( 1, $stays( 987654, null, 'post', array(), false ), 'The list is not whole.' );
		self::assertSame( 0, $stays( $page, null, 'post', array( 'post' => array( $page => $page ) ), false ) );
		$draft = self::post( 'Entwurf.' );
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_name' => '' ), array( 'ID' => $draft ) );
		self::assertSame( 1, $stays( $draft, array( 'page', '' ) ), 'No address says they are the same.' );
		$unread = static fn( $sql ) => 1 === preg_match( '/^SELECT ID(,| AS id)/', (string) $sql ) ? 'SELECT ab_it_unread' : $sql;
		$quiet  = $GLOBALS['wpdb']->suppress_errors( true );
		add_filter( 'query', $unread );
		$got = array( $stays( $page, array( 'page', $name ) ), $stays( $page, array( 'page', $name ), 'post', $pairs( array( $page ) ) ) );
		remove_filter( 'query', $unread );
		$GLOBALS['wpdb']->suppress_errors( $quiet );
		self::assertSame( array( null, null ), $got );
	}

	/* ----------------------------------------------------------- object */

	public function testAValueWithAnObjectLocksAndNoClassIsMade(): void {
		global $wpdb;
		$id = self::post( '<!-- wp:paragraph --><p>x</p><!-- /wp:paragraph -->' );
		$wpdb->insert(
			$wpdb->postmeta,
			array(
				'post_id'    => $id,
				'meta_key'   => 'ab_it_object',
				'meta_value' => 'O:21:"AB_IT_Canon_Exploding":1:{s:1:"a";i:1;}',
			)
		);
		$wpdb->insert(
			$wpdb->postmeta,
			array(
				'post_id'    => $id,
				'meta_key'   => 'ab_it_reference',
				'meta_value' => 'a:2:{i:0;a:1:{i:0;i:1;}i:1;R:2;}',
			)
		);
		wp_cache_delete( $id, 'post_meta' );
		$result = self::canon( 'post', $id );
		self::assertFalse( class_exists( 'AB_IT_Canon_Exploding', false ) );
		self::assertSame( array( 'meta:ab_it_object', 'meta:ab_it_reference' ), array_column( array_filter( $result['locks'], static fn( $l ) => '*:php_object' === $l['key'] ), 'at' ), 'The rows.' );
	}

	/* ------------------------------------- no object made on the way */

	public function testNoStoredObjectIsMadeOnTheWayItLocksInstead(): void {
		global $wpdb;
		SyncWakeupProbe::$woken = 0;
		$payload                = serialize( new SyncWakeupProbe() );
		$id                     = self::post( '<!-- wp:paragraph --><p>x</p><!-- /wp:paragraph -->' );
		// A marker WordPress reads through get_post_meta(), holding an object.
		$wpdb->insert( $wpdb->postmeta, array( 'post_id' => $id, 'meta_key' => '_elementor_edit_mode', 'meta_value' => $payload ) );
		$wpdb->insert( $wpdb->options, array( 'option_name' => 'ab_it_object_option', 'option_value' => $payload, 'autoload' => 'off' ) );
		wp_cache_delete( $id, 'post_meta' );
		wp_cache_delete( 'notoptions', 'options' );

		$result = self::canon( 'post', $id );
		self::assertSame( 0, SyncWakeupProbe::$woken, 'The canonical form of the post made no object.' );
		self::assertContains( 'meta:_elementor_edit_mode', array_column( array_filter( $result['locks'], static fn( $l ) => '*:php_object' === $l['key'] ), 'at' ), 'The marker holds an object: locked.' );
		self::assertSame( array( 'elementor' ), self::builders( $result ), 'An object is set, as get_post_meta() would read it: the marker counts.' );

		$class = AB_MCP_Sync_Option_Schema::classify( 'ab_it_object_option' );
		self::assertSame( 0, SyncWakeupProbe::$woken, 'Classifying the option made no object.' );
		self::assertSame( 'unclassified', $class['status'] );
		$option = self::canon( 'option', 'ab_it_object_option' );
		self::assertContains( '*:php_object', array_column( $option['locks'], 'key' ) );
		AB_MCP_Sync_Inventory::run( AB_MCP_Sync_Inventory::source( AB_MCP_IT_Sync_Steps::addresses() ) );
		self::assertSame( 0, SyncWakeupProbe::$woken, 'The whole inventory made no object.' );

		// The way WordPress reads it would have made one.
		get_post_meta( $id, '_elementor_edit_mode', true );
		self::assertSame( 1, SyncWakeupProbe::$woken, 'The probe counts.' );
	}

	/* --------------------------------------------------------- the net */

	public function testTheNetLocksAHiddenReferenceInEveryUnit(): void {
		// The net over the raw value (AB_MCP_Sync_Net; Thomas, 04.11.2026)
		// runs at the end of every unit a kind canonicalizes: an address with
		// an id no reader read (a data: document beside a link read, Codex
		// round 21 A-2; a short link in prose, base64, a string of CSS) locks
		// the object at the unit.
		$hidden = base64_encode( '{"src":"/?p=12"}' );
		$net    = static function ( array $result ): array {
			$out = array();
			foreach ( $result['locks'] as $lock ) {
				if ( '*:unread_reference' === $lock['key'] ) {
					$out[] = $lock['at'];
				}
			}
			sort( $out );
			return $out;
		};
		$page = wp_insert_post(
			array(
				'post_title'   => 'Siehe index.php?p=12',
				'post_content' => '<!-- wp:html --><a href="/?p=12">normal</a><a data-fancybox data-type="iframe" data-options="data:text/html;base64,' . base64_encode( '<a href="' . AB_MCP_IT_Sites::url( 'a' ) . '/?p=13">target</a>' ) . '">open</a><!-- /wp:html -->',
				'post_status'  => 'publish',
				'post_type'    => 'page',
			),
			true
		);
		self::assertIsInt( $page );
		add_post_meta( $page, 'acme_hidden', $hidden );
		// In a leaf of a serialized value, a data: address in UTF-16 the raw
		// text does not take out (its quotes end the address after " x";
		// Codex round 1 of branch 11b, the cause of A2): locked in the leaf.
		add_post_meta( $page, 'acme_leaf', array( 'text' => 'data:text/plain;charset=utf-16le;base64,' . base64_encode( mb_convert_encoding( '<a href="/?p=12">Regeln</a>', 'UTF-16LE', 'UTF-8' ) ) . ' x' ) );
		self::assertSame( array( 'meta:acme_hidden:net:raw/base64', 'meta:acme_leaf:net:php.0:raw/data', 'post_content:net:raw/data', 'post_title:net:raw' ), $net( self::canon( 'post', $page ) ) );

		$term = wp_insert_term( 'Versteckt', 'category', array( 'description' => 'Hinweis ' . $hidden ) );
		self::assertSame( array( 'description:net:raw/base64' ), $net( self::canon( 'term', $term['term_id'] ) ) );

		$menu = wp_create_nav_menu( 'Netz' );
		$item = wp_update_nav_menu_item( $menu, 0, array( 'menu-item-type' => 'custom', 'menu-item-title' => 'Siehe index.php?p=12', 'menu-item-url' => 'https://example.test/', 'menu-item-status' => 'publish', 'menu-item-description' => $hidden ) );
		self::assertSame( array( 'post_content:net:raw/base64', 'post_title:net:raw' ), $net( self::canon( 'menu_item', $item ) ) );

		update_option( 'widget_acme_box', array( 4 => array( 'text' => $hidden ), '_multiwidget' => 1 ) );
		update_option( 'sidebars_widgets', array( 'wp_inactive_widgets' => array(), 'sidebar-1' => array( 'acme_box-4' ), 'array_version' => 3 ) );
		self::assertSame( array( 'widget:acme_box-4:net:raw/base64' ), $net( self::canon( 'widget_area', 'sidebar-1' ) ) );

		wp_update_custom_css_post( '.x{--bild:"/?attachment_id=12";background-image:image-set(var(--bild) 1x)}' );
		self::assertSame( array( 'css:net:raw' ), $net( self::canon( 'custom_css', get_stylesheet() ) ) );

		update_option( 'acme_hidden', $hidden );
		$option = self::canon( 'option', 'acme_hidden' );
		self::assertSame( array( 'option_value:net:raw/base64' ), $net( $option ) );
		self::assertContains( 'option:unclassified', array_column( $option['locks'], 'key' ), 'The lock of the table stands beside it.' );

		set_theme_mod( 'acme_mod', $hidden );
		self::assertSame( array( 'theme_mod:acme_mod:net:raw/base64' ), $net( self::canon( 'theme_mod', get_stylesheet() . '/acme_mod' ) ) );

		// What the readers read as well is free of the net: the counts are equal.
		$read = wp_insert_post(
			array(
				'post_title'   => 'Gelesen',
				'post_content' => '<!-- wp:paragraph --><p><a href="/?p=12">Link</a> und <a href="' . AB_MCP_IT_Sites::url( 'a' ) . '/?page_id=13">Seite</a></p><!-- /wp:paragraph -->',
				'post_status'  => 'publish',
				'post_type'    => 'page',
			),
			true
		);
		self::assertIsInt( $read );
		$result = self::canon( 'post', $read );
		self::assertSame( array(), $net( $result ) );
		self::assertSame( array( 12, 13 ), array_column( array_filter( $result['refs'], static fn( $r ) => 'post' === $r['space'] ), 'id' ) );
	}

	/* ------------------------------------------------ menu and widgets */

	public function testMenusTheirItemsAndAWidgetAreaReadByTheirSchemas(): void {
		$page = self::post( '<!-- wp:paragraph --><p>Ziel</p><!-- /wp:paragraph -->' );
		$cat  = wp_insert_term( 'Menükategorie', 'category' );
		$menu = wp_create_nav_menu( 'Haupt' );
		$top  = wp_update_nav_menu_item( $menu, 0, array( 'menu-item-type' => 'post_type', 'menu-item-object' => 'page', 'menu-item-object-id' => $page, 'menu-item-status' => 'publish' ) );
		$sub  = wp_update_nav_menu_item( $menu, 0, array( 'menu-item-type' => 'taxonomy', 'menu-item-object' => 'category', 'menu-item-object-id' => $cat['term_id'], 'menu-item-parent-id' => $top, 'menu-item-status' => 'publish' ) );
		$link = wp_update_nav_menu_item( $menu, 0, array( 'menu-item-type' => 'custom', 'menu-item-title' => 'Kontakt', 'menu-item-url' => AB_MCP_IT_Sites::url( 'a' ) . '/kontakt/', 'menu-item-status' => 'publish' ) );
		set_theme_mod( 'nav_menu_locations', array( 'primary' => $menu, 'footer' => $menu ) );

		$m = self::canon( 'menu', $menu );
		self::assertSame( 'menu', $m['kind'] );
		self::assertSame( array( '~set' => array( 'primary', 'footer' ) ), $m['form']['locations'] );

		$refs = static function ( array $result ): array {
			$out = array();
			foreach ( $result['refs'] as $ref ) {
				$out[ $ref['at'] ] = $ref['space'] . ':' . $ref['id'];
			}
			return $out;
		};
		self::assertSame( array( 'menu' => 'term:' . $menu, 'meta:_menu_item_object_id' => 'post:' . $page ), $refs( self::canon( 'menu_item', $top ) ) );
		self::assertSame( array( 'menu' => 'term:' . $menu, 'meta:_menu_item_menu_item_parent' => 'post:' . $top, 'meta:_menu_item_object_id' => 'term:' . $cat['term_id'] ), $refs( self::canon( 'menu_item', $sub ) ) );
		$custom = self::canon( 'menu_item', $link );
		$meta   = array_column( $custom['form']['meta'], 1, 0 );
		self::assertSame( array( '~ref' => 'self' ), $meta['_menu_item_object_id'], 'A custom link names itself.' );
		self::assertSame( array( '~s' => array( array( '~addr' => 'plain' ), '/kontakt/' ) ), $meta['_menu_item_url'] );
		self::assertSame( array(), $custom['possible'] );

		// A widget area with a core widget that names a menu and one that
		// names an image.
		$image = wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_title' => 'Bild', 'post_status' => 'inherit' ), 'bild.jpg' );
		update_option( 'widget_nav_menu', array( 3 => array( 'title' => 'Menü', 'nav_menu' => $menu ), '_multiwidget' => 1 ) );
		update_option( 'widget_media_image', array( 2 => array( 'attachment_id' => $image, 'url' => AB_MCP_IT_Sites::url( 'a' ) . '/wp-content/uploads/bild.jpg', 'width' => 300 ), '_multiwidget' => 1 ) );
		update_option( 'widget_acme_box', array( 4 => array( 'post' => $page ), '_multiwidget' => 1 ) );
		update_option( 'sidebars_widgets', array( 'wp_inactive_widgets' => array(), 'sidebar-1' => array( 'nav_menu-3', 'media_image-2', 'acme_box-4' ), 'array_version' => 3 ) );
		$area = self::canon( 'widget_area', 'sidebar-1' );
		self::assertSame( array( 'widget:nav_menu-3.nav_menu' => 'term:' . $menu, 'widget:media_image-2.attachment_id' => 'post:' . $image ), $refs( $area ) );
		self::assertSame( array( array( 'value' => $page, 'at' => 'widget:acme_box-4.post' ) ), $area['possible'], 'Only the widget of no schema has possible references; width is a plain number of the core widget.' );
		self::assertSame( array( 'nav_menu', 'media_image', 'acme_box' ), array_column( $area['form']['instances'], 'base' ) );
	}

	public function testTheAddressOfACustomMenuItemNamesItsId(): void {
		// Codex, round 9: _menu_item_url "/?p=<id>" opens that post.
		$page = self::post( '<!-- wp:paragraph --><p>Ziel</p><!-- /wp:paragraph -->' );
		$menu = wp_create_nav_menu( 'Kurzlinks' );
		$root = wp_update_nav_menu_item( $menu, 0, array( 'menu-item-type' => 'custom', 'menu-item-title' => 'Beitrag', 'menu-item-url' => '/?p=' . $page, 'menu-item-status' => 'publish' ) );
		$item = self::canon( 'menu_item', $root );
		self::assertContains( array( 'post', $page, 'meta:_menu_item_url?p' ), array_map( static fn( $r ) => array( $r['space'], $r['id'], $r['at'] ), $item['refs'] ) );
		self::assertSame( array(), $item['locks'] );
		// Relative to the page: it locks.
		$page_rel = wp_update_nav_menu_item( $menu, 0, array( 'menu-item-type' => 'custom', 'menu-item-title' => 'Hier', 'menu-item-url' => '?p=' . $page, 'menu-item-status' => 'publish' ) );
		self::assertContains( array( '*:reference_spelling', 'meta:_menu_item_url?p' ), array_map( static fn( $l ) => array( $l['key'], $l['at'] ), self::canon( 'menu_item', $page_rel )['locks'] ) );
	}

	public function testThePermalinksAndTheOwnAddressesOfTheSiteDecide(): void {
		global $wp_rewrite;
		// This site resolves its paths (url_to_postid()) under the structure
		// "Numeric", and knows its own address.
		$wp_rewrite->set_permalink_structure( '/archives/%post_id%' );
		$wp_rewrite->flush_rules( false );
		// A post: under /archives/%post_id% the core resolves posts, not pages.
		$target = wp_insert_post( array( 'post_title' => 'Ziel', 'post_status' => 'publish', 'post_type' => 'post' ), true );
		self::assertIsInt( $target );
		$page   = self::post( '<!-- wp:paragraph --><p><a href="' . AB_MCP_IT_Sites::url( 'a' ) . '/archives/' . $target . '">x</a> <a href="' . AB_MCP_IT_Sites::url( 'b' ) . '/?p=5">y</a></p><!-- /wp:paragraph -->' );
		$result = self::canon( 'post', $page );
		self::assertContains( $target, array_column( array_filter( $result['refs'], static fn( $r ) => 'post' === $r['space'] ), 'id' ), 'The id of the own permalink.' );
		$spelling = array_column( array_filter( $result['locks'], static fn( $l ) => '*:reference_spelling' === $l['key'] ), 'at' );
		self::assertCount( 1, $spelling, 'The id of an address of the other site: ' . implode( ', ', $spelling ) );
		self::assertStringEndsWith( '?p', $spelling[0] );
		AB_MCP_IT_Sites::reset( 'a' );
		$wp_rewrite->init();
	}

	public function testAnIdOfARowInAnotherSpellingLocks(): void {
		// (int) and absint() read 12 from each; only 12 is rewritten.
		$locks = static function ( array $result ): array {
			$out = array();
			foreach ( $result['locks'] as $lock ) {
				if ( '*:reference_spelling' === $lock['key'] ) {
					$out[] = $lock['at'];
				}
			}
			return $out;
		};
		$page = self::post( '<!-- wp:paragraph --><p>Bild</p><!-- /wp:paragraph -->', array( '_thumbnail_id' => '012' ) );
		self::assertSame( array( 'meta:_thumbnail_id' ), $locks( self::canon( 'post', $page ) ) );

		$menu = wp_create_nav_menu( 'Positionen' );
		set_theme_mod( 'nav_menu_locations', array( 'primary' => '0' . $menu ) );
		self::assertSame( array( 'locations.primary' ), $locks( self::canon( 'menu', $menu ) ) );

		update_option( 'widget_media_image', array( 2 => array( 'attachment_id' => (float) $page ), '_multiwidget' => 1 ) );
		update_option( 'widget_pages', array( 5 => array( 'title' => 'Seiten', 'exclude' => '7, 1e1' ), '_multiwidget' => 1 ) );
		update_option( 'sidebars_widgets', array( 'wp_inactive_widgets' => array(), 'sidebar-1' => array( 'media_image-2', 'pages-5' ), 'array_version' => 3 ) );
		self::assertSame( array( 'widget:media_image-2.attachment_id', 'widget:pages-5.exclude' ), $locks( self::canon( 'widget_area', 'sidebar-1' ) ) );

		// In the spelling of an id nothing locks.
		update_post_meta( $page, '_thumbnail_id', '12' );
		set_theme_mod( 'nav_menu_locations', array( 'primary' => $menu ) );
		update_option( 'widget_media_image', array( 2 => array( 'attachment_id' => $page ), '_multiwidget' => 1 ) );
		update_option( 'widget_pages', array( 5 => array( 'title' => 'Seiten', 'exclude' => '7, 10' ), '_multiwidget' => 1 ) );
		self::assertSame( array(), $locks( self::canon( 'post', $page ) ) );
		self::assertSame( array(), $locks( self::canon( 'menu', $menu ) ) );
		self::assertSame( array(), $locks( self::canon( 'widget_area', 'sidebar-1' ) ) );
	}

	/* ------------------------------------------- types of the table */

	public function testAPostTypeOfAPluginIsListedWithItsLock(): void {
		global $wpdb;
		$wpdb->insert( $wpdb->posts, array( 'post_type' => 'acme_product', 'post_title' => 'Produkt', 'post_status' => 'publish', 'post_name' => 'produkt', 'post_content' => '', 'post_excerpt' => '', 'to_ping' => '', 'pinged' => '', 'post_content_filtered' => '' ) );
		$id      = (int) $wpdb->insert_id;
		$result  = self::canon( 'post', $id );
		$by_type = array_values( array_filter( $result['locks'], static fn( $l ) => 'type' === $l['at'] ) );
		self::assertSame( 'post_type:*', $by_type[0]['key'] );
		self::assertSame( 'Z8d', $by_type[0]['stage'] );
		$all = AB_MCP_Sync_Inventory::run( AB_MCP_Sync_Inventory::source( AB_MCP_IT_Sync_Steps::addresses() ) );
		$hit = array_values( array_filter( $all['objects'], static fn( $o ) => 'post' === $o['kind'] && (string) $id === $o['ref'] ) );
		self::assertCount( 1, $hit, 'Listed for the report, with its hash.' );
		self::assertSame( 'locked', $hit[0]['status'] );
		self::assertNotNull( $hit[0]['hash'] );
	}

	public function testTheAdditionalCssOfAStylesheetIsItsObject(): void {
		$post = wp_update_custom_css_post( 'body{background:url(' . AB_MCP_IT_Sites::url( 'a' ) . '/bg.png)}' );
		self::assertInstanceOf( \WP_Post::class, $post );
		$stylesheet = get_stylesheet();
		$all        = AB_MCP_Sync_Inventory::run( AB_MCP_Sync_Inventory::source( AB_MCP_IT_Sync_Steps::addresses() ) );
		$css        = array_values( array_filter( $all['objects'], static fn( $o ) => 'custom_css' === $o['kind'] ) );
		self::assertCount( 1, $css );
		self::assertSame( $stylesheet, $css[0]['ref'], 'Its identity is the stylesheet the theme mods name it for.' );
		self::assertSame( array( 'stylesheet' => $stylesheet, 'post' => $post->ID, 'linked' => true ), $css[0]['identity'] );
		$form = self::canon( 'custom_css', $stylesheet )['form'];
		self::assertSame( array( '~s' => array( 'body{background:url(', array( '~addr' => 'plain' ), '/bg.png)}' ) ), $form['css'] );
		self::assertNotContains( 'post:' . $post->ID, array_map( static fn( $o ) => $o['kind'] . ':' . $o['ref'], $all['objects'] ), 'Not a post of the post kind.' );
		// A CSS post the theme mods do not name keeps its id in the ref.
		set_theme_mod( 'custom_css_post_id', -1 );
		$again = self::canon( 'custom_css', $stylesheet . '@' . $post->ID );
		self::assertSame( $stylesheet . '@' . $post->ID, $again['ref'] );
		self::assertInstanceOf( \WP_Error::class, self::canonical( 'custom_css', $stylesheet ), 'The stylesheet names no CSS while the theme mods name none.' );
	}
}
