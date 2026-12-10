#!/usr/bin/env python3
"""Writes tests/mutation/lists/vorlagen.php: one entry per clause of Z8
branch 9b (heikel/z8-vorlagen) that stays with the post writer of this
plugin and the plan since Zweig 7 of the move: a term read by its name
whose name is not its slug on the staging site (for the taxonomies a
subclass names), the templates the theme of this site offers, the order of
the plan and the rule of meta registered without an auth_callback. The
other clauses of branch 9b, held by the integration class of the templates,
moved to Pro with the subclass of the post writer and that class (Zweig 7,
parts T3a, T3b and T4b); the two entries held by the test of a navigation
and a reusable block moved there before (branch 5).

A list of its own, not an extension of inhalte.py: the clauses are those
of branch 9b; the two entries of inhalte.py that named the lock of branch 9
(post:engine_type) are moved over to the code that replaced it there
(inhalte/post-type-branch-9b, inhalte/post-type-other-kind).

Every search is checked to occur exactly once in its file, and the test of
its expect to be a method of the class its run names, before the list is
written; each entry runs that test only.

    python3 tests/mutation/gen/vorlagen.py

Run it again after a change of these classes, then the list
(tests/mutation/run.php tests/mutation/lists/vorlagen.php). Development
only: /tests ships with no release.
"""
import os
import re
import sys

ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__)))))
PW = 'includes/sync/class-sync-post-writer.php'
PU = 'includes/sync/class-sync-push.php'
FILEVAR = {PW: '$pw', PU: '$pu'}

RUNS = {
    'unit': ('unit', 'SyncRunTest'),
}

entries = []


def e(id_, clause, file, search, replace, run, expect):
    if '' == replace:
        replace = '/* removed */' + ('\n' if search.endswith('\n') else '')
    entries.append(('vorlagen/' + id_, clause, file, search, replace, run, expect))


# The tests.
U_META = 'testTheRuleOfThisVersionForMetaKeys'
U_LOCKS = 'testWhatTheEngineOfThePostDoesNotCarryToItsEndIsRefusedWithItsLock'
U_ORDER = 'testAReferenceByNameIsADependencyOnlyWhereThisSiteCouldNotResolveItAndANavigationComesLast'
U_TEMPLATE = 'testTheTemplateOfAPageGoesThroughTheCoreWayAndTheThemeHasToOfferIt'

# ---------------------------------------------- the names of the terms
e('named-staging', 'target_of(): a term of the theme or the area whose name is not its slug on staging waits (post:taxonomy_rule)', PW,
  "\t\t\t\tif ( in_array( $taxonomy, static::NAMED_TAXONOMIES, true ) && ( ! isset( $term['name'] ) || self::bytes( $term['name'] ) !== self::bytes( $term['slug'] ) ) ) {",
  "\t\t\t\tif ( false ) {", 'unit', U_LOCKS)

# ------------------------------------------- the templates of the theme
e('resolves-template', 'resolves_here(): a template the theme offers already', PW,
  "\t\t\treturn self::template_offered( substr( $name, 9 ), (string) $type );",
  "\t\t\treturn false;", 'unit', U_ORDER)
e('template-offered', 'template_offered(): the templates the theme of this site offers for the type', PW,
  "\t\treturn is_array( $templates ) && isset( $templates[ (string) $template ] );",
  "\t\treturn true;", 'unit', U_TEMPLATE)

# -------------------------------------------------- the order of the plan
# Zweig 7, T5: the plan asks the rank of the writer (plan_rank(); in Pro
# NAMED_FIRST and LAST of before); the clauses are the ranks above and below
# 0 the order takes, held by the test with a writer of the ranks of today.
e('order-last', 'order(): a navigation last where nothing orders it otherwise (the last rank, above 0, not taken)', PU,
  "\t\t\t\t\treturn array( 1, is_int( $rank ) ? $rank : 0, (int) $n );",
  "\t\t\t\t\treturn array( 1, is_int( $rank ) ? min( 0, $rank ) : 0, (int) $n );", 'unit', U_ORDER)
e('named-first', 'order(): template parts, then templates, before the other objects where no edge orders them (a tie-break since Codex round 2; the edges order a named target; the first ranks, below 0, not taken)', PU,
  "\t\t\t\t\treturn array( 1, is_int( $rank ) ? $rank : 0, (int) $n );",
  "\t\t\t\t\treturn array( 1, is_int( $rank ) ? max( 0, $rank ) : 0, (int) $n );", 'unit', U_ORDER)

# --------------------------------------------- meta of a reusable block
e('auth-only-true', 'auth_follows_post(): any callback but __return_true answers at the object only', PW,
  "\t\t\t\tif ( ! is_array( $one ) || ! isset( $one['function'] ) || '__return_true' !== $one['function'] ) {",
  "\t\t\t\tif ( ! is_array( $one ) ) {", 'unit', U_META)
e('auth-unseen', 'auth_follows_post(): a hook this request does not show as WordPress keeps it fails closed', PW,
  "\t\tif ( ! isset( $hooks[ $hook ] ) || ! is_object( $hooks[ $hook ] ) || ! isset( $hooks[ $hook ]->callbacks ) || ! is_array( $hooks[ $hook ]->callbacks ) ) {\n\t\t\treturn false;",
  "\t\tif ( ! isset( $hooks[ $hook ] ) || ! is_object( $hooks[ $hook ] ) || ! isset( $hooks[ $hook ]->callbacks ) || ! is_array( $hooks[ $hook ]->callbacks ) ) {\n\t\t\treturn true;", 'unit', U_META)


def test_of(expect):
    return expect.split(' with data set "', 1)[0]


ids = set()
problems = []
for (id_, clause, file, search, replace, run, expect) in entries:
    if id_ in ids:
        problems.append('duplicate id ' + id_)
    ids.add(id_)
    text = open(os.path.join(ROOT, file)).read()
    n = text.count(search)
    if n != 1:
        problems.append('%s: search occurs %d times in %s:\n%s' % (id_, n, file, search))
    if search == replace:
        problems.append(id_ + ': the replacement is the search')
    if run not in RUNS:
        problems.append(id_ + ': no run ' + run)
        continue
    suite, cls = RUNS[run]
    path = os.path.join(ROOT, 'tests', 'integration' if 'it' == suite else '', cls + '.php')
    if not re.search(r'\bfunction\s+' + re.escape(test_of(expect)) + r'\s*\(', open(path).read()):
        problems.append('%s: %s is no test of %s' % (id_, test_of(expect), path))
if problems:
    sys.exit('\n'.join(problems))


def php(s):
    return '"' + s.replace('\\', '\\\\').replace('"', '\\"').replace('$', '\\$').replace('\t', '\\t').replace('\n', '\\n') + '"'


def php_single(s):
    return "'" + s.replace('\\', '\\\\').replace("'", "\\'") + "'"


def regex(name):
    q = lambda t: re.sub(r'([\\/.^$|?*+()\[\]{}#])', r'\\\1', t)
    return '/' + q(name) + '/'


out = []
out.append('''<?php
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

return array(''')
for (id_, clause, file, search, replace, run, expect) in entries:
    out.append('\tarray(')
    out.append("\t\t'id'      => %s," % php_single(id_))
    out.append("\t\t'clause'  => %s," % php_single(clause))
    out.append("\t\t'file'    => %s," % FILEVAR[file])
    out.append("\t\t'search'  => %s," % php(search))
    out.append("\t\t'replace' => %s," % php(replace))
    suite, cls = RUNS[run]
    out.append("\t\t'run'     => $%s( %s, %s )," % (suite, php_single(cls), php_single(test_of(expect))))
    out.append("\t\t'expect'  => %s," % php_single(regex(expect)))
    out.append('\t),')
out.append(');')
open(os.path.join(ROOT, 'tests/mutation/lists/vorlagen.php'), 'w').write('\n'.join(out) + '\n')
print(len(entries), 'entries')
