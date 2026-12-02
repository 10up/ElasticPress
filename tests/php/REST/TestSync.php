<?php
/**
 * Test the Sync REST controller
 *
 * @since 5.3.7
 * @package elasticpress
 */

namespace ElasticPressTest\REST;

use ElasticPress\REST\Sync;

/**
 * TestSync test class
 */
class TestSync extends \ElasticPressTest\BaseTestCase {
	/**
	 * Test that site administrators can use the endpoint on single site.
	 *
	 * @group rest
	 * @group rest-sync
	 * @group skip-on-multi-site
	 */
	public function test_check_permission_on_single_site() {
		wp_set_current_user( $this->factory->user->create( [ 'role' => 'administrator' ] ) );
		$this->assertTrue( ( new Sync() )->check_permission() );

		wp_set_current_user( $this->factory->user->create( [ 'role' => 'editor' ] ) );
		$this->assertFalse( ( new Sync() )->check_permission() );
	}

	/**
	 * Test that, when network activated, only users with the network capability can use the endpoint.
	 *
	 * The site capability (given to the administrators of the site where the plugin was activated)
	 * is not enough, as the settings apply to the whole network.
	 *
	 * @group rest
	 * @group rest-sync
	 * @group skip-on-single-site
	 */
	public function test_check_permission_on_network() {
		$site_admin_id = $this->factory->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $site_admin_id );

		// The site capability alone is not enough.
		$this->assertTrue( current_user_can( \ElasticPress\Utils\get_capability() ) );
		$this->assertFalse( ( new Sync() )->check_permission() );

		grant_super_admin( $site_admin_id );
		$this->assertTrue( ( new Sync() )->check_permission() );
	}
}
