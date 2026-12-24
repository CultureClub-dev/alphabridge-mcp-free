<?php
/**
 * Policy enforcement: capability, write access, tool switches, token scope, rate
 * limiting + shared guards.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Security
 */
class AB_MCP_Security {

	/**
	 * Decide whether the current request may run a tool: permits(), then
	 * the rate limit, which counts this call.
	 *
	 * @param string $name Tool name.
	 * @param array  $def  Tool definition.
	 * @return true|WP_Error
	 */
	public static function authorize( $name, array $def ) {
		$allowed = self::permits( $name, $def );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		// 5. Rate limiting.
		$rl = self::check_rate_limit( get_current_user_id(), $def );
		if ( is_wp_error( $rl ) ) {
			return $rl;
		}

		return true;
	}

	/**
	 * Every check of authorize() but the rate limit: the capability, write
	 * access, the tool's switch and the token's scope. Counts nothing, so a
	 * caller may ask before the call itself: the Abilities API asks an
	 * ability's permission callback once or twice before it runs it
	 * (AB_MCP_Own_Abilities), and the run goes through authorize() once.
	 *
	 * @param string $name Tool name.
	 * @param array  $def  Tool definition.
	 * @return true|WP_Error
	 */
	public static function permits( $name, array $def ) {
		$user_id = get_current_user_id();

		// Every refusal below says why, what the person can do, where (a
		// direct link) and asks the assistant to pass it on and try again
		// (AB_MCP_Guidance::compose()).

		// 1. WordPress capability.
		if ( ! empty( $def['capability'] ) && ! current_user_can( $def['capability'] ) ) {
			$user  = wp_get_current_user();
			$login = is_object( $user ) && isset( $user->user_login ) && '' !== (string) $user->user_login ? (string) $user->user_login : '#' . (int) $user_id;
			return new WP_Error(
				'ab_mcp_forbidden',
				AB_MCP_Guidance::compose(
					sprintf(
						/* translators: 1: tool, 2: capability */
						__( 'The account of this connection lacks the capability "%2$s" that the tool "%1$s" needs.', 'alphabridge-mcp' ),
						$name,
						$def['capability']
					),
					sprintf(
						/* translators: 1: user name of the account, 2: capability */
						__( 'To allow it, ask an administrator to give the account "%1$s" a role with the capability "%2$s" under Users, or connect the app again with an account that has it, such as an administrator.', 'alphabridge-mcp' ),
						$login,
						$def['capability']
					),
					admin_url( 'users.php' )
				)
			);
		}

		// 2. Write access: with it off (the default) only the ordinary
		// reading tools run, not the Mighty ones, whatever their switch and the
		// token's scope say. See AB_MCP_Site_Mode.
		if ( ! AB_MCP_Site_Mode::allows( $name, $def ) ) {
			return AB_MCP_Site_Mode::refusal( $name, $def );
		}

		// 3. Tool must be switched on. Every tool is on until an administrator
		// switches it off under Single tools; switched-off tools are also hidden
		// from tools/list.
		if ( ! AB_MCP_Settings::is_tool_enabled( $name, $def ) ) {
			return new WP_Error(
				'ab_mcp_tool_disabled',
				AB_MCP_Guidance::compose(
					/* translators: %s: tool */
					sprintf( __( 'The tool "%s" is switched off under Single tools of AlphaBridge MCP on this site.', 'alphabridge-mcp' ), $name ),
					/* translators: %s: tool */
					sprintf( __( 'To allow it, an administrator switches "%s" on under AlphaBridge → AI Connection → Single tools and saves the changes.', 'alphabridge-mcp' ), $name ),
					AB_MCP_Guidance::settings_url( 'ab-tool-' . $name )
				)
			);
		}

		// 4. Token scope. A scoped token narrows what it may do WITHIN what its
		// user already may do — it can only ever restrict, never grant. A "read"
		// token runs read tools only; a "content" token adds the editorial tools;
		// "full" (and any pre-4.1 token) is unrestricted. This is defence in depth
		// on top of the capability check above, useful for handing an AI client a
		// deliberately limited key.
		if ( ! AB_MCP_Tool_Registry::scope_allows( AB_MCP_Auth::current_scope(), $name, $def ) ) {
			$scope  = AB_MCP_Auth::current_scope();
			$labels = AB_MCP_Tool_Registry::scope_labels();
			return new WP_Error(
				'ab_mcp_scope',
				AB_MCP_Guidance::compose(
					sprintf(
						/* translators: 1: tool, 2: name of the access level, e.g. Read only */
						__( 'This connection has the access level "%2$s", which does not include the tool "%1$s".', 'alphabridge-mcp' ),
						$name,
						isset( $labels[ $scope ] ) ? $labels[ $scope ] : $scope
					),
					/* translators: %s: name of the widest access level */
					sprintf( __( 'To allow it, connect the app again and choose the access level "%s" on the consent screen, or have an administrator create a connection with that access level under AlphaBridge → AI Connection.', 'alphabridge-mcp' ), $labels['full'] ),
					AB_MCP_Guidance::settings_url( 'ab-connections' )
				)
			);
		}

		return true;
	}

	/**
	 * The rate limit of authorize() for a request that is no tool call:
	 * the hub's REST route for the staging pair (AB_MCP_Staging) counts
	 * towards the same per-minute limit of the account. Counts this call.
	 *
	 * @param int $user_id User id.
	 * @return true|WP_Error
	 */
	public static function check_rate( $user_id ) {
		return self::check_rate_limit( (int) $user_id, array() );
	}

	/**
	 * Fixed-window per-minute rate limit (transient based).
	 * A soft throttle, not a hard security boundary.
	 *
	 * @param int   $user_id User id.
	 * @param array $def     Tool definition.
	 * @return true|WP_Error
	 */
	private static function check_rate_limit( $user_id, array $def ) {
		$per_min = (int) AB_MCP_Settings::get( 'rate_limit_per_min', 120 );
		if ( $per_min > 0 ) {
			$count = self::bump_counter( 'ab_mcp_rl_' . $user_id . '_' . gmdate( 'YmdHi' ), MINUTE_IN_SECONDS );
			if ( $count > $per_min ) {
				return new WP_Error(
					'ab_mcp_rate_limited',
					sprintf(
						/* translators: %d: tool calls per minute */
						__( 'Rate limit reached (per minute): at most %d tool calls per minute for each account. Wait until the next minute, then continue.', 'alphabridge-mcp' ),
						$per_min
					)
				);
			}
		}

		return true;
	}

	/**
	 * Atomically increment a counter. Uses the object cache (atomic increment on
	 * Redis/Memcached) when a persistent backend is present, else falls back to a
	 * transient (best-effort under concurrency).
	 *
	 * @param string $key Counter key.
	 * @param int    $ttl Lifetime in seconds.
	 * @return int New value (post-increment).
	 */
	private static function bump_counter( $key, $ttl ) {
		if ( wp_using_ext_object_cache() ) {
			wp_cache_add( $key, 0, 'ab_mcp', $ttl );
			$n = wp_cache_incr( $key, 1, 'ab_mcp' );
			if ( false !== $n ) {
				return (int) $n;
			}
		}
		$n = (int) get_transient( $key ) + 1;
		set_transient( $key, $n, $ttl );
		return $n;
	}

	/**
	 * Validate tool arguments against the tool's inputSchema. All problems are
	 * collected and reported in ONE error together with the expected schema, so
	 * a client can fix its call in a single round-trip. Unknown fields are
	 * tolerated (ignored) so clients aren't broken by extras.
	 *
	 * @param array $def  Tool definition.
	 * @param array $args Arguments.
	 * @return true|WP_Error
	 */
	public static function validate_args( array $def, array $args ) {
		$schema   = isset( $def['inputSchema'] ) && is_array( $def['inputSchema'] ) ? $def['inputSchema'] : array();
		$props    = isset( $schema['properties'] ) && is_array( $schema['properties'] ) ? $schema['properties'] : array();
		$required = isset( $schema['required'] ) && is_array( $schema['required'] ) ? $schema['required'] : array();
		$problems = array();

		foreach ( $required as $rk ) {
			if ( ! array_key_exists( $rk, $args ) || null === $args[ $rk ] || ( is_string( $args[ $rk ] ) && '' === $args[ $rk ] ) ) {
				/* translators: %s: argument name */
				$problems[] = sprintf( __( 'missing required "%s"', 'alphabridge-mcp' ), $rk );
			}
		}

		foreach ( $args as $key => $value ) {
			if ( ! isset( $props[ $key ]['type'] ) ) {
				continue; // Unknown or type-less property: tolerate.
			}
			switch ( $props[ $key ]['type'] ) {
				case 'string':
					if ( ! is_scalar( $value ) ) {
						/* translators: %s: argument name */
						$problems[] = sprintf( __( '"%s" must be a string', 'alphabridge-mcp' ), $key );
						break;
					}
					if ( is_string( $value ) && strlen( $value ) > 8 * 1024 * 1024 ) {
						/* translators: %s: argument name */
						$problems[] = sprintf( __( '"%s" exceeds the 8 MB size limit (send less per call; a large file is fetched from a public address with wp_upload_media_from_url)', 'alphabridge-mcp' ), $key );
					}
					break;
				case 'integer':
				case 'number':
					if ( ! is_int( $value ) && ! is_float( $value ) && ! ( is_string( $value ) && is_numeric( $value ) ) ) {
						/* translators: %s: argument name */
						$problems[] = sprintf( __( '"%s" must be a number', 'alphabridge-mcp' ), $key );
					}
					break;
				case 'array':
				case 'object':
					if ( ! is_array( $value ) ) {
						/* translators: %s: argument name */
						$problems[] = sprintf( __( '"%s" must be an array/object', 'alphabridge-mcp' ), $key );
						break;
					}
					if ( count( $value ) > 2000 ) {
						/* translators: %s: argument name */
						$problems[] = sprintf( __( '"%s" has too many items (max 2000; split them across several calls)', 'alphabridge-mcp' ), $key );
					}
					break;
			}
		}

		if ( empty( $problems ) ) {
			return true;
		}

		return new WP_Error(
			'ab_mcp_invalid_args',
			sprintf(
				/* translators: 1: problem list, 2: schema summary */
				__( 'Invalid arguments: %1$s. Expected schema: %2$s', 'alphabridge-mcp' ),
				implode( '; ', $problems ),
				self::schema_summary( $props, $required )
			)
		);
	}

	/**
	 * Compact human-readable schema line: name* (type), ... ("*" = required).
	 *
	 * @param array $props    Schema properties.
	 * @param array $required Required keys.
	 * @return string
	 */
	private static function schema_summary( $props, $required ) {
		if ( empty( $props ) || ! is_array( $props ) ) {
			return __( 'no arguments', 'alphabridge-mcp' );
		}
		$parts = array();
		foreach ( $props as $k => $p ) {
			$type    = isset( $p['type'] ) ? (string) $p['type'] : 'any';
			$parts[] = $k . ( in_array( $k, $required, true ) ? '*' : '' ) . ' (' . $type . ')';
		}
		return implode( ', ', $parts );
	}
}
