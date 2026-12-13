<?php
/**
 * The clauses of the swap of the code of the site (Z8b branch 5: the kind
 * code with the rights of E10 at Z26 and its place in the registry for Z38;
 * the entry of a unit the swap takes over or makes, in the report).
 * Written by tests/mutation/gen/tausch.py from the source; change the entries
 * there and run it again.
 *
 * the plan of a run of the code, a step of the code in a run and what runs
 * here, three-valued (part 1).
 * Held by the unit suite (SyncCodeKindTest, SyncEnvTest, SyncRunTest,
 * SyncCodeOpsTest, ProtectedStoreTest, StoreRemoverGuardTest,
 * SyncCodeSwapTest, StoreInputsTest) and the
 * integration suite (SyncCodeRunTest, ProtectedStoreTest).
 *
 * Not listed, with why (bericht-zweig-5.md), equivalent: in rights() the
 * count of the two halves of a unit beside the kind of unit (a ref without a
 * colon has one half, whose kind is then the whole ref and no kind of UNITS).
 *
 * @package AlphaBridge_MCP
 */

$unit = static fn( string $class, string $test ): array => array( 'vendor/bin/phpunit', '--no-progress', '--filter', '/[^A-Za-z0-9_]' . $class . '::' . $test . '( |$)/' );
$it   = static fn( string $class, string $test ): array => array( 'vendor/bin/phpunit', '--no-progress', '-c', 'tests/integration/phpunit.xml.dist', '--filter', '/[^A-Za-z0-9_]' . $class . '::' . $test . '( |$)/' );

$de = 'includes/sync/class-sync-decision.php';
$pu = 'includes/sync/class-sync-push.php';
$en = 'includes/sync/class-sync-engine.php';
$st = 'includes/sync/class-sync-code-stage.php';
$ps = 'includes/class-protected-store.php';
$rv = 'includes/sync/class-sync-revert.php';
$ru = 'includes/sync/class-sync-run.php';
$fk = 'includes/sync/class-sync-file-kind.php';
$ev = 'includes/sync/class-sync-env.php';
$fm = 'includes/sync/class-sync-file-manifest.php';
$si = 'includes/class-store-inputs.php';

return array(
	array(
		'id'      => 'tausch/unit-takes',
		'clause'  => 'unit_way(): the files of a plugin or theme changed on staging and unchanged here are taken over',
		'file'    => $de,
		'search'  => "\t\t\$takes   = \$swapped && 'changed_on_staging' === \$files && 'changed_on_staging' === \$entry['result'];",
		'replace' => "\t\t\$takes   = false;",
		'run'     => $unit( 'SyncEnvTest', 'testThePartsOfAUnitWithAPairAreJudgedEachAgainstItsOwnBase' ),
		'expect'  => '/testThePartsOfAUnitWithAPairAreJudgedEachAgainstItsOwnBase/',
	),
	array(
		'id'      => 'tausch/unit-takes-swapped-only',
		'clause'  => 'unit_way(): only of a kind the swap writes; a unit of another kind waits with the lock of its kind',
		'file'    => $de,
		'search'  => "\t\t\$takes   = \$swapped && 'changed_on_staging' === \$files && 'changed_on_staging' === \$entry['result'];",
		'replace' => "\t\t\$takes   = 'changed_on_staging' === \$files && 'changed_on_staging' === \$entry['result'];",
		'run'     => $unit( 'SyncEnvTest', 'testOnlyAUnitOfAKindTheSwapWritesIsTakenOverEvenWhereItsKindHasNoLock' ),
		'expect'  => '/testOnlyAUnitOfAKindTheSwapWritesIsTakenOverEvenWhereItsKindHasNoLock/',
	),
	array(
		'id'      => 'tausch/unit-takes-no-conflict',
		'clause'  => 'unit_way(): nothing of a unit is taken over while a part of it is in conflict',
		'file'    => $de,
		'search'  => "\t\t\$takes   = \$swapped && 'changed_on_staging' === \$files && 'changed_on_staging' === \$entry['result'];",
		'replace' => "\t\t\$takes   = \$swapped && 'changed_on_staging' === \$files;",
		'run'     => $unit( 'SyncEnvTest', 'testThePartsOfAUnitWithAPairAreJudgedEachAgainstItsOwnBase' ),
		'expect'  => '/testThePartsOfAUnitWithAPairAreJudgedEachAgainstItsOwnBase/',
	),
	array(
		'id'      => 'tausch/unit-takes-files',
		'clause'  => 'unit_way(): the files are what the swap takes; which main files run alone waits with the lock of its kind',
		'file'    => $de,
		'search'  => "\t\t\$takes   = \$swapped && 'changed_on_staging' === \$files && 'changed_on_staging' === \$entry['result'];",
		'replace' => "\t\t\$takes   = \$swapped && 'changed_on_staging' === \$entry['result'];",
		'run'     => $unit( 'SyncEnvTest', 'testThePartsOfAUnitWithAPairAreJudgedEachAgainstItsOwnBase' ),
		'expect'  => '/testThePartsOfAUnitWithAPairAreJudgedEachAgainstItsOwnBase/',
	),
	array(
		'id'      => 'tausch/unit-takes-action',
		'clause'  => 'unit_way(): what the swap takes over says take_over',
		'file'    => $de,
		'search'  => "\t\t} elseif ( \$takes ) {\n\t\t\t\$entry['action'] = 'take_over';",
		'replace' => "\t\t} elseif ( false ) {\n\t\t\t\$entry['action'] = 'take_over';",
		'run'     => $unit( 'SyncEnvTest', 'testThePartsOfAUnitWithAPairAreJudgedEachAgainstItsOwnBase' ),
		'expect'  => '/testThePartsOfAUnitWithAPairAreJudgedEachAgainstItsOwnBase/',
	),
	array(
		'id'      => 'tausch/unit-takes-no-lock',
		'clause'  => 'unit_way(): what the swap takes over carries no lock of its kind',
		'file'    => $de,
		'search'  => '( ! $takes && in_array( $entry[\'result\'], array( \'changed_on_staging\', \'conflict\' ), true ) )',
		'replace' => '( in_array( $entry[\'result\'], array( \'changed_on_staging\', \'conflict\' ), true ) )',
		'run'     => $unit( 'SyncEnvTest', 'testThePartsOfAUnitWithAPairAreJudgedEachAgainstItsOwnBase' ),
		'expect'  => '/testThePartsOfAUnitWithAPairAreJudgedEachAgainstItsOwnBase/',
	),
	array(
		'id'      => 'tausch/unit-differs-no-stage',
		'clause'  => 'unit_way(): a plugin or theme that differs without a pair waits for its pair, with no lock of a stage',
		'file'    => $de,
		'search'  => "\t\t\$waits = null === \$switch && ( \$swapped ? (",
		'replace' => "\t\t\$waits = null === \$switch && ( false ? (",
		'run'     => $unit( 'SyncEnvTest', 'testAPluginWhoseFilesOrMainFilesRunningDifferDiffersWithThePart' ),
		'expect'  => '/testAPluginWhoseFilesOrMainFilesRunningDifferDiffersWithThePart/',
	),
	array(
		'id'      => 'tausch/unit-new-create',
		'clause'  => 'unit_new(): a plugin or theme only on staging is made here by the swap (F5)',
		'file'    => $de,
		'search'  => "\t\treturn in_array( \$kind, self::SWAPPED, true ) || in_array( \$kind, self::FILES, true ) ? 'create' : 'locked';",
		'replace' => "\t\treturn 'locked';",
		'run'     => $unit( 'SyncEnvTest', 'testAUnitOnOneSideOnly' ),
		'expect'  => '/testAUnitOnOneSideOnly/',
	),
	array(
		'id'      => 'tausch/unit-new-swapped-only',
		'clause'  => 'unit_new(): a unit of another kind (the theme choice) only on staging stays locked',
		'file'    => $de,
		'search'  => "\t\treturn in_array( \$kind, self::SWAPPED, true ) || in_array( \$kind, self::FILES, true ) ? 'create' : 'locked';",
		'replace' => "\t\treturn 'create';",
		'run'     => $unit( 'SyncEnvTest', 'testAUnitOnOneSideOnly' ),
		'expect'  => '/testAUnitOnOneSideOnly/',
	),
	array(
		'id'      => 'tausch/files-new',
		'clause'  => 'unit_new(): a file of the site only on staging is made here as well (FILES)',
		'file'    => $de,
		'search'  => "\t\treturn in_array( \$kind, self::SWAPPED, true ) || in_array( \$kind, self::FILES, true ) ? 'create' : 'locked';",
		'replace' => "\t\treturn in_array( \$kind, self::SWAPPED, true ) ? 'create' : 'locked';",
		'run'     => $unit( 'SyncEnvTest', 'testAUnitOnOneSideOnly' ),
		'expect'  => '/testAUnitOnOneSideOnly/',
	),
	array(
		'id'      => 'tausch/files-takes',
		'clause'  => 'unit_way(): a file of the site changed on staging and unchanged here is taken over (FILES)',
		'file'    => $de,
		'search'  => "\t\t\$swapped = in_array( \$kind, self::SWAPPED, true ) || in_array( \$kind, self::FILES, true );",
		'replace' => "\t\t\$swapped = in_array( \$kind, self::SWAPPED, true );",
		'run'     => $unit( 'SyncEnvTest', 'testAFileOfTheSiteIsOfferedChangedMadeOrLockedAndOneOnlyHereIsKept' ),
		'expect'  => '/testAFileOfTheSiteIsOfferedChangedMadeOrLockedAndOneOnlyHereIsKept/',
	),
	array(
		'id'      => 'tausch/files-gone',
		'clause'  => 'unit_gone(): a file of the site removed on staging and unchanged here is removed as well (FILES)',
		'file'    => $de,
		'search'  => "\t\treturn in_array( \$kind, self::SWAPPED, true ) || in_array( \$kind, self::FILES, true ) ? 'remove' : 'locked';",
		'replace' => "\t\treturn in_array( \$kind, self::SWAPPED, true ) ? 'remove' : 'locked';",
		'run'     => $unit( 'SyncEnvTest', 'testAUnitRemovedOnStagingAndUnchangedHereIsOfferedForRemovalAndOneOnlyHereNever' ),
		'expect'  => '/testAUnitRemovedOnStagingAndUnchangedHereIsOfferedForRemovalAndOneOnlyHereNever/',
	),
	array(
		'id'      => 'tausch/files-only-live-keep',
		'clause'  => 'unit_item(): a unit only on this site without a pair is kept, never made or touched (G1)',
		'file'    => $de,
		'search'  => "\t\t\t\t\$entry['action'] = null === \$s ? 'keep' : self::unit_new( \$kind );",
		'replace' => "\t\t\t\t\$entry['action'] = self::unit_new( \$kind );",
		'run'     => $unit( 'SyncEnvTest', 'testAFileOfTheSiteIsOfferedChangedMadeOrLockedAndOneOnlyHereIsKept' ),
		'expect'  => '/testAFileOfTheSiteIsOfferedChangedMadeOrLockedAndOneOnlyHereIsKept/',
	),
	array(
		'id'      => 'tausch/files-type-rule',
		'clause'  => 'unit_entry(): a name the type rule refuses is locked with its way where a takeover would write (L2)',
		'file'    => $de,
		'search'  => "\t\tif ( in_array( \$entry['subtype'], self::FILES, true ) && in_array( \$entry['result'], self::FILE_RULED, true ) ) {",
		'replace' => "\t\tif ( false ) {",
		'run'     => $unit( 'SyncEnvTest', 'testTheTypeRuleByNameLocksCodeInTheUploadsWithItsWay' ),
		'expect'  => '/testTheTypeRuleByNameLocksCodeInTheUploadsWithItsWay/',
	),
	array(
		'id'      => 'tausch/files-php-in',
		'clause'  => 'admit(): an extension PHP runs in any part of the name of a file of the uploads is refused, x.php.jpg as well (G2)',
		'file'    => $fk,
		'search'  => "in_array( \$name, self::SERVER_FILES, true ) || self::php_in( \$name ) ) {\n\t\t\treturn 'files:code_in_uploads';",
		'replace' => "in_array( \$name, self::SERVER_FILES, true ) ) {\n\t\t\treturn 'files:code_in_uploads';",
		'run'     => $unit( 'SyncEnvTest', 'testTheTypeRuleByNameLocksCodeInTheUploadsWithItsWay' ),
		'expect'  => '/testTheTypeRuleByNameLocksCodeInTheUploadsWithItsWay/',
	),
	array(
		'id'      => 'tausch/files-media-lock',
		'clause'  => 'unit_item(): a file of the uploads that may be a file of an attachment on the other side is neither made nor removed (M2)',
		'file'    => $de,
		'search'  => "\t\t\tif ( \$media && in_array( \$entry['action'], array( 'create', 'remove' ), true ) ) {",
		'replace' => "\t\t\tif ( false ) {",
		'run'     => $unit( 'SyncEnvTest', 'testAFileOfTheUploadsThatMayBeAFileOfAnAttachmentOnOneSideIsNeitherMadeNorRemoved' ),
		'expect'  => '/testAFileOfTheUploadsThatMayBeAFileOfAnAttachmentOnOneSideIsNeitherMadeNorRemoved/',
	),
	array(
		'id'      => 'tausch/files-media-differ',
		'clause'  => 'media_maybe(): the file lists of the attachments in its folder differ between the sides: it may be one (M2)',
		'file'    => $ev,
		'search'  => "\t\treturn ( \$media['s'][ \$group ] ?? null ) !== ( \$media['l'][ \$group ] ?? null );",
		'replace' => "\t\treturn false;",
		'run'     => $unit( 'SyncEnvTest', 'testAFileOfTheUploadsThatMayBeAFileOfAnAttachmentOnOneSideIsNeitherMadeNorRemoved' ),
		'expect'  => '/testAFileOfTheUploadsThatMayBeAFileOfAnAttachmentOnOneSideIsNeitherMadeNorRemoved/',
	),
	array(
		'id'      => 'tausch/files-media-same',
		'clause'  => 'media_maybe(): the same file lists in its folder: it is no file of an attachment there, made or removed as before',
		'file'    => $ev,
		'search'  => "\t\treturn ( \$media['s'][ \$group ] ?? null ) !== ( \$media['l'][ \$group ] ?? null );",
		'replace' => "\t\treturn true;",
		'run'     => $unit( 'SyncEnvTest', 'testAFileOfTheUploadsThatMayBeAFileOfAnAttachmentOnOneSideIsNeitherMadeNorRemoved' ),
		'expect'  => '/testAFileOfTheUploadsThatMayBeAFileOfAnAttachmentOnOneSideIsNeitherMadeNorRemoved/',
	),
	array(
		'id'      => 'tausch/kind-folder-unread',
		'clause'  => 'unit_step(): the folder of a kind that cannot be addressed is not read, never empty (M1)',
		'file'    => $ev,
		'search'  => "\t\t\treturn self::units_done( self::absent( \$dir ) ? array() : array( self::root_unit( \$kind, 'unreadable' ) ) );",
		'replace' => "\t\t\treturn self::units_done( array() );",
		'run'     => $unit( 'SyncEnvTest', 'testAFolderOfAKindThatCannotBeAddressedIsNotReadNeverEmpty' ),
		'expect'  => '/testAFolderOfAKindThatCannotBeAddressedIsNotReadNeverEmpty/',
	),
	array(
		'id'      => 'tausch/kind-folder-absent',
		'clause'  => 'unit_step(): absent only where a folder above lists without the way to it',
		'file'    => $ev,
		'search'  => "\t\t\treturn self::units_done( self::absent( \$dir ) ? array() : array( self::root_unit( \$kind, 'unreadable' ) ) );",
		'replace' => "\t\t\treturn self::units_done( array( self::root_unit( \$kind, 'unreadable' ) ) );",
		'run'     => $unit( 'SyncEnvTest', 'testAFolderOfAKindThatCannotBeAddressedIsNotReadNeverEmpty' ),
		'expect'  => '/testAFolderOfAKindThatCannotBeAddressedIsNotReadNeverEmpty/',
	),
	array(
		'id'      => 'tausch/manifest-way',
		'clause'  => 'whole(): every folder on the way to a unit named by its path is asked by lstat() (M4)',
		'file'    => $fm,
		'search'  => "\t\t\tforeach ( array_slice( explode( '/', (string) \$name ), 0, -1 ) as \$part ) {",
		'replace' => "\t\t\tforeach ( array() as \$part ) {",
		'run'     => $unit( 'SyncFileManifestTest', 'testAPathBelowTheFolderOfItsKindIsReadOnlyWhereNoFolderOnItsWayIsALink' ),
		'expect'  => '/testAPathBelowTheFolderOfItsKindIsReadOnlyWhereNoFolderOnItsWayIsALink/',
	),
	array(
		'id'      => 'tausch/manifest-way-link',
		'clause'  => 'whole(): a link on the way locks the unit, nothing behind it is read (Codex HOCH 2)',
		'file'    => $fm,
		'search'  => "\t\t\t\tif ( 0120000 === ( (int) \$up['mode'] & 0170000 ) ) {",
		'replace' => "\t\t\t\tif ( false ) {",
		'run'     => $unit( 'SyncFileManifestTest', 'testAPathBelowTheFolderOfItsKindIsReadOnlyWhereNoFolderOnItsWayIsALink' ),
		'expect'  => '/testAPathBelowTheFolderOfItsKindIsReadOnlyWhereNoFolderOnItsWayIsALink/',
	),
	array(
		'id'      => 'tausch/forms-index-kind',
		'clause'  => 'code.index: the kind of a file of a package is a kind of the run (P1)',
		'file'    => $si,
		'search'  => "\t\t\t\t\t\t\t\t\t// The kinds of a run (Z8b branch 7, P1).\n\t\t\t\t\t\t\t\t\t'kind'   => self::UNIT_KIND,",
		'replace' => "\t\t\t\t\t\t\t\t\t'kind'   => array( 'type' => 'string', 'empty' => false, 'max_bytes' => null, 'in' => array( 'plugin', 'theme' ) ),",
		'run'     => $unit( 'SyncFileFormsTest', 'testTheIndexOfAPackageOfCodeNamesTheKindsOfTheRun' ),
		'expect'  => '/testTheIndexOfAPackageOfCodeNamesTheKindsOfTheRun/',
	),
	array(
		'id'      => 'tausch/forms-state-kind',
		'clause'  => 'stage.state: the kind of the unit of a stage is a kind of the run (P1)',
		'file'    => $si,
		'search'  => "\t\t\t\t\t\t\t\t// The kinds of a run (Z8b branch 7, P1).\n\t\t\t\t\t\t\t\t'kind' => self::UNIT_KIND,",
		'replace' => "\t\t\t\t\t\t\t\t'kind' => array( 'type' => 'string', 'empty' => false, 'max_bytes' => null, 'in' => array( 'plugin', 'theme' ) ),",
		'run'     => $unit( 'SyncFileFormsTest', 'testTheStateOfAStageNamesTheKindsOfTheRun' ),
		'expect'  => '/testTheStateOfAStageNamesTheKindsOfTheRun/',
	),
	array(
		'id'      => 'tausch/z30-unit-no-content-step',
		'clause'  => 'verdict(): a unit of code the swap takes over or makes is never an item of a run of the contents (Z30)',
		'file'    => $pu,
		'search'  => "\t\tif ( 'environment' === \$entry['kind'] && in_array( \$action, array_merge( array( 'take_over', 'create' ), AB_MCP_Sync_Decision::UNIT_STEPS ), true ) ) {",
		'replace' => "\t\tif ( false ) {",
		'run'     => $unit( 'SyncRunTest', 'testWhichEntryOfAReportIsAStepLockedOrNothing' ),
		'expect'  => '/testWhichEntryOfAReportIsAStepLockedOrNothing/',
	),
	array(
		'id'      => 'tausch/engine-written-plan',
		'clause'  => 'written(): a plan that does not read back judges a step as neither code nor object',
		'file'    => $en,
		'search'  => "\t\tif ( ! is_array( \$run['plan'] ) ) {",
		'replace' => "\t\tif ( false ) {",
		'run'     => $unit( 'SyncRunTest', 'testAStepOfARunWhosePlanDoesNotReadBackIsJudgedAsNeitherCodeNorObject' ),
		'expect'  => '/testAStepOfARunWhosePlanDoesNotReadBackIsJudgedAsNeitherCodeNorObject/',
	),
	array(
		'id'      => 'tausch/k4d-group-null',
		'clause'  => 'group(): a sidecar that gives no entry is no group, read without a warning (K4d)',
		'file'    => $ps,
		'search'  => "\t\tif ( null === \$entry || \$gid !== \$entry['gid'] ) {",
		'replace' => "\t\tif ( \$gid !== \$entry['gid'] ) {",
		'run'     => $it( 'ProtectedStoreTest', 'testAGroupWhoseSidecarOrFolderCannotBeReadIsRefusedByEveryCallWithOneTextThatClaimsNeitherGoneNorThere' ),
		'expect'  => '/testAGroupWhoseSidecarOrFolderCannotBeReadIsRefusedByEveryCallWithOneTextThatClaimsNeitherGoneNorThere/',
	),
	array(
		'id'      => 'tausch/k4d-group-gid',
		'clause'  => 'group(): a sidecar that holds the entry of another group is not the entry of this one (K4d)',
		'file'    => $ps,
		'search'  => "\t\tif ( null === \$entry || \$gid !== \$entry['gid'] ) {",
		'replace' => "\t\tif ( null === \$entry ) {",
		'run'     => $it( 'ProtectedStoreTest', 'testAGroupWhoseSidecarOrFolderCannotBeReadIsRefusedByEveryCallWithOneTextThatClaimsNeitherGoneNorThere' ),
		'expect'  => '/testAGroupWhoseSidecarOrFolderCannotBeReadIsRefusedByEveryCallWithOneTextThatClaimsNeitherGoneNorThere/',
	),
	array(
		'id'      => 'tausch/k4d-group-folder',
		'clause'  => 'group(): a group whose folder is not there is refused with the one reason of a group not given, not as unsafe (K4d)',
		'file'    => $ps,
		'search'  => '? self::unsafe() : self::no_group();',
		'replace' => '? self::unsafe() : self::unsafe();',
		'run'     => $it( 'ProtectedStoreTest', 'testAGroupWhoseSidecarOrFolderCannotBeReadIsRefusedByEveryCallWithOneTextThatClaimsNeitherGoneNorThere' ),
		'expect'  => '/testAGroupWhoseSidecarOrFolderCannotBeReadIsRefusedByEveryCallWithOneTextThatClaimsNeitherGoneNorThere/',
	),
	array(
		'id'      => 'tausch/d3b-head-new-at-target',
		'clause'  => 'guide_head(): the case of the new version at the target only where the mark names a stage, so the head of a mark with the old version only sends no state to a case it cannot check (Codex on 3014d8b, finding 2; Teil D3b-1, point 0)',
		'file'    => $ps,
		'search'  => "\t\t\tif ( null !== \$new ) {\n\t\t\t\t/* translators: %s: the name of a section of this file (not translated). */\n\t\t\t\t\$cases['nach-den-umbenennungen'] = __( 'The new version is at the target, the old version is at the place of the backup",
		'replace' => "\t\t\tif ( true ) {\n\t\t\t\t/* translators: %s: the name of a section of this file (not translated). */\n\t\t\t\t\$cases['nach-den-umbenennungen'] = __( 'The new version is at the target, the old version is at the place of the backup",
		'run'     => $unit( 'ProtectedStoreTest', 'testTheHeadOfTheInstructionNamesForEachFormOfAMarkOnlyTheCasesItsCommandsCheck' ),
		'expect'  => '/testTheHeadOfTheInstructionNamesForEachFormOfAMarkOnlyTheCasesItsCommandsCheck/',
	),
	array(
		'id'      => 'tausch/l-lauf-ungelesen',
		'clause'  => 'Run::wrote(): a record of a run that does not read back (its budget) is refused, never read as it is (the reader, skeptic E1b, B1; C3)',
		'file'    => $ru,
		'search'  => 'isset( $of[\'unread\'] ) || ',
		'replace' => '/* removed */',
		'run'     => $unit( 'SyncRunTest', 'testTheReaderOfTheWayBackRefusesWhatDoesNotReadBackAndNeverReadsItAsEmpty' ),
		'expect'  => '/testTheReaderOfTheWayBackRefusesWhatDoesNotReadBackAndNeverReadsItAsEmpty/',
	),
	array(
		'id'      => 'tausch/l-plan-kein-array',
		'clause'  => 'Run::wrote(): a plan that is none is refused, never read as a run of the contents (the reader)',
		'file'    => $ru,
		'search'  => '! is_array( $of[\'plan\'] ) || ',
		'replace' => '/* removed */',
		'run'     => $unit( 'SyncRunTest', 'testTheReaderOfTheWayBackRefusesWhatDoesNotReadBackAndNeverReadsItAsEmpty' ),
		'expect'  => '/testTheReaderOfTheWayBackRefusesWhatDoesNotReadBackAndNeverReadsItAsEmpty/',
	),
	array(
		'id'      => 'tausch/l-eintrag-ungelesen',
		'clause'  => 'Run::wrote(): a record of a step that does not read back (the result of a write step) is refused (the reader; F3 A)',
		'file'    => $ru,
		'search'  => "\t\tif ( isset( \$step['unread'] ) || \$seq < 1",
		'replace' => "\t\tif ( \$seq < 1",
		'run'     => $unit( 'SyncRunTest', 'testTheReaderOfTheWayBackRefusesWhatDoesNotReadBackAndNeverReadsItAsEmpty' ),
		'expect'  => '/testTheReaderOfTheWayBackRefusesWhatDoesNotReadBackAndNeverReadsItAsEmpty/',
	),
	array(
		'id'      => 'tausch/l-eintrag-ohne-schritt',
		'clause'  => 'Run::wrote(): an entry of a step of the way back that names no step it takes back is refused, never read as step 0 (the reader)',
		'file'    => $ru,
		'search'  => ' || $seq < 1 || ',
		'replace' => ' || ',
		'run'     => $unit( 'SyncRunTest', 'testTheReaderOfTheWayBackRefusesWhatDoesNotReadBackAndNeverReadsItAsEmpty' ),
		'expect'  => '/testTheReaderOfTheWayBackRefusesWhatDoesNotReadBackAndNeverReadsItAsEmpty/',
	),
	array(
		'id'      => 'tausch/l-fremder-lauf',
		'clause'  => 'Run::wrote(): an entry that names another run than the run that wrote is refused, never left out (the reader)',
		'file'    => $ru,
		'search'  => ' || (int) ( $what[\'forward_run\'] ?? $id ) !== $id ) {',
		'replace' => ' ) {',
		'run'     => $unit( 'SyncRunTest', 'testTheReaderOfTheWayBackRefusesWhatDoesNotReadBackAndNeverReadsItAsEmpty' ),
		'expect'  => '/testTheReaderOfTheWayBackRefusesWhatDoesNotReadBackAndNeverReadsItAsEmpty/',
	),
	array(
		'id'      => 'tausch/lb-reverts-zahl',
		'clause'  => 'Run::wrote(): a run of the way back whose plan names its run as a text (reverts[0]) is refused, never read as that run (skeptic over the reader, C4)',
		'file'    => $ru,
		'search'  => 'is_int( $back ) && ',
		'replace' => '/* removed */',
		'run'     => $unit( 'SyncRunTest', 'testTheReaderOfTheWayBackRefusesWhatDoesNotReadBackAndNeverReadsItAsEmpty' ),
		'expect'  => '/testTheReaderOfTheWayBackRefusesWhatDoesNotReadBackAndNeverReadsItAsEmpty/',
	),
	array(
		'id'      => 'tausch/lb-reverts-ab-eins',
		'clause'  => 'Run::wrote(): a run of the way back whose plan names run 0 or less (reverts[0]) is refused, never read as that run (skeptic over the reader, C4)',
		'file'    => $ru,
		'search'  => ' && $back > 0 ? $back : ',
		'replace' => ' ? $back : ',
		'run'     => $unit( 'SyncRunTest', 'testTheReaderOfTheWayBackRefusesWhatDoesNotReadBackAndNeverReadsItAsEmpty' ),
		'expect'  => '/testTheReaderOfTheWayBackRefusesWhatDoesNotReadBackAndNeverReadsItAsEmpty/',
	),
);
