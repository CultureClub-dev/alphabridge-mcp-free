<?php
/**
 * The staging copy served from its live site (AB_MCP_Copy_Board,
 * AB_MCP_Sync_Order::cleared(), AB_MCP_Sync_Pickup::ask_board()): only the
 * fixed list, only on a staging copy with a table of its own, only while
 * fetching is on, and only for a person on the live site.
 *
 * @package AlphaBridge_MCP
 */

$order = 'includes/sync/class-sync-order.php';
$board = static fn( string $test ): array => array( 'vendor/bin/phpunit', '--no-progress', '--filter', '/[^A-Za-z0-9_]CopyBoardTest::' . $test . '( |$|#|")/' );
$five  = 'testTheCopyTakesNoStepWhereOneOfTheFiveDoesNotHold';

return array(
	array(
		'id'      => 'copy-board/list',
		'clause'  => 'listed(): a step is one of STEPS',
		'file'    => 'includes/class-copy-board.php',
		'search'  => "&& in_array( \$step['kind'], self::STEPS, true )",
		'replace' => "&& is_string( \$step['kind'] )",
		'run'     => $board( 'testWhatIsNotExactlyOneStepOfTheListIsAnUnknownRoute' ),
		'expect'  => '/testWhatIsNotExactlyOneStepOfTheList.*opens to everyone/',
	),
	array(
		'id'      => 'copy-board/role',
		'clause'  => 'cleared(): only a confirmed staging copy, asked again right before the step',
		'file'    => $order,
		'search'  => "if ( AB_MCP_Staging::ROLE_STAGING !== AB_MCP_Staging::role() ) {\n\t\t\treturn 'not_staging';",
		'replace' => "if ( false && AB_MCP_Staging::ROLE_STAGING !== AB_MCP_Staging::role() ) {\n\t\t\treturn 'not_staging';",
		'run'     => $board( $five ),
		'expect'  => '/' . $five . '.*no staging copy any more/',
	),
	array(
		'id'      => 'copy-board/own-table',
		'clause'  => 'cleared(): only with a table that names this very site',
		'file'    => $order,
		'search'  => "if ( '' === AB_MCP_Sync_Copy::own() ) {",
		'replace' => "if ( false && '' === AB_MCP_Sync_Copy::own() ) {",
		'run'     => $board( $five ),
		'expect'  => '/' . $five . '.*its own table names another site/',
	),
	array(
		'id'      => 'copy-board/switched-off',
		'clause'  => 'cleared(): the switch «Switch fetching off» holds the steps too',
		'file'    => $order,
		'search'  => "if ( false !== self::off( true ) ) {\n\t\t\treturn 'no_permit';",
		'replace' => "if ( false && false !== self::off( true ) ) {\n\t\t\treturn 'no_permit';",
		'run'     => $board( $five ),
		'expect'  => '/' . $five . '.*fetching switched off/',
	),
	array(
		'id'      => 'copy-board/person',
		'clause'  => 'ask_board(): only a person on the live site, never a token',
		'file'    => 'includes/sync/class-sync-pickup.php',
		'search'  => "\$due = false ) {\n\t\treturn AB_MCP_Staging_Gate::as_person(\n\t\t\tstatic function () use ( \$do, \$shown, \$fetcher, \$due ) {",
		'replace' => "\$due = false ) {\n\t\treturn call_user_func(\n\t\t\tstatic function () use ( \$do, \$shown, \$fetcher, \$due ) {",
		'run'     => $board( 'testOnlyAPersonWithoutATokenAsks' ),
		'expect'  => '/testOnlyAPersonWithoutATokenAsks/',
	),
);
