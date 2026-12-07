<?php
/**
 * The clauses of Z8 branch 9b (heikel/z8-vorlagen) that stay with the post
 * writer of this plugin and the plan since Zweig 7 of the move: a term
 * whose name is not its slug on the staging site waits where a subclass
 * names its taxonomy as read by its name (target_of()), the templates the
 * theme of this site offers, the order of the plan (template parts and
 * templates before the other objects, a navigation last) and meta
 * registered without an auth_callback. The other clauses of branch 9b (the
 * types and taxonomies of the other core types of the kind post, their
 * theme, the custom CSS of the global styles, the navigation a block
 * without a menu shows, the template parts named by theme and slug, the
 * caches of phase 7 and the sample of phase 8) are in Pro with the subclass
 * of the post writer and its tests (Zweig 7, part T3b); the two entries of
 * the pattern categories and of a key without an auth_callback followed the
 * test of a navigation and a reusable block before (branch 5).
 *
 * Written by tests/mutation/gen/vorlagen.py from the source; change the
 * entries there and run it again.
 *
 * Held by the unit suite (SyncRunTest). Not listed: the texts of refusals,
 * and what GRENZEN-INHALTE.md names as not listed.
 *
 * @package AlphaBridge_MCP
 */

$unit = static fn( string $class, string $test ): array => array( 'vendor/bin/phpunit', '--no-progress', '--filter', '/[^A-Za-z0-9_]' . $class . '::' . $test . '( |$)/' );

$pw = 'includes/sync/class-sync-post-writer.php';
$pu = 'includes/sync/class-sync-push.php';

return array(
	array(
		'id'      => 'vorlagen/named-staging',
		'clause'  => 'target_of(): a term of the theme or the area whose name is not its slug on staging waits (post:taxonomy_rule)',
		'file'    => $pw,
		'search'  => "\t\t\t\tif ( in_array( \$taxonomy, static::NAMED_TAXONOMIES, true ) && ( ! isset( \$term['name'] ) || self::bytes( \$term['name'] ) !== self::bytes( \$term['slug'] ) ) ) {",
		'replace' => "\t\t\t\tif ( false ) {",
		'run'     => $unit( 'SyncRunTest', 'testWhatTheEngineOfThePostDoesNotCarryToItsEndIsRefusedWithItsLock' ),
		'expect'  => '/testWhatTheEngineOfThePostDoesNotCarryToItsEndIsRefusedWithItsLock/',
	),
	array(
		'id'      => 'vorlagen/resolves-template',
		'clause'  => 'resolves_here(): a template the theme offers already',
		'file'    => $pw,
		'search'  => "\t\t\treturn self::template_offered( substr( \$name, 9 ), (string) \$type );",
		'replace' => "\t\t\treturn false;",
		'run'     => $unit( 'SyncRunTest', 'testAReferenceByNameIsADependencyOnlyWhereThisSiteCouldNotResolveItAndANavigationComesLast' ),
		'expect'  => '/testAReferenceByNameIsADependencyOnlyWhereThisSiteCouldNotResolveItAndANavigationComesLast/',
	),
	array(
		'id'      => 'vorlagen/template-offered',
		'clause'  => 'template_offered(): the templates the theme of this site offers for the type',
		'file'    => $pw,
		'search'  => "\t\treturn is_array( \$templates ) && isset( \$templates[ (string) \$template ] );",
		'replace' => "\t\treturn true;",
		'run'     => $unit( 'SyncRunTest', 'testTheTemplateOfAPageGoesThroughTheCoreWayAndTheThemeHasToOfferIt' ),
		'expect'  => '/testTheTemplateOfAPageGoesThroughTheCoreWayAndTheThemeHasToOfferIt/',
	),
	array(
		'id'      => 'vorlagen/order-last',
		'clause'  => 'order(): a navigation last where nothing orders it otherwise (the last rank, above 0, not taken)',
		'file'    => $pu,
		'search'  => "\t\t\t\t\treturn array( 1, is_int( \$rank ) ? \$rank : 0, (int) \$n );",
		'replace' => "\t\t\t\t\treturn array( 1, is_int( \$rank ) ? min( 0, \$rank ) : 0, (int) \$n );",
		'run'     => $unit( 'SyncRunTest', 'testAReferenceByNameIsADependencyOnlyWhereThisSiteCouldNotResolveItAndANavigationComesLast' ),
		'expect'  => '/testAReferenceByNameIsADependencyOnlyWhereThisSiteCouldNotResolveItAndANavigationComesLast/',
	),
	array(
		'id'      => 'vorlagen/named-first',
		'clause'  => 'order(): template parts, then templates, before the other objects where no edge orders them (a tie-break since Codex round 2; the edges order a named target; the first ranks, below 0, not taken)',
		'file'    => $pu,
		'search'  => "\t\t\t\t\treturn array( 1, is_int( \$rank ) ? \$rank : 0, (int) \$n );",
		'replace' => "\t\t\t\t\treturn array( 1, is_int( \$rank ) ? max( 0, \$rank ) : 0, (int) \$n );",
		'run'     => $unit( 'SyncRunTest', 'testAReferenceByNameIsADependencyOnlyWhereThisSiteCouldNotResolveItAndANavigationComesLast' ),
		'expect'  => '/testAReferenceByNameIsADependencyOnlyWhereThisSiteCouldNotResolveItAndANavigationComesLast/',
	),
	array(
		'id'      => 'vorlagen/auth-only-true',
		'clause'  => 'auth_follows_post(): any callback but __return_true answers at the object only',
		'file'    => $pw,
		'search'  => "\t\t\t\tif ( ! is_array( \$one ) || ! isset( \$one['function'] ) || '__return_true' !== \$one['function'] ) {",
		'replace' => "\t\t\t\tif ( ! is_array( \$one ) ) {",
		'run'     => $unit( 'SyncRunTest', 'testTheRuleOfThisVersionForMetaKeys' ),
		'expect'  => '/testTheRuleOfThisVersionForMetaKeys/',
	),
	array(
		'id'      => 'vorlagen/auth-unseen',
		'clause'  => 'auth_follows_post(): a hook this request does not show as WordPress keeps it fails closed',
		'file'    => $pw,
		'search'  => "\t\tif ( ! isset( \$hooks[ \$hook ] ) || ! is_object( \$hooks[ \$hook ] ) || ! isset( \$hooks[ \$hook ]->callbacks ) || ! is_array( \$hooks[ \$hook ]->callbacks ) ) {\n\t\t\treturn false;",
		'replace' => "\t\tif ( ! isset( \$hooks[ \$hook ] ) || ! is_object( \$hooks[ \$hook ] ) || ! isset( \$hooks[ \$hook ]->callbacks ) || ! is_array( \$hooks[ \$hook ]->callbacks ) ) {\n\t\t\treturn true;",
		'run'     => $unit( 'SyncRunTest', 'testTheRuleOfThisVersionForMetaKeys' ),
		'expect'  => '/testTheRuleOfThisVersionForMetaKeys/',
	),
);
