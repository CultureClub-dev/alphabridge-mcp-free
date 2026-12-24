<?php
/**
 * No text of the plugin sends a person, or the AI, to their host, to a
 * support or to the maker of a plugin: a text says what they can do
 * themselves (Thomas, 22.12.2026). Read from the source by its tokens, the
 * text literals only, no comments: a verb of asking next to someone outside
 * the site, or one of the set phrases this plugin had («For your host: …»,
 * «the host can …», «at the host»). The word host alone is no hit, nor is
 * «ask an administrator», who belongs to the site. By the same scan: no text
 * says «Fine-tuning» or «AlphaBridge MCP Pro», the names of before.
 *
 * LATER holds the files whose texts change with the second part; the list
 * only shrinks, and a file without a hit leaves it.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use PHPUnit\Framework\TestCase;

final class NoHostReferralTest extends TestCase {

	/** A request to turn to someone outside the site. */
	const REFERRAL = '/\b([Aa]sk|[Tt]ell|[Cc]ontact|[Rr]eport [a-z ]{0,20}to|[Hh]elp from) ((the|your|its|their) )?((site )?administrator or the )?(host|hoster|hosting provider|provider|support|vendor|makers?|authors?|developers?)\b'
		. '|\b[Ff]rom your host\b|\b([Hh]ost|maker|author|vendor) can\b|\b[Ff]or your host:|\bat the host\b|\bhost (adds|lets|first)\b/';

	/** The files of the second part, not changed yet. */
	const LATER = array(
		'includes/class-put-live.php',
		'includes/class-transfer.php',
		'includes/sync/class-sync-anchor.php',
		'includes/sync/class-sync-attachment-writer.php',
		'includes/sync/class-sync-backup.php',
		'includes/sync/class-sync-code-stage.php',
		'includes/sync/class-sync-copy.php',
		'includes/sync/class-sync-core-compare.php',
		'includes/sync/class-sync-deadline.php',
		'includes/sync/class-sync-engine.php',
		'includes/sync/class-sync-env.php',
		'includes/sync/class-sync-export.php',
		'includes/sync/class-sync-fetcher.php',
		'includes/sync/class-sync-guard.php',
		'includes/sync/class-sync-key.php',
		'includes/sync/class-sync-kinds.php',
		'includes/sync/class-sync-manifest.php',
		'includes/sync/class-sync-media-package.php',
		'includes/sync/class-sync-packers.php',
		'includes/sync/class-sync-pairs.php',
		'includes/sync/class-sync-pickup.php',
		'includes/sync/class-sync-push.php',
		'includes/sync/class-sync-report.php',
		'includes/sync/class-sync-resources.php',
		'includes/sync/class-sync-run.php',
		'includes/sync/class-sync-said.php',
		'includes/sync/class-sync-schema.php',
	);

	/**
	 * The text literals of a source that hold a referral, as line: the words.
	 *
	 * @param string $source PHP.
	 * @param string $words  What to look for.
	 * @return string[]
	 */
	private static function referrals( string $source, string $words = self::REFERRAL ): array {
		$out = array();
		foreach ( token_get_all( $source ) as $token ) {
			if ( is_array( $token ) && in_array( $token[0], array( T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML ), true )
				&& preg_match_all( $words, $token[1], $found ) ) {
				$out[] = $token[2] . ': ' . implode( ', ', $found[0] );
			}
		}
		return $out;
	}

	/** @return array<string,string[]> File from the plugin folder => its hits; files without one are left out. */
	private static function plugin( string $words = self::REFERRAL ): array {
		$root  = dirname( __DIR__ );
		$files = array( $root . '/alphabridge-mcp.php' );
		foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root . '/includes', \FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			if ( 'php' === $file->getExtension() ) {
				$files[] = $file->getPathname();
			}
		}
		self::assertGreaterThan( 100, count( $files ), 'The scan finds the files.' );
		$out = array();
		foreach ( $files as $file ) {
			$hits = self::referrals( (string) file_get_contents( $file ), $words );
			if ( array() !== $hits ) {
				$out[ substr( $file, strlen( $root ) + 1 ) ] = $hits;
			}
		}
		ksort( $out );
		return $out;
	}

	public function testNoTextSendsAnyoneToTheirHostOrToASupport(): void {
		$hits = self::plugin();
		self::assertSame( array(), array_diff_key( $hits, array_flip( self::LATER ) ), 'Say what the person can do themselves instead.' );
		self::assertSame( array(), array_values( array_diff( self::LATER, array_keys( $hits ) ) ), 'A file without a hit leaves LATER.' );
	}

	public function testNoTextSaysAnOldName(): void {
		self::assertSame( array(), self::plugin( '/\bfine-tuning\b/i' ), 'The page names them «Single tools».' );
		self::assertSame( array(), self::plugin( '/\bAlphaBridge MCP Pro\b/' ), 'The add-on is «AlphaBridge Pro».' );
	}

	public function testTheScanFindsAReferralInATextAndNothingElse(): void {
		$source = "<?php\n// Ask the host.\n\$a = 'Ask your host for help.';\n\$b = \"For your host: \$c\";\n\$d = 'The site administrator or host can fix that.';\n"
			. "/* Contact support. */\n\$e = 'Report it to its vendor.';\n\$f = 'Get a certificate from your host.';\n"
			. "\$g = 'Ask an administrator of this site.';\n\$h = 'The host pushed the staging site to live.';\n\$i = 'Your host’s firewall blocks the direct sign-in.';\n";
		self::assertSame(
			array( '3: Ask your host', '4: For your host:', '5: host can', '7: Report it to its vendor', '8: from your host' ),
			self::referrals( $source )
		);
	}
}
