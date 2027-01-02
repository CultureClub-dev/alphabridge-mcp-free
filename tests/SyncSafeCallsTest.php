<?php
/**
 * The rule of includes/sync/, read from the code (Z8, decision 11): the
 * canonical form, the inventory and the checks read stored values only as
 * raw rows through $wpdb, and of WordPress they call only what has no
 * access to data, parsers and calculators. A gate in front of a reading
 * function is not tight: the function reads rows the gate did not check
 * (wp_upload_dir() the time zone through current_time()) and prefers the
 * options cache to the rows (alloptions), and maybe_unserialize() makes an
 * object of any class it finds there, running its __wakeup().
 *
 * So every call under includes/sync/ that is not one of PHP itself or of a
 * class declared there stands on ALLOWED, with the reason it reads no
 * stored value, or on EXCEPTIONS with its count and the reason: functions,
 * static methods (self:: and parent:: of a class that extends another of
 * this plugin as that class's), methods by name, constructors. Of PHP's
 * own functions only unserialize() is an exception. A text that names a
 * function of READING (a callback such as array_map( 'get_post', … )) fails
 * as well. ALLOWED is kept true in both directions: an entry no code calls
 * fails too.
 *
 * The integration suite measures the same with a class that counts its
 * __wakeup() (tests/integration/SyncSafeTest.php).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use PHPUnit\Framework\TestCase;

// testTheWriteSideOfAKindIsAClassOfTheTakeover() reads the writers of the
// registration the engine makes (AB_MCP_Sync_Writers::all()): loaded
// here, so the file runs on its own too (Z8b branch 2b, Behebung 1, C7).
require_once dirname( __DIR__ ) . '/includes/sync/class-sync-engine.php';

final class SyncSafeCallsTest extends TestCase {

	/**
	 * What the code under includes/sync/ may call, with the reason it reads
	 * no stored value: name => reason (functions), Class::method => reason,
	 * ->method => reason, new Class => reason.
	 */
	private const ALLOWED = array(
		// Functions of WordPress: parsers and calculators.
		'force_balance_tags'                   => 'Closes the tags of the text it is given, without a filter or an option (wp-includes/formatting.php).',
		'is_serialized'                        => 'Reads the text it is given (wp-includes/functions.php).',
		'is_wp_error'                          => 'instanceof WP_Error.',
		'wp_basename'                          => 'A string function (wp-includes/formatting.php).',
		'serialize_blocks'                     => 'Writes the blocks it is given.',
		'get_shortcode_regex'                  => 'With the tag names given, the pattern only; $shortcode_tags is not read.',
		'get_shortcode_atts_regex'             => 'The pattern only.',
		'shortcode_parse_atts'                 => 'Parses the text it is given (stripcslashes(), the pattern of get_shortcode_atts_regex()).',
		'has_filter'                           => 'Asks the hooks registered in this request, code, no stored value.',
		'get_post_status_object'               => 'The post statuses registered in this request, code, no stored value.',
		'is_multisite'                         => 'The constants MULTISITE and SUBDOMAIN_INSTALL.',
		'wp_using_ext_object_cache'            => 'The global this request set when it loaded object-cache.php (group U of the environment, branch 7).',
		// Static methods of this plugin outside includes/sync/.
		'AB_MCP_Builders::signatures'          => 'signatures.php and the filter ab_mcp_builder_signatures; no post and no option.',
		'AB_MCP_Builders::signature'           => 'One entry of signatures().',
		'AB_MCP_Builders::adapters'            => 'Makes the readers (shortcode profiles from files) and the filter ab_mcp_builder_adapters; asks no post.',
		'AB_MCP_Guidance::with_cause'          => 'Puts a fixed sentence behind the message it is given, in the language of the site; no stored value.',
		'AB_MCP_Redactor::extra_keys'          => 'The filter ab_mcp_redact_keys, names only.',
		'AB_MCP_Redactor::redacts_key'         => 'Compares a name with the lists of names.',
		'AB_MCP_Redactor::normalize_key'       => 'A string function over a name (accessToken, client-secret and API_KEY alike); no stored value.',
		'AB_MCP_Replace_Engine::encode'        => 'A string in one of the forms of the replace engine.',
		'AB_MCP_Replace_Engine::needles'       => 'The forms of a string.',
		'AB_MCP_Undo::option_row'              => 'SELECT option_name, autoload through $wpdb, never the value.',
		'AB_MCP_Undo_Meta::rows'               => 'SELECT of the meta rows through $wpdb, the stored bytes.',
		'AB_MCP_Undo_Widgets::row'             => 'SELECT of one option row through $wpdb, the stored bytes.',
		'AB_MCP_Option_Guard::real_option_name' => 'trim() and the two legacy names of the core.',
		'AB_MCP_Option_Guard::too_long_for_column' => 'Counts characters.',
		'AB_MCP_Option_Guard::has_invisible_chars' => 'A pattern over the name.',
		'AB_MCP_Option_Guard::is_blocked'      => 'Compares the name with the lists of names.',
		'AB_MCP_Option_Guard::folds_onto_blocked' => 'Compares the folded name with the lists (remove_accents() with the locale en_US given).',
		// Methods: $wpdb (raw rows), the HTML API, the block parser, WP_Error, the replace engine.
		'->prepare'                            => '$wpdb: escapes the query.',
		'->query'                              => '$wpdb: the raw rows.',
		'->get_results'                        => '$wpdb: the raw rows.',
		'->get_row'                            => '$wpdb: the raw row.',
		'->get_var'                            => '$wpdb: the raw value.',
		'->get_col'                            => '$wpdb: the raw column.',
		'->insert'                             => '$wpdb: a row of the takeover\'s own tables.',
		'->suppress_errors'                    => '$wpdb: the error output.',
		'->esc_like'                           => '$wpdb: escapes a LIKE pattern.',
		'->get_charset_collate'                => '$wpdb: the collation of the connection.',
		'->db_server_info'                     => '$wpdb: the version the database server of the connection names (group U of the environment, branch 7).',
		'->next_tag'                           => 'WP_HTML_Tag_Processor: parses the text it is given.',
		'->get_attribute'                      => 'WP_HTML_Tag_Processor.',
		'->set_attribute'                      => 'WP_HTML_Tag_Processor.',
		'->class_list'                         => 'WP_HTML_Tag_Processor.',
		'->set_bookmark'                       => 'WP_HTML_Tag_Processor.',
		'->release_bookmark'                   => 'WP_HTML_Tag_Processor.',
		'->get_updated_html'                   => 'WP_HTML_Tag_Processor.',
		'->get_tag'                            => 'WP_HTML_Tag_Processor.',
		'->get_attribute_names_with_prefix'    => 'WP_HTML_Tag_Processor.',
		'->next_token'                         => 'WP_HTML_Tag_Processor: parses the text it is given.',
		'->get_token_type'                     => 'WP_HTML_Tag_Processor.',
		'->is_tag_closer'                      => 'WP_HTML_Tag_Processor.',
		'->get_modifiable_text'                => 'WP_HTML_Tag_Processor.',
		'->get_comment_type'                   => 'WP_HTML_Tag_Processor.',
		'->has_self_closing_flag'              => 'WP_HTML_Tag_Processor.',
		'->paused_at_incomplete_token'         => 'WP_HTML_Tag_Processor.',
		'WP_HTML_Decoder::decode_attribute'    => 'The HTML API: decodes the text it is given as an attribute value.',
		'WP_HTML_Decoder::decode_text_node'    => 'The HTML API: decodes the text it is given as text.',
		'WP_MatchesMapRegex::apply'            => 'Puts the matches it is given into the query of a rewrite rule.',
		'->parse'                              => 'WP_Block_Parser: parses the text it is given.',
		'->get_error_code'                     => 'WP_Error.',
		'->get_error_message'                  => 'WP_Error.',
		'->get_error_data'                     => 'WP_Error.',
		'->carries_record'                     => 'AB_MCP_Replace_Engine: walks the serialized text without unserialize().',
		// The trust of the takeover (Z8, decisions 4 and 5): encoders, the
		// answer of another site, the answer of a route.
		'AB_MCP_Staging::normalize_url'        => 'A string function over the address it is given (wp_parse_url()); no stored value.',
		'wp_json_encode'                       => 'Encodes the data it is given.',
		'wp_remote_retrieve_body'              => 'The body of the answer it is given.',
		'wp_remote_retrieve_response_code'     => 'The status of the answer it is given.',
		'AB_MCP_Outbound::get_partner'         => 'Asks the other site over the network, tied to its checked addresses, on the port of its stored address; no stored value of this site.',
		'->hide_errors'                        => '$wpdb: no error shown while the private key of a staging site is written (AB_MCP_Sync_Key::store_secret()).',
		'->show_errors'                        => '$wpdb: errors shown again as before, afterwards.',
		'->header'                             => 'WP_REST_Response: a header of the answer.',
		'new WP_REST_Response'                 => 'An answer object.',
		// The packages of the takeover (Z8, decision 6): the protected store,
		// which reads its files and its own rows through $wpdb; the request
		// of the route; the account and the scheme of this request.
		'AB_MCP_Protected_Store::open'         => 'Opens a group in the folder of the store (its id and proof as raw rows through $wpdb).',
		'AB_MCP_Protected_Store::put'          => 'Writes one file of a group.',
		'AB_MCP_Protected_Store::get'          => 'Reads one file of a group against its SHA-256.',
		'AB_MCP_Protected_Store::groups'       => 'The sidecars of an area of the store.',
		'AB_MCP_Protected_Store::stock'        => 'The sidecars of an area of the store, only where it is read whole (a budget; Behebung 4 of Z8b branch 3).',
		'AB_MCP_Store_Inputs::read'            => 'The value it is given in the form of its row of the table of the inputs of the store (Behebung 4 of Z8b branch 3): the value or null.',
		'AB_MCP_Shape::field'                  => 'A field of the array it is given, or null.',
		'AB_MCP_Protected_Store::files'        => 'The files of a group, by name.',
		'AB_MCP_Protected_Store::remove'       => 'Removes a group of the store.',
		'AB_MCP_Protected_Store::make_room'    => 'Removes groups of the area in for a package the budgets refuse, by their sidecars and the ids of the open runs.',
		'AB_MCP_Protected_Store::unwritable'   => 'Reads the reason and the findings of a proof it is given; no stored value.',
		'AB_MCP_Protected_Store::close'        => 'Marks a group of the store as closed (its sidecar).',
		'AB_MCP_Store_Budget::unpack_refusal'  => 'Compares the counts it is given with the limits of unpacking (UNPACK); no stored value.',
		'AB_MCP_Outbound::public_addresses'    => 'Looks the host of this site up in the DNS (or the filter ab_mcp_outbound_addresses); no stored value.',
		'->get_route'                          => 'WP_REST_Request: the path of the request.',
		'->get_method'                         => 'WP_REST_Request: its method.',
		'->get_query_params'                   => 'WP_REST_Request: its query.',
		'->get_body_params'                    => 'WP_REST_Request: its form fields.',
		'->get_body'                           => 'WP_REST_Request: its body.',
		'add_filter'                           => 'Hooks a function into this request.',
		'get_current_user_id'                  => 'The account of this request, as the authentication set it.',
		'is_ssl'                               => 'Whether this request came over https ($_SERVER).',
		'wp_parse_url'                         => 'Parses the address it is given.',
		// Constructors.
		'new WP_Block_Parser'                  => 'The parser of the core, without the filter block_parser_class.',
		'new WP_Error'                         => 'An error object.',
		'new WeakMap'                          => 'The refusals of AB_MCP_Sync_Write in this request, by their error object; no stored value.',
		'new AB_MCP_Replace_Engine'            => 'Compiles its patterns.',
		'new stdClass'                         => 'Stands for a stored object, made without its class.',
	);

	/**
	 * The calls outside ALLOWED, with the reason: file => call => array( count, reason ).
	 */
	private const EXCEPTIONS = array(
		'class-sync-attachment-writer.php' => array(
			'__' => array( 111, 'the refusals of the writer, why a new file stays on this site (take_out()) and the notes of its parts and of its way back in the journal, in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 and 2). the refusals and the preview of wp_site_push, in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 and 2).' ),
			'_n' => array( 4, 'The same texts where a count decides the form: the refusals of the writer and the notes of its parts and of its way back in the journal, in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 and 2).' ),
			'AB_MCP_Builders::markup_meta_refusal' => array( 1, 'precheck(): a key of a page builder needs unfiltered_html, as for a post (the list of the signatures and the capability); no stored value.' ),
			'AB_MCP_Change_Lock::touch'            => array( 2, 'lay_files() and put(): the heartbeat of the lock after each file laid or replaced (Z8b branch 9).' ),
			'current_user_can'                     => array( 20, 'take_out(): the right to delete a new file of the library (delete_post), as wp-admin asks it; precheck(), write_part(), restore_right() and may_lay(): the rights of the account at the attachment (edit_post, upload_files for a new one and for the keys that name files, publish_posts for a private one, edit_others_posts), asked again right before a file is laid (Codex round 1 of branch 10, A5), and unfiltered_upload, which the core asks of a type it does not know (files_plan(), provide(), restore_files(), may_lay()) (decisions 26 and 28; branch 10). retire_saved(): edit_post and upload_files, asked again right before an old size goes into the backup (Z8b limit 9).' ),
			'get_allowed_mime_types'               => array( 5, 'files_plan(), provide(), restore_files(), may_lay() and content_check(): the types this account may upload, as _wp_handle_upload() checks a file (decision 26: «erlaubt für das ausführende Konto»), binding for a file the step lays or one no list of this attachment names; in restore_files() and content_check() only added to the types WordPress knows, never a limit (Codex round 3 of branch 10, B); the list of the core and its filter.' ),
			'get_gmt_from_date'                    => array( 1, 'target_of(): the UTC date WordPress derives where an attachment hands none over, for the target of the row.' ),
			'get_post_type_object'                 => array( 2, 'precheck() and may_lay(): the capabilities of the type attachment.' ),
			'get_temp_dir'                         => array( 1, 'provide(): the temporary folder of PHP for the copy of a file before it is laid (wp-includes/functions.php); no stored value compared.' ),
			'is_object_in_taxonomy'                => array( 1, 'precheck(): whether a taxonomy is registered for attachments here.' ),
			'remove_filter'                        => array( 2, 'content_check(): the filter of upload_mimes this one call adds, removed right after it (Codex round 2 of branch 10, B); take_out(): the filter wp_delete_file that spares the files that stay, for the one call that deletes; no stored value.' ),
			'sanitize_meta'                        => array( 1, 'precheck(): the sanitizer ahead of each written meta value (decision 17).' ),
			'sanitize_post'                        => array( 1, 'precheck(): the sanitizers ahead, as wp_insert_post() runs them (decision 17).' ),
			'taxonomy_exists'                      => array( 1, 'precheck(): whether a taxonomy is registered here.' ),
			'wp_check_filetype'                    => array( 5, 'files_plan(), may_lay() and restore_files(): the type of a file to lay by its name, for this account; of a file the list of this attachment here names already, and of one a value that goes back names, against every type WordPress knows; of the main file against the type of the attachment (decision 26); a calculation over the name and the list of types.' ),
			'wp_check_filetype_and_ext'            => array( 3, 'provide(), files_plan() and content_check(): the type of a file by its content, as _wp_handle_upload() checks an upload (decision 26: «Typ nach dem Inhalt»): of the temporary copy forward and of a file that lies here but no list of this attachment names, for this account; of a file the list of this attachment names, and of one a value that goes back names, against every type WordPress knows (Codex round 1 of branch 10, A4 and C; round 2, B and the decision of the lead).' ),
			'wp_delete_attachment'                 => array( 1, 'take_out(): a new file of the library a run made leaves this site on its way back, asked right before whether anything here uses it; whether it is gone is read from its rows, never from the answer.' ),
			'wp_delete_file'                       => array( 1, 'scraps(): a file a step laid for a new image whose entry it never made, as the server ended its request, still with the bytes it laid and named by no entry; whether it is gone is read from the disk, never from the answer.' ),
			'wp_get_current_user'                  => array( 5, 'files_plan(), provide(), restore_files(), may_lay() and content_check(): the account the types it may upload are asked for.' ),
			'wp_get_mime_types'                    => array( 3, 'files_plan(), content_check() and restore_files(): every type WordPress knows, together with the types upload_mimes gives the account besides, for a file the list of this attachment here names that the step does not write, and for one a value that goes back names (whether its content is what its name says; Codex rounds 2 and 3 of branch 10, B); the list of the core and its filter mime_types.' ),
			'wp_insert_attachment'                 => array( 1, 'write_row(): the way forward of a new attachment with its file, as an upload makes it (decisions 17 and 26).' ),
			'wp_mkdir_p'                           => array( 1, 'folder(): a missing folder under the uploads for a file to lay, one level under its checked parent at a time, each checked again (decision 26: «fehlende Ordner darunter mit wp_mkdir_p()»; Codex round 1 of branch 10, A1).' ),
			'wp_slash'                             => array( 3, 'precheck() and write_row(): the slashing wp_insert_post() expects.' ),
			'wp_update_post'                       => array( 1, 'write_row(): the way forward of the row of an attachment here (decision 17).' ),
		),
		// The fields of Advanced Custom Fields («klick-acf»): how ACF of this
		// site knows them, and the one exception to its no.
		'class-sync-acf.php' => array(
			'acf_get_field'     => array( 1, 'field(): the type and name of a field by its key, as the ACF of this site knows it; no stored value of a post.' ),
			'wp_strip_all_tags' => array( 1, 'label(): the label of a field for a sentence to a person, which ACF lets hold HTML; compared with nothing and never written.' ),
		),
		'class-sync-acf-right.php' => array(
			'AB_MCP_Staging_Gate::connection' => array( 1, 'person(): only a person at the click, never an assistant.' ),
			'acf_get_setting'                  => array( 1, 'person(): the capability ACF lets a person manage its field groups with.' ),
			'acf_is_pro'                       => array( 1, 'person(): only the free edition of ACF, the one measured.' ),
			'acf_map_post_meta_caps'           => array( 1, 'may(): the answer of ACF to any other question a filter asks within the second one; the capabilities it demands, no stored value.' ),
			'current_user_can'                 => array( 3, 'person() and may(): that capability, the right to the post, and what WordPress says to the operation without the answer of ACF to it.' ),
			'get_post_type'                    => array( 1, 'may(): only a post or page, never an attachment.' ),
			'map_meta_cap'                     => array( 2, 'may(): the capabilities WordPress demands with the answer of ACF and without it, compared; no stored value.' ),
		),
		'class-sync-db-kinds.php' => array(
			'__' => array( 1, 'the refusals and errors the tools wp_site_* pass on, in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 and 2).' ),
			'sanitize_title' => array( 1, 'AB_MCP_Sync_Kind_Custom_Css::theme_of(): the name WordPress gives the CSS post, made of the folder of its theme by the same call; both are read from their rows.' ),
			'wp_get_theme' => array( 1, 'AB_MCP_Sync_Kind_Custom_Css::post_form(): the version of the theme of the stylesheet from its files, packed with the CSS (decision 25), no stored value compared.' ),
		),
		'class-sync-backup.php' => array(
			'__' => array( 10, 'the refusals and errors the tools wp_site_* pass on, in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 and 2).' ),
			'AB_MCP_Store_Budget::bookings' => array( 1, 'fits(): the booking of the run, which a backup has to fit beside the backups the run holds (GitHub Codex round 6 on free#137).' ),
		),
		'class-sync-canon.php'  => array(
			'__' => array( 2, 'the refusals and errors the tools wp_site_* pass on, in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 and 2).' ),
			'unserialize' => array( 1, 'unserialized(): after carries_record() refused every object, enum, reference and record, with allowed_classes => false.' ),
			'AB_MCP_Staging::same_site' => array( 1, 'context(): whether an address of the two sites is one of this site, http:// and https:// alike; a comparison of the two addresses it is given, no stored value.' ),
		),
		// The trust of the takeover (Z8, decisions 4 and 5) reads no value it
		// compares: its own options, the record of the site and its address.
		'class-sync-anchor.php'   => array(
			'__' => array( 19, 'the refusals and errors the tools wp_site_* pass on, in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 and 2).' ),
			'AB_MCP_Staging::locked' => array( 2, 'confirm() and hold(): the anchor written under the lock of the staging copy, which its report holds while it changes pair and anchor (A3, A4); no value read.' ),
			'AB_MCP_Staging::record' => array( 5, 'partner(), stand(), pair_print() and alone_print(): the confirmed role and pair of this site, which the anchor belongs to; stand() of the record it read past every cache (H3, H5 of the confirmation); check_code(): a confirmed staging site takes no pairing code, and its sentence names its live site (K5); nothing written.' ),
			'AB_MCP_Staging::same_site' => array( 2, 'check_code(): a pairing code of this very site, and one for another live site, is refused before anything is written (K5); a comparison of two addresses, nothing read but home_url().' ),
			'AB_MCP_Staging::validate'  => array( 1, 'check_code(): the address of the staging site a pairing code names must be one save() stores (K5); a check of the values given, nothing read but home_url().' ),
			'AB_MCP_Staging::invalid'   => array( 1, 'check_code(): the refusal of save() for that address, as it comes (K5); no value read.' ),
			'get_option'             => array( 3, 'read(): the anchor, an option this class writes itself (OPTION); row_read() only without the classes of the takeover loaded (the unit tests of the page): the anchor and the settings as stored; retired_row() only without a database (the unit tests): the key ids it retired (OPTION_RETIRED), an option this class writes itself.' ),
			'maybe_serialize'        => array( 2, 'row_read() only without the classes of the takeover loaded (the unit tests of the page): the row as AB_MCP_Sync_Order::row_read() gives it; retired_row() only without a database (the unit tests): the row of OPTION_RETIRED as stored; nothing written.' ),
			'maybe_unserialize'      => array( 3, 'load(): the anchor as WordPress stored it, read past every cache (AB_MCP_Sync_Order::row_read()) for the change of A3; checked part by part as read() does (part()). stand(): the record of role and pair as stored, read once with the anchor for every check of a part (H3, H5 of the confirmation); retired_list(): the key ids it retired, read past every cache and filter (retired_row()), only a list of SHA-256 in hex counts; nothing written from them.' ),
			'update_option'          => array( 2, 'write() and retire(): those options, without autoload.' ),
			'delete_option'          => array( 1, 'forget(): removes it.' ),
			'home_url'               => array( 4, 'pair_print() and alone_print(): the own address of this site, which the print binds; addresses(): the one its content is read with; check_code(): the own address a pairing code must not name, and the live site it names must be (K5).' ),
		),
		'class-sync-key.php'      => array(
			'__' => array( 14, 'the refusals and errors the tools wp_site_* pass on, in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 and 2).' ),
			'AB_MCP_Staging::role' => array( 7, 'make(), replace(), sign(), mac(), answer(), missing(): only a confirmed staging site has a key; rest_key(): whether it is sure that this site is none (K1).' ),
			'AB_MCP_Staging::record' => array( 2, 'pairing_code(): the stored address of the live site, which the code names at its end (K5, M7); carried over by hand, compared on the live site only (AB_MCP_Sync_Anchor::check_code()); rest_key(): the role in the record read past every cache (AB_MCP_Sync_Anchor::stand()), for the code of its 404 alone (K1).' ),
			'get_option'           => array( 4, 'found(), secret() and mac_secret(): the key and the secret of its MACs, in the three options this class writes itself.' ),
			'update_option'        => array( 2, 'renew() and store_secret(): those three options, without autoload.' ),
			'delete_option'        => array( 3, 'forget(): removes them.' ),
			'home_url'             => array( 2, 'answer(): the own address the key names; rest_key(): the same beside the word that this site is no staging site (K1).' ),
		),
		// Whether WPForms runs here as Lite, whose forms are objects of their own (L4).
		'class-sync-exclusions.php' => array(
			'wpforms'  => array( 1, 'wpforms_lite(): the plugin itself, the object it made as it loaded; no stored value.' ),
			'->is_pro' => array( 1, 'wpforms_lite(): whether it is its paid version, which its files say; no stored value the takeover compares or hashes.' ),
		),
		// What the account that makes a package may read (decision 9): its
		// capabilities and the object as WordPress has it, never a value the
		// package compares.
		'class-sync-export-rights.php' => array(
			'current_user_can'          => array( 8, 'withheld(), post(), term(): the capabilities of the account that makes the package, per object.' ),
			'get_post'                  => array( 1, 'post(): the post whose rights are asked, for read_post, edit_post and whether it is publicly viewable.' ),
			'get_post_type_object'      => array( 1, 'post(): whether WordPress knows its type (no rule of its own otherwise).' ),
			'get_term'                  => array( 1, 'term(): the term whose rights are asked.' ),
			'is_post_publicly_viewable' => array( 1, 'post(): whether the post is public, else edit_post as well.' ),
			'is_taxonomy_viewable'      => array( 1, 'term(): whether its taxonomy is public, else edit_term.' ),
			'taxonomy_exists'           => array( 1, 'term(): whether WordPress knows its taxonomy.' ),
		),
		'class-sync-export.php'   => array(
			'__' => array( 45, 'the refusals and errors the tools wp_site_* pass on, in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 and 2).' ),
			'AB_MCP_Own_Files::own_file_refusal' => array( 1, 'code_unit(): AlphaBridge itself goes into no package of code, by the identity of its path (constants of the plugin, realpath() and stat()); no stored value (Z8b branch 4).' ),
			'$reader::checked_meta'  => array( 1, 'checked_content(): a meta row in the form its kind checked it, AB_MCP_Sync_Db_Kind::checked_meta() of the kind AB_MCP_Sync_Db_Kinds::for_pair() names (an instance of a widget unpacked from the text the content carries; no stored value read; Codex round 4 of branch 11, B).' ),
			'$reader::stored_column' => array( 1, 'checked_content(): whether a column of the row of the content is a value WordPress unpacks (the value of an option), AB_MCP_Sync_Db_Kind::stored_column() of the same kind, so the net reads it unpacked as the kind does (a constant answer by the name of the column; no stored value read; branch 11b).' ),
			'current_user_can'       => array( 1, 'refusal(): only an account with manage_options makes and reads packages (decision 9).' ),
			'AB_MCP_Site_Mode::is_full' => array( 2, 'refusal() and deliver(): only with write access on (the access level Full, decision 9); refusal() not for an order of the pair (make_for_pair()), deliver() asks AB_MCP_Sync_Order::gives() and only without that class (nothing marked) the switch alone.' ),
			'AB_MCP_Site_Mode::way_text' => array( 1, 'refusal(): the way to switch write access on.' ),
			'AB_MCP_Staging::role'   => array( 1, 'refusal(): only the confirmed staging site makes and gives out packages.' ),
			'AB_MCP_Staging::bind'   => array( 2, 'binding() and refusal(): the random value of the role and pair a package is bound to.' ),
			'AB_MCP_Staging::new_bind' => array( 1, 'refusal(): that value, made where the record has none.' ),
			'AB_MCP_Staging::record' => array( 3, 'refusal(), source() (of make(), make_objects() and make_media()) and binding(): the pair, whose production site a package is for, and the confirmations a package is bound to.' ),
			'home_url'               => array( 4, 'source() (make(), make_objects() and make_media(): the attachments read as the package of objects reads them, Codex round 1 of branch 10, A7): the own address and its domain, for the inventory; binding() and relay_refusal(): for the binding and whether it is public.' ),
		),
		// The import (Z8, branch 5; Codex, round 1 of branch 7, A2): the
		// connection a package is bound to, as a proposal and a report.
		'class-sync-import.php'   => array(
			'__' => array( 29, 'the refusals and errors the tools wp_site_* pass on, in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 and 2).' ),
			'AB_MCP_Staging_Gate::connection' => array( 1, 'connection(): the connection of the call (the hash of its token, or its account), which a package is bound to as the reports and proposals made from it; no value the takeover compares.' ),
		),
		'class-sync-manifest.php' => array(
			'__' => array( 23, 'the refusals and errors the tools wp_site_* pass on, in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 and 2).' ),
			'AB_MCP_Staging::record' => array( 1, 'sign(): the pair, whose production site a package is for.' ),
			'AB_MCP_Staging::role'   => array( 1, 'sign(): only the confirmed staging site signs.' ),
			'home_url'               => array( 2, 'sign() and verify(): the own address, as source and target exactly (decision 5).' ),
		),
		// The proposal of pairs (Z8, branch 6): the connection it is bound to
		// and the own address of the inventory, as the export reads its own.
		'class-sync-proposal.php' => array(
			'_n' => array( 1, 'step(): the progress of the environment of this site in a proposal of units (Z8b branch 2b): the same texts where a count decides the form, in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes.' ),
			'__' => array( 13, 'the refusals and errors the tools wp_site_* pass on and the result of a page of the proposal in next, in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 to 3).' ),
			'AB_MCP_Staging_Gate::connection' => array( 1, 'connection(): the connection of the call (the hash of its token, or its account), which a proposal and a confirmation are bound to (decision 15); no value the proposal compares.' ),
			'home_url'                        => array( 3, 'inventory_source(): the own address, for the inventory of this site with the addresses of both sites neutral, as the export reads its own; and with it alone, for the state of this site before its staging copy is made (AB_MCP_Sync_Start); live_lines_now(): its domain, for the mail addresses as the copy sends them.' ),
		),
		// The report (Z8, branch 6, part 2): the way of a refusal of the whole
		// call (decision 32), a text of the plugin and the address of its page.
		'class-sync-report.php' => array(
			'__' => array( 28, 'the reasons and steps of the refusals of wp_site_diff and the result of a page of the report in next, in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 to 3).' ),
			'_n' => array( 1, 'the progress of the environment: the same texts where a count decides the form, in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes (branch 13 text/z8, Codex round 2, B1).' ),
			'AB_MCP_Guidance::compose'      => array( 1, 'refusal(): the reason, the steps, the link and the handover of a refusal, in the language of the site (the locale and the bundled translation are read; branch 13 text/z8); no value the report compares.' ),
			'AB_MCP_Guidance::settings_url' => array( 1, 'refusal(): the address of the page «Staging» at an anchor (admin_url()); no value the report compares.' ),
			'admin_url'                     => array( 1, 'wordpress_refusal(): the address of the update of WordPress on this site, the link of the refusal where WordPress on the staging site is newer; no value the report compares.' ),
		),
		'class-sync-schema.php' => array(
			'__' => array( 2, 'the refusals and errors the tools wp_site_* pass on, in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 and 2).' ),
			'get_option'    => array( 2, 'maybe_upgrade() and status(): the version of the tables, a string this plugin writes itself and compares with VERSION; no value of a site the takeover compares.' ),
			'update_option' => array( 2, 'install(): writes that version (or that it failed).' ),
			'delete_option' => array( 1, 'uninstall: removes that version.' ),
			'dbDelta'       => array( 1, 'install(): makes the tables of the takeover.' ),
		),
		// The run (Z8, branch 8; decisions 17 to 20, 23 and 33): the engine
		// writes through the API of WordPress by design, and reads back from
		// the rows (AB_MCP_Sync_Rows) for every comparison; what it asks of
		// WordPress besides are the rights of the account, the lock, the store
		// and the probes of the check.
		'class-sync-plugin-settings.php' => array(
			'home_url' => array( 1, 'filled(): the address of this site, to tell whether a field of Rank Math holds only what its screen adds by itself; compared only, never written.' ),
		),
		'class-sync-refs.php'   => array(
			'home_url' => array( 1, 'upload_path(): the host of this site, to tell whether the uploads lie at its root; compared only, never written.' ),
			'AB_MCP_Own_Copy::state' => array( 1, 'leads_to_own_copy(): the order of the staging copy this site made of itself, for the name of its folder; read past every cache, nothing of it is written or shown.' ),
			'AB_MCP_Own_Copy_Arrive::is_partner' => array( 1, 'leads_to_own_copy(): whether the staging site is that copy, by the stored pair of this site; compared only.' ),
		),
		'class-sync-rows.php'   => array(
			'remove_filter' => array( 1, 'heard(): the look at the queries of the one call it hears, removed right after it; no stored value.' ),
		),
		'class-sync-run.php'    => array(
			'__' => array( 56, 'the refusals of the run (the lock, a fetching that holds its lock (H1 of «Holen»), an interrupted run and its two ways, a state that changed, a clock that gives no time), what stands for a value before cut from an answer, the note of a run closed without a stored period for its backups (Behebung 3 of Z8b branch 3), and the refusals a person reads on the page «Staging» after «Close as checked» or «Abort», in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 and 2). With the reader of the way back (review before H) the refusals of wrote() for a run and a step whose record does not read back, which code() and way_back() of the way back took from here. With part 3-1 of the lock for changes the step update_step() does not write because the row of the lock was not this request\'s own (lock_lost(), Z5) and the write asked for the own row without the state read (B2). With part 3-3 the run set_state() does not move because the row of the lock was not this request\'s own (lock_lost() for the run, Z6) and the write asked for the own row without a change of the state (B1). With 52d the close as checked not known to be written after a connection lost within it (not_sure(), closing()). With part 3 of «KI nur mit Pro» the way of an open run in Free and the way of the person for a closed run there (way()), and the refusal of a run that is not there without action=plan (unknown()).' ),
			'AB_MCP_Change_Lock::held'        => array( 4, 'under_lock(), settle(), update_step() and lock_fresh(): whether this request holds the lock of the write boundary (one lock per call, the decision of 07.11.2026 evening, Variante A).' ),
			'AB_MCP_Change_Lock::proof'       => array( 2, 'own_clause(): the condition that the row of the lock is this request\'s own, in the WHERE of the same command of update_step() (Z5); a prepared text, the row is not read. not_own(): the same condition asked alone after the database refused a write asked for the own row, whether the lock was lost (e1 of weg5); the row of the lock, which this plugin writes itself.' ),
			'AB_MCP_Change_Lock::release'     => array( 2, 'under_lock() and settle(): the lock of the write boundary given back at the end of the call, and after the decision of a reading call (decision 18; Variante A).' ),
			'AB_MCP_Change_Lock::take'        => array( 2, 'under_lock(): the lock of the write boundary for the whole call that can change a run; settle(): for the decision of a reading call where a step is begun (decision 18; Variante A).' ),
			'AB_MCP_Change_Lock::taken_over_at' => array( 2, 'time_of_day(): the time a lock left behind is taken over at, by the one rule of AB_MCP_Change_Lock (C1), from the value of its row as lock_since() read it, else from the clock; a calculation, no stored value read.' ),
			'AB_MCP_Staging_Gate::as_person'  => array( 1, 'stands_still(): whether the account of the page goes on with a way back as the person (the switch of the person, M4); it only asks owner_refusal(), no value the takeover compares, hashes or writes.' ),
			'AB_MCP_Staging_Gate::connection' => array( 1, 'connection(): the connection of the call, which a run is bound to (decision 15).' ),
			'get_option'                      => array( 1, 'lock_since(): the row of the lock of AB_MCP_Change_Lock, a time this plugin writes itself (decision 18); no value the takeover compares.' ),
			'AB_MCP_Protected_Store::backup_days' => array( 2, 'set_state(): the days a close keeps its backups (the filter of Pro), stored as keep_until at the close (decision 20; A7); close_admin(): the same days for the keep_until that close will store, to which the runs a way back takes back are raised before it is written (Codex on 5.2 of ohne-lizenz-wege, HOCH).' ),
		),
		'class-sync-guard.php'  => array(
			'__' => array( 2, 'the refusals and errors the tools wp_site_* pass on, in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 and 2).' ),
			'add_action'          => array( 1, 'arm(): rest_api_init, where the REST filters of every registered type are hooked (A1).' ),
			'delete_option'       => array( 2, 'end() and record(): removes the record of the boundary, an option this class writes itself.' ),
			'get_metadata_by_mid' => array( 2, 'meta_by_mid() and term_meta_by_mid(): the post or term a meta id belongs to, for the lock of the boundary by object (branch 9 for terms); no value compared.' ),
			'get_option'          => array( 5, 'begin(), end() and record(): the record of the boundary, an option this class writes itself; guarded() and mark(): the mark of a site that has had a run, an option this class writes itself (N3).' ),
			'get_post_types'      => array( 1, 'arm_rest(): the post types registered, for the REST filters (A1); no stored value.' ),
			'->get_param'         => array( 1, 'rest_term(): the id of the term a REST request writes, for the lock of the boundary (branch 9); a value of the request, no stored value.' ),
			'maybe_serialize'     => array( 1, 'stored(): the bytes update_option() stores for the value the step\'s own call is to write, to let only that into the row while the call runs (only(); Codex round 5 of branch 11, C1); a calculation, no stored value.' ),
			'maybe_unserialize'   => array( 1, 'holding(): the record of the boundary read afresh from its row (AB_MCP_Sync_Rows::option()), an option this class writes itself (A1).' ),
			'remove_filter'       => array( 1, 'only(): the filter pre_update_option it hooks for one call of the step\'s own, where the lock was not armed in this request, removed right after it; no stored value.' ),
			'update_option'       => array( 2, 'begin(): writes that record; mark(): writes that mark, autoloaded (N3).' ),
			'update_post_meta'    => array( 1, 'begin(): the edit lock _edit_lock of a covered post, so an editor sees it taken (decision 19); excluded from every comparison.' ),
		),
		'class-sync-said.php' => array(
			'__' => array( 321, 'text(): the reasons of the report, the locks of the environment among them, of the proposal of the pairs, the words and notes of the results and of the environment and the messages of AB_MCP_Outbound, said to a person in the language of the site where they are set into a refusal or a note or the copy of an answer (shown()); the stored English text is only the key, and the locale of the site and its bundled translation are read, no value the takeover compares or hashes (branch 13 text/z8, Codex rounds 2, 3 and 5; SyncSaidScanTest finds every such text).' ),
			'_x' => array( 8, 'kind(): the word of a kind of an object in a note of the journal, as the page «Staging» says it; the locale of the site and its bundled translation are read, no value the takeover compares or hashes (branch 13 text/z8, Codex round 2, B1).' ),
		),
		'class-sync-resources.php' => array(
			'wp_raise_memory_limit' => array( 1, 'raise(): the memory of this request, as WordPress asks for it on every page of wp-admin (G-5-52); no stored value.' ),
			'__' => array( 6, 'the refusals and errors the tools wp_site_* pass on, in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 and 2).' ),
			'AB_MCP_Protected_Store::root' => array( 1, 'measure(): the folder of the store, for the free space and the tempo of a write there (15.11).' ),
			'AB_MCP_Protected_Store::temp_file'   => array( 1, 'measure(): a temp file of the store in its area tmp/ for the tempo of a write (Z8b branch 3, Z37); a file, no stored value.' ),
			'AB_MCP_Protected_Store::write_file'  => array( 1, 'measure(): the write whose tempo is measured, through a temp file renamed into place (Z37); no stored value.' ),
			'AB_MCP_Protected_Store::delete_path' => array( 1, 'measure(): the temp file goes again through the one remover of the store (Z37); no stored value.' ),
		),
		'class-sync-post-writer.php' => array(
			'__' => array( 133, 'the refusals of the writer and the notes of its parts and of its way back in the journal, in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 and 2). the refusals and the preview of wp_site_push, in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 and 2). trash_out() and held(): why a new post or page of a run is not laid into the trash (what hangs on it, or an account that may not delete it: GitHub Codex on free#184, P2), or did not end there (T2-P4); moved() and stuck(): a part that no longer reads as its step wrote it, a sticky post (Codex on T2-P4).' ),
			'_n' => array( 4, 'The same texts where a count decides the form: the refusals of the writer and the notes of its parts and of its way back in the journal, in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 and 2).' ),
			'_truncate_post_slug'                      => array( 1, 'free_address(): the text before the number, shortened as wp_unique_post_slug() shortens it; reads nothing.' ),
			'AB_MCP_Builder_Caches::clear'             => array( 1, 'post_write(): the builder caches of the written post (decision 33).' ),
			'post_type_exists'                         => array( 1, 'lets_back(): whether the plugin of that type runs in this request; reads only.' ),
			'register_post_type'                       => array( 1, 'lets_back(): the type of an entry the way back takes out of the trash while the plugin of its type is off, for the rest of the one request and public to nobody; no stored value.' ),
			'remove_filter'                            => array( 4, 'keeping_revisions(): the filters wp_revisions_to_keep and wp_{$post_type}_revisions_to_keep of the one call that saves a post go again (Codex rounds 1 and 2 of branch 11, A3 and A7; every writer of the engine); write_draft(): the filter wp_insert_post_data of the one call that makes the draft of a new post goes again; at_times(): that filter of the one call that changes only the address of a page goes again.' ),
			'AB_MCP_Builders::markup_meta_refusal'     => array( 2, 'precheck() and restore_right(): a key of a page builder needs unfiltered_html, forward and on the way back, as the free meta writer and its undo ask it (the list of the signatures and the filter, and the capability; GitHub Codex round 1 on free#138, P2); no stored value.' ),
			'AB_MCP_Meta_Right::ask'                   => array( 3, 'ops_right(), meta_right() for a key only this site has, and meta_lock() for which lock a refusal gets: what WordPress says to one operation on a meta key at the post, a refusal by its default alone told apart from a rule (klick-felder-ohne-regel); rights, no stored value.' ),
			'AB_MCP_Meta_Right::has_rule'              => array( 2, 'new_meta_allowed(): whether anyone made a rule for a protected key of a new attachment, and whether the rule of a key of a new post says no to everyone; hooks of this request, no stored value.' ),
			'AB_MCP_Page_Cache::purge_posts'           => array( 1, 'post_write(): the page cache of the written post (decision 33).' ),
			'AB_MCP_Page_Cache::purge_site'            => array( 1, 'post_write(): the page cache of the whole site after a template, a template part, the global styles, a navigation or a reusable block, which any page may show (decision 33; branch 9b).' ),
			'AB_MCP_Tools_Content::saved_status'       => array( 2, 'precheck() and restore_row(): the status WordPress would store for the data handed over (decision 17); a calculation.' ),
			'AB_MCP_Tools_Content::status_date_refusal' => array( 2, 'precheck() and restore_row(): the refusals of the free writer for a status and date (decision 17); a calculation.' ),
			'acf_map_post_meta_caps'                   => array( 1, 'acf_keys(): what the ACF of this site says to a field of its own by its name, before a new post is made; the refusal of its rule, no stored value.' ),
			'add_metadata'                             => array( 1, 'write_meta(): the way forward of meta (decision 17).' ),
			'clean_post_cache'                         => array( 1, 'post_write(): the caches of the written post.' ),
			'current_user_can'                         => array( 11, 'may(): the rights of the account at a post or by its type, for precheck() (decision 17, step 4) and restore_right() alike, where its plugin says none of its own (a form of WPForms); precheck(): unfiltered_html, without which the texts of the fields of ACF are asked as the content is (klick-acf); ops_right(): edit_, add_ and delete_term_meta, those of a post through AB_MCP_Meta_Right::ask(), per key that differs, exactly the operations write_meta() makes (meta_ops()), through map_meta_cap at the object (decision 28; branch 9; Codex round 1, A2); slug_refusal(): whether the account may publish a pending post, without which WordPress drops its slug; term_right(): the right of a taxonomy to assign its terms, assign_term for each term, the right to make a term for a slug this site has no term of; restore_right(): the same rights asked again right before a part goes back on the way back, edit_post first for every part (GitHub Codex round 2 on free#137; Codex round 18); trash_out(): delete_post, asked before anything is kept and before wp_trash_post(), which asks no right (GitHub Codex on free#184, P2). And delete_post, where the way back lays a post into the trash again that a step brought out of it (L1-5c).' ),
			'delete_post_thumbnail'                    => array( 1, 'write_thumbnail(): the featured image removed through the core\'s own API (decision 28).' ),
			'delete_metadata'                          => array( 1, 'write_meta(): the way forward of meta.' ),
			'get_block_file_template'                  => array( 1, 'parts_refusal(): whether the active theme has a template part a content names by theme and slug as a file, as render_block_core_template_part() asks it (branch 9b); a file of the theme, no stored value compared.' ),
			'get_gmt_from_date'                        => array( 1, 'prepare(): the UTC date WordPress derives where a published post hands none over, for the target of the row.' ),
			'get_option'                               => array( 2, 'with_row(): the default category wp_insert_post() gives a new post with the row (the ownership rule, Codex round 3); read to know what the row call was to write, not compared to the staging site. piece_form(): the same default category in the target form of a new post a run of one piece leaves without a category (T2-P2a), what the row call gives it; read, never written.' ),
			'get_post_type_object'                     => array( 4, 'precheck(), may(), slug_refusal() and restore_right(): the capabilities of the type.' ),
			'get_taxonomy'                             => array( 1, 'term_right(): the capabilities of the taxonomy (assign_terms, edit_terms), as the rights ask them; no stored value compared (GitHub Codex round 2 on free#137).' ),
			'is_object_in_taxonomy'                    => array( 1, 'precheck(): whether a taxonomy is one of the type of an entry of a content type of its own here; no stored value.' ),
			'get_stylesheet'                           => array( 3, 'parts_refusal(), order_refs() and resolves_here(): the active theme as the core reads it for templates and template parts (get_block_template(), render_block_core_template_part()); asked of the target and the order, never compared with the staging site (branch 9b; the checks of the theme of an object are in Pro since Zweig 7 of the move).' ),
			'get_term_by'                              => array( 1, 'term_right(): the id of the term of this site a slug names (post_format, and the taxonomies of the identity a subclass adds), for assign_term through map_meta_cap; asked of the rights, never compared with the staging site (decision 28; GitHub Codex round 2 on free#137).' ),
			'get_user_by'                              => array( 1, 'user_by_login(): the account of this site an author is written as (decision 25).' ),
			'is_protected_meta'                        => array( 2, 'new_meta_allowed(): whether a key of a new object of another kind is protected (decision 28; branch 9); rank_math_right(): whether Rank Math is set up, which then calls its keys protected.' ),
			'maybe_serialize'                          => array( 1, 'db_form(): the bytes WordPress stores for what sanitize_meta() gives back, as update_metadata() serializes it (Codex round 1 on branch 9, B3); a calculation, no stored value.' ),
			'sanitize_meta'                            => array( 1, 'precheck(): the sanitizer ahead of each written meta value, as update_metadata() runs it (decision 17; branch 9).' ),
			'sanitize_post'                            => array( 2, 'sanitizer_changes(), for precheck() and with_text(): the sanitizers ahead, as wp_insert_post() runs them (decision 17); with_text(): the text of a page of Elementor as WordPress stores it.' ),
			'sanitize_title'                           => array( 2, 'slug_refusal(): the slug as wp_insert_post() makes it, in the old sanitizing for an update and the new one (branch 9); a string function with its filters.' ),
			'set_post_thumbnail'                       => array( 1, 'write_thumbnail(): the featured image through the core\'s own API (decision 28).' ),
			'taxonomy_exists'                          => array( 2, 'precheck() and restore_right(): whether a taxonomy is registered here.' ),
			'update_metadata'                          => array( 1, 'write_meta(): the way forward of meta.' ),
			'validate_file'                            => array( 1, 'parts_refusal(): whether a slug of a template part names a file at all, as render_block_core_template_part() asks it before it reads the file (branch 9b); a string function.' ),
			'wp_cache_delete'                          => array( 4, 'post_write() and restore_meta(): the caches of the written post and its meta.' ),
			'wp_get_theme'                             => array( 1, 'template_offered(): the theme of this site, for the templates it offers (B7), asked by precheck() and resolves_here(); no stored value compared.' ),
			'->get_page_templates'                     => array( 1, 'template_offered(): whether the theme offers the template page_template names, as wp_insert_post() checks it (decisions 17 and 28; B7), for precheck() and for the order of the plan (resolves_here()).' ),
			'wp_get_attachment_image'                  => array( 1, 'shows_image(), for precheck() here and of the attachments: whether WordPress shows the attachment of the featured image, or the poster of an audio or a video, as an image, as set_post_thumbnail() asks it before it keeps the id (decision 28; branch 9).' ),
			'wp_insert_post'                           => array( 1, 'write_row(): the way forward of a new post (decision 17).' ),
			'wp_set_object_terms'                      => array( 2, 'write_terms() and restore_terms(): the way forward and back of terms (decisions 17 and 23).' ),
			'wp_trash_post'                            => array( 1, 'AB_MCP_Sync_Post_Trash_Calls::trash(): a new post or page of a run into the trash on its way back, asked by trash_out() only right after EMPTY_TRASH_DAYS was read true (T2-P4, decision 3C); the status is read back from the rows, never from its answer.' ),
			'wp_unslash'                               => array( 1, 'with_text(): the text of a page of Elementor back from the slashing sanitize_post() expects; a string function.' ),
			'wp_slash'                                 => array( 12, 'precheck(), with_text(), write_row(), write_draft(), write_meta(), restore_row(): the slashing wp_insert_post() and the metadata API expect; in write_meta() the key as well as the value, since the metadata API unslashes both (GitHub Codex round 1 on free#137). And the address of a post that comes out of the trash or goes into it, in the filter of its row (L1-5c).' ),
			'wp_unique_post_slug'                      => array( 2, 'slug_refusal(): the slug WordPress would store, read before anything is written, and slug_free(), the same where a row says that it is taken, with the filters of the core and the plugins (branch 9).' ),
			'wp_update_post'                           => array( 2, 'write_row() and restore_row(): the way forward and back of the row (decisions 17 and 23).' ),
		),
		// Elementor itself, asked by the site a page goes to right before it is written, and by both how it runs there (here()).
		'class-sync-decision.php' => array(
			'is_object_in_taxonomy' => array( 1, 'own_categories(): whether a taxonomy is one of the type of an entry here, as registered in this request; no stored value.' ),
		),
		'class-sync-elementor.php' => array(
			'->get_element'              => array( 1, 'lacking(): whether Elementor has an element on this site; no stored value compared.' ),
			'->get_features'             => array( 1, 'switched_off(): whether Elementor knows the container or the elements of Elementor 4 as a feature, for the sentence of a page that stays; nothing compared.' ),
			'->is_feature_active'        => array( 1, 'switched_off(): whether that feature is on.' ),
			'->get_controls'             => array( 1, 'preset(): the default of a setting of the site kit, asked of Elementor on each site; both compare only where their versions are the same, and one Elementor does not know counts as stored.' ),
			'AB_MCP_Builders::markup_meta_refusal' => array( 1, 'apart(): whether the account may store unfiltered HTML, asked as the writer asks it.' ),
			'AB_MCP_Staging::record'     => array( 1, 'design(): the address of the other site, neutral in the settings of the site kit.' ),
			'home_url'                   => array( 1, 'design(): the own address, neutral there as well.' ),
			'->get_plain_text_from_data' => array( 1, 'text_here(): the text Elementor keeps of a page in post_content, made from the tree the step writes; written with the row and read back, never compared with the copy.' ),
		),
		'class-sync-engine.php' => array(
			'AB_MCP_Builder_Caches::clear'    => array( 1, 'emptied(): what Elementor made of a page the step wrote or put back (decision 33).' ),
			'__' => array( 218, 'the steps the check before the first write lets stay, each with its reason or the step it waits for (leave()); why a menu does not go with its items (with_changed()); the journal of a run (the message and the findings of a step, the notes of its parts, why a part does not go back; a step remove and its way back, Z8b limit 10, with why the writer is not asked to take an object out and a way back that stays open, Codex on F6/F7), the sentence of next that says how many steps of files a call ran (more_files(), Z8b limit 14) and the refusals of wp_site_push and wp_site_revert, in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 and 2). The way back of a font whose files are not at their place names them and the way back of the run of the code (Prüfstelle 2 Pro, 1). The way back of a new post or page of a run laid into the trash, and why its writer did not end there (trash_said(), take_out(); T2-P4). The refusal of abort for a run that is not open in Free, without a way back the assistant begins (abort(), part 3 of «KI nur mit Pro»). A page of this site laid into its trash as it is in that of the staging site: done, not done, or unclear with why (boundary_out(), trashed(); L1-1); a page of this site that got another address, so that the page after it can have the one it had.' ),
			'_n' => array( 17, 'The same texts where a count decides the form: the journal of a run (the message and the findings of a step, the notes of its parts, why a part does not go back) and the refusals of wp_site_push and wp_site_revert, in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 and 2); with G3 of GitHub Codex on #155 the sentence that closes a run of the code (closing()); with T4-9 of branch 4 of the move the sentence on the steps a way back left out (left_out_note()); with T5 of Zweig 7 the sentence on the written objects phase 7 skipped (skipped_note()).' ),
			'AB_MCP_Change_Lock::touch'       => array( 4, 'boundary(), trashed() (after the entrance laid a page into the trash; L1-1), write_parts() (the parts read back as written) and put_back() (each part put back, within the boundary and on the way back; B8): the heartbeat of the lock.' ),
			'AB_MCP_Page_Cache::purge_site'  => array( 1, 'files_purged(): the page caches of the whole site once at the end of phase 7 or of a way back where a step changed files of the uploads (GM-9-1, the steering 13.12. 21:50); the call reads no stored value the takeover compares.' ),
			'AB_MCP_Transfer_Held::refused'   => array( 1, 'of_piece(): whether the code of a refusal within a step is a rule of its piece alone, from the fixed lists of that class; it reads the error handed to it, no stored value.' ),
			'AB_MCP_Transfer_All::visitor'    => array( 1, 'run_check(): the status of the front page an earlier run of the same chain kept; a number of the journal of this plugin.' ),
			'AB_MCP_Php_Probe::run'           => array( 3, 'run_verify(): the PHP probe of the site (decision 33); asked_again(): once more the pages that answered with an error of the server without a sign of WordPress; broken(): right after a swap the pages that ran through before it. All read only what the pages answer.' ),
			'AB_MCP_Php_Probe::verdict'       => array( 1, 'asked_again(): the result of these answers together; it reads the rows handed to it, no stored value.' ),
			'AB_MCP_Php_Probe::names_error'   => array( 1, 'sample_asked(): whether WordPress or PHP says itself that the published page ended in an error; it reads the body handed to it, no stored value.' ),
			'AB_MCP_Protected_Store::available' => array( 1, 'run_check(): whether the store is proved (decision 7: no run without it).' ),
			'AB_MCP_Protected_Store::cleanup' => array( 3, 'abort(), run_verify() and close_revert(): the retention of the backups after a close (decision 20).' ),
			'AB_MCP_Protected_Store::refusal' => array( 1, 'run_check(): why the store is not proved.' ),
			'AB_MCP_Store_Budget::book'       => array( 1, 'run_check(): the booking of the run (decision 8).' ),
			'AB_MCP_Store_Budget::release'    => array( 4, 'abort(), run_verify(), close_revert() and abort_at(): the booking given back.' ),
			'clean_term_cache'                => array( 1, 'run_post(): the term caches after the run (decision 33).' ),
			'do_action'                       => array( 1, 'the end of the file: the action ab_mcp_sync_writers, at which another plugin registers its writers after this plugin\'s own; the call reads no stored value, its callbacks are that plugin\'s code.' ),
			'esc_html'                        => array( 2, 'sample_finding(): the title of the written object as the page shows it, the expected string of decision 33 (B4); the title comes from the journal, no stored value.' ),
			'get_permalink'                   => array( 1, 'run_verify(): the address of a published object for the sample of decision 33; no value compared.' ),
			'home_url'                        => array( 2, 'context(): the own address, as the export reads its own; run_check(): the front page as a visitor gets it before the first write, only its status.' ),
			'is_post_type_viewable'           => array( 1, 'viewable(): whether the type of a written object has a page of its own for the sample of decision 33 (a template, a navigation and the other types of branch 9b have none); the types registered in this request.' ),
			'wp_remote_get'                   => array( 1, 'probe(): the sample of a published object answering 200 with its title (decision 33).' ),
			'wptexturize'                     => array( 1, 'sample_finding(): the title as a theme shows it texturized (B4); a calculation on the journal\'s title.' ),
			'taxonomy_exists' => array( 1, 'writer_of(): whether the taxonomy of a term of a content type of its own is registered here; without it the way back waits.' ),
		),
		// The run of an assistant only with Pro (part 1 of «KI nur mit Pro»).
		'class-sync-ai-run.php' => array(
			'apply_filters'                   => array( 1, 'allowed(): the edition of AlphaBridge (ab_mcp_site_edition), read fail closed as AB_MCP_Option_Guard::edition_has() reads it; it decides whether a run of an assistant begins or takes a step, no value the takeover compares, hashes or writes.' ),
			'AB_MCP_Staging_Gate::connection' => array( 1, 'holds(): the kind of the connection of the call, so that the person (the switch of the person) is never held, only a token or the WordPress abilities adapter; no value the takeover compares or writes.' ),
			'AB_MCP_Guidance::compose'        => array( 4, 'refusal() and new_way_back(): the reason, the steps, the link and the closing sentence of the three refusals (begin, stands, back); no_key(): the way of the person and the link where no key is confirmed; in the language of the site; no value the takeover compares.' ),
			'AB_MCP_Guidance::settings_url'   => array( 5, 'refusal() and person_open() (a takeover and a way back of the person): the address of the section «Takeover» of the page «Staging» where a run is named; refusal() for a new run: the page itself, with «Put this state live» at its top; no_key(): the place where the key is confirmed (admin_url()); no value the takeover compares.' ),
			'AB_MCP_Staging::role'            => array( 1, 'no_key(): whether this site is confirmed as the staging site, so that the way without a key names the live site; no value the takeover compares or writes.' ),
			'__'                              => array( 21, 'refusal(), no_key(), way_of_pairs(), new_way_back(), own_open(), back(), pairs_back(), not_interrupted(), pro_back(), closing() and person_open() (part 3, the way of a run of the person; a way back of the person, H1): the three refusals of the edition with their ways and the ways of the person for the pairs of a run in Free (part 2, the way back), in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes.' ),
		),
		'class-sync-push.php'   => array(
			'__' => array( 87, 'the refusals and the preview of wp_site_push (with the call of its next page and its first page anew where the plan changed, Z8b limit 8; a font removed on staging, Z8b limit 10, not as the base of its pair, Codex on F6/F7), in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 and 2). With part F1 of Z8b branch 6 the two refusals of uninstall (selection_of()). The refusal of a token whose plugin or theme chosen with staging_wins wrote into its folder since the preview (chosen_changed(), Behebung P5, 7). The lock of an image of a piece without its file, in the words of the check (piece_media(), T2-P2c). The three refusals of the entrance of the person: not from its form or without the switch of the person (person_only()), a plan of the code (plan_for_person()), and a form whose plan changed since the page showed it (begin_for_person(), T1-P1b). A piece that creates an object of the staging site with a pair here already (form_state(), Behebung T1-P1). A piece whose plan has its run open already, named with that run and the way on in the two sentences the tool and the page give for it (has_its_run(), closing fix of T1). The two refusals of the entrance by the report alone: an entry that is no piece of its own, and an object the report keeps apart for want of a writer that this site writes since the report (not_for_person(), 1E P2). The five refusals of the choice of the staging version (P2a of «Paaren»): a choice other than staging, an entry not decidable (choice_of()), a piece no longer as the report compared it (not_as_compared()), and the two of a choice kept after the confirmation of its pair (chosen_pair()). In Free the status without an open run names the way of the person (overview(); part 3 of «KI nur mit Pro»); the refusal without a confirmed key takes it from AB_MCP_Sync_AI_Run::no_key(). An entry for the trash that names no pair or no object here (trash_out(); L1-1); one that names no pair or no object here for the step that gives a page another address (address_item()).' ),
			'AB_MCP_Guidance::settings_url' => array( 1, 'overview(): in Free the address of the page «Staging», with «Put this state live» at its top, where no run is open (admin_url(); part 3 of «KI nur mit Pro»); no value the takeover compares.' ),
			'get_post_meta' => array( 1, 'the file of the featured image a takeover of the choice of the staging version sets or replaces, for the list of what it writes on this site before the click (featured(), P2a of «Paaren»); reads only.' ),
			'get_term'      => array( 1, 'the name of a term a takeover of the choice of the staging version adds or removes, for the same list (terms_moved(), P2a of «Paaren»); reads only.' ),
			'_n' => array( 1, 'plan(): the same texts where a count decides the form, in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes (branch 13 text/z8, Codex round 2, B1).' ),
			'_x' => array( 1, 'preview(): the word compared for the environment of the report, in the language of the site: the person sees the preview (AB_MCP_Confirm_Token); no value the takeover compares or hashes (branch 13 text/z8, Codex round 2, B1).' ),
			'AB_MCP_Protected_Store::bind' => array( 1, 'bind_package(): the packages of objects bound to the run, kept while it is not closed.' ),
			'AB_MCP_Staging_Gate::connection' => array( 1, 'person_plan() (plan_for_person(), begin_for_person()): whether the switch of the person is open for this call (the kind of its connection), so that the entrance of the person plans and begins nothing for the same account over the tool or the WordPress adapter (T1-P1b); no value the takeover compares or writes.' ),
			'AB_MCP_Confirm_Token::passed'   => array( 1, 'confirmed(): whether the token of wp_site_push passed its check in this request against this very plan, where it chose staging_wins for a plugin or theme in conflict (Z8b limit 13, after Codex on F2); reads a record of this request, writes nothing.' ),
			'AB_MCP_Confirm_Token::mismatch' => array( 1, 'confirmed(): the refusal of a token that does not match, with its way, where that check did not pass; makes a WP_Error, reads and writes nothing.' ),
			'get_transient'                  => array( 1, 'chosen_changed(): the hashes of the files here of the units chosen with staging_wins as the preview of this user and these arguments showed them (keep_shown()), only to name the unit in the refusal of a token that does not match; nothing is planned, compared for a write or written from it, and without it the refusal of a token that does not match stands (Behebung P5, 7).' ),
			'set_transient'                  => array( 1, 'keep_shown(): keeps those hashes for ten minutes, the life of a token, from the preview of wp_site_push; no value of the site, nothing the takeover writes or hashes (Behebung P5, 7).' ),
			'wp_get_post_parent_id'          => array( 1, 'faces_first(): the font family of a font face the run takes out, its parent here, so that the step of the family comes after the step of the face (Z8b limit 10, Codex at the end of the Free bundle); it orders the steps and binds nothing: each step reads its object under the lock anew and against the hash of its plan.' ),
		),
		'class-sync-pairs-tool.php' => array(
			'__' => array( 48, 'the refusals and the preview of wp_site_pairs and of «Discard» on the page «Staging», in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 and 2).' ),
			'_n' => array( 2, 'The same texts where a count decides the form: the refusals of wp_site_pairs and of «Discard» on the page «Staging», in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 and 2).' ),
		),
		'class-sync-revert.php' => array(
			'__' => array( 64, 'the refusals and the preview of wp_site_revert (three where only a plugin is off), and why a menu goes again (begun_again()) (with the limit of a font the run took out, Z8b limit 10, and the limit of the trash, T2-P4) and of «Undo this change» on the page «Staging», in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 and 2). With part E of the rest the refusal of a run of the code where the one entrance of its way back is not loaded (code()), and with its Behebung after the skeptic E1 the refusal of a run whose record does not read back, at the same place (code(), fail closed); that refusal and the one of a journal that does not read back went to the one reader (AB_MCP_Sync_Run::wrote()), and way_back() adds the way of the other steps to the refusal of a step (review before H). With part 5.2 of ohne-lizenz-wege no_code() adds «Close as checked» where the one decision of the close without the entrance (AB_MCP_Sync_Run::admin_close()) says the run asked is closed so (42). With part F1 of Z8b branch 6 way_back() refuses accept that is no list of seqs (VB-4). With part 3 of «KI nur mit Pro» the texts in Free that name the way of the person instead of a new way back (no_way_running(), left_text(), plan()). leave_out() names the run whose way back takes no step in the words call() has for it (the Undo of «Put this state live»).' ),
			'_n' => array( 4, 'The same texts where a count decides the form: the refusals of wp_site_revert and of «Undo this change» on the page «Staging», in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 and 2).' ),
			'AB_MCP_Protected_Store::named_by_swap' => array( 1, 'code(): the folder of the marks of the protected store, named in the refusal where the one entrance of the way back of the code is not loaded, as the place of the instruction of a mark still open (part F of the rest, section 1; skeptic E1, C5), given by the store at its one place as the swap gets it (restored()).' ),
			'AB_MCP_Protected_Store::under_lock' => array( 1, 'begin(): a way back for a closed run is made under the lock of the store, against the clean-up (decision 20, rule 4; A6).' ),
			'AB_MCP_Staging_Gate::connection' => array( 1, 'call(): the kind of the connection of the call: without a connection to a staging copy only the person goes on with a way back, no tool; no value the takeover compares or writes.' ),
			'AB_MCP_Confirm_Token::passed'   => array( 1, 'confirmed(): whether the token of wp_site_revert passed its check in this request against this very plan, where it takes a new object out (Z8b limit 15, Codex on F6/F7, 4); reads a record of this request, writes nothing.' ),
			'AB_MCP_Confirm_Token::mismatch' => array( 1, 'confirmed(): the refusal of a token that does not match, with its way, where that check did not pass; makes a WP_Error, reads and writes nothing.' ),
		),
		'class-sync-env.php' => array(
			'->tables' => array( 1, 'tables(): the names of the tables of the core ($wpdb->tables( \'all\', true ), its list in PHP), left out of the tables of other plugins; no stored value. Seen since part 2a of branch 5: before, the static AB_MCP_Sync_Env::tables() of the same name hid it from the scan.' ),
			'AB_MCP_Own_Files::own_file_refusal' => array( 1, 'own(): whether a unit of plugins or must-use plugins is AlphaBridge itself (Free, Pro, the owner drop-in) by the identity of its path (constants of the plugin, realpath() and stat()), shown by its version and never hashed (Z8b branch 2, E12); no stored value.' ),
			'sanitize_url'                       => array( 1, 'update_hosts(): the Update URI of a head cleaned as wp_update_plugins() cleans it before it reads the host (esc_url() without display: the address and the protocols WordPress allows); no stored value (Z8b branch 4, D1).' ),
			'__' => array( 2, 'the refusals and errors the tools wp_site_* pass on, in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 and 2).' ),
		),
		// The comparison of the core (Z8b branch 2, Z35, E18).
		'class-sync-core-compare.php' => array(
			'AB_MCP_Outbound::get' => array( 1, 'checksums(): the checksums of the core of this version and language from api.wordpress.org, only over https, no redirect followed, tied to the checked addresses (Z35, never get_core_checksums()); the answer is checked as data, no stored value of this site is read (GitHub-Codex and CI of free#147, Behebung 2).' ),
			'__'                   => array( 6, 'checksums(): its errors, each with the way, in the language of the site as they are made; check() keeps only their codes as the cause of a line, no value the takeover compares or hashes (Behebung 2).' ),
		),
		'class-sync-fetcher.php' => array(
			'__' => array( 3, 'the refusals and errors the tools wp_site_* pass on, in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 and 2).' ),
		),
		// The type rule of the files of the site (Z8b branch 7, L2).
		'class-sync-file-kind.php' => array(
			'get_allowed_mime_types'    => array( 1, 'admit(): the types this account may upload, asked by the name of a file of the uploads as the media writer asks them for a file it lays (AB_MCP_Sync_Attachment_Writer, decision 26); the list of the core, its filter and the right of the account; a refusal locks the entry, never a value the takeover compares or hashes.' ),
			'wp_check_filetype'         => array( 1, 'admit(): the type of a file of the uploads by its name against those types; a calculation over the name and the list of types.' ),
			'wp_check_filetype_and_ext' => array( 2, 'admit() with the path of a file (the stage of Pro): its type by its content, as _wp_handle_upload() checks an upload, and of a font file as the REST controller of the font faces checks one (Z8b branch 8); the file is read, no stored value of the site.' ),
			'remove_filter'             => array( 1, 'font(): the filter of upload_mimes the one check of a font file adds, removed right after it, as the REST controller of the font faces does; no stored value (Z8b branch 8).' ),
			'WP_Font_Utils::get_allowed_font_mime_types' => array( 1, 'font(): the four types of fonts the core lets the font library upload, a constant list of the core (Z8b branch 8).' ),
			'wp_get_current_user'       => array( 1, 'admit(): the account the types it may upload are asked for.' ),
		),
		'class-sync-forms.php' => array(
			'__' => array( 3, 'why a form that sends no messages on the copy stays there, one of Contact Form 7 and one of WPForms, and what needs a plugin that does not run here, for the person and the refusal of its write, in the language of the site as it is made; no value the takeover compares or hashes.' ),
			'wpforms_current_user_can' => array( 1, 'may(): the right of this account to a form of WPForms, whose posts give nobody one (map_meta_cap); a refusal keeps the form, never a value the takeover compares or hashes.' ),
			'AB_MCP_Put_Live::admitted' => array( 1, 'coming(): whether an entrance is here, whose click turns a plugin on; a class name of this plugin, no value of a site.' ),
			'AB_MCP_Transfer::stayed' => array( 1, 'coming(): how an entry of the report counts, for why_stays(); reads that entry alone.' ),
			'AB_MCP_Transfer::why_stays' => array( 1, 'coming(): whether a click takes a plugin, the one rule the list has for it; reads that entry alone.' ),
			'post_type_exists' => array( 1, 'runs(): whether the plugin of a form runs in this request, by its type of post; no value the takeover compares.' ),
			'shortcode_exists' => array( 1, 'runs(): the same, by its shortcode; no value the takeover compares.' ),
			'wp_get_active_and_valid_plugins' => array( 1, 'runs(): the main files WordPress loads, as it reads them itself; only whether one of PLUGINS is among them comes of it, no value the takeover compares.' ),
		),
		'class-sync-popups.php' => array(
			'->get_condition' => array( 1, 'answers_here(): which function of Popup Maker answers a condition of a popup, right before its write; a refusal keeps the popup, never a value the takeover compares or hashes.' ),
			'AB_MCP_Transfer_View::widget_name' => array( 1, 'place_name(): what a person knows a widget by, for a sentence; no value the takeover compares.' ),
			'PUM_Conditions::instance' => array( 1, 'answers_here(): likewise.' ),
			'__' => array( 3, 'called_text() and unread_text(): why a popup stays on the copy, for the person and the refusal of its write, and off_text(): that one is switched off, for the card, in the language of the site as it is made; no value the takeover compares or hashes.' ),
			'get_post' => array( 1, 'place_name(): the title of a page or a menu item, for that sentence.' ),
			'wp_setup_nav_menu_item' => array( 1, 'place_name(): the label of a menu item as WordPress shows it, for that sentence.' ),
		),
		'class-sync-grant.php' => array(
			'__' => array( 1, 'the refusals and errors the tools wp_site_* pass on, in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 and 2).' ),
		),
		// The translations of TranslatePress.
		'class-sync-translations.php' => array(
			'->get_component' => array( 2, 'query() and name_of(): what of TranslatePress names its tables and its languages; no value of it.' ),
			'->get_language_names' => array( 1, 'name_of(): a language by its name, for a sentence; no value the takeover compares.' ),
			'->get_table_name' => array( 1, 'table(): the name of a table of TranslatePress, asked for with SHOW TABLES before anything reads it; no value the takeover compares.' ),
			'AB_MCP_Put_Live::admitted' => array( 1, 'taken_here(): whether the click has an entrance, for the header of an order; no value the takeover compares.' ),
			'TRP_Translate_Press::get_trp_instance' => array( 2, 'query() and name_of(): likewise.' ),
			'apply_filters' => array( 1, 'right(): the capability TranslatePress asks for a translation, through its own filter; asked of the account only.' ),
			'current_user_can' => array( 1, 'may(): whether this account may translate here; no value the takeover compares.' ),
			'get_option' => array( 1, 'languages(): the languages TranslatePress has here, which name the bundles; the texts are read from the rows.' ),
			'home_url' => array( 1, 'host(): the domain of this site, to tell a text that is right only here; compared, and taken out of the hash of a text that never goes.' ),
			'trp_sanitize_string' => array( 1, 'ordinary(): how TranslatePress would store a translation; only whether it is the same comes of it.' ),
			'wp_html_excerpt' => array( 1, 'originals(): the beginning of a text, for a sentence; no value the takeover compares.' ),
		),
		// What of the copy keeps its own language on this site.
		'class-sync-languages.php' => array(
			'__' => array( 4, 'text(): why an object stays on the copy for its language, for the person and the refusal of its write, in the language of the site as it is made; no value the takeover compares or hashes.' ),
			'apply_filters' => array( 3, 'here(): the main language and all of them, as WPML gives them, and in_main(): the one the person had chosen; they decide whether an object stays, and go into no form.' ),
			'do_action' => array( 2, 'in_main(): tells WPML the language a new object is made in, and then the one the person had.' ),
			'get_locale' => array( 1, 'why(): the language of a site without a language plugin, whose own new pages have it; only compared with that of an object.' ),
			'get_option' => array( 1, 'translates_pages(): in how many languages TranslatePress shows the site; only whether it is more than one comes of it.' ),
			'get_term' => array( 2, 'wrong() and refusal(): the number of a term in its taxonomy, by which WPML names it.' ),
			'pll_default_language' => array( 1, 'here(): the main language, as Polylang gives it; only compared with that of an object.' ),
			'pll_get_term_language' => array( 1, 'in_main(): the language Polylang gave a new category; only compared with the main one.' ),
			'pll_languages_list' => array( 1, 'here(): all languages, as Polylang gives them; likewise.' ),
			'pll_set_term_language' => array( 1, 'in_main(): gives a new category the main language.' ),
			'remove_filter' => array( 1, 'in_main(): takes away the filter that told WPML the same for a new post, while it was made.' ),
			'wp_delete_post' => array( 1, 'wrong(): takes away the post this very call made in another language, before anything notes it.' ),
			'wp_delete_term' => array( 1, 'wrong(): the same of a term.' ),
		),
		'class-sync-inventory.php' => array(
			'__' => array( 2, 'the refusals and errors the tools wp_site_* pass on, in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 and 2).' ),
		),
		// The deadline of the readings of a swap (Z8b branch 5, R12).
		'class-sync-deadline.php' => array(
			'__' => array( 3, 'the stop of a reading under its deadline (over, its clock unknown) and the refusal of a deadline that is none, each with the way, in the language of the site as they are made; the locale of the site and its bundled translation are read, no value a reader compares or hashes.' ),
		),
		// The downloader of the stage of code (Z8b branch 4; F8-5 of the move: the rest of the stage and
		// the package of code are in Pro from part 8.2).
		'class-sync-code-stage.php' => array(
			'__'                   => array( 5, 'the refusals and errors the tools wp_site_* pass on, in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 and 2).' ),
			'AB_MCP_Outbound::get' => array( 1, 'Calls::get(): the ZIP of a plugin or theme from downloads.wordpress.org in its exact version, only over https, no redirect followed, at most ORG_MAX bytes (fetch_zip(), D2), tied to the checked addresses; the answer is checked as data, no stored value of this site is read.' ),
		),
		// The replacer of media files (Z8b branch 9, P1; in Free since U1, from
		// Pro's SyncSafeCallsProTest): the protected store for the backup of
		// the old files, and the note of the replacement.
		'class-sync-media-replace.php' => array(
			'__'                               => array( 22, 'the refusals of the replacer (plan, backup, put, back, the way back of the set; with the Codex round over P1 and P2 the lists of the other attachments read right before each rename() and the note after it; with the round over branch 9 a file back whose journal was not saved) and of an input it does not read, in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes.' ),
			'AB_MCP_Protected_Store::put_tree' => array( 1, 'Calls::backup(): the copy of an old file into the group of the step (media-<run>-<seq>), read back by the store and against was by the replacer.' ),
			'AB_MCP_Update_Log::mark_replaced' => array( 1, 'Calls::replaced(): the note of the replacement of a file of the uploads (upload:<key>, the key AB_MCP_Sync_Media::fold()), written after its rename() moved the file; noted() reads its row back past every cache (Calls::option()) and unpacks it without classes.' ),
		),
		// The folder of the uploads (AB_MCP_Sync_Media::uploads()) comes from
		// the rows; only where code hangs on its filter is WordPress asked too.
		'class-sync-media.php'         => array(
			'wp_upload_dir' => array( 1, 'as_worked_out(): only where code hangs on the filter upload_dir, and only once the rows of the folder and of its address are read raw and hold texts (from_rows(), AB_MCP_Sync_Rows::uploads_url()): whether WordPress gives the same two with that code; an answer of yes or no, the folder itself comes from the rows. It makes no folder; the time zone it reads names the month alone, which nothing here takes.' ),
		),
		'class-sync-media-package.php' => array(
			'__' => array( 15, 'the refusals and errors the tools wp_site_* pass on, in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 and 2).' ),
		),
		'class-sync-out.php' => array(
			'__'                => array( 31, 'why a menu something still shows stays (holds()); why one of the site editor stays (stays_site(), stays_fallback(), shown_by()); why new images stay without their staging copy, of all and of one (stays_copy(), stays_alone()); why a menu item or a term stays on this site and why something waits for one (holds(), waits()), why a post or page stays outside the trash of this site or in it (stays(), in_place(), under(), unread(), back(), above(), row_unread()), why the setting of the front page or that page itself stays (unpublished(), stays_home()), when something new that is still used goes (stays_used()), and what a step of a way back says of one it leaves (later()), in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes (L1-1, L1-2); and why a page keeps the address such a step gave it (taken()).' ),
			'current_user_can'  => array( 2, 'holds(): whether this account may delete a menu item or a term; stays(): the right to delete this post (delete_post), as wp-admin asks it before the trash; a right, no stored value of the comparison (L1-1).' ),
			'get_option'        => array( 1, 'places(): the front page and the page of posts, and whether the front page shows a page at all, as WordPress reads them in this request, beside their rows; no value the takeover compares (L1-1, L1).' ),
			'$class::takes'     => array( 1, 'takes(): the entrance another plugin admitted (admit()) says whether it takes a kind and type; it is given names, no stored value (L1-1).' ),
			'$class::take_out'  => array( 1, 'take_out(): the entrance lays the post into the trash of this site, under the lock of the step and with its backup; its answer does not count, the step reads the post back from its rows (L1-1).' ),
			'get_post'          => array( 4, 'reset(), stays(), users(): what the site editor keeps here, for its type, theme and address; shown(): whether the page or post a menu item showed, by the backup of the step, is still there, for its name on the page; no value the takeover compares.' ),
			'get_term'          => array( 1, 'shown(): the same of a category or tag a menu item showed.' ),
			'_truncate_post_slug' => array( 2, 'left_page(): the address WordPress gives a post it lays into the trash, worked out as WordPress shortens it, from the address in the backup; address_noted(): the same from the address WordPress noted; a text function, no stored value.' ),
			'delete_metadata_by_mid' => array( 1, 'noted_once(): a note WordPress keeps on a post in the trash that it wrote a second time, after the server ended the first request; no value the takeover compares.' ),
			'get_the_terms'     => array( 1, 'reset(): the theme of a template here by the name of its term, as WordPress reads it; whether its file takes its place, no value the takeover compares.' ),
			'get_stylesheet'    => array( 2, 'reset(): the theme that runs here, as WordPress asks it for a template; never compared with the staging site.' ),
			'get_block_file_template' => array( 1, 'reset(): whether the theme that runs here has a file for a template or a template part, as WordPress asks it for a visitor; a file of the theme, no stored value compared.' ),
			'wp_is_block_theme' => array( 1, 'of_site(): whether wp-admin of this site has Appearance → Editor, where the sentence sends the person; no stored value.' ),
			'stick_post'        => array( 1, 'returned(): a post that was sticky before the step is so again once the way back took it out of the trash; read back from the row of the option (L1-1).' ),
			'delete_post_meta'  => array( 4, 'dated() and returned(): the notes WordPress keeps on a post in the trash, a time of an earlier stay there and, once it came out, all of them; no value the takeover compares (L1-1). brought() and laid_again(): the same notes of a post a step brings out of the trash, and before they are written again (L1-5c).' ),
			'add_post_meta'     => array( 1, 'laid_again(): these notes again, from the journal of the step, once the way back laid the post there again; read back from the rows (L1-5c).' ),
			'wp_slash'          => array( 1, 'laid_again(): a note as add_post_meta() takes it; a text function, no stored value (L1-5c).' ),
			'wp_untrash_post_comments' => array( 1, 'brought(): the comments WordPress laid into the trash with the post, back with it; no value the takeover compares (L1-5c).' ),
			'wp_trash_post_comments' => array( 1, 'laid_again(): the comments into the trash with the post again; no value the takeover compares (L1-5c).' ),
		),
		'class-sync-packers.php' => array(
			'__'                      => array( 2, 'the two refusals of the entrance for the purposes of a package (no packer, an answer outside the contract) that the tools wp_site_export and wp_site_import_chunk pass on, in the language of the site as they are made (part 8.2a of the move); no value the takeover compares or hashes.' ),
			'do_action'               => array( 1, 'of(): the action ab_mcp_sync_packers, fired once before the first answer in a request, at which another plugin registers its packer (H1 of part 8.2a of the move); the call reads no stored value, its callbacks are that plugin\'s code.' ),
			'new ReflectionClass'     => array( 1, 'missing(): the class register() is given, read for the terms of the contract of a packer (G11 (a)); no stored value.' ),
			'->getReflectionConstant' => array( 1, 'missing(): the constant MAX_BYTES of the class given; no stored value.' ),
			'->getValue'              => array( 2, 'missing(): the value of MAX_BYTES of the class given, its type and its least value; no stored value.' ),
			'->isPublic'              => array( 2, 'missing(): MAX_BYTES and each method of the contract public; no stored value.' ),
			'->hasMethod'             => array( 1, 'missing(): each method of the contract there; no stored value.' ),
			'->getMethod'             => array( 1, 'missing(): each method of the contract, read; no stored value.' ),
			'->isStatic'              => array( 1, 'missing(): each method of the contract static; no stored value.' ),
			'->isAbstract'            => array( 1, 'missing(): no method of the contract abstract; no stored value.' ),
		),
		'class-sync-pairs.php' => array(
			'AB_MCP_Confirm_Token::passed' => array( 1, 'AB_MCP_Sync_Unit_Proof::of_confirmation(): whether the token of wp_site_pairs passed its check in this request against these arguments and this state (Z8b branch 2b, Behebung 1, A2); reads a record of this request, writes nothing.' ),
			'new LogicException'           => array( 2, 'AB_MCP_Sync_Unit_Proof::__wakeup() and __unserialize(): a proof of the base of a unit is never unserialized (Z8b branch 2b, Behebung 1, A2); refuses, writes nothing.' ),
			'__' => array( 57, 'the refusals and errors the tools wp_site_* pass on, in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 and 2).' ),
		),
		// The staging copy on the live site (part K1a of «Einrichtung»).
		'class-sync-copy.php' => array(
			'->get_header'                    => array( 1, 'answer(): the report of the copy in its one header, read only in its one spelling and checked against the secret; a request value, no stored value.' ),
			'AB_MCP_Auth::current_token_hash' => array( 3, 'prepare(): a call with a token prepares nothing (only a person in wp-admin makes the secret); couple_code() and save_code(): a call with a token pairs nothing (K5); a value of this request.' ),
			'wp_get_custom_css_post'          => array( 1, 'css_entry(): whether the theme that runs has an entry for its additional CSS, only to make the empty one where it has none; nothing compared or hashed.' ),
			'wp_update_custom_css_post'       => array( 1, 'css_entry(): that empty entry, made as WordPress makes it, by the person who clicked «Make a staging copy», before the state is noted.' ),
			'untrailingslashit'               => array( 1, 'behind_login(): the route WordPress serves in this request, compared with the one WP Staging asks for; a request value, no stored value.' ),
			'AB_MCP_Outbound::get'            => array( 1, 'send(): the report of a copy to the origin stored with the secret, the same header up to three times (H5, H7, B13 of the fix); the answer counts only with its proof (answered()).' ),
			'wp_load_alloptions'              => array( 1, 'at_shutdown(): the mark among the options WordPress loaded, only to decide whether claim() runs; claim() reads it again past every cache (mark()).' ),
			'AB_MCP_Settings::set'            => array( 1, 'couple(): the record of role and pair put back from its image taken before (a), where the change of A3 is undone, on the settings as stored (fresh()); read back past every cache.' ),
			'AB_MCP_Settings::staging_inherited' => array( 1, 'role_in(): a role stored, but not confirmed at this address (its mark names another site or none, as AB_MCP_Staging::record() reads it), counts as none, so «Make a staging copy» goes the way of an unconfirmed site after a push of the copy to the live site; decided on the record staged() read past every cache and the option home, nothing written.' ),
			'update_option'                   => array( 2, 'prepare_locked() and word(): the mark of the copy (origin as hex and its end, no secret; the word used or expired), a row of its own that loads with the options (H4 of the confirmation); read back past every cache (mark()).' ),
			'wp_cache_delete'                 => array( 2, 'fresh(): the options this request read are forgotten, so role and pair are written on the settings as stored (H4 of the confirmation); nothing written.' ),
			'AB_MCP_Staging::record'          => array( 5, 'said(): the stored address of the live site for the sentence of a confirmed staging site (N2); shown, never compared; save_code_locked(): whether a pair stands, which the code replaces only with fetching as its receipt (K5), read under the lock after fresh(), and the pair of the stand read there for the sentence of a form shown before (H4); shown(): the pair the form shows, from the cache for the page and from the stand under the lock (H4).' ),
			'AB_MCP_Site_Mode::copy_consent'         => array( 1, 'taking(): whose agreement stands now and whether it is bound, read only, so a noting left behind offers no «Go on» that is refused.' ),
			'AB_MCP_Site_Mode::arrive'        => array( 1, 'arrive(): the write access of the copy, with the agreement bound to the preparation it reported with, once its role stands; under the lock of the copy, on the settings as stored (fresh()), read back; nothing the takeover compares.' ),
			'AB_MCP_Preview_Protection::arrive' => array( 1, 'arrive(): the copy makes itself private, before its write access goes on; under the lock of the copy, on the settings as stored (fresh()), read back; nothing the takeover compares.' ),
			'AB_MCP_Preview_Protection::is_on' => array( 1, 'emptied(): whether a copy that did not arrive to the end is private already, so its page caches are emptied; nothing written and nothing the takeover compares.' ),
			'AB_MCP_Page_Cache::purge_site'   => array( 2, 'emptied(), for take() and rest(): the page caches of the copy once it is private, after the lock, before its preparation goes; rest(): once more past the end of the preparation; the call reads no stored value the takeover compares.' ),
			'AB_MCP_Staging::locked'          => array( 1, 'save_code(): «Save and fetch» changes role, pair and anchor under the lock of the staging copy, as save() (K5, A4); nothing read.' ),
			'AB_MCP_Staging::save_locked'     => array( 4, 'prepare_locked() and save_code_locked(): the role production confirmed where it is open (P1-H1 of K5); couple(): the pair with the source copy (b); take(): on the copy, the role staging site paired with the live site, source copy (K2a); all under the lock of the copy (A4), read back past every cache (role(), options(), paired()).' ),
			'AB_MCP_Staging::validate'        => array( 2, 'answer_locked(): the pair the copy names must be one save() stores; report(): the pair the copy would save, before it reports (S2); a check of the values given, nothing read but home_url().' ),
			'__'                              => array( 23, 'outcome() and said(): the sentences of prepare() for the page; save_code(), save_code_locked(), not_replaced(), why(), stays() and replaces(): the sentences of «Save and fetch» (K5 and its fix); line(): the sentences of the place of a copy (M3, B10); in the language of the site as they are made; no value the copy compares or hashes.' ),
			'delete_option'                   => array( 1, 'drop(): the secret, the receipt of an earlier copy, a row past its end; the object cache with it (N3), read back past every cache.' ),
			'home_url'                        => array( 4, 'own(): the address of this site must be its row home, in the form of AB_MCP_Sync_Key::site_form() (G1); why(): the address a person enters on the copy, shown only (K1); at_shutdown() and copy_state(): a mark whose origin is this address is the live site, no copy (claim() and the place of a copy decide with own()).' ),
			'maybe_unserialize'               => array( 2, 'row(): the secret, the receipt, the mark and the settings as WordPress stored them, read past every cache (AB_MCP_Sync_Order::row_read()); at_shutdown(): the mark as WordPress loaded it; checked in their shape, never written back.' ),
			'user_can'                        => array( 3, 'prepare(): only an account with manage_options prepares a copy; couple_code() and save_code(): only such an account pairs with a pairing code (K5).' ),
			'AB_MCP_Staging::withdraw_copy'   => array( 1, 'couple_code(): a pairing code whose key is the anchor of the pair already writes nothing, but a preparation of a copy that waits here is withdrawn, as by every code (K5, H1); under the lock, read back past every cache.' ),
			'wp_date'                         => array( 3, 'outcome(): the end of the preparation; line(): the last try of a copy and the end of its mark; in the time zone of the site, for the sentence on the page; no value the copy compares.' ),
		),
		'class-sync-order.php' => array(
			'$class::roll_back_left' => array( 1, 'freed(): a transaction of the runs or of the pairs that this request left open is rolled back before its lock goes, at the end of PHP; nothing read, no stored value.' ),
			'wp_raise_memory_limit'                => array( 1, 'fulfil(): the memory of a confirmed order, as WordPress asks for it on every page of wp-admin (G-5-52); no stored value.' ),
			'AB_MCP_Auth::connection_state'        => array( 1, 'status(): the answer to the question of the production site whether an AI is connected here (V): the stored connections as verify_token() would let them in, three values; nothing of it is compared, hashed or written.' ),
			'->get_header'                         => array( 7, 'respond(): the words of READS, each kept only where it is one of READ, a request value; proven(): the secret of the order in its header, compared with the sheet of the production site; accepts(): the announcement in its header after proven(), checked against ACCEPTED; respond(): those of WIDGETS, HEADER_ROWS, FORMS and TRANSLATIONS, each compared with 1; request values, no stored value.' ),
			'AB_MCP_Copy_Board::act'               => array( 1, 'board(): the one step the order of the production site names, of the sharing (R1) or of a restore point (R3a), done as by the buttons of the cards on this copy, after the one check of cleared(); no value of the takeover.' ),
			'AB_MCP_Copy_Board::listed'            => array( 1, 'sheet(): compares the refs of an order of copy with the fixed list of steps; no stored value.' ),
			'AB_MCP_Copy_Board::read'              => array( 1, 'board(): the state of the sharing of this copy for its production site (R1), and its restore points (R3a), values alone; nothing of it is compared or hashed here.' ),
			'AB_MCP_Restore_Points::maybe_upgrade' => array( 1, 'board(): the tables of the restore points of this copy, made or brought up where their version is older, as admin_init does; no value of the takeover.' ),
			'AB_MCP_Settings::forget_cached'       => array( 1, 'cleared(): the settings read before the question back are forgotten, so role and pair are the stored ones right before a step.' ),
			'AB_MCP_Site_Mode::is_full'            => array( 1, 'gives(): a package this route did not make (one of the AI connection) is given out only with write access on (decision 9); one it made also with it off.' ),
			'AB_MCP_Staging::bind'                 => array( 7, 'proven(), fulfil(), allow(), forbid(), off(), bound() and account(): the value the pair is bound to now (proven(): before the question back, for cleared(); bound(): as stored, past every cache, for make() after the package, cleared() and forget()); the switches «off» and «on», a package made and its mark count only for the pair they were made for.' ),
			'AB_MCP_Staging::new_bind'             => array( 2, 'allow() and forbid(): a bind for a pair stored before there was one, so the switch «on» or «off» is bound to it.' ),
			'AB_MCP_Staging::record'               => array( 4, 'get(), proven(), permit() and account(): the pair as stored, its production site (the one address the fetcher asks) and the account that confirmed it.' ),
			'AB_MCP_Staging::role'                 => array( 3, 'proven() and permit(): only the confirmed staging site answers an order; cleared(): asked again right before a step (R1).' ),
			'AB_MCP_Store_Budget::package_refusal' => array( 1, 'make_room(): the quota of the store, as a package made by a person is measured; only a new series.' ),
			'delete_option'                        => array( 4, 'allow() and forget(): the switch «off» goes; unlock(): a lock this request took, removed only while it is still the one it wrote; swap() without a database (the unit tests).' ),
			'get_option'                           => array( 9, 'account(): the switch «on»; stored(), row(), row_read(), put_row(), lock(), held(), unlock() and swap() without a database (the unit tests): the rows of this route as stored, read back after a write.' ),
			'get_userdata'                         => array( 2, 'account(): the account that switched fetching on, else the one that confirmed the pair, while it exists.' ),
			'home_url'                             => array( 1, 'sheet(): the address of this staging site in the sheet must be its own (AB_MCP_Sync_Key::site_form()).' ),
			'maybe_serialize'                      => array( 1, 'row_read() without a database (the unit tests): the bytes WordPress stores for the value, as its row holds them; a calculation, no stored value.' ),
			'maybe_unserialize'                    => array( 2, 'stored() and off(): the switches «off» and «on» and the record of the pair as WordPress stored them, read past every cache (fulfil(), make() after the package, gives(), forget()); compared with bind(), never written back.' ),
			'update_option'                        => array( 5, 'allow() and forbid(): the switches «on» and «off», bound to the pair; put_row(), lock() and swap() without a database (the unit tests).' ),
			'user_can'                             => array( 2, 'account(): the account of the permission must have manage_options, else nothing is made (permit_account).' ),
			'wp_cache_delete'                      => array( 2, 'swap(): the row changed past the options cache is not read back from that cache (the open order of the pickup); cleared(): the key read before the question back is forgotten, so the stored one is compared right before a step (R1).' ),
			'wp_set_current_user'                  => array( 4, 'make(): the package is made as the account of the permission, and the account before comes back in finally; board(): so are a step and the state of the sharing (R1).' ),
		),
		'class-sync-pickup.php' => array(
			'AB_MCP_Copy_Board::about_points' => array( 3, 'ask_board(), board_of() and board_kept(): whether a step is one about the restore points (R3a), by its own word; no stored value.' ),
			'AB_MCP_Copy_Board::asked'      => array( 1, 'board_of(): the question before «Back to» a restore point as the copy sent it (R3b), checked value by value; no stored value.' ),
			'AB_MCP_Copy_Board::goes_back'  => array( 2, 'ask_board() and board_of(): whether a step is one of «Back to» a restore point (R3b), by its own word; no stored value.' ),
			'AB_MCP_Copy_Board::listed'     => array( 1, 'ask_board(): only a step of the fixed list goes out (R1); compares the values it is given.' ),
			'AB_MCP_Copy_Board::reads'      => array( 1, 'board_kept(): whether a step only reads (R3b), by its own word; no stored value.' ),
			'AB_MCP_Copy_Board::state'      => array( 2, 'board_of() and copy_board(): the state a copy sent, or the one kept, checked value by value (R1); no stored value read.' ),
			'AB_MCP_Guidance::page_of_other_site' => array( 1, 'staging_page(): the page AlphaBridge → Staging of the staging site from its stored address, for the sentence of no_permit and permit_account; reads home and siteurl of this site, whether WordPress lies in a folder of its own.' ),
			'AB_MCP_Preview_Protection::seal'   => array( 1, 'sealed_for(): the password the copy gave, under the salts of this site before it is kept (R2); a calculation.' ),
			'AB_MCP_Preview_Protection::unseal' => array( 1, 'share_password(): the password of the sharing that runs, opened to be shown on the card of this site alone (R2); no value the takeover compares or hashes.' ),
			'AB_MCP_Protected_Store::schedule'  => array( 1, 'board_put(): with a password of the copy kept, the daily clean-up is planned that takes it away after its end (settle_board(), R2); no stored value read.' ),
			'AB_MCP_Put_Live::goes_on'      => array( 1, 'ask_board(): whether a click goes on here or waits for its answer, by the phase and the time of its entry; the copy does not go back to a restore point then (R3b); no value of the takeover.' ),
			'AB_MCP_Put_Live::trashes'      => array( 1, 'late_kinds(): whether the click here lays pages and posts into the trash, which decides whether those deleted on the copy before its first fetching are paired now or later (L1-2); it asks the two entrances, no stored value.' ),
			'AB_MCP_Staging_Gate::as_person' => array( 3, 'locked(): begin() and go_on() run only for a person (manage_options, no token), so the import and the report are hers; ask_status(): the question to the copy whether an AI is connected there, only for a person (V); ask_board(): the same for its sharing and the steps there (R1).' ),
			'AB_MCP_Transfer::load'         => array( 1, 'load(): the classes of the report the pickup reckons.' ),
			'AB_MCP_Transfer::piece_refs'   => array( 1, 'report_step(): the refs of the pieces of the first page of the report of the person and of what goes with them, read only, for the orders of objects and media (P3).' ),
			'__'                            => array( 40, 'said(), run(), with_ways() and contents_way(): the sentences of each case of the pickup (with the stage pairs, P1 of «Paaren») and of the entrance with their way, in the language of the site as they are made; no value the takeover compares or hashes.; not_idle(), the refusal of the decision of a person while the pickup does not stand still (P2b of «Paaren»)' ),
			'_n'                            => array( 2, 'goes_on() and run(): how many packages are here so far, how many files did not come along, for the page.' ),
			'current_user_can'              => array( 1, 'share_password(): the password of the copy only for who manages this site (R2).' ),
			'delete_option'                 => array( 6, 'fresh() and cancel(): the open order and the state of the pickup go; no value of the takeover; forget_board(): what is known of the sharing of the copy goes with its pair (R1); settle_board(): so it does where the pair went otherwise; board_kept(): so it does, with a password of before, where a newer state could not be stored (R2).' ),
			'get_option'                    => array( 7, 'copy_status(): the finding of the last question to the copy (V), read only, shown only for the pair as it is; copy_board(): what is known of its sharing, likewise (R1); settle_board(): the same row, whether something of it is over (R2); keep_lost(): whether it is the one of another pair, which stays (K1); pairs_step(): the keys of the pairs a person discarded on the page (OPTION_APART, W3 of «Paaren»), read only, so the stage pairs gives them no pair again; mine(): the state of the pickup of this person, read only for the pair it was begun for; stored() without a database (the unit tests): whether the pickup of another person for the pair goes on, read only, so the page begins none over it (H2 of «Holen») and begin() replaces none (B1 of the Behebung).' ),
			'home_url'                      => array( 1, 'sheet(): the address of this production site in the order sheet (AB_MCP_Sync_Key::site_form()), as the staging site compares it with its stored one.' ),
			'maybe_unserialize'             => array( 1, 'stored(): the state of the pickup as WordPress stored it, read past every cache, for whether the pickup of another person goes on (B1 of the Behebung of «Holen»); never written back.' ),
			'update_option'                 => array( 4, 'keep(): the state of the pickup (no autoload); ask_status(): the finding of the question to the copy (V, no autoload); board_put(): the state of its sharing, the password only sealed (R1 and R2, no autoload); settle_board(): the same without the password once the sharing is over (R2).' ),
		),
		'class-sync-single.php' => array(
			'__' => array( 15, 'the refusals and locks of the plan and the run of one piece (the partial takeover, T2; a bound target read again, unbound(), and gone here, gone()), in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes.' ),
		),
		// The state of this site a staging copy began from («klick-anfangsstand»).
		'class-sync-start.php' => array(
			'AB_MCP_Transfer::load' => array( 1, 'load(): the classes of the inventory and its reader.' ),
			'delete_option'         => array( 2, 'leave() and bind(): the row of the noting under way and the row of the copy the state holds for go; read past every cache (row()).' ),
			'is_post_type_viewable' => array( 1, 'by_hand(): whether a type of a plugin has a page visitors can open, so that what the plugin writes by itself is never named as the work of a person; the types registered in this request, no stored value.' ),
			'maybe_unserialize'     => array( 1, 'row(): the rows of this class as WordPress stored them, read past every cache (AB_MCP_Sync_Order::row_read()); ids, counts and codes, never written back.' ),
			'update_option'         => array( 3, 'note(): where the noting stands (no content, no autoload); bind(): the copy the state holds for; note_of(): what was removed on that copy before its first fetching, and what no click may read and was named (kind, number, the SHA-256 of the identity and the time this site had saved it, no content).' ),
		),
		// Which content types of other plugins go like a page.
		'class-sync-types.php' => array(
			'get_taxonomy'          => array( 1, 'types_of(): the types a taxonomy is registered for in this request, no stored value.' ),
			'is_post_type_viewable' => array( 1, 'of(): whether a type has a page visitors can open; the types registered in this request, no stored value.' ),
			'plugin_basename'       => array( 1, 'caller(): the folder of the plugin whose file registers a type; a path of this request, no stored value.' ),
			'current_user_can'      => array( 1, 'waits(): whether this account may write any HTML, as the writer of a form or a popup asks it; only the sentence of a row comes of it, no value the takeover compares.' ),
			'wp_get_active_and_valid_plugins' => array( 1, 'waits(): whether the plugin of a type runs here; likewise.' ),
		),
		// What was deleted for good out of the trash of the staging copy (L1).
		'class-sync-gone.php' => array(
			'AB_MCP_Settings::get'   => array( 1, 'copy(): the record of the role and the pair of this site, and the id of a copy cloned anew, whose notes are its own; no value the takeover compares or hashes.' ),
			'AB_MCP_Staging::bind'   => array( 1, 'copy(): the value the pair is bound to, so that a list made for another pair is none.' ),
			'AB_MCP_Staging::record' => array( 2, 'copy(): only the confirmed staging site of a pair keeps notes; live(): only the live site of a pair notes the plugins and themes deleted there; the role and the pair, no value the takeover compares or hashes.' ),
			'current_user_can'       => array( 2, 'person(): whether a person who may delete a menu item or a term acts in this request; lines(): whether the account that makes the package may edit the contents of others of this type; a right, no stored value of the comparison.' ),
			'get_post_type_object'   => array( 1, 'lines(): the capabilities of the type; none for a type WordPress does not know.' ),
			'did_action'             => array( 2, 'person(): only once WordPress knows who asks; ordered_menu(): only once the Customizer saves the setting of a menu.' ),
			'is_admin'               => array( 1, 'ordered_menu(): whether this request is the menu screen; the request, no stored value.' ),
			'->get_setting'          => array( 1, 'ordered_menu(): the setting of this menu in the Customizer that saves right now.' ),
			'->post_value'           => array( 1, 'ordered_menu(): whether the person deletes the menu there (false); what the browser sent, no stored value.' ),
			'get_the_terms'          => array( 1, 'ordered_site(): the theme of the template that is being deleted by the name of its term, as the site editor names it; compared with what the browser asks for, never with the live site.' ),
			'sanitize_title'         => array( 1, 'over_rest(): the address of the template the browser asks for, as WordPress looks it up; a request value.' ),
			'untrailingslashit'      => array( 1, 'over_rest(): the route the browser asked for beside that of the request that runs; request values, no stored value.' ),
			'current_action'         => array( 1, 'deleted_unit(): whether WordPress just deleted a theme or a plugin; the request, no stored value.' ),
			'get_post_meta'          => array( 2, 'with_it(): what a menu item names that WordPress is about to delete with it; noted, never compared.' ),
			'get_taxonomy'           => array( 1, 'lines(): the capability of a noted term, as for the type of a post.' ),
		),
		'class-sync-widget-struck.php' => array(
			'AB_MCP_Staging::record'      => array( 1, 'classic_screen(): whether this site is a confirmed staging copy; the role, no value the takeover compares or hashes.' ),
			'->getFileName'               => array( 1, 'of_theme(): the file the code of a type of widget is in; no stored value.' ),
			'new ReflectionClass'         => array( 1, 'of_theme(): the same, of a class.' ),
			'new ReflectionFunction'      => array( 1, 'of_theme(): the same, of a function.' ),
			'get_stylesheet_directory'    => array( 1, 'of_theme(): the folder of the theme that runs here; no stored value compared or hashed.' ),
			'get_template_directory'      => array( 1, 'of_theme(): the folder of its parent; no stored value compared or hashed.' ),
			'get_option'                  => array( 3, 'noted(), has_settings() and classic_screen(): the ids noted before, whether the settings of one widget are there, and the lists the widgets screen is about to read; only ids come of it, no value the takeover compares or hashes (the inventory reads its rows itself, AB_MCP_Sync_Rows).' ),
			'update_option'               => array( 1, 'stored(): the ids of the widgets WordPress took out of their areas, a row of its own, not autoloaded; no content.' ),
			'wp_get_sidebars_widgets'     => array( 1, 'classic_screen(): the lists of the request read anew for the screen that opens; nothing kept.' ),
			'wp_set_sidebars_widgets'     => array( 1, 'classic_screen(): the lists with such a widget among the inactive ones, on a staging copy, as WordPress stores it on the block screen.' ),
			'wp_use_widgets_block_editor' => array( 1, 'classic_screen(): whether the site has the classic screen; no stored value.' ),
		),
		'class-sync-widget-times.php' => array(
			'current_user_can' => array( 1, 'stored(): whether the account of this request may edit widgets, so that only the save of a person gets a time; no stored value compared or hashed.' ),
			'did_action'       => array( 1, 'stored(): whether WordPress knows by now who asks; the request, no stored value.' ),
			'doing_action'     => array( 1, 'stored(): whether WordPress moves the widgets into the areas of another theme right now; the request, no stored value.' ),
			'get_option'       => array( 2, 'stored(): the lists of the widget areas, to find those that hold the widget just saved, and the times noted before; only area ids and times come of it, no value the takeover compares or hashes (the inventory reads its rows itself, AB_MCP_Sync_Rows).' ),
			'maybe_serialize'  => array( 2, 'holding(): the settings of one widget before and after its save, as WordPress would store them, only to see whether they differ; nothing kept.' ),
			'update_option'    => array( 1, 'stored(): the areas with the time a person saved each, a row of its own, not autoloaded; no content.' ),
		),
		'class-sync-write.php' => array(
			'__' => array( 3, 'the refusals and errors the tools wp_site_* pass on, in the language of the site as they are made; the locale of the site and its bundled translation are read, no value the takeover compares or hashes; checked_before() alone reads a placeholder of a value not shown, and a credential it finds there hides that value in the answer, never a write (branch 13 text/z8, Codex rounds 1 and 2).' ),
		),
	);

	/**
	 * Functions that read stored values and unpack them (or call what
	 * does), refused as text as well, where they would be a callback.
	 */
	private const READING = array(
		'get_option', 'get_site_option', 'get_network_option', 'get_blog_option', 'wp_load_alloptions',
		'get_post_meta', 'get_metadata', 'get_metadata_raw', 'get_term_meta', 'get_user_meta', 'get_comment_meta', 'get_post_custom',
		'get_theme_mod', 'get_theme_mods', 'get_stylesheet', 'get_template', 'wp_get_theme',
		'wp_get_upload_dir', 'wp_upload_dir', '_wp_upload_dir', 'wp_get_attachment_metadata', 'get_attached_file',
		'current_time', 'wp_timezone', 'wp_timezone_string', 'wp_date', 'date_i18n', 'mysql2date', 'get_locale', 'determine_locale',
		'__', '_e', '_x', '_n', 'esc_html__', 'esc_attr__',
		'get_transient', 'get_site_transient', 'get_post', 'get_posts', 'get_term', 'get_terms', 'get_term_by',
		'wp_get_object_terms', 'get_the_terms', 'wp_get_nav_menu_items', 'get_userdata', 'get_user_by',
		'home_url', 'site_url', 'get_home_url', 'get_site_url', 'get_bloginfo', 'is_plugin_active', 'maybe_unserialize', 'unserialize',
		// Functions of the core that read an option (Codex, round 12:
		// esc_attr() reads blog_charset through the cache) or a stored post.
		'esc_attr', 'esc_html', 'esc_textarea', 'esc_js', 'esc_xml', 'esc_url', 'esc_url_raw', 'esc_attr_e', 'esc_html_e',
		'_wp_specialchars', 'wp_check_invalid_utf8', 'wp_kses', 'wp_kses_post', 'wp_kses_data', 'sanitize_title',
		'sanitize_title_for_query', 'remove_accents', 'url_to_postid', 'get_page_by_path', 'get_permalink',
		'resolve_option', 'option_snapshot', 'option_write_refused', 'detect_all', 'markers_found', 'signature_active', 'signature_data_version', 'primary',
	);

	/** @return array{0:array<string,array<string,int>>,1:array<string,string[]>} file => call => count; file => texts of READING. */
	private static function scan(): array {
		$files    = glob( dirname( __DIR__ ) . '/includes/sync/*.php' );
		$declared = array();
		$methods  = array();
		$instance = array();
		$parents  = array();
		foreach ( $files as $file ) {
			$tokens = token_get_all( (string) file_get_contents( $file ) );
			foreach ( $tokens as $i => $token ) {
				if ( is_array( $token ) && T_CLASS === $token[0] ) {
					$name              = self::next_name( $tokens, $i );
					$declared[ $name ] = true;
					$at                = $i;
					while ( isset( $tokens[ $at ] ) && '{' !== $tokens[ $at ] ) {
						if ( is_array( $tokens[ $at ] ) && T_EXTENDS === $tokens[ $at ][0] ) {
							$parents[ basename( $file ) ][] = self::next_name( $tokens, $at );
						}
						++$at;
					}
				}
				if ( is_array( $token ) && T_FUNCTION === $token[0] && '(' !== self::after( $tokens, $i ) ) {
					// A method or function by its name; a closure (function () use
					// (…) {) declares none, and the first name inside it is a call.
					$methods[ self::next_name( $tokens, $i ) ] = true;
					// Called with -> only where it is not static: a static
					// method named like one of another object (prepare() of the
					// swap, $wpdb->prepare()) hides no call through ->.
					$modifier = self::before( $tokens, $i );
					if ( ! is_array( $modifier ) || T_STATIC !== $modifier[0] ) {
						$instance[ self::next_name( $tokens, $i ) ] = true;
					}
				}
			}
		}
		$calls = array();
		$texts = array();
		foreach ( $files as $file ) {
			$base   = basename( $file );
			$tokens = token_get_all( (string) file_get_contents( $file ) );
			$count  = count( $tokens );
			for ( $i = 0; $i < $count; $i++ ) {
				$token = $tokens[ $i ];
				if ( is_array( $token ) && T_CONSTANT_ENCAPSED_STRING === $token[0] && in_array( substr( $token[1], 1, -1 ), self::READING, true ) ) {
					$texts[ $base ][] = substr( $token[1], 1, -1 );
					continue;
				}
				if ( ! is_array( $token ) || ! in_array( $token[0], array( T_STRING, T_NAME_FULLY_QUALIFIED ), true ) || '(' !== self::after( $tokens, $i ) ) {
					continue;
				}
				$name = ltrim( $token[1], '\\' );
				$prev = self::before( $tokens, $i );
				if ( is_array( $prev ) && T_FUNCTION === $prev[0] ) {
					continue;
				}
				if ( is_array( $prev ) && T_NEW === $prev[0] ) {
					$call = isset( $declared[ $name ] ) || 'self' === $name ? '' : 'new ' . $name;
				} elseif ( is_array( $prev ) && in_array( $prev[0], array( T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR ), true ) ) {
					$call = isset( $instance[ $name ] ) ? '' : '->' . $name;
				} elseif ( is_array( $prev ) && T_DOUBLE_COLON === $prev[0] ) {
					$class = self::before( $tokens, self::index_before( $tokens, $i ) );
					$class = is_array( $class ) ? ltrim( $class[1], '\\' ) : '';
					if ( in_array( $class, array( 'self', 'static', 'parent' ), true ) ) {
						$call = isset( $methods[ $name ] ) ? '' : ( $parents[ $base ][0] ?? '?' ) . '::' . $name;
					} elseif ( '$w' === $class ) {
						// The write side of a kind (AB_MCP_Sync_Engine::writer(), branch 9):
						// one of the registration (AB_MCP_Sync_Writers), classes declared
						// here, and $w is assigned from writer() or writer_of() only
						// (testTheWriteSideOfAKindIsAClassOfTheTakeover).
						$call = '';
					} else {
						$call = isset( $declared[ $class ] ) ? '' : $class . '::' . $name;
					}
				} else {
					$call = function_exists( $name ) && ( new \ReflectionFunction( $name ) )->isInternal() && 'unserialize' !== $name ? '' : $name;
				}
				if ( '' !== $call ) {
					$calls[ $base ][ $call ] = ( $calls[ $base ][ $call ] ?? 0 ) + 1;
				}
			}
		}
		ksort( $calls );
		return array( $calls, $texts );
	}

	/** @param array $tokens Tokens. */
	private static function next_name( array $tokens, int $i ): string {
		for ( $j = $i + 1; isset( $tokens[ $j ] ); $j++ ) {
			if ( is_array( $tokens[ $j ] ) && in_array( $tokens[ $j ][0], array( T_STRING, T_NAME_FULLY_QUALIFIED ), true ) ) {
				return ltrim( $tokens[ $j ][1], '\\' );
			}
		}
		return '';
	}

	/** @param array $tokens Tokens. */
	private static function after( array $tokens, int $i ) {
		for ( $j = $i + 1; isset( $tokens[ $j ] ); $j++ ) {
			if ( ! is_array( $tokens[ $j ] ) || T_WHITESPACE !== $tokens[ $j ][0] ) {
				return $tokens[ $j ];
			}
		}
		return null;
	}

	/** @param array $tokens Tokens. */
	private static function index_before( array $tokens, int $i ): int {
		for ( $j = $i - 1; $j >= 0; $j-- ) {
			if ( ! is_array( $tokens[ $j ] ) || T_WHITESPACE !== $tokens[ $j ][0] ) {
				return $j;
			}
		}
		return 0;
	}

	/** @param array $tokens Tokens. */
	private static function before( array $tokens, int $i ) {
		return $tokens[ self::index_before( $tokens, $i ) ] ?? null;
	}

	public function testTheWriteSideOfAKindIsAClassOfTheTakeover(): void {
		// The calls through $w (branch 9) count as calls of a class declared
		// under includes/sync/ (scan()): so every writer of the registration
		// (AB_MCP_Sync_Writers::all(), each kind and subtype, as the engine
		// registers it as it loads) is one, and $w is assigned nowhere but
		// from AB_MCP_Sync_Engine::writer() or writer_of(), which answer from
		// the registration.
		$all = \AB_MCP_Sync_Writers::all();
		self::assertNotSame( array(), $all, 'The engine registers its writers as it loads.' );
		foreach ( $all as $kind => $classes ) {
			foreach ( $classes as $subtype => $class ) {
				self::assertTrue( class_exists( $class ), "$kind $subtype" );
				self::assertStringStartsWith( dirname( __DIR__ ) . '/includes/sync/', (string) ( new \ReflectionClass( $class ) )->getFileName(), "$kind $subtype" );
			}
		}
		$assigned = 0;
		foreach ( glob( dirname( __DIR__ ) . '/includes/sync/*.php' ) as $file ) {
			$text = (string) file_get_contents( $file );
			if ( false === strpos( $text, '$w::' ) ) {
				// A file that calls nothing through $w may name a variable so
				// (the nodes of AB_MCP_Sync_Decision::cycles()).
				continue;
			}
			foreach ( preg_split( '/\R/', $text ) as $n => $line ) {
				if ( 1 === preg_match( '/\$w\s*=(?!=)/', $line ) ) {
					++$assigned;
					self::assertMatchesRegularExpression( '/\$w\s*=\s*(self::writer(_of)?|AB_MCP_Sync_Engine::writer(_of)?)\(/', $line, basename( $file ) . ':' . ( $n + 1 ) );
				}
			}
		}
		self::assertGreaterThan( 0, $assigned );
	}

	public function testEveryCallIsAllowedWithItsReasonOrAnExceptionWithItsCount(): void {
		list( $calls ) = self::scan();
		$outside       = array();
		$used          = array();
		foreach ( $calls as $file => $names ) {
			foreach ( $names as $call => $count ) {
				if ( isset( self::ALLOWED[ $call ] ) ) {
					$used[ $call ] = true;
					continue;
				}
				$outside[ $file ][ $call ] = $count;
			}
		}
		$want = array();
		foreach ( self::EXCEPTIONS as $file => $functions ) {
			foreach ( $functions as $function => list( $count, $reason ) ) {
				self::assertNotSame( '', $reason );
				$want[ $file ][ $function ] = $count;
			}
		}
		foreach ( array( &$want, &$outside ) as &$list ) {
			ksort( $list );
			foreach ( $list as &$names ) {
				ksort( $names );
			}
			unset( $names );
		}
		unset( $list );
		self::assertSame( $want, $outside, 'A call under includes/sync/ reads no stored value (ALLOWED, with the reason) or stands on EXCEPTIONS with its count and reason.' );
		foreach ( self::ALLOWED as $call => $reason ) {
			self::assertNotSame( '', $reason, $call );
		}
		self::assertSame( array(), array_values( array_diff( array_keys( self::ALLOWED ), array_keys( $used ) ) ), 'Every entry of ALLOWED is called.' );
	}

	public function testNoTextNamesAFunctionThatReads(): void {
		list( , $texts ) = self::scan();
		self::assertSame( array(), $texts );
	}

	public function testTheScanSeesTheCodeAtAll(): void {
		list( $calls ) = self::scan();
		self::assertGreaterThan( 10, count( glob( dirname( __DIR__ ) . '/includes/sync/*.php' ) ) );
		self::assertSame( 2, $calls['class-sync-media.php']['has_filter'] ?? 0, 'A function call.' );
		self::assertArrayHasKey( 'AB_MCP_Undo_Meta::rows', $calls['class-sync-rows.php'], 'A static call.' );
		self::assertArrayHasKey( 'AB_MCP_Option_Guard::is_blocked', $calls['class-sync-option-schema.php'], 'A call through self:: of a parent.' );
		self::assertArrayHasKey( '->next_tag', $calls['class-sync-html.php'], 'A method.' );
		self::assertArrayHasKey( 'new WP_Block_Parser', $calls['class-sync-refs.php'], 'A constructor.' );
		self::assertArrayNotHasKey( 'strpos', $calls['class-sync-refs.php'], 'PHP\'s own functions are not counted.' );
	}
}
