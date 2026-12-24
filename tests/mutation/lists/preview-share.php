<?php
/**
 * Showing a staging copy to someone for a few days
 * (AB_MCP_Preview_Protection): what closes the copy again, what keeps its
 * password out of the database, and when the login of WP Staging gives way;
 * and its card on the page «Staging» (AB_MCP_Admin): who may click, and what
 * a click never does.
 *
 * Without an entry, since the mutant is equivalent: LOCKED in
 * verify_password(). password_verify() takes «!» for no hash and answers
 * false by itself; the clause says it by name.
 *
 * @package AlphaBridge_MCP
 */

$pp    = 'includes/class-preview-protection.php';
$admin = 'includes/class-admin.php';
$share = static fn( string $test ): array => array( 'vendor/bin/phpunit', '--no-progress', '--filter', '/[^A-Za-z0-9_]PreviewShareTest::' . $test . '( |$)/' );
$card  = static fn( string $test ): array => array( 'vendor/bin/phpunit', '--no-progress', '--filter', '/[^A-Za-z0-9_]ShareCardTest::' . $test . '( |$)/' );

return array(
	array(
		'id'      => 'preview-share/end',
		'clause'  => 'sharing(): from the second it names on, a sharing is over',
		'file'    => $pp,
		'search'  => 'null !== $until && $now < $until ) {',
		'replace' => 'null !== $until ) {',
		'run'     => $share( 'testTheSharingEndsAtItsSecondAlsoForAnOpenBrowser' ),
		'expect'  => '/testTheSharingEndsAtItsSecondAlsoForAnOpenBrowser/',
	),
	array(
		'id'      => 'preview-share/locked-cookie',
		'clause'  => 'cookie_valid(): no cookie is valid for a private copy, not even one signed for what stands in place of the hash',
		'file'    => $pp,
		'search'  => "'' === (string) \$hash || self::LOCKED === (string) \$hash || ! is_string( \$value )",
		'replace' => "'' === (string) \$hash || ! is_string( \$value )",
		'run'     => $share( 'testAPrivateCopyLetsNoPasswordAndNoCookieIn' ),
		'expect'  => '/testAPrivateCopyLetsNoPasswordAndNoCookieIn/',
	),
	array(
		'id'      => 'preview-share/new-password',
		'clause'  => 'share(): always a new password',
		'file'    => $pp,
		'search'  => "\t\t\$password = self::generate_password();\n\t\t\$hash     = self::hash_password( \$password );",
		'replace' => "\t\t\$password = self::share_password() ?? self::generate_password();\n\t\t\$hash     = self::hash_password( \$password );",
		'run'     => $share( 'testEverySharingHasANewPasswordAndEndsTheOneBefore' ),
		'expect'  => '/testEverySharingHasANewPasswordAndEndsTheOneBefore/',
	),
	array(
		'id'      => 'preview-share/ended-stays-ended',
		'clause'  => 'sharing(): an edition without an end does not bring back a sharing that is over',
		'file'    => $pp,
		'search'  => 'null !== $until && $now < $until ) {',
		'replace' => 'null !== $until && ( $now < $until || 0 === self::share_days() ) ) {',
		'run'     => $share( 'testASharingThatRunsFollowsTheEditionAndOneThatEndedStaysEnded' ),
		'expect'  => '/testASharingThatRunsFollowsTheEditionAndOneThatEndedStaysEnded/',
	),
	array(
		'id'      => 'preview-share/no-plain-password',
		'clause'  => 'seal(): where the server cannot seal, nothing is stored, never the password as it is',
		'file'    => $pp,
		'search'  => "\t\t} catch ( Throwable \$e ) {\n\t\t\treturn '';\n\t\t}",
		'replace' => "\t\t} catch ( Throwable \$e ) {\n\t\t\treturn (string) \$password;\n\t\t}",
		'run'     => $share( 'testWithoutSodiumThePasswordIsNotStoredAtAll' ),
		'expect'  => '/testWithoutSodiumThePasswordIsNotStoredAtAll/',
	),
	array(
		'id'      => 'preview-share/wp-staging',
		'clause'  => 'stands_for_login(): the login of WP Staging gives way only on a copy that is shared or was',
		'file'    => $pp,
		'search'  => "! is_user_logged_in() && \$state['on'] && ( \$state['shared'] || \$state['ended'] > 0 );",
		'replace' => "! is_user_logged_in() && \$state['on'];",
		'run'     => $share( 'testTheLoginOfWpStagingGivesWayOnlyOnceTheCopyWasShared' ),
		'expect'  => '/testTheLoginOfWpStagingGivesWayOnlyOnceTheCopyWasShared/',
	),
	array(
		'id'      => 'preview-share/card-right',
		'clause'  => 'handle_preview_protection(): only who manages the site clicks a button of the card',
		'file'    => $admin,
		'search'  => "\t\t\$this->guard();\n\t\tcheck_admin_referer( 'ab_mcp_preview_protection' );",
		'replace' => "\t\tcheck_admin_referer( 'ab_mcp_preview_protection' );",
		'run'     => $card( 'testAButtonNeedsItsNonceTheRightAndThePageAsItWas' ),
		'expect'  => '/testAButtonNeedsItsNonceTheRightAndThePageAsItWas/',
	),
	array(
		'id'      => 'preview-share/card-nonce',
		'clause'  => 'handle_preview_protection(): a button of the card needs its nonce',
		'file'    => $admin,
		'search'  => "\t\t\$this->guard();\n\t\tcheck_admin_referer( 'ab_mcp_preview_protection' );",
		'replace' => "\t\t\$this->guard();",
		'run'     => $card( 'testAButtonNeedsItsNonceTheRightAndThePageAsItWas' ),
		'expect'  => '/testAButtonNeedsItsNonceTheRightAndThePageAsItWas/',
	),
	array(
		'id'      => 'preview-share/card-role',
		'clause'  => 'share_card_html(): the card stands only on a confirmed staging copy',
		'file'    => $admin,
		'search'  => "\tprivate function share_card_html() {\n\t\tif ( AB_MCP_Staging::ROLE_STAGING !== AB_MCP_Staging::role() ) {",
		'replace' => "\tprivate function share_card_html() {\n\t\tif ( false ) {",
		'run'     => $card( 'testOnALiveSiteThereIsNoCardAndNoButtonThatClosesIt' ),
		'expect'  => '/testOnALiveSiteThereIsNoCardAndNoButtonThatClosesIt/',
	),
	array(
		'id'      => 'preview-share/card-private',
		'clause'  => 'handle_preview_protection(): «Make private again» never opens the copy',
		'file'    => $admin,
		'search'  => ': AB_MCP_Preview_Protection::make_private( $user, AB_MCP_Preview_Protection::SOURCE_FORM, $shown );',
		'replace' => ": AB_MCP_Preview_Protection::disable( \$user, AB_MCP_Preview_Protection::SOURCE_FORM ) + array( 'error' => '', 'password' => '' );",
		'run'     => $card( 'testThreeClicksShareCopyAndMakePrivateAgain' ),
		'expect'  => '/testThreeClicksShareCopyAndMakePrivateAgain/',
	),
);
