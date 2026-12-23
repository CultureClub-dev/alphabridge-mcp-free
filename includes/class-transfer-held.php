<?php
/**
 * What of a chain of «Take over all» or of a click of «Put this state live»
 * only leaves its piece behind, and what stops the whole: the one place that
 * decides it. Only a rule of the piece itself leaves it: a fixed list, never
 * a sentence. What did not read, a missing right, missing means, a package,
 * a run closed by hand or one that wrote stops as before.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Transfer_Held
 */
final class AB_MCP_Transfer_Held {

	/**
	 * The locks (AB_MCP_Sync_Post_Writer::locked()) that are a rule of the
	 * piece itself, found before the first write: nothing of it is written
	 * and nothing else hangs on it, so the others go on. A lock that is not
	 * here stops: among them *:unreadable_value, post:content_missing and
	 * attachment:missing_file (the same for «not there» and «not read»), and
	 * what holds for the whole site.
	 */
	const LOCKS = array(
		'*:meta_without_rule',
		'*:possible_reference',
		'*:credential_field',
		'*:unread_credential',
		'*:script',
		'*:html_outside_kses',
		'*:php_object',
		'*:reference_spelling',
		'*:unread_reference',
		'post:create_with_object_meta',
		'post:reference_unmapped',
		'post:field_unmapped',
		'post:taxonomy_rule',
		'post:sanitizer',
		'post:slug_collision',
		'post:password_protected',
		'post:page_template',
		'post:builder',
		'post:builder_unknown',
		'post:status_rule',
		'post:status_date',
		'post:menu_automatic',
		'post:author_unknown',
		'post:thumbnail',
		'post:meta_rule',
		'post:meta_spelling',
		'post:term_order',
		'attachment:replace_file',
		'attachment:shared_path',
		'attachment:file_type',
		'attachment:file_too_large',
		'attachment:unsafe_path',
		'attachment:uploads_by_code',
	);

	/**
	 * The refusals before a run begins that concern its piece alone: it is
	 * not as the page showed it or the report compared it, or it is no piece
	 * the click takes. Every other stops the chain.
	 */
	const PIECE = array(
		'ab_mcp_sync_push_shown',
		'ab_mcp_sync_push_changed',
		'ab_mcp_sync_push_gone',
		'ab_mcp_sync_push_pair',
		'ab_mcp_sync_push_compared',
		'ab_mcp_sync_push_undecidable',
		'ab_mcp_sync_push_kept',
		'ab_mcp_sync_push_piece',
		'ab_mcp_sync_push_kind',
		'ab_mcp_sync_push_writer',
		'ab_mcp_sync_push_nothing',
		'ab_mcp_sync_objects_changed',
	);

	/**
	 * Whether a refusal before the run of a piece begins concerns that piece
	 * alone.
	 *
	 * @param WP_Error $refused The refusal (its code and data as the plan gave them).
	 * @return bool
	 */
	public static function refused( WP_Error $refused ) {
		$code = (string) $refused->get_error_code();
		if ( 'ab_mcp_sync_locked' === $code ) {
			return in_array( ( (array) $refused->get_error_data() )['lock']['key'] ?? null, self::LOCKS, true );
		}
		return in_array( $code, self::PIECE, true );
	}

	/**
	 * Why the piece of a closed run only stays behind: the findings of its
	 * check before the first write (AB_MCP_Sync_Engine::finding(): lock,
	 * facts, kind, staging_ref); null where the run says anything else, so
	 * that the chain stops at it. Reads only.
	 *
	 * @param array $run The run (AB_MCP_Sync_Run::get()).
	 * @return array[]|null
	 */
	public static function of( array $run ) {
		if ( 'closed_aborted' !== ( $run['state'] ?? null ) ) {
			return null;
		}
		$steps = AB_MCP_Sync_Run::steps( (int) $run['run_id'] );
		return is_array( $steps ) ? self::findings( $run, $steps ) : null;
	}

	/**
	 * The findings of of(), only where all of it holds: the check went over
	 * every object of the plan (whole, which only its end sets) and failed;
	 * each finding is a lock of LOCKS; and no write step began, the steps
	 * being exactly those the plan has.
	 *
	 * @param array   $run   The run.
	 * @param array[] $steps Its steps (AB_MCP_Sync_Run::steps()).
	 * @return array[]|null
	 */
	public static function findings( array $run, array $steps ) {
		$found = null;
		$seqs  = array();
		foreach ( $steps as $step ) {
			if ( ! is_array( $step ) || isset( $step['unread'] ) ) {
				return null;
			}
			$op = $step['op'] ?? null;
			if ( 'write' === $op ) {
				if ( 'planned' !== ( $step['state'] ?? null ) ) {
					return null;
				}
				$seqs[] = (int) $step['seq'];
			} elseif ( 'check' === $op ) {
				$result = is_array( $step['result'] ?? null ) ? $step['result'] : array();
				$found  = 'failed' === ( $step['state'] ?? null ) && true === ( $result['whole'] ?? null ) && is_array( $result['findings'] ?? null ) ? $result['findings'] : null;
			}
		}
		$plan = array_map( 'intval', array_column( (array) ( $run['plan']['objects'] ?? array() ), 'seq' ) );
		sort( $plan );
		sort( $seqs );
		if ( null === $found || array() === $found || array() === $plan || $plan !== $seqs ) {
			return null;
		}
		foreach ( $found as $one ) {
			if ( ! is_array( $one ) || ! in_array( $one['lock'] ?? null, self::LOCKS, true ) ) {
				return null;
			}
		}
		return array_values( $found );
	}

	/**
	 * The sentence of a piece that stays behind, for its person.
	 *
	 * @return string
	 */
	public static function text() {
		return __( 'This page holds something a click does not take over. Ask your AI assistant what it is, or take it over by hand.', 'alphabridge-mcp' );
	}
}
