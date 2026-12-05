<?php

declare( strict_types=1 );

namespace AM\GiggleWp\Support;

use DateTimeImmutable;
use DateTimeZone;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Normalises editor-supplied block attributes into values that are safe to
 * send to the Giggle experience/list endpoint (https://go.giggle.tips/en/api).
 * Pure PHP — no WordPress calls.
 */
final class ApiArgs {

	/** Upper bound of stream IDs per request, keeps the URL and cache key space small. */
	private const MAX_STREAM_IDS = 20;

	/**
	 * `streamIds`: comma-separated list of stream IDs. The API does not document
	 * the ID format, so only the characters seen in Giggle IDs (UUIDs,
	 * alphanumerics, hyphens) are accepted; anything else — in particular
	 * `&`, `=`, `#`, `?` — is dropped so no extra query parameters can be
	 * smuggled into the request.
	 */
	#[\NoDiscard]
	public static function streamIds( string $raw ): string {
		$ids = [];

		foreach ( explode( ',', $raw ) as $id ) {
			$id = trim( $id );
			if ( 1 === preg_match( '/^[A-Za-z0-9-]{1,64}$/', $id ) ) {
				$ids[ $id ] = $id;
			}
		}

		return implode( ',', array_slice( array_values( $ids ), 0, self::MAX_STREAM_IDS ) );
	}

	/**
	 * `dateRange`: `YYYY-MM-DDTHH:mm:ss.sssZ|YYYY-MM-DDTHH:mm:ss.sssZ` or a
	 * single start date. Every part is parsed and re-serialised in UTC in
	 * exactly the documented format; unparsable input yields an empty string
	 * (= no date filter).
	 */
	#[\NoDiscard]
	public static function dateRange( string $raw ): string {
		$raw = trim( $raw );

		if ( '' === $raw ) {
			return '';
		}

		$parts = explode( '|', $raw );

		if ( count( $parts ) > 2 ) {
			return '';
		}

		$utc        = new DateTimeZone( 'UTC' );
		$normalised = [];

		foreach ( $parts as $part ) {
			$part = trim( $part );

			// Only allow characters of ISO 8601 date/time strings before parsing,
			// since DateTimeImmutable also accepts relative phrases ("next week").
			if ( 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}(?:[T ][0-9:.]+)?(?:Z|[+-]\d{2}:?\d{2})?$/', $part ) ) {
				return '';
			}

			try {
				$date = new DateTimeImmutable( $part, $utc );
			} catch ( \Throwable ) {
				return '';
			}

			$normalised[] = $date->setTimezone( $utc )->format( 'Y-m-d\TH:i:s.v\Z' );
		}

		return implode( '|', $normalised );
	}
}
