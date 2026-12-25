<?php
/**
 * Test Did you mean feature.
 *
 * @since   4.6.0
 * @package elasticpress
 */

namespace ElasticPressTest;

use ElasticPress;

/**
 * Did you mean test class.
 */
class TestDidYouMean extends BaseTestCase {

	/**
	 * Setup each test.
	 */
	public function set_up() {
		global $wpdb;
		parent::set_up();
		$wpdb->suppress_errors();

		$admin_id = $this->factory->user->create( [ 'role' => 'administrator' ] );

		wp_set_current_user( $admin_id );

		ElasticPress\Features::factory()->activate_feature( 'search' );
		ElasticPress\Features::factory()->activate_feature( 'did-you-mean' );

		ElasticPress\Features::factory()->setup_features();

		ElasticPress\Elasticsearch::factory()->delete_all_indices();
		ElasticPress\Indexables::factory()->get( 'post' )->put_mapping();

		$this->setup_test_post_type();
	}

	/**
	 * Test Feature properties.
	 *
	 * @group did-you-mean
	 */
	public function test_construct() {
		$instance = new ElasticPress\Feature\DidYouMean\DidYouMean();
		$instance->set_i18n_strings();

		$this->assertEquals( 'did-you-mean', $instance->slug );
		$this->assertEquals( 'Did You Mean', $instance->title );
		$this->assertTrue( $instance->requires_install_reindex );
		$this->assertTrue( $instance->available_during_installation );
		$this->assertTrue( $instance->is_visible() );
		$this->assertSame( [ 'search_behavior' => '0' ], $instance->default_settings );
	}

	/**
	 * Test Requirements status.
	 *
	 * @group did-you-mean
	 */
	public function test_requirements_status() {
		$instance = new ElasticPress\Feature\DidYouMean\DidYouMean();
		$status   = $instance->requirements_status();

		$this->assertEquals( 1, $status->get_code() );
		$this->assertEquals( [], $status->get_message() );
	}

	/**
	 * Tests that ES returns a suggestion when search term has a typo.
	 *
	 * @group did-you-mean
	 */
	public function test_es_search_suggestion() {
		$this->ep_factory->post->create( [ 'post_content' => 'Test post' ] );

		ElasticPress\Elasticsearch::factory()->refresh_indices();

		$query = new \WP_Query(
			[
				's' => 'teet',
			]
		);

		$this->assertTrue( $query->elasticsearch_success );
		$this->assertEquals( 'test', $query->suggested_terms['options'][0]['text'] );
	}

	/**
	 * Tests that ES returns a suggestion only for search queries.
	 *
	 * @group did-you-mean
	 */
	public function test_es_search_suggestion_only_integrate_with_search_query() {
		$this->ep_factory->post->create( [ 'post_content' => 'Test post' ] );

		ElasticPress\Elasticsearch::factory()->refresh_indices();

		$query = new \WP_Query(
			[
				'ep_integrate' => true,
			]
		);

		$this->assertTrue( $query->elasticsearch_success );
		$this->assertEmpty( $query->suggested_terms );
	}

	/**
	 * Tests the get_suggestion method.
	 *
	 * @group did-you-mean
	 */
	public function test_get_search_suggestion_method() {
		$this->ep_factory->post->create( [ 'post_content' => 'Test post' ] );

		ElasticPress\Elasticsearch::factory()->refresh_indices();

		$query = new \WP_Query(
			[
				's' => 'teet',
			]
		);

		$this->assertTrue( $query->elasticsearch_success );

		// Force no results so the suggestion is displayed.
		$query->found_posts = 0;

		$expected = sprintf( '<span class="ep-spell-suggestion">Did you mean: <a href="%s">test</a>?</span>', get_search_link( 'test' ) );
		$this->assertEquals( $expected, ElasticPress\Features::factory()->get_registered_feature( 'did-you-mean' )->get_suggestion( $query ) );
	}

	/**
	 * Tests that get_suggestion method returns suggestion only for main query.
	 *
	 * @group did-you-mean
	 */
	public function test_get_search_suggestion_method_returns_suggestion_for_main_query() {
		global $wp_the_query, $wp_query;

		$this->ep_factory->post->create( [ 'post_content' => 'Test post' ] );

		ElasticPress\Elasticsearch::factory()->refresh_indices();

		$args  = [
			's' => 'teet',
		];
		$query = new \WP_Query( $args );

		// mock the query as main query
		$wp_the_query = $query;
		$wp_query     = $query;

		$this->assertTrue( $query->elasticsearch_success );

		$query = $query->query( $args );

		// Force no results so the suggestion is displayed.
		$wp_query->found_posts = 0;

		$expected = sprintf( '<span class="ep-spell-suggestion">Did you mean: <a href="%s">test</a>?</span>', get_search_link( 'test' ) );
		$this->assertEquals( $expected, ElasticPress\Features::factory()->get_registered_feature( 'did-you-mean' )->get_suggestion() );
	}

	/**
	 * Tests that get_suggestion method returns false if other than WP_Query is passed.
	 *
	 * @group did-you-mean
	 */
	public function test_get_search_suggestion_method_returns_false_if_other_than_wp_query_is_passed() {
		$query = new \stdClass();
		$this->assertFalse( ElasticPress\Features::factory()->get_registered_feature( 'did-you-mean' )->get_suggestion( $query ) );
	}

	/**
	 * Tests that get_suggestion method filter `ep_suggestion_html`.
	 *
	 * @group did-you-mean
	 */
	public function test_get_search_suggestion_method_filter() {
		$this->ep_factory->post->create( [ 'post_content' => 'Test post' ] );

		ElasticPress\Elasticsearch::factory()->refresh_indices();

		$expected_result = '<span class="ep-spell-suggestion">Did you mean: test filter is working ?</span>';
		add_filter(
			'ep_suggestion_html',
			function ( $html, $terms, $query ) use ( $expected_result ) {
				$this->assertEquals( 'test', $terms[0]['text'] );
				$this->assertInstanceOf( '\WP_Query', $query );
				return $expected_result;
			},
			10,
			3
		);

		$query = new \WP_Query(
			[
				's' => 'teet',
			]
		);

		// Force no results so the suggestion is displayed.
		$query->found_posts = 0;

		$this->assertEquals( $expected_result, ElasticPress\Features::factory()->get_registered_feature( 'did-you-mean' )->get_suggestion( $query ) );
	}

	/**
	 * Test Mapping for ES version 7 and above.
	 *
	 * @group did-you-mean
	 */
	public function test_mapping() {
		add_filter(
			'ep_elasticsearch_version',
			function () {
				return '7.0';
			}
		);

		$mapping = ElasticPress\Indexables::factory()->get( 'post' )->generate_mapping();

		$expected_result = [
			'shingle' =>
			[
				'type'     => 'text',
				'analyzer' => 'trigram',
			],
		];
		$this->assertSame( $expected_result, $mapping['mappings']['properties']['post_content']['fields'] );
	}

	/**
	 * Test Mapping for ES version lower than 7.
	 *
	 * @group did-you-mean
	 */
	public function test_mapping_for_es_version_lower_than_seven() {
		add_filter(
			'ep_elasticsearch_version',
			function () {
				return '5.2.0';
			}
		);

		$mapping = ElasticPress\Indexables::factory()->get( 'post' )->generate_mapping();

		$expected_result = [
			'shingle' =>
			[
				'type'     => 'text',
				'analyzer' => 'trigram',
			],
		];
		$this->assertSame( $expected_result, $mapping['mappings']['post']['properties']['post_content']['fields'] );
	}

	/**
	 * Test `ep_search_suggestion_analyzer` filter.
	 *
	 * @group did-you-mean
	 */
	public function test_search_analyzer_filter() {
		$this->ep_factory->post->create( [ 'post_content' => 'Test post' ] );

		ElasticPress\Elasticsearch::factory()->refresh_indices();

		$search_analyzer = [
			'term' => [
				'field' => 'post_content',
			],
		];

		add_filter(
			'ep_search_suggestion_analyzer',
			function () use ( $search_analyzer ) {
				return $search_analyzer;
			}
		);

		add_filter(
			'ep_query_request_args',
			function ( $request_args, $path, $index, $type, $query ) use ( $search_analyzer ) {
				$this->assertEquals( $search_analyzer, $query['suggest']['ep_suggestion'] );
				return $request_args;
			},
			10,
			5
		);

		$query = new \WP_Query(
			[
				's' => 'teet',
			]
		);

		$this->assertTrue( $query->elasticsearch_success );
		$this->assertEquals( 'Test post', $query->posts[0]->post_content );
	}

	/**
	 * Test that function returns the original search term when no results are found.
	 *
	 * @group did-you-mean
	 */
	public function test_get_original_search_term() {
		global $wp_the_query, $wp_query;

		$this->ep_factory->post->create( [ 'post_content' => 'Test post' ] );

		ElasticPress\Elasticsearch::factory()->refresh_indices();

		ElasticPress\Features::factory()->update_feature(
			'did-you-mean',
			[
				'active'          => true,
				'search_behavior' => 'redirect',
			]
		);

		parse_str( 'ep_suggestion_original_term=Original Term', $_GET );

		$query = new \WP_Query(
			[
				's' => 'teet',
			]
		);

		// mock the query as main query
		$wp_the_query = $query;
		$wp_query     = $query;

		$this->assertTrue( $query->elasticsearch_success );

		$html = ElasticPress\Features::factory()->get_registered_feature( 'did-you-mean' )->get_original_search_term();
		$this->assertStringContainsString( '<div class="ep-original-search-term-message">', $html );
		$this->assertStringContainsString( '<span class="result">Showing results for: </span><strong>teet</strong>', $html );
		$this->assertStringContainsString( '<span class="no-result">No results for: </span><strong>Original Term</strong>', $html );
	}

	/**
	 * Test `ep_suggestions` action for main query.
	 *
	 * @group did-you-mean
	 */
	public function test_ep_suggestions_action() {
		global $wp_the_query, $wp_query;

		$this->ep_factory->post->create( [ 'post_content' => 'Test post' ] );

		ElasticPress\Elasticsearch::factory()->refresh_indices();

		$query = new \WP_Query(
			[
				's' => 'teet',
			]
		);

		ElasticPress\Features::factory()->update_feature(
			'did-you-mean',
			[
				'active'          => true,
				'search_behavior' => 'redirect',
			]
		);

		parse_str( 'ep_suggestion_original_term=Original Term', $_GET );

		// mock the query as main query
		$wp_the_query = $query;
		$wp_query     = $query;

		// Force no results so the suggestion is displayed.
		$query->found_posts = 0;

		ob_start();
		do_action( 'ep_suggestions' );
		$output = ob_get_clean();

		$expected = sprintf( '<span class="ep-spell-suggestion">Did you mean: <a href="%s">test</a>?</span>', get_search_link( 'test' ) );
		$this->assertStringContainsString( $expected, $output );
		$this->assertStringContainsString( '<span class="result">Showing results for: </span><strong>teet</strong>', $output );
	}

	/**
	 * Test `ep_suggestions` action for other than main query.
	 *
	 * @group did-you-mean
	 */
	public function test_ep_suggestions_action_other_than_main_query() {
		$this->ep_factory->post->create( [ 'post_content' => 'Test post' ] );

		ElasticPress\Elasticsearch::factory()->refresh_indices();

		$query = new \WP_Query(
			[
				's' => 'teet',
			]
		);

		ElasticPress\Features::factory()->update_feature(
			'did-you-mean',
			[
				'active'          => true,
				'search_behavior' => 'redirect',
			]
		);

		parse_str( 'ep_suggestion_original_term=Original Term', $_GET );

		// Force no results so the suggestion is displayed.
		$query->found_posts = 0;

		ob_start();
		do_action( 'ep_suggestions', $query );
		$output = ob_get_clean();

		$expected = sprintf( '<span class="ep-spell-suggestion">Did you mean: <a href="%s">test</a>?</span>', get_search_link( 'test' ) );
		$this->assertStringContainsString( $expected, $output );
		$this->assertStringContainsString( '<span class="result">Showing results for: </span><strong>teet</strong>', $output );
	}

	/**
	 * Test maybe_sanitize_suggestion method.
	 *
	 * @group did-you-mean
	 */
	public function test_suggestion_removed_from_list_if_score_is_lower_than_threshold() {
		$this->ep_factory->post->create( [ 'post_content' => 'V Neck Tee Shirt' ] );

		ElasticPress\Elasticsearch::factory()->refresh_indices();

		// mock the score.
		add_filter(
			'ep_es_query_results',
			function ( $response ) {
				$response['suggest']['ep_suggestion'][0]['options'][0]['score'] = '3.730e-6';
				return $response;
			}
		);

		// Suggests "v neck tee shirt". Every word of a suggestion must be in a visible post, or the collate drops it.
		$query = new \WP_Query(
			[
				's' => 'vneck tee shirt',
			]
		);

		$this->assertTrue( $query->elasticsearch_success );
		$this->assertEmpty( $query->suggested_terms['options'] );
	}

	/**
	 * Test that `ep_suggestion_minimum_score` filter works.
	 *
	 * @group did-you-mean
	 */
	public function test_ep_suggestion_minimum_score_filter() {
		$this->ep_factory->post->create( [ 'post_content' => 'V Neck Tee Shirt' ] );

		ElasticPress\Elasticsearch::factory()->refresh_indices();

		// Suggests "v neck tee shirt". Every word of a suggestion must be in a visible post, or the collate drops it.
		$query = new \WP_Query(
			[
				's' => 'vneck tee shirt',
			]
		);

		$this->assertTrue( $query->elasticsearch_success );
		$this->assertNotEmpty( $query->suggested_terms['options'] );

		add_filter(
			'ep_suggestion_minimum_score',
			function () {
				return 0.5;
			}
		);

		$query = new \WP_Query(
			[
				's' => 'vneck tee shirt',
			]
		);
		$this->assertTrue( $query->elasticsearch_success );
		$this->assertEmpty( $query->suggested_terms['options'] );
	}

	/**
	 * Test Did You Mean settings schema
	 *
	 * @since 5.0.0
	 * @group did-you-mean
	 */
	public function test_get_settings_schema() {
		$instance        = new \ElasticPress\Feature\DidYouMean\DidYouMean();
		$settings_schema = $instance->get_settings_schema();

		$settings_keys = wp_list_pluck( $settings_schema, 'key' );

		$this->assertSame(
			[ 'active', 'search_behavior' ],
			$settings_keys
		);
	}

	/**
	 * Test that suggestions only come from posts the search can return.
	 *
	 * @group did-you-mean
	 */
	public function test_suggestions_ignore_non_public_posts() {
		add_filter(
			'ep_indexable_post_status',
			function () {
				return [ 'publish', 'draft', 'private' ];
			}
		);

		$this->ep_factory->post->create( [ 'post_content' => 'Quarterly earnings report' ] );
		$this->ep_factory->post->create(
			[
				'post_content' => 'Acquisition of Contoso Labs',
				'post_status'  => 'draft',
			]
		);
		$this->ep_factory->post->create(
			[
				'post_content' => 'Acquisition of Fabrikam Labs',
				'post_status'  => 'private',
			]
		);

		ElasticPress\Elasticsearch::factory()->refresh_indices();

		wp_set_current_user( 0 );

		$query = new \WP_Query( [ 's' => 'acquisition of contosso labs' ] );
		$this->assertTrue( $query->elasticsearch_success );
		$this->assertEmpty( wp_list_pluck( $query->suggested_terms['options'], 'text' ) );

		$query = new \WP_Query( [ 's' => 'acquisition of fabrikamm labs' ] );
		$this->assertTrue( $query->elasticsearch_success );
		$this->assertEmpty( wp_list_pluck( $query->suggested_terms['options'], 'text' ) );

		// Phrases from published posts are still suggested.
		$query = new \WP_Query( [ 's' => 'quarterly earnigs report' ] );
		$this->assertTrue( $query->elasticsearch_success );
		$this->assertSame( 'quarterly earnings report', $query->suggested_terms['options'][0]['text'] );
	}

	/**
	 * Test that a collate set through the ep_search_suggestion_analyzer filter is kept.
	 *
	 * @group did-you-mean
	 */
	public function test_add_suggestion_collate_keeps_custom_collate() {
		$feature = ElasticPress\Features::factory()->get_registered_feature( 'did-you-mean' );
		$collate = [ 'query' => [ 'source' => '{"match_all":{}}' ] ];
		$args    = [
			'post_filter' => [ 'bool' => [ 'filter' => [] ] ],
			'suggest'     => [ 'ep_suggestion' => [ 'phrase' => [ 'collate' => $collate ] ] ],
		];

		$this->assertSame( $args, $feature->add_suggestion_collate( $args ) );

		// Term suggesters do not support collate.
		$args = [
			'post_filter' => [ 'bool' => [ 'filter' => [] ] ],
			'suggest'     => [ 'ep_suggestion' => [ 'term' => [ 'field' => 'post_content' ] ] ],
		];

		$this->assertSame( $args, $feature->add_suggestion_collate( $args ) );
	}

	/**
	 * Test the ep_search_suggestion_collate filter.
	 *
	 * @group did-you-mean
	 */
	public function test_ep_search_suggestion_collate_filter() {
		$feature = ElasticPress\Features::factory()->get_registered_feature( 'did-you-mean' );
		$args    = [
			'post_filter' => [ 'bool' => [ 'filter' => [ [ 'term' => [ 'post_status' => 'publish' ] ] ] ] ],
			'suggest'     => [ 'ep_suggestion' => [ 'phrase' => [ 'field' => 'post_content.shingle' ] ] ],
		];

		$collate = $feature->add_suggestion_collate( $args )['suggest']['ep_suggestion']['phrase']['collate'];
		$this->assertArrayHasKey( 'source', $collate['query'] );
		$this->assertSame( $args['post_filter'], $collate['params']['filter'] );
		$this->assertFalse( $collate['prune'] );

		$filter_args = [];
		$filter      = function ( $collate, $formatted_args ) use ( &$filter_args ) {
			$filter_args      = $formatted_args;
			$collate['prune'] = true;
			return $collate;
		};
		add_filter( 'ep_search_suggestion_collate', $filter, 10, 2 );

		$collate = $feature->add_suggestion_collate( $args )['suggest']['ep_suggestion']['phrase']['collate'];
		$this->assertTrue( $collate['prune'] );
		$this->assertSame( $args, $filter_args );

		remove_filter( 'ep_search_suggestion_collate', $filter, 10 );

		// An empty value removes the collate.
		add_filter( 'ep_search_suggestion_collate', '__return_empty_array' );
		$this->assertSame( $args, $feature->add_suggestion_collate( $args ) );
	}

	/**
	 * Test that Elasticsearch versions older than 5.6 get the template as `inline`.
	 *
	 * @group did-you-mean
	 */
	public function test_add_suggestion_collate_for_es_version_lower_than_5_6() {
		add_filter(
			'ep_elasticsearch_version',
			function () {
				return '5.2.0';
			}
		);

		$feature = ElasticPress\Features::factory()->get_registered_feature( 'did-you-mean' );
		$args    = [
			'post_filter' => [ 'bool' => [ 'filter' => [] ] ],
			'suggest'     => [ 'ep_suggestion' => [ 'phrase' => [ 'field' => 'post_content.shingle' ] ] ],
		];

		$collate = $feature->add_suggestion_collate( $args )['suggest']['ep_suggestion']['phrase']['collate'];
		$this->assertArrayHasKey( 'inline', $collate['query'] );
		$this->assertArrayNotHasKey( 'source', $collate['query'] );
	}

	/**
	 * Test that tags are removed from the suggestions and the rest is escaped.
	 *
	 * @group did-you-mean
	 */
	public function test_suggestions_are_escaped() {
		ElasticPress\Features::factory()->update_feature(
			'did-you-mean',
			[
				'active'          => true,
				'search_behavior' => 'list',
			]
		);
		$feature = ElasticPress\Features::factory()->get_registered_feature( 'did-you-mean' );

		$query                  = new \WP_Query();
		$query->found_posts     = 0;
		$query->suggested_terms = [
			'options' => [
				[ 'text' => '<em>tee</em> shirt & co' ],
				[ 'text' => '<img src=x onerror=alert(1)>' ],
				[ 'text' => '"><script>alert(2)</script>' ],
				[ 'text' => 'a < b' ],
			],
		];

		$html = $feature->get_suggestion( $query );

		$this->assertStringNotContainsString( '<em', $html );
		$this->assertStringNotContainsString( '<img', $html );
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringContainsString( '>tee shirt &amp; co</a>', $html );
		$this->assertStringContainsString( '<li><a href="' . esc_url( get_search_link( '">' ) ) . '">&quot;&gt;</a></li>', $html );
		$this->assertStringContainsString( '>a &lt; b</a>', $html );
		$this->assertSame( 2, substr_count( $html, '<li>' ) );
	}

	/**
	 * Tests that get_suggestion returns false when the current search term already has results.
	 *
	 * @group did-you-mean
	 */
	public function test_get_suggestion_not_shown_when_results_exist() {
		$this->ep_factory->post->create( [ 'post_content' => 'Shirt product' ] );
		$this->ep_factory->post->create( [ 'post_content' => 'Shift product' ] );

		ElasticPress\Elasticsearch::factory()->refresh_indices();

		$query = new \WP_Query(
			[
				's' => 'shirt',
			]
		);

		$this->assertTrue( $query->elasticsearch_success );
		$this->assertGreaterThan( 0, $query->found_posts );
		$this->assertFalse( ElasticPress\Features::factory()->get_registered_feature( 'did-you-mean' )->get_suggestion( $query ) );
	}

	/**
	 * Tests that `ep_suggestion_suppress_when_results_exist` filter can restore the suggestion when results exist.
	 *
	 * @group did-you-mean
	 */
	public function test_get_suggestion_suppress_when_results_exist_filter() {
		$query                        = new \WP_Query(
			[
				's' => 'shirt',
			]
		);
		$query->found_posts           = 1;
		$query->suggested_terms       = [
			'options' => [
				[
					'text' => 'shift',
				],
			],
		];
		$query->query_vars['s']       = 'shirt';
		$query->elasticsearch_success = true;

		// Default behavior: suppressed because the query already has results.
		$this->assertFalse( ElasticPress\Features::factory()->get_registered_feature( 'did-you-mean' )->get_suggestion( $query ) );

		add_filter( 'ep_suggestion_suppress_when_results_exist', '__return_false' );

		$expected = sprintf( '<span class="ep-spell-suggestion">Did you mean: <a href="%s">shift</a>?</span>', get_search_link( 'shift' ) );
		$this->assertEquals( $expected, ElasticPress\Features::factory()->get_registered_feature( 'did-you-mean' )->get_suggestion( $query ) );
	}

	/**
	 * Tests that get_suggestion returns false when the top suggestion matches the original term.
	 *
	 * @group did-you-mean
	 */
	public function test_get_suggestion_not_shown_when_top_suggestion_matches_original_term() {
		$query                        = new \WP_Query(
			[
				's' => 'shirt',
			]
		);
		$query->found_posts           = 0;
		$query->suggested_terms       = [
			'options' => [
				[
					'text' => 'shirt',
				],
			],
		];
		$query->query_vars['s']       = 'shirt';
		$query->elasticsearch_success = true;

		$this->assertFalse( ElasticPress\Features::factory()->get_registered_feature( 'did-you-mean' )->get_suggestion( $query ) );
	}

	/**
	 * Tests that get_suggestion returns false when the top suggestion matches the original term with different casing.
	 *
	 * @group did-you-mean
	 */
	public function test_get_suggestion_not_shown_when_top_suggestion_matches_original_term_case_insensitive() {
		$query                        = new \WP_Query(
			[
				's' => 'shirt',
			]
		);
		$query->found_posts           = 0;
		$query->suggested_terms       = [
			'options' => [
				[
					'text' => 'Shirt',
				],
			],
		];
		$query->query_vars['s']       = 'shirt';
		$query->elasticsearch_success = true;

		$this->assertFalse( ElasticPress\Features::factory()->get_registered_feature( 'did-you-mean' )->get_suggestion( $query ) );
	}
}
