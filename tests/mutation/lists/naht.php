<?php
/**
 * The registration of the write side (AB_MCP_Sync_Writers, the seam, first
 * step T1): the refusals of register() (a subtype twice, an entry with a
 * stage, no class loaded, whole and by subtype at once) and the list of this
 * plugin at the end of the engine (a kind struck out, two classes swapped).
 * T2: writer() asks with the subtype, and the reader of the subtype of a
 * journal (fixed to post, fixed to ''); the check before the first write
 * asks the rule planned_parent() of a writer (N-c no. 1). T3: verdict()
 * locks a kind without a writer (n-verdict); plan() asks the rules
 * made_in_posts() and weak_parent() of a writer (N-c no. 2 and 3), and
 * absent_identity() (no. 4); order() asks first_by_depth() (no. 5);
 * term_depths() asks depths() (no. 6 to 8). The counter-probes of the rules
 * planned_parent() and depths() of the term writer (n-nc-854, n-nc-1265,
 * n-nc-1273, n-nc-1288) left this list with the kind term (branch 4 of the
 * move). With the kinds of the structure (branch 5 of the move) n-nc-1197,
 * n-schreibgrenze, n-zeile-jetzt, n-rueckweg, n-plan-ohne-schreiber,
 * n-steps-ohne-schreiber, n-nur-ohne-schreiber, n-vorschau-ausgelassen,
 * n-traeger-im-plan, u14-nur-mit-sicherung, u14-nur-geschlossen and
 * n-c1-schluessel-post left this list: the tests that held them are in Pro.
 * T4: run_write() and written() ask the forward entrance of the engine
 * (n-code-vor, n-code-pruefung), plan() the one of the
 * planning in Push (n-plan-code). T5: begin() with the entrance of the
 * planning gives it the refusal of the packages as a closure, not made as an
 * argument (n-begin-ablehnung, the rest of T4, held by I4 (d)); boundary()
 * fails the step of a kind without a writer (n-schreibgrenze, held by I1 (f)
 * in SyncPlanWithoutWriterTest). T5 part 2: code_item() gives its text
 * without the entrance only for a plan of the code, a run of the contents
 * goes on (n-inhalte-ohne-platz, held by I4 (e)); begin() binds a plan of the
 * code only through the place of the planning (n-begin-bind-fest, held by I4
 * (a)); admit_code() puts only a class that is loaded, in the engine
 * (n-platz-engine-wert) and in Push (n-platz-push-wert), admit() only a call
 * of a loaded class in the way back (n-platz-rueckweg-wert), all held by T8.1-3
 * in SyncEntranceLoadTest since part 8.1 of the move to Pro. T5 part 3: row_now() gives 'unread' for a kind without a
 * writer, so the plan of a way back reads no row through a writer it
 * lacks (n-zeile-jetzt, held by I2 (a) in SyncWayBackWithoutWriterTest),
 * and revert_boundary() fails the step of such a kind without putting
 * anything back (n-rueckweg, held by I3 there: a way back led on reaches
 * it, a way back anew leaves such a step out). left_out() leaves a step
 * without a writer out of the plan of a way back (n-plan-ohne-schreiber,
 * held by T1-1 there) and refuses a call over steps that names one
 * (n-steps-ohne-schreiber, held by T1-3 there). way_back() refuses a run
 * whose steps left are all without a writer with a code of its own
 * (n-nur-ohne-schreiber, held by T1-4 there), and its preview names a step
 * left out as such (n-vorschau-ausgelassen, held by T1-1 there).
 * begin_locked() stores the steps the plan leaves out (left_out) with the
 * plan of the run of the way back (n-traeger-im-plan, held by
 * testAWayBackThatLeavesStepsOutKeepsThemInItsPlanAndSaysSoAsItBegins there).
 * left_out() refuses the plan of a closed run whose backups are no longer in
 * the protected store (u14-absage, held by
 * testAWayBackOfARunWhoseBackupsAreGoneIsRefusedInThePreviewBeforeTheWriterIsAsked
 * there); the plan asks the store only at a step that made no new object and
 * only for a closed run (u14-nur-mit-sicherung, u14-nur-geschlossen, both held
 * by testNoRunThatIsOpenOrHasNothingLeftToTakeBackIsRefusedForItsBackups there).
 * T6 part 1 (P3, the root): the writer asked
 * with the subtype in phase 7 for each written object (n-p3-objekt) and for
 * the taxonomies of each writer registered (n-p3-taxonomien), in the check
 * of the run (n-p3-pruefung), for the pair of a new object (n-p3-paar-neu)
 * and for the row the token of a way back binds (n-p3-zeile); each mutation
 * asks without the subtype as before, each held by (P3) in
 * SyncWayBackWithoutWriterTest. T6 part 2 (C1): phase 7 takes an object
 * without a writer by the key post with the journal of a post, so key and
 * writer match (n-c1-schluessel-post, held by (g) in
 * SyncPlanWithoutWriterTest). The entrance of another plugin: the end of the
 * engine fires the action ab_mcp_sync_writers after the registration of
 * this plugin (n-eingang-aktion), and register() notes each refusal it
 * answers for refused() (n-eingang-ablehnung), both held by a fresh process
 * in SyncWritersTest. A kind registered by subtype (B2): the check before the
 * first write asks the rule planned_parent() of the writer of the subtype of
 * an item (n-b2-eltern, held by SyncPlanRulesTest), and the way back reads
 * the object of a journal by the writer of its subtype (n-b2-liveref, held by
 * SyncWriterOfTest), each mutation asks the kind with the subtype ''.
 * Written by hand.
 *
 * Not here: n-ganz-vor-teil (of() asks the whole kind before the subtype).
 * It is equivalent while a kind is either whole or by subtype, never both
 * (naht/n-ganz-und-teil holds that); it goes to I1.
 *
 * Not here either: writer_of() asking the subtype for a kind registered
 * whole as well. It is equivalent there: a whole kind answers every
 * subtype. Not for post, which this plugin registers by its subtypes since
 * Zweig 7: a journal of post asked without its subtype has no writer (the
 * mutation of n-untertyp-leer; at the registration of this plugin
 * SyncWriterOfTest::testAJournalWithoutAKindIsOfThePostByItsTypeAndWithoutATypeOfNoWriter
 * finds it, P-T5-5).
 *
 * Zweig 7 of the move, part T4b (the post writer of this plugin writes post
 * and page, a subclass in Pro the other core types of the kind post): the
 * list of this plugin registers post by its subtypes, never whole
 * (g71-post-ganz, T7-1 in SyncWritersTest); target_of() refuses a type the
 * class does not name (g71-typen-target, T7-3 in SyncPlanLockTest); the
 * sentence of the types, the terms read by their names and the caches of
 * the terms follow the class the core asks (g71-static-satz,
 * g71-static-named, g71-static-cache); each of the four hooks is asked
 * (g71-haken-*). A subclass of a test holds them (SyncPlanLockTest, whose
 * hooks answer outside their contract; SyncRunTest, the types and
 * taxonomies of Pro); in this plugin alone, static:: and self:: give the
 * same and the hooks are empty. The one check of the contract of the four
 * hooks (hook_breach(), Codex round 7.1): the lock of the plan as verdict()
 * makes it, a refusal before the first part, a state that leaves the row on
 * the way back, and the answer of post_write() with whole a bool
 * (g71-vertrag-plan-lock, -precheck, -restore, -post-write); post_write()
 * empties the page cache of the whole site after an answer outside the
 * contract (g71-vertrag-ganze-site); the refusal of the way back names the
 * state (g71-vertrag-zustand). Each held by a test of SyncPlanLockTest at a
 * subclass whose hooks answer what the test sets.
 *
 * Zweig 7, part T5: the order of the plan asks the rank of the writer of
 * each object (its rule plan_rank()), not the names of types
 * (g72-plan-rank, T7-5 in SyncRunTest, with a writer of the test whose
 * ranks turn the order of today round); phase 7 skips and names a written
 * object whose writer is gone, never empties it by a writer it does not
 * have (g72-phase-sieben, T7-7 in SyncPlanWithoutWriterTest).
 *
 * Zweig 7, the fix after R3 (R3-1): the class the core asks puts nothing
 * back and empties the whole site where the backup or the post here is of
 * a type it does not write, at each way in: restore_row(), restore_part(),
 * restore_right() and post_write() ask type_refusal() (g7r3-typen-*, held
 * by SyncPlanLockTest with the class of this plugin registered for a type
 * of Pro).
 *
 * Part 8.2a of the move to Pro (the entrance for the purposes of a package,
 * AB_MCP_Sync_Packers): make() refuses a package of code without the packer
 * of code at its first call, before its arguments are read
 * (g82-ohne-packer, T8.2-1); code_fit() fits the files by MAX_BYTES of the
 * packer, not by a size of the export (g82-fit-packer, T8.2-3); register()
 * refuses a class that lacks a term of the contract (g82-vertrag, T8.2-4);
 * each held by SyncPackersTest.
 *
 * Held by the unit suite (SyncWritersTest, SyncWriterOfTest, SyncPlanLockTest,
 * SyncPlanRulesTest, SyncRunTest), n-nc-854 by the integration suite (SyncContentTest),
 * n-nc-539 and n-nc-545 as well (SyncMediaTest). n-nc-1197 by U4
 * (SyncPlanRulesTest): the test the build sheet named (SyncContentTest, a new
 * category with a new child and a new post in it) does not see it, as the
 * three depend on each other and their order follows from that alone.
 * n-nc-1265, n-nc-1273 and n-nc-1288 by U4 as well: the tests the build sheet
 * named (SyncContentTest, two categories that swap their places, and the new
 * category with its child) do not see them. The three of T4 by I4
 * (SyncCodeWithoutEntranceTest), the only test that empties those entrances.
 *
 * @package AlphaBridge_MCP
 */

$unit = array( 'vendor/bin/phpunit', '--no-progress', '--filter', 'SyncWritersTest' );
$of   = array( 'vendor/bin/phpunit', '--no-progress', '--filter', 'SyncWriterOfTest' );
$rule = array( 'vendor/bin/phpunit', '--no-progress', '--filter', 'SyncPlanLockTest' );
$nc   = array( 'vendor/bin/phpunit', '--no-progress', '--filter', 'SyncPlanRulesTest' );
$clip = array( 'vendor/bin/phpunit', '--no-progress', '-c', 'tests/integration/phpunit.xml.dist', '--filter', '/[^A-Za-z0-9_]SyncMediaTest::testANewVideoWithANewPosterImageThatHangsUnderItGoesOverAndBack( |$)/' );
$i4   = static fn( string $test ): array => array( 'vendor/bin/phpunit', '--no-progress', '-c', 'tests/integration/phpunit.xml.dist', '--filter', '/[^A-Za-z0-9_]SyncCodeWithoutEntranceTest::' . $test . '( |$)/' );
$wb   = static fn( string $test ): array => array( 'vendor/bin/phpunit', '--no-progress', '-c', 'tests/integration/phpunit.xml.dist', '--filter', '/[^A-Za-z0-9_]SyncWayBackWithoutWriterTest::' . $test . '( |$)/' );
$wt   = static fn( string $test ): array => array( 'vendor/bin/phpunit', '--no-progress', '--filter', '/[^A-Za-z0-9_]SyncWritersTest::' . $test . '( |$)/' );
$nct  = static fn( string $test ): array => array( 'vendor/bin/phpunit', '--no-progress', '--filter', '/[^A-Za-z0-9_]SyncPlanRulesTest::' . $test . '( |$)/' );
$oft  = static fn( string $test ): array => array( 'vendor/bin/phpunit', '--no-progress', '--filter', '/[^A-Za-z0-9_]SyncWriterOfTest::' . $test . '( |$)/' );
$plt  = static fn( string $test ): array => array( 'vendor/bin/phpunit', '--no-progress', '--filter', '/[^A-Za-z0-9_]SyncPlanLockTest::' . $test . '( |$)/' );
$srt  = static fn( string $test ): array => array( 'vendor/bin/phpunit', '--no-progress', '--filter', '/[^A-Za-z0-9_]SyncRunTest::' . $test . '( |$)/' );
$sel  = static fn( string $test ): array => array( 'vendor/bin/phpunit', '--no-progress', '--filter', '/[^A-Za-z0-9_]SyncEntranceLoadTest::' . $test . '( |$)/' );
$spk  = static fn( string $test ): array => array( 'vendor/bin/phpunit', '--no-progress', '--filter', '/[^A-Za-z0-9_]SyncPackersTest::' . $test . '( |$)/' );

$sw = 'includes/sync/class-sync-writers.php';
$en = 'includes/sync/class-sync-engine.php';
$pu = 'includes/sync/class-sync-push.php';
$rv = 'includes/sync/class-sync-revert.php';
$pw = 'includes/sync/class-sync-post-writer.php';
$ex = 'includes/sync/class-sync-export.php';
$pk = 'includes/sync/class-sync-packers.php';

return array(
	array(
		'id'      => 'naht/n-doppelt',
		'clause'  => 'register(): a kind or subtype registered already is refused',
		'file'    => $sw,
		'search'  => "\t\tif ( count( \$once ) !== count( \$taken ) ) {",
		'replace' => "\t\tif ( false && count( \$once ) !== count( \$taken ) ) {",
		'run'     => $unit,
		'expect'  => '/with data set "a subtype twice"/',
	),
	array(
		'id'      => 'naht/n-etappe',
		'clause'  => 'register(): a subtype whose entry has a stage is refused',
		'file'    => $sw,
		'search'  => "\t\t\tif ( \$kind === \$entry['kind'] && isset( \$entry['stage'] ) && in_array(",
		'replace' => "\t\t\tif ( false && \$kind === \$entry['kind'] && isset( \$entry['stage'] ) && in_array(",
		'run'     => $unit,
		'expect'  => '/with data set "an entry with a stage \(Kinds :159\)"/',
	),
	array(
		'id'      => 'naht/n-klasse',
		'clause'  => 'register(): a class that is not loaded is refused',
		'file'    => $sw,
		'search'  => "\t\tif ( ! is_string( \$class ) || ! class_exists( \$class ) ) {",
		'replace' => "\t\tif ( false && ( ! is_string( \$class ) || ! class_exists( \$class ) ) ) {",
		'run'     => $unit,
		'expect'  => '/with data set "no class, whole"/',
	),
	array(
		'id'      => 'naht/n-ganz-und-teil',
		'clause'  => 'register(): a kind is registered whole or by subtype, never both',
		'file'    => $sw,
		'search'  => "\t\tif ( in_array( self::WHOLE, \$once, true ) && count( \$once ) > 1 ) {",
		'replace' => "\t\tif ( false && in_array( self::WHOLE, \$once, true ) && count( \$once ) > 1 ) {",
		'run'     => $unit,
		'expect'  => '/with data set "whole after a subtype"/',
	),
	array(
		'id'      => 'naht/n-free-liste',
		'clause'  => 'the list of this plugin registers post',
		'file'    => $en,
		'search'  => 'foreach ( self::WRITERS as $kind => $writer ) {',
		'replace' => 'foreach ( array_slice( self::WRITERS, 1 ) as $kind => $writer ) {',
		'run'     => $unit,
		'expect'  => '/testAFreshProcessThatLoadsTheEngineHasEveryKindWhole/',
	),
	array(
		'id'      => 'naht/n-free-klasse',
		'clause'  => 'the list of this plugin gives each kind its class of WRITERS, post by its subtypes (Zweig 7)',
		'file'    => $en,
		'search'  => "\t\t\tAB_MCP_Sync_Writers::register( \$kind, 'post' === \$kind ? AB_MCP_Sync_Post_Writer::TYPES : AB_MCP_Sync_Writers::WHOLE, \$writer );",
		'replace' => "\t\t\tAB_MCP_Sync_Writers::register( \$kind, 'post' === \$kind ? AB_MCP_Sync_Post_Writer::TYPES : AB_MCP_Sync_Writers::WHOLE, array( 'post' => 'AB_MCP_Sync_Attachment_Writer', 'attachment' => 'AB_MCP_Sync_Post_Writer' )[ \$kind ] ?? \$writer );",
		'run'     => $unit,
		'expect'  => '/testTheWritersOfThisPluginAreTheWritersOfTheEngineForEveryKindAndSubtype/',
	),
	array(
		'id'      => 'naht/n-writer-untertyp',
		'clause'  => 'writer(): with a subtype, the class registered for it',
		'file'    => $en,
		'search'  => "\t\treturn AB_MCP_Sync_Writers::of( \$kind, (string) \$subtype );",
		'replace' => "\t\treturn AB_MCP_Sync_Writers::of( \$kind, '' );",
		'run'     => $unit,
		'expect'  => '/testWriterAsksTheRegistrationBySubtype/',
	),
	array(
		'id'      => 'naht/n-untertyp',
		'clause'  => 'subtype_in(): the subtype of a journal from its identity, not post',
		'file'    => $en,
		'search'  => "\t\t\$subtype = \$journal['object']['identity']['post_type'] ?? \$journal['object']['identity']['taxonomy'] ?? \$journal['object']['identity']['name'] ?? '';",
		'replace' => "\t\t\$subtype = 'post';",
		'run'     => $of,
		'expect'  => '/testAJournalOfAKindRegisteredBySubtypeGivesTheClassOfItsSubtype/',
	),
	array(
		'id'      => 'naht/n-untertyp-leer',
		'clause'  => 'subtype_in(): the subtype of a journal from its identity, not none',
		'file'    => $en,
		'search'  => "\t\t\$subtype = \$journal['object']['identity']['post_type'] ?? \$journal['object']['identity']['taxonomy'] ?? \$journal['object']['identity']['name'] ?? '';",
		'replace' => "\t\t\$subtype = '';",
		'run'     => $of,
		'expect'  => '/testAJournalOfAKindRegisteredBySubtypeGivesTheClassOfItsSubtype/',
	),
	array(
		'id'      => 'naht/n-verdict',
		'clause'  => 'verdict(): an entry of a kind without a writer is locked with the sentence of the core',
		'file'    => $pu,
		'search'  => "\t\tif ( null === \$w ) {\n\t\t\t/* translators: %s: kind of the object, as the tools name it. */",
		'replace' => "\t\t\$w = \$w ?? ( AB_MCP_Sync_Engine::WRITERS[ (string) \$entry['kind'] ] ?? null );\n\t\tif ( null === \$w ) {\n\t\t\t/* translators: %s: kind of the object, as the tools name it. */",
		'run'     => $rule,
		'expect'  => '/testAKindWithoutAWriterIsLockedWithTheSentenceOfTheCore/',
	),
	array(
		'id'      => 'naht/n-nc-539',
		'clause'  => 'plan(): a new attachment counts as a parent the run creates by the rule made_in_posts() of its writer',
		'file'    => $pu,
		'search'  => "\t\treturn 'post' === \$item['kind'] || self::writer_rule( \$item, 'made_in_posts', array( \$item ), false );",
		'replace' => "\t\treturn 'post' === \$item['kind'];",
		'run'     => $clip,
		'expect'  => '/testANewVideoWithANewPosterImageThatHangsUnderItGoesOverAndBack/',
	),
	array(
		'id'      => 'naht/n-nc-545',
		'clause'  => 'plan(): an attachment whose weak parent the run creates hangs under it by the rule weak_parent() of its writer',
		'file'    => $pu,
		'search'  => "self::writer_rule( \$item, 'weak_parent', array( \$item, \$n, \$made_posts ), array( \$item, array() ) );",
		'replace' => "array( \$item, array() );",
		'run'     => $clip,
		'expect'  => '/testANewVideoWithANewPosterImageThatHangsUnderItGoesOverAndBack/',
	),
	array(
		'id'      => 'naht/n-nc-680',
		'clause'  => 'plan(): the identity of a term that is not here, for the reserve of its backup, by the rule absent_identity() of its writer',
		'file'    => $pu,
		'search'  => "\t\treturn self::writer_rule( \$item, 'absent_identity', array( \$item ), array( 'post_type' => (string) ( \$item['subtype'] ?? '' ), 'post_name' => (string) \$item['staging_ref'], 'theme' => '' ) );",
		'replace' => "\t\treturn array( 'post_type' => (string) ( \$item['subtype'] ?? '' ), 'post_name' => (string) \$item['staging_ref'], 'theme' => '' );",
		'run'     => $nc,
		'expect'  => '/testTheIdentityOfAnObjectThatIsNotHereIsByTheRuleOfATermElseTheFormOfAPost/',
	),
	array(
		'id'      => 'naht/n-code-vor',
		'clause'  => 'run_write(): a step of the code by the forward entrance of the engine, its stage failed without it',
		'file'    => $en,
		'search'  => "\t\t\$unit = self::code_item( \$plan, \$step['seq'] );\n\t\tif ( is_string( \$unit ) ) {\n\t\t\treturn self::fail_step( (int) \$run['run_id'], (int) \$step['seq'], 'planned', \$unit );\n\t\t}\n\t\tif ( null !== \$unit ) {\n\t\t\treturn is_wp_error( \$unit ) ? \$unit : call_user_func( array( self::\$code, 'run' ), \$run, \$step, \$unit );",
		'replace' => "\t\t\$unit = AB_MCP_Sync_Code_Ops::item( \$plan, \$step['seq'] );\n\t\tif ( null !== \$unit ) {\n\t\t\treturn is_wp_error( \$unit ) ? \$unit : AB_MCP_Sync_Code_Ops::run( \$run, \$step, \$unit );",
		'run'     => $i4( 'testWithoutTheForwardEntranceAStepOfTheCodeFailsAndNothingIsStagedOrSwapped' ),
		'expect'  => '/testWithoutTheForwardEntranceAStepOfTheCodeFailsAndNothingIsStagedOrSwapped/',
	),
	array(
		'id'      => 'naht/n-code-pruefung',
		'clause'  => 'written(): the check of a step of the code by the forward entrance of the engine, a finding without it',
		'file'    => $en,
		'search'  => "\t\t\$unit = self::code_item( \$run['plan'], \$one['seq'] );\n\t\tif ( null !== \$unit ) {\n\t\t\t\$found = is_wp_error( \$unit ) ? \$unit->get_error_message() : ( is_string( \$unit ) ? \$unit : call_user_func( array( self::\$code, 'finding' ), \$one, \$unit, \$until ) );",
		'replace' => "\t\t\$unit = AB_MCP_Sync_Code_Ops::item( \$run['plan'], \$one['seq'] );\n\t\tif ( null !== \$unit ) {\n\t\t\t\$found = is_wp_error( \$unit ) ? \$unit->get_error_message() : AB_MCP_Sync_Code_Ops::finding( \$one, \$unit, \$until );",
		'run'     => $i4( 'testWithoutTheForwardEntranceTheCheckNamesTheStepsOfTheCodeAsFindings' ),
		'expect'  => '/testWithoutTheForwardEntranceTheCheckNamesTheStepsOfTheCodeAsFindings/',
	),
	array(
		'id'      => 'naht/n-plan-code',
		'clause'  => 'plan(): a plan of the code only by the entrance of the planning, none without it',
		'file'    => $pu,
		'search'  => "\t\t\$code = self::code_plan( 'of', array( \$found, \$entries, \$selection + array( 'accept' => array() ), compact( 'source', 'anchor', 'print', 'report_hash', 'plan_hash', 'existing' ) ) );",
		'replace' => "\t\t\$code = AB_MCP_Sync_Code_Plan::of( \$found, \$entries, \$selection + array( 'accept' => array() ), compact( 'source', 'anchor', 'print', 'report_hash', 'plan_hash', 'existing' ) );",
		'run'     => $i4( 'testWithoutTheEntranceOfThePlanningNoRunOfTheCodeIsPlannedOrBegun' ),
		'expect'  => '/testWithoutTheEntranceOfThePlanningNoRunOfTheCodeIsPlannedOrBegun/',
	),
	array(
		'id'      => 'naht/n-begin-ablehnung',
		'clause'  => 'begin(): with the entrance of the planning the refusal of the packages is not made as an argument',
		'file'    => $pu,
		'search'  => 'static function () { return self::packages_refusal(); } );',
		'replace' => 'self::packages_refusal() );',
		'run'     => $i4( 'testWithTheEntranceOfThePlanningARunOfTheCodeBeginsWithoutMakingTheRefusal' ),
		'expect'  => '/testWithTheEntranceOfThePlanningARunOfTheCodeBeginsWithoutMakingTheRefusal/',
	),
	array(
		'id'      => 'naht/n-inhalte-ohne-platz',
		'clause'  => 'code_item(): without the entrance the text only for a plan of the code, a run of the contents goes on',
		'file'    => $en,
		'search'  => "return array_key_exists( 'code', \$plan ) ? sprintf( __( 'No step of this version writes the kind %s.', 'alphabridge-mcp' ), 'code' ) : null;",
		'replace' => "return sprintf( __( 'No step of this version writes the kind %s.', 'alphabridge-mcp' ), 'code' );",
		'run'     => $i4( 'testWithBothPlacesEmptyANewPostGoesOverAsWithThem' ),
		'expect'  => '/testWithBothPlacesEmptyANewPostGoesOverAsWithThem/',
	),
	array(
		'id'      => 'naht/n-begin-bind-fest',
		'clause'  => 'begin(): a plan of the code is bound only through the place of the planning, refused without it',
		'file'    => $pu,
		'search'  => "\$bound = self::code_plan( 'bind', array( \$plan, (int) \$run['run_id'] ), static function () { return self::packages_refusal(); } );",
		'replace' => "\$bound = AB_MCP_Sync_Code_Plan::bind( \$plan, (int) \$run['run_id'] );",
		'run'     => $i4( 'testWithoutTheEntranceOfThePlanningNoRunOfTheCodeIsPlannedOrBegun' ),
		'expect'  => '/testWithoutTheEntranceOfThePlanningNoRunOfTheCodeIsPlannedOrBegun/',
	),
	array(
		'id'      => 'naht/n-platz-engine-wert',
		'clause'  => 'admit_code() of the engine: only a class that is loaded takes the place',
		'file'    => $en,
		'search'  => 'self::$code = $whole ? $code : null;',
		'replace' => 'self::$code = is_string( $code ) ? $code : null;',
		'run'     => $sel( 'testAnEntranceThatIsNotLoadedOrNoCallableLeavesItsPlaceEmptyAndTheCoreAnswersAsWithoutIt' ),
		'expect'  => '/testAnEntranceThatIsNotLoadedOrNoCallableLeavesItsPlaceEmptyAndTheCoreAnswersAsWithoutIt/',
	),
	array(
		'id'      => 'naht/n-platz-push-wert',
		'clause'  => 'admit_code() of Push: only a class that is loaded takes the place of the planning',
		'file'    => $pu,
		'search'  => 'self::$code = $whole ? $code : null;',
		'replace' => 'self::$code = is_string( $code ) ? $code : null;',
		'run'     => $sel( 'testAnEntranceThatIsNotLoadedOrNoCallableLeavesItsPlaceEmptyAndTheCoreAnswersAsWithoutIt' ),
		'expect'  => '/testAnEntranceThatIsNotLoadedOrNoCallableLeavesItsPlaceEmptyAndTheCoreAnswersAsWithoutIt/',
	),
	array(
		'id'      => 'naht/n-platz-rueckweg-wert',
		'clause'  => 'admit() of the way back: only a call of a loaded class and a method of it takes the place',
		'file'    => $rv,
		'search'  => 'self::$entrance = $call && method_exists( $entrance[0], $entrance[1] ) && is_callable( $entrance ) ? $entrance : null;',
		'replace' => 'self::$entrance = $entrance;',
		'run'     => $sel( 'testAnEntranceThatIsNotLoadedOrNoCallableLeavesItsPlaceEmptyAndTheCoreAnswersAsWithoutIt' ),
		'expect'  => '/testAnEntranceThatIsNotLoadedOrNoCallableLeavesItsPlaceEmptyAndTheCoreAnswersAsWithoutIt/',
	),
	array(
		'id'      => 'naht/u14-absage',
		'clause'  => 'left_out(): where the backups of a closed run are no longer in the protected store, the plan of its way back is refused (ab_mcp_sync_revert_backups_gone), not planned on',
		'file'    => $rv,
		'search'  => "\t\t\tif ( ! \$has ) {",
		'replace' => "\t\t\tif ( false ) {",
		'run'     => $wb( 'testAWayBackOfARunWhoseBackupsAreGoneIsRefusedInThePreviewBeforeTheWriterIsAsked' ),
		'expect'  => '/testAWayBackOfARunWhoseBackupsAreGoneIsRefusedInThePreviewBeforeTheWriterIsAsked/',
	),
	array(
		'id'      => 'naht/n-p3-objekt',
		'clause'  => 'run_post(): phase 7 empties each written object by the writer of its journal, with its subtype',
		'file'    => $en,
		'search'  => "\t\t\t\$w                           = self::writer_of( \$journal );",
		'replace' => "\t\t\t\$w                           = self::writer( \$kind, '' );",
		'run'     => $wb( 'testARunOfAPostAndPagesWithPostAloneGoesOverAndBackAndItsWayBackBindsThePost' ),
		'expect'  => '/testARunOfAPostAndPagesWithPostAloneGoesOverAndBackAndItsWayBackBindsThePost/',
	),
	array(
		'id'      => 'naht/n-p3-taxonomien',
		'clause'  => 'run_post(): phase 7 empties the taxonomies of each writer registered, whole or by subtype',
		'file'    => $en,
		'search'  => "\t\t\t\t\$w = self::writer( \$kind, \$subtype );",
		'replace' => "\t\t\t\t\$w = self::writer( \$kind, '' );",
		'run'     => $wb( 'testARunOfAPostAndPagesWithPostAloneGoesOverAndBackAndItsWayBackBindsThePost' ),
		'expect'  => '/testARunOfAPostAndPagesWithPostAloneGoesOverAndBackAndItsWayBackBindsThePost/',
	),
	array(
		'id'      => 'naht/n-p3-pruefung',
		'clause'  => 'written(): the check of the run hashes each written object by the writer of its journal, with its subtype',
		'file'    => $en,
		'search'  => "\t\t\$w       = self::writer_of( (array) \$one['parts'] );",
		'replace' => "\t\t\$w       = self::writer( (string) ( \$one['parts']['object']['kind'] ?? 'post' ), '' );",
		'run'     => $wb( 'testARunOfAPostAndPagesWithPostAloneGoesOverAndBackAndItsWayBackBindsThePost' ),
		'expect'  => '/testARunOfAPostAndPagesWithPostAloneGoesOverAndBackAndItsWayBackBindsThePost/',
	),
	array(
		'id'      => 'naht/n-p3-paar-neu',
		'clause'  => 'pair_for_new(): the pair of a new object is based on its hash by the writer of its subtype',
		'file'    => $en,
		'search'  => "\t\t\$w    = self::writer( \$item['kind'], \$item['subtype'] );",
		'replace' => "\t\t\$w    = self::writer( \$item['kind'], '' );",
		'run'     => $wb( 'testARunOfAPostAndPagesWithPostAloneGoesOverAndBackAndItsWayBackBindsThePost' ),
		'expect'  => '/testARunOfAPostAndPagesWithPostAloneGoesOverAndBackAndItsWayBackBindsThePost/',
	),
	array(
		'id'      => 'naht/n-p3-zeile',
		'clause'  => 'row_now(): the token of a way back binds the row of an object by the writer of its journal, with its subtype',
		'file'    => $rv,
		'search'  => "\t\t\$w = AB_MCP_Sync_Engine::writer_of( array( 'object' => \$object ) );",
		'replace' => "\t\t\$w = AB_MCP_Sync_Engine::writer( isset( \$object['kind'] ) ? (string) \$object['kind'] : 'post', '' );",
		'run'     => $wb( 'testARunOfAPostAndPagesWithPostAloneGoesOverAndBackAndItsWayBackBindsThePost' ),
		'expect'  => '/testARunOfAPostAndPagesWithPostAloneGoesOverAndBackAndItsWayBackBindsThePost/',
	),
	array(
		'id'      => 'naht/n-eingang-aktion',
		'clause'  => 'the end of the engine fires the action ab_mcp_sync_writers after the registration of this plugin, where another plugin registers its writers',
		'file'    => $en,
		'search'  => "\ndo_action( 'ab_mcp_sync_writers' );\n",
		'replace' => "\n",
		'run'     => $wt( 'testAKindRegisteredAtTheActionStandsAfterTheKindsOfThisPluginAndTheActionRunsOnceAsPushAndTheWayBackLoad' ),
		'expect'  => '/testAKindRegisteredAtTheActionStandsAfterTheKindsOfThisPluginAndTheActionRunsOnceAsPushAndTheWayBackLoad/',
	),
	array(
		'id'      => 'naht/n-eingang-ablehnung',
		'clause'  => 'register() notes each refusal it answers, readable through refused()',
		'file'    => $sw,
		'search'  => "\n\t\t\tself::\$refusals[] = array( 'kind' => \$kind, 'code' => \$refused->get_error_code(), 'message' => \$refused->get_error_message() );\n",
		'replace' => "\n",
		'run'     => $wt( 'testARegistrationAtTheActionOfAKindRegisteredAlreadyIsRefusedReadablyAndOverwritesNothing' ),
		'expect'  => '/testARegistrationAtTheActionOfAKindRegisteredAlreadyIsRefusedReadablyAndOverwritesNothing/',
	),
	array(
		'id'      => 'naht/n-b2-eltern',
		'clause'  => 'planned_parents(): the check before the first write asks the rule planned_parent() of the writer of the subtype of an item (B2)',
		'file'    => $en,
		'search'  => "\t\t\t\$w = self::writer( isset( \$one['kind'] ) ? (string) \$one['kind'] : '', \$one['subtype'] ?? null );",
		'replace' => "\t\t\t\$w = self::writer( isset( \$one['kind'] ) ? (string) \$one['kind'] : '', '' );",
		'run'     => $nct( 'testThePlannedParentsAskTheWriterOfTheSubtypeOfEachTerm' ),
		'expect'  => '/testThePlannedParentsAskTheWriterOfTheSubtypeOfEachTerm/',
	),
	array(
		'id'      => 'naht/n-b2-liveref',
		'clause'  => 'live_ref_of(): the way back reads the object of a journal by the writer of its subtype (B2)',
		'file'    => $rv,
		'search'  => "\t\t\$ref = AB_MCP_Sync_Engine::live_of( AB_MCP_Sync_Engine::writer_of( array( 'object' => \$object ) ), \$object['live_ref'] );",
		'replace' => "\t\t\$ref = AB_MCP_Sync_Engine::live_of( AB_MCP_Sync_Engine::writer( (string) ( \$object['kind'] ?? 'post' ), '' ), \$object['live_ref'] );",
		'run'     => $oft( 'testTheWayBackReadsTheObjectOfAJournalByTheWriterOfItsSubtype' ),
		'expect'  => '/testTheWayBackReadsTheObjectOfAJournalByTheWriterOfItsSubtype/',
	),
	array(
		'id'      => 'naht/g71-post-ganz',
		'clause'  => 'the list of this plugin registers post by its subtypes, never whole (T7-1, Zweig 7)',
		'file'    => $en,
		'search'  => "\t\t\tAB_MCP_Sync_Writers::register( \$kind, 'post' === \$kind ? AB_MCP_Sync_Post_Writer::TYPES : AB_MCP_Sync_Writers::WHOLE, \$writer );",
		'replace' => "\t\t\tAB_MCP_Sync_Writers::register( \$kind, AB_MCP_Sync_Writers::WHOLE, \$writer );",
		'run'     => $wt( 'testPostIsRegisteredBySubtypeAndNeverWhole' ),
		'expect'  => '/testPostIsRegisteredBySubtypeAndNeverWhole/',
	),
	array(
		'id'      => 'naht/g71-typen-target',
		'clause'  => 'target_of(): a type the class does not name is refused (post:other_kind), also where the core asks this class for it (T7-3, Zweig 7)',
		'file'    => $pw,
		'search'  => "\t\tif ( ! in_array( \$type, static::TYPES, true ) ) {\n\t\t\t// A type of another kind",
		'replace' => "\t\tif ( false ) {\n\t\t\t// A type of another kind",
		'run'     => $plt( 'testTheClassOfThisPluginRegisteredForATypeOfProRefusesItByItsTypes' ),
		'expect'  => '/testTheClassOfThisPluginRegisteredForATypeOfProRefusesItByItsTypes/',
	),
	array(
		'id'      => 'naht/g71-static-satz',
		'clause'  => 'plan_lock(): the sentence of the types names the types of the class the core asks (static::TYPES; P-T4b-2)',
		'file'    => $pw,
		'search'  => "implode( ', ', static::TYPES ), (string) ( \$entry['subtype'] ?? '' ) ), 'Z8d' );",
		'replace' => "implode( ', ', self::TYPES ), (string) ( \$entry['subtype'] ?? '' ) ), 'Z8d' );",
		'run'     => $plt( 'testAnAnswerOfAHookOfASubclassOutsideItsContractRefusesAndEachHookIsAskedOfTheSubclass' ),
		'expect'  => '/testAnAnswerOfAHookOfASubclassOutsideItsContractRefusesAndEachHookIsAskedOfTheSubclass/',
	),
	array(
		'id'      => 'naht/g71-static-named',
		'clause'  => 'target_of(): a term whose name is not its slug waits for the taxonomies the class the core asks reads by their names (static::NAMED_TAXONOMIES; P-T4b-2)',
		'file'    => $pw,
		'search'  => "\t\t\t\tif ( in_array( \$taxonomy, static::NAMED_TAXONOMIES, true ) && ( ! isset( \$term['name'] ) || self::bytes( \$term['name'] ) !== self::bytes( \$term['slug'] ) ) ) {",
		'replace' => "\t\t\t\tif ( in_array( \$taxonomy, self::NAMED_TAXONOMIES, true ) && ( ! isset( \$term['name'] ) || self::bytes( \$term['name'] ) !== self::bytes( \$term['slug'] ) ) ) {",
		'run'     => $srt( 'testWhatTheEngineOfThePostDoesNotCarryToItsEndIsRefusedWithItsLock' ),
		'expect'  => '/testWhatTheEngineOfThePostDoesNotCarryToItsEndIsRefusedWithItsLock/',
	),
	array(
		'id'      => 'naht/g71-static-cache',
		'clause'  => 'post_write(): the caches of the terms of each taxonomy of the class the core asks (static::TAXONOMIES; P-T4b-2)',
		'file'    => $pw,
		'search'  => "\t\tforeach ( static::TAXONOMIES as \$taxonomy ) {",
		'replace' => "\t\tforeach ( self::TAXONOMIES as \$taxonomy ) {",
		'run'     => $plt( 'testAnAnswerOfAHookOfASubclassOutsideItsContractRefusesAndEachHookIsAskedOfTheSubclass' ),
		'expect'  => '/testAnAnswerOfAHookOfASubclassOutsideItsContractRefusesAndEachHookIsAskedOfTheSubclass/',
	),
	array(
		'id'      => 'naht/g71-haken-plan-lock',
		'clause'  => 'plan_lock(): the hook type_plan_lock() of the class the core asks is asked (P-T4b-3)',
		'file'    => $pw,
		'search'  => "\t\t\$held = static::type_plan_lock( \$entry, \$lock );",
		'replace' => "\t\t\$held = null;",
		'run'     => $plt( 'testAnAnswerOfAHookOfASubclassOutsideItsContractRefusesAndEachHookIsAskedOfTheSubclass' ),
		'expect'  => '/testAnAnswerOfAHookOfASubclassOutsideItsContractRefusesAndEachHookIsAskedOfTheSubclass/',
	),
	array(
		'id'      => 'naht/g71-haken-precheck',
		'clause'  => 'precheck(): the hook type_precheck() of the class the core asks is asked (P-T4b-3)',
		'file'    => $pw,
		'search'  => "\t\t\$refusal = static::type_precheck( \$prepared, \$live_id, \$live, \$current );",
		'replace' => "\t\t\$refusal = null;",
		'run'     => $plt( 'testAnAnswerOfAHookOfASubclassOutsideItsContractRefusesAndEachHookIsAskedOfTheSubclass' ),
		'expect'  => '/testAnAnswerOfAHookOfASubclassOutsideItsContractRefusesAndEachHookIsAskedOfTheSubclass/',
	),
	array(
		'id'      => 'naht/g71-haken-post-write',
		'clause'  => 'post_write(): the hook type_post_write() of the class the core asks is asked (P-T4b-3)',
		'file'    => $pw,
		'search'  => "\t\t\$extra = static::type_post_write( \$type );",
		'replace' => "\t\t\$extra = array( 'done' => array(), 'whole' => false );",
		'run'     => $plt( 'testAnAnswerOfAHookOfASubclassOutsideItsContractRefusesAndEachHookIsAskedOfTheSubclass' ),
		'expect'  => '/testAnAnswerOfAHookOfASubclassOutsideItsContractRefusesAndEachHookIsAskedOfTheSubclass/',
	),
	array(
		'id'      => 'naht/g71-haken-restore',
		'clause'  => 'restore_row(): the hook type_restore() of the class the core asks is asked (P-T4b-3)',
		'file'    => $pw,
		'search'  => "\t\t\$held = static::type_restore( \$live_id, \$backup, \$current );",
		'replace' => "\t\t\$held = null;",
		'run'     => $plt( 'testAnAnswerOfAHookOfASubclassOutsideItsContractRefusesAndEachHookIsAskedOfTheSubclass' ),
		'expect'  => '/testAnAnswerOfAHookOfASubclassOutsideItsContractRefusesAndEachHookIsAskedOfTheSubclass/',
	),
	array(
		'id'      => 'naht/g71-vertrag-plan-lock',
		'clause'  => 'hook_breach(): type_plan_lock() is taken only as a lock as verdict() makes it, not as any array with locked (Codex round 7.1, KLEIN 1)',
		'file'    => $pw,
		'search'  => "\t\t\t\$kept   = null === \$answer || ( null !== \$lock && ",
		'replace' => "\t\t\t\$kept   = null === \$answer || is_array( \$answer['locked'] ?? null ) || ( null !== \$lock && ",
		'run'     => $plt( 'testThePlanTakesFromTheHookOfASubclassOnlyALockAsTheCoreMakesIt' ),
		'expect'  => '/testThePlanTakesFromTheHookOfASubclassOnlyALockAsTheCoreMakesIt/',
	),
	array(
		'id'      => 'naht/g71-vertrag-precheck',
		'clause'  => 'hook_breach(): type_precheck() is taken only as null or a WP_Error (Codex round 7.1)',
		'file'    => $pw,
		'search'  => "\t\t\t\$kept = null === \$answer || is_wp_error( \$answer );",
		'replace' => "\t\t\t\$kept = true;",
		'run'     => $plt( 'testTheCheckBeforeTheFirstPartTakesFromTheHookOfASubclassOnlyNullOrARefusal' ),
		'expect'  => '/testTheCheckBeforeTheFirstPartTakesFromTheHookOfASubclassOnlyNullOrARefusal/',
	),
	array(
		'id'      => 'naht/g71-vertrag-restore',
		'clause'  => 'hook_breach(): type_restore() is taken only with a state that leaves the row (left, check_needed) and its note, not restored (Codex round 7.1, HOCH 1)',
		'file'    => $pw,
		'search'  => "&& in_array( \$answer['state'], \$leaves, true ) && is_string( \$answer['note'] ) && '' !== \$answer['note'] );",
		'replace' => "&& is_string( \$answer['state'] ) && is_string( \$answer['note'] ) );",
		'run'     => $plt( 'testTheWayBackOfTheRowTakesFromTheHookOfASubclassOnlyAStateThatLeavesTheRow' ),
		'expect'  => '/testTheWayBackOfTheRowTakesFromTheHookOfASubclassOnlyAStateThatLeavesTheRow/',
	),
	array(
		'id'      => 'naht/g71-vertrag-post-write',
		'clause'  => 'hook_breach(): type_post_write() is taken only with whole a bool (Codex round 7.1, MITTEL 1)',
		'file'    => $pw,
		'search'  => "&& array_filter( \$answer['done'], 'is_string' ) === \$answer['done'] && is_bool( \$answer['whole'] );",
		'replace' => "&& array_filter( \$answer['done'], 'is_string' ) === \$answer['done'];",
		'run'     => $plt( 'testPostWriteTakesFromTheHookOfASubclassOnlyItsContractElseEmptiesThePageCacheOfTheWholeSite' ),
		'expect'  => '/testPostWriteTakesFromTheHookOfASubclassOnlyItsContractElseEmptiesThePageCacheOfTheWholeSite/',
	),
	array(
		'id'      => 'naht/g71-vertrag-ganze-site',
		'clause'  => 'post_write(): an answer of type_post_write() outside its contract empties the page cache of the whole site (Codex round 7.1, MITTEL 1)',
		'file'    => $pw,
		'search'  => "\t\t\t// An answer outside the contract: every page, as a precaution.\n\t\t\t\$extra = array(\n\t\t\t\t'done'  => array(),\n\t\t\t\t'whole' => true,",
		'replace' => "\t\t\t// An answer outside the contract: every page, as a precaution.\n\t\t\t\$extra = array(\n\t\t\t\t'done'  => array(),\n\t\t\t\t'whole' => false,",
		'run'     => $plt( 'testPostWriteTakesFromTheHookOfASubclassOnlyItsContractElseEmptiesThePageCacheOfTheWholeSite' ),
		'expect'  => '/testPostWriteTakesFromTheHookOfASubclassOnlyItsContractElseEmptiesThePageCacheOfTheWholeSite/',
	),
	array(
		'id'      => 'naht/g71-vertrag-zustand',
		'clause'  => 'hook_breach(): the data of the refusal name a state the way back does not leave the row in (Codex round 7.1)',
		'file'    => $pw,
		'search'  => "\t\t\t\$breach['state'] = \$answer['state'];",
		'replace' => "\t\t\tunset( \$breach['state'] );",
		'run'     => $plt( 'testTheWayBackOfTheRowTakesFromTheHookOfASubclassOnlyAStateThatLeavesTheRow' ),
		'expect'  => '/testTheWayBackOfTheRowTakesFromTheHookOfASubclassOnlyAStateThatLeavesTheRow/',
	),
	array(
		'id'      => 'naht/g72-plan-rank',
		'clause'  => 'order(): the plan asks the rank of the writer of each object (its rule plan_rank()), not the names of types (T7-5, Zweig 7, T5)',
		'file'    => $pu,
		'search'  => "\t\t\t\t\t\$rank = self::writer_rule( \$items[ \$n ], 'plan_rank', array( \$items[ \$n ] ), 0 );",
		'replace' => "\t\t\t\t\t\$rank = 0;",
		'run'     => $srt( 'testThePlanIsOrderedByTheRankOfTheWriter' ),
		'expect'  => '/testThePlanIsOrderedByTheRankOfTheWriter/',
	),
	array(
		'id'      => 'naht/g72-phase-sieben',
		'clause'  => 'run_post(): a written object without a writer is skipped and named, never emptied by a writer it does not have (T7-7, Zweig 7, T5)',
		'file'    => $en,
		'search'  => "\t\t\tif ( null === \$w ) {\n\t\t\t\t\$result['skipped'][] = \$ids[ \$i ][3];",
		'replace' => "\t\t\tif ( false ) {\n\t\t\t\t\$result['skipped'][] = \$ids[ \$i ][3];",
		'run'     => array( 'vendor/bin/phpunit', '--no-progress', '-c', 'tests/integration/phpunit.xml.dist', '--filter', '/[^A-Za-z0-9_]SyncPlanWithoutWriterTest::testPhaseSevenSkipsAndNamesAWrittenObjectWithoutAWriterAndCountsTheEmptiedApart( |$)/' ),
		'expect'  => '/testPhaseSevenSkipsAndNamesAWrittenObjectWithoutAWriterAndCountsTheEmptiedApart/',
	),
	array(
		'id'      => 'naht/g7r3-typen-restore-row',
		'clause'  => 'restore_row(): a backup or row here of a type the class the core asks does not write leaves the row, with the sentence of the types (type_refusal(); Codex R3, R3-1)',
		'file'    => $pw,
		'search'  => "\t\t\$foreign = self::type_refusal( array( \$backup['post_type'] ?? null ), array( \$current['row']['post_type'] ?? false ) );",
		'replace' => "\t\t\$foreign = null;",
		'run'     => $plt( 'testTheClassOfThisPluginPutsNothingBackOfAPostOfATypeItDoesNotWrite' ),
		'expect'  => '/testTheClassOfThisPluginPutsNothingBackOfAPostOfATypeItDoesNotWrite/',
	),
	array(
		'id'      => 'naht/g7r3-typen-restore-part',
		'clause'  => 'restore_part(): a backup or post here of a type the class the core asks does not write, or a backup without its type, leaves the part (type_refusal(); Codex R3, R3-1)',
		'file'    => $pw,
		'search'  => "\t\t\$foreign = self::type_refusal( array( \$backup['row']['post_type'] ?? null ), array( false === \$here ? null : ( \$here ?? false ) ) );",
		'replace' => "\t\t\$foreign = null;",
		'run'     => $plt( 'testTheClassOfThisPluginPutsNothingBackOfAPostOfATypeItDoesNotWrite' ),
		'expect'  => '/testTheClassOfThisPluginPutsNothingBackOfAPostOfATypeItDoesNotWrite/',
	),
	array(
		'id'      => 'naht/g7r3-typen-restore-right',
		'clause'  => 'restore_right(): a backup or post here of a type the class the core asks does not write is answered with the sentence of the types, before any right (type_refusal(); Codex R3, R3-1)',
		'file'    => $pw,
		'search'  => "\t\t\$foreign = self::type_refusal( array( \$backup['row']['post_type'] ?? null ), array( isset( \$now['row'] ) ? ( \$now['row']['post_type'] ?? false ) : null ) );",
		'replace' => "\t\t\$foreign = null;",
		'run'     => $plt( 'testTheClassOfThisPluginPutsNothingBackOfAPostOfATypeItDoesNotWrite' ),
		'expect'  => '/testTheClassOfThisPluginPutsNothingBackOfAPostOfATypeItDoesNotWrite/',
	),
	array(
		'id'      => 'naht/g7r3-typen-post-write',
		'clause'  => 'post_write(): a post of a type the class the core asks does not write empties the page cache of the whole site, as after an answer of its hook outside the contract (type_refusal(); Codex R3, R3-1)',
		'file'    => $pw,
		'search'  => "\t\tif ( null !== self::type_refusal( array(), array( false === \$type ? null : ( \$type ?? false ) ) ) || null !== self::hook_breach( 'type_post_write', \$extra ) ) {",
		'replace' => "\t\tif ( null !== self::hook_breach( 'type_post_write', \$extra ) ) {",
		'run'     => $plt( 'testPhaseSevenOfTheClassOfThisPluginEmptiesTheWholeSiteAfterATypeItDoesNotWrite' ),
		'expect'  => '/testPhaseSevenOfTheClassOfThisPluginEmptiesTheWholeSiteAfterATypeItDoesNotWrite/',
	),
	array(
		'id'      => 'naht/g82-ohne-packer',
		'clause'  => 'make(): without the packer of code a package of code is refused at its first call with the refusal of no packer, before its arguments are read (V8-2, T8.2-1, part 8.2a of the move)',
		'file'    => $ex,
		'search'  => "\t\t\tif ( is_wp_error( \$packer ) ) {\n\t\t\t\treturn \$packer;",
		'replace' => "\t\t\tif ( false ) {\n\t\t\t\treturn \$packer;",
		'run'     => $spk( 'testWithoutAPackerAPackageOfCodeIsRefusedAtItsFirstCallAndNothingIsStored' ),
		'expect'  => '/testWithoutAPackerAPackageOfCodeIsRefusedAtItsFirstCallAndNothingIsStored/',
	),
	array(
		'id'      => 'naht/g82-fit-packer',
		'clause'  => 'code_fit(): the files of a unit fit a package by MAX_BYTES of the packer of code, not by a size of the export (V8-2, T8.2-3, part 8.2a of the move)',
		'file'    => $ex,
		'search'  => "\t\t\$max = AB_MCP_Sync_Packers::answer( 'code', \$packer, 'MAX_BYTES' );",
		'replace' => "\t\t\$max = AB_MCP_Sync_Media_Package::MAX_BYTES;",
		'run'     => $spk( 'testThePackerOfCodeIsAskedForTheUnitThePathsAndTheBytes' ),
		'expect'  => '/testThePackerOfCodeIsAskedForTheUnitThePathsAndTheBytes/',
	),
	array(
		'id'      => 'naht/g82-vertrag',
		'clause'  => 'register(): a class that lacks a term of the contract of a packer is refused, nothing registered (V8-2, T8.2-4, part 8.2a of the move)',
		'file'    => $pk,
		'search'  => "\t\tif ( null !== \$missing ) {",
		'replace' => "\t\tif ( false ) {",
		'run'     => $spk( 'testARegistrationWithoutATermOfTheContractOrASecondOneOfThePurposeIsRefusedAndTheFirstStays' ),
		'expect'  => '/testARegistrationWithoutATermOfTheContractOrASecondOneOfThePurposeIsRefusedAndTheFirstStays/',
	),
);
