/**
 * After every image upload in wp-admin, ask "Is this image AI-generated?".
 *
 * Three upload paths, one queue:
 * - the block editor's direct uploads (apiFetch POST /wp/v2/media),
 * - the media modal (wp.Uploader.queue: featured image, Add Media, ACF),
 * - Media → Add New (plupload FileUploaded on the global `uploader`).
 *
 * Each image is asked about once, one at a time. An image whose metadata
 * flags it as AI must be answered: no Skip, and Escape does nothing. Any
 * other image can be skipped, which records nothing; the question stays in
 * the attachment details. See
 * docs/superpowers/specs/2026-12-29-ai-image-check-design.md.
 *
 * Globals: wp, jQuery, lwtvAiPrompt (path, i18n).
 */
( function () {
	'use strict';

	const config = window.lwtvAiPrompt || {};
	const i18n = config.i18n || {};
	const seen = new Set();
	const waiting = [];
	let dialog = null;
	let busy = false;
	let total = 0;
	let returnFocus = null;
	let loading = false;
	let required = false;

	/**
	 * Mark a request in flight. Skip and Escape wait for it, so one click
	 * can't move past an image that hasn't been shown yet.
	 *
	 * @param {boolean} state True while a request is out.
	 */
	function setLoading( state ) {
		loading = state;
		if ( dialog ) {
			dialog.querySelector( 'button[value="skip"]' ).disabled = state;
		}
	}

	/**
	 * Skip the current image, unless a request is still out.
	 */
	function skip() {
		if ( ! loading && ! required ) {
			next();
		}
	}

	/**
	 * Where focus goes when the dialog closes. The element that had it may
	 * be gone or hidden by now (the media modal hides its upload button once
	 * the upload is done), so fall back to the selected attachment or the
	 * open media modal.
	 *
	 * @return {?HTMLElement} Something visible to focus, if anything.
	 */
	function focusTarget() {
		const visible = function ( el ) {
			return el && document.contains( el ) && null !== el.offsetParent;
		};
		if ( visible( returnFocus ) ) {
			return returnFocus;
		}
		return (
			[
				...document.querySelectorAll(
					'.media-modal .attachment.details, .media-modal'
				),
			].find( visible ) || null
		);
	}

	/**
	 * Add an upload to the queue, once.
	 *
	 * @param {number|string} id Attachment ID.
	 */
	function queue( id ) {
		id = parseInt( id, 10 );
		if ( ! id || seen.has( id ) ) {
			return;
		}
		seen.add( id );
		waiting.push( id );
		total++;
		if ( ! busy ) {
			next();
		} else {
			updateCount();
		}
	}

	/**
	 * Show the next waiting image, or close when none are left.
	 */
	function next() {
		const id = waiting.shift();

		if ( ! id ) {
			busy = false;
			total = 0;
			// Before close(): its close event fires later, and must not reopen.
			required = false;
			if ( dialog && dialog.open ) {
				dialog.close();
			}
			const target = focusTarget();
			if ( target ) {
				target.focus();
			}
			returnFocus = null;
			return;
		}

		if ( ! busy ) {
			returnFocus = document.body.ownerDocument.activeElement;
		}
		busy = true;
		setLoading( true );

		window.wp
			.apiFetch( { path: config.path + id } )
			.then( function ( data ) {
				setLoading( false );
				show( data );
			} )
			// Not an image, or not ours to edit: nothing to ask, and it
			// doesn't count towards "Image X of Y".
			.catch( function () {
				setLoading( false );
				total = Math.max( 0, total - 1 );
				next();
			} );
	}

	/**
	 * The dialog, built once.
	 *
	 * @return {HTMLDialogElement} The dialog.
	 */
	function build() {
		if ( dialog ) {
			return dialog;
		}

		dialog = document.createElement( 'dialog' );
		dialog.className = 'lwtv-ai-prompt';
		dialog.setAttribute( 'aria-labelledby', 'lwtv-ai-prompt-title' );
		dialog.innerHTML =
			'<style>' +
			'.lwtv-ai-prompt{max-width:32rem;width:calc(100% - 2rem);border:0;border-radius:4px;padding:1.5rem;box-shadow:0 8px 32px rgba(0,0,0,.3)}' +
			'.lwtv-ai-prompt::backdrop{background:rgba(0,0,0,.6)}' +
			'.lwtv-ai-prompt h2{margin:0 0 .25rem;font-size:1.25rem}' +
			'.lwtv-ai-prompt .lwtv-ai-prompt__count{margin:0 0 1rem;color:#50575e}' +
			'.lwtv-ai-prompt .lwtv-ai-prompt__file{display:flex;gap:1rem;align-items:center;margin-bottom:1rem;word-break:break-all}' +
			'.lwtv-ai-prompt .lwtv-ai-prompt__file img{width:80px;height:80px;object-fit:cover;flex:none}' +
			'.lwtv-ai-prompt .lwtv-ai-warning{border-left:4px solid #dba617;padding-left:8px}' +
			'.lwtv-ai-prompt fieldset{border:0;margin:0 0 1rem;padding:0;min-width:0}' +
			'.lwtv-ai-prompt fieldset label{margin-right:1em}' +
			'.lwtv-ai-prompt .lwtv-ai-prompt__attr input{width:100%}' +
			'.lwtv-ai-prompt .lwtv-ai-prompt__error{color:#d63638}' +
			'.lwtv-ai-prompt .lwtv-ai-prompt__actions{display:flex;gap:.5rem;justify-content:flex-end;margin-top:1rem}' +
			'</style>' +
			'<form method="dialog">' +
			'<h2 id="lwtv-ai-prompt-title"></h2>' +
			'<p class="lwtv-ai-prompt__count"></p>' +
			'<div class="lwtv-ai-prompt__file"><img alt="" /><strong></strong></div>' +
			'<p class="lwtv-ai-warning" id="lwtv-ai-prompt-warning"></p>' +
			'<fieldset><legend class="screen-reader-text"></legend></fieldset>' +
			'<p class="lwtv-ai-prompt__attr"><label for="lwtv-ai-prompt-attribution"></label><br /><input type="text" id="lwtv-ai-prompt-attribution" /><span class="description"></span></p>' +
			'<p class="lwtv-ai-prompt__error" role="alert"></p>' +
			'<div class="lwtv-ai-prompt__actions">' +
			'<button type="button" class="button" value="skip"></button>' +
			'<button type="submit" class="button button-primary" value="save" disabled></button>' +
			'</div>' +
			'</form>';

		const fieldset = dialog.querySelector( 'fieldset' );
		fieldset.querySelector( 'legend' ).textContent = i18n.question;
		[
			[ 'yes', i18n.yes ],
			[ 'no', i18n.no ],
			[ 'unsure', i18n.unsure ],
		].forEach( function ( pair ) {
			const label = document.createElement( 'label' );
			const input = document.createElement( 'input' );
			input.type = 'radio';
			input.name = 'lwtv-ai-prompt-answer';
			input.value = pair[ 0 ];
			label.appendChild( input );
			label.appendChild( document.createTextNode( ' ' + pair[ 1 ] ) );
			fieldset.appendChild( label );
		} );

		dialog.querySelector( 'h2' ).textContent = i18n.question;
		dialog.querySelector( '.lwtv-ai-prompt__attr label' ).textContent =
			i18n.attribution;
		dialog.querySelector(
			'.lwtv-ai-prompt__attr .description'
		).textContent = i18n.attributionHelp;
		dialog.querySelector( 'button[value="skip"]' ).textContent = i18n.skip;
		dialog.querySelector( 'button[value="save"]' ).textContent = i18n.save;

		const save = dialog.querySelector( 'button[value="save"]' );
		fieldset.addEventListener( 'change', function () {
			save.disabled = false;
		} );

		dialog
			.querySelector( 'button[value="skip"]' )
			.addEventListener( 'click', skip );

		// Escape: skip this one and keep the queue going, unless it's flagged.
		dialog.addEventListener( 'cancel', function ( event ) {
			event.preventDefault();
			skip();
		} );

		// A flagged image: stop Escape at the key, before the browser turns it
		// into a cancel. Without a click or keypress since the dialog opened,
		// that cancel can't be refused.
		dialog.addEventListener( 'keydown', function ( event ) {
			if ( required && 'Escape' === event.key ) {
				event.preventDefault();
			}
		} );

		// Should a close get through anyway (a browser that ignores the
		// above), a flagged image still needs its answer, so reopen.
		dialog.addEventListener( 'close', function () {
			if ( required ) {
				dialog.showModal();
				dialog.querySelector( 'fieldset input' ).focus();
			}
		} );

		dialog
			.querySelector( 'form' )
			.addEventListener( 'submit', function ( event ) {
				event.preventDefault();
				submit();
			} );

		document.body.appendChild( dialog );
		return dialog;
	}

	/**
	 * "2 of 5", when more than one is waiting.
	 */
	function updateCount() {
		if ( ! dialog ) {
			return;
		}
		const done = total - waiting.length;
		dialog.querySelector( '.lwtv-ai-prompt__count' ).textContent =
			total > 1
				? i18n.count.replace( '%1$d', done ).replace( '%2$d', total )
				: '';
	}

	/**
	 * Fill the dialog for one image and open it.
	 *
	 * @param {Object} data The route's payload.
	 */
	function show( data ) {
		const box = build();
		const img = box.querySelector( '.lwtv-ai-prompt__file img' );
		const warning = box.querySelector( '.lwtv-ai-warning' );
		const fieldset = box.querySelector( 'fieldset' );

		box.dataset.id = data.id;
		img.src = data.thumb || '';
		img.hidden = ! data.thumb;
		box.querySelector( '.lwtv-ai-prompt__file strong' ).textContent =
			data.filename || data.title;

		warning.textContent = data.warning
			? i18n.warning.replace( '%s', data.warning )
			: '';
		warning.hidden = ! data.warning;
		required = !! data.warning;
		// Not the hidden attribute: core's .button display rule overrides it.
		box.querySelector( 'button[value="skip"]' ).style.display = required
			? 'none'
			: '';
		if ( data.warning ) {
			fieldset.setAttribute( 'aria-describedby', warning.id );
		} else {
			fieldset.removeAttribute( 'aria-describedby' );
		}

		fieldset.querySelectorAll( 'input' ).forEach( function ( input ) {
			input.checked = input.value === data.answer;
		} );
		box.querySelector( 'button[value="save"]' ).disabled = ! data.answer;
		box.querySelector( '#lwtv-ai-prompt-attribution' ).value =
			data.attribution || '';
		box.querySelector( '.lwtv-ai-prompt__error' ).textContent = '';
		updateCount();

		// The media modal hides every other child of <body> from screen
		// readers when it opens, and that includes this dialog.
		box.removeAttribute( 'aria-hidden' );
		if ( ! box.open ) {
			box.showModal();
		}
		fieldset.querySelector( 'input' ).focus();
	}

	/**
	 * Bring the media modal's sidebar up to date after a save.
	 *
	 * The sidebar's fields came from the upload response, before the answer.
	 * Core saves that whole form on any change, so a stale, empty Attribution
	 * there would overwrite the one just saved here.
	 *
	 * @param {Object} saved The route's payload after saving.
	 */
	function syncSidebar( saved ) {
		const prefix = 'attachments[' + saved.id + ']';

		document
			.querySelectorAll( '[name="' + prefix + '[lwtv_ai_answer]"]' )
			.forEach( function ( input ) {
				input.checked = input.value === saved.answer;
			} );
		document
			.querySelectorAll( '[name="' + prefix + '[lwtv_attribution]"]' )
			.forEach( function ( input ) {
				input.value = saved.attribution || '';
			} );

		// Refresh the model too, so a sidebar drawn later gets fresh fields.
		if ( window.wp.media && window.wp.media.attachment ) {
			window.wp.media
				.attachment( saved.id )
				.fetch()
				.catch( function () {} );
		}
	}

	/**
	 * Save this image's answer, then move on.
	 */
	function submit() {
		const box = dialog;
		const checked = box.querySelector( 'fieldset input:checked' );

		if ( ! checked ) {
			return;
		}

		const save = box.querySelector( 'button[value="save"]' );
		const error = box.querySelector( '.lwtv-ai-prompt__error' );

		save.disabled = true;
		error.textContent = '';
		setLoading( true );

		window.wp
			.apiFetch( {
				path: config.path + box.dataset.id,
				method: 'POST',
				data: {
					answer: checked.value,
					attribution: box.querySelector(
						'#lwtv-ai-prompt-attribution'
					).value,
				},
			} )
			.then( function ( saved ) {
				setLoading( false );
				syncSidebar( saved );
				next();
			} )
			.catch( function ( response ) {
				setLoading( false );
				save.disabled = false;
				error.textContent =
					( response && response.message ) || i18n.failed;
			} );
	}

	/**
	 * Is this request a new upload, rather than an edit of one?
	 *
	 * @param {Object} options apiFetch options.
	 * @return {boolean} True for POST /wp/v2/media with no ID after it.
	 */
	function isUpload( options ) {
		const method = ( options.method || 'GET' ).toUpperCase();
		const target = options.path || options.url || '';
		return 'POST' === method && /\/wp\/v2\/media\/?(\?|$)/.test( target );
	}

	// 1. Block editor: direct uploads go through apiFetch.
	if ( window.wp && window.wp.apiFetch ) {
		window.wp.apiFetch.use( function ( options, nextMiddleware ) {
			const result = nextMiddleware( options );
			if ( isUpload( options ) ) {
				result
					.then( function ( response ) {
						if ( response && 'image' === response.media_type ) {
							queue( response.id );
						}
					} )
					// A failed upload is the editor's to report, not ours.
					.catch( function () {} );
			}
			return result;
		} );
	}

	// 2. Media modal: every upload's attachment passes through this queue.
	if ( window.wp && window.wp.Uploader && window.wp.Uploader.queue ) {
		window.wp.Uploader.queue.on( 'add', function ( attachment ) {
			attachment.on( 'change:uploading', function () {
				if (
					! attachment.get( 'uploading' ) &&
					attachment.get( 'id' ) &&
					'image' === attachment.get( 'type' )
				) {
					queue( attachment.get( 'id' ) );
				}
			} );
		} );
	}

	// 3. Media → Add New: the classic plupload uploader answers with the ID.
	if ( window.jQuery ) {
		window.jQuery( function () {
			if (
				window.uploader &&
				'function' === typeof window.uploader.bind
			) {
				window.uploader.bind(
					'FileUploaded',
					function ( up, file, response ) {
						if (
							! /^image\//.test( ( file && file.type ) || '' )
						) {
							return;
						}
						const match = String(
							( response && response.response ) || ''
						).match( /^(?:<pre>)?(\d+)(?:<\/pre>)?$/ );
						if ( match ) {
							queue( match[ 1 ] );
						}
					}
				);
			}
		} );
	}
} )();
