#!/usr/bin/env python3
"""Writes tests/mutation/lists/tausch.php: one entry per clause of the swap of
the code of the site (Z8b branch 5: the kind code and its rights, the plan and
the steps of a run of the code, the swap with its promises of plan 3.1). Every
search is checked to occur exactly once in its file, and the test of its
expect to be a method of the class its run names, before the list is written;
each entry runs that test only.

    python3 tests/mutation/gen/tausch.py

Run it again after a change of these classes, then the list
(tests/mutation/run.php). Development only: /tests ships with no release.
"""
import os, re, sys
ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__)))))
DE = 'includes/sync/class-sync-decision.php'
PU = 'includes/sync/class-sync-push.php'
EN = 'includes/sync/class-sync-engine.php'
ST = 'includes/sync/class-sync-code-stage.php'
PS = 'includes/class-protected-store.php'
RV = 'includes/sync/class-sync-revert.php'
RU = 'includes/sync/class-sync-run.php'
FK = 'includes/sync/class-sync-file-kind.php'
EV = 'includes/sync/class-sync-env.php'
FM = 'includes/sync/class-sync-file-manifest.php'
SI = 'includes/class-store-inputs.php'
MD = 'includes/sync/class-sync-media.php'
AW = 'includes/sync/class-sync-attachment-writer.php'
VAR = {DE: '$de', PU: '$pu', EN: '$en', ST: '$st', PS: '$ps', RV: '$rv', RU: '$ru', FK: '$fk', EV: '$ev', FM: '$fm', SI: '$si', MD: '$md', AW: '$aw'}
CLASSES = {'kind': ('unit', 'SyncCodeKindTest'), 'env': ('unit', 'SyncEnvTest'), 'run': ('unit', 'SyncRunTest'),
           'ops': ('unit', 'SyncCodeOpsTest'), 'coderun': ('it', 'SyncCodeRunTest'), 'store': ('it', 'ProtectedStoreTest'),
           'storeunit': ('unit', 'ProtectedStoreTest'), 'guard': ('unit', 'StoreRemoverGuardTest'), 'swapunit': ('unit', 'SyncCodeSwapTest'),
           'inputs': ('unit', 'StoreInputsTest'), 'manifest': ('unit', 'SyncFileManifestTest'), 'forms': ('unit', 'SyncFileFormsTest'),
           'report': ('unit', 'SyncReportTest'), 'nocode': ('it', 'SyncCodeWithoutEntranceTest'),
           'mediapaths': ('unit', 'SyncMediaPathsTest'), 'mediapackage': ('unit', 'SyncMediaPackageTest')}
entries = []


def e(id_, clause, file, search, replace, run, expect, match=None):
    # The runner takes no empty replacement: a removed clause leaves a comment.
    # expect names the test the entry runs; match, where given, is what its red
    # run must show instead of that name: the assertion meant (as gen/sperre.py).
    if '' == replace:
        replace = '/* removed */' + ('\n' if search.endswith('\n') else '')
    entries.append(('tausch/' + id_, clause, file, search, replace, run, expect, match))


# ------------------------------------------- the report: a unit the swap takes over (E5, F5)
PARTS = 'testThePartsOfAUnitWithAPairAreJudgedEachAgainstItsOwnBase'
DIFFERS = 'testAPluginWhoseFilesOrMainFilesRunningDifferDiffersWithThePart'
ONE = 'testAUnitOnOneSideOnly'
TAKES = "\t\t$takes   = $swapped && 'changed_on_staging' === $files && 'changed_on_staging' === $entry['result'];"
e('unit-takes', 'unit_way(): the files of a plugin or theme changed on staging and unchanged here are taken over', DE,
  TAKES, "\t\t$takes   = false;", 'env', PARTS)
e('unit-takes-swapped-only', 'unit_way(): only of a kind the swap writes; a unit of another kind waits with the lock of its kind', DE,
  TAKES, "\t\t$takes   = 'changed_on_staging' === $files && 'changed_on_staging' === $entry['result'];", 'env', 'testOnlyAUnitOfAKindTheSwapWritesIsTakenOverEvenWhereItsKindHasNoLock')
e('unit-takes-no-conflict', 'unit_way(): nothing of a unit is taken over while a part of it is in conflict', DE,
  TAKES, "\t\t$takes   = $swapped && 'changed_on_staging' === $files;", 'env', PARTS)
e('unit-takes-files', 'unit_way(): the files are what the swap takes; which main files run alone waits with the lock of its kind', DE,
  TAKES, "\t\t$takes   = $swapped && 'changed_on_staging' === $entry['result'];", 'env', PARTS)
e('unit-takes-action', 'unit_way(): what the swap takes over says take_over', DE,
  "\t\t} elseif ( $takes ) {\n\t\t\t$entry['action'] = 'take_over';", "\t\t} elseif ( false ) {\n\t\t\t$entry['action'] = 'take_over';", 'env', PARTS)
e('unit-takes-no-lock', 'unit_way(): what the swap takes over carries no lock of its kind', DE,
  "( ! $takes && in_array( $entry['result'], array( 'changed_on_staging', 'conflict' ), true ) )", "( in_array( $entry['result'], array( 'changed_on_staging', 'conflict' ), true ) )", 'env', PARTS)
e('unit-differs-no-stage', 'unit_way(): a plugin or theme that differs without a pair waits for its pair, with no lock of a stage', DE,
  "\t\t$waits = null === $switch && ( $swapped ? (", "\t\t$waits = null === $switch && ( false ? (", 'env', DIFFERS)
UNIT_NEW = "\t\treturn in_array( $kind, self::SWAPPED, true ) || in_array( $kind, self::FILES, true ) ? 'create' : 'locked';"
e('unit-new-create', 'unit_new(): a plugin or theme only on staging is made here by the swap (F5)', DE,
  UNIT_NEW, "\t\treturn 'locked';", 'env', ONE)
e('unit-new-swapped-only', 'unit_new(): a unit of another kind (the theme choice) only on staging stays locked', DE,
  UNIT_NEW, "\t\treturn 'create';", 'env', ONE)

# ------------------------------------------- the report: the files of the site (Z8b branch 7, F2)
FILES1 = 'testAFileOfTheSiteIsOfferedChangedMadeOrLockedAndOneOnlyHereIsKept'
RULE = 'testTheTypeRuleByNameLocksCodeInTheUploadsWithItsWay'
e('files-new', 'unit_new(): a file of the site only on staging is made here as well (FILES)', DE,
  UNIT_NEW, "\t\treturn in_array( $kind, self::SWAPPED, true ) ? 'create' : 'locked';", 'env', ONE)
e('files-takes', 'unit_way(): a file of the site changed on staging and unchanged here is taken over (FILES)', DE,
  "\t\t$swapped = in_array( $kind, self::SWAPPED, true ) || in_array( $kind, self::FILES, true );", "\t\t$swapped = in_array( $kind, self::SWAPPED, true );", 'env', FILES1)
e('files-gone', 'unit_gone(): a file of the site removed on staging and unchanged here is removed as well (FILES)', DE,
  "\t\treturn in_array( $kind, self::SWAPPED, true ) || in_array( $kind, self::FILES, true ) ? 'remove' : 'locked';", "\t\treturn in_array( $kind, self::SWAPPED, true ) ? 'remove' : 'locked';", 'env', 'testAUnitRemovedOnStagingAndUnchangedHereIsOfferedForRemovalAndOneOnlyHereNever')
e('files-only-live-keep', 'unit_item(): a unit only on this site without a pair is kept, never made or touched (G1)', DE,
  "\t\t\t\t$entry['action'] = null === $s ? 'keep' : self::unit_new( $kind );", "\t\t\t\t$entry['action'] = self::unit_new( $kind );", 'env', FILES1)
e('files-type-rule', 'unit_entry(): a name the type rule refuses is locked with its way where a takeover would write (L2)', DE,
  "\t\tif ( in_array( $entry['subtype'], self::FILES, true ) && in_array( $entry['result'], self::FILE_RULED, true ) ) {", "\t\tif ( false ) {", 'env', RULE)
e('files-php-in', 'admit(): an extension PHP runs in any part of the name of a file of the uploads is refused, x.php.jpg as well (G2)', FK,
  "in_array( $name, self::SERVER_FILES, true ) || self::php_in( $name ) ) {\n\t\t\treturn 'files:code_in_uploads';",
  "in_array( $name, self::SERVER_FILES, true ) ) {\n\t\t\treturn 'files:code_in_uploads';", 'env', RULE)

# ------------------------------------------- the fix of the Free part of branch 7 (Codex HOCH 1 and 2, Fable M1, M2, M4, P1)
MEDIA = 'testAFileOfTheUploadsThatMayBeAFileOfAnAttachmentOnOneSideIsNeitherMadeNorRemoved'
MAYBE = "\t\treturn ( $media['s'][ $group ] ?? null ) !== ( $media['l'][ $group ] ?? null );"
e('files-media-lock', 'unit_item(): a file of the uploads that may be a file of an attachment on the other side is neither made nor removed (M2)', DE,
  "\t\t\tif ( null !== $media && in_array( $entry['action'], array( 'create', 'remove' ), true ) ) {", "\t\t\tif ( false ) {", 'env', MEDIA)
e('files-media-differ', 'media_maybe(): the file lists of the attachments in its folder differ between the sides: it may be one (M2)', EV,
  MAYBE, "\t\treturn false;", 'env', MEDIA)
e('files-media-same', 'media_maybe(): the same file lists in its folder: it is no file of an attachment there, made or removed as before', EV,
  MAYBE, "\t\treturn true;", 'env', MEDIA)
# ------------------------------------------- limits 11 and 12 of the Free bundle (F1): the uploads in the report
GUARD = 'testAFolderOfTheUploadsAFileOfTheServerGuardsOnStagingOnlyIsLockedWhole'
LISTS = 'testInAFolderOfAPluginAFileRemovedOnStagingIsKeptAndOneOnlyThereIsMadeOnlyWithTheListsOfBothSides'
e('files-media-create', 'media_maybe(): a file only on staging is made where the lists of its folder are read whole and sure on both sides, also apart (limit 11)', EV,
  "\t\tif ( $create ) {\n\t\t\treturn false;", "\t\tif ( false ) {\n\t\t\treturn false;", 'env', MEDIA)
e('files-guarded', 'upload_lock(): a file in a folder guarded on staging and not here is locked (limit 12)', EV,
  "\t\t\treturn 'files:guarded_folder';", "\t\t\treturn null;", 'env', GUARD)
e('files-guarded-same', 'guarded(): the same file of the server here guards nothing (limit 12)', EV,
  "&& ! ( is_string( $line['hash'] ?? null ) && is_string( $here ) && hash_equals( $line['hash'], $here ) ) ) {", ") {", 'env', GUARD)
GUARDS = 'testAFileOfTheServerGuardsItsFolderBelowAYearFolderFromTheTopAndBeforeTheFileLists'
TOP = "'' === $folder ? self::in_folder( $path ) : 0 === strpos( (string) $path, (string) $folder )"
e('files-guarded-top', 'guards_path(): the file of the server at the top guards the folders other than the year folders (limit 12, Codex on F1)', EV,
  TOP, "'' === $folder ? false : 0 === strpos( (string) $path, (string) $folder )", 'env', GUARDS)
e('files-guarded-top-folders', 'guards_path(): the file of the server at the top guards no year folder nor a file at the top (limit 12, Codex on F1)', EV,
  TOP, "0 === strpos( (string) $path, (string) $folder )", 'env', GUARDS)
# ------------------------------------------- the media path after limit 12 (bf-schutz): an attachment in a guarded folder
ATTACHED = 'testAnAttachmentInAFolderAFileOfTheServerGuardsOnStagingAndNotHereIsLocked'
e('media-guarded', 'guard_locks(): an attachment whose folder is guarded on staging and not here is locked (media path, limit 12)', DE,
  "AB_MCP_Sync_Env::guards_path( (string) ( $item['s']['identity']['file'] ?? '' ), $guarded ) ) {", "false ) {", 'env', ATTACHED)
e('media-guarded-env', 'compare(): the folders guarded for the units are those of the media path (media path, limit 12)', EV,
  "'guarded'      => array_merge( $guarded, array_keys( $unread['s']['upload'] ?? array() ) ),", "'guarded'      => array(),", 'env', ATTACHED)
e('media-guarded-older', 'guarded_of(): an older staging without the form of its guards and without the field guards locks every folder other than a year folder (Codex at the end of the Free bundle)', MD,
  "$unknown = null === $field && ! $known ? array( '' ) : array();", "$unknown = array();", 'mediapaths', 'testAnOlderStagingWithoutTheFormOfItsGuardsAndWithoutTheFieldLocksTheFoldersOtherThanTheYearFolders')
e('media-guarded-unknown', 'guards_path(): without an environment a folder other than a year folder locks (media path, limit 12)', EV,
  "null === $folders ? array( '' ) : $folders", "null === $folders ? array() : $folders", 'env', ATTACHED)
e('media-guarded-create', 'guard_locks(): in the report only a new attachment, a takeover of a pair may change its rows only (media path, limit 12, bf-schutz-beh (c1))', DE,
  "'attachment' === $item['kind'] && 'create' === $item['action'] && ", "'attachment' === $item['kind'] && in_array( $item['action'], array( 'create', 'take_over', 'choose' ), true ) && ", 'env', ATTACHED)
# the end of the Free bundle (Nachtrag am Bündelende, Steuerung 14.12. 12:43): no held folder name in the field guards; the byte form of a path
e('media-guards-held', 'guards_named(): a folder name a credential holds leaves the field guards out whole (media path, limit 12, Nachtrag (1))', MD,
  "\t\t\tif ( null !== AB_MCP_Sync_Env::held( (string) $folder, $extra ) ) {", "\t\t\tif ( false ) {", 'mediapaths', 'testAFolderWhoseNameACredentialHoldsLeavesTheFieldGuardsOutWhole')
e('media-guarded-bytes', 'guarded_write(): a path in the byte form of the canon is read as the writer lays it (media path, limit 12, Nachtrag (2))', AW,
  "if ( '' === $path || ! AB_MCP_Sync_Env::guards_path( $path, $guarded ) ) {", "if ( '' === $path || is_array( $file['path'] ) || ! AB_MCP_Sync_Env::guards_path( $path, $guarded ) ) {", 'mediapackage', 'testAPathInTheByteFormInAGuardedFolderLocksAsThePlainOne')
e('files-guarded-anywhere', 'guarded(): a file of the server guards its folder also below a year folder (limit 12, Codex on F1)', EV,
  "\t\t\tif ( in_array( strtolower( basename( $ref ) ), self::GUARDS, true ) && ! (", "\t\t\tif ( self::in_folder( $ref ) && in_array( strtolower( basename( $ref ) ), self::GUARDS, true ) && ! (", 'env', GUARDS)
BOTH = "\t\treturn self::in_folder( $ref ) && self::media_maybe( $media, $ref, true ) ? 'files:media_file' : null;"
e('files-media-both', 'upload_lock(): a file on both sides in a folder other than a year folder is not taken over without the lists of both sides (limit 11, Codex on F1)', EV,
  BOTH, "\t\treturn null;", 'env', 'testInAFolderOfAPluginAFileOnBothSidesIsTakenOverOnlyWithTheListsOfBothSides')
e('files-media-both-folder', 'upload_lock(): in a year folder a file on both sides is taken over as before (limit 11, Codex on F1)', EV,
  BOTH, "\t\treturn self::media_maybe( $media, $ref, true ) ? 'files:media_file' : null;", 'env', 'testInAFolderOfAPluginAFileOnBothSidesIsTakenOverOnlyWithTheListsOfBothSides')
e('files-guarded-take', 'unit_way(): a file in a folder guarded on staging only is never taken over (limit 12)', DE,
  "\t\tif ( null !== $guard && $takes ) {", "\t\tif ( false ) {", 'env', GUARD)
e('files-folder-keep', 'unit_gone(): a file of the uploads outside the year folders removed on staging is kept, never removed (limit 12)', DE,
  "\t\tif ( 'upload' === $kind && AB_MCP_Sync_Env::in_folder( $ref ) ) {", "\t\tif ( false ) {", 'env', LISTS)
FOLDER = 'testAFolderOfAKindThatCannotBeAddressedIsNotReadNeverEmpty'
ABSENT = "\t\t\treturn self::units_done( self::absent( $dir ) ? array() : array( self::root_unit( $kind, 'unreadable' ) ) );"
e('kind-folder-unread', 'unit_step(): the folder of a kind that cannot be addressed is not read, never empty (M1)', EV,
  ABSENT, "\t\t\treturn self::units_done( array() );", 'env', FOLDER)
e('kind-folder-absent', 'unit_step(): absent only where a folder above lists without the way to it', EV,
  ABSENT, "\t\t\treturn self::units_done( array( self::root_unit( $kind, 'unreadable' ) ) );", 'env', FOLDER)
WAY = 'testAPathBelowTheFolderOfItsKindIsReadOnlyWhereNoFolderOnItsWayIsALink'
e('manifest-way', 'whole(): every folder on the way to a unit named by its path is asked by lstat() (M4)', FM,
  "\t\t\tforeach ( array_slice( explode( '/', (string) $name ), 0, -1 ) as $part ) {", "\t\t\tforeach ( array() as $part ) {", 'manifest', WAY)
e('manifest-way-link', 'whole(): a link on the way locks the unit, nothing behind it is read (Codex HOCH 2)', FM,
  "\t\t\t\tif ( 0120000 === ( (int) $up['mode'] & 0170000 ) ) {", "\t\t\t\tif ( false ) {", 'manifest', WAY)
KIND_OLD = "array( 'type' => 'string', 'empty' => false, 'max_bytes' => null, 'in' => array( 'plugin', 'theme' ) ),"
e('forms-index-kind', 'code.index: the kind of a file of a package is a kind of the run (P1)', SI,
  "\t\t\t\t\t\t\t\t\t// The kinds of a run (Z8b branch 7, P1).\n\t\t\t\t\t\t\t\t\t'kind'   => self::UNIT_KIND,", "\t\t\t\t\t\t\t\t\t'kind'   => " + KIND_OLD, 'forms', 'testTheIndexOfAPackageOfCodeNamesTheKindsOfTheRun')
e('forms-state-kind', 'stage.state: the kind of the unit of a stage is a kind of the run (P1)', SI,
  "\t\t\t\t\t\t\t\t// The kinds of a run (Z8b branch 7, P1).\n\t\t\t\t\t\t\t\t'kind' => self::UNIT_KIND,", "\t\t\t\t\t\t\t\t'kind' => " + KIND_OLD, 'forms', 'testTheStateOfAStageNamesTheKindsOfTheRun')

# ------------------------------------------- the plan: a unit of code is no step of the contents (E19, Z30)
VERDICT = 'testWhichEntryOfAReportIsAStepLockedOrNothing'
Z30 = "\t\tif ( 'environment' === $entry['kind'] && ( in_array( $action, array_merge( array( 'take_over', 'create' ), AB_MCP_Sync_Decision::UNIT_STEPS ), true ) || ( 'choose' === $action && 'staging_wins' === $choice ) ) ) {"
e('z30-unit-no-content-step', 'verdict(): a unit of code the swap takes over or makes is never an item of a run of the contents (Z30)', PU,
  Z30, "\t\tif ( false ) {", 'run', VERDICT)
e('l13-chosen-no-content-step', 'verdict(): a plugin or theme in conflict chosen with staging_wins is never a step of the contents, locked with the way of a run of the code (limit 13)', PU,
  " || ( 'choose' === $action && 'staging_wins' === $choice ) ) ) {", " ) ) {", 'run', VERDICT)

# ------------------------------------------- Z8b limits 6, 10 and 13 (F2 of the Free bundle)
REQ = 'testTheLineOfAPluginCarriesThePluginsItsMainFilesRequire'
e('l6-requires-slug', 'requires_of(): a slug only as WordPress takes it (limit 6)', EV,
  "\t\t\t\tif ( 1 === preg_match( '/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug ) ) {", "\t\t\t\tif ( '' !== $slug ) {", 'env', REQ)
e('l6-requires-unknown', 'unit_requires(): a head of a main file not read leaves requires unknown, never none (limit 6)', EV,
  "\t\t\tif ( null === $slugs ) {\n\t\t\t\treturn null;", "\t\t\tif ( false ) {\n\t\t\t\treturn null;", 'env', REQ)
e('l6-line-without-requires', 'fields_of(): a line of a unit without requires (a version before) is taken (limit 6)', EV,
  "\t\tforeach ( in_array( $line['env'], self::UNITS, true ) ? self::UNIT_LATER : ( array( 'files' => self::FILES_LATER, 'page' => array( 'gone' ) )[ $line['env'] ] ?? array() ) as $later ) {", "\t\tforeach ( in_array( $line['env'], self::UNITS, true ) ? array( 'update_uri' ) : ( array( 'files' => self::FILES_LATER, 'page' => array( 'gone' ) )[ $line['env'] ] ?? array() ) as $later ) {", 'env', REQ)
CHOICE = "\t\treturn ! in_array( 'conflict', $states, true );"
e('l13-choose', 'unit_choice(): a plugin or theme whose files changed on both sides is a choice of a person (limit 13)', DE,
  CHOICE, "\t\treturn false;", 'env', PARTS)
e('l13-choose-no-other-conflict', 'unit_choice(): no choice while another part of it is in conflict: locked, code:live_changed (limit 13)', DE,
  CHOICE, "\t\treturn true;", 'env', PARTS)
e('l13-choose-swapped-only', 'unit_choice(): only a plugin or theme; the files of the site in conflict stay locked (limit 13)', DE,
  "\t\tif ( ! in_array( $kind, self::SWAPPED, true ) || ! is_array( $states ) || 'conflict' !== ( $states['files'] ?? null ) ) {", "\t\tif ( ! is_array( $states ) || 'conflict' !== ( $states['files'] ?? null ) ) {", 'env', FILES1)
# staging_wins only with the entrance of the code (Z8b limit 13, free-sw-eingang)
NOENTRANCE = 'testWithoutTheEntranceOfTheCodeAUnitChangedOnBothSidesIsLockedWithTheWayByHand'
e('l13-choose-only-with-entrance', 'unit_way(): the choice only where the entrance of the planning of the code is here, else locked as before limit 13 (code:live_changed)', DE,
  "\t\tif ( $choice && AB_MCP_Sync_Push::chooses_code() ) {", "\t\tif ( $choice ) {", 'env', NOENTRANCE)
e('l13-entrance-asked', 'chooses_code(): an entrance of the planning of the code that is here lets the report offer the choice (limit 13)', PU,
  "\t\treturn null !== self::$code;", "\t\treturn false;", 'env', PARTS)
e('l13-entrance-pro-sentence', 'unit_way(): without the entrance, the lock of a plugin or theme that is a choice in Pro says so (CHOICE_IN_PRO, limit 13)', DE,
  "\t\t\t\t$live['reason'] .= ' ' . self::CHOICE_IN_PRO;", "\t\t\t\t$live['reason'] .= '';", 'env', NOENTRANCE)
CHOSEN = 'testAPluginInConflictChosenWithStagingWinsIsPlannedWithTheHashOfItsFilesHere'
e('l13-plan-holds-hash', 'code_of(): the plan of the code holds the hash of the files here of a unit chosen with staging_wins (limit 13)', PU,
  "\t\treturn is_array( $code ) && array() !== $with['chosen'] ? $code + array( 'code_chosen' => $with['chosen'] ) : $code;", "\t\treturn $code;", 'nocode', CHOSEN)
e('l13-token-binds-hash', 'chosen_state(): the token binds the hash of the files here of a unit chosen with staging_wins (limit 13)', PU,
  "\t\treturn empty( $plan['code_chosen'] ) ? array() : array( 'chosen' => $plan['code_chosen'] );", "\t\treturn array();", 'nocode', CHOSEN)
# after Codex on F2 (entries of bf-beh-F2, taken into the generator by bf-schutz-beh)
e('l13-begins-only-confirmed', 'confirmed(): a plan that chose staging_wins begins only where the token passed its check against this very plan (limit 13, after Codex on F2)', PU,
  "\t\tif ( ( ! empty( $plan['code_chosen'] ) || array() !== self::retires_state( $plan ) ) && ! AB_MCP_Confirm_Token::passed( 'wp_site_push', $a, self::fingerprint( $plan ) ) ) {", "\t\tif ( false ) {", 'nocode', 'testAChoiceOfStagingWinsBeginsOnlyWithTheHashOfItsFilesTheTokenConfirmed')
e('l13-unread-locks-plan', 'chosen_unread(): a unit chosen with staging_wins whose files here are not read whole locks the plan before of() (limit 13, after Codex on F2)', PU,
  "\t\tif ( array() === $unread ) {", "\t\tif ( true ) {", 'nocode', 'testAPluginChosenWithStagingWinsWhoseFilesHereAreNotReadWholeIsLockedByThePlan')
e('l13-chosen-changed-named', 'chosen_changed(): a token refused because the files here of a unit chosen with staging_wins changed since the preview names the unit and the way by hand (limit 13, Free part of Behebung P5, 7)', PU,
  "&& ( $was['hash'] ?? null ) !== $unit['hash'] ) {", "&& false ) {", 'nocode', 'testATokenOfAPluginThatWroteIntoItsFolderSinceThePreviewIsRefusedWithThePluginByName')
e('l10-font-posts', 'table_result(): a font family or face removed on staging and unchanged here is offered for removal by its number, no *:delete (limit 10)', DE,
  "\t\tif ( 3 === $row && 'post' === $item['kind'] && in_array( $item['subtype'], self::FONT_POSTS, true ) ) {", "\t\tif ( false ) {", 'report', 'testAFontRemovedOnStagingIsRemovedOnlyByItsNumber')
e('l10-font-file-way', 'unit_entry(): the entry of a font file offered for removal names the way (limit 10)', DE,
  "\t\tif ( 'font' === $entry['subtype'] && 'remove' === $entry['action'] ) {", "\t\tif ( false ) {", 'env', 'testAUnitRemovedOnStagingAndUnchangedHereIsOfferedForRemovalAndOneOnlyHereNever')

PKG = 'testAUnitFromAPackageOfCodePassesTheCheckOfTheRunAndIsStagedFromIt'
WRIT = 'testAStepOfARunWhosePlanDoesNotReadBackIsJudgedAsNeitherCodeNorObject'
e('engine-written-plan', 'written(): a plan that does not read back judges a step as neither code nor object', EN,
  "\t\tif ( ! is_array( $run['plan'] ) ) {", "\t\tif ( false ) {", 'run', WRIT)
# Through the public way (B of the Codex round 1 on the code, finding 4): a
# plan of the code stored with the run that does not read.

A2T = 'testAReadyStageNotBoundToThisRunThisUnitAndItsStagingHashNeverMakesTheStepDone'

# ------------------------------------------- a group that group() does not give (K4, K4d)
NOGROUP = 'testAGroupWhoseSidecarOrFolderCannotBeReadIsRefusedByEveryCallWithOneTextThatClaimsNeitherGoneNorThere'
GRP = "\t\tif ( null === $entry || $gid !== $entry['gid'] ) {"
e('k4d-group-null', 'group(): a sidecar that gives no entry is no group, read without a warning (K4d)', PS,
  GRP, GRP.replace("null === $entry || ", ''), 'store', NOGROUP)
e('k4d-group-gid', 'group(): a sidecar that holds the entry of another group is not the entry of this one (K4d)', PS,
  GRP, GRP.replace(" || $gid !== $entry['gid']", ''), 'store', NOGROUP)
e('k4d-group-folder', 'group(): a group whose folder is not there is refused with the one reason of a group not given, not as unsafe (K4d)', PS,
  "? self::unsafe() : self::no_group();", "? self::unsafe() : self::unsafe();", 'store', NOGROUP)

# ------------------------------------------- Teil D3b-1, point 0: the head of the instruction in a function of its own
HEAD = 'testTheHeadOfTheInstructionNamesForEachFormOfAMarkOnlyTheCasesItsCommandsCheck'
e('d3b-head-new-at-target', 'guide_head(): the case of the new version at the target only where the mark names a stage, so the head of a mark with the old version only sends no state to a case it cannot check (Codex on 3014d8b, finding 2; Teil D3b-1, point 0)', PS,
  "\t\t\tif ( null !== $new ) {\n\t\t\t\t/* translators: %s: the name of a section of this file (not translated). */\n\t\t\t\t$cases['nach-den-umbenennungen'] = __( 'The new version is at the target, the old version is at the place of the backup",
  "\t\t\tif ( true ) {\n\t\t\t\t/* translators: %s: the name of a section of this file (not translated). */\n\t\t\t\t$cases['nach-den-umbenennungen'] = __( 'The new version is at the target, the old version is at the place of the backup", 'storeunit', HEAD)

# ------------------------------------------- the reader of the way back (review before H, section 1): AB_MCP_Sync_Run::wrote()
L_RD = 'testTheReaderOfTheWayBackRefusesWhatDoesNotReadBackAndNeverReadsItAsEmpty'
e('l-lauf-ungelesen', 'Run::wrote(): a record of a run that does not read back (its budget) is refused, never read as it is (the reader, skeptic E1b, B1; C3)', RU,
  "isset( $of['unread'] ) || ", '', 'run', L_RD)
e('l-plan-kein-array', 'Run::wrote(): a plan that is none is refused, never read as a run of the contents (the reader)', RU,
  "! is_array( $of['plan'] ) || ", '', 'run', L_RD)
e('l-eintrag-ungelesen', 'Run::wrote(): a record of a step that does not read back (the result of a write step) is refused (the reader; F3 A)', RU,
  "\t\tif ( isset( $step['unread'] ) || $seq < 1", "\t\tif ( $seq < 1", 'run', L_RD)
e('l-eintrag-ohne-schritt', 'Run::wrote(): an entry of a step of the way back that names no step it takes back is refused, never read as step 0 (the reader)', RU,
  " || $seq < 1 || ", ' || ', 'run', L_RD)
e('l-fremder-lauf', 'Run::wrote(): an entry that names another run than the run that wrote is refused, never left out (the reader)', RU,
  " || (int) ( $what['forward_run'] ?? $id ) !== $id ) {", ' ) {', 'run', L_RD)
e('lb-reverts-zahl', 'Run::wrote(): a run of the way back whose plan names its run as a text (reverts[0]) is refused, never read as that run (skeptic over the reader, C4)', RU,
  "is_int( $back ) && ", '', 'run', L_RD)
e('lb-reverts-ab-eins', 'Run::wrote(): a run of the way back whose plan names run 0 or less (reverts[0]) is refused, never read as that run (skeptic over the reader, C4)', RU,
  " && $back > 0 ? $back : ", ' ? $back : ', 'run', L_RD)

# ------------------------------------------------ check and write
src = {f: open(os.path.join(ROOT, f)).read() for f in VAR}
errors = []
for (id_, clause, file, search, replace, run, expect, match) in entries:
    n = src[file].count(search)
    if 1 != n:
        errors.append('%s: search occurs %d times in %s' % (id_, n, file))
    if search == replace:
        errors.append('%s: search is replace' % id_)
    kind, cls = CLASSES[run]
    path = os.path.join(ROOT, 'tests', 'integration' if 'it' == kind else '', cls + '.php').replace('/./', '/')
    if not re.search(r'function ' + re.escape(expect) + r'\(', open(path).read()):
        errors.append('%s: %s is no test of %s' % (id_, expect, path))
ids = [x[0] for x in entries]
if len(ids) != len(set(ids)):
    errors.append('ids twice')
if errors:
    print('\n'.join(errors))
    sys.exit(1)


def php(s):
    return "'" + s.replace('\\', '\\\\').replace("'", "\\'") + "'" if '\n' not in s and '\t' not in s else '"' + s.replace('\\', '\\\\').replace('"', '\\"').replace('$', '\\$').replace('\n', '\\n').replace('\t', '\\t') + '"'


out = ['<?php', '/**', ' * The clauses of the swap of the code of the site (Z8b branch 5: the kind',
       ' * code with the rights of E10 at Z26 and its place in the registry for Z38;',
       ' * the entry of a unit the swap takes over or makes, in the report).',
       ' * Written by tests/mutation/gen/tausch.py from the source; change the entries',
       ' * there and run it again.', ' *',
       ' * the plan of a run of the code, a step of the code in a run and what runs',
       ' * here, three-valued (part 1).',
       ' * Held by the unit suite (SyncCodeKindTest, SyncEnvTest, SyncRunTest,',
       ' * SyncCodeOpsTest, ProtectedStoreTest, StoreRemoverGuardTest,',
       ' * SyncCodeSwapTest, StoreInputsTest, SyncReportTest) and the',
       ' * integration suite (SyncCodeRunTest, ProtectedStoreTest,',
       ' * SyncCodeWithoutEntranceTest).', ' *',
       ' * Not listed, with why (bericht-zweig-5.md), equivalent: in rights() the',
       ' * count of the two halves of a unit beside the kind of unit (a ref without a',
       ' * colon has one half, whose kind is then the whole ref and no kind of UNITS).',
       ' *', ' * @package AlphaBridge_MCP', ' */', '',
       "$unit = static fn( string $class, string $test ): array => array( 'vendor/bin/phpunit', '--no-progress', '--filter', '/[^A-Za-z0-9_]' . $class . '::' . $test . '( |$)/' );",
       "$it   = static fn( string $class, string $test ): array => array( 'vendor/bin/phpunit', '--no-progress', '-c', 'tests/integration/phpunit.xml.dist', '--filter', '/[^A-Za-z0-9_]' . $class . '::' . $test . '( |$)/' );",
       '']
for f, v in VAR.items():
    out.append("%s = '%s';" % (v, f))
out.append('')
out.append('return array(')
for (id_, clause, file, search, replace, run, expect, match) in entries:
    kind, cls = CLASSES[run]
    out.append('\tarray(')
    out.append("\t\t'id'      => %s," % php(id_))
    out.append("\t\t'clause'  => %s," % php(clause))
    out.append("\t\t'file'    => %s," % VAR[file])
    out.append("\t\t'search'  => %s," % php(search))
    out.append("\t\t'replace' => %s," % php(replace))
    out.append("\t\t'run'     => %s( '%s', '%s' )," % ('$unit' if 'unit' == kind else '$it', cls, expect))
    out.append("\t\t'expect'  => %s," % php('/%s/' % (match or expect)))
    out.append('\t),')
out.append(');')
open(os.path.join(ROOT, 'tests/mutation/lists/tausch.php'), 'w').write('\n'.join(out) + '\n')
print('%d entries' % len(entries))
