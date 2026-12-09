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
VAR = {DE: '$de', PU: '$pu', EN: '$en', ST: '$st', PS: '$ps', RV: '$rv', RU: '$ru'}
CLASSES = {'kind': ('unit', 'SyncCodeKindTest'), 'env': ('unit', 'SyncEnvTest'), 'run': ('unit', 'SyncRunTest'),
           'ops': ('unit', 'SyncCodeOpsTest'), 'coderun': ('it', 'SyncCodeRunTest'), 'store': ('it', 'ProtectedStoreTest'),
           'storeunit': ('unit', 'ProtectedStoreTest'), 'guard': ('unit', 'StoreRemoverGuardTest'), 'swapunit': ('unit', 'SyncCodeSwapTest'),
           'inputs': ('unit', 'StoreInputsTest')}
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
  "\t\t$waits = $swapped ? (", "\t\t$waits = false ? (", 'env', DIFFERS)
e('unit-new-create', 'unit_new(): a plugin or theme only on staging is made here by the swap (F5)', DE,
  "\t\treturn in_array( $kind, self::SWAPPED, true ) ? 'create' : 'locked';", "\t\treturn 'locked';", 'env', ONE)
e('unit-new-swapped-only', 'unit_new(): a unit of another kind only on staging stays locked', DE,
  "\t\treturn in_array( $kind, self::SWAPPED, true ) ? 'create' : 'locked';", "\t\treturn 'create';", 'env', ONE)

# ------------------------------------------- the plan: a unit of code is no step of the contents (E19, Z30)
VERDICT = 'testWhichEntryOfAReportIsAStepLockedOrNothing'
e('z30-unit-no-content-step', 'verdict(): a unit of code the swap takes over or makes is never an item of a run of the contents (Z30)', PU,
  "\t\tif ( 'environment' === $entry['kind'] && in_array( $action, array( 'take_over', 'create' ), true ) ) {", "\t\tif ( false ) {", 'run', VERDICT)

# Through the public way (B of the Codex round 1 on the code, finding 5): the
# confirmation whose packages cannot be bound leaves no run open.
ABORT = 'testARunWhosePackagesCannotBeBoundIsClosedAgainAtOnceAndNothingIsStagedOrWritten'
BOUND = "\t\t\tif ( is_wp_error( $bound ) ) {\n\t\t\t\t$closed = AB_MCP_Sync_Engine::abort( $run );"
e('push-bind-refused', 'begin(): a run whose packages cannot be bound is refused, never given as made (V20)', PU,
  BOUND, BOUND.replace('is_wp_error( $bound )', 'false'), 'coderun', ABORT)
e('push-bind-abort', 'begin(): a run whose packages cannot be bound is closed again as aborted at once, never left open (V20)', PU,
  BOUND, BOUND.replace('AB_MCP_Sync_Engine::abort( $run )', 'true'), 'coderun', ABORT)

PKG = 'testAUnitFromAPackageOfCodePassesTheCheckOfTheRunAndIsStagedFromIt'
WRIT = 'testAStepOfARunWhosePlanDoesNotReadBackIsJudgedAsNeitherCodeNorObject'
e('engine-written-plan', 'written(): a plan that does not read back judges a step as neither code nor object', EN,
  "\t\tif ( ! is_array( $run['plan'] ) ) {", "\t\tif ( false ) {", 'run', WRIT)
# Through the public way (B of the Codex round 1 on the code, finding 4): a
# plan of the code stored with the run that does not read.

# ------------------------------------------- K1a: Codex round 1 on the code, A3 and A2
A3T = 'testAStageThatIsNotTheOneOfItsGroupOrNotSignedFailsItsStepAndItsSwapIsSkipped'
A2T = 'testAReadyStageNotBoundToThisRunThisUnitAndItsStagingHashNeverMakesTheStepDone'
e('k1a-permanent-other', 'PERMANENT: the stage that is not the one of its group (A3)', ST,
  "\tconst PERMANENT = array( 'code:stage_other', 'code:unsigned', 'code:stage_foreign' );", "\tconst PERMANENT = array( 'code:unsigned', 'code:stage_foreign' );", 'coderun', A3T)
e('k1a-permanent-unsigned', 'PERMANENT: the unit not signed in the environment (A3)', ST,
  "\tconst PERMANENT = array( 'code:stage_other', 'code:unsigned', 'code:stage_foreign' );", "\tconst PERMANENT = array( 'code:stage_other', 'code:stage_foreign' );", 'coderun', A3T)
e('k1a-stage-other-code', 'complete(): the stage not of its group is a refusal of its own (A3)', ST,
  "\t\t\treturn self::refusal( 'code:stage_other', __( 'The stage named is not the one its group holds.", "\t\t\treturn self::refusal( 'code:stage_unknown', __( 'The stage named is not the one its group holds.", 'coderun', A3T)

# ------------------------------------------- K1b-1: Codex round 1 on the code, A1 (the paths of the backup read now)
A1T = 'testAPathAddedOrRemovedHereAfterTheReportLocksTheUnitAndTheTreeOfTheReportIsNamed'
UNREADT = 'testFilesOfTheUnitHereNotReadWholeLockTheUnitNeverAsNoPaths'
e('k1b-here-null', 'need(): a live unit not read whole has no paths here, null, never none (A1)', ST,
  "\t\t$here = null;\n\t\tif ( null !== $live ) {", "\t\t$here = array();\n\t\tif ( null !== $live ) {", 'coderun', UNREADT)
e('k1b-here-read', 'need(): the paths here are those of the live unit as read now (A1)', ST,
  "\t\t\t$here = array_column( $live['entries'], 0 );", "\t\t\t$here = array();", 'coderun', A1T)

# ------------------------------------------- K2: the binding held by the stage (A2, option A of Thomas 13.11. 14:22)
CHK = 'testAStageStillCheckingNotBoundToThisStepIsNeverWrittenAndTheStepFails'
ENT = 'testTheEntryOfTheGroupOfAStageNotReadLeavesTheStepPlannedNeverFailed'
NORM = 'testAnInactivePluginUpdatedOnStagingIsPlannedAloneStagedOverCallsAndReadyWithoutAChangeOfTheSite'
FOREIGN = "if ( $bound['run_id'] !== $entry['run_id'] || $bound['kind'] !== $state['unit']['kind'] || $bound['ref'] !== $state['unit']['ref'] || ! hash_equals( $bound['signed'], $state['signed'] ) ) {"
e('k2-permanent-foreign', 'PERMANENT: the stage not bound to the step (A2, K2)', ST,
  "\tconst PERMANENT = array( 'code:stage_other', 'code:unsigned', 'code:stage_foreign' );", "\tconst PERMANENT = array( 'code:stage_other', 'code:unsigned' );", 'coderun', CHK)
e('k2-complete-foreign', 'complete(): a stage not bound to the step is refused before anything is written (A2, K2)', ST,
  "\t\t$foreign = self::foreign( $gid, $state, $bound );\n\t\tif ( null !== $foreign ) {", "\t\t$foreign = self::foreign( $gid, $state, $bound );\n\t\tif ( false ) {", 'coderun', CHK)
e('k2-ready-foreign', 'ready(): ready only for the step the stage is bound to (A2, K2)', ST,
  "\t\treturn null === $foreign ? $state : null;", "\t\treturn $state;", 'coderun', NORM)
e('k2-entry-unread', 'foreign(): the entry of the group not read is not known, never foreign (A2, K2)', ST,
  "\t\tif ( is_wp_error( $entry ) ) {\n\t\t\treturn $entry;", "\t\tif ( false ) {\n\t\t\treturn $entry;", 'coderun', ENT)
e('k2-foreign-run', 'foreign(): the group bound to another run is not bound to the step (A2, K2)', ST,
  FOREIGN, FOREIGN.replace("$bound['run_id'] !== $entry['run_id'] || ", ''), 'coderun', CHK)
e('k2-foreign-kind', 'foreign(): the stage of another kind of unit is not bound to the step (A2, K2)', ST,
  FOREIGN, FOREIGN.replace("$bound['kind'] !== $state['unit']['kind'] || ", ''), 'coderun', CHK)
e('k2-foreign-ref', 'foreign(): the stage of another unit is not bound to the step (A2, K2)', ST,
  FOREIGN, FOREIGN.replace("$bound['ref'] !== $state['unit']['ref'] || ", ''), 'coderun', CHK)
e('k2-foreign-signed', 'foreign(): the stage of another version of the staging site is not bound to the step (A2, K2)', ST,
  FOREIGN, FOREIGN.replace(" || ! hash_equals( $bound['signed'], $state['signed'] )", ''), 'coderun', CHK)
SIDE = "\t\tif ( 'own' !== $read[0] || $gid !== $read[1]['gid'] ) {"
OTHER_ENTRY = 'testASidecarOfTheGroupOfAStageHoldingAnotherEntryLeavesTheStepPlannedAndTheStageUnwritten'
e('k2-store-entry-own', 'entry(): a sidecar not read whole or holding an entry of another area is the error of its own, never an entry (K2)', PS,
  SIDE, SIDE.replace("'own' !== $read[0] || ", ''), 'coderun', OTHER_ENTRY)
e('k2-store-entry-gid', 'entry(): a sidecar holding the entry of another group is the error of its own, never the entry of this one (K3, Codex confirmation on K2)', PS,
  SIDE, SIDE.replace(" || $gid !== $read[1]['gid']", ''), 'coderun', OTHER_ENTRY)

# ------------------------------------------- a group that group() does not give (K4, K4d)
NOGROUP = 'testAGroupWhoseSidecarOrFolderCannotBeReadIsRefusedByEveryCallWithOneTextThatClaimsNeitherGoneNorThere'
GRP = "\t\tif ( null === $entry || $gid !== $entry['gid'] ) {"
e('k4d-group-null', 'group(): a sidecar that gives no entry is no group, read without a warning (K4d)', PS,
  GRP, GRP.replace("null === $entry || ", ''), 'store', NOGROUP)
e('k4d-group-gid', 'group(): a sidecar that holds the entry of another group is not the entry of this one (K4d)', PS,
  GRP, GRP.replace(" || $gid !== $entry['gid']", ''), 'store', NOGROUP)
e('k4d-group-folder', 'group(): a group whose folder is not there is refused with the one reason of a group not given, not as unsafe (K4d)', PS,
  "? self::unsafe() : self::no_group();", "? self::unsafe() : self::unsafe();", 'store', NOGROUP)

# ------------------------------------------- 1a-4e: the clauses of a step of the code B1 of the Fable check 2 on d1e0c77 named
SAME = 'testAUnitThisSiteHasAsTheStagingSiteHasItAtItsStepIsDoneWithSameAndNothingIsStagedOrChanged'

e('h-g1-engine-counts', 'run_verify(): the check goes over the steps counts() takes for objects written, never every write step of a run of the code (G1 of GitHub Codex on #155)', EN,
  "\t\t\t$counts = self::code_counts( $run, $one );", "\t\t\t$counts = 'write' === $one['op'];", 'coderun', SAME)

REST = 'testAUnitNotReadWithinTheRestOfACallIsLeftToTheNextAndAFindingOnlyAsItsFirstWork'
CURSOR = 'testTheCheckOfARunReadsAUnitNotReadWithinTheRestOfACallInTheNextAndClosesDone'
e('h-g3-written', 'written(): a step of the code whose reading stopped is left to the next call, never taken as checked (Auflage c of the lead on G3)', EN,
  "return false === $found ? null : array(", "return false === $found ? array( 0, null ) : array(", 'ops', REST)
e('h-g3-cursor', 'run_verify(): a step not checked within the rest of the call keeps the cursor on it, uncounted, for the next call (Auflage c of the lead on G3)', EN,
  "\t\t\t\tif ( null === $seen ) {", "\t\t\t\tif ( $worked && $left() <= 0 ) {", 'coderun', CURSOR)
e('h-g3-code-satz', 'closing(): a run of the code closes with its own sentence, the units read whole, no sample (G3 of GitHub Codex on #155)', EN,
  "\t\tif ( is_array( $run['plan'] ) && array_key_exists( 'code', $run['plan'] ) ) {", "\t\tif ( false ) {", 'coderun', CURSOR)

SURE = 'testTheInstructionSendsOnlyASureStateToASectionAndNoCommandOfItMovesAnotherEntry'
e('b2-finish-checks-backup', 'guide(): the command of a swap back that stopped checks the inode of the backup before it moves anything, so another entry at its place is never moved to the target (Codex on 3014d8b, finding 2)', PS,
  '\t\t\t$finish = array( $inode( $back, $old ) );', '\t\t\t$finish = array();', 'coderun', SURE)

# ------------------------------------------- Teil D3b-1, point 0: the head of the instruction in a function of its own
HEAD = 'testTheHeadOfTheInstructionNamesForEachFormOfAMarkOnlyTheCasesItsCommandsCheck'
e('d3b-head-new-at-target', 'guide_head(): the case of the new version at the target only where the mark names a stage, so the head of a mark with the old version only sends no state to a case it cannot check (Codex on 3014d8b, finding 2; Teil D3b-1, point 0)', PS,
  "\t\t\tif ( null !== $new ) {\n\t\t\t\t/* translators: %s: the name of a section of this file (not translated). */\n\t\t\t\t$cases[] = sprintf( __( 'The new version is at the target, the old version is at the place of the backup",
  "\t\t\tif ( true ) {\n\t\t\t\t/* translators: %s: the name of a section of this file (not translated). */\n\t\t\t\t$cases[] = sprintf( __( 'The new version is at the target, the old version is at the place of the backup", 'storeunit', HEAD)

# ------------------------------------------- Teil E, section 1: the way back of a swap through the one entrance (Z22, Z20b, N12)
E_NO = 'testWithoutTheEntranceARunOfTheCodeIsNeitherPlannedBackNorRunBackNorLedOn'
e('e-ohne-eingang', 'Revert::code(): without the entrance a run of the code is refused, never planned, run back or led on as a run of the contents (N12; Teil E)', RV,
  "\t\tif ( null === self::$entrance ) {\n",
  "\t\tif ( null === self::$entrance ) {\n\t\t\treturn null;\n", 'coderun', E_NO)
e('e-run-revert', 'run_revert(): a step of the way back of a run of the code goes through the entrance before the boundary of the contents (Z22; Teil E)', EN,
  "\t\t$code = AB_MCP_Sync_Revert::code( 'revert', $run, $step );\n\t\tif ( null !== $code ) {",
  "\t\t$code = AB_MCP_Sync_Revert::code( 'revert', $run, $step );\n\t\tif ( false ) {", 'coderun', E_NO)
e('e-continuation', 'continuation(): a step of the way back of the code is shown and bound as its entrance gives it, and without it not led on (Z22; Teil E)', RV,
  "\t\t\tif ( null !== $code ) {\n\t\t\t\tif ( is_wp_error( $code ) ) {",
  "\t\t\tif ( false ) {\n\t\t\t\tif ( is_wp_error( $code ) ) {", 'coderun', E_NO)
e('e-plan-ungelesen', 'Revert::code(): a record of the run that wrote that does not read back, or a plan that is none, is refused, never taken for a run of the contents past the one entrance (N12, fail closed; skeptic E1, B4; through the one reader since the review before H)', RV,
  "\t\t\treturn is_wp_error( $took ) ? $took : null;\n",
  "\t\t\treturn is_wp_error( $took ) && 'ab_mcp_sync_run_unread' !== $took->get_error_code() ? $took : null;\n", 'coderun', 'testARunOfTheCodeWhosePlanDoesNotReadBackIsNeitherPlannedBackNorRunBackNorLedOn')

E_ON = 'testAPluginDeactivatedAfterItsSwapIsActivatedAgainByTheWayBackOnlyWithAccept'
E_WA = 'testARunOfTheCodeBrokenOffIsClosedAsCheckedOnlyWhereAVersionIsProvedAtTheTarget'
e('e-accept-eintrag', 'Revert::one(): accept of the plan reaches the entrance for its step, so its entry of the way back carries it (Teil E, section 2)', RV,
  "in_array( (int) $step['seq'], array_map( 'intval', (array) ( $a['accept'] ?? array() ) ), true )", 'false', 'coderun', E_ON)
e('e-weg-a-anschluss', 'close_checked_on(): a step of the code left begun goes through the one entrance of the way back before the run is closed as checked (way (a), N12; Teil E, section 2)', RU,
  "? AB_MCP_Sync_Revert::code( 'checked', $run, $step ) : null;", '? null : null;', 'coderun', E_WA)
e('e-weg-a-vor-schreiben', 'close_checked_on(): every step of the code left begun is asked before anything of the run is written, so a refusal leaves it interrupted with its steps as they were (way (a); Teil E, section 2)', RU,
  "\t\t\tif ( is_wp_error( $code ) || is_wp_error( $pair ) ) {\n\t\t\t\treturn is_wp_error( $code ) ? $code : $pair;\n\t\t\t}\n\t\t\t$pairs[ (int) $step['seq'] ] = $pair;\n\t\t}\n\t\tforeach ( $steps as $step ) {\n\t\t\tif ( 'begun' !== $step['state'] ) {\n\t\t\t\tcontinue;\n\t\t\t}\n",
  "\t\t\t$pairs[ (int) $step['seq'] ] = $pair;\n\t\t}\n\t\tforeach ( $steps as $step ) {\n\t\t\tif ( 'begun' !== $step['state'] ) {\n\t\t\t\tcontinue;\n\t\t\t}\n\t\t\tself::update_step( $run_id, (int) $step['seq'], array( 'state' => 'unclear' ), 'begun' );\n\t\t\t$code = AB_MCP_Sync_Revert::code( 'checked', $run, $step );\n\t\t\tif ( is_wp_error( $code ) ) {\n\t\t\t\treturn $code;\n\t\t\t}\n", 'coderun', E_WA)
e('e-weg-a-nur-begonnen', 'close_checked_on(): only a step left begun (or, B1 A3, one a former close left unclear) is asked, never a swap done long before (way (a); Teil E, section 2)', RU,
  "$open = 'begun' === $step['state'] || (", '$open = true || (', 'coderun', E_WA)
e('e-weg-a-nur-schreibschritte', 'close_checked_on(): only a write step or a step of the way back is asked, never one of the checks of the run (way (a); Teil E, section 2)', RU,
  "$code = $open && in_array( $step['op'], array( 'write', 'revert' ), true ) ?", "$code = $open ?", 'coderun', E_WA)
# K2 part 1 (B1 A3): a close tried again asks again.
A3_R1 = 'testWayATriedAgainAfterAFirstCloseThatClosedNoRunProvesItsStepAgain'
e('a3-erneut-gefragt', 'close_checked_on(): a step of the code that a former close of the run wrote unclear without closing it (its mark closed_checked_by, or its result not read back) is asked again, so a close tried again never closes the run on a proof it did not make anew (B1 A3)', RU,
  "|| ( 'unclear' === $step['state'] && (", '|| ( false && (', 'coderun', A3_R1,
  r'(?s)data set "closed_checked_by".*A3: the close tried again asks the step again and closes no run.*data set "unread".*A3: the close tried again asks the step again and closes no run')

# ------------------------------------------- Teil F, section 1: the wording without a licence (R1; skeptic E1, C3 and C5 at T1)
e('f-t1-marken', 'Revert::code(): the refusal without the entrance names the folder of the marks, where the instruction of a mark still open says how to put the old version back (Teil F, section 1; skeptic E1, C5)', RV,
  "$id, is_wp_error( $named ) ? 'the protected store' : $named['marks'] ) );", "$id, 'the protected store' ) );", 'coderun', E_NO)

# ------------------------------------------- the rest of B4: a step of the way back whose entry does not read back (decision of the lead)
E_EU = 'testAStepOfTheWayBackWhoseEntryDoesNotReadBackStillGoesThroughTheOneEntrance'
e('f-b4-rueckweg-lauf', 'Run::wrote() for Revert::code(): for a run of the way back of its own the run that wrote is the one its plan names (reverts), never what a step of it names or the run itself, so a step whose entry does not read back still goes through the one entrance (N12, fail closed; rest of B4)', RU,
  "\t\t$back = 'revert' === $run['type'] ? ( $run['plan']['reverts'][0] ?? null ) : null;",
  "\t\t$back = is_array( $step ) && is_array( $step['parts'] ) && isset( $step['parts']['forward_run'] ) ? (int) $step['parts']['forward_run'] : null;", 'coderun', E_EU)
e('f-b4-ohne-reverts', 'Run::wrote() for Revert::code(): a run of the way back whose plan names no run it takes back is not known and refused, never taken for a run of the contents (fail closed; rest of B4)', RU,
  " && ( $i > 0 || $id === (int) $of['run_id'] ) ) ) {", " && $i > 0 ) ) {", 'coderun', E_EU)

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

# ------------------------------------------- the reader of the way back (review before H, section 2) and C3 of the skeptic F2+G
e('l-art-rueckweg', 'Run::wrote() for Revert::code(): a run that wrote which is itself of the way back is not known and refused, never read as the run of the code (the reader, S1)', RU,
  " && ( $i > 0 || $id === (int) $of['run_id'] ) ) ) {", " && 0 === $i && $id === (int) $of['run_id'] ) ) {", 'coderun', E_EU)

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
       ' * SyncCodeSwapTest, StoreInputsTest) and the',
       ' * integration suite (SyncCodeRunTest, ProtectedStoreTest).', ' *',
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
