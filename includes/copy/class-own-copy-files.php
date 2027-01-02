<?php
/**
 * The files of a staging copy this site makes of itself (AB_MCP_Own_Copy,
 * step files): everything below the folder of WordPress goes along, folder by
 * folder, as far as AB_MCP_Own_Copy_Check::entry() lets it, the same answer
 * the check counted by. This site is only read; the copy is written by
 * AB_MCP_Own_Copy_Dir alone.
 *
 * In each folder what protects it comes first (order()), so nothing lies in a
 * protected folder of the copy before that does; where that does not come,
 * the rest of the folder stays away (needs()). A folder this site keeps
 * people out of by a rule of its own stays away. Where the rule stands at
 * another place (its main folder, its server), nobody knows it from inside,
 * and the folder goes along without it. No link is made, and none is followed
 * but those the check names (behind()): a plugin that is a link comes as
 * files. A folder or a file PHP may not read stays away, and the rest goes on.
 *
 * WHERE IT STANDS is a name, never a number, as this site goes on meanwhile:
 * way holds, for each folder from that of WordPress down to the one it is in,
 * the name done last there, '' for none yet; so all but the last of them are
 * the way to that folder. A name that is gone is no matter: the next one in
 * the order comes. Names are written in percent signs: one need not be UTF-8,
 * and JSON holds nothing else. Each folder is read and put in order once a
 * call at most. part is the large file it is in the middle of
 * (AB_MCP_Own_Copy_Dir::take_over()), null for none.
 *
 * Codes: those of AB_MCP_Own_Copy_Dir; disk: less is free than the reserve of
 * the check; unread: the folder of WordPress does not read. What is there of a
 * large file is then gone, as far as it is still this order's to remove.
 *
 * Done, at says files and bytes (what the copy has), closed (folders and files
 * that did not read), links (how many) and linked (the first NAMED of them),
 * guarded (folders this site keeps people out of) and guarded_names,
 * changed (files that were never still, so what came is from several moments)
 * and installations (folders of another WordPress).
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-own-copy-check.php';
require_once __DIR__ . '/class-own-copy-dir.php';

/**
 * Class AB_MCP_Own_Copy_Files
 */
final class AB_MCP_Own_Copy_Files {

	/** Links, and folders that are guarded, at names. */
	const NAMED = 5;

	/** What comes first into a folder, each after the one before. */
	const FIRST = array(
		'.htaccess'          => '0',
		'web.config'         => '1',
		'wp-load.php'        => '2',
		// In wp-admin, and in its folders that have one.
		'admin.php'          => '3',
		'wp-blog-header.php' => '4',
	);

	/** @var array The order. */
	private $order;

	/** @var array Where it stands. */
	private $at;

	/** @var AB_MCP_Own_Copy_Dir */
	private $dir;

	/** @var array AB_MCP_Own_Copy_Check::places(). */
	private $places;

	/** @var array<int,string[]> The names still to come in each folder on the way this call has read, the next one last. */
	private $names = array();

	/**
	 * @param array $order Order.
	 */
	private function __construct( array $order ) {
		$this->order  = $order;
		$this->dir    = new AB_MCP_Own_Copy_Dir( $order );
		$this->places = AB_MCP_Own_Copy_Check::places();
		$this->at     = $order['at'] + array(
			'way'           => array( '' ),
			'part'          => null,
			'files'         => 0,
			'bytes'         => 0,
			'closed'        => 0,
			'links'         => 0,
			'linked'        => array(),
			'guarded'       => 0,
			'guarded_names' => array(),
			'changed'       => 0,
			'installations' => 0,
		);
	}

	/**
	 * The worker (AB_MCP_Own_Copy).
	 *
	 * @param array $order Order.
	 * @param float $until When the time of the request is used up.
	 * @return array{done:bool,at:array,code:string}
	 */
	public static function run( array $order, $until ) {
		$files = new self( $order );
		$code  = $files->go( $until );
		if ( ! in_array( $code, array( '', 'lost', 'not_ours' ), true ) ) {
			// Without the lock what lies there is that of the request that has it.
			$files->drop();
		}
		$at   = $files->at;
		$done = '' === $code && array() === $at['way'];
		if ( $done && 0 === $at['files'] ) {
			return array(
				'done' => false,
				'at'   => array(),
				'code' => 'unread',
			);
		}
		if ( $done ) {
			unset( $at['way'], $at['part'] );
		}
		return array(
			'done' => $done,
			'at'   => $at,
			'code' => $code,
		);
	}

	/**
	 * Go on until the time is used up: an entry of a folder, or a piece of a
	 * large file, at least.
	 *
	 * @param float $until When the time is used up.
	 * @return string Code.
	 */
	private function go( $until ) {
		$room = 0;
		for ( $first = true; array() !== $this->at['way']; $first = false ) {
			if ( ! $first && microtime( true ) >= $until ) {
				return '';
			}
			if ( null !== $this->at['part'] || hrtime( true ) >= $room ) {
				if ( AB_MCP_Own_Copy_Check::low( $this->order['figures']['check'] ?? array() ) ) {
					return 'disk';
				}
				$room = hrtime( true ) + 1000000000;
			}
			$top    = count( $this->at['way'] ) - 1;
			$folder = implode( '/', array_map( 'rawurldecode', array_slice( $this->at['way'], 0, $top ) ) );
			$code   = isset( $this->names[ $top ] ) ? '' : $this->open( $folder, $top );
			if ( '' !== $code ) {
				return $code;
			}
			$name = array_pop( $this->names[ $top ] );
			if ( null === $name ) {
				unset( $this->names[ $top ] );
				array_pop( $this->at['way'] );
				$code = $this->drop();
			} else {
				$code = $this->entry( ltrim( $folder . '/' . $name, '/' ), $name, $top );
			}
			if ( '' !== $code ) {
				return $code;
			}
		}
		return '';
	}

	/**
	 * Read a folder on the way, and make the one of the copy. What does not go
	 * along (any more) has no names, and none is made: each folder on the way
	 * is asked for again, as a request may have ended since, and what
	 * protects it may be new.
	 *
	 * @param string $folder Path below the folder of WordPress; '' for that one.
	 * @param int    $top    Its place on the way.
	 * @return string Code.
	 */
	private function open( $folder, $top ) {
		$disk                = AB_MCP_Own_Copy_Check::disk();
		$at                  = $this->places['root'];
		$this->names[ $top ] = array();
		$way                 = '';
		foreach ( '' === $folder ? array() : explode( '/', $folder ) as $name ) {
			$way  = ltrim( $way . '/' . $name, '/' );
			$said = in_array( $name, array( '', '.', '..' ), true ) ? array( '' ) : AB_MCP_Own_Copy_Check::entry( $way, $this->places, $this->order['name'] );
			if ( 'folder' !== $said[0] ) {
				// One above it is asked itself when its turn comes.
				$way !== $folder || $this->stays( $said[0], $way );
				return '';
			}
			$at = $said[2];
		}
		$stat  = $disk->stat( $at );
		$names = null === $stat ? array() : $disk->names( rtrim( $this->places['root'] . '/' . $folder, '/' ) );
		if ( null === $names && '' === $folder ) {
			// Its end would be the end of all.
			unset( $this->names[ $top ] );
			return 'unread';
		}
		if ( null === $stat || null === $names ) {
			$this->stays( null === $stat ? '' : 'closed', $folder );
			return '';
		}
		$this->names[ $top ] = self::order( $names, rawurldecode( $this->at['way'][ $top ] ) );
		return $this->dir->folder( $folder, $stat['mode'], rawurldecode( $this->at['part']['beside'] ?? '' ) );
	}

	/**
	 * Count what stays away, as far as it is counted, and name the first ones.
	 *
	 * @param string $kind The answer of entry() of the check.
	 * @param string $path Path below the folder of WordPress.
	 */
	private function stays( $kind, $path ) {
		if ( ! in_array( $kind, array( 'links', 'guarded', 'closed', 'installations' ), true ) ) {
			return;
		}
		++$this->at[ $kind ];
		$names = array(
			'links'   => 'linked',
			'guarded' => 'guarded_names',
		)[ $kind ] ?? '';
		if ( '' !== $names && count( $this->at[ $names ] ) < self::NAMED ) {
			$this->at[ $names ][] = rawurlencode( $path );
		}
	}

	/**
	 * The names of a folder that come after one, the next one last: first what
	 * protects it, or leads a visitor of WordPress to its wp-config.php and so
	 * to the guard of the copy (FIRST), or is shown instead of its list, then
	 * the others, by their bytes, so each call has the same order, whatever the
	 * language of the server.
	 *
	 * @param string[] $names Names.
	 * @param string   $after The name done last; '' for none.
	 * @return string[]
	 */
	private static function order( array $names, $after ) {
		$as   = static function ( $name ) {
			$low = strtolower( $name );
			return ( self::FIRST[ $low ] ?? ( 0 === strpos( $low, 'index.' ) ? '5' : '6' ) ) . $name;
		};
		$last = '' === $after ? '' : $as( $after );
		$keys = array_filter(
			array_map( $as, $names ),
			static function ( $key ) use ( $last ) {
				return strcmp( $key, $last ) > 0;
			}
		);
		rsort( $keys, SORT_STRING );
		return array_map(
			static function ( $key ) {
				return substr( $key, 1 );
			},
			$keys
		);
	}

	/**
	 * One entry of a folder, or the next piece of it.
	 *
	 * @param string $path Path below the folder of WordPress.
	 * @param string $name Its name.
	 * @param int    $top  The place of its folder on the way.
	 * @return string Code.
	 */
	private function entry( $path, $name, $top ) {
		$its  = AB_MCP_Own_Copy_Check::entry( $path, $this->places, $this->order['name'] );
		$kind = $its[0];
		$came = false;
		if ( 'file' !== $kind || rawurlencode( $path ) !== ( $this->at['part']['path'] ?? '' ) ) {
			// The large file it was in the middle of is gone, or another one comes before it by now.
			$code = $this->drop();
			if ( '' !== $code ) {
				return $code;
			}
		}
		if ( 'file' === $kind ) {
			$said             = $this->dir->take_over( $its[2], $path, $this->at['part'] );
			$this->at['part'] = $said['part'];
			if ( '' !== $said['code'] ) {
				return $said['code'];
			}
			if ( null !== $said['part'] ) {
				$this->names[ $top ][] = $name;
				return '';
			}
			$came = null !== $said['bytes'];
			if ( $came ) {
				++$this->at['files'];
				$this->at['bytes']   += $said['bytes'];
				$this->at['changed'] += $said['changed'] ? 1 : 0;
			} elseif ( null !== AB_MCP_Own_Copy_Check::disk()->stat( $its[2] ) ) {
				++$this->at['closed'];
			}
		} else {
			$this->stays( $kind, $path );
		}
		if ( ! $came && $this->needs( $path, $name, $top ) ) {
			// Nothing more of that folder, in no later request either.
			unset( $this->names[ $top ] );
			array_pop( $this->at['way'] );
			return '';
		}
		$this->at['way'][ $top ] = rawurlencode( $name );
		if ( 'folder' === $kind ) {
			$this->at['way'][] = '';
		}
		return '';
	}

	/**
	 * Whether a folder may not go on without what has this name in it: it
	 * protects the folder, is there and did not come, whatever the reason. A
	 * main folder goes on without it.
	 *
	 * @param string $path Path below the folder of WordPress.
	 * @param string $name Its name.
	 * @param int    $top  The place of its folder on the way.
	 * @return bool
	 */
	private function needs( $path, $name, $top ) {
		return $top > 0
			&& in_array( strtolower( $name ), AB_MCP_Own_Copy_Check::GUARDS, true )
			&& null !== AB_MCP_Own_Copy_Check::disk()->stat( $this->places['root'] . '/' . $path )
			&& ! AB_MCP_Own_Copy_Check::main( dirname( $path ), $this->places );
	}

	/**
	 * Remove what is there of a large file whose next piece does not come.
	 *
	 * @return string Code.
	 */
	private function drop() {
		if ( null === $this->at['part'] ) {
			return '';
		}
		$code = $this->dir->drop( $this->at['part'] );
		if ( '' === $code ) {
			$this->at['part'] = null;
		}
		return $code;
	}
}
