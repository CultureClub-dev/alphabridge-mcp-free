<?php
/**
 * The orders of the pickup on the staging site (T5, part P1): the route
 * alphabridge/v1/staging-order of B (AB_MCP_Sync_Order), asked in a process
 * of B as a request without an account (op order of bin/sync-site.php). The
 * question back to A is answered by a stand-in of that op, which counts its
 * calls (the route of the order sheet on A comes with part P2); A builds the
 * sheet here as P2 will give it, and takes the package over through
 * AB_MCP_Sync_Import against the anchor of B's key.
 *
 * T5-1: an order of the inventory is made on B and taken whole on A.
 * T5-2 (A1, A5): before the question back every other request is answered
 * as WordPress answers a route it does not know, word for word, and no
 * package is made; after it only a code; the valid order beside each is the
 * evidence that the route is there at all. At most RATE questions back in a
 * case (the rate of B is per minute; setUp resets B).
 * T5-3 (A2): what the account may not read is withheld and counted; after
 * the route no account is logged in, also where make() throws; switching
 * off removes the packages at once, a new pair removes them and holds with
 * the account that confirmed it, an account without manage_options gives
 * permit_account.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Sites;
use AB_MCP_Sync_Key;
use PHPUnit\Framework\TestCase;

final class SyncOrderTest extends TestCase {
	use SyncMediaHelpers;

	/* ------------------------------------------------------------ T5-1 */

	public function testAnOrderOfTheInventoryIsMadeOnBAndTakenWholeOnA(): void {
		self::pair();
		$o   = self::sheet();
		$got = self::b( array( self::step( $o, 'r' ) ) )['r'];
		self::assertSame( 200, $got['status'], 'B made the package of the order (before the route: rest_no_route). ' . wp_json_encode( $got['data'] ) );
		self::assertSame( 'no-store', $got['headers']['Cache-Control'] ?? null );
		self::assertSame( 0, $got['user'], 'After the route no account is logged in.' );
		self::assertCount( 1, $got['calls'] );
		self::assertSame( AB_MCP_Sync_Key::site_form( AB_MCP_IT_Sites::url( 'a' ) ) . '/?rest_route=/alphabridge/v1/staging-order-of&order=' . $o['order'], $got['calls'][0]['url'] );
		self::assertSame( 10, $got['calls'][0]['args']['timeout'] );
		self::assertSame( 262144, $got['calls'][0]['args']['limit_response_size'] );
		self::assertSame( 0, $got['calls'][0]['args']['redirection'] );
		self::assertSame( 'inventory', $got['data']['purpose'] );
		// A checks it against the anchor of B's key and has it whole.
		$id = self::import_package( $got['data'], 'inventory', null );
		self::assertSame( array( $id ), array_column( self::b( array( array( 'op' => 'order_made', 'as' => 'm' ) ) )['m'], 'package' ) );
	}

	/* ------------------------------------------------------------ T5-2 */

	public function testBeforeTheQuestionBackEveryOtherRequestIsAnUnknownRoute(): void {
		self::pair();
		$ok      = self::sheet();
		$never   = self::sheet();
		$moved   = self::sheet();
		$other   = self::sheet( 'inventory', array( 'live' => 'https://andere-site.example' ) );
		$expired = self::sheet( 'inventory', array( 'expires' => time() - 1 ) );
		$got     = self::b(
			array(
				self::step( $ok, 'post', array( 'method' => 'POST' ) ),
				self::step( $ok, 'more', array( 'query' => array( 'order' => $ok['order'], 'x' => '1' ) ) ),
				self::step( $ok, 'bare', array( 'headers' => array() ) ),
				self::step( $never, 'never', array( 'answer' => array( 'status' => 404, 'body' => '{"code":"rest_no_route"}' ) ) ),
				self::step(
					$moved,
					'moved',
					array(
						'answer' => array(
							'status'  => 302,
							'headers' => array( 'location' => AB_MCP_IT_Sites::url( 'a' ) . '/anderswo' ),
							'body'    => wp_json_encode( $moved['sheet'] ),
						),
					)
				),
				self::step( $other, 'other' ),
				self::step( $expired, 'expired' ),
				self::step( $ok, 'ok' ),
				self::step( $ok, 'twice' ),
				array(
					'op' => 'order_made',
					'as' => 'made',
				),
			)
		);
		// The valid order is answered with its package: the route is there.
		self::assertSame( 200, $got['ok']['status'], wp_json_encode( $got['ok']['data'] ) );
		$no = self::no_route();
		foreach ( array( 'post' => 0, 'more' => 0, 'bare' => 0, 'never' => 1, 'moved' => 1, 'other' => 1, 'expired' => 1, 'twice' => 0 ) as $case => $calls ) {
			self::assertSame( 404, $got[ $case ]['status'], $case );
			self::assertSame( $no, $got[ $case ]['data'], $case . ': word for word as a route WordPress does not know.' );
			self::assertCount( $calls, $got[ $case ]['calls'], $case . ': questions back.' );
			self::assertSame( 0, $got[ $case ]['user'], $case );
		}
		self::assertSame( array( $got['ok']['data']['package_id'] ), array_column( $got['made'], 'package' ), 'No other package.' );
	}

	public function testTheSecretMustMatchAndAboveTheRateNoQuestionIsAsked(): void {
		self::pair();
		$wrong           = self::sheet();
		$wrong['secret'] = bin2hex( random_bytes( 32 ) );
		$steps           = array( self::step( $wrong, 'wrong' ) );
		for ( $i = 1; $i <= 4; $i++ ) {
			$steps[] = self::step( self::sheet(), 'never' . $i, array( 'answer' => array( 'status' => 404 ) ) );
		}
		// Orders A confirmed do not count (a click of a person there, Codex F5).
		for ( $i = 1; $i <= 7; $i++ ) {
			$steps[] = self::step( self::sheet(), 'ok' . $i );
		}
		$steps[] = self::step( self::sheet(), 'sixth', array( 'answer' => array( 'status' => 404 ) ) );
		$steps[] = self::step( self::sheet(), 'over' );
		$steps[] = array(
			'op' => 'order_made',
			'as' => 'made',
		);
		$got = self::b( $steps );
		for ( $i = 1; $i <= 7; $i++ ) {
			self::assertSame( 200, $got[ 'ok' . $i ]['status'], 'More than six confirmed orders in the minute are answered: ' . $i . ' ' . wp_json_encode( $got[ 'ok' . $i ]['data'] ) );
		}
		$no = self::no_route();
		foreach ( array( 'wrong' => 1, 'never1' => 1, 'never4' => 1, 'sixth' => 1, 'over' => 0 ) as $case => $calls ) {
			self::assertSame( 404, $got[ $case ]['status'], $case );
			self::assertSame( $no, $got[ $case ]['data'], $case );
			self::assertCount( $calls, $got[ $case ]['calls'], $case . ': questions back (over the rate of six unconfirmed: none).' );
		}
		self::assertContains( $got['ok7']['data']['package_id'], array_column( $got['made'], 'package' ) );
	}

	public function testAfterTheQuestionBackARefusalIsACodeAndNoPackage(): void {
		self::pair();
		$got = self::b(
			array(
				array(
					'op' => 'order_forbid',
					'as' => 'off',
				),
				self::step( self::sheet(), 'no_permit' ),
				array(
					'op' => 'order_allow',
					'as' => 'on',
				),
				self::step( self::sheet( 'inventory', array( 'key_id' => str_repeat( 'ab', 16 ) ) ), 'key' ),
				array(
					'op'    => 'raw_option',
					'name'  => 'ab_mcp_sync_order_making',
					'value' => ( time() + 120 ) . ':' . str_repeat( 'c', 32 ),
				),
				self::step( self::sheet(), 'busy' ),
				array(
					'op'   => 'delete_option',
					'name' => 'ab_mcp_sync_order_making',
				),
				self::step( self::sheet(), 'failed', array( 'unmarked' => true ) ),
				array(
					'op'      => 'export',
					'purpose' => 'inventory',
				),
				array(
					'op'      => 'export',
					'purpose' => 'inventory',
				),
				array(
					'op'      => 'export',
					'purpose' => 'inventory',
				),
				self::step( self::sheet(), 'quota' ),
				array(
					'op' => 'order_made',
					'as' => 'made',
				),
			)
		);
		self::assertTrue( $got['off'] );
		// «failed»: the package was written, the database did not take its mark; no word of a full storage.
		foreach ( array( 'no_permit', 'key', 'busy', 'failed', 'quota' ) as $code ) {
			self::assertSame( 409, $got[ $code ]['status'], $code . ' (before the route: rest_no_route). ' . wp_json_encode( $got[ $code ]['data'] ) );
			// Three exports of the account: the limit of the account, not of the site.
			self::assertSame( array( 'refused' => $code ) + ( 'quota' === $code ? array( 'limit' => 'account' ) : array() ), $got[ $code ]['data'], $code );
			self::assertSame( 'no-store', $got[ $code ]['headers']['Cache-Control'] ?? null, $code );
			self::assertCount( 1, $got[ $code ]['calls'], $code );
			self::assertSame( 0, $got[ $code ]['user'], $code );
		}
		self::assertSame( array(), $got['made'], 'No package of the route.' );
	}

	/* ------------------------------------------------------------ T5-3 */

	public function testWhatTheAccountMayNotReadIsWithheldAndCounted(): void {
		self::pair();
		$id  = self::on_b(
			array(
				'post_type'    => 'post',
				'post_status'  => 'publish',
				'post_title'   => 'Nur für die Redaktion',
				'post_content' => 'Entwurf der Redaktion.',
			)
		);
		$got = self::b(
			array(
				self::step( self::sheet(), 'all' ),
				self::step( self::sheet(), 'deny', array( 'deny' => $id ) ),
			)
		);
		foreach ( array( 'all', 'deny' ) as $case ) {
			self::assertSame( 200, $got[ $case ]['status'], $case . ': ' . wp_json_encode( $got[ $case ]['data'] ) );
			self::assertSame( 0, $got[ $case ]['user'], $case );
		}
		self::assertSame( $got['all']['data']['objects'] - 1, $got['deny']['data']['objects'], 'The post the account may not read is not packed.' );
		self::assertSame( 0, $got['all']['data']['withheld']['count'] );
		self::assertSame( 1, $got['deny']['data']['withheld']['count'], 'It is counted as withheld.' );
		self::assertSame( array( 'post', (string) $id ), array( $got['deny']['data']['withheld']['objects'][0]['kind'], $got['deny']['data']['withheld']['objects'][0]['ref'] ), 'And named by its ref.' );
	}

	public function testWhereMakeThrowsNoAccountStaysLoggedInAndTheLocksAreFree(): void {
		self::pair();
		$got = self::b(
			array(
				self::step( self::sheet(), 'thrown', array( 'throw' => true ) ),
				self::step( self::sheet(), 'after' ),
				array(
					'op' => 'order_made',
					'as' => 'made',
				),
			)
		);
		self::assertIsString( $got['thrown']['thrown'], 'make() threw. ' . wp_json_encode( $got['thrown'] ) );
		self::assertStringContainsString( 'The clock of the inventory threw', $got['thrown']['thrown'] );
		self::assertSame( 0, $got['thrown']['user'], 'After the throw no account is logged in.' );
		self::assertSame( 200, $got['after']['status'], 'The next valid order is made: the locks are free. ' . wp_json_encode( $got['after']['data'] ) );
		self::assertSame( 0, $got['after']['user'] );
		self::assertSame( array( $got['after']['data']['package_id'] ), array_column( $got['made'], 'package' ) );
	}

	public function testWithoutANewBindForgetKeepsTheSwitchAndThePackagesAndAPairWithoutBindIsServed(): void {
		self::pair();
		$got = self::b(
			array(
				self::step( self::sheet(), 'first' ),
				// As after a save() whose record was not stored (Codex F7, F4).
				array(
					'op' => 'order_forget',
					'as' => 'forgot',
				),
				array(
					'op' => 'order_made',
					'as' => 'made',
				),
				array(
					'op' => 'order_forbid',
					'as' => 'off',
				),
				array( 'op' => 'order_forget' ),
				self::step( self::sheet(), 'still_off' ),
				array( 'op' => 'order_allow' ),
				array(
					'op' => 'staging_raw',
					'as' => 'raw',
				),
			)
		);
		self::assertSame( 200, $got['first']['status'], wp_json_encode( $got['first']['data'] ) );
		self::assertTrue( $got['forgot'] );
		self::assertSame( array( $got['first']['data']['package_id'] ), array_column( $got['made'], 'package' ), 'The same bind(): the package stays.' );
		self::assertTrue( $got['off'] );
		self::assertSame( 409, $got['still_off']['status'], 'The same bind(): the switch stays. ' . wp_json_encode( $got['still_off']['data'] ) );
		self::assertSame( array( 'refused' => 'no_permit' ), $got['still_off']['data'] );

		// A pair stored by an older version: no bind() before make(); the one
		// make() stored holds, no no_permit at the first fetch (Codex F7).
		$raw = $got['raw'];
		self::assertIsString( $raw['bind'] ?? null, wp_json_encode( $raw ) );
		unset( $raw['bind'] );
		$old = self::b(
			array(
				array(
					'op'    => 'staging_raw_set',
					'value' => $raw,
				),
				self::step( self::sheet(), 'older' ),
			)
		);
		self::assertSame( 200, $old['older']['status'], wp_json_encode( $old['older']['data'] ) );
	}

	public function testSwitchingOffRemovesThePackagesAndANewPairHoldsWithItsAccount(): void {
		self::pair();
		$first = self::b( array( self::step( self::sheet(), 'r' ) ) )['r'];
		self::assertSame( 200, $first['status'], wp_json_encode( $first['data'] ) );
		$package = (string) $first['data']['package_id'];
		$query   = array(
			'package' => $package,
			'chunk'   => (string) $first['data']['fetch'][0]['chunk'],
			'expires' => (string) $first['data']['fetch'][0]['expires'],
			'sig'     => $first['data']['fetch'][0]['signature'],
		);
		$got     = self::b(
			array(
				array(
					'op'    => 'serve',
					'as'    => 'before',
					'query' => $query,
				),
				array(
					'op' => 'order_forbid',
					'as' => 'off',
				),
				array(
					'op'    => 'serve',
					'as'    => 'after',
					'query' => $query,
				),
				array(
					'op'   => 'store_remove',
					'as'   => 'removed',
					'area' => 'out',
					'gid'  => $package,
				),
				array(
					'op' => 'order_made',
					'as' => 'made_off',
				),
				self::step( self::sheet(), 'no_permit' ),
				array(
					'op' => 'order_allow',
					'as' => 'on',
				),
				self::step( self::sheet(), 'again' ),
			)
		);
		self::assertSame( 200, $got['before'], 'The fetch address answers while fetching is on.' );
		self::assertTrue( $got['off'] );
		self::assertSame( 404, $got['after'], 'Switched off: the package is gone at once.' );
		self::assertFalse( $got['removed'], 'Nothing of it is left in the store.' );
		self::assertSame( array(), $got['made_off'] );
		self::assertSame( 409, $got['no_permit']['status'] );
		self::assertSame( array( 'refused' => 'no_permit' ), $got['no_permit']['data'] );
		self::assertTrue( $got['on'] );
		self::assertSame( 200, $got['again']['status'], 'Switched on again. ' . wp_json_encode( $got['again']['data'] ) );

		// A new pair, confirmed by another administrator: the packages of
		// the old one go, and the permission holds with that account.
		$second = (int) self::b(
			array(
				array(
					'op'    => 'add_admin',
					'as'    => 'id',
					'login' => 'zweiter',
				),
			)
		)['id'];
		self::assertGreaterThan( 0, $second );
		$pair = self::b(
			array(
				array(
					'op'   => 'as_user',
					'user' => $second,
				),
				array(
					'op'          => 'staging_save',
					'as'          => 'unpaired',
					'role'        => 'staging',
					'partner_url' => '',
					'source'      => 'form',
				),
				array(
					'op'          => 'staging_save',
					'as'          => 'paired',
					'role'        => 'staging',
					'partner_url' => AB_MCP_IT_Sites::url( 'a' ),
					'source'      => 'form',
				),
				array(
					'op' => 'order_made',
					'as' => 'made',
				),
				array(
					'op' => 'order_permit',
					'as' => 'permit',
				),
				self::step( self::sheet(), 'third' ),
			)
		);
		self::assertIsArray( $pair['unpaired'], wp_json_encode( $pair['unpaired'] ) );
		self::assertTrue( $pair['paired']['pair_changed'] ?? null, wp_json_encode( $pair['paired'] ) );
		self::assertSame( array(), $pair['made'], 'A new pair: the packages of the old permission are gone.' );
		self::assertSame( $second, $pair['permit']['user_id'], 'The account that confirmed the new pair.' );
		self::assertSame( 200, $pair['third']['status'], wp_json_encode( $pair['third']['data'] ) );
		$third = (string) $pair['third']['data']['package_id'];
		$last  = self::b(
			array(
				array(
					'op'   => 'as_user',
					'user' => $second,
				),
				array(
					'op'         => 'export_chunk',
					'as'         => 'own',
					'package_id' => $third,
					'chunk'      => 0,
				),
				array(
					'op'   => 'as_user',
					'user' => (int) AB_MCP_IT_Sites::site( 'b' )['admin']['user_id'],
				),
				array(
					'op'         => 'export_chunk',
					'as'         => 'other',
					'package_id' => $third,
					'chunk'      => 0,
					'expect'     => 'error',
				),
				array(
					'op'   => 'user_role',
					'user' => $second,
					'role' => 'editor',
				),
				self::step( self::sheet(), 'editor' ),
			)
		);
		self::assertSame( $third, $last['own']['package_id'] ?? null, 'The package is the account\'s of the permission. ' . wp_json_encode( $last['own'] ) );
		self::assertIsString( $last['other']['code'] ?? null, 'Another administrator of B does not get it. ' . wp_json_encode( $last['other'] ) );
		self::assertSame( 409, $last['editor']['status'] );
		self::assertSame( array( 'refused' => 'permit_account' ), $last['editor']['data'], 'Without manage_options nothing is made.' );

		// The way of permit_account: another administrator switches fetching
		// off and on again, and it works with that account (Codex F6).
		$admin = (int) AB_MCP_IT_Sites::site( 'b' )['admin']['user_id'];
		$back  = self::b(
			array(
				array(
					'op'   => 'as_user',
					'user' => $admin,
				),
				array( 'op' => 'order_forbid' ),
				array( 'op' => 'order_allow' ),
				array(
					'op' => 'order_permit',
					'as' => 'permit',
				),
				self::step( self::sheet(), 'back' ),
			)
		);
		self::assertSame( $admin, $back['permit']['user_id'], 'The account that switched fetching on.' );
		self::assertSame( 200, $back['back']['status'], 'Switched off and on again: made. ' . wp_json_encode( $back['back']['data'] ) );
	}

	/* -------------------------------------------- PA-9 (d) of «Datum» */

	/** The fields of a line LINE_FIELDS names at 14580918, before «Datum»: what an older import takes. */
	const OLD_FIELDS = array( 'b9', 'canon', 'complete', 'hash', 'identity', 'instances', 'kind', 'locks', 'mapped', 'mapped_possible', 'meta', 'possible', 'post_status', 'reason_code', 'ref', 'refs', 'size', 'status', 'target', 'twin', 'unread' );

	/**
	 * PA-9 (d) and (a) of «Datum», with Messung N1: an older production site
	 * against this staging site. An order without the header
	 * X-AlphaBridge-Order-Accepts, with «Modified», an empty value, 300
	 * characters, «modified,x» and the header twice is served as before
	 * (200), and so is the export as the tool makes it (make() with the
	 * arguments it passes, op export): every line inside the 21 fields of the
	 * import at 14580918. With «modified» and « modified » the open lines of
	 * the page and the image carry the time of their last save, and nothing
	 * else differs: the same lines and payload, key for key, the series
	 * apart. The header as WordPress builds the request from the server
	 * reaches respond(); a sheet with a twelfth key is an unknown route.
	 * Sonst: fulfil() passes the announcement always (the orders not
	 * announced carry modified).
	 */
	public function testOnlyTheHeaderOfTheOrderAnnouncesTheDateAndEveryOtherOrderIsServedAsBefore(): void {
		self::pair();
		$page  = self::on_b( array( 'post_type' => 'page', 'post_title' => 'Datum', 'post_name' => 'datum', 'post_status' => 'publish', 'post_content' => 'Inhalt.' ) );
		$image = self::upload_b( 'datum.jpg', 'image/jpeg', self::jpeg( 4, 4, array( 10, 20, 30 ) ) );
		// One no click may read: of it only the date goes, and only where it was announced («klick-nie-stumm»).
		$shut = self::on_b( array( 'post_type' => 'page', 'post_title' => 'Kennwort', 'post_name' => 'kennwort', 'post_status' => 'publish', 'post_content' => 'Inhalt.', 'post_password' => 'geheim' ) );
		self::b(
			array(
				array( 'op' => 'raw_post', 'post' => $shut, 'set' => array( 'post_modified_gmt' => '2026-10-03 07:15:00' ) ),
				array( 'op' => 'raw_post', 'post' => $page, 'set' => array( 'post_modified_gmt' => '2026-10-01 08:00:00' ) ),
				array( 'op' => 'raw_post', 'post' => $image, 'set' => array( 'post_modified_gmt' => '2026-10-02 09:30:00' ) ),
				// Two widget areas, one no click may read, each with the time a person saved it.
				array( 'op' => 'update_option', 'name' => 'widget_custom_html', 'value' => array( 2 => array( 'title' => '', 'content' => 'Montag offen' ), 3 => array( 'title' => '', 'content' => '<script>document.title = "Fuss";</script>' ), '_multiwidget' => 1 ) ),
				array( 'op' => 'update_option', 'name' => 'sidebars_widgets', 'value' => array( 'wp_inactive_widgets' => array(), 'footer-1' => array( 'custom_html-2' ), 'footer-2' => array( 'custom_html-3' ), 'array_version' => 3 ) ),
				array( 'op' => 'update_option', 'name' => 'ab_mcp_widget_times', 'value' => array( 'footer-1' => gmmktime( 10, 0, 0, 10, 4, 2026 ), 'footer-2' => gmmktime( 11, 0, 0, 10, 4, 2026 ) ) ),
			)
		);
		// One deleted here for good out of the trash: its line has no field of its own (AB_MCP_Sync_Gone).
		$gone = self::on_b( array( 'post_type' => 'page', 'post_title' => 'Weg', 'post_name' => 'weg', 'post_status' => 'publish', 'post_content' => 'Inhalt.' ) );
		self::b( array( array( 'op' => 'trash_post', 'post' => $gone ), array( 'op' => 'raw_post', 'post' => $gone, 'set' => array( 'post_modified_gmt' => '2026-10-05 06:00:00' ) ), array( 'op' => 'delete_post', 'post' => $gone ) ) );
		$dated = array(
			'post:' . $gone       => gmmktime( 6, 0, 0, 10, 5, 2026 ),
			'post:' . $page       => gmmktime( 8, 0, 0, 10, 1, 2026 ),
			'attachment:' . $image => gmmktime( 9, 30, 0, 10, 2, 2026 ),
			'post:' . $shut        => gmmktime( 7, 15, 0, 10, 3, 2026 ),
			'widget_area:footer-1' => gmmktime( 10, 0, 0, 10, 4, 2026 ),
			'widget_area:footer-2' => gmmktime( 11, 0, 0, 10, 4, 2026 ),
		);
		$header = 'X-AlphaBridge-Order-Accepts';
		$cases  = array(
			'without'        => array( array(), false ),
			'Modified'       => array( array( $header => 'Modified' ), false ),
			'empty'          => array( array( $header => '' ), false ),
			'300 characters' => array( array( $header => str_pad( 'modified', 300, ',modified' ) ), false ),
			'modified,x'     => array( array( $header => 'modified,x' ), false ),
			'twice'          => array( array( $header => array( 'modified', 'modified' ) ), false ),
			'modified'       => array( array( $header => 'modified' ), true ),
			' modified '     => array( array( $header => ' modified ' ), true ),
			'the tool'       => array( null, false ),
		);
		$packages = array();
		foreach ( $cases as $case => list( $extra, $announced ) ) {
			if ( null === $extra ) {
				$got = array(
					'status' => 200,
					'data'   => self::b(
						array(
							array(
								'op'      => 'export',
								'purpose' => 'inventory',
								'as'      => 'x',
							),
						)
					)['x'],
				);
			} else {
				$o   = self::sheet();
				$got = self::b( array( self::step( $o, 'r', array( 'headers' => array( 'X-AlphaBridge-Order-Secret' => $o['secret'] ) + $extra ) ) ) )['r'];
			}
			self::assertSame( 200, $got['status'], $case . ': ' . wp_json_encode( $got['data'] ) );
			// One package taken over before the next order (an account keeps three open exports at most).
			$taken = \AB_MCP_Sync_Import::taken( self::import_package( $got['data'], 'inventory', null ) );
			self::assertIsArray( $taken, is_wp_error( $taken ) ? $case . ': ' . $taken->get_error_message() : $case );
			$lines = array();
			self::assertContains( 'post:' . $gone, array_map( static fn( array $line ): string => $line['kind'] . ':' . $line['ref'], $taken['lines'] ) );
			foreach ( $taken['lines'] as $line ) {
				$key = $line['kind'] . ':' . $line['ref'];
				self::assertSame( array(), array_values( array_diff( array_keys( $line ), self::OLD_FIELDS, $announced ? array( 'modified' ) : array() ) ), $case . ': ' . $key );
				if ( isset( $dated[ $key ] ) ) {
					self::assertSame( ! in_array( $key, array( 'post:' . $shut, 'widget_area:footer-2' ), true ), isset( $line['hash'] ), $case . ': ' . $key . ' is an open line, or one held.' );
					self::assertSame( $announced ? $dated[ $key ] : null, $line['modified'] ?? null, $case . ': ' . $key );
				}
				unset( $line['modified'] );
				$lines[] = $line;
			}
			$packages[ $case ] = array(
				'lines'  => $lines,
				'answer' => array_intersect_key( $got['data'], array_flip( array( 'purpose', 'objects', 'chunks', 'kinds', 'withheld', 'credentials' ) ) ),
			);
		}
		self::assertGreaterThan( 2, count( $packages['without']['lines'] ) );
		foreach ( $packages as $case => $package ) {
			self::assertSame( $packages['without'], $package, $case . ': the same lines and payload, key for key, the date apart.' );
		}

		// The header as WordPress builds the request from the server: respond() gets it.
		$request = new \WP_REST_Request( 'GET', '/alphabridge/v1/staging-order' );
		$request->set_headers( rest_get_server()->get_headers( array( 'HTTP_X_ALPHABRIDGE_ORDER_ACCEPTS' => 'modified', 'HTTP_X_ALPHABRIDGE_ORDER_SECRET' => str_repeat( 'a', 64 ) ) ) );
		self::assertSame( 'modified', $request->get_header( \AB_MCP_Sync_Order::ACCEPTS ) );
		self::assertSame( str_repeat( 'a', 64 ), $request->get_header( \AB_MCP_Sync_Order::HEADER ) );
		// A sheet with a twelfth key: asked back, then an unknown route.
		$more = self::sheet( 'inventory', array( 'accepts' => 'modified' ) );
		$got  = self::b( array( self::step( $more, 'more' ) ) )['more'];
		self::assertSame( 404, $got['status'] );
		self::assertSame( self::no_route(), $got['data'] );
		self::assertCount( 1, $got['calls'] );
	}

	/* ------------------------------------------------------------ helpers */

	/** A new order of A: its id, its secret and the sheet A gives for it (as P2 will). */
	private static function sheet( string $purpose = 'inventory', array $over = array() ): array {
		$secret = bin2hex( random_bytes( 32 ) );
		$order  = bin2hex( random_bytes( 16 ) );
		return array(
			'order'  => $order,
			'secret' => $secret,
			'sheet'  => array_merge(
				array(
					'format'      => 'ab-sync-order/1',
					'order'       => $order,
					'purpose'     => $purpose,
					'cursor'      => null,
					'report_hash' => null,
					'refs'        => array(),
					'live'        => AB_MCP_Sync_Key::site_form( AB_MCP_IT_Sites::url( 'a' ) ),
					'staging'     => AB_MCP_Sync_Key::site_form( AB_MCP_IT_Sites::url( 'b' ) ),
					'key_id'      => self::key_of_b(),
					'expires'     => time() + 120,
					'secret'      => hash( 'sha256', $secret ),
				),
				$over
			),
		);
	}

	/** The step of op order: GET with the order and its secret, the sheet as A's answer. */
	private static function step( array $o, string $as, array $over = array() ): array {
		return array_merge(
			array(
				'op'      => 'order',
				'as'      => $as,
				'query'   => array( 'order' => $o['order'] ),
				'headers' => array( 'X-AlphaBridge-Order-Secret' => $o['secret'] ),
				'answer'  => array(
					'status' => 200,
					'body'   => wp_json_encode( $o['sheet'] ),
				),
			),
			$over
		);
	}

	/** The key id of B, as A confirmed it in pair(). */
	private static function key_of_b(): string {
		return (string) \AB_MCP_Sync_Anchor::active()['key_id'];
	}

	/** What WordPress answers for a route it does not know, read on A. */
	private static function no_route(): array {
		$response = rest_do_request( new \WP_REST_Request( 'GET', '/alphabridge/v1/staging-nowhere' ) );
		return rest_get_server()->response_to_data( $response, false );
	}
}
