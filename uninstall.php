<?php
/**
 * Uninstall cleanup.
 *
 * @package AlphaBridge_MCP
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// The Pro plugin (distributed separately) bundles this same core and shares this
// core data (connections/tokens, tool state, settings, audit log). If Pro is
// still installed, deleting the shared data here would silently wipe Pro's
// connections and configuration. So: leave the data alone while Pro exists —
// Pro's own uninstall cleans up its data, and uninstalling THIS plugin last (or
// alone) removes the shared core data as usual.
//
// Pro is there, whatever its folder is called (a zip uploaded beside a folder
// that is there lies in alphabridge-mcp-pro-1):
// 1. where it runs in this request: WordPress loads every active plugin
//    before a request can delete one, and its main file sets these constants
//    (so does deleting Pro, and then its file is gone: that is no Pro);
// 2. where its file stands at the usual path, whatever is in it;
// 3. for a Pro that does not run (inactive, or active on another site of the
//    network only): where a .php file in the folder of the plugins or of the
//    must-use plugins, or directly in a folder there, has exactly the name or
//    the text domain of Pro in its header. A name with a leading dot is no
//    plugin, as for WordPress.
// A no deletes, so a doubt is a yes: what is there and does not read (a
// folder, a main file, a link to nowhere) may be Pro. Each file is read once;
// a second reading (get_file_data()) that fails would find no header.
$ab_mcp_pro_there = static function () {
	$runs = defined( 'AB_MCP_PRO_FILE' ) ? file_exists( AB_MCP_PRO_FILE ) : defined( 'AB_MCP_PRO_VERSION' );
	if ( $runs || file_exists( WP_PLUGIN_DIR . '/alphabridge-mcp-pro/alphabridge-mcp-pro.php' ) ) {
		return true;
	}
	$dirs = array( array( WP_PLUGIN_DIR, true ) );
	// Most sites have no folder of must-use plugins: that is no doubt.
	if ( defined( 'WPMU_PLUGIN_DIR' ) && ( file_exists( WPMU_PLUGIN_DIR ) || is_link( WPMU_PLUGIN_DIR ) ) ) {
		$dirs[] = array( WPMU_PLUGIN_DIR, true );
	}
	while ( array() !== $dirs ) {
		list( $dir, $top ) = array_shift( $dirs );
		$names             = @scandir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a folder that does not read is an answer here.
		if ( false === $names ) {
			return true;
		}
		foreach ( $names as $name ) {
			$path = $dir . '/' . $name;
			if ( '.' === $name[0] ) {
				continue;
			}
			if ( is_dir( $path ) ) {
				if ( $top ) {
					$dirs[] = array( $path, false );
				}
				continue;
			}
			// What is neither a file nor a folder here may be the folder of a plugin.
			if ( '.php' !== substr( $name, -4 ) && ( ! $top || is_file( $path ) ) ) {
				continue;
			}
			// A read that fails halfway answers '' and not false.
			$head = is_file( $path ) ? @file_get_contents( $path, false, null, 0, 8192 ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the head of a local file; one that does not read is an answer here.
			if ( false === $head || ( '' === $head && 0 !== filesize( $path ) ) ) {
				return true;
			}
			// As get_file_data() finds a header.
			$head = str_replace( "\r", "\n", $head );
			foreach ( array(
				'Plugin Name' => 'AlphaBridge MCP Pro',
				'Text Domain' => 'alphabridge-mcp-pro',
			) as $field => $pro ) {
				if ( preg_match( '/^(?:[ \t]*<\?(?:php)?)?[ \t\/*#@]*' . $field . ':(.*)$/mi', $head, $match ) && _cleanup_header_comment( $match[1] ) === $pro ) {
					return true;
				}
			}
		}
	}
	return false;
};
if ( $ab_mcp_pro_there() ) {
	return;
}

$ab_mcp_options = array(
	'ab_mcp_options',
	'ab_mcp_tokens',
	'ab_mcp_tool_state',
	'ab_mcp_audit',
	'ab_mcp_oauth_clients',
	'ab_mcp_firewall',
	'ab_mcp_connection_check',
	'ab_mcp_review',
	'ab_mcp_review_dismissed',
	'ab_mcp_first_call',
	'ab_mcp_mode_history',
	// The agreement before «Make a staging copy» (since O1,
	// AB_MCP_Site_Mode::OPT_COPY_CONSENT), a row of its own.
	'ab_mcp_copy_consent',
	// Undo (free since 4.9.0; the names Pro gave them): the index, its lock
	// and the window set on Pro's screen.
	'ab_mcp_pro_undo_index',
	'ab_mcp_pro_undo_lock',
	'ab_mcp_pro_undo_ttl_days',
	// The update and activation tools (free since 4.11.0; the names Pro gave
	// them, as Pro's uninstall removes them): the update log, the versions
	// held back, the note on the update lock, the folders an update replaced
	// (network options on a network, removed below as well), and the lock
	// for changes of the code the site runs (on the main site).
	'ab_mcp_pro_update_log',
	'ab_mcp_pro_update_holds',
	'ab_mcp_pro_update_running',
	'ab_mcp_pro_update_replaced',
	'ab_mcp_pro_code_change.lock',
	// The abilities of other plugins an administrator approved (free since
	// 4.12.0, a name of its own: Pro keeps its list of switched-off ones).
	'ab_mcp_abilities_on',
	// The restore points of a staging copy (S1, AB_MCP_Restore_Points): the
	// points (no autoload) and the mark that says whether any stand; the
	// version of their tables goes with the tables below.
	'ab_mcp_restore_points',
	'ab_mcp_restore_mark',
	'ab_mcp_restore_points_lock',
	// «Staging first» (free since 4.15.0): the history of releases and the
	// state of the callers without a token (AB_MCP_Staging_Gate::OPTION);
	// the setting and the acknowledgements live in ab_mcp_options and
	// ab_mcp_tokens, removed above.
	'ab_mcp_staging_first',
	// The record of an address change that is not finished (since 4.17.0,
	// AB_MCP_Site_Address_Journal::OPTION; Pro's wp_change_site_address
	// writes it, this plugin shows and closes it).
	'ab_mcp_site_address_journal',
	// The version of the tables of the takeover (Z8, AB_MCP_Sync_Schema::OPTION).
	'ab_mcp_staging_db_version',
	// The protected store of the takeover (Z8): the id of this installation
	// and the record of the store's last proof
	// (AB_MCP_Protected_Store::OPTION_ID, ::OPTION_PROOF).
	'ab_mcp_install_id',
	'ab_mcp_store_proof',
	// The trust of the takeover (Z8, decision 4): the key of a staging
	// source, its public part, its private key and the secret of its MACs
	// (AB_MCP_Sync_Key::OPTION_SOURCE, ::OPTION_SECRET, ::OPTION_MAC), the
	// anchor of a production site and the key ids it retired
	// (AB_MCP_Sync_Anchor::OPTION, ::OPTION_RETIRED).
	'ab_mcp_sync_source',
	'ab_mcp_sync_secret',
	'ab_mcp_sync_mac',
	'ab_mcp_sync_anchor',
	'ab_mcp_sync_anchor_retired',
	// The takeover lock of a write boundary of a run (Z8, branch 8;
	// AB_MCP_Sync_Guard::OPTION), left behind only by a request that died,
	// and the mark of a site that has had a run (AB_MCP_Sync_Guard::MARK).
	'ab_mcp_sync_boundary',
	'ab_mcp_sync_guard',
	// The fetching by the production site (AB_MCP_Sync_Order): the switch
	// «off», the account that switched it on, the packages it made, the
	// orders seen, the rate, the lock and the mark of a package being made.
	'ab_mcp_sync_order_off',
	'ab_mcp_sync_order_on',
	'ab_mcp_sync_order_made',
	'ab_mcp_sync_order_seen',
	'ab_mcp_sync_order_rate',
	'ab_mcp_sync_order_lock',
	'ab_mcp_sync_order_making',
	// The staging copy (part K1a of «Einrichtung»): the secret, the receipt
	// of the report taken, the lock, the time of the last try of a copy
	// (K2a), the mark.
	'ab_mcp_sync_copy',
	'ab_mcp_sync_copy_done',
	'ab_mcp_sync_copy_lock',
	'ab_mcp_sync_copy_try',
	'ab_mcp_sync_copy_mark',
	// The order of a staging copy this site makes of itself (AB_MCP_Own_Copy::OPTION).
	'ab_mcp_own_copy',
	// The path of that copy, while this site hands on what it gets of it (AB_MCP_Own_Copy_Forward::OPTION).
	'ab_mcp_own_copy_path',
	// The state of this site a staging copy began from (AB_MCP_Sync_Start):
	// the noting under way, the copy it holds for, the lock. The state
	// itself lies in the protected store.
	'ab_mcp_sync_start_taking',
	'ab_mcp_sync_start',
	'ab_mcp_sync_start_lock',
	// When a person last saved each widget area (AB_MCP_Sync_Widget_Times).
	'ab_mcp_widget_times',
	// The widgets WordPress took out of their areas by itself (AB_MCP_Sync_Widget_Struck).
	'ab_mcp_widgets_struck',
	// What was deleted for good out of the trash of a staging copy (AB_MCP_Sync_Gone).
	'ab_mcp_sync_gone',
	// The pickup of the production site (T5): its state, its open order, its lock.
	'ab_mcp_sync_pickup',
	'ab_mcp_sync_pairs_apart',
	'ab_mcp_sync_pickup_order',
	'ab_mcp_sync_pickup_lock',
	// The finding of the last question to the staging copy whether an AI
	// is connected there (V, AB_MCP_Sync_Pickup::OPTION_STATUS).
	'ab_mcp_copy_status',
	// What this site knows of «Show the copy to someone» on its staging
	// copy (R1, AB_MCP_Sync_Pickup::OPTION_BOARD), its password sealed (R2).
	'ab_mcp_copy_board',
	// The moments of the takeover on the page «Staging» (Z8, branch 12;
	// AB_MCP_Transfer_Moments::OPTION): which notice showed, the switch
	// «Hide edition notes», the first report seen.
	'ab_mcp_transfer_moments',
	// «Take over all» and «Take all back» on the page «Staging» (Z8,
	// AB_MCP_Transfer_All::OPTION, ::LOCK): the last chains with their runs
	// and their way back, and the lock a request that died leaves behind.
	'ab_mcp_transfer_all',
	'ab_mcp_transfer_all_lock',
	// «Put this state live» in the card «Your staging copy is ready» (P,
	// AB_MCP_Put_Live::OPTION): the clicks with their rounds.
	'ab_mcp_put_live',
);

// The protected store of the takeover (Z8): the folders of this installation
// (beside the WordPress folder, or in the uploads), each removed only where
// its ownership manifest is this installation's, so an installation beside
// this one keeps its folder; and the daily clean-up. Before the options go:
// the id names the folder.
require_once __DIR__ . '/includes/class-protected-store.php';
$ab_mcp_store_files = static function () {
	AB_MCP_Protected_Store::uninstall();
};

// The tables of the takeover (Z8): object pairs, runs and their steps
// (AB_MCP_Sync_Schema::TABLES), of the current site. On a network there are
// none; a site that was a single site before may still have them, so they
// go on every site as well.
require_once __DIR__ . '/includes/sync/class-sync-schema.php';
require_once __DIR__ . '/includes/class-restore-points.php';
$ab_mcp_sync_tables = static function () {
	AB_MCP_Sync_Schema::uninstall();
	// The marks and images of the restore points (S1) and their version.
	AB_MCP_Restore_Points::uninstall();
};

// The WP-Cron event of the update tools (AB_MCP_Update_Log::RESUME), no
// option: once the plugin is gone nothing would take it off. Per site, as it
// is planned on the site where the hold was written.
$ab_mcp_cron = static function () {
	if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
		wp_clear_scheduled_hook( 'ab_mcp_pro_resume_auto_updates' );
	}
};

// The marks a person has waiting for her next page, transients of every user
// on the current site, each with the row of its end: the outcome of a form of
// «Staging», also the one on top of it (AB_MCP_Transfer::OUTCOME), what «Back
// to» refused (AB_MCP_Admin::RP_SAID) or asks (RP_ASK), and that a page cache could not be
// emptied (AB_MCP_Admin::CACHE_LEFT); and the word of the check before a
// staging copy (AB_MCP_Own_Copy_Asks::WORD). By their names in the table: with an
// external object cache none stands there, and they end by themselves.
$ab_mcp_user_marks = static function () {
	global $wpdb;
	foreach ( array( 'ab_mcp_transfer_outcome_', 'ab_mcp_rp_said_', 'ab_mcp_rp_ask_', 'ab_mcp_cache_left_', 'ab_mcp_own_copy_word_' ) as $ab_mcp_mark ) {
		foreach ( array( '_transient_', '_transient_timeout_' ) as $ab_mcp_row ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $ab_mcp_row . $ab_mcp_mark ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- by the beginning of their names; no function of WordPress does that.
		}
	}
};

// Remove the snapshot files of the undo points: the folder ab-mcp-undo in
// the uploads of the current site, with what is in it (the snapshots, its
// index.php and .htaccess). Nothing below it is a folder. A closure, not a
// function: this file can be read more than once in one request.
$ab_mcp_undo_files = static function () {
	$ab_mcp_up = wp_upload_dir( null, false );
	if ( ! empty( $ab_mcp_up['error'] ) || empty( $ab_mcp_up['basedir'] ) ) {
		return;
	}
	$ab_mcp_dir = rtrim( (string) $ab_mcp_up['basedir'], '/\\' ) . '/ab-mcp-undo';
	if ( ! is_dir( $ab_mcp_dir ) || is_link( $ab_mcp_dir ) ) {
		return;
	}
	foreach ( (array) glob( $ab_mcp_dir . '/{,.}*', GLOB_BRACE ) as $ab_mcp_file ) {
		if ( is_file( $ab_mcp_file ) || is_link( $ab_mcp_file ) ) {
			wp_delete_file( $ab_mcp_file );
		}
	}
	@rmdir( $ab_mcp_dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- a folder left behind is harmless.
};

// A package AlphaBridge took off WordPress's list of automatic updates after
// a failed update (a hold with auto_off, AB_MCP_Update_Log) goes back on it
// before the holds go: with them and the event RESUME gone, nothing else would
// switch it on again (Codex, 30.10.2026). Only those: a package someone had
// switched off before has no auto_off. Network options on a network, plain
// options on a single site, as the holds and the lists are.
foreach ( (array) get_site_option( 'ab_mcp_pro_update_holds', array() ) as $ab_mcp_key => $ab_mcp_hold ) {
	if ( ! is_array( $ab_mcp_hold ) || empty( $ab_mcp_hold['auto_off'] ) || ! preg_match( '/^(plugin|theme):(.+)\z/s', (string) $ab_mcp_key, $ab_mcp_m ) ) {
		continue;
	}
	$ab_mcp_list = (array) get_site_option( 'auto_update_' . $ab_mcp_m[1] . 's', array() );
	if ( ! in_array( $ab_mcp_m[2], $ab_mcp_list, true ) ) {
		$ab_mcp_list[] = $ab_mcp_m[2];
		update_site_option( 'auto_update_' . $ab_mcp_m[1] . 's', array_values( $ab_mcp_list ) );
	}
}

// The preview protection (free since 4.15.0) set blog_public to 0 and kept
// the earlier value in ab_mcp_options; once that option is gone nothing
// would write it back, and the site would stay «discouraged» for search
// engines without a visible reason. Deactivation writes it back too and
// notes it (restored, AB_MCP_Preview_Protection::on_deactivate()); with the
// note the value standing now was chosen after, and stays. This is for an
// uninstall whose deactivation hook never ran. Per site, as the option is.
$ab_mcp_preview_blog_public = static function () {
	$ab_mcp_opts = get_option( 'ab_mcp_options', array() );
	$ab_mcp_pp   = ( is_array( $ab_mcp_opts ) && isset( $ab_mcp_opts['preview_protection'] ) && is_array( $ab_mcp_opts['preview_protection'] ) ) ? $ab_mcp_opts['preview_protection'] : array();
	if ( isset( $ab_mcp_pp['on'], $ab_mcp_pp['hash'] ) && true === $ab_mcp_pp['on'] && '' !== (string) $ab_mcp_pp['hash'] && empty( $ab_mcp_pp['restored'] ) && array_key_exists( 'blog_public', $ab_mcp_pp ) && is_scalar( $ab_mcp_pp['blog_public'] ) ) {
		update_option( 'blog_public', (string) $ab_mcp_pp['blog_public'] );
	}
};

// The must-use loader the preview protection keeps for the requests
// WordPress serves without plugins (AB_MCP_Preview_Protection::write_loader()):
// one file for the install, so once, before the options go.
if ( defined( 'WPMU_PLUGIN_DIR' ) && is_file( WPMU_PLUGIN_DIR . '/alphabridge-preview-protection.php' ) ) {
	wp_delete_file( WPMU_PLUGIN_DIR . '/alphabridge-preview-protection.php' );
}

// Remove what each account put away on the current site: a user option,
// stored under the table prefix of the site (AB_MCP_Connect_Notice::USER_OFF).
$ab_mcp_user_options = static function () {
	global $wpdb;
	delete_metadata( 'user', 0, $wpdb->get_blog_prefix() . 'alphabridge_mcp_notices_off', '', true );
};

$ab_mcp_preview_blog_public();
$ab_mcp_store_files();
foreach ( $ab_mcp_options as $ab_mcp_option ) {
	delete_option( $ab_mcp_option );
}
$ab_mcp_undo_files();
$ab_mcp_cron();
$ab_mcp_user_marks();
$ab_mcp_user_options();
$ab_mcp_sync_tables();

// Whether a user folded the card «Staging» on the settings page
// (AB_MCP_Admin::STAGING_CARD_FOLDED, free since 4.15.0): user meta, of every
// user. User meta belongs to the whole network on a network, so once.
delete_metadata( 'user', 0, 'ab_mcp_staging_card_folded', '', true );

// The update log, the holds, the note on the update lock and the replaced
// folders are network options on a network (on a single site plain options,
// removed above), as Pro's uninstall removes them.
if ( function_exists( 'delete_site_option' ) ) {
	foreach ( array( 'ab_mcp_pro_update_log', 'ab_mcp_pro_update_holds', 'ab_mcp_pro_update_running', 'ab_mcp_pro_update_replaced' ) as $ab_mcp_option ) {
		delete_site_option( $ab_mcp_option );
	}
}

// Multisite: clean per-site options too — on every site. get_sites() stops
// at 100 unless told otherwise, and 'number' => 0 is "no limit".
if ( is_multisite() ) {
	$ab_mcp_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $ab_mcp_sites as $ab_mcp_site_id ) {
		switch_to_blog( $ab_mcp_site_id );
		$ab_mcp_preview_blog_public();
		$ab_mcp_store_files();
		foreach ( $ab_mcp_options as $ab_mcp_option ) {
			delete_option( $ab_mcp_option );
		}
		$ab_mcp_undo_files();
		$ab_mcp_cron();
		$ab_mcp_user_marks();
		$ab_mcp_user_options();
		$ab_mcp_sync_tables();
		restore_current_blog();
	}
}
