<?php
/**
 * Test the Settings screen
 *
 * @since 5.0.0
 * @package elasticpress
 */

namespace ElasticPressTest;

use ElasticPress\Screen;
use ElasticPress\Screen\Settings;
use ElasticPress\Utils;

/**
 * Test the Settings class
 */
class TestSettings extends BaseTestCase {
	/**
	 * Setup each test.
	 *
	 * @since 5.3.7
	 */
	public function set_up() {
		parent::set_up();

		$this->log_in_as_admin();
	}

	/**
	 * Test the `setup` method
	 *
	 * @group screen
	 * @group settings-screen
	 */
	public function test_setup() {
		$settings = new Settings();
		$settings->setup();

		$this->assertSame( 10, has_action( 'admin_enqueue_scripts', [ $settings, 'admin_enqueue_scripts' ] ) );
		$this->assertSame( 8, has_action( 'admin_init', [ $settings, 'action_admin_init' ] ) );
	}

	/**
	 * Test the `admin_enqueue_scripts` method
	 *
	 * @group screen
	 * @group settings-screen
	 */
	public function test_admin_enqueue_scripts() {
		$settings = new Settings();
		$settings->admin_enqueue_scripts();

		$this->assertFalse( wp_script_is( 'ep_settings_scripts' ) );

		Screen::factory()->set_current_screen( 'settings' );
		$settings->admin_enqueue_scripts();

		$this->assertTrue( wp_script_is( 'ep_settings_scripts' ) );
	}

	/**
	 * Test the `action_admin_init` method
	 *
	 * @group screen
	 * @group settings-screen
	 */
	public function test_action_admin_init() {
		global $_POST;

		$settings  = new Settings();
		$prev_host = Utils\get_option( 'ep_host' );

		Utils\update_option( 'ep_host', '--' );

		$_POST = [
			'ep_settings_nonce' => '',
			'ep_language'       => 'test_lang',
			'ep_host'           => $prev_host,
			'ep_bulk_setting'   => 4,
		];

		$settings->action_admin_init();

		// Should not change anything, as the nonce wasn't passed
		$this->assertSame( 'site-default', Utils\get_language() );
		$this->assertSame( 350, Utils\get_option( 'ep_bulk_setting', 350 ) );

		$_POST['ep_settings_nonce'] = wp_create_nonce( 'elasticpress_settings' );
		$settings->action_admin_init();

		// Should have the new values
		$this->assertSame( 'test_lang', Utils\get_language() );
		$this->assertSame( 4, Utils\get_option( 'ep_bulk_setting' ) );
	}

	/**
	 * Test the `action_admin_init` method when a wrong host is set
	 *
	 * @group screen
	 * @group settings-screen
	 */
	public function test_action_admin_init_wrong_host() {
		global $_POST;

		$settings  = new Settings();
		$prev_host = Utils\get_option( 'ep_host' );

		$_POST = [
			'ep_settings_nonce' => wp_create_nonce( 'elasticpress_settings' ),
			'ep_language'       => 'site-default',
			'ep_host'           => 'http://wrong.test/',
		];

		$settings->action_admin_init();

		$this->assertSame( $prev_host, Utils\get_host() );

		$notice_hook = ( defined( 'EP_IS_NETWORK' ) && EP_IS_NETWORK )
			? 'network_admin_notices'
			: 'admin_notices';
		$this->assertSame( 10, has_action( $notice_hook, [ $settings, 'add_validation_notice' ] ) );
		$this->assertNotContains( 'ep_host', $_POST );
	}

	/**
	 * Test that an empty token in POST preserves the stored token.
	 *
	 * The token field is always empty on page load, so a save without a new
	 * value must not wipe the existing token.
	 *
	 * @group screen
	 * @group settings-screen
	 */
	public function test_action_admin_init_empty_token_preserves_stored_token() {
		global $_POST;

		if ( defined( 'EP_CREDENTIALS' ) && EP_CREDENTIALS ) {
			$this->markTestSkipped( 'EP_CREDENTIALS constant overrides the option.' );
		}

		$previous_epio_environment = getenv( 'IS_EPIO_ENVIRONMENT' );
		// Make is_epio() true so get_epio_credentials() reads the option.
		putenv( 'IS_EPIO_ENVIRONMENT=1' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv

		try {
			$settings = new Settings();

			Utils\update_option(
				'ep_credentials',
				[
					'username' => 'u',
					'token'    => 'secret',
				]
			);

			$_POST = [
				'ep_settings_nonce' => wp_create_nonce( 'elasticpress_settings' ),
				'ep_language'       => 'site-default',
				'ep_host'           => Utils\get_host(),
				'ep_credentials'    => [
					'username' => 'u',
					'token'    => '',
				],
			];

			$settings->action_admin_init();

			$this->assertSame( 'secret', Utils\get_option( 'ep_credentials' )['token'] );
		} finally {
			putenv( false === $previous_epio_environment ? 'IS_EPIO_ENVIRONMENT' : "IS_EPIO_ENVIRONMENT={$previous_epio_environment}" ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv
		}
	}

	/**
	 * Test that a new token value is saved.
	 *
	 * @group screen
	 * @group settings-screen
	 */
	public function test_action_admin_init_new_token_is_saved() {
		global $_POST;

		if ( defined( 'EP_CREDENTIALS' ) && EP_CREDENTIALS ) {
			$this->markTestSkipped( 'EP_CREDENTIALS constant overrides the option.' );
		}

		$previous_epio_environment = getenv( 'IS_EPIO_ENVIRONMENT' );
		// Make is_epio() true so get_epio_credentials() reads the option.
		putenv( 'IS_EPIO_ENVIRONMENT=1' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv

		try {
			$settings = new Settings();

			Utils\update_option(
				'ep_credentials',
				[
					'username' => 'u',
					'token'    => 'old',
				]
			);

			$_POST = [
				'ep_settings_nonce' => wp_create_nonce( 'elasticpress_settings' ),
				'ep_language'       => 'site-default',
				'ep_host'           => Utils\get_host(),
				'ep_credentials'    => [
					'username' => 'u',
					'token'    => 'new-token',
				],
			];

			$settings->action_admin_init();

			$this->assertSame( 'new-token', Utils\get_option( 'ep_credentials' )['token'] );
		} finally {
			putenv( false === $previous_epio_environment ? 'IS_EPIO_ENVIRONMENT' : "IS_EPIO_ENVIRONMENT={$previous_epio_environment}" ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv
		}
	}

	/**
	 * Test the `add_validation_notice` method
	 *
	 * @group screen
	 * @group settings-screen
	 */
	public function test_add_validation_notice() {
		$settings = new Settings();

		ob_start();
		$settings->add_validation_notice();
		$output = ob_get_clean();

		$this->assertStringContainsString( '<div class="notice notice-error">', $output );

		if ( Utils\is_epio() ) {
			$this->assertStringContainsString(
				'It was not possible to connect to your ElasticPress.io account.',
				$output
			);
		} else {
			$this->assertStringContainsString(
				'It was not possible to connect to your Elasticsearch server.',
				$output
			);
		}

		$this->assertStringContainsString( 'Please check your settings and try again.', $output );
		$this->assertStringNotContainsString(
			'If you are trying to deactivate your site&#039;s communication with ElasticPress.io, temporarily disable the ElasticPress plugin instead.',
			$output
		);
	}

	/**
	 * Test that the revert notice tells ElasticPress.io users how to disconnect.
	 *
	 * @group screen
	 * @group settings-screen
	 */
	public function test_add_validation_notice_disconnect_guidance() {
		$settings = new Settings();

		$previous_epio_environment = getenv( 'IS_EPIO_ENVIRONMENT' );
		putenv( 'IS_EPIO_ENVIRONMENT=1' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv

		try {
			$reflection = new \ReflectionClass( $settings );
			$property   = $reflection->getProperty( 'prev_ep_host' );
			$property->setAccessible( true );
			$property->setValue( $settings, 'https://example.elasticpress.io' );

			ob_start();
			$settings->add_validation_notice();
			$output = ob_get_clean();

			$this->assertStringContainsString(
				'It was not possible to connect to your ElasticPress.io account. Your settings were reverted.',
				$output
			);
			$this->assertStringContainsString(
				'If you are trying to deactivate your site&#039;s communication with ElasticPress.io, temporarily disable the ElasticPress plugin instead.',
				$output
			);
		} finally {
			putenv( false === $previous_epio_environment ? 'IS_EPIO_ENVIRONMENT' : "IS_EPIO_ENVIRONMENT={$previous_epio_environment}" ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv
		}
	}

	/**
	 * Test that the `action_admin_init` method does not save anything for users without the capability
	 *
	 * @group screen
	 * @group settings-screen
	 * @since 5.3.7
	 */
	public function test_action_admin_init_requires_capability() {
		global $_POST;

		wp_set_current_user( $this->factory->user->create( [ 'role' => 'editor' ] ) );

		// A reachable host, so the handler does not revert the settings on its own.
		$_POST = [
			'ep_settings_nonce' => wp_create_nonce( 'elasticpress_settings' ),
			'ep_language'       => 'test_lang',
			'ep_host'           => Utils\get_host(),
			'ep_bulk_setting'   => 4,
		];

		( new Settings() )->action_admin_init();

		$this->assertSame( 'site-default', Utils\get_language() );
		$this->assertSame( 350, Utils\get_option( 'ep_bulk_setting', 350 ) );
	}
}
