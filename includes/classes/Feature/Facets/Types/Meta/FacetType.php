<?php
/**
 * Meta facet type
 *
 * @since 4.3.0
 * @package elasticpress
 */

namespace ElasticPress\Feature\Facets\Types\Meta;

use ElasticPress\Features;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Meta facet type class
 */
class FacetType extends \ElasticPress\Feature\Facets\FacetType {

	const TRANSIENT_PREFIX = 'ep_facet_meta_';

	/**
	 * Block instance.
	 *
	 * @var Block
	 */
	public $block;

	/**
	 * Setup hooks and filters for feature
	 */
	public function setup() {
		add_filter( 'ep_facet_query_filters', [ $this, 'add_query_filters' ] );
		add_filter( 'ep_facet_wp_query_aggs_facet', [ $this, 'set_wp_query_aggs' ] );

		add_action( 'ep_delete_post', [ $this, 'invalidate_meta_values_cache' ] );
		add_action( 'ep_after_index_post', [ $this, 'invalidate_meta_values_cache' ] );
		add_action( 'ep_after_bulk_index', [ $this, 'invalidate_meta_values_cache_after_bulk' ], 10, 2 );

		add_action( 'widgets_init', [ $this, 'register_widget' ] );

		$this->block = new Block();
		$this->block->setup();
	}

	/**
	 * Register meta facet widget
	 */
	public function register_widget() {
		register_widget( __NAMESPACE__ . '\\Widget' );
	}

	/**
	 * If we are doing `or` (any) matches, we need to remove filters from aggs.
	 *
	 * By default, all filters applied to the main query are also applied to the aggregations.
	 *
	 * @param array $query_args Query arguments
	 * @return array
	 */
	public function agg_filters( $query_args ) {
		_doing_it_wrong(
			__METHOD__,
			esc_html( 'Aggregation filters related to facet types are now managed by the main Facets class.' ),
			'ElasticPress 4.4.0'
		);

		return $query_args;
	}

	/**
	 * Get the facet filter name.
	 *
	 * @return string The filter name.
	 */
	public function get_filter_name(): string {
		/**
		 * Filter the facet filter name that's added to the URL
		 *
		 * @hook ep_facet_meta_filter_name
		 * @since 4.3.0
		 * @param   {string} Facet filter name
		 * @return  {string} New facet filter name
		 */
		return apply_filters( 'ep_facet_meta_filter_name', 'ep_meta_filter_' );
	}

	/**
	 * Get the facet filter type.
	 *
	 * @return string The filter name.
	 */
	public function get_filter_type(): string {
		/**
		 * Filter the facet filter type. Used by the Facet feature to organize filters.
		 *
		 * @hook ep_facet_filter_type
		 * @since 4.3.0
		 * @param   {string} Facet filter type
		 * @return  {string} New facet filter type
		 */
		return apply_filters( 'ep_facet_meta_filter_type', 'meta' );
	}

	/**
	 * Add meta fields to facets aggs
	 *
	 * @param array $facet_aggs Facet Aggs array.
	 * @since 4.3.0
	 * @return array
	 */
	public function set_wp_query_aggs( $facet_aggs ) {
		$facets_meta_fields = $this->get_facets_meta_fields();

		foreach ( $facets_meta_fields as $meta_field ) {
			/**
			 * Retrieve aggregations based on a custom field. This field must exist on the mapping.
			 * Values available out-of-the-box are:
			 * - raw (default)
			 * - long
			 * - double
			 * - boolean
			 * - date
			 * - datetime
			 * - time
			 *
			 * `meta.<field>.value` is *not* available, as that throws a `Fielddata is disabled on text fields by default` error.
			 *
			 * @since 4.3.0
			 * @hook ep_facet_meta_use_field
			 * @param {string} $es_field   The Elasticsearch field to use for this meta field
			 * @param {string} $meta_field The meta field key
			 * @return {string} The chosen ES field
			 */
			$facet_field = apply_filters( 'ep_facet_meta_use_field', 'raw', $meta_field );

			$facet_aggs[ $this->get_filter_name() . $meta_field ] = array(
				'terms' => array(
					/**
					 * Filter the number of different values (and their count) for the meta field returned by Elasticsearch.
					 *
					 * @since 4.3.0
					 * @hook ep_facet_meta_size
					 * @param {int}    $size  The number of different values. Default: 10000
					 * @param {string} $field The meta field
					 * @return {string} The new number of different values
					 */
					'size'  => apply_filters( 'ep_facet_meta_size', 10000, $meta_field ),
					'field' => 'meta.' . $meta_field . '.' . $facet_field,
				),
			);
		}

		return $facet_aggs;
	}

	/**
	 * DEPRECATED. Apply the facet selection to the main query.
	 *
	 * @param WP_Query $query WP Query
	 */
	public function facet_query( $query ) {
		_doing_it_wrong(
			__METHOD__,
			esc_html( 'Facet selections are now applied directly to the ES Query.' ),
			'ElasticPress 4.4.0'
		);

		$feature = Features::factory()->get_registered_feature( 'facets' );

		if ( ! $feature->is_facetable( $query ) ) {
			return;
		}

		$selected_filters = $feature->get_selected();

		if ( empty( $selected_filters ) || empty( $selected_filters[ $this->get_filter_type() ] ) ) {
			return;
		}

		$settings = wp_parse_args(
			$feature->get_settings(),
			array(
				'match_type' => 'all',
			)
		);

		$meta_query = (array) $query->get( 'meta_query', [] );

		$meta_fields = $selected_filters[ $this->get_filter_type() ];
		foreach ( $meta_fields as $meta_field => $values ) {
			$meta_query[] = [
				'key'      => $meta_field,
				'value'    => array_keys( $values['terms'] ),
				'compare'  => 'IN',
				'operator' => ( 'any' === $settings['match_type'] ) ? 'or' : 'and',
			];
		}

		if ( ! empty( $selected_filters[ $this->get_filter_type() ] ) && 'any' === $settings['match_type'] ) {
			$meta_query['relation'] = 'or';
		}

		$query->set( 'meta_query', $meta_query );
		$query->set( 'ignore_sticky_posts', true );
	}

	/**
	 * Add selected filters to the Facet filter in the ES query
	 *
	 * @since 4.4.0
	 * @param array $filters Current Facet filters
	 * @return array
	 */
	public function add_query_filters( $filters ) {
		$feature = Features::factory()->get_registered_feature( 'facets' );

		$selected_filters = $feature->get_selected();

		if ( empty( $selected_filters ) || empty( $selected_filters[ $this->get_filter_type() ] ) ) {
			return $filters;
		}

		/**
		 * Filter if EP should only filter by fields selected in facets. Defaults to true.
		 *
		 * @since 4.5.1
		 * @hook ep_facet_should_check_if_allowed
		 * @param {bool} $should_check Whether it should or not check fields
		 * @return {string} New value
		 */
		$should_check_if_allowed = apply_filters( 'ep_facet_should_check_if_allowed', true );
		if ( $should_check_if_allowed ) {
			$allowed_meta_fields = $this->get_facets_meta_fields();

			$meta_fields = array_filter(
				$selected_filters[ $this->get_filter_type() ],
				function ( $meta_field ) use ( $allowed_meta_fields ) {
					return in_array( $meta_field, $allowed_meta_fields, true );
				},
				ARRAY_FILTER_USE_KEY
			);
		} else {
			$meta_fields = $selected_filters[ $this->get_filter_type() ];
		}

		$match_type = $feature->get_match_type();

		foreach ( $meta_fields as $meta_field => $values ) {
			if ( 'any' === $match_type ) {
				$filters[] = [
					'terms' => [
						'meta.' . $meta_field . '.raw' => array_keys( $values['terms'] ),
					],
				];
			} else {
				foreach ( $values['terms'] as $meta_key => $bool ) {
					$filters[] = [
						'term' => [
							'meta.' . $meta_field . '.raw' => $meta_key,
						],
					];
				}
			}
		}

		return $filters;
	}

	/**
	 * Get all fields selected in all Facet blocks
	 *
	 * @return array
	 */
	public function get_facets_meta_fields() {
		$facets_meta_fields = [];

		$widget_block_instances = ( new \WP_Widget_Block() )->get_settings();
		foreach ( $widget_block_instances as $instance ) {
			if ( ! isset( $instance['content'] ) ) {
				continue;
			}

			if (
				false !== strpos( $instance['content'], 'elasticpress/facet-meta-range' )
				|| false === strpos( $instance['content'], 'elasticpress/facet-meta' )
			) {
				continue;
			}

			if ( ! preg_match_all( '/"facet":"(.*?)"/', $instance['content'], $matches ) ) {
				continue;
			}

			$facets_meta_fields = array_merge( $facets_meta_fields, $matches[1] );
		}

		// Get meta fields from classic widgets
		$widgets = get_option( 'widget_ep-facet-meta' );
		if ( is_array( $widgets ) ) {
			foreach ( $widgets as $widget ) {
				if ( ! is_array( $widget ) || empty( $widget['facet'] ) ) {
					continue;
				}
				$facets_meta_fields[] = $widget['facet'];
			}
		}

		if ( current_theme_supports( 'block-templates' ) ) {
			$facets_meta_fields = array_merge(
				$facets_meta_fields,
				$this->block_template_meta_fields( 'elasticpress/facet-meta' )
			);
		}

		if ( class_exists( '\Elementor\Plugin' ) ) {
			$facets_meta_fields = array_merge(
				$facets_meta_fields,
				$this->elementor_template_meta_fields( 'wp-widget-ep-facet-meta' )
			);
		}

		/**
		 * Filter meta fields to be used in aggregations.
		 *
		 * @since 4.3.0
		 * @hook ep_facet_meta_fields
		 * @param {string} $facets_meta_fields Array of meta field keys
		 * @return {string} The array of meta field keys
		 */
		return apply_filters( 'ep_facet_meta_fields', $facets_meta_fields );
	}

	/**
	 * Get all values for the a given meta field.
	 *
	 * Only values of published posts of searchable post types are returned. In block editor
	 * previews, values of posts the current user can read or edit are returned too.
	 *
	 * @since 4.3.0
	 * @since 5.3.7 Added the `$is_preview` parameter.
	 * @param string $meta_key   The meta field.
	 * @param bool   $is_preview Whether the values are for a block editor preview.
	 * @return array
	 */
	public function get_meta_values( string $meta_key, bool $is_preview = false ): array {
		/**
		 * Short-circuits the process of getting distinct meta values.
		 *
		 * Returning a non-null value will effectively short-circuit the function.
		 *
		 * @since 4.3.0
		 * @hook ep_facet_meta_custom_meta_values
		 * @param {null}   $meta_values Distinct meta values array
		 * @param {array}  $meta_key    Key of the field.
		 * @return {null|array} Distinct meta values array or `null` to keep default behavior.
		 */
		$custom_meta_values = apply_filters( 'ep_facet_meta_custom_meta_values', null, $meta_key );
		if ( null !== $custom_meta_values ) {
			return $custom_meta_values;
		}

		// Preview values depend on the current user, so they are not cached.
		if ( $is_preview ) {
			return $this->query_meta_values( $meta_key, true );
		}

		$transient_name = $this->get_meta_values_transient_name( $meta_key );

		$meta_values = get_transient( $transient_name );
		if ( ! $meta_values ) {
			$meta_values = $this->query_meta_values( $meta_key );
			set_transient( $transient_name, $meta_values );
		}

		return $meta_values;
	}

	/**
	 * Get the max length of each value in the facet.
	 *
	 * @since 5.3.7
	 * @param string $meta_key The meta field.
	 * @return int
	 */
	public function get_meta_value_max_length( string $meta_key ): int {
		/**
		 * Max length of each value in the facet.
		 *
		 * To set it to only display 3 characters of each value when the meta_key is `my_key`:
		 * ```
		 * add_filter(
		 *     'ep_facet_meta_value_max_strlen',
		 *     function( $length, $meta_key ) {
		 *         if ( 'my_key' !== $meta_key ) {
		 *             return $length;
		 *         }
		 *         return 3;
		 *     },
		 *     10,
		 *     3
		 * );
		 * ```
		 *
		 * Please note that this value is cached. After adding that code to your codebase you will need
		 * to clear WordPress's cache or save a post.
		 *
		 * @since 4.3.0
		 * @hook ep_facet_meta_value_max_strlen
		 * @param {int}    $length   Length of each value. Defaults to 100.
		 * @param {string} $meta_key Key of the field.
		 * @return {int} New length.
		 */
		return (int) apply_filters( 'ep_facet_meta_value_max_strlen', 100, $meta_key );
	}

	/**
	 * Get the Elasticsearch filter for the posts whose meta values can be listed.
	 *
	 * Published posts of searchable post types are always included. In block editor previews,
	 * private posts are included for users who can read them, drafts, pending, and scheduled
	 * posts for users who can edit them, and all posts of the current user.
	 *
	 * @since 5.3.7
	 * @param bool $is_preview Whether the values are for a block editor preview.
	 * @return array
	 */
	public function get_meta_values_posts_filter( bool $is_preview = false ): array {
		$search     = Features::factory()->get_registered_feature( 'search' );
		$post_types = array_values( (array) $search->get_searchable_post_types() );

		$should = [
			[ 'terms' => [ 'post_status' => array_values( get_post_stati( [ 'public' => true ] ) ) ] ],
		];

		if ( $is_preview && is_user_logged_in() ) {
			$private_statuses   = array_values( get_post_stati( [ 'private' => true ] ) );
			$protected_statuses = array_values( get_post_stati( [ 'protected' => true ] ) );

			foreach ( $post_types as $post_type ) {
				$post_type_object = get_post_type_object( $post_type );
				if ( ! $post_type_object ) {
					continue;
				}

				$statuses = [];
				if ( current_user_can( $post_type_object->cap->read_private_posts ) ) {
					$statuses = array_merge( $statuses, $private_statuses );
				}
				if ( current_user_can( $post_type_object->cap->edit_others_posts ) ) {
					$statuses = array_merge( $statuses, $protected_statuses );
				}

				if ( empty( $statuses ) ) {
					continue;
				}

				$should[] = [
					'bool' => [
						'filter' => [
							[ 'term' => [ 'post_type.raw' => $post_type ] ],
							[ 'terms' => [ 'post_status' => array_values( array_unique( $statuses ) ) ] ],
						],
					],
				];
			}

			$should[] = [
				'bool' => [
					'filter' => [
						[ 'term' => [ 'post_author.id' => get_current_user_id() ] ],
						[ 'terms' => [ 'post_status' => array_values( array_unique( array_merge( $private_statuses, $protected_statuses ) ) ) ] ],
					],
				],
			];
		}

		return [
			'bool' => [
				'filter'               => [
					[ 'terms' => [ 'post_type.raw' => $post_types ] ],
				],
				'should'               => $should,
				'minimum_should_match' => 1,
			],
		];
	}

	/**
	 * Query Elasticsearch for the values of a meta field.
	 *
	 * @since 5.3.7
	 * @param string $meta_key   The meta field.
	 * @param bool   $is_preview Whether the values are for a block editor preview.
	 * @return array
	 */
	protected function query_meta_values( string $meta_key, bool $is_preview = false ): array {
		$meta_values = \ElasticPress\Indexables::factory()->get( 'post' )->get_all_distinct_values(
			"meta.{$meta_key}.raw",
			100,
			null,
			$this->get_meta_values_posts_filter( $is_preview )
		);

		$max_value_length = $this->get_meta_value_max_length( $meta_key );

		return array_map(
			function ( $value ) use ( $max_value_length ) {
				return substr( $value, 0, $max_value_length );
			},
			$meta_values
		);
	}

	/**
	 * Get the name of the transient that caches the values of a meta field.
	 *
	 * The name differs from the one used before 5.3.7, whose values were not filtered by post status.
	 *
	 * @since 5.3.7
	 * @param string $meta_key The meta field.
	 * @return string
	 */
	protected function get_meta_values_transient_name( string $meta_key ): string {
		return self::TRANSIENT_PREFIX . 'public_' . md5( $meta_key );
	}

	/**
	 * Flush cached values of all facet fields.
	 */
	public function invalidate_meta_values_cache() {
		$fields = $this->get_facets_meta_fields();
		foreach ( $fields as $field ) {
			delete_transient( $this->get_meta_values_transient_name( $field ) );
			// Transient used before 5.3.7.
			delete_transient( self::TRANSIENT_PREFIX . $field );
		}
	}

	/**
	 * Check if it is bulk indexing posts and, if so, flush facet fields cache.
	 *
	 * @param array  $object_ids     Object IDs being indexed
	 * @param string $indexable_slug Indexable slug
	 */
	public function invalidate_meta_values_cache_after_bulk( $object_ids, $indexable_slug ) {
		if ( 'post' !== $indexable_slug ) {
			return;
		}

		$this->invalidate_meta_values_cache();
	}
}
