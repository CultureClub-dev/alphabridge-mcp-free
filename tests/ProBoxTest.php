<?php
/**
 * The card «AlphaBridge Pro» on the page «AI Connection» (since O1; until
 * then the box about Pro in the side column of the settings page).
 *
 * It sells a separately distributed plugin, inside the bounds WordPress.org
 * sets: only on this plugin's own pages, no feature of THIS plugin presented
 * as locked, no tracking parameter in the links, nothing loaded from
 * outside. A site that already runs Pro or Agency is not offered what it has.
 * Its prices are $99 a year or $19 a month, and there is no trial (decisions
 * of 18.12.2026: no trial, «Get Pro» straight into the checkout).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use PHPUnit\Framework\TestCase;
use AB_MCP_Admin;
use ReflectionMethod;
use ReflectionProperty;

final class ProBoxTest extends TestCase {

	protected function setUp(): void {
		ab_test_reset();
	}

	/** The card as the site renders it, with the add-on reporting $edition (null: no add-on). */
	private function box( ?string $edition = null ): string {
		if ( null !== $edition ) {
			add_filter(
				'ab_mcp_site_edition',
				static function () use ( $edition ) {
					return $edition;
				}
			);
		}
		$method = new ReflectionMethod( AB_MCP_Admin::class, 'pro_card_html' );
		return (string) $method->invoke( new AB_MCP_Admin() );
	}

	/**
	 * Every link in the box: its opening tag, its visible text and its query.
	 *
	 * @return array<int, array{tag: string, text: string, url: array<string, mixed>, query: array<string, string>}>
	 */
	private function links( string $html ): array {
		preg_match_all( '/(<a\s[^>]*>)(.*?)<\/a>/s', $html, $found, PREG_SET_ORDER );
		$links = array();
		foreach ( $found as $match ) {
			preg_match( '/href="([^"]*)"/', $match[1], $href );
			$url   = (array) parse_url( html_entity_decode( $href[1] ?? '', ENT_QUOTES ) );
			$query = array();
			parse_str( (string) ( $url['query'] ?? '' ), $query );
			// The screen-reader note «(opens in a new tab)» is not what the link says.
			$text    = trim( (string) preg_replace( '/<span class="screen-reader-text">.*?<\/span>/s', '', $match[2] ) );
			$links[] = array(
				'tag'   => $match[1],
				'text'  => $text,
				'url'   => $url,
				'query' => $query,
			);
		}
		return $links;
	}

	public function testAFreeSiteIsOfferedProAndBothPricesWithoutATrial(): void {
		$html = $this->box();

		self::assertStringContainsString( 'AlphaBridge Pro', $html );
		self::assertStringContainsString( 'Let your AI run the whole site', $html );
		foreach ( array( '7 days', 'No card needed', 'trial', 'Try' ) as $gone ) {
			self::assertStringNotContainsStringIgnoringCase( $gone, $html, 'No trial: there is none.' );
		}
		self::assertSame(
			array( 'Get Pro', '$99/year', '$19/month' ),
			array_column( $this->links( $html ), 'text' ),
			'«Get Pro» first, then the yearly and the monthly price.'
		);
	}

	public function testEachLinkOpensTheCheckoutForWhatItSays(): void {
		$links = $this->links( $this->box() );

		self::assertCount( 3, $links );
		$expected = array(
			'Get Pro'   => array( 'billing_cycle' => 'annual' ),
			'$99/year'  => array( 'billing_cycle' => 'annual' ),
			'$19/month' => array( 'billing_cycle' => 'monthly' ),
		);
		foreach ( $links as $link ) {
			self::assertSame( 'https', $link['url']['scheme'] ?? null, $link['text'] );
			self::assertSame( 'checkout.freemius.com', $link['url']['host'] ?? null, $link['text'] );
			self::assertSame( '/plugin/35076/plan/57642/', $link['url']['path'] ?? null, $link['text'] );
			// Only what opens — monthly or yearly. A tracking or referral
			// parameter (WordPress.org guidelines 7 and 11) would show up here.
			self::assertSame( $expected[ $link['text'] ] ?? null, $link['query'], $link['text'] );
			self::assertStringContainsString( 'target="_blank"', $link['tag'] );
			self::assertStringContainsString( 'rel="noopener"', $link['tag'] );
		}
		self::assertStringContainsString( 'class="ab-procard__cta"', $links[0]['tag'], '«Get Pro» is the button.' );
	}

	public function testASiteWithAPaidLicenceIsNotOfferedWhatItHas(): void {
		foreach ( array( 'pro', 'agency' ) as $edition ) {
			ab_test_reset();
			self::assertSame( '', $this->box( $edition ), $edition );
		}
	}

	/**
	 * Only a licence the add-on reports as valid hides the box. An expired one
	 * reports 'free', and anything else counts as free, as in the site's
	 * self-description.
	 */
	public function testAnyOtherEditionIsOfferedPro(): void {
		foreach ( array( 'free', '', 'enterprise', 'Pro' ) as $edition ) {
			ab_test_reset();
			self::assertStringContainsString( 'Get Pro', $this->box( $edition ), var_export( $edition, true ) );
		}
	}

	public function testThisPluginIsNotPresentedAsLimited(): void {
		$html = $this->box();

		// WordPress.org guideline 9: nothing may imply that features of this
		// plugin must be paid for.
		self::assertStringContainsString( 'Everything in this free plugin is complete on its own', $html );
		self::assertStringNotContainsStringIgnoringCase( 'unlock', $html );
	}

	public function testTheListNamesOnlyWhatTheProPriceBuys(): void {
		$html = $this->box();

		// Site Deploy comes with Agency, not with Pro; listed beside the Pro
		// prices it would promise something they do not buy.
		self::assertStringNotContainsStringIgnoringCase( 'deploy', $html );
		self::assertStringNotContainsString( 'SFTP', $html );
	}

	/**
	 * An undo point in Pro expires after 7 days by default, adjustable from 1
	 * to 30 (AB_MCP_Pro_Undo::TTL_DAYS_DEFAULT, _MIN, _MAX, integration/pro-4.6);
	 * in this plugin, since 4.9.0, after 7 days. The readmes say so, and not
	 * the former 24 hours; "expire after", not "kept for", as the store also
	 * keeps only the newest points. The card names the restore points of the
	 * picture of 18.12.2026 (line 32; true from the branch S1p on, held back
	 * by the release lock until then) and, since the two columns of
	 * 19.12.2026, the longest undo window Pro allows: «up to 30 days».
	 */
	public function testTheUndoWindowIsTheOneProKeeps(): void {
		$html   = $this->box();
		$readme = (string) file_get_contents( AB_MCP_PATH . 'readme.txt' );
		// README.md wraps its lines.
		$github = (string) preg_replace( '/\s+/', ' ', (string) file_get_contents( AB_MCP_PATH . 'README.md' ) );

		self::assertStringContainsString( 'Up to 10 restore points, kept until you remove them', $html );
		self::assertStringContainsString( 'Undo for up to 30 days', $html );
		self::assertStringContainsString( 'undo point that expires after 7 days', $readme, 'The free undo, since 4.9.0.' );
		self::assertStringContainsString( 'undo points expire after 7 days by default, adjustable from 1 to 30 days', $readme );
		self::assertStringContainsString( 'undo points expire after 7 days by default, adjustable from 1 to 30 days', $github );
		foreach ( array( 'box' => $html, 'readme.txt' => $readme, 'README.md' => $github ) as $where => $text ) {
			self::assertDoesNotMatchRegularExpression( '/undo[^.]*24 hours/i', $text, $where );
			self::assertStringNotContainsString( 'kept for 7 days', $text, $where );
		}
	}

	/** Neither readme offers a trial the card does not offer (there is none). */
	public function testTheReadmesOfferNoTrialAsTheCardOffersNone(): void {
		self::assertSame( 0, preg_match( '/free for \d+ days/i', $this->box() ) );
		foreach ( array( 'readme.txt', 'README.md' ) as $file ) {
			$text = (string) preg_replace( '/\s+/', ' ', (string) file_get_contents( AB_MCP_PATH . $file ) );
			// The changelog tells what earlier releases did; the text above it speaks for now.
			$now = (string) strstr( $text, '== Changelog ==', true ) ?: $text;
			self::assertDoesNotMatchRegularExpression( '/tried free|free for \d+ days|no card needed/i', $now, $file );
		}
	}

	/** Site Deploy comes with the Agency plan (Pro: class-tools-deploy.php), in both readmes. */
	public function testTheReadmesGiveSiteDeployToTheAgencyPlan(): void {
		$readme = (string) preg_replace( '/\s+/', ' ', (string) file_get_contents( AB_MCP_PATH . 'readme.txt' ) );
		$github = (string) preg_replace( '/\s+/', ' ', (string) file_get_contents( AB_MCP_PATH . 'README.md' ) );
		self::assertStringContainsString( 'The Agency plan adds Site Deploy', $readme );
		self::assertStringContainsString( 'Its Agency plan adds Site Deploy', $github );
		self::assertStringNotContainsString( 'one-step site deployment', $github );
	}

	/** The small card at one place, rendered directly: its one bold line and «Get Pro», under the same condition as the big card. */
	public function testTheSmallCardSaysItsLineAndGetPro(): void {
		$method = new ReflectionMethod( AB_MCP_Admin::class, 'pro_hint_html' );
		$html   = (string) $method->invoke( null, 'Restore points <kept> for good' );

		self::assertStringStartsWith( '<div class="ab-prohint">', $html );
		self::assertStringContainsString( '<p class="ab-prohint__line"><strong>Restore points &lt;kept&gt; for good</strong></p>', $html, 'Its line, bold and escaped.' );
		$links = $this->links( $html );
		self::assertSame( array( 'Get Pro' ), array_column( $links, 'text' ), 'Only «Get Pro», no prices.' );
		self::assertSame( 'https://checkout.freemius.com/plugin/35076/plan/57642/', $links[0]['url']['scheme'] . '://' . $links[0]['url']['host'] . $links[0]['url']['path'] );
		self::assertSame( array( 'billing_cycle' => 'annual' ), $links[0]['query'], 'The link of «Get Pro» in the big card.' );
		self::assertStringContainsString( 'target="_blank"', $links[0]['tag'] );
		self::assertStringContainsString( 'rel="noopener"', $links[0]['tag'] );
		self::assertStringContainsString( '<span class="screen-reader-text"> (opens in a new tab)</span>', $html );
		self::assertStringNotContainsString( ' id="', $html );
		foreach ( array( '<button', '<form', '<img', '<script', '<iframe', 'disabled', 'trial' ) as $gone ) {
			self::assertStringNotContainsStringIgnoringCase( $gone, $html, $gone );
		}

		foreach ( array( 'pro', 'agency', 'trial' ) as $edition ) {
			ab_test_reset();
			add_filter(
				'ab_mcp_site_edition',
				static function () use ( $edition ) {
					return $edition;
				}
			);
			self::assertSame( '', (string) $method->invoke( null, 'A line' ), $edition );
		}
	}

	public function testTheStylesheetLoadsOnThisScreenOnly(): void {
		$admin = new AB_MCP_Admin();
		// The hooks menu() keeps from WordPress (AdminMenuTest registers them
		// with WordPress' own menu functions; here they are set as it leaves them).
		$hooks = new ReflectionProperty( AB_MCP_Admin::class, 'hooks' );
		$hooks->setValue(
			null,
			array(
				'menu'       => 'toplevel_page_alphabridge',
				'connection' => 'alphabridge_page_alphabridge-connection',
				'staging'    => 'alphabridge_page_alphabridge-staging',
				'old'        => 'settings_page_alphabridge-mcp',
			)
		);
		try {
			$admin->enqueue_assets( 'index.php' );
			self::assertSame( array(), $GLOBALS['ab_test_styles'] );
			$admin->enqueue_assets( 'settings_page_alphabridge-mcp' );
			self::assertSame( array(), $GLOBALS['ab_test_styles'], 'The old page leads on; nothing loads there.' );

			$admin->enqueue_assets( 'alphabridge_page_alphabridge-connection' );
			self::assertSame( AB_MCP_URL . 'assets/admin.css', $GLOBALS['ab_test_styles']['ab-mcp-admin'] ?? null );
		} finally {
			$hooks->setValue( null, array() );
		}
	}

	public function testTheStylesheetLoadsNothingFromOutside(): void {
		$css = (string) file_get_contents( AB_MCP_PATH . 'assets/admin.css' );

		self::assertStringContainsString( '.ab-procard__cta', $css );
		self::assertStringContainsString( '.ab-prohint__cta', $css );
		self::assertStringNotContainsString( '@import', $css );
		self::assertStringNotContainsString( 'url(', $css );
		self::assertStringNotContainsString( 'http', $css );
	}
}
