<?php
/**
 * The integration suite runs in CI jobs by the testsuites of
 * tests/integration/phpunit.xml.dist (gratis/ci-grenzen), click in several. A class in no list
 * would run in no job, a class in two of them twice; so: every test class under
 * tests/integration is in exactly one of the lists of SUITES, no list
 * names a file that is gone or takes a whole directory, and the matrix of the
 * job integration in .github/workflows/ci.yml names exactly these suites,
 * each job running its own, those of click each what its filter takes: every
 * test of click is taken by exactly one of the filters in that file. Each
 * suite runs on the newest of the releases of WordPress in that matrix,
 * click on every one.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use PHPUnit\Framework\TestCase;

final class CiIntegrationSuitesTest extends TestCase {

	private const SUITES = array( 'code', 'click', 'content', 'remove' );

	private const RUN = 'vendor/bin/phpunit -c tests/integration/phpunit.xml.dist';

	private static function root(): string {
		return dirname( __DIR__ );
	}

	/**
	 * The children of each testsuite, by name: `file x` or `<tag>`.
	 *
	 * @return array<string,string[]>
	 */
	private static function suites(): array {
		$doc = new \DOMDocument();
		self::assertTrue( $doc->load( self::root() . '/tests/integration/phpunit.xml.dist' ) );
		$suites = array();
		foreach ( $doc->getElementsByTagName( 'testsuite' ) as $suite ) {
			$name = $suite->getAttribute( 'name' );
			self::assertArrayNotHasKey( $name, $suites, "The testsuite $name is there twice." );
			$suites[ $name ] = array();
			foreach ( $suite->childNodes as $node ) {
				if ( $node instanceof \DOMElement ) {
					$suites[ $name ][] = 'file' === $node->tagName ? 'file ' . trim( $node->textContent ) : '<' . $node->tagName . '>';
				}
			}
		}
		return $suites;
	}

	/**
	 * Every *Test.php under tests/integration, relative to it.
	 *
	 * @return string[]
	 */
	private static function classes(): array {
		$dir   = self::root() . '/tests/integration/';
		$files = array();
		foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			if ( str_ends_with( $file->getFilename(), 'Test.php' ) ) {
				$files[] = substr( $file->getPathname(), strlen( $dir ) );
			}
		}
		sort( $files );
		return $files;
	}

	public function testThereAreExactlyTheseSuites(): void {
		self::assertSame( self::SUITES, array_keys( self::suites() ) );
	}

	public function testEachListNamesFilesOnlyNoDirectory(): void {
		foreach ( self::suites() as $name => $children ) {
			self::assertNotEmpty( $children, "The testsuite $name is empty." );
			foreach ( $children as $child ) {
				self::assertStringStartsWith( 'file ', $child, "The testsuite $name has $child; only <file> entries, one per class." );
			}
		}
	}

	public function testEveryClassOfTheIntegrationSuiteIsInExactlyOneList(): void {
		$listed = array_merge( ...array_values( self::suites() ) );
		self::assertContains( 'ProtectedStoreTest.php', self::classes(), 'The search finds the classes of tests/integration.' );
		foreach ( self::classes() as $class ) {
			$times = count( array_keys( $listed, 'file ' . $class, true ) );
			self::assertSame( 1, $times, "$class is in $times of the lists of tests/integration/phpunit.xml.dist; it belongs in exactly one." );
		}
	}

	public function testNoListNamesAFileThatIsGone(): void {
		foreach ( self::suites() as $name => $children ) {
			foreach ( $children as $child ) {
				self::assertContains( substr( $child, 5 ), self::classes(), "The testsuite $name names $child, no test class under tests/integration." );
			}
		}
	}

	/** The job integration of ci.yml. */
	private static function job(): string {
		$yml = (string) file_get_contents( self::root() . '/.github/workflows/ci.yml' );
		self::assertSame( 1, preg_match( '#^  integration:\n(.*?)(?=^  [a-z-]+:$)#ms', $yml, $job ), 'No job integration in ci.yml.' );
		return $job[1];
	}

	/**
	 * The entries of its matrix suite, without their quotes.
	 *
	 * @return string[]
	 */
	private static function matrix(): array {
		self::assertSame( 1, preg_match_all( '#^      matrix:\n        suite: \[(.*)\]$#m', self::job(), $matrix ), 'The job integration has no matrix suite.' );
		return array_map( static fn( string $one ): string => trim( $one, " '" ), explode( ',', $matrix[1][0] ) );
	}

	public function testTheJobIntegrationRunsEachSuiteInAJobOfItsOwn(): void {
		self::assertSame( array( 'code', 'content', 'remove' ), array_values( preg_grep( '/^click /', self::matrix(), PREG_GREP_INVERT ) ) );
		self::assertSame( 4, substr_count( self::job(), self::RUN ), 'The suite and the cases bound to one release, each with the check that every test ran.' );
		self::assertSame( 2, substr_count( self::job(), self::RUN . ' --testsuite ${{ matrix.suite }}' ), 'Each job runs and checks its own suite, not every class.' );
	}

	/** A case that skips itself on every release but 7.1.3 runs in no job of code, content or remove: the step for these cases names it, and with them the class that reads HTML as the release does; the check that every one ran asks for the same. */
	public function testACaseBoundToTheOlderReleaseRunsThere(): void {
		$bound = array();
		foreach ( self::classes() as $class ) {
			preg_match_all( "/function (test\\w+)\\([^)]*\\): void \\{\\s+if \\( '7\\.1\\.3' !== get_bloginfo\\( 'version' \\) \\) \\{\\s+self::markTestSkipped/", (string) file_get_contents( self::root() . '/tests/integration/' . $class ), $names );
			$bound = array_merge( $bound, $names[1] );
		}
		self::assertSame( 1, preg_match( "#        if: matrix\\.wordpress == '7\\.1\\.3' && matrix\\.suite == '([^']+)'\\n        run: \\|\\n          set -e\\n          " . preg_quote( self::RUN, '#' ) . " [a-z -]+ --filter ('/::\\(([\\w|]+)\\)\\$\\|SyncCoreReadsTest::/') #", self::job(), $step ) );
		self::assertContains( $step[1], self::matrix(), 'The step runs in a job there is.' );
		self::assertSame( $bound, explode( '|', $step[3] ) );
		self::assertSame( 2, substr_count( self::job(), ' --filter ' . $step[2] ), 'The run and its check take the same.' );
	}

	/** Each release is pinned by commit, tree and digest, and only code, content and remove leave one out. */
	public function testTheJobIntegrationRunsClickOnEveryReleaseAndTheOthersOnTheNewest(): void {
		self::assertSame( 1, preg_match( "#^        wordpress: \\['([0-9.]+)', '([0-9.]+)'\\]\n        exclude:\n((?:          - .*\n)+)#m", self::job(), $on ), 'Two releases in the matrix.' );
		self::assertTrue( version_compare( $on[1], $on[2], '<' ), 'The newest last.' );
		self::assertSame( "          - { suite: code, wordpress: '$on[1]' }\n          - { suite: content, wordpress: '$on[1]' }\n          - { suite: remove, wordpress: '$on[1]' }\n", $on[3] );
		preg_match_all( "#^          - wordpress: '([0-9.]+)'\n            ref: [0-9a-f]{40}\n            tree: [0-9a-f]{40}\n            sum: [0-9a-f]{64}$#m", self::job(), $pinned );
		self::assertSame( array( $on[1], $on[2] ), $pinned[1] );
		self::assertStringContainsString( "\n      AB_IT_WP_VERSION: \${{ matrix.wordpress }}\n", self::job(), 'setup.php refuses another core.' );
	}

	public function testEveryTestOfClickRunsInExactlyOneOfItsJobs(): void {
		$filters = array();
		foreach ( preg_grep( '/^click /', self::matrix() ) as $job ) {
			self::assertSame( 1, preg_match( '~^click --filter (/\S+/)\z~', $job, $filter ), "$job is no job of click with a filter." );
			$filters[] = $filter[1];
		}
		$seen = 0;
		foreach ( self::suites()['click'] as $child ) {
			$class = substr( $child, 5, -4 );
			preg_match_all( '/^\s*public function (test\w+)/m', (string) file_get_contents( self::root() . "/tests/integration/$class.php" ), $names );
			self::assertNotEmpty( $names[1], "$class has no test." );
			foreach ( $names[1] as $name ) {
				$by = array_filter( $filters, static fn( string $filter ): bool => 1 === preg_match( $filter, "$class::$name" ) );
				self::assertCount( 1, $by, "$class::$name runs in " . count( $by ) . ' of the jobs of click in ci.yml; it belongs in exactly one.' );
				++$seen;
			}
		}
		self::assertGreaterThan( 200, $seen, 'The search finds the tests.' );
	}
}
