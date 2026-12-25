<?php
/**
 * The rules of canon/1 one by one (AB_MCP_Sync_Canon, Z8 decision 11): the
 * addresses of both sites in every form of the replace engine neutral and
 * nothing that only begins like them; serialized values unpacked, nested
 * ones too, keys that begin with "~" kept apart from markers; an object, a
 * reference, a broken or too deep value locks; JSON with sorted keys, lists
 * in order, sets sorted, floats and bytes tagged; the version in every form;
 * the mapped form; the refusal of another version. Against WordPress itself
 * in tests/integration/SyncCanonTest.php.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Replace_Engine;
use AB_MCP_Sync_Canon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/sync/class-sync-canon.php';

final class SyncCanonFormTest extends TestCase {

	private const STAGING = 'https://staging.example.ch';
	private const LIVE    = 'https://www.example.ch';

	private static function ctx(): array {
		return AB_MCP_Sync_Canon::context(
			array( self::STAGING, self::LIVE . '/' ),
			static function ( int $id ) {
				return array( 1 => 'admin', 2 => 'redaktion' )[ $id ] ?? false;
			}
		);
	}

	private static function value( $raw, ?array &$acc = null ) {
		$acc = AB_MCP_Sync_Canon::acc();
		return AB_MCP_Sync_Canon::value( $raw, self::ctx(), $acc, 'post', 'meta:x' );
	}

	/* -------------------------------------------------------- addresses */

	public static function forms(): array {
		$out = array();
		foreach ( AB_MCP_Replace_Engine::FORMS as $form ) {
			$out[ $form ] = array( $form );
		}
		return $out;
	}

	#[DataProvider( 'forms' )]
	public function testBothAddressesAreNeutralInEveryFormOfTheReplaceEngine( string $form ): void {
		$staging = 'Link ' . AB_MCP_Replace_Engine::encode( $form, self::STAGING . '/kontakt/?a=1&b=2' ) . ' Ende';
		$live    = 'Link ' . AB_MCP_Replace_Engine::encode( $form, self::LIVE . '/kontakt/?a=1&b=2' ) . ' Ende';
		$a       = AB_MCP_Sync_Canon::text( $staging, self::ctx() );
		$b       = AB_MCP_Sync_Canon::text( $live, self::ctx() );
		self::assertSame( AB_MCP_Sync_Canon::encode( $a ), AB_MCP_Sync_Canon::encode( $b ) );
		self::assertIsArray( $a );
		$markers = array_values( array_filter( $a['~s'], 'is_array' ) );
		self::assertNotEmpty( $markers );
		self::assertArrayHasKey( '~addr', $markers[0] );
	}

	public function testAPercentEncodedAddressIsReadByItsRoundTripNotAsAnAddressOfItsOwn(): void {
		// Codex, round 23 (A-1): the value of a query variable is read decoded
		// as one address (the marker ~enc with its encoding), in an address
		// of a site and in one of no site alike; the percent-encoded host is
		// no needle of its own (a text holding only it is no address).
		foreach ( array( 'rawurlencode', 'urlencode' ) as $encoder ) {
			foreach ( array( self::STAGING . '/wp-login.php?redirect_to=', 'https://twitter.com/intent/tweet?url=' ) as $outer ) {
				$staging = $outer . call_user_func( $encoder, self::STAGING . '/~kontakt/?a=1' );
				$live    = $outer . call_user_func( $encoder, self::LIVE . '/~kontakt/?a=1' );
				$a       = AB_MCP_Sync_Canon::text( $staging, self::ctx() );
				$b       = AB_MCP_Sync_Canon::text( $live, self::ctx() );
				self::assertSame( AB_MCP_Sync_Canon::encode( $a ), AB_MCP_Sync_Canon::encode( $b ), $staging );
				self::assertIsArray( $a, $staging );
				$enc = array_values( array_filter( $a['~s'], static fn( $p ) => is_array( $p ) && isset( $p['~enc'] ) ) );
				self::assertSame( $encoder, $enc[0]['~enc'] ?? null, $staging );
				self::assertSame( 'plain', array_values( array_filter( $enc[0]['v']['~s'], 'is_array' ) )[0]['~addr'] ?? null, 'The host inside, as an address of the context.' );
			}
		}
		self::assertSame( 'x=' . rawurlencode( self::STAGING ), AB_MCP_Sync_Canon::text( 'x=' . rawurlencode( self::STAGING ), self::ctx() ), 'Not an address by itself.' );
		$form = AB_MCP_Sync_Canon::text( self::STAGING . '/?u=%2Fkontakt%2F', self::ctx() );
		self::assertSame( array( '~s' => array( array( '~addr' => 'plain' ), '/?u=%2Fkontakt%2F' ) ), $form, 'A value without an id and without a host: no round trip.' );
		// Codex, round 23 (A-6): "%" after the host continues it.
		self::assertSame( self::STAGING . '%2Eother.test/', AB_MCP_Sync_Canon::text( self::STAGING . '%2Eother.test/', self::ctx() ) );
	}

	public function testOnlyTheAddressItselfIsNeutralNotWhatBeginsLikeIt(): void {
		foreach ( array( 'https://staging.example.chx.com/a', 'https://staging.example.ch.evil.com/', 'https://staging.example.ch:8443/', 'https://staging.example.ch-x/' ) as $text ) {
			self::assertSame( $text, AB_MCP_Sync_Canon::text( $text, self::ctx() ), $text );
		}
		foreach ( array( 'https://staging.example.ch', 'https://staging.example.ch/', 'https://staging.example.ch?x', 'Siehe https://staging.example.ch.', '"https://staging.example.ch"' ) as $text ) {
			self::assertIsArray( AB_MCP_Sync_Canon::text( $text, self::ctx() ), $text );
		}
		// The longer address wins where both would fit.
		$ctx = AB_MCP_Sync_Canon::context( array( 'https://a.ch', 'https://a.ch/sub' ) );
		self::assertSame( array( '~s' => array( array( '~addr' => 'plain' ), '/subx' ) ), AB_MCP_Sync_Canon::text( 'https://a.ch/subx', $ctx ), 'Not /sub: the path goes on.' );
		self::assertSame( array( '~s' => array( array( '~addr' => 'plain' ), '/' ) ), AB_MCP_Sync_Canon::text( 'https://a.ch/sub/', $ctx ) );
		// Neither an address without a scheme, nor anything without addresses.
		self::assertSame( '', AB_MCP_Sync_Canon::context( array( 'staging.example.ch', '' ) )['pattern'] );
	}

	/* ----------------------------------------------------------- values */

	public function testASerializedValueIsUnpackedAndAlikeAcrossSitesWhateverItsLengthPrefix(): void {
		$staging = serialize( array( 'url' => self::STAGING . '/x', 'n' => 2 ) );
		$live    = serialize( array( 'url' => self::LIVE . '/x', 'n' => 2 ) );
		self::assertNotSame( strlen( $staging ), strlen( $live ) );
		self::assertSame( AB_MCP_Sync_Canon::encode( self::value( $staging ) ), AB_MCP_Sync_Canon::encode( self::value( $live ) ) );
		self::assertArrayHasKey( '~php', self::value( $staging ) );
		// Nested serialization as well.
		$nested_a = serialize( array( 'inner' => serialize( array( 'u' => self::STAGING ) ) ) );
		$nested_b = serialize( array( 'inner' => serialize( array( 'u' => self::LIVE ) ) ) );
		self::assertSame( AB_MCP_Sync_Canon::encode( self::value( $nested_a ) ), AB_MCP_Sync_Canon::encode( self::value( $nested_b ) ) );
		// A text that only looks like a number is not unpacked.
		self::assertSame( 'a:1', self::value( 'a:1' ) );
	}

	public function testAStoredKeyThatBeginsWithATildeIsNoMarker(): void {
		$marker = self::value( serialize( array( 'sticky' => array( '~ref' => 'post', 'id' => 12 ) ) ) );
		self::assertSame( array( '~php' => array( 'sticky' => array( '~~ref' => 'post', 'id' => 12 ) ) ), $marker );
		self::assertSame( array( '~php' => array( '~~~x' => 1 ) ), self::value( serialize( array( '~~x' => 1 ) ) ) );
	}

	public static function locked(): array {
		return array(
			'an object'                 => array( 'O:8:"stdClass":1:{s:1:"a";i:1;}', '*:php_object' ),
			'an object inside an array' => array( 'a:1:{i:0;O:4:"Demo":0:{}}', '*:php_object' ),
			'an enum'                   => array( 'E:7:"Demo:A";', '*:php_object' ),
			'a reference'               => array( 'a:2:{i:0;i:1;i:1;R:2;}', '*:php_object' ),
			'a Serializable record'     => array( 'a:1:{i:0;C:4:"Demo":0:{}}', '*:php_object' ),
			'a broken value'            => array( 'a:2:{i:0;s:5:"kurz";}', '*:php_object' ),
			'a wrong length'            => array( 'a:1:{i:0;s:9:"kurz";}', '*:php_object' ),
		);
	}

	#[DataProvider( 'locked' )]
	public function testWhatCannotBeUnpackedLocksAndStaysText( string $raw, string $lock ): void {
		$form = self::value( $raw, $acc );
		self::assertSame( array( $lock ), array_column( $acc['locks'], 'key' ) );
		self::assertSame( 'meta:x', $acc['locks'][0]['at'] );
		self::assertSame( 'Z8d', $acc['locks'][0]['stage'] );
		self::assertSame( $raw, $form );
		self::assertFalse( class_exists( 'Demo', false ) );
	}

	public function testAValueThatDoesNotUnpackLocksAsUnreadable(): void {
		$read = AB_MCP_Sync_Canon::unserialized( 'a:1:{i:0;i:1;i:1;i:2;}' );
		self::assertFalse( $read['ok'] );
		self::assertSame( 'unreadable_value', $read['why'] );
		self::value( 'a:1:{i:0;i:1;i:1;i:2;}', $acc );
		self::assertSame( array( '*:unreadable_value' ), array_column( $acc['locks'], 'key' ) );
		// What is_serialized() does not take is text, as WordPress reads it.
		self::assertSame( 'a:1:{i:0;i:1;}garbage', self::value( 'a:1:{i:0;i:1;}garbage' ) );
		self::assertTrue( AB_MCP_Sync_Canon::unserialized( 'b:0;' )['ok'], 'false is a value, not a failure.' );
		self::assertFalse( AB_MCP_Sync_Canon::unserialized( 'b:0;' )['value'] );
	}

	/** The settings of a theme with a header image chosen in the Customizer, as Custom_Image_Header::set_header_image() stores them. */
	private static function theme_row( array $over = array() ): array {
		return $over + array(
			'header_image'      => self::LIVE . '/wp-content/uploads/2026/12/kopf.jpg',
			'header_image_data' => (object) array(
				'attachment_id' => 12,
				'url'           => self::LIVE . '/wp-content/uploads/2026/12/kopf.jpg',
				'thumbnail_url' => self::LIVE . '/wp-content/uploads/2026/12/kopf.jpg',
				'height'        => 250,
				'width'         => 1000,
			),
			'header_textcolor'  => '333333',
		);
	}

	public function testTheRowOfAThemeReadsWithTheHeaderImageOfWordPressAndGivesItsBytesBack(): void {
		$raw  = serialize( self::theme_row() );
		$read = AB_MCP_Sync_Canon::theme_row( $raw );
		self::assertSame( array( true, '' ), array( $read['ok'], $read['why'] ) );
		self::assertInstanceOf( \stdClass::class, $read['value']['header_image_data'] );
		self::assertSame( 12, $read['value']['header_image_data']->attachment_id );
		self::assertSame( '333333', $read['value']['header_textcolor'] );
		self::assertSame( $raw, serialize( $read['value'] ) );
		// A row without the object reads as every stored value does.
		foreach ( array( serialize( array( 'header_image_data' => array( 'attachment_id' => 12 ) ) ), serialize( array() ), 'kein Array', 'b:0;' ) as $plain ) {
			self::assertSame( AB_MCP_Sync_Canon::unserialized( $plain ), AB_MCP_Sync_Canon::theme_row( $plain ) );
		}
		// Nowhere else: an option or a field with the text of such a row stays locked.
		self::assertSame( array( false, 'php_object' ), array( AB_MCP_Sync_Canon::unserialized( $raw )['ok'], AB_MCP_Sync_Canon::unserialized( $raw )['why'] ) );
		self::value( $raw, $acc );
		self::assertSame( array( '*:php_object' ), array_column( $acc['locks'], 'key' ) );
	}

	public static function other_objects(): array {
		$raw  = serialize( self::theme_row() );
		$data = self::theme_row()['header_image_data'];
		$deep = (object) ( array( 'more' => (object) array( 'a' => 1 ) ) + (array) $data );
		return array(
			'another class there'             => array( str_replace( 'O:8:"stdClass"', 'O:8:"DemoKlas"', $raw ) ),
			'the class in capital letters'    => array( str_replace( 'O:8:"stdClass"', 'O:8:"STDCLASS"', $raw ) ),
			'the object under another name'   => array( serialize( array( 'header_video_data' => $data ) ) ),
			'one level deeper'                => array( serialize( array( 'zz' => array( 'header_image_data' => $data ) ) ) ),
			'one level deeper beside the array of it' => array( serialize( array( 'header_image_data' => (array) $data, 'zz' => array( 'header_image_data' => $data ) ) ) ),
			'a second object beside it'       => array( serialize( self::theme_row( array( 'zz' => (object) array( 'a' => 1 ) ) ) ) ),
			'a second object inside it'       => array( serialize( self::theme_row( array( 'header_image_data' => $deep ) ) ) ),
			'its text inside a text'          => array( serialize( array( 'zz' => $raw, 'o' => (object) array() ) ) ),
			'a reference inside it'           => array( str_replace( 's:5:"width";i:1000;', 's:5:"width";R:2;', $raw ) ),
			'a key of it as a number'         => array( str_replace( 's:5:"width";i:1000;', 'i:5;i:1000;', $raw ) ),
			'a character more than was stored' => array( $raw . "\n" ),
		);
	}

	#[DataProvider( 'other_objects' )]
	public function testARowOfAThemeWithAnyOtherObjectStaysLocked( string $raw ): void {
		$read = AB_MCP_Sync_Canon::theme_row( $raw );
		self::assertSame( array( false, null, 'php_object' ), array( $read['ok'], $read['value'], $read['why'] ) );
		self::assertSame( AB_MCP_Sync_Canon::unserialized( $raw ), $read );
		self::assertFalse( class_exists( 'DemoKlas', false ) );
	}

	public function testTooDeepAndTooManyLayersLock(): void {
		$deep = 'i:1;';
		for ( $i = 0; $i < AB_MCP_Sync_Canon::MAX_DEPTH + 2; $i++ ) {
			$deep = 'a:1:{i:0;' . $deep . '}';
		}
		self::value( $deep, $acc );
		self::assertSame( array( '*:unreadable_value' ), array_column( $acc['locks'], 'key' ) );
		self::assertFalse( AB_MCP_Sync_Canon::finish( 'option', 'x', array(), array(), $acc )['complete'], 'Not read to its end: not complete.' );

		$layered = 'x';
		for ( $i = 0; $i < AB_MCP_Sync_Canon::MAX_LAYERS + 1; $i++ ) {
			$layered = serialize( $layered );
		}
		self::value( $layered, $acc );
		self::assertSame( array( '*:unreadable_value' ), array_column( $acc['locks'], 'key' ) );
		self::assertFalse( AB_MCP_Sync_Canon::finish( 'option', 'x', array(), array(), $acc )['complete'] );
	}

	public function testAPlaceTooDeepWithoutAKindLocksWhenTheObjectIsFinished(): void {
		$acc = AB_MCP_Sync_Canon::acc();
		AB_MCP_Sync_Canon::too_deep( $acc, 'meta:x' );
		AB_MCP_Sync_Canon::too_deep( $acc, 'meta:x' );
		self::assertSame( array(), $acc['locks'] );
		$result = AB_MCP_Sync_Canon::finish( 'post', '1', array(), array(), $acc );
		self::assertSame( array( array( '*:unreadable_value', 'meta:x' ) ), array_map( static fn( $l ) => array( $l['key'], $l['at'] ), $result['locks'] ) );
		self::assertSame( array( 'depth:meta:x' ), $result['unread'] );
	}

	/* --------------------------------------------------------- encoding */

	public function testTheJsonIsSortedListsKeepTheirOrderSetsAreSorted(): void {
		self::assertSame( '{"a":1,"b":[3,1,2],"c":{"x":1,"y":2}}', AB_MCP_Sync_Canon::encode( array( 'c' => array( 'y' => 2, 'x' => 1 ), 'b' => array( 3, 1, 2 ), 'a' => 1 ) ) );
		self::assertSame( AB_MCP_Sync_Canon::encode( AB_MCP_Sync_Canon::set( array( 'b', 'a', array( 'z' => 1 ) ) ) ), AB_MCP_Sync_Canon::encode( AB_MCP_Sync_Canon::set( array( array( 'z' => 1 ), 'a', 'b' ) ) ) );
		self::assertNotSame( AB_MCP_Sync_Canon::encode( array( 'b', 'a' ) ), AB_MCP_Sync_Canon::encode( array( 'a', 'b' ) ) );
		// Types stay apart.
		$seen = array();
		foreach ( array( 1, '1', 1.0, true, null, '', 0, array(), array( '~b' => 'MQ==' ) ) as $v ) {
			$seen[ AB_MCP_Sync_Canon::encode( array( $v ) ) ] = true;
		}
		self::assertCount( 9, $seen );
		self::assertSame( '[{"~f":"' . bin2hex( pack( 'E', 0.1 ) ) . '"}]', AB_MCP_Sync_Canon::encode( array( 0.1 ) ) );
		self::assertSame( '[{"~b":"' . base64_encode( "\xff\xfe" ) . '"}]', AB_MCP_Sync_Canon::encode( array( "\xff\xfe" ) ) );
		self::assertSame( hash( 'sha256', '[1]' ), AB_MCP_Sync_Canon::hash( array( 1 ) ) );
	}

	public function testAFloatIsItsBitsWhateverSerializePrecisionSays(): void {
		$saved = ini_get( 'serialize_precision' );
		try {
			$forms = array();
			foreach ( array( '-1', '17', '3' ) as $precision ) {
				ini_set( 'serialize_precision', $precision );
				$forms[ $precision ] = array(
					AB_MCP_Sync_Canon::encode( self::value( 'd:0.1;' ) ),
					AB_MCP_Sync_Canon::encode( array( 1.2341 ) ),
					AB_MCP_Sync_Canon::encode( array( 1.2342 ) ),
				);
			}
		} finally {
			ini_set( 'serialize_precision', (string) $saved );
		}
		self::assertSame( $forms['-1'], $forms['17'], 'Alike under every setting.' );
		self::assertSame( $forms['-1'], $forms['3'] );
		self::assertNotSame( $forms['3'][1], $forms['3'][2], 'Two values stay two values under a low setting.' );
		self::assertSame( AB_MCP_Sync_Canon::encode( array( '~php' => 0.1 ) ), $forms['-1'][0], 'A float of a serialized value is the value WordPress reads.' );
		self::assertSame( AB_MCP_Sync_Canon::encode( self::value( 'd:0.1;' ) ), AB_MCP_Sync_Canon::encode( self::value( 'd:0.10;' ) ), 'The same value in other digits.' );
	}

	public function testAKeyThatIsNoUtf8IsKeptByItsBytes(): void {
		$ff = self::value( serialize( array( "\xff" => 1 ) ) );
		$fe = self::value( serialize( array( "\xfe" => 1 ) ) );
		self::assertNotSame( '', AB_MCP_Sync_Canon::encode( $ff ) );
		self::assertNotSame( AB_MCP_Sync_Canon::hash( $ff ), AB_MCP_Sync_Canon::hash( $fe ) );
		self::assertNotSame( AB_MCP_Sync_Canon::hash( $ff ), AB_MCP_Sync_Canon::hash( self::value( serialize( array( 'ff' => 1 ) ) ) ) );
		self::assertNotSame( AB_MCP_Sync_Canon::hash( $ff ), AB_MCP_Sync_Canon::hash( self::value( serialize( array( '~k:ff' => 1 ) ) ) ), 'A stored key with the tag is no such key.' );
		self::assertSame( '{"~php":{"~k:ff":1}}', AB_MCP_Sync_Canon::encode( $ff ) );
		// What JSON cannot hold at all locks and leaves the object incomplete.
		$acc    = AB_MCP_Sync_Canon::acc();
		$result = AB_MCP_Sync_Canon::finish( 'option', 'x', array(), array( 'value' => INF ), $acc );
		self::assertSame( '{"canon":"canon/1","kind":"option","value":{"~f":"' . bin2hex( pack( 'E', INF ) ) . '"}}', AB_MCP_Sync_Canon::encode( $result['form'] ), 'A float of any value has its bits.' );
	}

	public function testABackupReadsBackBytesThatAreNoUtf8AsBytesNotAsTheMarker(): void {
		// GitHub Codex round 2 on free#137 (P2): a backup of a run is written
		// in the one spelling of encode(), which writes bytes that are no
		// UTF-8 as {"~b":"<base64>"}; read back with json_decode() alone, the
		// value was an array, and the way back wrote «Array» into the row.
		// decode() is the inverse for such a form (texts, bytes, integers,
		// booleans and null under text keys): the bytes come back.
		$kept = array(
			'row'   => array( 'post_title' => "Caf\xE9", 'post_content' => 'Hello.', 'menu_order' => '0' ),
			'meta'  => array( array( 'meta_id' => 7, 'key' => 'note', 'value' => "raw\xE9" ), array( 'meta_id' => 8, 'key' => "k\xFF", 'value' => '' ) ),
			'terms' => array( array( 'taxonomy' => 'category', 'term_id' => 3, 'slug' => 'news', 'term_order' => 0 ) ),
			'flags' => array( 'absent' => false, 'none' => null ),
		);
		$json = AB_MCP_Sync_Canon::encode( array( 'data' => $kept, 'format' => 'ab-sync-backup/1', 'run_id' => 5 ) );
		self::assertStringContainsString( '{"~b":"' . base64_encode( "raw\xE9" ) . '"}', $json, 'Written as the marker.' );
		$back = AB_MCP_Sync_Canon::decode( $json );
		self::assertIsArray( $back );
		self::assertSame( 5, $back['run_id'] );
		self::assertSame( "raw\xE9", $back['data']['meta'][0]['value'], 'The bytes, not the marker.' );
		self::assertSame( "k\xFF", $back['data']['meta'][1]['key'] );
		self::assertSame( "Caf\xE9", $back['data']['row']['post_title'] );
		self::assertSame( 7, $back['data']['meta'][0]['meta_id'], 'Integers stay integers.' );
		self::assertSame( array( 'absent' => false, 'none' => null ), $back['data']['flags'] );
		self::assertSame( array( 'data', 'format', 'run_id' ), array_keys( $back ), 'Nothing added.' );
		self::assertEquals( $kept['terms'], $back['data']['terms'], 'The same pairs of key and value (encode() sorts the keys; their order is no part of a row).' );
		self::assertEquals( $kept['row'], $back['data']['row'] );
		// A marker that does not read back is no backup of this spelling: null, fail closed.
		self::assertNull( AB_MCP_Sync_Canon::decode( '{"data":{"value":{"~b":"***"}}}' ), 'Not base64.' );
		self::assertNull( AB_MCP_Sync_Canon::decode( '{"data":{"value":{"~b":"' . base64_encode( 'abc' ) . '"}}}' ), 'UTF-8 is never written as the marker.' );
		self::assertNull( AB_MCP_Sync_Canon::decode( '{"data":{"value":{"~b":1}}}' ) );
		self::assertNull( AB_MCP_Sync_Canon::decode( '{"data":{"value":{"~f":"3ff199999999999a"}}}' ), 'No backup carries a float.' );
		self::assertNull( AB_MCP_Sync_Canon::decode( '{"data":{"~k:ff":1}}' ), 'No backup carries a key that is no UTF-8.' );
		self::assertNull( AB_MCP_Sync_Canon::decode( '{"data":[1.5]}' ), 'A bare float is not the text of encode().' );
		self::assertNull( AB_MCP_Sync_Canon::decode( '{"data":' ), 'Not JSON.' );
		self::assertNull( AB_MCP_Sync_Canon::decode( '{"a":{"b":{"c":1}}}', 2 ), 'Deeper than asked.' );
		self::assertSame( array( '~b' => 'x', 'y' => 1 ), AB_MCP_Sync_Canon::decode( '{"~b":"x","y":1}' ), 'Only an object of the one key is the marker.' );
	}

	public function testTheVersionIsPartOfEveryFormAndAnotherIsRefused(): void {
		$acc    = AB_MCP_Sync_Canon::acc();
		$result = AB_MCP_Sync_Canon::finish( 'option', 'blogname', array(), array( 'value' => 'x' ), $acc );
		self::assertSame( 'canon/1', $result['form']['canon'] );
		self::assertSame( hash( 'sha256', '{"canon":"canon/1","kind":"option","value":"x"}' ), $result['hash'] );
		self::assertSame( strlen( '{"canon":"canon/1","kind":"option","value":"x"}' ), $result['size'] );
		self::assertTrue( $result['complete'] );
		$acc['unread'][] = 'options';
		self::assertFalse( AB_MCP_Sync_Canon::finish( 'option', 'blogname', array(), array(), $acc )['complete'] );

		self::assertNull( AB_MCP_Sync_Canon::version_refusal( 'canon/1' ) );
		foreach ( array( 'canon/2', '', null, 'canon/1 ' ) as $theirs ) {
			$no = AB_MCP_Sync_Canon::version_refusal( $theirs );
			self::assertInstanceOf( \WP_Error::class, $no );
			self::assertStringContainsString( 'try again', $no->get_error_message() );
		}
	}

	/* ------------------------------------------------------- references */

	/**
	 * Prüft, a lock is no part of the checksum: a page with an icon, locked
	 * before «klick-svg» and free since, keeps the one its pair was made with.
	 */
	public function testALockIsNoPartOfTheChecksum(): void {
		$free   = AB_MCP_Sync_Canon::acc();
		$locked = $free;
		AB_MCP_Sync_Canon::lock( $locked, 'post', 'html_outside_kses', 'post_content' );
		self::assertSame( array( '*:html_outside_kses' ), array_column( $locked['locks'], 'key' ) );
		$hash = static fn( array $acc ): string => AB_MCP_Sync_Canon::finish( 'post', '7', array(), array( 'content' => '<svg><path d="M0 0"></path></svg>' ), $acc )['hash'];
		self::assertSame( $hash( $free ), $hash( $locked ) );
	}

	public function testTheMappedFormPutsTheIdsIntoTheOtherIdSpace(): void {
		$form = array(
			'parent' => AB_MCP_Sync_Canon::ref( 'post', 12 ),
			'terms'  => AB_MCP_Sync_Canon::set( array( AB_MCP_Sync_Canon::ref( 'term', 5 ), AB_MCP_Sync_Canon::ref( 'term', 6 ) ) ),
			'author' => array( '~ref' => 'user', 'login' => 'admin' ),
			'text'   => array( '~s' => array( 'class="wp-image-', AB_MCP_Sync_Canon::ref( 'post', 12 ) + array( 'text' => true ), '"' ) ),
		);
		$map  = array(
			'post' => array( 12 => 340 ),
			'term' => array( 5 => 50, 6 => 4 ),
		);
		$live = array(
			'parent' => AB_MCP_Sync_Canon::ref( 'post', 340 ),
			'terms'  => AB_MCP_Sync_Canon::set( array( AB_MCP_Sync_Canon::ref( 'term', 4 ), AB_MCP_Sync_Canon::ref( 'term', 50 ) ) ),
			'author' => array( '~ref' => 'user', 'login' => 'admin' ),
			'text'   => array( '~s' => array( 'class="wp-image-', AB_MCP_Sync_Canon::ref( 'post', 340 ) + array( 'text' => true ), '"' ) ),
		);
		self::assertSame( AB_MCP_Sync_Canon::hash( $live ), AB_MCP_Sync_Canon::hash( AB_MCP_Sync_Canon::mapped( $form, $map ) ) );
		// Without a counterpart, never alike to any id.
		$unmapped = AB_MCP_Sync_Canon::mapped( $form, array( 'post' => array( 12 => null ) ) );
		self::assertSame( array( 'unmapped' => 12, '~ref' => 'post' ), $unmapped['parent'] );
	}

	public function testAnAuthorIsHisLogin(): void {
		$acc = AB_MCP_Sync_Canon::acc();
		self::assertSame( array( '~ref' => 'user', 'login' => 'redaktion' ), AB_MCP_Sync_Canon::user( 2, self::ctx(), $acc, 'post_author' ) );
		self::assertSame( array( '~ref' => 'user', 'missing' => 9 ), AB_MCP_Sync_Canon::user( 9, self::ctx(), $acc, 'post_author' ) );
		self::assertSame( 0, AB_MCP_Sync_Canon::user( 0, self::ctx(), $acc, 'post_author' ) );
		self::assertSame( array( 'user', 'user' ), array_column( $acc['refs'], 'space' ) );
		$ctx = AB_MCP_Sync_Canon::context( array(), static fn() => null );
		AB_MCP_Sync_Canon::user( 3, $ctx, $acc, 'post_author' );
		self::assertSame( array( 'post_author' ), $acc['unread'], 'A login that could not be read leaves the object incomplete.' );
	}
}
