<?php
/**
 * Tests for page targeting (WP-01 strict ID matching), enable_floating toggle,
 * custom api_host script resolution, shortcodes ([chatty_widget] / [personaliai_chat]),
 * and the logged-in customer identity JWT hook (chatty_identity_jwt).
 *
 * @package Chatty_Widget
 */

namespace Chatty_Widget\Tests;

use Brain\Monkey\Functions;

/**
 * Class PageTargetingAndShortcodeTest
 */
class PageTargetingAndShortcodeTest extends TestCase {

	/**
	 * @var \Chatty_Widget_Plugin
	 */
	private $plugin;

	/**
	 * @var array Original $_SERVER, restored in tearDown().
	 */
	private $original_server;

	/**
	 * Instantiates the plugin class without constructor hooks and stubs WP helpers.
	 */
	protected function setUp(): void {
		parent::setUp();

		$reflection   = new \ReflectionClass( \Chatty_Widget_Plugin::class );
		$this->plugin = $reflection->newInstanceWithoutConstructor();

		$this->original_server = $_SERVER;

		Functions\when( '__' )->returnArg( 1 );
		Functions\when( 'sanitize_text_field' )->returnArg();
		Functions\when( 'wp_unslash' )->returnArg();
		Functions\when( 'home_url' )->justReturn( 'https://example.com' );
		Functions\when( 'get_bloginfo' )->justReturn( '6.6' );
		Functions\when( 'wp_parse_url' )->alias(
			static function ( $url, $component = -1 ) {
				return parse_url( $url, $component );
			}
		);
		Functions\when( 'wp_parse_args' )->alias(
			static function ( $args, $defaults = array() ) {
				return array_merge( $defaults, (array) $args );
			}
		);
		Functions\when( 'esc_attr' )->alias(
			static function ( $value ) {
				return htmlspecialchars( (string) $value, ENT_QUOTES );
			}
		);
		Functions\when( 'esc_url' )->alias(
			static function ( $value ) {
				return htmlspecialchars( (string) $value, ENT_QUOTES );
			}
		);
		Functions\when( 'shortcode_atts' )->alias(
			static function ( $pairs, $atts ) {
				$atts = (array) $atts;
				$out  = array();
				foreach ( $pairs as $name => $default ) {
					$out[ $name ] = array_key_exists( $name, $atts ) ? $atts[ $name ] : $default;
				}
				return $out;
			}
		);
		Functions\when( 'add_query_arg' )->alias(
			static function ( $key, $value, $url ) {
				$sep = false === strpos( $url, '?' ) ? '?' : '&';
				return $url . $sep . rawurlencode( $key ) . '=' . rawurlencode( $value );
			}
		);
		Functions\when( 'apply_filters' )->alias(
			static function ( $hook, $value ) {
				return $value;
			}
		);
		Functions\when( 'wp_json_encode' )->alias(
			static function ( $data ) {
				return json_encode( $data );
			}
		);
	}

	/**
	 * Restores $_SERVER superglobal.
	 */
	protected function tearDown(): void {
		$_SERVER = $this->original_server;
		parent::tearDown();
	}

	/**
	 * WP-01 regression: when get_queried_object_id() returns 0 (archives, home, 404),
	 * strict string comparison must NOT falsely match URL patterns like "/checkout/*"
	 * in include mode.
	 */
	public function test_queried_object_id_zero_does_not_match_url_patterns_in_include_mode() {
		$_SERVER['REQUEST_URI'] = '/blog';
		Functions\when( 'get_option' )->justReturn(
			array(
				'bot_id'        => 'bot-1234',
				'display_mode'  => 'include',
				'display_pages' => '/checkout/*, 42',
			)
		);
		Functions\when( 'get_queried_object_id' )->justReturn( 0 );
		Functions\expect( 'wp_enqueue_script' )->never();

		$this->plugin->enqueue_widget_script();
		$this->addToAssertionCount( 1 );
	}

	/**
	 * WP-01 regression: when get_queried_object_id() returns 0 in exclude mode with
	 * URL patterns like "/checkout/*", non-matching pages must still enqueue the widget.
	 */
	public function test_queried_object_id_zero_does_not_falsely_exclude_on_archive_pages() {
		$_SERVER['REQUEST_URI'] = '/blog';
		Functions\when( 'get_option' )->justReturn(
			array(
				'bot_id'        => 'bot-1234',
				'display_mode'  => 'exclude',
				'display_pages' => '/checkout/*, 42',
			)
		);
		Functions\when( 'get_queried_object_id' )->justReturn( 0 );
		Functions\expect( 'wp_enqueue_script' )
			->once()
			->with(
				'chatty-widget',
				'https://chatty.personaliai.com/widget.js',
				array(),
				CHATTY_WIDGET_VERSION,
				array(
					'strategy'  => 'defer',
					'in_footer' => true,
				)
			);

		$this->plugin->enqueue_widget_script();
		$this->addToAssertionCount( 1 );
	}

	/**
	 * Positive page IDs match strictly in include mode and enqueue from custom api_host.
	 */
	public function test_positive_page_id_matches_and_uses_custom_api_host() {
		$_SERVER['REQUEST_URI'] = '/landing-page';
		Functions\when( 'get_option' )->justReturn(
			array(
				'bot_id'        => 'bot-1234',
				'api_host'      => 'https://chat.acme.example',
				'display_mode'  => 'include',
				'display_pages' => '12, 42',
			)
		);
		Functions\when( 'get_queried_object_id' )->justReturn( 42 );
		Functions\expect( 'wp_enqueue_script' )
			->once()
			->with(
				'chatty-widget',
				'https://chat.acme.example/widget.js',
				array(),
				CHATTY_WIDGET_VERSION,
				\Mockery::type( 'array' )
			);

		$this->plugin->enqueue_widget_script();
		$this->addToAssertionCount( 1 );
	}

	/**
	 * When enable_floating is '0', the global floating script must not enqueue.
	 */
	public function test_enable_floating_disabled_skips_global_enqueue() {
		Functions\when( 'get_option' )->justReturn(
			array(
				'bot_id'          => 'bot-1234',
				'enable_floating' => '0',
			)
		);
		Functions\expect( 'wp_enqueue_script' )->never();

		$this->plugin->enqueue_widget_script();
		$this->addToAssertionCount( 1 );
	}

	/**
	 * Inline shortcode renders an escaped responsive iframe using api_host and color.
	 */
	public function test_shortcode_inline_mode_renders_iframe() {
		Functions\when( 'get_option' )->justReturn(
			array(
				'bot_id'   => 'default-bot',
				'api_host' => 'https://chat.acme.example',
				'color'    => '#112233',
			)
		);

		$html = $this->plugin->render_shortcode(
			array(
				'bot_id' => 'sales-bot-99',
				'inline' => 'true',
				'height' => '650px',
				'width'  => '100%',
				'color'  => '#F97316',
			),
			null,
			'personaliai_chat'
		);

		$this->assertStringContainsString( '<iframe', $html );
		$this->assertStringContainsString( 'src="https://chat.acme.example/embed/sales-bot-99?color=%23F97316"', $html );
		$this->assertStringContainsString( 'height:650px;', $html );
		$this->assertStringContainsString( 'width:100%;', $html );
		$this->assertStringContainsString( 'loading="lazy"', $html );
	}

	/**
	 * Inline shortcode rejects unsafe CSS injection in height/width attributes.
	 */
	public function test_shortcode_inline_mode_sanitizes_invalid_dimensions() {
		Functions\when( 'get_option' )->justReturn( array( 'bot_id' => 'default-bot' ) );

		$html = $this->plugin->render_shortcode(
			array(
				'inline' => 'true',
				'height' => '600px;background:url(javascript:alert(1))',
				'width'  => '100%;position:fixed',
			)
		);

		$this->assertStringContainsString( 'height:600px;', $html );
		$this->assertStringContainsString( 'width:100%;', $html );
		$this->assertStringNotContainsString( 'javascript:', $html );
	}

	/**
	 * Non-inline shortcode enqueues widget.js and applies bot_id, position mapping
	 * (bottom-left -> left, bottom-right -> right), and color overrides.
	 */
	public function test_shortcode_floating_override_maps_position_and_overrides_script_tag() {
		Functions\when( 'get_option' )->justReturn(
			array(
				'bot_id'          => 'global-bot',
				'enable_floating' => '0',
				'position'        => 'right',
			)
		);
		Functions\expect( 'wp_enqueue_script' )->once();

		$output = $this->plugin->render_shortcode(
			array(
				'bot_id'   => 'landing-bot-1',
				'position' => 'bottom-left',
				'color'    => '#0EA5E9',
			),
			null,
			'chatty_widget'
		);

		$this->assertSame( '', $output );

		$tag    = '<script src="https://chatty.personaliai.com/widget.js"></script>';
		$result = $this->plugin->add_script_attributes( $tag, 'chatty-widget' );

		$this->assertStringContainsString( 'data-id="landing-bot-1"', $result );
		$this->assertStringContainsString( 'data-position="left"', $result );
		$this->assertStringContainsString( 'data-color="#0EA5E9"', $result );
	}

	/**
	 * Shortcode with empty/invalid bot_id returns empty string and does not enqueue.
	 */
	public function test_shortcode_with_invalid_bot_id_returns_empty() {
		Functions\when( 'get_option' )->justReturn( array( 'bot_id' => '' ) );
		Functions\expect( 'wp_enqueue_script' )->never();

		$result = $this->plugin->render_shortcode( array( 'bot_id' => 'bad id!' ) );

		$this->assertSame( '', $result );
	}

	/**
	 * Logged-in user with a valid server-minted JWT from chatty_identity_jwt filter
	 * attaches an inline script calling window.Chatty.identify().
	 */
	public function test_identity_jwt_filter_attaches_inline_identify_script() {
		$sample_jwt = 'eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiJ1c2VyXzEyMyJ9.signature_segment_abc';
		$fake_user  = (object) array( 'ID' => 7, 'user_email' => 'customer@example.com' );

		Functions\when( 'get_option' )->justReturn( array( 'bot_id' => 'bot-identity-1' ) );
		Functions\when( 'get_queried_object_id' )->justReturn( 0 );
		Functions\when( 'wp_enqueue_script' )->justReturn( null );
		Functions\when( 'is_user_logged_in' )->justReturn( true );
		Functions\when( 'wp_get_current_user' )->justReturn( $fake_user );
		Functions\when( 'apply_filters' )->alias(
			static function ( $hook, $value ) use ( $sample_jwt ) {
				if ( 'chatty_identity_jwt' === $hook ) {
					return $sample_jwt;
				}
				return $value;
			}
		);
		Functions\expect( 'wp_add_inline_script' )
			->once()
			->with(
				'chatty-widget',
				\Mockery::on(
					static function ( $js ) use ( $sample_jwt ) {
						return false !== strpos( $js, 'window.Chatty.identify' )
							&& false !== strpos( $js, $sample_jwt )
							&& false !== strpos( $js, 'chatty:ready' );
					}
				),
				'after'
			);

		$this->plugin->enqueue_widget_script();
		$this->plugin->maybe_attach_identity_script();
		$this->addToAssertionCount( 1 );
	}

	/**
	 * Malformed values returned from chatty_identity_jwt filter are safely ignored.
	 */
	public function test_identity_jwt_filter_rejects_malformed_token() {
		Functions\when( 'get_option' )->justReturn( array( 'bot_id' => 'bot-identity-1' ) );
		Functions\when( 'get_queried_object_id' )->justReturn( 0 );
		Functions\when( 'wp_enqueue_script' )->justReturn( null );
		Functions\when( 'is_user_logged_in' )->justReturn( true );
		Functions\when( 'wp_get_current_user' )->justReturn( (object) array( 'ID' => 7 ) );
		Functions\when( 'apply_filters' )->alias(
			static function ( $hook, $value ) {
				if ( 'chatty_identity_jwt' === $hook ) {
					return 'not-a-valid-jwt"; alert(1);//';
				}
				return $value;
			}
		);
		Functions\expect( 'wp_add_inline_script' )->never();

		$this->plugin->enqueue_widget_script();
		$this->plugin->maybe_attach_identity_script();
		$this->addToAssertionCount( 1 );
	}
}
