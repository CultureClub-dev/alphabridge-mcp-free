<?php
/**
 * The way to where a sentence of «Takeover» sends the person, in wp-admin of
 * this site or of the other one of the pair (Thomas 30.12.2026 09:02:25 and
 * 09:11:32): a link right under it that looks like a button and leads to the
 * very place, in a new tab, so that the list stays. It changes nothing, and no
 * sentence is another for it.
 *
 * The one place that makes an address of a kind and a number, and that asks
 * whether this person may go there: without the right, without the thing
 * (gone, or in the trash) and without a place there is no link. The sentences
 * say which way is theirs: AB_MCP_Transfer_Held::text(), and of
 * AB_MCP_Transfer_View out_text(), stays_text() and refused_text(). Nothing of
 * it is in an answer to an assistant.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Put_Live_Way
 */
final class AB_MCP_Put_Live_Way {

	/** To the thing itself the sentence is of, where it is edited: a page, an image, a category, a menu. */
	const PIECE = 'piece';

	/** The same of what the site editor keeps. */
	const EDITOR = 'editor';

	/** To the menus, open at the one the sentence is of where it is here. */
	const MENUS = 'menus';

	/** To one screen, whatever the sentence is of. */
	const WIDGETS    = 'widgets';
	const MEDIA      = 'media';
	const READING    = 'reading';
	const WRITING    = 'writing';
	const CUSTOMIZER = 'customizer';

	/** To where Elementor has what it shows switched on and off. */
	const ELEMENTOR = 'elementor';

	/** To a popup, whose number here follows it (popup()). */
	const POPUP = 'popup:';

	/** To what of this site loads a popup on other pages (place()), with its kind and its number after it. */
	const PLACE = 'place:';

	/** To the settings of a plugin, whose folder follows it (settings()), and to a form of one, whose type and number here do (form()). */
	const SETTINGS = 'settings:';
	const FORM     = 'form:';

	/** To the editor of TranslatePress, over this site as visitors see it. */
	const TRANSLATIONS = 'translations';

	/** To all of a kind, whose kind and type follow it (language()), and to the plugins. */
	const ALL     = 'all:';
	const PLUGINS = 'plugins';

	/** The page each of these plugins has for its settings, by its folder: the name it registers it with in wp-admin. */
	const SETTINGS_PAGES = array(
		'wordpress-seo'               => 'wpseo_page_settings',
		'seo-by-rank-math'            => 'rank-math-options-titles',
		'polylang'                    => 'mlang',
		'translatepress-multilingual' => 'translate-press',
	);

	/** The names of those whose settings the click does not take along. */
	const NAMES = array(
		'polylang'                    => 'Polylang',
		'translatepress-multilingual' => 'TranslatePress',
	);

	/** The page on which a plugin opens a form, by the type of the form: the name it registers it with, and what its address says beside it, with the number of the form for %d. */
	const FORM_PAGES = array(
		AB_MCP_Sync_Forms::TYPE    => array( 'wpcf7', '&post=%d&action=edit' ),
		AB_MCP_Sync_Forms::WPFORMS => array( 'wpforms-builder', '&view=settings&form_id=%d' ),
	);

	/** On the copy: to the thing itself the sentence is of, where it is edited there, of a plugin or theme to the list of all; to the site editor; to the widgets. */
	const COPY         = 'copy';
	const COPY_EDITOR  = 'copy_editor';
	const COPY_WIDGETS = 'copy_widgets';

	/** From the copy to AlphaBridge → Staging of its live site. */
	const LIVE_STAGING = 'live_staging';

	/** To the live site as visitors see it. */
	const SITE = 'site';

	/** The screens: their address in wp-admin and the right WordPress asks for there. */
	const SCREENS = array(
		self::MEDIA      => array( 'upload.php', 'upload_files' ),
		self::READING    => array( 'options-reading.php', 'manage_options' ),
		self::WRITING    => array( 'options-writing.php', 'manage_options' ),
		self::CUSTOMIZER => array( 'customize.php', 'customize' ),
		self::PLUGINS    => array( 'plugins.php', 'activate_plugins' ),
	);

	/** The screen of the copy for a plugin or theme, by its kind: the list of all, as neither has a page of its own there. */
	const LISTS = array(
		'plugin' => 'plugins.php',
		'theme'  => 'themes.php',
	);

	/**
	 * The way to a popup of this site.
	 *
	 * @param mixed $id Its number here; none where nobody knows it.
	 * @return string '' for no way.
	 */
	public static function popup( $id ) {
		return (int) $id > 0 ? self::POPUP . (int) $id : '';
	}

	/**
	 * The way to what of this site loads a popup on other pages.
	 *
	 * @param mixed $place AB_MCP_Sync_Popups::places().
	 * @return string '' for no way.
	 */
	public static function place( $place ) {
		return 1 === preg_match( '/^(?:post|menu_item|widget):./', (string) $place ) ? self::PLACE . $place : '';
	}

	/**
	 * The way of the sentence of what stays on the copy for its language
	 * (AB_MCP_Sync_Languages::text()): to all of its kind here, where the
	 * language plugin offers to create one in each language; to the plugins,
	 * where none runs; to the languages of the one that runs; or to the thing
	 * itself, where it has another language on each site.
	 *
	 * @param mixed $why One of the reasons there.
	 * @param mixed $of  Its kind and its type, with a colon between them.
	 * @return string '' for no way.
	 */
	public static function language( $why, $of ) {
		if ( AB_MCP_Sync_Languages::APART === $why ) {
			return self::PIECE;
		}
		if ( AB_MCP_Sync_Languages::MISSING === $why ) {
			return AB_MCP_Sync_Languages::POLYLANG === AB_MCP_Sync_Languages::here()['runs'] ? self::SETTINGS . 'polylang' : '';
		}
		return AB_MCP_Sync_Languages::OFF === $why ? self::PLUGINS : self::ALL . $of;
	}

	/**
	 * A type or taxonomy as WordPress has it here.
	 *
	 * @param string $of Kind and type (language()).
	 * @return WP_Post_Type|WP_Taxonomy|null Null where it has no list in wp-admin, or this account may not see it.
	 */
	private static function listed( $of ) {
		list( $kind, $type ) = explode( ':', $of, 2 ) + array( '', '' );
		$is                  = 'term' === $kind ? get_taxonomy( $type ) : get_post_type_object( $type );
		return is_object( $is ) && $is->show_ui && current_user_can( 'term' === $kind ? $is->cap->manage_terms : $is->cap->edit_posts ) ? $is : null;
	}

	/**
	 * The way to the settings of a plugin of this site.
	 *
	 * @param mixed $ref The ref of its settings (AB_MCP_Sync_Plugin_Settings::of()).
	 * @return string '' for a plugin whose page is not known.
	 */
	public static function settings( $ref ) {
		$plugin = AB_MCP_Sync_Plugin_Settings::of( $ref )['plugin'];
		return isset( self::SETTINGS_PAGES[ $plugin ] ) ? self::SETTINGS . $plugin : '';
	}

	/**
	 * The way to a form of this site in its plugin.
	 *
	 * @param mixed $type Its type.
	 * @param mixed $id   Its number here; none for one that is not here.
	 * @return string '' for no way.
	 */
	public static function form( $type, $id ) {
		return is_string( $type ) && isset( self::FORM_PAGES[ $type ] ) && (int) $id > 0 ? self::FORM . $type . ':' . (int) $id : '';
	}

	/**
	 * Whether a way leads to each thing its sentence is of, so that each has
	 * its own in its row; else it stands once, under the sentence.
	 *
	 * @param string $way The way.
	 * @return bool
	 */
	public static function of_each( $way ) {
		return in_array( $way, array( self::PIECE, self::EDITOR, self::MENUS, self::COPY ), true );
	}

	/**
	 * Where in wp-admin a thing is edited here: its own page, of a menu item
	 * that of its menu, of a menu the menu screen with it, of a widget and its
	 * area that of all widgets.
	 *
	 * @param string     $kind    Its kind.
	 * @param string     $subtype Its type or taxonomy.
	 * @param int|string $live    Its number here.
	 * @return string The address, not escaped; '' where this account has none, or it is not here or in the trash.
	 */
	public static function url( $kind, $subtype, $live ) {
		switch ( $kind ) {
			case 'menu_item':
				$menus = (int) $live > 0 ? wp_get_object_terms( (int) $live, 'nav_menu', array( 'fields' => 'ids' ) ) : array();
				return is_array( $menus ) && array() !== $menus ? self::url( 'menu', '', $menus[0] ) : '';
			case 'menu':
				$menus = self::menus();
				return '' !== $menus && (int) $live > 0 && get_term( (int) $live, 'nav_menu' ) instanceof WP_Term ? $menus . '?action=edit&menu=' . (int) $live : '';
			case 'widget':
			case 'widget_area':
				return current_user_can( 'edit_theme_options' ) && current_theme_supports( 'widgets' ) ? admin_url( 'widgets.php' ) : '';
			case 'term':
				return (int) $live > 0 ? (string) get_edit_term_link( (int) $live, $subtype ) : '';
			case 'post':
			case 'attachment':
				$post = (int) $live > 0 ? get_post( (int) $live ) : null;
				return is_object( $post ) && 'trash' !== $post->post_status ? (string) get_edit_post_link( (int) $live, 'raw' ) : '';
		}
		return '';
	}

	/**
	 * A screen of wp-admin on the copy. Its address is that of the connection:
	 * the one stored here, for which a person confirmed the key of the copy
	 * (AB_MCP_Sync_Anchor::active()), never one the copy says; of a thing the
	 * copy gives its number alone. None where it is sure that this copy is not
	 * connected any more, and none where WordPress of this site lies elsewhere
	 * than the site: then it can lie so on the copy as well, and where is not
	 * known here (AB_MCP_Guidance::page_of_other_site()). What the person may
	 * do there the copy asks itself.
	 *
	 * @param string $path The screen, under wp-admin/.
	 * @return string Its address, not escaped; '' for none.
	 */
	private static function on_copy( $path ) {
		$pair = class_exists( 'AB_MCP_Sync_Anchor' ) ? AB_MCP_Sync_Anchor::active() : null;
		if ( null === $pair || ( class_exists( 'AB_MCP_Sync_Pickup' ) && '' !== AB_MCP_Sync_Pickup::lost() ) ) {
			return '';
		}
		$known = AB_MCP_Staging::same_site( (string) get_option( 'siteurl' ), (string) get_option( 'home' ) );
		return $known ? $pair['partner_url'] . '/wp-admin/' . $path : '';
	}

	/**
	 * AlphaBridge → Staging of the live site this copy is paired with, at the
	 * address stored here, over its entry (AB_MCP_Guidance::page_of_other_site()).
	 *
	 * @return string Its address, not escaped; '' where this site is no copy of a pair.
	 */
	private static function live_staging() {
		$record = AB_MCP_Staging::record();
		return null !== $record['pair'] && AB_MCP_Staging::ROLE_STAGING === ( $record['role']['value'] ?? null ) ? AB_MCP_Guidance::page_of_other_site( $record['pair']['partner_url'], 'staging', '', true ) : '';
	}

	/**
	 * A page a plugin registered in wp-admin of this site, as WordPress has it:
	 * only while the plugin runs, and for whom has the right it asks for there.
	 *
	 * @param string $name The name it registers it with.
	 * @return string Its address, not escaped; '' for none, also where the menu of wp-admin does not stand in this request.
	 */
	private static function page_of_plugin( $name ) {
		return function_exists( 'menu_page_url' ) ? str_replace( '&#038;', '&', (string) menu_page_url( $name, false ) ) : '';
	}

	/**
	 * Where the plugin of a form opens it.
	 *
	 * @param string $type Its type, one of FORM_PAGES.
	 * @param int    $id   Its number here.
	 * @return string The address, not escaped; '' where it is not here or in the trash, or this account may not change it.
	 */
	private static function form_page( $type, $id ) {
		$form = get_post( $id );
		$may  = AB_MCP_Sync_Forms::TYPE === $type ? current_user_can( 'wpcf7_edit_contact_form', $id ) : AB_MCP_Sync_Forms::may( $type, 'edit_form_single', $id );
		$page = is_object( $form ) && $type === $form->post_type && 'trash' !== $form->post_status && $may ? self::page_of_plugin( self::FORM_PAGES[ $type ][0] ) : '';
		return '' === $page ? '' : $page . sprintf( self::FORM_PAGES[ $type ][1], $id );
	}

	/**
	 * Where a page, a post or an image is edited on the copy, and where it
	 * lists its plugins or themes.
	 *
	 * @param array $one Kind, subtype and ref, its number there.
	 * @return string The address, not escaped; '' where it has no such page.
	 */
	private static function piece_on_copy( array $one ) {
		$kind = (string) ( $one['kind'] ?? '' );
		if ( isset( self::LISTS[ $kind ] ) ) {
			return self::on_copy( self::LISTS[ $kind ] );
		}
		$type = 'post' === $kind ? (string) ( $one['subtype'] ?? '' ) : $kind;
		$type = in_array( $kind, array( 'post', 'attachment' ), true ) ? get_post_type_object( $type ) : null;
		$id   = (int) ( $one['ref'] ?? 0 );
		// The site editor and a plugin with a page of its own have another one.
		return $id > 0 && is_object( $type ) && 'post.php?post=%d' === ( $type->_edit_link ?? '' ) ? self::on_copy( "post.php?post=$id&action=edit" ) : '';
	}

	/**
	 * The screen of the menus.
	 *
	 * @return string Its address; '' where this account or the theme has none.
	 */
	private static function menus() {
		return current_user_can( 'edit_theme_options' ) && current_theme_supports( 'menus' ) ? admin_url( 'nav-menus.php' ) : '';
	}

	/**
	 * Where Elementor has the switch of an element that is off here: in its
	 * Element Manager where somebody switched elements off there, else among
	 * the features in its settings, at the address Elementor itself gives.
	 *
	 * @return string Its address; '' where Elementor does not run here.
	 */
	private static function elementor() {
		$used = AB_MCP_Sync_Elementor::manager_used();
		if ( null === $used ) {
			return '';
		}
		$own = '';
		try {
			$own = ! $used && is_callable( array( '\Elementor\Settings', 'get_settings_tab_url' ) ) ? \Elementor\Settings::get_settings_tab_url( 'experiments' ) : '';
		} catch ( \Throwable $e ) {
			unset( $e ); // Another version of Elementor.
		}
		$own = is_string( $own ) && 0 === strpos( $own, admin_url() ) ? $own : admin_url( 'admin.php?page=elementor#tab-experiments' );
		return $used ? admin_url( 'admin.php?page=elementor-element-manager' ) : $own;
	}

	/**
	 * The editor of TranslatePress, at the address the plugin itself gives it:
	 * that of the home page without a language in it.
	 *
	 * @return string Its address, not escaped; '' where the plugin does not run, or for an account that may not translate here.
	 */
	private static function translations() {
		if ( null === AB_MCP_Sync_Translations::query() || ! AB_MCP_Sync_Translations::may() ) {
			return '';
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- a filter of TranslatePress.
		add_filter( 'trp_add_language_to_home_url_check_for_admin', '__return_false' );
		$url = add_query_arg( 'trp-edit-translation', 'true', home_url() );
		remove_filter( 'trp_add_language_to_home_url_check_for_admin', '__return_false' );
		return $url;
	}

	/**
	 * Where a way leads.
	 *
	 * @param string $way The way.
	 * @param array  $one What the sentence is of: kind, subtype and live, its number here; ref, that on the copy.
	 * @return string The address, not escaped; '' for none.
	 */
	private static function to( $way, array $one ) {
		if ( isset( self::SCREENS[ $way ] ) ) {
			return current_user_can( self::SCREENS[ $way ][1] ) ? admin_url( self::SCREENS[ $way ][0] ) : '';
		}
		if ( self::ELEMENTOR === $way ) {
			return current_user_can( 'manage_options' ) ? self::elementor() : '';
		}
		if ( self::WIDGETS === $way ) {
			return self::url( 'widget_area', '', 0 );
		}
		if ( self::COPY === $way ) {
			return self::piece_on_copy( $one );
		}
		if ( self::LIVE_STAGING === $way ) {
			return self::live_staging();
		}
		if ( self::SITE === $way ) {
			return home_url( '/' );
		}
		if ( self::TRANSLATIONS === $way ) {
			return self::translations();
		}
		if ( self::COPY_EDITOR === $way || self::COPY_WIDGETS === $way ) {
			return self::on_copy( self::COPY_EDITOR === $way ? 'site-editor.php' : 'widgets.php' );
		}
		if ( 0 === strpos( $way, self::POPUP ) ) {
			return self::url( 'post', '', substr( $way, strlen( self::POPUP ) ) );
		}
		if ( 0 === strpos( $way, self::PLACE ) ) {
			list( , $kind, $id ) = explode( ':', $way, 3 );
			$url                 = self::url( $kind, '', $id );
			return '' === $url && 'menu_item' === $kind ? self::menus() : $url;
		}
		if ( 0 === strpos( $way, self::SETTINGS ) ) {
			return self::page_of_plugin( self::SETTINGS_PAGES[ substr( $way, strlen( self::SETTINGS ) ) ] );
		}
		if ( 0 === strpos( $way, self::ALL ) ) {
			$is = self::listed( substr( $way, strlen( self::ALL ) ) );
			if ( $is instanceof WP_Taxonomy ) {
				$of = (string) ( array_values( (array) $is->object_type )[0] ?? 'post' );
				return admin_url( 'edit-tags.php?taxonomy=' . rawurlencode( $is->name ) . ( 'post' === $of ? '' : '&post_type=' . rawurlencode( $of ) ) );
			}
			return null === $is ? '' : admin_url( 'edit.php' . ( 'post' === $is->name ? '' : '?post_type=' . rawurlencode( $is->name ) ) );
		}
		if ( 0 === strpos( $way, self::FORM ) ) {
			list( , $type, $id ) = explode( ':', $way );
			return self::form_page( $type, (int) $id );
		}
		$url = self::of_each( $way ) ? self::url( (string) ( $one['kind'] ?? '' ), (string) ( $one['subtype'] ?? '' ), $one['live'] ?? 0 ) : '';
		return '' === $url && self::MENUS === $way ? self::menus() : $url;
	}

	/**
	 * What the link of a way says.
	 *
	 * @param string $way The way.
	 * @return string Plain text.
	 */
	private static function label( $way ) {
		switch ( $way ) {
			case self::EDITOR:
				return __( 'Open it in the editor', 'alphabridge-mcp' );
			case self::MENUS:
				return __( 'Open the menus', 'alphabridge-mcp' );
			case self::WIDGETS:
				return __( 'Open the widgets', 'alphabridge-mcp' );
			case self::MEDIA:
				return __( 'Open Media on the live site', 'alphabridge-mcp' );
			case self::READING:
				/* translators: Settings → Reading: the menu of wp-admin, as WordPress names it in this language. */
				return __( 'Open Settings → Reading', 'alphabridge-mcp' );
			case self::WRITING:
				/* translators: Settings → Writing: the menu of wp-admin, as WordPress names it in this language. */
				return __( 'Open Settings → Writing', 'alphabridge-mcp' );
			case self::CUSTOMIZER:
				/* translators: Customizer: what Appearance → Customize opens, as WordPress names it in this language. */
				return __( 'Open the Customizer', 'alphabridge-mcp' );
			case self::ELEMENTOR:
				return __( 'Open the settings of Elementor', 'alphabridge-mcp' );
			case self::COPY:
				return __( 'Open it on the copy', 'alphabridge-mcp' );
			case self::COPY_EDITOR:
				return __( 'Open the editor on the copy', 'alphabridge-mcp' );
			case self::COPY_WIDGETS:
				return __( 'Open the widgets on the copy', 'alphabridge-mcp' );
			case self::LIVE_STAGING:
				return __( 'Open AlphaBridge on the live site', 'alphabridge-mcp' );
			case self::SITE:
				return __( 'Open your live site', 'alphabridge-mcp' );
			case self::PLUGINS:
				return __( 'Open Plugins on the live site', 'alphabridge-mcp' );
			case self::TRANSLATIONS:
				return __( 'Open the translation editor on the live site', 'alphabridge-mcp' );
		}
		if ( 0 === strpos( $way, self::ALL ) ) {
			$name = (string) ( self::listed( substr( $way, strlen( self::ALL ) ) )->labels->name ?? '' );
			/* translators: %s: the name of a kind of content as WordPress has it, in the plural, e.g. Pages, Posts or Categories. */
			return '' === $name ? __( 'Open the list on the live site', 'alphabridge-mcp' ) : sprintf( __( 'Open %s on the live site', 'alphabridge-mcp' ), $name );
		}
		if ( 0 === strpos( $way, self::SETTINGS ) ) {
			/* translators: %s: the name of a plugin, e.g. Yoast SEO. */
			return sprintf( __( 'Open the settings of %s', 'alphabridge-mcp' ), self::NAMES[ substr( $way, strlen( self::SETTINGS ) ) ] ?? AB_MCP_Sync_Plugin_Settings::name( substr( $way, strlen( self::SETTINGS ) ) ) );
		}
		if ( 0 === strpos( $way, self::FORM ) ) {
			return __( 'Open this form', 'alphabridge-mcp' );
		}
		if ( 0 === strpos( $way, self::PLACE ) ) {
			$of = explode( ':', $way )[1];
			return 'post' === $of ? __( 'Open it on the live site', 'alphabridge-mcp' ) : self::label( 'widget' === $of ? self::WIDGETS : self::MENUS );
		}
		return 0 === strpos( $way, self::POPUP ) ? __( 'Open this popup', 'alphabridge-mcp' ) : __( 'Open it on the live site', 'alphabridge-mcp' );
	}

	/**
	 * The link of a way.
	 *
	 * @param string $way The way of the sentence; '' for none.
	 * @param array  $one See to().
	 * @return string HTML, escaped; '' where there is none.
	 */
	public static function button( $way, array $one = array() ) {
		return '' === (string) $way ? '' : self::link( self::to( (string) $way, $one ), self::label( (string) $way ) );
	}

	/**
	 * The link of a way to a thing whose address here url() gave already.
	 *
	 * @param string $way The way of the sentence.
	 * @param string $url The address.
	 * @return string HTML, escaped; '' where the way leads elsewhere, or there is no address.
	 */
	public static function button_to( $way, $url ) {
		return self::of_each( $way ) && self::COPY !== $way ? self::link( $url, self::label( $way ) ) : '';
	}

	/**
	 * A link that looks like a button and opens a new tab.
	 *
	 * @param string $url   Where it leads.
	 * @param string $label What it says.
	 * @return string HTML, escaped; '' without an address.
	 */
	public static function link( $url, $label ) {
		return '' === (string) $url ? '' : '<p><a class="ab-btn ab-btn--ghost ab-btn--sm" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $label ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'alphabridge-mcp' ) . '</span></a></p>';
	}
}
