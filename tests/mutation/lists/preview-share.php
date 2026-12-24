<?php
/**
 * Showing a staging copy to someone for a few days
 * (AB_MCP_Preview_Protection): what closes the copy again, what keeps its
 * password out of the database, and when the login of WP Staging gives way.
 *
 * Without an entry, since the mutant is equivalent: LOCKED in
 * verify_password(). password_verify() takes «!» for no hash and answers
 * false by itself; the clause says it by name.
 *
 * @package AlphaBridge_MCP
 */

$pp    = 'includes/class-preview-protection.php';
$share = static fn( string $test ): array => array( 'vendor/bin/phpunit', '--no-progress', '--filter', '/[^A-Za-z0-9_]PreviewShareTest::' . $test . '( |$)/' );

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
		'clause'  => 'replaces_login(): the login of WP Staging gives way only on a copy that is shared or was',
		'file'    => $pp,
		'search'  => "return \$state['on'] && ( \$state['shared'] || \$state['ended'] > 0 ) ? true : \$gone;",
		'replace' => "return \$state['on'] ? true : \$gone;",
		'run'     => $share( 'testTheLoginOfWpStagingGivesWayOnlyOnceTheCopyWasShared' ),
		'expect'  => '/testTheLoginOfWpStagingGivesWayOnlyOnceTheCopyWasShared/',
	),
);
