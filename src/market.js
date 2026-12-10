/**
 * Market switch for HTML creatives. Asks Cloudflare's same-origin trace for the visitor's
 * country once per session and marks each ad uk or row, so the right responsible-gambling
 * mark shows while the page cache stays shared by every visitor.
 */
( function () {
	const cfg = window.ace_ads_market;
	if ( ! cfg || ! cfg.trace ) {
		return;
	}
	const KEY = 'ace_ads_market';
	const apply = ( market ) => {
		document
			.querySelectorAll( '.ace-ad--image-creative:not([data-ace-market])' )
			.forEach( ( ad ) => ad.setAttribute( 'data-ace-market', market ) );
	};
	let known = null;
	try {
		known = window.sessionStorage.getItem( KEY );
	} catch ( e ) {}
	if ( known === 'uk' || known === 'row' ) {
		apply( known );
		return;
	}
	window
		.fetch( cfg.trace, { credentials: 'omit', cache: 'no-store' } )
		.then( ( response ) => ( response.ok ? response.text() : '' ) )
		.then( ( text ) => {
			const match = /^loc=([A-Z]{2})$/m.exec( text );
			if ( ! match ) {
				return;
			}
			const market = ( cfg.uk || [] ).includes( match[ 1 ] ) ? 'uk' : 'row';
			try {
				window.sessionStorage.setItem( KEY, market );
			} catch ( e ) {}
			apply( market );
		} )
		.catch( () => {} );
} )();
