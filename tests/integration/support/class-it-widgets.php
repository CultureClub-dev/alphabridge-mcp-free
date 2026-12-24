<?php
/**
 * A widget saved as a person saves it, on a site in a process of its own
 * (AB_MCP_IT_Process::calls()): by the block screen, which asks the REST API,
 * and by the Customizer. Both end in update_option(), each on its own way.
 *
 * @package AlphaBridge_MCP
 */

/**
 * Class AB_MCP_IT_Widgets
 */
final class AB_MCP_IT_Widgets {

	/**
	 * The areas of the theme: WordPress puts the widgets of an area no theme
	 * registers among the inactive ones, and writes each it registers, also
	 * an empty one, as it stores a widget.
	 *
	 * @param int $n How many.
	 */
	private static function areas( $n = 2 ) {
		foreach ( array_slice( array( 'footer-1', 'footer-2', 'footer-3' ), 0, $n ) as $id ) {
			register_sidebar(
				array(
					'id'   => $id,
					'name' => $id,
				)
			);
		}
	}

	/**
	 * The content of a «Custom HTML» widget, by the REST API.
	 *
	 * @param int    $n       Its number.
	 * @param string $content The new content.
	 * @return int The status of the answer.
	 */
	public static function rest( $n, $content ) {
		self::areas();
		$request = new WP_REST_Request( 'PUT', '/wp/v2/widgets/custom_html-' . (int) $n );
		$request->set_param( 'instance', array( 'raw' => array( 'title' => '', 'content' => $content ) ) );
		return rest_do_request( $request )->get_status();
	}

	/**
	 * A new «Custom HTML» widget in the area footer-<n>, by the REST API.
	 *
	 * @param int    $n       The number of the area.
	 * @param string $content Its content.
	 * @return int The status of the answer.
	 */
	public static function added( $n, $content ) {
		self::areas( $n );
		$request = new WP_REST_Request( 'POST', '/wp/v2/widgets' );
		$request->set_param( 'id_base', 'custom_html' );
		$request->set_param( 'sidebar', 'footer-' . (int) $n );
		$request->set_param( 'instance', array( 'raw' => array( 'title' => '', 'content' => $content ) ) );
		return rest_do_request( $request )->get_status();
	}

	/**
	 * The same, by the setting of the Customizer that holds it.
	 *
	 * @param int    $n       Its number.
	 * @param string $content The new content.
	 * @return string The content as stored then.
	 */
	public static function customizer( $n, $content ) {
		self::areas();
		require_once ABSPATH . WPINC . '/class-wp-customize-manager.php';
		$manager = new WP_Customize_Manager();
		$setting = new WP_Customize_Setting( $manager, 'widget_custom_html[' . (int) $n . ']', array( 'type' => 'option', 'capability' => 'edit_theme_options' ) );
		$manager->set_post_value( $setting->id, array( 'title' => '', 'content' => $content ) );
		$setting->save();
		wp_cache_flush();
		return (string) ( get_option( 'widget_custom_html' )[ (int) $n ]['content'] ?? '' );
	}
}
