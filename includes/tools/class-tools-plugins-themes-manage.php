<?php
/**
 * Switching plugins and themes on and off: wp_activate_plugin,
 * wp_deactivate_plugin and wp_activate_theme.
 *
 * Free since 4.11.0, before in AlphaBridge MCP Pro only (its class
 * AB_MCP_Tools_Plugins_Themes, which also holds the theme file tools that
 * stay in Pro). Taken over without a change of behaviour: an activation is
 * checked by AB_MCP_Activation_Guard (test requests before and after, taken
 * back where the site does worse), a theme switch records an undo point
 * (kind theme) that wp_undo reverses through switch_to(). The reading tools
 * wp_list_plugins and wp_list_themes are in AB_MCP_Tools_Plugins_Themes_List.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

// Activating a plugin or theme is checked with test requests before and after,
// and taken back where the site does worse.
require_once dirname( __DIR__ ) . '/lifecycle/class-activation-guard.php';
// A theme switch taken back leaves menu locations, widgets and rewrite rules
// as they were.
require_once dirname( __DIR__ ) . '/lifecycle/class-theme-switch-state.php';
// The files of wp-admin a deactivation routine expects.
require_once dirname( __DIR__ ) . '/lifecycle/class-admin-files.php';

/**
 * Class AB_MCP_Tools_Plugins_Themes_Manage
 */
class AB_MCP_Tools_Plugins_Themes_Manage extends AB_MCP_Tools_Base {

	/**
	 * Register tools.
	 *
	 * @param AB_MCP_Tool_Registry $r Registry.
	 */
	public static function register( AB_MCP_Tool_Registry $r ) {

		$r->register(
			'wp_activate_plugin',
			array(
				'description' => 'Activate an installed plugin on this site, named by its file as wp_list_plugins lists it (e.g. akismet/akismet.php); installing is wp_install_plugin; network-wide activation on a multisite network is done under Network Admin › Plugins. Needs activate_plugins. A plugin taken back after a failed check is deactivated without its deactivation routine, as WordPress does after a fatal error.' . AB_MCP_Activation_Guard::DESCRIPTION,
				'capability'  => 'activate_plugins',
				'dangerous'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'plugin' ),
					'properties' => array( 'plugin' => array( 'type' => 'string', 'description' => 'Plugin identifier as wp_list_plugins returns it in file: folder and main file, e.g. "akismet/akismet.php" (a single-file plugin as "hello.php").' ) ),
				),
				'callback'    => array( __CLASS__, 'activate_plugin' ),
			)
		);

		$r->register(
			'wp_deactivate_plugin',
			array(
				'description' => 'Deactivate a plugin by its file path as wp_list_plugins lists it (e.g. akismet/akismet.php). The answer says in was_active whether it was active before. An entry of the list of active plugins whose plugin file is missing (a folder deleted over FTP, say) is taken out of the list, as the Plugins page of wp-admin does; the answer then has file_missing true. AlphaBridge itself (AlphaBridge MCP, AlphaBridge MCP Pro, the owner drop-in) is refused here, because deactivating it would end this connection or take tools away from it; it is deactivated in wp-admin under Plugins. wp_activate_plugin is the reverse.',
				'capability'  => 'activate_plugins',
				'dangerous'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'plugin' ),
					'properties' => array( 'plugin' => array( 'type' => 'string', 'description' => 'Exact identifier of an installed plugin as wp_list_plugins returns it in file, e.g. "akismet/akismet.php", or of an entry of the list of active plugins whose file is missing. Anything else is refused.' ) ),
				),
				'callback'    => array( __CLASS__, 'deactivate_plugin' ),
			)
		);

		$r->register(
			'wp_activate_theme',
			array(
				'description' => 'Switch the active theme to an installed theme (wp_install_theme installs one), named by its directory as wp_list_themes lists it (e.g. "twentytwentyfour", a child theme, or "collection/theme" for a theme inside a collection). Refuses, with the reason, a theme that is broken (a child without its parent), that the network does not allow on this site, or whose PHP/WordPress requirement this site does not meet. Records an undo point that switches back to the previous theme; the token is returned in "undo" (null when no snapshot could be taken). A theme taken back after a failed check is replaced by the previous one again.' . AB_MCP_Activation_Guard::DESCRIPTION,
				'capability'  => 'switch_themes',
				'dangerous'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'theme' ),
					'properties' => array(
						'theme' => array( 'type' => 'string', 'description' => 'Theme folder (stylesheet) as wp_list_themes lists it in slug, e.g. "twentytwentyfour" or "collection/theme"; a child theme is named by its own folder, not its parent\'s.' ),
					),
				),
				'callback'    => array( __CLASS__, 'activate_theme' ),
			)
		);
	}

	/* --------------------------------------------------------------- plugins */

	/**
	 * Activate plugin, through AB_MCP_Activation_Guard: test requests
	 * before and after, taken back where the site does worse.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function activate_plugin( $a ) {
		$plugin = self::s( $a, 'plugin' );
		$result = AB_MCP_Activation_Guard::plugin( $plugin );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return array(
			'activated' => true,
			'plugin'    => $plugin,
		) + $result;
	}

	/**
	 * Deactivate plugin: only the exact identifier of an installed plugin, as
	 * wp_delete_plugin takes it. Before 4.7.4 any string went through, and the
	 * answer said "deactivated" whether anything was or not.
	 *
	 * AlphaBridge itself is refused, as by wp_update_plugin and
	 * wp_delete_plugin: the connection that asks would end or lose its tools,
	 * and only wp-admin brings them back. «Deactivate every plugin, then turn
	 * them on one by one» is the usual way to find a conflict, and an
	 * assistant that follows it must not cut itself off halfway.
	 *
	 * Since 4.17.0 also an entry of the site's list whose plugin file is
	 * missing (missing_entry()), which no other way over MCP removes. No undo
	 * point and no change lock, as for any deactivation by this tool.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function deactivate_plugin( $a ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$plugin    = self::s( $a, 'plugin' );
		$installed = '' !== $plugin && 0 === validate_file( $plugin ) && array_key_exists( $plugin, get_plugins() );
		// An entry of the site's list whose plugin file is gone (since
		// 4.17.0): see missing_entry().
		$missing = ! $installed && self::missing_entry( $plugin );
		if ( ! $installed && ! $missing ) {
			return new WP_Error( 'ab_mcp_bad_plugin', __( 'plugin must be the exact identifier of an installed plugin, e.g. "akismet/akismet.php". wp_list_plugins lists the installed plugins with their identifiers (file).', 'alphabridge-mcp' ) );
		}
		if ( is_wp_error( AB_MCP_Own_Files::own_file_refusal( WP_PLUGIN_DIR . '/' . $plugin ) ) ) {
			return new WP_Error(
				'ab_mcp_deactivate_own',
				__( 'Not deactivated: this is AlphaBridge itself (AlphaBridge MCP, AlphaBridge MCP Pro or the owner drop-in). It is not deactivated through AlphaBridge: that would end this connection or take tools away from it, and only wp-admin brings them back. Nothing was changed. Deactivate it in wp-admin under Plugins.', 'alphabridge-mcp' )
			);
		}
		if ( $missing ) {
			return self::remove_missing_entry( $plugin );
		}
		// deactivate_plugins() takes a plugin active on the network off the
		// network's list too, so for every site: that takes the network's own
		// right, not activate_plugins of one site (Codex, 30.10.2026).
		$network = is_multisite() && is_plugin_active_for_network( $plugin );
		if ( $network && ! current_user_can( 'manage_network_plugins' ) ) {
			return AB_MCP_Guidance::role_refusal(
				__( 'Not deactivated: the plugin is active on the whole network, so deactivating it turns it off for every site, and that takes a network administrator. Nothing was changed. Ask a network administrator to deactivate it under Network Admin › Plugins.', 'alphabridge-mcp' ),
				array(
					'steps' => '',
					'url'   => network_admin_url( 'plugins.php' ),
				)
			);
		}
		$was_active = is_plugin_active( $plugin );
		// Its deactivation routine runs here as in wp-admin, with wp-admin's
		// files loaded: without them WP Super Cache's ended with a fatal
		// error, and the plugin stayed active (31.10.2026).
		AB_MCP_Admin_Files::load();
		deactivate_plugins( array( $plugin ) );
		return array(
			'deactivated' => true,
			'plugin'      => $plugin,
			'was_active'  => $was_active,
		) + ( $network ? array( 'network_wide' => true ) : array() );
	}

	/**
	 * Is this an entry of the site's list of active plugins whose plugin file
	 * is gone — a folder deleted over FTP, a plugin removed by its host?
	 *
	 * Such an entry is harmless when the site loads (WordPress skips a file
	 * that does not exist), but it stays in active_plugins until somebody
	 * opens the Plugins page of wp-admin, which takes it out
	 * (validate_active_plugins()); over MCP it could not be removed at all
	 * before 4.17.0, since get_plugins() does not list it. The raw option is
	 * no way either: active_plugins stays protected (AB_MCP_Option_Guard),
	 * and its refusal names this tool.
	 *
	 * Narrow on purpose, so this opens nothing else: the entry stands in the
	 * site's list exactly as given, has the form of a plugin file (a PHP
	 * file in the plugins folder or one folder below, no empty, "." or ".."
	 * part, no backslash, nothing validate_file() refuses) and its file does
	 * not exist. A file that exists but has no plugin header is still loaded
	 * by WordPress on every request and is not taken out of the list here.
	 * The network's list is not looked at.
	 *
	 * @param string $plugin Plugin file as given.
	 * @return bool
	 */
	private static function missing_entry( $plugin ) {
		if ( 0 !== validate_file( $plugin ) || false !== strpos( $plugin, '\\' ) || '.php' !== substr( $plugin, -4 ) ) {
			return false;
		}
		$parts = explode( '/', $plugin );
		if ( count( $parts ) > 2 ) {
			return false;
		}
		// validate_file() lets "/x.php", "./x.php" and "x//y.php" pass; a
		// ".." part it refuses itself.
		foreach ( $parts as $part ) {
			if ( '' === $part || '.' === $part ) {
				return false;
			}
		}
		if ( file_exists( WP_PLUGIN_DIR . '/' . $plugin ) ) {
			return false;
		}
		return in_array( $plugin, (array) get_option( 'active_plugins', array() ), true );
	}

	/**
	 * Take an entry without its file out of the site's list, as wp-admin's
	 * Plugins page does (validate_active_plugins()): deactivate_plugins()
	 * silent — the plugin's own code never loaded, so it has no deactivation
	 * routine to run — and with network_wide false, which leaves the
	 * network's list alone (an entry there is a network administrator's,
	 * under Network Admin › Plugins). Read back: an entry a hook put back is
	 * not reported as removed.
	 *
	 * @param string $plugin Plugin file.
	 * @return array|WP_Error
	 */
	private static function remove_missing_entry( $plugin ) {
		// As for every deactivation: hooks of other plugins on the option
		// may expect wp-admin's files.
		AB_MCP_Admin_Files::load();
		deactivate_plugins( array( $plugin ), true, false );
		if ( in_array( $plugin, (array) get_option( 'active_plugins', array() ), true ) ) {
			return new WP_Error(
				'ab_mcp_deactivate_failed',
				AB_MCP_Guidance::compose(
					__( 'The entry of a plugin whose file is missing is still in the list of active plugins: another plugin put it back when it was taken out.', 'alphabridge-mcp' ),
					__( 'Ask an administrator to open the Plugins page in wp-admin, which removes such entries itself, and to check there that the plugin no longer counts as active.', 'alphabridge-mcp' ),
					admin_url( 'plugins.php' )
				)
			);
		}
		return array(
			'deactivated'  => true,
			'plugin'       => $plugin,
			'was_active'   => true,
			'file_missing' => true,
			'note'         => __( 'The plugin file was missing, so the plugin had not been loaded: only its entry was taken out of the list of active plugins, as the Plugins page of wp-admin does.', 'alphabridge-mcp' ),
		);
	}

	/* --------------------------------------------------------------- themes */

	/**
	 * Activate an installed theme.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function activate_theme( $a ) {
		$need = self::need( $a, array( 'theme' ) );
		if ( is_wp_error( $need ) ) {
			return $need;
		}
		return self::switch_to( self::s( $a, 'theme' ), 'wp_activate_theme' );
	}

	/**
	 * Make an installed theme the active one. Shared by wp_activate_theme, by
	 * the activate_theme flag of wp_deploy_push_zip and by the activate flag of
	 * wp_install_theme_zip, so they refuse the same things, check the switch
	 * the same way (AB_MCP_Activation_Guard: test requests before and
	 * after, back to the previous theme where the site does worse) and record
	 * the same undo point — only for a switch that is kept: one taken back
	 * has nothing to undo.
	 *
	 * @param string $slug Theme directory name.
	 * @param string $via  The tool that asked; goes into the summary only. The
	 *                     undo point always belongs to wp_activate_theme, the
	 *                     tool whose capability a restore re-checks.
	 * @return array|WP_Error
	 */
	public static function switch_to( $slug, $via = 'wp_activate_theme' ) {
		$slug = trim( (string) $slug );
		// The registry checks this for wp_activate_theme; the deploy tool reaches
		// this method directly, so it is asked again here.
		if ( ! current_user_can( 'switch_themes' ) ) {
			return AB_MCP_Guidance::role_refusal( __( 'Your account cannot switch themes. It takes the switch_themes capability, which administrators have; connect with such an account.', 'alphabridge-mcp' ) );
		}
		// Files that arrived a moment ago (a deploy) are not in the theme cache yet.
		if ( function_exists( 'wp_clean_themes_cache' ) ) {
			wp_clean_themes_cache( false );
		}
		$why = self::activation_blocker( $slug );
		if ( '' !== $why[0] ) {
			$codes = array(
				'invalid'      => 'ab_mcp_bad_theme',
				'gone'         => 'ab_mcp_no_theme',
				'broken'       => 'ab_mcp_theme_broken',
				'not_allowed'  => 'ab_mcp_theme_not_allowed',
				'requirements' => 'ab_mcp_theme_requirements',
			);
			return new WP_Error( $codes[ $why[0] ], self::blocker_message( $why ) );
		}
		// The state before is read from here on, so under the lock: read
		// before another activation's switch and used after it, the way back
		// would undo that one (AB_MCP_Change_Lock).
		$lock = AB_MCP_Change_Lock::take();
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}
		try {
			return self::switch_locked( $slug, $via, $why[1] );
		} finally {
			AB_MCP_Activation_Guard::release_lock();
		}
	}

	/**
	 * switch_to() under the lock.
	 *
	 * @param string   $slug  Theme directory name.
	 * @param string   $via   The tool that asked.
	 * @param WP_Theme $theme The theme.
	 * @return array|WP_Error
	 */
	private static function switch_locked( $slug, $via, $theme ) {
		$want_template = (string) $theme->get_template();
		// As the table holds it, as the checks after the switch read it.
		list( $prev, $prev_template ) = AB_MCP_Theme_Switch_State::active();
		$summary       = array(
			'slug'    => $slug,
			'name'    => $theme->get( 'Name' ),
			'version' => $theme->get( 'Version' ),
		);
		if ( $prev === $slug ) {
			return array(
				'activated'      => false,
				'already_active' => true,
				'theme'          => $summary,
			);
		}
		// Asked before the switch: whether switch_theme() can bring the
		// previous theme back, and what to write back where it cannot.
		$back = self::activation_blocker( $prev );
		$snap = self::theme_options();
		// Menus, widgets and rewrite rules as they are right before the switch
		// (AB_MCP_Theme_Switch_State), and after a switch back which of
		// them did not come back (null: nothing was written back).
		$state = null;
		$off   = null;
		// The autoload flags of both themes' settings, which switch_theme()
		// sets past the option functions; a switch taken back puts them back
		// (AB_MCP_Theme_Switch_State::autoload_of()).
		$flags = array();
		// The restore points that had a mark of the widget areas before.
		$marked = null;
		$kept   = AB_MCP_Activation_Guard::activate(
			array(
				'type'      => 'theme',
				'item'      => $slug,
				'template'  => $want_template,
				'previous'  => $prev,
				'activate'  => static function () use ( $slug, $prev, &$state, &$flags, &$marked ) {
					$state = AB_MCP_Theme_Switch_State::take( $slug );
					$flags = AB_MCP_Theme_Switch_State::autoload_of( array( 'theme_mods_' . $prev, 'theme_mods_' . $slug ) );
					// switch_theme() sets these two flags past the core's
					// announcements: the restore points of a staging copy
					// keep both rows first (S1, H); so the widget areas,
					// which the next request maps onto the new theme, past
					// this call (A2 after Codex; kept_widget_marks()).
					require_once dirname( __DIR__ ) . '/class-restore-points.php';
					AB_MCP_Restore_Points::before_change( 'option', 'theme_mods_' . $prev );
					AB_MCP_Restore_Points::before_change( 'option', 'theme_mods_' . $slug );
					$marked = AB_MCP_Restore_Points::marked( 'option', 'sidebars_widgets' );
					AB_MCP_Restore_Points::before_change( 'option', 'sidebars_widgets' );
					switch_theme( $slug );
					return ( (string) get_stylesheet() === $slug ) ? true : new WP_Error( 'ab_mcp_switch_failed', __( 'The theme did not become active. Activate it in wp-admin under Appearance › Themes.', 'alphabridge-mcp' ) );
				},
				// On means the theme with its template: switch_theme() writes the
				// template, then the stylesheet, and a filter can keep either
				// (Codex, 05.10.2026). Neither on nor as before is a switch half
				// done, and activate() takes that back.
				// Read from the table: a test request whose theme code switched
				// the theme wrote it there, past this request's copy.
				'is_on'     => static function () use ( $slug, $want_template ) {
					list( $stylesheet, $template ) = AB_MCP_Theme_Switch_State::active();
					return $stylesheet === $slug && $template === $want_template;
				},
				'changed'   => static function () use ( $prev, $prev_template ) {
					list( $stylesheet, $template ) = AB_MCP_Theme_Switch_State::active();
					return $stylesheet !== $prev || $template !== $prev_template;
				},
				'take_back' => static function () use ( $prev, $prev_template, $back, $snap, &$state, &$off, &$flags ) {
					if ( ! is_array( $state ) ) {
						$ok = self::switch_back( $prev, $prev_template, '' === $back[0], $snap );
					} else {
						// No moment in which the switch back is announced to the
						// next request, which would map the menus of the theme
						// taken back onto the previous one.
						$before = AB_MCP_Theme_Switch_State::hold( $state );
						$ok     = false;
						try {
							$ok = self::switch_back( $prev, $prev_template, '' === $back[0], $snap );
						} finally {
							AB_MCP_Theme_Switch_State::release();
							if ( ! $ok ) {
								AB_MCP_Theme_Switch_State::unhold( $before );
							}
						}
						// The rest before the control round.
						if ( $ok ) {
							$off = AB_MCP_Theme_Switch_State::restore( $state );
						}
					}
					// Also where switch_back() wrote the options itself: the
					// active theme's settings would otherwise load with no
					// request, the ones of the theme taken back with every one.
					if ( $ok ) {
						AB_MCP_Theme_Switch_State::put_autoload( $flags );
					}
					return $ok;
				},
				'restored'  => static function () use ( &$off ) {
					return $off;
				},
			)
		);
		if ( is_array( $state ) && is_array( $marked ) ) {
			self::kept_widget_marks( $slug, $state, $marked );
		}
		if ( is_wp_error( $kept ) ) {
			return $kept;
		}
		$undo = null;
		$note = null;
		if ( '' !== $back[0] ) {
			// get_stylesheet() hands back what the option holds: a name that is
			// no directory WordPress lists, a theme that is broken, withheld by
			// the network or below the site's PHP/WordPress. None of these can
			// be switched back to, so no token is issued — and the answer says why.
			$note = sprintf(
				/* translators: %s: reason the previous theme cannot be activated */
				__( 'No undo point: the previous theme cannot be switched back to (%s)', 'alphabridge-mcp' ),
				self::blocker_message( $back )
			);
		} elseif ( class_exists( 'AB_MCP_Undo' ) ) {
			$undo = AB_MCP_Undo::record(
				array(
					'tool'    => 'wp_activate_theme',
					'cap'     => 'switch_themes',
					'kind'    => 'theme',
					'summary' => sprintf( '%s: %s -> %s', $via, $prev, $slug ),
					'items'   => 1,
					'data'    => array(
						'stylesheet' => $prev,
						'template'   => $prev_template,
					),
				)
			);
		}
		$out = array(
			'activated' => true,
			'theme'     => $summary,
			'previous'  => array( 'slug' => $prev ),
			'undo'      => $undo,
		);
		if ( null !== $note ) {
			$out['undo_note'] = $note;
		}
		return $out + $kept;
	}

	/**
	 * The mark of the widget areas set before the switch stays only where
	 * the switch changed them (A after the confirmation by Codex): settled
	 * (no switch pending, so the request that maps them has run, a test
	 * request of the activation as a rule) and the areas as before, the
	 * marks it set go again, and a widget a person moves later stays on
	 * «Back to». Still pending, the mapping is yet to come: the marks stay.
	 *
	 * @param string $slug   Stylesheet switched to.
	 * @param array  $state  What AB_MCP_Theme_Switch_State::take() read before the switch.
	 * @param int[]  $marked The points that had a mark of the areas before.
	 */
	private static function kept_widget_marks( $slug, array $state, array $marked ) {
		// Read from the table, as take() reads before a switch.
		$now     = AB_MCP_Theme_Switch_State::take( $slug );
		$settled = in_array( $now['theme_switched'], array( AB_MCP_Theme_Switch_State::ABSENT, '', false ), true );
		if ( ! $settled || $now['sidebars_widgets'] !== $state['sidebars_widgets'] ) {
			return;
		}
		AB_MCP_Restore_Points::unmark( 'option', 'sidebars_widgets', $marked );
	}

	/**
	 * The options switch_theme() writes, as they are now.
	 *
	 * @return array<string,mixed> Option => value (false where it is not set).
	 */
	private static function theme_options() {
		$out = array();
		// As the table holds them, past any filter on them: the way back
		// writes these, and a filtered value would land in the table (Codex,
		// 05.10.2026).
		foreach ( array( 'template', 'stylesheet', 'template_root', 'stylesheet_root', 'current_theme', 'theme_switched' ) as $name ) {
			$out[ $name ] = AB_MCP_Theme_Switch_State::stored_option( $name );
		}
		return $out;
	}

	/**
	 * Back to the previous theme after a switch the test requests took back:
	 * with switch_theme(), as wp-admin switches back, where WordPress would
	 * switch to it now; otherwise — a previous theme WordPress would not
	 * switch to any more (switch_theme() would end the request with
	 * wp_die()), or one switch_theme() did not bring back — the options
	 * switch_theme() writes go back to what they were.
	 *
	 * @param string $prev          Previous stylesheet.
	 * @param string $prev_template Previous template.
	 * @param bool   $switchable    Whether switch_theme() may be asked.
	 * @param array  $snap          theme_options() before the switch.
	 * @return bool Whether the previous theme is active again.
	 */
	private static function switch_back( $prev, $prev_template, $switchable, array $snap ) {
		if ( $switchable ) {
			switch_theme( $prev );
		}
		if ( (string) get_stylesheet() !== $prev || (string) get_template() !== $prev_template ) {
			// Each by its fixed name: no option a caller names is written here.
			// As the table held them; put() writes past a filtered comparison.
			foreach ( array( 'template', 'stylesheet', 'template_root', 'stylesheet_root', 'current_theme', 'theme_switched' ) as $name ) {
				AB_MCP_Theme_Switch_State::put( $name, $snap[ $name ] );
			}
		}
		list( $stylesheet, $template ) = AB_MCP_Theme_Switch_State::active();
		return $stylesheet === $prev && $template === $prev_template;
	}

	/**
	 * The shape of a theme's directory name as WordPress lists it: one
	 * directory, or one directory inside a collection ("collection/theme"),
	 * no segment starting with a dot (WordPress skips those), no backslash,
	 * no NUL. Anything installed passes; a path of the caller's own making
	 * does not.
	 *
	 * @param mixed $slug Name.
	 * @return bool
	 */
	public static function theme_name_ok( $slug ) {
		if ( ! is_string( $slug ) || '' === $slug || strlen( $slug ) > 255 || 1 === preg_match( '/[\\\\\0]/', $slug ) ) {
			return false;
		}
		$parts = explode( '/', $slug );
		if ( count( $parts ) > 2 ) {
			return false;
		}
		foreach ( $parts as $seg ) {
			if ( '' === $seg || '.' === $seg[0] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The installed theme of exactly that name, or null. Looked up in the
	 * list WordPress keeps (broken ones included) rather than built from the
	 * name, so only a directory that really is a theme root can be named.
	 *
	 * @param string $slug Name.
	 * @return WP_Theme|null
	 */
	public static function installed_theme( $slug ) {
		$themes = wp_get_themes( array( 'errors' => null ) );
		return ( is_array( $themes ) && isset( $themes[ $slug ] ) && is_object( $themes[ $slug ] ) ) ? $themes[ $slug ] : null;
	}

	/**
	 * Why a theme cannot become active on this site right now. One answer for
	 * the tool, the deploy flag and the undo restore, so the three cannot
	 * drift apart.
	 *
	 * @param mixed $slug Name.
	 * @return array{0:string,1:object|null,2:WP_Error|null} Reason ('' = it can;
	 *         'invalid', 'gone', 'broken', 'not_allowed', 'requirements'),
	 *         the theme, WordPress's own error if it gave one.
	 */
	public static function activation_blocker( $slug ) {
		if ( ! self::theme_name_ok( $slug ) ) {
			return array( 'invalid', null, null );
		}
		$theme = self::installed_theme( $slug );
		if ( null === $theme ) {
			return array( 'gone', null, null );
		}
		$errors = $theme->errors();
		if ( $errors ) {
			return array( 'broken', $theme, $errors );
		}
		// A network can withhold a theme from a site; switch_theme() does not ask.
		if ( function_exists( 'is_multisite' ) && is_multisite() && method_exists( $theme, 'is_allowed' ) && ! $theme->is_allowed() ) {
			return array( 'not_allowed', $theme, null );
		}
		// switch_theme() asks this too — and ends the request with wp_die()
		// when the answer is no. Asked here first, so it comes back as data.
		if ( function_exists( 'validate_theme_requirements' ) ) {
			$req = validate_theme_requirements( $slug );
			if ( is_wp_error( $req ) ) {
				return array( 'requirements', $theme, $req );
			}
		}
		return array( '', $theme, null );
	}

	/**
	 * @param array $why Answer of activation_blocker().
	 * @return string
	 */
	public static function blocker_message( array $why ) {
		$wp = ( isset( $why[2] ) && is_wp_error( $why[2] ) ) ? implode( ' ', (array) $why[2]->get_error_messages() ) : '';
		switch ( $why[0] ) {
			case 'invalid':
				return __( 'A theme is named by its directory as wp_list_themes lists it (for a theme inside a collection: "collection/theme").', 'alphabridge-mcp' );
			case 'gone':
				return __( 'Theme not found. wp_list_themes shows the installed themes by their folder name.', 'alphabridge-mcp' );
			case 'broken':
				/* translators: %s: reason WordPress gives */
				return sprintf( __( 'The theme cannot be activated: %s', 'alphabridge-mcp' ), $wp );
			case 'not_allowed':
				return __( 'The network does not allow this theme on this site. A super admin enables it for the site under Network Admin › Themes or Sites.', 'alphabridge-mcp' );
			case 'requirements':
				/* translators: %s: reason WordPress gives */
				return sprintf( __( 'This site does not meet the requirements of the theme: %s Update WordPress or PHP to what it needs, or choose another theme.', 'alphabridge-mcp' ), $wp );
		}
		return '';
	}
}
