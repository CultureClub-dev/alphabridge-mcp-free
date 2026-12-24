<?php
/**
 * How the takeover reads the fields of Advanced Custom Fields at a post or
 * page: the one place that says what kind of field a meta key is, and so
 * whether its value is a text, the number of an image, of a page, or
 * nothing the takeover brings. The canonical form (AB_MCP_Sync_Kind_Post),
 * the writer of posts and the way back ask it, so all read a field alike.
 *
 * ACF stores a field as two meta rows: the value under its name, and under
 * _name the key of the field (field_…), its reference. Only the reference
 * says which field it is, never the name: two groups may have a field of one
 * name. The canonical form holds, in place of the reference, the key with
 * the kind (mark()), so two sites that read a field apart (ACF switched off
 * on one, the type changed) never pass for the same, and the writer sees it
 * before it writes (apart()).
 *
 * The two rows are one thing: the writer judges the value wherever one of
 * them changes, writes and removes both or neither
 * (AB_MCP_Sync_Post_Writer::acf_refusal()), and the way back puts both back
 * or neither (pairs()).
 *
 * Read in Advanced Custom Fields 6.8.13.1 and 6.8.10.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-sync-canon.php';
require_once __DIR__ . '/class-sync-refs.php';
require_once __DIR__ . '/class-sync-field-refs.php';

/**
 * Class AB_MCP_Sync_Acf
 */
final class AB_MCP_Sync_Acf {

	/** The types of post whose fields are read so. */
	const TYPES = array( 'post', 'page' );

	/**
	 * What becomes of the value of a type of field; any other type is
	 * 'other', and one that does not read as a field 'unknown'.
	 *
	 * content: read and rewritten like the content of a post; attachment and
	 * post: the id of one image or file, of one post, page or attachment;
	 * posts, links and icon: a list of such ids, or one beside other texts
	 * (LISTS); a field with categories has a kind of its own for each
	 * taxonomy, term: for one term, terms: for a list (kind());
	 * value: like the field of any plugin, its numbers looked at
	 * (AB_MCP_Sync_Field_Refs::stays()); plain: the same, but its numbers are
	 * never an id; password: never taken over.
	 */
	const KINDS = array(
		'text'             => 'content',
		'textarea'         => 'content',
		'wysiwyg'          => 'content',
		'image'            => 'attachment',
		'file'             => 'attachment',
		'post_object'      => 'post',
		'relationship'     => 'posts',
		'page_link'        => 'links',
		'icon_picker'      => 'icon',
		'select'           => 'value',
		'checkbox'         => 'value',
		'radio'            => 'value',
		'button_group'     => 'value',
		'number'           => 'value',
		'range'            => 'value',
		'email'            => 'value',
		'url'              => 'value',
		'link'             => 'value',
		'oembed'           => 'value',
		'true_false'       => 'plain',
		'date_picker'      => 'plain',
		'date_time_picker' => 'plain',
		'time_picker'      => 'plain',
		'color_picker'     => 'plain',
		'google_map'       => 'plain',
		'password'         => 'password',
	);

	/** The kinds whose value is a list of numbers, or holds one beside other texts, with the kind of each number (target()); a list of terms is terms: and its taxonomy (each()). */
	const LISTS = array(
		'posts' => 'post',
		'links' => 'post',
		'icon'  => 'attachment',
	);

	/** @var array<string,array|false> The fields asked for in this request, by key or id; false for none, so ACF looks for an unknown one only once. */
	private static $asked = array();

	/**
	 * The fields of a post by the references among its meta rows: name =>
	 * the key of the field and its kind. None without ACF, and none for a
	 * name the takeover knows itself (AB_MCP_Sync_Field_Refs::unknown()).
	 * Two references of one name say nothing.
	 *
	 * @param array[] $rows Meta rows (key, value), in the order of their ids.
	 * @param string  $type The type of the post.
	 * @return array<string,array{0:string,1:string}>
	 */
	public static function fields( array $rows, $type ) {
		$out = array();
		if ( ! function_exists( 'acf_get_field' ) || ! in_array( $type, self::TYPES, true ) ) {
			return $out;
		}
		foreach ( $rows as $row ) {
			$key  = (string) $row['key'];
			$ref  = (string) $row['value'];
			$name = substr( $key, 1 );
			if ( '' === $name || '_' !== $key[0] || 0 !== strpos( $ref, 'field_' ) || ! AB_MCP_Sync_Field_Refs::unknown( $name ) ) {
				continue;
			}
			$out[ $name ] = array( $ref, isset( $out[ $name ] ) ? 'unknown' : self::kind( $ref, $name ) );
		}
		return $out;
	}

	/**
	 * What stands in the canonical form in place of a reference; null for a
	 * key that is none, or whose field is unknown here (its text then stays),
	 * also for one that names another field by now than as it was read (read()).
	 *
	 * @param array  $fields fields().
	 * @param string $key    Meta key.
	 * @param string $raw    As stored.
	 * @return array|null
	 */
	public static function mark( array $fields, $key, $raw ) {
		$field = '_' === substr( (string) $key, 0, 1 ) ? ( $fields[ substr( (string) $key, 1 ) ] ?? null ) : null;
		return null === $field || 'unknown' === $field[1] || (string) $raw !== $field[0] ? null : array( '~acf' => array( $field[0], $field[1] ) );
	}

	/**
	 * The fields a canonical form holds, by their marks: name => the key of
	 * the field and its kind; of one that names an image, a file, a post or a
	 * term also whether its value is a reference there, and of a list which
	 * numbers in it are. So the journal of a step
	 * keeps how its target reads (AB_MCP_Sync_Engine::aimed()), and «Undo»
	 * reads the post alike (source()) whatever became since of ACF, of the
	 * field group or of what a field names.
	 *
	 * @param array $form Canonical form of a post.
	 * @return array<string,array>
	 */
	public static function read( array $form ) {
		$out  = array();
		$refs = array();
		foreach ( isset( $form['meta'] ) && is_array( $form['meta'] ) ? $form['meta'] : array() as $node ) {
			if ( isset( $node[1]['~acf'] ) && is_array( $node[1]['~acf'] ) && is_string( $node[0] ) ) {
				$out[ substr( $node[0], 1 ) ] = array_values( $node[1]['~acf'] );
			} elseif ( isset( $node[1] ) && is_array( $node[1] ) && is_string( $node[0] ) ) {
				foreach ( array_merge( array( $node[1] ), isset( $node[1]['~php'] ) && is_array( $node[1]['~php'] ) ? array_values( $node[1]['~php'] ) : array() ) as $one ) {
					if ( isset( $one['~ref'] ) ) {
						$refs[ $node[0] ][] = (int) ( $one['id'] ?? 0 );
					}
				}
			}
		}
		foreach ( $out as $name => $field ) {
			if ( null !== self::target( $field[1] ?? '' ) ) {
				$out[ $name ][2] = isset( $refs[ $name ] );
			} elseif ( null !== self::each( $field[1] ?? '' ) ) {
				$out[ $name ][2] = $refs[ $name ] ?? array();
			}
		}
		return $out;
	}

	/**
	 * The source a post is read with, for a comparison with the target of the
	 * step that wrote it: its fields as that step read them (read()), and as
	 * this site reads them now for a journal that does not say.
	 *
	 * @param array $source AB_MCP_Sync_Inventory::source().
	 * @param array $object The object of the journal of the step.
	 * @return array
	 */
	public static function source( array $source, array $object ) {
		return isset( $object['acf'] ) && is_array( $object['acf'] ) ? array( 'acf' => $object['acf'] ) + $source : $source;
	}

	/**
	 * The parts of a journal that go back only together: the value of each
	 * field its step read, or found at the post before, and the reference
	 * beside it.
	 *
	 * @param array $object The object of the journal (acf, acf_was).
	 * @return array[]
	 */
	public static function pairs( array $object ) {
		$names = array_keys( (array) ( $object['acf'] ?? array() ) + (array) ( $object['acf_was'] ?? array() ) );
		return array_map( static fn( $name ) => array( 'meta:' . $name, 'meta:_' . $name ), $names );
	}

	/**
	 * The field a value goes back as, for the right to it on the way back: only
	 * the pair of name and field its step read, the one of its target where
	 * the post had no reference before, else the one it had, if that is the
	 * reference that goes back beside it.
	 *
	 * @param array       $object The object of the journal (acf, acf_was).
	 * @param string      $name   The meta key of the value.
	 * @param string|null $ref    The reference beside it in the backup, null for none.
	 * @return string The key of the field, '' for none.
	 */
	public static function back( array $object, $name, $ref ) {
		$field = $object[ null === $ref ? 'acf' : 'acf_was' ][ $name ] ?? null;
		return self::goes( $field, array() ) && ( null === $ref || $ref === $field[0] ) ? (string) $field[0] : '';
	}

	/**
	 * The first field the two sites read apart, or null: the marks of the
	 * form of the copy against what this site makes of the same rows.
	 *
	 * @param array $form   The canonical form of the copy.
	 * @param array $fields fields() of its rows, asked here.
	 * @return array{0:string,1:bool}|null Its name, and whether one of the two reads the number of an image, a file, a post or a term in it.
	 */
	public static function apart( array $form, array $fields ) {
		$there = array_map( static fn( $field ) => array_slice( $field, 0, 2 ), self::read( $form ) );
		$here  = array_filter( $fields, static fn( $field ) => 'unknown' !== $field[1] );
		foreach ( $there + $here as $name => $field ) {
			$name  = (string) $name;
			$sides = array( $there[ $name ] ?? null, $here[ $name ] ?? null );
			if ( $sides[0] !== $sides[1] ) {
				$names = static fn( $side ) => null !== ( self::target( $side[1] ?? '' ) ?? self::each( $side[1] ?? '' ) );
				return array( $name, $names( $sides[0] ) || $names( $sides[1] ) );
			}
		}
		return null;
	}

	/**
	 * What the number in a field of a kind names (AB_MCP_Sync_Field_Refs::
	 * here()), or null; a kind with one term is term: and its taxonomy.
	 *
	 * @param string $kind Kind.
	 * @return array{space:string,types?:string[],type?:string}|null
	 */
	public static function target( $kind ) {
		if ( 0 === strpos( $kind, 'term:' ) ) {
			return array(
				'space' => 'term',
				'type'  => substr( $kind, 5 ),
			);
		}
		return in_array( $kind, array( 'attachment', 'post' ), true ) ? array(
			'space' => 'post',
			'types' => 'post' === $kind ? array( 'post', 'page', 'attachment' ) : array( 'attachment' ),
		) : null;
	}

	/* ------------------------------------------------ a list of numbers */

	/**
	 * The canonical form of a field whose value is a list of numbers, or holds
	 * one beside other texts: each number that names an object of this site a
	 * reference, in the type it is stored in ("3" and 3 are two); every other
	 * leaf as in any field. Null for any other field, and for a value without
	 * such a number (numbers()).
	 *
	 * @param array  $fields fields(), or as a step read them (read()).
	 * @param string $key    Meta key.
	 * @param string $raw    As stored.
	 * @param array  $ctx    Context.
	 * @param array  $acc    Accumulator.
	 * @return mixed
	 */
	public static function list_form( array $fields, $key, $raw, array $ctx, array &$acc ) {
		$field   = $fields[ $key ] ?? array();
		$numbers = self::numbers( $field[1] ?? '', $raw );
		if ( null === $numbers ) {
			return null;
		}
		$target = self::each( $field[1] );
		$leaf   = static function ( $value, $path ) use ( $numbers, $field, $target, $key, &$acc ) {
			$id = array_key_exists( $path, $numbers ) ? AB_MCP_Sync_Canon::id_spelling( $value ) : 0;
			if ( ! $id ) {
				return null;
			}
			// As a step read it, also where what it names is gone since.
			$here = isset( $field[2] ) ? in_array( $id, (array) $field[2], true ) : AB_MCP_Sync_Field_Refs::here( $target, $id );
			if ( null === $here ) {
				$acc['unread'][] = 'post' === $target['space'] ? 'posts' : 'terms';
			}
			if ( ! $here ) {
				return null;
			}
			$acc['refs'][] = array(
				'space'    => $target['space'],
				'id'       => $id,
				'at'       => 'meta:' . $key,
				'strength' => 'strong',
			);
			return self::entry( $target['space'], $id, $value );
		};
		return AB_MCP_Sync_Canon::value( $raw, $ctx, $acc, 'post', 'meta:' . $key, $leaf );
	}

	/**
	 * The value of such a field as this site stores it: each number the one of
	 * its counterpart here, each address the one of this site, the order and
	 * the type of each as they are. The whole list or nothing: one number
	 * without a counterpart refuses the post. One that names nothing on the
	 * staging site, or is spelled as no number, refuses only where the step
	 * would write the field (AB_MCP_Sync_Post_Writer::numbers_refusal()).
	 *
	 * @param string $kind    Kind.
	 * @param string $key     Meta key.
	 * @param string $raw     As stored on the staging site.
	 * @param array  $line    The line of the package (refs).
	 * @param array  $ctx     AB_MCP_Sync_Post_Writer::target_of() (map, addresses, routes, pending).
	 * @param array  $numbers Key => refusal, and leaves (list_nodes()); changed.
	 * @return string|array|WP_Error|null Null for any other field.
	 */
	public static function list_here( $kind, $key, $raw, array $line, array $ctx, array &$numbers ) {
		$leaves = self::numbers( $kind, $raw );
		if ( null === $leaves ) {
			return null;
		}
		$target  = self::each( $kind );
		$space   = $target['space'];
		$pending = isset( $ctx['pending'] ) && is_array( $ctx['pending'] ) ? $ctx['pending'] : array();
		$named   = array();
		foreach ( isset( $line['refs'] ) && is_array( $line['refs'] ) ? $line['refs'] : array() as $ref ) {
			if ( 'meta:' . $key === ( $ref['at'] ?? null ) && $space === ( $ref['space'] ?? null ) ) {
				$named[ (int) ( $ref['id'] ?? 0 ) ] = true;
			}
		}
		$new     = array();
		$missing = array();
		$gone    = array();
		foreach ( $leaves as $path => $value ) {
			$id = AB_MCP_Sync_Canon::id_spelling( $value );
			if ( null === $id ) {
				// Refused in the words of a field with one number that is spelled as none.
				AB_MCP_Sync_Post_Writer::number_of( $key, 'x1', $line, array(), $ctx, $numbers, 'post' );
			}
			if ( ! $id ) {
				continue;
			}
			$one    = array( 'space' => $space, 'id' => $id );
			$mapped = $ctx['map'][ $space ][ $id ] ?? null;
			if ( isset( $named[ $id ] ) && null === $mapped ) {
				if ( isset( $pending[ $space ][ $id ] ) ) {
					// One the same run makes before: the boundary maps it.
					$new[ $path ] = 0;
				} else {
					$missing[] = $one;
				}
				continue;
			}
			$to   = (int) ( $mapped ?? $id );
			$here = AB_MCP_Sync_Field_Refs::here( $target, $to );
			if ( null === $here ) {
				return AB_MCP_Sync_Post_Writer::unread( sprintf( 'What the numbers in the meta key %s name on this site could not be read.', $key ) );
			}
			$new[ $path ] = $to;
			if ( ! isset( $named[ $id ] ) ) {
				$gone[]                             = $one;
				$numbers[ $key ]['leaves'][ $path ] = array( $value, $here ? self::entry( $space, $to, $value ) : self::typed( $to, $value ) );
			} elseif ( ! $here ) {
				$missing[] = $one;
			}
		}
		$plan    = AB_MCP_Sync_Refs::plan( $ctx['map'] ?? array(), $ctx['addresses'] ?? array(), $ctx['routes'] ?? null );
		$changed = false;
		$written = AB_MCP_Sync_Refs::rewrite_value(
			$raw,
			$plan,
			$changed,
			static function ( $value, $path, &$plan, &$changed ) use ( $new ) {
				if ( ! array_key_exists( $path, $new ) ) {
					return null;
				}
				$to      = self::typed( $new[ $path ], $value );
				$changed = $changed || $to !== $value;
				return $to;
			}
		);
		$missing = array_merge( $missing, AB_MCP_Sync_Post_Writer::unresolved( $plan['missing'], $pending ) );
		if ( array() !== $missing ) {
			return self::unmapped( $key, $missing );
		}
		if ( array() !== $gone ) {
			$numbers[ $key ]['refusal'] = $numbers[ $key ]['refusal'] ?? self::unmapped( $key, $gone );
		}
		// As the metadata API stores it, with no address to rewrite any more.
		$none = AB_MCP_Sync_Refs::plan( array(), array() );
		return is_serialized( $written ) ? AB_MCP_Sync_Post_Writer::meta_value( $written, $none, $changed ) : $written;
	}

	/**
	 * The target form with the numbers of list_here() that name nothing on the
	 * staging site as the form of this site has them.
	 *
	 * @param array $target  Target form.
	 * @param array $numbers AB_MCP_Sync_Post_Writer::number_of().
	 * @return array
	 */
	public static function list_nodes( array $target, array $numbers ) {
		foreach ( isset( $target['meta'] ) && is_array( $target['meta'] ) ? $target['meta'] : array() as $i => $node ) {
			foreach ( is_string( $node[0] ?? null ) ? $numbers[ $node[0] ]['leaves'] ?? array() : array() as $path => list( $was, $is ) ) {
				if ( '' === $path && $was === ( $node[1] ?? null ) ) {
					$target['meta'][ $i ][1] = $is;
				} elseif ( '' !== $path && $was === ( $node[1]['~php'][ $path ] ?? null ) ) {
					$target['meta'][ $i ][1]['~php'][ $path ] = $is;
				}
			}
		}
		return $target;
	}

	/**
	 * What each number in a list of a kind names (target()); null for a kind
	 * that is none.
	 *
	 * @param string $kind Kind.
	 * @return array|null
	 */
	private static function each( $kind ) {
		return self::target( 0 === strpos( $kind, 'terms:' ) ? 'term:' . substr( $kind, 6 ) : ( self::LISTS[ $kind ] ?? '' ) );
	}

	/**
	 * The leaves of a stored value that name an object by its number: path in
	 * the value ('' for the value itself) => leaf. Null for a kind that is no
	 * list, and where there is none: a value as in any other field, an address
	 * alone or an icon that is no image of the media library.
	 *
	 * @param string $kind Kind.
	 * @param string $raw  As stored.
	 * @return array|null
	 */
	private static function numbers( $kind, $raw ) {
		$read = '' === $raw || null === self::each( $kind ) ? array( 'ok' => false ) : AB_MCP_Sync_Canon::unserialized( $raw );
		if ( ! $read['ok'] ) {
			return null;
		}
		$value = $read['value'];
		if ( 'icon' === $kind ) {
			return is_array( $value ) && 'media_library' === ( $value['type'] ?? null ) && isset( $value['value'] ) ? array( 'value' => $value['value'] ) : null;
		}
		$out = is_array( $value ) ? $value : array( '' => $value );
		if ( 'links' === $kind ) {
			$out = array_filter( $out, static fn( $one ) => is_int( $one ) || ( is_string( $one ) && 1 === preg_match( '/^[0-9]+\z/', $one ) ) );
		}
		return array() === $out ? null : $out;
	}

	/**
	 * A number in the type the stored one had, and as a reference (entry()).
	 *
	 * @param int   $id  Number.
	 * @param mixed $was The stored one.
	 * @return int|string
	 */
	private static function typed( $id, $was ) {
		return is_string( $was ) ? (string) $id : $id;
	}

	/**
	 * @param string $space post or term.
	 * @param int    $id    Number.
	 * @param mixed  $was   The stored one.
	 * @return array
	 */
	private static function entry( $space, $id, $was ) {
		return AB_MCP_Sync_Canon::ref( $space, $id ) + ( is_string( $was ) ? array( 'text' => true ) : array() );
	}

	/**
	 * The refusal of a list with numbers that have no counterpart here.
	 *
	 * @param string  $key     Meta key.
	 * @param array[] $missing space, id.
	 * @return WP_Error
	 */
	private static function unmapped( $key, array $missing ) {
		return AB_MCP_Sync_Post_Writer::locked( 'post:field_unmapped', AB_MCP_Sync_Post_Writer::missing_text( $missing ), AB_MCP_Sync_Post_Writer::field_facts( $key, $missing ) );
	}

	/* ------------------------------------------------- what a value is */

	/**
	 * Whether a stored value is read and rewritten like the content of a
	 * post: that of a text field, but not a serialized one, and not a list or
	 * an object in JSON, whose addresses are escaped.
	 *
	 * @param array  $fields fields().
	 * @param string $key    Meta key.
	 * @param string $raw    As stored.
	 * @return bool
	 */
	public static function is_content( array $fields, $key, $raw ) {
		return 'content' === ( $fields[ $key ][1] ?? '' ) && ! is_serialized( $raw ) && ! is_array( AB_MCP_Sync_Canon::json_text( $raw ) );
	}

	/**
	 * Whether a step may write these values of a field: a kind the takeover
	 * brings, or nothing (an empty value, or none at all, which is what ACF
	 * keeps for a field left empty and for the group around others), but
	 * never of a password.
	 *
	 * @param array|null $field  Of fields().
	 * @param string[]   $values The values to store.
	 * @return bool
	 */
	public static function goes( $field, array $values ) {
		$kind = $field[1] ?? 'unknown';
		return ! in_array( $kind, array( 'password', 'unknown' ), true ) && ( 'other' !== $kind || array() === array_diff( $values, array( '' ) ) );
	}

	/**
	 * Whether a content holds a block of ACF, by a field and its reference in
	 * the attributes of a block (name and _name: field_…), however deep.
	 *
	 * @param string $content Post content.
	 * @return bool
	 */
	public static function in_blocks( $content ) {
		if ( false === strpos( (string) $content, 'field_' ) ) {
			return false;
		}
		$holds = static function ( array $value ) use ( &$holds ) {
			foreach ( $value as $key => $one ) {
				if ( is_array( $one ) ? $holds( $one ) : ( is_string( $one ) && 0 === strpos( $one, 'field_' ) && '_' === substr( (string) $key, 0, 1 ) && array_key_exists( substr( (string) $key, 1 ), $value ) ) ) {
					return true;
				}
			}
			return false;
		};
		$parser = new WP_Block_Parser();
		return $holds( $parser->parse( (string) $content ) );
	}

	/**
	 * What ACF calls the field with this meta key for a person: the label of
	 * the one field of that name asked for in this request (fields()), as
	 * plain text; '' for none, or where two of that name have two labels.
	 *
	 * @param string $name Meta key of the value.
	 * @return string
	 */
	public static function label( $name ) {
		$found = array_filter( self::$asked, static fn( $field ) => is_array( $field ) && self::stored_as( $field ) === (string) $name );
		$found = array_unique( array_map( static fn( $field ) => trim( wp_strip_all_tags( (string) ( $field['label'] ?? '' ) ) ), $found ) );
		return 1 === count( $found ) ? (string) reset( $found ) : '';
	}

	/**
	 * Forget the fields asked for (a test that changes them).
	 */
	public static function forget() {
		self::$asked = array();
	}

	/**
	 * The kind of the field with a key, for the name it is stored under
	 * (stored_as()): one in a group is read as the same field outside of one.
	 * One of another name is 'unknown', as is one in anything but a group.
	 *
	 * @param string $ref  The key (field_…).
	 * @param string $name The meta key of the value.
	 * @return string
	 */
	private static function kind( $ref, $name ) {
		$field = self::field( $ref );
		if ( ! is_array( $field ) || ( $field['key'] ?? null ) !== $ref ) {
			return 'unknown';
		}
		$type = (string) ( $field['type'] ?? '' );
		$kind = self::KINDS[ $type ] ?? 'other';
		if ( 'post_object' === $type && ! empty( $field['multiple'] ) ) {
			$kind = 'posts';
		}
		// Fields that keep each other (bidirectional): ACF wrote the other post
		// as well, which goes live as a changed one of its own; the other side
		// of a term is a field of the term, which no click brings.
		if ( 'taxonomy' === $type && empty( $field['bidirectional'] ) ) {
			$kind = ( in_array( $field['field_type'] ?? '', array( 'select', 'radio' ), true ) ? 'term:' : 'terms:' ) . (string) ( $field['taxonomy'] ?? '' );
		}
		return self::stored_as( $field ) === $name ? $kind : 'unknown';
	}

	/**
	 * The meta key ACF stores the value of a field under: its name, in a group
	 * after the names of the groups around it; null for one in anything else
	 * (the rows of a repeater).
	 *
	 * @param array $field A field.
	 * @return string|null
	 */
	private static function stored_as( array $field ) {
		$full = (string) ( $field['name'] ?? '' );
		$up   = self::field( $field['parent'] ?? '' );
		for ( $i = 0; is_array( $up ) && $i < AB_MCP_Sync_Canon::MAX_DEPTH; $i++ ) {
			if ( 'group' !== ( $up['type'] ?? '' ) ) {
				return null;
			}
			$full = ( $up['name'] ?? '' ) . '_' . $full;
			$up   = self::field( $up['parent'] ?? '' );
		}
		return $full;
	}

	/**
	 * A field as ACF knows it, by its key or, for the field around another,
	 * the id of its post; never by a name, which ACF would take any other
	 * text for.
	 *
	 * @param mixed $id Key or id.
	 * @return array|false
	 */
	private static function field( $id ) {
		$id = (string) $id;
		if ( 0 !== strpos( $id, 'field_' ) && 1 !== preg_match( '/^[1-9][0-9]*\z/', $id ) ) {
			return false;
		}
		if ( ! isset( self::$asked[ $id ] ) ) {
			$field              = acf_get_field( $id );
			self::$asked[ $id ] = is_array( $field ) ? $field : false;
		}
		return self::$asked[ $id ];
	}
}
