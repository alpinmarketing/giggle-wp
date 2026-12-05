<?php
/**
 * Admin settings page for Giggle WP.
 *
 * Registers a Settings > Giggle WP page with the WordPress Settings API.
 * Stores: hotel code. The API key belongs in wp-config.php / ENV
 * (GIGGLE_WP_API_KEY); the legacy option field remains only as a fallback
 * for existing installs and is never echoed back into the HTML.
 */

declare( strict_types=1 );

namespace AM\GiggleWp;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Settings {

	private const PAGE_SLUG      = 'giggle-wp';
	private const OPTION_GROUP   = 'giggle_wp_options';
	private const SECTION_ID     = 'giggle_wp_main_section';
	private const CONN_TRANSIENT = Api::CACHE_PREFIX . 'conn';

	public static function init(): void {
		add_action( 'admin_menu', [ self::class, 'add_menu_page' ] );
		add_action( 'admin_init', [ self::class, 'register_settings' ] );
		add_action( 'update_option_' . Credentials::LEGACY_OPTION, [ self::class, 'flush_caches' ] );
		add_action( 'update_option_giggle_wp_hotel_code', [ self::class, 'flush_caches' ] );
	}

	public static function add_menu_page(): void {
		add_options_page(
			__( 'Giggle WP Settings', 'giggle-wp' ),
			__( 'Giggle WP', 'giggle-wp' ),
			'manage_options',
			self::PAGE_SLUG,
			[ self::class, 'render_page' ]
		);
	}

	public static function register_settings(): void {
		// The legacy key option is only writable while no external key is set.
		if ( ! Credentials::is_external() ) {
			register_setting( self::OPTION_GROUP, Credentials::LEGACY_OPTION, [
				'type'              => 'string',
				'sanitize_callback' => [ self::class, 'sanitize_api_key' ],
				'default'           => '',
			] );
		}

		register_setting( self::OPTION_GROUP, 'giggle_wp_hotel_code', [
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
			'default'           => '',
		] );

		add_settings_section(
			self::SECTION_ID,
			__( 'API Credentials', 'giggle-wp' ),
			[ self::class, 'render_section_description' ],
			self::PAGE_SLUG
		);

		add_settings_field(
			Credentials::LEGACY_OPTION,
			__( 'API Key', 'giggle-wp' ),
			[ self::class, 'render_api_key_field' ],
			self::PAGE_SLUG,
			self::SECTION_ID
		);

		add_settings_field(
			'giggle_wp_hotel_code',
			__( 'Hotel Code', 'giggle-wp' ),
			[ self::class, 'render_hotel_code_field' ],
			self::PAGE_SLUG,
			self::SECTION_ID
		);
	}

	/**
	 * The stored key is never rendered into the form, so an empty submission
	 * means "keep the current key" rather than "delete it".
	 */
	public static function sanitize_api_key( mixed $value ): string {
		$value = is_string( $value ) ? trim( sanitize_text_field( $value ) ) : '';

		if ( '' === $value ) {
			$current = get_option( Credentials::LEGACY_OPTION, '' );

			return is_string( $current ) ? $current : '';
		}

		return $value;
	}

	public static function render_section_description(): void {
		echo '<p>' . wp_kses_post(
			sprintf(
				/* translators: link to Giggle API docs */
				__( 'Enter your Giggle credentials. You can find your API key and hotel code in the <a href="%s" target="_blank" rel="noopener noreferrer">Giggle CMS</a>.', 'giggle-wp' ),
				'https://cms.giggle.tips/share-experiences/experience-api'
			)
		) . '</p>';
	}

	public static function render_api_key_field(): void {
		$source = Credentials::source();

		if ( Credentials::is_external() ) {
			?>
			<p>
				<?php
				echo esc_html(
					Credentials::SOURCE_CONSTANT === $source
						? __( 'The API key is defined via the GIGGLE_WP_API_KEY constant in wp-config.php.', 'giggle-wp' )
						: __( 'The API key is provided via the GIGGLE_WP_API_KEY environment variable.', 'giggle-wp' )
				);
				?>
			</p>
			<?php
			return;
		}

		$has_key = Credentials::SOURCE_OPTION === $source;
		?>
		<input
			type="password"
			id="<?php echo esc_attr( Credentials::LEGACY_OPTION ); ?>"
			name="<?php echo esc_attr( Credentials::LEGACY_OPTION ); ?>"
			value=""
			class="regular-text"
			autocomplete="new-password"
			spellcheck="false"
			placeholder="<?php echo esc_attr( $has_key ? __( '•••••••• (stored — leave empty to keep)', 'giggle-wp' ) : '' ); ?>"
		/>
		<p class="description">
			<?php
			echo wp_kses(
				__( 'Recommended: define the key in wp-config.php as <code>define( \'GIGGLE_WP_API_KEY\', \'…\' );</code> or as environment variable <code>GIGGLE_WP_API_KEY</code>. Storing it here (in the database) is only supported for backwards compatibility.', 'giggle-wp' ),
				[ 'code' => [] ]
			);
			?>
		</p>
		<?php
	}

	public static function render_hotel_code_field(): void {
		$value = get_option( 'giggle_wp_hotel_code', '' );
		?>
		<input
			type="text"
			id="giggle_wp_hotel_code"
			name="giggle_wp_hotel_code"
			value="<?php echo esc_attr( is_string( $value ) ? $value : '' ); ?>"
			class="regular-text"
			placeholder="e.g. giggletips"
			spellcheck="false"
		/>
		<p class="description">
			<?php esc_html_e( 'The unique code from your Giggle WebApp URL — for example, "giggletips" from giggle.tips/giggletips.', 'giggle-wp' ); ?>
		</p>
		<?php
	}

	public static function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<?php
			// Show connection status if credentials are set.
			if ( '' !== Credentials::api_key() && '' !== get_option( 'giggle_wp_hotel_code', '' ) ) {
				self::render_connection_status();
			}
			?>

			<form method="post" action="options.php">
				<?php
				settings_fields( self::OPTION_GROUP );
				do_settings_sections( self::PAGE_SLUG );
				submit_button( __( 'Save Settings', 'giggle-wp' ) );
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Verify credentials and display a status notice (result cached 5 min).
	 */
	private static function render_connection_status(): void {
		$cached = get_transient( self::CONN_TRANSIENT );

		if ( ! is_array( $cached ) ) {
			$result = Api::from_options()->fetch_streams();

			$cached = is_wp_error( $result )
				? [ 'error' => $result->get_error_message() ]
				: [ 'count' => is_array( $result['streams'] ?? null ) ? count( $result['streams'] ) : 0 ];

			set_transient( self::CONN_TRANSIENT, $cached, 5 * MINUTE_IN_SECONDS );
		}

		if ( isset( $cached['error'] ) ) {
			printf(
				'<div class="notice notice-error"><p><strong>%s</strong> %s</p></div>',
				esc_html__( 'Giggle API connection failed:', 'giggle-wp' ),
				esc_html( (string) $cached['error'] )
			);
		} else {
			$count = (int) ( $cached['count'] ?? 0 );
			printf(
				'<div class="notice notice-success"><p><strong>%s</strong> %s</p></div>',
				esc_html__( 'Connected to Giggle API.', 'giggle-wp' ),
				esc_html( sprintf(
					/* translators: %d number of streams found */
					_n( '%d stream found.', '%d streams found.', $count, 'giggle-wp' ),
					$count
				) )
			);
		}
	}

	/**
	 * Invalidate all cached Giggle data when credentials change.
	 *
	 * 1. Bump the cache generation — every cache key changes immediately,
	 *    which also works with persistent object caches (Redis/Memcached),
	 *    where transients never reach the options table.
	 * 2. Remove the now-orphaned rows from the options table, if transients
	 *    live there, so they do not linger until expiry.
	 */
	public static function flush_caches(): void {
		$generation = (int) get_option( Api::GENERATION_OPTION, 1 );
		update_option( Api::GENERATION_OPTION, $generation + 1, true );
		delete_transient( self::CONN_TRANSIENT );

		if ( wp_using_ext_object_cache() ) {
			return;
		}

		global $wpdb;

		// Transient keys are dynamically hashed (e.g. giggle_wp_streams_<gen>_<md5>),
		// so individual delete_transient() calls aren't possible.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s',
				$wpdb->options,
				$wpdb->esc_like( '_transient_' . Api::CACHE_PREFIX ) . '%',
				$wpdb->esc_like( '_transient_timeout_' . Api::CACHE_PREFIX ) . '%'
			)
		);
	}
}
