( function () {

	/* ------------------------------------------------------------------
	   Helpers
	------------------------------------------------------------------ */

	function fmtDate( iso ) {
		if ( ! iso ) return '';
		var d = new Date( iso );
		if ( isNaN( d.getTime() ) ) return iso;
		return d.toLocaleDateString(
			document.documentElement.lang || undefined,
			{ day: '2-digit', month: '2-digit', year: 'numeric' }
		);
	}

	/* Defence in depth: only http(s) URLs may reach href/src. */
	function safeUrl( url ) {
		if ( ! url ) return '';
		try {
			var u = new URL( url, window.location.href );
			return ( u.protocol === 'https:' || u.protocol === 'http:' ) ? u.href : '';
		} catch ( e ) {
			return '';
		}
	}

	/* ------------------------------------------------------------------
	   Detail modal
	------------------------------------------------------------------ */

	var modal    = document.getElementById( 'giggle-modal' );
	var closeBtn = document.getElementById( 'giggle-modal-close' );

	if ( modal && closeBtn ) {

		function openModal( data ) {
			var i18n = window.GiggleI18n || {};

			/* Image */
			var imgWrap = document.getElementById( 'giggle-modal-image-wrap' );
			var img     = document.getElementById( 'giggle-modal-image' );
			var imageUrl = safeUrl( data.imageUrl );
			if ( imageUrl ) {
				img.src = imageUrl;
				img.alt = data.title;
				imgWrap.hidden = false;
			} else {
				imgWrap.hidden = true;
			}

			/* Title */
			document.getElementById( 'giggle-modal-title' ).textContent = data.title;

			/* Dates */
			var datesEl = document.getElementById( 'giggle-modal-dates' );
			datesEl.innerHTML = '';
			if ( data.events && data.events.length ) {
				data.events.forEach( function ( ev ) {
					var span  = document.createElement( 'span' );
					span.className = 'giggle-modal__date';
					var start = fmtDate( ev.startDate );
					var end   = fmtDate( ev.endDate );
					span.textContent = ( end && end !== start ) ? start + ' – ' + end : start;
					datesEl.appendChild( span );
				} );
			}

			/* Meta grid */
			var metaEl = document.getElementById( 'giggle-modal-meta' );
			metaEl.innerHTML = '';

			var groupSize = '';
			if ( data.minParticipants && data.maxParticipants ) {
				groupSize = data.minParticipants + ' – ' + data.maxParticipants + ' ' + ( i18n.persons || 'Personen' );
			} else if ( data.maxParticipants ) {
				groupSize = ( i18n.upTo || 'bis' ) + ' ' + data.maxParticipants + ' ' + ( i18n.persons || 'Personen' );
			} else if ( data.minParticipants ) {
				groupSize = ( i18n.from || 'ab' ) + ' ' + data.minParticipants + ' ' + ( i18n.persons || 'Personen' );
			}

			var durationStr = '';
			if ( data.duration ) {
				durationStr = data.duration + '\u202f' + ( data.durationUnit === 'h' ? ( i18n.hours || 'Std.' ) : ( i18n.minutes || 'Min.' ) );
			}

			[
				[ i18n.location             || 'Ort',            data.location ],
				[ i18n.meetingPoint         || 'Treffpunkt',     data.meetingPoint ],
				[ i18n.registrationDeadline || 'Anmeldeschluss', data.registrationDeadline ? fmtDate( data.registrationDeadline ) : '' ],
				[ i18n.groupSize            || 'Gruppengröße',   groupSize ],
				[ i18n.duration             || 'Dauer',          durationStr ],
			].forEach( function ( row ) {
				if ( ! row[1] ) return;
				var dt = document.createElement( 'dt' );
				dt.className = 'giggle-modal__meta-label';
				dt.textContent = row[0];
				var dd = document.createElement( 'dd' );
				dd.className = 'giggle-modal__meta-value';
				dd.textContent = row[1];
				metaEl.appendChild( dt );
				metaEl.appendChild( dd );
			} );

			metaEl.hidden = ! metaEl.hasChildNodes();

			/* Description — sanitized server-side via wp_kses before encoding */
			document.getElementById( 'giggle-modal-description' ).innerHTML = data.description || '';

			/* CTA */
			var cta    = document.getElementById( 'giggle-modal-cta' );
			var ctaUrl = safeUrl( data.url );
			cta.hidden = ! ctaUrl;
			if ( ctaUrl ) {
				cta.href = ctaUrl;
			} else {
				cta.removeAttribute( 'href' );
			}

			modal.showModal();
			document.documentElement.style.overflow = 'hidden';
		}

		function closeModal() {
			modal.close();
		}

		modal.addEventListener( 'close', function () {
			document.documentElement.style.overflow = '';
			/* Defer src clear so close animation can finish */
			setTimeout( function () {
				document.getElementById( 'giggle-modal-image' ).src = '';
				document.getElementById( 'giggle-modal-description' ).textContent = '';
			}, 300 );
		} );

		/* Card clicks */
		document.addEventListener( 'click', function ( e ) {
			var card = e.target.closest( '[data-giggle-item]' );
			if ( ! card ) return;
			e.preventDefault();
			try {
				openModal( JSON.parse( card.dataset.giggleItem ) );
			} catch ( err ) {
				/* Malformed JSON — fall back to opening the link */
				var fallback = safeUrl( card.getAttribute( 'href' ) );
				if ( fallback ) window.open( fallback, '_blank', 'noopener,noreferrer' );
			}
		} );

		/* Close button */
		closeBtn.addEventListener( 'click', closeModal );

		/* Backdrop click (clicking the <dialog> element itself, outside the inner panel) */
		modal.addEventListener( 'click', function ( e ) {
			if ( e.target === modal ) closeModal();
		} );
	}

	/* ------------------------------------------------------------------
	   Carousel arrows + dots — supports multiple carousels per page.
	   Dots follow the am-hotelfolio-core native carousel: one dot per
	   reachable scroll stop, pill-shaped active dot, a sliding window of
	   5 (mobile) / 7 (desktop) dots with shrinking edge dots.
	------------------------------------------------------------------ */

	document.querySelectorAll( '.giggle-events__list' ).forEach( function ( track ) {
		var section = track.closest( '.giggle-events' );
		if ( ! section ) return;

		var prevBtn = section.querySelector( '.giggle-events__arrow--prev' );
		var nextBtn = section.querySelector( '.giggle-events__arrow--next' );
		if ( ! prevBtn || ! nextBtn ) return;

		var edgeNextBtn = section.querySelector( '.giggle-events__edge-next' );
		var dotsEl      = section.querySelector( '.giggle-events__dots' );
		var dotsTrackEl = dotsEl ? dotsEl.querySelector( '.giggle-events__dots-track' ) : null;
		var stops       = [];
		var lastActive  = -1;

		function isMobile() {
			return window.innerWidth < 768;
		}

		function scrollAmount() {
			var item = track.querySelector( '.giggle-events__item' );
			if ( ! item ) return track.clientWidth * 0.8;
			var gap       = parseFloat( getComputedStyle( track ).gap ) || 20;
			var slideStep = window.innerWidth >= 1024 ? 3 : 1;
			return ( item.offsetWidth + gap ) * slideStep;
		}

		function updateButtons() {
			var atStart = track.scrollLeft <= 1;
			var atEnd   = track.scrollLeft + track.clientWidth >= track.scrollWidth - 1;
			prevBtn.classList.toggle( 'is-disabled', atStart );
			prevBtn.disabled = atStart;
			nextBtn.classList.toggle( 'is-disabled', atEnd );
			nextBtn.disabled = atEnd;
			if ( edgeNextBtn ) {
				edgeNextBtn.classList.toggle( 'is-disabled', atEnd );
				edgeNextBtn.disabled = atEnd;
			}
		}

		/* Scroll positions that can actually be reached, one per item. */
		function calculateStops() {
			var items = track.querySelectorAll( '.giggle-events__item' );
			if ( items.length <= 1 ) return [];

			var maxScroll = Math.max( 0, track.scrollWidth - track.clientWidth );
			if ( maxScroll <= 5 ) return [];

			var base   = items[ 0 ].offsetLeft;
			var result = [];

			for ( var i = 0; i < items.length; i++ ) {
				var left = items[ i ].offsetLeft - base;
				if ( left <= maxScroll + 2 ) {
					result.push( Math.min( left, maxScroll ) );
				}
			}

			if ( result.length && maxScroll - result[ result.length - 1 ] > 15 ) {
				result.push( maxScroll );
			}

			return result;
		}

		function closestStop() {
			var closest = 0;
			var minDiff = Infinity;
			for ( var i = 0; i < stops.length; i++ ) {
				var diff = Math.abs( track.scrollLeft - stops[ i ] );
				if ( diff < minDiff ) {
					minDiff = diff;
					closest = i;
				}
			}
			return closest;
		}

		function updateDots( force ) {
			if ( ! dotsTrackEl || ! stops.length ) return;

			var active = closestStop();
			if ( ! force && active === lastActive ) return;
			lastActive = active;

			var dots       = dotsTrackEl.children;
			var total      = dots.length;
			var maxVisible = isMobile() ? 5 : 7;
			var i;

			if ( total <= maxVisible ) {
				for ( i = 0; i < total; i++ ) {
					dots[ i ].classList.toggle( 'is-active', i === active );
					dots[ i ].classList.remove( 'is-scale-sm', 'is-scale-xs', 'is-scale-hidden' );
				}
				dotsTrackEl.style.transform = 'translateX(0)';
				return;
			}

			var start = Math.min( Math.max( 0, active - Math.floor( maxVisible / 2 ) ), total - maxVisible );
			var end   = start + maxVisible - 1;

			for ( i = 0; i < total; i++ ) {
				var dot = dots[ i ];
				dot.classList.toggle( 'is-active', i === active );
				dot.classList.remove( 'is-scale-sm', 'is-scale-xs', 'is-scale-hidden' );

				if ( i === active ) continue;

				if ( i < start || i > end ) {
					dot.classList.add( 'is-scale-hidden' );
				} else if ( ( i === start && start > 0 ) || ( i === end && end < total - 1 ) ) {
					dot.classList.add( 'is-scale-xs' );
				} else if ( ( i === start + 1 && start > 0 ) || ( i === end - 1 && end < total - 1 ) ) {
					dot.classList.add( 'is-scale-sm' );
				}
			}

			/* Distance between two dots, measured instead of hard-coded. */
			var step = total > 1 ? dots[ 1 ].offsetLeft - dots[ 0 ].offsetLeft : 20;
			dotsTrackEl.style.transform = 'translateX(' + ( -Math.round( start * step ) ) + 'px)';
		}

		function buildDots() {
			if ( ! dotsEl || ! dotsTrackEl ) return;

			stops = calculateStops();
			dotsTrackEl.textContent = '';

			if ( stops.length <= 1 ) {
				dotsEl.hidden = true;
				return;
			}

			stops.forEach( function ( left ) {
				var dot = document.createElement( 'span' );
				dot.className = 'giggle-events__dot';
				dot.addEventListener( 'click', function ( e ) {
					e.preventDefault();
					e.stopPropagation();
					track.scrollTo( { left: left, behavior: 'smooth' } );
				} );
				dotsTrackEl.appendChild( dot );
			} );

			dotsEl.hidden = false;
			lastActive    = -1;
			updateDots( true );
		}

		prevBtn.addEventListener( 'click', function () {
			track.scrollBy( { left: -scrollAmount(), behavior: 'smooth' } );
		} );

		function scrollNext() {
			track.scrollBy( { left: scrollAmount(), behavior: 'smooth' } );
		}

		nextBtn.addEventListener( 'click', scrollNext );
		if ( edgeNextBtn ) {
			edgeNextBtn.addEventListener( 'click', scrollNext );
		}

		/* rAF-throttled scroll handler (no layout thrashing). */
		var ticking = false;
		track.addEventListener( 'scroll', function () {
			if ( ticking ) return;
			ticking = true;
			requestAnimationFrame( function () {
				updateButtons();
				updateDots( false );
				ticking = false;
			} );
		}, { passive: true } );

		/* Rebuild stops when the carousel width changes (breakpoints, rotation). */
		if ( dotsEl && 'ResizeObserver' in window ) {
			var resizeTimer = null;
			var lastWidth   = track.clientWidth;
			new ResizeObserver( function () {
				if ( track.clientWidth === lastWidth ) return;
				lastWidth = track.clientWidth;
				clearTimeout( resizeTimer );
				resizeTimer = setTimeout( function () {
					buildDots();
					updateButtons();
				}, 80 );
			} ).observe( track );
		}

		requestAnimationFrame( function () {
			updateButtons();
			buildDots();
		} );
	} );

} )();
