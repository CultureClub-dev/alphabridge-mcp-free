<?php
/**
 * The content types of a site beside posts and pages that the takeover takes
 * like a page: a portfolio, a team, testimonials. The one place that says
 * which; everything else asks goes().
 *
 * BY THE TYPE AND WHO REGISTERS IT, never by the name alone: three plugins
 * call a type of theirs portfolio, each with fields and categories of its
 * own. So a type goes only where it is
 *
 * - one of a plugin of PLUGINS, whose entries were measured to lie whole in the
 *   tables of WordPress (the post, its fields, its terms), or
 * - one the person made with Custom Post Type UI or Advanced Custom Fields
 *   (MADE), which stands in the rows of that plugin;
 *
 * and is registered in this request exactly once, by that plugin, and has a
 * page visitors can open. A type registered twice has the fields and terms of
 * one and the rights of the other. Whatever is not here stays as before: what
 * visitors send in, orders, logs and templates have pages as well.
 *
 * ON BOTH SITES: the line of an entry says its plugin (the theme of its
 * identity, as that of a template), and a line of the copy whose plugin is not
 * the one here, or whose type does not go here, gets the lock of every other
 * type (received()).
 *
 * A NEW ENTRY of the copy goes like a new page, where the writer AlphaBridge Pro
 * registers says that it makes one (can()): a version before this has a writer
 * of the same name that only writes over an entry both sites have. One that is
 * new by its type alone, such as a page turned into an entry, is no new one
 * (AB_MCP_Sync_Start::turned()).
 *
 * ONE DELETED ON THE COPY goes into the trash of this site like a page, where
 * that writer says so as well (AB_MCP_Sync_Out::page()); never one a visitor
 * sent in, nor one another plugin has on one of the two sites: the decision
 * asks the lines of both (AB_MCP_Sync_Decision::laid_there()), and the step the
 * entry here right before (AB_MCP_Sync_Out::stays()).
 *
 * ITS CATEGORIES, new and changed, go like those of posts, parents first, where
 * that writer says so as well (terms()), and where the same plugin has the
 * taxonomy on both sites: the line of a term says its plugin to the other site of
 * its pair, as that of an entry does. With a version before, or another plugin,
 * the lock of every other taxonomy stays; such a category has only its pair, so
 * that an entry finds it on the other site (AB_MCP_Sync_Pickup::open_locks()).
 * One deleted on the copy stays here. An entry goes only into a category that is
 * still the one of its pair (AB_MCP_Sync_Decision::own_categories()).
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Sync_Types
 */
final class AB_MCP_Sync_Types {

	/**
	 * The plugins by their folder, each type with its own taxonomies. Measured
	 * with Jetpack 16.5.3, Portfolio Post Type 1.1.2, Visual Portfolio 4.1.0,
	 * Strong Testimonials 3.4.0, Radius Team 6.0.8 and Sydney Toolbox 1.37.
	 */
	const PLUGINS = array(
		'jetpack'             => array(
			'jetpack-portfolio'   => array( 'jetpack-portfolio-type', 'jetpack-portfolio-tag' ),
			'jetpack-testimonial' => array(),
		),
		'portfolio-post-type' => array(
			'portfolio' => array( 'portfolio_category', 'portfolio_tag' ),
		),
		'visual-portfolio'    => array(
			'portfolio' => array( 'portfolio_category', 'portfolio_tag' ),
		),
		'strong-testimonials' => array(
			'wpm-testimonial' => array( 'wpm-testimonial-category' ),
		),
		'tlp-team'            => array(
			'team' => array( 'team_department', 'team_designation' ),
		),
		'sydney-toolbox'      => array(
			'sydney-projects' => array( 'project_cats' ),
			'employees'       => array(),
			'services'        => array(),
			'testimonials'    => array(),
			'clients'         => array(),
			'projects'        => array(),
		),
	);

	/** The plugins with which a person makes types and taxonomies, by their folder, each with the name both of its editions have here. */
	const MADE = array(
		'custom-post-type-ui'        => 'custom-post-type-ui',
		'advanced-custom-fields'     => 'advanced-custom-fields',
		'advanced-custom-fields-pro' => 'advanced-custom-fields',
	);

	/** The option of Custom Post Type UI, and the type of post of Advanced Custom Fields, that holds what a person made there: types and taxonomies, each with the key of its name. */
	const ROWS = array(
		'type'     => array( 'cptui_post_types', 'acf-post-type', 'post_type' ),
		'taxonomy' => array( 'cptui_taxonomies', 'acf-taxonomy', 'taxonomy' ),
	);

	/** A field that says a visitor sent the entry in, by its type: it stays. */
	const SENT_IN = array( 'wpm-testimonial' => 'submit_date' );

	/** @var array<string,array<string,string[]>> Who registered each type and taxonomy in this request: 'type' or 'taxonomy', the name, the folder of the plugin for each time. */
	private static $seen = array();

	/** @var array<string,array<string,true>> The names a person made, once read: by 'type' or 'taxonomy' and the plugin. */
	private static $made = array();

	/** @var string The function that says who calls (caller()); a host can switch it off, and then nobody knows. */
	private static $trace = 'debug_backtrace';

	/** @var bool Whether this site answers the other one of its pair (AB_MCP_Sync_Forms::for_order()): it says what it has, and the other site whether it goes. */
	public static $answers = false;

	/**
	 * Note who registers a type (registered_post_type); never one of WordPress.
	 *
	 * @param string $type   Its name.
	 * @param object $object What it is registered as.
	 */
	public static function type_registered( $type, $object ) {
		if ( empty( $object->_builtin ) ) {
			self::$seen['type'][ (string) $type ][] = self::caller( 'register_post_type' );
		}
	}

	/**
	 * Note who registers a taxonomy (registered_taxonomy).
	 *
	 * @param string       $taxonomy Its name.
	 * @param array|string $types    Its types.
	 * @param array        $args     What it is registered as.
	 */
	public static function taxonomy_registered( $taxonomy, $types, $args ) {
		if ( empty( $args['_builtin'] ) ) {
			self::$seen['taxonomy'][ (string) $taxonomy ][] = self::caller( 'register_taxonomy' );
		}
	}

	/**
	 * Whether an entry of this type goes with a click like a page, as far as
	 * this site says: of() knows it, and here a writer is registered for it,
	 * which AlphaBridge Pro does. A site that answers the other one of its pair
	 * writes nothing and says only what it has.
	 *
	 * @param mixed $type Post type.
	 * @return bool
	 */
	public static function goes( $type ) {
		if ( ! is_string( $type ) || '' === self::of( $type ) ) {
			return false;
		}
		if ( self::$answers ) {
			return true;
		}
		require_once __DIR__ . '/class-sync-engine.php';
		return null !== AB_MCP_Sync_Engine::writer( 'post', $type );
	}

	/**
	 * Whether the writer registered here for a type that goes does this with an
	 * entry as well, beside writing over one both sites have: it says so in a
	 * constant of its own (CAN), which that of a version before does not have, and
	 * never the class it extends here. Of posts and pages nobody asks this.
	 *
	 * @param mixed  $type Post type.
	 * @param string $what new: make one the copy alone has, and take it away again with «Undo»; trash: lay one into the trash of this site that was deleted on the copy; terms: its new and changed categories go as well (terms()).
	 * @return bool
	 */
	public static function can( $type, $what ) {
		$writer = self::goes( $type ) ? AB_MCP_Sync_Engine::writer( 'post', $type ) : null;
		return null !== $writer && defined( $writer . '::CAN' ) && in_array( $what, (array) constant( $writer . '::CAN' ), true );
	}

	/**
	 * The plugin whose type this is, where it is one that goes; '' for any
	 * other, and for a live site of an older version, which has none of them.
	 *
	 * @param string $type Post type.
	 * @return string The folder of the plugin (of MADE the name of both editions).
	 */
	public static function of( $type ) {
		$by = self::once( 'type', $type );
		if ( '' === $by || ! AB_MCP_Sync_Exclusions::$forms || ! is_post_type_viewable( $type ) ) {
			return '';
		}
		return isset( self::PLUGINS[ $by ][ $type ] ) ? $by : self::made( 'type', $by, $type );
	}

	/**
	 * Every type of this site that goes, as AlphaBridge Pro registers its writer
	 * for them.
	 *
	 * @return string[]
	 */
	public static function all() {
		return array_values( array_filter( array_map( 'strval', array_keys( self::$seen['type'] ?? array() ) ), static fn( $type ): bool => '' !== self::of( $type ) ) );
	}

	/**
	 * Whether a taxonomy is one of the entries that go: of a plugin of PLUGINS
	 * with its type, or made by the person; registered once, by that plugin, and
	 * for a type that goes.
	 *
	 * @param mixed $taxonomy Taxonomy.
	 * @return bool
	 */
	public static function taxonomy( $taxonomy ) {
		return '' !== self::taxonomy_of( $taxonomy );
	}

	/**
	 * The plugin whose taxonomy this is, where it is one of the entries that go
	 * (taxonomy()); '' for any other.
	 *
	 * @param mixed $taxonomy Taxonomy.
	 * @return string The folder of the plugin (of MADE the name of both editions).
	 */
	public static function taxonomy_of( $taxonomy ) {
		$by    = is_string( $taxonomy ) ? self::once( 'taxonomy', $taxonomy ) : '';
		$types = '' === $by ? array() : self::types_of( $taxonomy );
		if ( array() === $types ) {
			return '';
		}
		foreach ( $types as $type ) {
			if ( in_array( $taxonomy, self::PLUGINS[ $by ][ $type ] ?? array(), true ) ) {
				return $by;
			}
		}
		return self::made( 'taxonomy', $by, $taxonomy );
	}

	/**
	 * Whether a new or changed term of a taxonomy goes like a category of posts:
	 * it is one of the entries that go, and the writer of one of its types says so
	 * (can()). A site that answers the other one of its pair says only what it has.
	 *
	 * @param mixed $taxonomy Taxonomy.
	 * @return bool
	 */
	public static function terms( $taxonomy ) {
		return self::taxonomy( $taxonomy ) && ( self::$answers || array() !== array_filter( self::types_of( $taxonomy ), static fn( $type ): bool => self::can( $type, 'terms' ) ) );
	}

	/**
	 * The types of a taxonomy here that go.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return string[]
	 */
	private static function types_of( $taxonomy ) {
		$is = get_taxonomy( $taxonomy );
		return is_object( $is ) ? array_values( array_filter( (array) $is->object_type, array( __CLASS__, 'goes' ) ) ) : array();
	}

	/**
	 * The taxonomies whose terms an entry of these types may name.
	 *
	 * @return string[]
	 */
	public static function taxonomies() {
		return array_values( array_filter( array_map( 'strval', array_keys( self::$seen['taxonomy'] ?? array() ) ), array( __CLASS__, 'taxonomy' ) ) );
	}

	/**
	 * Whether an object no writer here writes waits for nothing but its plugin:
	 * AlphaBridge Pro runs here with its licence, as it registers the writer of its
	 * kind only then (the one «Undo» without it shows no page), and the plugin of
	 * its type or taxonomy is off on this site. That of a form or a popup is known
	 * by the type (AB_MCP_Sync_Forms::PLUGINS), and there its writer also asks that
	 * this account may write any HTML; that of an entry and of its categories is
	 * named by their identity. Where one of this is not known, no.
	 *
	 * @param array $object The object of a journal.
	 * @return bool
	 */
	public static function waits( array $object ) {
		$term = 'term' === ( $object['kind'] ?? 'post' );
		$type = $object['identity'][ $term ? 'taxonomy' : 'post_type' ] ?? null;
		if ( ! is_string( $type ) || ! in_array( $object['kind'] ?? 'post', array( 'post', 'term' ), true ) || null === AB_MCP_Sync_Engine::writer( $term ? 'term' : 'post', $term ? $type : 'wp_block' ) ) {
			return false;
		}
		$form = $term ? array() : array_keys( array_filter( AB_MCP_Sync_Forms::PLUGINS, static fn( array $of ): bool => ( isset( AB_MCP_Sync_Popups::TYPES[ $type ] ) ? AB_MCP_Sync_Popups::POPUP : $type ) === ( $of['type'] ?? null ) ) );
		if ( array() !== $form ) {
			return ! AB_MCP_Sync_Forms::runs( $form[0] ) && current_user_can( 'unfiltered_html' );
		}
		$by    = (string) ( $object['identity']['theme'] ?? '' );
		$of    = self::PLUGINS[ $by ] ?? array();
		$known = $term ? in_array( $type, array_merge( array(), ...array_values( $of ) ), true ) : isset( $of[ $type ] );
		if ( '' === $by || ( ! $known && $by !== self::made( $term ? 'taxonomy' : 'type', $by, $type ) ) ) {
			return false;
		}
		$runs = wp_get_active_and_valid_plugins();
		foreach ( array_merge( array( $by ), array_keys( self::MADE, $by, true ) ) as $folder ) {
			if ( array() !== array_filter( $runs, static fn( $file ): bool => 0 === strpos( (string) $file, WP_PLUGIN_DIR . '/' . $folder . '/' ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether a visitor sent an entry in, by its fields (SENT_IN).
	 *
	 * @param string  $type Post type.
	 * @param array[] $meta Its meta rows.
	 * @return bool
	 */
	public static function sent_in( $type, array $meta ) {
		return isset( self::SENT_IN[ $type ] ) && in_array( self::SENT_IN[ $type ], array_column( $meta, 'key' ), true );
	}

	/**
	 * A line of the copy as it counts here: an entry of a type that goes there
	 * gets the lock of every other type where it does not go here, or where
	 * another plugin has it here; so does a term of its taxonomies.
	 *
	 * @param array $line A line of the inventory or of a package of objects.
	 * @return array
	 */
	public static function received( array $line ) {
		$taxonomy = $line['identity']['taxonomy'] ?? null;
		if ( 'term' === ( $line['kind'] ?? null ) && is_string( $taxonomy ) && ! isset( AB_MCP_Sync_Kinds::OWNERSHIP[ 'taxonomy:' . $taxonomy ] ) ) {
			$here = self::terms( $taxonomy ) ? self::taxonomy_of( $taxonomy ) : '';
			if ( ( '' === $here || $here !== ( $line['identity']['theme'] ?? '' ) ) && ! in_array( 'taxonomy:*', array_column( (array) ( $line['locks'] ?? array() ), 'key' ), true ) ) {
				$line['locks']   = (array) ( $line['locks'] ?? array() );
				$line['locks'][] = self::lock( 'taxonomy:*' ) + array( 'at' => 'type' );
			}
			return $line;
		}
		$type = $line['identity']['post_type'] ?? null;
		if ( 'post' === ( $line['kind'] ?? null ) && is_string( $type ) && isset( AB_MCP_Sync_Popups::TYPES[ $type ] ) && ! AB_MCP_Sync_Popups::on() && ! AB_MCP_Sync_Popups::unknown( $line ) ) {
			// Popup Maker, or the writer of its popups, is gone here since the copy was asked.
			$line['locks']   = (array) ( $line['locks'] ?? array() );
			$line['locks'][] = self::lock() + array( 'at' => 'type' );
			return $line;
		}
		if ( 'post' !== ( $line['kind'] ?? null ) || ! is_string( $type ) || isset( AB_MCP_Sync_Kinds::OWNERSHIP[ 'post_type:' . $type ] ) || in_array( 'post_type:*', array_column( (array) ( $line['locks'] ?? array() ), 'key' ), true ) ) {
			return $line;
		}
		$here = self::goes( $type ) ? self::of( $type ) : '';
		if ( '' !== $here && $here === ( $line['identity']['theme'] ?? '' ) ) {
			return $line;
		}
		// Named as the one here, so that the two are still found as one and the page says which stays.
		$line['identity']['theme'] = $here;
		$line['locks']   = (array) ( $line['locks'] ?? array() );
		$line['locks'][] = self::lock() + array( 'at' => 'type' );
		return $line;
	}

	/**
	 * The lock of a type that does not go, or of a taxonomy.
	 *
	 * @param string $key Its key.
	 * @return array{key:string,stage:string,reason:string}
	 */
	public static function lock( $key = 'post_type:*' ) {
		$entry = AB_MCP_Sync_Kinds::OWNERSHIP[ $key ];
		return array(
			'key'    => $key,
			'stage'  => $entry['stage'],
			'reason' => $entry['reason'],
		);
	}

	/**
	 * Forget what was read of the rows (a test that changes them).
	 */
	public static function forget() {
		self::$made = array();
	}

	/**
	 * Who registered a name, where it was registered once.
	 *
	 * @param string $what type or taxonomy.
	 * @param string $name Its name.
	 * @return string The folder of the plugin, '' for none or more than one time.
	 */
	private static function once( $what, $name ) {
		$by = self::$seen[ $what ][ $name ] ?? array();
		return 1 === count( $by ) ? $by[0] : '';
	}

	/**
	 * The folder of the plugin whose file calls a function of WordPress, '' for
	 * anything but a plugin (a theme, WordPress itself), and where the host
	 * switched off what says it: every request of a site comes past here.
	 *
	 * @param string $name The function.
	 * @return string
	 */
	private static function caller( $name ) {
		foreach ( function_exists( self::$trace ) ? ( self::$trace )( DEBUG_BACKTRACE_IGNORE_ARGS, 12 ) : array() as $frame ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- the one way to know which plugin registers.
			if ( $name === $frame['function'] && ! isset( $frame['class'] ) ) {
				$file = plugin_basename( (string) ( $frame['file'] ?? '' ) );
				return is_file( WP_PLUGIN_DIR . '/' . $file ) ? (string) strstr( $file, '/', true ) : '';
			}
		}
		return '';
	}

	/**
	 * The name of a plugin of MADE, where a person made this type or taxonomy
	 * there and it is on.
	 *
	 * @param string $what type or taxonomy.
	 * @param string $by   The folder of the plugin that registered it.
	 * @param string $name Its name.
	 * @return string '' for none.
	 */
	private static function made( $what, $by, $name ) {
		$of = self::MADE[ $by ] ?? '';
		if ( '' === $of ) {
			return '';
		}
		if ( ! isset( self::$made[ $what ][ $of ] ) ) {
			// Only here: this file is loaded with every request.
			require_once __DIR__ . '/class-sync-canon.php';
			self::$made[ $what ][ $of ] = array_fill_keys( 'custom-post-type-ui' === $of ? self::in_option( self::ROWS[ $what ][0] ) : self::in_posts( self::ROWS[ $what ][1], self::ROWS[ $what ][2] ), true );
		}
		return isset( self::$made[ $what ][ $of ][ $name ] ) ? $of : '';
	}

	/**
	 * The names in a row of Custom Post Type UI.
	 *
	 * @param string $option The option.
	 * @return string[]
	 */
	private static function in_option( $option ) {
		$row  = AB_MCP_Sync_Rows::option( $option );
		$rows = is_array( $row ) ? AB_MCP_Sync_Canon::unserialized( $row['value'] )['value'] : null;
		return array_values( array_filter( array_column( is_array( $rows ) ? $rows : array(), 'name' ), 'is_string' ) );
	}

	/**
	 * The names in the posts of Advanced Custom Fields that are on (publish).
	 *
	 * @param string $type The type of these posts.
	 * @param string $key  The key of the name.
	 * @return string[]
	 */
	private static function in_posts( $type, $key ) {
		global $wpdb;
		$made = array();
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT post_content FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish'", $type ) ) as $content ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read once in a request, as it stands now.
			$made[] = AB_MCP_Sync_Canon::unserialized( $content )['value'];
		}
		return array_values( array_filter( array_column( array_filter( $made, 'is_array' ), $key ), 'is_string' ) );
	}
}
