/**
 * Collapsible ads: the button swaps the full ad for its slim version and remembers the
 * visitor's choice. The choice is applied before paint by an inline snippet beside each ad.
 */
( function () {
	const PREFIX = 'ace_ads_collapsed_';
	document.addEventListener( 'click', ( event ) => {
		const button = event.target.closest( '.ace-ad-collapsible__toggle' );
		const box = button && button.closest( '.ace-ad-collapsible' );
		if ( ! box ) {
			return;
		}
		const collapsed = box.classList.toggle( 'is-collapsed' );
		button.setAttribute( 'aria-expanded', collapsed ? 'false' : 'true' );
		button.setAttribute(
			'aria-label',
			button.getAttribute( collapsed ? 'data-label-expand' : 'data-label-collapse' )
		);
		// Replay the entrance of the version now showing.
		const shown = box.querySelector(
			collapsed ? '.ace-ad-collapsible__slim .ace-ad' : '.ace-ad-collapsible__full .ace-ad'
		);
		if ( shown && shown.classList.contains( 'ace-ad--anim' ) ) {
			shown.classList.remove( 'is-inview' );
			void shown.offsetWidth; // Restart the CSS animations.
			shown.classList.add( 'is-inview' );
		}
		if ( box.hasAttribute( 'data-ace-collapse-demo' ) ) {
			return; // A demo must not change the visitor's own choice.
		}
		try {
			window.localStorage.setItem( PREFIX + box.getAttribute( 'data-ace-collapse' ), collapsed ? '1' : '0' );
		} catch ( e ) {}
	} );
} )();
