<?php
/**
 * Test the upgrade routines
 *
 * @since 5.3.7
 * @package elasticpress
 */

namespace ElasticPressTest;

use ElasticPress\Features;
use ElasticPress\Upgrades;
use ElasticPress\Utils;

/**
 * Upgrades test class
 */
class TestUpgrades extends BaseTestCase {
	/**
	 * Test that the 5.3.7 routine flags documents left behind by deactivated features to be deleted
	 *
	 * @group upgrades
	 */
	public function test_upgrade_5_3_7_flags_unindexable_documents_deletion() {
		// The routine also runs when the tests start, as the version under development is lower than 5.3.7.
		Utils\delete_option( 'ep_pending_unindexable_documents_deletion' );

		$this->assertFalse( Utils\get_option( 'ep_pending_unindexable_documents_deletion' ) );

		( new Upgrades() )->upgrade_5_3_7();

		$this->assertNotEmpty( Utils\get_option( 'ep_pending_unindexable_documents_deletion' ) );

		$deletions       = 0;
		$count_deletions = function ( $query ) use ( &$deletions ) {
			++$deletions;
			return $query;
		};
		add_filter( 'ep_post_unindexable_documents_query', $count_deletions );

		wp_set_current_user( $this->factory->user->create( [ 'role' => 'administrator' ] ) );
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}
		Features::factory()->maybe_delete_unindexable_documents();

		$this->assertSame( 1, $deletions );
	}

	/**
	 * Test that the 5.3.7 routine deletes cached meta facet values
	 *
	 * @group upgrades
	 */
	public function test_upgrade_5_3_7() {
		// Values cached before 5.3.7, after it, and a transient of something else.
		set_transient( 'ep_facet_meta_my_key', [ 'private-value' ] );
		set_transient( 'ep_facet_meta_public_' . md5( 'my_key' ), [ 'public-value' ] );
		set_transient( 'ep_es_info_test', 'keep' );

		( new Upgrades() )->upgrade_5_3_7();

		$this->assertFalse( get_transient( 'ep_facet_meta_my_key' ) );
		$this->assertFalse( get_transient( 'ep_facet_meta_public_' . md5( 'my_key' ) ) );
		$this->assertSame( 'keep', get_transient( 'ep_es_info_test' ) );
	}

	/**
	 * Test that the 5.3.7 routine deletes cached meta facet values of all sites when network activated
	 *
	 * @group upgrades
	 */
	public function test_upgrade_5_3_7_network() {
		if ( ! is_multisite() || ! defined( 'EP_IS_NETWORK' ) || ! EP_IS_NETWORK ) {
			$this->markTestSkipped( 'Only for network activated multisite.' );
		}

		$site_id = $this->factory->blog->create();

		switch_to_blog( $site_id );
		set_transient( 'ep_facet_meta_my_key', [ 'private-value' ] );
		restore_current_blog();

		( new Upgrades() )->upgrade_5_3_7();

		switch_to_blog( $site_id );
		$this->assertFalse( get_transient( 'ep_facet_meta_my_key' ) );
		restore_current_blog();
	}
}
