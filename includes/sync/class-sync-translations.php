<?php
/**
 * The translations a person made by hand with TranslatePress, as the takeover
 * reads them (the kind translations): the table of the texts of one language,
 * in 16 bundles, each an object of its own.
 *
 * A TEXT is known by its original, in PHP, on both sites alike (key_of()); the
 * columns of the plugin that hold a hash or a number of it are never read, for
 * they are filled only by an update of its tables. Its bundle is the first
 * letter of that key, so a bundle holds the same texts on both sites.
 *
 * WHAT GOES is an ordinary text a person translated: one row of no block with
 * the status of a person. Everything else a person made is HELD (HELD): it is
 * in the list, so nobody takes it for a text without a translation, and it
 * never goes. What a machine translated is not in the list at all: only
 * whether there is any (machine).
 *
 * WHAT THE LIST SAYS of a text is its key and the beginning of a hash of its
 * translation (texts), never a word of it. A text that holds a credential is on
 * the copy in no list, no content and no message; on the live site it is held.
 *
 * WHAT IS DONE with a text says compare(), from three lists: that of the copy,
 * that of this site, and the one the pair of the bundle keeps (base_extra
 * texts), what both had when the copy was made or when they were last the
 * same (settle()). Only the work of a person on the copy goes, and never over
 * what this site changed itself.
 *
 * Measured at TranslatePress 3.4.5.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-sync-write.php';

/**
 * Class AB_MCP_Sync_Translations
 */
final class AB_MCP_Sync_Translations {

	/** The pair kind. */
	const KIND = 'translations';

	/** The folder of the plugin, the beginning of every ref. */
	const PLUGIN = 'translatepress-multilingual';

	/** The bundles of a language: the first letter of the key of a text. */
	const BUNDLES = array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9', 'a', 'b', 'c', 'd', 'e', 'f' );

	/** Letters of the key and of the value of a text in the list. */
	const KEY   = 16;
	const VALUE = 8;

	/** The first letter of the value of a text that never goes. */
	const HELD = 'x';

	/** The status of a translation a person made; those of one a machine made, or that was taken from a similar text. */
	const BY_HAND    = 2;
	const BY_MACHINE = array( 1, 3 );

	/** Rows read at a time, and rows of a bundle. */
	const PAGE = 2000;
	const ROWS = 500;

	/** Bytes of an original or a translation that goes at most. */
	const LONGEST = 20000;

	/** What becomes of a text the copy has new or changed (compare()). */
	const GOES  = 'goes';
	const STAYS = 'stays';
	const KEPT  = 'held';

	/** The value of a text in the list of a pair where nobody knows what it began as. */
	const UNKNOWN = '????????';

	/** Keys of texts that stay an entry of the report names at most. */
	const NAMED = 3;

	/** Letters of an original a sentence shows. */
	const SHOWN = 40;

	/** Seconds after which settle() leaves the next language to the next step. */
	const SETTLE = 5;

	/** What the copy reports as not read where the table does not answer. */
	const UNREAD = 'translations';

	/** @var bool Whether the live site announced that it takes them (for_order()). */
	private static $told = false;

	/** @var array<string,array{ids:array<string,int[]>,machine:bool}> pass() by table, once per request. */
	private static $passed = array();

	/* ------------------------------------------------------- where it goes */

	/**
	 * Run what answers an order, with what its live site announced: a copy
	 * names none of these to one that did not (told()).
	 *
	 * @param bool     $told Whether it announced them (AB_MCP_Sync_Order::TRANSLATIONS).
	 * @param callable $run  What answers.
	 * @return mixed What it gives.
	 */
	public static function for_order( $told, callable $run ) {
		$was        = self::$told;
		self::$told = true === $told;
		try {
			return $run();
		} finally {
			self::$told = $was;
		}
	}

	/**
	 * Whether this site names its translations to who reads it with this
	 * source: the live site itself always, a copy only to a live site that
	 * announced that it takes them.
	 *
	 * @param mixed $source AB_MCP_Sync_Inventory::source().
	 * @return bool
	 */
	public static function told( $source ) {
		return empty( $source['ctx']['copy'] ) || self::$told;
	}

	/**
	 * Whether this site takes them, and so announces it with its orders: its
	 * click has an entrance, something here writes them, and this account may
	 * translate here.
	 *
	 * @return bool
	 */
	public static function taken_here() {
		require_once dirname( __DIR__ ) . '/class-put-live.php';
		require_once __DIR__ . '/class-sync-engine.php';
		return null !== AB_MCP_Put_Live::admitted() && null !== AB_MCP_Sync_Engine::writer( self::KIND, '' ) && self::may();
	}

	/**
	 * What an account needs to translate here, as TranslatePress asks it.
	 *
	 * @return string A capability.
	 */
	public static function right() {
		$may = apply_filters( 'trp_translating_capability', 'manage_options' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- a filter of TranslatePress.
		return is_string( $may ) && '' !== $may ? $may : 'manage_options';
	}

	/** @return bool Whether this account may translate here. */
	public static function may() {
		return current_user_can( self::right() );
	}

	/* ------------------------------------------------------------ the refs */

	/**
	 * The languages TranslatePress has on this site: its main one, and the
	 * others, as the plugin names them. Empty where it does not run.
	 *
	 * @return array{main:string,all:string[]}
	 */
	public static function languages() {
		$set  = defined( 'TRP_PLUGIN_VERSION' ) ? get_option( 'trp_settings' ) : null;
		$is   = static fn( $code ): bool => is_string( $code ) && 1 === preg_match( '/^[A-Za-z0-9_-]{2,40}\z/', $code );
		$main = is_array( $set ) ? $set['default-language'] ?? null : null;
		if ( ! $is( $main ) ) {
			return array( 'main' => '', 'all' => array() );
		}
		return array(
			'main' => $main,
			'all'  => array_values( array_unique( array_filter( (array) ( $set['translation-languages'] ?? array() ), static fn( $code ): bool => $is( $code ) && $code !== $main ) ) ),
		);
	}

	/**
	 * The ref of a bundle.
	 *
	 * @param string $main     The main language.
	 * @param string $language The language of the translations.
	 * @param string $bundle   One of BUNDLES.
	 * @return string
	 */
	public static function ref( $main, $language, $bundle ) {
		return self::PLUGIN . '/' . $main . '/' . $language . '/' . $bundle;
	}

	/**
	 * What a ref names; null for none of these.
	 *
	 * @param mixed $ref Ref.
	 * @return array{main:string,language:string,bundle:string}|null
	 */
	public static function of( $ref ) {
		return is_string( $ref ) && 1 === preg_match( '~^' . self::PLUGIN . '/([A-Za-z0-9_-]{2,40})/([A-Za-z0-9_-]{2,40})/([0-9a-f])\z~', $ref, $is ) ? array(
			'main'     => $is[1],
			'language' => $is[2],
			'bundle'   => $is[3],
		) : null;
	}

	/**
	 * The refs of this site: every bundle of each language whose table is
	 * here, also one without a translation, for a text that is new on the
	 * copy goes where this site has the language.
	 *
	 * @return string[]
	 */
	public static function refs() {
		$is  = self::languages();
		$out = array();
		foreach ( $is['all'] as $language ) {
			foreach ( null === self::table( $language ) ? array() : self::BUNDLES as $bundle ) {
				$out[] = self::ref( $is['main'], $language, $bundle );
			}
		}
		return $out;
	}

	/**
	 * What of TranslatePress reads and writes its tables.
	 *
	 * @return object|null TRP_Query.
	 */
	public static function query() {
		$query = defined( 'TRP_PLUGIN_VERSION' ) && is_callable( array( 'TRP_Translate_Press', 'get_trp_instance' ) ) ? TRP_Translate_Press::get_trp_instance()->get_component( 'query' ) : null;
		return is_object( $query ) && is_callable( array( $query, 'get_table_name' ) ) && is_callable( array( $query, 'insert_strings' ) ) ? $query : null;
	}

	/**
	 * The table of the texts of a language, as the plugin names it, from the
	 * main language of this site; null where it is not there.
	 *
	 * @param string      $language The language.
	 * @param string|null $main     The main language as well, for the way back: so its table is found where the plugin does not run any more.
	 * @return string|null
	 */
	public static function table( $language, $main = null ) {
		global $wpdb;
		$query = self::query();
		$name  = null === $query ? ( null === $main ? '' : $wpdb->prefix . 'trp_dictionary_' . strtolower( $main ) . '_' . strtolower( $language ) ) : $query->get_table_name( $language, $main );
		if ( ! is_string( $name ) || 1 !== preg_match( '/^[A-Za-z0-9_$-]{1,64}\z/', $name ) ) {
			return null;
		}
		$there = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- asks for a table of the plugin.
		return is_string( $there ) && strtolower( $there ) === strtolower( $name ) ? $name : null;
	}

	/**
	 * A language by its name, as TranslatePress shows it; by its code where it
	 * has none.
	 *
	 * @param string $language The language.
	 * @return string
	 */
	public static function name_of( $language ) {
		$all   = null === self::query() ? null : TRP_Translate_Press::get_trp_instance()->get_component( 'languages' );
		$names = is_callable( array( $all, 'get_language_names' ) ) ? (array) $all->get_language_names( array( $language ), 'english_name' ) : array();
		return isset( $names[ $language ] ) && is_string( $names[ $language ] ) && '' !== $names[ $language ] ? $names[ $language ] : (string) $language;
	}

	/**
	 * The language of a bundle by the key of its entry (kind|ref).
	 *
	 * @param mixed $key The key.
	 * @return string '' for the key of anything else.
	 */
	public static function language_of( $key ) {
		$is = 0 === strpos( (string) $key, self::KIND . '|' ) ? self::of( substr( (string) $key, strlen( self::KIND ) + 1 ) ) : null;
		return null === $is ? '' : $is['language'];
	}

	/**
	 * Originals of this site by their keys, as the sentence on what stays names
	 * them: shortened, and none this site has not, or one that holds a
	 * credential.
	 *
	 * @param string   $language The language.
	 * @param string[] $keys     Keys of texts without an address (STAYS of compare()).
	 * @return string[] Plain text.
	 */
	public static function originals( $language, array $keys ) {
		global $wpdb;
		$table = self::table( $language );
		$keys  = array_slice( array_map( 'strval', $keys ), 0, self::NAMED );
		if ( null === $table || array() === $keys ) {
			return array();
		}
		require_once __DIR__ . '/class-sync-export.php';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the table of the plugin (table()); read past every cache.
		$all = (array) $wpdb->get_col( $wpdb->prepare( "SELECT original FROM `$table` WHERE LEFT( MD5( original ), %d ) IN ( " . implode( ', ', array_fill( 0, count( $keys ), '%s' ) ) . ' ) ORDER BY id LIMIT 20', self::KEY, ...$keys ) );
		$out = array();
		foreach ( $all as $one ) {
			// The database only finds it; what it is says PHP (key_of()).
			$key = self::key_of( $one );
			if ( in_array( $key, $keys, true ) && AB_MCP_Sync_Export::clean( self::KIND, array( array( $one, '' ) ) ) ) {
				$out[ $key ] = trim( (string) preg_replace( '/\s+/u', ' ', wp_html_excerpt( $one, self::SHOWN, '…' ) ) );
			}
		}
		return array_values( array_filter( $out, 'strlen' ) );
	}

	/* ------------------------------------------------------------- the key */

	/**
	 * The key of a text: the beginning of the MD5 of its original, in PHP. One
	 * that holds an address is known by it with its addresses made neutral,
	 * so that it has the same key on both sites (neutral()); such a text
	 * never goes.
	 *
	 * @param string $original Its original, as stored.
	 * @param array  $ctx      AB_MCP_Sync_Canon::context().
	 * @return string
	 */
	public static function key_of( $original, array $ctx = array() ) {
		return substr( md5( self::addressed( $original ) ? self::neutral( $original, $ctx ) : (string) $original ), 0, self::KEY );
	}

	/**
	 * The value of a text that goes: the beginning of the MD5 of its translation.
	 *
	 * @param string $translated The translation, as stored.
	 * @return string
	 */
	public static function value_of( $translated ) {
		return substr( md5( (string) $translated ), 0, self::VALUE );
	}

	/**
	 * Whether a text holds an address, a tag or the name of this site, or is
	 * an address itself: it is right only on the site it was made on.
	 *
	 * @param string $text Original or translation.
	 * @return bool
	 */
	public static function addressed( $text ) {
		$text = (string) $text;
		$host = self::host();
		return 1 === preg_match( '~<|://|www\.|mailto:|(?<![\p{L}\p{N}])tel:\s*[+0-9]|^\s*[/#?]~iu', $text ) || false !== stripos( $text, $host ) || 1 !== preg_match( '//u', $text );
	}

	/** @return string The domain of this site, without www. */
	private static function host() {
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		return '' === $host ? "\0" : (string) preg_replace( '/^www\./i', '', $host );
	}

	/**
	 * A text with an address as both sites read it: its addresses by what they
	 * name, as in every other form, and the domain of this site by no name.
	 *
	 * @param string $text Original or translation.
	 * @param array  $ctx  AB_MCP_Sync_Canon::context().
	 * @return string
	 */
	private static function neutral( $text, array $ctx ) {
		$acc  = AB_MCP_Sync_Canon::acc();
		$form = array() === $ctx ? (string) $text : AB_MCP_Sync_Canon::structure( (string) $text, $ctx, $acc, self::KIND, 'text' );
		$form = AB_MCP_Sync_Canon::encode( $form );
		// Where a text alone is no JSON, its bytes say it.
		return str_ireplace( self::host(), '~', '' === $form ? (string) $text : $form );
	}

	/* ------------------------------------------------------------ the list */

	/**
	 * The list of a bundle as its line and its pair carry it.
	 *
	 * @param array<string,string> $texts By key the value.
	 * @return string
	 */
	public static function packed( array $texts ) {
		$out = '';
		foreach ( self::sorted( $texts ) as $key => $value ) {
			$out .= $key . $value;
		}
		return $out;
	}

	/**
	 * A list by key; null where it is none: of another length, with another
	 * letter, not in the order of its keys, or with one twice.
	 *
	 * @param mixed $list packed().
	 * @return array<string,string>|null
	 */
	public static function unpacked( $list ) {
		return self::taken_apart( $list, '/^[0-9a-f]{16}(?:x[0-9a-f]{7}|[0-9a-f]{8})\z/' );
	}

	/**
	 * The list a pair keeps by key, as unpacked(), also with a text of which
	 * nobody knows what it began as (UNKNOWN); null where it keeps none.
	 *
	 * @param array $pair AB_MCP_Sync_Pairs::get().
	 * @return array<string,string>|null
	 */
	public static function kept( array $pair ) {
		return self::taken_apart( $pair['base_extra']['texts'] ?? null, '/^[0-9a-f]{16}(?:x[0-9a-f]{7}|[0-9a-f]{8}|\?{8})\z/' );
	}

	/**
	 * The texts of a list, each of a form.
	 *
	 * @param mixed  $list packed().
	 * @param string $form What a text and its value look like.
	 * @return array<string,string>|null
	 */
	private static function taken_apart( $list, $form ) {
		$each = self::KEY + self::VALUE;
		if ( ! is_string( $list ) || 0 !== strlen( $list ) % $each ) {
			return null;
		}
		$out  = array();
		$last = '';
		foreach ( '' === $list ? array() : str_split( $list, $each ) as $one ) {
			$key = substr( $one, 0, self::KEY );
			if ( 1 !== preg_match( $form, $one ) || strcmp( $last, $key ) >= 0 ) {
				return null;
			}
			$out[ $key ] = substr( $one, self::KEY );
			$last        = $key;
		}
		return $out;
	}

	/**
	 * By key, in the order of the letters. A key of digits alone is a number in
	 * an array of PHP, and its text the same again.
	 *
	 * @param array $texts By key.
	 * @return array
	 */
	private static function sorted( array $texts ) {
		uksort( $texts, static fn( $a, $b ): int => strcmp( (string) $a, (string) $b ) );
		return $texts;
	}

	/**
	 * Whether a value of the list is that of a text that never goes.
	 *
	 * @param string|null $value The value.
	 * @return bool
	 */
	public static function held( $value ) {
		return is_string( $value ) && '' !== $value && self::HELD === $value[0];
	}

	/* ------------------------------------------------- what becomes of each */

	/**
	 * What becomes of each text the copy has new or changed: it goes where
	 * this site has it as it began, also where that is not at all; it stays
	 * where this site has another one by now, or none any more, or where nobody
	 * knows what it began as; and it stays as held where one of the two sites
	 * never lets it go. A text the copy did not touch, or has no more, is not
	 * named: this site keeps what it has.
	 *
	 * @param array $copy The list of the copy, by key.
	 * @param array $live The list of this site.
	 * @param array $base What both began from (kept()).
	 * @return array<string,string> By key GOES, STAYS or KEPT.
	 */
	public static function compare( array $copy, array $live, array $base ) {
		$out = array();
		foreach ( $copy as $key => $value ) {
			$here = $live[ $key ] ?? null;
			$was  = $base[ $key ] ?? null;
			if ( $value === $here || $value === $was ) {
				continue;
			}
			$out[ $key ] = self::held( $value ) || self::held( $here ) ? self::KEPT : ( self::UNKNOWN !== $was && $here === $was ? self::GOES : self::STAYS );
		}
		return $out;
	}

	/**
	 * The same of the two lines of a bundle and its pair, in numbers, with the
	 * first texts that stay. Null where one of them does not say it.
	 *
	 * @param array      $pair The pair.
	 * @param array|null $s    The line of the copy.
	 * @param array|null $l    The line of this site.
	 * @return array{goes:int,stays:int,held:int,keys:string[]}|null
	 */
	public static function counted( array $pair, $s, $l ) {
		$copy = self::unpacked( empty( $s['complete'] ) ? null : $s['texts'] ?? null );
		$live = self::unpacked( empty( $l['complete'] ) ? null : $l['texts'] ?? null );
		$base = 'active' === $pair['state'] ? self::kept( $pair ) : null;
		if ( null === $copy || null === $live || null === $base ) {
			return null;
		}
		$all = self::compare( $copy, $live, $base );
		$out = array_count_values( $all ) + array( self::GOES => 0, self::STAYS => 0, self::KEPT => 0 );
		return array(
			'goes'  => $out[ self::GOES ],
			'stays' => $out[ self::STAYS ],
			'held'  => $out[ self::KEPT ],
			'keys'  => array_map( 'strval', array_slice( array_keys( $all, self::STAYS, true ), 0, self::NAMED ) ),
		);
	}

	/**
	 * Whether the copy has a translation in a language this site has no bundle
	 * of, which so stays there.
	 *
	 * @param array[] $lines The lines of the copy.
	 * @param array[] $here  Those of this site.
	 * @return bool|null Null where the copy sends no translations at all.
	 */
	public static function lacking( array $lines, array $here ) {
		$is    = static fn( array $line ): bool => self::KIND === ( $line['kind'] ?? null );
		$lines = array_filter( $lines, $is );
		$known = array_flip( array_filter( array_column( array_filter( $here, $is ), 'ref' ), 'is_string' ) );
		$alone = array_filter( $lines, static fn( array $line ): bool => ! isset( $known[ $line['ref'] ?? '' ] ) && ( '' !== ( $line['texts'] ?? '' ) || ! empty( $line['identity']['machine'] ) ) );
		return array() === $lines ? null : array() !== $alone;
	}

	/**
	 * What both sites began from, as it is from now on: what is the same on
	 * both is it, also where both have none; of everything else it stays as it
	 * was. Without one of before (null) a text that differs is UNKNOWN, and so
	 * is one only the copy has where this site has the original, open or
	 * emptied: the two do not look different.
	 *
	 * @param array      $copy The list of the copy, by key.
	 * @param array      $live The list of this site.
	 * @param array|null $was  What it was (kept(), AB_MCP_Sync_Start::translations()).
	 * @param callable   $open function( string $key ): bool, whether this site has the original without a translation.
	 * @return array<string,string>
	 */
	public static function began( array $copy, array $live, $was, callable $open ) {
		$out = (array) $was;
		foreach ( $copy + $live + $out as $key => $any ) {
			$there = $copy[ $key ] ?? null;
			$here  = $live[ $key ] ?? null;
			if ( $there === $here ) {
				unset( $out[ $key ] );
				$out += null === $here ? array() : array( $key => $here );
			} elseif ( null === $was && null !== $there && ( null !== $here || $open( (string) $key ) ) ) {
				$out[ $key ] = self::UNKNOWN;
			}
		}
		return $out;
	}

	/**
	 * Give each bundle both sites have its pair, and the pair what both began
	 * from, as it is now (began()): before the report of a fetching, within the
	 * lock of the runs. A pair a way back left unclear counts again, for the
	 * list guards each text alone. Only what changes is written; a bundle that
	 * does not read on one of the two stays as it is.
	 *
	 * @param string  $source_id The source of the confirmed key.
	 * @param array[] $lines     The lines of the copy (AB_MCP_Sync_Proposal::staging()).
	 * @param array[] $here      Those of this site by ref (AB_MCP_Sync_Proposal::bundles_now()).
	 * @return true|WP_Error
	 */
	public static function settle( $source_id, array $lines, array $here ) {
		$began = null;
		$open  = array();
		foreach ( $lines as $line ) {
			$ref  = self::KIND === $line['kind'] && is_string( $line['ref'] ?? null ) ? $line['ref'] : null;
			$live = $here[ (string) $ref ] ?? null;
			$list = array( self::unpacked( empty( $line['complete'] ) ? null : $line['texts'] ?? null ), self::unpacked( empty( $live['complete'] ) ? null : $live['texts'] ?? null ) );
			if ( null === $ref || in_array( null, $list, true ) ) {
				continue;
			}
			$pair = AB_MCP_Sync_Pairs::find_live( $source_id, self::KIND, $ref );
			$pair = null === $pair ? array() : $pair;
			if ( is_wp_error( $pair ) ) {
				return $pair;
			}
			if ( ! in_array( $pair['state'] ?? 'active', array( 'active', 'unclear' ), true ) ) {
				continue;
			}
			$was = self::kept( $pair );
			if ( null === $was ) {
				$began = $began ?? AB_MCP_Sync_Start::translations( $source_id );
				if ( is_wp_error( $began ) ) {
					return $began;
				}
				$was = $began[ $ref ] ?? null;
			}
			$language = self::of( $ref )['language'];
			$now      = self::packed(
				self::began(
					$list[0],
					$list[1],
					$was,
					static function ( $key ) use ( &$open, $language, $live ) {
						$open[ $language ] = $open[ $language ] ?? self::open( $language, $live['ctx'] );
						return isset( $open[ $language ][ $key ] );
					}
				)
			);
			if ( array() !== $pair && 'active' === $pair['state'] && AB_MCP_Sync_Canon::VERSION === $pair['canon'] && ( $pair['base_extra']['texts'] ?? null ) === $now ) {
				continue;
			}
			$values = self::values( $pair, $line, $live, $now );
			if ( is_wp_error( AB_MCP_Sync_Pairs::encode_json( 'base_extra', $values['base_extra'] ) ) ) {
				// More texts than a pair keeps: they stay with their site.
				continue;
			}
			if ( array() === $pair ) {
				$done = AB_MCP_Sync_Pairs::create( array( 'source_id' => $source_id, 'kind' => self::KIND, 'live_ref' => $ref, 'staging_ref' => $ref, 'base_origin' => 'clone' ) + $values );
			} else {
				$done = self::rebased( $pair, $line, $live, $now );
			}
			if ( is_wp_error( $done ) ) {
				return $done;
			}
		}
		return true;
	}

	/**
	 * Of the texts of a language that stay as this site has another
	 * translation, or none: what both sites began from is what this site has,
	 * as the report a person read has it. So they go with the next question,
	 * and one this site changed since that report stays still. Nothing is
	 * written into the table. Who asks knows that this account may
	 * (taken_here()), and keeps what comes back for a «Cancel» of the question
	 * that follows (withdraw()).
	 *
	 * @param string $report_id The report.
	 * @param string $source_id The source of the confirmed key.
	 * @param string $language  The language.
	 * @return array<string,array<string,array{0:string|null,1:string|null}>>|WP_Error By ref and key what it was before (null for nothing), and what it is from now on.
	 */
	public static function release( $report_id, $source_id, $language ) {
		$found = AB_MCP_Sync_Report::find( $report_id, $source_id );
		$copy  = is_wp_error( $found ) ? $found : AB_MCP_Sync_Proposal::staging( (array) $found['head']['packages'] );
		$here  = is_wp_error( $copy ) ? $copy : AB_MCP_Sync_Proposal::live( $found );
		if ( is_wp_error( $here ) ) {
			return $here;
		}
		$of    = static fn( array $line ): bool => self::KIND === ( $line['kind'] ?? null ) && ! empty( $line['complete'] ) && ( self::of( $line['ref'] ?? null )['language'] ?? null ) === $language;
		$here  = array_column( array_filter( $here['lines'], $of ), null, 'ref' );
		$lines = array_filter( $copy['lines'], $of );
		return AB_MCP_Sync_Run::under_lock(
			static function () use ( $source_id, $lines, $here ) {
				$open = AB_MCP_Sync_Run::open_run();
				return null !== $open ? $open : AB_MCP_Sync_Pairs::transaction(
					static function () use ( $source_id, $lines, $here ) {
						$chosen = array();
						foreach ( $lines as $line ) {
							$live = $here[ $line['ref'] ] ?? null;
							$pair = null === $live ? null : AB_MCP_Sync_Pairs::find_live( $source_id, self::KIND, $line['ref'] );
							$is   = array( self::unpacked( $line['texts'] ?? null ), self::unpacked( $live['texts'] ?? null ), is_array( $pair ) && 'active' === $pair['state'] ? self::kept( $pair ) : null );
							if ( is_wp_error( $pair ) ) {
								return $pair;
							}
							if ( in_array( null, $is, true ) ) {
								continue;
							}
							$stay = array_fill_keys( array_keys( self::compare( ...$is ), self::STAYS, true ), true );
							if ( array() === $stay ) {
								continue;
							}
							$done = self::rebased( $pair, $line, $live, self::packed( array_intersect_key( $is[1], $stay ) + array_diff_key( $is[2], $stay ) ) );
							if ( is_wp_error( $done ) ) {
								return $done;
							}
							foreach ( $stay as $key => $any ) {
								$chosen[ $line['ref'] ][ $key ] = array( $is[2][ $key ] ?? null, $is[1][ $key ] ?? null );
							}
						}
						return $chosen;
					}
				);
			},
			AB_MCP_Sync_Pickup::said( 'pairs' )->get_error_message()
		);
	}

	/**
	 * «Cancel» after release(): each of these texts has again what both sites
	 * began from before it, where the pair still has what release() put there.
	 *
	 * @param string $source_id The source of the confirmed key.
	 * @param array  $chosen    What release() gave.
	 * @return true|WP_Error
	 */
	public static function withdraw( $source_id, array $chosen ) {
		return AB_MCP_Sync_Run::under_lock(
			static function () use ( $source_id, $chosen ) {
				$open = AB_MCP_Sync_Run::open_run();
				return null !== $open ? $open : AB_MCP_Sync_Pairs::transaction(
					static function () use ( $source_id, $chosen ) {
						foreach ( $chosen as $ref => $texts ) {
							$pair = AB_MCP_Sync_Pairs::find_live( $source_id, self::KIND, (string) $ref );
							$base = is_array( $pair ) && 'active' === $pair['state'] ? self::kept( $pair ) : null;
							if ( is_wp_error( $pair ) ) {
								return $pair;
							}
							$now = (array) $base;
							foreach ( null === $base ? array() : $texts as $key => list( $was, $is ) ) {
								if ( ( $base[ $key ] ?? null ) === $is ) {
									unset( $now[ $key ] );
									$now += null === $was ? array() : array( $key => $was );
								}
							}
							$done = $now === (array) $base ? true : self::rebased( $pair, array( 'hash' => $pair['base_staging'] ), array( 'hash' => $pair['base_live'] ), self::packed( $now ) );
							if ( is_wp_error( $done ) ) {
								return $done;
							}
						}
						return true;
					}
				);
			},
			AB_MCP_Sync_Pickup::said( 'pairs' )->get_error_message()
		);
	}

	/**
	 * A pair with another list of what both sites began from.
	 *
	 * @param array  $pair The pair; an unclear one counts again.
	 * @param array  $line The line of the copy.
	 * @param array  $live That of this site.
	 * @param string $now  The list (packed()).
	 * @return array|WP_Error
	 */
	private static function rebased( array $pair, array $line, array $live, $now ) {
		$values = self::values( $pair, $line, $live, $now );
		$hash   = AB_MCP_Sync_Pairs::snapshot_hash( AB_MCP_Sync_Pairs::snapshot( $pair['id'] ) );
		return 'active' === $pair['state'] ? AB_MCP_Sync_Pairs::rebase( $pair['id'], $values + array( 'base_origin' => 'clone' ), $hash ) : AB_MCP_Sync_Pairs::realign( $pair['id'], $values, $hash, true );
	}

	/**
	 * What the pair of a bundle keeps.
	 *
	 * @param array  $pair The pair; empty for a new one.
	 * @param array  $line The line of the copy.
	 * @param array  $live That of this site.
	 * @param string $now  The list (packed()).
	 * @return array
	 */
	private static function values( array $pair, array $line, array $live, $now ) {
		return array(
			'canon'        => AB_MCP_Sync_Canon::VERSION,
			'base_live'    => (string) $live['hash'],
			'base_staging' => (string) $line['hash'],
			'base_extra'   => array( 'texts' => $now ) + (array) ( $pair['base_extra'] ?? array() ),
		);
	}

	/**
	 * The originals of a language this site has without a translation, open or
	 * emptied by a person, by their keys.
	 *
	 * @param string $language The language.
	 * @param array  $ctx      AB_MCP_Sync_Canon::context().
	 * @return array<string,true>
	 */
	private static function open( $language, array $ctx ) {
		global $wpdb;
		$table = self::table( $language );
		$out   = array();
		$after = 0;
		do {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- the table of the plugin (table()); read past every cache.
			$rows = null === $table ? array() : (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, original FROM `$table` WHERE id > %d AND status NOT IN ( %d, %d ) ORDER BY id LIMIT %d", $after, self::BY_MACHINE[0], self::BY_MACHINE[1], self::PAGE ), ARRAY_A );
			foreach ( $rows as $row ) {
				$after = (int) $row['id'];
				$out[ self::key_of( (string) $row['original'], $ctx ) ] = true;
			}
		} while ( count( $rows ) === self::PAGE );
		return $out;
	}

	/* ------------------------------------------------------------- reading */

	/**
	 * A table once per request: the rows a person or a block made, by their
	 * bundle, and whether a machine translated anything. Only the number and
	 * the original of each row. Null where it does not read.
	 *
	 * @param string $table The table.
	 * @param array  $ctx   AB_MCP_Sync_Canon::context().
	 * @return array{ids:array<string,int[]>,machine:bool}|null
	 */
	private static function pass( $table, array $ctx ) {
		global $wpdb;
		if ( isset( self::$passed[ $table ] ) ) {
			return self::$passed[ $table ];
		}
		$ids   = array_fill_keys( self::BUNDLES, array() );
		$after = 0;
		do {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- the table of the plugin (table()); read past every cache.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, original FROM `$table` WHERE id > %d AND ( status = %d OR block_type <> 0 ) ORDER BY id LIMIT %d", $after, self::BY_HAND, self::PAGE ), ARRAY_A );
			if ( ! is_array( $rows ) || '' !== (string) $wpdb->last_error ) {
				return null;
			}
			foreach ( $rows as $row ) {
				$after = (int) $row['id'];
				$ids[ self::key_of( (string) $row['original'], $ctx )[0] ][] = $after;
			}
		} while ( count( $rows ) === self::PAGE );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- as above.
		$machine = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `$table` WHERE status IN ( %d, %d ) LIMIT 1", ...self::BY_MACHINE ) );
		if ( '' !== (string) $wpdb->last_error ) {
			return null;
		}
		self::$passed[ $table ] = array( 'ids' => $ids, 'machine' => null !== $machine );
		return self::$passed[ $table ];
	}

	/** Read the tables anew: after something was written into one. */
	public static function forget() {
		self::$passed = array();
	}

	/**
	 * A bundle of this site: texts, the value of each by key; pairs, of the
	 * ordinary ones by key the original and the translation; machine, whether
	 * the language has a translation of a machine; complete, whether its rows
	 * read. Null where this site has no such bundle.
	 *
	 * @param mixed $ref    Its ref.
	 * @param array $source AB_MCP_Sync_Inventory::source().
	 * @return array{texts:array<string,string>,pairs:array<string,string[]>,machine:bool,complete:bool}|null
	 */
	public static function read( $ref, array $source ) {
		$of    = self::of( $ref );
		$is    = self::languages();
		$table = null === $of || $of['main'] !== $is['main'] || ! in_array( $of['language'], $is['all'], true ) ? null : self::table( $of['language'] );
		if ( null === $table ) {
			return null;
		}
		$ctx  = (array) ( $source['ctx'] ?? array() );
		$pass = self::pass( $table, $ctx );
		$rows = null === $pass ? null : self::rows( $table, $pass['ids'][ $of['bundle'] ] );
		if ( null === $rows ) {
			return array( 'texts' => array(), 'pairs' => array(), 'machine' => false, 'complete' => false );
		}
		return self::listed( $rows, $ctx ) + array( 'machine' => $pass['machine'], 'complete' => true );
	}

	/**
	 * Rows of a table by their numbers, only the columns the takeover reads.
	 *
	 * @param string $table The table.
	 * @param int[]  $ids   Numbers.
	 * @return array[]|null Null where they do not read.
	 */
	private static function rows( $table, array $ids ) {
		global $wpdb;
		$out = array();
		foreach ( array_chunk( $ids, self::ROWS ) as $some ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- the table of the plugin (table()) and numbers of its rows; read past every cache.
			$rows = $wpdb->get_results( "SELECT id, original, translated, status, block_type FROM `$table` WHERE id IN ( " . implode( ', ', array_map( 'intval', $some ) ) . ' )', ARRAY_A );
			if ( ! is_array( $rows ) || '' !== (string) $wpdb->last_error ) {
				return null;
			}
			array_push( $out, ...$rows );
		}
		return $out;
	}

	/**
	 * The texts of rows, as the list has them: originals are the same only
	 * byte for byte, for the database takes great and small letters for one.
	 *
	 * @param array[] $rows Rows.
	 * @param array   $ctx  AB_MCP_Sync_Canon::context(); copy on the staging copy.
	 * @return array{texts:array<string,string>,pairs:array<string,string[]>}
	 */
	public static function listed( array $rows, array $ctx ) {
		require_once __DIR__ . '/class-sync-export.php';
		$copy = ! empty( $ctx['copy'] );
		$of   = array();
		foreach ( $rows as $row ) {
			$block = 0 !== (int) $row['block_type'];
			if ( $block || ( self::BY_HAND === (int) $row['status'] && '' !== trim( (string) $row['translated'] ) ) ) {
				$of[ (string) $row['original'] ][] = array( (string) $row['translated'], $block );
			}
		}
		$texts = array();
		$pairs = array();
		foreach ( $of as $original => $all ) {
			$original = (string) $original;
			$words    = array_column( $all, 0 );
			$clean    = array() === array_filter( $words, static fn( string $one ): bool => ! AB_MCP_Sync_Export::clean( self::KIND, array( array( $original, $one ) ) ) );
			if ( ! $clean && $copy ) {
				continue;
			}
			$key  = self::key_of( $original, $ctx );
			$goes = $clean && 1 === count( $all ) && ! $all[0][1] && self::ordinary( $original, $words[0] );
			if ( $goes ) {
				$pairs[ $key ] = array( $original, $words[0] );
			}
			sort( $words, SORT_STRING );
			$texts[ $key ][] = $goes ? self::value_of( $words[0] ) : self::HELD . substr( md5( implode( "\n", array_map( static fn( string $one ): string => self::addressed( $one ) ? self::neutral( $one, $ctx ) : $one, $words ) ) ), 0, self::VALUE - 1 );
		}
		foreach ( $texts as $key => $values ) {
			sort( $values, SORT_STRING );
			$texts[ $key ] = 1 === count( $values ) ? $values[0] : self::HELD . substr( md5( implode( '', $values ) ), 0, self::VALUE - 1 );
		}
		// What one text alone does not say, two beside each other may: the one that does goes as well, never the bundle.
		for ( $pairs = self::sorted( array_filter( $pairs, static fn( $key ): bool => ! self::held( $texts[ $key ] ), ARRAY_FILTER_USE_KEY ) ); $copy && ! AB_MCP_Sync_Export::clean( self::KIND, array_values( $pairs ) ); ) {
			$last = self::first_unclean( $pairs );
			unset( $pairs[ $last ], $texts[ $last ] );
		}
		return array(
			'texts' => self::sorted( $texts ),
			'pairs' => $pairs,
		);
	}

	/**
	 * The key of the text with which a list that is not clean begins not to be.
	 *
	 * @param array<string,string[]> $pairs Texts by key, not clean together.
	 * @return string
	 */
	private static function first_unclean( array $pairs ) {
		$keys = array_keys( $pairs );
		$good = 0;
		$bad  = count( $keys );
		while ( $bad - $good > 1 ) {
			$half = intdiv( $good + $bad, 2 );
			if ( AB_MCP_Sync_Export::clean( self::KIND, array_values( array_slice( $pairs, 0, $half, true ) ) ) ) {
				$good = $half;
			} else {
				$bad = $half;
			}
		}
		return (string) $keys[ $bad - 1 ];
	}

	/**
	 * Whether a text and its translation may go to another website: no
	 * address, no tag, not too long, and a translation the plugin stores as it
	 * is, but for blanks at its ends.
	 *
	 * @param string $original   Original.
	 * @param string $translated Translation.
	 * @return bool
	 */
	public static function ordinary( $original, $translated ) {
		if ( self::addressed( $original ) || self::addressed( $translated ) || strlen( $original ) > self::LONGEST || strlen( $translated ) > self::LONGEST ) {
			return false;
		}
		return function_exists( 'trp_sanitize_string' ) && trim( (string) trp_sanitize_string( $translated ) ) === trim( $translated );
	}
}
