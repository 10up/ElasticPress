<?php
/**
 * Helpers to log in as different users in tests
 *
 * @since 5.3.7
 * @package elasticpress
 */

namespace ElasticPressTest;

/**
 * User helpers trait.
 *
 * Used by `BaseTestCase` and by test classes that extend `WP_Ajax_UnitTestCase` directly.
 */
trait UserHelpers {
	/**
	 * Log in as an administrator who can use the ElasticPress screens.
	 *
	 * On multisite, the user is also a super admin: ElasticPress is network activated in the
	 * multisite tests, so its screens need the network capability.
	 *
	 * @return int The user ID.
	 */
	protected function log_in_as_admin(): int {
		$admin_id = $this->factory->user->create( [ 'role' => 'administrator' ] );

		if ( is_multisite() ) {
			grant_super_admin( $admin_id );
		}

		wp_set_current_user( $admin_id );

		return $admin_id;
	}
}
