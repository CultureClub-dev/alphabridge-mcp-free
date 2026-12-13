<?php
/**
 * The forms of the run of the code for the files of the site (Z8b branch 7,
 * T7-F1-1): a step of a plan of the code, the journal of a stage and the
 * journal of a rename name, besides a plugin and a theme, a must-use file
 * or folder by its name, a language file and a file of the uploads by
 * their path below their folder (a name with a folder above it). A ref
 * with a part «..» or «.», an empty part, a backslash, a control
 * character, an absolute path, a path for a kind named by one name, and a
 * kind no form names read as unknown (null), so no step names a place
 * outside the folder of its kind.
 *
 * Sonst: a step with «../» in its name would write outside its folder.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Store_Inputs;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/sync-stubs.php';
require_once __DIR__ . '/../includes/class-shape.php';
require_once __DIR__ . '/../includes/class-store-inputs.php';
require_once __DIR__ . '/../includes/sync/class-sync-canon.php';

final class SyncFileFormsTest extends TestCase {

	private const HASH = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

	/** A package (a group of the store) by its id. */
	private const GID = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

	/** The folder of each kind on the site, for the target of a rename. */
	private const BASE = array(
		'plugin'    => '/w/wp-content/plugins',
		'theme'     => '/w/wp-content/themes',
		'mu_plugin' => '/w/wp-content/mu-plugins',
		'language'  => '/w/wp-content/languages',
		'upload'    => '/w/wp-content/uploads',
	);

	/** The last part of a ref, as the store names its tree (one name, UNIT_NAME). */
	private static function leaf( string $ref ): string {
		$parts = explode( '/', $ref );
		$leaf  = (string) end( $parts );
		return 1 === preg_match( '#^[^/\\\\\x00-\x1F\x7F]+\z#', $leaf ) ? $leaf : 'x';
	}

	/** The code of a plan with one step that takes a unit over (plan.code). */
	private static function plan( string $kind, string $ref ): array {
		return array(
			'env'      => array( self::GID ),
			'packages' => array( self::GID ),
			'units'    => array(
				array(
					'seq'          => 3,
					'op'           => 'swap',
					'stage_seq'    => 2,
					'n'            => 4,
					'kind'         => $kind,
					'ref'          => $ref,
					'unit_op'      => 'update',
					'pair_id'      => 7,
					'pair_hash'    => self::HASH,
					'staging_hash' => self::HASH,
					'version'      => array(
						'staging' => null,
						'live'    => null,
					),
					'runs'         => false,
					'accept'       => false,
				),
			),
		);
	}

	/** The journal of a stage (step.stage): the unit, and its tree in the store by its last name. */
	private static function stage( string $kind, string $ref ): array {
		return array(
			'unit'  => array(
				'kind' => $kind,
				'ref'  => $ref,
				'op'   => 'stage',
			),
			'stage' => array(
				'gid'    => self::GID,
				'name'   => self::leaf( $ref ),
				'hash'   => self::HASH,
				'source' => 'packages',
				'files'  => 1,
				'bytes'  => 120,
			),
		);
	}

	/** The journal of a rename of a file made new (step.swap). */
	private static function swap( string $kind, string $ref ): array {
		return array(
			'unit'   => array(
				'kind' => $kind,
				'ref'  => $ref,
				'op'   => 'swap',
			),
			'since'  => 1800000000,
			'target' => ( self::BASE[ $kind ] ?? '/w/wp-content/fonts' ) . '/' . $ref,
			'old'    => null,
			'new'    => array(
				'path' => '/w/store/stage/' . self::leaf( $ref ),
				'gid'  => self::GID,
				'name' => self::leaf( $ref ),
				'hash' => self::HASH,
				'form' => 'file',
				'dev'  => 1,
				'ino'  => 2,
			),
			'active' => array(),
		);
	}

	/**
	 * Row, value, whether it reads (true) or is unknown (false): each case
	 * of a kind and a ref in each of the three rows.
	 *
	 * @return array<string,array{0:string,1:array,2:bool}>
	 */
	public static function cases(): array {
		$refs = array(
			// The kinds of the run and their names: one name, or a path.
			'a plugin by its folder'               => array( 'plugin', 'ab-it-routinen', true ),
			'a theme by its folder'                => array( 'theme', 'ab-it-child', true ),
			'a must-use file'                      => array( 'mu_plugin', 'ab-it-mu.php', true ),
			'a must-use folder'                    => array( 'mu_plugin', 'ab-it-mu', true ),
			'a language file in a folder'          => array( 'language', 'plugins/ab-it-routinen-de_DE.mo', true ),
			'a language file at the top'           => array( 'language', 'de_DE.l10n.php', true ),
			'a file of the uploads in a month'     => array( 'upload', '2026/11/ab-it-preisliste.pdf', true ),
			'a file at the top of the uploads'     => array( 'upload', 'ab-it-robots.txt', true ),
			'a name with a dot inside'             => array( 'language', 'themes/..ab-it.mo', true ),
			// No place outside the folder of the kind.
			'.. at the beginning'                  => array( 'language', '../wp-config.php', false ),
			'.. in the middle'                     => array( 'upload', '2026/../../wp-config.php', false ),
			'.. at the end'                        => array( 'upload', '2026/..', false ),
			'.. alone'                             => array( 'upload', '..', false ),
			'.. as the name of a must-use unit'    => array( 'mu_plugin', '..', false ),
			'. as a part'                          => array( 'language', 'plugins/./ab-it-de_DE.mo', false ),
			'. alone'                              => array( 'language', '.', false ),
			'an empty part'                        => array( 'language', 'plugins//ab-it-de_DE.mo', false ),
			'a slash at the end'                   => array( 'upload', '2026/11/', false ),
			'a backslash'                          => array( 'language', 'plugins\\ab-it-de_DE.mo', false ),
			'.. behind a backslash'                => array( 'upload', '..\\wp-config.php', false ),
			'a line break'                         => array( 'upload', "2026/11/ab-it\n.pdf", false ),
			'a NUL'                                => array( 'language', "plugins/ab-it\0.mo", false ),
			'DEL'                                  => array( 'upload', "2026/11/ab-it\x7F.pdf", false ),
			'an absolute path'                     => array( 'upload', '/etc/passwd', false ),
			'an absolute path in the folder'       => array( 'language', '/w/wp-content/languages/de_DE.mo', false ),
			'an empty ref'                         => array( 'upload', '', false ),
			'a path longer than a ref of a pair'   => array( 'upload', '2026/11/' . str_repeat( 'a', 757 ), false ),
			// A kind named by one name has no path.
			'a plugin with a path'                 => array( 'plugin', 'ab-it-routinen/ab-it-routinen.php', false ),
			'a theme with a path'                  => array( 'theme', 'ab-it-parent/ab-it-child', false ),
			'a must-use file in a folder'          => array( 'mu_plugin', 'ab-it-mu/ab-it-mu.php', false ),
			'a must-use name longer than a name'   => array( 'mu_plugin', str_repeat( 'a', 256 ), false ),
			'a font file in a folder'              => array( 'font', 'ab-it-sans/ab-it-sans.woff2', false ),
			// A kind no form names.
			'the theme that runs'                  => array( 'theme_choice', 'ab-it-child', false ),
			'a drop-in'                            => array( 'dropin', 'object-cache.php', false ),
			'a kind in capitals'                   => array( 'MU_PLUGIN', 'ab-it-mu.php', false ),
		);
		$out = array();
		foreach ( $refs as $what => list( $kind, $ref, $reads ) ) {
			$out[ 'plan: ' . $what ]  = array( 'plan.code', self::plan( $kind, $ref ), $reads );
			$out[ 'stage: ' . $what ] = array( 'step.stage', self::stage( $kind, $ref ), $reads );
			$out[ 'swap: ' . $what ]  = array( 'step.swap', self::swap( $kind, $ref ), $reads );
		}
		return $out;
	}

	#[DataProvider( 'cases' )]
	public function testTheFormsOfTheCodeNameTheFilesOfTheSiteInsideTheFolderOfTheirKind( string $row, array $value, bool $reads ): void {
		$read = AB_MCP_Store_Inputs::read( $row, $value );
		if ( $reads ) {
			self::assertSame( $value, $read, 'reads as it is' );
			return;
		}
		self::assertNull( $read, 'unknown' );
	}

	public function testThePrepareOfASwapNamesAFileByItsPathAndNoPlaceOutside(): void {
		$prepare = static function ( string $kind, string $ref ): array {
			return array(
				'run_id' => 5,
				'unit'   => self::plan( $kind, $ref )['units'][0],
				'env'    => array( self::GID ),
				'stage'  => self::stage( $kind, $ref )['stage'],
				'until'  => 1800000030,
			);
		};
		$file = $prepare( 'upload', '2026/11/ab-it-preisliste.pdf' );
		self::assertSame( $file, AB_MCP_Store_Inputs::read( 'swap.prepare', $file ) );
		self::assertNull( AB_MCP_Store_Inputs::read( 'swap.prepare', $prepare( 'upload', '2026/../../wp-config.php' ) ) );
		self::assertNull( AB_MCP_Store_Inputs::read( 'swap.prepare', $prepare( 'mu_plugin', 'ab-it-mu/ab-it-mu.php' ) ) );
	}

	/**
	 * Prüft: (d) of the fix of branch 7, P1: the index of a package of code
	 * (code.index, index() and taken() of the packer of Pro) names the kind
	 * of each file as a run does (UNIT_KIND): a must-use file, a language
	 * file and a file of the uploads besides a plugin and a theme; a kind no
	 * run names is unknown.
	 * Sonst: the index of a package of a file of the site never reads, and
	 * no file of the site is staged from a package.
	 */
	public function testTheIndexOfAPackageOfCodeNamesTheKindsOfTheRun(): void {
		$index = static function ( string $kind, string $ref ): string {
			return \AB_MCP_Sync_Canon::encode(
				array(
					'files'  => array(
						array(
							'chunks' => array( 0 ),
							'kind'   => $kind,
							'path'   => $ref,
							'pieces' => 1,
							'ref'    => $ref,
							'sha256' => self::HASH,
							'size'   => 120,
						),
					),
					'format' => 'ab-sync-code/1',
				)
			);
		};
		foreach ( array( 'plugin' => 'ab-it-routinen', 'theme' => 'ab-it-child', 'mu_plugin' => 'ab-it-mu.php', 'language' => 'plugins/ab-it-routinen-de_DE.mo', 'upload' => '2026/11/ab-it-preisliste.pdf', 'font' => 'ab-it-sans.woff2' ) as $kind => $ref ) {
			$read = AB_MCP_Store_Inputs::read( 'code.index', $index( $kind, $ref ) );
			self::assertIsArray( $read, $kind );
			self::assertSame( $kind, $read['files'][0]['kind'], $kind );
		}
		foreach ( array( 'theme_choice', 'MU_PLUGIN' ) as $kind ) {
			self::assertNull( AB_MCP_Store_Inputs::read( 'code.index', $index( $kind, 'ab-it-x' ) ), $kind );
		}
	}

	/**
	 * Prüft: (d) of the fix of branch 7, P1: the state of a stage
	 * (stage.state, state_of() of the stage of Pro) names the kind of its
	 * unit as a run does (UNIT_KIND); a kind no run names is unknown.
	 * Sonst: the state of the stage of a file of the site never reads
	 * (code:stage_unknown), so the swap never takes it.
	 */
	public function testTheStateOfAStageNamesTheKindsOfTheRun(): void {
		$state = static function ( string $kind, string $ref ): string {
			return \AB_MCP_Sync_Canon::encode(
				array(
					'done'    => 0,
					'format'  => 'ab-code-stage/1',
					'lint'    => false,
					'notes'   => array(),
					'refusal' => null,
					'seq'     => 2,
					'signed'  => self::HASH,
					'source'  => 'packages',
					'state'   => 'ready',
					'todo'    => array(),
					'tree'    => array(
						'hash' => self::HASH,
						'name' => self::leaf( $ref ),
					),
					'unit'    => array(
						'kind' => $kind,
						'ref'  => $ref,
					),
				)
			);
		};
		foreach ( array( 'plugin' => 'ab-it-routinen', 'theme' => 'ab-it-child', 'mu_plugin' => 'ab-it-mu.php', 'language' => 'plugins/ab-it-routinen-de_DE.mo', 'upload' => '2026/11/ab-it-preisliste.pdf', 'font' => 'ab-it-sans.woff2' ) as $kind => $ref ) {
			$read = AB_MCP_Store_Inputs::read( 'stage.state', $state( $kind, $ref ) );
			self::assertIsArray( $read, $kind );
			self::assertSame( array( 'kind' => $kind, 'ref' => $ref ), $read['unit'], $kind );
		}
		foreach ( array( 'theme_choice', 'MU_PLUGIN' ) as $kind ) {
			self::assertNull( AB_MCP_Store_Inputs::read( 'stage.state', $state( $kind, 'ab-it-x' ) ), $kind );
		}
	}

	public function testTheKindsOfTheFormsAreThoseOfTheRun(): void {
		self::assertSame( array( 'plugin', 'theme', 'mu_plugin', 'language', 'upload', 'font' ), AB_MCP_Store_Inputs::UNIT_KIND['in'] );
		self::assertSame( array( 'language', 'upload' ), AB_MCP_Store_Inputs::NESTED_KINDS );
		foreach ( array( 'plan.code' => AB_MCP_Store_Inputs::CODE_UNIT, 'step.stage' => null, 'step.swap' => null ) as $row => $unit ) {
			$unit = $unit ?? AB_MCP_Store_Inputs::TABLE[ $row ]['form']['fields']['unit'];
			self::assertSame( AB_MCP_Store_Inputs::UNIT_KIND, $unit['fields']['kind'], $row );
			self::assertSame( AB_MCP_Store_Inputs::UNIT_REF, $unit['fields']['ref'], $row );
		}
		// The store names a tree by one name, never by a path (P1).
		self::assertSame( AB_MCP_Store_Inputs::UNIT_NAME, AB_MCP_Store_Inputs::STAGE_REF['fields']['name'] );
		self::assertSame( AB_MCP_Store_Inputs::UNIT_NAME, AB_MCP_Store_Inputs::SWAP_TREE['fields']['name'] );
	}
}
