<?php
/**
 * Staging: the tools around a staging site (free since 4.15.0).
 *
 * The first of them makes a staging copy private, ends a sharing or opens
 * the copy (AB_MCP_Preview_Protection); a person shares it, with a click on
 * the page, and no answer here carries a password. The second reports where
 * the site stands on the way to a staging site and what to do next
 * (AB_MCP_Staging).
 * With the second come the guided prompt staging_workflow and, in the
 * server instructions, the question whether to work on staging first.
 * The group «Staging» grows with the later stages of the staging workflow:
 * since Z8 the packages of the takeover (wp_site_export, wp_site_export_chunk
 * on the staging site, wp_site_import_chunk on the production site;
 * AB_MCP_Sync_Export, AB_MCP_Sync_Import), the object pairs
 * (wp_site_pairs on the production site; AB_MCP_Sync_Pairs_Tool), the
 * report (wp_site_diff on the production site; AB_MCP_Sync_Report), the run
 * that writes objects of a report onto the production site (wp_site_push;
 * AB_MCP_Sync_Push, AB_MCP_Sync_Engine) and the way back for what a run
 * wrote (wp_site_revert; AB_MCP_Sync_Revert).
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-tools-base.php';
require_once dirname( __DIR__ ) . '/class-preview-protection.php';
require_once dirname( __DIR__ ) . '/class-staging.php';

/**
 * Class AB_MCP_Tools_Staging
 */
class AB_MCP_Tools_Staging extends AB_MCP_Tools_Base {

	/**
	 * The purposes of the packages wp_site_export makes and
	 * wp_site_import_chunk takes on this site: AB_MCP_Sync_Export::PURPOSES,
	 * code only where a packer of code is registered (AB_MCP_Sync_Packers).
	 * Named here so that registering the tools loads no class of the
	 * takeover; a test holds them equal.
	 */
	const EXPORT_PURPOSES = array( 'inventory', 'env', 'objects', 'media', 'code' );

	/**
	 * Whether a plugin on this site registers a packer of code: one is hooked
	 * at the action at which AB_MCP_Sync_Packers::of() asks for the packers
	 * (ab_mcp_sync_packers; code is the one purpose with a packer). Read with
	 * has_action(), so that registering the tools loads no class of the
	 * takeover and fires no action (part 9.5a of the move).
	 *
	 * @return bool
	 */
	private static function code_packer() {
		return (bool) has_action( 'ab_mcp_sync_packers' );
	}

	/**
	 * Register tools.
	 *
	 * @param AB_MCP_Tool_Registry $r Registry.
	 */
	public static function register( AB_MCP_Tool_Registry $r ) {
		// Without a packer of code the texts of the packages name the purposes this site offers alone; with one, as before (part 9.5a of the move, variant A).
		$code     = self::code_packer();
		$purposes = $code ? self::EXPORT_PURPOSES : array_values( array_diff( self::EXPORT_PURPOSES, array( 'code' ) ) );
		// In Free the person takes over on the page, and the texts of wp_site_push and wp_site_revert say so («KI nur mit Pro», N6); the small class of the edition loads nothing of the takeover.
		require_once dirname( __DIR__ ) . '/sync/class-sync-ai-run.php';
		$ai = AB_MCP_Sync_AI_Run::allowed();
		$r->register(
			'wp_set_preview_protection',
			array(
				'description' => 'Make this staging copy private, end a sharing that runs, or open the copy to everyone. While it is private, only people who can log in to it see it: every other visitor gets a page that says so (HTTP 401) instead of every page, post, archive, feed, search, the sitemaps of SEO plugins and the AJAX answers of plugins for visitors (admin-ajax.php, admin-post.php and the ?wc-ajax= of WooCommerce; the heartbeat and the password generator of the core keep answering), and the public REST API (wp/v2, oembed/1.0 and every other namespace) answers such a visitor 401 as well. This tool never gives a password. A person shares the copy with one: “Share with a password” on the page AlphaBridge → Staging of this copy. While it is shared, whoever has the password sees the copy, and a browser cookie remembers them for 14 days at most; at the end of the sharing the copy is private again by itself. Only a site confirmed as a staging copy is made private; on any other site this tool only switches the protection off. Making the copy private also sets the search engine visibility to discouraged (blog_public=0; the earlier value is remembered and written back when the copy is opened), sends X-Robots-Tag: noindex on every answer, marks every answer as not cacheable and empties the page cache of the supported caching plugins. What stays reachable: this MCP endpoint and the sign-in of apps, wp-admin and wp-login.php, the REST root /wp-json/ (the hub reads it to find the endpoint), the OAuth documents below /.well-known/, and the REST API for signed-in users and application passwords, so Gutenberg, the hub and the connected assistants keep working. What it does not cover: files under /wp-content/uploads/, which the web server delivers without PHP, stay reachable by their address unless a rule of the server closes that folder; caches outside PHP (a host cache, Cloudflare APO, a CDN) are not emptied; what a plugin answers before WordPress has parsed the request is not held back (the payment callbacks of the wc-api of WooCommerce, a download over ?download_file= and other handlers on init or wp_loaded), nor is pingback.ping of xmlrpc.php, which needs no login; the shared password identifies nobody, so the protection suits a staging site shown to a client, not confidential data. Deactivating the plugin lifts the protection and writes the search engine visibility back; activating it again restores both, and a sharing whose end has not come runs on. For the few requests WordPress serves without loading plugins (wp-activate.php) the plugin keeps a small must-use loader in wp-content/mu-plugins/ while the protection is on; where that folder cannot be written, not_covered says so and loader_source holds the file to create by hand. Returns enabled, changed, shared, shared_until and last_shared_until (UTC; empty without an end and where there was none), to_share (while the copy is private: how a person shares it) or shared_note, blog_public, blog_public_before, since, set_by, page_cache and not_covered, and kept with kept_note where switching off changed nothing. Needs manage_options and write access.',
				'capability'  => 'manage_options',
				// Private hides the copy from visitors and open shows it to
				// them; the same call takes either back, and nothing of the
				// site is overwritten. A sharing that was ended is shared anew
				// by a person, with one click.
				'destructive' => false,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'enabled' => array(
							'type'        => 'boolean',
							'description' => 'true makes an open copy private; one that is private or shared already stays as it is, and the answer says until when it is shared. false opens the copy to everyone and writes the earlier search engine visibility back. When omitted, the state stays as it is and the answer reports it.',
						),
						'private' => array(
							'type'        => 'boolean',
							'description' => 'true makes the copy private also while it is shared: its password and every browser it let in stop working at once. It goes before enabled. Default false.',
						),
					),
				),
				'callback'    => array( __CLASS__, 'set_preview_protection' ),
			)
		);

		$r->register(
			'wp_staging_status',
			array(
				'description' => 'Report where this site stands on the way to a staging site, and what to do next. Returns role: the role a person confirmed (production, staging, or unconfirmed, which counts as the production site), with who confirmed it, when and where (the page AlphaBridge → Staging or the hub), and inherited where a role is stored but was not confirmed at this address (the role stored, the reason: push where its pair names this site, as after a host pushed the staging site to live, else address; and a note to pass on), and a suggestion from what the site shows: the environment type WordPress reports, an address beginning with staging., stage., dev. or test. or ending in .test, .local or .localhost, the password protection, the search engine visibility. A suggestion is never proof; only a person confirms the role, on the page AlphaBridge → Staging or in the hub. Returns pair (the other site of the pair, its role and who confirmed it where, or null), host (chosen by the person, detected from what the server shows with the evidence, or unknown; guide: the address of the host\'s own guide to its staging function where one is known, else null), preview_protection (enabled, since; whether the copy is shared with a password, shared_until, and last_shared_until where a sharing is over, in UTC, each empty where there is none; never the password), blog_public, checklist (role confirmed, staging site there and answering, password protection on the staging site, pair set: each with done true, false, or null where it is decided on the other site or not checked yet, its finding and, while open, numbered steps), next_step (the first open step with a direct link, to pass on to the person), warnings and transfer: the takeover from the staging site, by side (staging: its key with the fingerprint, or null; production: the key of the staging site active or prepared with its fingerprint, whether the tables of the takeover are there, and the run that is not closed with its state, steps by state and the way; for an interrupted run, or one whose begun step lost its request, its journal: each step with its parts and their states, the rest: the steps not run with their objects, the objects left as a rest and the unclear steps; none: not paired), with next, the way on. Where this site is not the staging site, transfer.store is the protected store as its record holds it, not checked anew (recorded, where, checked, proved, and code: whether plugins and themes go into it there), and where this installation reads the open swaps of code, transfer.code names each open swap with its unit, run, step, target, where its old version is, its instruction and the way back (state read, or no_store where no store is recorded), or state unknown with the way. With check_partner=true it also asks the other site of the pair once whether AlphaBridge MCP answers there: one GET to its MCP endpoint without a token, only when every address of its host is public and tied to those addresses, not through a proxy, no redirect followed; the result is in partner_check. Reads only and changes nothing. Needs manage_options.',
				'capability'  => 'manage_options',
				'readonly'    => true,
				// With check_partner it asks another site, the one of the
				// pair; without, it reads this site only.
				'open_world'  => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'check_partner' => array(
							'type'        => 'boolean',
							'description' => 'true asks the other site of the pair whether AlphaBridge MCP answers there (one request to its stored address). Default false: nothing leaves this site.',
						),
					),
				),
				'callback'    => array( __CLASS__, 'staging_status' ),
			)
		);

		$r->register(
			'wp_site_export',
			array(
				'description' => 'On a confirmed staging site paired with a production site: make a package for that production site, signed with the key of this staging site and kept a day in the protected store of this site. With purpose=inventory the package holds the inventory of this site: each object with its identity, hash, references, size and whether it was read completely, no content. With purpose=objects, report_hash (from wp_site_diff on the production site) and refs (kind and ref of each object as the report names the staging side, at most 2000) it holds those objects with their content for a run of wp_site_push on the production site: for a post its row, meta rows and terms as stored, with its canonical form and hash, so the production site writes exactly what the report compared; the manifest names the report, and the production site reads the package for that report only; in this version the engines of the kinds post, term and attachment export, every other kind refuses with its stage. With purpose=media, report_hash and refs (attachments of the report, kind attachment and ref) it holds the files of those attachments for the same run: every file of the file list of each (the main file, its sizes, the original of a scaled image, the edits), each in pieces checked against its size and SHA-256, whole attachments up to 48 MiB a package; media in the answer names the attachments packed, those left for another package (left), those larger than one package (too_large: upload them by hand on the production site) and those whose file list does not read whole (unread).' . ( $code ? ' With purpose=code, report_hash and refs (units of code and files of the report: kind plugin or theme, ref its folder or file; kind mu_plugin, language or upload where the packer of code takes those files over, ref the must-use file or folder by its name, a language file or a file of the uploads by its path below the folder of its kind; fonts never; paths the files the production site named as missing there; without paths every file) it holds those files of those units for the stage of the production site, each in pieces checked against its size and SHA-256 as this site reads the unit now, up to 48 MiB of files a package; code in the answer names the units packed, the files left for another package (left: one unit may lie in several), files larger than one package (too_large) and units not packed (unread: not read whole, AlphaBridge itself or its own files, a path asked for missing, or a path whose name a credential holds).' : '' ) . ' With purpose=env it holds the environment of this site, for wp_site_diff: the version of WordPress and the language; each plugin and theme with its version and whether it runs, and each plugin, theme, must-use file or folder, language file, font file and file of the uploads at their top level or in a year folder outside the file lists of attachments read whole, each of its files by its path, size and SHA-256 (AlphaBridge itself by its version only, not hashed); each drop-in with its SHA-256; the other folders at the top of uploads counted and summed, never read; each table with the prefix that neither WordPress nor the takeover covers, with its rows and the SHA-256 of its schema, none of its rows; the host: the versions of PHP and the database, the object cache, the WordPress block of the .htaccess and the must-use loader of AlphaBridge by their SHA-256, and a fixed list of constants that holds no secret (never a key, salt, password or the access to the database); with attachment_lists=true also the file lists of the attachments by folder (their SHA-256), which the production site needs to offer a file of the uploads that only one site has: set it where both sites run AlphaBridge MCP 4.22.0 or later and the files of the uploads are to be taken over, on every call of the series (a production site with an earlier version refuses a package with them). Only what the calling account may read goes in (content with read_post or edit_post, and edit_post where it is not public; terms of a taxonomy that is not public with edit_term; menus, widgets, theme mods and the additional CSS with edit_theme_options; options with manage_options); the rest is counted and named in withheld, and its kinds are not complete. An object whose name is the name of a credential is left out and counted, one with a credential in it carries only its identity, status and locks with their reasons (credentials). One call reads as far as 60 seconds and 4000 objects (or lines of the environment) reach; when the answer carries a cursor, call again with it for the next package of the same purpose (on a large site the first packages of the inventory may hold no object, while this site works out the identities of its objects; a large uploads folder is counted over several packages of the environment). Returns package_id, objects, bytes, chunks, kinds (each kind and subtype, complete true where the package holds every object of it), withheld (count, the objects named with the capability they need, and the way), credentials (names left out, units left out, objects held), expires, manifest (pass it unchanged to wp_site_import_chunk on the production site) and fetch: per chunk a fetch address signed by this site and valid for 10 minutes, with which the production site fetches the chunk itself over https (pass fetch unchanged to wp_site_import_chunk). With package_id instead, it returns that package of this account again, with fresh fetch addresses for chunks still missing. Limit: whoever sees a fetch address within its 10 minutes can read that chunk. Changes nothing on the site but its protected store. Refused on a multisite network. Needs manage_options and the access level Full.',
				'capability'  => 'manage_options',
				'readonly'    => false,
				'destructive' => false,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'purpose'    => array(
							'type'        => 'string',
							'enum'        => $purposes,
							'description' => $code ? 'What the package is for: inventory (the inventory of this staging site), env (its environment, for wp_site_diff), objects (the objects of a report with their content, for wp_site_push; with report_hash and refs), media (the files of the attachments of a report, for wp_site_push; with report_hash and refs of kind attachment) or code (the files of plugins and themes of a report the production site lacks; with report_hash and refs of kind plugin or theme, each with the paths the production site named).' : 'What the package is for: inventory (the inventory of this staging site), env (its environment, for wp_site_diff), objects (the objects of a report with their content, for wp_site_push; with report_hash and refs) or media (the files of the attachments of a report, for wp_site_push; with report_hash and refs of kind attachment).',
						),
						'cursor'     => array(
							'type'        => 'object',
							'description' => 'The cursor of the answer before, unchanged, for the next package of the same purpose; without it, the first package.',
						),
						'report_hash' => array(
							'type'        => 'string',
							'description' => $code ? 'purpose=objects, media or code: the report_hash of the report of the production site (wp_site_diff) the objects are for.' : 'purpose=objects or media: the report_hash of the report of the production site (wp_site_diff) the objects are for.',
						),
						'refs'       => array(
							'type'        => 'array',
							'description' => $code ? 'purpose=objects, media or code: the objects to pack, each with kind and ref as the entries of the report name the staging side (staging.ref); for media the attachments; for code plugins and themes (kind plugin or theme, ref its folder or file) with paths, the files of it the production site lacks (left out: every file); at most 2000.' : 'purpose=objects or media: the objects to pack, each with kind and ref as the entries of the report name the staging side (staging.ref); for media the attachments; at most 2000.',
							'items'       => array(
								'type'       => 'object',
								'properties' => array(
									'kind'  => array( 'type' => 'string' ),
									'ref'   => array( 'type' => 'string' ),
									'paths' => array(
										'type'  => 'array',
										'items' => array( 'type' => 'string' ),
									),
								),
							),
						),
						'package_id' => array(
							'type'        => 'string',
							'description' => 'A package made before by this account (32 hex): returned again with fresh fetch addresses; purpose and cursor are then not needed.',
						),
						'attachment_lists' => array(
							'type'        => 'boolean',
							'description' => 'purpose=env: true adds the file lists of the attachments by folder (their SHA-256), which the production site needs to offer a file of the uploads that only one site has (made or removed there); it holds for the call it comes with, so it belongs on every call of the series, with the cursor as well. For sites that both run AlphaBridge MCP 4.22.0 or later, where the files of the uploads are to be taken over: a production site with an earlier version refuses the whole package. Default false: without the lists, the production site locks every file of the uploads that only one site has (files:media_file).',
						),
					),
				),
				'callback'    => array( __CLASS__, 'site_export' ),
			)
		);

		$r->register(
			'wp_site_export_chunk',
			array(
				'description' => 'On the staging site: give one chunk of a package this account made with wp_site_export, as base64, for the relay: pass package_id, chunk and data unchanged to wp_site_import_chunk on the production site. A chunk is at most 5 MiB, its base64 about 7 MB, so the relay suits a client that hands data on without passing it through the model (a script, Claude Code); a chat client cannot carry it. The direct way (fetch addresses, wp_site_import_chunk with fetch) needs no relay. Refused unless the request comes over https, where this site has a public address. Returns package_id, chunk, bytes, sha256 and data. Changes nothing. Needs manage_options and the access level Full.',
				'capability'  => 'manage_options',
				'readonly'    => false,
				'destructive' => false,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'package_id' => array(
							'type'        => 'string',
							'description' => 'The package, as wp_site_export named it (32 hex).',
						),
						'chunk'      => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'description' => 'The chunk, from 0 to chunks - 1 of the answer of wp_site_export.',
						),
					),
					'required'   => array( 'package_id', 'chunk' ),
				),
				'callback'    => array( __CLASS__, 'site_export_chunk' ),
			)
		);

		$r->register(
			'wp_site_import_chunk',
			array(
				'description' => 'On the production site: take a package of the staging site it is paired with: of its inventory (purpose=inventory), of its environment (purpose=env, for wp_site_diff), ' . ( $code ? 'of objects for a report (purpose=objects with report_hash, for wp_site_push: the package is read for that report only) of the files of its attachments (purpose=media with report_hash, likewise) or of the files of its plugins and themes (purpose=code with report_hash, likewise, for the stage of a unit of code).' : 'of objects for a report (purpose=objects with report_hash, for wp_site_push: the package is read for that report only) or of the files of its attachments (purpose=media with report_hash, likewise).' ) . ' The call that begins a package passes package_id, manifest and purpose as wp_site_export gave them; this site checks the manifest (signed with the key of the staging site a person confirmed on the page AlphaBridge → Staging, for the address of this site exactly, from the stored address of the staging site exactly, made less than a day ago) and keeps it. Each call then either hands over one chunk (chunk and data from wp_site_export_chunk; only over https where this site has a public address) or passes fetch (the fetch addresses from wp_site_export): this site then fetches the chunks itself from the staging site over https, at an address it builds from the stored address of the staging site, following no redirect, for up to 60 seconds a call. Every chunk is checked against its SHA-256 in the manifest before it is kept; once all are there, the package is checked whole and unpacked within limits (8 MiB raw per object, a depth of 64, 5000 objects, 256 MiB a package; a chunk that inflates past what its manifest declares, or is not one whole gzip, is refused), each line checked again for the structure of a line of the inventory or of the environment (its fields, types and fixed lists; names are taken with any characters and length), ' . ( $code ? 'or for a package of media or of code each piece of a file in its order and size and each file against its SHA-256 (of code: each unit named in the manifest): a package' : 'or for a package of media each piece of a file in its order and size and each file against its SHA-256: a package' ) . ' whose structure does not hold is removed with the way. An object whose name is the name of a credential by the rules of this site, or a line with a credential written into one of its names (a slug, a place, a login; also encoded, as in base64), is counted as held with the reason, never with a name (held), as is a name of the environment (a file, a plugin, a theme, a table) with a credential written into it, and the package goes on. A package belongs to the account and the connection (the token) that began it; another one begins its own. Returns chunks, received, missing (call again for those, with fresh fetch addresses after 10 minutes), complete, held once complete, and failed with the reason for each chunk a fetch did not bring. Writes nothing but the protected store of this site, where the package is kept a day; what is in it is taken over only by the takeover. Refused on a multisite network. Needs manage_options and the access level Full.',
				'capability'  => 'manage_options',
				'readonly'    => false,
				'destructive' => false,
				// With fetch it asks the staging site of the pair.
				'open_world'  => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'package_id'  => array(
							'type'        => 'string',
							'description' => 'The package, as wp_site_export named it (32 hex).',
						),
						'manifest'    => array(
							'type'        => 'object',
							'description' => 'The manifest from the answer of wp_site_export, unchanged (manifest and signature). Required while this site holds no package of that id yet.',
							'properties'  => array(
								'manifest'  => array( 'type' => 'string' ),
								'signature' => array( 'type' => 'string' ),
							),
						),
						'purpose'     => array(
							'type'        => 'string',
							'enum'        => $purposes,
							'description' => $code ? 'What the package is read for, as wp_site_export made it; with the manifest: inventory, env, objects, media or code.' : 'What the package is read for, as wp_site_export made it; with the manifest: inventory, env, objects or media.',
						),
						'report_hash' => array(
							'type'        => 'string',
							'description' => $code ? 'purpose=objects, media or code, with the manifest: the report_hash of the report (wp_site_diff) the package is for; the manifest must name the same.' : 'purpose=objects or media, with the manifest: the report_hash of the report (wp_site_diff) the package is for; the manifest must name the same.',
						),
						'chunk'       => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'description' => 'Relay: the chunk data holds.',
						),
						'data'        => array(
							'type'        => 'string',
							'description' => 'Relay: the chunk as base64, unchanged from wp_site_export_chunk.',
						),
						'fetch'       => array(
							'type'        => 'array',
							'description' => 'Direct: the fetch addresses from the answer of wp_site_export, unchanged.',
							'items'       => array(
								'type'       => 'object',
								'properties' => array(
									'chunk'     => array( 'type' => 'integer' ),
									'expires'   => array( 'type' => 'integer' ),
									'signature' => array( 'type' => 'string' ),
								),
							),
						),
					),
					'required'   => array( 'package_id' ),
				),
				'callback'    => array( __CLASS__, 'site_import_chunk' ),
			)
		);

		$r->register(
			'wp_site_pairs',
			array(
				'description' => 'On the production site: pair the objects of this site with those of its staging site, where the staging site is no copy made with the same ids. action=propose with packages (the package_ids of the inventory of the staging site this site took over completely with wp_site_import_chunk: one package, or the packages of one series) compares that inventory with the inventory of this site, read in parts of at most 4000 objects and 45 seconds a call (call again with action=propose and the proposal_id until done is true), and proposes by kind and identity (post type, theme, slug, language and the path of parents; taxonomy, slug and language; the menu, target and parent item of a menu item, not its position; the name of an option or area; the stylesheet of the additional CSS), comparing the content with each reference by id naming its target by identity (an identity another object of the same site has as well names none; a custom link by its address and label; a whole number of a stored value that hits an object, such as an image id of a builder or field, compared by that object as well), so the same objects with other ids on the two sites are equal: equal (the same identity and content), differs (the same identity, other content), uncertain (an identity that is there more than once on a site, also where a package holds only one of them; the same slug on another path of parents, a path of parents not known whole, a post without a slug, a menu item whose target or parent has no identity of its own): paired only by a choice of the person, never by itself, realign (a pair that is unclear or residual: both sides now as its new bases), staging_only and live_only (no counterpart; live_only only where the inventory of the staging site holds every object of that kind, else not_compared), not_compared (with the reason: a row not read, a name no pair holds, an option the takeover never reads, an object a credential holds) and held (a name holds a credential: shown by the SHA-256 of its ref only, never paired). Objects of a pair are not proposed again, and an active pair whose bases are of another version of the comparison data is worked out again where both objects are at hand (equal → new bases, else unclear). With environment as well (the package_ids of the environment of the staging site, wp_site_export with purpose=env there and wp_site_import_chunk with purpose=env here, one whole series in its order), this site reads its own environment too, in parts within the same calls, and proposes its units (kind plugin, theme, theme_choice for the theme that runs, mu_plugin for a must-use file or folder, language for a language file, upload for a file of the uploads outside the file lists of attachments, font for a file of the font library), each by its name or its path below its folder, both sides read whole with the manifest of every file (unit true): equal (the same files and, for a plugin, the same main files running), differs (a part differs: files, or which main files or theme run; with the parts, the paths that differ and a note), realign (the pair of a unit that is unclear or residual, or an active one with a part whose decision waits or can change: open, kept apart, changed here or alike, in conflict, or changed on staging by live_base), staging_only and live_only (on one side only: never paired, no base made up for the other side), not_compared (a side not read whole, a lock, AlphaBridge itself, a name no pair holds; with why) and held. The answer carries counts, the first 200 entries and next_after (call again with proposal_id and after for the next ones). action=confirm with the proposal_id and select (entry numbers), categories (equal, differs, realign; at most 500 a call, after for the next part) or choices (for an uncertain entry: its staging_ref and live_ref) makes the pairs: equal as active, differs and a chosen pair of other content as unclear, realign as active with the states of both sides now. A unit is paired as active part by part: select confirms its parts that are the same (equal); a part that differs takes a base only with the mode the person chose for it in units (entry, part, mode), after seeing the differences: live_base (the state of this site of that part is the base of both sides, so the difference counts as a change on staging; this proves no version both sites had, and data this site holds in the folder belongs to the base) or keep_apart (the difference as it is now is kept, not taken over; a later change counts again). A part not chosen stays as it is: without a base where it has none (open, unclear), and an active pair keeps the base of every other part byte for byte, so one decision is taken or changed alone. All in one transaction of the database, all or nothing (the table must use InnoDB); its token also covers the objects of this site as they are when confirmed. action=discard with pair_ids ends pairs, for any account with manage_options; their objects stay. action=list with after, kind and state lists the pairs. A proposal belongs to the account and connection that made it, holds as long as its packages (a day at most), and a new proposal of the same connection replaces it. Writes the table of object pairs and the protected store of this site only; no content of either site changes. Refused on a multisite network and without a confirmed key of a staging site. Needs manage_options and the access level Full.',
				'capability'  => 'manage_options',
				'readonly'    => false,
				'destructive' => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'action'      => array(
							'type'        => 'string',
							'enum'        => array( 'propose', 'confirm', 'discard', 'list' ),
							'description' => 'propose: work out or page a proposal; confirm: make the pairs chosen; discard: end pairs; list: the pairs.',
						),
						'packages'    => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => 'propose: the package_ids of the inventory of the staging site, taken over completely here, of one series.',
						),
						'environment' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => 'propose: the package_ids of the environment of the staging site (purpose=env), taken over completely here, one whole series in its order; with them, the units of the environment are proposed too: plugins, themes, the theme that runs, must-use files and folders, language files, files of the uploads and font files.',
						),
						'proposal_id' => array(
							'type'        => 'string',
							'description' => 'propose: go on with this proposal or page it; confirm: the proposal the entries are of.',
						),
						'after'       => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'description' => 'propose: the entries after this number; confirm with categories: the entries after this number; list: the pairs after this pair id.',
						),
						'select'      => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'description' => 'confirm: the numbers of the entries to pair (equal, differs or realign).',
						),
						'categories'  => array(
							'type'        => 'array',
							'items'       => array(
								'type' => 'string',
								'enum' => array( 'equal', 'differs', 'realign' ),
							),
							'description' => 'confirm: every entry of these categories after the number in after, at most 500 a call.',
						),
						'choices'     => array(
							'type'        => 'array',
							'description' => 'confirm: for an uncertain entry, the pair the person chose: entry, staging_ref and live_ref among its candidates.',
							'items'       => array(
								'type'       => 'object',
								'properties' => array(
									'entry'       => array( 'type' => 'integer' ),
									'staging_ref' => array( 'type' => 'string' ),
									'live_ref'    => array( 'type' => 'string' ),
								),
							),
						),
						'units'       => array(
							'type'        => 'array',
							'description' => 'confirm: for a part of a unit that differs (differs, or realign), the mode the person chose for that part, each part of an entry once: live_base or keep_apart. A part not named stays as it is.',
							'items'       => array(
								'type'       => 'object',
								'properties' => array(
									'entry' => array( 'type' => 'integer' ),
									'part'  => array(
										'type' => 'string',
										'enum' => array( 'files', 'activation' ),
									),
									'mode'  => array(
										'type' => 'string',
										'enum' => array( 'live_base', 'keep_apart' ),
									),
								),
							),
						),
						'pair_ids'    => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'description' => 'discard: the ids of the pairs to end, from action=list.',
						),
						'kind'        => array(
							'type'        => 'string',
							'description' => 'list: only pairs of this kind (post, term, attachment, menu, menu_item, widget_area, custom_css, option, theme_mod, plugin, theme, theme_choice, mu_plugin, language, upload, font).',
						),
						'state'       => array(
							'type'        => 'string',
							'enum'        => array( 'active', 'unclear', 'residual', 'deleted' ),
							'description' => 'list: only pairs in this state.',
						),
					),
					'required'   => array( 'action' ),
				),
				'confirm'     => array(
					'when'    => array( __CLASS__, 'pairs_when' ),
					'state'   => array( __CLASS__, 'pairs_state' ),
					'preview' => array( __CLASS__, 'pairs_preview' ),
					'note'    => 'action=confirm and action=discard run in two steps: without confirm_token such a call changes nothing and returns a preview with a confirm_token, and the same call with that token runs it; propose and list run at once. The token holds for this account and connection, while the proposal and the pairs it covers are unchanged. This guards against a call nobody meant; it does not make the change reversible.',
				),
				'callback'    => array( __CLASS__, 'site_pairs' ),
			)
		);

		$r->register(
			'wp_site_diff',
			array(
				'description' => 'On the production site: report what differs between this site and its staging site, object by object over every kind the takeover reads (posts of the core types, templates and navigations, terms, menus and their items, widget areas, the additional CSS, options and theme mods), and what a takeover would do with each. A report begins with packages: the package_ids of the inventory of the staging site that this site took over completely (wp_site_import_chunk), one package or the packages of one series. Checked first, each refusal with its way: this site is the confirmed production site with a staging site paired; the key of that staging site is confirmed by a person on the page AlphaBridge → Staging; each manifest is signed with that key, for this site and from its staging site exactly, not expired, of the same format and version of the comparison data; WordPress on the staging site is not newer than here (else update this site first, with wp_update_core). The inventory of this site is read in parts of at most 4000 objects and 60 seconds a call (call again with report_id until done is true). Each object pair is decided from the state of each side against its base (unchanged, changed, deleted, where the trash counts as deleted; a side the inventory does not hold whole is not compared, never deleted): equal, changed on staging (take_over), changed here (keep), changed on both differently (conflict: a person chooses) or alike, deleted on staging, deleted here. A pair that is unclear is treated as a conflict; a pair left as rest after a way back or an error (residual) is shown as rest, or as rest removed, and never taken over; a pair with a confirmed target (such as status draft) is compared against it and names it. Without a pair: only on staging (create), only here (keep), new on both sides (pair them first with wp_site_pairs). References an object needs are followed: one whose target is locked, unclear, without a pair or not in the inventory (an attachment, before media are compared) waits, and objects that need each other to be created are locked (mutual references). Not done, shown as locked with its reason and the stage that brings it: no object is deleted (an object deleted on staging shows as deleted on staging, taken over from Z8d; a font family or face of the font library removed on staging and unchanged here is offered for removal instead, remove, which a run takes only by its number in select, never with all=true), a menu with an item removed on staging and a widget area with an instance removed on staging are locked as a whole, and roles, Customizer changesets, options of plugins, theme mods other than the menu positions, documents of page builders other than six block libraries, post types and taxonomies of plugins, creating additional CSS and creating terms with meta are locked. With environment (the packages of the environment of the staging site, wp_site_export with purpose=env), this site reads its own environment as well, in parts within the same 60 seconds a call, and adds an entry of kind environment for each unit, drop-in, table, root of files and value of the host on either side. A unit is a plugin, a theme, a must-use file or folder, a language file, a font file or a file of the uploads at their top level or in a year folder outside the file lists of attachments (subtype plugin, theme, mu_plugin, language, font, upload), and the theme that runs (theme_choice); each is read whole, every file by its path, size and SHA-256, except AlphaBridge itself, shown by its version only, not hashed and never taken over. A unit is decided against the bases of its pair (wp_site_pairs): equal, differs with the paths, changed on staging, changed here, in conflict, only on one side, or not compared with why; its action is take_over, create, remove (a font file only by its number in select, never with all=true, after its family and faces), switch or switch_theme (where only which main files of a plugin run, or which theme runs, changed on staging), choose (a plugin or theme whose files changed on both sides since the base of its pair, no other part of it in conflict: staging_wins goes into a run of the code, bound to its files here as they are when that run is planned), keep, or locked with its reason and way (any other unit changed on both sides, a part without a base, code in the uploads, a file in the folder of the languages other than .mo, .po, .json and .l10n.php, a file that is or may be a file of an attachment on one site). ' . self::per_edition( $ai, ( $code ? 'A run of the code of wp_site_push takes over what the report offers of them. ' : 'Where this installation plans no run of the code, wp_site_push names such an entry as locked and writes nothing of it. ' ), ( $code ? 'A run of the code takes over what the report offers of them; in this edition the takeover is the one of the person on the page AlphaBridge → Staging. ' : 'Where this installation plans no run of the code, the takeover of the person on the page AlphaBridge → Staging names such an entry as locked and writes nothing of it. ' ) ) . 'A drop-in is equal or differs by its SHA-256; the core files of each site are checked against the checksums of api.wordpress.org for its version and language; a value of the host, the version of WordPress and the language are shown, same_value where they are the same on both sides (what lies behind a value is not compared); what is only counted or summed (tables of the same rows and schema, the caches a page builder writes under uploads per post ID of the same count and size) is counted, contents not compared, never equal; what could not be read whole is not compared, with why. Tables are locked (stage Z8d), the caches of page builders under uploads are never taken over (their builder writes them anew), a folder of uploads guarded on staging by a file of the server that this site lacks (in it, in a folder above it or, for a folder other than a year folder, at the top of uploads) is locked whole (files:guarded_folder: set up that file on this site, or remove it on staging, then make a new report), and the drop-ins and the values of the host are changed on the server, WordPress itself in wp-admin. Each lock names its stage, the step of the plan of AlphaBridge it belongs to, kept as a label of the answer, not a version to wait for: Z8 for a lock a person resolves (its reason names the way), Z8b for the code and the files of the site, which this version reads and compares (such a lock holds for what its reason names, such as a part without a base, the theme that runs or which plugins run), Z8c and Z8d for what no run of this version writes (fields without their rule, documents of other page builders, tables and further kinds); no hash and no value of a file is shown, a name of the environment with a credential written into it only by its SHA-256, and no constant that holds a secret is read. Without environment, the environment is one entry, not compared, with the way. Returns report_id, report_hash, done, counts (by result and action), blocked (each lock with its reason, stage and how many entries), pairs, staging, live, environment (packages, counts), wordpress, the first 200 entries (result, rule and row of the table, action, the state of each side, locks, waits_for, choices) and cursor (call again with report_id and cursor for the next entries). A name holding a credential is shown by the SHA-256 of its ref only. Writes nothing but the report into the protected store of this site, where it is kept for this account and connection at most a day and ends earlier with the earliest end of its packages; a new report of the same connection replaces it. Refused on a multisite network. Needs manage_options.',
				'capability'  => 'manage_options',
				'readonly'    => true,
				// It reads what the staging site packed, another site.
				'open_world'  => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'packages'    => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => 'To begin: the package_ids of the inventory of the staging site, taken over completely here, of one series.',
						),
						'environment' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => 'To begin, with packages: the package_ids of the environment of the staging site (wp_site_export with purpose=env), taken over completely here, of one series in its order. Without it, the environment is not compared.',
						),
						'report_id'   => array(
							'type'        => 'string',
							'description' => 'Go on with this report, or page it once it is done.',
						),
						'cursor'      => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'description' => 'With report_id: the entries after this number (the cursor of the answer before).',
						),
					),
				),
				'callback'    => array( __CLASS__, 'site_diff' ),
			)
		);

		if ( false === has_filter( 'ab_mcp_prompts', array( __CLASS__, 'add_prompt' ) ) ) {
			add_filter( 'ab_mcp_prompts', array( __CLASS__, 'add_prompt' ), 10, 2 );
		}
		$r->register(
			'wp_site_push',
			array(
				'description' => self::per_edition( $ai, 'On the production site: write objects of a report (wp_site_diff) from the staging site onto this site, one object per call, each under the lock of AlphaBridge with a backup and a journal, and keep the way back (wp_site_revert). action=plan with report_id, the entries to write (select: their numbers; or all=true for every entry a takeover writes), choices for conflicts (entry and choice: staging_wins writes the staging version, keep_live and leave_open write nothing), as_draft (entries taken over with the status draft: the one confirmed choice for a page of the top level that would be published or scheduled while a menu of this site adds pages by itself) and packages (the package_ids of the objects of the staging site for this report, made there with wp_site_export purpose=objects, and of the files of its attachments, purpose=media, each taken over here with wp_site_import_chunk): without confirm_token it answers with the preview (the steps, what is locked with its reason and stage, the means of the site) and a token; with the token it makes the run and answers with its run_id (a confirmed call that meets an open run of the same plan, account and connection gets that run). The preview names at most 200 steps (steps, an object with the files of this site it replaces in replaces) and counts them all (steps_total); the token releases the whole plan, every step and every file it replaces, also those the preview does not name, and the preview counts those (steps_not_shown, and the files they replace in replaces_not_shown). To show the person every step it releases, the preview of a plan of more than 200 steps goes in pages: the same call with steps_from and steps_plan (next_page names both) and without confirm_token shows the next 200; the token of every page releases the same whole plan, and a plan changed since the first page begins anew there (steps_anew). A run writes the kinds whose writer is registered on this site; an entry of any other kind is locked in the preview with its reason. Posts and pages: their row with status and dates, the meta of _wp_page_template and, on a post that is there, plain keys the account may edit, the terms of category, post_tag and post_format. Attachments with their files: a file this site lacks is laid exclusively (never over another file, which locks the attachment, as does a path another attachment of this site names), checked by its content against the types the account may upload; no file is ever overwritten or deleted, also not one the run laid, except a file the attachment here names already that the replacer of media files replaces, with a backup and a way back (the preview names it in replaces of the object), or an old size of an image the staging site no longer has (a size of its meta, never its file, a companion or a backup) whose file name no post, meta value or option of this site holds, which goes into the backup of its step and comes back on the way back where its place is empty (the preview names it in retires of the object; one still named, or not ruled out in time, stays where it is and is named in stays), and the files of a new attachment stay with it on the way back; an attachment that hangs under a post the same run creates gets its parent by a step of its own after that post. A meta key or taxonomy outside that rule, a new post with plain meta or a taken slug, a field WordPress would sanitize, an author without an account here and a reference without a counterpart are locked with their stage and are no step. No object is deleted, except a font family or font face removed on staging and unchanged here, chosen by its number in select (never with all=true, which names it in not_written; a plan of such entries alone needs no packages): where the writer of its kind takes it out, it does so under the lock where it is still as the report compared it, its rows and meta first into the backup of its step, read back (the preview names it in takes_out of the object), and the way back lays it in again; its font file goes with a later run of the code once no font face here names it, offered for removal by a report made with the environment of the staging site. No status stands in for a deletion. action=next runs the next step whose dependencies are done: first the check of everything before the first write (the means, the booking of the protected store, the lock, the packages against the report, every target as it is now, the rights, the status WordPress would store), which closes the run as aborted on one deviation; then one object per call: the object is locked against the writes of other users and processes through the WordPress API (the REST API, the trash and deletions, meta, the classic way; a change on a way the lock does not refuse, such as wp_publish_post() by the cron, terms on the classic way or SQL, can be lost between the check and the write), its state is backed up and read back, each part (row, meta key, taxonomy) is written through wp_insert_post(), wp_update_post() with both dates and edit_date, the metadata API and wp_set_object_terms(), read back from the rows under the same lock; where anything of the object deviates (a hook of this site changed a part, a call was refused, a part reads back other than its target), nothing of it is put back by itself: every part not as the backup is left as it is with its value before in the journal, the step and the pair are unclear, a person checks the object in wp-admin; else the object as a whole is read back against its target (the staging version with the confirmed choice), and its pair takes new bases (or is made); then the caches; then the check of the run (every written object against its target, a published object answering 200, the PHP probe, the error log: debug.log of wp-content, read only where it is a readable file), which closes the run as done or with findings. action=step runs a named step (refused while a dependency is open); action=status shows a run with its steps, journal, rests and calls (without run_id: the open run and the last runs); action=abort closes an open run (what it wrote stays; the way back is wp_site_revert). A run whose step began and whose request ended before it finished is interrupted: no step runs and no new run begins until a person closes it as checked on the page AlphaBridge → Staging or wp_site_revert takes its own parts back. A run belongs to the account and connection that made it. Each step answers within 60 seconds; a long check goes on over calls. ' . ( $code ? 'A plugin, a theme, the theme that runs and the files of the site (must-use, language, font and upload files) go in a run of the code of their own, which holds no step of the contents: chosen by their numbers in select (all=true leaves them out) and, where their code runs on this site, released by their numbers in accept. The new version comes from a package of code of the staging site (packages, purpose=code) or, for a plugin or theme wordpress.org serves, from wordpress.org; it is staged first, each file checked against the manifest of its unit (path, size, SHA-256), each PHP file by the parser up to 1 MiB (a larger one counts as unchecked, code:syntax_unchecked) and with php -l where a PHP command of the same version is on the server. The swap of a unit moves its old version into the backup of the run and the new one to its place under the lock of AlphaBridge; files that lay in its folder here and the new version lacks then lie only in the backup, as after an update in wp-admin (the preview names them by path), and come back with the way back (wp_site_revert) while the backup is kept. The single swap does not check the site after the renames and does not put the old version back by itself; where the new version fails fatally on every request, the answer of the swap names target, backup and the commands of the way by hand. It sets no maintenance mode and does not take the lock of the updates of WordPress: an update in the background, by hand or over WP-CLI of the same unit can run beside it, and an activation that begins after its last check is not seen. A swap on a slow server can run into the time limit of PHP; a call ended hard leaves the mark of the swap open in the protected store with its instruction, which wp_staging_status names. While the folder of the active theme is missing in an open swap, WordPress switches to its default theme on the next visit of Appearance → Themes or the Customizer; a plugin WordPress deactivates in an open swap or after it is not reported, and is activated again by hand in wp-admin or on the way back with accept. A plugin or theme whose files changed here and on staging since the base of its pair is a conflict (choose, where this installation plans a run of the code; otherwise it is locked with the way to update it by hand in wp-admin): with its number in select and staging_wins in choices the swap takes the version of the staging site in and its files here whole into the backup, bound to their hash when the plan is made; where they change before the swap (a plugin that keeps writing into its own folder: logs, caches), the step is locked: plan and choose again, or update it by hand in wp-admin. The check that closes a run of the code reads each swapped unit whole against the version its swap wrote, runs the PHP probe and reads the error log as every run; it closes the run as done or with findings and swaps nothing back. action=next runs the steps of language, font and upload files that follow one another in one call where the run of the code here allows it, one after the other, each a step of its own with its journal and way back, while the time of the call carries one more; every other step runs alone, and action=step runs the step it names.' : 'A plugin, a theme or a file of the site (must-use, language, font or upload file) is no step of the contents: chosen in select, it is named as locked in the preview where this installation plans no run of the code, all=true leaves it out, and a plan with numbers in accept or uninstall is refused.' ) . ' Refused on a multisite network and without a confirmed key of a staging site. Needs manage_options and the access level Full.',
					'On the production site: in this edition the person puts the staging state live on the page AlphaBridge → Staging («Put this state live», then «Yes, put live») and takes the last click back there («Undo»); every write has a backup, a journal and a check. This tool shows a run (action=status: its steps, journal, rests and calls; without run_id the open run and the last runs) and closes an open one (action=abort: what it wrote stays, and the person takes its pairs back on the page); action=plan, next and step write nothing and answer with the way of the person, with the address of the page. A run whose step began and whose request ended before it finished is interrupted: no step runs and no new run begins until a person closes it as checked on the page AlphaBridge → Staging, or, where its way back had begun, wp_site_revert leads that way back on. A run belongs to the account and connection that made it. Refused on a multisite network and without a confirmed key of a staging site. Needs manage_options and the access level Full.' ),
				'capability'  => 'manage_options',
				'readonly'    => false,
				'destructive' => true,
				'dangerous'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'action'    => array(
							'type'        => 'string',
							'enum'        => array( 'plan', 'next', 'step', 'status', 'abort' ),
							'description' => self::per_edition( $ai, 'plan: preview, then make the run (with confirm_token); next: run the next step; step: run a named step (seq); status: show a run; abort: close an open run.', 'status: show a run; abort: close an open run; plan, next, step: answered with the way of the person.' ),
						),
						'report_id' => array(
							'type'        => 'string',
							'description' => 'plan: the report of wp_site_diff the objects are of.',
						),
						'select'    => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'description' => 'plan: the numbers of the entries of the report to write (take_over or create).',
						),
						'all'       => array(
							'type'        => 'boolean',
							'description' => self::per_edition( $ai, 'plan: true takes every entry of the report whose action is take_over or create and whose kind has a writer registered on this site, such as posts and pages, and attachments with their files, also where the replacer of media files replaces a file of this site the attachment names (replaces in the preview), and each conflict with staging_wins in choices; a conflict without a choice and an entry the report keeps are left out, as are plugins, themes and the files of the site, and an entry it cannot write is named in not_written, and an entry it holds back (attachments that name the same file, a chosen entry that is locked, entries that depend on each other in a circle) in locked; the other entries are written, and only a plan with no entry left to write is refused. The token of such a plan releases every step of it, also those beyond the 200 the preview names on one page (steps_from shows the next page).', 'plan: true takes every entry of the report a takeover writes; in this edition action=plan writes nothing, makes no preview and no token, and answers with the way of the person on the page AlphaBridge → Staging.' ),
						),
						'choices'   => array(
							'type'        => 'array',
							'description' => 'plan: for a conflict, the choice of the person: entry and choice (staging_wins, keep_live, leave_open).',
							'items'       => array(
								'type'       => 'object',
								'properties' => array(
									'entry'  => array( 'type' => 'integer' ),
									'choice' => array(
										'type' => 'string',
										'enum' => array( 'staging_wins', 'keep_live', 'leave_open' ),
									),
								),
							),
						),
						'as_draft'  => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'description' => 'plan: the entries taken over with the status draft (the confirmed choice where a page of the top level would be published or scheduled while a menu adds pages by itself).',
						),
						'accept'    => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'description' => $code ? 'plan: of the units chosen in select, the numbers of those whose code runs on this site and whose swap the person releases: an active plugin, the theme that runs or its parent, every must-use file or folder and a language file .l10n.php (WordPress runs both); code of the unit, its new version too, runs in the swap. Without its number here such an entry is not taken over; all=true never takes it. A font file and a file of the uploads run no code and take no number here, except a file of the uploads a run of this site laid before that a new report names as only on this site: the run moves it into its backup only with its number in select and in accept.' : 'plan: numbers of entries of the report. Where this installation plans no run of the code, a plan with numbers here is refused and nothing of the code is taken over.',
						),
						'uninstall' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'description' => $code ? 'plan: of the numbers in accept, those of plugins removed from this site whose uninstall routine the person chooses to run once, before the plugin is moved into the backup of the run: what the routine deletes from the database does not come back, neither through the way back nor with the plugin. Without its number here no uninstall routine runs; a number that is not in accept as well is refused.' : 'plan: numbers of entries of the report, each in accept as well, else refused. Where this installation plans no run of the code, a plan with numbers here is refused, as accept is.',
						),
						'packages'  => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => $code ? 'plan: the package_ids of the objects of the staging site for this report and of the files of its attachments, taken over here completely (wp_site_import_chunk, purpose=objects and purpose=media); for plugins and themes the packages of their files (purpose=code), none where they come from wordpress.org.' : 'plan: the package_ids of the objects of the staging site for this report and of the files of its attachments, taken over here completely (wp_site_import_chunk, purpose=objects and purpose=media).',
						),
						'run_id'    => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'next, step, status, abort: the run.',
						),
						'seq'       => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'step: the number of the step to run.',
						),
						'steps_from' => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'description' => self::per_edition( $ai, 'plan, the preview only: the number of steps before its page (0, the first page, if left out); the preview names the 200 steps after it, and next_page names the call of the next page. It does not change the plan: the token of every page releases the same whole plan.', 'plan, the preview only: the number of steps before its page; in this edition action=plan makes no preview and no token.' ),
						),
						'steps_plan' => array(
							'type'        => 'string',
							'description' => self::per_edition( $ai, 'plan, the preview only, with steps_from: the state of the plan of its first page, as next_page names it. Where the plan changed since, the preview begins anew at its first page (steps_anew).', 'plan, the preview only, with steps_from: the state of the plan of its first page; in this edition action=plan makes no preview and no token.' ),
						),
					),
					'required'   => array( 'action' ),
				),
				'confirm'     => array(
					'when'     => array( __CLASS__, 'push_when' ),
					'state'    => array( __CLASS__, 'push_state' ),
					'preview'  => array( __CLASS__, 'push_preview' ),
					'mismatch' => array( __CLASS__, 'push_mismatch' ),
					'note'     => self::per_edition( $ai, 'action=plan runs in two steps: without confirm_token the call changes nothing and returns the preview of the run with a confirm_token, and the same call with that token makes the run; next, step, status and abort run at once. The token holds for this account and connection, while the report, the selection and the objects of this site it covers are unchanged. This guards against a call nobody meant; it does not make the change reversible: the way back is wp_site_revert.', 'status and abort run at once; plan, next and step change nothing in this edition.' ),
				),
				'callback'    => array( __CLASS__, 'site_push' ),
			)
		);

		$r->register(
			'wp_site_revert',
			array(
				'description' => self::per_edition( $ai, 'On the production site: take back what a run of wp_site_push wrote, pair by pair, byte for byte conditional. action=plan with run_id (without it, the run of this site that is not closed) and steps (the write steps of the run to take back; without them, every step that wrote): without confirm_token it answers with the preview (each object with the parts the run wrote and what will happen: back, back where still its own, stays as it is where it deviated within its step, a rest, out where unchanged where the writer of its kind takes a new object out, trash where unchanged for a new post or page, back in where gone for a font family or font face the run took out, or left out where this installation writes no object of its kind) and a token; with the token the way back begins: for a run that is open or interrupted, the same run moves to reverting and gets its steps of the way back; for a closed run, a run of the way back is made (at most one run per site is not closed).', 'On the production site: go on with a way back that has begun (action=next, to its end), lead an interrupted way back on (action=plan with its run_id and without steps: without confirm_token the preview and a token, then the same call with the token), and show a run (action=status). In this edition a new way back is taken by the person on the page AlphaBridge → Staging («Undo this change» in the details of a run, for each pair whose row shows it); action=plan for a new way back writes nothing and answers with that way.' ) . ' action=next takes one pair back under the lock of AlphaBridge (pairs of language, font and upload files several in one call where the run of the code here allows it, each a step of its own; the answer shows the last of them): a part goes back only where its bytes are still what the run wrote (the row through wp_update_post() with the backed-up dates and edit_date, after the check of the status WordPress would store now; meta rows raw and conditional; terms through wp_set_object_terms(); a field of a shared row, such as a position of a menu, an instance of a widget, the order of an area or a core option, raw and conditional on its bytes); nothing where it is as before the run; a part changed since, a part the step never read back and every part of an object that deviated within its step is left as it is and named with its value before, its pair unclear; a new object the run made stays as a rest, its pair residual (the positions a new menu took go back), unless the preview names it out where unchanged: then it is taken out where it is still as its step left it, its rows and meta first into a backup of the way back, read back, and its pair discarded; where it names a new post or page trash where unchanged, it goes into the trash of this site (restorable in wp-admin, as a draft) where it is still as its step left it and nothing hangs on it (comments, menu items that name it, posts under it, the front page or the page of posts), its rows and meta first into a backup of the way back, read back, and its pair discarded; a font family or font face the run took out (removed on staging, chosen by its number) is laid in again by its writer from the backup of its step where the preview names it back in where gone and its place is still empty; a backed-up scheduled post whose date has passed is not put back (check needed). ' . ( $code ? 'A swap step of plugins or themes goes back as a whole: the old version from the backup to the target, the new one into a backup of the way back, each rename only onto a free place and only where the call proves what it moves (the old version whole in the backup, the new one or nothing at the target), else nothing moves and the step is unclear with the way by hand; a plugin that ran when its swap began and is inactive then is activated again only with its seq in accept, a switch of the theme is not put back.' : 'Where this installation has no way back for code, a run of plugins or themes is neither planned back nor led on: the refusal names the way by hand (the old version in a shell on the server or in wp-admin, or closing the run as checked on the page AlphaBridge → Staging).' ) . ' The last step closes the run as reverted, or with findings where rests or unclear parts remain. action=status shows the run. A run belongs to the account and connection that made it. Refused on a multisite network and without a confirmed key of a staging site. Needs manage_options and the access level Full.',
				'capability'  => 'manage_options',
				'readonly'    => false,
				'destructive' => true,
				'dangerous'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'action' => array(
							'type'        => 'string',
							'enum'        => array( 'plan', 'next', 'status' ),
							'description' => self::per_edition( $ai, 'plan: preview, then begin the way back (with confirm_token); next: take one pair back (pairs of language, font and upload files several in one call where the run of the code here allows it); status: show the run.', 'plan: lead an interrupted way back on (preview, then confirm_token), a new way back is answered with the way of the person; next: take one pair back (pairs of language, font and upload files several in one call where the run of the code here allows it); status: show the run.' ),
						),
						'run_id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The run whose pairs go back (plan: the open run when left out); next, status: the run of the way back.',
						),
						'steps'  => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'description' => self::per_edition( $ai, 'plan: the seqs of the write steps of the run to take back; without them, every step that wrote.', 'plan: the seqs of the write steps of the run to take back for a new way back, which in this edition is answered with the way of the person; an interrupted way back is led on without steps.' ),
						),
						'accept' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'description' => $code ? 'plan, when the way back is first planned: the seqs of the swap steps of plugins that ran when their swap began, whose plugin the way back activates again, with its activation routine and checked like an update, where it is inactive once the old version is back; without its seq such a plugin stays inactive and the answer names it. A value that is no list of whole numbers of 1 or more is refused before any step is planned; a seq whose step the way back does not take (not in steps, or a step that wrote nothing) is not looked at, and the way back of the code decides on the seq of a step of the code. When an interrupted way back goes on, the accept stored when it was first planned holds: leaving accept out does not withdraw it, and a seq added then grants nothing new.' : 'plan: seqs of steps, a list of whole numbers of 1 or more, else refused before any step is planned. Where this installation has no way back for code, a run of plugins or themes is refused as a whole with the way by hand, and for any other run accept changes nothing.',
						),
					),
					'required'   => array( 'action' ),
				),
				'confirm'     => array(
					'when'    => array( __CLASS__, 'revert_when' ),
					'state'   => array( __CLASS__, 'revert_state' ),
					'preview' => array( __CLASS__, 'revert_preview' ),
					'note'    => self::per_edition( $ai, 'action=plan runs in two steps: without confirm_token the call changes nothing and returns the preview of the way back with a confirm_token, and the same call with that token begins it; next and status run at once. The token holds for this account and connection, while the run and the objects it covers are unchanged. This guards against a call nobody meant.', 'action=plan runs in two steps for an interrupted way back that is led on: without confirm_token the call changes nothing and returns the preview of the way back with a confirm_token, and the same call with that token leads it on; next and status run at once. The token holds for this account and connection, while the run and the objects it covers are unchanged. This guards against a call nobody meant.' ),
				),
				'callback'    => array( __CLASS__, 'site_revert' ),
			)
		);
	}

	/**
	 * The text of the edition for register(): what the assistant runs itself
	 * with AlphaBridge Pro, active with a licence, or what the person does on
	 * the page AlphaBridge → Staging in Free («KI nur mit Pro»).
	 *
	 * @param bool   $ai   Whether an assistant runs a takeover here (AB_MCP_Sync_AI_Run::allowed()).
	 * @param string $pro  The text where it does.
	 * @param string $free The text where the person does.
	 * @return string
	 */
	private static function per_edition( $ai, $pro, $free ) {
		return $ai ? $pro : $free;
	}

	/**
	 * The guided prompt staging_workflow, under the condition of the
	 * sentence in the server instructions (AB_MCP_Staging::offered():
	 * wp_staging_status on in the registry the server answers with, and a
	 * connection that can write): the way from a change the person asks
	 * for to a staging site, the work there and the changes carried over:
	 * step 7 since Z8 (decision 35 of the plan of 01.11.2026, branch 12)
	 * report, approval, takeover, check and way back for a production site
	 * paired with its staging site and its key confirmed, one object at a
	 * time with the usual tools without such a pair. In Free the takeover is
	 * the click of the person, for which the assistant needs no access to
	 * the production site; it needs one for the list of what does not go
	 * live with the click, and without a pair. It names only what
	 * wp_staging_status reports about the host and advertises nothing.
	 *
	 * @param array                     $prompts  Prompts.
	 * @param AB_MCP_Tool_Registry|null $registry The tools of the server.
	 * @return array
	 */
	public static function add_prompt( $prompts, $registry = null ) {
		$prompts = is_array( $prompts ) ? $prompts : array();
		if ( ! AB_MCP_Staging::offered( $registry ) ) {
			return $prompts;
		}
		require_once dirname( __DIR__ ) . '/sync/class-sync-ai-run.php';
		$ai        = AB_MCP_Sync_AI_Run::allowed();
		$prompts[] = array(
			'name'        => 'staging_workflow',
			'description' => 'Guided steps: make a change on a staging site first — say why and how, set up and protect the staging site, work there, then carry the change over to the production site: ' . ( $ai ? 'report, approval, ' : '' ) . 'takeover, check, way back.',
			'arguments'   => array(
				array(
					'name'        => 'change',
					'description' => 'What the person wants to change on the site. Optional.',
					'required'    => false,
				),
				array(
					'name'        => 'staging_site',
					'description' => 'Address of a staging site the person already has. Optional.',
					'required'    => false,
				),
			),
			'text'        => "You are helping the person change this WordPress site through AlphaBridge, on a staging site first. Change: {{change}}. Staging site, if there is one already: {{staging_site}}\n\n"
				. "1. Sum up. Say in a sentence or two what the person wants changed, and why staging comes first: a change on the production site is visible to visitors at once; on a staging site it is checked first and carried over once it is approved.\n"
				. "2. Look where the site stands. Call wp_staging_status and pass its findings on in plain words. Call it again after each step of setting up (steps 4 and 5), on the site you are working on: it checks the role, the pair, whether the staging site answers and its password protection, and next_step says what comes next. It does not check the work or what was carried over: for that, read the objects on both sites with the reading tools.\n"
				. "3. Choose the way with the person: first the button «Make a staging copy» on the page AlphaBridge → Staging of this site. After that one click, the copy the person makes within 24 hours connects by itself as the staging site, with its key: no role, no address and no key to enter on either site. Otherwise a staging copy made with the host's staging function or with a staging plugin, or an existing staging site connected to this one. " . AB_MCP_Staging::drafts_in_prompt() . " Follow the steps of the checklist. Name a host and its staging function only where wp_staging_status names them, and describe nothing of the host's or the plugin's screens beyond what it says. Say now what will go live from the staging site: without AlphaBridge Pro on the production site, pages, posts and media. Name what else the change needs, and that you will make it on the production site afterwards if you are connected to it with write access, or tell the person how.\n"
				. "4. Set it up. The person makes the copy, in the host's control panel or the plugin's own screen, and AlphaBridge MCP has to be active on it. Without the button, on the page AlphaBridge → Staging of each site, the person confirms its role and enters the address of the other site; a copy can carry the settings of this site, so check the role on the copy. Then the person connects you to the staging site as well, so you can work there.\n"
				. "5. Make the staging site private. On the staging site, call wp_set_preview_protection with enabled=true, or the person clicks «Make this copy private» on the page AlphaBridge → Staging of this copy; then only people who can log in to this copy see it. If it is private or shared already, the answer says changed=false, and nothing changes.\n"
				. "6. Work on the staging site. Make the change there with the usual tools, show it to the person, who sees it logged in there, and get their approval. To show it to someone without an account there, the person uses the card «Show the copy to someone» on the page AlphaBridge → Staging of this copy and passes on the link and the password shown there. wp_staging_status on the staging site says under preview_protection until when it is shared; after that it is private again. Keep a list of what you changed that is no page, post or media, with the values, and of what you deleted.\n"
				. ( $ai ? "7. Carry it over: report, approval, takeover, check, way back. This needs a connection that can write on both sites; if one is missing or only reads, tell the person how to get it: "
					: "7. Carry it over: takeover, check, way back. For the click you need no access to the production site. For your list, and where the two sites are no pair, you need a connection that can write on the production site; if it is missing or only reads, tell the person how to get it: " )
				. "connect you on the page AlphaBridge → AI Connection on that site (Connect your AI assistant) or add the site in the hub, with the access level Full (Content reaches posts, pages, media, terms and comments only) and write access switched on there. "
				. "Where the production site is paired with the staging site and a person confirmed the key of the staging site on the page AlphaBridge → Staging of the production site (wp_staging_status on the production site reports it under transfer), the takeover carries the change over. "
				. ( $ai ? "The report: on the staging site wp_site_export with purpose=inventory, on the production site wp_site_import_chunk until each package is complete, then wp_site_diff there with the packages (wp_site_pairs first where the report asks for pairs). The approval: show the person what the report says will change, and take over only what they approve. The takeover: on the staging site wp_site_export with purpose=objects, the report_hash and the refs of what was approved, taken over the same way, then wp_site_push with action=plan on the production site, its preview shown and confirmed with its token in the same call, then action=next until the run is closed (one step per call; steps of language, font and upload files several in one call where the run of the code here allows it). The check: the last step of the run checks it, and action=status shows its journal, each part with its state. The way back: wp_site_revert takes back what a run wrote, pair by pair, and a person can do the same on the page AlphaBridge → Staging of the production site. "
					: "The takeover: in this edition the person carries it out, and you need no access to the production site for it. Give them the address of the page AlphaBridge → Staging of the production site: the page fetches the state of the staging site by itself, «Put this state live» shows what will go live, and «Yes, put live» begins. The check: the page checks the site after the click and says so if it could not. The way back: «Undo» in the same card takes the last click back; what was changed on the site since stays, and so do images and files that came along. " )
				. "Where AlphaBridge Pro is not active on the production site, the takeover carries pages, posts and media only. Then work through your list: if you are connected to the production site with write access, read each menu, term or setting on the staging site and write it on the production site with the same tools, after showing the person what will change, and ask the person before you delete there what you deleted on the staging site; otherwise tell the person how to do it in wp-admin. "
				. "Without such a pair, read each changed page, post, menu, term or setting on the staging site and write it on the production site with the same tools, after showing the person what will change. Where a tool records an undo point, its answer carries an undo token, and wp_undo with it takes the change back; where the answer has none, tell the person that this change has no way back through AlphaBridge. A file: wp_upload_media_from_url with its address on the staging site (the password protection does not cover files under /wp-content/uploads/).\n"
				. "8. Check. If you are connected to the production site, read the changed objects there again; otherwise ask the person to open them. Tell the person what changed and where to look.\n\n"
				. 'If the person would rather not use staging, or chooses drafts, go ahead that way: the choice is theirs.',
		);
		return $prompts;
	}

	/**
	 * wp_staging_status.
	 *
	 * @param array $a Arguments.
	 * @return array
	 */
	public static function staging_status( array $a ) {
		$out             = AB_MCP_Staging::report( self::b( $a, 'check_partner' ) );
		$out['transfer'] = AB_MCP_Transfer::for_tool( $out['transfer'] );
		return $out;
	}

	/**
	 * wp_site_export.
	 *
	 * @param array $a Arguments.
	 * @return array|WP_Error
	 */
	public static function site_export( array $a ) {
		require_once dirname( __DIR__ ) . '/sync/class-sync-export.php';
		if ( array_key_exists( 'package_id', $a ) ) {
			return AB_MCP_Sync_Export::again( $a['package_id'] );
		}
		return AB_MCP_Sync_Export::make( isset( $a['purpose'] ) ? $a['purpose'] : null, isset( $a['cursor'] ) ? $a['cursor'] : null, null, array_intersect_key( $a, array( 'report_hash' => true, 'refs' => true ) ) + array( 'attachment_lists' => self::b( $a, 'attachment_lists' ) ) );
	}

	/**
	 * wp_site_export_chunk.
	 *
	 * @param array $a Arguments.
	 * @return array|WP_Error
	 */
	public static function site_export_chunk( array $a ) {
		require_once dirname( __DIR__ ) . '/sync/class-sync-export.php';
		return AB_MCP_Sync_Export::chunk( isset( $a['package_id'] ) ? $a['package_id'] : null, isset( $a['chunk'] ) ? $a['chunk'] : null );
	}

	/**
	 * wp_site_import_chunk.
	 *
	 * @param array $a Arguments.
	 * @return array|WP_Error
	 */
	public static function site_import_chunk( array $a ) {
		require_once dirname( __DIR__ ) . '/sync/class-sync-import.php';
		return AB_MCP_Sync_Import::call( $a );
	}

	/**
	 * Whether a call of wp_site_pairs needs the token: a strict false for
	 * propose and list only, true for any other (confirm, discard, none),
	 * asked without loading the classes of the takeover.
	 *
	 * @param array $a Arguments.
	 * @return bool
	 */
	public static function pairs_when( array $a ) {
		return ! ( isset( $a['action'] ) && in_array( $a['action'], array( 'propose', 'list' ), true ) );
	}

	/**
	 * The state a token of wp_site_pairs is bound to.
	 *
	 * @param array $a Arguments.
	 * @return string|WP_Error
	 */
	public static function pairs_state( array $a ) {
		require_once dirname( __DIR__ ) . '/sync/class-sync-pairs-tool.php';
		return AB_MCP_Sync_Pairs_Tool::state( $a );
	}

	/**
	 * The preview of wp_site_pairs confirm and discard.
	 *
	 * @param array $a Arguments.
	 * @return array|WP_Error
	 */
	public static function pairs_preview( array $a ) {
		require_once dirname( __DIR__ ) . '/sync/class-sync-pairs-tool.php';
		return self::said( AB_MCP_Sync_Pairs_Tool::preview( $a ) );
	}

	/**
	 * wp_site_pairs.
	 *
	 * @param array $a Arguments.
	 * @return array|WP_Error
	 */
	public static function site_pairs( array $a ) {
		require_once dirname( __DIR__ ) . '/sync/class-sync-pairs-tool.php';
		return self::said( AB_MCP_Sync_Pairs_Tool::call( $a ) );
	}

	/**
	 * wp_site_diff.
	 *
	 * @param array $a Arguments.
	 * @return array|WP_Error
	 */
	public static function site_diff( array $a ) {
		require_once dirname( __DIR__ ) . '/sync/class-sync-report.php';
		return self::said( AB_MCP_Sync_Report::call( $a ) );
	}

	/**
	 * Whether a call of wp_site_push needs the token: a strict false for
	 * next, step, status and abort only, true for plan and any other.
	 *
	 * @param array $a Arguments.
	 * @return bool
	 */
	public static function push_when( array $a ) {
		return ! ( isset( $a['action'] ) && in_array( $a['action'], array( 'next', 'step', 'status', 'abort' ), true ) );
	}

	/**
	 * The state a token of wp_site_push is bound to.
	 *
	 * @param array $a Arguments.
	 * @return string|WP_Error
	 */
	public static function push_state( array $a ) {
		require_once dirname( __DIR__ ) . '/sync/class-sync-push.php';
		return AB_MCP_Sync_Push::state( $a );
	}

	/**
	 * Why a token of wp_site_push does not match, where it can tell: a plugin
	 * or theme chosen with staging_wins whose files here changed since the
	 * preview (AB_MCP_Sync_Push::mismatched()); null otherwise.
	 *
	 * @param array $a Arguments.
	 * @return WP_Error|null
	 */
	public static function push_mismatch( array $a ) {
		require_once dirname( __DIR__ ) . '/sync/class-sync-push.php';
		return AB_MCP_Sync_Push::mismatched( $a );
	}

	/**
	 * The preview of wp_site_push plan.
	 *
	 * @param array $a Arguments.
	 * @return array|WP_Error
	 */
	public static function push_preview( array $a ) {
		require_once dirname( __DIR__ ) . '/sync/class-sync-push.php';
		return self::said( AB_MCP_Sync_Push::preview( $a ) );
	}

	/**
	 * wp_site_push.
	 *
	 * @param array $a Arguments.
	 * @return array|WP_Error
	 */
	public static function site_push( array $a ) {
		require_once dirname( __DIR__ ) . '/sync/class-sync-push.php';
		return self::said( AB_MCP_Sync_Push::call( $a ) );
	}

	/**
	 * Whether a call of wp_site_revert needs the token: a strict false for
	 * next and status only.
	 *
	 * @param array $a Arguments.
	 * @return bool
	 */
	public static function revert_when( array $a ) {
		return ! ( isset( $a['action'] ) && in_array( $a['action'], array( 'next', 'status' ), true ) );
	}

	/**
	 * The state a token of wp_site_revert is bound to.
	 *
	 * @param array $a Arguments.
	 * @return string|WP_Error
	 */
	public static function revert_state( array $a ) {
		require_once dirname( __DIR__ ) . '/sync/class-sync-revert.php';
		return AB_MCP_Sync_Revert::state( $a );
	}

	/**
	 * The preview of wp_site_revert plan.
	 *
	 * @param array $a Arguments.
	 * @return array|WP_Error
	 */
	public static function revert_preview( array $a ) {
		require_once dirname( __DIR__ ) . '/sync/class-sync-revert.php';
		return self::said( AB_MCP_Sync_Revert::preview( $a ) );
	}

	/**
	 * wp_site_revert.
	 *
	 * @param array $a Arguments.
	 * @return array|WP_Error
	 */
	public static function site_revert( array $a ) {
		require_once dirname( __DIR__ ) . '/sync/class-sync-revert.php';
		return self::said( AB_MCP_Sync_Revert::call( $a ) );
	}

	/**
	 * The answer of wp_site_pairs, wp_site_diff, wp_site_push or
	 * wp_site_revert (or the preview of one) as the person reads it: its
	 * stored English texts under the keys of AB_MCP_Sync_Said::PROSE in the
	 * language of the site, at any depth, staging, live and environment
	 * among them (Codex round 5 on branch 13). Only this copy, handed to the
	 * answer and read by nothing after it; an error as it is.
	 *
	 * @param array|WP_Error $answer The answer.
	 * @return array|WP_Error
	 */
	private static function said( $answer ) {
		require_once dirname( __DIR__ ) . '/sync/class-sync-said.php';
		return AB_MCP_Sync_Said::shown( $answer );
	}

	/**
	 * wp_set_preview_protection: private, open, or only the state. It never
	 * shares and never gives a password: a person does that, with a click.
	 *
	 * @param array $a Arguments.
	 * @return array|WP_Error
	 */
	public static function set_preview_protection( array $a ) {
		// Without a value (null too) the state stays: nothing opens a copy unasked.
		$enabled = isset( $a['enabled'] ) ? self::b( $a, 'enabled' ) : null;
		$user_id = get_current_user_id();
		$state   = AB_MCP_Preview_Protection::state();
		$done    = array( 'changed' => false );

		if ( self::b( $a, 'private' ) ) {
			// Closed goes before open, where a call asks for both.
			$done = AB_MCP_Preview_Protection::make_private( $user_id, AB_MCP_Preview_Protection::SOURCE_TOOL );
		} elseif ( true === $enabled && ! $state['on'] ) {
			// Only what is open here: with the decision this call read, so that a sharing a person began since is not ended.
			$done = AB_MCP_Preview_Protection::make_private( $user_id, AB_MCP_Preview_Protection::SOURCE_TOOL, AB_MCP_Preview_Protection::fingerprint() );
		} elseif ( false === $enabled && ( $state['on'] || $state['inherited'] ) ) {
			// An inherited protection too (state()): it goes the way of off.
			$done = AB_MCP_Preview_Protection::disable( $user_id, AB_MCP_Preview_Protection::SOURCE_TOOL );
		}
		if ( ! empty( $done['error'] ) ) {
			return self::preview_error( $done['error'] );
		}

		$out            = AB_MCP_Preview_Protection::summary();
		$out['changed'] = $done['changed'];
		$copy           = AB_MCP_Staging::ROLE_STAGING === AB_MCP_Staging::role();
		if ( $out['shared'] ) {
			$out['shared_note'] = 'This copy is shared ' . ( '' !== $out['shared_until'] ? 'until ' . $out['shared_until'] : 'without an end' )
				. ( $copy ? '. private=true ends the sharing at once.' : '. This site is not confirmed as a staging copy, so it cannot be made private here; enabled=false switches the protection off.' );
		} elseif ( $out['enabled'] && $copy ) {
			$out['to_share'] = 'To share it with a password, a person clicks “Share with a password” on the page AlphaBridge → Staging of this copy.';
		}
		if ( $done['changed'] ) {
			$out['page_cache'] = $done['page_cache'];
		}
		if ( ! empty( $done['kept'] ) ) {
			// Nothing switched off (AB_MCP_Preview_Protection::switch_off()): why, and the way.
			$out['kept']      = true;
			$out['kept_note'] = 'Nothing was switched off: the change did not read back as written (the database refused or changed the write, or another change was being saved at the same moment), so the protection stays stored as it was. Try again; if it stays so, switch off again once the database of this site accepts changes again.';
		}
		$out['not_covered'] = AB_MCP_Preview_Protection::limits();
		if ( $out['enabled'] && is_array( $out['loader'] ) && ! $out['loader']['written'] ) {
			$out['not_covered'][] = AB_MCP_Preview_Protection::loader_missing_note();
			$out['loader_source'] = AB_MCP_Preview_Protection::loader_source();
		}
		return $out;
	}

	/**
	 * Why wp_set_preview_protection did not make the copy private, with the
	 * way, in the sentences of the page.
	 *
	 * @param string $error What make_private() gave: not_staging, stale or store.
	 * @return WP_Error
	 */
	private static function preview_error( $error ) {
		$link = AB_MCP_Guidance::settings_url( AB_MCP_Preview_Protection::ANCHOR );
		if ( 'not_staging' === $error ) {
			return new WP_Error( 'ab_mcp_preview_not_staging', AB_MCP_Guidance::compose( __( 'That did not work: only a staging copy can be shared or made private. Nothing was changed.', 'alphabridge-mcp' ), AB_MCP_Staging::role_steps(), $link ) );
		}
		if ( 'stale' === $error ) {
			return new WP_Error( 'ab_mcp_preview_stale', AB_MCP_Guidance::compose( __( 'This page was out of date. Nothing was changed. Please try again.', 'alphabridge-mcp' ), '', $link ) );
		}
		return new WP_Error( 'ab_mcp_preview_store', AB_MCP_Guidance::compose( __( 'That did not work: the change could not be saved. Please try again. If it happens again, the database of this site is not accepting changes at the moment; try again later.', 'alphabridge-mcp' ), '', $link ) );
	}
}
