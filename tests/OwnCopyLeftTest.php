<?php
/**
 * What of this site stays away from its staging copy (AB_MCP_Own_Copy_Left),
 * row by row: what the list names, in upper or lower case and under every
 * prefix, and nothing that only looks like it. On a real database:
 * tests/integration/OwnCopyLeftTest.php.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Own_Copy_Left as Left;
use AB_MCP_Settings;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/copy/class-own-copy-left.php';

final class OwnCopyLeftTest extends TestCase {

	private static function left( string $prefix = 'wp_', string $folder = '/home/u/public_html' ): Left {
		return new Left(
			array(
				'address'  => '//example.com/shop',
				'folders'  => array( $folder, '' ),
				'prefix'   => $prefix,
				'options'  => $prefix . 'options',
				'usermeta' => 'shared_usermeta',
				'users'    => 'shared_users',
			),
			'staging',
			'abs1_'
		);
	}

	/** @param string[] $row Values by their columns. */
	private static function row( string $table, array $row ): ?array {
		$columns = array_map( static fn( string $name ): array => array( 'name' => $name ), array_keys( $row ) );
		$goes    = self::left()->row( $table, $columns, array_values( $row ) );
		return null === $goes ? null : array_combine( array_keys( $row ), $goes );
	}

	#[TestWith( array( 'wp_ab_mcp_runs', true ) )]
	#[TestWith( array( 'WP_AB_MCP_runs', true ) )]
	#[TestWith( array( 'wp_woocommerce_sessions', true ) )]
	#[TestWith( array( 'wp_woocommerce_api_keys', true ) )]
	#[TestWith( array( 'wp_actionscheduler_claims', true ) )]
	#[TestWith( array( 'wp_actionscheduler_actions', false ) )]
	#[TestWith( array( 'wp_actionscheduler_logs', false ) )]
	#[TestWith( array( 'wp_woocommerce_sessions_old', false ) )]
	#[TestWith( array( 'wp_wc_webhooks', false ) )]
	#[TestWith( array( 'wp_options', false ) )]
	#[TestWith( array( 'shared_users', false ) )]
	#[TestWith( array( 'ab_mcp_runs', false ) )]
	public function testATableOfWhichNoRowGoes( string $table, bool $whole ): void {
		self::assertSame( $whole, self::left()->whole( $table ) );
	}

	#[TestWith( array( 'wp_options', 'option_name', 'cron', true ) )]
	#[TestWith( array( 'WP_Options', 'option_name', 'CRON', true ) )]
	#[TestWith( array( 'wp_options', 'option_name', 'cron_of_a_plugin', false ) )]
	#[TestWith( array( 'wp_options', 'option_name', 'transient_x', false ) )]
	#[TestWith( array( 'wp_options', 'option_name', 'ab_mcp_sync_copy', false ) )]
	#[TestWith( array( 'wp_options', 'option_name', 'ab_mcp_sync_copy_mark', false ) )]
	#[TestWith( array( 'wp_options', 'option_name', 'ab_mcp_sync_copy_try', true ) )]
	#[TestWith( array( 'wp_options', 'option_name', 'AB_MCP_sync_copy', true ) )]
	#[TestWith( array( 'wp_options', 'option_name', 'ab_mcp_own_copy', true ) )]
	#[TestWith( array( 'wp_options', 'option_name', 'session_tokens', false ) )]
	#[TestWith( array( 'shared_usermeta', 'meta_key', 'Session_Tokens', true ) )]
	#[TestWith( array( 'shared_usermeta', 'meta_key', '_application_passwords', true ) )]
	#[TestWith( array( 'shared_usermeta', 'meta_key', 'wp_capabilities', false ) )]
	#[TestWith( array( 'shared_usermeta', 'meta_key', 'cron', false ) )]
	#[TestWith( array( 'shared_usermeta', 'meta_key', 'abs1_capabilities', true ) )]
	#[TestWith( array( 'shared_usermeta', 'meta_key', 'ABS1_User_Level', true ) )]
	#[TestWith( array( 'wp_options', 'option_name', 'Abs1_user_roles', true ) )]
	#[TestWith( array( 'wp_options', 'option_name', 'abs1_user_roles_old', false ) )]
	#[TestWith( array( 'wp_actionscheduler_actions', 'status', 'pending', true ) )]
	#[TestWith( array( 'wp_actionscheduler_actions', 'status', 'complete', false ) )]
	#[TestWith( array( 'wp_postmeta', 'meta_key', 'session_tokens', false ) )]
	public function testARowStaysAwayByWhatOneColumnSays( string $table, string $column, string $says, bool $stays ): void {
		self::assertSame( $stays, self::left()->stays( $table, $says ) );
		self::assertSame( $stays, null === self::row( $table, array( 'id' => '1', $column => $says, 'value' => 'x' ) ) );
		self::assertSame( $stays, null === self::row( $table, array( 'ID' => '1', strtoupper( $column ) => $says ) ), 'a column has its name in either case' );
		if ( $stays ) {
			self::assertSame( $column, self::left()->column( $table ), 'so its size is not asked' );
		}
	}

	public function testAnAccountGoesWithoutTheKeyThatSetsItsPasswordAnew(): void {
		$account = array( 'ID' => '7', 'user_login' => 'ü', 'user_pass' => '$wp$x', 'user_activation_key' => '1:$x' );
		self::assertSame( array( 'user_activation_key' => '' ) + $account, array_replace( array( 'user_activation_key' => '' ), (array) self::row( 'shared_users', $account ) ) );
		self::assertSame( $account, self::row( 'wp_other', $account ) );
		self::assertSame( array( 'USER_ACTIVATION_KEY' => '' ), self::row( 'shared_users', array( 'USER_ACTIVATION_KEY' => '1:$x' ) ) );
	}

	/** What a later version stores beside them stays away until somebody says that it goes. */
	public function testOfTheSettingsOnlyTheOnesNamedGoAndWriteAccessIsOff(): void {
		$goes = static fn( string $raw ): array => unserialize( (string) self::row( 'wp_options', array( 'option_name' => 'ab_mcp_options', 'option_value' => $raw ) )['option_value'] );
		self::assertSame( array( 'site_mode' => 'read', 'oauth_cimd' => false, 'rate_limit_per_min' => 5 ), $goes( serialize( array( 'oauth_cimd' => false, 'site_mode' => 'full', 'staging' => array( 'role' => array() ), 'preview_protection' => array( 'hash' => 'x' ), 'full_confirmation' => array(), 'later' => 1, 'rate_limit_per_min' => 5, 'audit_enabled' => array( 'x' ) ) ) ) );
		foreach ( array( '', 'x', 'a:1:{', 'O:8:"stdClass":0:{}' ) as $raw ) {
			self::assertSame( array( 'site_mode' => 'read' ), $goes( $raw ) );
		}
	}

	/** What opens the store of its pictures stays away, whatever else the plugin has set goes; a row nobody can read does not go. */
	public function testThePicturesOfAStoreGoWithoutTheAccessToIt(): void {
		$goes   = static fn( string $name, string $raw ): ?array => self::row( 'wp_options', array( 'option_name' => $name, 'option_value' => $raw ) );
		$stays  = array( 'provider' => 'aws', 'bucket' => 'it-bucket', 'region' => 'eu-central-1', 'serve-from-s3' => true, 'object-prefix' => 'wp-content/uploads/', 'signed-urls-key-id' => '', 'nested' => array( 'key-file' => 'x' ) );
		$access = array_fill_keys( array( 'access-key-id', 'secret-access-key', 'aws-access-key-id', 'aws-secret-access-key', 'use-server-roles', 'key-file', 'key-file-path' ), 'placeholder' );
		foreach ( array( 'tantan_wordpress_s3', 'Tantan_WordPress_S3' ) as $name ) {
			self::assertSame( array( 'option_name' => $name, 'option_value' => serialize( $stays ) ), $goes( $name, serialize( array_slice( $access, 0, 3 ) + $stays + $access ) ) );
			self::assertSame( serialize( $stays ), $goes( $name, serialize( $stays ) )['option_value'] );
			foreach ( array( '', 'x', 'a:1:{s:13:"access-key-id";s:1:"x"' ) as $raw ) {
				self::assertNull( $goes( $name, $raw ) );
			}
		}
		self::assertNull( $goes( 'aws_settings', serialize( array( 'access_key_id' => 'placeholder' ) ) ) );
		self::assertSame( serialize( $access ), $goes( 'another_plugin', serialize( $access ) )['option_value'] );
	}

	/** Of each service its own two fields; where the pictures are, goes. */
	public function testThePicturesOfAStoreWithSeveralServicesGoWithoutTheAccessToAny(): void {
		$goes = static fn( string $raw ): ?array => self::row( 'wp_options', array( 'option_name' => 'advmo_credentials', 'option_value' => $raw ) );
		$all  = static fn( array $access ): array => array( 'aws' => $access + array( 'bucket' => 'it-bucket', 'region' => 'eu-central-1', 'domain' => 'https://media.example.org' ), 'minio' => $access + array( 'endpoint' => 'https://example.org' ), 'odd' => 'x' );
		self::assertSame( serialize( $all( array() ) ), $goes( serialize( $all( array( 'key' => 'placeholder', 'secret' => 'placeholder' ) ) ) )['option_value'] );
		self::assertNull( $goes( 'x' ) );
	}

	/** Where each part of an access has a row of its own, the row stays away. */
	#[TestWith( array( 'sm_key_json', true ) )]
	#[TestWith( array( 'as3cf_constant_AS3CF_SETTINGS', true ) )]
	#[TestWith( array( 'as3cf_constant_WPOS3_SETTINGS', true ) )]
	#[TestWith( array( 'sm_bucket', false ) )]
	#[TestWith( array( 'advmo_settings', false ) )]
	#[TestWith( array( 'mcloud-storage-s3-access-key', true ) )]
	#[TestWith( array( 'mcloud-storage-s3-secret', true ) )]
	#[TestWith( array( 'mcloud-storage-s3-use-credential-provider', true ) )]
	#[TestWith( array( 'mcloud-storage-google-credentials', true ) )]
	#[TestWith( array( 'mcloud-storage-application-default-credentials', true ) )]
	#[TestWith( array( 'mcloud-storage-backblaze-account-id', true ) )]
	#[TestWith( array( 'mcloud-storage-backblaze-key', true ) )]
	#[TestWith( array( 'mcloud-storage-bunnycdn-apikey', true ) )]
	#[TestWith( array( 'mcloud-storage-supabase-key', true ) )]
	#[TestWith( array( 'ilab-media-s3-access-key', true ) )]
	#[TestWith( array( 'ilab-media-s3-secret', true ) )]
	#[TestWith( array( 'ilab-media-google-credentials', true ) )]
	#[TestWith( array( 'ilab-media-backblaze-account-id', true ) )]
	#[TestWith( array( 'ilab-media-backblaze-key', true ) )]
	#[TestWith( array( 'ilab-media-s3-bucket', false ) )]
	#[TestWith( array( 'mcloud-storage-s3-bucket', false ) )]
	#[TestWith( array( 'mcloud-storage-provider', false ) )]
	public function testARowThatIsPartOfAnAccessToAStoreStaysAway( string $name, bool $stays ): void {
		self::assertSame( $stays, self::left()->stays( 'wp_options', $name ) );
		self::assertSame( $stays, null === self::row( 'wp_options', array( 'option_name' => $name, 'option_value' => 'placeholder' ) ) );
	}

	/** A new setting needs an answer whether it goes along. */
	public function testEverySettingWithADefaultHasAnAnswer(): void {
		self::assertSame( array( 'site_mode' ), array_values( array_diff( array_keys( AB_MCP_Settings::defaults() ), Left::SETTINGS ) ) );
	}

	#[TestWith( array( 'upload_path', '', false ) )]
	#[TestWith( array( 'upload_path', 'wp-content/uploads', false ) )]
	#[TestWith( array( 'upload_path', 'files..old/x', false ) )]
	#[TestWith( array( 'upload_path', '..', true ) )]
	#[TestWith( array( 'upload_path', 'wp-content/../../x', true ) )]
	#[TestWith( array( 'upload_path', '..\\x', true ) )]
	#[TestWith( array( 'upload_path', '/home/u/public_html/staging/files', false ) )]
	#[TestWith( array( 'upload_path', '/home/u/public_html/staging', false ) )]
	#[TestWith( array( 'upload_path', '/home/u/public_html/staging2/files', true ) )]
	#[TestWith( array( 'upload_path', '/home/u/public_html/files', true ) )]
	#[TestWith( array( 'upload_path', '/home/u/public_html/staging/../files', true ) )]
	#[TestWith( array( 'upload_path', 's3://bucket/files', true ) )]
	#[TestWith( array( 'upload_path', 'D:\\files', true ) )]
	#[TestWith( array( 'Upload_Path', '/files', true ) )]
	#[TestWith( array( 'upload_url_path', '', false ) )]
	#[TestWith( array( 'upload_url_path', 'https://example.com/shop/staging/files/', false ) )]
	#[TestWith( array( 'upload_url_path', 'http://EXAMPLE.com/shop/staging', false ) )]
	#[TestWith( array( 'upload_url_path', 'https://example.com/shop/files', true ) )]
	#[TestWith( array( 'upload_url_path', 'https://example.com/shop/staging/../files', true ) )]
	#[TestWith( array( 'upload_url_path', 'https://cdn.example.com/shop/staging', true ) )]
	#[TestWith( array( 'upload_url_path', '/files', true ) )]
	#[TestWith( array( 'another_path', '/files', false ) )]
	public function testThePlaceOfTheUploadsIsInTheCopyOrIsNotNamed( string $name, string $value, bool $elsewhere ): void {
		$columns = array( array( 'name' => 'option_name' ), array( 'name' => 'option_value' ) );
		self::assertSame( $elsewhere, self::left()->elsewhere( 'wp_options', $columns, array( $name, $value ) ) );
		self::assertFalse( self::left()->elsewhere( 'wp_postmeta', $columns, array( $name, $value ) ) );
		self::assertSame( $elsewhere, self::left()->elsewhere( 'wp_options', array( array( 'name' => 'OPTION_NAME' ), array( 'name' => 'OPTION_VALUE' ) ), array( $name, $value ) ) );
	}

	public function testAFolderOfWindowsIsReadWithEitherStroke(): void {
		$columns = array( array( 'name' => 'option_name' ), array( 'name' => 'option_value' ) );
		self::assertFalse( self::left( 'wp_', 'C:\\web\\site' )->elsewhere( 'wp_options', $columns, array( 'upload_path', 'C:\\web\\site\\staging\\files' ) ) );
		self::assertTrue( self::left( 'wp_', 'C:\\web\\site' )->elsewhere( 'wp_options', $columns, array( 'upload_path', 'C:\\web\\site\\files' ) ) );
	}
}
