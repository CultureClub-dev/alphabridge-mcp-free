<?php
/**
 * The addresses of «Put this state live»: a new page of the copy with the
 * address of the one whose place it takes.
 *
 * The page that is the home page or the posts page here stays published until
 * a setting of the click names another one (AB_MCP_Put_Live::homes()). Where
 * the page that setting names has the same address on the copy, the three wait
 * for each other: the new page for the address, the setting for the new page,
 * the old page for the setting. So a step of its own gives the old page another
 * address first, right before the new page, in the same run
 * (AB_MCP_Sync_Push::plan(), $address). It changes nothing else of it, and what
 * the copy changed of it goes in the next round, as before; one the copy
 * deleted goes into the trash with the next click, as before.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Put_Live_Address
 */
final class AB_MCP_Put_Live_Address {

	/** The settings of the home page: AlphaBridge Pro takes all of them or none. */
	const FRONT = array( 'show_on_front', 'page_on_front', 'page_for_posts' );

	/** @var array<string,array[]> What found() read in this request, by what it asked and the last change of a post here. */
	private static $found = array();

	/**
	 * Which pieces of a click need that step before them: by the key of the
	 * piece the entry of the old page in the report and the address it gets. Only
	 * where all of this holds: a setting of the click names the piece, or a page
	 * published here, in the place of the old one, and every changed setting of
	 * the home page goes with it (settings_go()); the old page was changed on the
	 * copy alone and goes itself with the click, or the copy deleted it and only
	 * its place holds it here (AB_MCP_Sync_Out::placed()); the address holds the
	 * piece back (held_by()), which it does not under another page, and nothing
	 * else does, as its whole plan with the step before it passes the check
	 * before the first write. The address: the one the page has on the
	 * copy; where that is taken here, or the page is in the trash there, the next
	 * free one as WordPress counts on
	 * (AB_MCP_Sync_Post_Writer::free_address()). Reads only.
	 *
	 * @param array              $in   The entrance of the person, its report done.
	 * @param array              $list The list of an entrance, by key.
	 * @param array<string,true> $goes What goes with the click (going() of AB_MCP_Put_Live).
	 * @return array<string,array{entry:int,slug:string}>
	 */
	public static function steps( array $in, array $list, array $goes ): array {
		$put   = (array) ( $in['unpaired']['put'] ?? array() );
		$all   = (array) ( $put['goal'] ?? array() ) + array_column( (array) ( $put['set'] ?? array() ), null, 'key' );
		$out   = array();
		foreach ( self::given( $in, $list ) as $key => $at ) {
			$old = $put['goal'][ $key ] ?? $put['placed'][ $key ] ?? null;
			if ( null === $old || empty( $old['goes'] ) || ! self::settings_go( $in, $list, $goes ) ) {
				continue;
			}
			$row = AB_MCP_Sync_Rows::post( (int) $old['live'] );
			foreach ( is_array( $row ) ? array_diff_key( array_intersect_key( $all, $goes ), array( $key => true ), (array) ( $put['hidden'] ?? array() ) ) : array() as $new => $one ) {
				if ( 'post' !== $one['kind'] || $row['post_type'] !== $one['subtype'] || (string) $row['post_name'] !== $one['slug'] || null === self::held_by( $in, (string) $new ) ) {
					continue;
				}
				$step = array(
					'entry' => (int) $old['n'],
					'slug'  => AB_MCP_Sync_Post_Writer::free_address( (int) $old['live'], (string) $old['slug'] ),
				);
				if ( '' !== $step['slug'] && array() === self::found( $in, (string) $new, $step ) ) {
					$out[ $new ] = $step;
				}
			}
		}
		return $out;
	}

	/**
	 * Of what would go with a click the pages that cannot, as the home page or
	 * the posts page here has their address and keeps it, by key, each with why
	 * (AB_MCP_Transfer_Held::text()). None whose address the click frees: such a
	 * step goes (steps()), or the page that has it goes itself, at once where the
	 * copy keeps it published, else after settings that go without the piece, or
	 * into the trash. The check before the first
	 * write says it (found()); where it does not, for one as the contents are
	 * not fetched, the piece counts, and its run asks again. Any other page or
	 * image that has the address is found by that run alone. Reads only.
	 *
	 * @param array              $in   The entrance, its report done.
	 * @param array              $list The list of an entrance, by key, without what goes into the trash.
	 * @param array              $laid What goes into the trash, by key.
	 * @param array<string,true> $goes What would go with the click.
	 * @return array<string,array{lock:string,facts:array}>
	 */
	public static function waits( array $in, array $list, array $laid, array $goes ): array {
		$put   = (array) $in['unpaired']['put'];
		$all   = array_intersect_key( (array) $put['goal'] + array_column( (array) $put['set'], null, 'key' ), $goes );
		$there = array_map( static fn( array $one ): int => (int) ( $one['live'] ?? 0 ), $all );
		$laid  = array_map( 'intval', array_column( array_column( array_filter( $laid, static fn( array $one ): bool => 'post' === $one['kind'] ), 'live' ), 'ref' ) );
		$out   = array();
		$steps = null;
		foreach ( self::holders( $all, ! isset( $list['option|show_on_front'] ) ) as $key => $id ) {
			$old   = array_search( $id, $there, true );
			$frees = in_array( $id, $laid, true ) || ( false !== $old && ( ! isset( $put['hidden'][ $old ] ) || self::settings_go( $in, $list, array_diff_key( $goes, array( $key => true ) ) ) ) );
			$steps = $frees ? $steps : $steps ?? self::steps( $in, $list, $goes );
			$held  = $frees || isset( $steps[ $key ] ) ? null : self::held_by( $in, (string) $key );
			$out  += null === $held ? array() : array( $key => $held );
		}
		return $out;
	}

	/**
	 * Why a piece cannot go as its address is not free here, by the check before
	 * the first write without such a step (found()); null where that does not
	 * hold it back.
	 *
	 * @param array  $in  The entrance.
	 * @param string $key The piece.
	 * @return array{lock:string,facts:array}|null
	 */
	private static function held_by( array $in, $key ) {
		$found = self::found( $in, $key, null );
		foreach ( is_array( $found ) ? $found : array() as $one ) {
			if ( 'post:slug_collision' === ( $one['lock'] ?? null ) && $key === $one['kind'] . '|' . $one['staging_ref'] ) {
				return array(
					'lock'  => $one['lock'],
					'facts' => 1 === count( $found ) ? (array) ( $one['facts'] ?? array() ) : array(),
				);
			}
		}
		return null;
	}

	/**
	 * Which of these pieces want the address the home page or the posts page
	 * here has, by their key the number of that page. Reads only.
	 *
	 * @param array $all  Pieces by key: kind, subtype, live, slug.
	 * @param bool  $seen As AB_MCP_Sync_Out::places().
	 * @return array<string,int>
	 */
	public static function holders( array $all, $seen = false ): array {
		$out = array();
		foreach ( array_keys( (array) AB_MCP_Sync_Out::places( $seen ) ) as $id ) {
			$row = AB_MCP_Sync_Rows::post( $id );
			foreach ( is_array( $row ) ? $all : array() as $key => $one ) {
				if ( 'post' === $one['kind'] && $row['post_type'] === $one['subtype'] && (string) $row['post_name'] === $one['slug'] && $id !== $one['live'] ) {
					$out[ $key ] = $id;
				}
			}
		}
		return $out;
	}

	/**
	 * The settings of the home page in the list of a click that stay with a
	 * page one of them names: it changed on the copy, does not go with the
	 * click and is not published here, or waits for its address (waits()), as
	 * visitors would get it there as it was before. All of them then, as
	 * AlphaBridge Pro holds them together, each with why (held,
	 * AB_MCP_Transfer_Held::text(); name, the page the reason is of). Reads only.
	 *
	 * @param array              $in    The entrance, its report done.
	 * @param array              $list  The list of an entrance, by key.
	 * @param array<string,true> $goes  What goes with the click.
	 * @param array              $waits waits().
	 * @return array Of the list, by key.
	 */
	public static function front( array $in, array $list, array $goes, array $waits ): array {
		$names = (array) ( $in['unpaired']['put']['names'] ?? array() );
		$set   = array_intersect_key( $list, self::settings() );
		foreach ( array() === $set ? array() : array_intersect_key( AB_MCP_Put_Live::pages_named( $in ), $set ) as $page ) {
			$stays = isset( $names[ $page ] ) && ! isset( $goes[ $page ] ) && ! isset( $list[ $page ] );
			$here  = $stays && self::published( (int) $names[ $page ]['live'], $page );
			if ( $stays && ( ! $here || isset( $waits[ $page ] ) ) ) {
				$why = $here ? $waits[ $page ] + array( 'name' => (string) $names[ $page ]['name'] ) : array(
					'lock'  => AB_MCP_Transfer_Held::UNPUBLISHED,
					'facts' => array(),
				);
				return array_map( static fn( array $one ): array => array( 'held' => $why ) + $one, $set );
			}
		}
		return array();
	}

	/**
	 * The settings of the home page by the key a list has them under.
	 *
	 * @return array<string,true>
	 */
	private static function settings(): array {
		return array_fill_keys( array_map( static fn( string $name ): string => 'option|' . $name, self::FRONT ), true );
	}

	/**
	 * The pages the copy unpublished or deleted that are the home page or the
	 * posts page here, whose place a setting of the click names another page
	 * for, by key.
	 *
	 * @param array $in   The entrance.
	 * @param array $list The list of an entrance, by key.
	 * @return array<string,string> front or posts_page.
	 */
	private static function given( array $in, array $list ): array {
		$places = array();
		$homes  = AB_MCP_Put_Live::homes( $in, array(), isset( $list['option|show_on_front'] ) );
		foreach ( $homes + (array) ( $in['unpaired']['put']['placed'] ?? array() ) as $key => $one ) {
			$at = $one['facts']['home'] ?? $one['home'];
			if ( isset( $list[ 'option|' . AB_MCP_Sync_Out::PLACES[ $at ] ] ) ) {
				$places[ $key ] = $at;
			}
		}
		return $places;
	}

	/**
	 * Whether the settings of the home page the copy changed go with the click:
	 * each is in its list, and each page they name is published here then. Else
	 * none of them goes (AlphaBridge Pro holds them together).
	 *
	 * @param array              $in   The entrance.
	 * @param array              $list The list of an entrance, by key.
	 * @param array<string,true> $goes What goes with the click.
	 * @return bool
	 */
	private static function settings_go( array $in, array $list, array $goes ): bool {
		$put = (array) $in['unpaired']['put'];
		$set = self::settings();
		if ( array() !== array_diff_key( array_intersect_key( $set, (array) $put['names'] ), $list ) ) {
			return false;
		}
		$all = (array) $put['goal'] + array_column( (array) $put['set'], null, 'key' );
		foreach ( array_intersect_key( AB_MCP_Put_Live::pages_named( $in ), array_intersect_key( $set, $list ) ) as $page ) {
			if ( isset( $put['hidden'][ $page ] ) || ( ! isset( $goes[ $page ] ) && ! self::published( $all[ $page ]['live'] ?? null, $page ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether a page of the copy is published on this site now.
	 *
	 * @param int|null $live Its number here; null to ask its pair.
	 * @param string   $key  Its key.
	 * @return bool
	 */
	private static function published( $live, $key ): bool {
		if ( null === $live ) {
			$pair = AB_MCP_Sync_Pairs::find_staging( (string) ( AB_MCP_Sync_Anchor::active()['source_id'] ?? '' ), 'post', substr( (string) $key, 5 ) );
			$live = is_array( $pair ) && 'active' === $pair['state'] ? (int) $pair['live_ref'] : 0;
		}
		$row = $live > 0 ? AB_MCP_Sync_Rows::post( (int) $live ) : null;
		return is_array( $row ) && 'publish' === $row['post_status'];
	}

	/**
	 * What the check before the first write finds for a piece, as its run
	 * would, with such a step before it or without.
	 *
	 * @param array      $in   The entrance.
	 * @param string     $key  The piece.
	 * @param array|null $step entry, slug; null for none.
	 * @return array[]|WP_Error|null Null where the piece is not known.
	 */
	private static function found( array $in, $key, $step ) {
		$put = (array) $in['unpaired']['put'];
		$set = array_column( (array) $put['set'], null, 'key' );
		$n   = (int) ( $put['goal'][ $key ]['n'] ?? $set[ $key ]['n'] ?? 0 );
		$a   = array(
			'report_id' => (string) $in['report']['report_id'],
			'entry'     => $n,
			AB_MCP_Sync_Post_Writer::ADDRESS => $step,
		) + ( isset( $set[ $key ] ) ? array( 'choice' => 'staging' ) : array() );
		if ( $n < 1 ) {
			return null;
		}
		// The page asks the same several times: the question, the card and the list.
		$at    = hash( 'sha256', (string) wp_json_encode( array( $a, get_current_user_id(), wp_cache_get_last_changed( 'posts' ) ) ) );
		$found = self::$found[ $at ] ?? AB_MCP_Staging_Gate::as_person( static fn() => AB_MCP_Sync_Push::would_find( $a ) );
		if ( is_array( $found ) ) {
			self::$found[ $at ] = $found;
		}
		return $found;
	}

	/**
	 * The entry of a click with what such a step of a closed run of it wrote: it
	 * is its own change, so the version of the old page here the question bound
	 * is the one the step left, as its journal has it. Else the click would take
	 * it for a change a person made here.
	 *
	 * @param array $e      The entry.
	 * @param int   $run_id The run.
	 * @return array
	 */
	public static function moved( array $e, $run_id ): array {
		$steps = AB_MCP_Sync_Run::steps( (int) $run_id );
		foreach ( is_array( $steps ) ? $steps : array() as $step ) {
			$of  = (array) ( $step['parts']['object'] ?? array() );
			$key = 'post|' . (string) ( $of['staging_ref'] ?? '' );
			if ( 'write' === $step['op'] && 'done' === $step['state'] && isset( $of[ AB_MCP_Sync_Post_Writer::ADDRESS ], $e['goal'][ $key ] ) ) {
				$e['goal'][ $key ]['live'] = (string) $of['target'];
			}
		}
		return $e;
	}
}
