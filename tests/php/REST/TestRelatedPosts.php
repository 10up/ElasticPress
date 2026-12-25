<?php
/**
 * Test the Related Posts REST controller
 *
 * @since 5.3.7
 * @package elasticpress
 */

namespace ElasticPressTest\REST;

use ElasticPress\Elasticsearch;
use ElasticPress\Features;
use ElasticPress\Indexables;

/**
 * TestRelatedPosts test class
 */
class TestRelatedPosts extends \ElasticPressTest\BaseTestCase {
	/**
	 * Setup each test.
	 */
	public function set_up() {
		parent::set_up();

		Elasticsearch::factory()->delete_all_indices();
		Indexables::factory()->get( 'post' )->put_mapping();
		Indexables::factory()->get( 'post' )->sync_manager->reset_sync_queue();

		Features::factory()->activate_feature( 'related_posts' );
		Features::factory()->setup_features();

		// Start a new REST server, so the routes are registered with the feature active.
		$GLOBALS['wp_rest_server'] = null;
		rest_get_server();
	}

	/**
	 * Clean up after each test.
	 */
	public function tear_down() {
		$GLOBALS['wp_rest_server'] = null;

		parent::tear_down();
	}

	/**
	 * Test that anonymous visitors get related posts for a published post.
	 *
	 * @group rest
	 * @group rest-related-posts
	 * @group related-posts
	 */
	public function test_get_posts_returns_related_posts_for_published_posts() {
		$post_id    = $this->ep_factory->post->create( [ 'post_content' => 'findme related one' ] );
		$related_id = $this->ep_factory->post->create( [ 'post_content' => 'findme related two' ] );

		Elasticsearch::factory()->refresh_indices();

		wp_set_current_user( 0 );

		foreach ( [ "/elasticpress/v1/related-posts/{$post_id}", "/wp/v2/posts/{$post_id}/related" ] as $route ) {
			$response = rest_do_request( new \WP_REST_Request( 'GET', $route ) );

			$this->assertSame( 200, $response->get_status(), $route );
			$this->assertSame( [ $related_id ], wp_list_pluck( $response->get_data(), 'id' ), $route );
		}
	}

	/**
	 * Test that posts the visitor cannot see get the same 404 as posts that do not exist.
	 *
	 * @group rest
	 * @group rest-related-posts
	 * @group related-posts
	 */
	public function test_get_posts_returns_404_for_posts_the_user_cannot_see() {
		$this->ep_factory->post->create( [ 'post_content' => 'findme related public' ] );

		$non_public_ids = [
			'draft'   => $this->ep_factory->post->create(
				[
					'post_content' => 'findme related draft',
					'post_status'  => 'draft',
				]
			),
			'private' => $this->ep_factory->post->create(
				[
					'post_content' => 'findme related private',
					'post_status'  => 'private',
				]
			),
			'missing' => PHP_INT_MAX,
		];

		Elasticsearch::factory()->refresh_indices();

		$subscriber_id = $this->factory->user->create( [ 'role' => 'subscriber' ] );

		foreach ( [ 0, $subscriber_id ] as $user_id ) {
			wp_set_current_user( $user_id );

			foreach ( $non_public_ids as $type => $post_id ) {
				foreach ( [ "/elasticpress/v1/related-posts/{$post_id}", "/wp/v2/posts/{$post_id}/related" ] as $route ) {
					$response = rest_do_request( new \WP_REST_Request( 'GET', $route ) );

					$this->assertSame( 404, $response->get_status(), "{$type} post, user {$user_id}, {$route}" );
					$this->assertSame( 'rest_post_invalid_id', $response->get_data()['code'], "{$type} post, user {$user_id}, {$route}" );
				}
			}
		}
	}

	/**
	 * Test that users who can read a non-public post still get its related posts (block preview in the editor).
	 *
	 * @group rest
	 * @group rest-related-posts
	 * @group related-posts
	 */
	public function test_get_posts_allows_users_who_can_read_the_post() {
		$author_id = $this->factory->user->create( [ 'role' => 'author' ] );

		$draft_id = $this->ep_factory->post->create(
			[
				'post_author'  => $author_id,
				'post_content' => 'findme related draft',
				'post_status'  => 'draft',
			]
		);

		wp_set_current_user( $author_id );

		$response = rest_do_request( new \WP_REST_Request( 'GET', "/elasticpress/v1/related-posts/{$draft_id}" ) );

		$this->assertSame( 200, $response->get_status() );

		$other_author_id = $this->factory->user->create( [ 'role' => 'author' ] );
		wp_set_current_user( $other_author_id );

		$response = rest_do_request( new \WP_REST_Request( 'GET', "/elasticpress/v1/related-posts/{$draft_id}" ) );

		$this->assertSame( 404, $response->get_status() );
	}

	/**
	 * Test the limits of the `number` parameter.
	 *
	 * @group rest
	 * @group rest-related-posts
	 * @group related-posts
	 */
	public function test_get_posts_limits_number() {
		$post_id = $this->ep_factory->post->create( [ 'post_content' => 'findme related one' ] );

		Elasticsearch::factory()->refresh_indices();

		wp_set_current_user( 0 );

		$expected_statuses = [
			-1  => 400,
			0   => 400,
			1   => 200,
			100 => 200,
			101 => 400,
		];

		foreach ( $expected_statuses as $number => $status ) {
			$request = new \WP_REST_Request( 'GET', "/elasticpress/v1/related-posts/{$post_id}" );
			$request->set_param( 'number', $number );

			$this->assertSame( $status, rest_do_request( $request )->get_status(), "number={$number}" );
		}
	}
}
