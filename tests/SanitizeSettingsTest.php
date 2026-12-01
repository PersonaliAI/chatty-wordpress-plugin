<?php
/**
 * Tests for Chatty_Widget_Plugin::sanitize_settings().
 *
 * @package Chatty_Widget
 */

namespace Chatty_Widget\Tests;

use Brain\Monkey\Functions;

/**
 * Class SanitizeSettingsTest
 */
class SanitizeSettingsTest extends TestCase {

	/**
	 * @var \Chatty_Widget_Plugin
	 */
	private $plugin;

	/**
	 * Instantiates the class under test without running its constructor,
	 * since the constructor registers WP hooks we don't need for this suite.
	 */
	protected function setUp(): void {
		parent::setUp();

		$reflection   = new \ReflectionClass( \Chatty_Widget_Plugin::class );
		$this->plugin = $reflection->newInstanceWithoutConstructor();

		// Stub WP core helpers with faithful minimal behavior.
		Functions\when( 'sanitize_text_field' )->alias(
			static function ( $value ) {
				return trim( wp_strip_all_tags_stub( $value ) );
			}
		);
		Functions\when( 'sanitize_textarea_field' )->alias(
			static function ( $value ) {
				return trim( $value );
			}
		);
		Functions\when( 'wp_parse_url' )->alias(
			static function ( $url, $component = -1 ) {
				return parse_url( $url, $component );
			}
		);
		Functions\when( 'esc_url_raw' )->alias(
			static function ( $url ) {
				return trim( (string) $url );
			}
		);
		Functions\when( '__' )->returnArg( 1 );
	}

	/**
	 * A valid, fully-populated submission should pass through untouched
	 * (modulo sanitization) and register no errors.
	 */
	public function test_valid_input_is_preserved() {
		$input = array(
			'bot_id'            => '8e7713d5-af4e-41d2-a1d1-191fab125d18',
			'api_host'          => 'https://chat.example.com/',
			'enable_floating'   => '1',
			'color'             => '#F97316',
			'position'          => 'left',
			'mobile_fullscreen' => '1',
			'teaser'            => '1',
			'sound'             => '1',
			'display_mode'      => 'include',
			'display_pages'     => '12, 45, /about*',
			'hide_for_admins'   => '1',
		);

		$output = $this->plugin->sanitize_settings( $input );

		$this->assertSame( '8e7713d5-af4e-41d2-a1d1-191fab125d18', $output['bot_id'] );
		$this->assertSame( 'https://chat.example.com', $output['api_host'] );
		$this->assertSame( '1', $output['enable_floating'] );
		$this->assertSame( '#F97316', $output['color'] );
		$this->assertSame( 'left', $output['position'] );
		$this->assertSame( '1', $output['mobile_fullscreen'] );
		$this->assertSame( '1', $output['teaser'] );
		$this->assertSame( '1', $output['sound'] );
		$this->assertSame( 'include', $output['display_mode'] );
		$this->assertSame( '12, 45, /about*', $output['display_pages'] );
		$this->assertSame( '1', $output['hide_for_admins'] );
	}

	/**
	 * Non-array inputs (e.g., corrupted options or null payloads) must not
	 * trigger warnings/TypeErrors and should fall back to safe defaults.
	 *
	 * @dataProvider non_array_input_provider
	 */
	public function test_non_array_input_is_guarded( $input ) {
		Functions\expect( 'add_settings_error' )
			->once()
			->with( 'chatty_widget_settings', 'invalid_bot_id', \Mockery::type( 'string' ), 'error' );

		$output = $this->plugin->sanitize_settings( $input );

		$this->assertSame( '', $output['bot_id'] );
		$this->assertSame( 'https://chatty.personaliai.com', $output['api_host'] );
		$this->assertSame( 'right', $output['position'] );
		$this->assertSame( 'all', $output['display_mode'] );
	}

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function non_array_input_provider() {
		return array(
			'null'    => array( null ),
			'string'  => array( 'corrupted' ),
			'integer' => array( 123 ),
			'boolean' => array( false ),
		);
	}

	/**
	 * An empty bot_id should register a settings error and still return an
	 * empty string for bot_id (the widget script simply won't enqueue).
	 */
	public function test_empty_bot_id_registers_error() {
		Functions\expect( 'add_settings_error' )
			->once()
			->with( 'chatty_widget_settings', 'invalid_bot_id', \Mockery::type( 'string' ), 'error' );

		$output = $this->plugin->sanitize_settings( array( 'bot_id' => '' ) );

		$this->assertSame( '', $output['bot_id'] );
	}

	/**
	 * Missing bot_id key entirely behaves the same as an empty string.
	 */
	public function test_missing_bot_id_key_registers_error() {
		Functions\expect( 'add_settings_error' )->once();

		$output = $this->plugin->sanitize_settings( array() );

		$this->assertSame( '', $output['bot_id'] );
	}

	/**
	 * Malformed bot IDs (too short, too long, spaces, special characters) are rejected.
	 *
	 * @dataProvider invalid_bot_id_provider
	 */
	public function test_invalid_bot_ids_are_rejected( $bot_id ) {
		Functions\expect( 'add_settings_error' )
			->once()
			->with( 'chatty_widget_settings', 'invalid_bot_id', \Mockery::type( 'string' ), 'error' );

		$output = $this->plugin->sanitize_settings( array( 'bot_id' => $bot_id ) );

		$this->assertSame( '', $output['bot_id'] );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function invalid_bot_id_provider() {
		return array(
			'too short'       => array( 'abc' ),
			'too long'        => array( str_repeat( 'a', 129 ) ),
			'spaces inside'   => array( 'bot id 1234' ),
			'script breakout' => array( 'bot-1" onclick="alert(1)' ),
			'slash path'      => array( '../etc/passwd' ),
		);
	}

	/**
	 * @dataProvider valid_hex_color_provider
	 */
	public function test_valid_hex_colors_are_accepted( $input_color, $expected_color ) {
		$output = $this->plugin->sanitize_settings(
			array(
				'bot_id' => 'bot-1',
				'color'  => $input_color,
			)
		);

		$this->assertSame( $expected_color, $output['color'] );
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function valid_hex_color_provider() {
		return array(
			'lowercase'         => array( '#f97316', '#f97316' ),
			'uppercase'         => array( '#F97316', '#F97316' ),
			'mixed case'        => array( '#Ab12Cd', '#Ab12Cd' ),
			'all digits'        => array( '#000000', '#000000' ),
			'all hex digits'    => array( '#ffffff', '#ffffff' ),
			'surrounding space' => array( '  #f97316  ', '#f97316' ),
		);
	}

	/**
	 * @dataProvider invalid_hex_color_provider
	 */
	public function test_invalid_hex_colors_are_rejected_and_reset( $color ) {
		Functions\expect( 'add_settings_error' )
			->once()
			->with( 'chatty_widget_settings', 'invalid_color', \Mockery::type( 'string' ), 'error' );

		$output = $this->plugin->sanitize_settings(
			array(
				'bot_id' => 'bot-1',
				'color'  => $color,
			)
		);

		$this->assertSame( '', $output['color'] );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function invalid_hex_color_provider() {
		return array(
			'too short'            => array( '#fff' ),
			'no hash'              => array( 'f97316' ),
			'non-hex characters'   => array( '#zzzzzz' ),
			'javascript injection' => array( '#" onmouseover="alert(1)' ),
			'too long'             => array( '#f973167' ),
			'trailing newline'     => array( "#f97316\n" ),
			'trailing crlf'        => array( "#f97316\r\n" ),
		);
	}

	/**
	 * An empty color is optional and should be accepted silently (no error,
	 * empty string output) rather than treated as invalid.
	 */
	public function test_empty_color_is_accepted_without_error() {
		Functions\expect( 'add_settings_error' )
			->once() // only the (missing) bot_id error, not a color error.
			->with( 'chatty_widget_settings', 'invalid_bot_id', \Mockery::type( 'string' ), 'error' );

		$output = $this->plugin->sanitize_settings( array( 'color' => '' ) );

		$this->assertSame( '', $output['color'] );
	}

	/**
	 * Valid HTTPS hosts and local HTTP dev hosts are accepted and normalized.
	 *
	 * @dataProvider valid_api_host_provider
	 */
	public function test_valid_api_hosts_are_accepted( $input_host, $expected_host ) {
		$output = $this->plugin->sanitize_settings(
			array(
				'bot_id'   => 'bot-1',
				'api_host' => $input_host,
			)
		);

		$this->assertSame( $expected_host, $output['api_host'] );
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function valid_api_host_provider() {
		return array(
			'empty defaults'        => array( '', 'https://chatty.personaliai.com' ),
			'https host'            => array( 'https://chat.acme.example', 'https://chat.acme.example' ),
			'https trailing slash'  => array( 'https://chat.acme.example/', 'https://chat.acme.example' ),
			'https custom port'     => array( 'https://chat.acme.example:8443/app/', 'https://chat.acme.example:8443/app' ),
			'http localhost'        => array( 'http://localhost:3000/', 'http://localhost:3000' ),
			'http loopback ipv4'    => array( 'http://127.0.0.1:8000', 'http://127.0.0.1:8000' ),
			'uppercase scheme host' => array( 'HTTPS://Chat.Acme.Example/', 'https://chat.acme.example' ),
		);
	}

	/**
	 * Insecure non-localhost HTTP, non-HTTP schemes, and URL smuggling payloads are rejected.
	 *
	 * @dataProvider invalid_api_host_provider
	 */
	public function test_invalid_api_hosts_are_rejected_and_reset_to_default( $host ) {
		Functions\expect( 'add_settings_error' )
			->once()
			->with( 'chatty_widget_settings', 'invalid_api_host', \Mockery::type( 'string' ), 'error' );

		$output = $this->plugin->sanitize_settings(
			array(
				'bot_id'   => 'bot-1',
				'api_host' => $host,
			)
		);

		$this->assertSame( 'https://chatty.personaliai.com', $output['api_host'] );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function invalid_api_host_provider() {
		return array(
			'http remote host'        => array( 'http://evil.example.com' ),
			'http localhost spoofing' => array( 'http://localhost.evil.example' ),
			'javascript scheme'       => array( 'javascript:alert(1)' ),
			'ftp scheme'              => array( 'ftp://files.example.com' ),
			'embedded credentials'    => array( 'https://user:pass@chat.example.com' ),
			'query string smuggling'  => array( 'https://chat.example.com?foo=bar' ),
			'fragment smuggling'      => array( 'https://chat.example.com#frag' ),
			'missing scheme'          => array( 'chat.example.com' ),
			'newline injection'       => array( "https://chat.example.com\nX-Injected: 1" ),
		);
	}

	/**
	 * @dataProvider position_provider
	 */
	public function test_position_falls_back_to_right_for_unknown_values( $input_position, $expected ) {
		$output = $this->plugin->sanitize_settings(
			array(
				'bot_id'   => 'bot-1',
				'position' => $input_position,
			)
		);

		$this->assertSame( $expected, $output['position'] );
	}

	/**
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function position_provider() {
		return array(
			'right is kept'         => array( 'right', 'right' ),
			'left is kept'          => array( 'left', 'left' ),
			'unknown falls back'    => array( 'top', 'right' ),
			'empty falls back'      => array( '', 'right' ),
			'not set falls back'    => array( null, 'right' ),
			'case sensitive reject' => array( 'Right', 'right' ),
		);
	}

	/**
	 * @dataProvider display_mode_provider
	 */
	public function test_display_mode_falls_back_to_all_for_unknown_values( $input_mode, $expected ) {
		$output = $this->plugin->sanitize_settings(
			array(
				'bot_id'       => 'bot-1',
				'display_mode' => $input_mode,
			)
		);

		$this->assertSame( $expected, $output['display_mode'] );
	}

	/**
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function display_mode_provider() {
		return array(
			'all is kept'        => array( 'all', 'all' ),
			'include is kept'    => array( 'include', 'include' ),
			'exclude is kept'    => array( 'exclude', 'exclude' ),
			'unknown falls back' => array( 'bogus', 'all' ),
			'not set falls back' => array( null, 'all' ),
		);
	}

	/**
	 * Checkbox-style fields are boolean-coerced to the strings '1'/'0'
	 * regardless of what truthy/falsy value was submitted.
	 */
	public function test_checkbox_fields_are_coerced_to_1_or_0() {
		$on = $this->plugin->sanitize_settings(
			array(
				'bot_id'            => 'bot-1',
				'enable_floating'   => '1',
				'mobile_fullscreen' => 'on',
				'teaser'            => '1',
				'sound'             => 'yes',
				'hide_for_admins'   => 'true',
			)
		);
		$this->assertSame( '1', $on['enable_floating'] );
		$this->assertSame( '1', $on['mobile_fullscreen'] );
		$this->assertSame( '1', $on['teaser'] );
		$this->assertSame( '1', $on['sound'] );
		$this->assertSame( '1', $on['hide_for_admins'] );

		$off = $this->plugin->sanitize_settings( array( 'bot_id' => 'bot-1' ) );
		$this->assertSame( '0', $off['enable_floating'] );
		$this->assertSame( '0', $off['mobile_fullscreen'] );
		$this->assertSame( '0', $off['teaser'] );
		$this->assertSame( '0', $off['sound'] );
		$this->assertSame( '0', $off['hide_for_admins'] );
	}

	/**
	 * display_pages is free text passed through sanitize_textarea_field();
	 * confirm it round-trips and defaults to an empty string when absent.
	 */
	public function test_display_pages_defaults_to_empty_string() {
		$output = $this->plugin->sanitize_settings( array( 'bot_id' => 'bot-1' ) );

		$this->assertSame( '', $output['display_pages'] );
	}
}

/**
 * Minimal stand-in for WP's tag-stripping behaviour, used only by the
 * sanitize_text_field stub above so injected markup is visibly neutralized
 * in test expectations without depending on WP core.
 *
 * @param string $value Raw value.
 * @return string
 */
function wp_strip_all_tags_stub( $value ) {
	return is_string( $value ) ? strip_tags( $value ) : $value;
}
