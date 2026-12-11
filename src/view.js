/**
 * Front-end tracking: impressions, viewable impressions (IAB: 50% in view for
 * a continuous second) and clicks, batched and sent with sendBeacon so the page
 * is never slowed and it works behind full-page caching.
 *
 * Nothing personal leaves the browser: a random page-view id, the page's
 * context (already public), and the ad ids on the page.
 */
( function () {
	const cfg = window.ace_ads_view;
	if ( ! cfg || ! cfg.endpoint ) {
		return;
	}

	const pageview = ( Date.now().toString( 36 ) + Math.random().toString( 36 ).slice( 2, 12 ) ).slice( 0, 24 );
	const seen = new Set();
	let queue = [];
	let timer = null;

	const base = () => ( {
		pv: pageview,
		post_id: cfg.post_id || 0,
		view: cfg.view || '',
		post_type: cfg.post_type || '',
		term: cfg.term || '',
		ref: document.referrer || '',
		li: document.body.classList.contains( 'logged-in' ) ? 1 : 0,
		wd: navigator.webdriver ? 1 : 0,
	} );

	function flush() {
		timer = null;
		if ( ! queue.length ) {
			return;
		}
		// The endpoint takes up to 50 events per request; send the rest in further batches.
		while ( queue.length ) {
			const payload = JSON.stringify( { ...base(), events: queue.splice( 0, 50 ) } );
			try {
				if ( ! ( navigator.sendBeacon && navigator.sendBeacon( cfg.endpoint, new Blob( [ payload ], { type: 'application/json' } ) ) ) ) {
					fetch( cfg.endpoint, { method: 'POST', body: payload, headers: { 'Content-Type': 'application/json' }, keepalive: true, credentials: 'omit' } );
				}
			} catch ( e ) {}
		}
	}

	function push( event, ad, immediate, link ) {
		const key = `${ event }:${ ad.dataset.aceAd }:${ ad.dataset.aceSlot }`;
		if ( event === 'impression' || event === 'viewable' ) { // Once per page view; clicks and choices every time.
			if ( seen.has( key ) ) {
				return;
			}
			seen.add( key );
		}
		queue.push( { e: event, ad: parseInt( ad.dataset.aceAd, 10 ), slot: ad.dataset.aceSlot || '', rule: ad.dataset.aceRule ?? '', link: link || '' } );
		document.dispatchEvent( new CustomEvent( 'ace_ads_event', { detail: { event, adId: ad.dataset.aceAd, slot: ad.dataset.aceSlot, link: link || '' } } ) );
		if ( immediate ) {
			flush();
		} else if ( ! timer ) {
			timer = setTimeout( flush, 1500 );
		}
	}

	// Viewability: >= 50% visible for 1 continuous second.
	const timers = new WeakMap();
	const observer = 'IntersectionObserver' in window ? new IntersectionObserver( ( entries ) => {
		entries.forEach( ( entry ) => {
			const ad = entry.target;
			if ( entry.isIntersecting && entry.intersectionRatio >= 0.5 ) {
				if ( ! timers.has( ad ) ) {
					timers.set( ad, setTimeout( () => {
						push( 'viewable', ad, false );
						observer.unobserve( ad );
					}, 1000 ) );
				}
			} else if ( timers.has( ad ) ) {
				clearTimeout( timers.get( ad ) );
				timers.delete( ad );
			}
		} );
	}, { threshold: [ 0, 0.5, 1 ] } ) : null;

	// Ads rendered hidden (the slim half of a collapsible ad) count an impression when they are
	// shown, wherever they are on the page, like an ad that was shown from the start.
	const revealer = 'ResizeObserver' in window ? new ResizeObserver( ( entries ) => {
		entries.forEach( ( entry ) => {
			if ( isShown( entry.target ) ) {
				revealer.unobserve( entry.target );
				push( 'impression', entry.target, false );
			}
		} );
	} ) : null;

	function isShown( el ) {
		return !! ( el.offsetWidth || el.offsetHeight || el.getClientRects().length );
	}

	function track( ad ) {
		if ( ad.dataset.aceTracked ) {
			return;
		}
		ad.dataset.aceTracked = '1';
		if ( cfg.impressions ) {
			// An ad that is rendered but hidden (e.g. the slim half of a collapsible ad) only
			// counts once it is shown; the observer below records it then.
			if ( isShown( ad ) || ! revealer ) {
				push( 'impression', ad, false );
			} else {
				revealer.observe( ad ); // Counted the moment it gets a size, on screen or not.
			}
			if ( observer ) {
				observer.observe( ad );
			}
		}
	}

	function scan( root ) {
		const el = root || document;
		if ( el.matches && el.matches( '.ace-ad[data-ace-ad]' ) ) {
			track( el );
		}
		el.querySelectorAll( '.ace-ad[data-ace-ad]' ).forEach( track );
	}

	// Google: the page's own tag (gtag) and dataLayer, so GA4 or GTM pick the event up under the
	// site's consent settings. Nothing is sent where the page has neither.
	const google = ( name, ad, extra ) => {
		if ( ! cfg.ga || ! ad ) {
			return;
		}
		const params = { ad_id: ad.dataset.aceAd || '', ad_slot: ad.dataset.aceSlot || '', page_type: cfg.view || '', ...( extra || {} ) };
		try {
			if ( typeof window.gtag === 'function' ) {
				window.gtag( 'event', name, params );
			} else if ( Array.isArray( window.dataLayer ) ) {
				window.dataLayer.push( { event: name, ...params } );
			}
		} catch ( e ) {}
	};

	if ( cfg.clicks ) {
		// Visitor choices: the collapse button and the snow switch, read after their own handlers
		// have run, so the recorded state is the one the visitor chose.
		const onChoice = ( event ) => {
			const button = event.target.closest && event.target.closest( '.ace-ad-collapsible__toggle, .ace-ad-snow-toggle' );
			if ( ! button ) {
				return;
			}
			const holder = button.closest( '.ace-ad-collapsible' ) || button.closest( '[data-ace-ad]' );
			const ad = holder && ( holder.matches( '[data-ace-ad]' ) ? holder : holder.querySelector( '[data-ace-ad]' ) );
			if ( ! ad ) {
				return;
			}
			setTimeout( () => {
				const snow = button.classList.contains( 'ace-ad-snow-toggle' );
				const name = snow
					? ( button.getAttribute( 'aria-pressed' ) === 'true' ? 'snow_off' : 'snow_on' )
					: ( button.getAttribute( 'aria-expanded' ) === 'false' ? 'collapse' : 'expand' );
				push( name, ad, true );
				google( 'ad_' + name, ad );
			}, 0 );
		};
		document.addEventListener( 'click', onChoice, { passive: true } );

		// Any link inside an ad counts: the whole-ad link and links inside its blocks (buttons,
		// linked images, text links). Left click, keyboard and modifier clicks fire 'click';
		// a middle click (open in new tab) only fires 'auxclick'.
		const onClick = ( event ) => {
			if ( event.type === 'auxclick' && event.button !== 1 ) {
				return;
			}
			const link = event.target.closest && event.target.closest( '.ace-ad a[href]' );
			const ad = link && link.closest( '[data-ace-ad]' );
			if ( ad ) {
				push( 'click', ad, true, link.href );
				google( 'ad_click', ad, { link_url: link.href, link_domain: link.hostname } );
			}
		};
		document.addEventListener( 'click', onClick, { passive: true, capture: true } );
		document.addEventListener( 'auxclick', onClick, { passive: true, capture: true } );
	}

	// Ads injected after load (infinite scroll, lazy blocks) are picked up too.
	if ( 'MutationObserver' in window ) {
		new MutationObserver( ( mutations ) => {
			mutations.forEach( ( m ) => m.addedNodes.forEach( ( n ) => {
				if ( n.nodeType === 1 ) {
					scan( n );
				}
			} ) );
		} ).observe( document.documentElement, { childList: true, subtree: true } );
	}

	document.addEventListener( 'visibilitychange', () => {
		if ( document.visibilityState === 'hidden' ) {
			flush();
		}
	} );
	window.addEventListener( 'pagehide', flush );

	scan();
} )();
