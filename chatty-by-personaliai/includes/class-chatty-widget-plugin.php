<?php
/**
 * Main plugin class: settings page, sanitization, page-targeting, shortcodes,
 * logged-in customer identity hook, and the script enqueue that outputs
 * widget.js with the configured data-* attributes.
 *
 * @package Chatty_Widget
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // No direct access.
}

if ( ! class_exists( 'Chatty_Widget_Plugin' ) ) {

	/**
	 * Chatty_Widget_Plugin
	 */
	class Chatty_Widget_Plugin {

		/**
		 * Singleton instance.
		 *
		 * @var Chatty_Widget_Plugin|null
		 */
		private static $instance = null;

		/**
		 * Per-request floating widget attribute overrides set by a shortcode.
		 *
		 * @var array
		 */
		private $shortcode_overrides = array();

		/**
		 * Active bot ID when widget.js has been enqueued on the current page.
		 *
		 * @var string
		 */
		private $active_bot_id = '';

		/**
		 * Returns the singleton plugin instance, initializing it on first call.
		 *
		 * @return Chatty_Widget_Plugin
		 */
		public static function instance() {
			if ( null === self::$instance ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		/**
		 * Declares compatibility with WooCommerce High-Performance Order Storage (HPOS).
		 */
		public static function declare_woocommerce_compatibility() {
			if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) && defined( 'CHATTY_WIDGET_FILE' ) ) {
				\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
					'custom_order_tables',
					CHATTY_WIDGET_FILE,
					true
				);
			}
		}

		/**
		 * Wires up all WordPress hooks and shortcodes.
		 */
		public function __construct() {
			add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
			add_action( 'admin_init', array( $this, 'register_settings' ) );
			add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_widget_script' ) );
			add_action( 'wp_footer', array( $this, 'maybe_attach_identity_script' ), 15 );
			add_filter( 'script_loader_tag', array( $this, 'add_script_attributes' ), 10, 2 );
			add_filter( 'plugin_action_links_' . plugin_basename( CHATTY_WIDGET_FILE ), array( $this, 'add_settings_link' ) );
			add_shortcode( 'chatty_widget', array( $this, 'render_shortcode' ) );
			add_shortcode( 'personaliai_chat', array( $this, 'render_shortcode' ) );
		}

		/**
		 * Registers the Settings -> Chatty Widget page.
		 */
		public function add_settings_page() {
			add_options_page(
				__( 'Chatty Widget Settings', 'chatty-by-personaliai' ),
				__( 'Chatty Widget', 'chatty-by-personaliai' ),
				'manage_options',
				'chatty-widget',
				array( $this, 'render_settings_page' )
			);
		}

		/**
		 * Adds a "Settings" link on the plugin list page.
		 *
		 * @param array $links Existing action links.
		 * @return array
		 */
		public function add_settings_link( $links ) {
			$settings_link = '<a href="' . esc_url( admin_url( 'options-general.php?page=chatty-widget' ) ) . '">' . esc_html__( 'Settings', 'chatty-by-personaliai' ) . '</a>';
			array_unshift( $links, $settings_link );
			return $links;
		}

		/**
		 * Registers the settings, section, and fields.
		 */
		public function register_settings() {
			register_setting( 'chatty_widget_settings_group', CHATTY_WIDGET_OPTION, array( $this, 'sanitize_settings' ) );

			add_settings_section(
				'chatty_widget_main_section',
				__( 'Widget Configuration', 'chatty-by-personaliai' ),
				'__return_false',
				'chatty-widget'
			);

			add_settings_field( 'bot_id', __( 'Bot ID (required)', 'chatty-by-personaliai' ), array( $this, 'field_bot_id' ), 'chatty-widget', 'chatty_widget_main_section' );
			add_settings_field( 'enable_floating', __( 'Floating Widget', 'chatty-by-personaliai' ), array( $this, 'field_enable_floating' ), 'chatty-widget', 'chatty_widget_main_section' );
			add_settings_field( 'api_host', __( 'Chatty Host URL', 'chatty-by-personaliai' ), array( $this, 'field_api_host' ), 'chatty-widget', 'chatty_widget_main_section' );
			add_settings_field( 'color', __( 'Accent Color', 'chatty-by-personaliai' ), array( $this, 'field_color' ), 'chatty-widget', 'chatty_widget_main_section' );
			add_settings_field( 'position', __( 'Launcher Position', 'chatty-by-personaliai' ), array( $this, 'field_position' ), 'chatty-widget', 'chatty_widget_main_section' );
			add_settings_field( 'mobile_fullscreen', __( 'Mobile Fullscreen', 'chatty-by-personaliai' ), array( $this, 'field_mobile_fullscreen' ), 'chatty-widget', 'chatty_widget_main_section' );
			add_settings_field( 'teaser', __( 'Proactive Greeting Bubble', 'chatty-by-personaliai' ), array( $this, 'field_teaser' ), 'chatty-widget', 'chatty_widget_main_section' );
			add_settings_field( 'sound', __( 'Notification Sound', 'chatty-by-personaliai' ), array( $this, 'field_sound' ), 'chatty-widget', 'chatty_widget_main_section' );
			add_settings_field( 'display_mode', __( 'Display Mode', 'chatty-by-personaliai' ), array( $this, 'field_display_mode' ), 'chatty-widget', 'chatty_widget_main_section' );
			add_settings_field( 'display_pages', __( 'Pages to Include/Exclude', 'chatty-by-personaliai' ), array( $this, 'field_display_pages' ), 'chatty-widget', 'chatty_widget_main_section' );
			add_settings_field( 'hide_for_admins', __( 'Hide for Admins', 'chatty-by-personaliai' ), array( $this, 'field_hide_for_admins' ), 'chatty-widget', 'chatty_widget_main_section' );
		}

		/**
		 * Returns the default Chatty host URL.
		 *
		 * @return string
		 */
		private function get_default_host() {
			return defined( 'CHATTY_WIDGET_DEFAULT_HOST' ) ? CHATTY_WIDGET_DEFAULT_HOST : 'https://chatty.personaliai.com';
		}

		/**
		 * Validates a bot ID against the allowed identifier format.
		 *
		 * @param string $bot_id Candidate bot ID.
		 * @return bool
		 */
		private function is_valid_bot_id( $bot_id ) {
			return is_string( $bot_id ) && 1 === preg_match( '/^[a-zA-Z0-9_-]{4,128}\z/', $bot_id );
		}

		/**
		 * Validates and normalizes an optional Chatty host URL.
		 *
		 * Accepts HTTPS URLs for any valid host, and HTTP only for localhost /
		 * loopback addresses. Rejects embedded credentials, query strings,
		 * fragments, and non-HTTP(S) schemes.
		 *
		 * @param string $raw_host Raw host URL input.
		 * @return string|false Normalized URL without trailing slash, or false if invalid.
		 */
		private function validate_api_host( $raw_host ) {
			$candidate = trim( $raw_host );
			if ( '' === $candidate ) {
				return $this->get_default_host();
			}

			if ( preg_match( '/[\x00-\x1F\x7F\s]/', $candidate ) ) {
				return false;
			}

			$parts = wp_parse_url( $candidate );
			if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
				return false;
			}

			if ( isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) {
				return false;
			}

			$scheme = strtolower( $parts['scheme'] );
			$host   = strtolower( $parts['host'] );

			if ( ! preg_match( '/^[a-z0-9.\-:\[\]]+\z/', $host ) ) {
				return false;
			}

			$is_localhost = in_array( $host, array( 'localhost', '127.0.0.1', '[::1]', '::1' ), true );
			if ( 'https' !== $scheme && ! ( 'http' === $scheme && $is_localhost ) ) {
				return false;
			}

			$port = '';
			if ( isset( $parts['port'] ) ) {
				$port_num = (int) $parts['port'];
				if ( $port_num < 1 || $port_num > 65535 ) {
					return false;
				}
				$port = ':' . $port_num;
			}

			$path = '';
			if ( ! empty( $parts['path'] ) ) {
				$trimmed_path = rtrim( $parts['path'], '/' );
				if ( '' !== $trimmed_path ) {
					if ( ! preg_match( '#^/[a-zA-Z0-9._~/-]*\z#', $trimmed_path ) ) {
						return false;
					}
					$path = $trimmed_path;
				}
			}

			$normalized = $scheme . '://' . $host . $port . $path;
			return esc_url_raw( $normalized, array( 'http', 'https' ) );
		}

		/**
		 * Sanitizes and validates the settings form submission.
		 *
		 * @param mixed $input Raw form input.
		 * @return array
		 */
		public function sanitize_settings( $input ) {
			if ( ! is_array( $input ) ) {
				$input = array();
			}

			$output = array();

			$raw_bot_id       = ( isset( $input['bot_id'] ) && is_scalar( $input['bot_id'] ) ) ? sanitize_text_field( (string) $input['bot_id'] ) : '';
			$raw_bot_id       = trim( $raw_bot_id );
			$output['bot_id'] = '';
			if ( '' === $raw_bot_id || ! $this->is_valid_bot_id( $raw_bot_id ) ) {
				add_settings_error(
					'chatty_widget_settings',
					'invalid_bot_id',
					__( 'Please enter a valid Bot ID (4 to 128 letters, numbers, hyphens, or underscores).', 'chatty-by-personaliai' ),
					'error'
				);
			} else {
				$output['bot_id'] = $raw_bot_id;
			}

			// Strip only horizontal whitespace so trailing newlines are rejected by \z.
			$raw_color       = ( isset( $input['color'] ) && is_scalar( $input['color'] ) ) ? (string) $input['color'] : '';
			$trimmed_color   = trim( $raw_color, " \t" );
			$output['color'] = '';
			if ( '' !== $trimmed_color ) {
				if ( ! preg_match( '/^#[0-9a-fA-F]{6}\z/', $trimmed_color ) ) {
					add_settings_error(
						'chatty_widget_settings',
						'invalid_color',
						__( 'Please enter a valid hex color (e.g., #FF5733).', 'chatty-by-personaliai' ),
						'error'
					);
				} else {
					$output['color'] = $trimmed_color;
				}
			}

			$raw_api_host = ( isset( $input['api_host'] ) && is_scalar( $input['api_host'] ) ) ? (string) $input['api_host'] : '';
			if ( '' === trim( $raw_api_host ) ) {
				$output['api_host'] = $this->get_default_host();
			} else {
				$validated_host = $this->validate_api_host( $raw_api_host );
				if ( false === $validated_host || '' === $validated_host ) {
					add_settings_error(
						'chatty_widget_settings',
						'invalid_api_host',
						__( 'Please enter a valid HTTPS Chatty Host URL (HTTP is permitted only for localhost).', 'chatty-by-personaliai' ),
						'error'
					);
					$output['api_host'] = $this->get_default_host();
				} else {
					$output['api_host'] = $validated_host;
				}
			}

			$output['enable_floating']   = ! empty( $input['enable_floating'] ) ? '1' : '0';
			$output['position']          = ( isset( $input['position'] ) && in_array( $input['position'], array( 'right', 'left' ), true ) ) ? $input['position'] : 'right';
			$output['mobile_fullscreen'] = ! empty( $input['mobile_fullscreen'] ) ? '1' : '0';
			$output['teaser']            = ! empty( $input['teaser'] ) ? '1' : '0';
			$output['sound']             = ! empty( $input['sound'] ) ? '1' : '0';
			$output['display_mode']      = ( isset( $input['display_mode'] ) && in_array( $input['display_mode'], array( 'all', 'include', 'exclude' ), true ) ) ? $input['display_mode'] : 'all';
			$output['display_pages']     = ( isset( $input['display_pages'] ) && is_scalar( $input['display_pages'] ) ) ? sanitize_textarea_field( (string) $input['display_pages'] ) : '';
			$output['hide_for_admins']   = ! empty( $input['hide_for_admins'] ) ? '1' : '0';

			return $output;
		}

		/**
		 * Reads the plugin's settings, merged with defaults.
		 *
		 * @return array
		 */
		private function get_settings() {
			$defaults = array(
				'bot_id'            => '',
				'api_host'          => $this->get_default_host(),
				'enable_floating'   => '1',
				'color'             => '',
				'position'          => 'right',
				'mobile_fullscreen' => '1',
				'teaser'            => '1',
				'sound'             => '1',
				'display_mode'      => 'all',
				'display_pages'     => '',
				'hide_for_admins'   => '0',
			);
			return wp_parse_args( get_option( CHATTY_WIDGET_OPTION, array() ), $defaults );
		}

		/**
		 * Resolves the normalized Chatty host URL from settings.
		 *
		 * @param array $settings Merged plugin settings.
		 * @return string
		 */
		private function get_api_host( array $settings ) {
			if ( ! empty( $settings['api_host'] ) && is_string( $settings['api_host'] ) ) {
				return rtrim( $settings['api_host'], '/' );
			}
			return rtrim( $this->get_default_host(), '/' );
		}

		/**
		 * Resolves the widget.js script URL, honoring api_host and the legacy filter.
		 *
		 * @param array $settings Merged plugin settings.
		 * @return string
		 */
		private function get_script_url( array $settings ) {
			$host         = $this->get_api_host( $settings );
			$default_host = rtrim( $this->get_default_host(), '/' );
			if ( $host === $default_host && defined( 'CHATTY_WIDGET_SCRIPT_URL' ) ) {
				$script_url = CHATTY_WIDGET_SCRIPT_URL;
			} else {
				$script_url = $host . '/widget.js';
			}

			return apply_filters( 'chatty_widget_script_url', $script_url, $settings );
		}

		/**
		 * Renders the Bot ID field.
		 */
		public function field_bot_id() {
			$s = $this->get_settings();
			printf(
				'<input type="text" name="%1$s[bot_id]" value="%2$s" class="regular-text" placeholder="e.g. 8e7713d5-af4e-41d2-a1d1-191fab125d18" />',
				esc_attr( CHATTY_WIDGET_OPTION ),
				esc_attr( $s['bot_id'] )
			);
			echo '<p class="description">' . esc_html__( 'Find this in your Chatty dashboard -> your bot -> Embed & Integrate.', 'chatty-by-personaliai' ) . '</p>';
		}

		/**
		 * Renders the Floating Widget toggle field.
		 */
		public function field_enable_floating() {
			$s = $this->get_settings();
			printf(
				'<label><input type="checkbox" name="%1$s[enable_floating]" value="1" %2$s /> %3$s</label>',
				esc_attr( CHATTY_WIDGET_OPTION ),
				checked( $s['enable_floating'], '1', false ),
				esc_html__( 'Enable the floating chat launcher across your site (disable to embed via shortcodes only)', 'chatty-by-personaliai' )
			);
		}

		/**
		 * Renders the Chatty Host URL field.
		 */
		public function field_api_host() {
			$s = $this->get_settings();
			printf(
				'<input type="url" name="%1$s[api_host]" value="%2$s" class="regular-text" placeholder="https://chatty.personaliai.com" />',
				esc_attr( CHATTY_WIDGET_OPTION ),
				esc_attr( $s['api_host'] )
			);
			echo '<p class="description">' . esc_html__( 'Optional. Leave as https://chatty.personaliai.com unless you run a self-hosted Chatty instance (HTTPS required except localhost).', 'chatty-by-personaliai' ) . '</p>';
		}

		/**
		 * Renders the Accent Color field.
		 */
		public function field_color() {
			$s = $this->get_settings();
			printf(
				'<input type="text" name="%1$s[color]" value="%2$s" class="regular-text" placeholder="#f97316" />',
				esc_attr( CHATTY_WIDGET_OPTION ),
				esc_attr( $s['color'] )
			);
			echo '<p class="description">' . esc_html__( 'Optional. Leave blank to use the color already set in your Chatty dashboard.', 'chatty-by-personaliai' ) . '</p>';
		}

		/**
		 * Renders the Launcher Position field.
		 */
		public function field_position() {
			$s = $this->get_settings();
			?>
			<select name="<?php echo esc_attr( CHATTY_WIDGET_OPTION ); ?>[position]">
				<option value="right" <?php selected( $s['position'], 'right' ); ?>><?php esc_html_e( 'Bottom right', 'chatty-by-personaliai' ); ?></option>
				<option value="left" <?php selected( $s['position'], 'left' ); ?>><?php esc_html_e( 'Bottom left', 'chatty-by-personaliai' ); ?></option>
			</select>
			<?php
		}

		/**
		 * Renders the Mobile Fullscreen field.
		 */
		public function field_mobile_fullscreen() {
			$s = $this->get_settings();
			printf(
				'<label><input type="checkbox" name="%1$s[mobile_fullscreen]" value="1" %2$s /> %3$s</label>',
				esc_attr( CHATTY_WIDGET_OPTION ),
				checked( $s['mobile_fullscreen'], '1', false ),
				esc_html__( 'Open fullscreen on mobile devices', 'chatty-by-personaliai' )
			);
		}

		/**
		 * Renders the Proactive Greeting Bubble field.
		 */
		public function field_teaser() {
			$s = $this->get_settings();
			printf(
				'<label><input type="checkbox" name="%1$s[teaser]" value="1" %2$s /> %3$s</label>',
				esc_attr( CHATTY_WIDGET_OPTION ),
				checked( $s['teaser'], '1', false ),
				esc_html__( 'Show a proactive greeting bubble after a few seconds', 'chatty-by-personaliai' )
			);
		}

		/**
		 * Renders the Notification Sound field.
		 */
		public function field_sound() {
			$s = $this->get_settings();
			printf(
				'<label><input type="checkbox" name="%1$s[sound]" value="1" %2$s /> %3$s</label>',
				esc_attr( CHATTY_WIDGET_OPTION ),
				checked( $s['sound'], '1', false ),
				esc_html__( 'Play a chime when a new reply arrives', 'chatty-by-personaliai' )
			);
		}

		/**
		 * Renders the Display Mode field.
		 */
		public function field_display_mode() {
			$s = $this->get_settings();
			?>
			<select name="<?php echo esc_attr( CHATTY_WIDGET_OPTION ); ?>[display_mode]">
				<option value="all" <?php selected( $s['display_mode'], 'all' ); ?>><?php esc_html_e( 'All Pages', 'chatty-by-personaliai' ); ?></option>
				<option value="include" <?php selected( $s['display_mode'], 'include' ); ?>><?php esc_html_e( 'Include Only', 'chatty-by-personaliai' ); ?></option>
				<option value="exclude" <?php selected( $s['display_mode'], 'exclude' ); ?>><?php esc_html_e( 'Exclude', 'chatty-by-personaliai' ); ?></option>
			</select>
			<?php
		}

		/**
		 * Renders the Pages to Include/Exclude field.
		 */
		public function field_display_pages() {
			$s = $this->get_settings();
			printf(
				'<textarea name="%1$s[display_pages]" rows="3" class="large-text" placeholder="e.g. 12, 45, /about*">%2$s</textarea>',
				esc_attr( CHATTY_WIDGET_OPTION ),
				esc_textarea( $s['display_pages'] )
			);
			echo '<p class="description">' . esc_html__( 'Comma-separated list of Page IDs or URL patterns. Only applies if mode is Include or Exclude.', 'chatty-by-personaliai' ) . '</p>';
		}

		/**
		 * Renders the Hide for Admins field.
		 */
		public function field_hide_for_admins() {
			$s = $this->get_settings();
			printf(
				'<label><input type="checkbox" name="%1$s[hide_for_admins]" value="1" %2$s /> %3$s</label>',
				esc_attr( CHATTY_WIDGET_OPTION ),
				checked( $s['hide_for_admins'], '1', false ),
				esc_html__( 'Hide widget when logged in as administrator', 'chatty-by-personaliai' )
			);
		}

		/**
		 * Renders the full Settings -> Chatty Widget admin page.
		 */
		public function render_settings_page() {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}
			$s             = $this->get_settings();
			$dashboard_url = $this->get_api_host( $s ) . '/dashboard';
			?>
			<div class="wrap">
				<h1><?php esc_html_e( 'Chatty Widget Settings', 'chatty-by-personaliai' ); ?></h1>

				<?php if ( empty( $s['bot_id'] ) ) : ?>
					<div class="notice notice-warning">
						<p><?php esc_html_e( 'Enter your Bot ID below to activate the widget on your site.', 'chatty-by-personaliai' ); ?></p>
					</div>
				<?php elseif ( '1' !== $s['enable_floating'] ) : ?>
					<div class="notice notice-info">
						<p><?php esc_html_e( 'Global floating widget is disabled. Use [chatty_widget] or [personaliai_chat] shortcodes to embed your bot on specific pages.', 'chatty-by-personaliai' ); ?></p>
					</div>
				<?php else : ?>
					<div class="notice notice-success">
						<p><?php esc_html_e( 'The Chatty widget is active on your site.', 'chatty-by-personaliai' ); ?></p>
					</div>
				<?php endif; ?>

				<form method="post" action="options.php">
					<?php
					settings_fields( 'chatty_widget_settings_group' );
					do_settings_sections( 'chatty-widget' );
					submit_button();
					?>
				</form>

				<hr />
				<p>
					<?php
					printf(
						/* translators: %s: link to the Chatty dashboard */
						esc_html__( "Don't have a bot yet? Create one in the %s.", 'chatty-by-personaliai' ),
						'<a href="' . esc_url( $dashboard_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Chatty dashboard', 'chatty-by-personaliai' ) . '</a>'
					);
					?>
				</p>
			</div>
			<?php
		}

		/**
		 * Normalizes a URL path by removing trailing slashes on non-root paths.
		 *
		 * @param string $path Raw URL path.
		 * @return string
		 */
		private function normalize_url_path( $path ) {
			if ( '' === $path || '/' === $path ) {
				return $path;
			}
			$trimmed = rtrim( $path, '/' );
			return '' === $trimmed ? '/' : $trimmed;
		}

		/**
		 * Checks whether the current request matches any of the given URL patterns.
		 *
		 * Query strings are stripped before matching, trailing slashes are normalized,
		 * and the site host is derived from home_url() rather than $_SERVER['HTTP_HOST'].
		 *
		 * @param array $patterns Comma-split, trimmed page IDs and/or URL patterns.
		 * @return bool
		 */
		private function url_matches_patterns( $patterns ) {
			$request_uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
			$parsed_path  = wp_parse_url( $request_uri, PHP_URL_PATH );
			$raw_path     = is_string( $parsed_path ) ? $parsed_path : '';
			$current_path = $this->normalize_url_path( $raw_path );

			$home_parts  = wp_parse_url( home_url() );
			$scheme      = ( is_array( $home_parts ) && ! empty( $home_parts['scheme'] ) ) ? $home_parts['scheme'] : 'https';
			$host        = ( is_array( $home_parts ) && ! empty( $home_parts['host'] ) ) ? $home_parts['host'] : '';
			$port        = ( is_array( $home_parts ) && ! empty( $home_parts['port'] ) ) ? ':' . (int) $home_parts['port'] : '';
			$current_url = '' !== $host ? $scheme . '://' . $host . $port . $current_path : $current_path;

			foreach ( $patterns as $pattern ) {
				if ( '' === $pattern || is_numeric( $pattern ) ) {
					continue;
				}

				$normalized_pattern = $pattern;
				if ( '/' !== $normalized_pattern && ! preg_match( '#^https?://[^/]+/$#i', $normalized_pattern ) ) {
					$normalized_pattern = rtrim( $normalized_pattern, '/' );
				}

				$regex = str_replace( '\*', '.*', preg_quote( $normalized_pattern, '#' ) );
				if ( preg_match( '#^' . $regex . '$#i', $current_path ) || preg_match( '#^' . $regex . '$#i', $current_url ) ) {
					return true;
				}
			}

			return false;
		}

		/**
		 * Enqueues the Chatty widget.js script in the footer with defer support.
		 *
		 * @param array  $settings Merged plugin settings.
		 * @param string $bot_id   Active bot ID being loaded.
		 */
		private function enqueue_floating_script( array $settings, $bot_id ) {
			$this->active_bot_id = $bot_id;
			$script_url          = $this->get_script_url( $settings );

			$wp_version  = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'version' ) : '';
			$script_args = ( '' !== $wp_version && version_compare( $wp_version, '6.3', '<' ) )
				? true
				: array(
					'strategy'  => 'defer',
					'in_footer' => true,
				);

			wp_enqueue_script(
				'chatty-widget',
				$script_url,
				array(),
				CHATTY_WIDGET_VERSION,
				$script_args
			);
		}

		/**
		 * Enqueues widget.js, honoring enable_floating, display-mode page targeting,
		 * and the hide-for-admins setting.
		 */
		public function enqueue_widget_script() {
			$settings = $this->get_settings();
			if ( empty( $settings['bot_id'] ) || '1' !== $settings['enable_floating'] ) {
				return;
			}

			// Check display mode using strict string comparison and positive queried IDs
			// to prevent PHP 7.2-7.4 loose comparison (0 == '/checkout/*') false matches.
			$queried_id = (int) get_queried_object_id();
			if ( 'include' === $settings['display_mode'] ) {
				$pages      = array_map( 'trim', explode( ',', $settings['display_pages'] ) );
				$id_matches = 0 < $queried_id && in_array( (string) $queried_id, $pages, true );
				if ( ! $id_matches && ! $this->url_matches_patterns( $pages ) ) {
					return;
				}
			} elseif ( 'exclude' === $settings['display_mode'] ) {
				$pages      = array_map( 'trim', explode( ',', $settings['display_pages'] ) );
				$id_matches = 0 < $queried_id && in_array( (string) $queried_id, $pages, true );
				if ( $id_matches || $this->url_matches_patterns( $pages ) ) {
					return;
				}
			}

			// Check admin visibility.
			if ( ! empty( $settings['hide_for_admins'] ) && current_user_can( 'manage_options' ) ) {
				return;
			}

			$this->enqueue_floating_script( $settings, $settings['bot_id'] );
		}

		/**
		 * Normalizes position strings from settings or shortcode attributes.
		 *
		 * @param string $raw_position Raw position value.
		 * @param string $fallback     Fallback value when unrecognized.
		 * @return string
		 */
		private function normalize_position( $raw_position, $fallback = 'right' ) {
			$pos = strtolower( trim( (string) $raw_position ) );
			if ( 'left' === $pos || 'bottom-left' === $pos ) {
				return 'left';
			}
			if ( 'right' === $pos || 'bottom-right' === $pos ) {
				return 'right';
			}
			return $fallback;
		}

		/**
		 * Validates a CSS length value for inline iframe dimensions.
		 *
		 * @param string $value    Raw CSS dimension (e.g. "650px", "100%", "70vh").
		 * @param string $fallback Safe fallback value.
		 * @return string
		 */
		private function sanitize_css_dimension( $value, $fallback ) {
			$trimmed = trim( (string) $value );
			if ( 1 === preg_match( '/^\d+(?:\.\d+)?(?:px|%|vh|vw|rem|em)\z/i', $trimmed ) ) {
				return $trimmed;
			}
			return $fallback;
		}

		/**
		 * Renders the [chatty_widget] and [personaliai_chat] shortcodes.
		 *
		 * Supports both inline iframe embeds (inline="true") and per-page floating
		 * widget overrides (bot_id, position, color).
		 *
		 * @param array|string $atts Shortcode attributes.
		 * @param string|null  $content Enclosed shortcode content (unused).
		 * @param string       $tag Shortcode tag name.
		 * @return string
		 */
		public function render_shortcode( $atts = array(), $content = null, $tag = 'chatty_widget' ) {
			$settings = $this->get_settings();
			$atts     = shortcode_atts(
				array(
					'bot_id'   => '',
					'inline'   => 'false',
					'height'   => '600px',
					'width'    => '100%',
					'position' => '',
					'color'    => '',
					'title'    => __( 'Chatty AI Assistant', 'chatty-by-personaliai' ),
				),
				is_array( $atts ) ? $atts : array(),
				$tag
			);

			$bot_id = trim( (string) $atts['bot_id'] );
			if ( '' === $bot_id ) {
				$bot_id = $settings['bot_id'];
			}
			if ( ! $this->is_valid_bot_id( $bot_id ) ) {
				return '';
			}

			$raw_color = trim( (string) $atts['color'], " \t" );
			$color     = ( '' !== $raw_color && 1 === preg_match( '/^#[0-9a-fA-F]{6}\z/', $raw_color ) )
				? $raw_color
				: $settings['color'];

			$position = '' !== trim( (string) $atts['position'] )
				? $this->normalize_position( $atts['position'], $settings['position'] )
				: $settings['position'];

			$is_inline = in_array( strtolower( trim( (string) $atts['inline'] ) ), array( '1', 'true', 'yes', 'on' ), true );

			if ( $is_inline ) {
				$height    = $this->sanitize_css_dimension( $atts['height'], '600px' );
				$width     = $this->sanitize_css_dimension( $atts['width'], '100%' );
				$embed_url = $this->get_api_host( $settings ) . '/embed/' . rawurlencode( $bot_id );
				if ( '' !== $color ) {
					$embed_url = add_query_arg( 'color', $color, $embed_url );
				}

				return sprintf(
					'<div class="chatty-widget-inline" style="width:%1$s;max-width:100%%;"><iframe src="%2$s" title="%3$s" style="width:100%%;height:%4$s;border:0;border-radius:12px;" loading="lazy" allow="microphone; clipboard-write" referrerpolicy="strict-origin-when-cross-origin"></iframe></div>',
					esc_attr( $width ),
					esc_url( $embed_url ),
					esc_attr( (string) $atts['title'] ),
					esc_attr( $height )
				);
			}

			$this->shortcode_overrides = array(
				'bot_id'   => $bot_id,
				'position' => $position,
				'color'    => $color,
			);

			$this->enqueue_floating_script( $settings, $bot_id );

			return '';
		}

		/**
		 * Attaches an inline window.Chatty.identify() bootstrap when a site provides
		 * a server-minted HS256 JWT via the `chatty_identity_jwt` filter.
		 *
		 * Signing secrets are never handled or exposed in browser markup; the host
		 * site is responsible for minting a short-lived JWT server-side.
		 */
		public function maybe_attach_identity_script() {
			if ( '' === $this->active_bot_id || ! is_user_logged_in() ) {
				return;
			}

			$user  = wp_get_current_user();
			$token = apply_filters( 'chatty_identity_jwt', '', $user, $this->active_bot_id );

			if ( ! is_string( $token ) || 1 !== preg_match( '/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\z/', $token ) ) {
				return;
			}

			$encoded_token = wp_json_encode( $token );
			if ( ! is_string( $encoded_token ) ) {
				return;
			}

			$inline_js = sprintf(
				'(function(){var t=%s;function i(){if(window.Chatty&&typeof window.Chatty.identify==="function"){window.Chatty.identify(t);}}if(window.Chatty&&typeof window.Chatty.identify==="function"){i();}else{window.addEventListener("chatty:ready",i,{once:true});}})();',
				$encoded_token
			);

			wp_add_inline_script( 'chatty-widget', $inline_js, 'after' );
		}

		/**
		 * Adds data-* attributes (bot ID, color, position, etc.) to widget.js's
		 * <script> tag using WP_HTML_Tag_Processor when available, with a safe
		 * single-replacement regex fallback and a defer fallback on WP < 6.3.
		 *
		 * @param string $tag    The `<script>` tag markup.
		 * @param string $handle The script's registered handle.
		 * @return string
		 */
		public function add_script_attributes( $tag, $handle ) {
			if ( 'chatty-widget' !== $handle ) {
				return $tag;
			}

			$s = array_merge( $this->get_settings(), $this->shortcode_overrides );
			if ( empty( $s['bot_id'] ) ) {
				return $tag;
			}

			$attrs = array(
				'data-id' => $s['bot_id'],
			);
			if ( ! empty( $s['color'] ) ) {
				$attrs['data-color'] = $s['color'];
			}
			$attrs['data-position']          = $s['position'];
			$attrs['data-mobile-fullscreen'] = ( '1' === $s['mobile_fullscreen'] ) ? 'true' : 'false';
			$attrs['data-teaser']            = ( '1' === $s['teaser'] ) ? 'true' : 'false';
			$attrs['data-sound']             = ( '1' === $s['sound'] ) ? 'true' : 'false';

			$wp_version  = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'version' ) : '';
			$needs_defer = '' !== $wp_version && version_compare( $wp_version, '6.3', '<' );

			if ( class_exists( 'WP_HTML_Tag_Processor' ) ) {
				$processor = new WP_HTML_Tag_Processor( $tag );
				if ( $processor->next_tag( array( 'tag_name' => 'SCRIPT' ) ) ) {
					foreach ( $attrs as $key => $value ) {
						$processor->set_attribute( $key, $value );
					}
					if ( $needs_defer && null === $processor->get_attribute( 'defer' ) ) {
						$processor->set_attribute( 'defer', true );
					}
					return $processor->get_updated_html();
				}
			}

			$attr_string = '';
			foreach ( $attrs as $key => $value ) {
				$attr_string .= sprintf( ' %s="%s"', esc_attr( $key ), esc_attr( $value ) );
			}
			if ( $needs_defer && ! preg_match( '/\sdefer(?:\s|=|>)/i', $tag ) ) {
				$attr_string .= ' defer';
			}

			$replacement = str_replace( array( '\\', '$' ), array( '\\\\', '\\$' ), $attr_string ) . ' src=';
			$updated     = preg_replace( '/\s+src=/i', $replacement, $tag, 1 );

			return is_string( $updated ) ? $updated : $tag;
		}
	}
}
