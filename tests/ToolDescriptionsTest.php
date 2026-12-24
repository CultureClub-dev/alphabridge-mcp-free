<?php
/**
 * What the tool definitions say to an AI client.
 *
 * Directories grade every tool by its description and parameter texts
 * (Glama's Tool Definition Quality Score, 23.10.2026: "Update a term." with
 * six bare parameters scored 1.8 of 5). Anthropic's directory rules add a
 * second condition: a description states what a tool does, it does not give
 * the model orders. A neighbouring tool may be named as a plain statement
 * ("wp_get_comment returns one comment"), not as a command ("Read it with
 * wp_get_comment").
 *
 * These are structural smoke tests: every parameter carries a description,
 * no description is little more than the tool's name, no text reads as an
 * order to the model, and the one enum agrees with its handler. Whether a
 * sentence is true is checked by reading the handler, not here.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Tool_Registry;
use AB_MCP_Tools_Taxonomy_Comments;
use PHPUnit\Framework\TestCase;

// The constants T11-P1-2 and T11-P1-3 compare the texts with.
require_once __DIR__ . '/../includes/sync/class-sync-unit-proposal.php';
require_once __DIR__ . '/../includes/sync/class-sync-run.php';
require_once __DIR__ . '/../includes/sync/class-sync-push.php';

final class ToolDescriptionsTest extends TestCase {

	/**
	 * Orders to the model: a fixed phrase, or a sentence that opens with a
	 * verb in the imperative and sends the model to a tool ("Read such pages
	 * with wp_get_builder_layout", "Use wp_x instead").
	 */
	private const ORDERS = array(
		'/\b(you must|you should|always call|never call|first call|call wp_[a-z_]+ first|use this instead|instead of this tool)\b/i',
		'/(?:^|[.;:!?]\s+)(?:Read|Use|Call|Run|Try|Check|Look|Fetch|Get|List|Pass|Send|See)\b[^.;:]*?\b(?:with|via|using|through)\s+wp_[a-z_]+/',
		'/(?:^|[.;:!?]\s+)(?:Use|Call|Run|Try|See)\s+wp_[a-z_]+/',
	);

	/**
	 * Orders in a parameter description: "Omit to keep it", or a sentence
	 * opening with a verb in the imperative ("Pass the id", "Leave it out").
	 * A parameter is described by what it is and what happens with it:
	 * "When omitted, it stays as it is", "Default 20".
	 */
	private const PARAMETER_ORDERS = array(
		'/\bomit\b/i',
		'/(?:^|[.;:!?]\s+)(?:Pass|Use|Call|Set|Send|Leave|Provide|Specify|Give|Include|Return|Cut|List|Enter|Choose|Add|Make|Read|Get|Put|Supply|Avoid|Do|Don\'t|Never|Always|Try|Check|See)\s/',
	);

	protected function setUp(): void {
		ab_test_reset();
	}

	/** The edition Pro, with which an assistant runs a takeover itself (the texts of before; «KI nur mit Pro»). */
	private static function pro(): void {
		add_filter( 'ab_mcp_site_edition', static fn(): string => 'pro' );
	}

	/**
	 * T9 of «KI nur mit Pro» (the texts, N6 and the confirmation by Codex).
	 * Prüft: in Free the descriptions of wp_site_push and wp_site_revert
	 * name the takeover and the new way back of the person on the page
	 * AlphaBridge → Staging and no preview, token or run of an assistant:
	 * wp_site_push shows (status) and closes (abort), plan, next and step
	 * answer with the way of the person; all and the parameters of the
	 * preview say that action=plan makes no token; wp_site_revert goes on
	 * with a way back begun and leads an interrupted one on without steps;
	 * wp_site_diff names the takeover of the person, not wp_site_push. With
	 * Pro the texts of before. No price and no word of an edition by name in
	 * wp_site_push.
	 * Sonst (Rot): the description sends the assistant to action=plan with a
	 * token that is refused in Free.
	 */
	public function testT9InFreeTheTextsOfTheTakeoverNameTheWayOfThePerson(): void {
		$free   = $this->tools();
		$push   = $free['wp_site_push'];
		$revert = $free['wp_site_revert'];
		self::assertStringStartsWith( 'On the production site: in this edition the person puts the staging state live on the page AlphaBridge → Staging («Put this state live», then «Yes, put live») and takes the last click back there («Undo»); every write has a backup, a journal and a check. This tool shows a run', $push['description'] );
		self::assertStringContainsString( 'action=plan, next and step write nothing and answer with the way of the person', $push['description'] );
		self::assertStringContainsString( 'status and abort run at once; plan, next and step change nothing in this edition.', $push['description'] );
		self::assertStringNotContainsString( 'confirm_token', $push['description'] );
		self::assertStringNotContainsString( 'it makes the run', $push['description'] );
		self::assertSame( 'status: show a run; abort: close an open run; plan, next, step: answered with the way of the person.', $push['inputSchema']['properties']['action']['description'] );
		foreach ( array( 'all', 'steps_from', 'steps_plan' ) as $prop ) {
			self::assertMatchesRegularExpression( '/in this edition action=plan (?:writes nothing, )?makes no preview and no token/', $push['inputSchema']['properties'][ $prop ]['description'], $prop );
		}
		self::assertDoesNotMatchRegularExpression( '/\bPro\b|Agency|licen[cs]e|price|https?:/', $push['description'] );
		self::assertStringStartsWith( 'On the production site: go on with a way back that has begun (action=next, to its end), lead an interrupted way back on (action=plan with its run_id and without steps', $revert['description'] );
		self::assertStringContainsString( 'a new way back is taken by the person on the page AlphaBridge → Staging («Take this pair back»', $revert['description'] );
		self::assertStringContainsString( 'action=next takes one pair back under the lock of AlphaBridge', $revert['description'], 'The rest stays.' );
		self::assertStringContainsString( 'for an interrupted way back that is led on', $revert['description'] );
		self::assertStringContainsString( 'an interrupted way back is led on without steps', $revert['inputSchema']['properties']['steps']['description'] );
		self::assertStringContainsString( 'a new way back is answered with the way of the person', $revert['inputSchema']['properties']['action']['description'] );
		self::assertStringNotContainsString( 'wp_site_push names such an entry', $free['wp_site_diff']['description'] );
		self::assertStringContainsString( 'the takeover of the person on the page AlphaBridge → Staging names such an entry as locked', $free['wp_site_diff']['description'] );

		self::pro();
		$pro = $this->tools();
		self::assertStringStartsWith( 'On the production site: write objects of a report (wp_site_diff)', $pro['wp_site_push']['description'] );
		self::assertStringContainsString( 'with the token it makes the run and answers with its run_id', $pro['wp_site_push']['description'] );
		self::assertStringStartsWith( 'On the production site: take back what a run of wp_site_push wrote', $pro['wp_site_revert']['description'] );
		self::assertStringContainsString( 'wp_site_push names such an entry as locked', $pro['wp_site_diff']['description'] );
	}

	/**
	 * Every tool this plugin registers, with its definition.
	 *
	 * @return array<string,array>
	 */
	private function tools(): array {
		foreach ( glob( dirname( __DIR__ ) . '/includes/tools/class-tools-*.php' ) as $file ) {
			require_once $file;
		}
		$r = new AB_MCP_Tool_Registry();
		foreach ( get_declared_classes() as $class ) {
			if ( 0 === strpos( $class, 'AB_MCP_Tools_' ) && 'AB_MCP_Tools_Base' !== $class && method_exists( $class, 'register' ) ) {
				$class::register( $r );
			}
		}
		return $r->all();
	}

	/**
	 * The description and every parameter description of a tool.
	 *
	 * @param array $def Tool definition.
	 * @return string[]
	 */
	private function texts( array $def ): array {
		$texts = array( (string) $def['description'] );
		foreach ( (array) ( $def['inputSchema']['properties'] ?? array() ) as $prop ) {
			$texts[] = (string) ( $prop['description'] ?? '' );
		}
		return $texts;
	}

	public function testThereAreToolsToCheck(): void {
		self::assertGreaterThan( 30, count( $this->tools() ) );
	}

	public function testNoDescriptionIsLittleMoreThanTheName(): void {
		// "Update a term." restates wp_update_term: after the words of the
		// name and a few small ones, nothing is left. A dozen further words is
		// a floor, not a measure of quality.
		$small = array( 'a', 'an', 'the', 'of', 'to', 'in', 'on', 'for', 'and', 'or', 'by', 'with', 'one', 'single' );
		foreach ( $this->tools() as $name => $def ) {
			$skip  = array_merge( $small, explode( '_', (string) $name ) );
			$words = preg_split( '/[^a-z0-9]+/', strtolower( (string) $def['description'] ), -1, PREG_SPLIT_NO_EMPTY );
			$rest  = array_filter(
				$words,
				static function ( $w ) use ( $skip ) {
					return ! in_array( $w, $skip, true ) && ! in_array( rtrim( $w, 's' ), $skip, true );
				}
			);
			self::assertGreaterThanOrEqual( 12, count( $rest ), $name . ': the description says little beyond the name' );
		}
	}

	public function testEveryParameterIsDescribed(): void {
		foreach ( $this->tools() as $name => $def ) {
			$props = (array) ( $def['inputSchema']['properties'] ?? array() );
			foreach ( $props as $key => $prop ) {
				self::assertNotSame( '', trim( (string) ( $prop['description'] ?? '' ) ), $name . '.' . $key . ' has no description' );
			}
		}
	}

	public function testNoDescriptionGivesTheModelOrders(): void {
		foreach ( $this->tools() as $name => $def ) {
			foreach ( $this->texts( $def ) as $text ) {
				foreach ( self::ORDERS as $pattern ) {
					self::assertDoesNotMatchRegularExpression( $pattern, $text, $name );
				}
			}
		}
	}

	public function testNoParameterDescriptionGivesOrders(): void {
		foreach ( $this->tools() as $name => $def ) {
			foreach ( (array) ( $def['inputSchema']['properties'] ?? array() ) as $key => $prop ) {
				foreach ( self::PARAMETER_ORDERS as $pattern ) {
					self::assertDoesNotMatchRegularExpression( $pattern, (string) ( $prop['description'] ?? '' ), $name . '.' . $key );
				}
			}
		}
	}

	public function testTheParameterPatternsCatchWhatTheyAreFor(): void {
		$caught = static function ( string $text ): bool {
			foreach ( self::PARAMETER_ORDERS as $pattern ) {
				if ( preg_match( $pattern, $text ) ) {
					return true;
				}
			}
			return false;
		};
		self::assertTrue( $caught( 'New title. Omit to keep it.' ) );
		self::assertTrue( $caught( 'Pass the post id.' ) );
		self::assertTrue( $caught( 'Post id. Leave it out for all posts.' ) );
		self::assertTrue( $caught( 'Include post meta. Default true.' ) );
		self::assertFalse( $caught( 'New title. When omitted, it stays as it is.' ) );
		self::assertFalse( $caught( 'true includes the public custom fields. Default true.' ) );
		self::assertFalse( $caught( 'Listed per page, 1–100. Default 20.' ) );
		self::assertFalse( $caught( 'Only entries by this author user id.' ) );
	}

	public function testTheOrderPatternsCatchWhatTheyAreFor(): void {
		$caught = static function ( string $text ): bool {
			foreach ( self::ORDERS as $pattern ) {
				if ( preg_match( $pattern, $text ) ) {
					return true;
				}
			}
			return false;
		};
		self::assertTrue( $caught( 'Update a post. Read such pages with wp_get_builder_layout.' ) );
		self::assertTrue( $caught( 'Use wp_delete_media instead.' ) );
		self::assertTrue( $caught( 'You must call wp_site_info first.' ) );
		self::assertFalse( $caught( 'Update a post. wp_get_builder_layout returns the outline of such pages.' ) );
		self::assertFalse( $caught( 'Files are deleted with wp_delete_media.' ) );
		self::assertFalse( $caught( 'Read-only; wp_get_term returns one term.' ) );
	}

	/**
	 * T9.5-2 (BA9 9.5a). Prüft: without a plugin that registers a packer of
	 * code, the purposes in the schemas of wp_site_export and
	 * wp_site_import_chunk are inventory, env, objects and media, and no text
	 * of these two tools nor packages of wp_site_push names code or plugins and
	 * themes; the description of wp_site_push names no kind without a writer
	 * of this plugin alone (terms, menus, widgets, the Additional CSS,
	 * options, the core types of the block themes). With a plugin hooked at
	 * ab_mcp_sync_packers, code is offered as before.
	 * Sonst: the assistant offers an export Free refuses, hides one Free makes,
	 * or reads that a run of Free writes kinds it does not write.
	 */
	public function testT952ThePackagesOfferWhatThisSiteMakesAndAPushNamesOnlyKindsWithAWriter(): void {
		$tools = $this->tools();
		foreach ( array( 'wp_site_export', 'wp_site_import_chunk' ) as $name ) {
			self::assertSame( array( 'inventory', 'env', 'objects', 'media' ), $tools[ $name ]['inputSchema']['properties']['purpose']['enum'], $name );
			self::assertDoesNotMatchRegularExpression( '/\bcode\b|plugins and themes/', implode( ' ', $this->texts( $tools[ $name ] ) ), $name );
		}
		self::assertDoesNotMatchRegularExpression( '/\bcode\b|plugins and themes/', $tools['wp_site_push']['inputSchema']['properties']['packages']['description'] );
		self::assertDoesNotMatchRegularExpression( '/nav_menu|\bmenus\b|\bwidgets?\b|custom_css|\bCSS\b|\boptions\b|wp_template|block themes|\bterms, and\b/', $tools['wp_site_push']['description'] );
		add_action( 'ab_mcp_sync_packers', static fn() => null );
		$with = $this->tools();
		self::assertSame( \AB_MCP_Tools_Staging::EXPORT_PURPOSES, $with['wp_site_import_chunk']['inputSchema']['properties']['purpose']['enum'] );
		self::assertStringContainsString( 'With purpose=code, report_hash and refs', $with['wp_site_export']['description'] );
	}

	/**
	 * Z8b branch 9, the round over the branch. Prüft: the description of
	 * wp_site_push no longer says without exception that no file is ever
	 * overwritten; it names the file of an attachment the replacer of media
	 * files replaces (in Free since U1; no edition in the text, SyncRunTest),
	 * with a backup and a way back, and where the preview names it; and
	 * (Z8b limit 9) the old size of an image no row names, which goes into
	 * the backup (retires), and the one that stays (stays).
	 * Sonst: the assistant promises that a run never writes a file over, while
	 * the replacer replaces one, or never deletes one, while an old size goes.
	 */
	public function testThePushNamesTheMediaFileTheReplacerReplaces(): void {
		self::pro();
		$push = $this->tools()['wp_site_push']['description'];
		self::assertStringNotContainsString( 'also not one the run laid, and the files', $push );
		self::assertStringContainsString( 'except a file the attachment here names already that the replacer of media files replaces, with a backup and a way back (the preview names it in replaces of the object)', $push );
		self::assertStringContainsString( 'which goes into the backup of its step and comes back on the way back where its place is empty (the preview names it in retires of the object; one still named, or not ruled out in time, stays where it is and is named in stays)', $push );
		self::assertStringNotContainsString( 'Nothing is deleted', $push );
	}

	/**
	 * Z8b branch 10, P1. Prüft: the description of wp_staging_status names
	 * transfer.store (the store as recorded, not checked anew) and
	 * transfer.code (the open swaps of code, or unknown with the way), and
	 * no edition.
	 * Sonst: the assistant does not know where to read an open swap, or reads
	 * an edition in a tool of Free.
	 */
	public function testTheStatusNamesTheStoreAsRecordedAndTheOpenSwapsOfCode(): void {
		$status = $this->tools()['wp_staging_status']['description'];
		self::assertStringContainsString( 'transfer.store is the protected store as its record holds it, not checked anew', $status );
		self::assertStringContainsString( 'transfer.code names each open swap with its unit, run, step, target, where its old version is, its instruction and the way back', $status );
		self::assertDoesNotMatchRegularExpression( '/\bPro\b|Agency|licen[cs]e/', $status );
	}

	/**
	 * T11-P1-2 (Z8b branch 11, P1a). Prüft: wp_site_diff no longer says that
	 * nothing of the environment is taken over nor that Z8b brings files and
	 * code, names the units read whole and AlphaBridge itself unhashed, and
	 * names both limits of how long a report is kept (a day at most, ended
	 * earlier by its packages; replaced by a new report of the connection);
	 * the kinds the list of wp_site_pairs filters by hold every kind a
	 * proposal pairs.
	 * Sonst: the assistant tells the person that plugins and themes are not
	 * compared, or looks for a report a new one replaced.
	 */
	public function testT11P12TheReportSaysWhatItComparesAndHowLongItIsKept(): void {
		$tools = $this->tools();
		$diff  = $tools['wp_site_diff']['description'];
		self::assertStringNotContainsString( 'Nothing of the environment is taken over', $diff );
		self::assertStringNotContainsString( 'Z8b for files and code', $diff );
		self::assertStringContainsString( 'each is read whole, every file by its path, size and SHA-256, except AlphaBridge itself, shown by its version only, not hashed', $diff );
		self::assertStringContainsString( 'at most a day and ends earlier with the earliest end of its packages', $diff );
		self::assertStringContainsString( 'a new report of the same connection replaces it', $diff );
		self::assertStringContainsString( 'Each lock names its stage', $diff );
		self::assertStringContainsString( 'must-use file or folder, language file, font file and file of the uploads at their top level or in a year folder outside the file lists of attachments read whole', $tools['wp_site_export']['description'] );
		$kinds = $tools['wp_site_pairs']['inputSchema']['properties']['kind']['description'];
		foreach ( \AB_MCP_Sync_Unit_Proposal::KINDS as $kind ) {
			self::assertMatchesRegularExpression( '/[ (]' . preg_quote( $kind, '/' ) . '[,)]/', $kinds, $kind );
		}
	}

	/**
	 * T11-P1-1 (Z8b branch 11, P1b; both cases as T9.5-2). Prüft: without a
	 * plugin that registers a packer of code, no text of wp_site_push and
	 * wp_site_revert promises a swap, a release, an uninstall routine or an
	 * activation again; with one, they name the source, the release rule
	 * (must-use, .l10n.php, fonts never, uninstall on its own), the backup
	 * and the way back, for the single swap no check, no swap back by itself
	 * and no maintenance mode, and for the close of the run the check with
	 * the PHP probe, without a swap back.
	 * Sonst: the assistant promises a swap back that does not exist, keeps
	 * the check at the end quiet, or offers on Free alone a release that is
	 * refused.
	 */
	public function testT11P11TheWayOfTheCodeIsSaidOnlyWhereARunOfTheCodeIsThere(): void {
		$tools = $this->tools();
		foreach ( array( 'wp_site_push', 'wp_site_revert' ) as $name ) {
			self::assertDoesNotMatchRegularExpression( '/\bswaps?\b|swapped|whose swap|released by|uninstall routine (?:the person chooses|runs)|activate[sd]? again/', implode( ' ', $this->texts( $tools[ $name ] ) ), $name );
		}
		self::assertStringContainsString( 'the refusal names the way by hand', $tools['wp_site_revert']['description'] );
		self::pro();
		self::assertStringContainsString( 'a plan with numbers in accept or uninstall is refused', $this->tools()['wp_site_push']['description'] );
		add_action( 'ab_mcp_sync_packers', static fn() => null );
		$with  = $this->tools();
		$push  = $with['wp_site_push']['description'];
		$props = $with['wp_site_push']['inputSchema']['properties'];
		foreach ( array( 'from wordpress.org', 'checked against the manifest of its unit', 'code:syntax_unchecked', 'php -l', 'into the backup of the run', 'wp_site_revert', 'does not check the site after the renames and does not put the old version back by itself', 'sets no maintenance mode', 'runs the PHP probe', 'swaps nothing back' ) as $says ) {
			self::assertStringContainsString( $says, $push, $says );
		}
		self::assertStringContainsString( 'every must-use file or folder and a language file .l10n.php', $props['accept']['description'] );
		self::assertStringContainsString( 'A font file and a file of the uploads run no code', $props['accept']['description'] );
		self::assertStringContainsString( 'does not come back', $props['uninstall']['description'] );
		self::assertStringContainsString( 'goes back as a whole', $with['wp_site_revert']['description'] );
		self::assertStringNotContainsString( 'A step that is no such swap is refused', $with['wp_site_revert']['inputSchema']['properties']['accept']['description'] );
		self::assertDoesNotMatchRegularExpression( '/\bPro\b|Agency|licen[cs]e/', $push );
	}

	/**
	 * T11-P1-3 (Z8b branch 11, P1b). Prüft: all names attachments and the
	 * files the replacer replaces, and that the token releases every step;
	 * the number of steps the preview names is AB_MCP_Sync_Push::NAMED, the
	 * token releases the whole plan, and the preview of a longer plan goes
	 * in pages that count what they do not show (Z8b limit 8).
	 * Sonst: the person releases with one token steps the preview did not
	 * show.
	 */
	public function testT11P13ATokenReleasesTheWholePlanAndALongPlanGoesInParts(): void {
		self::pro();
		$tools = $this->tools();
		$push  = $tools['wp_site_push']['description'];
		$all   = $tools['wp_site_push']['inputSchema']['properties']['all']['description'];
		self::assertStringContainsString( 'attachments with their files, also where the replacer of media files replaces a file of this site', $all );
		self::assertStringContainsString( 'a conflict without a choice and an entry the report keeps are left out', $all );
		self::assertStringContainsString( sprintf( 'beyond the %d the preview names', \AB_MCP_Sync_Push::NAMED ), $all );
		self::assertStringContainsString( sprintf( 'The preview names at most %d steps', \AB_MCP_Sync_Push::NAMED ), $push );
		self::assertStringContainsString( 'the token releases the whole plan, every step and every file it replaces, also those the preview does not name', $push );
		self::assertStringContainsString( sprintf( 'the preview of a plan of more than %d steps goes in pages', \AB_MCP_Sync_Push::NAMED ), $push );
		self::assertStringContainsString( 'the token of every page releases the same whole plan', $push );
		self::assertStringContainsString( 'steps_not_shown', $push );
	}

	public function testTheModerationEnumIsWhatTheHandlerAccepts(): void {
		// The handler is asked about every candidate, independently of the
		// schema; the values it takes have to be exactly the enum. A value
		// left out of the enum, or one added that the handler refuses, fails.
		$enum = $this->tools()['wp_moderate_comment']['inputSchema']['properties']['status']['enum'];
		$GLOBALS['ab_test_comments'][5] = (object) array( 'comment_ID' => 5 );
		// The account may edit the comment: the rights are TermAndCommentRightsTest's.
		$GLOBALS['ab_test_can'] = static fn(): bool => true;

		$candidates = array( 'approve', 'hold', 'spam', 'trash', 'approved', 'unapproved', 'pending', 'unspam', 'untrash', 'delete', 'all', 'publish', '1', '0', '' );
		$accepted   = array();
		foreach ( $candidates as $value ) {
			$out = AB_MCP_Tools_Taxonomy_Comments::moderate_comment( array( 'comment_id' => 5, 'status' => $value ) );
			if ( is_array( $out ) ) {
				$accepted[] = $value;
				self::assertSame( $value, $out['status'] );
			} else {
				self::assertSame( 'ab_mcp_bad_status', $out->get_error_code(), $value );
			}
		}
		self::assertEqualsCanonicalizing( $accepted, $enum );
		self::assertCount( count( $accepted ), $GLOBALS['ab_test_moderated'], 'a refused status changes nothing' );
	}

	/**
	 * Prüft: limit 12 of Z8b, after the Codex round on F1 (point 5):
	 * wp_site_diff names the way out of files:guarded_folder (set up the
	 * file of the server on this site or remove it on staging, then a new
	 * report), and that the file of the top of uploads guards the folders
	 * other than the year folders.
	 * Sonst: the assistant names the lock without what the person does.
	 */
	public function testTheReportNamesTheWayOutOfAGuardedFolder(): void {
		$diff = $this->tools()['wp_site_diff']['description'];
		self::assertStringContainsString( 'is locked whole (files:guarded_folder: set up that file on this site, or remove it on staging, then make a new report)', $diff );
		self::assertStringContainsString( 'in it, in a folder above it or, for a folder other than a year folder, at the top of uploads', $diff );
	}
}
