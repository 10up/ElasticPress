<?php
/**
 * Test the Status Report
 *
 * @since 4.4.0
 * @package elasticpress
 */

namespace ElasticPressTest;

use ElasticPress\Screen\StatusReport;
use WP_Ajax_UnitTestCase;
use ElasticPress\Utils;

/**
 * Test the Status Report class
 */
class TestStatusReport extends WP_Ajax_UnitTestCase {
	use UserHelpers;

	/**
	 * Test the default behavior of the get_reports method
	 *
	 * @group status-report
	 */
	public function test_get_reports() {
		$status_report = new StatusReport();

		$reports = $status_report->get_reports();
		$this->assertSame(
			[ 'failed-queries', 'wordpress', 'indexable', 'elasticpress', 'indices', 'last-sync', 'features' ],
			array_keys( $reports )
		);
	}

	/**
	 * Test the `ep_status_report_reports` filter in the get_reports method
	 *
	 * @group status-report
	 */
	public function test_get_reports_filter() {
		$status_report = new StatusReport();

		$add_filter = function ( $reports ) {
			$reports['custom'] = new \stdClass();
			return $reports;
		};
		add_filter( 'ep_status_report_reports', $add_filter );

		$reports = $status_report->get_reports();
		$this->assertSame(
			[ 'failed-queries', 'wordpress', 'indexable', 'elasticpress', 'indices', 'last-sync', 'features', 'custom' ],
			array_keys( $reports )
		);
	}

	/**
	 * Test skipping tests in the get_reports method via GET parameter
	 *
	 * @group status-report
	 */
	public function test_get_reports_skipped() {
		$status_report = new StatusReport();

		parse_str( 'ep-skip-reports[]=wordpress&ep-skip-reports[]=indexable', $_GET ); // phpcs:ignore WordPress.WP.CapitalPDangit.MisspelledInText

		$reports = $status_report->get_reports();
		$this->assertSame(
			[ 'failed-queries', 'elasticpress', 'indices', 'last-sync', 'features' ],
			array_keys( $reports )
		);
	}

	/**
	 * Tests the WordPress report.
	 *
	 * @group status-report
	 * @since 4.5.1
	 */
	public function test_wordpress_report() {
		global $wp_version;

		$report = new \ElasticPress\StatusReport\WordPress();

		$expected_result = array(
			array(
				'title'  => 'WordPress Environment',
				'fields' => array(
					'wp_version'   => array(
						'label' => 'WordPress Version',
						'value' => $wp_version,
					),
					'home_url'     => array(
						'label' => 'Home URL',
						'value' => get_home_url(),
					),
					'site_url'     => array(
						'label' => 'Site URL',
						'value' => get_site_url(),
					),
					'is_multisite' => array(
						'label' => 'Multisite',
						'value' => is_multisite(),
					),
					'theme'        => array(
						'label' => 'Theme',
						'value' => sprintf( '%s (%s)', wp_get_theme()->get( 'Name' ), wp_get_theme()->get( 'Version' ) ),
					),
					'plugins'      => array(
						'label' => 'Active Plugins',
						'value' => '',
					),
					'revisions'    => array(
						'label' => 'Revisions allowed',
						'value' => WP_POST_REVISIONS === true ? 'all' : (int) WP_POST_REVISIONS,
					),
				),
			),
			array(
				'title'  => 'Server Environment',
				'fields' => array(
					'php_version'  => array(
						'label' => 'PHP Version',
						'value' => phpversion(),
					),
					'memory_limit' => array(
						'label' => 'Memory Limit',
						'value' => WP_MEMORY_LIMIT,
					),
					'timeout'      => array(
						'label' => 'Maximum Execution Time',
						'value' => (int) ini_get( 'max_execution_time' ),
					),
				),
			),
		);

		$this->assertSame( $expected_result, $report->get_groups() );
		$this->assertEquals( 'WordPress', $report->get_title() );
	}

	/**
	 * Tests the Last Sync report.
	 *
	 * @group status-report
	 * @since 4.5.1
	 */
	public function test_last_sync_report() {
		$report = new \ElasticPress\StatusReport\LastSync();

		// Test when no last sync information is available
		$this->assertEmpty( $report->get_groups() );

		$start_time    = microtime( true );
		$end_date_time = date_create( 'now', wp_timezone() );

		$last_index                    = [];
		$last_index['end_date_time']   = $end_date_time->format( DATE_ATOM );
		$last_index['start_date_time'] = wp_date( DATE_ATOM, (int) $start_time );
		$last_index['end_time_gmt']    = time();
		$last_index['total_time']      = microtime( true ) - $start_time;
		$last_index['method']          = 'cli';
		$last_index['is_full_sync']    = 'Yes';
		Utils\update_option( 'ep_sync_history', [ $last_index ] );

		$expected_result = array(
			array(
				'title'  => wp_date( 'Y/m/d g:i:s a', strtotime( $last_index['start_date_time'] ) ),
				'fields' => array(
					'method'          => array(
						'label' => 'Method',
						'value' => 'WP-CLI',
					),
					'is_full_sync'    => array(
						'label' => 'Full Sync',
						'value' => $last_index['is_full_sync'],
					),
					'start_date_time' => array(
						'label' => 'Start Date Time',
						'value' => wp_date( 'Y/m/d g:i:s a', strtotime( $last_index['start_date_time'] ) ),
					),
					'end_date_time'   => array(
						'label' => 'End Date Time',
						'value' => wp_date( 'Y/m/d g:i:s a', strtotime( $last_index['end_date_time'] ) ),
					),
					'total_time'      => array(
						'label' => 'Total Time',
						'value' => human_readable_duration( gmdate( 'H:i:s', ceil( $last_index['total_time'] ) ) ),
					),
				),
			),
		);

		$this->assertSame( $expected_result, $report->get_groups() );
		$this->assertEquals( 'Last Sync', $report->get_title() );

		Utils\delete_option( 'ep_sync_history' );
	}

	/**
	 * Tests the Indices report.
	 *
	 * @group status-report
	 * @since 4.5.1
	 */
	public function test_indices_report() {
		// Make sure the index exists
		\ElasticPress\Indexables::factory()->get( 'post' )->put_mapping();

		$report = new \ElasticPress\StatusReport\Indices();

		$group         = $report->get_groups();
		$expected_keys = [ 'health', 'status', 'index', 'uuid', 'pri', 'rep', 'docs.count', 'docs.deleted', 'store.size', 'pri.store.size', 'total_fields_limit' ];

		foreach ( $expected_keys as $key ) {
			$this->assertArrayHasKey( $key, $group[0]['fields'] );
		}

		$this->assertEquals( 'Elasticsearch Indices', $report->get_title() );
	}

	/**
	 * Tests the Indexable Content report.
	 *
	 * @group status-report
	 * @since 4.5.1
	 */
	public function test_indexable_content_report() {
		// set screen to status report
		add_filter( 'ep_install_status', '__return_true' );
		$_GET['page'] = 'elasticpress-status-report';
		\ElasticPress\Screen::factory()->determine_screen();

		$post_indexable = \ElasticPress\Indexables::factory()->get( 'post' );
		$post_types     = $post_indexable->get_indexable_post_types();

		$posts_fields       = array();
		$meta_fields        = array();
		$distinct_meta_keys = array();

		$allow_metakeys = function ( $keys ) use ( $post_types ) {
			$keys[] = 'shared_meta_key';
			foreach ( $post_types as $post_type ) {
				$keys[] = "unique_meta_key_{$post_type}";
			}
			return $keys;
		};
		add_filter( 'ep_prepare_meta_allowed_keys', $allow_metakeys );

		foreach ( $post_types as $post_type ) {
			$this->factory->post->create_many(
				10,
				array(
					'post_type'  => $post_type,
					'meta_input' => array(
						'unique_meta_key_' . $post_type => 'foo',
						'shared_meta_key'               => 'bar',
					),
				)
			);

			$post_type_obj                         = get_post_type_object( $post_type );
			$posts_fields[ $post_type . '_count' ] = array(
				'label' => sprintf( '%s (%s)', $post_type_obj->labels->name, $post_type ),
				'value' => '10',
			);

			$meta_fields[ $post_type . '_meta_keys' ] = array(
				'label'       => sprintf( '%s (%s) Meta Keys', $post_type_obj->labels->singular_name, $post_type ),
				'description' => '',
				'value'       => '2',
			);

			$distinct_meta_keys = array_merge( $distinct_meta_keys, array( 'unique_meta_key_' . $post_type, 'shared_meta_key' ) );
		}

		$meta_fields['total-all-post-types'] = array(
			'label' => 'Total Distinct Meta Keys',
			'value' => count( $post_types ) + 1,
		);

		$meta_fields['distinct-meta-keys'] = array(
			'label' => 'Distinct Meta Keys',
			'value' => wp_sprintf( '%l', array_unique( $distinct_meta_keys ) ),
		);

		$expected_result = array(
			array(
				'title'  => sprintf( '%1$s &mdash; %2$s', get_option( 'blogname' ), site_url() ),
				'fields' => array_merge( $posts_fields, $meta_fields ),
			),
		);

		$report = new \ElasticPress\StatusReport\IndexableContent();

		$this->assertSame( $expected_result, $report->get_groups_ajax() );
		$this->assertEquals( 'Indexable Content', $report->get_title() );
	}

	/**
	 * Tests the Feature report.
	 *
	 * @group status-report
	 * @since 4.5.1
	 */
	public function test_feature_report() {
		// deactivate all feature.
		Utils\delete_option( 'ep_feature_settings' );

		// activate search feature.
		\ElasticPress\Features::factory()->activate_feature( 'search' );

		$report = new \ElasticPress\StatusReport\Features();
		$groups = $report->get_groups();

		$this->assertEquals( 1, count( $groups ) );
		$this->assertEquals( 'Post Search', $groups[0]['title'] );
		$this->assertEquals( 'Feature Settings', $report->get_title() );
	}

	/**
	 * Tests the Failed Queries report.
	 *
	 * @group status-report
	 * @since 4.5.1
	 */
	public function test_failed_queries_report() {
		$time_stamp = time();
		$random_no  = wp_rand( 1, 100 );

		add_filter(
			'ep_query_logger_logs',
			function ( $logs ) use ( $time_stamp, $random_no ) {
				$logs = array(
					[
						'wp_url'      => 'http://example.com',
						'es_req'      => 'POST http://example.com/_search',
						'request_id'  => $random_no,
						'timestamp'   => $time_stamp,
						'query_time'  => $random_no,
						'wp_args'     => array(
							'post_type' => 'post',
						),
						'status_code' => 404,
						'body'        => wp_json_encode(
							array(
								'from' => 0,
								'size' => 10,
							)
						),
						'result'      => array(
							'error' => array(
								'root_cause' => array(
									array(
										'reason' => 'test',
									),
								),
							),
						),
					],
				);

				return $logs;
			}
		);

		$expected_result = array(
			'error'                => array(
				'label' => 'Error',
				'value' => 'test',
			),
			'recommended_solution' => array(
				'label'      => 'Recommended Solution',
				'allow_html' => true,
				'value'      => 'We did not recognize this error. Please consider opening a <a href="https://github.com/10up/ElasticPress/issues/new/choose">GitHub Issue</a> so we can add it to our list of supported errors.',
			),
			'es_req'               => array(
				'label' => 'Elasticsearch Request',
				'value' => 'POST http://example.com/_search',
			),
			'request_id'           => array(
				'label' => 'Request ID',
				'value' => $random_no,
			),
			'query_time'           => array(
				'label' => 'Time Spent (ms)',
				'value' => $random_no,
			),
			'wp_args'              => array(
				'label' => 'WP Query Args',
				'value' => array(
					'post_type' => 'post',
				),
			),
			'status_code'          => array(
				'label' => 'HTTP Status Code',
				'value' => 404,
			),
			'body'                 => array(
				'label' => 'Query Body',
				'value' => '{"from":0,"size":10}',
			),
			'result'               => array(
				'label' => 'Query Result',
				'value' => array(
					'error' => array(
						'root_cause' => array(
							array(
								'reason' => 'test',
							),
						),
					),
				),
			),
		);

		$query_logger = new \ElasticPress\QueryLogger();
		$report       = new \ElasticPress\StatusReport\FailedQueries( $query_logger );

		$this->assertSame( $expected_result, $report->get_groups()[0]['fields'] );
		$this->assertEquals( 'Failed Queries', $report->get_title() );

		// test the actions label
		$this->assertEquals( 'Clear query log', $report->get_actions()[0]['label'] );
	}

	/**
	 * Tests that the Failed Queries report escapes user-controllable values.
	 *
	 * @group status-report
	 * @since 5.3.6
	 */
	public function test_failed_queries_report_escapes_values() {
		$payload = '<img src=x onerror=alert(1)>';

		add_filter(
			'ep_query_logger_logs',
			function () use ( $payload ) {
				return [
					[
						'wp_url'      => 'http://example.com/?orderby=' . $payload,
						'es_req'      => 'POST http://example.com/_search?' . $payload,
						'request_id'  => '',
						'timestamp'   => time(),
						'query_time'  => 1,
						'wp_args'     => [ 'orderby' => $payload ],
						'status_code' => 400,
						'body'        => '{"sort":"' . $payload . '"}',
						'result'      => [
							'error' => [
								'root_cause' => [
									[
										'reason' => 'No mapping found for [' . $payload . '] in order to sort on',
									],
								],
							],
						],
					],
				];
			}
		);

		$report = new \ElasticPress\StatusReport\FailedQueries( new \ElasticPress\QueryLogger() );
		$fields = $report->get_groups()[0]['fields'];

		$this->assertSame( 'No mapping found for [' . esc_html( $payload ) . '] in order to sort on', $fields['error']['value'] );
		$this->assertStringContainsString( '<code>' . esc_html( $payload ) . '</code>', $fields['recommended_solution']['value'] );
		$this->assertSame( 'POST http://example.com/_search?' . esc_html( $payload ), $fields['es_req']['value'] );

		// JSON strings and arrays are rendered as text by the React component, so they are kept as they are.
		$this->assertSame( '{"sort":"' . $payload . '"}', $fields['body']['value'] );
		$this->assertSame( [ 'orderby' => $payload ], $fields['wp_args']['value'] );

		// The copy & paste report is plain text, so escaped values are decoded back.
		$render_copy_paste_report = new \ReflectionMethod( StatusReport::class, 'render_copy_paste_report' );
		$render_copy_paste_report->setAccessible( true );
		$plain_text = $render_copy_paste_report->invoke( new StatusReport(), $report->get_title(), $report->get_groups() );

		$this->assertStringContainsString( 'error: No mapping found for [' . $payload . '] in order to sort on', $plain_text );
	}

	/**
	 * Tests ElasticPress.io report.
	 *
	 * @group status-report
	 * @since 4.5.1
	 */
	public function test_elasticpress_io_report() {
		add_filter( 'ep_instant_results_available', '__return_true' );

		\ElasticPress\Features::factory()->activate_feature( 'autosuggest' );
		\ElasticPress\Features::factory()->activate_feature( 'instant-results' );

		$report = new \ElasticPress\StatusReport\ElasticPressIo();
		$groups = $report->get_groups();

		$this->assertEquals( 3, count( $groups ) );
		$this->assertEquals( 'Allowed Autosuggest Parameters', $groups[0]['title'] );
		$this->assertEquals( 'Instant Results Template', $groups[1]['title'] );
		$this->assertEquals( 'Orders Search Template', $groups[2]['title'] );
		$this->assertEquals( 'ElasticPress.io', $report->get_title() );
	}

	/**
	 * Tests ElasticPress report.
	 *
	 * @group status-report
	 * @since 4.5.1
	 */
	public function test_elasticpress_report() {
		$report = new \ElasticPress\StatusReport\ElasticPress();
		$groups = $report->get_groups();

		$expected_result = array(
			array(
				'title'  => 'Settings',
				'fields' => array(
					'host'           => array(
						'label' => 'Elasticsearch Host URL',
						'value' => Utils\get_host(),
					),
					'index_prefix'   => array(
						'label' => 'Index Prefix',
						'value' => Utils\get_index_prefix(),
					),
					'language'       => array(
						'label' => 'Elasticsearch Language',
						'value' => Utils\get_language(),
					),
					'per_page'       => array(
						'label' => 'Content Items per Index Cycle',
						'value' => \ElasticPress\IndexHelper::factory()->get_index_default_per_page(),
					),
					'network_active' => array(
						'label' => 'Network Active',
						'value' => is_multisite() && defined( 'EP_IS_NETWORK' ) && EP_IS_NETWORK,
					),
				),
			),
			array(
				'title'  => 'Timeouts',
				'fields' => array(
					'index_document_timeout' => array(
						'label' => 'Single Document Sync Requests Timeout (default: 15)',
						'value' => 15,
					),
					'bulk_request_timeout'   => array(
						'label' => 'Multiple Document Sync Requests Timeout (default: 30)',
						'value' => 30,
					),
					'request_timeout'        => array(
						'label' => 'Other HTTP Requests Timeout (default: 5)',
						'value' => 5,
					),
				),
			),
		);

		$this->assertSame( $expected_result, $report->get_groups() );
		$this->assertEquals( 2, count( $groups ) );
	}

	/**
	 * Test ajax report handler with nonce not present.
	 *
	 * @group status-report
	 * @since 5.2.0
	 */
	public function test_noncenot_valid_ajax_report() {
		add_action( 'wp_ajax_ep_load_groups', [ new StatusReport(), 'action_wp_ajax_ep_load_groups' ] );

		try {
			$this->_handleAjax( 'ep_load_groups' );
		} catch ( \WPAjaxDieContinueException $e ) {
			$response = json_decode( $this->_last_response, true );
			$this->assertSame( 'Nonce is not present.', $response['data']['message'] );
			return;
		}
	}

	/**
	 * Test report not instance of ajax report.
	 *
	 * @group status-report
	 * @since 5.2.0
	 */
	public function test_not_instance_of_ajax_report() {
		add_action( 'wp_ajax_ep_load_groups', [ new StatusReport(), 'action_wp_ajax_ep_load_groups' ] );

		$this->log_in_as_admin();

		$_POST['ep-status-report-nonce'] = wp_create_nonce( 'ep-status-report-nonce' );
		$_POST['report']                 = 'indices';

		try {
			$this->_handleAjax( 'ep_load_groups' );
		} catch ( \WPAjaxDieContinueException $e ) {
			$response = json_decode( $this->_last_response, true );
			$this->assertSame( 'Report is not an AJAX report.', $response['data']['message'] );
			return;
		}
	}

	/**
	 * Test ajax report handler with report not found.
	 *
	 * @group status-report
	 * @since 5.2.0
	 */
	public function test_report_not_found_ajax_report() {
		add_action( 'wp_ajax_ep_load_groups', [ new StatusReport(), 'action_wp_ajax_ep_load_groups' ] );

		$this->log_in_as_admin();

		$_POST['ep-status-report-nonce'] = wp_create_nonce( 'ep-status-report-nonce' );
		$_POST['report']                 = 'not-valid';

		try {
			$this->_handleAjax( 'ep_load_groups' );
		} catch ( \WPAjaxDieContinueException $e ) {
			$response = json_decode( $this->_last_response, true );
			$this->assertSame( 'Status report not found.', $response['data']['message'] );
			return;
		}
	}

	/**
	 * Test ajax report handler with valid report.
	 *
	 * @group status-report
	 * @since 5.2.0
	 */
	public function test_valid_report_ajax_report() {
		add_action( 'wp_ajax_ep_load_groups', [ new StatusReport(), 'action_wp_ajax_ep_load_groups' ] );

		$this->log_in_as_admin();

		$_POST['ep-status-report-nonce'] = wp_create_nonce( 'ep-status-report-nonce' );
		$_POST['report']                 = 'indexable';

		try {
			$this->_handleAjax( 'ep_load_groups' );
		} catch ( \WPAjaxDieContinueException $e ) {
			$response = json_decode( $this->_last_response, true );
			$this->assertArrayHasKey( 'groups', $response['data'] );
			$this->assertArrayHasKey( 'messages', $response['data'] );
			return;
		}
	}

	/**
	 * Test ajax report handler with a user without the capability.
	 *
	 * @group status-report
	 * @since 5.3.7
	 */
	public function test_ajax_report_requires_capability() {
		add_action( 'wp_ajax_ep_load_groups', [ new StatusReport(), 'action_wp_ajax_ep_load_groups' ] );

		wp_set_current_user( $this->factory->user->create( [ 'role' => 'editor' ] ) );

		$_POST['ep-status-report-nonce'] = wp_create_nonce( 'ep-status-report-nonce' );
		$_POST['report']                 = 'indexable';

		try {
			$this->_handleAjax( 'ep_load_groups' );
		} catch ( \WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		$response = json_decode( $this->_last_response, true );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'Sorry, you are not allowed to do that.', $response['data']['message'] );
	}

	/**
	 * Tests that the ElasticPress report masks the password of the host credentials.
	 *
	 * @group status-report
	 * @since 5.3.7
	 */
	public function test_elasticpress_report_masks_host_credentials() {
		$set_host = function () {
			return 'https://user:secret@example.com:9200';
		};
		add_filter( 'ep_host', $set_host );

		$report = new \ElasticPress\StatusReport\ElasticPress();

		$this->assertSame( 'https://user:********@example.com:9200', $report->get_groups()[0]['fields']['host']['value'] );

		remove_filter( 'ep_host', $set_host );
	}

	/**
	 * Tests that the Failed Queries report masks the password of host credentials kept in older logs.
	 *
	 * @group status-report
	 * @since 5.3.7
	 */
	public function test_failed_queries_report_masks_host_credentials() {
		add_filter(
			'ep_query_logger_logs',
			function () {
				return [
					[
						'wp_url'      => 'http://example.org/',
						'es_req'      => 'POST https://user:secret@example.com:9200/index/_search',
						'request_id'  => '',
						'timestamp'   => time(),
						'query_time'  => 1,
						'wp_args'     => [],
						'status_code' => 400,
						'body'        => '{}',
						'result'      => [],
					],
				];
			}
		);

		$report = new \ElasticPress\StatusReport\FailedQueries( new \ElasticPress\QueryLogger() );

		$this->assertSame( 'POST https://user:********@example.com:9200/index/_search', $report->get_groups()[0]['fields']['es_req']['value'] );
	}

	/**
	 * Tests that only fields with `allow_html` keep HTML, and that it and the messages pass through wp_kses_post().
	 *
	 * @group status-report
	 */
	public function test_formatted_reports_sanitize_html() {
		$payload = '<iframe srcdoc="<script>alert(1)</script>"></iframe><a href="javascript:alert(2)">link</a>';

		$report = new class( $payload ) extends \ElasticPress\StatusReport\Report {
			/**
			 * Payload
			 *
			 * @var string
			 */
			private $payload;

			/**
			 * Constructor
			 *
			 * @param string $payload Payload
			 */
			public function __construct( $payload ) {
				$this->payload = $payload;
			}

			/**
			 * Title
			 *
			 * @return string
			 */
			public function get_title(): string {
				return 'Test';
			}

			/**
			 * Groups
			 *
			 * @return array
			 */
			public function get_groups(): array {
				return [
					[
						'title'  => 'Group',
						'fields' => [
							'text' => [
								'label' => 'Text',
								'value' => $this->payload,
							],
							'html' => [
								'label'      => 'HTML',
								'allow_html' => true,
								'value'      => '<code>code</code> ' . $this->payload,
							],
						],
					],
				];
			}

			/**
			 * Messages
			 *
			 * @return array
			 */
			public function get_messages(): array {
				return [
					[
						'type'    => 'warning',
						'message' => '<strong>Message</strong> ' . $this->payload,
					],
				];
			}
		};

		add_filter(
			'ep_status_report_reports',
			function () use ( $report ) {
				return [ 'test' => $report ];
			}
		);

		$get_formatted_reports = new \ReflectionMethod( StatusReport::class, 'get_formatted_reports' );
		$get_formatted_reports->setAccessible( true );
		$formatted = $get_formatted_reports->invoke( new StatusReport() )['test'];

		$fields = $formatted['groups'][0]['fields'];

		// Rendered as text by the React component, so kept as it is.
		$this->assertSame( $payload, $fields['text']['value'] );

		$this->assertStringContainsString( '<code>code</code>', $fields['html']['value'] );
		$this->assertStringNotContainsString( '<iframe', $fields['html']['value'] );
		$this->assertStringNotContainsString( 'javascript:', $fields['html']['value'] );

		$message = $formatted['messages'][0]['message'];
		$this->assertStringContainsString( '<strong>Message</strong>', $message );
		$this->assertStringNotContainsString( '<iframe', $message );
		$this->assertStringNotContainsString( 'javascript:', $message );
	}

	/**
	 * Tests that the recommended solution of the Failed Queries report keeps its HTML.
	 *
	 * @group status-report
	 */
	public function test_failed_queries_recommended_solution_allows_html() {
		add_filter(
			'ep_query_logger_logs',
			function () {
				return [
					[
						'wp_url'      => 'http://example.com/',
						'es_req'      => 'POST http://example.com/_search',
						'timestamp'   => time(),
						'query_time'  => 1,
						'status_code' => 400,
						'result'      => [
							'error' => [
								'root_cause' => [
									[
										'reason' => 'No mapping found for [field] in order to sort on',
									],
								],
							],
						],
					],
				];
			}
		);

		$report = new \ElasticPress\StatusReport\FailedQueries( new \ElasticPress\QueryLogger() );
		$fields = $report->get_groups()[0]['fields'];

		$this->assertTrue( $fields['recommended_solution']['allow_html'] );
		$this->assertStringContainsString( '<code>', $fields['recommended_solution']['value'] );
	}
}
