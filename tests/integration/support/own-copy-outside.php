<?php
/**
 * A must-use plugin a case puts into this site and into its staging copy
 * (OwnCopyQuietTest). What would reach somebody is noted in the options of the
 * WordPress it comes from (it_sent_), at the moment it leaves: a mail where
 * PHPMailer gives it away, a request where cURL opens its connection. Every
 * connection is led to the server of these sites, whatever name it asks for,
 * so nothing of a case leaves this computer.
 *
 * A request can have a function called (it_call, it_args) and gets what it
 * gives. Where there is a shop it has two ways to pay of a plugin, one it
 * names and one it makes itself, and an express one in the checkout of blocks.
 *
 * @package AlphaBridge_MCP
 */

function ab_it_sent( $what, $name = 'it_sent_' ) {
	add_option( $name . bin2hex( random_bytes( 8 ) ), $what, '', false );
}

// WordPress would take another way to a server than cURL where PHP has none, and that one is led nowhere: it would reach whoever is asked.
if ( ! WpOrg\Requests\Transport\Curl::test( array( 'ssl' => true ) ) ) {
	http_response_code( 500 );
	exit( 'This case needs PHP with cURL and SSL: every request of it is led to this computer there.' );
}

// These sites send nothing by themselves (bin/install-site.php); here they do.
define( 'WP_ACCESSIBLE_HOSTS', '*' );
remove_all_filters( 'pre_wp_mail', 10 );

add_action(
	'http_api_curl',
	static function ( $handle, $args, $url ) {
		ab_it_sent( $args['method'] . ' ' . $url );
		curl_setopt( $handle, CURLOPT_CONNECT_TO, array( '::127.0.0.1:' . $_SERVER['SERVER_PORT'] ) );
	},
	10,
	3
);

add_filter(
	'wp_mail_from',
	static function () {
		return 'site@example.com';
	},
	PHP_INT_MAX
);

add_action(
	'plugins_loaded',
	static function () {
		require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
		require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
		$GLOBALS['phpmailer'] = new class( true ) extends PHPMailer\PHPMailer\PHPMailer {
			public function postSend() {
				ab_it_sent( 'mail ' . $this->getToAddresses()[0][0] );
				return true;
			}
		};
		if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
			return;
		}
		class AB_IT_Pay extends WC_Payment_Gateway {
			public function __construct( $id = 'it_named' ) {
				$this->id      = $id;
				$this->title   = $id;
				$this->enabled = 'yes';
			}
			public function process_payment( $order ) {
				ab_it_sent( 'paid by ' . $this->id );
				wc_get_order( $order )->payment_complete();
				return array(
					'result'   => 'success',
					'redirect' => wc_get_order( $order )->get_checkout_order_received_url(),
				);
			}
		}
		add_filter(
			'woocommerce_payment_gateways',
			static function ( $all ) {
				return array_merge( $all, array( 'AB_IT_Pay', new AB_IT_Pay( 'it_made' ) ) );
			}
		);
		add_action(
			'woocommerce_blocks_payment_method_type_registration',
			static function ( $all ) {
				$all->register(
					new class() extends Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType {
						protected $name = 'it_express';
						public function initialize() {}
					}
				);
			}
		);
	}
);

add_action(
	'it_due',
	static function ( $name ) {
		ab_it_sent( $name, 'it_ran_' );
	}
);
add_filter( 'action_scheduler_async_request_sleep_seconds', '__return_zero' );

/** The ways to pay the checkout of blocks knows. */
function ab_it_in_blocks() {
	return array_keys( Automattic\WooCommerce\Blocks\Package::container()->get( Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry::class )->get_all_registered() );
}

/** «Run» at one task of the list. */
function ab_it_run( $task ) {
	ActionScheduler::runner()->process_action( $task, 'Admin List Table' );
}

add_action(
	'wp_loaded',
	static function () {
		if ( ! isset( $_POST['it_call'] ) ) {
			return;
		}
		$said = call_user_func_array( $_POST['it_call'], json_decode( wp_unslash( $_POST['it_args'] ), true ) );
		header( 'Content-Type: application/json' );
		echo wp_json_encode( is_wp_error( $said ) ? array( $said->get_error_code(), $said->get_error_message() ) : ( $said['response']['code'] ?? $said ) );
		exit;
	}
);
