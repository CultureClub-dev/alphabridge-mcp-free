<?php
/**
 * The state of this site a staging copy began from («klick-anfangsstand»):
 * «Make a staging copy» notes it before it gives the copy its secret
 * (AB_MCP_Sync_Copy::prepare()), so every copy that reports with that secret
 * was made after it. The first fetching then knows of each object what it was
 * when both sites were one: only the copy changed it, only this site did, or
 * both (AB_MCP_Sync_Pickup, stage pairs). Without it, work done on the copy
 * before the first fetching has no common base, and nothing of it goes live.
 *
 * What it keeps, per object: its kind, subtype, language and ref (number or
 * key), the hash and the canon of its canonical form, of a post or an image
 * the time of its last save; of a type others name
 * by its name (NAMED) the SHA-256 of its identity, of a widget area the ids
 * of its widgets. Never a content, a name or a title; of an object whose name
 * is the name of a credential only the SHA-256 of its ref, as in the
 * inventory (B9).
 *
 * And of the code (units()): of each plugin, each theme and the theme that
 * runs its kind, its name and the hash of each part a pair has
 * (AB_MCP_Sync_Decision::part_hash()); never a path or a version, and a name
 * a credential holds by its SHA-256, as in the environment.
 *
 * How it is read. With the inventory of this site and the one reader of its
 * parts (AB_MCP_Sync_Proposal::read_on()), step by step, as a report reads
 * it: into a group of the area reports (LABEL), up to BUDGET seconds a call;
 * the row OPTION_TAKING holds where it stands, so the next call goes on.
 * Then the units, one after the other (units_read()), in at most UNIT_CALLS
 * calls with a mark of their own: where they take longer, or a call that read
 * them did not come to its end, the state holds without them.
 * Read to its end, the lines go short into a group of the area base of the
 * protected store, which keeps them past a day (AB_MCP_Protected_Store::KEEP),
 * and the group of the reading goes.
 *
 * For whom it holds. The secret of the click names its group. Only where a
 * copy reported with that secret, the row OPTION binds it to the source of
 * that copy (bind()); a copy connected with a pairing code has none, and the
 * next click takes it from the copy that stands only once the new copy
 * reported. Used up by the stage pairs of the first fetching (used()): no
 * pair comes of it after that. It stays as long as that copy stands, for what
 * gets no pair: only its time says whether a person changed on the copy what a
 * click may not read (locked()), and only its hash which site changed a setting
 * no click takes along (as_began()); and once more for what gets its pair
 * after all, as what gives it one came later (late()).
 *
 * Nothing here is refused to the person: where this site has no protected
 * store, or its reading stops at the same place TRIES times, the copy is
 * prepared without it (without()) and is then as one made without the button.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Sync_Start
 */
final class AB_MCP_Sync_Start {

	/** The format of its files, and of those of the reading. */
	const FORMAT = 'ab-sync-start/1';

	/** The label of both groups. */
	const LABEL = 'start';

	/** Where the noting of a person stands: gid (the group it reads into), user_id, origin (hex), at, objects, parts (kept so far), base ('' until it is whole), from (the parts the last call began with), tries (the calls that began there), code ('' or that of the last refusal), and once the inventory is whole units (units_read()). */
	const OPTION_TAKING = 'ab_mcp_sync_start_taking';

	/** The state the staging copy of the pair began from: gid, source_id; once it is used up (used()), its group as dates instead of gid, and what was removed on the copy before its first fetching (removed), and the kinds late() is done with (late), and what the copy had of settings() as it arrived (arrived: the SHA-256 of kind and ref => the hash). With either told: what the click may not read and was named, with the time this site had last saved it then (locked_now()). */
	const OPTION = 'ab_mcp_sync_start';

	/** One request at a time reads. */
	const OPTION_LOCK = 'ab_mcp_sync_start_lock';

	/** Seconds of the lock; longer than one request may take. */
	const LOCK_TTL = 90;

	/** Seconds one request reads before the page says that it goes on. */
	const BUDGET = 20;

	/** Seconds of one step at most, so its part is kept early. */
	const STEP = 5;

	/** Calls that begin at the same place at most: the click and three times «Go on». */
	const TRIES = 4;

	/** Calls that read the plugins and themes at most, up to BUDGET seconds each. */
	const UNIT_CALLS = 3;

	/** The types others name by their name and theme, not by their number: one of another name or theme is another object (the additional CSS has the name of its theme as its ref). */
	const NAMED = array( 'wp_template', 'wp_template_part', 'wp_global_styles' );

	/** The contents a person removes on a site, by pair kind and their subtypes (null: each): what removed() tells of, and nothing else. */
	const CONTENTS = array(
		'post'       => array( 'page', 'post', 'wpcf7_contact_form', 'wpforms', 'popup' ),
		'attachment' => null,
		'menu'       => null,
		'menu_item'  => null,
	);

	/** The first word of the line of a bundle of translations in a state (translations()). */
	const TEXTS = 'texts';

	/** The clock of the budget; a callable returning seconds, null for microtime(). Set by tests only. */
	public static $clock = null;

	/**
	 * Note the state of this site, or go on with it, for BUDGET seconds.
	 *
	 * @param int    $user_id Who prepares the copy.
	 * @param string $origin  This site (AB_MCP_Sync_Copy::own()).
	 * @param bool   $anew    A new click on the button: from the start.
	 * @return array{gid:string,done:bool}|WP_Error gid: its group once it is whole, else ''.
	 */
	public static function take( $user_id, $origin, $anew ) {
		self::load();
		$lock = AB_MCP_Sync_Order::lock( self::OPTION_LOCK, self::LOCK_TTL );
		if ( null === $lock ) {
			// Another tab reads: this one looks again.
			return array(
				'gid'  => '',
				'done' => false,
			);
		}
		try {
			$row = $anew ? null : self::taking( $user_id, $origin );
			if ( null === $row ) {
				self::leave();
				$gid = AB_MCP_Protected_Store::open( 'reports', array( 'label' => self::LABEL ) );
				if ( is_wp_error( $gid ) ) {
					return $gid;
				}
				$row = array(
					'gid'     => $gid,
					'user_id' => (int) $user_id,
					'origin'  => bin2hex( $origin ),
					'at'      => time(),
					'objects' => 0,
					'parts'   => 0,
					'base'    => '',
					'from'    => -1,
					'tries'   => 0,
					'code'    => '',
				);
			}
			if ( '' !== $row['base'] ) {
				// Whole already; only the secret was not stored yet.
				return array(
					'gid'  => $row['base'],
					'done' => true,
				);
			}
			// By the parts kept, not the objects read: the index of a very large site takes parts of its own first.
			$row['tries'] = self::at( $row ) === $row['from'] ? $row['tries'] + 1 : 1;
			$row['from']  = self::at( $row );
			self::note( $row );
			$stuck = new WP_Error( 'ab_mcp_sync_start_stuck' );
			if ( $row['tries'] > self::TRIES ) {
				return $stuck;
			}
			$done = self::read( $row );
			if ( is_wp_error( $done ) ) {
				$row['code'] = (string) $done->get_error_code();
				self::note( $row );
				return self::at( $row ) === $row['from'] && self::TRIES === $row['tries'] ? $stuck : $done;
			}
			return array(
				'gid'  => $row['base'],
				'done' => $done,
			);
		} finally {
			AB_MCP_Sync_Order::unlock( self::OPTION_LOCK, $lock );
		}
	}

	/**
	 * How far a noting is: the parts of the inventory kept, and the calls that
	 * read units after it. A call that begins where the one before did came no
	 * further, and the page goes on by itself only while this moves.
	 *
	 * @param array $row The row of OPTION_TAKING.
	 * @return int
	 */
	public static function at( array $row ) {
		return (int) $row['parts'] + (int) ( $row['units']['calls'] ?? 0 );
	}

	/**
	 * The parts of the inventory of this site until it is read to its end or
	 * the time of this request is over; then the units (units_read()), then
	 * the short lines (keep()).
	 *
	 * @param array $row The row of OPTION_TAKING (changed).
	 * @return bool|WP_Error Whether it is whole.
	 */
	private static function read( array &$row ) {
		$until = self::now() + self::BUDGET;
		$again = new WP_Error( 'ab_mcp_sync_start_again' );
		$files = AB_MCP_Protected_Store::files( 'reports', $row['gid'] );
		$parts = is_wp_error( $files ) ? $files : AB_MCP_Sync_Proposal::parts( $row['gid'], $files, self::FORMAT, $again );
		if ( is_wp_error( $parts ) ) {
			return $parts;
		}
		$found = array(
			'gid'    => $row['gid'],
			'parts'  => $parts,
			'alone'  => true,
			'budget' => self::STEP,
		);
		while ( array() === $found['parts'] || null !== end( $found['parts'] )['cursor'] ) {
			if ( self::now() >= $until ) {
				return false;
			}
			$found = AB_MCP_Sync_Proposal::read_on( $found, self::FORMAT, $again );
			if ( is_wp_error( $found ) ) {
				return $found;
			}
			$row['objects'] = (int) array_sum( array_column( $found['parts'], 'objects' ) );
			$row['parts']   = count( $found['parts'] );
			$row['code']    = '';
			self::note( $row );
		}
		if ( ! isset( $row['units'] ) ) {
			$row['units'] = array(
				'at'    => null,
				'lines' => array(),
				'calls' => 0,
				'open'  => false,
				'done'  => false,
			);
			self::note( $row );
			if ( $until - self::now() < self::BUDGET - self::STEP ) {
				// The inventory took of this call what one large plugin may need: the units begin with the next.
				return false;
			}
		}
		if ( ! self::units_read( $row, $until ) ) {
			return false;
		}
		$gid = self::keep( $found, $again, $row['units']['lines'] );
		if ( is_wp_error( $gid ) ) {
			return $gid;
		}
		$row['base'] = $gid;
		self::note( $row );
		AB_MCP_Protected_Store::remove( 'reports', $row['gid'] );
		return true;
	}

	/**
	 * The units of this site until all are read or the time of this request is
	 * over, short (short_unit()), in the row: at (where the reading stands,
	 * AB_MCP_Sync_Env::began()), lines, calls, open (a call reads them now)
	 * and done. Where the call before did not come to its end, or UNIT_CALLS
	 * did not reach, they are done with what whole() leaves: never half of a
	 * kind, and the copy is prepared all the same.
	 *
	 * @param array $row   The row of OPTION_TAKING, with units (changed).
	 * @param float $until Until when.
	 * @return bool Whether they are done.
	 */
	private static function units_read( array &$row, $until ) {
		$is = $row['units'];
		if ( $is['done'] ) {
			return true;
		}
		if ( $is['open'] || $is['calls'] >= self::UNIT_CALLS ) {
			$row['units'] = array( 'lines' => self::whole( $is['lines'], (int) ( $is['at']['step'] ?? 0 ) ), 'open' => false, 'done' => true ) + $is;
			self::note( $row );
			return true;
		}
		++$is['calls'];
		$row['units'] = array( 'open' => true ) + $is;
		self::note( $row );
		// Only the first unit of a call has all of its time; one that did not end after others begins the next call.
		$own = $until - self::now();
		do {
			$from  = $is['at'];
			$loose = 'upload' === ( AB_MCP_Sync_Env::BEGAN[ $from['step'] ?? 0 ] ?? '' );
			if ( $loose && null === $own && $until - self::now() < self::BUDGET / 2 && $is['calls'] < self::UNIT_CALLS ) {
				// The list of the files of the media library, read before them, may need the half of a call: with the next one.
				break;
			}
			$read = AB_MCP_Sync_Env::began( $from, min( $loose ? self::BUDGET : self::STEP, max( 0, $until - self::now() ) ), $own );
			$own  = null;
			foreach ( $read['lines'] as $line ) {
				$is['lines'][] = self::short_unit( $line );
			}
			$is['at']     = $read['at'];
			$is['done']   = null === $read['at'];
			$row['units'] = array( 'open' => ! $is['done'] ) + $is;
			self::note( $row );
		} while ( ! $is['done'] && $from !== $is['at'] && self::now() < $until );
		$is['lines']  = array_values( array_filter( $is['lines'] ) );
		$is['lines']  = $is['done'] ? self::whole( $is['lines'], count( AB_MCP_Sync_Env::BEGAN ) ) : $is['lines'];
		$is['open']   = false;
		$row['units'] = $is;
		self::note( $row );
		return $is['done'];
	}

	/**
	 * The units the state keeps: those of the kinds read to their end, and a
	 * line that names these kinds (units, the kinds). None where the plugins,
	 * the themes, the translations and the theme that runs are not among
	 * them; where only the fonts or the uploads did not come to their end,
	 * these alone go without a line.
	 *
	 * @param string[] $lines short_unit() of each unit read.
	 * @param int      $step  The first kind of AB_MCP_Sync_Env::BEGAN not read to its end.
	 * @return string[]
	 */
	private static function whole( array $lines, $step ) {
		$kinds = array_slice( AB_MCP_Sync_Env::BEGAN, 0, $step );
		if ( ! in_array( 'theme_choice', $kinds, true ) ) {
			return array();
		}
		$lines   = array_values( array_filter( $lines, static fn( $line ): bool => in_array( json_decode( (string) $line, true )[1] ?? null, $kinds, true ) ) );
		$lines[] = AB_MCP_Sync_Canon::encode( array( 'units', $kinds ) );
		return $lines;
	}

	/**
	 * A unit as the state keeps it: unit, kind, name, the hash of each part
	 * read whole (part => SHA-256), the form of these hashes (unit_form()).
	 *
	 * @param array $line A line of AB_MCP_Sync_Env::began().
	 * @return string '' for AlphaBridge itself, for a folder that could not be listed and for a file of the uploads not read whole.
	 */
	private static function short_unit( array $line ) {
		if ( ! empty( $line['own'] ) || 'root' === ( $line['form'] ?? null ) ) {
			return '';
		}
		$parts = array();
		foreach ( AB_MCP_Sync_Pairs::PARTS[ $line['env'] ] as $part ) {
			$hash = 'files' === $part && empty( $line['complete'] ) ? null : AB_MCP_Sync_Decision::part_hash( $line['env'], $part, $line );
			if ( null !== $hash ) {
				$parts[ $part ] = $hash;
			}
		}
		if ( 'upload' === $line['env'] && array() === $parts ) {
			return '';
		}
		return AB_MCP_Sync_Canon::encode( array( 'unit', (string) $line['env'], (string) $line['ref'], $parts, self::unit_form() ) );
	}

	/**
	 * The versions the hashes of units are made with: one of another version is no base.
	 *
	 * @return string
	 */
	private static function unit_form() {
		return AB_MCP_Sync_File_Manifest::FORMAT . ' ' . AB_MCP_Sync_Canon::VERSION;
	}

	/**
	 * The lines of the reading, short, in a group of the area base: files of
	 * lines, then the head that says how many there are; a group without its
	 * head is none.
	 *
	 * @param array    $found The group of the reading, read to its end.
	 * @param WP_Error $again The refusal where its files are not as one call after the other wrote them.
	 * @param string[] $units The units (short_unit()).
	 * @return string|WP_Error The group.
	 */
	private static function keep( array $found, WP_Error $again, array $units ) {
		$live = AB_MCP_Sync_Proposal::live( $found, $again );
		if ( is_wp_error( $live ) ) {
			return $live;
		}
		$files = array( '' );
		foreach ( array_merge( $live['lines'], $units ) as $line ) {
			$one = is_string( $line ) ? $line : self::short( $line );
			if ( '' === $one ) {
				continue;
			}
			if ( strlen( end( $files ) ) + strlen( $one ) >= AB_MCP_Sync_Proposal::SLICE ) {
				$files[] = '';
			}
			$files[ count( $files ) - 1 ] .= $one . "\n";
		}
		$head = AB_MCP_Sync_Canon::encode(
			array(
				'b9'     => array_map( 'strval', array_keys( $live['b9_refs'] ) ),
				'files'  => count( $files ),
				'format' => self::FORMAT,
			)
		);
		unset( $live );
		$gid = AB_MCP_Protected_Store::open( 'base', array( 'label' => self::LABEL ) );
		if ( is_wp_error( $gid ) ) {
			return $gid;
		}
		foreach ( array_merge( $files, array( $head ) ) as $i => $text ) {
			$last = count( $files ) === $i;
			$put  = AB_MCP_Protected_Store::put( 'base', $gid, AB_MCP_Sync_Proposal::name( $last ? 'h' : 'd', $last ? null : $i + 1, hash( 'sha256', $text ) ), $text );
			if ( is_wp_error( $put ) ) {
				AB_MCP_Protected_Store::remove( 'base', $gid );
				return $put;
			}
		}
		return $gid;
	}

	/**
	 * One object as the state keeps it: kind, subtype, ref, hash (null where
	 * its form was not read whole), canon, language, the SHA-256 of its
	 * identity (NAMED only, else null), the ids of its widgets (a widget
	 * area, else null), the time of its last save (a post or an image, also
	 * one a click may not read; else null), and of a popup the word that it was
	 * read as one (AB_MCP_Sync_Popups::WORD); a held one (a credential) by its kind and the
	 * SHA-256 of its ref, as the inventory reduced it.
	 *
	 * @param array $line A line of the inventory (AB_MCP_Sync_Export::line()).
	 * @return string '' for an auto-draft, which no person made, and for what
	 *                was in the trash already: restored on the copy it is new
	 *                there, and only what went from this site since counts as
	 *                deleted here.
	 */
	private static function short( array $line ) {
		if ( in_array( $line['post_status'] ?? '', array( 'auto-draft', 'trash' ), true ) ) {
			return '';
		}
		if ( isset( $line['held'] ) || ! isset( $line['ref'] ) ) {
			return AB_MCP_Sync_Canon::encode( array( (string) $line['kind'], null, (string) ( $line['ref_sha256'] ?? '' ) ) );
		}
		if ( AB_MCP_Sync_Translations::KIND === ( $line['kind'] ?? null ) ) {
			// Each text by itself: a bundle both sites changed since still tells which of them changed it.
			return empty( $line['complete'] ) || ! is_string( $line['texts'] ?? null ) ? '' : AB_MCP_Sync_Canon::encode( array( self::TEXTS, AB_MCP_Sync_Post_Writer::bytes( $line['ref'] ), $line['texts'], (string) ( $line['canon'] ?? '' ) ) );
		}
		$is = self::is( $line );
		return AB_MCP_Sync_Canon::encode(
			array_merge( array(
				$is['kind'],
				$is['subtype'],
				AB_MCP_Sync_Post_Writer::bytes( $line['ref'] ),
				! empty( $line['complete'] ) && is_string( $line['hash'] ?? null ) ? $line['hash'] : null,
				(string) ( $line['canon'] ?? '' ),
				$is['language'],
				$is['name'],
				is_array( $line['instances'] ?? null ) ? array_values( $line['instances'] ) : null,
				$line['modified'] ?? null,
			), AB_MCP_Sync_Popups::is( $is['subtype'] ) ? array( AB_MCP_Sync_Popups::WORD ) : array() )
		);
	}

	/**
	 * What an object is, beside its ref: the same on both sites and in the
	 * state, or it is another object that has the ref now.
	 *
	 * @param array $line A line of an inventory.
	 * @return array{kind:string,subtype:string,language:string,name:string|null}
	 */
	public static function is( array $line ) {
		$identity = is_array( $line['identity'] ?? null ) ? $line['identity'] : array();
		$subtype  = (string) ( $identity['post_type'] ?? ( $identity['taxonomy'] ?? '' ) );
		return array(
			'kind'     => (string) ( $line['kind'] ?? '' ),
			'subtype'  => $subtype,
			'language' => (string) ( $identity['language'] ?? '' ),
			'name'     => in_array( $subtype, self::NAMED, true ) ? self::name( $identity ) : null,
		);
	}

	/**
	 * The name of a post by its identity, its type, its address, its theme and
	 * its language, as one hash: the one place that makes it.
	 *
	 * @param array $identity The identity of a line.
	 * @return string SHA-256.
	 */
	public static function name( array $identity ) {
		return hash( 'sha256', AB_MCP_Sync_Canon::encode( $identity ) );
	}

	/**
	 * The objects among which the name of one of AB_MCP_Sync_Pairs::RENEWS is its
	 * own, by kind and, of a post, its type.
	 *
	 * @param array $line A line of an inventory.
	 * @return string kind NUL type; '' for an object of no such kind.
	 */
	public static function among( array $line ) {
		$is = self::is( $line );
		return AB_MCP_Sync_Pairs::renews( $is['kind'], $is['subtype'] ) ? $is['kind'] . "\0" . ( 'post' === $is['kind'] ? $is['subtype'] : '' ) : '';
	}

	/**
	 * The name one of them is known by there: of a menu its slug, of a post
	 * name().
	 *
	 * @param array $line A line of an inventory.
	 * @return string|null Null where the line does not tell it.
	 */
	public static function known_as( array $line ) {
		$post = 'post' === ( $line['kind'] ?? null );
		$name = $line['identity'][ $post ? 'post_name' : 'slug' ] ?? null;
		if ( ! is_string( $name ) || '' === $name || ( $post && ( ! is_string( $line['identity']['theme'] ?? null ) || '?' === ( $line['identity']['language'] ?? '' ) ) ) ) {
			return null;
		}
		return $post ? self::name( $line['identity'] ) : $name;
	}

	/**
	 * The names (known_as()) of what a site has now of these, outside its trash,
	 * by among() and number: whether one of them took the place of another is
	 * asked of all of them. One held for a credential tells neither its type nor
	 * its name, so it stands among each type of its kind.
	 *
	 * @param array[] $lines The lines of the site.
	 * @return array<string,array<int|string,string|null>>
	 */
	public static function names_now( array $lines ) {
		$all = array();
		foreach ( AB_MCP_Sync_Pairs::RENEWS as $kind => $types ) {
			foreach ( $types ?? array( '' ) as $type ) {
				$all[ $kind ][] = $kind . "\0" . $type;
			}
		}
		$out = array();
		foreach ( $lines as $line ) {
			$held = isset( $line['held'] );
			foreach ( $held ? $all[ $line['kind'] ?? '' ] ?? array() : array( self::among( $line ) ) as $of ) {
				if ( '' !== $of && 'trash' !== ( $line['post_status'] ?? '' ) ) {
					$out[ $of ][ (string) ( $line['ref'] ?? 'sha:' . ( $line['ref_sha256'] ?? '' ) ) ] = $held ? null : self::known_as( $line );
				}
			}
		}
		return $out;
	}

	/**
	 * The name (name()) a post had before it went into the trash of its site or
	 * was deleted there: as the note of the copy tells it (AB_MCP_Sync_Gone::
	 * lines()), of a menu the SHA-256 of its slug; of a post that lies in the
	 * trash by the address it had, before the ending WordPress gives it there. The
	 * one place that says it.
	 *
	 * @param array $line A line of an inventory.
	 * @return string|null Null for a menu without its note, and for a term.
	 */
	public static function name_before( array $line ) {
		$identity = is_array( $line['identity'] ?? null ) ? $line['identity'] : array();
		$says     = $identity['slug'] ?? $identity['post_name'] ?? null;
		if ( is_string( $says ) && 1 === preg_match( '/^[0-9]+ ([0-9a-f]{64}) __trashed\z/', $says, $was ) ) {
			return $was[1];
		}
		return is_string( $says ) && isset( $identity['post_name'] ) ? self::name( array( 'post_name' => self::address_before( $says ) ) + $identity ) : null;
	}

	/**
	 * The address a post had before it went into the trash, without the ending
	 * WordPress gives it there.
	 *
	 * @param string $slug Its address now.
	 * @return string
	 */
	public static function address_before( $slug ) {
		return (string) preg_replace( '/__trashed(-[0-9]+)?\z/', '', (string) $slug );
	}

	/**
	 * Where the noting of this person stands at this address; null for none,
	 * for one of another person or of another address (a copy carries the row
	 * along), and for one whose group is past its day.
	 *
	 * @param int    $user_id The person.
	 * @param string $origin  This site.
	 * @return array{gid:string,user_id:int,origin:string,at:int,objects:int,parts:int,base:string,from:int,tries:int,code:string}|null
	 */
	public static function taking( $user_id, $origin ) {
		$row = self::row( self::OPTION_TAKING );
		if ( ! isset( $row['gid'], $row['user_id'], $row['origin'], $row['at'], $row['objects'], $row['parts'], $row['base'], $row['from'], $row['tries'], $row['code'] ) ) {
			return null;
		}
		return (int) $user_id === $row['user_id'] && AB_MCP_Sync_Copy::is_origin( (string) $origin, $row ) && time() - (int) $row['at'] < AB_MCP_Protected_Store::KEEP['reports'] ? $row : null;
	}

	/**
	 * Whether the copy is prepared all the same where its state could not be
	 * noted: this site has no protected store or the store takes nothing, or
	 * the reading stopped at the same place TRIES times (the one place that
	 * decides it). Everything else is a stop: the person goes on with one
	 * click.
	 *
	 * @param WP_Error $why What take() refused with.
	 * @return bool
	 */
	public static function without( WP_Error $why ) {
		$code = (string) $why->get_error_code();
		return 'ab_mcp_sync_start_stuck' === $code || 0 === strpos( $code, 'ab_mcp_store_' );
	}

	/**
	 * The noting ends: its row goes, and what it read, also what one read
	 * whose row went without it (AB_MCP_Sync_Copy::withdraw()); a site has
	 * one noting at a time. The group of the state itself is that of the
	 * secret now, or nobody's (clean()).
	 */
	public static function leave() {
		$groups = AB_MCP_Protected_Store::groups( 'reports' );
		foreach ( is_wp_error( $groups ) ? array() : $groups as $group ) {
			if ( self::LABEL === $group['label'] ) {
				AB_MCP_Protected_Store::remove( 'reports', $group['gid'] );
			}
		}
		delete_option( self::OPTION_TAKING );
	}

	/**
	 * A copy reported with the secret that names $gid: that state is the one
	 * it began from. '' where the click noted none: then the one of the copy
	 * before holds for nobody. One row, and nothing in the protected store:
	 * the copy waits for its answer, and a store that checks itself first may
	 * take longer than it waits (it would throw the key away this site just
	 * confirmed). What nobody names any more goes with the next preparation
	 * and with used() (clean()). A row that names this copy already stays: its
	 * report came again. It is never that of a copy made since, though it may
	 * be of the same address: every report brings a source made for it alone
	 * (AB_MCP_Sync_Key::draft()).
	 *
	 * @param string $gid       The group, or ''.
	 * @param string $source_id The source of the copy.
	 * @return bool Whether the row reads back so.
	 */
	public static function bind( $gid, $source_id ) {
		$bound = self::row( self::OPTION );
		if ( null !== $bound && $source_id === ( $bound['source_id'] ?? null ) ) {
			return true;
		}
		if ( '' === $gid ) {
			delete_option( self::OPTION );
		} else {
			update_option(
				self::OPTION,
				array(
					'gid'       => (string) $gid,
					'source_id' => (string) $source_id,
				),
				false
			);
		}
		$bound = self::row( self::OPTION );
		return null !== $bound && ( '' === $gid ? array() === $bound : $source_id === ( $bound['source_id'] ?? null ) );
	}

	/**
	 * Remove the states nobody names any more: every group of the area but
	 * that of the copy that stands, that of the secret now waiting and that of
	 * a noting not left yet. Where one of the three does not read, none goes:
	 * not read is not nobody's.
	 */
	public static function clean() {
		$bound  = self::row( self::OPTION );
		$taking = self::row( self::OPTION_TAKING );
		$waits  = AB_MCP_Sync_Copy::waiting_start();
		if ( null === $bound || null === $taking || null === $waits ) {
			return;
		}
		$kept   = array( $bound['gid'] ?? $bound['dates'] ?? '', $taking['base'] ?? '', $waits );
		$groups = AB_MCP_Protected_Store::groups( 'base' );
		foreach ( is_wp_error( $groups ) ? array() : $groups as $group ) {
			if ( ! in_array( $group['gid'], $kept, true ) ) {
				AB_MCP_Protected_Store::remove( 'base', $group['gid'] );
			}
		}
	}

	/**
	 * The group of the state of the copy with this source: '' where it has
	 * none. A row that does not read is no answer: whoever asks stops and
	 * asks again, for without its state a page deleted on this site would
	 * come back from the copy. Reads the row only.
	 *
	 * @param string $source_id The source of the confirmed key.
	 * @return string|WP_Error
	 */
	public static function group( $source_id ) {
		$bound = self::row( self::OPTION );
		if ( null === $bound ) {
			return new WP_Error( 'ab_mcp_sync_start_unread' );
		}
		return is_string( $bound['gid'] ?? null ) && '' !== (string) $source_id && $source_id === ( $bound['source_id'] ?? null ) ? $bound['gid'] : '';
	}

	/**
	 * The group of the state the copy with this source began from, also once
	 * it is used up: which button this copy was made with. '' for none.
	 *
	 * @param string $source_id The source of the confirmed key.
	 * @return string
	 */
	public static function noted( $source_id ) {
		$bound = self::row( self::OPTION );
		return $source_id === ( $bound['source_id'] ?? null ) ? (string) ( $bound['gid'] ?? $bound['dates'] ?? '' ) : '';
	}

	/**
	 * The state the copy with this source began from, by kind NUL ref, in
	 * the order it was noted (is() with ref, hash, instances and modified; hash null
	 * where its form was not read whole or is of another version of the
	 * canonical form, modified null in a state of before the times). Empty where there is none for it, also where the store
	 * keeps its group no longer; one that does not read whole is an error, as
	 * in group(). Without the fonts of the font library where the state does
	 * not hold their files (whole()): the entry of a font and its file have
	 * one way, and nothing tells of the file.
	 *
	 * @param string $source_id The source of the confirmed key.
	 * @return array<string,array{kind:string,subtype:string,language:string,name:string|null,ref:string,hash:string|null,instances:array|null,modified:int|null}>|WP_Error
	 */
	public static function of( $source_id ) {
		$gid = self::group( $source_id );
		if ( is_wp_error( $gid ) || '' === $gid ) {
			return is_wp_error( $gid ) ? $gid : array();
		}
		return self::lines_of( $gid, true );
	}

	/**
	 * The units of the state the copy with this source began from
	 * (AB_MCP_Sync_Env::began()), by kind NUL name: the hash of each part
	 * read whole then. Empty where there is none for it, as in of(), and where
	 * they were not noted.
	 *
	 * @param string $source_id The source of the confirmed key.
	 * @param bool   $used      Also of a state used up (noted()): how the plugins were switched as the copy was made.
	 * @return array<string,array<string,string>>|WP_Error
	 */
	public static function units( $source_id, $used = false ) {
		$gid   = $used ? self::noted( $source_id ) : self::group( $source_id );
		$lines = is_wp_error( $gid ) || '' === $gid ? $gid : self::decoded( $gid );
		if ( is_wp_error( $lines ) ) {
			return $lines;
		}
		$out = array();
		foreach ( '' === $lines ? array() : $lines as $line ) {
			if ( 5 === count( $line ) && 'unit' === $line[0] && self::unit_form() === $line[4] ) {
				$out[ $line[1] . "\0" . $line[2] ] = (array) $line[3];
			}
		}
		return $out;
	}

	/**
	 * What a person had translated by hand on this site as the copy with this
	 * source was made (AB_MCP_Sync_Translations), by the ref of each bundle its
	 * list by key. Also of a state used up (noted()): it holds for as long as
	 * the store keeps it. Empty where there is none for it, and where the
	 * copy was made before this site noted them.
	 *
	 * @param string $source_id The source of the confirmed key.
	 * @return array<string,array<string,string>>|WP_Error
	 */
	public static function translations( $source_id ) {
		$gid   = self::noted( $source_id );
		$lines = '' === $gid ? array() : self::decoded( $gid );
		if ( is_wp_error( $lines ) ) {
			return $lines;
		}
		$out = array();
		foreach ( $lines as $line ) {
			$texts = 4 === count( $line ) && self::TEXTS === $line[0] && AB_MCP_Sync_Canon::VERSION === $line[3] ? AB_MCP_Sync_Translations::unpacked( $line[2] ) : null;
			$out  += null === $texts ? array() : array( (string) $line[1] => $texts );
		}
		return $out;
	}

	/**
	 * Whether a file of a font may have a base of its own though the state
	 * does not hold it: where no font face of this site names it, or a pair
	 * holds one that does. So a font deleted here since is not brought back
	 * by half, its entry without its file.
	 *
	 * @param string $source_id The source of the confirmed key.
	 * @param string $file      The file, below the folder of the fonts.
	 * @return bool
	 */
	public static function font_told( $source_id, $file ) {
		global $wpdb;
		$faces = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID WHERE p.post_type = 'wp_font_face' AND m.meta_key = '_wp_font_face_file' AND m.meta_value = %s", (string) $file ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read past every cache and filter.
		foreach ( $faces as $face ) {
			if ( is_array( AB_MCP_Sync_Pairs::find_live( $source_id, 'post', (string) $face ) ) ) {
				return true;
			}
		}
		return array() === $faces;
	}

	/**
	 * The objects of a state, as of().
	 *
	 * @param string $gid   Its group.
	 * @param bool   $fonts Whether a font goes out where the state does not hold the files of the fonts.
	 * @return array<string,array>|WP_Error
	 */
	private static function lines_of( $gid, $fonts = false ) {
		$lines = self::decoded( $gid );
		if ( is_wp_error( $lines ) ) {
			return $lines;
		}
		if ( $fonts ) {
			foreach ( $lines as $line ) {
				$fonts = $fonts && ( 'units' !== $line[0] || ! in_array( 'font', (array) $line[1], true ) );
			}
		}
		$out = array();
		foreach ( $lines as $line ) {
			if ( ! in_array( count( $line ), array( 8, 9, 10 ), true ) || ( $fonts && in_array( $line[1], AB_MCP_Sync_Decision::FONT_POSTS, true ) ) ) {
				continue;
			}
			$out[ $line[0] . "\0" . $line[2] ] = array(
				'kind'      => (string) $line[0],
				'subtype'   => (string) $line[1],
				'language'  => (string) $line[5],
				'name'      => $line[6],
				'ref'       => (string) $line[2],
				'hash'      => is_string( $line[3] ) && AB_MCP_Sync_Canon::VERSION === $line[4] ? $line[3] : null,
				'instances' => $line[7],
				'modified'  => is_int( $line[8] ?? null ) ? $line[8] : null,
			) + ( isset( $line[9] ) ? array( 'read' => (string) $line[9] ) : array() );
		}
		return $out;
	}

	/**
	 * A line of an inventory as of() gives one of the state
	 * (AB_MCP_Sync_Pickup::arrival()).
	 *
	 * @param array $line The line.
	 * @return array{kind:string,subtype:string,language:string,name:string|null,ref:string,hash:string|null,instances:array|null,modified:int|null}
	 */
	public static function as_noted( array $line ) {
		return self::is( $line ) + array(
			'ref'       => AB_MCP_Sync_Post_Writer::bytes( $line['ref'] ),
			'hash'      => ! empty( $line['complete'] ) && is_string( $line['hash'] ?? null ) && AB_MCP_Sync_Canon::VERSION === ( $line['canon'] ?? null ) ? $line['hash'] : null,
			'instances' => is_array( $line['instances'] ?? null ) ? array_values( $line['instances'] ) : null,
			'modified'  => is_int( $line['modified'] ?? null ) ? $line['modified'] : null,
		);
	}

	/**
	 * Every line of a state as it was written; none where the store keeps its
	 * group no longer.
	 *
	 * @param string $gid Its group.
	 * @return array[]|WP_Error
	 */
	private static function decoded( $gid ) {
		$files = AB_MCP_Protected_Store::files( 'base', $gid );
		if ( is_wp_error( $files ) ) {
			return 'ab_mcp_store_no_group' === $files->get_error_code() ? array() : $files;
		}
		$unread = new WP_Error( 'ab_mcp_sync_start_unread' );
		$parts  = array();
		$head   = null;
		foreach ( array_keys( $files ) as $name ) {
			$parsed = AB_MCP_Sync_Proposal::parse_name( (string) $name );
			$text   = null === $parsed ? $unread : AB_MCP_Protected_Store::get( 'base', $gid, $parsed['name'], $parsed['sha'] );
			if ( ! is_string( $text ) ) {
				return $text;
			}
			if ( 'h' === $parsed['prefix'] ) {
				$head = json_decode( $text, true );
			} else {
				$parts[ $parsed['seq'] ] = $text;
			}
		}
		if ( ! is_array( $head ) || self::FORMAT !== ( $head['format'] ?? null ) || count( $parts ) !== ( $head['files'] ?? null ) ) {
			return $unread;
		}
		ksort( $parts );
		$out = array();
		foreach ( $parts as $text ) {
			foreach ( explode( "\n", $text ) as $one ) {
				$line = '' === $one ? null : json_decode( $one, true );
				if ( is_array( $line ) ) {
					$out[] = $line;
				}
			}
		}
		return $out;
	}

	/**
	 * Whether a line of the state is the common base of the object with its
	 * ref on both sites: the one place that decides it. Its kind gets
	 * pairs (AB_MCP_Sync_Pickup::takes(), or a font of the font library, whose file has a base of its own) and its form was read whole; the copy has the object, not in
	 * the trash, and it is still the same one (is()); on this site it is the
	 * same too, or gone or in the trash since: then its pair says that it
	 * was deleted here, and nothing brings it back. A template in the trash
	 * has another slug, so there its name does not count, on neither site; that
	 * it is the same one on the copy is asked where it is to go out of this site
	 * (AB_MCP_Sync_Decision::laid_there()). A post, page or template in
	 * the trash of the copy counts only where the entrance into the trash of
	 * this site takes its type (AB_MCP_Sync_Out): its pair says then that it
	 * was deleted there; without the entrance it has none, as before, until
	 * there is one (late()). A setting of a theme only where neither site
	 * locks it for more than that no run writes it yet
	 * (AB_MCP_Sync_Pickup::open_locks()), whatever its lock was then.
	 *
	 * @param array      $was   A line of of().
	 * @param array|null $copy  The line of the copy with its kind and ref.
	 * @param array|null $live  That of this site.
	 * @param bool|null  $trash Whether one in the trash of the copy counts; null as the entrance takes its type.
	 * @return bool
	 */
	public static function counts( array $was, $copy, $live, $trash = null ) {
		if ( null === $was['hash'] || ! ( AB_MCP_Sync_Pickup::takes( $was['kind'], $was['subtype'], $was['ref'] ) || in_array( $was['subtype'], AB_MCP_Sync_Decision::FONT_POSTS, true ) ) ) {
			return false;
		}
		if ( 'post' === $was['kind'] && isset( AB_MCP_Sync_Popups::TYPES[ $was['subtype'] ] ) && ! self::popup_counts( $was, $copy, $live ) ) {
			return false;
		}
		foreach ( 'theme_mod' === $was['kind'] ? array( $copy, $live ) : array() as $line ) {
			if ( is_array( $line ) && ! AB_MCP_Sync_Pickup::open_locks( 'theme_mod', $line['locks'] ?? array() ) ) {
				return false;
			}
		}
		if ( 'widget_area' === $was['kind'] && null === $copy ) {
			// An area the theme chosen on the copy does not have: its pair says so, and a click that brings the theme knows where its widgets went.
			return is_array( $live ) && self::is( $live ) === array_intersect_key( $was, self::is( $live ) );
		}
		$status = is_array( $copy ) ? ( $copy['post_status'] ?? '' ) : 'auto-draft';
		if ( 'trash' === $status ) {
			// The engine first, at which another plugin admits the entrance.
			require_once __DIR__ . '/class-sync-engine.php';
		}
		if ( 'auto-draft' === $status || ( 'trash' === $status && ! ( $trash ?? AB_MCP_Sync_Out::takes( $was['kind'], $was['subtype'] ) ) ) ) {
			return false;
		}
		$then = array_intersect_key( $was, array_flip( array( 'kind', 'subtype', 'language', 'name' ) ) );
		$less = 'trash' === $status ? array( 'name' => null ) : array();
		if ( array_replace( self::is( $copy ), $less ) !== array_replace( $then, $less ) ) {
			return false;
		}
		if ( ! is_array( $live ) ) {
			return true;
		}
		$now = self::is( $live );
		if ( 'trash' === ( $live['post_status'] ?? '' ) ) {
			$now['name']  = null;
			$then['name'] = null;
		}
		return $now === $then;
	}

	/**
	 * Whether the state says of a popup or its theme who changed it: one noted
	 * as this version reads it always does. One a version before noted holds
	 * what the plugin counts as well, so a hash that is another one now proves
	 * no change of a person: it does only where one of the two sites is still as
	 * it says, or both are the same now.
	 *
	 * @param array      $was  A line of of().
	 * @param array|null $copy See counts().
	 * @param array|null $live See counts().
	 * @return bool
	 */
	private static function popup_counts( array $was, $copy, $live ) {
		if ( AB_MCP_Sync_Popups::unknown( $copy ) || AB_MCP_Sync_Popups::unknown( $live ) ) {
			return false;
		}
		return isset( $was['read'] ) || null === $copy || null === $live || AB_MCP_Sync_Canon::is_at( $was['hash'], $copy ) || AB_MCP_Sync_Canon::is_at( $was['hash'], $live ) || self::alike( $copy, $live, $was );
	}

	/**
	 * Whether an object of the state is the same on both sites now: by the
	 * hash of its form, which names what it refers to by its number, and
	 * where that is not the hash of the state, by the names as well
	 * (AB_MCP_Sync_Proposal::mapped_same()). What was there when the copy was
	 * made has the same number on both sites; what each site made since can
	 * have the same number and be another object: a new image on each, both
	 * the featured image of one page. The names alone are not enough either
	 * (AB_MCP_Sync_Proposal::alike(), the rule for two sites that number
	 * apart): they would call a front page changed on the copy the same where
	 * the two pages swapped their addresses. Whatever is not proven the same
	 * counts as changed on both, and the question names it.
	 *
	 * @param array|null $copy Its line of the copy.
	 * @param array|null $live Its line of this site.
	 * @param array      $was  Its line of the state, a line of of().
	 * @return bool
	 */
	public static function alike( $copy, $live, array $was ) {
		return is_string( $copy['hash'] ?? null ) && is_string( $live['hash'] ?? null )
			&& ! empty( $copy['complete'] ) && ! empty( $live['complete'] )
			&& hash_equals( $live['hash'], $copy['hash'] )
			&& ( AB_MCP_Sync_Canon::is_at( $was['hash'] ?? null, $live ) || AB_MCP_Sync_Proposal::mapped_same( $copy, $live ) );
	}

	/**
	 * Whether an object is one of the contents a person removes on a site
	 * (CONTENTS), or an entry of a type of its own a click lays into the trash
	 * (AB_MCP_Sync_Out::page()): never a widget area, which another theme on the copy takes
	 * away without a person, nor anything a template or a plugin keeps.
	 *
	 * @param string $kind    Pair kind.
	 * @param string $subtype Subtype.
	 * @return bool
	 */
	public static function content( $kind, $subtype ) {
		require_once __DIR__ . '/class-sync-out.php';
		return array_key_exists( $kind, self::CONTENTS ) && ( in_array( $subtype, self::CONTENTS[ $kind ] ?? array( $subtype ), true ) || AB_MCP_Sync_Out::page( $kind, $subtype ) ) && ( 'post' !== $kind || 'post' === AB_MCP_Sync_Kinds::post_type( $subtype )['kind'] );
	}

	/**
	 * What the copy with this source had once, by kind NUL ref on this site:
	 * the lines of the state it began from, or once that is used up what of
	 * them was removed there (removed_on()), and the object of every active
	 * pair; each with its ref on the copy, its hash on this site then, and
	 * whether a pair says it. A state that does not read says nothing.
	 *
	 * @param string  $source_id The source of the confirmed key.
	 * @param array[] $pairs     The pairs of the source.
	 * @return array<string,array{ref:string,hash:string|null,paired:bool}>
	 */
	public static function had( $source_id, array $pairs ) {
		$out   = array();
		$state = self::of( $source_id );
		foreach ( is_wp_error( $state ) ? array() : $state as $key => $one ) {
			$out[ $key ] = array( 'ref' => $one['ref'], 'hash' => $one['hash'], 'paired' => false );
		}
		foreach ( self::removed_on( $source_id ) as $key => $hash ) {
			$out[ str_replace( '|', "\0", $key ) ] = array( 'ref' => explode( '|', $key, 2 )[1], 'hash' => $hash, 'paired' => false );
		}
		foreach ( $pairs as $pair ) {
			if ( 'active' === $pair['state'] ) {
				$out[ $pair['kind'] . "\0" . $pair['live_ref'] ] = array( 'ref' => (string) $pair['staging_ref'], 'hash' => (string) $pair['base_live'], 'paired' => true );
			}
		}
		return $out;
	}

	/**
	 * What a person removed on the copy and this site still has: the one
	 * place that says it, worked out with each report
	 * (AB_MCP_Sync_Report::finish()), which the page reads. The page tells the
	 * person to remove it on this site too, so whatever is not proven counts
	 * as there, and nobody says anything of it. Of had() the contents
	 * (content()) this site has now, read whole and not in the trash, and as
	 * they were then: without a pair, and an image always, for another one may
	 * have its number by now. A page or a menu with a pair is the same one
	 * still, also where it was changed here since. And the copy has it in its
	 * trash, or has it no more: no line there has its number, be it of another
	 * kind of the same numbers (AB_MCP_Sync_Proposal::SPACES) or held for a
	 * credential, its kind and every subtype of these numbers was read whole
	 * (a page may be a post now that the account may not read), and without a
	 * pair the package names its subtype (else the copying tool left out all
	 * of it). Not of these subtypes: a changeset of the Customizer, withheld
	 * from every account on each copy whose Customizer was used, and nothing a
	 * person can turn a page into.
	 *
	 * @param array   $had     had().
	 * @param array   $staging AB_MCP_Sync_Proposal::compose(): lines, complete and whole.
	 * @param array[] $live    The lines of this site.
	 * @return array<string,string> kind|ref on this site => its hash there, without a pair that of then.
	 */
	public static function removed( array $had, array $staging, array $live ) {
		$space = array();
		foreach ( AB_MCP_Sync_Proposal::SPACES as $name => $kinds ) {
			$space += array_fill_keys( $kinds, $name );
		}
		$unread = array();
		foreach ( $staging['complete'] as $key => $whole ) {
			list( $kind, $subtype ) = explode( "\0", $key, 2 );
			if ( ! $whole && isset( $space[ $kind ] ) && 'customize_changeset' !== $subtype ) {
				$unread[ $space[ $kind ] ] = true;
			}
		}
		$out = array();
		$at  = array();
		foreach ( $live as $line ) {
			$is   = self::is( $line );
			$kind = $is['kind'];
			$ref  = is_scalar( $line['ref'] ?? null ) ? (string) $line['ref'] : '';
			$one  = $had[ $kind . "\0" . $ref ] ?? null;
			if ( null === $one || ! self::content( $kind, $is['subtype'] ) || empty( $line['complete'] ) || ! is_string( $line['hash'] ?? null ) || 'trash' === ( $line['post_status'] ?? '' )
				|| ( ! AB_MCP_Sync_Canon::is_at( $one['hash'], $line ) && ( ! $one['paired'] || 'attachment' === $kind ) ) ) {
				continue;
			}
			$key         = $kind . '|' . $ref;
			$hash        = $one['paired'] ? $line['hash'] : $one['hash'];
			$named       = $one['paired'] || isset( $staging['complete'][ $kind . "\0" . $is['subtype'] ] );
			$out[ $key ] = $named && ! isset( $unread[ $space[ $kind ] ] ) && AB_MCP_Sync_Report::complete( $staging, $kind, $is['subtype'] ) ? $hash : '';
			// Its number on the copy, as a line names it and as a held one does.
			$at[ $space[ $kind ] . "\0" . $one['ref'] ] = array( $key, $is, $hash );
			$at[ $space[ $kind ] . "\0" . hash( 'sha256', AB_MCP_Sync_Canon::encode( $one['ref'] ) ) ] = array( $key, null, '' );
		}
		foreach ( array() === $at ? array() : $staging['lines'] as $line ) {
			$kind = (string) ( $line['kind'] ?? '' );
			$hit  = isset( $space[ $kind ] ) ? $at[ $space[ $kind ] . "\0" . (string) ( $line['ref'] ?? $line['ref_sha256'] ?? '' ) ] ?? null : null;
			if ( null !== $hit ) {
				$out[ $hit[0] ] = 'trash' === ( $line['post_status'] ?? '' ) && self::is( $line ) === $hit[1] ? $hit[2] : '';
			}
		}
		return array_filter( $out );
	}

	/**
	 * Whether a post or an image is in the trash of its site: by its status,
	 * and where its line has none (a credential holds it) by the ending
	 * WordPress gives its name there.
	 *
	 * @param array $line A line of an inventory.
	 * @return bool
	 */
	public static function trashed( array $line ) {
		return 'trash' === ( $line['post_status'] ?? '' ) || '__trashed' === substr( (string) ( is_scalar( $line['identity']['post_name'] ?? null ) ? $line['identity']['post_name'] : '' ), -9 );
	}

	/**
	 * Why a click may not read an object, for the person: the lock of the
	 * credential check (AB_MCP_Sync_Export::CREDENTIAL_LOCKS) on the line of
	 * one of the two sites, so that nothing compares it.
	 *
	 * @param array|null ...$lines Its lines.
	 * @return string password, where the post itself is protected by one; locked for every other lock; '' for none.
	 */
	private static function lock_of( ...$lines ) {
		$why = '';
		foreach ( $lines as $line ) {
			$locks = (array) ( $line['locks'] ?? array() );
			if ( in_array( 'post:password_protected', array_column( $locks, 'key' ), true ) ) {
				return 'password';
			}
			$why = AB_MCP_Sync_Export::credential_locked( $locks ) ? 'locked' : $why;
		}
		return $why;
	}

	/**
	 * Whether what stands under a type is the work of a person, never what a
	 * plugin writes by itself (an order, an entry of a form, a log, a cache):
	 * an image, a widget area (its time is only that of a person,
	 * AB_MCP_Sync_Widget_Times), a type of WordPress (AB_MCP_Sync_Kinds), and of the types of
	 * a plugin only one whose posts have a page visitors can open, as this
	 * site registers it (a product). The one place that says it.
	 *
	 * @param string $kind    Pair kind.
	 * @param string $subtype Post type.
	 * @return bool
	 */
	public static function by_hand( $kind, $subtype ) {
		return in_array( $kind, array( 'attachment', 'widget_area' ), true ) || ( 'post' === $kind && ( 'post' === AB_MCP_Sync_Kinds::post_type( $subtype )['kind'] || is_post_type_viewable( $subtype ) ) );
	}

	/**
	 * What a person changed or made on the copy and no click can take, as
	 * nothing may read it (lock_of()): the one place that says it, worked out
	 * with each report, which the card, the question and the list read
	 * (AB_MCP_Transfer::unpaired()). Its hash never leaves the copy, so only
	 * the time of its last save says it (AB_MCP_Sync_Export::line()); a line
	 * without one, as an older copy sends it, says nothing.
	 *
	 * Changed: saved on the copy after the state it began from. The same time
	 * on both sites is the same save, made here after the state was noted and
	 * before the site was copied. New: that
	 * state does not know its number, also where this site made another
	 * object of that number since, and no pair names it. Deleted on this site
	 * since, one the copy did not change says nothing, and one it changed is
	 * gone. One in the trash of the copy that this site still has was removed
	 * there; a new one there is nothing.
	 *
	 * Without a state, or with one of before the times, only what is certain:
	 * saved on the copy after this site saved it last, or nothing here under
	 * its number and type.
	 *
	 * Done: where the state says that it was changed, this site saves it as
	 * well once the person made the change here, as the list tells them to.
	 * So one saved here after it was named and after the copy saved it is
	 * named no more ($told: the time this site had when it was named first),
	 * until the copy saves it again. The same once a click named it (0 there,
	 * said()) for one saved here before it was ever named: nobody can tell
	 * whether that was the same change, so one click names it, and no other.
	 * A new one they make here by hand has
	 * another number: one of its type, name and language here, saved after the copy
	 * saved it, is that one, but only where the state does not know it and no
	 * pair names it. A page of that name that was here before stands under
	 * another parent or in another language, so without a state nothing says it.
	 *
	 * A widget area is what its name says, on both sites, and has a time only
	 * once a person saved it (AB_MCP_Sync_Widget_Times): none in the state is
	 * the start of time. One this site has not says nothing: another theme
	 * there; one of the theme here that nobody ever filled is here, and empty.
	 *
	 * Every other object here nothing may read is null: whoever counts what
	 * waits or stays leaves it to this one place, for the report can tell
	 * nothing of it (a draft without a name in its address, on both sites, is
	 * one to decide for it).
	 *
	 * @param array[]                 $copy  The lines of the copy.
	 * @param array[]                 $live  The lines of this site.
	 * @param array[]                 $pairs The pairs of the source.
	 * @param array<string,array>|null $state lines_of(); null for none.
	 * @param array<string,int>       $told  kind|ref on the copy => time, 0 once a click named it; as this report leaves it.
	 * @return array<string,array|null> By kind|ref on the copy an entry as the report has them (kind, subtype, staging, live), with why: gone, removed, password or locked; null for one that is not named.
	 */
	public static function locked( array $copy, array $live, array $pairs, $state, array &$told ) {
		$here = array();
		$name = static fn( array $is, array $line ): string => $is['kind'] . "\0" . $is['subtype'] . "\0" . $is['language'] . "\0" . AB_MCP_Sync_Post_Writer::bytes( $line['identity']['post_name'] ?? '' );
		$hand = array();
		$to   = array();
		$made = array();
		foreach ( $pairs as $pair ) {
			$to[ $pair['kind'] . "\0" . $pair['staging_ref'] ] = $pair;
			$made[ $pair['kind'] . "\0" . $pair['live_ref'] ]  = true;
		}
		foreach ( $live as $line ) {
			if ( isset( $line['ref'] ) ) {
				$key          = $line['kind'] . "\0" . AB_MCP_Sync_Post_Writer::bytes( $line['ref'] );
				$here[ $key ] = $line;
				if ( null !== $state && ! isset( $state[ $key ] ) && ! isset( $made[ $key ] ) ) {
					$of          = $name( self::is( $line ), $line );
					$hand[ $of ] = max( $hand[ $of ] ?? 0, (int) ( $line['modified'] ?? 0 ) );
				}
			}
		}
		$out = array();
		foreach ( $copy as $line ) {
			$is   = self::is( $line );
			$area = 'widget_area' === $is['kind'];
			if ( ! isset( $line['ref'] ) || ! ( $area || in_array( $is['kind'], array( 'post', 'attachment' ), true ) ) ) {
				continue;
			}
			$ref   = AB_MCP_Sync_Post_Writer::bytes( $line['ref'] );
			$key   = $is['kind'] . "\0" . $ref;
			$was   = $state[ $key ] ?? null;
			$known = $area || null !== $was || isset( $to[ $key ] );
			$lref  = (string) ( $to[ $key ]['live_ref'] ?? $ref );
			$there = $here[ $is['kind'] . "\0" . $lref ] ?? null;
			if ( $area && null === $there && isset( $GLOBALS['wp_registered_sidebars'][ $ref ] ) ) {
				// An area of the theme here that never held a widget has no line.
				$there = array( 'identity' => $line['identity'] );
			}
			$at    = $line['modified'] ?? null;
			if ( ! $known && null !== $there && ( self::is( $there )['subtype'] !== $is['subtype'] || ( null !== $state && $at !== ( $there['modified'] ?? null ) ) ) ) {
				// Another object that has its number here; of the same time it is the same one, made here before the site was copied.
				$there = null;
			}
			$why = self::lock_of( $line, $there );
			if ( '' === $why ) {
				continue;
			}
			$taken       = isset( $line['hash'], $to[ $key ]['base_staging'] ) && $line['hash'] === $to[ $key ]['base_staging'];
			$key         = $is['kind'] . '|' . $ref;
			$out[ $key ] = null;
			if ( ! is_int( $at ) ) {
				// No time came along (an AI took the package over, an older copy): what was noted stays.
				continue;
			}
			$first = $told[ $key ] ?? null;
			unset( $told[ $key ] );
			// As a click took it, or saved here last before the site was copied: the same on both.
			if ( $taken || ( $area && null === $there ) || $at === ( $there['modified'] ?? null ) || ! self::by_hand( $is['kind'], $is['subtype'] ) ) {
				continue;
			}
			$new   = ! $known && null === $there;
			$gone  = null === $there || self::trashed( $there );
			$trash = self::trashed( $line );
			$began = $was['modified'] ?? ( $area && null !== $was ? 0 : null );
			$base  = $began ?? ( $gone ? null : $there['modified'] ?? ( $area ? 0 : null ) );
			if ( ( $trash && ( $gone || ! $known ) ) || ( ! $new && ( null === $base || $at <= $base ) ) ) {
				continue;
			}
			if ( $new && '?' !== $is['language'] && '' !== AB_MCP_Sync_Post_Writer::bytes( $line['identity']['post_name'] ?? '' ) && ( $hand[ $name( $is, $line ) ] ?? 0 ) > $at ) {
				continue;
			}
			if ( ! $gone && null !== $began ) {
				$now          = (int) ( $there['modified'] ?? 0 );
				$told[ $key ] = (int) ( $first ?? $now );
				if ( $now > $told[ $key ] && $now > $at ) {
					continue;
				}
			}
			$same        = null !== $there && ( $known || ( $there['identity']['post_name'] ?? null ) === ( $line['identity']['post_name'] ?? null ) );
			$out[ $key ] = array(
				'kind'    => $is['kind'],
				'subtype' => $is['subtype'],
				'staging' => array( 'ref' => $ref, 'identity' => $line['identity'] ),
				'live'    => $same ? array( 'ref' => $lref ) : null,
				'why'     => $gone && ! $new ? 'gone' : ( $trash ? 'removed' : $why ),
			);
		}
		return $out;
	}

	/**
	 * locked() of a report of the copy with this source, with the state it
	 * began from and what was named before, which it keeps for the next one.
	 *
	 * @param string  $source_id The source of the confirmed key.
	 * @param array[] $copy      The lines of the copy.
	 * @param array[] $live      The lines of this site.
	 * @param array[] $pairs     The pairs of the source.
	 * @return array<string,array|null>
	 */
	public static function locked_now( $source_id, array $copy, array $live, array $pairs ) {
		if ( '' === self::lock_of( ...$copy, ...$live ) ) {
			return array();
		}
		$bound = self::row( self::OPTION );
		if ( null === $bound ) {
			return array();
		}
		$bound = '' !== (string) $source_id && $source_id === ( $bound['source_id'] ?? null ) ? $bound : array();
		$state = self::state( $bound );
		$had   = (array) ( $bound['told'] ?? array() );
		$told  = $had;
		$out   = self::locked( $copy, $live, $pairs, $state, $told );
		if ( $told !== $had ) {
			self::note_of( $source_id, array( 'told' => $told ) );
		}
		return $out;
	}

	/**
	 * Of the settings no click takes along and no pair names, those each
	 * website has for itself (AB_MCP_Sync_Option_Schema::FIELDS) and those of
	 * the theme (theme_mod), the ones that differ now and that the copy still
	 * has as it began, by the hash of its line: only this site changed or
	 * removed them, so they are no change of the copy. A setting of the theme
	 * is one of them also where both sites hold the same value and only the
	 * image behind its number became another one, edited on this site for
	 * example. Where one of the two sites has no image behind the same value,
	 * or both have the same one, nobody changed it, whatever the state says.
	 * Never from what is missing: one the state does not know, or whose line
	 * was not read whole, is not among them.
	 *
	 * A setting of a theme in an option of its own (AB_MCP_Sync_Kinds::
	 * THEME_ROWS) that differs is among them also where this site does not run
	 * that theme: the person would be sent to settings that are not here. One
	 * nobody can say who changed is none of them: the card names it with just
	 * that (AB_MCP_Transfer::why_stays(), unclear). The other theme, and what is no
	 * setting at all (AB_MCP_Sync_Kinds::theme_never()), holds with a pair as
	 * well (never); of the others the base of a pair says more.
	 *
	 * @param string  $source_id The source of the confirmed key.
	 * @param array[] $copy      The lines of the copy.
	 * @param array[] $live      The lines of this site.
	 * @return array<string,true|string> By kind|ref on the copy; never: also with a pair.
	 */
	public static function as_began( $source_id, array $copy, array $live ) {
		$as   = static fn( string $key ): string => implode( '|', explode( "\0", $key, 2 ) );
		$here = self::settings( $live );
		$now  = array();
		$out  = array();
		foreach ( self::settings( $copy ) as $key => $line ) {
			if ( 'theme_mod' === $line['kind'] && AB_MCP_Sync_Kinds::theme_never( AB_MCP_Sync_Post_Writer::bytes( $line['identity']['theme_mod'] ?? '' ) ) ) {
				$out[ $as( $key ) ] = 'never'; // No setting: a copy of an older version still sends it.
				continue;
			}
			$there = $here[ $key ] ?? array();
			$same  = $line['hash'] === ( $there['hash'] ?? null );
			$alike = $same && AB_MCP_Sync_Proposal::mapped_same( $line, $there );
			$named = array_filter( array( $line['refs'] ?? null, $there['refs'] ?? null ) );
			if ( $same && 'theme_mod' !== $line['kind'] ) {
				continue; // Behind the value only a setting of the theme is looked at.
			}
			if ( ! $same || ( ! $alike && 2 === count( $named ) ) ) {
				// Another value, or one value that names another image on each site: the state says who set it.
				$now[ $key ] = $line['hash'];
			} elseif ( ! $alike || array() !== $named ) {
				// One value, and no other image on the copy to take over. One the comparison finds alike by itself needs no word here.
				$out[ $as( $key ) ] = true;
			}
		}
		$bound = array() === $now ? array() : self::row( self::OPTION );
		$bound = '' !== (string) $source_id && $source_id === ( $bound['source_id'] ?? null ) ? $bound : array();
		// What the copy had as it arrived says more than what this site had before it was made.
		$came  = $bound['arrived'] ?? null;
		$state = is_array( $came ) ? null : self::state( $bound );
		$runs  = null;
		foreach ( $now as $key => $hash ) {
			$row = 0 === strpos( $key, "theme_mod\0" ) ? AB_MCP_Sync_Kinds::theme_row_of( substr( $key, strlen( "theme_mod\0" ) ) ) : 'theme_mods_';
			if ( 0 !== strpos( $row, 'theme_mods_' ) ) {
				$runs = $runs ?? (string) ( AB_MCP_Sync_Rows::option( 'template' )['value'] ?? '' );
				if ( $runs !== ( AB_MCP_Sync_Kinds::THEME_ROWS[ $row ]['theme'] ?? null ) ) {
					$out[ $as( $key ) ] = 'never';
					continue;
				}
			}
			if ( ( is_array( $came ) ? $came[ hash( 'sha256', $key ) ] ?? null : $state[ $key ]['hash'] ?? null ) === $hash ) {
				$out[ $as( $key ) ] = true;
			}
		}
		return $out;
	}

	/**
	 * Of the lines of a site the settings as_began() tells of, read whole.
	 *
	 * @param array[] $lines The lines.
	 * @return array<string,array> By kind NUL ref.
	 */
	private static function settings( array $lines ) {
		$out = array();
		foreach ( $lines as $line ) {
			$kind = $line['kind'] ?? null;
			if ( ! in_array( $kind, array( 'option', 'theme_mod' ), true ) || empty( $line['complete'] ) || ! is_string( $line['hash'] ?? null ) ) {
				continue;
			}
			// The name as the state has it (short()): it can hold bytes that are no UTF-8.
			$ref = AB_MCP_Sync_Post_Writer::bytes( $line['ref'] ?? null );
			if ( 'theme_mod' === $kind || in_array( $ref, AB_MCP_Sync_Option_Schema::FIELDS, true ) ) {
				$out[ $kind . "\0" . $ref ] = $line;
			}
		}
		return $out;
	}

	/**
	 * The settings of a theme the copy has, this site had when the copy was
	 * made and has no more, and no pair names: none of them is new on the copy
	 * (AB_MCP_Sync_Decision::match_item()). By the state alone, never by
	 * as_began(), which says what the card counts and leaves out some of them.
	 *
	 * @param string  $source_id The source of the confirmed key.
	 * @param array[] $copy      The lines of the copy.
	 * @param array[] $live      The lines of this site.
	 * @param array[] $pairs     The pairs of the source.
	 * @return array<string,string|null> By ref the hash the setting had then; null where it was not read whole.
	 */
	public static function settings_removed( $source_id, array $copy, array $live, array $pairs ) {
		$refs = static function ( array $lines, $field ): array {
			$out = array();
			foreach ( $lines as $line ) {
				if ( 'theme_mod' === ( $line['kind'] ?? null ) && isset( $line[ $field ] ) ) {
					$out[ AB_MCP_Sync_Post_Writer::bytes( $line[ $field ] ) ] = true;
				}
			}
			return $out;
		};
		$only  = array_diff_key( $refs( $copy, 'ref' ), $refs( $live, 'ref' ), $refs( $pairs, 'staging_ref' ) );
		$bound = array() === $only ? array() : self::row( self::OPTION );
		$state = '' !== (string) $source_id && $source_id === ( $bound['source_id'] ?? null ) ? (array) self::state( $bound ) : array();
		$out   = array();
		foreach ( array_keys( $only ) as $ref ) {
			if ( isset( $state[ "theme_mod\0" . $ref ] ) ) {
				$out[ $ref ] = $state[ "theme_mod\0" . $ref ]['hash'];
			}
		}
		return $out;
	}

	/**
	 * The lines of the copy, each post no pair names that was of another type when
	 * the copy was made with the lock of a type that does not go, where one of the
	 * two is a type of its own that goes (AB_MCP_Sync_Types): a page turned into an
	 * entry has no pair, as its type is another, and would stand here beside that
	 * page as a new one; so would an entry this site turned into a page since. With
	 * a pair AB_MCP_Sync_Decision::operation_locks() says the
	 * same; a post turned into a page goes as before. What it was says the state:
	 * a number it does not know each site gave by itself since. Only where there is
	 * no state the post of this site with its number and its name is the same one.
	 * Nothing is read where this site has no such type.
	 *
	 * @param string  $source_id The source of the confirmed key.
	 * @param array[] $copy      The lines of the copy.
	 * @param array[] $live      The lines of this site.
	 * @param array[] $pairs     The pairs of the source.
	 * @return array[] The lines of the copy.
	 */
	public static function turned( $source_id, array $copy, array $live, array $pairs ) {
		if ( array() === AB_MCP_Sync_Types::all() ) {
			return $copy;
		}
		$is     = static fn( array $line, $field ): string => AB_MCP_Sync_Post_Writer::bytes( $line['identity'][ $field ] ?? '' );
		$posts  = static fn( array $lines ): array => array_filter( $lines, static fn( array $line ): bool => 'post' === ( $line['kind'] ?? null ) && isset( $line['ref'] ) );
		$paired = array_column( array_filter( $pairs, static fn( array $pair ): bool => 'post' === $pair['kind'] ), 'id', 'staging_ref' );
		$alone  = array_filter( $posts( $copy ), static fn( array $line ): bool => ! isset( $paired[ $line['ref'] ] ) );
		if ( array() === $alone ) {
			return $copy;
		}
		$here  = array_column( $posts( $live ), null, 'ref' );
		$bound = self::row( self::OPTION );
		$state = '' !== (string) $source_id && $source_id === ( $bound['source_id'] ?? null ) ? self::state( $bound ) : null;
		foreach ( $alone as $i => $line ) {
			$was  = $state[ "post\0" . $line['ref'] ]['subtype'] ?? null;
			$same = $here[ $line['ref'] ] ?? null;
			$name = $is( $line, 'post_name' );
			if ( null === $state ? null === $same || '' === $name || $is( $same, 'post_name' ) !== $name : null === $was ) {
				continue;
			}
			$types = array_unique( array_filter( array( $is( $line, 'post_type' ), (string) $was, null === $same ? '' : $is( $same, 'post_type' ) ) ) );
			if ( count( $types ) > 1 && array() !== array_filter( $types, array( 'AB_MCP_Sync_Types', 'goes' ) ) ) {
				$copy[ $i ]['locks'][] = AB_MCP_Sync_Types::lock() + array( 'at' => 'type' );
			}
		}
		return $copy;
	}

	/**
	 * The lines of the state a row of OPTION names, whole still or used up
	 * (used()): null for none, also where it does not read or the store keeps
	 * it no longer.
	 *
	 * @param array $bound The row.
	 * @return array<string,array>|null lines_of().
	 */
	private static function state( array $bound ) {
		$gid   = (string) ( $bound['gid'] ?? $bound['dates'] ?? '' );
		$state = '' === $gid ? null : self::lines_of( $gid );
		return is_array( $state ) && array() !== $state ? $state : null;
	}

	/**
	 * Of a state used up (used()) the lines of these kinds that get their pair
	 * after all, as what gives them one came after the first fetching: the one
	 * way back to that state for the stage pairs, for each kind once
	 * (late_done()). Of pages and posts only those removed on the copy before
	 * the first fetching, as the newest report still proves (removed_on()):
	 * without the entrance into the trash of this site they got none
	 * (counts()). Of the settings of a theme every one: a version before gave
	 * them none; so of each type of content of its own, and of each of its
	 * categories, as it goes the first time (AB_MCP_Sync_Types). Empty while the state is whole, and where it, or its row,
	 * does not read: then the next fetching asks again. The state is read once
	 * for all of them, and only while one of them is open.
	 *
	 * @param string          $source_id The source of the confirmed key.
	 * @param string|string[] $kinds     Pair kinds, each with its subtype after a colon for one alone.
	 * @param string[]|null   $none      Set to those of them the state was read for and has no line of: late_done() of them, and it is not read for them again.
	 * @return array<string,array> As of().
	 */
	public static function late( $source_id, $kinds, &$none = null ) {
		$none  = array();
		$bound = self::row( self::OPTION );
		if ( '' === (string) $source_id || $source_id !== ( $bound['source_id'] ?? null ) || ! isset( $bound['dates'] ) ) {
			return array();
		}
		$only  = self::removed_on( $source_id );
		$open  = array_diff( (array) $kinds, (array) ( $bound['late'] ?? array() ), array() === $only ? array( 'post' ) : array() );
		$state = array() === $open ? null : self::state( $bound );
		if ( null === $state ) {
			return array();
		}
		$open = array_fill_keys( $open, true );
		$has  = array();
		$out  = array();
		foreach ( $state as $key => $was ) {
			$of = array_filter(
				array( $was['kind'], $was['kind'] . ':' . $was['subtype'] ),
				static fn( string $kind ): bool => isset( $open[ $kind ] ) && ( 'post' !== $kind || isset( $only[ 'post|' . $was['ref'] ] ) )
			);
			if ( array() !== $of ) {
				$out[ $key ] = $was;
				$has        += array_fill_keys( $of, true );
			}
		}
		$none = array_keys( array_diff_key( $open, $has ) );
		return $out;
	}

	/**
	 * Whether a line of late() is still the base of its object. A setting of a
	 * theme is, as long as it counts (counts()): no click wrote one since; so is
	 * an entry of a type of its own and its category. A
	 * page or post, where the copy just fetched has it in its trash, it
	 * counts, and on this site it is as it was then, by its hash and by the
	 * time of its last save. One taken out of the trash here since, or saved,
	 * has another time, though it may read as before: it stays. The one rule for the stage pairs, which asks
	 * it once the entrance is there, and for what the page says of it before
	 * (AB_MCP_Transfer::with_pro()).
	 *
	 * @param array      $was  A line of late().
	 * @param array|null $copy The line of the copy with its kind and ref.
	 * @param array|null $live That of this site.
	 * @return bool
	 */
	public static function counts_late( array $was, $copy, $live ) {
		if ( 'post' === $was['kind'] && isset( AB_MCP_Sync_Popups::TYPES[ $was['subtype'] ] ) ) {
			// What a version before noted of one proves nothing now: only one that is the same on both sites gets its pair after all.
			return self::counts( $was, $copy, $live ) && self::alike( $copy, $live, $was );
		}
		if ( 'theme_mod' === $was['kind'] || ( 'post' === $was['kind'] && AB_MCP_Sync_Types::goes( $was['subtype'] ) ) || ( 'term' === $was['kind'] && AB_MCP_Sync_Types::taxonomy( $was['subtype'] ) ) ) {
			return self::counts( $was, $copy, $live );
		}
		return 'trash' === ( $copy['post_status'] ?? null ) && self::counts( $was, $copy, $live, true )
			&& AB_MCP_Sync_Canon::is_at( $was['hash'], $live )
			&& null !== $was['modified'] && $was['modified'] === ( $live['modified'] ?? null );
	}

	/**
	 * The stage pairs is through with late() of these kinds: never again for this copy.
	 *
	 * @param string   $source_id The source of the confirmed key.
	 * @param string[] $kinds     Pair kinds.
	 */
	public static function late_done( $source_id, array $kinds ) {
		$done = (array) ( self::row( self::OPTION )['late'] ?? array() );
		self::note_of( $source_id, array( 'late' => array_values( array_unique( array_merge( $done, $kinds ) ) ) ) );
	}

	/**
	 * What a click named at its end (AB_MCP_Put_Live::said()), so that its
	 * person has read of it: from the next report on, one this site saved
	 * after the copy did is named no more, also where that was before it was
	 * named first (locked()). A report alone notes nothing: a fetching can
	 * make two, or end before the person sees it.
	 *
	 * @param string $source_id The source of the confirmed key.
	 * @param array  $names     What it named, by kind|ref on the copy.
	 */
	public static function said( $source_id, array $names ) {
		$told = (array) ( self::row( self::OPTION )['told'] ?? array() );
		$now  = array_replace( $told, array_fill_keys( array_keys( array_intersect_key( $told, $names ) ), 0 ) );
		if ( $now !== $told ) {
			self::note_of( $source_id, array( 'told' => $now ) );
		}
	}

	/**
	 * What was removed on the copy with this source before its first
	 * fetching, as the newest report still proves it (used(), still());
	 * empty for none, also where the row does not read. Reads the row only.
	 *
	 * @param string $source_id The source of the confirmed key.
	 * @return array<string,string> As removed().
	 */
	public static function removed_on( $source_id ) {
		$bound = self::row( self::OPTION );
		return '' !== (string) $source_id && $source_id === ( $bound['source_id'] ?? null ) && is_array( $bound['removed'] ?? null ) ? $bound['removed'] : array();
	}

	/**
	 * Of removed_on() only what a newer report proves again: what is on the
	 * copy again, or was changed on this site, never comes back to it.
	 *
	 * @param string               $source_id The source of the confirmed key.
	 * @param array<string,string> $removed   removed() of the report.
	 */
	public static function still( $source_id, array $removed ) {
		$had = self::removed_on( $source_id );
		$now = array_intersect_key( $had, $removed );
		if ( count( $now ) < count( $had ) ) {
			self::note_of( $source_id, array( 'removed' => $now ) );
		}
	}

	/**
	 * The first fetching of the copy with this source paired what it could:
	 * its state is used up, and only its times are asked from now on (dates).
	 * What it says of the time before stays in its row
	 * (removed()), as long as each report proves it again (still()) and until
	 * the next copy reports (bind()).
	 *
	 * @param string               $source_id The source of the confirmed key.
	 * @param array<string,string> $removed   removed().
	 * @param string[]             $late      The pair kinds nothing is left of for a later fetching (late()).
	 * @param array[]              $came      At the arrival of the copy (AB_MCP_Sync_Pickup::arrival()) its lines.
	 */
	public static function used( $source_id, array $removed = array(), array $late = array(), array $came = array() ) {
		$gid = self::group( $source_id );
		if ( ! is_string( $gid ) || '' === $gid ) {
			return;
		}
		$arrived = array();
		foreach ( self::settings( $came ) as $key => $line ) {
			$arrived[ hash( 'sha256', $key ) ] = $line['hash'];
		}
		self::note_of( $source_id, array( 'gid' => null, 'dates' => $gid, 'removed' => $removed, 'late' => $late, 'arrived' => $arrived ) );
		self::clean();
	}

	/**
	 * Fields of the row of the copy with this source written anew, the others
	 * as they are; one that holds nothing goes. Nothing where the row is of
	 * another copy by now, or does not read.
	 *
	 * @param string $source_id The source.
	 * @param array  $fields    gid, dates, removed, late, arrived, told.
	 */
	private static function note_of( $source_id, array $fields ) {
		$bound = self::row( self::OPTION );
		if ( '' !== (string) $source_id && $source_id === ( $bound['source_id'] ?? null ) ) {
			update_option( self::OPTION, array( 'source_id' => (string) $source_id ) + array_filter( $fields + $bound ), false );
		}
	}

	/**
	 * Keep where the noting stands.
	 *
	 * @param array $row The row of OPTION_TAKING.
	 */
	private static function note( array $row ) {
		update_option( self::OPTION_TAKING, $row, false );
	}

	/**
	 * A row of this class, past every cache: empty for none, null where the
	 * database does not say.
	 *
	 * @param string $name Option name.
	 * @return array|null
	 */
	private static function row( $name ) {
		$row = AB_MCP_Sync_Order::row_read( $name );
		if ( false === $row ) {
			return null;
		}
		$row = is_string( $row ) ? maybe_unserialize( $row ) : null;
		return is_array( $row ) ? $row : array();
	}

	/**
	 * The classes of the inventory and its reader.
	 */
	private static function load() {
		require_once dirname( __DIR__ ) . '/class-transfer.php';
		AB_MCP_Transfer::load();
		require_once __DIR__ . '/class-sync-export.php';
		require_once __DIR__ . '/class-sync-env.php';
		require_once __DIR__ . '/class-sync-decision.php';
	}

	/**
	 * Seconds, from the clock of the budget.
	 *
	 * @return float
	 */
	private static function now() {
		return null === self::$clock ? microtime( true ) : (float) call_user_func( self::$clock );
	}
}
