<?php
/**
 * The translations bundled in languages/.
 *
 * WordPress has no language pack of this plugin yet, and a site in one of
 * its languages must read every text of the plugin a person sees in that
 * language from the release that brings it: the settings page, the consent
 * screen, the notices, the refusals and errors an assistant passes on, and
 * the description in the plugin list. So the plugin ships its texts for
 * de_DE, de_DE_formal, de_AT, de_CH, de_CH_informal, fr_FR, it_IT, es_ES and
 * pt_PT (the languages of alphabridge-mcp.com), and loads them behind a
 * language pack from translate.wordpress.org, which wins for every string
 * it has. A locale without a file of its own reads the main file of its
 * language (fr_CA reads fr_FR, pt_BR pt_PT). Tool
 * and parameter descriptions and the server instructions are written for
 * the assistant; they are not in gettext calls and stay English.
 *
 * What must hold:
 *
 * - Every locale has a .po and a compiled .mo with the same entries, and
 *   every msgid is a string the plugin's code really translates — a text
 *   changed in the code without its translation fails here. Until part
 *   10.1 of the move, the texts of the writers that moved to Pro are the
 *   one exception: they keep the text domain of this plugin until Pro has
 *   its own, so they stay in the language files (a second list,
 *   tests/fixtures/texts-kept-for-pro.php), and each of them is checked to
 *   be in every language file instead.
 * - Every text the shipped code passes to a gettext function, and the
 *   description in the plugin header, is translated in every locale, with
 *   the same placeholders and the same HTML; a text added to the code
 *   without its translation fails here, and a counter-check shows that the
 *   check finds a missing or broken entry.
 * - The notice and the two boxes before write access goes on are no gettext
 *   texts: they are declarations, so they come from
 *   AB_MCP_Site_Mode::wordings() in English and German only, and no
 *   language pack can change them (ConsentWordingTest). Neither are they
 *   in the bundled files.
 * - The button, the link to the Terms of Use and the notices around them,
 *   both refusals with write access off (a writing tool, a Mighty reader)
 *   and the way they name, the other refusals of the
 *   policy gate, the answer for a tool of Pro, the notice after the update,
 *   the consent sentences, the main switch with its states and boxes and the
 *   notices after switching are translated everywhere, with their
 *   placeholders.
 * - Every text of the fine-tuning (its main groups and what is in them, the
 *   names of the tool groups of the core and of Pro, the badges Reads and
 *   Writes, the notes, the lead, the controls, and the texts the core keeps
 *   for add-ons) is translated too: a text added there without its
 *   translation fails here.
 * - A translation is not the English text itself, except for the few
 *   names and words every language uses as they are (SAME_AS_ENGLISH) and
 *   the words a language writes like English (SAME_AS_ENGLISH_IN: French
 *   «Actions», Italian «Media»).
 * - The approved German wordings are pinned in German; in the other
 *   languages the words the product site quotes (the main switch) and the
 *   words of the switch, measured to fit it, are pinned. French says vous,
 *   Spanish tú, Italian tu, Portuguese the polite third person.
 * - de_AT reads like de_DE. Swiss German writes ss, never ß, and «» for
 *   quotes; de_DE_formal and de_CH address the reader as Sie, the others
 *   as du, and the check for that also finds a capitalised Du or Dein.
 * - The language pack is asked for before the bundled file is added.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use AB_MCP_Site_Mode;

final class BundledTranslationsTest extends TestCase {

	const LOCALES = array( 'de_DE', 'de_DE_formal', 'de_AT', 'de_CH', 'de_CH_informal', 'fr_FR', 'it_IT', 'es_ES', 'pt_PT' );

	/** The texts that must read in German wherever a German locale is set. */
	const REQUIRED = array(
		// The link in the plugin list (since 4.5.2).
		'Settings',
		// The review request in the header (since 4.5.2).
		'In use for %1$d days, at least %2$d successful calls. What do you think of it?',
		'Write a review',
		'Don’t show again',
		'(opens in a new tab)',
		// The header of the settings page, around that request (since 4.5.2).
		'Connect your AI assistant',
		'Which one do you want to connect to “%s”?',
		'Assistant',
		'claude.ai, Desktop, iPhone',
		'Plus, Pro, Business',
		'Code editor',
		'Claude Code, scripts',
		'Write access is off on this site, so the tool "%s" did not run: it changes the site, and with write access off AI assistants only read.',
		'Write access is off on this site, so the tool "%s" did not run: it is one of the reading tools that run only with write access on.',
		"To allow it, an administrator can switch on write access at the top of AlphaBridge → AI Connection and confirm the notice there; that is at the site owner's own risk, and a current backup is advised.",
		'Pass this on to the person you are working for in a friendly way, with the steps and the link, and try again once it is done; do not look for a way around it.',
		'Direct link: %s',
		'The account of this connection lacks the capability "%2$s" that the tool "%1$s" needs.',
		'This connection has the access level "%2$s", which does not include the tool "%1$s".',
		'The tool "%s" is switched off in the fine-tuning of AlphaBridge MCP on this site.',
		'The tool "%s" is not on this site: it belongs to AlphaBridge MCP Pro, a separate plugin that is not active here.',
		'The tool "%s" is not on this site: it belongs to the Agency plan of AlphaBridge MCP Pro, a separate plugin that is not active here.',
		'AlphaBridge MCP now only reads on this site.',
		'Whatever access level you choose, the switch for write access on this site decides whether AI assistants may write; it is on right now.',
		'Whatever access level you choose, the switch for write access on this site decides whether AI assistants may write; it is off right now, so the connection only reads until an administrator switches it on at the top of AlphaBridge → AI Connection.',
		"site mode\x04Write access off (read only)",
		"site mode\x04Write access on (full power)",
		'Write access for AI assistants',
		'Off: AI assistants only read. For anything they should change, you flip the switch.',
		'On: full power. Connected AI assistants read and write on this site.',
		'Applies to every connection: Claude, ChatGPT, Cursor and all others.',
		'Switch on write access?',
		'Agree and switch on write access',
		'Read the Terms of Use',
		'Optional with your licence: the terms already apply from your purchase.',
		'Write access was not switched on: tick the box to agree to the Terms of Use, then switch again.',
		'New: Terms of Use for write access.',
		'Whoever switches on write access now agrees to the Terms of Use. On this site write access was switched on before that and stays on; an administrator agrees the next time it is switched on.',
		'Noted. The agreement to the Terms of Use is asked for the next time write access is switched on.',
		'Cancel',
		'Off: read only',
		'On: full power',
		'Write access on since %1$s · confirmed by %2$s · every connection keeps its access level',
		'Write access on since %s · set by code, not confirmed on this page · every connection keeps its access level',
		'%1$s of %2$s tools can run with write access off',
		'Fine-tuning',
		'Write access was already on; nothing was changed. What you switched off under Fine-tuning stays off.',
		'If the account "%s" should be allowed to do this, an administrator can give it a role that allows it under Users.',
		"date and time format\x04Y-m-d H:i",
		"%s connection\0%s connections",
		"%s ability off\0%s abilities off",
	);

	protected function setUp(): void {
		ab_test_reset();
	}

	private static function file( string $locale, string $ext ): string {
		return dirname( __DIR__ ) . '/languages/alphabridge-mcp-' . $locale . '.' . $ext;
	}

	/**
	 * Entries of a compiled .mo file, the way WordPress reads it: key is the
	 * msgid, with "context\x04" in front where there is a context.
	 *
	 * @return array<string,string>
	 */
	private static function mo( string $path ): array {
		$data = (string) file_get_contents( $path );
		$magic = unpack( 'V', substr( $data, 0, 4 ) )[1];
		self::assertSame( 0x950412de, $magic, basename( $path ) . ' is a little-endian .mo file.' );
		$h       = unpack( 'Vrev/Vn/Vorig/Vtrans', substr( $data, 4, 16 ) );
		$entries = array();
		for ( $i = 0; $i < $h['n']; $i++ ) {
			$o = unpack( 'Vlen/Voff', substr( $data, $h['orig'] + 8 * $i, 8 ) );
			$t = unpack( 'Vlen/Voff', substr( $data, $h['trans'] + 8 * $i, 8 ) );
			$entries[ substr( $data, $o['off'], $o['len'] ) ] = substr( $data, $t['off'], $t['len'] );
		}
		unset( $entries[''] ); // The header.
		return $entries;
	}

	/**
	 * Entries of a .po file, keyed like mo(): a text with a plural form as
	 * «singular\0plural» => «form 0\0form 1».
	 *
	 * @return array<string,string>
	 */
	private static function po( string $path ): array {
		$entries = array();
		$unq     = static fn( string $s ): string => stripcslashes( substr( $s, 1, -1 ) );
		foreach ( preg_split( '/\n\s*\n/', (string) file_get_contents( $path ) ) as $block ) {
			$ctx = preg_match( '/^msgctxt (".*")$/m', $block, $m ) ? $unq( $m[1] ) . "\x04" : '';
			if ( ! preg_match( '/^msgid (".*")$/m', $block, $id ) ) {
				continue;
			}
			if ( preg_match( '/^msgid_plural (".*")$/m', $block, $pl ) && preg_match( '/^msgstr\[0\] (".*")$/m', $block, $s0 ) && preg_match( '/^msgstr\[1\] (".*")$/m', $block, $s1 ) ) {
				$entries[ $ctx . $unq( $id[1] ) . "\0" . $unq( $pl[1] ) ] = $unq( $s0[1] ) . "\0" . $unq( $s1[1] );
				continue;
			}
			if ( ! preg_match( '/^msgstr (".*")$/m', $block, $str ) ) {
				continue;
			}
			$key = $ctx . $unq( $id[1] );
			if ( '' !== $key ) {
				$entries[ $key ] = $unq( $str[1] );
			}
		}
		return $entries;
	}

	/**
	 * Every string literal in the shipped PHP, as PHP reads it.
	 *
	 * @return array<string,true>
	 */
	private static function literals(): array {
		$all = array();
		foreach ( self::shipped_files() as $file ) {
			foreach ( token_get_all( (string) file_get_contents( $file ) ) as $t ) {
				if ( is_array( $t ) && T_CONSTANT_ENCAPSED_STRING === $t[0] ) {
					$all[ eval( 'return ' . $t[1] . ';' ) ] = true; // phpcs:ignore Squiz.PHP.Eval -- a literal from our own source.
				}
			}
		}
		// WordPress translates the plugin header's description with the
		// plugin's text domain for the plugin list.
		$all[ self::description() ] = true;
		return $all;
	}

	/** @return array<int,string> The PHP files that ship. */
	private static function shipped_files(): array {
		$root = dirname( __DIR__ );
		return array_merge( glob( $root . '/*.php' ), glob( $root . '/includes/*.php' ), glob( $root . '/includes/*/*.php' ), glob( $root . '/includes/*/*/*.php' ) );
	}

	/** The plugin header's Description, as WordPress reads it. */
	private static function description(): string {
		$head = (string) file_get_contents( dirname( __DIR__ ) . '/alphabridge-mcp.php', false, null, 0, 8192 );
		self::assertSame( 1, preg_match( '/^[ \t\/*#@]*Description:(.*)$/mi', $head, $m ) );
		return trim( $m[1] );
	}

	/**
	 * The gettext functions WordPress has, with the positions of their
	 * arguments: the texts, the context, the domain.
	 */
	const GETTEXT = array(
		'__'           => array( 'text' => array( 0 ), 'ctx' => null, 'domain' => 1 ),
		'_e'           => array( 'text' => array( 0 ), 'ctx' => null, 'domain' => 1 ),
		'esc_html__'   => array( 'text' => array( 0 ), 'ctx' => null, 'domain' => 1 ),
		'esc_html_e'   => array( 'text' => array( 0 ), 'ctx' => null, 'domain' => 1 ),
		'esc_attr__'   => array( 'text' => array( 0 ), 'ctx' => null, 'domain' => 1 ),
		'esc_attr_e'   => array( 'text' => array( 0 ), 'ctx' => null, 'domain' => 1 ),
		'_x'           => array( 'text' => array( 0 ), 'ctx' => 1, 'domain' => 2 ),
		'_ex'          => array( 'text' => array( 0 ), 'ctx' => 1, 'domain' => 2 ),
		'esc_html_x'   => array( 'text' => array( 0 ), 'ctx' => 1, 'domain' => 2 ),
		'esc_attr_x'   => array( 'text' => array( 0 ), 'ctx' => 1, 'domain' => 2 ),
		'_n'           => array( 'text' => array( 0, 1 ), 'ctx' => null, 'domain' => 3 ),
		'_nx'          => array( 'text' => array( 0, 1 ), 'ctx' => 3, 'domain' => 4 ),
		'_n_noop'      => array( 'text' => array( 0, 1 ), 'ctx' => null, 'domain' => 2 ),
		'_nx_noop'     => array( 'text' => array( 0, 1 ), 'ctx' => 2, 'domain' => 3 ),
	);

	/**
	 * Every text the shipped code passes to a gettext function, keyed like
	 * mo(), and the plugin header's description. A call whose text, context
	 * or domain is not a plain literal, or whose domain is not
	 * alphabridge-mcp, fails: no tool could find its text to translate it.
	 *
	 * @return array<string,string> Key => where it is (file:line).
	 */
	private static function gettext_texts(): array {
		$keys = array( self::description() => 'alphabridge-mcp.php (Description)' );
		$root = dirname( __DIR__ ) . '/';
		foreach ( self::shipped_files() as $file ) {
			$tokens = array_values(
				array_filter(
					token_get_all( (string) file_get_contents( $file ) ),
					static fn( $t ) => ! ( is_array( $t ) && in_array( $t[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) )
				)
			);
			$n = count( $tokens );
			for ( $i = 0; $i < $n - 1; $i++ ) {
				$t = $tokens[ $i ];
				if ( ! is_array( $t ) || T_STRING !== $t[0] || ! isset( self::GETTEXT[ $t[1] ] ) || '(' !== $tokens[ $i + 1 ] ) {
					continue;
				}
				$before = $i > 0 ? $tokens[ $i - 1 ] : null;
				if ( is_array( $before ) && in_array( $before[0], array( T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NULLSAFE_OBJECT_OPERATOR ), true ) ) {
					continue;
				}
				// The arguments at the call's own depth, each as its tokens.
				$args  = array( array() );
				$depth = 0;
				for ( $j = $i + 1; $j < $n; $j++ ) {
					$tok = $tokens[ $j ];
					if ( in_array( $tok, array( '(', '[', '{' ), true ) || ( is_array( $tok ) && in_array( $tok[0], array( T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ), true ) ) ) {
						++$depth;
						if ( 1 === $depth ) {
							continue;
						}
					} elseif ( in_array( $tok, array( ')', ']', '}' ), true ) ) {
						--$depth;
						if ( 0 === $depth ) {
							break;
						}
					} elseif ( ',' === $tok && 1 === $depth ) {
						$args[] = array();
						continue;
					}
					$args[ count( $args ) - 1 ][] = $tok;
				}
				$where   = substr( $file, strlen( $root ) ) . ':' . $t[2];
				$spec    = self::GETTEXT[ $t[1] ];
				$literal = static function ( int $pos ) use ( $args, $where ): string {
					$arg = $args[ $pos ] ?? array();
					self::assertTrue( 1 === count( $arg ) && is_array( $arg[0] ) && T_CONSTANT_ENCAPSED_STRING === $arg[0][0], 'A plain literal as argument ' . ( $pos + 1 ) . ' at ' . $where );
					return eval( 'return ' . $arg[0][1] . ';' ); // phpcs:ignore Squiz.PHP.Eval -- a literal from our own source.
				};
				self::assertSame( 'alphabridge-mcp', $literal( $spec['domain'] ), 'The text domain at ' . $where );
				$texts = array_map( $literal, $spec['text'] );
				$key   = ( null !== $spec['ctx'] ? $literal( $spec['ctx'] ) . "\x04" : '' ) . implode( "\0", $texts );
				$keys[ $key ] = $where;
			}
		}
		return $keys;
	}

	/**
	 * The texts German writes as English does: names, and words German
	 * uses unchanged. Any other translation that is the English text itself
	 * was left untranslated.
	 */
	const SAME_AS_ENGLISH = array(
		"list separator\x04, ",
		'AlphaBridge MCP',
		'Plus, Pro, Business',
		'SEO',
		"tool group\x04SEO",
		"tool group\x04Site Deploy (FTP/SFTP)",
		'claude.ai, Desktop, iPhone',
		'WooCommerce',
		// The staging site (4.15.0): the word every one of these languages uses.
		'Staging',
		"tool group\x04Staging",
	);

	/**
	 * Words a language writes like English, beyond SAME_AS_ENGLISH. Kept per
	 * language: an exception of one language must not let another language
	 * fall back to English (French «Statut» turned «Status» again stays red).
	 */
	const SAME_AS_ENGLISH_IN = array(
		'de' => array( "tool group\x04Export", "main group of tools\x04Shop (WooCommerce)", 'Status', 'Token', 'Undo', "main group of tools\x04Undo", "tool group\x04Undo", 'Widgets', "tool group\x04Widgets", 'Plugins & Themes' ),
		'fr' => array( 'Actions', 'Assistant', 'Claude Code, scripts', 'Guides', 'Widgets', "tool group\x04Widgets", "kind of an object\x04menu", "kind of an object\x04option" ),
		'it' => array( "tool group\x04Database", 'Media', "tool group\x04Media", 'Token', 'Password' ),
		'es' => array( 'Token', 'Widgets', "tool group\x04Widgets" ),
		'pt' => array( 'Token', 'Widgets', "tool group\x04Widgets" ),
	);

	/**
	 * What is wrong with the translations of $texts in $mo: a text without
	 * a translation, an empty one, one that is the English text itself
	 * (outside SAME_AS_ENGLISH), or one whose placeholders or HTML tags
	 * differ from the text's.
	 *
	 * @param array<string,string> $texts Key => where (gettext_texts()).
	 * @param array<string,string> $mo    Entries (mo()).
	 * @return array<int,string> One line per problem; empty when all is well.
	 */
	private static function gaps( array $texts, array $mo, string $language = 'de' ): array {
		$out  = array();
		$same = array_merge( self::SAME_AS_ENGLISH, self::SAME_AS_ENGLISH_IN[ $language ] ?? array() );
		foreach ( $texts as $key => $where ) {
			if ( ! isset( $mo[ $key ] ) || '' === str_replace( "\0", '', $mo[ $key ] ) ) {
				$out[] = 'untranslated (' . $where . '): ' . $key;
				continue;
			}
			$text  = false !== strpos( $key, "\x04" ) ? substr( $key, strpos( $key, "\x04" ) + 1 ) : $key;
			$forms = explode( "\0", $text );
			foreach ( explode( "\0", $mo[ $key ] ) as $n => $translated ) {
				$source = $forms[ min( $n, count( $forms ) - 1 ) ];
				if ( $translated === $source && ! in_array( $key, $same, true ) ) {
					$out[] = 'the English text (' . $where . '): ' . $key;
				}
				preg_match_all( '/%(?:\d+\$)?[sd]/', $source, $want );
				preg_match_all( '/%(?:\d+\$)?[sd]/', $translated, $have );
				$want = $want[0];
				$have = $have[0];
				if ( false !== strpos( implode( '', $want ), '$' ) ) {
					// Numbered placeholders may change places.
					sort( $want );
					sort( $have );
				}
				if ( $want !== $have ) {
					$out[] = 'placeholders (' . $where . '): ' . $key;
				}
				preg_match_all( '/<\/?[a-z][^>]*>/', $source, $tags );
				preg_match_all( '/<\/?[a-z][^>]*>/', $translated, $have_tags );
				if ( $tags[0] !== $have_tags[0] ) {
					$out[] = 'HTML (' . $where . '): ' . $key;
				}
			}
		}
		return $out;
	}

	#[DataProvider( 'locales' )]
	public function testEveryTextTheCodeTranslatesIsTranslated( string $locale ): void {
		$texts = self::texts_due();
		self::assertSame( array(), self::gaps( $texts, self::mo( self::file( $locale, 'mo' ) ), self::language( $locale ) ), $locale );
	}

	/**
	 * The texts of Z8b that wait for text/z8b (tests/fixtures/
	 * translations-pending-z8b.php): the order of Z8b brings its texts in
	 * English with the text domain and their translations with text/z8b.
	 *
	 * @return string[] Keys like mo().
	 */
	private static function pending(): array {
		return require __DIR__ . '/fixtures/translations-pending-z8b.php';
	}

	/**
	 * Every text the code translates, without those that wait for text/z8b.
	 *
	 * @return array<string,string> Key => where it is (file:line).
	 */
	private static function texts_due(): array {
		return array_diff_key( self::gettext_texts(), array_flip( self::pending() ) );
	}

	public function testTheTextsThatWaitForTheirTranslationAreBoundedAndLeaveTheListWhenTranslated(): void {
		$pending = self::pending();
		$texts   = self::gettext_texts();
		self::assertSame( array_values( array_unique( $pending ) ), $pending, 'Each key once.' );
		self::assertLessThanOrEqual( 439, count( $pending ), 'Z8b branch 2 left 77 texts to text/z8b (62, 5 with its Behebung 1, 7 with its Behebung 2, 1 with its Behebung 4, 1 with its Behebung 7, 1 with its Behebung 12), branch 2b 38 (1 with V1 of its pre-check, 32 with Z44 and the proposal of units, 5 more with its Behebung 1: 18 texts for 13 it replaced), branch 3 69 (the trees of the store and their place, 15 refusals and 12 lines of the instruction WIEDERHERSTELLEN.txt; 36 with its Behebung 1: 5 lines of the instruction of a new unit, 1 refusal of a name, 1 of bookings that cannot be read, 29 texts of the store put through gettext, 8 of them the parts of a refused mark; 1 with its Behebung 2: a run the table of the sidecar does not hold; 1 with its Behebung 3: a run closed without a stored period; 7 with its Behebung 4: an area not listed, a stock not read whole, the files of a group not all counted, a declared size that is no whole number, a limit of a filter not known, a backup of no known size, a clock that gives no time; 1 with its Behebung 5b: no group without a time), branch 4 57 (the package of code and its stage: 43 refusals and notes of the stage, of its checks and of php -l, 6 of the package of code, 5 of its export, 1 of a chunk that does not inflate (V4), 1 of a clock that gives no time to the manifest (V5), 1 of a building folder that cannot be made; 3 with its Behebung 1: a stage without its run, bytes not of the manifest, a head not read whole; 1 with its Behebung 2: no time to measure a call by; 1 less with its Behebung 5: a file of the stage that could not be read is now the refusal of bytes not of the manifest), branch 5 53 (3 of the way back of a step whose pair was discarded (V12), 4 of the rights of a step of the code (E10), 1 of a unit chosen with contents (E19); 34 of the run of the code: 10 of a step of the code, its stage, its check and a journal or plan that does not read, 21 of its plan, its locks, its preview and the binding of its packages, 3 of accept, a run closed at once and the description of the run; 2 more with its part 1a-3: a pair not named in its form, a plan of a run that does not read back in its check; 2 more with K1a: a ready stage not bound to its step, a group of the packages not of its form; 2 more with K1b: the paths that go into the backup not read whole here, or not those of the report (A1); 3 more with K2: a binding of a stage not of its form, an entry of its group not of its form, an entry of a group of the store not read (A2); 1 more with K4, replaced with K4d: a group of the store that is gone or there and not read, one text that claims neither; 1 more with K4f: a file not in the store, its group\'s period no longer claimed); 29 more with part 2a of branch 5 (301 before, 330 now): 3 of the entrance of a swap (Z24 and the step not connected), 23 of the swap before its first mutation (prepare(), invalidate()) and 3 of WordPress\'s lock for updates held by a swap (AB_MCP_Update_Guard, for the lock of the swap); 3 more with the decisions of the lead on findings 2, 3 and 4 of part 2a (330 before, 333 now): a unit made new that WordPress names as running (AB_MCP_Sync_Code_Ops::released()), WordPress\'s lock for updates held without a note read that names its holder (AB_MCP_Update_Guard, one text for the two that named its background updates), and the lock for changes of the code with the swap among its holders (AB_MCP_Change_Lock, it replaces the text without it); the old texts left the language files; 4 more with the Behebung of part 2a after the Codex round on 4881c0d (333 before, 337 now): 7 texts for 3 they replace, the test requests switched off for every swap without a claim of running code (A2), the place of a unit made new not read (A3), WordPress\'s lock for updates or its note not read as the swap\'s and the two locks a swap could not give back (A5 to A7), the lock for changes held with its holders as examples and its time (the lead after the Codex round on the order); 4 more with R12 part 1 of branch 5 (337 before, 341 now): the deadline of the readings of a swap over, its clock unknown, a deadline that is none, and a reader under a deadline in a request that has not decided the protected store; 5 fewer with part A1 of the rest of branch 5, the core lock taken back (341 before, 336 now): the 5 texts of WordPress\'s lock for updates held by a swap (AB_MCP_Update_Guard) went with it, and the lock of a swap not read as held names the lock for changes alone (1 text for 1 it replaces); 17 more with part D1 of the rest of branch 5, the swap in the run (336 before, 353 now): 18 texts of the swap (the refusal of a unit made new, 4 refusals before the first rename: identity, note, journal, mark; 6 of its ends in not_swapped(), unclear() and ended(); the answer of a swap done and its last sentence, the pair after the swap, 2 of OPcache and 2 of the close of the mark), 2 texts for 2 they replace (code:probe_off and code:means, without a probe after the swap or a swap back), and the text of the swap not connected to the run gone; 5 more with the Behebung of part D1 after the Codex round on 2b28314 (353 before, 358 now): 5 texts for 5 they replace (the end of a swap done and of one unclear by hand as the lines below say, a listing of the PHP files not whole, the test requests before a swap without a comparison afterwards, the one command of a point with its checks first and OK), the rights of the site not given, an unclear end with the backup not proved, one with the mark closed, the reservation a failed rename left, and OPcache in the way by hand; 1 fewer with its round 2 (358 before, 357 now): the reservation of the place gone with its text, and the unclear end with the backup not proved says it is not proved (1 text for 1 it replaces, also where the swap stopped before its check); 2 more with part D2a of the rest (357 before, 359 now): OPcache to be cleared at the host after a failure of OPcache in the swap, a mark of the swap that may be left in part, and the backup not proved because the time of the call ran out (1 text for 1 it replaces); 1 more with the rest of part D2a (359 before, 360 now): the note of the replacement that stays without a replacement where a rename failed after it, and the note not read back as a failure of the step after the journal and the mark (1 text for 1 it replaces); 3 more with the Behebung of Codex D3 (360 before, 363 now): the section of the instruction for a target taken by another entry, the answer that names that entry with its path, and a mark written closed whose state is not confirmed; 2 more with the Behebung of Codex D4 (363 before, 365 now): the place of the backup refused as too large to be read whole, with the update by hand (finding 6), and the paths of a unit not staged whole with the new run (finding 5); 2 more with part D3a of the rest (365 before, 367 now): the versions in the lock of code that runs without accept (F2), here and on the staging site or not on this site (2 texts; the two texts of the lock take them in place); 1 more with the Behebung of Codex D5 (367 before, 368 now): the paths of a unit not staged whole cut to the first ones the result of a step holds, with how many are named and left out and the new run that names the next ones (F43); 3 more with option B after the stop on what the answer says of the state after a failure (Thomas 16.11.2026; 368 before, 371 now): 10 texts for 7 they replace, the short answer of an unclear end in five lines (what happened, the way back of the run, the instruction of the mark, target, backup) and the one end with both versions proved for the 4 ends that named a state of the mark or of the backup, the end between the renames as what the call did for the 2 that named the unit not at its place, the end not recorded with the status of the run (1 for 1), and two lines at the beginning of the instruction of a mark that tell the section that fits; 8 more with the Behebung of Codex on 3014d8b (371 before, 379 now): 9 texts for 1 they replace, at the beginning of the instruction of a mark the line that takes the case true of what the command showed (for the line of the first section that fits), the 6 cases that are sent to a section (4 of a unit with an old version, 2 of a new unit) and the line that says to run nothing and to take the way back of the run where no case is true, and the one sentence of the swap for a mark that could not be read, in place of the sentence of the store in its answer; 1 with part D3b-2 of the rest: the one sentence on the run that the four refusals of rights() of the kind code end with; 2 with part C of the rest (380 before, 382 now, Z24 after option C): the refusal of code that runs other than prepare() read it, or not known, right before the first write of the swap, and the sentence of a swap done on what its last check of the unit could not see (its Behebung after the skeptic over part C replaced that sentence one for one, 382 still); 6 with section 1 of part E of the rest (382 before, 388 now): the way back of a swap through the one entrance, the refusal where no entrance is loaded, a swap whose unit or journal does not read, the rights of the way back, the old version back with the data of the new one left and the pair to confirm, a rename of the way back failed, and the step of the way back unclear; 6 with section 2 of part E of the rest (388 before, 394 now): accept of the way back refused for a step that is no swap of a plugin that ran when it began, a plugin the way back activates again (in the preview and once it is active) or leaves inactive with the way (without accept, or where the activation is refused), and way (a) refused where neither version is proved; 2 with the Behebung after the skeptic E1 of part E (394 before, 396 now): the way of the other steps said apart, only where a plan takes steps (B3), and a run whose record does not read back refused at the one entrance of the code (B4), besides 6 texts replaced one for one (the proof at the target naming the version that is to be there, the two of OPcache neutral on the way back, the instruction of an open mark as a way in two, and the preview of a run of the code without a probe after the swap); section 1 of part F of the rest replaced 5 texts one for one (396 still): the way by hand named where the way back is refused on this site and wp_site_revert says why, in the answer of a swap done, in the two of a swap left unclear and in the head of the instruction of a mark, without a reason of its own, and the refusal without the entrance as a run of plugins or themes, with the instruction of an open mark; 1 with section 2 of part F of the rest (396 before, 397 now): a theme read as not running after its way back, with the way and no switch claimed (F58); 1 with section 2 of part G of the rest (397 before, 398 now): the proof at the target in two whole sentences, one for each version, for the one that took the word old or new (skeptic E1b, C4), besides 2 texts replaced one for one (what is read is whether the unit is active, V4); 1 with the reader of the way back in the review before H (398 before, 399 now): a step whose record does not read back, at the one reader, for the translated text of a journal of a write step that does not read back, which left the language files, besides the text of a run whose record does not read back replaced one for one; 1 with its section 2 (399 before, 400 now): the last sentence of the close of a way back without the pairs (G2), for the translated text, which left the language files, besides 5 texts replaced one for one (the file undo points refused without the name of a product, twice; the theme not active, as V4; the way by hand of way (a) only where the mark is still open; the instruction of a mark without way (a)); 2 with the review of the four questions before H (400 before, 402 now): 3 fewer, the refusals of a binding of a stage, of an entry of its group and of a group of the packages not of their form, whose checks went (the store gives them in their form already), and 5 more for 5 translated texts that vouched for what a backup holds, the half-sentence taken out or bound to the time the backups of the run are kept, which left the language files; 1 with part H of branch 5 (402 before, 403 now): the swap of a unit its stage step found as this site has it, skipped as nothing to swap (G1 of GitHub Codex on #155); 3 with G3 of it (403 before, 406 now): the check of a run reads each unit swapped against the version its swap wrote, the two findings and the sentence that closes a run of the code; 2 with part 2a of the lock for changes (406 before, 408 now): a read or write of its row the database refused, so whether another request holds it could not be told, and the row the call wrote that could not be removed either, with the time it is taken over at (AB_MCP_Change_Lock::failed()); 2 with part 3-1 of it (408 before, 410 now): a step not written because the row of the lock was not the call\'s own when it was to be written (AB_MCP_Sync_Run::lock_lost(), Z5), and a write asked for the own row without the state read (B2); 2 with part 3-3 of it (410 before, 412 now): the state of a run not moved because the row of the lock was not the call\'s own when it was to be written (AB_MCP_Sync_Run::lock_lost() for the run, Z6), and a write asked for the own row without a change of the state (B1), besides the refusal of B2 replaced one for one (it says no UPDATE of the step was sent, C1 on part 3-1); 1 with part 4-1 of it (412 before, 413 now): a swap refused at its entrance because the row of the lock read there was not the call\'s own, never with the reason of a row not of its form (AB_MCP_Sync_Code_Swap::lock_not_own(), Z1); 1 with K1a of it (413 before, 414 now): a call not started because no row of another request holds the lock when its time is read again, its try not confirmed, never busy (AB_MCP_Change_Lock::held_elsewhere(), B1 A15); 2 with K2 of it (414 before, 416 now): the answer of an end of a swap not recorded that asked for the own row of the lock, with the way back and the commands by hand that check inodes and free paths, or the instruction of the mark, never a version at the target (AB_MCP_Sync_Code_Swap::ended(), B1 A4, A5); 4 with part 1 of branch 5b (416 before, 420 now): the refusals of the budgets of the store put through gettext, each with what counts and a way that holds in every case of its count: the open exports of an account, the packages that count toward the limit of the site, the bytes past its limit, and no space booked for a run (AB_MCP_Store_Budget::package_refusal() and book(), A3 to A6); 2 with part 2a of branch 5b (420 before, 422 now): a package this account cannot read, with each reason it can have and the way of a series begun anew without its cursor (AB_MCP_Sync_Export::own(), A7), and the index of a series that could not be read, with no claim that it is gone (AB_MCP_Sync_Export::make()); their old texts left the language files; 3 with part 2b of branch 5b (422 before, 425 now): a package this account cannot read here over this connection, with each reason it can have and the whole way to take it over (AB_MCP_Sync_Import::taken(), A8), and a proposal and a report this site cannot read, with each reason and the way to go on (AB_MCP_Sync_Proposal::unknown(), A9; AB_MCP_Sync_Report::unknown(), A10); their old texts left the language files; part 3a of branch 5b replaced 4 texts one for one (425 still): a tree whose name its group holds already, with a new group for the tree (AB_MCP_Protected_Store::put_tree(), K4h), a file that configures the web server or PHP and a store in the uploads without the proof that PHP below it is not run, each with the way by hand in wp-admin and, for the proof, the way over the host (put_tree() and web_ready(), Ablage Nr. 14), and a mark that could not be read, whose state is not known and which was not closed now (AB_MCP_Protected_Store::close_mark(), B8); 2 with part 3b of branch 5b (425 before, 427 now): no file of the attachments named packed, with each reason it can have and a way for each, without pointing to data no tool gives (AB_MCP_Sync_Export::make_media(), T1-4), and a takeover with no package of that id begun here that can be read, with the whole first call and the way where the manifest has expired (AB_MCP_Sync_Import::held(), T2a-3); their old texts left the language files, and the text of the units named that could not be packed was replaced one for one (AB_MCP_Sync_Export::make_code(), T1-5); 3 with part 3c of branch 5b (427 before, 430 now): a proposal and a report expired, with the way that names the environment they had (AB_MCP_Sync_Proposal::find(), AB_MCP_Sync_Report::find(), T2b-4), and the first sentence of next of a page of a proposal, which says that this answer paired nothing, also after a confirmation from it (AB_MCP_Sync_Proposal::page(), T2b-13); their old texts left the language files; part 4a of branch 5b replaced 2 texts one for one (430 still): a proposal and a report this site cannot read, whose way names an environment that is still good where they had one, and the inventory or the environment made anew where it expired (AB_MCP_Sync_Proposal::unknown(), A9; AB_MCP_Sync_Report::unknown(), A10); 1 with the way back that leaves out a step of a kind this installation does not write (430 before, 431 now): the refusal of a call over steps that names such a step, with its kind, its subtype and the way (AB_MCP_Sync_Revert::left_out()); 2 more with what the way back says of the steps it leaves out (431 before, 433 now): a run whose written steps still to take back are all of kinds this installation does not write (AB_MCP_Sync_Revert::way_back()), and the label of a pair left out on the page (AB_MCP_Transfer_View, the one file added to the places checked below); 1 more with the sentence of the beginning (433 before, 434 now): the sentence of the beginning on the steps the plan left out (AB_MCP_Sync_Revert::begin_locked()); 2 more with the refusal in the preview of a way back whose backups are gone (434 before, 436 now): the plan of a closed run refused where the backups of the run are no longer in the protected store, and the sentence of what was not planned before the error of the reader where the store cannot be read (AB_MCP_Sync_Revert::left_out()); 2 more with the end of a way back that left steps out (436 before, 438 now, T4-9 of branch 4 of the move): the sentence on the steps left out, open, with the way on (AB_MCP_Sync_Engine::left_out_note()), and the sentence of the page for such a way back closed with findings (AB_MCP_Transfer::go_on(), the one file added to the places checked below); 1 more with phase 7 without a writer (438 before, 439 now, T5 of Zweig 7 of the move, V7-4): the sentence on the written objects phase 7 skipped, in the form of their number, its kind, subtype and reference in the result (AB_MCP_Sync_Engine::skipped_note()); the list does not grow without its review.' );
		$mos = array();
		foreach ( self::LOCALES as $locale ) {
			$mos[ $locale ] = self::mo( self::file( $locale, 'mo' ) );
		}
		foreach ( $pending as $key ) {
			self::assertArrayHasKey( $key, $texts, 'A text the code translates: ' . $key );
			self::assertMatchesRegularExpression( '#^includes/(sync/|class-protected-store\.php:|class-store-budget\.php:|class-transfer-view\.php:|class-transfer\.php:|lifecycle/class-update-guard\.php:|lifecycle/class-change-lock\.php:)#', $texts[ $key ], 'Only texts of the takeover wait (its store among them, Z8b branch 3; the page of its way back, branches 1 and 4 of the move): ' . $key );
			foreach ( $mos as $locale => $mo ) {
				self::assertFalse( isset( $mo[ $key ] ) && '' !== str_replace( "\0", '', $mo[ $key ] ), $locale . ' translates it; it leaves the list: ' . $key );
			}
		}
	}

	/** The language of a locale: de for de_CH_informal. */
	private static function language( string $locale ): string {
		return substr( $locale, 0, 2 );
	}

	public function testTheCheckFindsEveryGettextCallAndWhatIsMissing(): void {
		$texts = self::texts_due();
		self::assertGreaterThan( 600, count( $texts ), 'The scan finds the texts.' );
		// Some of every kind of place a person reads: the settings page, the
		// consent screen, the log, a refusal, a tool error, the plugin list.
		foreach ( array(
			'Connect your AI assistant',
			'%1$s wants to connect to %2$s',
			'Allow',
			"status of a tool call in the log\x04denied",
			"date and time format with seconds\x04Y-m-d H:i:s",
			'Unknown tool: %s. No tool of that name is registered on this site; tools/list names the tools this connection can call.',
			'it is not a JSON object',
			'(unknown)',
			"%d element was read without a measured profile (see its note); its fields may be incomplete.\0%d elements were read without a measured profile (see their note); their fields may be incomplete.",
			self::description(),
		) as $key ) {
			self::assertArrayHasKey( $key, $texts );
		}

		// The counter-check: the same check on entries with one missing, one
		// empty, one with a placeholder lost and one with its HTML changed.
		$mo = self::mo( self::file( 'de_DE', 'mo' ) );
		self::assertSame( array(), self::gaps( $texts, $mo ) );
		$broken = $mo;
		unset( $broken['Allow'] );
		$broken['Copied'] = '';
		$broken['%1$s wants to connect to %2$s'] = '%1$s möchte sich verbinden';
		$broken['On approval you are sent to <b>%s</b>. Only continue if you recognise it as the app you are connecting.'] = 'Nach der Zustimmung wirst du zu %s weitergeleitet.';
		$unknown            = 'Unknown tool: %s. No tool of that name is registered on this site; tools/list names the tools this connection can call.';
		$broken[ $unknown ] = $unknown;
		$gaps = implode( "\n", self::gaps( $texts, $broken ) );
		self::assertStringContainsString( 'untranslated (includes/class-oauth.php:', $gaps );
		self::assertStringContainsString( '): Allow', $gaps );
		self::assertStringContainsString( '): Copied', $gaps );
		self::assertStringContainsString( 'placeholders (includes/class-oauth.php:', $gaps );
		self::assertStringContainsString( 'HTML (includes/class-oauth.php:', $gaps );
		self::assertStringContainsString( 'the English text (includes/class-rest-controller.php:', $gaps );
		self::assertCount( 5, self::gaps( $texts, $broken ) );
		// A name German keeps as it is passes.
		self::assertSame( 'Token', $mo['Token'] );
	}

	public function testAnExceptionOfOneLanguageDoesNotHoldForAnother(): void {
		$texts = self::texts_due();
		$fr    = self::mo( self::file( 'fr_FR', 'mo' ) );
		self::assertSame( array(), self::gaps( $texts, $fr, 'fr' ) );
		// German keeps Status, Undo and Export; French back in English is a gap.
		$fr['Status']                          = 'Status';
		$fr["main group of tools\x04Undo"]     = 'Undo';
		$fr["tool group\x04Export"]            = 'Export';
		$gaps = implode( "\n", self::gaps( $texts, $fr, 'fr' ) );
		self::assertStringContainsString( '): Status', $gaps );
		self::assertStringContainsString( "): main group of tools\x04Undo", $gaps );
		self::assertStringContainsString( "): tool group\x04Export", $gaps );
		// Italian writes Widget; Widgets, which French keeps, is a gap there.
		$it            = self::mo( self::file( 'it_IT', 'mo' ) );
		$it['Widgets'] = 'Widgets';
		self::assertStringContainsString( '): Widgets', implode( "\n", self::gaps( $texts, $it, 'it' ) ) );
	}

	/** Language and plural rule of each catalogue, as its header must state them. */
	const HEADERS = array(
		'de_DE'          => 'nplurals=2; plural=(n != 1);',
		'de_DE_formal'   => 'nplurals=2; plural=(n != 1);',
		'de_AT'          => 'nplurals=2; plural=(n != 1);',
		'de_CH'          => 'nplurals=2; plural=(n != 1);',
		'de_CH_informal' => 'nplurals=2; plural=(n != 1);',
		'fr_FR'          => 'nplurals=2; plural=(n > 1);',
		'it_IT'          => 'nplurals=2; plural=(n != 1);',
		'es_ES'          => 'nplurals=2; plural=(n != 1);',
		'pt_PT'          => 'nplurals=2; plural=(n != 1);',
	);

	#[DataProvider( 'locales' )]
	public function testTheHeaderNamesTheLanguageAndItsPluralRule( string $locale ): void {
		self::assertArrayHasKey( $locale, self::HEADERS, 'Every bundled locale has its plural rule here.' );
		$po = (string) file_get_contents( self::file( $locale, 'po' ) );
		// In the .po each header line ends in the two characters \ and n.
		self::assertMatchesRegularExpression( '/^"Language: ' . preg_quote( $locale, '/' ) . '\\\\n"$/m', $po );
		self::assertMatchesRegularExpression( '/^"Plural-Forms: ' . preg_quote( self::HEADERS[ $locale ], '/' ) . '\\\\n"$/m', $po );
		self::assertMatchesRegularExpression( '/^"Content-Type: text\/plain; charset=UTF-8\\\\n"$/m', $po );
		// The compiled file carries the same header (msgfmt copies it).
		$mo = (string) file_get_contents( self::file( $locale, 'mo' ) );
		self::assertStringContainsString( 'Plural-Forms: ' . self::HEADERS[ $locale ], $mo );
	}

	#[DataProvider( 'locales' )]
	public function testThePluginListShowsTheDescriptionTranslated( string $locale ): void {
		$mo = self::mo( self::file( $locale, 'mo' ) );
		self::assertArrayHasKey( self::description(), $mo );
		self::assertStringStartsWith( self::DESCRIPTION_START[ self::language( $locale ) ], $mo[ self::description() ] );
		// An inactive plugin's description is translated from the folder the
		// header names: WordPress loads the domain from there for the list.
		$head = (string) file_get_contents( dirname( __DIR__ ) . '/alphabridge-mcp.php', false, null, 0, 8192 );
		self::assertMatchesRegularExpression( '/^ \* Domain Path: +\/languages$/m', $head );
	}

	/** How the description in the plugin list starts, per language. */
	const DESCRIPTION_START = array(
		'de' => 'Verbindet Claude und andere MCP-Clients',
		'fr' => 'Connectez Claude et d',
		'it' => 'Collega Claude e altri client MCP',
		'es' => 'Conecta Claude y otros clientes MCP',
		'pt' => 'Ligue o Claude e outros clientes MCP',
	);

	/** @return array<string,array{0:string}> */
	public static function locales(): array {
		$out = array();
		foreach ( self::LOCALES as $l ) {
			$out[ $l ] = array( $l );
		}
		return $out;
	}

	#[DataProvider( 'locales' )]
	public function testTheCompiledFileHoldsWhatTheSourceSays( string $locale ): void {
		self::assertFileExists( self::file( $locale, 'po' ) );
		self::assertFileExists( self::file( $locale, 'mo' ) );

		$po = self::po( self::file( $locale, 'po' ) );
		$mo = self::mo( self::file( $locale, 'mo' ) );
		ksort( $po, SORT_STRING );
		ksort( $mo, SORT_STRING );
		self::assertGreaterThan( 20, count( $po ) );
		self::assertSame( $po, $mo, 'Compile the .po again: msgfmt -o alphabridge-mcp-' . $locale . '.mo alphabridge-mcp-' . $locale . '.po' );
	}

	#[DataProvider( 'locales' )]
	public function testEveryEntryIsATextTheCodeTranslates( string $locale ): void {
		$literals = self::literals() + self::kept_for_pro();
		foreach ( array_keys( self::mo( self::file( $locale, 'mo' ) ) ) as $key ) {
			$text = false !== strpos( $key, "\x04" ) ? substr( $key, strpos( $key, "\x04" ) + 1 ) : $key;
			foreach ( explode( "\0", $text ) as $form ) {
				self::assertArrayHasKey( $form, $literals, 'Not in the code (changed or removed?): ' . $form );
			}
		}
	}

	/**
	 * The forms of the texts of the writers that moved to Pro, kept in the
	 * language files of this plugin until Pro has a text domain of its own
	 * (part 10.1 of the move; tests/fixtures/texts-kept-for-pro.php): no
	 * shipped file has them as a literal any more.
	 *
	 * @return array<string,true>
	 */
	private static function kept_for_pro(): array {
		return array_fill_keys( require __DIR__ . '/fixtures/texts-kept-for-pro.php', true );
	}

	#[DataProvider( 'locales' )]
	public function testEveryTextKeptForProIsInTheLanguageFile( string $locale ): void {
		$kept = require __DIR__ . '/fixtures/texts-kept-for-pro.php';
		self::assertSame( array_values( array_unique( $kept ) ), $kept, 'Each form once.' );
		$forms = array();
		foreach ( array_keys( self::mo( self::file( $locale, 'mo' ) ) ) as $key ) {
			$text = false !== strpos( $key, "\x04" ) ? substr( $key, strpos( $key, "\x04" ) + 1 ) : $key;
			foreach ( explode( "\0", $text ) as $form ) {
				$forms[ $form ] = true;
			}
		}
		foreach ( $kept as $form ) {
			self::assertArrayHasKey( $form, $forms, $locale . ' holds every text kept for Pro; one it does not hold leaves the list: ' . $form );
		}
	}

	#[DataProvider( 'locales' )]
	public function testTheTextsOfTheModeAreTranslatedWithTheirPlaceholders( string $locale ): void {
		$mo = self::mo( self::file( $locale, 'mo' ) );
		foreach ( self::REQUIRED as $key ) {
			self::assertArrayHasKey( $key, $mo, $locale . ': ' . $key );
			self::assertNotSame( '', $mo[ $key ] );
			preg_match_all( '/%(\d\$)?[sd]/', $key, $want );
			preg_match_all( '/%(\d\$)?[sd]/', $mo[ $key ], $have );
			self::assertSame( $want[0], $have[0], $locale . ' keeps the placeholders of: ' . $key );
		}
		self::assertSame( array_keys( self::mo( self::file( 'de_DE', 'mo' ) ) ), array_keys( $mo ), 'Every locale translates the same texts.' );
		$language = self::language( $locale );
		if ( 'de' === $language ) {
			self::assertSame( 'Schreibrechte aus (nur lesen)', $mo["site mode\x04Write access off (read only)"] );
			self::assertSame( 'Schreibrechte an (volle Leistung)', $mo["site mode\x04Write access on (full power)"] );
			self::assertSame( 'Schreibrechte für KI-Assistenten', $mo['Write access for AI assistants'] );
			self::assertSame( 'KI-Assistenten verbinden', $mo['Connect your AI assistant'] );
			return;
		}
		foreach ( self::PINNED[ $language ] as $key => $text ) {
			self::assertSame( $text, $mo[ $key ], $locale . ': ' . str_replace( "\x04", ' | ', $key ) );
		}
	}

	/**
	 * Words pinned in the other languages. The main switch is quoted by the
	 * product site (alphabridge-mcp.com) as it is here. The words in the
	 * switch were measured in the browser at its size (15px, bold, uppercase):
	 * beside the knob there is room for about 98px (On) and 102px (Off);
	 * «Disattivato» took 114px and «Desligado» 100px, so every language says
	 * active / inactive, and the boxes beside the switch start with the same
	 * word. Fine-tuning is named by the site and the connection service.
	 */
	const PINNED = array(
		'fr' => array(
			'Write access for AI assistants' => 'Accès en écriture pour les assistants IA',
			"main switch\x04On"              => 'Actif',
			"main switch\x04Off"             => 'Inactif',
			'Fine-tuning'                    => 'Réglage fin',
		),
		'it' => array(
			'Write access for AI assistants' => 'Accesso in scrittura per gli assistenti IA',
			"main switch\x04On"              => 'Attivo',
			"main switch\x04Off"             => 'Inattivo',
			'Fine-tuning'                    => 'Regolazione fine',
		),
		'es' => array(
			'Write access for AI assistants' => 'Acceso de escritura para asistentes de IA',
			"main switch\x04On"              => 'Activo',
			"main switch\x04Off"             => 'Inactivo',
			'Fine-tuning'                    => 'Ajuste fino',
		),
		'pt' => array(
			'Write access for AI assistants' => 'Acesso de escrita para assistentes de IA',
			"main switch\x04On"              => 'Ativo',
			"main switch\x04Off"             => 'Inativo',
			'Fine-tuning'                    => 'Ajuste fino',
		),
	);

	#[DataProvider( 'locales' )]
	public function testTheBoxesBesideTheSwitchStartWithItsWords( string $locale ): void {
		$mo = self::mo( self::file( $locale, 'mo' ) );
		$on  = $mo["main switch\x04On"];
		$off = $mo["main switch\x04Off"];
		foreach ( array( 'On: full power', 'On: full power. Connected AI assistants read and write on this site.' ) as $key ) {
			self::assertStringStartsWith( $on, $mo[ $key ], $locale . ': ' . $key );
		}
		foreach ( array( 'Off: read only' ) as $key ) {
			self::assertStringStartsWith( $off, $mo[ $key ], $locale . ': ' . $key );
		}
	}

	/** The methods of AB_MCP_Admin that draw the fine-tuning. */
	const FINE_METHODS = array( 'main_groups', 'main_description', 'group_label', 'kind_badge', 'tool_note', 'count_badges', 'addon_text', 'reads_also', 'fine_row_html', 'fine_sub_html', 'tool_row_html', 'capabilities_card_html', 'group_status', 'mode_card_html', 'mode_notice_html', 'terms_notice_html', 'notice' );

	/**
	 * Every text those methods translate, keyed like mo(): «context\x04text»
	 * for _x(), the text for the others.
	 *
	 * @return array<int,string>
	 */
	private static function fine_texts(): array {
		$lines = file( dirname( __DIR__ ) . '/includes/class-admin.php' );
		$keys  = array();
		$lit   = "'((?:[^'\\\\]|\\\\.)*)'";
		$unq   = static fn( string $s ): string => stripcslashes( $s );
		foreach ( self::FINE_METHODS as $method ) {
			$m   = new \ReflectionMethod( \AB_MCP_Admin::class, $method );
			$src = implode( '', array_slice( $lines, $m->getStartLine() - 1, $m->getEndLine() - $m->getStartLine() + 1 ) );
			preg_match_all( '/\b_x\(\s*' . $lit . '\s*,\s*' . $lit . '/', $src, $x, PREG_SET_ORDER );
			foreach ( $x as $hit ) {
				$keys[] = $unq( $hit[2] ) . "\x04" . $unq( $hit[1] );
			}
			preg_match_all( '/\b(?:esc_html__|esc_attr__|__)\(\s*' . $lit . '/', $src, $plain, PREG_SET_ORDER );
			foreach ( $plain as $hit ) {
				$keys[] = $unq( $hit[1] );
			}
		}
		return array_values( array_unique( $keys ) );
	}

	#[DataProvider( 'locales' )]
	public function testEveryTextOfTheFineTuningIsTranslated( string $locale ): void {
		$texts = self::fine_texts();
		self::assertGreaterThan( 50, count( $texts ), 'The scan finds the texts.' );
		self::assertContains( "tool badge\x04Reads", $texts );
		self::assertContains( 'Save changes', $texts );
		self::assertContains( 'They also read user accounts.', $texts, 'What the box «Off: read only» adds.' );

		$mo = self::mo( self::file( $locale, 'mo' ) );
		foreach ( $texts as $key ) {
			self::assertArrayHasKey( $key, $mo, $locale . ' translates: ' . str_replace( "\x04", ' | ', $key ) );
			self::assertNotSame( '', $mo[ $key ] );
			preg_match_all( '/%(\d\$)?[sd]/', $key, $want );
			preg_match_all( '/%(\d\$)?[sd]/', $mo[ $key ], $have );
			self::assertSame( $want[0], $have[0], $locale . ' keeps the placeholders of: ' . $key );
		}
		if ( 'de' !== self::language( $locale ) ) {
			return;
		}
		self::assertSame( 'Lesend', $mo["tool badge\x04Reads"] );
		self::assertSame( 'Schreibend', $mo["tool badge\x04Writes"] );
		self::assertSame( '%d lesend', $mo["tool badge with a number\x04%d read"] );
		self::assertSame( '%d schreibend', $mo["tool badge with a number\x04%d write"] );
		self::assertSame( 'erst mit Schreibrechten', $mo["tool note\x04only with write access"] );
		self::assertSame( 'löscht', $mo["tool note\x04deletes"] );
		self::assertSame( 'Fähigkeiten anderer Plugins', $mo["main group of tools\x04Abilities of other plugins"] );
		self::assertSame( 'Inhalte', $mo["main group of tools\x04Content"] );
		self::assertSame( 'Datenbank & Betrieb', $mo["main group of tools\x04Database & operations"] );
		self::assertSame( 'Änderungen speichern', $mo['Save changes'] );
		self::assertSame( 'Feineinstellung', $mo['Fine-tuning'] );
		// The lead names the tools, not «Sie», which in the Sie files reads as
		// the reader; and «bei eingeschalteten Schreibrechten», as «laufen … an»
		// reads as «anlaufen».
		$lead = $mo['Every tool is on until you switch it off here. No AI assistant sees a switched-off tool. Writing tools run only with write access on, and so do the reading ones noted “only with write access”: they read code, files, the database or logs.'];
		self::assertStringContainsString( 'Schreibende Werkzeuge laufen nur bei eingeschalteten Schreibrechten', $lead );
		self::assertStringContainsString( ': Diese Werkzeuge lesen Code, Dateien, die Datenbank oder Protokolle.', $lead );
	}

	#[DataProvider( 'locales' )]
	public function testEveryShortNameOfAToolIsTranslated( string $locale ): void {
		$mo    = self::mo( self::file( $locale, 'mo' ) );
		$names = \AB_MCP_Tool_Labels::all();
		self::assertCount( 155, $names, 'Every tool of the core, of Pro and of its Agency plan (wp_find_media new in 4.12.0, wp_set_preview_protection and wp_staging_status in 4.15.0, wp_change_site_address of Pro in 4.17.0, wp_site_export, wp_site_export_chunk, wp_site_import_chunk, wp_site_pairs, wp_site_diff, wp_site_push and wp_site_revert in Z8).' );
		foreach ( $names as $tool => $label ) {
			self::assertArrayHasKey( "tool label\x04" . $label, $mo, $locale . ': ' . $tool );
			self::assertNotSame( '', $mo[ "tool label\x04" . $label ] );
		}
		if ( 'de' !== self::language( $locale ) ) {
			return;
		}
		$ss = 0 === strpos( $locale, 'de_CH' );
		// The names of the approved draft of the fine-tuning.
		self::assertSame( 'Snippets auflisten', $mo["tool label\x04List snippets"] );
		self::assertSame( 'Ein Snippet lesen', $mo["tool label\x04Read a snippet"] );
		self::assertSame( 'Snippet anlegen oder ändern', $mo["tool label\x04Create or change a snippet"] );
		self::assertSame( 'Snippet ein- oder ausschalten', $mo["tool label\x04Switch a snippet on or off"] );
		self::assertSame( 'Snippet löschen', $mo["tool label\x04Delete a snippet"] );
		self::assertSame( 'Fähigkeiten auflisten', $mo["tool label\x04List abilities"] );
		self::assertSame( 'Eine Fähigkeit ausführen', $mo["tool label\x04Run an ability"] );
		self::assertSame( $ss ? 'Grossen Upload beginnen' : 'Großen Upload beginnen', $mo["tool label\x04Start a large upload"] );
	}

	#[DataProvider( 'locales' )]
	public function testTheRefusalsForTheRoleReadInOneLanguage( string $locale ): void {
		// A refusal of a tool for the account's role is the tool's sentences,
		// the steps, the link and the handover: on a German site all German.
		$mo      = self::mo( self::file( $locale, 'mo' ) );
		$sources = '';
		foreach ( array_merge( glob( dirname( __DIR__ ) . '/includes/*.php' ), glob( dirname( __DIR__ ) . '/includes/*/*.php' ) ) as $file ) {
			$sources .= (string) file_get_contents( $file );
		}
		preg_match_all( "/role_refusal\\(\\s*__\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/", $sources, $m );
		preg_match_all( "/(?:\\?|:) __\\( '(You cannot publish[^']*)'/", $sources, $publish );
		$texts = array_unique( array_merge( array_map( 'stripcslashes', $m[1] ), $publish[1] ) );
		self::assertGreaterThan( 20, count( $texts ), 'The scan finds them.' );
		foreach ( $texts as $text ) {
			self::assertArrayHasKey( $text, $mo, $locale . ': ' . $text );
		}
		self::assertArrayHasKey( \AB_MCP_Guidance::handover(), $mo );
		self::assertArrayHasKey( 'Direct link: %s', $mo );
	}

	public function testTheTextsInTheCodeAreTheOnesTranslated(): void {
		$mo = self::mo( self::file( 'de_DE', 'mo' ) );
		foreach ( array( AB_MCP_Site_Mode::consent_text(), AB_MCP_Site_Mode::way_text(), \AB_MCP_Guidance::handover() ) as $text ) {
			self::assertArrayHasKey( $text, $mo );
		}
		// The notice and the boxes are declarations: never from a translation file.
		foreach ( array( AB_MCP_Site_Mode::notice_text(), AB_MCP_Site_Mode::checkbox_text(), AB_MCP_Site_Mode::terms_text() ) as $text ) {
			foreach ( self::LOCALES as $locale ) {
				self::assertArrayNotHasKey( $text, self::mo( self::file( $locale, 'mo' ) ), $locale );
			}
		}
	}

	/** @return array<string,array{0:string,1:string}> */
	public static function swiss(): array {
		return array(
			'de_CH follows de_DE_formal'   => array( 'de_CH', 'de_DE_formal' ),
			'de_CH_informal follows de_DE' => array( 'de_CH_informal', 'de_DE' ),
		);
	}

	#[DataProvider( 'swiss' )]
	public function testSwissGermanWritesSsAndGuillemets( string $swiss, string $german ): void {
		$ch = self::mo( self::file( $swiss, 'mo' ) );
		$de = self::mo( self::file( $german, 'mo' ) );
		foreach ( $ch as $key => $text ) {
			self::assertStringNotContainsString( 'ß', $text, $swiss );
			self::assertStringNotContainsString( '„', $text, $swiss );
			self::assertSame( strtr( $de[ $key ], array( 'ß' => 'ss', '„' => '«', '“' => '»' ) ), $text, $swiss . ' says what ' . $german . ' says: ' . $key );
		}
		self::assertStringContainsString( '«%s»', $ch['Write access is off on this site, so the tool "%s" did not run: it changes the site, and with write access off AI assistants only read.'] );
		self::assertStringContainsString( 'Grosse Uploads in Teilen', $ch["tool group\x04Large uploads in parts"] );
	}

	/** @return array<string,array{0:string,1:bool}> */
	public static function address(): array {
		return array(
			'de_DE'          => array( 'de_DE', false ),
			'de_AT'          => array( 'de_AT', false ),
			'de_CH_informal' => array( 'de_CH_informal', false ),
			'de_DE_formal'   => array( 'de_DE_formal', true ),
			'de_CH'          => array( 'de_CH', true ),
		);
	}

	/**
	 * Where «Sie» after a colon starts a sentence about the assistants
	 * («they»), not the reader: in the approved wording of the notice.
	 */
	const THEY = array( ': Sie können Inhalte' );

	/** A du form, also at the start of a sentence («Du kannst», «Deine»). */
	const DU = '/\b(du|dein\w*|dich|dir)\b/iu';

	/** A Sie form; lowercase «sie» and «ihr» are «they» and «her». */
	const SIE = '/\b(Sie|Ihr\w*|Ihnen)\b/u';

	#[DataProvider( 'address' )]
	public function testFormalLocalesSaySieTheOthersDu( string $locale, bool $formal ): void {
		// The notice comes from the code (ConsentWordingTest) in the same
		// address as the bundled file of the locale.
		$GLOBALS['ab_test_locale'] = $locale;
		$notice                    = AB_MCP_Site_Mode::notice_text();

		self::assertStringContainsString( $formal ? 'Sie schalten das auf eigenes Risiko ein.' : 'Du schaltest das auf eigenes Risiko ein.', $notice );
		self::assertStringContainsString( $formal ? 'Ein aktuelles Backup gibt Ihnen Sicherheit.' : 'Ein aktuelles Backup gibt dir Sicherheit.', $notice, 'The wording Thomas approved for version 2 stays.' );
		self::assertDoesNotMatchRegularExpression( $formal ? self::DU : self::SIE, str_replace( self::THEY, '', $notice ), $locale );
		foreach ( self::mo( self::file( $locale, 'mo' ) ) as $text ) {
			$text = str_replace( self::THEY, '', $text );
			self::assertDoesNotMatchRegularExpression( $formal ? self::DU : self::SIE, $text, $locale );
		}
	}

	public function testTheAddressCheckFindsEveryForm(): void {
		foreach ( array( 'Kopiert. Du kannst es einfügen.', 'Deine Verbindungen', 'Dein Undo-Zeitraum', 'Frag dich, ob', 'gibt dir Sicherheit' ) as $du ) {
			self::assertMatchesRegularExpression( self::DU, $du );
		}
		foreach ( array( 'Ihre Verbindungen', 'Geben Sie das weiter', 'gibt Ihnen Sicherheit' ) as $sie ) {
			self::assertMatchesRegularExpression( self::SIE, $sie );
		}
		// What is no address: «they» and the names in code.
		foreach ( array( 'Diese Werkzeuge lesen Code', 'WP_LANG_DIR', 'Dienst', 'Dirigent' ) as $none ) {
			self::assertDoesNotMatchRegularExpression( self::DU, $none );
		}
		self::assertDoesNotMatchRegularExpression( self::SIE, 'die Werkzeuge, die sie lesen, und ihre Felder' );
	}

	/**
	 * The address of the other languages, as their WordPress uses it: French
	 * vous, Italian tu, Spanish tú, Portuguese (Portugal) the polite third
	 * person. Each line: the form that must not appear, the form that shows
	 * the check reads that language at all.
	 *
	 * @return array<string,array{0:string,1:string,2:string}>
	 */
	public static function addressOfTheOtherLanguages(): array {
		return array(
			'fr_FR' => array( 'fr_FR', '/\b(tu|toi|ton|ta|tes|tien|tienne)\b/iu', '/\bvous\b/iu' ),
			'it_IT' => array( 'it_IT', '/\b(Lei|Suo|Sua|Suoi|Sue)\b/u', '/\b(tu|tuo|tua|tuoi|tue|ti)\b/iu' ),
			'es_ES' => array( 'es_ES', '/\b(usted|ustedes)\b/iu', '/\b(tu|tus|te|ti)\b/iu' ),
			'pt_PT' => array( 'pt_PT', '/\b(tu|teu|tua|teus|tuas|você|vocês|contigo)\b/iu', '/\b(o seu|a sua|os seus|as suas)\b/iu' ),
		);
	}

	#[DataProvider( 'addressOfTheOtherLanguages' )]
	public function testTheOtherLanguagesAddressTheReaderAsTheirWordPressDoes( string $locale, string $wrong, string $right ): void {
		$right_found = 0;
		foreach ( self::mo( self::file( $locale, 'mo' ) ) as $key => $text ) {
			foreach ( explode( "\0", $text ) as $form ) {
				self::assertDoesNotMatchRegularExpression( $wrong, $form, $locale . ': ' . str_replace( "\x04", ' | ', $key ) );
				$right_found += preg_match( $right, $form );
			}
		}
		self::assertGreaterThan( 15, $right_found, $locale . ': the check finds the address it expects' );
		// The check finds the wrong form.
		self::assertMatchesRegularExpression( $wrong, 'fr_FR' === $locale ? 'Choisis ton site' : ( 'it_IT' === $locale ? 'Lei può scegliere' : ( 'es_ES' === $locale ? 'Usted puede elegir' : 'Tu podes escolher' ) ) );
	}

	public function testAustrianGermanReadsLikeGermanGerman(): void {
		$at = self::mo( self::file( 'de_AT', 'mo' ) );
		$de = self::mo( self::file( 'de_DE', 'mo' ) );
		ksort( $at, SORT_STRING );
		ksort( $de, SORT_STRING );
		self::assertSame( $de, $at );
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function testTheLanguagePackIsAskedForBeforeTheBundledFileIsAdded(): void {
		require_once dirname( __DIR__ ) . '/includes/class-plugin.php';
		$GLOBALS['ab_test_locale'] = 'de_CH';

		self::assertTrue( \AB_MCP_Plugin::load_bundled_translations() );
		self::assertSame(
			array(
				array( 'pack', 'alphabridge-mcp' ),
				array( 'file', 'alphabridge-mcp', AB_MCP_DIR . 'languages/alphabridge-mcp-de_CH.mo', 'de_CH' ),
			),
			$GLOBALS['ab_test_i18n']
		);

		// switch_to_locale(): change_locale passes the new locale.
		$GLOBALS['ab_test_i18n'] = array();
		self::assertTrue( \AB_MCP_Plugin::load_bundled_translations( 'de_AT' ) );
		self::assertSame( AB_MCP_DIR . 'languages/alphabridge-mcp-de_AT.mo', $GLOBALS['ab_test_i18n'][1][2] );

		// Nothing bundled for this language: nothing is loaded, the pack decides.
		$GLOBALS['ab_test_i18n']   = array();
		$GLOBALS['ab_test_locale'] = 'nl_NL';
		self::assertFalse( \AB_MCP_Plugin::load_bundled_translations() );
		self::assertSame( array(), $GLOBALS['ab_test_i18n'] );
	}

	/**
	 * A locale without a file of its own reads the main file of its language;
	 * a locale with its own file reads that one, and a string that is no
	 * locale reads nothing (it goes into a path).
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function fallbacks(): array {
		return array(
			'own file, French'           => array( 'fr_FR', 'fr_FR' ),
			'Canadian French'            => array( 'fr_CA', 'fr_FR' ),
			'Belgian French'             => array( 'fr_BE', 'fr_FR' ),
			'own file, Italian'          => array( 'it_IT', 'it_IT' ),
			'own file, Spanish'          => array( 'es_ES', 'es_ES' ),
			'Mexican Spanish'            => array( 'es_MX', 'es_ES' ),
			'own file, Portuguese'       => array( 'pt_PT', 'pt_PT' ),
			'Portuguese, new spelling'   => array( 'pt_PT_ao90', 'pt_PT' ),
			'Brazilian Portuguese'       => array( 'pt_BR', 'pt_PT' ),
			'own file, Swiss German'     => array( 'de_CH_informal', 'de_CH_informal' ),
			'German without its own'     => array( 'de_LU', 'de_DE' ),
			'language code only'         => array( 'fr', 'fr_FR' ),
			'no bundled language'        => array( 'nl_NL', '' ),
			'no locale: a path'          => array( '../fr_FR', '' ),
			'no locale: capital letters' => array( 'FR_fr', '' ),
			'no locale: line feed'       => array( "fr_FR\n", '' ),
			'no locale: CR LF'           => array( "fr_FR\r\n", '' ),
			'no locale: NUL'             => array( "fr\0FR", '' ),
		);
	}

	#[DataProvider( 'fallbacks' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function testALocaleWithoutItsOwnFileReadsTheMainFileOfItsLanguage( string $locale, string $expected ): void {
		require_once dirname( __DIR__ ) . '/includes/class-plugin.php';
		$GLOBALS['ab_test_i18n'] = array();

		$loaded = \AB_MCP_Plugin::load_bundled_translations( $locale );

		if ( '' === $expected ) {
			self::assertFalse( $loaded );
			self::assertSame( array(), $GLOBALS['ab_test_i18n'] );
			return;
		}
		self::assertTrue( $loaded );
		self::assertSame(
			array(
				array( 'pack', 'alphabridge-mcp' ),
				array( 'file', 'alphabridge-mcp', AB_MCP_DIR . 'languages/alphabridge-mcp-' . $expected . '.mo', $locale ),
			),
			$GLOBALS['ab_test_i18n']
		);
	}

	public function testThePluginLoadsThemAndAgainAfterASwitchOfLocale(): void {
		$source = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-plugin.php' );

		self::assertStringContainsString( 'self::load_bundled_translations();', $source );
		self::assertStringContainsString( "add_action( 'change_locale', array( __CLASS__, 'load_bundled_translations' ) );", $source );
	}
}
