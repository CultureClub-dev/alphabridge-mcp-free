<?php
/**
 * Plugin Name: TranslatePress (stand-in of the tests)
 * Version: 3.4.5
 *
 * What of TranslatePress the takeover of translations meets: its settings, the
 * table of a language with its columns and its collation, what writes a new
 * text into it, what cleans a translation, and a page below /en/ whose texts
 * are replaced by those of the table, whoever made them. Measured at 3.4.5; the
 * cases run with the plugin itself where AB_IT_TRANSLATEPRESS names its folder.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

define( 'TRP_PLUGIN_VERSION', '3.4.5' );

function trp_sanitize_string( $text ) {
	return trim( (string) preg_replace( array( '/<script\b[^>]*>(.*?)<\/script>/is', '/%[a-f0-9]{2}/i' ), '', (string) $text ) );
}

final class TRP_Query {

	public function get_table_name( $language, $main = null ) {
		global $wpdb;
		return $wpdb->prefix . 'trp_dictionary_' . strtolower( $main ?? get_option( 'trp_settings' )['default-language'] ) . '_' . strtolower( $language );
	}

	public function check_table( $main, $language ) {
		global $wpdb;
		$table = $this->get_table_name( $language, $main );
		$wpdb->query( "CREATE TABLE IF NOT EXISTS `$table` ( id bigint(20) AUTO_INCREMENT NOT NULL PRIMARY KEY, original longtext NOT NULL, translated longtext, status int(20) DEFAULT 0, block_type int(20) DEFAULT 0, original_id bigint(20) DEFAULT NULL, UNIQUE KEY id (id), KEY block_type (block_type) ) " . $wpdb->get_charset_collate() ); // phpcs:ignore WordPress.DB
	}

	public function check_original_table() {}

	public function check_original_meta_table() {}

	public function insert_strings( $originals, $language, $block = 0 ) {
		global $wpdb;
		foreach ( $originals as $one ) {
			$wpdb->insert( $this->get_table_name( $language ), array( 'original' => $one, 'translated' => '', 'status' => 0, 'block_type' => (int) $block, 'original_id' => 0 ) ); // phpcs:ignore WordPress.DB
		}
	}
}

final class TRP_Languages {

	public function get_language_names( $codes, $of = null ) {
		return array_intersect_key( array( 'de_DE' => 'German', 'en_US' => 'English', 'fr_FR' => 'French' ), array_flip( $codes ) );
	}
}

final class TRP_Translate_Press {

	private static $one = null;

	private $has = array();

	public static function get_trp_instance() {
		self::$one = self::$one ?? new self();
		return self::$one;
	}

	public function get_component( $name ) {
		$this->has = $this->has ? $this->has : array( 'query' => new TRP_Query(), 'languages' => new TRP_Languages() );
		return $this->has[ $name ] ?? null;
	}
}

// A page below the address of the other language, each of its texts by the table.
if ( 1 === preg_match( '~^/en(/.*)$~', (string) ( $_SERVER['REQUEST_URI'] ?? '' ), $ab_it_to ) ) {
	$_SERVER['REQUEST_URI'] = $ab_it_to[1];
	foreach ( array( 'PATH_INFO', 'PHP_SELF' ) as $ab_it_name ) {
		// The server of the tests names the path there as well, and WordPress reads it first.
		$_SERVER[ $ab_it_name ] = preg_replace( '~^((?:/index\.php)?)/en/~', '$1/', (string) ( $_SERVER[ $ab_it_name ] ?? '' ) );
	}
	add_action(
		'template_redirect',
		static function () {
			ob_start(
				static function ( $html ) {
					global $wpdb;
					$table = ( new TRP_Query() )->get_table_name( 'en_US' );
					$of    = array();
					foreach ( $wpdb->get_results( "SELECT original, translated FROM `$table` WHERE status <> 0 ORDER BY id DESC" ) as $row ) { // phpcs:ignore WordPress.DB
						$of[ $row->original ] = $row->translated;
					}
					return preg_replace_callback( '~>([^<>]+)<~u', static fn( $is ) => '>' . ( isset( $of[ trim( $is[1] ) ] ) ? esc_html( $of[ trim( $is[1] ) ] ) : $is[1] ) . '<', $html );
				}
			);
		},
		0
	);
	remove_action( 'template_redirect', 'redirect_canonical' );
}
