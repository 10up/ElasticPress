<?php
/**
 * Test meta facet type feature
 *
 * @package elasticpress
 */

namespace ElasticPressTest;

use ElasticPress\Feature\Facets\Types\Meta\Renderer;
use ElasticPress\Features;

/**
 * Facets\Types\Taxonomy\FacetType test class
 */
class TestFacetTypeMetaRenderer extends BaseTestCase {

	/**
	 * Test render
	 *
	 * @since 4.3.0
	 * @group facets
	 */
	public function test_renderer() {
		$this->markTestIncomplete();
	}

	/**
	 * Test get_facet_item_value_html
	 *
	 * @since 4.3.0
	 * @group facets
	 */
	public function test_get_meta_value_html() {
		$renderer = new Renderer();

		/**
		 * Test default behavior
		 */

		$value = [
			'value'       => 'my_meta_value',
			'name'        => 'My Meta Value',
			'count'       => 300,
			'is_selected' => true,
		];

		$url              = 'https://example.com';
		$href             = 'href="' . $url . '"';
		$accessible_label = 'Remove filter: ' . $value['name'];
		$link             = '<a aria-label="' . $accessible_label . '" ' . $href . ' rel="nofollow"><div class="ep-checkbox checked" role="presentation"></div>' . $value['name'] . '</a>';
		$html             = '<div class="term level-0 selected " data-term-name="' . $value['value'] . '" data-term-slug="' . $value['value'] . '">' . $link . '</div>';

		$this->assertEquals( $html, $renderer->get_facet_item_value_html( $value, $url, $value['is_selected'] ) );

		$value['is_selected'] = false;
		$accessible_label     = 'Apply filter: ' . $value['name'];
		$link                 = '<a aria-label="' . $accessible_label . '" ' . $href . ' rel="nofollow"><div class="ep-checkbox " role="presentation"></div>' . $value['name'] . '</a>';
		$html                 = '<div class="term level-0  " data-term-name="' . $value['value'] . '" data-term-slug="' . $value['value'] . '">' . $link . '</div>';

		$this->assertEquals( $html, $renderer->get_facet_item_value_html( $value, $url, $value['is_selected'] ) );

		$value['count'] = 0;
		$link           = '<a aria-label="' . $accessible_label . '" aria-role="link" aria-disabled="true" rel="nofollow"><div class="ep-checkbox " role="presentation"></div>' . $value['name'] . '</a>';
		$html           = '<div class="term level-0  empty-term" data-term-name="' . $value['value'] . '" data-term-slug="' . $value['value'] . '">' . $link . '</div>';

		$this->assertEquals( $html, $renderer->get_facet_item_value_html( $value, $url, $value['is_selected'] ) );

		/**
		 * Test the `ep_facet_meta_value_label` filter
		 */
		$change_label = function ( $label, $value ) {
			return ( 'my_meta_value' === $value['value'] ) ? 'Different Label' : $label;
		};
		add_filter( 'ep_facet_meta_value_label', $change_label, 10, 2 );

		$accessible_label = 'Apply filter: Different Label';
		$link             = '<a aria-label="' . $accessible_label . '" aria-role="link" aria-disabled="true" rel="nofollow"><div class="ep-checkbox " role="presentation"></div>Different Label</a>';
		$html             = '<div class="term level-0  empty-term" data-term-name="' . $value['value'] . '" data-term-slug="' . $value['value'] . '">' . $link . '</div>';

		$this->assertEquals( $html, $renderer->get_facet_item_value_html( $value, $url, $value['is_selected'] ) );

		remove_filter( 'ep_facet_meta_value_label', $change_label );

		/**
		 * Test the `ep_facet_meta_value_accessible_label` filter
		 */
		$change_accessible_label = function ( $label, $value ) {
			return ( 'my_meta_value' === $value['value'] ) ? 'Apply filter!' : $label;
		};
		add_filter( 'ep_facet_meta_value_accessible_label', $change_accessible_label, 10, 2 );

		$accessible_label = 'Apply filter!';
		$link             = '<a aria-label="' . $accessible_label . '" aria-role="link" aria-disabled="true" rel="nofollow"><div class="ep-checkbox " role="presentation"></div>' . $value['name'] . '</a>';
		$html             = '<div class="term level-0  empty-term" data-term-name="' . $value['value'] . '" data-term-slug="' . $value['value'] . '">' . $link . '</div>';

		$this->assertEquals( $html, $renderer->get_facet_item_value_html( $value, $url, $value['is_selected'] ) );

		remove_filter( 'ep_facet_meta_value_accessible_label', $change_label );

		/**
		 * Test the `ep_facet_meta_value_html` filter
		 */
		$change_html = function ( $html, $value, $url ) {
			return ( 'https://example.com' === $url ) ? '<p>Completely custom made element</p>' : $html;
		};
		add_filter( 'ep_facet_meta_value_html', $change_html, 10, 3 );

		$this->assertEquals( '<p>Completely custom made element</p>', $renderer->get_facet_item_value_html( $value, $url, $value['is_selected'] ) );
	}

	/**
	 * Test that values of non-public posts are listed only when the query returns them
	 *
	 * @since 5.3.7
	 * @group facets
	 */
	public function test_render_lists_values_returned_by_the_query() {
		global $wp_query;

		$facet_feature = Features::factory()->get_registered_feature( 'facets' );
		if ( ! isset( $facet_feature->types['meta'] ) ) {
			$facet_feature->types['meta'] = new \ElasticPress\Feature\Facets\Types\Meta\FacetType();
			$facet_feature->types['meta']->setup();
		}

		Features::factory()->activate_feature( 'protected_content' );
		Features::factory()->setup_features();

		add_filter(
			'ep_prepare_meta_allowed_keys',
			function ( $allowed_metakeys ) {
				return array_merge( $allowed_metakeys, [ 'facet_test_key' ] );
			}
		);
		add_filter(
			'ep_facet_meta_fields',
			function () {
				return [ 'facet_test_key' ];
			}
		);

		wp_set_current_user( $this->factory->user->create( [ 'role' => 'administrator' ] ) );

		foreach ( [ 'publish', 'private', 'draft' ] as $status ) {
			$this->ep_factory->post->create(
				[
					'post_status' => $status,
					'meta_input'  => [ 'facet_test_key' => "{$status}-value" ],
				]
			);
		}
		\ElasticPress\Elasticsearch::factory()->refresh_indices();

		// Like a site that lets logged-in users search private posts.
		$wp_query = new \WP_Query(
			[
				'ep_integrate'    => true,
				'ep_is_facetable' => true,
				'post_status'     => [ 'publish', 'private' ],
			]
		);

		ob_start();
		( new Renderer() )->render(
			[],
			[
				'facet'             => 'facet_test_key',
				'displayCount'      => true,
				'searchPlaceholder' => '',
			]
		);
		$output = ob_get_clean();

		$this->assertStringContainsString( 'publish-value', $output );
		$this->assertStringContainsString( 'private-value', $output );
		$this->assertStringNotContainsString( 'draft-value', $output );

		// Values of meta fields not set up as facets are not listed.
		remove_all_filters( 'ep_facet_meta_fields' );

		ob_start();
		( new Renderer() )->render(
			[],
			[
				'facet'             => 'facet_test_key',
				'displayCount'      => true,
				'searchPlaceholder' => '',
			]
		);
		$this->assertEmpty( ob_get_clean() );
	}
}
