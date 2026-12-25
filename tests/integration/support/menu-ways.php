<?php
/**
 * The two ways of wp-admin that take a menu item out of its menu, for a case
 * that calls them in a process of a site (SyncStructureOutTest).
 *
 * @package AlphaBridge_MCP
 */

/** «Save Menu» of the menu screen with this item no longer in the list. */
function ab_it_menu_saved_without( int $menu, int $item ): void {
	require_once ABSPATH . 'wp-admin/includes/nav-menu.php';
	require_once ABSPATH . 'wp-admin/includes/misc.php';
	$_POST = array( 'menu-item-db-id' => array() );
	foreach ( wp_get_nav_menu_items( $menu, array( 'post_status' => 'any' ) ) as $one ) {
		if ( $item === (int) $one->ID ) {
			continue;
		}
		$of = array( 'db-id' => $one->ID, 'object-id' => $one->object_id, 'object' => $one->object, 'parent-id' => $one->menu_item_parent, 'position' => $one->menu_order, 'type' => $one->type, 'title' => $one->title, 'url' => $one->url );
		foreach ( $of as $field => $value ) {
			$_POST[ 'menu-item-' . $field ][ $one->ID ] = $value;
		}
	}
	wp_nav_menu_update_menu_items( $menu, wp_get_nav_menu_object( $menu )->name );
	$_POST = array();
}

/** The item removed in the Customizer, published. */
function ab_it_menu_customized_without( int $item ): void {
	require_once ABSPATH . WPINC . '/class-wp-customize-manager.php';
	$wp_customize = new WP_Customize_Manager();
	$setting      = new WP_Customize_Nav_Menu_Item_Setting( $wp_customize, 'nav_menu_item[' . $item . ']' );
	$wp_customize->add_setting( $setting );
	$wp_customize->set_post_value( $setting->id, false );
	$setting->save();
}
