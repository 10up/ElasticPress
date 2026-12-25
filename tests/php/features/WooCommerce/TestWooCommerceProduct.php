<?php
/**
 * Test woocommerce products class
 *
 * @since 4.7.0
 * @package elasticpress
 */

namespace ElasticPressTest;

use ElasticPress;

require_once __DIR__ . '/WooCommerceBaseTestCase.php';

/**
 * WC products test class
 */
class TestWooCommerceProduct extends WooCommerceBaseTestCase {
	/**
	 * Products instance
	 *
	 * @var Products
	 */
	protected $products;

	/**
	 * Setup each test.
	 *
	 * @group woocommerce
	 * @group woocommerce-orders
	 */
	public function set_up() {
		parent::set_up();
		$this->products = ElasticPress\Features::factory()->get_registered_feature( 'woocommerce' )->products;
	}

	/**
	 * Test products post type query does not get integrated when the feature is active
	 *
	 * @group woocommerce
	 * @group woocommerce-products
	 */
	public function test_products_post_type_query_on() {
		ElasticPress\Features::factory()->activate_feature( 'woocommerce' );
		ElasticPress\Features::factory()->setup_features();

		$this->ep_factory->post->create();
		$this->ep_factory->product->create(
			array(
				'description' => 'product 1',
			)
		);

		ElasticPress\Elasticsearch::factory()->refresh_indices();

		$args = array(
			'post_type' => 'product',
		);

		$query = new \WP_Query( $args );

		$this->assertNull( $query->elasticsearch_success );
		$this->assertEquals( 1, $query->post_count );
		$this->assertEquals( 1, $query->found_posts );
	}

	/**
	 * Test products post type query does not get automatically integrated when querying WC product_cat taxonomy
	 *
	 * @group woocommerce
	 * @group woocommerce-products
	 */
	public function test_products_post_type_query_product_cat_tax() {
		ElasticPress\Features::factory()->activate_feature( 'woocommerce' );
		ElasticPress\Features::factory()->setup_features();

		$args = array(
			'tax_query' => array(
				array(
					'taxonomy' => 'product_cat',
					'terms'    => array( 'cat' ),
					'field'    => 'slug',
				),
			),
		);

		$query = new \WP_Query( $args );

		$this->assertNull( $query->elasticsearch_success );

		$args = [ 'product_cat' => 'cat' ];

		$query = new \WP_Query( $args );

		$this->assertNull( $query->elasticsearch_success );
	}

	/**
	 * Test WC product_cat taxonomy queries do get automatically integrated when ep_integrate is set to true
	 *
	 * @since 4.7.0
	 * @group woocommerce
	 * @group woocommerce-products
	 */
	public function test_products_post_type_query_product_cat_tax_when_ep_integrate_set_true() {
		ElasticPress\Features::factory()->activate_feature( 'woocommerce' );
		ElasticPress\Features::factory()->setup_features();

		$args = [
			'product_cat'  => 'cat',
			'ep_integrate' => true,
		];

		$query = new \WP_Query( $args );

		$this->assertTrue( $query->elasticsearch_success );
	}

	/**
	 * Test WC product_cat taxonomy queries do get automatically integrated for the main query
	 *
	 * @since 4.7.0
	 * @group woocommerce
	 * @group woocommerce-products
	 */
	public function test_products_post_type_query_product_cat_tax_when_main_query() {
		global $wp_the_query;

		ElasticPress\Features::factory()->activate_feature( 'woocommerce' );
		ElasticPress\Features::factory()->setup_features();

		$args = [
			'product_cat' => 'cat',
		];

		$wp_the_query->query( $args );

		$this->assertTrue( $wp_the_query->elasticsearch_success );
	}

	/**
	 * Test products post type query does get automatically integrated for the main query
	 *
	 * @since 4.7.0
	 * @group woocommerce
	 * @group woocommerce-products
	 */
	public function test_products_post_type_query_product_when_main_query() {
		global $wp_the_query;

		ElasticPress\Features::factory()->activate_feature( 'woocommerce' );
		ElasticPress\Features::factory()->setup_features();

		$wp_the_query->query( [ 'post_type' => 'product' ] );

		$this->assertTrue( $wp_the_query->elasticsearch_success );
	}

	/**
	 * Test search integration is on in general for product searches
	 *
	 * @group woocommerce
	 * @group woocommerce-products
	 */
	public function test_search_on_all_front_end() {
		ElasticPress\Features::factory()->activate_feature( 'woocommerce' );
		ElasticPress\Features::factory()->setup_features();

		ElasticPress\Elasticsearch::factory()->refresh_indices();

		$args = array(
			's'         => 'findme',
			'post_type' => 'product',
		);

		$query = new \WP_Query( $args );

		$this->assertTrue( $query->elasticsearch_success );
	}

	/**
	 * A plain site search whose only product signal is a `product_visibility`
	 * tax query must NOT be treated as a product query.
	 *
	 * As of WooCommerce 10.8.0, `WC_Query::pre_get_posts()` injects a
	 * `product_visibility` "exclude-from-search" tax query into the main search
	 * query (to hide products flagged as hidden). If EP treated that as a product
	 * query it would force `post_type=product` and drop posts/pages from the site
	 * search results. Genuine product taxonomy queries must still integrate.
	 *
	 * @group woocommerce
	 * @group woocommerce-products
	 */
	public function test_product_visibility_tax_does_not_force_product_integration_on_search() {
		ElasticPress\Features::factory()->activate_feature( 'woocommerce' );
		ElasticPress\Features::factory()->setup_features();

		$search_with_visibility             = new \WP_Query();
		$search_with_visibility->query_vars = [
			's'         => 'findme',
			'tax_query' => [
				[
					'taxonomy' => 'product_visibility',
					'field'    => 'term_taxonomy_id',
					'terms'    => [ 6 ],
					'operator' => 'NOT IN',
				],
			],
		];

		$this->assertFalse(
			$this->products->should_integrate_with_query( $search_with_visibility ),
			'`product_visibility` alone must not trigger product integration on a site search.'
		);

		$search_with_product_cat             = new \WP_Query();
		$search_with_product_cat->query_vars = [
			's'         => 'findme',
			'tax_query' => [
				[
					'taxonomy' => 'product_cat',
					'field'    => 'slug',
					'terms'    => [ 'cat' ],
				],
			],
		];

		$this->assertTrue(
			$this->products->should_integrate_with_query( $search_with_product_cat ),
			'A product taxonomy (product_cat) query must still integrate.'
		);
	}

	/**
	 * Test all the product attributes are synced.
	 *
	 * @group woocommerce
	 * @group woocommerce-products
	 */
	public function test_woocommerce_attribute_taxonomies_are_sync() {
		ElasticPress\Features::factory()->activate_feature( 'woocommerce' );
		ElasticPress\Features::factory()->setup_features();

		$product_id = $this->ep_factory->product->create_variation_product();

		$post     = new \ElasticPress\Indexable\Post\Post();
		$document = $post->prepare_document( $product_id );

		$this->assertArrayHasKey( 'pa_size', $document['terms'] );
		$this->assertArrayHasKey( 'pa_colour', $document['terms'] );
		$this->assertArrayHasKey( 'pa_number', $document['terms'] );
	}

	/**
	 * Data provider for the test_product_query_order method.
	 *
	 * @return array
	 */
	public function product_query_order_data_provider(): array {
		return [
			[
				'total_sales',
				[
					'orderby' => 'popularity',
				],
				false,
				[
					0 => [ 'meta.total_sales.double' => [ 'order' => 'desc' ] ],
					1 => [ 'post_date' => [ 'order' => 'desc' ] ],
				],
				'',
				true,
			],
			[
				'total_sales',
				[ 'meta_key' => 'total_sales' ],
				false,
				[
					0 => [ 'meta.total_sales.double' => [ 'order' => 'desc' ] ],
					1 => [ 'post_date' => [ 'order' => 'desc' ] ],
				],
			],
			[
				'average_rating',
				[ 'meta_key' => '_wc_average_rating' ],
				false,
				[
					0 => [ 'meta._wc_average_rating.double' => [ 'order' => 'desc' ] ],
					1 => [ 'post_date' => [ 'order' => 'desc' ] ],
				],
			],
			[
				'regular_price',
				[
					'orderby' => 'price',
					'order'   => 'DESC',
				],
				false,
				[
					0 => [ 'meta._price.double' => [ 'order' => 'desc' ] ],
					1 => [ 'post_date' => [ 'order' => 'desc' ] ],
				],
			],
			[
				'total_sales',
				[],
				'popularity',
				[
					0 => [ 'meta.total_sales.double' => [ 'order' => 'desc' ] ],
					1 => [ 'post_date' => [ 'order' => 'desc' ] ],
				],
			],
			[
				'regular_price',
				[],
				'price-desc',
				[
					0 => [ 'meta._price.double' => [ 'order' => 'desc' ] ],
					1 => [ 'post_date' => [ 'order' => 'desc' ] ],
				],
			],
			[
				'average_rating',
				[],
				'rating',
				[
					0 => [ 'meta._wc_average_rating.double' => [ 'order' => 'desc' ] ],
					1 => [ 'post_date' => [ 'order' => 'desc' ] ],
				],
			],
			[
				'regular_price',
				[],
				'price',
				[
					0 => [ 'meta._price.double' => [ 'order' => 'asc' ] ],
					1 => [ 'post_date' => [ 'order' => 'asc' ] ],
				],
				'asc',
			],
			[
				'sku',
				[],
				'sku',
				[
					0 => [ 'meta._sku.value.sortable' => [ 'order' => 'asc' ] ],
					1 => [ 'post_date' => [ 'order' => 'asc' ] ],
				],
				'asc',
			],
			[
				'name',
				[],
				'title',
				[
					0 => [ 'post_title.sortable' => [ 'order' => 'asc' ] ],
					1 => [ 'post_date' => [ 'order' => 'asc' ] ],
				],
				'asc',
			],
			[
				'',
				[],
				'default',
				[
					0 => [ 'menu_order' => [ 'order' => 'asc' ] ],
					1 => [ 'post_title.sortable' => [ 'order' => 'asc' ] ],
					2 => [ 'post_date' => [ 'order' => 'asc' ] ],
				],
			],
			[ '', [], '', [ 0 => [ 'post_date' => [ 'order' => 'desc' ] ] ] ],
		];
	}

	/**
	 * Test the product query order.
	 *
	 * @param string $product_arg_key    Field slug
	 * @param array  $query_args         Query array
	 * @param bool   $query_string       Query string
	 * @param array  $expected           Value expected
	 * @param string $order              Order
	 * @param bool   $force_type_archive Whether this should or should not be considered an archive
	 * @dataProvider product_query_order_data_provider
	 * @group woocommerce
	 * @group woocommerce-products
	 */
	public function test_product_query_order( $product_arg_key, $query_args, $query_string, $expected, $order = '', $force_type_archive = false ) {
		global $wp_the_query;

		ElasticPress\Features::factory()->activate_feature( 'woocommerce' );
		ElasticPress\Features::factory()->setup_features();

		$product_1 = $this->ep_factory->product->create(
			array(
				$product_arg_key => 200,
			)
		);

		$product_2 = $this->ep_factory->product->create(
			array(
				$product_arg_key => 100,
			)
		);

		ElasticPress\Elasticsearch::factory()->refresh_indices();

		if ( $query_string ) {
			parse_str( 'orderby=' . $query_string, $_GET );
		}

		if ( $query_string || $force_type_archive ) {
			// mock the query as post type archive
			add_action(
				'parse_query',
				function ( \WP_Query $query ) {
					$query->is_post_type_archive = true;
				}
			);
		}

		$args = array_merge( [ 'post_type' => 'product' ], $query_args );

		add_filter(
			'ep_post_formatted_args',
			function ( $formatted_args ) use ( $expected ) {
				$this->assertEquals( $expected, $formatted_args['sort'] );
				return $formatted_args;
			}
		);

		$wp_the_query->query( $args );

		$this->assertTrue( $wp_the_query->elasticsearch_success, 'Elasticsearch query failed' );
		$this->assertEquals( 2, count( $wp_the_query->posts ) );

		if ( 'asc' === $order ) {
			$this->assertEquals( $product_2, $wp_the_query->posts[0]->ID );
			$this->assertEquals( $product_1, $wp_the_query->posts[1]->ID );
		} elseif ( 'desc' === $order ) {
			$this->assertEquals( $product_1, $wp_the_query->posts[0]->ID );
			$this->assertEquals( $product_2, $wp_the_query->posts[1]->ID );
		}

		\WC_Query::reset_chosen_attributes();
	}

	/**
	 * Test the product query not use Elasticsearch if preview.
	 *
	 * @group woocommerce
	 * @group woocommerce-products
	 */
	public function test_query_should_not_use_elasticsearch_if_preview() {
		ElasticPress\Features::factory()->activate_feature( 'woocommerce' );
		ElasticPress\Features::factory()->setup_features();

		$args = array(
			'post_type' => 'product',
			'preview'   => true,
		);

		$query = new \WP_Query( $args );

		$this->assertNull( $query->elasticsearch_success );
	}


	/**
	 * Test that on Admin Product List use Elasticsearch.
	 *
	 * @group woocommerce
	 * @group woocommerce-products
	 */
	public function test_product_list_in_admin_use_elasticsearch() {
		global $typenow, $wc_list_table;

		set_current_screen( 'edit.php' );
		$this->assertTrue( is_admin() );

		// load required files
		include_once ABSPATH . 'wp-admin/includes/class-wp-posts-list-table.php';
		include_once WC()->plugin_path() . '/includes/admin/list-tables/class-wc-admin-list-table-products.php';

		ElasticPress\Features::factory()->activate_feature( 'woocommerce' );
		ElasticPress\Features::factory()->activate_feature( 'protected_content' );
		ElasticPress\Features::factory()->setup_features();

		// mock the global variables
		$typenow       = 'product';
		$wc_list_table = new \WC_Admin_List_Table_Products();

		add_filter(
			'ep_post_filters',
			function ( $filters ) {
				$expected_result = array(
					'terms' => array(
						'post_type.raw' => array(
							'product',
						),
					),
				);

				$this->assertEquals( $expected_result, $filters['post_type'] );
				return $filters;
			},
			10,
		);

		parse_str( 'post_type=product&s=product', $_GET );

		$wp_list_table = new \WP_Posts_List_Table();
		$wp_list_table->prepare_items();
	}

	/**
	 * Test that Search in Admin Product List use Elasticsearch.
	 *
	 * @group woocommerce
	 * @group woocommerce-products
	 */
	public function test_product_list_search_in_admin_use_elasticsearch() {
		global $typenow, $wc_list_table;

		set_current_screen( 'edit.php' );
		$this->assertTrue( is_admin() );

		// load required files
		include_once ABSPATH . 'wp-admin/includes/class-wp-posts-list-table.php';
		include_once WC()->plugin_path() . '/includes/admin/list-tables/class-wc-admin-list-table-products.php';

		ElasticPress\Features::factory()->activate_feature( 'woocommerce' );
		ElasticPress\Features::factory()->activate_feature( 'protected_content' );
		ElasticPress\Features::factory()->setup_features();

		// mock the global variables
		$typenow       = 'product';
		$wc_list_table = new \WC_Admin_List_Table_Products();

		add_filter(
			'ep_post_formatted_args',
			function ( $formatted_args ) {
				$this->assertEquals( 'findme', $formatted_args['query']['function_score']['query']['bool']['should'][0]['multi_match']['query'] );
				$this->assertEquals(
					$args['search_fields'],
					[
						'post_title',
						'post_content',
						'post_excerpt',
						'meta' => [
							'_sku',
							'_variations_skus',
						],
					]
				);

				return $formatted_args;
			},
			10
		);

		parse_str( 'post_type=product&s=findme', $_GET );

		$wp_list_table = new \WP_Posts_List_Table();
		$wp_list_table->prepare_items();
	}

	/**
	 * Test the product query when price filter is set.
	 *
	 * @group woocommerce
	 * @group woocommerce-products
	 */
	public function test_price_filter() {
		global $wp_the_query, $wp_query;

		ElasticPress\Features::factory()->activate_feature( 'woocommerce' );
		ElasticPress\Features::factory()->setup_features();

		$this->ep_factory->product->create(
			[
				'name'          => 'Cap 1',
				'regular_price' => 100,
			]
		);
		$this->ep_factory->product->create(
			[
				'name'          => 'Cap 2',
				'regular_price' => 800,
			]
		);
		$this->ep_factory->product->create(
			[
				'name'          => 'Cap 3',
				'regular_price' => 10000,
			]
		);

		ElasticPress\Elasticsearch::factory()->refresh_indices();

		parse_str( 'min_price=1&max_price=999', $_GET );

		$args  = array(
			'post_type' => 'product',
		);
		$query = new \WP_Query( $args );

		// mock the query as main query and is_search
		$wp_the_query        = $query;
		$wp_query->is_search = true;

		add_filter(
			'ep_post_formatted_args',
			function ( $formatted_args ) {

				$expected_result = array(
					'range' => array(
						'meta._price.double' => array(
							'gte'   => 1,
							'lte'   => 999,
							'boost' => 2,
						),
					),
				);

				$this->assertEquals( $expected_result, $formatted_args['query'] );
				return $formatted_args;
			},
			15
		);

		$query = $query->query( $args );

		$this->assertTrue( $wp_the_query->elasticsearch_success, 'Elasticsearch query failed' );
		$this->assertEquals( 2, count( $query ) );
	}

	/**
	 * Test the product search query when price filter is set.
	 *
	 * @group woocommerce
	 * @group woocommerce-products
	 */
	public function test_price_filter_with_search_query() {
		global $wp_the_query, $wp_query;

		ElasticPress\Features::factory()->activate_feature( 'woocommerce' );
		ElasticPress\Features::factory()->setup_features();

		$this->ep_factory->product->create(
			[
				'name'          => 'Cap 1',
				'regular_price' => 100,
			]
		);

		$this->ep_factory->product->create(
			[
				'name'          => 'Cap 2',
				'regular_price' => 1000,
			]
		);

		$this->ep_factory->product->create(
			[
				'name'          => 'Cap 3',
				'regular_price' => 10000,
			]
		);

		$this->ep_factory->product->create(
			[
				'name'          => 'Cap 4',
				'regular_price' => 800,
			]
		);

		ElasticPress\Elasticsearch::factory()->refresh_indices();

		parse_str( 'min_price=1&max_price=999', $_GET );

		$args  = array(
			's'         => 'Cap',
			'post_type' => 'product',
		);
		$query = new \WP_Query( $args );

		// mock the query as main query and is_search
		$wp_the_query        = $query;
		$wp_query->is_search = true;

		$query = $query->query( $args );

		$this->assertTrue( $wp_the_query->elasticsearch_success, 'Elasticsearch query failed' );
		$this->assertEquals( 2, count( $query ) );
	}

	/**
	 * Test the price filter subtracts inclusive tax from bounds so they match
	 * the excluding-tax price indexed by Elasticsearch.
	 *
	 * Reproduces issue #4332: prices entered without tax, shop displays including
	 * tax. The Filter by Price widget sends including-tax bounds, which must be
	 * reduced to the excluding-tax value before the Elasticsearch range query.
	 *
	 * @since 5.3.4
	 * @group woocommerce
	 * @group woocommerce-products
	 */
	public function test_price_filter_with_tax() {
		global $wpdb, $wp_the_query, $wp_query;

		ElasticPress\Features::factory()->activate_feature( 'woocommerce' );
		ElasticPress\Features::factory()->setup_features();

		// Capture existing values so we can restore them even if assertions fail.
		$option_keys = array(
			'woocommerce_calc_taxes',
			'woocommerce_tax_display_shop',
			'woocommerce_prices_include_tax',
			'woocommerce_default_country',
			'woocommerce_tax_based_on',
		);
		$old_options = array();
		foreach ( $option_keys as $option_key ) {
			$old_options[ $option_key ] = get_option( $option_key );
		}

		// Prices entered without tax, shop displays including tax.
		update_option( 'woocommerce_calc_taxes', 'yes' );
		update_option( 'woocommerce_tax_display_shop', 'incl' );
		update_option( 'woocommerce_prices_include_tax', 'no' );
		update_option( 'woocommerce_default_country', 'GB' );

		// Force tax lookup against the shop base, not the customer's address.
		// Without this, a leftover session or a `woocommerce_tax_based_on`
		// setting from a prior test can make WC_Customer::get_taxable_address()
		// return a non-GB tuple, which returns [] from WC_Tax::get_rates('')
		// and skips the tax adjustment.
		update_option( 'woocommerce_tax_based_on', 'base' );

		// Seed a 20% tax rate for the base location so WC_Tax::get_rates finds it.
		$wpdb->insert(
			$wpdb->prefix . 'woocommerce_tax_rates',
			array(
				'tax_rate_country'  => 'GB',
				'tax_rate_state'    => '',
				'tax_rate'          => '20',
				'tax_rate_name'     => 'VAT',
				'tax_rate_priority' => 1,
				'tax_rate_compound' => 0,
				'tax_rate_shipping' => 1,
				'tax_rate_order'    => 1,
				'tax_rate_class'    => '',
			)
		);
		$tax_rate_id = $wpdb->insert_id;
		\WC_Cache_Helper::invalidate_cache_group( 'taxes' );

		try {
			$this->ep_factory->product->create(
				[
					'name'          => 'Cap 1',
					'regular_price' => 100.99,
				]
			);

			ElasticPress\Elasticsearch::factory()->refresh_indices();

			// Decimal price (100.99) exposes the rounding bug fixed by switching
			// from meta._price.long (intval-truncated) to meta._price.double.
			// WC math for 100.99 @ 20% tax: inclusivetax = 20.198, so the
			// incl-tax price WC displays is 121.188 — sending that bound
			// adjusts back to 100.99 and matches the indexed double value.
			parse_str( 'min_price=121.188&max_price=121.188', $_GET );

			$args  = array(
				'post_type' => 'product',
			);
			$query = new \WP_Query( $args );

			// mock the query as main query and is_search
			$wp_the_query        = $query;
			$wp_query->is_search = true;

			add_filter(
				'ep_post_formatted_args',
				function ( $formatted_args ) {

					$expected_result = array(
						'range' => array(
							'meta._price.double' => array(
								'gte'   => 100.99,
								'lte'   => 100.99,
								'boost' => 2,
							),
						),
					);

					$this->assertEquals( $expected_result, $formatted_args['query'] );
					return $formatted_args;
				},
				15
			);

			$query = $query->query( $args );

			$this->assertTrue( $wp_the_query->elasticsearch_success, 'Elasticsearch query failed' );
			$this->assertEquals( 1, count( $query ) );
		} finally {
			// Restore options and remove the seeded tax rate regardless of outcome.
			$wpdb->delete( $wpdb->prefix . 'woocommerce_tax_rates', array( 'tax_rate_id' => $tax_rate_id ) );
			\WC_Cache_Helper::invalidate_cache_group( 'taxes' );

			foreach ( $old_options as $option_key => $option_value ) {
				if ( false === $option_value ) {
					delete_option( $option_key );
				} else {
					update_option( $option_key, $option_value );
				}
			}

			unset( $_GET['min_price'], $_GET['max_price'] );
		}
	}

	/**
	 * Tests that attributes filter uses Elasticsearch.
	 *
	 * @group woocommerce
	 * @group woocommerce-products
	 */
	public function test_attributes_filter_use_es() {
		global $wp_the_query;

		ElasticPress\Features::factory()->activate_feature( 'woocommerce' );
		ElasticPress\Features::factory()->setup_features();

		$this->ep_factory->product->create_variation_product(
			[
				'name' => 'Cap',
			]
		);

		$this->ep_factory->product->create(
			[
				'name' => 'Shoes',
			]
		);

		$this->ep_factory->product->create(
			[
				'name' => 'T-Shirt',
			]
		);

		ElasticPress\Elasticsearch::factory()->refresh_indices();

		// mock the query as post type archive
		add_action(
			'parse_query',
			function ( \WP_Query $query ) {
				$query->is_post_type_archive = true;
			}
		);

		parse_str( 'filter_colour=blue', $_GET );

		$args  = array(
			'post_type' => 'product',
		);
		$query = new \WP_Query( $args );

		// mock the query as main query
		$wp_the_query = $query;

		$query_results = $query->query( $args );

		$this->assertTrue( $wp_the_query->elasticsearch_success );
		$this->assertEquals( 1, count( $query_results ) );
		$this->assertEquals( 'Cap', $query_results[0]->post_title );

		// Enable the product attributes lookup table for catalog filtering
		$enable_attribute_lookup = function () {
			return 'yes';
		};
		add_filter( 'pre_option_woocommerce_attribute_lookup_enabled', $enable_attribute_lookup );

		$query_results = $query->query( $args );

		$this->assertTrue( $wp_the_query->elasticsearch_success );
		$this->assertEquals( 1, count( $query_results ) );
		$this->assertEquals( 'Cap', $query_results[0]->post_title );
	}

	/**
	 * Tests that get_posts() uses Elasticsearch when ep_integrate is true.
	 *
	 * @group woocommerce
	 * @group woocommerce-products
	 */
	public function test_get_posts() {
		ElasticPress\Features::factory()->activate_feature( 'woocommerce' );
		ElasticPress\Features::factory()->setup_features();

		$this->ep_factory->product->create();

		ElasticPress\Elasticsearch::factory()->refresh_indices();

		$posts = get_posts(
			[
				'post_type'    => 'product',
				'ep_integrate' => true,
			]
		);

		$this->assertTrue( $posts[0]->elasticsearch );
	}

	/**
	 * Tests that get_posts() does not use Elasticsearch when ep_integrate is not set.
	 *
	 * @group woocommerce
	 * @group woocommerce-products
	 */
	public function test_get_post_query_does_not_use_elasticsearch_by_default() {
		ElasticPress\Features::factory()->activate_feature( 'woocommerce' );
		ElasticPress\Features::factory()->setup_features();

		$this->ep_factory->product->create();

		ElasticPress\Elasticsearch::factory()->refresh_indices();

		$posts = get_posts(
			[
				'post_type' => 'product',
			]
		);

		$properties = get_object_vars( $posts[0] );
		$this->assertArrayNotHasKey( 'elasticsearch', $properties );
	}

	/**
	 * Tests that Weighting dashboard shows SKU and Variation SKUs option.
	 *
	 * @group woocommerce
	 */
	public function test_sku_option_add_in_weight_dashboard() {
		ElasticPress\Features::factory()->activate_feature( 'woocommerce' );
		ElasticPress\Features::factory()->setup_features();

		$search = ElasticPress\Features::factory()->get_registered_feature( 'search' );
		$fields = $search->weighting->get_weightable_fields_for_post_type( 'product' );

		$this->assertArrayHasKey( 'meta._sku.value', $fields['attributes']['children'] );
		$this->assertArrayHasKey( 'meta._variations_skus.value', $fields['attributes']['children'] );

		$this->assertEquals( 'meta._sku.value', $fields['attributes']['children']['meta._sku.value']['key'] );
		$this->assertEquals( 'SKU', $fields['attributes']['children']['meta._sku.value']['label'] );

		$this->assertEquals( 'meta._variations_skus.value', $fields['attributes']['children']['meta._variations_skus.value']['key'] );
		$this->assertEquals( 'Variations SKUs', $fields['attributes']['children']['meta._variations_skus.value']['label'] );
	}

	/**
	 * Test the addition of variations skus to product meta
	 *
	 * @group woocommerce
	 * @group woocommerce-products
	 */
	public function test_add_variations_skus_meta() {
		ElasticPress\Features::factory()->activate_feature( 'woocommerce' );
		ElasticPress\Features::factory()->setup_features();

		$this->assertTrue( class_exists( '\WC_Product_Variable' ) );
		$this->assertTrue( class_exists( '\WC_Product_Variation' ) );

		$main_product = new \WC_Product_Variable();
		$main_product->set_sku( 'main-product_sku' );
		$main_product_id = $main_product->save();

		$variation_1 = new \WC_Product_Variation();
		$variation_1->set_parent_id( $main_product_id );
		$variation_1->set_sku( 'child-sku-1' );
		$variation_1->save();

		$variation_2 = new \WC_Product_Variation();
		$variation_2->set_parent_id( $main_product_id );
		$variation_2->set_sku( 'child-sku-2' );
		$variation_2->save();

		$main_product_as_post  = get_post( $main_product_id );
		$product_meta_to_index = ElasticPress\Features::factory()
			->get_registered_feature( 'woocommerce' )
			->products
			->add_variations_skus_meta( [], $main_product_as_post );

		$this->assertArrayHasKey( '_variations_skus', $product_meta_to_index );
		$this->assertContains( 'child-sku-1', $product_meta_to_index['_variations_skus'] );
		$this->assertContains( 'child-sku-2', $product_meta_to_index['_variations_skus'] );
	}

	/**
	 * Test the translate_args_admin_products_list method
	 *
	 * @group woocommerce
	 * @group woocommerce-products
	 */
	public function test_translate_args_admin_products_list() {
		ElasticPress\Features::factory()->activate_feature( 'protected_content' );
		ElasticPress\Features::factory()->activate_feature( 'woocommerce' );
		ElasticPress\Features::factory()->setup_features();

		parse_str( 'post_type=product&s=product&product_type=downloadable&stock_status=instock', $_GET );

		$query_args = [
			'ep_integrate' => true,
		];

		$woocommerce_feature = ElasticPress\Features::factory()->get_registered_feature( 'woocommerce' );
		add_action( 'pre_get_posts', [ $woocommerce_feature->products, 'translate_args_admin_products_list' ] );

		$query = new \WP_Query( $query_args );

		$this->assertTrue( $query->elasticsearch_success );
		$this->assertEquals( $query->query_vars['s'], 'product' );
		$this->assertEquals( $query->query_vars['meta_query'][0]['key'], '_downloadable' );
		$this->assertEquals( $query->query_vars['meta_query'][0]['value'], 'yes' );
		$this->assertEquals( $query->query_vars['meta_query'][1]['key'], '_stock_status' );
		$this->assertEquals( $query->query_vars['meta_query'][1]['value'], 'instock' );
		$this->assertEquals(
			$query->query_vars['search_fields'],
			[
				'post_title',
				'post_content',
				'post_excerpt',
				'meta' => [
					'_sku',
					'_variations_skus',
				],
			]
		);
	}

	/**
	 * Test the ep_woocommerce_admin_products_list_search_fields filter
	 *
	 * @group woocommerce
	 * @group woocommerce-products
	 */
	public function test_ep_woocommerce_admin_products_list_search_fields() {
		ElasticPress\Features::factory()->activate_feature( 'protected_content' );
		ElasticPress\Features::factory()->activate_feature( 'woocommerce' );
		ElasticPress\Features::factory()->setup_features();

		parse_str( 'post_type=product&s=product&product_type=downloadable', $_GET );

		$query_args = [
			'ep_integrate' => true,
		];

		$woocommerce_feature = ElasticPress\Features::factory()->get_registered_feature( 'woocommerce' );
		add_action( 'pre_get_posts', [ $woocommerce_feature->products, 'translate_args_admin_products_list' ] );

		$search_fields_function = function () {
			return [ 'post_title', 'post_content' ];
		};
		add_filter( 'ep_woocommerce_admin_products_list_search_fields', $search_fields_function );

		$query = new \WP_Query( $query_args );
		$this->assertEquals(
			$query->query_vars['search_fields'],
			[ 'post_title', 'post_content' ]
		);
	}

	/**
	 * Test if decaying is disabled on products.
	 *
	 * @dataProvider decaying_disabled_on_products_provider
	 * @group woocommerce
	 * @group woocommerce-products
	 *
	 * @param string       $setting   Value for `decaying_enabled`
	 * @param array|string $post_type Post types to be queried
	 * @param string       $assert    Assert method name (`assert_decay_disabled` or `assert_decay_enabled`)
	 */
	public function test_decaying_disabled_on_products( $setting, $post_type, $assert ) {
		ElasticPress\Features::factory()->activate_feature( 'woocommerce' );
		ElasticPress\Features::factory()->setup_features();

		// Test decaying for product query when disabled_only_products is enabled
		ElasticPress\Features::factory()->update_feature(
			'search',
			[
				'active'           => true,
				'decaying_enabled' => $setting,
			]
		);

		$query          = new \WP_Query();
		$query_args     = [
			's'         => 'test',
			'post_type' => $post_type,
		];
		$formatted_args = \ElasticPress\Indexables::factory()->get( 'post' )->format_args( $query_args, $query );

		$this->$assert( $formatted_args['query'] );
	}

	/**
	 * Data provider for the test_decaying_disabled_on_products method.
	 *
	 * @return array
	 */
	public function decaying_disabled_on_products_provider(): array {
		return [
			[
				'disabled_only_products',
				'product',
				'assert_decay_disabled',
			],
			[
				'disabled_only_products',
				[ 'product' ],
				'assert_decay_disabled',
			],
			[
				'disabled_only_products',
				[ 'product', 'post' ],
				'assert_decay_enabled',
			],
			[
				'disabled_includes_products',
				'product',
				'assert_decay_disabled',
			],
			[
				'disabled_includes_products',
				[ 'product' ],
				'assert_decay_disabled',
			],
			[
				'disabled_includes_products',
				[ 'product', 'post' ],
				'assert_decay_disabled',
			],
			[
				'disabled_includes_products',
				[ 'post', 'page' ],
				'assert_decay_enabled',
			],
		];
	}

	/**
	 * Test the `get_supported_post_types` method
	 *
	 * @group woocommerce
	 * @group woocommerce-products
	 */
	public function test_get_supported_post_types() {
		$query = new \WP_Query( [] );

		$default_supported = $this->products->get_supported_post_types( $query );
		$this->assertSame( $default_supported, [] );

		ElasticPress\Features::factory()->activate_feature( 'protected_content' );
		ElasticPress\Features::factory()->activate_feature( 'woocommerce' );
		ElasticPress\Features::factory()->setup_features();

		$default_supported = $this->products->get_supported_post_types( $query );
		$this->assertSame( $default_supported, [] );

		/*
		 * Product must be returned when ep_integrate is explicitly true.
		 */
		$ep_integrate_query             = new \WP_Query();
		$ep_integrate_query->query_vars = [
			'ep_integrate' => true,
			'post_type'    => 'product',
		];

		$integrate_supported = $this->products->get_supported_post_types( $ep_integrate_query );
		$this->assertContains( 'product', $integrate_supported );

		/**
		 * Test the `ep_woocommerce_products_supported_post_types` filter
		 */
		$add_post_type = function ( $post_types, $filter_query ) use ( $query ) {
			$this->assertSame( $filter_query, $query );
			$post_types[] = 'post';
			return $post_types;
		};
		add_filter( 'ep_woocommerce_products_supported_post_types', $add_post_type, 10, 2 );

		$custom_supported = $this->products->get_supported_post_types( $query );
		$this->assertSame( $custom_supported, [ 'post' ] );
	}

	/**
	 * Test that a query with product_variation post type does not trigger
	 * ElasticPress integration. This handles the welaunch "WooCommerce
	 * Single Variations" plugin conflict where the plugin adds
	 * product_variation to post_type on shop queries.
	 *
	 * @link https://github.com/10up/ElasticPress/issues/3887
	 * @group woocommerce
	 * @group woocommerce-products
	 */
	public function test_product_variation_query_does_not_integrate() {
		ElasticPress\Features::factory()->activate_feature( 'woocommerce' );
		ElasticPress\Features::factory()->setup_features();

		$query             = new \WP_Query();
		$query->query_vars = [
			's'            => 'test',
			'post_type'    => [ 'product', 'product_variation' ],
			'ep_integrate' => true,
		];

		$this->assertFalse(
			$this->products->should_integrate_with_query( $query ),
			'Query with product_variation post type must not trigger EP integration.'
		);
	}

	/**
	 * Test the `get_supported_taxonomies` method
	 *
	 * @group woocommerce
	 * @group woocommerce-products
	 */
	public function test_get_supported_taxonomies() {
		$default_supported = $this->products->get_supported_taxonomies();
		$expected          = [
			'product_cat',
			'product_tag',
			'product_type',
			'product_visibility',
			'product_shipping_class',
		];
		$this->assertSame( $default_supported, $expected );

		/**
		 * Test the `ep_woocommerce_products_supported_taxonomies` filter
		 */
		$add_taxonomy = function ( $taxonomies ) {
			$taxonomies[] = 'custom_category';
			return $taxonomies;
		};
		add_filter( 'ep_woocommerce_products_supported_taxonomies', $add_taxonomy );

		$custom_supported = $this->products->get_supported_taxonomies();
		$this->assertSame( $custom_supported, array_merge( $expected, [ 'custom_category' ] ) );
	}

	/**
	 * Test the `get_orderby_meta_mapping` method
	 *
	 * @dataProvider orderby_meta_mapping_data_provider
	 * @group woocommerce
	 * @group woocommerce-products
	 *
	 * @param string $meta_key   Original meta key value
	 * @param string $translated Expected translated version
	 */
	public function test_orderby_meta_mapping( $meta_key, $translated ) {
		$this->assertSame( $this->products->get_orderby_meta_mapping( $meta_key ), $translated );
	}

	/**
	 * Data provider for the test_orderby_meta_mapping method.
	 *
	 * @return array
	 */
	public function orderby_meta_mapping_data_provider() {
		return [
			[ 'ID', 'ID' ],
			[ 'title', 'title date' ],
			[ 'menu_order', 'menu_order title date' ],
			[ 'menu_order title', 'menu_order title date' ],
			[ 'total_sales', 'meta.total_sales.double date' ],
			[ '_wc_average_rating', 'meta._wc_average_rating.double date' ],
			[ '_price', 'meta._price.double date' ],
			[ '_sku', 'meta._sku.value.sortable date' ],
			[ 'date', 'date' ],
			// if no mapping is found, it should fallback to menu_order
			[ 'custom_order', 'menu_order title date' ],
		];
	}

	/**
	 * Test the `orderby_meta_mapping` filter
	 *
	 * @group woocommerce
	 * @group woocommerce-products
	 */
	public function test_orderby_meta_mapping_filter() {
		$add_value = function ( $mapping ) {
			$mapping['custom_parameter'] = 'meta.custom_parameter.long';
			return $mapping;
		};
		add_filter( 'orderby_meta_mapping', $add_value );

		$this->assertSame( $this->products->get_orderby_meta_mapping( 'custom_parameter' ), 'meta.custom_parameter.long' );
	}

	/**
	 * Test add_taxonomy_attributes.
	 *
	 * @group woocommerce
	 * @group woocommerce-products
	 */
	public function test_add_taxonomy_attributes() {
		$attributes = wc_get_attribute_taxonomies();

		$slugs = wp_list_pluck( $attributes, 'attribute_name' );

		if ( ! in_array( 'my_color', $slugs, true ) ) {

			$args = array(
				'slug'         => 'my_color',
				'name'         => 'My color',
				'type'         => 'select',
				'orderby'      => 'menu_order',
				'has_archives' => false,
			);

			wc_create_attribute( $args );
		}

		// WooCommerce registers attribute taxonomies on `init`, and only facetable taxonomies can be filtered by.
		if ( ! taxonomy_exists( 'pa_my_color' ) ) {
			register_taxonomy( 'pa_my_color', 'product' );
		}

		$make_facetable = function ( $taxonomies ) {
			$taxonomies['taxonomy'] = 'taxonomy';
			return $taxonomies;
		};
		add_filter( 'ep_facet_include_taxonomies', $make_facetable );

		$facet_feature = ElasticPress\Features::factory()->get_registered_feature( 'facets' );
		$facet_type    = $facet_feature->types['taxonomy'];

		parse_str( 'ep_filter_taxonomy=dolor,amet&ep_filter_my_color=red', $_GET );

		$query_filters = $facet_type->add_query_filters( [] );

		$sample_test[0]['term']['terms.taxonomy.slug']    = 'dolor';
		$sample_test[1]['term']['terms.taxonomy.slug']    = 'amet';
		$sample_test[2]['term']['terms.pa_my_color.slug'] = 'red';

		$this->assertEquals( $sample_test, $query_filters );

		remove_filter( 'ep_facet_include_taxonomies', $make_facetable );
	}

	/**
	 * Test the `add_weight_settings_search_schema` method
	 *
	 * @since 5.0.0
	 * @group woocommerce
	 * @group woocommerce-products
	 */
	public function test_add_weight_settings_search_schema() {
		$settings_schema = \ElasticPress\Features::factory()->get_registered_feature( 'search' )->get_settings_schema();

		$settings_keys = wp_list_pluck( $settings_schema, 'key' );

		$this->assertContains( 'decaying_enabled', $settings_keys );

		$decaying = wp_list_filter( $settings_schema, [ 'key' => 'decaying_enabled' ] );
		$decaying = reset( $decaying );

		$options = wp_list_pluck( $decaying['options'], 'value' );
		$this->assertContains( 'disabled_only_products', $options );
		$this->assertContains( 'disabled_includes_products', $options );
	}

	/**
	 * Test that array values in orderby_meta_mapping filter are applied correctly on query level.
	 *
	 * @group woocommerce
	 * @group woocommerce-products
	 *
	 * @since 5.3.0
	 */
	public function test_custom_orderby_is_applied() {
		global $wp_the_query, $wp_query;

		ElasticPress\Features::factory()->activate_feature( 'woocommerce' );
		ElasticPress\Features::factory()->setup_features();

		add_filter(
			'orderby_meta_mapping',
			function ( $mapping ) {
				$mapping['custom_order'] = [
					'meta._price.double' => 'desc',
					'title'              => 'asc',
				];
				return $mapping;
			}
		);

		parse_str( 'orderby=custom_order', $_GET );

		$this->ep_factory->product->create();

		ElasticPress\Elasticsearch::factory()->refresh_indices();

		$args = array(
			'post_type'    => 'product',
			'ep_integrate' => true,
		);

		$query = new \WP_Query( $args );

		// mock the query as main query
		$wp_the_query = $query;
		$wp_query     = $query;

		$query = $query->query( $args );

		$this->assertSame(
			$wp_the_query->get( 'orderby' ),
			[
				'meta._price.double' => 'desc',
				'title'              => 'asc',
			]
		);
	}

	/**
	 * Create two taxonomy-bound products and index them correctly.
	 *
	 * Categories/tags are set after creation, so the products are explicitly
	 * re-indexed afterwards to make sure the documents contain the terms.
	 *
	 * @param string $first_slug  Slug of the first product_cat term.
	 * @param string $second_slug Slug of the second product_cat term.
	 * @param array  $extra_tags  Extra product_tag slugs, indexed by product slug, e.g. [ 'shirts' => [ 'sale' ] ].
	 * @return array IDs of the products, indexed by the term slugs.
	 */
	protected function setup_category_products( string $first_slug, string $second_slug, array $extra_tags = [] ): array {
		$term_ids = [];

		foreach ( [ $first_slug, $second_slug ] as $slug ) {
			$term_ids[ $slug ] = $this->factory->term->create(
				[
					'taxonomy' => 'product_cat',
					'slug'     => $slug,
				]
			);
		}

		$product_ids = [];

		foreach ( [ $first_slug, $second_slug ] as $slug ) {
			$product_ids[ $slug ] = $this->ep_factory->product->create(
				[
					'description' => "product {$slug}",
				]
			);

			wp_set_object_terms( $product_ids[ $slug ], [ $term_ids[ $slug ] ], 'product_cat' );

			if ( ! empty( $extra_tags[ $slug ] ) ) {
				wp_set_object_terms( $product_ids[ $slug ], $extra_tags[ $slug ], 'product_tag' );
			}

			ElasticPress\Indexables::factory()->get( 'post' )->index( $product_ids[ $slug ], true );
		}

		ElasticPress\Elasticsearch::factory()->refresh_indices();

		return $product_ids;
	}

	/**
	 * A single taxonomy query var must keep returning the products of that term.
	 *
	 * @group woocommerce
	 * @group woocommerce-products
	 */
	public function test_taxonomy_query_var_single_slug() {
		ElasticPress\Features::factory()->activate_feature( 'woocommerce' );
		ElasticPress\Features::factory()->setup_features();

		$product_ids = $this->setup_category_products( 'shirts', 'hoodies' );

		$query = new \WP_Query(
			[
				'product_cat'  => 'shirts',
				'ep_integrate' => true,
			]
		);

		$this->assertTrue( $query->elasticsearch_success, 'Elasticsearch query failed' );
		$this->assertEquals( 1, $query->post_count );
		$this->assertEquals( $product_ids['shirts'], $query->posts[0]->ID );
	}

	/**
	 * Comma-separated taxonomy query vars must be handled as separate terms, in
	 * an OR fashion, not as a single slug.
	 *
	 * @group woocommerce
	 * @group woocommerce-products
	 */
	public function test_taxonomy_query_var_comma_separated_slugs() {
		ElasticPress\Features::factory()->activate_feature( 'woocommerce' );
		ElasticPress\Features::factory()->setup_features();

		$product_ids = $this->setup_category_products( 'shirts', 'hoodies' );

		$query = new \WP_Query(
			[
				'product_cat'  => 'shirts,hoodies',
				'ep_integrate' => true,
			]
		);

		$this->assertTrue( $query->elasticsearch_success, 'Elasticsearch query failed' );
		$this->assertEquals( 2, $query->post_count );
		$this->assertEqualsCanonicalizing(
			[ $product_ids['shirts'], $product_ids['hoodies'] ],
			wp_list_pluck( $query->posts, 'ID' )
		);
	}

	/**
	 * Comma-separated taxonomy query vars must tolerate surrounding whitespace.
	 *
	 * @group woocommerce
	 * @group woocommerce-products
	 */
	public function test_taxonomy_query_var_comma_separated_slugs_with_whitespace() {
		ElasticPress\Features::factory()->activate_feature( 'woocommerce' );
		ElasticPress\Features::factory()->setup_features();

		$product_ids = $this->setup_category_products( 'shirts', 'hoodies' );

		$query = new \WP_Query(
			[
				'product_cat'  => ' shirts , hoodies ',
				'ep_integrate' => true,
			]
		);

		$this->assertTrue( $query->elasticsearch_success, 'Elasticsearch query failed' );
		$this->assertEquals( 2, $query->post_count );
		$this->assertEqualsCanonicalizing(
			[ $product_ids['shirts'], $product_ids['hoodies'] ],
			wp_list_pluck( $query->posts, 'ID' )
		);
	}

	/**
	 * Plus-separated taxonomy query vars must follow core's AND semantics: only
	 * products belonging to all the terms are returned.
	 *
	 * @group woocommerce
	 * @group woocommerce-products
	 */
	public function test_taxonomy_query_var_plus_separated_slugs() {
		ElasticPress\Features::factory()->activate_feature( 'woocommerce' );
		ElasticPress\Features::factory()->setup_features();

		$shirts  = $this->factory->term->create(
			[
				'taxonomy' => 'product_cat',
				'slug'     => 'shirts',
			]
		);
		$hoodies = $this->factory->term->create(
			[
				'taxonomy' => 'product_cat',
				'slug'     => 'hoodies',
			]
		);
		$jeans   = $this->factory->term->create(
			[
				'taxonomy' => 'product_cat',
				'slug'     => 'jeans',
			]
		);

		$both_product = $this->ep_factory->product->create(
			[
				'description' => 'product shirts and hoodies',
			]
		);
		wp_set_object_terms( $both_product, [ $shirts, $hoodies ], 'product_cat' );
		ElasticPress\Indexables::factory()->get( 'post' )->index( $both_product, true );

		$jeans_product = $this->ep_factory->product->create(
			[
				'description' => 'product jeans',
			]
		);
		wp_set_object_terms( $jeans_product, [ $jeans ], 'product_cat' );
		ElasticPress\Indexables::factory()->get( 'post' )->index( $jeans_product, true );

		ElasticPress\Elasticsearch::factory()->refresh_indices();

		$query = new \WP_Query(
			[
				'product_cat'  => 'shirts+hoodies',
				'ep_integrate' => true,
			]
		);

		$this->assertTrue( $query->elasticsearch_success, 'Elasticsearch query failed' );
		$this->assertEquals( 1, $query->post_count );
		$this->assertEquals( $both_product, $query->posts[0]->ID );
	}

	/**
	 * Array query vars must keep working as before.
	 *
	 * @group woocommerce
	 * @group woocommerce-products
	 */
	public function test_taxonomy_query_var_array() {
		ElasticPress\Features::factory()->activate_feature( 'woocommerce' );
		ElasticPress\Features::factory()->setup_features();

		$product_ids = $this->setup_category_products( 'shirts', 'hoodies' );

		$query = new \WP_Query(
			[
				'product_cat'  => [ 'shirts', 'hoodies' ],
				'ep_integrate' => true,
			]
		);

		$this->assertTrue( $query->elasticsearch_success, 'Elasticsearch query failed' );
		$this->assertEquals( 2, $query->post_count );
		$this->assertEqualsCanonicalizing(
			[ $product_ids['shirts'], $product_ids['hoodies'] ],
			wp_list_pluck( $query->posts, 'ID' )
		);
	}

	/**
	 * Existing `tax_query` clauses must be preserved when a taxonomy query var
	 * is added to the query.
	 *
	 * @group woocommerce
	 * @group woocommerce-products
	 */
	public function test_taxonomy_query_var_with_existing_tax_query() {
		ElasticPress\Features::factory()->activate_feature( 'woocommerce' );
		ElasticPress\Features::factory()->setup_features();

		$product_ids = $this->setup_category_products(
			'shirts',
			'hoodies',
			[
				'shirts' => [ 'sale' ],
			]
		);

		$query = new \WP_Query(
			[
				'tax_query'    => [
					[
						'taxonomy' => 'product_tag',
						'field'    => 'slug',
						'terms'    => [ 'sale' ],
					],
				],
				'product_cat'  => 'shirts,hoodies',
				'ep_integrate' => true,
			]
		);

		$this->assertTrue( $query->elasticsearch_success, 'Elasticsearch query failed' );
		$this->assertEquals( 1, $query->post_count );
		$this->assertEquals( $product_ids['shirts'], $query->posts[0]->ID );
	}

	/**
	 * Other supported taxonomy query vars, like product_tag, must not be
	 * affected by the change.
	 *
	 * @group woocommerce
	 * @group woocommerce-products
	 */
	public function test_other_taxonomy_query_var_single_slug() {
		ElasticPress\Features::factory()->activate_feature( 'woocommerce' );
		ElasticPress\Features::factory()->setup_features();

		$product_ids = $this->setup_category_products(
			'shirts',
			'hoodies',
			[
				'shirts' => [ 'sale' ],
			]
		);

		$query = new \WP_Query(
			[
				'product_tag'  => 'sale',
				'ep_integrate' => true,
			]
		);

		$this->assertTrue( $query->elasticsearch_success, 'Elasticsearch query failed' );
		$this->assertEquals( 1, $query->post_count );
		$this->assertEquals( $product_ids['shirts'], $query->posts[0]->ID );
	}
}
