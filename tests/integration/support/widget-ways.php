<?php
/**
 * The ways of WordPress that take a widget out of its area, for a case that
 * calls them in a process of a site (SyncStructureOutTest), and the next
 * visit of the widgets screen, in a process of its own.
 *
 * @package AlphaBridge_MCP
 */

/** The areas of this process, those of a classic theme. */
function ab_it_widget_areas(): void {
	foreach ( array( 'sidebar-1', 'sidebar-2' ) as $id ) {
		register_sidebar( array( 'id' => $id, 'name' => $id ) );
	}
}

/** The widgets screen visited (retrieve_widgets()): the areas with their widgets as stored, and the numbers of the text widgets with settings. */
function ab_it_widgets_visited(): array {
	ab_it_widget_areas();
	retrieve_widgets();
	return array( array_diff_key( (array) get_option( 'sidebars_widgets' ), array( 'array_version' => 1 ) ), array_values( array_filter( array_keys( (array) get_option( 'widget_text' ) ), 'is_int' ) ) );
}

/** A new text widget put into an area as the block editor for widgets does: its id, or what WordPress refused. */
function ab_it_widget_new( string $area, string $title, string $text ): string {
	require_once ABSPATH . 'wp-admin/includes/admin.php';
	ab_it_widget_areas();
	$request = new WP_REST_Request( 'POST', '/wp/v2/widgets' );
	$request->set_body_params( array( 'id_base' => 'text', 'sidebar' => $area, 'instance' => array( 'raw' => array( 'title' => $title, 'text' => $text ) ) ) );
	$answer = rest_do_request( $request );
	return $answer->is_error() ? (string) wp_json_encode( $answer->get_data() ) : (string) $answer->get_data()['id'];
}

/** A text widget taken out of its area by one of the ways; what WordPress refused, else nothing. */
function ab_it_widget_without( string $way, string $area, string $id ): array {
	require_once ABSPATH . 'wp-admin/includes/admin.php';
	ab_it_widget_areas();
	$number = (int) substr( $id, 5 );
	$lists  = (array) get_option( 'sidebars_widgets' );
	$left   = array_values( array_diff( $lists[ $area ], array( $id ) ) );
	if ( 'screen' === $way ) {
		// «Delete» of the classic widgets screen (admin-ajax.php, save-widget).
		require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';
		$die = static fn(): callable => static function (): void {
			throw new RuntimeException( 'wp_die' );
		};
		add_filter( 'wp_die_handler', $die );
		$_POST = array( 'savewidgets' => wp_create_nonce( 'save-sidebar-widgets' ), 'id_base' => 'text', 'widget-id' => $id, 'sidebar' => $area, 'multi_number' => '', 'widget_number' => (string) $number, 'delete_widget' => '1' );
		$_REQUEST = $_POST;
		ob_start();
		try {
			wp_ajax_save_widget();
		} catch ( RuntimeException $e ) {
			unset( $e );
		} finally {
			ob_end_clean();
			remove_filter( 'wp_die_handler', $die );
		}
	} elseif ( 'editor' === $way ) {
		// The block editor for widgets: the widget deleted, then the area saved.
		rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/sidebars' ) );
		foreach ( array( array( 'DELETE', "/wp/v2/widgets/$id", array( 'force' => true ) ), array( 'PUT', "/wp/v2/sidebars/$area", array( 'widgets' => $left ) ) ) as list( $method, $route, $body ) ) {
			$request = new WP_REST_Request( $method, $route );
			$request->set_body_params( $body );
			$answer = rest_do_request( $request );
			if ( $answer->is_error() ) {
				return array( $answer->get_status(), $answer->get_data() );
			}
		}
	} else {
		// The Customizer: with its widget forms the widget goes to the
		// inactive ones, with blocks it is in no list any more.
		require_once ABSPATH . WPINC . '/class-wp-customize-manager.php';
		require_once ABSPATH . WPINC . '/class-wp-customize-widgets.php';
		$manager = new WP_Customize_Manager();
		$widgets = new WP_Customize_Widgets( $manager );
		$values  = array( $area => $left ) + ( 'customizer' === $way ? array( 'wp_inactive_widgets' => array_merge( (array) ( $lists['wp_inactive_widgets'] ?? array() ), array( $id ) ) ) : array() );
		foreach ( $values as $of => $ids ) {
			$setting = "sidebars_widgets[$of]";
			$manager->add_setting( $setting, $widgets->get_setting_args( $setting ) );
			$manager->set_post_value( $setting, $ids );
			$manager->get_setting( $setting )->save();
		}
	}
	return array();
}
