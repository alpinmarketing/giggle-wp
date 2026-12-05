<?php
/**
 * Plugin lifecycle: deactivation and uninstall cleanup.
 */

declare( strict_types=1 );

namespace AM\GiggleWp;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Lifecycle {

	public const CRON_HOOK = 'giggle_wp_cache_refresh';

	/** Options owned by the plugin (removed on uninstall). */
	private const OPTIONS = [
		Credentials::LEGACY_OPTION,
		'giggle_wp_hotel_code',
		Api::GENERATION_OPTION,
	];

	/**
	 * Deactivation: stop pending background refreshes. Settings and cached
	 * data are kept so re-activating restores the previous state.
	 */
	public static function deactivate(): void {
		wp_unschedule_hook( self::CRON_HOOK );
	}

	/**
	 * Uninstall: remove options, transients and cron events — on every site
	 * of a multisite network.
	 */
	public static function uninstall(): void {
		if ( ! is_multisite() ) {
			self::cleanup_site();

			return;
		}

		foreach ( get_sites( [ 'fields' => 'ids', 'number' => 0 ] ) as $site_id ) {
			switch_to_blog( (int) $site_id );
			try {
				self::cleanup_site();
			} finally {
				restore_current_blog();
			}
		}
	}

	/**
	 * Delete every transient written by the plugin from the options table.
	 * No-op with a persistent object cache, where transients never reach the
	 * database and expire on their own (cache keys are invalidated via the
	 * generation counter instead).
	 */
	public static function delete_transients(): void {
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

	private static function cleanup_site(): void {
		wp_unschedule_hook( self::CRON_HOOK );

		foreach ( self::OPTIONS as $option ) {
			delete_option( $option );
		}

		self::delete_transients();
	}
}
