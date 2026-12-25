<?php
/**
 * Test the dashboard AJAX and request handlers
 *
 * @since 5.3.7
 * @package elasticpress
 */

namespace ElasticPressTest;

use ElasticPress\Features;
use ElasticPress\Screen;
use WP_Ajax_UnitTestCase;
use WPAjaxDieContinueException;

/**
 * Dashboard AJAX and request handlers test class
 */
class TestDashboardAjax extends WP_Ajax_UnitTestCase {
	use UserHelpers;

	/**
	 * Clean up after each test.
	 */
	public function tear_down() {
		unset( $_GET['ep-skip-install'], $_GET['ep-skip-features'], $_GET['nonce'] );
		Screen::factory()->set_current_screen( null );

		parent::tear_down();
	}

	/**
	 * Test that the deprecated `ep_save_feature` AJAX handler requires the capability.
	 *
	 * ElasticPress does not create its `ep_dashboard_nonce` nonce anymore, but other code could.
	 *
	 * @group dashboard
	 */
	public function test_ep_save_feature_requires_capability() {
		$this->setExpectedIncorrectUsage( 'ElasticPress\Dashboard\action_wp_ajax_ep_save_feature' );

		Features::factory()->activate_feature( 'search' );

		wp_set_current_user( $this->factory->user->create( [ 'role' => 'editor' ] ) );

		$_POST['feature']  = 'search';
		$_POST['settings'] = [ 'active' => false ];
		$_POST['nonce']    = wp_create_nonce( 'ep_dashboard_nonce' );

		try {
			$this->_handleAjax( 'ep_save_feature' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		$this->assertFalse( json_decode( $this->_last_response, true )['success'] );
		$this->assertTrue( Features::factory()->get_registered_feature( 'search' )->is_active() );

		// An admin can.
		$this->log_in_as_admin();
		$this->_last_response = '';
		$_POST['nonce']       = wp_create_nonce( 'ep_dashboard_nonce' );

		try {
			$this->_handleAjax( 'ep_save_feature' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		$this->assertTrue( json_decode( $this->_last_response, true )['success'] );
		$this->assertFalse( Features::factory()->get_registered_feature( 'search' )->is_active() );
	}

	/**
	 * Test that skipping the install (and deactivating all features) requires the capability.
	 *
	 * @group dashboard
	 */
	public function test_maybe_skip_install_requires_capability() {
		Features::factory()->activate_feature( 'search' );
		Screen::factory()->set_current_screen( 'install' );

		wp_set_current_user( $this->factory->user->create( [ 'role' => 'editor' ] ) );

		$_GET['ep-skip-install']  = 1;
		$_GET['ep-skip-features'] = 1;
		$_GET['nonce']            = wp_create_nonce( 'ep-skip-install' );

		\ElasticPress\Dashboard\maybe_skip_install();

		$this->assertTrue( Features::factory()->get_registered_feature( 'search' )->is_active() );
		$this->assertEmpty( \ElasticPress\Utils\get_option( 'ep_skip_install' ) );
	}

	/**
	 * Test that changing whether a site is indexable requires the network capability.
	 *
	 * @group dashboard
	 * @group skip-on-single-site
	 */
	public function test_ep_site_admin_requires_network_capability() {
		add_action( 'wp_ajax_ep_site_admin', '\ElasticPress\Dashboard\action_wp_ajax_ep_site_admin' );

		$blog_id = $this->factory->blog->create();

		$site_admin_id = $this->factory->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $site_admin_id );

		$_POST['blog_id'] = $blog_id;
		$_POST['checked'] = 'no';
		$_POST['nonce']   = wp_create_nonce( 'epsa' );

		try {
			$this->_handleAjax( 'ep_site_admin' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		$this->assertFalse( json_decode( $this->_last_response, true )['success'] );
		$this->assertSame( '', get_site_meta( $blog_id, 'ep_indexable', true ) );

		// A super admin can.
		grant_super_admin( $site_admin_id );
		$this->_last_response = '';
		$_POST['nonce']       = wp_create_nonce( 'epsa' );

		try {
			$this->_handleAjax( 'ep_site_admin' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		$this->assertTrue( json_decode( $this->_last_response, true )['success'] );
		$this->assertSame( 'no', get_site_meta( $blog_id, 'ep_indexable', true ) );
	}

	/**
	 * Test that dismissing a notice requires the network capability in network mode.
	 *
	 * Dismissals are saved network-wide.
	 *
	 * @group dashboard
	 * @group skip-on-single-site
	 */
	public function test_ep_notice_dismiss_requires_network_capability() {
		if ( ! has_action( 'wp_ajax_ep_notice_dismiss' ) ) {
			add_action( 'wp_ajax_ep_notice_dismiss', '\ElasticPress\Dashboard\action_wp_ajax_ep_notice_dismiss' );
		}

		$site_admin_id = $this->factory->user->create( [ 'role' => 'administrator' ] );
		get_userdata( $site_admin_id )->add_cap( \ElasticPress\Utils\get_capability() );
		wp_set_current_user( $site_admin_id );

		$_POST['notice'] = 'host_error';
		$_POST['nonce']  = wp_create_nonce( 'ep_admin_nonce' );

		try {
			$this->_handleAjax( 'ep_notice_dismiss' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		$this->assertFalse( json_decode( $this->_last_response, true )['success'] );
		$this->assertFalse( get_site_option( 'ep_hide_host_error_notice' ) );

		// A super admin can.
		grant_super_admin( $site_admin_id );
		$this->_last_response = '';
		$_POST['nonce']       = wp_create_nonce( 'ep_admin_nonce' );

		try {
			$this->_handleAjax( 'ep_notice_dismiss' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		$this->assertTrue( json_decode( $this->_last_response, true )['success'] );
		$this->assertTrue( get_site_option( 'ep_hide_host_error_notice' ) );
	}
}
