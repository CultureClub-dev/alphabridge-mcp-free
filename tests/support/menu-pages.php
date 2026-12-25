<?php
/**
 * The functions AB_MCP_Admin::menu() registers its pages with, reduced to
 * the hook each page gets, for a test that opens a page through its load-
 * hook. The menu itself, with the functions of WordPress, is the matter of
 * AdminMenuTest (admin-menu-functions.php).
 *
 * @package AlphaBridge_MCP
 */

function add_menu_page( $page_title, $menu_title, $capability, $menu_slug ) {
	return 'toplevel_page_' . $menu_slug;
}

function add_submenu_page( $parent_slug, $page_title, $menu_title, $capability, $menu_slug ) {
	return $parent_slug . '_page_' . $menu_slug;
}

function add_options_page( $page_title, $menu_title, $capability, $menu_slug ) {
	return 'settings_page_' . $menu_slug;
}

function remove_submenu_page( $menu_slug, $submenu_slug ) {
	return false;
}
