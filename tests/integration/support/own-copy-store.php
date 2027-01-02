<?php
/**
 * A must-use plugin a case puts into this site and into its staging copy, after
 * support/own-copy-outside.php (OwnCopyPluginsTest): a store for pictures
 * outside the server. WP Offload Media asks it under the address of this site
 * instead of Amazon, and its visitors get a picture from media.example.org,
 * which is this computer too. What it is asked for is noted in this site
 * (it_sent_, "store PUT <key>"); each picture is a file in the folder run
 * beside the site, by its key.
 *
 * @package AlphaBridge_MCP
 */

function ab_it_stored( $key ) {
	return dirname( $_SERVER['DOCUMENT_ROOT'] ) . '/run/it-store-' . rawurlencode( $key );
}

add_filter(
	'as3cf_aws_s3_client_args',
	static function ( $args ) {
		return array(
			'endpoint'                => 'http://127.0.0.1:' . $_SERVER['SERVER_PORT'],
			'use_path_style_endpoint' => true,
		) + $args;
	}
);

/** A plugin that puts another picture in the place of one, under its name. */
function ab_it_replace( $id ) {
	$file = get_attached_file( $id, true );
	wp_mkdir_p( dirname( $file ) );
	imagepng( imagecreatetruecolor( 400, 300 ), $file );
	wp_update_attachment_metadata( $id, wp_get_attachment_metadata( $id, true ) );
	return file_exists( $file );
}

( static function () {
	$path = rawurldecode( explode( '?', $_SERVER['REQUEST_URI'], 2 )[0] );
	if ( 0 === strpos( "$path/", '/it-bucket/' ) ) {
		$key = (string) substr( $path, 11 );
	} elseif ( 0 === strpos( $_SERVER['HTTP_HOST'], 'media.example.org' ) ) {
		$key = substr( $path, 1 );
	} else {
		return;
	}
	$is = $_SERVER['REQUEST_METHOD'];
	if ( 'POST' === $is ) {
		header( 'Content-Type: application/xml' );
		foreach ( simplexml_load_string( (string) file_get_contents( 'php://input' ) )->Object as $one ) {
			ab_it_sent( 'store DELETE ' . $one->Key );
			is_file( ab_it_stored( $one->Key ) ) && unlink( ab_it_stored( $one->Key ) );
		}
		exit( '<?xml version="1.0" encoding="UTF-8"?><DeleteResult xmlns="http://s3.amazonaws.com/doc/2006-03-01/"></DeleteResult>' );
	}
	ab_it_sent( "store $is $key" );
	if ( 'PUT' === $is ) {
		file_put_contents( ab_it_stored( $key ), file_get_contents( 'php://input' ) );
		header( 'ETag: "' . md5_file( ab_it_stored( $key ) ) . '"' );
		exit;
	}
	if ( ! is_file( ab_it_stored( $key ) ) ) {
		http_response_code( 404 );
		exit;
	}
	header( 'Content-Type: image/png' );
	readfile( ab_it_stored( $key ) );
	exit;
} )();
