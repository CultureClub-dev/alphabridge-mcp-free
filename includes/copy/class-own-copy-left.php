<?php
/**
 * What of this site does not belong in the staging copy it makes of itself
 * (AB_MCP_Own_Copy_Rows). The copy looks like this site and carries on
 * nothing of it: nobody is logged in there, no access to this site is one to
 * the copy, and nothing that waits here (a mail, an order, a backup) runs
 * there a second time. What the copy needs to run goes along: accounts with
 * their passwords and rights, active plugins, settings, and the records and
 * statistics of other plugins.
 *
 * THE LIST STANDS HERE ONLY, each entry with its reason: TABLES, of which no
 * row goes; ROWS, by what one column says; GO, what goes of the options of
 * AlphaBridge, and of no other one; SETTINGS, what goes of its settings.
 * STORES says what goes of the access to a store of pictures outside the
 * server: nothing. The copy shows the pictures of this site from there and
 * could delete them there. What the plugin has set besides goes, so they are
 * shown.
 * Three more things are no names: an account goes without the key that sets
 * its password anew (row()); the folder and the address of the uploads go
 * only where they are those of the copy (elsewhere()); and what has the
 * prefix of the copy already, left by another WordPress, would give its
 * accounts rights they do not have here (stays()).
 *
 * UPPER AND LOWER CASE are the same for what stays away, as the database
 * finds an option in either; for what goes, a name is exactly that name.
 *
 * It only computes; it asks no database and no function of WordPress.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-own-copy-values.php';

/**
 * Class AB_MCP_Own_Copy_Left
 */
final class AB_MCP_Own_Copy_Left {

	/** Tables that are empty in the copy, after the prefix; "*" for every one that begins so. */
	const TABLES = array(
		// What AlphaBridge did on this site: its runs, pairs and restore points.
		'ab_mcp_*',
		// The carts of the visitors who are in the shop now.
		'woocommerce_sessions',
		// The keys of apps to this shop: an access to this site is none to its copy.
		'woocommerce_api_keys',
		// Who works on a task at this moment.
		'actionscheduler_claims',
	);

	/** Rows that stay away: of a table, the column that tells, and what it says; "*" as above. */
	const ROWS = array(
		'options'                 => array(
			'option_name',
			array(
				// Kept for a time only, and made anew where it is missing; some are codes of a sign-in under way.
				'_transient_*',
				'_site_transient_*',
				// The tasks that wait in WordPress; it and the plugins plan theirs anew.
				'cron',
				// The links that let an administrator in after a fatal error.
				'recovery_keys',
				// What cookies and links of this site are signed with, where wp-config.php names none; WordPress makes them anew.
				'auth_key',
				'auth_salt',
				'logged_in_key',
				'logged_in_salt',
				'nonce_key',
				'nonce_salt',
				'secure_auth_key',
				'secure_auth_salt',
				'secret_key',
				// The connections of the AI, the keys and the id of this site, its copies, its order, undo, locks: all but GO.
				'ab_mcp_*',
				// The access to a store of pictures outside the server, where it is a row of its own.
				...self::STORE_ROWS,
			),
		),
		'usermeta'                => array(
			'meta_key',
			array(
				// Who is logged in here.
				'session_tokens',
				// The passwords of apps to this site.
				'_application_passwords',
				// What a person has folded or seen on the pages of AlphaBridge here.
				'ab_mcp*',
			),
		),
		'actionscheduler_actions' => array(
			'status',
			// Tasks that still run here: a mail, a payment, an exchange with another service.
			array( 'pending', 'in-progress' ),
		),
	);

	/** The settings of AlphaBridge: they go, but of them only SETTINGS. */
	const OPTIONS = 'ab_mcp_options';

	/** Which tools are switched off. */
	const SWITCHES = 'ab_mcp_tool_state';

	/** The options of AlphaBridge that go, each by exactly this name. */
	const GO = array(
		self::OPTIONS,
		// Which tools are switched off; but not where this is read by the old rule (legacy of the site): there off was never a decision.
		self::SWITCHES,
		// What a person chose for the abilities of other plugins, here and in AlphaBridge MCP Pro: what is off here is not on there.
		'ab_mcp_abilities_on',
		'ab_mcp_pro_abilities_off',
		'ab_mcp_pro_ability_allowlist',
		'ab_mcp_pro_ability_blocklist',
		// What tells the copy that it is one, of which site and until when (AB_MCP_Sync_Copy). What it reports with is a secret and goes by itself (AB_MCP_Own_Copy_Db::put_secret()).
		'ab_mcp_sync_copy_mark',
		// The agreement to the write access of exactly this copy (AB_MCP_Site_Mode::copy_consent()).
		'ab_mcp_copy_consent',
	);

	/**
	 * The settings that go, each only as a single value. Not these: the role
	 * of this site and the copy it is bound to, the password of its preview,
	 * the agreement to its own write access, and what it has noted of itself.
	 */
	const SETTINGS = array(
		'rate_limit_per_min',
		'audit_enabled',
		'connector_url_auth_enabled',
		'modern_protocol',
		'oauth_enabled',
		'oauth_cimd',
		'own_abilities',
		'staging_first',
	);

	/**
	 * Options that do not go: an access to a store of pictures that is a row of
	 * its own. The copy reads none of them either, where somebody fills one in
	 * (AB_MCP_Own_Copy_Quiet).
	 */
	const STORE_ROWS = array(
		// Of the plugin before WP Offload Media, of WP-Stateless and of Media Cloud.
		'aws_settings',
		// What WP Offload Media notes of the settings that stand in the wp-config.php, with a key that is a file (in small letters, as names are compared).
		'as3cf_constant_as3cf_settings',
		'as3cf_constant_wpos3_settings',
		'sm_key_json',
		'mcloud-storage-s3-access-key',
		'mcloud-storage-s3-secret',
		'mcloud-storage-s3-use-credential-provider',
		'mcloud-storage-google-credentials',
		'mcloud-storage-application-default-credentials',
		'mcloud-storage-backblaze-account-id',
		'mcloud-storage-backblaze-key',
		'mcloud-storage-bunnycdn-apikey',
		'mcloud-storage-supabase-key',
		// The names Media Cloud had for them before; it takes them over as it starts.
		'ilab-media-s3-access-key',
		'ilab-media-s3-secret',
		'ilab-media-google-credentials',
		'ilab-media-backblaze-account-id',
		'ilab-media-backblaze-key',
	);

	/** Options that go without these fields, and are read without them in the copy: the access to a store of pictures. */
	const STORES = array(
		// WP Offload Media: keys by their names of today and before, the role of the server, a file with a key.
		'tantan_wordpress_s3' => array( 'access-key-id', 'secret-access-key', 'aws-access-key-id', 'aws-secret-access-key', 'use-server-roles', 'key-file', 'key-file-path' ),
		// Advanced Media Offloader: of each service it knows.
		'advmo_credentials'   => array( 'key', 'secret' ),
	);

	/** @var array{address:string,folders:string[],prefix:string,options:string,usermeta:string,users:string,legacy?:bool} This site; legacy: its switches are read by the rule of an old version. */
	private $site;

	/** @var string The address of the copy, as AB_MCP_Own_Copy_Values::address() writes it. */
	private $address;

	/** @var string[] The folder of the copy by each of its names. */
	private $folders;

	/** @var string The prefix of the copy. */
	private $prefix;

	/**
	 * @param array  $site This site, as AB_MCP_Own_Copy_Values has it, the
	 *                     name of its table users, and how its switches read.
	 * @param string $name   The name of the copy; '' where its address and
	 *                       its folder are those of this site.
	 * @param string $prefix The prefix of the copy.
	 */
	public function __construct( array $site, string $name, string $prefix ) {
		$below         = '' === $name ? '' : '/' . $name;
		$this->site    = $site;
		$this->prefix  = $prefix;
		$this->address = AB_MCP_Own_Copy_Values::address( $site['address'] ) . $below;
		$this->folders = array();
		foreach ( array_filter( $site['folders'] ) as $folder ) {
			$this->folders[] = rtrim( str_replace( '\\', '/', $folder ), '/' ) . $below;
		}
	}

	/* ------------------------------------------------ before it is read */

	/**
	 * Whether no row of a table goes.
	 *
	 * @param string $table Table, by its name on this site.
	 * @return bool
	 */
	public function whole( string $table ): bool {
		return self::is_in( $this->kind( $table ), self::TABLES );
	}

	/**
	 * The column that tells of a row whether it stays away.
	 *
	 * @param string $table Table.
	 * @return string '' where every row goes.
	 */
	public function column( string $table ): string {
		return self::ROWS[ $this->kind( $table ) ][0] ?? '';
	}

	/**
	 * Whether a row stays away, by what that column says alone.
	 *
	 * @param string $table Table.
	 * @param string $says  What the column says.
	 * @return bool
	 */
	public function stays( string $table, string $says ): bool {
		$kind = $this->kind( $table );
		if ( ( 'usermeta' === $kind && 0 === strncasecmp( $says, $this->prefix, strlen( $this->prefix ) ) )
			|| ( 'options' === $kind && 0 === strcasecmp( $says, $this->prefix . 'user_roles' ) ) ) {
			return true;
		}
		return isset( self::ROWS[ $kind ] ) && self::is_in( $says, self::ROWS[ $kind ][1] )
			&& ! ( 'options' === $kind && in_array( $says, self::GO, true ) && ! ( self::SWITCHES === $says && ! empty( $this->site['legacy'] ) ) );
	}

	/* --------------------------------------------------------- a row */

	/**
	 * A row as it goes, with the address and the folder of this site still.
	 *
	 * @param string  $table   Its table.
	 * @param array[] $columns Its columns, each with its name.
	 * @param array   $row     The bytes of each value, or null, by the places
	 *                         of the columns.
	 * @return array|null Null where it stays away.
	 */
	public function row( string $table, array $columns, array $row ): ?array {
		$kind = $this->kind( $table );
		if ( 'users' !== $kind && ! isset( self::ROWS[ $kind ] ) ) {
			return $row;
		}
		$place = array_flip( array_map( 'strtolower', array_column( $columns, 'name' ) ) );
		if ( isset( self::ROWS[ $kind ] ) ) {
			$says = (string) ( $row[ $place[ self::ROWS[ $kind ][0] ] ?? -1 ] ?? '' );
			if ( $this->stays( $table, $says ) ) {
				return null;
			}
			if ( 'options' === $kind && self::OPTIONS === $says && isset( $place['option_value'] ) ) {
				$row[ $place['option_value'] ] = self::settings( (string) $row[ $place['option_value'] ] );
			}
			$store = strtolower( $says );
			if ( 'options' === $kind && isset( self::STORES[ $store ], $place['option_value'] ) ) {
				$set = self::closed( $store, (string) $row[ $place['option_value'] ] );
				if ( null === $set ) {
					return null;
				}
				$row[ $place['option_value'] ] = $set;
			}
		}
		if ( 'users' === $kind && isset( $place['user_activation_key'] ) ) {
			// Who has a link that sets a password anew has it for this site.
			$row[ $place['user_activation_key'] ] = '';
		}
		return $row;
	}

	/**
	 * Whether a row, now with the address and the folder of the copy, names
	 * a place for the uploads that is not in the copy: what is uploaded or
	 * deleted there would be so on this site. Without it WordPress takes
	 * wp-content/uploads of the copy.
	 *
	 * @param string  $table   Its table.
	 * @param array[] $columns Its columns.
	 * @param array   $row     Its values.
	 * @return bool
	 */
	public function elsewhere( string $table, array $columns, array $row ): bool {
		if ( 'options' !== $this->kind( $table ) ) {
			return false;
		}
		$is    = array_combine( array_map( 'strtolower', array_column( $columns, 'name' ) ), $row );
		$name  = strtolower( (string) ( $is['option_name'] ?? '' ) );
		$value = trim( (string) ( $is['option_value'] ?? '' ) );
		if ( '' === $value || ! in_array( $name, array( 'upload_path', 'upload_url_path' ), true ) ) {
			return false;
		}
		if ( 'upload_url_path' === $name ) {
			return ! self::below( AB_MCP_Own_Copy_Values::address( $value ), array( $this->address ) );
		}
		$path = str_replace( '\\', '/', $value );
		// Any other path WordPress takes as one below its own folder.
		return ! self::below( $path, 1 === preg_match( '#^/|^[A-Za-z]:|://#', $path ) ? $this->folders : array( '' ) );
	}

	/* ------------------------------------------------------- helpers */

	/**
	 * What a table is here: options, usermeta or users, whatever this site
	 * calls them, else its name after the prefix.
	 *
	 * @param string $table Table.
	 * @return string In lower case; '' for a table without the prefix.
	 */
	private function kind( $table ) {
		foreach ( array( 'options', 'usermeta', 'users' ) as $kind ) {
			if ( 0 === strcasecmp( $table, $this->site[ $kind ] ) ) {
				return $kind;
			}
		}
		$long = strlen( $this->site['prefix'] );
		return 0 === strncasecmp( $table, $this->site['prefix'], $long ) ? strtolower( substr( $table, $long ) ) : '';
	}

	/**
	 * @param string   $name Name, in upper or lower case.
	 * @param string[] $list Names in lower case; "*" at the end for every one that begins so.
	 * @return bool
	 */
	private static function is_in( $name, array $list ) {
		$name = strtolower( $name );
		foreach ( $list as $one ) {
			if ( '*' === substr( $one, -1 ) ? 0 === strncmp( $name, $one, strlen( $one ) - 1 ) : $name === $one ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The settings of AlphaBridge as they go. Write access is off, and it says
	 * so: without this key the copy would be taken for a site updated from an
	 * old version (AB_MCP_Settings::maybe_upgrade()). It goes on once the copy
	 * has reported, with the agreement given for it.
	 *
	 * @param string $raw The row of this site.
	 * @return string
	 */
	private static function settings( $raw ) {
		$all = @unserialize( $raw, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- a row that does not read gives no setting; no class is made.
		$all = is_array( $all ) ? array_filter( array_intersect_key( $all, array_flip( self::SETTINGS ) ), 'is_scalar' ) : array();
		return serialize( array( 'site_mode' => 'read' ) + $all ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- as WordPress stores it.
	}

	/**
	 * What a plugin has set for a store of pictures, without the access to it.
	 *
	 * @param string $name One of STORES.
	 * @param string $raw  The row of this site.
	 * @return string|null Null where nobody can read it: the access could be in there.
	 */
	private static function closed( $name, $raw ) {
		$all = @unserialize( $raw, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- a row that does not read stays away; no class is made.
		if ( ! is_array( $all ) ) {
			return null;
		}
		$access = array_flip( self::STORES[ $name ] );
		if ( 'advmo_credentials' === $name ) {
			foreach ( $all as $service => $set ) {
				$all[ $service ] = is_array( $set ) ? array_diff_key( $set, $access ) : $set;
			}
		} else {
			$all = array_diff_key( $all, $access );
		}
		return serialize( $all ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- as WordPress stores it.
	}

	/**
	 * @param string   $path    A path or an address, its slashes all "/".
	 * @param string[] $folders Folders, or addresses, without a slash at the end; '' for a path without a folder before it.
	 * @return bool Whether it is one of them or lies below it.
	 */
	private static function below( $path, array $folders ) {
		if ( false !== strpos( "/$path/", '/../' ) ) {
			return false;
		}
		foreach ( $folders as $folder ) {
			if ( '' === $folder || 0 === strpos( "$path/", "$folder/" ) ) {
				return true;
			}
		}
		return false;
	}
}
