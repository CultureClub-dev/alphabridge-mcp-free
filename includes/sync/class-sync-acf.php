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
	 * the field and its kind; of one that names an image, a file or a post
	 * also whether its value is a reference there. So the journal of a step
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
			} elseif ( isset( $node[1]['~ref'] ) && is_string( $node[0] ) ) {
				$refs[ $node[0] ] = true;
			}
		}
		foreach ( $out as $name => $field ) {
			if ( null !== self::target( $field[1] ?? '' ) ) {
				$out[ $name ][2] = isset( $refs[ $name ] );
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
	 * @return array{0:string,1:bool}|null Its name, and whether one of the two reads the number of an image, a file or a post in it.
	 */
	public static function apart( array $form, array $fields ) {
		$there = array_map( static fn( $field ) => array_slice( $field, 0, 2 ), self::read( $form ) );
		$here  = array_filter( $fields, static fn( $field ) => 'unknown' !== $field[1] );
		foreach ( $there + $here as $name => $field ) {
			$name  = (string) $name;
			$sides = array( $there[ $name ] ?? null, $here[ $name ] ?? null );
			if ( $sides[0] !== $sides[1] ) {
				return array( $name, null !== self::target( $sides[0][1] ?? '' ) || null !== self::target( $sides[1][1] ?? '' ) );
			}
		}
		return null;
	}

	/**
	 * What the number in a field of a kind names (AB_MCP_Sync_Field_Refs::
	 * here()), or null.
	 *
	 * @param string $kind Kind.
	 * @return array{space:string,types:string[]}|null
	 */
	public static function target( $kind ) {
		return in_array( $kind, array( 'attachment', 'post' ), true ) ? array(
			'space' => 'post',
			'types' => 'post' === $kind ? array( 'post', 'page', 'attachment' ) : array( 'attachment' ),
		) : null;
	}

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
		$found = array_filter( self::$asked, static fn( $field ) => is_array( $field ) && ( $field['name'] ?? null ) === (string) $name );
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
	 * The kind of the field with a key, for the name it is stored under: the
	 * name of the field; in a group the names of the groups before it. A
	 * field in a group is 'other' (not measured), and one in anything else
	 * (rows of a repeater) 'unknown', as is one of another name.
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
		if ( 'post_object' === $type && ( ! empty( $field['multiple'] ) || ! empty( $field['bidirectional'] ) ) ) {
			$kind = 'other';
		}
		$full = (string) ( $field['name'] ?? '' );
		$up   = self::field( $field['parent'] ?? '' );
		for ( $i = 0; is_array( $up ) && $i < AB_MCP_Sync_Canon::MAX_DEPTH; $i++ ) {
			if ( 'group' !== ( $up['type'] ?? '' ) ) {
				return 'unknown';
			}
			$kind = 'password' === $kind ? $kind : 'other';
			$full = ( $up['name'] ?? '' ) . '_' . $full;
			$up   = self::field( $up['parent'] ?? '' );
		}
		return $full === $name ? $kind : 'unknown';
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
