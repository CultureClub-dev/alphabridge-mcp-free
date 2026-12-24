<?php
/**
 * The clauses of the pages of the free Elementor («klick-elementor»), those
 * that would show a wrong page on the live site, or lose its contents, if
 * they fell: AB_MCP_Sync_Elementor and where AB_MCP_Sync_Builder_Lock and
 * AB_MCP_Sync_Post_Writer::keeping() ask it. The single names of its closed
 * lists are held by the cases of SyncElementorTest, one each, not here.
 *
 * Held by the unit suite (SyncElementorTest) and, for what needs two
 * WordPress sites or the HTML reader of WordPress, by the integration suite
 * (PutLiveElementorTest; the sites running, AB_IT_ROOT set).
 *
 * @package AlphaBridge_MCP
 */

$unit        = static fn( string $test ): array => array( 'vendor/bin/phpunit', '--no-progress', '--filter', '/[^A-Za-z0-9_]SyncElementorTest::' . $test . '( |$)/' );
$integration = static fn( string $test ): array => array( 'vendor/bin/phpunit', '-c', 'tests/integration/phpunit.xml.dist', '--no-progress', '--filter', '/[^A-Za-z0-9_]PutLiveElementorTest::' . $test . '( |$)/' );

$el    = 'includes/sync/class-sync-elementor.php';
$stays = 'testWhatStandsOnNoListStaysAndSaysWhy';
$typed = 'testWhatElementor4KeepsForTheWholeSiteStaysAndSaysWhy';

return array(
	array(
		'id'      => 'elementor/asked',
		'clause'  => 'locked(): a page of Elementor the takeover brings does not lock',
		'file'    => 'includes/sync/class-sync-builder-lock.php',
		'search'  => "\t\t\tif ( 'elementor' === \$id ) {",
		'replace' => "\t\t\tif ( false ) {",
		'run'     => $unit( 'testAPageOfElementsOnTheListGoes' ),
		'expect'  => '/testAPageOfElementsOnTheListGoes/',
	),
	array(
		'id'      => 'elementor/field',
		'clause'  => 'judge(): a field of Elementor on no list keeps the page',
		'file'    => $el,
		'search'  => "\t\t\t\treturn 'field:' . self::name( \$key );",
		'replace' => "\t\t\t\tcontinue;",
		'run'     => $unit( $stays ),
		'expect'  => "/$stays/",
	),
	array(
		'id'      => 'elementor/rows',
		'clause'  => 'judge(): a field that decides what is shown, stored twice, keeps the page',
		'file'    => $el,
		'search'  => "\t\t\t\treturn 'rows:' . \$key;",
		'replace' => "\t\t\t\tcontinue;",
		'run'     => $unit( $stays ),
		'expect'  => "/$stays/",
	),
	array(
		'id'      => 'elementor/page-settings',
		'clause'  => 'judge(): the settings of the page by the rules of those of an element',
		'file'    => $el,
		'search'  => "\t\t\$why = self::values( \$settings );\n",
		'replace' => "\t\t\$why = '';\n",
		'run'     => $unit( $stays ),
		'expect'  => "/$stays/",
	),
	array(
		'id'      => 'elementor/empty',
		'clause'  => 'judge(): an empty tree goes only with contents in post_content',
		'file'    => $el,
		'search'  => "return '' === trim( (string) ( \$row['post_content'] ?? '' ) ) ? 'empty' : '';",
		'replace' => "return '';",
		'run'     => $unit( 'testAPageWithAnEmptyTreeIsAnOrdinaryPageOnlyWhereItsContentsStandInPostContent' ),
		'expect'  => '/testAPageWithAnEmptyTreeIsAnOrdinaryPage/',
	),
	array(
		'id'      => 'elementor/part',
		'clause'  => 'elements(): a key on no list (templateID) keeps the page',
		'file'    => $el,
		'search'  => "\t\t\t\t\treturn 'part:' . self::name( \$key );",
		'replace' => "\t\t\t\t\tcontinue;",
		'run'     => $unit( $stays ),
		'expect'  => "/$stays/",
	),
	array(
		'id'      => 'elementor/inside',
		'clause'  => 'elements(): the elements inside an element are judged too',
		'file'    => $el,
		'search'  => "\$why = '' === \$why ? self::elements( \$inside ) : \$why;",
		'replace' => "\$why = \$why;",
		'run'     => $unit( $stays ),
		'expect'  => "/$stays/",
	),
	array(
		'id'      => 'elementor/entries',
		'clause'  => 'values(): a dynamic value or CSS in an entry of a list keeps the page',
		'file'    => $el,
		'search'  => "\$why = is_array( \$value ) ? self::values( \$value, \$atomic ) : '';",
		'replace' => "\$why = '';",
		'run'     => $unit( $stays ),
		'expect'  => "/$stays/",
	),
	array(
		'id'      => 'elementor/site-class',
		'clause'  => 'values(): a class of the whole site keeps the page',
		'file'    => $el,
		'search'  => "\t\t\treturn 'classes';",
		'replace' => "\t\t\treturn '';",
		'run'     => $unit( $typed ),
		'expect'  => "/$typed/",
	),
	array(
		'id'      => 'elementor/styles',
		'clause'  => 'elements(): the styles of an element of Elementor 4 are judged',
		'file'    => $el,
		'search'  => "\$why = '' === \$why ? self::values( \$styles, \$atomic ) : \$why;",
		'replace' => "\$why = \$why;",
		'run'     => $unit( $typed ),
		'expect'  => "/$typed/",
	),
	array(
		'id'      => 'elementor/html',
		'clause'  => 'plain(): a tag outside the list of the core (a script, a frame) keeps the page',
		'file'    => $el,
		'search'  => "if ( 'html' === \$type && ! self::plain( \$settings['html'] ?? '' ) ) {",
		'replace' => "if ( false ) {",
		'run'     => $integration( 'testTheWidgetForHtmlGoesOnlyWithTagsOfTheCore' ),
		'expect'  => '/testTheWidgetForHtmlGoesOnlyWithTagsOfTheCore/',
	),
	array(
		'id'      => 'elementor/kept',
		'clause'  => 'keeping(): a page whose old mode stays on the live site is not written',
		'file'    => 'includes/sync/class-sync-post-writer.php',
		'search'  => "\t\t\$why = AB_MCP_Sync_Elementor::kept( \$prepared['meta'], \$current['meta'], \$keep, (string) ( \$prepared['postarr']['post_content'] ?? '' ) );",
		'replace' => "\t\t\$why = '';",
		'run'     => $integration( 'testAPageTakenBackToTheBlockEditorGoesOnlyWithItsMode' ),
		'expect'  => '/testAPageTakenBackToTheBlockEditorGoesOnlyWithItsMode/',
	),
	array(
		'id'      => 'elementor/names-a-file',
		'clause'  => 'misnamed(): the counterpart of an image is a file here',
		'file'    => 'includes/sync/class-sync-field-refs.php',
		'search'  => "if ( ! isset( \$rows[ \$live ] ) || ! in_array( \$rows[ \$live ]['post_type'], \$types, true ) ||",
		'replace' => "if ( ! isset( \$rows[ \$live ] ) ||",
		'run'     => $integration( 'testAPageThatNamesNoImageOfTheCopyStays' ),
		'expect'  => '/testAPageThatNamesNoImageOfTheCopyStays/',
	),
	array(
		'id'      => 'elementor/reads-back',
		'clause'  => 'written(): a tree JSON would not give back is not written',
		'file'    => $el,
		'search'  => "return serialize( self::read( self::DATA, \$json ) ) === serialize( \$new ) ? \$json : null;",
		'replace' => "return \$json;",
		'run'     => $unit( 'testTheTreeIsWrittenByteForByteAsElementorStoresIt' ),
		'expect'  => '/testTheTreeIsWrittenByteForByteAsElementorStoresIt/',
	),
	array(
		'id'      => 'elementor/own-spelling',
		'clause'  => 'unpacked(): only in the spelling of Elementor, a key stored twice is read as stored',
		'file'    => $el,
		'search'  => "if ( null === \$tree || AB_MCP_Sync_Json::encode( \$tree, 'wp_json_encode' ) !== (string) \$raw ) {",
		'replace' => "if ( null === \$tree ) {",
		'run'     => $integration( 'testOnlyTheTreeOfAPageInTheSpellingOfElementorIsReadUnpacked' ),
		'expect'  => '/testOnlyTheTreeOfAPageInTheSpellingOfElementorIsReadUnpacked/',
	),
	array(
		'id'      => 'elementor/each-text',
		'clause'  => 'net(): each text of the tree is read to its own end',
		'file'    => $el,
		'search'  => "foreach ( isset( \$clean[ \$same ] ) ? array() : self::texts( \$tree ) as \$text ) {",
		'replace' => "foreach ( array() as \$text ) {",
		'run'     => $integration( 'testATextTheNetFollowsToItsEndGoesAndWhatItFindsStays' ),
		'expect'  => '/testATextTheNetFollowsToItsEndGoesAndWhatItFindsStays/',
	),
	array(
		'id'      => 'elementor/each-depth',
		'clause'  => 'texts(): in every depth, no setting left out',
		'file'    => $el,
		'search'  => "\$out += self::texts( \$item, \$at, \$names );",
		'replace' => "\$out += 1 < substr_count( \$at, '.' ) ? array() : self::texts( \$item, \$at, \$names );",
		'run'     => $integration( 'testATextTheNetFollowsToItsEndGoesAndWhatItFindsStays' ),
		'expect'  => '/testATextTheNetFollowsToItsEndGoesAndWhatItFindsStays/',
	),
	array(
		'id'      => 'elementor/found-counts',
		'clause'  => 'net(): what the net finds in the stored text counts, only its end does not',
		'file'    => $el,
		'search'  => "\$end === \$one['at'] && '*:unreadable_value' === \$one['key'] );",
		'replace' => "0 === strpos( \$one['at'], \$end ) );",
		'run'     => $integration( 'testATextTheNetFollowsToItsEndGoesAndWhatItFindsStays' ),
		'expect'  => '/testATextTheNetFollowsToItsEndGoesAndWhatItFindsStays/',
	),
	array(
		'id'      => 'elementor/too-deep-itself',
		'clause'  => 'net(): what was noted before the last check stays (a text nested too deep by itself)',
		'file'    => $el,
		'search'  => "\$known        = \$before[ \$list ] ?? array();",
		'replace' => "\$known        = array();",
		'run'     => $integration( 'testATextTheNetFollowsToItsEndGoesAndWhatItFindsStays' ),
		'expect'  => '/testATextTheNetFollowsToItsEndGoesAndWhatItFindsStays/',
	),
	array(
		'id'      => 'elementor/own-mark',
		'clause'  => 'net(): what one text holds ends the check of no other',
		'file'    => $el,
		'search'  => "AB_MCP_Sync_Net::check( \$acc, array( 'locks' => count( \$acc['locks'] ) ) + \$mark, \$kind, \$at, \$text, \$ctx, false, true );",
		'replace' => "AB_MCP_Sync_Net::check( \$acc, \$mark, \$kind, \$at, \$text, \$ctx, false, true );",
		'run'     => $integration( 'testNothingInATreeTurnsOffTheCheckOfWhatStandsBesideIt' ),
		'expect'  => '/testNothingInATreeTurnsOffTheCheckOfWhatStandsBesideIt/',
	),
	array(
		'id'      => 'elementor/read-again',
		'clause'  => 'net(): bytes are not read again only where a reading left the accumulator as it was',
		'file'    => $el,
		'search'  => "if ( \$acc === \$start && count(",
		'replace' => "if ( count(",
		'run'     => $unit( 'testTheSameTreeReadTwiceIsAnsweredTwiceAlike' ),
		'expect'  => '/testTheSameTreeReadTwiceIsAnsweredTwiceAlike/',
	),
	array(
		'id'      => 'elementor/entry-names',
		'clause'  => 'texts(): the name an entry gives counts for all under its value',
		'file'    => $el,
		'search'  => "\$out += self::texts( \$item, \$at, \$names );",
		'replace' => "\$out += self::texts( \$item, \$at );",
		'run'     => $integration( 'testTheNameOfAnEntryCountsForEveryTextOfItsValue' ),
		'expect'  => '/testTheNameOfAnEntryCountsForEveryTextOfItsValue/',
	),
	array(
		'id'      => 'elementor/taken',
		'clause'  => 'content_held(): the live site judges a page of Elementor of a package itself',
		'file'    => 'includes/sync/class-sync-import.php',
		'search'  => "if ( 'post' === \$kind && ! in_array( 'post:builder', array_column( \$locks, 'key' ), true ) ) {",
		'replace' => "if ( false ) {",
		'run'     => $integration( 'testTheLiveSiteDecidesAgainAboutThePageOfAPackage' ),
		'expect'  => '/testTheLiveSiteDecidesAgainAboutThePageOfAPackage/',
	),
	array(
		'id'      => 'elementor/builder-first',
		'clause'  => 'canonical_of(): what the check does not take in a page is the lock of the builder, first',
		'file'    => 'includes/sync/class-sync-db-kinds.php',
		'search'  => "\t\tAB_MCP_Sync_Builder_Lock::unread( \$acc, \$row, \$meta );\n",
		'replace' => "\t\tif ( false ) {}\n",
		'run'     => $integration( 'testTheGeneralCheckReadsATextAsItIsShown' ),
		'expect'  => '/testTheGeneralCheckReadsATextAsItIsShown/',
	),
);
