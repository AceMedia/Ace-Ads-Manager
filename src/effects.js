/**
 * Ad effects: falling snow (behind the page and inside top ads, optionally settling along the
 * bottom of the ad) and the "no snow" switch.
 *
 * Snow is decorative: canvases are aria-hidden, never take clicks, pause when off screen or in a
 * background tab, and stay still for anyone who prefers reduced motion. Flakes only leave by
 * falling out of view; they never fade out mid-air.
 */
( function () {
	const cfg = window.ace_ads_effects || {};
	const doc = document.documentElement;
	const reduced = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	const DPR = Math.min( window.devicePixelRatio || 1, 1.5 );
	const fields = [];
	let wind = 0; // Horizontal gust from scrolling, decays to nothing.
	let lift = 0; // Vertical push from scrolling (pixels this frame).
	let lastY = window.scrollY;
	let raf = 0;

	const snowOff = () => doc.classList.contains( 'ace-ads-no-snow' );

	function rand( a, b ) {
		return a + Math.random() * ( b - a );
	}

	function flake( w, h, anywhere ) {
		const r = rand( 0.8, 2.8 );
		return {
			x: rand( 0, w ),
			y: anywhere ? rand( 0, h ) : rand( -h * 0.2, -4 ),
			r,
			vy: rand( 0.25, 0.9 ) * ( 0.6 + r / 3 ), // Bigger flakes fall a little faster.
			sway: rand( 0.4, 1.4 ),
			phase: rand( 0, Math.PI * 2 ),
			depth: r / 2.8, // Nearer (bigger) flakes react more to scrolling.
			a: rand( 0.55, 0.95 ),
		};
	}

	function Field( host, opts ) {
		const canvas = document.createElement( 'canvas' );
		canvas.className = 'ace-ads-snow-canvas';
		canvas.setAttribute( 'aria-hidden', 'true' );
		host.appendChild( canvas );
		const ctx = canvas.getContext( '2d' );
		const f = { host, canvas, ctx, opts, flakes: [], heap: [], w: 0, h: 0, visible: true };

		f.resize = () => {
			const box = host.getBoundingClientRect();
			f.w = Math.max( 1, Math.round( box.width ) );
			f.h = Math.max( 1, Math.round( box.height ) );
			canvas.width = Math.round( f.w * DPR );
			canvas.height = Math.round( f.h * DPR );
			ctx.setTransform( DPR, 0, 0, DPR, 0, 0 );
			const want = Math.min( opts.max, Math.round( ( f.w * f.h ) / opts.per ) );
			while ( f.flakes.length < want ) {
				f.flakes.push( flake( f.w, f.h, true ) );
			}
			f.flakes.length = want;
			f.heap = new Array( Math.ceil( f.w / 4 ) + 1 ).fill( 0 ).map( ( v, i ) => f.heap[ i ] || 0 );
		};

		f.step = ( t ) => {
			const { w, h } = f;
			const cap = opts.settle ? Math.min( 16, h * 0.12 ) : 0;
			for ( const p of f.flakes ) {
				p.phase += 0.012 * p.sway;
				p.x += Math.sin( p.phase ) * 0.35 * p.sway + wind * p.depth;
				p.y += p.vy - lift * p.depth * opts.scroll;
				if ( p.x < -6 ) {
					p.x += w + 12;
				} else if ( p.x > w + 6 ) {
					p.x -= w + 12;
				}
				if ( p.y < -h * 0.3 ) {
					p.y += h * 1.3; // Pushed up out of view by a fast scroll: come back from below.
				}
				const col = Math.max( 0, Math.min( f.heap.length - 1, Math.round( p.x / 4 ) ) );
				const floor = h - ( opts.settle ? f.heap[ col ] : -8 );
				if ( p.y + p.r >= floor ) {
					if ( opts.settle && f.heap[ col ] < cap ) {
						// Settle: build the drift, spread a little to the neighbours.
						f.heap[ col ] += p.r * 0.55;
						if ( col > 0 ) {
							f.heap[ col - 1 ] += p.r * 0.25;
						}
						if ( col < f.heap.length - 1 ) {
							f.heap[ col + 1 ] += p.r * 0.25;
						}
					}
					Object.assign( p, flake( w, h, false ) );
				}
			}
			if ( opts.settle ) {
				// Melt slowly so the drift breathes instead of growing for ever.
				for ( let i = 0; i < f.heap.length; i++ ) {
					f.heap[ i ] = Math.max( 0, Math.min( cap, f.heap[ i ] - 0.004 ) );
				}
			}
			f.draw( t );
		};

		f.draw = () => {
			const { w, h } = f;
			ctx.clearRect( 0, 0, w, h );
			ctx.fillStyle = '#fff';
			for ( const p of f.flakes ) {
				ctx.globalAlpha = p.a;
				ctx.beginPath();
				ctx.arc( p.x, p.y, p.r, 0, Math.PI * 2 );
				ctx.fill();
			}
			if ( opts.settle ) {
				ctx.globalAlpha = 0.95;
				ctx.shadowColor = 'rgba(0,0,0,.25)';
				ctx.shadowBlur = 4;
				ctx.beginPath();
				ctx.moveTo( 0, h );
				for ( let i = 0; i < f.heap.length; i++ ) {
					const prev = f.heap[ i - 1 ] ?? f.heap[ i ];
					const next = f.heap[ i + 1 ] ?? f.heap[ i ];
					ctx.lineTo( i * 4, h - ( prev + f.heap[ i ] * 2 + next ) / 4 );
				}
				ctx.lineTo( w, h );
				ctx.closePath();
				ctx.fill();
				ctx.shadowBlur = 0;
			}
			ctx.globalAlpha = 1;
		};

		f.resize();
		if ( 'ResizeObserver' in window ) {
			new window.ResizeObserver( () => f.resize() ).observe( host );
		}
		if ( 'IntersectionObserver' in window ) {
			new window.IntersectionObserver( ( es ) => {
				f.visible = es[ 0 ].isIntersecting;
				start();
			} ).observe( host );
		}
		if ( reduced ) {
			f.draw(); // A still scatter.
		}
		fields.push( f );
		return f;
	}

	function frame( t ) {
		raf = 0;
		if ( document.hidden || snowOff() ) {
			return;
		}
		const y = window.scrollY;
		const dy = y - lastY;
		lastY = y;
		// Scrolling down moves the page up past fixed snow: flakes ride up a touch and a gust blows
		// against the direction of travel; both settle back within a second.
		lift = Math.max( -40, Math.min( 40, dy ) );
		wind = wind * 0.94 + Math.max( -3, Math.min( 3, -dy * 0.03 ) ) * 0.06 * 10;
		let any = false;
		for ( const f of fields ) {
			if ( f.visible ) {
				f.step( t );
				any = true;
			}
		}
		if ( any ) {
			raf = window.requestAnimationFrame( frame );
		}
	}

	function start() {
		if ( ! reduced && ! raf && ! snowOff() && ! document.hidden ) {
			lastY = window.scrollY;
			raf = window.requestAnimationFrame( frame );
		}
	}

	function clearAll() {
		fields.forEach( ( f ) => f.ctx.clearRect( 0, 0, f.w, f.h ) );
	}

	function initSnow() {
		if ( ! cfg.snow ) {
			return;
		}
		const page = document.querySelector( '.ace-ads-snow' );
		if ( page ) {
			Field( page, { max: 160, per: 9000, settle: false, scroll: 0.35 } );
		}
		const slots = cfg.bannerSlots || [];
		document.querySelectorAll( '.ace-ad--image-creative' ).forEach( ( ad ) => {
			if ( slots.includes( ad.getAttribute( 'data-ace-slot' ) ) && ! ad.closest( '.ace-ads-strip' ) ) {
				const host = ad.querySelector( '.ace-ad__creative' ) || ad;
				Field( host, { max: 90, per: 5000, settle: !! cfg.settle, scroll: 0.15 } );
			}
		} );
		document.addEventListener( 'visibilitychange', start );
		start();
	}

	// "No snow" switch: remembered, applies everywhere on the page at once.
	document.addEventListener( 'click', ( event ) => {
		const button = event.target.closest( '.ace-ad-snow-toggle' );
		if ( ! button ) {
			return;
		}
		const off = ! snowOff();
		doc.classList.toggle( 'ace-ads-no-snow', off );
		document.querySelectorAll( '.ace-ad-snow-toggle' ).forEach( ( b ) => {
			b.setAttribute( 'aria-pressed', off ? 'true' : 'false' );
			b.setAttribute( 'aria-label', b.getAttribute( off ? 'data-label-on' : 'data-label-off' ) );
		} );
		try {
			window.localStorage.setItem( 'ace_ads_no_snow', off ? '1' : '0' );
		} catch ( e ) {}
		if ( off ) {
			clearAll();
		} else {
			start();
		}
	} );

	if ( snowOff() ) {
		document.querySelectorAll( '.ace-ad-snow-toggle' ).forEach( ( b ) => {
			b.setAttribute( 'aria-pressed', 'true' );
			b.setAttribute( 'aria-label', b.getAttribute( 'data-label-on' ) );
		} );
	}
	initSnow();
} )();
