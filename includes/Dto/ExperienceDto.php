<?php

declare( strict_types=1 );

namespace AM\GiggleWp\Dto;

use AM\GiggleWp\Support\SafeUrl;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A single Giggle experience, already resolved to one preferred-language
 * translation. Built from the raw Giggle API JSON via fromApiItem().
 *
 * Pure PHP domain object — no WordPress function calls, so it stays
 * unit-testable without a running WordPress.
 */
final readonly class ExperienceDto {

	/**
	 * @param EventOccurrenceDto[] $events
	 */
	public function __construct(
		public string $title,
		public string $description,
		public string $imageUrl,
		public string $url,
		public string $location,
		public string $meetingPoint,
		public string $registrationDeadline,
		public ?int $minParticipants,
		public ?int $maxParticipants,
		public ?int $duration,
		public string $durationUnit,
		public array $events,
	) {
		// Both URLs end up in href/src attributes (server- and client-side), so
		// only absolute http(s) URLs are accepted — never javascript:/data: etc.
		if ( '' !== $imageUrl && SafeUrl::httpOrEmpty( $imageUrl ) !== $imageUrl ) {
			throw new \InvalidArgumentException( 'ExperienceDto::$imageUrl must be a normalised http(s) URL.' );
		}
		if ( '' !== $url && SafeUrl::httpOrEmpty( $url ) !== $url ) {
			throw new \InvalidArgumentException( 'ExperienceDto::$url must be a normalised http(s) URL.' );
		}
		foreach ( $events as $event ) {
			if ( ! $event instanceof EventOccurrenceDto ) {
				throw new \InvalidArgumentException( 'ExperienceDto::$events must only contain EventOccurrenceDto.' );
			}
		}
	}

	/**
	 * Map one raw item from the Giggle API `experience/list` response.
	 * Returns null when no title can be resolved for any translation,
	 * mirroring the previous template's skip-if-no-title behaviour.
	 *
	 * @param array<string, mixed> $raw
	 */
	#[\NoDiscard]
	public static function fromApiItem( array $raw, string $preferredLanguage ): ?self {
		$translations = is_array( $raw['translations'] ?? null ) ? $raw['translations'] : [];
		$translation  = self::pickTranslation( $translations, $preferredLanguage );
		$title        = (string) ( $translation['title'] ?? '' );

		if ( '' === $title ) {
			return null;
		}

		$raw_events = is_array( $raw['events'] ?? null ) ? $raw['events'] : [];
		$events     = array_values( array_map(
			static fn( array $event ): EventOccurrenceDto => new EventOccurrenceDto(
				(string) ( $event['startDate'] ?? '' ),
				(string) ( $event['endDate'] ?? '' )
			),
			array_filter( $raw_events, 'is_array' )
		) );

		return new self(
			title: $title,
			description: (string) ( $translation['description'] ?? '' ),
			imageUrl: SafeUrl::httpOrEmpty( (string) ( $raw['imageUrl'] ?? '' ) ),
			url: SafeUrl::httpOrEmpty( (string) ( $raw['url'] ?? '' ) ),
			// The Giggle API delivers the resolved place as `googleAddress`
			// (e.g. "Mals, Autonome Provinz Bozen - Südtirol, Italien").
			location: trim( (string) ( $raw['googleAddress'] ?? $raw['location'] ?? '' ) ),
			meetingPoint: trim( (string) ( $translation['location'] ?? $translation['meetingPoint'] ?? $raw['meetingPoint'] ?? '' ) ),
			registrationDeadline: (string) ( $raw['registrationDeadline'] ?? '' ),
			minParticipants: self::toNullableInt( $raw['minParticipants'] ?? null ),
			maxParticipants: self::toNullableInt( $raw['maxParticipants'] ?? null ),
			duration: self::toNullableInt( $raw['duration'] ?? null ),
			durationUnit: (string) ( $raw['durationUnit'] ?? 'min' ),
			events: $events,
		);
	}

	/**
	 * Cast an API value to int, or null when it is missing, non-numeric or
	 * outside the int range. PHP 8.5 warns on (int) casts of floats that are
	 * not representable as int (NAN, INF, > PHP_INT_MAX).
	 */
	private static function toNullableInt( mixed $value ): ?int {
		if ( ! is_numeric( $value ) ) {
			return null;
		}

		$number = (float) $value;

		if ( ! is_finite( $number ) || $number >= PHP_INT_MAX || $number < PHP_INT_MIN ) {
			return null;
		}

		return (int) $value;
	}

	/**
	 * @param array<int, mixed> $translations
	 * @return array<string, mixed>
	 */
	private static function pickTranslation( array $translations, string $preferred ): array {
		if ( [] === $translations ) {
			return [];
		}

		if ( '' !== $preferred ) {
			foreach ( $translations as $translation ) {
				if ( is_array( $translation ) && ( $translation['language'] ?? null ) === $preferred ) {
					return $translation;
				}
			}
		}

		$first = $translations[ array_key_first( $translations ) ];

		return is_array( $first ) ? $first : [];
	}
}
