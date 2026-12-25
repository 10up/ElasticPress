<?php
/**
 * Manage syncing of content between WP and Elasticsearch for Comments
 *
 * @since   3.6.0
 * @package elasticpress
 */

namespace ElasticPress\Indexable\Comment;

use ElasticPress\Elasticsearch;
use ElasticPress\IndexHelper;
use ElasticPress\Indexables;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Sync manager class
 */
class SyncManager extends \ElasticPress\SyncManager {
	/**
	 * Indexable slug
	 *
	 * @since 4.7.0
	 * @var   string
	 */
	public $indexable_slug = 'comment';

	/**
	 * Setup actions and filters
	 *
	 * @since 3.6.0
	 */
	public function setup() {
		if ( ! Elasticsearch::factory()->get_elasticsearch_version() ) {
			return;
		}

		if ( ! $this->can_index_site() ) {
			return;
		}

		add_action( 'wp_insert_comment', [ $this, 'action_sync_on_insert' ] );
		add_action( 'edit_comment', [ $this, 'action_sync_on_update' ] );
		add_action( 'transition_comment_status', [ $this, 'action_sync_on_transition_comment_status' ], 10, 3 );

		add_action( 'trashed_comment', [ $this, 'action_sync_on_delete' ] );
		add_action( 'deleted_comment', [ $this, 'action_sync_on_delete' ] );

		add_action( 'transition_post_status', [ $this, 'action_sync_on_transition_post_status' ], 10, 3 );
		add_action( 'untrashed_post_comments', [ $this, 'action_sync_post_comments' ] );

		add_action( 'added_comment_meta', [ $this, 'action_queue_meta_sync' ], 10, 2 );
		add_action( 'deleted_comment_meta', [ $this, 'action_queue_meta_sync' ], 10, 2 );
		add_action( 'updated_comment_meta', [ $this, 'action_queue_meta_sync' ], 10, 2 );

		// Clear index settings cache
		add_action( 'ep_update_index_settings', [ $this, 'clear_index_settings_cache' ] );
		add_action( 'ep_after_put_mapping', [ $this, 'clear_index_settings_cache' ] );
		add_action( 'ep_saved_weighting_configuration', [ $this, 'clear_index_settings_cache' ] );
	}

	/**
	 * Un-setup actions and filters (for multisite).
	 *
	 * @since 4.0
	 */
	public function tear_down() {
		remove_action( 'wp_insert_comment', [ $this, 'action_sync_on_insert' ] );
		remove_action( 'edit_comment', [ $this, 'action_sync_on_update' ] );
		remove_action( 'transition_comment_status', [ $this, 'action_sync_on_transition_comment_status' ] );
		remove_action( 'trashed_comment', [ $this, 'action_sync_on_delete' ] );
		remove_action( 'deleted_comment', [ $this, 'action_sync_on_delete' ] );
		remove_action( 'transition_post_status', [ $this, 'action_sync_on_transition_post_status' ] );
		remove_action( 'untrashed_post_comments', [ $this, 'action_sync_post_comments' ] );
		remove_action( 'added_comment_meta', [ $this, 'action_queue_meta_sync' ] );
		remove_action( 'deleted_comment_meta', [ $this, 'action_queue_meta_sync' ] );
		remove_action( 'updated_comment_meta', [ $this, 'action_queue_meta_sync' ] );

		// Clear index settings cache
		remove_action( 'ep_update_index_settings', [ $this, 'clear_index_settings_cache' ] );
		remove_action( 'ep_after_put_mapping', [ $this, 'clear_index_settings_cache' ] );
		remove_action( 'ep_saved_weighting_configuration', [ $this, 'clear_index_settings_cache' ] );
	}

	/**
	 * Sync ES index when new comments are saved
	 *
	 * @param int $comment_id Comment ID.
	 * @since 3.6.3
	 */
	public function action_sync_on_insert( $comment_id ) {
		if ( $this->kill_sync() ) {
			return;
		}

		$this->maybe_index_comment( $comment_id );
	}

	/**
	 * Sync ES index with changes to the comment being saved
	 *
	 * @param int $comment_id Comment ID.
	 * @since 3.6.0
	 */
	public function action_sync_on_update( $comment_id ) {
		if ( $this->kill_sync() ) {
			return;
		}

		if ( ! current_user_can( 'edit_comment', $comment_id ) ) {
			return;
		}

		$this->maybe_index_comment( $comment_id );
	}

	/**
	 * Sync ES index with changes to the comment status
	 *
	 * @param int|string $new_status The new comment status.
	 * @param int|string $old_status  The old comment status.
	 * @param WP_Comment $comment Comment object.
	 * @since 3.6.3
	 */
	public function action_sync_on_transition_comment_status( $new_status, $old_status, $comment ) {
		if ( $this->kill_sync() ) {
			return;
		}

		/*
		 * No capability check: WordPress already made the change, and the comment is synced from its
		 * current state. Changes made without a logged-in user (e.g. spam checks in cron jobs) must
		 * reach the index too, or comments that are not approved anymore stay searchable.
		 */
		$this->maybe_index_comment( $comment->comment_ID );
	}

	/**
	 * Delete comment from ES when deleted or trashed in WP
	 *
	 * @param int $comment_id Comment ID.
	 * @since 3.6.0
	 */
	public function action_sync_on_delete( $comment_id ) {
		if ( $this->kill_sync() ) {
			return;
		}

		/*
		 * No capability check: WordPress already made the change (authors can trash or unapprove
		 * comments on their own posts, and cron jobs delete old trashed comments), and removing a
		 * document from the index cannot expose anything.
		 */
		Indexables::factory()->get( 'comment' )->delete( $comment_id, false );
	}

	/**
	 * Sync the comments of a post when the post moves in or out of an indexable or a public status.
	 *
	 * Comments are indexed with the status of their post, and only for posts with an indexable
	 * status. Without this, comments of a post that is unpublished stay searchable. With Protected
	 * Content, non-public statuses are indexable too, so becoming public or not is checked as well.
	 *
	 * @since 5.3.7
	 * @param string   $new_status New post status.
	 * @param string   $old_status Old post status.
	 * @param \WP_Post $post       Post object.
	 */
	public function action_sync_on_transition_post_status( $new_status, $old_status, $post ) {
		if ( $new_status === $old_status || ! $post instanceof \WP_Post ) {
			return;
		}

		$indexable_post_statuses = Indexables::factory()->get( 'post' )->get_indexable_post_status();

		$indexable_changed = in_array( $new_status, $indexable_post_statuses, true ) !== in_array( $old_status, $indexable_post_statuses, true );
		$public_changed    = is_post_status_viewable( $new_status ) !== is_post_status_viewable( $old_status );

		if ( ! $indexable_changed && ! $public_changed ) {
			return;
		}

		$this->action_sync_post_comments( $post->ID );
	}

	/**
	 * Sync all the comments of a post.
	 *
	 * Also used after a post is restored from the trash: WordPress restores the status of its comments
	 * directly in the database, without the usual comment hooks, and after the post status changes.
	 *
	 * Like the posts of an edited term (see the post SyncManager's `action_edited_term()`), comments
	 * are only queued to be indexed if there are not more than the Content Items per Index Cycle,
	 * to avoid timeouts. Removing them is always done, in requests of that size, so comments of a
	 * post that is not public anymore never stay searchable: if they are not indexed again (the post
	 * is not public, but its status is indexable, as with Protected Content), they are removed.
	 *
	 * @since 5.3.7
	 * @param int $post_id Post ID.
	 */
	public function action_sync_post_comments( $post_id ) {
		if ( $this->kill_sync() ) {
			return;
		}

		$per_page                = max( 1, IndexHelper::factory()->get_index_default_per_page() );
		$indexable_post_statuses = Indexables::factory()->get( 'post' )->get_indexable_post_status();
		$post_status             = get_post_status( $post_id );

		// The post cannot have indexed comments anymore: remove them all.
		if ( ! in_array( $post_status, $indexable_post_statuses, true ) ) {
			$this->delete_post_comments( $post_id, $per_page );
			return;
		}

		// Without ep_skip_action_sync_post_comments callbacks, which receive every comment ID, one more ID
		// than the per-cycle limit is enough to know whether the comments are skipped.
		$limit       = has_filter( 'ep_skip_action_sync_post_comments' ) ? 0 : $per_page + 1;
		$comment_ids = $this->get_post_comment_ids( $post_id, $limit );

		if ( empty( $comment_ids ) ) {
			return;
		}

		// If there are more comments than the number set as Content Items per Index Cycle, skip them.
		$should_skip = count( $comment_ids ) > $per_page;

		/**
		 * Filter to allow skipping the indexing of a post's comments when the post status changes
		 *
		 * By default, they are skipped if there are more comments than the Content Items per Index Cycle,
		 * to avoid timeouts. Skipped comments are indexed in the next sync. If the post is not public,
		 * skipped comments are removed from the index instead.
		 *
		 * @hook ep_skip_action_sync_post_comments
		 * @since 5.3.7
		 * @param {bool}  $skip        Whether to skip indexing the comments.
		 * @param {int}   $post_id     Post ID.
		 * @param {array} $comment_ids IDs of the post's comments.
		 * @return {bool} New value of whether to skip indexing the comments
		 */
		if ( apply_filters( 'ep_skip_action_sync_post_comments', $should_skip, $post_id, $comment_ids ) ) {
			// Indexed comments still say their post is public: remove them, so they are not searchable.
			if ( ! is_post_status_viewable( $post_status ) ) {
				$this->delete_post_comments( $post_id, $per_page );
			}
			return;
		}

		foreach ( $comment_ids as $comment_id ) {
			$this->maybe_index_comment( $comment_id );
		}
	}

	/**
	 * Remove all the comments of a post from the index, in requests of the given size.
	 *
	 * @since 5.3.7
	 * @param int $post_id  Post ID.
	 * @param int $per_page Number of comments per request.
	 */
	protected function delete_post_comments( $post_id, $per_page ) {
		foreach ( array_chunk( $this->get_post_comment_ids( $post_id ), $per_page ) as $comment_ids ) {
			$this->delete_comments( $comment_ids );
		}
	}

	/**
	 * Get the IDs of all the comments of a post, from the database.
	 *
	 * @since 5.3.7
	 * @param int $post_id Post ID.
	 * @param int $limit   Maximum number of IDs. 0 means no limit.
	 * @return int[]
	 */
	protected function get_post_comment_ids( $post_id, $limit = 0 ) {
		return array_map(
			'intval',
			get_comments(
				[
					'post_id'                   => $post_id,
					'status'                    => 'all',
					'type'                      => 'all',
					'fields'                    => 'ids',
					'number'                    => $limit,
					'ep_integrate'              => false,
					'update_comment_meta_cache' => false,
					'update_comment_post_cache' => false,
				]
			)
		);
	}

	/**
	 * Remove comments from the index with a single bulk request.
	 *
	 * @since 5.3.7
	 * @param int[] $comment_ids Comment IDs.
	 */
	protected function delete_comments( array $comment_ids ) {
		$indexable = Indexables::factory()->get( 'comment' );
		$body      = '';

		foreach ( $comment_ids as $comment_id ) {
			/** This action is documented in includes/classes/Indexable.php */
			do_action( 'ep_delete_comment', $comment_id, 'comment' );

			$body .= wp_json_encode( [ 'delete' => [ '_id' => (string) $comment_id ] ] ) . "\n";
		}

		Elasticsearch::factory()->bulk_index( $indexable->get_index_name(), 'comment', $body );
	}

	/**
	 * When comment meta is updated/added/deleted, queue the comment for reindex
	 *
	 * @param int $meta_id    Meta ID.
	 * @param int $comment_id Comment ID.
	 * @since 3.6.0
	 */
	public function action_queue_meta_sync( $meta_id, $comment_id ) {
		if ( $this->kill_sync() ) {
			return;
		}

		if ( ! current_user_can( 'edit_comment_meta', $comment_id ) ) {
			return;
		}

		$this->maybe_index_comment( $comment_id );
	}

	/**
	 * Maybe index a comment
	 *
	 * Check if comment could be indexed.
	 *
	 * @param int $comment_id Comment ID.
	 * @since 3.6.0
	 */
	protected function maybe_index_comment( $comment_id ) {
		$comment = get_comment( $comment_id );

		if ( ! empty( $comment ) ) {

			$comment_status = $comment->comment_approved;
			$post_status    = get_post_status( $comment->comment_post_ID );

			$indexable_comment_statuses = Indexables::factory()->get( 'comment' )->get_indexable_comment_status();
			$indexable_post_statuses    = Indexables::factory()->get( 'post' )->get_indexable_post_status();

			$has_allowed_comment_status = [ 'all' ] === $indexable_comment_statuses ? true : in_array( $comment_status, $indexable_comment_statuses, true );
			$has_allowed_post_status    = in_array( $post_status, $indexable_post_statuses, true );

			if ( ! $has_allowed_comment_status || ! $has_allowed_post_status ) {
				$this->action_sync_on_delete( $comment_id );
			} else {
				$comment_type = $comment->comment_type;
				$post_type    = get_post_type( $comment->comment_post_ID );

				$indexable_comment_types = Indexables::factory()->get( 'comment' )->get_indexable_comment_types();
				$indexable_post_types    = Indexables::factory()->get( 'post' )->get_indexable_post_types();

				if ( in_array( $comment_type, $indexable_comment_types, true ) && in_array( $post_type, $indexable_post_types, true ) ) {
					/**
					 * Fire before comment is queued for syncing
					 *
					 * @hook ep_sync_comment_on_transition
					 * @since 3.6.0
					 * @param  {int} $comment_id Comment ID
					 */
					do_action( 'ep_sync_comment_on_transition', $comment_id );

					/**
					 * Filter to kill comment sync
					 *
					 * @hook ep_comment_sync_kill
					 * @since 3.6.0
					 * @param {bool} $skip True means kill sync for comment
					 * @param  {int} $comment_id Comment ID
					 * @return {boolean} New value
					 */
					if ( apply_filters( 'ep_comment_sync_kill', false, $comment_id ) ) {
						return;
					}

					$this->add_to_queue( $comment_id );
				}
			}
		}
	}
}
