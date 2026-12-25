<?php
/**
 * The staging copy served from its live site (AB_MCP_Copy_Board,
 * AB_MCP_Sync_Order::cleared(), AB_MCP_Sync_Pickup::ask_board()): only the
 * fixed list, only on a staging copy with a table of its own, only while
 * fetching is on, and only for a person on the live site. And the card on the
 * live site (AB_MCP_Admin::copy_share_html(), handle_copy_board()): its
 * password only sealed, only for its pair and never where it may be over, its
 * forms only with their nonce, and only on a live site with its copy. And the
 * card that leads back to a copy that is not connected any more
 * (AB_MCP_Sync_Pickup::lost(), silent(), AB_MCP_Sync_Anchor::key_there()):
 * only where that is sure.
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
	array(
		'id'      => 'copy-board/sealed',
		'clause'  => 'sealed_for(): the live site keeps the password only under a seal',
		'file'    => 'includes/sync/class-sync-pickup.php',
		'search'  => "return AB_MCP_Preview_Protection::seal( \$end['share_password'] );",
		'replace' => "return \$end['share_password'];",
		'run'     => $board( 'testThePasswordIsKeptSealedOnTheLiveSite' ),
		'expect'  => '/testThePasswordIsKeptSealedOnTheLiveSite/',
	),
	array(
		'id'      => 'copy-board/pair',
		'clause'  => 'copy_board(): what is known of the copy, its password too, holds only for the pair it was asked for',
		'file'    => 'includes/sync/class-sync-pickup.php',
		'search'  => "array( 'pair', 'asked', 'code', 'unclear', 'at', 'board', 'share_password' ) !== array_keys( \$found ) || ! is_string( \$found['pair'] ) || ! hash_equals( \$print, \$found['pair'] ) ) {",
		'replace' => "array( 'pair', 'asked', 'code', 'unclear', 'at', 'board', 'share_password' ) !== array_keys( \$found ) || ! is_string( \$found['pair'] ) ) {",
		'run'     => $board( 'testWhatIsKnownOfTheCopyGoesWithThePair' ),
		'expect'  => '/testWhatIsKnownOfTheCopyGoesWithThePair/',
	),
	array(
		'id'      => 'copy-board/unclear-stays',
		'clause'  => 'board_kept(): that the end of a step is not known stays until the copy gives its state',
		'file'    => 'includes/sync/class-sync-pickup.php',
		'search'  => "( \$unclear || ( \$last['unclear'] ?? false ) )",
		'replace' => "\$unclear",
		'run'     => $board( 'testAnUnclearEndStaysUnclearUntilTheCopyGivesItsState' ),
		'expect'  => '/testAnUnclearEndStaysUnclearUntilTheCopyGivesItsState/',
	),
	array(
		'id'      => 'copy-board/may-be-over',
		'clause'  => 'share_password(): none while the end of a step is not known',
		'file'    => 'includes/sync/class-sync-pickup.php',
		'search'  => "return null === \$found || \$found['unclear'] ||",
		'replace' => "return null === \$found ||",
		'run'     => $board( 'testAPasswordThatMayBeOverIsNeitherShownNorCopied' ),
		'expect'  => '/testAPasswordThatMayBeOverIsNeitherShownNorCopied/',
	),
	array(
		'id'      => 'copy-board/noted-before',
		'clause'  => 'ask_board(): before a step that may end the password kept, the row says so',
		'file'    => 'includes/sync/class-sync-pickup.php',
		'search'  => "if ( \$held && ! self::board_put( array_merge( \$found, \$mark ) ) ) {",
		'replace' => "if ( false && \$held && ! self::board_put( array_merge( \$found, \$mark ) ) ) {",
		'run'     => $board( 'testOfANewPasswordTheLiveSiteCannotKeepTheOldOneIsNeverShown' ),
		'expect'  => '/testOfANewPasswordTheLiveSiteCannotKeepTheOldOneIsNeverShown/',
	),
	array(
		'id'      => 'copy-board/gone',
		'clause'  => 'handle_copy_board(): the answer says that the pair is gone, so the card goes',
		'file'    => 'includes/class-admin.php',
		'search'  => "'gone'  => ! self::has_copy(),",
		'replace' => "'gone'  => false,",
		'run'     => $board( 'testALockThatIsHeldPutsTheQuestionOff' ),
		'expect'  => '/testALockThatIsHeldPutsTheQuestionOff/',
	),
	array(
		'id'      => 'copy-board/nonce',
		'clause'  => 'handle_copy_board(): a form of the card acts only with its nonce',
		'file'    => 'includes/class-admin.php',
		'search'  => "\t\tcheck_admin_referer( 'ab_mcp_copy_board' );\n",
		'replace' => "\t\t// Its nonce is not asked.\n",
		'run'     => $board( 'testAFormOfTheCardNeedsItsNonceTheRightAndAPost' ),
		'expect'  => '/testAFormOfTheCardNeedsItsNonceTheRightAndAPost/',
	),
	array(
		'id'      => 'copy-board/live-with-copy',
		'clause'  => 'has_copy(): the card stands only on a confirmed live site with its copy',
		'file'    => 'includes/class-admin.php',
		'search'  => "return self::production_of_a_pair() && class_exists( 'AB_MCP_Sync_Pickup' ) && null !== AB_MCP_Sync_Anchor::pair_print();",
		'replace' => "return null !== AB_MCP_Staging::record()['pair'];",
		'run'     => $board( 'testTheCardStandsOnlyOnALiveSiteWithItsCopy' ),
		'expect'  => '/testTheCardStandsOnlyOnALiveSiteWithItsCopy/',
	),
	array(
		'id'      => 'copy-board/lost-only-sure',
		'clause'  => 'lost(): the card that leads back stands only for another key and for a copy that is no staging site, never for a copy that is silent',
		'file'    => 'includes/sync/class-sync-pickup.php',
		'search'  => "return in_array( \$code, self::LOST, true ) ? \$code : '';",
		'replace' => "return \$code;",
		'run'     => $board( 'testWhereThatIsNotSureTheCardStays' ),
		'expect'  => '/testWhereThatIsNotSureTheCardStays/',
	),
	array(
		'id'      => 'copy-board/same-key',
		'clause'  => 'silent(): a copy that has the very key confirmed here is connected',
		'file'    => 'includes/sync/class-sync-pickup.php',
		'search'  => "null !== \$here && ! hash_equals( \$here['key_id'], \$there ) ? 'key'",
		'replace' => "null !== \$here ? 'key'",
		'run'     => $board( 'testOnlyAnotherKeyOrNoStagingSiteSaysTheCopyIsNotConnected' ),
		'expect'  => '/testOnlyAnotherKeyOrNoStagingSite.*the very same key/',
	),
	array(
		'id'      => 'copy-board/public-https',
		'clause'  => 'key_there(): the public route is asked over https only',
		'file'    => 'includes/sync/class-sync-anchor.php',
		'search'  => "if ( is_wp_error( \$partner ) || 0 !== strpos( \$partner, 'https://' ) ) {\n\t\t\treturn null;",
		'replace' => "if ( is_wp_error( \$partner ) ) {\n\t\t\treturn null;",
		'run'     => $board( 'testThePublicRouteIsAskedOnlyOverHttpsAtTheStoredAddress' ),
		'expect'  => '/testThePublicRouteIsAskedOnlyOverHttpsAtTheStoredAddress/',
	),
	array(
		'id'      => 'copy-board/public-address',
		'clause'  => 'key_there(): another key counts only from an answer that names exactly the stored address',
		'file'    => 'includes/sync/class-sync-anchor.php',
		'search'  => "is_array( \$key ) && '' !== \$site && AB_MCP_Sync_Key::site_form( \$key['site'] ) === \$site ? \$key['key_id'] : null;",
		'replace' => "is_array( \$key ) ? \$key['key_id'] : null;",
		'run'     => $board( 'testOnlyAnotherKeyOrNoStagingSiteSaysTheCopyIsNotConnected' ),
		'expect'  => '/testOnlyAnotherKeyOrNoStagingSite.*another key for another address/',
	),
);
