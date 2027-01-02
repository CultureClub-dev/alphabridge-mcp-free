<?php
/**
 * The popups of Popup Maker and their themes, as objects of the takeover: the
 * one place that says how the two sites read them, and what of a popup the
 * click understands. Read in Popup Maker 1.25.1.
 *
 * WHERE THEY ARE READ SO (on()): Popup Maker runs here, and this site has a
 * writer for a popup, which AlphaBridge Pro registers; a copy that answers its
 * live site reads them so where that site announced it (AB_MCP_Sync_Order::
 * READS). Everywhere else a popup is of a type nobody knows, line by line as
 * in the version before, also the popups of this site where the copy of a
 * report read its own that way (as_the_copy()).
 *
 * WHAT IS EACH SITE'S OWN (rows()) and in no comparison, no package and no
 * journal: what the plugin counts (AB_MCP_Sync_Exclusions::COUNTS) and notes
 * beside one (OWN), and its categories and tags (TAXONOMIES). A popup without
 * the field enabled is switched on, as the plugin takes it. Its name (post_name)
 * is not compared: the plugin makes it anew from the title.
 *
 * ITS SETTINGS are a tree of which the click understands a fixed list: the
 * theme, the conditions EVERYWHERE, NAMED and IDS, the triggers and the cookies
 * below. The numbers of pages in it are references (targets()); every other
 * number is a plain value. Anything else is FOREIGN (foreign()): it stands in
 * the form as it is stored, and goes only where the popup here has the very same
 * (held()).
 *
 * WHERE A POPUP SHOWS is more than its conditions say: a menu item, a shortcode
 * or a class loads it there whatever they say, and one that opens by itself then
 * opens there. So one of the copy that opens by itself and has conditions stays
 * while this site loads it at a place the copy does not (places(), held()).
 *
 * The line of a popup says this beside its form (said(), the field popup): on
 * (beside it private or future, where nobody sees it yet), alone,
 * called|<place>|<time it was made, of a widget its area>, other|<hash of what is foreign>, old
 * (its data is of a version the plugin still has to change), cta (it has a Call
 * to Action, an entry of its own no click takes).
 *
 * WHILE ITS WRITER WRITES ONE, or puts it back, it is switched off, with a note
 * beside it (OFF, mark()): only whole it comes on again. A request that ends in
 * between leaves it off, so no visitor sees half of it.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-sync-canon.php';
require_once __DIR__ . '/class-sync-refs.php';
require_once __DIR__ . '/class-sync-rows.php';
require_once __DIR__ . '/class-sync-forms.php';

/**
 * Class AB_MCP_Sync_Popups
 */
final class AB_MCP_Sync_Popups {

	/** The type of post of a popup, and of a theme of popups. */
	const POPUP = 'popup';
	const THEME = 'popup_theme';

	/** The word a live site announces that it reads them so with (AB_MCP_Sync_Order::READS). */
	const WORD = 'popups';

	/** The field of its settings. */
	const SETTINGS = 'popup_settings';

	/**
	 * Of each type the field with the version of its data, the fields only an
	 * old version has (where that one is missing, the plugin takes one with them
	 * for an old one, any other for one of now), and the fields whose numbers are
	 * values or known references.
	 */
	const TYPES = array(
		self::POPUP => array(
			'version' => 'data_version',
			'before'  => array( 'popup_theme', 'popup_display' ),
			'fields'  => array( 'enabled', self::SETTINGS, 'popup_title' ),
		),
		self::THEME => array(
			'version' => 'popup_theme_data_version',
			'before'  => array( 'popup_theme_overlay_background_color', 'popup_theme_overlay' ),
			'fields'  => array( 'popup_theme_settings' ),
		),
	);

	/** The version of the data of both (model_version); one below is changed by the plugin as it is shown. */
	const VERSION = 3;

	/** What the plugin notes beside either for this site alone. */
	const OWN = array( 'data_version', 'popup_theme_data_version', '_pum_built_in', '_pum_user_modified', '_pum_default_theme' );

	/**
	 * The note of a writer at a popup it switched off for the time it writes it: in
	 * no comparison and no package (AB_MCP_Sync_Exclusions::POST_META_PREFIXES). An
	 * array: enabled, the values of that field it gets once it is whole; whole, the
	 * states it is whole in, by their hashes; seen, whether visitors saw it before;
	 * back, whether a way back is under way.
	 */
	const OFF = '_ab_mcp_popup_off';

	/** The categories and tags of popups, which sort the list in wp-admin and nothing else. */
	const TAXONOMIES = array( 'popup_category', 'popup_tag' );

	/** The conditions that name nothing. */
	const EVERYWHERE = array( 'is_front_page', 'is_home', 'is_search', 'is_404', 'page_all', 'post_all' );

	/** The conditions that name pages or posts in settings.selected: each in a list; as a text with commas. */
	const NAMED = array( 'page_selected', 'post_selected', 'page_children', 'page_ancestors' );
	const IDS   = array( 'page_ID', 'post_ID' );

	/** What a number of theirs may name. */
	const PAGES = array( 'page', 'post' );

	/** The triggers that name nothing. */
	const TRIGGERS = array( 'click_open', 'auto_open' );

	/** The events of a cookie that name nothing. */
	const COOKIES = array( 'on_popup_close', 'on_popup_open', 'on_popup_conversion', 'pum_sub_form_success', 'pum_sub_form_already_subscribed', 'manual' );

	/** The trigger and the event that can name a form: known where theirs is any, that of the plugin itself, or any of one plugin (…_any). */
	const FORM = 'form_submission';

	/** Why a popup stays: this site loads it at a place the copy does not; it has what the click cannot check. Words of the fact form, as AB_MCP_Sync_Forms::POPUP. */
	const CALLED = 'popup_called';
	const UNREAD = 'popup_unread';

	/** The states of a popup that shows, or does by itself once its time comes. */
	const SHOWN = array( 'publish', 'private', 'future' );

	/* ------------------------------------------------- where they are read */

	/**
	 * Whether this site reads popups as objects (see the top).
	 *
	 * @return bool
	 */
	public static function on() {
		if ( null === AB_MCP_Sync_Exclusions::$reads ) {
			require_once __DIR__ . '/class-sync-engine.php';
			$asks = null !== AB_MCP_Sync_Engine::writer( 'post', self::POPUP );
		} else {
			$asks = in_array( self::WORD, AB_MCP_Sync_Exclusions::$reads, true );
		}
		return $asks && AB_MCP_Sync_Forms::runs( AB_MCP_Sync_Forms::POPUPS );
	}

	/**
	 * Whether a post of this type is one of them here.
	 *
	 * @param mixed $type Its type.
	 * @return bool
	 */
	public static function is( $type ) {
		return is_string( $type ) && isset( self::TYPES[ $type ] ) && self::on();
	}

	/**
	 * Run something that reads this site as the version before did.
	 *
	 * @param callable $run What reads.
	 * @return mixed What it gives.
	 */
	public static function as_before( callable $run ) {
		$was                           = AB_MCP_Sync_Exclusions::$reads;
		AB_MCP_Sync_Exclusions::$reads = array();
		try {
			return $run();
		} finally {
			AB_MCP_Sync_Exclusions::$reads = $was;
		}
	}

	/**
	 * Whether the copy read its popups as the version before did, where this site
	 * reads them as objects: one of its lines has the lock of a type nobody
	 * knows. An older version, one on which Popup Maker does not run, or a
	 * package of an assistant.
	 *
	 * @param array[] $lines The lines of the copy.
	 * @return bool
	 */
	public static function read_before( array $lines ) {
		foreach ( $lines as $line ) {
			if ( isset( self::TYPES[ (string) ( $line['identity']['post_type'] ?? '' ) ] ) && self::unknown( $line ) ) {
				return self::on();
			}
		}
		return false;
	}

	/**
	 * Run what reads this site for a report, its popups as those of the copy
	 * were read: two readings of one popup nobody changed are never the same.
	 *
	 * @param bool     $before read_before() of the copy.
	 * @param callable $run    What reads.
	 * @return mixed What it gives.
	 */
	public static function as_the_copy( $before, callable $run ) {
		return $before ? self::as_before( $run ) : $run();
	}

	/**
	 * Whether a line has the lock of a type nobody knows.
	 *
	 * @param mixed $line The line.
	 * @return bool
	 */
	public static function unknown( $line ) {
		return in_array( 'post_type:*', array_column( (array) ( $line['locks'] ?? array() ), 'key' ), true );
	}

	/* ------------------------------------------------------- what is read */

	/**
	 * The fields and terms of a popup or a theme without what is each site's
	 * own, for both readers: that of the inventory and the packages
	 * (AB_MCP_Sync_Kind_Post::rows()), and that of the journal and «Undo»
	 * (AB_MCP_Sync_Post_Writer::current()).
	 *
	 * @param string  $type Its type, one of TYPES.
	 * @param array[] $meta Its meta rows.
	 * @param array[] $tax  Its terms.
	 * @return array{meta:array[],tax:array[],old:bool} old: its data is of a version before VERSION.
	 */
	public static function rows( $type, array $meta, array $tax ) {
		$all  = array_column( $meta, 'value', 'key' );
		$out  = array_merge( self::OWN, AB_MCP_Sync_Exclusions::COUNTS[ $type ] ?? array() );
		$is   = (int) ( $all[ self::TYPES[ $type ]['version'] ] ?? 0 );
		$old  = array() !== array_filter( array_intersect_key( $all, array_flip( self::TYPES[ $type ]['before'] ) ) );
		$meta = array_values( array_filter( $meta, static fn( $one ): bool => ! in_array( $one['key'], $out, true ) && ( 'enabled' !== $one['key'] || '' !== (string) $one['value'] ) ) );
		if ( self::POPUP === $type && ! in_array( 'enabled', array_column( $meta, 'key' ), true ) ) {
			$meta[] = array(
				'meta_id' => 0,
				'key'     => 'enabled',
				'value'   => '1',
			);
		}
		return array(
			'meta' => $meta,
			'tax'  => array_values( array_filter( $tax, static fn( $one ): bool => ! in_array( $one['taxonomy'], self::TAXONOMIES, true ) ) ),
			'old'  => $is > 0 ? $is < self::VERSION : $old,
		);
	}

	/**
	 * The note of its writer at a popup that is off for it (OFF); none where
	 * somebody switched it on since.
	 *
	 * @param array[]|null $meta Its meta rows, as stored.
	 * @return array{enabled:string[],whole:string[],seen:bool,back:bool}|null
	 */
	public static function mark( $meta ) {
		$of   = static fn( string $key ): array => array_values( array_map( 'strval', array_column( array_filter( (array) $meta, static fn( $one ): bool => $key === $one['key'] ), 'value' ) ) );
		$read = AB_MCP_Sync_Canon::unserialized( $of( self::OFF )[0] ?? '' );
		$is   = $read['ok'] && is_array( $read['value'] ) ? $read['value'] : array();
		return array( '0' ) === array_values( array_unique( $of( 'enabled' ) ) ) && is_array( $is['enabled'] ?? null ) && is_array( $is['whole'] ?? null ) ? $is + array(
			'seen' => false,
			'back' => false,
		) : null;
	}

	/**
	 * The popups of this site that are off only until their writer is through with
	 * them, which a request that ended left so.
	 *
	 * @return array<int,string> By its number its name.
	 */
	public static function switched_off() {
		$out = array();
		foreach ( (array) AB_MCP_Sync_Rows::meta_by_key( self::OFF, 0, 20 ) as $one ) {
			$id   = (int) ( $one['post_id'] ?? 0 );
			$mark = self::mark( AB_MCP_Sync_Rows::meta( 'post', $id ) );
			$row  = null === $mark || 0 === (int) ( $mark['enabled'][0] ?? 1 ) ? null : AB_MCP_Sync_Rows::post( $id );
			if ( is_array( $row ) ) {
				$out[ $id ] = '' === trim( (string) $row['post_title'] ) ? '#' . $id : (string) $row['post_title'];
			}
		}
		return $out;
	}

	/**
	 * What the card says of one.
	 *
	 * @param string $name Its name.
	 * @return string
	 */
	public static function off_text( $name ) {
		/* translators: %s: the name of a popup. It follows the sentence that the click stopped in the middle of a change, and asks to click Put this state live or Undo. */
		return sprintf( __( 'Until then, the popup “%s” is switched off on the live site.', 'alphabridge-mcp' ), $name );
	}

	/**
	 * Whether a field of a popup or a theme is read here, so that no number of
	 * it is one nobody knows.
	 *
	 * @param mixed  $type Its type.
	 * @param string $key  Meta key.
	 * @return bool
	 */
	public static function reads( $type, $key ) {
		return self::is( $type ) && in_array( $key, self::TYPES[ $type ]['fields'], true );
	}

	/**
	 * The canonical form of such a field.
	 *
	 * @param mixed  $type Its type.
	 * @param string $key  Meta key.
	 * @param string $raw  As stored.
	 * @param array  $ctx  Context.
	 * @param array  $acc  Accumulator.
	 * @return mixed Null for any other field.
	 */
	public static function form( $type, $key, $raw, array $ctx, array &$acc ) {
		if ( ! self::reads( $type, $key ) ) {
			return null;
		}
		$at       = 'meta:' . $key;
		$settings = self::settings( $key, $raw );
		if ( null === $settings ) {
			return AB_MCP_Sync_Canon::value( $raw, $ctx, $acc, 'post', $at, AB_MCP_Sync_Refs::tree_leaf( array(), $ctx, $acc, $at ) );
		}
		// The name of the theme beside its number: that of the theme each site has.
		unset( $settings['theme_slug'] );
		list( $paths, $texts ) = self::paths( $settings );
		$foreign               = array_keys( self::foreign( $settings ) );
		$plain                 = AB_MCP_Sync_Refs::tree_leaf( $paths, $ctx, $acc, $at );
		$leaf                  = static function ( $value, $path ) use ( $plain, $texts, $foreign ) {
			if ( self::within( $path, $foreign ) ) {
				return $value;
			}
			return isset( $texts[ $path ] ) ? array_map( static fn( string $id ) => $plain( $id, $path ), $texts[ $path ] ) : $plain( $value, $path );
		};
		return AB_MCP_Sync_Canon::value( serialize( $settings ), $ctx, $acc, 'post', $at, $leaf ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- read right here, stored nowhere.
	}

	/**
	 * The references of the settings of a popup, as AB_MCP_Sync_Elementor::
	 * named() gives those of a page: the number and the types it may be of.
	 *
	 * @param mixed  $type The type of the post.
	 * @param string $key  Meta key.
	 * @param string $raw  As stored.
	 * @return array|null Null for any other field, or settings that do not read.
	 */
	public static function named( $type, $key, $raw ) {
		$settings = self::reads( $type, $key ) ? self::settings( $key, $raw ) : null;
		return null === $settings ? null : self::targets( $settings );
	}

	/**
	 * How those settings are written with the numbers and addresses of this site
	 * (AB_MCP_Sync_Refs::rewrite_value()): what is foreign as it is, a text of
	 * numbers number by number, and the name of the theme that of the one here.
	 *
	 * @param string $raw As stored on the copy.
	 * @return callable function( $value, string $path, array &$plan, bool &$changed ): mixed
	 */
	public static function rewriter( $raw ) {
		$settings              = (array) self::settings( self::SETTINGS, $raw );
		list( $paths, $texts ) = self::paths( $settings );
		$foreign               = array_keys( self::foreign( $settings ) );
		$plain                 = AB_MCP_Sync_Refs::tree_rewriter( $paths );
		$theme                 = (int) ( self::targets( $settings )['theme_id'][0] ?? 0 );
		return static function ( $value, $path, &$plan, &$changed ) use ( $plain, $texts, $foreign, $theme ) {
			if ( self::within( $path, $foreign ) ) {
				return $value;
			}
			if ( 'theme_slug' === $path ) {
				$here    = $theme > 0 ? AB_MCP_Sync_Rows::post( (int) ( $plan['map']['post'][ $theme ] ?? 0 ) ) : null;
				$name    = is_array( $here ) ? (string) $here['post_name'] : $value;
				$changed = $changed || $name !== $value;
				return $name;
			}
			if ( ! isset( $texts[ $path ] ) ) {
				return $plain( $value, $path, $plan, $changed );
			}
			$mine = false;
			$ids  = array();
			foreach ( $texts[ $path ] as $id ) {
				$ids[] = $plain( $id, $path, $plan, $mine );
			}
			$changed = $changed || $mine;
			return $mine ? implode( ', ', $ids ) : $value;
		};
	}

	/**
	 * The settings of a popup, unpacked.
	 *
	 * @param string $key Meta key.
	 * @param string $raw As stored.
	 * @return array|null Null for any other field, or where they do not read.
	 */
	private static function settings( $key, $raw ) {
		$read = self::SETTINGS === $key ? AB_MCP_Sync_Canon::unserialized( $raw ) : array( 'ok' => false );
		return $read['ok'] && is_array( $read['value'] ) ? $read['value'] : null;
	}

	/**
	 * Whether a path is one of these or below one.
	 *
	 * @param string   $path  The path.
	 * @param string[] $these Paths.
	 * @return bool
	 */
	private static function within( $path, array $these ) {
		foreach ( $these as $one ) {
			if ( $path === $one || 0 === strpos( $path, $one . '.' ) ) {
				return true;
			}
		}
		return false;
	}

	/* ------------------------------------------------- what the click knows */

	/**
	 * The entries of the settings: each condition, trigger and cookie.
	 *
	 * @param array $settings The settings.
	 * @return array<string,array{0:string,1:mixed}> By its path its kind (conditions, triggers, cookies) and itself; a list that is none as one entry of it.
	 */
	private static function entries( array $settings ) {
		$out = array();
		foreach ( array( 'conditions', 'triggers', 'cookies' ) as $kind ) {
			$list = $settings[ $kind ] ?? array();
			$list = '' === $list || null === $list ? array() : $list;
			if ( ! is_array( $list ) ) {
				$out[ $kind ] = array( $kind, $list );
				continue;
			}
			foreach ( $list as $i => $one ) {
				if ( 'conditions' !== $kind || ! is_array( $one ) ) {
					$out[ "$kind.$i" ] = array( $kind, $one );
					continue;
				}
				foreach ( $one as $n => $condition ) {
					$out[ "$kind.$i.$n" ] = array( $kind, $condition );
				}
			}
		}
		return $out;
	}

	/**
	 * What of the settings the click does not know.
	 *
	 * @param array $settings The settings.
	 * @return array<string,array> By its path, as entries().
	 */
	private static function foreign( array $settings ) {
		return array_filter( self::entries( $settings ), static fn( array $one ): bool => ! self::known( ...$one ) );
	}

	/**
	 * Whether the click knows an entry.
	 *
	 * @param string $kind conditions, triggers or cookies.
	 * @param mixed  $one  The entry.
	 * @return bool
	 */
	private static function known( $kind, $one ) {
		if ( ! is_array( $one ) ) {
			return false;
		}
		if ( 'conditions' === $kind ) {
			$is = $one['target'] ?? null;
			return array() === array_diff_key( $one, array_flip( array( 'target', 'not_operand', 'settings' ) ) )
				&& ( in_array( $is, self::EVERYWHERE, true ) || ( in_array( $is, array_merge( self::NAMED, self::IDS ), true ) && null !== self::selected( $one ) ) );
		}
		$is   = $one[ 'triggers' === $kind ? 'type' : 'event' ] ?? null;
		$form = $one['settings']['form'] ?? 'any';
		return in_array( $is, 'triggers' === $kind ? self::TRIGGERS : self::COOKIES, true )
			|| ( self::FORM === $is && is_string( $form ) && ( in_array( $form, array( 'any', 'pumsubform' ), true ) || '_any' === substr( $form, -4 ) ) );
	}

	/**
	 * The numbers a condition names.
	 *
	 * @param array $one The condition.
	 * @return array|null A list by its keys, or a text of them as a list of its numbers under text; null where one is no plain number.
	 */
	private static function selected( array $one ) {
		$of = $one['settings']['selected'] ?? array();
		if ( is_string( $of ) || is_int( $of ) ) {
			$ids = (array) preg_split( '/[\s,]+/', (string) $of, -1, PREG_SPLIT_NO_EMPTY );
			return count( $ids ) === count( preg_grep( '/^[1-9][0-9]{0,17}\z/', $ids ) ) ? array( 'text' => $ids ) : null;
		}
		return is_array( $of ) && count( $of ) === count( array_filter( $of, static fn( $id ): bool => ( is_int( $id ) || is_string( $id ) ) && 1 === preg_match( '/^[1-9][0-9]{0,17}\z/', (string) $id ) ) ) ? $of : null;
	}

	/**
	 * The references of the settings: the theme, and each page of a condition
	 * the click knows.
	 *
	 * @param array $settings The settings.
	 * @return array<string,array{0:int|string,1:string[]}> By its path, of a number in a text with # and its place after it: the number and the types it may be of.
	 */
	private static function targets( array $settings ) {
		$theme = $settings['theme_id'] ?? null;
		$out   = ( is_int( $theme ) || is_string( $theme ) ) && 1 === preg_match( '/^[1-9][0-9]{0,17}\z/', (string) $theme ) ? array( 'theme_id' => array( $theme, array( self::THEME ) ) ) : array();
		foreach ( self::entries( $settings ) as $path => $one ) {
			if ( 'conditions' !== $one[0] || ! self::known( ...$one ) || in_array( $one[1]['target'], self::EVERYWHERE, true ) ) {
				continue;
			}
			$ids = self::selected( $one[1] );
			foreach ( $ids['text'] ?? $ids as $i => $id ) {
				$out[ $path . '.settings.selected' . ( isset( $ids['text'] ) ? '#' : '.' ) . $i ] = array( $id, self::PAGES );
			}
		}
		return $out;
	}

	/**
	 * Their paths, for the readers of a tree (AB_MCP_Sync_Refs::tree_leaf()).
	 *
	 * @param array $settings The settings.
	 * @return array{0:array<string,true>,1:array<string,string[]>} Every path; of a text of numbers, by its path, its numbers.
	 */
	private static function paths( array $settings ) {
		$paths = array();
		$texts = array();
		foreach ( self::targets( $settings ) as $path => $one ) {
			list( $at, $n ) = explode( '#', $path, 2 ) + array( '', null );
			$paths[ $at ]   = true;
			if ( null !== $n ) {
				$texts[ $at ][] = (string) $one[0];
			}
		}
		return array( $paths, $texts );
	}

	/* --------------------------------------------- what its line says of it */

	/**
	 * The field popup of the line of a popup or a theme (see the top).
	 *
	 * @param int   $id   Its number.
	 * @param array $row  Its row.
	 * @param array $meta Its fields, of rows().
	 * @param bool  $old  old of rows().
	 * @return array{popup?:string[]}
	 */
	public static function said( $id, array $row, array $meta, $old ) {
		if ( ! self::is( $row['post_type'] ?? null ) ) {
			return array();
		}
		$own      = array_column( $meta, 'value', 'key' );
		$settings = self::settings( self::SETTINGS, $own[ self::SETTINGS ] ?? '' );
		$out      = $old ? array( 'old' ) : array();
		if ( self::POPUP === $row['post_type'] ) {
			$all      = self::entries( $settings ?? array() );
			$triggers = array_filter( $all, static fn( array $one ): bool => 'triggers' === $one[0] && 'click_open' !== ( $one[1]['type'] ?? null ) );
			$limits   = array_filter( $all, static fn( array $one ): bool => 'conditions' === $one[0] );
			$mark     = self::mark( $meta );
			// Off only until its writer is through with it, where visitors saw it before.
			$on       = ( 0 !== (int) ( $own['enabled'] ?? 1 ) || ( ! empty( $mark['seen'] ) && 0 !== (int) ( $mark['enabled'][0] ?? 1 ) ) ) && in_array( $row['post_status'], self::SHOWN, true );
			$out      = array_merge(
				$out,
				1 === preg_match( '~<!--\s+wp:popup-maker/cta-button[\s/]|\[pum_cta[\s\]]~', (string) ( $row['post_content'] ?? '' ) ) ? array( 'cta' ) : array(),
				$on ? ( 'publish' === $row['post_status'] ? array( 'on' ) : array( 'on', $row['post_status'] ) ) : array(),
				// Settings that do not read are foreign as a whole.
				array_values( array_unique( array_map( array( __CLASS__, 'other' ), null === $settings ? array( array( 'settings', (string) ( $own[ self::SETTINGS ] ?? '' ) ) ) : array_values( self::foreign( $settings ) ) ) ) )
			);
			if ( $on && array() !== $triggers && array() !== $limits ) {
				$out[] = 'alone';
				foreach ( (array) self::places( $id ) as $place => $at ) {
					$out[] = "called|$place|$at";
				}
			}
		}
		return array() === $out ? array() : array( 'popup' => $out );
	}

	/**
	 * What is foreign, by a hash.
	 *
	 * @param array $one An entry of foreign().
	 * @return string
	 */
	private static function other( array $one ) {
		return 'other|' . substr( hash( 'sha256', AB_MCP_Sync_Canon::encode( $one ) ), 0, 16 );
	}

	/**
	 * Every place of this site that loads a popup whatever its conditions say:
	 * a content or a widget that calls it (AB_MCP_Sync_Forms::called()) or has
	 * its class as the plugin looks for it, and a menu item that opens it or has
	 * its class. Only what visitors can see: no draft, nothing in the trash, no
	 * inactive widget.
	 *
	 * @param int $id The popup.
	 * @return array<string,int|string>|null By post:<number> or menu_item:<number> the time it was made, by widget:<id> its area; null where the rows do not read.
	 */
	public static function places( $id ) {
		$id    = (int) $id;
		$of    = AB_MCP_Sync_Forms::PLUGINS[ AB_MCP_Sync_Forms::POPUPS ];
		$texts = AB_MCP_Sync_Rows::contents_with( array_merge( $of['shortcodes'], $of['marks'] ), (string) $id, self::SHOWN );
		$items = AB_MCP_Sync_Rows::menu_items( array( '_pum_nav_item_options', '_menu_item_classes' ) );
		$rows  = AB_MCP_Sync_Rows::widget_rows();
		$areas = AB_MCP_Sync_Rows::option( 'sidebars_widgets' );
		if ( null === $texts || null === $items || null === $rows || null === $areas ) {
			return null;
		}
		$out   = array();
		foreach ( $texts as $one ) {
			// Its own text stands only where it is loaded already.
			if ( $id !== $one['id'] && self::loads( array( $one['content'] ), $id ) ) {
				$out[ 'post:' . $one['id'] ] = $one['made'];
			}
		}
		foreach ( $items['meta'] as $one ) {
			$value = AB_MCP_Sync_Canon::unserialized( $one['value'] )['value'];
			$value = is_array( $value ) ? $value : array();
			$has   = '_menu_item_classes' === $one['key']
				? array() !== preg_grep( '/^(?:(?!popmake-\d).)*popmake-' . $id . '(?!\d)/', array_filter( $value, 'is_string' ) )
				: (string) $id === ( is_scalar( $value['popup_id'] ?? null ) ? (string) $value['popup_id'] : '' );
			$row   = $has ? AB_MCP_Sync_Rows::post( $one['post_id'] ) : null;
			if ( is_array( $row ) && 'publish' === $row['post_status'] ) {
				$out[ 'menu_item:' . $one['post_id'] ] = AB_MCP_Sync_Rows::modified_at( $row['post_date_gmt'] );
			}
		}
		$areas = false === $areas ? array() : AB_MCP_Sync_Canon::unserialized( $areas['value'] )['value'];
		return $out + self::widget_places( $id, is_array( $areas ) ? $areas : array(), $rows );
	}

	/**
	 * The widgets that load a popup, for places(): each type is unpacked once.
	 *
	 * @param int                  $id    The popup.
	 * @param array                $areas The areas with their widgets.
	 * @param array<string,string> $rows  The settings of the widgets, by widget_<type>, as stored.
	 * @return array<string,string> By widget:<id> its area.
	 */
	public static function widget_places( $id, array $areas, array $rows ) {
		$own = array();
		$out = array();
		foreach ( array_diff_key( $areas, array_flip( array( 'wp_inactive_widgets', 'array_version' ) ) ) as $area => $widgets ) {
			foreach ( is_array( $widgets ) ? $widgets : array() as $widget ) {
				if ( 1 !== preg_match( '/^(.+)-(\d+)\z/', (string) $widget, $is ) || ! isset( $rows[ 'widget_' . $is[1] ] ) ) {
					continue;
				}
				$own[ $is[1] ] = $own[ $is[1] ] ?? (array) AB_MCP_Sync_Canon::unserialized( $rows[ 'widget_' . $is[1] ] )['value'];
				if ( self::loads( AB_MCP_Sync_Forms::texts_of_widget( $is[1], $own[ $is[1] ][ (int) $is[2] ] ?? null ), $id ) ) {
					$out[ 'widget:' . $widget ] = (string) $area;
				}
			}
		}
		return $out;
	}

	/**
	 * Whether one of these contents loads a popup.
	 *
	 * @param string[] $contents The contents.
	 * @param int      $id       The popup.
	 * @return bool
	 */
	private static function loads( array $contents, $id ) {
		return AB_MCP_Sync_Forms::called( $contents, $id, self::POPUP ) || array() !== preg_grep( '/class=[\'"][^"\']*?popmake-' . $id . '(?!\d)/', $contents );
	}

	/* ------------------------------------------------- whether it stays */

	/**
	 * Why a popup or a theme both sites have stays on the copy, by what the two
	 * lines say of it and where this site loads it; asked before the question
	 * and right before the write (judged()). Reads nothing.
	 *
	 * - Its data is old on one of the two sites, or it has a Call to Action.
	 * - It has something foreign the popup here has not; or any of it, where
	 *   the popup is switched off here and on on the copy, or nobody sees it
	 *   here yet and the copy has another state: then the click would switch on
	 *   what nobody checked.
	 * - It opens by itself under conditions, and this site loads it at a place
	 *   where the copy does not. The same place has the other number of its
	 *   pair, or, without one, the same number and the same time; a widget the
	 *   same number and the same area.
	 *
	 * @param string[]                      $there  The field popup of the line of the copy.
	 * @param string[]                      $here   That of the one here.
	 * @param array<string,int|string>|null $places places() of the one here; null where they do not read.
	 * @param array<int,int>                $map    The numbers of posts and menu items on the copy that have a pair => their number here.
	 * @return array{form:string,popup?:string}|null form: CALLED or UNREAD; popup: the place.
	 */
	public static function held( array $there, array $here, $places, array $map ) {
		$of    = static fn( array $said, string $what ): array => array_values( preg_grep( '/^' . $what . '\|/', $said ) );
		$other = $of( $there, 'other' );
		$state = static fn( array $said ): array => array_values( array_intersect( array( 'private', 'future' ), $said ) );
		$seen  = in_array( 'on', $here, true ) && ( array() === $state( $here ) || $state( $here ) === $state( $there ) );
		if ( array() !== array_intersect( array( 'old', 'cta' ), array_merge( $there, $here ) ) || array() !== array_diff( $other, $of( $here, 'other' ) )
			|| ( array() !== $other && in_array( 'on', $there, true ) && ! $seen ) ) {
			return array( 'form' => self::UNREAD );
		}
		if ( ! in_array( 'alone', $there, true ) || array() === $places ) {
			return null;
		}
		$same = array();
		foreach ( $of( $there, 'called' ) as $one ) {
			list( , $place, $at )  = explode( '|', $one, 3 ) + array( '', '', '' );
			list( $kind, $id )     = explode( ':', $place, 2 ) + array( '', '' );
			$to                    = 'widget' === $kind ? null : $map[ (int) $id ] ?? null;
			$same[ null === $to ? "$place|$at" : "$kind:$to" ] = true;
		}
		foreach ( $places ?? array( '' => 0 ) as $place => $at ) {
			if ( ! isset( $same[ $place ] ) && ! isset( $same[ "$place|$at" ] ) ) {
				return '' === $place ? array( 'form' => self::UNREAD ) : array(
					'form'  => self::CALLED,
					'popup' => (string) $place,
				);
			}
		}
		return null;
	}

	/**
	 * held() with the places of this site as they are now.
	 *
	 * @param string[]       $there   See held().
	 * @param string[]       $here    See held().
	 * @param int            $live_id The popup here.
	 * @param array<int,int> $map     See held().
	 * @return array|null
	 */
	public static function judged( array $there, array $here, $live_id, array $map ) {
		return self::held( $there, $here, in_array( 'alone', $there, true ) ? self::places( $live_id ) : array(), $map );
	}

	/**
	 * The same asked right before the write, of the popup here as it is now, and
	 * whether the plugin here knows each condition as the click does.
	 *
	 * @param array           $line    The line of the package.
	 * @param string          $kind    Its kind.
	 * @param string|int|null $live_id The object here, null for a new one.
	 * @param array           $ctx     The context of the run: its source and map.
	 * @return WP_Error|null
	 */
	public static function refusal( array $line, $kind, $live_id, array $ctx ) {
		if ( 'post' !== $kind || null === $live_id || ! self::is( $line['identity']['post_type'] ?? null ) ) {
			return null;
		}
		$here = AB_MCP_Sync_Db_Kinds::for_pair( 'post' )->canonical( array( 'kind' => 'post', 'ref' => (string) $live_id, 'source' => $ctx['source'] ) );
		$read = self::judged( (array) ( $line['popup'] ?? array() ), is_array( $here ) ? (array) ( $here['popup'] ?? array() ) : array(), (int) $live_id, (array) ( $ctx['map']['post'] ?? array() ) );
		$read = $read ?? ( self::answers_here( $line ) ? null : array( 'form' => self::UNREAD ) );
		if ( null === $read ) {
			return null;
		}
		$title = AB_MCP_Sync_Post_Writer::bytes( $line['content']['row']['post_title'] ?? '' );
		return AB_MCP_Sync_Post_Writer::locked( self::lock_of( $read['form'] ), self::CALLED === $read['form'] ? self::called_text( $title, $read['popup'] ) : self::unread_text(), $read );
	}

	/**
	 * Whether the plugin here has each condition of a popup of the copy, answered
	 * by its own function or that of WordPress it is named for: another plugin
	 * can take one over.
	 *
	 * @param array $line The line of the package.
	 * @return bool
	 */
	private static function answers_here( array $line ) {
		foreach ( (array) ( $line['content']['meta'] ?? array() ) as $pair ) {
			$settings = self::settings( AB_MCP_Sync_Post_Writer::bytes( $pair[0] ), AB_MCP_Sync_Post_Writer::bytes( $pair[1] ) ) ?? array();
			foreach ( self::entries( $settings ) as $one ) {
				if ( 'conditions' !== $one[0] || ! self::known( ...$one ) ) {
					continue;
				}
				$is = is_callable( array( 'PUM_Conditions', 'instance' ) ) ? \PUM_Conditions::instance()->get_condition( $one[1]['target'] )['callback'] ?? null : null;
				if ( ! in_array( $is, array( $one[1]['target'], array( 'PUM_ConditionCallbacks', 'post_type' ) ), true ) ) {
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * The lock of a popup that stays.
	 *
	 * @param string $why CALLED or UNREAD.
	 * @return string
	 */
	public static function lock_of( $why ) {
		return self::CALLED === $why ? AB_MCP_Sync_Forms::LOCK : '*:meta_without_rule';
	}

	/**
	 * Why a popup stays that this site loads at a place the copy does not.
	 *
	 * @param string $name  Its name.
	 * @param string $place The place, of places().
	 * @return string
	 */
	public static function called_text( $name, $place ) {
		/* translators: 1: the name of a popup, 2: the name of a menu item, a page or a widget of the live site. «Put this state live» is the button of this page. */
		return sprintf( __( '“%1$s” stays on the copy, because this popup opens by itself and “%2$s” loads it on other pages of the live site as well. It would open there too. Take the popup out of “%2$s” on the live site, then click Put this state live again.', 'alphabridge-mcp' ), $name, self::place_name( $place ) );
	}

	/**
	 * Why one stays that has what the click cannot check.
	 *
	 * @return string
	 */
	public static function unread_text() {
		return __( 'This contains something the click cannot check, a script for example, so it stays on the copy. Please make this change directly on the live site.', 'alphabridge-mcp' );
	}

	/**
	 * What a person knows a place of this site by.
	 *
	 * @param string $place The place, of places().
	 * @return string
	 */
	private static function place_name( $place ) {
		list( $kind, $id ) = explode( ':', (string) $place, 2 ) + array( '', '' );
		if ( 'widget' === $kind ) {
			return AB_MCP_Transfer_View::widget_name( $id );
		}
		$post = get_post( (int) $id );
		$name = ! is_object( $post ) ? '' : ( 'menu_item' === $kind ? wp_setup_nav_menu_item( $post )->title : $post->post_title );
		return '' === trim( (string) $name ) ? '#' . $id : (string) $name;
	}
}
