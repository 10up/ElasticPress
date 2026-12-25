<?php
/**
 * Report abstract class
 *
 * @since 4.4.0
 * @package elasticpress
 */

namespace ElasticPress\StatusReport;

defined( 'ABSPATH' ) || exit;

/**
 * Report class
 *
 * @package ElasticPress
 */
abstract class Report {

	/**
	 * Return the report title
	 *
	 * @return string
	 */
	abstract public function get_title(): string;

	/**
	 * Return the report group(s) of fields
	 *
	 * Each group has a `title` and `fields`. Each field has a `label`, a `value`, and
	 * optionally a `description`. String values are displayed as text. Since 5.3.7,
	 * fields that need HTML in their value have to set `allow_html` to true, and
	 * their value is passed through `wp_kses_post()`.
	 *
	 * @return array
	 */
	abstract public function get_groups(): array;

	/**
	 * Return any actions related to the report, like a button
	 *
	 * @return string
	 */
	public function get_actions(): array {
		return [];
	}

	/**
	 * Return the report messages.
	 *
	 * @return array
	 * @since 4.5.0
	 */
	public function get_messages(): array {
		return [];
	}
}
