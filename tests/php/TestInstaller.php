<?php
/**
 * Test installer class.
 *
 * @package elasticpress
 */

namespace ElasticPressTest;

use ElasticPress;

/**
 * Installer test class
 */
class TestInstaller extends BaseTestCase {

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
		grant_super_admin( $admin_id );

		wp_set_current_user( $admin_id );

		ElasticPress\Elasticsearch::factory()->delete_all_indices();
		ElasticPress\Indexables::factory()->get( 'post' )->put_mapping();

		ElasticPress\Indexables::factory()->get( 'post' )->sync_manager->reset_sync_queue();

		$this->setup_test_post_type();

		global $hook_suffix;
		$hook_suffix = 'sites.php';

		set_current_screen();

		$this->current_host = get_option( 'ep_host' );
	}

	/**
	 * Clean up after each test
	 *
	 * @since 3.0
	 */
	public function tear_down() {
		parent::tear_down();

		update_site_option( 'ep_host', $this->current_host );

		delete_option( 'ep_last_sync' );

		// phpcs:disable
		if ( isset( $_POST['ep_host'] ) ) {
			unset( $_POST['ep_host'] );
		}
		// phpcs:enable
	}

	/**
	 * Test calculating install status when a sync has happened
	 *
	 * @group installer
	 * @since  3.0
	 */
	public function test_calculate_install_status_host_and_sync() {
		update_option( 'ep_last_sync', time() );

		ElasticPress\Installer::factory()->calculate_install_status();

		$install_status = ElasticPress\Installer::factory()->get_install_status();

		$this->assertEquals( true, $install_status );
	}

	/**
	 * Test calculating install status with no sync and host
	 *
	 * @group installer
	 * @since  3.0
	 */
	public function test_calculate_install_status_no_sync() {
		ElasticPress\Installer::factory()->calculate_install_status();

		$install_status = ElasticPress\Installer::factory()->get_install_status();

		$this->assertEquals( 3, $install_status );
	}

	/**
	 * Test calculating install status with no sync and no host
	 *
	 * @group installer
	 * @since  3.0
	 */
	public function test_calculate_install_status_no_host() {
		add_filter( 'ep_host', '__return_false' );

		ElasticPress\Installer::factory()->calculate_install_status();

		$install_status = ElasticPress\Installer::factory()->get_install_status();

		$this->assertEquals( 2, $install_status );
	}

	/**
	 * Test calculating install status with no sync and no host but posted host
	 *
	 * @group installer
	 * @since  3.0
	 */
	public function test_calculate_install_status_no_host_post_host() {
		delete_option( 'ep_host' );

		$_POST['ep_host'] = 'test';

		ElasticPress\Installer::factory()->calculate_install_status();

		$install_status = ElasticPress\Installer::factory()->get_install_status();

		$this->assertEquals( 3, $install_status );
	}

	/**
	 * Test that the features selected during the install are only saved for users with the capability
	 *
	 * @group installer
	 * @since 5.3.7
	 */
	public function test_maybe_set_features_requires_capability() {
		ElasticPress\Features::factory()->activate_feature( 'search' );

		wp_set_current_user( $this->factory->user->create( [ 'role' => 'editor' ] ) );

		$_POST['ep_install_page_nonce'] = wp_create_nonce( 'ep_install_page' );
		$_POST['features']              = [ 'protected_content' ];

		ElasticPress\Installer::factory()->maybe_set_features();

		$this->assertTrue( ElasticPress\Features::factory()->get_registered_feature( 'search' )->is_active() );
		$this->assertFalse( ElasticPress\Features::factory()->get_registered_feature( 'protected_content' )->is_active() );

		// An admin can.
		$this->log_in_as_admin();

		$_POST['ep_install_page_nonce'] = wp_create_nonce( 'ep_install_page' );

		ElasticPress\Installer::factory()->maybe_set_features();

		$this->assertFalse( ElasticPress\Features::factory()->get_registered_feature( 'search' )->is_active() );
		$this->assertTrue( ElasticPress\Features::factory()->get_registered_feature( 'protected_content' )->is_active() );

		unset( $_POST['ep_install_page_nonce'], $_POST['features'] );
	}
}
