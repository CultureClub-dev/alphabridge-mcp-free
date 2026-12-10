<?php
/**
 * The texts of Z8b branches 2, 2b, 3, 4, 5 and 5b that wait for their translation: the order of
 * Z8b says «Texte englisch mit Textdomain; Übersetzungen erst mit
 * text/z8b». BundledTranslationsTest leaves these keys out of its check
 * of the nine languages and checks the list itself instead: every key is
 * a text the code translates, under includes/sync/ (or, of branch 3, in
 * includes/class-protected-store.php and includes/class-store-budget.php; of branch 5, in
 * includes/lifecycle/class-update-guard.php and class-change-lock.php; of branch 1 of the move, in includes/class-transfer-view.php), and untranslated in
 * all nine languages. A key text/z8b translates leaves the list in the
 * same change; the list ends empty and is removed with text/z8b.
 *
 * @package AlphaBridge_MCP
 */

return array(
	// includes/sync/class-sync-core-compare.php
	'The answer of api.wordpress.org holds an entry that is no path with its md5. Try again later: make the report again (wp_site_diff).',
	'The answer of api.wordpress.org holds no checksums. Try again later: make the report again (wp_site_diff).',
	'api.wordpress.org did not answer with the checksums. Try again later: make the report again (wp_site_diff).',
	'api.wordpress.org knows no checksums of this version and language. Update WordPress to a released version (wp_update_core), then make the report again (wp_site_diff).',
	'api.wordpress.org was not reached. Check that the host lets this site ask api.wordpress.org over https, then make the report again (wp_site_diff).',
	// includes/sync/class-sync-pairs.php
	'Only the step that wrote and checked the part %1$s of a pair of kind %2$s moves its bases on: the kind responsible for it by AB_MCP_Sync_Kinds::OWNERSHIP, registered as such. Nothing was written. Pass the kind registered for the part, and call again.',
	'The field base_extra of the pair is not stored JSON of a pair.',
	'The pair of kind %2$s has no part %1$s whose bases could be moved on: a unit takes new bases part by part (files, activation), an object of the takeover without a part. Nothing was written. Pass a part of the pair (AB_MCP_Sync_Pairs::PARTS), or none for an object, and call again.',
	'A base with the origin push is set only for a unit a step of a run made on this site, without a pair before, once the step wrote and checked its files.',
	'Each side needs its line of the environment, of this unit by its name: a unit on one side only gets no pair, and no base is made up for the side it is missing on.',
	'Nothing was written. Check the operation against AB_MCP_Sync_Pairs::set_unit_base() (or confirm the unit anew through wp_site_pairs) and call again.',
	'Pair %d is not the pair of this unit (another source, kind or name).',
	'The base of a unit is set only with what confirms it: the confirmation of a person with the token of wp_site_pairs that holds this very operation, or the step of a run that made the unit on this site.',
	'The bases of the pair of a unit (a plugin, a theme, the theme that runs, …) are set only by set_unit_base(): part by part from the lines of both sides read whole, with the confirmation of a person (wp_site_pairs confirm) or as a step of a run wrote and checked them. Nothing was written.',
	'The name of this unit cannot be held by a pair (longer than 191 characters, a control character, not UTF-8, or named by its SHA-256 only, because a credential holds it or it is no text a line holds), so it gets no pair. Take it over by hand, or rename it on both sites.',
	'The part %s is not read whole on both sides (its manifest not read to its end, a lock, a name held, AlphaBridge itself, or which main files run or which theme runs not read), so it takes no base.',
	'The values of the part %s are not the ones the lines of both sides give in its mode: the confirmation binds them.',
	'There is no unit of the kind %s: set_unit_base() sets the bases of the pairs of units only (a plugin, a theme, the theme that runs, and the further kinds of AB_MCP_Sync_Pairs::PARTS).',
	'The part %1$s of this pair of kind %2$s has no base yet, so no step moves it on: its first base comes from a confirmation of a person (wp_site_pairs confirm with units). Nothing was written.',
	'A unit takes a base for one or more of its parts (%s), each once with its mode, and for no other part.',
	'The part %s has no mode of this origin: a person confirms equal, live_base or keep_apart, a step of a run sets written or live_after_write.',
	'The confirmation does not hold this operation as it is for this source (the unit, a part, its mode or its values differ from what the person confirmed), so no base is set.',
	'The part %1$s does not fit the mode %2$s: equal is for a part that is the same on both sides now, live_base and keep_apart for one that differs, written for a part this site has as staging has it once the step wrote it.',
	'The journal of the step does not hold the part %s of this unit of this source as the operation names it (written and checked, or left as this site has it after the write, with this hash), so no base is set.',
	'Pair %1$d is %2$s: only an active or unclear pair or a rest is aligned anew.',
	'The pair of a unit goes back only to the state its journal names as the one before the step of this pair (the run and the step that wrote it), never to another snapshot of it.',
	// includes/sync/class-sync-pairs-tool.php
	'Nothing was changed: confirm and discard run only right after the token of their preview was checked in the same call (wp_site_pairs with the same arguments and confirm_token).',
	'live_base: the state of this site of that part now, read whole, is the common base of both sides, so the difference counts as a change on staging. This does not prove that the two sites ever had this version in common, and which side changed it before can no longer be told from these bases. What this site holds in the folder of the plugin or theme belongs to this base: a takeover may put it into the backup with the old folder or replace it with what staging has, as an update in wp-admin does. A later change on this site still locks a takeover (code:live_changed), no older version replaces a newer one, and every other condition of a takeover holds.',
	'A unit (a plugin, a theme, the theme that runs) takes a base for each part chosen, from what the proposal read of both sites whole: equal where the part is the same on both sides, else the mode the person chose for it (live_base or keep_apart, see the effect of the unit). A part not chosen stays as it is (open: without a base where it has none; unchanged: the base it has). No file and no plugin changes.',
	'units is a list of entry, part and mode: for a part of a unit that differs, the mode a person chose for that part (live_base or keep_apart), each part of an entry once.',
	'Entry %1$d has no part select confirms (its parts that differ: %2$s). Name in units the mode a person chose for a part that differs: live_base (the state of this site now is the base of both sides, so the difference is a change on staging) or keep_apart (the difference is kept as it is now; a later change counts again). A part not named stays as it is.',
	'Entry %d is no unit that can be paired, so it takes no mode in units.',
	'Entry %1$d: the mode %3$s does not fit the part %2$s. live_base and keep_apart are for a part of the unit that differs now; a part that is the same is confirmed by select.',
	'A unit whose parts differ (%s) is confirmed only by entry: select for the parts that are the same, units for the mode a person chose for a part that differs; a part not chosen stays as it is.',
	'keep_apart: the state of each side of that part now is its own base, so the difference as it is now is kept and not taken over: the report shows it as kept apart. A later change on either side counts again by the table of states (changed on staging, changed here, a conflict). To decide the part anew, confirm it again through wp_site_pairs (units); the other parts stay as they are.',
	// includes/sync/class-sync-kinds.php
	'A file of the font library comes with the fonts of the font library.',
	'A file of the uploads outside the file lists of attachments is taken over with the files of the site.',
	'A language file is taken over with the files of the site.',
	'A must-use file or folder is taken over with the files of the site.',
	'A part of a unit that no kind of the code takes over in this version.',
	'WordPress itself is never taken over: its files are compared with the checksums of api.wordpress.org, and it is installed anew at the host or in wp-admin.',
	// includes/sync/class-sync-said.php
	'A file of the font library is compared by its contents; it comes with the fonts of the font library.',
	'A file of the uploads outside the file lists of attachments is compared by its contents and taken over with the files of the site.',
	'A language file is compared by its contents and taken over with the files of the site.',
	'A must-use file or folder is compared by the contents of its files and taken over with the files of the site.',
	'A path only on this site is not in the version of the staging site: a takeover puts the old folder whole into the backup, so the path leaves its place and comes back only through the way back.',
	'A plugin is code: its files are compared by their contents and whether it runs by its main files; it is taken over with the code of the site.',
	'A theme is code: its files are compared by their contents; it is taken over with the code of the site.',
	'AlphaBridge itself is shown, never taken over: bring both sites to the same version of AlphaBridge (wp-admin, Plugins → Update), then make a new report.',
	'AlphaBridge itself, in another version on each side: shown by its version only, never taken over.',
	'AlphaBridge itself, the same version on both sides: shown by its version only, never taken over.',
	'Changed on both sides alike since the base of its pair: nothing to take over.',
	'Changed on both sides since the base of its pair, differently.',
	'Changed on staging since the base of its pair, unchanged on this site.',
	'Changed on this site since the base of its pair, unchanged on staging: kept and shown.',
	'Differs between the sides, and it has no pair: which side changed is not known until a person confirms a common base for its pair.',
	'Differs: core files of a site are not those api.wordpress.org gives for its version and language. WordPress itself is never taken over: install it anew at the host or in wp-admin (Dashboard → Updates → Re-install).',
	'Each list of paths shows its first 100 here; the others follow, in their order, in the entries right after this one (result more_paths).',
	'Equal on both sides: the core files of each site are those api.wordpress.org gives for its version and language.',
	'Equal on both sides: the same files by their contents, and for a plugin the same main files running.',
	'Further paths of the unit of the entry before: the list they belong to (only_staging, only_live or differs), the number of the first of them in that list, and up to 100 paths in their order.',
	'It could not be read whole on %1$s (%2$s).',
	'It differs in its files and in which of its main files run.',
	'It differs in its files.',
	'It differs in which of its main files run, or in which theme runs.',
	'Its pair holds no base of the part %s.',
	'Its pair is %s: a person confirms a new alignment first (wp_site_pairs).',
	'Not compared: see why.',
	'Nothing of it is taken over in this version.',
	'Removed on staging since its pair was made, and changed on this site since its base: a conflict, kept on this site.',
	'Removed on staging since its pair was made.',
	'Removed on this site since its pair was made, and changed on staging since its base: a conflict, the removal holds here; nothing of staging is brought back in this version.',
	'Removed on this site since its pair was made: nothing to do.',
	'Shown only: the language is the option WPLANG, compared with the options; its files are compared under languages.',
	'The bases of its pair are of the version %1$s of the comparison data, this site reads %2$s.',
	'The core files could not be checked on the staging site (%s).',
	'The core files could not be checked on this site (%s).',
	'The files of the unit changed on this site since the base of its pair, and on the staging site as well: the files written on this site would leave their folder, so there is no choice «staging wins». Bring both sides to the same version (the same files), then make a new report. A plugin that keeps writing into its own folder (logs, caches, backups) changes again after every write: update it by hand in wp-admin (Plugins → Update) instead.',
	'The folders at the top of uploads other than the year folders (outside the file lists of attachments) are counted and summed, their contents not compared; they are classified with the files of the site.',
	'The theme lies in a further root of themes (register_theme_directory()), not in the folder of the themes: it is never taken over. Take it over by hand.',
	'The theme that runs could not be read on the staging site.',
	'The theme that runs could not be read on this site.',
	'The unit holds on the staging site what no manifest holds (a folder .git, .svn or .hg, a symbolic link, or something that is no regular file): it is never taken over. Remove it on the staging site (or take the unit over by hand), then make a new report.',
	'The unit holds on this site what no manifest holds (a folder .git, .svn or .hg, a symbolic link, or something that is no regular file): it is never taken over. Remove it on this site (or take the unit over by hand), then make a new report.',
	'The version of AlphaBridge itself could not be read on %s: it is not compared, and never taken over.',
	'Unchanged on both sides since the bases of its pair, which differ: the sides differ now as they did then, kept so; nothing to take over.',
	'Whether it is on %1$s is not known: the folder it would lie in could not be read whole there (%2$s).',
	'Which main files run could not be read on the staging site.',
	'Which main files run could not be read on this site.',
	'Which theme runs is a phase of the code: it is taken over with the code of the site.',
	'WordPress itself is never taken over: where staging is newer, this site is updated first (wp_update_core).',
	'a file of it changed while it was read',
	'a folder or file of it could not be read',
	'api.wordpress.org knows no checksums of its version and language',
	'api.wordpress.org was not reached',
	'it could not be hashed within one call',
	'it holds more files and folders than one manifest holds',
	'its files do not fit into one package',
	'its version of WordPress could not be read',
	'the answer of api.wordpress.org held no checksums',
	'the staging site',
	'the unit the call before stopped at (kept by its SHA-256 only) is gone since',
	'they could not all be checked within the time of one call; check them at the host (wp core verify-checksums), or make the report again (wp_site_diff)',
	'this site',
	'A name of this unit holds a credential by the rules of a site, so it is shown by its SHA-256 only and gets no pair. Take it over by hand, or rename it on both sites.',
	'A new alignment needs both sides of the unit read whole, each part of it. To end the pair, call wp_site_pairs with action=discard and its pair id.',
	'AlphaBridge itself is never paired: it is shown by its version only and never taken over.',
	'It is locked by what it holds or where it lies (see locks), so it is not paired.',
	'The unit is on neither site any more. To end the pair, call wp_site_pairs with action=discard and its pair id.',
	'A part that differs is confirmed only with the mode a person chooses for it (wp_site_pairs action=confirm with units), part by part or together: live_base makes the state of this site of that part now the base of both sides, so the difference counts as a change on staging; keep_apart keeps the difference as it is now, and a later change counts again. A part not chosen stays as it is, without a base where it has none (unclear).',
	'Each list of paths shows its first 10 here, with how many it holds; the report (wp_site_diff with environment) shows every path.',
	'A part of its pair has no base yet: which side changed it is not known until a person confirms that part (wp_site_pairs, units); nothing of it is taken over.',
	// includes/sync/class-sync-proposal.php
	'A file of this proposal could not be written into the protected store, so nothing of it is kept as done. Call wp_site_pairs with action=propose and this proposal_id again; if it keeps failing, check the protected store on the page AlphaBridge → Staging.',
	"The objects of this site are read; its environment (plugins, themes, the theme that runs) is read as far as one call reaches (%d part so far).\0The objects of this site are read; its environment (plugins, themes, the theme that runs) is read as far as one call reaches (%d parts so far).",
	'environment names the package_ids of the environment of the staging site this site took over completely (wp_site_export with purpose=env there, wp_site_import_chunk with purpose=env here), each once, at most %d, in the order of their series, and none of the packages of the inventory. Pass them to propose the pairs of plugins and themes as well, or leave environment out.',
	// includes/class-protected-store.php (Z8b branch 3: trees, their place, the instruction of a mark)
	'A request to the page Plugins at the same time can still deactivate the plugin after the swap; the next report shows it then.',
	'A tree lies in the area stage or backups of the protected store. Use one of them.',
	'A tree names the folder of its unit and its source by an absolute path without "." or ".." in it. Pass such a path.',
	'A tree of one file is named as the file of its unit (the last part of its path in the site). Pass that name.',
	'After the activation: as after the renames. Swap back and check it:',
	'AlphaBridge MCP: how to put the old state back by hand, without WordPress',
	'Backup (the old version): %1$s (device %2$d, inode %3$d, hash %4$s)',
	'Before the first rename nothing was moved. Check that the target is the old version:',
	'Run %1$d, step %2$d, begun %3$s UTC.',
	'In a shell, run only the command of the section that the true case above names. The command contains checks; where it does not print OK, stop and ask before anything else is moved.',
	'Stage (the new version): %1$s (device %2$d, inode %3$d, hash %4$s)',
	'Target (the folder of the unit in the site): %s',
	'The copy in the protected store could not be confirmed as what was read from the source before it: it differs, or it could not be read back whole. So the call does not take it and tried to remove it; whether all of it is gone was not checked. Check that nothing writes into the source right now; if it keeps happening, ask the host whether the disk of the store is slow or something else writes into its folder. Then put the tree anew. If part of the copy remains, use a new group (for a unit of wp_site_push, start a new run).',
	'The folder %s of the protected store lies on another device (file system) than its folder tmp, or the device of one of them could not be read, so the file was not written: a rename between them would copy and delete instead of replacing it in one step. Ask the host to keep the folder of the store on one file system, then try again.',
	'The folder or file for the tree could not be read whole (%s), so nothing of it went into the protected store. Check that it holds only plain files and folders (no link, no .git) and that nothing writes into it right now, then try again.',
	'The hash is the one of the manifest of the unit as AlphaBridge reads it; in a shell the inode tells the right folder from another of the same name (ls -di shows it).',
	'The new version is at the target, the old one in the backup. Swap back and check it:',
	'The plugin %s was active when the swap began. Where it is inactive afterwards: Plugins → Activate in wp-admin by hand.',
	'The protected store is in the uploads folder. On this access, the store could not confirm that the web server returns 403 or 404 for a PHP file beneath both stage and backups without running it. Try again. If PHP protection still cannot be confirmed, ask the host to verify that every request beneath the ab-mcp-store-… folder in uploads is denied, including requests for PHP files. On a later access, the store repeats the self-check when it is due. With the same store location and all guard files in place, the usual interval is 15 minutes after a failed store self-check and one day after a successful one. Once the PHP check passes, the store takes units that also meet its other requirements. Until then, update the plugin or theme by hand in wp-admin.',
	'The protected store lies on another device (file system) than the folder %s, or the device of one of them could not be read, so nothing of this unit goes into the store: a rename between two devices copies and deletes instead of moving in one step. Ask the host to put the folder ab-mcp-store beside WordPress (or the uploads folder) on the file system of wp-content, then try again; until then, update the plugin or theme by hand in wp-admin.',
	'The swap back stopped: the target holds the new version or is missing. Finish it and check it:',
	'The target is missing; the old version lies whole in the backup. Put it back and check it:',
	'The tree in the protected store could not be confirmed against the hash it was asked with: its manifest differs, or it could not be read whole (as when the time of the call runs out). So it is not given out. Try again; if it keeps failing, ask the host whether something else writes into the folder of the store or whether its disk is slow.',
	'The tree is not in its group of the protected store: it was never put there, or its group was removed after its time. Use put_tree() to put it there again.',
	'The unit holds a file that configures the web server or PHP (%s), and the protected store of this site lies in the uploads folder, where such a file could open its folder to the web; so it does not go into the store while the store lies there. Ask the person to update the plugin or theme by hand in wp-admin.',
	'This group holds a tree or file of that name already, and a tree is never put over another. Use a new group for the tree.',
	'Unit: %1$s %2$s',
	// includes/class-protected-store.php (Z8b branch 3, Behebung 1: the instruction of a new unit (A3), the names of trees (B1), the texts of the store that reach an answer (B4))
	'A file of the protected store is written only below its folder, by a plain path. Pass such a path.',
	'A file of the source of the tree could not be read. Check its rights, then try again.',
	'A folder of the source of the tree could not be read. Check its rights, then try again.',
	'A folder of the tree could not be made in the protected store. Ask the host to check that the folder is writable and the disk has free space, then try again.',
	'A mark of the protected store is named by the 32 hex characters put_mark() returned. Pass that id.',
	'A temp file could not be made in the protected store. Ask the host to check that the folder is writable and the disk has free space, then try again.',
	'A tree is named as the folder or file of its unit in the site: not empty, not "." or "..", of 255 bytes at most, without a slash, a backslash or a control character. Pass the name the unit has in the site.',
	'A tree of the protected store is never changed: a file of a group or a tree in stage and backups is written once, and into a tree only while it is put there. Use put_tree() for a new tree instead.',
	'After the activation: as after the renames. What the activation routine wrote stays; moving the files back does not take it back.',
	'The closed mark did not read back as written. Ask the host whether something else writes into the folder of the protected store, then try again.',
	'The folder tmp of the protected store is missing or is a link, so nothing is written there. Ask the host to check the folder of the store, then try again.',
	'The mark could not be read: its folder or its file cannot be read, or the file is not a mark of this id and form. Whether the mark is open or closed is not known, and it was not closed now. Ask the host to check that the folder of the protected store and the files in it can be read, then try again. If the folder and file are readable and this message returns, ask the host to check that mark.json contains a mark with the expected ID and format.',
	'The mark could not be written to the protected store. Ask the host to check that the folder is writable and the disk has free space, then try again.',
	'The mark is not written: %s. Pass the fields as put_mark() names them.',
	'The mark or its instruction did not read back as written, so the swap must not begin. Ask the host whether something else writes into the folder of the protected store, then try again.',
	'The marks of the protected store could not be read. Ask the host to check the rights of the folder of the store, then try again.',
	'The mode of a folder of the tree could not be set in the protected store. Ask the host to check the rights of the folder, then try again.',
	'The new unit is in the site. Take it out again into its place in the store and check that the target is missing:',
	'The protected store has the areas out, in, reports, backups and stage. Use one of them.',
	'The request of the self-check failed. Call it again.',
	'The source of the tree is gone. Check that nothing removes it right now, then try again.',
	'The tree could not be written to the protected store. Ask the host to check that the folder is writable and the disk has free space, then try again.',
	'The unit was not in the site before. Where the new version is at the target, it goes back into the store; check that the target is missing then:',
	'The unit was not in the site before; nothing was moved yet. Check that the target is missing and the new version lies in the store:',
	'The way back stopped. Where the new version is still at the target, it goes back into the store; check that the target is missing then:',
	'There is a file of that name in the protected store already, and it is written once. Use another name for it.',
	'There is no such mark in the protected store. Pass the id put_mark() returned.',
	'active is a list of main files',
	'each tree names its role (backup or stage, once each), its form, device and inode, a hash or none, and its place in stage or backups of the store',
	'note is a text of 1000 bytes at most',
	'op is a word of a-z and "_"',
	'run_id and seq are whole numbers of 0 or more',
	'target is the absolute path of the unit',
	'trees names one or two trees',
	'unit names its kind and its name',
	// includes/class-store-budget.php (Z8b branch 3, Behebung 1, B2: bookings that cannot be read)
	'The bookings of the protected store (the file bookings.json in its folder) could not be read, so no run books its space or gives it back, and nothing was written. Ask the host to check that file: its rights, or whether something else wrote into it; then try again.',
	// includes/class-store-budget.php (Z8b branch 5b, part 1, A3–A6)
	'The export quota check returned %1$d against this account’s current limit of %2$d: the number of this account’s open exports, or 0 for another package of an already counted series. A limit of 0 prevents even that package from being opened. An export counts until it is removed, normally a day after it was made, sooner in some cases; the packages of one series count as one export. Unless the limit is 0, try again later. If you have the package_id of an export this account made within the past day, try wp_site_export with that package_id. It can return the package without opening another export if the package is still stored, readable, unexpired and bound to this site’s current pairing. An administrator sets the number with the filter ab_mcp_store_max_exports; at 0, no export can be made.',
	'The package quota check returned %1$d against this site’s current limit of %2$d: the number of packages that count toward the limit, or 0 for another export package of an already counted series. A limit of 0 prevents even that package from being opened. A package counts until it is removed or, for a package this site takes over, until it has arrived whole; the exports of one series count as one package. Packages are removed over time: normally a day after this site opened them, sooner in some cases, later while a run that is not closed still uses them. An incomplete import counts while it is open under the binding being counted. If this account began one over this connection and its manifest is still valid, finish that import with wp_site_import_chunk. An import begun by another account or connection must be finished by that account over that connection. If the package limit is 0, ask an administrator to raise ab_mcp_store_max_packages before retrying. If the limit is above 0, wait for room or ask an administrator to review the limit. An administrator sets the number with the filter ab_mcp_store_max_packages; at 0, this site opens no package.',
	'This package needs %1$d bytes, and the packages this site keeps take %3$d bytes already, each counted with the size declared when it was opened, closed ones included; together that passes the limit of %2$d bytes. Packages are removed over time: normally a day after this site opened them, sooner in some cases, later while a run that is not closed still uses them; if this package alone fits the limit, try again later. For objects and media, make a new export with fewer refs on the site that makes the package, if there is more than one. For code, that export can also request fewer paths within the same plugin or theme. A package of the inventory or of the environment cannot be made smaller. The new package and the packages already stored must fit the byte limit together. An administrator sets the limit with the filter ab_mcp_store_max_bytes; at 0, this site takes no package.',
	'No space was booked for this run: it needs %1$d bytes, other runs have booked %2$d, and %3$d must stay free, but the disk of the protected store has %4$d bytes free. No booking was written. Ask the host for more disk space, or wait until packages and reports this site keeps are removed. Once enough space is free, plan again with wp_site_push and action=plan. If the report or its packages expired or were removed while you waited, make a fresh report and take over the packages needed for its selection before planning.',
	// includes/class-protected-store.php (Z8b branch 3, Behebung 2, A1: a run the table of the sidecar does not hold)
	'The run of a group of the protected store is a whole number: 1 or more for the run it belongs to, or 0 for none, which only groups of out, in and reports may have; a group of backups or stage always belongs to its run. Nothing was written. Pass such a run_id.',
	// includes/sync/class-sync-run.php (Z8b branch 3, Behebung 3, A2: a run closed without a stored period)
	'This run has no stored period for its backups: the days of the filter ab_mcp_staging_backup_days (a whole number from 0 to 3650) or the time of its close could not be read when it closed, or it closed before such periods were stored. So the clean-up keeps its backups as long as the run is there. Check that the code that hooks ab_mcp_staging_backup_days returns a whole number of days from 0 to 3650.',
	// includes/class-protected-store.php (Z8b branch 3, Behebung 4: an area that cannot be listed, a stock not read whole for a budget)
	'The area %s of the protected store could not be listed, so none of its groups is read and nothing was changed. Ask the host to check the rights of the folder of the store, then try again.',
	'The area %s of the protected store could not be read whole (it cannot be listed, or the sidecar of a group in it cannot be read), so what its groups hold is not known and nothing is counted against a budget or written. Ask the host to check the rights of the folder of the store and whether something else writes into it; the daily clean-up leaves such a group as it is.',
	// includes/class-protected-store.php, includes/class-store-budget.php (Z8b branch 3, Behebung 4: a declared size that is no whole number, a limit of a filter not known)
	'The bytes a group declares are a whole number of 0 or more. Pass them so, or none.',
	'The limit of the filter %1$s is not a whole number of 0 or more, so it is not known and no package is opened. Check the code that hooks %1$s: it returns such a number.',
	// includes/class-protected-store.php (Z8b branch 3, Behebung 4: the files of a group that cannot all be counted)
	'The files the group holds in the protected store could not all be counted (its folder could not be listed, or the size of a file in it could not be read), so what it holds is not known and nothing was written. Ask the host to check the rights of the folder of the store, then try again.',
	// includes/sync/class-sync-backup.php (Z8b branch 3, Behebung 4: a backup whose size is not known)
	'The backup of this object cannot be written as JSON (a value in it is nested too deep or is no value JSON holds), so its size is not known and nothing is written for the object. Check the object in wp-admin; leave it out of the run if it keeps failing.',
	// includes/class-protected-store.php (Z8b branch 3, Behebung 5b: the clock of the plugin gives no time for a new group)
	'The clock of the plugin gives no time (a whole number of seconds), so no group of the protected store was made. Try again; if it keeps failing, check the code that sets the clock of AB_MCP_Sync_Run.',
	// includes/sync/class-sync-run.php (Z8b branch 3, Behebung 4, B2/B3: a clock that gives no time)
	'The clock of the takeover gives no time (a whole number of seconds), so nothing of the run was written. Try again; if it keeps failing, check the code that sets the clock of AB_MCP_Sync_Run.',
	// includes/class-protected-store.php (Z8b branch 4, D4: a building folder that cannot be made)
	'A building folder could not be made in the protected store. Ask the host to check that the folder is writable and the disk has free space, then try again.',
	// includes/sync/class-sync-code-stage.php (Z8b branch 4: the stage of code, from_org(), from_packages(), complete() and its checks, php -l)
	'A package is fetched only over https, with a limit of its size.',
	'The package could not be fetched from wordpress.org (%s). Try again later; if it fails again, ask the host whether this server can reach downloads.wordpress.org over https.',
	'wordpress.org answered %s for the package in this version (it does not keep it, or it redirects). Use a version that wordpress.org keeps for this plugin or theme.',
	'The package is empty or larger than %d bytes, so it is not used. Update the plugin or theme by hand in wp-admin.',
	'The answer is no ZIP archive, so it is not used. Try again later; if it happens again, install or update the plugin or theme by hand in wp-admin.',
	// includes/sync/class-sync-export.php (Z8b branch 4: the package of code made on the staging site)
	'A package of code is made for one report: pass report_hash, the 64 hex characters wp_site_diff gave on the production site, so the package is read for that report only.',
	'No file from the requested units and paths could be packed. A unit may be unreadable, be AlphaBridge itself, lack a requested path, contain a requested path withheld by the credential check, or have no requested file that fits in one package. This message does not say which applies to which unit. Check those plugins and themes on this site. AlphaBridge itself is never packed, and a unit whose files are too large for a package is updated by hand on the production site. Or pass others in refs.',
	'Files in left did not fit this package: export them in another one (wp_site_export with purpose=code and their unit with these paths). A file in too_large is more than a package carries: update that plugin or theme by hand. A unit in unread was not packed: it does not read whole on this site, is AlphaBridge itself, misses a path asked for, or holds a path whose name a credential holds; check it here.',
	'A package of code takes refs: a list of 1 to %d plugins and themes of this staging site, each with kind (plugin or theme), ref (its folder or file, as the report names the staging side) and, if wanted, paths (the files the production site asked for). Pass that list.',
	'refs[%d] is not a plugin or theme of this staging site as a package of code takes it: kind plugin or theme, ref the name of its folder or file, each unit once, paths (if given) a list of paths in it. Pass the units as the report names them.',
	// includes/sync/class-sync-export.php (Z8b branch 5b, part 2a: a package this account cannot read, A7; the index of a series that cannot be read)
	'This account can read no package of that id on this site. The reason can be that this site did not give out the id, that another account made the package (each account reads only its own), that the package is not finished, that it cannot be read here, that it was removed, or that it has expired: a package is good for a day after it was made and can be removed sooner. For an inventory package, call wp_site_export with purpose=inventory and no cursor. For an environment package, use purpose=env and no cursor. In either case, follow the new cursors to the package you need, including when an earlier package of the old series is unavailable. For a package for a report, call wp_site_export with that purpose, the report_hash and the refs for the work you need. If another account made a package that is still available, that account can request it by ID.',
	'The index of the identities this series of packages began with could not be read from the protected store of this site: it is gone, it cannot be read there, or the store cannot be reached now. So the series does not go on. Begin the series anew: call wp_site_export with purpose=inventory and no cursor. If the protected store refuses that call as well, follow the way its message names.',
	// includes/sync/class-sync-export.php (Z8b branch 5b, part 3b: no file of the attachments named packed, T1-4)
	'No file of the attachments named could be packed: each was withheld (for example, this account may not read it, or it is no longer there), has a file list that does not read whole on this site (a file missing, a link, a path out of the uploads), or is more than one package carries. This message does not say which applies to which attachment. Check those attachments in the media library of this site. If this account lacks permission, retry with an account that may read the attachment. Its files must also be readable and fit in one package. For an attachment that exceeds the package limit, use the media library on the production site. Or pass others in refs.',
	// includes/sync/class-sync-import.php (Z8b branch 5b, part 2b: a package this account cannot read here over this connection, A8)
	'This account can read no package %s taken over here over this connection. The reason can be that this account did not take it over here over this connection (a package belongs to the account and connection that began its takeover), that its takeover broke off at its beginning, that it was removed, or that it cannot be read here. Take it over: on the staging site, call wp_site_export with this package_id while that site still gives it, or make a new package there; then call wp_site_import_chunk here with the package_id, manifest and purpose that call gave, with the report_hash the package was made for where it was made for a report, and pass the chunks (fetch, or chunk and data from wp_site_export_chunk) until complete is true. A new package has a new id: a report, proposal or run that names the old id does not take the new one, so make that anew with the new id. If the missing package belongs to an environment series and staging can no longer return it by ID, export the environment again from its first package. Take over every package of that new series in order and use the complete new list in environment when rebuilding the proposal or report.',
	// includes/sync/class-sync-import.php (Z8b branch 5b, part 3b: a takeover with nothing to go on with, T2a-3)
	'This account has no package of that id begun here over this connection that can be read, so this call has nothing to go on with: the first call of a takeover brings the manifest. Pass package_id, manifest and purpose as wp_site_export gave them on the staging site, with the report_hash the package was made for where it was made for a report, then pass the chunks until complete is true. If the manifest has expired (a day after the export), make the package anew there with wp_site_export and take over its new package_id.',
	// includes/sync/class-sync-proposal.php (Z8b branch 5b, part 2b: a proposal this site cannot read, A9)
	'This site has no proposal of that id that can be read here: no id was passed or it is not one, a newer proposal of the same connection took its place, it was removed, it was never made whole, or it cannot be read here. Use a newer proposal from this connection if it is still valid here and covers the inventory and environment you need (starting another proposal on this connection replaces it). Review its entries before confirming a selection. Otherwise propose again: call wp_site_pairs with action=propose and the packages of an inventory of the staging site that this site has taken over and that is still good, and, if the proposal had an environment, the packages of an environment that is still good in environment. If the inventory or the environment has expired, make it anew there with wp_site_export (purpose=inventory, purpose=env) and take it over here with wp_site_import_chunk first.',
	// includes/sync/class-sync-proposal.php (Z8b branch 5b, part 3c: a proposal expired, with the way for its environment, T2b-4; the first sentence of next, also after a confirmation, T2b-13)
	'This proposal expired: it holds as long as the packages it was made from (a day at most). Propose again: on the staging site export the inventory anew (wp_site_export with purpose=inventory), and the environment with purpose=env if the proposal had one; take each package over here (wp_site_import_chunk); then call wp_site_pairs with action=propose, the new packages and, if there are any, the new packages of the environment in environment.',
	'This answer paired nothing.',
	// includes/sync/class-sync-report.php (Z8b branch 5b, part 2b: a report this site cannot read, A10)
	'This site has no report of that id that can be read here: no id was passed or it is not one, a newer report of the same connection took its place, it was removed, it was never made whole, or it cannot be read here. Use a newer report from this connection if it is still valid here and covers the inventory and environment you need (starting another report on this connection replaces it). Otherwise make a report: call wp_site_diff with the packages of an inventory of the staging site that this site has taken over and that is still good, and, if the report had an environment, the packages of an environment that is still good in environment; if the inventory or the environment has expired, make it anew there with wp_site_export (purpose=inventory, purpose=env) and take it over here with wp_site_import_chunk first. While wp_site_diff answers done false, call it again with the report_id. When it answers done true, review the entries. If there are entries you can and want to select, call wp_site_push with action=plan, that report_id, your selection from that report and the packages required for that selection. Packages of objects and media taken over for an earlier report fit only a report with the same report_hash.',
	// includes/sync/class-sync-report.php (Z8b branch 5b, part 3c: a report expired, with the way for its environment, T2b-4)
	'This report expired: it holds as long as the packages it was made from (a day at most). On the staging site export the inventory anew (wp_site_export with purpose=inventory), and the environment with purpose=env if the report had one; take each package over here (wp_site_import_chunk); then call wp_site_diff with the new packages and, if there are any, the new packages of the environment in environment. While wp_site_diff answers done false, call it again with the new report_id. When wp_site_diff answers done true, review the entries. If there are entries you can and want to select, call wp_site_push with action=plan, that report_id, your selection from that report and the packages required for that selection.',
	// includes/sync/class-sync-import.php (Z8b branch 4, V4: a chunk that does not inflate when a package is read)
	'A chunk of the package %s does not unpack as it did when it was taken over (the server could not inflate it now), so the package is not read. Try again; if it keeps failing, take the package over anew: call wp_site_export on the staging site, then wp_site_import_chunk here.',
	// includes/sync/class-sync-manifest.php (Z8b branch 4, V5: the clock of the manifest)
	'The clock of this site gives no time (a whole number of seconds), so no package is signed or read: whether a package is still valid is decided by its time only. Try again; if it keeps failing, ask the host to check the clock of the server.',
	// includes/sync/class-sync-engine.php (Z8b branch 5, V12 of its pre-check: the way back of a step whose pair was discarded since, or cannot be read)
	'The %1$s %2$s went back to its state before the run: every part the run wrote was still its own and was put back, and every part reads as the backup after that. Its pair was discarded since the run, so no bases were put back: the object has no pair now. Pair it anew before the next takeover of it (wp_site_pairs action=propose, then confirm).',
	'The %1$s %2$s went back only in part: the object deviated within its step and is left whole, or a part was changed since the run wrote it, was never read back, or needs a check, and is left as it is, or reads other than the backup after the parts went back (see parts; a part left names its value before). Its pair was discarded since the run, so no bases were put back and there is no pair to mark unclear: check the object in wp-admin, then pair it anew (wp_site_pairs action=propose, then confirm).',
	'The parts of the %1$s %2$s were put back as far as they say (see parts), but its pair could not be read, so nothing of the pair was written and this step is not done: the pair keeps the bases the run gave it. List the pairs (wp_site_pairs action=list); once the pair reads again, align it anew (wp_site_pairs action=propose, then confirm) before the next takeover of this object. %3$s',
	// includes/sync/class-sync-push.php (Z8b branch 5: a unit of code is no step of the contents, E19)
	'A plugin or theme is taken over by a run of the code of its own, which holds no step of the contents: plan it without the entries of the contents, by its number in select (and in accept where its code runs on this site). all=true leaves it out.',
	// includes/sync/class-sync-push.php (Z8b branch 5: accept, a run of the code closed at once, the description of the run)
	'accept is a list of entry numbers of the report: the plugins and themes chosen in select whose code runs on this site and whose swap the person releases.',
	'%1$s Run %2$d was made for this plan and closed again as aborted at once: nothing was staged or written. Call wp_site_push action=plan again once the packages are there.',
	'Makes a run of the code: each plugin or theme named is staged in the protected store first (nothing of this site changes), then swapped in one call under the lock of AlphaBridge, with a probe of the site before and the old version kept whole in the backup. A plugin or theme new on this site is refused at its swap in this version (code:create_not_built). The run holds no step of the contents: make a new report (wp_site_diff) after it. Nothing is written by this call; the confirmed call makes the run.',
	// includes/sync/class-sync-push.php (behebung 8.1 of the move, Codex round 8.1, 5: accept without a plan of the code, refused as before the move)
	'accept names entries, but the selection names no plugin and no theme: accept releases the swap of a unit of code whose code runs on this site, by the number of its entry in select. Leave accept out, or select the unit.',
	// includes/sync/class-sync-push.php (behebung 8.1 of the move, its confirmation, B3: accept of a plugin or theme in select without the planning of the code)
	'accept names entries and select names a plugin or a theme, but this installation of AlphaBridge plans no run of plugins or themes (its planning of the code is not loaded), so no swap is released. Renew the licence or activate AlphaBridge Pro, then plan again.',
	// includes/sync/class-sync-code-plan.php, includes/sync/class-sync-engine.php (Z8b branch 5, 1a-3: a pair not named in its form, a plan of a run that does not read back in its check)
	'The plan of this run does not read back, so step %d is judged neither as a step of the code nor as an object, and nothing of it counts as taken over. Check the site as it is in wp-admin; where the run is still open, abort it (wp_site_push action=abort).',
	// includes/class-protected-store.php (Z8b branch 5, K2: the entry of a group read by its id, AB_MCP_Protected_Store::entry()).
	'The entry of the group could not be read whole in the protected store (its sidecar cannot be read, is not there, or is not of its form), so what the group is bound to is not known. Try again; if it keeps failing, ask the host to check the rights of the folder.',
	// includes/class-protected-store.php (Z8b branch 5, K4d: a group that group() does not give, gone or there and not read, one text for both, AB_MCP_Protected_Store::no_group(); it replaces the text of K4. K4e: without the sentence on what the call changed. K4f: without the periods groups are kept).
	'The group could not be read in the protected store, and the store does not tell which of these is why. It is not there: it was never opened here (a group belongs to the area it was opened in), or it was removed. Or it is still there, but its entry (its sidecar) is missing, is no plain file, cannot be read, is not of its form or names another group, or its folder is missing or cannot be reached. Where it is gone, open a new one with open(). Where it should still be there, try again; if it keeps failing, ask the host to check the folder of the protected store and the rights on it.',
	// includes/class-protected-store.php (Z8b branch 5, K4f and K4g: a file not found or not inspected in its group, AB_MCP_Protected_Store::get(); one text for every area, with no cause claimed as the only one and the way of each case; it replaces the text of K4f).
	'The file was not found in its group of the protected store, or it could not be inspected there; the store does not tell which. Where it belongs to a package or a report whose source is still there, make that anew. A backup of what a run already replaced cannot be made anew: check the object in wp-admin, or ask the host whether a backup of the site holds it. Where the file should still be there, ask the host to check the folder of the protected store and the rights on it.',
	// includes/lifecycle/class-change-lock.php (Z8b branch 5, part 2a, the lead after the Codex round on the order of the Behebung: the lock for changes held, its holders as examples, no change and nothing running claimed; it replaces the text with the swap among the changes).
	'Not started: AlphaBridge\'s lock for changes of the code this site runs is held, and who holds it cannot be told here. Every change through AlphaBridge that takes this lock waits for it, so that the way back of one cannot undo the other. It is taken, for example, by an activation, an update, a deploy, a swap of a plugin or theme from the staging site, a PHP file or snippet written or undone, a call of wp_site_push on its run (a step, an abort, a reading of its state) and the closing of a journal of the site address; a request that ended early can have left it behind. Nothing was changed; call again in a few minutes. Once its time is %d minutes old, the next call takes it over.',
	'Its time was written at %s UTC.',
	// includes/lifecycle/class-change-lock.php (Z8b branch 5, the lock for changes, part 2a: a read or write of the lock's row the database refused in claim(), AB_MCP_Change_Lock::failed()).
	'Not started: the database refused a read or write of AlphaBridge\'s lock for changes of the code this site runs, so whether another request holds it could not be told. Nothing of the site was changed; call again in a moment. If it keeps failing, the database error log names the cause.',
	'The row this call wrote for the lock could not be removed either; it holds the lock until it is taken over at %s UTC.',
	// includes/lifecycle/class-change-lock.php (Z8b branch 5, K1a, B1 A15: no row read again, AB_MCP_Change_Lock::held_elsewhere()).
	'Not started: AlphaBridge\'s lock for changes of the code this site runs could not be taken for this call, and no row of another request holds it now. Nothing of the site was changed; call again in a moment.',
	// includes/sync/class-sync-deadline.php (Z8b branch 5, R12 part 1: the deadline of the readings of a swap; its end, its clock unknown, a deadline that is none).
	'The time this call had for its reading ran out before the reading was done, so the reading stopped before its next step and what it read is not used. Call again; where it keeps failing, ask the host for a longer time limit of PHP (max_execution_time).',
	'The time of this call could not be measured during its reading, so the reading stopped before its next step and what it read is not used. Call again.',
	'The time limit this reading was given is not a time (a finite number of seconds), so nothing was read. This is a fault of the code that asked for the reading, not of the site: call again, and where it keeps failing, update AlphaBridge MCP or report it to its makers.',
	// includes/class-protected-store.php (Z8b branch 5, R12 part 1: a reader under a deadline in a request that has not decided the store).
	'Where the protected store is was not decided yet in this request, and this reading has a time limit, so it does not decide it now (its check can take longer than the time left) and reads nothing of the store. Call again; where it keeps failing, report it to the makers of AlphaBridge MCP: the caller decides the store before such a reading.',
	// includes/sync/class-sync-code-swap.php and includes/class-protected-store.php (Z8b branch 5, the Behebung of part D1 after the Codex round on 2b28314: the rights of the site, the state of the mark and of the backup in an unclear end, OPcache in the way by hand; round 2: the reservation of the place gone, the backup proved only by in_backup()).
	'Then clear OPcache of this site, or have PHP restarted (at the host: PHP-FPM or the web server): where PHP does not check its files for changes (opcache.validate_timestamps=0), it can still run the code it read before.',
	// includes/class-protected-store.php and includes/sync/class-sync-code-swap.php (Z8b branch 5, the Behebung of Codex D3: what the answer says after a fault).
	'The target is taken by another entry; the old version lies whole in the backup. Only after that entry is moved away, put the old version back and check it:',
	// includes/sync/class-sync-code-swap.php and includes/class-protected-store.php (Z8b branch 5, option B after the stop «what the answer says of the state after a failure», Thomas 16.11.2026: the answer says of the disk only what close() proved in the call. The end between the renames as what the call did (1 text for the 2 that named the unit not at its place, one of them with another entry at the target); the short answer of an unclear end in five lines (for the 3 ends that named a state of the mark and the one with the backup not proved); the one end with both versions proved and the commands; the end not recorded with the status of the run (1 for 1); two lines at the beginning of the instruction of a mark, which tell the section that fits).
	'First see which command fits. The next line only reads: for the target and for each place of the store named below it shows the inode of what is there (the first number of its line), or says that nothing is there:',
	// includes/class-protected-store.php and includes/sync/class-sync-code-swap.php (Z8b branch 5, option B, the Behebung of Codex on 3014d8b: the first lines of the instruction send only a sure state to a section; a mark not read in the words of the swap).
	'Then take the case below that is true of what it showed, and run the command of the section it names. An entry is the old version where it has the inode named below for the backup, the new version where it has the inode named below for the stage, and another entry where it has neither.',
	'The old version is at the target: section [%s]. Its command only checks.',
	'Nothing is at the target, and the old version is at the place of the backup: section [%s].',
	'Another entry is at the target, and the old version is at the place of the backup: section [%s].',
	'The new version is at the target, the old version is at the place of the backup, and nothing is at the place of the stage: section [%s].',
	'Nothing is at the target, and the new version is at the place of the stage: section [%s]. Its command only checks.',
	'The new version is at the target, and nothing is at the place of the stage: section [%s].',
	'Where none of them is true (another inode, or none, where a case names a version; or an entry where a case says that nothing is there), run no command of this file. Stop, and take the way back of the run as soon as the site answers again: wp_site_revert action=plan with run_id %d; where it refuses it (it says why), put the version of before back in wp-admin by hand.',
	// includes/sync/class-sync-revert.php and includes/sync/class-sync-code-swap.php (Z8b branch 5, part E of the rest, section 1: the way back of a swap through the one entrance; no entrance, a swap whose unit or journal does not read, the rights of the way back, the old version back, a rename of the way back failed, the step of the way back unclear).
	'Run %1$d is a run of plugins or themes, and this installation of AlphaBridge has no way back for code (its entrance is not loaded), so none of its steps is planned or put back. Put the old version back by hand: in a shell on the server with the lines the answer of its swap named (wp_site_push action=status shows the result of that step), or in wp-admin with the version of before. Where the mark of a swap of it is still open in %2$s, its instruction there says how to put the old version back in a shell on the server.',
	// includes/sync/class-sync-revert.php and includes/class-transfer.php (ohne-lizenz-wege, part 5.2: the close as checked without the entrance of the code, AB_MCP_Sync_Run::admin_close(); after Codex on 5.2 three texts replaced one for one: a step left begun becomes unclear, and the way back of a way back closed so tied to its backups still there, with the days they are kept at least)
	'A person can close run %d as checked on the page AlphaBridge → Staging («Close as checked»): nothing is swapped or put back; each of its steps stays as it is, except that a step left begun becomes unclear, and its pair with it; the mark of a swap, where it is still open, and its instruction stay, and so do the backups of the run that wrote until the period of that close; then the site takes a new run again.',
	'Run %d is closed as checked without the way back for code (its entrance is not loaded): nothing was swapped or put back. The mark of its swap, where it is still open, and its instruction stay in the protected store; put the old version back by hand where it should go. The pairs of its steps left begun are unclear until a person aligns them (wp_site_pairs), and the site takes a new run again.',
	// includes/sync/class-sync-code-swap.php and includes/sync/class-sync-revert.php (Z8b branch 5, the Behebung after the skeptic E1 of part E: the way of the other steps only where a plan takes steps (B3), and a run of the code whose record does not read back, fail closed at the one entrance (B4)).
	'To plan the way back of the other steps that wrote, pass steps without %d.',
	// includes/sync/class-sync-run.php (Z8b branch 5, the reader of the way back in the review before H: a run and a step whose record does not read back, refused at the one reader AB_MCP_Sync_Run::wrote(); the run replaces the text of B4 one for one, the step the translated text of a journal of a write step that does not read back, which left the language files).
	'The record of run %1$d (%2$s) does not read back as it was written, so nothing is decided on it: no way back that rests on it is planned, put back or closed as checked. Ask the host to check the table of the runs; where it swapped a plugin or theme, put the old version back by hand in wp-admin with the version of before.',
	'The record of step %1$d of run %2$d (%3$s) does not read back as it was written, so nothing is decided on it: no way back that rests on it is planned or put back. Ask the host to check the table of the steps, and check its object by hand in wp-admin.',
	// includes/sync/class-sync-engine.php (Z8b branch 5, the reader of the way back in the review before H, G2: the close of a way back names no pair as unclear).
	'Check those objects in wp-admin (each part left names its value before); remove a rest by hand where it should go.',
	// includes/sync/class-sync-engine.php, class-sync-run.php, class-sync-post-writer.php and class-sync-revert.php (Z8b branch 5, the review of the four questions before H: a sentence that vouches for what a backup holds without having read it, the decision of the steering 17.11. 02:46; the half-sentence taken out, or bound to the time the backups of the run are kept; the translated texts left the language files).
	'Run %1$d is not changed: its record (%2$s) does not read back as it was written (a marker of its bytes that does not hold), so nothing of the run is decided on it. Ask the host to check the table of the runs.',
	'(cut: an answer carries at most 16384 bytes of values before)',
	'(composed by an earlier build, not shown)',
	"%d byte (no revision of the post holds it; the backup of the step does, while the backups of the run are kept)\0%d bytes (no revision of the post holds it; the backup of the step does, while the backups of the run are kept)",
	'Interrupted: the request that put this step back ended before it finished; whatever it reached stays as it is, nothing of it is put back again (no put back is repeated). Check the object in wp-admin; the backup of the step that wrote holds its state before the run, while the backups of the run are kept.',
	"Checked: %d unit swapped by this run hashes to the version its swap wrote (read whole now), and the PHP probe passed. The run is closed as done.\0Checked: %d units swapped by this run hash to the versions their swaps wrote (read whole now), and the PHP probe passed. The run is closed as done.",
	// includes/sync/class-sync-run.php (part 3-1 of the lock for changes: a step not written because the row of the lock was not the call's own, Z5; a write asked for the own row without the state read, B2).
	'Step %1$d of run %2$d is not written: the call asked to write it only on its own row of AlphaBridge\'s lock for changes, but named no state it read the step in, and such a write is not made. No UPDATE of the step was sent to the database. Ask for the status of the run (wp_site_push action=status) and go on from there.',
	'Step %1$d of run %2$d is not written: when it was to be written, the row of AlphaBridge\'s lock for changes was not this call\'s own, and who holds the lock cannot be told here. Ask for the status of the run (wp_site_push action=status): where it shows the run interrupted, wp_site_revert action=plan with this run_id goes on from there, or a person closes it as checked on the page AlphaBridge → Staging.',
	// includes/sync/class-sync-run.php (part 3-3 of the lock for changes: the state of a run not moved because the row of the lock was not the call's own, Z6; a write asked for the own row without a change of the state, B1; the refusal of B2 above replaced one for one, C1 on part 3-1).
	'The run %d is not moved to its new state: when it was to be written, the row of AlphaBridge\'s lock for changes was not this call\'s own, and who holds the lock cannot be told here. Ask for the status of the run (wp_site_push action=status): where it shows the run interrupted, wp_site_revert action=plan with this run_id goes on from there, or a person closes it as checked on the page AlphaBridge → Staging.',
	'Step %1$d of run %2$d is not written: the call asked to write it only on its own row of AlphaBridge\'s lock for changes, but requested no change from the state it read. No UPDATE of the step was sent to the database. Ask for the status of the run (wp_site_push action=status) and go on from there.',
	// includes/sync/class-sync-revert.php (the way back leaves out a step of a kind this installation does not write: the refusal of a call over steps that names such a step, left_out()).
	'Step %1$d is of the kind %2$s, and this installation of AlphaBridge does not write that kind: no way back is planned, and the step does not count as taken back. Renew the licence or activate AlphaBridge Pro, then plan the way back again; or choose other steps, or leave steps out.',
	// includes/sync/class-sync-revert.php and includes/class-transfer-view.php (what the way back says of the steps it leaves out: a run whose written steps still to take back are all of kinds this installation does not write, way_back(); the label of a pair left out on the page).
	'Run %1$d has written steps to take back, and this installation of AlphaBridge writes none of their kinds (%2$s): no way back is planned, and no step counts as taken back. Renew the licence or activate AlphaBridge Pro, then plan the way back again.',
	'left out (this installation of AlphaBridge does not write its kind): renew the licence or activate AlphaBridge Pro, then take this pair back here',
	// includes/sync/class-sync-revert.php (the sentence of the beginning on the steps the plan left out: a way back that leaves out steps of kinds this installation does not write, begin_locked()).
	'The plan left %1$d step out: this installation of AlphaBridge does not write its kind (%2$s). It is not taken back and does not count as taken back; renew the licence or activate AlphaBridge Pro, and once this run is closed, plan the way back again.' . "\0" . 'The plan left %1$d steps out: this installation of AlphaBridge does not write their kinds (%2$s). They are not taken back and do not count as taken back; renew the licence or activate AlphaBridge Pro, and once this run is closed, plan the way back again.',
	// includes/sync/class-sync-revert.php (the plan of the way back of a closed run asks once whether the backups of the run are still in the protected store: the sentence before the error of the reader where that cannot be read, and the refusal where they are gone, left_out()).
	'The way back of run %d is not planned, and no step counts as taken back: whether the backups of the run are still in the protected store could not be read, so nothing is said about them here. Plan the way back again once the store can be read (wp_site_revert action=plan).',
	'The backups of run %d are no longer in the protected store, so no way back is planned, and no step counts as taken back. The backups of the last three completed takeovers are kept without an age, others for the period their close got. Use wp_site_push action=status to see the steps of the run; what should go back is put back by hand in wp-admin.',
	// includes/sync/class-sync-engine.php and includes/class-transfer.php (the end of a way back that left steps out, T4-9: the sentence on the steps left out, open, with the way on, left_out_note(); the sentence of the page for such a way back closed with findings, go_on()).
	'The way back left %1$d step of run %2$d out (step %3$s: %4$s): this installation of AlphaBridge does not write its kind. It is not taken back and stays open; renew the licence or activate AlphaBridge Pro, then plan its way back again.' . "\0" . 'The way back left %1$d steps of run %2$d out (steps %3$s: %4$s): this installation of AlphaBridge does not write their kinds. They are not taken back and stay open; renew the licence or activate AlphaBridge Pro, then plan their way back again.',
	// includes/sync/class-sync-engine.php (phase 7 without a writer, T5 of Zweig 7 of the move, V7-4: the sentence on the written objects phase 7 skipped, skipped_note()).
	'Phase 7 skipped %d written object whose writer is not active on this site; its kind, subtype and reference are in the result. Check that the plugin that writes this kind is active before the next push.' . "\0" . 'Phase 7 skipped %d written objects whose writer is not active on this site; their kind, subtype and reference are in the result. Check that the plugin that writes these kinds is active before the next push.',
	'The way back (run %d) is closed with findings. Its steps below say what was left and why.',
	// includes/sync/class-sync-packers.php (part 8.2a of the move: no packer for the purpose of a package, an answer of a packer outside its contract).
	'This site makes and takes no packages of %s, so nothing of this package was made or taken. Pass purpose=inventory, purpose=env, purpose=objects or purpose=media.',
	'The packer of packages of %1$s answered %2$s outside its contract, so nothing of this package was made or taken. Ask the maker of the plugin that brings the packer for a version that keeps the contract, then call again.',
	// includes/sync/class-sync-engine.php (part 9.4b of the move, B1: the close of a way back names each step it closed without the writer of its kind, open, closed_note()).
	'Step %1$d of the way back put nothing back: this installation of AlphaBridge does not write its kind (%2$s). The step it was to take back does not count as taken back and stays open; plan the way back again once this installation writes that kind.',
	// includes/sync/class-sync-export.php, class-sync-import.php and class-sync-push.php (part 9.5a of the move: the refusals of a purpose without a packer of code, variant A; a package for a report without report_hash; nothing of the selection written, with the kinds this site writes).
	'No package was made: this site makes packages of the inventory and of the environment of the staging site, packages of objects for a report and packages of the files of its attachments, and purpose is missing or names none of them. Pass purpose=inventory, purpose=env, purpose=objects or purpose=media.',
	'This site held the package for a purpose it does not take (it takes purpose=inventory, purpose=env, purpose=objects and purpose=media), so what arrived of it was removed. Call again with the manifest and purpose as wp_site_export gave them on the staging site.',
	'Nothing was taken: this site takes packages of the inventory and of the environment of the staging site, packages of objects for a report and packages of the files of its attachments (purpose says what a package is read for), and purpose is missing or names none of them. Pass purpose=inventory, purpose=env, purpose=objects or purpose=media with the manifest, as wp_site_export gave it.',
	'This package is read for one report, and this call passes no report_hash of 64 hex characters, so nothing was taken. Pass report_hash with the manifest: the 64 hex characters wp_site_diff gave for the report the objects are for (the same the staging site made the package for).',
	'Nothing of the selection is written in this version: no entry a takeover writes was chosen. Choose entries the report marks take_over or create of a kind this site writes; the preview names every other entry as locked, with its reason.',
	'Nothing of the selection is written in this version: %s Choose entries the report marks take_over or create of a kind this site writes; the preview names every other entry as locked, with its reason.',
	// includes/sync/class-sync-run.php (52d, Codex r3 on 5.2c: a close as checked not known to be written after a connection lost within it, not_sure()).
	'The close as checked of run %d is not surely written: the connection to the database changed within it, or the run and its steps do not read back as closed. Ask for the status of the run (wp_site_push action=status) and, where it is not closed, close it as checked again.',
	// includes/sync/class-sync-revert.php, class-sync-run.php, class-sync-engine.php, includes/class-transfer.php and class-transfer-view.php (ohne-lizenz-wege, part 8.1a: the ways that go for a run without a writer of its kinds or the entrance of the code).
	'Run %d is interrupted: no step runs and no new run begins until a person closes it as checked.',
	'A step began and the request that ran it ended before it finished. Nothing more is written until a person decides: read the journal below, check the objects it names in wp-admin, then close the run as checked here (nothing is written; the pairs of its steps left begun become unclear).',
	'Each pair of a kind this installation of AlphaBridge writes goes back on its own, byte for byte where a part is still what the run wrote. A part changed here since is left with its value before; an object the run made stays as a rest. The pairs of the kinds %s are left out: renew the licence or activate AlphaBridge Pro, then take them back here.',
	'A takeover listed here may have pairs this installation of AlphaBridge cannot take back now (of kinds it does not write, or of plugins or themes without the way back for code): its run names why.',
	'Aborting closes an open run: what its steps wrote stays; a pair goes back here where this installation of AlphaBridge has its way back. For a kind it does not write, renew the licence or activate AlphaBridge Pro; a plugin or theme without the way back for code is put back by hand. The backups of the last three completed takeovers are kept without an age; others for the period their close got.',
	'Step %1$d of run %2$d was begun by a request that ended before it finished (the lock is no longer held): the next call that reads the run with the lock (wp_site_push action=status) marks it interrupted. Then a person closes it as checked on the page AlphaBridge → Staging.',
	'Run %d is interrupted, and no key of the staging site is confirmed here: a person reads its journal and closes it as checked on the page AlphaBridge → Staging (nothing is written).',
	'Run %d is closed as aborted. What its steps wrote stays as written.',
	'Only an open run is aborted; this run is %s.',
	'One way: a person closes it as checked on the page AlphaBridge → Staging after reading its journal (nothing is written; pairs with unclear parts become unclear).',
	'The run %1$d is %2$s: no way back is running for it. Ask for its status (wp_site_push action=status).',
	'This installation of AlphaBridge has no way back for code (its entrance is not loaded), so the pairs of run %d are not taken back here: put the old version back by hand in wp-admin with the version of before.',
	'This installation of AlphaBridge has no way back for code (its entrance is not loaded), so wp_site_revert takes none of the steps of run %d back: put the old version back by hand in wp-admin with the version of before.',
	'This installation of AlphaBridge writes none of the kinds of the pairs of run %1$d (%2$s), so none of them is taken back here. Renew the licence or activate AlphaBridge Pro, then take them back here.',
	'Run %1$d has written steps to take back, and this installation of AlphaBridge writes none of their kinds (%2$s), so wp_site_revert plans no way back for it. Renew the licence or activate AlphaBridge Pro, then plan the way back.',
	'The pairs of run %1$d of the kinds this installation of AlphaBridge writes can be taken back below; those of the kinds %2$s are left out. Renew the licence or activate AlphaBridge Pro, then take them back here.',
	'wp_site_revert action=plan with run_id %1$d takes back its steps of the kinds this installation of AlphaBridge writes; it leaves out those of the kinds %2$s, and they stay open. Renew the licence or activate AlphaBridge Pro, then plan their way back.',
	'The run is closed.',
	'Run %d is a way back of plugins or themes that stands still, and this installation of AlphaBridge has no way back for code (its entrance is not loaded), so it takes no step and wp_site_revert refuses it. A person closes it as checked on the page AlphaBridge → Staging («Close as checked»): nothing is swapped or put back, and each of its steps stays as it is.',
	'It was interrupted (a step began and its request ended): a person closes it as checked on the page AlphaBridge → Staging after reading its journal; then a new run can begin.',
	// includes/class-transfer.php (ohne-lizenz-wege, part 8.1b: before the click the period the close stores, after it the period of the stored row; the two texts of the way back of the code that stands still without their period replace those of part 5.2)
	'Run %d is a way back of plugins or themes, and this installation of AlphaBridge has no way back for code (its entrance is not loaded): it is not aborted. Close it as checked on the page AlphaBridge → Staging («Close as checked»): nothing is swapped or put back, each of its steps stays as it is, and the site takes a new run again. The steps the way back has not run can be taken back once the way back for code is here again, and only while the backups of the run that wrote are still in the protected store.',
	'Run %d is closed as checked without the way back for code (its entrance is not loaded): nothing was swapped or put back, each of its steps stays as it is, and the site takes a new run again. The steps of the way back it had not run can be taken back once the way back for code is here again and the key of the staging site is confirmed (wp_site_revert action=plan for the run that wrote), and only while the backups of the run that wrote are still in the protected store.',
	'Closed now, no period is stored for the backups for its way back: the clean-up keeps them as long as the run that wrote is there. Where the filter ab_mcp_staging_backup_days gives no whole number of days from 0 to 3650, check the code that hooks it.',
	'Closed now, the backups for its way back are kept %d day after the close.' . "\0" . 'Closed now, the backups for its way back are kept %d days after the close.',
	'Closed now, the backups for its way back are kept until %s.',
	'After that the clean-up may remove them, and its steps of kinds this installation of AlphaBridge does not write (%s) can no longer be taken back, not even once the licence is renewed or AlphaBridge Pro is activated.',
	'The backups for its way back are kept until %s.',
	'No period is stored for the backups for its way back: the clean-up keeps them as long as the run that wrote is there.',
);
