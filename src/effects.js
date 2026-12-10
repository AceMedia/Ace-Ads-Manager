/**
 * Ad effects: falling snow (behind the page and inside top ads, optionally settling along the
 * bottom of the ad) and the "no snow" switch.
 *
 * Snow is decorative: canvases are aria-hidden, never take clicks, pause when off screen or in a
 * background tab, and stay still for anyone who prefers reduced motion. Flakes only leave by
 * falling out of view (or by landing on a drift); they never fade out mid-air.
 *
 * Flakes sit in three depth layers (far, mid, near) drawn from soft sprites rendered once, so the
 * snow reads as depth rather than a flat sheet of dots.
 */
( function () {
	const cfg = window.ace_ads_effects || {};
	const doc = document.documentElement;
	// The device setting, or a site's own reduce-motion switch (e.g. Ace Accessibility marks
	// <html> with ace-a11y-reduce-motion and sets window.aceReducedMotion).
	let reduced =
		( window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) ||
		window.aceReducedMotion === true ||
		document.documentElement.classList.contains( 'ace-a11y-reduce-motion' );
	const DPR = Math.min( window.devicePixelRatio || 1, 1.5 );
	const conn = navigator.connection || {};
	// Modest devices and data savers get ~30fps; the motion is time based so it looks the same.
	const lowEnd = ( navigator.hardwareConcurrency || 8 ) <= 4 || !! conn.saveData;
	const MIN_GAP = lowEnd ? 1000 / 31 : 0;
	const AMOUNT = { light: 0.5, medium: 1, heavy: 1.8 }[ cfg.amount ] || 1;
	const fields = [];
	let wind = 0; // Horizontal gust from scrolling, decays to nothing.
	let lift = 0; // Vertical push from scrolling (pixels this frame).
	let lastY = window.scrollY;
	let lastT = 0;
	let raf = 0;
	// Gentle random breeze on top of the scroll wind, eased between targets every few seconds.
	const gust = { now: 0, from: 0, to: 0, t: 0, len: 1 };

	const snowOff = () => doc.classList.contains( 'ace-ads-no-snow' );

	function rand( a, b ) {
		return a + Math.random() * ( b - a );
	}

	// Depth layers: share of flakes, size, speed, opacity, softness and how much wind they catch.
	const LAYERS = [
		{ share: 0.45, r: [ 0.7, 1.3 ], vy: [ 0.22, 0.4 ], a: [ 0.45, 0.65 ], soft: 0.15, wind: 0.35 },
		{ share: 0.37, r: [ 1.3, 2.1 ], vy: [ 0.4, 0.7 ], a: [ 0.65, 0.85 ], soft: 0.4, wind: 0.7 },
		{ share: 0.18, r: [ 2.1, 3.3 ], vy: [ 0.7, 1.1 ], a: [ 0.8, 0.98 ], soft: 0.62, wind: 1.15 },
	];

	// One soft round sprite per layer, drawn once and scaled with drawImage.
	const SPRITE_R = 12;
	const sprites = LAYERS.map( ( l ) => {
		const c = document.createElement( 'canvas' );
		const s = Math.ceil( SPRITE_R * 2 * DPR );
		c.width = c.height = s;
		const g = c.getContext( '2d' );
		const grad = g.createRadialGradient( s / 2, s / 2, 0, s / 2, s / 2, s / 2 );
		grad.addColorStop( 0, 'rgba(255,255,255,1)' );
		grad.addColorStop( l.soft, 'rgba(255,255,255,.95)' );
		grad.addColorStop( Math.min( 0.95, l.soft + 0.25 ), 'rgba(250,252,255,.45)' );
		grad.addColorStop( 1, 'rgba(245,248,255,0)' );
		g.fillStyle = grad;
		g.fillRect( 0, 0, s, s );
		return c;
	} );

	function pickLayer() {
		const n = Math.random();
		return n < LAYERS[ 0 ].share ? 0 : n < LAYERS[ 0 ].share + LAYERS[ 1 ].share ? 1 : 2;
	}

	/**
	 * Fill a flake with fresh values. `anywhere` scatters it through the field (first paint);
	 * otherwise it waits a random distance above the top so arrivals are staggered, never in waves.
	 */
	function flake( p, w, h, anywhere ) {
		const li = pickLayer();
		const l = LAYERS[ li ];
		p.layer = li;
		p.r = rand( l.r[ 0 ], l.r[ 1 ] );
		p.x = rand( 0, w );
		p.y = anywhere ? rand( 0, h ) : -p.r * 2 - rand( 0, Math.max( 40, h * 0.5 ) );
		p.vy = rand( l.vy[ 0 ], l.vy[ 1 ] );
		p.swayF = rand( 0.006, 0.022 ); // Each flake rocks at its own pace...
		p.swayA = rand( 0.15, 0.6 ) * ( 0.6 + li * 0.3 ); // ...and by its own amount.
		p.phase = rand( 0, Math.PI * 2 );
		p.drift = rand( -0.08, 0.08 ); // A slight lean of its own.
		p.a = rand( l.a[ 0 ], l.a[ 1 ] );
		p.depth = l.wind;
		return p;
	}

	const COL = 3; // Drift column width in pixels.
	const KERNEL = [ 0.05, 0.12, 0.2, 0.26, 0.2, 0.12, 0.05 ]; // Gaussian-ish spread to neighbours.

	function Field( host, opts ) {
		const canvas = document.createElement( 'canvas' );
		canvas.className = 'ace-ads-snow-canvas';
		canvas.setAttribute( 'aria-hidden', 'true' );
		host.appendChild( canvas );
		const ctx = canvas.getContext( '2d' );
		const f = { host, canvas, ctx, opts, flakes: [], heap: [], sparks: [], w: 0, h: 0, visible: true };

		f.size = ( width, height ) => {
			f.w = Math.max( 1, Math.round( width ) );
			f.h = Math.max( 1, Math.round( height ) );
			canvas.width = Math.round( f.w * DPR );
			canvas.height = Math.round( f.h * DPR );
			ctx.setTransform( DPR, 0, 0, DPR, 0, 0 );
			const want = Math.min( opts.max, Math.round( ( ( f.w * f.h ) / opts.per ) * AMOUNT ) );
			while ( f.flakes.length < want ) {
				f.flakes.push( flake( {}, f.w, f.h, true ) );
			}
			f.flakes.length = want;
			const old = f.heap;
			f.heap = new Array( Math.ceil( f.w / COL ) + 1 ).fill( 0 ).map( ( v, i ) => old[ i ] || 0 );
			f.sparks = opts.settle
				? Array.from( { length: Math.max( 3, Math.round( f.w / 90 ) ) }, () => ( {
					col: Math.floor( rand( 0, f.heap.length ) ),
					phase: rand( 0, Math.PI * 2 ),
					speed: rand( 0.002, 0.005 ),
				} ) )
				: [];
			if ( reduced && ! snowOff() ) {
				f.draw();
			}
		};

		f.step = ( dt ) => {
			const { w, h } = f;
			const cap = opts.settle ? Math.min( 16, h * 0.12 ) : 0;
			const breeze = gust.now + wind;
			const last = f.heap.length - 1;
			for ( const p of f.flakes ) {
				p.phase += p.swayF * dt;
				p.x += ( Math.sin( p.phase ) * p.swayA + p.drift + breeze * p.depth ) * dt;
				p.y += ( p.vy - lift * p.depth * opts.scroll ) * dt;
				if ( p.x < -8 ) {
					p.x += w + 16;
				} else if ( p.x > w + 8 ) {
					p.x -= w + 16;
				}
				if ( p.y < -h * 0.6 - 40 ) {
					p.y += h * 1.4; // Pushed far up by a fast scroll: come back round from below.
				}
				if ( p.y < 0 ) {
					continue; // Still waiting above the field.
				}
				const col = Math.max( 0, Math.min( last, Math.round( p.x / COL ) ) );
				if ( opts.settle ) {
					if ( p.y + p.r * 0.5 >= h - f.heap[ col ] ) {
						// Land on the drift and become part of it.
						const add = p.r * p.r * 0.35;
						for ( let k = 0; k < KERNEL.length; k++ ) {
							const c = col + k - 3;
							if ( c >= 0 && c <= last ) {
								f.heap[ c ] = Math.min( cap, f.heap[ c ] + add * KERNEL[ k ] );
							}
						}
						flake( p, w, h, false );
					}
				} else if ( p.y - p.r > h + 4 ) {
					flake( p, w, h, false );
				}
			}
			if ( opts.settle ) {
				// Melt slowly and let the drift slump a touch so it stays smooth.
				const melt = 0.0035 * dt;
				for ( let i = 0; i <= last; i++ ) {
					const l = f.heap[ i - 1 ] ?? f.heap[ i ];
					const r = f.heap[ i + 1 ] ?? f.heap[ i ];
					f.heap[ i ] = Math.max( 0, f.heap[ i ] * 0.98 + ( l + r ) * 0.01 - melt );
				}
				for ( const s of f.sparks ) {
					s.phase += s.speed * dt * 6;
					if ( s.phase > Math.PI * 2 ) {
						s.phase -= Math.PI * 2;
						s.col = Math.floor( rand( 0, f.heap.length ) ); // Twinkle somewhere new.
					}
				}
			}
			f.draw();
		};

		f.draw = () => {
			const { w, h } = f;
			ctx.clearRect( 0, 0, w, h );
			for ( const p of f.flakes ) {
				if ( p.y < -p.r * 2 ) {
					continue;
				}
				// The sprite's soft edge makes it look a little bigger than its core.
				const d = p.r * 2 * 1.6;
				ctx.globalAlpha = p.a;
				ctx.drawImage( sprites[ p.layer ], p.x - d / 2, p.y - d / 2, d, d );
			}
			if ( opts.settle ) {
				f.drawHeap();
			}
			ctx.globalAlpha = 1;
		};

		f.drawHeap = () => {
			const { w, h, heap } = f;
			let any = false;
			for ( let i = 0; i < heap.length; i++ ) {
				if ( heap[ i ] > 0.3 ) {
					any = true;
					break;
				}
			}
			if ( ! any ) {
				return;
			}
			ctx.globalAlpha = 0.96;
			ctx.fillStyle = '#fbfdff';
			ctx.shadowColor = 'rgba(110,130,160,.45)'; // Faint blue-grey edge.
			ctx.shadowBlur = 3;
			ctx.shadowOffsetY = -0.5;
			ctx.beginPath();
			ctx.moveTo( 0, h );
			ctx.lineTo( 0, h - heap[ 0 ] );
			// Smooth curve through the column midpoints.
			for ( let i = 1; i < heap.length; i++ ) {
				const x0 = ( i - 1 ) * COL;
				const x1 = i * COL;
				ctx.quadraticCurveTo( x0, h - heap[ i - 1 ], ( x0 + x1 ) / 2, h - ( heap[ i - 1 ] + heap[ i ] ) / 2 );
			}
			ctx.lineTo( w, h - heap[ heap.length - 1 ] );
			ctx.lineTo( w, h );
			ctx.closePath();
			ctx.fill();
			ctx.shadowColor = 'transparent';
			ctx.shadowBlur = 0;
			ctx.shadowOffsetY = 0;
			for ( const s of f.sparks ) {
				const hh = heap[ s.col ] || 0;
				const tw = Math.sin( s.phase );
				if ( hh > 2 && tw > 0 ) {
					ctx.globalAlpha = tw * 0.9;
					const x = s.col * COL;
					const y = h - hh * 0.6;
					const d = 3 + tw * 2;
					ctx.drawImage( sprites[ 2 ], x - d / 2, y - d / 2, d, d );
				}
			}
		};

		const box = host.getBoundingClientRect();
		f.size( box.width, box.height );
		if ( 'ResizeObserver' in window ) {
			new window.ResizeObserver( ( es ) => {
				const r = es[ 0 ].contentRect;
				if ( Math.round( r.width ) !== f.w || Math.round( r.height ) !== f.h ) {
					f.size( r.width, r.height );
				}
			} ).observe( host );
		}
		if ( 'IntersectionObserver' in window ) {
			new window.IntersectionObserver( ( es ) => {
				f.visible = es[ es.length - 1 ].isIntersecting;
				start();
			} ).observe( host );
		}
		fields.push( f );
		return f;
	}

	function ease( x ) {
		return x < 0.5 ? 2 * x * x : 1 - Math.pow( -2 * x + 2, 2 ) / 2;
	}

	function stepGust( dt ) {
		gust.t += dt / 60;
		if ( gust.t >= gust.len ) {
			gust.from = gust.now;
			// Mostly calm with the odd breath of wind, either way.
			gust.to = Math.random() < 0.35 ? 0 : rand( -0.6, 0.6 );
			gust.len = rand( 3, 7 );
			gust.t = 0;
		}
		gust.now = gust.from + ( gust.to - gust.from ) * ease( gust.t / gust.len );
	}

	function frame( t ) {
		raf = 0;
		if ( document.hidden || snowOff() ) {
			return;
		}
		if ( lastT && t - lastT < MIN_GAP ) {
			raf = window.requestAnimationFrame( frame );
			return;
		}
		// Frames measured in 60ths of a second, capped so a stall never teleports the snow.
		const dt = lastT ? Math.min( 3, ( t - lastT ) / ( 1000 / 60 ) ) : 1;
		lastT = t;
		const y = window.scrollY; // The only layout read per frame.
		const dy = y - lastY;
		lastY = y;
		// Scrolling down moves the page up past fixed snow: flakes ride up a touch and a gust blows
		// against the direction of travel; both settle back within a second.
		lift = Math.max( -40, Math.min( 40, dy ) ) / dt;
		const decay = Math.pow( 0.94, dt );
		wind = wind * decay + Math.max( -3, Math.min( 3, -dy * 0.03 ) ) * ( 1 - decay ) * 10;
		stepGust( dt );
		let any = false;
		for ( const f of fields ) {
			if ( f.visible ) {
				f.step( dt );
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
			lastT = 0;
			raf = window.requestAnimationFrame( frame );
		}
	}

	function stop() {
		if ( raf ) {
			window.cancelAnimationFrame( raf );
			raf = 0;
		}
	}

	// The site's motion switch can change while the page is open.
	document.addEventListener( 'ace-a11y:motion', ( event ) => {
		reduced = !! ( event.detail && event.detail.reduced );
		if ( reduced ) {
			stop();
			fields.forEach( ( f ) => f.draw && f.draw() );
		} else {
			start();
		}
	} );

	function clearAll() {
		fields.forEach( ( f ) => f.ctx.clearRect( 0, 0, f.w, f.h ) );
	}

	function initSnow() {
		if ( ! cfg.snow ) {
			return;
		}
		const page = document.querySelector( '.ace-ads-snow' );
		if ( page ) {
			Field( page, { max: Math.round( 120 * Math.min( AMOUNT, 1.8 ) ) + 4, per: 9000, settle: false, scroll: 0.35 } );
		}
		const slots = cfg.bannerSlots || [];
		document.querySelectorAll( '.ace-ad--image-creative' ).forEach( ( ad ) => {
			if ( slots.includes( ad.getAttribute( 'data-ace-slot' ) ) && ! ad.closest( '.ace-ads-strip' ) ) {
				const host = ad.querySelector( '.ace-ad__creative' ) || ad;
				Field( host, { max: Math.round( 70 * AMOUNT ), per: 5000, settle: !! cfg.settle, scroll: 0.15 } );
			}
		} );
		document.addEventListener( 'visibilitychange', start );
		if ( snowOff() ) {
			clearAll();
		} else if ( reduced ) {
			fields.forEach( ( f ) => f.draw() );
		}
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
			stop();
			clearAll();
		} else if ( reduced ) {
			fields.forEach( ( f ) => f.draw() );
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
