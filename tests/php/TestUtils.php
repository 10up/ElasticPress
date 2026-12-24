<?php
/**
 * Test utils functionality
 *
 * @package elasticpress
 */

namespace ElasticPressTest;

use ElasticPress;
use ElasticPress\Utils;

/**
 * Dashboard test class
 */
class TestUtils extends BaseTestCase {

	/**
	 * Setup each test.
	 *
	 * @since 3.2
	 */
	public function set_up() {
		global $wpdb;
		parent::set_up();
		$wpdb->suppress_errors();

		$admin_id = $this->factory->user->create( array( 'role' => 'administrator' ) );
		grant_super_admin( $admin_id );

		wp_set_current_user( $admin_id );

		ElasticPress\Elasticsearch::factory()->delete_all_indices();
		ElasticPress\Indexables::factory()->get( 'post' )->put_mapping();

		ElasticPress\Indexables::factory()->get( 'post' )->sync_manager->reset_sync_queue();

		$this->setup_test_post_type();

		$this->current_host = get_option( 'ep_host' );

		global $hook_suffix;
		$hook_suffix = 'sites.php';
		set_current_screen();
	}

	/**
	 * Clean up after each test.
	 *
	 * @since 3.2
	 */
	public function tear_down() {
		parent::tear_down();

		// Update since we are deleting to test notifications
		update_site_option( 'ep_host', $this->current_host );

		ElasticPress\Screen::factory()->set_current_screen( null );
	}

	/**
	 * Check that a site is indexable by default
	 *
	 * @since 3.2
	 * @group utils
	 * @group skip-on-single-site
	 */
	public function test_is_site_indexable_by_default() {
		delete_site_meta( get_current_blog_id(), 'ep_indexable' );

		$this->assertTrue( ElasticPress\Utils\is_site_indexable() );
	}

	/**
	 * Check that a spam site is NOT indexable by default
	 *
	 * @since 3.2
	 * @group utils
	 * @group skip-on-single-site
	 */
	public function test_is_site_indexable_by_default_spam() {
		delete_site_meta( get_current_blog_id(), 'ep_indexable' );

		update_blog_status( get_current_blog_id(), 'spam', 1 );

		$this->assertFalse( ElasticPress\Utils\is_site_indexable() );

		update_blog_status( get_current_blog_id(), 'spam', 0 );
	}

	/**
	 * Check that a site is not indexable after being set that way in the admin
	 *
	 * @since 3.2
	 * @group utils
	 * @group skip-on-single-site
	 */
	public function test_is_site_indexable_disabled() {
		update_site_meta( get_current_blog_id(), 'ep_indexable', 'no' );
		$this->assertFalse( ElasticPress\Utils\is_site_indexable() );
	}

	/**
	 * Check that get_site returns an empty array for a non-existent site ID.
	 *
	 * @since 5.3.4
	 * @group utils
	 * @group skip-on-single-site
	 */
	public function test_get_site_returns_empty_array_for_nonexistent_site() {
		$result = ElasticPress\Utils\get_site( 999999 );
		$this->assertSame( [], $result );
	}

	/**
	 * Check that is_site_indexable returns false for a non-existent site ID.
	 *
	 * @since 5.3.4
	 * @group utils
	 * @group skip-on-single-site
	 */
	public function test_is_site_indexable_returns_false_for_nonexistent_site() {
		$this->assertFalse( ElasticPress\Utils\is_site_indexable( 999999 ) );
	}

	/**
	 * Tests the sanitize_credentials utils function.
	 *
	 * @return void
	 * @group utils
	 */
	public function test_sanitize_credentials() {

		// First test anything that is not an array.
		$creds = \ElasticPress\Utils\sanitize_credentials( false );
		$this->assertTrue( is_array( $creds ) );

		$this->assertArrayHasKey( 'username', $creds );
		$this->assertArrayHasKey( 'token', $creds );

		$this->assertSame( '', $creds['username'] );
		$this->assertSame( '', $creds['token'] );

		// Then test arrays with invalid data.
		$creds = \ElasticPress\Utils\sanitize_credentials( [] );

		$this->assertTrue( is_array( $creds ) );

		$this->assertArrayHasKey( 'username', $creds );
		$this->assertArrayHasKey( 'token', $creds );

		$this->assertSame( '', $creds['username'] );
		$this->assertSame( '', $creds['token'] );

		$creds = \ElasticPress\Utils\sanitize_credentials(
			[
				'username' => '<strong>hello</strong> world',
				'token'    => 'able <script>alert("baker");</script>',
			]
		);

		$this->assertTrue( is_array( $creds ) );

		$this->assertArrayHasKey( 'username', $creds );
		$this->assertArrayHasKey( 'token', $creds );

		$this->assertSame( 'hello world', $creds['username'] );
		$this->assertSame( 'able', $creds['token'] );

		// Finally, test with valid data.
		$creds = \ElasticPress\Utils\sanitize_credentials(
			[
				'username' => 'my-user-name',
				'token'    => 'my-token',
			]
		);

		$this->assertTrue( is_array( $creds ) );

		$this->assertArrayHasKey( 'username', $creds );
		$this->assertArrayHasKey( 'token', $creds );

		$this->assertSame( 'my-user-name', $creds['username'] );
		$this->assertSame( 'my-token', $creds['token'] );
	}

	/**
	 * Tests the is_indexing function.
	 *
	 * @return void
	 * @group utils
	 */
	public function test_is_indexing() {

		if ( is_multisite() ) {
			update_site_option( 'ep_index_meta', [ 'method' => 'test' ] );
		} else {
			update_option( 'ep_index_meta', [ 'method' => 'test' ] );
		}

		$this->assertTrue( ElasticPress\Utils\is_indexing() );

		if ( is_multisite() ) {
			delete_site_option( 'ep_index_meta' );
		} else {
			delete_option( 'ep_index_meta' );
		}

		$this->assertFalse( ElasticPress\Utils\is_indexing() );
	}

	/**
	 * Test the get_sync_url method
	 *
	 * @since 4.4.0
	 * @group utils
	 */
	public function test_get_sync_url() {
		/**
		 * Test without the $do_sync parameter
		 */
		$sync_url = ElasticPress\Utils\get_sync_url();
		$this->assertStringNotContainsString( '&do_sync', $sync_url );
		if ( defined( 'EP_IS_NETWORK' ) && EP_IS_NETWORK ) {
			$this->assertStringContainsString( 'wp-admin/network/admin.php?page=elasticpress-sync', $sync_url );
		} else {
			$this->assertStringContainsString( 'wp-admin/admin.php?page=elasticpress-sync', $sync_url );
		}

		/**
		 * Test with the $do_sync parameter
		 */
		$sync_url = ElasticPress\Utils\get_sync_url( true );
		if ( defined( 'EP_IS_NETWORK' ) && EP_IS_NETWORK ) {
			$this->assertStringContainsString( 'wp-admin/network/admin.php?page=elasticpress-sync&do_sync&ep_sync_nonce=', $sync_url );
		} else {
			$this->assertStringContainsString( 'wp-admin/admin.php?page=elasticpress-sync&do_sync&ep_sync_nonce=', $sync_url );
		}
	}

	/**
	 * Test the `get_request_id_base` function
	 *
	 * @since 4.5.0
	 * @group utils
	 */
	public function test_get_request_id_base() {
		/**
		 * Use the `ep_index_prefix` filter so `get_index_prefix()` can return something.
		 */
		$custom_index_prefix = function () {
			return 'custom-prefix';
		};
		add_filter( 'ep_index_prefix', $custom_index_prefix );
		$this->assertEquals( 'customprefix', Utils\get_request_id_base() ); // `-` are removed

		/**
		 * Test the `ep_request_id_base` filter
		 */
		$custom_request_id_base = function ( $base ) {
			return $base . '-plus';
		};
		add_filter( 'ep_request_id_base', $custom_request_id_base );
		$this->assertEquals( 'customprefix-plus', Utils\get_request_id_base() );
	}

	/**
	 * Test the `generate_request_id` function
	 *
	 * @since 4.5.0
	 * @group utils
	 */
	public function test_generate_request_id() {
		$this->assertMatchesRegularExpression( '/[0-9a-f]{32}/', Utils\generate_request_id() );

		/**
		 * Use the `ep_request_id_base` filter so `get_request_id_base()` can return something.
		 */
		$custom_request_id_base = function () {
			return 'indexprefix';
		};
		add_filter( 'ep_request_id_base', $custom_request_id_base );
		$this->assertMatchesRegularExpression( '/indexprefix[0-9a-f]{32}/', Utils\generate_request_id() );

		/**
		 * Test the `ep_request_id` filter
		 */
		$custom_request_id = function ( $request_id ) {
			$this->assertMatchesRegularExpression( '/indexprefix[0-9a-f]{32}/', $request_id );
			return 'totally-new-request-id';
		};
		add_filter( 'ep_request_id', $custom_request_id );
		$this->assertEquals( 'totally-new-request-id', Utils\generate_request_id() );
	}

	/**
	 * Test the `get_capability` function
	 *
	 * @since 4.5.0
	 * @group utils
	 */
	public function test_get_capability() {
		$this->assertSame( 'manage_elasticpress', Utils\get_capability() );

		/**
		 * Test the `ep_capability` filter.
		 */
		$change_cap_name = function ( $cap, $context ) {
			$this->assertSame( 'manage_elasticpress', $cap );
			$this->assertSame( 'context', $context );
			return 'custom_manage_ep';
		};
		add_filter( 'ep_capability', $change_cap_name, 10, 2 );

		$this->assertSame( 'custom_manage_ep', Utils\get_capability( 'context' ) );
	}

	/**
	 * Test the `get_network_capability` function
	 *
	 * @since 4.5.0
	 * @group utils
	 */
	public function test_get_network_capability() {
		$this->assertSame( 'manage_network_elasticpress', Utils\get_network_capability() );

		/**
		 * Test the `ep_network_capability` filter.
		 */
		$change_cap_name = function ( $cap, $context ) {
			$this->assertSame( 'manage_network_elasticpress', $cap );
			$this->assertSame( 'context', $context );
			return 'custom_manage_network_ep';
		};
		add_filter( 'ep_network_capability', $change_cap_name, 10, 2 );

		$this->assertSame( 'custom_manage_network_ep', Utils\get_network_capability( 'context' ) );
	}

	/**
	 * Test the `get_post_map_capabilities` function
	 *
	 * @since 4.5.0
	 * @group utils
	 */
	public function test_get_post_map_capabilities() {
		$expected = [
			'edit_post'          => 'manage_elasticpress',
			'edit_posts'         => 'manage_elasticpress',
			'edit_others_posts'  => 'manage_elasticpress',
			'publish_posts'      => 'manage_elasticpress',
			'read_post'          => 'manage_elasticpress',
			'read_private_posts' => 'manage_elasticpress',
			'delete_post'        => 'manage_elasticpress',
		];

		$this->assertSame( $expected, Utils\get_post_map_capabilities() );
	}

	/**
	 * Test the `get_post_map_capabilities` function passing context
	 *
	 * @since 5.1.0
	 * @group utils
	 */
	public function test_get_post_map_capabilities_with_context() {
		$change_cap_name = function ( $cap, $context ) {
			$this->assertSame( 'manage_elasticpress', $cap );
			$this->assertSame( 'context', $context );
			return 'custom_manage_ep';
		};
		add_filter( 'ep_capability', $change_cap_name, 10, 2 );

		$expected = [
			'edit_post'          => 'custom_manage_ep',
			'edit_posts'         => 'custom_manage_ep',
			'edit_others_posts'  => 'custom_manage_ep',
			'publish_posts'      => 'custom_manage_ep',
			'read_post'          => 'custom_manage_ep',
			'read_private_posts' => 'custom_manage_ep',
			'delete_post'        => 'custom_manage_ep',
		];

		$this->assertSame( $expected, Utils\get_post_map_capabilities( 'context' ) );
	}

	/**
	 * Test the `get_elasticsearch_error_reason` function
	 *
	 * @since 4.6.0
	 * @group utils
	 */
	public function test_get_elasticsearch_error_reason() {
		// Strings should be returned without any change
		$this->assertSame( 'Some message', Utils\get_elasticsearch_error_reason( 'Some message' ) );

		// Objects will be returned after passing through var_export()
		$object = (object) [ 'attribute' => 'this will be an object' ];
		$return = Utils\get_elasticsearch_error_reason( $object );
		$this->assertIsString( $return );
		$this->assertStringContainsString( 'attribute', $return );
		$this->assertStringContainsString( 'this will be an object', $return );

		// `reason` in the array root
		$reason_root = [ 'reason' => 'Error reason' ];
		$this->assertSame( 'Error reason', Utils\get_elasticsearch_error_reason( $reason_root ) );

		// array with `error`
		$reason_in_single_error_array = [
			'result' => [
				'error' => [
					'root_cause' => [
						[
							'reason' => 'Error reason',
						],
					],
				],
			],
		];
		$this->assertSame( 'Error reason', Utils\get_elasticsearch_error_reason( $reason_in_single_error_array ) );

		// array with `errors`
		$reason_in_errors_array = [
			'result' => [
				'errors' => [
					'some error',
				],
				'items'  => [
					[
						'index' => [
							'error' => [
								'reason' => 'Error reason',
							],
						],
					],
				],
			],
		];
		$this->assertSame( 'Error reason', Utils\get_elasticsearch_error_reason( $reason_in_errors_array ) );

		// For something that is an array but does not have a format of an error, return an empty string
		$not_an_error = [
			'results' => [ 1, 2, 3 ],
		];
		$this->assertSame( '', Utils\get_elasticsearch_error_reason( $not_an_error ) );
	}

	/**
	 * Test the `set_transient` function
	 *
	 * @since 4.7.0
	 * @group utils
	 */
	public function test_set_transient() {
		$filter_name = is_multisite() ?
			'expiration_of_site_transient_foo' :
			'expiration_of_transient_foo';

		$check_expiration = function ( $expiration ) {
			$this->assertSame( 1, $expiration );
			return $expiration;
		};
		add_filter( $filter_name, $check_expiration );

		Utils\set_transient( 'foo', 'bar', 1 );

		$this->assertSame( 1, did_filter( $filter_name ) );
	}

	/**
	 * Test the `get_transient` function
	 *
	 * @since 4.7.0
	 * @group utils
	 */
	public function test_get_transient() {
		Utils\get_transient( 'foo' );

		$filter_name = is_multisite() ?
			'pre_site_transient_foo' :
			'pre_transient_foo';

		$this->assertSame( 1, did_filter( $filter_name ) );
	}

	/**
	 * Test the `delete_transient` function
	 *
	 * @since 4.7.0
	 * @group utils
	 */
	public function test_delete_transient() {
		Utils\delete_transient( 'foo' );

		$filter_name = is_multisite() ?
			'delete_site_transient_foo' :
			'delete_transient_foo';

		$this->assertSame( 1, did_action( $filter_name ) );
	}

	/**
	 * Test the `get_language()` method
	 *
	 * @since 4.7.0
	 * @group utils
	 */
	public function test_get_language() {
		$this->assertSame( 'site-default', Utils\get_language() );

		$set_lang_via_option = function () {
			return 'custom_via_option';
		};
		if ( is_multisite() ) {
			add_filter( 'pre_site_option_ep_language', $set_lang_via_option );
		} else {
			add_filter( 'pre_option_ep_language', $set_lang_via_option );
		}

		$this->assertSame( 'custom_via_option', Utils\get_language() );

		/**
		 * Test the `ep_default_language` filter
		 */
		$set_lang_via_filter = function ( $ep_language ) {
			$this->assertSame( 'custom_via_option', $ep_language );
			return 'custom_via_filter';
		};
		add_filter( 'ep_default_language', $set_lang_via_filter );

		$this->assertSame( 'custom_via_filter', Utils\get_language() );
	}

	/**
	 * Test the `get_sites()` method on a single site
	 *
	 * @since 4.7.0
	 * @group utils
	 * @group skip-on-multi-site
	 */
	public function test_get_sites_on_single_site() {
		$this->assertSame( [], Utils\get_sites() );
	}

	/**
	 * Test the `get_sites()` method on a multisite
	 *
	 * @since 4.7.0
	 * @group utils
	 * @group skip-on-single-site
	 */
	public function test_get_sites_on_multi_site() {
		$this->factory->blog->create_object(
			[
				'domain' => 'example2.org',
				'title'  => 'Example Site 2',
			]
		);
		$this->assertCount( 2, Utils\get_sites() );

		$this->factory->blog->create_object(
			[
				'domain' => 'example3.org',
				'title'  => 'Example Site 3',
				'spam'   => 1,
			]
		);
		$this->assertCount( 3, Utils\get_sites() );

		$this->factory->blog->create_object(
			[
				'domain'  => 'example4.org',
				'title'   => 'Example Site 4',
				'deleted' => 1,
			]
		);
		$this->assertCount( 4, Utils\get_sites() );

		$this->factory->blog->create_object(
			[
				'domain'   => 'example5.org',
				'title'    => 'Example Site 5',
				'archived' => 1,
			]
		);
		$this->assertCount( 5, Utils\get_sites() );

		$blog_6 = $this->factory->blog->create_object(
			[
				'domain' => 'example6.org',
				'title'  => 'Example Site 6',
			]
		);
		update_site_meta( $blog_6, 'ep_indexable', 'no' );
		$this->assertCount( 6, Utils\get_sites() );

		// Test the `$only_indexable` parameter
		$this->assertCount( 2, Utils\get_sites( 0, true ) );

		// Test the `$limit` parameter
		$this->assertCount( 1, Utils\get_sites( 1, true ) );
	}

	/**
	 * Test the `ep_indexable_sites_args` filter in the `get_sites()` method
	 *
	 * @since 4.7.0
	 * @group utils
	 * @group skip-on-single-site
	 */
	public function test_get_sites_ep_indexable_sites_args_filter() {
		$add_args = function ( $args ) {
			$this->assertSame( 3, $args['number'] );
			return $args;
		};
		add_filter( 'ep_indexable_sites_args', $add_args );

		Utils\get_sites( 3 );
		$this->assertGreaterThanOrEqual( 1, did_filter( 'ep_indexable_sites_args' ) );
	}

	/**
	 * Test the `ep_indexable_sites` filter in the `get_sites()` method
	 *
	 * @since 4.7.0
	 * @group utils
	 * @group skip-on-single-site
	 */
	public function test_get_sites_ep_indexable_sites_filter() {
		$add_site = function ( $sites ) {
			$this->assertIsArray( $sites );
			$sites['test'] = true;
			return $sites;
		};
		add_filter( 'ep_indexable_sites', $add_site );

		$sites = Utils\get_sites();
		$this->assertGreaterThanOrEqual( 1, did_filter( 'ep_indexable_sites' ) );
		$this->assertTrue( $sites['test'] );
	}

	/**
	 * Test the `is_top_level_admin_context` function
	 *
	 * @since 5.0.0
	 * @group utils
	 */
	public function test_is_top_level_admin_context() {
		if ( is_multisite() ) {
			// It will be in network admin mode by default as `WP_NETWORK_ADMIN` is set in bootstrap.php
			$this->assertTrue( Utils\is_top_level_admin_context() );
			set_current_screen( '/' );
			$this->assertFalse( Utils\is_top_level_admin_context() );
		} else {
			set_current_screen( 'edit-comments.php' );
			$this->assertTrue( Utils\is_top_level_admin_context() );
		}
	}

	/**
	 * Test get_post_types_for_tax_query does not error when is_tax is true
	 * but the queried object is invalid.
	 *
	 * @since 5.3.3
	 * @group utils
	 */
	public function test_get_post_types_for_tax_query_invalid_queried_object() {
		$query                 = new \WP_Query();
		$query->is_tax         = true;
		$query->queried_object = new \stdClass();

		$this->assertSame( [], Utils\get_post_types_for_tax_query( $query ) );
	}

	/**
	 * Tests the feature settings field types, and their filter.
	 *
	 * @since 5.3.6
	 * @group utils
	 */
	public function test_get_settings_field_types() {
		$this->assertContains( 'combobox', Utils\get_settings_field_types() );
		$this->assertContains( 'select', Utils\get_settings_field_types() );

		$remove_combobox = function ( $types ) {
			return array_diff( $types, [ 'combobox' ] );
		};
		add_filter( 'ep_settings_field_types', $remove_combobox );

		$this->assertNotContains( 'combobox', Utils\get_settings_field_types() );

		remove_filter( 'ep_settings_field_types', $remove_combobox );
	}

	/**
	 * Tests get_term_object_ids() returns each object once, in ascending order, across several terms
	 *
	 * @since 5.3.6
	 * @group utils
	 */
	public function test_get_term_object_ids_for_several_terms() {
		$term_1 = $this->factory->term->create( [ 'taxonomy' => 'post_tag' ] );
		$term_2 = $this->factory->term->create( [ 'taxonomy' => 'post_tag' ] );

		$in_both   = $this->factory->post->create();
		$in_term_2 = $this->factory->post->create();
		$in_term_1 = $this->factory->post->create();
		wp_set_object_terms( $in_both, [ $term_1, $term_2 ], 'post_tag' );
		wp_set_object_terms( $in_term_2, [ $term_2 ], 'post_tag' );
		wp_set_object_terms( $in_term_1, [ $term_1 ], 'post_tag' );

		$expected = [ $in_both, $in_term_2, $in_term_1 ];

		// Both terms in one query
		$this->assertSame( $expected, Utils\get_term_object_ids( [ $term_1, $term_2 ], 'post_tag' ) );

		// One object ID per query, so each term is queried separately and their results are merged
		add_filter(
			'ep_term_object_ids_chunk_size',
			function () {
				return 1;
			}
		);

		$this->assertSame( $expected, Utils\get_term_object_ids( [ $term_1, $term_2 ], 'post_tag' ) );
		$this->assertSame( [], Utils\get_term_object_ids( [ $term_1 ], 'category' ) );
		$this->assertSame( [], Utils\get_term_object_ids( [], 'post_tag' ) );
	}

	/**
	 * Tests get_term_object_ids() stops at the limit, counting objects shared by several terms once
	 *
	 * @since 5.3.6
	 * @group utils
	 */
	public function test_get_term_object_ids_limit() {
		$term_1 = $this->factory->term->create( [ 'taxonomy' => 'post_tag' ] );
		$term_2 = $this->factory->term->create( [ 'taxonomy' => 'post_tag' ] );

		$post_ids = $this->factory->post->create_many( 4 );
		wp_set_object_terms( $post_ids[0], [ $term_1, $term_2 ], 'post_tag' );
		wp_set_object_terms( $post_ids[1], [ $term_1, $term_2 ], 'post_tag' );
		wp_set_object_terms( $post_ids[2], [ $term_2 ], 'post_tag' );
		wp_set_object_terms( $post_ids[3], [ $term_2 ], 'post_tag' );

		// One object ID per query, so each term is its own batch and the second one repeats the first one's objects
		add_filter(
			'ep_term_object_ids_chunk_size',
			function () {
				return 1;
			}
		);

		$this->assertSame( array_slice( $post_ids, 0, 3 ), Utils\get_term_object_ids( [ $term_1, $term_2 ], 'post_tag', 3 ) );
		$this->assertSame( $post_ids, Utils\get_term_object_ids( [ $term_1, $term_2 ], 'post_tag' ) );
	}

	/**
	 * Test the `get_admin_capability` function.
	 *
	 * @group utils
	 * @since 5.3.7
	 */
	public function test_get_admin_capability() {
		$expected = is_multisite() ? 'manage_network_elasticpress' : 'manage_elasticpress';
		$this->assertSame( $expected, Utils\get_admin_capability() );

		// The context is passed to the filter of the capability in use.
		$filter = function ( $capability, $context ) {
			return 'synonyms' === $context ? 'custom_capability' : $capability;
		};
		add_filter( is_multisite() ? 'ep_network_capability' : 'ep_capability', $filter, 10, 2 );

		$this->assertSame( 'custom_capability', Utils\get_admin_capability( 'synonyms' ) );
		$this->assertSame( $expected, Utils\get_admin_capability() );
	}

	/**
	 * Test the `redact_url_credentials` function.
	 *
	 * @dataProvider redact_url_credentials_data_provider
	 * @group utils
	 * @since 5.3.7
	 *
	 * @param mixed $url              URL.
	 * @param mixed $expected_masked  Expected result when masking the password (default).
	 * @param mixed $expected_removed Expected result when removing the credentials.
	 */
	public function test_redact_url_credentials( $url, $expected_masked, $expected_removed ) {
		$this->assertSame( $expected_masked, Utils\redact_url_credentials( $url ) );
		$this->assertSame( $expected_removed, Utils\redact_url_credentials( $url, true ) );
	}

	/**
	 * Data provider for the `test_redact_url_credentials` method.
	 *
	 * @since 5.3.7
	 * @return array
	 */
	public function redact_url_credentials_data_provider(): array {
		return [
			'user and password'         => [ 'https://user:pass@example.com:9200/', 'https://user:********@example.com:9200/', 'https://example.com:9200/' ],
			'long password'             => [ 'https://user:' . str_repeat( 'x', 40 ) . '@example.com', 'https://user:********@example.com', 'https://example.com' ],
			'user only'                 => [ 'http://user@example.com', 'http://user@example.com', 'http://example.com' ],
			'empty password'            => [ 'http://user:@example.com', 'http://user:********@example.com', 'http://example.com' ],
			'`@` and `:` in password'   => [ 'https://user:p@s:s@example.com/index/_search', 'https://user:********@example.com/index/_search', 'https://example.com/index/_search' ],
			'encoded characters'        => [ 'https://us%40er:p%3Ass@example.com', 'https://us%40er:********@example.com', 'https://example.com' ],
			'no scheme'                 => [ 'user:pass@example.com:9200', 'user:********@example.com:9200', 'example.com:9200' ],
			'protocol-relative'         => [ '//user:pass@example.com', '//user:********@example.com', '//example.com' ],
			'no credentials'            => [ 'https://example.com:9200/', 'https://example.com:9200/', 'https://example.com:9200/' ],
			'`@` in the path'           => [ 'https://example.com/@user', 'https://example.com/@user', 'https://example.com/@user' ],
			'`@` in the query'          => [ 'https://example.com/?email=a@b.com', 'https://example.com/?email=a@b.com', 'https://example.com/?email=a@b.com' ],
			'credentials and `@` later' => [ 'https://user:pass@example.com/?email=a@b.com', 'https://user:********@example.com/?email=a@b.com', 'https://example.com/?email=a@b.com' ],
			'empty string'              => [ '', '', '' ],
			'not a string'              => [ false, false, false ],
		];
	}
}
