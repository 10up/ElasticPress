<?php
/**
 * Test Elasticsearch methods
 *
 * @package elasticpress
 */

namespace ElasticPressTest;

use ElasticPress;
use ElasticPress\Utils;

/**
 * Elasticsearch test class
 */
class TestElasticsearch extends BaseTestCase {
	/**
	 * Cluster status
	 *
	 * Test cluster status.
	 *
	 * @since 0.1.0
	 * @group elasticsearch
	 */
	public function test_get_cluster_status() {

		$status_indexed = ElasticPress\Elasticsearch::factory()->get_cluster_status();

		ElasticPress\Elasticsearch::factory()->delete_all_indices();

		$status_unindexed = ElasticPress\Elasticsearch::factory()->get_cluster_status();

		$this->set_up();

		if ( is_array( $status_indexed ) ) {

			$this->assertTrue( $status_indexed['status'] );

		} else {

			$this->assertTrue( isset( $status_indexed->cluster_name ) );

		}

		if ( is_array( $status_unindexed ) ) {

			$this->assertTrue( $status_unindexed['status'] );

		} else {

			$this->assertTrue( isset( $status_unindexed->cluster_name ) );

		}
	}

	/**
	 * Test get documents
	 *
	 * @since 3.6.0
	 * @group elasticsearch
	 */
	public function test_get_documents() {

		$post_ids   = array();
		$post_ids[] = $this->ep_factory->post->create();
		$post_ids[] = $this->ep_factory->post->create();

		ElasticPress\Elasticsearch::factory()->refresh_indices();

		$index_name = ElasticPress\Indexables::factory()->get( 'post' )->get_index_name();

		$documents = ElasticPress\Elasticsearch::factory()->get_documents( $index_name, 'post', $post_ids );

		$this->assertIsArray( $documents );
		$this->assertEquals( 2, count( $documents ) );
		$this->assertArrayHasKey( $post_ids[0], $documents );
		$this->assertArrayHasKey( $post_ids[1], $documents );

		$post_ids[] = 99999999; // Adding an id that doesn't exist

		$documents = ElasticPress\Elasticsearch::factory()->get_documents( $index_name, 'post', $post_ids );

		$this->assertIsArray( $documents );
		$this->assertEquals( 2, count( $documents ) );
		$this->assertArrayHasKey( $post_ids[0], $documents );
		$this->assertArrayHasKey( $post_ids[1], $documents );

		// Trying to get a document that doesn't exist
		$documents = ElasticPress\Elasticsearch::factory()->get_documents( $index_name, 'post', [ 99999999 ] );

		$this->assertIsArray( $documents );
		$this->assertEmpty( $documents );

		$documents = ElasticPress\Elasticsearch::factory()->get_documents( $index_name, 'post', [] );

		$this->assertIsArray( $documents );
		$this->assertEmpty( $documents );
	}

	/**
	 * Test get documents returning only some source fields
	 *
	 * @since 5.3.6
	 * @group elasticsearch
	 */
	public function test_get_documents_source_includes() {
		$post_ids = [
			$this->ep_factory->post->create( [ 'post_title' => 'First title' ] ),
			$this->ep_factory->post->create( [ 'post_title' => 'Second title' ] ),
		];

		ElasticPress\Elasticsearch::factory()->refresh_indices();

		$index_name = ElasticPress\Indexables::factory()->get( 'post' )->get_index_name();

		$documents = ElasticPress\Elasticsearch::factory()->get_documents( $index_name, 'post', $post_ids, [ 'post_title', 'post_id' ] );

		$this->assertCount( 2, $documents );
		$this->assertSame(
			[
				'post_id'    => $post_ids[0],
				'post_title' => 'First title',
			],
			$this->sort_keys( $documents[ $post_ids[0] ] )
		);
		$this->assertSame(
			[
				'post_id'    => $post_ids[1],
				'post_title' => 'Second title',
			],
			$this->sort_keys( $documents[ $post_ids[1] ] )
		);

		// No fields means the whole source, as before.
		$documents = ElasticPress\Elasticsearch::factory()->get_documents( $index_name, 'post', $post_ids, [] );

		$this->assertArrayHasKey( 'post_content', $documents[ $post_ids[0] ] );
		$this->assertArrayHasKey( 'post_date', $documents[ $post_ids[0] ] );
	}

	/**
	 * Test that get documents sends the source fields in the request path, after the path filter
	 *
	 * @since 5.3.6
	 * @group elasticsearch
	 */
	public function test_get_documents_source_includes_request_path() {
		$filtered_paths = [];
		$urls           = [];

		add_filter(
			'ep_index_post_request_path',
			function ( $path ) use ( &$filtered_paths ) {
				$filtered_paths[] = $path;
				return $path;
			}
		);
		add_filter(
			'ep_pre_request_url',
			function ( $url ) use ( &$urls ) {
				$urls[] = $url;
				return $url;
			}
		);

		$index_name = ElasticPress\Indexables::factory()->get( 'post' )->get_index_name();
		ElasticPress\Elasticsearch::factory()->get_documents( $index_name, 'post', [ 1 ], [ 'post_title', 'chunks.vector' ] );

		$this->assertCount( 1, $filtered_paths );
		$this->assertStringEndsWith( '/_mget', $filtered_paths[0] );
		$this->assertCount( 1, $urls );
		$this->assertStringEndsWith( '/_mget?_source_includes=post_title,chunks.vector', $urls[0] );
	}

	/**
	 * Sort an array by key, for order-independent comparisons.
	 *
	 * @param array $data Array to sort.
	 * @return array
	 */
	protected function sort_keys( array $data ): array {
		ksort( $data );
		return $data;
	}

	/**
	 * Test update_index_settings
	 *
	 * @since 4.4.0
	 * @group elasticsearch
	 */
	public function test_update_index_settings() {
		$index_name = 'lorem-ipsum';
		$settings   = [ 'test' ];

		add_action(
			'ep_update_index_settings',
			function ( $index_name, $settings ) {
				$this->assertSame( $index_name, 'lorem-ipsum' );
				$this->assertSame( $settings, [ 'test' ] );
			},
			10,
			2
		);

		ElasticPress\Elasticsearch::factory()->update_index_settings( $index_name, $settings );

		$this->assertSame( 1, did_action( 'ep_update_index_settings' ) );

		$this->markTestIncomplete( 'This test should also test the index settings update.' );
	}

	/**
	 * Test the `get_index_settings` method
	 *
	 * @since 4.7.0
	 * @group elasticsearch
	 */
	public function test_get_index_settings() {
		$index_name            = 'test-index';
		$cache_key             = 'ep_index_settings_' . $index_name;
		$transient_filter_name = defined( 'EP_IS_NETWORK' ) && EP_IS_NETWORK ?
			'pre_site_transient_' . $cache_key :
			'pre_transient_' . $cache_key;

		$wrong_settings = [
			'response' => [ 'code' => 500 ],
		];

		$test_settings  = [
			$index_name => [
				'settings' => [
					'index.mapping.total_fields.limit' => 123,
				],
			],
		];
		$right_settings = [
			'response' => [ 'code' => 200 ],
			'body'     => wp_json_encode( $test_settings ),
		];

		$elasticsearch_mock = $this->getMockBuilder( \ElasticPress\Elasticsearch::class )
			->setMethods( [ 'remote_request' ] )
			->getMock();

		/**
		 * We call get_index_settings 4 times:
		 * 1. Fake cache, so remote_request is not called
		 * 2. Fake cache but force refresh, so remote_request is called
		 * 3. remote_request returns a WP_Error
		 * 4. remote_request returns a settings array that does not match what we expect
		 * 5. remote_request returns what we expect
		 */
		$elasticsearch_mock->expects( $this->exactly( 4 ) )
			->method( 'remote_request' )
			->willReturnOnConsecutiveCalls(
				new \WP_Error(),
				new \WP_Error(),
				$wrong_settings,
				$right_settings
			);

		/**
		 * Test when cached
		 */
		$set_cached_value = function () {
			return 'cached';
		};
		add_filter( $transient_filter_name, $set_cached_value );
		$settings = $elasticsearch_mock->get_index_settings( $index_name );
		$this->assertSame( 'cached', $settings );

		/**
		 * Test cached but force-refresh (so cache is not used)
		 */
		$settings = $elasticsearch_mock->get_index_settings( $index_name, force_refresh: true );
		$this->assertInstanceOf( 'WP_Error', $settings );
		Utils\delete_transient( $cache_key );

		remove_filter( $transient_filter_name, $set_cached_value );

		/**
		 * Test when the request errors out
		 */
		$settings = $elasticsearch_mock->get_index_settings( $index_name );
		$this->assertInstanceOf( 'WP_Error', $settings );
		Utils\delete_transient( $cache_key );

		/**
		 * Test when the request returns something we do not expect
		 */
		$settings = $elasticsearch_mock->get_index_settings( $index_name );
		$this->assertInstanceOf( 'WP_Error', $settings );
		$this->assertSame( 500, $settings->get_error_data()['response']['code'] );
		Utils\delete_transient( $cache_key );

		/**
		 * Test when the request returns something we do expect
		 */
		$settings = $elasticsearch_mock->get_index_settings( $index_name );
		$this->assertSame( $test_settings, $settings );
		$this->assertSame( $test_settings, Utils\get_transient( $cache_key ) );
		Utils\delete_transient( $cache_key );
	}

	/**
	 * Test the `get_index_setting` method
	 *
	 * @since 4.7.0
	 * @group elasticsearch
	 */
	public function test_get_index_setting() {
		$index_name = 'test-index';

		$elasticsearch_mock = $this->getMockBuilder( \ElasticPress\Elasticsearch::class )
			->setMethods( [ 'get_index_settings' ] )
			->getMock();
		$elasticsearch_mock->expects( $this->exactly( 3 ) )
			->method( 'get_index_settings' )
			->willReturnOnConsecutiveCalls(
				new \WP_Error(),
				[ $index_name => [] ],
				[
					$index_name => [
						'settings' => [ 'test_setting' => 1 ],
					],
				]
			);

		// WP_Error
		$this->assertNull( $elasticsearch_mock->get_index_setting( $index_name, 'test_setting' ) );
		// Empty settings array
		$this->assertNull( $elasticsearch_mock->get_index_setting( $index_name, 'test_setting' ) );
		// Correct value
		$this->assertSame( 1, $elasticsearch_mock->get_index_setting( $index_name, 'test_setting' ) );
	}

	/**
	 * Test the `get_index_total_fields_limit` method
	 *
	 * @since 4.7.0
	 * @group elasticsearch
	 */
	public function test_get_index_total_fields_limit() {
		$index_name = 'test-index';

		$elasticsearch_mock = $this->getMockBuilder( \ElasticPress\Elasticsearch::class )
			->setMethods( [ 'get_index_setting' ] )
			->getMock();
		$elasticsearch_mock->expects( $this->exactly( 1 ) )
			->method( 'get_index_setting' )
			->willReturn( 1 );

		$this->assertSame( 1, $elasticsearch_mock->get_index_total_fields_limit( $index_name ) );
	}

	/**
	 * Test the format_request_headers method
	 *
	 * @since 4.5.0
	 * @group elasticsearch
	 */
	public function test_format_request_headers() {
		/**
		 * Test the default behavior
		 */
		$default_headers = ElasticPress\Elasticsearch::factory()->format_request_headers();

		$this->assertCount( 2, $default_headers );
		$this->assertSame( 'application/json', $default_headers['Content-Type'] );
		$this->assertNotEmpty( $default_headers['X-ElasticPress-Request-ID'] );

		/**
		 * Test the addition of `X-ElasticPress-API-Key` if `EP_API_KEY` is defined
		 */
		define( 'EP_API_KEY', 'custom_key' );
		$new_headers = ElasticPress\Elasticsearch::factory()->format_request_headers();

		$this->assertCount( 3, $new_headers );
		$this->assertSame( 'custom_key', $new_headers['X-ElasticPress-API-Key'] );

		/**
		 * Test the addition of `Authorization` if `ES_SHIELD` is defined
		 */
		define( 'ES_SHIELD', 'custom_shield' );
		$new_headers = ElasticPress\Elasticsearch::factory()->format_request_headers();

		$this->assertCount( 4, $new_headers );
		$this->assertSame( 'Basic ' . base64_encode( 'custom_shield' ), $new_headers['Authorization'] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode

		/**
		 * Test if an empty request ID removes `X-ElasticPress-Request-ID`
		 */
		add_filter( 'ep_request_id', '__return_empty_string' );
		$new_headers = ElasticPress\Elasticsearch::factory()->format_request_headers();
		$this->assertArrayNotHasKey( 'X-ElasticPress-Request-ID', $new_headers );

		/**
		 * Test the `ep_format_request_headers` filter
		 */
		$change_headers = function ( $headers ) {
			$headers['X-Custom'] = 'totally custom';
			return $headers;
		};
		add_filter( 'ep_format_request_headers', $change_headers );
		$new_headers = ElasticPress\Elasticsearch::factory()->format_request_headers();

		$this->assertCount( 4, $new_headers ); // 3 old + 1 new
		$this->assertSame( 'totally custom', $new_headers['X-Custom'] );
	}

	/**
	 * Test the get_indices_comparison method
	 *
	 * @since 4.6.0
	 * @group elasticsearch
	 */
	public function test_get_indices_comparison() {
		ElasticPress\Features::factory()->activate_feature( 'terms' );
		ElasticPress\Features::factory()->setup_features();

		$post_indexable = ElasticPress\Indexables::factory()->get( 'post' );
		$term_indexable = ElasticPress\Indexables::factory()->get( 'term' );

		$post_indexable->put_mapping();
		$term_indexable->put_mapping();

		/**
		 * All indices are present
		 */
		$expected = [
			'missing_indices' => [],
			'present_indices' => [
				$post_indexable->get_index_name(),
				$term_indexable->get_index_name(),
			],
		];
		$this->assertEqualsCanonicalizing( $expected, \ElasticPress\Elasticsearch::factory()->get_indices_comparison() );

		/**
		 * One missing index
		 */
		$term_indexable->delete_index();

		$expected = [
			'missing_indices' => [
				$term_indexable->get_index_name(),
			],
			'present_indices' => [
				$post_indexable->get_index_name(),
			],
		];
		$this->assertEqualsCanonicalizing( $expected, \ElasticPress\Elasticsearch::factory()->get_indices_comparison() );

		/**
		 * All indices are missing
		 */
		ElasticPress\Elasticsearch::factory()->delete_all_indices();

		$expected = [
			'missing_indices' => [
				$post_indexable->get_index_name(),
				$term_indexable->get_index_name(),
			],
			'present_indices' => [],
		];
		$this->assertEqualsCanonicalizing( $expected, \ElasticPress\Elasticsearch::factory()->get_indices_comparison() );
	}

	/**
	 * Test the ep_disable_query_logging filter
	 *
	 * @since 5.1.4
	 * @group elasticsearch
	 */
	public function test_ep_disable_query_logging_filter() {
		$elasticsearch = new \ElasticPress\Elasticsearch();

		$reflection = new \ReflectionClass( $elasticsearch );
		$property   = $reflection->getProperty( 'queries' );
		$property->setAccessible( true );
		$method = $reflection->getMethod( 'add_query_log' );
		$method->setAccessible( true );

		$example_query = [ 'example_query' ];

		add_filter( 'ep_disable_query_logging', '__return_true' );

		$method->invokeArgs( $elasticsearch, [ $example_query ] );
		$this->assertEmpty( $property->getValue( $elasticsearch ) );

		remove_filter( 'ep_disable_query_logging', '__return_true' );

		$method->invokeArgs( $elasticsearch, [ $example_query ] );

		$queries = $property->getValue( $elasticsearch );
		$this->assertCount( 1, $queries );
		$this->assertSame( $example_query, $queries[0] );
	}

	/**
	 * Test the `ep_remote_request` action
	 *
	 * @since 5.2.0
	 * @group elasticsearch
	 */
	public function test_ep_remote_request_action() {
		$elasticsearch = new \ElasticPress\Elasticsearch();

		// Make sure we don't fire any real request
		add_filter( 'ep_do_intercept_request', '__return_empty_array' );

		$callback = function ( $query, $type ) {
			$this->assertIsArray( $query );
			$this->assertSame( 'example_type', $type );
		};
		add_action( 'ep_remote_request', $callback, 10, 2 );

		// It starts with 1, likely because of some previous tests.
		$initial_count = did_action( 'ep_remote_request' );

		$elasticsearch->remote_request( '', [], [], 'example_type' );
		$this->assertSame( $initial_count + 1, did_action( 'ep_remote_request' ) );

		// Make sure we execute the action even on non-blocking requests
		$callback = function ( $query ) {
			$this->assertFalse( $query['args']['blocking'] );
		};
		add_action( 'ep_remote_request', $callback, 10, 2 );
		$elasticsearch->remote_request( '', [ 'blocking' => false ], [], 'example_type' );
		$this->assertSame( $initial_count + 2, did_action( 'ep_remote_request' ) );
	}

	/**
	 * Test that remote_request() keeps every query parameter of the path
	 *
	 * @since 5.3.7
	 * @group elasticsearch
	 */
	public function test_remote_request_keeps_all_query_params() {
		$urls = [];
		add_filter(
			'ep_pre_request_url',
			function ( $url ) use ( &$urls ) {
				$urls[] = $url;
				return $url;
			}
		);

		$response = ElasticPress\Elasticsearch::factory()->remote_request( '_cat/health?format=json&h=status' );

		$this->assertCount( 1, $urls );
		$this->assertStringEndsWith( '/_cat/health?format=json&h=status', $urls[0] );

		$health = json_decode( wp_remote_retrieve_body( $response ), true );
		$this->assertSame( [ 'status' ], array_keys( $health[0] ) );
	}

	/**
	 * Test the ep_get_query_log filter
	 *
	 * @since 5.3.0
	 * @group elasticsearch
	 */
	public function test_ep_get_query_log_filter() {
		$elasticsearch = new \ElasticPress\Elasticsearch();

		$reflection = new \ReflectionClass( $elasticsearch );
		$property   = $reflection->getProperty( 'queries' );

		$original_query = [ 'query' => 'query' ];
		$new_query      = [ 'query' => 'new query' ];

		$property->setValue( $elasticsearch, $original_query );

		$this->assertSame( $original_query, $elasticsearch->get_query_log() );

		$add_query = function ( $query ) use ( $new_query, $original_query ) {
			$this->assertSame( $original_query, $query );
			return $new_query;
		};
		add_filter( 'ep_get_query_log', $add_query );

		$this->assertSame( $new_query, $elasticsearch->get_query_log() );

		remove_filter( 'ep_get_query_log', $add_query );
	}

	/**
	 * Test get_total_hits_from_query() with and without `hits.total`
	 *
	 * @since 5.3.6
	 * @group elasticsearch
	 */
	public function test_get_total_hits_from_query() {
		$elasticsearch = new \ElasticPress\Elasticsearch();

		$this->assertSame( 0, $elasticsearch->get_total_hits_from_query( [] ) );
		$this->assertSame( 0, $elasticsearch->get_total_hits_from_query( [ 'hits' => [ 'total' => 0 ] ] ) );
		$this->assertSame(
			25,
			$elasticsearch->get_total_hits_from_query(
				[
					'hits' => [
						'total' => 25,
						'hits'  => [ [], [] ],
					],
				]
			)
		);
	}

	/**
	 * Test get_total_hits_from_query() when `track_total_hits` is false and `hits.total` is omitted
	 *
	 * @since 5.3.6
	 * @group elasticsearch
	 */
	public function test_get_total_hits_from_query_without_total() {
		$elasticsearch = new \ElasticPress\Elasticsearch();

		$response = [
			'hits' => [
				'max_score' => 1.0,
				'hits'      => [ [ '_id' => '1' ], [ '_id' => '2' ] ],
			],
		];

		$this->assertSame( 0, $elasticsearch->get_total_hits_from_query( $response ) );
	}

	/**
	 * Test delete_by_query
	 *
	 * @since 5.3.7
	 * @group elasticsearch
	 */
	public function test_delete_by_query() {
		$indexable = \ElasticPress\Indexables::factory()->get( 'post' );

		$keep_id   = $this->ep_factory->post->create( [ 'post_title' => 'keep me' ] );
		$delete_id = $this->ep_factory->post->create( [ 'post_title' => 'delete me' ] );
		\ElasticPress\Elasticsearch::factory()->refresh_indices();

		$response = \ElasticPress\Elasticsearch::factory()->delete_by_query(
			$indexable->get_index_name(),
			[ 'term' => [ 'post_id' => $delete_id ] ]
		);
		\ElasticPress\Elasticsearch::factory()->refresh_indices();

		$this->assertSame( 1, $response['deleted'] );
		$this->assertFalse( $indexable->get( $delete_id ) );
		$this->assertNotEmpty( $indexable->get( $keep_id ) );

		// In the background, the response has the task ID.
		$response = \ElasticPress\Elasticsearch::factory()->delete_by_query(
			$indexable->get_index_name(),
			[ 'term' => [ 'post_id' => $keep_id ] ],
			false
		);
		$this->assertArrayHasKey( 'task', $response );

		// Failed requests return an error with the status code.
		$response = \ElasticPress\Elasticsearch::factory()->delete_by_query( 'ep-index-that-does-not-exist', [ 'match_all' => (object) [] ] );
		$this->assertWPError( $response );
		$this->assertSame( 404, $response->get_error_data()['status'] );
	}

	/**
	 * Test update_by_query
	 *
	 * @since 5.3.7
	 * @group elasticsearch
	 */
	public function test_update_by_query() {
		$indexable = \ElasticPress\Indexables::factory()->get( 'post' );

		$keep_id   = $this->ep_factory->post->create( [ 'post_title' => 'keep me' ] );
		$update_id = $this->ep_factory->post->create( [ 'post_title' => 'update me' ] );
		\ElasticPress\Elasticsearch::factory()->refresh_indices();

		$script = [
			'source' => 'ctx._source.post_title = params.title',
			'lang'   => 'painless',
			'params' => [ 'title' => 'updated' ],
		];

		$response = \ElasticPress\Elasticsearch::factory()->update_by_query(
			$indexable->get_index_name(),
			[ 'term' => [ 'post_id' => $update_id ] ],
			$script
		);
		\ElasticPress\Elasticsearch::factory()->refresh_indices();

		$this->assertSame( 1, $response['updated'] );
		$this->assertSame( 'updated', $indexable->get( $update_id )['post_title'] );
		$this->assertSame( 'keep me', $indexable->get( $keep_id )['post_title'] );

		// In the background, the response has the task ID.
		$response = \ElasticPress\Elasticsearch::factory()->update_by_query(
			$indexable->get_index_name(),
			[ 'term' => [ 'post_id' => $keep_id ] ],
			$script,
			false
		);
		$this->assertArrayHasKey( 'task', $response );

		// Failed requests return an error with the status code.
		$response = \ElasticPress\Elasticsearch::factory()->update_by_query( 'ep-index-that-does-not-exist', [ 'match_all' => (object) [] ], $script );
		$this->assertWPError( $response );
		$this->assertSame( 404, $response->get_error_data()['status'] );
	}

	/**
	 * Test that update_by_query sends the script as `inline` to Elasticsearch versions before 5.6
	 *
	 * @since 5.3.7
	 * @group elasticsearch
	 */
	public function test_update_by_query_inline_script_on_old_versions() {
		$bodies = [];
		add_filter(
			'pre_http_request',
			function ( $response, $args, $url ) use ( &$bodies ) {
				if ( false === strpos( $url, '_update_by_query' ) ) {
					return $response;
				}

				$bodies[] = json_decode( $args['body'], true );

				return [
					'headers'  => [],
					'body'     => '{}',
					'response' => [
						'code'    => 200,
						'message' => 'OK',
					],
					'cookies'  => [],
				];
			},
			10,
			3
		);

		$script = [ 'source' => 'ctx.op = "noop"' ];

		\ElasticPress\Elasticsearch::factory()->update_by_query( 'test-index', [ 'match_all' => (object) [] ], $script );

		$set_version = function () {
			return '5.2.2';
		};
		add_filter( 'ep_elasticsearch_version', $set_version );
		\ElasticPress\Elasticsearch::factory()->update_by_query( 'test-index', [ 'match_all' => (object) [] ], $script );
		remove_filter( 'ep_elasticsearch_version', $set_version );

		$this->assertSame( [ 'source' => 'ctx.op = "noop"' ], $bodies[0]['script'] );
		$this->assertSame( [ 'inline' => 'ctx.op = "noop"' ], $bodies[1]['script'] );
	}
}
