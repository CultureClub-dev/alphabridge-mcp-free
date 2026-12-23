<?php
/**
 * The clauses of Z8 branch 11 (heikel/z8-struktur), the structure of a site
 * (decisions 23, 24, 25 and 27), that stay in this plugin with the test that
 * holds them: the engine (a new menu pending in the space of terms, what the
 * row call writes besides the row read before the last read), the plan (the
 * positions between the menus of a run) and the post writer (no revision
 * deleted, the terms of a post through the helper, the last read of a post on
 * the way back). The writers of the structure and the shared row are in Pro
 * (branch 5 of the move), and with them the entries on them and those held
 * by the tests that moved with them (SyncStructureWritersTest,
 * SyncStructureTest).
 *
 * Written by tests/mutation/gen/struktur.py from the source; change the
 * entries there and run it again.
 *
 * Held by the unit suite (SyncRunTest) and the integration suite
 * (SyncRunTest, SyncContentTest; the sites running, AB_IT_ROOT set). Not
 * listed: the texts of refusals, and what GRENZEN-STRUKTUR.md names as not
 * listed.
 *
 * @package AlphaBridge_MCP
 */

$unit = static fn( string $class, string $test ): array => array( 'vendor/bin/phpunit', '--no-progress', '--filter', '/[^A-Za-z0-9_]' . $class . '::' . $test . '( |$)/' );
$it   = static fn( string $class, string $test ): array => array( 'vendor/bin/phpunit', '--no-progress', '-c', 'tests/integration/phpunit.xml.dist', '--filter', '/[^A-Za-z0-9_]' . $class . '::' . $test . '( |$)/' );

$en = 'includes/sync/class-sync-engine.php';
$pu = 'includes/sync/class-sync-push.php';
$pw = 'includes/sync/class-sync-post-writer.php';

return array(
	array(
		'id'      => 'struktur/engine-pending-space',
		'clause'  => 'pending(): a new menu is pending in the space of terms',
		'file'    => $en,
		'search'  => "\t\t\t\tif ( in_array( (string) \$one['kind'], \$kinds, true ) ) {",
		'replace' => "\t\t\t\tif ( false ) {",
		'run'     => $unit( 'SyncRunTest', 'testTheEngineKnowsWhatItCreatesInBothSpacesAndNoStepWritesAKindWithoutAWriter' ),
		'expect'  => '/testTheEngineKnowsWhatItCreatesInBothSpacesAndNoStepWritesAKindWithoutAWriter/',
	),
	array(
		'id'      => 'struktur/rev-page-forward',
		'clause'  => 'write_row(): no revision of a post here deleted by its save (the lead after Codex round 1)',
		'file'    => $pw,
		'search'  => "\t\t\t\$id = self::keeping_revisions(\n\t\t\t\t(int) \$live_id,",
		'replace' => "\t\t\t\$id = self::keeping_revisions(\n\t\t\t\t0,",
		'run'     => $it( 'SyncContentTest', 'testATakeOverOfAPageDeletesNoRevisionOfItWhereTheSiteKeepsANumberOfThem' ),
		'expect'  => '/testATakeOverOfAPageDeletesNoRevisionOfItWhereTheSiteKeepsANumberOfThem/',
	),
	array(
		'id'      => 'struktur/rev-page-back',
		'clause'  => 'restore_row(): nor by the row put back',
		'file'    => $pw,
		'search'  => "\t\t\t\treturn self::keeping_revisions(\n\t\t\t\t\t(int) \$live_id,",
		'replace' => "\t\t\t\treturn self::keeping_revisions(\n\t\t\t\t\t0,",
		'run'     => $it( 'SyncContentTest', 'testATakeOverOfAPageDeletesNoRevisionOfItWhereTheSiteKeepsANumberOfThem' ),
		'expect'  => '/testATakeOverOfAPageDeletesNoRevisionOfItWhereTheSiteKeepsANumberOfThem/',
	),
	array(
		'id'      => 'struktur/b2-after',
		'clause'  => 'order(): the menu that gives the position up first (B2)',
		'file'    => $pu,
		'search'  => "\t\t\t\t\t\$items[ \$n ]['after'][] = \$m;\n\t\t\t\t\t\$exchange[ \$n ][ \$m ]   = true;",
		'replace' => "\t\t\t\t\t\$exchange[ \$n ][ \$m ]   = true;",
		'run'     => $unit( 'SyncRunTest', 'testAMenuThatTakesThePositionOfAnotherMenuOfTheRunComesAfterItAndAnExchangeIsLocked' ),
		'expect'  => '/testAMenuThatTakesThePositionOfAnotherMenuOfTheRunComesAfterItAndAnExchangeIsLocked/',
	),
	array(
		'id'      => 'struktur/b2-exchange',
		'clause'  => 'order(): menus that take each other\'s positions are locked (B2)',
		'file'    => $pu,
		'search'  => "\t\t\t\t\t\$items[ \$n ]['after'][] = \$m;\n\t\t\t\t\t\$exchange[ \$n ][ \$m ]   = true;",
		'replace' => "\t\t\t\t\t\$items[ \$n ]['after'][] = \$m;",
		'run'     => $unit( 'SyncRunTest', 'testAMenuThatTakesThePositionOfAnotherMenuOfTheRunComesAfterItAndAnExchangeIsLocked' ),
		'expect'  => '/testAMenuThatTakesThePositionOfAnotherMenuOfTheRunComesAfterItAndAnExchangeIsLocked/',
	),
	array(
		'id'      => 'struktur/a4-with-row-first',
		'clause'  => 'write_parts(): what the row call writes besides the row read before the read right before the call (item 4 of round 4)',
		'file'    => $en,
		'search'  => "\t\t\t\t\$named   = \$w::with_row( \$prepared, \$live_id, \$backup );\n\t\t\t\t\$pre_all = null === \$live_id ? null : \$w::current( \$live_id );\n\t\t\t\tif ( is_wp_error( \$pre_all ) ) {\n\t\t\t\t\t\$stops = true;\n\t\t\t\t\treturn self::unread( \$journal, \$i, \$pre_all, \$live_id, \$backup );\n\t\t\t\t}\n",
		'replace' => "\t\t\t\t\$pre_all = null === \$live_id ? null : \$w::current( \$live_id );\n\t\t\t\tif ( is_wp_error( \$pre_all ) ) {\n\t\t\t\t\t\$stops = true;\n\t\t\t\t\treturn self::unread( \$journal, \$i, \$pre_all, \$live_id, \$backup );\n\t\t\t\t}\n\t\t\t\t\$named   = \$w::with_row( \$prepared, \$live_id, \$pre_all );\n",
		'run'     => $it( 'SyncRunTest', 'testAnOptionFilterAsTheRowCallIsPreparedIsReadBeforeTheCallAndItsChangeIsAnotherHands' ),
		'expect'  => '/testAnOptionFilterAsTheRowCallIsPreparedIsReadBeforeTheCallAndItsChangeIsAnotherHands/',
	),
	array(
		'id'      => 'struktur/a4-terms-helper',
		'clause'  => 'write_part(): the terms of a post through the helper, after the journal is saved (item 4 of round 4)',
		'file'    => $pw,
		'search'  => "\t\t\treturn AB_MCP_Sync_Write::forward( self::class, \$live_id, \$pre, static fn() => true, static fn() => self::write_terms( \$live_id, \$taxonomy, \$terms ) );",
		'replace' => "\t\t\treturn self::write_terms( \$live_id, \$taxonomy, \$terms );",
		'run'     => $it( 'SyncRunTest', 'testAHookAsTheJournalIsSavedBeforeTheCallOfTheTermsIsSeenAndNothingIsWritten' ),
		'expect'  => '/testAHookAsTheJournalIsSavedBeforeTheCallOfTheTermsIsSeenAndNothingIsWritten/',
	),
	array(
		'id'      => 'struktur/a6-post-last-read',
		'clause'  => 'restore_row(): the last read of a post right before its row goes back (A6)',
		'file'    => $pw,
		'search'  => "\t\t\tstatic fn( \$again ) => is_array( \$again ) && hash_equals( \$written, self::row_hash( \$again['row'] ) ),",
		'replace' => "\t\t\tstatic fn( \$again ) => true,",
		'run'     => $unit( 'SyncRunTest', 'testTheKindReadsAgainAsItWritesAPartBackAndLeavesOneThatIsNotWhatTheStepRead' ),
		'expect'  => '/testTheKindReadsAgainAsItWritesAPartBackAndLeavesOneThatIsNotWhatTheStepRead/',
	),
	array(
		'id'      => 'struktur/a7-type-filter-page',
		'clause'  => 'keeping_revisions(): nor of a page where wp_page_revisions_to_keep keeps one (A7)',
		'file'    => $pw,
		'search'  => "\t\t\t\t\tadd_filter( \$hook, \$keep, PHP_INT_MAX, 2 );\n",
		'replace' => "/* removed */\n",
		'run'     => $it( 'SyncContentTest', 'testATakeOverOfAPageDeletesNoRevisionOfItWhereTheSiteKeepsANumberOfThem' ),
		'expect'  => '/testATakeOverOfAPageDeletesNoRevisionOfItWhereTheSiteKeepsANumberOfThem/',
	),
);
