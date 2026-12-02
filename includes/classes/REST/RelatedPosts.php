<?php
/**
 * Related Posts REST API Controller
 *
 * @since 5.0.0
 * @package elasticpress
 */

namespace ElasticPress\REST;

use ElasticPress\Features;

/**
 * Related Posts API controller class.
 *
 * @since 5.0.0
 * @package elasticpress
 */
class RelatedPosts {

	/**
	 * Register routes.
	 *
	 * Registers the route using its own endpoint and the previous core
	 * endpoint, for backwards compatibility.
	 *
	 * @return void
	 */
	public function register_routes() {
		$args = [
			'args'                => $this->get_args(),
			'callback'            => [ $this, 'get_posts' ],
			'methods'             => 'GET',
			'permission_callback' => [ $this, 'check_permission' ],
		];

		register_rest_route( 'elasticpress/v1', 'related-posts/(?P<id>[0-9]+)', $args );
		register_rest_route( 'wp/v2', 'posts/(?P<id>[0-9]+)/related', $args );
	}

	/**
	 * Check that the post exists and the current user can see it.
	 *
	 * Anyone can get related posts for a publicly viewable post. Other posts (drafts,
	 * private posts, etc.) need the `read_post` capability, which keeps the block
	 * preview working in the editor. Posts the user cannot see get the same response
	 * as posts that do not exist, so the endpoint does not reveal them.
	 *
	 * @since 5.3.7
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return true|\WP_Error
	 */
	public function check_permission( \WP_REST_Request $request ) {
		$post = get_post( (int) $request->get_param( 'id' ) );

		if ( $post && ( is_post_publicly_viewable( $post ) || current_user_can( 'read_post', $post->ID ) ) ) {
			return true;
		}

		return new \WP_Error(
			'rest_post_invalid_id',
			__( 'Invalid post ID.', 'elasticpress' ),
			[ 'status' => 404 ]
		);
	}

	/**
	 * Get args schema.
	 *
	 * @return array
	 */
	public function get_args() {
		return [
			'id'     => [
				'description' => __( 'ID of the post to get related posts for.', 'elasticpress' ),
				'required'    => true,
				'type'        => 'integer',
			],
			'number' => [
				'default'     => 5,
				'description' => __( 'Number of related posts to return.', 'elasticpress' ),
				'maximum'     => 100,
				'minimum'     => 1,
				'required'    => false,
				'type'        => 'integer',
			],
		];
	}

	/**
	 * Get posts.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return \WP_REST_Response
	 */
	public function get_posts( \WP_REST_Request $request ) {
		$id     = $request->get_param( 'id' );
		$number = $request->get_param( 'number' );
		$posts  = Features::factory()->get_registered_feature( 'related_posts' )->find_related( $id, $number );

		$prepared_posts = [];

		if ( ! empty( $posts ) ) {
			foreach ( $posts as $post ) {
				$prepared_post = [];

				$prepared_post['id']           = $post->ID;
				$prepared_post['link']         = get_permalink( $post->ID );
				$prepared_post['status']       = $post->post_status;
				$prepared_post['title']        = [
					'raw'      => $post->post_title,
					'rendered' => get_the_title( $post->ID ),
				];
				$prepared_post['author']       = (int) $post->post_author;
				$prepared_post['parent']       = (int) $post->post_parent;
				$prepared_post['menu_order']   = (int) $post->menu_order;
				$prepared_post['content']      = [
					'rendered' => post_password_required( $post ) ? '' : apply_filters( 'the_content', $post->post_content ),
				];
				$prepared_post['date']         = $post->post_date;
				$prepared_post['date_gmt']     = $post->post_date_gmt;
				$prepared_post['modified']     = $post->post_modified;
				$prepared_post['modified_gmt'] = $post->post_modified_gmt;

				$prepared_posts[] = $prepared_post;
			}
		}

		$response = new \WP_REST_Response();
		$response->set_data( $prepared_posts );

		return $response;
	}
}
