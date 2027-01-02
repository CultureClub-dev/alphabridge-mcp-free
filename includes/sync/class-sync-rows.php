<?php
/**
 * The rows the takeover compares, read straight from the tables (Z8,
 * decision 11 of the plan of 01.11.2026): posts, postmeta, terms,
 * term_taxonomy, termmeta, term_relationships, options and the login of a
 * user. Never through get_post(), get_post_meta(), get_term() or
 * get_option(): filters replace values there, and the object cache may hold
 * another state than the table (the lesson of Z7).
 *
 * THREE ANSWERS, as the undo readers give them (AB_MCP_Undo_Objects::select(),
 * AB_MCP_Undo_Meta::rows()): the rows; none (false for one row, an empty list
 * for many); null when the question could not be asked. query() and
 * last_result, not get_row() or get_results(): a SELECT that ran answers with
 * its count, 0 included, and false means it was never made. A caller treats
 * null as "not read", never as "not there".
 *
 * Built on the undo readers where they fit: an option row by its exact name
 * is AB_MCP_Undo_Widgets::row() (a row of another spelling the collation
 * matched is not that row), the rows of one meta key AB_MCP_Undo_Meta::rows().
 * What those do not read — every column of a post, every meta row of an
 * object, the terms of an object, pages of ids for the inventory, a term with
 * its term_group — is read here in the same way. Values come back as the
 * bytes the table holds.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/undo/class-undo-meta.php';
require_once dirname( __DIR__ ) . '/undo/class-undo-widgets.php';

/**
 * Class AB_MCP_Sync_Rows
 */
final class AB_MCP_Sync_Rows {

	/** Every column of the posts table of WordPress 7.1.3 (wp-admin/includes/schema.php). */
	const POST_COLUMNS = array( 'ID', 'post_author', 'post_date', 'post_date_gmt', 'post_content', 'post_title', 'post_excerpt', 'post_status', 'comment_status', 'ping_status', 'post_password', 'post_name', 'to_ping', 'pinged', 'post_modified', 'post_modified_gmt', 'post_content_filtered', 'post_parent', 'guid', 'menu_order', 'post_type', 'post_mime_type', 'comment_count' );

	/** The columns of a term as terms and term_taxonomy hold them. */
	const TERM_COLUMNS = array( 'term_id', 'name', 'slug', 'term_group', 'term_taxonomy_id', 'taxonomy', 'description', 'parent', 'count' );

	/** Rows per page of the inventory readers at most. */
	const MAX_PAGE = 500;

	/** Rows per page of the index of identities (AB_MCP_Sync_Identity) at most. */
	const INDEX_PAGE = 5000;

	/* ------------------------------------------------------------ posts */

	/**
	 * Every column of one post, as stored.
	 *
	 * @param int $id Post id.
	 * @return array<string,string>|false|null
	 */
	public static function post( $id ) {
		global $wpdb;
		if ( ! self::has( array( 'posts' ) ) ) {
			return null;
		}
		$rows = self::select( $wpdb->prepare( 'SELECT ' . implode( ', ', self::POST_COLUMNS ) . " FROM {$wpdb->posts} WHERE ID = %d", (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- columns from POST_COLUMNS, table from $wpdb.
		if ( null === $rows ) {
			return null;
		}
		return isset( $rows[0] ) ? self::columns( $rows[0], self::POST_COLUMNS ) : false;
	}

	/**
	 * The time of the last save of a post as a Unix time, from the value
	 * its row holds (post_modified_gmt), on both sites alike («Datum»,
	 * R4-1): only where that value is exactly Y-m-d H:i:s, is not the zero
	 * date, gives a time after 1970, and that time written in UTC is the
	 * value character for character. Anything else is no date: 0. Never
	 * strtotime() on a value not checked (an empty one gives the time of
	 * now, 30 February the 2nd of March, the zero date and 1969 a negative
	 * number).
	 *
	 * @param mixed $raw The value of post_modified_gmt.
	 * @return int The time, or 0.
	 */
	public static function modified_at( $raw ) {
		if ( ! is_string( $raw ) || 1 !== preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\z/', $raw ) || '0000-00-00 00:00:00' === $raw ) {
			return 0;
		}
		$at = strtotime( $raw . ' UTC' );
		return is_int( $at ) && $at > 0 && gmdate( 'Y-m-d H:i:s', $at ) === $raw ? $at : 0;
	}

	/**
	 * Whether the charset of the site is UTF-8, from its row blog_charset
	 * (utf8, utf-8 in any case, as _wp_specialchars() takes it): the
	 * spellings the HTML of the site is read in. False where it is another
	 * or the row cannot be read.
	 *
	 * @return bool
	 */
	public static function utf8() {
		$row = self::option( 'blog_charset' );
		return is_array( $row ) && in_array( strtolower( trim( (string) $row['value'] ) ), array( 'utf-8', 'utf8' ), true );
	}

	/**
	 * The address of the uploads of this site, from its rows, as
	 * _wp_upload_dir() of the core makes it (wp-includes/functions.php
	 * 7.1.3, :2467-2496), its base only:
	 * - upload_path trimmed; empty ("" or "0") or wp-content/uploads: the
	 *   directory WP_CONTENT_DIR/uploads; not under ABSPATH: path_join(
	 *   ABSPATH, upload_path), which leaves an absolute path as it is
	 *   (path_is_absolute(): "/", "\" or a drive with "\" at its start);
	 *   under ABSPATH (absolute too): upload_path itself;
	 * - upload_url_path where it is set (not "" or "0"); else
	 *   WP_CONTENT_URL/uploads where upload_path is empty, wp-content/uploads
	 *   or the directory itself (absolute: upload_path=/srv/shared/uploads
	 *   gives …/wp-content/uploads); else siteurl/upload_path;
	 * - UPLOADS where it is defined: siteurl/UPLOADS;
	 * siteurl as get_option() gives it (WP_SITEURL where it is defined,
	 * _config_wp_siteurl()). Null where it is not known: a row not read, a
	 * row that holds no text (a serialized value), a stream as upload_path
	 * (whether it is absolute, only the file system tells), a network (the
	 * folder of each site).
	 *
	 * @return string|null Without a slash at its end.
	 */
	public static function uploads_url() {
		$rows = array();
		foreach ( array( 'siteurl', 'upload_path', 'upload_url_path' ) as $name ) {
			// A row that is not there is empty (get_option() gives false); one
			// not read, or one that holds no text, is not known.
			$row = self::option( $name );
			if ( null === $row || ( is_array( $row ) && is_serialized( (string) $row['value'] ) ) ) {
				return null;
			}
			$rows[ $name ] = is_array( $row ) ? (string) $row['value'] : '';
		}
		$siteurl = defined( 'WP_SITEURL' ) ? rtrim( (string) WP_SITEURL, '/\\' ) : $rows['siteurl'];
		$path    = trim( $rows['upload_path'] );
		if ( false !== strpos( $path, '://' ) || is_multisite() ) {
			return null;
		}
		// upload_path === $dir of _wp_upload_dir(): empty, wp-content/uploads,
		// or absolute (path_join() leaves it as it is; under ABSPATH is
		// absolute as well).
		$content_dir = '' === $path || '0' === $path || 'wp-content/uploads' === $path || '/' === $path[0] || '\\' === $path[0] || 1 === preg_match( '#^[a-zA-Z]:\\\\#', $path );
		$url = $rows['upload_url_path'];
		if ( '' === $url || '0' === $url ) {
			$content = defined( 'WP_CONTENT_URL' ) ? (string) WP_CONTENT_URL : $siteurl . '/wp-content';
			$url     = $content_dir ? $content . '/uploads' : rtrim( $siteurl, '/\\' ) . '/' . $path;
		}
		if ( defined( 'UPLOADS' ) ) {
			$url = rtrim( $siteurl, '/\\' ) . '/' . UPLOADS;
		}
		return rtrim( $url, '/' );
	}

	/**
	 * Whether the page of a path exists as WP::parse_request() takes it for
	 * a verbose rule of pages (AB_MCP_Sync_Urls::route()), from the rows,
	 * without the cache: the search of get_page_by_path() (the parts of the
	 * path as rawurlencode( urldecode() ) writes them, %2F a slash, %20 a
	 * space, in lower case as post_name holds an encoded slug; the pages and
	 * attachments of those names; the one whose names up its parents are the
	 * parts, from the last, a page before an attachment), then the status
	 * WP::parse_request() refuses (neither public, protected nor private,
	 * and excluded from search). A part sanitize_title_for_query() would
	 * write otherwise (a space, a dot, a capital letter in an escape …) is
	 * not known.
	 *
	 * @param string $path The path of the page, as the rule matched it.
	 * @return bool|null Null where it is not known.
	 */
	public static function page_path( $path ) {
		global $wpdb;
		if ( ! self::has( array( 'posts' ) ) || ! function_exists( 'get_post_status_object' ) ) {
			return null;
		}
		$path  = str_replace( array( '%2F', '%20' ), array( '/', ' ' ), rawurlencode( urldecode( (string) $path ) ) );
		$parts = array();
		foreach ( explode( '/', trim( $path, '/' ) ) as $part ) {
			$part = (string) preg_replace_callback(
				'/%[0-9A-F]{2}/',
				static function ( $m ) {
					return strtolower( $m[0] );
				},
				$part
			);
			if ( ! preg_match( '/^(?:[a-z0-9_-]|%[0-9a-f]{2})+\z/', $part ) ) {
				return null;
			}
			$parts[] = $part;
		}
		$rows = self::select( "SELECT ID, post_name, post_parent, post_type, post_status FROM {$wpdb->posts} WHERE post_name IN ('" . implode( "','", $parts ) . "') AND post_type IN ( 'page', 'attachment' )" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the parts hold only [a-z0-9_%-], table from $wpdb.
		if ( null === $rows ) {
			return null;
		}
		$pages = array();
		foreach ( $rows as $row ) {
			$pages[ (int) $row['ID'] ] = $row;
		}
		$back  = array_reverse( $parts );
		$found = null;
		foreach ( $pages as $page ) {
			if ( $page['post_name'] !== $back[0] ) {
				continue;
			}
			$count = 0;
			$p     = $page;
			while ( 0 !== (int) $p['post_parent'] && isset( $pages[ (int) $p['post_parent'] ] ) ) {
				++$count;
				$parent = $pages[ (int) $p['post_parent'] ];
				if ( ! isset( $back[ $count ] ) || $parent['post_name'] !== $back[ $count ] ) {
					break;
				}
				$p = $parent;
			}
			if ( 0 === (int) $p['post_parent'] && count( $back ) === $count + 1 && $p['post_name'] === $back[ $count ] ) {
				$found = $page;
				if ( 'page' === $page['post_type'] ) {
					break;
				}
			}
		}
		if ( null === $found ) {
			return false;
		}
		$status = get_post_status_object( (string) $found['post_status'] );
		if ( null === $status ) {
			return null;
		}
		return ! ( ! $status->public && ! $status->protected && ! $status->private && $status->exclude_from_search );
	}

	/**
	 * The posts of some types after an id, oldest id first: the pages of the
	 * inventory.
	 *
	 * @param string[]|null $types Post types, compared byte for byte; null
	 *                             for every type.
	 * @param int           $after Id the page before ended with; 0 at the start.
	 * @param int           $limit Rows at most (MAX_PAGE).
	 * @return array<int,array{ID:int,post_type:string}>|null
	 */
	public static function post_ids( $types, $after, $limit ) {
		global $wpdb;
		if ( is_array( $types ) ) {
			$types = array_values( array_unique( array_map( 'strval', $types ) ) );
			if ( array() === $types ) {
				return array();
			}
		}
		if ( ! self::has( array( 'posts' ) ) ) {
			return null;
		}
		$in   = is_array( $types ) ? ' AND post_type IN ( ' . implode( ', ', array_fill( 0, count( $types ), 'BINARY %s' ) ) . ' )' : '';
		$args = array_merge( array( (int) $after ), is_array( $types ) ? $types : array(), array( self::limit( $limit ) ) );
		$rows = self::select( $wpdb->prepare( "SELECT ID, post_type FROM {$wpdb->posts} WHERE ID > %d{$in} ORDER BY ID ASC LIMIT %d", $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders built above.
		if ( null === $rows ) {
			return null;
		}
		$out = array();
		foreach ( $rows as $row ) {
			$out[] = array(
				'ID'        => (int) $row['ID'],
				'post_type' => (string) $row['post_type'],
			);
		}
		return $out;
	}

	/**
	 * Every meta row of an object, by meta_id: the key and the value as
	 * stored. Every key is in it, also one stored in another letter case
	 * than another (meta_key compares by a collation; here each row keeps
	 * its own bytes).
	 *
	 * @param string $type post or term (AB_MCP_Undo_Meta::TABLES).
	 * @param int    $id   Object id.
	 * @return array<int,array{meta_id:int,key:string,value:string}>|null
	 */
	public static function meta( $type, $id ) {
		global $wpdb;
		if ( ! in_array( $type, array( 'post', 'term' ), true ) ) {
			return null;
		}
		$t = AB_MCP_Undo_Meta::TABLES[ $type ];
		if ( ! self::has( array( $t['table'] ) ) ) {
			return null;
		}
		$table = (string) $wpdb->{$t['table']};
		$rows  = self::select( $wpdb->prepare( "SELECT {$t['pk']} AS meta_id, meta_key, meta_value FROM {$table} WHERE {$t['col']} = %d ORDER BY {$t['pk']} ASC", (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table and columns from AB_MCP_Undo_Meta::TABLES.
		if ( null === $rows ) {
			return null;
		}
		$out = array();
		foreach ( $rows as $row ) {
			$out[] = array(
				'meta_id' => (int) $row['meta_id'],
				'key'     => (string) $row['meta_key'],
				'value'   => null === $row['meta_value'] ? '' : (string) $row['meta_value'],
			);
		}
		return $out;
	}

	/**
	 * The rows of one meta key, by meta_id (AB_MCP_Undo_Meta::rows()), only
	 * those stored under exactly these bytes.
	 *
	 * @param string $type post or term.
	 * @param int    $id   Object id.
	 * @param string $key  Meta key.
	 * @return string[]|null The values.
	 */
	public static function meta_values( $type, $id, $key ) {
		$rows = AB_MCP_Undo_Meta::rows( $type, (int) $id, (string) $key );
		if ( null === $rows ) {
			return null;
		}
		$out = array();
		foreach ( $rows as $row ) {
			if ( (string) $row['key'] === (string) $key ) {
				$out[] = (string) $row['value'];
			}
		}
		return $out;
	}

	/**
	 * The terms an object is assigned to: each with its taxonomy, term id,
	 * slug and term_order, by term_taxonomy_id.
	 *
	 * @param int $object_id Object id.
	 * @return array<int,array{term_id:int,taxonomy:string,slug:string,term_order:int}>|null
	 */
	public static function object_terms( $object_id ) {
		global $wpdb;
		if ( ! self::has( array( 'term_relationships', 'term_taxonomy', 'terms' ) ) ) {
			return null;
		}
		$rows = self::select( $wpdb->prepare( "SELECT tr.term_taxonomy_id, tr.term_order, tt.term_id, tt.taxonomy, t.slug FROM {$wpdb->term_relationships} AS tr INNER JOIN {$wpdb->term_taxonomy} AS tt ON tt.term_taxonomy_id = tr.term_taxonomy_id INNER JOIN {$wpdb->terms} AS t ON t.term_id = tt.term_id WHERE tr.object_id = %d ORDER BY tr.term_taxonomy_id ASC", (int) $object_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- tables from $wpdb.
		if ( null === $rows ) {
			return null;
		}
		$out = array();
		foreach ( $rows as $row ) {
			$out[] = array(
				'term_id'    => (int) $row['term_id'],
				'taxonomy'   => (string) $row['taxonomy'],
				'slug'       => (string) $row['slug'],
				'term_order' => (int) $row['term_order'],
			);
		}
		return $out;
	}

	/**
	 * The objects a term is assigned to, by object id.
	 *
	 * @param int    $term_id  Term id.
	 * @param string $taxonomy Its taxonomy, compared byte for byte.
	 * @return int[]|null
	 */
	public static function term_objects( $term_id, $taxonomy ) {
		global $wpdb;
		if ( ! self::has( array( 'term_relationships', 'term_taxonomy' ) ) ) {
			return null;
		}
		$rows = self::select( $wpdb->prepare( "SELECT tr.object_id FROM {$wpdb->term_relationships} AS tr INNER JOIN {$wpdb->term_taxonomy} AS tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.term_id = %d AND tt.taxonomy = BINARY %s ORDER BY tr.object_id ASC", (int) $term_id, (string) $taxonomy ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- tables from $wpdb.
		if ( null === $rows ) {
			return null;
		}
		return array_map( 'intval', array_column( $rows, 'object_id' ) );
	}

	/* ------------------------------------------------------------ terms */

	/**
	 * One term under exactly this taxonomy: every column of TERM_COLUMNS.
	 *
	 * @param int    $term_id  Term id.
	 * @param string $taxonomy Taxonomy.
	 * @return array<string,string>|false|null
	 */
	public static function term( $term_id, $taxonomy ) {
		global $wpdb;
		if ( ! self::has( array( 'terms', 'term_taxonomy' ) ) ) {
			return null;
		}
		$rows = self::select( $wpdb->prepare( "SELECT t.term_id, t.name, t.slug, t.term_group, tt.term_taxonomy_id, tt.taxonomy, tt.description, tt.parent, tt.count FROM {$wpdb->terms} AS t INNER JOIN {$wpdb->term_taxonomy} AS tt ON tt.term_id = t.term_id WHERE t.term_id = %d AND tt.taxonomy = BINARY %s", (int) $term_id, (string) $taxonomy ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- tables from $wpdb.
		if ( null === $rows ) {
			return null;
		}
		return isset( $rows[0] ) ? self::columns( $rows[0], self::TERM_COLUMNS ) : false;
	}

	/**
	 * The newest revision of a post whose text of one column is, byte for
	 * byte, the text given (the value a part held before the step, for the
	 * answer of a part left: AB_MCP_Sync_Post_Writer::before_value()).
	 *
	 * @param int    $post_id Post.
	 * @param string $column  post_content or post_excerpt (the columns WordPress revises).
	 * @param string $text    The text.
	 * @return int|false|null The id of the revision; false where none holds it; null where the rows could not be read.
	 */
	public static function revision_with( $post_id, $column, $text ) {
		global $wpdb;
		if ( ! in_array( (string) $column, array( 'post_content', 'post_excerpt' ), true ) || ! self::has( array( 'posts' ) ) ) {
			return null;
		}
		$rows = self::select( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_parent = %d AND post_type = 'revision' AND CAST( {$column} AS BINARY ) = CAST( %s AS BINARY ) AND OCTET_LENGTH( {$column} ) = %d ORDER BY ID DESC LIMIT 1", (int) $post_id, (string) $text, strlen( (string) $text ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb, the column from a fixed list.
		if ( null === $rows ) {
			return null;
		}
		return isset( $rows[0]['ID'] ) ? (int) $rows[0]['ID'] : false;
	}

	/**
	 * The taxonomies a term id has rows in (one, unless the core has not
	 * split a shared term).
	 *
	 * @param int $term_id Term id.
	 * @return string[]|null
	 */
	public static function term_taxonomies( $term_id ) {
		global $wpdb;
		if ( ! self::has( array( 'term_taxonomy' ) ) ) {
			return null;
		}
		$rows = self::select( $wpdb->prepare( "SELECT taxonomy FROM {$wpdb->term_taxonomy} WHERE term_id = %d ORDER BY term_taxonomy_id ASC", (int) $term_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb.
		return null === $rows ? null : array_map( 'strval', array_column( $rows, 'taxonomy' ) );
	}

	/**
	 * The terms of some taxonomies after a term_taxonomy_id, in that order.
	 *
	 * @param string[]|null $taxonomies Taxonomies, compared byte for byte;
	 *                                  null for every taxonomy.
	 * @param int           $after      term_taxonomy_id the page before ended with.
	 * @param int           $limit      Rows at most.
	 * @return array<int,array<string,string>>|null
	 */
	public static function terms( $taxonomies, $after, $limit ) {
		global $wpdb;
		if ( is_array( $taxonomies ) ) {
			$taxonomies = array_values( array_unique( array_map( 'strval', $taxonomies ) ) );
			if ( array() === $taxonomies ) {
				return array();
			}
		}
		if ( ! self::has( array( 'terms', 'term_taxonomy' ) ) ) {
			return null;
		}
		$in   = is_array( $taxonomies ) ? ' AND tt.taxonomy IN ( ' . implode( ', ', array_fill( 0, count( $taxonomies ), 'BINARY %s' ) ) . ' )' : '';
		$args = array_merge( array( (int) $after ), is_array( $taxonomies ) ? $taxonomies : array(), array( self::limit( $limit ) ) );
		$rows = self::select( $wpdb->prepare( "SELECT t.term_id, t.name, t.slug, t.term_group, tt.term_taxonomy_id, tt.taxonomy, tt.description, tt.parent, tt.count FROM {$wpdb->term_taxonomy} AS tt INNER JOIN {$wpdb->terms} AS t ON t.term_id = tt.term_id WHERE tt.term_taxonomy_id > %d{$in} ORDER BY tt.term_taxonomy_id ASC LIMIT %d", $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders built above.
		if ( null === $rows ) {
			return null;
		}
		$out = array();
		foreach ( $rows as $row ) {
			$out[] = self::columns( $row, self::TERM_COLUMNS );
		}
		return $out;
	}

	/* ---------------------------------------------------------- options */

	/**
	 * One option row by its exact name (AB_MCP_Undo_Widgets::row()): the
	 * value as stored and the autoload flag.
	 *
	 * @param string $name Option name.
	 * @return array{value:string,autoload:string}|false|null
	 */
	public static function option( $name ) {
		return AB_MCP_Undo_Widgets::row( (string) $name );
	}

	/**
	 * The option rows after an option_id, in that order: name, value,
	 * autoload.
	 *
	 * @param int $after option_id the page before ended with.
	 * @param int $limit Rows at most.
	 * @return array<int,array{option_id:int,name:string,value:string,autoload:string}>|null
	 */
	public static function options( $after, $limit ) {
		global $wpdb;
		if ( ! self::has( array( 'options' ) ) ) {
			return null;
		}
		$rows = self::select( $wpdb->prepare( "SELECT option_id, option_name, option_value, autoload FROM {$wpdb->options} WHERE option_id > %d ORDER BY option_id ASC LIMIT %d", (int) $after, self::limit( $limit ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb.
		if ( null === $rows ) {
			return null;
		}
		$out = array();
		foreach ( $rows as $row ) {
			$out[] = array(
				'option_id' => (int) $row['option_id'],
				'name'      => (string) $row['option_name'],
				'value'     => null === $row['option_value'] ? '' : (string) $row['option_value'],
				'autoload'  => (string) $row['autoload'],
			);
		}
		return $out;
	}

	/**
	 * The rows with the settings of the widgets (widget_<type>), by their
	 * names, each value as stored.
	 *
	 * @return array<string,string>|null
	 */
	public static function widget_rows() {
		global $wpdb;
		if ( ! self::has( array( 'options' ) ) ) {
			return null;
		}
		$rows = self::select( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_name ASC", $wpdb->esc_like( 'widget_' ) . '%' ) );
		return null === $rows ? null : array_column( $rows, 'option_value', 'option_name' );
	}

	/* ------------------------------------------------------------ users */

	/**
	 * The login of a user: the identity of an author on both sides.
	 *
	 * @param int $id User id.
	 * @return string|false|null
	 */
	public static function user_login( $id ) {
		global $wpdb;
		if ( ! self::has( array( 'users' ) ) ) {
			return null;
		}
		$rows = self::select( $wpdb->prepare( "SELECT user_login FROM {$wpdb->users} WHERE ID = %d", (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb.
		if ( null === $rows ) {
			return null;
		}
		return isset( $rows[0]['user_login'] ) ? (string) $rows[0]['user_login'] : false;
	}

	/* ------------------------------------------------- identity index */

	/**
	 * The posts after an id, oldest first, with what names them apart from
	 * their id (AB_MCP_Sync_Identity reads the whole site in pages): id,
	 * type, slug, parent, the time it was made; revisions are left out (no
	 * reference names one).
	 *
	 * @param int $after Id the page before ended with; 0 at the start.
	 * @param int $limit Rows at most (INDEX_PAGE).
	 * @return array<int,array{ID:int,post_type:string,post_name:string,post_parent:int,post_date_gmt:string}>|null
	 */
	public static function post_index( $after, $limit ) {
		global $wpdb;
		if ( ! self::has( array( 'posts' ) ) ) {
			return null;
		}
		$rows = self::select( $wpdb->prepare( "SELECT ID, post_type, post_name, post_parent, post_date_gmt FROM {$wpdb->posts} WHERE ID > %d AND post_type <> 'revision' ORDER BY ID ASC LIMIT %d", (int) $after, max( 1, min( self::INDEX_PAGE, (int) $limit ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb.
		if ( null === $rows ) {
			return null;
		}
		$out = array();
		foreach ( $rows as $row ) {
			$out[] = array(
				'ID'            => (int) $row['ID'],
				'post_type'     => (string) $row['post_type'],
				'post_name'     => (string) $row['post_name'],
				'post_parent'   => (int) $row['post_parent'],
				'post_date_gmt' => (string) ( $row['post_date_gmt'] ?? '' ),
			);
		}
		return $out;
	}

	/**
	 * The title of the entry of additional CSS of a name, which is the folder of
	 * its theme as it is (AB_MCP_Sync_Kind_Custom_Css::theme_of()).
	 *
	 * @param string $name Name of the entry (post_name).
	 * @return string '' for none, or where it does not read.
	 */
	public static function css_title( $name ) {
		global $wpdb;
		$rows = self::select( $wpdb->prepare( "SELECT post_title FROM {$wpdb->posts} WHERE post_type = 'custom_css' AND post_name = %s ORDER BY ID LIMIT 1", (string) $name ) );
		return (string) ( $rows[0]['post_title'] ?? '' );
	}

	/**
	 * A form that is a post (AB_MCP_Sync_Forms), the first that fits and is
	 * not in the trash.
	 *
	 * @param string     $type  Its type.
	 * @param string     $by    number, title, or of Contact Form 7 hash (the beginning of its field _hash) and old (its field _old_cf7_unit_id).
	 * @param string|int $value What it is.
	 * @return array{0:int,1:int} Its number and the time it was made (modified_at()); 0 for none, or where it does not read.
	 */
	public static function form_post( $type, $by, $value ) {
		global $wpdb;
		if ( ! self::has( array( 'posts', 'postmeta' ) ) ) {
			return array( 0, 0 );
		}
		$fits = array(
			'number' => 'p.ID = %d',
			'title'  => 'p.post_title = %s',
			'hash'   => "p.ID IN ( SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_hash' AND meta_value LIKE %s )",
			'old'    => "p.ID IN ( SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_old_cf7_unit_id' AND meta_value = %s )",
		);
		$rows = self::select( $wpdb->prepare( "SELECT p.ID, p.post_date_gmt FROM {$wpdb->posts} AS p WHERE p.post_type = %s AND p.post_status NOT IN ( 'trash', 'auto-draft' ) AND {$fits[ $by ]} ORDER BY p.ID ASC LIMIT 1", (string) $type, 'hash' === $by ? $wpdb->esc_like( (string) $value ) . '%' : $value ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- tables from $wpdb, the condition from the list above.
		return isset( $rows[0] ) ? array( (int) $rows[0]['ID'], self::modified_at( $rows[0]['post_date_gmt'] ) ) : array( 0, 0 );
	}

	/**
	 * The forms of Contact Form 7 outside the trash whose hash begins so
	 * (AB_MCP_Sync_Forms), two at most: none, the one, or more than one.
	 *
	 * @param string $hash The beginning of its field _hash.
	 * @return int[]|null Null where it does not read.
	 */
	public static function forms_with( $hash ) {
		global $wpdb;
		if ( ! self::has( array( 'posts', 'postmeta' ) ) ) {
			return null;
		}
		$rows = self::select( $wpdb->prepare( "SELECT DISTINCT p.ID FROM {$wpdb->posts} AS p INNER JOIN {$wpdb->postmeta} AS m ON m.post_id = p.ID WHERE p.post_type = %s AND p.post_status NOT IN ( 'trash', 'auto-draft' ) AND m.meta_key = '_hash' AND m.meta_value LIKE %s ORDER BY p.ID ASC LIMIT 2", AB_MCP_Sync_Forms::TYPE, $wpdb->esc_like( (string) $hash ) . '%' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- tables from $wpdb.
		return null === $rows ? null : array_map( 'intval', array_column( $rows, 'ID' ) );
	}

	/**
	 * A form that is a row of a table of its plugin (AB_MCP_Sync_Forms), where
	 * this site has the table.
	 *
	 * @param string[] $of Table without the prefix, column of the time, and the column and value of a row in the trash, where it has one.
	 * @param int      $id Its number.
	 * @return array{0:int,1:int} As form_post().
	 */
	public static function form_row( array $of, $id ) {
		global $wpdb;
		if ( ! self::has( array( 'posts' ) ) || ! isset( $wpdb->prefix ) ) {
			return array( 0, 0 );
		}
		$table = (string) $wpdb->prefix . $of[0];
		$there = self::select( $wpdb->prepare( 'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ) );
		$rows  = empty( $there ) ? null : self::select( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE id = %d", (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the name from AB_MCP_Sync_Forms::PLUGINS.
		$row   = $rows[0] ?? null;
		return null === $row || ( isset( $of[3] ) && $of[3] === (string) ( $row[ $of[2] ] ?? '' ) ) ? array( 0, 0 ) : array( (int) $id, self::modified_at( $row[ $of[1] ] ?? null ) );
	}

	/**
	 * The contents that hold one of some words and a number, each of a post of
	 * one of these states; none of a revision or a menu item. A first look: who
	 * asks reads each of them.
	 *
	 * @param string[] $words    The words, one of which stands in it.
	 * @param string   $number   The digits that stand in it as well.
	 * @param string[] $statuses The states.
	 * @return array<int,array{id:int,content:string,made:int}>|null made: the time it was made (modified_at()).
	 */
	public static function contents_with( array $words, $number, array $statuses ) {
		global $wpdb;
		if ( ! self::has( array( 'posts' ) ) ) {
			return null;
		}
		$like = static fn( $text ): string => '%' . $wpdb->esc_like( (string) $text ) . '%';
		$in   = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
		$has  = implode( ' OR ', array_fill( 0, count( $words ), 'post_content LIKE %s' ) );
		$rows = self::select( $wpdb->prepare( "SELECT ID, post_content, post_date_gmt FROM {$wpdb->posts} WHERE post_status IN ( {$in} ) AND post_type NOT IN ( 'revision', 'nav_menu_item' ) AND post_content LIKE %s AND ( {$has} ) ORDER BY ID ASC", array_merge( array_values( $statuses ), array( $like( $number ) ), array_map( $like, array_values( $words ) ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- table from $wpdb, one placeholder for each state and word.
		return null === $rows ? null : array_map(
			static fn( array $row ): array => array(
				'id'      => (int) $row['ID'],
				'content' => (string) $row['post_content'],
				'made'    => self::modified_at( $row['post_date_gmt'] ),
			),
			$rows
		);
	}

	/**
	 * The type of one post: whether a number is the id of one (a revision
	 * too).
	 *
	 * @param int $id Post id.
	 * @return string|false|null
	 */
	public static function post_type_of( $id ) {
		global $wpdb;
		if ( ! self::has( array( 'posts' ) ) ) {
			return null;
		}
		$rows = self::select( $wpdb->prepare( "SELECT post_type FROM {$wpdb->posts} WHERE ID = %d", (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb.
		if ( null === $rows ) {
			return null;
		}
		return isset( $rows[0] ) ? (string) $rows[0]['post_type'] : false;
	}

	/**
	 * The attachments whose file is exactly this one (_wp_attached_file, byte
	 * for byte), two at most: none, the one, or more than one.
	 *
	 * @param string $file The file, relative to the uploads.
	 * @return int[]|null
	 */
	public static function attachments_of( $file ) {
		global $wpdb;
		if ( ! self::has( array( 'posts', 'postmeta' ) ) ) {
			return null;
		}
		$rows = self::select( $wpdb->prepare( "SELECT DISTINCT m.post_id FROM {$wpdb->postmeta} AS m INNER JOIN {$wpdb->posts} AS p ON p.ID = m.post_id WHERE m.meta_key = '_wp_attached_file' AND m.meta_value = BINARY %s AND p.post_type = 'attachment' ORDER BY m.post_id ASC LIMIT 2", (string) $file ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- tables from $wpdb.
		return null === $rows ? null : array_map( 'intval', array_column( $rows, 'post_id' ) );
	}

	/**
	 * Which of some ids are there, asked once for all of them.
	 *
	 * @param string $space post or term.
	 * @param int[]  $ids   Ids.
	 * @return array<int,array>|null id => id and, of a post, post_type and post_status.
	 */
	public static function there( $space, array $ids ) {
		global $wpdb;
		$ids = array_map( 'intval', $ids );
		if ( array() === $ids ) {
			return array();
		}
		if ( ! self::has( array( 'term' === $space ? 'term_taxonomy' : 'posts' ) ) ) {
			return null;
		}
		list( $table, $column, $more ) = 'term' === $space ? array( $wpdb->term_taxonomy, 'term_id', '' ) : array( $wpdb->posts, 'ID', ', post_type, post_status' );
		$in                            = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		$rows                          = self::select( $wpdb->prepare( "SELECT {$column} AS id{$more} FROM {$table} WHERE {$column} IN ( {$in} )", $ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- table and columns from $wpdb and a fixed list, one %d for each id.
		return null === $rows ? null : array_column( $rows, null, 'id' );
	}

	/**
	 * The values of one post meta key after a meta_id, in that order (the
	 * files of the attachments).
	 *
	 * @param string $key   Meta key, compared byte for byte.
	 * @param int    $after meta_id the page before ended with.
	 * @param int    $limit Rows at most (INDEX_PAGE).
	 * @return array<int,array{meta_id:int,post_id:int,value:string}>|null
	 */
	public static function meta_by_key( $key, $after, $limit ) {
		global $wpdb;
		if ( ! self::has( array( 'postmeta' ) ) ) {
			return null;
		}
		$rows = self::select( $wpdb->prepare( "SELECT meta_id, post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = BINARY %s AND meta_id > %d ORDER BY meta_id ASC LIMIT %d", (string) $key, (int) $after, max( 1, min( self::INDEX_PAGE, (int) $limit ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb.
		if ( null === $rows ) {
			return null;
		}
		$out = array();
		foreach ( $rows as $row ) {
			$out[] = array(
				'meta_id' => (int) $row['meta_id'],
				'post_id' => (int) $row['post_id'],
				'value'   => null === $row['meta_value'] ? '' : (string) $row['meta_value'],
			);
		}
		return $out;
	}

	/**
	 * What names the menu items of the site: for each item its label and
	 * the meta rows of the keys asked, by meta_id.
	 *
	 * @param string[] $keys Meta keys.
	 * @return array{titles:array<int,string>,meta:array<int,array{post_id:int,key:string,value:string}>}|null
	 */
	public static function menu_items( array $keys ) {
		global $wpdb;
		if ( ! self::has( array( 'posts', 'postmeta' ) ) || array() === $keys ) {
			return null;
		}
		$titles = self::select( "SELECT ID, post_title FROM {$wpdb->posts} WHERE post_type = 'nav_menu_item' ORDER BY ID ASC" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb.
		$in     = implode( ', ', array_fill( 0, count( $keys ), 'BINARY %s' ) );
		$meta   = self::select( $wpdb->prepare( "SELECT pm.post_id, pm.meta_key, pm.meta_value FROM {$wpdb->postmeta} AS pm INNER JOIN {$wpdb->posts} AS p ON p.ID = pm.post_id WHERE p.post_type = 'nav_menu_item' AND pm.meta_key IN ( {$in} ) ORDER BY pm.meta_id ASC", array_values( array_map( 'strval', $keys ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders built above.
		if ( null === $titles || null === $meta ) {
			return null;
		}
		$out = array(
			'titles' => array(),
			'meta'   => array(),
		);
		foreach ( $titles as $row ) {
			$out['titles'][ (int) $row['ID'] ] = (string) $row['post_title'];
		}
		foreach ( $meta as $row ) {
			$out['meta'][] = array(
				'post_id' => (int) $row['post_id'],
				'key'     => (string) $row['meta_key'],
				'value'   => null === $row['meta_value'] ? '' : (string) $row['meta_value'],
			);
		}
		return $out;
	}

	/**
	 * The numbers of the comments on a post, at most ten, in that order.
	 *
	 * @param int $id Post.
	 * @return int[]|null Null where the table could not be read.
	 */
	public static function comments( $id ) {
		global $wpdb;
		$rows = self::has( array( 'comments' ) ) ? self::select( $wpdb->prepare( "SELECT comment_ID AS id FROM {$wpdb->comments} WHERE comment_post_ID = %d ORDER BY comment_ID ASC LIMIT 10", (int) $id ) ) : null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb.
		return null === $rows ? null : array_map( 'intval', array_column( $rows, 'id' ) );
	}

	/**
	 * The posts under each of these outside the trash, every one of them:
	 * without attachments and revisions, and without menu items, to which
	 * WordPress gives the number above the page they name
	 * (wp_update_nav_menu_item()), though no address hangs on it.
	 *
	 * @param int[] $ids Posts.
	 * @return array<int,int[]>|null By the post above, each with one below it at least; null where the table could not be read.
	 */
	public static function children( array $ids ) {
		global $wpdb;
		if ( array() === $ids ) {
			return array();
		}
		$in   = implode( ', ', array_map( 'intval', $ids ) );
		$rows = self::has( array( 'posts' ) ) ? self::select( "SELECT ID AS id, post_parent AS above FROM {$wpdb->posts} WHERE post_parent IN ( {$in} ) AND post_type NOT IN ( 'attachment', 'revision', 'nav_menu_item' ) AND post_status <> 'trash' ORDER BY ID ASC" ) : null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb, whole numbers.
		if ( null === $rows ) {
			return null;
		}
		$out = array();
		foreach ( $rows as $row ) {
			$out[ (int) $row['above'] ][] = (int) $row['id'];
		}
		return $out;
	}

	/**
	 * The menu items outside the trash one of whose fields holds this number:
	 * the item above (_menu_item_menu_item_parent), or what it names
	 * (_menu_item_object_id) as one of this type.
	 *
	 * @param string $key  The field.
	 * @param int    $id   The number.
	 * @param string $type Their _menu_item_type; '' for any.
	 * @return int[]|null
	 */
	public static function items_with( $key, $id, $type = '' ) {
		global $wpdb;
		$rows = self::has( array( 'posts', 'postmeta' ) ) ? self::select( $wpdb->prepare( "SELECT DISTINCT p.ID AS id FROM {$wpdb->posts} AS p INNER JOIN {$wpdb->postmeta} AS m ON m.post_id = p.ID AND m.meta_key = %s INNER JOIN {$wpdb->postmeta} AS t ON t.post_id = p.ID AND t.meta_key = '_menu_item_type' WHERE p.post_type = 'nav_menu_item' AND p.post_status <> 'trash' AND m.meta_value = %s AND ( '' = %s OR t.meta_value = %s ) ORDER BY p.ID ASC", (string) $key, (string) (int) $id, (string) $type, (string) $type ) ) : null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- tables from $wpdb.
		return null === $rows ? null : array_map( 'intval', array_column( $rows, 'id' ) );
	}

	/**
	 * The terms right under a term.
	 *
	 * @param int    $id       Term.
	 * @param string $taxonomy Its taxonomy.
	 * @return int[]|null
	 */
	public static function terms_under( $id, $taxonomy ) {
		global $wpdb;
		$rows = self::has( array( 'term_taxonomy' ) ) ? self::select( $wpdb->prepare( "SELECT term_id AS id FROM {$wpdb->term_taxonomy} WHERE parent = %d AND taxonomy = BINARY %s ORDER BY term_id ASC", (int) $id, (string) $taxonomy ) ) : null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb.
		return null === $rows ? null : array_map( 'intval', array_column( $rows, 'id' ) );
	}

	/**
	 * What hangs on a post here beside its own rows (the way into the trash,
	 * AB_MCP_Sync_Post_Writer::trash_out(); T2-P4): the numbers of its
	 * comments, of the menu items that name it as a post (_menu_item_type
	 * post_type), of the navigation menus of the block editor
	 * (wp_navigation) whose blocks navigation-link or navigation-submenu
	 * name it (navigation_names(); Codex on T2-P4, 1), and of the posts
	 * under it other than attachments and revisions and outside the trash
	 * (one the way back laid there before it, its steps from the last to
	 * the first, holds it no longer; N2 of Prüfstelle 2); at most ten of
	 * each, in that order. Null where a table could not be read.
	 *
	 * @param int $id Post.
	 * @return array{comments:int[],items:int[],navigations:int[],under:int[]}|null
	 */
	public static function hanging( $id ) {
		global $wpdb;
		if ( ! self::has( array( 'posts', 'postmeta', 'comments' ) ) ) {
			return null;
		}
		$id       = (int) $id;
		$comments = self::comments( $id );
		$out      = array(
			'items'       => self::select( $wpdb->prepare( "SELECT p.ID AS id FROM {$wpdb->posts} AS p INNER JOIN {$wpdb->postmeta} AS o ON o.post_id = p.ID AND o.meta_key = '_menu_item_object_id' INNER JOIN {$wpdb->postmeta} AS t ON t.post_id = p.ID AND t.meta_key = '_menu_item_type' WHERE p.post_type = 'nav_menu_item' AND o.meta_value = %s AND t.meta_value = 'post_type' ORDER BY p.ID ASC LIMIT 10", (string) $id ) ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- tables from $wpdb.
			'navigations' => self::select( $wpdb->prepare( "SELECT ID AS id, post_content FROM {$wpdb->posts} WHERE post_type = 'wp_navigation' AND ( post_content LIKE %s OR post_content LIKE %s ) ORDER BY ID ASC", '%navigation-link%', '%navigation-submenu%' ) ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb.
			'under'       => self::select( $wpdb->prepare( "SELECT ID AS id FROM {$wpdb->posts} WHERE post_parent = %d AND post_type NOT IN ( 'attachment', 'revision' ) AND post_status <> 'trash' ORDER BY ID ASC LIMIT 10", $id ) ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb.
		);
		if ( null === $comments || in_array( null, $out, true ) ) {
			return null;
		}
		$out['navigations'] = array_slice(
			array_filter(
				$out['navigations'],
				static function ( $row ) use ( $id ) {
					return self::navigation_names( (string) $row['post_content'], $id );
				}
			),
			0,
			10
		);
		foreach ( $out as $key => $rows ) {
			$out[ $key ] = array_map( 'intval', array_column( $rows, 'id' ) );
		}
		return array( 'comments' => $comments ) + $out;
	}

	/**
	 * Whether the content of a navigation menu of the block editor names a
	 * post: a block navigation-link or navigation-submenu at any depth whose
	 * id is the post, read with the core's WP_Block_Parser, unless its kind
	 * says the id is a term (taxonomy, as AB_MCP_Sync_Refs reads by_kind).
	 * The core lists such a link with the post's address; in the trash it
	 * would point nowhere.
	 *
	 * @param string $content The content of the navigation menu.
	 * @param int    $id      Post.
	 * @return bool
	 */
	private static function navigation_names( $content, $id ) {
		$parser = new WP_Block_Parser();
		$blocks = $parser->parse( (string) $content );
		while ( array() !== $blocks ) {
			$block = array_shift( $blocks );
			$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
			if ( in_array( $block['blockName'] ?? '', array( 'core/navigation-link', 'core/navigation-submenu' ), true ) && isset( $attrs['id'] ) && is_scalar( $attrs['id'] ) && (string) (int) $id === trim( (string) $attrs['id'] ) && 'taxonomy' !== ( $attrs['kind'] ?? '' ) ) {
				return true;
			}
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				array_push( $blocks, ...array_values( $block['innerBlocks'] ) );
			}
		}
		return false;
	}

	/**
	 * The assignments to the terms of one taxonomy (the themes of the
	 * templates, the menus of the menu items, the languages of Polylang)
	 * after an object and term_taxonomy_id, in that order: object,
	 * term_taxonomy_id and slug.
	 *
	 * @param string $taxonomy   Taxonomy, compared byte for byte.
	 * @param int    $after      object_id the page before ended with; 0 at the start.
	 * @param int    $after_ttid term_taxonomy_id it ended with.
	 * @param int    $limit      Rows at most (INDEX_PAGE).
	 * @return array<int,array{object_id:int,ttid:int,slug:string}>|null
	 */
	public static function relations( $taxonomy, $after, $after_ttid, $limit ) {
		global $wpdb;
		if ( ! self::has( array( 'term_relationships', 'term_taxonomy', 'terms' ) ) ) {
			return null;
		}
		$rows = self::select( $wpdb->prepare( "SELECT tr.object_id, tr.term_taxonomy_id, t.slug FROM {$wpdb->term_relationships} AS tr INNER JOIN {$wpdb->term_taxonomy} AS tt ON tt.term_taxonomy_id = tr.term_taxonomy_id INNER JOIN {$wpdb->terms} AS t ON t.term_id = tt.term_id WHERE tt.taxonomy = BINARY %s AND ( tr.object_id > %d OR ( tr.object_id = %d AND tr.term_taxonomy_id > %d ) ) ORDER BY tr.object_id ASC, tr.term_taxonomy_id ASC LIMIT %d", (string) $taxonomy, (int) $after, (int) $after, (int) $after_ttid, max( 1, min( self::INDEX_PAGE, (int) $limit ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- tables from $wpdb.
		if ( null === $rows ) {
			return null;
		}
		$out = array();
		foreach ( $rows as $row ) {
			$out[] = array(
				'object_id' => (int) $row['object_id'],
				'ttid'      => (int) $row['term_taxonomy_id'],
				'slug'      => (string) $row['slug'],
			);
		}
		return $out;
	}

	/**
	 * Whether the site has the table of WPML (icl_translations).
	 *
	 * @return bool|null
	 */
	public static function wpml_table() {
		global $wpdb;
		if ( ! self::has( array( 'posts' ) ) || ! isset( $wpdb->prefix ) ) {
			return null;
		}
		$found = self::select( $wpdb->prepare( 'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', (string) $wpdb->prefix . 'icl_translations' ) );
		return null === $found ? null : array() !== $found;
	}

	/**
	 * The languages of WPML (its table icl_translations, wpml_table()) after
	 * a translation_id, in that order: the row, element type, id (a post id
	 * for post_*, a term_taxonomy_id for tax_*) and language.
	 *
	 * @param int $after translation_id the page before ended with; 0 at the start.
	 * @param int $limit Rows at most (INDEX_PAGE).
	 * @return array<int,array{row:int,type:string,id:int,language:string}>|null
	 */
	public static function wpml_languages( $after, $limit ) {
		global $wpdb;
		if ( ! self::has( array( 'posts' ) ) || ! isset( $wpdb->prefix ) ) {
			return null;
		}
		$table = (string) $wpdb->prefix . 'icl_translations';
		$rows  = self::select( $wpdb->prepare( "SELECT translation_id, element_type, element_id, language_code FROM `{$table}` WHERE element_id IS NOT NULL AND translation_id > %d ORDER BY translation_id ASC LIMIT %d", (int) $after, max( 1, min( self::INDEX_PAGE, (int) $limit ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the name of the table of WPML (wpml_table()).
		if ( null === $rows ) {
			return null;
		}
		$out = array();
		foreach ( $rows as $row ) {
			$out[] = array(
				'row'      => (int) $row['translation_id'],
				'type'     => (string) $row['element_type'],
				'id'       => (int) $row['element_id'],
				'language' => null === $row['language_code'] ? '' : (string) $row['language_code'],
			);
		}
		return $out;
	}

	/**
	 * The language of one post, or of one term, as the rows of the site say it
	 * now, for what is about to be deleted (AB_MCP_Sync_Gone) or taken out
	 * (AB_MCP_Sync_Out::holds()), without the index of identities
	 * and by its rule (AB_MCP_Sync_Identity::language()): of Polylang where it
	 * names one, which gives a post one language, so a second names none; else
	 * of WPML, whose rows of one language name it, and of two none.
	 *
	 * @param int $id   Post or term.
	 * @param int $ttid The term_taxonomy_id of a term; 0 for a post.
	 * @return string|null '' for none, ? for more than one, as the identity of a line says it; null where a table could not be read.
	 */
	public static function language_now( $id, $ttid = 0 ) {
		global $wpdb;
		$terms = self::object_terms( $id );
		if ( null === $terms ) {
			return null;
		}
		$codes = array_column( array_filter( $terms, static fn( $term ) => ( $ttid > 0 ? 'term_language' : 'language' ) === $term['taxonomy'] ), 'slug' );
		if ( array() === $codes ) {
			$there = self::wpml_table();
			$rows  = true === $there ? self::select( $wpdb->prepare( "SELECT element_type, language_code FROM `{$wpdb->prefix}icl_translations` WHERE element_id = %d ORDER BY translation_id ASC", $ttid > 0 ? (int) $ttid : (int) $id ) ) : ( false === $there ? array() : null ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table of WPML (wpml_table()).
			if ( null === $rows ) {
				return null;
			}
			$codes = array_values( array_unique( array_map( 'strval', array_column( array_filter( $rows, static fn( $row ) => 0 === strpos( (string) $row['element_type'], $ttid > 0 ? 'tax_' : 'post_' ) ), 'language_code' ) ) ) );
		}
		return count( $codes ) > 1 ? '?' : (string) ( $codes[0] ?? '' );
	}

	/* ---------------------------------------------------------- private */

	/**
	 * Run one SELECT and hand back its rows as arrays; null when it could
	 * not run. The answers of AB_MCP_Undo_Objects::select().
	 *
	 * @param string $sql Prepared statement.
	 * @return array[]|null
	 */
	private static function select( $sql ) {
		global $wpdb;
		$ran = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- prepared by the caller; the stored bytes are the point.
		if ( false === $ran || '' !== (string) $wpdb->last_error ) {
			return null;
		}
		$out = array();
		foreach ( is_array( $wpdb->last_result ) ? $wpdb->last_result : array() as $row ) {
			$out[] = (array) $row;
		}
		return $out;
	}

	/**
	 * What a function of WordPress gives, and whether the database refused
	 * one of the queries it made for it: WordPress then answers as if nothing
	 * were there. Each query clears the error of the one before, so it is read
	 * before the next one and at the end.
	 *
	 * @param callable $read   What reads.
	 * @param bool     $failed Set: whether one of its queries was refused.
	 * @return mixed
	 */
	public static function heard( callable $read, &$failed ) {
		global $wpdb;
		$failed = false;
		$asked  = false;
		$look   = static function ( $sql ) use ( &$failed, &$asked ) {
			$failed = $failed || ( $asked && '' !== (string) $GLOBALS['wpdb']->last_error );
			$asked  = true;
			return $sql;
		};
		add_filter( 'query', $look, PHP_INT_MAX );
		try {
			$out = $read();
		} finally {
			remove_filter( 'query', $look, PHP_INT_MAX );
		}
		$failed = $failed || ( $asked && '' !== (string) $wpdb->last_error );
		return $out;
	}

	/**
	 * Does $wpdb have these tables to ask?
	 *
	 * @param string[] $tables Properties of $wpdb.
	 * @return bool
	 */
	private static function has( array $tables ) {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'query' ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return false;
		}
		foreach ( $tables as $t ) {
			if ( empty( $wpdb->$t ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * @param array    $row     Row as read.
	 * @param string[] $columns Columns.
	 * @return array<string,string> Each column as text ('' for NULL).
	 */
	private static function columns( array $row, array $columns ) {
		$out = array();
		foreach ( $columns as $column ) {
			$out[ $column ] = isset( $row[ $column ] ) ? (string) $row[ $column ] : '';
		}
		return $out;
	}

	/**
	 * The rows a page of the inventory readers really holds at most for an
	 * asked limit: a caller that ends its cursor on a short page compares
	 * with this, not with what it asked.
	 *
	 * @param int $limit Asked.
	 * @return int Between 1 and MAX_PAGE.
	 */
	public static function page_size( $limit ) {
		return max( 1, min( self::MAX_PAGE, (int) $limit ) );
	}

	/**
	 * @param int $limit Asked.
	 * @return int page_size().
	 */
	private static function limit( $limit ) {
		return self::page_size( $limit );
	}
}
