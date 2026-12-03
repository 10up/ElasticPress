<?php
/**
 * Test the upgrade routines
 *
 * @since 5.3.7
 * @package elasticpress
 */

namespace ElasticPressTest;

use ElasticPress\Elasticsearch;
use ElasticPress\Features;
use ElasticPress\Indexables;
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

	/**
	 * Test that the 5.3.7 routine replaces indexed post passwords
	 *
	 * @group upgrades
	 */
	public function test_upgrade_5_3_7_replaces_indexed_post_passwords() {
		Features::factory()->activate_feature( 'protected_content' );
		Features::factory()->setup_features();

		$indexable = Indexables::factory()->get( 'post' );

		$post_id = $this->ep_factory->post->create( [ 'post_password' => 'my-secret' ] );

		// Store the password like versions before 5.3.7 did.
		$document                  = $indexable->get( $post_id );
		$document['post_password'] = 'my-secret';
		Elasticsearch::factory()->index_document( $indexable->get_index_name(), 'post', $document );
		Elasticsearch::factory()->refresh_indices();
		$this->assertSame( 'my-secret', $indexable->get( $post_id )['post_password'] );

		$upgrades = new Upgrades();
		$upgrades->upgrade_5_3_7();

		// Users who can't manage ElasticPress don't trigger the replacement.
		wp_set_current_user( $this->factory->user->create( [ 'role' => 'editor' ] ) );
		$upgrades->maybe_replace_indexed_post_passwords();
		Elasticsearch::factory()->refresh_indices();
		$this->assertSame( 'my-secret', $indexable->get( $post_id )['post_password'] );

		wp_set_current_user( $this->factory->user->create( [ 'role' => 'administrator' ] ) );
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}
		$request_urls = [];
		$save_url     = function ( $url ) use ( &$request_urls ) {
			$request_urls[] = $url;
			return $url;
		};
		add_filter( 'ep_pre_request_url', $save_url );

		$upgrades->maybe_replace_indexed_post_passwords();

		remove_filter( 'ep_pre_request_url', $save_url );

		// The update is sent to run in the background.
		$update_urls = preg_grep( '/_update_by_query/', $request_urls );
		$this->assertCount( 1, $update_urls );
		$this->assertStringEndsWith( '_update_by_query?conflicts=proceed&wait_for_completion=false', current( $update_urls ) );

		// The update runs in the background.
		for ( $i = 0; $i < 20; $i++ ) {
			Elasticsearch::factory()->refresh_indices();
			if ( 'my-secret' !== $indexable->get( $post_id )['post_password'] ) {
				break;
			}
			usleep( 250000 );
		}

		$this->assertSame( '1', $indexable->get( $post_id )['post_password'] );

		// The replacement runs only once.
		$this->assertFalse( \ElasticPress\Utils\get_option( 'ep_pending_post_passwords_replacement' ) );
	}

	/**
	 * Test that a password replacement Elasticsearch does not accept is tried again later, up to 5 times, and then a full sync is asked for
	 *
	 * @group upgrades
	 */
	public function test_post_passwords_replacement_retries_and_gives_up() {
		$this->activate_protected_content();
		$this->log_in_as_manager();
		Utils\update_option( 'ep_pending_post_passwords_replacement', true );

		$requests = $this->answer_requests_to( '_update_by_query', 500 );
		$upgrades = new Upgrades();
		$sites    = count( $this->get_network_sites() );

		for ( $attempt = 1; $attempt <= 5; $attempt++ ) {
			$upgrades->maybe_replace_indexed_post_passwords();
			$this->assertSame( $attempt * $sites, $requests->count, "Attempt {$attempt} was not sent." );

			// Nothing is sent before the next attempt is due.
			$upgrades->maybe_replace_indexed_post_passwords();
			$this->assertSame( $attempt * $sites, $requests->count );

			if ( $attempt < 5 ) {
				$this->assertSame( [], Utils\get_failed_index_cleanups() );
				$this->make_next_replacement_attempt_due();
			}
		}

		// After the 5th failure, it is not tried again and a full sync is asked for.
		$this->assertEqualsCanonicalizing( $this->get_network_sites(), Utils\get_failed_index_cleanups()['post_passwords'] );
		$this->assertFalse( Utils\get_option( 'ep_pending_post_passwords_replacement' ) );

		$upgrades->maybe_replace_indexed_post_passwords();
		$this->assertSame( 5 * $sites, $requests->count );
	}

	/**
	 * Test that the waiting time between attempts grows
	 *
	 * @group upgrades
	 */
	public function test_post_passwords_replacement_waits_longer_after_each_failure() {
		$this->activate_protected_content();
		$this->log_in_as_manager();
		Utils\update_option( 'ep_pending_post_passwords_replacement', true );
		$this->answer_requests_to( '_update_by_query', 429 );

		$expected_waits = [ 30 * MINUTE_IN_SECONDS, 2 * HOUR_IN_SECONDS, 12 * HOUR_IN_SECONDS, DAY_IN_SECONDS ];
		foreach ( $expected_waits as $expected_wait ) {
			( new Upgrades() )->maybe_replace_indexed_post_passwords();

			$state = Utils\get_option( 'ep_pending_post_passwords_replacement' );
			$this->assertEqualsWithDelta( time() + $expected_wait, $state['next_attempt'], 5 );

			$this->make_next_replacement_attempt_due();
		}
	}

	/**
	 * Test that a missing index counts as done, without asking for a full sync
	 *
	 * @group upgrades
	 */
	public function test_post_passwords_replacement_without_index() {
		$this->activate_protected_content();
		$this->log_in_as_manager();
		Utils\update_option( 'ep_pending_post_passwords_replacement', true );

		$requests = $this->answer_requests_to( '_update_by_query', 404 );

		( new Upgrades() )->maybe_replace_indexed_post_passwords();

		$this->assertSame( count( $this->get_network_sites() ), $requests->count );
		$this->assertFalse( Utils\get_option( 'ep_pending_post_passwords_replacement' ) );
		$this->assertSame( [], Utils\get_failed_index_cleanups() );
	}

	/**
	 * Test that AJAX requests, like the Heartbeat, do not send the replacement
	 *
	 * @group upgrades
	 */
	public function test_post_passwords_replacement_skips_ajax() {
		$this->activate_protected_content();
		$this->log_in_as_manager();
		Utils\update_option( 'ep_pending_post_passwords_replacement', true );

		$requests = $this->answer_requests_to( '_update_by_query', 200 );
		add_filter( 'wp_doing_ajax', '__return_true' );

		( new Upgrades() )->maybe_replace_indexed_post_passwords();

		remove_filter( 'wp_doing_ajax', '__return_true' );

		$this->assertSame( 0, $requests->count );
		$this->assertNotEmpty( Utils\get_option( 'ep_pending_post_passwords_replacement' ) );
	}

	/**
	 * Test that, if the last attempt for a site did not finish (a timeout, for example), a full sync is asked for without sending it again
	 *
	 * @group upgrades
	 */
	public function test_post_passwords_replacement_gives_up_after_unfinished_last_attempt() {
		$this->activate_protected_content();
		$this->log_in_as_manager();
		Utils\update_option(
			'ep_pending_post_passwords_replacement',
			[
				'sites'        => [ get_current_blog_id() => 5 ],
				'next_attempt' => time() - 1,
			]
		);

		$requests = $this->answer_requests_to( '_update_by_query', 500 );

		( new Upgrades() )->maybe_replace_indexed_post_passwords();

		$this->assertSame( 0, $requests->count );
		$this->assertSame( [ 'post_passwords' => [ get_current_blog_id() ] ], Utils\get_failed_index_cleanups() );
		$this->assertFalse( Utils\get_option( 'ep_pending_post_passwords_replacement' ) );
	}

	/**
	 * Test that, on a network, up to 10 sites are handled per request, and the rest in the next requests
	 *
	 * @group upgrades
	 * @group skip-on-single-site
	 */
	public function test_post_passwords_replacement_in_batches() {
		if ( ! defined( 'EP_IS_NETWORK' ) || ! EP_IS_NETWORK ) {
			$this->markTestSkipped( 'Only for network activated multisite.' );
		}

		$this->factory->blog->create_many( 11 - count( $this->get_network_sites() ) + 1 );
		$sites = $this->get_network_sites();
		$this->assertGreaterThan( 10, count( $sites ) );

		$this->activate_protected_content();
		$this->log_in_as_manager();
		Utils\update_option( 'ep_pending_post_passwords_replacement', true );

		$requests = $this->answer_requests_to( '_update_by_query', 200 );
		$upgrades = new Upgrades();

		$upgrades->maybe_replace_indexed_post_passwords();
		$this->assertSame( 10, $requests->count );
		$this->assertCount( count( $sites ) - 10, Utils\get_option( 'ep_pending_post_passwords_replacement' )['sites'] );

		$upgrades->maybe_replace_indexed_post_passwords();
		$this->assertSame( count( $sites ), $requests->count );
		$this->assertFalse( Utils\get_option( 'ep_pending_post_passwords_replacement' ) );
	}

	/**
	 * Test that, without Protected Content, documents with a password are left to the deletion of documents that are not indexable anymore
	 *
	 * @group upgrades
	 */
	public function test_post_passwords_replacement_without_protected_content() {
		$this->log_in_as_manager();
		Utils\update_option( 'ep_pending_post_passwords_replacement', true );

		$requests = $this->answer_requests_to( '_update_by_query', 200 );

		( new Upgrades() )->maybe_replace_indexed_post_passwords();

		$this->assertSame( 0, $requests->count );
		$this->assertFalse( Utils\get_option( 'ep_pending_post_passwords_replacement' ) );
	}

	/**
	 * Test that, without Protected Content, passwords are still replaced if code changes what the deletion deletes
	 *
	 * @group upgrades
	 */
	public function test_post_passwords_replacement_without_protected_content_and_filtered_deletion() {
		$this->log_in_as_manager();
		Utils\update_option( 'ep_pending_post_passwords_replacement', true );

		$requests = $this->answer_requests_to( '_update_by_query', 200 );
		add_filter( 'ep_post_unindexable_documents_query', '__return_empty_array' );

		( new Upgrades() )->maybe_replace_indexed_post_passwords();

		remove_filter( 'ep_post_unindexable_documents_query', '__return_empty_array' );

		$this->assertSame( count( $this->get_network_sites() ), $requests->count );
		$this->assertFalse( Utils\get_option( 'ep_pending_post_passwords_replacement' ) );
	}

	/**
	 * Test that deleting and recreating the posts index of a site in a sync clears its password replacement
	 *
	 * @group upgrades
	 */
	public function test_sync_put_mapping_clears_post_passwords_replacement() {
		Utils\update_option(
			'ep_pending_post_passwords_replacement',
			[
				'sites'        => [ get_current_blog_id() => 2 ],
				'next_attempt' => time() + HOUR_IN_SECONDS,
			]
		);
		Utils\add_failed_index_cleanup( 'post_passwords', get_current_blog_id() );

		do_action( 'ep_sync_put_mapping', [], Indexables::factory()->get( 'post' ), true );

		$this->assertFalse( Utils\get_option( 'ep_pending_post_passwords_replacement' ) );
		$this->assertSame( [], Utils\get_failed_index_cleanups() );
	}

	/**
	 * Activate Protected Content, which the password replacement needs.
	 */
	protected function activate_protected_content() {
		Features::factory()->activate_feature( 'protected_content' );
		Features::factory()->setup_features();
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
	 * Get the IDs of the sites handled by the password replacement.
	 *
	 * @return int[]
	 */
	protected function get_network_sites(): array {
		if ( ! defined( 'EP_IS_NETWORK' ) || ! EP_IS_NETWORK ) {
			return [ get_current_blog_id() ];
		}

		return array_map(
			'intval',
			get_sites(
				[
					'fields' => 'ids',
					'number' => 0,
				]
			)
		);
	}

	/**
	 * Answer requests whose URL contains a string with an HTTP status, without sending them.
	 *
	 * @param string $url_part Part of the URL.
	 * @param int    $status   HTTP status code.
	 * @return object Object whose `count` property has the number of answered requests.
	 */
	protected function answer_requests_to( string $url_part, int $status ) {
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
					'body'     => '{}',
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
	 * Make the next attempt of the password replacement due now.
	 */
	protected function make_next_replacement_attempt_due() {
		$state                 = Utils\get_option( 'ep_pending_post_passwords_replacement' );
		$state['next_attempt'] = time() - 1;
		Utils\update_option( 'ep_pending_post_passwords_replacement', $state );
	}
}
