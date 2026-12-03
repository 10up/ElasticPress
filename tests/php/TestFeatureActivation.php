<?php
/**
 * Test feature activation, registration, and deactivation.
 *
 * @package elasticpress
 */

namespace ElasticPressTest;

use ElasticPress;
use ElasticPress\Features;
use ElasticPress\FeatureRequirementsStatus;
use ElasticPress\REST\Features as FeaturesRest;

/**
 * Feature activation test class
 */
class TestFeatureActivation extends BaseTestCase {
	/**
	 * Checking if HTTP request returns 404 status code.
	 *
	 * @var boolean
	 */
	public $is_404 = false;

	/**
	 * Setup each test.
	 *
	 * @since 2.2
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
	}

	/**
	 * Clean up after each test. Reset our mocks
	 *
	 * @since 2.2
	 */
	public function tear_down() {
		parent::tear_down();

		$this->fired_actions = array();
	}

	/**
	 * Make sure no feature settings or req statuses exist at the start.
	 *
	 * @group feature-activation
	 * @since  2.2
	 */
	public function test_no_active_features() {
		delete_site_option( 'ep_feature_requirement_statuses' );
		delete_site_option( 'ep_feature_settings' );

		ElasticPress\Features::factory()->setup_features();

		foreach ( ElasticPress\Features::factory()->registered_features as $feature ) {
			$this->assertEquals( false, $feature->is_active() );
		}
	}

	/**
	 * Test that default EP features are auto-activated properly
	 *
	 * @group feature-activation
	 * @since  2.2
	 */
	public function test_auto_activated() {
		delete_site_option( 'ep_feature_requirement_statuses' );
		delete_site_option( 'ep_feature_settings' );

		$this->handle_feature_activation();
		ElasticPress\Features::factory()->setup_features();

		$this->assertEquals( true, ElasticPress\Features::factory()->registered_features['search']->is_active() );
		$this->assertEquals( 0, ElasticPress\Features::factory()->registered_features['search']->requirements_status()->get_code() );

		$this->assertEquals( false, ElasticPress\Features::factory()->registered_features['protected_content']->is_active() );
		$this->assertEquals( 1, ElasticPress\Features::factory()->registered_features['protected_content']->requirements_status()->get_code() );

		$this->assertEquals( true, ElasticPress\Features::factory()->registered_features['woocommerce']->is_active() );
		$this->assertEquals( 0, ElasticPress\Features::factory()->registered_features['woocommerce']->requirements_status()->get_code() );

		$this->assertEquals( true, ElasticPress\Features::factory()->registered_features['related_posts']->is_active() );
		$this->assertEquals( 0, ElasticPress\Features::factory()->registered_features['related_posts']->requirements_status()->get_code() );
	}

	/**
	 * Test that default EP requirement statuses are set properly in options
	 *
	 * @group feature-activation
	 * @since  2.2
	 */
	public function test_requirement_statuses() {
		delete_site_option( 'ep_feature_requirement_statuses' );
		delete_site_option( 'ep_feature_settings' );

		$this->handle_feature_activation();
		ElasticPress\Features::factory()->setup_features();

		$requirements_statuses = get_site_option( 'ep_feature_requirement_statuses' );

		$this->assertEquals( 0, $requirements_statuses['search'] );
		$this->assertEquals( 1, $requirements_statuses['protected_content'] );
		$this->assertEquals( 0, $requirements_statuses['related_posts'] );
		$this->assertEquals( 0, $requirements_statuses['woocommerce'] );
	}

	/**
	 * Test that a simple EP feature is registered and auto-activated properly
	 *
	 * @group feature-activation
	 * @since  2.2
	 */
	public function test_auto_activate_with_simple_feature() {
		delete_site_option( 'ep_feature_requirement_statuses' );
		delete_site_option( 'ep_feature_settings' );

		ElasticPress\Features::factory()->register_feature(
			new FeatureTest()
		);

		$this->handle_feature_activation();
		ElasticPress\Features::factory()->setup_features();

		$this->assertEquals( true, ElasticPress\Features::factory()->registered_features['test']->is_active() );
		$this->assertEquals( 0, ElasticPress\Features::factory()->registered_features['test']->requirements_status()->get_code() );
	}

	/**
	 * Test that a simple EP feature is registered and auto-activated properly. Also
	 * test that when it's req status changes, it's disabled.
	 *
	 * @group feature-activation
	 * @since  2.2
	 */
	public function test_auto_deactivate_with_feature() {
		delete_site_option( 'ep_feature_requirement_statuses' );
		delete_site_option( 'ep_feature_settings' );

		ElasticPress\Features::factory()->register_feature(
			new FeatureTest()
		);

		$this->handle_feature_activation();
		ElasticPress\Features::factory()->setup_features();

		$requirements_statuses = get_site_option( 'ep_feature_requirement_statuses' );

		$this->assertEquals( true, ElasticPress\Features::factory()->registered_features['test']->is_active() );
		$this->assertEquals( 0, ElasticPress\Features::factory()->registered_features['test']->requirements_status()->get_code() );
		$this->assertEquals( 0, $requirements_statuses['test'] );

		update_site_option( 'ep_test_feature_on', 2 );

		$this->handle_feature_activation();

		$requirements_statuses = get_site_option( 'ep_feature_requirement_statuses' );

		$this->assertEquals( false, ElasticPress\Features::factory()->registered_features['test']->is_active() );
		$this->assertEquals( 2, ElasticPress\Features::factory()->registered_features['test']->requirements_status()->get_code() );
		$this->assertEquals( 2, $requirements_statuses['test'] );
	}

	/**
	 * Test that a simple EP feature is registered and auto-activated properly. Also
	 * test that when it's req status changes, it's enabled.
	 *
	 * @group feature-activation
	 * @since 5.0.0
	 */
	public function test_auto_activate_with_feature() {
		delete_site_option( 'ep_feature_requirement_statuses' );
		delete_site_option( 'ep_feature_settings' );

		$feature = new FeatureTest();

		$feature->requires_install_reindex = false;

		ElasticPress\Features::factory()->register_feature( $feature );

		update_site_option( 'ep_test_feature_on', 2 );

		$this->handle_feature_activation();
		ElasticPress\Features::factory()->setup_features();

		$requirements_statuses = get_site_option( 'ep_feature_requirement_statuses' );

		$this->assertEquals( false, ElasticPress\Features::factory()->registered_features['test']->is_active() );
		$this->assertEquals( 2, ElasticPress\Features::factory()->registered_features['test']->requirements_status()->get_code() );
		$this->assertEquals( 2, $requirements_statuses['test'] );

		update_site_option( 'ep_test_feature_on', 0 );

		$this->handle_feature_activation();

		$requirements_statuses = get_site_option( 'ep_feature_requirement_statuses' );

		$this->assertEquals( true, ElasticPress\Features::factory()->registered_features['test']->is_active() );
		$this->assertEquals( 0, ElasticPress\Features::factory()->registered_features['test']->requirements_status()->get_code() );
		$this->assertEquals( 0, $requirements_statuses['test'] );
	}

	/**
	 * Test that a simple EP feature is registered and auto-activated properly. Test that when the req
	 * status changes to 1, nothing happens.
	 *
	 * @group feature-activation
	 * @since  2.2
	 */
	public function test_req_change_nothing_with_feature() {
		delete_site_option( 'ep_feature_requirement_statuses' );
		delete_site_option( 'ep_feature_settings' );

		ElasticPress\Features::factory()->register_feature(
			new FeatureTest()
		);

		update_site_option( 'ep_test_feature_on', 0 );

		$this->handle_feature_activation();
		ElasticPress\Features::factory()->setup_features();

		$requirements_statuses = get_site_option( 'ep_feature_requirement_statuses' );

		$this->assertEquals( true, ElasticPress\Features::factory()->registered_features['test']->is_active() );
		$this->assertEquals( 0, ElasticPress\Features::factory()->registered_features['test']->requirements_status()->get_code() );
		$this->assertEquals( 0, $requirements_statuses['test'] );

		update_site_option( 'ep_test_feature_on', 1 );

		$this->handle_feature_activation();

		$requirements_statuses = get_site_option( 'ep_feature_requirement_statuses' );

		$this->assertEquals( true, ElasticPress\Features::factory()->registered_features['test']->is_active() );
		$this->assertEquals( 1, ElasticPress\Features::factory()->registered_features['test']->requirements_status()->get_code() );
		$this->assertEquals( 1, $requirements_statuses['test'] );
	}

	/**
	 * Test that a feature is not active if it's force disabled or temporarily disabled
	 *
	 * @since 5.3.3
	 * @group feature-activation
	 */
	public function test_feature_is_active_only_if_not_disabled() {
		foreach ( [ FeatureRequirementsStatus::FORCE_DISABLED, FeatureRequirementsStatus::TEMPORARILY_DISABLED ] as $code ) {
			$feature = new FeatureTestB( $code );
			Features::factory()->register_feature( $feature );
			Features::factory()->activate_feature( 'test-b' );

			$this->handle_feature_activation();
			ElasticPress\Features::factory()->setup_features();

			$this->assertFalse( $feature->is_active() );
		}
	}

	/**
	 * Test that the pre_handle_feature_activation method is called
	 *
	 * @since 5.3.3
	 * @group feature-activation
	 */
	public function test_pre_handle_feature_activation_called() {
		$features_factory = Features::factory();
		unset( $features_factory->registered_features['test'] );
		$features_factory->register_feature( new FeatureTestB() );

		$this->handle_feature_activation();

		$requirement_statuses = \ElasticPress\Utils\get_option( 'ep_feature_requirement_statuses', false );
		$this->assertEquals( 1, $requirement_statuses['test-b'] );

		// FeatureTest sets FeatureTestB status code to 3
		Features::factory()->register_feature( new FeatureTest() );
		$this->handle_feature_activation();

		$requirement_statuses = \ElasticPress\Utils\get_option( 'ep_feature_requirement_statuses', false );
		$this->assertEquals( 3, $requirement_statuses['test-b'] );
	}

	/**
	 * Test that a temporarily disabled feature is not setup
	 *
	 * @since 5.3.3
	 * @group feature-activation
	 */
	public function test_temporary_disabled_feature_is_not_setup() {
		$feature = new FeatureTestB( 3 );
		Features::factory()->register_feature( $feature );
		Features::factory()->activate_feature( 'test-b' );

		$this->handle_feature_activation();
		ElasticPress\Features::factory()->setup_features();

		$this->assertFalse( $feature->setup_called );
	}

	/**
	 * Test the `get_settings` method
	 *
	 * @since 4.5.0
	 * @group feature-activation
	 */
	public function test_get_settings() {
		$feature = new FeatureTest();

		$default_settings = [
			'setting_1' => 123,
			'setting_2' => false,
		];

		$feature->default_settings = $default_settings;

		$this->assertEquals( $default_settings, $feature->get_settings() );

		$new_values = [
			'setting_1' => 456,
			'setting_2' => true,
			'setting_3' => 'custom_string',
		];

		$filter = function () use ( $new_values ) {
			return [
				'test' => $new_values,
			];
		};
		add_filter( 'pre_site_option_ep_feature_settings', $filter );
		add_filter( 'pre_option_ep_feature_settings', $filter );

		$this->assertEquals( $new_values, $feature->get_settings() );
	}

	/**
	 * Test the `get_setting` method
	 *
	 * @since 4.5.0
	 * @group feature-activation
	 */
	public function test_get_setting() {
		$feature = new FeatureTest();

		$feature->default_settings = [
			'setting_1' => 123,
			'setting_2' => false,
		];

		$this->assertEquals( 123, $feature->get_setting( 'setting_1' ) );
		$this->assertFalse( $feature->get_setting( 'setting_2' ) );
		$this->assertNull( $feature->get_setting( 'non_existent_setting' ) );

		$filter = function () {
			return [
				'test' => [
					'setting_1' => 456,
					'setting_3' => 'new_string',
				],
			];
		};
		add_filter( 'pre_site_option_ep_feature_settings', $filter );
		add_filter( 'pre_option_ep_feature_settings', $filter );

		$this->assertEquals( 456, $feature->get_setting( 'setting_1' ) );
		$this->assertFalse( $feature->get_setting( 'setting_2' ) );
		$this->assertEquals( 'new_string', $feature->get_setting( 'setting_3' ) );
		$this->assertNull( $feature->get_setting( 'non_existent_setting' ) );
	}

	/**
	 * Test if feature settings are updated when sent via REST API
	 *
	 * @since 5.0.0
	 * @group feature-activation
	 */
	public function test_feature_setting_update() {
		Features::factory()->register_feature(
			new FeatureTest()
		);

		$controller = new FeaturesRest();
		$request    = new \WP_REST_Request( 'PUT', '/elasticpress/v1/features' );
		$request->set_param(
			'test',
			[
				'active'  => '1',
				'field_1' => '1',
				'field_2' => '1',
				'field_3' => '1',
				'field_4' => '1',
			]
		);
		$request->set_param( 'did-you-mean', [ 'active' => '1' ] );

		$controller->update_settings( $request );

		$current_settings = Features::factory()->get_feature_settings();

		/*
		 * field_2 will not be set yet as it requires a sync
		 * field_3 will not be set yet as it requires the did-you-mean-feature
		 */
		$this->assertSame(
			[
				'active'         => false, // requires a sync, so will be false
				'force_inactive' => false,
				'field_1'        => '1',
				'field_4'        => '1', // As search is already active, this field is set now
			],
			$current_settings['test']
		);

		$draft_settings = Features::factory()->get_feature_settings_draft();
		$this->assertSame(
			[
				'active'         => true,
				'force_inactive' => false,
				'field_1'        => '1',
				'field_4'        => '1',
				'field_2'        => '1',
				'field_3'        => '1',
			],
			$draft_settings['test']
		);
	}

	/**
	 * Test if feature settings are applied after a sync
	 *
	 * @since 5.0.0
	 * @group feature-activation
	 */
	public function test_feature_setting_applied_after_sync() {
		Features::factory()->register_feature(
			new FeatureTest()
		);

		$test_settings = [
			'active'  => '1',
			'field_1' => '1',
			'field_2' => '1',
			'field_3' => '1',
		];

		Features::factory()->update_feature( 'test', $test_settings, true, 'draft' );

		$wp_cli = new \ElasticPress\Command();

		$wp_cli->sync(
			[],
			[
				'setup' => true,
				'yes'   => true,
			]
		);
		ob_clean();

		$updated_settings = Features::factory()->get_feature_settings();
		$this->assertSame(
			$updated_settings['test'],
			[
				'active'         => true,
				'force_inactive' => false,
				'field_1'        => '1',
				'field_2'        => '1',
				'field_3'        => '1',
			]
		);
	}

	/**
	 * Test if feature groups can be changed by the `ep_feature_groups` filter
	 *
	 * @since 5.3.0
	 * @group feature-activation
	 */
	public function test_get_feature_groups() {
		$feature_groups = Features::factory()->get_feature_groups();
		$this->assertArrayHasKey( 'core-search', $feature_groups );

		$filter = function ( $groups ) {
			return array_merge( $groups, [ 'test' => [ 'label' => 'Test' ] ] );
		};
		add_filter( 'ep_feature_groups', $filter );

		$feature_groups = Features::factory()->get_feature_groups();
		$this->assertArrayHasKey( 'core-search', $feature_groups );
		$this->assertArrayHasKey( 'test', $feature_groups );
		$this->assertEquals( 'Test', $feature_groups['test']['label'] );
	}

	/**
	 * Test the `ep_should_setup_feature` filter functionality
	 *
	 * @since 5.3.0
	 * @group feature-activation
	 */
	public function test_ep_should_setup_feature_filter() {
		$feature = new FeatureTest();
		Features::factory()->register_feature( $feature );

		// Activate the feature
		Features::factory()->activate_feature( 'test' );

		$filter_called = false;

		// Add filter to prevent setup
		$filter = function ( $should_setup, $feature_obj ) use ( &$filter_called, $feature ) {
			if ( $feature->slug !== $feature_obj->slug ) {
				return $should_setup;
			}

			$filter_called = true;
			$this->assertEquals( $feature, $feature_obj );
			return false; // Prevent setup
		};
		add_filter( 'ep_should_setup_feature', $filter, 10, 2 );

		Features::factory()->setup_features();

		$this->assertTrue( $filter_called, 'ep_should_setup_feature filter should be called' );
		$this->assertFalse( $feature->setup_called, 'Feature setup should not be called' );

		// Remove filter and test normal behavior
		remove_filter( 'ep_should_setup_feature', $filter );

		Features::factory()->setup_features();

		// Test passes if no exceptions are thrown and filter was called
		$this->assertTrue( $filter_called, 'Filter should have been called during test' );
		$this->assertTrue( $feature->setup_called, 'Feature setup should be called' );
	}

	/**
	 * Test the `$are_required_features_active` check in setup_features method
	 *
	 * @since 5.3.0
	 * @group feature-activation
	 */
	public function test_required_features_active_check() {
		// Create a feature that requires another feature
		$dependent_feature = new DependentFeatureTest();
		$required_feature  = new FeatureTest();

		Features::factory()->register_feature( $required_feature );
		Features::factory()->register_feature( $dependent_feature );

		// Activate only the dependent feature (required feature is inactive)
		Features::factory()->activate_feature( 'dependent_test' );

		Features::factory()->setup_features();

		$this->assertFalse( $dependent_feature->setup_called, 'Dependent feature should not be setup when required feature is inactive' );

		// Now activate the required feature
		Features::factory()->activate_feature( 'test' );
		$dependent_feature->setup_called = false;

		Features::factory()->setup_features();

		$this->assertTrue( $dependent_feature->setup_called, 'Dependent feature should be setup when required feature is active' );
	}

	/**
	 * Wrapper for Features::handle_feature_activation() calls in admin context.
	 *
	 * To avoid unnecessary updates on the `ep_feature_requirement_statuses` option,
	 * the `Features::handle_feature_activation()` only changes the option value when called in admin or WP-CLI contexts.
	 */
	protected function handle_feature_activation() {
		set_current_screen( 'edit.php' );
		ElasticPress\Features::factory()->handle_feature_activation();
		set_current_screen( 'front' );
	}

	/**
	 * Test that deactivating a feature deletes documents that are not indexable anymore, once, in the admin
	 *
	 * @since 5.3.7
	 * @group feature-activation
	 */
	public function test_deactivation_deletes_unindexable_documents() {
		// Set by the 5.3.7 upgrade routine when the tests start.
		ElasticPress\Utils\delete_option( 'ep_pending_unindexable_documents_deletion' );

		$deletions       = 0;
		$count_deletions = function ( $query ) use ( &$deletions ) {
			++$deletions;
			return $query;
		};
		add_filter( 'ep_post_unindexable_documents_query', $count_deletions );

		$features = Features::factory();
		$features->activate_feature( 'protected_content' );
		$features->maybe_delete_unindexable_documents();
		$this->assertSame( 0, $deletions );

		$features->deactivate_feature( 'protected_content' );

		// Users who can't manage ElasticPress don't trigger the deletion.
		wp_set_current_user( $this->factory->user->create( [ 'role' => 'editor' ] ) );
		$features->maybe_delete_unindexable_documents();
		$this->assertSame( 0, $deletions );

		wp_set_current_user( $this->factory->user->create( [ 'role' => 'administrator' ] ) );
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}
		$features->maybe_delete_unindexable_documents();
		$this->assertSame( 1, $deletions );

		// It runs only once.
		$features->maybe_delete_unindexable_documents();
		$this->assertSame( 1, $deletions );
	}

	/**
	 * Test that turning off a setting that requires a sync also deletes documents that are not indexable anymore
	 *
	 * @since 5.3.7
	 * @group feature-activation
	 */
	public function test_setting_deactivation_deletes_unindexable_documents() {
		// Set by the 5.3.7 upgrade routine when the tests start.
		ElasticPress\Utils\delete_option( 'ep_pending_unindexable_documents_deletion' );

		$features = Features::factory();
		$features->update_feature(
			'woocommerce',
			[
				'active' => true,
				'orders' => '1',
			]
		);
		$this->assertFalse( ElasticPress\Utils\get_option( 'ep_pending_unindexable_documents_deletion' ) );

		$features->update_feature( 'woocommerce', [ 'orders' => '0' ] );
		$this->assertNotEmpty( ElasticPress\Utils\get_option( 'ep_pending_unindexable_documents_deletion' ) );
	}

	/**
	 * Test that a deletion Elasticsearch does not accept is tried again later, up to 5 times, and then a full sync is asked for
	 *
	 * @since 5.3.7
	 * @group feature-activation
	 */
	public function test_unindexable_documents_deletion_retries_and_gives_up() {
		$this->log_in_as_manager();
		ElasticPress\Utils\update_option( 'ep_pending_unindexable_documents_deletion', time() );

		$requests = $this->fail_requests_to( '_delete_by_query', 500 );
		$features = Features::factory();

		for ( $attempt = 1; $attempt <= 5; $attempt++ ) {
			$features->maybe_delete_unindexable_documents();
			$this->assertSame( $attempt, $requests->count, "Attempt {$attempt} was not sent." );

			// Nothing is sent before the next attempt is due.
			$features->maybe_delete_unindexable_documents();
			$this->assertSame( $attempt, $requests->count );

			if ( $attempt < 5 ) {
				$this->assertSame( [], ElasticPress\Utils\get_failed_index_cleanups() );
				$this->make_next_deletion_attempt_due();
			}
		}

		// After the 5th failure, it is not tried again and a full sync is asked for.
		$this->assertSame( [ 'unindexable_documents' => [ get_current_blog_id() ] ], ElasticPress\Utils\get_failed_index_cleanups() );
		$this->assertFalse( get_option( 'ep_unindexable_documents_deletion_retry' ) );

		$features->maybe_delete_unindexable_documents();
		$this->assertSame( 5, $requests->count );
	}

	/**
	 * Test that the waiting time between attempts grows
	 *
	 * @since 5.3.7
	 * @group feature-activation
	 */
	public function test_unindexable_documents_deletion_waits_longer_after_each_failure() {
		$this->log_in_as_manager();
		ElasticPress\Utils\update_option( 'ep_pending_unindexable_documents_deletion', time() );
		$this->fail_requests_to( '_delete_by_query', 429 );

		$expected_waits = [ 30 * MINUTE_IN_SECONDS, 2 * HOUR_IN_SECONDS, 12 * HOUR_IN_SECONDS, DAY_IN_SECONDS ];
		foreach ( $expected_waits as $expected_wait ) {
			Features::factory()->maybe_delete_unindexable_documents();

			$retry = get_option( 'ep_unindexable_documents_deletion_retry' );
			$this->assertEqualsWithDelta( time() + $expected_wait, $retry['next_attempt'], 5 );

			$this->make_next_deletion_attempt_due();
		}
	}

	/**
	 * Test that a missing index counts as done, without asking for a full sync
	 *
	 * @since 5.3.7
	 * @group feature-activation
	 */
	public function test_unindexable_documents_deletion_without_index() {
		$this->log_in_as_manager();
		$pending = time();
		ElasticPress\Utils\update_option( 'ep_pending_unindexable_documents_deletion', $pending );

		$requests = $this->fail_requests_to( '_delete_by_query', 404 );

		Features::factory()->maybe_delete_unindexable_documents();

		$this->assertSame( 1, $requests->count );
		$this->assertSame( $pending, (int) get_option( 'ep_unindexable_documents_deleted' ) );
		$this->assertSame( [], ElasticPress\Utils\get_failed_index_cleanups() );
	}

	/**
	 * Test that AJAX requests, like the Heartbeat, do not send the deletion
	 *
	 * @since 5.3.7
	 * @group feature-activation
	 */
	public function test_unindexable_documents_deletion_skips_ajax() {
		$this->log_in_as_manager();
		ElasticPress\Utils\update_option( 'ep_pending_unindexable_documents_deletion', time() );

		$requests = $this->fail_requests_to( '_delete_by_query', 500 );
		add_filter( 'wp_doing_ajax', '__return_true' );

		Features::factory()->maybe_delete_unindexable_documents();

		remove_filter( 'wp_doing_ajax', '__return_true' );

		$this->assertSame( 0, $requests->count );
		$this->assertFalse( get_option( 'ep_unindexable_documents_deletion_retry' ) );
	}

	/**
	 * Test that, if the last attempt did not finish (a timeout, for example), a full sync is asked for without sending it again
	 *
	 * @since 5.3.7
	 * @group feature-activation
	 */
	public function test_unindexable_documents_deletion_gives_up_after_unfinished_last_attempt() {
		$this->log_in_as_manager();
		$pending = time();
		ElasticPress\Utils\update_option( 'ep_pending_unindexable_documents_deletion', $pending );
		update_option(
			'ep_unindexable_documents_deletion_retry',
			[
				'pending'      => $pending,
				'attempts'     => 5,
				'next_attempt' => time() - 1,
			]
		);

		$requests = $this->fail_requests_to( '_delete_by_query', 500 );

		Features::factory()->maybe_delete_unindexable_documents();

		$this->assertSame( 0, $requests->count );
		$this->assertSame( [ 'unindexable_documents' => [ get_current_blog_id() ] ], ElasticPress\Utils\get_failed_index_cleanups() );
	}

	/**
	 * Test that a new deactivation starts counting the attempts again
	 *
	 * @since 5.3.7
	 * @group feature-activation
	 */
	public function test_unindexable_documents_deletion_restarts_for_new_deactivation() {
		$this->log_in_as_manager();
		update_option(
			'ep_unindexable_documents_deletion_retry',
			[
				'pending'      => time() - 100,
				'attempts'     => 4,
				'next_attempt' => time() + HOUR_IN_SECONDS,
			]
		);
		ElasticPress\Utils\update_option( 'ep_pending_unindexable_documents_deletion', time() );

		$requests = $this->fail_requests_to( '_delete_by_query', 500 );

		Features::factory()->maybe_delete_unindexable_documents();

		$this->assertSame( 1, $requests->count );
		$this->assertSame( 1, get_option( 'ep_unindexable_documents_deletion_retry' )['attempts'] );
	}

	/**
	 * Test that deleting and recreating the posts index in a sync clears the pending deletion and the full sync request
	 *
	 * @since 5.3.7
	 * @group feature-activation
	 */
	public function test_sync_put_mapping_clears_unindexable_documents_deletion() {
		$pending = time();
		ElasticPress\Utils\update_option( 'ep_pending_unindexable_documents_deletion', $pending );
		update_option( 'ep_unindexable_documents_deletion_retry', [ 'pending' => $pending ] );
		ElasticPress\Utils\add_failed_index_cleanup( 'unindexable_documents', get_current_blog_id() );
		ElasticPress\Utils\update_option( 'ep_hide_index_cleanup_failed_notice', true );

		// Other indexables don't clear it.
		do_action( 'ep_sync_put_mapping', [], ElasticPress\Indexables::factory()->get( 'term' ), true );
		$this->assertNotEmpty( ElasticPress\Utils\get_failed_index_cleanups() );

		do_action( 'ep_sync_put_mapping', [], ElasticPress\Indexables::factory()->get( 'post' ), true );

		$this->assertSame( [], ElasticPress\Utils\get_failed_index_cleanups() );
		$this->assertSame( $pending, (int) get_option( 'ep_unindexable_documents_deleted' ) );
		$this->assertFalse( get_option( 'ep_unindexable_documents_deletion_retry' ) );
		$this->assertFalse( ElasticPress\Utils\get_option( 'ep_hide_index_cleanup_failed_notice' ) );
	}

	/**
	 * Log in as a user who can manage ElasticPress.
	 */
	protected function log_in_as_manager() {
		wp_set_current_user( $this->factory->user->create( [ 'role' => 'administrator' ] ) );
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}
	}

	/**
	 * Answer requests whose URL contains a string with an HTTP status, without sending them.
	 *
	 * @param string $url_part Part of the URL.
	 * @param int    $status   HTTP status code.
	 * @return object Object whose `count` property has the number of answered requests.
	 */
	protected function fail_requests_to( string $url_part, int $status ) {
		$requests = (object) [ 'count' => 0 ];

		add_filter(
			'pre_http_request',
			function ( $response, $args, $url ) use ( $url_part, $status, $requests ) {
				if ( false === strpos( $url, $url_part ) ) {
					return $response;
				}

				++$requests->count;

				return [
					'headers'  => [],
					'body'     => '{"error":"test"}',
					'response' => [
						'code'    => $status,
						'message' => 'Test',
					],
					'cookies'  => [],
				];
			},
			10,
			3
		);

		return $requests;
	}

	/**
	 * Make the next attempt of the deletion due now.
	 */
	protected function make_next_deletion_attempt_due() {
		$retry                 = get_option( 'ep_unindexable_documents_deletion_retry' );
		$retry['next_attempt'] = time() - 1;
		update_option( 'ep_unindexable_documents_deletion_retry', $retry );
	}
}
