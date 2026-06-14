( function () {
	'use strict';

	if ( 'undefined' === typeof apgotmAdmin ) {
		return;
	}

	const config = apgotmAdmin;

	document.querySelectorAll( '.apgotm-confirm' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function ( event ) {
			const message = form.getAttribute( 'data-confirm' ) || config.genericConfirm;

			if ( ! window.confirm( message + '\n\n' + config.genericConfirm ) ) {
				event.preventDefault();
			}
		} );
	} );

	document.querySelectorAll( '.apgotm-row-form' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();

			if ( ! window.confirm( config.saveConfirm + '\n\n' + config.genericConfirm ) ) {
				return;
			}

			const row = form.closest( 'tr' );
			const button = row ? row.querySelector( '.apgotm-save-row' ) : null;
			const status = row ? row.querySelector( '.apgotm-row-status' ) : null;
			const formData = new window.FormData();
			const optionIdField = form.querySelector( 'input[name="option_id"]' );
			const optionValueField = form.querySelector( 'textarea[name="option_value"]' );

			if ( ! optionIdField || ! optionValueField ) {
				return;
			}

			formData.append( 'action', config.ajaxAction );
			formData.append( 'nonce', config.ajaxNonce );
			formData.append( 'option_id', optionIdField.value );
			formData.append( 'option_value', optionValueField.value );

			if ( button ) {
				button.disabled = true;
				button.classList.remove( 'is-saved' );
				button.classList.add( 'is-saving' );
			}

			if ( status ) {
				status.className = 'apgotm-row-status';
				status.textContent = '';
				status.title = config.savingText;
			}

			window.fetch(
				config.ajaxUrl,
				{
					method: 'POST',
					credentials: 'same-origin',
					body: formData,
				}
			)
				.then( function ( response ) {
					return response.json();
				} )
				.then( function ( payload ) {
					if ( ! payload || ! payload.success ) {
						throw new Error(
							payload && payload.data && payload.data.message ? payload.data.message : config.errorText
						);
					}

					if ( button ) {
						button.classList.add( 'is-saved' );
					}

					if ( status ) {
						status.className = 'apgotm-row-status is-success';
						status.textContent = config.successSymbol;
						status.title = payload.data && payload.data.message ? payload.data.message : config.savedText;
					}
				} )
				.catch( function ( error ) {
					if ( status ) {
						status.className = 'apgotm-row-status is-error';
						status.textContent = config.errorSymbol;
						status.title = error && error.message ? error.message : config.errorText;
					}
				} )
				.finally( function () {
					if ( button ) {
						button.disabled = false;
						button.classList.remove( 'is-saving' );
					}

					window.setTimeout( function () {
						if ( button ) {
							button.classList.remove( 'is-saved' );
						}

						if ( status && status.classList.contains( 'is-success' ) ) {
							status.className = 'apgotm-row-status';
							status.textContent = '';
							status.title = '';
						}
					}, 2500 );
				} );
		} );
	} );
}() );
