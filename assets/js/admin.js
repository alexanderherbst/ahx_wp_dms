/**
 * AHX DMS admin scripts: drag & drop upload and version upload.
 * Vanilla JS, no external dependencies.
 *
 * @package AHX\DMS
 */
( function () {
	'use strict';

	if ( typeof window.ahxDms === 'undefined' ) {
		return;
	}
	var cfg = window.ahxDms;

	document.querySelectorAll( '.ahx-dms-type-form' ).forEach( function ( form ) {
		var types = JSON.parse( form.dataset.typeDefinitions );
		var editable = form.dataset.typeEditable === '1';
		var refresh = function () {
			window.ahxDmsTypeFields.update( form, types, editable );
		};
		form.elements.document_type.addEventListener( 'change', refresh );
		refresh();
	} );

	function uploadFile( file, extra, onDone ) {
		var data = new FormData();
		data.append( 'file', file, file.name );
		Object.keys( extra || {} ).forEach( function ( key ) {
			data.append( key, extra[ key ] );
		} );

		return fetch( cfg.restUrl + '/documents', {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': cfg.restNonce },
			body: data
		} )
			.then( function ( response ) {
				return response.json().then( function ( json ) {
					onDone( response.ok, json );
				} );
			} )
			.catch( function () {
				onDone( false, {} );
			} );
	}

	/* ------------------------------------------------------------------
	 * Capture page: drop zone
	 * ---------------------------------------------------------------- */
	var dropzone = document.getElementById( 'ahx-dms-dropzone' );
	var fileInput = document.getElementById( 'ahx-dms-file-input' );
	var list = document.getElementById( 'ahx-dms-upload-list' );
	var categorySelect = document.getElementById( 'ahx-dms-upload-category' );
	var visibilitySelect = document.getElementById( 'ahx-dms-upload-visibility' );

	function addListItem( name ) {
		var item = document.createElement( 'li' );
		item.className = 'ahx-dms-upload-item';
		var label = document.createElement( 'span' );
		label.textContent = name;
		var status = document.createElement( 'span' );
		status.className = 'ahx-dms-upload-status';
		status.textContent = cfg.i18n.uploading;
		item.appendChild( label );
		item.appendChild( status );
		list.appendChild( item );
		return status;
	}

	function handleFiles( files ) {
		Array.prototype.forEach.call( files, function ( file ) {
			var status = addListItem( file.name );
			if ( file.size > cfg.maxBytes ) {
				status.textContent = cfg.i18n.tooLarge;
				status.classList.add( 'is-error' );
				return;
			}
			var extra = {};
			if ( categorySelect && categorySelect.value !== '0' ) {
				extra.categories = categorySelect.value;
			}
			if ( visibilitySelect ) {
				extra.visibility = visibilitySelect.value;
			}
			uploadFile( file, extra, function ( ok, json ) {
				if ( ok ) {
					status.textContent = cfg.i18n.done;
					status.classList.add( 'is-done' );
					if ( json.duplicate_of && json.duplicate_of.length > 0 ) {
						status.textContent += ' (' + cfg.i18n.duplicateHint + json.duplicate_of.join( ', #' ) + ')';
					}
					if ( json.edit_url ) {
						var link = document.createElement( 'a' );
						link.href = json.edit_url;
						link.textContent = '#' + json.id;
						status.appendChild( document.createTextNode( ' ' ) );
						status.appendChild( link );
					}
				} else {
					status.textContent = ( json && json.message ) ? json.message : cfg.i18n.failed;
					status.classList.add( 'is-error' );
				}
			} );
		} );
	}

	if ( dropzone && fileInput && list ) {
		dropzone.addEventListener( 'click', function () {
			fileInput.click();
		} );
		dropzone.addEventListener( 'keydown', function ( event ) {
			if ( event.key === 'Enter' || event.key === ' ' ) {
				event.preventDefault();
				fileInput.click();
			}
		} );
		fileInput.addEventListener( 'change', function () {
			handleFiles( fileInput.files );
			fileInput.value = '';
		} );
		[ 'dragenter', 'dragover' ].forEach( function ( type ) {
			dropzone.addEventListener( type, function ( event ) {
				event.preventDefault();
				dropzone.classList.add( 'is-dragover' );
			} );
		} );
		[ 'dragleave', 'drop' ].forEach( function ( type ) {
			dropzone.addEventListener( type, function ( event ) {
				event.preventDefault();
				dropzone.classList.remove( 'is-dragover' );
			} );
		} );
		dropzone.addEventListener( 'drop', function ( event ) {
			if ( event.dataTransfer && event.dataTransfer.files ) {
				handleFiles( event.dataTransfer.files );
			}
		} );
	}

	/* ------------------------------------------------------------------
	 * Document page: new version upload
	 * ---------------------------------------------------------------- */
	var versionWrap = document.getElementById( 'ahx-dms-version-upload' );
	if ( versionWrap ) {
		var versionFile = document.getElementById( 'ahx-dms-version-file' );
		var versionSubmit = document.getElementById( 'ahx-dms-version-submit' );
		var versionStatus = document.getElementById( 'ahx-dms-version-status' );
		var documentId = versionWrap.getAttribute( 'data-document-id' );

		versionSubmit.addEventListener( 'click', function () {
			if ( ! versionFile.files || versionFile.files.length === 0 ) {
				return;
			}
			var file = versionFile.files[ 0 ];
			if ( file.size > cfg.maxBytes ) {
				versionStatus.textContent = cfg.i18n.tooLarge;
				return;
			}
			versionStatus.textContent = cfg.i18n.uploading;
			var data = new FormData();
			data.append( 'file', file, file.name );
			fetch( cfg.restUrl + '/documents/' + documentId + '/versions', {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'X-WP-Nonce': cfg.restNonce },
				body: data
			} )
				.then( function ( response ) {
					return response.json().then( function ( json ) {
						if ( response.ok ) {
							window.location.reload();
						} else {
							versionStatus.textContent = ( json && json.message ) ? json.message : cfg.i18n.failed;
						}
					} );
				} )
				.catch( function () {
					versionStatus.textContent = cfg.i18n.failed;
				} );
		} );
	}
}() );
