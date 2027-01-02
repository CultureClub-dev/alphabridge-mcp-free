<?php
/**
 * A must-use plugin a case puts into this site and into its staging copy, after
 * support/own-copy-outside.php (OwnCopyPluginsTest): a mail a plugin hands to
 * the server with a PHPMailer of its own, past wp_mail(), is noted too, where
 * PHPMailer calls mail(). None is sent. Every visit may start what MailPoet has
 * to do, not only one in ten seconds.
 *
 * @package AlphaBridge_MCP
 */

namespace PHPMailer\PHPMailer;

function mail( $to, $subject ) {
	\ab_it_sent( "mail $to: $subject" );
	return true;
}

\add_filter(
	'mailpoet_cron_trigger_wordpress_run_interval',
	static function () {
		return -1;
	}
);
