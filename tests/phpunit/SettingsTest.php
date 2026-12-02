<?php

namespace WP_Piwik\Tests;

use WP_Piwik\Settings;

class SettingsTest extends WP_Piwik_TestCase {

	const CROSS_SITE_PAYLOAD = '<script>alert(1);</script>';

	public function test_global_option_defaults_are_used_when_nothing_is_stored() {
		$settings = $this->create_settings();

		$this->assertSame( 'http', $settings->get_global_option( 'piwik_mode' ) );
		$this->assertSame( 'disabled', $settings->get_global_option( 'track_mode' ) );
		$this->assertSame( 'Connect Matomo', $settings->get_global_option( 'plugin_display_name' ) );
		$this->assertTrue( $settings->get_global_option( 'cache' ) );
	}

	public function test_option_defaults_are_used_when_nothing_is_stored() {
		$settings = $this->create_settings();

		$this->assertNull( $settings->get_option( 'site_id' ) );
		$this->assertSame( '', $settings->get_option( 'tracking_code' ) );
	}

	public function test_stored_options_override_defaults() {
		$settings = $this->create_settings(
			[ 'piwik_url' => 'https://stats.example.org/' ],
			[ 'site_id' => 5 ]
		);

		$this->assertSame( 'https://stats.example.org/', $settings->get_global_option( 'piwik_url' ) );
		$this->assertEquals( 5, $settings->get_option( 'site_id' ) );
	}

	public function test_set_global_option_changes_value_without_saving() {
		$settings = $this->create_settings();

		$settings->set_global_option( 'piwik_url', 'https://stats.example.org/' );

		$this->assertSame( 'https://stats.example.org/', $settings->get_global_option( 'piwik_url' ) );
		$this->assertFalse( get_option( 'wp-piwik_global-piwik_url' ) );
	}

	public function test_set_option_changes_value_for_current_blog() {
		$settings = $this->create_settings();

		$settings->set_option( 'site_id', 7 );

		$this->assertSame( 7, $settings->get_option( 'site_id' ) );
	}

	public function test_save_persists_changed_settings_as_options() {
		$settings = $this->create_settings();

		$settings->set_global_option( 'piwik_url', 'https://stats.example.org/' );
		$settings->save();

		$this->assertSame( 'https://stats.example.org/', get_option( 'wp-piwik_global-piwik_url' ) );
	}

	public function test_save_does_nothing_when_no_settings_changed() {
		$settings = $this->create_settings();

		$settings->save();

		$this->assertFalse( get_option( 'wp-piwik_global-piwik_mode' ) );
	}

	public function test_save_updates_role_capabilities() {
		$settings = $this->create_settings();
		$settings->set_global_option( 'capability_read_stats', [ 'administrator' => true ] );
		$settings->save();

		$administrator = get_role( 'administrator' );
		$this->assertTrue( $administrator->has_cap( 'wp-piwik_read_stats' ) );
		$this->assertFalse( $administrator->has_cap( 'wp-piwik_stealth' ) );
		$this->assertFalse( get_role( 'editor' )->has_cap( 'wp-piwik_read_stats' ) );

		// the database is rolled back automatically, but the in-memory role
		// objects are not, so remove the capability explicitly
		wp_roles()->remove_cap( 'administrator', 'wp-piwik_read_stats' );
	}

	public function test_get_not_empty_global_option_falls_back_to_default() {
		$settings = $this->create_settings();

		$settings->set_global_option( 'plugin_display_name', '' );

		$this->assertSame( 'Connect Matomo', $settings->get_not_empty_global_option( 'plugin_display_name' ) );
	}

	public function test_get_matomo_url_in_http_mode() {
		$settings = $this->create_settings(
			[
				'piwik_mode' => 'http',
				'piwik_url'  => 'https://stats.example.org/',
			]
		);

		$this->assertSame( 'https://stats.example.org/', $settings->get_matomo_url() );
	}

	public function test_get_matomo_url_in_cloud_mode() {
		$settings = $this->create_settings(
			[
				'piwik_mode' => 'cloud',
				'piwik_user' => 'myuser',
			]
		);

		$this->assertSame( 'https://myuser.innocraft.cloud/', $settings->get_matomo_url() );
	}

	public function test_get_matomo_url_in_matomo_cloud_mode() {
		$settings = $this->create_settings(
			[
				'piwik_mode'  => 'cloud-matomo',
				'matomo_user' => 'mymatomo',
			]
		);

		$this->assertSame( 'https://mymatomo.matomo.cloud/', $settings->get_matomo_url() );
	}

	public function test_get_matomo_url_in_php_mode_should_use_the_url_of_a_site_that_names_one() {
		$settings = $this->create_settings(
			[
				'piwik_mode' => 'php',
				'piwik_url'  => 'https://stats.example.org/',
			]
		);

		$this->assertSame( 'https://stats.example.org/', $settings->get_matomo_url() );
	}

	public function test_get_matomo_url_in_php_mode_should_ask_matomo_when_the_site_names_no_url() {
		$settings = $this->create_settings( [ 'piwik_mode' => 'php' ] );

		// a site connected this way names Matomo by path, so Matomo is the one that knows
		// the URL it answers under. there is none on this server's filesystem to ask.
		$this->assertSame( '', $settings->get_matomo_url() );
	}

	public function test_is_tracking_enabled() {
		$settings = $this->create_settings();
		$this->assertFalse( $settings->is_tracking_enabled() );

		$settings = $this->create_settings( [ 'track_mode' => 'default' ] );
		$this->assertTrue( $settings->is_tracking_enabled() );
	}

	public function test_is_ai_bot_tracking_enabled() {
		$settings = $this->create_settings();
		$this->assertFalse( $settings->is_ai_bot_tracking_enabled() );

		$settings = $this->create_settings( [ Settings::TRACK_AI_BOTS => true ] );
		$this->assertTrue( $settings->is_ai_bot_tracking_enabled() );
	}

	public function test_is_ai_bot_tracking_enabled_via_esi_includes() {
		$settings = $this->create_settings();
		$this->assertFalse( $settings->is_ai_bot_tracking_enabled_via_esi_includes() );

		$settings = $this->create_settings( [ Settings::TRACK_AI_BOTS_USING_ESI => true ] );
		$this->assertTrue( $settings->is_ai_bot_tracking_enabled_via_esi_includes() );
		$this->assertTrue( $settings->is_track_via_esi_enabled() );
	}

	public function test_get_debug_data_masks_the_auth_token() {
		$settings = $this->create_settings( [ 'piwik_token' => 'secret-token' ] );
		$debug    = $settings->get_debug_data();
		$this->assertSame( 'set', $debug['global_settings']['piwik_token'] );

		$settings = $this->create_settings( [ 'piwik_token' => '' ] );
		$debug    = $settings->get_debug_data();
		$this->assertSame( 'not set', $debug['global_settings']['piwik_token'] );
	}

	public function test_apply_changes_normalizes_and_persists_the_configuration() {
		$this->log_in_as_a_user_who_may_publish_script();

		$settings = $this->create_settings();

		$settings->apply_changes(
			[
				'piwik_mode'       => 'http',
				'piwik_url'        => 'https://stats.example.org', // no trailing slash
				'piwik_token'      => '&token_auth=abc123',
				'auto_site_config' => false,
				'site_id'          => '9',
				'track_mode'       => 'manually',
				'tracking_code'    => "<script>alert(\\'x\\');</script>",
				'noscript_code'    => '<noscript>manual</noscript>',
			]
		);

		$this->assertSame( 'https://stats.example.org/', $settings->get_global_option( 'piwik_url' ) );
		$this->assertSame( 'abc123', $settings->get_global_option( 'piwik_token' ) );
		$this->assertSame( 9, $settings->get_option( 'site_id' ) );
		$this->assertSame( "<script>alert('x');</script>", $settings->get_option( 'tracking_code' ) );
		$this->assertSame( '<noscript>manual</noscript>', $settings->get_option( 'noscript_code' ) );

		// unlisted settings fall back to their defaults and everything is persisted
		$this->assertSame( 'manually', get_option( 'wp-piwik_global-track_mode' ) );
		$this->assertSame( 'yesterday', get_option( 'wp-piwik_global-default_date' ) );
		$this->assertNotEmpty( $settings->get_global_option( 'last_settings_update' ) );
	}

	public function test_apply_changes_should_keep_the_version_history_the_settings_form_does_not_carry() {
		$settings = $this->create_settings( [ 'version_history' => [ '1.1.11', '1.1.12' ] ] );

		$settings->apply_changes( [ 'piwik_mode' => 'http' ] );

		$this->assertSame( [ '1.1.11', '1.1.12' ], $settings->get_global_option( 'version_history' ) );
		$this->assertSame( [ '1.1.11', '1.1.12' ], get_option( 'wp-piwik_global-version_history' ) );
	}

	public function test_apply_changes_should_ignore_a_version_history_the_request_carries() {
		$settings = $this->create_settings( [ 'version_history' => [ '1.1.12' ] ] );

		$settings->apply_changes(
			[
				'piwik_mode'      => 'http',
				'version_history' => [ '9.9.9' ],
			]
		);

		$this->assertSame( [ '1.1.12' ], $settings->get_global_option( 'version_history' ) );
	}

	public function test_get_global_option_defaults_the_shortcode_author_check_to_enabled() {
		$settings = $this->create_settings();

		$this->assertTrue( $settings->get_global_option( 'shortcode_author_check' ) );
	}

	public function test_apply_changes_persists_a_disabled_shortcode_author_check() {
		$settings = $this->create_settings();

		$settings->apply_changes(
			[
				'shortcodes'             => 1,
				'shortcode_author_check' => 0,
			]
		);

		$this->assertFalse( (bool) $settings->get_global_option( 'shortcode_author_check' ) );
		$this->assertSame( '0', (string) get_option( 'wp-piwik_global-shortcode_author_check' ) );
	}

	public function test_apply_changes_re_enables_a_shortcode_author_check_the_form_did_not_submit() {
		$settings = $this->create_settings( [ 'shortcode_author_check' => 0 ] );

		// apply_changes() writes the default for every setting missing from the
		// submitted configuration, so a settings form that stops rendering this row
		// silently turns the check back on
		$settings->apply_changes( [ 'shortcodes' => 1 ] );

		$this->assertTrue( (bool) $settings->get_global_option( 'shortcode_author_check' ) );
	}

	public function test_apply_changes_requests_site_id_when_auto_config_is_enabled() {
		$plugin                = new \WP_Piwik_Test_Mock_Plugin();
		$plugin->piwik_site_id = 42;
		$settings              = new Settings( $plugin );

		$settings->apply_changes(
			[
				'auto_site_config' => true,
				'site_id'          => '',
				'track_mode'       => 'disabled',
			]
		);

		$this->assertSame( 42, $settings->get_option( 'site_id' ) );
	}

	public function test_apply_changes_normalizes_the_cookie_allowlist() {
		$settings = $this->create_settings();

		$settings->apply_changes( [ 'cookie_allowlist' => "  _pk_* ,mtm_*,\n_pk_*  " ] );

		$this->assertSame( '_pk_*, mtm_*', $settings->get_global_option( 'cookie_allowlist' ) );
	}

	/**
	 * @dataProvider get_unusable_cookie_allowlists
	 *
	 * @param mixed $value allow list to store
	 */
	public function test_apply_changes_turns_an_unusable_cookie_allowlist_off( $value ) {
		$settings = $this->create_settings();

		$settings->apply_changes( [ 'cookie_allowlist' => $value ] );

		// storing it as an empty value keeps the settings screen honest: an allow list that matches
		// nothing must not look like an active filter
		$this->assertSame( '', $settings->get_global_option( 'cookie_allowlist' ) );
	}

	public function get_unusable_cookie_allowlists() {
		return [
			'only separators'   => [ ',,,' ],
			'whitespace'        => [ " ,\t, " ],
			'bare wildcard'     => [ '*' ],
			'invalid names'     => [ 'bad;entry, "quoted", a=b, foo bar' ],
			'array'             => [ [ '_pk_*' ] ],
			'null'              => [ null ],
			'too long an entry' => [ str_repeat( 'a', 129 ) ],
		];
	}

	public function test_parse_cookie_allowlist_keeps_valid_entries_only() {
		$this->assertSame(
			[ '_pk_*', 'mtm_consent', '_pk_id.1.1fff' ],
			Settings::parse_cookie_allowlist( '_pk_*, bad;entry, mtm_consent, *, , _pk_id.1.1fff' )
		);
	}

	public function test_parse_cookie_allowlist_caps_the_number_of_entries() {
		$value = implode( ',', array_map( fn ( $i ) => 'cookie_' . $i, range( 1, 200 ) ) );

		$entries = Settings::parse_cookie_allowlist( $value );

		$this->assertCount( Settings::COOKIE_ALLOWLIST_MAX_ENTRIES, $entries );
		$this->assertSame( 'cookie_1', $entries[0] );
	}

	public function test_parse_cookie_allowlist_caps_the_overall_length_without_truncating_an_entry() {
		// stay under the entry count limit so that the length limit is what cuts the list short
		$names   = array_map( fn ( $i ) => str_pad( 'cookie_' . $i . '_', 120, 'x' ), range( 1, 40 ) );
		$entries = Settings::parse_cookie_allowlist( implode( ',', $names ) . ',never_read' );

		$this->assertGreaterThan( 0, count( $entries ) );
		$this->assertLessThan( count( $names ), count( $entries ) );
		$this->assertNotContains( 'never_read', $entries );
		foreach ( $entries as $entry ) {
			// a cut off entry would be a different, shorter cookie name, so it is dropped entirely
			$this->assertContains( $entry, $names );
		}
	}

	public function test_get_matomo_mode_options_should_not_offer_the_deprecated_php_api() {
		$settings = $this->create_settings( [ 'piwik_mode' => 'http' ] );

		$this->assertSame(
			[ 'disabled', 'http', 'cloud-matomo', 'cloud' ],
			array_keys( $settings->get_matomo_mode_options() )
		);
	}

	public function test_get_matomo_mode_options_should_keep_the_php_api_for_a_site_still_using_it() {
		$settings = $this->create_settings( [ 'piwik_mode' => 'php' ] );

		$options = $settings->get_matomo_mode_options();

		// dropping the entry would make saving the settings page silently switch the
		// site to another connection method
		$this->assertSame( [ 'disabled', 'http', 'php', 'cloud-matomo', 'cloud' ], array_keys( $options ) );
		$this->assertStringContainsString( 'deprecated', $options['php'] );
	}

	/**
	 * @dataProvider get_offered_connection_methods
	 */
	public function test_check_piwik_mode_should_keep_a_connection_method_the_settings_page_offers( $piwik_mode ) {
		$settings = $this->create_settings();

		$this->assertSame( $piwik_mode, $settings->check_piwik_mode( $piwik_mode ) );
	}

	public function get_offered_connection_methods() {
		return [
			'disabled'     => [ 'disabled' ],
			'http'         => [ 'http' ],
			'cloud'        => [ 'cloud' ],
			'cloud-matomo' => [ 'cloud-matomo' ],
		];
	}

	public function test_check_piwik_mode_should_keep_the_deprecated_php_api_for_a_site_still_using_it() {
		$settings = $this->create_settings( [ 'piwik_mode' => 'php' ] );
		$this->assertSame( 'php', $settings->check_piwik_mode( 'php' ) );
	}

	public function test_check_piwik_mode_should_reject_the_deprecated_php_api_for_a_site_not_using_it() {
		$settings = $this->create_settings( [ 'piwik_mode' => 'cloud' ] );
		$this->assertSame( 'cloud', $settings->check_piwik_mode( 'php' ) );
	}

	/**
	 * @dataProvider get_values_that_are_not_a_connection_method
	 */
	public function test_check_piwik_mode_should_reject_a_value_that_is_not_a_connection_method( $value ) {
		$settings = $this->create_settings( [ 'piwik_mode' => 'cloud' ] );
		$this->assertSame( 'cloud', $settings->check_piwik_mode( $value ) );
	}

	public function get_values_that_are_not_a_connection_method() {
		return [
			'an unknown method' => [ 'ftp' ],
			'the option label'  => [ 'Self-hosted (HTTP API, default)' ],
			'an empty string'   => [ '' ],
			'null'              => [ null ],
			'an array'          => [ [ 'http' ] ],
		];
	}

	public function test_apply_changes_should_reject_a_connection_method_the_settings_page_does_not_offer() {
		$settings = $this->create_settings( [ 'piwik_mode' => 'cloud' ] );

		$settings->apply_changes( [ 'piwik_mode' => 'php' ] );

		$this->assertSame( 'cloud', $settings->get_global_option( 'piwik_mode' ) );
	}

	public function test_apply_changes_should_keep_the_deprecated_php_api_for_a_site_still_using_it() {
		$settings = $this->create_settings( [ 'piwik_mode' => 'php' ] );

		$settings->apply_changes(
			[
				'piwik_mode' => 'php',
				'piwik_path' => '/var/www/matomo/',
			]
		);

		$this->assertSame( 'php', $settings->get_global_option( 'piwik_mode' ) );
		$this->assertSame( '/var/www/matomo/', $settings->get_global_option( 'piwik_path' ) );
	}

	public function test_apply_changes_should_leave_a_site_that_names_no_matomo_with_an_empty_url() {
		$settings = $this->create_settings( [ 'piwik_mode' => 'php' ] );

		$settings->apply_changes(
			[
				'piwik_mode' => 'php',
				'piwik_path' => '/var/www/matomo/',
				'piwik_url'  => '',
			]
		);

		$this->assertSame( '', $settings->get_global_option( 'piwik_url' ) );
		$this->assertSame( '', $settings->get_matomo_url() );
	}

	public function test_apply_changes_should_slash_a_matomo_url_that_does_not_end_in_one() {
		$settings = $this->create_settings();

		$settings->apply_changes( [ 'piwik_url' => 'https://stats.example.org' ] );

		$this->assertSame( 'https://stats.example.org/', $settings->get_global_option( 'piwik_url' ) );
	}

	/**
	 * @dataProvider get_matomo_urls_that_are_no_web_address
	 */
	public function test_apply_changes_should_not_store_a_matomo_url_that_is_no_web_address( $matomo_url ) {
		$settings = $this->create_settings( [ 'piwik_url' => 'https://matomo.example.org/' ] );

		$settings->apply_changes( [ 'piwik_url' => $matomo_url ] );

		$this->assertSame( 'https://matomo.example.org/', $settings->get_global_option( 'piwik_url' ) );
	}

	public function get_matomo_urls_that_are_no_web_address() {
		return [
			'another protocol'             => [ 'ftp://matomo.example.org/' ],
			'another protocol, upper case' => [ 'FTP://matomo.example.org/' ],
			'data'                         => [ 'data:text/html,matomo' ],
			'mail'                         => [ 'mailto:matomo@example.org' ],
			'a path only'                  => [ '/matomo/' ],
		];
	}

	/**
	 * @dataProvider get_matomo_urls_that_are_web_addresses
	 */
	public function test_apply_changes_should_store_a_matomo_url_that_is_a_web_address( $matomo_url, $expected ) {
		$settings = $this->create_settings( [ 'piwik_url' => 'https://matomo.example.org/' ] );

		$settings->apply_changes( [ 'piwik_url' => $matomo_url ] );

		$this->assertSame( $expected, $settings->get_global_option( 'piwik_url' ) );
	}

	public function get_matomo_urls_that_are_web_addresses() {
		return [
			'http'              => [ 'http://stats.example.org/matomo/', 'http://stats.example.org/matomo/' ],
			'https, upper case' => [ 'HTTPS://stats.example.org', 'HTTPS://stats.example.org/' ],
			'with a port'       => [ 'https://stats.example.org:8443/', 'https://stats.example.org:8443/' ],
			'no protocol'       => [ '//stats.example.org/', 'https://stats.example.org/' ],
			'with white space'  => [ ' https://stats.example.org/ ', 'https://stats.example.org/' ],
			'a host only'       => [ 'stats.example.org/matomo', 'https://stats.example.org/matomo/' ],
			'a host and port'   => [ 'stats.example.org:8080/', 'https://stats.example.org:8080/' ],
		];
	}

	public function test_apply_changes_should_keep_a_stored_matomo_url_that_is_no_web_address() {
		$settings = $this->create_settings( [ 'piwik_url' => 'stats.example.org/' ] );

		$settings->apply_changes( [ 'piwik_url' => 'stats.example.org/' ] );

		$this->assertSame( 'stats.example.org/', $settings->get_global_option( 'piwik_url' ) );
	}

	/**
	 * @dataProvider get_matomo_urls_and_whether_they_are_rejected
	 */
	public function test_is_rejected_should_tell_whether_a_new_matomo_url_was_not_stored( $matomo_url, $expected ) {
		$settings = $this->create_settings( [ 'piwik_url' => 'https://matomo.example.org/' ] );

		$settings->apply_changes( [ 'piwik_url' => $matomo_url ] );

		$this->assertSame( $expected, $settings->is_rejected( 'piwik_url' ) );
	}

	public function get_matomo_urls_and_whether_they_are_rejected() {
		return [
			'another protocol' => [ 'ftp://matomo.example.org/', true ],
			'a web address'    => [ 'https://stats.example.org/', false ],
			'unchanged'        => [ 'https://matomo.example.org/', false ],
		];
	}

	/**
	 * @dataProvider get_cloud_account_names_that_are_accepted
	 */
	public function test_apply_changes_should_store_a_valid_cloud_account_name( $key, $account, $expected ) {
		$settings = $this->create_settings( [ $key => 'stored' ] );

		$settings->apply_changes( [ $key => $account ] );

		$this->assertSame( $expected, $settings->get_global_option( $key ) );
		$this->assertFalse( $settings->is_rejected( $key ) );
	}

	public function get_cloud_account_names_that_are_accepted() {
		$cases = [];
		foreach ( [ 'piwik_user', 'matomo_user' ] as $key ) {
			$cases[ $key . ', letters' ]       = [ $key, 'mysite', 'mysite' ];
			$cases[ $key . ', a hyphen' ]      = [ $key, 'my-site', 'my-site' ];
			$cases[ $key . ', digits' ]        = [ $key, 'site2', 'site2' ];
			$cases[ $key . ', upper case' ]    = [ $key, 'MySite', 'mysite' ];
			$cases[ $key . ', white space' ]   = [ $key, ' mysite ', 'mysite' ];
			$cases[ $key . ', 63 characters' ] = [ $key, str_repeat( 'a', 63 ), str_repeat( 'a', 63 ) ];
			$cases[ $key . ', empty' ]         = [ $key, '', '' ];
			$cases[ $key . ', unchanged' ]     = [ $key, 'stored', 'stored' ];
		}
		return $cases;
	}

	/**
	 * @dataProvider get_cloud_account_names_that_are_rejected
	 */
	public function test_apply_changes_should_not_store_an_invalid_cloud_account_name( $key, $account ) {
		$settings = $this->create_settings( [ $key => 'stored' ] );

		$settings->apply_changes( [ $key => $account ] );

		$this->assertSame( 'stored', $settings->get_global_option( $key ) );
		$this->assertTrue( $settings->is_rejected( $key ) );
	}

	public function get_cloud_account_names_that_are_rejected() {
		$cases = [];
		foreach ( [ 'piwik_user', 'matomo_user' ] as $key ) {
			$cases[ $key . ', a space' ]         = [ $key, 'my site' ];
			$cases[ $key . ', an underscore' ]   = [ $key, 'my_site' ];
			$cases[ $key . ', leading hyphen' ]  = [ $key, '-mysite' ];
			$cases[ $key . ', trailing hyphen' ] = [ $key, 'mysite-' ];
			$cases[ $key . ', 64 characters' ]   = [ $key, str_repeat( 'a', 64 ) ];
		}
		return $cases;
	}

	/**
	 * @dataProvider get_cloud_modes
	 */
	public function test_get_matomo_url_should_be_empty_for_a_stored_invalid_cloud_account_name( $mode, $key ) {
		$settings = $this->create_settings(
			[
				'piwik_mode' => $mode,
				$key         => 'my site',
			]
		);

		$this->assertSame( '', $settings->get_cloud_url() );
		$this->assertSame( '', $settings->get_matomo_url() );
	}

	public function get_cloud_modes() {
		return [
			'InnoCraft Cloud' => [ 'cloud', 'piwik_user' ],
			'Matomo Cloud'    => [ 'cloud-matomo', 'matomo_user' ],
		];
	}

	public function test_get_cloud_url_should_be_empty_when_no_cloud_mode_is_used() {
		$settings = $this->create_settings(
			[
				'piwik_mode' => 'http',
				'piwik_user' => 'mysite',
			]
		);

		$this->assertSame( '', $settings->get_cloud_url() );
	}

	public function test_apply_changes_should_keep_the_proxy_url_the_tracking_code_was_generated_with() {
		$settings = $this->create_settings( [ 'proxy_url' => '//matomo.example.org/' ] );

		$settings->apply_changes( [ 'proxy_url' => 'https://stats.example.org/' ] );

		$this->assertSame( '//matomo.example.org/', $settings->get_global_option( 'proxy_url' ) );
	}

	public function test_check_network_activation_is_false_when_not_network_activated() {
		$settings = $this->create_settings();

		$this->assertFalse( $settings->check_network_activation() );
	}

	public function test_network_activation_reads_global_options_from_site_options() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'This test requires a multisite installation.' );
		}

		update_site_option( 'active_sitewide_plugins', [ 'wp-piwik/wp-piwik.php' => time() ] );
		update_site_option( 'wp-piwik_global-piwik_url', 'https://network.example.org/' );
		update_option( 'wp-piwik_global-piwik_url', 'https://single.example.org/' );

		$settings = new Settings( new \WP_Piwik_Test_Mock_Plugin() );

		$this->assertSame( 'https://network.example.org/', $settings->get_global_option( 'piwik_url' ) );
	}

	public function test_apply_changes_should_not_store_a_script_in_manual_tracking_code_for_a_user_without_unfiltered_html() {
		$this->log_in_as_a_network_site_administrator();

		$settings = $this->create_settings();

		$settings->apply_changes(
			[
				'track_mode'    => 'manually',
				'tracking_code' => self::CROSS_SITE_PAYLOAD,
			]
		);

		$this->assertStringNotContainsString( '<script', $settings->get_option( 'tracking_code' ) );
	}

	public function test_apply_changes_should_not_store_a_script_in_manual_noscript_code_for_a_user_without_unfiltered_html() {
		$this->log_in_as_a_network_site_administrator();

		$settings = $this->create_settings();

		$settings->apply_changes(
			[
				'track_mode'    => 'manually',
				'tracking_code' => '',
				'noscript_code' => self::CROSS_SITE_PAYLOAD,
			]
		);

		$this->assertStringNotContainsString( '<script', $settings->get_option( 'noscript_code' ) );
	}

	public function test_apply_changes_should_store_manual_tracking_code_for_a_user_with_unfiltered_html() {
		$this->log_in_as_a_user_who_may_publish_script();

		$settings = $this->create_settings();

		$settings->apply_changes(
			[
				'track_mode'    => 'manually',
				'tracking_code' => self::CROSS_SITE_PAYLOAD,
			]
		);

		$this->assertSame( self::CROSS_SITE_PAYLOAD, $settings->get_option( 'tracking_code' ) );
	}

	public function test_apply_changes_should_not_enable_manual_track_mode_for_a_user_without_unfiltered_html() {
		$this->log_in_as_a_network_site_administrator();

		$settings = $this->create_settings( [ 'track_mode' => 'default' ] );

		$settings->apply_changes( [ 'track_mode' => 'manually' ] );

		$this->assertSame( 'default', $settings->get_global_option( 'track_mode' ) );
	}

	public function test_apply_changes_should_reject_a_tracking_mode_the_settings_page_does_not_offer() {
		$this->log_in_as_a_user_who_may_publish_script();

		$settings = $this->create_settings( [ 'track_mode' => 'default' ] );

		$settings->apply_changes( [ 'track_mode' => 'no-such-mode' ] );

		$this->assertSame( 'default', $settings->get_global_option( 'track_mode' ) );
	}

	public function test_get_track_mode_options_should_offer_manual_mode_to_a_user_with_unfiltered_html() {
		$this->log_in_as_a_user_who_may_publish_script();

		$this->assertArrayHasKey( 'manually', $this->create_settings()->get_track_mode_options() );
	}

	public function test_get_track_mode_options_should_not_offer_manual_mode_to_a_user_without_unfiltered_html() {
		$this->log_in_as_a_network_site_administrator();

		$options = $this->create_settings()->get_track_mode_options();

		$this->assertArrayNotHasKey( 'manually', $options );
		// the modes whose code Connect Matomo generates itself stay available
		$this->assertArrayHasKey( 'default', $options );
		$this->assertArrayHasKey( 'proxy', $options );
	}

	public function test_get_track_mode_options_should_keep_manual_mode_for_a_site_already_using_it() {
		$this->log_in_as_a_network_site_administrator();

		$settings = $this->create_settings( [ 'track_mode' => 'manually' ] );

		$this->assertArrayHasKey( 'manually', $settings->get_track_mode_options() );
	}

	public function test_apply_changes_should_keep_configuring_ordinary_settings_for_a_user_without_unfiltered_html() {
		$this->log_in_as_a_network_site_administrator();

		$settings = $this->create_settings();

		$settings->apply_changes(
			[
				'piwik_mode'       => 'http',
				'piwik_url'        => 'https://stats.example.org/',
				'auto_site_config' => false,
				'site_id'          => '3',
				'track_mode'       => 'default',
				'track_search'     => true,
			]
		);

		// the delegated administrator is still meant to run analytics on their own site
		$this->assertSame( 'https://stats.example.org/', $settings->get_global_option( 'piwik_url' ) );
		$this->assertSame( 3, $settings->get_option( 'site_id' ) );
		$this->assertSame( 'default', $settings->get_global_option( 'track_mode' ) );
		$this->assertTrue( (bool) $settings->get_global_option( 'track_search' ) );
	}

	public function test_apply_changes_should_keep_the_manual_tracking_code_when_the_request_omits_the_track_mode() {
		$this->log_in_as_a_network_site_administrator();

		$settings = $this->create_settings(
			[ 'track_mode' => 'manually' ],
			[
				'tracking_code' => self::CROSS_SITE_PAYLOAD,
				'noscript_code' => self::CROSS_SITE_PAYLOAD,
			]
		);

		$settings->apply_changes(
			[
				'tracking_code' => '',
				'noscript_code' => '',
			]
		);

		$this->assertSame( self::CROSS_SITE_PAYLOAD, $settings->get_option( 'tracking_code' ) );
		$this->assertSame( self::CROSS_SITE_PAYLOAD, $settings->get_option( 'noscript_code' ) );
	}

	public function test_apply_changes_should_escape_html_in_the_plugin_display_name() {
		$this->log_in_as_a_user_who_may_publish_script();

		$settings = $this->create_settings();

		$settings->apply_changes( [ 'plugin_display_name' => '<b>Stats</b> & "more"' ] );

		$this->assertSame( '&lt;b&gt;Stats&lt;/b&gt; &amp; &quot;more&quot;', $settings->get_global_option( 'plugin_display_name' ) );
	}

	public function test_save_should_not_escape_the_plugin_display_name_again() {
		$this->log_in_as_a_user_who_may_publish_script();

		$settings = $this->create_settings();
		$settings->apply_changes( [ 'plugin_display_name' => 'Stats & Insights' ] );

		// a save carrying any other change used to add a layer of escaping to the name
		$settings->set_global_option( 'revision', 1 );
		$settings->save();

		$this->assertSame( 'Stats &amp; Insights', $settings->get_global_option( 'plugin_display_name' ) );
		$this->assertSame( 'Stats &amp; Insights', get_option( 'wp-piwik_global-plugin_display_name' ) );
	}

	public function test_apply_changes_should_clear_the_tracking_code_when_a_user_without_unfiltered_html_leaves_manual_mode() {
		$this->log_in_as_a_network_site_administrator();

		$settings = $this->create_settings(
			[ 'track_mode' => 'manually' ],
			[
				'tracking_code' => self::CROSS_SITE_PAYLOAD,
				'noscript_code' => self::CROSS_SITE_PAYLOAD,
			]
		);

		$settings->apply_changes(
			[
				'track_mode'    => 'default',
				'tracking_code' => '',
				'noscript_code' => '',
			]
		);

		// code an earlier version accepted from this user would otherwise stay stored while
		// the site no longer reports the mode the review notice goes looking for
		$this->assertSame( '', $settings->get_option( 'tracking_code' ) );
		$this->assertSame( '', $settings->get_option( 'noscript_code' ) );
	}

	public function test_apply_changes_should_keep_the_tracking_code_of_a_user_without_unfiltered_html_who_stays_in_manual_mode() {
		$this->log_in_as_a_network_site_administrator();

		$settings = $this->create_settings(
			[ 'track_mode' => 'manually' ],
			[
				'tracking_code' => self::CROSS_SITE_PAYLOAD,
				'noscript_code' => self::CROSS_SITE_PAYLOAD,
			]
		);

		$settings->apply_changes(
			[
				'track_mode'    => 'manually',
				'tracking_code' => '',
				'noscript_code' => '',
			]
		);

		// the fields are read only for this user, so they cannot throw away code a privileged
		// user entered either
		$this->assertSame( self::CROSS_SITE_PAYLOAD, $settings->get_option( 'tracking_code' ) );
		$this->assertSame( self::CROSS_SITE_PAYLOAD, $settings->get_option( 'noscript_code' ) );
	}

	public function test_apply_changes_should_clear_the_tracking_code_when_a_user_with_unfiltered_html_leaves_manual_mode() {
		$this->log_in_as_a_user_who_may_publish_script();

		$settings = $this->create_settings(
			[ 'track_mode' => 'manually' ],
			[
				'tracking_code' => self::CROSS_SITE_PAYLOAD,
				'noscript_code' => self::CROSS_SITE_PAYLOAD,
			]
		);

		$settings->apply_changes(
			[
				'track_mode'    => 'default',
				'tracking_code' => '',
				'noscript_code' => '',
			]
		);

		// a generated mode writes both of them itself on the next request
		$this->assertSame( '', $settings->get_option( 'tracking_code' ) );
		$this->assertSame( '', $settings->get_option( 'noscript_code' ) );
	}

	public function test_apply_changes_should_clear_the_tracking_code_when_a_user_without_unfiltered_html_stops_tracking() {
		$this->log_in_as_a_network_site_administrator();

		$settings = $this->create_settings(
			[ 'track_mode' => 'manually' ],
			[
				'tracking_code' => self::CROSS_SITE_PAYLOAD,
				'noscript_code' => self::CROSS_SITE_PAYLOAD,
			]
		);

		$settings->apply_changes(
			[
				'track_mode'    => 'disabled',
				'tracking_code' => '',
				'noscript_code' => '',
			]
		);

		// the disabled mode holds the code for the next time tracking is turned on. leaving
		// it there would park code an earlier version let this very user enter, out of sight
		// of the review notice and ready for the settings form to turn it back on again.
		$this->assertSame( '', $settings->get_option( 'tracking_code' ) );
		$this->assertSame( '', $settings->get_option( 'noscript_code' ) );
	}

	public function test_apply_changes_should_clear_a_generated_tracking_code_when_tracking_is_stopped() {
		$this->log_in_as_a_user_who_may_publish_script();

		$settings = $this->create_settings(
			[ 'track_mode' => 'default' ],
			[
				'tracking_code' => '<!-- Matomo -->',
				'noscript_code' => '<noscript>generated</noscript>',
			]
		);

		$settings->apply_changes(
			[
				'track_mode'    => 'disabled',
				'tracking_code' => '<!-- Matomo -->',
				'noscript_code' => '<noscript>generated</noscript>',
			]
		);

		// Connect Matomo wrote this itself and writes a new one whenever tracking is turned
		// back on, so the disabled mode has nothing to hold it for
		$this->assertSame( '', $settings->get_option( 'tracking_code' ) );
		$this->assertSame( '', $settings->get_option( 'noscript_code' ) );
	}

	public function test_apply_changes_should_keep_the_tracking_code_of_a_user_with_unfiltered_html_who_stops_tracking() {
		$this->log_in_as_a_user_who_may_publish_script();

		$settings = $this->create_settings(
			[ 'track_mode' => 'manually' ],
			[
				'tracking_code' => self::CROSS_SITE_PAYLOAD,
				'noscript_code' => self::CROSS_SITE_PAYLOAD,
			]
		);

		$settings->apply_changes(
			[
				'track_mode'    => 'disabled',
				'tracking_code' => self::CROSS_SITE_PAYLOAD,
				'noscript_code' => self::CROSS_SITE_PAYLOAD,
			]
		);

		// a user who may publish script is allowed to configure the code and come back to it
		$this->assertSame( self::CROSS_SITE_PAYLOAD, $settings->get_option( 'tracking_code' ) );
		$this->assertSame( self::CROSS_SITE_PAYLOAD, $settings->get_option( 'noscript_code' ) );
	}

	public function test_apply_changes_should_reject_a_forced_protocol_the_settings_page_does_not_offer() {
		$this->log_in_as_a_user_who_may_publish_script();

		$settings = $this->create_settings( [ 'force_protocol' => 'https' ] );

		// the protocol is written into the tracker URL of the generated tracking code
		$settings->apply_changes( [ 'force_protocol' => 'https"+alert(1)+"' ] );

		$this->assertSame( 'https', $settings->get_global_option( 'force_protocol' ) );
	}

	public function test_apply_changes_should_store_a_forced_protocol_the_settings_page_offers() {
		$this->log_in_as_a_user_who_may_publish_script();

		$settings = $this->create_settings();

		$settings->apply_changes( [ 'force_protocol' => 'https' ] );

		$this->assertSame( 'https', $settings->get_global_option( 'force_protocol' ) );
	}

	/**
	 * @dataProvider get_cdn_url_settings
	 */
	public function test_apply_changes_should_strip_what_a_url_cannot_hold_from_a_cdn_url( $key ) {
		$this->log_in_as_a_user_who_may_publish_script();

		$settings = $this->create_settings();

		$settings->apply_changes( [ $key => 'cdn.example.org/<!--<script>' ] );

		$this->assertSame( 'cdn.example.org/!--script', $settings->get_global_option( $key ) );
	}

	public function get_cdn_url_settings() {
		return [
			'plain CDN URL' => [ 'track_cdnurl' ],
			'SSL CDN URL'   => [ 'track_cdnurlssl' ],
		];
	}

	/**
	 * @dataProvider get_tracking_code_list_settings
	 */
	public function test_apply_changes_should_strip_angle_brackets_from_a_list_the_tracking_code_carries( $key ) {
		$this->log_in_as_a_user_who_may_publish_script();

		$settings = $this->create_settings();

		$settings->apply_changes( [ $key => 'zip|<!--<script>|tar' ] );

		$this->assertSame( 'zip|!--script|tar', $settings->get_global_option( $key ) );
	}

	public function get_tracking_code_list_settings() {
		return [
			'download extensions replaced' => [ 'set_download_extensions' ],
			'download extensions added'    => [ 'add_download_extensions' ],
			'download classes'             => [ 'set_download_classes' ],
			'link classes'                 => [ 'set_link_classes' ],
		];
	}

	public function test_get_force_protocol_options_should_offer_the_protocols_the_tracking_code_understands() {
		$this->assertSame(
			[ 'disabled', 'http', 'https' ],
			array_keys( $this->create_settings()->get_force_protocol_options() )
		);
	}

	/**
	 * @dataProvider get_stats_ranges_the_settings_page_offers
	 */
	public function test_apply_changes_should_store_a_stats_range_the_settings_page_offers( $key, $range ) {
		$this->log_in_as_a_user_who_may_publish_script();

		$settings = $this->create_settings();

		$settings->apply_changes( [ $key => $range ] );

		$this->assertSame( $range, $settings->get_global_option( $key ) );
	}

	public function get_stats_ranges_the_settings_page_offers() {
		$cases = [];
		foreach ( [ 'dashboard_widget', 'perpost_stats' ] as $key ) {
			foreach ( [ 'disabled', 'yesterday', 'today', 'last30', 'last60', 'last90' ] as $range ) {
				$cases[ $key . ' ' . $range ] = [ $key, $range ];
			}
		}
		return $cases;
	}

	/**
	 * @dataProvider get_stats_ranges_the_settings_page_does_not_offer
	 */
	public function test_apply_changes_should_reject_a_stats_range_the_settings_page_does_not_offer( $key, $range ) {
		$this->log_in_as_a_user_who_may_publish_script();

		$settings = $this->create_settings( [ $key => 'last30' ] );

		$settings->apply_changes( [ $key => $range ] );

		$this->assertSame( 'last30', $settings->get_global_option( $key ) );
	}

	public function get_stats_ranges_the_settings_page_does_not_offer() {
		return [
			'dashboard_widget unknown range' => [ 'dashboard_widget', 'last7' ],
			'dashboard_widget array'         => [ 'dashboard_widget', [ 'last30' ] ],
			'perpost_stats unknown range'    => [ 'perpost_stats', 'last7' ],
			'perpost_stats array'            => [ 'perpost_stats', [ 'last30' ] ],
		];
	}

	public function test_get_stats_range_options_should_offer_the_ranges_of_the_settings_page() {
		$this->assertSame(
			[ 'disabled', 'yesterday', 'today', 'last30', 'last60', 'last90' ],
			array_keys( $this->create_settings()->get_stats_range_options() )
		);
	}

	private function log_in_as_a_user_who_may_publish_script() {
		$user_id = self::factory()->user->create( [ 'role' => 'administrator' ] );
		if ( is_multisite() ) {
			grant_super_admin( $user_id );
		}
		wp_set_current_user( $user_id );

		$this->assertTrue( current_user_can( 'unfiltered_html' ), 'precondition: the user may publish script' );
	}

	private function log_in_as_a_network_site_administrator() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Only a network withholds unfiltered_html from an administrator.' );
		}

		switch_to_blog( self::factory()->blog->create() );

		$user_id = self::factory()->user->create();
		add_user_to_blog( get_current_blog_id(), $user_id, 'administrator' );
		wp_set_current_user( $user_id );

		$this->assertTrue( current_user_can( 'manage_options' ), 'precondition: the user may open the settings screen' );
		$this->assertFalse( current_user_can( 'unfiltered_html' ), 'precondition: the user may not publish script' );
	}
}
