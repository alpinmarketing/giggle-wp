<?php
/**
 * Giggle Events block — registration and server-side render.
 *
 * Block name: giggle-wp/events
 * Render:     Server-side PHP via render_callback (save() returns null).
 */

declare( strict_types=1 );

namespace AM\GiggleWp;

use AM\GiggleWp\Dto\ExperienceDto;
use AM\GiggleWp\Support\ApiArgs;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Block {

	private static bool $modal_rendered = false;

	public static function init(): void {
		add_action( 'init', [ self::class, 'register_block' ] );
	}

	public static function register_block(): void {
		// Editor script (vanilla JS, no build step required).
		wp_register_script(
			'giggle-wp-block-editor',
			GIGGLE_WP_URL . 'assets/js/giggle-block-editor.js',
			[
				'wp-blocks',
				'wp-block-editor',
				'wp-components',
				'wp-element',
				'wp-i18n',
			],
			GIGGLE_WP_VERSION,
			true
		);
		// Loads languages/giggle-wp-<locale>-<md5>.json (built via `wp i18n make-json`).
		wp_set_script_translations( 'giggle-wp-block-editor', 'giggle-wp', GIGGLE_WP_DIR . 'languages' );

		// Frontend styles. The `path` data lets core's wp_maybe_inline_styles()
		// print this small stylesheet inline (below styles_inline_size_limit),
		// reading the file only when the block is actually enqueued — not on
		// every request.
		wp_register_style(
			'giggle-wp-block',
			GIGGLE_WP_URL . 'assets/css/giggle-block.css',
			[],
			GIGGLE_WP_VERSION
		);
		wp_style_add_data( 'giggle-wp-block', 'path', GIGGLE_WP_DIR . 'assets/css/giggle-block.css' );

		// Frontend modal script — deferred so it no longer blocks HTML parsing.
		wp_register_script(
			'giggle-wp-modal',
			GIGGLE_WP_URL . 'assets/js/giggle-modal.js',
			[],
			GIGGLE_WP_VERSION,
			[
				'in_footer' => true,
				'strategy'  => 'defer',
			]
		);
		wp_localize_script( 'giggle-wp-modal', 'GiggleI18n', [
			'location'             => __( 'Location', 'giggle-wp' ),
			'meetingPoint'         => __( 'Meeting point', 'giggle-wp' ),
			'registrationDeadline' => __( 'Registration deadline', 'giggle-wp' ),
			'groupSize'            => __( 'Group size', 'giggle-wp' ),
			'duration'             => __( 'Duration', 'giggle-wp' ),
			'persons'              => __( 'persons', 'giggle-wp' ),
			'upTo'                 => __( 'up to', 'giggle-wp' ),
			'from'                 => __( 'from', 'giggle-wp' ),
			'hours'                => __( 'h', 'giggle-wp' ),
			'minutes'              => __( 'min', 'giggle-wp' ),
		] );

		register_block_type( 'giggle-wp/events', [
			'api_version'     => '3',
			'title'           => __( 'Giggle Events', 'giggle-wp' ),
			'category'        => 'embed',
			'description'     => __( 'Display Giggle.tips experiences and events on your page.', 'giggle-wp' ),
			'editor_script'   => 'giggle-wp-block-editor',
			'style'           => 'giggle-wp-block',
			'view_script'     => 'giggle-wp-modal',
			'render_callback' => [ self::class, 'render' ],
			'attributes'      => [
				'streamIds'    => [
					'type'    => 'string',
					'default' => '',
				],
				'language'     => [
					'type'    => 'string',
					'default' => '',
				],
				'onlyBookable' => [
					'type'    => 'boolean',
					'default' => true,
				],
				'dateRange'    => [
					'type'    => 'string',
					'default' => '',
				],
				'pageSize'     => [
					'type'    => 'integer',
					'default' => 10,
				],
				'title'        => [
					'type'    => 'string',
					'default' => '',
				],
				'layout'       => [
					'type'    => 'string',
					'default' => 'carousel',
				],
				'design'       => [
					'type'    => 'string',
					'enum'    => [ 'fullimage', 'classic' ],
					'default' => 'fullimage',
				],
			],
		] );
	}

	/**
	 * Server-side render callback.
	 *
	 * @param array<string, mixed> $attrs Block attributes.
	 * @return string HTML output.
	 */
	public static function render( array $attrs ): string {
		try {
			return self::render_unsafe( $attrs );
		} catch ( \Throwable $e ) {
			// A malformed API payload must never take the page down.
			wp_trigger_error( __METHOD__, $e->getMessage(), E_USER_WARNING );

			return '';
		}
	}

	/**
	 * @param array<string, mixed> $attrs Block attributes.
	 */
	private static function render_unsafe( array $attrs ): string {
		$stream_ids        = ApiArgs::streamIds( is_string( $attrs['streamIds'] ?? null ) ? $attrs['streamIds'] : '' );
		$allowed_languages = [ '', 'de', 'en', 'es', 'fr', 'it', 'nl', 'nb', 'sk', 'sl', 'sv', 'el', 'ja', 'zh' ];
		$language          = in_array( $attrs['language'] ?? '', $allowed_languages, true )
			? (string) ( $attrs['language'] ?? '' )
			: '';
		$only_bookable = (bool) ( $attrs['onlyBookable'] ?? true );
		$date_range    = ApiArgs::dateRange( is_string( $attrs['dateRange'] ?? null ) ? $attrs['dateRange'] : '' );
		$page_size     = max( 1, min( 50, (int) ( $attrs['pageSize'] ?? 10 ) ) );
		$block_title   = sanitize_text_field( $attrs['title'] ?? '' );
		$layout        = in_array( $attrs['layout'] ?? '', [ 'carousel', 'grid' ], true )
			? (string) $attrs['layout']
			: 'carousel';
		$design        = in_array( $attrs['design'] ?? '', [ 'fullimage', 'classic' ], true )
			? (string) $attrs['design']
			: 'fullimage';

		if ( '' === $stream_ids ) {
			// Also reached when every entered ID was invalid (see ApiArgs::streamIds()).
			// Show a placeholder only in the editor, nothing on the frontend.
			if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
				return '<div class="giggle-events giggle-events--placeholder">'
					. '<p>' . esc_html__( 'Giggle Events: enter one or more stream IDs in the block settings.', 'giggle-wp' ) . '</p>'
					. '</div>';
			}

			return '';
		}

		$api    = Api::from_options();
		$result = $api->fetch_experiences( $stream_ids, [
			'language'      => $language,
			'only_bookable' => $only_bookable,
			'date_range'    => $date_range,
			'page_size'     => $page_size,
		] );

		if ( is_wp_error( $result ) ) {
			if ( current_user_can( 'manage_options' ) ) {
				$message = 'giggle_cache_warming' === $result->get_error_code()
					? __( 'Giggle Events: data is loading in the background, refresh shortly.', 'giggle-wp' )
					: sprintf(
						/* translators: error message */
						__( 'Giggle API error: %s', 'giggle-wp' ),
						$result->get_error_message()
					);

				return '<div class="giggle-events giggle-events--error"><p>' . esc_html( $message ) . '</p></div>';
			}

			return '';
		}

		$raw_items   = is_array( $result['items'] ?? null ) ? array_filter( $result['items'], 'is_array' ) : [];
		$experiences = array_values( array_filter( array_map(
			static fn( array $item ): ?ExperienceDto => ExperienceDto::fromApiItem( $item, $language ),
			$raw_items
		) ) );

		if ( [] === $experiences ) {
			return '<div class="giggle-events giggle-events--empty"><p>'
				. esc_html__( 'No experiences found.', 'giggle-wp' )
				. '</p></div>';
		}

		ob_start();
		include GIGGLE_WP_DIR . 'templates/events-list.php';
		$output = ob_get_clean();
		return ( false !== $output ? $output : '' ) . self::render_modal_once();
	}

	private static function render_modal_once(): string {
		if ( self::$modal_rendered ) {
			return '';
		}
		self::$modal_rendered = true;
		ob_start();
		include GIGGLE_WP_DIR . 'templates/giggle-modal.php';
		$output = ob_get_clean();
		return false !== $output ? $output : '';
	}
}
