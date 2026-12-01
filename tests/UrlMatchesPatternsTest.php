<?php
/**
 * Tests for the private Chatty_Widget_Plugin::url_matches_patterns(), exercised
 * via ReflectionMethod since it has no public entry point of its own.
 *
 * @package Chatty_Widget
 */

namespace Chatty_Widget\Tests;

use Brain\Monkey\Functions;

/**
 * Class UrlMatchesPatternsTest
 */
class UrlMatchesPatternsTest extends TestCase {

	/**
	 * @var \Chatty_Widget_Plugin
	 */
	private $plugin;

	/**
	 * @var array Original $_SERVER, restored in tearDown().
	 */
	private $original_server;

	/**
	 * @var string Simulated home_url() value.
	 */
	private $home_url = 'https://example.com';

	/**
	 * Instantiates the class under test and stubs the WP core functions
	 * url_matches_patterns() calls to build the current URL/path.
	 */
	protected function setUp(): void {
		parent::setUp();

		$reflection   = new \ReflectionClass( \Chatty_Widget_Plugin::class );
		$this->plugin = $reflection->newInstanceWithoutConstructor();

		$this->original_server = $_SERVER;
		$this->home_url        = 'https://example.com';

		Functions\when( 'sanitize_text_field' )->returnArg();
		Functions\when( 'wp_unslash' )->returnArg();
		Functions\when( 'wp_parse_url' )->alias(
			static function ( $url, $component = -1 ) {
				return parse_url( $url, $component );
			}
		);
		Functions\when( 'home_url' )->alias(
			function () {
				return $this->home_url;
			}
		);
	}

	/**
	 * Restores the superglobal so other tests aren't affected.
	 */
	protected function tearDown(): void {
		$_SERVER = $this->original_server;
		parent::tearDown();
	}

	/**
	 * Invokes the private method under test.
	 *
	 * @param array $patterns Comma-split, trimmed page IDs/URL patterns.
	 * @return bool
	 */
	private function call_url_matches_patterns( array $patterns ) {
		$method = new \ReflectionMethod( \Chatty_Widget_Plugin::class, 'url_matches_patterns' );
		$method->setAccessible( true );
		return $method->invoke( $this->plugin, $patterns );
	}

	/**
	 * Sets the request path and configured site home URL.
	 *
	 * @param string $uri      REQUEST_URI, e.g. "/about/team".
	 * @param string $home_url Simulated WordPress home_url().
	 */
	private function set_request( $uri, $home_url = 'https://example.com' ) {
		$_SERVER['REQUEST_URI'] = $uri;
		$this->home_url         = $home_url;
	}

	/**
	 * Purely-numeric entries (page IDs) are skipped by this method — they're
	 * matched elsewhere via get_queried_object_id(), not against the URL.
	 */
	public function test_numeric_patterns_are_never_url_matches() {
		$this->set_request( '/12' );

		$this->assertFalse( $this->call_url_matches_patterns( array( '12' ) ) );
	}

	/**
	 * Empty entries (e.g. from a trailing comma) are skipped.
	 */
	public function test_empty_patterns_are_skipped() {
		$this->set_request( '/about' );

		$this->assertFalse( $this->call_url_matches_patterns( array( '' ) ) );
	}

	/**
	 * An exact path pattern matches only that exact path.
	 */
	public function test_exact_path_match() {
		$this->set_request( '/about' );

		$this->assertTrue( $this->call_url_matches_patterns( array( '/about' ) ) );
		$this->assertFalse( $this->call_url_matches_patterns( array( '/about-us' ) ) );
	}

	/**
	 * Query strings (such as UTM tracking parameters) are stripped before matching.
	 */
	public function test_query_strings_are_stripped_before_matching() {
		$this->set_request( '/pricing?utm_source=google&utm_campaign=spring' );

		$this->assertTrue( $this->call_url_matches_patterns( array( '/pricing' ) ) );
		$this->assertTrue( $this->call_url_matches_patterns( array( '/pricing/' ) ) );
		$this->assertFalse( $this->call_url_matches_patterns( array( '/about' ) ) );
	}

	/**
	 * Trailing slashes on both the request path and the pattern are normalized.
	 */
	public function test_trailing_slashes_are_normalized() {
		$this->set_request( '/about/' );
		$this->assertTrue( $this->call_url_matches_patterns( array( '/about' ) ) );
		$this->assertTrue( $this->call_url_matches_patterns( array( '/about/' ) ) );

		$this->set_request( '/about' );
		$this->assertTrue( $this->call_url_matches_patterns( array( '/about/' ) ) );

		$this->set_request( '/' );
		$this->assertTrue( $this->call_url_matches_patterns( array( '/' ) ) );
	}

	/**
	 * Patterns containing '#' must be properly escaped for the '#' PCRE delimiter
	 * rather than throwing a regex delimiter warning.
	 */
	public function test_hash_character_in_pattern_does_not_break_regex() {
		$this->set_request( '/docs/faq' );
		$this->assertFalse( $this->call_url_matches_patterns( array( '/docs/#section' ) ) );

		$this->set_request( '/docs/section#1' );
		$this->assertFalse( $this->call_url_matches_patterns( array( '/other#anchor' ) ) );
	}

	/**
	 * A trailing "*" wildcard matches any suffix.
	 */
	public function test_wildcard_suffix_match() {
		$this->set_request( '/about/team' );

		$this->assertTrue( $this->call_url_matches_patterns( array( '/about*' ) ) );
	}

	/**
	 * Without the wildcard, a prefix-only pattern does not match a deeper path.
	 */
	public function test_prefix_without_wildcard_does_not_match_deeper_path() {
		$this->set_request( '/about/team' );

		$this->assertFalse( $this->call_url_matches_patterns( array( '/about' ) ) );
	}

	/**
	 * Matching is case-insensitive.
	 */
	public function test_match_is_case_insensitive() {
		$this->set_request( '/About' );

		$this->assertTrue( $this->call_url_matches_patterns( array( '/about' ) ) );
	}

	/**
	 * Regex metacharacters in a pattern are treated literally (escaped),
	 * not interpreted as regex syntax, aside from the "*" wildcard.
	 */
	public function test_regex_special_characters_are_escaped() {
		$this->set_request( '/faq' );

		// A literal "." in the pattern must not act as "any character".
		$this->assertFalse( $this->call_url_matches_patterns( array( '/f.q' ) ) );

		$this->set_request( '/f.q' );
		$this->assertTrue( $this->call_url_matches_patterns( array( '/f.q' ) ) );
	}

	/**
	 * No patterns supplied means no match.
	 */
	public function test_no_patterns_means_no_match() {
		$this->set_request( '/anything' );

		$this->assertFalse( $this->call_url_matches_patterns( array() ) );
	}

	/**
	 * A full-URL-style pattern (with host) matches against the site's home_url(),
	 * ignoring any untrusted HTTP_HOST header spoofing.
	 */
	public function test_full_url_pattern_uses_home_url_and_ignores_spoofed_http_host() {
		$_SERVER['HTTP_HOST'] = 'evil-spoofed.example';
		$this->set_request( '/pricing/?utm_medium=cpc', 'https://shop.example.com' );

		$this->assertTrue(
			$this->call_url_matches_patterns( array( 'https://shop.example.com/pricing' ) )
		);
		$this->assertFalse(
			$this->call_url_matches_patterns( array( 'https://evil-spoofed.example/pricing' ) )
		);
	}
}
