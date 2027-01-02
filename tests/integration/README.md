# Integration suite

Two WordPress sites on MariaDB, for what the unit suite's stand-ins
cannot show: rows written and read by SQL, WordPress's own hooks, and two
sites talking over HTTP (Z8, Entscheid 34).

- **Site A** (`http://127.0.0.1:8781`, prefix `wpa_`) is the WordPress the
  suite runs in: `bootstrap.php` loads it into the test process. Its own
  `php -S` serves it as well.
- **Site B** (`http://127.0.0.1:8782`, prefix `wpb_`) is reached over HTTP
  and through its rows.
- Both sites live in one database, run the plugin of this working tree
  (`wp-content/plugins/alphabridge-mcp` is a link to it, activated by
  `activate_plugin()`), and get an administrator with an application
  password and a connection token of the plugin. The credentials are made
  anew by every setup and live only in `AB_IT_ROOT/state.json`.

Nothing of this directory ships: `/tests` is `export-ignore` and in
`.distignore`, and the unit suite leaves it out (`phpunit.xml.dist`).

## On a Mac

Needs Homebrew's MariaDB (`mariadb-install-db` and `mariadbd`; its service
stays off), PHP with mysqli, rsync, curl and a WordPress 7.1.3 core at
`~/Entwicklung/wp-core-7.1.3` (or `AB_IT_WP_CORE`).

```sh
export AB_IT_ROOT=~/tmp/ab-it          # new or empty, outside the working tree
tests/integration/bin/local.sh run      # MariaDB, both sites, the suite, all stopped again
```

Step by step: `local.sh up`, then `local.sh test` as often as needed (further
arguments go to PHPUnit, e.g. `--filter Smoke`), `local.sh down` (data
stays), `local.sh purge` (removes `AB_IT_ROOT`). The script marks the
directory with `.ab-integration-root` on first use and refuses a non-empty
one without it; `purge` removes only the entries the suite creates (`db`,
`tmp`, `run`, `log`, `site-a`, `site-b`, `state.json`, and `ab-mcp-store`, the
protected store both sites keep beside their WordPress folders), none that holds the
checkout or the home directory, and keeps the directory if anything else is
in it. MariaDB runs with its own
data directory under `AB_IT_ROOT/db`, its own directory for temporary files
under `AB_IT_ROOT/tmp` (one that starts removes the `#sql…` files of the
directory it uses, also those of another MariaDB), `--no-defaults` and
`--skip-grant-tables`, on `127.0.0.1:3407` as in CI; its socket is named
relative and lands in the data directory, because a socket path may not
exceed 103 characters. Ports: `AB_IT_DB_PORT`, `AB_IT_PORT_A`,
`AB_IT_PORT_B`. The script ends only the processes it started, by their
PIDs.

Another release of WordPress, only to read cases against it: `AB_IT_WP_CORE` with its folder and
`AB_IT_WP_VERSION` with its number, in an `AB_IT_ROOT` of its own, then `local.sh test --filter
SyncCoreReadsTest`: what its HTML API and its list of kses make of svg, math, select and forms
(`AB_MCP_Sync_Credentials::ICONS_SINCE`).

The core is the one CI checks for 7.1.3:

```sh
cd ~/Entwicklung/wp-core-7.1.3
find . -type f -not -path './.git/*' -print0 | LC_ALL=C sort -z | xargs -0 shasum -a 256 | shasum -a 256
# dbe227baf6382418efdc7c2f5587d2341ab12ffea5a027afc383522f674a8ffc
```

## In CI

Jobs `integration` and `mutation` in `.github/workflows/ci.yml`: MariaDB
11.4 in a container (`bin/ci-mariadb.sh`), WordPress from its Git mirror `WordPress/WordPress` at
the commit of a tag (matrix `wordpress`), checked by its tree hash and a
SHA-256 over its files, then `bin/setup.php`, `bin/serve.sh
start` and the suite (or the mutation probes). The suite runs in thirteen jobs:
`--testsuite code`, `content` and `remove` on WordPress 7.2, and five times `click`,
each with a `--filter` of its own by the name of the test, on 7.1.3 and on
7.2 (`phpunit.xml.dist`; every new class goes
into exactly one of the lists and every test of `click` into exactly one of
its filters, `CiIntegrationSuitesTest`);
without `--testsuite`, as on a Mac, every class runs. The mutation probes
run on 7.1.3.

So a case has to hold on both releases. What only one of them has is asked
by `get_bloginfo( 'version' )`; a place in the core is named by its text and
its function, never held by its line (`support/class-it-core.php`).

## Writing a case

- A `TestCase` like any other. Site A is this process: call WordPress and
  the plugin directly; `wp_set_current_user( AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'] )`
  acts as its administrator.
- `AB_MCP_IT_Sites::reset( 'a' | 'b' )` puts a site back to the state right
  after setup (every table of its prefix replaced by the kept copy, caches
  of this process emptied). Call it in `setUp()` or `setUpBeforeClass()`.
- `rows( $site, 'options', array( 'option_name' => 'x' ) )` reads rows past
  every cache, comparing bytes; `option_row()` one option.
- `request( $site, 'GET', '/wp/v2/…' )` asks a site's REST API as its
  administrator (`'none'` without credentials, `'token'` with the plugin's
  token); `mcp( $site, 'tools/call', $params )` its MCP endpoint.
- `install( $site )` installs a site anew (slow; `reset()` is the usual way).
- `AB_MCP_IT_Sync_Steps::run( $site, $steps )` runs steps on a site in a
  process of its own (`bin/sync-site.php`: insert posts, meta, terms,
  options, then the canonical form or the inventory), so that each site
  computes its canonical form with its own WordPress. The same way site B
  acts as the staging site of the trust (Z8 branch 5): its role and pair
  confirmed, its key, its pairing code, a manifest it signs.
- The other site of a pair is reached through `AB_MCP_Test_Sync_Fetcher`
  (`::for_sites()`), handed to the code under test the way that code takes
  its fetcher. The production way, `AB_MCP_Outbound::get()`, refuses the
  local sites. The product code never gets a filter, a switch or a
  `class_exists()` for the test fetcher: `ShippedCodeKnowsNoTestFetcherTest`
  (unit suite), `TestFetcherIsolationTest` and the mutation
  `test-fetcher/switch-in-product-code` hold that.
- What these sites cannot show: DNS, TLS and streaming between two real
  servers. That is the live probe.

## Code, aborts and seams (Z8b)

- **Test plugins and themes** (`fixtures/code/`, listed with what each
  version is for in `fixtures/code/katalog.php`): `AB_MCP_IT_Code::start()`
  after `reset()` puts them on both sites as at the start (copies, never
  links; activated in a process of the site), `put( $site, 'plugin', $slug,
  $version )` another version, `counters()`, `theme_options()`,
  `observed()` (the must-use observer of `switch_theme`), `mark()` (the
  version that ran), `clear()` in `tearDown()`. The bootstrap clears both
  sites before WordPress loads.
- **wordpress.org**: `AB_MCP_Test_Wporg` answers downloads.wordpress.org and
  api.wordpress.org from those fixtures, as an object with `get()` or through
  `hook()` for WordPress's own requests; nothing else is asked.
- **A plan in a process of the site** (`bin/site-call.php`), in a process
  group of its own that is ended as a whole when the child ends:
  `AB_MCP_IT_Process::calls( $site, $plan )` counts only a run that printed
  its result after every shutdown function and ended with status 0;
  `AB_MCP_IT_Process::abort( $site, $plan )` a hard abort at a named point
  (a hook, or a call of a seam), in the mode `shutdown`, `no_shutdown`
  (SIGKILL to itself) or `timeout`, only with its marker, its phase
  (request, or a declared shutdown) and the proof of its mode. Plan and
  modes: `support/class-it-child.php`, `support/class-test-abort.php`.
- **Seams**: `AB_MCP_Test_Seam::install()` puts a stand-in with a fault plan
  into the `private static` seam of a class (`support/class-test-seam.php`).
  The name of a seam begins with `naht_` and occurs in the shipped tree only
  in its declaration, `return self::$naht_… ?? new <Class>();` and
  `self::$naht_… = null;` (`SeamGuardTest`; an example in
  `tests/fixtures/seams/`).
- **Manual way back**: `AB_MCP_IT_Handweg::run_point()` runs the commands of
  an abort point from an instruction in a shell (`support/HANDWEG.md`).
- Limits of these helpers: `GRENZEN-PRUEFUMGEBUNG.md`.

`php -S` reads no `.htaccess`. While `AB_IT_ROOT/run/apache-site-a` (or
`-site-b`) exists, `bin/router.php` answers 403 below a folder whose
`.htaccess` denies everyone, as Apache would: the case in which the
self-check of the protected store succeeds (`ProtectedStoreTest`). Without
the file the self-check finds its test files served.

While `AB_IT_ROOT/run/server-site-a` exists, a folder with a WordPress of its
own is served as by the web server that file names, `nginx` or `htaccess`
(`support/folder-router.php`, `OwnCopyAddressesTest`), and each request that
runs PHP is noted in `server-site-a.log`. The cases with a shop run only where
`AB_IT_WOOCOMMERCE` names the unpacked folder of WooCommerce, those of
`OwnCopyPluginsTest` only where `AB_IT_MAILPOET` and `AB_IT_OFFLOAD_MEDIA` name
those of MailPoet and WP Offload Media.

The sites' `wp-config.php` adds what a test environment needs and the
plugin never sees: no mail leaves (`pre_wp_mail`), application passwords
work over http, `WP_HTTP_BLOCK_EXTERNAL` keeps every request local,
`DISABLE_WP_CRON`; and `WP_DEFAULT_THEME`: Twenty Twenty-Five on every
release. PHP notices go to `AB_IT_ROOT/log/site-*-debug.log`.

## Mutation probes

```sh
php tests/mutation/run.php [tests/mutation/lists/<list>.php …] [--only=<id>] [--show]
```

Each entry of a list takes one clause out of a shipped file, runs its tests
(green first, red with the mutation) and writes the file back, compared
byte for byte; the format is in the head of `tests/mutation/run.php`.
Lists that run the integration suite need the sites up (`local.sh up`).
Never commit while it runs.

The CI runs the lists in 15 jobs, `--shard=k/15`. The shares follow
the measured durations in `tests/mutation/dauer.php` (mutation per entry,
baseline per command), so that the longest job is as short as may be
(`tests/mutation/verteilung.php`); entries and commands added since are
reckoned as the longest measured of their command or kind (unit,
integration). To measure anew after a green run on main:

```sh
php tests/mutation/dauer-import.php --run=<run id> [--attempt=<n>]
```

It reads the run and its log with `gh` and the lists of its commit with
`git`, writes nothing on any gap (a shard missing or not ended, an entry
not measured), and prints the longest and shortest shard before and after.
