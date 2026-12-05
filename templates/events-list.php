<?php
/**
 * Frontend template: Giggle Events list.
 *
 * Variables available (injected by Block::render()):
 *
 * @var ExperienceDto[] $experiences  Experience DTOs, already resolved to $language.
 * @var string          $block_title  Optional section heading from the block attribute.
 * @var string          $layout       'carousel' or 'grid'.
 * @var string          $design       'classic' or 'fullimage'.
 */

declare( strict_types=1 );

use AM\GiggleWp\Dto\ExperienceDto;
use AM\GiggleWp\Support\DateFormatter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// -------------------------------------------------------------------------
// Collect schema.org JSON-LD objects for output in <head> (or inline).
// -------------------------------------------------------------------------

$jsonld_items  = [];
$site_timezone = wp_timezone();

foreach ( $experiences as $experience ) {
	if ( [] !== $experience->events ) {
		// Google requires `location` (with an address) and `startDate` for a
		// valid Event. The address comes from the API's `googleAddress` only;
		// the free-text meeting point ("Rezeption", "Hotellobby") is no address
		// and is used solely as the Place name. Experiences without an address
		// get no markup at all rather than invalid Event markup or a misleading
		// Product.
		if ( '' === $experience->location ) {
			continue;
		}

		$place = [
			'@type'   => 'Place',
			'name'    => '' !== $experience->meetingPoint ? $experience->meetingPoint : $experience->location,
			'address' => $experience->location,
		];

		foreach ( $experience->events as $event ) {
			if ( '' === $event->startDate ) {
				continue;
			}

			$ld = [
				'@context'            => 'https://schema.org',
				'@type'               => 'Event',
				'name'                => $experience->title,
				'description'         => wp_strip_all_tags( $experience->description ),
				'url'                 => $experience->url,
				'startDate'           => DateFormatter::toSchemaDate( $event->startDate, $site_timezone ),
				'eventStatus'         => 'https://schema.org/EventScheduled',
				'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
				'location'            => $place,
			];

			if ( '' !== $event->endDate ) {
				$ld['endDate'] = DateFormatter::toSchemaDate( $event->endDate, $site_timezone );
			}
			if ( '' !== $experience->imageUrl ) {
				$ld['image'] = $experience->imageUrl;
			}
			$ld['organizer'] = [
				'@type' => 'Organization',
				'name'  => 'Giggle.tips',
				'url'   => 'https://giggle.tips',
			];

			$jsonld_items[] = $ld;
		}
	} else {
		// No scheduled events — output as schema.org/Product (service/experience).
		$ld = [
			'@context'    => 'https://schema.org',
			'@type'       => 'Product',
			'name'        => $experience->title,
			'description' => wp_strip_all_tags( $experience->description ),
			'url'         => $experience->url,
			'offers'      => [
				'@type'         => 'Offer',
				'price'         => 0,
				'priceCurrency' => 'EUR',
			],
		];
		if ( '' !== $experience->imageUrl ) {
			$ld['image'] = $experience->imageUrl;
		}
		$jsonld_items[] = $ld;
	}
}
?>

<?php if ( [] !== $jsonld_items ) : ?>
<script type="application/ld+json">
<?php
// JSON_HEX_TAG encodes < and > as \u003C / \u003E, so API-supplied strings
// (e.g. a title containing "</script>") cannot break out of the script block.
echo wp_json_encode( $jsonld_items, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );
?>
</script>
<?php endif; ?>

<?php
// Date badge / time line of the "fullimage" design, formatted with the
// site's locale (weekday/month names) and the site's time format.
/* translators: PHP date format of the date badge on full-image cards, e.g. "Thu, Dec 10". See https://www.php.net/manual/datetime.format.php */
$badge_format = _x( 'D, M j', 'full-image card date badge', 'giggle-wp' );
$time_format  = (string) get_option( 'time_format', 'H:i' );
?>
<section class="giggle-events giggle-events--<?php echo esc_attr( $layout ); ?> giggle-events--design-<?php echo esc_attr( $design ); ?> wp-block-giggle-wp-events">

	<?php if ( $block_title ) : ?>
	<h2 class="giggle-events__title"><?php echo esc_html( $block_title ); ?></h2>
	<?php endif; ?>

	<div class="giggle-events__viewport">

	<ul class="giggle-events__list">

		<?php foreach ( $experiences as $experience ) :
			$url       = esc_url( $experience->url );
			$image_url = esc_url( $experience->imageUrl );

			$item_data = wp_json_encode( [
				'title'                => $experience->title,
				'description'          => wp_kses( $experience->description, [
					'p'      => [],
					'br'     => [],
					'em'     => [],
					'strong' => [],
					'ul'     => [],
					'ol'     => [],
					'li'     => [],
					'a'      => [ 'href' => [], 'target' => [], 'rel' => [] ],
				] ),
				// Already restricted to http(s) by ExperienceDto; esc_url_raw() as late escaping.
				'imageUrl'             => esc_url_raw( $experience->imageUrl ),
				'url'                  => esc_url_raw( $experience->url ),
				// Meta fields
				'location'             => $experience->location,
				'meetingPoint'         => $experience->meetingPoint,
				'registrationDeadline' => $experience->registrationDeadline,
				'minParticipants'      => $experience->minParticipants,
				'maxParticipants'      => $experience->maxParticipants,
				'duration'             => $experience->duration,
				'durationUnit'         => $experience->durationUnit,
				// Dates
				'events'               => array_map(
					static fn( $event ) => $event->toArray(),
					$experience->events
				),
			] );

			if ( false === $item_data ) {
				$item_data = '{}';
			}

			$element = $url ? 'a' : 'div';

			$badge_text = '';
			$time_text  = '';
			if ( 'fullimage' === $design && isset( $experience->events[0] ) ) {
				$start_dt = DateFormatter::parse( $experience->events[0]->startDate, $site_timezone );
				$end_dt   = DateFormatter::parse( $experience->events[0]->endDate, $site_timezone );

				if ( null !== $start_dt ) {
					$badge_text = (string) wp_date( $badge_format, $start_dt->getTimestamp(), $site_timezone );
					$time_text  = (string) wp_date( $time_format, $start_dt->getTimestamp(), $site_timezone );

					// Show the end time only for same-day events.
					if ( null !== $end_dt
						&& $end_dt > $start_dt
						&& wp_date( 'Y-m-d', $end_dt->getTimestamp(), $site_timezone ) === wp_date( 'Y-m-d', $start_dt->getTimestamp(), $site_timezone )
					) {
						$time_text .= ' – ' . wp_date( $time_format, $end_dt->getTimestamp(), $site_timezone );
					}
				}
			}
		?>
		<li class="giggle-events__item">
			<<?php echo ( 'a' === $element ) ? 'a' : 'div'; ?> class="giggle-event"<?php if ( 'a' === $element ) : ?> href="<?php echo esc_url( $experience->url ); ?>" target="_blank" rel="noopener noreferrer"<?php endif; ?> data-giggle-item="<?php echo esc_attr( $item_data ); ?>" aria-label="<?php echo esc_attr( $experience->title ); ?>">

				<?php if ( $image_url ) : ?>
				<div class="giggle-event__image-wrap">
					<img
						class="giggle-event__image"
						src="<?php echo esc_url( $experience->imageUrl ); ?>"
						alt=""
						loading="lazy"
					/>
				</div>
				<?php endif; ?>

				<?php if ( 'fullimage' === $design ) : ?>
					<?php if ( '' !== $badge_text ) : ?>
					<span class="giggle-event__badge"><?php echo esc_html( $badge_text ); ?></span>
					<?php endif; ?>

				<div class="giggle-event__body">
					<h3 class="giggle-event__title"><?php echo esc_html( $experience->title ); ?></h3>
					<?php if ( '' !== $time_text ) : ?>
					<p class="giggle-event__time"><time datetime="<?php echo esc_attr( $experience->events[0]->startDate ); ?>"><?php echo esc_html( $time_text ); ?></time></p>
					<?php endif; ?>
				</div>
				<?php else : ?>
				<div class="giggle-event__body">
					<h3 class="giggle-event__title"><?php echo esc_html( $experience->title ); ?></h3>

					<?php
					$start = isset( $experience->events[0] ) ? $experience->events[0]->startDate : '';
					if ( $start ) :
					?>
					<p class="giggle-event__date">
						<time datetime="<?php echo esc_attr( $start ); ?>"><?php echo esc_html( DateFormatter::format( $start ) ); ?></time>
						<?php if ( count( $experience->events ) > 1 ) : ?>
						<span class="giggle-event__date-more">&hellip;</span>
						<?php endif; ?>
					</p>
					<?php endif; ?>
				</div>
				<?php endif; ?>

			</<?php echo ( 'a' === $element ) ? 'a' : 'div'; ?>>
		</li>
		<?php endforeach; ?>

	</ul><!-- .giggle-events__list -->

	<?php if ( 'carousel' === $layout ) : ?>
	<?php // Edge chevron over the peeking card; duplicate of the "next" arrow, so hidden from assistive tech. ?>
	<button class="giggle-events__edge-next is-disabled" type="button" tabindex="-1" aria-hidden="true" disabled>
		<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
			<polyline points="9 6 15 12 9 18"></polyline>
		</svg>
	</button>
	<?php endif; ?>

	</div><!-- .giggle-events__viewport -->

	<?php if ( 'carousel' === $layout ) : ?>
	<div class="giggle-events__arrows">
		<button class="giggle-events__arrow giggle-events__arrow--prev is-disabled" type="button" aria-label="<?php echo esc_attr( function_exists( 'pll__' ) ? pll__( 'Previous slide' ) : __( 'Previous slide', 'giggle-wp' ) ); ?>" disabled>
			<svg viewBox="0 0 40 20" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
				<path d="M40 10H1M1 10L10 1M1 10L10 19" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
			</svg>
		</button>
		<button class="giggle-events__arrow giggle-events__arrow--next" type="button" aria-label="<?php echo esc_attr( function_exists( 'pll__' ) ? pll__( 'Next slide' ) : __( 'Next slide', 'giggle-wp' ) ); ?>">
			<svg viewBox="0 0 40 20" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
				<path d="M0 10H39M39 10L30 1M39 10L30 19" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
			</svg>
		</button>
		<?php // Filled by giggle-modal.js (one dot per scroll stop); decorative, the arrows are the accessible navigation. ?>
		<div class="giggle-events__dots" aria-hidden="true" hidden>
			<div class="giggle-events__dots-track"></div>
		</div>
	</div>
	<?php endif; ?>

</section><!-- .giggle-events -->
