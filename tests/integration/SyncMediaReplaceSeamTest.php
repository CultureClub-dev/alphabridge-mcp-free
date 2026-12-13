<?php
/**
 * Z8b branch 9, P1 (T9-P1-6): the seam of the replacer of media files in
 * Free, on two WordPress sites, with the helpers of SyncMediaTest. The
 * replacer itself is AlphaBridge Pro's; here the entrance of the check
 * (support/class-test-media-entrance.php) stands in for it where a case
 * needs one.
 *
 * - Without the entrance a file of the attachment's own list with other
 *   bytes on this site locks it (attachment:replace_file, from Z8, with the
 *   way); nothing is written over.
 * - With the entrance a further path the new list of an attachment here
 *   names, where this site has a file of no list of it, stays locked.
 * - A step whose files were replaced goes back only through the entrance:
 *   without it skipped, unwritten, not counted as taken back; with it
 *   planned again.
 * - The way back asks the rights of every member of the group that names
 *   files before the entrance: without upload_files back is never called,
 *   nothing goes back, and the answer names the right.
 * - Forward, an account without upload_files replaces no file (the rights
 *   right before the file, as for a file laid).
 * - A step whose object deviated (the preview says stays) puts no file back.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Sites;
use AB_MCP_Test_Media_Entrance;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/trait-sync-media-helpers.php';
require_once __DIR__ . '/support/class-test-media-entrance.php';

final class SyncMediaReplaceSeamTest extends TestCase {

	use SyncMediaHelpers {
		setUp as private media_setUp;
		tearDown as private media_tearDown;
	}

	protected function setUp(): void {
		$this->media_setUp();
		AB_MCP_Test_Media_Entrance::reset( (string) AB_MCP_IT_Sites::state()['root'] . '/test-media-entrance' );
	}

	protected function tearDown(): void {
		AB_MCP_Test_Media_Entrance::reset( AB_MCP_Test_Media_Entrance::$root );
		$root = (string) AB_MCP_IT_Sites::state()['root'];
		self::remove_tree( $root . '/test-media-entrance', $root );
		$this->media_tearDown();
	}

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

	/** The bytes changed, then taken over with the entrance: the run, its step and the files of A after it. */
	private static function replaced(): array {
		$made    = self::bytes_changed();
		$planned = self::planned( array( 'attachment:2026/10/logo.jpg' ) );
		self::assertSame( 'take_over', self::entry( $planned['report']['all'], 'attachment:2026/10/logo.jpg' )['action'] );
		AB_MCP_Test_Media_Entrance::admit();
		$run    = self::begun( $planned['args'] );
		$closed = self::finish( (int) $run['run_id'] );
		$status = self::run_status( (int) $run['run_id'] );
		self::assertSame( 'closed_done', $closed['state'], json_encode( $closed ) . self::check_message( $status ) );
		$step  = self::writes( $status )[0];
		$state = array_column( $step['parts']['files'], 'state', 'path' );
		self::assertSame( 'replaced', $state['2026/10/logo.jpg'], json_encode( $step['parts']['files'] ) );
		self::assertSame( hash( 'sha256', $made['new'] ), self::uploads_of( 'a' )['2026/10/logo.jpg'], 'The new bytes on this site.' );
		self::assertSame( 1, AB_MCP_Test_Media_Entrance::count( 'backup' ) );
		self::assertSame( 1, AB_MCP_Test_Media_Entrance::count( 'put' ) );
		return $made + array(
			'run'   => (int) $run['run_id'],
			'files' => self::uploads_of( 'a' ),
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

	public function testWithoutTheEntranceAFileOfItsOwnListWithOtherBytesLocksWithTheWay(): void {
		$made    = self::bytes_changed();
		$files   = self::uploads_of( 'a' );
		$planned = self::planned( array( 'attachment:2026/10/logo.jpg' ) );
		$this->watch_deletions();
		$run    = self::begun( $planned['args'] );
		$closed = self::finish( (int) $run['run_id'] );
		self::assertSame( 'closed_aborted', $closed['state'] );
		$found = self::findings( self::run_status( (int) $run['run_id'] ) );
		$said  = $found[ (string) $made['b'] ] ?? '';
		self::assertStringContainsString( 'attachment:replace_file, from Z8)', $said, json_encode( $found ) );
		self::assertStringContainsString( 'renew the licence or activate AlphaBridge Pro', $said );
		self::assertStringContainsString( 'Replace the file by hand in the media library of this site', $said );
		self::assertSame( $files, self::uploads_of( 'a' ), 'Nothing written over.' );
		self::assertSame( hash( 'sha256', $made['old'] ), self::uploads_of( 'a' )['2026/10/logo.jpg'] );
		self::assertSame( 0, array_sum( AB_MCP_Test_Media_Entrance::$calls ) );
		self::assertSame( array(), $this->deletions );
	}

	public function testWithTheEntranceAFurtherPathOfTheNewListWithAForeignFileStaysLocked(): void {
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
		AB_MCP_Test_Media_Entrance::admit();
		$this->watch_deletions();
		$run    = self::begun( $planned['args'] );
		$closed = self::finish( (int) $run['run_id'] );
		self::assertSame( 'closed_aborted', $closed['state'] );
		$found = self::findings( self::run_status( (int) $run['run_id'] ) );
		self::assertStringContainsString( 'attachment:replace_file', $found[ (string) $b ] ?? '', json_encode( $found ) );
		self::assertStringContainsString( '2026/10/logo-extra.jpg', $found[ (string) $b ] ?? '' );
		self::assertSame( $files, self::uploads_of( 'a' ), 'Nothing written over.' );
		self::assertSame( 0, AB_MCP_Test_Media_Entrance::count( 'put' ) );
		self::assertSame( array(), $this->deletions );
	}

	public function testWithoutTheEntranceTheWayBackOfReplacedFilesIsSkippedCountsNotAndWithItIsPlannedAgain(): void {
		$done = self::replaced();
		\AB_MCP_Sync_Attachment_Writer::admit( null );
		$back = self::back( $done['run'] );
		$step = $back['steps'][ array_key_last( $back['steps'] ) ];
		self::assertSame( 'skipped', $step['state'], json_encode( $back['steps'] ) );
		self::assertSame( 'attachment', $step['result']['unwritten']['kind'] ?? null );
		self::assertStringContainsString( 'Renew the licence or activate AlphaBridge Pro, then plan the way back again', (string) $step['result']['message'] );
		// The close names AlphaBridge Pro as the way, not a kind this installation does not write (the round over branch 9).
		$note = \AB_MCP_Sync_Engine::closed_note( \AB_MCP_Sync_Run::get( (int) $back['run_id'] ) );
		self::assertStringContainsString( 'replaced files of an attachment, and their way back needs AlphaBridge Pro active with its licence here', $note );
		self::assertStringNotContainsString( 'does not write its kind', $note );
		self::assertSame( $done['files'], self::uploads_of( 'a' ), 'Nothing read or written.' );
		self::assertSame( 0, AB_MCP_Test_Media_Entrance::count( 'back' ) );
		// With the entrance the step is planned again (it did not count as
		// taken back); the entrance answers no, so nothing goes back.
		AB_MCP_Test_Media_Entrance::admit();
		$preview = self::gated(
			'wp_site_revert',
			array(
				'action' => 'plan',
				'run_id' => $done['run'],
			)
		);
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		self::assertCount( 1, $preview['preview']['steps'] ?? null, (string) json_encode( $preview ) );
		$again = self::back( $done['run'] );
		self::assertSame( 1, AB_MCP_Test_Media_Entrance::count( 'back' ) );
		$step = $again['steps'][ array_key_last( $again['steps'] ) ];
		self::assertSame( 'unclear', $step['state'], json_encode( $again['steps'] ) );
		foreach ( self::back_parts( $again ) as $name => $part ) {
			self::assertSame( 'left', $part['state'], $name );
			self::assertStringContainsString( 'Not every file the step replaced goes back, and so the attachment does not go back', (string) $part['note'], $name );
			// This way back counts as taken: the way by hand, never a plan again (the round over branch 9).
			self::assertStringContainsString( 'This way back counts as taken and is not planned again', (string) $part['note'], $name );
			self::assertStringNotContainsString( 'plan the way back again', (string) $part['note'], $name );
		}
		self::assertSame( $done['files'], self::uploads_of( 'a' ), 'Nothing went back.' );
	}

	/**
	 * Codex round over P1 and P2 of branch 9 (d): a hook of this site changes
	 * the row as the step writes it, so the object deviated and the preview
	 * says stays: the way back puts no file back (the entrance is not asked
	 * back), every part is left with the reason.
	 */
	public function testTheWayBackOfAStepThatDeviatedPutsNoFileBack(): void {
		$made    = self::bytes_changed();
		$planned = self::planned( array( 'attachment:2026/10/logo.jpg' ) );
		AB_MCP_Test_Media_Entrance::admit();
		$hook = static function ( $id ) use ( $made ) {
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
		$files                            = self::uploads_of( 'a' );
		AB_MCP_Test_Media_Entrance::$back = true;
		$back                             = self::back( (int) $run['run_id'] );
		self::assertSame( 0, AB_MCP_Test_Media_Entrance::count( 'back' ), 'The entrance is not asked back: ' . json_encode( $back['steps'] ) );
		self::assertSame( $files, self::uploads_of( 'a' ), 'No file back.' );
		self::assertNotSame( array(), self::back_parts( $back ) );
		foreach ( self::back_parts( $back ) as $name => $part ) {
			self::assertSame( 'left', $part['state'], $name );
			self::assertStringContainsString( 'The object deviated within its step', (string) $part['note'], $name );
		}
	}

	public function testTheWayBackOfReplacedFilesAsksTheRightsOfTheGroupBeforeTheEntrance(): void {
		$done      = self::replaced();
		$no_upload = static function ( $allcaps ) {
			$allcaps['upload_files'] = false;
			return $allcaps;
		};
		$this->caps_filter = $no_upload;
		add_filter( 'user_has_cap', $no_upload );
		$back  = self::back( $done['run'] );
		$parts = self::back_parts( $back );
		self::assertSame( 0, AB_MCP_Test_Media_Entrance::count( 'back' ), 'The entrance is not asked without the rights.' );
		self::assertNotSame( array(), $parts );
		foreach ( $parts as $name => $part ) {
			self::assertSame( 'left', $part['state'], $name . ': ' . json_encode( $parts ) );
			self::assertStringContainsString( 'upload_files', (string) $part['note'], $name );
			self::assertStringContainsString( AB_MCP_Test_Media_Entrance::$root, (string) $part['note'], 'The place of the backup: ' . $name );
		}
		self::assertSame( $done['files'], self::uploads_of( 'a' ), 'Nothing went back.' );
	}

	public function testWithoutTheRightToUploadNoFileIsReplaced(): void {
		$made    = self::bytes_changed();
		$files   = self::uploads_of( 'a' );
		$planned = self::planned( array( 'attachment:2026/10/logo.jpg' ) );
		AB_MCP_Test_Media_Entrance::admit();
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
		self::assertSame( 0, AB_MCP_Test_Media_Entrance::count( 'put' ) );
		self::assertSame( $files, self::uploads_of( 'a' ), 'Every file keeps its bytes.' );
		self::assertSame( hash( 'sha256', $made['old'] ), self::uploads_of( 'a' )['2026/10/logo.jpg'] );
		self::assertSame( array(), $this->deletions );
	}
}
