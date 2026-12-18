<?php
/**
 * Z8b branch 9, U1 (T9-U1-2, T9-U1-4): where the writer of attachments
 * calls the replacer of media files of Free, on two WordPress sites, with
 * the helpers of SyncMediaTest and the real replacer
 * (AB_MCP_Sync_Media_Replace; before U1 a stand-in behind the entrance
 * admit(), which is gone).
 *
 * - A further path the new list of an attachment here names, where this
 *   site has a file of no list of it, stays locked (attachment:replace_file).
 * - A step whose object deviated (the preview says stays) puts no file back.
 * - The way back asks the rights of every member of the group that names
 *   files before the replacer: without upload_files nothing goes back, and
 *   the answer names the right and the place of the backup.
 * - Forward, an account without upload_files replaces no file (the rights
 *   right before the file, as for a file laid).
 * - T9-U1-4: a run confirmed without the file in replaces (by a version
 *   that did not replace, its space not booked) replaces nothing: the check
 *   before the first write refuses it, with the way.
 * - T9-U1-5: the token of a preview without the file in replaces (by a
 *   version that did not replace) confirms no plan that replaces it: the
 *   token is stale, no run begins, the way is a new preview.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Confirm_Token;
use AB_MCP_Protected_Store;
use AB_MCP_Sync_Push;
use AB_MCP_Sync_Run;
use WP_Error;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/trait-sync-media-helpers.php';

final class SyncMediaReplaceSeamTest extends TestCase {

	use SyncMediaHelpers;

	/**
	 * The logo both sites have, paired; then its main file gets other bytes
	 * on staging (put over it, its meta as it was): only the bytes differ.
	 *
	 * @return array{a:int,b:int,new:string,old:string} The attachments and the bytes.
	 */
	private static function bytes_changed(): array {
		self::pair();
		$old = self::jpeg( 400, 300, array( 200, 80, 40 ) );
		$a   = self::upload_a( 'logo.jpg', 'image/jpeg', $old, array( 'post_title' => 'Logo' ) );
		$b   = self::upload_b( 'logo.jpg', 'image/jpeg', $old, array( 'post_title' => 'Logo' ) );
		self::assertSame( self::uploads_of( 'a' ), self::uploads_of( 'b' ), 'The same files on both sites.' );
		self::paired( self::staged() );
		$new = self::jpeg( 400, 300, array( 40, 80, 200 ) );
		self::b( array( array( 'op' => 'put_file', 'path' => '2026/10/logo.jpg', 'bytes' => base64_encode( $new ) ) ) );
		return array(
			'a'   => $a,
			'b'   => $b,
			'new' => $new,
			'old' => $old,
		);
	}

	/** The bytes changed, then taken over through the replacer: the run, the place of its backup and the files of A after it. */
	private static function replaced(): array {
		$made    = self::bytes_changed();
		$planned = self::planned( array( 'attachment:2026/10/logo.jpg' ) );
		self::assertSame( 'take_over', self::entry( $planned['report']['all'], 'attachment:2026/10/logo.jpg' )['action'] );
		$run    = self::begun( $planned['args'] );
		$closed = self::finish( (int) $run['run_id'] );
		$status = self::run_status( (int) $run['run_id'] );
		self::assertSame( 'closed_done', $closed['state'], json_encode( $closed ) . self::check_message( $status ) );
		$step  = self::writes( $status )[0];
		$state = array_column( $step['parts']['files'], 'state', 'path' );
		self::assertSame( 'replaced', $state['2026/10/logo.jpg'], json_encode( $step['parts']['files'] ) );
		self::assertSame( hash( 'sha256', $made['new'] ), self::uploads_of( 'a' )['2026/10/logo.jpg'], 'The new bytes on this site.' );
		$raw = AB_MCP_Sync_Run::step( (int) $run['run_id'], (int) $step['seq'] );
		self::assertIsArray( $raw );
		return $made + array(
			'run'   => (int) $run['run_id'],
			'files' => self::uploads_of( 'a' ),
			'kept'  => (string) ( $raw['parts']['kept'] ?? '' ),
		);
	}

	/** The parts of the steps of a way back, by name. */
	private static function back_parts( array $back ): array {
		$parts = array();
		foreach ( $back['steps'] as $one ) {
			foreach ( $one['result']['parts'] ?? array() as $part ) {
				$parts[ $part['part'] ] = $part;
			}
		}
		return $parts;
	}

	/** The labels of the groups of the replacer in the area backups (media-<run>-<seq>). */
	private static function media_groups(): array {
		$groups = AB_MCP_Protected_Store::groups( 'backups' );
		self::assertIsArray( $groups );
		return array_values( array_filter( array_column( $groups, 'label' ), static fn( $label ) => 0 === strpos( (string) $label, \AB_MCP_Sync_Media_Replace::LABEL ) ) );
	}

	/**
	 * T9-U1-2 (1), G1. Prüft: die neue Liste nennt einen weiteren Pfad, an dem
	 *         diese Site eine Datei keiner Liste hat: attachment:replace_file,
	 *         nichts überschrieben, nichts gelöscht.
	 * Sonst: Der Ersetzer überschriebe eine fremde Datei ausserhalb der eigenen
	 *        Liste.
	 */
	public function testAFurtherPathOfTheNewListWithAForeignFileStaysLocked(): void {
		// G1: only a path the list of the attachment here names already is
		// replaced; the new list names a size whose path holds a file of no
		// list of this site (left over).
		self::pair();
		$bytes = self::jpeg( 400, 300, array( 200, 80, 40 ) );
		$a     = self::upload_a( 'logo.jpg', 'image/jpeg', $bytes, array( 'post_title' => 'Logo' ) );
		$b     = self::upload_b( 'logo.jpg', 'image/jpeg', $bytes, array( 'post_title' => 'Logo' ) );
		self::paired( self::staged() );
		$extra                  = self::jpeg( 40, 30, array( 1, 2, 3 ) );
		$stored                 = wp_get_attachment_metadata( $a );
		$stored['sizes']['ext'] = array(
			'file'      => 'logo-extra.jpg',
			'width'     => 40,
			'height'    => 30,
			'mime-type' => 'image/jpeg',
		);
		self::b(
			array(
				array( 'op' => 'put_file', 'path' => '2026/10/logo-extra.jpg', 'bytes' => base64_encode( $extra ) ),
				array( 'op' => 'update_meta', 'post' => $b, 'key' => '_wp_attachment_metadata', 'value' => $stored ),
			)
		);
		file_put_contents( self::uploads_root( 'a' ) . '/2026/10/logo-extra.jpg', 'a file of this site no list names' );
		$files   = self::uploads_of( 'a' );
		$planned = self::planned( array( 'attachment:2026/10/logo.jpg' ) );
		$this->watch_deletions();
		$run    = self::begun( $planned['args'] );
		$closed = self::finish( (int) $run['run_id'] );
		self::assertSame( 'closed_aborted', $closed['state'] );
		$found = self::findings( self::run_status( (int) $run['run_id'] ) );
		self::assertStringContainsString( 'attachment:replace_file', $found[ (string) $b ] ?? '', json_encode( $found ) );
		self::assertStringContainsString( '2026/10/logo-extra.jpg', $found[ (string) $b ] ?? '' );
		self::assertStringContainsString( 'Replace the file by hand in the media library of this site, then make a new report (wp_site_diff) and plan again', $found[ (string) $b ] ?? '' );
		self::assertSame( $files, self::uploads_of( 'a' ), 'Nothing written over.' );
		self::assertSame( array(), self::media_groups(), 'Nothing backed up.' );
		self::assertSame( array(), $this->deletions );
	}

	/**
	 * T9-U1-2 (2), Codex-Runde über P1 und P2 (d). Prüft: ein Hook ändert die
	 *         Zeile, während der Schritt sie schreibt; das Objekt wich ab, die
	 *         Vorschau sagt «bleibt»: der Rückweg legt keine Datei zurück, jeder
	 *         Teil bleibt mit dem Grund.
	 * Sonst: Der Rückweg legte Dateien eines abgewichenen Objekts zurück.
	 */
	public function testTheWayBackOfAStepThatDeviatedPutsNoFileBack(): void {
		$made    = self::bytes_changed();
		$planned = self::planned( array( 'attachment:2026/10/logo.jpg' ) );
		$hook    = static function ( $id ) use ( $made ) {
			global $wpdb;
			if ( (int) $id === $made['a'] ) {
				$wpdb->update( $wpdb->posts, array( 'post_excerpt' => 'Set by a hook' ), array( 'ID' => (int) $id ) );
				clean_post_cache( (int) $id );
			}
		};
		add_action( 'edit_attachment', $hook );
		$run = self::begun( $planned['args'] );
		self::finish( (int) $run['run_id'] );
		remove_action( 'edit_attachment', $hook );
		$step = self::writes( self::run_status( (int) $run['run_id'] ) )[0];
		self::assertSame( 'unclear', $step['state'], json_encode( $step['result'] ) );
		self::assertSame( 'replaced', array_column( $step['parts']['files'], 'state', 'path' )['2026/10/logo.jpg'] );
		$files = self::uploads_of( 'a' );
		self::assertSame( hash( 'sha256', $made['new'] ), $files['2026/10/logo.jpg'] );
		$back = self::back( (int) $run['run_id'] );
		self::assertSame( $files, self::uploads_of( 'a' ), 'No file back: ' . json_encode( $back['steps'] ) );
		self::assertNotSame( array(), self::back_parts( $back ) );
		foreach ( self::back_parts( $back ) as $name => $part ) {
			self::assertSame( 'left', $part['state'], $name );
			self::assertStringContainsString( 'The object deviated within its step', (string) $part['note'], $name );
		}
	}

	/**
	 * T9-U1-2 (3). Prüft: der Rückweg fragt die Rechte jedes Glieds der Gruppe,
	 *         das Dateien nennt, vor dem Ersetzer: ohne upload_files geht nichts
	 *         zurück, die Antwort nennt das Recht und den Ort der Sicherung.
	 * Sonst: Ein Konto ohne das Recht legte Dateien zurück.
	 */
	public function testTheWayBackOfReplacedFilesAsksTheRightsOfTheGroupBeforeTheReplacer(): void {
		$done = self::replaced();
		self::assertNotSame( '', $done['kept'], 'The journal names the place of the backup.' );
		$no_upload = static function ( $allcaps ) {
			$allcaps['upload_files'] = false;
			return $allcaps;
		};
		$this->caps_filter = $no_upload;
		add_filter( 'user_has_cap', $no_upload );
		$back  = self::back( $done['run'] );
		$parts = self::back_parts( $back );
		self::assertNotSame( array(), $parts );
		foreach ( $parts as $name => $part ) {
			self::assertSame( 'left', $part['state'], $name . ': ' . json_encode( $parts ) );
			self::assertStringContainsString( 'upload_files', (string) $part['note'], $name );
			self::assertStringContainsString( $done['kept'], (string) $part['note'], 'The place of the backup: ' . $name );
		}
		self::assertSame( $done['files'], self::uploads_of( 'a' ), 'Nothing went back.' );
	}

	/**
	 * T9-U1-2 (4). Prüft: vorwärts ersetzt ein Konto ohne upload_files keine
	 *         Datei (die Rechte unmittelbar vor der Datei, wie für eine gelegte):
	 *         Schritt failed, jede Datei behält ihre Bytes.
	 * Sonst: Ein Konto ohne das Recht überschriebe eine Datei.
	 */
	public function testWithoutTheRightToUploadNoFileIsReplaced(): void {
		$made      = self::bytes_changed();
		$files     = self::uploads_of( 'a' );
		$planned   = self::planned( array( 'attachment:2026/10/logo.jpg' ) );
		$no_upload = static function ( $allcaps ) {
			$allcaps['upload_files'] = false;
			return $allcaps;
		};
		$this->caps_filter = $no_upload;
		add_filter( 'user_has_cap', $no_upload );
		$this->watch_deletions();
		$run    = self::begun( $planned['args'] );
		$closed = self::finish( (int) $run['run_id'] );
		$status = self::run_status( (int) $run['run_id'] );
		$writes = self::writes( $status );
		self::assertNotSame( array(), $writes, json_encode( $closed ) . self::check_message( $status ) );
		self::assertSame( 'failed', $writes[0]['state'], json_encode( $writes[0]['result'] ) );
		self::assertStringContainsString( 'edit_post, upload_files', (string) $writes[0]['result']['message'] );
		self::assertStringContainsString( 'Nothing was written over', (string) $writes[0]['result']['message'] );
		self::assertSame( $files, self::uploads_of( 'a' ), 'Every file keeps its bytes.' );
		self::assertSame( hash( 'sha256', $made['old'] ), self::uploads_of( 'a' )['2026/10/logo.jpg'] );
		self::assertSame( array(), $this->deletions );
	}

	/**
	 * T9-U1-4 (R4 über U1). Prüft: ein Lauf mit einem auf Staging ersetzten Bild,
	 *         bestätigt, bevor Free ersetzte (ohne Eingang: die Vorschau nannte
	 *         die Datei nicht in replaces, der Plan buchte ihren Platz nicht):
	 *         action=next lehnt die Ersetzung vor dem Schreiben ab (der Schritt
	 *         der Prüfung failed, der Lauf geschlossen), die Dateien live
	 *         bytegleich, nichts gesichert, der Satz nennt den Weg «plan again».
	 * Sonst: Nach dem Update ersetzte ein alter Lauf eine Datei, die niemand in
	 *        der Vorschau sah und deren Platz er nicht buchte.
	 */
	public function testARunConfirmedWithoutTheFileInReplacesRefusesItsReplacementBeforeAnyWrite(): void {
		$made    = self::bytes_changed();
		$files   = self::uploads_of( 'a' );
		$planned = self::planned( array( 'attachment:2026/10/logo.jpg' ) );
		$run     = self::begun( $planned['args'] );
		$run_id  = (int) $run['run_id'];
		// The plan as a version without the replacer confirmed it: the file
		// in no replaces of its object.
		$plan  = AB_MCP_Sync_Run::get( $run_id )['plan'];
		$named = array();
		foreach ( $plan['objects'] as $k => $item ) {
			$named = array_merge( $named, (array) ( $item['replaces'] ?? array() ) );
			unset( $plan['objects'][ $k ]['replaces'] );
		}
		self::assertSame( array( '2026/10/logo.jpg' ), $named, 'This version names the file in replaces.' );
		self::assertTrue( AB_MCP_Sync_Run::set_plan( $run_id, $plan ) );
		$this->watch_deletions();
		$closed = self::finish( $run_id );
		$status = self::run_status( $run_id );
		self::assertSame( 'closed_aborted', $closed['state'], json_encode( $closed ) . self::check_message( $status ) );
		$checks = array_values( array_filter( $status['steps'], static fn( $s ) => 'check' === $s['op'] ) );
		self::assertSame( 'failed', $checks[0]['state'] ?? null, json_encode( $status['steps'] ) );
		self::assertSame( array(), array_filter( self::writes( $status ), static fn( $s ) => 'planned' !== $s['state'] ), 'No write step began.' );
		$said = self::findings( $status )[ (string) $made['b'] ] ?? '';
		self::assertStringContainsString( 'media:not_planned', $said, json_encode( self::findings( $status ) ) );
		self::assertStringContainsString( 'the file 2026/10/logo.jpg of this site would be replaced, but the confirmed plan of this run does not name it in replaces', $said );
		self::assertStringContainsString( 'Make a new report (wp_site_diff) and plan again.', $said );
		self::assertSame( $files, self::uploads_of( 'a' ), 'Every file keeps its bytes.' );
		self::assertSame( hash( 'sha256', $made['old'] ), self::uploads_of( 'a' )['2026/10/logo.jpg'] );
		self::assertSame( array(), self::media_groups(), 'Nothing backed up.' );
		self::assertSame( array(), $this->deletions );
	}

	/**
	 * T9-U1-5 (Codex am Ende des Umbaus, MITTEL). Prüft: das Token einer
	 *         Vorschau, die eine Fassung ohne Ersetzer gab (über den Zustand
	 *         des Plans allein, wie state() ihn vor U1 gab: ohne replaces, ohne
	 *         den gebuchten Platz der Datei), bestätigt den Plan dieser Fassung
	 *         nicht, der die Datei ersetzt: ab_mcp_confirm_mismatch mit dem Weg
	 *         zur neuen Vorschau, kein Lauf, die Dateien live bytegleich; ein
	 *         Token über den Zustand, den diese Fassung bindet, bestätigt ihn.
	 * Sonst: Nach dem Update gäbe eine alte Vorschau eine Ersetzung frei, die
	 *        sie nicht zeigte.
	 */
	public function testATokenOfAPreviewWithoutTheFileInReplacesConfirmsNoPlanThatReplacesIt(): void {
		self::bytes_changed();
		$files   = self::uploads_of( 'a' );
		$args    = self::planned( array( 'attachment:2026/10/logo.jpg' ) )['args'];
		$preview = self::gated( 'wp_site_push', $args );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		$named = array_merge( ...array_map( static fn( $s ) => $s['object']['replaces'] ?? array(), $preview['preview']['steps'] ) );
		self::assertSame( array( '2026/10/logo.jpg' ), $named, 'The preview of this version names the file in replaces.' );
		\AB_MCP_IT_Edition::pro();
		$plan = AB_MCP_Sync_Push::plan( $args );
		self::assertIsArray( $plan );
		$old    = AB_MCP_Confirm_Token::issue( 'wp_site_push', $args, $plan['state'], time() );
		$answer = self::gated( 'wp_site_push', $args + array( 'confirm_token' => $old ) );
		self::assertInstanceOf( WP_Error::class, $answer, 'A run began: ' . json_encode( $answer ) );
		self::assertSame( 'ab_mcp_confirm_mismatch', $answer->get_error_code() );
		self::assertStringContainsString( 'Leave out confirm_token in the next call for a fresh preview', $answer->get_error_message() );
		self::assertSame( $files, self::uploads_of( 'a' ), 'Every file keeps its bytes.' );
		$now = AB_MCP_Confirm_Token::issue( 'wp_site_push', $args, AB_MCP_Sync_Push::state( $args ), time() );
		$run = self::gated( 'wp_site_push', $args + array( 'confirm_token' => $now ) );
		self::assertIsArray( $run, is_wp_error( $run ) ? $run->get_error_message() : '' );
		self::assertSame( 'open', $run['state'] );
	}
}
