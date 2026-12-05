#!/usr/bin/env python3
"""Writes tests/mutation/lists/inhalte.php: one entry per clause of Z8
branch 9 (heikel/z8-inhalte): the kind term (AB_MCP_Sync_Term_Writer, its
export, the lock of a boundary for terms), the field rule of the kind post
(decision 28), its slug, its sanitizers ahead, its featured image, the
locks of the canonical form (decisions 30, 31), and the engine that picks
the writer by the kind. The clauses of the kind term, its export and the
lock of a boundary for terms, and of the engine and the plan by it, left
with the kind (branch 4 of the move). Every search is checked to occur exactly once in
its file, and the test of its expect to be a method of the class its run
names, before the list is written; each entry runs that test only.

    python3 tests/mutation/gen/inhalte.py

Run it again after a change of these classes, then the list
(tests/mutation/run.php tests/mutation/lists/inhalte.php). Development
only: /tests ships with no release.
"""
import os
import re
import sys

ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__)))))
TW = 'includes/sync/class-sync-term-writer.php'
PW = 'includes/sync/class-sync-post-writer.php'
EN = 'includes/sync/class-sync-engine.php'
PU = 'includes/sync/class-sync-push.php'
GU = 'includes/sync/class-sync-guard.php'
DK = 'includes/sync/class-sync-db-kinds.php'
FILEVAR = {TW: '$tw', PW: '$pw', EN: '$en', PU: '$pu', GU: '$gu', DK: '$dk'}

RUNS = {
    'term': ('unit', 'SyncTermWriterTest'),
    'unit': ('unit', 'SyncRunTest'),
    'kinds': ('unit', 'SyncDbKindsTest'),
    'it': ('it', 'SyncContentTest'),
    'package': ('unit', 'SyncPackageTest'),
    'kindsx': ('unit', 'SyncKindsTest'),
}

entries = []


def e(id_, clause, file, search, replace, run, expect):
    if '' == replace:
        replace = '/* removed */' + ('\n' if search.endswith('\n') else '')
    entries.append(('inhalte/' + id_, clause, file, search, replace, run, expect))


# --------------------------------------------- the package of objects: status and B9
EX = 'includes/sync/class-sync-export.php'
IV = 'includes/sync/class-sync-inventory.php'
EXCL = 'includes/sync/class-sync-exclusions.php'
FILEVAR.update({EX: '$ex', IV: '$iv', EXCL: '$excl'})
P_STATUS = 'testAnObjectWithoutTheStatusOfTheInventoryIsNeverPackedAndOneNamedAsACredentialIsCounted'
e('export-status-given', 'make_objects(): every result of export() gets the status of the rule of the inventory', EX,
  "\t\t\t\t$object['status']                 = AB_MCP_Sync_Inventory::status_of( $object );\n", '', 'it', 'testAnObjectWithTheNameOfACredentialNeverLandsInAPackageOfObjects')
e('export-sort-no-status', 'sort(): an object without a status is withheld, never packed (fail closed)', EX,
  "\t\t\t$needs = null === $status ? 'status' : AB_MCP_Sync_Export_Rights::withheld( $object );", "\t\t\t$needs = AB_MCP_Sync_Export_Rights::withheld( $object );", 'package', P_STATUS)
e('export-line-no-status', 'line(): an object without a status is a held line, without hash and content', EX,
  "\t\tif ( null === $status || 'b9' === $status || array() !== $credentials['mixed']", "\t\tif ( 'b9' === $status || array() !== $credentials['mixed']", 'package', P_STATUS)
e('inventory-status-again', 'status_of(): a status given once (z8) holds again', IV,
  "\t\tif ( null === $status || 'core' === $status || 'z8' === $status ) {", "\t\tif ( null === $status || 'core' === $status ) {", 'package', P_STATUS)
e('inventory-status-kept', 'status_of(): b9, guarded, unreachable and unreadable as the kind named them', IV,
  "\t\treturn in_array( $status, array( 'b9', 'guarded', 'unreachable', 'unreadable' ), true ) ? $status : 'locked';", "\t\treturn 'locked';", 'package', P_STATUS)
e('exclusion-category-children', 'OPTIONS: the cache of the hierarchy of the categories is group B', EXCL,
  ", 'wp_force_deactivated_plugins', 'category_children' );", ", 'wp_force_deactivated_plugins' );", 'kindsx', 'testEachExcludedNameIsNeverTakenOver')

# --------------------------------------------- the engine, by the kind
e('engine-pending-terms', 'pending(): a new term is pending for the check of what refers to it (branch 9)', EN,
  "\t\t\tif ( null !== $space ) {\n\t\t\t\t$pending[ $space ][ (int) $one['staging_ref'] ] = true;", "\t\t\tif ( 'post' === $space ) {\n\t\t\t\t$pending[ $space ][ (int) $one['staging_ref'] ] = true;", 'unit', 'testTheEngineKnowsWhatItCreatesInBothSpacesAndNoStepWritesAKindWithoutAWriter')
e('engine-check-no-writer', 'check_item(): no step writes a kind without a writer', EN,
  "\t\tif ( null === $w ) {\n\t\t\t/* translators: %s: kind of the object, as the tools name it (post, term, …). */\n\t\t\treturn self::finding( $item, sprintf( ", "\t\tif ( false ) {\n\t\t\t/* translators: %s: kind of the object, as the tools name it (post, term, …). */\n\t\t\treturn self::finding( $item, sprintf( ", 'unit', 'testTheEngineKnowsWhatItCreatesInBothSpacesAndNoStepWritesAKindWithoutAWriter')

# --------------------------------------------- the plan
e('plan-item-kind', 'verdict(): the item carries the kind of the entry', PU,
  "\t\t\t\t'kind'        => (string) $entry['kind'],", "\t\t\t\t'kind'        => 'post',", 'unit', 'testWhichEntryOfAReportIsAStepLockedOrNothing')
e('plan-order-space', 'order(): a new term in the space of terms, a new post in the space of posts', PU,
  "\t\t\t\t$at[ ( in_array( $item['kind'], AB_MCP_Sync_Proposal::SPACES['term'], true ) ? 'term' : 'post' ) . \"\\0\" . $item['staging_ref'] ] = $n;", "\t\t\t\t$at[ 'post' . \"\\0\" . $item['staging_ref'] ] = $n;", 'unit', 'testTheOrderOfTheGraphPutsANewTermBeforeThePostThatIsFiledUnderIt')

# --------------------------------------------- the kind post, branch 9
P_RULE = 'testTheRuleOfThisVersionForMetaKeys'
P_LOCKS = 'testWhatTheEngineOfThePostDoesNotCarryToItsEndIsRefusedWithItsLock'
P_TYPES = 'testATypeTheTableLocksAndWhatTheCanonicalFormLocksAreRefusedWithTheirOwnLock'
P_FIELD = 'testTheFieldRuleAsksEveryOperationOfAKeyThatDiffersAndAPageBuilderKeyNeedsUnfilteredHtml'
P_DELETE = 'testRemovingAMetaKeyOnlyThisSiteHasNeedsTheRightToDeleteIt'
P_IMAGE = 'testTheFeaturedImageGoesThroughItsOwnApiToAnAttachmentWordPressShowsAsAnImage'
P_SLUG = 'testTheSlugIsWhatWordPressWouldStoreOrTheStepIsLocked'
e('post-type-lock', 'target_of(): a type the table locks (a changeset, decision 30) is refused with its own lock', PW,
  "\t\tif ( 'locked' === $answer['status'] ) {", "\t\tif ( false ) {", 'unit', P_TYPES)
e('post-line-lock', 'target_of(): what the canonical form of the staging object locks (a page builder, decision 31) is refused with that lock', PW,
  "\t\t$held = self::line_lock( $line );\n\t\tif ( null !== $held ) {", "\t\t$held = self::line_lock( $line );\n\t\tif ( false ) {", 'unit', P_TYPES)
e('post-line-lock-unread', 'line_lock(): a lock this version does not read refuses as well (fail closed)', PW,
  "\t\treturn array() === $locks ? null : self::locked( 'post:lock_unread', __( 'The object of the staging site carries a lock this version does not read.', 'alphabridge-mcp' ) );", "\t\treturn null;", 'unit', P_TYPES)
e('post-live-lock', 'live_rule(): what the canonical form of the post here locks is refused', PW,
  "\t\t$held = self::read_lock( self::live_read( (int) $live_id, $source ), __( 'The object is the post of this site.', 'alphabridge-mcp' ) );\n\t\tif ( null !== $held ) {", "\t\t$held = self::read_lock( self::live_read( (int) $live_id, $source ), __( 'The object is the post of this site.', 'alphabridge-mcp' ) );\n\t\tif ( false ) {", 'unit', P_TYPES)
e('post-target-skip', 'target_of(): what the comparison leaves out, and a credential, is no part of the target', PW,
  "\t\t\tif ( '' === $key || AB_MCP_Sync_Exclusions::post_meta( $key ) || AB_MCP_Sync_Credentials::names_credential( $key, $extra ) ) {", "\t\t\tif ( '' === $key ) {", 'unit', P_LOCKS)
e('post-thumbnail-pair', 'target_of(): the featured image by the pair of its attachment', PW,
  "\t\t\t\tif ( null === $mapped || isset( $meta[ $key ] ) ) {", "\t\t\t\tif ( false ) {", 'unit', P_LOCKS)
e('post-thumbnail-mapped', 'target_of(): the featured image written as the id of the attachment here', PW,
  "\t\t\t\t$meta[ $key ][] = (string) (int) $mapped;", "\t\t\t\t$meta[ $key ][] = $value;", 'unit', P_LOCKS)
e('post-roundtrip', 'meta_value(): a serialized value serialize() would not give back byte for byte is locked', PW,
  "\t\t\tif ( serialize( $read['value'] ) !== $text ) {", "\t\t\tif ( false ) {", 'unit', P_LOCKS)
e('post-new-protected', 'new_meta_allowed(): a protected key of a new post is answered at the object only', PW,
  "\t\tif ( is_protected_meta( $key, 'post' ) ) {\n\t\t\treturn false;", "\t\tif ( false ) {\n\t\t\treturn false;", 'unit', P_RULE)
e('post-new-auth', 'new_meta_allowed(): a key with an authorization filter of its own is answered at the object only', PW,
  "\t\treturn self::auth_follows_post( \"auth_post_meta_{$key}_for_{$type}\" ) && self::auth_follows_post( \"auth_post_meta_{$key}\" );", "\t\treturn true;", 'unit', P_RULE)
e('post-new-auth-subtype', 'new_meta_allowed(): also by the subtype (register_post_meta() with an auth_callback)', PW,
  "\t\treturn self::auth_follows_post( \"auth_post_meta_{$key}_for_{$type}\" ) && self::auth_follows_post( \"auth_post_meta_{$key}\" );", "\t\treturn self::auth_follows_post( \"auth_post_meta_{$key}\" );", 'unit', P_RULE)
e('post-differing-equal', 'differing(): a key equal on both sides is no part (decision 28)', PW,
  "\t\t\tif ( self::targets( $prepared, $key ) !== self::meta_values( $current, $key ) ) {", "\t\t\tif ( true ) {", 'unit', P_RULE)
e('post-differing-excluded', 'differing(): an excluded key and a credential are never written', PW,
  "\t\t\tif ( AB_MCP_Sync_Exclusions::post_meta( $key ) || AB_MCP_Sync_Credentials::names_credential( $key, $extra ) ) {\n\t\t\t\tcontinue;", "\t\t\tif ( false ) {\n\t\t\t\tcontinue;", 'unit', P_RULE)
e('post-meta-refused', 'precheck(): a key that differs and that map_meta_cap refuses locks the post (*:meta_without_rule)', PW,
  "\t\t\t\tif ( true !== $may ) {", "\t\t\t\tif ( false ) {", 'unit', P_DELETE)
e('post-meta-edit', 'meta_ops(): edit_post_meta where one row stays one row (update_metadata())', PW,
  "\t\t\treturn array( 'edit' );", "\t\t\treturn array();", 'unit', P_DELETE)
e('post-meta-add', 'meta_ops(): add_post_meta where values are to be stored', PW,
  "\t\tif ( array() !== $to ) {\n\t\t\t$ops[] = 'add';", "\t\tif ( false ) {\n\t\t\t$ops[] = 'add';", 'unit', P_FIELD)
e('post-builder-key', 'precheck(): a key of a page builder needs unfiltered_html', PW,
  "\t\t\tif ( null !== AB_MCP_Builders::markup_meta_refusal( $key ) ) {\n\t\t\t\t/* translators: %s: meta key. */\n\t\t\t\treturn self::rights(", "\t\t\tif ( false ) {\n\t\t\t\t/* translators: %s: meta key. */\n\t\t\t\treturn self::rights(", 'unit', P_FIELD)
e('post-sanitize-meta', 'precheck(): each written value through sanitize_meta() (decision 17)', PW,
  "\t\t\t\tif ( self::db_form( sanitize_meta( (string) $key, $value, 'post', $type ) ) !== self::stored_form( $value ) ) {", "\t\t\t\tif ( false ) {", 'unit', P_FIELD)
e('post-sanitizer-fields', 'precheck(): the other fields of the row through sanitize_post() as well', PW,
  "\t\t$fields    = array( 'post_title', 'post_content', 'post_excerpt', 'post_content_filtered', 'comment_status', 'ping_status', 'post_mime_type' );", "\t\t$fields    = array( 'post_title', 'post_content', 'post_excerpt', 'post_content_filtered' );", 'unit', P_FIELD)
e('post-spelled-template', 'precheck(): the template the row writes is asked for other spellings, equal or not', PW,
  "\t\t\t\t$spelled[] = '_wp_page_template';", '', 'unit', P_FIELD)
e('post-thumbnail-image', 'precheck(): the featured image names an attachment WordPress shows as an image', PW,
  "\t\t\tif ( 'attachment' !== AB_MCP_Sync_Rows::post_type_of( $image ) || '' === (string) wp_get_attachment_image( $image, 'thumbnail' ) ) {", "\t\t\tif ( false ) {", 'unit', P_IMAGE)
e('post-thumbnail-write', 'write_part(): the featured image through set_post_thumbnail()', PW,
  "\t\t\tif ( '_thumbnail_id' === $key ) {\n\t\t\t\t// No right of its own at the call", "\t\t\tif ( false ) {\n\t\t\t\t// No right of its own at the call", 'unit', P_IMAGE)
e('post-write-part-right', 'write_part(): the right of a key asked at the post right before the call; refused at a new post, the object stays as a rest', PW,
  "\t\t\t\t\treturn true === $may ? true : new WP_Error(\n\t\t\t\t\t\t'ab_mcp_sync_rights',\n\t\t\t\t\t\t/* translators: 1: meta key, 2: the capability of WordPress refused at the post (edit_post_meta, …). */\n\t\t\t\t\t\tsprintf( __( 'The meta %1$s of the post was not written", "\t\t\t\t\treturn true ? true : new WP_Error(\n\t\t\t\t\t\t'ab_mcp_sync_rights',\n\t\t\t\t\t\t/* translators: 1: meta key, 2: the capability of WordPress refused at the post (edit_post_meta, …). */\n\t\t\t\t\t\tsprintf( __( 'The meta %1$s of the post was not written", 'it', 'testANewPostWithAPlainKeyGoesAndOneWhoseRightTheNewPostRefusesStaysAsARest')
e('post-slug-pending', 'slug_refusal(): a pending post of an account that may not publish it loses its slug', PW,
  "\t\t\tif ( ! $may ) {", "\t\t\tif ( false ) {", 'unit', P_SLUG)
e('post-slug-empty', 'slug_refusal(): a published post without a slug gets one from its title', PW,
  "\t\t\treturn in_array( $status, $drafts, true ) ? null : self::locked( 'post:slug_collision', sprintf( __( 'The %s has no slug", "\t\t\treturn null ? null : self::locked( 'post:slug_collision', sprintf( __( 'The %s has no slug", 'unit', P_SLUG)
e('post-slug-sanitize', 'slug_refusal(): the slug as sanitize_title() makes it', PW,
  "\t\tif ( $made !== $slug ) {", "\t\tif ( false ) {", 'unit', P_SLUG)
e('post-slug-draft', 'slug_refusal(): WordPress keeps the slug of a draft as it is', PW,
  "\t\tif ( in_array( $status, $drafts, true ) ) {\n\t\t\t// WordPress keeps the slug of a draft as it is (wp_unique_post_slug()).", "\t\tif ( false ) {\n\t\t\t// WordPress keeps the slug of a draft as it is (wp_unique_post_slug()).", 'unit', P_SLUG)
e('post-slug-trashed', 'slug_refusal(): a post in the trash with the slug would be renamed (__trashed), a row of another post', PW,
  "\t\tif ( null === $trashed || 0 !== $trashed ) {", "\t\tif ( false ) {", 'it', 'testANewPageWhoseSlugAPostInTheTrashHoldsIsLockedBeforeAnythingIsWritten')
e('post-slug-unique', 'slug_refusal(): the slug WordPress would make unique (wp_unique_post_slug())', PW,
  "\t\tif ( (string) $unique !== $slug ) {", "\t\tif ( false ) {", 'unit', P_SLUG)
e('post-slug-check', 'precheck(): the slug rule is asked', PW,
  "\t\t\t$refusal = self::slug_refusal( $prepared, $live_id, is_array( $live ) ? (string) $live['post_name'] : null );\n\t\t\tif ( null !== $refusal ) {", "\t\t\t$refusal = self::slug_refusal( $prepared, $live_id, is_array( $live ) ? (string) $live['post_name'] : null );\n\t\t\tif ( false ) {", 'unit', P_SLUG)
e('post-journal-differing', 'journal_parts(): the meta parts of a post here are the keys that differ', PW,
  "\t\t$keys  = is_array( $current ) ? self::differing( $prepared, $current ) : array_keys( $prepared['meta'] );", "\t\t$keys  = array_keys( $prepared['meta'] );", 'it', 'testAPluginKeyEqualOnBothSidesStaysUntouchedAndOneThatDiffersWaitsForARuleOfTheSite')


# --------------------------------------------- Codex round 1 on branch 9
C_A1 = 'testAHookThatChangesAKeyEqualOnBothSidesWithTheRowDeviatesTheObjectAndTheWayBackLeavesIt'
e('engine-row-besides', 'write_parts(): what the row call changed besides the parts of the journal (a key equal on both sides) deviates the object before the next call (Codex round 1, A1)', EN,
  "\t\t\t\t\tif ( null !== $changed_besides ) {", "\t\t\t\t\tif ( false ) {", 'it', C_A1)
e('engine-row-besides-all', 'changed_besides(): every part read before and after the row call, planned or not (part_names())', EN,
  "\t\tforeach ( self::part_names( is_array( $before ) ? $before : array(), $after ) as $name ) {", "\t\tforeach ( array_keys( $journaled ) as $name ) {", 'it', C_A1)
C_A2P = 'testTheRightsOfAKeyOfSeveralRowsAreTheOperationsTheWriteMakes'
e('post-meta-ops-one-row', 'meta_ops(): edit alone only where one row stays one row; a key of several rows is removed and added anew (Codex round 1, A2)', PW,
  "\t\tif ( 1 === count( $to ) && 1 === count( $from ) ) {\n\t\t\treturn array( 'edit' );", "\t\tif ( array() !== $to && array() !== $from ) {\n\t\t\treturn array( 'edit' );", 'unit', C_A2P)
e('post-ops-right', 'ops_right(): the right of every operation asked through map_meta_cap', PW,
  "\t\t\tif ( ! current_user_can( $cap, (int) $live_id, $key ) ) {", "\t\t\tif ( false ) {", 'unit', C_A2P)
e('post-write-meta-ops', 'write_meta(): the operations of meta_ops(), no other (update_metadata() only where one row stays one)', PW,
  "\t\tif ( array( 'edit' ) === $ops ) {", "\t\tif ( array() !== $values && array() !== $current ) {", 'unit', C_A2P)
C_B3P = 'testASanitizerIsComparedByTheBytesWordPressWouldStore'
e('post-sanitize-bytes', 'precheck(): the sanitized value compared by the bytes WordPress would store, not as a PHP value (Codex round 1, B3)', PW,
  "\t\t\t\tif ( self::db_form( sanitize_meta( (string) $key, $value, 'post', $type ) ) !== self::stored_form( $value ) ) {", "\t\t\t\tif ( sanitize_meta( (string) $key, $value, 'post', $type ) !== $value ) {", 'unit', C_B3P)
e('db-form-bool', 'db_form(): a bool as $wpdb writes it (1 or empty)', PW,
  "\t\t\treturn $value ? '1' : '';", "\t\t\treturn null;", 'unit', C_B3P)
e('db-form-serialize', 'db_form(): maybe_serialize() first, as update_metadata() runs it', PW,
  "\t\t$value = maybe_serialize( $value );\n\t\tif ( is_bool( $value ) ) {", "\t\tif ( is_bool( $value ) ) {", 'unit', C_B3P)
RV = 'includes/sync/class-sync-revert.php'
FILEVAR.update({RV: '$rv'})
e('post-slug-trashed-draft', 'slug_refusal(): a post in the trash with the slug is renamed for a draft as well, so a draft asks it too (Codex round 1, C)', PW,
  "\t\t$trashed = self::trashed_holder( $slug, $id );\n\t\tif ( null === $trashed || 0 !== $trashed ) {", "\t\t$trashed = in_array( $status, $drafts, true ) ? 0 : self::trashed_holder( $slug, $id );\n\t\tif ( null === $trashed || 0 !== $trashed ) {", 'unit', P_SLUG)

# --------------------------------------------- the locks of the kind post after the decision on branch 9b
# Moved over with branch 9b (heikel/z8-vorlagen): post:engine_type is gone,
# the five core types are written (their clauses: tests/mutation/gen/vorlagen.py);
# these two hold what took the place of the lock in target_of().
e('post-type-branch-9b', 'target_of(): the five core types of branch 9b have a target since branch 9b (post:engine_type gone)', PW,
  "\t\tif ( ! in_array( $type, self::TYPES, true ) ) {\n\t\t\t// A type of another kind", "\t\tif ( ! in_array( $type, array( 'post', 'page' ), true ) ) {\n\t\t\t// A type of another kind", 'unit', P_LOCKS)
e('post-type-other-kind', 'target_of(): a type of another kind is never written by the engine of the kind post (post:other_kind)', PW,
  "\t\t\treturn self::locked( 'post:other_kind', sprintf( __( 'Post type %s.', 'alphabridge-mcp' ), $type ) );", "\t\t\treturn self::locked( 'post:lock_unread', sprintf( __( 'Post type %s.', 'alphabridge-mcp' ), $type ) );", 'unit', P_LOCKS)
e('post-status-trash', 'target_of(): the trash is a deletion, with the deletions (post:in_trash, Z8d)', PW,
  "$key = 'trash' === $status ? 'post:in_trash' :", "$key = 'trash' === $status ? 'post:status_rule' :", 'unit', P_LOCKS)
e('post-status-auto-draft', 'target_of(): an auto-draft is never taken over (post:auto_draft)', PW,
  "( 'auto-draft' === $status ? 'post:auto_draft' : 'post:status_rule' )", "( 'auto-draft' === $status ? 'post:status_rule' : 'post:status_rule' )", 'unit', P_LOCKS)
e('post-status-rule', 'target_of(): any other status waits for its field rule (post:status_rule, Z8d)', PW,
  "( 'auto-draft' === $status ? 'post:auto_draft' : 'post:status_rule' )", "( 'auto-draft' === $status ? 'post:auto_draft' : 'post:auto_draft' )", 'unit', P_LOCKS)
e('post-content-missing', 'target_of(): a package without the content of the object writes nothing (post:content_missing)', PW,
  "\t\t\treturn self::locked( 'post:content_missing', __( 'The package carries no content of the object (a row of it could not be read on the staging site).', 'alphabridge-mcp' ) );", "\t\t\treturn self::locked( 'post:lock_unread', __( 'The package carries no content of the object (a row of it could not be read on the staging site).', 'alphabridge-mcp' ) );", 'unit', P_LOCKS)
e('post-type-unregistered', 'precheck(): a post type this site does not register is locked before anything is written (post:type_unregistered)', PW,
  "\t\tif ( ! is_object( $pto ) || ! isset( $pto->cap ) ) {\n\t\t\t/* translators: %s: a post type. */\n\t\t\treturn self::locked( 'post:type_unregistered',", "\t\tif ( false ) {\n\t\t\t/* translators: %s: a post type. */\n\t\t\treturn self::locked( 'post:type_unregistered',", 'unit', P_LOCKS)
e('post-read-lock-unread', 'read_lock(): a lock of the post of this site this version does not read locks as well (post:lock_unread)', PW,
  "\t\treturn self::locked( 'post:lock_unread', sprintf( __( '%s It carries a lock this version does not read.', 'alphabridge-mcp' ), (string) $what ) );", "\t\treturn null;", 'unit', P_TYPES)
e('post-restore-markup', 'restore_right(): a key of a page builder goes back only with unfiltered_html, as forward (GitHub Codex round 1 on free#138, P2)', PW,
  "\t\t\tif ( null !== AB_MCP_Builders::markup_meta_refusal( $key ) ) {\n\t\t\t\t/* translators: %s: meta key. */\n\t\t\t\treturn sprintf( ", "\t\t\tif ( false ) {\n\t\t\t\t/* translators: %s: meta key. */\n\t\t\t\treturn sprintf( ", 'unit', 'testTheWayBackAsksTheRightsAtTheObjectAsTheForwardWriteDoesBeforeAPartGoesBack')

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
    return '/' + q(name) + '/'


out = []
out.append('''<?php
/**
 * The clauses of Z8 branch 9 (heikel/z8-inhalte): the kind term
 * (AB_MCP_Sync_Term_Writer: the taxonomies it owns, the locks of its
 * target, the parent by its pair or pending, the rights of a new term and
 * of a term here, its slug, its sanitizers, the rights per meta key, the
 * keys that differ, the row through the core, an id WordPress gave back,
 * the way back of its row, the lock of its boundary), its export, the
 * field rule of the kind post (decision 28: the keys that differ, the
 * operations per key through map_meta_cap, a new post's keys, the page
 * builder key, sanitize_meta(), the featured image through its own API),
 * its slug (what wp_insert_post() would store), the locks of the canonical
 * form on both sides (decisions 30, 31), and the engine and the plan by the
 * kind. The clauses of the kind term, its export and the lock of a boundary
 * for terms, and of the engine and the plan by it, left this list with the
 * kind (branch 4 of the move).
 *
 * Written by tests/mutation/gen/inhalte.py from the source; change the
 * entries there and run it again.
 *
 * Held by the unit suite (SyncRunTest, SyncDbKindsTest)
 * and, for what two WordPress sites show, by the integration suite
 * (SyncContentTest; the sites running, AB_IT_ROOT set). Not listed: the
 * texts of refusals (AnswerWayTest), the reads that fail (no test site
 * refuses a read), and what GRENZEN-INHALTE.md names as not listed.
 *
 * @package AlphaBridge_MCP
 */

$unit = static fn( string $class, string $test ): array => array( 'vendor/bin/phpunit', '--no-progress', '--filter', '/[^A-Za-z0-9_]' . $class . '::' . $test . '( |$)/' );
$it   = static fn( string $class, string $test ): array => array( 'vendor/bin/phpunit', '--no-progress', '-c', 'tests/integration/phpunit.xml.dist', '--filter', '/[^A-Za-z0-9_]' . $class . '::' . $test . '( |$)/' );

$tw = 'includes/sync/class-sync-term-writer.php';
$pw = 'includes/sync/class-sync-post-writer.php';
$en = 'includes/sync/class-sync-engine.php';
$pu = 'includes/sync/class-sync-push.php';
$gu = 'includes/sync/class-sync-guard.php';
$dk = 'includes/sync/class-sync-db-kinds.php';
$ex = 'includes/sync/class-sync-export.php';
$iv = 'includes/sync/class-sync-inventory.php';
$excl = 'includes/sync/class-sync-exclusions.php';
$rv = 'includes/sync/class-sync-revert.php';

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
open(os.path.join(ROOT, 'tests/mutation/lists/inhalte.php'), 'w').write('\n'.join(out) + '\n')
print(len(entries), 'entries')
