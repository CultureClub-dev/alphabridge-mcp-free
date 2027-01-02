<?php
/**
 * A staging copy this site makes of itself: its order (AB_MCP_Own_Copy),
 * where it goes (AB_MCP_Own_Copy_Place), whether there can be one
 * (AB_MCP_Own_Copy_Check), the one place that writes to its tables
 * (AB_MCP_Own_Copy_Db), its rows (AB_MCP_Own_Copy_Rows), what their values say
 * there (AB_MCP_Own_Copy_Values), what stays away (AB_MCP_Own_Copy_Left), the
 * one place that writes to its folder (AB_MCP_Own_Copy_Dir), its
 * wp-config.php with the guard (AB_MCP_Own_Copy_Config) and with what holds
 * all it would send (AB_MCP_Own_Copy_Quiet), its files
 * (AB_MCP_Own_Copy_Files), the rules of a web server in a folder
 * (AB_MCP_Own_Copy_Access), and what this site hands on to it and the copy
 * takes (AB_MCP_Own_Copy_Forward, AB_MCP_Own_Copy_Inside), where its
 * protected store lies (AB_MCP_Protected_Store), and how it goes
 * (AB_MCP_Own_Copy_Remove).
 *
 * @package AlphaBridge_MCP
 */

$order = 'includes/copy/class-own-copy.php';
$place = 'includes/copy/class-own-copy-place.php';
$check = 'includes/copy/class-own-copy-check.php';
$db    = 'includes/copy/class-own-copy-db.php';
$rows  = 'includes/copy/class-own-copy-rows.php';
$says  = 'includes/copy/class-own-copy-values.php';
$left  = 'includes/copy/class-own-copy-left.php';
$conf  = 'includes/copy/class-own-copy-config.php';
$dir   = 'includes/copy/class-own-copy-dir.php';
$files = 'includes/copy/class-own-copy-files.php';
$rules = 'includes/copy/class-own-copy-access.php';
$hands = 'includes/copy/class-own-copy-forward.php';
$in    = 'includes/copy/class-own-copy-inside.php';
$quiet = 'includes/copy/class-own-copy-quiet.php';
$store = 'includes/class-protected-store.php';
$test  = static fn( string $name ): array => array( 'vendor/bin/phpunit', '--no-progress', '--filter', '/[^A-Za-z0-9_]OwnCopyTest::' . $name . '( |$)/' );

$value = static fn( string $name ): array => array( 'vendor/bin/phpunit', '--no-progress', '--filter', '/[^A-Za-z0-9_]OwnCopyValuesTest::' . $name . '( |$)/' );
$stays = static fn( string $name ): array => array( 'vendor/bin/phpunit', '--no-progress', '--filter', '/[^A-Za-z0-9_]OwnCopyLeftTest::' . $name . '( |$)/' );
$its   = static fn( string $name ): array => array( 'vendor/bin/phpunit', '--no-progress', '--filter', '/[^A-Za-z0-9_]OwnCopyConfigTest::' . $name . '( |$)/' );
$names = static fn( string $name ): array => array( 'vendor/bin/phpunit', '--no-progress', '--filter', '/[^A-Za-z0-9_]OwnCopyCheckTest::' . $name . '( |$)/' );
$comes = static fn( string $name ): array => array( 'vendor/bin/phpunit', '--no-progress', '--filter', '/[^A-Za-z0-9_]OwnCopyFilesTest::' . $name . '( |$)/' );
$lines = static fn( string $name ): array => array( 'vendor/bin/phpunit', '--no-progress', '--filter', '/[^A-Za-z0-9_]OwnCopyAccessTest::' . $name . '( |$)/' );
$goes  = static fn( string $name ): array => array( 'vendor/bin/phpunit', '--no-progress', '--filter', '/[^A-Za-z0-9_]OwnCopyForwardTest::' . $name . '( |$)/' );
$sends = static fn( string $name ): array => array( 'vendor/bin/phpunit', '--no-progress', '--filter', '/[^A-Za-z0-9_]OwnCopyQuietTest::' . $name . '( |$)/' );
$keeps = static fn( string $name ): array => array( 'vendor/bin/phpunit', '--no-progress', '--filter', '/[^A-Za-z0-9_]ProtectedStoreTest::' . $name . '( |$)/' );
$it    = static fn( string $class, string $name ): array => array( 'vendor/bin/phpunit', '--no-progress', '-c', 'tests/integration/phpunit.xml.dist', '--filter', '/[^A-Za-z0-9_]' . $class . '::' . $name . '( |$)/' );

return array(
	array(
		'id'      => 'own-copy/stored-before-the-next-piece',
		'clause'  => 'work(): what a piece gave is stored before the next one begins, not at the end of the request',
		'file'    => $order,
		'search'  => "\$code = self::save( \$raw, \$order, self::piece( \$order, \$workers[ \$order['step'] ] ?? null, \$until ) );",
		'replace' => "\$order = array_merge( \$order, self::piece( \$order, \$workers[ \$order['step'] ] ?? null, \$until ) );\n\t\t\t\$code = 'running' === \$order['state'] && microtime( true ) < \$until ? '' : self::save( \$raw, \$order, array() );",
		'run'     => $test( 'testAfterAnAbortTheNextRequestGoesOnWhereItStood' ),
		'expect'  => '/testAfterAnAbortTheNextRequestGoesOnWhereItStood/',
	),
	array(
		'id'      => 'own-copy/unread-is-not-none',
		'clause'  => 'row(): a row the database does not give is not a missing one',
		'file'    => $order,
		'search'  => 'return false === $rows ? false : $value;',
		'replace' => 'return $value;',
		'run'     => $test( 'testARowThatDoesNotReadIsNeverWrittenOver' ),
		'expect'  => '/testARowThatDoesNotReadIsNeverWrittenOver/',
	),
	array(
		'id'      => 'own-copy/a-day',
		'clause'  => 'expired(): an order runs for TTL and no longer',
		'file'    => $order,
		'search'  => "return time() > \$order['until'];",
		'replace' => 'return false;',
		'run'     => $test( 'testAfterADayAnUnfinishedOrderRunsNoMore' ),
		'expect'  => '/testAfterADayAnUnfinishedOrderRunsNoMore/',
	),
	array(
		'id'      => 'own-copy/one-request-at-a-time',
		'clause'  => 'alone(): nothing is read or run without the lock',
		'file'    => $order,
		'search'  => "if ( '1' !== \$got ) {",
		'replace' => 'if ( false ) {',
		'run'     => $test( 'testWithoutTheLockNothingRuns' ),
		'expect'  => '/testWithoutTheLockNothingRuns/',
	),
	array(
		'id'      => 'own-copy/of-this-site-only',
		'clause'  => 'read(): an order another site in the same database began is not one of this site',
		'file'    => $order,
		'search'  => "if ( self::of() !== \$order['of'] ) {",
		'replace' => 'if ( false ) {',
		'run'     => $test( 'testAnOrderOfAnotherSiteIsNotGoneOnWithAndIsReplaced' ),
		'expect'  => '/testAnOrderOfAnotherSiteIsNotGoneOnWithAndIsReplaced/',
	),
	array(
		'id'      => 'own-copy/a-copy-that-goes-is-not-built-on',
		'clause'  => 'work(): an order whose copy goes runs no step of the building',
		'file'    => $order,
		'search'  => "if ( 'going' === \$order['state'] ) {",
		'replace' => 'if ( false ) {',
		'run'     => $test( 'testACopyThatGoesIsNotBuiltOn' ),
		'expect'  => '/testACopyThatGoesIsNotBuiltOn/',
	),
	array(
		'id'      => 'own-copy/only-the-row-that-was-read-goes',
		'clause'  => 'forget(): the row of the order goes only while it has the bytes read',
		'file'    => $order,
		'search'  => 'AND CAST( option_value AS BINARY ) = CAST( %s AS BINARY ) AND IS_USED_LOCK( %s ) = CONNECTION_ID()", self::OPTION, $raw, self::lock_name() )',
		'replace' => 'AND IS_USED_LOCK( %s ) = CONNECTION_ID()", self::OPTION, self::lock_name() )',
		'run'     => $it( 'OwnCopyRemoveTest', 'testARowOfOtherBytesStays' ),
		'expect'  => '/testARowOfOtherBytesStays/',
	),
	array(
		'id'      => 'own-copy/overlap-both-ways',
		'clause'  => 'overlaps(): two prefixes overlap whichever of them begins the other',
		'file'    => $place,
		'search'  => 'min( strlen( $a ), strlen( $b ) )',
		'replace' => 'strlen( $a )',
		'run'     => $it( 'OwnCopyPlaceTest', 'testTwoPrefixesOverlapWhereOneBeginsTheOther' ),
		'expect'  => '/testTwoPrefixesOverlapWhereOneBeginsTheOther/',
	),
	array(
		'id'      => 'own-copy/the-longest-prefix',
		'clause'  => 'installation_of(): a table is of the installation with the longest prefix, not of the last one that fits',
		'file'    => $check,
		'search'  => 'strlen( $prefix ) > strlen( $found ) && ',
		'replace' => 'true && ',
		'run'     => array( 'vendor/bin/phpunit', '--no-progress', '--filter', '/[^A-Za-z0-9_]OwnCopyCheckTest::testATableIsOfTheInstallationWithTheLongestPrefix( |$)/' ),
		'expect'  => '/testATableIsOfTheInstallationWithTheLongestPrefix/',
	),
	array(
		'id'      => 'own-copy/the-count-stops-in-time',
		'clause'  => 'walk(): the count ends with the time of the request and goes on from there',
		'file'    => $check,
		'search'  => 'if ( ++$seen > self::TICK && microtime( true ) >= $until ) {',
		'replace' => 'if ( false ) {',
		'run'     => $it( 'OwnCopyCheckTest', 'testTheCountGoesOnWhereARequestEnded' ),
		'expect'  => '/testTheCountGoesOnWhereARequestEnded/',
	),
	array(
		'id'      => 'own-copy/room-with-a-reserve',
		'clause'  => 'room(): the free space holds the copy and its reserve',
		'file'    => $check,
		'search'  => 'null !== $free && $free < $need',
		'replace' => 'null !== $free && $free < $takes',
		'run'     => $it( 'OwnCopyCheckTest', 'testTheFreeSpaceHoldsTheCopyAndAReserve' ),
		'expect'  => '/testTheFreeSpaceHoldsTheCopyAndAReserve/',
	),
	array(
		'id'      => 'own-copy/only-a-name-nobody-answers-to',
		'clause'  => 'name(): only an address this site answers with 404 is free',
		'file'    => $check,
		'search'  => 'if ( 404 === $status ) {',
		'replace' => 'if ( 404 === $status || $free ) {',
		'run'     => $it( 'OwnCopyCheckTest', 'testANameAPluginAnswersToIsNotTakenAndTheOrderGoesOnWithTheNext' ),
		'expect'  => '/testANameAPluginAnswersToIsNotTakenAndTheOrderGoesOnWithTheNext/',
	),
	array(
		'id'      => 'own-copy/only-with-the-lock',
		'clause'  => 'write(): nothing is written once the lock is not this request\'s',
		'file'    => $db,
		'search'  => "if ( ! AB_MCP_Own_Copy::holds() ) {\n\t\t\t\treturn 'lost';",
		'replace' => "if ( false ) {\n\t\t\t\treturn 'lost';",
		'run'     => $it( 'OwnCopyTablesTest', 'testWithoutTheLockNothingIsWritten' ),
		'expect'  => '/testWithoutTheLockNothingIsWritten/',
	),
	array(
		'id'      => 'own-copy/only-on-the-connection-that-was-asked',
		'clause'  => 'write(): what is sent ends with the connection that held the lock',
		'file'    => $db,
		'search'  => "\$wpdb->query( 'EXECUTE ' . self::STATEMENT )",
		'replace' => '$wpdb->query( $sql )',
		'run'     => $it( 'OwnCopyTablesTest', 'testAConnectionMadeAnewWritesNothing' ),
		'expect'  => '/testAConnectionMadeAnewWritesNothing/',
	),
	array(
		'id'      => 'own-copy/only-with-its-badge',
		'clause'  => 'write(): the badge is there and is exactly that of this order',
		'file'    => $db,
		'search'  => 'if ( $badge !== $there ) {',
		'replace' => 'if ( false ) {',
		'run'     => $it( 'OwnCopyTablesTest', 'testWithoutItsBadgeThePrefixIsNobodys' ),
		'expect'  => '/testWithoutItsBadgeThePrefixIsNobodys/',
	),
	array(
		'id'      => 'own-copy/only-under-its-prefix',
		'clause'  => 'inside(): a table whose name does not begin with the prefix is not one of the copy',
		'file'    => $db,
		'search'  => '&& 0 === strpos( $table, $this->prefix )',
		'replace' => '&& true',
		'run'     => $it( 'OwnCopyTablesTest', 'testOneTableOfTheCopyGoesAndNoOther' ),
		'expect'  => '/testOneTableOfTheCopyGoesAndNoOther/',
	),
	array(
		'id'      => 'own-copy/values-as-they-are-stored',
		'clause'  => 'as_stored(): a date no calendar knows is taken as it is',
		'file'    => $db,
		'search'  => "sql_mode = 'NO_AUTO_VALUE_ON_ZERO,ALLOW_INVALID_DATES'",
		'replace' => "sql_mode = 'NO_AUTO_VALUE_ON_ZERO'",
		'run'     => $it( 'OwnCopyRowsTest', 'testEveryKindOfColumnKeepsItsValue' ),
		'expect'  => '/testEveryKindOfColumnKeepsItsValue/',
	),
	array(
		'id'      => 'own-copy/the-bytes-of-a-text',
		'clause'  => 'columns(): a text is read as its bytes, also where it is none in its character set',
		'file'    => $rows,
		'search'  => '"CONVERT( $name USING binary )"',
		'replace' => '"CAST( $name AS BINARY )"',
		'run'     => $it( 'OwnCopyRowsTest', 'testEachByteNoTextHoldsIsOneQuestionMarkAndIsCounted' ),
		'expect'  => '/testEachByteNoTextHoldsIsOneQuestionMarkAndIsCounted/',
	),
	array(
		'id'      => 'own-copy/each-row-once',
		'clause'  => 'window(): a table without a key begins anew where it has other rows than the order says',
		'file'    => $rows,
		'search'  => "|| ( ! \$this->sure && ! \$keyed && self::rows_in( \$copy ) !== ( \$here['count'] ?? 0 ) )",
		'replace' => '|| false',
		'run'     => $it( 'OwnCopyRowsTest', 'testAPieceThatWasWrittenAndNotStoredIsThereOnce' ),
		'expect'  => '/testAPieceThatWasWrittenAndNotStoredIsThereOnce/',
	),
	array(
		'id'      => 'own-copy/a-refused-row-ends-the-copy',
		'clause'  => 'ends(): the whole copy goes in the request that could not write',
		'file'    => $rows,
		'search'  => "'' === \$this->db->drop_all() ? array()",
		'replace' => 'true ? array()',
		'run'     => $it( 'OwnCopyRowsTest', 'testWhereTheDatabaseRefusesARowTheWholeCopyGoesAtOnce' ),
		'expect'  => '/testWhereTheDatabaseRefusesARowTheWholeCopyGoesAtOnce/',
	),
	array(
		'id'      => 'own-copy/the-length-of-a-text',
		'clause'  => 'serialized(): a text that is changed has its new length before it',
		'file'    => $says,
		'search'  => "\$kind . ':' . strlen( \$new ) . ':\"'",
		'replace' => "\$kind . ':' . strlen( \$plain ) . ':\"'",
		'run'     => $value( 'testASerializedValueReadsAsBeforeAndItsLengthsAreRight' ),
		'expect'  => '/testASerializedValueReadsAsBeforeAndItsLengthsAreRight/',
	),
	array(
		'id'      => 'own-copy/where-an-address-ends',
		'clause'  => 'find(): an address that goes on is another one',
		'file'    => $says,
		'search'  => "\$parts, 2 ) . AB_MCP_Sync_Canon::BOUNDARY;",
		'replace' => '$parts, 2 );',
		'run'     => $value( 'testWhatOnlyBeginsLikeItStays' ),
		'expect'  => '/testWhatOnlyBeginsLikeItStays/',
	),
	array(
		'id'      => 'own-copy/no-longer-than-its-column',
		'clause'  => 'row(): a value that has no room in its column stays and is counted',
		'file'    => $says,
		'search'  => 'if ( $new !== $row[ $n ] && self::too_long( $new, $column ) ) {',
		'replace' => 'if ( false ) {',
		'run'     => $it( 'OwnCopyRowsTest', 'testAValueThatWouldBeLongerThanItsColumnStaysAsItIs' ),
		'expect'  => '/testAValueThatWouldBeLongerThanItsColumnStaysAsItIs/',
	),
	array(
		'id'      => 'own-copy/every-row-says-it',
		'clause'  => 'as_copied(): each row goes through the values of the copy',
		'file'    => $rows,
		'search'  => '$row  = $this->values->row( $name, $columns, $row, $with );',
		'replace' => '$with = $count;',
		'run'     => $it( 'OwnCopyRowsTest', 'testItsAccountsLogInToTheCopyWithTheirRights' ),
		'expect'  => '/testItsAccountsLogInToTheCopyWithTheirRights/',
	),
	array(
		'id'      => 'own-copy/nobody-is-logged-in',
		'clause'  => 'ROWS: who is logged in to this site is not logged in to its copy',
		'file'    => $left,
		'search'  => "'session_tokens',",
		'replace' => "'session',",
		'run'     => $stays( 'testARowStaysAwayByWhatOneColumnSays' ),
		'expect'  => '/testARowStaysAwayByWhatOneColumnSays/',
	),
	array(
		'id'      => 'own-copy/it-knows-itself',
		'clause'  => 'GO: the copy has the mark it knows itself by and reports with',
		'file'    => $left,
		'search'  => "'ab_mcp_sync_copy_mark',",
		'replace' => "'ab_mcp_mark',",
		'run'     => $stays( 'testARowStaysAwayByWhatOneColumnSays' ),
		'expect'  => '/testARowStaysAwayByWhatOneColumnSays/',
	),
	array(
		'id'      => 'own-copy/what-stays-away-has-no-size',
		'clause'  => 'copied(): the size of a row counts only where it goes',
		'file'    => $rows,
		'search'  => 'if ( false !== $by && $this->left->stays( $name, $says ) ) {',
		'replace' => 'if ( false ) {',
		'run'     => $it( 'OwnCopyLeftTest', 'testARowTooLargeForAPacketThatStaysAwayIsNoReasonToStop' ),
		'expect'  => '/testARowTooLargeForAPacketThatStaysAwayIsNoReasonToStop/',
	),
	array(
		'id'      => 'own-copy/no-write-access-of-this-site',
		'clause'  => 'settings(): the write access of this site is none to its copy, and the copy says so',
		'file'    => $left,
		'search'  => "serialize( array( 'site_mode' => 'read' ) + \$all )",
		'replace' => 'serialize( $all )',
		'run'     => $stays( 'testOfTheSettingsOnlyTheOnesNamedGoAndWriteAccessIsOff' ),
		'expect'  => '/testOfTheSettingsOnlyTheOnesNamedGoAndWriteAccessIsOff/',
	),
	array(
		'id'      => 'own-copy/beside-its-place-it-ends-the-same',
		'clause'  => 'beside(): the name a PHP file has until it takes its place is one the web server runs',
		'file'    => $dir,
		'search'  => "( '' === \$end || strlen( \$end ) > 32 ? '' : '.' . \$end )",
		'replace' => "'.tmp'",
		'run'     => $its( 'testTheNameBesideAPlaceEndsAsTheOneThere' ),
		'expect'  => '/testTheNameBesideAPlaceEndsAsTheOneThere/',
	),
	array(
		'id'      => 'own-copy/no-way-to-the-files-of-this-site',
		'clause'  => 'NEVER: the way this site reaches its files with is none of its copy',
		'file'    => $conf,
		'search'  => "'/^(?:FTPS?|SSH|FS)_/i',",
		'replace' => "'/^SSH_/i',",
		'run'     => $its( 'testWhichConstantsGoAlong' ),
		'expect'  => '/testWhichConstantsGoAlong/',
	),
	array(
		'id'      => 'own-copy/not-into-itself',
		'clause'  => 'entry(): the folder of the copy is not part of it',
		'file'    => $check,
		'search'  => 'if ( $copy === $path || ',
		'replace' => 'if ( ',
		'run'     => $names( 'testTheFolderOfTheCopyIsNotPartOfIt' ),
		'expect'  => '/testTheFolderOfTheCopyIsNotPartOfIt/',
	),
	array(
		'id'      => 'own-copy/no-password-beside-it',
		'clause'  => 'left_out(): what is left of a wp-config.php stays away as it does',
		'file'    => $check,
		'search'  => "false !== strpos( \$name, 'wp-config' )",
		'replace' => "'wp-config.php' === \$name",
		'run'     => $names( 'testWhatACopyLeavesOutByItsName' ),
		'expect'  => '/testWhatACopyLeavesOutByItsName/',
	),
	array(
		'id'      => 'own-copy/protected-before-anything-lies-in-it',
		'clause'  => 'order(): what protects a folder comes first',
		'file'    => $files,
		'search'  => "'.htaccess' === \$low ? '0'",
		'replace' => "'.htaccess' === \$low ? '3'",
		'run'     => $comes( 'testWhatProtectsAFolderComesFirstAndTheRestByItsBytes' ),
		'expect'  => '/testWhatProtectsAFolderComesFirstAndTheRestByItsBytes/',
	),
	array(
		'id'      => 'own-copy/what-nobody-knows-restricts',
		'clause'  => 'open_by_apache(): a line that is none of those that keep nobody out does, whatever it says',
		'file'    => $rules,
		'search'  => '} elseif ( 1 !== preg_match( self::HARMLESS, $says ) ) {',
		'replace' => "} elseif ( 1 === preg_match( '#^(?:Deny|Require)#i', \$says ) ) {",
		'run'     => $lines( 'testWhichHtaccessKeepsSomebodyOut' ),
		'expect'  => '/testWhichHtaccessKeepsSomebodyOut/',
	),
	array(
		'id'      => 'own-copy/not-into-itself-by-a-link',
		'clause'  => 'behind(): a link to what holds this site is not followed',
		'file'    => $check,
		'search'  => 'return self::holds( $to, $places[\'root\'] ) || ',
		'replace' => 'return ',
		'run'     => $names( 'testAFolderAboveThisOneIsKnownUnderAnotherNameToo' ),
		'expect'  => '/testAFolderAboveThisOneIsKnownUnderAnotherNameToo/',
	),
	array(
		'id'      => 'own-copy/nobody-comes-in',
		'clause'  => 'guard(): a request without the key ends before WordPress loads',
		'file'    => $conf,
		'search'  => "if ( ! isset( \\\$_SERVER['\$field'] ) || ! hash_equals(",
		'replace' => "if ( isset( \\\$_SERVER['\$field'] ) && ! hash_equals(",
		'run'     => $its( 'testWithoutTheKeyNothingLoads' ),
		'expect'  => '/testWithoutTheKeyNothingLoads/',
	),
	array(
		'id'      => 'own-copy/no-form-for-the-copy-is-taken-here',
		'clause'  => 'answer(): a request for the copy ends here whatever its method',
		'file'    => $hands,
		'search'  => 'if ( null === $to || ! self::stands( $its ) ) {',
		'replace' => "if ( null === \$to || ! in_array( \$_SERVER['REQUEST_METHOD'], array( 'GET', 'HEAD' ), true ) || ! self::stands( \$its ) ) {",
		'run'     => $goes( 'testARequestForTheCopyEndsHere' ),
		'expect'  => '/testARequestForTheCopyEndsHere/',
	),
	array(
		'id'      => 'own-copy/its-whole-name',
		'clause'  => 'to(): an address that only begins like the copy is one of this site',
		'file'    => $hands,
		'search'  => "0 !== strpos( \$path . '/', \$at . '/' )",
		'replace' => '0 !== strpos( $path, $at )',
		'run'     => $goes( 'testWhereAnAddressOfThisSiteLeadsInTheCopy' ),
		'expect'  => '/testWhereAnAddressOfThisSiteLeadsInTheCopy/',
	),
	array(
		'id'      => 'own-copy/no-other-server',
		'clause'  => 'leads_inside(): what begins with a stroke is no rest of an address of the copy',
		'file'    => $in,
		'search'  => "'#^[/\\\\\\\\]|^[a-z]",
		'replace' => "'#^[a-z]",
		'run'     => $goes( 'testTheCopyTakesOnlyTheRestOfAnAddressOfItsOwn' ),
		'expect'  => '/testTheCopyTakesOnlyTheRestOfAnAddressOfItsOwn/',
	),
	array(
		'id'      => 'own-copy/what-says-something-stays',
		'clause'  => 'text(): a request that says something to another server gets an error and does not leave',
		'file'    => $quiet,
		'search'  => "\t\t}\n\t\treturn new WP_Error( 'http_request_not_executed', %says% );",
		'replace' => "\t\t}\n\t\treturn \$answer;",
		'run'     => $sends( 'testWhichRequestLeavesTheCopy' ),
		'expect'  => '/testWhichRequestLeavesTheCopy/',
	),
	array(
		'id'      => 'own-copy/no-mail',
		'clause'  => 'text(): a mail ends before it is sent',
		'file'    => $quiet,
		'search'  => "'function'      => '__return_true',",
		'replace' => "'function'      => '__return_null',",
		'run'     => $sends( 'testNoMailNoTaskAndNoWebhook' ),
		'expect'  => '/testNoMailNoTaskAndNoWebhook/',
	),
	array(
		'id'      => 'own-copy/paid-by-hand',
		'clause'  => 'text(): the checkout offers no way to pay but those by hand',
		'file'    => $quiet,
		'search'  => "return array( 'WC_Gateway_BACS', 'WC_Gateway_Cheque', 'WC_Gateway_COD' );",
		'replace' => "return array( 'WC_Gateway_BACS', 'WC_Gateway_Cheque', 'WC_Gateway_COD', 'WC_Gateway_Paypal' );",
		'run'     => $sends( 'testOnlyWhatIsPaidByHandIsOffered' ),
		'expect'  => '/testOnlyWhatIsPaidByHandIsOffered/',
	),
	array(
		'id'      => 'own-copy/without-the-access-to-a-store',
		'clause'  => 'closed(): what opens the store of the pictures of this site does not go',
		'file'    => $left,
		'search'  => '$all = array_diff_key( $all, $access );',
		'replace' => '$all = $all + $access;',
		'run'     => $stays( 'testThePicturesOfAStoreGoWithoutTheAccessToIt' ),
		'expect'  => '/testThePicturesOfAStoreGoWithoutTheAccessToIt/',
	),
	array(
		'id'      => 'own-copy/no-newsletter-that-waits',
		'clause'  => 'text(): a newsletter that waits is not sent, whoever allowed it',
		'file'    => $quiet,
		'search'  => "['mailpoet_allow_sending_in_non_production'][ PHP_INT_MAX ][] = array(\n\t'function'      => '__return_false',",
		'replace' => "['mailpoet_allow_sending_in_non_production'][ PHP_INT_MAX ][] = array(\n\t'function'      => '__return_true',",
		'run'     => $sends( 'testNoNewsletterThatWaitsIsLetGo' ),
		'expect'  => '/testNoNewsletterThatWaitsIsLetGo/',
	),
	array(
		'id'      => 'own-copy/paid-by-hand-in-blocks',
		'clause'  => 'text(): the checkout of blocks knows no way to pay but those by hand',
		'file'    => $quiet,
		'search'  => '$all->unregister( $way );',
		'replace' => '$all->get_all_registered();',
		'run'     => $sends( 'testOnlyWhatIsPaidByHandIsInTheCheckoutOfBlocks' ),
		'expect'  => '/testOnlyWhatIsPaidByHandIsInTheCheckoutOfBlocks/',
	),
	array(
		'id'      => 'own-copy/where-the-site-keeps-its-store',
		'clause'  => 'site_keeps(): the copy has its store beside the site only where a manifest there is that site\'s',
		'file'    => $store,
		'search'  => "self::\$site_keeps = false;",
		'replace' => "self::\$site_keeps = true;",
		'run'     => $keeps( 'testWithoutTheManifestOfThatSiteAnOwnCopyHasThePlaceOfEverySite' ),
		'expect'  => '/testWithoutTheManifestOfThatSiteAnOwnCopyHasThePlaceOfEverySite/',
	),
	array(
		'id'      => 'own-copy/the-empty-folder-beside-the-site',
		'clause'  => 'uninstall(): the empty folder that goes is the one the store was in',
		'file'    => $store,
		'search'  => '$parent = self::beside( $id );',
		'replace' => "\$parent = dirname( untrailingslashit( ABSPATH ) ) . '/' . self::PARENT;",
		'run'     => $keeps( 'testUninstalledAnOwnCopyTakesItsFolderAndTheEmptyOneAboveIt' ),
		'expect'  => '/testUninstalledAnOwnCopyTakesItsFolderAndTheEmptyOneAboveIt/',
	),
);
