#!/usr/bin/env python3
"""Writes tests/mutation/lists/struktur.php: one entry per clause of Z8
branch 11 (heikel/z8-struktur), the structure of a site (decisions 23, 24,
25 and 27), that stays in this plugin with the test that holds it: the
engine (a new menu pending in the space of terms, what the row call writes
besides the row read before the last read), the plan (the positions between
the menus of a run) and the post writer (no revision deleted, the terms of a
post through the helper, the last read of a post on the way back). The
writers of the structure and the shared row are in Pro (branch 5 of the
move), and with them the entries on them and those held by the tests that
moved with them (SyncStructureWritersTest, SyncStructureTest).

Every search is checked to occur exactly once in its file, and the test of
its expect to be a method of the class its run names, before the list is
written; each entry runs that test only.

    python3 tests/mutation/gen/struktur.py

Run it again after a change of these classes, then the list
(tests/mutation/run.php tests/mutation/lists/struktur.php). Development
only: /tests ships with no release.
"""
import os
import re
import sys

ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__)))))
EN = 'includes/sync/class-sync-engine.php'
PU = 'includes/sync/class-sync-push.php'
PW = 'includes/sync/class-sync-post-writer.php'
FILEVAR = {EN: '$en', PU: '$pu', PW: '$pw'}

RUNS = {
    'run': ('unit', 'SyncRunTest'),
    'itc': ('it', 'SyncContentTest'),
    'itr': ('it', 'SyncRunTest'),
}

entries = []


def e(id_, clause, file, search, replace, run, expect):
    if '' == replace:
        replace = '/* removed */' + ('\n' if search.endswith('\n') else '')
    entries.append(('struktur/' + id_, clause, file, search, replace, run, expect))


# The tests.
U_PENDING = 'testTheEngineKnowsWhatItCreatesInBothSpacesAndNoStepWritesAKindWithoutAWriter'
IT_REVPAGE = 'testATakeOverOfAPageDeletesNoRevisionOfItWhereTheSiteKeepsANumberOfThem'
U_MOVE = 'testAMenuThatTakesThePositionOfAnotherMenuOfTheRunComesAfterItAndAnExchangeIsLocked'
U_ROWBACK = 'testTheKindReadsAgainAsItWritesAPartBackAndLeavesOneThatIsNotWhatTheStepRead'

# ---------------------------------------------------------------- engine
e('engine-pending-space', 'pending(): a new menu is pending in the space of terms', EN,
  "\t\t\t\tif ( in_array( (string) $one['kind'], $kinds, true ) ) {",
  "\t\t\t\tif ( false ) {", 'run', U_PENDING)

# ------------------------------------------- Codex round 1 of branch 11
# A3: no revision deleted.
e('rev-page-forward', 'write_row(): no revision of a post here deleted by its save (the lead after Codex round 1)', PW,
  "\t\t\t$id = self::keeping_revisions(\n\t\t\t\t(int) $live_id,", "\t\t\t$id = self::keeping_revisions(\n\t\t\t\t0,", 'itc', IT_REVPAGE)
e('rev-page-back', 'restore_row(): nor by the row put back', PW,
  "\t\t\t\treturn self::keeping_revisions(\n\t\t\t\t\t(int) $live_id,", "\t\t\t\treturn self::keeping_revisions(\n\t\t\t\t\t0,", 'itc', IT_REVPAGE)

# B2: positions between the menus of a run.
e('b2-after', 'order(): the menu that gives the position up first (B2)', PU,
  "\t\t\t\t\t$items[ $n ]['after'][] = $m;\n\t\t\t\t\t$exchange[ $n ][ $m ]   = true;",
  "\t\t\t\t\t$exchange[ $n ][ $m ]   = true;", 'run', U_MOVE)
e('b2-exchange', 'order(): menus that take each other\'s positions are locked (B2)', PU,
  "\t\t\t\t\t$items[ $n ]['after'][] = $m;\n\t\t\t\t\t$exchange[ $n ][ $m ]   = true;",
  "\t\t\t\t\t$items[ $n ]['after'][] = $m;", 'run', U_MOVE)
# A6 (Codex rounds 2 and 3): one helper for every write with a call of the
# core, forward and back: the rights, the last read, the comparison with the
# state the engine expects, the call.
# Item 4 of round 4: what the call needs read before the comparison.
e('a4-with-row-first', 'write_parts(): what the row call writes besides the row read before the read right before the call (item 4 of round 4)', EN,
  "\t\t\t\t$named   = $w::with_row( $prepared, $live_id, $backup );\n\t\t\t\t$pre_all = null === $live_id ? null : $w::current( $live_id );\n\t\t\t\tif ( is_wp_error( $pre_all ) ) {\n\t\t\t\t\t$stops = true;\n\t\t\t\t\treturn self::unread( $journal, $i, $pre_all, $live_id, $backup );\n\t\t\t\t}\n",
  "\t\t\t\t$pre_all = null === $live_id ? null : $w::current( $live_id );\n\t\t\t\tif ( is_wp_error( $pre_all ) ) {\n\t\t\t\t\t$stops = true;\n\t\t\t\t\treturn self::unread( $journal, $i, $pre_all, $live_id, $backup );\n\t\t\t\t}\n\t\t\t\t$named   = $w::with_row( $prepared, $live_id, $pre_all );\n", 'itr', 'testAnOptionFilterAsTheRowCallIsPreparedIsReadBeforeTheCallAndItsChangeIsAnotherHands')
e('a4-terms-helper', 'write_part(): the terms of a post through the helper, after the journal is saved (item 4 of round 4)', PW,
  "\t\t\treturn AB_MCP_Sync_Write::forward( self::class, $live_id, $pre, static fn() => true, static fn() => self::write_terms( $live_id, $taxonomy, $terms ) );",
  "\t\t\treturn self::write_terms( $live_id, $taxonomy, $terms );", 'itr', 'testAHookAsTheJournalIsSavedBeforeTheCallOfTheTermsIsSeenAndNothingIsWritten')
# The way back through the helper: the last read against what the step wrote.
e('a6-post-last-read', 'restore_row(): the last read of a post right before its row goes back (A6)', PW,
  "\t\t\tstatic fn( $again ) => is_array( $again ) && hash_equals( $written, self::row_hash( $again['row'] ) ),",
  "\t\t\tstatic fn( $again ) => true,", 'run', U_ROWBACK)

# A7 (Codex round 2): the filter of the type of the post as well.
e('a7-type-filter-page', 'keeping_revisions(): nor of a page where wp_page_revisions_to_keep keeps one (A7)', PW,
  "\t\t\t\t\tadd_filter( $hook, $keep, PHP_INT_MAX, 2 );\n", "", 'itc', IT_REVPAGE)

# ------------------------------------------------------------------ plan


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
 * The clauses of Z8 branch 11 (heikel/z8-struktur), the structure of a site
 * (decisions 23, 24, 25 and 27), that stay in this plugin with the test that
 * holds them: the engine (a new menu pending in the space of terms, what the
 * row call writes besides the row read before the last read), the plan (the
 * positions between the menus of a run) and the post writer (no revision
 * deleted, the terms of a post through the helper, the last read of a post on
 * the way back). The writers of the structure and the shared row are in Pro
 * (branch 5 of the move), and with them the entries on them and those held
 * by the tests that moved with them (SyncStructureWritersTest,
 * SyncStructureTest).
 *
 * Written by tests/mutation/gen/struktur.py from the source; change the
 * entries there and run it again.
 *
 * Held by the unit suite (SyncRunTest) and the integration suite
 * (SyncRunTest, SyncContentTest; the sites running, AB_IT_ROOT set). Not
 * listed: the texts of refusals, and what GRENZEN-STRUKTUR.md names as not
 * listed.
 *
 * @package AlphaBridge_MCP
 */

$unit = static fn( string $class, string $test ): array => array( 'vendor/bin/phpunit', '--no-progress', '--filter', '/[^A-Za-z0-9_]' . $class . '::' . $test . '( |$)/' );
$it   = static fn( string $class, string $test ): array => array( 'vendor/bin/phpunit', '--no-progress', '-c', 'tests/integration/phpunit.xml.dist', '--filter', '/[^A-Za-z0-9_]' . $class . '::' . $test . '( |$)/' );
''')
for f, v in FILEVAR.items():
    out.append('%s = %s;' % (v, php_single(f)))
out.append('')
out.append('return array(')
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
open(os.path.join(ROOT, 'tests/mutation/lists/struktur.php'), 'w').write('\n'.join(out) + '\n')
print(len(entries), 'entries')
