<?php
/**
 * Why each entry of the takeover's tables stands where it stands
 * (AB_MCP_Sync_Kinds::OWNERSHIP and ::LOCKS, AB_MCP_Sync_Exclusions): one
 * reason per entry, with where WordPress or this plugin shows it.
 *
 *   'why'    the reason, in one sentence;
 *   'core'   [file under ABSPATH, line, text on that line, the function it
 *            stands in where the file has the text several times] — the text
 *            is checked against the core in
 *            tests/integration/SyncCoreReasonsTest.php; the line is that of
 *            WordPress 7.1.3, only shows the way and is never checked
 *            (tests/integration/support/class-it-core.php);
 *   'plugin' [file of this repo, line, text on that line] — checked in
 *            tests/SyncKindsTest.php;
 *   'plan'   the decision of the Z8 plan of 01.11.2026.
 *
 * Keys: the keys of OWNERSHIP and LOCKS; for the exclusions post_type:,
 * option:, option_prefix:, option_suffix:, post_meta:, post_meta_prefix:
 * and column:<table>.<column>. tests/SyncKindsTest.php holds that the keys
 * here are exactly the entries of the tables.
 *
 * @package AlphaBridge_MCP
 */

return array(

	/* ------------------------------------------------------- ownership */

	'ownership'  => array(
		'post_type:post'                 => array(
			'why'  => 'A post of the core (A1): its row, meta, terms, author and featured image go with the post kind.',
			'core' => array( array( 'wp-includes/post.php', 24, "'post',", 'create_initial_post_types 1/4' ) ),
			'plan' => 'Entscheid 25 (post: A1)',
		),
		'post_type:page'                 => array(
			'why'  => 'A page of the core (A1), the same store as a post.',
			'core' => array( array( 'wp-includes/post.php', 59, "'page',", 'create_initial_post_types 1/2' ) ),
			'plan' => 'Entscheid 25 (post: A1)',
		),
		'post_type:attachment'           => array(
			'why'  => 'An attachment is a post with files; only the attachment kind knows the file list.',
			'core' => array( array( 'wp-includes/post.php', 93, "'attachment'," ), array( 'wp-includes/post.php', 6926, 'function wp_delete_attachment_files(' ) ),
			'plan' => 'Entscheid 25 und 26 (attachment: A3)',
		),
		'post_type:nav_menu_item'        => array(
			'why'  => 'A menu item exists only within its menu: the menu kind writes it through wp_update_nav_menu_item(), never the post kind.',
			'core' => array( array( 'wp-includes/post.php', 150, "'nav_menu_item'," ), array( 'wp-includes/nav-menu.php', 418, 'function wp_update_nav_menu_item(' ) ),
			'plan' => 'Entscheid 25 (menu: Einträge als eigene Objektpaare)',
		),
		'post_type:custom_css'           => array(
			'why'  => 'Additional CSS is a post per stylesheet that wp_update_custom_css_post() writes: its identity is the stylesheet, not the post.',
			'core' => array( array( 'wp-includes/post.php', 189, "'custom_css'," ), array( 'wp-includes/theme.php', 2084, 'function wp_update_custom_css_post(' ), array( 'wp-includes/theme.php', 2138, "'post_type'             => 'custom_css'," ) ),
			'plan' => 'Entscheid 25 (custom_css: A9)',
		),
		'post_type:customize_changeset'  => array(
			'why'  => 'Publishing a changeset runs its settings through the Customizer (a hook on every status change), not as a post: locked until its schema (Z8d).',
			'core' => array( array( 'wp-includes/post.php', 221, "'customize_changeset',", 'create_initial_post_types 1/2' ), array( 'wp-includes/default-filters.php', 570, "'_wp_customize_publish_changeset'" ) ),
			'plan' => 'Entscheid 30; Erhebung 1.5',
		),
		'post_type:wp_block'             => array(
			'why'  => 'A pattern (A10) is a post; its content goes with the post kind.',
			'core' => array( array( 'wp-includes/post.php', 303, "'wp_block',", 'create_initial_post_types' ) ),
			'plan' => 'Entscheid 25 (post: A10)',
		),
		'post_type:wp_template'          => array(
			'why'  => 'A block template (A10) is a post identified by type, theme and slug.',
			'core' => array( array( 'wp-includes/post.php', 368, "'wp_template'," ) ),
			'plan' => 'Entscheid 25 (post: Vorlagen über Typ, Theme, Slug)',
		),
		'post_type:wp_template_part'     => array(
			'why'  => 'A template part (A10) is a post identified by type, theme and slug.',
			'core' => array( array( 'wp-includes/post.php', 433, "'wp_template_part'," ) ),
			'plan' => 'Entscheid 25 (post: Vorlagen über Typ, Theme, Slug)',
		),
		'post_type:wp_global_styles'     => array(
			'why'  => 'The global styles (A10) are a post per theme.',
			'core' => array( array( 'wp-includes/post.php', 497, "'wp_global_styles',", 'create_initial_post_types 1/2' ) ),
			'plan' => 'Entscheid 25 (post: globale Stile über Typ, Theme, Slug)',
		),
		'post_type:wp_navigation'        => array(
			'why'  => 'A navigation of a block theme (A6) is a post with block markup; it goes as A1 does.',
			'core' => array( array( 'wp-includes/post.php', 539, "'wp_navigation'," ) ),
			'plan' => 'Umfang in Z8: A6 wie A1',
		),
		'post_type:wpcf7_contact_form'   => array(
			'why'  => 'A form of Contact Form 7 6.2.7 is a post of its type with its contents in seven fields (includes/contact-form.php, WPCF7_ContactForm::save()); only a writer registered for the type writes it.',
			'plugin' => array( array( 'includes/sync/class-sync-kinds.php', 77, "'post_type:wpcf7_contact_form'" ) ),
			'plan' => 'Formulare von Contact Form 7 (Steuerung, 29.12.2026)',
		),
		'post_type:wpforms'              => array(
			'why'  => 'A form of WPForms Lite 2.0.6 is a post of its type with its contents as JSON in post_content (includes/class-form.php, WPForms_Form_Handler::update()); only a writer registered for the type writes it.',
			'plugin' => array( array( 'includes/sync/class-sync-kinds.php', 78, "'post_type:wpforms'" ) ),
			'plan' => 'Formulare von WPForms Lite (Steuerung, 29.12.2026)',
		),
		'post_type:popup'                => array(
			'why'  => 'A popup of Popup Maker 1.25.1 is a post of its type with its settings in fields (classes/Model/Popup.php); it is read as one only where a writer registered for the type is.',
			'plugin' => array( array( 'includes/sync/class-sync-kinds.php', 80, "'post_type:popup'" ) ),
			'plan' => 'Popups von Popup Maker (Steuerung, 01.01.2027)',
		),
		'post_type:popup_theme'          => array(
			'why'  => 'A theme of popups of Popup Maker 1.25.1 is a post of its type with its settings in one field (classes/Model/Theme.php); it is read as one only where a writer registered for the type is.',
			'plugin' => array( array( 'includes/sync/class-sync-kinds.php', 81, "'post_type:popup_theme'" ) ),
			'plan' => 'Popups von Popup Maker (Steuerung, 01.01.2027)',
		),
		'post_type:wp_font_family'       => array(
			'why'  => 'A font family (A20) comes with files under uploads/fonts that are no attachments: with the files of Z8b.',
			'core' => array( array( 'wp-includes/post.php', 597, "'wp_font_family'," ), array( 'wp-includes/fonts.php', 179, "'/fonts'", '_wp_filter_font_directory 1/4' ) ),
			'plan' => 'Erhebung 1.1 (A20, Z8b)',
		),
		'post_type:wp_font_face'         => array(
			'why'  => 'A font face (A20) names a file under uploads/fonts: with the files of Z8b.',
			'core' => array( array( 'wp-includes/post.php', 629, "'wp_font_face'," ), array( 'wp-includes/fonts.php', 179, "'/fonts'", '_wp_filter_font_directory 1/4' ) ),
			'plan' => 'Erhebung 1.1 (A20, Z8b)',
		),
		'post_type:*'                    => array(
			'why'  => 'A post type a plugin or theme registers is not classified in Z8; unknown types stay locked until they are (Z8d).',
			'plan' => 'Umfang in Z8: A1 Kern-Typen; Erhebung 3 (A1, Klassifikation Z8d)',
		),
		'taxonomy:category'              => array(
			'why'  => 'Categories are terms of the core (A4).',
			'core' => array( array( 'wp-includes/taxonomy.php', 64, "'category',", 'create_initial_taxonomies 2/2' ) ),
			'plan' => 'Entscheid 25 (term: A4)',
		),
		'taxonomy:post_tag'              => array(
			'why'  => 'Tags are terms of the core (A4).',
			'core' => array( array( 'wp-includes/taxonomy.php', 87, "'post_tag',", 'create_initial_taxonomies' ) ),
			'plan' => 'Entscheid 25 (term: A4)',
		),
		'taxonomy:wp_pattern_category'   => array(
			'why'  => 'Pattern categories are ordinary terms a person makes on the pattern screen (A10 with A4).',
			'core' => array( array( 'wp-includes/taxonomy.php', 227, "'wp_pattern_category'," ) ),
			'plan' => 'Erhebung 1.1 (A4, Z8)',
		),
		'taxonomy:nav_menu'              => array(
			'why'  => 'A menu is a term of nav_menu; it belongs to the menu kind with its items and positions, not to the term kind.',
			'core' => array( array( 'wp-includes/taxonomy.php', 110, "'nav_menu'," ) ),
			'plan' => 'Entscheid 25 (menu: nav_menu-Term)',
		),
		'taxonomy:link_category'         => array(
			'why'  => 'The categories of the link manager belong to its own table links, for which Z8 has no engine.',
			'core' => array( array( 'wp-includes/taxonomy.php', 137, "'link_category'," ), array( 'wp-admin/includes/schema.php', 124, 'CREATE TABLE $wpdb->links (' ) ),
			'plan' => 'Erhebung 1.1 (gesperrt, sichtbar); Etappe Z8d mit den Tabellen ohne Engine (wie A16)',
		),
		'taxonomy:post_format'           => array(
			'why'  => 'The post formats are a fixed list of WordPress without a screen (show_ui false): the format is a field of the post.',
			'core' => array( array( 'wp-includes/taxonomy.php', 171, "'post_format'," ), array( 'wp-includes/taxonomy.php', 182, "'show_ui'           => false,", 'create_initial_taxonomies 1/3' ) ),
			'plan' => 'Erhebung 1.1 (Teil der Identität des Objekts)',
		),
		'taxonomy:wp_theme'              => array(
			'why'  => 'The theme term ties templates, template parts and global styles to their theme: part of their identity.',
			'core' => array( array( 'wp-includes/taxonomy.php', 189, "'wp_theme'," ), array( 'wp-includes/taxonomy.php', 190, "array( 'wp_template', 'wp_template_part', 'wp_global_styles' )," ) ),
			'plan' => 'Erhebung 1.1 (Teil der Identität des Objekts)',
		),
		'taxonomy:wp_template_part_area' => array(
			'why'  => 'The area of a template part is one of a fixed set: part of the template part.',
			'core' => array( array( 'wp-includes/taxonomy.php', 208, "'wp_template_part_area'," ), array( 'wp-includes/taxonomy.php', 209, "array( 'wp_template_part' )," ) ),
			'plan' => 'Erhebung 1.1 (Teil der Identität des Objekts)',
		),
		'taxonomy:*'                     => array(
			'why'  => 'A taxonomy of a plugin or theme belongs to a type Z8 has not classified; locked until Z8d.',
			'plan' => 'Erhebung 3 (Klassifikation Z8d)',
		),
		'option:sidebars_widgets'        => array(
			'why'  => 'The assignment of widgets to areas is one row of all areas: the widget_area kind writes its field of each area.',
			'core' => array( array( 'wp-includes/widgets.php', 1104, "update_option( 'sidebars_widgets', \$sidebars_widgets );", 'wp_set_sidebars_widgets' ) ),
			'plan' => 'Entscheid 24 und 25 (widget_area: A7)',
		),
		'option:widget_*'                => array(
			'why'  => 'The instances of a widget type live in the row widget_<id_base>, an instance per field: widget_area, through WP_Widget::update().',
			'core' => array( array( 'wp-includes/class-wp-widget.php', 172, "'widget_' . \$this->id_base;" ) ),
			'plan' => 'Entscheid 17, 24 und 25 (widget_area)',
		),
		'option:theme_mods_*'            => array(
			'why'  => 'The theme mods of a theme are one row; each key is its own object (theme_mod:…), and set_theme_mod() writes the whole row.',
			'core' => array( array( 'wp-includes/theme.php', 1028, 'get_option( "theme_mods_$theme_slug" )' ), array( 'wp-includes/theme.php', 1125, 'update_option( "theme_mods_$theme", $mods )', 'set_theme_mod' ) ),
			'plan' => 'Entscheid 24 (Feld je Objekt)',
		),
		'option:{prefix}user_roles'      => array(
			'why'  => 'The roles live in <prefix>user_roles; they follow with the rule for the registration as a class of the core (Z8d).',
			'core' => array( array( 'wp-includes/class-wp-roles.php', 342, "get_blog_prefix( \$this->site_id ) . 'user_roles';" ) ),
			'plugin' => array( array( 'includes/class-option-guard.php', 505, "'user_roles'    => 'roles'," ) ),
			'plan' => 'Entscheid 29',
		),
		'option:users_can_register'      => array(
			'why'  => 'One half of the registration pair, which this plugin refuses on its own and which follows with the rule of Z8d.',
			'core' => array( array( 'wp-admin/includes/schema.php', 416, "'users_can_register'" ) ),
			'plugin' => array( array( 'includes/class-option-guard.php', 355, "'users_can_register'           => 'registration'," ) ),
			'plan' => 'Entscheid 29; Offen bei Thomas 1',
		),
		'option:default_role'            => array(
			'why'  => 'The other half of the registration pair.',
			'core' => array( array( 'wp-admin/includes/schema.php', 466, "'default_role'" ) ),
			'plugin' => array( array( 'includes/class-option-guard.php', 354, "'default_role'                 => 'registration'," ) ),
			'plan' => 'Entscheid 29; Offen bei Thomas 1',
		),
		'option:active_plugins'          => array(
			'why'  => 'Which plugins run is code (A11): with the phase of the code in Z8b.',
			'core' => array( array( 'wp-admin/includes/schema.php', 448, "'active_plugins'" ) ),
			'plan' => 'Was nicht Z8 ist: Z8b Aktivierungszustand',
		),
		'option:template'                => array(
			'why'  => 'The parent theme: a theme switch is a phase of the code (Z8b).',
			'core' => array( array( 'wp-admin/includes/schema.php', 457, "'template'", 'populate_options' ) ),
			'plan' => 'Was nicht Z8 ist: Z8b Theme-Wechsel',
		),
		'option:stylesheet'              => array(
			'why'  => 'The active theme: a theme switch is a phase of the code (Z8b).',
			'core' => array( array( 'wp-admin/includes/schema.php', 458, "'stylesheet'", 'populate_options' ) ),
			'plan' => 'Was nicht Z8 ist: Z8b Theme-Wechsel',
		),
		'option:nav_menu_options'        => array(
			'why'  => 'auto_add of every menu in one row: the core reads it whenever a top-level page is published, and Z8 only reads it for its lock (decision 21).',
			'core' => array( array( 'wp-includes/nav-menu.php', 1144, "get_option( 'nav_menu_options' )" ) ),
			'plan' => 'Entscheid 21 (Menü-Automatik); Feld des Menüs nicht in der Art-Tabelle, darum Z8d',
		),
		'option:*'                       => array(
			'why'  => 'Any other option goes to the option kind, which takes over core options with a schema only (the rest: option:unclassified).',
			'core' => array( array( 'wp-admin/includes/schema.php', 362, 'function populate_options(' ) ),
			'plan' => 'Entscheid 27',
		),
		'plugin_settings:*'              => array(
			'why'  => 'The fields a table names of the rows of Yoast SEO and Rank Math: one object per plugin that goes and one that stays; the rows themselves stay with the option kind.',
			'plugin' => array( array( 'includes/sync/class-sync-plugin-settings.php', 54, 'const PLUGINS = array(' ) ),
			'plan' => 'auftrag-bau-seo-einstellungen.md, «Der Weg»',
		),
		'translations:*'                 => array(
			'why'  => 'The texts of one language a person translated by hand with TranslatePress, in 16 bundles by the key of their originals; the kind reads five columns of that table and no other row of the plugin.',
			'plugin' => array( array( 'includes/sync/class-sync-translations.php', 49, 'const BUNDLES = array(' ) ),
			'plan' => 'auftrag-bau-l7-2.md, Regeln 1 bis 4',
		),
		'theme_mod:nav_menu_locations'   => array(
			'why'  => 'The menu positions are a field of the theme mods that the menu screen writes: they go with the menu kind.',
			'core' => array( array( 'wp-admin/nav-menus.php', 68, "set_theme_mod( 'nav_menu_locations'", '1/6' ), array( 'wp-includes/nav-menu.php', 163, "get_theme_mod( 'nav_menu_locations' )" ) ),
			'plan' => 'Entscheid 17, 24 und 25 (Positionen als Feld der Menü-Art)',
		),
		'theme_mod:custom_css_post_id'   => array(
			'why'  => 'The pointer to the CSS post of the stylesheet; only the custom_css kind reads it, and nothing in Z8 sets it.',
			'core' => array( array( 'wp-includes/theme.php', 2154, "set_theme_mod( 'custom_css_post_id', \$r );" ) ),
			'plan' => 'Entscheid 25 (custom_css: nur vorhandenes ändern)',
		),
		'theme_mod:custom_logo'          => array(
			'why'  => 'WordPress shows the logo of the option site_logo wherever that row is there, so the logo is one setting of the site, that option.',
			'core' => array( array( 'wp-includes/blocks/site-logo.php', 130, 'function _override_custom_logo_theme_mod(' ), array( 'wp-includes/blocks/site-logo.php', 149, "update_option( 'site_logo', \$value );" ) ),
			'plan' => 'Bauplan Klick-Logo vom 29.12.2026, Abschnitt 4 und E1',
		),
		'theme_mod:*'                    => array(
			'why'  => 'set_theme_mod() writes through one filter and update_option(), without the sanitizers and capabilities of the Customizer settings: locked until those (Z8d).',
			'core' => array( array( 'wp-includes/theme.php', 1105, 'function set_theme_mod(' ) ),
			'plan' => 'Entscheid 25 (theme_mods); Befund R3-5',
		),
		'files:attachment'               => array(
			'why'  => 'The files of an attachment are exactly those wp_delete_attachment_files() knows: the attachment kind.',
			'core' => array( array( 'wp-includes/post.php', 6926, 'function wp_delete_attachment_files(' ) ),
			'plan' => 'Entscheid 26',
		),
		'files:*'                        => array(
			'why'  => 'Other files (code, languages, fonts, files under uploads without an attachment) are counted, their contents not compared: Z8b.',
			'plan' => 'Entscheid 14 (gezählt, Inhalte nicht verglichen, Z8b)',
		),
		'part:plugin:files' => array(
			'why'  => 'The files of a plugin are written by the swap of the code of the site (branch 5), which alone moves their base on.',
			'plugin' => array( array( 'includes/sync/class-sync-pairs.php', 495, "'plugin'       => array( 'files', 'activation' )," ) ),
			'plan' => 'Z8b Arbeitsplan Fassung 4h: E2, E18, 3.1 Z35 und Z38',
		),
		'part:plugin:activation' => array(
			'why'  => 'Which main files of a plugin run is written by the activation (branch 6), which alone moves its base on.',
			'plugin' => array( array( 'includes/sync/class-sync-pairs.php', 495, "'plugin'       => array( 'files', 'activation' )," ) ),
			'plan' => 'Z8b Arbeitsplan Fassung 4h: E2, E18, 3.1 Z35 und Z38',
		),
		'part:theme:files' => array(
			'why'  => 'The files of a theme are written by the swap of the code of the site (branch 5).',
			'plugin' => array( array( 'includes/sync/class-sync-pairs.php', 496, "'theme'        => array( 'files' )," ) ),
			'plan' => 'Z8b Arbeitsplan Fassung 4h: E2, E18, 3.1 Z35 und Z38',
		),
		'part:theme_choice:activation' => array(
			'why'  => 'Which theme runs is written by the switch of the theme (branch 6).',
			'plugin' => array( array( 'includes/sync/class-sync-pairs.php', 501, "'theme_choice' => array( 'activation' )," ) ),
			'plan' => 'Z8b Arbeitsplan Fassung 4h: E2, E18, 3.1 Z35 und Z38',
		),
		'part:mu_plugin:files' => array(
			'why'  => 'Must-use files are taken over with the files of the site (branch 7, L1): the kind file, beside code, writes them and alone moves their base on.',
			'plugin' => array( array( 'includes/sync/class-sync-pairs.php', 497, "'mu_plugin'    => array( 'files' )," ) ),
			'plan' => 'Z8b Arbeitsplan Fassung 4h: E2, E18, 3.1 Z35 und Z38',
		),
		'part:language:files' => array(
			'why'  => 'Language files are taken over with the files of the site (branch 7, L1): the kind file writes them.',
			'plugin' => array( array( 'includes/sync/class-sync-pairs.php', 498, "'language'     => array( 'files' )," ) ),
			'plan' => 'Z8b Arbeitsplan Fassung 4h: E2, E18, 3.1 Z35 und Z38',
		),
		'part:font:files' => array(
			'why'  => 'Font files come with the fonts of the font library (branch 8).',
			'plugin' => array( array( 'includes/sync/class-sync-pairs.php', 499, "'font'         => array( 'files' )," ) ),
			'plan' => 'Z8b Arbeitsplan Fassung 4h: E2, E18, 3.1 Z35 und Z38',
		),
		'part:upload:files' => array(
			'why'  => 'Files of the uploads outside the attachments are taken over with the files of the site (branch 7, L1): the kind file writes them.',
			'plugin' => array( array( 'includes/sync/class-sync-pairs.php', 500, "'upload'       => array( 'files' )," ) ),
			'plan' => 'Z8b Arbeitsplan Fassung 4h: E2, E18, 3.1 Z35 und Z38',
		),
		'part:*' => array(
			'why'  => 'A part the table does not name has no kind: fail closed.',
			'plan' => 'Z8b Arbeitsplan Fassung 4h: E2, E18, 3.1 Z35 und Z38',
		),
		'core:*' => array(
			'why'  => 'WordPress itself is never taken over (A17); its files are compared with the checksums of api.wordpress.org, so no kind may claim the core.',
			'plugin' => array( array( 'includes/sync/class-sync-core-compare.php', 81, "const API = 'https://api.wordpress.org/core/checksums/1.0/';" ) ),
			'plan' => 'Z8b Arbeitsplan Fassung 4h: E2, E18, 3.1 Z35 und Z38',
		),
	),

	/* ------------------------------------------------------------ locks */

	'locks'      => array(
		'*:delete'                     => array(
			'why'  => 'No object is deleted in Z8 and no status replaces a deletion: wp_delete_post() moves attachments and deletes comments of any post, menu items included.',
			'core' => array( array( 'wp-includes/post.php', 3923, "\$wpdb->update( \$wpdb->posts, \$parent_data, \$parent_where + array( 'post_type' => 'attachment' ) );" ) ),
			'plan' => 'Einleitung; Entscheid 21 und 22',
		),
		'*:restore_deleted'            => array(
			'why'  => 'A pair whose object was deleted on one site and is there or changed on the other (a row of the table of the report, or a pair taken over as deleted) is brought back only with the deletions and their way back; the report names it, Z8 writes nothing for it.',
			'plan' => 'Konzept Abschnitt 4 (Vorrang 2, Zeile «live gelöscht, Staging geändert»); Entscheid 22',
		),
		'menu:remove_item'             => array(
			'why'  => 'Removing a menu item runs wp_delete_post() and _wp_delete_post_menu_item(), which deletes items of other menus that point to it.',
			'core' => array( array( 'wp-includes/nav-menu.php', 1097, 'function _wp_delete_post_menu_item(' ) ),
			'plan' => 'Entscheid 21; Befund R6-1',
		),
		'widget_area:remove_instance'  => array(
			'why'  => 'A widget area with an instance removed on staging is locked as a whole: a part of it written would not be the staging state.',
			'plan' => 'Entscheid 21 und 25',
		),
		'custom_css:create'            => array(
			'why'  => 'wp_update_custom_css_post() sets custom_css_post_id when it creates the post, and the core reads a referenced post even in the trash.',
			'core' => array( array( 'wp-includes/theme.php', 2154, "set_theme_mod( 'custom_css_post_id', \$r );" ) ),
			'plan' => 'Entscheid 25; Befund R4-2',
		),
		'term:create_with_meta'        => array(
			'why'  => 'The meta right of a new term needs the term, and a term made in a run stays.',
			'plan' => 'Entscheid 28; Befund R5-4',
		),
		'post:create_with_object_meta' => array(
			'why'  => 'A meta key whose right only the object answers cannot be checked before the post exists.',
			'plan' => 'Entscheid 28; Befund R6-5',
		),
		'*:meta_without_rule'          => array(
			'why'  => 'A meta key that differs between the sides and that no rule of this site refuses still does not go: a right of its plugin the account lacks (Rank Math), or a field or block of ACF the takeover does not bring.',
			'plan' => 'Entscheid 28',
		),
		'*:language'                   => array(
			'why'  => 'A language plugin gives whatever is made on this site the main language, or the one of the admin bar; the takeover sets no language yet, so a new object in another one would be public in the wrong language.',
			'plan' => 'Auftrag bau-l7-1 (1a), Regel 2',
		),
		'*:language_apart'             => array(
			'why'  => 'The pair names one object whose language a person changed on one site only: its contents would be written over those of the other language.',
			'plan' => 'Auftrag bau-l7-1 (1a), Regel 7',
		),
		'*:meta_refused'               => array(
			'why'  => 'A rule of this site, a filter or an explicit no refuses the meta key to the account (AB_MCP_Meta_Right::NO), and it differs between the sides; the person can change it on this site only.',
			'plan' => 'Entscheid 28; Auftrag klick-felder-ohne-regel, Teil 2',
		),
		'post:builder'                 => array(
			'why'  => 'Documents of page builders other than the six block libraries follow with Z8c.',
			'plan' => 'Entscheid 31',
		),
		'post:builder_unknown'         => array(
			'why'  => 'A reader for a builder without a signature recognises its pages only with its own code, which reads stored values unchecked: every post waits while one is registered.',
			'plan' => 'Entscheid 31; Entscheid 11',
		),
		'post:builder_right'            => array(
			'why'  => 'The fields of Elementor hold markup, so writing them takes an account that may store unfiltered HTML; a page is left before the click instead of stopping it.',
			'plan' => 'Auftrag klick-elementor-klein, Teil 4b',
		),
		'post:builder_inactive'         => array(
			'why'  => 'Where Elementor does not run on the live site, a visitor would see the bare text of the page.',
			'plan' => 'Auftrag klick-elementor-klein, Teil 4b',
		),
		'post:builder_site'             => array(
			'why'  => 'Another version of Elementor may draw the same tree otherwise, and one that does not run draws nothing.',
			'plan' => 'Auftrag klick-elementor-klein, Teil 4b',
		),
		'post:builder_missing'          => array(
			'why'  => 'Elementor leaves out an element it does not have; an older version here is brought up to that of the copy.',
			'plan' => 'Auftrag klick-elementor-klein, Teil 4b',
		),
		'post:builder_off'              => array(
			'why'  => 'An element switched off in Elementor is not drawn on the live site; the person can switch it on there.',
			'plan' => 'Auftrag klick-elementor-klein, Teil 4b',
		),
		'post:builder_design'           => array(
			'why'  => 'The colours, fonts and distances of a page come from the site kit, which the click does not bring, and an element switched off on the copy would show on the live site.',
			'plan' => 'Auftrag klick-elementor-klein, Teil 4b',
		),
		'post:builder_text'             => array(
			'why'  => 'The text of the page in post_content is made here from its tree before anything is written; without it the page stays as it is.',
			'plan' => 'Auftrag klick-elementor-klein, Teil 4b',
		),
		'attachment:replace_file'      => array(
			'why'  => 'No file is overwritten but by the replacer of media files (a plain file the list of the attachment here names, which the confirmed plan names in replaces, its old version backed up first; Z8b branch 9); any other file at the path locks the attachment.',
			'plan' => 'Entscheid 26; Z8b E15, Z33',
		),
		'attachment:shared_path'       => array(
			'why'  => 'A path another attachment of the live site uses is shared (the core keeps a thumb two attachments name).',
			'core' => array( array( 'wp-includes/post.php', 6933, "Don't delete the thumb if another attachment uses it." ) ),
			'plan' => 'Entscheid 26; Befund R3-4',
		),
		'attachment:file_type'         => array(
			'why'  => 'The type of a file follows its content and the account, as the upload of the core checks it.',
			'core' => array( array( 'wp-admin/includes/file.php', 961, 'wp_check_filetype_and_ext( $file[\'tmp_name\'], $file[\'name\'], $mimes )' ), array( 'wp-includes/functions.php', 3693, 'function get_allowed_mime_types( $user = null ) {' ) ),
			'plan' => 'Entscheid 26 (Typ nach dem Inhalt, erlaubt für das ausführende Konto)',
		),
		'attachment:file_too_large'    => array(
			'why'  => 'A package carries at most 64 MiB in Free (contract B); the files of one attachment go in one package of media. Larger than one package carries: a person uploads the file by hand (Z8, as the other locks a person resolves; no later stage of the plan lifts it).',
			'plan' => 'Entscheid 8; Vertrag B (Paket ≤ 64 MiB in Free); Codex-Runde 1 von Zweig 10, C',
		),
		'option:unclassified'          => array(
			'why'  => 'An option of a plugin or theme, or of the core without a schema: «Option eines Plugins, nicht eingeordnet (Z8d)».',
			'plan' => 'Entscheid 27',
		),
		'*:mutual_references'          => array(
			'why'  => 'Objects that need each other cannot be made visible together; measured in Z11c, then an item of its own.',
			'plan' => 'Entscheid 14 und 16; Folgen für spätere Etappen',
		),
		'*:php_object'                 => array(
			'why'  => 'A value with an object, a reference or a record is read only with its class; the walk of the replace engine refuses it before unserialize().',
			'plugin' => array( array( 'includes/class-replace-engine.php', 532, 'public function carries_record( $text ) {' ) ),
			'plan' => 'Entscheid 11 (unvollständige Klasse sperrt)',
		),
		'*:unreadable_value'           => array(
			'why'  => 'A value that does not unpack is read by WordPress as false; one that nests deeper than MAX_DEPTH is not read to the end.',
			'plan' => 'Entscheid 11',
		),
		'*:possible_reference'         => array(
			'why'  => 'A whole number without a schema that equals the staging id of an object in the scope with another live id may be a reference no rule rewrites.',
			'plan' => 'Entscheid 12 (möglicher Verweis)',
		),
		'*:reference_spelling'         => array(
			'why'  => 'Where the stored text is not the spelling of the value WordPress reads (shortcode_parse_atts() takes backslash escapes, wp_filter_content_tags() the first wp-image-<id> of a tag), a rewrite of the stored digits would not be what WordPress reads: locked, not rewritten.',
			'core' => array( array( 'wp-includes/media.php', 2009, "preg_match( '/wp-image-([0-9]+)/i', \$tag, \$class_id )" ) ),
			'plan' => 'Entscheid 12 (Verweise nur mit bekanntem Schema)',
		),
		'*:credential_field'           => array(
			'why'  => 'A field with the name of a credential inside a unit makes it mixed: locked until a field rule.',
			'plan' => 'Entscheid 9',
		),
		'post:password_protected'      => array(
			'why'  => 'The password of a protected post is a credential: the post locks, taken over by hand (Codex, round 16).',
			'plan' => 'Entscheid 9',
		),
		'*:html_outside_kses'          => array(
			'why'  => 'HTML outside the list of kses (srcdoc, embed, base, a link or an image in an SVG …) holds what no reader of the core reads here: locked, taken over by hand (Codex, round 15).',
			'plan' => 'Entscheid 9, Entscheid 12',
		),
		'*:script'                     => array(
			'why'  => 'JavaScript in content has no parser in the core: ids, addresses and credentials in it are not read, so the unit is taken over by hand (Codex, round 13).',
			'plan' => 'Entscheid 9, Entscheid 12',
		),
		'*:unread_reference'           => array(
			'why'  => 'The net over the raw value (AB_MCP_Sync_Net) counts in every layer of text (decoded, data:, base64) the addresses of the sites with an id; where the readers of the core read fewer, an address would go to the live site unchanged and name another object there (Codex, rounds 18 to 20: CSS variables, data: images, the JSON of a plugin in data-*, a key twice in JSON).',
			'plan' => 'Entscheid 12 (Verweise nur mit bekanntem Schema); Thomas 04.11.2026: ein Zähl-Netz über den Rohwert statt je Format eine Regel',
		),
		'*:unread_credential'          => array(
			'why'  => 'The net over the raw value counts in every layer of text the names of credentials with a value beside them; a name the credential check did not name would reach the canonical form unlocked (Codex, rounds 19 and 20: an SVG image with JSON or a script, a dropped value of JSON).',
			'plan' => 'Entscheid 9; Thomas 04.11.2026: ein Zähl-Netz über den Rohwert statt je Format eine Regel',
		),
		'attachment:missing_file'      => array(
			'why'  => 'A listed file that is missing cannot be packed or compared.',
			'plan' => 'Entscheid 26 (gelistete, aber fehlende Datei sperrt)',
		),
		'attachment:uploads_by_code'   => array(
			'why'  => 'The uploads folder is worked out from the stored rows as _wp_upload_dir() does it; where a filter or a network decides it, only code knows, and the files lock.',
			'core' => array( array( 'wp-includes/functions.php', 2429, "\$uploads = apply_filters( 'upload_dir', \$cache[ \$key ] );" ) ),
			'plan' => 'Entscheid 26; Entscheid 11',
		),
		'attachment:unsafe_path'       => array(
			'why'  => 'Only relative paths under the uploads, without links on the way, to regular files.',
			'plan' => 'Entscheid 26 (Pfade)',
		),
		'attachment:guarded_folder'    => array(
			'why'  => 'The files of an attachment are never laid in a folder a file of the server guards on the staging site and not here: they would lie open.',
			'plan' => 'Z8b Grenze 12, Medienweg (Steuerung 14.12. 10:03)',
		),
		'option:off_schema'            => array(
			'why'  => 'A core option whose value breaks its rule (sanitize_option() writes another) is not written as it is.',
			'core' => array( array( 'wp-includes/formatting.php', 4923, 'function sanitize_option( $option, $value ) {' ) ),
			'plan' => 'Entscheid 27 (Typ und Regel je Name)',
		),
		'post:other_kind'              => array(
			'why'  => 'An attachment, a menu item and the additional CSS are rows of wp_posts of other kinds (AB_MCP_Sync_Kinds::OWNERSHIP); their engines (branches 10 and 11) write them with their files and fields, the engine of the kind post never does (fail closed where a plan names one with the kind post).',
			'plan' => 'Entscheid 25 (Zuständigkeit je Objekttyp); Zweigtabelle Zeilen 10 und 11',
		),
		'post:in_trash'                => array(
			'why'  => 'A post in the trash is a deletion on its site (wp_trash_post(), _wp_trash_meta_*, the __trashed slug); writing the status would delete here, and the deletions follow with their way back in Z8d, as *:delete says. The report shows the object as deleted.',
			'core' => array( array( 'wp-includes/post.php', 4084, 'function wp_trash_post( $post_id = 0 ) {' ) ),
			'plan' => 'Entscheid 22 (Löschungen)',
		),
		'post:auto_draft'              => array(
			'why'  => 'An auto-draft is the empty post WordPress makes when the editor opens, removed by wp_delete_auto_drafts() after seven days: no content of a person, never compared by the report and never taken over by any stage.',
			'core' => array( array( 'wp-includes/post.php', 8381, 'function wp_delete_auto_drafts() {' ) ),
			'plan' => 'Entscheid 22; Bericht: auto-draft not_compared',
		),
		'post:status_rule'             => array(
			'why'  => 'The engine writes the statuses of the core a post or page can be saved in (publish, future, draft, pending, private); a status a plugin registers (register_post_status()) has meaning only for its plugin and waits for its classification, as a taxonomy of a plugin does.',
			'plan' => 'Entscheid 25; Entscheid 21 (Kern-Folgen)',
		),
		'post:content_missing'         => array(
			'why'  => 'A line of a package without the rows of its object (a row could not be read on the staging site) cannot say what to write; nothing of it is written, fail closed, until a package carries the object whole.',
			'plan' => 'Entscheid 17 (Grenze, Sollwert aus dem Paket)',
		),
		'post:lock_unread'             => array(
			'why'  => 'A lock of the canonical form this version does not read may stand for anything the other version holds back; fail closed until both sites run the same version.',
			'plan' => 'Entscheid 31; Lehre aus Zweig 8 (records()/decode(): was nicht gelesen wird, sperrt)',
		),
		'post:type_unregistered'       => array(
			'why'  => 'wp_insert_post() of a type not registered here stores a post no screen of this site shows and no capability guards (get_post_type_object() is null); the rights cannot be asked, so nothing is written.',
			'plan' => 'Entscheid 28 (Rechte über map_meta_cap)',
		),
		'post:meta_rule'               => array(
			'why'  => 'The metadata API stores maybe_serialize() of what it is handed: a serialized scalar would be serialized twice, a serialized value whose bytes serialize() does not give back would read other than its target. Every other key goes by its field rule (decision 28).',
			'core' => array( array( 'wp-includes/meta.php', 223, '$meta_value   = sanitize_meta( $meta_key, $meta_value, $meta_type, $meta_subtype );' ) ),
			'plan' => 'Entscheid 28; Entscheid 17 (Sanitizer vorab)',
		),
		'post:taxonomy_rule'           => array(
			'why'  => 'Terms of a taxonomy of a plugin or theme wait for the classification of the taxonomy (Z8d); the engine of the kind post sets category, post_tag, post_format, wp_pattern_category, wp_theme and wp_template_part_area. The theme and the area are read by the name of their term (_build_block_template_object_from_post_object()), written by the slug: a term whose name is not its slug waits for its field rule (branch 9b).',
			'core' => array( array( 'wp-includes/block-template-utils.php', 857, "if ( empty( \$terms['wp_theme'] ) ) {" ) ),
			'plan' => 'Zweigtabelle Zeilen 540 und 541; Entscheid 25',
		),
		'post:thumbnail'               => array(
			'why'  => 'set_post_thumbnail() keeps the id only for an attachment wp_get_attachment_image() shows and removes the featured image otherwise, so the written post would not be the target.',
			'core' => array( array( 'wp-includes/post.php', 8349, "if ( wp_get_attachment_image( \$thumbnail_id, 'thumbnail' ) ) {" ) ),
			'plan' => 'Entscheid 28 (geschützte Schlüssel über ihre eigene API: _thumbnail_id über set_post_thumbnail())',
		),
		'post:meta_spelling'           => array(
			'why'  => 'postmeta compares meta_key with its collation (utf8mb4_unicode_ci and the like: Foo and foo are one key), and update_metadata() and delete_metadata() write with WHERE meta_key = …: a write of one key would change the other, which the journal, which tells keys byte for byte, could not account for (GitHub Codex round 6 on free#137). Locked before the first write; AB_MCP_Undo_Meta::rows() finds every spelling the database matches.',
			'plan' => 'Entscheid 17 (Journal je Teilmutation), Entscheid 28; GitHub-Codex 6 auf free#137',
		),
		'post:term_order'              => array(
			'why'  => 'A relationship with a term_order other than 0 (a plugin that sorts the terms) would lose its order on the way back: wp_set_object_terms() makes every relationship anew with the order 0, forward and back, and the way back compared the keys of the terms only (GitHub Codex round 5 on free#137). Locked before the first write until a field rule carries the order (Z8d; branch 9 keeps the lock, GRENZEN-INHALTE.md).',
			'plan' => 'Entscheid 23 (bytegenauer Rückweg); GitHub-Codex 5 auf free#137',
		),
		'post:slug_collision'          => array(
			'why'  => 'wp_insert_post() renames a slug another post of the type and parent has (wp_unique_post_slug()), so the written post would differ from the target.',
			'core' => array( array( 'wp-includes/post.php', 4906, '$post_name = wp_unique_post_slug( $post_name, $post_id, $post_status, $post_type, $post_parent );' ) ),
			'plan' => 'Entscheid 16 (Slug-Kollisionen); Zweigtabelle Zeile 540',
		),
		'post:sanitizer'               => array(
			'why'  => 'sanitize_post() with the context db runs kses for an account without unfiltered_html; a field it changes is refused ahead, not written and compared afterwards.',
			'core' => array( array( 'wp-includes/post.php', 4632, "\$postarr = sanitize_post( \$postarr, 'db' );" ) ),
			'plan' => 'Entscheid 17 (Sanitizer vorab)',
		),
		'post:menu_automatic'          => array(
			'why'  => '_wp_auto_add_pages_to_menu() adds every page without a parent to a menu with auto_add when it becomes publish; a scheduled page follows through wp_publish_post().',
			'core' => array( array( 'wp-includes/nav-menu.php', 1137, 'function _wp_auto_add_pages_to_menu( $new_status, $old_status, $post ) {' ) ),
			'plan' => 'Entscheid 21 (Seite der obersten Ebene)',
		),
		'post:home'                    => array(
			'why'  => 'WordPress shows «not found» to a visitor where page_on_front or page_for_posts names a page that is not published; the setting is written after the pages, so the page waits for it (AB_MCP_Sync_Out::places()).',
			'plan' => 'L1, Startseite beim Klick (Steuerung 25.12.2026, Option A)',
		),
		'post:author_unknown'          => array(
			'why'  => 'An author is named by login on both sides (decision 25); without an account of that login here the post has no author to write.',
			'plan' => 'Entscheid 25 (Autor über Login)',
		),
		'post:status_date'             => array(
			'why'  => 'wp_insert_post() stores publish for a future date that passed and future for a publish date ahead; the status is computed from the very data handed over and refused where it differs.',
			'core' => array( array( 'wp-includes/post.php', 4800, "if ( 'publish' === \$post_status ) {" ) ),
			'plan' => 'Entscheid 17 (Status, den WordPress anders speichert)',
		),
		'post:reference_unmapped'      => array(
			'why'  => 'A reference is rewritten only by the map of the pairs (decision 12); one without a counterpart would name another object here. A template part named by theme and slug (core/template-part) shows only under the active theme and where this site has it (branch 9b).',
			'core' => array( array( 'wp-includes/blocks/template-part.php', 27, "if ( isset( \$attributes['slug'] ) && get_stylesheet() === \$theme ) {" ) ),
			'plan' => 'Entscheid 12 und 16; Zweigtabelle Zeile 541',
		),
		'post:field_unmapped'          => array(
			'why'  => 'As post:reference_unmapped, at a meta field (the featured image as well): a key of its own, since the sentence for a person names the field.',
			'plan' => 'Entscheid 12 und 16; klick-rest-geht-live',
		),
		'post:theme_mismatch'          => array(
			'why'  => 'Templates, template parts and global styles are found by the name of the active theme only (the term of wp_theme), and a new template is made unique among the templates of the active theme; one of another theme would not show here, and no theme is rewritten into another (decision 25: identity type, theme and slug).',
			'core' => array( array( 'wp-includes/theme-templates.php', 63, '$theme = get_stylesheet();' ) ),
			'plan' => 'Entscheid 25 (Vorlagen und globale Stile über Typ, Theme, Slug); Zweigtabelle Zeile 541',
		),
		'post:navigation_fallback'     => array(
			'why'  => 'A navigation block without a menu of its own shows the most recently published navigation; a navigation that becomes or stops being that one changes pages the plan does not name where a template or a post shows such a block after the run, a consequence of the core outside the object (decision 21; Codex round 1 of branch 9b, B: only where it is seen).',
			'core' => array( array( 'wp-includes/class-wp-navigation-fallback.php', 110, 'private static function get_most_recently_published_navigation() {' ) ),
			'plan' => 'Entscheid 21 (Kern-Folgen: erlaubt nur, was vollständig bekannt ist); Zweigtabelle Zeile 541',
		),
		'post:css_markup'              => array(
			'why'  => 'The site editor refuses custom CSS of the global styles that could close its STYLE element; the engine writes through wp_update_post(), past that check, so it asks the same rule before anything is written (decision 17, Sanitizer vorab); global styles that do not decode as JSON cannot be asked and are refused as well (fail closed).',
			'core' => array( array( 'wp-includes/rest-api/endpoints/class-wp-rest-global-styles-controller.php', 683, 'protected function validate_custom_css( $css ) {' ) ),
			'plan' => 'Entscheid 17 (Sanitizer vorab); Zweigtabelle Zeile 541',
		),
		'post:page_template'           => array(
			'why'  => 'The template goes through page_template of wp_insert_post(), which checks it against the theme of this site and stores default for one the theme does not offer: the written post would not be the target (Codex round 1 of branch 8, B7).',
			'plan' => 'Entscheide 17 und 28 (Vorlage über page_template)',
		),
		'term:taxonomy_rule'           => array(
			'why'  => 'The engine of the kind term writes the taxonomies the table gives it (category, post_tag, wp_pattern_category), registered here, from a package with the content of the term; any other is no target (fail closed).',
			'plan' => 'Entscheid 25 (term, A4); Zweigtabelle Zeile 540',
		),
		'term:term_group'              => array(
			'why'  => 'The group of aliases is an id of the site of its own (wp_insert_term() makes it from MAX(term_group) + 1); no pair maps it, and wp_update_term() keeps the stored one.',
			'core' => array( array( 'wp-includes/taxonomy.php', 3325, "\$term_group = \$parsed_args['term_group'] ?? 0;" ) ),
			'plan' => 'Entscheid 25; Grenze C (GRENZEN-INHALTE.md)',
		),
		'term:parent'                  => array(
			'why'  => 'wp_update_term() runs wp_check_term_hierarchy_for_loops() on the parent, which gives the term the parent 0 or the members of another loop the parent 0: rows of other terms the step does not own.',
			'core' => array( array( 'wp-includes/taxonomy.php', 5109, 'function wp_check_term_hierarchy_for_loops( $parent_term, $term_id, $taxonomy ) {' ) ),
			'plan' => 'Entscheid 21 (Kern-Folgen); Entscheid 25 (Eltern zuerst)',
		),
		'term:slug_collision'          => array(
			'why'  => 'wp_update_term() refuses a slug another term of the taxonomy has (or renames it where the parent changes), and wp_insert_term() makes it unique (wp_unique_term_slug()): the written term would not be the target.',
			'core' => array( array( 'wp-includes/taxonomy.php', 3136, 'function wp_unique_term_slug( $slug, $term ) {' ) ),
			'plan' => 'Zweigtabelle Zeile 540 (Slug); Entscheid 17',
		),
		'term:sanitizer'               => array(
			'why'  => 'sanitize_term() with the context db runs the filters of term names and descriptions (sanitize_text_field(), kses for an account without unfiltered_html); a field it changes is refused ahead, as for posts.',
			'core' => array( array( 'wp-includes/taxonomy.php', 1734, "function sanitize_term( \$term, \$taxonomy, \$context = 'display' ) {" ) ),
			'plan' => 'Entscheid 17 (Sanitizer vorab: Terme durch sanitize_term())',
		),
		'term:reference_unmapped'      => array(
			'why'  => 'A parent or an address of the staging site without a pair here would be written as it is and name another object; a parent the same run creates first is pending (Eltern zuerst).',
			'plan' => 'Entscheid 16 (Graph-Reihenfolge); Entscheid 25',
		),
		'term:meta_rule'               => array(
			'why'  => 'As post:meta_rule, for the meta of a term: what the metadata API cannot store byte for byte is not written through it.',
			'plan' => 'Entscheid 28 (Term-Meta)',
		),
		'term:meta_spelling'           => array(
			'why'  => 'As post:meta_spelling, for termmeta: a write by the key would change the other spelling the collation compares alike.',
			'plan' => 'Entscheid 17 (Journal je Teilmutation), Entscheid 28',
		),
		// Branch 11: the engines of the structure of a site.
		'menu:location_unregistered'   => array(
			'why'  => 'Positions are written only where the active theme registers them, as the menu screen offers them (get_registered_nav_menus()); another position would be a value no theme reads.',
			'core' => array( array( 'wp-includes/nav-menu.php', 149, 'function get_registered_nav_menus() {' ) ),
			'plan' => 'Entscheid 17 (Menüpositionen: nur Positionen, die das Live-Theme registriert)',
		),
		'menu:position_exchange'       => array(
			'why'  => 'Each step of a run compares its object with the plan; the positions are fields of one row (decision 24) and a menu\'s form names them, so a menu that takes the position of another menu of the run changes that menu. One that gives it up goes first; where menus take each other\'s positions no order lets every step find the others as planned, and the run would leave a position empty.',
			'plan' => 'Entscheid 24 (Felder geteilter Zeilen), Codex-Runde 1 von Zweig 11, B2',
		),
		'menu:sanitizer'               => array(
			'why'  => 'wp_update_nav_menu_item() stores the fields of an item through sanitize_key(), sanitize_html_class() and sanitize_url(), blanks a title that is the title of the object and gives a blank item a description of one space; what it would store otherwise than the staging site is refused ahead.',
			'core' => array( array( 'wp-includes/nav-menu.php', 588, "update_post_meta( \$menu_item_db_id, '_menu_item_type', sanitize_key( \$args['menu-item-type'] ) );" ) ),
			'plan' => 'Entscheid 17 (Sanitizer vorab)',
		),
		'menu:item_shape'              => array(
			'why'  => 'The core writes an item with publish or draft, a position from 1 on, in one menu and one row of each of its meta fields (wp_update_nav_menu_item()); another shape is not written through that way.',
			'core' => array( array( 'wp-includes/nav-menu.php', 609, "\$post['post_status'] = ( 'draft' === \$args['menu-item-status'] ) ? 'draft' : 'publish';" ) ),
			'plan' => 'Entscheid 25 (menu: Ziele nach _menu_item_type)',
		),
		'menu:reference_unmapped'      => array(
			'why'  => 'A menu, a parent item, an object or an address of the staging site without a pair here would name another object; one the same run creates first is pending (Graph-Reihenfolge).',
			'plan' => 'Entscheid 12 und 16',
		),
		'widget_area:create'           => array(
			'why'  => 'An area is a key of sidebars_widgets the theme and the core make (retrieve_widgets()); a run does not make one, and nothing would take it back.',
			'core' => array( array( 'wp-includes/widgets.php', 1327, 'function retrieve_widgets( $theme_changed = false ) {' ) ),
			'plan' => 'Entscheid 23 (nichts wird entfernt), Entscheid 25',
		),
		'widget_area:widget_unregistered' => array(
			'why'  => 'Only a registered widget can check its settings with its update(); a row of another plugin under the name widget_<base> carries no _multiwidget, the mark WP_Widget::save_settings() writes.',
			'core' => array( array( 'wp-includes/class-wp-widget.php', 600, "\$settings['_multiwidget'] = 1;" ) ),
			'plan' => 'Entscheid 25 (nicht registrierter Widget-Typ gesperrt, wie der Schreiber)',
		),
		'widget_area:sanitizer'        => array(
			'why'  => 'The update() of a widget and widget_update_callback sanitize its settings as the widgets screen saves them (AB_MCP_Widget_Writer); what they would store otherwise than the staging site is refused ahead.',
			'core' => array( array( 'wp-includes/class-wp-widget.php', 476, "\$instance = apply_filters( 'widget_update_callback', \$instance, \$new_instance, \$old_instance, \$this );" ) ),
			'plan' => 'Entscheid 17 (Widgets durch AB_MCP_Widget_Writer ohne Schreiben)',
		),
		'widget_area:instance_unmapped' => array(
			'why'  => 'The instance of the staging site and that of this site are one only by the mapping of the pair; where the lists of the base do not say it, or the counterpart is placed elsewhere, writing would put a widget in two areas or the wrong settings into one.',
			'plan' => 'Entscheid 3 (base_extra: Zuordnung Staging-Instanz → Live-Nummer), Entscheid 23',
		),
		'widget_area:reference_unmapped' => array(
			'why'  => 'A reference in the settings of a widget without a pair here would name another object.',
			'plan' => 'Entscheid 12 (Kern-Widgets mit IDs), Entscheid 16',
		),
		'custom_css:theme_mismatch'    => array(
			'why'  => 'wp_get_custom_css_post() finds the CSS of the active stylesheet by custom_css_post_id only; CSS of another theme, or of another version, styles markup this site does not have.',
			'core' => array( array( 'wp-includes/theme.php', 2008, 'if ( get_stylesheet() === $stylesheet ) {' ) ),
			'plan' => 'Entscheid 25 (custom_css: Theme live in gleicher Version)',
		),
		'custom_css:markup'            => array(
			'why'  => 'The Customizer refuses CSS with a closing tag of STYLE or a part of one at its end (WP_Customize_Custom_CSS_Setting::validate()); the takeover keeps that rule, and the filters of a save ahead.',
			'core' => array( array( 'wp-includes/customize/class-wp-customize-custom-css-setting.php', 165, 'public function validate( $value ) {' ) ),
			'plan' => 'Entscheid 25 (Prüfung der Customizer-Einstellung, kein </style)',
		),
		'custom_css:field_rule'        => array(
			'why'  => 'The source of a preprocessor in post_content_filtered is in no canonical form and not checked for credentials, so it is neither packed nor written; the core gives Additional CSS the status publish only.',
			'plan' => 'Entscheid 9 (Zugangsdaten), Entscheid 25',
		),
		'custom_css:reference_unmapped' => array(
			'why'  => 'An address with an id in url() without a pair here would name another attachment.',
			'plan' => 'Entscheid 12 (Adressen), Entscheid 16',
		),
		'option:create'                => array(
			'why'  => 'populate_options() makes the core options as WordPress is installed and updated; a run only changes them, and nothing would take a new row back (no deletion in Z8).',
			'core' => array( array( 'wp-admin/includes/schema.php', 362, 'function populate_options( array $options = array() ) {' ) ),
			'plan' => 'Entscheid 25 (option: nur ändern), Entscheid 27',
		),
		'option:sanitizer'             => array(
			'why'  => 'update_option() stores what sanitize_option() makes of the value; what it would store otherwise than the staging site is refused ahead.',
			'core' => array( array( 'wp-includes/option.php', 886, 'sanitize_option( $option, $value );', 'update_option' ) ),
			'plan' => 'Entscheid 17 (Sanitizer vorab: sanitize_option())',
		),
		'option:reference_unmapped'    => array(
			'why'  => 'An option of the schema that names an object (ref, refs) or a text with an address with an id, without a pair here, would name another object.',
			'plan' => 'Entscheid 12 (Kern-Optionen), Entscheid 27',
		),
		'plugin_settings:stays' => array(
			'why'  => 'A copy is often hidden from search engines, and what hides it or changes its addresses must not reach the live site.',
			'plan' => 'auftrag-bau-seo-einstellungen.md, Stufe 1 und «Sätze»',
		),
		'plugin_settings:version' => array(
			'why'  => 'The values were checked by the version of the plugin that stored them; another version may read them otherwise.',
			'plan' => 'auftrag-bau-seo-einstellungen.md, Stufe 1 und «Sätze»',
		),
		'plugin_settings:off' => array(
			'why'  => 'A plugin that does not run neither shows its settings nor renews what it keeps of them.',
			'plan' => 'auftrag-bau-seo-einstellungen.md, Stufe 1 und «Sätze»',
		),
		'plugin_settings:create' => array(
			'why'  => 'A run changes the rows of a plugin and never makes one: the plugin makes them with its own defaults.',
			'plan' => 'auftrag-bau-seo-einstellungen.md, Stufe 1 und «Sätze»',
		),
		'plugin_settings:value' => array(
			'why'  => 'Only a plain value of the form the plugin stores here goes, none that belongs to one site.',
			'plan' => 'auftrag-bau-seo-einstellungen.md, Stufe 1 und «Sätze»',
		),
		'plugin_settings:reference_unmapped' => array(
			'why'  => 'The number of a logo names an image of its site, so its counterpart has to be here.',
			'plan' => 'auftrag-bau-seo-einstellungen.md, Stufe 1 und «Sätze»',
		),
		'plugin_settings:refresh' => array(
			'why'  => 'Yoast SEO keeps the titles of the home page in a table of its own: without renewing it, visitors read the old ones.',
			'plan' => 'auftrag-bau-seo-einstellungen.md, Stufe 1 und «Sätze»',
		),
		'theme_mod:unregistered'       => array(
			'why'  => 'A setting the theme of this site did not register for the request has no check of the Customizer, so nothing says that its value fits.',
			'plan' => 'auftrag-bau-l3-4.md, «Sätze» und «NACH DER MESSUNG» M2, M3',
		),
		'theme_mod:sanitizer'          => array(
			'why'  => 'The check of the setting gives another value than the staging site has, so what would be stored is not what the person sees there.',
			'plan' => 'auftrag-bau-l3-4.md, «Sätze» und «NACH DER MESSUNG» M2, M3',
		),
		'theme_mod:reference_unmapped' => array(
			'why'  => 'The number of an image, a page or a menu in a setting, or an address with one, names another object here without a pair.',
			'plan' => 'auftrag-bau-l3-4.md, «Sätze» und «NACH DER MESSUNG» M2, M3',
		),
		'theme_mod:removed_here'       => array(
			'why'  => 'A setting this site had when the copy was made and has no more was removed here: setting it again would undo that.',
			'plan' => 'auftrag-bau-l3-4.md, «Sätze» und «NACH DER MESSUNG» M2, M3',
		),
		'theme_mod:version'            => array(
			'why'  => 'A setting the theme does not offer is written unchecked, so only where the theme is the same in the same version on both sites.',
			'plan' => 'auftrag-bau-l3-4.md, «Sätze» und «NACH DER MESSUNG» M2, M3',
		),
		'theme_mod:unoffered'          => array(
			'why'  => 'A setting the theme does not offer is written unchecked, so only a plain value of a theme in the same version.',
			'plan' => 'auftrag-bau-l3-4.md, «Sätze» und «NACH DER MESSUNG» M2, M3',
		),
	),

	/* ------------------------------------------------------- exclusions */

	'exclusions' => array(
		'post_type:revision'                     => array(
			'why'  => 'Revisions (B7) are made by the core on every update of a post.',
			'core' => array( array( 'wp-includes/post.php', 129, "'revision'," ), array( 'wp-includes/default-filters.php', 446, "add_action( 'post_updated', 'wp_save_post_revision', 10, 1 );" ) ),
			'plan' => 'Entscheid 11 und 21',
		),
		'post_type:oembed_cache'                 => array(
			'why'  => 'The core keeps answers of oEmbed providers as posts of this type (B5).',
			'core' => array( array( 'wp-includes/post.php', 267, "'oembed_cache'," ), array( 'wp-includes/class-wp-embed.php', 328, "'post_type'   => 'oembed_cache'," ) ),
			'plugin' => array( array( 'includes/tools/class-tools-search-replace.php', 67, "'oembed_cache'" ) ),
			'plan' => 'Erhebung 1.1 (B5)',
		),
		'post_type:user_request'                 => array(
			'why'  => 'A request to export or erase personal data is a record of the live site (B).',
			'core' => array( array( 'wp-includes/post.php', 285, "'user_request'," ), array( 'wp-includes/user.php', 4848, "'post_type'     => 'user_request',", 'wp_create_user_request 2/2' ) ),
			'plan' => 'Erhebung 1.1 (B)',
		),
		'option:siteurl'                         => array(
			'why'  => 'The address of WordPress is the identity of each site (B6).',
			'core' => array( array( 'wp-admin/includes/schema.php', 412, "'siteurl'", 'populate_options' ) ),
			'plugin' => array( array( 'includes/class-option-guard.php', 360, "'siteurl'                      => 'address'," ) ),
			'plan' => 'Konzept 3 (Optionen, nie übernehmen)',
		),
		'option:home'                            => array(
			'why'  => 'The address of the site is the identity of each site (B6).',
			'core' => array( array( 'wp-admin/includes/schema.php', 413, "'home'", 'populate_options 1/3' ) ),
			'plugin' => array( array( 'includes/class-option-guard.php', 361, "'home'                         => 'address'," ) ),
			'plan' => 'Konzept 3',
		),
		'option:blog_public'                     => array(
			'why'  => 'The search engine visibility; the preview protection of a staging site sets it to 0 (B6).',
			'core' => array( array( 'wp-admin/includes/schema.php', 474, "'blog_public'" ) ),
			'plugin' => array( array( 'includes/class-preview-protection.php', 1062, "update_option( 'blog_public', \$value );" ) ),
			'plan' => 'Konzept 3',
		),
		'option:admin_email'                     => array(
			'why'  => 'The address the site mails its administrator: of each site (B6, the mail settings of a copy).',
			'core' => array( array( 'wp-admin/includes/schema.php', 417, "'admin_email'", 'populate_options' ) ),
			'plan' => 'Konzept 3',
		),
		'option:cron'                            => array(
			'why'  => 'The planned events of WP-Cron are instances of the running site (B5).',
			'core' => array( array( 'wp-includes/cron.php', 1304, "update_option( 'cron', \$cron, true );" ) ),
			'plugin' => array( array( 'includes/class-option-guard.php', 362, "'cron'                         => 'cron'," ) ),
			'plan' => 'Konzept 3 (Instanzen)',
		),
		'option:rewrite_rules'                   => array(
			'why'  => 'The rewrite rules are worked out by the core from the permalink settings (Phase 7 rebuilds them).',
			'core' => array( array( 'wp-includes/class-wp-rewrite.php', 1522, "update_option( 'rewrite_rules', \$this->rules );" ) ),
			'plan' => 'Konzept 3; Entscheid 33 (Rewrite bei A19)',
		),
		'option:recently_activated'              => array(
			'why'  => 'The plugins deactivated lately, for the plugin screen of this site.',
			'core' => array( array( 'wp-admin/plugins.php', 74, "update_option( 'recently_activated', \$recent, false );", '1/2' ) ),
			'plan' => 'Konzept 3',
		),
		'option:recently_edited'                 => array(
			'why'  => 'The files edited lately in the file editor of this site.',
			'core' => array( array( 'wp-admin/includes/misc.php', 355, "update_option( 'recently_edited', \$oldfiles );" ) ),
			'plan' => 'Konzept 3',
		),
		'option:uninstall_plugins'               => array(
			'why'  => 'The uninstall callbacks the plugins of this site registered.',
			'core' => array( array( 'wp-includes/plugin.php', 950, "update_option( 'uninstall_plugins', \$uninstallable_plugins );" ) ),
			'plan' => 'Konzept 3',
		),
		'option:db_version'                      => array(
			'why'  => 'The version of the database schema, written by the upgrade of the core.',
			'core' => array( array( 'wp-admin/includes/upgrade.php', 897, "update_option( 'db_version', \$wp_db_version );" ) ),
			'plan' => 'Konzept 3',
		),
		'option:initial_db_version'              => array(
			'why'  => 'The database version the site was installed with.',
			'core' => array( array( 'wp-admin/includes/schema.php', 570, "\$defaults['initial_db_version']" ) ),
			'plan' => 'Konzept 3',
		),
		'option:fresh_site'                      => array(
			'why'  => 'Whether the site is fresh from the installation; the core sets it to 0 at the first change.',
			'core' => array( array( 'wp-admin/includes/upgrade.php', 87, "update_option( 'fresh_site', 1, false );" ), array( 'wp-includes/functions.php', 4811, "update_option( 'fresh_site', '0', false );" ) ),
			'plan' => 'Konzept 3',
		),
		'option:upload_path'                     => array(
			'why'  => 'Where the uploads of each site lie on its disk (B6): another value on the live site moves where WordPress looks for its media.',
			'core' => array( array( 'wp-admin/includes/schema.php', 471, "'upload_path'" ), array( 'wp-includes/functions.php', 2469, "\$upload_path = trim( get_option( 'upload_path' ) );" ) ),
			'plan' => 'Konzept 3; Entscheid 27',
		),
		'option:upload_url_path'                 => array(
			'why'  => 'The address of the uploads of each site (B6).',
			'core' => array( array( 'wp-admin/includes/schema.php', 484, "'upload_url_path'" ), array( 'wp-includes/functions.php', 2480, "\$url = get_option( 'upload_url_path' );" ) ),
			'plan' => 'Konzept 3; Entscheid 27',
		),
		'option:finished_splitting_shared_terms' => array(
			'why'  => 'Whether the core has split its shared terms on this site, written by the core itself.',
			'core' => array( array( 'wp-admin/includes/schema.php', 528, "'finished_splitting_shared_terms'" ), array( 'wp-includes/taxonomy.php', 4422, "update_option( 'finished_splitting_shared_terms', true );", '_split_shared_term' ) ),
			'plan' => 'Entscheid 27',
		),
		'option:admin_email_lifespan'            => array(
			'why'  => 'When the core asks the administrator of this site again to confirm the address (B6).',
			'core' => array( array( 'wp-admin/includes/schema.php', 542, "'admin_email_lifespan'" ), array( 'wp-login.php', 623, "update_option( 'admin_email_lifespan', time() + \$remind_interval );" ) ),
			'plan' => 'Entscheid 27',
		),
		'option:auto_plugin_theme_update_emails' => array(
			'why'  => 'The mails about failed automatic updates this site sent, noted by the core.',
			'core' => array( array( 'wp-admin/includes/schema.php', 547, "'auto_plugin_theme_update_emails'", 'populate_options 1/2' ), array( 'wp-admin/includes/class-plugin-upgrader.php', 445, "update_option( 'auto_plugin_theme_update_emails', \$past_failure_emails );", 'bulk_upgrade' ) ),
			'plan' => 'Entscheid 27',
		),
		'option:wp_force_deactivated_plugins'    => array(
			'why'  => 'The plugins the core deactivated on this site during an update of the core.',
			'core' => array( array( 'wp-admin/includes/schema.php', 559, "'wp_force_deactivated_plugins'" ), array( 'wp-admin/includes/update-core.php', 2174, "update_option( 'wp_force_deactivated_plugins', \$deactivated_plugins, false );" ) ),
			'plan' => 'Entscheid 27',
		),
		'option:category_children'               => array(
			'why'  => 'The hierarchy of the categories as a cache of the core: _get_term_hierarchy() writes it when it is asked and finds none, clean_term_cache() deletes it as a category changes (also when a run writes one, branch 9); never content of the site.',
			'core' => array( array( 'wp-includes/taxonomy.php', 3990, 'update_option( "{$taxonomy}_children", $children );' ), array( 'wp-includes/taxonomy.php', 3782, 'delete_option( "{$taxonomy}_children" );' ) ),
			'plan' => 'Entscheid 21 (Caches erlaubt und aus dem Vergleich ausgenommen); Entscheid 11',
		),
		'option_prefix:_transient_'              => array(
			'why'  => 'Transients are caches (B5).',
			'core' => array( array( 'wp-includes/option.php', 1545, "'_transient_' . \$transient;", 'set_transient' ) ),
			'plan' => 'Konzept 3',
		),
		'option_prefix:_site_transient_'         => array(
			'why'  => 'Transients of the network or the single site, caches (B5).',
			'core' => array( array( 'wp-includes/option.php', 2675, "'_site_transient_' . \$transient;", 'set_site_transient' ) ),
			'plan' => 'Konzept 3',
		),
		'option_prefix:ab_mcp_'                  => array(
			'why'  => 'The options of this plugin: connections, tokens, the undo index, the staging pair, these tables (B6).',
			'plugin' => array( array( 'includes/class-settings.php', 15, "const OPT_OPTIONS   = 'ab_mcp_options';" ), array( 'includes/sync/class-sync-schema.php', 49, "const OPTION = 'ab_mcp_staging_db_version';" ) ),
			'plan' => 'Konzept 3; Konzept 2 (B6)',
		),
		'option_suffix:.lock'                    => array(
			'why'  => 'WP_Upgrader::create_lock() keeps its locks as options <name>.lock (B5).',
			'core' => array( array( 'wp-admin/includes/class-wp-upgrader.php', 1062, "\$lock_option = \$lock_name . '.lock';" ) ),
			'plan' => 'Konzept 2 (B5)',
		),
		'post_meta:_edit_lock'                   => array(
			'why'  => 'Who has the post open in the editor of this site now.',
			'core' => array( array( 'wp-admin/includes/post.php', 1790, "update_post_meta( \$post->ID, '_edit_lock', \$lock );" ) ),
			'plugin' => array( array( 'includes/tools/class-duplicate-meta.php', 48, "'_edit_lock'" ) ),
			'plan' => 'Konzept 3 (Postmeta, nie übernehmen)',
		),
		'post_meta:_edit_last'                   => array(
			'why'  => 'Who edited the post last on this site.',
			'core' => array( array( 'wp-admin/includes/post.php', 461, "update_post_meta( \$post_id, '_edit_last', get_current_user_id() );", 'edit_post' ) ),
			'plugin' => array( array( 'includes/tools/class-duplicate-meta.php', 48, "'_edit_last'" ) ),
			'plan' => 'Konzept 3',
		),
		'post_meta:_wp_old_slug'                 => array(
			'why'  => 'The former slugs the core keeps when a published post gets a new one (after post_updated).',
			'core' => array( array( 'wp-includes/post.php', 7592, "add_post_meta( \$post_id, '_wp_old_slug', \$post_before->post_name );" ), array( 'wp-includes/default-filters.php', 485, "add_action( 'post_updated', 'wp_check_for_changed_slugs', 12, 3 );" ) ),
			'plugin' => array( array( 'includes/tools/class-duplicate-meta.php', 48, "'_wp_old_slug'" ) ),
			'plan' => 'Entscheid 11 und 21',
		),
		'post_meta:_wp_old_date'                 => array(
			'why'  => 'The former dates the core keeps when a published post gets a new one.',
			'core' => array( array( 'wp-includes/post.php', 7640, "add_post_meta( \$post_id, '_wp_old_date', \$previous_date );" ), array( 'wp-includes/default-filters.php', 489, "add_action( 'post_updated', 'wp_check_for_changed_dates', 12, 3 );" ) ),
			'plugin' => array( array( 'includes/tools/class-duplicate-meta.php', 48, "'_wp_old_date'" ) ),
			'plan' => 'Entscheid 11 und 21',
		),
		'post_meta:_wp_desired_post_slug'        => array(
			'why'  => 'The slug a post had before the trash, kept by the core to give it back.',
			'core' => array( array( 'wp-includes/post.php', 8629, "add_post_meta( \$post->ID, '_wp_desired_post_slug', \$post->post_name );" ) ),
			'plugin' => array( array( 'includes/tools/class-duplicate-meta.php', 48, "'_wp_desired_post_slug'" ) ),
			'plan' => 'Konzept 3',
		),
		'post_meta:_encloseme'                   => array(
			'why'  => 'An enclosure job of the core not yet run, set when a post is published.',
			'core' => array( array( 'wp-includes/post.php', 8247, "add_post_meta( \$post_id, '_encloseme', '1', true );" ), array( 'wp-includes/default-filters.php', 447, "add_action( 'publish_post', '_publish_post_hook', 5, 1 );" ) ),
			'plugin' => array( array( 'includes/tools/class-duplicate-meta.php', 48, "'_encloseme'" ) ),
			'plan' => 'Konzept 3',
		),
		'post_meta:_pingme'                      => array(
			'why'  => 'A pingback job of the core not yet run, set when a post is published and pingbacks are on.',
			'core' => array( array( 'wp-includes/post.php', 8245, "add_post_meta( \$post_id, '_pingme', '1', true );" ) ),
			'plugin' => array( array( 'includes/tools/class-duplicate-meta.php', 48, "'_pingme'" ) ),
			'plan' => 'Konzept 3',
		),
		'post_meta:_trackbackme'                 => array(
			'why'  => 'A trackback job of the core not yet run, set when a post with addresses to ping is published.',
			'core' => array( array( 'wp-includes/post.php', 8251, "add_post_meta( \$post_id, '_trackbackme', '1' );" ), array( 'wp-includes/comment.php', 3338, "delete_post_meta( \$trackback, '_trackbackme' );" ) ),
			'plan' => 'Entscheid 11 (Folgedaten der Kern-Haken)',
		),
		'post_meta:rank_math_og_content_image' => array(
			'why'  => 'The numbers of the images in the content as Rank Math 1.0.285 notes them when the page is shown (includes/opengraph/class-image.php, set_content_image()); it makes them anew once the content differs from the one noted. On another site they are other images.',
			'plugin' => array( array( 'includes/sync/class-sync-exclusions.php', 80, "'rank_math_og_content_image'" ) ),
			'plan' => 'klick-nummern (Zwischenspeicher und Zeilen eines Plugins, je Site)',
		),
		'post_meta:yoast-structured-data-blocks-images-cache' => array(
			'why'  => 'The numbers of the images in the FAQ and how-to blocks as Yoast SEO 29.1 notes them when the page is shown (src/integrations/blocks/structured-data-blocks.php, maybe_save_used_caches()); it looks up what is not noted. On another site they are other images.',
			'plugin' => array( array( 'includes/sync/class-sync-exclusions.php', 80, "'yoast-structured-data-blocks-images-cache'" ) ),
			'plan' => 'klick-nummern (Zwischenspeicher und Zeilen eines Plugins, je Site)',
		),
		'post_meta:rank_math_analytic_object_id' => array(
			'why'  => 'The row of the post in the table of the statistics of Rank Math 1.0.285 on this site (includes/modules/analytics/class-watcher.php), which writes that row by it; on another site it is the row of another post.',
			'plugin' => array( array( 'includes/sync/class-sync-exclusions.php', 80, "'rank_math_analytic_object_id'" ) ),
			'plan' => 'klick-nummern (Zwischenspeicher und Zeilen eines Plugins, je Site)',
		),
		'post_meta:rank_math_internal_links_processed' => array(
			'why'  => 'That Rank Math 1.0.285 counted the links of the post into the tables of this site (includes/modules/links/class-links.php, process()), which it writes at every save. On another site the links are counted there; written with a post from the other site, or read as another hand\'s change, it held back older posts.',
			'plugin' => array( array( 'includes/sync/class-sync-exclusions.php', 80, "'rank_math_internal_links_processed'" ) ),
			'plan' => 'klick-felder-ohne-regel (Zwischenspeicher und Zeilen eines Plugins, je Site)',
		),
		'post_meta:_uag_page_assets' => array(
			'why'  => 'The CSS and the list of the assets of the blocks of the page, as Spectra 2.20.9 makes them as the page is shown (classes/class-uagb-post-assets.php); its own save deletes them.',
			'plugin' => array( array( 'includes/sync/class-sync-exclusions.php', 80, "'_uag_page_assets'" ) ),
			'plan' => 'klick-felder-ohne-regel (Zwischenspeicher und Zeilen eines Plugins, je Site)',
		),
		'post_meta:_uag_css_file_name' => array(
			'why'  => 'The name of the CSS file Spectra 2.20.9 writes from _uag_page_assets on this site (classes/class-uagb-post-assets.php); its own save deletes it.',
			'plugin' => array( array( 'includes/sync/class-sync-exclusions.php', 80, "'_uag_css_file_name'" ) ),
			'plan' => 'klick-felder-ohne-regel (Zwischenspeicher und Zeilen eines Plugins, je Site)',
		),
		'post_meta:_uag_js_file_name' => array(
			'why'  => 'The name of the JavaScript file Spectra 2.20.9 writes from _uag_page_assets on this site (classes/class-uagb-post-assets.php); its own save deletes it.',
			'plugin' => array( array( 'includes/sync/class-sync-exclusions.php', 80, "'_uag_js_file_name'" ) ),
			'plan' => 'klick-felder-ohne-regel (Zwischenspeicher und Zeilen eines Plugins, je Site)',
		),
		'post_meta:_uagb_toc_options' => array(
			'why'  => 'The headings Spectra 2.20.9 found for the table of contents as the page was shown (blocks-config/table-of-content/class-uagb-table-of-content.php); its own save deletes them.',
			'plugin' => array( array( 'includes/sync/class-sync-exclusions.php', 80, "'_uagb_toc_options'" ) ),
			'plan' => 'klick-felder-ohne-regel (Zwischenspeicher und Zeilen eines Plugins, je Site)',
		),
		'post_meta:_uagb_previous_block_counts' => array(
			'why'  => 'How often each block of Spectra 2.20.9 stood in the post at its last save, which it writes into every post for the statistics of this site (classes/analytics/class-uagb-incremental-block-tracker.php). Among its names is uagb/register-password, which reads as a credential, so every post of the site was held back.',
			'plugin' => array( array( 'includes/sync/class-sync-exclusions.php', 80, "'_uagb_previous_block_counts'" ) ),
			'plan' => 'klick-felder-ohne-regel (Zwischenspeicher und Zeilen eines Plugins, je Site)',
		),
		'post_meta:_acf_changed' => array(
			'why'  => 'That a field changed in the editor, which the editor of Advanced Custom Fields 6.8.13.1 sends with a post so that WordPress makes a revision (includes/revisions.php); ACF deletes it at its next save, so also as the draft of the click is published.',
			'plugin' => array( array( 'includes/sync/class-sync-exclusions.php', 80, "'_acf_changed'" ) ),
			'plan' => 'klick-acf (Merker des Editors, je Site)',
		),
		'post_meta:_eael_post_view_count' => array(
			'why'  => 'How often the post was opened on this site, as Essential Addons for Elementor 6.8.14 counts it at every view (includes/Traits/Helper.php, eael_post_view_count()).',
			'plugin' => array( array( 'includes/sync/class-sync-exclusions.php', 80, "'_eael_post_view_count'" ) ),
			'plan' => 'klick-acf (Zähler der Seitenaufrufe, je Site; Steuerung, 23.12.2026)',
		),
		'post_meta:_ultp_post_views_count' => array(
			'why'  => 'How often the post was opened on this site, as PostX 5.2.8 counts it at every view (classes/Initialization.php, increase_post_view_count()).',
			'plugin' => array( array( 'includes/sync/class-sync-exclusions.php', 80, "'_ultp_post_views_count'" ) ),
			'plan' => 'klick-acf (Zähler der Seitenaufrufe, je Site; Steuerung, 23.12.2026)',
		),
		'post_meta:tpg-post-view-count' => array(
			'why'  => 'How often the post was opened on this site, as The Post Grid 7.9.12 counts it (app/Helpers/Fns.php, update_post_views_count(); once a day for a visitor).',
			'plugin' => array( array( 'includes/sync/class-sync-exclusions.php', 80, "'tpg-post-view-count'" ) ),
			'plan' => 'klick-acf (Zähler der Seitenaufrufe, je Site; Steuerung, 23.12.2026)',
		),
		'post_meta:_vp_views_count' => array(
			'why'  => 'How often the post was opened on this site, as Visual Portfolio 4.1.0 counts it at every view of any post (classes/class-custom-post-meta.php).',
			'plugin' => array( array( 'includes/sync/class-sync-exclusions.php', 80, "'_vp_views_count'" ) ),
			'plan' => 'Eigene Inhaltstypen, Stufe 1 (Steuerung, 01.01.2027 13:00)',
		),
		'post_meta:_vp_words_count' => array(
			'why'  => 'How many words the post has, as Visual Portfolio 4.1.0 works it out anew at every save of any post (classes/class-custom-post-meta.php).',
			'plugin' => array( array( 'includes/sync/class-sync-exclusions.php', 80, "'_vp_words_count'" ) ),
			'plan' => 'Eigene Inhaltstypen, Stufe 1 (Steuerung, 01.01.2027 13:00)',
		),
		'post_meta:_config_validation' => array(
			'why'  => 'What the check of Contact Form 7 6.2.7 found in the mails of a form on this site (includes/config-validator/validator.php, save()): it runs with each save.',
			'plugin' => array( array( 'includes/sync/class-sync-exclusions.php', 107, "'_config_validation'" ) ),
			'plan' => 'Formulare von Contact Form 7 (Steuerung, 29.12.2026)',
		),
		'post_meta:_flamingo' => array(
			'why'  => 'Under which channel Flamingo files the messages of a form on this site (Contact Form 7 6.2.7, modules/flamingo.php): the number of a term of this site.',
			'plugin' => array( array( 'includes/sync/class-sync-exclusions.php', 107, "'_flamingo'" ) ),
			'plan' => 'Formulare von Contact Form 7 (Steuerung, 29.12.2026)',
		),
		'post_meta:wpforms_form_locations' => array(
			'why'  => 'On which pages of this site a form of WPForms Lite 2.0.6 stands (src/Forms/Locator.php): it notes that itself with each save of a page.',
			'plugin' => array( array( 'includes/sync/class-sync-exclusions.php', 108, "'wpforms_form_locations'" ) ),
			'plan' => 'Formulare von WPForms Lite (Steuerung, 29.12.2026)',
		),
		'post_meta:wpforms_entries_count' => array(
			'why'  => 'How many messages a form of WPForms Lite 2.0.6 got on this site (lite/wpforms-lite.php).',
			'plugin' => array( array( 'includes/sync/class-sync-exclusions.php', 108, "'wpforms_entries_count'" ) ),
			'plan' => 'Formulare von WPForms Lite (Steuerung, 29.12.2026)',
		),
		'post_meta:wpforms_entries_count_previous_week' => array(
			'why'  => 'How many of them came in the week before, for its weekly mail (src/Lite/Emails/Summaries.php).',
			'plugin' => array( array( 'includes/sync/class-sync-exclusions.php', 108, "'wpforms_entries_count_previous_week'" ) ),
			'plan' => 'Formulare von WPForms Lite (Steuerung, 29.12.2026)',
		),
		'post_meta:wpforms_entries_count_previous_week_skip_trends' => array(
			'why'  => 'Whether that mail has a week to compare with (src/Lite/Emails/Summaries.php).',
			'plugin' => array( array( 'includes/sync/class-sync-exclusions.php', 108, "'wpforms_entries_count_previous_week_skip_trends'" ) ),
			'plan' => 'Formulare von WPForms Lite (Steuerung, 29.12.2026)',
		),
		'post_meta:wpforms_lite_connect_form_entries_count' => array(
			'why'  => 'How many messages of a form this site sent to the backup of WPForms (src/Lite/Integrations/LiteConnect/Integration.php).',
			'plugin' => array( array( 'includes/sync/class-sync-exclusions.php', 108, "'wpforms_lite_connect_form_entries_count'" ) ),
			'plan' => 'Formulare von WPForms Lite (Steuerung, 29.12.2026)',
		),
		'post_meta:wpforms_iif_checkboxes' => array(
			'why'  => 'Which boxes of a note in the builder of WPForms were ticked on this site (includes/fields/class-internal-information.php): no visitor sees it.',
			'plugin' => array( array( 'includes/sync/class-sync-exclusions.php', 108, "'wpforms_iif_checkboxes'" ) ),
			'plan' => 'Formulare von WPForms Lite (Steuerung, 29.12.2026)',
		),
		'post_meta:wpforms_product_events_integrations' => array(
			'why'  => 'Which services of a form WPForms told its maker of (src/Integrations/ProductApi/Events/AdminEvents.php).',
			'plugin' => array( array( 'includes/sync/class-sync-exclusions.php', 108, "'wpforms_product_events_integrations'" ) ),
			'plan' => 'Formulare von WPForms Lite (Steuerung, 29.12.2026)',
		),
		'post_meta:wpforms_product_events_entries' => array(
			'why'  => 'How many messages of a form it told its maker of (src/Integrations/ProductApi/Events/SubmissionEvents.php).',
			'plugin' => array( array( 'includes/sync/class-sync-exclusions.php', 108, "'wpforms_product_events_entries'" ) ),
			'plan' => 'Formulare von WPForms Lite (Steuerung, 29.12.2026)',
		),
		'post_meta:wpforms_product_events_entry_day' => array(
			'why'  => 'On which day it told its maker of a message last (src/Integrations/ProductApi/Events/SubmissionEvents.php).',
			'plugin' => array( array( 'includes/sync/class-sync-exclusions.php', 108, "'wpforms_product_events_entry_day'" ) ),
			'plan' => 'Formulare von WPForms Lite (Steuerung, 29.12.2026)',
		),
		'post_meta:wpforms_product_events_published' => array(
			'why'  => 'Whether it told its maker that a form is on a page (src/Integrations/ProductApi/Events/FormEvents.php).',
			'plugin' => array( array( 'includes/sync/class-sync-exclusions.php', 108, "'wpforms_product_events_published'" ) ),
			'plan' => 'Formulare von WPForms Lite (Steuerung, 29.12.2026)',
		),
		'post_meta:_wpforms_antispam_upgraded' => array(
			'why'  => 'When an update of WPForms changed the protection of a form against spam on this site (src/Migrations/Tasks/AntiSpamUpgradeTask.php).',
			'plugin' => array( array( 'includes/sync/class-sync-exclusions.php', 108, "'_wpforms_antispam_upgraded'" ) ),
			'plan' => 'Formulare von WPForms Lite (Steuerung, 29.12.2026)',
		),
		'post_meta:_wpforms_ai_revisions' => array(
			'why'  => 'Which revisions of a form on this site its assistant made (includes/admin/ajax-actions.php): numbers of posts of this site.',
			'plugin' => array( array( 'includes/sync/class-sync-exclusions.php', 108, "'_wpforms_ai_revisions'" ) ),
			'plan' => 'Formulare von WPForms Lite (Steuerung, 29.12.2026)',
		),
		'post_meta_views:views' => array(
			'why'  => 'How often the post was opened on this site, as WP-PostViews 2.0.1 counts it (includes/class-wp-postviews-counter.php, increment()). A field with contents may have the name as well: left out only on a site with an option of the plugin (includes/class-wp-postviews-options.php), which goes with every field views as the plugin is uninstalled (uninstall.php).',
			'plugin' => array( array( 'includes/sync/class-sync-exclusions.php', 92, "'views'" ) ),
			'plan' => 'klick-acf (Zähler der Seitenaufrufe, je Site; Steuerung, 24.12.2026)',
		),
		'post_meta_views:_views' => array(
			'why'  => 'The reference beside a field of Advanced Custom Fields named views, which goes only with its value: left out with it.',
			'plugin' => array( array( 'includes/sync/class-sync-exclusions.php', 92, "'_views'" ) ),
			'plan' => 'klick-acf (Zähler der Seitenaufrufe, je Site; Steuerung, 24.12.2026)',
		),
		'post_meta_prefix:_wp_trash_meta_'       => array(
			'why'  => 'What the trash keeps to restore a post: its status, the time, the status of its comments.',
			'core' => array( array( 'wp-includes/post.php', 4128, "add_post_meta( \$post_id, '_wp_trash_meta_status', \$previous_status );" ), array( 'wp-includes/post.php', 4129, "add_post_meta( \$post_id, '_wp_trash_meta_time', time() );" ), array( 'wp-includes/post.php', 4299, "add_post_meta( \$post_id, '_wp_trash_meta_comments_status', \$statuses );" ) ),
			'plugin' => array( array( 'includes/tools/class-duplicate-meta.php', 49, "'_wp_trash_meta_'" ) ),
			'plan' => 'Konzept 3',
		),
		'post_meta_prefix:_oembed_'              => array(
			'why'  => 'The oEmbed answers the core caches on the post that embeds them, with the time (B5).',
			'core' => array( array( 'wp-includes/class-wp-embed.php', 236, "\$cachekey      = '_oembed_' . \$key_suffix;" ), array( 'wp-includes/class-wp-embed.php', 237, "\$cachekey_time = '_oembed_time_' . \$key_suffix;" ), array( 'wp-includes/class-wp-embed.php', 312, 'update_post_meta( $post_id, $cachekey, $html );' ) ),
			'plan' => 'Konzept 2 (B5 Caches)',
		),
		'post_meta_prefix:_ab_mcp_'              => array(
			'why'  => 'The records of this plugin on a post, such as the SHA-256 it keeps of a file it uploaded (B6).',
			'plugin' => array( array( 'includes/tools/class-tools-media.php', 24, "const HASH_META = '_ab_mcp_sha256';" ) ),
			'plan' => 'Konzept 3 (ab_mcp_*)',
		),
		'column:posts.ID'                        => array(
			'why'  => 'Each site counts its own ids (two ID spaces): an id is never an identity across the sites.',
			'core' => array( array( 'wp-admin/includes/schema.php', 160, 'ID bigint(20) unsigned NOT NULL auto_increment,', 'wp_get_db_schema 2/5' ) ),
			'plan' => 'Entscheid 11; Erhebung 4',
		),
		'column:posts.guid'                      => array(
			'why'  => 'The core writes the permalink of the site at the insert into the guid and never again.',
			'core' => array( array( 'wp-includes/post.php', 5121, "array( 'guid' => get_permalink( \$post_id ) )" ) ),
			'plan' => 'Entscheid 11',
		),
		'column:posts.post_modified'             => array(
			'why'  => 'The core sets the time of the change on every update.',
			'core' => array( array( 'wp-includes/post.php', 4790, "\$post_modified     = current_time( 'mysql' );" ) ),
			'plan' => 'Entscheid 11',
		),
		'column:posts.post_modified_gmt'         => array(
			'why'  => 'The same in UTC.',
			'core' => array( array( 'wp-includes/post.php', 4791, "\$post_modified_gmt = current_time( 'mysql', true );" ) ),
			'plan' => 'Entscheid 11',
		),
		'column:posts.comment_count'             => array(
			'why'  => 'The counter of the comments (B1) of this site.',
			'core' => array( array( 'wp-includes/comment.php', 3143, "array( 'comment_count' => \$new )" ) ),
			'plan' => 'Entscheid 11 (Zähler)',
		),
		'column:posts.to_ping'                   => array(
			'why'  => 'The trackbacks still to send from this site.',
			'core' => array( array( 'wp-includes/comment.php', 3367, "array( 'to_ping' => '' )" ) ),
			'plan' => 'Entscheid 11',
		),
		'column:posts.pinged'                    => array(
			'why'  => 'The addresses this site has pinged.',
			'core' => array( array( 'wp-includes/post.php', 6069, "array( 'pinged' => \$new )" ) ),
			'plan' => 'Entscheid 11',
		),
		'column:term_taxonomy.count'             => array(
			'why'  => 'The core counts the objects of a term again on every status change of a post.',
			'core' => array( array( 'wp-includes/taxonomy.php', 4253, "compact( 'count' )", '_update_post_term_count' ), array( 'wp-includes/default-filters.php', 449, "'_update_term_count_on_transition_post_status'" ) ),
			'plan' => 'Entscheid 21 (Termzähler)',
		),
	),
);
