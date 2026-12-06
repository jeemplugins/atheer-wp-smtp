/**
 * Show only the settings for the chosen mailer. Without JavaScript, all are shown.
 */
( function () {
	'use strict';

	var form = document.querySelector( '.atheer-smtp-form' );
	if ( ! form ) {
		return;
	}

	var radios = form.querySelectorAll( 'input[name="atheer_smtp[mailer]"]' );
	var panels = form.querySelectorAll( '.atheer-smtp-provider' );

	if ( ! radios.length || ! panels.length ) {
		return;
	}

	function update() {
		var current = '';
		radios.forEach( function ( radio ) {
			if ( radio.checked ) {
				current = radio.value;
			}
		} );
		panels.forEach( function ( panel ) {
			panel.hidden = panel.getAttribute( 'data-mailer' ) !== current;
		} );
	}

	radios.forEach( function ( radio ) {
		radio.addEventListener( 'change', update );
	} );
	update();
}() );

/**
 * Ask before destructive links, such as emptying the log.
 */
( function () {
	'use strict';

	document.querySelectorAll( '.atheer-smtp-confirm' ).forEach( function ( link ) {
		link.addEventListener( 'click', function ( event ) {
			// eslint-disable-next-line no-alert
			if ( ! window.confirm( link.getAttribute( 'data-confirm' ) ) ) {
				event.preventDefault();
			}
		} );
	} );
}() );
