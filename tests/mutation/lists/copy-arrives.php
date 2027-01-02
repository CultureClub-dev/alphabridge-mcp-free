<?php
/**
 * A staging copy that connected with its live site makes itself private and
 * switches its write access on (AB_MCP_Sync_Copy::arrive()): with whose
 * agreement, in which order, and which sites never do; and which address is
 * this site, the live site or its copy (own(), is_origin()).
 *
 * @package AlphaBridge_MCP
 */

$mode    = 'includes/class-site-mode.php';
$preview = 'includes/class-preview-protection.php';
$copy    = 'includes/sync/class-sync-copy.php';
$test    = static fn( string $class, string $name ): array => array( 'vendor/bin/phpunit', '--no-progress', '--filter', '/[^A-Za-z0-9_]' . $class . '::' . $name . '( |$)/' );

return array(
	array(
		'id'      => 'copy-arrives/agreement',
		'clause'  => 'AB_MCP_Site_Mode::arrive(): only the agreement bound to the preparation of this copy',
		'file'    => $mode,
		'search'  => "self::copy_consent( \$prep['until'], \$prep['secret'], ",
		'replace' => "self::copy_consent( null, '', ",
		'run'     => $test( 'CopyWriteAccessTest', 'testWithoutTheAgreementOfThisCopyItStaysOff' ),
		'expect'  => '/testWithoutTheAgreementOfThisCopyItStaysOff/',
	),
	array(
		'id'      => 'copy-arrives/write-access-only-on-a-copy',
		'clause'  => 'AB_MCP_Site_Mode::arrive(): never on a live site, nor before the role stands',
		'file'    => $mode,
		'search'  => "\t\tif ( AB_MCP_Staging::ROLE_STAGING !== AB_MCP_Staging::role() ) {\n\t\t\treturn false;",
		'replace' => "\t\tif ( false ) {\n\t\t\treturn false;",
		'run'     => $test( 'CopyWriteAccessTest', 'testALiveSiteNeverSwitchesItOnByItself' ),
		'expect'  => '/testALiveSiteNeverSwitchesItOnByItself/',
	),
	array(
		'id'      => 'copy-arrives/noted-only-when-on',
		'clause'  => 'switch_on(): a copy notes the switching on only once it reads back as on',
		'file'    => $mode,
		'search'  => "\t\t\tif ( ! self::is_full() ) {\n\t\t\t\treturn \$record;",
		'replace' => "\t\t\tif ( false ) {\n\t\t\t\treturn \$record;",
		'run'     => $test( 'CopyWriteAccessTest', 'testAWriteThatIsNotStoredIsNoSuccessAndIsTriedAgain' ),
		'expect'  => '/testAWriteThatIsNotStoredIsNoSuccessAndIsTriedAgain/',
	),
	array(
		'id'      => 'copy-arrives/on-only-with-the-record',
		'clause'  => 'switch_on(): a copy goes on only beside the stored record of the agreement',
		'file'    => $mode,
		'search'  => "\t\t\tif ( ! self::recorded( \$record ) ) {",
		'replace' => "\t\t\tif ( false ) {",
		'run'     => $test( 'CopyWriteAccessTest', 'testItNeverGoesOnWithoutTheRecordOfTheAgreement' ),
		'expect'  => '/testItNeverGoesOnWithoutTheRecordOfTheAgreement/',
	),
	array(
		'id'      => 'copy-arrives/on-only-with-every-tool',
		'clause'  => 'switch_on(): a copy goes on only once its tools read back as on',
		'file'    => $mode,
		'search'  => "\t\t\tif ( ! \$brought && ! self::tools_on() ) {",
		'replace' => "\t\t\tif ( false ) {",
		'run'     => $test( 'CopyWriteAccessTest', 'testItNeverGoesOnWhileToolsAreOff' ),
		'expect'  => '/testItNeverGoesOnWhileToolsAreOff/',
	),
	array(
		'id'      => 'copy-arrives/private-only-on-a-copy',
		'clause'  => 'AB_MCP_Preview_Protection::arrive(): never closes a live site, nor before the role stands',
		'file'    => $preview,
		'search'  => "\t\tif ( '' !== self::refusal( null ) ) {\n\t\t\treturn false;",
		'replace' => "\t\tif ( false ) {\n\t\t\treturn false;",
		'run'     => $test( 'CopyPrivateTest', 'testNoOtherSiteIsClosed' ),
		'expect'  => '/testNoOtherSiteIsClosed/',
	),
	array(
		'id'      => 'copy-arrives/private-first',
		'clause'  => 'arrive(): private first, write access only once that stands',
		'file'    => $copy,
		'search'  => "AB_MCP_Preview_Protection::arrive( (int) \$prep['user_id'] ) && AB_MCP_Site_Mode::arrive( \$prep );",
		'replace' => "AB_MCP_Site_Mode::arrive( \$prep ) && AB_MCP_Preview_Protection::arrive( (int) \$prep['user_id'] );",
		'run'     => $test( 'CopyArrivesTest', 'testItIsTriedUntilTheEndOfThePreparation' ),
		'expect'  => '/testItIsTriedUntilTheEndOfThePreparation/',
	),
	array(
		'id'      => 'copy-arrives/by-hand',
		'clause'  => 'reported(): only a copy whose pair came from its report arrives, not a site connected by hand',
		'file'    => $copy,
		'search'  => " && self::paired( (string) hex2bin( \$prep['origin'] ), \$staged );",
		'replace' => ';',
		'run'     => $test( 'CopyArrivesTest', 'testASiteConnectedByHandStaysAsItIs' ),
		'expect'  => '/testASiteConnectedByHandStaysAsItIs/',
	),
	array(
		'id'      => 'copy-arrives/one-reading',
		'clause'  => 'reported(): the role from the record that did read, not read once more',
		'file'    => $copy,
		'search'  => "\t\t\t&& AB_MCP_Staging::ROLE_STAGING === self::role_in( \$staged )",
		'replace' => "\t\t\t&& AB_MCP_Staging::ROLE_STAGING === self::role()",
		'run'     => $test( 'CopyArrivesTest', 'testARefusedReadNeverEndsThePreparation' ),
		'expect'  => '/testARefusedReadNeverEndsThePreparation/',
	),
	array(
		'id'      => 'copy-arrives/cache-emptied-first',
		'clause'  => 'emptied(): the preparation stays until every page cache was emptied',
		'file'    => $copy,
		'search'  => "self::\$cache_left = ! defined( 'AB_MCP_OWN_COPY' ) && array() !== AB_MCP_Page_Cache::purge_site()['failed'];",
		'replace' => "self::\$cache_left = array() === AB_MCP_Page_Cache::purge_site();",
		'run'     => $test( 'CopyArrivesTest', 'testThePreparationGoesOnlyOnceThePageCacheIsEmptied' ),
		'expect'  => '/testThePreparationGoesOnlyOnceThePageCacheIsEmptied/',
	),
	array(
		'id'      => 'copy-arrives/http-and-https',
		'clause'  => 'same(): http:// against https:// of one address is one website',
		'file'    => $copy,
		'search'  => "return '' !== \$a && \$https( \$a ) === \$https( \$b );",
		'replace' => "return '' !== \$a && \$a === \$b;",
		'run'     => $test( 'CopyAddressTest', 'testOnlyHttpAgainstHttpsIsTheSameWebsite' ),
		'expect'  => '/testOnlyHttpAgainstHttpsIsTheSameWebsite/',
	),
	array(
		'id'      => 'copy-arrives/host-and-folder',
		'clause'  => 'own(): another host or folder than the row home names is unclear (a second website on the table of the live site)',
		'file'    => $copy,
		'search'  => "\t\tif ( ! self::same( \$form, \$here ) ) {",
		'replace' => "\t\tif ( '' === \$form ) {",
		'run'     => $test( 'CopyAddressTest', 'testOnlyHttpAgainstHttpsIsTheSameWebsite' ),
		'expect'  => '/another host.*another folder/s',
	),
	array(
		'id'      => 'copy-arrives/live-without-https',
		'clause'  => 'is_origin(): the live site stays the live site in a request without https',
		'file'    => $copy,
		'search'  => "self::same( \$form, hex2bin( \$row['origin'] ) );",
		'replace' => "hex2bin( \$row['origin'] ) === \$form;",
		'run'     => $test( 'CopyAddressTest', 'testTheLiveSiteIsTheLiveSiteInARequestWithoutHttps' ),
		'expect'  => '/testTheLiveSiteIsTheLiveSiteInARequestWithoutHttps/',
	),
);
