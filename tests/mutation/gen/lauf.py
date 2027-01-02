#!/usr/bin/env python3
"""Writes tests/mutation/lists/lauf.php: one entry per clause of the run of
the takeover (Z8 branch 8: wp_site_push and wp_site_revert, the engine, the
write boundary, the lock of a boundary, the means, the retention of the
backups). Every search is checked to occur exactly once in its file, and the
test of its expect to be a method of the class its run names, before the
list is written; each entry runs that test only.

    python3 tests/mutation/gen/lauf.py

Run it again after a change of these classes, then the list
(tests/mutation/run.php). Development only: /tests ships with no release.
"""
import os
import re
import sys

ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__)))))
PU = 'includes/sync/class-sync-push.php'
RV = 'includes/sync/class-sync-revert.php'
EN = 'includes/sync/class-sync-engine.php'
PW = 'includes/sync/class-sync-post-writer.php'
GU = 'includes/sync/class-sync-guard.php'
RS = 'includes/sync/class-sync-resources.php'
RU = 'includes/sync/class-sync-run.php'
SC = 'includes/sync/class-sync-schema.php'
TS = 'includes/tools/class-tools-staging.php'
G = 'includes/class-staging-gate.php'
DK = 'includes/sync/class-sync-db-kinds.php'
BK = 'includes/sync/class-sync-backup.php'
CN = 'includes/sync/class-sync-canon.php'
SH = 'includes/sync/class-sync-shown.php'
DE = 'includes/sync/class-sync-decision.php'
RO = 'includes/sync/class-sync-rows.php'
GN = 'includes/sync/class-sync-gone.php'
PL = 'includes/class-put-live.php'
FILEVAR = {SH: '$sh', PU: '$pu', RV: '$rv', EN: '$en', PW: '$pw', GU: '$gu', RS: '$rs', RU: '$ru', SC: '$sc', TS: '$ts', G: '$g', DK: '$dk', BK: '$bk', CN: '$cn', DE: '$de', RO: '$ro', GN: '$gn', PL: '$pl'}

RUNS = {
    'unit': ('unit', 'SyncRunTest'),
    'gate': ('unit', 'StagingGateTest'),
    'it': ('it', 'SyncRunTest'),
    'code': ('it', 'SyncCodeRunTest'),
    'canon': ('unit', 'SyncCanonFormTest'),
    'olw': ('it', 'SyncCodeWithoutEntranceTest'),
    'mrep': ('it', 'SyncMediaReplaceTest'),
    'wbw': ('it', 'SyncWayBackWithoutWriterTest'),
    'ssp': ('it', 'SyncSinglePieceTest'),
    'spr': ('unit', 'StagingPieceRowsTest'),
    'wrt': ('unit', 'SyncWritersTest'),
    'rem': ('it', 'SyncRemoveTest'),
    'gon': ('unit', 'SyncGoneTest'),
    'out': ('it', 'SyncStructureOutTest'),
}

entries = []


def e(id_, clause, file, search, replace, run, expect):
    # The runner takes no empty replacement: a removed clause leaves a comment.
    if '' == replace:
        replace = '/* removed */' + ('\n' if search.endswith('\n') else '')
    entries.append(('lauf/' + id_, clause, file, search, replace, run, expect))


def off(search):
    """The condition of an if taken out: if ( false ) {."""
    return re.sub(r'^(\s*)(\}\s*else)?(if|elseif) \(.*\) \{', lambda m: m.group(1) + (m.group(2) or '') + m.group(3) + ' ( false ) {', search, count=1)


# ------------------------------------------------------------- the tools
REG = 'testBothToolsAreRegisteredLikeTheOtherToolsOfTheTakeover'
WHEN = 'testOnlyPlanAsksForTheToken'
e('push-when', 'push_when(): a strict false for next, step, status and abort only (decision 15)', TS,
  "\t\treturn ! ( isset( $a['action'] ) && in_array( $a['action'], array( 'next', 'step', 'status', 'abort' ), true ) );", "\t\treturn true;", 'unit', WHEN)
e('revert-when', 'revert_when(): a strict false for next and status only', TS,
  "\t\treturn ! ( isset( $a['action'] ) && in_array( $a['action'], array( 'next', 'status' ), true ) );", "\t\treturn true;", 'unit', WHEN)
e('tool-when', 'AB_MCP_Sync_Push::when(): the same rule in the class', PU,
  "\t\treturn ! ( isset( $a['action'] ) && in_array( $a['action'], array( 'next', 'step', 'status', 'abort' ), true ) );", "\t\treturn true;", 'unit', WHEN)
e('gate-ways-back', 'WAYS_BACK: wp_site_revert is a way back the gate never holds', G,
  "\tconst WAYS_BACK  = array( 'wp_undo', 'wp_undo_discard', 'wp_set_preview_protection', 'wp_clear_cache', 'wp_site_revert' );",
  "\tconst WAYS_BACK  = array( 'wp_undo', 'wp_undo_discard', 'wp_set_preview_protection', 'wp_clear_cache' );", 'unit', REG)
e('push-dangerous', 'wp_site_push: Mighty', TS,
  "\t\t\t\t'destructive' => true,\n\t\t\t\t'dangerous'   => true,\n\t\t\t\t'inputSchema' => array(\n\t\t\t\t\t'type'       => 'object',\n\t\t\t\t\t'properties' => array(\n\t\t\t\t\t\t'action'    => array(\n\t\t\t\t\t\t\t'type'        => 'string',\n\t\t\t\t\t\t\t'enum'        => array( 'plan', 'next', 'step', 'status', 'abort' ),",
  "\t\t\t\t'destructive' => true,\n\t\t\t\t'dangerous'   => false,\n\t\t\t\t'inputSchema' => array(\n\t\t\t\t\t'type'       => 'object',\n\t\t\t\t\t'properties' => array(\n\t\t\t\t\t\t'action'    => array(\n\t\t\t\t\t\t\t'type'        => 'string',\n\t\t\t\t\t\t\t'enum'        => array( 'plan', 'next', 'step', 'status', 'abort' ),", 'unit', REG)

# ------------------------------------------------------------- the means
MEANS = 'testTheMeansAreCheckedPerCriterionAndOneInsufficientRefusesWithTheTwoWays'
e('means-reserve', 'check(): the booking with the reserve of 20 % and the test write', RS,
  "\t\t$needed   = (int) ceil( max( 0, (int) $bytes ) * ( 1 + self::RESERVE ) ) + AB_MCP_Store_Budget::TEST_WRITE;", "\t\t$needed   = max( 0, (int) $bytes ) + AB_MCP_Store_Budget::TEST_WRITE;", 'unit', MEANS)
e('means-settable', 'check(): a limit set_time_limit() raises is tight at most', RS,
  "\t\t\tif ( self::INSUFFICIENT === $level && $m['time_limit_settable'] ) {", "\t\t\tif ( false ) {", 'unit', MEANS)
e('means-time-level', 'check(): the time limit against MIN_TIME', RS,
  "\t\t\t$level = self::level( (float) $limit, (float) self::MIN_TIME );", "\t\t\t$level = self::OK;", 'unit', MEANS)
e('means-memory', 'check(): the memory limit against MIN_MEMORY', RS,
  "\t\t\t$criteria[] = self::criterion( 'memory', $memory, self::MIN_MEMORY, self::level( (float) $memory, (float) self::MIN_MEMORY ), sprintf( __( 'Raise the PHP memory limit (memory_limit) to at least %1$s (today %2$s).', 'alphabridge-mcp' ), self::human( self::MIN_MEMORY ), self::human( $memory ) ) );",
  "\t\t\t$criteria[] = self::criterion( 'memory', $memory, self::MIN_MEMORY, self::OK, '' );", 'unit', MEANS)
e('means-space-unknown', 'check(): free space PHP cannot ask is insufficient', RS,
  "\t\tif ( null === $free ) {\n\t\t\t$criteria[] = self::criterion( 'space', 'unknown', $needed, self::INSUFFICIENT,", "\t\tif ( null === $free ) {\n\t\t\t$criteria[] = self::criterion( 'space', 'unknown', $needed, self::OK,", 'unit', MEANS)
e('means-tempo', 'check(): a projected duration over TEMPO_MINUTES is tight', RS,
  "$projected > self::TEMPO_MINUTES * 60 ? self::TIGHT_LEVEL : self::OK", "self::OK", 'unit', MEANS)
e('means-two-ways', 'refusal(): the second way, the live site with the protection as before (15.11)', RS,
  "2. Work directly on the live site with the protection as before (undo, confirmation): switch «Staging first» off for this site on the page AlphaBridge → Staging, or answer the question of «Staging first» with staging_acknowledged.",
  "Call again later.", 'unit', MEANS)
e('means-level-tight', 'level(): under TIGHT times the need is tight', RS,
  "\t\treturn $have < $need * self::TIGHT ? self::TIGHT_LEVEL : self::OK;", "\t\treturn self::OK;", 'unit', 'testTheSizesOfPhpAndTheLevels')

# ------------------------------------------------------------ the boundary
LOCK = 'testTheLockOfABoundaryRefusesOtherWritersOfACoveredObjectAndLetsTheOwnerPass'
HOLDING = "\t\tif ( self::$owner ) {\n\t\t\treturn null;\n\t\t}\n\t\t$row = AB_MCP_Sync_Rows::option( self::OPTION );"
e('guard-owner', 'holding(): the owner of the boundary passes', GU, HOLDING, "\t\t$row = AB_MCP_Sync_Rows::option( self::OPTION );", 'unit', LOCK)
e('guard-until', 'holding(): a record past its time holds nothing', GU,
  "\t\tif ( ! self::shaped( $read ) || (int) $read['until'] <= self::now() ) {", "\t\tif ( ! self::shaped( $read ) ) {", 'unit', LOCK)
e('guard-fresh-read', 'holding(): the record read afresh from its row, past the caches of the request (A1)', GU,
  "\t\t$row = AB_MCP_Sync_Rows::option( self::OPTION );", "\t\t$row = get_option( self::OPTION ) ? array( 'value' => serialize( get_option( self::OPTION ) ) ) : false;", 'unit', LOCK)
e('guard-armed-always', 'arm(): the filters hooked on every request, a record or none (A1)', GU,
  "\t\tadd_action( 'rest_api_init', array( __CLASS__, 'arm_rest' ), 1, 0 );",
  "\t\tif ( null === self::holding() ) {\n\t\t\treturn;\n\t\t}\n\t\tadd_action( 'rest_api_init', array( __CLASS__, 'arm_rest' ), 1, 0 );", 'unit', LOCK)
MARKED = 'testTheFiltersOfTheLockAreHookedOnlyOnASiteThatHasHadARun'
e('guard-mark-gate', 'arm(): the filters are hooked on a site that has had a run only (N3)', GU,
  "\t\tif ( self::$owner || ! self::guarded() ) {", "\t\tif ( self::$owner ) {", 'unit', MARKED)
e('guard-mark-derived', 'guarded(): without a mark, a run in the table marks the site as had (N3)', GU,
  "\t\t\t$on = null !== $row;", "\t\t\t$on = false;", 'unit', MARKED)
e('guard-mark-unreadable', 'guarded(): a table of the runs that cannot be read hooks the filters, fail closed (N3)', GU,
  "\t\t\tif ( '' !== (string) $wpdb->last_error ) {\n\t\t\t\treturn true;", "\t\t\tif ( '' !== (string) $wpdb->last_error ) {\n\t\t\t\treturn false;", 'unit', MARKED)
e('guard-mark-autoload', 'mark(): the mark is autoloaded, read with the options of every request (N3)', GU,
  "\t\t\tupdate_option( self::MARK, $value, true );", "\t\t\tupdate_option( self::MARK, $value, false );", 'unit', MARKED)
e('guard-begin-marks', 'begin(): a boundary marks the site (N3)', GU,
  "\t\tself::$owner = true;\n\t\tself::mark();\n", "\t\tself::$owner = true;\n", 'unit', MARKED)
e('guard-record-expiry', 'record(): a record past its time is removed', GU,
  "\t\tif ( (int) $read['until'] <= self::now() ) {", "\t\tif ( false ) {", 'unit', LOCK)
e('guard-rest-423', 'rest_pre_insert(): the status 423 of a locked object', GU,
  "\t\tif ( null !== $record && isset( $record['posts'][ (string) $id ] ) ) {\n\t\t\treturn new WP_Error( self::CODE, self::message( $record ), array( 'status' => 423 ) );", "\t\tif ( null !== $record && isset( $record['posts'][ (string) $id ] ) ) {\n\t\t\treturn new WP_Error( self::CODE, self::message( $record ), array( 'status' => 400 ) );", 'unit', LOCK)
e('guard-empty-content', 'empty_content(): the classic way of a covered post meets the core text', GU,
  "\t\treturn $id > 0 && self::covers( $id ) ? true : $maybe_empty;", "\t\treturn $maybe_empty;", 'unit', LOCK)
e('guard-meta-mid', 'meta_by_mid(): a meta id is refused by its post', GU,
  "\t\treturn is_object( $meta ) && isset( $meta->post_id ) && isset( $record['posts'][ (string) (int) $meta->post_id ] ) ? false : $check;", "\t\treturn $check;", 'unit', LOCK)
e('guard-delete-all', 'meta_delete(): a delete of a key across every post is refused while a boundary covers one (A1)', GU,
  "\t\tif ( $delete_all ) {\n\t\t\t$record = self::holding();\n\t\t\treturn null !== $record && array() !== (array) $record['posts']", "\t\tif ( false ) {\n\t\t\t$record = self::holding();\n\t\t\treturn null !== $record && array() !== (array) $record['posts']", 'unit', LOCK)
e('guard-edit-lock', 'begin(): the edit lock of wp-admin on a covered post (decision 19)', GU,
  "\t\t\tupdate_post_meta( (int) $id, '_edit_lock', self::now() . ':' . (int) get_current_user_id() );", '', 'unit', LOCK)
e('guard-option-still', 'pre_update_option(): a covered option keeps its value', GU,
  "\t\treturn null !== $record && in_array( (string) $option, (array) $record['options'], true ) ? $old_value : $value;", "\t\treturn $value;", 'unit', LOCK)
e('guard-option-excluded', 'pre_update_option(): an option of group B is answered without a read of the record', GU,
  "\t\tif ( self::$owner || AB_MCP_Sync_Exclusions::option( (string) $option ) ) {", "\t\tif ( self::$owner ) {", 'unit', LOCK)
e('guard-term', 'pre_insert_term(): a new term of a covered taxonomy is refused', GU,
  "\t\tif ( null !== $record && in_array( (string) $taxonomy, (array) $record['taxonomies'], true ) ) {", "\t\tif ( false ) {", 'unit', LOCK)
e('guard-rest-hook', 'arm_rest(): the REST API of every registered type is hooked (another user sees the message)', GU,
  "\t\t\tadd_filter( 'rest_pre_insert_' . $type, array( __CLASS__, 'rest_pre_insert' ), 1, 2 );", '', 'it', 'testTheLockOfABoundaryRefusesOtherWritersAndLetsTheOwnerPass')

# ------------------------------------------------------- the kind post
META = 'testTheRuleOfThisVersionForMetaKeys'
TARGET = 'testTheTargetOfALineAndTheConfirmedChoice'
LOCKS = 'testWhatTheEngineOfThePostDoesNotCarryToItsEndIsRefusedWithItsLock'
e('writer-as-draft-status', 'target_of(): the confirmed choice makes the status draft (decision 21)', PW,
  "\t\tif ( ! empty( $item['as_draft'] ) ) {\n\t\t\t$status = 'draft';", "\t\tif ( false ) {\n\t\t\t$status = 'draft';", 'unit', TARGET)
e('writer-as-draft-target', 'target_of(): the target carries the choice (decision 17, Sollwert)', PW,
  "\t\t\t$target['row']['post_status'] = 'draft';", '', 'unit', TARGET)
e('writer-gmt-derived', 'target_of(): the UTC date WordPress derives for a published post without one', PW,
  "\t\tif ( ( '' === $columns['post_date_gmt'] || '0000-00-00 00:00:00' === $columns['post_date_gmt'] ) && ! in_array( $status, array( 'draft', 'pending', 'auto-draft' ), true ) ) {", "\t\tif ( false ) {", 'unit', TARGET)
e('writer-parent-map', 'target_of(): the parent by its pair', PW,
  "\t\t\t$parent = $mapped;", '', 'unit', TARGET)
e('writer-terms-map', 'target_of(): the terms by their pairs', PW,
  "\t\t\t$terms[ $taxonomy ][] = (int) $mapped;", "\t\t\t$terms[ $taxonomy ][] = (int) $term['term_id'];", 'unit', TARGET)
e('writer-password', 'target_of(): a password-protected post is refused (B9)', PW,
  "\t\tif ( '' !== $row['post_password'] ) {", "\t\tif ( false ) {", 'unit', LOCKS)
e('writer-create-meta', 'target_of(): a new post with a key whose right only the object answers is locked (decision 28; branch 9)', PW,
  "\t\t\tif ( 'create' === $item['op'] && ! self::new_meta_allowed( $key, $type ) ) {", "\t\t\tif ( false ) {", 'unit', LOCKS)
e('writer-parent-unmapped', 'target_of(): a parent without a pair is refused', PW,
  "\t\t\tif ( null === $mapped ) {\n\t\t\t\t/* translators: %d: post ID on the staging site. */\n\t\t\t\treturn self::locked( 'post:reference_unmapped', sprintf( ", "\t\t\tif ( false ) {\n\t\t\t\t/* translators: %d: post ID on the staging site. */\n\t\t\t\treturn self::locked( 'post:reference_unmapped', sprintf( ", 'unit', LOCKS)
e('writer-type', 'target_of(): only posts and pages in this version', PW,
  "\t\tif ( ! in_array( $type, static::types(), true ) ) {", "\t\tif ( false ) {", 'unit', LOCKS)
e('writer-status', 'target_of(): the trash and an auto-draft are no target', PW,
  "\t\tif ( ! in_array( $status, self::STATUSES, true ) ) {", "\t\tif ( false ) {", 'unit', LOCKS)
e('writer-taxonomy', 'target_of(): a taxonomy outside the rule is locked', PW,
  "\t\t\tif ( ! in_array( $taxonomy, static::taxonomies(), true ) ) {", "\t\t\tif ( false ) {", 'unit', LOCKS)
e('writer-terms-set', 'terms_hash(): a set', PW,
  "\t\t$keys = array_values( array_unique( array_map( 'strval', $keys ) ) );\n\t\tsort( $keys, SORT_STRING );", "\t\t$keys = array_values( array_map( 'strval', $keys ) );", 'unit', 'testTheHashesOfThePartsAreStableAndTermsAreASet')
e('writer-format-slug', 'term_keys(): a format term by its slug (B6)', PW,
  "\t\t\t\t$out[] = $slugs ? (string) $term['slug'] : (int) $term['term_id'];", "\t\t\t\t$out[] = (int) $term['term_id'];", 'unit', 'testTheHashesOfThePartsAreStableAndTermsAreASet')
e('writer-format-target', 'target_term_keys(): the slug of a format as the target names it (B6)', PW,
  "\t\t\t$out[] = $slugs ? (string) $term : (int) $term;", "\t\t\t$out[] = (int) $term;", 'unit', 'testTheHashesOfThePartsAreStableAndTermsAreASet')
e('writer-page-template', 'target_of(): the template through page_template of wp_insert_post() (decisions 17, 28; B7)', PW,
  "\t\t\t$postarr['page_template'] = $meta['_wp_page_template'][0];", '', 'unit', TARGET)
e('writer-template-offered', 'precheck(): the theme of this site has to offer the template (B7)', PW,
  "\t\t\tif ( ! self::template_offered( (string) $prepared['postarr']['page_template'], $type ) ) {", "\t\t\tif ( false ) {", 'unit', 'testTheTemplateOfAPageGoesThroughTheCoreWayAndTheThemeHasToOfferIt')
e('writer-pending-parent', 'target_of(): a parent the run creates before the object is pending, not missing (B1)', PW,
  "\t\t\tif ( null === $mapped && isset( $pending['post'][ $parent ] ) ) {", "\t\t\tif ( false ) {", 'unit', LOCKS)
e('writer-pending-top', 'precheck(): a page with a pending parent is no page of the top level (B1)', PW,
  "\t\t$top = 0 === (int) $prepared['postarr']['post_parent'] && empty( $prepared['pending'] );", "\t\t$top = 0 === (int) $prepared['postarr']['post_parent'];", 'it', 'testANewParentPageAndItsNewChildPageAreWrittenInOneRun')
e('writer-restore-menu', 'restore_row(): a page back to publish at the top level while a menu adds pages is «check needed» (decisions 21, 23; A3)', PW,
  "\t\tif ( 'page' === $backup['post_type'] && 0 === (int) $backup['post_parent'] && in_array( $backup['post_status'], array( 'publish', 'future' ), true ) && $backup['post_status'] !== $current['row']['post_status'] && self::menu_adds_pages() ) {", "\t\tif ( false ) {", 'it', 'testTheWayBackDoesNotRepublishATopLevelPageWhileAMenuAddsPages')
# The second check of the kind at the moment of writing: put_back() decides on
# a hash read right before (decide()), the kind reads again as it writes.
# Between the two reads the rights at the object are asked (restore_right(),
# since GitHub Codex round 2 on free#137), whose hooks (map_meta_cap,
# user_has_cap) a site may use to change the part: the integration test
# stages that (Codex round 18 of branch 8); the unit test
# testTheKindReadsAgainAsItWritesAPartBackAndLeavesOneThatIsNotWhatTheStepRead
# calls the kind directly besides.
SECOND = 'testAHookOfTheRightsCheckThatChangesAPartAsItGoesBackIsCaughtByTheSecondReadOfTheKind'
e('writer-restore-meta-own', 'restore_meta(): back only where the bytes are what the step read back (decision 23)', PW,
  "\t\tif ( ! hash_equals( (string) $written, self::meta_hash( $now ) ) ) {", "\t\tif ( false ) {", 'it', SECOND)
e('writer-restore-row-own', 'restore_row(): back only where the row is what the step read back', PW,
  "\t\tif ( ! hash_equals( $written, $hash ) ) {", "\t\tif ( false ) {", 'it', SECOND)
e('writer-restore-future', 'restore_row(): a backed-up future whose date passed is «check needed» (decision 23)', PW,
  "\t\tif ( $saved !== $backup['post_status'] || '' !== AB_MCP_Tools_Content::status_date_refusal( $backup['post_type'], $current['row']['post_status'], $backup['post_status'], $gmt, true, (int) $now ) ) {", "\t\tif ( false ) {", 'it', 'testAScheduledStagingPostWhoseDatePassedIsRefusedAndTheWayBackAfterTheDateNeedsACheck')
e('writer-menu-automatic', 'precheck(): a page of the top level with the menu automatic (decision 21)', PW,
  "\t\tif ( 'page' === $type && $top && in_array( $status, array( 'publish', 'future' ), true ) && self::menu_adds_pages() ) {", "\t\tif ( false ) {", 'it', 'testAPageOfTheTopLevelWithTheMenuAutomaticIsLockedAndTakenOverAsDraftWithTheOverride')

# ----------------------------------------------------------- the run
SHAPE = 'testTheShapeOfARunAndWhenItsLockIsFresh'
e('run-lock-fresh', 'lock_fresh(): a row older than TIMEOUT is left behind (decision 18)', RU,
  "\t\treturn $since > 0 && ( null === $now || ( $now - $since ) < AB_MCP_Change_Lock::TIMEOUT );", "\t\treturn $since > 0;", 'unit', SHAPE)
OWN = "\t\tif ( (int) $run['user_id'] !== (int) get_current_user_id() || ! hash_equals( (string) $run['connection'], self::connection() ) ) {"
e('run-owner-connection', 'owner_refusal(): the same connection (decision 15)', RU, OWN, OWN.replace(" || ! hash_equals( (string) $run['connection'], self::connection() )", ''), 'unit', SHAPE)
e('run-owner-user', 'owner_refusal(): the same account', RU, OWN, OWN.replace("(int) $run['user_id'] !== (int) get_current_user_id() || ", ''), 'unit', SHAPE)
e('run-checked-confirmed', 'close_checked(): a person in wp-admin only', RU,
  "\t\tif ( true !== $confirmed ) {\n\t\t\treturn new WP_Error( 'ab_mcp_sync_run_unconfirmed'", "\t\tif ( false ) {\n\t\t\treturn new WP_Error( 'ab_mcp_sync_run_unconfirmed'", 'unit', SHAPE)
e('run-settle-interrupted', 'settle(): a step begun without a fresh lock makes the run interrupted (decision 18)', RU,
  "\t\t$moved = self::set_state( (int) $run['run_id'], $run['state'], 'interrupted' );", "\t\t$moved = true;", 'it', 'testARequestThatExitsInABoundaryLeavesTheRunInterruptedAndTheWayBackLeadsTheSameRun')
e('run-marks', 'create(): making a run marks the site before its first step, so its requests hook the filters of the lock (N3)', RU,
  "\t\tAB_MCP_Sync_Guard::mark();\n\t\tglobal $wpdb;\n\t\t$now = self::now();", "\t\tglobal $wpdb;\n\t\t$now = self::now();", 'it', 'testARunWritesAChangedPageAndANewPageAndTheWayBackLeavesTheNewOneAsARest')
ROOM = 'testARunLeavesRoomForItsOwnWayBack'
e('run-has-room', 'has_room(): the steps of a run with its way back within MAX_RUN_STEPS (B5, N4)', RU,
  "\t\treturn (int) $have + (int) $add <= self::MAX_RUN_STEPS;", "\t\treturn true;", 'unit', ROOM)
e('run-max-run-steps', 'MAX_RUN_STEPS: the forward plan and one step of the way back per object (N4)', RU,
  "\tconst MAX_RUN_STEPS = 2 * self::MAX_STEPS - self::FRAME;", "\tconst MAX_RUN_STEPS = self::MAX_STEPS;", 'unit', ROOM)
e('run-keep-until-stored', 'set_state(): every close stores the period its backups are kept (decision 20; A7)', RU,
  "\t\t\t$set['keep_until'] = AB_MCP_Sync_Schema::keep_until( $now, $qualified, AB_MCP_Protected_Store::backup_days() );", '', 'it', 'testTheRetentionKeepsTheLastThreeQualifiedClosesAndWhatAWayBackNeeds')
e('plan-max-objects', 'MAX_OBJECTS: the objects of a plan within MAX_STEPS beside the frame (B5, N4)', PU,
  "\tconst MAX_OBJECTS = AB_MCP_Sync_Run::MAX_STEPS - AB_MCP_Sync_Run::FRAME;", "\tconst MAX_OBJECTS = AB_MCP_Sync_Run::MAX_STEPS;", 'unit', ROOM)
e('plan-in-parts', 'too_many(): a selection past MAX_OBJECTS is refused with the way in parts (N4)', PU,
  "\t\tif ( (int) $count <= self::MAX_OBJECTS ) {", "\t\tif ( (int) $count <= self::MAX_OBJECTS + 1 ) {", 'unit', 'testASelectionPastTheObjectsOfOnePlanIsRefusedWithTheWayInParts')

# ------------------------------------------------------- the retention
KEEP = 'testTheRetentionNamesTheRunsWhoseBackupsStay'
e('schema-keep-last', 'backup_runs(): the last KEEP_LAST qualified closes (decision 20, rule 2)', SC,
  "\t\t\tif ( $n <= self::KEEP_LAST ) {", "\t\t\tif ( $n <= self::KEEP_LAST + 1 ) {", 'unit', KEEP)
e('schema-keep-until', 'backup_runs(): a closed run until the keep_until its close stored (rules 3, 5, 6; A7)', SC,
  "\t\t\tif ( 0 === $until || $until > $now ) {", "\t\t\tif ( 0 === $until ) {", 'unit', KEEP)
e('schema-v2-kept', 'backup_runs(): a row without a stored period (version 2, keep_until 0) is kept, fail closed (N1)', SC,
  "\t\t\tif ( 0 === $until || $until > $now ) {", "\t\t\tif ( $until > $now ) {", 'unit', KEEP)
e('schema-keep-until-qualified', 'keep_until(): a qualified close for kept_days() as well, never the close itself in Free (W-R (b) of alles uebernehmen: only longer, never earlier)', SC,
  "\t\treturn $now + self::kept_days( $days ) * 86400;", "\t\treturn $qualified ? $now + $days * 86400 : $now + self::kept_days( $days ) * 86400;", 'unit', KEEP)
e('schema-kept-days-floor', 'kept_days(): at least UNQUALIFIED_DAYS, also where the filter gives fewer (rule 5)', SC,
  "\t\treturn max( self::UNQUALIFIED_DAYS, (int) $days );", "\t\treturn (int) $days;", 'unit', KEEP)
e('schema-kept-days-filter', 'kept_days(): the days of the filter where more, Pro 30 (rule 3)', SC,
  "\t\treturn max( self::UNQUALIFIED_DAYS, (int) $days );", "\t\treturn self::UNQUALIFIED_DAYS;", 'unit', KEEP)
e('schema-reverts', 'backup_runs(): the runs a way back that is not closed needs (rule 4)', SC,
  "\t\t\t\t\t$keep[ $needed ] = true;", '', 'unit', KEEP)
e('schema-qualified-only', 'backup_runs(): only a qualified close counts among the last three', SC,
  "\t\t\tif ( $fwd > 0 ) {", "\t\t\tif ( true ) {", 'unit', KEEP)
ROWS = 'testTheRetentionNamesEveryRowSoARunWithoutOneIsToldFromOneWhoseBackupsGo'
e('schema-rows-named', 'backup_rows(): every row is named, false where its backups go, so the clean-up tells it from a run without a row', SC,
  "\t\t\tif ( ! array_key_exists( $id, $keep ) ) {\n\t\t\t\t$keep[ $id ] = false;\n\t\t\t}\n", '', 'unit', ROWS)
e('schema-runs-kept-only', 'backup_runs(): the runs backup_rows() names true, none it names false', SC,
  "\t\treturn null === $rows ? null : array_filter( $rows );", "\t\treturn $rows;", 'unit', ROWS)

# -------------------------------------------------------------- the plan
VERDICT = 'testWhichEntryOfAReportIsAStepLockedOrNothing'
ORDER = 'testTheOrderOfTheGraphPutsATargetBeforeWhatRefersToItAndLocksACycle'
e('plan-unclear', 'verdict(): an unclear pair is written over only after a confirmation', PU,
  "\t\t\tif ( 'unclear' === $entry['result'] && ! $chosen ) {", "\t\t\tif ( false ) {", 'unit', VERDICT)
e('plan-as-draft', 'verdict(): the choice as_draft goes with the item', PU,
  "\t\t\t\t'as_draft'    => (bool) $as_draft,", "\t\t\t\t'as_draft'    => false,", 'unit', VERDICT)
e('plan-choice-keep', 'verdict(): keep_live and leave_open write nothing', PU,
  "\t\t\tif ( 'staging_wins' !== $choice ) {\n\t\t\t\treturn null;", "\t\t\tif ( false ) {\n\t\t\t\treturn null;", 'unit', VERDICT)
e('plan-cycles', 'order(): objects that need each other are locked (mutual references)', PU,
  "\t\tforeach ( AB_MCP_Sync_Decision::cycles( $edges ) as $members ) {", "\t\tforeach ( array() as $members ) {", 'unit', ORDER)
e('plan-depends', 'order(): a target created in the run comes first', PU,
  "\t\t\t\t\t$items[ $n ]['depends_on'][] = $at[ $key ];", '', 'unit', ORDER)
e('plan-replay', 'plan(): a confirmed call meets the open run of the same plan (decision 15)', PU,
  "\t\t\tif ( 'open' === $open['state'] && hash_equals( (string) $open['plan_hash'], $plan_hash ) && null === AB_MCP_Sync_Run::owner_refusal( $open ) ) {", "\t\t\tif ( false ) {", 'it', 'testARunWritesAChangedPageAndANewPageAndTheWayBackLeavesTheNewOneAsARest')
e('plan-another-open', 'plan(): another run that is not closed refuses a new plan', PU,
  "\t\t\t} else {\n\t\t\t\treturn self::another_open( $open );\n\t\t\t}", "\t\t\t} else {\n\t\t\t\t$plan['existing_run'] = (int) $open['run_id'];\n\t\t\t}", 'it', 'testARunWritesAChangedPageAndANewPageAndTheWayBackLeavesTheNewOneAsARest')

# ------------------------------------------------------------ the engine
E2E = 'testARunWritesAChangedPageAndANewPageAndTheWayBackLeavesTheNewOneAsARest'
e('engine-line-hash', 'line_of(): the package holds what the report compared', EN,
  "\t\tif ( ! hash_equals( (string) $item['staging_hash'], (string) $line['hash'] ) ) {", "\t\tif ( false ) {", 'unit', 'testTheLineOfAnItemIsCheckedAgainstTheReport')
e('engine-line-held', 'line_of(): an object the credential check holds is not written', EN,
  "\t\tif ( isset( $lines['held'][ (string) $item['kind'] . \"\\0\" . $sha ] ) || ! isset( $line['hash'] ) ) {", "\t\tif ( ! isset( $line['hash'] ) ) {", 'unit', 'testTheLineOfAnItemIsCheckedAgainstTheReport')
e('engine-check-target', 'check_item(): a target changed since the plan aborts the run (decision 16)', EN,
  "\t\t\tif ( null === $hash || ! hash_equals( (string) $item['live_hash'], $hash ) ) {\n\t\t\t\t/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site, 3: the reference of the object of the staging site. */\n\t\t\t\treturn self::finding( $item, sprintf( ",
  "\t\t\tif ( false ) {\n\t\t\t\t/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site, 3: the reference of the object of the staging site. */\n\t\t\t\treturn self::finding( $item, sprintf( ", 'it', 'testTheCheckBeforeTheFirstWriteAbortsOnADeviationAndWritesNothing')
e('engine-write-ahead', 'boundary(): the journal written ahead of the first part (decision 17)', EN,
  "\t\t$ahead            = AB_MCP_Sync_Run::update_step( $run_id, $seq, array( 'parts' => $journal ), 'begun' );", "\t\t$ahead            = true;", 'it', 'testARequestThatExitsInABoundaryLeavesTheRunInterruptedAndTheWayBackLeadsTheSameRun')
e('engine-qualified', 'run_verify(): a qualified close only where every write step was written (decision 20)', EN,
  "\t\t$qualified         = $writes_n > 0 && $written === $writes_n;", "\t\t$qualified         = false;", 'it', E2E)
e('engine-phase-named', 'pick(): a named step of phase 7 or 8 waits for the phases before it (decision 16; B2)', EN,
  "\t\t\t$earlier = self::earlier_phase_open( $by, $step );", "\t\t\t$earlier = null;", 'unit', 'testTheStepsOfAPhaseRunOnlyAfterThePhasesBeforeIt')
e('engine-phase-next', 'pick(): next passes no step of a later phase while one of a lower phase is open (B2)', EN,
  "\t\t\tif ( $open || null !== self::earlier_phase_open( $by, $step ) ) {", "\t\t\tif ( $open ) {", 'unit', 'testTheStepsOfAPhaseRunOnlyAfterThePhasesBeforeIt')
e('engine-findings-kept', 'run_check(): the findings of a call are kept with the cursor (B3)', EN,
  "\t\t\t\t$result['findings'] = $findings;\n", '', 'it', 'testTheCheckBeforeTheFirstWriteKeepsItsFindingsAcrossCalls')
e('engine-pending', 'run_check(): an object the run creates is pending for the check of the others (B1)', EN,
  "\t\t\t\t$pending[ $space ][ (int) $one['staging_ref'] ] = true;", '', 'it', 'testANewParentPageAndItsNewChildPageAreWrittenInOneRun')
# Codex round 6 of branch 8: ownership is a mark of its own in the journal
# (own, own_after, own_target), set where a call of the step's own changed
# the part (post other than pre), never taken from the state of a part;
# decide() is the one place that says whether a part goes back.
N1 = 'testAChangeByAnotherHandBeforeARefusedMetaCallIsNotTheStepsOwnAndStays'
N2 = 'testATemplateAHookChangedWithTheRowIsNotTheStepsOwnAndTheWayBackLeavesIt'
N3 = 'testTermsAHookChangedAsTheRowWentBackAreLeftNotWrittenOver'
DEVIATED_BACK = 'testADeviatedObjectIsLeftWholeOnTheWayBackOfTheClosedRunToo'
B8 = 'testADeviatingMetaPartLeavesTheObjectWholeWithTheOldValuesInTheAnswer'
INTERRUPTED = 'testARequestThatExitsInABoundaryLeavesTheRunInterruptedAndTheWayBackLeadsTheSameRun'
MATRIX = 'testDecideOverEveryCombinationOfOwnershipStateDeviationWayAndForeignMark'
NORMAL = 'testAPostWithACategoryAndATagAndAPageWithATemplateGoOverAndBackWithEveryPartRestored'
e('engine-with-row', 'write_parts(): what the row call writes besides the row (with_row()) is read back with the row and is the step\'s own where it reads so; without it the template of an ordinary page is another hand\'s and the step deviates (N2)', EN,
  "\t\t\t\t\t$expected               = $refused ? null : ( $k === $i ? (string) $other['target'] : ( isset( $named[ $other['part'] ] ) ? (string) $named[ $other['part'] ] : null ) );",
  "\t\t\t\t\t$expected               = $refused ? null : ( $k === $i ? (string) $other['target'] : null );", 'it', NORMAL)
e('engine-own-after', 'seen_after(): the hash read back after the call that changed the part is own_after, what the way back compares with', EN,
  "\t\t\t$part['own_after']  = $post;\n", '', 'it', E2E)
e('engine-changed-owns', 'seen_after(): a call that changed nothing of the part (post as pre) marks nothing of it, neither the step\'s own nor another hand\'s (N1)', EN,
  "\t\tif ( ! self::changed( isset( $part['pre'] ) ? $part['pre'] : null, $post ) ) {\n\t\t\treturn $part;\n\t\t}",
  "\t\tif ( false ) {\n\t\t\treturn $part;\n\t\t}", 'it', NORMAL)
# The one boundary (the decision of 07.11.2026, «A mit altem Wert»): any
# deviation within the step (another hand, a refused or failed call, a read
# back other than written) ends the step; nothing of the object is put back,
# every part not as the backup is left with its value before, and decide()
# answers left for every part of a deviated object on the way back as well.
e('engine-foreign-deviates', 'write_parts(): a part another hand changed within the step (foreign) ends the step as deviated, whichever part; without it the step\'s own call writes the target over the other hand\'s change and the step is done', EN,
  "\t\t\t\tif ( ! empty( $other['foreign'] ) ) {", "\t\t\t\tif ( false ) {", 'it', 'testACategoryAnotherHandSetToTheTargetIsNotTheStepsOwnAndIsLeft')
e('engine-error-deviates', 'write_parts(): a call that answered with an error ends the step as deviated with the error in the journal, whether it changed the part or not (P1)', EN,
  "\t\t\tif ( null !== $error ) {\n\t\t\t\t// The call answered with an error", "\t\t\tif ( false ) {\n\t\t\t\t// The call answered with an error", 'it', 'testAMetaCallThatChangedThePartAndThenFailedLeavesTheObjectWithTheOldValues')
e('engine-deviated-marks-parts', 'deviated(): every part of a deviated object carries the mark, so that decide() leaves it on the way back too', EN,
  "\t\t\t$journal['parts'][ $k ]['deviated'] = true;\n", '', 'it', DEVIATED_BACK)
e('engine-deviated-left-state', 'deviated(): a part not as the backup is left', EN,
  "\t\t\t$journal['parts'][ $k ]['state']        = 'left';\n", '', 'it', B8)
e('engine-deviated-value-before', 'deviated(): a part left names its value before, from the backup (mit altem Wert)', EN,
  "\t\t\t$journal['parts'][ $k ]['value_before'] = $w::before_value( (string) $part['part'], $backup, $state, $live_id );\n", '', 'it', B8)
e('engine-deviated-nothing-left', 'deviated(): where no part differs from the backup the step is failed, not unclear (the row call refused before it wrote)', EN,
  "\t\tif ( 0 === $left && null === $files ) {", "\t\tif ( false ) {", 'it', 'testARowCallRefusedBeforeItWroteFailsTheStepAndNothingIsLeft')
e('engine-decide-deviated', 'decide(): a part of a deviated object is left, whatever it holds (boundary C)', EN,
  "\t\tif ( ! empty( $part['deviated'] ) ) {", "\t\tif ( false ) {", 'unit', MATRIX)
e('engine-decide-deviated-it', 'decide() on the way back: the row of a deviated object is left though it still holds what the step read back', EN,
  "\t\tif ( ! empty( $part['deviated'] ) ) {", "\t\tif ( false ) {", 'it', DEVIATED_BACK)
e('engine-put-back-value-before', 'put_back(): a part left on the way back names its value before', EN,
  "\t\t\tif ( 'left' === $one['state'] ) {\n\t\t\t\t$one['value_before']", "\t\t\tif ( false ) {\n\t\t\t\t$one['value_before']", 'it', 'testTheWayBackIsByteForByteAndLeavesWhatChangedSince')
e('run-cap-values', 'cap_values(): one answer carries at most ANSWER_VALUE_BYTES of values before, the newest steps first', RU,
  "\t\t\t\t\tif ( $bytes <= $budget ) {", "\t\t\t\t\tif ( true ) {", 'unit', 'testAnAnswerCarriesAtMostSoManyBytesOfValuesBeforeNewestStepsFirst')
e('writer-before-credential', 'shown_value(): a value the credential check names is a reference only, never in the clear', PW,
  "\t\tif ( 'clean' !== $check['state'] ) {", "\t\tif ( false ) {", 'unit', 'testTheValueBeforeOfAPartLeftIsShortNeverACredentialAndCapped')
e('writer-before-net', 'shown_value(): a value the net names a credential in is a reference only, never in the clear (Codex round 8)', PW,
  "\t\tif ( 'credential' === $net ) {", "\t\tif ( false ) {", 'unit', 'testTheValueBeforeOfAPartLeftIsShortNeverACredentialAndCapped')
e('run-cap-mark-counts', 'cap_values(): the mark of a value cut counts against the budget; past it the value is left out (Codex round 8)', RU,
  "\t\t\t\t\tif ( strlen( $cut ) <= $budget ) {", "\t\t\t\t\tif ( true ) {", 'unit', 'testAnAnswerCarriesAtMostSoManyBytesOfValuesBeforeNewestStepsFirst')
e('engine-revert-foreign-mark', 'revert_boundary(): a part the journal marks as another hand\'s leaves the whole object on the way back, also where the step did not mark the object (Codex round 8)', EN,
  "\t\t} elseif ( empty( $object['deviated'] ) && self::marked_foreign( $journal ) ) {", "\t\t} elseif ( false ) {", 'it', 'testAJournalThatMarksAPartForeignLeavesTheWholeObjectOnTheWayBack')
e('revert-will-foreign', 'plan(): the preview says left for an object whose journal marks a part as another hand\'s (Codex round 8)', RV,
  "|| ! array_key_exists( 'deviated', $object ) || $foreign ? 'stays'", "|| ! array_key_exists( 'deviated', $object ) ? 'stays'", 'it', 'testAJournalThatMarksAPartForeignLeavesTheWholeObjectOnTheWayBack')
e('writer-before-rules', 'checked_before(): a value before composed by an earlier build (no value_rules of this one) is never shown (Codex round 9)', PW,
  "\t\tif ( self::VALUE_RULES !== $rules ) {", "\t\tif ( false ) {", 'unit', 'testAnAnswerCarriesAtMostSoManyBytesOfValuesBeforeNewestStepsFirst')
e('run-cap-checked', 'cap_values(): every value before is checked once more as it leaves (Codex round 9)', RU,
  "\t\t\t\t\t$part['value_before']                                 = AB_MCP_Sync_Post_Writer::checked_before( $part['value_before'], isset( $part['value_rules'] ) ? (int) $part['value_rules'] : null );", "\t\t\t\t\t$part['value_before']                                 = (string) $part['value_before'];", 'unit', 'testAnAnswerCarriesAtMostSoManyBytesOfValuesBeforeNewestStepsFirst')
e('engine-unread-no-own', 'seen_after(): a state not read is no read back and no ownership (Codex round 11)', EN,
  "\t\tif ( ! is_array( $state ) ) {\n\t\t\t// Not read back", "\t\tif ( false ) {\n\t\t\t// Not read back", 'unit', 'testAPartNotReadBackAfterItsCallIsNeverTheStepsOwn')
e('engine-call-changed-besides', 'write_parts(): whatever a meta or terms call changed besides its own part deviates the object (Codex rounds 13 to 15)', EN,
  "\t\t\t\t\tif ( $other_name === $name || ! self::changed( $w::part_hash( $pre_call, $other_name ), $w::part_hash( $post_all, $other_name ) ) ) {", "\t\t\t\t\tif ( true ) {", 'it', 'testAHookThatChangesAPartStillToWriteAndBackAgainDeviatesTheObject')
e('engine-part-names-all', 'part_names(): every meta key of the states, named by the plan or not (Codex round 15)', EN,
  "\t\t\t\t$names[ 'meta:' . (string) $row['key'] ] = true;", "\t\t\t\tunset( $row );", 'it', 'testAHookThatAddsAndTakesAwayAKeyThePlanDoesNotNameDeviatesTheObject')
e('engine-pre-call-terms', 'write_parts(): the state right before the terms call is the one the call is judged against (Codex round 13)', EN,
  "\t\t\t\t$pre_call               = $pre_all;\n\t\t\t\t// Written ahead of the call (decision 18; Codex round 7, F1):", "\t\t\t\t// Written ahead of the call (decision 18; Codex round 7, F1):", 'it', 'testAHookThatChangesAWrittenPartAsALaterPartIsWrittenDeviatesTheObject')
e('engine-revert-stops-besides', 'put_back(): whatever putting a part back changed besides it, named by the plan or not, stops the way back for the object (Codex round 16)', EN,
  "\t\t\t\t\t\tif ( $other_name !== $name && self::changed( $w::part_hash( $seen, $other_name ), $w::part_hash( $again, $other_name ) ) ) {", "\t\t\t\t\t\tif ( false ) {", 'it', 'testAKeyAHookAddsAsACategoryGoesBackStopsTheWayBackOfTheObject')
e('engine-revert-stopped-left', 'put_back(): a part after the way back stopped is left, not put back (Codex round 16)', EN,
  "\t\t\t\tif ( 'put_back' === $decided['state'] ) {",
  "\t\t\t\tif ( false ) {", 'it', 'testAKeyAHookAddsAsACategoryGoesBackStopsTheWayBackOfTheObject')
e('writer-before-password', 'row_before(): post_password is a credential by its name, never shown', PW,
  "\t\t\tif ( 'post_password' === $column || AB_MCP_Sync_Credentials::names_credential( $column, AB_MCP_Redactor::extra_keys() ) ) {", "\t\t\tif ( false ) {", 'unit', 'testTheValueBeforeOfAPartLeftIsShortNeverACredentialAndCapped')
e('writer-before-long', 'row_before(): a long text by its bytes and the revision that holds it, never whole', PW,
  "\t\t\t} elseif ( in_array( $column, self::LONG_COLUMNS, true ) ) {", "\t\t\t} elseif ( false ) {", 'unit', 'testTheValueBeforeOfAPartLeftIsShortNeverACredentialAndCapped')
e('writer-before-cut', 'cut(): a value past its characters is cut with the mark', PW,
  "\t\tif ( mb_strlen( $text, 'UTF-8' ) <= (int) $max ) {", "\t\tif ( true ) {", 'unit', 'testTheValueBeforeOfAPartLeftIsShortNeverACredentialAndCapped')
e('engine-decide-own-mark', 'decide(): the step owns a part by the mark own with own_after, never by a hash it read back (after) whatever hand wrote it (N2)', EN,
  "\t\t$own  = ! empty( $part['own'] ) && isset( $part['own_after'] ) && null !== $part['own_after'];",
  "\t\t$own  = isset( $part['after'] ) && null !== $part['after'];\n\t\t$part['own_after'] = $own ? $part['after'] : null;", 'unit', MATRIX)
e('engine-decide-unchanged', 'decide(): a part as the backup is unchanged, nothing to do', EN,
  "\t\tif ( hash_equals( (string) $backup, (string) $now ) ) {", "\t\tif ( false ) {", 'unit', MATRIX)
e('engine-decide-own-back', 'decide(): a part the step owns, holding what it read back (own_after), goes back', EN,
  "\t\t\tif ( hash_equals( (string) $part['own_after'], (string) $now ) ) {", "\t\t\tif ( false ) {", 'unit', MATRIX)
e('engine-decide-changed-since', 'decide(): a part the step owns that holds other than own_after was changed since, and is left', EN,
  "\t\t\tif ( hash_equals( (string) $part['own_after'], (string) $now ) ) {", "\t\t\tif ( true ) {", 'unit', MATRIX)
e('engine-decide-own-back-it', 'decide() on the way back: a part the step owns, holding what it read back, goes back (an ordinary run)', EN,
  "\t\t\tif ( hash_equals( (string) $part['own_after'], (string) $now ) ) {", "\t\t\tif ( false ) {", 'it', E2E)
# The ownership rule (Codex round 3): a part is the step's own only where the
# step wrote it, through its own call or through a field of the row call
# (with_row()), and reads back what that call was to write.
OWN = 'testACategoryAnotherHandSetToTheTargetIsNotTheStepsOwnAndIsLeft'
DEFAULT = 'testTheDefaultCategoryOfANewPostIsWrittenWithTheRowAndTheJournalSaysSo'
e('engine-save-before-meta-call', 'write_parts(): the journal is written ahead of the meta call, so a request that ends inside it leaves the part without a read back (Codex round 7, F1)', EN,
  "\t\t\t\t$saved = $save( $journal );\n\t\t\t\tif ( true !== $saved ) {\n\t\t\t\t\t$stops = true;\n\t\t\t\t\treturn self::unsaved( $journal, $i, $saved, 'before', $live_id, $backup );\n\t\t\t\t}\n\t\t\t\t$call                   = static fn() => $w::write_part(", "\t\t\t\t$call                   = static fn() => $w::write_part(", 'it', 'testARequestThatEndsInsideAMetaCallLeavesThePartForTheWayBackOfTheSameRun')
e('with-row-template', 'with_row(): the template goes with the row through page_template, so it is the step\'s own and an ordinary page does not deviate (B7, N2)', PW,
  "\t\t\t$out['meta:_wp_page_template'] = self::meta_hash( array( (string) $prepared['postarr']['page_template'] ) );\n", '', 'it', NORMAL)
e('with-row-default-category', 'with_row(): the default category of a new post goes with the row, so it is the step\'s own and never another hand\'s', PW,
  "\t\t\t$out['terms:category'] = self::terms_hash( array( (int) get_option( 'default_category' ) ) );\n", '', 'it', DEFAULT)
e('engine-own-with-row', 'seen_after(): a part changed with the row is the step\'s own only where the row call was to write it (with_row()); every other change with the row is another hand\'s (Codex round 3)', EN,
  "\t\tif ( null !== $expected && ( ! $by_row || hash_equals( (string) $expected, (string) $post ) ) ) {", "\t\tif ( true ) {", 'it', OWN)
e('engine-own-with-row-reads', 'seen_after(): a part the row call was to write is the step\'s own only where it reads back what with_row() names; a hook\'s other change with the row is another hand\'s and the step deviates (N2)', EN,
  "\t\tif ( null !== $expected && ( ! $by_row || hash_equals( (string) $expected, (string) $post ) ) ) {", "\t\tif ( null !== $expected ) {", 'it', 'testTermsAHookChangedWithTheRowOtherThanTheCoreWouldAreAnotherHandsEvenOnAPostWithoutACategory')
e('engine-settled', 'settled(): a part still planned when the request ended the step is not_reached, never the run\'s own (Codex round 4)', EN,
  "\t\t\tif ( 'planned' === $part['state'] ) {\n\t\t\t\t$journal['parts'][ $k ]['state'] = 'not_reached';", "\t\t\tif ( false ) {\n\t\t\t\t$journal['parts'][ $k ]['state'] = 'not_reached';", 'it', 'testAPartTheStepNeverReachedIsNotTakenBackOnTheWayBack')
e('engine-sample-expected', 'sample_finding(): the title of the written object has to be in the body (decision 33; B4)', EN,
  "\t\t\tif ( '' !== $needle && false !== strpos( (string) $body, $needle ) ) {", "\t\t\tif ( true ) {", 'unit', 'testTheSampleOfAPublishedObjectNeedsTheTitleBesides200')
e('engine-sample-200', 'sample_finding(): 200 (decision 33)', EN,
  "\t\tif ( 200 !== (int) $status ) {", "\t\tif ( false ) {", 'unit', 'testTheSampleOfAPublishedObjectNeedsTheTitleBesides200')
e('engine-verify-budget', 'run_verify(): the hashes over calls where the budget runs out (B4)', EN,
  "\t\t\t\t$seen = $worked && $left() <= 0 ? null : self::written(", "\t\t\t\t$seen = self::written(", 'it', 'testTheCheckOfTheRunNeedsTheTitleBesides200AndGoesOnOverCalls')
e('revert-wrote', 'plan(): only a step with a journal and a backup wrote anything (B9)', RV,
  "\t\t$wrote = null !== $journal && ! in_array( $step['state'], array( 'planned', 'skipped' ), true ) && is_array( $journal['backup'] ) && ( 'create' !== $journal['object']['op'] || null !== $journal['object']['live_ref'] ) && ( 'remove' !== $journal['object']['op'] || 'failed' !== $step['state'] );",
  "\t\t$wrote = null !== $journal && ! in_array( $step['state'], array( 'planned', 'skipped' ), true );", 'it', 'testAStepThatFailedBeforeItsBackupIsNoRestOnTheWayBack')
e('revert-under-lock', 'begin(): a way back for a closed run is made under the lock of the store (decision 20, rule 4; A6)', RV,
  "\t\t\t$now    = AB_MCP_Protected_Store::under_lock(", "\t\t\t$now    = call_user_func(", 'it', 'testAWayBackForAClosedRunIsMadeUnderTheLockOfTheStore')
e('export-one-reading', 'export(): form and content from the one reading of the rows (A4)', DK,
  "\t\t\t$result['content'] = self::content_of( $rows );", "\t\t\t$result['content'] = self::content( $id );", 'unit', 'testThePackageOfObjectsCarriesTheContentOfTheReadingItsHashCameFrom')
e('export-term-credentials', 'export(): the names and slugs of the terms through the credential check (A5)', DK,
  "\t\t\t\t\tAB_MCP_Sync_Credentials::note( $acc, 'post', 'term:' . $term['taxonomy'] . ':' . $field, AB_MCP_Sync_Credentials::unit( '', (string) $term[ $field ] ) );", '', 'unit', 'testATermNameWithACredentialHoldsTheObjectOfThePackage')
# Since T2-P4b the new page of E2E goes into the trash: the new post of
# T2-11 stays as the rest whose pair is residual, on a site without a trash.
e('engine-rest-residual', 'revert_new(): a new object stays as a rest, its pair residual (rule 0)', EN,
  "\t\t\t\t$kept = is_array( $pair ) && 'residual' !== $pair['state'] ? AB_MCP_Sync_Pairs::set_state(",
  "\t\t\t\t$kept = false ? AB_MCP_Sync_Pairs::set_state(", 'ssp', 'testWithoutATrashAtTheStepThePostStaysPublishedAsARest')
e('engine-pair-restore', 'pair_back(): the pair goes back to its snapshot before the step (decision 10)', EN,
  "\t\t$restored = self::pair_again( $pair_id, (string) $forward['pair_before'], 'revert' === $pair['base_origin'], array( 'run_id' => (int) $forward['run_id'], 'seq' => (int) $forward['seq'] ) );", "\t\t$restored = true;", 'it', E2E)
# The pre-check of Z8b branch 5, V12 (it meets the ordinary case: a takeover,
# its pair discarded, the way back): the pair is read and its snapshot checked
# before it is hashed; a pair that is gone is a state, one that cannot be read
# is not known.
GONE = 'testTheWayBackOfAStepWhosePairWasDiscardedSincePutsTheObjectBackAndSaysThatNoBasesWentBack'
GONE_PART = 'testTheWayBackOfAStepWhosePairWasDiscardedSinceLeavesAChangedPartAndNamesNoPairAsUnclear'
UNREAD = 'testTheWayBackOfAStepWhosePairCannotBeReadPutsThePartsBackWritesNothingOfThePairAndIsNotDone'
e('v12-pair-gone', 'pair_back(): a pair discarded since the run is a state, no error: the parts decide the step (V12)', EN,
  "\t\tif ( null === $pair ) {\n\t\t\treturn array(\n\t\t\t\t$all_back,", "\t\tif ( false ) {\n\t\t\treturn array(\n\t\t\t\t$all_back,", 'it', GONE)
e('v12-pair-gone-said', 'revert_boundary(): the answer of a pair that is gone says that no bases went back, never that the pair has them (V12)', EN,
  "\t\t\t'message'  => ( $said ?? ( $all_back", "\t\t\t'message'  => ( null ?? ( $all_back", 'it', GONE)
e('v12-pair-gone-part', 'pair_back(): where a part is left, the answer of a pair that is gone says so and names no pair as unclear (V12)', EN,
  "\t\t\t\t$all_back\n\t\t\t\t\t/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site. */\n\t\t\t\t\t? sprintf( __( 'The %1$s %2$s went back to its state before the run: every part the run wrote was still its own and was put back, and every part reads as the backup after that. Its pair was discarded",
  "\t\t\t\ttrue\n\t\t\t\t\t/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site. */\n\t\t\t\t\t? sprintf( __( 'The %1$s %2$s went back to its state before the run: every part the run wrote was still its own and was put back, and every part reads as the backup after that. Its pair was discarded", 'it', GONE_PART)
e('v12-pair-read-before-hash', 'pair_back(): the snapshot of the pair is checked before it is hashed: an error is never hashed (V12)', EN,
  "\t\tif ( ! is_string( $snapshot ) ) {", "\t\tif ( false ) {", 'it', UNREAD)
e('v12-pair-unread-not-done', 'pair_back(): a pair that cannot be read leaves the step not done, whatever went back (V12)', EN,
  "\t\t\treturn array(\n\t\t\t\tfalse,\n\t\t\t\t'',\n\t\t\t\t/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site, 3:",
  "\t\t\treturn array(\n\t\t\t\t$all_back,\n\t\t\t\t'',\n\t\t\t\t/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site, 3:", 'it', UNREAD)
e('engine-reverting-only', 'pick(): a run on its way back runs its steps of the way back only', EN,
  "\t\t$reverting = 'reverting' === $run['state'] || 'revert' === $run['type'];", "\t\t$reverting = false;", 'it', 'testARequestThatExitsInABoundaryLeavesTheRunInterruptedAndTheWayBackLeadsTheSameRun')
e('revert-same-run', 'plan(): the way back of a run that is not closed leads the same run (decision 15)', RV,
  "\t\t$same = in_array( $run['state'], array( 'open', 'interrupted' ), true );", "\t\t$same = false;", 'it', 'testARequestThatExitsInABoundaryLeavesTheRunInterruptedAndTheWayBackLeadsTheSameRun')

# ------------------------------- GitHub Codex round 1 on free#137 (two P1, four P2)
# The state of a part from the read back, never from what a call answered;
# the parts put back at one place, the row first, every part read again
# after; a target changed since the report; the right to remove a key only
# this site has; a step back once, also across runs of the way back; the
# key slashed as the values.
PARTIAL = 'testAMetaCallThatChangedThePartAndThenFailedLeavesTheObjectWithTheOldValues'
ORDER_T = 'testTheWayBackPutsTheRowBackBeforeTheTermsSoAPostWithoutACategoryStaysWithout'
e('engine-put-back-order', 'put_back(): the row goes back first, then the meta, then the terms, which undo the side effects of wp_update_post() on them (the default category; P2)', EN,
  "\t\treturn null !== $w && defined( $w . '::PART_ORDER' ) ? $w::PART_ORDER : array( 'row', 'meta:', 'terms:' );", "\t\treturn null !== $w && defined( $w . '::PART_ORDER' ) ? $w::PART_ORDER : array( 'terms:', 'meta:', 'row' );", 'it', ORDER_T)
e('engine-put-back-check', 'put_back(): every part counted as back is read again against the backup; one that reads otherwise is unclear, and so is the object', EN,
  "\t\t\t\tif ( null === $now || ! hash_equals( (string) $w::part_hash( $backup, $name ), $now ) ) {", "\t\t\t\tif ( false ) {", 'it', 'testAPartAHookChangedAfterItWasPutBackIsUnclearNotRestored')
F2 = 'testTheDefaultCategoryOfTheRowGoingBackDoesNotTakeBackTermsAnotherHandChanged'
# The mark of another hand on a part that putting another part back changed
# (Codex round 12; F2) decided nothing the halt of the way back (Codex round
# 16, engine-revert-stops-besides, engine-revert-stopped-left) does not
# decide: the CI of GitHub Codex round 2 on free#137 showed its mutation
# survived, and the block is gone with its three entries (engine-put-back-
# row-effects, engine-put-back-any-effects, engine-put-back-row-foreign); F2
# holds the halt and its wording.
e('plan-report-live', 'plan(): a target that changed since the report is not written over, whatever the report said of it; the hash the plan binds is the one the report compared (P1)', PU,
  "\t\tif ( null !== $compared && ! hash_equals( $compared, $hash ) ) {", "\t\tif ( false ) {", 'it', 'testATargetThatChangedSinceTheReportIsNotPlannedWhateverTheReportSaid')
e('writer-delete-right', 'meta_ops(): a key only this site has, which the step removes, needs the right to remove it (delete_post_meta; decision 28; P2)', PW,
  "\t\tif ( array() !== $from ) {\n\t\t\t$ops[] = 'delete';", "\t\tif ( false ) {\n\t\t\t$ops[] = 'delete';", 'unit', 'testRemovingAMetaKeyOnlyThisSiteHasNeedsTheRightToDeleteIt')
e('revert-once-across-runs', 'plan(): a step goes back at most once, also across the runs of the way back made for the closed run (P2)', RV,
  "\t\tforeach ( $others as $other ) {\n\t\t\t$ways[] = array( $other, AB_MCP_Sync_Run::steps( (int) $other['run_id'] ) );",
  "\t\tforeach ( array() as $other ) {\n\t\t\t$ways[] = array( $other, AB_MCP_Sync_Run::steps( (int) $other['run_id'] ) );", 'it', 'testAStepGoesBackOnceAlsoAcrossRunsOfTheWayBack')
SLASH = 'testAMetaKeyWithABackslashIsStoredAndRemovedUnderItsOwnName'
e('writer-slash-key-update', 'write_meta(): the key slashed for update_metadata(), which unslashes it (P2)', PW,
  "\t\t\t$done = update_metadata( $type, $id, wp_slash( (string) $key ), wp_slash( $values[0] ) );", "\t\t\t$done = update_metadata( $type, $id, $key, wp_slash( $values[0] ) );", 'unit', SLASH)
e('writer-slash-key-delete', 'write_meta(): the key slashed for delete_metadata(), which unslashes it', PW,
  "\t\tif ( in_array( 'delete', $ops, true ) && false === delete_metadata( $type, $id, wp_slash( (string) $key ) ) ) {", "\t\tif ( in_array( 'delete', $ops, true ) && false === delete_metadata( $type, $id, $key ) ) {", 'unit', SLASH)
e('writer-slash-key-add', 'write_meta(): the key slashed for add_metadata(), which unslashes it', PW,
  "\t\t\tif ( false === add_metadata( $type, $id, wp_slash( (string) $key ), wp_slash( $value ) ) ) {", "\t\t\tif ( false === add_metadata( $type, $id, $key, wp_slash( $value ) ) ) {", 'unit', SLASH)

# ------------------------------- GitHub Codex round 2 on free#137 (one P1, three P2)
# The way back begins with all of its steps or not at all (one transaction,
# also for a run made); the rights at the object asked again on the way back;
# the right to set the terms of every taxonomy the step touches, by id, by
# slug and for one only this site has; the backup gives bytes that are no
# UTF-8 back as bytes.
ATOMIC = 'testTheWayBackOfARunThatIsNotClosedBeginsWithAllOfItsStepsOrNotAtAll'
TX = 'testAWriteOfTheRunAndItsStepsIsOneTransactionAndRefusedWithTheWayWithoutInnoDb'
e('revert-begin-transaction', 'begin(): the state, the forward steps and every step of the way back in one transaction, or nothing (P1)', RV,
  "\t\t$began  = AB_MCP_Sync_Run::transaction(", "\t\t$began  = call_user_func(", 'it', ATOMIC)
e('run-create-transaction', 'create(): the run and every one of its steps in one transaction, or nothing (P1)', RU,
  "\t\t$run_id = self::transaction(", "\t\t$run_id = call_user_func(", 'it', ATOMIC)
e('run-transaction-engine', 'transaction(): a table whose engine keeps no transactions refuses with the way, before anything is written', RU,
  "\t\t\tif ( ! isset( $by[ $table ] ) || 0 !== strcasecmp( $by[ $table ], 'InnoDB' ) ) {", "\t\t\tif ( false ) {", 'unit', TX)
e('run-transaction-rollback', 'transaction(): a WP_Error rolls back', RU,
  "\t\tif ( is_wp_error( $result ) ) {\n\t\t\t$wpdb->query( 'ROLLBACK' );\n\t\t\tself::$open = false;\n\t\t\treturn $result;\n\t\t}", "\t\tif ( is_wp_error( $result ) ) {\n\t\t\t$wpdb->query( 'COMMIT' );\n\t\t\tself::$open = false;\n\t\t\treturn $result;\n\t\t}", 'unit', TX)
RIGHTS_BACK = 'testTheWayBackAsksTheRightsAtTheObjectAndLeavesAPartTheAccountMayNotWrite'
RIGHTS_UNIT = 'testTheWayBackAsksTheRightsAtTheObjectAsTheForwardWriteDoesBeforeAPartGoesBack'
e('engine-put-back-rights', 'put_back(): a part the account may not write as the forward write asks is left with its value before (decision 28; P2)', EN,
  "\t\t\t\t$may = $w::restore_right( $name, $live_id, $backup, is_array( $seen ) ? $seen : array() );\n\t\t\t\tif ( true !== $may ) {", "\t\t\t\t$may = $w::restore_right( $name, $live_id, $backup, is_array( $seen ) ? $seen : array() );\n\t\t\t\tif ( false ) {", 'it', RIGHTS_BACK)
e('writer-restore-right-edit', 'restore_right(): every part asks edit_post first, the terms too (Codex round 18)', PW,
  "\t\tif ( ! current_user_can( 'edit_post', $id ) ) {", "\t\tif ( false ) {", 'it', 'testWithoutEditPostNothingOfThePostGoesBackNotEvenItsTerms')
e('writer-restore-right-publish', 'restore_right(): a row put back to publish, future or private asks publish_posts', PW,
  "\t\t\tif ( in_array( $status, array( 'publish', 'future', 'private' ), true ) && ( ! isset( $now['row']['post_status'] ) || (string) $now['row']['post_status'] !== $status ) && ! current_user_can( (string) $pto->cap->publish_posts ) ) {", "\t\t\tif ( false ) {", 'unit', RIGHTS_UNIT)
e('writer-restore-right-others', 'restore_right(): a row of another author asks edit_others_posts', PW,
  "\t\t\tif ( isset( $backup['row']['post_author'] ) && (int) $backup['row']['post_author'] !== (int) get_current_user_id() && ! current_user_can( (string) $pto->cap->edit_others_posts ) ) {", "\t\t\tif ( false ) {", 'unit', RIGHTS_UNIT)
e('writer-restore-right-meta-edit', 'restore_right(): rows of a key written over ask edit_post_meta', PW,
  "\t\t\tif ( $was > 0 && $has > 0 && ! current_user_can( 'edit_post_meta', $id, $key ) ) {", "\t\t\tif ( false ) {", 'unit', RIGHTS_UNIT)
e('writer-restore-right-meta-add', 'restore_right(): rows of a key put back that the post lacks ask add_post_meta', PW,
  "\t\t\tif ( $was > $has && ! current_user_can( 'add_post_meta', $id, $key ) ) {", "\t\t\tif ( false ) {", 'unit', RIGHTS_UNIT)
e('writer-restore-right-meta-delete', 'restore_right(): rows of a key removed ask delete_post_meta', PW,
  "\t\t\tif ( $has > $was && ! current_user_can( 'delete_post_meta', $id, $key ) ) {", "\t\t\tif ( false ) {", 'unit', RIGHTS_UNIT)
e('writer-restore-right-terms', 'restore_right(): the terms of a taxonomy ask term_right() for the backed-up keys', PW,
  "\t\treturn self::term_right( $taxonomy, self::term_keys( $backup, $taxonomy ) );", "\t\treturn true;", 'unit', RIGHTS_UNIT)
TERMS_RIGHTS = 'testTheRightToSetTheTermsIsAskedForEveryTaxonomyTheStepTouchesByIdBySlugAndForOneOnlyThisSiteHas'
e('writer-precheck-live-taxonomies', 'precheck(): a taxonomy only the post of this site carries, which the step clears, is asked as well (P2)', PW,
  "\t\tforeach ( is_array( $current ) ? $current['terms'] : array() as $term ) {\n\t\t\t$taxonomies[] = (string) $term['taxonomy'];\n\t\t}", "\t\tforeach ( array() as $term ) {\n\t\t\t$taxonomies[] = (string) $term['taxonomy'];\n\t\t}", 'unit', TERMS_RIGHTS)
e('writer-precheck-term-right', 'precheck(): what term_right() refuses refuses the step', PW,
  "\t\t\t$may = self::term_right( $taxonomy, isset( $prepared['terms'][ $taxonomy ] ) ? $prepared['terms'][ $taxonomy ] : array() );\n\t\t\tif ( true !== $may ) {", "\t\t\t$may = self::term_right( $taxonomy, isset( $prepared['terms'][ $taxonomy ] ) ? $prepared['terms'][ $taxonomy ] : array() );\n\t\t\tif ( false ) {", 'unit', TERMS_RIGHTS)
e('writer-term-right-taxonomy', 'term_right(): the right of the taxonomy to assign its terms, for the set', PW,
  "\t\tif ( ! current_user_can( (string) $object->cap->assign_terms ) ) {", "\t\tif ( false ) {", 'unit', TERMS_RIGHTS)
e('writer-term-right-slug', 'term_right(): a slug is the term it names on this site, asked by its id (post_format; P2)', PW,
  "\t\t\t\t$found = get_term_by( 'slug', (string) $key, $taxonomy );\n\t\t\t\tif ( ! is_object( $found ) || ! isset( $found->term_id ) ) {", "\t\t\t\t$found = false;\n\t\t\t\tif ( ! is_object( $found ) || ! isset( $found->term_id ) ) {", 'unit', TERMS_RIGHTS)
e('writer-term-right-make', 'term_right(): a slug this site has no term of asks the right of the taxonomy to make one (B6)', PW,
  "\t\t\t\t\tif ( ! current_user_can( (string) $object->cap->edit_terms ) ) {", "\t\t\t\t\tif ( false ) {", 'unit', TERMS_RIGHTS)
e('writer-term-right-assign', 'term_right(): every term asks assign_term through map_meta_cap', PW,
  "\t\t\tif ( ! current_user_can( 'assign_term', $id ) ) {", "\t\t\tif ( false ) {", 'unit', TERMS_RIGHTS)
BYTES_IT = 'testABackupGivesBytesThatAreNoUtf8BackAsBytesNotAsTheMarkerOfTheCanon'
BYTES_UNIT = 'testABackupReadsBackBytesThatAreNoUtf8AsBytesNotAsTheMarker'
e('backup-decode', 'get(): the backup reads back through the inverse of the one spelling, bytes as bytes (P2)', BK,
  "\t\t$data = AB_MCP_Sync_Canon::decode( $text, 64 );", "\t\t$data = json_decode( $text, true, 64 );", 'it', BYTES_IT)
e('canon-decode-bytes', 'decode(): {"~b"} is its bytes again', CN,
  "\t\tif ( array( '~b' ) === $keys ) {", "\t\tif ( false ) {", 'canon', BYTES_UNIT)
e('canon-decode-roundtrip', 'decode(): a byte marker that does not read back (not its base64, UTF-8 after all) is no form of encode()', CN,
  "\t\t\tif ( ! is_string( $bytes ) || base64_encode( $bytes ) !== $value['~b'] || 1 === preg_match( '//u', $bytes ) ) {", "\t\t\tif ( ! is_string( $bytes ) ) {", 'canon', BYTES_UNIT)
e('canon-decode-float-set', 'decode(): a float or set marker, which no such form carries, is refused', CN,
  "\t\tif ( array( '~f' ) === $keys || array( '~set' ) === $keys ) {", "\t\tif ( false ) {", 'canon', BYTES_UNIT)
e('canon-decode-key', 'decode(): a key marker, which no such form carries, is refused', CN,
  "\t\t\tif ( ( is_string( $key ) && 0 === strpos( $key, '~k:' ) ) || self::stopped( $deadline ) ) {", "\t\t\tif ( self::stopped( $deadline ) ) {", 'canon', BYTES_UNIT)
e('canon-decode-bare-float', 'decode(): a bare float is not the text of encode()', CN,
  "\t\t\tif ( is_float( $value ) ) {\n\t\t\t\t// encode() writes a float as {\"~f\"}; a bare float is not its text.", "\t\t\tif ( false ) {\n\t\t\t\t// encode() writes a float as {\"~f\"}; a bare float is not its text.", 'canon', BYTES_UNIT)

# ------------------------------- GitHub Codex round 3 on free#137 (one P1, two P2)
# The way back of the same run begins under the lock of the boundary, after
# the run is read again under it; the time of a call raised and the work
# derived from the limit, a write not run under one that does not carry it;
# the retention breaks a tie of the close by the younger run.
RACE = 'testTheWayBackOfARunDoesNotBeginBesideAStepBeingWrittenNorOnAPlanTheRunHasLeftBehind'
# Since the decision of 07.11.2026 evening (Variante A) the lock of begin()
# is the lock of the whole call (AB_MCP_Sync_Run::under_lock(), entry
# revert-begin-lock below, the same id, now on that call), and the refusal
# of a step begun in an open run under the lock is gone: settle() under the
# lock of the call takes such a step as one a request that ended left (entry
# revert-begin-settle).
e('revert-begin-lock', 'begin(): the whole call under the lock of the write boundary; a step being written holds it, the way back does not begin beside it (P1; Variante A)', RV,
  "\t\treturn AB_MCP_Sync_Run::under_lock(\n\t\t\tstatic function () use ( $plan, $a ) {\n\t\t\t\treturn self::begin_locked( $plan, $a );", "\t\treturn call_user_func(\n\t\t\tstatic function () use ( $plan, $a ) {\n\t\t\t\treturn self::begin_locked( $plan, $a );", 'it', RACE)
e('revert-begin-settle', 'begin_locked(): the run settled under the lock of the call; a step a request that ended left begun makes it interrupted, the plan confirmed for the open run is refused (Variante A)', RV,
  "\t\t$fresh = AB_MCP_Sync_Run::settle( $fresh );\n\t\tif ( is_wp_error( $fresh ) ) {\n\t\t\treturn $fresh;\n\t\t}\n\t\tif ( (string) $fresh['state'] !== (string) $run['state'] ) {\n\t\t\t/* translators: 1: run number, 2: its state when the way back was planned, 3: its state now, as the tools name them. */", "\t\tif ( (string) $fresh['state'] !== (string) $run['state'] ) {\n\t\t\t/* translators: 1: run number, 2: its state when the way back was planned, 3: its state now, as the tools name them. */", 'it', RACE)
e('revert-begin-restate', 'begin_same_run(): the plan confirmed against the run as it is under the lock; a step that wrote in between refuses it (P1)', RV,
  "\t\tif ( ! hash_equals( (string) $plan['state'], (string) $again['state'] ) ) {", "\t\tif ( false ) {", 'it', RACE)
TIME_UNIT = 'testTheTimeOfACallIsRaisedWhereItTakesAndTheWorkIsDerivedFromTheLimitItHas'
TIME_IT = 'testAWriteStepIsNotRunUnderATimeLimitThatDoesNotCarryItWhileTheCheckGoesOnWithASmallerWork'
e('means-time-raise', 'raise(): a limit under WANTED_TIME is asked to go up where set_time_limit() takes (P2)', RS,
  "\t\tif ( $before > 0 && $before < self::WANTED_TIME && function_exists( 'set_time_limit' ) ) {", "\t\tif ( false ) {", 'unit', TIME_UNIT)
e('means-time-budget-half', 'budget(): half the limit as the work of a call', RS,
  "\t\treturn max( 1, min( self::WORK_MAX, intdiv( $limit, 2 ) ) );", "\t\treturn max( 1, min( self::WORK_MAX, $limit ) );", 'unit', TIME_UNIT)
e('means-time-budget-max', 'budget(): never more than WORK_MAX', RS,
  "\t\treturn max( 1, min( self::WORK_MAX, intdiv( $limit, 2 ) ) );", "\t\treturn max( 1, intdiv( $limit, 2 ) );", 'unit', TIME_UNIT)
e('means-time-writes', 'carries_write(): a limit under MIN_TIME carries no write step', RS,
  "\t\treturn (int) $limit <= 0 || (int) $limit >= self::MIN_TIME;", "\t\treturn true;", 'unit', TIME_UNIT)
e('engine-time-writes', 'next(): a write step and a step of the way back are not run under a limit that does not carry them, with the way (P2)', EN,
  "\t\tif ( in_array( $picked['op'], array( 'write', 'revert' ), true ) && ! $time['writes'] ) {", "\t\tif ( false ) {", 'it', TIME_IT)
e('engine-time-work', 'next(): the work of the call is derived from the limit it has, not the whole WORK_MAX', EN,
  "\t\tself::$work = (int) $time['budget'];", "\t\tself::$work = AB_MCP_Sync_Resources::WORK_MAX;", 'it', TIME_IT)
e('schema-keep-tie', 'backup_rows(): on a tie of the close the younger run comes first (P2)', SC,
  "\t\t\t\treturn 0 !== $by_time ? $by_time : $b <=> $a;", "\t\t\t\treturn 0 !== $by_time ? $by_time : $a <=> $b;", 'unit', 'testTheRetentionBreaksATieOfTheSameCloseByTheYoungerRun')

# ------------------------------- GitHub Codex round 4 on free#137 (one P1, two P2)
# The abort under the lock of the boundary and the run read again under it
# before a step is begun; an interrupted run of the way back led on with
# the token (way (b) of decision 18) or closed as checked (way (a)); the
# error log counted from its mark in chunks, with a cap and a rotation said.
ABORT = 'testAnAbortTakesTheLockAndADelayedWriteStepFindsTheRunClosedAndWritesNothing'
LED = 'testAnInterruptedRunOfTheWayBackIsLedOnWithTheTokenOrClosedAsCheckedAndFreesTheSite'
LOG = 'testTheErrorLogIsCountedFromItsMarkInChunksWithACapAndARotationIsSaidSo'
# Since the decision of 07.11.2026 evening (Variante A): the lock of abort()
# is the lock of the whole call (engine-abort-lock, the same id, on
# AB_MCP_Sync_Run::under_lock(); held by a direct call of the engine in
# BUSY); still() of the two boundaries is gone, its one place is fresh() at
# the start of the call (engine-fresh-state below); revert-continue and
# push-interrupted-revert-way went with the one way (b) for every
# interrupted run (revert-interrupted-one-way, run-interrupted-revert-way).
BUSY = 'testACallThatChangesARunIsRefusedAsBusyWithoutAnyChangeWhileAnotherRequestHoldsTheLock'
e('engine-abort-lock', 'abort(): the whole call under the lock of the boundary; a step being written holds it (P2; Variante A)', EN,
  "\t\treturn AB_MCP_Sync_Run::under_lock(\n\t\t\tstatic function () use ( $run ) {\n\t\t\t\t$fresh = AB_MCP_Sync_Run::get( (int) $run['run_id'] );", "\t\treturn call_user_func(\n\t\t\tstatic function () use ( $run ) {\n\t\t\t\t$fresh = AB_MCP_Sync_Run::get( (int) $run['run_id'] );", 'it', BUSY)
e('engine-abort-fresh', 'abort(): the run read again under the lock; moved since, nothing is changed', EN,
  "\t\t\t\tif ( 'open' !== $fresh['state'] ) {", "\t\t\t\tif ( false ) {", 'it', ABORT)
e('revert-continue-planned-stay', 'begin_same_run(): a step of the way back still planned stays and goes back in its turn; a forward step is skipped', RV,
  "\t\t\t\t\t} elseif ( 'planned' === $step['state'] && 'revert' !== $step['op'] ) {", "\t\t\t\t\t} elseif ( 'planned' === $step['state'] ) {", 'it', LED)
e('revert-continue-pair', 'begin_same_run(): the pair of a step of the way back left begun is unclear', RV,
  "\t\t\t\t\t\t$pair_id = 'revert' === $step['op'] && ! is_wp_error( $settled ) ? AB_MCP_Sync_Run::pair_of_revert_step( $run, $step ) : null;", "\t\t\t\t\t\t$pair_id = null;", 'it', LED)
e('run-close-checked-revert-pair', 'close_checked(): the pair of a step of the way back left begun is the pair of the step it took back', RU,
  "\t\t\t$pair = 'begun' !== $step['state'] || null !== $step['pair_id'] ? $step['pair_id'] : self::pair_of_revert_step( $run, $step );", "\t\t\t$pair = 'begun' !== $step['state'] || null !== $step['pair_id'] ? $step['pair_id'] : null;", 'it', LED)
LOG_IT = 'testTheErrorLogIsCountedFromTheMarkOfTheCheckAndALogRotatedSinceIsAFinding'
e('engine-log-mark-empty', 'error_log_mark(): no log yet is marked at 0, so a log made since is new whole', EN,
  "\t\tif ( null === $path ) {\n\t\t\treturn array( 'bytes' => 0 );", "\t\tif ( null === $path ) {\n\t\t\treturn null;", 'it', LOG_IT)
e('engine-verify-log-new', 'run_verify(): lines the log gained since the check are a finding', EN,
  "\t\t\t\t} elseif ( $since['lines'] > 0 ) {", "\t\t\t\t} elseif ( false ) {", 'it', LOG_IT)
e('engine-verify-log-rotated', 'run_verify(): a log smaller than at the check is a finding, said so, never «no new line»', EN,
  "\t\t\t\t} elseif ( $since['rotated'] ) {", "\t\t\t\t} elseif ( false ) {", 'it', LOG_IT)
e('engine-log-count', 'error_log_lines_since(): the line ends of every chunk counted', EN,
  "\t\t\t\t$lines += substr_count( $chunk, \"\\n\" );", "\t\t\t\t$lines += 1;", 'unit', LOG)
e('engine-log-rotated', 'error_log_lines_since(): a log smaller than its mark was rotated or emptied; counted from its start and said so', EN,
  "\t\tif ( (int) $size < $from ) {", "\t\tif ( false ) {", 'unit', LOG)
e('engine-log-read-failed', 'error_log_lines_since(): a read that fails is no end of the file; counted up to there and said so (Codex round 22)', EN,
  "\t\t\t\tif ( false === $chunk ) {\n\t\t\t\t\t// A read that failed is no end of the file: counted up to\n\t\t\t\t\t// here only, said so (fail closed).\n\t\t\t\t\t$failed = true;\n\t\t\t\t\tbreak;\n\t\t\t\t}", "\t\t\t\tif ( false === $chunk ) {\n\t\t\t\t\tbreak;\n\t\t\t\t}", 'unit', LOG)
e('engine-log-capped', 'error_log_lines_since(): read up to the cap with more behind it is said so, never «no new line»', EN,
  "\t\t\t$capped = $read >= (int) $max && $from + $read < (int) $size;", "\t\t\t$capped = false;", 'unit', LOG)

# ------------------------------- GitHub Codex round 5 on free#137 (two P2)
# A relationship with a term_order other than 0 locks the post before the
# first write, and the order is part of the hash of the terms; the caches of
# phase 7 in parts within the work of each call, each object once.
ORDER_UNIT = 'testARelationshipWithATermOrderLocksThePostAndIsPartOfTheHashOfItsTerms'
ORDER_IT = 'testAPostWhoseTermHasAnOrderIsLockedBeforeTheFirstWriteAndOneWithoutGoesOverAndBack'
CACHES = 'testTheCachesOfPhaseSevenAreEmptiedInPartsWithinTheWorkOfEachCallEachObjectOnce'
e('writer-term-order-lock', 'precheck(): a relationship of the post here with a term_order other than 0 is locked before anything is written (P2)', PW,
  "\t\t\tif ( 0 !== (int) $term['term_order'] ) {", "\t\t\tif ( false ) {", 'it', ORDER_IT)
e('writer-term-entries-order', 'term_entries(): an order other than 0 is part of the entry, so the hash differs from the keys alone', PW,
  "\t\t\t$out[] = 0 !== $order ? $key . '#' . $order : $key;", "\t\t\t$out[] = $key;", 'unit', ORDER_UNIT)
e('writer-restore-terms-entries', 'restore_terms(): read back as the backup by the entries, the order included; otherwise unclear', PW,
  "\t\tif ( ! is_array( $after ) || self::terms_hash( self::term_entries( $after, $taxonomy ) ) !== $before ) {", "\t\tif ( ! is_array( $after ) ) {", 'unit', ORDER_UNIT)
e('engine-post-budget', 'run_post(): the caches in parts within the work of the call, the cursor kept (P2)', EN,
  "\t\t\tif ( $i > (int) $result['cursor'] && self::now() - $started > self::$work ) {", "\t\t\tif ( false ) {", 'it', CACHES)
e('engine-post-cursor', 'run_post(): the next call goes on at the cursor, each object emptied once', EN,
  "\t\t$count  = count( $ids );\n\t\tfor ( $i = (int) $result['cursor']; $i < $count; $i++ ) {", "\t\t$count  = count( $ids );\n\t\tfor ( $i = 0; $i < $count; $i++ ) {", 'it', CACHES)
# GM-9-1 (the steering 13.12. 21:50): the page caches of the whole site
# emptied once at the end of phase 7 and of a way back, only where a step
# changed files of the uploads.
e('engine-post-files-purge', 'run_post(): the page caches of the whole site emptied once at the end of phase 7 where a step replaced files, said with browsers and the CDN (GM-9-1)', EN,
  "\t\t$result['message'] .= self::files_purged( self::replaced_in( $steps ), self::trash_in( $steps ) );", '', 'mrep', 'testARunThatReplacesFilesEmptiesThePageCachesOfTheSiteOnceAndNamesBrowsersAndTheCdn')
e('engine-replaced-in-files', 'replaced_in(): only a step whose journal names files replaced or replacing empties the whole site (GM-9-1)', EN,
  "\t\t\tif ( null !== $w && method_exists( $w, 'replaced' ) && array() !== $w::replaced( $journal ) ) {", "\t\t\tif ( null !== $w ) {", 'mrep', 'testARunThatReplacesNoFileLeavesThePageCachesOfTheSite')
e('engine-close-revert-files-purge', 'close_revert(): the page caches of the whole site emptied once at the end of a way back that put files back (GM-9-1)', EN,
  "\t\tself::files_purged( self::back_in( $steps ), self::trash_in( $steps ) );", '', 'mrep', 'testAWayBackThatPutsFilesBackEmptiesThePageCachesOnceAtItsEnd')

# ------------------------------- GitHub Codex round 6 on free#137 (two P2; the two P1 wait for the steering)
# Two meta keys the database compares alike lock the post before the first
# write; the reservation counts the backups of the objects of this site, and
# the writer holds the run to its booking before each backup.
SPELL_UNIT = 'testTwoMetaKeysTheDatabaseComparesAlikeLockThePostBeforeTheFirstWrite'
SPELL_IT = 'testTwoMetaKeysTheDatabaseComparesAlikeLockThePageBeforeTheFirstWriteAndAnOrdinaryPageRuns'
BOOKING = 'testTheReservationCountsTheBackupsOfTheObjectsOfThisSiteAndTheWriterHoldsTheRunToIt'
e('writer-meta-spelling-lock', 'precheck(): a key the database holds under another spelling as well locks the post before anything is written (P2)', PW,
  "\t\t\t\tif ( $row['key'] !== (string) $key ) {", "\t\t\t\tif ( false ) {", 'it', SPELL_IT)
e('writer-meta-spelling-live-keys', 'differing(): the keys only this site has, which the step removes, are written keys (and asked for other spellings as well)', PW,
  "\t\tforeach ( $current['meta'] as $row ) {\n\t\t\t$keys[] = (string) $row['key'];\n\t\t}\n\t\t$out   = array();", "\t\tforeach ( array() as $row ) {\n\t\t\t$keys[] = (string) $row['key'];\n\t\t}\n\t\t$out   = array();", 'unit', SPELL_UNIT)
e('push-plan-backup-bytes', 'plan(): the reservation counts the backup of each object of this site as its rows are (P2)', PU,
  "\t\t\t$bytes += AB_MCP_Sync_Backup::size_of(", "\t\t\t$bytes += 0 * AB_MCP_Sync_Backup::size_of(", 'it', BOOKING)
e('engine-backup-fits', 'boundary(): a backup that would pass the booking of the run fails the step before any mutation', EN,
  "\t\tif ( is_wp_error( $fits ) ) {\n\t\t\treturn self::fail_step( $run_id, $seq, 'begun', $fits->get_error_message(), $journal );", "\t\tif ( false ) {\n\t\t\treturn self::fail_step( $run_id, $seq, 'begun', $fits->get_error_message(), $journal );", 'it', BOOKING)
e('backup-fits-used', 'fits(): the backups the run holds already count against its booking', BK,
  "\t\tif ( $used + $bytes > $booked ) {", "\t\tif ( $bytes > $booked ) {", 'it', BOOKING)

# ------------------------------- the decision of 07.11.2026 evening, Variante A
# (after GitHub Codex round 6 on free#137: two P1 of the same two classes as
# rounds 3 and 4): one lock per call that can change a run, the run read and
# settled under it before anything is decided; one way (b) for every
# interrupted run, of either type.
LEDON = 'testAnInterruptedWayBackOfTheSameRunIsLedOnWithTheTokenAndTheSiteIsFreeAfterwards'
DELAYED = 'testADelayedCallWithAnOldReadOfTheRunWritesNothingAfterAnAbortOrAfterTheWayBackClosed'
OWN = 'testUnderTheLockOfItsCallAStepTheCallBeganIsItsOwnAndAStepAnEndedRequestLeftIsInterrupted'
e('run-under-lock-busy', 'under_lock(): another request holding the lock refuses the call as busy before anything is read or changed', RU,
  "\t\tif ( is_wp_error( $lock ) ) {\n\t\t\t// The database refused the lock: what does not happen, then the", "\t\tif ( false ) {\n\t\t\t// The database refused the lock: what does not happen, then the", 'it', BUSY)
e('run-own-register', 'update_step(): a step begun under the lock of this request\'s call is its own', RU,
  "\t\t\tself::$own[ (int) $run_id ][ (int) $seq ] = true;", '', 'it', OWN)
e('run-own-forget', 'under_lock(): the outermost call that gives the lock back forgets its own steps', RU,
  "\t\t\tif ( $outer ) {\n\t\t\t\tself::$own = array();", "\t\t\tif ( false ) {\n\t\t\t\tself::$own = array();", 'it', OWN)
e('run-settle-held', 'settle(): under the lock of the call a step begun by another request is interrupted, not running', RU,
  "\t\tif ( AB_MCP_Change_Lock::held() ) {\n\t\t\treturn self::interrupt( $run );\n\t\t}", '', 'it', OWN)
e('run-settle-own', 'begun(): a step this request began under the lock of its call is not interrupted', RU,
  "\t\t\tif ( 'begun' === $step['state'] && ! isset( self::$own[ (int) $run_id ][ (int) $step['seq'] ] ) ) {\n\t\t\t\treturn $step;", "\t\t\tif ( 'begun' === $step['state'] ) {\n\t\t\t\treturn $step;", 'it', OWN)
# Since branch 12 close_checked() goes through AB_MCP_Sync_Shown::done(): its lock
# is the lock of the helper, its settling the one reading (interruption_read()).
e('run-close-checked-lock', 'close_checked(): under the lock of the call (AB_MCP_Sync_Shown::done()); another request holding it refuses as busy', SH,
  "\t\treturn AB_MCP_Sync_Run::under_lock(\n\t\t\tstatic function () use ( $read, $print, $expected, $act, $refusal ) {", "\t\treturn call_user_func(\n\t\t\tstatic function () use ( $read, $print, $expected, $act, $refusal ) {", 'it', OWN)
e('run-close-checked-settle', 'close_checked(): the run settled under the lock from its one reading (interruption_read()), so a step a request that ended left makes it interrupted and it is closed', RU,
  "\t\t\t\tif ( 'begun' === $step['state'] && ! isset( self::$own[ (int) $run_id ][ (int) $step['seq'] ] ) ) {\n\t\t\t\t\t$moved = self::set_state( $run_id, $run['state'], 'interrupted' );", "\t\t\t\tif ( false ) {\n\t\t\t\t\t$moved = self::set_state( $run_id, $run['state'], 'interrupted' );", 'it', OWN)
e('engine-next-lock', 'next(): the whole call under the lock of the boundary', EN,
  "\t\treturn AB_MCP_Sync_Run::under_lock(\n\t\t\tstatic function () use ( $run, $named ) {", "\t\treturn call_user_func(\n\t\t\tstatic function () use ( $run, $named ) {", 'it', BUSY)
e('engine-fresh-state', 'fresh(): the run read under the lock in the state the caller read it in; moved since, nothing is written (the one place of still())', EN,
  "\t\tif ( (string) $now['state'] !== (string) $run['state'] ) {", "\t\tif ( false ) {", 'it', DELAYED)
e('engine-fresh-settle', 'fresh(): the run settled under the lock; a step a request that ended left makes it interrupted and no other step begins', EN,
  "\t\t$now = AB_MCP_Sync_Run::settle( $now );\n\t\tif ( is_wp_error( $now ) ) {\n\t\t\treturn $now;\n\t\t}\n\t\treturn 'interrupted' === $now['state']", "\t\treturn 'interrupted' === $now['state']", 'it', OWN)
e('engine-close-revert-open', 'close_revert(): not closed while a step of the way back is planned or begun (P1, engine:162)', EN,
  "\t\t\tif ( in_array( $step['state'], array( 'planned', 'begun' ), true ) ) {", "\t\t\tif ( false ) {", 'it', BUSY)
e('engine-closed-note', 'closed_note(): the close of a way back with findings names the steps that stayed', EN,
  "\t\t\t\t$stayed[] = sprintf( __( 'Step %1$d of the way back stayed as it is (%2$s).', 'alphabridge-mcp' ), (int) $step['seq'], (string) $step['state'] );", '', 'it', LEDON)
e('push-change-lock', 'call(): next, step and abort under the lock of the call from the first read of the run; busy changes nothing, not even the count of calls', PU,
  "\t\treturn AB_MCP_Sync_Run::under_lock(\n\t\t\tstatic function () use ( $a, $action ) {", "\t\treturn call_user_func(\n\t\t\tstatic function () use ( $a, $action ) {", 'it', BUSY)
e('revert-next-lock', 'call(): next of the way back under the lock of the call from the first read of the run', RV,
  "\t\treturn AB_MCP_Sync_Run::under_lock(\n\t\t\tstatic function () use ( $a ) {", "\t\treturn call_user_func(\n\t\t\tstatic function () use ( $a ) {", 'it', BUSY)
e('revert-interrupted-one-way', 'plan(): every interrupted run goes to the one way (b), of either type (P1, revert:212)', RV,
  "\t\tif ( 'interrupted' === $run['state'] ) {\n\t\t\t// Way (b) of decision 18: one function for every interrupted run.", "\t\tif ( false ) {\n\t\t\t// Way (b) of decision 18: one function for every interrupted run.", 'it', LEDON)
e('revert-on-way-back', 'interrupted_plan(): a run whose way back had begun is led on, not planned anew', RV,
  "\t\tif ( ! AB_MCP_Sync_Run::on_way_back( $run, $steps ) ) {", "\t\tif ( true ) {", 'it', LEDON)
e('revert-continue-no-steps', 'interrupted_plan(): steps is not taken where the way back is led on (no step is added)', RV,
  "\t\tif ( isset( $a['steps'] ) ) {\n\t\t\t/* translators: %d: run number. */\n\t\t\treturn new WP_Error( 'ab_mcp_sync_revert_steps', sprintf( ", "\t\tif ( false ) {\n\t\t\t/* translators: %d: run number. */\n\t\t\treturn new WP_Error( 'ab_mcp_sync_revert_steps', sprintf( ", 'it', LEDON)
e('run-on-way-back-step', 'on_way_back(): a run of the type push with a step of the way back is on its way back', RU,
  "\t\t\tif ( 'revert' === $step['op'] ) {\n\t\t\t\treturn true;", "\t\t\tif ( false ) {\n\t\t\t\treturn true;", 'it', LEDON)
e('run-ways-back', 'interrupted_ways(): the ways of a run on its way back by its steps, not by its type', RU,
  "\t\t$back  = 'revert' === $run['type'] || ( is_array( $steps ) && self::on_way_back( $run, $steps ) );", "\t\t$back  = 'revert' === $run['type'];", 'it', LEDON)
e('run-interrupted-revert-way', 'interrupted_ways(): the way for a run on its way back leads it on, not a way back planned anew (P1)', RU,
  "\t\t$ways = $back && null === $none\n", "\t\t$ways = false && null === $none\n", 'it', LED)

# ------------------------------- GitHub Codex round 7 on free#137 (two P2)
# A relationship of the staging post with a term_order other than 0 locks
# the post before the first write as one of the post here does; the
# retention reads the plan of a run that is not closed only.
ORDER_STAGING = 'testAStagingPostWhoseTermHasAnOrderIsLockedBeforeTheFirstWriteAndOneWithoutGoesOverAndBack'
PLANS = 'testTheRetentionReadsThePlanOfARunThatIsNotClosedOnlyAndKeepsWhatItKept'
e('writer-staging-term-order-lock', 'target_of(): a relationship of the staging post with a term_order other than 0 is locked before anything is written (P2)', PW,
  "\t\t\tif ( isset( $term['term_order'] ) && 0 !== (int) $term['term_order'] ) {", "\t\t\tif ( false ) {", 'it', ORDER_STAGING)
e('schema-plan-not-listed', 'backup_rows(): the rows of the retention are read without their plan (P2)', SC,
  "SELECT run_id, type, state, forward_closed_at, keep_until FROM `", "SELECT run_id, type, state, forward_closed_at, keep_until, plan FROM `", 'unit', PLANS)
e('schema-plan-per-run', 'backup_rows(): the plan of a run that is not closed, read for it alone, keeps the runs its way back needs', SC,
  "\t\t\t\t$plan = '' === $wpdb->last_error ? AB_MCP_Store_Inputs::read( 'runs.plan', $raw ) : null;", "\t\t\t\t$plan = null;", 'unit', PLANS)

# ------------------------------- GitHub Codex round 8 on free#137 (one P2)
# The records of a run read through AB_MCP_Sync_Canon::decode(), bytes as
# bytes; a record whose marker does not read back is absent and named, and
# no call decides on it; every part of a way back has its outcome.
BYTES_JOURNAL = 'testAJournalWithAMetaKeyThatIsNoUtf8ReadsBackAsItsBytesAndItsPartGoesBack'
UNREAD_UNIT = 'testARecordOfARunWhoseMarkerDoesNotReadBackIsReadAsAbsentAndNamed'
UNREAD_IT = 'testARecordOfTheRunThatDoesNotReadBackIsDecidedOnByNoCall'
e('run-records-canon', 'records(): the records of a run read through AB_MCP_Sync_Canon::decode(), bytes as bytes (P2)', RU,
  "\t\t\t$raw[ $column ] = null === $text ? null : AB_MCP_Sync_Canon::decode( $text, 64 );", "\t\t\t$raw[ $column ] = null === $text ? null : json_decode( $text, true, 64 );", 'unit', BYTES_JOURNAL)
e('run-records-unread', 'records(): a record whose marker does not read back is named in unread', RU,
  "\t\t\t\t$raw['unread'][] = $column;", '', 'unit', UNREAD_UNIT)
e('run-shown-unread', 'shown(): the status names a record that does not read back', RU,
  "\t\t\t\t$shown['unread'] = $step['unread'];", '', 'it', UNREAD_IT)
e('engine-put-back-unknown', 'put_back(): a part of a name the engine does not know has its outcome, left', EN,
  "\t\t\tif ( ! in_array( $i, $order, true ) ) {", "\t\t\tif ( false ) {", 'unit', BYTES_JOURNAL)
e('engine-fresh-unread', 'fresh(): a run whose plan or booking does not read back is not changed', EN,
  "\t\tif ( isset( $now['unread'] ) ) {", "\t\tif ( false ) {", 'it', UNREAD_IT)
e('revert-plan-unread', 'way_back(): no way back is planned on a journal that does not read back (through the one reader), with the way', RV,
  "\t\t\t$took = AB_MCP_Sync_Run::wrote( $run, $step, false );\n\t\t\tif ( is_wp_error( $took ) ) {", "\t\t\t$took = AB_MCP_Sync_Run::wrote( $run, $step, false );\n\t\t\tif ( false ) {", 'it', UNREAD_IT)

# ------------------------------- the reader of the way back (review before H, section 2; belege/z5r-leser-zettel.md S1 to S7, G2)
WB = 'testAWayBackOnRecordsThatDoNotReadBackIsRefusedAndNoStepGoesBackTwice'
e('l-genommen-ungelesen', 'Run::wrote(): the step a step of the way back takes back, read with it, is refused where it does not read back, never read as no journal (the reader, S6)', RU,
  "\t\tif ( is_wp_error( $read ) || isset( $read['unread'] ) ) {", "\t\tif ( is_wp_error( $read ) ) {", 'it', WB)
e('l-weg-zurueck', 'taken_back(): a step of a way back whose entry does not read back refuses the plan, never counted as not taken back (the reader, S3)', RV,
  "\t\t\t\t$took = AB_MCP_Sync_Run::wrote( $way, $step, false );\n\t\t\t\tif ( is_wp_error( $took ) ) {\n\t\t\t\t\treturn $took;", "\t\t\t\t$took = AB_MCP_Sync_Run::wrote( $way, $step, false );\n\t\t\t\tif ( is_wp_error( $took ) ) {\n\t\t\t\t\tcontinue;", 'it', WB)
e('l-weg-laeufe', 'reverts_of(): a run of the way back whose plan does not read back refuses, never left out (the reader, S2)', RU,
  "\t\t\t$took = self::wrote( $run, null, false );\n\t\t\tif ( is_wp_error( $took ) ) {\n\t\t\t\treturn $took;", "\t\t\t$took = self::wrote( $run, null, false );\n\t\t\tif ( is_wp_error( $took ) ) {\n\t\t\t\tcontinue;", 'it', WB)
e('l-weg-juenger', 'reverts_of(): only the runs of the way back made after the run are asked, so an older one that does not read back stops no way back of a later run (the steering 16.11. 21:43, F4 B)', RU,
  " AND run_id > %d ORDER BY", " AND run_id <> %d ORDER BY", 'it', WB)
e('l-weg-klausel', 'way_back(): the way over steps is named only for a write step that does not read back, never for a run (the reader, S1, C3)', RV,
  "return 'ab_mcp_sync_revert_unread' === $took->get_error_code() ? new WP_Error(", "return true ? new WP_Error(", 'it', WB)
e('l-grenze-satz', 'revert_boundary(): what the reader refuses ends the step with its sentence, never with the sentence of no journal (the reader, S6)', EN,
  "is_wp_error( $took ) ? $took->get_error_message() : __( 'The step of the way back names no written step", "__( 'The step of the way back names no written step", 'it', WB)
e('l-grenze-fehlschlag', 'revert_boundary(): a refusal of the reader ends the step failed and the run goes on, only an error of the database is the answer (F2 B)', EN,
  "return is_wp_error( $took ) && ! in_array( $took->get_error_code(), array( 'ab_mcp_sync_run_unread', 'ab_mcp_sync_revert_unread' ), true ) ? $took :", "return is_wp_error( $took ) ? $took :", 'it', WB)
e('l-fortsetzung', 'continuation(): a step still to go whose entry does not read back refuses the continuation, never shown as empty (the reader, S5)', RV,
  "\t\t\t$took = AB_MCP_Sync_Run::wrote( $run, $step );\n\t\t\tif ( is_wp_error( $took ) ) {\n\t\t\t\treturn $took;\n\t\t\t}\n\t\t\t$forward = $took['record'];", "\t\t\t$took = AB_MCP_Sync_Run::wrote( $run, $step );\n\t\t\tif ( is_wp_error( $took ) ) {\n\t\t\t\t$took = array( 'seq' => null, 'record' => null );\n\t\t\t}\n\t\t\t$forward = $took['record'];", 'it', WB)
e('l-weg-a-paar', 'close_checked_on(): the refusal of the reader for the pair of a step left begun leaves the run interrupted, never no pair (the reader, S7)', RU,
  "\t\t\tif ( is_wp_error( $code ) || is_wp_error( $pair ) ) {", "\t\t\t$pair = is_wp_error( $pair ) ? null : $pair;\n\t\t\tif ( is_wp_error( $code ) ) {", 'it', WB)
e('l-schluss-paar', 'closed_note(): the close of a way back names no pair as unclear; a failed step leaves its pair as it was (G2, the steering 16.11. 23:26)', EN,
  "'Check those objects in wp-admin (each part left names its value before); remove a rest by hand where it should go.'", "'Check those objects in wp-admin (each part left names its value before; their pairs are unclear until wp_site_pairs confirms a new alignment); remove a rest by hand where it should go.'", 'it', WB)
e('lb-weg-a-geplant', 'close_checked_on(): way (a) reads the pair of a step left begun only, so a step still planned whose entry does not read back closes with the run, and stays planned (G-5-23; skeptic over the reader, C3)', RU,
  "$pair = 'begun' !== $step['state'] || null !== $step['pair_id'] ?", "$pair = ( 'begun' !== $step['state'] && 'revert' !== $step['op'] ) || null !== $step['pair_id'] ?", 'it', WB)

# ------------------------------- GitHub Codex round 9 on free#137 (one P2)
# Every checkpoint of the journal is checked; the boundary stops before any
# further mutation where one cannot be saved; the end of every step is
# saved through end_step(), which says so where it cannot be.
UNSAVED = 'testAJournalThatCannotBeSavedStopsTheStepBeforeAnyFurtherMutation'
UNENDED = 'testAStepWhoseEndCannotBeRecordedSaysSoAndLeavesTheRunInterrupted'
# The clock of the runs held at one second (AB_MCP_Sync_Run::$clock): two
# saves of the same values change no row, whatever second the run is in.
SAME_VALUES = 'testAStepSavedTwiceWithTheSameValuesInOneSecondIsSavedAndAStepAnotherCallMovedIsNot'
e('engine-save-ahead', 'boundary(): nothing is written without the journal ahead of the first part; the step failed with its reason (P2)', EN,
  "\t\tif ( is_wp_error( $ahead ) ) {\n\t\t\t// Nothing of the object is written without its journal ahead", "\t\tif ( false ) {\n\t\t\t// Nothing of the object is written without its journal ahead", 'it', UNSAVED)
e('engine-save-before-call', 'write_parts(): a checkpoint ahead of a meta or terms call (one branch for both since branch 9) that cannot be saved stops the boundary before the call', EN,
  "\t\t\t\t$saved = $save( $journal );\n\t\t\t\tif ( true !== $saved ) {\n\t\t\t\t\t$stops = true;\n\t\t\t\t\treturn self::unsaved( $journal, $i, $saved, 'before', $live_id, $backup );", "\t\t\t\t$saved = $save( $journal );\n\t\t\t\tif ( false ) {\n\t\t\t\t\t$stops = true;\n\t\t\t\t\treturn self::unsaved( $journal, $i, $saved, 'before', $live_id, $backup );", 'it', UNSAVED)
e('engine-save-after', 'write_parts(): a checkpoint after a part read back that cannot be saved stops the boundary', EN,
  "\t\t\t\tif ( true !== $saved ) {\n\t\t\t\t\t$stops = true;\n\t\t\t\t\treturn self::unsaved( $journal, $i, $saved, 'after', $live_id, $backup );", "\t\t\t\tif ( false ) {\n\t\t\t\t\t$stops = true;\n\t\t\t\t\treturn self::unsaved( $journal, $i, $saved, 'after', $live_id, $backup );", 'it', UNSAVED)
e('engine-save-returns', 'write_parts(): the checkpoint answers what update_step() answered', EN,
  "\t\t\treturn AB_MCP_Sync_Run::update_step( $run_id, $seq, array( 'parts' => $journal ), 'begun' );\n\t\t};", "\t\t\tAB_MCP_Sync_Run::update_step( $run_id, $seq, array( 'parts' => $journal ), 'begun' );\n\t\t\treturn true;\n\t\t};", 'it', UNSAVED)
e('run-update-same-values', 'update_step(): no row changed while the step is in the state read is a save of the same values, not a move by another call', RU,
  "\t\t\tif ( 0 === (int) $done && is_array( $now_step ) && (string) $from === (string) $now_step['state'] && ( ! isset( $set['state'] ) || (string) $set['state'] === (string) $from ) ) {", "\t\t\tif ( false ) {", 'it', SAME_VALUES)
e('run-update-same-values-state', 'update_step(): no row changed while the step is in the state read, but the call sets another state, is a move by another call, not a save of the same values', RU,
  "&& ( ! isset( $set['state'] ) || (string) $set['state'] === (string) $from )", '&& true', 'it', SAME_VALUES)
OWN_ROW = 'testAStepAskedUnderTheLockIsWrittenOnlyOnTheOwnRow'
e('run-step-eigen', 'update_step(): a write asked for the own row carries the condition of the lock in the WHERE of its command (Z5)', RU,
  "\t\t\t$where .= $clause;", '', 'it', OWN_ROW)
e('run-ohne-beweis', 'own_clause(): without a row of its own nothing is written, not a write without the condition', RU,
  "null === $proof ? null : ' AND ' . $proof", "null === $proof ? '' : ' AND ' . $proof", 'it', OWN_ROW)
e('run-ohne-stand', 'update_step(): a write asked for the own row without the state read sends no UPDATE and says its own reason (B2)', RU,
  "\t\t\tif ( null === $from ) {\n\t\t\t\t/* translators: 1: step, 2: run number. */\n\t\t\t\treturn new WP_Error( 'ab_mcp_sync_run_no_state'", "\t\t\tif ( false ) {\n\t\t\t\t/* translators: 1: step, 2: run number. */\n\t\t\t\treturn new WP_Error( 'ab_mcp_sync_run_no_state'", 'it', OWN_ROW)
e('run-step-lesefehler', 'update_step(): asked for the own row, a reading of the step after 0 rows that the database refuses answers its error (B3)', RU,
  "\t\t\tif ( $own_row && is_wp_error( $now_step ) ) {", "\t\t\tif ( false ) {", 'it', OWN_ROW)
e('run-ohne-wechsel', 'update_step(): a write asked for the own row without a change from the state read sends no UPDATE and says its own reason (B1)', RU,
  "\t\t\tif ( ! isset( $set['state'] ) || (string) $set['state'] === (string) $from ) {", "\t\t\tif ( false ) {", 'it', OWN_ROW)
e('run-verlust-schritt', 'lock_lost(): the lost lock of a step names the step and its run, not the run alone', RU,
  "\t\tif ( null === $seq ) {", "\t\tif ( true ) {", 'it', OWN_ROW)
RUN_OWN_ROW = 'testARunAskedUnderTheLockIsClosedOnlyOnTheOwnRow'
e('run-state-eigen', 'set_state(): a close asked for the own row carries the condition of the lock in the WHERE of its command (Z6)', RU,
  "array_merge( array( (int) $run_id ), $states ) ) . $clause . self::bound() );", "array_merge( array( (int) $run_id ), $states ) ) . self::bound() );", 'it', RUN_OWN_ROW)
e('run-state-lesefehler', 'set_state(): asked for the own row, a reading of the run after 0 rows that the database refuses answers its error (B3)', RU,
  "\t\t\tif ( $own_row && is_wp_error( $now_run ) ) {", "\t\t\tif ( false ) {", 'it', RUN_OWN_ROW)
e('run-state-anderer', 'set_state(): asked for the own row, a run another call moved in between into a state not read answers the move, not the lost lock (C1 after 3-3)', RU,
  "&& in_array( (string) $now_run['state'], $states, true )", '&& true', 'it', RUN_OWN_ROW)
e('run-verlust-lauf', 'lock_lost(): the lost lock of the run of set_state() names the run, not a step', RU,
  "\t\tif ( null === $seq ) {", "\t\tif ( false ) {", 'it', RUN_OWN_ROW)
REFUSED_WRITE = 'testAConditionalWriteTheDatabaseRefusesSaysItsError'
e('run-step-leer', 'update_step(): an UPDATE asked for the own row that wpdb refuses before it is sent (false without an error text) answers the error of the database, not the lost lock', RU,
  "implode( ', ', $sets ) . $where );\n\t\tif ( false === $done || '' !== (string) $wpdb->last_error ) {", "implode( ', ', $sets ) . $where );\n\t\tif ( '' !== (string) $wpdb->last_error ) {", 'it', REFUSED_WRITE)
e('run-state-leer', 'set_state(): a close asked for the own row whose UPDATE wpdb refuses before it is sent (false without an error text) answers the error of the database, not the lost lock', RU,
  "array_merge( array( (int) $run_id ), $states ) ) . $clause . self::bound() );\n\t\tif ( false === $done || '' !== (string) $wpdb->last_error ) {", "array_merge( array( (int) $run_id ), $states ) ) . $clause . self::bound() );\n\t\tif ( '' !== (string) $wpdb->last_error ) {", 'it', REFUSED_WRITE)
e('run-sperre-fehlerdaten', 'under_lock(): the lock the database refuses answers with the error of the database in its data (db_error), not only with its sentence', RU,
  "(string) $what . ' ' . $lock->get_error_message(), $lock->get_error_data() );", "(string) $what . ' ' . $lock->get_error_message() );", 'it', 'testARunCallWhoseLockCannotBeTakenSaysTheDatabaseError')
e('engine-end-step', 'end_step(): an end of a step that cannot be saved is said, the step stays begun, the run interrupted', EN,
  "\t\t$done = AB_MCP_Sync_Run::update_step( $run_id, $seq, $set, 'begun' );\n\t\tif ( true !== $done ) {", "\t\t$done = AB_MCP_Sync_Run::update_step( $run_id, $seq, $set, 'begun' );\n\t\tif ( false ) {", 'it', UNENDED)


# ------------------- 5.2: closed as checked without the entrance of the code
OLW_H1 = 'testWithoutTheEntranceAnInterruptedRunOfTheCodeIsClosedAsCheckedAndNothingIsSwapped'
OLW_H2 = 'testWithoutTheEntranceAWayBackOfTheCodeThatStandsStillIsClosedAsCheckedWithEachStepAsItWas'
OLW_H3 = 'testWithTheEntranceLoadedItsRefusalOfCheckedKeepsTheRunInterrupted'
OLW_H4 = 'testAfterTheCloseWithoutTheEntranceTheBackupStaysUntilTheEntranceIsBack'
ADMIN_HEAD = "\tprivate static function close_admin( array $run, array $steps, array $pairs, $user_id ) {\n\t\t$run_id = (int) $run['run_id'];\n"
e('olw-weiche-fehlercode', 'close_checked_on(): a refusal ab_mcp_sync_revert_code of a loaded entrance stops the close; the switch is the place, never the code of an error (MUT-1)', RU,
  "\t\t\tif ( is_wp_error( $code ) || is_wp_error( $pair ) ) {", "\t\t\tif ( ( is_wp_error( $code ) && 'ab_mcp_sync_revert_code' !== $code->get_error_code() ) || is_wp_error( $pair ) ) {", 'olw', OLW_H3)
e('olw-marke-zu', 'close_admin(): the administrative close leaves the mark of the run open (MUT-2)', RU,
  ADMIN_HEAD, ADMIN_HEAD + "\t\tforeach ( AB_MCP_Protected_Store::marks()['marks'] as $m ) {\n\t\t\tif ( 'open' === $m['state'] && (int) $m['run_id'] === $run_id ) {\n\t\t\t\tAB_MCP_Protected_Store::close_mark( $m['mid'] );\n\t\t\t}\n\t\t}\n", 'olw', OLW_H1)
e('olw-ruecktausch', 'close_admin(): the administrative close puts nothing back (MUT-3: the old version from the backup to the target)', RU,
  ADMIN_HEAD, ADMIN_HEAD + "\t\tforeach ( AB_MCP_Protected_Store::marks()['marks'] as $m ) {\n\t\t\tforeach ( $m['trees'] as $t ) {\n\t\t\t\tif ( 'backup' === $t['role'] && is_dir( $m['store'] . '/' . $t['path'] ) && rename( $m['target'], $m['store'] . '-weg-' . $m['mid'] ) ) {\n\t\t\t\t\trename( $m['store'] . '/' . $t['path'], $m['target'] );\n\t\t\t\t}\n\t\t\t}\n\t\t}\n", 'olw', OLW_H1)
e('olw-schritt-verbraucht', 'close_checked_on(): z2 writes no step, a step of the way back planned stays planned (MUT-4)', RU,
  "\t\t\t// A way back that stands still: no step and no pair is written.\n\t\t\t$steps = array();", "\t\t\tforeach ( $steps as $s ) {\n\t\t\t\tif ( 'planned' === $s['state'] ) {\n\t\t\t\t\tself::update_step( $run_id, (int) $s['seq'], array( 'state' => 'skipped' ), 'planned' );\n\t\t\t\t}\n\t\t\t}\n\t\t\t$steps = array();", 'olw', OLW_H2)
e('olw-ohne-platz', 'admin_close(): the place of the entrance taken, no administrative close (MUT-5)', RU,
  "\t\tif ( AB_MCP_Sync_Revert::loaded() ) {", "\t\tif ( false ) {", 'olw', OLW_H2)
e('olw-zusatz-ohne-entscheid', 'no_code(): «Close as checked» named only where the one decision says z1 or z2 for the run asked (MUT-6)', RV,
  "\t\tif ( in_array( $close, array( 'z1', 'z2' ), true ) ) {", "\t\tif ( true ) {", 'olw', OLW_H1)
e('olw-ohne-hebung', 'keep_reverts(): the runs a way back of the type revert takes back are kept until the period of its close, raised before the close and with it (MUT-7)', RU,
  "\t\tforeach ( (array) $run['plan']['reverts'] as $back ) {", "\t\tforeach ( array() as $back ) {", 'olw', OLW_H4)
e('olw-abdruck-ohne-rueckschritte', 'interruption_print(): the print holds the state of each step of the way back (MUT-8)', RU,
  "\t\t\t\t\t'reverts' => $reverts,\n", '', 'olw', OLW_H2)
# Z8b limit 15 (F6), the seam «take a new object out»: only a new object
# still as its step left it goes (the check under the lock), and the preview
# names a new object out only where its writer has the method.
L15 = 'testAWayBackTakesOutANewObjectItsWriterTakesOutWhereItIsUnchangedAndLeavesEveryOtherAsARest'
e('l15-out-only-unchanged', 'take_out(): a new object changed since its step stays, its writer is not asked (Z8b limit 15)', EN,
  "\t\tif ( null === $hash || ! isset( $object['target'] ) || ! hash_equals( (string) $object['target'], $hash ) ) {",
  "\t\tif ( false ) {", 'wbw', L15)
# Since T2-P4b (Thomas' word «a») a new post goes into the trash before
# this line: a new page on a site without a trash holds it, as the writer of
# posts has no take_out(); that of images has one since L1-4.
e('l15-preview-out-with-method', 'new_will(): the preview names a new object out only where its writer takes a new object out (Z8b limit 15)', RV,
  "\t\treturn 'done' === $step['state'] && AB_MCP_Sync_Engine::seam( $writer, 'take_out' ) ? self::OUT : 'rest';",
  "\t\treturn 'done' === $step['state'] && null !== $writer ? self::OUT : 'rest';", 'spr', 'testAnUnclearStepIsNotSaidAsNothingChangedAndOnlyWhatGoesBackHasTheWayBack')
# Z8b limit 10 (F7): a font removed on staging is a step remove only by its
# number in select; with all=true it is named in not_written and stays.
L10 = 'testAFontRemovedOnStagingIsTakenOutOnlyByItsNumberAndItsWayBackLaysItInAgain'
e('l10-out-only-by-number', 'font_out(): a font removed on staging is taken out only where select names its number, never with all=true (Z8b limit 10)', PU,
  "\t\tif ( ! $named ) {",
  "\t\tif ( false ) {", 'wbw', L10)
# Codex on F6/F7 (the Behebung F67): the new lock points of the seam.
e('l10-not-beside-all', 'verdict(): the number of a font beside all=true is no choice of its own: locked (Codex on F6/F7, 1)', PU,
  "\t\t\treturn self::font_out( $entry, $named && ! $all, $lock );",
  "\t\t\treturn self::font_out( $entry, $named, $lock );", 'wbw', L10)
e('l10-base-live', 'bound(): a step remove only where the object is as the base of its pair (Codex on F6/F7, 3)', PU,
  "\t\tif ( 'remove' === $item['op'] && ! hash_equals( (string) $pair['base_live'], (string) $hash ) && ! AB_MCP_Sync_Proposal::was_at( $pair['base_live'], $item['kind'], $item['live_ref'] ) ) {",
  "\t\tif ( false ) {", 'wbw', L10)
e('l10-out-not-beside', 'out_refused(): no post beside the objects the step may take out (Codex on F6/F7, 2)', EN,
  "\t\tif ( array() !== $beside ) {",
  "\t\tif ( false ) {", 'wbw', L10)
e('l10-noted-before-out', 'kept_out(): each file $keep writes is in the journal of the step before the writer removes anything (Codex on F6/F7, 6)', EN,
  "\t\t\t$noted = AB_MCP_Sync_Run::update_step( $run_id, $seq, array( 'parts' => array( $key => array_merge( $kept, array( $ref ) ) ) + $parts ), 'begun' );",
  "\t\t\t$noted = true;", 'wbw', L10)
e('l10-way-back-again', 'takes_back(): a step of a way back that laid nothing in and can go again does not count as taken back (Codex on F6/F7, 7)', RV,
  " && ! ( 'failed' === $step['state'] && true === ( $step['result']['again'] ?? null ) )",
  "", 'wbw', L10)
e('l10-lock-without-meta', 'begin(): the lock of the steps that take out and lay in writes no edit lock (Codex on F6/F7, 9)', GU,
  "\t\tforeach ( $mark ? array_keys( $record['posts'] ) : array() as $id ) {",
  "\t\tforeach ( array_keys( $record['posts'] ) as $id ) {", 'wbw', L10)
e('l15-out-unseen-meta', 'out_refused(): an object with meta the comparison does not see is not taken out (Codex on F6/F7, 5)', EN,
  "\t\t\tif ( is_array( $row ) && isset( $row['key'] ) && AB_MCP_Sync_Credentials::names_credential( (string) $row['key'], AB_MCP_Redactor::extra_keys() ) ) {",
  "\t\t\tif ( false ) {", 'wbw', L15)
e('l15-revert-token-plan', 'confirmed(): a way back that takes a new object out begins only for the plan the token passed for (Codex on F6/F7, 4)', RV,
  " && ! AB_MCP_Confirm_Token::passed( 'wp_site_revert', $a, (string) $plan['state'] ) ) {",
  " && false ) {", 'wbw', L15)
# Codex and Prüfstelle 2 at the end of the Free bundle, and the Lead's addition after Pro P1: the new lock points.
e('l10-faces-first', 'faces_first(): the step of a font family the run takes out depends on the steps of its faces (Codex at the end of the Free bundle)', PU,
  "\t\t\t\t$items[ $families[ $family ] ]['depends_on'][] = $n;",
  "\t\t\t\t$after[ $families[ $family ] ] = true;", 'wbw', 'testAFontFamilyIsTakenOutAfterItsFacesEachInAStepOfItsOwn')
e('l8-page-anew', 'page(): a later page of a plan changed since its first page begins anew at the first page (Codex at the end of the Free bundle)', PU,
  "$anew  = $from > 0 && ! hash_equals(",
  "$anew  = false && ! hash_equals(", 'unit', 'testZ8bLimit8ThePreviewPagesThroughAPlanAndCountsWhatItDoesNotShow')
e('l14-files-promised', 'file_step(): steps of files run several in one call only where the entrance of the code promises it (the Lead after Pro P1)', EN,
  "\t\tif ( ! self::files_promised() || isset( $step['unread'] )",
  "\t\tif ( null === self::$code || isset( $step['unread'] )", 'it', 'testStepsOfFilesRunSeveralInOneCallOnlyWhereTheEntranceOfTheCodePromisesIt')
e('seam-static', 'seam(): only a method that can be called statically takes part in the seam (Codex on F6/F7, 8)', EN,
  "\t\treturn null !== $w && is_callable( array( $w, $method ) );",
  "\t\treturn null !== $w && method_exists( $w, $method );", 'wrt', 'testAWriterTakesPartInTheSeamOnlyWithMethodsItCanBeCalledWithStatically')

# What is in the trash of the staging copy, into the trash of the live site (L1-1).
e('trash-not-by-missing', 'laid_there(): only what the line of the staging site says is in its trash goes, never what it no longer has', DE,
  "\t\tif ( ! self::trashed( $item['s'] ) || null === $item['subtype'] || self::subtype( $item['s'] ) !== $item['subtype']",
  "\t\tif ( null === $item['subtype']", 'rem', 'testOnlyWhatTheCopyHasInItsTrashGoesByItsNumberAndThroughTheEntrance')
e('trash-menu-item-is-no-child', 'children(): an item of a menu is no page under the page above the one it names', RO,
  "NOT IN ( 'attachment', 'revision', 'nav_menu_item' )",
  "NOT IN ( 'attachment', 'revision' )", 'rem', 'testPagesUnderAPageGoBeforeItAndComeBackAfterIt')
e('trash-stays-under-the-lock', 'boundary_out(): what holds a page is asked again under the lock of the step', EN,
  "\t\t$stays = $trash ? AB_MCP_Sync_Out::stays( $live_id, true, (string) ( $item['identity']['theme'] ?? '' ) ) : (",
  "\t\t$stays = $trash ? null : (", 'rem', 'testAPageHeldUnderTheLockHoldsThePagesAboveItAndTheRunGoesOn')
e('trash-read-back', 'trashed(): the step is done only where the post reads back with the status trash', EN,
  "\t\tif ( is_array( $now ) && 'trash' === $now['row']['post_status'] ) {",
  "\t\tif ( is_array( $now ) ) {", 'rem', 'testAStepThatDoesNotReadTheTrashBackIsUnclear')
e('trash-back-asks', 'revert_boundary(): a post comes out of the trash only where it can be as it was', EN,
  "\t\t$held = AB_MCP_Sync_Out::before_place( $run_id, $took, $live_id, $backup ) ?? AB_MCP_Sync_Out::back( $journal, $live_id, $backup );",
  "\t\t$held = null;", 'rem', 'testAPageWhoseAddressIsTakenStaysInTheTrashUntilItIsFree')
e('trash-template-as-before', 'trashed(): the template WordPress replaces with default under a theme that does not have it is the one of before again', EN,
  "$w::meta_values( $current, '_wp_page_template' ), $w::meta_hash( (array)",
  "array( 'default' ), $w::meta_hash( (array)", 'rem', 'testAPageKeepsItsTemplateThroughTheTrashWhateverThemeIsActive')
e('trash-template-not-with-the-row', 'restore_row(): the row goes back without the template, which the active theme may not have', PW,
  "\t\t$postarr['page_template'] = '';",
  '', 'rem', 'testAPageKeepsItsTemplateThroughTheTrashWhateverThemeIsActive')
e('home-waits-for-the-setting', 'goes() of AB_MCP_Put_Live: a page that is the home page, or becomes it with the click, goes after the setting that names another one', PL,
  "\t\t$e['refused'] += array_intersect_key( self::homes( $in, array(), $turns ), (array) $e['goes'] );\n", '', 'rem', 'testAPageTheClickMakesTheHomePageIsPublished')
e('home-under-the-lock', 'precheck(): the home page stays published, asked again under the lock of its step', PW,
  "\t\t\tif ( isset( $places[ (int) $live_id ] ) ) {", "\t\t\tif ( false ) {", 'rem', 'testAPageThatBecomesTheHomePageBeforeItsStepStaysPublished')
e('trash-notes-by-the-status', 'revert_boundary(): what belongs to a post goes back once it is out of the trash, also where its row reads other than the backup', EN,
  "|| ( 'unclear' === $state && 'trash' !== (",
  "|| ( false && 'unclear' === $state && 'trash' !== (", 'rem', 'testAPostThatComesBackWithAnotherTitleKeepsNoNoteOfTheTrash')
# What was deleted for good out of the trash of the staging copy (L1).
e('gone-only-out-of-the-trash', 'deleted(): only what lay in the trash is noted, never what a plugin or an import deletes past it', GN,
  "\t\t\t\t\t\t'counts' => $now || 'trash' === $post->post_status,",
  "\t\t\t\t\t\t'counts' => true,", 'gon', 'testOnlyAPageOrAPostDeletedOutOfTheTrashIsNoted')
e('gone-of-this-pair', 'copy(): the notes hold for the pair they were made for only', GN,
  "\t\treturn $bind . ':' . ( is_string( $again ) ? $again : '' );",
  "\t\treturn ':' . ( is_string( $again ) ? $again : '' );", 'gon', 'testTheNotesHoldForThisCopyAndItsPairOnly')
e('gone-first-note', 'change(): the first note makes the row, which swap() does not', GN,
  "\t\t\tif ( null === $row ? self::first( (string) $text ) : AB_MCP_Sync_Order::swap( self::OPTION, $row, $text ) ) {",
  "\t\t\tif ( AB_MCP_Sync_Order::swap( self::OPTION, (string) $row, $text ) ) {", 'rem', 'testTheFirstNoteOfACopyIsKeptAndSoAreThoseOfTwoRequestsAtOnce')
e('gone-what-is-there', 'lines(): what is there on the staging site is never said to be deleted', GN,
  "\t\t\t\t\t\t$out   = array_diff_key( $out, $there );\n",
  "", 'gon', 'testWhatIsThereHasNoNoteAndNoNumberComesTwice')
e('gone-in-its-package', 'lines(): a note goes into the one package that read the place of its number', GN,
  "\t\treturn 'unit' !== $note[0] && $place > ( null === $from ? 0 : $read( $from ) ) && $place <= ( null === $to ? PHP_INT_MAX : $read( $to ) );",
  "\t\treturn true;", 'gon', 'testANoteGoesIntoThePackageThatReadItsNumber')
e('gone-language', 'lines(): the line names the language the page had', GN,
  "'language' => $language,",
  "'language' => '',", 'gon', 'testTheLineIsTheOneOfAPageInTheTrash')
# A menu item, a category or a tag deleted on the staging copy (L1-3).
e('out-missing-is-no-proof', 'laid_there(): that an object is missing there says nothing, only its line with trash does', DE,
  "\t\tif ( ! self::trashed( $item['s'] ) || null === $item['subtype'] || self::subtype( $item['s'] ) !== $item['subtype']\n\t\t\t|| !",
  "\t\tif ( ( null !== $item['s'] && ! self::trashed( $item['s'] ) )\n\t\t\t|| !", 'out', 'testEveryWayAPersonDeletesAMenuItemOrACategoryIsNoted')
e('gone-by-a-person', 'person(): what a request without a person who may do it deletes is not noted', GN,
  "$owner ) && current_user_can( $cap, ...$args );",
  "$owner );", 'out', 'testEveryWayAPersonDeletesAMenuItemOrACategoryIsNoted')
e('gone-by-the-taxonomy-number', 'within(): a term goes into the package that read its term_taxonomy_id, not its term_id', GN,
  "$place = is_string( $key ) ? (int) ( $note[3] ?? 0 ) : $key;",
  "$place = (int) ltrim( (string) $key, 't' );", 'gon', 'testATermGoesByItsTaxonomyNumberAndAMenuItemByThePlaceOfTheItems')
e('out-whole-menu', 'whole_menus(): the items of a menu deleted there as a whole stay here', DE,
  "\t\t\tif ( null !== $of && ( array() === $of || array() !== array_diff( $of, $there ) ) ) {",
  "\t\t\tif ( false ) {", 'out', 'testTheItemsOfAMenuDeletedAsAWholeStay')
e('out-last-run', 'ran(): a step that takes something out writes its run at the pair, by which an earlier way back knows it', EN,
  "\t\t\t\t'last_run'     => null === $run_id ? null : (int) $run_id,",
  "\t\t\t\t'last_run'     => (int) $pair['last_run'],", 'out', 'testAMenuItemOfTwoRunsComesBackRunByRun')
e('out-brought-back-stays', 'pair_again(): what the way back brought back carries that origin, so no later report offers it again', EN,
  "\t\t\t\t'base_origin'  => 'revert',",
  "\t\t\t\t'base_origin'  => (string) $pair['base_origin'],", 'out', 'testAMenuItemOfTwoRunsComesBackRunByRun')


def test_of(expect):
    return expect.split(' with data set "', 1)[0]


ids = set()
problems = []
for (id_, clause, file, search, replace, run, expect) in entries:
    if id_ in ids:
        problems.append('duplicate id ' + id_)
    ids.add(id_)
    text = open(os.path.join(ROOT, file)).read()
    n = text.count(search)
    if n != 1:
        problems.append('%s: search occurs %d times in %s:\n%s' % (id_, n, file, search))
    if search == replace:
        problems.append(id_ + ': the replacement is the search')
    if run not in RUNS:
        problems.append(id_ + ': no run ' + run)
        continue
    suite, cls = RUNS[run]
    path = os.path.join(ROOT, 'tests', 'integration' if 'it' == suite else '', cls + '.php')
    if not re.search(r'\bfunction\s+' + re.escape(test_of(expect)) + r'\s*\(', open(path).read()):
        problems.append('%s: %s is no test of %s' % (id_, test_of(expect), path))
if problems:
    sys.exit('\n'.join(problems))


def php(s):
    return '"' + s.replace('\\', '\\\\').replace('"', '\\"').replace('$', '\\$').replace('\t', '\\t').replace('\n', '\\n') + '"'


def php_single(s):
    return "'" + s.replace('\\', '\\\\').replace("'", "\\'") + "'"


def regex(name):
    q = lambda t: re.sub(r'([\\/.^$|?*+()\[\]{}#])', r'\\\1', t)
    if ' with data set "' in name:
        test, case = name.split(' with data set "', 1)
        case = case.rstrip('"')
        return '/' + q(test) + '(?: with data set "|#)' + q(case) + '/'
    return '/' + q(name) + '/'


out = []
out.append('''<?php
/**
 * The clauses of the run of the takeover (Z8, branch 8 of the plan:
 * decisions 15 to 20, 23, 32 and 33): the two tools and their confirmation
 * in the same call (when a strict false for the actions that run at once,
 * wp_site_revert a way back the gate never holds, push Mighty); the means
 * before a run (15.11: the booking with its reserve, the levels of time,
 * memory, space and tempo, the refusal with the two ways); the lock of a
 * write boundary (decision 19: the owner passes, the record and its time,
 * the REST API with 423, the classic way, meta by id, a covered option and
 * taxonomy, the edit lock); the engine of the kind post (the rule for meta
 * keys, the target with the confirmed choice and the derived UTC date, the
 * parent and the terms by their pairs, each refusal with its lock, the
 * terms as a set, the way back only where a part is still what the step
 * read back, a backed-up future whose date passed, the menu automatic);
 * the run (the lock fresh by TIMEOUT, the owner by account and connection,
 * closing as checked by a person, the interruption); the retention of the
 * backups (decision 20: the last three qualified closes, the days of the
 * filter, what a way back needs, seven days for every close (kept_days(),
 * a qualified one as well since «alles übernehmen»), only qualified closes
 * count); the plan (an unclear pair, a type Z9 brings, the
 * choice as draft, keep_live and leave_open, a cycle locked, the order of
 * the graph, the replay of decision 15, another open run); the engine (the
 * lines of the packages against the report and the credential check, a
 * target changed since the plan, the journal written ahead, a qualified
 * close, a rest with its pair residual, the pair back to its snapshot, a run
 * on its way back running its steps of the way back only, the same run);
 * and what Codex round 1 found (A1 to A7, B1 to B9): the lock armed on
 * every request and read afresh, a delete across every post, the period a
 * close stores, the room for the way back, the phases in order, the
 * findings of the check kept over calls, a pending parent, the template
 * through the core way, the parts put back together, a deviating term part
 * left, the sample with its title and the check over calls, only steps that
 * wrote on the way back, the way back made under the lock of the store,
 * the package from one reading with its term names checked. GitHub Codex
 * round 1 on free#137: the state of a part from the read back, never from
 * what a call answered; the parts put back at one place (put_back()), the
 * row first, every part read again after; a target changed since the
 * report; the right to remove a key only this site has; a step back once,
 * also across runs of the way back; the key slashed as the values. Codex
 * round 6: ownership a mark of its own (own, own_after, own_target), set
 * where a call of the step's own changed the part (post other than pre),
 * never from the state of a part; decide() the one place that says whether
 * a part goes back (every clause, the boundary C of decision 18), the parts
 * decided afresh after the row went back (N1 to N4). The decision of
 * 07.11.2026 («A mit altem Wert»): any deviation within the step (another
 * hand, a refused or failed call, a read back other than written) ends the
 * step, nothing of the object is put back within the boundary or by the way
 * back, every part not as the backup is left with its value before (short,
 * never a credential, capped per answer), decide() leaves every part of a
 * deviated object and every part never read back; the turn within the
 * boundary, A2, the ownership of the default category on the way back and
 * the way back by the target of an interrupted step are gone. GitHub Codex
 * round 2 on free#137: the way back begins with all of its steps or not at
 * all (one transaction, also for a run made), the rights at the object asked
 * again right before a part goes back, the right to set the terms of every
 * taxonomy the step touches (by id, by slug, one only this site has), the
 * backup giving bytes that are no UTF-8 back as bytes; the mark of another
 * hand on a part the way back changed is gone (the halt decides). Codex
 * round 18: edit_post first for every part on the way back, the terms too;
 * the second read of the kind as it writes catches a hook of the rights
 * check that changes the part. GitHub Codex round 3: the way back of the
 * same run begins under the lock of the boundary and against the run as it
 * is under it; the time of a call raised where set_time_limit() takes and
 * the work derived from the limit, no write under one that does not carry
 * it; the retention breaks a tie of the close by the younger run. GitHub
 * Codex round 4: the abort under the lock and the run read again under it
 * before a step is begun; an interrupted run of the way back led on with
 * the token or closed as checked; the error log counted from its mark in
 * chunks. GitHub Codex round 5: a term_order other than 0 locks the post
 * and is part of the hash of the terms; the caches of phase 7 in parts.
 * GitHub Codex round 6: two meta keys the database compares alike lock the
 * post; the reservation counts the backups of this site's rows and the
 * writer holds the run to its booking. The decision of 07.11.2026 evening
 * (Variante A): one lock per call that can change a run (next, abort, the
 * begin and the continuation of a way back, closing as checked; busy
 * changes nothing), the run read and settled under it once (fresh(), the
 * one place of still()), a step the call began its own, the close of the
 * way back not beside a step of it; one way (b) for every interrupted run,
 * of either type, with the ways that go named. GitHub Codex round 7: a
 * term_order other than 0 on the staging post locks it as well; the
 * retention reads the plan of a run that is not closed only. GitHub Codex
 * round 8: the records of a run read back through the inverse of the
 * canon, bytes as bytes; a record that does not read back decides nothing.
 * GitHub Codex round 9: every checkpoint of the journal checked, the
 * boundary stopped before any further mutation where one is not saved,
 * the end of a step said where it is not saved.
 *
 * Written by tests/mutation/gen/lauf.py from the source; change the entries
 * there and run it again.
 *
 * Held by the unit suite (SyncRunTest) and, for what two WordPress sites
 * show, by the integration suite (SyncRunTest, SyncCodeRunTest, SyncMediaReplaceTest
 * for the page caches after files changed; the sites
 * running, AB_IT_ROOT set). Of the guards against a database that refuses
 * a read or a write (db_error()), listed are, where a test makes it refuse
 * a command through the filter query: the reading of the step or of the
 * run where a write asked for the own row changed no row (update_step(),
 * set_state()), the strict false of both conditional writes (an UPDATE
 * wpdb refuses before it is sent, without an error text) and the error of
 * the database in the answer of under_lock() where the lock is refused.
 * Not listed: the error text beside that false and the other guards of
 * db_error() at the reads and writes of the runs, the budget of a long
 * check over calls (a site with thousands of objects), the probe of a
 * published object and the PHP probe (a test replaces the probe, the real
 * request is the live probe), and the lock busy (a second request of the
 * same site holding the lock at that moment; the lock itself is held by its
 * own tests); GRENZEN-LAUF.md. The list binds the choice of the step or run
 * refusal in lock_lost(). AnswerWayTest checks that each refusal names a
 * way forward.
 *
 * @package AlphaBridge_MCP
 */

/*
 * The run of an entry: the test its expect names, alone, in the unit suite
 * or in the integration suite (-c; the sites running).
 */
$unit = static fn( string $class, string $test ): array => array( 'vendor/bin/phpunit', '--no-progress', '--filter', '/[^A-Za-z0-9_]' . $class . '::' . $test . '( |$)/' );
$it   = static fn( string $class, string $test ): array => array( 'vendor/bin/phpunit', '--no-progress', '-c', 'tests/integration/phpunit.xml.dist', '--filter', '/[^A-Za-z0-9_]' . $class . '::' . $test . '( |$)/' );

$pu = 'includes/sync/class-sync-push.php';
$rv = 'includes/sync/class-sync-revert.php';
$en = 'includes/sync/class-sync-engine.php';
$pw = 'includes/sync/class-sync-post-writer.php';
$gu = 'includes/sync/class-sync-guard.php';
$rs = 'includes/sync/class-sync-resources.php';
$ru = 'includes/sync/class-sync-run.php';
$sc = 'includes/sync/class-sync-schema.php';
$ts = 'includes/tools/class-tools-staging.php';
$g  = 'includes/class-staging-gate.php';
$dk = 'includes/sync/class-sync-db-kinds.php';
$bk = 'includes/sync/class-sync-backup.php';
$cn = 'includes/sync/class-sync-canon.php';
$sh = 'includes/sync/class-sync-shown.php';
$de = 'includes/sync/class-sync-decision.php';
$ro = 'includes/sync/class-sync-rows.php';
$gn = 'includes/sync/class-sync-gone.php';

return array(''')
for (id_, clause, file, search, replace, run, expect) in entries:
    out.append('\tarray(')
    out.append("\t\t'id'      => %s," % php_single(id_))
    out.append("\t\t'clause'  => %s," % php_single(clause))
    out.append("\t\t'file'    => %s," % FILEVAR[file])
    out.append("\t\t'search'  => %s," % php(search))
    out.append("\t\t'replace' => %s," % php(replace))
    suite, cls = RUNS[run]
    out.append("\t\t'run'     => $%s( %s, %s )," % (suite, php_single(cls), php_single(test_of(expect))))
    out.append("\t\t'expect'  => %s," % php_single(regex(expect)))
    out.append('\t),')
out.append(');')
open(os.path.join(ROOT, 'tests/mutation/lists/lauf.php'), 'w').write('\n'.join(out) + '\n')
print(len(entries), 'entries')
