<?php
/**
 * A stand-in for WordPress' wpdb over the options of the bootstrap
 * ($ab_test_options), for CopyBoardTest: the statements of the rows and
 * locks of AB_MCP_Sync_Order, with what only a database shows: a row whose
 * value WordPress does not give out ($over; home under WP_HOME), one that
 * does not read ($unread), one that does not go ($stuck), one that is not
 * written ($refused). Any other SQL
 * throws, so a changed statement fails the test instead of passing unseen.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

if ( ! class_exists( 'wpdb', false ) ) {
	// phpcs:ignore Generic.Files.OneObjectStructurePerFile,PEAR.NamingConventions.ValidClassName
	class wpdb {
		/** @var string */
		public $options = 'wp_options';
		/** @var string */
		public $last_error = '';
		/** @var array<string,string> option_name => value of its row, over the option. */
		public $over = array();
		/** @var string[] Rows that do not read. */
		public $unread = array();
		/** @var string[] Rows no DELETE takes away. */
		public $stuck = array();
		/** @var string[] Rows put_row() cannot write. */
		public $refused = array();

		public function suppress_errors( $suppress = true ) {
			unset( $suppress );
			return false;
		}

		/** The values apart from the text, as JSON after it. */
		public function prepare( $query, ...$args ) {
			return $query . "\0" . json_encode( $args );
		}

		public function get_var( $sql ) {
			list( $query, $args ) = $this->read( $sql );
			$this->last_error     = '';
			if ( 'SELECT option_value FROM wp_options WHERE option_name = %s' !== $query ) {
				throw new RuntimeException( 'Unexpected SQL: ' . $query );
			}
			if ( in_array( $args[0], $this->unread, true ) ) {
				$this->last_error = 'The row does not read (test).';
				return null;
			}
			return $this->row( $args[0] );
		}

		/** The row of the retired keys, as ARRAY_A (AB_MCP_Sync_Anchor::retired_row()). */
		public function get_row( $sql ) {
			list( $query, $args ) = $this->read( $sql );
			$this->last_error     = '';
			if ( 'SELECT option_value FROM wp_options WHERE option_name = %s' !== $query ) {
				throw new RuntimeException( 'Unexpected SQL: ' . $query );
			}
			$value = $this->row( $args[0] );
			return null === $value ? null : array( 'option_value' => $value );
		}

		public function query( $sql ) {
			list( $query, $args ) = $this->read( $sql );
			$this->last_error     = '';
			switch ( $query ) {
				case "INSERT IGNORE INTO wp_options (option_name, option_value, autoload) VALUES (%s, %s, 'no')":
					if ( null !== $this->row( $args[0] ) ) {
						return 0;
					}
					$GLOBALS['ab_test_options'][ $args[0] ] = $args[1];
					return 1;
				case "INSERT INTO wp_options (option_name, option_value, autoload) VALUES (%s, %s, 'no') ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)":
					if ( in_array( $args[0], $this->refused, true ) ) {
						return false;
					}
					$GLOBALS['ab_test_options'][ $args[0] ] = $args[1];
					return 1;
				case 'UPDATE wp_options SET option_value = %s WHERE option_name = %s AND option_value = %s':
					if ( $this->row( $args[1] ) !== $args[2] ) {
						return 0;
					}
					$GLOBALS['ab_test_options'][ $args[1] ] = $args[0];
					return 1;
				case 'DELETE FROM wp_options WHERE option_name = %s AND option_value = %s':
					if ( in_array( $args[0], $this->stuck, true ) ) {
						return false;
					}
					if ( $this->row( $args[0] ) !== $args[1] ) {
						return 0;
					}
					unset( $GLOBALS['ab_test_options'][ $args[0] ] );
					return 1;
			}
			throw new RuntimeException( 'Unexpected SQL: ' . $query );
		}

		private function read( string $sql ): array {
			list( $query, $args ) = explode( "\0", $sql, 2 );
			return array( $query, json_decode( $args, true ) );
		}

		private function row( string $name ): ?string {
			if ( array_key_exists( $name, $this->over ) ) {
				return $this->over[ $name ];
			}
			return array_key_exists( $name, $GLOBALS['ab_test_options'] ) ? (string) maybe_serialize( $GLOBALS['ab_test_options'][ $name ] ) : null;
		}
	}
}
