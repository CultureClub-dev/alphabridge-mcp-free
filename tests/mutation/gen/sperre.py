#!/usr/bin/env python3
"""Writes tests/mutation/lists/sperre.php: one entry per clause of the
acquisition of the lock for changes in its own commands (part 2a of the lock:
AB_MCP_Change_Lock::claim() and the shutdown of create(), B2), of its
refresh (part 2b-1: keep()) and of its release and proof (part 2b-2:
release(), owns(), proof()), and of its switch to the main site of a network
and back (E2: on_main_site()), and of K1a (B1 A1: the id on 32-bit PHP, held by
a test of the unit suite; A7: the time of an int; A15: no row read again), and of K1b (release(),
drop(), release_all(), keep() and claim() after a command not confirmed: B1 A2, A9, A10, P2 A3 =
G-5-41), and of K1c (a call of this request within drop(), the own error of a command of the
lock, the last time PHP holds: A11, A5, A3, A4), and of N1 (keep() after 0 rows by its option_id,
owns() without an own pair, drop() where its reading cannot be read, claim() at a value that reads
as false, create() refused and without core's upgrader, the next heartbeat of a holder that only
touches). Every search is
checked to occur exactly once in its file, and the test of its expect to be a
method of the class its run names, before the list is written; each entry
runs that test only.

    python3 tests/mutation/gen/sperre.py

Run it again after a change of this class, then the list
(tests/mutation/run.php). Development only: /tests ships with no release.
"""
import os, re, sys
ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__)))))
CL = 'includes/lifecycle/class-change-lock.php'
VAR = {CL: '$cl'}
CLASSES = {'lock': ('it', 'ChangeLockTest'), 'sync': ('it', 'SyncRunTest'), 'stamp': ('ut', 'ChangeLockStampTest'), 'journal': ('ut', 'SiteAddressJournalTest')}
entries = []


def e(id_, clause, file, search, replace, run, expect, match=None):
    # The runner takes no empty replacement: a removed clause leaves a comment.
    # expect names the test the entry runs; match, where given, is what its red
    # run must show instead of that name: the assertion meant (A1).
    if '' == replace:
        replace = '/* removed */' + ('\n' if search.endswith('\n') else '')
    entries.append(('sperre/' + id_, clause, file, search, replace, run, expect, match))


# ------------------------------------------- claim(): the row of this request (Z1, Z2, 2.3)
T1 = 'testARequestThatEndsOnceItsRowIsItsOwnGivesItBackAtShutdown'
T2 = 'testAnAcquisitionThatPausedLongerThanTheTimeoutTakesNoLock'
T3 = 'testOfTwoRequestsOnOneFreshRowOnlyOneOwnsIt'
T24 = 'testAnAcquisitionWhoseRowCannotBeReadTakesNoLock'
A2 = 'testTheCacheOfARefusedAcquisitionReadsTheRowAsItStands'
e('claim-eigen', 'claim(): its row is found again under its name and its own value, so that a row another request wrote in between (another option_id and value) is never taken for its own (way 9)', CL,
  '\t\t$found = self::sent( $wpdb->prepare( "SELECT option_id FROM `{$wpdb->options}` WHERE option_name = %s AND CAST(option_value AS BINARY) = CAST(%s AS BINARY) LIMIT 1", self::OPTION, $value ), $error );',
  '\t\t$found = self::sent( $wpdb->prepare( "SELECT option_id FROM `{$wpdb->options}` WHERE option_name = %s LIMIT 1", self::OPTION ), $error );', 'lock', T2)
e('claim-frisch', 'claim(): a row that holds by core\'s rule (a value that reads as false, or one younger than TIMEOUT) is another request\'s: busy, the row as it was (way 10)', CL,
  "\t\t\tif ( ! $row['value'] || $row['value'] > time() - self::TIMEOUT ) {", "\t\t\tif ( false ) {", 'lock', T3)
e('claim-lesefehler', 'claim(): a row that cannot be read takes nothing: failed(), no row written, one that stands untouched (2.3)', CL,
  "\t\tif ( null === $row ) {\n\t\t\treturn self::failed( $error );\n\t\t}\n\t\tif ( false !== $row ) {",
  "\t\tif ( false !== $row && null !== $row ) {", 'lock', T24)
e('claim-aufraeumen', 'claim(): the row it had written goes again under its own value only, so that the row a taker wrote before the removal stands (2.3)', CL,
  '\t\t\t$left = $wpdb->query( $wpdb->prepare( "DELETE FROM `{$wpdb->options}` WHERE option_name = %s AND CAST(option_value AS BINARY) = CAST(%s AS BINARY)", self::OPTION, $value ) );',
  '\t\t\t$left = $wpdb->query( $wpdb->prepare( "DELETE FROM `{$wpdb->options}` WHERE option_name = %s", self::OPTION ) );', 'lock', T24)
e('claim-tiefe', 'claim(): its row found again, the lock is held (depth, touched) before any further call of the cache, so that a request the cache ends there gives its row back at its shutdown (A1)', CL,
  '\t\tself::$depth   = 1;\n\t\tself::$touched = time();\n\t\tself::cached( $value );\n',
  '\t\tself::cached( $value );\n\t\tself::$depth   = 1;\n\t\tself::$touched = time();\n', 'lock', T1)
e('claim-unbekannt', 'cached(): a row not known (after the takeover, or finding it again and its removal refused) is entered neither as standing nor as missing, so that get_option() reads the table and core takes a row left behind over after its time (A2)', CL,
  '\t\tif ( null === $value ) {', '\t\tif ( null === $value || false === $value ) {', 'lock', A2)

# ------------------------------------------- claim() after a repeated command (the repair, part 1: bindings 1 to 3)
R1 = 'testAnInsertSentTwiceTakesTheLockOnItsOwnRow'
R2 = 'testADeleteOfTheTakeoverSentTwiceTakesTheLock'
R4 = 'testAFindingAgainThatCannotAskTakesNoLockAndIsNoRefusalAsBusy'
e('claim-insert-zahl', 'claim(): after the INSERT IGNORE only false ends the try; 0 rows (sent again after it ran, error 2006) go on to finding the row again, which alone decides, so that its own row is never refused as busy (binding 2, case 1)', CL,
  "\t\tif ( false === $made ) {\n\t\t\treturn self::failed( $error );\n\t\t}\n",
  "\t\tif ( 1 !== $made ) {\n\t\t\treturn false === $made ? self::failed( $error ) : self::held_elsewhere();\n\t\t}\n", 'lock', R1)
e('claim-uebernahme-zahl', 'claim(): after the DELETE of the takeover only false ends the try; 0 rows go on to the INSERT IGNORE, so that an expired row its DELETE sent again had removed is no refusal as busy (binding 1, case 2)', CL,
  "\t\t\tif ( false === $gone ) {\n\t\t\t\treturn self::failed( $error );\n\t\t\t}\n",
  "\t\t\tif ( 1 !== $gone ) {\n\t\t\t\treturn false === $gone ? self::failed( $error ) : self::held_elsewhere();\n\t\t\t}\n", 'lock', R2)
e('claim-wiederfinden-false', 'claim(): finding its row again that answers false takes nothing (failed()), with an error text or without, never busy (binding 3, N1, case 4a)', CL,
  "\t\tif ( false === $found ) {\n", "\t\tif ( '' !== $error ) {\n", 'lock', R4)
e('claim-nach-null-zeilen', 'claim(): its row is named as staying only after an INSERT that changed a row, so that after 0 rows the answer says nothing it does not know (binding 3, case 4a after 0 rows)', CL,
  'false === $left && 1 === $made ? $value : null', 'false === $left ? $value : null', 'lock', R4)

# ------------------------------------------- row() and keep() after a repeated command (the repair, part 2: binding 4, binding 5 at the new value)
R3 = 'testAnUpdateSentTwiceKeepsTheLockFreshOnItsOwnRow'
R3T = 'testAHolderThatOnlyTouchesGoesOnRefreshingAfterAnUpdateSentTwice'
R4B = 'testAReadingThatCannotAskIsNotReadableAndNeverNoRow'
KEEP0 = "\t\t\t\t\tif ( array( 'option_id' => $own['option_id'], 'value' => $value ) === $row ) {"
READ0 = '$row = 0 === $kept ? self::row() : null;'
e('row-false', 'row(): a reading that answers false is not readable (null), with an error text or without, never no row, so that claim() takes nothing and release() answers no (binding 4, N1, case 4b)', CL,
  "\t\tif ( false === $read ) {", "\t\tif ( '' !== (string) $wpdb->last_error ) {", 'lock', R4B)
e('keep-nach-null-zeilen', 'keep(): after 0 rows of its UPDATE (sent again after it ran, error 2006) the row as it stands decides: its new value under its own option_id is its row written anew, own() and the cache follow (binding 5, case 3)', CL,
  KEEP0, "\t\t\t\t\tif ( false ) {", 'lock', R3)
e('keep-nach-null-touch', 'keep() through touch(): after 0 rows of the UPDATE of its first touch() the row as it stands decides at once: its new value under its own option_id is its row written anew, own() and the cache follow (binding 5, case 3t)', CL,
  KEEP0, "\t\t\t\t\tif ( false ) {", 'lock', R3T, r'3t: the cache follows, read from the cache alone\.')
e('keep-nur-null', 'keep(): the row is read only after 0 rows, not after an UPDATE the database refused, which stays no with its own state as it was (binding 5, case 3)', CL,
  READ0, '$row = self::row();', 'lock', R3)

# ------------------------------------------- keep() at an earlier value of its own (the repair, part 3: binding 5)
R3B = 'testARefreshWhoseAnswerAndReadingWereLostIsWrittenAtTheNextTry'
R3C = 'testARefreshTriesOnceMoreAtMost'
R3D = 'testATryOnceMoreSentTwiceIsDecidedByTheReading'
R3TD = 'testAHolderThatOnlyTouchesGoesOnRefreshingAfterTheAnswerAndTheReadingWereLost'
TRIES = '$try <= 2 && '
MINE = "array( 'option_id' => $own['option_id'], 'value' => self::seconds( $row['value'] ) . '.' . self::$id ) === $row"
e('keep-frueher', 'keep(): after 0 rows an earlier value of its own under its option_id (its answer lost, and the reading after it) is taken over, and the new value is written under that pair once more, so that the holder goes on refreshing (binding 5, case 3b)', CL,
  TRIES, '$try <= 1 && ', 'lock', R3B)
e('keep-frueher-touch', 'keep() through touch(): the same after the double fault, so that a holder that only touches goes on refreshing (binding 5, case 3t with the double fault; core promise 1)', CL,
  TRIES, '$try <= 1 && ', 'lock', R3TD)
e('keep-einmal', 'keep(): once more at most, no third UPDATE where the reading after the try once more finds an earlier value of its own again (binding 5, case 3c)', CL,
  TRIES, '$try <= 3 && ', 'lock', R3C)
e('keep-erneut-lesung', 'keep(): after 0 rows of the try once more the reading decides too, so that a try once more sent again after it ran is its row written anew (binding 5, case 3d)', CL,
  READ0, '$row = 0 === $kept && 1 === $try ? self::row() : null;', 'lock', R3D)
e('keep-frueher-eigen', 'keep(): only a value with the form and the id of stamp() under its own option_id is an earlier value of its own, so that a row that is not its own is never taken over (X12, T5)', CL,
  MINE, 'true', 'lock', 'testARefreshLeavesARowThatIsNotOwn')
e('keep-frueher-paar', 'keep(): the pair read with an earlier value of its own is its own at once, before its try once more, so that where the database refuses that try own() keeps the pair read (binding 5, case 3b refused; A8)', CL,
  'self::$own = $row;', '', 'lock', R3B)

# ------------------------------------------- the refusal of claim() and the cache of the option (Option 2 with F9, C2)
P = 'testARefusalLeavesTheCacheOfTheLockNotKnownAndNamesTheTimeOfItsRow'
C2 = 'testTheCacheWritesTheListOfMissingOptionsOnlyWhereItsEntryOfTheLockChanges'
e('absage-unbekannt', 'held_elsewhere(): a refusal for the row of another request leaves the cache of the option as not known before it reads the time of the row, so that no reader takes from the cache what it held of the lock before (the lock read as missing, or its expired value), at whichever exit of claim() (Option 2, P1 to P6)', CL,
  '\t\t\t\tself::cached( false );\n\t\t\t\treturn self::row( $error );\n', '\t\t\t\treturn self::row( $error );\n', 'lock', P)
e('cache-geaendert', 'cached(): the list of missing options (notoptions) is written back only where its entry of the lock changes, so that what another request entered there meanwhile for another option is not overwritten (C2)', CL,
  '\t\tif ( isset( $not[ self::OPTION ] ) !== $was ) {', '\t\tif ( true ) {', 'lock', C2)

# ------------------------------------------- create(): the shutdown before the row is this request's (B2)
REG = ("\t\tif ( ! self::$shutdown_registered ) {\n"
       "\t\t\tregister_shutdown_function( array( __CLASS__, 'release_all' ) );\n"
       "\t\t\tself::$shutdown_registered = true;\n"
       "\t\t}\n")
TAKE = ("\t\tif ( self::upgrader() ) {\n"
        "\t\t\t$claimed = self::on_main_site( array( __CLASS__, 'claim' ) );\n"
        "\t\t\tif ( true !== $claimed ) {\n"
        "\t\t\t\treturn $claimed;\n"
        "\t\t\t}\n"
        "\t\t\tself::forget_active();\n")
e('b2-shutdown', 'create(): the shutdown function is registered before the row can be this request\'s, so that a request that ends right after (in forget_active()) gives its row back at its shutdown (B2)', CL,
  REG + TAKE, TAKE + REG, 'lock', T1)

# ------------------------------------------- keep(): its own row only (Z3, Z1)
T5 = 'testARefreshLeavesARowThatIsNotOwn'
e('keep-eigen', 'keep(): the UPDATE writes the row anew only under the own pair (name, option_id and value), so that a row another request wrote, or one that is no longer this request\'s, is never refreshed for it (Z3, T5)', CL,
  '\t\t\t\t\t$kept      = $wpdb->query( $wpdb->prepare( "UPDATE `{$wpdb->options}` SET option_value = %s WHERE option_name = %s AND option_id = %d AND CAST(option_value AS BINARY) = CAST(%s AS BINARY)", $value, self::OPTION, $own[\'option_id\'], $own[\'value\'] ) );',
  '\t\t\t\t\t$kept      = $wpdb->query( $wpdb->prepare( "UPDATE `{$wpdb->options}` SET option_value = %s WHERE option_name = %s", $value, self::OPTION ) );', 'lock', T5)
e('keep-binaer', 'keep(): the UPDATE compares the value of its own pair byte for byte, so that its own value with a blank after it, equal under the collation of MariaDB, is not its own row (part 2b-1, T5)', CL,
  ' AND option_id = %d AND CAST(option_value AS BINARY) = CAST(%s AS BINARY)", $value, self::OPTION,',
  ' AND option_id = %d AND option_value = %s", $value, self::OPTION,', 'lock', T5)

# ------------------------------------------- release(), owns(), proof(): its own row only (Z4, Z1)
T6 = 'testAReleaseLeavesARowThatIsNotOwn'
T9 = 'testARowIsOwnOnlyByItsIdAndItsValue'
e('release-eigen', 'release() through drop(): the DELETE gives back only the row of the own pair (name, option_id and value), so that a row another request wrote, or one that is no longer this request\'s, stays (Z4, T6)', CL,
  '\t\t\t$freed = self::sent( $wpdb->prepare( "DELETE FROM `{$wpdb->options}` WHERE option_name = %s AND option_id = %d AND CAST(option_value AS BINARY) = CAST(%s AS BINARY)", self::OPTION, $rest[\'option_id\'], $rest[\'value\'] ), $error );',
  '\t\t\t$freed = self::sent( $wpdb->prepare( "DELETE FROM `{$wpdb->options}` WHERE option_name = %s", self::OPTION ), $error );', 'lock', T6)
e('owns', 'owns(): a row is its own only with the option_id of the own pair as well as its value, so that its own value written anew under another option_id is not (Z1, T9)', CL,
  '\t\treturn null !== $own && $own === $row;',
  '\t\treturn null !== $own && $own[\'value\'] === ( $row[\'value\'] ?? null );', 'lock', T9)
e('proof', 'proof(): the condition holds only at the row of the own pair (option_id and value), not at any row of the name (Z1, T9)', CL,
  'WHERE option_name = %s AND option_id = %d AND CAST(option_value AS BINARY) = CAST(%s AS BINARY) LOCK IN SHARE MODE )", self::OPTION, $own[\'option_id\'], $own[\'value\'] );',
  'WHERE option_name = %s LOCK IN SHARE MODE )", self::OPTION );', 'lock', T9,
  r'new option_id: proof\(\) holds in a SELECT only at its own row\.')
TS4 = 'testTheUpdateOfAStepWithTheConditionOfTheLockWaitsForATakeoverNotDoneAndATakeoverWaitsBehindIt'
e('proof-lesesperre', 'proof(): the condition reads the row of the lock with a shared lock (LOCK IN SHARE MODE), so that under READ COMMITTED too the update of a step waits for a takeover not done and a takeover waits behind it (S4)', CL,
  'CAST(%s AS BINARY) LOCK IN SHARE MODE )"', 'CAST(%s AS BINARY) )"', 'sync', TS4,
  r'Read committed, way \d: the waiting command ends with the error of the wait limit\.')

# ------------------------------------------- the takeover and every write by the name (part 2b-3: T4, T26)
T4 = 'testTheNestedSequenceOfATakerThroughCoreLeavesAtMostOneOwner'
T26 = 'testEveryWriteOfTheRowByItsNameMakesItNotOwn'
e('uebernahme-eigen', 'claim(): the DELETE of the takeover removes only the row claim() read as expired, under its option_id and value, so that a row a taker through core wrote in between, or one its holder wrote anew, stays (ways 10, 11; T4 cases 1 and 3)', CL,
  '\t\t\t$gone = self::sent( $wpdb->prepare( "DELETE FROM `{$wpdb->options}` WHERE option_name = %s AND option_id = %d AND CAST(option_value AS BINARY) = CAST(%s AS BINARY)", self::OPTION, $row[\'option_id\'], $row[\'value\'] ), $error );',
  '\t\t\t$gone = self::sent( $wpdb->prepare( "DELETE FROM `{$wpdb->options}` WHERE option_name = %s", self::OPTION ), $error );', 'lock', T4)
e('wert-kennung', 'stamp(): the value carries the id of the call after its seconds, so that a write by the name in the same second (update_option()) is never its own value (X11; T26 row 3)', CL,
  "\t\treturn time() . '.' . self::$id;",
  "\t\treturn (string) time();", 'lock', T26)

# ------------------------------------------- on_main_site(): called from a subsite of a network (E2, part 2)
NET = 'testFromASubsiteTheLockKeepsItsRowOnTheMainSiteAndSwitchesBack'
e('netz-wechsel', 'on_main_site(): called from a subsite of a network, it switches to the main site, so that the row of the lock stands in the options table of the main site and proof() names that table (E2, checks (1) and (2))', CL,
  '\t\t\tswitch_to_blog( get_main_site_id() );\n', '', 'lock', NET)
e('netz-rueckwechsel', 'on_main_site(): after the call it switches back, so that the subsite runs again and no switch stays open (E2, check (3))', CL,
  '\t\t\t\trestore_current_blog();\n', '', 'lock', NET)

# ------------------------------------------- K1a: the id on 32-bit PHP, the time of an int, no row read again (B1 A1, A7, A15)
e('kennung-32bit', 'stamp(): the id of 18 digits is drawn as two numbers whose bounds 32-bit PHP holds, so that the first acquisition never ends with a TypeError before its INSERT (B1 A1)', CL,
  "\t\t\tself::$id = random_int( 100000000, 999999999 ) . sprintf( '%09d', random_int( 0, 999999999 ) );",
  "\t\t\tself::$id = (string) random_int( 100000000000000000, 999999999999999999 );", 'stamp', 'testEveryCallOfRandomIntHasBoundsThat32BitPhpHolds',
  r'random_int\(\) at line \d+: the bound 100000000000000000 exceeds 2147483647\.')
e('zeit-int', 'taken_over_at(): an int S, as a persistent object cache gives back core\'s add_option( ..., time() ), is taken over at S + TIMEOUT rounded up, so that a message names the time of the row, not that of the clock (B1 A7)', CL,
  'is_int( $seconds ) ? (string) $seconds : $seconds', '$seconds', 'lock', 'testARunNamesTheTimeOfAnIntTheCacheGivesForTheRowOfAnotherRequest',
  r'A7: the time of the int the cache gives, not that of the clock\.')
e('absage-keine-zeile', 'held_elsewhere(): where its reading finds no row, no row of another request holds the lock: not started, never busy (B1 A15, way :409)', CL,
  "\t\tif ( false === $row ) {\n\t\t\treturn new WP_Error( 'ab_mcp_change_failed', __( ", "\t\tif ( false ) {\n\t\t\treturn new WP_Error( 'ab_mcp_change_failed', __( ",
  'lock', 'testARowGoneBeforeItIsFoundAgainIsNoRefusalAsBusy', r'A15: no row read again, not started, never busy\.')
e('absage-lesefehler', 'held_elsewhere(): where its reading cannot be read, the refusal of the database (failed()), never busy (B1 A15, P6a)', CL,
  "\t\tif ( null === $row ) {\n\t\t\treturn self::failed( $error );\n\t\t}\n\t\tif ( false === $row ) {",
  "\t\tif ( false ) {\n\t\t\treturn self::failed( $error );\n\t\t}\n\t\tif ( false === $row ) {", 'lock', P,
  r'with data set "P6a"[^\r\n]*(?:\r?\n(?!\d+\) )[^\r\n]*)*?\r?\n[ \t]*' r"\+'ab_mcp_change_busy'")

# ------------------------------------------- K1b: release() and keep() after a command not confirmed (B1 A2, A9, A10, P2 A3 = G-5-41)
K1 = 'testAReleaseWhoseDeleteRanButWasNotConfirmedHoldsNoMore'
K2 = 'testARowOfARefreshNotConfirmedIsGivenBackByTheRelease'
K3 = 'testARequestThatEndsAfterItsRefreshWroteGivesItsRowBackAtShutdown'
K4 = 'testAKeepDuringWhichAReleaseOfThisRequestEndsItsHoldAnswersNo'
K5 = 'testARestOfAReleaseNotConfirmedIsGivenBackFirst'
MINE_DROP = '! self::mine( $rest, $row )'
CLAIM_REST = ("\t\tif ( null !== self::$rest ) {\n"
              "\t\t\tself::drop( self::$rest, $error );\n"
              "\t\t\tif ( null !== self::$rest ) {\n"
              "\t\t\t\treturn self::failed( $error );\n"
              "\t\t\t}\n"
              "\t\t}\n")
e('k1b-tiefe', 'release(): the outermost holder ends its hold (depth 0) before the DELETE, so that a DELETE that ran but whose answer came as false leaves no hold without a row (B1 A2, R1)', CL,
  '\t\tself::$depth = 0;\n', '', 'lock', K1, r'A4: not held before its DELETE runs\.')
e('k1b-kennung', 'drop(): after a DELETE not confirmed a row of this request read under its option_id (mine()) is deleted under its pair once more, so that the row of a refresh whose answer was lost is given back (P2 A3 = G-5-41, R2)', CL,
  MINE_DROP, '! false', 'lock', K2, r'double fault: release\(\) answers yes')
e('k1b-shutdown', 'drop() at the shutdown: the same, so that the row a refresh wrote before the request ended is given back by release_all() (B1 A10, R3)', CL,
  MINE_DROP, '! false', 'lock', K3, r'Given back at its shutdown')
e('k1b-bestaetigung', 'keep(): yes only where its pair is still its own after the command, so that a release of this request during it gives no yes without a hold (B1 A9, R4 rest)', CL,
  '1 !== $kept || self::$own !== $own', '1 !== $kept', 'lock', K4, r'rest: keep\(\) answers no')
e('k1b-schleife', 'keep(): an earlier pair of its own is taken over only while the pair of the command is still its own, so that after a release of this request during it no row is written anew without a hold (B1 A9, the sibling way, R4)', CL,
  'self::$own === $own && ', '', 'lock', K4, r'sibling way: keep\(\) answers no\.')
e('k1b-zwei', 'drop(): at most two DELETE, never a third, so that where the database refuses them the rest stays (R5 two refused)', CL,
  'self::$rest === $rest && $try <= 2; ++$try', 'self::$rest === $rest && $try <= 3; ++$try', 'lock', K5, r'two refused: exactly two DELETE')
e('k1b-claim', 'claim(): a rest goes first (drop()), so that the row of a release not confirmed is no refusal as busy for the next take() of this request (R5 not readable)', CL,
  CLAIM_REST, '', 'lock', K5, r'not readable: take\(\) gives the rest back and takes')
e('k1b-release-all', 'release_all(): held no more, a rest is given back once, so that a request that ends after a release not confirmed leaves no row of its own (R5 shutdown)', CL,
  '} elseif ( null !== self::$rest ) {', '} elseif ( false ) {', 'lock', K5, r'shutdown: release_all\(\) gives the row back')
e('k1b-fehlertext', 'drop(): the error of a DELETE not confirmed is kept before the reading after it empties it, so that failed() for a rest that stays names the error of the database (R5 error text)', CL,
  "$rest['value'] ), $error );", "$rest['value'] ) );", 'lock', K5,
  r'with data set "error text"[^\r\n]*\r?\n[ \t]*The error of the database in its data\.')

# ------------------------------------------- K1c: a call of this request within drop(), the own error of a command, the last time PHP holds (A11, A5, A3, A4)
K6 = 'testACallOfThisRequestAtTheDeleteOfAReleaseLeavesTheRestAsItLeftIt'
K7 = 'testACallOfThisRequestAtTheSwitchToTheMainSiteLeavesTheRestAsItLeftIt'
e('k1c-ohne-befehl', 'drop(): no command once the rest is no more the pair it was called with, so that after a call of this request at the switch to the main site that gave the rest back the outer release sends nothing (A11, release_all at the switch)', CL,
  'self::$rest === $rest && $try <= 2', '$try <= 2', 'lock', K7, r'release_all: no command of the outer release follows the hook\.')
e('k1c-rest-eigen', 'drop(): after a DELETE not confirmed no reading and no write of the rest once the rest is another pair, so that the rest a call of this request left during that DELETE stays for the next take() and the shutdown (A11, take and release at the DELETE)', CL,
  "\t\t\tif ( self::$rest !== $rest ) {\n\t\t\t\tbreak;\n\t\t\t}\n\t\t\t$row = self::row( $read );\n\t\t\tif ( self::$rest !== $rest ) {\n\t\t\t\tbreak;\n\t\t\t}\n", "\t\t\t$row = self::row( $read );\n", 'lock', K6,
  r'take and release: the rest as the call within left it\.')
e('k1c-fehler-eigen', 'sent(): the text an earlier command left is emptied before a command of the lock, so that a command that was not sent carries no error of another (A5, R5 error before)', CL,
  "\t\t$wpdb->last_error = '';\n", '', 'lock', K5, r'error before: the error of the commands of this call')
e('k1c-fehler-rueckfall', 'drop(): where the reading after a DELETE not confirmed fails without a text, the error of that DELETE stays, so that failed() names the error of the database (A5, R5 reading empty)', CL,
  "$error = '' !== $read ? $read : $error;", '$error = $read;', 'lock', K5, r'with data set "reading empty"[\s\S]*The error of the database in its data\.')
e('k1c-zeit-grenze', 'taken_over_at(): seconds of more than 12 digits name no time in any form, so that the bound of the int holds for its digits too (A3, the seconds after the last)', CL,
  r"'/^[1-9]\d{0,11}\z/'", r"'/^[1-9]\d{0,12}\z/'", 'lock', 'testTheLastTimePhpHoldsIsNamedAndTheNextSecondsNameNone', r'int: the seconds after them name no time\.')
e('k1c-halt-vor-delete', 'release(): depth and own pair fall before the DELETE, not after it, the rest noted before both, so that a request that ends during the DELETE holds nothing (A4, R1 at the DELETE)', CL,
  "\t\tself::$depth = 0;\n\t\tself::$own   = null;\n\t\tif ( null === self::$rest ) {\n\t\t\t// Without core's upgrader create() took no row.\n\t\t\treturn true;\n\t\t}\n\t\treturn self::on_main_site( array( __CLASS__, 'drop' ), self::$rest );\n",
  "\t\tif ( null === self::$rest ) {\n\t\t\tself::$depth = 0;\n\t\t\tself::$own   = null;\n\t\t\treturn true;\n\t\t}\n\t\t$freed       = self::on_main_site( array( __CLASS__, 'drop' ), self::$rest );\n\t\tself::$depth = 0;\n\t\tself::$own   = null;\n\t\treturn $freed;\n",
  'lock', K1, r'A4: not held before its DELETE runs\.')

# ------------------------------------------- N1: keep() after 0 rows by its option_id, owns() and drop() at a reading not readable, a value that reads as false, create(), the next heartbeat
TN = 'testARowOfItsNewValueUnderAnotherOptionIdIsNoRefresh'
TO = 'testWithoutAnOwnPairARowThatCannotBeReadIsNotOwn'
TF = 'testARowWhoseValueReadsAsFalseHoldsAndStays'
TU = 'testWithoutCoresUpgraderTheLockIsCountedWithoutARow'
X4 = 'testAWriteTheDatabaseRefusesIsNeitherARefreshNorARelease'
e('n1-keep-kennung', 'keep(): after 0 rows the row read is its row written anew only under its own option_id with the new value, so that its new value under another option_id (a row another request wrote) is no refresh: no, that row and its own state as they were (binding 5, Z3)', CL,
  KEEP0, "\t\t\t\t\tif ( is_array( $row ) && $value === $row['value'] ) {", 'lock', TN,
  r'new value, another option_id: keep\(\) answers no\.')
e('n1-owns-ohne-paar', 'owns(): without an own pair no row is its own, also not a reading that cannot be read (null), so that null is never taken for an own pair (Z1)', CL,
  '\t\treturn null !== $own && $own === $row;', '\t\treturn $own === $row;', 'lock', TO,
  r'No own pair, not readable: owns\(\) says no\.')
e('n1-drop-lesefehler', 'drop(): where the reading after a DELETE not confirmed cannot be read, no, the rest stays, so that release() never answers yes for a row it cannot read (X4)', CL,
  "\t\t\tif ( null === $row ) {\n\t\t\t\t// The text of the reading where it has one, else that of the DELETE.\n\t\t\t\t$error = '' !== $read ? $read : $error;\n\t\t\t\treturn false;\n\t\t\t}\n", '', 'lock', X4,
  r'X4: release\(\) answers no\.')
e('n1-claim-falsch', "claim(): a row whose value reads as false ('' or '0') holds by core's rule, so that it is another request's: busy, the row as it was (way 10, the value that reads as false alone)", CL,
  "\t\t\tif ( ! $row['value'] || $row['value'] > time() - self::TIMEOUT ) {", "\t\t\tif ( $row['value'] > time() - self::TIMEOUT ) {", 'lock', TF,
  r'(empty|zero): take\(\) does not take it over\.')
e('n1-create-fehler', 'create(): an acquisition claim() refuses is passed on as it is, so that take() holds nothing after a refusal of the database (2.3)', CL,
  "\t\t\tif ( true !== $claimed ) {\n\t\t\t\treturn $claimed;\n\t\t\t}\n", '', 'lock', T24,
  r'no row: create\(\) passes on the error of the first lock read\.')
e('n1-ohne-upgrader', "create(): without core's upgrader the lock is counted all the same, without a row, so that its caller holds it and release() pairs with it", CL,
  "\t\tself::$depth   = 1;\n\t\tself::$touched = time();\n\t\tself::forget_active();\n", "\t\tself::$touched = time();\n\t\tself::forget_active();\n", 'journal', TU,
  r'Held: counted without a row\.')
e('n1-naechster-heartbeat', "touch(): every due heartbeat writes the row anew, the next one under the pair its first refresh left too, so that a holder that only touches raises the stored seconds at its next heartbeat as well (X1; binding 5, case 3t; core promise 1)", CL,
  "\t\tself::$touched = time();\n\t\tself::keep();\n",
  "\t\tself::$touched = time();\n\t\tstatic $first = null;\n\t\tif ( null !== $first && self::$own === $first ) {\n\t\t\treturn;\n\t\t}\n\t\tif ( self::keep() && null === $first ) {\n\t\t\t$first = self::$own;\n\t\t}\n", 'lock', R3T,
  r'3t, touch 1: the seconds rise\.')

# ------------------------------------------------ check and write
src = {f: open(os.path.join(ROOT, f)).read() for f in VAR}
errors = []
for (id_, clause, file, search, replace, run, expect, match) in entries:
    n = src[file].count(search)
    if 1 != n:
        errors.append('%s: search occurs %d times in %s' % (id_, n, file))
    if search == replace:
        errors.append('%s: search is replace' % id_)
    kind, cls = CLASSES[run]
    path = os.path.join(ROOT, 'tests', 'integration' if 'it' == kind else '', cls + '.php').replace('/./', '/')
    if not re.search(r'function ' + re.escape(expect) + r'\(', open(path).read()):
        errors.append('%s: %s is no test of %s' % (id_, expect, path))
ids = [x[0] for x in entries]
if len(ids) != len(set(ids)):
    errors.append('ids twice')
if errors:
    print('\n'.join(errors))
    sys.exit(1)


def php(s):
    return "'" + s.replace('\\', '\\\\').replace("'", "\\'") + "'" if '\n' not in s and '\t' not in s else '"' + s.replace('\\', '\\\\').replace('"', '\\"').replace('$', '\\$').replace('\n', '\\n').replace('\t', '\\t') + '"'


out = ['<?php', '/**', ' * The clauses of the acquisition of the lock for changes in its own',
       ' * commands (part 2a of the lock: AB_MCP_Change_Lock::claim() and the',
       ' * shutdown of create(), B2), of its refresh (part 2b-1: keep()) and of',
       ' * its release and proof (part 2b-2: release(), owns(), proof()), and the',
       ' * condition of the DELETE of the takeover and the form of the value with',
       ' * the tests of part 2b-3, and the switch of on_main_site() to the main',
       ' * site of a network and back (E2).',
       ' * Written by tests/mutation/gen/sperre.py from the source; change the entries',
       ' * there and run it again.', ' *',
       ' * Held by the integration suite (ChangeLockTest: T1, T2, T3, T24, A2, P1 to P6, C2, T5, T6, T9, T4, T26,',
       ' * cases 1, 2 and 4a of the repair after a repeated command;',
       ' * cases 3, 3t and 4b of that repair (part 2);',
       ' * cases 3b, 3c, 3d and the double fault of 3t (part 3);',
       ' * E2: testFromASubsiteTheLockKeepsItsRowOnTheMainSiteAndSwitchesBack, on a network of its own;',
       ' * SyncRunTest: S4, the shared lock of proof() under READ COMMITTED; K1a: the time of an int (A7) and',
       ' * no row read again (A15); the unit suite: ChangeLockStampTest, the guard of the id on 32-bit PHP, A1;',
       ' * K1b: R1 to R5 of ChangeLockTest, release() and keep() after a command not confirmed;',
       ' * K1c: a call of this request within a release, the own error of a command, the last time PHP holds;',
       ' * N1: keep() after 0 rows by its option_id, owns() without an own pair, drop() at a reading not readable,',
       ' * claim() at a value that reads as false, create() refused, and without core\'s upgrader in',
       ' * SiteAddressJournalTest of the unit suite, the next heartbeat of case 3t).',
       ' *', ' * @package AlphaBridge_MCP', ' */', '',
       "$it = static fn( string $class, string $test ): array => array( 'vendor/bin/phpunit', '--no-progress', '-c', 'tests/integration/phpunit.xml.dist', '--filter', '/[^A-Za-z0-9_]' . $class . '::' . $test . '( |$)/' );",
       "$ut = static fn( string $class, string $test ): array => array( 'vendor/bin/phpunit', '--no-progress', '--filter', '/[^A-Za-z0-9_]' . $class . '::' . $test . '( |$)/' );",
       '']
for f, v in VAR.items():
    out.append("%s = '%s';" % (v, f))
out.append('')
out.append('return array(')
for (id_, clause, file, search, replace, run, expect, match) in entries:
    kind, cls = CLASSES[run]
    out.append('\tarray(')
    out.append("\t\t'id'      => %s," % php(id_))
    out.append("\t\t'clause'  => %s," % php(clause))
    out.append("\t\t'file'    => %s," % VAR[file])
    out.append("\t\t'search'  => %s," % php(search))
    out.append("\t\t'replace' => %s," % php(replace))
    out.append("\t\t'run'     => $%s( '%s', '%s' )," % (kind, cls, expect))
    out.append("\t\t'expect'  => %s," % php('/%s/' % (match or expect)))
    out.append('\t),')
out.append(');')
open(os.path.join(ROOT, 'tests/mutation/lists/sperre.php'), 'w').write('\n'.join(out) + '\n')
print('%d entries' % len(entries))
