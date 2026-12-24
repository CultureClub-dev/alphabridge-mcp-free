<?php
/**
 * Which pages of the free Elementor the takeover brings
 * (AB_MCP_Sync_Elementor, asked by AB_MCP_Sync_Builder_Lock): only what the
 * stored rows say, without Elementor loaded, by closed lists. What stands on
 * no list stays on the copy, and the lock says why in its at. The pages are
 * stored as Elementor stores them (fixtures/builders/elementor, 4.3.3; the
 * keys of an element as Element_Base::get_raw_data() of 4.4.4 writes them).
 * A widget with HTML needs the reader of WordPress: PutLiveElementorTest.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Builders;
use AB_MCP_Sync_Builder_Lock;
use AB_MCP_Sync_Canon;
use AB_MCP_Sync_Elementor;
use AB_MCP_Sync_Refs;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/sync/class-sync-builder-lock.php';

final class SyncElementorTest extends TestCase {

	/** @var mixed */
	private $saved;

	protected function setUp(): void {
		ab_test_reset();
		AB_MCP_Builders::reset();
		// No database and no Elementor: only the rows it is given.
		$this->saved     = $GLOBALS['wpdb'] ?? null;
		$GLOBALS['wpdb'] = null;
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb'] = $this->saved;
		AB_MCP_Builders::reset();
	}

	/* ------------------------------------------------------------ helpers */

	/** The rows of a page as AB_MCP_Sync_Rows::meta() gives them; a list of values is several rows of one key. */
	private static function rows( array $meta ): array {
		$out = array();
		$id  = 1;
		foreach ( $meta as $key => $values ) {
			foreach ( (array) $values as $value ) {
				$out[] = array(
					'meta_id' => $id++,
					'key'     => (string) $key,
					'value'   => (string) $value,
				);
			}
		}
		return $out;
	}

	/** The fields of a page built with Elementor: its tree, and others (null: without the field). */
	private static function page( $tree, array $more = array() ): array {
		return array_filter(
			$more + array(
				'_elementor_edit_mode'     => 'builder',
				'_elementor_template_type' => 'wp-page',
				'_elementor_version'       => '4.4.4',
				'_elementor_data'          => is_string( $tree ) ? $tree : (string) json_encode( $tree ),
			),
			static fn( $value ): bool => null !== $value
		);
	}

	/** A widget as the free Elementor stores it. */
	private static function widget( string $type, array $settings = array(), array $more = array() ): array {
		return $more + array(
			'id'         => 'a1b2c3d',
			'elType'     => 'widget',
			'settings'   => $settings,
			'elements'   => array(),
			'widgetType' => $type,
		);
	}

	/** Elements in a container. */
	private static function tree( array ...$elements ): array {
		return array(
			array(
				'id'       => 'c0ffee1',
				'elType'   => 'container',
				'settings' => array( 'background_background' => 'classic' ),
				'elements' => $elements,
				'isInner'  => false,
			),
		);
	}

	/** A tree of so many lists and objects inside one another. */
	private static function nested( int $levels ): string {
		$in = 'null';
		// The list, the element and its settings are the first three.
		for ( $i = 3; $i < $levels; $i++ ) {
			$in = '[' . $in . ']';
		}
		return '[{"id":"a","elType":"widget","widgetType":"heading","settings":{"x":' . $in . '}}]';
	}

	/** Why a page stays, as the locks of its line say it: each its key and its at. */
	private static function locks( array $meta, string $content = 'Text.' ): array {
		$acc = AB_MCP_Sync_Canon::acc();
		AB_MCP_Sync_Builder_Lock::note( $acc, array( 'post_content' => $content ), self::rows( $meta ) );
		return array_map( static fn( array $lock ): string => $lock['key'] . ' ' . $lock['at'], $acc['locks'] );
	}

	/* ------------------------------------------------------ what goes live */

	public static function goes(): array {
		$saved = json_decode( (string) file_get_contents( __DIR__ . '/fixtures/builders/elementor/klassisch.json' ), true )['meta'];
		$image = array( 'image' => array( 'url' => 'https://example.test/a.jpg', 'id' => 12 ) );
		$with  = static fn( array $settings ): array => self::page( self::tree( self::widget( 'heading', $settings ) ) );
		$more  = static fn( array $fields ): array => self::page( self::tree( self::widget( 'heading' ) ), $fields );
		$made  = array( '_elementor_css', '_elementor_element_cache', '_elementor_page_assets', '_elementor_markdown_cache', '_elementor_controls_usage', '_elementor_data_last_editor', '_elementor_used_global_class', '_elementor_used_global_class_preview', '_elementor_global_class_usage_indexed', '_elementor_global_class_usage_indexed_preview', '_elementor_agents_inline_cache', '_elementor_migrations_state', '_elementor_migrations_state_x', '_elementor_oembed_cache', '_elementor_import_session_id' );
		$out   = array(
			'a page as Elementor saved it'            => array( $saved + array( '_elementor_edit_mode' => 'builder' ) ),
			'a heading and an image'                  => array( self::page( self::tree( self::widget( 'heading', array( 'title' => 'Hallo' ) ), self::widget( 'image', $image ) ) ) ),
			'the kind of a post'                      => array( $more( array( '_elementor_template_type' => 'wp-post' ) ) ),
			'no kind stored'                          => array( $more( array( '_elementor_template_type' => null ) ) ),
			'an empty kind'                           => array( $more( array( '_elementor_template_type' => '' ) ) ),
			'global colours: the kit has to be equal' => array( $with( array( '__globals__' => array( 'title_color' => 'globals/colors?id=primary' ) ) ) ),
			'no dynamic value, no CSS, no Pro'        => array( self::page( self::tree( self::widget( 'heading', array( '__dynamic__' => array(), 'custom_css' => '' ) ) ), array( '_elementor_pro_version' => '' ) ) ),
			'settings of the page'                    => array( $more( array( '_elementor_page_settings' => serialize( array( 'hide_title' => 'yes' ) ) ) ) ),
			'empty settings of the page'              => array( $more( array( '_elementor_page_settings' => 'a:0:{}' ) ) ),
			'a tag Elementor offers, no attributes'   => array( $with( array( 'header_size' => 'h3', 'html_tag' => '', 'link' => array( 'url' => 'https://example.test', 'custom_attributes' => '' ) ) ) ),
			'another spelling that loses nothing'     => array( self::page( '[ {"id": "a", "elType": "container", "settings": {"x": "\\u00fc/\\"", "y": 1.5}} ]' ) ),
			'an element the person locked'            => array( self::page( self::tree( self::widget( 'heading', array(), array( 'isLocked' => true ) ) ) ) ),
			'an element without its empty keys'       => array( self::page( array( array( 'id' => 'a', 'elType' => 'widget', 'widgetType' => 'heading' ) ) ) ),
			'what Elementor makes by itself'          => array( $more( array_fill_keys( $made, '1' ) ) ),
			'a text about JavaScript'                 => array( $with( array( 'title' => 'JavaScript: eine Einführung', 'link' => array( 'url' => 'https://example.test/?q=javascript:x' ) ) ) ),
			'fields of others'                        => array( $more( array( '_yoast_wpseo_title' => 'x', 'elementor_x' => 'y' ) ) ),
			'64 levels'                               => array( self::page( self::nested( 64 ) ) ),
		);
		foreach ( array( 'section', 'column', 'container' ) as $type ) {
			$out[ 'the element ' . $type ] = array( self::page( array( array( 'id' => 'a', 'elType' => $type, 'settings' => array(), 'elements' => array(), 'isInner' => true ) ) ) );
		}
		foreach ( array( 'heading', 'text-editor', 'image', 'button', 'image-box', 'image-gallery', 'image-carousel', 'divider', 'spacer', 'icon', 'icon-box', 'icon-list', 'star-rating', 'rating', 'counter', 'progress', 'testimonial', 'tabs', 'accordion', 'toggle', 'social-icons', 'alert', 'video', 'audio', 'google_maps', 'menu-anchor', 'text-path', 'html' ) as $type ) {
			$out[ 'the widget ' . $type ] = array( self::page( self::tree( self::widget( $type ) ) ) );
		}
		return $out;
	}

	#[DataProvider( 'goes' )]
	public function testAPageOfElementsOnTheListGoes( array $meta ): void {
		self::assertSame( array(), self::locks( $meta ) );
	}

	/** Trees that are empty to Elementor, which then shows post_content (own_data_shown() of the adapter). */
	public static function emptied(): array {
		return array(
			'opened in Elementor, never saved' => array( null ),
			'an empty text'                    => array( '' ),
			'an empty list'                    => array( '[]' ),
		);
	}

	#[DataProvider( 'emptied' )]
	public function testAPageWithAnEmptyTreeIsAnOrdinaryPageOnlyWhereItsContentsStandInPostContent( ?string $tree ): void {
		$page = self::page( '', array( '_elementor_data' => $tree ) );
		self::assertSame( array(), self::locks( $page, '<!-- wp:paragraph --><p>Im Block-Editor.</p><!-- /wp:paragraph -->' ) );
		self::assertSame( array( 'post:builder builder:elementor:empty' ), self::locks( $page, " \n" ) );
	}

	/* ------------------------------------------- what stays, with its why */

	public static function stays(): array {
		$with = static fn( array $settings ): array => self::page( self::tree( self::widget( 'heading', $settings ) ) );
		$more = static fn( array $fields ): array => self::page( self::tree( self::widget( 'heading' ) ), $fields );
		$out  = array(
			'a landing page'                      => array( $more( array( '_elementor_template_type' => 'landing-page' ) ), 'kind:landing-page' ),
			'a kind that is no name'              => array( $more( array( '_elementor_template_type' => "x y\n" ) ), 'kind:?' ),
			'a landing page with an empty tree'   => array( self::page( '[]', array( '_elementor_template_type' => 'landing-page' ) ), 'kind:landing-page' ),
			'saved with Pro'                      => array( $more( array( '_elementor_pro_version' => '3.30.0' ) ), 'pro' ),
			'saved with Pro, in a second row'     => array( $more( array( '_elementor_pro_version' => array( '', '3.30.0' ) ) ), 'pro' ),
			'attributes of its own at a link'     => array( $with( array( 'link' => array( 'url' => 'https://example.test', 'custom_attributes' => 'data-x|1' ) ) ), 'attributes' ),
			'the same in an entry'                => array( self::page( self::tree( self::widget( 'icon-list', array( 'icon_list' => array( array( '_id' => 'x', 'link' => array( 'url' => '', 'custom_attributes' => 'style|x' ) ) ) ) ) ) ), 'attributes' ),
			'attributes of its own at an element' => array( $with( array( '_attributes' => 'data-x|1' ) ), 'attributes' ),
			'a tag Elementor does not offer'      => array( $with( array( 'header_size' => 'script' ) ), 'tag' ),
			'the same in the settings of a box'   => array( self::page( array( array( 'id' => 'a', 'elType' => 'container', 'settings' => array( 'html_tag' => 'iframe' ) ) ) ), 'tag' ),
			'a number another spelling loses'     => array( self::page( '[{"id":"a","elType":"container","settings":{"x":1.0}}]' ), 'json' ),
			'a setting stored twice'              => array( self::page( '[{"id":"a","elType":"container","settings":{"x":"1","x":"2"}}]' ), 'json' ),
			'a field nobody knows'                => array( $more( array( '_elementor_conditions' => 'x' ) ), 'field:_elementor_conditions' ),
			'a field that begins as a known one'  => array( $more( array( '_elementor_css_x' => 'x' ) ), 'field:_elementor_css_x' ),
			'two rows of the tree'                => array( $more( array( '_elementor_data' => array( '[]', '[]' ) ) ), 'rows:_elementor_data' ),
			'two rows of the settings'            => array( $more( array( '_elementor_page_settings' => array( 'a:0:{}', 'a:0:{}' ) ) ), 'rows:_elementor_page_settings' ),
			'a tree with a key no object has'     => array( self::page( '[{"id":"a","elType":"container","settings":{"\\u0000a":1}}]' ), 'data' ),
			'a tree cut off'                      => array( self::page( '[{"id":"a"' ), 'data' ),
			'a tree that is no list'              => array( self::page( '{"id":"a","elType":"container"}' ), 'data' ),
			'a tree that is a text'               => array( self::page( '"[]"' ), 'data' ),
			'a tree that is a number'             => array( self::page( '0' ), 'data' ),
			'a tree serialized'                   => array( self::page( 'a:0:{}' ), 'data' ),
			'65 levels'                           => array( self::page( self::nested( 65 ) ), 'data' ),
			'an element that is a text'           => array( self::page( '["container"]' ), 'data' ),
			'elements that are a text'            => array( self::page( array( array( 'id' => 'a', 'elType' => 'container', 'elements' => 'x' ) ) ), 'data' ),
			'settings that are a text'            => array( self::page( array( array( 'id' => 'a', 'elType' => 'container', 'settings' => 'x' ) ) ), 'data' ),
			'an element without a type'           => array( self::page( array( array( 'id' => 'a' ) ) ), 'type:?' ),
			'a type that is no text'              => array( self::page( array( array( 'id' => 'a', 'elType' => array( 'container' ) ) ) ), 'type:?' ),
			'a widget as a structure'             => array( self::page( array( array( 'id' => 'a', 'elType' => 'heading' ) ) ), 'type:heading' ),
			'a structure as a widget'             => array( self::page( self::tree( self::widget( 'container' ) ) ), 'type:container' ),
			'a widget without its type'           => array( self::page( array( array( 'id' => 'a', 'elType' => 'widget' ) ) ), 'type:?' ),
			'deep in the page'                    => array( self::page( self::tree( self::widget( 'heading' ), self::tree( self::widget( 'sidebar' ) )[0] ) ), 'type:sidebar' ),
			'a template named at an element'      => array( self::page( self::tree( self::widget( 'heading', array(), array( 'templateID' => 7 ) ) ) ), 'part:templateID' ),
			'a dynamic value'                     => array( $with( array( '__dynamic__' => array( 'title' => '[elementor-tag id="" name="post-title"]' ) ) ), 'dynamic' ),
			'a dynamic value in an entry'         => array( self::page( self::tree( self::widget( 'icon-list', array( 'icon_list' => array( array( '_id' => 'x', '__dynamic__' => array( 'text' => 'x' ) ) ) ) ) ) ), 'dynamic' ),
			'a dynamic value of the page'         => array( $more( array( '_elementor_page_settings' => serialize( array( '__dynamic__' => array( 'background_image' => 'x' ) ) ) ) ), 'dynamic' ),
			'CSS of its own at an element'        => array( $with( array( 'custom_css' => 'selector{color:red}' ) ), 'custom_css' ),
			'CSS of its own at the page'          => array( $more( array( '_elementor_page_settings' => serialize( array( 'custom_css' => 'body{color:red}' ) ) ) ), 'custom_css' ),
			'settings of the page as a text'      => array( $more( array( '_elementor_page_settings' => '{"a":1}' ) ), 'settings' ),
			'settings of the page with an object' => array( $more( array( '_elementor_page_settings' => 'O:8:"stdClass":0:{}' ) ), 'settings' ),
			'a typed value in a widget of before' => array( $with( array( 'title' => array( '$$type' => 'string', 'value' => 'x' ) ) ), 'value:string' ),
			'HTML that is no text'                => array( self::page( self::tree( self::widget( 'html', array( 'html' => array( 'x' ) ) ) ) ), 'html' ),
			'the mode an object'                  => array( $more( array( '_elementor_edit_mode' => 'O:8:"stdClass":0:{}' ) ), 'mode' ),
		);
		// As the browser reads an address, whatever Elementor makes of it as it shows it.
		foreach ( array( 'javascript:alert(1)', " \n JavaScript:alert(1)", "java\tscript:alert(1)", "java\nscri\rpt:alert(1)", "\x01javascript:alert(1)", 'javascript&#58;alert(1)', 'java&Tab;script:alert(1)', 'VBScript:x', 'data:text/html,<b>x</b>', ' data:text/html;base64,PGI+' ) as $i => $address ) {
			$out[ "an address that runs, $i" ]         = array( $with( array( 'link' => array( 'url' => $address, 'is_external' => '' ) ) ), 'address' );
			$out[ "an address that runs, $i, deeper" ] = array( self::page( self::tree( self::widget( 'icon-list', array( 'icon_list' => array( array( '_id' => 'x', 'link' => array( 'url' => $address ) ) ) ) ) ) ), 'address' );
		}
		$out['an image stored in its field']              = array( self::page( self::tree( self::widget( 'image', array( 'image' => array( 'id' => '', 'url' => 'data:image/png;base64,iVBORw0KGgo=' ) ) ) ) ), 'address' );
		$out['an address that runs, in a key of its own'] = array( $with( array( 'button_url' => 'javascript:x' ) ), 'address' );
		$out['a frame in a text']                         = array( $with( array( 'title' => 'a <IFRAME src="https://example.test">' ) ), 'frame' );
		// A name is one of a setting, never a text of its own; it is not repeated, it may be a credential.
		foreach ( array( '{"password":""}', 'if (token == "x")', 'eine Liste', 'farbe.rot', 'größe', "title\n", 'b:5;', '' ) as $i => $name ) {
			$out[ "a name that is a text, $i" ]              = array( $with( array( $name => 'x' ) ), 'name' );
			$out[ "a name that is a text, $i, deeper" ]      = array( self::page( self::tree( self::widget( 'icon-list', array( 'icon_list' => array( array( '_id' => 'x', 'link' => array( $name => array() ) ) ) ) ) ) ), 'name' );
			$out[ "a name that is a text, $i, of the page" ] = array( $more( array( '_elementor_page_settings' => serialize( array( 'a' => array( $name => 1 ) ) ) ) ), 'name' );
		}
		foreach ( array( 'shortcode', 'sidebar', 'read-more', 'wp-widget-nav_menu', 'form', 'e-form', 'link-in-bio', 'contact-buttons', 'floating-bars-var-1', 'global', 'template', 'e-component', 'inner-section', 'google-maps', 'eael-post-grid' ) as $type ) {
			$out[ 'the widget ' . $type ] = array( self::page( self::tree( self::widget( $type ) ) ), 'type:' . $type );
		}
		return $out;
	}

	#[DataProvider( 'stays' )]
	public function testWhatStandsOnNoListStaysAndSaysWhy( array $meta, string $why ): void {
		self::assertSame( array( 'post:builder builder:elementor:' . $why ), self::locks( $meta ) );
	}

	public function testAnotherBuilderOfThePageLocksAsBefore(): void {
		$page = self::page( self::tree( self::widget( 'heading' ) ), array( '_et_pb_use_builder' => 'on' ) );
		self::assertSame( array( 'post:builder builder:divi4' ), self::locks( $page ) );
	}

	/* ------------------------------------------------ Elementor 4, typed values */

	/** A value of Elementor 4. */
	private static function typed( string $type, $value ): array {
		return array( '$$type' => $type, 'value' => $value );
	}

	/** An element of Elementor 4 as Has_Atomic_Base::get_data_for_save() writes it; without a widget type a structure. */
	private static function atomic( string $type, array $settings = array(), array $more = array() ): array {
		$is = 'e-flexbox' === $type || 'e-div-block' === $type;
		return $more + array( 'id' => 'f000001', 'elType' => $is ? $type : 'widget', 'settings' => $settings, 'elements' => array(), 'styles' => array(), 'editor_settings' => array( 'title' => 'Kopf' ), 'interactions' => array(), 'version' => '0.0' ) + ( $is ? array( 'isInner' => false ) : array( 'widgetType' => $type ) );
	}

	/** The style of an element of Elementor 4 with this value and CSS of its own. */
	private static function style( array $props, $css = null ): array {
		return array( 'e-f000001-a' => array( 'id' => 'e-f000001-a', 'label' => 'local', 'type' => 'class', 'variants' => array( array( 'meta' => array( 'breakpoint' => 'desktop', 'state' => null ), 'props' => $props, 'custom_css' => $css ) ) ) );
	}

	public static function typed_goes(): array {
		$image = self::typed( 'image', array( 'src' => self::typed( 'image-src', array( 'id' => self::typed( 'image-attachment-id', 12 ), 'url' => null ) ), 'size' => self::typed( 'string', 'medium' ) ) );
		$link  = self::typed( 'link', array( 'destination' => self::typed( 'query', array( 'id' => self::typed( 'number', 7 ), 'label' => self::typed( 'string', 'Ziel' ) ) ), 'isTargetBlank' => null, 'tag' => self::typed( 'string', 'a' ) ) );
		$own   = array( 'classes' => self::typed( 'classes', array( 'e-f000001-a' ) ), 'attributes' => self::typed( 'attributes', array() ) );
		$look  = self::style( array( 'background' => self::typed( 'background', array( 'color' => self::typed( 'color', '#F4EFE6' ) ) ), 'padding' => self::typed( 'dimensions', array( 'block-start' => self::typed( 'size', array( 'size' => 30, 'unit' => 'px' ) ) ) ) ) );
		return array(
			'the four measured'            => array( array( self::atomic( 'e-flexbox', $own, array( 'styles' => $look, 'elements' => array( self::atomic( 'e-heading', array( 'title' => self::typed( 'escaped-html', 'Hallo' ) ) + $own, array( 'styles' => $look ) ), self::atomic( 'e-image', array( 'image' => $image ) ), self::atomic( 'e-button', array( 'link' => $link ) ) ) ) ) ) ),
			'beside the widgets of before' => array( self::tree( self::atomic( 'e-heading' ), self::widget( 'heading' ) ) ),
			'an empty value'               => array( array( self::atomic( 'e-heading', array( 'link' => self::typed( 'link', array() ), 'tag' => null ) ) ) ),
		);
	}

	#[DataProvider( 'typed_goes' )]
	public function testAPageOfTheMeasuredElementsOfElementor4Goes( array $tree ): void {
		self::assertSame( array(), self::locks( self::page( $tree ) ) );
	}

	public static function typed_stays(): array {
		$one = static fn( array $settings, array $more = array() ): array => array( self::atomic( 'e-heading', $settings, $more ) );
		$out = array(
			'a class of the site'               => array( $one( array( 'classes' => self::typed( 'classes', array( 'e-f000001-a', 'g-1a2b3c4' ) ) ) ), 'classes' ),
			'attributes of its own'             => array( $one( array( 'attributes' => self::typed( 'attributes', array( self::typed( 'key-value', array() ) ) ) ) ), 'attributes' ),
			'an interaction'                    => array( $one( array(), array( 'interactions' => array( 'items' => array( 'x' ), 'version' => 1 ) ) ), 'interactions' ),
			'an interaction as a text'          => array( $one( array(), array( 'interactions' => '{"items":[1]}' ) ), 'interactions' ),
			'CSS of its own'                    => array( $one( array(), array( 'styles' => self::style( array(), array( 'raw' => '' ) ) ) ), 'custom_css' ),
			'a variable of the site in a style' => array( $one( array(), array( 'styles' => self::style( array( 'color' => self::typed( 'global-color-variable', 'e-gv-1' ) ) ) ) ), 'value:global-color-variable' ),
			'styles that are a text'            => array( $one( array(), array( 'styles' => 'x' ) ), 'data' ),
			'a tag Elementor does not offer'    => array( $one( array( 'tag' => self::typed( 'string', 'script' ) ) ), 'tag' ),
			'a name that is a text in a style'  => array( $one( array(), array( 'styles' => self::style( array( 'a b' => 'x' ) ) ) ), 'name' ),
			'a name that is a text beside them' => array( $one( array(), array( 'editor_settings' => array( 'a b' => 'x' ) ) ), 'name' ),
			'an address in what the editor has' => array( $one( array(), array( 'editor_settings' => array( 'url' => 'javascript:x' ) ) ), 'address' ),
			'what the editor has as a text'     => array( $one( array(), array( 'editor_settings' => 'x' ) ), 'data' ),
			'a type that is no text'            => array( $one( array( 'title' => array( '$$type' => 1, 'value' => 'x' ) ) ), 'value:?' ),
			'styles at a widget of before'      => array( self::tree( self::widget( 'heading', array(), array( 'styles' => array() ) ) ), 'part:styles' ),
		);
		foreach ( array( 'dynamic', 'global-font-variable', 'global-size-variable', 'component-instance', 'override', 'overrides', 'overridable', 'query-array', 'query-filter', 'query-filter-array', 'promotion', 'unknown', 'v3-gallery' ) as $type ) {
			$out[ 'the value ' . $type ] = array( $one( array( 'title' => self::typed( 'link', array( 'destination' => self::typed( $type, 'x' ) ) ) ) ), 'value:' . $type );
		}
		foreach ( array( 'e-div-block', 'e-paragraph', 'e-divider', 'e-svg', 'e-youtube' ) as $type ) {
			$out[ 'the element ' . $type ] = array( array( self::atomic( $type ) ), 'type:' . $type );
		}
		return $out;
	}

	#[DataProvider( 'typed_stays' )]
	public function testWhatElementor4KeepsForTheWholeSiteStaysAndSaysWhy( array $tree, string $why ): void {
		self::assertSame( array( 'post:builder builder:elementor:' . $why ), self::locks( self::page( $tree ) ) );
	}

	/* ------------------------------------------------ what a page names */

	/** A page's tree with an image, a gallery, a background, an icon of its own, and what names none. */
	private static function naming( int $one, $two ): string {
		return (string) json_encode(
			array(
				array(
					'id'       => 'c0ffee1',
					'elType'   => 'container',
					'settings' => array( 'background_image' => array( 'url' => '', 'id' => $one ), 'none' => array( 'url' => 'x', 'id' => '' ), 'link' => array( 'url' => 'x' ), 'gap' => array( 'size' => 30 ) ),
					'elements' => array( self::widget( 'image-gallery', array( 'wp_gallery' => array( array( 'id' => $two, 'url' => 'x' ) ), 'selected_icon' => array( 'value' => array( 'url' => 'x', 'id' => $one ), 'library' => 'svg' ), 'empty' => new \stdClass(), 'list' => array(), 'title' => "ä \"b\" \\ / \n😀 5" ) ) ),
				),
			)
		);
	}

	public function testANumberBesideAnAddressIsAFileWhereverItStands(): void {
		$file = array( 'attachment' );
		$in   = '0.elements.0.settings.';
		self::assertSame(
			array( '0.settings.background_image.id' => array( 12, $file ), $in . 'wp_gallery.0.id' => array( '13', $file ), $in . 'selected_icon.value.id' => array( 12, $file ) ),
			AB_MCP_Sync_Elementor::named( '_elementor_data', self::naming( 12, '13' ) )
		);
		self::assertSame( array( 'background_image.id' => array( 12, $file ) ), AB_MCP_Sync_Elementor::named( '_elementor_page_settings', serialize( array( 'background_image' => array( 'id' => 12, 'url' => 'x' ), 'padding' => array( 'top' => '12' ) ) ) ) );
		foreach ( array( array( '_yoast_x', self::naming( 1, 2 ) ), array( '_elementor_data', '' ), array( '_elementor_data', '{"a":{"id":1,"url":"x"}}' ), array( '_elementor_page_settings', 'x' ) ) as $other ) {
			self::assertNull( AB_MCP_Sync_Elementor::named( ...$other ) );
			self::assertNull( AB_MCP_Sync_Elementor::numbers( ...$other ) );
		}
		self::assertSame( array( 30 ), AB_MCP_Sync_Elementor::numbers( '_elementor_data', self::naming( 12, '13' ) ), 'What is left is a number nobody knows.' );
	}

	/**
	 * The numbers of Elementor 4, each with its type: an image and a video of
	 * the library, and the post a link names (Link_Transformer asks get_post()).
	 * Any other number with a type names nothing nobody knows.
	 */
	public function testANumberWithItsTypeNamesWhatItsTypeSays(): void {
		$tree = static fn( int $image, int $video, int $page ): string => (string) json_encode(
			array(
				self::atomic(
					'e-flexbox',
					array(
						'image' => self::typed( 'image', array( 'src' => self::typed( 'image-src', array( 'id' => self::typed( 'image-attachment-id', $image ), 'url' => null ) ), 'size' => self::typed( 'string', 'full' ) ) ),
						'video' => self::typed( 'video-src', array( 'id' => self::typed( 'video-attachment-id', $video ), 'url' => null ) ),
						'none'  => self::typed( 'image-src', array( 'id' => self::typed( 'image-attachment-id', null ), 'url' => self::typed( 'url', 'x' ) ) ),
						'link'  => self::typed( 'link', array( 'destination' => self::typed( 'query', array( 'id' => self::typed( 'number', $page ), 'label' => self::typed( 'string', 'Ziel' ) ) ), 'isTargetBlank' => null ) ),
						'count' => self::typed( 'number', 4711 ),
					)
				),
			)
		);
		$in   = '0.settings.';
		$file = array( 'attachment' );
		$raw  = $tree( 12, 13, 14 );
		self::assertSame(
			array( $in . 'image.value.src.value.id.value' => array( 12, $file ), $in . 'video.value.id.value' => array( 13, $file ), $in . 'link.value.destination.value.id.value' => array( 14, array( 'post', 'page', 'attachment' ) ) ),
			AB_MCP_Sync_Elementor::named( '_elementor_data', $raw )
		);
		self::assertSame( array( 4711 ), AB_MCP_Sync_Elementor::numbers( '_elementor_data', $raw ) );
		$plan    = AB_MCP_Sync_Refs::plan( array( 'post' => array( 12 => 112, 13 => 113, 14 => 114 ) ), array() );
		$changed = false;
		self::assertSame( $tree( 112, 113, 114 ), AB_MCP_Sync_Elementor::written( $raw, $plan, $changed ) );
	}

	/** A setting of a widget, and the numbers in it that may name an object nobody knows here. */
	public static function settings(): array {
		$n = 4711;
		return array(
			'a size'                      => array( array( 'typography_font_size' => array( 'unit' => 'px', 'size' => $n, 'sizes' => array() ) ), array() ),
			'two sizes'                   => array( array( 'gradient' => array( 'unit' => '%', 'size' => '', 'sizes' => array( 'start' => $n, 'end' => 50 ) ) ), array() ),
			'a distance'                  => array( array( '_padding' => array( 'unit' => 'px', 'top' => (string) $n, 'right' => '0', 'bottom' => '1', 'left' => '', 'isLinked' => false ) ), array() ),
			'a gap'                       => array( array( 'flex_gap' => array( 'column' => (string) $n, 'row' => '20', 'isLinked' => false, 'unit' => 'px', 'size' => 20 ) ), array() ),
			'the size of an image'        => array( array( 'image_custom_dimension' => array( 'width' => (string) $n, 'height' => '' ) ), array() ),
			'a shadow'                    => array( array( 'box_shadow' => array( 'horizontal' => 0, 'vertical' => $n, 'blur' => 10, 'spread' => 0, 'color' => '#000' ) ), array() ),
			'a size in a list'            => array( array( 'icon_list' => array( array( 'space' => array( 'unit' => 'px', 'size' => $n ) ) ) ), array() ),
			'a time and one of a phone'   => array( array( 'autoplay_speed' => $n, '_animation_delay_mobile' => $n ), array() ),
			'a weight'                    => array( array( 'typography_font_weight' => (string) $n, 'alert_title_font_weight_tablet_extra' => (string) $n ), array() ),
			'the end of a counter'        => array( array( 'starting_number' => 0, 'ending_number' => $n ), array() ),
			'a setting nobody knows'      => array( array( 'addon_image' => $n ), array( $n ) ),
			'one named like a time'       => array( array( 'my_duration' => $n ), array( $n ) ),
			'a size without its unit'     => array( array( 'x' => array( 'size' => $n ) ), array( $n ) ),
			'a size with a name beside'   => array( array( 'x' => array( 'unit' => 'px', 'size' => 1, 'post' => (string) $n ) ), array( 1, $n ) ),
			'a list of an add-on'         => array( array( 'posts' => array( $n, '12' ) ), array( $n, 12 ) ),
			'the shortcode of a plugin'   => array( array( 'editor' => '<p>Siehe [foo id="' . $n . '" x="y"].</p>' ), array( $n ) ),
			'one without a text around'   => array( array( 'title' => '[foo id=' . $n . ']' ), array( $n ) ),
			'a number in a text'          => array( array( 'editor' => '<p>Seit 4711 im Dorf.</p>' ), array() ),
		);
	}

	/** A number in a shape or a setting of Elementor that measures something names nothing; any other may. */
	#[DataProvider( 'settings' )]
	public function testWhatElementorMeasuresNamesNothing( array $settings, array $numbers ): void {
		self::assertSame( $numbers, AB_MCP_Sync_Elementor::numbers( '_elementor_data', (string) json_encode( self::tree( self::widget( 'heading', $settings ) ) ) ) );
		self::assertSame( $numbers, AB_MCP_Sync_Elementor::numbers( '_elementor_page_settings', serialize( $settings ) ) );
	}

	/**
	 * The tree as Elementor stores it, with other numbers: every other byte is
	 * the same, a number stays a number and a text a text, {} and [] apart. In
	 * a tree of another spelling nothing changes where no number does, and one
	 * whose value JSON would not give back (1.0) is not written.
	 */
	public function testTheTreeIsWrittenByteForByteAsElementorStoresIt(): void {
		$plan = array( 'map' => array( 'post' => array( 12 => 112, 13 => 113 ) ), 'addresses' => array() );
		$write = static function ( string $raw ) use ( $plan ): array {
			$plan    = AB_MCP_Sync_Refs::plan( $plan['map'], $plan['addresses'] );
			$changed = false;
			$out     = AB_MCP_Sync_Elementor::written( $raw, $plan, $changed );
			return array( $out, $changed, $plan['missing'] );
		};
		self::assertSame( array( self::naming( 112, '113' ), true, array() ), $write( self::naming( 12, '13' ) ) );
		self::assertSame( array( array( 'space' => 'post', 'id' => 14 ) ), $write( self::naming( 12, 14 ) )[2] );
		$other = '[ {"id":"a","elType":"container","settings":{"x":1.0,"url":"/ä"}} ]';
		self::assertSame( array( $other, false, array() ), $write( $other ) );
		self::assertNull( $write( str_replace( '"url"', '"id":12,"url"', $other ) )[0] );
	}

	/**
	 * Prüft, what the preview of one page counts: its new title alone, where the
	 * page shows a tree on both sites, since the text beside it is made here and
	 * no change of the copy; both where it shows its contents, or where the
	 * click writes a tree over contents that are seen here.
	 * Sonst: red at 0ce952a0, «2 further fields change» for a new title; at
	 * 4909f7c1, the contents that go with the change of editor are not counted.
	 */
	#[TestWith( array( 'builder', 'builder', array( 'post_title' ) ) )]
	#[TestWith( array( '', '', array( 'post_title', 'post_content' ) ) )]
	#[TestWith( array( '', 'builder', array( 'post_title', 'post_content' ) ) )]
	public function testThePreviewCountsNoTextElementorMakes( string $here, string $mode, array $want ): void {
		require_once __DIR__ . '/../includes/sync/class-sync-push.php';
		$row      = array( 'post_title' => 'Alt', 'post_content' => 'Ein Text von hier.', 'post_status' => 'publish' );
		$prepared = array(
			'columns' => array( 'post_title' => 'Neu', 'post_content' => '' ) + $row,
			'postarr' => array( 'post_title' => 'Neu' ),
			'meta'    => array( '_elementor_edit_mode' => array( $mode ), '_elementor_data' => array( (string) json_encode( self::tree( self::widget( 'heading' ) ) ) ) ),
		);
		$current  = array(
			'row'  => $row,
			'meta' => AB_MCP_Sync_Elementor::rows_of( array( '_elementor_edit_mode' => array( $here ) ) + $prepared['meta'] ),
		);
		$effect   = ( new \ReflectionMethod( \AB_MCP_Sync_Push::class, 'effect_of' ) )->invoke( null, array( 'n' => 1, 'kind' => 'post' ), array(), $prepared, $current, array(), array(), array() );
		self::assertSame( $want, array_keys( $effect['columns'] ) );
	}

	/* ------------------------------------- the general check of the tree */

	/**
	 * The tree goes to the general check unpacked only where the stored text
	 * is what Elementor writes for it, byte for byte, {} and [] apart.
	 */
	public function testTheTreeIsUnpackedOnlyInTheSpellingOfElementor(): void {
		$tree = self::tree( self::widget( 'heading', array( 'title' => 'ä/b', 'none' => new \stdClass(), 'list' => array() ) ) );
		$own  = (string) json_encode( $tree );
		self::assertSame( json_decode( $own, true ), AB_MCP_Sync_Elementor::unpacked( '_elementor_data', $own ) );
		foreach ( array( json_encode( $tree, JSON_UNESCAPED_SLASHES ), json_encode( $tree, JSON_PRETTY_PRINT ), str_replace( '"title":', '"title":"x","title":', $own ), $own . ' ', '{"a":1}', '' ) as $other ) {
			self::assertNull( AB_MCP_Sync_Elementor::unpacked( '_elementor_data', (string) $other ) );
		}
		self::assertNull( AB_MCP_Sync_Elementor::unpacked( '_other_data', $own ) );
	}

	/* ------------------------------------------- the net over a tree */

	/**
	 * Prüft, a page larger than one click reads in its time stays and says so,
	 * and its credentials are not looked for: it is not read as clean. The
	 * size is the same on both sites, whatever their addresses and numbers
	 * are, so a page that goes never locks once it is written there.
	 * One byte decides: a page as large as the limit goes, one byte more stays.
	 * Sonst: red at the commit before, the click reads such a page for
	 * minutes; or it stops in the middle of the writing.
	 */
	public function testAPageLargerThanTheClickReadsStaysOnBothSitesAlike(): void {
		$page = static function ( string $home, int $id, int $more ): string {
			$list = array();
			for ( $i = 0; $i < 2000; $i++ ) {
				$list[] = array( '_id' => 'a', 'image' => array( 'url' => "$home/bild.jpg", 'id' => $id + $i ), 'text' => str_repeat( 'Wort ', 8 ) );
			}
			return (string) json_encode( self::tree( self::widget( 'icon-list', array( 'icon_list' => $list ) ), self::widget( 'heading', array( 'title' => str_repeat( 'W', $more ) ) ) ) );
		};
		// An address of 40 bytes as it is stored, so only the numbers are not counted.
		$home = 'http://' . str_repeat( 'a', 16 ) . '.test';
		$more = AB_MCP_Sync_Elementor::MAX_BYTES - strlen( (string) preg_replace( '/\d/', '', $page( $home, 7, 0 ) ) );
		self::assertGreaterThan( 0, $more, 'The case: the page alone is smaller than the limit.' );
		foreach ( array( 'goes' => array( $more, array() ), 'stays' => array( $more + 1, array( 'post:builder builder:elementor:size' ) ) ) as $name => $case ) {
			$copy = $page( $home, 7, $case[0] );
			$live = $page( 'https://die-live-website.example/unterordner', 9000000, $case[0] );
			self::assertGreaterThan( AB_MCP_Sync_Elementor::MAX_BYTES, strlen( $live ), 'The case: larger as it is stored there.' );
			self::assertSame( array( $case[1], $case[1] ), array( self::locks( self::page( $copy ) ), self::locks( self::page( $live ) ) ), $name );
		}
		$acc = self::net( AB_MCP_Sync_Canon::acc(), $copy, json_decode( $copy, true ) );
		self::assertSame( array( '*:unreadable_value', array( 'depth:meta:_elementor_data:net' ) ), array( $acc['locks'][0]['key'] ?? '', $acc['unread'] ) );
	}

	/** The net over a tree of one text, in an accumulator: what it holds after it. */
	private static function net( array $acc, string $raw, array $tree, bool $references = false ): array {
		AB_MCP_Sync_Elementor::net( $acc, \AB_MCP_Sync_Net::mark( $acc ), 'post', 'meta:_elementor_data', $raw, $tree, array(), $references );
		return $acc;
	}

	/**
	 * Prüft, the same tree read twice in a request gives the same answer in
	 * every list of the accumulator, whatever stands in it before: with
	 * nothing in it, with a text the net does not follow to its end in the
	 * stored tree, and with a credential only its own text shows. That one is
	 * found again after a reading whose accumulator already held its lock.
	 * Sonst: red at bce63c8f, that reading added no lock, so the bytes counted
	 * as clean and the next one passed the credential.
	 */
	public function testTheSameTreeReadTwiceIsAnsweredTwiceAlike(): void {
		$deep = '{"api_key":"geheim123"}';
		for ( $i = 0; $i < 4; $i++ ) {
			$deep = addslashes( $deep );
		}
		foreach ( array(
			'nothing'          => array( 'Neu 1', false ),
			'not to its end'   => array( '<p>Zürich &amp; Umgebung, <a href="https://example.org/a">mehr</a></p>', false ),
			'a credential'     => array( $deep, true ),
		) as $name => $case ) {
			$tree = array( array( 'settings' => array( 'title' => $case[0] ) ) );
			$raw  = (string) wp_json_encode( $tree );
			foreach ( array( false, true ) as $references ) {
				$once = self::net( AB_MCP_Sync_Canon::acc(), $raw, $tree, $references );
				self::assertSame( $case[1], in_array( '*:unread_credential', array_column( $once['locks'], 'key' ), true ), $name );
				self::net( array( 'locks' => $once['locks'] ) + AB_MCP_Sync_Canon::acc(), $raw, $tree, $references );
				self::assertSame( $once, self::net( AB_MCP_Sync_Canon::acc(), $raw, $tree, $references ), $name );
			}
		}
	}

	/**
	 * Prüft, only the end of the stored text is left out: code whose braces
	 * nobody can count (as a pattern PCRE gives up on) keeps its lock and its
	 * note, which stand at the layer.
	 * Sonst: what was not read passes as read.
	 */
	public function testWhatTheNetCannotDecideInTheStoredTextKeepsItsLock(): void {
		$acc = self::net( AB_MCP_Sync_Canon::acc(), 'var cfg={r:/}/,api_key:"demo-secret"};', array() );
		self::assertSame( array( '*:unreadable_value meta:_elementor_data:net:raw' ), array_map( static fn( array $lock ): string => $lock['key'] . ' ' . $lock['at'], $acc['locks'] ) );
		self::assertSame( array( 'code:meta:_elementor_data:net:raw' ), $acc['unread'] );
	}

	/**
	 * A list where Elementor stores a plain value of an element is read by
	 * nobody, neither its names nor what stands in it: the page stays.
	 */
	#[TestWith( array( 'id' ) )]
	#[TestWith( array( 'isInner' ) )]
	#[TestWith( array( 'isLocked' ) )]
	#[TestWith( array( 'widgetType' ) )]
	#[TestWith( array( 'version' ) )]
	public function testAListWhereAnElementHasAPlainValueStays( string $key ): void {
		$element = array( $key => array( '<b x="1">' => '1' ) ) + array( 'id' => 'a1b2c3d', 'elType' => 'version' === $key ? 'e-flexbox' : 'container', 'settings' => array(), 'elements' => array() );
		self::assertSame( array( 'post:builder builder:elementor:data' ), self::locks( self::page( array( $element ) ) ) );
	}

	/* ------------------------------------------- what a visitor sees */

	/** A post shows its tree only with the mode on and a tree that reads and is not empty; any other shows its contents, an old tree or not. */
	public function testATreeIsSeenOnlyWithTheModeOnAndSomethingInIt(): void {
		$raw  = (string) json_encode( self::tree( self::widget( 'heading' ) ) );
		$mode = array( '_elementor_edit_mode' => 'builder' );
		self::assertSame( $raw, AB_MCP_Sync_Elementor::shown( self::rows( $mode + array( '_elementor_data' => $raw ) ) ) );
		foreach ( array( array( '_elementor_data' => $raw ), array( '_elementor_edit_mode' => '', '_elementor_data' => $raw ), $mode, $mode + array( '_elementor_data' => '[]' ), $mode + array( '_elementor_data' => 'x' ), array() ) as $meta ) {
			self::assertNull( AB_MCP_Sync_Elementor::shown( self::rows( $meta ) ) );
		}
	}

	/** The order of the parts of a post: from => to, each the tree it shows or not. */
	#[TestWith( array( false, true, array( 'meta:_elementor_page_settings', 'meta:_elementor_template_type', 'meta:_elementor_data', 'meta:_elementor_edit_mode', 'row', 'meta:_wp_page_template', 'terms:category' ) ) )]
	#[TestWith( array( true, false, array( 'row', 'meta:_elementor_edit_mode', 'meta:_elementor_data', 'meta:_elementor_page_settings', 'meta:_elementor_template_type', 'meta:_wp_page_template', 'terms:category' ) ) )]
	#[TestWith( array( true, true, null ) )]
	#[TestWith( array( false, false, null ) )]
	public function testWhatShowsAPageIsWrittenLast( bool $from, bool $to, ?array $want ): void {
		$names = array( 'row', 'meta:_elementor_data', 'meta:_elementor_edit_mode', 'meta:_elementor_page_settings', 'meta:_elementor_template_type', 'meta:_wp_page_template', 'terms:category' );
		$state = static fn( bool $shows ): array => self::rows( array( '_elementor_edit_mode' => $shows ? 'builder' : '', '_elementor_data' => (string) json_encode( self::tree() ) ) );
		self::assertSame( $want ?? $names, array_column( AB_MCP_Sync_Elementor::in_order( array_map( static fn( string $name ): array => array( 'part' => $name ), $names ), $state( $from ), $state( $to ) ), 'part' ) );
	}

	/* ------------------------------ what this site keeps beside the copy */

	/**
	 * What the page is on the live site once the click wrote it, where fields
	 * only that site has stay there (AB_MCP_Sync_Post_Writer::keeping()).
	 */
	public static function kept(): array {
		$full  = (string) json_encode( self::tree( self::widget( 'heading' ) ) );
		$built = array( '_elementor_edit_mode' => 'builder', '_elementor_data' => $full );
		return array(
			'back to the block editor, the mode stays'    => array( array( '_elementor_data' => $full ), $built, array( '_elementor_edit_mode' ), 'kept:_elementor_edit_mode' ),
			'the mode stays over an emptied tree'         => array( array( '_elementor_data' => '[]' ), $built, array( '_elementor_edit_mode' ), 'kept:_elementor_edit_mode' ),
			'nothing of Elementor on the copy, all stays' => array( array(), $built, array( '_elementor_data', '_elementor_edit_mode' ), 'kept:_elementor_edit_mode' ),
			'the tree emptied on the copy stays full'     => array( array( '_elementor_edit_mode' => 'builder' ), $built, array( '_elementor_data' ), 'kept:_elementor_data' ),
			'the settings of the page stay'               => array( $built, $built + array( '_elementor_page_settings' => 'a:1:{s:1:"a";s:1:"b";}' ), array( '_elementor_page_settings' ), 'kept:_elementor_page_settings' ),
			'an old tree stays, no mode on either site'   => array( array(), array( '_elementor_data' => $full ), array( '_elementor_data' ), '' ),
			'an empty mode stays'                         => array( array(), array( '_elementor_edit_mode' => '' ), array( '_elementor_edit_mode' ), '' ),
			'a field of another plugin stays'             => array( $built, $built + array( 'views' => '5' ), array( 'views' ), '' ),
			'nothing stays'                               => array( $built, $built, array(), '' ),
			'an empty tree stays where the copy has none' => array( array( '_elementor_edit_mode' => 'builder' ), array( '_elementor_edit_mode' => 'builder', '_elementor_data' => '[]' ), array( '_elementor_data' ), '' ),
			'empty settings stay'                         => array( $built, $built + array( '_elementor_page_settings' => 'a:0:{}' ), array( '_elementor_page_settings' ), '' ),
			'the kind of document stays'                  => array( $built, $built + array( '_elementor_template_type' => 'wp-page' ), array( '_elementor_template_type' ), '' ),
			'the kind of a template stays'                => array( $built, $built + array( '_elementor_template_type' => 'popup' ), array( '_elementor_template_type' ), 'kind:popup' ),
			'the version of Pro stays under a new tree'   => array( $built, array( '_elementor_pro_version' => '3.30.0' ), array( '_elementor_pro_version' ), 'pro' ),
			'a field nobody knows stays under a new tree' => array( $built, array( '_elementor_other' => '1' ), array( '_elementor_other' ), 'field:_elementor_other' ),
			'the version of Pro stays, no mode'           => array( array(), array( '_elementor_pro_version' => '3.30.0' ), array( '_elementor_pro_version' ), '' ),
		);
	}

	#[DataProvider( 'kept' )]
	public function testAFieldThatStaysMayNotShowTheOldPageOverTheNew( array $copy, array $live, array $keep, string $why ): void {
		self::assertSame( $why, AB_MCP_Sync_Elementor::kept( array_map( static fn( string $value ): array => array( $value ), $copy ), self::rows( $live ), $keep, 'Text.' ) );
	}
}
