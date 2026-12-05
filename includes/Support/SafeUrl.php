<?php

declare( strict_types=1 );

namespace AM\GiggleWp\Support;

use Uri\WhatWg\Url;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validates URLs delivered by the (untrusted) Giggle API.
 * Pure PHP — no WordPress calls.
 */
final class SafeUrl {

	private const ALLOWED_SCHEMES = [ 'https', 'http' ];

	/**
	 * Return the normalised URL when it is an absolute http(s) URL with a host,
	 * otherwise an empty string. Blocks javascript:, data:, vbscript: etc.
	 */
	#[\NoDiscard]
	public static function httpOrEmpty( string $raw ): string {
		$raw = trim( $raw );

		if ( '' === $raw ) {
			return '';
		}

		try {
			$url = Url::parse( $raw );
		} catch ( \Throwable ) {
			return '';
		}

		if ( null === $url
			|| ! in_array( $url->getScheme(), self::ALLOWED_SCHEMES, true )
			|| '' === (string) $url->getAsciiHost()
		) {
			return '';
		}

		return $url->toAsciiString();
	}
}
