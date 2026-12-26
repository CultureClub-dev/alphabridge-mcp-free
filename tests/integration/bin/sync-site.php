<?php
/**
 * Steps on one integration site in a process of its own, for the tests of
 * the canonical form (AB_MCP_IT_Sync_Steps): each site computes its own
 * canonical form with its own WordPress, as the takeover does.
 *
 *   php sync-site.php <state.json> <a|b>     steps as JSON on stdin
 *
 * A step is { "op": …, "as": name, … }; a string "$name" anywhere in a step
 * is the result of that earlier step, "{$name}" inside a text the same as
 * text. Ops: insert_post (args), update_post (args), add_meta and update_meta (post, key, value), insert_term
 * (name, taxonomy, args), set_terms (post, terms, taxonomy), update_option
 * (name, value), canonical (kind, ref, addresses), inventory (addresses);
 * for the trust of the takeover (Z8 branch 5): staging_save (role,
 * partner_url, partner_role, source; as the administrator), sync_key (the
 * key of the site), pairing_code, key_replace («Renew the key»), anchor_code
 * (code: prepared and confirmed
 * as a person does), sign_manifest (package); for its packages: export
 * (purpose, cursor, objects; slow_index: out of time after each page of the
 * index of identities; index_slice: its slices this many bytes; redact_keys,
 * env_clock; constants: name => value defined for it where not defined),
 * bulk_attachments (count: rows of attachments by SQL), import (the arguments of wp_site_import_chunk,
 * relay), export_again (package_id, now), export_chunk
 * (package_id, chunk, now), grants (package_id, count, now), store_cleanup
 * (now), store_hold_lock (seconds), store_remove (area, gid), add_admin (login), as_user (user), for the report delete_post
 * (post, for good; meanwhile: a post another request deletes right before this one writes its note), trash_post (post), add_term_meta and update_term_meta (term, key, value), update_term
 * (term, taxonomy, args of wp_update_term()), push (args of wp_site_push,
 * exit_at: a hook at which the process exits inside a boundary, exit_key: only for this meta key), revert (args of
 * wp_site_revert, exit_at and exit_key as for push; hook_meta: post, key, value a save_post hook writes), go_on (run_id:
 * AB_MCP_Transfer::go_on() as the form «Go on» runs it, exit_at and exit_key as for push), raw_post (post, set: columns written
 * by SQL), raw_meta (post, key, value: the value of an existing meta row by SQL), raw_option (name, value: the value of an
 * option row by SQL, made where there is none), term_order (post, term, taxonomy, order: the order of that relationship by SQL) and wp_version (version: the
 * $wp_version the steps after it see), rest (method, route, body: a request
 * to the REST server of this process, its status and data), global_styles_id
 * (the post of the global styles of the active theme, made where there is
 * none), set_term_slugs (post, terms by slug, taxonomy), upload (an attachment as the media
 * library makes it, with its file and sizes: name, mime, bytes or image, time, args, alt,
 * generate), edit_image (post, suffix, image: edited as wp_save_image() saves it), put_file
 * (path, bytes: a file under the uploads past WordPress), files_of (post: its file list), report (packages:
 * wp_site_diff to its end, every entry, and whether the engine was loaded before it), and write_access (the site mode
 * Full, as a person switches it on), staging_raw and staging_raw_set
 * (value: the record of role and pair as stored, past save()); for what the
 * route loads: loaded
 * (whether export, inventory and kinds are loaded), menu_css_mods (a menu
 * with an item, the additional CSS and two theme mods), nav_menu (name) and
 * nav_menu_item (menu, args of wp_update_nav_menu_item()), serve (query: the route
 * of the chunks asked through the REST server of this process, its status); for the
 * orders of the pickup (T5): order (method, query, headers, body; answer: status, headers,
 * body or error of the question back, given by a stand-in that counts its calls; deny: a post
 * the account may not read; throw: make() throws; packer: the spy of the unit suite registered as the
 * packer of code; its status, data, headers, the calls, the
 * account after it and what it threw), order_allow, order_forbid, order_permit, order_made,
 * user_role (user, role) and write_access with off (the site mode Read). The process
 * loads only what WordPress and the plugin load and what an op needs. A step with "expect": "error"
 * gives { code, message } of its WP_Error instead of ending the steps.
 * Prints { name: result, … } as JSON.
 *
 * @package AlphaBridge_MCP
 */

if ( 'cli' !== PHP_SAPI || 3 !== count( $argv ) ) {
	exit( 2 );
}

require dirname( __DIR__ ) . '/support/class-it-sites.php';

putenv( 'AB_IT_STATE=' . $argv[1] );
$ab_it_key = $argv[2];
// The document root as the web server of the site has it, so the protected
// store chooses its place as in a request to the site.
$_SERVER   = array_merge( $_SERVER, AB_MCP_IT_Sites::server_vars( $ab_it_key ), array( 'DOCUMENT_ROOT' => AB_MCP_IT_Sites::docroot( $ab_it_key ) ) );
define( 'WP_USE_THEMES', false );
require AB_MCP_IT_Sites::docroot( $ab_it_key ) . '/wp-load.php';

wp_set_current_user( (int) AB_MCP_IT_Sites::site( $ab_it_key )['admin']['user_id'] );

$ab_it_steps = json_decode( (string) stream_get_contents( STDIN ), true );
if ( ! is_array( $ab_it_steps ) ) {
	fwrite( STDERR, "No steps on stdin.\n" );
	exit( 2 );
}

/**
 * The edition Pro reports with an active licence, for the steps push and
 * revert, the run of an assistant («KI nur mit Pro», N7).
 *
 * @return string
 */
function ab_it_edition_pro() {
	return 'pro';
}

/**
 * A step with the results of the steps before put in.
 *
 * @param mixed $value Value.
 * @param array $vars  Results by name.
 * @return mixed
 */
function ab_it_sync_fill( $value, array $vars ) {
	if ( is_array( $value ) ) {
		foreach ( $value as $k => $v ) {
			$value[ $k ] = ab_it_sync_fill( $v, $vars );
		}
		return $value;
	}
	if ( is_string( $value ) && '$' === substr( $value, 0, 1 ) && array_key_exists( substr( $value, 1 ), $vars ) ) {
		return $vars[ substr( $value, 1 ) ];
	}
	if ( is_string( $value ) ) {
		return (string) preg_replace_callback(
			'/\{\$([a-z0-9_]+)\}/',
			static function ( $m ) use ( $vars ) {
				return array_key_exists( $m[1], $vars ) && is_scalar( $vars[ $m[1] ] ) ? (string) $vars[ $m[1] ] : $m[0];
			},
			$value
		);
	}
	return $value;
}

$ab_it_vars = array();
foreach ( $ab_it_steps as $ab_it_i => $ab_it_step ) {
	$ab_it_step = ab_it_sync_fill( $ab_it_step, $ab_it_vars );
	if ( isset( $ab_it_step['unreadable'] ) ) {
		// From this step on, the row of this option does not read in this
		// process: its SELECT fails as on a read error of the database (the
		// error is not printed, which would break the output).
		$ab_it_unread = "option_name = '" . (string) $ab_it_step['unreadable'] . "'";
		$GLOBALS['wpdb']->suppress_errors( true );
		add_filter(
			'query',
			static function ( $sql ) use ( $ab_it_unread ) {
				return 0 === strpos( ltrim( (string) $sql ), 'SELECT' ) && false !== strpos( (string) $sql, $ab_it_unread ) ? 'SELECT no_such_column FROM ' . $GLOBALS['wpdb']->options . ' WHERE 0 = 1' : $sql;
			}
		);
	}
	switch ( $ab_it_step['op'] ) {
		case 'insert_post':
			$ab_it_out = wp_insert_post( wp_slash( $ab_it_step['args'] ), true );
			break;
		case 'add_meta':
			$ab_it_out = add_post_meta( (int) $ab_it_step['post'], $ab_it_step['key'], wp_slash( $ab_it_step['value'] ) );
			break;
		case 'update_post':
			// As wp-admin saves a change of some fields (wp_update_post()
			// keeps the others).
			$ab_it_out = wp_update_post( wp_slash( $ab_it_step['args'] ), true );
			break;
		case 'update_meta':
			$ab_it_out = update_post_meta( (int) $ab_it_step['post'], $ab_it_step['key'], wp_slash( $ab_it_step['value'] ) );
			break;
		case 'delete_meta':
			$ab_it_out = delete_post_meta( (int) $ab_it_step['post'], $ab_it_step['key'] );
			break;
		case 'insert_term':
			$ab_it_out = wp_insert_term( $ab_it_step['name'], $ab_it_step['taxonomy'], isset( $ab_it_step['args'] ) ? $ab_it_step['args'] : array() );
			$ab_it_out = is_array( $ab_it_out ) ? (int) $ab_it_out['term_id'] : $ab_it_out;
			break;
		case 'set_terms':
			$ab_it_out = wp_set_object_terms( (int) $ab_it_step['post'], array_map( 'intval', $ab_it_step['terms'] ), $ab_it_step['taxonomy'] );
			break;
		case 'update_option':
			$ab_it_out = update_option( $ab_it_step['name'], $ab_it_step['value'] );
			break;
		case 'delete_option':
			$ab_it_out = delete_option( $ab_it_step['name'] );
			break;
		case 'canonical':
			require_once AB_MCP_DIR . 'includes/sync/class-sync-db-kinds.php';
			$ab_it_kind = null;
			foreach ( AB_MCP_Sync_Db_Kinds::all() as $ab_it_candidate ) {
				if ( $ab_it_candidate->kind() === $ab_it_step['kind'] ) {
					$ab_it_kind = $ab_it_candidate;
				}
			}
			$ab_it_out = $ab_it_kind->canonical(
				array(
					'ref'    => (string) $ab_it_step['ref'],
					'source' => AB_MCP_Sync_Inventory::source( $ab_it_step['addresses'] ),
				)
			);
			break;
		case 'inventory':
			require_once AB_MCP_DIR . 'includes/sync/class-sync-db-kinds.php';
			$ab_it_source = AB_MCP_Sync_Inventory::source( $ab_it_step['addresses'] );
			$ab_it_cursor = null;
			$ab_it_out    = array();
			do {
				$ab_it_part = AB_MCP_Sync_Inventory::run( $ab_it_source, $ab_it_cursor );
				if ( is_wp_error( $ab_it_part ) ) {
					$ab_it_out = $ab_it_part;
					break;
				}
				$ab_it_out    = array_merge( $ab_it_out, $ab_it_part['objects'] );
				$ab_it_cursor = $ab_it_part['cursor'];
			} while ( null !== $ab_it_cursor );
			break;
		case 'staging_save':
			$ab_it_out = AB_MCP_Staging::save( $ab_it_step['role'], $ab_it_step['partner_url'], isset( $ab_it_step['partner_role'] ) ? $ab_it_step['partner_role'] : null, get_current_user_id(), $ab_it_step['source'] );
			break;
		case 'sync_key':
			$ab_it_out = AB_MCP_Sync_Key::current();
			break;
		case 'pairing_code':
			$ab_it_out = AB_MCP_Sync_Key::pairing_code();
			break;
		case 'key_replace':
			$ab_it_out = AB_MCP_Sync_Key::replace();
			break;
		case 'sign_manifest':
			require_once AB_MCP_DIR . 'includes/sync/class-sync-manifest.php';
			$ab_it_out = AB_MCP_Sync_Manifest::sign( $ab_it_step['package'], isset( $ab_it_step['now'] ) ? (int) $ab_it_step['now'] : null );
			break;
		case 'export':
			require_once AB_MCP_DIR . 'includes/sync/class-sync-export.php';
			AB_MCP_Sync_Identity::$slice = isset( $ab_it_step['index_slice'] ) ? (int) $ab_it_step['index_slice'] : null;
			if ( ! empty( $ab_it_step['slow_index'] ) ) {
				// Out of time after each page of the index of identities, and
				// only there: the index goes on over the calls of a series.
				AB_MCP_Sync_Inventory::$clock = static function () {
					foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $ab_it_frame ) {
						if ( 'AB_MCP_Sync_Identity' === ( $ab_it_frame['class'] ?? '' ) && 'build' === $ab_it_frame['function'] ) {
							return microtime( true ) + 3600;
						}
					}
					return microtime( true );
				};
			}
			if ( isset( $ab_it_step['redact_keys'] ) ) {
				// The rules of this site only (ab_mcp_redact_keys), for this export.
				$ab_it_keys = (array) $ab_it_step['redact_keys'];
				add_filter( 'ab_mcp_redact_keys', static fn( $keys ) => array_merge( (array) $keys, $ab_it_keys ) );
			}
			if ( isset( $ab_it_step['constants'] ) ) {
				// Constants of CONSTANTS this site defines for this export only
				// (one WordPress does not define itself).
				foreach ( (array) $ab_it_step['constants'] as $ab_it_name => $ab_it_value ) {
					if ( ! defined( $ab_it_name ) ) {
						define( $ab_it_name, $ab_it_value );
					}
				}
			}
			if ( isset( $ab_it_step['env_clock'] ) ) {
				// Each look at the clock of the environment that many seconds
				// later: a part of it stops within a few looks of its walk.
				$ab_it_now              = 0.0;
				$ab_it_tick             = (float) $ab_it_step['env_clock'];
				AB_MCP_Sync_Env::$clock = static function () use ( &$ab_it_now, $ab_it_tick ) {
					$ab_it_now += $ab_it_tick;
					return $ab_it_now;
				};
			}
			$ab_it_out = AB_MCP_Sync_Export::make( $ab_it_step['purpose'], isset( $ab_it_step['cursor'] ) ? $ab_it_step['cursor'] : null, isset( $ab_it_step['objects'] ) ? (int) $ab_it_step['objects'] : null, array_intersect_key( $ab_it_step, array( 'report_hash' => true, 'refs' => true ) ) );
			break;
		case 'push':
		case 'revert':
		case 'go_on':
			// wp_site_push or wp_site_revert in a process of its own (Z8
			// branch 8), or «Go on» of the page (T1-5): a request that ends
			// inside a write boundary or a step of the way back (exit_at: a
			// hook of WordPress at which the process exits) leaves the step
			// begun.
			require_once AB_MCP_DIR . 'includes/sync/class-sync-push.php';
			require_once AB_MCP_DIR . 'includes/sync/class-sync-revert.php';
			require_once AB_MCP_DIR . 'includes/class-transfer.php';
			if ( 'go_on' !== $ab_it_step['op'] && ! has_filter( 'ab_mcp_site_edition', 'ab_it_edition_pro' ) ) {
				// The run of an assistant runs with Pro alone («KI nur mit
				// Pro», N7): its edition for the rest of this process; «Go
				// on» of the page is the person's and stays in Free.
				add_filter( 'ab_mcp_site_edition', 'ab_it_edition_pro' );
			}
			if ( isset( $ab_it_step['exit_at'] ) ) {
				// exit_key: only where the third argument of the hook (the meta
				// key of updated_post_meta, added_post_meta) is this key.
				$ab_it_key_at = isset( $ab_it_step['exit_key'] ) ? (string) $ab_it_step['exit_key'] : null;
				add_action(
					(string) $ab_it_step['exit_at'],
					static function ( ...$args ) use ( $ab_it_key_at ) {
						if ( null === $ab_it_key_at || ( isset( $args[2] ) && $ab_it_key_at === (string) $args[2] ) ) {
							exit( 0 );
						}
					},
					1,
					4
				);
			}
			if ( isset( $ab_it_step['hook_meta'] ) ) {
				// A hook of the site that changes a meta value of the post as it
				// is saved (save_post; Z8 branch 9, Codex round 1, A1): post, key, value.
				$ab_it_hook = (array) $ab_it_step['hook_meta'];
				add_action(
					'save_post',
					static function ( $post_id ) use ( $ab_it_hook ) {
						if ( (int) $post_id === (int) $ab_it_hook['post'] ) {
							update_post_meta( (int) $post_id, (string) $ab_it_hook['key'], wp_slash( (string) $ab_it_hook['value'] ) );
						}
					},
					10,
					1
				);
			}
			$_SERVER['DOCUMENT_ROOT'] = AB_MCP_IT_Sites::docroot( $ab_it_key );
			if ( 'go_on' === $ab_it_step['op'] ) {
				$ab_it_out = AB_MCP_Transfer::go_on( (int) $ab_it_step['run_id'] );
				break;
			}
			$ab_it_out = 'revert' === $ab_it_step['op'] ? AB_MCP_Sync_Revert::call( $ab_it_step['args'] ) : AB_MCP_Sync_Push::call( $ab_it_step['args'] );
			break;
		case 'term_order':
			// The order of a relationship as a plugin that sorts the terms
			// writes it, past every hook (GitHub Codex round 7 on free#137).
			$ab_it_tt  = get_term( (int) $ab_it_step['term'], (string) $ab_it_step['taxonomy'] );
			$ab_it_out = $ab_it_tt instanceof WP_Term ? $GLOBALS['wpdb']->update( $GLOBALS['wpdb']->term_relationships, array( 'term_order' => (int) $ab_it_step['order'] ), array( 'object_id' => (int) $ab_it_step['post'], 'term_taxonomy_id' => (int) $ab_it_tt->term_taxonomy_id ) ) : false;
			clean_object_term_cache( (int) $ab_it_step['post'], 'post' );
			break;
		case 'raw_post':
			// Columns of a post written past every hook (the way a plugin
			// with its own SQL writes), for the tests of the way back.
			$ab_it_out = $GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, $ab_it_step['set'], array( 'ID' => (int) $ab_it_step['post'] ) );
			clean_post_cache( (int) $ab_it_step['post'] );
			break;
		case 'raw_meta':
			// A meta value as a plugin with its own SQL writes it, past every
			// hook and past maybe_serialize() (branch 11b: a key twice, an
			// object, a text that does not unpack).
			$ab_it_out = $GLOBALS['wpdb']->update( $GLOBALS['wpdb']->postmeta, array( 'meta_value' => (string) $ab_it_step['value'] ), array( 'post_id' => (int) $ab_it_step['post'], 'meta_key' => (string) $ab_it_step['key'] ) );
			wp_cache_delete( (int) $ab_it_step['post'], 'post_meta' );
			break;
		case 'raw_option':
			// The value of an option row by SQL, likewise (branch 11b).
			$ab_it_out = $GLOBALS['wpdb']->query( $GLOBALS['wpdb']->prepare( "INSERT INTO {$GLOBALS['wpdb']->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off') ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)", (string) $ab_it_step['name'], (string) $ab_it_step['value'] ) );
			wp_cache_delete( (string) $ab_it_step['name'], 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			break;
		case 'import':
			require_once AB_MCP_DIR . 'includes/sync/class-sync-import.php';
			$ab_it_out = AB_MCP_Sync_Import::call( $ab_it_step['args'] );
			break;
		case 'anchor_code':
			$ab_it_out = AB_MCP_Sync_Anchor::prepare_from_code( $ab_it_step['code'], get_current_user_id() );
			if ( is_array( $ab_it_out ) ) {
				$ab_it_out = AB_MCP_Sync_Anchor::confirm( $ab_it_out['fingerprint'], get_current_user_id() );
			}
			break;
		case 'export_again':
			require_once AB_MCP_DIR . 'includes/sync/class-sync-export.php';
			$ab_it_out = AB_MCP_Sync_Export::again( $ab_it_step['package_id'], isset( $ab_it_step['now'] ) ? (int) $ab_it_step['now'] : null );
			break;
		case 'export_chunk':
			require_once AB_MCP_DIR . 'includes/sync/class-sync-export.php';
			$ab_it_out = AB_MCP_Sync_Export::chunk( $ab_it_step['package_id'], $ab_it_step['chunk'], isset( $ab_it_step['now'] ) ? (int) $ab_it_step['now'] : null );
			break;
		case 'grants':
			$ab_it_out = AB_MCP_Sync_Grant::grants( $ab_it_step['package_id'], (int) $ab_it_step['count'], (int) $ab_it_step['now'] );
			break;
		case 'menu_css_mods':
			$ab_it_menu = wp_create_nav_menu( 'Every menu' );
			$ab_it_item = wp_update_nav_menu_item(
				$ab_it_menu,
				0,
				array(
					'menu-item-title'  => 'Every item',
					'menu-item-url'    => home_url( '/' ),
					'menu-item-status' => 'publish',
					'menu-item-type'   => 'custom',
				)
			);
			$ab_it_css  = wp_update_custom_css_post( 'body { color: #123; }' );
			set_theme_mod( 'header_textcolor', '333333' );
			set_theme_mod( 'nav_menu_locations', array( 'primary' => $ab_it_menu ) );
			$ab_it_out = array(
				'menu' => $ab_it_menu,
				'item' => $ab_it_item,
				'css'  => $ab_it_css instanceof WP_Post ? $ab_it_css->ID : 0,
			);
			break;
		case 'nav_menu':
			$ab_it_out = wp_create_nav_menu( $ab_it_step['name'] );
			break;
		case 'nav_menu_item':
			// A new item, or (item) one there changed as the menu screen saves it.
			$ab_it_out = wp_update_nav_menu_item( (int) $ab_it_step['menu'], isset( $ab_it_step['item'] ) ? (int) $ab_it_step['item'] : 0, $ab_it_step['args'] );
			break;
		case 'delete_nav_menu':
			// A menu with its items, as «Delete Menu» of the menu screen.
			$ab_it_out = wp_delete_nav_menu( (int) $ab_it_step['menu'] );
			break;
		case 'custom_css':
			// The Additional CSS of the active theme, as the Customizer saves it.
			$ab_it_out = wp_update_custom_css_post( $ab_it_step['css'] );
			$ab_it_out = $ab_it_out instanceof WP_Post ? $ab_it_out->ID : $ab_it_out;
			break;
		case 'theme_mod':
			$ab_it_out = set_theme_mod( $ab_it_step['name'], $ab_it_step['value'] );
			break;
		case 'register_taxonomy':
			// A taxonomy of a plugin this site does not run (the data of Polylang, nachgebildet).
			$ab_it_out = register_taxonomy( $ab_it_step['name'], $ab_it_step['types'], array( 'public' => false ) ) instanceof WP_Taxonomy;
			break;
		case 'raw_slug':
			// A slug as the plugin writes it past wp_unique_post_slug() (shared slugs of translations).
			$ab_it_out = $GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_name' => $ab_it_step['slug'] ), array( 'ID' => (int) $ab_it_step['post'] ) );
			clean_post_cache( (int) $ab_it_step['post'] );
			break;
		case 'staging_raw':
			$ab_it_out = AB_MCP_Settings::get( AB_MCP_Staging::KEY, array() );
			break;
		case 'staging_raw_set':
			AB_MCP_Settings::set( AB_MCP_Staging::KEY, $ab_it_step['value'] );
			$ab_it_out = AB_MCP_Settings::get( AB_MCP_Staging::KEY, array() );
			break;
		case 'loaded':
			$ab_it_out = array(
				'export'    => class_exists( 'AB_MCP_Sync_Export', false ),
				'inventory' => class_exists( 'AB_MCP_Sync_Inventory', false ),
				'kinds'     => class_exists( 'AB_MCP_Sync_Db_Kinds', false ),
			);
			break;
		case 'serve':
			$ab_it_request = new WP_REST_Request( 'GET', '/' . AB_MCP_REST_NAMESPACE . AB_MCP_Sync_Grant::ROUTE );
			$ab_it_request->set_query_params( $ab_it_step['query'] );
			$ab_it_out = rest_do_request( $ab_it_request )->get_status();
			break;
		case 'bulk_attachments':
			// Attachment rows past wp_insert_post(), for an index of identities of some MiB.
			$ab_it_digits = '(SELECT 0 AS d UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9)';
			$ab_it_out    = $GLOBALS['wpdb']->query( $GLOBALS['wpdb']->prepare( "INSERT INTO {$GLOBALS['wpdb']->posts} (post_author, post_date, post_date_gmt, post_content, post_title, post_excerpt, post_status, comment_status, ping_status, post_name, to_ping, pinged, post_modified, post_modified_gmt, post_content_filtered, post_parent, guid, menu_order, post_type, post_mime_type) SELECT 1, '2026-10-01 10:00:00', '2026-10-01 10:00:00', '', CONCAT('Bild ', n), '', 'inherit', 'open', 'closed', CONCAT('bild-', n), '', '', '2026-10-01 10:00:00', '2026-10-01 10:00:00', '', 0, '', 0, 'attachment', 'image/jpeg' FROM ( SELECT a.d + 10 * b.d + 100 * c.d + 1000 * e.d + 10000 * f.d AS n FROM {$ab_it_digits} a CROSS JOIN {$ab_it_digits} b CROSS JOIN {$ab_it_digits} c CROSS JOIN {$ab_it_digits} e CROSS JOIN {$ab_it_digits} f ) AS numbers WHERE n < %d", (int) $ab_it_step['count'] ) ); // phpcs:ignore WordPress.DB
			break;
		case 'store_remove':
			$ab_it_out = AB_MCP_Protected_Store::remove( $ab_it_step['area'], $ab_it_step['gid'] );
			break;
		case 'store_cleanup':
			$ab_it_out = AB_MCP_Protected_Store::cleanup( (int) $ab_it_step['now'] );
			break;
		case 'store_hold_lock':
			// The lock of the protected store held for a while (seconds), as a
			// clean-up in another request holds it (A6).
			$ab_it_out = AB_MCP_Protected_Store::under_lock(
				static function () use ( $ab_it_step ) {
					usleep( (int) ( 1000000 * (float) $ab_it_step['seconds'] ) );
					return true;
				}
			);
			break;
		case 'add_admin':
			$ab_it_out = wp_insert_user(
				array(
					'user_login' => $ab_it_step['login'],
					'user_pass'  => wp_generate_password( 24 ),
					'user_email' => $ab_it_step['login'] . '@example.invalid',
					'role'       => 'administrator',
				)
			);
			break;
		case 'write_access':
			AB_MCP_Settings::set( AB_MCP_Site_Mode::KEY, empty( $ab_it_step['off'] ) ? AB_MCP_Site_Mode::FULL : AB_MCP_Site_Mode::READ );
			$ab_it_out = AB_MCP_Site_Mode::get();
			break;
		case 'delete_post':
			// Deleted for good, as wp-admin does past the trash (the report, branch 6).
			if ( isset( $ab_it_step['meanwhile'] ) ) {
				// Another request deletes this post right before this one writes its note of it (AB_MCP_Sync_Gone).
				require_once dirname( __DIR__ ) . '/support/class-it-sync-steps.php';
				$ab_it_other = (int) $ab_it_step['meanwhile'];
				add_filter(
					'query',
					static function ( $sql ) use ( &$ab_it_other, $ab_it_key ) {
						if ( $ab_it_other > 0 && 0 !== strpos( ltrim( (string) $sql ), 'SELECT' ) && false !== strpos( (string) $sql, "'ab_mcp_sync_gone'" ) ) {
							$ab_it_post  = $ab_it_other;
							$ab_it_other = 0;
							AB_MCP_IT_Sync_Steps::run( $ab_it_key, array( array( 'op' => 'delete_post', 'post' => $ab_it_post ) ) );
						}
						return $sql;
					}
				);
			}
			$ab_it_out = wp_delete_post( (int) $ab_it_step['post'], true ) instanceof WP_Post;
			break;
		case 'trash_post':
			$ab_it_out = wp_trash_post( (int) $ab_it_step['post'] ) instanceof WP_Post;
			break;
		case 'add_term_meta':
			$ab_it_out = add_term_meta( (int) $ab_it_step['term'], $ab_it_step['key'], wp_slash( $ab_it_step['value'] ) );
			break;
		case 'update_term':
			// As wp-admin saves a term (Z8 branch 9): name, slug, description, parent.
			$ab_it_out = wp_update_term( (int) $ab_it_step['term'], $ab_it_step['taxonomy'], wp_slash( $ab_it_step['args'] ) );
			$ab_it_out = is_array( $ab_it_out ) ? (int) $ab_it_out['term_id'] : $ab_it_out;
			break;
		case 'update_term_meta':
			$ab_it_out = update_term_meta( (int) $ab_it_step['term'], $ab_it_step['key'], wp_slash( $ab_it_step['value'] ) );
			break;
		case 'wp_version':
			// The version of WordPress the steps after it see, as version.php would set it.
			$GLOBALS['wp_version'] = (string) $ab_it_step['version'];
			$ab_it_out             = $GLOBALS['wp_version'];
			break;
		case 'as_user':
			wp_set_current_user( (int) $ab_it_step['user'] );
			$ab_it_out = get_current_user_id();
			break;
		case 'rest':
			// A request to the REST server of this process, as the site editor
			// saves a template, a template part or the global styles (Z8
			// branch 9b): method, route, body (its parameters).
			$ab_it_request = new WP_REST_Request( (string) $ab_it_step['method'], (string) $ab_it_step['route'] );
			foreach ( isset( $ab_it_step['body'] ) && is_array( $ab_it_step['body'] ) ? $ab_it_step['body'] : array() as $ab_it_name => $ab_it_value ) {
				$ab_it_request->set_param( $ab_it_name, $ab_it_value );
			}
			$ab_it_response = rest_do_request( $ab_it_request );
			$ab_it_out      = array(
				'status' => $ab_it_response->get_status(),
				'data'   => rest_get_server()->response_to_data( $ab_it_response, false ),
			);
			break;
		case 'global_styles_id':
			// The post of the global styles of the active theme, made as the
			// site editor makes it where there is none.
			$ab_it_out = WP_Theme_JSON_Resolver::get_user_global_styles_post_id();
			break;
		case 'set_term_slugs':
			$ab_it_out = wp_set_object_terms( (int) $ab_it_step['post'], array_map( 'strval', $ab_it_step['terms'] ), $ab_it_step['taxonomy'] );
			break;
		case 'upload':
			// An attachment as the media library makes it (Z8 branch 10): the
			// file under the uploads of a month (time), then the attachment and
			// its metadata with the sizes (wp_generate_attachment_metadata());
			// the bytes in base64 (bytes) or a JPEG of a colour (image: w, h,
			// rgb); args of the attachment (post_title, post_parent, …), alt.
			// media.php as the media library has it (the metadata of an audio
			// or a video: wp_read_video_metadata()).
			require_once ABSPATH . 'wp-admin/includes/image.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			$ab_it_bytes = isset( $ab_it_step['bytes'] ) ? base64_decode( (string) $ab_it_step['bytes'] ) : '';
			if ( isset( $ab_it_step['image'] ) ) {
				$ab_it_gd = imagecreatetruecolor( (int) $ab_it_step['image']['w'], (int) $ab_it_step['image']['h'] );
				imagefilledrectangle( $ab_it_gd, 0, 0, (int) $ab_it_step['image']['w'], (int) $ab_it_step['image']['h'], imagecolorallocate( $ab_it_gd, ...array_map( 'intval', $ab_it_step['image']['rgb'] ) ) );
				ob_start();
				imagejpeg( $ab_it_gd, null, 90 );
				$ab_it_bytes = (string) ob_get_clean();
			}
			$ab_it_up = wp_upload_bits( (string) $ab_it_step['name'], null, $ab_it_bytes, isset( $ab_it_step['time'] ) ? (string) $ab_it_step['time'] : '2026/10' );
			if ( ! empty( $ab_it_up['error'] ) ) {
				$ab_it_out = new WP_Error( 'upload', (string) $ab_it_up['error'] );
				break;
			}
			$ab_it_args = array_merge(
				array(
					'post_mime_type' => (string) $ab_it_step['mime'],
					'post_title'     => pathinfo( (string) $ab_it_step['name'], PATHINFO_FILENAME ),
					'post_status'    => 'inherit',
					'post_date'      => '2026-10-01 10:00:00',
					'post_date_gmt'  => '2026-10-01 10:00:00',
				),
				isset( $ab_it_step['args'] ) ? (array) $ab_it_step['args'] : array()
			);
			$ab_it_out  = wp_insert_attachment( wp_slash( $ab_it_args ), $ab_it_up['file'], 0, true );
			if ( is_wp_error( $ab_it_out ) ) {
				break;
			}
			if ( ! isset( $ab_it_step['generate'] ) || $ab_it_step['generate'] ) {
				wp_update_attachment_metadata( $ab_it_out, wp_generate_attachment_metadata( $ab_it_out, $ab_it_up['file'] ) );
			}
			if ( isset( $ab_it_step['alt'] ) ) {
				update_post_meta( $ab_it_out, '_wp_attachment_image_alt', wp_slash( (string) $ab_it_step['alt'] ) );
			}
			break;
		case 'edit_image':
			// An image edited as wp_save_image() saves it (Z8 branch 10): the
			// edited bytes under <name>-e<suffix>.<ext> beside the file, the
			// attachment pointed at it with its new sizes, the original kept in
			// _wp_attachment_backup_sizes (full-orig).
			require_once ABSPATH . 'wp-admin/includes/image.php';
			$ab_it_file = get_attached_file( (int) $ab_it_step['post'] );
			$ab_it_info = pathinfo( $ab_it_file );
			$ab_it_new  = $ab_it_info['dirname'] . '/' . $ab_it_info['filename'] . '-e' . (string) $ab_it_step['suffix'] . '.' . $ab_it_info['extension'];
			$ab_it_gd   = imagecreatetruecolor( (int) $ab_it_step['image']['w'], (int) $ab_it_step['image']['h'] );
			imagefilledrectangle( $ab_it_gd, 0, 0, (int) $ab_it_step['image']['w'], (int) $ab_it_step['image']['h'], imagecolorallocate( $ab_it_gd, ...array_map( 'intval', $ab_it_step['image']['rgb'] ) ) );
			imagejpeg( $ab_it_gd, $ab_it_new, 90 );
			$ab_it_old  = wp_get_attachment_metadata( (int) $ab_it_step['post'] );
			update_post_meta(
				(int) $ab_it_step['post'],
				'_wp_attachment_backup_sizes',
				array(
					'full-orig' => array(
						'width'  => (int) $ab_it_old['width'],
						'height' => (int) $ab_it_old['height'],
						'file'   => wp_basename( $ab_it_file ),
					),
				)
			);
			update_attached_file( (int) $ab_it_step['post'], $ab_it_new );
			wp_update_attachment_metadata( (int) $ab_it_step['post'], wp_generate_attachment_metadata( (int) $ab_it_step['post'], $ab_it_new ) );
			$ab_it_out = get_post_meta( (int) $ab_it_step['post'], '_wp_attached_file', true );
			break;
		case 'put_file':
			// A file under the uploads of the site, past WordPress (path relative to them, bytes in base64).
			$ab_it_full = wp_get_upload_dir()['basedir'] . '/' . (string) $ab_it_step['path'];
			wp_mkdir_p( dirname( $ab_it_full ) );
			$ab_it_out = false !== file_put_contents( $ab_it_full, base64_decode( (string) $ab_it_step['bytes'] ) );
			break;
		case 'report':
			// wp_site_diff worked out to its end in this process and paged, and
			// whether the engine was loaded before it (T2-7 of the partial
			// takeover: the report loads the engine where it asks the writers).
			require_once AB_MCP_DIR . 'includes/sync/class-sync-report.php';
			$ab_it_engine = class_exists( 'AB_MCP_Sync_Engine', false );
			$ab_it_out    = AB_MCP_Sync_Report::call( array( 'packages' => $ab_it_step['packages'] ) );
			for ( $ab_it_n = 0; is_array( $ab_it_out ) && false === $ab_it_out['done'] && $ab_it_n < 300; $ab_it_n++ ) {
				$ab_it_out = AB_MCP_Sync_Report::call( array( 'report_id' => $ab_it_out['report_id'] ) );
			}
			if ( is_array( $ab_it_out ) ) {
				$ab_it_out['all'] = $ab_it_out['entries'];
				for ( $ab_it_page = $ab_it_out; is_array( $ab_it_page ) && null !== $ab_it_page['cursor']; ) {
					$ab_it_page       = AB_MCP_Sync_Report::call( array( 'report_id' => $ab_it_out['report_id'], 'cursor' => $ab_it_page['cursor'] ) );
					$ab_it_out['all'] = is_array( $ab_it_page ) ? array_merge( $ab_it_out['all'], $ab_it_page['entries'] ) : $ab_it_out['all'];
				}
				$ab_it_out['engine_before'] = $ab_it_engine;
			}
			break;
		case 'files_of':
			// The file list of an attachment (AB_MCP_Sync_Media::files()).
			require_once AB_MCP_DIR . 'includes/sync/class-sync-media.php';
			$ab_it_out = AB_MCP_Sync_Media::files( (int) $ab_it_step['post'] );
			break;
		case 'order':
			// The route of the orders (T5) asked through the REST server of
			// this process, as a request without an account: the question
			// back answered by a stand-in (status, headers, body of the
			// step, or error), which counts its calls; with "ask" the
			// question back goes to the integration site A itself (its
			// route of the order sheet, T5 P2) through the test fetcher.
			// Without the class the request is dispatched as it is.
			if ( ! empty( $ab_it_step['ask'] ) ) {
				require_once dirname( __DIR__ ) . '/support/class-test-sync-fetcher.php';
			}
			$ab_it_stub = new class( isset( $ab_it_step['answer'] ) ? (array) $ab_it_step['answer'] : array(), empty( $ab_it_step['ask'] ) ? null : AB_MCP_Test_Sync_Fetcher::for_sites() ) {
				/** @var array[] Every call: url, args. */
				public $calls = array();
				/** @var array The answer of the step. */
				private $answer;
				/** @var object|null The fetcher that asks A itself. */
				private $ask;
				public function __construct( array $answer, $ask ) {
					$this->answer = $answer;
					$this->ask    = $ask;
				}
				public function get( $url, array $args = array() ) {
					$this->calls[] = array(
						'url'  => (string) $url,
						'args' => $args,
					);
					if ( null !== $this->ask ) {
						return $this->ask->get( $url, $args );
					}
					if ( isset( $this->answer['error'] ) ) {
						return new WP_Error( 'ab_it_order_stub', (string) $this->answer['error'] );
					}
					return array(
						'response' => array(
							'code'    => isset( $this->answer['status'] ) ? (int) $this->answer['status'] : 200,
							'message' => '',
						),
						'headers'  => isset( $this->answer['headers'] ) ? (array) $this->answer['headers'] : array(),
						'body'     => isset( $this->answer['body'] ) ? (string) $this->answer['body'] : '',
						'cookies'  => array(),
					);
				}
			};
			$ab_it_filters = array();
			if ( isset( $ab_it_step['deny'] ) ) {
				// The account may not read this post (A2).
				$ab_it_deny      = (int) $ab_it_step['deny'];
				$ab_it_filters[] = array(
					'map_meta_cap',
					static function ( $caps, $cap, $user_id, $args ) use ( $ab_it_deny ) {
						unset( $user_id );
						return in_array( $cap, array( 'read_post', 'edit_post' ), true ) && isset( $args[0] ) && (int) $args[0] === $ab_it_deny ? array( 'do_not_allow' ) : $caps;
					},
					4,
				);
			}
			if ( ! empty( $ab_it_step['off_during'] ) ) {
				// Fetching is switched off on this site while it reads its
				// connections for the answer of status (A1 of Codex at the
				// end of V): once, by the administrator, at the first read.
				$ab_it_off_by    = get_current_user_id();
				$ab_it_off_done  = false;
				$ab_it_filters[] = array(
					'option_ab_mcp_tokens',
					static function ( $value ) use ( $ab_it_off_by, &$ab_it_off_done ) {
						if ( ! $ab_it_off_done ) {
							$ab_it_off_done = true;
							AB_MCP_Sync_Order::forbid( $ab_it_off_by );
						}
						return $value;
					},
					1,
				);
			}
			if ( ! empty( $ab_it_step['packer'] ) ) {
				// A packer of code on this site (the spy of the unit suite), as
				// AlphaBridge MCP Pro registers its own: packages of code are
				// made here (F1 of «Pro-Klick»).
				require_once dirname( __DIR__, 2 ) . '/CodePackerSpy.php';
				$ab_it_packer = 'files' === $ab_it_step['packer'] ? \AlphaBridge\Tests\CodePackerFiles::class : \AlphaBridge\Tests\CodePackerSpy::class;
				add_action(
					'ab_mcp_sync_packers',
					static function () use ( $ab_it_packer ) {
						AB_MCP_Sync_Packers::register( 'code', $ab_it_packer );
					}
				);
			}
			if ( ! empty( $ab_it_step['throw'] ) ) {
				// make() throws inside the inventory.
				require_once AB_MCP_DIR . 'includes/sync/class-sync-export.php';
				AB_MCP_Sync_Inventory::$clock = static function () {
					throw new RuntimeException( 'The clock of the inventory threw (test).' );
				};
			}
			if ( ! empty( $ab_it_step['unmarked'] ) ) {
				// The database does not take the mark of the package, which is written by then.
				$ab_it_filters[] = array(
					'query',
					static function ( $sql ) {
						return false !== strpos( (string) $sql, 'INSERT INTO' ) && false !== strpos( (string) $sql, "'ab_mcp_sync_order_made'" ) ? 'SELECT ab_it_unread' : $sql;
					},
					1,
				);
			}
			if ( class_exists( 'AB_MCP_Sync_Order', false ) ) {
				remove_filter( 'rest_pre_dispatch', array( 'AB_MCP_Sync_Order', 'serve' ), 10 );
				$ab_it_filters[] = array(
					'rest_pre_dispatch',
					static function ( $result, $server, $request ) use ( $ab_it_stub ) {
						unset( $server );
						return AB_MCP_Sync_Order::respond( $result, $request, $ab_it_stub );
					},
					3,
				);
			}
			foreach ( $ab_it_filters as $ab_it_filter ) {
				add_filter( $ab_it_filter[0], $ab_it_filter[1], 10, $ab_it_filter[2] );
			}
			$ab_it_request = new WP_REST_Request( isset( $ab_it_step['method'] ) ? (string) $ab_it_step['method'] : 'GET', '/' . AB_MCP_REST_NAMESPACE . '/staging-order' );
			$ab_it_request->set_query_params( isset( $ab_it_step['query'] ) ? (array) $ab_it_step['query'] : array() );
			foreach ( isset( $ab_it_step['headers'] ) ? (array) $ab_it_step['headers'] : array() as $ab_it_name => $ab_it_value ) {
				$ab_it_request->set_header( $ab_it_name, $ab_it_value );
			}
			if ( isset( $ab_it_step['body'] ) ) {
				$ab_it_request->set_body( (string) $ab_it_step['body'] );
			}
			$ab_it_admin    = get_current_user_id();
			$ab_it_thrown   = null;
			$ab_it_response = null;
			wp_set_current_user( 0 );
			try {
				$ab_it_response = rest_do_request( $ab_it_request );
			} catch ( Throwable $ab_it_e ) {
				$ab_it_thrown = get_class( $ab_it_e ) . ': ' . $ab_it_e->getMessage();
			}
			$ab_it_out = array(
				'status'  => null === $ab_it_response ? null : $ab_it_response->get_status(),
				'data'    => null === $ab_it_response ? null : rest_get_server()->response_to_data( $ab_it_response, false ),
				'headers' => null === $ab_it_response ? array() : $ab_it_response->get_headers(),
				'calls'   => $ab_it_stub->calls,
				'user'    => get_current_user_id(),
				'thrown'  => $ab_it_thrown,
			);
			foreach ( $ab_it_filters as $ab_it_filter ) {
				remove_filter( $ab_it_filter[0], $ab_it_filter[1], 10 );
			}
			if ( class_exists( 'AB_MCP_Sync_Inventory', false ) ) {
				AB_MCP_Sync_Inventory::$clock = null;
			}
			wp_set_current_user( $ab_it_admin );
			break;
		case 'order_allow':
			$ab_it_out = AB_MCP_Sync_Order::allow( get_current_user_id() );
			break;
		case 'order_forbid':
			$ab_it_out = AB_MCP_Sync_Order::forbid( get_current_user_id() );
			break;
		case 'order_forget':
			// As save() calls it after the record: here with bind() unchanged,
			// as where the new record was not stored.
			$ab_it_out = AB_MCP_Sync_Order::forget();
			break;
		case 'order_permit':
			$ab_it_out = AB_MCP_Sync_Order::permit();
			break;
		case 'order_made':
			$ab_it_out = AB_MCP_Sync_Order::made();
			break;
		case 'user_role':
			$ab_it_user = new WP_User( (int) $ab_it_step['user'] );
			$ab_it_user->set_role( (string) $ab_it_step['role'] );
			$ab_it_out = $ab_it_user->roles;
			break;
		default:
			fwrite( STDERR, "Unknown op {$ab_it_step['op']}.\n" );
			exit( 2 );
	}
	if ( is_wp_error( $ab_it_out ) && isset( $ab_it_step['expect'] ) && 'error' === $ab_it_step['expect'] ) {
		$ab_it_out = array(
			'code'    => $ab_it_out->get_error_code(),
			'message' => $ab_it_out->get_error_message(),
		);
	} elseif ( is_wp_error( $ab_it_out ) ) {
		fwrite( STDERR, "Step $ab_it_i ({$ab_it_step['op']}): " . $ab_it_out->get_error_message() . "\n" );
		exit( 1 );
	}
	$ab_it_vars[ isset( $ab_it_step['as'] ) ? $ab_it_step['as'] : 'step' . $ab_it_i ] = $ab_it_out;
}
echo json_encode( $ab_it_vars, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_PARTIAL_OUTPUT_ON_ERROR );
