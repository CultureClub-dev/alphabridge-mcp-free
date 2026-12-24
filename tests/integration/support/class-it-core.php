<?php
/**
 * Places in the core of WordPress the tests name (tests/fixtures/
 * sync-reasons.php, SyncSchemasTest), held on every release the suite runs on.
 *
 * A place is array( file under ABSPATH, line, text[, anchor] ):
 *
 * - the line shows a reader the way; it is that of WordPress 7.1.3 and is
 *   not checked, because it moves with every release and says nothing about
 *   the plugin;
 * - the text stands on one line of the file and on no other; where it stands
 *   on several, the anchor names the one that is meant;
 * - the anchor is the name of the function the line belongs to, in the
 *   JavaScript of the core its module (cover/save.mjs), and none ('') above
 *   the first function of a file; where the text stands there several times
 *   too, which one of how many follows (create_initial_post_types 1/2).
 *
 * A function here is the last one declared above the line. That is no parser
 * of PHP, and code after the end of a function counts to it as well: enough
 * to tell places apart, and the same on each release.
 *
 * @package AlphaBridge_MCP
 */

/**
 * Class AB_MCP_IT_Core
 */
final class AB_MCP_IT_Core {

	/**
	 * What is wrong with places, all of them at once: a new release moves
	 * many, and the first alone would cost a run for each.
	 *
	 * @param array[] $places Each array( who names it, place ).
	 * @return string A line for each; '' when every one stands.
	 */
	public static function wrong( array $places ) {
		return implode( "\n", array_filter( array_map( static fn( array $one ) => self::one( $one[0], $one[1] ), $places ) ) );
	}

	/**
	 * @param string $who   Who names the place.
	 * @param array  $place The place.
	 * @return string|null What is wrong, with every place the text stands at; null when nothing is.
	 */
	private static function one( $who, array $place ) {
		list( $file, , $text ) = $place;
		$anchor = $place[3] ?? null;
		$lines  = is_file( ABSPATH . $file ) ? file( ABSPATH . $file ) : false;
		if ( ! is_array( $lines ) ) {
			return "$who: $file is not in this WordPress";
		}
		$head  = '~^\s*(?:(?:abstract|final|static|public|protected|private)\s+)*function\s+&?(\w+)\s*\(~';
		$head  = '.js' === substr( $file, -3 ) ? '~^\s*// \S+/([\w-]+/[\w.-]+\.m?js)\s*$~' : $head;
		$in    = '';
		$found = array();
		foreach ( $lines as $n => $line ) {
			$in = 1 === preg_match( $head, $line, $m ) ? $m[1] : $in;
			if ( false !== strpos( $line, $text ) ) {
				$found[ $in ][] = $n + 1;
			}
		}
		$anchors = array();
		foreach ( $found as $name => $at ) {
			foreach ( $at as $i => $n ) {
				$anchors[ $n ] = trim( $name . ( count( $at ) > 1 ? ' ' . ( $i + 1 ) . '/' . count( $at ) : '' ) );
			}
		}
		if ( null === $anchor ? 1 === count( $anchors ) : in_array( $anchor, $anchors, true ) ) {
			return null;
		}
		$stands = array();
		foreach ( $anchors as $n => $name ) {
			$stands[] = "$n ('$name')";
		}
		return "$who: $file [$text]" . ( null === $anchor ? '' : " in '$anchor'" ) . ' stands ' . ( $stands ? 'at ' . implode( ', ', $stands ) : 'nowhere in this WordPress' );
	}
}
