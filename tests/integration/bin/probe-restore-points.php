<?php
/**
 * The probe of S1, part 1a (D of the order «Speicherpunkte auf der Kopie»,
 * Fassung 4): whether the image before the first change after a point,
 * taken at the core's announcements, carries an Elementor page and a
 * WooCommerce product, changed by the assistant and by hand. Not a case of
 * the suite; run by hand on the integration sites, Elementor and
 * WooCommerce only in site A (F14 A: the free versions from wordpress.org,
 * copied into site A's plugins folder beforehand, never into the repo).
 *
 *   php probe-restore-points.php <state.json> setup             activate both on site A
 *   php probe-restore-points.php <state.json> prepare <dir> [hpos]   the page and the products
 *   php probe-restore-points.php <state.json> ways <dir> [n,n,…]     D 1 to 4, each way of writing
 *   php probe-restore-points.php <state.json> check <dir> <n>   D 4, a fresh request (by ways)
 *   php probe-restore-points.php <state.json> limit <dir> <pages> <runs> [kb]   D 5
 *
 * Each way of writing (D 1): a new point (number, highest id, auto-drafts),
 * a copy of posts, postmeta, term_relationships and of every other table of
 * site A, then that one way, then at once D 3 (every row of the three
 * tables that differs belongs to a post with a closed mark whose image is
 * the copy, byte for byte; every other table that changed, row by row) and
 * D 4 (written back in one transaction, the run after it, then from a new
 * process: the three tables as in the copy, the page without login shows
 * the old text, wc_get_product() the old price and stock, the row of
 * wc_product_meta_lookup as in the copy). Results as JSON in <dir>.
 *
 * After option O2 (19.12.2026) the plugin itself hooks WooCommerce's
 * announcements; ways 12 to 14 repeat 10, 11 and 8 with it, 15 to 17 take
 * a variable product (a variation's save, an order of a variation with
 * its own stock, an order of one whose stock the parent holds). With
 * «hpos» the shop keeps its orders in its own tables (no sync to posts).
 * Each way ends as its request would (the deferred sync of variable
 * products), then the shop is looked at (what a visitor sees, cached as
 * WooCommerce caches it); at the point and after writing back it must be
 * the same.
 *
 * @package AlphaBridge_MCP
 */

if ( 'cli' !== PHP_SAPI || $argc < 3 ) {
	fwrite( STDERR, "usage: php probe-restore-points.php <state.json> <setup|prepare|ways|check|limit> [dir] [...]\n" );
	exit( 2 );
}

require dirname( __DIR__ ) . '/support/class-it-sites.php';

putenv( 'AB_IT_STATE=' . $argv[1] );
$ab_probe_mode = (string) $argv[2];
$ab_probe_dir  = isset( $argv[3] ) ? rtrim( (string) $argv[3], '/' ) : '';
$_SERVER       = array_merge( $_SERVER, AB_MCP_IT_Sites::server_vars( 'a' ), array( 'DOCUMENT_ROOT' => AB_MCP_IT_Sites::docroot( 'a' ) ) );
define( 'WP_USE_THEMES', false );
require AB_MCP_IT_Sites::docroot( 'a' ) . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/post.php';
require_once AB_MCP_DIR . 'includes/class-restore-points.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-canon.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-exclusions.php';
require_once AB_MCP_DIR . 'includes/builders/write/class-builder-caches.php';
wp_set_current_user( (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'] );

/**
 * The probe.
 */
final class AB_MCP_Probe_Restore_Points {

	/** The plugins of the probe, site A only. */
	const PLUGINS = array( 'elementor/elementor.php', 'woocommerce/woocommerce.php' );

	/** The text of the heading at each point, and after a change. */
	const TEXT_AT_POINT = 'Heading at the point';

	/** @var string Folder of the results. */
	public static $dir = '';

	/* ------------------------------------------------------------ setup */

	/**
	 * Activate Elementor and WooCommerce on site A, and the tables of the
	 * restore points.
	 *
	 * @return array
	 */
	public static function setup() {
		// Site A as right after its setup, then the two plugins.
		AB_MCP_IT_Sites::reset( 'a' );
		$out = array();
		foreach ( self::PLUGINS as $plugin ) {
			$done           = activate_plugin( $plugin );
			$out[ $plugin ] = is_wp_error( $done ) ? $done->get_error_message() : 'active';
		}
		require_once AB_MCP_DIR . 'includes/class-restore-points.php';
		$out['tables'] = AB_MCP_Restore_Points::install();
		update_option( 'permalink_structure', '/%postname%/' );
		return $out;
	}

	/**
	 * The page built with Elementor and the product: made through their own
	 * ways, before any point.
	 *
	 * @return array
	 */
	public static function prepare( $hpos = false ) {
		global $wpdb;
		if ( class_exists( 'WC_Install' ) ) {
			WC_Install::install();
		}
		if ( $hpos ) {
			// Orders in the shop's own tables, without a copy in posts (the
			// default of a new shop since WooCommerce 8.2); before any order.
			wc_get_container()->get( \Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer::class )->create_database_tables();
			update_option( 'woocommerce_custom_orders_table_data_sync_enabled', 'no' );
			update_option( 'woocommerce_custom_orders_table_enabled', 'yes' );
		}
		$page = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Probe page',
				'post_name'   => 'probe-page',
				'meta_input'  => array(
					'probe_note' => 'note at the start',
				),
			),
			true
		);
		$document = \Elementor\Plugin::$instance->documents->get( $page );
		// What the editor sets when it opens a page (_elementor_edit_mode).
		$document->set_is_built_with_elementor( true );
		$saved = $document->save(
			array(
				'elements' => self::elements( self::TEXT_AT_POINT, 'Paragraph at the start.' ),
				'settings' => array( 'post_status' => 'publish' ),
			)
		);
		$product = new WC_Product_Simple();
		$product->set_name( 'Probe product' );
		$product->set_slug( 'probe-product' );
		$product->set_status( 'publish' );
		$product->set_regular_price( '19.50' );
		$product->set_manage_stock( true );
		$product->set_stock_quantity( 40 );
		$product->set_description( 'The product of the probe.' );
		$product_id = $product->save();
		// The variable product: the parent holds a stock of 30; size S
		// holds its own (10), size M takes the parent's.
		$attribute = new WC_Product_Attribute();
		$attribute->set_name( 'Size' );
		$attribute->set_options( array( 'S', 'M' ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );
		$variable = new WC_Product_Variable();
		$variable->set_name( 'Probe variable product' );
		$variable->set_slug( 'probe-variable' );
		$variable->set_status( 'publish' );
		$variable->set_attributes( array( $attribute ) );
		$variable->set_manage_stock( true );
		$variable->set_stock_quantity( 30 );
		$variable_id = $variable->save();
		$own         = new WC_Product_Variation();
		$own->set_parent_id( $variable_id );
		$own->set_attributes( array( 'size' => 'S' ) );
		$own->set_regular_price( '10.00' );
		$own->set_manage_stock( true );
		$own->set_stock_quantity( 10 );
		$own->set_status( 'publish' );
		$own_id = $own->save();
		$held   = new WC_Product_Variation();
		$held->set_parent_id( $variable_id );
		$held->set_attributes( array( 'size' => 'M' ) );
		$held->set_regular_price( '12.00' );
		$held->set_manage_stock( false );
		$held->set_status( 'publish' );
		$held_id = $held->save();
		WC_Product_Variable::sync( $variable_id );
		self::end_request();
		flush_rewrite_rules();
		$state = array(
			'page'          => (int) $page,
			'page_saved'    => (bool) $saved,
			'product'       => (int) $product_id,
			'variable'      => (int) $variable_id,
			'own'           => (int) $own_id,
			'held'          => (int) $held_id,
			'held_by'       => (int) wc_get_product( $held_id )->get_stock_managed_by_id(),
			'elementor'     => defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : null,
			'woocommerce'   => defined( 'WC_VERSION' ) ? WC_VERSION : null,
			'hpos'          => class_exists( 'Automattic\\WooCommerce\\Utilities\\OrderUtil' ) ? \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() : null,
			'database'      => $wpdb->get_var( 'SELECT VERSION()' ),
			'php'           => PHP_VERSION,
			'wordpress'     => get_bloginfo( 'version' ),
		);
		self::put( 'state.json', $state );
		return $state;
	}

	/**
	 * Elementor data of the probe page: a section with a heading and a text.
	 *
	 * @param string $heading Heading.
	 * @param string $text    Text.
	 * @return array
	 */
	public static function elements( $heading, $text ) {
		return array(
			array(
				'id'       => 'a1b2c3d',
				'elType'   => 'container',
				'settings' => array( 'content_width' => 'boxed' ),
				'elements' => array(
					array(
						'id'         => 'e4f5a6b',
						'elType'     => 'widget',
						'widgetType' => 'heading',
						'settings'   => array(
							'title'       => $heading,
							'header_size' => 'h2',
						),
						'elements'   => array(),
					),
					array(
						'id'         => 'c7d8e9f',
						'elType'     => 'widget',
						'widgetType' => 'text-editor',
						'settings'   => array( 'editor' => '<p>' . $text . '</p>' ),
						'elements'   => array(),
					),
				),
				'isInner'  => false,
			),
		);
	}

	/* ------------------------------------------------------------- ways */

	/**
	 * The ways of writing of D 2, each with what it writes and, for D 4,
	 * the texts the page shows at the point and after the way.
	 *
	 * @param array $state What prepare() made.
	 * @return array[]
	 */
	public static function ways( array $state ) {
		$page    = (int) $state['page'];
		$product = (int) $state['product'];
		$heading = static function ( $text ) use ( $page ) {
			$layout = self::tool( 'wp_get_builder_layout', array( 'id' => $page ) );
			foreach ( (array) ( $layout['elements'] ?? array() ) as $element ) {
				if ( 'heading' === ( $element['type'] ?? '' ) ) {
					return self::tool(
						'wp_update_builder_element',
						array(
							'id'          => $page,
							'element_id'  => $element['id'],
							'fields'      => array( 'title' => $text ),
							'layout_hash' => $layout['layout_hash'],
							'apply'       => true,
						)
					);
				}
			}
			return array( 'error' => 'no heading in the layout' );
		};
		$undo_token = null;
		$variable   = (int) $state['variable'];
		$own        = (int) $state['own'];
		$held       = (int) $state['held'];
		$order      = static function ( $id, $quantity ) {
			$order = wc_create_order();
			$order->add_product( wc_get_product( $id ), $quantity );
			$order->calculate_totals();
			$order->update_status( 'processing' );
			return $order->get_id();
		};
		return array(
			array(
				'name'  => 'page, assistant: wp_update_builder_element (heading)',
				'post'  => $page,
				'new'   => array( 'Heading by the assistant' ),
				'write' => static function () use ( $heading ) {
					return $heading( 'Heading by the assistant' );
				},
			),
			array(
				'name'  => 'page, assistant: wp_update_post (title)',
				'post'  => $page,
				'new'   => array( 'Title by the assistant' ),
				'write' => static function () use ( $page ) {
					return self::tool(
						'wp_update_post',
						array(
							'id'    => $page,
							'title' => 'Title by the assistant',
						)
					);
				},
			),
			array(
				'name'  => 'page, assistant: wp_update_post_meta (probe_note)',
				'post'  => $page,
				'new'   => array(),
				'write' => static function () use ( $page ) {
					return self::tool(
						'wp_update_post_meta',
						array(
							'id'    => $page,
							'key'   => 'probe_note',
							'value' => 'note by the assistant',
						)
					);
				},
			),
			array(
				'name'   => 'page, assistant: wp_undo of a change of the heading (made before the point)',
				'post'   => $page,
				'new'    => array( 'heading before' ),
				'before' => static function () use ( $heading, &$undo_token ) {
					$answer     = $heading( 'Heading before the undo' );
					$undo_token = self::find( $answer, 'undo_token' );
					return $answer;
				},
				'write'  => static function () use ( &$undo_token ) {
					return self::tool( 'wp_undo', array( 'token' => (string) $undo_token ) );
				},
			),
			array(
				'name'  => 'page, by hand: Elementor\'s own save (Document::save(), as its editor\'s save_builder calls it)',
				'post'  => $page,
				'new'   => array( 'Heading by hand in Elementor' ),
				'write' => static function () use ( $page ) {
					$document = \Elementor\Plugin::$instance->documents->get( $page, false );
					return array(
						'saved' => (bool) $document->save(
							array(
								'elements' => self::elements( 'Heading by hand in Elementor', 'Paragraph by hand in Elementor.' ),
								'settings' => array( 'post_status' => 'publish' ),
							)
						),
					);
				},
			),
			array(
				'name'  => 'page, by hand: REST API of the block editor (POST /wp/v2/pages/<id>, administrator)',
				'post'  => $page,
				'new'   => array( 'Title by hand over REST' ),
				'write' => static function () use ( $page ) {
					$answer = AB_MCP_IT_Sites::request( 'a', 'POST', '/wp/v2/pages/' . $page, array(), array( 'title' => 'Title by hand over REST' ) );
					return array( 'status' => $answer['status'] );
				},
			),
			array(
				'name'  => 'product, assistant: wp_wc_update_product (price)',
				'post'  => $product,
				'price' => true,
				'shop'  => array( $product ),
				'write' => static function () use ( $product ) {
					return self::tool(
						'wp_wc_update_product',
						array(
							'id'            => $product,
							'regular_price' => '24.00',
						)
					);
				},
			),
			array(
				'name'  => 'product, assistant: wp_wc_update_product (stock)',
				'post'  => $product,
				'price' => true,
				'shop'  => array( $product ),
				'write' => static function () use ( $product ) {
					return self::tool(
						'wp_wc_update_product',
						array(
							'id'    => $product,
							'stock' => 33,
						)
					);
				},
			),
			array(
				'name'  => 'product, by hand: WooCommerce\'s own save (WC_Product::save(), as its product screen calls it)',
				'post'  => $product,
				'price' => true,
				'shop'  => array( $product ),
				'write' => static function () use ( $product ) {
					$item = wc_get_product( $product );
					$item->set_regular_price( '21.00' );
					return array( 'saved' => $item->save() );
				},
			),
			array(
				'name'  => 'product, by hand: REST API of the shop (PUT /wc/v3/products/<id>, administrator)',
				'post'  => $product,
				'price' => true,
				'shop'  => array( $product ),
				'write' => static function () use ( $product ) {
					$answer = AB_MCP_IT_Sites::request( 'a', 'PUT', '/wc/v3/products/' . $product, array(), array( 'regular_price' => '22.00' ) );
					return array(
						'status' => $answer['status'],
						'price'  => is_array( $answer['body'] ) ? ( $answer['body']['regular_price'] ?? null ) : null,
					);
				},
			),
			array(
				'name'  => 'product, by hand: an order that books the stock (status processing)',
				'post'  => $product,
				'price' => true,
				'shop'  => array( $product ),
				'write' => static function () use ( $product, $order ) {
					return array(
						'order' => $order( $product, 2 ),
						'stock' => wc_get_product( $product )->get_stock_quantity(),
					);
				},
			),
			array(
				'name'  => 'product, by hand: WooCommerce\'s save without a change (WC_Product::save(), nothing set)',
				'post'  => $product,
				'price' => true,
				'shop'  => array( $product ),
				'write' => static function () use ( $product ) {
					return array( 'saved' => wc_get_product( $product )->save() );
				},
			),
			array(
				'name'  => 'product, by hand: the order that books the stock, again (O2 in the plugin)',
				'post'  => $product,
				'price' => true,
				'shop'  => array( $product ),
				'write' => static function () use ( $product, $order ) {
					return array(
						'order' => $order( $product, 2 ),
						'stock' => wc_get_product( $product )->get_stock_quantity(),
					);
				},
			),
			array(
				'name'  => 'product, by hand: WooCommerce\'s save without a change, again (O2 in the plugin)',
				'post'  => $product,
				'price' => true,
				'shop'  => array( $product ),
				'write' => static function () use ( $product ) {
					return array( 'saved' => wc_get_product( $product )->save() );
				},
			),
			array(
				'name'  => 'product, by hand: WooCommerce\'s own save of the price, again (O2 in the plugin)',
				'post'  => $product,
				'price' => true,
				'shop'  => array( $product ),
				'write' => static function () use ( $product ) {
					$item = wc_get_product( $product );
					$item->set_regular_price( '23.00' );
					return array( 'saved' => $item->save() );
				},
			),
			array(
				'name'  => 'variation, by hand: WooCommerce\'s own save of the price of size S (WC_Product_Variation::save(), as its product screen saves a variation)',
				'post'  => $own,
				'price' => true,
				'shop'  => array( $own, $variable ),
				'write' => static function () use ( $own ) {
					$item = wc_get_product( $own );
					$item->set_regular_price( '11.00' );
					return array( 'saved' => $item->save() );
				},
			),
			array(
				'name'  => 'variation, by hand: an order that books the stock of size S (its own stock; status processing)',
				'post'  => $own,
				'price' => true,
				'shop'  => array( $own, $variable ),
				'write' => static function () use ( $own, $order ) {
					return array(
						'order' => $order( $own, 2 ),
						'stock' => wc_get_product( $own )->get_stock_quantity(),
					);
				},
			),
			array(
				'name'  => 'variation, by hand: an order of size M, whose stock the parent holds (status processing)',
				'post'  => $held,
				'price' => true,
				'shop'  => array( $held, $variable ),
				'write' => static function () use ( $held, $variable, $order ) {
					return array(
						'order' => $order( $held, 3 ),
						'stock' => wc_get_product( $variable )->get_stock_quantity(),
					);
				},
			),
		);
	}

	/**
	 * D 1 to D 4 for every way of writing.
	 *
	 * @return array
	 */
	public static function run_ways( array $only = array() ) {
		$state   = self::get( 'state.json' );
		$results = array();
		// Write access on, as an administrator switches it on (the assistant's
		// ways run through run_tool() over MCP).
		AB_MCP_Settings::set( AB_MCP_Site_Mode::KEY, AB_MCP_Site_Mode::FULL );
		foreach ( self::ways( $state ) as $n => $way ) {
			if ( array() !== $only && ! in_array( $n, $only, true ) ) {
				continue;
			}
			wp_cache_flush();
			$earlier = self::page_texts( (int) $state['page'] );
			$before  = isset( $way['before'] ) ? call_user_func( $way['before'] ) : null;
			wp_cache_flush();
			$point = self::point();
			// The page shows at the point its title and heading as they stand
			// now; the way's own texts (for the undo: the heading before the
			// change it takes back) must not show after writing back.
			$old = 'page' === get_post_type( (int) $way['post'] ) ? array_values( self::page_texts( (int) $way['post'] ) ) : array();
			$new = array_map( static fn( $t ) => 'heading before' === $t ? $earlier['heading'] : $t, $way['new'] ?? array() );
			// The shop as a visitor sees it at the point (and as WooCommerce
			// caches it across requests).
			$shop  = self::shop_view( $way['shop'] ?? array() );
			$start = self::snap();
			self::put( "way-$n-start.json", $start );
			// A second later than the point: a time a way writes is never the
			// time it found (post_modified, PB9).
			sleep( 1 );
			$t0     = microtime( true );
			$answer = call_user_func( $way['write'] );
			// The end of the request that wrote (WooCommerce syncs a variable
			// product at shutdown), then a visitor looks at the shop.
			self::end_request();
			$took   = microtime( true ) - $t0;
			wp_cache_flush();
			if ( array() !== ( $way['shop'] ?? array() ) ) {
				$answer['shop_after_the_way'] = self::shop_view( $way['shop'] );
			}
			$after = self::snap();
			$d3    = self::check_marks( $point, $start, $after );
			$t1    = microtime( true );
			$back  = AB_MCP_Restore_Points::write_back( $point['number'] );
			$wrote = microtime( true ) - $t1;
			$run   = self::settle( $back['ids'] );
			self::put(
				"way-$n-expect.json",
				array(
					'way'     => $way['name'],
					'ids'     => $back['ids'],
					'post'    => $way['post'],
					'old'     => $old,
					'new'     => array_values( array_diff( $new, $old ) ),
					'product' => ! empty( $way['price'] ) ? $way['post'] : 0,
					'shop'    => $shop,
					'orders'  => isset( $answer['order'] ) ? array( (int) $answer['order'] ) : array(),
				)
			);
			$d4        = self::fresh_check( $n );
			$results[] = array(
				'n'          => $n,
				'way'        => $way['name'],
				'before'     => $before,
				'answer'     => $answer,
				'write_ms'   => (int) round( $took * 1000 ),
				'point'      => $point,
				'd3'         => $d3,
				'write_back' => $back + array( 'ms' => (int) round( $wrote * 1000 ) ),
				'after_run'  => $run,
				'd4'         => $d4,
			);
			self::put( 'ways.json', $results );
		}
		return array_map(
			static function ( $one ) {
				return array(
					'n'        => $one['n'],
					'way'      => $one['way'],
					'd3'       => $one['d3']['verdict'],
					'd4'       => $one['d4']['verdict'] ?? 'no answer',
					'written'  => $one['write_back']['written'],
					'why'      => $one['write_back']['why'],
				);
			},
			$results
		);
	}

	/**
	 * What the end of a request does that the probe's one process would
	 * only do at its own end: WooCommerce's deferred sync of variable
	 * products (WC_Post_Data at shutdown).
	 */
	public static function end_request() {
		if ( class_exists( 'WC_Post_Data' ) && is_callable( array( 'WC_Post_Data', 'do_deferred_product_sync' ) ) ) {
			WC_Post_Data::do_deferred_product_sync();
		}
	}

	/**
	 * Products as the shop shows them: price, stock and its status, and for
	 * a variable product the prices of its variations as WooCommerce caches
	 * them across requests (transient wc_var_prices_<id>).
	 *
	 * @param int[] $ids Products.
	 * @return array<int,array>
	 */
	public static function shop_view( array $ids ) {
		$out = array();
		foreach ( $ids as $id ) {
			$product = wc_get_product( (int) $id );
			if ( ! $product ) {
				$out[ (int) $id ] = null;
				continue;
			}
			$one = array(
				'regular_price' => (string) $product->get_regular_price(),
				'price'         => (string) $product->get_price(),
				'stock'         => $product->get_stock_quantity(),
				'stock_status'  => (string) $product->get_stock_status(),
			);
			if ( $product->is_type( 'variable' ) ) {
				$prices                   = $product->get_variation_prices( true );
				$one['variation_prices']  = array_map( 'strval', (array) ( $prices['price'] ?? array() ) );
				$one['variation_regular'] = array_map( 'strval', (array) ( $prices['regular_price'] ?? array() ) );
			}
			$out[ (int) $id ] = $one;
		}
		return $out;
	}

	/**
	 * The title of a page and the title of its first Elementor heading, as
	 * stored.
	 *
	 * @param int $id Page.
	 * @return array{title:string,heading:string}
	 */
	public static function page_texts( $id ) {
		global $wpdb;
		$title   = (string) $wpdb->get_var( $wpdb->prepare( "SELECT post_title FROM {$wpdb->posts} WHERE ID = %d", $id ) );
		$data    = json_decode( (string) $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_elementor_data'", $id ) ), true );
		$heading = '';
		$data    = is_array( $data ) ? $data : array();
		array_walk_recursive(
			$data,
			static function ( $value, $key ) use ( &$heading ) {
				if ( 'title' === $key && '' === $heading ) {
					$heading = (string) $value;
				}
			}
		);
		return array(
			'title'   => $title,
			'heading' => $heading,
		);
	}

	/**
	 * A new point, the only one that lives: its number, the highest post id,
	 * the auto-drafts (D 1; enough for the probe).
	 *
	 * @return array
	 */
	public static function point() {
		global $wpdb;
		$old    = get_option( AB_MCP_Restore_Points::OPTION, array() );
		$number = ( is_array( $old ) && isset( $old['next'] ) ? (int) $old['next'] : 1 );
		$point  = array(
			'number'      => $number,
			'time'        => time(),
			'expires'     => time() + 7 * DAY_IN_SECONDS,
			'max_id'      => (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts}" ),
			'auto_drafts' => array_map( 'intval', (array) $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'auto-draft'" ) ),
			'incomplete'  => 0,
		);
		update_option(
			AB_MCP_Restore_Points::OPTION,
			array(
				'next'   => $number + 1,
				'points' => array( $point ),
			),
			false
		);
		update_option( AB_MCP_Restore_Points::MARK, '1', true );
		AB_MCP_Restore_Points::forget();
		return $point;
	}

	/**
	 * Every row of every table of site A (but the two of the points), by
	 * the primary key of its table.
	 *
	 * @return array<string,array<string,array>>
	 */
	public static function snap() {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) ) as $table ) {
			if ( in_array( $table, array( AB_MCP_Restore_Points::table( 'marks' ), AB_MCP_Restore_Points::table( 'images' ) ), true ) ) {
				continue;
			}
			$keys = array();
			foreach ( (array) $wpdb->get_results( "SHOW KEYS FROM `$table` WHERE Key_name = 'PRIMARY'", ARRAY_A ) as $key ) {
				$keys[ (int) $key['Seq_in_index'] ] = (string) $key['Column_name'];
			}
			ksort( $keys );
			$rows = array();
			foreach ( (array) $wpdb->get_results( "SELECT * FROM `$table`", ARRAY_A ) as $row ) {
				$id = array() === $keys ? md5( serialize( $row ) ) : implode( '/', array_map( static fn( $k ) => (string) $row[ $k ], $keys ) );
				if ( array() === $keys && isset( $rows[ $id ] ) ) {
					$id .= '#' . count( $rows );
				}
				$rows[ $id ] = $row;
			}
			$out[ substr( $table, strlen( $wpdb->prefix ) ) ] = $rows;
		}
		return $out;
	}

	/**
	 * D 3: every row of posts, postmeta and term_relationships that differs
	 * (but list (a) and (b), and posts made after the point or of list (c))
	 * belongs to a post with a closed mark of the point whose image is the
	 * post as it stood, byte for byte; every other table that changed, row
	 * by row.
	 *
	 * @param array $point Point.
	 * @param array $start Rows at the point.
	 * @param array $now   Rows after the way.
	 * @return array
	 */
	public static function check_marks( array $point, array $start, array $now ) {
		global $wpdb;
		$posts = array();
		$why   = array();
		foreach ( self::differ( $start['posts'], $now['posts'] ) as $id => $columns ) {
			$columns = array_values( array_diff( $columns, AB_MCP_Restore_Points::KEEP_COLUMNS ) );
			if ( array() !== $columns ) {
				$posts[ (int) $id ] = true;
				$why[ (int) $id ][] = 'posts: ' . implode( ', ', $columns );
			}
		}
		foreach ( self::differ( $start['postmeta'], $now['postmeta'] ) as $mid => $columns ) {
			$row = $now['postmeta'][ $mid ] ?? $start['postmeta'][ $mid ];
			$old = $start['postmeta'][ $mid ]['meta_key'] ?? null;
			$key = (string) $row['meta_key'];
			if ( AB_MCP_Restore_Points::kept( $key ) || AB_MCP_Restore_Points::cache_key( $key ) || ( null !== $old && ( AB_MCP_Restore_Points::kept( $old ) || AB_MCP_Restore_Points::cache_key( $old ) ) ) ) {
				continue;
			}
			$posts[ (int) $row['post_id'] ] = true;
			$why[ (int) $row['post_id'] ][] = 'postmeta ' . $mid . ' (' . $key . '): ' . implode( ', ', $columns );
		}
		foreach ( self::differ( $start['term_relationships'], $now['term_relationships'] ) as $key => $columns ) {
			$object                    = (int) explode( '/', $key )[0];
			$posts[ $object ]          = true;
			$why[ $object ][]          = 'term_relationships ' . $key . ': ' . implode( ', ', $columns );
		}
		$marks = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT object_id, sha FROM `' . AB_MCP_Restore_Points::table( 'marks' ) . "` WHERE kind = 'post' AND point = %d", $point['number'] ), ARRAY_A ) as $mark ) {
			$marks[ (int) $mark['object_id'] ] = (string) $mark['sha'];
		}
		$objects = array();
		$bad     = 0;
		$pb9     = 0;
		foreach ( array_keys( $posts ) as $id ) {
			$row  = $start['posts'][ (string) $id ] ?? $now['posts'][ (string) $id ] ?? array();
			$one  = array(
				'post'    => $id,
				'type'    => $row['post_type'] ?? null,
				'changed' => $why[ $id ],
			);
			if ( $id > $point['max_id'] || in_array( $id, $point['auto_drafts'], true ) ) {
				$one['verdict'] = 'made after the point' . ( in_array( (string) ( $row['post_type'] ?? '' ), AB_MCP_Restore_Points::SKIP_TYPES, true ) ? ', list (c)' : '' );
			} elseif ( in_array( (string) ( $row['post_type'] ?? '' ), array_merge( AB_MCP_Sync_Exclusions::POST_TYPES, AB_MCP_Restore_Points::SKIP_TYPES ), true ) || 'auto-draft' === ( $row['post_status'] ?? '' ) ) {
				$one['verdict'] = 'list (c)';
			} elseif ( ! isset( $marks[ $id ] ) ) {
				$one['verdict'] = 'NO MARK';
				++$bad;
			} elseif ( '' === $marks[ $id ] ) {
				$one['verdict'] = 'OPEN MARK';
				++$bad;
			} else {
				$text  = AB_MCP_Restore_Points::image( $marks[ $id ] );
				$image = null === $text ? null : AB_MCP_Sync_Canon::decode( $text );
				$want  = AB_MCP_Restore_Points::form( $id, self::state_of( $id, $start ) );
				$off   = self::form_diff( $want, $image );
				$one['image_bytes'] = null === $text ? null : strlen( $text );
				if ( array() === $off ) {
					$one['verdict'] = 'image = the post at the point';
				} elseif ( array( 'row.post_modified', 'row.post_modified_gmt' ) === array_values( array_intersect( array( 'row.post_modified', 'row.post_modified_gmt' ), $off ) ) && array() === array_diff( $off, array( 'row.post_modified', 'row.post_modified_gmt' ) ) ) {
					$one['verdict'] = 'image = the post at the point but post_modified(_gmt) (PB9)';
					$one['off']     = $off;
					++$pb9;
				} else {
					$one['verdict'] = 'IMAGE DIFFERS';
					$one['off']     = $off;
					++$bad;
				}
			}
			$objects[] = $one;
		}
		$others = array();
		foreach ( $now as $table => $rows ) {
			if ( in_array( $table, array( 'posts', 'postmeta', 'term_relationships' ), true ) ) {
				continue;
			}
			$differ = self::differ( $start[ $table ] ?? array(), $rows );
			if ( array() === $differ ) {
				continue;
			}
			$sample = array();
			foreach ( array_slice( array_keys( $differ ), 0, 12 ) as $key ) {
				$row      = $rows[ $key ] ?? $start[ $table ][ $key ];
				$label    = isset( $row['option_name'] ) ? (string) $row['option_name'] : (string) $key;
				$state    = ! isset( $start[ $table ][ $key ] ) ? 'new' : ( ! isset( $rows[ $key ] ) ? 'gone' : 'changed' );
				$sample[] = $label . ' (' . $state . ')';
			}
			$others[ $table ] = array(
				'rows'    => count( $rows ),
				'differ'  => count( $differ ),
				'sample'  => $sample,
			);
		}
		return array(
			'verdict' => 0 === $bad ? ( 0 === $pb9 ? 'carries' : 'carries but post_modified (PB9)' ) : 'DOES NOT CARRY',
			'objects' => $objects,
			'others'  => $others,
		);
	}

	/**
	 * Keys of rows that differ between two copies of a table, with the
	 * columns that differ ('new' or 'gone' for a whole row).
	 *
	 * @param array $a Rows by key.
	 * @param array $b Rows by key.
	 * @return array<string,string[]>
	 */
	public static function differ( array $a, array $b ) {
		$out = array();
		foreach ( $a as $key => $row ) {
			if ( ! isset( $b[ $key ] ) ) {
				$out[ (string) $key ] = array( 'gone' );
				continue;
			}
			$columns = array();
			foreach ( $row as $column => $value ) {
				if ( ! array_key_exists( $column, $b[ $key ] ) || $b[ $key ][ $column ] !== $value ) {
					$columns[] = $column;
				}
			}
			if ( array() !== $columns ) {
				$out[ (string) $key ] = $columns;
			}
		}
		foreach ( $b as $key => $row ) {
			if ( ! isset( $a[ $key ] ) ) {
				$out[ (string) $key ] = array( 'new' );
			}
		}
		return $out;
	}

	/**
	 * A post as read_post() would have read it from a copy of the tables.
	 *
	 * @param int   $id   Post.
	 * @param array $copy Rows by table.
	 * @return array
	 */
	public static function state_of( $id, array $copy ) {
		$row = array();
		foreach ( AB_MCP_Sync_Rows::POST_COLUMNS as $column ) {
			$row[ $column ] = (string) ( $copy['posts'][ (string) $id ][ $column ] ?? '' );
		}
		$meta = array();
		foreach ( $copy['postmeta'] as $one ) {
			if ( (int) $one['post_id'] === (int) $id ) {
				$meta[ (int) $one['meta_id'] ] = $one;
			}
		}
		ksort( $meta );
		$terms = array();
		foreach ( $copy['term_relationships'] as $one ) {
			$taxonomy = $copy['term_taxonomy'][ (string) $one['term_taxonomy_id'] ]['taxonomy'] ?? null;
			if ( (int) $one['object_id'] === (int) $id && 'link_category' !== $taxonomy ) {
				$terms[ (int) $one['term_taxonomy_id'] ] = $one;
			}
		}
		ksort( $terms );
		return array(
			'row'   => $row,
			'meta'  => array_values( $meta ),
			'terms' => array_values( $terms ),
		);
	}

	/**
	 * Where two forms of a post differ.
	 *
	 * @param mixed $want Form from the copy.
	 * @param mixed $have Form from the image.
	 * @return string[] Paths, such as row.post_title or meta.123.
	 */
	public static function form_diff( $want, $have ) {
		if ( ! is_array( $want ) || ! is_array( $have ) ) {
			return array( 'no image' );
		}
		$off = array();
		foreach ( array_unique( array_merge( array_keys( $want['row'] ), array_keys( (array) ( $have['row'] ?? array() ) ) ) ) as $column ) {
			if ( ( $want['row'][ $column ] ?? null ) !== ( $have['row'][ $column ] ?? null ) ) {
				$off[] = 'row.' . $column;
			}
		}
		$by = static function ( $rows ) {
			$out = array();
			foreach ( (array) $rows as $one ) {
				$out[ $one[0] ] = $one;
			}
			return $out;
		};
		$wm = $by( $want['meta'] );
		$hm = $by( $have['meta'] ?? array() );
		foreach ( array_unique( array_merge( array_keys( $wm ), array_keys( $hm ) ) ) as $mid ) {
			if ( ( $wm[ $mid ] ?? null ) !== ( $hm[ $mid ] ?? null ) ) {
				$off[] = 'meta.' . $mid . '.' . ( $wm[ $mid ][1] ?? $hm[ $mid ][1] );
			}
		}
		if ( $want['terms'] !== ( $have['terms'] ?? null ) ) {
			$off[] = 'terms';
		}
		foreach ( array( 'v', 'kind', 'id' ) as $key ) {
			if ( ( $want[ $key ] ?? null ) !== ( $have[ $key ] ?? null ) ) {
				$off[] = $key;
			}
		}
		return $off;
	}

	/**
	 * G 5 as far as the probe needs it, after the commit: the caches of this
	 * process, the builder caches of the posts written back, the page
	 * cache, the shop's lookup row of a product written back (the call the
	 * shop itself makes after it writes the stock by SQL) and its product
	 * caches (a run without them left a variable product's prices stale).
	 *
	 * @param int[] $ids Posts written back.
	 * @return array
	 */
	public static function settle( array $ids ) {
		wp_cache_flush();
		$out = array();
		foreach ( $ids as $id ) {
			$out[ $id ] = AB_MCP_Builder_Caches::clear( (int) $id, '' );
			if ( in_array( get_post_type( $id ), array( 'product', 'product_variation' ), true ) && class_exists( 'WC_Data_Store' ) ) {
				wp_cache_flush();
				WC_Data_Store::load( 'product' )->refresh_product_lookup_table( (int) $id );
				$out[ $id ][] = 'wc_product_meta_lookup';
				// The shop's caches of the product across requests (the prices
				// of a variable product's variations, wc_var_prices_<id>, kept
				// up to 30 days), for a variation those of its parent too; the
				// call WooCommerce makes after it saves a product.
				wc_delete_product_transients( (int) $id );
				$out[ $id ][] = 'wc_delete_product_transients';
			}
		}
		AB_MCP_Page_Cache::purge_site();
		wp_cache_flush();
		return $out;
	}

	/**
	 * D 4 from a new PHP process (no cache of the writing request).
	 *
	 * @param int $n Way.
	 * @return array
	 */
	public static function fresh_check( $n ) {
		global $argv;
		$command = array( PHP_BINARY, __FILE__, $argv[1], 'check', self::$dir, (string) $n );
		$proc    = proc_open( $command, array( 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes );
		$out     = stream_get_contents( $pipes[1] );
		$err     = stream_get_contents( $pipes[2] );
		fclose( $pipes[1] );
		fclose( $pipes[2] );
		$exit   = proc_close( $proc );
		$answer = json_decode( (string) $out, true );
		return is_array( $answer ) ? $answer : array(
			'verdict' => 'NO ANSWER',
			'exit'    => $exit,
			'stderr'  => substr( (string) $err, -2000 ),
		);
	}

	/**
	 * D 4, in the new process: the three tables of every post written back
	 * as at the point (but list (a) and (b)), the page without login with
	 * the old text and without the new one, the product's price and stock
	 * and its row of wc_product_meta_lookup as at the point.
	 *
	 * @param int $n Way.
	 * @return array
	 */
	public static function check( $n ) {
		global $wpdb;
		$expect = self::get( "way-$n-expect.json" );
		$start  = self::get( "way-$n-start.json" );
		$now    = self::snap();
		$off    = array();
		foreach ( (array) $expect['ids'] as $id ) {
			$want = AB_MCP_Restore_Points::form( (int) $id, self::state_of( (int) $id, $start ) );
			$have = AB_MCP_Restore_Points::form( (int) $id, self::state_of( (int) $id, $now ) );
			$diff = self::form_diff( $want, $have );
			foreach ( AB_MCP_Restore_Points::KEEP_COLUMNS as $column ) {
				if ( ( $start['posts'][ (string) $id ][ $column ] ?? null ) !== ( $now['posts'][ (string) $id ][ $column ] ?? null ) ) {
					$diff[] = 'kept column changed: ' . $column;
				}
			}
			if ( array() !== $diff ) {
				$off[ $id ] = $diff;
			}
		}
		$out = array( 'tables' => array() === $off ? 'as at the point' : $off );
		if ( array() !== (array) $expect['old'] || array() !== (array) $expect['new'] ) {
			$page = wp_remote_get( get_permalink( (int) $expect['post'] ), array( 'timeout' => 30 ) );
			$body = (string) wp_remote_retrieve_body( $page );
			$out['page'] = array(
				'status'  => wp_remote_retrieve_response_code( $page ),
				'has_old' => array_map( static fn( $t ) => false !== strpos( $body, $t ), (array) $expect['old'] ),
				'has_new' => array_map( static fn( $t ) => false !== strpos( $body, $t ), (array) $expect['new'] ),
			);
		}
		$shop_ok = true;
		if ( array() !== (array) ( $expect['shop'] ?? array() ) ) {
			$view = self::shop_view( array_keys( (array) $expect['shop'] ) );
			$shop = array();
			foreach ( (array) $expect['shop'] as $id => $at_point ) {
				$shop[ $id ] = $at_point === $view[ (int) $id ] ? 'as at the point' : array(
					'at_point' => $at_point,
					'now'      => $view[ (int) $id ],
				);
				$shop_ok = $shop_ok && 'as at the point' === $shop[ $id ];
				// The row of wc_product_meta_lookup but total_sales (list a).
				$lookup_start = $start['wc_product_meta_lookup'][ (string) $id ] ?? null;
				$lookup_now   = $now['wc_product_meta_lookup'][ (string) $id ] ?? null;
				$sold         = array( $lookup_start['total_sales'] ?? null, $lookup_now['total_sales'] ?? null );
				unset( $lookup_start['total_sales'], $lookup_now['total_sales'] );
				$out['lookup'][ $id ] = array(
					'but_total_sales' => $lookup_start === $lookup_now ? 'as at the point' : array( $lookup_start, $lookup_now ),
					'total_sales'     => $sold,
				);
				$shop_ok = $shop_ok && $lookup_start === $lookup_now;
			}
			$out['shop'] = $shop;
		}
		foreach ( (array) ( $expect['orders'] ?? array() ) as $id ) {
			$order                = wc_get_order( (int) $id );
			$out['orders'][ $id ] = array(
				'status'   => $order ? $order->get_status() : 'gone',
				'hpos'     => \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled(),
				'in_posts' => (string) $wpdb->get_var( $wpdb->prepare( "SELECT post_type FROM {$wpdb->posts} WHERE ID = %d", (int) $id ) ),
			);
		}
		if ( ! empty( $expect['product'] ) && 'variable' !== wc_get_product( (int) $expect['product'] )->get_type() ) {
			$id      = (int) $expect['product'];
			$product = wc_get_product( $id );
			$meta    = array();
			foreach ( $start['postmeta'] as $one ) {
				if ( (int) $one['post_id'] === $id ) {
					$meta[ $one['meta_key'] ] = $one['meta_value'];
				}
			}
			$lookup_start = $start['wc_product_meta_lookup'][ (string) $id ] ?? null;
			$lookup_now   = $now['wc_product_meta_lookup'][ (string) $id ] ?? null;
			unset( $lookup_start['total_sales'], $lookup_now['total_sales'] );
			$out['product'] = array(
				'price'         => array( (string) $product->get_regular_price( 'edit' ), (string) ( $meta['_regular_price'] ?? '' ) ),
				'active_price'  => array( (string) $product->get_price( 'edit' ), (string) ( $meta['_price'] ?? '' ) ),
				'stock'         => array( (string) $product->get_stock_quantity( 'edit' ), (string) ( $meta['_stock'] ?? '' ) ),
				'lookup'        => $lookup_start === $lookup_now ? 'as at the point' : array( $lookup_start, $lookup_now ),
			);
		}
		$good = array() === $off
			&& $shop_ok
			&& ( ! isset( $out['page'] ) || ( 200 === $out['page']['status'] && ! in_array( false, $out['page']['has_old'], true ) && ! in_array( true, $out['page']['has_new'], true ) ) )
			&& ( ! isset( $out['product'] ) || ( (float) $out['product']['price'][0] === (float) $out['product']['price'][1] && (float) $out['product']['active_price'][0] === (float) $out['product']['active_price'][1] && (float) $out['product']['stock'][0] === (float) $out['product']['stock'][1] && 'as at the point' === $out['product']['lookup'] ) );
		$pb9 = array() !== $off && array() === array_filter(
			$off,
			static fn( $d ) => array() !== array_diff( $d, array( 'row.post_modified', 'row.post_modified_gmt' ) )
		);
		$out['verdict'] = $good ? 'as at the point' : ( $pb9 ? 'as at the point but post_modified(_gmt) (PB9)' : 'NOT AS AT THE POINT' );
		return $out;
	}

	/* ------------------------------------------------------------- limit */

	/**
	 * D 5: $pages Elementor pages, each changed as the probe page is, all
	 * written back in one transaction, $runs times; seconds and errors of
	 * the database. Also: bytes per image and milliseconds per first change
	 * (the recording before it).
	 *
	 * @param int $pages Pages.
	 * @param int $runs  Runs.
	 * @param int $kb    0: short pages that pack well; else pages of about
	 *                   this many KB of Elementor data in words drawn at
	 *                   random, which pack about as a real page does.
	 * @return array
	 */
	public static function limit( $pages, $runs, $kb = 0 ) {
		global $wpdb;
		$wpdb->suppress_errors( false );
		$name = 0 === $kb ? 'limit' : 'limit-' . $kb . 'kb';
		$ids  = file_exists( self::$dir . "/$name-ids.json" ) ? self::get( "$name-ids.json" ) : null;
		$made = 0;
		$t0   = microtime( true );
		if ( ! is_array( $ids ) || count( $ids ) < $pages ) {
			$ids  = array();
			$text = str_repeat( 'A paragraph of a page of the probe, as long as a usual one. ', 40 );
			for ( $i = 0; $i < $pages; $i++ ) {
				$id = wp_insert_post(
					array(
						'post_type'   => 'page',
						'post_status' => 'publish',
						'post_title'  => 'Limit page ' . $i,
						'meta_input'  => array(
							'_elementor_edit_mode'     => 'builder',
							'_elementor_template_type' => 'wp-page',
							'_elementor_version'       => defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '',
							'_wp_page_template'        => 'default',
							'_elementor_data'          => wp_slash( wp_json_encode( self::big_elements( 'Heading ' . $i, $text, $kb, $i ) ) ),
							'_elementor_page_settings' => array( 'hide_title' => '' ),
						),
					)
				);
				$ids[] = (int) $id;
				++$made;
			}
			self::put( "$name-ids.json", $ids );
		}
		$made_s = microtime( true ) - $t0;
		$out    = array(
			'pages'       => count( $ids ),
			'made'        => $made,
			'made_s'      => round( $made_s, 1 ),
			'runs'        => array(),
		);
		for ( $r = 1; $r <= $runs; $r++ ) {
			wp_cache_flush();
			$point = self::point();
			$first = 0.0;
			$t1    = microtime( true );
			foreach ( $ids as $i => $id ) {
				$t2 = microtime( true );
				AB_MCP_Restore_Points::before_change( 'post', $id );
				$first += microtime( true ) - $t2;
				update_post_meta( $id, '_elementor_data', wp_slash( wp_json_encode( self::big_elements( 'Heading ' . $i . ' changed in run ' . $r, 'Changed. ', $kb, $i + 7919 * $r ) ) ) );
				wp_update_post(
					array(
						'ID'         => $id,
						'post_title' => 'Limit page ' . $i . ' run ' . $r,
					)
				);
				if ( 0 === $i % 200 ) {
					wp_cache_flush();
				}
			}
			$changed_s = microtime( true ) - $t1;
			$table     = AB_MCP_Restore_Points::table( 'marks' );
			$marks     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `$table` WHERE point = %d AND sha <> ''", $point['number'] ) );
			$images    = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(DISTINCT i.sha) AS n, SUM(i.length) AS bytes FROM `' . AB_MCP_Restore_Points::table( 'images' ) . "` AS i JOIN `$table` AS m ON m.sha = i.sha WHERE m.point = %d", $point['number'] ), ARRAY_A );
			$errors    = 0;
			$t3        = microtime( true );
			$back      = AB_MCP_Restore_Points::write_back( $point['number'] );
			$back_s    = microtime( true ) - $t3;
			if ( ! $back['ok'] ) {
				++$errors;
			}
			$sample = array();
			foreach ( array( reset( $ids ), end( $ids ) ) as $id ) {
				$sample[ $id ] = $wpdb->get_var( $wpdb->prepare( "SELECT post_title FROM {$wpdb->posts} WHERE ID = %d", $id ) );
			}
			$out['runs'][] = array(
				'point'            => $point['number'],
				'changed_s'        => round( $changed_s, 1 ),
				'ms_first_change'  => round( $first * 1000 / count( $ids ), 2 ),
				'marks'            => $marks,
				'images'           => (int) $images['n'],
				'bytes_per_image'  => (int) round( (int) $images['bytes'] / max( 1, (int) $images['n'] ) ),
				'write_back_s'     => round( $back_s, 2 ),
				'ms_per_post'      => round( $back_s * 1000 / max( 1, $back['written'] ), 3 ),
				'written'          => $back['written'],
				'ok'               => $back['ok'],
				'why'              => $back['why'],
				'database_errors'  => $errors,
				'titles_after'     => $sample,
			);
			self::put( "$name.json", $out );
		}
		$slowest      = max( array_column( $out['runs'], 'write_back_s' ) );
		$out['limit'] = (int) floor( count( $ids ) * 25 / max( 0.001, $slowest ) );
		$out['kb']    = $kb;
		$out['bytes_elementor_data'] = strlen( (string) wp_json_encode( self::big_elements( 'Heading 0', 'x', $kb, 0 ) ) );
		self::put( "$name.json", $out );
		return $out;
	}

	/**
	 * Elementor data of a page of the limit: three containers, each with a
	 * heading, a text and a button.
	 *
	 * @param string $heading Heading.
	 * @param string $text    Text.
	 * @param int    $kb      0, or about this many KB of words drawn at random (then $text is not used).
	 * @param int    $seed    Seed of the words.
	 * @return array
	 */
	public static function big_elements( $heading, $text, $kb = 0, $seed = 0 ) {
		$out        = array();
		$containers = 0 === $kb ? 3 : max( 3, (int) ceil( $kb / 1.6 ) );
		if ( 0 !== $kb ) {
			mt_srand( $seed + 1 );
			$words = explode( ' ', 'garden house water light stone river morning table window coffee street music paper winter summer market friend family school travel number letter mountain forest island bridge village evening kitchen office station museum theatre picture history planet animal flower orange yellow silver golden quiet simple modern classic gentle bright strong little service product customer support contact booking price offer quality design project team about vision future method detail process result update' );
		}
		for ( $c = 0; $c < $containers; $c++ ) {
			if ( 0 !== $kb ) {
				$text = '';
				for ( $w = 0; $w < 160; $w++ ) {
					$text .= $words[ mt_rand( 0, count( $words ) - 1 ) ] . ( 0 === mt_rand( 0, 11 ) ? '. ' : ' ' );
				}
			}
			$out[] = array(
				'id'       => substr( md5( $heading . $c ), 0, 7 ),
				'elType'   => 'container',
				'settings' => array( 'content_width' => 'boxed', 'padding' => array( 'unit' => 'px', 'top' => '40', 'bottom' => '40' ) ),
				'elements' => array(
					array( 'id' => substr( md5( $heading . $c . 'h' ), 0, 7 ), 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => $heading . ' ' . $c, 'header_size' => 'h2' ), 'elements' => array() ),
					array( 'id' => substr( md5( $heading . $c . 't' ), 0, 7 ), 'elType' => 'widget', 'widgetType' => 'text-editor', 'settings' => array( 'editor' => '<p>' . $text . '</p>' ), 'elements' => array() ),
					array( 'id' => substr( md5( $heading . $c . 'b' ), 0, 7 ), 'elType' => 'widget', 'widgetType' => 'button', 'settings' => array( 'text' => 'Read more', 'link' => array( 'url' => '/contact/' ) ), 'elements' => array() ),
				),
				'isInner'  => false,
			);
		}
		return $out;
	}

	/* ------------------------------------------------------------- calls */

	/**
	 * A tool of AlphaBridge on site A over MCP with the connection token,
	 * as the assistant calls it: when «Staging first» holds the call, again
	 * with staging_acknowledged; when it asks for a confirmation, again with
	 * its token.
	 *
	 * @param string $name Tool.
	 * @param array  $args Arguments.
	 * @return array The answer of the tool.
	 */
	public static function tool( $name, array $args ) {
		for ( $i = 0; $i < 3; $i++ ) {
			$raw    = AB_MCP_IT_Sites::mcp( 'a', 'tools/call', array( 'name' => $name, 'arguments' => $args ) );
			$result = is_array( $raw['body'] ) ? ( $raw['body']['result'] ?? $raw['body'] ) : array( 'raw' => $raw['raw'] );
			$answer = $result['structuredContent'] ?? json_decode( (string) ( $result['content'][0]['text'] ?? '' ), true );
			if ( ! is_array( $answer ) ) {
				$answer = array( 'text' => $result['content'][0]['text'] ?? $raw['raw'] );
			}
			$answer['_is_error'] = ! empty( $result['isError'] );
			if ( isset( $answer['staging_hint'] ) && empty( $args['staging_acknowledged'] ) ) {
				$args['staging_acknowledged'] = true;
				continue;
			}
			$token = self::find( $answer, 'confirm_token' );
			if ( null !== $token && empty( $args['confirm_token'] ) ) {
				$args['confirm_token'] = $token;
				continue;
			}
			return $answer;
		}
		return $answer;
	}

	/**
	 * The first value under a key anywhere in an answer.
	 *
	 * @param mixed  $data Answer.
	 * @param string $key  Key.
	 * @return string|null
	 */
	public static function find( $data, $key ) {
		if ( ! is_array( $data ) ) {
			return null;
		}
		if ( isset( $data[ $key ] ) && is_string( $data[ $key ] ) ) {
			return $data[ $key ];
		}
		foreach ( $data as $value ) {
			$found = self::find( $value, $key );
			if ( null !== $found ) {
				return $found;
			}
		}
		return null;
	}

	/* ------------------------------------------------------------ results */

	/**
	 * Write a result file.
	 *
	 * @param string $name Name.
	 * @param mixed  $data Data.
	 */
	public static function put( $name, $data ) {
		file_put_contents( self::$dir . '/' . $name, (string) json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE ) . "\n" );
	}

	/**
	 * Read a result file.
	 *
	 * @param string $name Name.
	 * @return mixed
	 */
	public static function get( $name ) {
		return json_decode( (string) file_get_contents( self::$dir . '/' . $name ), true );
	}
}

AB_MCP_Probe_Restore_Points::$dir = $ab_probe_dir;
if ( '' !== $ab_probe_dir && ! is_dir( $ab_probe_dir ) ) {
	mkdir( $ab_probe_dir, 0700, true );
}
switch ( $ab_probe_mode ) {
	case 'setup':
		$ab_probe_out = AB_MCP_Probe_Restore_Points::setup();
		break;
	case 'prepare':
		$ab_probe_out = AB_MCP_Probe_Restore_Points::prepare( isset( $argv[4] ) && 'hpos' === $argv[4] );
		break;
	case 'ways':
		$ab_probe_out = AB_MCP_Probe_Restore_Points::run_ways( isset( $argv[4] ) ? array_map( 'intval', explode( ',', (string) $argv[4] ) ) : array() );
		break;
	case 'check':
		$ab_probe_out = AB_MCP_Probe_Restore_Points::check( (int) $argv[4] );
		break;
	case 'limit':
		$ab_probe_out = AB_MCP_Probe_Restore_Points::limit( (int) $argv[4], (int) $argv[5], isset( $argv[6] ) ? (int) $argv[6] : 0 );
		break;
	default:
		fwrite( STDERR, "probe: unknown mode $ab_probe_mode\n" );
		exit( 2 );
}
echo json_encode( $ab_probe_out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ), "\n";
