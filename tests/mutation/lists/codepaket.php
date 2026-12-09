<?php
/**
 * The clauses of Z8b branch 4 (plan 3.1 Z4 early, Z5, Z6 at their one places;
 * 9.8; decisions D1, D2, D4, D5, D7, O1 and the fixes V2 to V5 of the
 * pre-check): from_org() and the shared downloader, the packages of code and
 * the build from them, complete() with the parser (1 MiB, the memory), php -l
 * and the requirements, ready only from complete(), the host of updates in
 * the line of a unit, the building folder of the store, and the four fixes.
 * Held by the unit suite (SyncCodeStageTest, SyncManifestTest, StoreInputsTest,
 * FreeSinceFourElevenTest) and by the integration suite (CodeStageTest,
 * SyncPackageTest, StoreInputsTest; the sites running, AB_IT_ROOT set).
 *
 * @package AlphaBridge_MCP
 */

$it   = static fn( string $class, string $test ): array => array( 'vendor/bin/phpunit', '--no-progress', '-c', 'tests/integration/phpunit.xml.dist', '--filter', '/[^A-Za-z0-9_]' . $class . '::' . $test . '( |$)/' );
$unit = static fn( string $class, string $test ): array => array( 'vendor/bin/phpunit', '--no-progress', '--filter', '/[^A-Za-z0-9_]' . $class . '::' . $test . '( |$)/' );

return array(
	array(
		'id'      => 'codepaket/z5-https',
		'clause'  => 'fetch_zip(): https only',
		'file'    => 'includes/sync/class-sync-code-stage.php',
		'search'  => 'if ( ! is_string( $url ) || ! is_string( $to ) || 0 !== strpos( $url, \'https://\' ) || ! is_int( $max ) || $max < 1 ) {',
		'replace' => 'if ( ! is_string( $url ) || ! is_string( $to ) || ! is_int( $max ) || $max < 1 ) {',
		'run'     => $unit( 'SyncCodeStageFreeTest', 'testTheDownloaderRefusesWhatIsNotAWholeZipOfItsLimit' ),
		'expect'  => '/testTheDownloaderRefusesWhatIsNotAWholeZipOfItsLimit/',
	),
	array(
		'id'      => 'codepaket/z5-no-redirect',
		'clause'  => 'fetch_zip(): no redirect followed',
		'file'    => 'includes/sync/class-sync-code-stage.php',
		'search'  => '				\'redirection\'         => 0,',
		'replace' => '				\'redirection\'         => 3,',
		'run'     => $unit( 'SyncCodeStageFreeTest', 'testTheDownloaderRefusesWhatIsNotAWholeZipOfItsLimit' ),
		'expect'  => '/testTheDownloaderRefusesWhatIsNotAWholeZipOfItsLimit/',
	),
	array(
		'id'      => 'codepaket/z5-limit-plus-one',
		'clause'  => 'fetch_zip(): one byte past the limit is read (V2)',
		'file'    => 'includes/sync/class-sync-code-stage.php',
		'search'  => '				\'limit_response_size\' => $max + 1,',
		'replace' => '				\'limit_response_size\' => $max,',
		'run'     => $unit( 'SyncCodeStageFreeTest', 'testTheDownloaderRefusesWhatIsNotAWholeZipOfItsLimit' ),
		'expect'  => '/testTheDownloaderRefusesWhatIsNotAWholeZipOfItsLimit/',
	),
	array(
		'id'      => 'codepaket/z5-size',
		'clause'  => 'fetch_zip(): more than the limit is refused, never cut (V2)',
		'file'    => 'includes/sync/class-sync-code-stage.php',
		'search'  => 'if ( ! is_int( $size ) || $size < 1 || $size > $max ) {',
		'replace' => 'if ( ! is_int( $size ) || $size < 1 ) {',
		'run'     => $unit( 'SyncCodeStageFreeTest', 'testTheDownloaderRefusesWhatIsNotAWholeZipOfItsLimit' ),
		'expect'  => '/testTheDownloaderRefusesWhatIsNotAWholeZipOfItsLimit/',
	),
	array(
		'id'      => 'codepaket/z5-status',
		'clause'  => 'fetch_zip(): only an answer 200',
		'file'    => 'includes/sync/class-sync-code-stage.php',
		'search'  => '		if ( 200 !== $status ) {',
		'replace' => '		if ( false ) {',
		'run'     => $unit( 'SyncCodeStageFreeTest', 'testTheDownloaderRefusesWhatIsNotAWholeZipOfItsLimit' ),
		'expect'  => '/testTheDownloaderRefusesWhatIsNotAWholeZipOfItsLimit/',
	),
	array(
		'id'      => 'codepaket/z5-zip',
		'clause'  => 'fetch_zip(): only a ZIP',
		'file'    => 'includes/sync/class-sync-code-stage.php',
		'search'  => 'if ( "PK\\x03\\x04" !== $head && "PK\\x05\\x06" !== $head ) {',
		'replace' => 'if ( false ) {',
		'run'     => $unit( 'SyncCodeStageFreeTest', 'testTheDownloaderRefusesWhatIsNotAWholeZipOfItsLimit' ),
		'expect'  => '/testTheDownloaderRefusesWhatIsNotAWholeZipOfItsLimit/',
	),
	array(
		'id'      => 'codepaket/ex-paths',
		'clause'  => 'make_code(): only the paths asked for (F4: the three files)',
		'file'    => 'includes/sync/class-sync-export.php',
		'search'  => '			if ( null !== $one[\'paths\'] && ! isset( $one[\'paths\'][ $named ] ) ) {',
		'replace' => '			if ( false ) {',
		'run'     => $it( 'CodeStageTest', 'testAnOwnPluginComesAsAPackageOfCodeWithOnlyTheFilesTheLiveUnitLacks' ),
		'expect'  => '/testAnOwnPluginComesAsAPackageOfCodeWithOnlyTheFilesTheLiveUnitLacks/',
	),
	array(
		'id'      => 'codepaket/ex-missing-path',
		'clause'  => 'code_unit(): a path asked for that the unit does not hold packs nothing',
		'file'    => 'includes/sync/class-sync-export.php',
		'search'  => '		if ( null !== $one[\'paths\'] && count( $found ) !== count( $one[\'paths\'] ) ) {',
		'replace' => '		if ( false ) {',
		'run'     => $it( 'CodeStageTest', 'testAnOwnPluginComesAsAPackageOfCodeWithOnlyTheFilesTheLiveUnitLacks' ),
		'expect'  => '/testAnOwnPluginComesAsAPackageOfCodeWithOnlyTheFilesTheLiveUnitLacks/',
	),
	array(
		'id'      => 'codepaket/ex-own',
		'clause'  => 'code_unit(): AlphaBridge itself goes into no package of code (E12)',
		'file'    => 'includes/sync/class-sync-export.php',
		'search'  => '		if ( is_wp_error( AB_MCP_Own_Files::own_file_refusal( $path ) ) ) {
			return \'own\';',
		'replace' => '		if ( false ) {
			return \'own\';',
		'run'     => $it( 'CodeStageTest', 'testAlphaBridgeItselfGoesIntoNoPackageOfCode' ),
		'expect'  => '/testAlphaBridgeItselfGoesIntoNoPackageOfCode/',
	),
	array(
		'id'      => 'codepaket/d2-version-text',
		'clause'  => 'install_version(): a version that is no text is refused, never the newest (D2)',
		'file'    => 'includes/tools/class-tools-install-update.php',
		'search'  => 'if ( ! is_string( $version ) || 1 !== preg_match(',
		'replace' => 'if ( 1 !== preg_match(',
		'run'     => $it( 'CodeStageTest', 'testTheInstallToolsTakeAnExactVersionOfWordpressOrgThroughTheDownloader' ),
		'expect'  => '/testTheInstallToolsTakeAnExactVersionOfWordpressOrgThroughTheDownloader/',
	),
	array(
		'id'      => 'codepaket/ex-left',
		'clause'  => 'code_fit(): what does not fit goes to left, the unit over several packages (F43)',
		'file'    => 'includes/sync/class-sync-export.php',
		'search'  => '} elseif ( $total + $file[\'size\'] > $max || $lines + $pieces > AB_MCP_Sync_Manifest::MAX_OBJECTS ) {',
		'replace' => '} elseif ( false ) {',
		'run'     => $unit( 'SyncCodeStageFreeTest', 'testTheFilesOfAUnitFitAPackageByBytesAndByLinesAndTheRestIsLeft' ),
		'expect'  => '/testTheFilesOfAUnitFitAPackageByBytesAndByLinesAndTheRestIsLeft/',
	),
	array(
		'id'      => 'codepaket/ex-complete',
		'clause'  => 'make_code(): a unit is complete in a package only with every file asked for',
		'file'    => 'includes/sync/class-sync-export.php',
		'search'  => '		$out[\'complete\'] = array() === $out[\'too_large\'] && array() === $out[\'left\'];',
		'replace' => '		$out[\'complete\'] = true;',
		'run'     => $unit( 'SyncCodeStageFreeTest', 'testTheFilesOfAUnitFitAPackageByBytesAndByLinesAndTheRestIsLeft' ),
		'expect'  => '/testTheFilesOfAUnitFitAPackageByBytesAndByLinesAndTheRestIsLeft/',
	),
	array(
		'id'      => 'codepaket/d1-host-of',
		'clause'  => 'update_host_of(): another host of any main file is the host of the unit',
		'file'    => 'includes/sync/class-sync-env.php',
		'search'  => '			if ( ! in_array( $host, self::WPORG_HOSTS, true ) ) {
				return $host;',
		'replace' => '			if ( false ) {
				return $host;',
		'run'     => $unit( 'SyncCodeStageFreeTest', 'testTheHostOfAUnitIsAnotherOneWhereAnyMainFileNamesOne' ),
		'expect'  => '/testTheHostOfAUnitIsAnotherOneWhereAnyMainFileNamesOne/',
	),
	array(
		'id'      => 'codepaket/d1-old-line',
		'clause'  => 'shaped(): a line of a unit of a version before is taken without update_uri',
		'file'    => 'includes/sync/class-sync-env.php',
		'search'  => 'if ( in_array( $line[\'env\'], self::UNITS, true ) && ! array_key_exists( \'update_uri\', $line ) ) {',
		'replace' => 'if ( false ) {',
		'run'     => $unit( 'SyncCodeStageTest', 'testALineOfAUnitOfAVersionBeforeHasNoHostOfUpdatesAndFetchesNothing' ),
		'expect'  => '/testALineOfAUnitOfAVersionBeforeHasNoHostOfUpdatesAndFetchesNothing/',
	),
	array(
		'id'      => 'codepaket/d1-host-only',
		'clause'  => 'update_hosts(): only the host goes into a line',
		'file'    => 'includes/sync/class-sync-env.php',
		'search'  => '		return self::name( strtolower( $host ) );',
		'replace' => '		return self::name( strtolower( $uri ) );',
		'run'     => $unit( 'SyncCodeStageFreeTest', 'testTheHostOfAUnitIsAnotherOneWhereAnyMainFileNamesOne' ),
		'expect'  => '/testTheHostOfAUnitIsAnotherOneWhereAnyMainFileNamesOne/',
	),
	array(
		'id'      => 'codepaket/d4-aged',
		'clause'  => 'temp_gone(): a building folder past TMP_AGE goes with what is in it',
		'file'    => 'includes/class-protected-store.php',
		'search'  => '		if ( $folder ) {
			$aged[ $p ] = true;',
		'replace' => '		if ( false ) {
			$aged[ $p ] = true;',
		'run'     => $it( 'CodeStageTest', 'testABuildingFolderGoesOnlyByItsAgeOrByItsOwnRequest' ),
		'expect'  => '/testABuildingFolderGoesOnlyByItsAgeOrByItsOwnRequest/',
	),
	array(
		'id'      => 'codepaket/d4-own',
		'clause'  => 'own_temp(): what lies in a building folder of this request goes with it',
		'file'    => 'includes/class-protected-store.php',
		'search'  => '( isset( self::$noted[ $build ] ) || isset( $aged[ $build ] ) )',
		'replace' => '( isset( $aged[ $build ] ) )',
		'run'     => $it( 'CodeStageTest', 'testABuildingFolderGoesOnlyByItsAgeOrByItsOwnRequest' ),
		'expect'  => '/testABuildingFolderGoesOnlyByItsAgeOrByItsOwnRequest/',
	),
	array(
		'id'      => 'codepaket/d4-sweep-own',
		'clause'  => 'sweep(): a building folder this request still uses is not taken',
		'file'    => 'includes/class-protected-store.php',
		'search'  => '&& ! isset( self::$noted[ $tmp . \'/\' . $file ] ) ) {',
		'replace' => ') {',
		'run'     => $it( 'CodeStageTest', 'testABuildingFolderGoesOnlyByItsAgeOrByItsOwnRequest' ),
		'expect'  => '/testABuildingFolderGoesOnlyByItsAgeOrByItsOwnRequest/',
	),
	array(
		'id'      => 'codepaket/d4-drop-only-build',
		'clause'  => 'drop_build(): only a building folder right in tmp/',
		'file'    => 'includes/class-protected-store.php',
		'search'  => 'dirname( $path ) !== $root . \'/\' . self::TMP || 0 !== strpos( basename( $path ), self::TMP_PREFIX ) ) {',
		'replace' => 'false ) {',
		'run'     => $it( 'CodeStageTest', 'testABuildingFolderGoesOnlyByItsAgeOrByItsOwnRequest' ),
		'expect'  => '/testABuildingFolderGoesOnlyByItsAgeOrByItsOwnRequest/',
	),
	array(
		'id'      => 'codepaket/d4-build-row',
		'clause'  => 'temp_gone(): the age of a building folder by its row tmp.build_mtime',
		'file'    => 'includes/class-protected-store.php',
		'search'  => '$mtime  = $folder ? AB_MCP_Store_Inputs::read( \'tmp.build_mtime\', AB_MCP_Shape::field( $stat, \'mtime\' ) ) :',
		'replace' => '$mtime  = $folder ? AB_MCP_Shape::field( $stat, \'mtime\' ) :',
		'run'     => $it( 'StoreInputsTest', 'testEveryWrongFormOfARowReachesItsConsumerInTheStoreAsUnknown' ),
		'expect'  => '/testEveryWrongFormOfARowReachesItsConsumerInTheStoreAsUnknown/',
	),
	array(
		'id'      => 'codepaket/v2-install-limit',
		'clause'  => 'package_from_args(): one byte past the limit is read, more is refused (V2)',
		'file'    => 'includes/tools/class-tools-install-update.php',
		'search'  => '					\'limit_response_size\' => $max + 1,',
		'replace' => '					\'limit_response_size\' => $max,',
		'run'     => $unit( 'FreeSinceFourElevenTest', 'testAZipPastItsLimitAtAnAddressIsRefusedNeverCut' ),
		'expect'  => '/testAZipPastItsLimitAtAnAddressIsRefusedNeverCut/',
	),
	array(
		'id'      => 'codepaket/v3-unknown-keeps',
		'clause'  => 'bound(): a binding that cannot be read keeps the package (V3)',
		'file'    => 'includes/sync/class-sync-export.php',
		'search'  => '		if ( null === $now ) {
			return false;
		}
		AB_MCP_Protected_Store::remove( \'out\'',
		'replace' => '		AB_MCP_Protected_Store::remove( \'out\'',
		'run'     => $it( 'SyncPackageTest', 'testAPackageWhoseBindingOfNowCannotBeReadIsKeptAndNotGivenOut' ),
		'expect'  => '/testAPackageWhoseBindingOfNowCannotBeReadIsKeptAndNotGivenOut/',
	),
	array(
		'id'      => 'codepaket/v4-inflate',
		'clause'  => 'taken(): a chunk that does not inflate is refused (V4)',
		'file'    => 'includes/sync/class-sync-import.php',
		'search'  => '			if ( ! is_string( $text ) || ( \'\' !== $text && "\\n" !== substr( $text, -1 ) ) ) {
				/* translators: %s: id of the package (package_id). */
				return new WP_Error( \'ab_mcp_sync_import_unread\'',
		'replace' => '			if ( false ) {
				/* translators: %s: id of the package (package_id). */
				return new WP_Error( \'ab_mcp_sync_import_unread\'',
		'run'     => $it( 'CodeStageTest', 'testAChunkThatDoesNotInflateWhenAPackageIsReadIsRefusedNeverReadAsNoLines' ),
		'expect'  => '/testAChunkThatDoesNotInflateWhenAPackageIsReadIsRefusedNeverReadAsNoLines/',
	),
	array(
		'id'      => 'codepaket/v5-clock-form',
		'clause'  => 'clock(): only a whole number above 0 (V5)',
		'file'    => 'includes/sync/class-sync-manifest.php',
		'search'  => '		return is_int( $now ) && $now > 0 ? $now : null;',
		'replace' => '		return $now;',
		'run'     => $unit( 'SyncManifestTest', 'testNoTimeOfTheClockSignsOrReadsAPackage' ),
		'expect'  => '/testNoTimeOfTheClockSignsOrReadsAPackage/',
	),
	array(
		'id'      => 'codepaket/v5-sign',
		'clause'  => 'sign(): no time, nothing signed (V5)',
		'file'    => 'includes/sync/class-sync-manifest.php',
		'search'  => '		$now = self::clock( $now );
		if ( null === $now ) {
			return self::clock_refusal();
		}
		$manifest = array_merge(',
		'replace' => '		$now = self::clock( $now );
		$manifest = array_merge(',
		'run'     => $unit( 'SyncManifestTest', 'testNoTimeOfTheClockSignsOrReadsAPackage' ),
		'expect'  => '/testNoTimeOfTheClockSignsOrReadsAPackage/',
	),
	array(
		'id'      => 'codepaket/v5-verify',
		'clause'  => 'verify(): no time, nothing read (V5)',
		'file'    => 'includes/sync/class-sync-manifest.php',
		'search'  => '		$now = self::clock( $now );
		if ( null === $now ) {
			return self::clock_refusal();
		}

		// The envelope.',
		'replace' => '		$now = self::clock( $now );

		// The envelope.',
		'run'     => $unit( 'SyncManifestTest', 'testNoTimeOfTheClockSignsOrReadsAPackage' ),
		'expect'  => '/testNoTimeOfTheClockSignsOrReadsAPackage/',
	),
	array(
		'id'      => 'codepaket/v5-the-clock',
		'clause'  => 'clock(): the one checked clock where no time is given (V5)',
		'file'    => 'includes/sync/class-sync-manifest.php',
		'search'  => '			$now = AB_MCP_Sync_Run::now();',
		'replace' => '			$now = time();',
		'run'     => $unit( 'SyncManifestTest', 'testNoTimeOfTheClockSignsOrReadsAPackage' ),
		'expect'  => '/testNoTimeOfTheClockSignsOrReadsAPackage/',
	),
	array(
		'id'      => 'codepaket/d1-unit-host',
		'clause'  => 'unit_host(): a head of a main file not read leaves the host unknown, never none',
		'file'    => 'includes/sync/class-sync-env.php',
		'search'  => '		if ( ! isset( $ctx[\'uris\'] ) || array() !== array_diff_key( array_flip( $files ), $ctx[\'uris\'] ) ) {',
		'replace' => '		if ( ! isset( $ctx[\'uris\'] ) ) {',
		'run'     => $unit( 'SyncCodeStageFreeTest', 'testTheHostOfAUnitIsAnotherOneWhereAnyMainFileNamesOne' ),
		'expect'  => '/testTheHostOfAUnitIsAnotherOneWhereAnyMainFileNamesOne/',
	),
	array(
		'id'      => 'codepaket/d1-no-host-sign',
		'clause'  => 'update_hosts(): an address of signs only names itself, never no host',
		'file'    => 'includes/sync/class-sync-env.php',
		'search'  => '			$host  = false === $first ? $uri : $first;',
		'replace' => '			$host  = false === $first ? \'\' : $first;',
		'run'     => $unit( 'SyncCodeStageFreeTest', 'testTheHostOfAUnitIsAnotherOneWhereAnyMainFileNamesOne' ),
		'expect'  => '/testTheHostOfAUnitIsAnotherOneWhereAnyMainFileNamesOne/',
	),
	array(
		'id'      => 'codepaket/d2-bad-version',
		'clause'  => 'install_version(): only a version and a slug as wordpress.org names them (D2)',
		'file'    => 'includes/tools/class-tools-install-update.php',
		'search'  => '		if ( ! is_string( $version ) || 1 !== preg_match( AB_MCP_Sync_Code_Stage::ORG_VERSION, $version ) || \'trunk\' === $version || 1 !== preg_match( AB_MCP_Sync_Code_Stage::ORG_SLUG, $slug ) ) {',
		'replace' => '		if ( false ) {',
		'run'     => $it( 'CodeStageTest', 'testTheInstallToolsTakeAnExactVersionOfWordpressOrgThroughTheDownloader' ),
		'expect'  => '/testTheInstallToolsTakeAnExactVersionOfWordpressOrgThroughTheDownloader/',
	),
	array(
		'id'      => 'codepaket/d2-unavailable',
		'clause'  => 'install_version(): a version the shared downloader does not fetch installs nothing (D2)',
		'file'    => 'includes/tools/class-tools-install-update.php',
		'search'  => '		if ( true !== $got ) {',
		'replace' => '		if ( false ) {',
		'run'     => $it( 'CodeStageTest', 'testTheInstallToolsTakeAnExactVersionOfWordpressOrgThroughTheDownloader' ),
		'expect'  => '/testTheInstallToolsTakeAnExactVersionOfWordpressOrgThroughTheDownloader/',
	),
	array(
		'id'      => 'codepaket/a1-web-ready-config',
		'clause'  => 'web_ready(): in the uploads no file that configures the web server or PHP (Codex round 1, A1)',
		'file'    => 'includes/class-protected-store.php',
		'search'  => '		if ( array() !== $config || count( $paths ) !== count( array_filter( $paths, \'is_string\' ) ) ) {',
		'replace' => '		if ( false ) {',
		'run'     => $it( 'CodeStageTest', 'testAStoreInTheUploadsTakesNoUnitItWouldRefuseNotEvenIntoABuildingFolder' ),
		'expect'  => '/testAStoreInTheUploadsTakesNoUnitItWouldRefuseNotEvenIntoABuildingFolder/',
	),
	array(
		'id'      => 'codepaket/a1-web-ready-proof',
		'clause'  => 'web_ready(): in the uploads only with the PHP proof (Codex round 1, A1)',
		'file'    => 'includes/class-protected-store.php',
		'search'  => '		if ( true !== self::locked( $root, static fn() => self::php_proved( $id ) ) ) {',
		'replace' => '		if ( false ) {',
		'run'     => $it( 'CodeStageTest', 'testAStoreInTheUploadsTakesNoUnitItWouldRefuseNotEvenIntoABuildingFolder' ),
		'expect'  => '/testAStoreInTheUploadsTakesNoUnitItWouldRefuseNotEvenIntoABuildingFolder/',
	),
	array(
		'id'      => 'codepaket/a2-head-unknown',
		'clause'  => 'host_of_head(): a head not of the form of its row stage.update_head is unknown (Codex round 1, A2)',
		'file'    => 'includes/sync/class-sync-env.php',
		'search'  => '		$head = AB_MCP_Store_Inputs::read( \'stage.update_head\', $raw );
		if ( null === $head ) {',
		'replace' => '		$head = AB_MCP_Store_Inputs::read( \'stage.update_head\', $raw );
		if ( false ) {',
		'run'     => $unit( 'SyncCodeStageTest', 'testAHeadOfTheStagingSiteThatDoesNotReadWholeLeavesTheHostUnknown' ),
		'expect'  => '/testAHeadOfTheStagingSiteThatDoesNotReadWholeLeavesTheHostUnknown/',
	),
	array(
		'id'      => 'codepaket/a2-read-whole',
		'clause'  => 'head_read(): a head that reads shorter than its first 8 KiB or its size is unknown (Codex round 1, A2, A4)',
		'file'    => 'includes/sync/class-sync-env.php',
		'search'  => ' || strlen( $text ) !== min( $size, 8192 ) ) {',
		'replace' => ' ) {',
		'run'     => $unit( 'SyncCodeStageTest', 'testAHeadOfTheStagingSiteThatDoesNotReadWholeLeavesTheHostUnknown' ),
		'expect'  => '/testAHeadOfTheStagingSiteThatDoesNotReadWholeLeavesTheHostUnknown/',
	),
	array(
		'id'      => 'codepaket/b3-manifest-clock',
		'clause'  => 'AB_MCP_Sync_File_Manifest::now(): only a finite number is a time, never cast (Codex confirmation 1, B-3)',
		'file'    => 'includes/sync/class-sync-file-manifest.php',
		'search'  => '		return is_int( $now ) || ( is_float( $now ) && is_finite( $now ) ) ? $now : null;',
		'replace' => '		return $now;',
		'run'     => $unit( 'SyncFileManifestTest', 'testATimeThatIsNoFiniteNumberEndsTheReadingNeverOneWithoutEnd' ),
		'expect'  => '/testATimeThatIsNoFiniteNumberEndsTheReadingNeverOneWithoutEnd/',
	),
	array(
		'id'      => 'codepaket/b3-manifest-deadline',
		'clause'  => 'AB_MCP_Sync_File_Manifest::due(): the deadline a number, INF for none, never cast (Codex confirmation 1, B-3)',
		'file'    => 'includes/sync/class-sync-file-manifest.php',
		'search'  => '		if ( null !== $now && ( is_int( $deadline ) || ( is_float( $deadline ) && ( is_finite( $deadline ) || INF === $deadline ) ) ) && $now < $deadline ) {',
		'replace' => '		if ( null !== $now && $now < $deadline ) {',
		'run'     => $unit( 'SyncFileManifestTest', 'testATimeThatIsNoFiniteNumberEndsTheReadingNeverOneWithoutEnd' ),
		'expect'  => '/testATimeThatIsNoFiniteNumberEndsTheReadingNeverOneWithoutEnd/',
	),
);
