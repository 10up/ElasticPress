<?php
/**
 * ElasticPress Status Report class
 *
 * @since 4.4.0
 * @package elasticpress
 */

namespace ElasticPress\Screen;

use ElasticPress\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * Status Report class
 *
 * @package ElasticPress
 */
class StatusReport {
	/**
	 * The formatted/processed reports.
	 *
	 * @since 4.5.0
	 * @var array
	 */
	protected $formatted_reports = [];

	/**
	 * Initialize class
	 */
	public function setup() {
		add_action( 'admin_enqueue_scripts', [ $this, 'admin_enqueue_scripts' ] );
		add_action( 'admin_head', array( $this, 'admin_menu_count' ), 11 );
		add_action( 'wp_ajax_ep_load_groups', array( $this, 'action_wp_ajax_ep_load_groups' ) );
	}

	/**
	 * Enqueue script.
	 *
	 * @return void
	 */
	public function admin_enqueue_scripts() {
		if ( 'status-report' !== \ElasticPress\Screen::factory()->get_current_screen() ) {
			return;
		}

		wp_enqueue_script(
			'ep_admin_status_report_scripts',
			EP_URL . 'dist/js/status-report-script.js',
			Utils\get_asset_info( 'status-report-script', 'dependencies' ),
			Utils\get_asset_info( 'status-report-script', 'version' ),
			true
		);

		$reports = $this->get_formatted_reports();

		$plain_text_reports = [];

		foreach ( $reports as $report ) {
			$title                = $report['title'];
			$groups               = $report['groups'];
			$plain_text_reports[] = $this->render_copy_paste_report( $title, $groups, $report['isAjaxReport'] );
		}

		$plain_text_report = implode( "\n\n", $plain_text_reports );

		wp_localize_script(
			'ep_admin_status_report_scripts',
			'epStatusReport',
			[
				'plainTextReport' => $plain_text_report,
				'reports'         => $reports,
				'nonce'           => wp_create_nonce( 'ep-status-report-nonce' ),
			]
		);

		wp_enqueue_style(
			'ep_status_report_styles',
			EP_URL . 'dist/css/status-report-script.css',
			[ 'wp-components', 'wp-edit-post' ],
			Utils\get_asset_info( 'status-report-script', 'version' )
		);
	}

	/**
	 * AJAX action to load an individual report group.
	 *
	 * @since 5.2.0
	 *
	 * @return void
	 */
	public function action_wp_ajax_ep_load_groups(): void {
		if ( ! isset( $_POST['ep-status-report-nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ep-status-report-nonce'] ) ), 'ep-status-report-nonce' ) ) {
			wp_send_json_error( [ 'message' => __( 'Nonce is not present.', 'elasticpress' ) ], 403 );
		}

		if ( ! current_user_can( Utils\get_admin_capability() ) ) {
			wp_send_json_error( [ 'message' => __( 'Sorry, you are not allowed to do that.', 'elasticpress' ) ], 403 );
		}

		if ( empty( $this->formatted_reports ) ) {
			$this->formatted_reports = $this->get_reports();
		}

		$post = wp_unslash( $_POST );

		if ( empty( $this->formatted_reports[ $post['report'] ] ) ) {
			wp_send_json_error( [ 'message' => __( 'Status report not found.', 'elasticpress' ) ], 404 );
		}

		$report = $this->formatted_reports[ $post['report'] ];

		if ( ! $report instanceof \ElasticPress\StatusReport\AjaxReport ) {
			wp_send_json_error( [ 'message' => __( 'Report is not an AJAX report.', 'elasticpress' ) ], 403 );
		}

		wp_send_json_success(
			[
				'groups'   => $this->prepare_groups( $report->get_groups_ajax() ),
				'messages' => $this->prepare_messages( $report->get_messages() ),
			],
			200
		);
	}

	/**
	 * Return all reports available
	 *
	 * @return array
	 */
	public function get_reports(): array {
		$reports = [];

		$query_logger = \ElasticPress\get_container()->get( '\ElasticPress\QueryLogger' );

		if ( $query_logger ) {
			$reports['failed-queries'] = new \ElasticPress\StatusReport\FailedQueries( $query_logger );
		}

		if ( Utils\is_epio() ) {
			$reports['autosuggest'] = new \ElasticPress\StatusReport\ElasticPressIo();
		}

		$reports['wordpress']    = new \ElasticPress\StatusReport\WordPress();
		$reports['indexable']    = new \ElasticPress\StatusReport\IndexableContent();
		$reports['elasticpress'] = new \ElasticPress\StatusReport\ElasticPress();
		$reports['indices']      = new \ElasticPress\StatusReport\Indices();
		$reports['last-sync']    = new \ElasticPress\StatusReport\LastSync();
		$reports['features']     = new \ElasticPress\StatusReport\Features();

		/**
		 * Filter the reports executed in the Status Report page.
		 *
		 * @since 4.4.0
		 * @hook ep_status_report_reports
		 * @param {array<Report>} $reports Array of reports
		 * @return {array<Report>} New array of reports
		 */
		$filtered_reports = apply_filters( 'ep_status_report_reports', $reports );

		// phpcs:disable WordPress.Security.NonceVerification
		$skipped_reports = isset( $_GET['ep-skip-reports'] ) ?
			array_map( 'sanitize_text_field', (array) wp_unslash( $_GET['ep-skip-reports'] ) ) :
			[];
		// phpcs:enable WordPress.Security.NonceVerification

		$filtered_reports = array_filter(
			$filtered_reports,
			function ( $report_slug ) use ( $skipped_reports ) {
				return ! in_array( $report_slug, $skipped_reports, true );
			},
			ARRAY_FILTER_USE_KEY
		);

		return $filtered_reports;
	}

	/**
	 * Process and format the reports, then store them in the `formatted_reports` attribute.
	 *
	 * @since 4.5.0
	 * @return array
	 */
	protected function get_formatted_reports(): array {
		if ( empty( $this->formatted_reports ) ) {
			$reports = $this->get_reports();

			$this->formatted_reports = array_map(
				function ( $report ) {
					return [
						'actions'      => $report->get_actions(),
						'groups'       => $this->prepare_groups( $report->get_groups() ),
						'messages'     => $this->prepare_messages( $report->get_messages() ),
						'title'        => $report->get_title(),
						'isAjaxReport' => $report instanceof \ElasticPress\StatusReport\AjaxReport,
					];
				},
				$reports
			);
		}
		return $this->formatted_reports;
	}

	/**
	 * Prepare the groups of fields of a report to be sent to the browser.
	 *
	 * Values are rendered as text. Fields that set `allow_html` are rendered as HTML,
	 * so their values are passed through `wp_kses_post()`.
	 *
	 * @since 5.3.7
	 * @param array $groups Report groups
	 * @return array
	 */
	protected function prepare_groups( array $groups ): array {
		foreach ( $groups as $group_key => $group ) {
			if ( empty( $group['fields'] ) || ! is_array( $group['fields'] ) ) {
				continue;
			}

			foreach ( $group['fields'] as $field_key => $field ) {
				if ( ! empty( $field['allow_html'] ) && isset( $field['value'] ) && is_string( $field['value'] ) ) {
					$groups[ $group_key ]['fields'][ $field_key ]['value'] = wp_kses_post( $field['value'] );
				}
			}
		}

		return $groups;
	}

	/**
	 * Prepare the messages of a report to be sent to the browser.
	 *
	 * Messages are rendered as HTML, so they are passed through `wp_kses_post()`.
	 *
	 * @since 5.3.7
	 * @param array $messages Report messages
	 * @return array
	 */
	protected function prepare_messages( array $messages ): array {
		foreach ( $messages as $key => $message ) {
			if ( isset( $message['message'] ) && is_string( $message['message'] ) ) {
				$messages[ $key ]['message'] = wp_kses_post( $message['message'] );
			}
		}

		return $messages;
	}

	/**
	 * Render the copy & paste report
	 *
	 * @param string $title  Report title
	 * @param array  $groups Report groups
	 * @param bool   $is_ajax_report Whether the report is an AJAX report
	 *
	 * @return string
	 */
	protected function render_copy_paste_report( string $title, array $groups, bool $is_ajax_report = false ): string {
		$output = "## {$title} ##\n\n";

		if ( $is_ajax_report ) {
			$output .= $this->render_pending_generation();
			return $output;
		}

		foreach ( $groups as $group ) {
			$output .= "### {$group['title']} ###\n";
			foreach ( $group['fields'] as $slug => $field ) {
				$value = $field['value'] ?? '';

				$output .= "{$slug}: ";
				$output .= $this->render_value( $value );
				$output .= "\n";
			}
			$output .= "\n";
		}

		return $output;
	}

	/**
	 * Render a value based on its type
	 *
	 * @param mixed $value The value
	 * @return string
	 */
	protected function render_value( $value ) {
		if ( is_array( $value ) || is_object( $value ) ) {
			return var_export( $value, true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
		}

		if ( is_bool( $value ) ) {
			return $value ? 'true' : 'false';
		}

		// Values may be escaped for the HTML view, but this report is plain text
		return wp_specialchars_decode( (string) $value, ENT_QUOTES );
	}

	/**
	 * Render a message when the report is pending generation
	 *
	 * @return string
	 */
	protected function render_pending_generation() {
		return __( 'Please generate a full report to see the content of this group.', 'elasticpress' );
	}

	/**
	 * Display a badge in the admin menu if there's admin notices from
	 * ElasticPress.io.
	 *
	 * @return void
	 */
	public function admin_menu_count() {
		global $menu, $submenu;

		$messages = \ElasticPress\get_container()->get( '\ElasticPress\ElasticPressIo' )->get_endpoint_messages();

		if ( empty( $messages ) ) {
			return;
		}

		$count = count( $messages );
		$title = sprintf(
			/* translators: %d: Number of messages. */
			_n( '%s message from ElasticPress.io', '%s messages from ElasticPress.io', $count, 'elasticpress' ),
			$count
		);

		foreach ( $menu as $key => $value ) {
			if ( 'elasticpress' === $value[2] ) {
				$menu[ $key ][0] .= sprintf(
					' <span class="update-plugins"><span aria-hidden="true">%1$s</span><span class="screen-reader-text">%2$s</span></span>',
					esc_html( $count ),
					esc_attr( $title )
				);
			}
		}

		if ( ! isset( $submenu['elasticpress'] ) ) {
			return;
		}

		foreach ( $submenu['elasticpress'] as $key => $value ) {
			if ( 'elasticpress-status-report' === $value[2] ) {
				$submenu['elasticpress'][ $key ][0] .= sprintf(
					' <span class="menu-counter"><span aria-hidden="true">%1$s</span><span class="screen-reader-text">%2$s</span></span>',
					esc_html( $count ),
					esc_attr( $title )
				);
			}
		}
	}
}
