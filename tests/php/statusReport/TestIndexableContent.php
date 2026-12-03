<?php
/**
 * Test the Indexable Content report
 *
 * @since 5.3.7
 *
 * @package elasticpress
 */

namespace ElasticPressTest;

use ElasticPress\StatusReport\IndexableContent;

/**
 * Test the Indexable Content report class
 */
class TestIndexableContent extends BaseTestCase {

	/**
	 * Test that the AJAX groups list the meta keys stored in the database.
	 *
	 * AJAX requests do not set the `status-report` screen.
	 *
	 * @group status-report
	 */
	public function test_get_groups_ajax_lists_meta_keys() {
		add_filter(
			'ep_meta_mode',
			function () {
				return 'auto';
			}
		);

		$this->ep_factory->post->create( [ 'meta_input' => [ 'ep_test_status_report_key' => 'value' ] ] );

		$report = new IndexableContent();
		$groups = $report->get_groups_ajax();

		$this->assertStringContainsString( 'ep_test_status_report_key', $groups[0]['fields']['distinct-meta-keys']['value'] );
		$this->assertGreaterThan( 0, $groups[0]['fields']['total-all-post-types']['value'] );
		$this->assertFalse(
			has_filter( 'ep_post_meta_keys_db_per_post_type_allowed_screen', '__return_true' ),
			'The screen filter should be removed after the report runs.'
		);
	}
}
