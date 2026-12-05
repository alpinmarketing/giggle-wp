<?php
/**
 * Resolves the Giggle API key.
 *
 * Order of precedence:
 *  1. wp-config.php constant  GIGGLE_WP_API_KEY
 *  2. environment variable    GIGGLE_WP_API_KEY
 *  3. legacy option           giggle_wp_api_key (kept only for backwards
 *     compatibility with existing installs; the settings page recommends
 *     moving the key to wp-config.php / ENV).
 */

declare( strict_types=1 );

namespace AM\GiggleWp;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Credentials {

	public const NAME          = 'GIGGLE_WP_API_KEY';
	public const LEGACY_OPTION = 'giggle_wp_api_key';

	public const SOURCE_CONSTANT = 'constant';
	public const SOURCE_ENV      = 'env';
	public const SOURCE_OPTION   = 'option';
	public const SOURCE_NONE     = 'none';

	#[\NoDiscard]
	public static function api_key(): string {
		return self::resolve()[1];
	}

	/**
	 * One of the SOURCE_* constants.
	 */
	#[\NoDiscard]
	public static function source(): string {
		return self::resolve()[0];
	}

	/**
	 * Whether the key is provided outside the database (constant or ENV).
	 */
	#[\NoDiscard]
	public static function is_external(): bool {
		return in_array( self::source(), [ self::SOURCE_CONSTANT, self::SOURCE_ENV ], true );
	}

	/**
	 * @return array{0: string, 1: string} [source, key]
	 */
	private static function resolve(): array {
		if ( defined( self::NAME ) ) {
			$value = constant( self::NAME );
			if ( is_string( $value ) && '' !== trim( $value ) ) {
				return [ self::SOURCE_CONSTANT, trim( $value ) ];
			}
		}

		$env = getenv( self::NAME );
		if ( is_string( $env ) && '' !== trim( $env ) ) {
			return [ self::SOURCE_ENV, trim( $env ) ];
		}

		$option = get_option( self::LEGACY_OPTION, '' );
		if ( is_string( $option ) && '' !== trim( $option ) ) {
			return [ self::SOURCE_OPTION, trim( $option ) ];
		}

		return [ self::SOURCE_NONE, '' ];
	}
}
