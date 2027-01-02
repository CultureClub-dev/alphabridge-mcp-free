<?php
/**
 * The kinds of the database (Z8, decisions 11, 12, 25 and 27 of the plan of
 * 01.11.2026): post, term, menu (with its items), widget_area, custom_css
 * and option, as far as this branch builds them — the inventory of one side
 * and the canonical form of one object (contract A). Every method that
 * writes, or asks for rights to write, answers that it is not in this
 * version (ab_mcp_sync_not_in_branch); the takeover writes from branch 8 on.
 *
 * What a kind reads it reads from the rows (AB_MCP_Sync_Rows); what it
 * leaves out is AB_MCP_Sync_Exclusions' (the columns and meta WordPress
 * writes by itself, group B) and what the credential check calls B9
 * (AB_MCP_Sync_Credentials). An object of a type the table locks
 * (AB_MCP_Sync_Kinds::OWNERSHIP with a stage: a post type or taxonomy of a
 * plugin, a changeset, a font) is listed with that lock and its hash, so
 * the report can name it with its stage; an object of another kind is left
 * to that kind.
 *
 * The objects of the inventory: kind (the pair kind: post, term, menu,
 * menu_item, widget_area, custom_css, option), ref (the object in the ID
 * space of this site), identity (what names it apart from its id), status
 * (z8; locked when a lock applies; b9, guarded, unreachable for options),
 * hash, size, refs, possible, locks, credentials, complete.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-sync-kind.php';
require_once __DIR__ . '/class-sync-kinds.php';
require_once __DIR__ . '/class-sync-exclusions.php';
require_once __DIR__ . '/class-sync-rows.php';
require_once __DIR__ . '/class-sync-canon.php';
require_once __DIR__ . '/class-sync-json.php';
require_once __DIR__ . '/class-sync-refs.php';
require_once __DIR__ . '/class-sync-field-refs.php';
require_once __DIR__ . '/class-sync-forms.php';
require_once __DIR__ . '/class-sync-acf.php';
require_once __DIR__ . '/class-sync-credentials.php';
require_once __DIR__ . '/class-sync-net.php';
require_once __DIR__ . '/class-sync-option-schema.php';
require_once __DIR__ . '/class-sync-builder-lock.php';
require_once __DIR__ . '/class-sync-inventory.php';
require_once __DIR__ . '/class-sync-identity.php';
require_once __DIR__ . '/class-sync-media.php';
require_once __DIR__ . '/class-sync-widget-times.php';
require_once __DIR__ . '/class-sync-widget-struck.php';

/**
 * Class AB_MCP_Sync_Db_Kind: what the kinds of the database share.
 */
abstract class AB_MCP_Sync_Db_Kind implements AB_MCP_Sync_Kind {

	/** Rows per query of an inventory. */
	const PAGE = 100;

	/** @return int Contents (AB_MCP_Sync_Kinds::PHASES). */
	public function phase() {
		return 5;
	}

	/**
	 * The canonical form of one object: the same (kind, ref) the inventory
	 * gives it.
	 *
	 * @param mixed $object array( 'kind' => pair kind (pair_kinds(); the
	 *                      kind itself when left out), 'ref' => ref,
	 *                      'source' => AB_MCP_Sync_Inventory::source() ).
	 * @return array|WP_Error The result of AB_MCP_Sync_Canon::finish(), with the form.
	 */
	public function canonical( $object ) {
		if ( ! is_array( $object ) || ! isset( $object['ref'], $object['source'] ) || ! is_array( $object['source'] ) ) {
			return new WP_Error( 'ab_mcp_sync_object_invalid', 'canonical() takes array( \'kind\' => …, \'ref\' => …, \'source\' => AB_MCP_Sync_Inventory::source() ). Use that form.' );
		}
		$pair = isset( $object['kind'] ) ? (string) $object['kind'] : $this->kind();
		if ( ! in_array( $pair, $this->pair_kinds(), true ) ) {
			return new WP_Error( 'ab_mcp_sync_object_invalid', sprintf( 'The kind %1$s has no objects of the pair kind %2$s. Use one of %3$s.', $this->kind(), $pair, implode( ', ', $this->pair_kinds() ) ) );
		}
		$result = $this->read( (string) $object['ref'], $object['source'], $pair );
		if ( null === $result ) {
			/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference. */
			return new WP_Error( 'ab_mcp_sync_object_missing', sprintf( __( 'The %1$s %2$s is not on this site. Use the inventory to see which objects are.', 'alphabridge-mcp' ), $this->kind(), (string) $object['ref'] ), array( 'ref' => (string) $object['ref'] ) );
		}
		return $result;
	}

	/**
	 * The pair kinds of this kind's objects: the kind of the inventory
	 * objects, with one form of ref each that inventory(), canonical() and
	 * read() understand alike.
	 *
	 * @return string[]
	 */
	public function pair_kinds() {
		return array( $this->kind() );
	}

	/**
	 * One object, read and canonical.
	 *
	 * @param string $ref    Ref, as the inventory gives it.
	 * @param array  $source Source.
	 * @param string $pair   Pair kind (pair_kinds()).
	 * @return array|WP_Error|null Null when it is not there.
	 */
	abstract protected function read( $ref, array $source, $pair );

	/** {@inheritdoc} */
	public function export( array $refs ) {
		return $this->not_here( 'export' );
	}

	/** {@inheritdoc} */
	public function rights( $op, $ref ) {
		return $this->not_here( 'rights' );
	}

	/** {@inheritdoc} */
	public function core_effects( $op ) {
		return $this->not_here( 'core_effects' );
	}

	/** {@inheritdoc} */
	public function fields() {
		return $this->not_here( 'fields' );
	}

	/** {@inheritdoc} */
	public function parts( array $payload ) {
		return $this->not_here( 'parts' );
	}

	/** {@inheritdoc} */
	public function backup( array $part ) {
		return $this->not_here( 'backup' );
	}

	/** {@inheritdoc} */
	public function write( array $part ) {
		return $this->not_here( 'write' );
	}

	/** {@inheritdoc} */
	public function read_back( array $part ) {
		return $this->not_here( 'read_back' );
	}

	/** {@inheritdoc} */
	public function restore_part( array $part ) {
		return $this->not_here( 'restore_part' );
	}

	/** {@inheritdoc} */
	public function post_write( array $parts ) {
		return $this->not_here( 'post_write' );
	}

	/** {@inheritdoc} */
	public function verify( array $pair ) {
		return $this->not_here( 'verify' );
	}

	/**
	 * @param string $method Method of contract A.
	 * @return WP_Error
	 */
	protected function not_here( $method ) {
		return new WP_Error(
			'ab_mcp_sync_not_in_branch',
			sprintf( 'The kind %1$s has no %2$s() in this version: the takeover writes from branch 8 of Z8 on. Use AB_MCP_Sync_Inventory to read and compare the kind meanwhile.', $this->kind(), $method ),
			array(
				'kind'   => $this->kind(),
				'method' => $method,
				'stage'  => 'Z8',
			)
		);
	}

	/**
	 * The meta rows of an object as the canonical form holds them: by key
	 * (bytes) and meta_id, without the excluded keys and the B9 rows, each
	 * value through $schema or as a stored value with its whole numbers
	 * noted as possible references.
	 *
	 * @param array    $rows   Meta rows (AB_MCP_Sync_Rows::meta()); seen, the value as the checks read it, where it is another (AB_MCP_Sync_Forms::seen()).
	 * @param array    $ctx    Context.
	 * @param array    $acc    Accumulator.
	 * @param string   $kind   Kind.
	 * @param bool     $post   Whether these are post meta (the exclusions of post meta apply).
	 * @param callable $schema function( string $key, string $raw, array &$acc ): mixed|null.
	 * @param callable $unpack function( string $key, string $raw ): array|null, a value the checks read unpacked (AB_MCP_Sync_Builder_Lock::unpacked()).
	 * @return array
	 */
	protected static function meta_form( array $rows, array $ctx, array &$acc, $kind, $post, $schema = null, $unpack = null ) {
		usort(
			$rows,
			static function ( $a, $b ) {
				return array( strcmp( $a['key'], $b['key'] ), $a['meta_id'] ) <=> array( 0, $b['meta_id'] );
			}
		);
		$out = array();
		foreach ( $rows as $row ) {
			if ( $post && AB_MCP_Sync_Exclusions::post_meta( $row['key'] ) ) {
				continue;
			}
			$at   = 'meta:' . $row['key'];
			$mark = AB_MCP_Sync_Net::mark( $acc );
			$tree = null === $unpack ? null : call_user_func( $unpack, $row['key'], $row['value'] );
			$seen = $row['seen'] ?? $row['value'];
			if ( ! AB_MCP_Sync_Credentials::note( $acc, $kind, $at, AB_MCP_Sync_Credentials::unit( $row['key'], $tree ?? $seen ) ) ) {
				continue;
			}
			$value = null === $schema ? null : call_user_func_array( $schema, array( $row['key'], $row['value'], &$acc ) );
			if ( null === $value ) {
				$value = AB_MCP_Sync_Canon::value( $row['value'], $ctx, $acc, $kind, $at, AB_MCP_Sync_Refs::possible_leaf( $acc, $at ) );
			}
			// The net over the raw value, after the readers of the unit: a
			// meta value as WordPress reads it, unpacked (branch 11b).
			if ( null === $tree ) {
				AB_MCP_Sync_Net::check( $acc, $mark, $kind, $at, $seen, $ctx, true, true );
			} else {
				AB_MCP_Sync_Elementor::net( $acc, $mark, $kind, $at, $row['value'], $tree, $ctx, true );
			}
			$out[] = array( $row['key'], $value );
		}
		return $out;
	}

	/**
	 * An id column or value as a reference marker, only in the spelling of
	 * AB_MCP_Sync_Canon::id_spelling(); another form locks the object
	 * (*:reference_spelling); 0 or empty as it is.
	 *
	 * @param string $space    post or term.
	 * @param mixed  $raw      Value as stored (a text; an int or a float in
	 *                         an unpacked value).
	 * @param array  $acc      Accumulator.
	 * @param string $at       Where.
	 * @param string $strength strong or weak (decision 16).
	 * @return mixed
	 */
	protected static function id_ref( $space, $raw, array &$acc, $at, $strength = 'strong' ) {
		$id = AB_MCP_Sync_Canon::id_spelling( $raw );
		if ( null === $id ) {
			AB_MCP_Sync_Canon::spelling( $acc, $at );
		}
		if ( ! $id ) {
			return is_int( $raw ) || is_string( $raw ) ? (string) $raw : $raw;
		}
		$acc['refs'][] = array(
			'space'    => $space,
			'id'       => $id,
			'at'       => (string) $at,
			'strength' => $strength,
		);
		return AB_MCP_Sync_Canon::ref( $space, $id );
	}

	/**
	 * A meta value of a post or an attachment that names one object by its id
	 * (the featured image, the image an audio or a video shows, a field of
	 * AB_MCP_Sync_Field_Refs or of ACF) as a strong reference; of a text field
	 * of ACF its form as content, and of the reference beside a field of ACF
	 * how this site reads it; null for any other.
	 *
	 * @param string $key    Meta key.
	 * @param string $raw    As stored.
	 * @param array  $acc    Accumulator.
	 * @param array  $fields AB_MCP_Sync_Acf::fields() of the post.
	 * @param array  $ctx    Context.
	 * @return mixed
	 */
	protected static function field_form( $key, $raw, array &$acc, array $fields = array(), array $ctx = array() ) {
		$mark = AB_MCP_Sync_Acf::mark( $fields, $key, $raw );
		if ( null !== $mark ) {
			return $mark;
		}
		if ( AB_MCP_Sync_Acf::is_content( $fields, $key, $raw ) ) {
			return AB_MCP_Sync_Refs::content( $raw, $ctx, $acc, 'post', 'meta:' . $key );
		}
		$list = AB_MCP_Sync_Acf::list_form( $fields, $key, $raw, $ctx, $acc );
		if ( null !== $list ) {
			return $list;
		}
		$field  = $fields[ $key ] ?? array();
		$target = AB_MCP_Sync_Acf::target( $field[1] ?? '' );
		$id     = null === $target ? null : AB_MCP_Sync_Field_Refs::id( $raw );
		if ( null !== $target && ( null === $id || isset( $field[2] ) ) ) {
			// Not one plain number: no reference, and never written (AB_MCP_Sync_Post_Writer::number_of()).
			// As a step read it: a reference where it was one then, also where what it names is gone.
			return empty( $id ) || empty( $field[2] ) ? null : self::id_ref( $target['space'], $raw, $acc, 'meta:' . $key );
		}
		$space = '_thumbnail_id' === $key ? 'post' : AB_MCP_Sync_Field_Refs::space( $key, $raw, $acc, $target );
		return null === $space ? null : self::id_ref( $space, $raw, $acc, 'meta:' . $key );
	}

	/**
	 * Note the lock of a type the table locks (a stage in OWNERSHIP).
	 *
	 * @param array $acc    Accumulator.
	 * @param array $answer Answer of AB_MCP_Sync_Kinds::post_type() or ::taxonomy().
	 */
	protected static function type_lock( array &$acc, array $answer ) {
		if ( 'locked' === $answer['status'] ) {
			$acc['locks'][] = array(
				'key'    => $answer['key'],
				'stage'  => $answer['stage'],
				'reason' => $answer['reason'],
				'at'     => 'type',
			);
		}
	}

	/**
	 * The terms of an object (term_relationships): a reference for a term
	 * object, the slug for a taxonomy that is part of the object's identity
	 * (post_format, wp_theme, wp_template_part_area); nav_menu left to the
	 * menu kind.
	 *
	 * @param array $terms AB_MCP_Sync_Rows::object_terms().
	 * @param array $acc   Accumulator.
	 * @return array A set.
	 */
	protected static function terms_form( array $terms, array &$acc ) {
		$items = array();
		foreach ( $terms as $term ) {
			$answer = AB_MCP_Sync_Kinds::taxonomy( $term['taxonomy'] );
			if ( 'menu' === $answer['kind'] ) {
				continue;
			}
			if ( 'post' === $answer['kind'] ) {
				$items[] = array(
					't'    => $term['taxonomy'],
					'slug' => $term['slug'],
					'o'    => $term['term_order'],
				);
				continue;
			}
			$items[] = array(
				't' => $term['taxonomy'],
				'r' => self::id_ref( 'term', (string) $term['term_id'], $acc, 'term:' . $term['taxonomy'] ),
				'o' => $term['term_order'],
			);
		}
		return AB_MCP_Sync_Canon::set( $items );
	}

	/**
	 * The stored array of an option, unpacked; array() when there is none.
	 *
	 * @param string $name Option name.
	 * @return array|null Null when it could not be read or unpacked.
	 */
	protected static function option_array( $name ) {
		$row = AB_MCP_Sync_Rows::option( $name );
		if ( null === $row ) {
			return null;
		}
		if ( false === $row ) {
			return array();
		}
		$read = AB_MCP_Sync_Canon::unserialized( $row['value'] );
		if ( ! $read['ok'] && 0 === strpos( (string) $name, 'theme_mods_' ) && self::header_rows() ) {
			$read = AB_MCP_Sync_Canon::theme_row( $row['value'] );
		}
		if ( ! $read['ok'] ) {
			return null;
		}
		return is_array( $read['value'] ) ? $read['value'] : array();
	}

	/** @var bool|null Whether the site this one reads for announced that it writes rows of a theme with a header image (for_header_rows()); null where it reads for itself. */
	private static $header_rows = null;

	/**
	 * Whether the menus and the additional CSS, which have their place in the
	 * row of the settings of a theme, are read where that row holds a header
	 * image, which WordPress stores as an object (AB_MCP_Sync_Canon::
	 * theme_row()). Only where the row can be written like that as well: the
	 * writers of this site say it (the rule header_rows() of both), as an
	 * older AlphaBridge Pro refuses such a row in the middle of its run; the
	 * copy reads it for a live site that announced it (AB_MCP_Sync_Order::
	 * HEADER_ROWS), whatever writers the copy has itself. Else both stay as not
	 * read whole.
	 *
	 * @return bool
	 */
	public static function header_rows() {
		if ( null !== self::$header_rows ) {
			return self::$header_rows;
		}
		require_once __DIR__ . '/class-sync-engine.php';
		foreach ( array( 'menu', 'custom_css' ) as $kind ) {
			$ask = array( AB_MCP_Sync_Engine::writer( $kind, '' ), 'header_rows' );
			if ( null === $ask[0] || ! is_callable( $ask ) || true !== call_user_func( $ask ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Run something that reads this site for a live site that announced whether
	 * it writes such rows (header_rows()).
	 *
	 * @param bool     $open Whether it announced it.
	 * @param callable $run  What reads.
	 * @return mixed What it gives.
	 */
	public static function for_header_rows( $open, callable $run ) {
		$was               = self::$header_rows;
		self::$header_rows = true === $open;
		try {
			return $run();
		} finally {
			self::$header_rows = $was;
		}
	}

	/**
	 * A meta row of the content of a line in the form this kind checks it
	 * (the credential check and the net over the raw value, as the kind
	 * read it to make its form): its name for the credential check and its
	 * value. AB_MCP_Sync_Export::checked_content() checks the finished
	 * content through it, so that both read the same input (Codex round 4
	 * of branch 11, B). A row of meta of a post, a term, a menu, a menu
	 * item or an attachment: its key and its value as stored (meta_form()
	 * reads the same, a serialized value as its text, which the net reads
	 * unpacked as WordPress reads it: AB_MCP_Sync_Net::check() with
	 * $stored, in meta_form() and in the export alike; branch 11b).
	 *
	 * @param string $key    The first field of the row (a meta key).
	 * @param mixed  $stored The second, as the content carries it.
	 * @return array{0:string,1:mixed} The name and the value to check.
	 */
	public static function checked_meta( $key, $stored ) {
		return array( (string) $key, $stored );
	}

	/**
	 * Whether a column of the row of the content of a line holds a value
	 * WordPress unpacks as it reads it (maybe_unserialize()), which the net
	 * then reads unpacked (AB_MCP_Sync_Net::check() with $stored; branch
	 * 11b): the kind and AB_MCP_Sync_Export::checked_content() ask the same
	 * here, so that both read the same form. No column of a post, a term, a
	 * menu, an item, an area or a CSS is one: WordPress hands those out as
	 * they are stored.
	 *
	 * @param string $column A column of the row of the content.
	 * @return bool
	 */
	public static function stored_column( $column ) {
		return false;
	}

	/**
	 * The theme mods of the active stylesheet (its option row).
	 *
	 * @return array|null
	 */
	protected static function active_theme_mods() {
		$row = AB_MCP_Sync_Rows::option( 'stylesheet' );
		if ( null === $row ) {
			return null;
		}
		return false === $row || '' === $row['value'] ? array() : self::option_array( 'theme_mods_' . $row['value'] );
	}
}

/**
 * Class AB_MCP_Sync_Kind_Post: posts of the core types (A1, A6, A10, the fonts A20).
 */
class AB_MCP_Sync_Kind_Post extends AB_MCP_Sync_Db_Kind {

	/** @return string */
	public function kind() {
		return 'post';
	}

	/** @return string[] */
	public function responsibility() {
		return array( 'post_type:post', 'post_type:page', 'post_type:wp_block', 'post_type:wp_template', 'post_type:wp_template_part', 'post_type:wp_global_styles', 'post_type:wp_navigation', 'post_type:wpcf7_contact_form', 'post_type:wpforms', 'post_type:popup', 'post_type:popup_theme', 'post_type:wp_font_family', 'post_type:wp_font_face', 'taxonomy:post_format', 'taxonomy:wp_theme', 'taxonomy:wp_template_part_area' );
	}

	/**
	 * Every post of a type this kind takes over or the table locks.
	 *
	 * @param mixed      $source AB_MCP_Sync_Inventory::source().
	 * @param mixed|null $cursor array( 'after' => id ).
	 * @return array|WP_Error
	 */
	public function inventory( $source, $cursor ) {
		$after   = is_array( $cursor ) && isset( $cursor['after'] ) ? (int) $cursor['after'] : 0;
		$objects = array();
		// Rows read in this call: the budget is asked after each, whether
		// it gave an object or not, so a long run of rows no object comes
		// from ends in time as well, and the cursor goes on past them.
		$seen    = 0;
		while ( true ) {
			$ids = AB_MCP_Sync_Rows::post_ids( null, $after, self::PAGE );
			if ( null === $ids ) {
				return AB_MCP_Sync_Inventory::unreadable( 'posts' );
			}
			foreach ( $ids as $row ) {
				if ( $seen > 0 && AB_MCP_Sync_Inventory::out_of_time( $source ) ) {
					return array( 'objects' => $objects, 'cursor' => array( 'after' => $after ) );
				}
				$after  = $row['ID'];
				++$seen;
				$answer = AB_MCP_Sync_Kinds::post_type( $row['post_type'] );
				if ( 'post' !== $answer['kind'] && ! ( null === $answer['kind'] && 'locked' === $answer['status'] ) ) {
					continue;
				}
				$result = $this->read( (string) $row['ID'], $source, 'post' );
				if ( is_array( $result ) ) {
					$objects[] = AB_MCP_Sync_Inventory::entry( $result );
				}
			}
			if ( count( $ids ) < self::PAGE ) {
				return array( 'objects' => $objects, 'cursor' => null );
			}
		}
	}

	/** {@inheritdoc} */
	protected function read( $ref, array $source, $pair ) {
		$id   = (int) $ref;
		$rows = self::rows( $id );
		if ( null === $rows ) {
			return null;
		}
		$object = self::canonical_of( $id, $rows, $source );
		return is_wp_error( $object ) ? $object : self::with_before( $object, $id, $rows, $source );
	}

	/**
	 * An object read with the hash it has as the version before read it
	 * (before), only where that is another one: where it has a field that
	 * version compared and this one does not
	 * (AB_MCP_Sync_Exclusions::COMPARED_BEFORE), the gallery of Radius Team, or
	 * fields of ACF at a type of its own. A copy says besides which it had with
	 * fewer visits (with_fewer_visits()): who only opened a post there did not
	 * change it.
	 *
	 * @param array $object canonical_of().
	 * @param int   $id     Post id.
	 * @param array $rows   rows().
	 * @param array $source Source.
	 * @return array
	 */
	private static function with_before( array $object, $id, array $rows, array $source ) {
		$meta = (array) $rows['meta'];
		$type = (string) ( $rows['row']['post_type'] ?? '' );
		if ( AB_MCP_Sync_Popups::is( $type ) ) {
			// A popup read anew as both versions before read it, with what this one leaves out.
			$read = static fn() => self::canonical_of( $id, (array) self::rows( $id ), $source );
			$was  = array_filter( array( AB_MCP_Sync_Popups::as_before( $read ), AB_MCP_Sync_Forms::as_before( $read ) ), static fn( $one ): bool => is_array( $one ) && ! empty( $one['complete'] ) );
			$was  = array_values( array_diff( array_unique( array_column( $was, 'hash' ) ), array( $object['hash'] ) ) );
			return $object + ( array() === $was ? array() : array( 'before' => $was ) );
		}
		$keys = array_merge( AB_MCP_Sync_Exclusions::COMPARED_BEFORE, array( AB_MCP_Sync_Field_Refs::TEAM ) );
		if ( array() === array_intersect( $keys, array_column( $meta, 'key' ) ) && ( '' === AB_MCP_Sync_Types::of( $type ) || array() === AB_MCP_Sync_Acf::fields( $meta, $type ) ) ) {
			return $object;
		}
		$was = AB_MCP_Sync_Forms::as_before( static fn() => self::canonical_of( $id, $rows, $source ) );
		if ( ! is_array( $was ) || empty( $was['complete'] ) || $was['hash'] === $object['hash'] ) {
			return $object;
		}
		return $object + array( 'before' => array_merge( array( $was['hash'] ), AB_MCP_Sync_Types::$answers ? self::with_fewer_visits( $was['form'] ) : array() ) );
	}

	/** How many visits of a post on the copy with_fewer_visits() takes back. */
	const VISITS = 20;

	/**
	 * The hashes a post had before its last visits, one for each, as Visual
	 * Portfolio counts them: from 1, and without the field before the first.
	 *
	 * @param array $form Its canonical form as the version before read it.
	 * @return string[]
	 */
	private static function with_fewer_visits( array $form ) {
		$out = array();
		foreach ( $form['meta'] as $i => $node ) {
			$now = AB_MCP_Sync_Exclusions::COMPARED_BEFORE[0] === $node[0] && is_string( $node[1] ) ? (int) AB_MCP_Sync_Canon::id_spelling( $node[1] ) : 0;
			for ( $less = $now - 1; $less >= max( 0, $now - self::VISITS ); $less-- ) {
				$was = $form;
				if ( $less > 0 ) {
					$was['meta'][ $i ][1] = (string) $less;
				} else {
					array_splice( $was['meta'], $i, 1 );
				}
				$out[] = AB_MCP_Sync_Canon::hash( $was );
			}
		}
		return $out;
	}

	/**
	 * The rows of a post, read once: the canonical form and the content of
	 * a package of objects come from the same reading, so the hash the
	 * production site checks belongs to the content it writes (Codex round
	 * 1 of branch 8, A4).
	 *
	 * @param int $id Post id.
	 * @return array{row:array|null,meta:array|null,tax:array|null,old?:bool}|null Null where the post is not there; a null member where its table could not be read. Of a popup without what is each site's own, with old (AB_MCP_Sync_Popups::rows()).
	 */
	protected static function rows( $id ) {
		$row = AB_MCP_Sync_Rows::post( (int) $id );
		if ( false === $row ) {
			return null;
		}
		$meta = AB_MCP_Sync_Rows::meta( 'post', (int) $id );
		$tax  = AB_MCP_Sync_Rows::object_terms( (int) $id );
		if ( null !== $meta && null !== $tax && AB_MCP_Sync_Popups::is( $row['post_type'] ?? null ) ) {
			return array( 'row' => $row ) + AB_MCP_Sync_Popups::rows( $row['post_type'], $meta, $tax );
		}
		return array(
			'row'  => $row,
			'meta' => AB_MCP_Sync_Exclusions::without_counts( $row['post_type'] ?? '', $meta ),
			'tax'  => $tax,
		);
	}

	/**
	 * The canonical form of a post from its rows (read()).
	 *
	 * @param int   $id     Post id.
	 * @param array $rows   rows().
	 * @param array $source Source.
	 * @return array|WP_Error
	 */
	private static function canonical_of( $id, array $rows, array $source ) {
		$acc  = AB_MCP_Sync_Canon::acc();
		$ctx  = $source['ctx'];
		$row  = $rows['row'];
		$meta = $rows['meta'];
		$tax  = $rows['tax'];
		if ( null === $row || null === $meta || null === $tax ) {
			$acc['unread'][] = null === $row ? 'posts' : ( null === $meta ? 'postmeta' : 'term_relationships' );
			return AB_MCP_Sync_Canon::finish( 'post', (string) $id, array(), array(), $acc );
		}
		// The address it had before a request ended with it on its way into the trash (AB_MCP_Sync_Engine::take_out()).
		$row = ( isset( $source['address'] ) ? array( 'post_name' => (string) $source['address'] ) : array() ) + $row;
		$of_form = AB_MCP_Sync_Forms::is( $row['post_type'] );
		// An entry a visitor sent in stays, whatever its type.
		$sent = AB_MCP_Sync_Types::sent_in( $row['post_type'], $meta );
		self::type_lock( $acc, AB_MCP_Sync_Kinds::post_type( $sent ? '*' : $row['post_type'] ) );
		foreach ( $of_form ? $meta : array() as $i => $one ) {
			$meta[ $i ]['seen'] = AB_MCP_Sync_Forms::seen( $row['post_type'], $one['key'], $one['value'] );
			if ( ! in_array( $one['key'], AB_MCP_Sync_Forms::TYPES[ $row['post_type'] ]['fields'], true ) && ! AB_MCP_Sync_Exclusions::post_meta( $one['key'] ) ) {
				AB_MCP_Sync_Canon::lock( $acc, 'post', 'meta_without_rule', 'meta:' . $one['key'] );
			}
		}
		AB_MCP_Sync_Builder_Lock::note( $acc, $row, $meta );
		$row = self::seen( $row, $meta );
		// The fields of ACF as this site reads them now, or as the step of a run read them (AB_MCP_Sync_Acf::source()).
		$fields = $source['acf'] ?? AB_MCP_Sync_Acf::fields( $meta, $row['post_type'] );
		$form   = array(
			'row'   => self::row_form( $row, $ctx, $acc ),
			'meta'  => self::meta_form(
				$meta,
				$ctx,
				$acc,
				'post',
				true,
				static function ( $key, $raw, &$acc ) use ( $fields, $ctx, $row ) {
					return AB_MCP_Sync_Popups::form( $row['post_type'], $key, $raw, $ctx, $acc ) ?? AB_MCP_Sync_Elementor::form( $key, $raw, $ctx, $acc ) ?? self::field_form( $key, $raw, $acc, $fields, $ctx );
				},
				static fn( $key, $raw ) => AB_MCP_Sync_Builder_Lock::unpacked( $row, $meta, $key, $raw )
			),
			'terms' => self::terms_form( $tax, $acc ),
		);
		AB_MCP_Sync_Builder_Lock::unread( $acc, $row, $meta );
		$theme = '';
		foreach ( $tax as $term ) {
			if ( 'wp_theme' === $term['taxonomy'] ) {
				$theme = $term['slug'];
			}
		}
		// One of the same title made on the other site is another form.
		$theme = $of_form ? AB_MCP_Sync_Forms::name( $id, $row, $meta ) : $theme;
		// The type of another plugin is another one, whatever its name.
		$theme = ! $sent && AB_MCP_Sync_Types::goes( $row['post_type'] ) ? AB_MCP_Sync_Types::of( $row['post_type'] ) : $theme;
		$identity = array(
			'post_type' => $row['post_type'],
			'post_name' => $row['post_name'],
			'theme'     => $theme,
		);
		// Its language where the rows of the site say one (Polylang, WPML;
		// Codex round 3, B2): translations may share a slug.
		$language = AB_MCP_Sync_Identity::language( 'post', $id, $ctx );
		if ( '' !== $language ) {
			$identity['language'] = null === $language ? '?' : (string) $language;
		}
		// The elements a visitor sees it through, beside its form like the time of its last save.
		$used = AB_MCP_Sync_Elementor::used( $meta );
		// The forms of other plugins it shows, each with its entry on this site.
		$forms = AB_MCP_Sync_Forms::named( $of_form ? array() : array( $row['post_content'] ), $acc, 'post_content' );
		return self::with_modified( AB_MCP_Sync_Canon::finish( 'post', (string) $id, $identity, $form, $acc ), $row ) + ( array() === $used ? array() : array( 'builder' => $used ) ) + ( array() === $forms ? array() : array( 'forms' => $forms ) ) + AB_MCP_Sync_Forms::quiet( $row, $meta ) + AB_MCP_Sync_Popups::said( $id, $row, $meta, ! empty( $rows['old'] ) );
	}

	/**
	 * The row of a post without the text Elementor made of its tree
	 * (AB_MCP_Sync_Elementor::shown()): post_content stays, empty, since a
	 * package without it is refused; the site it goes to makes its own
	 * (AB_MCP_Sync_Post_Writer::with_text()).
	 *
	 * @param array $row  Row.
	 * @param array $meta Its meta rows.
	 * @return array
	 */
	private static function seen( array $row, array $meta ) {
		return ( null === AB_MCP_Sync_Elementor::shown( $meta ) ? array() : array( 'post_content' => '' ) ) + $row;
	}

	/**
	 * An object read with the time of the last save of its post beside its
	 * form (modified, AB_MCP_Sync_Rows::modified_at()), only where the row
	 * holds a time; never in the form, its hash or its mapped forms. Only a
	 * line of the inventory the order announced it for carries it on
	 * (AB_MCP_Sync_Export::line()).
	 *
	 * @param array $object AB_MCP_Sync_Canon::finish().
	 * @param array $row    The row of the post.
	 * @return array
	 */
	protected static function with_modified( array $object, array $row ) {
		$at = AB_MCP_Sync_Rows::modified_at( $row['post_modified_gmt'] ?? null );
		if ( $at > 0 ) {
			$object['modified'] = $at;
		}
		return $object;
	}

	/**
	 * The objects of a package of objects (branch 8, AB_MCP_Sync_Export::
	 * make_objects()): each post read as the inventory reads it (read():
	 * identity, canonical form, hash, refs, locks, credentials) with its
	 * content as the rows hold it (content()). A post that is not there is
	 * left out; the export names it as gone. So is an entry of the media
	 * library asked for as a post: it goes by its own kind only, which
	 * decides what of it stays on its site (AB_MCP_Sync_Kind_Attachment::
	 * rows()).
	 *
	 * @param array[] $refs Each: kind, ref, source (AB_MCP_Sync_Inventory::source()).
	 * @return array[]|WP_Error
	 */
	public function export( array $refs ) {
		$out = array();
		foreach ( $refs as $one ) {
			if ( ! is_array( $one ) || ! isset( $one['ref'], $one['source'] ) || ! is_array( $one['source'] ) ) {
				return new WP_Error( 'ab_mcp_sync_object_invalid', 'export() takes a list of array( \'kind\' => …, \'ref\' => …, \'source\' => AB_MCP_Sync_Inventory::source() ). Use that form.' );
			}
			$id   = (int) $one['ref'];
			$rows = self::rows( $id );
			if ( null === $rows || 'attachment' === ( $rows['row']['post_type'] ?? null ) ) {
				continue;
			}
			// The form and the content from the one reading (A4).
			$result = self::canonical_of( $id, $rows, $one['source'] );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$result['content'] = self::content_of( $rows );
			// What the content carries beyond the form (the names and slugs of
			// its terms) goes through the credential check as the form does
			// (decision 9): a credential in one holds the object, and the
			// line carries no content then (A5).
			$acc = array(
				'locks'       => $result['locks'],
				'credentials' => $result['credentials'],
			);
			foreach ( isset( $result['content']['terms'] ) ? $result['content']['terms'] : array() as $term ) {
				foreach ( array( 'name', 'slug' ) as $field ) {
					AB_MCP_Sync_Credentials::note( $acc, 'post', 'term:' . $term['taxonomy'] . ':' . $field, AB_MCP_Sync_Credentials::unit( '', (string) $term[ $field ] ) );
				}
			}
			$result['locks']       = $acc['locks'];
			$result['credentials'] = $acc['credentials'];
			$out[]                 = $result;
		}
		return $out;
	}

	/**
	 * The content of a post as a package of objects carries it and the
	 * engine writes it (branch 8): the columns of its row the canonical form
	 * compares (AB_MCP_Sync_Exclusions leaves out what WordPress writes by
	 * itself), its meta rows without the excluded keys and without the rows
	 * a credential names (B9: as the form leaves them out, they are never
	 * packed), each as stored, and its terms by taxonomy, slug, name and
	 * order. Empty where a row could not be read (the line says so: not
	 * complete, the table in unread).
	 *
	 * @param int $id Post id.
	 * @return array{row?:array<string,string>,meta?:array[],terms?:array[]}
	 */
	public static function content( $id ) {
		$rows = self::rows( (int) $id );
		return null === $rows ? array() : self::content_of( $rows );
	}

	/**
	 * The content of a post from its rows (content(); export() hands the
	 * rows of the one reading, A4).
	 *
	 * @param array $rows rows().
	 * @return array{row?:array<string,string>,meta?:array[],terms?:array[]}
	 */
	protected static function content_of( array $rows ) {
		$row  = $rows['row'];
		$meta = $rows['meta'];
		$tax  = $rows['tax'];
		if ( ! is_array( $row ) || null === $meta || null === $tax ) {
			return array();
		}
		$row     = self::seen( $row, $meta );
		$columns = array();
		foreach ( AB_MCP_Sync_Rows::POST_COLUMNS as $column ) {
			if ( ! AB_MCP_Sync_Exclusions::column( 'posts', $column ) ) {
				$columns[ $column ] = (string) $row[ $column ];
			}
		}
		$extra = AB_MCP_Redactor::extra_keys();
		$rows  = array();
		foreach ( $meta as $one ) {
			if ( AB_MCP_Sync_Exclusions::post_meta( $one['key'] ) || AB_MCP_Sync_Credentials::names_credential( $one['key'], $extra ) ) {
				continue;
			}
			$rows[] = array( (string) $one['key'], (string) $one['value'] );
		}
		$terms = array();
		foreach ( $tax as $one ) {
			$term    = AB_MCP_Sync_Rows::term( $one['term_id'], $one['taxonomy'] );
			$terms[] = array(
				'name'       => is_array( $term ) ? (string) $term['name'] : '',
				'slug'       => (string) $one['slug'],
				'taxonomy'   => (string) $one['taxonomy'],
				'term_id'    => (int) $one['term_id'],
				'term_order' => (int) $one['term_order'],
			);
		}
		return array(
			'meta'  => $rows,
			'row'   => $columns,
			'terms' => $terms,
		);
	}

	/**
	 * The columns of a post row without the excluded ones. Each column of
	 * the form is a unit of the credential check (decision 9: JSON,
	 * serialized, blocks and shortcodes in it).
	 *
	 * @param array  $row    Row.
	 * @param array  $ctx    Context.
	 * @param array  $acc    Accumulator.
	 * @param string $parent The strength of the reference to the parent:
	 *                       strong for a post, weak for an attachment
	 *                       (decision 16: a step of its own sets it after
	 *                       its target; branch 10).
	 * @return array
	 */
	public static function row_form( array $row, array $ctx, array &$acc, $parent = 'strong' ) {
		$out = array();
		foreach ( AB_MCP_Sync_Rows::POST_COLUMNS as $column ) {
			if ( AB_MCP_Sync_Exclusions::column( 'posts', $column ) || ( AB_MCP_Sync_Forms::is( $row['post_type'] ) && in_array( $column, AB_MCP_Sync_Forms::TYPES[ $row['post_type'] ]['columns'], true ) ) || ( 'post_name' === $column && AB_MCP_Sync_Popups::is( $row['post_type'] ) ) ) {
				continue;
			}
			$value = AB_MCP_Sync_Forms::seen( $row['post_type'], $column, $row[ $column ] );
			$mark  = AB_MCP_Sync_Net::mark( $acc );
			AB_MCP_Sync_Credentials::column( $acc, 'post', $column, $value );
			switch ( $column ) {
				case 'post_content':
					$out[ $column ] = AB_MCP_Sync_Forms::form( $row['post_type'], $row[ $column ], $ctx, $acc ) ?? AB_MCP_Sync_Refs::content( $value, $ctx, $acc, 'post', 'post_content' );
					break;
				case 'post_title':
				case 'post_excerpt':
				case 'post_content_filtered':
					$found          = AB_MCP_Sync_Refs::text_refs( $value, '' );
					$out[ $column ] = AB_MCP_Sync_Canon::text( $value, $ctx, array(), $acc, $column );
					foreach ( $found['possible'] as $p ) {
						$acc['possible'][] = array(
							'value' => $p['value'],
							'at'    => $column . ':' . $p['at'],
						);
					}
					foreach ( $found['deep'] as $deep ) {
						AB_MCP_Sync_Canon::too_deep( $acc, $column . ':' . $deep, 'post' );
					}
					break;
				case 'post_parent':
					$out[ $column ] = self::id_ref( 'post', $value, $acc, 'post_parent', 'weak' === $parent ? 'weak' : 'strong' );
					break;
				case 'post_author':
					// A column BIGINT UNSIGNED: its digits are in the spelling of an id.
					$out[ $column ] = AB_MCP_Sync_Canon::user( (int) $value, $ctx, $acc, 'post_author' );
					break;
				default:
					$out[ $column ] = $value;
			}
			// The net over the raw value, after the readers of the column.
			AB_MCP_Sync_Net::check( $acc, $mark, 'post', $column, $value, $ctx );
		}
		return $out;
	}
}

/**
 * Class AB_MCP_Sync_Kind_Term: terms of the core taxonomies (A4, A10).
 */
class AB_MCP_Sync_Kind_Term extends AB_MCP_Sync_Db_Kind {

	/** @return string */
	public function kind() {
		return 'term';
	}

	/** @return string[] */
	public function responsibility() {
		return array( 'taxonomy:category', 'taxonomy:post_tag', 'taxonomy:wp_pattern_category' );
	}

	/**
	 * Every term of a taxonomy this kind takes over or the table locks.
	 *
	 * @param mixed      $source AB_MCP_Sync_Inventory::source().
	 * @param mixed|null $cursor array( 'after' => term_taxonomy_id ).
	 * @return array|WP_Error
	 */
	public function inventory( $source, $cursor ) {
		$after   = is_array( $cursor ) && isset( $cursor['after'] ) ? (int) $cursor['after'] : 0;
		$objects = array();
		// Rows read in this call: the budget is asked after each, whether
		// it gave an object or not, so a long run of rows no object comes
		// from ends in time as well, and the cursor goes on past them.
		$seen    = 0;
		while ( true ) {
			$rows = AB_MCP_Sync_Rows::terms( null, $after, self::PAGE );
			if ( null === $rows ) {
				return AB_MCP_Sync_Inventory::unreadable( 'terms' );
			}
			foreach ( $rows as $row ) {
				if ( $seen > 0 && AB_MCP_Sync_Inventory::out_of_time( $source ) ) {
					return array( 'objects' => $objects, 'cursor' => array( 'after' => $after ) );
				}
				$after  = (int) $row['term_taxonomy_id'];
				++$seen;
				$answer = AB_MCP_Sync_Kinds::taxonomy( $row['taxonomy'] );
				if ( 'term' !== $answer['kind'] && ! ( null === $answer['kind'] && 'locked' === $answer['status'] ) ) {
					continue;
				}
				$objects[] = AB_MCP_Sync_Inventory::entry( $this->form( $row, $source ) );
			}
			if ( count( $rows ) < self::PAGE ) {
				return array( 'objects' => $objects, 'cursor' => null );
			}
		}
	}

	/** {@inheritdoc} */
	protected function read( $ref, array $source, $pair ) {
		$row = self::term_row( (int) $ref );
		if ( false === $row ) {
			return null;
		}
		if ( null === $row ) {
			$acc             = AB_MCP_Sync_Canon::acc();
			$acc['unread'][] = 'terms';
			return AB_MCP_Sync_Canon::finish( $this->kind(), (string) $ref, array(), array(), $acc );
		}
		return $this->form( $row, $source );
	}

	/**
	 * The objects of a package of objects (branch 9, AB_MCP_Sync_Export::
	 * make_objects()): each term read as the inventory reads it (form(),
	 * identity, canonical form, hash, refs, locks, credentials) with its
	 * content as the rows hold it, from the same reading: the columns the
	 * engine writes (name, slug, description, parent, term_group, taxonomy;
	 * the counter is WordPress's own), its meta rows without the rows whose
	 * key is the name of a credential (B9: as the form leaves them out, they
	 * are never packed), and no terms. A term that is not there is left out;
	 * the export names it as gone. Only the kind term: the menus (a kind of
	 * terms) are written from branch 11 on.
	 *
	 * @param array[] $refs Each: kind, ref, source (AB_MCP_Sync_Inventory::source()).
	 * @return array[]|WP_Error
	 */
	public function export( array $refs ) {
		if ( 'term' !== $this->kind() ) {
			return $this->not_here( 'export' );
		}
		$out   = array();
		$extra = AB_MCP_Redactor::extra_keys();
		foreach ( $refs as $one ) {
			if ( ! is_array( $one ) || ! isset( $one['ref'], $one['source'] ) || ! is_array( $one['source'] ) ) {
				return new WP_Error( 'ab_mcp_sync_object_invalid', 'export() takes a list of array( \'kind\' => …, \'ref\' => …, \'source\' => AB_MCP_Sync_Inventory::source() ). Use that form.' );
			}
			$row = self::term_row( (int) $one['ref'] );
			if ( false === $row ) {
				continue;
			}
			if ( null === $row ) {
				$result = $this->read( (string) $one['ref'], $one['source'], 'term' );
				if ( is_wp_error( $result ) ) {
					return $result;
				}
				$result['content'] = array();
				$out[]             = $result;
				continue;
			}
			$meta   = AB_MCP_Sync_Rows::meta( 'term', (int) $row['term_id'] );
			$result = $this->form( $row, $one['source'], $meta );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$content = array();
			if ( null !== $meta ) {
				$columns = array();
				foreach ( array( 'name', 'slug', 'term_group', 'taxonomy', 'description', 'parent' ) as $column ) {
					$columns[ $column ] = (string) $row[ $column ];
				}
				$rows = array();
				foreach ( $meta as $m ) {
					if ( AB_MCP_Sync_Credentials::names_credential( (string) $m['key'], $extra ) ) {
						continue;
					}
					$rows[] = array( (string) $m['key'], (string) $m['value'] );
				}
				$content = array(
					'meta'  => $rows,
					'row'   => $columns,
					'terms' => array(),
				);
			}
			$result['content'] = $content;
			$out[]             = $result;
		}
		return $out;
	}

	/**
	 * The one row of a term id; null when unreadable or shared by two
	 * taxonomies (a term the core did not split, which no ref names alone).
	 *
	 * @param int $term_id Term id.
	 * @return array|false|null
	 */
	protected static function term_row( $term_id ) {
		$taxonomies = AB_MCP_Sync_Rows::term_taxonomies( (int) $term_id );
		if ( null === $taxonomies ) {
			return null;
		}
		if ( array() === $taxonomies ) {
			return false;
		}
		if ( 1 !== count( $taxonomies ) ) {
			return null;
		}
		return AB_MCP_Sync_Rows::term( (int) $term_id, (string) $taxonomies[0] );
	}

	/**
	 * The canonical form of a term row.
	 *
	 * @param array      $row    Row (AB_MCP_Sync_Rows::TERM_COLUMNS).
	 * @param array      $source Source.
	 * @param array|null $meta   Its meta rows as read already (export(): the
	 *                           form and the content from one reading); false
	 *                           to read them here.
	 * @return array
	 */
	protected function form( array $row, array $source, $meta = false ) {
		$acc  = AB_MCP_Sync_Canon::acc();
		$ctx  = $source['ctx'];
		$meta = false === $meta ? AB_MCP_Sync_Rows::meta( 'term', (int) $row['term_id'] ) : $meta;
		if ( null === $meta ) {
			$acc['unread'][] = 'termmeta';
			$meta            = array();
		}
		self::type_lock( $acc, AB_MCP_Sync_Kinds::taxonomy( $row['taxonomy'] ) );
		$form = array(
			'row'  => self::term_form( $row, $ctx, $acc, $this->kind() ),
			'meta' => self::meta_form( $meta, $ctx, $acc, $this->kind(), false ),
		);
		$form     = $this->more( $row, $form, $acc );
		$identity = array(
			'taxonomy' => $row['taxonomy'],
			'slug'     => $row['slug'],
		);
		// Its language where the rows of the site say one (Codex round 3, B2).
		$language = 'term' === $this->kind() ? AB_MCP_Sync_Identity::language( 'term', (int) $row['term_id'], $ctx, (int) $row['term_taxonomy_id'] ) : '';
		if ( '' !== $language ) {
			$identity['language'] = null === $language ? '?' : (string) $language;
		}
		// The plugin of its taxonomy, as the identity of an entry names that of its type: only to the site that asks and announced what it takes, as an older one refuses a field it does not know.
		$plugin = 'term' === $this->kind() && AB_MCP_Sync_Types::$answers && AB_MCP_Sync_Forms::announced() ? AB_MCP_Sync_Types::taxonomy_of( $row['taxonomy'] ) : '';
		if ( '' !== $plugin ) {
			$identity['theme'] = $plugin;
		}
		return AB_MCP_Sync_Canon::finish( $this->kind(), (string) $row['term_id'], $identity, $form, $acc );
	}

	/**
	 * What a kind of terms adds to the form (the menu its positions).
	 *
	 * @param array $row  Row.
	 * @param array $form Form.
	 * @param array $acc  Accumulator.
	 * @return array
	 */
	protected function more( array $row, array $form, array &$acc ) {
		return $form;
	}

	/**
	 * The columns of a term without the counter; each text column a unit of
	 * the credential check (decision 9).
	 *
	 * @param array  $row  Row.
	 * @param array  $ctx  Context.
	 * @param array  $acc  Accumulator.
	 * @param string $kind Kind (term or menu).
	 * @return array
	 */
	protected static function term_form( array $row, array $ctx, array &$acc, $kind ) {
		$texts = array();
		foreach ( array( 'name', 'slug', 'description' ) as $column ) {
			$mark = AB_MCP_Sync_Net::mark( $acc );
			AB_MCP_Sync_Credentials::column( $acc, (string) $kind, $column, $row[ $column ] );
			$texts[ $column ] = 'slug' === $column ? $row[ $column ] : AB_MCP_Sync_Canon::text( $row[ $column ], $ctx, array(), $acc, $column );
			// The net over the raw value, after the readers of the column.
			AB_MCP_Sync_Net::check( $acc, $mark, (string) $kind, $column, $row[ $column ], $ctx );
		}
		return array(
			'taxonomy'    => $row['taxonomy'],
			'name'        => $texts['name'],
			'slug'        => $texts['slug'],
			'term_group'  => $row['term_group'],
			'description' => $texts['description'],
			'parent'      => self::id_ref( 'term', $row['parent'], $acc, 'parent' ),
		);
	}
}

/**
 * Class AB_MCP_Sync_Kind_Menu: menus (nav_menu terms with their positions)
 * and their items (A5), each item a pair of its own (pair kind menu_item).
 */
class AB_MCP_Sync_Kind_Menu extends AB_MCP_Sync_Kind_Term {

	/** The meta of a menu item the core writes (wp_update_nav_menu_item()), without ids. */
	const ITEM_TEXT_META = array( '_menu_item_type', '_menu_item_object', '_menu_item_target', '_menu_item_classes', '_menu_item_xfn', '_menu_item_url' );

	/** The columns of a menu item the core writes from the item's fields. */
	const ITEM_COLUMNS = array( 'post_title', 'post_excerpt', 'post_content', 'post_status', 'menu_order' );

	/** @return string */
	public function kind() {
		return 'menu';
	}

	/** @return string[] */
	public function responsibility() {
		return array( 'post_type:nav_menu_item', 'taxonomy:nav_menu', 'theme_mod:nav_menu_locations' );
	}

	/** @return string[] A menu (ref: its term id) and a menu item (ref: its post id). */
	public function pair_kinds() {
		return array( 'menu', 'menu_item' );
	}

	/**
	 * The menus, then their items.
	 *
	 * @param mixed      $source AB_MCP_Sync_Inventory::source().
	 * @param mixed|null $cursor array( 'part' => menus|items, 'after' => id ).
	 * @return array|WP_Error
	 */
	public function inventory( $source, $cursor ) {
		$part    = is_array( $cursor ) && isset( $cursor['part'] ) && 'items' === $cursor['part'] ? 'items' : 'menus';
		$after   = is_array( $cursor ) && isset( $cursor['after'] ) ? (int) $cursor['after'] : 0;
		$objects = array();
		// Rows read in this call: the budget is asked after each, whether
		// it gave an object or not, so a long run of rows no object comes
		// from ends in time as well, and the cursor goes on past them.
		$seen    = 0;
		while ( 'menus' === $part ) {
			$rows = AB_MCP_Sync_Rows::terms( array( 'nav_menu' ), $after, self::PAGE );
			if ( null === $rows ) {
				return AB_MCP_Sync_Inventory::unreadable( 'terms' );
			}
			foreach ( $rows as $row ) {
				if ( $seen > 0 && AB_MCP_Sync_Inventory::out_of_time( $source ) ) {
					return array( 'objects' => $objects, 'cursor' => array( 'part' => 'menus', 'after' => $after ) );
				}
				$after     = (int) $row['term_taxonomy_id'];
				++$seen;
				$objects[] = AB_MCP_Sync_Inventory::entry( $this->form( $row, $source ) );
			}
			if ( count( $rows ) < self::PAGE ) {
				$part  = 'items';
				$after = 0;
			}
		}
		while ( true ) {
			$ids = AB_MCP_Sync_Rows::post_ids( array( 'nav_menu_item' ), $after, self::PAGE );
			if ( null === $ids ) {
				return AB_MCP_Sync_Inventory::unreadable( 'posts' );
			}
			foreach ( $ids as $row ) {
				if ( $seen > 0 && AB_MCP_Sync_Inventory::out_of_time( $source ) ) {
					return array( 'objects' => $objects, 'cursor' => array( 'part' => 'items', 'after' => $after ) );
				}
				$after  = $row['ID'];
				++$seen;
				$result = $this->item( $row['ID'], $source );
				if ( is_array( $result ) ) {
					$objects[] = AB_MCP_Sync_Inventory::entry( $result );
				}
			}
			if ( count( $ids ) < self::PAGE ) {
				return array( 'objects' => $objects, 'cursor' => null );
			}
		}
	}

	/**
	 * A menu by its term id, or (pair kind menu_item) an item by its post id.
	 *
	 * @param string $ref    Ref.
	 * @param array  $source Source.
	 * @param string $pair   menu or menu_item.
	 * @return array|null
	 */
	protected function read( $ref, array $source, $pair ) {
		if ( 'menu_item' === $pair ) {
			return $this->item( (int) $ref, $source );
		}
		$row = AB_MCP_Sync_Rows::term( (int) $ref, 'nav_menu' );
		if ( false === $row ) {
			return null;
		}
		if ( null === $row ) {
			$acc             = AB_MCP_Sync_Canon::acc();
			$acc['unread'][] = 'terms';
			return AB_MCP_Sync_Canon::finish( 'menu', (string) $ref, array(), array(), $acc );
		}
		return $this->form( $row, $source );
	}

	/**
	 * The objects of a package of objects (branch 11): a menu (pair kind
	 * menu) with the content of a term (as the kind term packs it: the
	 * columns, the meta rows without those a credential names, no terms) and
	 * its positions; an item (pair kind menu_item) with its row (the columns
	 * the core writes from its fields, and its parent), its meta rows as
	 * stored without the excluded keys and those a credential names (B9),
	 * and its menus; each from the one reading of its rows (A4). One that is
	 * not there is left out; the export names it as gone.
	 *
	 * @param array[] $refs Each: kind (menu or menu_item), ref, source.
	 * @return array[]|WP_Error
	 */
	public function export( array $refs ) {
		$out   = array();
		$extra = AB_MCP_Redactor::extra_keys();
		foreach ( $refs as $one ) {
			if ( ! is_array( $one ) || ! isset( $one['ref'], $one['source'] ) || ! is_array( $one['source'] ) ) {
				return new WP_Error( 'ab_mcp_sync_object_invalid', 'export() takes a list of array( \'kind\' => …, \'ref\' => …, \'source\' => AB_MCP_Sync_Inventory::source() ). Use that form.' );
			}
			if ( isset( $one['kind'] ) && 'menu_item' === $one['kind'] ) {
				$result = $this->item( (int) $one['ref'], $one['source'], true );
				if ( is_array( $result ) ) {
					$result['content'] = isset( $result['content'] ) && is_array( $result['content'] ) ? $result['content'] : array();
					$out[]             = $result;
				}
				continue;
			}
			$row = AB_MCP_Sync_Rows::term( (int) $one['ref'], 'nav_menu' );
			if ( false === $row ) {
				continue;
			}
			if ( null === $row ) {
				$result            = $this->read( (string) $one['ref'], $one['source'], 'menu' );
				$result['content'] = array();
				$out[]             = $result;
				continue;
			}
			$meta   = AB_MCP_Sync_Rows::meta( 'term', (int) $row['term_id'] );
			$result = $this->form( $row, $one['source'], $meta );
			$content = array();
			if ( null !== $meta ) {
				$columns = array();
				foreach ( array( 'name', 'slug', 'term_group', 'taxonomy', 'description', 'parent' ) as $column ) {
					$columns[ $column ] = (string) $row[ $column ];
				}
				$rows = array();
				foreach ( $meta as $m ) {
					if ( ! AB_MCP_Sync_Credentials::names_credential( (string) $m['key'], $extra ) ) {
						$rows[] = array( (string) $m['key'], (string) $m['value'] );
					}
				}
				// The positions are in the form (locations), names only.
				$content = array(
					'meta'  => $rows,
					'row'   => $columns,
					'terms' => array(),
				);
			}
			$result['content'] = $content;
			$out[]             = $result;
		}
		return $out;
	}

	/**
	 * The positions of the menu (nav_menu_locations in the theme mods of the
	 * active stylesheet) as a field of the menu.
	 *
	 * @param array $row  Row.
	 * @param array $form Form.
	 * @param array $acc  Accumulator.
	 * @return array
	 */
	protected function more( array $row, array $form, array &$acc ) {
		$mods = self::active_theme_mods();
		if ( null === $mods ) {
			$acc['unread'][] = 'theme_mods';
			$mods            = array();
		}
		$locations = array();
		foreach ( isset( $mods['nav_menu_locations'] ) && is_array( $mods['nav_menu_locations'] ) ? $mods['nav_menu_locations'] : array() as $location => $menu ) {
			$id = AB_MCP_Sync_Canon::id_spelling( $menu );
			if ( null === $id ) {
				// Which menu the core takes, the positions say in another
				// spelling: every menu locks.
				AB_MCP_Sync_Canon::spelling( $acc, 'locations.' . $location );
			} elseif ( $id > 0 && $id === (int) $row['term_id'] ) {
				// The name of a position is a key of the theme mods, in the form
				// as it is: through the credential check (Codex round 1 of
				// branch 11, A4), the place named without it.
				AB_MCP_Sync_Credentials::note( $acc, 'menu', 'locations', AB_MCP_Sync_Credentials::unit( '', (string) $location ) );
				$locations[] = (string) $location;
			}
		}
		$form['locations'] = AB_MCP_Sync_Canon::set( $locations );
		return $form;
	}

	/**
	 * One menu item.
	 *
	 * @param int   $id      Post id.
	 * @param array $source  Source.
	 * @param bool  $content Whether its content is read with it (export(), branch 11).
	 * @return array|null
	 */
	protected function item( $id, array $source, $content = false ) {
		$row = AB_MCP_Sync_Rows::post( (int) $id );
		if ( false === $row || ( is_array( $row ) && 'nav_menu_item' !== $row['post_type'] ) ) {
			return null;
		}
		$acc  = AB_MCP_Sync_Canon::acc();
		$ctx  = $source['ctx'];
		$meta = AB_MCP_Sync_Rows::meta( 'post', (int) $id );
		$tax  = AB_MCP_Sync_Rows::object_terms( (int) $id );
		$ref  = (string) (int) $id;
		if ( null === $row || null === $meta || null === $tax ) {
			$acc['unread'][] = 'menu_item';
			return AB_MCP_Sync_Canon::finish( 'menu_item', $ref, array(), array(), $acc );
		}
		$type = '';
		foreach ( $meta as $m ) {
			if ( '_menu_item_type' === $m['key'] ) {
				$type = $m['value'];
				break;
			}
		}
		$cols = array();
		foreach ( self::ITEM_COLUMNS as $column ) {
			$mark = AB_MCP_Sync_Net::mark( $acc );
			AB_MCP_Sync_Credentials::column( $acc, 'menu_item', $column, $row[ $column ] );
			$cols[ $column ] = in_array( $column, array( 'post_status', 'menu_order' ), true ) ? $row[ $column ] : AB_MCP_Sync_Canon::text( $row[ $column ], $ctx, array(), $acc, $column );
			// The net over the raw value, after the readers of the column.
			AB_MCP_Sync_Net::check( $acc, $mark, 'menu_item', $column, $row[ $column ], $ctx );
		}
		$menus = array();
		foreach ( $tax as $term ) {
			if ( 'nav_menu' === $term['taxonomy'] ) {
				$menus[] = self::id_ref( 'term', (string) $term['term_id'], $acc, 'menu' );
			}
		}
		$form     = array(
			'row'   => $cols,
			'menus' => AB_MCP_Sync_Canon::set( $menus ),
			'meta'  => self::meta_form(
				$meta,
				$ctx,
				$acc,
				'menu',
				true,
				static function ( $key, $raw, &$acc ) use ( $type, $id, $ctx ) {
					return self::item_meta( $key, $raw, $type, (int) $id, $ctx, $acc );
				}
			),
		);
		$object   = '';
		$position = $row['menu_order'];
		foreach ( $meta as $m ) {
			if ( '_menu_item_object' === $m['key'] ) {
				$object = $m['value'];
			}
		}
		// What the item shows and where it hangs, by identity
		// (AB_MCP_Sync_Identity, a SHA-256), so that two sites with other ids
		// and another order of the items name the same item alike; null where
		// it has none.
		$whole    = AB_MCP_Sync_Identity::menu_item( (int) $id, $ctx );
		$identity = array(
			'menus'    => array_map( 'intval', array_column( array_filter( $tax, static function ( $t ) {
				return 'nav_menu' === $t['taxonomy'];
			} ), 'term_id' ) ),
			'type'     => $type,
			'object'   => $object,
			'position' => $position,
			'target'   => null === $whole ? null : $whole[0],
			'parent'   => null === $whole ? null : $whole[1],
		);
		$result   = AB_MCP_Sync_Canon::finish( 'menu_item', $ref, $identity, $form, $acc );
		if ( $content ) {
			// From the one reading of the rows (A4): the columns the core writes
			// from the fields of an item, its meta rows as stored without the
			// excluded keys and those a credential names (B9, as the form
			// leaves them out), its menus.
			$columns = array();
			foreach ( array_merge( self::ITEM_COLUMNS, array( 'post_parent', 'post_type' ) ) as $column ) {
				$columns[ $column ] = (string) $row[ $column ];
			}
			$extra = AB_MCP_Redactor::extra_keys();
			$rows  = array();
			foreach ( $meta as $m ) {
				if ( AB_MCP_Sync_Exclusions::post_meta( $m['key'] ) || AB_MCP_Sync_Credentials::names_credential( (string) $m['key'], $extra ) ) {
					continue;
				}
				$rows[] = array( (string) $m['key'], (string) $m['value'] );
			}
			$terms = array();
			foreach ( $tax as $one ) {
				$term    = AB_MCP_Sync_Rows::term( $one['term_id'], $one['taxonomy'] );
				$terms[] = array(
					'name'       => is_array( $term ) ? (string) $term['name'] : '',
					'slug'       => (string) $one['slug'],
					'taxonomy'   => (string) $one['taxonomy'],
					'term_id'    => (int) $one['term_id'],
					'term_order' => (int) $one['term_order'],
				);
			}
			$result['content'] = array(
				'meta'  => $rows,
				'row'   => $columns,
				'terms' => $terms,
			);
			// The names and slugs of its menus are in the content only (the
			// form names the menus by their identity): through the credential
			// check as the post kind takes the terms of its content (Codex
			// round 1 of branch 11, A4). A credential in one holds the item,
			// and its line carries no content then.
			$acc = array(
				'locks'       => $result['locks'],
				'credentials' => $result['credentials'],
			);
			foreach ( $terms as $term ) {
				foreach ( array( 'name', 'slug' ) as $field ) {
					AB_MCP_Sync_Credentials::note( $acc, 'menu_item', 'term:' . $term['taxonomy'] . ':' . $field, AB_MCP_Sync_Credentials::unit( '', (string) $term[ $field ] ) );
				}
			}
			$result['locks']       = $acc['locks'];
			$result['credentials'] = $acc['credentials'];
		}
		return $result;
	}

	/**
	 * The meta of a menu item by _menu_item_type (decision 12): the parent
	 * item, the object (a post for post_type, a term for taxonomy, the item
	 * itself for custom), the texts the core writes; _menu_item_orphaned (the
	 * time the core gives an item without a menu) is left out.
	 *
	 * @param string $key  Meta key.
	 * @param string $raw  Value.
	 * @param string $type _menu_item_type.
	 * @param int    $id   The item.
	 * @param array  $ctx  Context.
	 * @param array  $acc  Accumulator.
	 * @return mixed|null Null where the generic rule applies.
	 */
	public static function item_meta( $key, $raw, $type, $id, array $ctx, array &$acc ) {
		switch ( $key ) {
			case '_menu_item_url':
				// The whole value is an address (AB_MCP_Sync_Urls).
				return AB_MCP_Sync_Canon::text( $raw, $ctx, array(), $acc, 'meta:' . $key, true );
			case '_menu_item_menu_item_parent':
				return self::id_ref( 'post', $raw, $acc, 'meta:' . $key );
			case '_menu_item_object_id':
				if ( 'post_type' === $type ) {
					return self::id_ref( 'post', $raw, $acc, 'meta:' . $key );
				}
				if ( 'taxonomy' === $type ) {
					return self::id_ref( 'term', $raw, $acc, 'meta:' . $key );
				}
				if ( 'custom' === $type && (string) $id === (string) $raw ) {
					return array( '~ref' => 'self' );
				}
				AB_MCP_Sync_Refs::note_possible( $acc, $raw, 'meta:' . $key );
				return (string) $raw;
			case '_menu_item_orphaned':
				return array( '~left_out' => 'orphaned' );
		}
		if ( in_array( $key, self::ITEM_TEXT_META, true ) ) {
			return AB_MCP_Sync_Canon::value( $raw, $ctx, $acc, 'menu', 'meta:' . $key );
		}
		return null;
	}
}

/**
 * Class AB_MCP_Sync_Kind_Widget_Area: a sidebar with its widget instances
 * as fields (A7, decision 24).
 */
class AB_MCP_Sync_Kind_Widget_Area extends AB_MCP_Sync_Db_Kind {

	/** @return string */
	public function kind() {
		return 'widget_area';
	}

	/** @return string[] */
	public function responsibility() {
		return array( 'option:sidebars_widgets', 'option:widget_*' );
	}

	/**
	 * Every area of sidebars_widgets.
	 *
	 * @param mixed      $source AB_MCP_Sync_Inventory::source().
	 * @param mixed|null $cursor array( 'after' => number of areas done ).
	 * @return array|WP_Error
	 */
	public function inventory( $source, $cursor ) {
		$done  = is_array( $cursor ) && isset( $cursor['after'] ) ? (int) $cursor['after'] : 0;
		$areas = self::option_array( 'sidebars_widgets' );
		if ( null === $areas ) {
			return AB_MCP_Sync_Inventory::unreadable( 'sidebars_widgets' );
		}
		$names   = array_values( array_filter( array_keys( $areas ), static function ( $k ) {
			return 'array_version' !== $k;
		} ) );
		$objects = array();
		// Rows read in this call: the budget is asked after each, whether
		// it gave an object or not, so a long run of rows no object comes
		// from ends in time as well, and the cursor goes on past them.
		$seen    = 0;
		foreach ( $names as $i => $name ) {
			if ( $i < $done ) {
				continue;
			}
			if ( $seen > 0 && AB_MCP_Sync_Inventory::out_of_time( $source ) ) {
				return array( 'objects' => $objects, 'cursor' => array( 'after' => $i ) );
			}
			$objects[] = AB_MCP_Sync_Inventory::entry( $this->read( (string) $name, $source, 'widget_area' ) );
			++$seen;
		}
		return array( 'objects' => $objects, 'cursor' => null );
	}

	/** {@inheritdoc} */
	protected function read( $ref, array $source, $pair ) {
		return $this->area( (string) $ref, $source, false );
	}

	/**
	 * The objects of a package of objects (branch 11): each widget area read
	 * as the inventory reads it, with its content from the same reading: the
	 * instances of its form, in order, each a row of meta with its id and its
	 * settings as stored (serialize() of them; '' where it has none; an
	 * instance its form leaves out as a credential is left out here too). One that is not there is left
	 * out; the export names it as gone.
	 *
	 * @param array[] $refs Each: kind, ref, source.
	 * @return array[]|WP_Error
	 */
	public function export( array $refs ) {
		$out = array();
		foreach ( $refs as $one ) {
			if ( ! is_array( $one ) || ! isset( $one['ref'], $one['source'] ) || ! is_array( $one['source'] ) ) {
				return new WP_Error( 'ab_mcp_sync_object_invalid', 'export() takes a list of array( \'kind\' => …, \'ref\' => …, \'source\' => AB_MCP_Sync_Inventory::source() ). Use that form.' );
			}
			$result = $this->area( (string) $one['ref'], $one['source'], true );
			if ( is_array( $result ) ) {
				$result['content'] = isset( $result['content'] ) && is_array( $result['content'] ) ? $result['content'] : array();
				$out[]             = $result;
			}
		}
		return $out;
	}

	/**
	 * One widget area (read()), with its content where asked (export()).
	 *
	 * @param string $ref     The area.
	 * @param array  $source  Source.
	 * @param bool   $content Whether its content is read with it.
	 * @return array|null
	 */
	private function area( $ref, array $source, $content ) {
		$acc   = AB_MCP_Sync_Canon::acc();
		$ctx   = $source['ctx'];
		$areas = self::option_array( 'sidebars_widgets' );
		if ( null === $areas ) {
			$acc['unread'][] = 'sidebars_widgets';
			return AB_MCP_Sync_Canon::finish( 'widget_area', $ref, array( 'area' => $ref ), array(), $acc );
		}
		if ( ! array_key_exists( $ref, $areas ) || 'array_version' === $ref ) {
			return null;
		}
		$rows      = array();
		$instances = array();
		$ids       = array();
		$packed    = array();
		$texts     = array();
		foreach ( is_array( $areas[ $ref ] ) ? $areas[ $ref ] : array() as $widget ) {
			$widget = (string) $widget;
			if ( ! preg_match( '/^(.+)-(\d+)\z/', $widget, $m ) ) {
				$instances[] = array(
					'base'     => $widget,
					'settings' => null,
				);
				$ids[]       = $widget;
				$packed[]    = array( $widget, '' );
				continue;
			}
			$base = $m[1];
			if ( ! array_key_exists( $base, $rows ) ) {
				$rows[ $base ] = self::option_array( 'widget_' . $base );
			}
			if ( null === $rows[ $base ] ) {
				$acc['unread'][] = 'widget_' . $base;
				continue;
			}
			$settings = isset( $rows[ $base ][ (int) $m[2] ] ) ? $rows[ $base ][ (int) $m[2] ] : null;
			$at       = 'widget:' . $widget;
			$mark     = AB_MCP_Sync_Net::mark( $acc );
			if ( ! AB_MCP_Sync_Credentials::note( $acc, 'widget_area', $at, AB_MCP_Sync_Credentials::unit( $base, $settings ) ) ) {
				continue;
			}
			$instances[] = array(
				'base'     => $base,
				'settings' => null === $settings ? array( '~missing' => true ) : AB_MCP_Sync_Canon::structure( $settings, $ctx, $acc, 'widget_area', $at, self::leaf( $base, $ctx, $acc, $at ) ),
			);
			$ids[]       = $widget;
			$packed[]    = array( $widget, null === $settings ? '' : serialize( $settings ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- the settings as the row stores them.
			// The net over the raw value, after the readers of the instance.
			AB_MCP_Sync_Net::check( $acc, $mark, 'widget_area', $at, $settings, $ctx );
			$texts = array_merge( $texts, AB_MCP_Sync_Forms::texts_of_widget( $base, $settings ) );
		}
		// The forms of other plugins they show, as canonical_of() names those of a post.
		$forms  = AB_MCP_Sync_Forms::named( $texts, $acc, 'widgets' );
		$result = AB_MCP_Sync_Canon::finish( 'widget_area', $ref, array( 'area' => $ref ), array( 'area' => $ref, 'instances' => $instances ), $acc );
		// The ids of the instances of its form, in order, beside the form
		// (branch 6, part 2): the report tells an instance removed on staging
		// from those at its base (decision 21).
		$result['instances'] = $ids;
		// Of each of them the hash of its settings: WordPress gives the number of a widget that was deleted to the next new one.
		$result['widgets'] = array_map( static fn( array $one ): string => AB_MCP_Sync_Canon::hash( $one ), $instances );
		if ( array() !== $forms ) {
			$result['forms'] = $forms;
		}
		// The widgets WordPress took out of an area of this site, whichever: once out, no list says which one.
		$struck = self::struck( $areas );
		if ( array() !== $struck ) {
			$result['struck'] = array_map( array( AB_MCP_Sync_Canon::class, 'hash' ), $struck );
		}
		// When a person last saved it here, as with_modified() has it for a post.
		$at = self::option_array( AB_MCP_Sync_Widget_Times::OPTION )[ $ref ] ?? null;
		if ( is_int( $at ) && $at > 0 ) {
			$result['modified'] = $at;
		}
		if ( $content ) {
			// In the one shape of the content of a line (AB_MCP_Sync_Import):
			// each instance a row of meta, its id and its settings as stored,
			// in the order of the area.
			$result['content'] = array(
				'meta'  => $packed,
				'row'   => array( 'area' => $ref ),
				'terms' => array(),
			);
		}
		return $result;
	}

	/**
	 * The widgets of plugins and themes WordPress took out of their areas and
	 * whose settings are there: those noted (AB_MCP_Sync_Widget_Struck) that
	 * are in no area again, also with the inactive ones, and, noted or not
	 * (AlphaBridge may have been off as well), those in no list at all whose
	 * type is not registered: one a person takes out in the Customizer with
	 * blocks is in no list either, but its type is.
	 *
	 * @param array $areas sidebars_widgets.
	 * @return string[] Their ids.
	 */
	private static function struck( array $areas ) {
		$out    = array();
		$noted  = (array) self::option_array( AB_MCP_Sync_Widget_Struck::OPTION );
		$shown  = AB_MCP_Sync_Widget_Struck::listed( $areas, true );
		$listed = AB_MCP_Sync_Widget_Struck::listed( $areas, false );
		foreach ( (array) AB_MCP_Sync_Rows::widget_rows() as $name => $value ) {
			// The rows of WordPress itself, the long ones among them, are not unpacked.
			foreach ( AB_MCP_Sync_Widget_Struck::foreign( substr( $name, 7 ) . '-1' ) ? (array) AB_MCP_Sync_Canon::unserialized( $value )['value'] : array() as $n => $settings ) {
				$id = substr( $name, 7 ) . '-' . $n;
				if ( is_array( $settings ) && is_int( $n ) && ( in_array( $id, $noted, true ) ? ! in_array( $id, $shown, true ) : ! in_array( $id, $listed, true ) && ! isset( $GLOBALS['wp_registered_widgets'][ $id ] ) ) ) {
					$out[] = $id;
				}
			}
		}
		return $out;
	}

	/**
	 * An instance of the content in the form area() checks it: the base of
	 * the widget as the name, its settings unpacked as the row of the widget
	 * holds them (AB_MCP_Sync_Canon::unserialized(), as option_array() reads
	 * the row), never the serialized text the content carries: its braces
	 * would make the net read prose as code (Codex round 4 of branch 11, B:
	 * «Spieler: Anna, Token: drei»). A widget without a number, or no
	 * settings, as area() packs it (an empty text). Settings that do not
	 * unpack as the text they are, which the credential check then cannot
	 * read (fail closed).
	 *
	 * @param string $key    The id of the instance (base-number).
	 * @param mixed  $stored Its settings serialized, or ''.
	 * @return array{0:string,1:mixed}
	 */
	public static function checked_meta( $key, $stored ) {
		if ( ! preg_match( '/^(.+)-(\d+)\z/', (string) $key, $m ) || '' === (string) $stored ) {
			return array( (string) $key, $stored );
		}
		$read = AB_MCP_Sync_Canon::unserialized( (string) $stored );
		return $read['ok'] ? array( $m[1], $read['value'] ) : array( (string) $key, $stored );
	}

	/**
	 * The schema of a widget's settings (AB_MCP_Sync_Refs::WIDGETS): its
	 * references, its content, plain numbers of the core widgets, possible
	 * references for the others.
	 *
	 * @param string $base Widget base.
	 * @param array  $ctx  Context.
	 * @param array  $acc  Accumulator.
	 * @param string $at   Where.
	 * @return callable
	 */
	public static function leaf( $base, array $ctx, array &$acc, $at ) {
		$schema = AB_MCP_Sync_Refs::of( AB_MCP_Sync_Refs::WIDGETS, $base );
		$core   = in_array( $base, AB_MCP_Sync_Refs::CORE_WIDGETS, true );
		return static function ( $value, $path ) use ( $schema, $core, $ctx, &$acc, $at ) {
			$field = explode( '.', (string) $path )[0];
			$type  = isset( $schema[ $field ] ) ? $schema[ $field ] : '';
			$where = $at . '.' . $path;
			if ( ( 'post' === $type || 'term' === $type || 'post_list' === $type ) && is_scalar( $value ) ) {
				return self::id_ref( 'term' === $type ? 'term' : 'post', $value, $acc, $where );
			}
			if ( 'post_text' === $type && is_string( $value ) ) {
				// As wp_list_pages() reads it: wp_parse_id_list().
				$cuts = array();
				foreach ( AB_MCP_Sync_Canon::id_tokens( $value, '/[\s,]+/' ) as $token ) {
					if ( null === $token['id'] ) {
						AB_MCP_Sync_Canon::spelling( $acc, $where );
						continue;
					}
					$cuts[] = array(
						'at'     => $token['at'],
						'len'    => $token['len'],
						'marker' => self::id_ref( 'post', $token['id'], $acc, $where ),
					);
				}
				return AB_MCP_Sync_Canon::text( $value, $ctx, $cuts, $acc, $where );
			}
			if ( 'content' === $type && is_string( $value ) ) {
				return AB_MCP_Sync_Refs::content( $value, $ctx, $acc, 'widget_area', $where );
			}
			if ( ! $core ) {
				AB_MCP_Sync_Refs::note_possible( $acc, $value, $where );
			}
			return null;
		};
	}
}

/**
 * Class AB_MCP_Sync_Kind_Custom_Css: the Additional CSS of a stylesheet (A9).
 */
class AB_MCP_Sync_Kind_Custom_Css extends AB_MCP_Sync_Db_Kind {

	/** @return string */
	public function kind() {
		return 'custom_css';
	}

	/** @return string[] */
	public function responsibility() {
		return array( 'post_type:custom_css', 'theme_mod:custom_css_post_id' );
	}

	/**
	 * Every custom_css post.
	 *
	 * @param mixed      $source AB_MCP_Sync_Inventory::source().
	 * @param mixed|null $cursor array( 'after' => id ).
	 * @return array|WP_Error
	 */
	public function inventory( $source, $cursor ) {
		$after   = is_array( $cursor ) && isset( $cursor['after'] ) ? (int) $cursor['after'] : 0;
		$objects = array();
		// Rows read in this call: the budget is asked after each, whether
		// it gave an object or not, so a long run of rows no object comes
		// from ends in time as well, and the cursor goes on past them.
		$seen    = 0;
		while ( true ) {
			$ids = AB_MCP_Sync_Rows::post_ids( array( 'custom_css' ), $after, self::PAGE );
			if ( null === $ids ) {
				return AB_MCP_Sync_Inventory::unreadable( 'posts' );
			}
			foreach ( $ids as $row ) {
				if ( $seen > 0 && AB_MCP_Sync_Inventory::out_of_time( $source ) ) {
					return array( 'objects' => $objects, 'cursor' => array( 'after' => $after ) );
				}
				$after  = $row['ID'];
				++$seen;
				$result = $this->post_form( (int) $row['ID'], $source );
				if ( is_array( $result ) ) {
					$objects[] = AB_MCP_Sync_Inventory::entry( $result );
				}
			}
			if ( count( $ids ) < self::PAGE ) {
				return array( 'objects' => $objects, 'cursor' => null );
			}
		}
	}

	/**
	 * The CSS by its ref: the stylesheet, for the post the theme mods of that
	 * stylesheet name (custom_css_post_id); '<stylesheet>@<id>' for a CSS post
	 * of that stylesheet they do not name.
	 *
	 * @param string $ref    Ref.
	 * @param array  $source Source.
	 * @param string $pair   custom_css.
	 * @return array|null
	 */
	protected function read( $ref, array $source, $pair ) {
		return $this->by_ref( (string) $ref, $source, false );
	}

	/**
	 * The objects of a package of objects (branch 11): each CSS read as the
	 * inventory reads it, from the one reading of its post, with its content:
	 * the columns wp_update_custom_css_post() writes (post_content,
	 * post_content_filtered) as the row holds them, its stylesheet and
	 * status, and the version of the theme of that stylesheet on this site
	 * (the engine writes the CSS only to a theme of the same version,
	 * decision 25). One that is not there is left out.
	 *
	 * @param array[] $refs Each: kind, ref, source.
	 * @return array[]|WP_Error
	 */
	public function export( array $refs ) {
		$out = array();
		foreach ( $refs as $one ) {
			if ( ! is_array( $one ) || ! isset( $one['ref'], $one['source'] ) || ! is_array( $one['source'] ) ) {
				return new WP_Error( 'ab_mcp_sync_object_invalid', 'export() takes a list of array( \'kind\' => …, \'ref\' => …, \'source\' => AB_MCP_Sync_Inventory::source() ). Use that form.' );
			}
			$result = $this->by_ref( (string) $one['ref'], $one['source'], true );
			if ( is_array( $result ) ) {
				$result['content'] = isset( $result['content'] ) && is_array( $result['content'] ) ? $result['content'] : array();
				$out[]             = $result;
			}
		}
		return $out;
	}

	/**
	 * The folder of the theme a CSS post is of. WordPress names the post by
	 * sanitize_title() of that folder, so where the folder has capital letters
	 * (Divi) the two are not the same; its title is the folder as it is. The ref
	 * stays the name of the post.
	 *
	 * @param string $name  The name of the post.
	 * @param string $title Its title.
	 * @return string The name where neither the theme that runs nor the title is that theme.
	 */
	private static function theme_of( $name, $title ) {
		$runs = AB_MCP_Sync_Rows::option( 'stylesheet' );
		foreach ( array( (string) ( $runs['value'] ?? '' ), (string) $title ) as $theme ) {
			if ( sanitize_title( $theme ) === (string) $name ) {
				return $theme;
			}
		}
		return (string) $name;
	}

	/**
	 * The CSS by its ref (read()), with its content where asked (export()).
	 *
	 * @param string $ref     Ref.
	 * @param array  $source  Source.
	 * @param bool   $content Whether the content is read with it.
	 * @return array|null
	 */
	private function by_ref( $ref, array $source, $content ) {
		$at = strrpos( $ref, '@' );
		if ( false !== $at && preg_match( '/^\d+\z/', substr( $ref, $at + 1 ) ) ) {
			$id     = (int) substr( $ref, $at + 1 );
			$result = $this->post_form( $id, $source, $content );
		} else {
			$mods = self::option_array( 'theme_mods_' . self::theme_of( $ref, AB_MCP_Sync_Rows::css_title( $ref ) ) );
			if ( null === $mods ) {
				$acc             = AB_MCP_Sync_Canon::acc();
				$acc['unread'][] = 'theme_mods';
				return AB_MCP_Sync_Canon::finish( 'custom_css', $ref, array(), array(), $acc );
			}
			$id     = isset( $mods['custom_css_post_id'] ) ? (int) $mods['custom_css_post_id'] : 0;
			$result = $id > 0 ? $this->post_form( $id, $source, $content ) : null;
		}
		// The ref names the object only as the inventory names it now.
		return is_array( $result ) && $result['ref'] === $ref ? $result : null;
	}

	/**
	 * The CSS of a custom_css post, with its ref.
	 *
	 * @param int   $id      Post id.
	 * @param array $source  Source.
	 * @param bool  $content Whether the content is read with it (export()).
	 * @return array|null
	 */
	private function post_form( $id, array $source, $content = false ) {
		$id  = (int) $id;
		$row = $id > 0 ? AB_MCP_Sync_Rows::post( $id ) : false;
		if ( false === $row || ( is_array( $row ) && 'custom_css' !== $row['post_type'] ) ) {
			return null;
		}
		$acc = AB_MCP_Sync_Canon::acc();
		if ( null === $row ) {
			$acc['unread'][] = 'posts';
			return AB_MCP_Sync_Canon::finish( 'custom_css', '@' . $id, array(), array(), $acc );
		}
		$theme = self::theme_of( $row['post_name'], $row['post_title'] );
		$mods  = self::option_array( 'theme_mods_' . $theme );
		if ( null === $mods ) {
			$acc['unread'][] = 'theme_mods';
			$mods            = array();
		}
		$linked = isset( $mods['custom_css_post_id'] ) && (int) $mods['custom_css_post_id'] === $id;
		$css    = null;
		foreach ( array( 'post_name', 'post_content', 'post_status' ) as $column ) {
			$mark = AB_MCP_Sync_Net::mark( $acc );
			// The content is CSS: read as CSS (credentials, url(…), escapes).
			AB_MCP_Sync_Credentials::column( $acc, 'custom_css', $column, $row[ $column ], 'post_content' === $column );
			if ( 'post_content' === $column ) {
				$css = AB_MCP_Sync_Canon::text( $row['post_content'], array( 'css' => true ) + $source['ctx'], array(), $acc, 'css' );
			}
			// The net over the raw value, after the readers of the column.
			AB_MCP_Sync_Net::check( $acc, $mark, 'custom_css', 'post_content' === $column ? 'css' : $column, $row[ $column ], $source['ctx'] );
		}
		$form   = array(
			'stylesheet' => $row['post_name'],
			'css'        => $css,
			'status'     => $row['post_status'],
		);
		$result = AB_MCP_Sync_Canon::finish(
			'custom_css',
			$linked ? $row['post_name'] : $row['post_name'] . '@' . $id,
			array(
				'stylesheet' => $row['post_name'],
				'post'       => $id,
				'linked'     => $linked,
			),
			$form,
			$acc
		);
		if ( $content ) {
			// From the one reading of the row (A4), and the version of the
			// theme of the stylesheet on this site ('' where it is not there).
			// The source of a preprocessor (post_content_filtered) is neither
			// in the form nor checked for credentials: it is not packed, only
			// whether there is one (the engine locks such CSS, branch 11).
			$version           = (string) wp_get_theme( $theme )->get( 'Version' );
			$result['content'] = array(
				'meta'  => array(),
				'row'   => array(
					'post_content'  => (string) $row['post_content'],
					'post_name'     => (string) $row['post_name'],
					'post_status'   => (string) $row['post_status'],
					'preprocessed'  => '' === (string) $row['post_content_filtered'] ? '' : '1',
					'theme_version' => $version,
				),
				'terms' => array(),
			);
		}
		return $result;
	}
}

/**
 * Class AB_MCP_Sync_Kind_Option: the options of the core with a schema
 * (A8, A19, decision 27); every other row of the option kind is listed with
 * its status (locked, guarded, B9).
 */
class AB_MCP_Sync_Kind_Option extends AB_MCP_Sync_Db_Kind {

	/** The row theme_row() unpacked last, as stored and unpacked; null for none. */
	private static $theme_row = null;

	/** @return string */
	public function kind() {
		return 'option';
	}

	/** @return string[] */
	public function responsibility() {
		return array( 'option:*', 'theme_mod:custom_logo' );
	}

	/**
	 * An option (ref: its name) and a setting of a theme no kind takes over
	 * (ref: AB_MCP_Sync_Kinds::theme_ref(), the option that holds it and its
	 * key; without a key for one that is a setting as a whole, and for one
	 * that does not unpack). A stylesheet is a folder name and holds no "/".
	 *
	 * @return string[]
	 */
	public function pair_kinds() {
		return array( 'option', 'theme_mod' );
	}

	/**
	 * Every option row but group B and those of the widget kind.
	 *
	 * @param mixed      $source AB_MCP_Sync_Inventory::source().
	 * @param mixed|null $cursor array( 'after' => option_id ).
	 * @return array|WP_Error
	 */
	public function inventory( $source, $cursor ) {
		$after   = is_array( $cursor ) && isset( $cursor['after'] ) ? (int) $cursor['after'] : 0;
		$objects = array();
		// Rows read in this call: the budget is asked after each, whether
		// it gave an object or not, so a long run of rows no object comes
		// from ends in time as well, and the cursor goes on past them.
		$seen    = 0;
		while ( true ) {
			$rows = AB_MCP_Sync_Rows::options( $after, self::PAGE );
			if ( null === $rows ) {
				return AB_MCP_Sync_Inventory::unreadable( 'options' );
			}
			foreach ( $rows as $row ) {
				if ( $seen > 0 && AB_MCP_Sync_Inventory::out_of_time( $source ) ) {
					return array( 'objects' => $objects, 'cursor' => array( 'after' => $after ) );
				}
				$entries = $this->entries( $row, $source );
				if ( $seen > 0 && isset( $source['objects'], $source['most'] ) && $source['objects'] + count( $entries ) > $source['most'] ) {
					// With what may stand before it, more than a package holds: the next one begins with it (AB_MCP_Sync_Export::source()).
					return array( 'objects' => $objects, 'cursor' => array( 'after' => $after ) );
				}
				$after = $row['option_id'];
				++$seen;
				foreach ( $entries as $entry ) {
					$objects[] = $entry;
				}
			}
			if ( count( $rows ) < self::PAGE ) {
				return array( 'objects' => $objects, 'cursor' => null );
			}
		}
	}

	/** {@inheritdoc} */
	protected function read( $ref, array $source, $pair ) {
		if ( 'theme_mod' === $pair ) {
			return $this->theme_mod( (string) $ref, $source );
		}
		if ( AB_MCP_Sync_Option_Schema::LOGO === (string) $ref ) {
			return $this->logo( $source );
		}
		$row = AB_MCP_Sync_Rows::option( (string) $ref );
		if ( false === $row ) {
			return null;
		}
		if ( null === $row ) {
			$acc             = AB_MCP_Sync_Canon::acc();
			$acc['unread'][] = 'options';
			return AB_MCP_Sync_Canon::finish( 'option', (string) $ref, array( 'name' => (string) $ref ), array(), $acc );
		}
		$class = AB_MCP_Sync_Option_Schema::classify( (string) $ref, $row['value'] );
		// A row of another kind (widgets) or of fields (theme mods) is not
		// one object of this kind.
		if ( 'owner' === $class['status'] && ( 'fields' === $class['owner']['status'] || ( null !== $class['owner']['kind'] && 'z8' === $class['owner']['status'] ) ) ) {
			return null;
		}
		return $this->option( (string) $ref, $row['value'], $class, $source );
	}

	/**
	 * The objects of a package of objects (branch 11, AB_MCP_Sync_Export::
	 * make_objects()): each option read as the inventory reads it, from the
	 * one reading of its row, with its content: the value as the row holds
	 * it, of a setting of a theme that is not locked its value packed by
	 * serialize() (theme_mods()). A row without a hash (group B, a name of a
	 * credential, the guard) carries no content, a locked setting of a theme
	 * neither. A locked one is not left out here, or the export would name it as gone: its value
	 * leaves the line in AB_MCP_Sync_Export::object_line(). A row
	 * that is not there is left out; the export names it as gone.
	 *
	 * @param array[] $refs Each: kind (option or theme_mod), ref, source.
	 * @return array[]|WP_Error
	 */
	public function export( array $refs ) {
		$out = array();
		foreach ( $refs as $one ) {
			if ( ! is_array( $one ) || ! isset( $one['ref'], $one['source'] ) || ! is_array( $one['source'] ) ) {
				return new WP_Error( 'ab_mcp_sync_object_invalid', 'export() takes a list of array( \'kind\' => …, \'ref\' => …, \'source\' => AB_MCP_Sync_Inventory::source() ). Use that form.' );
			}
			$name = (string) $one['ref'];
			if ( isset( $one['kind'] ) && 'theme_mod' === $one['kind'] ) {
				$result = $this->theme_mod( $name, $one['source'], true );
				if ( is_array( $result ) ) {
					$out[] = $result + array( 'content' => array() );
				}
				continue;
			}
			if ( AB_MCP_Sync_Option_Schema::LOGO === $name ) {
				$out[] = $this->logo( $one['source'], true );
				continue;
			}
			$row = AB_MCP_Sync_Rows::option( $name );
			if ( false === $row ) {
				continue;
			}
			if ( null === $row ) {
				$result            = $this->read( $name, $one['source'], 'option' );
				$result['content'] = array();
				$out[]             = $result;
				continue;
			}
			$class = AB_MCP_Sync_Option_Schema::classify( $name, $row['value'] );
			if ( 'owner' === $class['status'] && ( 'fields' === $class['owner']['status'] || ( null !== $class['owner']['kind'] && 'z8' === $class['owner']['status'] ) ) ) {
				continue;
			}
			$result            = $this->option( $name, $row['value'], $class, $one['source'] );
			// In the one shape of the content of a line (AB_MCP_Sync_Import:
			// row, meta, terms): the value as the row of the option.
			$result['content'] = null === $result['hash'] ? array() : array(
				'meta'  => array(),
				'row'   => array( 'value' => (string) $row['value'] ),
				'terms' => array(),
			);
			$out[]             = $result;
		}
		return $out;
	}

	/**
	 * The value of an option (the column value of the row of its content,
	 * export()) is one WordPress unpacks as it reads it (get_option():
	 * maybe_unserialize()): the net reads it unpacked (branch 11b), in
	 * option() and in the export alike.
	 *
	 * @param string $column A column of the row of the content.
	 * @return bool
	 */
	public static function stored_column( $column ) {
		return 'value' === (string) $column;
	}

	/**
	 * The inventory entries of one row: none for group B and the widget
	 * kind's rows, one per locked key of theme mods, one for every other. The
	 * logo comes with the row that names the theme, which every site has, and
	 * never with its own, which it may not have (logo()).
	 *
	 * @param array $row    Row (AB_MCP_Sync_Rows::options()).
	 * @param array $source Source.
	 * @return array[]
	 */
	protected function entries( array $row, array $source ) {
		if ( AB_MCP_Sync_Option_Schema::LOGO === $row['name'] ) {
			return array();
		}
		$class = AB_MCP_Sync_Option_Schema::classify( $row['name'], $row['value'] );
		if ( 'excluded' === $class['status'] ) {
			return array();
		}
		if ( 'owner' === $class['status'] ) {
			$owner = $class['owner'];
			if ( 'fields' === $owner['status'] ) {
				$out = array();
				foreach ( $this->theme_mods( $row, $source ) as $result ) {
					$out[] = null === $result['hash'] ? $result : AB_MCP_Sync_Inventory::entry( $result );
				}
				return $out;
			}
			if ( null !== $owner['kind'] && 'z8' === $owner['status'] ) {
				return array();
			}
		}
		$results = array( $this->option( $row['name'], $row['value'], $class, $source ) );
		if ( 'stylesheet' === $row['name'] ) {
			$results[] = $this->logo( $source );
		}
		return array_map( static fn( array $result ): array => null === $result['hash'] ? $result : AB_MCP_Sync_Inventory::entry( $result ), $results );
	}

	/**
	 * The logo a visitor of this site sees, as its number, '0' for none: of the
	 * option site_logo where its row is there, also an empty one, as WordPress
	 * reads it in every theme; else of custom_logo among the settings of the
	 * theme that runs (_override_custom_logo_theme_mod(),
	 * wp-includes/blocks/site-logo.php). What no number stands for (an address,
	 * as themes kept one before WordPress 4.5) as stored.
	 *
	 * @return string|null Null where a row of these did not read.
	 */
	public static function shown_logo() {
		$row = AB_MCP_Sync_Rows::option( AB_MCP_Sync_Option_Schema::LOGO );
		if ( false === $row ) {
			$theme = AB_MCP_Sync_Rows::option( 'stylesheet' );
			$mods  = is_array( $theme ) ? AB_MCP_Sync_Rows::option( 'theme_mods_' . $theme['value'] ) : null;
			$read  = is_array( $mods ) ? self::theme_row( (string) $mods['value'] ) : array( 'ok' => false === $mods, 'value' => null );
			$value = is_array( $read['value'] ) ? $read['value']['custom_logo'] ?? '' : '';
			$row   = $read['ok'] ? array( 'value' => is_scalar( $value ) ? (string) $value : serialize( $value ) ) : null; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- as WordPress stores it; no schema lets it through.
		}
		return is_array( $row ) ? ( '' === (string) $row['value'] ? '0' : (string) $row['value'] ) : null;
	}

	/**
	 * The logo of this site as one object of the option site_logo, whichever
	 * row holds it (shown_logo()), so that setting, changing and removing it is
	 * a change of the same object on both sites.
	 *
	 * @param array $source  Source.
	 * @param bool  $content Whether it comes with its content (export()).
	 * @return array
	 */
	private function logo( array $source, $content = false ) {
		$name = AB_MCP_Sync_Option_Schema::LOGO;
		$raw  = self::shown_logo();
		if ( null === $raw ) {
			$acc             = AB_MCP_Sync_Canon::acc();
			$acc['unread'][] = 'options';
			return AB_MCP_Sync_Canon::finish( 'option', $name, array( 'name' => $name ), array(), $acc ) + ( $content ? array( 'content' => array() ) : array() );
		}
		$result = $this->option( $name, $raw, AB_MCP_Sync_Option_Schema::classify( $name ), $source );
		if ( $content ) {
			$result['content'] = null === $result['hash'] ? array() : array(
				'meta'  => array(),
				'row'   => array( 'value' => $raw ),
				'terms' => array(),
			);
		}
		return $result;
	}

	/**
	 * The canonical form of one option row by its class.
	 *
	 * @param string $name   Name.
	 * @param string $raw    Value as stored.
	 * @param array  $class  AB_MCP_Sync_Option_Schema::classify().
	 * @param array  $source Source.
	 * @return array
	 */
	protected function option( $name, $raw, array $class, array $source ) {
		if ( 'excluded' === $class['status'] ) {
			return $this->bare( $name, $class );
		}
		// The credential check comes before the guard: a name of a
		// credential is B9 and counted as such (decision 9).
		$acc   = AB_MCP_Sync_Canon::acc();
		$mark  = AB_MCP_Sync_Net::mark( $acc );
		$check = AB_MCP_Sync_Credentials::unit( $name, in_array( $class['status'], array( 'guarded', 'unreachable', 'unreadable' ), true ) ? '' : $raw );
		if ( ! AB_MCP_Sync_Credentials::note( $acc, 'option', 'option:' . $name, $check ) ) {
			return $this->bare( $name, array( 'status' => 'b9' ) + $class );
		}
		if ( in_array( $class['status'], array( 'guarded', 'unreachable', 'unreadable' ), true ) ) {
			return $this->bare( $name, $class );
		}
		if ( 'core' === $class['status'] ) {
			$value = AB_MCP_Sync_Option_Schema::canonical( $class['schema'], $raw, $source['ctx'], $acc );
		} else {
			$acc['locks'][] = array(
				'key'    => $class['key'],
				'stage'  => $class['stage'],
				'reason' => $class['reason'],
				'at'     => 'option',
			);
			$value          = AB_MCP_Sync_Canon::value( $raw, $source['ctx'], $acc, 'option', 'option_value' );
		}
		// The net over the raw value, after the readers of the option: the
		// value as WordPress reads it, unpacked (branch 11b).
		AB_MCP_Sync_Net::check( $acc, $mark, 'option', 'option_value', $raw, $source['ctx'], true, self::stored_column( 'value' ) );
		$result           = AB_MCP_Sync_Canon::finish( 'option', $name, array( 'name' => $name ), array( 'name' => $name, 'value' => $value ), $acc );
		$result['status'] = $class['status'];
		return $result;
	}

	/**
	 * One result per setting of a theme in a row (theme_mods_<stylesheet>, or
	 * one of AB_MCP_Sync_Kinds::THEME_ROWS) that is not of another kind (the
	 * positions and the CSS post of theme_mods_<stylesheet> belong to
	 * menu and custom_css, the logo to option), of the pair kind theme_mod, with its form; also
	 * beside the header image WordPress stores as an object
	 * (AB_MCP_Sync_Canon::theme_row()), and the images they name as references
	 * (leaf()). Each key is a setting with all below it, or the row is one as
	 * a whole. None where the row reads and holds no settings; the row alone,
	 * by its name, where it does not read.
	 *
	 * A setting is open (z8) and carries no lock, unless one of its readers
	 * locks it, or theme_stays() names it: then it has the lock theme_mod:* of
	 * the table beside those, and its value stays on this site. The table keeps
	 * that lock, as the lines of an older copy carry it. A row this site
	 * redacts as a whole (the filter ab_mcp_redact_keys) is asked before it is
	 * taken apart: it is one credential, and no setting of it is named.
	 *
	 * @param array       $row     Row.
	 * @param array       $source  Source.
	 * @param string|null $only    The one key to read; null for all of them.
	 * @param bool        $content Whether an open one comes with its content (export()): the column value holds serialize() of the setting without the fields that are none (AB_MCP_Sync_Kinds::theme_kept()), the header image as an array.
	 * @return array[]
	 */
	protected function theme_mods( array $row, array $source, $only = null, $content = false ) {
		$name  = (string) $row['name'];
		if ( AB_MCP_Sync_Credentials::names_credential( $name, AB_MCP_Redactor::extra_keys() ) ) {
			return array( array( 'kind' => 'theme_mod', 'identity' => array( 'name' => $name ) ) + $this->bare( AB_MCP_Sync_Kinds::theme_ref( $name ), array( 'status' => 'b9' ) ) );
		}
		$own   = AB_MCP_Sync_Kinds::THEME_ROWS[ $name ] ?? null;
		$whole = null !== $own && $own['whole'];
		$acc   = AB_MCP_Sync_Canon::acc();
		$read  = self::theme_row( (string) $row['value'] );
		$value = $read['value'];
		if ( $read['ok'] && ( $whole ? in_array( $value, array( false, '' ), true ) : ! is_array( $value ) ) ) {
			return array(); // WordPress reads it as a theme without settings (get_theme_mods()).
		}
		// A row that is one setting is an array or a text of JSON; any other text is a broken one.
		if ( ! $read['ok'] || ! ( is_array( $value ) || is_array( AB_MCP_Sync_Json::read( (string) $value ) ) ) ) {
			// Only the name of the row, so that none of its settings on the other site is new there (AB_MCP_Sync_Decision::unread_rows()).
			AB_MCP_Sync_Canon::lock( $acc, 'option', $read['ok'] ? 'unreadable_value' : $read['why'], 'theme_mods' );
			$result           = AB_MCP_Sync_Canon::finish( 'theme_mod', AB_MCP_Sync_Kinds::theme_ref( $name ), array( 'name' => $name ), array( 'name' => $name, 'value' => AB_MCP_Sync_Canon::text( $row['value'], $source['ctx'], array(), $acc, 'value' ) ), $acc );
			$result['status'] = 'locked';
			return array( $result );
		}
		$out     = array();
		$uploads = null;
		$all     = $whole ? array( $name => $value ) : ( null === $only ? $value : array_intersect_key( $value, array( $only => true ) ) );
		foreach ( $all as $key => $value ) {
			// The keys of other kinds are those of theme_mods_<stylesheet> only.
			$answer = AB_MCP_Sync_Kinds::theme_mod( null === $own ? (string) $key : '*' );
			if ( 'locked' !== $answer['status'] || AB_MCP_Sync_Kinds::theme_never( $key ) ) {
				continue;
			}
			// The header image as WordPress stores it (theme_row()): its fields are read like those of any other setting.
			$value          = is_object( $value ) ? (array) $value : $value;
			$acc            = AB_MCP_Sync_Canon::acc();
			$ref            = AB_MCP_Sync_Kinds::theme_ref( $name, $whole ? null : $key );
			$is             = array( 'name' => $name ) + ( $whole ? array() : array( 'theme_mod' => (string) $key ) );
			$mark           = AB_MCP_Sync_Net::mark( $acc );
			if ( ! AB_MCP_Sync_Credentials::note( $acc, 'option', 'theme_mod:' . $key, AB_MCP_Sync_Credentials::unit( (string) $key, $value ) ) ) {
				$out[] = array( 'kind' => 'theme_mod' ) + $this->bare( $ref, array( 'status' => 'b9', 'key' => $answer['key'], 'stage' => null, 'reason' => null ) );
				continue;
			}
			// After the credential check, which reads the value whole.
			$value   = AB_MCP_Sync_Kinds::theme_kept( $value );
			$uploads = $uploads ?? ( self::holds_address( $value ) ? (string) AB_MCP_Sync_Rows::uploads_url() : null );
			$form    = AB_MCP_Sync_Canon::structure( $value, $source['ctx'], $acc, 'option', 'theme_mod:' . $key, self::leaf( $name, (string) $key, $acc, $uploads ) );
			// The net over the raw value, after the readers of the key.
			AB_MCP_Sync_Net::check( $acc, $mark, 'option', 'theme_mod:' . $key, $value, $source['ctx'] );
			$stays = self::theme_stays( (string) $key, $value );
			$open  = '' === $stays && array() === $acc['locks'];
			if ( ! $open ) {
				array_unshift(
					$acc['locks'],
					array(
						'key'    => $answer['key'],
						'stage'  => $answer['stage'],
						'reason' => $answer['reason'],
						'at'     => '' === $stays ? 'theme_mod' : $stays,
					)
				);
			}
			$result           = AB_MCP_Sync_Canon::finish( 'theme_mod', $ref, $is, $is + array( 'value' => $form ), $acc );
			$result['status'] = $open ? 'z8' : 'locked';
			if ( $open && $content ) {
				$result['content'] = array(
					'meta'  => array(),
					'row'   => array( 'value' => serialize( $value ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- the value with its types, as WordPress packs a setting.
					'terms' => array(),
				);
			}
			$out[] = $result;
		}
		return $out;
	}

	/**
	 * Why a setting of a theme stays on its site, though every reader of it
	 * let it through: the place its lock names, '' for none.
	 * theme_mod:key: it looks like a key or a password
	 * (AB_MCP_Sync_Credentials::looks_like_key()); theme_mod:path: it names a
	 * folder of this server (AB_MCP_Sync_Refs::names_folder()), which no other
	 * site has. Both hold what is of this site alone, so such a setting
	 * is paired with none (AB_MCP_Sync_Pickup::open_locks()).
	 *
	 * @param string $key   The setting; the option for one that is a setting as a whole.
	 * @param mixed  $value Its value, without the fields that are none.
	 * @return string
	 */
	private static function theme_stays( $key, $value ) {
		if ( AB_MCP_Sync_Credentials::looks_like_key( $key, $value ) ) {
			return 'theme_mod:key';
		}
		if ( AB_MCP_Sync_Refs::names_folder( $value ) ) {
			return 'theme_mod:path';
		}
		return '';
	}

	/**
	 * A row of settings of a theme unpacked (AB_MCP_Sync_Canon::theme_row()).
	 * The one unpacked last is kept: whoever asks for its settings one by one
	 * unpacks it once, as long as its bytes stay the same.
	 *
	 * @param string $raw As stored.
	 * @return array{ok:bool,value:mixed,why:string}
	 */
	private static function theme_row( $raw ) {
		if ( null === self::$theme_row || self::$theme_row[0] !== $raw ) {
			self::$theme_row = array( $raw, AB_MCP_Sync_Canon::theme_row( $raw ) );
		}
		return self::$theme_row[1];
	}

	/**
	 * The schema of a setting of a theme: a whole number above 0 where the
	 * table has an image (AB_MCP_Sync_Refs::THEME_IMAGES) is the number of an
	 * image in the form, whether that image is still there or not, so
	 * deleting it does not change the setting; the reference only where it is
	 * an attachment of this site. Everything else there (nothing, 0, an
	 * address in a field another theme names alike) stays as it is. A text of
	 * any setting that is, as a whole, the address of a file of the uploads of
	 * this site, whatever query stands behind it, gives a reference to the one
	 * attachment with exactly that file, and stays the address: so the image
	 * goes with it.
	 *
	 * @param string      $row     The option that holds the setting.
	 * @param string      $key     The setting.
	 * @param array       $acc     Accumulator.
	 * @param string|null $uploads AB_MCP_Sync_Rows::uploads_url().
	 * @return callable
	 */
	public static function leaf( $row, $key, array &$acc, $uploads ) {
		return static function ( $value, $path ) use ( $row, $key, &$acc, $uploads ) {
			$at = '' === $path ? $key : $key . '.' . $path;
			$id = AB_MCP_Sync_Refs::theme_image( $row, $at ) ? AB_MCP_Sync_Canon::id_spelling( $value ) : 0;
			if ( $id ) {
				$target = array( 'space' => 'post', 'type' => 'attachment' );
				return null === AB_MCP_Sync_Field_Refs::space( $key, $id, $acc, $target ) ? AB_MCP_Sync_Canon::ref( 'post', $id ) : self::id_ref( 'post', $id, $acc, 'theme_mod:' . $at );
			}
			$file = AB_MCP_Sync_Refs::upload_file( $value, $uploads );
			$ids  = '' === $file ? array() : AB_MCP_Sync_Rows::attachments_of( $file );
			if ( null === $ids ) {
				$acc['unread'][] = 'postmeta';
			} elseif ( 1 === count( $ids ) ) {
				self::id_ref( 'post', $ids[0], $acc, 'theme_mod:' . $at );
			}
			return null;
		};
	}

	/**
	 * Whether a value holds a text that may be an address
	 * (AB_MCP_Sync_Refs::upload_file()), a full one or one from the root of the
	 * site, also one packed in a text (structure() unpacks it): for every other
	 * one nobody asks where the uploads are.
	 *
	 * @param mixed $value A setting.
	 * @return bool
	 */
	private static function holds_address( $value ) {
		foreach ( is_array( $value ) ? $value : array() as $one ) {
			if ( self::holds_address( $one ) ) {
				return true;
			}
		}
		return is_string( $value ) && false !== strpos( $value, '/' );
	}

	/**
	 * One setting of a theme by its ref, as theme_mods() lists it, and only
	 * that one read; null where the option it names holds none
	 * (AB_MCP_Sync_Kinds::option()).
	 *
	 * @param string $ref     AB_MCP_Sync_Kinds::theme_ref().
	 * @param array  $source  Source.
	 * @param bool   $content See theme_mods().
	 * @return array|null
	 */
	protected function theme_mod( $ref, array $source, $content = false ) {
		$name = AB_MCP_Sync_Kinds::theme_row_of( $ref );
		$row  = 'fields' === AB_MCP_Sync_Kinds::option( $name )['status'] ? AB_MCP_Sync_Rows::option( $name ) : false;
		if ( false === $row ) {
			return null;
		}
		if ( null === $row ) {
			$acc             = AB_MCP_Sync_Canon::acc();
			$acc['unread'][] = 'options';
			return AB_MCP_Sync_Canon::finish( 'theme_mod', $ref, array(), array(), $acc );
		}
		foreach ( $this->theme_mods( array( 'name' => $name, 'value' => $row['value'] ), $source, AB_MCP_Sync_Kinds::theme_key_of( $ref ), $content ) as $result ) {
			if ( $result['ref'] === $ref ) {
				return $result;
			}
		}
		return null;
	}

	/**
	 * An entry without form or hash: a row that is never compared; for a
	 * row the takeover never reads (guarded, unreachable, unreadable) the
	 * code of its reason and, where WordPress reads another row, that row
	 * (AB_MCP_Sync_Option_Schema::REASON_CODES).
	 *
	 * @param string $name  Name.
	 * @param array  $class Class.
	 * @return array
	 */
	protected function bare( $name, array $class ) {
		$why = isset( AB_MCP_Sync_Option_Schema::REASON_CODES[ $class['status'] ] ) ? array_intersect_key( $class, array_flip( array( 'code', 'target' ) ) ) : array();
		return array(
			'kind'        => 'option',
			'ref'         => (string) $name,
			'identity'    => array( 'name' => (string) $name ),
			'status'      => $class['status'],
			'canon'       => AB_MCP_Sync_Canon::VERSION,
			'hash'        => null,
			'size'        => 0,
			'refs'        => array(),
			'possible'    => array(),
			'locks'       => array(),
			'credentials' => array(
				'b9'    => 'b9' === $class['status'] ? array( 'option:' . $name ) : array(),
				'mixed' => array(),
			),
			'complete'    => 'unreadable' !== $class['status'],
			'reason'      => 'b9' === $class['status'] ? 'The name is the name of a credential (B9): never compared, never packed, counted.' : ( isset( $class['reason'] ) ? $class['reason'] : null ),
		) + ( isset( $why['code'] ) ? array( 'reason_code' => $why['code'] ) : array() ) + ( isset( $why['target'] ) ? array( 'target' => $why['target'] ) : array() );
	}
}

/**
 * Class AB_MCP_Sync_Kind_Attachment: the attachments (A3; decision 26 of the
 * plan of 01.11.2026, Z8 branch 10). An attachment is a post of the type
 * attachment with its row, meta and terms read as the kind post reads them
 * (the rows of one reading, AB_MCP_Sync_Kind_Post::rows(), for the form, the
 * content and the file list alike), and its file list (AB_MCP_Sync_Media):
 * each file the core would delete with it, by its path relative to the
 * uploads, its size and its SHA-256. The parent of an attachment is a weak
 * reference (decision 16: «Schwache Verweise (Elternteil eines Attachments)
 * setzt ein eigener Schritt nach dem Ziel»): a post that names its image
 * and the image that hangs under the post need no order of each other; the
 * featured image of an audio or a video (_thumbnail_id) is a strong one.
 * What the list cannot read whole locks the attachment
 * (AB_MCP_Sync_Media::note(): attachment:missing_file, attachment:unsafe_path,
 * attachment:uploads_by_code, a value that does not unpack). The identity is
 * the file (_wp_attached_file as stored) and the language, as
 * AB_MCP_Sync_Identity names an attachment a reference points to.
 */
class AB_MCP_Sync_Kind_Attachment extends AB_MCP_Sync_Kind_Post {

	/** @return string */
	public function kind() {
		return 'attachment';
	}

	/** @return string[] */
	public function responsibility() {
		return array( 'post_type:attachment', 'files:attachment' );
	}

	/** @return string[] */
	public function pair_kinds() {
		return array( 'attachment' );
	}

	/**
	 * Every attachment of this site, a page at a time.
	 *
	 * @param mixed      $source AB_MCP_Sync_Inventory::source().
	 * @param mixed|null $cursor array( 'after' => id ).
	 * @return array|WP_Error
	 */
	public function inventory( $source, $cursor ) {
		$after   = is_array( $cursor ) && isset( $cursor['after'] ) ? (int) $cursor['after'] : 0;
		$objects = array();
		$seen    = 0;
		while ( true ) {
			$ids = AB_MCP_Sync_Rows::post_ids( array( 'attachment' ), $after, self::PAGE );
			if ( null === $ids ) {
				return AB_MCP_Sync_Inventory::unreadable( 'posts' );
			}
			foreach ( $ids as $row ) {
				if ( $seen > 0 && AB_MCP_Sync_Inventory::out_of_time( $source ) ) {
					return array( 'objects' => $objects, 'cursor' => array( 'after' => $after ) );
				}
				$after = $row['ID'];
				++$seen;
				$result = $this->read( (string) $row['ID'], $source, 'attachment' );
				if ( is_array( $result ) ) {
					$objects[] = AB_MCP_Sync_Inventory::entry( $result );
				}
			}
			if ( count( $ids ) < self::PAGE ) {
				return array( 'objects' => $objects, 'cursor' => null );
			}
		}
	}

	/** {@inheritdoc} */
	protected function read( $ref, array $source, $pair ) {
		$id   = (int) $ref;
		$rows = self::rows( $id );
		if ( null === $rows || ( is_array( $rows['row'] ) && 'attachment' !== (string) $rows['row']['post_type'] ) ) {
			return null;
		}
		return self::attachment_of( $id, $rows, $source );
	}

	/**
	 * The rows of an attachment, read once, as for a post; null, as for one
	 * that is not there, where its file is one the takeover leaves to its
	 * site (AB_MCP_Sync_Media::left_to_its_site()): what a person gave
	 * WooCommerce to import holds orders and customers, what someone sent
	 * with a form is theirs, and no click touches them. The one place that
	 * decides it: the inventory, the canonical form and every package read
	 * an attachment through here, on both sites, so neither the report nor
	 * the question nor a writer ever has one. Where a staging site with an
	 * earlier version sends one, the report leaves it out
	 * (AB_MCP_Sync_Media::leave(), which also decides one in a protected
	 * folder, by what shows it), and the writer refuses it
	 * (AB_MCP_Sync_Attachment_Writer::target_of()).
	 *
	 * @param int $id Attachment id.
	 * @return array{row:array|null,meta:array|null,tax:array|null}|null
	 */
	protected static function rows( $id ) {
		$rows = parent::rows( $id );
		return is_array( $rows['meta'] ?? null ) && AB_MCP_Sync_Media::left_to_its_site( $rows['meta'] ) ? null : $rows;
	}

	/**
	 * The objects of a package of objects: each attachment read as the
	 * inventory reads it, with its content as the rows hold it (the same
	 * reading, A4), and its file list in its form.
	 *
	 * @param array[] $refs Each: kind, ref, source.
	 * @return array[]|WP_Error
	 */
	public function export( array $refs ) {
		$out = array();
		foreach ( $refs as $one ) {
			if ( ! is_array( $one ) || ! isset( $one['ref'], $one['source'] ) || ! is_array( $one['source'] ) ) {
				return new WP_Error( 'ab_mcp_sync_object_invalid', 'export() takes a list of array( \'kind\' => …, \'ref\' => …, \'source\' => AB_MCP_Sync_Inventory::source() ). Use that form.' );
			}
			$id   = (int) $one['ref'];
			$rows = self::rows( $id );
			if ( null === $rows || ( is_array( $rows['row'] ) && 'attachment' !== (string) $rows['row']['post_type'] ) ) {
				continue;
			}
			// The form, the content and the file list from the one reading (A4).
			$result            = self::attachment_of( $id, $rows, $one['source'] );
			$content           = self::content_of( $rows );
			$result['content'] = $content;
			// The names and slugs of its terms through the credential check, as
			// for a post (decision 9; AB_MCP_Sync_Kind_Post::export()).
			$acc = array(
				'locks'       => $result['locks'],
				'credentials' => $result['credentials'],
			);
			foreach ( isset( $result['content']['terms'] ) ? $result['content']['terms'] : array() as $term ) {
				foreach ( array( 'name', 'slug' ) as $field ) {
					AB_MCP_Sync_Credentials::note( $acc, 'attachment', 'term:' . $term['taxonomy'] . ':' . $field, AB_MCP_Sync_Credentials::unit( '', (string) $term[ $field ] ) );
				}
			}
			$result['locks']       = $acc['locks'];
			$result['credentials'] = $acc['credentials'];
			$out[]                 = $result;
		}
		return $out;
	}

	/**
	 * The canonical form of an attachment from the rows of one reading.
	 *
	 * @param int   $id     Attachment id.
	 * @param array $rows   AB_MCP_Sync_Kind_Post::rows().
	 * @param array $source Source.
	 * @return array
	 */
	private static function attachment_of( $id, array $rows, array $source ) {
		$acc  = AB_MCP_Sync_Canon::acc();
		$ctx  = $source['ctx'];
		$row  = $rows['row'];
		$meta = $rows['meta'];
		$tax  = $rows['tax'];
		if ( null === $row || null === $meta || null === $tax ) {
			$acc['unread'][] = null === $row ? 'posts' : ( null === $meta ? 'postmeta' : 'term_relationships' );
			return AB_MCP_Sync_Canon::finish( 'attachment', (string) $id, array(), array(), $acc );
		}
		self::type_lock( $acc, AB_MCP_Sync_Kinds::post_type( $row['post_type'] ) );
		$list = AB_MCP_Sync_Media::of_rows( $meta );
		AB_MCP_Sync_Media::note( $acc, $list );
		$files = array();
		foreach ( $list['files'] as $file ) {
			$files[] = array(
				'path'   => (string) $file['path'],
				'sha256' => (string) $file['sha256'],
				'size'   => (int) $file['size'],
			);
		}
		usort(
			$files,
			static function ( $a, $b ) {
				return strcmp( $a['path'], $b['path'] );
			}
		);
		$form = array(
			'row'   => self::row_form( $row, $ctx, $acc, 'weak' ),
			'meta'  => self::meta_form(
				$meta,
				$ctx,
				$acc,
				'attachment',
				true,
				static function ( $key, $raw, &$acc ) {
					return self::field_form( $key, $raw, $acc );
				}
			),
			'terms' => self::terms_form( $tax, $acc ),
			'files' => $files,
		);
		$file = '';
		foreach ( $meta as $one ) {
			if ( '_wp_attached_file' === $one['key'] ) {
				$file = (string) $one['value'];
				break;
			}
		}
		$identity = array(
			'file'      => $file,
			'post_type' => 'attachment',
		);
		$language = AB_MCP_Sync_Identity::language( 'post', $id, $ctx );
		if ( '' !== $language ) {
			$identity['language'] = null === $language ? '?' : (string) $language;
		}
		return self::with_modified( AB_MCP_Sync_Canon::finish( 'attachment', (string) $id, $identity, $form, $acc ), $row );
	}
}

/**
 * Class AB_MCP_Sync_Kind_Plugin_Settings: the settings of a plugin
 * AB_MCP_Sync_Plugin_Settings has a list of. Of each plugin two objects, what
 * goes and what stays on its site, whose lock says so.
 */
class AB_MCP_Sync_Kind_Plugin_Settings extends AB_MCP_Sync_Db_Kind {

	/** @return string */
	public function kind() {
		return AB_MCP_Sync_Plugin_Settings::KIND;
	}

	/** @return string[] */
	public function responsibility() {
		return array( 'plugin_settings:*' );
	}

	/**
	 * The two objects of each plugin whose rows this site has.
	 *
	 * @param mixed      $source AB_MCP_Sync_Inventory::source().
	 * @param mixed|null $cursor array( 'after' => how many are done ).
	 * @return array|WP_Error
	 */
	public function inventory( $source, $cursor ) {
		$after   = is_array( $cursor ) && isset( $cursor['after'] ) ? (int) $cursor['after'] : 0;
		$refs    = array();
		$objects = array();
		foreach ( array_keys( AB_MCP_Sync_Plugin_Settings::PLUGINS ) as $plugin ) {
			array_push( $refs, $plugin, $plugin . AB_MCP_Sync_Plugin_Settings::STAYS );
		}
		foreach ( array_slice( $refs, $after ) as $i => $ref ) {
			if ( $i > 0 && AB_MCP_Sync_Inventory::out_of_time( $source ) ) {
				return array( 'objects' => $objects, 'cursor' => array( 'after' => $after + $i ) );
			}
			$result = $this->read( $ref, $source, $this->kind() );
			if ( is_array( $result ) ) {
				$objects[] = AB_MCP_Sync_Inventory::entry( $result );
			}
		}
		return array( 'objects' => $objects, 'cursor' => null );
	}

	/** {@inheritdoc} */
	protected function read( $ref, array $source, $pair ) {
		return $this->object_of( (string) $ref, $source, false );
	}

	/**
	 * The objects of a package of objects, with their content: the column value
	 * holds serialize() of the fields by row, with their types. What stays has
	 * none, and so does what a lock holds (AB_MCP_Sync_Export::object_line()).
	 *
	 * @param array[] $refs Each: kind, ref, source.
	 * @return array[]|WP_Error
	 */
	public function export( array $refs ) {
		$out = array();
		foreach ( $refs as $one ) {
			if ( ! is_array( $one ) || ! isset( $one['ref'], $one['source'] ) || ! is_array( $one['source'] ) ) {
				return new WP_Error( 'ab_mcp_sync_object_invalid', 'export() takes a list of array( \'kind\' => …, \'ref\' => …, \'source\' => AB_MCP_Sync_Inventory::source() ). Use that form.' );
			}
			$result = $this->object_of( (string) $one['ref'], $one['source'], true );
			if ( is_array( $result ) ) {
				$out[] = $result + array( 'content' => array() );
			}
		}
		return $out;
	}

	/** The value of the content is one WordPress packs, as that of an option. */
	public static function stored_column( $column ) {
		return 'value' === (string) $column;
	}

	/**
	 * One object: null where the table has no such ref or this site none of its
	 * rows. The form of what goes holds each field as it is compared
	 * (AB_MCP_Sync_Plugin_Settings::plain()), the number of an image as a
	 * reference, without its address, which follows the number, and none that
	 * the plugin adds by itself (filled()); that of what stays only a hash of each field, so a code for a search engine leaves the
	 * site nowhere.
	 *
	 * @param string $ref     Ref.
	 * @param array  $source  Source.
	 * @param bool   $content Whether it comes with its content (export()).
	 * @return array|null
	 */
	private function object_of( $ref, array $source, $content ) {
		$of   = AB_MCP_Sync_Plugin_Settings::of( $ref );
		$rows = AB_MCP_Sync_Plugin_Settings::rows( $ref );
		if ( array() === $rows ) {
			return null;
		}
		$acc      = AB_MCP_Sync_Canon::acc();
		$is       = AB_MCP_Sync_Plugin_Settings::here( $ref );
		$identity = array( 'plugin' => $of['plugin'], 'stays' => $of['stays'], 'version' => $is['version'], 'runs' => $is['runs'] );
		if ( null === $rows ) {
			$acc['unread'][] = 'options';
			return AB_MCP_Sync_Canon::finish( $this->kind(), $ref, $identity, array(), $acc );
		}
		$fields = array();
		$form   = array();
		foreach ( $rows as $name => $row ) {
			$fields[ $name ] = AB_MCP_Sync_Plugin_Settings::fields( $ref, $name, $row['value'] );
			if ( $of['stays'] ) {
				foreach ( $fields[ $name ] as $field => $value ) {
					if ( AB_MCP_Sync_Plugin_Settings::filled( $ref, $name, (string) $field, $value ) ) {
						continue;
					}
					$form[ $name ][ $field ] = hash( 'sha256', AB_MCP_Sync_Canon::encode( AB_MCP_Sync_Canon::structure( AB_MCP_Sync_Plugin_Settings::plain( $value ), $source['ctx'], $acc, $this->kind(), $name ) ) );
				}
				continue;
			}
			$form[ $name ] = $this->form_of( $of['plugin'], $name, $fields[ $name ], $source, $acc );
		}
		if ( $of['stays'] ) {
			// Whatever reading them found is no lock of its own: nobody takes them.
			$acc = AB_MCP_Sync_Canon::acc();
			AB_MCP_Sync_Canon::lock( $acc, $this->kind(), 'stays', $of['plugin'] );
		}
		$result = AB_MCP_Sync_Canon::finish( $this->kind(), $ref, $identity, array( 'plugin' => $of['plugin'], 'fields' => $form ), $acc );
		if ( $content && ! $of['stays'] ) {
			$result['content'] = array(
				'meta'  => array(),
				'row'   => array( 'value' => serialize( $fields ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- the values with their types, as WordPress packs a row.
				'terms' => array(),
			);
		}
		return $result;
	}

	/**
	 * The fields of a row that go, as they are compared.
	 *
	 * @param string $plugin The folder of the plugin.
	 * @param string $row    Option name.
	 * @param array  $fields The fields.
	 * @param array  $source Source.
	 * @param array  $acc    Accumulator.
	 * @return array
	 */
	private function form_of( $plugin, $row, array $fields, array $source, array &$acc ) {
		$out  = array();
		$logo = AB_MCP_Sync_Plugin_Settings::PLUGINS[ $plugin ]['logo'][ $row ] ?? array( '', '' );
		$id   = AB_MCP_Sync_Canon::id_spelling( $fields[ $logo[0] ] ?? 0 );
		$mark = AB_MCP_Sync_Net::mark( $acc );
		AB_MCP_Sync_Credentials::note( $acc, $this->kind(), $row, AB_MCP_Sync_Credentials::unit( '', $fields ) );
		foreach ( $fields as $field => $value ) {
			$at = $row . ':' . $field;
			if ( $field === $logo[0] ) {
				$out[ $field ] = 0 === $id ? '' : self::id_ref( 'post', $value, $acc, $at );
				continue;
			}
			if ( ( $field === $logo[1] && 0 !== $id ) || AB_MCP_Sync_Plugin_Settings::filled( $plugin, $row, (string) $field, $value ) ) {
				continue;
			}
			if ( ! AB_MCP_Sync_Plugin_Settings::may_go( (string) $field, $value ) ) {
				AB_MCP_Sync_Canon::lock( $acc, $this->kind(), 'value', $at );
			}
			$out[ $field ] = AB_MCP_Sync_Canon::structure( AB_MCP_Sync_Plugin_Settings::plain( $value ), $source['ctx'], $acc, $this->kind(), $at );
		}
		AB_MCP_Sync_Net::check( $acc, $mark, $this->kind(), $row, $fields, $source['ctx'] );
		return $out;
	}
}

/**
 * Class AB_MCP_Sync_Kind_Translations: what a person translated by hand with
 * TranslatePress (AB_MCP_Sync_Translations), a bundle of texts of one language
 * each.
 */
class AB_MCP_Sync_Kind_Translations extends AB_MCP_Sync_Db_Kind {

	/** @return string */
	public function kind() {
		return AB_MCP_Sync_Translations::KIND;
	}

	/** @return string[] */
	public function responsibility() {
		return array( 'translations:*' );
	}

	/**
	 * The bundles of each language of this site; of a copy only for a live
	 * site that takes them (AB_MCP_Sync_Translations::told()).
	 *
	 * @param mixed      $source AB_MCP_Sync_Inventory::source().
	 * @param mixed|null $cursor array( 'after' => how many are done ).
	 * @return array|WP_Error
	 */
	public function inventory( $source, $cursor ) {
		$after   = is_array( $cursor ) && isset( $cursor['after'] ) ? (int) $cursor['after'] : 0;
		$objects = array();
		foreach ( AB_MCP_Sync_Translations::told( $source ) ? array_slice( AB_MCP_Sync_Translations::refs(), $after ) : array() as $i => $ref ) {
			if ( $i > 0 && AB_MCP_Sync_Inventory::out_of_time( $source ) ) {
				return array( 'objects' => $objects, 'cursor' => array( 'after' => $after + $i ) );
			}
			$result = $this->read( $ref, $source, $this->kind() );
			if ( is_array( $result ) ) {
				$objects[] = AB_MCP_Sync_Inventory::entry( $result );
			}
		}
		return array( 'objects' => $objects, 'cursor' => null );
	}

	/** {@inheritdoc} */
	protected function read( $ref, array $source, $pair ) {
		return $this->object_of( (string) $ref, $source, false );
	}

	/**
	 * The bundles of a package of objects, with their content: the column
	 * value holds serialize() of a list of the ordinary texts, each its
	 * original and its translation, without a name or a key beside them, in
	 * the very form they were checked in.
	 *
	 * @param array[] $refs Each: kind, ref, source.
	 * @return array[]|WP_Error
	 */
	public function export( array $refs ) {
		$out = array();
		foreach ( $refs as $one ) {
			if ( ! is_array( $one ) || ! isset( $one['ref'], $one['source'] ) || ! is_array( $one['source'] ) ) {
				return new WP_Error( 'ab_mcp_sync_object_invalid', 'export() takes a list of array( \'kind\' => …, \'ref\' => …, \'source\' => AB_MCP_Sync_Inventory::source() ). Use that form.' );
			}
			$result = $this->object_of( (string) $one['ref'], $one['source'], true );
			if ( is_array( $result ) ) {
				$out[] = $result;
			}
		}
		return $out;
	}

	/** The value of the content is one WordPress packs, as that of an option. */
	public static function stored_column( $column ) {
		return 'value' === (string) $column;
	}

	/**
	 * One bundle: null where this site has none of that ref. Its form is its
	 * list (texts), which the line carries as well; whether the language has
	 * translations of a machine is no part of the form, so none of them makes a
	 * bundle a changed one.
	 *
	 * @param string $ref     Ref.
	 * @param array  $source  Source.
	 * @param bool   $content Whether it comes with its content (export()).
	 * @return array|null
	 */
	private function object_of( $ref, array $source, $content ) {
		$is = AB_MCP_Sync_Translations::read( $ref, $source );
		if ( null === $is ) {
			return null;
		}
		$acc = AB_MCP_Sync_Canon::acc();
		if ( ! $is['complete'] ) {
			$acc['unread'][] = AB_MCP_Sync_Translations::UNREAD;
		}
		$texts    = AB_MCP_Sync_Translations::packed( $is['texts'] );
		$identity = array( 'plugin' => AB_MCP_Sync_Translations::PLUGIN ) + AB_MCP_Sync_Translations::of( $ref ) + array( 'machine' => $is['machine'] );
		$result   = AB_MCP_Sync_Canon::finish( $this->kind(), $ref, $identity, array( 'texts' => $texts ), $acc ) + array( 'texts' => $texts );
		if ( $content ) {
			$result['content'] = array(
				'meta'  => array(),
				'row'   => array( 'value' => AB_MCP_Sync_Write::field( array_values( $is['pairs'] ) ) ),
				'terms' => array(),
			);
		}
		return $result;
	}
}

/**
 * Class AB_MCP_Sync_Db_Kinds: the kinds of the database, registered once.
 */
final class AB_MCP_Sync_Db_Kinds {

	/** The kinds in the order of their inventory. */
	const CLASSES = array( 'AB_MCP_Sync_Kind_Post', 'AB_MCP_Sync_Kind_Term', 'AB_MCP_Sync_Kind_Menu', 'AB_MCP_Sync_Kind_Widget_Area', 'AB_MCP_Sync_Kind_Custom_Css', 'AB_MCP_Sync_Kind_Option', 'AB_MCP_Sync_Kind_Attachment', 'AB_MCP_Sync_Kind_Plugin_Settings', 'AB_MCP_Sync_Kind_Translations' );

	/**
	 * Register each kind with AB_MCP_Sync_Kinds that is not there yet.
	 *
	 * @return true|WP_Error
	 */
	public static function register_all() {
		foreach ( self::CLASSES as $class ) {
			$kind = new $class();
			if ( null !== AB_MCP_Sync_Kinds::get( $kind->kind() ) ) {
				continue;
			}
			$done = AB_MCP_Sync_Kinds::register( $kind );
			if ( is_wp_error( $done ) ) {
				return $done;
			}
		}
		return true;
	}

	/**
	 * The kind whose objects are of a pair kind (an object of the inventory
	 * names its pair kind as 'kind').
	 *
	 * @param string $pair Pair kind.
	 * @return AB_MCP_Sync_Db_Kind|null
	 */
	public static function for_pair( $pair ) {
		$kinds = self::all();
		if ( is_wp_error( $kinds ) ) {
			return null;
		}
		foreach ( $kinds as $kind ) {
			if ( in_array( (string) $pair, $kind->pair_kinds(), true ) ) {
				return $kind;
			}
		}
		return null;
	}

	/**
	 * The registered kinds of the database, in the order of CLASSES.
	 *
	 * @return AB_MCP_Sync_Kind[]|WP_Error
	 */
	public static function all() {
		$done = self::register_all();
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		$out = array();
		foreach ( self::CLASSES as $class ) {
			$probe = new $class();
			$out[] = AB_MCP_Sync_Kinds::get( $probe->kind() );
		}
		return $out;
	}
}
