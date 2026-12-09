<?php
/**
 * The entrance for the purposes of a package (part 8.2 of the move, plan
 * revision 102): which class makes and reads the packages of a purpose this
 * plugin does not make alone. The purpose is code: the packages of the files
 * of plugins and themes, whose packer AlphaBridge MCP Pro registers. The
 * export (AB_MCP_Sync_Export) and the import (AB_MCP_Sync_Import) ask the
 * packer registered here; without one they refuse a package of that purpose
 * at its first call.
 *
 * THE CONTRACT
 * - register( $purpose, $class ): true, or a WP_Error and nothing
 *   registered. $class is a loaded class whose terms are public: the
 *   constant MAX_BYTES, a whole number of at least 1 (bytes of the files of
 *   one package at most), and the static methods unit_ok( $kind, $ref ) and
 *   path_ok( $path ) (bool), lines_of( $unit, $form, $kind, $ref, $file,
 *   $put ) (true after one line a piece of the file, the pieces as
 *   AB_MCP_Sync_Media_Package::pieces() counts them; or WP_Error),
 *   unpacked( $held ) (an empty list or WP_Error) and taken( $gid,
 *   $manifest, $have ) (gid as given, manifest
 *   as given, files a list; or WP_Error). A purpose is registered once.
 * - of( $purpose ): the class register() took, else null. Before its first
 *   answer in a request it fires the action ab_mcp_sync_packers once: there
 *   another plugin registers its packer, also where the tools load the
 *   export or the import without the engine (whose action
 *   ab_mcp_sync_writers then never fires).
 * - need( $purpose ): of(), or the refusal of no packer
 *   (ab_mcp_sync_packer_none) that the export and the import answer.
 * - answer( $purpose, $packer, $operation, $args ): the one way the export
 *   and the import ask a packer; each answer is checked against the
 *   contract before it is used. An answer outside it is the refusal
 *   ab_mcp_sync_packer_answer, never an error of PHP; a WP_Error of the
 *   packer goes on unchanged where the contract allows one.
 * - Codes of a refusal of register(): ab_mcp_sync_packer_purpose (a purpose
 *   this version does not know), ab_mcp_sync_packer_class (no class loaded),
 *   ab_mcp_sync_packer_contract (a term missing, named), and
 *   ab_mcp_sync_packer_duplicate (registered already); texts for a
 *   developer, not translated (as AB_MCP_Sync_Writers).
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Sync_Packers
 */
final class AB_MCP_Sync_Packers {

	/** The purposes a packer is registered for. */
	const PURPOSES = array( 'code' );

	/** The action at which another plugin registers its packer. */
	const ACTION = 'ab_mcp_sync_packers';

	/** The methods of the contract, each public and static. */
	const METHODS = array( 'unit_ok', 'path_ok', 'lines_of', 'unpacked', 'taken' );

	/** @var array<string,string> The class by purpose. */
	private static $packers = array();

	/** @var bool Whether of() fired the action in this request. */
	private static $asked = false;

	/**
	 * Takes the registration, or answers its refusal.
	 *
	 * @param string $purpose The purpose (PURPOSES).
	 * @param string $class   The class, loaded.
	 * @return true|WP_Error
	 */
	public static function register( $purpose, $class ) {
		if ( ! in_array( $purpose, self::PURPOSES, true ) ) {
			return new WP_Error( 'ab_mcp_sync_packer_purpose', sprintf( 'A packer is registered for a purpose of a package this version knows: %s. Use one of them.', implode( ', ', self::PURPOSES ) ) );
		}
		if ( ! is_string( $class ) || ! class_exists( $class ) ) {
			return new WP_Error( 'ab_mcp_sync_packer_class', sprintf( 'No class of the name given for the purpose %s is loaded. Use the name of a loaded class: load the file of the packer first.', $purpose ), array( 'purpose' => $purpose ) );
		}
		$missing = self::missing( $class );
		if ( null !== $missing ) {
			return new WP_Error(
				'ab_mcp_sync_packer_contract',
				sprintf( 'The class given for the purpose %1$s lacks %2$s as the contract of a packer has it (MAX_BYTES a public whole number of at least 1; unit_ok(), path_ok(), lines_of(), unpacked() and taken() public and static). Give the class that term.', $purpose, $missing ),
				array(
					'purpose' => $purpose,
					'term'    => $missing,
				)
			);
		}
		if ( isset( self::$packers[ $purpose ] ) ) {
			return new WP_Error( 'ab_mcp_sync_packer_duplicate', sprintf( 'A packer for the purpose %s is registered already, and a purpose has one. Use AB_MCP_Sync_Packers::of() to reach it.', $purpose ), array( 'purpose' => $purpose ) );
		}
		self::$packers[ $purpose ] = $class;
		return true;
	}

	/**
	 * The packer of a purpose; fires the action once before its first answer.
	 *
	 * @param string $purpose Purpose.
	 * @return string|null The class.
	 */
	public static function of( $purpose ) {
		if ( ! self::$asked ) {
			self::$asked = true;
			do_action( self::ACTION );
		}
		return is_string( $purpose ) && isset( self::$packers[ $purpose ] ) ? self::$packers[ $purpose ] : null;
	}

	/**
	 * The packer of a purpose, or the refusal of no packer.
	 *
	 * @param string $purpose Purpose.
	 * @return string|WP_Error The class.
	 */
	public static function need( $purpose ) {
		$packer = self::of( $purpose );
		return null !== $packer ? $packer : self::none( $purpose );
	}

	/**
	 * The refusal of no packer for a purpose.
	 *
	 * @param string $purpose Purpose.
	 * @return WP_Error
	 */
	private static function none( $purpose ) {
		/* translators: %s: the purpose of the package, as the tools name it (code). */
		return new WP_Error( 'ab_mcp_sync_packer_none', sprintf( __( 'No plugin on this site makes or reads packages of %s (no packer is registered for that purpose), so nothing of this package was made or taken. Use a site where the plugin that brings the packer is active, or pass another purpose.', 'alphabridge-mcp' ), (string) $purpose ), array( 'purpose' => $purpose ) );
	}

	/**
	 * Ask the packer of a purpose, its answer checked against the contract
	 * (the one check of every answer).
	 *
	 * @param string $purpose   Purpose.
	 * @param string $packer    The class need() gave.
	 * @param string $operation MAX_BYTES or a method of the contract.
	 * @param array  $args      The arguments of the method.
	 * @return mixed|WP_Error The answer within the contract, a WP_Error of the packer, or the refusal.
	 */
	public static function answer( $purpose, $packer, $operation, array $args = array() ) {
		if ( ! isset( self::$packers[ $purpose ] ) || self::$packers[ $purpose ] !== $packer ) {
			return self::none( $purpose );
		}
		if ( 'MAX_BYTES' === $operation ) {
			$got = constant( $packer . '::MAX_BYTES' );
			$ok  = is_int( $got ) && $got >= 1;
		} elseif ( in_array( $operation, self::METHODS, true ) ) {
			$got = call_user_func_array( array( $packer, $operation ), $args );
			$ok  = self::within( $operation, $got, $args );
		} else {
			$got = null;
			$ok  = false;
		}
		if ( $ok ) {
			return $got;
		}
		return self::outside( $purpose, $operation );
	}

	/**
	 * The refusal of an answer of the packer outside its contract: of
	 * answer(), and of the export where lines_of() answered true without a
	 * line a piece of the file.
	 *
	 * @param string $purpose   Purpose.
	 * @param string $operation What the packer was asked.
	 * @return WP_Error
	 */
	public static function outside( $purpose, $operation ) {
		/* translators: 1: the purpose of the package (code), 2: what the packer was asked (a method or MAX_BYTES). */
		return new WP_Error(
			'ab_mcp_sync_packer_answer',
			sprintf( __( 'The packer of packages of %1$s answered %2$s outside its contract, so nothing of this package was made or taken. Ask the maker of the plugin that brings the packer for a version that keeps the contract, then call again.', 'alphabridge-mcp' ), (string) $purpose, (string) $operation ),
			array(
				'purpose'   => $purpose,
				'operation' => $operation,
			)
		);
	}

	/**
	 * Forget every registration and that the action fired (a test).
	 */
	public static function forget() {
		self::$packers = array();
		self::$asked   = false;
	}

	/** Whether an answer of a method keeps the contract. */
	private static function within( $operation, $got, array $args ) {
		if ( 'unit_ok' === $operation || 'path_ok' === $operation ) {
			return is_bool( $got );
		}
		if ( is_wp_error( $got ) ) {
			return true;
		}
		if ( 'lines_of' === $operation ) {
			return true === $got;
		}
		if ( 'unpacked' === $operation ) {
			return array() === $got;
		}
		if ( ! is_array( $got ) || array( 'files', 'gid', 'manifest' ) !== self::sorted_keys( $got ) ) {
			return false;
		}
		return isset( $args[0], $args[1] ) && $args[0] === $got['gid'] && $args[1] === $got['manifest'] && is_array( $got['files'] );
	}

	/** The term of the contract a class lacks, null for none. */
	private static function missing( $class ) {
		$reflected = new ReflectionClass( $class );
		$bytes     = $reflected->getReflectionConstant( 'MAX_BYTES' );
		if ( false === $bytes || ! $bytes->isPublic() || ! is_int( $bytes->getValue() ) || $bytes->getValue() < 1 ) {
			return 'MAX_BYTES';
		}
		foreach ( self::METHODS as $name ) {
			if ( ! $reflected->hasMethod( $name ) ) {
				return $name . '()';
			}
			$method = $reflected->getMethod( $name );
			if ( ! $method->isPublic() || ! $method->isStatic() || $method->isAbstract() ) {
				return $name . '()';
			}
		}
		return null;
	}

	/** The keys of an array, sorted. */
	private static function sorted_keys( array $array ) {
		$keys = array_map( 'strval', array_keys( $array ) );
		sort( $keys );
		return $keys;
	}
}
