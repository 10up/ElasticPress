<?php
/**
 * Test health check elasticsearch functionality.
 *
 * @since 4.4.1
 * @package elasticpress
 */

namespace ElasticPressTest;

use ElasticPress\Elasticsearch;
use WP_Site_Health;
use WP_Ajax_UnitTestCase;
use WPAjaxDieContinueException;

/**
 *  Health check elasticsearch test class
 */
class TestHealthCheckElasticsearch extends WP_Ajax_UnitTestCase {
	use UserHelpers;

	/**
	 * Test if the test is registered
	 *
	 * @group health-check
	 */
	public function test_is_registered() {
		$tests = WP_Site_Health::get_tests();

		$this->assertArrayHasKey( 'elasticpress-health-check-elasticsearch', $tests['async'] );
	}

	/**
	 * Test ajax output.
	 *
	 * @group health-check
	 */
	public function test_ajax_output() {
		$this->prepare_site_health_request();

		// Make the request.
		try {
			$this->_handleAjax( 'health-check-elasticpress-health-check-elasticsearch' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		$response = json_decode( $this->_last_response, true );

		$this->assertTrue( $response['success'] );
		$this->assertEquals( 'Your site can connect to Elasticsearch.', $response['data']['label'] );
		$this->assertEquals( 'good', $response['data']['status'] );
		$this->assertEquals( 'ElasticPress', $response['data']['badge']['label'] );
		$this->assertEquals( 'green', $response['data']['badge']['color'] );
	}

	/**
	 * Test ajax output when host is not set.
	 *
	 * @group health-check
	 */
	public function test_ajax_output_when_host_is_not_set() {
		$this->prepare_site_health_request();

		add_filter( 'ep_host', '__return_empty_string' );

		// Make the request.
		try {
			$this->_handleAjax( 'health-check-elasticpress-health-check-elasticsearch' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		$response = json_decode( $this->_last_response, true );

		$this->assertTrue( $response['success'] );
		$this->assertEquals( 'Your site could not connect to Elasticsearch', $response['data']['label'] );
		$this->assertEquals( 'critical', $response['data']['status'] );
		$this->assertEquals( 'ElasticPress', $response['data']['badge']['label'] );
		$this->assertEquals( 'red', $response['data']['badge']['color'] );
		$this->assertEquals( 'The Elasticsearch host is not set.', $response['data']['description'] );
	}

	/**
	 * Test ajax output when host is not valid.
	 *
	 * @group health-check
	 */
	public function test_ajax_output_when_host_is_not_valid() {
		$this->prepare_site_health_request();

		add_filter( 'ep_elasticsearch_version', '__return_false' );

		// Make the request.
		try {
			$this->_handleAjax( 'health-check-elasticpress-health-check-elasticsearch' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		$response = json_decode( $this->_last_response, true );

		$this->assertTrue( $response['success'] );
		$this->assertEquals( 'Your site could not connect to Elasticsearch', $response['data']['label'] );
		$this->assertEquals( 'critical', $response['data']['status'] );
		$this->assertEquals( 'ElasticPress', $response['data']['badge']['label'] );
		$this->assertEquals( 'red', $response['data']['badge']['color'] );
		$this->assertEquals( 'Check if your Elasticsearch host URL is correct and you have the right access to the host.', $response['data']['description'] );
	}

	/**
	 * Test ajax output when elasticpress.io host is not valid.
	 *
	 * @group health-check
	 */
	public function test_ajax_output_when_epio_host_is_not_valid() {
		$this->prepare_site_health_request();

		$ep_host = function () {
			return 'elasticpress.io/random-string';
		};
		add_filter( 'ep_host', $ep_host );
		add_filter( 'ep_elasticsearch_version', '__return_false' );

		// Make the request.
		try {
			$this->_handleAjax( 'health-check-elasticpress-health-check-elasticsearch' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		$response = json_decode( $this->_last_response, true );

		$this->assertTrue( $response['success'] );
		$this->assertEquals( 'Your site could not connect to Elasticsearch', $response['data']['label'] );
		$this->assertEquals( 'critical', $response['data']['status'] );
		$this->assertEquals( 'ElasticPress', $response['data']['badge']['label'] );
		$this->assertEquals( 'red', $response['data']['badge']['color'] );
		$this->assertEquals( 'Check if your credentials to ElasticPress.io host are correct.', $response['data']['description'] );

		remove_filter( 'ep_host', $ep_host );
		remove_filter( 'ep_elasticsearch_version', '__return_false' );

		// refetch the elasticsearch version. This is needed because this test has changed the value.
		Elasticsearch::factory()->get_elasticsearch_version( true );
	}

	/**
	 * Test that the AJAX test requires the Site Health nonce.
	 *
	 * @group health-check
	 * @since 5.3.7
	 */
	public function test_ajax_output_requires_nonce() {
		$this->prepare_site_health_request();
		unset( $_POST['_wpnonce'] );

		$this->expectException( \WPAjaxDieStopException::class );
		$this->expectExceptionMessage( '-1' );

		$this->_handleAjax( 'health-check-elasticpress-health-check-elasticsearch' );
	}

	/**
	 * Test that the AJAX test requires the `view_site_health_checks` capability.
	 *
	 * @group health-check
	 * @since 5.3.7
	 */
	public function test_ajax_output_requires_capability() {
		$this->prepare_site_health_request();
		wp_set_current_user( $this->factory->user->create( [ 'role' => 'subscriber' ] ) );
		$_POST['_wpnonce'] = wp_create_nonce( 'health-check-site-status' );

		try {
			$this->_handleAjax( 'health-check-elasticpress-health-check-elasticsearch' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		$response = json_decode( $this->_last_response, true );

		$this->assertFalse( $response['success'] );
		$this->assertArrayNotHasKey( 'label', (array) $response['data'] );
	}

	/**
	 * Log in as a user who can see Site Health (a super admin on multisite) and set the nonce sent by the Site Health screen.
	 *
	 * @since 5.3.7
	 */
	protected function prepare_site_health_request() {
		$this->log_in_as_admin();

		$_POST['_wpnonce'] = wp_create_nonce( 'health-check-site-status' );
	}
}
