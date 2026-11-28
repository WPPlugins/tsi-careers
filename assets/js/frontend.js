/**
 * TSI Careers front end: filters, apply pre-fill, uploads and AJAX submit.
 * Every widget on the page is initialised separately from its own config.
 */
( function () {
	'use strict';

	function fmt( str ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var i = 0;
		return String( str ).replace( /%(\d+\$)?[sd]/g, function () {
			var value = args[ i++ ];
			return undefined === value ? '' : value;
		} );
	}

	function formatBytes( bytes ) {
		if ( bytes < 1024 ) { return bytes + ' B'; }
		if ( bytes < 1048576 ) { return Math.round( bytes / 1024 ) + ' KB'; }
		return ( bytes / 1048576 ).toFixed( 1 ) + ' MB';
	}

	function prefersReducedMotion() {
		return window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	}

	function init( wrap ) {
		if ( wrap.getAttribute( 'data-tsicar-ready' ) ) { return; }
		wrap.setAttribute( 'data-tsicar-ready', '1' );

		var config = {};
		try { config = JSON.parse( wrap.getAttribute( 'data-tsicar-config' ) || '{}' ); } catch ( e ) { config = {}; }
		var t = config.i18n || {};
		var state = { files: [], started: Date.now() };

		function one( name ) { return wrap.querySelector( '[data-tsicar-' + name + ']' ); }
		function all( name ) { return Array.prototype.slice.call( wrap.querySelectorAll( '[data-tsicar-' + name + ']' ) ); }

		var form = one( 'form' );
		var errorBox = one( 'error' );
		var submitBtn = one( 'submit' );
		var success = one( 'success' );
		var summary = one( 'selected' );
		var jobIdField = one( 'job-id' );
		var roleSelect = one( 'role' );
		var dropzone = one( 'dropzone' );
		var fileInput = one( 'file-input' );
		var fileList = one( 'file-list' );
		var fileError = one( 'file-error' );

		/* ---------- Filters ---------- */
		var filterButtons = all( 'filter' );
		var cards = Array.prototype.slice.call( wrap.querySelectorAll( '.tsicar-job' ) );
		filterButtons.forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				var filter = btn.getAttribute( 'data-tsicar-filter' );
				filterButtons.forEach( function ( b ) {
					var on = b === btn;
					b.classList.toggle( 'is-active', on );
					b.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
				} );
				cards.forEach( function ( card ) {
					card.hidden = ! ( 'all' === filter || card.getAttribute( 'data-type' ) === filter );
				} );
			} );
		} );

		/* ---------- Read more ---------- */
		all( 'toggle' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				var panel = document.getElementById( btn.getAttribute( 'aria-controls' ) );
				if ( ! panel ) { return; }
				var open = ! panel.hidden;
				panel.hidden = open;
				btn.setAttribute( 'aria-expanded', open ? 'false' : 'true' );
				btn.textContent = open ? t.readMore : t.hideDesc;
			} );
		} );

		/* ---------- Selected job ---------- */
		function setJob( id, title ) {
			if ( jobIdField ) { jobIdField.value = id || ''; }
			if ( roleSelect ) { roleSelect.value = id || ''; }
			if ( summary ) { summary.textContent = title ? fmt( t.applyingFor, title ) : t.general; }
		}

		all( 'apply' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				setJob( btn.getAttribute( 'data-job-id' ), btn.getAttribute( 'data-job-title' ) );
				var card = form ? form.closest( '.tsicar-card' ) : null;
				if ( card ) { card.scrollIntoView( { behavior: prefersReducedMotion() ? 'auto' : 'smooth', block: 'start' } ); }
			} );
		} );

		if ( roleSelect ) {
			roleSelect.addEventListener( 'change', function () {
				var opt = roleSelect.options[ roleSelect.selectedIndex ];
				setJob( opt.value, opt.value ? opt.getAttribute( 'data-title' ) : '' );
			} );
		}

		if ( ! form ) { return; }

		/* ---------- Errors ---------- */
		function showError( message ) {
			errorBox.textContent = message;
			errorBox.hidden = false;
			errorBox.scrollIntoView( { behavior: prefersReducedMotion() ? 'auto' : 'smooth', block: 'center' } );
		}

		/* ---------- Files ---------- */
		function addFiles( list ) {
			var problem = '';
			Array.prototype.forEach.call( list, function ( file ) {
				var ext = ( file.name.split( '.' ).pop() || '' ).toLowerCase();
				if ( state.files.length >= config.maxFiles ) {
					problem = problem || fmt( t.tooMany, config.maxFiles );
				} else if ( -1 === ( config.extensions || [] ).indexOf( ext ) ) {
					problem = problem || fmt( t.badType, file.name );
				} else if ( file.size > config.maxFileSize ) {
					problem = problem || fmt( t.tooLarge, file.name, t.maxSizeLabel );
				} else {
					state.files.push( file );
				}
			} );
			fileError.textContent = problem;
			fileError.hidden = ! problem;
			renderFiles();
		}

		function renderFiles() {
			fileList.textContent = '';
			state.files.forEach( function ( file, index ) {
				var item = document.createElement( 'li' );
				item.className = 'tsicar-file';

				var meta = document.createElement( 'span' );
				meta.className = 'tsicar-file__meta';
				var name = document.createElement( 'span' );
				name.className = 'tsicar-file__name';
				name.textContent = file.name;
				var size = document.createElement( 'span' );
				size.className = 'tsicar-file__size';
				size.textContent = formatBytes( file.size );
				meta.appendChild( name );
				meta.appendChild( size );

				var remove = document.createElement( 'button' );
				remove.type = 'button';
				remove.className = 'tsicar-file__remove';
				remove.setAttribute( 'aria-label', t.remove + ': ' + file.name );
				remove.textContent = '×';
				remove.addEventListener( 'click', function () {
					state.files.splice( index, 1 );
					renderFiles();
				} );

				item.appendChild( meta );
				item.appendChild( remove );
				fileList.appendChild( item );
			} );
		}

		if ( dropzone && fileInput ) {
			dropzone.addEventListener( 'click', function () { fileInput.click(); } );
			dropzone.addEventListener( 'keydown', function ( e ) {
				if ( 'Enter' === e.key || ' ' === e.key ) {
					e.preventDefault();
					fileInput.click();
				}
			} );
			[ 'dragenter', 'dragover' ].forEach( function ( type ) {
				dropzone.addEventListener( type, function ( e ) {
					e.preventDefault();
					dropzone.classList.add( 'is-dragover' );
				} );
			} );
			[ 'dragleave', 'drop' ].forEach( function ( type ) {
				dropzone.addEventListener( type, function ( e ) {
					e.preventDefault();
					dropzone.classList.remove( 'is-dragover' );
				} );
			} );
			dropzone.addEventListener( 'drop', function ( e ) { addFiles( e.dataTransfer.files ); } );
			fileInput.addEventListener( 'change', function () {
				addFiles( fileInput.files );
				fileInput.value = '';
			} );
		}

		/* ---------- Eligibility pre-check (the server checks again) ---------- */
		function eligibility() {
			var elig = config.eligibility || {};
			var country = form.elements.country;
			var phone = form.elements.phone;

			if ( config.country && country && country.value.trim().toLowerCase() !== config.country.trim().toLowerCase() ) {
				return elig.country || '';
			}
			if ( config.phoneCode && phone && 0 !== phone.value.replace( /[\s\-().]/g, '' ).indexOf( config.phoneCode ) ) {
				return elig.phone || '';
			}
			return '';
		}

		/* ---------- Submit ---------- */
		// A fresh nonce is requested when the form is sent, so cached pages never carry a stale one.
		function fetchNonce() {
			var body = new FormData();
			body.append( 'action', 'tsicar_nonce' );
			return fetch( config.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' } )
				.then( function ( res ) { return res.json(); } )
				.then( function ( json ) {
					if ( json && json.success && json.data && json.data.nonce ) { return json.data.nonce; }
					throw new Error( 'nonce' );
				} );
		}

		function setBusy( busy ) {
			submitBtn.disabled = busy;
			submitBtn.textContent = busy ? t.sending : t.send;
		}

		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			errorBox.hidden = true;

			if ( ! form.checkValidity() ) {
				form.reportValidity();
				return;
			}
			var problem = eligibility();
			if ( problem ) {
				showError( problem );
				return;
			}

			var data = new FormData( form );
			data.append( 'action', 'tsicar_submit' );
			data.append( 'tsicar_elapsed', String( Math.round( ( Date.now() - state.started ) / 1000 ) ) );
			state.files.forEach( function ( file ) { data.append( 'attachments[]', file ); } );

			setBusy( true );
			fetchNonce()
				.then( function ( nonce ) {
					data.append( '_tsicar_nonce', nonce );
					return fetch( config.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' } );
				} )
				.then( function ( res ) { return res.json().catch( function () { return null; } ); } )
				.then( function ( json ) {
					setBusy( false );
					if ( json && json.success ) {
						form.hidden = true;
						success.hidden = false;
						success.focus();
						state.files = [];
						return;
					}
					showError( json && json.data && json.data.message ? json.data.message : t.genericError );
				} )
				.catch( function () {
					setBusy( false );
					showError( t.networkError );
				} );
		} );

		var reset = one( 'reset' );
		if ( reset ) {
			reset.addEventListener( 'click', function () {
				form.reset();
				state.files = [];
				state.started = Date.now();
				renderFiles();
				setJob( '', '' );
				success.hidden = true;
				form.hidden = false;
			} );
		}
	}

	function initAll( scope ) {
		Array.prototype.forEach.call( ( scope || document ).querySelectorAll( '.tsicar-wrap' ), init );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', function () { initAll( document ); } );
	} else {
		initAll( document );
	}

	// Elementor renders widgets after page load (editor and preview).
	if ( window.jQuery ) {
		window.jQuery( window ).on( 'elementor/frontend/init', function () {
			if ( window.elementorFrontend && window.elementorFrontend.hooks ) {
				window.elementorFrontend.hooks.addAction( 'frontend/element_ready/tsi_careers.default', function ( $scope ) {
					initAll( $scope[ 0 ] );
				} );
			}
		} );
	}
}() );
