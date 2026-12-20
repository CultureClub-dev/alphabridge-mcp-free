<?php
/**
 * The list of the restore points (S1, B, part 1c): what list (a) keeps out
 * of an image and leaves as it is on «Back to» is what the transfer of a
 * staging site already knows WordPress writes by itself
 * (AB_MCP_Sync_Exclusions), so the two never drift apart. One deliberate
 * exception: total_sales, WooCommerce's count of the orders of a product,
 * which stay on the copy (list c; option O2 of the probe, 19.12.2026).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Restore_Points;
use AB_MCP_Sync_Exclusions;
use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/sync/class-sync-exclusions.php';

final class RestorePointsListTest extends TestCase {

	/** In list (a) only: decided with option O2, not a key the transfer leaves out. */
	const ONLY_HERE = array( 'total_sales' );

	public function testEveryEntryOfListAIsOneTheTransferLeavesOutToo(): void {
		foreach ( AB_MCP_Restore_Points::KEEP_META_KEYS as $key ) {
			if ( in_array( $key, self::ONLY_HERE, true ) ) {
				self::assertFalse( AB_MCP_Sync_Exclusions::post_meta( $key ), $key . ' is the one exception, decided with O2' );
				continue;
			}
			self::assertTrue( AB_MCP_Sync_Exclusions::post_meta( $key ), $key . ' (list a) is left out by the transfer too' );
		}
		foreach ( AB_MCP_Restore_Points::KEEP_META_PREFIXES as $prefix ) {
			self::assertContains( $prefix, AB_MCP_Sync_Exclusions::POST_META_PREFIXES, $prefix . ' (list a) is a prefix the transfer leaves out too' );
		}
		foreach ( AB_MCP_Restore_Points::KEEP_COLUMNS as $column ) {
			self::assertTrue( AB_MCP_Sync_Exclusions::column( 'posts', $column ), $column . ' (list a) is a column WordPress writes by itself' );
		}
		self::assertSame( array( 'total_sales' ), array_values( array_diff( AB_MCP_Restore_Points::KEEP_META_KEYS, AB_MCP_Sync_Exclusions::POST_META_KEYS ) ), 'no other key of list (a) is missing from the transfer\'s list' );
	}
}
