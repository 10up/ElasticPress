<?php
/**
 * Handles registering and storing feature instances
 *
 * @since  2.1
 * @package elasticpress
 */

namespace ElasticPress;

use ElasticPress\Utils;
use ElasticPress\FeatureRequirementsStatus;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Class for storing and managing features
 */
class Features {

	/**
	 * Stores all features that have been properly included (both active and inactive)
	 *
	 * @since  2.1
	 * @var array
	 */
	public $registered_features = [];

	/**
	 * Delete documents that would not be indexed anymore, after a feature or a setting was deactivated.
	 *
	 * The deletion runs once per site, in the admin, for users who can manage ElasticPress. This way,
	 * it runs in a request where the deactivated feature is not set up anymore. If Elasticsearch does not
	 * accept it, it is tried again later (see `Utils\get_index_cleanup_next_attempt()`). After the last
	 * attempt, a notice asks for a full sync.
	 *
	 * @since 5.3.7
	 */
	public function maybe_delete_unindexable_documents() {
		$pending = (int) Utils\get_option( 'ep_pending_unindexable_documents_deletion', 0 );
		if ( ! $pending || (int) get_option( 'ep_unindexable_documents_deleted', 0 ) >= $pending ) {
			return;
		}

		// Skip AJAX requests, like the Heartbeat, so a failing deletion is not sent every few seconds.
		if ( wp_doing_ajax() || ! current_user_can( Utils\get_capability() ) ) {
			return;
		}

		$retry = get_option( 'ep_unindexable_documents_deletion_retry', [] );
		if ( ! is_array( $retry ) || ( $retry['pending'] ?? 0 ) !== $pending ) {
			$retry = [
				'pending'      => $pending,
				'attempts'     => 0,
				'next_attempt' => 0,
			];
		}

		if ( $retry['next_attempt'] > time() ) {
			return;
		}

		// The last attempt did not finish, for example because the request timed out.
		if ( $retry['attempts'] && ! Utils\get_index_cleanup_next_attempt( $retry['attempts'] ) ) {
			$this->finish_unindexable_documents_deletion( $pending, false );
			return;
		}

		// Store the attempt first, so it is not sent again by concurrent requests, or if this one does not finish.
		++$retry['attempts'];
		$next_attempt          = Utils\get_index_cleanup_next_attempt( $retry['attempts'] );
		$retry['next_attempt'] = $next_attempt ? $next_attempt : time() + HOUR_IN_SECONDS;
		update_option( 'ep_unindexable_documents_deletion_retry', $retry, false );

		$post_indexable = Indexables::factory()->get( 'post' );
		$result         = $post_indexable ? $post_indexable->delete_unindexable_documents() : false;

		// A 404 means the index does not exist, so there is nothing to delete.
		$failed = is_wp_error( $result ) && 404 !== ( $result->get_error_data()['status'] ?? 0 );

		if ( $failed && $next_attempt ) {
			return;
		}

		$this->finish_unindexable_documents_deletion( $pending, ! $failed );
	}

	/**
	 * Mark the deletion of unindexable documents of the current site as finished.
	 *
	 * @since 5.3.7
	 * @param int  $pending   Timestamp of the deletion request.
	 * @param bool $succeeded Whether the deletion succeeded. If not, a notice asks for a full sync.
	 */
	protected function finish_unindexable_documents_deletion( int $pending, bool $succeeded ) {
		update_option( 'ep_unindexable_documents_deleted', $pending, false );
		delete_option( 'ep_unindexable_documents_deletion_retry' );

		if ( ! $succeeded ) {
			Utils\add_failed_index_cleanup( 'unindexable_documents', get_current_blog_id() );
		}
	}

	/**
	 * After a sync deletes and recreates the posts index of a site, there are no documents left to delete.
	 *
	 * @since 5.3.7
	 * @param array     $index_meta Index meta information.
	 * @param Indexable $indexable  Indexable object.
	 */
	public function clear_unindexable_documents_deletion( $index_meta, $indexable ) {
		if ( ! $indexable instanceof Indexable || 'post' !== $indexable->slug ) {
			return;
		}

		$pending = (int) Utils\get_option( 'ep_pending_unindexable_documents_deletion', 0 );
		if ( $pending ) {
			update_option( 'ep_unindexable_documents_deleted', $pending, false );
		}
		delete_option( 'ep_unindexable_documents_deletion_retry' );

		Utils\remove_failed_index_cleanups( get_current_blog_id() );
	}

	/**
	 * Initiate class actions
	 *
	 * @since 2.1
	 */
	public function setup() {
		// hooks order matters, make sure feature activation goes before features setup
		add_action( 'init', array( $this, 'handle_feature_activation' ), 0 );
		add_action( 'init', array( $this, 'setup_features' ), 0 );
		add_action( 'admin_init', array( $this, 'maybe_delete_unindexable_documents' ) );
		add_action( 'ep_sync_put_mapping', array( $this, 'clear_unindexable_documents_deletion' ), 10, 2 );
	}

	/**
	 * Get all registered feature groups.
	 *
	 * This centralizes group definitions and allows extensibility via a filter.
	 *
	 * @since 5.3.0
	 * @return array Array of group slugs and their labels.
	 */
	public function get_feature_groups() {
		$groups = [
			'core-search'         => [
				'label' => esc_html__( 'Core Search', 'elasticpress' ),
			],
			'live-search'         => [
				'label' => esc_html__( 'Live Search', 'elasticpress' ),
			],
			'indexing-options'    => [
				'label' => esc_html__( 'Indexing Options', 'elasticpress' ),
			],
			'woocommerce'         => [
				'label' => esc_html__( 'WooCommerce', 'elasticpress' ),
			],
			'third-party-plugins' => [
				'label' => esc_html__( 'Third Party Plugins', 'elasticpress' ),
			],
		];
		/**
		 * Filter available groups.
		 *
		 * @hook ep_feature_groups
		 * @since 5.3.0
		 * @param  {array} $groups Current groups
		 * @return {array} New groups
		 */
		return apply_filters( 'ep_feature_groups', $groups );
	}

	/**
	 * Activate a feature
	 *
	 * @param string $slug   Feature slug
	 * @param string $target Whether to update a feature settings' draft or current
	 * @since 2.2, 5.0.0 added $target
	 */
	public function activate_feature( $slug, $target = 'current' ) {
		$this->update_feature( $slug, array( 'active' => true ), true, $target );
	}

	/**
	 * Deactivate a feature
	 *
	 * @param  string $slug Feature slug
	 * @param  bool   $force Whether to force deactivation
	 * @since  2.2
	 */
	public function deactivate_feature( $slug, $force = true ) {
		$this->update_feature( $slug, array( 'active' => false ), $force );
	}

	/**
	 * Registers a feature for use in ElasticPress
	 *
	 * @param  Feature $feature An instance of the Feature class
	 * @since  3.0
	 * @return boolean
	 */
	public function register_feature( Feature $feature ) {
		$this->registered_features[ $feature->slug ] = $feature;
		return true;
	}

	/**
	 * Easy access function to get a Feature object from a slug
	 *
	 * @param  string $slug Feature slug
	 * @since  2.1
	 * @return Feature
	 */
	public function get_registered_feature( $slug ) {
		if ( empty( $this->registered_features[ $slug ] ) ) {
			return false;
		}

		return $this->registered_features[ $slug ];
	}

	/**
	 * Activate or deactivate a feature
	 *
	 * @param  string $slug     Feature slug
	 * @param  array  $settings Array of settings
	 * @param  bool   $force    Whether to force activate/deactivate
	 * @param  string $target   Whether to update a feature settings' draft or current. Changing current will also save the draft.
	 * @since  2.2, 5.0.0 added $target
	 * @return array|bool
	 */
	public function update_feature( $slug, $settings, $force = true, $target = 'current' ) {
		/**
		 * Get the feature being saved.
		 */
		$feature = $this->get_registered_feature( $slug );

		if ( empty( $feature ) ) {
			return false;
		}

		/**
		 * Get whether the feature was already active, and the value of the
		 * setting that requires a reindex, if it exists.
		 */
		$was_active  = $feature->is_active();
		$setting_was = $feature->get_reindex_setting();

		/**
		 * Prepare settings
		 */
		$saved_settings   = 'draft' === $target ? $this->get_feature_settings_draft() : $this->get_feature_settings();
		$feature_settings = isset( $saved_settings[ $slug ] ) ? $saved_settings[ $slug ] : [ 'force_inactive' => false ];

		$new_feature_settings = wp_parse_args(
			$feature->default_settings,
			[
				'active'         => false,
				'force_inactive' => false,
			]
		);
		$new_feature_settings = wp_parse_args( $feature_settings, $new_feature_settings );
		$new_feature_settings = wp_parse_args( $settings, $new_feature_settings );

		$new_feature_settings['active']         = (bool) $new_feature_settings['active'];
		$new_feature_settings['force_inactive'] = $new_feature_settings['active'] ? false : (bool) $new_feature_settings['force_inactive'];

		/**
		 * Flag if the feature was deactivated by a forced update.
		 */
		if ( $force && $was_active && ! $new_feature_settings['active'] ) {
			$new_feature_settings['force_inactive'] = true;
		}

		/**
		 * Save the settings.
		 */
		$new_settings = wp_parse_args( [ $slug => $new_feature_settings ], $saved_settings );
		$new_settings = apply_filters( 'ep_sanitize_feature_settings', $new_settings, $feature );

		Utils\update_option( 'ep_feature_settings_draft', $new_settings );

		// This is as far as we go if saving just a draft
		if ( 'draft' === $target ) {
			return true;
		}

		Utils\update_option( 'ep_feature_settings', $new_settings );

		/**
		 * Prepare response.
		 */
		$is_active = $new_settings[ $slug ]['active'];

		$data = array(
			'active'  => $is_active,
			'reindex' => false,
			'setting' => '',
		);

		/**
		 * If the feature requires reindexing on activation, return whether
		 * reindexing is required.
		 */
		if ( $is_active && ! $was_active ) {
			if ( ! empty( $feature->requires_install_reindex ) ) {
				$data['reindex'] = true;
			}

			$feature->post_activation();
		}
		if ( $was_active && ! $is_active && method_exists( $feature, 'post_deactivation' ) ) {
			$feature->post_deactivation();
		}

		/**
		 * If the feature has a setting that requires reindexing, return
		 * whether reindexing is required and the new value of the setting.
		 */
		$setting    = $feature->setting_requires_install_reindex;
		$setting_is = '';

		if ( $setting ) {
			$setting_is = ! empty( $new_settings[ $slug ][ $setting ] )
				? $new_settings[ $slug ][ $setting ]
				: '';

			$data['setting'] = $setting_is;

			/**
			 * If the setting has changed, a reindex is required.
			 */
			if ( $is_active && $setting_is && $setting_is !== $setting_was ) {
				$data['reindex'] = true;
			}
		}

		/**
		 * Documents indexed because of the feature, or of its setting, are deleted later.
		 *
		 * @see Features::maybe_delete_unindexable_documents()
		 */
		if ( $was_active && ( ! $is_active || ( $setting_was && ! $setting_is ) ) ) {
			Utils\update_option( 'ep_pending_unindexable_documents_deletion', time() );
		}

		/**
		 * Fires after activating, inactivating, or just updating a feature.
		 *
		 * @hook ep_after_update_feature
		 * @param  {string} $feature Feature slug
		 * @param  {array} $settings Feature settings
		 * @param  {array} $data Feature activation data
		 *
		 * @since 3.5.5
		 */
		do_action(
			'ep_after_update_feature',
			$slug,
			$settings,
			$data
		);

		return $data;
	}

	/**
	 * When plugins are adjusted, we need to determine how to activate/deactivate features
	 *
	 * @since 2.2
	 */
	public function handle_feature_activation() {
		/**
		 * Give a chance to features to modify each other's requirements status before the activation is handled.
		 */
		foreach ( $this->registered_features as $feature ) {
			$feature->pre_handle_feature_activation();
		}

		/**
		 * Save our current requirement statuses for later
		 */
		$old_requirement_statuses = Utils\get_option( 'ep_feature_requirement_statuses', false );

		$new_requirement_statuses = [];

		foreach ( $this->registered_features as $slug => $feature ) {
			$status                            = $feature->requirements_status();
			$new_requirement_statuses[ $slug ] = (int) $status->get_code();
		}

		$is_wp_cli = defined( 'WP_CLI' ) && \WP_CLI;

		if ( $is_wp_cli || is_admin() ) {
			Utils\update_option( 'ep_feature_requirement_statuses', $new_requirement_statuses );
		}

		/**
		 * If feature settings aren't created, let's create them and finish
		 */

		$feature_settings = Utils\get_option( 'ep_feature_settings', false );

		if ( false === $feature_settings ) {
			$registered_features = $this->registered_features;

			foreach ( $registered_features as $slug => $feature ) {
				if ( FeatureRequirementsStatus::AUTO_ENABLED === $feature->requirements_status()->get_code() ) {
					$this->activate_feature( $slug );
				}
			}

			/**
			 * Nothing else to do since we are doing initial activation
			 */
			return;
		}

		/**
		 * If a requirement status changes, we need to handle that by activating/deactivating/showing notification
		 */

		if ( ( ! $is_wp_cli && ! is_admin() ) || empty( $old_requirement_statuses ) ) {
			return;
		}

		foreach ( $new_requirement_statuses as $slug => $code ) {
			$feature = $this->get_registered_feature( $slug );

			// If a feature is forced inactive, do nothing
			$feature_settings = $feature->get_settings();
			if ( is_array( $feature_settings ) && ! empty( $feature_settings['force_inactive'] ) ) {
				continue;
			}

			// By default we will activate the feature in the current settings. If it requires a sync, we'll only update the draft
			$activate_feature_target = 'current';

			// This is a new feature
			if ( ! isset( $old_requirement_statuses[ $slug ] ) ) {
				if ( FeatureRequirementsStatus::AUTO_ENABLED === $code ) {
					if ( $feature->requires_install_reindex ) {
						$activate_feature_target = 'draft';
						Utils\update_option( 'ep_feature_auto_activated_sync', sanitize_text_field( $slug ) );
					}

					$this->activate_feature( $slug, $activate_feature_target );
				}
			} elseif (
				$old_requirement_statuses[ $slug ] !== $code
					&& in_array(
						$code,
						[ FeatureRequirementsStatus::AUTO_ENABLED, FeatureRequirementsStatus::FORCE_DISABLED ],
						true
					)
				) {
				// This feature has an "ok" code when it did not before
				$active = ( FeatureRequirementsStatus::AUTO_ENABLED === $code );

				if ( ! $feature->is_active() && $active ) {
					// Need to activate and maybe set a sync notice
					if ( $feature->requires_install_reindex ) {
						$activate_feature_target = 'draft';
						Utils\update_option( 'ep_feature_auto_activated_sync', sanitize_text_field( $slug ) );
					}

					$this->activate_feature( $slug, $activate_feature_target );
				} elseif ( $feature->is_active() && ! $active ) {
					// Just deactivate, don't force
					$this->deactivate_feature( $slug, false );
				}
			}
		}
	}

	/**
	 * Set up all active features
	 *
	 * @since  2.1
	 */
	public function setup_features() {
		/**
		 * Fires before features are setup
		 *
		 * @hook ep_setup_features
		 * @since  2.1
		 */
		do_action( 'ep_setup_features' );

		/**
		 * Activate the post indexable regardless of whether the Post Search
		 * feature is enabled, so posts continue to sync to Elasticsearch.
		 */
		Indexables::factory()->activate( 'post' );

		foreach ( $this->registered_features as $feature ) {
			$feature->set_i18n_strings();

			$required_features            = (array) $feature->get_required_feature();
			$are_required_features_active = true;
			foreach ( $required_features as $required_feature ) {
				if ( ! $this->get_registered_feature( $required_feature )->is_active() ) {
					$are_required_features_active = false;
					break;
				}
			}

			$should_setup = $feature->is_active()
				&& $are_required_features_active
				&& ! in_array(
					$feature->requirements_status()->get_code(),
					[ FeatureRequirementsStatus::FORCE_DISABLED, FeatureRequirementsStatus::TEMPORARILY_DISABLED ],
					true
				);

			/**
			 * Filter whether the feature should be setup.
			 *
			 * @since 5.3.0
			 * @hook ep_should_setup_feature
			 * @param {bool} $should_setup Whether the feature should be setup.
			 * @param {Feature} $feature The feature object.
			 * @return {bool} New should_setup value.
			 */
			if ( apply_filters( 'ep_should_setup_feature', $should_setup, $feature ) ) {
				$feature->setup();
			}
		}
	}

	/**
	 * Return current features settings
	 *
	 * @since 5.0.0
	 * @return false|array
	 */
	public function get_feature_settings() {
		return Utils\get_option( 'ep_feature_settings', false );
	}

	/**
	 * Get features settings draft
	 *
	 * @since 5.0.0
	 * @return false|array
	 */
	public function get_feature_settings_draft() {
		return Utils\get_option( 'ep_feature_settings_draft', false );
	}

	/**
	 * Apply settings draft (if present)
	 *
	 * @since 5.0.0
	 */
	public function apply_draft_feature_settings() {
		$draft_settings = Utils\get_option( 'ep_feature_settings_draft', false );
		if ( ! $draft_settings ) {
			return;
		}

		foreach ( $draft_settings as $feature => $settings ) {
			$this->update_feature( $feature, $settings );
		}
		$this->setup_features();

		Utils\delete_option( 'ep_feature_settings_draft' );
	}

	/**
	 * Return singleton instance of class
	 *
	 * @return object
	 * @since 2.1
	 */
	public static function factory() {
		static $instance = false;

		if ( ! $instance ) {
			$instance = new self();
			$instance->setup();
		}

		return $instance;
	}
}
