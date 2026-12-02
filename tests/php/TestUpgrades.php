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
}
