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
CK = 'includes/sync/class-sync-code-kind.php'
DE = 'includes/sync/class-sync-decision.php'
PU = 'includes/sync/class-sync-push.php'
CP = 'includes/sync/class-sync-code-plan.php'
CO = 'includes/sync/class-sync-code-ops.php'
CS = 'includes/sync/class-sync-code-swap.php'
EN = 'includes/sync/class-sync-engine.php'
ST = 'includes/sync/class-sync-code-stage.php'
PS = 'includes/class-protected-store.php'
RV = 'includes/sync/class-sync-revert.php'
RU = 'includes/sync/class-sync-run.php'
VAR = {CK: '$ck', DE: '$de', PU: '$pu', CP: '$cp', CO: '$co', CS: '$cs', EN: '$en', ST: '$st', PS: '$ps', RV: '$rv', RU: '$ru'}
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


# ------------------------------------------- the kind code and its rights (E10, Z26, Z38)
ENGINE = 'testTheEngineIsTheOneRegisteredUnderTheNameCodeAndMovesTheFilesOfAPluginAndOfATheme'
OTHER = 'testAnotherEngineUnderTheNameCodeIsNotTakenForTheKind'
CAPS = 'testEachOperationTakesTheCapabilitiesOfE10AndEachOneMissingRefuses'
SITE = 'testASiteThatLetsNoFilesBeChangedRefusesBeforeACapabilityAndOneThatWritesThemNotDirectlyAfterThem'
FORM = 'testAnOperationOrAUnitNotOfTheFormIsRefusedBeforeAnythingIsAsked'
e('kind-owns-both', 'responsibility(): the files of a plugin and of a theme, as the table gives them to the kind code (Z38)', CK,
  "\t\treturn array( 'part:plugin:files', 'part:theme:files' );", "\t\treturn array( 'part:plugin:files' );", 'kind', ENGINE)
e('kind-engine-held', 'engine(): only the engine of this class is the kind code, never another object registered under its name (Z38)', CK,
  "\t\treturn $held instanceof self ? $held : new WP_Error(", "\t\treturn true ? $held : new WP_Error(", 'kind', OTHER)
e('z26-form', 'rights(): an operation or a unit not of the form is refused before anything is asked (Z26)', CK,
  "\t\tif ( ! is_string( $op ) || ! isset( self::OPS[ $op ] ) || 2 !== count( $unit ) || ! in_array( $unit[0], self::UNITS, true ) || '' === $unit[1] ) {",
  "\t\tif ( ! is_string( $op ) || ! isset( self::OPS[ $op ] ) || 2 !== count( $unit ) || ! in_array( $unit[0], self::UNITS, true ) ) {", 'kind', FORM)
e('z26-file-mods', 'rights(): a site that lets no files be changed takes over no code (E10, F20)', CK,
  "\t\tif ( true !== $calls->mods_allowed() ) {", "\t\tif ( false ) {", 'kind', SITE)
e('z26-file-mods-unknown', 'rights(): whether files may be changed not known is not allowed (E10)', CK,
  "\t\tif ( true !== $calls->mods_allowed() ) {", "\t\tif ( false === $calls->mods_allowed() ) {", 'kind', SITE)
e('z26-direct', 'rights(): only the file system method direct, a method not named is not direct (E10)', CK,
  "\t\tif ( 'direct' !== $calls->method() ) {", "\t\tif ( false ) {", 'kind', SITE)
e('z26-each-cap', 'rights(): each capability of the operation is asked, and one missing refuses (E10)', CK,
  "\t\t\tif ( true !== $calls->can( $cap ) ) {", "\t\t\tif ( false ) {", 'kind', CAPS)
for (op, unit, caps, less) in (
        ('create', 'plugin', "array( 'install_plugins' )", 'array()'),
        ('create', 'theme', "array( 'install_themes' )", 'array()'),
        ('update', 'plugin', "array( 'upload_plugins', 'update_plugins' )", "array( 'upload_plugins' )"),
        ('update', 'theme', "array( 'upload_themes', 'update_themes' )", "array( 'update_themes' )"),
        ('edit', 'plugin', "array( 'upload_plugins', 'update_plugins', 'edit_plugins' )", "array( 'upload_plugins', 'update_plugins' )"),
        ('edit', 'theme', "array( 'upload_themes', 'update_themes', 'edit_themes' )", "array( 'upload_themes', 'update_themes' )")):
    pad = ' ' if 'theme' == unit else ''
    e('z26-caps-%s-%s' % (op, unit), 'OPS: the capabilities of %s of a %s (E10)' % (op, unit), CK,
      "\t\t\t'%s' %s=> %s,\n" % (unit, pad, caps) if False else "\t\t\t'%s'%s => %s," % (unit, ' ' if 'theme' == unit else '', caps),
      "\t\t\t'%s'%s => %s," % (unit, ' ' if 'theme' == unit else '', less), 'kind', CAPS)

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

# ------------------------------------------- the plan of a run of the code (Z8b branch 5, part 1)
ACC = 'testTheSwapOfCodeThatRunsIsPlannedOnlyWithItsNumberInAcceptAndTheTokenBindsIt'
RUNSU = 'testWhetherCodeRunsNotKnownLocksTheUnitWithAcceptOrWithoutAndAnInactivePluginNeedsNoRelease'
PREV = 'testThePreviewNamesEveryPathThatGoesIntoTheBackup'
MIX = 'testARunOfTheCodeHoldsNoStepOfTheContents'
BIND = 'testAPackageThatIsGoneBindsNothingAndTheBindingIsChecked'
ENTRYT = 'testAnEntryOfAUnitWhoseFieldsDoNotReadInTheirFormPlansNothing'
VERS = 'testTheVersionsOfATakeoverAreReadInTheirFormAndAVersionNotKnownOnEitherSideLocks'
PAIRT = 'testThePairOfATakeoverIsReadInItsFormAndAPairNotNamedSoLocksWithItsOwnReason'
GONE = 'testThePathsThatGoIntoTheBackupReadInTheirFormAndMoreIsNeverMadeUp'
e('plan-accept-releases', 'unit(): code that runs here is taken over only with its number in accept (Z24, Z41)', CP,
  "\t\tif ( $runs && ! $released ) {", "\t\tif ( false ) {", 'coderun', ACC)
e('plan-accept-chosen', 'of(): a number in accept is a unit chosen in select (Z41)', CP,
  "\t\t\tif ( ! isset( $units[ $n ] ) ) {", "\t\t\tif ( false ) {", 'coderun', ACC)
e('plan-accept-no-unit', 'of(): accept without a unit of code chosen is refused, never a plan of the contents (Z41)', CP,
  "\t\t\treturn array() === $selection['accept'] ? null : self::refused(", "\t\t\treturn true ? null : self::refused(", 'coderun', MIX)
for (id_, cond) in (('all', "$selection['all'] || "), ('others', "$others > 0 || "), ('choices', "array() !== $selection['choices'] || ")):
    e('plan-code-mix-' + id_, 'of(): a run of the code holds no step of the contents (E19, Z30): ' + id_, CP,
      "\t\tif ( $selection['all'] || $others > 0 || array() !== $selection['choices'] || array() !== $selection['as_draft'] ) {",
      "\t\tif ( " + "$selection['all'] || $others > 0 || array() !== $selection['choices'] || array() !== $selection['as_draft'] ) {".replace(cond, ''), 'coderun', MIX)
e('plan-code-mix-as-draft', 'of(): a run of the code holds no step of the contents (E19, Z30): as_draft', CP,
  "\t\tif ( $selection['all'] || $others > 0 || array() !== $selection['choices'] || array() !== $selection['as_draft'] ) {",
  "\t\tif ( $selection['all'] || $others > 0 || array() !== $selection['choices'] ) {", 'coderun', MIX)
e('plan-runs-unknown', 'unit(): whether code runs not known locks the unit, with accept or without (reading 3)', CP,
  "\t\tif ( null === $runs ) {", "\t\tif ( false ) {", 'coderun', RUNSU)
e('plan-paths-whole', 'unit(): the preview names every path that goes into the backup (reading 4, Z42)', CP,
  "\t\t\t\t\t'count' => count( $gone ),\n\t\t\t\t\t'paths' => $gone,", "\t\t\t\t\t'count' => count( $gone ),\n\t\t\t\t\t'paths' => array_slice( $gone, 0, 100 ),", 'coderun', PREV)
e('plan-paths-unknown', 'to_backup(): paths that go into the backup not known in the report lock the unit (code:paths_unknown)', CP,
  "\t\tif ( null === $said ) {", "\t\tif ( false ) {", 'coderun', 'testPathsThatGoIntoTheBackupNotKnownLockTheUnit')
e('plan-gone-more-form', 'gone(): more, where it is there, is a whole number of 1 or more', CP,
  "\t\t\tif ( ! is_int( $paths['more'] ) || $paths['more'] < 1 ) {", "\t\t\tif ( ! is_int( $paths['more'] ) || $paths['more'] < 0 ) {", 'ops', GONE)
e('plan-gone-whole', 'gone(): without more the list only_live of the entry is whole', CP,
  "\t\tif ( count( $gone ) !== $paths['only_live_count'] || array() !== array_filter(", "\t\tif ( array() !== array_filter(", 'ops', GONE)
e('plan-gone-paths', 'gone(): every path is a text that is not empty', CP,
  "\t\tif ( count( $gone ) !== $paths['only_live_count'] || array() !== array_filter(", "\t\tif ( count( $gone ) !== $paths['only_live_count'] || false && array() !== array_filter(", 'ops', GONE)
e('plan-version-same', 'version_op(): the same version on both sides is an edit, a version not known never (reading 2)', CP,
  "\t\t\tif ( 'same' === $order ) {", "\t\t\tif ( 'same' === $order || null === $order ) {", 'ops', VERS)
e('plan-version-newer', 'version_op(): a newer version on the staging site is an update', CP,
  "\t\t\tif ( 'newer' === $order ) {\n\t\t\t\treturn 'update';", "\t\t\tif ( 'newer' === $order ) {\n\t\t\t\treturn 'edit';", 'ops', VERS)
e('plan-version-downgrade', 'version_op(): an older version on the staging site locks (code:downgrade, E9)', CP,
  "\t\t\tif ( 'older' === $order ) {", "\t\t\tif ( false ) {", 'ops', VERS)
e('plan-entry-form', 'entry_of(): the fields of the entry that decide its step are read in their form', CP,
  "\t\t$read = AB_MCP_Shape::read( $entry, self::ENTRY );\n\t\tif ( null === $read ) {", "\t\t$read = AB_MCP_Shape::read( $entry, self::ENTRY );\n\t\tif ( false ) {", 'ops', ENTRYT)
e('plan-entry-swapped', 'ENTRY: only a plugin or a theme is a unit of the plan', CP,
  "\t\t\t\t'in'        => AB_MCP_Sync_Decision::SWAPPED,\n", '', 'ops', ENTRYT)
e('plan-pair-form', 'pair_of(): the pair an entry names is read in its form, its own reason where it is not', CP,
  "\t\t$read = AB_MCP_Shape::read( $entry, self::PAIR );\n\t\tif ( null === $read ) {", "\t\t$read = AB_MCP_Shape::read( $entry, self::PAIR );\n\t\tif ( false ) {", 'ops', PAIRT)
e('plan-pair-min', 'PAIR: a pair is a whole number of 1 or more', CP,
  "\t\t\t\t\t\t'min'    => 1,", "\t\t\t\t\t\t'min'    => 0,", 'ops', PAIRT)
e('plan-bind', 'bind(): each package of the plan is bound to the run, one not bound refuses (V20)', CP,
  "\t\t\tif ( true !== $bound ) {", "\t\t\tif ( false ) {", 'coderun', BIND)
# Through the public way (B of the Codex round 1 on the code, finding 5): the
# confirmation whose packages cannot be bound leaves no run open.
ABORT = 'testARunWhosePackagesCannotBeBoundIsClosedAgainAtOnceAndNothingIsStagedOrWritten'
BOUND = "\t\t\tif ( is_wp_error( $bound ) ) {\n\t\t\t\t$closed = AB_MCP_Sync_Engine::abort( $run );"
e('push-bind-refused', 'begin(): a run whose packages cannot be bound is refused, never given as made (V20)', PU,
  BOUND, BOUND.replace('is_wp_error( $bound )', 'false'), 'coderun', ABORT)
e('push-bind-abort', 'begin(): a run whose packages cannot be bound is closed again as aborted at once, never left open (V20)', PU,
  BOUND, BOUND.replace('AB_MCP_Sync_Engine::abort( $run )', 'true'), 'coderun', ABORT)

# ------------------------------------------- a step of the code in a run (Z8b branch 5, part 1)
INACT = 'testAnInactivePluginUpdatedOnStagingIsPlannedAloneStagedOverCallsAndReadyWithoutAChangeOfTheSite'
PKG = 'testAUnitFromAPackageOfCodePassesTheCheckOfTheRunAndIsStagedFromIt'
NOTREAD = 'testAStepOfTheCodeWhoseRunPlanOrJournalDoesNotReadInItsFormDoesNothing'
DL = 'testADownloadThatFailsFailsTheStageAndItsSwapIsSkipped'
ITEM = 'testTheUnitOfAStepComesFromThePlanOfItsRunByTheNumberOfTheStep'
WRIT = 'testAStepOfARunWhosePlanDoesNotReadBackIsJudgedAsNeitherCodeNorObject'
e('ops-item-seq', 'item(): the unit of the step by its number, never another (V18)', CO,
  "\t\t\t\tif ( $seq === $unit['seq'] ) {", "\t\t\t\tif ( true ) {", 'ops', ITEM)
e('ops-stage-first', 'stage(): a step without a journal stages, one with a journal checks', CO,
  "\t\tif ( null === $step['parts'] ) {", "\t\tif ( false ) {", 'coderun', INACT)
e('ops-stage-run-form', 'stage(): a run not of its form or a step with fields not read does nothing', CO,
  "\t\tif ( null === $run_id || ( isset( $step['unread'] ) && array() !== $step['unread'] ) ) {", "\t\tif ( false ) {", 'ops', 'testAStepOfARunNotOfItsFormOrWithFieldsNotReadStagesNothing')
e('ops-stage-failed', 'stage(): a stage that fails fails the step, its swap is skipped', CO,
  "\t\t\tif ( is_wp_error( $staged ) ) {\n\t\t\t\treturn self::not_staged(", "\t\t\tif ( false ) {\n\t\t\t\treturn self::not_staged(", 'coderun', DL)
e('ops-journal-form', 'stage(): a journal not of its form is not known, nothing is checked on it (V19)', CO,
  "\t\tif ( null === $journal || $journal['unit']['kind'] !== $unit['kind'] || $journal['unit']['ref'] !== $unit['ref'] ) {",
  "\t\tif ( null === $journal || $journal['unit']['kind'] !== $unit['kind'] ) {", 'coderun', NOTREAD)
e('ops-journal-known', 'stage(): a journal that does not read refuses, never a check on it', CO,
  "\t\tif ( null === $journal || $journal['unit']['kind'] !== $unit['kind'] || $journal['unit']['ref'] !== $unit['ref'] ) {",
  "\t\tif ( false ) {", 'coderun', NOTREAD)
e('ops-reading-5', 'stage(): a check that gave no state keeps the step planned and names the error and the way (reading 5)', CO,
  "\t\t\treturn self::not_checked( $seq, $state );", "\t\t\treturn $state;", 'coderun', NOTREAD)
e('ops-checking', 'stage(): a stage still checking says so and the step stays', CO,
  "\t\tif ( AB_MCP_Sync_Code_Stage::CHECKING === $checked['state'] ) {", "\t\tif ( false ) {", 'coderun', 'testAStageStillCheckingSaysSoAndTheStepStays')
e('ops-refused', 'stage(): a stage the check refused is not staged, its swap is skipped', CO,
  "\t\tif ( AB_MCP_Sync_Code_Stage::REFUSED === $checked['state'] ) {", "\t\tif ( false ) {", 'coderun', 'testAStageTheCheckRefusesIsNotStagedAndItsSwapIsSkipped')
e('engine-written-plan', 'written(): a plan that does not read back judges a step as neither code nor object', EN,
  "\t\tif ( ! is_array( $run['plan'] ) ) {", "\t\tif ( false ) {", 'run', WRIT)
# Through the public way (B of the Codex round 1 on the code, finding 4): a
# plan of the code stored with the run that does not read.

# ------------------------------------------- what runs here, three-valued (Z8b branch 5, part 1)
PLUG = 'testWhichPluginsRunIsReadFromTheRowOfActivePluginsAndARowNotReadIsNotKnown'
THEME = 'testWhichThemeRunsIsReadFromBothItsRowsAndASwitchInBetweenIsNotKnown'
ROW = "\t\tif ( ! is_array( $row ) || ! array_key_exists( 'value', $row ) || ! is_string( $row['value'] ) ) {"
# The search with the read of the row before it, as the list has it since part B of the rest (db2c43a).
ROWS = "\t\t$row = self::calls()->option( 'active_plugins' );\n\t\tif ( false === $row ) {\n\t\t\treturn array();\n\t\t}\n" + ROW
e('swap-plugins-row-key', 'active_plugins(): a row without its value is not known, never no plugin', CS,
  ROWS, ROWS.replace("! array_key_exists( 'value', $row ) || ", ''), 'ops', PLUG)
e('swap-plugins-row-text', 'active_plugins(): a value that is no text is not known, never cast to one', CS,
  ROWS, ROWS.replace(" || ! is_string( $row['value'] )", ''), 'ops', PLUG)
e('swap-plugins-form', 'active_plugins(): the row is read in the form of site.active_plugins', CS,
  "AB_MCP_Store_Inputs::read( 'site.active_plugins', $read['value'] )", "( is_array( $read['value'] ) ? $read['value'] : null )", 'ops', PLUG)
e('swap-mains-unknown', 'active_mains(): plugins not known are no main files known', CS,
  "\t\tif ( null === $active || ! is_string( $ref ) || '' === $ref ) {", "\t\tif ( ! is_string( $ref ) || '' === $ref ) {", 'ops', PLUG)
e('swap-runs-plugin', 'runs(): whether a plugin runs is not known where its main files are not', CS,
  "\t\t\treturn null === $mains ? null : array() !== $mains;", "\t\t\treturn array() !== $mains;", 'ops', PLUG)
for (id_, cond) in (('stylesheet', "null === $read['stylesheet'] || "), ('template', "null === $read['template'] || ")):
    e('swap-theme-' + id_, 'theme(): the theme not known where its row ' + id_ + ' is not read', CS,
      "\t\tif ( null === $read['stylesheet'] || null === $read['template'] || $read['again'] !== $read['stylesheet'] ) {",
      "\t\tif ( " + "null === $read['stylesheet'] || null === $read['template'] || $read['again'] !== $read['stylesheet'] ) {".replace(cond, ''), 'ops', THEME)
e('swap-theme-switch', 'theme(): a switch while the rows are read is not known', CS,
  "\t\tif ( null === $read['stylesheet'] || null === $read['template'] || $read['again'] !== $read['stylesheet'] ) {",
  "\t\tif ( null === $read['stylesheet'] || null === $read['template'] ) {", 'ops', THEME)
e('swap-runs-theme', 'runs(): whether a theme runs is not known where the theme is not', CS,
  "\t\treturn null === $theme ? null : ( $ref === $theme['stylesheet'] || $ref === $theme['template'] );",
  "\t\treturn null !== $theme && ( $ref === $theme['stylesheet'] || $ref === $theme['template'] );", 'ops', THEME)
e('swap-runs-parent', 'runs(): the parent of the theme that runs runs as well', CS,
  "\t\treturn null === $theme ? null : ( $ref === $theme['stylesheet'] || $ref === $theme['template'] );",
  "\t\treturn null === $theme ? null : ( $ref === $theme['stylesheet'] );", 'ops', THEME)

# ------------------------------------------- K1a: Codex round 1 on the code, A3 and A2
A3T = 'testAStageThatIsNotTheOneOfItsGroupOrNotSignedFailsItsStepAndItsSwapIsSkipped'
A2T = 'testAReadyStageNotBoundToThisRunThisUnitAndItsStagingHashNeverMakesTheStepDone'
e('k1a-permanent-ends', 'stage(): a refusal of the stage no later call changes ends the step failed (A3)', CO,
  "\t\t\tif ( in_array( $state->get_error_code(), AB_MCP_Sync_Code_Stage::PERMANENT, true ) ) {", "\t\t\tif ( false ) {", 'coderun', A3T)
e('k1a-permanent-other', 'PERMANENT: the stage that is not the one of its group (A3)', ST,
  "\tconst PERMANENT = array( 'code:stage_other', 'code:unsigned', 'code:stage_foreign' );", "\tconst PERMANENT = array( 'code:unsigned', 'code:stage_foreign' );", 'coderun', A3T)
e('k1a-permanent-unsigned', 'PERMANENT: the unit not signed in the environment (A3)', ST,
  "\tconst PERMANENT = array( 'code:stage_other', 'code:unsigned', 'code:stage_foreign' );", "\tconst PERMANENT = array( 'code:stage_other', 'code:stage_foreign' );", 'coderun', A3T)
e('k1a-stage-other-code', 'complete(): the stage not of its group is a refusal of its own (A3)', ST,
  "\t\t\treturn self::refusal( 'code:stage_other', __( 'The stage named is not the one its group holds.", "\t\t\treturn self::refusal( 'code:stage_unknown', __( 'The stage named is not the one its group holds.", 'coderun', A3T)
e('k1a-bind-label-known', 'bind(): a package without its group is not bound and refuses (V20)', CP,
  "\t\t\tif ( array_key_exists( $label, $by_label ) ) {", "\t\t\tif ( true ) {", 'coderun', BIND)

# ------------------------------------------- K1b-1: Codex round 1 on the code, A1 (the paths of the backup read now)
A1T = 'testAPathAddedOrRemovedHereAfterTheReportLocksTheUnitAndTheTreeOfTheReportIsNamed'
UNREADT = 'testFilesOfTheUnitHereNotReadWholeLockTheUnitNeverAsNoPaths'
TOB = 'testThePathsThatGoIntoTheBackupAreReadNowAndNamedOnlyWhereTheyAreThoseOfTheReport'
e('k1b-locks', 'unit(): paths of the backup not known, not read or not those of the report lock the unit (A1)', CP,
  "\t\tif ( is_wp_error( $gone ) ) {\n\t\t\treturn $lock( $gone->get_error_message() );", "\t\tif ( false ) {\n\t\t\treturn $lock( $gone->get_error_message() );", 'coderun', A1T)
e('k1b-unread', 'to_backup(): the files of the unit here not read whole lock the unit, never no paths (code:paths_unread, A1)', CP,
  "\t\tif ( null === $here ) {", "\t\tif ( false ) {", 'ops', TOB)
e('k1b-changed', 'to_backup(): paths here that are not those of the report lock the unit (code:paths_changed, A1)', CP,
  "\t\tif ( $now !== $then ) {", "\t\tif ( false ) {", 'coderun', A1T)
e('k1b-signed-lacks', 'to_backup(): only a path whose name the signed manifest lacks goes into the backup (A1)', CP,
  "\t\t\tif ( ! isset( $there[ AB_MCP_Sync_Env::hashed( $path ) ] ) ) {", "\t\t\tif ( true ) {", 'ops', TOB)
e('k1b-here-key', 'to_backup(): a path read here is compared by its SHA-256 (A1)', CP,
  "\t\t\t\t$now[ AB_MCP_Sync_Env::hashed( $path ) ] = true;", "\t\t\t\t$now[ $path ] = true;", 'ops', TOB)
e('k1b-here-hash-name', 'to_backup(): a path read here is hashed even where its name is of the form of a hash, as the report names it (A1)', CP,
  "\t\t\t\t$now[ AB_MCP_Sync_Env::hashed( $path ) ] = true;", "\t\t\t\t$now[ self::name_key( $path ) ] = true;", 'ops', TOB)
e('k1b-there-hash-name', 'to_backup(): a path read here whose name is of the form of a hash is found in the signed manifest by its SHA-256 (A1)', CP,
  "\t\t\tif ( ! isset( $there[ AB_MCP_Sync_Env::hashed( $path ) ] ) ) {", "\t\t\tif ( ! isset( $there[ self::name_key( $path ) ] ) ) {", 'ops', TOB)
e('k1b-sort-now', 'to_backup(): the paths read here compared in the order of their names, not of the reading (A1)', CP,
  "\t\tksort( $now, SORT_STRING );\n", '', 'ops', TOB)
e('k1b-sort-then', 'to_backup(): the paths of the report compared in the order of their names, not of the report (A1)', CP,
  "\t\tksort( $then, SORT_STRING );\n", '', 'ops', TOB)
e('k1b-named-said', 'to_backup(): the paths read now and those of the report alike are named in the preview (A1, Z42)', CP,
  "\t\treturn $said;\n\t}", "\t\treturn array();\n\t}", 'coderun', A1T)
e('k1b-key-hashed', 'name_key(): a name of the form of a hash is its own key, a name a rule holds (A1)', CP,
  "\t\tif ( 1 === preg_match( AB_MCP_Sync_Env::HASHED, $name ) ) {", "\t\tif ( false ) {", 'ops', TOB)
e('k1b-key-other', 'name_key(): another name is compared by its SHA-256 (A1)', CP,
  "\t\treturn AB_MCP_Sync_Env::hashed( $name );", "\t\treturn $name;", 'ops', TOB)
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
e('k2-ops-bound-run', 'stage(): the step expects its stage bound to its own run (A2, K2)', CO,
  "\t\t\t'run_id' => $run_id,\n\t\t\t'kind'   => $unit['kind'],", "\t\t\t'run_id' => $run_id + 1,\n\t\t\t'kind'   => $unit['kind'],", 'coderun', NORM)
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
MOVED = 'testAStepAnotherCallMovedBetweenItsReadingAndItsWritingIsNeverWrittenOver'
ENDED = 'testAStepCheckedWhileAnotherCallEndsItIsNeverWrittenOverAsDone'
CHECKED = 'testTheAnswerOfTheCheckOfAStageIsTakenOnlyInItsFormAndReadyOnlyWithoutARefusal'
e('ops-same-done', 'stage(): a unit this site has as the staging site has it is done with same, nothing staged (Fable check 2, B1)', CO,
  "\t\t\tif ( array_key_exists( 'same', $staged ) ) {", "\t\t\tif ( false ) {", 'coderun', SAME)
e('ops-checked-ready', 'checked(): ready only without a refusal, refused only with one (Fable check 2, B1)', CO,
  "\t\tif ( ( AB_MCP_Sync_Code_Stage::REFUSED === $state['state'] ) !== ( null !== $refusal ) ) {", "\t\tif ( false ) {", 'ops', CHECKED)
e('ops-journal-planned', 'stage(): the journal of a stage is saved only on the step still planned, never over another call (Fable check 2, B1)', CO,
  "array( 'parts' => $journal ), 'planned' );", "array( 'parts' => $journal ), null );", 'coderun', MOVED)
e('ops-ended-planned', 'ended(): a step ends only from planned, never over the state another call wrote (Fable check 2, B1)', CO,
  "array( 'state' => $state, 'result' => $result ), 'planned', $own_row );", "array( 'state' => $state, 'result' => $result ), null, $own_row );", 'coderun', ENDED)
# Through the seam of the stage (B1 of the Codex check of 75d6a84): web_ready() gives back the answer stage() passes on.
e('ops-journal-checked', 'stage(): only a journal that reads back in its form is saved, an answer of the stage not of it fails the step (Fable check 2, B1)', CO,
  "\t\t\tif ( null === self::staged( $journal ) ) {", "\t\t\tif ( false ) {", 'coderun', 'testAStageWhoseAnswerDoesNotReadAsAJournalFailsTheStepAndSavesNoJournal')

# ------------------------------------------- part H: G1 of GitHub Codex on #155 (a stage done with same: its swap skipped, the run closes)
NOTSAME = 'testAStageDoneWithoutTheSameOfThisUnitStillRefusesItsSwap'
COUNTS = 'testTheCheckOfARunTakesNoStageDoneAndNoSwapSkippedAsTheSameForAnObject'
e('h-g1-same', 'run(): a swap whose stage step found the unit the same is skipped as nothing to swap, never refused for a journal it cannot have (G1 of GitHub Codex on #155)', CO,
  "\t\tif ( self::same( $run_id, $step, $item['unit'] ) ) {", "\t\tif ( false ) {", 'coderun', SAME)
e('h-g1-same-strict', 'same(): only a result same strictly true is the same, never a value that reads as true (G1 of GitHub Codex on #155)', CO,
  "&& true === ( $stage['result']['same'] ?? null )", "&& ! empty( $stage['result']['same'] )", 'coderun', NOTSAME)
e('h-g1-same-unit', 'same(): only the same of this very unit, of its kind and name, skips its swap (G1 of GitHub Codex on #155)', CO,
  " && array( 'kind' => $unit['kind'], 'ref' => $unit['ref'] ) === ( $stage['result']['staged'] ?? null );", ';', 'coderun', NOTSAME)
e('h-g1-same-journal', 'same(): a stage step with a journal is no stage that found the unit the same (G1 of GitHub Codex on #155)', CO,
  " && null === $stage['parts'] && is_array( $stage['result'] )", " && is_array( $stage['result'] )", 'coderun', NOTSAME)
e('h-g1-counts-skipped', 'counts(): a swap skipped as the same is no object written, so it is no finding of the check (G1 of GitHub Codex on #155)', CO,
  "\t\treturn ! ( 'skipped' === $step['state'] && is_array( $step['result'] ) && true === ( $step['result']['same'] ?? null ) );", "\t\treturn true;", 'ops', COUNTS)
e('h-g1-counts-stage', 'counts(): a stage done changed nothing of the site and is no object written (Fable check 2, C4; G1 of GitHub Codex on #155)', CO,
  "\t\t\treturn 'done' !== $step['state'];", "\t\t\treturn true;", 'ops', COUNTS)
e('h-g1-engine-counts', 'run_verify(): the check goes over the steps counts() takes for objects written, never every write step of a run of the code (G1 of GitHub Codex on #155)', EN,
  "\t\t\tif ( self::code_counts( $run, $one ) ) {", "\t\t\tif ( 'write' === $one['op'] ) {", 'coderun', SAME)

# Part H: G2 of GitHub Codex on #155 (a group of the backups for each swap)
e('h-g2-group', 'plan_of(): each swap puts the old version into a group of the backups of its own, bound to the run, so a plugin and a theme of one name never meet at one place (G2 of GitHub Codex on #155)', CS,
  "AB_MCP_Protected_Store::open( 'backups', array( 'run_id' => $in['run_id'], 'label' => 'swap-' . $in['run_id'] . '-' . $in['unit']['seq'] ) );",
  "AB_MCP_Sync_Backup::group( $in['run_id'] );", 'coderun', 'testAPluginAndAThemeOfTheSameNameAreSwappedInOneRunEachIntoABackupOfItsOwnAndBothGoBack')

# Part H: G3 of GitHub Codex on #155 (the check of a run reads each unit swapped) with Auflage c of the lead (23:26)
CONF = 'testTheCheckOfARunConfirmsASwapDoneOnlyWhereItsUnitReadsWholeAsTheVersionItWrote'
REST = 'testAUnitNotReadWithinTheRestOfACallIsLeftToTheNextAndAFindingOnlyAsItsFirstWork'
CURSOR = 'testTheCheckOfARunReadsAUnitNotReadWithinTheRestOfACallInTheNextAndClosesDone'
e('h-g3-journal', 'finding(): a swap whose journal does not read is a finding of its own, its target never judged (G3 of GitHub Codex on #155)', CO,
  "\t\tif ( null === $journal ) {\n\t\t\t/* translators: 1: step number,", "\t\tif ( false ) {\n\t\t\t/* translators: 1: step number,", 'ops', CONF)
e('h-g3-hash', 'finding(): a unit is confirmed only against the new version of its journal, never the old one (G3 of GitHub Codex on #155)', CO,
  "hash_equals( $journal['new']['hash'], $read['hash'] )", "hash_equals( $journal['old']['hash'], $read['hash'] )", 'ops', CONF)
e('h-g3-deadline', 'finding(): a reading that is not the first work of its call ends with the rest of the call (Auflage c of the lead on G3)', CO,
  "null === $until ? AB_MCP_Sync_Code_Swap::until() : $until,", "null === $until ? AB_MCP_Sync_Code_Swap::until() : $until + 3600,", 'ops', REST)
e('h-g3-full', 'finding(): the first work of a call has the time of a whole call from now, as the swap had (AB_MCP_Sync_Code_Swap::until(); Auflage c of the lead on G3)', CO,
  "null === $until ? AB_MCP_Sync_Code_Swap::until() : $until,", "null === $until ? 1015.0 : $until,", 'ops', REST)
e('h-g3-first', 'finding(): the first work of a call that does not end in time is too large, a finding, never stopped for the next call (Auflage c of the lead on G3)', CO,
  ", null === $until, $unit['kind'] );", ", false, $unit['kind'] );", 'coderun', 'testAUnitNotReadWholeAsTheFirstWorkOfACallIsOneFindingAndTheNextIsReadAfterIt')
e('h-g3-stopped', 'finding(): a reading stopped by the end of the rest of the call is no finding (Auflage c of the lead on G3)', CO,
  "\t\tif ( true === $read['stopped'] ) {", "\t\tif ( false ) {", 'ops', REST)
e('h-g3-written', 'written(): a step of the code whose reading stopped is left to the next call, never taken as checked (Auflage c of the lead on G3)', EN,
  "return false === $found ? null : array(", "return false === $found ? array( 0, null ) : array(", 'ops', REST)
e('h-g3-cursor', 'run_verify(): a step not checked within the rest of the call keeps the cursor on it, uncounted, for the next call (Auflage c of the lead on G3)', EN,
  "\t\t\t\tif ( null === $seen ) {", "\t\t\t\tif ( $worked && $left() <= 0 ) {", 'coderun', CURSOR)
e('h-g3-code-satz', 'closing(): a run of the code closes with its own sentence, the units read whole, no sample (G3 of GitHub Codex on #155)', EN,
  "\t\tif ( is_array( $run['plan'] ) && array_key_exists( 'code', $run['plan'] ) ) {", "\t\tif ( false ) {", 'coderun', CURSOR)

# The Behebung of part D1 after the Codex round on 2b28314: the new decision points of findings 2, 3 and 4 (T6);
# round 2 (the lead after the Codex round on de8caba): the rename without a reservation and the backup proved only by in_backup().
RIGHTS = 'testANewVersionThatCannotTakeTheRightsOfTheSiteIsNotSwappedAndItsStepStaysPlanned'
PLACES = 'testASwapRenamesOnlyOntoAFreePlaceAndReplacesNothingAnotherProcessPutThere'
AFTER = 'testAfterTheRenamesAStepNotProvedIsUnclearAndItsAnswerSaysWhatIsProved'
e('d1b-rights-read-back', 'given_rights(): the rights of the site count only where they read back as set, never as set by the answer of chmod() alone (Codex D1, finding 2)', CS,
  "\t\t\t$ok    = $ok && is_array( $back ) && isset( $back['mode'] ) && is_int( $back['mode'] ) && ( $back['mode'] & 07777 ) === $want[ $form ];", "\t\t\t$ok    = $ok;", 'coderun', RIGHTS)
e('d1c-move-free', 'move(): a rename goes only to a place that is free (lstat()), never onto a folder another process put there, also an empty one (Z16; the lead after Codex D1, round 2: no reservation)', CS,
  "\t\treturn false === self::calls()->lstat( $to ) && true === self::calls()->rename( $from, $to );", "\t\treturn true === self::calls()->rename( $from, $to );", 'coderun', PLACES)
e('d1b-listing-whole', 'php_paths(): an entry not read or neither a folder nor a file makes the listing not whole, never left out (Codex D1, finding 4)', CS,
  "\t\t\t\t\treturn null; // Not read, or neither a folder nor a plain file: the listing is not whole.", "\t\t\t\t\tcontinue;", 'coderun', AFTER)

# Part D2a of the rest: the proof of the backup within the time of the call (the lead, 16.11. 03:18; with option B asked only in close()).
e('d2a-proof-in-time', 'in_backup(): the backup counts as proved only where its tree read back within the time of the call (its deadline), never after it; close() ends no mark on a backup read after it', CS,
  "\t\t$tree = null !== $at && array( $old['form'], $old['dev'], $old['ino'] ) === array( $at['form'], $at['dev'], $at['ino'] ) ? AB_MCP_Protected_Store::tree( 'backups', $old['gid'], $old['name'], $old['hash'], AB_MCP_Sync_Deadline::at( $until ) ) : null;", "\t\t$tree = null !== $at && array( $old['form'], $old['dev'], $old['ino'] ) === array( $at['form'], $at['dev'], $at['ino'] ) ? AB_MCP_Protected_Store::tree( 'backups', $old['gid'], $old['name'], $old['hash'] ) : null;", 'coderun', AFTER)

# The rest of part D2a: the note of the replacement last, the end not written and close() without its proof (the lead, 16.11. 03:57).
F36 = 'testASwapWhoseJournalOrBackupCannotBeWrittenMovesNothingAndItsStepStaysPlanned'
MARK = 'testAMarkThatCannotBeWrittenMovesNothingAndTheAnswerNamesAMarkLeftInPart'
NOTE = 'testANoteOfTheReplacementNotReadBackMovesNothingAndClosesTheMarkOnTheOldVersion'
END = 'testASwapWhoseEndCannotBeWrittenSaysItIsSwappedAndTheNextCallChangesNothing'
NOTED = "\t\tself::noted( $unit['kind'], $unit['ref'], $since );\n"
e('d2a-note-after-journal', 'rename_marked(): the note of the replacement only after the journal of the step is written and read back, never before it (the lead on D2a, 16.11. 03:57)', CS,
  '\t\t$begun   = self::begun( $in, $journal );', NOTED + '\t\t$begun   = self::begun( $in, $journal );', 'coderun', F36)
e('d2a-note-after-mark', 'rename_marked(): the note of the replacement only after the mark of the swap is written, never before it (the lead on D2a, 16.11. 03:57)', CS,
  '\t\t$mark           = self::calls()->put_mark( self::mark_of( $in, $plan ) );', NOTED + '\t\t$mark           = self::calls()->put_mark( self::mark_of( $in, $plan ) );', 'coderun', MARK)
e('d2a-note-stops', 'rename_marked(): a note of the replacement that did not read back stops the swap before its first rename', CS,
  '\t\tif ( true !== $noted ) {', '\t\tif ( false ) {', 'coderun', NOTE)
e('d2a-close-proved', 'close(): the mark closes and the file undo points go only where the version at the target (and, for a swap, the old one in the backup) is proved (Z20a; D2a 5)', CS,
  '\t\tif ( true !== $proved ) {', '\t\tif ( false ) {', 'coderun', AFTER)
e('d2a-end-recorded', 'ended(): a step is answered as ended only where its end is recorded; else the refusal says that its end could not be recorded (D2a 5, the lead on D2a, 16.11. 03:57, way a; option B: no state of the step claimed)', CS,
  '\t\tif ( true !== $saved ) {', '\t\tif ( false ) {', 'coderun', END)
e('d2b-clock-first', 'rename_marked(): a clock of the run that gives no time refuses the swap before its journal, nothing written (D2b 1)', CS,
  '\t\tif ( null === $since ) {\n\t\t\treturn array( \'why\' => AB_MCP_Sync_Run::clock_unknown() ) + $out;', '\t\tif ( false ) {\n\t\t\treturn array( \'why\' => AB_MCP_Sync_Run::clock_unknown() ) + $out;', 'coderun', 'testAClockThatGivesNoTimeBeforeTheFirstWriteOfTheSwapRefusesItBeforeAnythingIsWritten')
e('d4-clock-before-writes', 'swapped(): a clock of the run that gives no time refuses the swap before the group of the backups and the rights of the stage, nothing in the protected store (Codex D4, finding 4)', CS,
  '\t\tif ( null === AB_MCP_Sync_Run::now() ) {\n\t\t\treturn AB_MCP_Sync_Run::clock_unknown();', '\t\tif ( false ) {\n\t\t\treturn AB_MCP_Sync_Run::clock_unknown();', 'coderun', 'testAClockThatGivesNoTimeBeforeTheFirstWriteOfTheSwapRefusesItBeforeAnythingIsWritten')
e('d3a-rights-in-time', 'given_rights(): an entry takes the rights only while the time of the call is not over; past it the swap is refused with code:rights before the target (D3a 1)', CS,
  'null !== $now && $now <= $in[\'until\'] && true === self::calls()->chmod( $path, $want[ $form ] );', 'null !== $now && true === self::calls()->chmod( $path, $want[ $form ] );', 'coderun', 'testTheTimeOfTheCallRunningOutDuringOrRightAfterTheRightsRefusesTheSwapBeforeTheTarget')
e('d3a-time-after-rights', 'swapped(): the time kept for the swap, asked again right after the rights, refuses it with code:means before the journal where it is not left (D3a 1)', CS,
  '$prepared[\'took\'] );\n\t\tif ( is_wp_error( $left ) ) {', '$prepared[\'took\'] );\n\t\tif ( false ) {', 'coderun', 'testTheTimeOfTheCallRunningOutDuringOrRightAfterTheRightsRefusesTheSwapBeforeTheTarget')
e('d3a-rights-e10', 'run(): the rights of E10 for the operation of the unit (an edit takes edit_plugins, which DISALLOW_FILE_EDIT takes from everyone) refuse the swap before prepare() (F4, D3a)', CS,
  '\t\tif ( true !== $rights ) {\n\t\t\treturn $rights;\n\t\t}\n\t\t$prepared = self::prepare( $swap );', '\t\tif ( false ) {\n\t\t\treturn $rights;\n\t\t}\n\t\t$prepared = self::prepare( $swap );', 'coderun', 'testAnOwnPluginWithThreeFilesChangedInItsVersionIsSwappedOnlyWithEditPlugins')
e('d3a-file-unit', 'unit() and to_backup(): only a unit of one file in the signed manifest and here goes without the lists of the report (F6); any other one without them is locked with code:paths_unknown (D3a)', CP,
  'self::to_backup( $found, $n, $entry, $signed[\'entries\'], $need[\'here\'], \'file\' === $signed[\'form\'] && \'file\' === $need[\'form\'] );', 'self::to_backup( $found, $n, $entry, $signed[\'entries\'], $need[\'here\'], true );', 'coderun', 'testPathsThatGoIntoTheBackupNotKnownLockTheUnit')
e('d2b-live-whole', 'unchanged() in prepare(): a unit not read whole (F38: too large for the hash of one call) is refused before the first mutation (D2b 2)', CS,
  '\t\tif ( ! is_array( $read ) || true !== $read[\'complete\'] || ! is_string( $read[\'hash\'] ) ) {\n\t\t\t/* translators: 1: kind of the unit, as the tools name it (plugin, theme), 2: its name. */\n\t\t\treturn self::refusal( \'code:live_unknown\'', '\t\tif ( false ) {\n\t\t\t/* translators: 1: kind of the unit, as the tools name it (plugin, theme), 2: its name. */\n\t\t\treturn self::refusal( \'code:live_unknown\'', 'coderun', 'testAUnitTooLargeToBeHashedInOneCallIsRefusedBeforeTheSwapWritesAnything')
e('d2b-live-base', 'unchanged() in prepare(): a unit whose files are no longer those its pair is based on (F41) is refused with code:live_changed (D2b 3)', CS,
  '\t\tif ( ! hash_equals( $base[\'live\'], $read[\'hash\'] ) ) {', '\t\tif ( false ) {', 'coderun', 'testAUnitChangedOnThisSiteAfterTheReportIsNotSwapped')
e('d2b-place-read', 'plan_of(): a place of the backup put_tree() refuses (F38: the target too large to be read whole) refuses the swap before the first mutation (D2b 2)', CS,
  '\t\tif ( is_wp_error( $place ) ) {', '\t\tif ( false ) {', 'coderun', 'testAUnitTooLargeToBeHashedInOneCallIsRefusedBeforeTheSwapWritesAnything')
e('d2b-place-live', 'plan_of(): a target read by put_tree() other than prepare() read it (F41, a change between the two) is refused with code:live_changed (D2b 3)', CS,
  '\t\tif ( ! hash_equals( $prepared[\'live\'][\'hash\'], $place[\'hash\'] ) ) {', '\t\tif ( false ) {', 'coderun', 'testAUnitChangedOnThisSiteAfterTheReportIsNotSwapped')
e('d2b-swap-journal-unit', 'swap() of the ops: the stage is taken only from the journal of its step of the stage for this very unit; a journal of another unit refuses (G-5-4, D2b 5)', CO,
  ' || $read[\'unit\'][\'kind\'] !== $unit[\'kind\'] || $read[\'unit\'][\'ref\'] !== $unit[\'ref\'] ) {\n\t\t\treturn self::journal_unknown( $unit[\'seq\'] );\n\t\t}\n\t\treturn AB_MCP_Sync_Code_Swap::run(', ' || $read[\'unit\'][\'kind\'] !== $unit[\'kind\'] ) {\n\t\t\treturn self::journal_unknown( $unit[\'seq\'] );\n\t\t}\n\t\treturn AB_MCP_Sync_Code_Swap::run(', 'coderun', 'testTheSwapTakesOnlyTheStageTheJournalOfItsStepNames')

# ------------------------------------------- Codex D5: the paths of F43 bounded by the bytes the result of a step holds
F43 = 'testAUnitWithFilesMissingNamesAsManyOfTheirPathsAsTheResultOfItsStepHolds'
e('d5-f43-cut', 'missing(): where the result with every path of the files missing is more than a step holds, the list is cut; uncut, the run refuses it as too large and the step stays planned (Codex D5)', CO,
  '\t\tif ( self::holds( $whole ) ) {', '\t\tif ( true ) {', 'ops', F43)
e('d5-f43-limit-reached', 'holds(): a result of exactly the bytes a step holds is one it holds, and every path is named (Codex D5)', CO,
  '\t\treturn strlen( AB_MCP_Sync_Canon::encode( $result ) ) <= AB_MCP_Sync_Run::MAX_PARTS;', '\t\treturn strlen( AB_MCP_Sync_Canon::encode( $result ) ) < AB_MCP_Sync_Run::MAX_PARTS;', 'ops', F43)
e('d5-f43-limit-passed', 'holds(): a result of one byte more than a step holds is none it holds, and the list is cut (Codex D5)', CO,
  '\t\treturn strlen( AB_MCP_Sync_Canon::encode( $result ) ) <= AB_MCP_Sync_Run::MAX_PARTS;', '\t\treturn strlen( AB_MCP_Sync_Canon::encode( $result ) ) <= AB_MCP_Sync_Run::MAX_PARTS + 1;', 'ops', F43)
e('d5-f43-most', 'missing(): the list holds as many of the first paths as fit, not fewer (Codex D5)', CO,
  '\t\t\t\t$fits = $half;', '\t\t\t\t$over = $half;', 'ops', F43)
e('d5-f43-not-more', 'missing(): the list holds no path more than fits (Codex D5)', CO,
  '\t\treturn self::named( $result, $paths, $fits, $unit );', '\t\treturn self::named( $result, $paths, $over, $unit );', 'ops', F43)
e('d5-f43-says-cut', 'named(): a list that leaves paths out says how many it names and leaves out and that the new run names the next ones (Codex D5)', CO,
  '\t\tif ( 0 === $left ) {', '\t\tif ( true ) {', 'ops', F43)
e('d5-f43-result-paths', 'named(): the result holds the paths the message names, no other ones (Codex D5)', CO,
  "\t\t$result['paths']   = $first;", "\t\t$result['paths']   = $paths;", 'ops', F43)

# ------------------------------------------- Option B (Thomas 16.11.2026): the answer after a failure says of the disk only what close() proved in the call
OPC = 'testOpcacheNotClearedAfterTheRenamesEndsUnclearWithTheWayBackTheWayByHandAndTheHost'
KEPT = 'testAnOldVersionBackAtTheTargetWhoseProofOrMarkFailsEndsUnclearWithTheShortAnswer'
e('b-whole-after-proofs', 'close(): the proofs of a call count as whole only after at_target() and in_backup() answered true in it, never before; else the answer after a failed proof would name what lies where and give commands (option B, Thomas 16.11.2026)', CS,
  "\t\t$swap   = 'swap' === $op;\n", "\t\t$swap   = 'swap' === $op;\n\t\t$whole  = $swap;\n", 'coderun', AFTER)
e('b-whole-swap-only', 'close(): a swap not made (kept) never counts as whole, so its answer after a failure is the short one and never the commands that swap back (option B)', CS,
  '\t\t$whole  = $swap;', '\t\t$whole  = true;', 'coderun', KEPT)
e('b-whole-carries-commands', 'close(): a swap with both versions proved counts as whole also where the mark or the pair fails after it, so its answer carries the commands once the mark may be closed (option B)', CS,
  '\t\t$whole  = $swap;', '\t\t$whole  = false;', 'coderun', AFTER)
e('b-short-unless-whole', 'unclear(): without both versions proved in the call the answer is the short one, no sentence on what lies where and no command, also where close() was not reached (option B)', CS,
  '\t\tif ( true !== $whole ) {', '\t\tif ( false ) {', 'coderun', OPC)

# ------------------------------------------- Option B, the Behebung of Codex on 3014d8b: a mark not read in the words of the swap; the command of a swap back that stopped checks the backup first
UNREAD = 'testAMarkThatCannotBeReadAtItsEndIsSaidAsThatWithNoStateOfIt'
SURE = 'testTheInstructionSendsOnlyASureStateToASectionAndNoCommandOfItMovesAnotherEntry'
e('b2-mark-read-own-words', 'close(): a mark that could not be read reaches the answer of the swap in the words of the swap, never as the sentence of the store that names a state of the mark nothing read in the call (option B; Codex on 3014d8b, finding 1)', CS,
  "\t\t\tif ( is_wp_error( $closed ) && 'ab_mcp_store_mark_read' === $closed->get_error_code() ) {", '\t\t\tif ( false ) {', 'coderun', UNREAD)
e('b2-finish-checks-backup', 'guide(): the command of a swap back that stopped checks the inode of the backup before it moves anything, so another entry at its place is never moved to the target (Codex on 3014d8b, finding 2)', PS,
  '\t\t\t$finish = array( $inode( $back, $old ) );', '\t\t\t$finish = array();', 'coderun', SURE)

# ------------------------------------------- Teil D3b-1, point 0: the head of the instruction in a function of its own
HEAD = 'testTheHeadOfTheInstructionNamesForEachFormOfAMarkOnlyTheCasesItsCommandsCheck'
e('d3b-head-new-at-target', 'guide_head(): the case of the new version at the target only where the mark names a stage, so the head of a mark with the old version only sends no state to a case it cannot check (Codex on 3014d8b, finding 2; Teil D3b-1, point 0)', PS,
  "\t\t\tif ( null !== $new ) {\n\t\t\t\t/* translators: %s: the name of a section of this file (not translated). */\n\t\t\t\t$cases[] = sprintf( __( 'The new version is at the target, the old version is at the place of the backup",
  "\t\t\tif ( true ) {\n\t\t\t\t/* translators: %s: the name of a section of this file (not translated). */\n\t\t\t\t$cases[] = sprintf( __( 'The new version is at the target, the old version is at the place of the backup", 'storeunit', HEAD)

# ------------------------------------------- Teil D3b-1, points 1 to 3: Codex D6 (the engine, the rights of the account before the file system method, the way of a refusal)
FOREIGN_ENGINE = 'testAForeignEngineUnderTheNameCodeIsTheAnswerOfTheSwapBeforeAnythingIsWritten'
e('d3b-engine-error', 'run(): a WP_Error of engine() (another engine under the name code) is the answer of the step before any mutation, never an engine whose rights are asked (Codex D6, finding 1)', CS,
  "\t\t$rights = $engine instanceof AB_MCP_Sync_Code_Kind ? $engine->rights( $in['unit']['unit_op'], $in['unit']['kind'] . ':' . $in['unit']['ref'] ) : $engine;",
  "\t\t$rights = is_object( $engine ) ? $engine->rights( $in['unit']['unit_op'], $in['unit']['kind'] . ':' . $in['unit']['ref'] ) : $engine;", 'coderun', FOREIGN_ENGINE)
e('d3b-rights-before-method', 'rights(): the capabilities of the account before the file system method, so an account without them causes no test file of get_filesystem_method() in wp-content (Codex D6, finding 2)', CK,
  '\t\tforeach ( self::OPS[ $op ][ $unit[0] ] as $cap ) {',
  '\t\t$calls->method();\n\t\tforeach ( self::OPS[ $op ][ $unit[0] ] as $cap ) {', 'coderun', 'testAnOwnPluginWithThreeFilesChangedInItsVersionIsSwappedOnlyWithEditPlugins')

# ------------------------------------------- Teil D3b-1, point 4: the two guards red since D1 (the folder of the store; what the scan of the answers cannot follow)
e('d3b-swap-no-root', 'the guard of the remover (Z37): the swap gets no folder of the store (root()), only what named_by_swap() gives it; a call of root() in the swap makes the guard red (Teil D3b-1, point 4)', CS,
  '\t\t$named = AB_MCP_Protected_Store::named_by_swap();',
  '\t\t$named = is_wp_error( AB_MCP_Protected_Store::root() ) ? AB_MCP_Protected_Store::root() : AB_MCP_Protected_Store::named_by_swap();', 'guard', 'testNothingRemovesInTheStoreButDeletePath')

# ------------------------------------------- Teil D3b-2: the guard of the renames of the swap, the proof at the target, the read back of the journal
e('d3b2-rename-past-move', 'the guard of the renames of the swap (Z15, Z16): rename() of its calls only from move(), which renames onto a place read as free; a rename past move() makes the guard red (Teil D3b-2)', CS,
  "\t\tif ( ! self::move( $plan['target'], $plan['old']['path'] ) ) {",
  "\t\tif ( ! self::calls()->rename( $plan['target'], $plan['old']['path'] ) ) {", 'guard', 'testTheSwapRenamesOnlyThroughItsCallsAndThoseOnlyFromMove')
e('d3b2-rename-fully-qualified', 'the guard of the renames of the swap: PHP\'s rename() written fully qualified (\\rename()) past its calls makes it red as well (Codex D9; Teil D3b-2b)', CS,
  "\t\tif ( ! self::move( $plan['target'], $plan['old']['path'] ) ) {",
  "\t\tif ( ! \\rename( $plan['target'], $plan['old']['path'] ) ) {", 'guard', 'testTheSwapRenamesOnlyThroughItsCallsAndThoseOnlyFromMove')
e('d3b2-target-hash', 'at_target(): the version at the target counts as the one the swap left only where its tree reads as the hash of the new version, so a mark never closes on another one (Z20a; Teil D3b-2)', CS,
  "&& is_string( $read['hash'] ) && hash_equals( $want['hash'], $read['hash'] ) ) {",
  "&& is_string( $read['hash'] ) ) {", 'coderun', AFTER)
e('d3b2-journal-read-back', 'begun(): the journal counts as begun only where the step read back holds this very journal in its canonical form, never another one written over it (E5 7; Teil D3b-2)', CS,
  " && AB_MCP_Sync_Canon::encode( $journal ) === AB_MCP_Sync_Canon::encode( $step['parts'] ) ) {",
  " ) {", 'swapunit', 'testTheJournalOfASwapCountsAsBegunOnlyWhereItReadsBackAsWritten')

# ------------------------------------------- Teil C: Z24 after option C, the fresh check before the first write of the swap
F57 = 'testAPluginActivatedAfterThePreparationIsNotSwappedUntilItIsPreparedAnew'
e('c-runs-fresh', 'swapped(): whether code of the unit runs is read again right before the first write and held against what prepare() read, so a plugin activated after prepare() is not swapped, accept or not (Z24 after option C, F57; Teil C)', CS,
  "\t\t$runs = self::as_prepared( $in, $prepared );",
  "\t\t$runs = true;", 'coderun', F57)
e('c-runs-strict', 'as_prepared(): the comparison is strict, so a state not read (null) is never taken for code that does not run (false) (Z24 after option C, F57; Teil C)', CS,
  "if ( $prepared['runs'] === self::runs( $in['unit']['kind'], $in['unit']['ref'] ) ) {",
  "if ( $prepared['runs'] == self::runs( $in['unit']['kind'], $in['unit']['ref'] ) ) {", 'coderun', F57)

# ------------------------------------------- Behebung after the skeptic over Teil C: the sentence of Z24 only once the end is recorded
e('cb-z24-in-result', 'after_renames(): the sentence of Z24 is added to the answer only after ended() recorded the end, never to the message of the result, so the refusal of an end not recorded stays the answer of option B without it (Z24 after option C, D2a 5; Behebung after the skeptic over Teil C, B1)', CS,
  "\t\t$ended    = self::ended(\n",
  "\t\t$message .= \"\\n\" . $unseen;\n\t\t$ended    = self::ended(\n", 'coderun', F57,
  r'Not in the result of the step: it speaks of this answer\.')

# ------------------------------------------- Teil E, section 1: the way back of a swap through the one entrance (Z22, Z20b, N12)
E_NO = 'testWithoutTheEntranceARunOfTheCodeIsNeitherPlannedBackNorRunBackNorLedOn'
E_F37 = 'testTheWayBackMovesNothingWhereTheBackupOrTheVersionAtTheTargetIsNotProved'
E_CUT = 'testASwapBrokenOffBetweenItsRenamesIsPutBackByTheWayBackOfItsRun'
E_ROW = 'testEveryWrongFormOfARowReachesItsConsumerAsUnknownAndEveryValidOneAsAValue'
e('e-ohne-eingang', 'Revert::code(): without the entrance a run of the code is refused, never planned, run back or led on as a run of the contents (N12; Teil E)', RV,
  "\t\tif ( null === self::$entrance ) {\n",
  "\t\tif ( null === self::$entrance ) {\n\t\t\treturn null;\n", 'coderun', E_NO)
e('e-run-revert', 'run_revert(): a step of the way back of a run of the code goes through the entrance before the boundary of the contents (Z22; Teil E)', EN,
  "\t\t$code = AB_MCP_Sync_Revert::code( 'revert', $run, $step );\n\t\tif ( null !== $code ) {",
  "\t\t$code = AB_MCP_Sync_Revert::code( 'revert', $run, $step );\n\t\tif ( false ) {", 'coderun', E_NO)
e('e-continuation', 'continuation(): a step of the way back of the code is shown and bound as its entrance gives it, and without it not led on (Z22; Teil E)', RV,
  "\t\t\tif ( null !== $code ) {\n\t\t\t\tif ( is_wp_error( $code ) ) {",
  "\t\t\tif ( false ) {\n\t\t\t\tif ( is_wp_error( $code ) ) {", 'coderun', E_NO)
e('e-plan-schrieb', 'Ops::back(): a swap planned, skipped or failed wrote nothing and is no step of the way back (Teil E)', CO,
  "array( 'begun', 'unclear', 'done' )", "array( 'begun', 'unclear', 'done', 'failed' )", 'coderun', 'testASwapThatFailedWithNothingMovedIsNoStepOfTheWayBack')
e('e-journal-einheit', 'Tausch::journal_of() for back() and finding(): a journal of the form of step.swap that names another unit is not known (Teil E)', CS,
  "$unit['kind'] !== $journal['unit']['kind'] || $unit['ref'] !== $journal['unit']['ref'] || ", '', 'inputs', E_ROW)
e('e-journal-ziel', 'Tausch::journal_of() for back() and finding(): a journal of the form of step.swap that names another target than that of the unit here is not known (Teil E)', CS,
  " || AB_MCP_Sync_Code_Stage::target( $unit['kind'], $unit['ref'] ) !== $journal['target'] ) {", ' ) {', 'inputs', E_ROW)
e('e-rechte', 'restore(): the rights of the operation of the unit before the first write of the way back; a refusal leaves the step planned (Z26, question 5 of Teil E)', CS,
  "\t\tif ( true !== $rights ) {\n\t\t\t$data = ",
  "\t\tif ( false ) {\n\t\t\t$data = ", 'coderun', 'testTheWayBackAsksTheRightsBeforeItsFirstWriteAndStaysPlannedWithoutThem')
e('e-ziel-fehlt', 'restored(): an empty target (place_empty()) takes no place, and moved_back() takes the old version back without moving anything aside (Z22; Teil E)', CS,
  "$slot  = true === self::place_empty( $journal['target'] ) ? null :", '$slot  = false ? null :', 'coderun', E_CUT)
e('e-eigene-neue', 'moved_back(): only the new version the swap left at the target, proved by at_target(), is moved aside (Z22; Teil E)', CS,
  "\t\tif ( true !== $new ) {", "\t\tif ( false ) {", 'coderun', E_F37)
e('e-alt-am-ziel', 'moved_back(): the old version at the target already moves nothing, and close() with kept ends it done (question 4 of Teil E)', CS,
  "return true === self::at_target( $in, $plan, 'old' ) ? array( 'moved' => false ) :",
  "return false ? array( 'moved' => false ) :", 'coderun', 'testAnOldVersionBackAtTheTargetWhoseProofOrMarkFailsEndsUnclearWithTheShortAnswer')
e('e-sicherung', 'moved_back(): the old version is put back only where in_backup() proves it whole in the backup (Z22, F37; Teil E)', CS,
  "\t\tif ( true !== $intact ) {", "\t\tif ( false ) {", 'coderun', E_F37)
E_REN = 'testARenameOfTheWayBackThatFailsEndsItsStepUnclearAndTheNewVersionIsWhereItsResultSays'
e('e-zurueck', 'moved_back(): where the old version does not reach the target, the new one goes back to it (F35 on the way back; Teil E)', CS,
  "return self::move( $slot['path'], $plan['target'] ) ? $failed :", 'return false ? $failed :', 'coderun', E_REN)
e('e-platz-genannt', 'moved_back(): where the new version cannot go back to the target either, the result of the step names the place where it stays (G-5-14; skeptic E1, B5)', CS,
  "? $failed : $failed + array( 'place' => $slot['path'] );", '? $failed : $failed;', 'coderun', E_REN)
e('e-opcache', 'restored(): OPcache not cleared for a file put back at the target ends the step of the way back unclear with the host (Z13; Teil E)', CS,
  "\t\tif ( is_wp_error( $opcache ) ) {\n\t\t\t$moved['fault']",
  "\t\tif ( false ) {\n\t\t\t$moved['fault']", 'coderun', 'testOpcacheNotClearedOnTheWayBackEndsItsStepUnclearWithTheHost')
# Finding 4623266599, option A (Thomas 19.11.2026): OPcache only for the PHP files that lie at the target. Each probe
# asks OPcache again for the paths of the version moved away, as before the fix; with OPcache itself a path that is
# gone and was never loaded is refused, and the step ends unclear.
OA = 'testWithOpcacheOnAStepEndsDoneWhereOneVersionHasPhpFilesTheOtherLacks'
OA_AGAIN = "\t\tforeach ( (array) %s as $rel ) {\n\t\t\t$done    = is_wp_error( $opcache ) ? true : self::invalidate( $%s['target'] . '/' . $rel );\n\t\t\t$opcache = true === $done ? $opcache : $done;\n\t\t}\n"
OA_SWAP = "\t\t$opcache = self::invalidated( $plan['target'], $in['until'] );\n"
OA_BACK = "\t\t$opcache = isset( $moved['fault'] ) || ! $moved['moved'] ? array() : self::invalidated( $journal['target'], $in['until'] );\n"
e('oa-ziel-vorwaerts', 'after_renames(): OPcache only for the PHP files at the target, none for a path of the old version that is gone from it (finding 4623266599, option A; G-5-26)', CS,
  OA_SWAP, OA_SWAP + OA_AGAIN % ("self::php_paths( $plan['old']['path'], $in['until'] )", 'plan'), 'coderun', OA)
e('oa-ziel-rueckweg', 'restored(): OPcache only for the PHP files at the target, none for a path of the new version moved to its place (finding 4623266599, option A; G-5-26)', CS,
  OA_BACK, OA_BACK + OA_AGAIN % ("( isset( $moved['place'] ) ? self::php_paths( $moved['place'], $in['until'] ) : array() )", 'journal'), 'coderun', OA)
# Since A1 the done of the way back is held twice: by close() and by the proof read again (proved_now()); without
# close() the mark of the swap stays open, which the way back of a swap broken off between its renames shows.
e('e-z20b', 'restored(): the step of the way back closes the mark of the swap only through close() with kept, which proves the old version at the target first; a way back done leaves no mark open (Z20b; Teil E; A1)', CS,
  "$closed = isset( $moved['fault'] ) ? true : self::close( 'kept', $in, $journal, self::mark_id( $swap ) );",
  '$closed = true;', 'coderun', 'testASwapBrokenOffBetweenItsRenamesIsPutBackByTheWayBackOfItsRun')
e('e-marke-weg', 'restored(): a mark that is gone (no mark of the swap found) leaves the proof at the target alone (G-5-14; Teil E)', CS,
  "if ( is_wp_error( $closed ) && 'ab_mcp_store_no_mark' !== $closed->get_error_code() ) {",
  'if ( is_wp_error( $closed ) ) {', 'coderun', 'testTheWayBackOfASwapWhoseMarkIsGoneIsDoneOnTheProofAtTheTargetAlone')
e('e-paar', 'restored(): the pair of the unit becomes unclear after the way back (question 3 A of Teil E)', CS,
  "\t\tif ( is_array( $pair ) && 'active' === $pair['state'] ) {", "\t\tif ( false ) {", 'coderun', 'testAnActivePluginReleasedWithAcceptIsSwappedInTheRunWithItsBackupItsMarkAndTheWayBack')
e('e-marke-liste', 'mark_id(): the mark of a swap without its result is found by its run and step in the list of the marks, and the way back closes it (Teil E)', CS,
  "if ( (int) $mark['run_id'] === (int) $swap['run_id'] && (int) $mark['seq'] === (int) $swap['seq'] ) {",
  'if ( false ) {', 'coderun', E_CUT)
e('e-journal-revert', 'Tausch::back(): a journal not known at the step of the way back fails that step with nothing moved, never a refusal that keeps it planned (Teil E)', CS,
  "\t\t\tif ( 'revert' !== $at ) {\n\t\t\t\treturn self::refusal( 'code:journal_unknown', $no );",
  "\t\t\tif ( true ) {\n\t\t\t\treturn self::refusal( 'code:journal_unknown', $no );", 'coderun', 'testAJournalThatNoLongerReadsAsASwapFailsItsStepOfTheWayBackWithNothingMoved')
e('e-sperre', 'restore(): the lock for changes not taken refuses the step of the way back before its first write; it stays planned (Z10; Teil E)', CS,
  "\t\t$taken = self::take();\n\t\tif ( true !== $taken ) {", "\t\t$taken = self::take();\n\t\tif ( false ) {", 'coderun', 'testTheWayBackWithoutTheLockOrTheTimeOfItsCallRefusesAndStaysPlanned')
e('sperre-eingang', 'checked(): the answer of lock_held() at the entrance replaced by yes: a swap begins under a row of the lock that is not the call\'s own (Z1; part 4-1 of the lock for changes)', CS,
  "\t\tif ( ! self::lock_held( $row ) ) {", "\t\tif ( ! true ) {", 'coderun', 'testASwapUnderARowThatIsNotOwnIsRefusedBeforeItsFirstMutation')
e('sperre-vor-begun', 'rename_marked(): the answer of keep_lock() right before begun() replaced by yes: the journal of a swap begins and its folders are renamed under a row of the lock that another call took over (Z3; part 4-2 of the lock for changes)', CS,
  "\t\tif ( true !== self::calls()->keep_lock() ) {\n\t\t\treturn array( 'why' => self::lock_not_own() ) + $out;\n\t\t}\n\t\t$begun   = self::begun( $in, $journal );", "\t\tif ( true !== ( self::calls()->keep_lock() || true ) ) {\n\t\t\treturn array( 'why' => self::lock_not_own() ) + $out;\n\t\t}\n\t\t$begun   = self::begun( $in, $journal );", 'coderun', 'testASwapWhoseLockIsTakenOverBeforeItsJournalBeginsStaysPlanned')
e('sperre-vor-begun-rueckweg', 'restored(): the answer of keep_lock() right before the journal of the step of the way back begun replaced by yes: the versions are moved back under a row of the lock that another call took over (Z3; part 4-2 of the lock for changes)', CS,
  "\t\tif ( true !== self::calls()->keep_lock() ) {\n\t\t\treturn self::lock_not_own();\n\t\t}\n\t\t$begun = self::calls()->journal( $in['run_id'], $in['unit']['seq'], array( 'state' => 'begun' ), 'planned' );", "\t\tif ( true !== ( self::calls()->keep_lock() || true ) ) {\n\t\t\treturn self::lock_not_own();\n\t\t}\n\t\t$begun = self::calls()->journal( $in['run_id'], $in['unit']['seq'], array( 'state' => 'begun' ), 'planned' );", 'coderun', 'testAWayBackWhoseLockIsTakenOverBeforeItBeginsStaysPlanned')
e('e-uhr', 'restored(): a clock that gives no time refuses the step of the way back before its journal begun; it stays planned (Teil E)', CS,
  "\t\tif ( 0.0 === $in['until'] ) {", "\t\tif ( false ) {", 'coderun', 'testTheWayBackWithoutTheLockOrTheTimeOfItsCallRefusesAndStaysPlanned')
e('e-platz', 'restored(): the place of the new version not given (open() or put_tree() refuses) refuses the step of the way back before its journal begun; it stays planned, nothing moves (question 1 B of Teil E; skeptic E1, B1)', CS,
  "\t\tif ( is_wp_error( $slot ) ) {", "\t\tif ( false ) {", 'coderun', 'testTheWayBackWithoutAPlaceForTheNewVersionRefusesAndStaysPlanned')
# Finding 4636576533 (R12): restored() decides the store before its journal begun, also where the target is empty.
e('r12-rueckweg-entscheid', 'restored(): the store is decided before the journal begun, also where the target is empty, so that in_backup() reads the backup under the deadline of a call that decided it (R12; finding 4636576533)', CS,
  "\t\tif ( ! AB_MCP_Protected_Store::available() ) {\n\t\t\treturn AB_MCP_Protected_Store::refusal();", "\t\tif ( false ) {\n\t\t\treturn AB_MCP_Protected_Store::refusal();", 'coderun', 'testASwapAbortedHardAtEachPointLeavesAStateItsWaysBackKnow')
e('r12-rueckweg-ablehnung', 'restored(): without the store the step of the way back refuses with the refusal of the store before its journal begun; it stays planned, nothing moves (R12; finding 4636576533)', CS,
  "\t\tif ( ! AB_MCP_Protected_Store::available() ) {", "\t\tif ( ! AB_MCP_Protected_Store::available() && false ) {", 'coderun', 'testTheWayBackOfAnEmptyTargetWithoutTheStoreRefusesAndStaysPlanned')
# ------------------------------------------- the Behebung after the skeptic E1 (B3, B4, C2)
e('e-plan-schritte', 'Tausch::back(): the way of the other steps (steps without the swap) only in a plan, never where the step of the way back, its continuation or way (a) take the same refusal again (skeptic E1, B3)', CS,
  "\t\t\tif ( 'plan' === $at ) {", "\t\t\tif ( true ) {", 'coderun', 'testAJournalThatNoLongerReadsAsASwapFailsItsStepOfTheWayBackWithNothingMoved')
e('e-plan-ungelesen', 'Revert::code(): a record of the run that wrote that does not read back, or a plan that is none, is refused, never taken for a run of the contents past the one entrance (N12, fail closed; skeptic E1, B4; through the one reader since the review before H)', RV,
  "\t\t\treturn is_wp_error( $took ) ? $took : null;\n",
  "\t\t\treturn is_wp_error( $took ) && 'ab_mcp_sync_run_unread' !== $took->get_error_code() ? $took : null;\n", 'coderun', 'testARunOfTheCodeWhosePlanDoesNotReadBackIsNeitherPlannedBackNorRunBackNorLedOn')
e('e-fremde-engine', 'restore(): a WP_Error of engine() (another engine under the name code) is the answer of the way back as it is, never a refusal of the rights (skeptic E1, C2)', CS,
  "\t\tif ( ! $engine instanceof AB_MCP_Sync_Code_Kind ) {\n\t\t\treturn $engine;\n\t\t}\n\t\t$rights = $engine->rights(",
  "\t\t$rights = is_wp_error( $engine ) ? $engine : $engine->rights(", 'coderun', 'testTheWayBackAsksTheRightsBeforeItsFirstWriteAndStaysPlannedWithoutThem')

# ------------------------------------------- Teil E, section 2: accept of the way back, the plugin activated again, way (a) (Z25, Z43, Z20a, Z20b)
E_F9 = 'testAChildThemeWithAChangedFunctionsFileIsSwappedAndPutBackByTheWayBackOfItsRun'
E_ON = 'testAPluginDeactivatedAfterItsSwapIsActivatedAgainByTheWayBackOnlyWithAccept'
E_WA = 'testARunOfTheCodeBrokenOffIsClosedAsCheckedOnlyWhereAVersionIsProvedAtTheTarget'
E_F56 = 'testAnActivePluginReleasedWithAcceptIsSwappedInTheRunWithItsBackupItsMarkAndTheWayBack'
e('e-accept', 'on_again(): a plugin is activated again only with accept of the way back (Z25; Teil E, section 2)', CS,
  "$on = $accept && $switch ? AB_MCP_Activation_Guard::plugin( $main ) :", "$on = $switch ? AB_MCP_Activation_Guard::plugin( $main ) :", 'coderun', E_ON)
e('e-accept-ablehnung', 'Ops::back(): accept for a step that is no swap of a plugin that ran when it began is refused with the way, never taken unsaid (Teil E, section 2)', CO,
  "\t\tif ( $accept && ! is_wp_error( $back ) && empty( $back['item']['accept'] ) ) {", "\t\tif ( false ) {", 'coderun', E_F9)
e('e-accept-nimmt', 'Tausch::back(): the entry of the way back takes accept only for a swap whose journal names main files that ran when it began, never for a theme (Teil E, section 2)', CS,
  "$took = ( $accept || ! empty( $step['parts']['accept'] ) ) && array() !== $journal['active'];",
  "$took = $accept || ! empty( $step['parts']['accept'] );", 'coderun', E_F9)
e('e-accept-eintrag', 'Revert::one(): accept of the plan reaches the entrance for its step, so its entry of the way back carries it (Teil E, section 2)', RV,
  "in_array( (int) $step['seq'], array_map( 'intval', (array) ( $a['accept'] ?? array() ) ), true )", 'false', 'coderun', E_ON)
e('e-wieder-nachweis', 'restored(): a plugin is activated again only where close() with kept proved the old version at the target, never on a step that ends unclear (Z25, Z20b; Teil E, section 2)', CS,
  "\t\tif ( isset( $moved['fault'] ) ) {\n\t\t\t$named   = AB_MCP_Protected_Store::named_by_swap();",
  "\t\tself::on_again( $journal, $unit['ref'], ! empty( $step['parts']['accept'] ), (int) $swap['seq'], true );\n\t\tif ( isset( $moved['fault'] ) ) {\n\t\t\t$named   = AB_MCP_Protected_Store::named_by_swap();", 'coderun', E_ON)
e('e-wieder-schon-aktiv', 'on_again(): a plugin that runs on is neither activated nor named as inactive (Teil E, section 2)', CS,
  "\t\t\t} elseif ( ! empty( $on['already_active'] ) ) {", "\t\t\t} elseif ( false ) {", 'coderun', E_F56)
e('e-wieder-guard-fehler', 'on_again(): a refusal of the Activation Guard goes into the answer with the way, never as active again (Z25; Teil E, section 2)', CS,
  "\t\t\tif ( is_wp_error( $on ) ) {\n\t\t\t\t/* translators: 1: why the activation", "\t\t\tif ( false ) {\n\t\t\t\t/* translators: 1: why the activation", 'coderun', E_ON)
e('e-wieder-warnung', 'on_again(): the warning of the Activation Guard (not checked) goes into the answer as it is (Teil E, section 2)', CS,
  "( isset( $on['warning'] ) ? ' ' . $on['warning'] : '' )", "''", 'coderun', E_ON)
e('e-wieder-vorschau', 'Tausch::back(): the preview of the way back names each plugin it activates again or leaves inactive, with the way (Z43; Teil E, section 2)', CS,
  "\t\t\t\t'activate' => self::on_again( $journal, $unit['ref'], $took, (int) $swap['seq'], false ),", "\t\t\t\t'activate' => array(),", 'coderun', E_ON)
e('e-weg-a-fehlt', 'closed_checked(): way (a) closes nothing where neither version is proved at the target; the refusal comes with the way back and the way by hand (Z20a, question 2 of Teil E)', CS,
  "\t\tif ( ! is_wp_error( $closed ) || 'ab_mcp_store_no_mark' === $closed->get_error_code() ) {", "\t\tif ( true ) {", 'coderun', E_WA)
e('e-weg-a-nachweis', 'closed_checked(): way (a) closes the mark only through close(), which proves the version at the target first (Z20a, Z20b; Teil E, section 2)', CS,
  "\t\t\t$closed = self::close( 'swap', $in, $journal, $mid );", "\t\t\t$closed = self::calls()->close_mark( $mid );", 'coderun', E_WA)
e('e-weg-a-kept', 'closed_checked(): the old version at the target closes way (a) with kept (Z20b; Teil E, section 2)', CS,
  "\t\t\tif ( is_wp_error( $closed ) && 'code:close_target' === $closed->get_error_code() ) {", "\t\t\tif ( false ) {", 'coderun', E_WA)
e('e-weg-a-eigener-schritt', 'Ops::back(): way (a) on a step of the run itself takes that step as the swap, a step of its way back the swap it names (Teil E, section 2)', CO,
  "\t\t$own  = 'plan' === $at || 'revert' !== $step['op'];", "\t\t$own  = 'plan' === $at;", 'coderun', E_WA)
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
e('f-b4-satz-schritt', 'Tausch::back(): a step of the way back whose entry does not read back is named itself in the sentence of the entrance, never as a step 0 (rest of B4)', CS,
  "(int) ( $what['forward_seq'] ?? $step['seq'] ),", "(int) ( $what['forward_seq'] ?? 0 ),", 'coderun', E_EU)

# ------------------------------------------- the Behebung after the skeptic E1b (B2)
e('f-weg-a-lauf', 'closed_checked(): the refusal of way (a) names the run that is closed and its way, for a run of the way back of its own that run, never the run that wrote (skeptic E1b, B2)', CS,
  "$closed->get_error_message(), $run_id, $unit['kind'],", "$closed->get_error_message(), (int) $swap['run_id'], $unit['kind'],", 'coderun', E_WA)

# ------------------------------------------- Teil F, section 2: the table F58, a swap aborted hard at each of its three points (Baustein 6, question 2 A)
E_F58 = 'testASwapAbortedHardAtEachPointLeavesAStateItsWaysBackKnow'
e('f-thema-satz', 'restored(): a theme is named as not running after its way back only where this call read it as not running, never where it runs (Teil F, section 2, question 2 A)', CS,
  "\t\t\tif ( 'theme' === $unit['kind'] && false === self::runs( 'theme', $unit['ref'] ) ) {", "\t\t\tif ( 'theme' === $unit['kind'] ) {", 'coderun', E_F58)
e('f-thema-satz-null', 'restored(): where whether the theme runs is not read (runs() null), the way back says nothing of it (option B; Teil F, section 2)', CS,
  "\t\t\tif ( 'theme' === $unit['kind'] && false === self::runs( 'theme', $unit['ref'] ) ) {", "\t\t\tif ( 'theme' === $unit['kind'] && true !== self::runs( 'theme', $unit['ref'] ) ) {", 'coderun', E_F58)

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
e('g-c4-satz', 'at_target(): the refusal of the proof at the target names the version that is to be there, the old or the new one (skeptic E1b, C4; skeptic F2+G, C3)', CS,
  "sprintf( $says[ $which ], $plan['target'] )", "sprintf( $says['old'], $plan['target'] )", 'coderun', AFTER)

# ------------------------------------------- A1 of the Codex round on G-5-24 (Zettel A1, Fassung 3): the proof of close() read again before each state that names the version at the target
e('a1-vorwaerts', 'after_renames(): the proof of close() is read again after close_mark() and discard_files(), before the step ends done; another version put at the target meanwhile ends it unclear (A1, G-5-24)', CS,
  "\t\t$again = self::proved_now( $in, $plan, 'new' );", "\t\t$again = true;", 'coderun', 'testASwapWhoseTimeRunsOutInTheSecondReadingOfItsProofIsUnclearWithItsSentence')
e('a1-nicht-getauscht', 'not_swapped(): the old version is proved at the target again after close_mark(), before the step ends failed with the old version at its place (A1, G-5-24)', CS,
  "\t\t$again = self::proved_now( $in, $plan, 'old' );", "\t\t$again = true;", 'coderun', 'testASwapNotMadeWhoseTargetIsReplacedUnderATakenOverLockAfterItsProofIsNotFailed')
e('a1-rueckweg', 'restored(): the old version is proved at the target again after close_mark() and the activation of the plugins, before the step of the way back ends done (A1, G-5-24)', CS,
  "\t\t\t$again = self::proved_now( $in, $journal, 'old' );", "\t\t\t$again = true;", 'coderun', 'testAWayBackWhoseTargetIsReplacedUnderATakenOverLockAfterItsProofIsNotDone')
e('a1-weg-a', 'closed_checked(): the version close() proved is read again after close_mark() and discard_files(), before way (a) closes the run as checked (A1, G-5-24)', CS,
  "\t\t\t$closed = self::proved_now( $in, $journal, $which );", "\t\t\t$closed = true;", 'coderun', 'testWayAWhoseTargetIsReplacedUnderATakenOverLockAfterItsProofClosesNoRun')

# ------------------------------------------- B5 of the Codex round on aa7c8ba (Astra 18.11.2026, Q6 (b)): the short answer of an unclear step has the line of the instruction only where a mark gave one
e('b5-ohne-anleitung', 'unclear(): the short answer names the file of the instruction only where a mark gave one; without a mark (put_mark() failed) its line is left out, so no «open the file» with an empty path (B5)', CS,
  "\t\t\tif ( '' !== (string) $moved['guide'] ) {", "\t\t\tif ( true ) {", 'coderun', 'testASwapWithoutAMarkWhoseTimeRunsOutInTheSecondReadingOfItsProofNamesNoInstructionToOpen')

# ------------------------------------------- Teil 3 of the lock for changes, 3b (Z5): an end of the swap that names a version at the target, only on the own row of the lock
LOCK_END = 'testASwapWhoseLockIsTakenOverAfterItsSecondReadingIsNotDone'
e('sperre-ende', 'ended(): an end that names a version at the target (done, failed, unclear with the sentence of rebased()) is written only on the own row of the lock for changes, in the same command (Z5)', CS,
  "\t\t\t$own\n", "\t\t\tfalse\n", 'coderun', LOCK_END)
e('sperre-ende-satz', 'ended(): where the row of the lock was not the own when the end was to be written, the answer is the one of the run, without the message of the step (Falle 1)', CS,
  "$said    = 'ab_mcp_sync_run_lock_lost' === $error->get_error_code() ? $error :", "$said    = false ? $error :", 'coderun', LOCK_END,
  r"Failed asserting that two strings are identical\.(?s).*'ab_mcp_sync_run_lock_lost'")
# K2 part 2 (B1 A4, A5, A2, P2 A1, Swap :1654): one branch of errors for an end not recorded with the wish.
R3_T = 'testASwapWhoseStepIsMovedRightBeforeItsEndAnswersTheErrorOfTheRunWithoutAVersionAtTheTarget'
R5_T = 'testASwapWhoseSecondReadingRunsOutNamesItsCommandsByHandWithoutTheLineOfTheVersions'
F_T = 'testASwapWhoseEndAndLockCannotBeWrittenKeepsTheErrorOfTheDatabaseAndNamesTheLock'
e('a4-angaben', 'ended(): an end not recorded that asked for the own row names, after the sentence of its error, the target, the backup and the commands by hand without their first line, or the instruction of the mark (B1 A4)', CS,
  'return new WP_Error( $said->get_error_code(), implode( "\\n", $lines ), $said->get_error_data() );', 'return new WP_Error( $said->get_error_code(), $said->get_error_message(), $said->get_error_data() );', 'coderun', LOCK_END,
  r'B1 A4: where the unit lies and its backup\.')
e('a5-ohne-meldung', 'ended(): an end not recorded that asked for the own row never answers with the message of the step, which names a version at the target; only an end without the wish keeps it (B1 A5)', CS,
  "\t\t\tif ( ! $own ) {", "\t\t\tif ( true ) {", 'coderun', R3_T, r'B1 A5: no version at the target named\.')
e('p2-a1-ganze-beweise', 'unclear(): an unclear end after both proofs is written only on the own row of the lock, also where by_hand() gives no lines (P2 A1)', CS,
  "\t\t\t$named || true === $whole,\n", "\t\t\t$named,\n", 'coderun', 'testASwapWhoseTargetIsReplacedUnderATakenOverLockAfterItsProofIsNotDone',
  r'P2 A1: the end after both proofs is not written under the row of another change')
e('swap-1654-befehle', 'unclear() at after_renames() :1654: where the proof read again fails, the answer and result.by_hand carry the commands by hand without their first line, which names the versions', CS,
  '$by_hand = array_slice( self::by_hand( $in, $plan ), $cut );', '$by_hand = self::by_hand( $in, $plan );', 'coderun', R5_T,
  r'Swap :1654: the commands without the line that names the versions')
e('kept-daten', 'with_kept(): a refusal with the lock kept keeps its code and its data and sets kept beside them', CS,
  "array( 'kept' => $kept ) + ( is_array( $data ) ? $data : array() ) );", "array( 'kept' => $kept ) );", 'coderun', F_T,
  r'The data of the refusal and the lock kept\.')
# K2c: unrecorded swap end with a known guide or a concurrently moved step.
R6_T = 'testASwapWhoseLockIsTakenOverWithoutCommandsByHandNamesTheInstructionOfItsMark'
e('a2-anleitung-bekannt', 'ended(): an end not recorded that asked for the own row, whose result has no commands by hand and no guide, names the instruction of the mark that rename_marked() knew (A2 of K2c)', CS,
  "\t\t\t\t'guide'   => $guide,\n", "\t\t\t\t'guide'   => '',\n", 'coderun', R6_T, r'A2 of K2c: the instruction of the mark')
e('a1-fremd-und-weiter', 'ended(): an end not recorded with the wish whose step another call moved on under a row of the lock not its own answers with the refusal of the journal; only the code lock_lost of the run gives its code and sentence (B1, A1 of K2c)', CS,
  "$said    = 'ab_mcp_sync_run_lock_lost' === $error->get_error_code() ? $error :",
  "$said    = 'ab_mcp_sync_run_lock_lost' === $error->get_error_code() || ( 'ab_mcp_sync_run_changed' === $error->get_error_code() && true !== self::calls()->keep_lock() ) ? $error :",
  'coderun', R3_T, r"Failed asserting that two strings are identical\.(?s).*'ab_mcp_sync_run_changed'")

# ------------------------------------------- Teil 3 of the lock for changes, 3g (B4): the two ends of the code that name this site's files as the staging site has them, only on the own row of the lock
e('sperre-gleich-bereitstellen', 'stage(): a stage step that finds this site with the files of the staging site is done only on the own row of the lock for changes, in the same command (Z5, B4)', CO,
  "'ref' => $unit['ref'] ), 'same' => true ), $message, true );", "'ref' => $unit['ref'] ), 'same' => true ), $message );", 'coderun', 'testAStageThatFindsTheSameFilesUnderALockTakenOverIsNotDone')
e('sperre-gleich-tauschen', 'run(): a swap whose stage step found the unit the same is skipped only on the own row of the lock for changes, in the same command (Z5, B4)', CO,
  "'skipped', array( 'message' => $message, 'same' => true ), $message, true );", "'skipped', array( 'message' => $message, 'same' => true ), $message );", 'coderun', 'testASwapSkippedAsTheSameUnderALockTakenOverIsNotSkipped')

# ------------------------------------------- Teil 5 of the lock for changes, 5a (C1 after 3-7): the end failed of a step of the code without the wish answers the move of another call
ENDED_FAILED = 'testAStepRefusedAtItsCheckWhileAnotherCallEndsItIsNeverWrittenOverAsFailed'
e('sperre-failed-ohne-wunsch', 'ended(): a step to be ended failed from planned that another call moved meanwhile answers with the error of the run (ab_mcp_sync_run_changed), never with the message of its end (C1 after 3-7)', CO,
  "\t\tif ( is_wp_error( $done ) ) {\n\t\t\treturn $done;\n\t\t}\n\t\tAB_MCP_Sync_Run::touch( $run_id );\n\t\treturn array( 'next' => $message );",
  "\t\tif ( is_wp_error( $done ) && 'failed' !== $state ) {\n\t\t\treturn $done;\n\t\t}\n\t\tAB_MCP_Sync_Run::touch( $run_id );\n\t\treturn array( 'next' => $message );", 'coderun', ENDED_FAILED)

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
