<?php
/**
 * Packers of code for the tests of the entrance for the purposes of a
 * package (AB_MCP_Sync_Packers, part 8.2a of the move): CodePackerSpy keeps
 * the contract of a packer of code (its names as the packer of code checked
 * them while it was part of this plugin), notes each call with its
 * arguments (G11 (e)) and answers what a test sets in $answers instead; each
 * of the others breaks one term of the contract.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

/** A packer of code that keeps the contract; each call noted with its arguments. */
class CodePackerSpy {

	/** Bytes of the files of one package at most (48 MiB, as the packer of code had them in this plugin). */
	const MAX_BYTES = 50331648;

	/** @var array[] Each call: the operation and its arguments. */
	public static array $calls = array();

	/** @var array Operation => the answer instead (a Closure gets the arguments). */
	public static array $answers = array();

	public static function reset(): void {
		self::$calls   = array();
		self::$answers = array();
	}

	public static function unit_ok( $kind, $ref ) {
		$ok = in_array( $kind, array( 'plugin', 'theme' ), true ) && is_string( $ref ) && '' !== $ref && '.' !== $ref && '..' !== $ref
			&& 1 !== preg_match( '#[/\\\\\x00-\x1F\x7F]#', $ref ) && strlen( $ref ) <= 191;
		return self::told( 'unit_ok', func_get_args(), $ok );
	}

	public static function path_ok( $path ) {
		$ok = is_string( $path ) && '' !== $path && false === strpos( $path, "\0" );
		foreach ( $ok ? explode( '/', $path ) : array() as $part ) {
			$ok = $ok && '' !== $part && '.' !== $part && '..' !== $part;
		}
		return self::told( 'path_ok', func_get_args(), $ok );
	}

	/** One line a file: its path and its size; with an answer set instead, only what that answer puts (a Closure gets $put). */
	public static function lines_of( $unit, $form, $kind, $ref, array $file, callable $put ) {
		$args = func_get_args();
		if ( array_key_exists( 'lines_of', self::$answers ) ) {
			return self::told( 'lines_of', $args, null );
		}
		return self::told( 'lines_of', $args, $put( (string) json_encode( array( 'path' => $file['path'], 'size' => $file['size'] ) ) ) );
	}

	public static function unpacked( array $held ) {
		return self::told( 'unpacked', func_get_args(), array() );
	}

	public static function taken( $gid, array $manifest, array $have ) {
		return self::told(
			'taken',
			func_get_args(),
			array(
				'gid'      => $gid,
				'manifest' => $manifest,
				'files'    => array(),
			)
		);
	}

	/** The answer: as the contract wants, or what the test set instead. */
	private static function told( string $operation, array $args, $answer ) {
		self::$calls[] = array( $operation, $args );
		if ( ! array_key_exists( $operation, self::$answers ) ) {
			return $answer;
		}
		$instead = self::$answers[ $operation ];
		return $instead instanceof \Closure ? $instead( ...$args ) : $instead;
	}
}

/** A packer that also takes units of one file: a language file, a file of the uploads, a font file; none whose name holds «unpacked». */
final class CodePackerFiles extends CodePackerSpy {
	public static function unit_ok( $kind, $ref ) {
		return in_array( $kind, array( 'language', 'upload', 'font' ), true ) ? is_string( $ref ) && false === strpos( $ref, 'unpacked' ) : parent::unit_ok( $kind, $ref );
	}
}

/** A packer whose package holds ten bytes of files at most. */
final class CodePackerSmall extends CodePackerSpy {
	const MAX_BYTES = 10;
}

/** MAX_BYTES 0: the contract wants a whole number of at least 1. */
final class CodePackerNoBytes extends CodePackerSpy {
	const MAX_BYTES = 0;
}

/** MAX_BYTES a text, no whole number. */
final class CodePackerTextBytes extends CodePackerSpy {
	const MAX_BYTES = '10';
}

/** Without MAX_BYTES. */
final class CodePackerWithoutBytes {
	public static function unit_ok( $kind, $ref ) { return true; } // phpcs:ignore
	public static function path_ok( $path ) { return true; } // phpcs:ignore
	public static function lines_of( $unit, $form, $kind, $ref, array $file, callable $put ) { return true; } // phpcs:ignore
	public static function unpacked( array $held ) { return array(); } // phpcs:ignore
	public static function taken( $gid, array $manifest, array $have ) { return array(); } // phpcs:ignore
}

/** Without taken(). */
final class CodePackerWithoutTaken {
	const MAX_BYTES = 10;
	public static function unit_ok( $kind, $ref ) { return true; } // phpcs:ignore
	public static function path_ok( $path ) { return true; } // phpcs:ignore
	public static function lines_of( $unit, $form, $kind, $ref, array $file, callable $put ) { return true; } // phpcs:ignore
	public static function unpacked( array $held ) { return array(); } // phpcs:ignore
}

/** unpacked() a method of an object, not of the class. */
final class CodePackerUnpackedOfAnObject {
	const MAX_BYTES = 10;
	public static function unit_ok( $kind, $ref ) { return true; } // phpcs:ignore
	public static function path_ok( $path ) { return true; } // phpcs:ignore
	public static function lines_of( $unit, $form, $kind, $ref, array $file, callable $put ) { return true; } // phpcs:ignore
	public function unpacked( array $held ) { return array(); } // phpcs:ignore
	public static function taken( $gid, array $manifest, array $have ) { return array(); } // phpcs:ignore
}

/** path_ok() private. */
final class CodePackerPrivatePath {
	const MAX_BYTES = 10;
	public static function unit_ok( $kind, $ref ) { return true; } // phpcs:ignore
	private static function path_ok( $path ) { return true; } // phpcs:ignore
	public static function lines_of( $unit, $form, $kind, $ref, array $file, callable $put ) { return true; } // phpcs:ignore
	public static function unpacked( array $held ) { return array(); } // phpcs:ignore
	public static function taken( $gid, array $manifest, array $have ) { return array(); } // phpcs:ignore
}
