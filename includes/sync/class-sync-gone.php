<?php
/**
 * What a person deleted for good on the staging copy: a page or a post out of
 * its trash, a menu item, a category or a tag, which have none, a template, a
 * template part, a pattern or a navigation of the site editor. Its packages
 * go on naming it with the status trash, as they name a page that lies there,
 * so the live site, which needs nothing new, offers to take it out as well
 * (AB_MCP_Sync_Out).
 *
 * THE NOTE. That a post is missing says nothing (AB_MCP_Sync_Decision::
 * goes_out()): the tool that made the copy may have left it out. So the copy
 * notes it, once WordPress deleted the row (deleted()), and only where it lay
 * in the trash: a person emptied it, or WordPress did after thirty days. What
 * a plugin or an import deletes past the trash is not noted; what the tool
 * wp_delete_post deletes with force is (ordered()). A menu item or a term
 * (AB_MCP_Sync_Out::structure()) counts where a person who may do it deletes
 * it in this request, by whatever way, never a run of this plugin; a menu item
 * also where WordPress deletes it with the page or the term it names, which
 * is noted itself (person(), with_it()).
 *
 * A MENU counts only where the person deletes this very one (ordered_menu()):
 * on the menu screen, in the Customizer or by the request of the browser to
 * the REST API. What a plugin or an import deletes within a request of the
 * person is not noted, also where it goes through the REST API itself
 * (over_rest()). Its note says which menu of the live site a new one of the
 * same name stands for (AB_MCP_Sync_Pickup::anew()); by itself it takes no
 * menu out there.
 *
 * WHAT THE SITE EDITOR DELETES (AB_MCP_Sync_Out::SITE) it deletes past the
 * trash, a template as it is reset as well: that counts only where the browser
 * of the person asks the REST API for this very object (ordered_site()), as of a
 * menu; out of the trash it counts as a page does.
 *
 * AN ENTRY OF A TYPE OF ITS OWN (AB_MCP_Sync_Types) counts as a page does. Its
 * note says the plugin of its type, by which the live site knows whether it has
 * the same one; that of one a visitor sent in says none, so it stays there
 * (AB_MCP_Sync_Types::received()).
 *
 * WHAT IS NOTED, by number: the type, the language and the time of the last
 * save in the trash, not of the emptying: a page the person brought back on
 * the live site since stays there when the trash is emptied later; of what has
 * no trash or was deleted past it the time of its deletion, of a menu item its menus, of a term and
 * a menu its term_taxonomy_id, of a menu the SHA-256 of its slug as well, of
 * what the site editor keeps that of its address and theme. A
 * post and a term can have the same number, so a term and a menu have
 * a key of their own (t5). No title, address or content. At most MAX, the
 * oldest goes.
 *
 * FOR WHOM. Only a single site confirmed as the staging copy of a pair, by
 * the value its packages are bound to (AB_MCP_Staging::bind()) and that of a
 * copy cloned anew after a push (AB_MCP_Settings::COPY); a list of another is
 * none. The live site of a pair, or one that waits for its copy, notes the
 * plugins and themes deleted there as well (live(), units_here()), and nothing
 * else.
 *
 * NOTHING HERE STOPS a deletion or a package: where it fails, the page stays
 * live.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Sync_Gone
 */
final class AB_MCP_Sync_Gone {

	/** The row, not autoloaded, JSON: for (copy()) and gone, by number the type, the language and the time (UTC, 0 for none); of a menu item its menus, of a term its term_taxonomy_id, of a plugin or theme on the live site the state the button waited with then (AB_MCP_Sync_Copy::waiting_start()). */
	const OPTION = 'ab_mcp_sync_gone';

	/** What the notes of the live site are for. */
	const LIVE = 'live';

	/** A key of unit_key(), the only one that goes over the line. */
	const UNIT_KEY = '/^u[0-9a-f]{64}\z/';

	/** Notes kept at most. */
	const MAX = 500;

	/** @var array<int|string,array{counts:bool,note:array}> By key what a post or a term is, between the two calls of its deletion: WordPress deletes the revisions of a page and the menu items that name it within them. */
	private static $held = array();

	/** @var array[] The requests to the REST API that run now, the outermost first, each as its handler and the request (rest_begins()). */
	private static $rest = array();

	/** @var array<int,array> By its number the note of the post deleted last, where it did not count by itself: ordered(). */
	private static $past = array();

	/**
	 * A post is about to be deleted for good (before_delete_post, before any
	 * other callback: its language goes with its terms).
	 *
	 * @param int          $post_id The post.
	 * @param WP_Post|null $post    Its row, as wp_delete_post() just read it.
	 */
	public static function before( $post_id, $post = null ) {
		$id = (int) $post_id;
		unset( self::$held[ $id ] );
		self::quietly(
			static function () use ( $id, $post ) {
				if ( null === self::copy() ) {
					return;
				}
				require_once __DIR__ . '/class-sync-out.php';
				require_once __DIR__ . '/class-sync-rows.php';
				if ( ! isset( $post->post_type, $post->post_status ) || 'auto-draft' === $post->post_status ) {
					return;
				}
				if ( 'nav_menu_item' === $post->post_type ) {
					$menus = AB_MCP_Sync_Rows::object_terms( $id );
					if ( null !== $menus && ( self::person( 'edit_theme_options' ) || self::with_it( $id ) ) ) {
						self::$held[ $id ] = array(
							'counts' => true,
							'note'   => array( 'nav_menu_item', '', time(), array_column( array_filter( $menus, static fn( $term ) => 'nav_menu' === $term['taxonomy'] ), 'term_id' ) ),
						);
					}
					return;
				}
				$language = AB_MCP_Sync_Out::covers( 'post', $post->post_type ) || '' !== AB_MCP_Sync_Types::of( $post->post_type ) ? AB_MCP_Sync_Rows::language_now( $id ) : null;
				$name     = null === $language ? null : self::name( $post, $language );
				if ( null !== $name ) {
					$now               = 'trash' !== $post->post_status && self::ordered_site( $post );
					self::$held[ $id ] = array(
						'counts' => $now || 'trash' === $post->post_status,
						'note'   => array_merge( array( $post->post_type, $language, $now ? time() : AB_MCP_Sync_Rows::modified_at( $post->post_modified_gmt ?? null ) ), $name ),
					);
				}
			}
		);
	}

	/**
	 * What the note of a post tells of its name: of one of the site editor that of
	 * AB_MCP_Sync_Start::name(), as its line would, of one in the trash by the
	 * address it had before; of an entry of a type of its own its plugin, as its
	 * line has it: none where a visitor sent it in.
	 *
	 * @param WP_Post $post     The post.
	 * @param string  $language Its language, '' for none.
	 * @return string[]|null None for any other type; null where its theme or its fields do not read.
	 */
	private static function name( $post, $language ) {
		$plugin = AB_MCP_Sync_Types::of( $post->post_type );
		if ( '' !== $plugin ) {
			$meta = AB_MCP_Sync_Rows::meta( 'post', (int) $post->ID );
			return null === $meta ? null : array( AB_MCP_Sync_Types::sent_in( $post->post_type, $meta ) ? '' : $plugin );
		}
		if ( ! AB_MCP_Sync_Out::site( 'post', $post->post_type ) ) {
			return array();
		}
		require_once __DIR__ . '/class-sync-start.php';
		$terms = AB_MCP_Sync_Rows::object_terms( (int) $post->ID );
		if ( null === $terms ) {
			return null;
		}
		$theme    = array_column( array_filter( $terms, static fn( $term ) => 'wp_theme' === $term['taxonomy'] ), 'slug' );
		$identity = array(
			'post_type' => $post->post_type,
			'post_name' => 'trash' === $post->post_status ? AB_MCP_Sync_Start::address_before( $post->post_name ) : $post->post_name,
			'theme'     => (string) end( $theme ),
		) + ( '' === $language ? array() : array( 'language' => $language ) );
		return array( AB_MCP_Sync_Start::name( $identity ) );
	}

	/**
	 * Whether the person deletes this very object of the site editor with this
	 * request, or resets this template: the one place that says it. The editor
	 * names a template by its theme and its address, and every other by its number.
	 *
	 * @param WP_Post $post The post, not in the trash.
	 * @return bool
	 */
	private static function ordered_site( $post ) {
		$id = (int) $post->ID;
		if ( ! in_array( $post->post_type, AB_MCP_Sync_Out::SITE, true ) || ! self::person( 'delete_post', $id ) ) {
			return false;
		}
		if ( ! in_array( $post->post_type, AB_MCP_Sync_Start::NAMED, true ) ) {
			return self::over_rest( 'WP_REST_Posts_Controller', $id );
		}
		$themes = get_the_terms( $id, 'wp_theme' );
		return is_array( $themes ) && 1 === count( $themes ) && self::over_rest( 'WP_REST_Templates_Controller', $id, reset( $themes )->name . '//' . $post->post_name );
	}

	/**
	 * A term is about to be deleted (pre_delete_term, which WordPress calls
	 * once nothing refuses it any more, before any other callback); a menu is
	 * one, whose items WordPress deleted before.
	 *
	 * @param int    $term     The term.
	 * @param string $taxonomy Its taxonomy.
	 */
	public static function before_term( $term, $taxonomy ) {
		$id = (int) $term;
		unset( self::$held[ 't' . $id ] );
		self::quietly(
			static function () use ( $id, $taxonomy ) {
				if ( null === self::copy() ) {
					return;
				}
				require_once __DIR__ . '/class-sync-out.php';
				require_once __DIR__ . '/class-sync-rows.php';
				$menu     = 'nav_menu' === $taxonomy;
				$row      = ( $menu ? self::ordered_menu( $id ) : AB_MCP_Sync_Out::structure( 'term', (string) $taxonomy ) ) && self::person( 'delete_term', $id ) ? AB_MCP_Sync_Rows::term( $id, $taxonomy ) : null;
				$ttid     = (int) ( $row['term_taxonomy_id'] ?? 0 );
				$language = $ttid > 0 && ! $menu ? AB_MCP_Sync_Rows::language_now( $id, $ttid ) : ( $menu && $ttid > 0 ? '' : null );
				if ( null !== $language ) {
					self::$held[ 't' . $id ] = array(
						'counts' => true,
						'note'   => array_merge( array( (string) $taxonomy, $language, time(), $ttid ), $menu ? array( hash( 'sha256', (string) $row['slug'] ) ) : array() ),
					);
				}
			}
		);
	}

	/**
	 * Its rows are gone (delete_term), and so are the menu items that named
	 * it: noted as deleted() notes a post.
	 *
	 * @param int $term The term.
	 */
	public static function deleted_term( $term ) {
		$key = 't' . (int) $term;
		$one = self::$held[ $key ] ?? null;
		unset( self::$held[ $key ] );
		self::note( $key, $one['note'] ?? null );
	}

	/**
	 * Whether a person who may do it acts in this request, not a run of this
	 * plugin, which writes as the copy or a backup has it.
	 *
	 * @param string $cap     The capability.
	 * @param mixed  ...$args Of what.
	 * @return bool
	 */
	private static function person( $cap, ...$args ) {
		return did_action( 'init' ) && ! ( class_exists( 'AB_MCP_Sync_Guard', false ) && AB_MCP_Sync_Guard::$owner ) && current_user_can( $cap, ...$args );
	}

	/**
	 * Whether the person deletes this very menu with this request, the one
	 * place that says it: on the menu screen (its link «Delete Menu», or the
	 * list of menus there), in the Customizer, whose setting of the menu says
	 * so as it is saved, or over the REST API.
	 *
	 * @param int $id The menu.
	 * @return bool
	 */
	private static function ordered_menu( $id ) {
		if ( is_admin() && 'nav-menus.php' === ( $GLOBALS['pagenow'] ?? '' ) ) {
			// WordPress checks the nonce of the screen before it deletes; what a plugin does there is another menu, or the one the person named.
			$do  = $_REQUEST['action'] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput -- compared only.
			$all = 'delete' === $do ? array( $_REQUEST['menu'] ?? 0 ) : ( 'delete_menus' === $do ? (array) ( $_REQUEST['delete_menus'] ?? array() ) : array() ); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput -- numbers, compared only.
			if ( in_array( $id, array_map( 'intval', array_filter( $all, 'is_scalar' ) ), true ) ) {
				return true;
			}
		}
		$customize = $GLOBALS['wp_customize'] ?? null;
		if ( $customize instanceof WP_Customize_Manager && did_action( 'customize_save_nav_menu' ) ) {
			$setting = $customize->get_setting( "nav_menu[$id]" );
			if ( $setting instanceof WP_Customize_Nav_Menu_Setting && false === $setting->post_value() ) {
				return true;
			}
		}
		return self::over_rest( 'WP_REST_Menus_Controller', $id );
	}

	/**
	 * A request to the REST API is about to run its handler, that of the
	 * browser or one a plugin makes within it (rest_request_before_callbacks,
	 * after every other callback): laid on top. Changes nothing of it.
	 *
	 * @param mixed           $response What the filter carries.
	 * @param array           $handler  The handler of the route.
	 * @param WP_REST_Request $request  The request.
	 * @return mixed $response.
	 */
	public static function rest_begins( $response, $handler, $request ) {
		self::$rest[] = array( $handler, $request );
		return $response;
	}

	/**
	 * It ran (rest_request_after_callbacks, before every other callback): the
	 * one below it is the one that runs again, with whatever an error left on
	 * top of it taken off.
	 *
	 * @param mixed           $response What the filter carries.
	 * @param array           $handler  The handler of the route.
	 * @param WP_REST_Request $request  The request.
	 * @return mixed $response.
	 */
	public static function rest_ends( $response, $handler, $request ) {
		$at = array_search( $request, array_column( self::$rest, 1 ), true );
		if ( false !== $at ) {
			self::$rest = array_slice( self::$rest, 0, $at );
		}
		return $response;
	}

	/**
	 * Whether the browser of the person asks the REST API to delete this very
	 * object: the request that runs now is the one that came over the line, or
	 * one its batch names; its handler deletes objects of this kind, or resets a
	 * template to the file of the theme (source), and it names this number, or
	 * this template. One a plugin makes with rest_do_request() is neither.
	 *
	 * @param string $controller The class of the handler of this kind.
	 * @param int    $id         The number.
	 * @param string $template   Of a template its theme and address, as theme//address.
	 * @return bool
	 */
	private static function over_rest( $controller, $id, $template = '' ) {
		$one = end( self::$rest );
		if ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST || ! is_array( $one ) || ! $one[1] instanceof WP_REST_Request ) {
			return false;
		}
		list( $handler, $request ) = $one;
		$does = $handler['callback'] ?? null;
		if ( ! is_array( $does ) || ! ( $does[0] ?? null ) instanceof $controller ) {
			return false;
		}
		$reset = '' !== $template && 'update_item' === ( $does[1] ?? null ) && 'theme' === $request['source'];
		$names = explode( '//', (string) $request['id'], 2 ) + array( '', '' );
		if ( ( ! $reset && 'delete_item' !== ( $does[1] ?? null ) ) || ( '' === $template ? (int) $request['id'] !== $id : $names[0] . '//' . sanitize_title( $names[1] ) !== $template ) ) {
			return false;
		}
		$route = static fn( $path ): string => untrailingslashit( (string) $path );
		$came  = $route( $GLOBALS['wp']->query_vars['rest_route'] ?? '' );
		if ( 1 === count( self::$rest ) ) {
			return $route( $request->get_route() ) === $came;
		}
		list( $handler, $batch ) = self::$rest[0];
		$does                    = $handler['callback'] ?? null;
		if ( 2 !== count( self::$rest ) || ! is_array( $does ) || ! ( $does[0] ?? null ) instanceof WP_REST_Server || 'serve_batch_request_v1' !== ( $does[1] ?? null ) || $route( $batch->get_route() ) !== $came ) {
			return false;
		}
		foreach ( (array) $batch['requests'] as $asked ) {
			if ( $request->get_method() === strtoupper( (string) ( $asked['method'] ?? 'POST' ) ) && $route( wp_parse_url( (string) ( $asked['path'] ?? '' ), PHP_URL_PATH ) ) === $route( $request->get_route() ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a menu item names what is being deleted right now and is noted
	 * itself: WordPress deletes the item with it.
	 *
	 * @param int $id The menu item.
	 * @return bool
	 */
	private static function with_it( $id ) {
		$of = (int) get_post_meta( $id, '_menu_item_object_id', true );
		return ! empty( self::$held[ 'taxonomy' === get_post_meta( $id, '_menu_item_type', true ) ? 't' . $of : $of ]['counts'] );
	}

	/**
	 * Its row is gone (deleted_post, which WordPress calls only then): noted
	 * where it lay in the trash or the person asked for it, a menu item where before() held it. Any other deletion takes an earlier note of
	 * its number away: the page came back since, and this deletion is none
	 * that counts.
	 *
	 * @param int          $post_id The post.
	 * @param WP_Post|null $post    Its row, as it was.
	 */
	public static function deleted( $post_id, $post = null ) {
		$id  = (int) $post_id;
		$one = self::$held[ $id ] ?? null;
		unset( self::$held[ $id ] );
		if ( 'revision' === ( $post->post_type ?? '' ) ) {
			return;
		}
		$counts     = null !== $one && $one['counts'];
		self::$past = null === $one || $counts ? array() : array( $id => $one['note'] );
		self::note( $id, $counts ? $one['note'] : null );
	}

	/**
	 * The tool wp_delete_post deleted this post past the trash, with force on
	 * the word of a person: noted as well, with the time of now. Called only
	 * once it did (AB_MCP_Tools_Content::delete_post()).
	 *
	 * @param int $id The post.
	 */
	public static function ordered( $id ) {
		$note       = self::$past[ (int) $id ] ?? null;
		self::$past = array();
		if ( null !== $note ) {
			self::note( (int) $id, array_replace( $note, array( 2 => time() ) ) );
		}
	}

	/**
	 * A plugin or a theme was deleted here (deleted_plugin, deleted_theme): that
	 * one is missing says nothing, the tool that made the copy may have left it
	 * out; and the live site deleted it before the copy was made, or since.
	 * Noted by the SHA-256 of its kind and name (unit_key()).
	 *
	 * @param string $name    The file of the plugin, or the folder of the theme.
	 * @param bool   $deleted Whether WordPress did.
	 */
	public static function deleted_unit( $name, $deleted ) {
		if ( true === $deleted ) {
			$theme = 'deleted_theme' === current_action();
			$ref   = $theme || false === strpos( (string) $name, '/' ) ? (string) $name : dirname( (string) $name );
			$note  = array( 'unit', '', time() );
			$live  = null === self::copy() ? self::quietly( static fn() => self::live() ) : null;
			self::note( self::unit_key( $theme ? 'theme' : 'plugin', $ref ), null === $live ? $note : array_merge( $note, array( (string) AB_MCP_Sync_Copy::waiting_start() ) ), $live );
		}
	}

	/**
	 * What a plugin or theme is noted and named by here and on the live site.
	 *
	 * @param string $kind plugin or theme.
	 * @param string $ref  Its folder or file, as its line of the environment has it.
	 * @return string
	 */
	public static function unit_key( $kind, $ref ) {
		return 'u' . hash( 'sha256', $kind . '|' . $ref );
	}

	/**
	 * The plugins and themes noted as deleted here, for a package of the
	 * environment (AB_MCP_Sync_Export::make_env()): unit_key() of each. One
	 * that is back has its line, and nothing asks its note.
	 *
	 * @return string[]
	 */
	public static function units() {
		return (array) self::quietly(
			static function () {
				$for = self::copy();
				$row = null === $for ? null : AB_MCP_Sync_Order::row_read( self::OPTION );
				return array_values( preg_grep( self::UNIT_KEY, array_keys( array_filter( self::listed( is_string( $row ) ? $row : null, $for ), static fn( $note ) => 'unit' === $note[0] ) ) ) );
			}
		);
	}

	/**
	 * The plugins and themes noted as deleted on this live site since the copy
	 * with this source was made, by unit_key(): since its key came, or while
	 * the button waited for this very copy. One the copy still has comes back
	 * with no click (AB_MCP_Sync_Env::compare()). A copy connected with its
	 * code may be older than its key: what was deleted in between is not noted.
	 *
	 * @param string $source_id The source of the confirmed key.
	 * @return string[]
	 */
	public static function units_here( $source_id ) {
		return (array) self::quietly(
			static function () use ( $source_id ) {
				require_once __DIR__ . '/class-sync-start.php';
				$key = AB_MCP_Sync_Anchor::active();
				$row = $source_id === ( $key['source_id'] ?? null ) ? AB_MCP_Sync_Order::row_read( self::OPTION ) : null;
				$of  = is_string( $row ) ? AB_MCP_Sync_Start::noted( $source_id ) : '';
				return array_keys( array_filter( self::listed( is_string( $row ) ? $row : null, self::LIVE ), static fn( $note ) => 'unit' === $note[0] && ( $note[2] >= $key['prepared_at'] || ( '' !== $of && $of === $note[3] ) ) ) );
			}
		);
	}

	/**
	 * The lines of a package of the inventory for what is noted, each as it
	 * was while the post lay in the trash. Posts are read by rising number,
	 * terms by their term_taxonomy_id, so
	 * a note goes into the one package that read its place (within()): no
	 * number comes twice, and none lies outside a package that holds its kind
	 * whole. What is there has no note any more; where that does not
	 * read, there is no line. Nor is there one for an account that may not
	 * edit the contents of others of its type (AB_MCP_Sync_Export_Rights says
	 * it of what is there): the note stays, for one that may.
	 *
	 * @param array[]    $packed   The objects of the package.
	 * @param array|null $from     Where it began (AB_MCP_Sync_Inventory::run()).
	 * @param array|null $to       Where it ended.
	 * @param bool       $modified As AB_MCP_Sync_Export::line().
	 * @return array[]
	 */
	public static function lines( array $packed, $from, $to, $modified ) {
		return (array) self::quietly(
			static function () use ( $packed, $from, $to, $modified ) {
				require_once __DIR__ . '/class-sync-db-kinds.php';
				require_once __DIR__ . '/class-sync-out.php';
				$out   = array();
				$order = array_flip( array_map( static fn( $kind ) => $kind->kind(), AB_MCP_Sync_Db_Kinds::all() ) );
				self::change(
					static function ( array $gone ) use ( &$out, $order, $from, $to ) {
						$out   = array_filter( $gone, static fn( $note, $key ) => self::within( $note, $key, $order, $from, $to ), ARRAY_FILTER_USE_BOTH );
						$terms = array_filter( array_keys( $out ), 'is_string' );
						$posts = AB_MCP_Sync_Rows::there( 'post', array_filter( array_keys( $out ), 'is_int' ) );
						$named = array() === $terms ? array() : AB_MCP_Sync_Rows::there( 'term', array_map( static fn( $key ) => substr( $key, 1 ), $terms ) );
						if ( null === $posts || null === $named ) {
							$out = array();
							return $gone;
						}
						$there = $posts + array_fill_keys( array_map( static fn( $id ) => 't' . $id, array_keys( $named ) ), true );
						$out   = array_diff_key( $out, $there );
						return array_diff_key( $gone, $there );
					}
				);
				// Read into this package before it was deleted: that line stays the one.
				foreach ( $packed as $object ) {
					if ( in_array( $object['kind'], array( 'post', 'menu_item', 'term', 'menu' ), true ) ) {
						unset( $out[ in_array( $object['kind'], array( 'term', 'menu' ), true ) ? 't' . $object['ref'] : (int) $object['ref'] ] );
					}
				}
				$lines = array();
				foreach ( $out as $key => $note ) {
					list( $type, $language, $at ) = $note;
					$term = is_string( $key );
					$item = 'nav_menu_item' === $type;
					$menu = 'nav_menu' === $type;
					$of   = $term ? get_taxonomy( $type ) : get_post_type_object( $type );
					$cap  = $item ? 'edit_theme_options' : ( $of->cap->{ $term ? 'delete_terms' : 'edit_others_posts' } ?? null );
					if ( null === $cap || ! current_user_can( $cap ) ) {
						continue;
					}
					$ref = ltrim( (string) $key, 't' );
					// The space in the address: WordPress gives no post and no term such a one.
					if ( $item ) {
						$identity = array( 'menus' => array_map( 'intval', (array) ( $note[3] ?? array() ) ), 'object' => '', 'parent' => null, 'position' => 0, 'target' => null, 'type' => '' );
					} elseif ( $menu ) {
						// The SHA-256 of the slug it had between the two (anew() of AB_MCP_Sync_Pickup).
						$identity = array( 'slug' => $ref . ' ' . ( $note[4] ?? '' ) . ' __trashed', 'taxonomy' => $type );
					} elseif ( $term ) {
						$identity = ( '' === $language ? array() : array( 'language' => $language ) ) + array( 'slug' => $ref . ' __trashed', 'taxonomy' => $type );
					} else {
						// Of one of the site editor the name it had between the two (AB_MCP_Sync_Start::name_before()); of an entry of a type of its own the plugin, as its line has it.
						$site     = AB_MCP_Sync_Out::site( 'post', $type );
						$identity = array( 'language' => $language, 'post_name' => $ref . ( $site && isset( $note[3] ) ? ' ' . $note[3] : '' ) . ' __trashed', 'post_type' => $type, 'theme' => $site ? '' : (string) ( $note[3] ?? '' ) );
					}
					$object  = AB_MCP_Sync_Canon::finish( $item ? 'menu_item' : ( $menu ? 'menu' : ( $term ? 'term' : 'post' ) ), $ref, $identity, array( 'row' => array( 'post_status' => 'trash' ) ), AB_MCP_Sync_Canon::acc() );
					$lines[] = AB_MCP_Sync_Export::line( $object + array( 'status' => 'z8', 'post_status' => 'trash', 'modified' => $at ), $modified );
				}
				return $lines;
			}
		);
	}

	/**
	 * Whether the place of a note was read for a package: a post by its number
	 * among the posts, a menu item by its number among the items of the menus,
	 * a term by its term_taxonomy_id, a menu by its own among the menus, as the
	 * inventory reads them.
	 *
	 * @param array             $note  The note.
	 * @param int|string        $key   Its key.
	 * @param array<string,int> $order The kinds of the database, as the inventory reads them one after the other.
	 * @param array|null        $from  Where the package began.
	 * @param array|null        $to    Where it ended.
	 * @return bool
	 */
	private static function within( array $note, $key, array $order, $from, $to ) {
		$menus = 'nav_menu' === $note[0];
		$kind  = $menus || 'nav_menu_item' === $note[0] ? 'menu' : ( is_string( $key ) ? 'term' : 'post' );
		$place = is_string( $key ) ? (int) ( $note[3] ?? 0 ) : $key;
		// How far a cursor got in this kind: 0 before it and for an item in the menus, which come before their items; for a menu all of it among the items.
		$read = static function ( array $at ) use ( $kind, $order, $menus ) {
			if ( $kind !== $at['kind'] ) {
				return $order[ $at['kind'] ] > $order[ $kind ] ? PHP_INT_MAX : 0;
			}
			if ( 'menu' === $kind && $menus === ( 'items' === ( $at['inner']['part'] ?? '' ) ) ) {
				return $menus ? PHP_INT_MAX : 0;
			}
			return (int) ( $at['inner']['after'] ?? 0 );
		};
		return 'unit' !== $note[0] && $place > ( null === $from ? 0 : $read( $from ) ) && $place <= ( null === $to ? PHP_INT_MAX : $read( $to ) );
	}

	/* --------------------------------------------------------------- the row */

	/**
	 * Note a post or a term as the newest, or take its note away.
	 *
	 * @param int|string  $id   Its key.
	 * @param array|null  $note Its note; null for none.
	 * @param string|null $for  LIVE on the live site; null for copy().
	 */
	private static function note( $id, $note, $for = null ) {
		self::quietly(
			static function () use ( $id, $note, $for ) {
				self::change(
					static function ( array $gone ) use ( $id, $note ) {
						unset( $gone[ $id ] );
						return null === $note ? $gone : array_slice( $gone + array( $id => $note ), - self::MAX, null, true );
					},
					$for
				);
			}
		);
	}

	/**
	 * What the notes of a live site are bound to: one with its staging copy, or
	 * one that waits for it (AB_MCP_Sync_Copy::waiting_start()); null on every
	 * other site.
	 *
	 * @return string|null LIVE or null.
	 */
	private static function live() {
		$is = is_multisite() ? null : AB_MCP_Staging::record();
		return null !== $is && AB_MCP_Staging::ROLE_STAGING !== ( $is['role']['value'] ?? null ) && ( null !== $is['pair'] || '' !== (string) AB_MCP_Sync_Copy::waiting_start() ) ? self::LIVE : null;
	}

	/**
	 * What the notes are bound to, on a staging copy that keeps them (see the
	 * class); null on every other site.
	 *
	 * @return string|null
	 */
	private static function copy() {
		$raw  = is_multisite() ? null : AB_MCP_Settings::get( AB_MCP_Staging::KEY, array() );
		$raw  = is_array( $raw ) ? $raw : array();
		$bind = AB_MCP_Staging::bind( $raw );
		$is   = AB_MCP_Staging::record( $raw );
		if ( null === $bind || null === $is['pair'] || AB_MCP_Staging::ROLE_STAGING !== $is['role']['value'] ) {
			return null;
		}
		$again = $raw[ AB_MCP_Settings::COPY ]['id'] ?? '';
		return $bind . ':' . ( is_string( $again ) ? $again : '' );
	}

	/**
	 * Change the notes: read past every cache, changed only where they are
	 * still what was read, and where another request was first, once more on
	 * what it wrote. After the second try they stay as they are.
	 *
	 * @param callable    $change ( array $gone ): array, the notes by number, the oldest first.
	 * @param string|null $for    LIVE on the live site; null for copy().
	 */
	private static function change( callable $change, $for = null ) {
		$for = $for ?? self::copy();
		for ( $try = 0; null !== $for && $try < 2; $try++ ) {
			$row = AB_MCP_Sync_Order::row_read( self::OPTION );
			if ( false === $row ) {
				return;
			}
			$had = self::listed( $row, $for );
			$now = $change( $had );
			if ( $now === $had ) {
				return;
			}
			$text = array() === $now ? null : (string) wp_json_encode( array( 'for' => $for, 'gone' => $now ) );
			if ( null === $row ? self::first( (string) $text ) : AB_MCP_Sync_Order::swap( self::OPTION, $row, $text ) ) {
				return;
			}
		}
	}

	/**
	 * The first note makes the row, only where there is none: swap() changes
	 * one that is there.
	 *
	 * @param string $text The row.
	 * @return bool Whether this call made it.
	 */
	private static function first( $text ) {
		global $wpdb;
		return 1 === $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::OPTION, $text ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- past the options cache on purpose; table name from $wpdb.
	}

	/**
	 * The notes of a row by number, the oldest first; none where there is no
	 * row, or one of another copy.
	 *
	 * @param string|null $row The row as read.
	 * @param string      $for copy() or LIVE.
	 * @return array<int|string,array{0:string,1:string,2:int}>
	 */
	private static function listed( $row, $for ) {
		$list = null === $row ? null : json_decode( $row, true );
		return is_array( $list ) && $for === ( $list['for'] ?? null ) && is_array( $list['gone'] ?? null ) ? $list['gone'] : array();
	}

	/**
	 * Run what may never stop who asks: nothing it throws gets out, and the
	 * database prints no word of it.
	 *
	 * @param callable $run What runs.
	 * @return mixed What it gave; null where it threw.
	 */
	private static function quietly( callable $run ) {
		global $wpdb;
		$quiet = is_object( $wpdb ) && method_exists( $wpdb, 'suppress_errors' ) ? $wpdb->suppress_errors( true ) : null;
		try {
			return $run();
		} catch ( Throwable $e ) {
			return null;
		} finally {
			if ( null !== $quiet ) {
				$wpdb->suppress_errors( $quiet );
			}
		}
	}
}
