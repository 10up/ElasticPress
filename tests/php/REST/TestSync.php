<?php
/**
 * Test the Sync REST controller
 *
 * @since 5.3.7
 * @package elasticpress
 */

namespace ElasticPressTest\REST;

use ElasticPress\REST\Sync;

/**
 * TestSync test class
 */
class TestSync extends \ElasticPressTest\BaseTestCase {
	/**
	 * Sync arguments captured from the `ep_sync_args` filter.
	 *
	 * @var array|null
	 */
	protected $captured_args = null;

	/**
	 * Setup each test.
	 */
	public function set_up() {
		parent::set_up();

		$this->captured_args = null;

		// Capture the arguments and stop before the sync actually runs.
		add_filter(
			'ep_sync_args',
			function ( $args ) {
				$this->captured_args = $args;
				throw new \RuntimeException( 'ep_sync_args captured' );
			},
			PHP_INT_MAX
		);
	}

	/**
	 * Clean up after each test.
	 */
	public function tear_down() {
		remove_all_filters( 'ep_sync_args' );

		parent::tear_down();
	}

	/**
	 * Test that site administrators can use the endpoint on single site.
	 *
	 * @group rest
	 * @group rest-sync
	 * @group skip-on-multi-site
	 */
	public function test_check_permission_on_single_site() {
		wp_set_current_user( $this->factory->user->create( [ 'role' => 'administrator' ] ) );
		$this->assertTrue( ( new Sync() )->check_permission() );

		wp_set_current_user( $this->factory->user->create( [ 'role' => 'editor' ] ) );
		$this->assertFalse( ( new Sync() )->check_permission() );
	}

	/**
	 * Test that, when network activated, only users with the network capability can use the endpoint.
	 *
	 * The site capability (given to the administrators of the site where the plugin was activated)
	 * is not enough, as the settings apply to the whole network.
	 *
	 * @group rest
	 * @group rest-sync
	 * @group skip-on-single-site
	 */
	public function test_check_permission_on_network() {
		$site_admin_id = $this->factory->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $site_admin_id );

		// The site capability alone is not enough.
		$this->assertTrue( current_user_can( \ElasticPress\Utils\get_capability() ) );
		$this->assertFalse( ( new Sync() )->check_permission() );

		grant_super_admin( $site_admin_id );
		$this->assertTrue( ( new Sync() )->check_permission() );
	}

	/**
	 * Test that request parameters cannot override the internal sync arguments.
	 *
	 * @group rest
	 * @group rest-sync
	 */
	public function test_sync_ignores_internal_arguments_from_the_request() {
		$request = new \WP_REST_Request( 'POST', '/elasticpress/v1/sync' );
		$request->set_query_params(
			[
				'method'        => 'cli',
				'network_wide'  => 5,
				'output_method' => 'var_dump',
				'show_errors'   => false,
			]
		);

		$this->run_sync( $request );

		$sync_rest = $this->captured_args['output_method'][0] ?? null;

		$this->assertSame( 'dashboard', $this->captured_args['method'] );
		$this->assertSame( 0, $this->captured_args['network_wide'] );
		$this->assertInstanceOf( Sync::class, $sync_rest );
		$this->assertSame( 'output', $this->captured_args['output_method'][1] );
		$this->assertTrue( $this->captured_args['show_errors'] );
	}

	/**
	 * Test that request parameters not declared in the schema are dropped.
	 *
	 * @group rest
	 * @group rest-sync
	 */
	public function test_sync_drops_undeclared_parameters() {
		$request = new \WP_REST_Request( 'POST', '/elasticpress/v1/sync' );
		$request->set_query_params(
			[
				'post-ids'    => '1,2,3',
				'per_page'    => 1,
				'static_bulk' => true,
			]
		);

		$this->run_sync( $request );

		$this->assertArrayNotHasKey( 'post-ids', $this->captured_args );
		$this->assertArrayNotHasKey( 'per_page', $this->captured_args );
		$this->assertArrayNotHasKey( 'static_bulk', $this->captured_args );
	}

	/**
	 * Test that the parameters declared in the schema still reach the sync.
	 *
	 * @group rest
	 * @group rest-sync
	 */
	public function test_sync_keeps_declared_parameters() {
		$declared = [
			'include'               => [ 1, 2 ],
			'indexables'            => [ 'post' ],
			'lower_limit_object_id' => 10,
			'offset'                => 5,
			'post_type'             => [ 'post', 'page' ],
			'put_mapping'           => true,
			'trigger'               => 'manual',
			'upper_limit_object_id' => 100,
		];

		$this->assertEqualsCanonicalizing( array_keys( $declared ), array_keys( ( new Sync() )->get_args() ) );

		$request = new \WP_REST_Request( 'POST', '/elasticpress/v1/sync' );
		$request->set_body_params( $declared );

		$this->run_sync( $request );

		foreach ( $declared as $key => $value ) {
			$this->assertSame( $value, $this->captured_args[ $key ], "The `{$key}` parameter did not reach the sync." );
		}
	}

	/**
	 * Run the sync endpoint callback until the arguments are captured.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	protected function run_sync( \WP_REST_Request $request ) {
		try {
			( new Sync() )->sync( $request );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'ep_sync_args captured', $e->getMessage() );
		}

		$this->assertIsArray( $this->captured_args, 'The sync did not start.' );
	}
}
