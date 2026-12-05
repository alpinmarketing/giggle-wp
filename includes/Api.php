<?php
/**
 * Giggle API client.
 *
 * Wraps the public Giggle REST API (https://api.giggle.tips,
 * docs: https://go.giggle.tips/en/api).
 * Responses are cached in WordPress transients for 1 hour (filterable).
 */

declare( strict_types=1 );

namespace AM\GiggleWp;

use AM\GiggleWp\Support\ApiArgs;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final readonly class Api {

	private const BASE_URL = 'https://api.giggle.tips';
	private const VERSION  = 'v1';

	/** Prefix of every transient this plugin writes (see Settings::flush_caches()). */
	public const CACHE_PREFIX = 'giggle_wp_';

	/** Option holding the cache generation; bumping it invalidates every cache key. */
	public const GENERATION_OPTION = 'giggle_wp_cache_generation';

	public function __construct(
		private string $api_key,
		private string $hotel_code,
	) {}

	/**
	 * Factory: API key from wp-config/ENV (legacy option as fallback),
	 * hotel code from the plugin option.
	 */
	public static function from_options(): self {
		$hotel_code = get_option( 'giggle_wp_hotel_code', '' );

		return new self(
			Credentials::api_key(),
			is_string( $hotel_code ) ? $hotel_code : ''
		);
	}

	// -------------------------------------------------------------------------
	// Public API methods
	// -------------------------------------------------------------------------

	/**
	 * Fetch a paginated list of experiences.
	 *
	 * @param string $stream_ids Comma-separated stream IDs (required).
	 * @param array{
	 *   language?: string,
	 *   only_bookable?: bool,
	 *   date_range?: string,
	 *   page_number?: int,
	 *   page_size?: int,
	 * } $args Optional parameters.
	 *
	 * @return array<string, mixed>|WP_Error Decoded JSON array on success, WP_Error on failure.
	 */
	#[\NoDiscard]
	public function fetch_experiences( string $stream_ids, array $args = [] ): array|WP_Error {
		// Defence in depth: the block already normalises these, but every caller
		// of the client gets the same guarantee.
		$stream_ids = ApiArgs::streamIds( $stream_ids );

		if ( '' === $stream_ids ) {
			return new WP_Error( 'giggle_no_stream', __( 'No stream IDs provided.', 'giggle-wp' ) );
		}

		$params = array_filter( [
			'streamIds'               => $stream_ids,
			'language'                => $args['language'] ?? '',
			'onlyBookableExperiences' => isset( $args['only_bookable'] ) ? ( $args['only_bookable'] ? 'true' : 'false' ) : null,
			'dateRange'               => ApiArgs::dateRange( $args['date_range'] ?? '' ),
			'pageNumber'              => isset( $args['page_number'] ) ? (string) max( 1, $args['page_number'] ) : null,
			'pageSize'                => isset( $args['page_size'] ) ? (string) max( 1, min( 50, $args['page_size'] ) ) : null,
		], static fn( ?string $v ): bool => null !== $v && '' !== $v );

		return $this->cached_get( self::cache_key( 'exp', $params ), '/api/' . self::VERSION . '/public/experience/list', $params );
	}

	/**
	 * Fetch the list of streams for the configured hotel.
	 *
	 * @param bool $only_public When true, only public streams are returned.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	#[\NoDiscard]
	public function fetch_streams( bool $only_public = false ): array|WP_Error {
		if ( '' === $this->hotel_code ) {
			return new WP_Error( 'giggle_no_hotel', __( 'No hotel code configured.', 'giggle-wp' ) );
		}

		$params = [
			'hotelCode'         => $this->hotel_code,
			'onlyPublicStreams' => $only_public ? 'true' : 'false',
		];

		return $this->cached_get( self::cache_key( 'streams', $params ), '/api/' . self::VERSION . '/public/stream/list', $params );
	}

	// -------------------------------------------------------------------------
	// Internal helpers
	// -------------------------------------------------------------------------

	/**
	 * Build a transient key. The generation counter makes invalidation work
	 * with persistent object caches too, where transients never touch the
	 * options table.
	 *
	 * @param array<string, string> $params
	 */
	private static function cache_key( string $type, array $params ): string {
		$generation = (int) get_option( self::GENERATION_OPTION, 1 );

		return self::CACHE_PREFIX . $type . '_' . $generation . '_' . md5( (string) wp_json_encode( $params ) );
	}

	/**
	 * Perform a GET request using a stale-while-revalidate cache strategy.
	 *
	 * - Stale copy lives for 24 h (filterable via giggle_wp_stale_ttl).
	 * - A separate "fresh" marker expires after 1 h (giggle_wp_cache_ttl).
	 * - When the fresh marker is gone but stale data still exists, the stale
	 *   data is returned immediately and a background WP-Cron job refreshes
	 *   the cache — zero TTFB penalty for the visitor.
	 * - On a true cold start (both transients missing) during a frontend
	 *   request, a background refresh is scheduled and a "warming up"
	 *   WP_Error is returned instead of blocking the render with a live API
	 *   call. Only in wp-admin (e.g. the settings page's connection check,
	 *   or a block-editor preview) is a blocking call still made, since that
	 *   is a deliberate, user-initiated check rather than a visitor page load.
	 *
	 * @param array<string, string> $params
	 * @return array<string, mixed>|WP_Error
	 */
	private function cached_get( string $cache_key, string $path, array $params ): array|WP_Error {
		$stale = get_transient( $cache_key );

		if ( is_array( $stale ) ) {
			if ( false === get_transient( $cache_key . '_fresh' ) ) {
				$this->schedule_background_refresh( $cache_key, $path, $params );
			}
			return $stale;
		}

		if ( ! is_admin() ) {
			$this->schedule_background_refresh( $cache_key, $path, $params );

			return new WP_Error( 'giggle_cache_warming', __( 'Giggle data is warming up in the background.', 'giggle-wp' ) );
		}

		$result = $this->remote_get( $path, $params );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$this->store_cache( $cache_key, $result );

		return $result;
	}

	/**
	 * Persist a successful API response with stale + fresh transients.
	 *
	 * @param array<string, mixed> $data
	 */
	private function store_cache( string $cache_key, array $data ): void {
		$fresh_ttl = (int) apply_filters( 'giggle_wp_cache_ttl', HOUR_IN_SECONDS );
		$stale_ttl = (int) apply_filters( 'giggle_wp_stale_ttl', DAY_IN_SECONDS );

		set_transient( $cache_key, $data, $stale_ttl );
		set_transient( $cache_key . '_fresh', 1, $fresh_ttl );
	}

	/**
	 * Schedule a single WP-Cron event to refresh the cache in the background.
	 *
	 * @param array<string, string> $params
	 */
	private function schedule_background_refresh( string $cache_key, string $path, array $params ): void {
		$args = [ $cache_key, $path, $params ];

		if ( wp_next_scheduled( 'giggle_wp_cache_refresh', $args ) ) {
			return;
		}

		wp_schedule_single_event( time(), 'giggle_wp_cache_refresh', $args );
		spawn_cron();
	}

	/**
	 * WP-Cron callback: re-fetch and store a single cache entry.
	 * Called via the giggle_wp_cache_refresh action.
	 *
	 * Arguments come from the cron option, so they are re-validated here
	 * instead of being trusted.
	 */
	public static function handle_cache_refresh( mixed $cache_key, mixed $path, mixed $params ): void {
		try {
			$allowed_paths = [
				'/api/' . self::VERSION . '/public/experience/list',
				'/api/' . self::VERSION . '/public/stream/list',
			];

			if ( ! is_string( $path ) || ! in_array( $path, $allowed_paths, true ) ) {
				return;
			}

			if ( ! is_string( $cache_key )
				|| 1 !== preg_match( '/^' . self::CACHE_PREFIX . '(?:exp|streams)_\d+_[a-f0-9]{32}$/', $cache_key )
				|| ! is_array( $params )
			) {
				return;
			}

			$clean_params = [];
			foreach ( $params as $name => $value ) {
				if ( is_string( $name ) && is_string( $value ) ) {
					$clean_params[ $name ] = $value;
				}
			}

			$instance = self::from_options();
			$result   = $instance->remote_get( $path, $clean_params );

			if ( ! is_wp_error( $result ) ) {
				$instance->store_cache( $cache_key, $result );
			}
		} catch ( \Throwable $e ) {
			wp_trigger_error( __METHOD__, $e->getMessage(), E_USER_WARNING );
		}
	}

	/**
	 * Execute a GET request and decode JSON.
	 *
	 * @param array<string, string> $params
	 * @return array<string, mixed>|WP_Error
	 */
	#[\NoDiscard]
	private function remote_get( string $path, array $params ): array|WP_Error {
		if ( '' === $this->api_key ) {
			return new WP_Error( 'giggle_no_key', __( 'Giggle API key is not configured.', 'giggle-wp' ) );
		}

		// add_query_arg() does not encode values itself.
		$url = add_query_arg( array_map( 'rawurlencode', $params ), self::BASE_URL . $path );

		try {
			$response = wp_safe_remote_get( $url, [
				'headers'     => [
					'api-key' => $this->api_key,
					'Accept'  => 'application/json',
				],
				'timeout'     => 10,
				// Never follow redirects: the api-key header would be forwarded
				// to whatever host the redirect points at.
				'redirection' => 0,
			] );
		} catch ( \Throwable $e ) {
			return new WP_Error( 'giggle_http_exception', $e->getMessage() );
		}

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );

		if ( 401 === $code ) {
			return new WP_Error( 'giggle_unauthorized', __( 'Giggle API: authentication failed. Check your API key.', 'giggle-wp' ) );
		}

		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error(
				'giggle_http_error',
				sprintf(
					/* translators: 1: HTTP status code */
					__( 'Giggle API returned HTTP %d.', 'giggle-wp' ),
					$code
				)
			);
		}

		$data = json_decode( $body, true );

		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $data ) ) {
			return new WP_Error( 'giggle_json_error', __( 'Giggle API returned invalid JSON.', 'giggle-wp' ) );
		}

		return $data;
	}
}
