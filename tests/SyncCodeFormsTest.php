<?php
/**
 * The forms of the run of the code for the operations of Z8b branch 6
 * (T6-F1-1): a step of a plan of the code names its operation, besides
 * stage and swap activate, deactivate, theme_choice and remove, and the
 * journal of a rename names swap or remove, with no old version where the
 * unit is made new and no new one where it is removed, never without the
 * side its operation moves; a step names the version of the staging site
 * by its hash where it brings one over (stage, swap), and may name none
 * where it does not (a unit removed on staging); the journal of a
 * switch names the main files of a plugin activated or deactivated and
 * what ran at its begin, the journal of a theme choice the theme that ran
 * and the one chosen, each with its parent. A value no form
 * names, and a field the form does not have, read as unknown (null), so a
 * step of an unknown operation never runs as a swap.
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

final class SyncCodeFormsTest extends TestCase {

	private const HASH = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

	/** A package (a group of the store) by its id. */
	private const GID = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

	/** A unit of a plan of the code (CODE_UNIT), as the plan of a swap has it. */
	private static function unit( array $over = array() ): array {
		return array_replace(
			array(
			'seq'          => 3,
			'op'           => 'swap',
			'stage_seq'    => 2,
			'n'            => 4,
			'kind'         => 'plugin',
			'ref'          => 'ab-it-routinen',
			'unit_op'      => 'update',
			'pair_id'      => 7,
			'pair_hash'    => self::HASH,
			'staging_hash' => self::HASH,
			'version'      => array(
				'staging' => '1.1.0',
				'live'    => '1.0.0',
			),
			'runs'         => false,
			'accept'       => false,
			),
			$over
		);
	}

	/** The code of a plan with one unit. */
	private static function plan( array $unit ): array {
		return array(
			'env'      => array( self::GID ),
			'packages' => array(),
			'units'    => array( $unit ),
		);
	}

	/** What a swap is asked with (swap.prepare), for one unit. */
	private static function prepare( array $unit ): array {
		return array(
			'run_id' => 5,
			'unit'   => $unit,
			'env'    => array( self::GID ),
			'stage'  => array(
				'gid'    => self::GID,
				'name'   => 'ab-it-routinen',
				'hash'   => self::HASH,
				'source' => 'packages',
				'files'  => 3,
				'bytes'  => 120,
			),
			'until'  => 1800000030,
		);
	}

	/** A version in the journal of a rename (SWAP_TREE). */
	private static function tree( string $path ): array {
		return array(
			'path' => $path,
			'gid'  => self::GID,
			'name' => 'ab-it-routinen',
			'hash' => self::HASH,
			'form' => 'folder',
			'dev'  => 1,
			'ino'  => 2,
		);
	}

	/** The journal of a rename (step.swap). */
	private static function journal( string $op, ?array $old, ?array $new, array $extra = array() ): array {
		return array(
			'unit'   => array(
				'kind' => 'plugin',
				'ref'  => 'ab-it-routinen',
				'op'   => $op,
			),
			'since'  => 1800000000,
			'target' => '/w/wp-content/plugins/ab-it-routinen',
			'old'    => $old,
			'new'    => $new,
			'active' => array( 'ab-it-routinen/ab-it-routinen.php' ),
		) + $extra;
	}

	/** The journal of a switch of a plugin (step.activation). */
	private static function switched( string $op, array $over = array() ): array {
		return array_replace(
			array(
				'unit'   => array(
					'kind' => 'plugin',
					'ref'  => 'ab-it-routinen',
					'op'   => $op,
				),
				'since'  => 1800000000,
				'mains'  => array( 'ab-it-routinen/ab-it-routinen.php' ),
				'active' => array( 'other/other.php' ),
			),
			$over
		);
	}

	/** The journal of a theme choice (step.theme_choice). */
	private static function chosen( array $over = array() ): array {
		return array_replace(
			array(
				'unit'  => array(
					'kind' => 'theme',
					'ref'  => 'ab-it-child',
					'op'   => 'theme_choice',
				),
				'since' => 1800000000,
				'old'   => array(
					'stylesheet' => 'twentytwentyfive',
					'template'   => 'twentytwentyfive',
				),
				'new'   => array(
					'stylesheet' => 'ab-it-child',
					'template'   => 'ab-it-parent',
				),
			),
			$over
		);
	}

	/**
	 * Row, value, whether it reads (true) or is unknown (false).
	 *
	 * @return array<string,array{0:string,1:mixed,2:bool}>
	 */
	public static function cases(): array {
		$old = self::tree( '/w/wp-content/plugins/ab-it-routinen' );
		$new = self::tree( '/w/store/stage/ab-it-routinen' );
		$out = array();
		foreach ( array( 'stage', 'swap', 'activate', 'deactivate', 'theme_choice', 'remove' ) as $op ) {
			$out[ 'plan: step ' . $op ] = array( 'plan.code', self::plan( self::unit( array( 'op' => $op ) ) ), true );
		}
		foreach ( array( 'create', 'update', 'edit', 'activate', 'deactivate', 'theme_choice', 'remove' ) as $unit_op ) {
			$out[ 'plan: unit_op ' . $unit_op ] = array( 'plan.code', self::plan( self::unit( array( 'unit_op' => $unit_op ) ) ), true );
		}
		$out['plan: an unknown step']        = array( 'plan.code', self::plan( self::unit( array( 'op' => 'switch' ) ) ), false );
		$out['plan: a step in capitals']     = array( 'plan.code', self::plan( self::unit( array( 'op' => 'REMOVE' ) ) ), false );
		$out['plan: an unknown unit_op']     = array( 'plan.code', self::plan( self::unit( array( 'unit_op' => 'delete' ) ) ), false );
		$out['plan: a field the form lacks'] = array( 'plan.code', self::plan( self::unit( array( 'uninstall' => true ) ) ), false );
		$out['plan: no op']                  = array( 'plan.code', self::plan( array_diff_key( self::unit(), array( 'op' => 0 ) ) ), false );
		// The version of the staging site by its hash: none where a step
		// brings none over, as for a unit removed on staging; a stage or
		// swap without it is unknown (SIGNED_STEPS).
		$out['plan: remove, no version on staging'] = array( 'plan.code', self::plan( self::unit( array( 'op' => 'remove', 'unit_op' => 'remove', 'staging_hash' => null ) ) ), true );
		$out['plan: a swap without its hash']       = array( 'plan.code', self::plan( self::unit( array( 'staging_hash' => null ) ) ), false );
		$out['prepare: a swap']                     = array( 'swap.prepare', self::prepare( self::unit() ), true );
		$out['prepare: a swap without its hash']    = array( 'swap.prepare', self::prepare( self::unit( array( 'staging_hash' => null ) ) ), false );

		$out['journal: swap, both versions']           = array( 'step.swap', self::journal( 'swap', $old, $new ), true );
		$out['journal: swap of a unit made new']       = array( 'step.swap', self::journal( 'swap', null, $new ), true );
		$out['journal: remove, no new version']        = array( 'step.swap', self::journal( 'remove', $old, null ), true );
		$out['journal: remove, nothing ran']           = array( 'step.swap', array_replace( self::journal( 'remove', $old, null ), array( 'active' => array() ) ), true );
		$out['journal: an operation that renames not'] = array( 'step.swap', self::journal( 'activate', $old, $new ), false );
		$out['journal: an unknown operation']          = array( 'step.swap', self::journal( 'delete', $old, null ), false );
		$out['journal: a field the form lacks']        = array( 'step.swap', self::journal( 'remove', $old, null, array( 'uninstall' => true ) ), false );
		$out['journal: old missing, not null']         = array( 'step.swap', array_diff_key( self::journal( 'swap', $old, $new ), array( 'old' => 0 ) ), false );
		$out['journal: new missing, not null']         = array( 'step.swap', array_diff_key( self::journal( 'remove', $old, null ), array( 'new' => 0 ) ), false );
		$out['journal: old empty, not null']           = array( 'step.swap', self::journal( 'swap', array(), $new ), false );
		$out['journal: new of a wrong form']           = array( 'step.swap', self::journal( 'remove', $old, array( 'path' => '' ) + $new ), false );
		// Each operation with its side (RENAME_SIDES): a swap has its new
		// version, a remove its old one and no new one.
		$out['journal: a swap without its new version']  = array( 'step.swap', self::journal( 'swap', $old, null ), false );
		$out['journal: made new, neither version']       = array( 'step.swap', self::journal( 'swap', null, null ), false );
		$out['journal: a remove without its old version'] = array( 'step.swap', self::journal( 'remove', null, null ), false );
		$out['journal: a remove with a new version']     = array( 'step.swap', self::journal( 'remove', $old, $new ), false );

		$plugin = self::switched( 'activate' )['unit'];
		$theme  = self::chosen()['unit'];
		$out['switch: activate']                       = array( 'step.activation', self::switched( 'activate' ), true );
		$out['switch: deactivate']                     = array( 'step.activation', self::switched( 'deactivate' ), true );
		$out['switch: two main files, nothing ran']    = array( 'step.activation', self::switched( 'activate', array( 'mains' => array( 'ab-it-routinen/a.php', 'ab-it-routinen/b.php' ), 'active' => array() ) ), true );
		$out['switch: an operation that switches not'] = array( 'step.activation', self::switched( 'theme_choice' ), false );
		$out['switch: a rename']                       = array( 'step.activation', self::switched( 'swap' ), false );
		$out['switch: in capitals']                    = array( 'step.activation', self::switched( 'Activate' ), false );
		$out['switch: a theme']                        = array( 'step.activation', self::switched( 'activate', array( 'unit' => array( 'kind' => 'theme' ) + $plugin ) ), false );
		$out['switch: no main file']                   = array( 'step.activation', self::switched( 'activate', array( 'mains' => array() ) ), false );
		$out['switch: a main file twice']              = array( 'step.activation', self::switched( 'deactivate', array( 'mains' => array( 'ab-it-routinen/a.php', 'ab-it-routinen/a.php' ) ) ), false );
		$out['switch: what ran not read']              = array( 'step.activation', array_diff_key( self::switched( 'deactivate' ), array( 'active' => 0 ) ), false );
		$out['switch: a field the form lacks']         = array( 'step.activation', self::switched( 'deactivate', array( 'network' => false ) ), false );
		$out['switch: a field the unit lacks']         = array( 'step.activation', self::switched( 'activate', array( 'unit' => $plugin + array( 'uninstall' => true ) ) ), false );
		$out['theme: chosen']                          = array( 'step.theme_choice', self::chosen(), true );
		$out['theme: an operation that chooses not']   = array( 'step.theme_choice', self::chosen( array( 'unit' => array( 'op' => 'activate' ) + $theme ) ), false );
		$out['theme: a plugin']                        = array( 'step.theme_choice', self::chosen( array( 'unit' => array( 'kind' => 'plugin' ) + $theme ) ), false );
		$out['theme: what ran not read']               = array( 'step.theme_choice', self::chosen( array( 'old' => null ) ), false );
		$out['theme: no parent named']                 = array( 'step.theme_choice', self::chosen( array( 'new' => array( 'stylesheet' => 'ab-it-child' ) ) ), false );
		$out['theme: an empty parent']                 = array(
			'step.theme_choice',
			self::chosen(
				array(
					'old' => array(
						'stylesheet' => 'twentytwentyfive',
						'template'   => '',
					),
				)
			),
			false,
		);
		$out['theme: a field a side lacks']            = array( 'step.theme_choice', self::chosen( array( 'new' => self::chosen()['new'] + array( 'mods' => array() ) ) ), false );
		$out['theme: a field the form lacks']          = array( 'step.theme_choice', self::chosen( array( 'active' => array() ) ), false );
		return $out;
	}

	#[DataProvider( 'cases' )]
	public function testTheFormsOfTheCodeNameTheOperationsAndNothingElse( string $row, $value, bool $reads ): void {
		$read = AB_MCP_Store_Inputs::read( $row, $value );
		if ( $reads ) {
			self::assertSame( $value, $read, 'reads as it is' );
			return;
		}
		self::assertNull( $read, 'unknown' );
	}

	public function testTheListsOfTheFormsAreTheOperations(): void {
		self::assertSame( array( 'stage', 'swap', 'activate', 'deactivate', 'theme_choice', 'remove' ), AB_MCP_Store_Inputs::CODE_STEPS );
		self::assertSame( array( 'create', 'update', 'edit', 'activate', 'deactivate', 'theme_choice', 'remove' ), AB_MCP_Store_Inputs::CODE_UNIT_OPS );
		self::assertSame( array( 'swap', 'remove' ), AB_MCP_Store_Inputs::RENAME_OPS );
		self::assertSame( array( 'activate', 'deactivate' ), AB_MCP_Store_Inputs::SWITCH_OPS );
		// Every operation of a step but stage has the journal that names it.
		$journals = array(
			'swap'         => 'step.swap',
			'activate'     => 'step.activation',
			'deactivate'   => 'step.activation',
			'theme_choice' => 'step.theme_choice',
			'remove'       => 'step.swap',
		);
		self::assertSame( array_values( array_diff( AB_MCP_Store_Inputs::CODE_STEPS, array( 'stage' ) ) ), array_keys( $journals ) );
		foreach ( $journals as $op => $row ) {
			self::assertContains( $op, AB_MCP_Store_Inputs::TABLE[ $row ]['form']['fields']['unit']['fields']['op']['in'], $row );
		}
	}
}
