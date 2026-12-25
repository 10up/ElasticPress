<?php
/**
 * Test document feature
 *
 * @package elasticpress
 */

namespace ElasticPressTest;

use ElasticPress;

/**
 * Document test class
 */
class TestAutosuggest extends BaseTestCase {

	/**
	 * Setup each test.
	 *
	 * @since 2.3
	 */
	public function set_up() {
		global $wpdb;
		parent::set_up();
		$wpdb->suppress_errors();

		$admin_id = $this->factory->user->create( array( 'role' => 'administrator' ) );

		wp_set_current_user( $admin_id );

		ElasticPress\Elasticsearch::factory()->delete_all_indices();
		ElasticPress\Indexables::factory()->get( 'post' )->put_mapping();

		ElasticPress\Indexables::factory()->get( 'post' )->sync_manager->reset_sync_queue();

		$this->setup_test_post_type();

		set_current_screen( 'front' );
	}

	/**
	 * Clean up after each test. Reset our mocks
	 *
	 * @since 2.3
	 */
	public function tear_down() {
		parent::tear_down();

		global $hook_suffix;
		$hook_suffix = 'sites.php';

		set_current_screen();

		// make sure no one attached to this
		remove_filter( 'ep_sync_terms_allow_hierarchy', array( $this, 'ep_allow_multiple_level_terms_sync' ), 100 );
		$this->fired_actions = array();
	}

	/**
	 * Get the feature instance
	 */
	protected function get_feature() {
		return ElasticPress\Features::factory()->get_registered_feature( 'autosuggest' );
	}

	/**
	 * Test the class constructor
	 *
	 * @group autosuggest
	 */
	public function test_construct() {
		$instance = new ElasticPress\Feature\Autosuggest\Autosuggest();
		$instance->set_i18n_strings();

		$this->assertEquals( 'autosuggest', $instance->slug );
		$this->assertEquals( 'Autosuggest', $instance->title );
	}

	/**
	 * Test the mapping change in ES 5 method
	 *
	 * @group autosuggest
	 */
	public function test_mapping_es5() {
		$change_es_version = function () {
			return '5.2';
		};

		add_filter( 'ep_elasticsearch_version', $change_es_version );

		$mock = require __DIR__ . '/../../../includes/mappings/post/5-2.php';

		$mapping = $this->get_feature()->mapping( $mock );

		$this->assertArrayHasKey( 'type', $mapping['settings']['analysis']['analyzer']['edge_ngram_analyzer'] );
		$this->assertContains( 'custom', $mapping['settings']['analysis']['analyzer']['edge_ngram_analyzer'] );

		$this->assertArrayHasKey( 'type', $mapping['mappings']['post']['properties']['post_title']['fields']['suggest'] );
		$this->assertArrayHasKey( 'analyzer', $mapping['mappings']['post']['properties']['post_title']['fields']['suggest'] );
		$this->assertArrayHasKey( 'search_analyzer', $mapping['mappings']['post']['properties']['post_title']['fields']['suggest'] );
	}

	/**
	 * Test the mapping change in ES 7 method
	 *
	 * @group autosuggest
	 */
	public function test_mapping_es7() {
		$change_es_version = function () {
			return '7.0';
		};

		add_filter( 'ep_elasticsearch_version', $change_es_version );

		$mock = require __DIR__ . '/../../../includes/mappings/post/7-0.php';

		$mapping = $this->get_feature()->mapping( $mock );

		$this->assertArrayHasKey( 'type', $mapping['settings']['analysis']['analyzer']['edge_ngram_analyzer'] );
		$this->assertContains( 'custom', $mapping['settings']['analysis']['analyzer']['edge_ngram_analyzer'] );

		$this->assertArrayHasKey( 'type', $mapping['mappings']['properties']['post_title']['fields']['suggest'] );
		$this->assertArrayHasKey( 'analyzer', $mapping['mappings']['properties']['post_title']['fields']['suggest'] );
		$this->assertArrayHasKey( 'search_analyzer', $mapping['mappings']['properties']['post_title']['fields']['suggest'] );
	}

	/**
	 * Test the `set_fuzziness` method
	 *
	 * @group autosuggest
	 */
	public function test_set_fuzziness() {
		set_current_screen( 'edit.php' );
		$this->assertequals( 2, $this->get_feature()->set_fuzziness( 2, [], [] ) );
		$this->assertequals( 2, $this->get_feature()->set_fuzziness( 2, [], [ 's' => 'test' ] ) );
		set_current_screen( 'front' );
		$this->assertequals( 'auto', $this->get_feature()->set_fuzziness( 2, [], [ 's' => 'test' ] ) );
	}

	/**
	 * Test the `filter_term_suggest` method
	 *
	 * @group autosuggest
	 */
	public function test_filter_term_suggest() {
		$post_args = [];
		$this->assertEquals( [], $this->get_feature()->filter_term_suggest( $post_args ) );

		$post_args = [
			'terms' => [
				'category' => [
					[
						'name' => 'test-category',
					],
				],
			],
		];

		$result = $this->get_feature()->filter_term_suggest( $post_args );

		$this->assertArrayHasKey( 'term_suggest', $result );
		$this->assertContains( 'test-category', $result['term_suggest'] );
	}

	/**
	 * Test the `enqueue_scripts` method
	 *
	 * @group autosuggest
	 */
	public function test_enqueue_scripts() {
		$this->assertFalse( wp_script_is( 'elasticpress-autosuggest' ) );
		$this->get_feature()->enqueue_scripts();
		$this->assertFalse( wp_script_is( 'elasticpress-autosuggest' ) );

		$filter = function () {
			return [
				'autosuggest' => [
					'endpoint_url' => 'http://example.com',
				],
			];
		};

		add_filter( 'pre_site_option_ep_feature_settings', $filter );
		add_filter( 'pre_option_ep_feature_settings', $filter );

		$this->get_feature()->enqueue_scripts();
		$this->assertTrue( wp_script_is( 'elasticpress-autosuggest' ) );
	}

	/**
	 * Test the `generate_search_query` method
	 *
	 * @group autosuggest
	 */
	public function test_generate_search_query() {
		$query = $this->get_feature()->generate_search_query();

		$this->assertArrayHasKey( 'body', $query );
		$this->assertArrayHasKey( 'placeholder', $query );
		$this->assertContains( 'ep_autosuggest_placeholder', $query );
	}

	/**
	 * Test the filters in the `generate_search_query` method
	 *
	 * @group autosuggest
	 */
	public function test_generate_search_query_filters() {
		/**
		 * Test the `ep_autosuggest_query_placeholder` filter.
		 */
		$test_placeholder_filter = function () {
			return 'lorem-ipsum';
		};

		add_filter( 'ep_autosuggest_query_placeholder', $test_placeholder_filter );

		$query = $this->get_feature()->generate_search_query();
		$this->assertStringContainsString( 'lorem-ipsum', $query['body'] );

		/**
		 * Test the `ep_autosuggest_query_placeholder` filter.
		 */
		$test_post_type_filter = function () {
			return [ 'my-custom-post-type' ];
		};

		add_filter( 'ep_term_suggest_post_type', $test_post_type_filter );

		$query = $this->get_feature()->generate_search_query();
		$this->assertStringContainsString( 'my-custom-post-type', $query['body'] );
		/**
		 * Test the `ep_term_suggest_post_status` filter.
		 */
		$test_post_status_filter = function () {
			return [ 'trash' ];
		};

		add_filter( 'ep_term_suggest_post_status', $test_post_status_filter );

		$query = $this->get_feature()->generate_search_query();
		$this->assertStringContainsString( 'trash', $query['body'] );

		/**
		 * Test the `ep_term_suggest_post_status` filter.
		 */
		$test_args_filter = function ( $args ) {
			$args['posts_per_page'] = 1234;
			return $args;
		};

		add_filter( 'ep_autosuggest_query_args', $test_args_filter );

		$query = $this->get_feature()->generate_search_query();
		$this->assertStringContainsString( '1234', $query['body'] );
	}

	/**
	 * Test the filters in the `return_empty_posts` method
	 *
	 * @group autosuggest
	 */
	public function test_return_empty_posts() {
		$this->assertEmpty( $this->get_feature()->return_empty_posts() );
	}

	/**
	 * Test the filters in the `apply_autosuggest_weighting` method
	 *
	 * @group autosuggest
	 */
	public function test_apply_autosuggest_weighting() {
		$filter = function () {
			return [ 'hello' => 'world' ];
		};

		$this->assertEquals( [], $this->get_feature()->apply_autosuggest_weighting( [] ) );

		add_filter( 'ep_weighting_configuration_for_autosuggest', $filter );

		$this->assertArrayHasKey( 'hello', $this->get_feature()->apply_autosuggest_weighting( [] ) );
		$this->assertContains( 'world', $this->get_feature()->apply_autosuggest_weighting( [] ) );
	}

	/**
	 * Test the filters in the `requirements_status` method
	 *
	 * @group autosuggest
	 */
	public function test_requirements_status() {
		$status = $this->get_feature()->requirements_status();

		$this->assertEquals( 1, $status->get_code() );
		$this->assertEquals( 2, count( $status->get_message() ) );
	}

	/**
	 * Test Autosuggest settings schema
	 *
	 * @since 5.0.0
	 * @group autosuggest
	 */
	public function test_get_settings_schema() {
		$settings_schema = $this->get_feature()->get_settings_schema();

		$settings_keys = wp_list_pluck( $settings_schema, 'key' );

		$this->assertSame(
			[ 'active', 'autosuggest_selector', 'trigger_ga_event', 'enable_admin_autosuggest', 'endpoint_url' ],
			$settings_keys
		);
	}

	/**
	 * Test admin autosuggest setting schema
	 *
	 * @since 5.4.0
	 * @group autosuggest
	 */
	public function test_admin_autosuggest_setting_schema() {
		$settings_schema = $this->get_feature()->get_settings_schema();

		$admin_setting = wp_list_filter( $settings_schema, [ 'key' => 'enable_admin_autosuggest' ] );
		$admin_setting = array_values( $admin_setting );

		$this->assertNotEmpty( $admin_setting );
		$this->assertSame( 'checkbox', $admin_setting[0]['type'] );
		$this->assertSame( '0', $admin_setting[0]['default'] );
	}

	/**
	 * Test whether autosuggest ngram fields apply to the search query when AJAX integration and weighting is enabled.
	 *
	 * @since 5.1.0
	 * @group autosuggest
	 */
	public function test_autosuggest_ngram_fields_for_ajax_request() {
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'ep_ajax_wp_query_integration', '__return_true' );
		add_filter( 'ep_enable_do_weighting', '__return_true' );

		$this->get_feature()->setup();

		$this->ep_factory->post->create(
			array(
				'post_title' => 'search me',
				'post_type'  => 'post',
			)
		);

		ElasticPress\Elasticsearch::factory()->refresh_indices();

		add_filter(
			'ep_query_request_path',
			function ( $path, $index, $type, $query ) {
				$fields = $query['query']['function_score']['query']['bool']['should'][0]['bool']['must'][0]['bool']['should'][1]['multi_match']['fields'];

				$this->assertContains( 'term_suggest^1', $fields );
				$this->assertContains( 'post_title.suggest^1', $fields );
				return $path;
			},
			10,
			4
		);

		$query = new \WP_Query(
			array(
				's'            => 'search me',
				'ep_integrate' => true,
			)
		);

		$this->assertTrue( $query->elasticsearch_success );
		$this->assertEquals( 1, $query->found_posts );
	}

	/**
	 * Test whether autosuggest ngram fields do not apply to the search query when `ep_autosuggest_contexts` is only set to public.
	 *
	 * @since 5.1.0
	 * @group autosuggest
	 */
	public function test_autosuggest_ngram_fields_for_ajax_request_negative() {
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'ep_ajax_wp_query_integration', '__return_true' );
		add_filter( 'ep_enable_do_weighting', '__return_true' );

		$autosuggest_context = function () {
			return [ 'public' ];
		};

		add_filter( 'ep_autosuggest_contexts', $autosuggest_context );

		$this->get_feature()->setup();

		$this->ep_factory->post->create(
			array(
				'post_title' => 'search me',
				'post_type'  => 'post',
			)
		);

		ElasticPress\Elasticsearch::factory()->refresh_indices();

		add_filter(
			'ep_query_request_path',
			function ( $path, $index, $type, $query ) {
				$fields = $query['query']['function_score']['query']['bool']['should'][0]['bool']['must'][0]['bool']['should'][1]['multi_match']['fields'];

				$this->assertNotContains( 'term_suggest^1', $fields );
				$this->assertNotContains( 'post_title.suggest^1', $fields );
				return $path;
			},
			10,
			4
		);

		$query = new \WP_Query(
			array(
				's'            => 'search me',
				'ep_integrate' => true,
			)
		);

		$this->assertTrue( $query->elasticsearch_success );
		$this->assertEquals( 1, $query->found_posts );
	}

	/**
	 * Test whether fuzziness is set to `auto` for AJAX calls.
	 *
	 * @since 5.1.0
	 * @group autosuggest
	 */
	public function test_fuziness_with_type_auto_set_for_ajax_call() {
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'ep_ajax_wp_query_integration', '__return_true' );

		$algorithm = function () {
			return 'default';
		};
		add_filter( 'ep_search_algorithm_version', $algorithm );

		$this->get_feature()->setup();

		$this->ep_factory->post->create(
			array(
				'post_title' => 'search me',
				'post_type'  => 'post',
			)
		);

		ElasticPress\Elasticsearch::factory()->refresh_indices();

		add_filter(
			'ep_query_request_path',
			function ( $path, $index, $type, $query ) {
				$this->assertEquals( 'auto', $query['query']['function_score']['query']['bool']['should'][2]['multi_match']['fuzziness'] );
				return $path;
			},
			10,
			4
		);

		$query = new \WP_Query(
			array(
				's'            => 'search me',
				'ep_integrate' => true,
			)
		);

		$this->assertTrue( $query->elasticsearch_success );
	}

	/**
	 * Test whether fuzziness is not set to `auto` for AJAX calls when `ep_autosuggest_contexts` is only set to public.
	 *
	 * @since 5.1.0
	 * @group autosuggest
	 */
	public function test_fuziness_with_type_auto_set_for_ajax_call_negative() {
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'ep_ajax_wp_query_integration', '__return_true' );

		$algorithm = function () {
			return 'default';
		};
		add_filter( 'ep_search_algorithm_version', $algorithm );

		$autosuggest_context = function () {
			return [ 'public' ];
		};
		add_filter( 'ep_autosuggest_contexts', $autosuggest_context );

		$this->get_feature()->setup();

		$this->ep_factory->post->create(
			array(
				'post_title' => 'search me',
				'post_type'  => 'post',
			)
		);

		ElasticPress\Elasticsearch::factory()->refresh_indices();

		add_filter(
			'ep_query_request_path',
			function ( $path, $index, $type, $query ) {
				$this->assertNotEquals( 'auto', $query['query']['function_score']['query']['bool']['should'][2]['multi_match']['fuzziness'] );
				return $path;
			},
			10,
			4
		);

		$query = new \WP_Query(
			array(
				's'            => 'search me',
				'ep_integrate' => true,
			)
		);

		$this->assertTrue( $query->elasticsearch_success );
	}

	/**
	 * Test the `intercept_remote_request` method throws a warning.
	 *
	 * @group autosuggest
	 * @since 5.3.0
	 *
	 * @expectedIncorrectUsage ElasticPress\Feature\Autosuggest\Autosuggest::intercept_remote_request
	 */
	public function test_intercept_remote_request_method_throws_warning() {
		$this->assertTrue( $this->get_feature()->intercept_remote_request() );
	}

	/**
	 * Test that the endpoint URL sent to the browser does not have credentials.
	 *
	 * @group autosuggest
	 * @since 5.3.7
	 */
	public function test_enqueue_scripts_removes_endpoint_credentials() {
		$filter = function () {
			return [
				'autosuggest' => [
					'endpoint_url' => 'https://user:secret@example.com/autosuggest',
				],
			];
		};

		add_filter( 'pre_site_option_ep_feature_settings', $filter );
		add_filter( 'pre_option_ep_feature_settings', $filter );

		$this->get_feature()->enqueue_scripts();

		$data = wp_scripts()->get_data( 'elasticpress-autosuggest', 'data' );

		$this->assertStringContainsString( '"endpointUrl":"https://example.com/autosuggest"', $data );
		$this->assertStringNotContainsString( 'secret', $data );
	}

	/**
	 * Reset autosuggest script/style registrations between enqueue tests.
	 */
	protected function reset_autosuggest_assets() {
		wp_dequeue_script( 'elasticpress-autosuggest' );
		wp_deregister_script( 'elasticpress-autosuggest' );
		wp_dequeue_style( 'elasticpress-autosuggest' );
		wp_deregister_style( 'elasticpress-autosuggest' );
	}

	/**
	 * Test admin autosuggest is not enqueued by default.
	 *
	 * @since 5.4.0
	 * @group autosuggest
	 */
	public function test_admin_autosuggest_default_off() {
		set_current_screen( 'edit.php' );
		$this->reset_autosuggest_assets();

		$this->get_feature()->enqueue_admin_scripts();

		$this->assertFalse( wp_script_is( 'elasticpress-autosuggest' ) );
		$this->assertFalse( wp_style_is( 'elasticpress-autosuggest' ) );
	}

	/**
	 * Test admin autosuggest enqueue respects the setting and endpoint.
	 *
	 * @since 5.4.0
	 * @group autosuggest
	 */
	public function test_admin_autosuggest_enqueue_respects_setting() {
		set_current_screen( 'edit.php' );
		$this->reset_autosuggest_assets();

		$filter = function () {
			return [
				'autosuggest' => [
					'endpoint_url'             => 'http://example.com',
					'enable_admin_autosuggest' => '1',
				],
			];
		};

		add_filter( 'pre_site_option_ep_feature_settings', $filter );
		add_filter( 'pre_option_ep_feature_settings', $filter );

		$this->get_feature()->enqueue_admin_scripts();

		$this->assertTrue( wp_script_is( 'elasticpress-autosuggest' ) );
		$this->assertTrue( wp_style_is( 'elasticpress-autosuggest' ) );
	}

	/**
	 * Test admin autosuggest enqueue without endpoint does not load assets.
	 *
	 * @since 5.4.0
	 * @group autosuggest
	 */
	public function test_admin_autosuggest_enqueue_without_endpoint() {
		set_current_screen( 'edit.php' );
		$this->reset_autosuggest_assets();

		$filter = function () {
			return [
				'autosuggest' => [
					'enable_admin_autosuggest' => '1',
				],
			];
		};

		add_filter( 'pre_site_option_ep_feature_settings', $filter );
		add_filter( 'pre_option_ep_feature_settings', $filter );

		$this->get_feature()->enqueue_admin_scripts();

		$this->assertFalse( wp_script_is( 'elasticpress-autosuggest' ) );
		$this->assertFalse( wp_style_is( 'elasticpress-autosuggest' ) );
	}

	/**
	 * Test admin autosuggest enqueue respects capability.
	 *
	 * @since 5.4.0
	 * @group autosuggest
	 */
	public function test_admin_autosuggest_enqueue_respects_capability() {
		set_current_screen( 'edit.php' );
		$this->reset_autosuggest_assets();

		$subscriber_id = $this->factory->user->create( [ 'role' => 'subscriber' ] );
		wp_set_current_user( $subscriber_id );

		$filter = function () {
			return [
				'autosuggest' => [
					'endpoint_url'             => 'http://example.com',
					'enable_admin_autosuggest' => '1',
				],
			];
		};

		add_filter( 'pre_site_option_ep_feature_settings', $filter );
		add_filter( 'pre_option_ep_feature_settings', $filter );

		$this->get_feature()->enqueue_admin_scripts();

		$this->assertFalse( wp_script_is( 'elasticpress-autosuggest' ) );
		$this->assertFalse( wp_style_is( 'elasticpress-autosuggest' ) );
	}

	/**
	 * Test the admin query template integration override.
	 *
	 * @since 5.4.0
	 * @group autosuggest
	 */
	public function test_is_integrated_request_for_admin_template() {
		$feature = $this->get_feature();

		$this->assertTrue( $feature->is_integrated_request_for_admin_template( false, 'search' ) );
		$this->assertTrue( $feature->is_integrated_request_for_admin_template( false, 'autosuggest' ) );
		$this->assertFalse( $feature->is_integrated_request_for_admin_template( false, 'some_other_context' ) );
		$this->assertTrue( $feature->is_integrated_request_for_admin_template( true, 'some_other_context' ) );
	}

	/**
	 * Test the admin search query template.
	 *
	 * @since 5.4.0
	 * @group autosuggest
	 */
	public function test_generate_admin_search_query() {
		$feature = $this->get_feature();
		$query   = $feature->generate_admin_search_query();

		$this->assertArrayHasKey( 'body', $query );
		$this->assertArrayHasKey( 'placeholder', $query );
		$this->assertContains( 'ep_autosuggest_placeholder', $query );
	}
}
