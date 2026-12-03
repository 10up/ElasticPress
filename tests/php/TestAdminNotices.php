<?php
/**
 * Test dashboard admin notices. Logic here is very complex.
 *
 * @package elasticpress
 */

namespace ElasticPressTest;

use ElasticPress;

/**
 * Admin notices test class
 */
class TestAdminNotices extends BaseTestCase {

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

		$this->real_es_version = ElasticPress\Elasticsearch::factory()->get_elasticsearch_version( true );

		add_filter(
			'ep_elasticsearch_version',
			function () {
				return (int) EP_ES_VERSION_MAX - 1;
			}
		);

		ElasticPress\Elasticsearch::factory()->delete_all_indices();
		ElasticPress\Indexables::factory()->get( 'post' )->put_mapping();

		ElasticPress\Indexables::factory()->get( 'post' )->sync_manager->reset_sync_queue();

		$this->setup_test_post_type();

		$this->current_host = get_option( 'ep_host' );

		// always ensure mappings line up to avoid false positive notices,
		// even if the ES version changes.
		add_filter( 'ep_post_mapping_version_determined', [ $this, 'ep_post_mapping_version_determined' ] );

		global $hook_suffix;
		$hook_suffix = 'sites.php';
		set_current_screen();
	}

	/**
	 * Clean up after each test.
	 *
	 * @since 2.2
	 */
	public function tear_down() {
		parent::tear_down();

		// Update since we are deleting to test notifications
		update_site_option( 'ep_host', $this->current_host );

		ElasticPress\Screen::factory()->set_current_screen( null );
	}

	/**
	 * Conditions:
	 *
	 * - On install
	 * - No host set
	 * - No sync has occurred
	 * - No upgrade sync is needed
	 * - Not feature auto activate sync is needed
	 * - Elasticsearch version within bounds
	 * - Autosuggest not active
	 *
	 * Do: Show no notices on install
	 *
	 * @group admin-notices
	 * @since 3.0
	 */
	public function test_no_notices_on_install() {
		delete_site_option( 'ep_host' );
		delete_site_option( 'ep_last_sync' );
		delete_site_option( 'ep_need_upgrade_sync', true );
		delete_site_option( 'ep_feature_auto_activated_sync' );

		ElasticPress\Screen::factory()->set_current_screen( 'install' );

		ElasticPress\AdminNotices::factory()->process_notices();

		$notices = ElasticPress\AdminNotices::factory()->get_notices();

		$this->assertEquals( 0, count( $notices ) );
	}

	/**
	 * Conditions:
	 *
	 * - In admin, not on EP screen
	 * - No host set
	 * - No sync has occurred
	 * - No upgrade sync is needed
	 * - Not feature auto activate sync is needed
	 * - Elasticsearch version within bounds
	 * - Autosuggest not active
	 *
	 * Do: Show need setup notice
	 *
	 * @group admin-notices
	 * @since 3.0
	 */
	public function test_need_setup_notice_in_admin() {
		delete_site_option( 'ep_host' );
		delete_site_option( 'ep_last_sync' );
		delete_site_option( 'ep_need_upgrade_sync', true );
		delete_site_option( 'ep_feature_auto_activated_sync' );

		ElasticPress\Screen::factory()->set_current_screen( null );

		ElasticPress\AdminNotices::factory()->process_notices();

		$notices = ElasticPress\AdminNotices::factory()->get_notices();

		$this->assertEquals( 1, count( $notices ) );
		$this->assertTrue( ! empty( $notices['need_setup'] ) );
	}

	/**
	 * Conditions:
	 *
	 * - In admin, not on EP screen
	 * - No host set
	 * - No sync has occurred
	 * - No upgrade sync is needed
	 * - Not feature auto activate sync is needed
	 * - Elasticsearch version within bounds
	 * - Autosuggest not active
	 *
	 * Do: Show need setup notice
	 *
	 * @group admin-notices
	 * @since 3.0
	 */
	public function test_no_sync_notice_in_admin() {
		delete_site_option( 'ep_last_sync' );
		delete_site_option( 'ep_need_upgrade_sync', true );
		delete_site_option( 'ep_feature_auto_activated_sync' );

		ElasticPress\Screen::factory()->set_current_screen( null );

		ElasticPress\AdminNotices::factory()->process_notices();

		$notices = ElasticPress\AdminNotices::factory()->get_notices();

		$this->assertEquals( 1, count( $notices ) );
		$this->assertTrue( ! empty( $notices['no_sync'] ) );
	}

	/**
	 * Conditions:
	 *
	 * - On install
	 * - No host set
	 * - No sync has occurred
	 * - No upgrade sync is needed
	 * - Not feature auto activate sync is needed
	 * - Elasticsearch version within bounds
	 * - Autosuggest not active
	 *
	 * Do: Show nothing
	 *
	 * @group admin-notices
	 * @since 3.0
	 */
	public function test_no_sync_notice_in_install() {
		delete_site_option( 'ep_last_sync' );
		delete_site_option( 'ep_need_upgrade_sync', true );
		delete_site_option( 'ep_feature_auto_activated_sync' );

		ElasticPress\Screen::factory()->set_current_screen( 'install' );

		ElasticPress\AdminNotices::factory()->process_notices();

		$notices = ElasticPress\AdminNotices::factory()->get_notices();

		$this->assertEquals( 0, count( $notices ) );
	}

	/**
	 * Conditions:
	 *
	 * - In admin
	 * - Bad host
	 * - Sync has occurred
	 * - No upgrade sync is needed
	 * - Not feature auto activate sync is needed
	 * - Elasticsearch version within bounds
	 * - Autosuggest not active
	 *
	 * Do: Show host error notice
	 *
	 * @group admin-notices
	 * @since 3.0
	 */
	public function test_host_error_notice_in_admin() {
		update_site_option( 'ep_host', 'badhost' );
		update_site_option( 'ep_last_sync', time() );
		delete_site_option( 'ep_need_upgrade_sync', true );
		delete_site_option( 'ep_feature_auto_activated_sync' );

		remove_all_filters( 'ep_elasticsearch_version' );

		// As we know the call will fail, let's fail faster.
		add_filter(
			'ep_pre_request_args',
			function ( $args ) {
				$args['timeout'] = 1;
				return $args;
			}
		);

		ElasticPress\Elasticsearch::factory()->get_elasticsearch_version( true );

		ElasticPress\Screen::factory()->set_current_screen( null );

		ElasticPress\AdminNotices::factory()->process_notices();

		$notices = ElasticPress\AdminNotices::factory()->get_notices();

		$this->assertEquals( 1, count( $notices ) );
		$this->assertTrue( ! empty( $notices['host_error'] ) );
	}

	/**
	 * Conditions:
	 *
	 * - On install
	 * - Bad host
	 * - Sync has occurred
	 * - No upgrade sync is needed
	 * - Not feature auto activate sync is needed
	 * - Elasticsearch version within bounds
	 * - Autosuggest not active
	 *
	 * Do: Show none
	 *
	 * @group admin-notices
	 * @since 3.0
	 */
	public function test_host_error_notice_in_install() {
		update_site_option( 'ep_host', 'badhost' );
		update_site_option( 'ep_last_sync', time() );
		delete_site_option( 'ep_need_upgrade_sync', true );
		delete_site_option( 'ep_feature_auto_activated_sync' );

		// As we know the call will fail, let's fail faster.
		add_filter(
			'ep_pre_request_args',
			function ( $args ) {
				$args['timeout'] = 1;
				return $args;
			}
		);

		ElasticPress\Elasticsearch::factory()->get_elasticsearch_version( true );

		ElasticPress\Screen::factory()->set_current_screen( 'install' );

		ElasticPress\AdminNotices::factory()->process_notices();

		$notices = ElasticPress\AdminNotices::factory()->get_notices();

		$this->assertEquals( 0, count( $notices ) );

		update_site_option( 'ep_host', $this->current_host );
		ElasticPress\Elasticsearch::factory()->get_elasticsearch_version( true );
	}

	/**
	 * Conditions:
	 *
	 * - In admin
	 * - Host set
	 * - Sync has occurred
	 * - No upgrade sync is needed
	 * - Not feature auto activate sync is needed
	 * - Elasticsearch version above bounds
	 * - Autosuggest not active
	 *
	 * Do: Show es above compat
	 *
	 * @group admin-notices
	 * @since 3.0
	 */
	public function test_es_above_compat_notice_in_admin() {
		update_site_option( 'ep_last_sync', time() );
		delete_site_option( 'ep_need_upgrade_sync', true );
		delete_site_option( 'ep_feature_auto_activated_sync' );

		$es_version = function () {
			return '100';
		};

		add_filter( 'ep_elasticsearch_version', $es_version );

		ElasticPress\Screen::factory()->set_current_screen( null );

		ElasticPress\AdminNotices::factory()->process_notices();

		$notices = ElasticPress\AdminNotices::factory()->get_notices();

		$this->assertEquals( 1, count( $notices ) );
		$this->assertTrue( ! empty( $notices['es_above_compat'] ) );
	}

	/**
	 * Conditions:
	 *
	 * - In admin
	 * - Host set
	 * - Sync has occurred
	 * - No upgrade sync is needed
	 * - Not feature auto activate sync is needed
	 * - Elasticsearch version above bounds
	 * - Autosuggest not active
	 *
	 * Do: Show es below compat
	 *
	 * @group admin-notices
	 * @since 3.0
	 */
	public function test_es_below_compat_notice_in_admin() {
		update_site_option( 'ep_last_sync', time() );
		delete_site_option( 'ep_need_upgrade_sync', true );
		delete_site_option( 'ep_feature_auto_activated_sync' );

		$es_version = function () {
			return '1';
		};

		add_filter( 'ep_elasticsearch_version', $es_version );

		ElasticPress\Screen::factory()->set_current_screen( null );

		ElasticPress\AdminNotices::factory()->process_notices();

		$notices = ElasticPress\AdminNotices::factory()->get_notices();

		$this->assertEquals( 1, count( $notices ) );
		$this->assertTrue( ! empty( $notices['es_below_compat'] ) );
	}

	/**
	 * Conditions:
	 *
	 * - In admin
	 * - Host set
	 * - Sync has occurred
	 * - Upgrade sync is needed
	 * - No feature auto activate sync is needed
	 * - Elasticsearch version within bounds
	 * - Autosuggest not active
	 *
	 * Do: Show upgrade sync
	 *
	 * @group admin-notices
	 * @since 3.0
	 */
	public function test_upgrade_sync_notice_in_admin() {
		update_site_option( 'ep_last_sync', time() );
		update_site_option( 'ep_need_upgrade_sync', true );
		delete_site_option( 'ep_feature_auto_activated_sync' );

		ElasticPress\Screen::factory()->set_current_screen( null );

		ElasticPress\AdminNotices::factory()->process_notices();

		$notices = ElasticPress\AdminNotices::factory()->get_notices();

		$this->assertEquals( 1, count( $notices ) );
		$this->assertTrue( ! empty( $notices['upgrade_sync'] ) );
	}

	/**
	 * Conditions:
	 *
	 * - In admin
	 * - Host set
	 * - Old version of ElasticPress
	 * - Upgrade sync is needed
	 * - Elasticsearch version within bounds
	 *
	 * Do: Show upgrade sync with complement related to Instant Results
	 *
	 * @group admin-notices
	 * @since 4.0.0
	 */
	public function test_upgrade_sync_notice_and_instant_results_in_admin() {
		update_site_option( 'ep_last_sync', time() );
		update_site_option( 'ep_need_upgrade_sync', true );
		update_site_option( 'ep_version', '3.6.6' );
		delete_site_option( 'ep_feature_auto_activated_sync' );

		ElasticPress\Screen::factory()->set_current_screen( null );

		// Instant Results not available.
		$not_available_full_text = '<a href="https://www.elasticpress.io/resources/articles/configuring-elasticpress-via-the-plugin-dashboard/#instant-results">Instant Results</a> is now available in ElasticPress, but requires a re-sync before activation. If you would like to use Instant Results, since you are not using ElasticPress.io, you will also need to <a href="https://www.elasticpress.io/resources/articles/considerations-for-self-hosted-elasticsearch-setups/">install and configure a PHP proxy</a>.';
		ElasticPress\AdminNotices::factory()->process_notices();
		$notices = ElasticPress\AdminNotices::factory()->get_notices();
		$this->assertTrue( ! empty( $notices['upgrade_sync'] ) );
		$this->assertStringContainsString( $not_available_full_text, $notices['upgrade_sync']['html'] );

		// Instant Results available.
		if ( defined( 'EP_IS_NETWORK' ) && EP_IS_NETWORK ) {
			$features_url = admin_url( 'network/admin.php?page=elasticpress' );
		} else {
			$features_url = admin_url( 'admin.php?page=elasticpress' );
		}
		$available_full_text = '<a href="https://www.elasticpress.io/resources/articles/configuring-elasticpress-via-the-plugin-dashboard/#instant-results">Instant Results</a> is now available in ElasticPress, but requires a re-sync before activation. If you would like to use Instant Results, click <a href="' . $features_url . '">here</a> to activate the feature and start your sync.';

		// Instant Results available via custom proxy.
		add_filter( 'ep_instant_results_available', '__return_true' );
		ElasticPress\AdminNotices::factory()->process_notices();
		$notices = ElasticPress\AdminNotices::factory()->get_notices();
		$this->assertTrue( ! empty( $notices['upgrade_sync'] ) );
		$this->assertStringContainsString( $available_full_text, $notices['upgrade_sync']['html'] );
		remove_filter( 'ep_instant_results_available', '__return_true' );

		// Instant Results available via EP.io.
		update_site_option( 'ep_host', 'https://prefix.elasticpress.io/' );
		ElasticPress\AdminNotices::factory()->process_notices();
		$notices = ElasticPress\AdminNotices::factory()->get_notices();
		$this->assertTrue( ! empty( $notices['upgrade_sync'] ) );
		$this->assertStringContainsString( $available_full_text, $notices['upgrade_sync']['html'] );
	}

	/**
	 * Conditions:
	 *
	 * - In admin
	 * - Host set
	 * - Sync has occurred
	 * - No upgrade sync is needed
	 * - Feature auto activate sync is needed
	 * - Elasticsearch version within bounds
	 * - Autosuggest not active
	 *
	 * Do: Show auto activated sync
	 *
	 * @group admin-notices
	 * @since 3.0
	 */
	public function test_feature_sync_notice_in_admin() {
		update_site_option( 'ep_last_sync', time() );
		delete_site_option( 'ep_need_upgrade_sync' );
		update_site_option( 'ep_feature_auto_activated_sync', true );

		ElasticPress\Screen::factory()->set_current_screen( null );

		ElasticPress\AdminNotices::factory()->process_notices();

		$notices = ElasticPress\AdminNotices::factory()->get_notices();

		$this->assertEquals( 1, count( $notices ) );
		$this->assertTrue( ! empty( $notices['auto_activate_sync'] ) );
	}


	/**
	 * Conditions:
	 *
	 * - In admin
	 * - Host set
	 * - Sync has occurred
	 * - No upgrade sync is needed
	 * - Feature auto activate sync is not needed
	 * - Elasticsearch version within bounds
	 * - Autosuggest not active
	 * - Mapping version equals determined mapping version
	 *
	 * Do: Show no notice
	 *
	 * @group admin-notices
	 * @since 3.6.2
	 */
	public function test_valid_mapping_notice_in_admin() {
		update_site_option( 'ep_last_sync', time() );
		delete_site_option( 'ep_need_upgrade_sync' );
		update_site_option( 'ep_feature_auto_activated_sync', false );

		// We need to do a proper sync with real version to ensure the index is in place
		// and we do not get a 404 when requesting the mapping version.
		$es_version = $this->real_es_version;
		add_filter(
			'ep_elasticsearch_version',
			function () use ( $es_version ) {
				return $es_version;
			}
		);

		ElasticPress\Elasticsearch::factory()->delete_all_indices();
		ElasticPress\Indexables::factory()->get( 'post' )->put_mapping();
		ElasticPress\Indexables::factory()->get( 'post' )->sync_manager->reset_sync_queue();

		ElasticPress\Screen::factory()->set_current_screen( null );

		ElasticPress\AdminNotices::factory()->process_notices();

		$notices = ElasticPress\AdminNotices::factory()->get_notices();
		$this->assertCount( 0, $notices );
	}

	/**
	 * Conditions:
	 *
	 * - In admin
	 * - Host set
	 * - Sync has occurred
	 * - No upgrade sync is needed
	 * - Feature auto activate sync is not needed
	 * - Elasticsearch version within bounds
	 * - Autosuggest not active
	 * - ES Mapping Version <> Determined mapping
	 *
	 * Do: Show mapping notice
	 *
	 * @group admin-notices
	 * @since 3.6.2
	 */
	public function test_invalid_mapping_notice_in_admin() {
		update_site_option( 'ep_last_sync', time() );
		delete_site_option( 'ep_need_upgrade_sync' );
		update_site_option( 'ep_feature_auto_activated_sync', false );

		// We need to do a proper sync with real version to ensure the index is in place
		// and we do not get a 404 when requesting the mapping version.
		$es_version = $this->real_es_version;
		add_filter(
			'ep_elasticsearch_version',
			function () use ( $es_version ) {
				return $es_version;
			}
		);

		ElasticPress\Elasticsearch::factory()->delete_all_indices();
		ElasticPress\Indexables::factory()->get( 'post' )->put_mapping();
		ElasticPress\Indexables::factory()->get( 'post' )->sync_manager->reset_sync_queue();

		$mapping = function () {
			return 'idonotmatch';
		};
		add_filter( 'ep_post_mapping_version_determined', $mapping );

		ElasticPress\Screen::factory()->set_current_screen( null );

		ElasticPress\AdminNotices::factory()->process_notices();

		$notices = ElasticPress\AdminNotices::factory()->get_notices();
		$this->assertCount( 1, $notices );
		$this->assertTrue( ! empty( $notices['maybe_wrong_mapping'] ) );
	}

	/**
	 * Conditions:
	 *
	 * - Depending on the number of meta fields display a warning or an error
	 *
	 * Do: Show too many fields notice
	 *
	 * @group admin-notices
	 * @since 4.4.0
	 */
	public function test_too_many_fields_notice_in_admin() {
		add_filter(
			'ep_meta_mode',
			function () {
				return 'auto';
			}
		);

		add_filter(
			'ep_prepare_meta_allowed_keys',
			function ( $allowed_metakeys ) {
				return array_merge( $allowed_metakeys, [ 'meta_key_1', 'meta_key_2', 'meta_key_3', 'meta_key_4' ] );
			}
		);

		add_filter(
			'ep_total_field_limit',
			function () {
				return 24;
			}
		);
		ElasticPress\Screen::factory()->set_current_screen( 'install' );

		add_filter(
			'ep_post_pre_meta_keys_db',
			function () {
				return [ 'meta_key_1', 'meta_key_2' ];
			}
		);

		ElasticPress\AdminNotices::factory()->process_notices();
		$notices = ElasticPress\AdminNotices::factory()->get_notices();

		$this->assertCount( 0, $notices );

		add_filter(
			'ep_post_pre_meta_keys_db',
			function ( $values ) {
				$values[] = 'meta_key_3';
				return $values;
			}
		);

		ElasticPress\AdminNotices::factory()->process_notices();
		$notices = ElasticPress\AdminNotices::factory()->get_notices();

		$this->assertCount( 1, $notices );
		$this->assertArrayHasKey( 'too_many_fields', $notices );
		$this->assertSame( 'warning', $notices['too_many_fields']['type'] );

		add_filter(
			'ep_post_pre_meta_keys_db',
			function ( $values ) {
				$values[] = 'meta_key_4';
				return $values;
			}
		);

		ElasticPress\AdminNotices::factory()->process_notices();
		$notices = ElasticPress\AdminNotices::factory()->get_notices();

		$this->assertCount( 1, $notices );
		$this->assertArrayHasKey( 'too_many_fields', $notices );
		$this->assertSame( 'error', $notices['too_many_fields']['type'] );
	}

	/**
	 * Tests notice is show when number of posts linked with term is greater than number of items per cycle.
	 *
	 * @group admin-notices
	 */
	public function test_number_of_posts_bigger_than_item_per_cycle() {
		global $pagenow, $tax;

		// set global variables.
		$pagenow = 'edit-tags.php';
		$tax     = get_taxonomy( 'category' );

		$number_of_posts = ElasticPress\IndexHelper::factory()->get_index_default_per_page() + 10;
		$term            = $this->factory->term->create_and_get( array( 'taxonomy' => 'category' ) );
		$this->posts     = $this->factory->post->create_many(
			$number_of_posts,
			[
				'tax_input' => [
					'category' => [
						$term->term_id,
					],
				],
			]
		);

		$notices = ElasticPress\AdminNotices::factory()->get_notices();

		$this->assertArrayHasKey( 'too_many_posts_on_term', $notices );
	}

	/**
	 * Tests that the admin notice with the scope 'site' appears only on the sub site when the plugin is network-activated.
	 *
	 * @group admin-notices
	 * @group skip-on-single-site
	 */
	public function test_notice_with_scope_site_shows_only_on_site() {
		global $pagenow, $tax;

		// set global variables.
		$pagenow = 'edit-tags.php';

		set_current_screen( 'edit-tags' );
		$tax = get_taxonomy( 'category' );

		$number_of_posts = ElasticPress\IndexHelper::factory()->get_index_default_per_page() + 10;
		$term            = $this->factory->term->create_and_get( array( 'taxonomy' => 'category' ) );
		$this->posts     = $this->factory->post->create_many(
			$number_of_posts,
			[
				'tax_input' => [
					'category' => [
						$term->term_id,
					],
				],
			]
		);

		add_action(
			'ep_admin_notices',
			function ( $notices ) {
				$notices['test_notice'] = [
					'type'    => 'error',
					'dismiss' => true,
					'html'    => 'Test notice',
				];

				return $notices;
			}
		);

		$notices = ElasticPress\AdminNotices::factory()->get_notices();
		$this->assertCount( 1, $notices );
		$this->assertArrayHasKey( 'too_many_posts_on_term', $notices );
	}

	/**
	 * Tests that the admin notice with the scope 'site' has no effect when WordPress is not on multisite mode.
	 *
	 * @group admin-notices
	 * @group skip-on-multi-site
	 */
	public function test_notice_with_scope_site_has_no_effect_on_non_multisite() {
		global $pagenow, $tax;

		// set global variables.
		$pagenow = 'edit-tags.php';

		set_current_screen( 'edit-tags' );
		$tax = get_taxonomy( 'category' );

		$number_of_posts = ElasticPress\IndexHelper::factory()->get_index_default_per_page() + 10;
		$term            = $this->factory->term->create_and_get( array( 'taxonomy' => 'category' ) );
		$this->posts     = $this->factory->post->create_many(
			$number_of_posts,
			[
				'tax_input' => [
					'category' => [
						$term->term_id,
					],
				],
			]
		);

		add_action(
			'ep_admin_notices',
			function ( $notices ) {
				$notices['test_notice'] = [
					'type'    => 'error',
					'dismiss' => true,
					'html'    => 'Test notice',
				];

				return $notices;
			}
		);

		$notices = ElasticPress\AdminNotices::factory()->get_notices();
		$this->assertArrayHasKey( 'too_many_posts_on_term', $notices );
		$this->assertArrayHasKey( 'test_notice', $notices );
	}

	/**
	 * Test the notice shown when an index cleanup failed after all its attempts
	 *
	 * @since 5.3.7
	 * @group admin-notices
	 */
	public function test_index_cleanup_failed_notice() {
		ElasticPress\Screen::factory()->set_current_screen( 'dashboard' );

		ElasticPress\AdminNotices::factory()->process_notices();
		$this->assertArrayNotHasKey( 'index_cleanup_failed', ElasticPress\AdminNotices::factory()->get_notices() );

		ElasticPress\Utils\add_failed_index_cleanup( 'unindexable_documents', get_current_blog_id() );

		ElasticPress\AdminNotices::factory()->process_notices();
		$notices = ElasticPress\AdminNotices::factory()->get_notices();
		$this->assertArrayHasKey( 'index_cleanup_failed', $notices );
		$this->assertStringContainsString( 'delete all data and start a fresh sync', $notices['index_cleanup_failed']['html'] );
		$this->assertTrue( $notices['index_cleanup_failed']['dismiss'] );

		// Once dismissed, it is not shown anywhere, including the ElasticPress dashboard.
		ElasticPress\AdminNotices::factory()->dismiss_notice( 'index_cleanup_failed' );

		ElasticPress\AdminNotices::factory()->process_notices();
		$this->assertArrayNotHasKey( 'index_cleanup_failed', ElasticPress\AdminNotices::factory()->get_notices() );

		// Once the index is recreated, it is gone, and a future failure shows it again.
		ElasticPress\Utils\remove_failed_index_cleanups( get_current_blog_id() );
		ElasticPress\Utils\add_failed_index_cleanup( 'unindexable_documents', get_current_blog_id() );

		ElasticPress\AdminNotices::factory()->process_notices();
		$this->assertArrayHasKey( 'index_cleanup_failed', ElasticPress\AdminNotices::factory()->get_notices() );
	}

	/**
	 * Utility function to set `ep_post_mapping_version_determined`
	 * as the wanted Mapping version.
	 *
	 * @return string
	 */
	public function ep_post_mapping_version_determined() {
		return ElasticPress\Indexables::factory()->get( 'post' )->get_mapping_name();
	}
}
