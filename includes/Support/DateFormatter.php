<?php

declare( strict_types=1 );

namespace AM\GiggleWp\Support;

use DateTimeImmutable;
use DateTimeZone;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Formats UTC ISO 8601 date strings from the Giggle API for display.
 * Pure PHP — no WordPress calls — the caller is responsible for escaping.
 */
final class DateFormatter {

	public static function format( string $iso ): string {
		try {
			$dt = new DateTimeImmutable( $iso, new DateTimeZone( 'UTC' ) );

			return $dt->format( 'd.m.Y H:i' );
		} catch ( \Throwable ) {
			return $iso;
		}
	}

	/**
	 * Parse a Giggle date. Giggle delivers local wall-clock time without an
	 * offset, so it is interpreted in $timezone; an explicit offset in the
	 * input takes precedence. Returns null for empty or unparsable input.
	 */
	public static function parse( string $iso, DateTimeZone $timezone ): ?DateTimeImmutable {
		if ( '' === trim( $iso ) ) {
			return null;
		}

		try {
			return new DateTimeImmutable( $iso, $timezone );
		} catch ( \Throwable ) {
			return null;
		}
	}

	/**
	 * Normalise a Giggle date for schema.org: truncate to the full minute and
	 * append the UTC offset. Giggle delivers local wall-clock time without an
	 * offset (e.g. "2026-10-22T20:00:25.374"), so it is interpreted in $timezone;
	 * an explicit offset in the input takes precedence.
	 */
	public static function toSchemaDate( string $iso, DateTimeZone $timezone ): string {
		try {
			$dt = new DateTimeImmutable( $iso, $timezone );

			return $dt->format( 'Y-m-d\TH:i:00P' );
		} catch ( \Throwable ) {
			return $iso;
		}
	}
}
