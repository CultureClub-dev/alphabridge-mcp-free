<?php
/**
 * The budgets of the protected store (AB_MCP_Store_Budget, Z8 decision 8),
 * as far as they are arithmetic: at most five open packages and 512 MiB
 * declared by them on the site, at most three open exports per account, a
 * package opened with its size, the limits read after the count; and the
 * limits of unpacking with their check.
 *
 * That the count holds under the lock with two requests at the same time,
 * and that a booking checks the free space and makes a test write, is
 * tests/integration/ProtectedStoreTest.php.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Store_Budget;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClassConstant;
use WP_Error;

require_once __DIR__ . '/sync-stubs.php';
require_once __DIR__ . '/../includes/class-protected-store.php';

final class StoreBudgetTest extends TestCase {

	/** The refusals of the three limits as package_refusal() words them: exports, packages, bytes. */
	private const EXPORTS  = 'The export quota check returned %1$d against this account’s current limit of %2$d: the number of this account’s open exports, or 0 for another package of an already counted series. A limit of 0 prevents even that package from being opened. An export counts until it is removed, normally a day after it was made, sooner in some cases; the packages of one series count as one export. Unless the limit is 0, try again later. If you have the package_id of an export this account made within the past day, try wp_site_export with that package_id. It can return the package without opening another export if the package is still stored, readable, unexpired and bound to this site’s current pairing. An administrator sets the number with the filter ab_mcp_store_max_exports; at 0, no export can be made.';
	private const PACKAGES = 'The package quota check returned %1$d against this site’s current limit of %2$d: the number of packages that count toward the limit, or 0 for another export package of an already counted series. A limit of 0 prevents even that package from being opened. A package counts until it is removed or, for a package this site takes over, until it has arrived whole; the exports of one series count as one package. Packages are removed over time: normally a day after this site opened them, sooner in some cases, later while a run that is not closed still uses them. An incomplete import counts while it is open under the binding being counted. If this account began one over this connection and its manifest is still valid, finish that import with wp_site_import_chunk. An import begun by another account or connection must be finished by that account over that connection. If the package limit is 0, ask an administrator to raise ab_mcp_store_max_packages before retrying. If the limit is above 0, wait for room or ask an administrator to review the limit. An administrator sets the number with the filter ab_mcp_store_max_packages; at 0, this site opens no package.';
	private const BYTES    = 'This package needs %1$d bytes, and the packages this site keeps take %3$d bytes already, each counted with the size declared when it was opened, or with the size it holds once it is closed; together that passes the limit of %2$d bytes. Packages are removed over time: normally a day after this site opened them, sooner in some cases, later while a run that is not closed still uses them; if this package alone fits the limit, try again later. For objects and media, make a new export with fewer refs on the site that makes the package, if there is more than one. For code, that export can also request fewer paths within the same plugin or theme. A package of the inventory or of the environment cannot be made smaller. The new package and the packages already stored must fit the byte limit together. An administrator sets the limit with the filter ab_mcp_store_max_bytes; at 0, this site takes no package.';

	protected function setUp(): void {
		ab_test_reset();
	}

	protected function tearDown(): void {
		foreach ( array( AB_MCP_Store_Budget::FILTER_PACKAGES, AB_MCP_Store_Budget::FILTER_BYTES, AB_MCP_Store_Budget::FILTER_EXPORTS ) as $hook ) {
			unset( $GLOBALS['ab_test_filters'][ $hook ] );
		}
	}

	/** @return array[] Open packages: area, user, declared bytes; the other fields of their entries as open() writes them. */
	private static function packages( array ...$list ): array {
		return array_map(
			static fn( array $p ): array => array(
				'area'     => $p[0],
				'user_id'  => $p[1],
				'declared' => $p[2],
				'used'     => $p[2],
				'label'    => '',
				'closed'   => false,
				'binding'  => '',
			),
			$list
		);
	}

	public function testTheLimitsAreThoseOfThePlan(): void {
		self::assertSame( 5, AB_MCP_Store_Budget::MAX_PACKAGES );
		self::assertSame( 512 * 1024 * 1024, AB_MCP_Store_Budget::MAX_BYTES );
		self::assertSame( 3, AB_MCP_Store_Budget::MAX_EXPORTS );
		self::assertSame( 1024 * 1024, AB_MCP_Store_Budget::TEST_WRITE );
		self::assertSame(
			array(
				'object_bytes'  => 8 * 1024 * 1024,
				'depth'         => 64,
				'objects'       => 5000,
				'package_bytes' => 256 * 1024 * 1024,
			),
			AB_MCP_Store_Budget::UNPACK
		);
	}

	public function testAPackageNamesItsSize(): void {
		$res = AB_MCP_Store_Budget::package_refusal( array(), 'in', 1, 0 );
		self::assertSame( 'ab_mcp_store_declare', $res->get_error_code() );
		self::assertNull( AB_MCP_Store_Budget::package_refusal( array(), 'in', 1, 1 ) );
	}

	public function testThreeOpenExportsPerAccount(): void {
		$two   = self::packages( array( 'out', 1, 10 ), array( 'out', 1, 10 ), array( 'out', 2, 10 ), array( 'in', 1, 10 ) );
		$three = self::packages( array( 'out', 1, 10 ), array( 'out', 1, 10 ), array( 'out', 1, 10 ) );
		self::assertNull( AB_MCP_Store_Budget::package_refusal( $two, 'out', 1, 10 ), 'Two of this account; the other account\'s and an import do not count.' );
		$res = AB_MCP_Store_Budget::package_refusal( $three, 'out', 1, 10 );
		self::assertSame( 'ab_mcp_store_quota', $res->get_error_code() );
		self::assertSame( 3, $res->get_error_data()['limit'] );
		self::assertNull( AB_MCP_Store_Budget::package_refusal( $three, 'out', 2, 10 ), 'Another account has its own three.' );
		self::assertNull( AB_MCP_Store_Budget::package_refusal( $three, 'in', 1, 10 ), 'An import is no export.' );
		add_filter( AB_MCP_Store_Budget::FILTER_EXPORTS, static fn(): int => 4 );
		self::assertNull( AB_MCP_Store_Budget::package_refusal( $three, 'out', 1, 10 ), 'The filter raises it.' );
	}

	public function testFiveOpenPackagesOnTheSite(): void {
		$four = self::packages( array( 'out', 1, 10 ), array( 'out', 2, 10 ), array( 'in', 3, 10 ), array( 'in', 4, 10 ) );
		self::assertNull( AB_MCP_Store_Budget::package_refusal( $four, 'in', 5, 10 ) );
		$five = array_merge( $four, self::packages( array( 'in', 5, 10 ) ) );
		$res  = AB_MCP_Store_Budget::package_refusal( $five, 'in', 6, 10 );
		self::assertSame( 'ab_mcp_store_quota', $res->get_error_code() );
		self::assertSame( 5, $res->get_error_data()['limit'] );
		self::assertSame( 'ab_mcp_store_quota', AB_MCP_Store_Budget::package_refusal( $five, 'out', 6, 10 )->get_error_code(), 'Exports and imports together.' );
		add_filter( AB_MCP_Store_Budget::FILTER_PACKAGES, static fn(): int => 6 );
		self::assertNull( AB_MCP_Store_Budget::package_refusal( $five, 'in', 6, 10 ) );
	}

	public function testAnOpenPackageOfAnotherBindingCountsAsOpenNoMore(): void {
		$old   = str_repeat( 'a', 64 );
		$now   = str_repeat( 'b', 64 );
		$bound = static fn( string $binding, int $n ): array => array_map( static fn( array $p ): array => array_replace( $p, array( 'binding' => $binding ) ), self::packages( ...array_fill( 0, $n, array( 'in', 1, 10 ) ) ) );
		// Five imports of a pair of before: none of them counts for one of now.
		self::assertNull( AB_MCP_Store_Budget::package_refusal( $bound( $old, 5 ), 'in', 1, 10, '', $now ) );
		// Of the same binding they count, the limit stays.
		self::assertSame( 'ab_mcp_store_quota', AB_MCP_Store_Budget::package_refusal( array_merge( $bound( $old, 5 ), $bound( $now, 5 ) ), 'in', 1, 10, '', $now )->get_error_code() );
		self::assertNull( AB_MCP_Store_Budget::package_refusal( array_merge( $bound( $old, 5 ), $bound( $now, 4 ) ), 'in', 1, 10, '', $now ) );
		// A package without a binding counts (an export, or one of before this version).
		self::assertSame( 'ab_mcp_store_quota', AB_MCP_Store_Budget::package_refusal( array_merge( $bound( $old, 1 ), self::packages( ...array_fill( 0, 5, array( 'out', 2, 10 ) ) ) ), 'in', 1, 10, '', $now )->get_error_code() );
		// One opened without a binding counts every package.
		self::assertSame( 'ab_mcp_store_quota', AB_MCP_Store_Budget::package_refusal( $bound( $old, 5 ), 'in', 1, 10 )->get_error_code() );
		// Their bytes count until the store removes them.
		add_filter( AB_MCP_Store_Budget::FILTER_BYTES, static fn(): int => 55 );
		self::assertSame( 'ab_mcp_store_quota', AB_MCP_Store_Budget::package_refusal( $bound( $old, 5 ), 'in', 1, 10, '', $now )->get_error_code() );
	}

	/** Packages of a series, or closed: area, account, bytes, label, closed. */
	private static function marked( array ...$list ): array {
		return array_map(
			static fn( array $p ): array => array(
				'area'     => $p[0],
				'user_id'  => $p[1],
				'declared' => $p[2],
				'used'     => $p[2],
				'label'    => $p[3],
				'closed'   => $p[4] ?? false,
				'binding'  => '',
			),
			$list
		);
	}

	public function testThePackagesOfASeriesCountAsOneExportAndOnePackage(): void {
		$a = 'series:' . str_repeat( 'a', 32 );
		$b = 'series:' . str_repeat( 'b', 32 );
		self::assertSame( '/^series:[0-9a-f]{32}\z/', AB_MCP_Store_Budget::SERIES );
		$open = self::marked( array( 'out', 1, 10, $a ), array( 'out', 1, 10, $a ), array( 'out', 1, 10, $a ), array( 'out', 1, 10, $b ), array( 'out', 1, 10, '' ) );
		self::assertNull( AB_MCP_Store_Budget::package_refusal( $open, 'out', 1, 10, $a ), 'The fourth package of series a joins it: still three exports.' );
		self::assertNull( AB_MCP_Store_Budget::package_refusal( $open, 'out', 1, 10, $b ) );
		$res = AB_MCP_Store_Budget::package_refusal( $open, 'out', 1, 10, '' );
		self::assertSame( 3, $res->get_error_data()['open'], 'Three exports: series a, series b, one alone.' );
		self::assertSame( 'ab_mcp_store_quota', AB_MCP_Store_Budget::package_refusal( $open, 'out', 1, 10, 'series:' . str_repeat( 'c', 32 ) )->get_error_code(), 'A new series is a new export.' );
		self::assertSame( 'ab_mcp_store_quota', AB_MCP_Store_Budget::package_refusal( $open, 'out', 1, 10, 'series:xyz' )->get_error_code(), 'A label that is no series counts alone.' );
		$spelled = self::marked( array( 'out', 1, 10, 'series:XYZ' ), array( 'out', 1, 10, 'series:XYZ' ), array( 'out', 1, 10, 'series:XYZ' ) );
		self::assertSame( 3, AB_MCP_Store_Budget::package_refusal( $spelled, 'out', 1, 10, '' )->get_error_data()['open'], 'Packages with a label that is no series count each.' );
		$site = self::marked( array( 'out', 1, 10, $a ), array( 'out', 1, 10, $a ), array( 'out', 1, 10, $a ), array( 'out', 1, 10, $a ), array( 'out', 1, 10, $a ), array( 'in', 2, 10, '' ) );
		self::assertNull( AB_MCP_Store_Budget::package_refusal( $site, 'in', 2, 10, '' ), 'Two open packages on the site: series a and one import.' );
		$full = self::marked( array( 'out', 1, 10, $a ), array( 'in', 2, 10, '' ), array( 'in', 2, 10, '' ), array( 'in', 2, 10, '' ), array( 'in', 2, 10, '' ) );
		self::assertNull( AB_MCP_Store_Budget::package_refusal( $full, 'out', 1, 10, $a ), 'Five open packages, and the next of series a joins one of them.' );
		self::assertSame( 'ab_mcp_store_quota', AB_MCP_Store_Budget::package_refusal( $full, 'out', 1, 10, $b )->get_error_code(), 'A new series would be the sixth.' );
	}

	public function testAClosedPackageCountsAsOpenNoMoreButItsBytesDo(): void {
		$five = self::marked( array( 'in', 1, 10, '', true ), array( 'in', 1, 10, '', true ), array( 'in', 1, 10, '', true ), array( 'in', 1, 10, '', true ), array( 'in', 1, 10, '', true ) );
		self::assertNull( AB_MCP_Store_Budget::package_refusal( $five, 'in', 1, 10 ), 'Five imports done: none open.' );
		$five[0]['closed'] = false;
		self::assertNull( AB_MCP_Store_Budget::package_refusal( $five, 'in', 1, 10 ) );
		$open = self::marked( array( 'out', 1, 10, '', true ), array( 'out', 1, 10, '' ), array( 'out', 1, 10, '' ), array( 'out', 1, 10, '' ) );
		self::assertSame( 3, AB_MCP_Store_Budget::package_refusal( $open, 'out', 1, 10 )->get_error_data()['open'], 'A closed export does not count.' );
		$a      = 'series:' . str_repeat( 'a', 32 );
		$joined = self::marked( array( 'out', 1, 10, $a, true ), array( 'out', 1, 10, '' ), array( 'out', 1, 10, '' ), array( 'out', 1, 10, '' ) );
		self::assertSame( 'ab_mcp_store_quota', AB_MCP_Store_Budget::package_refusal( $joined, 'out', 1, 10, $a )->get_error_code(), 'A series whose packages are all closed is open no more: a new package of it counts.' );
		$full = self::marked( array( 'in', 1, AB_MCP_Store_Budget::MAX_BYTES, '', true ) );
		self::assertSame( 'ab_mcp_store_quota', AB_MCP_Store_Budget::package_refusal( $full, 'in', 1, 1 )->get_error_code(), 'Its bytes count until it is removed.' );
	}

	/**
	 * Prüft: a closed package counts with the bytes it holds, one that is
	 * open with those it declared; so hundreds of small packages of a day,
	 * also those of a version before, leave room for the next.
	 */
	public function testAClosedPackageCountsTheBytesItHoldsAnOpenOneThoseItDeclared(): void {
		$small = array_map( static fn( array $e ): array => array( 'used' => 26000 ) + $e, self::marked( ...array_fill( 0, 125, array( 'in', 1, 4260332, '', true ) ) ) );
		self::assertNull( AB_MCP_Store_Budget::package_refusal( $small, 'in', 1, 4260332 ) );
		$last              = count( $small ) - 1;
		$small[ $last ]    = array(
			'declared' => AB_MCP_Store_Budget::MAX_BYTES - 124 * 26000 - 10,
			'closed'   => false,
		) + $small[ $last ];
		self::assertNull( AB_MCP_Store_Budget::package_refusal( $small, 'in', 1, 10 ), 'Exactly at the limit.' );
		$res = AB_MCP_Store_Budget::package_refusal( $small, 'in', 1, 11 );
		self::assertSame( 'bytes', $res->get_error_data()['quota'] );
		self::assertSame( AB_MCP_Store_Budget::MAX_BYTES - 10, $res->get_error_data()['open'] );
	}

	public function testFiveHundredTwelveMebibytesDeclaredOnTheSite(): void {
		$max  = AB_MCP_Store_Budget::MAX_BYTES;
		$open = self::packages( array( 'out', 1, 200 * 1048576 ), array( 'in', 2, 300 * 1048576 ) );
		self::assertNull( AB_MCP_Store_Budget::package_refusal( $open, 'in', 3, $max - 500 * 1048576 ), 'Exactly at the limit.' );
		$res = AB_MCP_Store_Budget::package_refusal( $open, 'in', 3, $max - 500 * 1048576 + 1 );
		self::assertSame( 'ab_mcp_store_quota', $res->get_error_code() );
		self::assertSame( $max, $res->get_error_data()['limit'] );
		self::assertSame( 'ab_mcp_store_quota', AB_MCP_Store_Budget::package_refusal( array(), 'in', 3, $max + 1 )->get_error_code(), 'One package alone.' );
		add_filter( AB_MCP_Store_Budget::FILTER_BYTES, static fn(): int => 2 * 1073741824 );
		self::assertNull( AB_MCP_Store_Budget::package_refusal( $open, 'in', 3, $max ) );
	}

	public function testTheLimitsAreReadAfterTheCount(): void {
		// Under the lock the count comes first, then the limits (so a slow
		// filter widens the window a lock must close: the integration case).
		$seen = array();
		foreach ( array( AB_MCP_Store_Budget::FILTER_EXPORTS, AB_MCP_Store_Budget::FILTER_PACKAGES, AB_MCP_Store_Budget::FILTER_BYTES ) as $hook ) {
			add_filter(
				$hook,
				static function ( $value ) use ( $hook, &$seen ) {
					$seen[] = $hook;
					return $value;
				}
			);
		}
		AB_MCP_Store_Budget::package_refusal( array(), 'out', 1, 10 );
		self::assertSame( array( AB_MCP_Store_Budget::FILTER_EXPORTS, AB_MCP_Store_Budget::FILTER_PACKAGES, AB_MCP_Store_Budget::FILTER_BYTES ), $seen );
		$seen = array();
		AB_MCP_Store_Budget::package_refusal( array(), 'in', 1, 10 );
		self::assertSame( array( AB_MCP_Store_Budget::FILTER_PACKAGES, AB_MCP_Store_Budget::FILTER_BYTES ), $seen, 'The exports only for an export.' );
	}

	public function testEachUnpackLimitHoldsAtItsValueAndRefusesPastIt(): void {
		self::assertNull( AB_MCP_Store_Budget::unpack_refusal( array() ) );
		self::assertNull( AB_MCP_Store_Budget::unpack_refusal( AB_MCP_Store_Budget::UNPACK ), 'Every limit exactly reached.' );
		foreach ( AB_MCP_Store_Budget::UNPACK as $key => $max ) {
			$res = AB_MCP_Store_Budget::unpack_refusal( array( $key => $max + 1 ) );
			self::assertSame( 'ab_mcp_store_unpack_limit', $res->get_error_code(), $key );
			self::assertSame( $key, $res->get_error_data()['limit'] );
			self::assertStringContainsString( AB_MCP_Store_Budget::UNPACK_WHAT[ $key ], $res->get_error_message() );
		}
	}

	public function testEveryRefusalNamesTheWay(): void {
		$way = ( new ReflectionClassConstant( AnswerWayTest::class, 'WAY' ) )->getValue();
		$all = array(
			AB_MCP_Store_Budget::package_refusal( array(), 'out', 1, 0 ),
			AB_MCP_Store_Budget::package_refusal( self::packages( array( 'out', 1, 1 ), array( 'out', 1, 1 ), array( 'out', 1, 1 ) ), 'out', 1, 1 ),
			AB_MCP_Store_Budget::package_refusal( self::packages( array( 'in', 1, 1 ), array( 'in', 1, 1 ), array( 'in', 1, 1 ), array( 'in', 1, 1 ), array( 'in', 1, 1 ) ), 'in', 1, 1 ),
			AB_MCP_Store_Budget::package_refusal( array(), 'in', 1, AB_MCP_Store_Budget::MAX_BYTES + 1 ),
			AB_MCP_Store_Budget::unpack_refusal( array( 'depth' => 65 ) ),
		);
		foreach ( $all as $res ) {
			self::assertInstanceOf( WP_Error::class, $res );
			self::assertMatchesRegularExpression( $way, $res->get_error_message() );
		}
	}

	/**
	 * Prüft: each refusal of package_refusal() in each case of the count it
	 * carries (plan 5.4, cases 1 to 7): a closed package counts as open no
	 * more and its bytes count; one of another binding likewise; the
	 * packages of a series count once, and the next of a counted series
	 * joins it; an export counts for its own account, the packages and the
	 * bytes of exports and imports together; the limits as their filters
	 * give them, 0 included; one package alone past the limit of bytes, and
	 * a smaller one that fits only with the packages kept. The text names
	 * the numbers the check compared with the limit, the limit and a way
	 * that holds in that case.
	 * Sonst: a person would read that a package counts until a day after it
	 * was made, or that a smaller package helps where the packages kept
	 * leave it no room, and would wait or split for nothing.
	 */
	#[DataProvider( 'counts' )]
	public function testEachRefusalOfTheBudgetsSaysTheCountAndAWayInEachCaseItCarries( array $packages, string $area, int $declared, string $label, string $binding, array $limits, ?string $said ): void {
		foreach ( $limits as $hook => $limit ) {
			add_filter( $hook, static fn(): int => $limit );
		}
		$res = AB_MCP_Store_Budget::package_refusal( $packages, $area, 1, $declared, $label, $binding );
		if ( null === $said ) {
			self::assertNull( $res, $res instanceof WP_Error ? $res->get_error_message() : '' );
			return;
		}
		self::assertInstanceOf( WP_Error::class, $res );
		self::assertSame( 'ab_mcp_store_quota', $res->get_error_code() );
		self::assertSame( $said, $res->get_error_message() );
	}

	/**
	 * The cases: the packages there (area, account, bytes, label, closed,
	 * binding), the area of the new one, its bytes, label and binding, the
	 * limits by their filters, and the refusal (null: it is opened). The
	 * calling account is 1.
	 *
	 * @return array[]
	 */
	public static function counts(): array {
		$p     = static fn( string $area, int $user, int $bytes, string $label = '', bool $closed = false, string $binding = '' ): array => array(
			'area'     => $area,
			'user_id'  => $user,
			'declared' => $bytes,
			'used'     => $bytes,
			'label'    => $label,
			'closed'   => $closed,
			'binding'  => $binding,
		);
		$n     = static fn( int $count, string $area, int $user, int $bytes = 10, string $binding = '' ): array => array_fill( 0, $count, $p( $area, $user, $bytes, '', false, $binding ) );
		$a     = 'series:' . str_repeat( 'a', 32 );
		$three = array( $p( 'out', 1, 10, $a ), $p( 'out', 1, 10, $a ), $p( 'out', 1, 10, $a ), $p( 'out', 1, 10, 'series:' . str_repeat( 'b', 32 ) ), $p( 'out', 1, 10 ) );
		$old   = str_repeat( 'a', 64 );
		$now   = str_repeat( 'b', 64 );
		$max   = AB_MCP_Store_Budget::MAX_BYTES;
		$exp   = AB_MCP_Store_Budget::FILTER_EXPORTS;
		$pkg   = AB_MCP_Store_Budget::FILTER_PACKAGES;
		$byt   = AB_MCP_Store_Budget::FILTER_BYTES;
		$kept  = array( $p( 'in', 2, 60, '', true ), $p( 'out', 2, 30 ) );
		return array(
			'1: a closed export counts no more'               => array( array_merge( array( $p( 'out', 1, 10, '', true ) ), $n( 3, 'out', 1 ) ), 'out', 10, '', '', array(), sprintf( self::EXPORTS, 3, 3 ) ),
			'1: a closed import counts no more'               => array( array_merge( array( $p( 'in', 2, 10, '', true ) ), $n( 5, 'in', 2 ) ), 'in', 10, '', '', array(), sprintf( self::PACKAGES, 5, 5 ) ),
			'1: the bytes of a closed package count'          => array( $kept, 'in', 20, '', '', array( $byt => 100 ), sprintf( self::BYTES, 20, 100, 90 ) ),
			'2: one of another binding counts no more'        => array( array_merge( $n( 2, 'in', 2, 10, $old ), $n( 5, 'in', 2, 10, $now ) ), 'in', 10, '', $now, array(), sprintf( self::PACKAGES, 5, 5 ) ),
			'2: the bytes of another binding count'           => array( $n( 5, 'in', 2, 10, $old ), 'in', 10, '', $now, array( $byt => 55 ), sprintf( self::BYTES, 10, 55, 50 ) ),
			'3: a series is one export'                       => array( $three, 'out', 10, '', '', array(), sprintf( self::EXPORTS, 3, 3 ) ),
			'3: a series is one package'                      => array( array_merge( array_slice( $three, 0, 3 ), $n( 4, 'in', 2 ) ), 'in', 10, '', '', array(), sprintf( self::PACKAGES, 5, 5 ) ),
			'3: the next of a counted series joins it'        => array( $three, 'out', 10, $a, '', array(), null ),
			'4: the exports of this account only'             => array( array_merge( $n( 3, 'out', 1 ), $n( 1, 'out', 2 ), $n( 1, 'in', 1 ) ), 'out', 10, '', '', array(), sprintf( self::EXPORTS, 3, 3 ) ),
			'4: the packages of exports and imports together' => array( array_merge( $n( 3, 'out', 2 ), $n( 2, 'in', 3 ) ), 'out', 10, '', '', array(), sprintf( self::PACKAGES, 5, 5 ) ),
			'4: the bytes of exports and imports together'    => array( array( $p( 'out', 2, 40 ), $p( 'in', 3, 40 ) ), 'out', 30, '', '', array( $byt => 100 ), sprintf( self::BYTES, 30, 100, 80 ) ),
			'5: the exports as their filter gives them'       => array( $n( 2, 'out', 1 ), 'out', 10, '', '', array( $exp => 2 ), sprintf( self::EXPORTS, 2, 2 ) ),
			'5: the packages as their filter gives them'      => array( $n( 7, 'in', 2 ), 'in', 10, '', '', array( $pkg => 7 ), sprintf( self::PACKAGES, 7, 7 ) ),
			'5: the bytes without a filter'                   => array( $n( 1, 'in', 2, $max - 5 ), 'in', 10, '', '', array(), sprintf( self::BYTES, 10, $max, $max - 5 ) ),
			'6: no export at 0 exports'                       => array( array(), 'out', 10, '', '', array( $exp => 0 ), sprintf( self::EXPORTS, 0, 0 ) ),
			'6: an export with the number an administrator sets' => array( array(), 'out', 10, '', '', array( $exp => 1 ), null ),
			'6: no import at 0 packages'                      => array( array(), 'in', 10, '', '', array( $pkg => 0 ), sprintf( self::PACKAGES, 0, 0 ) ),
			'6: no export at 0 packages'                      => array( array(), 'out', 10, '', '', array( $pkg => 0 ), sprintf( self::PACKAGES, 0, 0 ) ),
			'6: an import with the number an administrator sets' => array( array(), 'in', 10, '', '', array( $pkg => 1 ), null ),
			'6: not one byte at 0 bytes'                      => array( array(), 'in', 1, '', '', array( $byt => 0 ), sprintf( self::BYTES, 1, 0, 0 ) ),
			'6: a byte with the limit an administrator sets'  => array( array(), 'in', 1, '', '', array( $byt => 1 ), null ),
			'7: one package alone past the limit'             => array( array(), 'in', 101, '', '', array( $byt => 100 ), sprintf( self::BYTES, 101, 100, 0 ) ),
			'7: a smaller one alone fits'                     => array( array(), 'in', 100, '', '', array( $byt => 100 ), null ),
			'7: a smaller one that fits with those kept'      => array( $kept, 'in', 10, '', '', array( $byt => 100 ), null ),
			'7: a smaller one that does not fit beside them'  => array( $kept, 'in', 11, '', '', array( $byt => 100 ), sprintf( self::BYTES, 11, 100, 90 ) ),
		);
	}
}
