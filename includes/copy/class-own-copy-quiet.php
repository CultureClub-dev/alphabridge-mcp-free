<?php
/**
 * What somebody does in a staging copy this site makes of itself reaches
 * nobody: a part of its wp-config.php (AB_MCP_Own_Copy_Config), as hooks that
 * stand before WordPress loads (WP_Hook::build_preinitialized_hooks()). So
 * they hold whatever runs in the copy, without AlphaBridge too, and no row of
 * its database says so: one could go live with the rest.
 *
 * THE WAY OUT. One rule for everything that sends, not one for each plugin. A
 * request to another server may read (GET, HEAD). One that says something goes
 * to the servers of the site and the copy, to wordpress.org, and to those that
 * check a captcha: without them no form that has one could be sent in the
 * copy, and nobody could log in. Every other one gets an error and never
 * leaves. Mails end in wp_mail(), which says that they are sent, so whoever
 * sends one goes on.
 *
 * PAST WORDPRESS two plugins are held by what they ask before they send. A
 * newsletter that waits here is not sent a second time (MailPoet), also where
 * somebody has allowed it in the copy. The pictures this site has in a store
 * outside the server (WP Offload Media) are shown from there; none of them is
 * deleted or written over. The copy comes without the access to such a store,
 * of this plugin and of three others, and where somebody fills one in, no
 * plugin there reads it (AB_MCP_Own_Copy_Left::STORES, STORE_ROWS). What is uploaded in the
 * copy stays in it.
 *
 * A SHOP goes on too. Both its checkouts offer the ways to pay by hand, and bank
 * transfer always, so an order can be tried; no webhook is called, so none is
 * switched off after too many failures; and its list of tasks waits, like the
 * one of WordPress. What a single task or a payment would still send, the way
 * out holds. Without WooCommerce nobody asks these hooks.
 *
 * NOT HELD: any other plugin that sends past WordPress, with a connection of
 * its own, a mail MailPoet sends at once to an address somebody types there,
 * and a service that acts on being read.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-own-copy-left.php';

/**
 * Class AB_MCP_Own_Copy_Quiet
 */
final class AB_MCP_Own_Copy_Quiet {

	/**
	 * Servers a request that says something may go to, beside the own ones,
	 * wordpress.org and the folder /recaptcha/ of www.google.com: this
	 * computer, and those that check a captcha, each as its maker names it.
	 */
	const ASKED = array( 'localhost', '127.0.0.1', '[::1]', 'www.recaptcha.net', 'recaptchaenterprise.googleapis.com', 'api.hcaptcha.com', 'hcaptcha.com', 'challenges.cloudflare.com' );

	/**
	 * The hooks.
	 *
	 * @param array $order Order.
	 * @return string PHP.
	 */
	public static function text( array $order ) {
		$hosts = self::ASKED;
		foreach ( array( $order['url'], get_option( 'home' ), get_option( 'siteurl' ) ) as $address ) {
			$hosts[] = strtolower( (string) wp_parse_url( (string) $address, PHP_URL_HOST ) );
		}
		$hosts = array_map(
			static function ( $host ) {
				return var_export( $host, true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- PHP is written here.
			},
			array_values( array_unique( array_filter( $hosts, 'strlen' ) ) )
		);
		$text  = <<<'PHP'

// Nothing leaves this copy. A request to another server may read; one that says something gets an error, but to this server, to wordpress.org and to those that check a captcha.
$GLOBALS['wp_filter']['pre_http_request'][ PHP_INT_MAX ][] = array(
	'function'      => static function ( $answer, $args, $url ) {
		$host = strtolower( (string) parse_url( $url, PHP_URL_HOST ) );
		if ( false !== $answer
			|| in_array( strtoupper( $args['method'] ?? 'GET' ), array( 'GET', 'HEAD' ), true )
			|| in_array( $host, array( %hosts% ), true )
			|| 1 === preg_match( '/(?:^|\.)wordpress\.org\z/', $host )
			|| ( 'www.google.com' === $host && 0 === strpos( (string) parse_url( $url, PHP_URL_PATH ), '/recaptcha/' ) )
		) {
			return $answer;
		}
		return new WP_Error( 'http_request_not_executed', %says% );
	},
	'accepted_args' => 3,
);

// No mail is sent, and who sends one goes on.
$GLOBALS['wp_filter']['pre_wp_mail'][ PHP_INT_MAX ][] = array(
	'function'      => '__return_true',
	'accepted_args' => 0,
);

// No newsletter that waits is sent, also where somebody has allowed it for this copy (MailPoet).
$GLOBALS['wp_filter']['mailpoet_allow_sending_in_non_production'][ PHP_INT_MAX ][] = array(
	'function'      => '__return_false',
	'accepted_args' => 0,
);

// The list of tasks of WooCommerce waits.
$GLOBALS['wp_filter']['action_scheduler_queue_runner_concurrent_batches'][ PHP_INT_MAX ][] = array(
	'function'      => '__return_zero',
	'accepted_args' => 0,
);

// No webhook of WooCommerce is called.
$GLOBALS['wp_filter']['woocommerce_webhook_should_deliver'][ PHP_INT_MAX ][] = array(
	'function'      => '__return_false',
	'accepted_args' => 0,
);

// The access to a store of pictures outside this server: this copy came without it, and one that is filled in here is not read.
foreach ( %access% as $ab_mcp_row => $ab_mcp_fields ) {
	$GLOBALS['wp_filter'][ 'option_' . $ab_mcp_row ][ PHP_INT_MAX ][] = array(
		'function'      => static function ( $stored ) use ( $ab_mcp_fields ) {
			if ( array() === $ab_mcp_fields || ! is_array( $stored ) ) {
				return '';
			}
			$fields = array_flip( $ab_mcp_fields );
			foreach ( $stored as $name => $value ) {
				$stored[ $name ] = is_array( $value ) ? array_diff_key( $value, $fields ) : $value;
			}
			return array_diff_key( $stored, $fields );
		},
		'accepted_args' => 1,
	);
}
unset( $ab_mcp_row, $ab_mcp_fields );

// Of the pictures in a store outside this server none is deleted and none is written over (WP Offload Media). What is uploaded here stays here.
$GLOBALS['wp_filter']['as3cf_pre_handle_item_remove-provider'][ PHP_INT_MAX ][] = array(
	'function'      => static function () {
		return true;
	},
	'accepted_args' => 0,
);
$GLOBALS['wp_filter']['as3cf_pre_handle_item_upload'][ PHP_INT_MAX ][] = array(
	'function'      => static function () {
		return new WP_Error( 'http_request_not_executed', %says% );
	},
	'accepted_args' => 0,
);

// The checkout offers what is paid by hand.
$GLOBALS['wp_filter']['woocommerce_payment_gateways'][ PHP_INT_MAX ][] = array(
	'function'      => static function () {
		return array( 'WC_Gateway_BACS', 'WC_Gateway_Cheque', 'WC_Gateway_COD' );
	},
	'accepted_args' => 0,
);

// The checkout of blocks has a list of its own, with the express buttons of PayPal and of plugins.
$GLOBALS['wp_filter']['woocommerce_blocks_payment_method_type_registration'][ PHP_INT_MAX ][] = array(
	'function'      => static function ( $all ) {
		foreach ( array_diff( array_keys( $all->get_all_registered() ), array( 'bacs', 'cheque', 'cod' ) ) as $way ) {
			$all->unregister( $way );
		}
	},
	'accepted_args' => 1,
);

// Bank transfer is always one of them, for every order. Only on a page for visitors and in the REST API of the checkout: elsewhere its settings are those that are stored.
$GLOBALS['wp_filter']['option_woocommerce_bacs_settings'][ PHP_INT_MAX ][] = array(
	'function'      => static function ( $stored ) {
		$rest  = '/' . rest_get_url_prefix() . '/';
		$asked = is_string( $_GET['rest_route'] ?? null ) ? $rest . ltrim( $_GET['rest_route'], '/' ) : rawurldecode( explode( '?', $_SERVER['REQUEST_URI'] ?? '', 2 )[0] );
		if ( ! wp_using_themes() || ( false !== strpos( $asked, $rest ) && false === strpos( $asked, $rest . 'wc/store/' ) ) ) {
			return $stored;
		}
		return array(
			'enabled'            => 'yes',
			'enable_for_methods' => array(),
			'enable_for_virtual' => 'yes',
		) + ( is_array( $stored ) ? $stored : array() );
	},
	'accepted_args' => 1,
);
$GLOBALS['wp_filter']['default_option_woocommerce_bacs_settings'] = $GLOBALS['wp_filter']['option_woocommerce_bacs_settings'];

PHP;
		return strtr(
			$text,
			array(
				'%hosts%' => implode( ', ', $hosts ),
				'%access%' => var_export( AB_MCP_Own_Copy_Left::STORES + array_fill_keys( AB_MCP_Own_Copy_Left::STORE_ROWS, array() ), true ), // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- PHP is written here.
				'%says%'  => var_export( self::says(), true ), // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- PHP is written here.
			)
		);
	}

	/**
	 * What a request gets that does not leave, in the language of the site:
	 * who makes the copy may read wp-admin in another one.
	 *
	 * @return string
	 */
	private static function says() {
		$switched = switch_to_locale( get_locale() );
		$says     = __( 'This is a staging copy. It sends nothing to other services; this works only on the live site.', 'alphabridge-mcp' );
		if ( $switched ) {
			restore_previous_locale();
		}
		return $says;
	}
}
