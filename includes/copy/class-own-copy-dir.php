<?php
/**
 * The one place that writes to the folder of a staging copy this site makes
 * of itself (AB_MCP_Own_Copy). It lies in the folder of WordPress beside the
 * files of this site, so nothing is written but below ABSPATH/<name>, and
 * only once that folder is this order's.
 *
 * THE BADGE is the wp-config.php of the copy: it names the id of the order in
 * the constant MARK. It is read as text, never run, and it is the first file
 * of the folder. MARK is also how a copy knows that it is one.
 *
 * EVERY WRITE asks, past the caches of PHP:
 *  - each time: the name is one AB_MCP_Own_Copy_Place gives, and
 *    ABSPATH/<name> is that folder itself: no link, and nothing on the way to
 *    the file is one;
 *  - before each piece of a large file, and else at least once a second
 *    (may()): this request holds the lock, and the badge is there and names
 *    this order. put() asks both each time. Only the badge itself goes into a
 *    folder that is empty, and only with the id of this order in it.
 *
 * A FILE is written beside its place and then takes it (put(), take_over()),
 * so at every moment it is there whole or not at all. Until then its name ends
 * as the one it gets, so the web server treats both alike: of a PHP file it
 * gives out what it prints, never its text. What a request that ended left
 * under such a name is removed the next time something is written to that
 * folder, but the one file an order is in the middle of.
 *
 * THE COPY GOES with clear() and finish(), and nothing else here removes what
 * is not beside its place. Right before each thing that goes, the whole way to
 * it is asked for as before a write (way()), and may() as above. A link goes
 * itself and is never followed, so nothing outside the folder does. The badge
 * goes last, and the empty folder right after it; until then a request that
 * comes knows by it what is there. What stays has a kind (KINDS): another
 * WordPress in the folder, a protected store, what PHP cannot look into, what
 * does not go.
 *
 * Every answer is a code, '' for done:
 *  - outside: not a place in the folder of a copy of this order;
 *  - lost: the lock is not this request's (any more);
 *  - folder_there (take()): something has the name already;
 *  - folder (take(), folder()): the folder cannot be made;
 *  - not_ours: the folder is not this order's;
 *  - file (put(), shut(), take_over()): the file cannot be written;
 *  - stays (finish()): something is in it, or the folder does not go.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/lifecycle/class-own-files.php';
require_once __DIR__ . '/class-own-copy-place.php';

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged -- WP_Filesystem knows no lock and may go over FTP; each refusal is a code here.

/**
 * Class AB_MCP_Own_Copy_Dir
 */
final class AB_MCP_Own_Copy_Dir {

	/** The badge, the first file of the folder. */
	const BADGE = 'wp-config.php';

	/** The constant in it that names the order. */
	const MARK = 'AB_MCP_OWN_COPY';

	/** Bytes of a file of this site one piece takes over, and holds in memory, at most. */
	const PIECE = 4194304;

	/** So often a file begins again because the one of this site changed meanwhile. */
	const AGAIN = 2;

	/** What stays of a folder that goes, in the order it is named. */
	const KINDS = array( 'site', 'store', 'unknown', 'stuck' );

	/** So many names are said of it at most. */
	const NAMES = 5;

	/** What a folder keeps until all else in it is gone: it may protect that. */
	const GUARDS = array( 'web.config', '.htaccess' );

	/** The file every page of WordPress begins with, as it leads to the badge: it goes after the folders, so that none of them answers with an error. */
	const LOADS = 'wp-load.php';

	/** @var string The id of the order. */
	private $id;

	/** @var string The name of its folder. */
	private $name;

	/** @var array<string,bool> The folders this request has looked through for what another one left. */
	private $swept = array();

	/** @var int When the lock and the badge are asked for again (hrtime()). */
	private $sure = 0;

	/** @var bool Whether the folder is one somebody gave another name (shut()). */
	private $renamed = false;

	/**
	 * @param array $order The order as it is stored (AB_MCP_Own_Copy), never
	 *                     anything a request says.
	 */
	public function __construct( array $order ) {
		$this->id   = (string) $order['id'];
		$this->name = (string) $order['name'];
	}

	/**
	 * Whether anything has the name, a link that leads nowhere too.
	 *
	 * @return bool
	 */
	public function there() {
		clearstatcache( true );
		return file_exists( ABSPATH . $this->name ) || is_link( ABSPATH . $this->name );
	}

	/**
	 * Make the folder for this order, or know again that it is made for it.
	 * Only for an order that has stored that it is about to: then an empty
	 * folder is the one an earlier try made.
	 *
	 * @return string Code.
	 */
	public function take() {
		if ( ! $this->named() ) {
			return 'outside';
		}
		if ( ! AB_MCP_Own_Copy::holds() ) {
			return 'lost';
		}
		if ( @mkdir( ABSPATH . $this->name ) ) {
			// As open as the folder it lies in, whatever the umask says.
			@chmod( ABSPATH . $this->name, fileperms( ABSPATH ) & 0777 );
		} elseif ( ! $this->there() ) {
			return 'folder';
		}
		return $this->owns() || $this->is_empty() ? '' : 'folder_there';
	}

	/**
	 * Whether the folder is this order's.
	 *
	 * @return bool
	 */
	public function owns() {
		return null !== $this->badge();
	}

	/**
	 * The text of the badge.
	 *
	 * @return string|null Null where it is missing or names another order.
	 */
	public function badge() {
		$text = $this->inside( self::BADGE ) ? @file_get_contents( $this->path( self::BADGE ) ) : false;
		return is_string( $text ) && $this->named_in( $text ) ? $text : null;
	}

	/**
	 * The folders right in that of WordPress that have the badge of this order
	 * under another name: somebody gave the copy that name, or made a second
	 * one of it. Links are not looked at.
	 *
	 * @return array<string,string>|null The beginning of the badge by the name;
	 *                                   null where the folder does not read.
	 */
	public function twins() {
		clearstatcache();
		$names = @scandir( ABSPATH );
		if ( ! is_array( $names ) ) {
			return null;
		}
		$twins = array();
		foreach ( array_diff( $names, array( '.', '..', $this->name ) ) as $name ) {
			$file = ABSPATH . $name . '/' . self::BADGE;
			$text = is_link( ABSPATH . $name ) || is_link( $file ) || ! is_file( $file ) ? '' : (string) @file_get_contents( $file, false, null, 0, 65536 );
			if ( $this->named_in( $text ) ) {
				$twins[ $name ] = $text;
			}
		}
		return $twins;
	}

	/**
	 * @param string $path Path of a folder in that of the copy.
	 * @return string|null Its whole path; null where there is none, the copy is
	 *                     not this order's, or a link is on the way to it.
	 */
	public function at( $path ) {
		return $this->owns() && $this->inside( $path, true ) && is_dir( $this->path( $path ) ) ? $this->path( $path ) : null;
	}

	/**
	 * Write the badge anew in the folder of the copy, or in one of twins():
	 * nothing but that one file, with the rights it has, and only where it
	 * names this order already.
	 *
	 * @param string $name  Name of the folder, right in that of WordPress.
	 * @param string $bytes What it holds.
	 * @return string Code.
	 */
	public function shut( $name, $bytes ) {
		$it          = new self(
			array(
				'id'   => $this->id,
				'name' => $name,
			)
		);
		$it->renamed = true;
		return $it->owns() ? $it->put( self::BADGE, $bytes, fileperms( $it->path( self::BADGE ) ) & 0777 ) : 'not_ours';
	}

	/**
	 * Write a file of the copy; one that is there goes for it.
	 *
	 * @param string $path  Its path in the folder, with / between the parts.
	 * @param string $bytes What it holds.
	 * @param int    $mode  Its rights.
	 * @return string Code.
	 */
	public function put( $path, $bytes, $mode ) {
		$badge = 0 === strcasecmp( self::BADGE, $path );
		if ( ! $this->inside( $path ) || ( $badge && ! $this->named_in( $bytes ) ) ) {
			return 'outside';
		}
		if ( ! AB_MCP_Own_Copy::holds() ) {
			return 'lost';
		}
		if ( ! $this->owns() && ! ( $badge && $this->is_empty() ) ) {
			return 'not_ours';
		}
		$this->sweep( self::above( $path ) );
		$beside = $this->beside( $path );
		$file   = self::fresh( $beside );
		if ( false === $file ) {
			return 'file';
		}
		$done = strlen( $bytes ) === @fwrite( $file, $bytes );
		$done = fclose( $file ) && $done && @chmod( $beside, $mode )
			&& self::holds_bytes( $beside, $bytes )
			&& $this->inside( $path ) && @rename( $beside, $this->path( $path ) );
		if ( ! $done ) {
			$this->remove( self::near( $path, self::last( $beside ) ) );
			return 'file';
		}
		AB_MCP_Own_Files::invalidate_opcache( $this->path( $path ) );
		return self::holds_bytes( $this->path( $path ), $bytes ) ? '' : 'file';
	}

	/**
	 * Make a folder of the copy, or go on in one that is there: it has the
	 * rights given, and its owner may always read, write and enter it. What a
	 * request that ended left in it is removed.
	 *
	 * @param string $path Its path in the folder of the copy; '' for that one
	 *                     itself, which stays as take() made it.
	 * @param int    $mode The rights of the one of this site.
	 * @param string $but  The name of the one file beside its place that stays
	 *                     (take_over()).
	 * @return string Code.
	 */
	public function folder( $path, $mode, $but = '' ) {
		$code = $this->may( false );
		if ( '' !== $code || ! $this->inside( $path, true ) ) {
			return '' === $code ? 'outside' : $code;
		}
		if ( '' !== $path ) {
			$at   = $this->path( $path );
			$mode = $mode & 0777 | 0700;
			if ( ! is_dir( $at ) && ! @mkdir( $at, 0700 ) ) {
				return 'folder';
			}
			clearstatcache();
			if ( ( fileperms( $at ) & 0777 ) !== $mode && ! @chmod( $at, $mode ) ) {
				return 'folder';
			}
		}
		$this->sweep( $path, $but );
		return '';
	}

	/**
	 * Take over a file of this site, or the next PIECE of it: its bytes, its
	 * time and its rights, and its owner may always read and write it. That
	 * one is only read. One that is there with its size and its time stays.
	 *
	 * The size of what came is compared with that of the file here, and that
	 * it kept its size and its time meanwhile; else it begins again, AGAIN
	 * times. The last time it takes as many bytes as the file had when it
	 * began, or what is left of them, and says changed where it was not still
	 * then either.
	 *
	 * part is what the next piece goes on with: path, and beside, the name
	 * until it takes its place (both in percent signs, as JSON holds nothing
	 * else), at (the bytes written), size and time (of the file here as this
	 * try began), again (how often it began again).
	 *
	 * @param string     $from Its whole path here; no link.
	 * @param string     $path Its path in the folder of the copy.
	 * @param array|null $part What the piece before gave; null for a file that
	 *                         begins.
	 * @return array{code:string,part:array|null,bytes:int|null,changed:bool}
	 *         part: null at its end. bytes: what came in all, null where the
	 *         file here does not read (any more).
	 */
	public function take_over( $from, $path, ?array $part = null ) {
		$here = self::here( $from );
		$code = $this->may( null !== $part || ( $here['size'] ?? 0 ) > self::PIECE );
		if ( '' !== $code || ! $this->inside( $path ) || 0 === strcasecmp( self::BADGE, $path ) ) {
			return self::came( '' === $code ? 'outside' : $code, $part );
		}
		$in = null === $here ? false : @fopen( $from, 'rb' );
		if ( false === $in ) {
			return self::came( null === $part ? '' : $this->drop( $part ) );
		}
		$to  = $this->path( $path );
		$its = is_file( $to ) ? stat( $to ) : null;
		if ( null !== $its && $its['size'] === $here['size'] && $its['mtime'] === $here['mtime'] && $its['nlink'] < 2 ) {
			// Also where a request ended after the last piece and before that was stored.
			fclose( $in );
			$code = null === $part ? '' : $this->drop( $part );
			$fits = ( $its['mode'] & 0777 ) === $here['rights'] || ( $this->inside( $path ) && @chmod( $to, $here['rights'] ) );
			return self::came( '' === $code && ! $fits ? 'file' : $code, null, $here['size'] );
		}
		if ( null === $part ) {
			$part = $this->begins( $path, $here, 0 );
		} elseif ( $part['again'] < self::AGAIN && ! self::still( $part, $here ) ) {
			// Under another name: what is stored of this try would fit the bytes of the next one.
			$code = $this->drop( $part );
			if ( '' !== $code ) {
				fclose( $in );
				return self::came( $code, $part );
			}
			$part = $this->begins( $path, $here, $part['again'] + 1 );
		}
		$out = $this->open( $path, $part );
		if ( is_string( $out ) ) {
			fclose( $in );
			return self::came( $out );
		}
		$want  = min( self::PIECE, $part['size'] - $part['at'] );
		$bytes = $want > 0 ? (string) stream_get_contents( $in, $want, $part['at'] ) : '';
		$got   = strlen( $bytes );
		$wrote = 0 === $got || @fwrite( $out, $bytes ) === $got;
		unset( $bytes );
		fclose( $in );
		if ( ! fclose( $out ) || ! $wrote ) {
			$this->drop( $part );
			return self::came( 'file' );
		}
		$part['at'] += $got;
		$here        = self::here( $from );
		$still       = self::still( $part, $here );
		if ( $still && $got < $want ) {
			// It says it has more, and gives none: it does not read.
			return self::came( $this->drop( $part ) );
		}
		if ( ( ! $still && $part['again'] < self::AGAIN ) || ( $got === $want && $part['at'] < $part['size'] ) ) {
			return self::came( '', $part );
		}
		return $this->place( $path, $part, null !== $its, $here['rights'] ?? 0600 )
			? self::came( '', null, $part['at'], ! $still )
			: self::came( 'file' );
	}

	/**
	 * Remove what is there of a file whose next piece will not come.
	 *
	 * @param array $part As take_over() gave it.
	 * @return string Code.
	 */
	public function drop( array $part ) {
		$code = $this->may( false );
		if ( '' === $code ) {
			$this->remove( self::near( rawurldecode( $part['path'] ), rawurldecode( $part['beside'] ) ) );
		}
		return $code;
	}

	/**
	 * Whether a folder of this site is a copy one of its orders made,
	 * whichever, or began to.
	 *
	 * @param string $dir Folder, its whole path.
	 * @return bool
	 */
	public static function marked( $dir ) {
		$file = $dir . '/' . self::BADGE;
		return is_file( $file ) && ! is_link( $file ) && 1 === preg_match( "/\ndefine\( '" . self::MARK . "', '[0-9a-f]{32}' \);\n/", (string) @file_get_contents( $file, false, null, 0, 65536 ) );
	}

	/* ------------------------------------------------------- the copy goes */

	/**
	 * Remove what is in the folder, but the badge: its files, then wp-admin,
	 * then the other folders, each after what is in it. So WordPress starts no
	 * more there, even where a server still runs the badge as it was. It always
	 * begins at the top and takes what it finds. What does not go stops nothing
	 * else.
	 *
	 * @param float $until When the time is used up (microtime( true )), after
	 *                     one thing at least.
	 * @return array{code:string,gone:int,over:bool,left:string[]} gone: how
	 *         many things went; over: the time was up before it had seen all;
	 *         left: what stays, by its kind and its path below the folder of
	 *         WordPress (<kind>:<path in percent signs>), NAMES at most.
	 */
	public function clear( $until ) {
		// Here and not above: it loads the classes of the takeover with it, which an order does without until then.
		require_once __DIR__ . '/class-own-copy-check.php';
		$said = array(
			'code'   => $this->may( true ),
			'gone'   => 0,
			'over'   => false,
			'left'   => array_fill_keys( self::KINDS, array() ),
			'until'  => $until,
			'places' => AB_MCP_Own_Copy_Check::places(),
		);
		if ( '' === $said['code'] && $this->inside( '', true ) ) {
			$names = $this->listed( '' );
			if ( null === $names ) {
				$said['left']['unknown'][] = '';
			} else {
				$this->empties( '', $names, $said );
			}
		}
		$left = array();
		foreach ( $said['left'] as $kind => $paths ) {
			foreach ( $paths as $path ) {
				$left[] = $kind . ':' . rawurlencode( rtrim( $this->name . '/' . $path, '/' ) );
			}
		}
		return array( 'left' => array_slice( $left, 0, self::NAMES ) ) + array_intersect_key( $said, array_flip( array( 'code', 'gone', 'over' ) ) );
	}

	/**
	 * Remove the badge and, right after it, the folder, once nothing else is in
	 * it. Where a request ended between the two, the folder is empty and goes.
	 * Where the folder could not go, its badge stays too.
	 *
	 * @return string Code.
	 */
	public function finish() {
		if ( ! $this->named() || ! $this->inside( '', true ) ) {
			return 'outside';
		}
		if ( ! AB_MCP_Own_Copy::holds() ) {
			return 'lost';
		}
		$at = ABSPATH . $this->name;
		if ( $this->owns() ) {
			if ( ! is_writable( ABSPATH ) || array( self::BADGE ) !== $this->listed( '' ) || ! $this->inside( self::BADGE ) || ! @unlink( $at . '/' . self::BADGE ) ) {
				return 'stays';
			}
		} elseif ( $this->is_empty() ) {
			$this->sweep( '' );
		} else {
			return 'not_ours';
		}
		return $this->inside( '', true ) && @rmdir( $at ) ? '' : 'stays';
	}

	/**
	 * Remove what is in a folder of the copy.
	 *
	 * @param string   $folder Its path in that of the copy; '' for that one.
	 * @param string[] $names  What is in it (listed()).
	 * @param array    $said   What clear() says so far.
	 * @return bool Whether nothing is left in it.
	 */
	private function empties( $folder, array $names, array &$said ) {
		$turns = array( array(), array(), array(), array() );
		foreach ( $names as $name ) {
			$path = ltrim( $folder . '/' . $name, '/' );
			$at   = $this->path( $path );
			if ( '' === $folder && 0 === strcasecmp( self::BADGE, $name ) ) {
				continue;
			}
			if ( in_array( strtolower( $name ), self::GUARDS, true ) ) {
				$turns[3][] = $path;
			} elseif ( '' === $folder && self::LOADS === $name ) {
				$turns[2][] = $path;
			} elseif ( is_link( $at ) || ! is_dir( $at ) ) {
				$turns[0][] = $path;
			} elseif ( 'wp-admin' === $path ) {
				array_unshift( $turns[1], $path );
			} else {
				$turns[1][] = $path;
			}
		}
		$all = true;
		foreach ( $turns as $n => $paths ) {
			// What protects the folder stays with what does not go.
			foreach ( $all || 3 !== $n ? $paths : array() as $path ) {
				$all          = $this->goes( $path, $said ) && $all;
				$said['over'] = $said['gone'] > 0 && microtime( true ) >= $said['until'];
				if ( '' !== $said['code'] || $said['over'] ) {
					return false;
				}
			}
		}
		return $all;
	}

	/**
	 * Remove one thing in the folder of the copy, a folder with what is in it.
	 *
	 * @param string $path Its path there.
	 * @param array  $said What clear() says so far.
	 * @return bool Whether it is gone.
	 */
	private function goes( $path, array &$said ) {
		$at     = $this->reaches( $path, $said );
		$folder = null !== $at && ! is_link( $at ) && is_dir( $at );
		if ( $folder && ( ! $this->opens( $path, $said ) || ! $this->empties( $path, (array) $this->listed( $path ), $said ) ) ) {
			return false;
		}
		// What was in it took its time.
		$at = $folder ? $this->reaches( $path, $said ) : $at;
		if ( null === $at ) {
			return false;
		}
		if ( $folder ? @rmdir( $at ) : @unlink( $at ) ) {
			++$said['gone'];
			return true;
		}
		if ( ! in_array( self::last( $path ), $this->listed( self::above( $path ) ) ?? array( self::last( $path ) ), true ) ) {
			return true;
		}
		$said['left']['stuck'][] = $path;
		return false;
	}

	/**
	 * Whether something may be removed now: this request may, and the way to it
	 * is one in the folder of the copy. What it is itself, a link too, is not
	 * asked.
	 *
	 * @param string $path Its path there.
	 * @param array  $said What clear() says so far; gets the code.
	 * @return string|null Its whole path; null for no.
	 */
	private function reaches( $path, array &$said ) {
		$said['code'] = $this->may( false );
		$at           = '' === $said['code'] ? $this->way( explode( '/', $path ) ) : null;
		if ( '' === $said['code'] && null === $at ) {
			$said['code']              = 'outside';
			$said['left']['unknown'][] = $path;
		}
		return $at;
	}

	/**
	 * Whether what is in a folder may go, asked before the first of it does.
	 * It gets the rights that takes, where it is PHP's to give them; a folder
	 * that stays has its own again.
	 *
	 * @param string $path Path of a folder, no link, that reaches() has asked for.
	 * @param array  $said What clear() says so far; gets what stays.
	 * @return bool
	 */
	private function opens( $path, array &$said ) {
		$at   = $this->path( $path );
		$mode = (int) fileperms( $at ) & 07777;
		$more = 0700 !== ( $mode & 0700 ) && @chmod( $at, $mode | 0700 );
		$kind = $this->keeps( $path, $said['places'] );
		if ( '' === $kind ) {
			return true;
		}
		if ( $more ) {
			@chmod( $at, $mode );
		}
		$said['left'][ $kind ][] = $path;
		return false;
	}

	/**
	 * Why a folder in that of the copy stays as it is:
	 *  - unknown: PHP cannot look into it;
	 *  - store: a protected store. Only AB_MCP_Protected_Store removes one, as
	 *    it knows what an open mark keeps there, and it was asked before;
	 *  - site: another WordPress. It has a core, or a wp-config.php, as its core
	 *    may lie in a folder of it, or the page that starts the core in such a
	 *    folder. None came with the copy, which leaves each of them out; but of
	 *    a plugin and a theme it takes every file, so there a name says nothing.
	 *    So is the folder that holds the store of such a WordPress beside it:
	 *    that of the copy lies beside this site.
	 *
	 * @param string $path   Path of a folder, no link.
	 * @param array  $places AB_MCP_Own_Copy_Check::places().
	 * @return string One of KINDS; '' for none.
	 */
	private function keeps( $path, array $places ) {
		$at    = $this->path( $path );
		$names = $this->listed( $path );
		if ( null === $names || false === @lstat( $at . '/.' ) ) {
			return 'unknown';
		}
		if ( 1 === preg_match( '#(?:^|/)' . AB_MCP_Protected_Store::UPLOADS_PREFIX . '[0-9a-f]{32}\z#', $path ) && in_array( AB_MCP_Protected_Store::OWNER, $names, true ) ) {
			return 'store';
		}
		if ( AB_MCP_Protected_Store::PARENT === self::last( $path ) || AB_MCP_Own_Copy_Check::other_installation( $at ) ) {
			return 'site';
		}
		$low = array_map( 'strtolower', $names );
		if ( array() === array_intersect( array( self::BADGE, 'index.php' ), $low ) || ! AB_MCP_Own_Copy_Check::left_out( $path . '/' . self::BADGE, false, $places ) ) {
			return '';
		}
		if ( in_array( self::BADGE, $low, true ) ) {
			return 'site';
		}
		if ( is_file( $at . '/index.php' ) && false !== strpos( (string) @file_get_contents( $at . '/index.php', false, null, 0, 65536 ), 'wp-blog-header.php' ) ) {
			foreach ( $names as $name ) {
				if ( ! is_link( $at . '/' . $name ) && AB_MCP_Own_Copy_Check::other_installation( $at . '/' . $name ) ) {
					return 'site';
				}
			}
		}
		return '';
	}

	/**
	 * @param string $path Path of a folder in that of the copy; '' for that one.
	 * @return string[]|null What is in it; null where it does not read.
	 */
	private function listed( $path ) {
		$names = @scandir( $this->path( $path ) );
		return is_array( $names ) ? array_values( array_diff( $names, array( '.', '..' ) ) ) : null;
	}

	/* ------------------------------------------ a file of this site, in pieces */

	/**
	 * @param string     $code    Code.
	 * @param array|null $part    What the next piece goes on with.
	 * @param int|null   $bytes   What came in all.
	 * @param bool       $changed Whether the file here was never still.
	 * @return array{code:string,part:array|null,bytes:int|null,changed:bool}
	 */
	private static function came( $code, ?array $part = null, $bytes = null, $changed = false ) {
		return compact( 'code', 'part', 'bytes', 'changed' );
	}

	/**
	 * A file of this site as it is now.
	 *
	 * @param string $from Its whole path.
	 * @return array{size:int,mtime:int,rights:int}|null Null where it is no
	 *         file (any more) or a link; rights: those of the one in the copy.
	 */
	private static function here( $from ) {
		clearstatcache();
		$stat = @lstat( $from );
		if ( ! is_array( $stat ) || 0100000 !== ( $stat['mode'] & 0170000 ) ) {
			return null;
		}
		return array(
			'size'   => $stat['size'],
			'mtime'  => $stat['mtime'],
			'rights' => $stat['mode'] & 0777 | 0600,
		);
	}

	/**
	 * A try of a file, at its first byte.
	 *
	 * @param string $path  Path in the folder of the copy.
	 * @param array  $here  here().
	 * @param int    $again How often it began again.
	 * @return array part of take_over().
	 */
	private function begins( $path, array $here, $again ) {
		return array(
			'path'   => rawurlencode( $path ),
			'beside' => rawurlencode( self::last( $this->beside( $path ) ) ),
			'at'     => 0,
			'size'   => $here['size'],
			'time'   => $here['mtime'],
			'again'  => $again,
		);
	}

	/**
	 * Whether the file here is as it was when this try began.
	 *
	 * @param array      $part part of take_over().
	 * @param array|null $here here().
	 * @return bool
	 */
	private static function still( array $part, ?array $here ) {
		return null !== $here && $part['size'] === $here['size'] && $part['time'] === $here['mtime'];
	}

	/**
	 * Open the file beside its place where the piece begins: what is behind
	 * that came from a request that ended. Where it is gone or shorter, the
	 * file begins again.
	 *
	 * @param string $path Path in the folder of the copy.
	 * @param array  $part part of take_over(); at may become 0.
	 * @return resource|string Code where it does not open.
	 */
	private function open( $path, array &$part ) {
		$near = self::near( $path, rawurldecode( $part['beside'] ) );
		if ( $this->is_not_beside( self::last( $near ) ) || ! $this->inside( $near ) ) {
			return 'outside';
		}
		if ( is_file( $this->path( $near ) ) ) {
			$file = @fopen( $this->path( $near ), 'r+b' );
			$stat = false === $file ? null : fstat( $file );
			// One that has another name too would be written there as well.
			if ( null === $stat || $stat['nlink'] > 1 ) {
				return 'file';
			}
			if ( $stat['size'] >= $part['at'] ) {
				return ftruncate( $file, $part['at'] ) && 0 === fseek( $file, $part['at'] ) ? $file : 'file';
			}
			fclose( $file );
			$this->remove( $near );
		}
		$part['at'] = 0;
		$file       = self::fresh( $this->path( $near ) );
		return false === $file ? 'file' : $file;
	}

	/**
	 * A file that is whole takes its place, with its time and its rights.
	 *
	 * @param string $path   Path in the folder of the copy.
	 * @param array  $part   part of take_over().
	 * @param bool   $there  Whether another one goes for it.
	 * @param int    $rights Its rights.
	 * @return bool Else what was written is gone.
	 */
	private function place( $path, array $part, $there, $rights ) {
		$near   = self::near( $path, rawurldecode( $part['beside'] ) );
		$beside = $this->path( $near );
		clearstatcache();
		$done = @filesize( $beside ) === $part['at'] && $this->inside( $near ) && $this->inside( $path )
			&& @chmod( $beside, $rights ) && @touch( $beside, $part['time'] ) && @rename( $beside, $this->path( $path ) );
		if ( ! $done ) {
			$this->remove( $near );
			return false;
		}
		if ( $there ) {
			AB_MCP_Own_Files::invalidate_opcache( $this->path( $path ) );
		}
		return true;
	}

	/* --------------------------------------------- where it is, read only */

	/**
	 * Whether this request may write to the folder: it holds the lock, and the
	 * badge names this order. Asked anew where the last answer is a second old.
	 *
	 * @param bool $now Whether it is asked anew in any case.
	 * @return string Code.
	 */
	private function may( $now ) {
		if ( ! $this->named() ) {
			return 'outside';
		}
		if ( $now || hrtime( true ) >= $this->sure ) {
			$this->sure = 0;
			if ( ! AB_MCP_Own_Copy::holds() ) {
				return 'lost';
			}
			if ( ! $this->owns() ) {
				return 'not_ours';
			}
			$this->sure = hrtime( true ) + 1000000000;
		}
		return '';
	}

	/**
	 * Whether the id and the name are those of an order.
	 *
	 * @return bool
	 */
	private function named() {
		return 1 === preg_match( '/^[0-9a-f]{32}\z/', $this->id ) && 1 === preg_match( $this->renamed ? '#^(?!\.\.?\z)[^/\\\\\0]+\z#' : AB_MCP_Own_Copy_Place::NAME, $this->name );
	}

	/**
	 * Whether a path is a place for a file in the folder of the copy, now: the
	 * folder is there, right in that of WordPress, and so is every folder on
	 * the way; none of them is a link, nor is what has the place.
	 *
	 * @param string $path   Path in the folder.
	 * @param bool   $folder Whether it is a place for a folder; '' is then the
	 *                       folder of the copy itself.
	 * @return bool
	 */
	private function inside( $path, $folder = false ) {
		$at = false === strpos( $path, '\\' ) ? $this->way( $folder && '' === $path ? array() : explode( '/', $path ) ) : null;
		return null !== $at && ! is_link( $at ) && ( $folder || ! is_dir( $at ) );
	}

	/**
	 * The way to a path in the folder of the copy, as it is now: the folder is
	 * there, right in that of WordPress, and so is every folder on the way, and
	 * none of them is a link. What lies at its end is not asked.
	 *
	 * @param string[] $parts The parts of the path; none for the folder itself.
	 * @return string|null The whole path; null where it is no such way.
	 */
	private function way( array $parts ) {
		clearstatcache( true );
		$root = realpath( ABSPATH );
		if ( ! $this->named() || false === $root || rtrim( $root, '/\\' ) . DIRECTORY_SEPARATOR . $this->name !== realpath( ABSPATH . $this->name ) ) {
			return null;
		}
		$at = ABSPATH . $this->name;
		foreach ( $parts as $part ) {
			if ( is_link( $at ) || ! is_dir( $at ) || in_array( $part, array( '', '.', '..' ), true ) || false !== strpos( $part, "\0" ) ) {
				return null;
			}
			$at .= '/' . $part;
		}
		return $at;
	}

	/**
	 * Whether the folder holds nothing, but for what this order left there
	 * under the name of a file beside its place.
	 *
	 * @return bool
	 */
	private function is_empty() {
		$names = $this->inside( self::BADGE ) ? @scandir( ABSPATH . $this->name ) : false;
		return is_array( $names ) && array() === array_filter( array_diff( $names, array( '.', '..' ) ), array( $this, 'is_not_beside' ) );
	}

	/**
	 * Whether a text has the line of the badge with the id of this order.
	 * Inside a value it could not stand: var_export() puts a stroke before
	 * each quote.
	 *
	 * @param string $text Text of a wp-config.php.
	 * @return bool
	 */
	private function named_in( $text ) {
		return false !== strpos( $text, "\ndefine( '" . self::MARK . "', '" . $this->id . "' );\n" );
	}

	/**
	 * @param string $path Path in the folder.
	 * @return string The whole path.
	 */
	private function path( $path ) {
		return ABSPATH . $this->name . '/' . $path;
	}

	/**
	 * @param string $path  A whole path.
	 * @param string $bytes Bytes.
	 * @return bool Whether the file holds exactly these.
	 */
	private static function holds_bytes( $path, $bytes ) {
		return @file_get_contents( $path ) === $bytes;
	}

	/* ------------------------------------------- the name beside its place */

	/**
	 * A name beside the place of a file: with the order, by chance, and with
	 * the same end, but one no server knows and a name has no room for.
	 *
	 * @param string $path Path in the folder.
	 * @return string The whole path.
	 */
	private function beside( $path ) {
		$end = pathinfo( $path, PATHINFO_EXTENSION );
		return dirname( $this->path( $path ) ) . '/.ab-mcp-' . $this->id . '-' . bin2hex( random_bytes( 16 ) ) . ( '' === $end || strlen( $end ) > 32 ? '' : '.' . $end );
	}

	/**
	 * @param string $path Path in the folder.
	 * @return string The one of the folder it lies in; '' for that of the copy.
	 */
	private static function above( $path ) {
		return (string) substr( $path, 0, (int) strrpos( $path, '/' ) );
	}

	/**
	 * @param string $path A path.
	 * @return string The name it ends with.
	 */
	private static function last( $path ) {
		return substr( $path, (int) strrpos( '/' . $path, '/' ) );
	}

	/**
	 * @param string $path Path in the folder.
	 * @param string $name A name.
	 * @return string The path of that name in the same folder.
	 */
	private static function near( $path, $name ) {
		return ltrim( self::above( $path ) . '/' . $name, '/' );
	}

	/**
	 * Make a file beside its place. Nobody else reads it before it has the
	 * rights it gets, from its first moment on.
	 *
	 * @param string $beside The whole path.
	 * @return resource|false
	 */
	private static function fresh( $beside ) {
		$mask = umask( 0177 );
		$file = @fopen( $beside, 'xb' );
		umask( $mask );
		return $file;
	}

	/**
	 * @param string $name Name in a folder of the copy.
	 * @return bool Whether it is none that beside() gives for this order.
	 */
	private function is_not_beside( $name ) {
		return 1 !== preg_match( '/^\.ab-mcp-' . $this->id . '-[0-9a-f]{32}(?:\.|\z)/', $name );
	}

	/**
	 * Remove a file beside its place, where its name is one of beside().
	 *
	 * @param string $near Path in the folder.
	 */
	private function remove( $near ) {
		if ( ! $this->is_not_beside( self::last( $near ) ) && $this->inside( $near ) ) {
			@unlink( $this->path( $near ) );
		}
	}

	/**
	 * Remove what a request that ended left beside a place in this folder;
	 * once in a request, as no other works at the same time.
	 *
	 * @param string $folder Path of a folder inside() has looked at; '' for
	 *                       that of the copy.
	 * @param string $but    The one name that stays.
	 */
	private function sweep( $folder, $but = '' ) {
		if ( isset( $this->swept[ $folder ] ) ) {
			return;
		}
		$this->swept[ $folder ] = true;
		foreach ( (array) @scandir( $this->path( $folder ) ) as $name ) {
			if ( is_string( $name ) && $but !== $name && ! $this->is_not_beside( $name ) ) {
				$this->remove( ltrim( $folder . '/' . $name, '/' ) );
			}
		}
	}
}
