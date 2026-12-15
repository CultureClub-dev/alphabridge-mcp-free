<?php
/**
 * Z8b branch 9, U1 (T9-U1-1): the replacer of media files of Free
 * (AB_MCP_Sync_Media_Replace, loaded and called by
 * AB_MCP_Sync_Attachment_Writer), end to end on two sites with the helpers
 * of SyncMediaTest (SyncMediaHelpers). The 23 cases of Pro's
 * SyncMediaReplaceTest (T9-P1-1 to -5, T9-P2-1 to -5 and the Codex round
 * over P1 and P2), moved with the replacer, unchanged in content; T9-P1-7
 * (an undo point of the file from before, Pro's undo) stays a test of Pro.
 * P1: an image whose files changed on staging taken over, live byte for
 * byte as staging, the old bytes in the backup, the booking of the plan;
 * and what holds every file of this site where it is: a path another
 * attachment names since the report (only in the old list), a file another
 * hand changed (since the plan, before its rename(), before the files are
 * laid), a backup that does not read back; an abort after the first file
 * replaced and a hook that changes the file after the step. P2: the way
 * back of the set from the backup, all or nothing before the first file; a
 * file another hand changed since, a path another attachment names since,
 * way (b) after an abort, a rename that fails on the way back. The Codex
 * round over P1 and P2: a path another attachment names right before a
 * rename() (forward and back), a size found as its target and changed
 * since an abort, a backup that does not read back on the way back, the
 * pair and the note of the replacement (T9-P1-1 finds it through the
 * reader, AB_MCP_Update_Log::replaced_at()).
 *
 * Before each case, assertPreConditions() holds that this process (site A)
 * has Free's replacer, from the file of this stand, and that the writer
 * has no entrance to fill (the seam admit() is gone).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Change_Lock;
use AB_MCP_IT_Process;
use AB_MCP_Protected_Store;
use AB_MCP_Sync_Pairs;
use AB_MCP_Sync_Run;
use AB_MCP_Sync_Schema;
use AB_MCP_Test_Seam;
use AB_MCP_Update_Log;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/trait-sync-media-helpers.php';
require_once __DIR__ . '/support/class-test-seam.php';

final class SyncMediaReplaceTest extends TestCase {

	use SyncMediaHelpers {
		tearDown as private media_tearDown;
	}

	protected function tearDown(): void {
		AB_MCP_Test_Seam::restore_all();
		remove_all_actions( 'edit_attachment' );
		remove_all_filters( 'query' );
		remove_all_actions( 'litespeed_purge_all' );
		$this->media_tearDown();
	}

	/**
	 * Before each case: Free's replacer in this process (site A), from the
	 * file of this stand, and no entrance in the writer (the seam admit() is
	 * gone with U1).
	 */
	protected function assertPreConditions(): void {
		self::assertSame( realpath( AB_MCP_DIR . 'includes/sync/class-sync-media-replace.php' ), realpath( (string) ( new \ReflectionClass( 'AB_MCP_Sync_Media_Replace' ) )->getFileName() ), 'Free\'s replacer, from this stand.' );
		self::assertFalse( property_exists( \AB_MCP_Sync_Attachment_Writer::class, 'entrance' ), 'No entrance in the writer.' );
		self::assertFalse( method_exists( \AB_MCP_Sync_Attachment_Writer::class, 'admit' ), 'No admit() in the writer.' );
	}

	/* ------------------------------------------------------------ helpers */

	/** The run of a plan begun and its check step done: the run id. */
	private static function checked( array $args ): int {
		$run    = self::begun( $args );
		$answer = self::gated(
			'wp_site_push',
			array(
				'action' => 'next',
				'run_id' => (int) $run['run_id'],
			)
		);
		self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '' );
		return (int) $run['run_id'];
	}

	/** The write step of a run, as its status shows it. */
	private static function step( int $run_id ): array {
		return self::writes( self::run_status( $run_id ) )[0];
	}

	/** The journal of a step as stored (the status shows a part of it: no was, no kept). */
	private static function journal( int $run_id, array $step ): array {
		$raw = AB_MCP_Sync_Run::step( $run_id, (int) $step['seq'] );
		self::assertIsArray( $raw );
		return (array) $raw['parts'];
	}

	/** The states of the files of a journal by their paths. */
	private static function states( array $step ): array {
		return array_column( $step['parts']['files'] ?? array(), 'state', 'path' );
	}

	/** Whether the area backups holds a group of the replacer for a step. */
	private static function backed_up( int $run_id, int $seq ): bool {
		$groups = AB_MCP_Protected_Store::groups( 'backups' );
		self::assertIsArray( $groups );
		return in_array( \AB_MCP_Sync_Media_Replace::LABEL . $run_id . '-' . $seq, array_column( $groups, 'label' ), true );
	}

	/** The copy of a file in the backup of its step, by the journal: its full path. */
	private static function kept( array $journal, string $path ): string {
		$where = (string) ( $journal['kept'] ?? '' );
		self::assertNotSame( '', $where, 'The journal names the place of the backup.' );
		return ( '/' === $where[0] ? $where : ABSPATH . $where ) . '/' . basename( $path );
	}

	/** The keys of the meta that name the files of an attachment of A, as stored. */
	private static function file_metas( int $id ): array {
		$out = array();
		foreach ( \AB_MCP_Sync_Attachment_Writer::FILE_META as $key ) {
			$out[ $key ] = self::meta_a( $id, $key );
		}
		return $out;
	}

	/** Another attachment of A names a file of the folder 2026/10 (a size of its meta). */
	private static function names( int $other, string $file ): void {
		$meta                     = wp_get_attachment_metadata( $other );
		$meta['sizes']['geteilt'] = array(
			'file'      => $file,
			'width'     => 150,
			'height'    => 150,
			'mime-type' => 'image/jpeg',
		);
		wp_update_attachment_metadata( $other, $meta );
	}

	/** The seam of the replacer with one call of $method that runs $before first. */
	private static function before_call( string $method, int $nth, callable $before ): void {
		AB_MCP_Test_Seam::install(
			\AB_MCP_Sync_Media_Replace::class,
			'naht_sync_media_replace',
			new \AB_MCP_Sync_Media_Replace_Calls(),
			array(
				array(
					'method' => $method,
					'nth'    => $nth,
					'kind'   => 'before',
					'before' => $before,
				),
			)
		);
	}

	/** The state of the pair of an attachment of A. */
	private static function pair_state( int $id ): ?string {
		return AB_MCP_Sync_Pairs::find_live( \AB_MCP_Sync_Anchor::active()['source_id'], 'attachment', (string) $id )['state'] ?? null;
	}

	/** The one step of the way back of a status, with the states of the files its journal holds (files_back). */
	private static function reverted( array $back ): array {
		$steps = array_values( array_filter( $back['steps'], static fn( $s ) => 'revert' === $s['op'] ) );
		self::assertCount( 1, $steps, (string) json_encode( $back['steps'] ) );
		$raw = AB_MCP_Sync_Run::step( (int) $back['run_id'], (int) $steps[0]['seq'] );
		self::assertIsArray( $raw );
		return $steps[0] + array( 'files_back' => array_column( (array) ( $raw['parts']['files'] ?? array() ), 'state', 'path' ) );
	}

	/** What the result of a step says, for a search in it. */
	private static function said( array $step ): string {
		return (string) json_encode( $step['result'] ?? null, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	/**
	 * The logo of T9-P1-1 (A) taken over (its main file 0640): the
	 * attachment, the run, the files and the meta of the files of A before
	 * the run, the bytes of the size of a new name.
	 */
	private static function replaced_a(): array {
		list( $a, $b ) = self::logo();
		chmod( self::uploads_root( 'a' ) . '/2026/10/logo.jpg', 0640 );
		$old   = self::uploads_of( 'a' );
		$metas = self::file_metas( $a );
		self::bytes_b( array( '2026/10/logo.jpg', '2026/10/logo-150x150.jpg' ) );
		$neu  = self::jpeg( 80, 60, array( 9, 99, 9 ) );
		$meta = wp_get_attachment_metadata( $a );
		$meta['sizes']['neu'] = array(
			'file'      => 'logo-neu-80x60.jpg',
			'width'     => 80,
			'height'    => 60,
			'mime-type' => 'image/jpeg',
		);
		self::b(
			array(
				array( 'op' => 'put_file', 'path' => '2026/10/logo-neu-80x60.jpg', 'bytes' => base64_encode( $neu ) ),
				array( 'op' => 'update_meta', 'post' => $b, 'key' => '_wp_attachment_metadata', 'value' => $meta ),
				array( 'op' => 'update_post', 'args' => array( 'ID' => $b, 'post_title' => 'Logo 2026' ) ),
			)
		);
		$run    = self::begun( self::planned( array( 'attachment:2026/10/logo.jpg' ) )['args'] );
		$closed = self::finish( (int) $run['run_id'] );
		self::assertSame( 'closed_done', $closed['state'], (string) json_encode( $closed ) );
		return array( $a, (int) $run['run_id'], $old, $metas, $neu );
	}

	/* ---------------------------------------------- T9-P1-1: taken over */

	/**
	 * T9-P1-1 (A). Prüft: ein Bild, dessen Hauptdatei und eine Grösse gleichen
	 *         Namens auf Staging neue Bytes haben, dazu eine Grösse neuen Namens
	 *         und ein neuer Titel: live danach bytegleich Staging, Meta nach den
	 *         Dateien, die alten Bytes in der Sicherung, der Modus der ersetzten
	 *         Datei wie vorher, der Ersatzvermerk je Pfad, und der Plan bucht je
	 *         ersetzter Datei das Grössere von neuer und alter Grösse doppelt.
	 * Sonst: Das ersetzte Bild käme nicht an, oder der Plan buchte zu wenig.
	 */
	public function testAnImageWhoseFilesChangedOnStagingIsReplacedWithItsBackupAndBooking(): void {
		list( $a, $b ) = self::logo();
		$old           = self::uploads_of( 'a' );
		$main          = self::uploads_root( 'a' ) . '/2026/10/logo.jpg';
		chmod( $main, 0640 );
		self::bytes_b( array( '2026/10/logo.jpg', '2026/10/logo-150x150.jpg' ) );
		$neu  = self::jpeg( 80, 60, array( 9, 99, 9 ) );
		$meta = wp_get_attachment_metadata( $a );
		$meta['sizes']['neu'] = array(
			'file'      => 'logo-neu-80x60.jpg',
			'width'     => 80,
			'height'    => 60,
			'mime-type' => 'image/jpeg',
		);
		self::b(
			array(
				array( 'op' => 'put_file', 'path' => '2026/10/logo-neu-80x60.jpg', 'bytes' => base64_encode( $neu ) ),
				array( 'op' => 'update_meta', 'post' => $b, 'key' => '_wp_attachment_metadata', 'value' => $meta ),
				array( 'op' => 'update_post', 'args' => array( 'ID' => $b, 'post_title' => 'Logo 2026' ) ),
			)
		);
		$staging = self::uploads_of( 'b' );
		$planned = self::planned( array( 'attachment:2026/10/logo.jpg' ) );
		// The preview names the files of this site the step replaces (the round over branch 9).
		$preview  = self::gated( 'wp_site_push', $planned['args'] );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		$replaces = array_values( array_filter( array_map( static fn( $s ) => $s['object']['replaces'] ?? null, $preview['preview']['steps'] ?? array() ) ) );
		self::assertCount( 1, $replaces, (string) json_encode( $preview ) );
		sort( $replaces[0] );
		self::assertSame( array( '2026/10/logo-150x150.jpg', '2026/10/logo.jpg' ), $replaces[0] );
		$booked  = 0;
		foreach ( array( '2026/10/logo.jpg', '2026/10/logo-150x150.jpg' ) as $path ) {
			$booked += max( filesize( self::uploads_root( 'b' ) . '/' . $path ), filesize( self::uploads_root( 'a' ) . '/' . $path ) );
		}
		$booked += strlen( $neu );
		$before  = \AB_MCP_Sync_Backup::size_of( \AB_MCP_Sync_Attachment_Writer::current( $a ) );
		$run     = self::begun( $planned['args'] );
		self::assertGreaterThanOrEqual( 2 * $booked + \AB_MCP_Sync_Push::JOURNAL_BYTES + $before, (int) AB_MCP_Sync_Run::get( (int) $run['run_id'] )['budget']['bytes'], 'Each file replaced books the larger of its sizes, twice.' );
		$closed = self::finish( (int) $run['run_id'] );
		$status = self::run_status( (int) $run['run_id'] );
		self::assertSame( 'closed_done', $closed['state'], json_encode( $closed ) . self::check_message( $status ) );
		$step = self::writes( $status )[0];
		self::assertSame(
			array(
				'2026/10/logo-150x150.jpg'   => 'replaced',
				'2026/10/logo-300x225.jpg'   => 'present',
				'2026/10/logo-neu-80x60.jpg' => 'laid',
				'2026/10/logo.jpg'           => 'replaced',
			),
			( static function ( array $s ): array {
				ksort( $s );
				return $s;
			} )( self::states( $step ) )
		);
		self::assertSame( $staging, self::uploads_of( 'a' ), 'Live byte for byte as staging.' );
		self::assertSame( 'Logo 2026', self::row_a( $a )['post_title'] );
		self::assertArrayHasKey( 'neu', unserialize( self::meta_a( $a, '_wp_attachment_metadata' )[0] )['sizes'], 'The meta after the files.' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
		foreach ( array( '2026/10/logo.jpg', '2026/10/logo-150x150.jpg' ) as $path ) {
			self::assertSame( $old[ $path ], hash_file( 'sha256', self::kept( self::journal( (int) $run['run_id'], $step ), $path ) ), "The old bytes of $path in the backup." );
			self::assertGreaterThan( 0, AB_MCP_Update_Log::replaced_at( 'upload', $path ), "The note of the replacement of $path." );
		}
		clearstatcache();
		self::assertSame( 0640, fileperms( $main ) & 0777, 'The mode of the file it replaces.' );
	}

	/**
	 * T9-P1-1 (B). Prüft: nur die Bytes der Hauptdatei anders, Datei-Meta gleich
	 *         (kein Meta-Teil): ersetzt, live bytegleich, alt gesichert, gebucht.
	 * Sonst: Ein reiner Bytewechsel käme nie an.
	 */
	public function testOnlyTheBytesOfTheMainFileDifferAndItIsReplaced(): void {
		list( $a ) = self::logo();
		$old       = self::uploads_of( 'a' );
		self::bytes_b( array( '2026/10/logo.jpg' ) );
		$staging = self::uploads_of( 'b' );
		$planned = self::planned( array( 'attachment:2026/10/logo.jpg' ) );
		$booked  = max( filesize( self::uploads_root( 'b' ) . '/2026/10/logo.jpg' ), filesize( self::uploads_root( 'a' ) . '/2026/10/logo.jpg' ) );
		$before  = \AB_MCP_Sync_Backup::size_of( \AB_MCP_Sync_Attachment_Writer::current( $a ) );
		$run     = self::begun( $planned['args'] );
		self::assertGreaterThanOrEqual( 2 * $booked + \AB_MCP_Sync_Push::JOURNAL_BYTES + $before, (int) AB_MCP_Sync_Run::get( (int) $run['run_id'] )['budget']['bytes'] );
		$closed = self::finish( (int) $run['run_id'] );
		$status = self::run_status( (int) $run['run_id'] );
		self::assertSame( 'closed_done', $closed['state'], json_encode( $closed ) . self::check_message( $status ) );
		$step = self::writes( $status )[0];
		self::assertSame( 'replaced', self::states( $step )['2026/10/logo.jpg'] );
		self::assertSame( array( 'row' ), array_column( $step['parts']['parts'], 'part' ), 'No part of the meta.' );
		self::assertSame( $staging, self::uploads_of( 'a' ) );
		self::assertSame( $old['2026/10/logo.jpg'], hash_file( 'sha256', self::kept( self::journal( (int) $run['run_id'], $step ), '2026/10/logo.jpg' ) ) );
	}

	/* ------------------------------------------ T9-P1-2: a path shared */

	/**
	 * T9-P1-2 (Z33 a). Prüft: seit dem Bericht nennt ein zweiter Live-Anhang einen
	 *         Pfad, den nur die alte Liste nennt: attachment:shared_path, nichts
	 *         gesichert, nichts geschrieben.
	 * Sonst: Ersetzt würde ein Satz, dessen Rückweg schon gesperrt ist.
	 */
	public function testAPathOnlyTheOldListNamesThatAnotherAttachmentNamesSinceTheReportLocks(): void {
		list( $a, $b ) = self::logo();
		$meta          = wp_get_attachment_metadata( $a );
		unset( $meta['sizes']['thumbnail'] );
		self::bytes_b( array( '2026/10/logo.jpg' ) );
		self::b( array( array( 'op' => 'update_meta', 'post' => $b, 'key' => '_wp_attachment_metadata', 'value' => $meta ) ) );
		$planned = self::planned( array( 'attachment:2026/10/logo.jpg' ) );
		$other   = self::upload_a( 'anders.jpg', 'image/jpeg', self::jpeg( 120, 90, array( 1, 2, 3 ) ) );
		$names   = wp_get_attachment_metadata( $other );
		$names['sizes']['geteilt'] = array(
			'file'      => 'logo-150x150.jpg',
			'width'     => 150,
			'height'    => 150,
			'mime-type' => 'image/jpeg',
		);
		wp_update_attachment_metadata( $other, $names );
		$files  = self::uploads_of( 'a' );
		$run_id = self::checked( $planned['args'] );
		self::finish( $run_id );
		$step = self::step( $run_id );
		self::assertSame( 'failed', $step['state'], (string) json_encode( $step['result'] ) );
		self::assertStringContainsString( 'attachment:shared_path', (string) $step['result']['message'] );
		self::assertStringContainsString( 'The attachment ' . $other . ' of this site names the file 2026/10/logo-150x150.jpg', (string) $step['result']['message'] );
		self::assertFalse( self::backed_up( $run_id, (int) $step['seq'] ), 'Nothing backed up.' );
		self::assertSame( $files, self::uploads_of( 'a' ), 'Nothing written.' );
	}

	/* ------------------------------------ T9-P1-3: another hand's change */

	/**
	 * T9-P1-3 (a). Prüft: die Live-Datei seit dem Plan von anderer Hand
	 *         geändert: der Schritt verweigert, sie behält ihre Bytes.
	 * Sonst: Eine live nachbearbeitete Datei ginge verloren.
	 */
	public function testAFileChangedSinceThePlanRefusesTheStep(): void {
		self::logo();
		self::bytes_b( array( '2026/10/logo.jpg' ) );
		$planned = self::planned( array( 'attachment:2026/10/logo.jpg' ) );
		$run_id  = self::checked( $planned['args'] );
		file_put_contents( self::uploads_root( 'a' ) . '/2026/10/logo.jpg', 'edited by another hand' );
		$files = self::uploads_of( 'a' );
		self::finish( $run_id );
		$step = self::step( $run_id );
		self::assertSame( 'failed', $step['state'], (string) json_encode( $step['result'] ) );
		self::assertStringContainsString( 'changed since the plan', (string) $step['result']['message'] );
		self::assertSame( $files, self::uploads_of( 'a' ), 'It keeps its bytes.' );
		self::assertFalse( self::backed_up( $run_id, (int) $step['seq'] ) );
	}

	/**
	 * The logo with two files of other bytes on staging, its run checked, and
	 * another hand that writes the target of the $nth file the replacer checks
	 * right before its rename() (the seam): the write step and the file.
	 */
	private static function changed_before_rename( int $nth ): array {
		list( $a ) = self::logo();
		self::bytes_b( array( '2026/10/logo.jpg', '2026/10/logo-150x150.jpg' ) );
		$planned = self::planned( array( 'attachment:2026/10/logo.jpg' ) );
		$run_id  = self::checked( $planned['args'] );
		$touched = '';
		AB_MCP_Test_Seam::install(
			\AB_MCP_Sync_Media_Replace::class,
			'naht_sync_media_replace',
			new \AB_MCP_Sync_Media_Replace_Calls(),
			array(
				array(
					'method' => 'plain',
					'nth'    => $nth,
					'kind'   => 'before',
					'before' => static function ( $method, $args ) use ( &$touched ) {
						$touched = (string) $args[0];
						file_put_contents( $touched, 'edited by another hand' );
					},
				),
			)
		);
		self::finish( $run_id );
		AB_MCP_Test_Seam::restore_all();
		$step = self::step( $run_id );
		self::assertStringContainsString( 'media:changed', (string) $step['result']['message'] );
		clearstatcache();
		self::assertSame( 'edited by another hand', file_get_contents( $touched ), 'It keeps the bytes of the other hand.' );
		return $step + array(
			'journal' => self::journal( $run_id, $step ),
			'a'       => $a,
			'touched' => substr( $touched, strlen( self::uploads_root( 'a' ) ) + 1 ),
		);
	}

	/**
	 * T9-P1-3 (b), erste Datei. Prüft: über die Testnaht nach der Sicherung, vor
	 *         ihrem rename() von anderer Hand geändert, noch nichts ersetzt:
	 *         media:changed, sie behält ihre Bytes, Schritt failed mit «Nothing
	 *         was written».
	 * Sonst: Eine live nachbearbeitete Datei ginge verloren.
	 */
	public function testTheFirstFileChangedRightBeforeItsRenameKeepsItsBytesAndTheStepFails(): void {
		$step    = self::changed_before_rename( 1 );
		$message = (string) $step['result']['message'];
		self::assertSame( 'failed', $step['state'], $message );
		self::assertStringContainsString( 'Nothing was written', $message );
		self::assertNotContains( 'replaced', self::states( $step ) );
		self::assertSame( 0, AB_MCP_Update_Log::replaced_at( 'upload', $step['touched'] ), 'No note of a replacement for a file that keeps its bytes (Codex round over P1 and P2, g).' );
	}

	/**
	 * T9-P1-3 (b), zweite Datei. Prüft: nach einer ersetzten Datei die zweite vor
	 *         ihrem rename() geändert: media:changed, sie behält ihre Bytes,
	 *         Schritt unclear, die Meldung nennt die ersetzte Datei und die
	 *         Sicherung, nie «Nothing was written».
	 * Sonst: Eine live nachbearbeitete Datei ginge verloren, oder ein halb
	 *        ersetztes Bild hiesse «nichts geschrieben».
	 */
	public function testTheSecondFileChangedRightBeforeItsRenameKeepsItsBytesAndTheStepIsUnclear(): void {
		$step    = self::changed_before_rename( 2 );
		$message = (string) $step['result']['message'];
		self::assertSame( 'unclear', $step['state'], $message );
		self::assertStringNotContainsString( 'Nothing was written', $message );
		self::assertStringContainsString( 'The step replaced 1 file of the attachment', $message );
		self::assertNotSame( '', (string) ( $step['journal']['kept'] ?? '' ) );
		self::assertStringContainsString( (string) $step['journal']['kept'], $message, 'The place of the backup.' );
		self::assertSame( 'unclear', self::pair_state( $step['a'] ), 'The pair unclear as well (Codex round over P1 and P2, a).' );
	}

	/**
	 * Codex-Runde über P1 und P2 (HOCH), vorwärts. Prüft: nach Sicherung und
	 *         Standprüfung, unmittelbar vor dem rename() der ersten Datei, nennt
	 *         ein zweiter Anhang ihren Pfad: attachment:shared_path, die Datei
	 *         behält ihre Bytes, Schritt failed, nichts ersetzt, kein Vermerk.
	 * Sonst: Das Bild des anderen Anhangs würde überschrieben.
	 */
	public function testAPathAnotherAttachmentNamesRightBeforeItsRenameKeepsItsBytes(): void {
		self::logo();
		self::bytes_b( array( '2026/10/logo.jpg', '2026/10/logo-150x150.jpg' ) );
		$planned = self::planned( array( 'attachment:2026/10/logo.jpg' ) );
		$other   = self::upload_a( 'anders.jpg', 'image/jpeg', self::jpeg( 120, 90, array( 1, 2, 3 ) ) );
		$run_id  = self::checked( $planned['args'] );
		$files   = self::uploads_of( 'a' );
		$named   = '';
		self::before_call(
			'plain',
			1,
			static function ( $method, $args ) use ( $other, &$named ) {
				$named = basename( (string) $args[0] );
				self::names( $other, $named );
			}
		);
		self::finish( $run_id );
		AB_MCP_Test_Seam::restore_all();
		$step    = self::step( $run_id );
		$message = (string) $step['result']['message'];
		self::assertSame( 'failed', $step['state'], $message );
		self::assertStringContainsString( 'attachment:shared_path', $message );
		self::assertStringContainsString( 'The attachment ' . $other . ' of this site names the file 2026/10/' . $named . ' since the check of the set', $message );
		self::assertSame( $files, self::uploads_of( 'a' ), 'Every file keeps its bytes, no temporary file left.' );
		self::assertSame( 0, AB_MCP_Update_Log::replaced_at( 'upload', '2026/10/' . $named ) );
	}

	/**
	 * T9-P1-3 (c). Prüft: nach der Live-Prüfung des Schritts, vor dem Legen der
	 *         Dateien (am Journal voraus) von anderer Hand geändert: media:changed,
	 *         Schritt failed, nichts gesichert, die Bytes bleiben.
	 * Sonst: Die fremde Änderung würde zum neuen was und ginge verloren.
	 */
	public function testAFileChangedAfterTheCheckOfTheStepAndBeforeItsFilesKeepsItsBytes(): void {
		self::logo();
		self::bytes_b( array( '2026/10/logo.jpg' ) );
		$planned = self::planned( array( 'attachment:2026/10/logo.jpg' ) );
		$run_id  = self::checked( $planned['args'] );
		$main    = self::uploads_root( 'a' ) . '/2026/10/logo.jpg';
		$steps   = AB_MCP_Sync_Schema::table( 'steps' );
		$done    = false;
		add_filter(
			'query',
			static function ( $query ) use ( &$done, $main, $steps ) {
				if ( ! $done && 0 === stripos( ltrim( (string) $query ), 'UPDATE' ) && false !== strpos( (string) $query, $steps ) && false !== strpos( (string) $query, 'step-0' ) ) {
					$done = true;
					file_put_contents( $main, 'edited by another hand' );
				}
				return $query;
			}
		);
		self::finish( $run_id );
		remove_all_filters( 'query' );
		self::assertTrue( $done, 'The other hand wrote as the journal went ahead.' );
		$step = self::step( $run_id );
		self::assertSame( 'failed', $step['state'], (string) json_encode( $step['result'] ) );
		self::assertStringContainsString( 'media:changed', (string) $step['result']['message'] );
		self::assertFalse( self::backed_up( $run_id, (int) $step['seq'] ), 'Nothing backed up.' );
		clearstatcache();
		self::assertSame( 'edited by another hand', file_get_contents( $main ) );
	}

	/* ------------------------------ T9-P1-4: a backup that does not read */

	/**
	 * T9-P1-4 (Z33 c, Naht). Prüft: die Sicherung liest nicht zurück: nichts
	 *         ersetzt, media:no_backup.
	 * Sonst: Überschrieben ohne Rückweg.
	 */
	public function testABackupThatDoesNotReadBackReplacesNothing(): void {
		self::logo();
		self::bytes_b( array( '2026/10/logo.jpg' ) );
		$planned = self::planned( array( 'attachment:2026/10/logo.jpg' ) );
		$files   = self::uploads_of( 'a' );
		$run_id  = self::checked( $planned['args'] );
		AB_MCP_Test_Seam::install(
			\AB_MCP_Sync_Media_Replace::class,
			'naht_sync_media_replace',
			new \AB_MCP_Sync_Media_Replace_Calls(),
			array(
				array(
					'method' => 'hash_file',
					'nth'    => 1,
					'kind'   => 'return',
					'value'  => false,
				),
			)
		);
		self::finish( $run_id );
		$step = self::step( $run_id );
		self::assertSame( 'failed', $step['state'], (string) json_encode( $step['result'] ) );
		self::assertStringContainsString( 'media:no_backup', (string) $step['result']['message'] );
		self::assertNotContains( 'replaced', self::states( $step ) );
		self::assertSame( $files, self::uploads_of( 'a' ), 'Nothing replaced.' );
	}

	/* -------------------------------------- T9-P1-5: stopped, then changed */

	/**
	 * T9-P1-5 (a). Prüft: Abbruch nach der zweiten ersetzten Datei (rename, hart):
	 *         der Lauf unterbrochen, das Journal nennt je Datei replaced, replacing
	 *         und planned und die Sicherung, keine Meta geschrieben (der Rückweg
	 *         danach: T9-P2-4).
	 * Sonst: Ein halb ersetztes Bild bliebe unbenannt.
	 */
	public function testAnAbortAfterAFileReplacedLeavesTheJournal(): void {
		self::aborted();
	}

	/**
	 * The logo with three files of other bytes on staging, its run aborted
	 * after the second file replaced (rename, hard), the journal checked: the
	 * attachment, the run, the paths, the files and the meta of the files of
	 * A and the state of its pair before the run.
	 */
	private static function aborted( array $paths = array( '2026/10/logo-150x150.jpg', '2026/10/logo-300x225.jpg', '2026/10/logo.jpg' ), array $states = array( 'replaced', 'replacing', 'planned' ), array $drop = array() ): array {
		list( $a, $b ) = self::logo();
		$old           = self::uploads_of( 'a' );
		$metas         = self::file_metas( $a );
		$pair          = self::pair_state( $a );
		if ( array() !== $drop ) {
			// Sizes only the old list of A names: the meta of B without them.
			$meta = wp_get_attachment_metadata( $a );
			foreach ( $drop as $size ) {
				unset( $meta['sizes'][ $size ] );
			}
			self::b( array( array( 'op' => 'update_meta', 'post' => $b, 'key' => '_wp_attachment_metadata', 'value' => $meta ) ) );
		}
		self::bytes_b( $paths );
		$planned = self::planned( array( 'attachment:2026/10/logo.jpg' ) );
		$run_id  = self::checked( $planned['args'] );
		$abort   = AB_MCP_IT_Process::abort(
			'a',
			array(
				'require' => array( AB_MCP_DIR . 'includes/sync/class-sync-push.php' ),
				'seams'   => array(
					array(
						'owner'    => 'AB_MCP_Sync_Media_Replace',
						'property' => 'naht_sync_media_replace',
						'real'     => 'AB_MCP_Sync_Media_Replace_Calls',
						'faults'   => array(
							array(
								'method' => 'rename',
								'nth'    => 2,
								'kind'   => 'abort',
								'when'   => 'after',
								'point'  => 'R2',
								'mode'   => 'no_shutdown',
							),
						),
					),
				),
				'calls'   => array(
					array(
						'call'   => 'AB_MCP_Sync_Run::get',
						'args'   => array( $run_id ),
						'as'     => 'run',
						'expect' => 'result',
					),
					array(
						'call' => 'AB_MCP_Sync_Engine::next',
						'args' => array( '$run' ),
					),
				),
			)
		);
		self::assertSame( array( 'R2', 9 ), array( $abort['point'], $abort['run']['signal'] ) );
		update_option( AB_MCP_Change_Lock::OPTION, (string) ( time() - AB_MCP_Change_Lock::TIMEOUT - 1 ) );
		self::assertSame( 'interrupted', self::run_status( $run_id )['state'] );
		$step    = self::step( $run_id );
		$journal = self::journal( $run_id, $step );
		self::assertSame( $states, array_values( array_intersect_key( array_column( $journal['files'], 'state', 'path' ), array_flip( $paths ) ) ), (string) json_encode( $journal['files'] ) );
		self::assertNotSame( '', (string) ( $journal['kept'] ?? '' ), 'The journal names the backup.' );
		self::assertSame( array( 'planned' ), array_values( array_unique( array_column( $step['parts']['parts'], 'state' ) ) ), 'No meta written.' );
		return array( $a, $run_id, $paths, $old, $metas, $pair );
	}

	/**
	 * T9-P1-5 (b). Prüft: Fall B ganz ersetzt, dann ändert ein Hook am Zeilenaufruf
	 *         (edit_attachment, wie ein Bildoptimierer) die Hauptdatei nochmals:
	 *         Schritt und Paar unclear, nie failed; die Meldung nennt die ersetzte
	 *         Datei und die Sicherung, nicht «Nothing was written».
	 * Sonst: Ein ersetztes Bild hiesse «nichts geschrieben».
	 */
	public function testAHookThatChangesTheReplacedFileAtTheRowLeavesTheStepUnclear(): void {
		list( $a ) = self::logo();
		self::bytes_b( array( '2026/10/logo.jpg' ) );
		$planned = self::planned( array( 'attachment:2026/10/logo.jpg' ) );
		$run_id  = self::checked( $planned['args'] );
		$main    = self::uploads_root( 'a' ) . '/2026/10/logo.jpg';
		add_action(
			'edit_attachment',
			static function () use ( $main ) {
				file_put_contents( $main, 'optimised', FILE_APPEND );
			}
		);
		self::finish( $run_id );
		remove_all_actions( 'edit_attachment' );
		$step    = self::step( $run_id );
		$message = (string) $step['result']['message'];
		self::assertSame( 'unclear', $step['state'], $message );
		self::assertStringContainsString( 'The step replaced 1 file of the attachment', $message );
		$kept    = (string) ( self::journal( $run_id, $step )['kept'] ?? '' );
		self::assertNotSame( '', $kept );
		self::assertStringContainsString( $kept, $message );
		self::assertStringNotContainsString( 'Nothing was written', $message );
		self::assertSame( 'unclear', AB_MCP_Sync_Pairs::find_live( \AB_MCP_Sync_Anchor::active()['source_id'], 'attachment', (string) $a )['state'] ?? null );
	}

	/* ---------------------------------- T9-P2-1: the way back of the set */

	/**
	 * T9-P2-1 (A). Prüft: wp_site_revert legt Hauptdatei, Variante und die drei
	 *         Meta bytegleich wie vor dem Lauf hin, den Modus wie vorher; die neu
	 *         gelegte Variante bleibt und steht als eigene Datei in der Antwort;
	 *         das Journal des Rückwegs nennt jede Datei back.
	 * Sonst: Das alte Bild käme nicht zurück.
	 */
	public function testTheWayBackPutsTheReplacedFilesAndTheirMetaBackAsBeforeTheRun(): void {
		list( $a, $run_id, $old, $metas, $neu ) = self::replaced_a();
		$back = self::reverted( self::back( $run_id ) );
		self::assertSame( 'done', $back['state'], self::said( $back ) );
		$files = $old + array( '2026/10/logo-neu-80x60.jpg' => hash( 'sha256', $neu ) );
		ksort( $files );
		self::assertSame( $files, self::uploads_of( 'a' ), 'Main file and size as before the run, the new size stays.' );
		self::assertSame( $metas, self::file_metas( $a ), 'The three meta as before the run.' );
		self::assertSame( 'Logo', self::row_a( $a )['post_title'] );
		self::assertContains( '2026/10/logo-neu-80x60.jpg', array_column( $back['result']['files'] ?? array(), 'path' ), 'The new size named as a file of its own.' );
		self::assertSame(
			array(
				'2026/10/logo-150x150.jpg' => 'back',
				'2026/10/logo.jpg'         => 'back',
			),
			$back['files_back']
		);
		clearstatcache();
		self::assertSame( 0640, fileperms( self::uploads_root( 'a' ) . '/2026/10/logo.jpg' ) & 0777, 'The mode as before.' );
	}

	/**
	 * T9-P2-1 (B). Prüft: nur die Bytes der Hauptdatei anders: der Rückweg legt sie
	 *         bytegleich zurück, ohne Meta-Glied.
	 * Sonst: Ein reiner Bytewechsel käme nie zurück.
	 */
	public function testTheWayBackPutsTheMainFileBackWhereOnlyItsBytesDiffered(): void {
		list( $a ) = self::logo();
		$old       = self::uploads_of( 'a' );
		$metas     = self::file_metas( $a );
		self::bytes_b( array( '2026/10/logo.jpg' ) );
		$run = self::begun( self::planned( array( 'attachment:2026/10/logo.jpg' ) )['args'] );
		self::assertSame( 'closed_done', self::finish( (int) $run['run_id'] )['state'] );
		$back = self::reverted( self::back( (int) $run['run_id'] ) );
		self::assertSame( 'done', $back['state'], self::said( $back ) );
		self::assertSame( $old, self::uploads_of( 'a' ) );
		self::assertSame( $metas, self::file_metas( $a ) );
		self::assertSame( array( 'row' ), array_column( $back['result']['parts'] ?? array(), 'part' ), 'No part of the meta.' );
		self::assertSame( array( '2026/10/logo.jpg' => 'back' ), $back['files_back'] );
	}

	/* ---------------------------------- T9-P2-2: changed since the run */

	/**
	 * T9-P2-2 (F42). Prüft: eine ersetzte Variante seither von anderer Hand
	 *         geändert: keine Datei und keine Meta zurück, Paar ungeklärt,
	 *         benannt.
	 * Sonst: Die spätere Änderung würde überschrieben.
	 */
	public function testAReplacedSizeAnotherHandChangedSinceTheRunKeepsEveryFileAndMeta(): void {
		list( $a, $run_id ) = self::replaced_a();
		file_put_contents( self::uploads_root( 'a' ) . '/2026/10/logo-150x150.jpg', self::jpeg( 150, 150, array( 7, 7, 7 ) ) );
		$files = self::uploads_of( 'a' );
		$metas = self::file_metas( $a );
		$back  = self::reverted( self::back( $run_id ) );
		$said  = self::said( $back );
		self::assertSame( 'unclear', $back['state'], $said );
		self::assertSame( $files, self::uploads_of( 'a' ), 'No file back, the change of the other hand kept.' );
		self::assertSame( $metas, self::file_metas( $a ), 'No meta back.' );
		self::assertStringContainsString( '2026/10/logo-150x150.jpg', $said );
		self::assertSame( 'unclear', self::pair_state( $a ) );
	}

	/* -------------------------------- T9-P2-3: a path named since the run */

	/**
	 * T9-P2-3 (F42). Prüft: ein zweiter Anhang nennt seither einen Pfad des Satzes:
	 *         nichts zurück, der Anhang benannt, Paar ungeklärt (die Rechte der
	 *         Gruppe in Free fragen vor dem Eingang; named_by() in back danach).
	 * Sonst: Sein Bild würde durch das alte ersetzt.
	 */
	public function testAPathAnotherAttachmentNamesSinceTheRunKeepsEveryFileAndMeta(): void {
		list( $a, $run_id ) = self::replaced_a();
		$other              = self::upload_a( 'anders.jpg', 'image/jpeg', self::jpeg( 120, 90, array( 1, 2, 3 ) ) );
		$names              = wp_get_attachment_metadata( $other );
		$names['sizes']['geteilt'] = array(
			'file'      => 'logo-150x150.jpg',
			'width'     => 150,
			'height'    => 150,
			'mime-type' => 'image/jpeg',
		);
		wp_update_attachment_metadata( $other, $names );
		$files = self::uploads_of( 'a' );
		$metas = self::file_metas( $a );
		$back  = self::reverted( self::back( $run_id ) );
		$said  = self::said( $back );
		self::assertSame( 'unclear', $back['state'], $said );
		self::assertStringContainsString( 'The file 2026/10/logo-150x150.jpg cannot be named again: the attachment ' . $other . ' of this site names it as well', $said );
		self::assertSame( $files, self::uploads_of( 'a' ), 'Nothing back.' );
		self::assertSame( $metas, self::file_metas( $a ) );
		self::assertSame( 'unclear', self::pair_state( $a ) );
	}

	/**
	 * Codex-Runde über P1 und P2 (HOCH), Rückweg. Prüft: nach der Prüfung des
	 *         Satzes, vor dem ersten rename() des Rückwegs, nennt ein zweiter
	 *         Anhang den Pfad: wie ein Nein, nichts zurück, keine temporäre Datei,
	 *         jede Datei written.
	 * Sonst: Das Bild des anderen Anhangs würde durch das alte ersetzt.
	 */
	public function testAPathAnotherAttachmentNamesRightBeforeTheRenameOfTheWayBackKeepsEveryFile(): void {
		list( $a, $run_id ) = self::replaced_a();
		$other              = self::upload_a( 'anders.jpg', 'image/jpeg', self::jpeg( 120, 90, array( 1, 2, 3 ) ) );
		$files              = self::uploads_of( 'a' );
		$metas              = self::file_metas( $a );
		self::before_call(
			'step',
			1,
			static function () use ( $other ) {
				self::names( $other, 'logo-150x150.jpg' );
			}
		);
		$back = self::reverted( self::back( $run_id ) );
		AB_MCP_Test_Seam::restore_all();
		$said = self::said( $back );
		self::assertSame( 'unclear', $back['state'], $said );
		self::assertStringContainsString( 'The attachment ' . $other . ' of this site names the file 2026/10/logo-150x150.jpg since the check of the set', $said );
		self::assertSame( $files, self::uploads_of( 'a' ), 'Nothing back, no temporary file left.' );
		self::assertSame( $metas, self::file_metas( $a ) );
		self::assertSame(
			array(
				'2026/10/logo-150x150.jpg' => 'written',
				'2026/10/logo.jpg'         => 'written',
			),
			$back['files_back']
		);
	}

	/**
	 * Codex-Runde über P1 und P2 (niedrig). Prüft: die Sicherung der zweiten
	 *         Datei liest auf dem Rückweg nicht als was: nichts zurück, und die
	 *         schon bereitgestellte temporäre Kopie der ersten Datei ist weg.
	 * Sonst: Eine temporäre Datei bliebe im Upload-Ordner liegen.
	 */
	public function testABackupThatDoesNotReadBackOnTheWayBackLeavesNoTemporaryFile(): void {
		list( , $run_id ) = self::replaced_a();
		file_put_contents( self::kept( self::journal( $run_id, self::step( $run_id ) ), '2026/10/logo.jpg' ), 'not the old version' );
		$files = self::uploads_of( 'a' );
		$back  = self::reverted( self::back( $run_id ) );
		$said  = self::said( $back );
		self::assertSame( 'unclear', $back['state'], $said );
		self::assertStringContainsString( 'media:no_backup', $said );
		self::assertSame( $files, self::uploads_of( 'a' ), 'Nothing back, no temporary file left.' );
	}

	/* ------------------------------------ T9-P2-4: way (b) after an abort */

	/**
	 * T9-P2-4 (a). Prüft: nach dem Abbruch aus T9-P1-5 legt Weg (b) die ersetzten
	 *         Dateien zurück, alles bytegleich wie vor dem Lauf, Paar auf dem
	 *         Stand von vorher.
	 * Sonst: Kein Weg zurück nach einem Abbruch mitten im Satz.
	 */
	public function testTheWayBackOfAnAbortedRunPutsTheReplacedFilesBack(): void {
		list( $a, $run_id, , $old, $metas, $pair ) = self::aborted();
		$back = self::reverted( self::back( $run_id ) );
		self::assertSame( 'done', $back['state'], self::said( $back ) );
		self::assertSame( $old, self::uploads_of( 'a' ), 'Every file as before the run.' );
		self::assertSame( $metas, self::file_metas( $a ) );
		self::assertSame(
			array(
				'2026/10/logo-150x150.jpg' => 'back',
				'2026/10/logo-300x225.jpg' => 'back',
			),
			$back['files_back']
		);
		self::assertSame( $pair, self::pair_state( $a ), 'The pair as before the run.' );
	}

	/**
	 * T9-P2-4 (b). Prüft: die ersetzte Datei seit dem Abbruch von anderer Hand
	 *         geändert (ein gültiges Bild, so prüft nur der Ersetzer den
	 *         geschriebenen Stand): nichts überschrieben, nichts zurück, ungeklärt,
	 *         kein Paarstand zurück.
	 * Sonst: Die spätere Änderung ginge verloren.
	 */
	public function testAFileAnotherHandChangedSinceTheAbortKeepsEveryFile(): void {
		list( $a, $run_id, $paths ) = self::aborted();
		file_put_contents( self::uploads_root( 'a' ) . '/' . $paths[0], self::jpeg( 150, 150, array( 7, 7, 7 ) ) );
		$files = self::uploads_of( 'a' );
		$back  = self::reverted( self::back( $run_id ) );
		$said  = self::said( $back );
		self::assertSame( 'unclear', $back['state'], $said );
		self::assertSame( $files, self::uploads_of( 'a' ), 'Nothing written over, nothing put back.' );
		self::assertStringContainsString( 'media:changed', $said );
		self::assertStringContainsString( $paths[0], $said );
		self::assertSame( 'unclear', self::pair_state( $a ), 'No state of the pair put back.' );
	}

	/**
	 * Codex-Runde über P1 und P2 (c). Prüft: nach einem Abbruch vor files_seen
	 *         ersetzt eine andere Hand eine Grösse, die vor dem Lauf gleich war
	 *         (present), durch ein gültiges Bild: nichts überschrieben, nichts
	 *         zurück, ungeklärt, benannt.
	 * Sonst: Der Rückweg meldete done, und die Änderung bliebe ungeprüft.
	 */
	public function testASizeTheRunFoundAsItsTargetAndAnotherHandReplacedSinceTheAbortKeepsEveryFile(): void {
		list( $a, $run_id ) = self::aborted( array( '2026/10/logo-150x150.jpg', '2026/10/logo.jpg' ), array( 'replaced', 'replacing' ) );
		file_put_contents( self::uploads_root( 'a' ) . '/2026/10/logo-300x225.jpg', self::jpeg( 300, 225, array( 7, 7, 7 ) ) );
		$files = self::uploads_of( 'a' );
		$back  = self::reverted( self::back( $run_id ) );
		$said  = self::said( $back );
		self::assertSame( 'unclear', $back['state'], $said );
		self::assertStringContainsString( 'media:changed', $said );
		self::assertStringContainsString( '2026/10/logo-300x225.jpg', $said );
		self::assertSame( $files, self::uploads_of( 'a' ), 'Nothing written over, nothing put back.' );
		self::assertSame( 'unclear', self::pair_state( $a ) );
	}

	/**
	 * Runde über Zweig 9 (zweiter MITTEL-Befund). Prüft: nennt allein die alte
	 *         Liste eine Grösse, hat sie ihren Stand im Dateijournal; ersetzt
	 *         eine andere Hand sie nach einem Abbruch vor files_seen durch ein
	 *         gültiges Bild: nichts überschrieben, nichts zurück, ungeklärt,
	 *         benannt, kein Paarstand zurück. Seit Grenze 9 (F5, umgestellt) ist
	 *         die Grösse, die keine Zeile nennt, im Journal planned für die
	 *         Sicherung (retire), mit was, statt present; der Abbruch kommt vor
	 *         ihr, der Rückweg hält den Satz wie vorher.
	 * Sonst: Der Rückweg meldete done und nennte die geänderte Datei wieder.
	 */
	public function testASizeOnlyTheOldListNamesThatAnotherHandReplacedSinceTheAbortKeepsEveryFile(): void {
		list( $a, $run_id ) = self::aborted( array( '2026/10/logo-300x225.jpg', '2026/10/logo.jpg' ), array( 'replaced', 'replacing' ), array( 'thumbnail' ) );
		$journal = self::journal( $run_id, self::step( $run_id ) );
		self::assertSame( 'planned', array_column( $journal['files'], 'state', 'path' )['2026/10/logo-150x150.jpg'] ?? null, (string) json_encode( $journal['files'] ) );
		file_put_contents( self::uploads_root( 'a' ) . '/2026/10/logo-150x150.jpg', self::jpeg( 150, 150, array( 7, 7, 7 ) ) );
		$files = self::uploads_of( 'a' );
		$back  = self::reverted( self::back( $run_id ) );
		$said  = self::said( $back );
		self::assertSame( 'unclear', $back['state'], $said );
		self::assertStringContainsString( 'media:changed', $said );
		self::assertStringContainsString( '2026/10/logo-150x150.jpg', $said );
		self::assertSame( $files, self::uploads_of( 'a' ), 'Nothing written over, nothing put back.' );
		self::assertSame( 'unclear', self::pair_state( $a ) );
	}

	/* ------------------------------ T9-P2-5: a rename of the way back fails */

	/**
	 * T9-P2-5 (Testnaht). Prüft: rename() der zweiten Datei scheitert auf dem
	 *         Rückweg: nichts Weiteres, Journal Datei 1 back, Datei 2 written,
	 *         keine Meta zurück, keine temporäre Datei liegen geblieben, Paar
	 *         ungeklärt mit dem Ort der Sicherung.
	 * Sonst: Ein halb zurückgelegtes Bild gälte als zurück.
	 */
	public function testARenameThatFailsOnTheWayBackStopsThereAndNoMetaGoesBack(): void {
		list( $a, $run_id, $old ) = self::replaced_a();
		$metas = self::file_metas( $a );
		$files = self::uploads_of( 'a' );
		AB_MCP_Test_Seam::install(
			\AB_MCP_Sync_Media_Replace::class,
			'naht_sync_media_replace',
			new \AB_MCP_Sync_Media_Replace_Calls(),
			array(
				array(
					'method' => 'rename',
					'nth'    => 2,
					'kind'   => 'return',
					'value'  => false,
				),
			)
		);
		$back = self::reverted( self::back( $run_id ) );
		AB_MCP_Test_Seam::restore_all();
		$said = self::said( $back );
		self::assertSame( 'unclear', $back['state'], $said );
		self::assertSame(
			array(
				'2026/10/logo-150x150.jpg' => 'back',
				'2026/10/logo.jpg'         => 'written',
			),
			$back['files_back']
		);
		$files['2026/10/logo-150x150.jpg'] = $old['2026/10/logo-150x150.jpg'];
		self::assertSame( $files, self::uploads_of( 'a' ), 'The first file back, the second as the run wrote it, no temporary file left.' );
		self::assertSame( $metas, self::file_metas( $a ), 'No part of the meta back.' );
		self::assertSame( 'unclear', self::pair_state( $a ) );
		$kept = (string) ( self::journal( $run_id, self::step( $run_id ) )['kept'] ?? '' );
		self::assertNotSame( '', $kept );
		self::assertStringContainsString( $kept, $said, 'The place of the backup.' );
		self::assertStringNotContainsString( 'plan the way back again', $said, 'This way back counts as taken (the round over branch 9).' );
	}

	/**
	 * Runde über Zweig 9 (dritter MITTEL-Befund). Prüft: die erste Datei geht
	 *         zurück und liest zurück, das Speichern von back scheitert: die
	 *         Meldung nennt sie als zurückgelegt und das Journal als nicht
	 *         nachgeführt, nie «not put back»; die zweite Datei bleibt, wie der
	 *         Lauf sie schrieb.
	 * Sonst: Die Antwort nennte eine zurückgelegte Datei als nicht zurückgelegt.
	 */
	public function testAJournalThatIsNotSavedAfterAFileWentBackNamesTheFileAsBack(): void {
		list( $a, $run_id, $old ) = self::replaced_a();
		$files = self::uploads_of( 'a' );
		AB_MCP_Test_Seam::install(
			\AB_MCP_Sync_Media_Replace::class,
			'naht_sync_media_replace',
			new \AB_MCP_Sync_Media_Replace_Calls(),
			array(
				array(
					'method' => 'journal',
					'nth'    => 3,
					'kind'   => 'return',
					'value'  => false,
				),
			)
		);
		$back = self::reverted( self::back( $run_id ) );
		AB_MCP_Test_Seam::restore_all();
		$said = self::said( $back );
		self::assertSame( 'unclear', $back['state'], $said );
		self::assertStringContainsString( 'The old version of the file 2026/10/logo-150x150.jpg is back in its place and reads as before the run, but the journal of the step of the way back could not be saved with that', $said );
		self::assertStringNotContainsString( 'so it and the files after it are not put back', $said );
		self::assertStringNotContainsString( 'plan the way back again', $said );
		$files['2026/10/logo-150x150.jpg'] = $old['2026/10/logo-150x150.jpg'];
		self::assertSame( $files, self::uploads_of( 'a' ), 'The first file back, the second as the run wrote it, no temporary file left.' );
		self::assertSame( 'unclear', self::pair_state( $a ) );
	}

	/* --------------------------- Z8b limit 9: the old sizes into the backup */

	/**
	 * The logo with its thumbnail (A) and its medium size (B); on staging the
	 * medium size dropped from its meta, with $changed other bytes for the
	 * thumbnail and a size of a new name (C): the attachment, the files of A
	 * before, the arguments of the plan; with $page a new page of staging in
	 * the plan as well, whose content shows B.
	 */
	private static function sizes_dropped( bool $changed, ?string $page = null ): array {
		list( $a, $b ) = self::logo();
		$old           = self::uploads_of( 'a' );
		if ( null !== $page ) {
			self::on_b( array( 'post_title' => 'Galerie', 'post_name' => $page, 'post_status' => 'publish', 'post_type' => 'page', 'post_content' => '<img src="/wp-content/uploads/2026/10/logo-300x225.jpg">' ) );
		}
		$meta          = wp_get_attachment_metadata( $a );
		unset( $meta['sizes']['medium'] );
		$steps = array();
		if ( $changed ) {
			self::bytes_b( array( '2026/10/logo-150x150.jpg' ) );
			$meta['sizes']['neu'] = array(
				'file'      => 'logo-neu-80x60.jpg',
				'width'     => 80,
				'height'    => 60,
				'mime-type' => 'image/jpeg',
			);
			$steps[] = array( 'op' => 'put_file', 'path' => '2026/10/logo-neu-80x60.jpg', 'bytes' => base64_encode( self::jpeg( 80, 60, array( 9, 99, 9 ) ) ) );
		}
		$steps[] = array( 'op' => 'update_meta', 'post' => $b, 'key' => '_wp_attachment_metadata', 'value' => $meta );
		self::b( $steps );
		return array( $a, $old, self::planned( array_merge( array( 'attachment:2026/10/logo.jpg' ), null === $page ? array() : array( 'post:' . $page ) ) )['args'] );
	}

	/** The object of the one write step of a preview. */
	private static function shown_object( array $args ): array {
		$preview = self::gated( 'wp_site_push', $args );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		$objects = array_values( array_filter( array_map( static fn( $s ) => $s['object'] ?? null, $preview['preview']['steps'] ?? array() ) ) );
		self::assertCount( 1, $objects, (string) json_encode( $preview ) );
		return $objects[0];
	}

	/**
	 * Z8b limit 9 (plan §2 Nr. 9, $changed true; F5 «A gleich, nur B entfällt»,
	 * false). Prüft: die Grösse B (medium), die die Liste hier nennt und die von
	 * Staging nicht mehr, nennt keine Zeile: die Vorschau nennt sie in retires,
	 * der Lauf legt sie in die Sicherung des Schritts (Kopie bytegleich, unter
	 * uploads fort, Journal retired), A wird ersetzt bzw. bleibt; der Rückweg
	 * legt B bytegleich zurück, wo ihr Platz leer ist.
	 * Sonst: Alte Grössen blieben nach jedem Relaunch verwaist liegen, oder eine
	 *         Grösse ginge ohne Sicherung und Rückweg.
	 */
	#[DataProvider( 'sizeDroppedCases' )]
	public function testAnOldSizeNothingNamesGoesIntoTheBackupAndTheWayBackPutsItBack( bool $changed ): void {
		list( , $old, $args ) = self::sizes_dropped( $changed );
		$medium                = '2026/10/logo-300x225.jpg';
		self::assertSame( array( $medium ), self::shown_object( $args )['retires'] ?? null, 'The preview names B in retires.' );
		$run    = self::begun( $args );
		$closed = self::finish( (int) $run['run_id'] );
		self::assertSame( 'closed_done', $closed['state'], (string) json_encode( $closed ) );
		$step    = self::step( (int) $run['run_id'] );
		$journal = self::journal( (int) $run['run_id'], $step );
		self::assertSame( 'retired', array_column( $journal['files'], 'state', 'path' )[ $medium ] ?? null, (string) json_encode( $journal['files'] ) );
		self::assertArrayNotHasKey( $medium, self::uploads_of( 'a' ), 'B is gone from the uploads.' );
		self::assertSame( $old[ $medium ], hash_file( 'sha256', self::kept( $journal, $medium ) ), 'B in the backup of the step, byte for byte.' );
		self::assertSame( $changed ? 'replaced' : 'present', array_column( $journal['files'], 'state', 'path' )['2026/10/logo-150x150.jpg'] ?? null );
		$back = self::reverted( self::back( (int) $run['run_id'] ) );
		self::assertSame( 'done', $back['state'], self::said( $back ) );
		self::assertSame( 'back', $back['files_back'][ $medium ] ?? null, (string) json_encode( $back['files_back'] ) );
		self::assertSame( $old[ $medium ], self::uploads_of( 'a' )[ $medium ] ?? null, 'The way back puts B back, byte for byte.' );
	}

	public static function sizeDroppedCases(): array {
		return array(
			'A replaced, C new' => array( true ),
			'A the same'        => array( false ),
		);
	}

	/**
	 * Z8b limit 9 (plan §2 Nr. 9; F5 «_elementor_data nennt B als
	 * 2026\/10\/…»; Codex zu F5, 6: Titel und guid). Prüft: nennt ein Beitrag
	 * (Inhalt, Titel oder guid) oder ein Meta-Wert die Grösse B (auch als Pfad
	 * mit \/ in JSON), bleibt sie liegen: die Vorschau nennt sie in stays,
	 * nicht in retires, und nach dem Lauf liegt sie bytegleich da.
	 * Sonst: Live fehlte ein Bild, das ein Inhalt noch zeigt.
	 */
	#[DataProvider( 'namedCases' )]
	public function testAnOldSizeAPostOrAMetaValueNamesStaysAndIsNamed( string $how ): void {
		list( , $old, $args ) = self::sizes_dropped( true );
		$medium                = '2026/10/logo-300x225.jpg';
		$post                  = wp_insert_post(
			array(
				'post_title'   => 'title' === $how ? basename( $medium ) : 'Seite',
				'post_status'  => 'publish',
				'post_type'    => 'page',
				'post_content' => 'content' === $how ? '<img src="/wp-content/uploads/' . $medium . '">' : '',
				'guid'         => 'guid' === $how ? 'https://example.test/wp-content/uploads/' . $medium : '',
			)
		);
		if ( 'slider' === $how ) {
			// A table of a plugin of its own (a slider), its slides as JSON.
			global $wpdb;
			$wpdb->query( "CREATE TABLE {$wpdb->prefix}ab_it_slider ( id INT PRIMARY KEY, params LONGTEXT )" ); // phpcs:ignore WordPress.DB
			$wpdb->insert( $wpdb->prefix . 'ab_it_slider', array( 'id' => 1, 'params' => wp_json_encode( array( 'image' => 'https://example.test/wp-content/uploads/' . $medium ) ) ) ); // phpcs:ignore WordPress.DB
		}
		if ( 'comment' === $how ) {
			wp_insert_comment( array( 'comment_post_ID' => $post, 'comment_content' => 'https://example.test/wp-content/uploads/' . $medium, 'comment_approved' => 1 ) );
		}
		if ( 'time' === $how ) {
			// The search takes longer than its time: what it did not rule out stays.
			$t                        = 0.0;
			\AB_MCP_Sync_Media::$clock = static function () use ( &$t ) {
				return $t += 100.0;
			};
		}
		if ( 'term' === $how || 'termmeta' === $how ) {
			// GitHub-Codex on free#179: a term that is no part of the takeover
			// names the old size in its description or in its meta.
			$term = wp_insert_term( 'ab-it-bild-' . $how, 'category', array( 'description' => 'term' === $how ? 'Bild: https://example.test/wp-content/uploads/' . $medium : '' ) );
			self::assertIsArray( $term );
			if ( 'termmeta' === $how ) {
				update_term_meta( (int) $term['term_id'], 'ab_it_bild', 'https://example.test/wp-content/uploads/' . $medium );
			}
		}
		if ( 'elementor' === $how ) {
			update_post_meta( $post, '_elementor_data', wp_slash( (string) wp_json_encode( array( array( 'url' => 'https://example.test/wp-content/uploads/' . $medium ) ) ) ) );
			self::assertStringContainsString( '2026\/10\/logo-300x225.jpg', (string) get_post_meta( $post, '_elementor_data', true ) );
		}
		try {
			$object = self::shown_object( $args );
			self::assertSame( array( $medium ), $object['stays'] ?? null, (string) json_encode( $object ) );
			self::assertArrayNotHasKey( 'retires', $object );
			$run = self::begun( $args );
			self::assertSame( 'closed_done', self::finish( (int) $run['run_id'] )['state'] );
			self::assertSame( $old[ $medium ], self::uploads_of( 'a' )[ $medium ] ?? null, 'B stays where it is.' );
		} finally {
			\AB_MCP_Sync_Media::$clock = null;
			if ( isset( $term ) && is_array( $term ) ) {
				wp_delete_term( (int) $term['term_id'], 'category' );
			}
			if ( 'slider' === $how ) {
				$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}ab_it_slider" ); // phpcs:ignore WordPress.DB
			}
		}
	}

	/** The tables of site a with a column of text, as named_in_rows() searches them. */
	private static function tables_searched(): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT( DISTINCT TABLE_NAME ) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE %s AND TABLE_NAME NOT LIKE %s AND DATA_TYPE IN ( 'char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext', 'json' )", $wpdb->esc_like( $wpdb->prefix ) . '%', $wpdb->esc_like( $wpdb->prefix . 'ab_mcp_staging_' ) . '%' ) ); // phpcs:ignore WordPress.DB
	}

	public static function namedCases(): array {
		return array(
			'a post'           => array( 'content' ),
			'_elementor_data' => array( 'elementor' ),
			'a title'         => array( 'title' ),
			'a guid'          => array( 'guid' ),
			'a term'          => array( 'term' ),
			'a term meta'     => array( 'termmeta' ),
			'a slider table'  => array( 'slider' ),
			'a comment'       => array( 'comment' ),
			'out of time'     => array( 'time' ),
		);
	}

	/** The object of the attachment in the preview of a plan. */
	private static function shown_attachment( array $args ): array {
		$preview = self::gated( 'wp_site_push', $args );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		$objects = array_values( array_filter( array_map( static fn( $s ) => $s['object'] ?? null, $preview['preview']['steps'] ?? array() ), static fn( $o ) => 'attachment' === ( $o['kind'] ?? null ) ) );
		self::assertCount( 1, $objects, (string) json_encode( $preview ) );
		return $objects[0];
	}

	/** The states of the files of the write step of a run, by path, as its journal holds them. */
	private static function file_states( int $run_id ): array {
		return array_column( self::journal( $run_id, self::step( $run_id ) )['files'], 'state', 'path' );
	}

	/**
	 * Codex zu F5, 1 (Z8b Grenze 9). Prüft: nennt eine Seite, die derselbe Plan
	 * schreibt (eine eingehende Zeile), die Grösse B, bleibt B liegen: die
	 * Vorschau nennt sie in stays, nicht in retires, und nach dem Lauf liegt sie
	 * bytegleich da.
	 * Sonst: Eine Seite, die der Lauf nach dem Anhang schreibt, zeigte ein Bild,
	 *         das derselbe Lauf eben in die Sicherung gelegt hat.
	 */
	public function testAnOldSizeAPageOfThePlanNamesStays(): void {
		list( , $old, $args ) = self::sizes_dropped( true, 'galerie' );
		$medium                = '2026/10/logo-300x225.jpg';
		$object                = self::shown_attachment( $args );
		self::assertSame( array( $medium ), $object['stays'] ?? null, (string) json_encode( $object ) );
		self::assertArrayNotHasKey( 'retires', $object );
		$run = self::begun( $args );
		self::assertSame( 'closed_done', self::finish( (int) $run['run_id'] )['state'] );
		self::assertSame( $old[ $medium ], self::uploads_of( 'a' )[ $medium ] ?? null, 'B stays where the page shows it.' );
	}

	/**
	 * Codex zu F5, 2 (Z8b Grenze 9). Prüft: schreibt der Schritt die Metadaten
	 * des Anhangs nicht (ein Filter dieser Site verwirft sie), bleibt B liegen,
	 * bytegleich, und das Journal nennt sie weder retiring noch retired.
	 * Sonst: Der Anhang nennte weiter eine Datei, die der Lauf schon in die
	 *         Sicherung gelegt hat.
	 */
	public function testAnOldSizeStaysWhereTheStepDoesNotWriteTheMetaOfTheAttachment(): void {
		list( , $old, $args ) = self::sizes_dropped( false );
		$medium                = '2026/10/logo-300x225.jpg';
		$run                   = self::begun( $args );
		$drop                  = static fn( $check, $id, $key ) => '_wp_attachment_metadata' === $key ? false : $check;
		add_filter( 'update_post_metadata', $drop, 10, 3 );
		try {
			self::finish( (int) $run['run_id'] );
		} finally {
			remove_filter( 'update_post_metadata', $drop, 10 );
		}
		$states = self::file_states( (int) $run['run_id'] );
		self::assertNotContains( $states[ $medium ] ?? null, array( 'retiring', 'retired' ), (string) json_encode( $states ) );
		self::assertSame( $old[ $medium ], self::uploads_of( 'a' )[ $medium ] ?? null, 'B stays where it is.' );
	}

	/**
	 * Codex zu F5, 3 (Z8b Grenze 9). Prüft: tauscht ein Filter der Rechte die
	 * Datei B aus, während der Ersetzer die Rechte prüft, bleibt die fremde
	 * Fassung liegen (stays): Pfad und Bytes prüft er erst nach den Rechten,
	 * unmittelbar vor unlink().
	 * Sonst: unlink() entfernte eine fremde Fassung, von der keine Sicherung
	 *         besteht.
	 */
	public function testAnOldSizeAFilterOfTheRightsChangesStaysWithItsNewBytes(): void {
		list( , , $args ) = self::sizes_dropped( false );
		$medium            = '2026/10/logo-300x225.jpg';
		$full              = self::uploads_root( 'a' ) . '/' . $medium;
		$other             = self::jpeg( 300, 225, array( 1, 2, 3 ) );
		$swap              = static function ( $caps ) use ( $full, $other ) {
			foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) {
				if ( 'retire' === $frame['function'] && \AB_MCP_Sync_Media_Replace::class === ( $frame['class'] ?? null ) && is_file( $full ) && hash( 'sha256', $other ) !== hash_file( 'sha256', $full ) ) {
					file_put_contents( $full, $other ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				}
			}
			return $caps;
		};
		$run = self::begun( $args );
		add_filter( 'user_has_cap', $swap );
		try {
			self::finish( (int) $run['run_id'] );
		} finally {
			remove_filter( 'user_has_cap', $swap );
		}
		self::assertSame( 'stays', self::file_states( (int) $run['run_id'] )[ $medium ] ?? null );
		self::assertSame( hash( 'sha256', $other ), self::uploads_of( 'a' )[ $medium ] ?? null, 'The other version stays where it is.' );
	}

	/**
	 * Codex zu F5, 4 (Z8b Grenze 9). Prüft: entsteht auf dem Rückweg am leeren
	 * Platz von B eine fremde Datei, während der Ersetzer die Listen der anderen
	 * Anhänge liest (named_now()), legt er B nicht darüber: die fremde Datei
	 * bleibt bytegleich, B gilt nicht als zurückgelegt.
	 * Sonst: rename() überschriebe eine Datei, die erst nach der Prüfung des
	 *         leeren Platzes entstand.
	 */
	public function testTheWayBackLaysAnOldSizeOnlyWhereItsPlaceIsStillEmpty(): void {
		list( , , $args ) = self::sizes_dropped( false );
		$medium            = '2026/10/logo-300x225.jpg';
		$full              = self::uploads_root( 'a' ) . '/' . $medium;
		$other             = self::jpeg( 300, 225, array( 1, 2, 3 ) );
		$run               = self::begun( $args );
		self::assertSame( 'closed_done', self::finish( (int) $run['run_id'] )['state'] );
		self::assertArrayNotHasKey( $medium, self::uploads_of( 'a' ), 'B is in the backup.' );
		add_filter(
			'query',
			static function ( $query ) use ( $full, $other ) {
				$at = array_column( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ), 'function' );
				if ( in_array( 'back_one', $at, true ) && in_array( 'named_now', $at, true ) && ! file_exists( $full ) ) {
					file_put_contents( $full, $other ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				}
				return $query;
			}
		);
		$back = self::reverted( self::back( (int) $run['run_id'] ) );
		self::assertSame( hash( 'sha256', $other ), self::uploads_of( 'a' )[ $medium ] ?? null, 'The file that came stays.' );
		self::assertNotSame( 'back', $back['files_back'][ $medium ] ?? null, (string) json_encode( $back['files_back'] ) );
	}

	/**
	 * Codex zu F5, 5 (Z8b Grenze 9). Prüft: Vorschau und Token stammen aus
	 * derselben Planung: liest jede Suche nach den Zeilen nach der ersten
	 * Planung (der des Tokens) nichts, nennt die Vorschau B trotzdem in
	 * retires, wie das Token sie bindet.
	 * Sonst: Die Vorschau zeigte stays, das Token bestätigte retires.
	 */
	public function testThePreviewShowsTheOldSizesOfThePlanningItsTokenBinds(): void {
		list( , , $args ) = self::sizes_dropped( false );
		$searches          = new \ArrayObject();
		add_filter(
			'query',
			static function ( $query ) use ( $searches ) {
				if ( false === strpos( (string) $query, 'MAX_EXECUTION_TIME' ) ) {
					return $query;
				}
				$searches->append( 1 );
				return count( $searches ) > self::tables_searched() ? 'SELECT 1 FROM DUAL WHERE 1 = 0' : $query;
			}
		);
		$object = self::shown_object( $args );
		self::assertSame( array( '2026/10/logo-300x225.jpg' ), $object['retires'] ?? null, (string) json_encode( $object ) );
		self::assertArrayNotHasKey( 'stays', $object );
	}

	/**
	 * Prüfstelle 2 am Ende des Free-Bündels, 1 (Z8b Grenze 9). Prüft: eine
	 * Bestätigung plant einmal: die Suche nach den Namen der alten Grössen
	 * läuft im bestätigten Aufruf einmal (im Zustand des Tors, eine Abfrage
	 * je Tabelle), call() nimmt dessen Plan, und der Lauf beginnt.
	 * Sonst: jede Bestätigung sucht zweimal, auf einem grossen Host doppelt
	 * so lang (rot: zwei Abfragen je Tabelle).
	 */
	public function testAConfirmationSearchesTheRowsForTheOldSizesOnce(): void {
		list( , , $args ) = self::sizes_dropped( false );
		$preview           = self::gated( 'wp_site_push', $args );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		$searches = new \ArrayObject();
		add_filter(
			'query',
			static function ( $query ) use ( $searches ) {
				if ( false !== strpos( (string) $query, 'MAX_EXECUTION_TIME' ) ) {
					$searches->append( 1 );
				}
				return $query;
			}
		);
		$run = self::gated( 'wp_site_push', $args + array( 'confirm_token' => $preview['confirm_token'] ) );
		self::assertIsArray( $run, is_wp_error( $run ) ? $run->get_error_message() : '' );
		self::assertSame( 'open', $run['state'] );
		self::assertCount( self::tables_searched(), $searches, 'One search in the confirmed call, one query per table of the site.' );
	}

	/* ------------------------------ GM-9-1: the page caches of the site */

	/** An attrappe of LiteSpeed's whole purge: the number of its calls, counted from here. */
	private static function purges_all(): \ArrayObject {
		$calls = new \ArrayObject();
		add_action(
			'litespeed_purge_all',
			static function () use ( $calls ) {
				$calls->append( 1 );
			}
		);
		return $calls;
	}

	/** The message of phase 7 of a run. */
	private static function post_message( int $run_id ): string {
		foreach ( self::run_status( $run_id )['steps'] as $step ) {
			if ( 'post' === $step['op'] ) {
				return (string) ( $step['result']['message'] ?? '' );
			}
		}
		return '';
	}

	/**
	 * GM-9-1 (Lauf). Prüft: ein Lauf, der Dateien eines Anhangs ersetzt, leert
	 *         die Seiten-Caches der ganzen Site genau einmal (Attrappe an
	 *         litespeed_purge_all), am Ende von Phase 7, und die Meldung nennt
	 *         Browser und CDN.
	 * Sonst: Seiten, die das Bild zeigen, blieben alt, und niemand sagte es.
	 */
	public function testARunThatReplacesFilesEmptiesThePageCachesOfTheSiteOnceAndNamesBrowsersAndTheCdn(): void {
		$calls  = self::purges_all();
		$run_id = self::replaced_a()[1];
		self::assertCount( 1, $calls, 'Once, at the end of phase 7.' );
		$said = self::post_message( $run_id );
		self::assertStringContainsString( 'the page caches of the whole site are emptied where a caching plugin is known', $said );
		self::assertStringContainsString( 'Browsers and a CDN show the earlier version of a file until their copy expires', $said );
	}

	/**
	 * GM-9-1 (Rückweg). Prüft: ein Rückweg, der die ersetzten Dateien
	 *         zurücklegt, leert die Seiten-Caches genau einmal, an seinem Ende,
	 *         und seine Schlussnotiz nennt Browser und CDN.
	 * Sonst: Nach dem Rückweg zeigten die Seiten das Bild des Laufs.
	 */
	public function testAWayBackThatPutsFilesBackEmptiesThePageCachesOnceAtItsEnd(): void {
		$run_id = self::replaced_a()[1];
		$calls  = self::purges_all();
		$last   = null;
		$back   = self::reverted( self::back( $run_id, $last ) );
		self::assertSame( 'done', $back['state'], self::said( $back ) );
		self::assertCount( 1, $calls, 'Once, at the end of the way back.' );
		self::assertStringContainsString( 'Browsers and a CDN show the earlier version of a file until their copy expires', (string) ( $last['next'] ?? '' ), (string) json_encode( $last ) );
	}

	/**
	 * GM-9-1 (ohne Datei). Prüft: ein Lauf, der nur den Titel eines Anhangs
	 *         schreibt und keine Datei ersetzt, leert die Seiten-Caches der
	 *         ganzen Site nicht, und die Meldung schweigt von Browser und CDN.
	 * Sonst: Jeder Lauf leerte die ganze Site.
	 */
	public function testARunThatReplacesNoFileLeavesThePageCachesOfTheSite(): void {
		list( , $b ) = self::logo();
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $b, 'post_title' => 'Logo 2026' ) ) ) );
		$calls  = self::purges_all();
		$run    = self::begun( self::planned( array( 'attachment:2026/10/logo.jpg' ) )['args'] );
		$closed = self::finish( (int) $run['run_id'] );
		self::assertSame( 'closed_done', $closed['state'], (string) json_encode( $closed ) );
		self::assertCount( 0, $calls );
		self::assertStringNotContainsString( 'CDN', self::post_message( (int) $run['run_id'] ) );
	}
}
