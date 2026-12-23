<?php
/**
 * What the theme switch of «Put this state live» moves on the live site by
 * itself: the widget areas and the menu positions.
 *
 * switch_theme() only notes the switch. The next request that reaches init
 * moves the widgets into the areas of the new theme and the menus to its
 * positions (AB_MCP_Theme_Switch_State names the functions). For the click
 * that looks like a change someone made on the live site after the question,
 * so the widgets and menus of the copy would stay behind.
 *
 * So the click keeps what is on this site right before the step that
 * switches (before()), and before its next fetching it works out with the
 * functions of WordPress what the switch makes of that (computed(); neither
 * writes: measured on WordPress 7.1.3, Twenty Seventeen to Twenty Twenty-One
 * and back). A widget area or menu of the list goes along (settle()) only
 * where all of this holds:
 *
 * 1. right before the step it was as its active pair has it (or the area was
 *    not on this site yet);
 * 2. a run of the click switched the theme, and the theme of the copy runs;
 * 3. it is now exactly what the switch makes of it: the same widgets in the
 *    same order, with the settings of before; the menu at the same positions,
 *    otherwise unchanged;
 * 4. an area is whole: each of its widgets came from an area that passes 1
 *    and has one counterpart on the copy, and each widget the copy has in it
 *    is new or is there with its counterpart (else someone took that away
 *    here);
 * 5. each position a menu takes has the holder the switch makes of the one the
 *    question found, so it replaces no other menu.
 *
 * One that does not pass stays as it is on this site, and the card says so by
 * its name (stays()). An area or menu that goes along gets what this site has
 * now as the base of its pair. Nothing counts as taken over here: its writer
 * compares and books.
 *
 * «Undo» switches the theme back, which for WordPress is another switch: it
 * does not take the widgets apart again that it put into one area. So before
 * each step of the Undo the click keeps what that switch can move (leaving()),
 * and once WordPress moved it, the widgets of each area and the menu positions
 * go back to what they were right before the click switched (returned()), each
 * only where nothing but the click and the two switches changed them. A widget
 * someone added since is no change of the others: it stays in its area. Else
 * they stay as WordPress moves them, which puts back what it made inactive
 * and nobody moved since, and the line of the Undo counts them. The inactive
 * widgets do not count: a plugin the click or its Undo turns on or off changes
 * them too. What the database does not take counts as not undone; it is not
 * tried again.
 *
 * Not seen: a change made while the request runs in which WordPress moves
 * widgets and menus, which WordPress itself overwrites, as with a switch in
 * wp-admin. A theme or plugin that moves widgets or positions of its own
 * when it is turned on: they stay as they are on this site. In the Undo: a
 * widget made new under the number of one deleted since the click; what is
 * changed in the settings of the theme of the copy between the switch back
 * and the next request.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/lifecycle/class-theme-switch-state.php';

/**
 * Class AB_MCP_Put_Live_Theme
 */
final class AB_MCP_Put_Live_Theme {

	/** The key of the theme switch in the list of an entrance. */
	const CHOICE = 'theme_choice|theme_choice';

	/** The kinds a theme switch moves. */
	const KINDS = array( 'widget_area', 'menu' );

	/** The area of the widgets that are in none; it never goes along. */
	const INACTIVE = 'wp_inactive_widgets';

	/** For the hash of the settings of a widget that has none (settings()). */
	const NONE = 'none';

	/* ----------------------------------------------- what a switch can move */

	/**
	 * The menus a switch to $to can move on this site now: the positions of
	 * the theme that runs (old) and those the settings of $to hold (new). The
	 * question keeps them.
	 *
	 * @param string $to The theme the click switches to.
	 * @return array{old:array,new:array}
	 */
	public static function places( $to ) {
		return array(
			'old' => self::positions( self::running() ),
			'new' => self::positions( (string) $to ),
		);
	}

	/**
	 * places(), the widgets of each area, and those the settings of $to
	 * remember (mod). Names and ids only.
	 *
	 * @param string $to The theme the click switches to.
	 * @return array{areas:array,mod:array|false,old:array,new:array}|null Null where something does not read.
	 */
	private static function movable( $to ) {
		$rows  = AB_MCP_Theme_Switch_State::take( $to );
		$areas = self::areas( $rows['sidebars_widgets'] );
		$mods  = $rows[ 'theme_mods_' . $to ] ?? null;
		if ( null === $areas || ( AB_MCP_Theme_Switch_State::ABSENT !== $mods && ! is_array( $mods ) ) ) {
			return null;
		}
		return array(
			'areas' => $areas,
			'mod'   => is_array( $mods ) && is_array( $mods['sidebars_widgets'] ?? null ) ? $mods['sidebars_widgets'] : false,
		) + self::places( $to );
	}

	/**
	 * The menu at each of $places, 0 for none.
	 *
	 * @param string[]   $places    Positions.
	 * @param array|null $positions Positions and their menus; null for those of this site now.
	 * @return array<string,int>
	 */
	public static function held( array $places, $positions = null ) {
		$positions = $positions ?? self::positions( self::running() );
		$out       = array();
		foreach ( $places as $place ) {
			$out[ (string) $place ] = (int) ( $positions[ $place ] ?? 0 );
		}
		return $out;
	}

	/**
	 * What the click binds of a menu now, where a menu of its list that it
	 * wrote since gave a position up: that one counts as held as before, for
	 * nothing there is replaced.
	 *
	 * @param array $was  What the question bound.
	 * @param array $now  The same read now.
	 * @param array $list The list of the click.
	 * @param array $made What the click wrote so far, by key.
	 * @return array
	 */
	public static function given_up( array $was, array $now, array $list, array $made ) {
		foreach ( (array) ( $now['places'] ?? array() ) as $place => $menu ) {
			$before = (int) ( $was['places'][ $place ] ?? 0 );
			if ( 0 !== $menu || 0 === $before ) {
				continue;
			}
			foreach ( array_intersect_key( $list, $made ) as $one ) {
				if ( 'menu' === ( $one['kind'] ?? '' ) && $before === (int) ( $one['live']['ref'] ?? 0 ) ) {
					$now['places'][ $place ] = $before;
				}
			}
		}
		return $now;
	}

	/* --------------------------------------------------------- the switch */

	/**
	 * Whether a thing of the list may go now: with a theme switch in the
	 * list, a widget area or menu only once settle() let it.
	 *
	 * @param array  $list The list of the click.
	 * @param string $key  The key of the thing.
	 * @return bool
	 */
	public static function goes( array $list, $key ) {
		return ! isset( $list[ self::CHOICE ] ) || ! in_array( strstr( (string) $key, '|', true ), self::KINDS, true ) || ! empty( $list[ $key ]['moved'] );
	}

	/**
	 * Whether a thing of the list the click did not write gets its own
	 * sentence: a widget area or menu, after a theme switch of the click, that
	 * did not pass settle() or was changed on this site since. Any other cause
	 * (the copy changed, a lock of the plan) waits as everything else.
	 *
	 * @param array  $pro  The part of the entrance of the click.
	 * @param string $key  The key of the thing.
	 * @param bool   $here Whether it is another on this site than the click binds.
	 * @return bool
	 */
	public static function stays( array $pro, $key, $here ) {
		return isset( $pro['took'][ self::CHOICE ] ) && in_array( strstr( (string) $key, '|', true ), self::KINDS, true ) && ( $here || isset( $pro['moved']['stays'][ $key ] ) );
	}

	/**
	 * movable() right before a step that may switch to $to, with a hash of the
	 * settings of each widget and of each menu without its positions (menus),
	 * and which areas and menus are as their pairs have them (clean). Names
	 * and hashes, no contents.
	 *
	 * @param array  $list The list of the click.
	 * @param string $to   The theme the click switches to.
	 * @return array|null Null where the theme runs already, or something does not read.
	 */
	public static function before( array $list, $to ) {
		$source = self::source();
		$places = '' === (string) $to || self::running() === (string) $to || null === $source ? null : self::movable( $to );
		if ( null === $places ) {
			return null;
		}
		$areas = $places['areas'];
		$was   = $places + array(
			'to'      => (string) $to,
			'from'    => self::running(),
			'widgets' => self::settings( array_merge( self::ids( $areas ), self::ids( (array) ( $places['mod']['data'] ?? array() ) ) ) ),
			'menus'   => array(),
			'clean'   => array(),
			'stays'   => array(),
			'pairs'   => array(),
			'settled' => false,
		);
		$names = array_keys( $areas );
		foreach ( $list as $one ) {
			$kind = (string) ( $one['kind'] ?? '' );
			if ( 'widget_area' === $kind ) {
				$names[] = (string) ( $one['staging']['ref'] ?? '' );
			}
			$ref = 'menu' === $kind ? (int) ( $one['live']['ref'] ?? 0 ) : 0;
			if ( $ref > 0 ) {
				$form                           = self::form( 'menu', $ref, $source );
				$was['menus'][ $ref ]           = null === $form ? '' : self::rest( $form );
				$was['clean'][ 'menu|' . $ref ] = self::clean( 'menu', $ref, $form );
			}
		}
		foreach ( array_unique( array_map( 'strval', $names ) ) as $area ) {
			$was['clean'][ 'widget_area|' . $area ] = self::clean( 'widget_area', $area, self::form( 'widget_area', $area, $source ), isset( $areas[ $area ] ) );
		}
		return $was;
	}

	/**
	 * Before the click fetches anew: once a run of it switched the theme and
	 * WordPress moved widgets and menus, each widget area and menu of the
	 * list that passes (see the head of the file) goes along: its pair gets
	 * what this site has now as its base, and the list binds that. Where
	 * WordPress did not move them yet, or a pair is not written, nothing
	 * changes, and the next fetching asks again.
	 *
	 * @param array    $e    The entry of the click.
	 * @param callable $keep Keeps the entry given: function ( array $e ): bool.
	 * @return array The entry.
	 */
	public static function settle( array $e, callable $keep ) {
		$pro    = $e['pro'];
		$was    = $pro['moved'] ?? null;
		$places = $pro['places'] ?? null;
		if ( ! is_array( $was ) || ! is_array( $places ) || ! empty( $was['settled'] ) || ! isset( $pro['took'][ self::CHOICE ] ) || ! self::moved( $was['to'] ) ) {
			return $e;
		}
		$source = self::source();
		if ( null === $source ) {
			return $e;
		}
		$was['stays'] = array();
		$now          = self::positions( $was['to'] );
		$made         = self::computed( $was );
		$was['made']  = $made;
		$asked        = wp_map_nav_menu_locations( $places['new'], $places['old'] );
		$twins        = self::twins();
		$bind         = array();
		foreach ( array_diff_key( $pro['list'], $e['took'], $pro['took'] ) as $key => $one ) {
			$kind = (string) ( $one['kind'] ?? '' );
			if ( ! in_array( $kind, self::KINDS, true ) || ! is_array( $one['bound'] ?? null ) || 'widget_area|' . self::INACTIVE === $key ) {
				continue;
			}
			// Until it passes.
			$was['stays'][ $key ] = true;
			// A menu the copy made is not here yet (0): only its positions count.
			$ref = 'menu' === $kind ? (int) ( $one['live']['ref'] ?? 0 ) : (string) $one['staging']['ref'];
			if ( 'menu' === $kind ) {
				$takes = array_keys( (array) ( $one['bound']['places'] ?? array() ) );
				$held  = self::held( $takes, $now );
				if ( self::held( $takes, $asked ) !== $held ) {
					// Another menu came to a position this one takes.
					continue;
				}
				$one['bound']['places'] = $held;
			}
			if ( 0 !== $ref ) {
				$form = self::form( $kind, $ref, $source );
				if ( null === $form || empty( $was['clean'][ $kind . '|' . $ref ] ) || ! self::of_the_switch( $form, $was, $made ) ) {
					continue;
				}
				$extra = 'menu' === $kind ? array() : self::counterparts( $form['instances'], $one['bound']['widgets'] ?? null, $was, $twins );
				if ( null === $extra ) {
					continue;
				}
				$one['live']          = array( 'ref' => $ref );
				$one['bound']['ref']  = $ref;
				$one['bound']['live'] = $form['hash'];
				$bind[ $key ]         = array( $kind, (string) $ref, (string) $one['staging']['ref'], $form, $extra );
			}
			$one['moved']        = true;
			$pro['list'][ $key ] = $one;
			unset( $was['stays'][ $key ] );
		}
		$was['settled'] = true;
		$bound          = self::bound( $e, $bind, $keep );
		if ( null === $bound ) {
			// No pair was written: only a menu that is not here yet goes.
			foreach ( array_keys( $bind ) as $key ) {
				$pro['list'][ $key ] = $e['pro']['list'][ $key ];
			}
			$was['settled'] = false;
		}
		$was['pairs'] = $bound ?? $e['pro']['moved']['pairs'];
		$pro['moved'] = $was;
		$e['pro']     = $pro;
		return $e;
	}

	/**
	 * The pairs settle() gave a new base go back to what they were, all or
	 * none, where nothing wrote them since: the click stopped or is taken back
	 * before its run of the contents. A click that goes on settles anew. One
	 * a run left as a rest or unclear stays (it holds what the run made). Not
	 * while a run of the click is open, whose plan holds them; where the
	 * database refuses, the next call tries again.
	 *
	 * @param array $e The entry of the click.
	 * @return array The entry.
	 */
	public static function back( array $e ) {
		$pairs = $e['pro']['moved']['pairs'] ?? array();
		$open  = array() === $pairs ? null : AB_MCP_Sync_Run::open_run();
		if ( array() === $pairs || is_wp_error( $open ) || ( is_array( $open ) && isset( $e['pro']['runs'][ (int) $open['run_id'] ] ) ) ) {
			return $e;
		}
		$done = AB_MCP_Sync_Pairs::transaction(
			static function () use ( $e, $pairs ) {
				foreach ( $pairs as $key => $before ) {
					list( $kind, $ref ) = explode( '|', (string) $key, 2 );
					$pair               = AB_MCP_Sync_Pairs::find_staging( self::source_id(), $kind, $ref );
					if ( is_array( $pair ) && $pair['base_staging'] === self::mark( $e, $key ) && 'active' === $pair['state'] && null === $pair['last_run'] ) {
						$print = AB_MCP_Sync_Pairs::snapshot_hash( AB_MCP_Sync_Pairs::snapshot( (int) $pair['id'] ) );
						$pair  = null === $before ? AB_MCP_Sync_Pairs::discard( (int) $pair['id'], $print ) : AB_MCP_Sync_Pairs::restore( (int) $pair['id'], $before, $print );
					}
					if ( is_wp_error( $pair ) ) {
						return $pair;
					}
				}
				return true;
			}
		);
		if ( true === $done ) {
			foreach ( array_keys( $pairs ) as $key ) {
				unset( $e['pro']['list'][ $key ]['moved'] );
			}
			$e['pro']['moved']['settled'] = false;
		}
		return $e;
	}

	/* ------------------------------------------------------------- the Undo */

	/**
	 * Before a step of the Undo, while the theme of the copy runs: what the
	 * switch back can move on this site now (back), and whether the widgets of
	 * each area (areas) and the menu positions (menus; also those the settings
	 * of the old theme hold) are as the click left them (whole), but for a
	 * widget someone added. The last one before the switch back counts. A click
	 * kept without the old theme (from) has nothing to put back. Where someone
	 * changed the widgets since, the settings of the old theme forget those
	 * that are not where the click left them: WordPress would put one that was
	 * taken away back to where it was before the click. It puts back the
	 * others, as with a switch in wp-admin.
	 *
	 * @param array $e The entry of the click.
	 * @return array The entry.
	 */
	public static function leaving( array $e ) {
		$was = $e['pro']['moved'] ?? null;
		if ( ! is_array( $was ) || ! isset( $was['from'] ) || ! self::moved( $was['to'] ) ) {
			return $e;
		}
		$now  = self::movable( $was['from'] );
		$made = $was['made'] ?? self::computed( $was );
		if ( null !== $now ) {
			$left         = self::left( $now['areas'], $made['areas'], array_keys( $e['pro']['runs'] ) );
			$now['whole'] = array(
				'areas' => self::same( self::seen( $left ), self::seen( $now['areas'], array_merge( self::ids( $was['areas'] ), self::ids( $left ) ) ) ),
				'menus' => self::same( $now['old'], $made['positions'] ) && self::same( $now['new'], $was['old'] ),
			);
			$known = $now['mod']['data'] ?? null;
			if ( ! $now['whole']['areas'] && is_array( $known ) ) {
				$there = array();
				foreach ( $left as $area => $list ) {
					$there[ $area ] = array_intersect( $list, $now['areas'][ $area ] ?? array() );
				}
				$away = array_diff( self::ids( $left ), self::ids( $there ) );
				$keep = array_map( static fn( $list ) => is_array( $list ) ? array_values( array_diff( $list, $away ) ) : $list, $known );
				if ( $keep !== $known ) {
					$name               = 'theme_mods_' . $was['from'];
					$now['mod']['data'] = $keep;
					AB_MCP_Theme_Switch_State::put( $name, array_replace( (array) AB_MCP_Theme_Switch_State::stored_option( $name ), array( 'sidebars_widgets' => $now['mod'] ) ) );
				}
			}
		}
		$e['pro']['moved'] = array(
			'made' => $made,
			'back' => $now,
		) + $was;
		return $e;
	}

	/**
	 * Whether the Undo switched the theme back and returned() is still due.
	 *
	 * @param array $e The entry of the click.
	 * @return bool
	 */
	public static function returning( array $e ) {
		$was = $e['pro']['moved'] ?? null;
		return is_array( $was['back'] ?? null ) && self::running() === $was['from'];
	}

	/**
	 * Once the Undo switched the theme back and WordPress moved widgets and
	 * menus: the widgets of each area and the menu positions as they were
	 * right before the click switched, each only where it was as the click
	 * left it before the switch back and is now exactly what that makes of it,
	 * or back already (a request that ended before the rest), and no widget of
	 * before was deleted since; else it stays and counts (left). What is not
	 * there once written counts as not undone (failed). A widget the click made
	 * or someone added since stays in its area. The settings of the theme of
	 * the copy forget what the switch back put there, so the next click starts
	 * as this one did.
	 *
	 * The way back switches the theme first and then the plugins, so WordPress
	 * may have moved the widgets with other plugins on than this request has.
	 * So of the areas only the widgets count that were there before the switch
	 * back and whose plugin is on now; those of the others go back with the
	 * rest.
	 *
	 * @param array $e The entry of the click.
	 * @return array The entry.
	 */
	public static function returned( array $e ) {
		$was = $e['pro']['moved'] ?? null;
		if ( ! self::returning( $e ) || ! self::moved( $was['from'] ) ) {
			return $e;
		}
		$back   = $was['back'];
		$made   = self::computed( $back );
		$name   = 'theme_mods_' . $was['to'];
		$mods   = AB_MCP_Theme_Switch_State::stored_option( $name );
		$mods   = is_array( $mods ) ? $mods : array();
		$new    = $mods;
		$left   = 0;
		$failed = 0;
		$placed = static fn(): array => (array) self::areas( AB_MCP_Theme_Switch_State::stored_option( 'sidebars_widgets' ) );
		$areas  = $placed();
		$known  = self::ids( $was['made']['areas'] );
		$goal   = $was['areas'];
		$count  = array_intersect( self::ids( $back['areas'] ), array_map( 'strval', array_keys( $GLOBALS['wp_registered_widgets'] ) ) );
		foreach ( $areas as $area => $list ) {
			$more = array_diff( $list, self::ids( $was['areas'] ), $known );
			if ( array() !== $more ) {
				$goal[ $area ] = array_merge( $goal[ $area ] ?? array(), $more );
			}
		}
		$is_back = self::same( self::seen( $areas ), self::seen( $goal ) );
		if ( $back['whole']['areas'] && ! self::deleted( $was ) && ( $is_back || self::same( self::seen( $areas, $count ), self::seen( $made['areas'], $count ) ) ) ) {
			wp_set_sidebars_widgets( $goal );
			$new['sidebars_widgets'] = $was['mod'];
			$failed                 += self::same( $placed(), $goal ) ? 0 : 1;
		} elseif ( ! $is_back ) {
			++$left;
		}
		$now = self::positions( $was['from'] );
		if ( $back['whole']['menus'] && ( self::same( $now, $made['positions'] ) || self::same( $now, $was['old'] ) ) ) {
			set_theme_mod( 'nav_menu_locations', $was['old'] );
			$new['nav_menu_locations'] = $was['new'];
			$failed                   += self::same( self::positions( $was['from'] ), $was['old'] ) ? 0 : 1;
		} elseif ( ! self::same( $now, $was['old'] ) ) {
			++$left;
		}
		foreach ( array( 'sidebars_widgets' => false, 'nav_menu_locations' => array() ) as $mod => $none ) {
			if ( $none === ( $new[ $mod ] ?? $none ) ) {
				unset( $new[ $mod ] );
			}
		}
		if ( $new !== $mods ) {
			AB_MCP_Theme_Switch_State::put( $name, $new );
			$failed += AB_MCP_Theme_Switch_State::stored_option( $name ) === $new ? 0 : 1;
		}
		$e['pro']['moved'] = array(
			'back'   => null,
			'left'   => $left,
			'failed' => $failed,
		) + $was;
		return $e;
	}

	/**
	 * Whether a widget that was in an area right before the click switched is
	 * not there any more, by its settings: the areas do not tell it, for
	 * WordPress takes a widget of a plugin that is turned off out of them as it
	 * switches, and its settings stay.
	 *
	 * @param array $was before().
	 * @return bool
	 */
	private static function deleted( array $was ) {
		return in_array( self::NONE, array_diff_assoc( self::settings( self::ids( $was['areas'] ) ), $was['widgets'] ), true );
	}

	/**
	 * The widgets of each area as the click left them: as the switch put them,
	 * or, where another list is there now, as a run of the click wrote the
	 * area, by its pair (one with a widget the run made is not put back by the
	 * way back).
	 *
	 * @param array $areas The widgets of each area now.
	 * @param array $made  Those the switch made.
	 * @param int[] $runs  The runs of the click.
	 * @return array<string,string[]>
	 */
	private static function left( array $areas, array $made, array $runs ) {
		foreach ( $areas + $made as $area => $unused ) {
			$list = $areas[ $area ] ?? array();
			$pair = ( $made[ $area ] ?? array() ) === $list ? null : AB_MCP_Sync_Pairs::find_live( self::source_id(), 'widget_area', (string) $area );
			$live = is_array( $pair ) && in_array( $pair['last_run'], $runs, true ) ? ( $pair['base_extra']['instances']['live'] ?? null ) : null;
			if ( is_array( $live ) ) {
				$made[ $area ] = array_map( 'strval', $live );
			}
		}
		return $made;
	}

	/**
	 * The areas without the inactive widgets.
	 *
	 * @param array         $areas Areas and their widgets.
	 * @param string[]|null $ids   Only these widgets; null for all.
	 * @return array<string,string[]>
	 */
	private static function seen( array $areas, $ids = null ) {
		unset( $areas[ self::INACTIVE ] );
		return null === $ids ? $areas : array_map( static fn( array $list ): array => array_values( array_intersect( $list, $ids ) ), $areas );
	}

	/**
	 * Whether two lists of areas or of menu positions say the same; an empty
	 * one is as none.
	 *
	 * @param array $a Areas and their widgets, or positions and their menus.
	 * @param array $b The same.
	 * @return bool
	 */
	private static function same( array $a, array $b ) {
		$a = array_filter( $a );
		$b = array_filter( $b );
		ksort( $a );
		ksort( $b );
		return $a === $b;
	}

	/* ------------------------------------------------------------ the pairs */

	/**
	 * The pairs of what goes along with what this site has now as their base,
	 * all or none; each as it was kept in the click first.
	 *
	 * @param array    $e    The entry of the click.
	 * @param array[]  $bind By key: kind, ref here, ref on the copy, form here, base_extra.
	 * @param callable $keep See settle().
	 * @return array<string,string|null>|null The snapshot of each pair before, by key, null for one made here; null where none was written.
	 */
	private static function bound( array $e, array $bind, callable $keep ) {
		$source_id = self::source_id();
		$pairs     = $e['pro']['moved']['pairs'];
		$there     = array();
		foreach ( $bind as $key => $one ) {
			$pair   = AB_MCP_Sync_Pairs::find_live( $source_id, $one[0], $one[1] );
			$before = is_array( $pair ) ? AB_MCP_Sync_Pairs::snapshot( (int) $pair['id'] ) : $pair;
			if ( is_wp_error( $before ) ) {
				return null;
			}
			$there[ $key ] = null === $before ? null : array( $pair, $before );
			$pairs        += array( $key => $before );
		}
		if ( array() === $bind ) {
			return $pairs;
		}
		$e['pro']['moved']['pairs'] = $pairs;
		if ( ! $keep( $e ) ) {
			return null;
		}
		$done = AB_MCP_Sync_Pairs::transaction(
			static function () use ( $e, $bind, $there, $source_id ) {
				foreach ( $bind as $key => $one ) {
					$bases = array(
						'canon'        => $one[3]['canon'],
						'base_live'    => $one[3]['hash'],
						'base_staging' => self::mark( $e, $key ),
						'base_origin'  => 'push',
						'last_run'     => null,
					);
					if ( null === $there[ $key ] ) {
						$bases += array(
							'source_id'   => $source_id,
							'kind'        => $one[0],
							'live_ref'    => $one[1],
							'staging_ref' => $one[2],
						);
						$pair   = AB_MCP_Sync_Pairs::create( $bases + ( array() === $one[4] ? array() : array( 'base_extra' => $one[4] ) ) );
					} else {
						list( $was, $before ) = $there[ $key ];
						$bases               += array() === $one[4] ? array() : array( 'base_extra' => $one[4] + (array) $was['base_extra'] );
						$pair                 = AB_MCP_Sync_Pairs::rebase( (int) $was['id'], $bases, AB_MCP_Sync_Pairs::snapshot_hash( $before ) );
					}
					if ( is_wp_error( $pair ) ) {
						return $pair;
					}
				}
				return true;
			}
		);
		return true === $done ? $pairs : null;
	}

	/**
	 * The base of the side of the copy settle() gives a pair: one no object
	 * has, so the report calls it changed there until its writer compared the
	 * two. A menu of the same number is another menu on each site: the same
	 * hash on both does not mean the same.
	 *
	 * @param array  $e   The entry of the click.
	 * @param string $key The key of the thing.
	 * @return string
	 */
	private static function mark( array $e, $key ) {
		return hash( 'sha256', 'ab-mcp:put-live-theme/1|' . (string) $e['id'] . '|' . (string) $key );
	}

	/**
	 * The widget of the copy each widget of this site is one with, by every
	 * pair of a widget area: by their place where both lists hold the same
	 * widgets in the same order, then by the mapping a run made. Under '' those
	 * of the copy a pair names without the one here.
	 *
	 * @return array<string,string[]>|null Widget here => widgets of the copy; null where the pairs do not read.
	 */
	private static function twins() {
		$out   = array();
		$after = 0;
		do {
			$page = AB_MCP_Sync_Pairs::page( self::source_id(), 'widget_area', $after );
			if ( is_wp_error( $page ) ) {
				return null;
			}
			foreach ( $page['pairs'] as $pair ) {
				$extra = (array) $pair['base_extra'];
				$here  = array_map( 'strval', (array) ( $extra['instances']['live'] ?? array() ) );
				$there = array_map( 'strval', (array) ( $extra['instances']['staging'] ?? array() ) );
				$alike = array_map( array( __CLASS__, 'base' ), $here ) === array_map( array( __CLASS__, 'base' ), $there );
				$map   = $alike ? array_combine( $there, $here ) : array_fill_keys( $there, '' );
				foreach ( array_replace( $map, (array) ( $extra['map'] ?? array() ) ) as $twin => $widget ) {
					$out[ (string) $widget ][ (string) $twin ] = (string) $twin;
				}
			}
			$after = $page['next'];
		} while ( null !== $after );
		return $out;
	}

	/**
	 * The instances and the mapping for the pair of an area with the widgets
	 * $ids now, where it is whole (4 in the head of the file); else null.
	 *
	 * @param string[]      $ids   The widgets.
	 * @param string[]|null $copy  The widgets of the area on the copy.
	 * @param array         $was   before().
	 * @param array|null    $twins twins().
	 * @return array|null
	 */
	private static function counterparts( array $ids, $copy, array $was, $twins ) {
		if ( ! is_array( $copy ) || null === $twins ) {
			return null;
		}
		$there = array();
		foreach ( $ids as $id ) {
			$from = array_keys( array_filter( $was['areas'], static fn( array $list ): bool => in_array( $id, $list, true ) ) );
			if ( 1 !== count( $from ) || empty( $was['clean'][ 'widget_area|' . $from[0] ] ) || 1 !== count( $twins[ $id ] ?? array() ) ) {
				return null;
			}
			$there[] = reset( $twins[ $id ] );
		}
		$known = array_merge( ...array_map( 'array_values', array_values( $twins ) ) );
		return count( array_unique( $there ) ) !== count( $ids ) || array() !== array_diff( array_intersect( $copy, $known ), $there ) ? null : array(
			'instances' => array(
				'live'    => $ids,
				'staging' => $there,
			),
			'map'       => array_combine( $there, $ids ),
		);
	}

	/* ------------------------------------------------------------- reading */

	/**
	 * What a switch makes of what places() read, by the functions of WordPress
	 * in this request, which loaded the new theme. Writes nothing.
	 *
	 * @param array $was before().
	 * @return array{areas:array,positions:array}
	 */
	private static function computed( array $was ) {
		global $sidebars_widgets;
		$held = $sidebars_widgets;
		$mod  = static fn() => $was['mod'];
		add_filter( 'theme_mod_sidebars_widgets', $mod, PHP_INT_MAX );
		$sidebars_widgets = $was['areas']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- put back below.
		try {
			$areas = retrieve_widgets( 'customize' );
		} finally {
			remove_filter( 'theme_mod_sidebars_widgets', $mod, PHP_INT_MAX );
			$sidebars_widgets = $held; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- as it was.
		}
		return array(
			'areas'     => (array) self::areas( $areas ),
			'positions' => wp_map_nav_menu_locations( $was['new'], $was['old'] ),
		);
	}

	/**
	 * Whether an area or menu is exactly what the switch made of it: the
	 * widgets as computed() has them, with the settings of before; the menu at
	 * those positions, otherwise as before.
	 *
	 * @param array $form form() now.
	 * @param array $was  before().
	 * @param array $made computed().
	 * @return bool
	 */
	private static function of_the_switch( array $form, array $was, array $made ) {
		if ( 'menu' === $form['kind'] ) {
			$at = array_map( 'strval', array_keys( array_map( 'intval', $made['positions'] ), (int) $form['ref'], true ) );
			return self::rest( $form ) === ( $was['menus'][ (int) $form['ref'] ] ?? null ) && AB_MCP_Sync_Canon::hash( AB_MCP_Sync_Canon::set( $at ) ) === AB_MCP_Sync_Canon::hash( $form['form']['locations'] );
		}
		$ids = $form['instances'];
		return $ids === ( $made['areas'][ $form['ref'] ] ?? null ) && self::settings( $ids ) === array_replace( array_fill_keys( $ids, '' ), array_intersect_key( $was['widgets'], array_flip( $ids ) ) );
	}

	/**
	 * Whether this site runs the theme $to, this request loaded it, and
	 * WordPress moved widgets and menus already.
	 *
	 * @param string $to The theme.
	 * @return bool
	 */
	private static function moved( $to ) {
		return self::running() === $to && get_stylesheet() === $to && ! AB_MCP_Theme_Switch_State::stored_option( 'theme_switched' );
	}

	/** @return string The theme that runs, as the table holds it. */
	private static function running() {
		return AB_MCP_Theme_Switch_State::active()[0];
	}

	/**
	 * The menu positions the settings of a theme hold.
	 *
	 * @param string $theme The theme.
	 * @return array
	 */
	private static function positions( $theme ) {
		$mods = AB_MCP_Theme_Switch_State::stored_option( 'theme_mods_' . $theme );
		return is_array( $mods ) && is_array( $mods['nav_menu_locations'] ?? null ) ? $mods['nav_menu_locations'] : array();
	}

	/**
	 * The widgets of each area, by its name.
	 *
	 * @param mixed $value The value of sidebars_widgets.
	 * @return array<string,string[]>|null Null for none that reads.
	 */
	private static function areas( $value ) {
		if ( ! is_array( $value ) ) {
			return null;
		}
		unset( $value['array_version'] );
		return array_map( static fn( $list ): array => array_map( 'strval', array_values( (array) $list ) ), $value );
	}

	/**
	 * @param array $areas Areas and their widgets.
	 * @return string[] Every widget.
	 */
	private static function ids( array $areas ) {
		return array_map( 'strval', array_merge( ...array_values( array_map( static fn( $list ): array => array_values( (array) $list ), $areas ) ) ) );
	}

	/**
	 * The hash of the settings of each widget, as its row holds them; NONE
	 * where it holds none.
	 *
	 * @param string[] $ids Widgets.
	 * @return array<string,string>
	 */
	private static function settings( array $ids ) {
		$rows = array();
		$out  = array();
		foreach ( $ids as $id ) {
			$base          = self::base( $id );
			$rows[ $base ] = $rows[ $base ] ?? AB_MCP_Theme_Switch_State::stored_option( 'widget_' . $base );
			$settings      = $rows[ $base ][ (int) substr( $id, strlen( $base ) + 1 ) ] ?? null;
			$out[ $id ]    = null === $settings ? self::NONE : hash( 'sha256', (string) maybe_serialize( $settings ) );
		}
		return $out;
	}

	/**
	 * @param string $id A widget (text-2).
	 * @return string What it is (text).
	 */
	private static function base( $id ) {
		return (string) preg_replace( '/-\d+\z/', '', (string) $id );
	}

	/**
	 * An area or menu of this site as the report compares it.
	 *
	 * @param string     $kind   widget_area or menu.
	 * @param string|int $ref    Its ref here.
	 * @param array      $source The source of this site.
	 * @return array|null Null where it is not there or not read whole.
	 */
	private static function form( $kind, $ref, array $source ) {
		$read = AB_MCP_Sync_Db_Kinds::for_pair( $kind )->canonical(
			array(
				'kind'   => $kind,
				'ref'    => (string) $ref,
				'source' => $source,
			)
		);
		return is_array( $read ) && ! empty( $read['complete'] ) ? $read : null;
	}

	/**
	 * The hash of a menu without its positions.
	 *
	 * @param array $form form().
	 * @return string
	 */
	private static function rest( array $form ) {
		return AB_MCP_Sync_Canon::hash( array_diff_key( $form['form'], array( 'locations' => true ) ) );
	}

	/**
	 * Whether an area or menu is as its active pair has it; an area that is
	 * not here, whether it has no pair either.
	 *
	 * @param string     $kind  widget_area or menu.
	 * @param string|int $ref   Its ref here.
	 * @param array|null $form  form().
	 * @param bool       $there Whether it is here.
	 * @return bool
	 */
	private static function clean( $kind, $ref, $form, $there = true ) {
		$pair = AB_MCP_Sync_Pairs::find_live( self::source_id(), $kind, (string) $ref );
		if ( ! $there ) {
			return null === $pair && null === AB_MCP_Sync_Pairs::find_staging( self::source_id(), $kind, (string) $ref );
		}
		return null !== $form && is_array( $pair ) && 'active' === $pair['state'] && $pair['base_live'] === $form['hash'];
	}

	/** @return array|null The source of this site, as the report reads it. */
	private static function source() {
		$partner = AB_MCP_Sync_Anchor::partner();
		$source  = is_string( $partner ) ? AB_MCP_Sync_Inventory::source( array( home_url(), $partner ), AB_MCP_Sync_Inventory::BUDGET ) : null;
		return is_array( $source ) && array() !== $source ? $source : null;
	}

	/** @return string The source of the confirmed key. */
	private static function source_id() {
		$active = AB_MCP_Sync_Anchor::active();
		return is_array( $active ) ? (string) $active['source_id'] : '';
	}
}
