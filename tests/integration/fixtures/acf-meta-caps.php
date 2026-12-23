<?php
/**
 * What the takeover sees of Advanced Custom Fields 6.8.13.1, as a stand-in
 * (the plugin itself is never in this repository): the fields it knows, and
 * how it keeps every other tool from writing them (acf_map_post_meta_caps()
 * at map_meta_cap, includes/acf-meta-functions.php): the value of a field is
 * denied by the reference beside it at the post (_name: field_…), or by a
 * name ACF knows; the reference itself is only a protected key.
 *
 * The fields of a case stand in $GLOBALS['ab_it_acf'] by their key, each as
 * acf_get_field() gives it (type, name, parent, label), and none where the
 * case has none. A process that never loads this file has no ACF. The name
 * preis is one ACF knows in every case.
 *
 * @package AlphaBridge_MCP
 */

if ( ! defined( 'ACF_BASENAME' ) ) {
	define( 'ACF_BASENAME', 'advanced-custom-fields/acf.php' );
}

if ( ! function_exists( 'acf_get_field' ) ) {
	/** A field by its key; false for one ACF does not know (acf-field-functions.php). */
	function acf_get_field( $id = 0 ) {
		$field = $GLOBALS['ab_it_acf'][ $id ] ?? false;
		return is_array( $field ) ? $field + array( 'key' => $id, 'label' => '', 'name' => '', 'parent' => 'group_ab', 'type' => 'text' ) : false;
	}

	/** The right ACF lets a person manage field groups with (acf_get_setting( 'capability' )). */
	function acf_get_setting( $name, $value = null ) {
		return 'capability' === $name ? ( $GLOBALS['ab_it_acf_right'] ?? 'manage_options' ) : $value;
	}

	/** Whether this is the paid edition. */
	function acf_is_pro() {
		return ! empty( $GLOBALS['ab_it_acf_pro'] );
	}

	/** The names ACF loads a value from without a reference: of a field at the top, and of one in a group with the names of its groups before it. */
	function ab_it_acf_names() {
		$names = array( 'preis' => true );
		foreach ( (array) ( $GLOBALS['ab_it_acf'] ?? array() ) as $key => $field ) {
			$field = acf_get_field( $key );
			$name  = $field['name'];
			for ( $up = acf_get_field( $field['parent'] ); $up; $up = acf_get_field( $up['parent'] ) ) {
				$name = $up['name'] . '_' . $name;
			}
			$names[ $name ] = true;
		}
		return $names;
	}
}

if ( ! function_exists( 'acf_map_post_meta_caps' ) ) {
	function acf_map_post_meta_caps( $caps, $cap, ...$context ) {
		$args = (array) ( $context[1] ?? array() );
		if ( ! in_array( $cap, array( 'add_post_meta', 'edit_post_meta', 'delete_post_meta' ), true ) || ! isset( $args[0], $args[1] ) || ! is_string( $args[1] )
			|| registered_meta_key_exists( 'post', $args[1], (string) get_post_type( (int) $args[0] ) ) || registered_meta_key_exists( 'post', $args[1] ) || is_protected_meta( $args[1], 'post' ) ) {
			return $caps;
		}
		if ( isset( ab_it_acf_names()[ $args[1] ] ) || ( (int) $args[0] > 0 && 0 === strpos( (string) get_post_meta( (int) $args[0], '_' . $args[1], true ), 'field_' ) ) ) {
			$caps[] = 'do_not_allow';
		}
		return $caps;
	}
}
