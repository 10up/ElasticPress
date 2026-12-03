<?php
/**
 * Test the Features REST controller
 *
 * @since 5.3.0
 * @package elasticpress
 */

namespace ElasticPressTest\REST;

use ElasticPress\REST\Features;
use ElasticPressTest\SanitizeCallbackFeature;

/**
 * TestFeatures test class
 */
class TestFeatures extends \ElasticPressTest\BaseTestCase {
	/**
	 * Test get_args.
	 *
	 * @group rest
	 * @group rest-features
	 */
	public function test_get_args() {
		$features_rest     = new Features();
		$features_instance = \ElasticPress\Features::factory();

		$features_instance->register_feature(
			new \ElasticPressTest\SettingsSchemaFeature()
		);

		$args = $features_rest->get_args();

		$test_settings_schema = [
			'description' => 'Test Settings Schema',
			'type'        => 'object',
			'properties'  => [
				'active'            => [
					'description' => 'Enable',
					'type'        => 'boolean',
				],
				'test-select'       => [
					'description' => 'Test Select',
					'type'        => 'string',
					'enum'        => [
						'option_1',
						'option_2',
					],
				],
				'test-radio'        => [
					'description' => 'Test Radio',
					'type'        => 'string',
					'enum'        => [
						'radio_1',
						'radio_2',
					],
				],
				'test-toggle'       => [
					'description' => 'Test Toggle',
					'type'        => 'boolean',
				],
				'test-number'       => [
					'description' => 'Test Number',
					'type'        => 'number',
				],
				'test-url'          => [
					'description' => 'Test URL',
					'type'        => 'string',
					'format'      => 'uri',
				],
				'test-text'         => [
					'description' => 'Test Text',
					'type'        => 'string',
				],
				'test-non-existent' => [
					'description' => 'Test Non Existent',
					'type'        => 'string',
				],
				'test-string'       => [
					'description' => 'Test String',
					'type'        => 'string',
				],
				'test-field-group'  => [
					'description' => 'Test Field Group',
					'type'        => 'object',
					'properties'  => [],
				],
				'test-hidden'       => [
					'description' => 'test-hidden',
					'type'        => 'string',
				],
				'test-hidden-enum'  => [
					'description' => 'test-hidden-enum',
					'type'        => 'string',
					'enum'        => [ 'one', 'two' ],
				],
				'test-hidden-int'   => [
					'description' => 'test-hidden-int',
					'type'        => 'integer',
				],
				'test-hidden-float' => [
					'description' => 'test-hidden-float',
					'type'        => 'number',
				],
				'test-hidden-bool'  => [
					'description' => 'test-hidden-bool',
					'type'        => 'boolean',
				],
			],
		];

		$this->assertEquals( $test_settings_schema, $args['test_settings_schema'] );

		unset( $features_instance->registered_features['test_settings_schema'] );
	}

	/**
	 * Test that sanitize_callback is properly assigned when feature has sanitize_settings_callback method.
	 *
	 * @group rest
	 * @group rest-features
	 */
	public function test_get_args_with_sanitize_callback() {
		$features_rest     = new Features();
		$features_instance = \ElasticPress\Features::factory();

		// Register a feature with sanitize_settings_callback method
		$sanitize_feature = new SanitizeCallbackFeature();
		$features_instance->register_feature( $sanitize_feature );

		$args = $features_rest->get_args();

		// Verify that the sanitize_callback is properly assigned
		$this->assertArrayHasKey( 'test_sanitize_callback', $args );
		$this->assertArrayHasKey( 'sanitize_callback', $args['test_sanitize_callback'] );
		$this->assertEquals( [ $sanitize_feature, 'sanitize_settings_callback' ], $args['test_sanitize_callback']['sanitize_callback'] );

		// Verify the callback is callable
		$this->assertTrue( is_callable( $args['test_sanitize_callback']['sanitize_callback'] ) );

		// Test that the callback actually works
		$test_value      = 'Testing';
		$sanitized_value = call_user_func( $args['test_sanitize_callback']['sanitize_callback'], $test_value );
		$this->assertEquals( 'New value', $sanitized_value );

		unset( $features_instance->registered_features['test_sanitize_callback'] );
	}

	/**
	 * Test that site administrators can use the endpoint on single site.
	 *
	 * @group rest
	 * @group rest-features
	 * @group skip-on-multi-site
	 * @since 5.3.7
	 */
	public function test_check_permission_on_single_site() {
		wp_set_current_user( $this->factory->user->create( [ 'role' => 'administrator' ] ) );
		$this->assertTrue( ( new Features() )->check_permission() );

		wp_set_current_user( $this->factory->user->create( [ 'role' => 'editor' ] ) );
		$this->assertFalse( ( new Features() )->check_permission() );
	}

	/**
	 * Test that, when network activated, only users with the network capability can use the endpoint.
	 *
	 * The site capability (given to the administrators of the site where the plugin was activated)
	 * is not enough, as the settings apply to the whole network.
	 *
	 * @group rest
	 * @group rest-features
	 * @group skip-on-single-site
	 * @since 5.3.7
	 */
	public function test_check_permission_on_network() {
		$site_admin_id = $this->factory->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $site_admin_id );

		// The site capability alone is not enough.
		$this->assertTrue( current_user_can( \ElasticPress\Utils\get_capability() ) );
		$this->assertFalse( ( new Features() )->check_permission() );

		grant_super_admin( $site_admin_id );
		$this->assertTrue( ( new Features() )->check_permission() );
	}

	/**
	 * Test that hidden settings are validated.
	 *
	 * @group rest
	 * @group rest-features
	 */
	public function test_update_settings_validates_hidden_settings() {
		$admin_id = $this->factory->user->create( [ 'role' => 'administrator' ] );
		if ( is_multisite() ) {
			grant_super_admin( $admin_id );
		}
		wp_set_current_user( $admin_id );

		$request = new \WP_REST_Request( 'PUT', '/elasticpress/v1/features' );
		$request->set_body_params( [ 'search' => [ 'synonyms_editor_mode' => '<iframe srcdoc="<script>alert(1)</script>"></iframe>' ] ] );
		$response = rest_do_request( $request );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'rest_invalid_param', $response->get_data()['code'] );
		$this->assertNotSame( '<iframe srcdoc="<script>alert(1)</script>"></iframe>', \ElasticPress\Features::factory()->get_feature_settings_draft()['search']['synonyms_editor_mode'] ?? '' );

		$request = new \WP_REST_Request( 'PUT', '/elasticpress/v1/features' );
		$request->set_body_params( [ 'search' => [ 'synonyms_editor_mode' => 'advanced' ] ] );
		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'advanced', \ElasticPress\Features::factory()->get_feature_settings()['search']['synonyms_editor_mode'] );
	}

	/**
	 * Test that only the fields of a field group are saved.
	 *
	 * @group rest
	 * @group rest-features
	 */
	public function test_update_settings_saves_field_group_fields_only() {
		$features_instance = \ElasticPress\Features::factory();
		$features_instance->register_feature( new \ElasticPressTest\SettingsSchemaFeature() );

		$request = new \WP_REST_Request( 'PUT', '/elasticpress/v1/features' );
		$request->set_param(
			'test_settings_schema',
			[
				'test-field-group' => [
					'test-group-text' => 'Text',
					'not-a-field'     => '<iframe></iframe>',
				],
			]
		);

		( new Features() )->update_settings( $request );

		$draft = $features_instance->get_feature_settings_draft()['test_settings_schema'];

		$this->assertSame( [ 'test-group-text' => 'Text' ], $draft['test-field-group'] );
		$this->assertSame( 'Text', $draft['test-group-text'] );
		$this->assertArrayNotHasKey( 'not-a-field', $draft );

		unset( $features_instance->registered_features['test_settings_schema'] );
	}
}
