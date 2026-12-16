<?php
/**
 * Post Type Facet Widget
 *
 * @since 5.4.0
 * @package elasticpress
 */

namespace ElasticPress\Feature\Facets\Types\PostType;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Post Type Facet Widget class
 */
class Widget extends \WP_Widget {

	/**
	 * Create widget.
	 */
	public function __construct() {
		$options = [
			'description'           => esc_html__( 'Let visitors filter your content by post type.', 'elasticpress' ),
			'show_instance_in_rest' => true,
			'classname'             => 'wp-widget-elasticpress-facet widget_ep-facet-post-type',
		];

		parent::__construct( 'ep-facet-post-type', esc_html__( 'ElasticPress - Filter by Post Type', 'elasticpress' ), $options );
	}

	/**
	 * Get the default widget settings.
	 *
	 * @return array
	 */
	protected function get_defaults(): array {
		return [
			'title'             => '',
			'orderby'           => 'count',
			'order'             => 'desc',
			'displayCount'      => false,
			'searchPlaceholder' => esc_html__( 'Search', 'elasticpress' ),
		];
	}

	/**
	 * Output widget.
	 *
	 * @param array $args     Widget args
	 * @param array $instance Instance settings
	 */
	public function widget( $args, $instance ) {
		$instance = wp_parse_args( $instance, $this->get_defaults() );

		/** This filter is documented in includes/classes/Feature/Facets/Types/Taxonomy/Block.php */
		$renderer_class = apply_filters( 'ep_facet_renderer_class', __NAMESPACE__ . '\\Renderer', 'post-type', 'widget', $instance );
		$renderer       = new $renderer_class();

		$renderer->render( $args, $instance );
	}

	/**
	 * Output widget form.
	 *
	 * @param array $instance Instance settings
	 */
	public function form( $instance ) {
		$instance = wp_parse_args( $instance, $this->get_defaults() );

		$orderby_options = [
			[
				'label' => __( 'Highest to lowest count', 'elasticpress' ),
				'value' => 'count/desc',
			],
			[
				'label' => __( 'Lowest to highest count', 'elasticpress' ),
				'value' => 'count/asc',
			],
			[
				'label' => _x( 'A → Z', 'label for ordering posts by title in ascending order', 'elasticpress' ),
				'value' => 'name/asc',
			],
			[
				'label' => _x( 'Z → A', 'label for ordering posts by title in descending order', 'elasticpress' ),
				'value' => 'name/desc',
			],
		];

		?>
		<div class="widget-ep-facet-post-type">
			<p>
				<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>">
					<?php esc_html_e( 'Title:', 'elasticpress' ); ?>
				</label>
				<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $instance['title'] ); ?>" />
			</p>
			<p>
				<label for="<?php echo esc_attr( $this->get_field_id( 'searchPlaceholder' ) ); ?>">
					<?php esc_html_e( 'Search field placeholder:', 'elasticpress' ); ?>
				</label>
				<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'searchPlaceholder' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'searchPlaceholder' ) ); ?>" type="text" value="<?php echo esc_attr( $instance['searchPlaceholder'] ); ?>" />
			</p>
			<p>
				<input class="checkbox" type="checkbox" <?php checked( (bool) $instance['displayCount'] ); ?> id="<?php echo esc_attr( $this->get_field_id( 'displayCount' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'displayCount' ) ); ?>" />
				<label for="<?php echo esc_attr( $this->get_field_id( 'displayCount' ) ); ?>">
					<?php esc_html_e( 'Display count', 'elasticpress' ); ?>
				</label>
			</p>
			<p>
				<label for="<?php echo esc_attr( $this->get_field_id( 'orderby_order' ) ); ?>">
					<?php esc_html_e( 'Order by:', 'elasticpress' ); ?>
				</label><br>
				<select id="<?php echo esc_attr( $this->get_field_id( 'orderby_order' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'orderby_order' ) ); ?>" class="widefat">
					<?php foreach ( $orderby_options as $option ) : ?>
						<option <?php selected( $instance['orderby'] . '/' . $instance['order'], $option['value'] ); ?> value="<?php echo esc_attr( $option['value'] ); ?>"><?php echo esc_html( $option['label'] ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
		</div>
		<?php
	}

	/**
	 * Update widget settings
	 *
	 * @param array $new_instance New instance settings
	 * @param array $old_instance Old instance settings
	 * @return array
	 */
	public function update( $new_instance, $old_instance ) {
		$defaults = $this->get_defaults();

		$orderby_order = ! empty( $new_instance['orderby_order'] ) ? explode( '/', $new_instance['orderby_order'] ) : [];
		$orderby       = $orderby_order[0] ?? ( $new_instance['orderby'] ?? $defaults['orderby'] );
		$order         = $orderby_order[1] ?? ( $new_instance['order'] ?? $defaults['order'] );

		return [
			'title'             => sanitize_text_field( $new_instance['title'] ?? '' ),
			'orderby'           => in_array( $orderby, [ 'count', 'name' ], true ) ? $orderby : $defaults['orderby'],
			'order'             => in_array( $order, [ 'asc', 'desc' ], true ) ? $order : $defaults['order'],
			'displayCount'      => ! empty( $new_instance['displayCount'] ),
			'searchPlaceholder' => sanitize_text_field( $new_instance['searchPlaceholder'] ?? '' ),
		];
	}
}
