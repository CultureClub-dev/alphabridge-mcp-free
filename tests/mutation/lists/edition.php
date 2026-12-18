<?php
/**
 * The clauses of the fourth edition value, 'trial' (a trial of AlphaBridge
 * MCP Pro without an active valid licence, ab_mcp_site_edition): the
 * whitelist of the self-description (AB_MCP_REST_Controller::site_meta())
 * and the four places that compare the edition, the box about Pro and the
 * box «On: full power» (AB_MCP_Admin), the refusals of the option guard
 * (AB_MCP_Option_Guard::edition_has()) and the moments of the takeover
 * (AB_MCP_Transfer_Moments::possible()). Per place two entries: one takes
 * 'trial' out of the comparison, one turns the value of the filter into a
 * string again, as before, instead of checking it.
 *
 * AB_MCP_Site_Mode (#156-B1): terms_required() and the record of
 * switch_to_full() check the value as well instead of turning it into a
 * string; one entry each turns it into a string again. 'trial' has no entry
 * there: terms_required() never let it through, a trial stays required as
 * the free edition does, and the record keeps any string as it comes.
 *
 * Held by the unit suite (EditionTrialTest).
 *
 * «KI nur mit Pro» (AB_MCP_Sync_AI_Run): allowed() reads the edition as
 * edition_has() does, one entry takes 'trial' out, one lets a value that is
 * not a string through (without the check and the strict comparison, true
 * equals 'pro'); the four calls of the lock, one entry each, take the lock
 * out: the plan of wp_site_push (not_now()), its steps (change()), the new
 * way back of wp_site_revert (plan()) and that of an interrupted run
 * (interrupted_plan()); of_person() recognises a run the person began, so
 * that its way names the page and never action=next. At the end of the
 * branch: «Take this pair back» begins its way back as the person (H1), and
 * the page offers «Close as checked» for a way back nobody here goes on
 * with (M4). Held by the integration suite (SyncAiRunTest).
 *
 * @package AlphaBridge_MCP
 */

$unit = array( 'vendor/bin/phpunit', '--no-progress', '--filter', 'EditionTrialTest' );

$rc = 'includes/class-rest-controller.php';
$ad = 'includes/class-admin.php';
$og = 'includes/class-option-guard.php';
$mo = 'includes/class-transfer-moments.php';
$sm = 'includes/class-site-mode.php';

$it = static fn( string $test ): array => array( 'vendor/bin/phpunit', '--no-progress', '-c', 'tests/integration/phpunit.xml.dist', '--filter', '/[^A-Za-z0-9_]SyncAiRunTest::' . $test . '( |$)/' );
$ar = 'includes/sync/class-sync-ai-run.php';
$pu = 'includes/sync/class-sync-push.php';
$rv = 'includes/sync/class-sync-revert.php';
$tr = 'includes/class-transfer.php';

return array(
	array(
		'id'      => 'edition/meta-trial',
		'clause'  => 'site_meta(): the whitelist lets trial through',
		'file'    => $rc,
		'search'  => "in_array( \$edition, array( 'free', 'pro', 'agency', 'trial' ), true )",
		'replace' => "in_array( \$edition, array( 'free', 'pro', 'agency' ), true )",
		'run'     => $unit,
		'expect'  => '/testTheSelfDescriptionReportsATrial/',
	),
	array(
		'id'      => 'edition/meta-string',
		'clause'  => 'site_meta(): a value that is not a string is free',
		'file'    => $rc,
		'search'  => "\t\t\$edition = apply_filters( 'ab_mcp_site_edition', 'free' );\n\t\t// Fail closed",
		'replace' => "\t\t\$edition = (string) apply_filters( 'ab_mcp_site_edition', 'free' );\n\t\t// Fail closed",
		'run'     => $unit,
		'expect'  => '/testAnEditionThatIsNotAStringIsFreeInTheSelfDescription/',
	),
	array(
		'id'      => 'edition/pro-box-trial',
		'clause'  => 'pro_box_html(): no box for a trial',
		'file'    => $ad,
		'search'  => "\t\tif ( is_string( \$edition ) && in_array( \$edition, array( 'pro', 'agency', 'trial' ), true ) ) {",
		'replace' => "\t\tif ( is_string( \$edition ) && in_array( \$edition, array( 'pro', 'agency' ), true ) ) {",
		'run'     => $unit,
		'expect'  => '/testATrialIsNotOfferedTheTrialItRuns/',
	),
	array(
		'id'      => 'edition/pro-box-string',
		'clause'  => 'pro_box_html(): a value that is not a string is offered Pro',
		'file'    => $ad,
		'search'  => "\t\t\$edition = apply_filters( 'ab_mcp_site_edition', 'free' );\n\t\tif ( is_string( \$edition )",
		'replace' => "\t\t\$edition = (string) apply_filters( 'ab_mcp_site_edition', 'free' );\n\t\tif ( is_string( \$edition )",
		'run'     => $unit,
		'expect'  => '/testAnEditionThatIsNotAStringIsOfferedPro/',
	),
	array(
		'id'      => 'edition/mode-card-trial',
		'clause'  => 'mode_card_html(): a trial reads the sentence of Pro',
		'file'    => $ad,
		'search'  => "\$writes  = is_string( \$edition ) && in_array( \$edition, array( 'pro', 'agency', 'trial' ), true )",
		'replace' => "\$writes  = is_string( \$edition ) && in_array( \$edition, array( 'pro', 'agency' ), true )",
		'run'     => $unit,
		'expect'  => '/testATrialReadsWhatProWrites/',
	),
	array(
		'id'      => 'edition/mode-card-string',
		'clause'  => 'mode_card_html(): a value that is not a string reads the sentence of the free edition',
		'file'    => $ad,
		'search'  => "\t\t\$edition = apply_filters( 'ab_mcp_site_edition', 'free' );\n\t\t\$writes",
		'replace' => "\t\t\$edition = (string) apply_filters( 'ab_mcp_site_edition', 'free' );\n\t\t\$writes",
		'run'     => $unit,
		'expect'  => '/testAnEditionThatIsNotAStringReadsWhatTheFreeEditionWrites/',
	),
	array(
		'id'      => 'edition/guard-trial',
		'clause'  => 'edition_has(): a trial has the tools of Pro',
		'file'    => $og,
		'search'  => "\t\treturn in_array( \$edition, array( 'pro', 'agency', 'trial' ), true );",
		'replace' => "\t\treturn in_array( \$edition, array( 'pro', 'agency' ), true );",
		'run'     => $unit,
		'expect'  => '/testOnATrialTheRefusalsNameTheToolsOfPro/',
	),
	array(
		'id'      => 'edition/guard-string',
		'clause'  => 'edition_has(): a value that is not a string has no tool of Pro or Agency',
		'file'    => $og,
		'search'  => "? apply_filters( 'ab_mcp_site_edition', 'free' ) : 'free';",
		'replace' => "? (string) apply_filters( 'ab_mcp_site_edition', 'free' ) : 'free';",
		'run'     => $unit,
		'expect'  => '/testAnEditionThatIsNotAStringHasNoToolOfProOrAgency/',
	),
	array(
		'id'      => 'edition/moments-trial',
		'clause'  => 'possible(): no edition part for a trial',
		'file'    => $mo,
		'search'  => "in_array( \$edition, array( 'pro', 'agency', 'trial' ), true ) ) && ",
		'replace' => "in_array( \$edition, array( 'pro', 'agency' ), true ) ) && ",
		'run'     => $unit,
		'expect'  => '/testOnATrialNoEditionPartIsPossible/',
	),
	array(
		'id'      => 'edition/moments-string',
		'clause'  => 'possible(): a value that is not a string is the free edition',
		'file'    => $mo,
		'search'  => "\t\t\$edition = apply_filters( 'ab_mcp_site_edition', 'free' );\n\t\treturn ! ( is_string",
		'replace' => "\t\t\$edition = (string) apply_filters( 'ab_mcp_site_edition', 'free' );\n\t\treturn ! ( is_string",
		'run'     => $unit,
		'expect'  => '/testAnEditionThatIsNotAStringIsTheFreeOneForTheMoments/',
	),
	array(
		'id'      => 'edition/terms-string',
		'clause'  => 'terms_required(): a value that is not a string must agree to the terms',
		'file'    => $sm,
		'search'  => "\t\t\$edition = apply_filters( 'ab_mcp_site_edition', 'free' );\n\t\treturn ! ( is_string",
		'replace' => "\t\t\$edition = (string) apply_filters( 'ab_mcp_site_edition', 'free' );\n\t\treturn ! ( is_string",
		'run'     => $unit,
		'expect'  => '/testAnEditionThatIsNotAStringMustAgreeToTheTerms/',
	),
	array(
		'id'      => 'edition/record-string',
		'clause'  => 'switch_to_full(): the record of a value that is not a string holds free',
		'file'    => $sm,
		'search'  => "\t\t\$edition = apply_filters( 'ab_mcp_site_edition', 'free' );\n\t\t\$record  = array(",
		'replace' => "\t\t\$edition = (string) apply_filters( 'ab_mcp_site_edition', 'free' );\n\t\t\$record  = array(",
		'run'     => $unit,
		'expect'  => '/testAnEditionThatIsNotAStringIsRecordedAsTheFreeOne/',
	),
	array(
		'id'      => 'edition/ai-run-trial',
		'clause'  => 'AB_MCP_Sync_AI_Run::allowed(): a trial runs a takeover of the assistant',
		'file'    => $ar,
		'search'  => "return is_string( \$edition ) && in_array( \$edition, self::EDITIONS, true );",
		'replace' => "return is_string( \$edition ) && in_array( \$edition, array( 'pro', 'agency' ), true );",
		'run'     => $it( 'testTheEditionIsReadFailClosed' ),
		'expect'  => '/testTheEditionIsReadFailClosed/',
	),
	array(
		'id'      => 'edition/ai-run-string',
		'clause'  => 'AB_MCP_Sync_AI_Run::allowed(): a value that is not a string is Free',
		'file'    => $ar,
		'search'  => "return is_string( \$edition ) && in_array( \$edition, self::EDITIONS, true );",
		'replace' => "return in_array( \$edition, self::EDITIONS );",
		'run'     => $it( 'testTheEditionIsReadFailClosed' ),
		'expect'  => '/testTheEditionIsReadFailClosed/',
	),
	array(
		'id'      => 'edition/ai-run-begin',
		'clause'  => 'AB_MCP_Sync_Push::not_now(): in Free a connection of an assistant plans no run',
		'file'    => $pu,
		'search'  => "return AB_MCP_Sync_AI_Run::holds() ? AB_MCP_Sync_AI_Run::refusal( 'begin' ) : null;",
		'replace' => "return null;",
		'run'     => $it( 'testInFreeAConnectionWithATokenBeginsNoRunAndIsGivenTheWayOfThePerson' ),
		'expect'  => '/testInFreeAConnectionWithATokenBeginsNoRunAndIsGivenTheWayOfThePerson/',
	),
	array(
		'id'      => 'edition/ai-run-stands',
		'clause'  => 'AB_MCP_Sync_Push::change(): in Free a run of the assistant takes no step',
		'file'    => $pu,
		'search'  => "\t\tif ( AB_MCP_Sync_AI_Run::holds() ) {\n\t\t\treturn AB_MCP_Sync_AI_Run::refusal( 'stands', \$run );",
		'replace' => "\t\tif ( false ) {\n\t\t\treturn AB_MCP_Sync_AI_Run::refusal( 'stands', \$run );",
		'run'     => $it( 'testARunOfTheAssistantStandsInFreeAndIsNotSilent' ),
		'expect'  => '/testARunOfTheAssistantStandsInFreeAndIsNotSilent/',
	),
	array(
		'id'      => 'edition/ai-run-back',
		'clause'  => 'AB_MCP_Sync_Revert::plan(): in Free the tool plans no new way back for an open or closed run',
		'file'    => $rv,
		'search'  => "return \$held ? AB_MCP_Sync_AI_Run::refusal( 'back', \$run ) : self::way_back( \$run, \$a, \$print, \$source );",
		'replace' => "return self::way_back( \$run, \$a, \$print, \$source );",
		'run'     => $it( 'testInFreeTheAssistantPlansNoNewWayBackAndIsGivenTheWayOfThePerson' ),
		'expect'  => '/testInFreeTheAssistantPlansNoNewWayBackAndIsGivenTheWayOfThePerson/',
	),
	array(
		'id'      => 'edition/ai-run-back-interrupted',
		'clause'  => 'AB_MCP_Sync_Revert::interrupted_plan(): in Free the tool begins no way back for an interrupted forward run',
		'file'    => $rv,
		'search'  => "return \$tool && AB_MCP_Sync_AI_Run::holds() ? AB_MCP_Sync_AI_Run::refusal( 'back', \$run ) : self::way_back( \$run, \$a, \$print, \$source );",
		'replace' => "return self::way_back( \$run, \$a, \$print, \$source );",
		'run'     => $it( 'testInFreeTheAssistantPlansNoNewWayBackAndIsGivenTheWayOfThePerson' ),
		'expect'  => '/testInFreeTheAssistantPlansNoNewWayBackAndIsGivenTheWayOfThePerson/',
	),
	array(
		'id'      => 'edition/ai-run-of-person',
		'clause'  => 'AB_MCP_Sync_AI_Run::of_person(): a run the person began is named with its way on the page',
		'file'    => $ar,
		'search'  => "return in_array( \$run['type'] ?? '', array( 'push', 'revert' ), true ) && hash_equals(",
		'replace' => "return false && in_array( \$run['type'] ?? '', array( 'push', 'revert' ), true ) && hash_equals(",
		'run'     => $it( 'testARunOfThePersonIsNamedWithItsWayOnThePage' ),
		'expect'  => '/testARunOfThePersonIsNamedWithItsWayOnThePage/',
	),
	array(
		'id'      => 'edition/ai-run-of-person-revert',
		'clause'  => 'AB_MCP_Sync_AI_Run::of_person(): a way back the person began is the person\'s too (H1)',
		'file'    => $ar,
		'search'  => "array( 'push', 'revert' ), true ) && hash_equals( hash( 'sha256', 'ab-sync-run|person:'",
		'replace' => "array( 'push' ), true ) && hash_equals( hash( 'sha256', 'ab-sync-run|person:'",
		'run'     => $it( 'testAWayBackOfThePersonGoesOnOnThePageOnly' ),
		'expect'  => '/testAWayBackOfThePersonGoesOnOnThePageOnly/',
	),
	array(
		'id'      => 'edition/person-way-back-begin',
		'clause'  => 'AB_MCP_Transfer::take_back(): the way back of «Take this pair back» begins as the person (H1)',
		'file'    => $tr,
		'search'  => "\t\t\$begun = AB_MCP_Staging_Gate::as_person(\n\t\t\tstatic fn() => AB_MCP_Sync_Revert::begin_for_person(",
		'replace' => "\t\t\$begun = call_user_func(\n\t\t\tstatic fn() => AB_MCP_Sync_Revert::begin_for_person(",
		'run'     => $it( 'testAWayBackOfThePersonGoesOnOnThePageOnly' ),
		'expect'  => '/testAWayBackOfThePersonGoesOnOnThePageOnly/',
	),
	array(
		'id'      => 'edition/way-back-stands-still',
		'clause'  => 'AB_MCP_Transfer::run_row(): «Close as checked» for a way back nobody here goes on with (M4)',
		'file'    => $tr,
		'search'  => "\$checked = 'z2' === \$admin || ( null === \$admin && AB_MCP_Sync_Run::stands_still( \$run, \$steps ) ) ?",
		'replace' => "\$checked = 'z2' === \$admin ?",
		'run'     => $it( 'testAWayBackWithoutItsConnectionIsClosedAsCheckedOnThePage' ),
		'expect'  => '/testAWayBackWithoutItsConnectionIsClosedAsCheckedOnThePage/',
	),
);
