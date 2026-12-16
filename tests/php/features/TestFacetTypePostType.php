<?php
/**
 * Test post type facet type feature
 *
 * @since 4.6.0
 * @package elasticpress
 */

namespace ElasticPressTest;

use ElasticPress\Features;

/**
 * Facets\Types\PostType\FacetType test class
 */
class TestFacetTypePostType extends BaseTestCase {
	/**
	 * The facet type instance
	 *
	 * @var null|\ElasticPress\Feature\Facets\Types\PostType\FacetType
	 */
	protected $facet_type = null;

	/**
	 * Setup each test.
	 */
	public function set_up() {
		$facet_feature    = Features::factory()->get_registered_feature( 'facets' );
		$this->facet_type = $facet_feature->types['post-type'];

		parent::set_up();
	}

	/**
	 * Test get_filter_name
	 *
	 * @group facets
	 */
	public function test_get_filter_name() {
		/**
		 * Test default behavior
		 */
		$this->assertEquals( 'ep_post_type_filter', $this->facet_type->get_filter_name() );

		/**
		 * Test the `ep_facet_post_type_filter_name` filter
		 */
		$change_filter_name = function ( $filter_name ) {
			return $filter_name . '_';
		};
		add_filter( 'ep_facet_post_type_filter_name', $change_filter_name );
		$this->assertEquals( 'ep_post_type_filter_', $this->facet_type->get_filter_name() );
	}

	/**
	 * Test get_filter_type
	 *
	 * @group facets
	 */
	public function test_get_filter_type() {
		/**
		 * Test default behavior
		 */
		$this->assertEquals( 'ep_post_type', $this->facet_type->get_filter_type() );

		/**
		 * Test the `ep_facet_post_type_filter_type` filter
		 */
		$change_filter_type = function ( $filter_type ) {
			return $filter_type . '_';
		};
		add_filter( 'ep_facet_post_type_filter_type', $change_filter_type );
		$this->assertEquals( 'ep_post_type_', $this->facet_type->get_filter_type() );
	}

	/**
	 * Test set_wp_query_aggs
	 *
	 * @group facets
	 */
	public function test_set_wp_query_aggs() {
		$initial_aggs = [ 'initial' ];

		add_filter( 'ep_facetable_post_types', '__return_empty_array' );
		$this->assertSame( $initial_aggs, $this->facet_type->set_wp_query_aggs( $initial_aggs ) );

		remove_filter( 'ep_facetable_post_types', '__return_empty_array' );

		$new_aggs = $this->facet_type->set_wp_query_aggs( $initial_aggs );

		$expected_agg = [
			'terms' => [
				'size'  => 10000,
				'field' => 'post_type.raw',
			],
		];
		$this->assertArrayHasKey( 'post_type', $new_aggs );
		$this->assertSame( $expected_agg, $new_aggs['post_type'] );

		/**
		 * Test the `ep_facet_post_type_size` filter
		 */
		$change_size = function ( $size, $post_types ) {
			$searchable_post_types = Features::factory()->get_registered_feature( 'search' )->get_searchable_post_types();
			$this->assertSame( $searchable_post_types, $post_types );
			return 5;
		};
		add_filter( 'ep_facet_post_type_size', $change_size, 10, 2 );

		$new_aggs = $this->facet_type->set_wp_query_aggs( $initial_aggs );
		$this->assertSame( 5, $new_aggs['post_type']['terms']['size'] );
	}

	/**
	 * Test add_query_filters
	 *
	 * @group facets
	 */
	public function test_add_query_filters123() {
		parse_str( 'ep_post_type_filter=test1,test2', $_GET );

		$expected = [
			[
				'terms' => [
					'post_type.raw' => [ 'test1', 'test2' ],
				],
			],
		];
		$this->assertSame( $expected, $this->facet_type->add_query_filters( [] ) );
	}

	/**
	 * Test get_facetable_post_types
	 *
	 * @group facets
	 */
	public function test_get_facetable_post_types() {
		$searchable_post_types = Features::factory()->get_registered_feature( 'search' )->get_searchable_post_types();

		$this->assertSame( $searchable_post_types, $this->facet_type->get_facetable_post_types() );

		/**
		 * Test the `ep_facetable_post_types` filter
		 */
		$change_filter_type = function ( $post_types ) {
			$post_types['test'] = 'test';
			return $post_types;
		};
		add_filter( 'ep_facetable_post_types', $change_filter_type );
		$this->assertArrayHasKey( 'test', $this->facet_type->get_facetable_post_types() );
	}

	/**
	 * Test format_selected
	 *
	 * @group facets
	 */
	public function test_format_selected() {
		$filters  = $this->facet_type->format_selected( '', 'test1,test2', [] );
		$expected = [
			'ep_post_type' => [
				'terms' => [
					'test1' => true,
					'test2' => true,
				],
			],
		];

		$this->assertSame( $expected, $filters );
	}

	/**
	 * Test add_query_params
	 *
	 * @group facets
	 */
	public function test_add_query_params() {
		$new_filters = [
			'ep_post_type' => [
				'terms' => [
					'test1' => true,
					'test2' => true,
				],
			],
		];
		$filters     = $this->facet_type->add_query_params( [ 's' => 'test' ], $new_filters );
		$expected    = [
			's'                   => 'test',
			'ep_post_type_filter' => 'test1,test2',
		];

		$this->assertSame( $expected, $filters );
	}

	/**
	 * Test the block does not register in the editor
	 *
	 * @since 5.3.0
	 * @group facets
	 */
	public function test_block_does_not_register_in_editor() {
		$GLOBALS['pagenow'] = 'post-new.php';
		set_current_screen( 'post-new.php' );

		$facet_feature = Features::factory()->get_registered_feature( 'facets' );
		$facet_feature->tear_down();
		$facet_feature->setup();
		$facet_type = $facet_feature->types['post-type'];

		$this->assertFalse( has_action( 'init', [ $facet_type->block, 'register_block' ] ) );
	}

	/**
	 * Test that the block ignores the `isPreview` attribute in saved content
	 *
	 * @since 5.3.7
	 * @group facets
	 */
	public function test_block_ignores_is_preview_in_content() {
		global $wp_query;

		wp_set_current_user( $this->factory->user->create( [ 'role' => 'administrator' ] ) );

		do_blocks( '<!-- wp:elasticpress/facet-post-type {"isPreview":true} /-->' );

		// The preview runs a new query in the global `$wp_query`.
		$this->assertEmpty( $wp_query->get( 'ep_is_facetable' ) );
	}

	/**
	 * Test the widget update method
	 *
	 * @since 5.4.0
	 * @group facets
	 */
	public function test_widget_update() {
		$widget = new \ElasticPress\Feature\Facets\Types\PostType\Widget();

		$instance = $widget->update(
			[
				'title'             => '<b>Content type</b>',
				'orderby_order'     => 'name/asc',
				'displayCount'      => 'on',
				'searchPlaceholder' => 'Find a type',
			],
			[]
		);

		$this->assertSame(
			[
				'title'             => 'Content type',
				'orderby'           => 'name',
				'order'             => 'asc',
				'displayCount'      => true,
				'searchPlaceholder' => 'Find a type',
			],
			$instance
		);
	}
}
