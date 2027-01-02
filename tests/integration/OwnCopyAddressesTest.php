<?php
/**
 * Who opens a staging copy this site makes of itself stays in it, whatever
 * the web server does with an address no file has (support/folder-router.php:
 * one that hands it to this site, as nginx does, and one that reads
 * .htaccess): AB_MCP_Own_Copy_Addresses finds out which one it is,
 * AB_MCP_Own_Copy_Forward hands on what this site gets of the copy, and
 * AB_MCP_Own_Copy_Inside is what runs in the copy. This site never takes a
 * form or a call that is for the copy.
 *
 * What a single address becomes: tests/OwnCopyForwardTest.php.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Sites;
use AB_MCP_Own_Copy_Config as Config;
use AB_MCP_Own_Copy_Forward as Forward;
use AB_MCP_Own_Copy_Inside as Inside;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use WP_Error;
use WP_HTML_Tag_Processor;

require_once __DIR__ . '/support/trait-own-copy-stands.php';

final class OwnCopyAddressesTest extends TestCase {

	use OwnCopyFolder {
		setUpBeforeClass as private anew;
	}
	use OwnCopyStands;

	/** The name of the copy, which every page of it has in its title and no page of this site. */
	private const ITS = 'The copy';

	/** @var array<string,int> The contents of both, by name. */
	private static $ids = array();

	public static function setUpBeforeClass(): void {
		self::anew();
		foreach ( array( 'permalink_structure' => '/%postname%/', 'rewrite_rules' => '' ) as $name => $value ) {
			$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->options, array( 'option_value' => $value ), array( 'option_name' => $name ) );
		}
		wp_cache_flush();
		$category = (int) wp_insert_term( 'News', 'category', array( 'slug' => 'news' ) )['term_id'];
		$add      = static fn( string $type, string $name, string $text ): int => (int) wp_insert_post( array( 'post_type' => $type, 'post_status' => 'publish', 'post_title' => ucfirst( $name ), 'post_name' => $name, 'post_content' => wp_slash( $text ), 'post_category' => array( $category ), 'comment_status' => 'open' ) );
		kses_remove_filters();
		self::$ids = array(
			'news'    => $category,
			'contact' => $add( 'page', 'contact', 'Write to us.' ),
			'tips'    => $add( 'page', 'staging-tipps', 'Of this site.' ),
			'links'   => $add( 'page', 'links', '<!-- wp:html --><p><a id="whole" href="' . self::address() . '/contact/">a</a> <a id="short" href="/contact/">b</a> <a id="query" href="/?s=x&amp;a=1#top">c</a> <a id="twice" href="/staging/contact/">d</a>'
				. ' <a id="file" href="/wp-content/uploads/it-only-live.txt">e</a> <a id="other" href="//example.org/x">f</a> <a id="front" href="/">g</a> <a id="near" href="contact/" data-href="/contact/" title=\'say href="/contact/"\'>h</a></p>'
				. '<form id="form" action="/search/" method="get"><input name="s"></form><form id="empty" action=""></form><!-- /wp:html -->' ),
		);
		for ( $n = 1; $n <= 12; $n++ ) {
			self::$ids[ "post-$n" ] = $add( 'post', "post-$n", "Text $n" );
		}
		// It writes its rules.
		wp_remote_get( self::address() . '/' );
	}

	public static function tearDownAfterClass(): void {
		AB_MCP_IT_Sites::reset( 'a' );
	}

	/* ------------------------------------------------------------ helpers */

	private static function option_of_this_site(): ?string {
		return self::one( "SELECT option_value FROM {$GLOBALS['wpdb']->options} WHERE option_name = 'ab_mcp_own_copy_path'" );
	}

	/** The title of the page of the contact, in the copy and here. */
	private static function titles(): array {
		$title = static fn( string $prefix ): ?string => self::one( "SELECT post_title FROM {$prefix}posts WHERE ID = " . self::$ids['contact'] );
		return array( $title( 'abs1_' ), $title( self::live_prefix() ) );
	}

	/** The value of an attribute of the element with this id. */
	private static function of( string $html, string $id, string $attribute ): ?string {
		$tags = new WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			if ( $id === $tags->get_attribute( 'id' ) ) {
				return $tags->get_attribute( $attribute );
			}
		}
		self::fail( "no $id" );
	}

	/* ------------------------------------------- a server without .htaccess */

	public function testEveryPageOfTheCopyIsItsOwnAndThisSiteGetsNoRequest(): void {
		self::assertSame( 'plain', $this->stands( 'nginx' ) );
		$id = self::$ids;
		foreach ( array( '/' => 200, '/?page_id=' . $id['contact'] => 200, '/?p=' . $id['post-3'] => 200, '/?cat=' . $id['news'] => 200, '/?cat=' . $id['news'] . '&paged=2' => 200, '/?s=Text' => 200, '/?feed=rss2' => 200, '/?p=999999' => 404 ) as $path => $status ) {
			$said = $this->goes( '/staging' . $path );
			self::assertSame( array( $status, array() ), array( $said['status'], $said['hops'] ), $path );
			self::assertStringContainsString( self::ITS, $said['body'], $path );
			self::only_the_copy( $path );
			// Each address of a page it gives out stays in it, without a name.
			preg_match_all( '#(?:href=["\']|action=["\']|<link>)(' . preg_quote( self::address(), '#' ) . '[^"\'<\s]*)#', $said['body'], $links );
			self::assertNotSame( array(), $links[1], $path );
			foreach ( $links[1] as $link ) {
				self::assertMatchesRegularExpression( '#/staging(?:/?\z|/?[?\#]|/index\.php|/wp-|/xmlrpc\.php)#', $link, $path );
			}
		}
	}

	public function testAFormAndTheRestApiReachOnlyTheCopy(): void {
		$this->stands( 'nginx' );
		$id   = self::$ids;
		$page = $this->goes( '/staging/?p=' . $id['post-3'] )['body'];
		self::assertSame( self::address() . '/staging/wp-comments-post.php', self::of( $page, 'commentform', 'action' ) );
		$said = $this->goes( '/staging/?page_id=' . $id['contact'], array( 'method' => 'POST', 'body' => array( 'it_form' => 'hello' ) ) );
		self::assertSame( array( 200, array() ), array( $said['status'], $said['hops'] ) );
		self::assertSame( array( array( 'init POST hello', 'plugins_loaded POST hello' ), array() ), array( self::took( 'abs1_' ), self::took( self::live_prefix() ) ) );

		$this->logs_in();
		self::assertSame( 1, preg_match( '#<link rel="https://api\.w\.org/" href="([^"]+)"#', $page, $root ) );
		self::assertSame( self::address() . '/staging/index.php?rest_route=/', $root[1] );
		$said = $this->calls( $root[1], 'wp/v2/pages/' . $id['contact'], array( 'title' => 'Only in the copy' ) );
		self::assertSame( array( 200, 'Only in the copy' ), array( $said['status'], $said['data']['title']['raw'] ?? null ) );
		self::only_the_copy();
		self::assertSame( array( 'Only in the copy', 'Contact' ), self::titles() );
	}

	public function testItsAdministrationThePreviewAndTheEditorWorkInIt(): void {
		$this->stands( 'nginx' );
		$this->logs_in();
		$edit = $this->goes( '/staging/wp-admin/post.php?post=' . self::$ids['contact'] . '&action=edit' );
		self::assertSame( 200, $edit['status'] );
		// The root the editor calls.
		self::assertSame( 1, preg_match( '#createRootURLMiddleware\( "([^"]+)" \)#', $edit['body'], $root ) );
		$root = (string) json_decode( '"' . $root[1] . '"' );
		self::assertSame( self::address() . '/staging/index.php?rest_route=/', $root );
		$said = $this->calls( $root, 'wp/v2/pages', array( 'title' => 'A draft', 'status' => 'draft', 'content' => 'Not yet.' ) );
		self::assertSame( 201, $said['status'] );
		$preview = $this->goes( add_query_arg( 'preview', 'true', $said['data']['link'] ) );
		self::assertSame( 200, $preview['status'] );
		self::assertStringContainsString( 'A draft', $preview['body'] );
		foreach ( array( 'edit.php?post_type=page', 'options-permalink.php', 'site-health.php' ) as $screen ) {
			self::assertSame( 200, $this->goes( '/staging/wp-admin/' . $screen )['status'], $screen );
		}
		self::only_the_copy();
	}

	/** An address with a name, as it stands in a text, a bookmark or a mail. */
	public function testAnAddressWithANameLeadsToThePageOfTheCopy(): void {
		$this->stands( 'nginx' );
		// The first one writes the rules anew.
		$this->goes( '/staging/?it_flush=1' );
		self::ran();
		foreach ( array(
			'/staging/contact/'                    => array( 200, '<title>Contact' ),
			'/staging/contact'                     => array( 200, '<title>Contact' ),
			'/staging/contact/?a=1&b[]=2'          => array( 200, '<title>Contact' ),
			'/staging/post-3/'                     => array( 200, '<title>Post-3' ),
			'/staging/category/news/page/2/'       => array( 200, 'Page 2' ),
			'/staging/category/news/feed/'         => array( 200, '<rss' ),
			'/staging/search/rote%20Sch%C3%BChe/'  => array( 200, 'rote Schühe' ),
			'/staging/nowhere/at/all/'             => array( 404, self::ITS ),
			'/staging/wp-content/uploads/gone.jpg' => array( 404, self::ITS ),
			'/staging/wp-json/wp/v2/pages/' . self::$ids['contact'] => array( 200, '"slug":"contact"' ),
		) as $path => list( $status, $says ) ) {
			$said = $this->goes( $path );
			$why  = $path . ': ' . implode( ' > ', $said['hops'] );
			self::assertSame( $status, $said['status'], $why );
			self::assertStringContainsString( $says, $said['body'], $why );
			self::assertStringStartsWith( self::address() . '/staging/?ab_mcp_at=', $said['url'], $why );
			self::assertCount( 1, $said['hops'], $why );
			$ran = self::ran();
			self::assertSame( array( 'live GET ' . rawurldecode( $path ) ), array_map( 'rawurldecode', array_values( preg_grep( '/^live/', $ran ) ) ), $why );
			self::assertCount( 2, $ran, $why );
			self::assertDoesNotMatchRegularExpression( '#href="' . preg_quote( self::address(), '#' ) . '/staging/(?:post-|contact|links|staging-tipps|author|feed)#', $said['body'], 'its links have no names' );
			if ( false !== strpos( $path, 'a=1' ) ) {
				parse_str( (string) wp_parse_url( $said['url'], PHP_URL_QUERY ), $query );
				self::assertSame( array( '1', array( '2' ) ), array( $query['a'], $query['b'] ) );
			}
		}
		// From the second part of a list back to the first.
		self::assertSame( 1, preg_match( '#<a [^>]*href="([^"]+)"[^>]*query-pagination-previous|<a href="([^"]+)"[^>]*>[^<]*(?:Previous|Newer)#i', $this->goes( '/staging/category/news/page/2/' )['body'], $back ) );
		$said = $this->goes( html_entity_decode( '' === $back[1] ? $back[2] : $back[1] ) );
		self::assertSame( 200, $said['status'] );
		self::assertStringContainsString( self::ITS . '</title>', $said['body'] );
		self::assertStringNotContainsString( 'Page 2', $said['body'] );
		$first = $this->goes_once( '/staging/contact/' );
		self::assertSame( array( 302, 'no-store', '' ), array( $first['status'], $first['headers']['cache-control'], $first['body'] ) );
		self::assertSame( 302, $this->goes_once( '/staging/contact/', array( 'method' => 'HEAD' ) )['status'] );
	}

	/** What a plugin puts behind a page, with a value and without one: /my-account/orders/ is not /my-account/. */
	public function testWhatAPluginPutsBehindAPageStaysInTheAddress(): void {
		$this->stands( 'nginx' );
		$this->goes( '/staging/?it_flush=1' );
		foreach ( array( '' => '[]', 'it-orders/' => '[]', 'it-orders/7/' => '[7]' ) as $value => $says ) {
			$said = $this->goes( '/staging/contact/' . $value );
			self::assertSame( array( 200, '' === $value ? null : $says ), array( $said['status'], $said['headers']['x-it-orders'] ?? null ), implode( ' > ', $said['hops'] ) );
			self::assertStringContainsString( '<title>Contact', $said['body'] );
		}
	}

	/** A plugin for languages puts one into the address of the site. */
	public function testAPluginThatChangesTheAddressOfTheSiteSendsNobodyRound(): void {
		$this->stands( 'nginx' );
		self::sql( "INSERT INTO abs1_options (option_name, option_value, autoload) VALUES ('it_language', 'de', 'on')" );
		$said = $this->goes( '/staging/contact/' );
		self::assertSame( array( 200, 1 ), array( $said['status'], count( $said['hops'] ) ), implode( ' > ', $said['hops'] ) );
		self::assertStringContainsString( '<title>Contact', $said['body'] );
		self::assertStringContainsString( self::address() . '/staging/de/', $said['body'], 'the plugin is at work' );
	}

	/** A form or a call for the copy that the web server hands to this site: nothing of this site takes it, and the copy takes it once. */
	#[TestWith( array( 'POST' ) )]
	#[TestWith( array( 'PUT' ) )]
	#[TestWith( array( 'DELETE' ) )]
	public function testThisSiteTakesNoFormThatIsForTheCopy( string $method ): void {
		$this->stands( 'nginx' );
		$body  = array( 'it_form' => 'mine' );
		$first = $this->goes_once( '/staging/contact/', array( 'method' => $method, 'body' => $body ) );
		self::assertSame( array( 307, 'no-store', '' ), array( $first['status'], $first['headers']['cache-control'], $first['body'] ) );
		$said = $this->goes( '/staging/contact/?it_add=1', array( 'method' => $method, 'body' => $body ) );
		self::assertSame( array( 200, 1 ), array( $said['status'], count( $said['hops'] ) ), implode( ' > ', $said['hops'] ) );
		self::assertStringContainsString( self::ITS, $said['body'] );
		self::assertSame( array( array(), array() ), array( self::took( self::live_prefix() ), self::took( self::live_prefix(), 'it_added_' ) ) );
		// PHP reads only the body of a POST as a form.
		$once = 'POST' === $method ? array( 'init POST mine', 'plugins_loaded POST mine' ) : array();
		self::assertSame( array( $once, array( 'init 1', 'plugins_loaded 1' ) ), array( self::took( 'abs1_' ), self::took( 'abs1_', 'it_added_' ) ) );
		if ( 'POST' === $method ) {
			$this->logs_in();
			$said = $this->calls( self::address() . '/staging/wp-json/', 'wp/v2/pages/' . self::$ids['contact'], array( 'title' => 'By its old address' ) );
			self::assertSame( array( 200, 'By its old address' ), array( $said['status'], $said['data']['title']['raw'] ?? null ), $said['body'] );
			self::assertSame( array( 'By its old address', 'Contact' ), self::titles() );
		}
		// The folder itself, should a server hand it to this site.
		rename( self::folder( '/index.php' ), self::folder( '/index-away.php' ) );
		$said = $this->goes( '/staging/', array( 'method' => $method, 'body' => $body ) );
		self::assertSame( array( 404, '', array() ), array( $said['status'], $said['body'], $said['hops'] ) );
		self::assertSame( array(), self::took( self::live_prefix() ) );
	}

	/** Whatever stands in the parameter, it leads to a page of the copy. */
	public function testNoAddressLeadsOutOfTheCopy(): void {
		$this->stands( 'nginx' );
		foreach ( array( '//foreign.example', '/\\foreign.example', '\\\\foreign.example', 'https://foreign.example/', 'javascript:alert(1)', 'a/../../contact/', '..', "a\r\nX-It: 1", "a\nb", "a\0b", '/contact/', '' ) as $rest ) {
			$said = $this->goes_once( '/staging/?ab_mcp_at=' . rawurlencode( $rest ) );
			self::assertSame( array( 302, self::address() . '/staging/' ), array( $said['status'], $said['headers']['location'] ?? '' ), rawurlencode( $rest ) );
			self::assertArrayNotHasKey( 'x-it', $said['headers'] );
		}
		self::assertSame( self::address() . '/staging/', $this->goes_once( '/staging/?ab_mcp_at[]=x' )['headers']['location'] ?? '' );
		// As PHP reads a name, this is the same parameter; it does not go round in circles.
		$said = $this->goes( '/staging/?ab.mcp.at=contact&a=1' );
		self::assertSame( array( 200, array() ), array( $said['status'], $said['hops'] ) );
		self::assertStringContainsString( '<title>Contact', $said['body'] );
		self::only_the_copy();
		foreach ( array( '/staging//foreign.example', '/staging/%5Cforeign.example', '/staging/%0d%0aX-It:1', '/staging/https://foreign.example/' ) as $path ) {
			$said = $this->goes( $path );
			self::assertStringStartsWith( self::address() . '/staging/', $said['url'], $path );
			self::assertNotSame( array(), $said['hops'], $path );
			foreach ( $said['hops'] as $hop ) {
				self::assertMatchesRegularExpression( '#^302 (?:' . preg_quote( self::address(), '#' ) . ')?/staging/(?:\?|\z)#', $hop, $path );
			}
		}
	}

	/** An AI whose servers follow no redirect signs in to the copy and calls a tool there, from nothing but the address of its endpoint. */
	public function testAnAiThatFollowsNoRedirectSignsInToTheCopyAndCallsATool(): void {
		self::assertSame( 'plain', $this->stands( 'nginx' ) );
		$tokens   = static fn(): ?string => self::one( "SELECT option_value FROM {$GLOBALS['wpdb']->options} WHERE option_name = 'ab_mcp_tokens'" );
		$before   = $tokens();
		$copy     = self::address() . '/staging';
		$endpoint = $copy . '/index.php?rest_route=/alphabridge/v1/mcp';
		$asks     = function ( string $url, array $args = array(), int $status = 200 ): array {
			self::assertStringStartsWith( self::address() . '/', $url );
			$said = $this->goes_once( substr( $url, strlen( self::address() ) ), $args );
			self::assertSame( $status, $said['status'], $url . ' ' . ( $said['headers']['location'] ?? '' ) . ' ' . substr( $said['body'], 0, 300 ) );
			return array( 'data' => json_decode( $said['body'], true ) ) + $said;
		};
		$json     = static fn( array $body, array $headers = array() ): array => array( 'method' => 'POST', 'headers' => $headers + array( 'Content-Type' => 'application/json', 'Accept' => 'application/json, text/event-stream' ), 'body' => (string) wp_json_encode( $body ) );
		$call     = array( 'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => array( 'name' => 'wp_site_info', 'arguments' => (object) array() ) );

		$first = $asks( $endpoint, $json( $call ), 401 );
		self::assertSame( 1, preg_match( '#resource_metadata="([^"]+)"#', $first['headers']['www-authenticate'] ?? '', $named ) );
		$resource = $asks( $named[1] )['data'];
		self::assertSame( array( $endpoint, array( $copy ) ), array( $resource['resource'], $resource['authorization_servers'] ) );
		// RFC 8414: the path of the issuer behind the name, at the root of the host, so this site answers.
		$server = $asks( self::address() . '/.well-known/oauth-authorization-server/staging' )['data'];
		self::assertSame( $copy, $server['issuer'] );
		$client = $asks( $server['registration_endpoint'], $json( array( 'client_name' => 'An AI', 'redirect_uris' => array( 'https://example.com/back' ), 'token_endpoint_auth_method' => 'none' ) ), 201 )['data'];

		// The person, in a browser where the copy knows them.
		$this->logs_in();
		$secret  = str_repeat( 'a-long-word-of-the-ai-', 3 );
		$asked   = array( 'response_type' => 'code', 'client_id' => $client['client_id'], 'redirect_uri' => 'https://example.com/back', 'state' => 'it', 'code_challenge' => rtrim( strtr( base64_encode( hash( 'sha256', $secret, true ) ), '+/', '-_' ), '=' ), 'code_challenge_method' => 'S256', 'resource' => $endpoint );
		$cookies = array( 'Cookie' => implode( '; ', $this->cookies ) );
		$page    = $asks( $server['authorization_endpoint'] . '&' . http_build_query( $asked ), array( 'headers' => $cookies ) )['body'];
		self::assertSame( 1, preg_match( '#name="_wpnonce" value="([^"]+)"#', $page, $nonce ) );
		self::assertSame( 1, preg_match( '#<form method="post" action="([^"]+)"#', $page, $form ) );
		$back = $asks( html_entity_decode( $form[1] ), array( 'method' => 'POST', 'headers' => $cookies, 'body' => $asked + array( '_wpnonce' => $nonce[1], 'ab_allow' => '1' ) ), 302 )['headers']['location'];
		self::assertStringStartsWith( 'https://example.com/back?', $back );
		parse_str( (string) wp_parse_url( $back, PHP_URL_QUERY ), $gives );
		self::assertSame( array( $copy, 'it' ), array( $gives['iss'], $gives['state'] ) );

		$token = $asks( $server['token_endpoint'], array( 'method' => 'POST', 'body' => array( 'grant_type' => 'authorization_code', 'code' => $gives['code'], 'redirect_uri' => 'https://example.com/back', 'client_id' => $client['client_id'], 'code_verifier' => $secret, 'resource' => $endpoint ) ) )['data'];
		$said  = $asks( $endpoint, $json( $call, array( 'Authorization' => 'Bearer ' . $token['access_token'] ) ) );
		self::assertSame( array( false, $copy ), array( $said['data']['result']['isError'] ?? null, json_decode( $said['data']['result']['content'][0]['text'] ?? '', true )['home_url'] ?? null ), $said['body'] );
		self::assertSame( $before, $tokens(), 'this site knows nothing of it' );
	}

	public function testOnlyWhatIsForTheCopyIsHandedOnAndOnlyWhileItStands(): void {
		$this->stands( 'nginx' );
		self::assertSame( '/staging', self::option_of_this_site() );
		$tips = $this->goes( '/staging-tipps/' );
		self::assertSame( array( 200, array() ), array( $tips['status'], $tips['hops'] ) );
		self::assertStringContainsString( 'Of this site.', $tips['body'] );
		self::assertStringNotContainsString( self::ITS, $tips['body'] );
		self::assertSame( 200, $this->goes( '/contact/' )['status'] );
		self::assertSame( 200, $this->goes( '/contact/', array( 'method' => 'POST', 'body' => array( 'it_form' => 'mine' ) ) )['status'] );
		self::assertSame( array( 'init POST mine', 'plugins_loaded POST mine' ), self::took( self::live_prefix() ), 'a form of this site is taken here' );

		// Its folder is gone, or is somebody else's: nothing is handed on, and the row does no harm.
		rename( self::folder( '/wp-config.php' ), self::folder( '/away.php' ) );
		$said = $this->goes_once( '/staging/nowhere/' );
		self::assertSame( 404, $said['status'] );
		self::assertStringNotContainsString( self::ITS, $said['body'] );
		rename( self::folder( '/away.php' ), self::folder( '/wp-config.php' ) );
		self::assertSame( 302, $this->goes_once( '/staging/nowhere/' )['status'] );
		Forward::off();
		self::assertNull( self::option_of_this_site() );
		self::assertSame( 404, $this->goes_once( '/staging/nowhere/' )['status'] );
	}

	/** Where WordPress lies in a folder of its own, its copy lies in that folder. */
	#[TestWith( array( 'blog', '/blog' ) )]
	#[TestWith( array( 'mein blög', '/mein%20bl%C3%B6g' ) )]
	public function testTheAddressOfTheCopyBeginsWithTheFolderOfWordPress( string $folder, string $path ): void {
		$this->web_server( 'nginx' );
		$file         = ABSPATH . 'wp-config.php';
		$text         = (string) file_get_contents( $file );
		$at           = (int) filemtime( $file );
		$this->undo[] = static function () use ( $file, $text, $at, $folder ): void {
			file_put_contents( $file, $text );
			touch( $file, $at );
			unlink( ABSPATH . $folder );
		};
		symlink( '.', ABSPATH . $folder );
		file_put_contents( $file, str_replace( "'" . self::address() . "'", "'" . self::address() . "$path'", $text ) );
		foreach ( array( 'home', 'siteurl' ) as $name ) {
			$this->filter( 'option_' . $name, static fn(): string => self::address() . $path );
			self::sql( "UPDATE {$GLOBALS['wpdb']->options} SET option_value = '" . self::address() . "$path' WHERE option_name = '$name'" );
			$this->undo[] = static fn() => self::sql( "UPDATE {$GLOBALS['wpdb']->options} SET option_value = '" . self::address() . "' WHERE option_name = '$name'" );
		}
		self::assertSame( 'plain', $this->stands( 'nginx' ) );
		self::assertSame( $path . '/staging', self::option_of_this_site() );
		$said = $this->goes( $path . '/staging/contact/', array( 'method' => 'POST', 'body' => array( 'it_form' => 'mine' ) ) );
		self::assertSame( array( 200, 1 ), array( $said['status'], count( $said['hops'] ) ), implode( ' > ', $said['hops'] ) );
		self::assertStringStartsWith( self::address() . $path . '/staging/?', $said['url'] );
		self::assertStringContainsString( '<title>Contact', $said['body'] );
		self::assertStringContainsString( self::ITS, $said['body'] );
		self::assertSame( array( 2, array() ), array( count( self::took( 'abs1_' ) ), self::took( self::live_prefix() ) ) );
	}

	/** With index.php before the names, which not every server hands to the folder either; and without any name there is nothing to ask, and the copy has none either, even where somebody gives it some. */
	#[TestWith( array( '/index.php/%postname%/', 'plain', '/staging' ) )]
	#[TestWith( array( '', 'same', '/staging' ) )]
	public function testWhatTheAddressesOfThisSiteLookLikeDecides( string $structure, string $has, string $row ): void {
		foreach ( array( 'permalink_structure' => $structure, 'rewrite_rules' => '' ) as $name => $value ) {
			$was          = (string) self::one( "SELECT option_value FROM {$GLOBALS['wpdb']->options} WHERE option_name = '$name'" );
			$this->undo[] = static function () use ( $name, $was ): void {
				$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->options, array( 'option_value' => $was ), array( 'option_name' => $name ) );
			};
			$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->options, array( 'option_value' => $value ), array( 'option_name' => $name ) );
		}
		wp_cache_flush();
		$this->goes( '/' );
		self::assertSame( $has, $this->stands( 'nginx' ) );
		self::assertSame( $row, self::option_of_this_site() );
		if ( '' === $structure ) {
			self::sql( "UPDATE abs1_options SET option_value = '/%postname%/' WHERE option_name = 'permalink_structure'" );
			self::assertStringNotContainsString( '/staging/contact/', $this->goes( '/staging/' )['body'] );
			self::only_the_copy();
			$this->goes( '/staging/contact/', array( 'method' => 'POST', 'body' => array( 'it_form' => 'mine' ) ) );
			self::assertSame( array( 2, array() ), array( count( self::took( 'abs1_' ) ), self::took( self::live_prefix() ) ) );
			return;
		}
		$said = $this->goes( '/staging/index.php/contact/', array( 'method' => 'POST', 'body' => array( 'it_form' => 'mine' ) ) );
		self::assertSame( array( 200, 1 ), array( $said['status'], count( $said['hops'] ) ), implode( ' > ', $said['hops'] ) );
		self::assertStringContainsString( '<title>Contact', $said['body'] );
		self::assertStringContainsString( self::ITS, $said['body'] );
		self::assertSame( array( 2, array() ), array( count( self::took( 'abs1_' ) ), self::took( self::live_prefix() ) ) );
	}

	/** Its rules are written anew while its addresses have no names: an address with one still leads to its page, and the takeover reads what it read before. */
	public function testTheTakeoverSeesNothingOfWhatItsAddressesNeed(): void {
		$lines = static function ( string $path ): array {
			$said = json_decode( (string) wp_remote_retrieve_body( wp_remote_get( self::address() . $path . '/?it_lines=1', array( 'timeout' => 120 ) ) ), true );
			self::assertIsArray( $said );
			self::assertArrayNotHasKey( 'error', $said );
			return $said;
		};
		$rows   = static fn(): array => array_column( $GLOBALS['wpdb']->get_results( "SELECT option_name, option_value FROM abs1_options WHERE option_name NOT LIKE '%transient%' AND option_name NOT LIKE 'it\\_%'", ARRAY_A ), 'option_value', 'option_name' );
		$this->stands( 'nginx' );
		$file  = self::folder( '/wp-config.php' );
		$plain = (string) file_get_contents( $file );
		file_put_contents( $file, str_replace( 'pre_option_permalink_structure', 'it_no_hook', $plain ) );
		$before = array( $lines( '/staging' ), $rows() );
		self::assertArrayHasKey( 'option||permalink_structure', $before[0] );
		self::assertArrayNotHasKey( 'option||rewrite_rules', $before[0] );
		file_put_contents( $file, $plain );

		$this->goes( '/staging/?it_flush=1' );
		self::assertSame( '', (string) self::one( "SELECT option_value FROM abs1_options WHERE option_name = 'rewrite_rules'" ), 'without names there are no rules' );
		self::assertSame( $before[0], $lines( '/staging' ) );
		$said = $this->goes( '/staging/contact/' );
		self::assertSame( 200, $said['status'] );
		self::assertStringContainsString( '<title>Contact', $said['body'] );
		self::assertNotSame( '', (string) self::one( "SELECT option_value FROM abs1_options WHERE option_name = 'rewrite_rules'" ), 'for that address WordPress wrote them' );
		self::assertSame( $before[0], $lines( '/staging' ) );
		self::assertSame( array(), array_diff( array_keys( array_diff_assoc( $rows(), $before[1] ) ), array( 'rewrite_rules' ) ) );
		self::assertSame( '/%postname%/', $rows()['permalink_structure'] );
		self::assertSame( $lines( '' )['option||permalink_structure'], $lines( '/staging' )['option||permalink_structure'] );
	}

	/* -------------------------------------------- a server with .htaccess */

	public function testWhereItsOwnRulesAreReadTheCopyKeepsItsNames(): void {
		self::assertSame( 'pretty', $this->stands( 'htaccess' ) );
		self::assertNull( self::option_of_this_site() );
		$said = $this->goes( '/staging/contact/' );
		self::assertSame( array( 200, array() ), array( $said['status'], $said['hops'] ) );
		self::assertStringContainsString( self::ITS, $said['body'] );
		self::assertStringContainsString( self::address() . '/staging/contact/', $said['body'] );
		self::assertSame( 404, $this->goes( '/staging/nowhere/at/all/' )['status'] );
		self::assertSame( array( 200, array() ), array_values( array_intersect_key( $this->goes( '/staging/wp-json/' ), array( 'status' => 0, 'hops' => 0 ) ) ) );
		self::only_the_copy();
		self::assertFalse( strpos( (string) file_get_contents( self::folder( '/wp-config.php' ) ), 'pre_option_permalink_structure' ) );
	}

	/** The piece broke off once the copy had its names, and now this site cannot ask it: what was found out holds. */
	public function testNamesTheCopyHasAlreadyStay(): void {
		$has = $this->stands( 'htaccess', function (): void {
			$file = self::folder( '/wp-config.php' );
			$text = (string) file_get_contents( $file );
			file_put_contents( $file, explode( Config::PLAIN, $text )[0] . explode( Config::NAMES, $text )[1] );
			$this->filter( 'pre_http_request', static fn() => new WP_Error( 'http_request_failed', 'closed' ) );
		} );
		array_pop( $this->undo )();
		self::assertSame( array( 'pretty', null ), array( $has, self::option_of_this_site() ) );
		self::assertSame( array( 200, array() ), array_values( array_intersect_key( $this->goes( '/staging/contact/' ), array( 'status' => 0, 'hops' => 0 ) ) ) );
	}

	/** Where this site cannot ask its copy, it takes the way that leads to the right page on every server. */
	public function testWhereThisSiteCannotAskTheCopyItsAddressesHaveNoNames(): void {
		$deaf = $this->stands( 'htaccess', function (): void {
			$this->filter( 'pre_http_request', static fn() => new WP_Error( 'http_request_failed', 'closed' ) );
		} );
		self::assertSame( 'plain', $deaf );
		array_pop( $this->undo )();
		self::assertSame( '/staging', self::option_of_this_site() );
		foreach ( array( 'with the rules of this site', 'after they were written anew' ) as $n => $why ) {
			$n && $this->goes( '/staging/?it_flush=1' );
			foreach ( array( '/staging/contact/' => '<title>Contact', '/staging/category/news/page/2/' => 'Page 2' ) as $path => $title ) {
				$said = $this->goes( $path );
				self::assertSame( array( 200, array() ), array( $said['status'], $said['hops'] ), "$path $why" );
				self::assertStringContainsString( $title, $said['body'], $why );
				self::assertStringContainsString( self::ITS, $said['body'], $why );
			}
		}
		$this->goes( '/staging/contact/', array( 'method' => 'POST', 'body' => array( 'it_form' => 'once' ) ) );
		self::assertSame( array( 'init POST once', 'plugins_loaded POST once' ), self::took( 'abs1_' ) );
		self::only_the_copy();
	}

	/* -------------------------------------- links that begin with a stroke */

	#[TestWith( array( 'nginx' ) )]
	#[TestWith( array( 'htaccess' ) )]
	public function testALinkThatNamesNoFolderStaysInTheCopy( string $server ): void {
		$this->stands( $server );
		wp_mkdir_p( WP_CONTENT_DIR . '/uploads' );
		file_put_contents( WP_CONTENT_DIR . '/uploads/it-only-live.txt', 'live' );
		$this->undo[] = static fn() => unlink( WP_CONTENT_DIR . '/uploads/it-only-live.txt' );
		$page         = $this->goes( '/staging/?page_id=' . self::$ids['links'] )['body'];
		$is           = array();
		foreach ( array( 'short', 'query', 'twice', 'file', 'other', 'front', 'near' ) as $id ) {
			$is[ $id ] = self::of( $page, $id, 'href' );
		}
		self::assertSame(
			array(
				'short' => '/staging/contact/',
				'query' => '/staging/?s=x&a=1#top',
				'twice' => '/staging/contact/',
				'file'  => '/wp-content/uploads/it-only-live.txt',
				'other' => '//example.org/x',
				'front' => '/staging/',
				'near'  => 'contact/',
			),
			$is
		);
		self::assertSame( array( '/contact/', 'say href="/contact/"' ), array( self::of( $page, 'near', 'data-href' ), self::of( $page, 'near', 'title' ) ) );
		self::assertSame( array( '/staging/search/', '' ), array( self::of( $page, 'form', 'action' ), self::of( $page, 'empty', 'action' ) ) );
		$said = $this->goes( $is['short'] );
		self::assertSame( 200, $said['status'] );
		self::assertStringContainsString( self::ITS, $said['body'] );
		// What is stored, what the REST API gives out, and this site stay as they are.
		$text = '<a id="short" href="/contact/">';
		self::assertStringContainsString( $text, (string) self::one( 'SELECT post_content FROM abs1_posts WHERE ID = ' . self::$ids['links'] ) );
		self::assertStringContainsString( $text, json_decode( $this->goes( '/staging/index.php?rest_route=/wp/v2/pages/' . self::$ids['links'] )['body'], true )['content']['rendered'] );
		self::assertStringContainsString( $text, $this->goes( '/links/' )['body'] );
	}

	/** A page that is none, or that does not read, goes out as it is. */
	public function testAPageItCannotReadGoesOutAsItIs(): void {
		$page = '<p><a href="/contact/">a</a></p>';
		$its  = static fn( string $html ): string => Inside::links( $html, '/staging', ABSPATH, self::folder( '/' ) );
		self::assertSame( '<p><a href="/staging/contact/">a</a></p>', $its( $page ) );
		self::assertSame( '<p><a href="/blog/staging/contact/">a</a> <a href="/contact/">b</a> <a href="/blog/staging">c</a></p>', Inside::links( '<p><a href="/blog/contact/">a</a> <a href="/contact/">b</a> <a href="/blog">c</a></p>', '/blog/staging', ABSPATH, self::folder( '/' ) ) );
		foreach ( array( '', "\x1f\x8b\x08" . $page . "\0", '<a href="/con', '<script>x = \'<a href="/contact/">\';</script>', '<!-- <a href="/contact/"> -->', '<a href="/{{ name }}/">a</a>', '<a href="/../x">a</a>', '<a href="/\\foreign.example">a</a>', str_repeat( 'x', Inside::LONGEST + 1 ) . $page ) as $html ) {
			self::assertTrue( $html === $its( $html ), substr( $html, 0, 60 ) );
		}
	}

	/** A theme sends its page in two parts, and the second begins within a script. */
	public function testAPageThatGoesOutInPartsStaysAsItIs(): void {
		$this->stands( 'nginx' );
		$said = $this->goes( '/staging/?page_id=' . self::$ids['links'] . '&it_parts=1' )['body'];
		self::assertSame( array( '/contact/', '/search/' ), array( self::of( $said, 'short', 'href' ), self::of( $said, 'form', 'action' ) ) );
		self::assertStringContainsString( "it = '<a href=\"/contact/\">a</a>';", $said );
	}

	/* -------------------------------------------------------------- a shop */

	/** With WooCommerce, where the environment names its folder (AB_IT_WOOCOMMERCE). */
	public function testACartAndACheckoutWorkInTheCopy(): void {
		$made = $this->shop( 'nginx' );
		$root = self::address() . '/staging/index.php?rest_route=/';
		self::assertSame( 200, $this->calls( $root, 'wc/v3/payment_gateways/cod', array( 'enabled' => true ) )['status'] );
		$this->cookies = array();
		self::ran();

		$product = $this->goes( $made['permalink'] );
		self::assertSame( 200, $product['status'] );
		self::assertSame( 1, preg_match( '#<form class="cart" action="([^"]+)"#', $product['body'], $form ) );
		$said = $this->goes( html_entity_decode( $form[1] ), array( 'method' => 'POST', 'body' => array( 'add-to-cart' => $made['id'], 'quantity' => 2 ) ) );
		self::assertSame( 200, $said['status'] );
		foreach ( array( 'cart', 'checkout' ) as $page ) {
			$at   = (int) self::one( "SELECT option_value FROM abs1_options WHERE option_name = 'woocommerce_{$page}_page_id'" );
			$said = $this->goes( "/staging/?page_id=$at" );
			self::assertSame( array( 200, array() ), array( $said['status'], $said['hops'] ), $page );
			self::assertStringContainsString( 'woocommerce-' . $page, $said['body'] );
		}
		$cart = $this->goes( $root . 'wc/store/v1/cart' );
		$item = json_decode( $cart['body'], true )['items'][0] ?? array();
		self::assertSame( array( 'A cup', 2 ), array( $item['name'] ?? null, $item['quantity'] ?? null ) );
		$who   = array( 'first_name' => 'Ada', 'last_name' => 'Example', 'address_1' => 'Street 1', 'city' => 'Bern', 'state' => 'BE', 'postcode' => '3000', 'country' => 'CH', 'email' => 'ada@example.com', 'phone' => '0310000000' );
		$order = $this->goes( $root . 'wc/store/v1/checkout', array( 'method' => 'POST', 'headers' => array( 'Content-Type' => 'application/json', 'Nonce' => (string) ( $cart['headers']['nonce'] ?? '' ) ), 'body' => (string) wp_json_encode( array( 'payment_method' => 'cod', 'billing_address' => $who ) ) ) );
		self::assertSame( 200, $order['status'], $order['body'] );
		$thanks = $this->goes( (string) json_decode( $order['body'], true )['payment_result']['redirect_url'] );
		self::assertSame( array( 200, array() ), array( $thanks['status'], $thanks['hops'] ) );
		self::assertStringContainsString( self::ITS, $thanks['body'] );
		self::only_the_copy();
	}
}
