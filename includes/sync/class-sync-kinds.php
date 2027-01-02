<?php
/**
 * The kinds of the takeover (contract A of the plan of 01.11.2026, Z8):
 * the registry of their engines, the rule of which kind is responsible for
 * which object type (decision 25), and what Z8 locks, with the reason and
 * the stage that brings it.
 *
 * ONE OWNER PER OBJECT TYPE (concept «Echtes Staging», section 2): menu
 * items and menu terms belong to menu only, attachments to attachment,
 * widget rows to widget_area, the menu positions to menu; the generic
 * engines leave those out and make no second diff of them. OWNERSHIP is
 * that rule, for the post types, taxonomies, options and theme mods of
 * WordPress 7.1.3 and a rule for any other: an entry with a stage is
 * locked in Z8 and shown in the report with its reason and stage, an
 * entry without one belongs to its kind. What is of group B is not here
 * but in AB_MCP_Sync_Exclusions, and the resolvers below answer it first.
 *
 * LOCKS are the operations Z8 does not do although the kind is taken over
 * (no deletion at all, decisions 21 and 22, and the others named there).
 *
 * The registry takes an engine only for the entries the table gives it
 * that are not locked, all of them and no other, once per kind.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-sync-kind.php';
require_once __DIR__ . '/class-sync-exclusions.php';
require_once __DIR__ . '/class-sync-said.php';
require_once __DIR__ . '/class-sync-plugin-settings.php';
require_once __DIR__ . '/class-sync-translations.php';

/**
 * Class AB_MCP_Sync_Kinds
 */
final class AB_MCP_Sync_Kinds {

	/**
	 * The phases of a run a kind writes in (decision 16): 2 code (Z8b),
	 * 3 the configuration that registers types (Z8d), 5 contents. Phase 1 is
	 * the check before the first write, 4 the shells (empty in Z8), 6 the
	 * deletions (none in Z8), 7 the post-processing and 8 the check of a run.
	 */
	const PHASES = array(
		2 => 'code',
		3 => 'registration',
		5 => 'contents',
	);

	/**
	 * Who is responsible for which object type. kind: the kind (null where
	 * no kind is meant); art: the type of change of the concept's catalogue;
	 * stage and reason: locked in Z8 until that stage; fields: an option of
	 * shared fields, each field resolved on its own.
	 */
	const OWNERSHIP = array(
		// Post types WordPress registers (wp-includes/post.php, create_initial_post_types()).
		'post_type:post'                => array( 'kind' => 'post', 'art' => 'A1' ),
		'post_type:page'                => array( 'kind' => 'post', 'art' => 'A1' ),
		'post_type:attachment'          => array( 'kind' => 'attachment', 'art' => 'A3' ),
		'post_type:nav_menu_item'       => array( 'kind' => 'menu', 'art' => 'A5' ),
		'post_type:custom_css'          => array( 'kind' => 'custom_css', 'art' => 'A9' ),
		'post_type:customize_changeset' => array(
			'kind'   => null,
			'art'    => 'A23',
			'stage'  => 'Z8d',
			'reason' => 'A Customizer changeset runs its settings when it is published, as stored users or with the capability exist; it needs a schema of its own.',
		),
		'post_type:wp_block'            => array( 'kind' => 'post', 'art' => 'A10' ),
		'post_type:wp_template'         => array( 'kind' => 'post', 'art' => 'A10' ),
		'post_type:wp_template_part'    => array( 'kind' => 'post', 'art' => 'A10' ),
		'post_type:wp_global_styles'    => array( 'kind' => 'post', 'art' => 'A10' ),
		'post_type:wp_navigation'       => array( 'kind' => 'post', 'art' => 'A6' ),
		// A form of Contact Form 7 or WPForms Lite (AB_MCP_Sync_Forms::TYPES): as the fonts below, only a writer registered for its type writes it.
		'post_type:wpcf7_contact_form'  => array( 'kind' => 'post', 'art' => 'A1' ),
		'post_type:wpforms'             => array( 'kind' => 'post', 'art' => 'A1' ),
		// A popup of Popup Maker and its theme (AB_MCP_Sync_Popups), only where such a writer is.
		'post_type:popup'               => array( 'kind' => 'post', 'art' => 'A1' ),
		'post_type:popup_theme'         => array( 'kind' => 'post', 'art' => 'A1' ),
		// The fonts of the font library (Z8b branch 8, E14): posts of the kind
		// post without a stage, so only a writer registered for their types
		// writes them (in Pro, after its files came in a run of the code);
		// without one they are locked as every type without a writer.
		'post_type:wp_font_family'      => array( 'kind' => 'post', 'art' => 'A20' ),
		'post_type:wp_font_face'        => array( 'kind' => 'post', 'art' => 'A20' ),
		'post_type:*'                   => array(
			'kind'   => null,
			'art'    => 'A1',
			'stage'  => 'Z8d',
			'reason' => 'A post type of a plugin or theme, not classified yet.',
		),

		// Taxonomies WordPress registers (wp-includes/taxonomy.php, create_initial_taxonomies()).
		'taxonomy:category'             => array( 'kind' => 'term', 'art' => 'A4' ),
		'taxonomy:post_tag'             => array( 'kind' => 'term', 'art' => 'A4' ),
		'taxonomy:wp_pattern_category'  => array( 'kind' => 'term', 'art' => 'A10' ),
		'taxonomy:nav_menu'             => array( 'kind' => 'menu', 'art' => 'A5' ),
		'taxonomy:link_category'        => array(
			'kind'   => null,
			'art'    => 'A4',
			'stage'  => 'Z8d',
			'reason' => 'The categories of the link manager, whose table links has no engine.',
		),
		// Part of the identity of the post that carries them, not term objects.
		'taxonomy:post_format'          => array( 'kind' => 'post', 'art' => 'A1' ),
		'taxonomy:wp_theme'             => array( 'kind' => 'post', 'art' => 'A10' ),
		'taxonomy:wp_template_part_area' => array( 'kind' => 'post', 'art' => 'A10' ),
		'taxonomy:*'                    => array(
			'kind'   => null,
			'art'    => 'A4',
			'stage'  => 'Z8d',
			'reason' => 'A taxonomy of a plugin or theme, not classified yet.',
		),

		// Options with an owner of their own (decision 24: the object is a field of the row).
		'option:sidebars_widgets'       => array( 'kind' => 'widget_area', 'art' => 'A7' ),
		'option:widget_*'               => array( 'kind' => 'widget_area', 'art' => 'A7' ),
		'option:theme_mods_*'           => array(
			'kind'   => null,
			'art'    => 'A9',
			'fields' => 'theme_mod',
		),
		'option:{prefix}user_roles'     => array(
			'kind'   => 'roles',
			'art'    => 'A18',
			'stage'  => 'Z8d',
			'reason' => 'Roles follow with the rule for the registration as a class of the core (decision 29).',
		),
		'option:users_can_register'     => array(
			'kind'   => 'registration',
			'art'    => 'A8',
			'stage'  => 'Z8d',
			'reason' => 'The registration pair follows with the rule for the registration as a class of the core (decision 29).',
		),
		'option:default_role'           => array(
			'kind'   => 'registration',
			'art'    => 'A8',
			'stage'  => 'Z8d',
			'reason' => 'The registration pair follows with the rule for the registration as a class of the core (decision 29).',
		),
		'option:active_plugins'         => array(
			'kind'   => null,
			'art'    => 'A11',
			'stage'  => 'Z8b',
			'reason' => 'Which plugins run is the code of the site.',
		),
		'option:template'               => array(
			'kind'   => null,
			'art'    => 'A9',
			'stage'  => 'Z8b',
			'reason' => 'A change of the theme is a phase of the code.',
		),
		'option:stylesheet'             => array(
			'kind'   => null,
			'art'    => 'A9',
			'stage'  => 'Z8b',
			'reason' => 'A change of the theme is a phase of the code.',
		),
		'option:nav_menu_options'       => array(
			'kind'   => 'menu',
			'art'    => 'A5',
			'stage'  => 'Z8d',
			'reason' => 'Whether a menu adds new top-level pages by itself is a field of the menu in a row of all menus; Z8 reads it (decision 21) and does not take it over.',
		),
		// Any other option: the option kind takes core options with a
		// schema only (decision 27), the others are locked (LOCKS option:unclassified).
		'option:*'                      => array( 'kind' => 'option', 'art' => 'A8' ),

		// The settings of a plugin the table AB_MCP_Sync_Plugin_Settings names: fields of rows the option kind lists as rows of a plugin.
		'plugin_settings:*'             => array( 'kind' => 'plugin_settings', 'art' => 'A8' ),

		// What a person translated by hand with TranslatePress, in a table of that plugin (AB_MCP_Sync_Translations).
		'translations:*'                => array( 'kind' => 'translations', 'art' => 'A8' ),

		// The keys of theme_mods_<stylesheet> (decisions 24 and 25).
		'theme_mod:nav_menu_locations'  => array( 'kind' => 'menu', 'art' => 'A5' ),
		'theme_mod:custom_css_post_id'  => array( 'kind' => 'custom_css', 'art' => 'A9' ),
		// The logo is one setting of the site, the option site_logo (AB_MCP_Sync_Option_Schema::LOGO).
		'theme_mod:custom_logo'         => array( 'kind' => 'option', 'art' => 'A8' ),
		'theme_mod:*'                   => array(
			'kind'   => 'theme_mods',
			'art'    => 'A9',
			'stage'  => 'Z8d',
			'reason' => 'set_theme_mod() skips the sanitizers and capabilities of the Customizer settings; theme mods follow through those.',
		),

		// The parts of the pair of a unit (Z8b, E2, Z38): which kind moves
		// the base of a part on (AB_MCP_Sync_Pairs::rebase()). Those without
		// a kind wait for the stage of their kind. The files of the site
		// (must-use, languages, uploads; Z8b branch 7, L1) are a kind of
		// their own beside code: a kind registers for exactly the parts this
		// table gives it, so the engine code of a Pro of branch 6 still
		// registers with its two.
		'part:plugin:files'             => array( 'kind' => 'code', 'art' => 'A11' ),
		'part:plugin:activation'        => array( 'kind' => 'activation', 'art' => 'A11' ),
		'part:theme:files'              => array( 'kind' => 'code', 'art' => 'A11' ),
		'part:theme_choice:activation'  => array( 'kind' => 'theme_choice', 'art' => 'A9' ),
		'part:mu_plugin:files'          => array( 'kind' => 'file', 'art' => 'A21' ),
		'part:language:files'           => array( 'kind' => 'file', 'art' => 'A21' ),
		// The files of the font library (Z8b branch 8): a kind of their own,
		// not a fourth part of file, which a Pro of branch 7 registers with
		// its three.
		'part:font:files'               => array( 'kind' => 'font', 'art' => 'A20' ),
		'part:upload:files'             => array( 'kind' => 'file', 'art' => 'A22' ),
		'part:*'                        => array(
			'kind'   => null,
			'art'    => 'A11',
			'stage'  => 'Z8b',
			'reason' => 'A part of a unit that no kind of the code takes over in this version.',
		),
		// WordPress itself (Z8b, E18, Z35): compared, never taken over; no
		// kind can claim it.
		'core:*'                        => array(
			'kind'   => null,
			'art'    => 'A17',
			'stage'  => 'Z8',
			'reason' => 'WordPress itself is never taken over: its files are compared with the checksums of api.wordpress.org, and it is installed anew in wp-admin.',
		),

		// Files (decision 26).
		'files:attachment'              => array( 'kind' => 'attachment', 'art' => 'A3' ),
		'files:*'                       => array(
			'kind'   => null,
			'art'    => 'A22',
			'stage'  => 'Z8b',
			'reason' => 'Files outside the file lists of attachments: counted, their contents not compared.',
		),
	);

	/**
	 * The options in which a theme keeps settings of the Customizer beside
	 * theme_mods_<stylesheet>, each read like that one (option()): theme, the
	 * folder of the theme they belong to (its template, so a child theme is
	 * meant as well); whole, an option that is one setting, else each of its
	 * keys is one. The one list of them; an option of a theme that is not in
	 * it stays one of a plugin. Measured at Astra 4.14.5, GeneratePress 3.6.1
	 * and Kadence 1.6.0.2 (OceanWP 4.3.0 has none).
	 */
	const THEME_ROWS = array(
		'astra-settings'            => array( 'theme' => 'astra', 'whole' => false ),
		'astra-color-palettes'      => array( 'theme' => 'astra', 'whole' => true ),
		'generate_settings'         => array( 'theme' => 'generatepress', 'whole' => false ),
		'generate_spacing_settings' => array( 'theme' => 'generatepress', 'whole' => false ),
		'kadence_global_palette'    => array( 'theme' => 'kadence', 'whole' => true ),
	);

	/**
	 * What WordPress or a theme notes for itself among the settings of a
	 * theme, by the name of the key at any depth (measured at Astra 4.14.5
	 * and Kadence 1.6.0.2; the widgets as WordPress keeps them when the theme
	 * is switched; astra_font_url: where Astra keeps the fonts it made of
	 * its settings on this site), and by THEME_NEVER_IN any key with one of these words in
	 * its name: nobody sets it in the Customizer, so it is no setting, never
	 * compared and never counted (theme_never(), theme_kept()).
	 */
	const THEME_NEVER = array( 'theme-auto-version', 'is_theme_queue_running', 'initial_version', 'astra_font_url', 'sidebars_widgets', 'wp_classic_sidebars' );

	/** See THEME_NEVER; in lower case. */
	const THEME_NEVER_IN = array( 'license', 'licence', 'purchase_code' );

	/**
	 * The settings of theme_mods_<stylesheet> no run writes as one of the theme,
	 * by the name of the key. The logo: the option site_logo decides over it, so
	 * it goes as that one (OWNERSHIP); a copy of an older version still sends it
	 * as a setting of the theme, with the lock theme_mod:*.
	 */
	const THEME_LATER = array( 'custom_logo' );

	/**
	 * Operations Z8 does not do on a kind it takes over ('*' for every
	 * kind), with the reason and the stage that brings them.
	 */
	const LOCKS = array(
		'*:delete'                     => array(
			'stage'  => 'Z8d',
			'reason' => 'No object is deleted in Z8, and no status stands in for a deletion: an object deleted on staging is shown as such.',
		),
		'*:restore_deleted'            => array(
			'stage'  => 'Z8d',
			'reason' => 'Bringing back an object deleted on one site, from the other site or from a backup, follows with the deletions and their way back.',
		),
		'menu:remove_item'             => array(
			'stage'  => 'Z8d',
			'reason' => 'Removing a menu item is a deletion with the consequences of wp_delete_post(); a menu with an item removed on staging is locked as a whole.',
		),
		'widget_area:remove_instance'  => array(
			'stage'  => 'Z8d',
			'reason' => 'A widget area with an instance removed on staging is locked as a whole: writing the rest would not bring it to the staging state.',
		),
		'*:language'                   => array(
			'stage'  => 'Z8',
			'reason' => 'The object is new and would not have its language on this site: a new object gets the main language of this site, and the takeover does not set another one yet. Create it on this site by hand, in the language it has on the staging site.',
		),
		'*:language_apart'             => array(
			'stage'  => 'Z8',
			'reason' => 'The object has another language on the staging site than on this site. Give it the same language on both sites, then make a new report (wp_site_diff).',
		),
		'custom_css:create'            => array(
			'stage'  => 'Z8d',
			'reason' => 'Creating Additional CSS sets custom_css_post_id as well, and no way back through the trash undoes it.',
		),
		'term:create_with_meta'        => array(
			'stage'  => 'Z8d',
			'reason' => 'The right to the meta of a new term can only be asked once the term exists, and a term made in a run is not taken back.',
		),
		'post:create_with_object_meta' => array(
			'stage'  => 'Z8d',
			'reason' => 'The right to a meta key of a new post that only the object answers can only be asked once the post exists.',
		),
		'*:meta_without_rule'          => array(
			'stage'  => 'Z8d',
			'reason' => 'A meta field differs between the sides and is not taken over, though no rule of this site refuses it: for example, the account lacks a right the plugin of the field asks for (as Rank Math does), or it is a field or a block of Advanced Custom Fields the takeover does not bring.',
		),
		'*:meta_refused'               => array(
			'stage'  => 'Z8d',
			'reason' => 'A rule of this site protects this field.',
		),
		'post:builder'                 => array(
			'stage'  => 'Z8c',
			'reason' => 'A document of a page builder the takeover does not bring, or a page of Elementor with something in it that it does not bring.',
		),
		// A page of Elementor only what the two sites are keeps back (AB_MCP_Sync_Elementor::apart(), and before it is written).
		'post:builder_right'           => array(
			'stage'  => 'Z8',
			'reason' => 'The page is built with Elementor, and this account may not store unfiltered HTML on this site (unfiltered_html).',
		),
		'post:builder_inactive'        => array(
			'stage'  => 'Z8',
			'reason' => 'The page is built with Elementor, and Elementor is not active on this site. Install and activate it here, then make a new report (wp_site_diff).',
		),
		'post:builder_site'            => array(
			'stage'  => 'Z8',
			'reason' => 'The page is built with Elementor, and Elementor is not active in the same version on both sites. Bring both to the same version, then make a new report (wp_site_diff).',
		),
		'post:builder_missing'         => array(
			'stage'  => 'Z8',
			'reason' => 'Elementor on this site does not have an element of the page. Update it here to the version of the staging site, then make a new report (wp_site_diff).',
		),
		'post:builder_off'             => array(
			'stage'  => 'Z8',
			'reason' => 'An element of the page is switched off in Elementor on this site. Switch it on here, then make a new report (wp_site_diff).',
		),
		'post:builder_design'          => array(
			'stage'  => 'Z8c',
			'reason' => 'Elementor does not show the page alike on both sites: its site settings or its Google fonts differ, or an element of the page is not available on one of them.',
		),
		'post:builder_text'            => array(
			'stage'  => 'Z8c',
			'reason' => 'Elementor on this site could not make the text of the page from its elements, or a filter here changes that text whenever it is saved.',
		),
		'post:builder_unknown'         => array(
			'stage'  => 'Z8c',
			'reason' => 'A plugin registers a reader for a page builder that has no signature here; which posts it built only that reader\'s code tells, so no post is taken over while it is registered.',
		),
		'attachment:replace_file'      => array(
			'stage'  => 'Z8',
			'reason' => 'A different file at the path on the live site would be replaced. It is replaced only where it is a plain file the file list of the attachment here names already (its old version goes into a backup first). Replace the file by hand in the media library of this site, then make a new report (wp_site_diff) and plan again.',
		),
		'attachment:shared_path'       => array(
			'stage'  => 'Z11c',
			'reason' => 'Another attachment of the live site uses a file at this path.',
		),
		'attachment:file_type'         => array(
			'stage'  => 'Z8',
			'reason' => 'A file of the attachment is of a type this account may not upload, or its content is not what its name says (WordPress checks a file by its content as it uploads it, wp_check_filetype_and_ext()): upload it by hand in the media library of this site, or take it over with an account that may upload files of that type.',
		),
		'attachment:file_too_large'    => array(
			'stage'  => 'Z8',
			'reason' => 'The files of the attachment this site does not have yet are larger than one package of media carries (48 MiB): a person resolves it, by uploading the file by hand in the media library of this site.',
		),
		'option:unclassified'          => array(
			'stage'  => 'Z8d',
			'reason' => 'An option of a plugin or theme, or one without a schema, not classified yet.',
		),
		'*:mutual_references'          => array(
			'stage'  => 'Z11c',
			'reason' => 'Objects that need each other cannot be made visible together in WordPress; how often that happens is measured first.',
		),
		// What the canonical form finds in an object (branch 4).
		'*:php_object'                 => array(
			'stage'  => 'Z8d',
			'reason' => 'A stored value holds a PHP object, a reference or a record that is read only with the code of its class; it is neither compared nor taken over without that class.',
		),
		'*:unreadable_value'           => array(
			'stage'  => 'Z8d',
			'reason' => 'A stored value looks serialized but does not unpack, or nests deeper than it is read: nothing says what it holds.',
		),
		'*:possible_reference'         => array(
			'stage'  => 'Z8d',
			'reason' => 'A whole number without a known schema equals the staging id of an object in the scope whose live id differs: it may point to that object, and no rule says whether to rewrite it.',
		),
		'*:reference_spelling'         => array(
			'stage'  => 'Z8d',
			'reason' => 'A reference is stored in a spelling the rewriter does not write back as WordPress reads it (backslash escapes, character references, other quotes, the attribute twice, an image id outside the class): it is not rewritten.',
		),
		'*:credential_field'           => array(
			'stage'  => 'Z8d',
			'reason' => 'A field inside the value has the name of a credential: the value is mixed, and no field rule says which part may go.',
		),
		'post:password_protected'      => array(
			'stage'  => 'Z8d',
			'reason' => 'The post is protected by a password (post_password): the password is a credential, so the post is taken over by hand only.',
		),
		'*:html_outside_kses'          => array(
			'stage'  => 'Z8d',
			'reason' => 'The value holds HTML outside the list of tags and attributes WordPress lets through in posts (kses), such as srcdoc, embed, base, or a link, an image or foreignObject inside an SVG: what it names is not read, so it is taken over by hand only.',
		),
		'*:script'                     => array(
			'stage'  => 'Z8d',
			'reason' => 'The value holds a script of JavaScript, which no parser of WordPress reads: what it names (ids, addresses, credentials) is not known, so it is taken over by hand only.',
		),
		'*:unread_reference'           => array(
			'stage'  => 'Z8d',
			'reason' => 'A layer of the stored value (its text decoded, a data: address, base64, a string of CSS, JSON a plugin reads) holds an address of the sites that names an object by its id where no reader of WordPress read it: it would be taken over unchanged and name another object on the live site, so the object is taken over by hand only.',
		),
		'*:unread_credential'          => array(
			'stage'  => 'Z8d',
			'reason' => 'A layer of the stored value (its text decoded, a data: address, base64, an image, a script of an image, a dropped value of JSON) holds the name of a credential with a value beside it that the credential check did not name: nothing of it is compared or packed, the object is taken over by hand only.',
		),
		'attachment:missing_file'      => array(
			'stage'  => 'Z8',
			'reason' => 'A file of the attachment\'s file list is not there. Upload the attachment anew by hand in the media library of the site that lacks the file, or check its folder in the uploads (SFTP), then make a new report.',
		),
		'attachment:uploads_by_code'   => array(
			'stage'  => 'Z8',
			'reason' => 'Code decides where the uploads lie (a filter on upload_dir or on the option upload_path, as offload plugins add, or a network of sites): the files are neither compared nor taken over. Use the media library of this site to upload the attachment by hand.',
		),
		'attachment:unsafe_path'       => array(
			'stage'  => 'Z8',
			'reason' => 'A path of the attachment\'s file list is not a plain relative path under the uploads, or a link or no regular file lies on the way. Check the folders of the uploads by hand (SFTP), or use the media library of this site to upload the attachment anew.',
		),
		// An attachment in a folder a file of the server guards on the staging
		// site and not here (Z8b, the media path after limit 12;
		// AB_MCP_Sync_Decision::guard_locks()).
		'attachment:guarded_folder'    => array(
			'stage'  => 'Z8',
			'reason' => 'The folder of the files of the attachment is guarded on the staging site by a file of the server (.htaccess, web.config or index.php), in it, in a folder above it or, for a folder other than a year folder, at the top of uploads, and this site does not hold the same file at that place; or the report cannot tell, as it has no environment of the staging site, that one did not list the folder whole, or the staging site runs a version of AlphaBridge MCP that names no such file outside the year folders (every folder other than a year folder then counts as guarded). Taken over, the files of the attachment would lie open here (the downloads of a shop, the entries of forms), so neither the attachment nor its files are taken over. First set up the guard of the folder on this site, the same file at the same place (let the plugin that owns the folder write it, or copy it by hand over SFTP); where the report had no environment, export it on the staging site with wp_site_export and purpose=env and pass it in environment; where the staging site runs an older version, update AlphaBridge MCP there and export its environment anew; then make a new report (wp_site_diff).',
		),
		'option:off_schema'            => array(
			'stage'  => 'Z8d',
			'reason' => 'The stored value of a core option does not keep the rule of its schema.',
		),
		// What the engines of the kinds post and term do not carry to their
		// end (branches 8, 9 and 9b; AB_MCP_Sync_Post_Writer, the term writer in Pro),
		// and the engines that follow for the other kinds.
		'post:other_kind'              => array(
			'stage'  => 'Z8',
			'reason' => 'A post type of another kind (an attachment, a menu item, the additional CSS) is written by the engine of its own kind, never by the engine of the kind post: plan it again from a fresh report.',
		),
		'post:in_trash'                => array(
			'stage'  => 'Z8d',
			'reason' => 'The staging object lies in the trash, a deletion on the staging site; no status stands in for a deletion, and deletions follow with their way back (as *:delete).',
		),
		'post:auto_draft'              => array(
			'stage'  => 'Z8',
			'reason' => 'An auto-draft (WordPress made it for the editor, nobody saved it, WordPress removes it after seven days) has no content: it is never taken over, by no stage.',
		),
		'post:status_rule'             => array(
			'stage'  => 'Z8d',
			'reason' => 'A status the engine of the kind post does not write (a status of a plugin, or one WordPress gives no post or page) waits for its field rule; the engine writes publish, future, draft, pending and private.',
		),
		'post:content_missing'         => array(
			'stage'  => 'Z8',
			'reason' => 'The package carries no whole content of the object (a row of it could not be read on the staging site), so nothing of it is written: make the inventory and the package again on the staging site.',
		),
		'post:lock_unread'             => array(
			'stage'  => 'Z8',
			'reason' => 'The canonical form of the object carries a lock this version does not read (the other site runs another version of AlphaBridge), so nothing of it is written: bring both sites to the same version.',
		),
		'post:type_unregistered'       => array(
			'stage'  => 'Z8',
			'reason' => 'The post type of the object is not registered on this site (the plugin or theme that registers it is not active here): activate it here, or take the object over by hand.',
		),
		'post:meta_rule'               => array(
			'stage'  => 'Z8d',
			'reason' => 'A meta value the metadata API cannot store byte for byte (a serialized value that is no array, or one serialize() would not give back as it is) waits for its field rule.',
		),
		'post:taxonomy_rule'           => array(
			'stage'  => 'Z8d',
			'reason' => 'A term of a taxonomy of a plugin or theme on the post waits for the classification of that taxonomy; the engine of the kind post sets category, post_tag, post_format, wp_pattern_category, wp_theme and wp_template_part_area. A term of wp_theme or wp_template_part_area whose name is not its slug waits for its field rule as well: WordPress reads the theme and the area by the name, the engine writes them by the slug.',
		),
		'post:meta_spelling'           => array(
			'stage'  => 'Z8d',
			'reason' => 'Two meta keys of the post that the database compares alike (Foo and foo under the collation of postmeta) wait for their field rule: update_metadata() and delete_metadata() write by the key and would change both.',
		),
		'post:term_order'              => array(
			'stage'  => 'Z8d',
			'reason' => 'A relationship with a term_order other than 0 (a plugin that sorts the terms), on the staging post or on the post of this site, waits for its field rule: wp_set_object_terms() makes every relationship anew with the order 0, so a step could not write the order of the staging site, and the way back could not give the order of this site back.',
		),
		'post:slug_collision'          => array(
			'stage'  => 'Z8',
			'reason' => 'WordPress would store another slug than the staging object has (another post of its type and parent holds it, a post in the trash holds it and would be renamed, a pending post of an account that may not publish it loses it, a published one without a slug gets one from its title): change the slug on the staging site, or pair the two objects first (wp_site_pairs).',
		),
		'post:sanitizer'               => array(
			'stage'  => 'Z8',
			'reason' => 'A field or meta value of the object changes in the sanitizing WordPress runs on a save (kses without unfiltered_html, sanitize_title(), sanitize_meta()), so the written object would not be the target: take it over with an account that may store unfiltered HTML, or by hand.',
		),
		'post:thumbnail'               => array(
			'stage'  => 'Z8',
			'reason' => 'The featured image names an attachment of this site that WordPress shows as no image, and set_post_thumbnail() would remove the featured image instead of setting it: check the attachment in the media library of this site.',
		),
		'post:menu_automatic'          => array(
			'stage'  => 'Z8',
			'reason' => 'A page of the top level is published or scheduled only while no menu of this site adds pages by itself (the automatic would add it, and the cron would publish a scheduled one); the confirmed choice is to take it over as draft, or the automatic is switched off in the menu.',
		),
		'post:home'                    => array(
			'stage'  => 'Z8',
			'reason' => 'The home page and the posts page of this site (Settings → Reading) stay published as long as they are that, so that visitors always find a page there. First take over the setting that names another page, in a run of its own (or choose another page there), then take this one over.',
		),
		'post:author_unknown'          => array(
			'stage'  => 'Z8',
			'reason' => 'The author of the staging object has no account of that login on this site; make the account, or take the object over by hand.',
		),
		'post:status_date'             => array(
			'stage'  => 'Z8',
			'reason' => 'WordPress would store another status than the staging site has (a scheduled date that passed, or one too close): set the date anew on the staging site.',
		),
		'post:reference_unmapped'      => array(
			'stage'  => 'Z8',
			'reason' => 'A reference of the object (its parent, a term, an id in its content, a template part it names by theme and slug) has no counterpart on this site: pair or create the target first.',
		),
		// The same rule at a meta field, on its own for the sentence that names the field.
		'post:field_unmapped'          => array(
			'stage'  => 'Z8',
			'reason' => 'A reference of the object (its parent, a term, an id in its content, a template part it names by theme and slug) has no counterpart on this site: pair or create the target first.',
		),
		'post:theme_mismatch'          => array(
			'stage'  => 'Z8',
			'reason' => 'A template, a template part or the global styles belong to a theme (the term of wp_theme) that is not the active theme of this site by that very name, or to none: WordPress finds them by the name of the active theme only, and a theme is never rewritten into another. Activate the same theme on both sites (a change of the theme is a phase of the code, Z8b), or take the object over by hand in the site editor.',
		),
		'post:navigation_fallback'     => array(
			'stage'  => 'Z8',
			'reason' => 'The navigation would change which navigation WordPress shows in a navigation block without a menu of its own (the most recently published one: a new one published after it, a date moved past it, a status that adds or takes away the latest), and a template or a post of this site shows such a block after the run. Give that block its menu (in the site editor, on the staging site as well), or make or publish the navigation by hand in the site editor of this site, where the change shows, or leave it out of the plan.',
		),
		'post:css_markup'              => array(
			'stage'  => 'Z8',
			'reason' => 'The custom CSS of the global styles holds a closing tag of STYLE (</style followed by a space, a slash or >), ends in a part of one, or is no text, which the site editor refuses to save, or the global styles are no JSON the check of their CSS reads (WordPress shows nothing of them then): change the styles on the staging site, where the site editor saves them anew as JSON.',
		),
		'post:page_template'           => array(
			'stage'  => 'Z8',
			'reason' => 'The template of the staging object (_wp_page_template) is not one the theme of this site offers for its type, so WordPress would store default instead: add the template to the theme of this site, or take the object over by hand.',
		),
		'term:taxonomy_rule'           => array(
			'stage'  => 'Z8d',
			'reason' => 'The engine of the kind term writes the terms of category, post_tag and wp_pattern_category, registered on this site, from a package with their content; a term of another taxonomy waits for its classification.',
		),
		'term:term_group'              => array(
			'stage'  => 'Z8d',
			'reason' => 'A term in a group of aliases (term_group other than 0) waits for its field rule: the group is an id of the site\'s own, which no pair maps.',
		),
		'term:parent'                  => array(
			'stage'  => 'Z8d',
			'reason' => 'The parent would close a loop of parents on this site (wp_update_term() would break it by changing the parent of other terms), or the taxonomy has no parents here: set the parents by hand in wp-admin.',
		),
		'term:slug_collision'          => array(
			'stage'  => 'Z8',
			'reason' => 'Another term of the taxonomy holds the slug on this site, or WordPress would store another one: change the slug on the staging site, or pair the two terms first (wp_site_pairs).',
		),
		'term:sanitizer'               => array(
			'stage'  => 'Z8',
			'reason' => 'A field or meta value of the term changes in the sanitizing WordPress runs on a save (the filters of term names and descriptions, kses without unfiltered_html, sanitize_meta()), or the slug is empty: take it over with an account that may store unfiltered HTML, or by hand.',
		),
		'term:reference_unmapped'      => array(
			'stage'  => 'Z8',
			'reason' => 'A reference of the term (its parent, an address in its name, description or meta) has no counterpart on this site: pair or create the target first.',
		),
		'term:meta_rule'               => array(
			'stage'  => 'Z8d',
			'reason' => 'A meta value of the term the metadata API cannot store byte for byte (a serialized value that is no array, or one serialize() would not give back as it is) waits for its field rule.',
		),
		'term:meta_spelling'           => array(
			'stage'  => 'Z8d',
			'reason' => 'Two meta keys of the term that the database compares alike (Foo and foo under the collation of termmeta) wait for their field rule: update_metadata() and delete_metadata() write by the key and would change both.',
		),
		// What the engines of the structure of a site (branch 11: menus and
		// their items, widget areas, the additional CSS, core options) do not
		// carry to their end (the writers of these kinds, in Pro).
		'menu:position_exchange'       => array(
			'stage'  => 'Z8d',
			'reason' => 'Two or more menus of the plan take each other\'s position (an exchange): the step of each would change another of them, whose step would then find it changed since the plan and leave a position empty, whatever their order. Plan one of them in a run of its own first and the others from a new report after it, or set the positions by hand under Appearance → Menus → Manage Locations.',
		),
		'menu:location_unregistered'   => array(
			'stage'  => 'Z8',
			'reason' => 'The menu is at a position the active theme of this site does not register: a position is written only where the theme registers it (as the menu screen offers them). Activate a theme that registers it, or set the position by hand under Appearance → Menus → Manage Locations.',
		),
		'menu:sanitizer'               => array(
			'stage'  => 'Z8',
			'reason' => 'WordPress would store another value for a field of the menu item than the staging site has (wp_update_nav_menu_item() with sanitize_key(), sanitize_html_class(), sanitize_url(), a title it stores as none where it is the title of the object, kses without unfiltered_html): change the item on the staging site, take it over with an account that may store unfiltered HTML, or by hand under Appearance → Menus.',
		),
		'menu:item_shape'              => array(
			'stage'  => 'Z8d',
			'reason' => 'The menu item is of a shape the core does not write through the menu screen (another status than publish or draft, no position, in no menu or in several, a type the core does not know, a meta field of the core twice or missing): it waits for its field rule.',
		),
		'menu:reference_unmapped'      => array(
			'stage'  => 'Z8',
			'reason' => 'A reference of the menu or of its item (its menu, its parent item, the post or term it links, an address with an id) has no counterpart on this site: pair or create the target first.',
		),
		'widget_area:create'           => array(
			'stage'  => 'Z8d',
			'reason' => 'The widget area is not on this site (no key of sidebars_widgets): it is not made by a run. Open Appearance → Widgets on this site once (the core adds the areas of the theme), then make a new report.',
		),
		'widget_area:widget_unregistered' => array(
			'stage'  => 'Z8',
			'reason' => 'A widget of the area is of a type that is not registered on this site (its update() cannot check its settings), is no widget with a number, or its row (widget_<base>) was not written by the widgets of WordPress: activate the plugin or theme that provides the widget, or take the area over by hand under Appearance → Widgets.',
		),
		'widget_area:sanitizer'        => array(
			'stage'  => 'Z8',
			'reason' => 'The update() of a widget or the filter widget_update_callback would store other settings than the staging site has (kses without unfiltered_html, a field the widget sanitizes otherwise here): take it over with an account that may store unfiltered HTML, or by hand under Appearance → Widgets.',
		),
		'widget_area:instance_unmapped' => array(
			'stage'  => 'Z8d',
			'reason' => 'An instance of the area was there at the base of the pair, and its counterpart on this site is not known by the pair (the lists of both sides did not name the same widgets in the same order when the area was paired) or is placed in another area here: align the pair anew (wp_site_pairs), or take the area over by hand under Appearance → Widgets.',
		),
		'widget_area:reference_unmapped' => array(
			'stage'  => 'Z8',
			'reason' => 'A reference in the settings of a widget (a post, a term, a menu, an address with an id) has no counterpart on this site: pair or create the target first.',
		),
		'custom_css:theme_mismatch'    => array(
			'stage'  => 'Z8b',
			'reason' => 'The Additional CSS belongs to a theme that is not the active theme of this site, or is active here in another version than on the staging site: the CSS is written only to the same theme in the same version (a change of the theme is a phase of the code). Bring both sites to the same theme and version, or change the CSS by hand in the Customizer.',
		),
		'custom_css:markup'            => array(
			'stage'  => 'Z8',
			'reason' => 'The Additional CSS holds a closing tag of STYLE or ends in a part of one (the Customizer refuses to save it, WP_Customize_Custom_CSS_Setting::validate()), or a filter or the sanitizing of a save would change it here: change the CSS on the staging site, or by hand in the Customizer.',
		),
		'custom_css:field_rule'        => array(
			'stage'  => 'Z8d',
			'reason' => 'The Additional CSS of the staging site has a part the engine does not write as it is (the source of a preprocessor in post_content_filtered, or another status than publish, which the core gives Additional CSS): it waits for its field rule.',
		),
		'custom_css:reference_unmapped' => array(
			'stage'  => 'Z8',
			'reason' => 'An address with an id in the Additional CSS (url() of an attachment) has no counterpart on this site: pair or create the target first.',
		),
		'option:create'                => array(
			'stage'  => 'Z8d',
			'reason' => 'The core option is not on this site: an option is changed, never made by a run (WordPress makes its core options as it is installed and updated).',
		),
		'option:sanitizer'             => array(
			'stage'  => 'Z8',
			'reason' => 'sanitize_option() of this site would store another value for the option than the staging site has: change the setting on the staging site, or by hand in wp-admin (Settings).',
		),
		'option:reference_unmapped'    => array(
			'stage'  => 'Z8',
			'reason' => 'The option names an object (a page, a category, the sticky posts, an address with an id) that has no counterpart on this site: pair or create the target first.',
		),
		'plugin_settings:stays'        => array(
			'stage'  => 'Z8',
			'reason' => 'Some settings of this plugin stay on the copy: those about search engines and web addresses. A copy is often hidden from search engines, and the live site must stay visible. If you want them on the live site too, set them there yourself, in the same plugin.',
		),
		'plugin_settings:version'      => array(
			'stage'  => 'Z8',
			'reason' => 'The settings of this plugin stay on the copy, because the plugin has another version there than on the live site.',
		),
		'plugin_settings:off'          => array(
			'stage'  => 'Z8',
			'reason' => 'The settings of this plugin stay on the copy, because the plugin does not run on the live site.',
		),
		'plugin_settings:create'       => array(
			'stage'  => 'Z8',
			'reason' => 'This plugin has not stored any settings on the live site yet.',
		),
		'plugin_settings:value'        => array(
			'stage'  => 'Z8',
			'reason' => 'A value does not have the form in which this plugin stores it on the live site, or it belongs to the copy alone, such as a folder on its server.',
		),
		'plugin_settings:reference_unmapped' => array(
			'stage'  => 'Z8',
			'reason' => 'The image of the logo is not on the live site, or another one is there.',
		),
		'plugin_settings:refresh'      => array(
			'stage'  => 'Z8',
			'reason' => 'This plugin could not renew the titles it keeps on the live site.',
		),
		'theme_mod:unregistered'       => array(
			'stage'  => 'Z8',
			'reason' => 'This setting could not be checked on this site: its theme did not offer it for this request. Set it by hand in the settings of the theme, usually under Appearance → Customize.',
		),
		'theme_mod:sanitizer'          => array(
			'stage'  => 'Z8',
			'reason' => 'This site would store another value for this setting than the staging site has. Set it by hand under Appearance → Customize.',
		),
		'theme_mod:reference_unmapped' => array(
			'stage'  => 'Z8',
			'reason' => 'This setting names an image or another object that has no counterpart on this site. Take that over first, or set it by hand under Appearance → Customize.',
		),
		'theme_mod:removed_here'       => array(
			'stage'  => 'Z8',
			'reason' => 'This setting was removed on this site after the copy was made, so it is not set again. Set it by hand under Appearance → Customize if you want it back.',
		),
		'theme_mod:version'            => array(
			'stage'  => 'Z8',
			'reason' => 'These settings of your theme stay on the copy, so the live site can look different. If something is missing on the live site, set it there yourself, under Appearance → Customize.',
		),
		'theme_mod:unoffered'          => array(
			'stage'  => 'Z8',
			'reason' => 'These settings of your theme stay on the copy, so the live site can look different. If something is missing on the live site, set it there yourself, under Appearance → Customize.',
		),
	);

	/** @var array<string,AB_MCP_Sync_Kind> The registered kinds, by name, in order of registration. */
	private static $kinds = array();

	/* --------------------------------------------------------- registry */

	/**
	 * Register the engine of a kind.
	 *
	 * @param AB_MCP_Sync_Kind $kind Engine.
	 * @return true|WP_Error
	 */
	public static function register( AB_MCP_Sync_Kind $kind ) {
		$name = $kind->kind();
		if ( ! is_string( $name ) || ! preg_match( '/^[a-z][a-z0-9_]{0,31}\z/', $name ) ) {
			return new WP_Error( 'ab_mcp_sync_kind_invalid', 'A kind needs a name of a-z, 0-9 and _ that starts with a letter, at most 32 characters. Use such a name.' );
		}
		if ( isset( self::$kinds[ $name ] ) ) {
			return new WP_Error( 'ab_mcp_sync_kind_duplicate', sprintf( 'The kind %s is registered already, and one kind has one engine. Use AB_MCP_Sync_Kinds::get() to reach it.', $name ), array( 'kind' => $name ) );
		}
		if ( ! is_int( $kind->phase() ) || ! isset( self::PHASES[ $kind->phase() ] ) ) {
			return new WP_Error( 'ab_mcp_sync_kind_phase', sprintf( 'The kind %s names no phase a kind writes in. Use 2 (code), 3 (registration) or 5 (contents).', $name ), array( 'kind' => $name ) );
		}
		$claimed = (array) $kind->responsibility();
		$owned   = array();
		foreach ( self::OWNERSHIP as $key => $entry ) {
			if ( $name !== $entry['kind'] ) {
				continue;
			}
			if ( isset( $entry['stage'] ) ) {
				if ( in_array( $key, $claimed, true ) ) {
					return new WP_Error(
						'ab_mcp_sync_kind_locked',
						sprintf( '%1$s is locked until %2$s: %3$s Use only the entries of the table without a stage.', $key, $entry['stage'], $entry['reason'] ),
						array(
							'kind'  => $name,
							'key'   => $key,
							'stage' => $entry['stage'],
						)
					);
				}
				continue;
			}
			$owned[] = $key;
		}
		sort( $claimed );
		sort( $owned );
		if ( array() === $owned || $claimed !== $owned ) {
			return new WP_Error(
				'ab_mcp_sync_kind_responsibility',
				sprintf( 'The kind %1$s must be responsible for exactly what AB_MCP_Sync_Kinds::OWNERSHIP gives it: %2$s. Use that list in responsibility().', $name, array() === $owned ? 'nothing it may take over in this version' : implode( ', ', $owned ) ),
				array(
					'kind'    => $name,
					'claimed' => $claimed,
					'owned'   => $owned,
				)
			);
		}
		self::$kinds[ $name ] = $kind;
		return true;
	}

	/**
	 * @param string $name Kind.
	 * @return AB_MCP_Sync_Kind|null
	 */
	public static function get( $name ) {
		return isset( self::$kinds[ $name ] ) ? self::$kinds[ $name ] : null;
	}

	/**
	 * The registered kinds by phase, within a phase in order of registration.
	 *
	 * @return AB_MCP_Sync_Kind[]
	 */
	public static function all() {
		$order = array_flip( array_keys( self::$kinds ) );
		$kinds = array_values( self::$kinds );
		usort(
			$kinds,
			static function ( $a, $b ) use ( $order ) {
				return array( $a->phase(), $order[ $a->kind() ] ) <=> array( $b->phase(), $order[ $b->kind() ] );
			}
		);
		return $kinds;
	}

	/**
	 * Forget every registered kind (a test, a fresh start of the registry).
	 */
	public static function reset() {
		self::$kinds = array();
	}

	/* ---------------------------------------------------- responsibility */

	/**
	 * @param string $post_type Post type.
	 * @return array The answer of answer().
	 */
	public static function post_type( $post_type ) {
		if ( AB_MCP_Sync_Exclusions::post_type( $post_type ) ) {
			return self::excluded( 'post_type:' . $post_type );
		}
		if ( ! isset( self::OWNERSHIP[ 'post_type:' . $post_type ] ) && AB_MCP_Sync_Types::goes( $post_type ) ) {
			return array( 'key' => 'post_type:' . $post_type ) + self::answer( 'post_type:page', 'post_type:*' );
		}
		// A form that is no object of its own here is of a type nobody knows (AB_MCP_Sync_Exclusions::owns_forms()).
		$unknown = ( isset( AB_MCP_Sync_Exclusions::FORM_META_KEYS[ $post_type ] ) && ! AB_MCP_Sync_Exclusions::owns_forms( $post_type ) ) || ( isset( AB_MCP_Sync_Popups::TYPES[ $post_type ] ) && ! AB_MCP_Sync_Popups::on() );
		return self::answer( 'post_type:' . ( $unknown ? '*' : $post_type ), 'post_type:*' );
	}

	/**
	 * @param string $taxonomy Taxonomy.
	 * @return array The answer of answer().
	 */
	public static function taxonomy( $taxonomy ) {
		if ( ! isset( self::OWNERSHIP[ 'taxonomy:' . $taxonomy ] ) && AB_MCP_Sync_Types::terms( $taxonomy ) ) {
			return array( 'key' => 'taxonomy:' . $taxonomy ) + self::answer( 'taxonomy:category', 'taxonomy:*' );
		}
		return self::answer( 'taxonomy:' . $taxonomy, 'taxonomy:*' );
	}

	/**
	 * @param string      $name   Option name, exactly as stored.
	 * @param string|null $prefix The table prefix of the site (for the
	 *                            roles); null: the one of $wpdb.
	 * @return array The answer of answer().
	 */
	public static function option( $name, $prefix = null ) {
		$name = (string) $name;
		if ( AB_MCP_Sync_Exclusions::option( $name ) ) {
			return self::excluded( 'option:' . $name );
		}
		if ( null === $prefix ) {
			$prefix = isset( $GLOBALS['wpdb'] ) && is_object( $GLOBALS['wpdb'] ) && isset( $GLOBALS['wpdb']->prefix ) ? (string) $GLOBALS['wpdb']->prefix : '';
		}
		if ( '' !== $prefix && $prefix . 'user_roles' === $name ) {
			return self::answer( 'option:{prefix}user_roles', 'option:*' );
		}
		if ( isset( self::OWNERSHIP[ 'option:' . $name ] ) ) {
			return self::answer( 'option:' . $name, 'option:*' );
		}
		if ( isset( self::THEME_ROWS[ $name ] ) ) {
			return self::answer( 'option:theme_mods_*', 'option:*' );
		}
		foreach ( array( 'widget_', 'theme_mods_' ) as $start ) {
			if ( 0 === strpos( $name, $start ) && strlen( $name ) > strlen( $start ) ) {
				return self::answer( 'option:' . $start . '*', 'option:*' );
			}
		}
		return self::answer( 'option:*', 'option:*' );
	}

	/**
	 * @param string $key Key in theme_mods_<stylesheet>.
	 * @return array The answer of answer().
	 */
	public static function theme_mod( $key ) {
		return self::answer( 'theme_mod:' . $key, 'theme_mod:*' );
	}

	/**
	 * @param string $ref Ref of the settings of a plugin (AB_MCP_Sync_Plugin_Settings).
	 * @return array The answer of answer().
	 */
	public static function plugin_settings( $ref ) {
		return self::answer( 'plugin_settings:' . $ref, 'plugin_settings:*' );
	}

	/**
	 * @param string $ref Ref of a bundle of translations (AB_MCP_Sync_Translations).
	 * @return array The answer of answer().
	 */
	public static function translations( $ref ) {
		return self::answer( 'translations:' . $ref, 'translations:*' );
	}

	/**
	 * Whether a key among the settings of a theme is none (THEME_NEVER).
	 *
	 * @param string|int $key Key.
	 * @return bool
	 */
	public static function theme_never( $key ) {
		$name = strtolower( (string) $key );
		return in_array( (string) $key, self::THEME_NEVER, true ) || array() !== array_filter( self::THEME_NEVER_IN, static fn( $word ) => false !== strpos( $name, $word ) );
	}

	/**
	 * The value of a setting of a theme without the fields that are none
	 * (theme_never()). Whoever writes a setting later keeps those of the
	 * site it writes to.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	public static function theme_kept( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$kept = array_filter( $value, static fn( $key ) => ! self::theme_never( $key ), ARRAY_FILTER_USE_KEY );
		return array_map( array( __CLASS__, 'theme_kept' ), $kept );
	}

	/**
	 * The ref of a setting of a theme, by the option that holds it, and of
	 * such an option as a whole (without a key): of theme_mods_<stylesheet>
	 * the stylesheet, of any other option its name with option: before it,
	 * which no folder of a theme is called. The one place of this form;
	 * theme_row_of() and theme_key_of() are its way back.
	 *
	 * @param string      $row The option.
	 * @param string|null $key The setting.
	 * @return string
	 */
	public static function theme_ref( $row, $key = null ) {
		$row = (string) $row;
		return ( 0 === strpos( $row, 'theme_mods_' ) ? substr( $row, strlen( 'theme_mods_' ) ) : 'option:' . $row ) . ( null === $key ? '' : '/' . $key );
	}

	/**
	 * The option that holds a setting of a theme, by its ref (theme_ref()).
	 *
	 * @param string $ref Ref.
	 * @return string
	 */
	public static function theme_row_of( $ref ) {
		$of = explode( '/', (string) $ref, 2 )[0];
		return 0 === strpos( $of, 'option:' ) ? substr( $of, strlen( 'option:' ) ) : 'theme_mods_' . $of;
	}

	/**
	 * The setting a ref of theme_ref() names; null for the option as a whole.
	 *
	 * @param string $ref Ref.
	 * @return string|null
	 */
	public static function theme_key_of( $ref ) {
		return explode( '/', (string) $ref, 2 )[1] ?? null;
	}

	/**
	 * @param string $area 'attachment' for the files of an attachment's
	 *                     file list (decision 26), anything else for others.
	 * @return array The answer of answer().
	 */
	public static function files( $area ) {
		return self::answer( 'files:' . $area, 'files:*' );
	}

	/**
	 * The part of the pair of a unit (Z8b, E2): which kind moves its base on
	 * (AB_MCP_Sync_Pairs::rebase()).
	 *
	 * @param string $asked The kind of the pair and the part, such as plugin:files.
	 * @return array The answer of answer().
	 */
	public static function part( $asked ) {
		return self::answer( 'part:' . $asked, 'part:*' );
	}

	/**
	 * The core of WordPress (Z8b, E18): never a kind.
	 *
	 * @param string $asked What of the core, such as files.
	 * @return array The answer of answer().
	 */
	public static function core( $asked ) {
		return self::answer( 'core:' . $asked, 'core:*' );
	}

	/**
	 * Whether Z8 locks an operation on a kind.
	 *
	 * @param string $kind Kind.
	 * @param string $op   Operation, such as delete.
	 * @return array|null 'key', 'stage', 'reason'; null when it is not locked.
	 */
	public static function lock( $kind, $op ) {
		foreach ( array( $kind . ':' . $op, '*:' . $op ) as $key ) {
			if ( isset( self::LOCKS[ $key ] ) ) {
				return array( 'key' => $key ) + self::LOCKS[ $key ];
			}
		}
		return null;
	}

	/**
	 * The entry of the table for a key, or for the rule of the others.
	 *
	 * @param string $key   Key.
	 * @param string $other Key of the rule for any other.
	 * @return array 'key', 'status' (z8, locked or fields), 'kind', 'art',
	 *               'stage' and 'reason' (null where none).
	 */
	private static function answer( $key, $other ) {
		$found = isset( self::OWNERSHIP[ $key ] ) ? $key : $other;
		$entry = self::OWNERSHIP[ $found ];
		$state = 'z8';
		if ( isset( $entry['stage'] ) ) {
			$state = 'locked';
		} elseif ( isset( $entry['fields'] ) ) {
			$state = 'fields';
		}
		return array(
			'key'    => $found,
			'status' => $state,
			'kind'   => $entry['kind'],
			'art'    => $entry['art'],
			'stage'  => isset( $entry['stage'] ) ? $entry['stage'] : null,
			'reason' => isset( $entry['reason'] ) ? $entry['reason'] : null,
		);
	}

	/**
	 * @param string $key What was asked.
	 * @return array The answer for an object of group B.
	 */
	private static function excluded( $key ) {
		return array(
			'key'    => $key,
			'status' => 'excluded',
			'kind'   => null,
			'art'    => 'B',
			'stage'  => null,
			'reason' => 'Data of the running site (group B): never compared, never taken over.',
		);
	}
}

// Which content types of other plugins go like a page (post_type()).
require_once __DIR__ . '/class-sync-types.php';
require_once __DIR__ . '/class-sync-popups.php';
