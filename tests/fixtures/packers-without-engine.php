<?php
/**
 * A process of its own for SyncPackersTest (T8.2-8, H1 of part 8.2a of the
 * move): the tools wp_site_export and wp_site_import_chunk with purpose=code
 * without the engine loaded (the action ab_mcp_sync_writers never fires
 * then). With the argument «with» a callback at the action of the entrance
 * (ab_mcp_sync_packers) registers CodePackerSpy, with «without» nothing does.
 * Prints one line of JSON: whether the engine was loaded before and after,
 * the code of each answer (ok where it is none), the operations the spy was
 * asked and how often the action fired.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

require dirname( __DIR__, 2 ) . '/vendor/autoload.php';
require dirname( __DIR__ ) . '/bootstrap.php';
require_once dirname( __DIR__ ) . '/site-info-stubs.php';
require_once dirname( __DIR__ ) . '/sync-stubs.php';
require_once dirname( __DIR__, 2 ) . '/includes/class-staging-gate.php';
require_once dirname( __DIR__, 2 ) . '/includes/tools/class-tools-staging.php';
require_once dirname( __DIR__, 2 ) . '/includes/sync/class-sync-manifest.php';
require_once dirname( __DIR__ ) . '/SyncTrustSites.php';
require_once dirname( __DIR__ ) . '/CodePackerSpy.php';

$out = array( 'engine_before' => class_exists( 'AB_MCP_Sync_Engine', false ) );

ab_test_reset();
$GLOBALS['ab_test_actions'] = array();
$GLOBALS['wpdb']            = new AbTestSyncWpdb();
$GLOBALS['ab_test_can']     = static fn(): bool => true;
add_filter( 'ab_mcp_outbound_addresses', static fn( $found, string $host ) => array( '93.184.216.34' ), 10, 2 );
if ( 'with' === ( $argv[1] ?? '' ) ) {
	add_action(
		'ab_mcp_sync_packers',
		static function () {
			AB_MCP_Sync_Packers::register( 'code', AlphaBridge\Tests\CodePackerSpy::class );
		}
	);
}

$sites = new class( 'sites' ) extends PHPUnit\Framework\TestCase {
	use AlphaBridge\Tests\SyncTrustSites;

	public function go( string $site ): void {
		$this->on( $site );
	}

	public function pair(): void {
		$this->paired();
		$this->anchored();
	}

	public function sign(): array {
		return $this->signed( array( 'purpose' => 'code' ) );
	}
};

$code = static fn( $answer ): string => is_wp_error( $answer ) ? $answer->get_error_code() : ( is_array( $answer ) ? 'ok' : gettype( $answer ) );

$sites->pair();
$signed = $sites->sign();
$sites->go( 'staging' );
$out['export'] = $code(
	AB_MCP_Tools_Staging::site_export(
		array(
			'purpose'     => 'code',
			'report_hash' => str_repeat( 'c', 64 ),
			'refs'        => array(
				array(
					'kind' => 'theme',
					'ref'  => 'shop',
				),
			),
		)
	)
);
$sites->go( 'live' );
$out['import'] = $code(
	AB_MCP_Tools_Staging::site_import_chunk(
		array(
			'package_id'  => str_repeat( 'ab', 16 ),
			'manifest'    => $signed,
			'purpose'     => 'code',
			'report_hash' => str_repeat( 'c', 64 ),
			'chunk'       => 0,
			'data'        => base64_encode( 'chunk' ),
		)
	)
);
$out['asked']        = array_column( AlphaBridge\Tests\CodePackerSpy::$calls, 0 );
$out['fired']        = count( array_filter( $GLOBALS['ab_test_actions'], static fn( array $one ): bool => 'ab_mcp_sync_packers' === $one[0] ) );
$out['engine_after'] = class_exists( 'AB_MCP_Sync_Engine', false );
echo json_encode( $out ), "\n";
