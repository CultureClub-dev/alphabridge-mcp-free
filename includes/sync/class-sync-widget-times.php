<?php
/**
 * When a person last saved the widgets of an area on this site. WordPress
 * keeps the time of a page and none of a widget area, so an area no click may
 * read (a script in the footer) could be changed on the staging copy and
 * nobody would say that it stays there. The time goes with its line as that
 * of a page does (modified of AB_MCP_Sync_Export::line()), and nothing else.
 *
 * Noted where WordPress stores widgets, whichever screen saves them: the
 * block screen (REST), the Customizer and the classic screen all end in
 * update_option(). A tool that copies a site rewrites the tables past
 * WordPress and notes nothing; the row goes with the copy as every other.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Sync_Widget_Times
 */
final class AB_MCP_Sync_Widget_Times {

	/** The row, not autoloaded: the areas, each with its time (UTC). */
	const OPTION = 'ab_mcp_widget_times';

	/**
	 * An option was stored (updated_option): where it holds widgets and a
	 * person who may edit them saved it, the time of the areas it changed. Not a
	 * request without a person (a scheduled event, a visitor), nor the steps
	 * of a takeover or its way back, which write as the copy or the backup has
	 * it, nor WordPress itself, which moves the widgets into the areas of
	 * another theme: a click that switched the theme here would pass for the
	 * person who made the change by hand, and the list would name it no more.
	 * Whatever fails here is left: the widgets are saved, and an area without
	 * a time is one nobody says anything about.
	 *
	 * @param string $option The option.
	 * @param mixed  $old    Its value before.
	 * @param mixed  $new    Its value now.
	 */
	public static function stored( $option, $old, $new ) {
		$option = (string) $option;
		if ( 'sidebars_widgets' !== $option && 0 !== strpos( $option, 'widget_' ) ) {
			return;
		}
		global $wpdb;
		// A database that refuses a row says nothing to the person who saves their widgets.
		$quiet = is_object( $wpdb ) && method_exists( $wpdb, 'suppress_errors' ) ? $wpdb->suppress_errors( true ) : null;
		try {
			if ( ! did_action( 'init' ) || doing_action( 'after_switch_theme' ) || ! current_user_can( 'edit_theme_options' ) || ( class_exists( 'AB_MCP_Sync_Guard', false ) && AB_MCP_Sync_Guard::$owner ) ) {
				return;
			}
			$lists = (array) ( 'sidebars_widgets' === $option ? $new : get_option( 'sidebars_widgets', array() ) );
			$areas = 'sidebars_widgets' === $option ? self::listed( (array) $old, $lists ) : self::holding( substr( $option, 7 ), (array) $old, (array) $new, $lists );
			if ( array() !== $areas ) {
				update_option( self::OPTION, array_intersect_key( array_fill_keys( $areas, time() ) + (array) get_option( self::OPTION, array() ), $lists ), false );
			}
		} catch ( Throwable $e ) {
			unset( $e );
		} finally {
			if ( null !== $quiet ) {
				$wpdb->suppress_errors( $quiet );
			}
		}
	}

	/**
	 * The areas whose list of widgets is another; not the one of the widgets
	 * nobody sees, nor those WordPress keeps of a theme that is gone.
	 *
	 * @param array $old The lists before.
	 * @param array $new The lists now.
	 * @return string[]
	 */
	private static function listed( array $old, array $new ) {
		$out = array();
		foreach ( $new as $area => $ids ) {
			if ( self::shown( $area, $ids ) && array_values( (array) ( $old[ $area ] ?? array() ) ) !== array_values( $ids ) ) {
				$out[] = (string) $area;
			}
		}
		return $out;
	}

	/**
	 * The areas that hold a widget of a type whose settings are others now.
	 *
	 * @param string $type  The type, as its option names it.
	 * @param array  $old   The settings by number before.
	 * @param array  $new   The settings now.
	 * @param array  $lists The lists of the areas.
	 * @return string[]
	 */
	private static function holding( $type, array $old, array $new, array $lists ) {
		$out = array();
		foreach ( $lists as $area => $ids ) {
			foreach ( self::shown( $area, $ids ) ? $ids : array() as $id ) {
				$n = 1 === preg_match( '/^(.+)-(\d+)\z/', (string) $id, $m ) && $m[1] === $type ? (int) $m[2] : null;
				if ( null !== $n && maybe_serialize( $old[ $n ] ?? null ) !== maybe_serialize( $new[ $n ] ?? null ) ) {
					$out[] = (string) $area;
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * Whether a key of sidebars_widgets is an area a theme shows.
	 *
	 * @param string|int $area Its key.
	 * @param mixed      $ids  Its value.
	 * @return bool
	 */
	private static function shown( $area, $ids ) {
		return is_array( $ids ) && self::area( $area );
	}

	/**
	 * Whether a name of sidebars_widgets is that of an area of a theme: not the
	 * widgets in none, nor those WordPress keeps of an area that is gone. No
	 * visitor sees one of those, and the card counts and names none
	 * (AB_MCP_Transfer::stayed()).
	 *
	 * @param string|int $name The name.
	 * @return bool
	 */
	public static function area( $name ) {
		return 'wp_inactive_widgets' !== $name && 0 !== strpos( (string) $name, 'orphaned_widgets' );
	}
}
