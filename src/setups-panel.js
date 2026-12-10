/**
 * Ad setups panel (front end, editors only). Opened from the admin bar
 * "Ad setups > Customise…"; builds a setup, previews it on this page, saves it
 * and hands out signed demo links. Config comes from window.aceAdsSetups.
 */
( function () {
	const cfg = window.aceAdsSetups;
	if ( ! cfg ) {
		return;
	}

	const LIVE = '__live';
	const DECOR = [
		[ 'lights', 'Fairy lights under the header' ],
		[ 'snow', 'Falling snow' ],
		[ 'settle', 'Snow settles on the top ad' ],
	];
	let data = null; // { setups, ads, slots, backgrounds }
	let dialog = null;
	let lastFocus = null;
	let state = blank();

	// Page kinds the background can show on.
	const KINDS = [ [ 'home', 'Home' ], [ 'archive', 'Archives' ], [ 'single', 'Posts and pages' ] ];

	function blank() {
		return { id: '', name: '', slots: {}, variants: {}, market: '', collapsed: false, lights: null, snow: null, settle: null, page_bg: null, bg_on: null, snow_amount: null };
	}

	function fromSetup( s ) {
		return {
			id: s.id || '',
			name: s.name || '',
			slots: { ...( s.slots || {} ) },
			variants: { ...( s.variants || {} ) },
			market: s.market || '',
			collapsed: !! s.collapsed,
			lights: typeof s.lights === 'boolean' ? s.lights : null,
			snow: typeof s.snow === 'boolean' ? s.snow : null,
			settle: typeof s.settle === 'boolean' ? s.settle : null,
			page_bg: typeof s.page_bg === 'number' ? s.page_bg : null,
			bg_on: Array.isArray( s.bg_on ) ? s.bg_on.filter( ( k ) => KINDS.some( ( [ v ] ) => v === k ) ) : null,
			snow_amount: [ 'light', 'medium', 'heavy' ].includes( s.snow_amount ) ? s.snow_amount : null,
		};
	}

	if ( cfg.active ) {
		state = fromSetup( cfg.active );
	}

	function api( path, method = 'GET', body ) {
		return window
			.fetch( cfg.rest + path, {
				method,
				credentials: 'same-origin',
				headers: { 'X-WP-Nonce': cfg.nonce, 'Content-Type': 'application/json' },
				body: body ? JSON.stringify( body ) : undefined,
			} )
			.then( ( r ) =>
				r.json().then( ( json ) => {
					if ( ! r.ok ) {
						throw new Error( json.message || 'Request failed' );
					}
					return json;
				} )
			);
	}

	function el( tag, attrs = {}, ...kids ) {
		const node = document.createElement( tag );
		Object.entries( attrs ).forEach( ( [ k, v ] ) => {
			if ( k === 'text' ) {
				node.textContent = v;
			} else if ( k.startsWith( 'on' ) ) {
				node.addEventListener( k.slice( 2 ), v );
			} else if ( v === true ) {
				node.setAttribute( k, '' );
			} else if ( v !== false && v !== null && v !== undefined ) {
				node.setAttribute( k, v );
			}
		} );
		kids.flat().forEach( ( kid ) => kid && node.append( kid ) );
		return node;
	}

	function option( value, label, selected ) {
		return el( 'option', { value, selected: selected ? true : false, text: label } );
	}

	function adById( id ) {
		return data.ads.find( ( a ) => a.id === Number( id ) );
	}

	/** The setup to send: drops variants for ads no longer chosen. */
	function payload() {
		const chosen = Object.values( state.slots ).map( Number );
		const variants = {};
		Object.entries( state.variants ).forEach( ( [ id, slug ] ) => {
			if ( slug && chosen.includes( Number( id ) ) ) {
				variants[ id ] = slug;
			}
		} );
		const out = { ...state, variants };
		[ ...DECOR.map( ( [ key ] ) => key ), 'page_bg', 'bg_on', 'snow_amount' ].forEach( ( key ) => {
			if ( out[ key ] === null ) {
				delete out[ key ];
			}
		} );
		return out;
	}

	let statusNode;
	function say( msg ) {
		statusNode.textContent = msg;
	}

	function render() {
		const body = dialog.querySelector( '.ace-ads-setups-body' );
		body.textContent = '';
		statusNode = el( 'p', { class: 'ace-ads-setups-status', role: 'status', 'aria-live': 'polite' } );

		// Saved setups picker.
		const load = el(
			'select',
			{
				id: 'ace-ads-setups-load',
				onchange: ( e ) => {
					const s = data.setups.find( ( x ) => x.id === e.target.value );
					state = s ? fromSetup( s ) : blank();
					render();
				},
			},
			option( '', '— New setup —', ! state.id ),
			data.setups.map( ( s ) => option( s.id, s.name || s.id, s.id === state.id ) )
		);
		body.append( field( 'ace-ads-setups-load', 'Saved setup', load ) );

		// Slots.
		const slotsBox = el( 'fieldset', { class: 'ace-ads-setups-group' }, el( 'legend', { text: 'Slots' } ) );
		Object.entries( data.slots ).forEach( ( [ slug, label ] ) => {
			const has = Object.prototype.hasOwnProperty.call( state.slots, slug );
			const current = has ? String( state.slots[ slug ] ) : LIVE;
			const id = 'ace-ads-setups-slot-' + slug;
			const sel = el(
				'select',
				{
					id,
					onchange: ( e ) => {
						if ( e.target.value === LIVE ) {
							delete state.slots[ slug ];
						} else {
							state.slots[ slug ] = Number( e.target.value );
						}
						render();
						dialog.querySelector( '#' + id ).focus();
					},
				},
				option( LIVE, 'Leave as live', current === LIVE ),
				option( '0', 'Empty', current === '0' ),
				data.ads.map( ( a ) =>
					option( String( a.id ), a.title + ( a.status !== 'publish' ? ' (' + a.status + ')' : '' ), current === String( a.id ) )
				)
			);
			slotsBox.append( field( id, label, sel ) );

			const ad = has ? adById( state.slots[ slug ] ) : null;
			const variants = ad ? Object.entries( ad.variants || {} ) : [];
			if ( ad && variants.length ) {
				const vid = 'ace-ads-setups-variant-' + slug;
				const vsel = el(
					'select',
					{
						id: vid,
						onchange: ( e ) => {
							state.variants[ ad.id ] = e.target.value;
						},
					},
					option( '', 'Ad default', ! state.variants[ ad.id ] ),
					variants.map( ( [ v, l ] ) => option( v, l, state.variants[ ad.id ] === v ) )
				);
				slotsBox.append( field( vid, label + ': Background', vsel, 'ace-ads-setups-sub' ) );
			}
		} );
		body.append( slotsBox );

		// Market + collapsed.
		const market = el(
			'select',
			{ id: 'ace-ads-setups-market', onchange: ( e ) => ( state.market = e.target.value ) },
			option( '', 'Auto', state.market === '' ),
			option( 'uk', 'UK', state.market === 'uk' ),
			option( 'row', 'Ireland and rest of world', state.market === 'row' )
		);
		body.append( field( 'ace-ads-setups-market', 'Market', market ) );

		DECOR.forEach( ( [ key, label ] ) => {
			const id = 'ace-ads-setups-' + key;
			const cur = state[ key ] === null ? '' : state[ key ] ? 'on' : 'off';
			body.append(
				field(
					id,
					label,
					el(
						'select',
						{
							id,
							onchange: ( e ) => {
								state[ key ] = e.target.value === '' ? null : e.target.value === 'on';
							},
						},
						option( '', 'Site setting', cur === '' ),
						option( 'on', 'On', cur === 'on' ),
						option( 'off', 'Off', cur === 'off' )
					)
				)
			);
		} );

		// Page background, with a thumbnail of the chosen one.
		const backgrounds = data.backgrounds || [];
		const bgCur = state.page_bg === null ? '' : String( state.page_bg );
		const bgThumb = backgrounds.find( ( b ) => String( b.id ) === bgCur );
		const bgSel = el(
			'select',
			{
				id: 'ace-ads-setups-page-bg',
				onchange: ( e ) => {
					state.page_bg = e.target.value === '' ? null : Number( e.target.value );
					render();
					dialog.querySelector( '#ace-ads-setups-page-bg' ).focus();
				},
			},
			option( '', 'Site setting', bgCur === '' ),
			option( '0', 'None', bgCur === '0' ),
			backgrounds.map( ( b ) => option( String( b.id ), b.title, bgCur === String( b.id ) ) ),
			// A saved choice no longer in the list still shows.
			bgCur !== '' && bgCur !== '0' && ! bgThumb && option( bgCur, 'Image #' + bgCur, true )
		);
		const bgField = field( 'ace-ads-setups-page-bg', 'Page background', bgSel );
		if ( bgThumb?.url ) {
			bgField.append( el( 'img', { src: bgThumb.url, alt: '', width: 48, height: 48, class: 'ace-ads-setups-thumb', style: 'width:48px;height:48px;object-fit:cover;border-radius:4px;margin-top:4px' } ) );
		}
		body.append( bgField );

		// Where the background shows: unticking all three keeps the site setting.
		const kinds = el( 'fieldset', { class: 'ace-ads-setups-kinds' }, el( 'legend', {}, 'Background shows on' ) );
		KINDS.forEach( ( [ value, label ] ) => {
			const on = state.bg_on === null || state.bg_on.includes( value );
			kinds.append(
				el(
					'label',
					{ style: 'display:inline-flex;gap:4px;margin-right:12px' },
					el( 'input', {
						type: 'checkbox',
						checked: on,
						onchange: ( e ) => {
							const list = new Set( state.bg_on === null ? KINDS.map( ( [ v ] ) => v ) : state.bg_on );
							e.target.checked ? list.add( value ) : list.delete( value );
							state.bg_on = list.size === KINDS.length ? null : [ ...list ];
						},
					} ),
					label
				)
			);
		} );
		body.append( kinds );

		const amount = state.snow_amount || '';
		body.append(
			field(
				'ace-ads-setups-snow-amount',
				'Snow amount',
				el(
					'select',
					{
						id: 'ace-ads-setups-snow-amount',
						onchange: ( e ) => ( state.snow_amount = e.target.value || null ),
					},
					option( '', 'Site setting', amount === '' ),
					option( 'light', 'Light', amount === 'light' ),
					option( 'medium', 'Medium', amount === 'medium' ),
					option( 'heavy', 'Heavy', amount === 'heavy' )
				)
			)
		);

		const collapsible = Object.values( state.slots ).some( ( id ) => adById( id )?.collapsible );
		if ( collapsible ) {
			body.append(
				el(
					'label',
					{ class: 'ace-ads-setups-check' },
					el( 'input', {
						type: 'checkbox',
						checked: state.collapsed,
						onchange: ( e ) => ( state.collapsed = e.target.checked ),
					} ),
					' Start collapsed'
				)
			);
		}

		// Name.
		const name = el( 'input', {
			id: 'ace-ads-setups-name',
			type: 'text',
			value: state.name,
			oninput: ( e ) => ( state.name = e.target.value ),
		} );
		body.append( field( 'ace-ads-setups-name', 'Setup name', name ) );

		// Actions.
		const btn = ( text, onclick, cls = '' ) => el( 'button', { type: 'button', class: 'ace-ads-setups-btn ' + cls, onclick, text } );
		const actions = el(
			'div',
			{ class: 'ace-ads-setups-actions' },
			btn( 'Preview', preview, 'is-primary' ),
			btn( 'Copy demo link', copyDemo ),
			cfg.canEdit && btn( 'Save as new', () => save( true ) ),
			cfg.canEdit && state.id && btn( 'Update setup', () => save( false ) ),
			cfg.canEdit && state.id && btn( 'Delete', remove, 'is-danger' ),
			btn( 'Reset to live', () => window.location.assign( cfg.url ) )
		);
		body.append( actions, statusNode );
	}

	function field( id, label, control, cls = '' ) {
		return el( 'div', { class: 'ace-ads-setups-field ' + cls }, el( 'label', { for: id, text: label } ), control );
	}

	function links() {
		return api( '/link', 'POST', { setup: payload(), url: cfg.url } );
	}

	function preview() {
		say( 'Loading preview…' );
		links()
			.then( ( l ) => window.location.assign( l.preview ) )
			.catch( ( e ) => say( e.message ) );
	}

	function copyDemo() {
		links()
			.then( ( l ) => {
				const show = ( ok ) => {
					say( ( ok ? 'Copied (valid 7 days): ' : 'Demo link (valid 7 days): ' ) + l.demo );
				};
				if ( navigator.clipboard ) {
					navigator.clipboard.writeText( l.demo ).then( () => show( true ), () => show( false ) );
				} else {
					show( false );
				}
			} )
			.catch( ( e ) => say( e.message ) );
	}

	function save( asNew ) {
		if ( ! state.name.trim() ) {
			say( 'Give the setup a name first.' );
			dialog.querySelector( '#ace-ads-setups-name' ).focus();
			return;
		}
		const setup = payload();
		if ( asNew ) {
			setup.id = '';
		}
		api( '', 'POST', { setup } )
			.then( ( r ) => {
				data.setups = r.setups;
				state = fromSetup( r.saved );
				render();
				say( 'Saved.' );
			} )
			.catch( ( e ) => say( e.message ) );
	}

	function remove() {
		// eslint-disable-next-line no-alert
		if ( ! window.confirm( 'Delete this setup?' ) ) {
			return;
		}
		api( '/' + encodeURIComponent( state.id ), 'DELETE' )
			.then( ( r ) => {
				data.setups = r.setups;
				state = blank();
				render();
				say( 'Deleted.' );
			} )
			.catch( ( e ) => say( e.message ) );
	}

	function focusables() {
		return [ ...dialog.querySelectorAll( 'button, select, input, a[href]' ) ].filter( ( n ) => ! n.disabled );
	}

	function onKey( e ) {
		if ( e.key === 'Escape' ) {
			e.preventDefault();
			close();
		} else if ( e.key === 'Tab' ) {
			const f = focusables();
			const first = f[ 0 ];
			const last = f[ f.length - 1 ];
			if ( e.shiftKey && document.activeElement === first ) {
				e.preventDefault();
				last.focus();
			} else if ( ! e.shiftKey && document.activeElement === last ) {
				e.preventDefault();
				first.focus();
			}
		}
	}

	function build() {
		const backdrop = el( 'div', { class: 'ace-ads-setups-backdrop', onclick: close } );
		dialog = el(
			'div',
			{ class: 'ace-ads-setups-panel', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'ace-ads-setups-title' },
			el(
				'div',
				{ class: 'ace-ads-setups-head' },
				el( 'h2', { id: 'ace-ads-setups-title', text: 'Ad setups' } ),
				el( 'button', { type: 'button', class: 'ace-ads-setups-close', 'aria-label': 'Close', onclick: close, text: '×' } )
			),
			el( 'div', { class: 'ace-ads-setups-body' }, el( 'p', { text: 'Loading…' } ) )
		);
		dialog.addEventListener( 'keydown', onKey );
		const root = el( 'div', { class: 'ace-ads-setups-root', hidden: true }, backdrop, dialog );
		document.body.append( root );
		return root;
	}

	let root;
	function open( e ) {
		e?.preventDefault();
		root = root || build();
		lastFocus = document.activeElement;
		root.hidden = false;
		document.documentElement.classList.add( 'ace-ads-setups-locked' );
		dialog.querySelector( '.ace-ads-setups-close' ).focus();
		if ( data ) {
			render();
			return;
		}
		api( '' )
			.then( ( d ) => {
				data = d;
				render();
				dialog.querySelector( 'select' )?.focus();
			} )
			.catch( ( err ) => {
				dialog.querySelector( '.ace-ads-setups-body' ).textContent = err.message;
			} );
	}

	function close() {
		if ( ! root ) {
			return;
		}
		root.hidden = true;
		document.documentElement.classList.remove( 'ace-ads-setups-locked' );
		lastFocus?.focus();
	}

	document.addEventListener( 'click', ( e ) => {
		const link = e.target.closest( '#wp-admin-bar-ace-ads-setups > a, .ace-ads-setups-open > a' );
		if ( link ) {
			open( e );
		}
	} );
} )();
