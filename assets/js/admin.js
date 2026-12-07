/**
 * Atheer SMTP admin screens. Everything here is an enhancement: the pages work without JavaScript.
 */
( function () {
	'use strict';

	var l10n = window.atheerSmtpAdmin || {};

	/**
	 * Settings form: show only the chosen mailer's settings, and warn about unsaved changes.
	 */
	var form = document.querySelector( '.atheer-smtp-form' );
	if ( form ) {
		var radios = form.querySelectorAll( 'input[name="atheer_smtp[mailer]"]' );
		var panels = form.querySelectorAll( '.atheer-smtp-provider' );

		if ( radios.length && panels.length ) {
			var update = function () {
				var current = '';
				radios.forEach( function ( radio ) {
					if ( radio.checked ) {
						current = radio.value;
					}
				} );
				panels.forEach( function ( panel ) {
					panel.hidden = panel.getAttribute( 'data-mailer' ) !== current;
				} );
				form.classList.toggle( 'has-mailer', '' !== current );
			};
			radios.forEach( function ( radio ) {
				radio.addEventListener( 'change', update );
			} );
			update();
		}

		var unsaved = form.getAttribute( 'data-unsaved' );
		if ( unsaved ) {
			var dirty = false;
			var note = form.querySelector( '.atheer-smtp-savebar__note' );
			var markDirty = function () {
				if ( dirty ) {
					return;
				}
				dirty = true;
				if ( note ) {
					note.textContent = unsaved;
				}
			};
			form.addEventListener( 'input', markDirty );
			form.addEventListener( 'change', markDirty );
			form.addEventListener( 'submit', function () {
				dirty = false;
			} );
			window.addEventListener( 'beforeunload', function ( event ) {
				if ( dirty ) {
					event.preventDefault();
					event.returnValue = '';
				}
			} );
		}
	}

	/**
	 * Highlight the section link for the card in view.
	 */
	var jumpLinks = document.querySelectorAll( '.atheer-smtp-jump a' );
	if ( jumpLinks.length && 'IntersectionObserver' in window ) {
		var byId = {};
		jumpLinks.forEach( function ( link ) {
			byId[ link.getAttribute( 'href' ).slice( 1 ) ] = link;
		} );
		var observer = new window.IntersectionObserver(
			function ( entries ) {
				entries.forEach( function ( entry ) {
					if ( entry.isIntersecting && byId[ entry.target.id ] ) {
						jumpLinks.forEach( function ( link ) {
							link.classList.remove( 'is-active' );
							link.removeAttribute( 'aria-current' );
						} );
						byId[ entry.target.id ].classList.add( 'is-active' );
						byId[ entry.target.id ].setAttribute( 'aria-current', 'true' );
					}
				} );
			},
			{ rootMargin: '-40% 0px -55% 0px' }
		);
		Object.keys( byId ).forEach( function ( id ) {
			var section = document.getElementById( id );
			if ( section ) {
				observer.observe( section );
			}
		} );
	}

	/**
	 * Show/hide for secret fields. Only reveals what the user just typed: saved secrets are never sent to the page.
	 */
	document.querySelectorAll( '.atheer-smtp input[type="password"]:not([disabled])' ).forEach( function ( input ) {
		var button = document.createElement( 'button' );
		button.type = 'button';
		button.className = 'button atheer-smtp-reveal';
		button.textContent = l10n.show || 'Show';
		button.setAttribute( 'aria-label', l10n.showLabel || 'Show what you typed' );
		button.setAttribute( 'aria-pressed', 'false' );
		button.setAttribute( 'aria-controls', input.id );
		button.addEventListener( 'click', function () {
			var show = 'password' === input.type;
			input.type = show ? 'text' : 'password';
			button.textContent = show ? ( l10n.hide || 'Hide' ) : ( l10n.show || 'Show' );
			button.setAttribute( 'aria-pressed', show ? 'true' : 'false' );
		} );
		input.insertAdjacentElement( 'afterend', button );
	} );

	/**
	 * Forms that wait on a mail server: show progress and stop double sends.
	 */
	document.querySelectorAll( '.atheer-smtp-busy-form' ).forEach( function ( busyForm ) {
		busyForm.addEventListener( 'submit', function ( event ) {
			if ( busyForm.classList.contains( 'is-submitting' ) ) {
				event.preventDefault();
				return;
			}
			busyForm.classList.add( 'is-submitting' );
			var submit = busyForm.querySelector( '[type="submit"]' );
			if ( submit ) {
				submit.classList.add( 'is-busy' );
				submit.setAttribute( 'aria-disabled', 'true' );
				if ( busyForm.getAttribute( 'data-busy' ) ) {
					submit.value = busyForm.getAttribute( 'data-busy' );
				}
			}
		} );
	} );

	/**
	 * Ask before destructive actions, such as emptying the log or deleting entries.
	 */
	document.querySelectorAll( '.atheer-smtp-confirm' ).forEach( function ( link ) {
		link.addEventListener( 'click', function ( event ) {
			// eslint-disable-next-line no-alert
			if ( ! window.confirm( link.getAttribute( 'data-confirm' ) ) ) {
				event.preventDefault();
			}
		} );
	} );

	document.querySelectorAll( '.atheer-smtp-confirm-form' ).forEach( function ( confirmForm ) {
		confirmForm.addEventListener( 'submit', function ( event ) {
			// eslint-disable-next-line no-alert
			if ( ! window.confirm( confirmForm.getAttribute( 'data-confirm' ) ) ) {
				event.preventDefault();
			}
		} );
	} );

	var logForm = document.querySelector( '.atheer-smtp-log-form' );
	if ( logForm && l10n.confirmBulk ) {
		logForm.addEventListener( 'submit', function ( event ) {
			var top = logForm.querySelector( 'select[name="action"]' );
			var bottom = logForm.querySelector( 'select[name="action2"]' );
			var chosen = ( top && '-1' !== top.value ) ? top.value : ( bottom ? bottom.value : '' );
			// eslint-disable-next-line no-alert
			if ( 'delete' === chosen && ! window.confirm( l10n.confirmBulk ) ) {
				event.preventDefault();
			}
		} );
	}
}() );
