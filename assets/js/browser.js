( function () {
	'use strict';

	document.querySelectorAll( '.ahx-dms-browser' ).forEach( function ( root, instance ) {
		const $ = ( selector ) => root.querySelector( selector );
		const strings = $( '.ahx-strings' ).dataset;
		const status = $( '.ahx-dms-status' );
		const state = { folder: 0, view: 'documents', page: 1, pages: 0, search: '', filters: {}, folders: [], fields: [], types: {}, typeRevisions: {}, terms: {}, documents: [], selected: null, request: 0 };
		const metadata = [ 'title', 'doc_date', 'reference', 'amount', 'currency', 'due_date', 'notes' ];
		const termKinds = { category: 'categories', tag: 'tags', correspondent: 'correspondents' };
		const collapsedFolders = new Set();
		let session;
		let uploading = false;
		let previewRequest = 0;
		let previewController;
		let previewObjectUrl;
		let saving = false;
		let primaryRequest = 0;
		let primaryLoaded = false;

		function message( text, target = status ) {
			target.textContent = text;
		}

		function feedback( element ) {
			return element.querySelector( '.ahx-feedback' );
		}

		function selectedTerms( form ) {
			return Array.from( form.querySelectorAll( 'input[name="terms"]:checked' ), ( input ) => Number( input.value ) );
		}

		function hasUnsavedChanges() {
			if ( ! state.selected || ! session.edit ) {
				return false;
			}
			const metadataChanged = Array.from( $( '.ahx-edit' ).querySelectorAll( '[data-initial-value]' ) )
				.some( ( control ) => control.value !== control.dataset.initialValue );
			const termsChanged = Array.from( root.querySelectorAll( '.ahx-term-edit' ) ).some( ( form ) => {
				const actual = selectedTerms( form ).sort( ( a, b ) => a - b );
				const expected = JSON.parse( form.dataset.initial || '[]' ).sort( ( a, b ) => a - b );
				return JSON.stringify( actual ) !== JSON.stringify( expected ) ||
					( form.elements.new_correspondent && form.elements.new_correspondent.value.trim() !== '' );
			} );
			const primary = $( '.ahx-primary-edit' ).elements.primary;
			const primaryChanged = primary.dataset.initialValue !== undefined && primary.value !== primary.dataset.initialValue;
			return metadataChanged || termsChanged || primaryChanged;
		}

		function hasHiddenChanges( form ) {
			return Array.from( form.querySelectorAll( '[data-initial-value]' ) ).some( ( control ) =>
				control.disabled && control.closest( '[data-type-field]' ) && control.value !== control.dataset.initialValue
			);
		}

		function mayLeaveDocument() {
			if ( saving ) {
				message( strings.saving, $( '.ahx-details-feedback' ) );
				return false;
			}
			return ! hasUnsavedChanges() || window.confirm( strings.unsaved );
		}

		function freezeDetails() {
			const controls = Array.from( $( '.ahx-details' ).querySelectorAll( 'input, select, textarea, button' ) )
				.map( ( control ) => [ control, control.disabled ] );
			controls.forEach( ( [ control ] ) => { control.disabled = true; } );
			return () => {
				controls.forEach( ( [ control, disabled ] ) => { control.disabled = disabled; } );
				syncPrimaryEnabled();
			};
		}

		function syncPrimaryEnabled() {
			const form = $( '.ahx-primary-edit' );
			form.elements.primary.disabled = ! primaryLoaded || ! session.edit || saving;
			form.querySelector( 'button' ).disabled = ! primaryLoaded || ! session.edit || saving;
		}

		function renderPrimaryOptions( doc, selectedId ) {
			const select = $( '.ahx-primary-edit' ).elements.primary;
			const none = select.options[ 0 ];
			select.replaceChildren( none );
			( doc.correspondents || [] ).forEach( ( term ) => {
				const option = document.createElement( 'option' );
				option.value = String( term.id );
				option.textContent = term.name;
				select.append( option );
			} );
			if ( selectedId !== '0' && ! Array.from( select.options ).some( ( option ) => option.value === selectedId ) ) {
				const unavailable = document.createElement( 'option' );
				unavailable.value = selectedId;
				unavailable.textContent = strings.primaryUnavailable;
				select.append( unavailable );
			}
			select.value = selectedId;
		}

		async function loadPrimary( doc ) {
			const requestId = ++primaryRequest;
			const form = $( '.ahx-primary-edit' );
			primaryLoaded = false;
			delete form.elements.primary.dataset.initialValue;
			delete form.dataset.expected;
			syncPrimaryEnabled();
			message( '', feedback( form ) );
			try {
				const result = await request( `documents/${ doc.id }/primary-correspondent` );
				if ( state.selected !== doc || requestId !== primaryRequest ) {
					return;
				}
				if ( ! Number.isSafeInteger( result.primary ) || result.primary < 0 || typeof result.unavailable !== 'boolean' || ! /^[a-f0-9]{64}$/.test( result.revision ) ) {
					throw new Error( strings.failed );
				}
				renderPrimaryOptions( doc, String( result.primary ) );
				form.elements.primary.dataset.initialValue = String( result.primary );
				form.dataset.expected = result.revision;
				primaryLoaded = true;
				syncPrimaryEnabled();
				if ( result.unavailable ) {
					message( strings.primaryUnavailable, feedback( form ) );
				}
			} catch ( error ) {
				if ( state.selected === doc && requestId === primaryRequest ) {
					showError( error, feedback( form ) );
				}
			}
		}

		window.addEventListener( 'beforeunload', ( event ) => {
			if ( saving || hasUnsavedChanges() ) {
				event.preventDefault();
				event.returnValue = '';
			}
		} );

		function urlFor( path, params ) {
			const url = new URL( session.rest, window.location.href );
			if ( url.searchParams.has( 'rest_route' ) ) {
				url.searchParams.set( 'rest_route', url.searchParams.get( 'rest_route' ).replace( /\/$/, '' ) + '/' + path );
			} else {
				url.pathname = url.pathname.replace( /\/$/, '' ) + '/' + path;
			}
			Object.entries( params || {} ).forEach( ( [ key, value ] ) => url.searchParams.set( key, value ) );
			return url;
		}

		async function request( path, options = {}, params = {} ) {
			const headers = new Headers( options.headers || {} );
			headers.set( 'X-WP-Nonce', session.nonce );
			const response = await fetch( urlFor( path, params ), { ...options, headers, credentials: 'same-origin', cache: 'no-store' } );
			const data = await response.json();
			if ( ! response.ok ) {
				throw new Error( typeof data.message === 'string' ? data.message : strings.failed );
			}
			return data;
		}

		function json( method, data ) {
			return { method, headers: { 'Content-Type': 'application/json' }, body: JSON.stringify( data ) };
		}

		function showError( error, target = status ) {
			message( error.message || strings.failed, target );
		}

		function renderFolders() {
			const nav = $( '.ahx-folders' );
			const target = $( '.ahx-target' );
			nav.replaceChildren();
			target.replaceChildren();
			const visited = new Set();
			function appendChildren( parent, list, depth ) {
				state.folders.filter( ( folder ) => folder.parent === parent ).forEach( function ( folder ) {
					if ( visited.has( folder.id ) ) {
						return;
					}
					visited.add( folder.id );
					const item = document.createElement( 'li' );
					const row = document.createElement( 'div' );
					row.className = 'ahx-folder-row';
					const button = document.createElement( 'button' );
					button.type = 'button';
					button.className = 'ahx-folder-select';
					button.textContent = folder.name;
					if ( folder.id === state.folder ) {
						button.setAttribute( 'aria-current', 'true' );
					}
					button.addEventListener( 'click', () => selectFolder( folder.id ) );
					if ( session.edit ) {
						button.addEventListener( 'dragover', ( event ) => event.preventDefault() );
						button.addEventListener( 'drop', async function ( event ) {
							event.preventDefault();
							const id = Number( event.dataTransfer.getData( 'application/x-ahx-dms-document' ) );
							if ( ! state.documents.some( ( doc ) => doc.id === id ) ) {
								return;
							}
							try {
								await request( `folders/${ folder.id }/documents/${ id }`, { method: 'POST' } );
								if ( state.filters.folder_assignment && state.filters.folder_assignment !== 'all' ) {
									try {
										await loadDocuments();
									} catch ( error ) {
										message( strings.saved + ' ' + ( error.message || strings.failed ), $( '.ahx-folder-feedback' ) );
										return;
									}
								}
								message( strings.saved, $( '.ahx-folder-feedback' ) );
							} catch ( error ) {
								showError( error, $( '.ahx-folder-feedback' ) );
							}
						} );
					}
					row.append( button );
					item.append( row );
					const option = document.createElement( 'option' );
					option.value = String( folder.id );
					option.textContent = '\u00a0\u00a0'.repeat( depth ) + folder.name;
					target.append( option );
					const children = document.createElement( 'ul' );
					appendChildren( folder.id, children, depth + 1 );
					if ( children.children.length ) {
						const toggle = document.createElement( 'button' );
						const expanded = ! collapsedFolders.has( folder.id );
						children.id = `ahx-dms-folder-children-${ instance }-${ folder.id }`;
						children.hidden = ! expanded;
						row.dataset.expanded = String( expanded );
						button.classList.add( 'ahx-has-children' );
						toggle.type = 'button';
						toggle.className = 'ahx-folder-toggle';
						toggle.setAttribute( 'aria-label', strings.subfolders.replace( '%s', () => folder.name ) );
						toggle.setAttribute( 'aria-controls', children.id );
						toggle.setAttribute( 'aria-expanded', String( expanded ) );
						toggle.addEventListener( 'click', () => {
							const isExpanded = toggle.getAttribute( 'aria-expanded' ) === 'true';
							children.hidden = isExpanded;
							toggle.setAttribute( 'aria-expanded', String( ! isExpanded ) );
							row.dataset.expanded = String( ! isExpanded );
							if ( isExpanded ) {
								collapsedFolders.add( folder.id );
							} else {
								collapsedFolders.delete( folder.id );
							}
						} );
						row.append( toggle );
						item.append( children );
					}
					list.append( item );
				} );
			}
			const list = document.createElement( 'ul' );
			appendChildren( 0, list, 0 );
			nav.append( list );
			const selected = state.folders.find( ( folder ) => folder.id === state.folder );
			$( '.ahx-heading' ).textContent = state.view === 'emails' ? strings.emails : ( selected ? selected.name : strings.all );
			$( '.ahx-search-label' ).textContent = state.view === 'emails' ? strings.searchEmails : strings.searchDocuments;
			$( '.ahx-all' ).setAttribute( 'aria-pressed', String( state.view === 'documents' && ! state.folder ) );
			$( '.ahx-emails' ).setAttribute( 'aria-pressed', String( state.view === 'emails' ) );
			$( '.ahx-upload-panel' ).hidden = ! session.upload || state.view === 'emails';
			$( '.ahx-unlink' ).disabled = ! selected;
			$( '.ahx-rename-folder button' ).disabled = ! selected;
			$( '.ahx-delete-folder' ).disabled = ! selected;
			$( '.ahx-link' ).disabled = ! state.folders.length;
		}

		async function loadFolders() {
			const result = await request( 'folders' );
			state.folders = result.folders;
			collapsedFolders.forEach( ( id ) => {
				if ( ! state.folders.some( ( folder ) => folder.id === id ) ) {
					collapsedFolders.delete( id );
				}
			} );
			if ( state.folder && ! state.folders.some( ( folder ) => folder.id === state.folder ) ) {
				state.folder = 0;
			}
			renderFolders();
		}

		function addTermCheckbox( form, term, label ) {
			const wrapper = document.createElement( 'label' );
			const input = document.createElement( 'input' );
			input.type = 'checkbox';
			input.name = 'terms';
			input.value = String( term.id );
			input.disabled = ! session.edit;
			wrapper.append( input, document.createTextNode( ' ' + label ) );
			form.querySelector( '.ahx-term-options' ).append( wrapper );
		}

		async function loadTerms() {
			state.terms = await request( 'terms' );
			Object.entries( termKinds ).forEach( ( [ kind, key ] ) => {
				const select = $( '.ahx-search' ).elements[ kind ];
				const form = $( `.ahx-term-edit[data-kind="${ kind }"]` );
				state.terms[ key ].forEach( ( term ) => {
					const option = document.createElement( 'option' );
					option.value = String( term.id );
					const names = [ term.name ];
					const seen = new Set( [ term.id ] );
					let parent = term.parent;
					while ( parent && ! seen.has( parent ) ) {
						const ancestor = state.terms[ key ].find( ( item ) => item.id === parent );
						if ( ! ancestor ) {
							break;
						}
						seen.add( parent );
						names.unshift( ancestor.name );
						parent = ancestor.parent;
					}
					option.textContent = names.join( ' / ' );
					select.append( option );
					addTermCheckbox( form, term, names.join( ' / ' ) );
				} );
			} );
		}

		function renderActiveFilters() {
			const form = $( '.ahx-search' );
			const active = [ 'category', 'tag', 'correspondent', 'folder_assignment' ].filter( ( key ) => {
				const value = state.filters[ key ];
				return value && value !== '0' && value !== 'all';
			} ).map( ( key ) => {
				const control = form.elements[ key ];
				const option = Array.from( control.options ).find( ( item ) => item.value === state.filters[ key ] );
				return control.closest( 'label' ).firstChild.textContent.trim() + ': ' + ( option ? option.textContent : state.filters[ key ] );
			} );
			$( '.ahx-active-filters' ).textContent = active.length ? strings.activeFilters + ' ' + active.join( ' · ' ) : strings.noFilters;
			$( '.ahx-reset-filters' ).disabled = active.length === 0;
		}

		async function loadDocuments() {
			const sequence = ++state.request;
			const list = $( '.ahx-documents' );
			const loading = $( '.ahx-list-loading' );
			state.documents = [];
			list.replaceChildren();
			list.setAttribute( 'aria-busy', 'true' );
			loading.hidden = false;
			$( '.ahx-previous' ).disabled = true;
			$( '.ahx-next' ).disabled = true;
			let result;
			try {
				result = await request( 'documents', {}, { folder: state.folder, view: state.view, paged: state.page, per_page: 20, status: 'publish', q: state.search, ...state.filters } );
			} finally {
				if ( sequence === state.request ) {
					list.setAttribute( 'aria-busy', 'false' );
					loading.hidden = true;
				}
			}
			if ( sequence !== state.request ) {
				return;
			}
			state.documents = result.documents;
			state.pages = result.pages;
			list.replaceChildren();
			if ( ! result.documents.length ) {
				const item = document.createElement( 'li' );
				item.textContent = strings.empty;
				list.append( item );
			}
			result.documents.forEach( function ( doc ) {
				const item = document.createElement( 'li' );
				const button = document.createElement( 'button' );
				button.type = 'button';
				const title = document.createElement( 'span' );
				title.className = 'ahx-document-title';
				title.textContent = doc.title;
				button.append( title );
				const details = [];
				if ( doc.doc_date ) {
					details.push( strings.date + ': ' + doc.doc_date );
				}
				if ( doc.document_type && Object.prototype.hasOwnProperty.call( state.types, doc.document_type ) ) {
					details.push( strings.documentType + ': ' + state.types[ doc.document_type ].label );
				}
				if ( Array.isArray( doc.correspondents ) && doc.correspondents.length ) {
					details.push( strings.correspondent + ': ' + doc.correspondents.map( ( term ) => term.name ).join( ', ' ) );
				}
				if ( details.length ) {
					const summary = document.createElement( 'span' );
					summary.className = 'ahx-document-summary';
					summary.textContent = details.join( ' · ' );
					button.append( document.createTextNode( ' ' ), summary );
				}
				button.dataset.documentId = String( doc.id );
				button.setAttribute( 'aria-pressed', String( !! state.selected && state.selected.id === doc.id ) );
				button.addEventListener( 'click', () => {
					if ( selectDocument( doc ) && window.matchMedia( '(max-width: 800px)' ).matches ) {
						goTo( '.ahx-details-title' );
					}
				} );
				if ( session.edit ) {
					button.draggable = true;
					button.addEventListener( 'dragstart', ( event ) => {
						event.dataTransfer.setData( 'application/x-ahx-dms-document', String( doc.id ) );
						event.dataTransfer.effectAllowed = 'copy';
					} );
				}
				item.append( button );
				list.append( item );
			} );
			$( '.ahx-page' ).textContent = strings.page + ' ' + state.page + ' / ' + Math.max( 1, state.pages );
			$( '.ahx-previous' ).disabled = state.page <= 1;
			$( '.ahx-next' ).disabled = state.page >= state.pages;
		}

		function renderPreview( doc ) {
			const preview = $( '.ahx-preview' );
			const title = $( '.ahx-preview-title' );
			const previewMessage = $( '.ahx-preview-message' );
			const sequence = ++previewRequest;
			if ( previewController ) {
				previewController.abort();
				previewController = null;
			}
			preview.hidden = true;
			preview.removeAttribute( 'src' );
			preview.setAttribute( 'sandbox', '' );
			if ( previewObjectUrl ) {
				URL.revokeObjectURL( previewObjectUrl );
				previewObjectUrl = null;
			}
			title.hidden = ! doc;
			title.textContent = doc ? doc.title : '';
			previewMessage.hidden = false;
			previewMessage.textContent = doc ? strings.previewUnavailable : strings.previewSelect;
			const version = doc && doc.latest_version;
			const isEmail = version && typeof version.original_filename === 'string' && /\.eml$/i.test( version.original_filename );
			if ( version && ( isEmail || [ 'application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'text/plain' ].includes( version.mime_type ) ) ) {
				let url;
				let base;
				try {
					url = new URL( version.preview_url, window.location.href );
					base = new URL( session.preview_base, window.location.href );
				} catch ( error ) {
					if ( ! ( error instanceof TypeError ) ) {
						throw error;
					}
					previewMessage.textContent = strings.previewInvalid;
					return;
				}
				if ( url.origin !== base.origin || url.pathname !== base.pathname ||
					url.searchParams.get( 'action' ) !== 'ahx_dms_download' ||
					url.searchParams.get( 'disposition' ) !== 'inline' ) {
					previewMessage.textContent = strings.previewInvalid;
					return;
				}
				if ( ! isEmail && version.mime_type === 'application/pdf' ) {
					previewMessage.textContent = strings.previewLoading;
					previewController = new AbortController();
					fetch( url.href, { credentials: 'same-origin', cache: 'no-store', redirect: 'error', signal: previewController.signal } )
						.then( ( response ) => {
							if ( ! response.ok || ( response.headers.get( 'Content-Type' ) || '' ).split( ';' )[ 0 ].trim().toLowerCase() !== 'application/pdf' ) {
								throw new Error( strings.previewFailed );
							}
							return response.blob();
						} )
						.then( ( blob ) => {
							if ( sequence !== previewRequest ) {
								return;
							}
							previewController = null;
							previewObjectUrl = URL.createObjectURL( new Blob( [ blob ], { type: 'application/pdf' } ) );
							preview.removeAttribute( 'sandbox' );
							preview.src = previewObjectUrl;
							preview.hidden = false;
							previewMessage.hidden = true;
						} )
						.catch( ( error ) => {
							if ( sequence !== previewRequest ) {
								return;
							}
							previewController = null;
							previewMessage.textContent = strings.previewFailed;
							console.error( 'AHX DMS preview:', error );
						} );
					return;
				}
				preview.src = url.href;
				preview.hidden = false;
				previewMessage.hidden = true;
			}
		}

		async function selectFolder( id, view = 'documents', confirmed = false ) {
			if ( ! confirmed && ! mayLeaveDocument() ) {
				return;
			}
			state.folder = id;
			state.view = view;
			state.page = 1;
			state.selected = null;
			$( '.ahx-details' ).hidden = true;
			$( '.ahx-preview-nav' ).hidden = true;
			renderPreview( null );
			renderFolders();
			try {
				await loadDocuments();
				message( '' );
			} catch ( error ) {
				showError( error );
			}
		}

		function selectDocument( doc, returnTo = 0 ) {
			if ( ! mayLeaveDocument() ) {
				return false;
			}
			state.selected = doc;
			state.returnTo = returnTo;
			loadPrimary( doc );
			root.querySelectorAll( '.ahx-documents button' ).forEach( ( button ) => {
				button.setAttribute( 'aria-pressed', String( button.dataset.documentId === String( doc.id ) ) );
			} );
			$( '.ahx-details-title' ).textContent = doc.title;
			$( '.ahx-details-feedback' ).textContent = '';
			root.querySelectorAll( '.ahx-details .ahx-feedback' ).forEach( ( item ) => { item.textContent = ''; } );
			const form = $( '.ahx-edit' );
			const typeSelect = form.elements.document_type;
			typeSelect.querySelectorAll( '[data-missing-type]' ).forEach( ( option ) => option.remove() );
			if ( doc.document_type && ! Object.prototype.hasOwnProperty.call( state.types, doc.document_type ) ) {
				const missing = document.createElement( 'option' );
				missing.value = doc.document_type;
				missing.textContent = strings.typeMissing + ' ' + doc.document_type;
				missing.dataset.missingType = 'true';
				typeSelect.append( missing );
			}
			typeSelect.value = doc.document_type || '';
			typeSelect.dataset.initialValue = typeSelect.value;
			metadata.concat( [ 'retention_until' ] ).forEach( ( key ) => {
				const control = form.elements[ key ];
				control.value = doc[ key ] || '';
				control.dataset.initialValue = control.value;
			} );
			root.querySelectorAll( '.ahx-term-edit' ).forEach( ( termForm ) => {
				if ( termForm.elements.new_correspondent ) {
					termForm.elements.new_correspondent.value = '';
				}
				const assigned = new Set( ( doc[ termKinds[ termForm.dataset.kind ] ] || [] ).map( ( term ) => String( term.id ) ) );
				const controls = Array.from( termForm.querySelectorAll( 'input[name="terms"]' ) );
				const available = new Set( controls.map( ( input ) => input.value ) );
				const incomplete = Array.from( assigned ).some( ( id ) => ! available.has( id ) );
				termForm.dataset.incomplete = String( incomplete );
				termForm.dataset.expected = JSON.stringify( Array.from( assigned, Number ) );
				termForm.querySelector( 'button' ).disabled = incomplete;
				if ( incomplete ) {
					message( strings.termsStale, feedback( termForm ) );
				}
				controls.forEach( ( input ) => { input.checked = assigned.has( input.value ); } );
				termForm.dataset.initial = JSON.stringify( selectedTerms( termForm ) );
			} );
			const customFields = $( '.ahx-custom-fields' );
			customFields.replaceChildren();
			$( '.ahx-important-fields' ).replaceChildren();
			state.fields.forEach( ( field ) => {
				const label = document.createElement( 'label' );
				label.dataset.typeField = 'custom.' + field.field_key;
				label.append( document.createTextNode( field.label + ' ' ) );
				let control;
				if ( [ 'select', 'payment_status' ].includes( field.field_type ) ) {
					control = document.createElement( 'select' );
					[ '', ...field.field_options ].forEach( ( value ) => {
						const option = document.createElement( 'option' );
						option.value = value;
						option.textContent = ( field.field_option_labels && field.field_option_labels[ value ] ) || value;
						control.append( option );
					} );
					const current = ( doc.custom_fields || {} )[ field.field_key ] || '';
					if ( current && ! field.field_options.includes( current ) ) {
						const option = document.createElement( 'option' );
						option.value = current;
						option.textContent = current;
						control.append( option );
					}
					control.disabled = ! session.edit;
				} else {
					control = document.createElement( 'input' );
					control.type = [ 'date', 'number' ].includes( field.field_type ) ? field.field_type : 'text';
					if ( control.type === 'number' ) {
						control.step = 'any';
					}
					control.readOnly = ! session.edit;
				}
				control.dataset.fieldKey = field.field_key;
				const value = ( doc.custom_fields || {} )[ field.field_key ] || '';
				control.value = value;
				if ( control.tagName === 'INPUT' && value && control.value !== value ) {
					control.type = 'text';
					control.value = value;
				}
				control.dataset.initialValue = control.value;
				label.append( control );
				customFields.append( label );
			} );
			$( '.ahx-custom-fields-panel' ).hidden = state.fields.length === 0;
			window.ahxDmsTypeFields.update( form, state.types, session.edit );
			renderImportantFields();
			$( '.ahx-metadata-panel' ).open = true;
			const version = doc.latest_version;
			$( '.ahx-original-email' ).hidden = ! doc.original_email;
			$( '.ahx-return-document' ).hidden = ! returnTo;
			const trashButton = $( '.ahx-trash-document' );
			trashButton.hidden = ! session.delete_documents;
			trashButton.textContent = doc.is_archived_email ? strings.trashEmailLabel : strings.trashDocumentLabel;
			const download = $( '.ahx-download' );
			download.hidden = ! version;
			if ( version ) {
				download.href = version.download_url;
			}
			renderPreview( doc );
			$( '.ahx-details' ).hidden = false;
			$( '.ahx-preview-nav' ).hidden = false;
			return true;
		}

		function renderImportantFields() {
			const form = $( '.ahx-edit' );
			const important = $( '.ahx-important-fields' );
			const other = $( '.ahx-custom-fields' );
			Array.from( form.querySelectorAll( '[data-field-key]' ) ).forEach( ( control ) => {
				const wrapper = control.closest( '[data-type-field]' );
				const invoiceStatus = form.elements.document_type.value === 'invoice' && control.dataset.fieldKey === 'ahx_invoice_payment_status';
				const target = ! wrapper.hidden && ( control.getAttribute( 'aria-required' ) === 'true' || invoiceStatus ) ? important : other;
				if ( wrapper.parentElement !== target ) {
					target.append( wrapper );
				}
			} );
			$( '.ahx-custom-fields-panel' ).hidden = ! other.children.length;
			window.ahxDmsTypeFields.update( form, state.types, session.edit );
		}

		function goTo( selector ) {
			const target = $( selector );
			target.scrollIntoView( { block: 'start' } );
			target.focus( { preventScroll: true } );
		}

		root.querySelectorAll( '.ahx-go-list' ).forEach( ( button ) => button.addEventListener( 'click', () => goTo( '.ahx-heading' ) ) );
		$( '.ahx-go-preview' ).addEventListener( 'click', () => goTo( '.ahx-preview-panel h3' ) );
		$( '.ahx-go-details' ).addEventListener( 'click', () => goTo( '.ahx-details-title' ) );

		$( '.ahx-all' ).addEventListener( 'click', () => selectFolder( 0 ) );
		$( '.ahx-emails' ).addEventListener( 'click', () => selectFolder( 0, 'emails' ) );
		$( '.ahx-original-email' ).addEventListener( 'click', async () => {
			const selected = state.selected;
			if ( ! selected || ! selected.original_email ) {
				return;
			}
			try {
				const original = await request( `documents/${ selected.original_email.id }` );
				if ( state.selected === selected ) {
					selectDocument( original, selected.id );
				}
			} catch ( error ) {
				showError( error, $( '.ahx-details-feedback' ) );
			}
		} );
		$( '.ahx-return-document' ).addEventListener( 'click', async () => {
			const selected = state.selected;
			const id = state.returnTo;
			if ( ! selected || ! id ) {
				return;
			}
			try {
				const document = await request( `documents/${ id }` );
				if ( state.selected === selected && state.returnTo === id ) {
					selectDocument( document );
				}
			} catch ( error ) {
				showError( error, $( '.ahx-details-feedback' ) );
			}
		} );
		$( '.ahx-trash-document' ).addEventListener( 'click', async function ( event ) {
			const selected = state.selected;
			const button = event.currentTarget;
			if ( ! selected || ! session.delete_documents || button.disabled ) {
				return;
			}
			if ( ! mayLeaveDocument() ) {
				return;
			}
			const isEmail = !! selected.is_archived_email;
			if ( ! window.confirm( isEmail ? strings.trashEmailConfirm : strings.trashDocumentConfirm ) ) {
				return;
			}
			saving = true;
			const unfreeze = freezeDetails();
			try {
				await request( `documents/${ selected.id }`, { method: 'DELETE' }, { trash_only: true } );
			} catch ( error ) {
				message( ( isEmail ? strings.trashEmailUncertain : strings.trashDocumentUncertain ) + ' ' + ( error.message || strings.failed ), $( '.ahx-details-feedback' ) );
				saving = false;
				unfreeze();
				return;
			}
			if ( state.selected === selected ) {
				state.selected = null;
				$( '.ahx-details' ).hidden = true;
				$( '.ahx-preview-nav' ).hidden = true;
				renderPreview( null );
			}
			try {
				await loadDocuments();
				if ( state.page > Math.max( 1, state.pages ) ) {
					state.page = Math.max( 1, state.pages );
					await loadDocuments();
				}
				message( isEmail ? strings.trashEmailSuccess : strings.trashDocumentSuccess, $( '.ahx-list-feedback' ) );
			} catch ( error ) {
				message( ( isEmail ? strings.trashEmailSuccess : strings.trashDocumentSuccess ) + ' ' + ( error.message || strings.failed ), $( '.ahx-list-feedback' ) );
			} finally {
				saving = false;
				unfreeze();
			}
		} );
		$( '.ahx-search' ).addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			if ( ! mayLeaveDocument() ) {
				return;
			}
			state.search = event.currentTarget.elements.q.value;
			[ 'category', 'tag', 'correspondent', 'folder_assignment' ].forEach( ( key ) => { state.filters[ key ] = event.currentTarget.elements[ key ].value; } );
			renderActiveFilters();
			selectFolder( state.folder, state.view, true );
		} );
		$( '.ahx-reset-filters' ).addEventListener( 'click', function () {
			if ( ! mayLeaveDocument() ) {
				return;
			}
			const form = $( '.ahx-search' );
			[ 'category', 'tag', 'correspondent' ].forEach( ( key ) => { form.elements[ key ].value = '0'; } );
			form.elements.folder_assignment.value = 'all';
			state.filters = {};
			state.search = form.elements.q.value;
			renderActiveFilters();
			selectFolder( state.folder, state.view, true );
		} );
		[ [ '.ahx-previous', -1 ], [ '.ahx-next', 1 ] ].forEach( ( [ selector, delta ] ) => {
			$( selector ).addEventListener( 'click', async () => {
				state.page += delta;
				try {
					await loadDocuments();
					message( '' );
				} catch ( error ) {
					state.page -= delta;
					showError( error );
				}
			} );
		} );
		$( '.ahx-create-folder' ).addEventListener( 'submit', async function ( event ) {
			event.preventDefault();
			const form = event.currentTarget;
			try {
				await request( 'folders', json( 'POST', { name: form.elements.name.value, parent: state.folder } ) );
				collapsedFolders.delete( state.folder );
				form.reset();
				await loadFolders();
				message( strings.saved, feedback( form ) );
			} catch ( error ) {
				showError( error, feedback( form ) );
			}
		} );
		$( '.ahx-rename-folder' ).addEventListener( 'submit', async function ( event ) {
			event.preventDefault();
			const form = event.currentTarget;
			if ( ! state.folder ) {
				message( strings.folderRequired, feedback( form ) );
				return;
			}
			try {
				await request( `folders/${ state.folder }`, json( 'PATCH', { name: form.elements.name.value } ) );
				form.reset();
				await loadFolders();
				message( strings.saved, feedback( form ) );
			} catch ( error ) {
				showError( error, feedback( form ) );
			}
		} );
		$( '.ahx-delete-folder' ).addEventListener( 'click', async function () {
			if ( ! state.folder || ! mayLeaveDocument() || ! window.confirm( strings.deleteConfirm ) ) {
				return;
			}
			saving = true;
			const unfreeze = freezeDetails();
			try {
				await request( `folders/${ state.folder }`, { method: 'DELETE' } );
				state.folder = 0;
				await loadFolders();
				await selectFolder( 0, 'documents', true );
				message( strings.saved, $( '.ahx-folder-feedback' ) );
			} catch ( error ) {
				showError( error, $( '.ahx-folder-feedback' ) );
			} finally {
				saving = false;
				unfreeze();
			}
		} );
		$( '.ahx-upload' ).addEventListener( 'submit', async function ( event ) {
			event.preventDefault();
			const form = event.currentTarget;
			const folder = state.folder;
			if ( uploading ) {
				return;
			}
			if ( folder && ! session.edit ) {
				message( strings.uploadPermission, feedback( form ) );
				return;
			}
			uploading = true;
			form.querySelector( 'button' ).disabled = true;
			let doc;
			try {
				doc = await request( 'documents', { method: 'POST', body: new FormData( form ) } );
			} catch ( error ) {
				message( strings.uploadUncertain + ' ' + ( error.message || strings.failed ), feedback( form ) );
				uploading = false;
				form.querySelector( 'button' ).disabled = false;
				return;
			}
			form.reset();
			const uploadMessage = strings.documentId + ' ' + doc.id +
				( Array.isArray( doc.duplicate_of ) && doc.duplicate_of.length ? ' ' + strings.duplicate + ' ' + doc.duplicate_of.join( ', ' ) : '' );
			if ( folder ) {
				try {
					await request( `folders/${ folder }/documents/${ doc.id }`, { method: 'POST' } );
				} catch ( error ) {
					message( strings.uploadPartial + ' ' + uploadMessage + ' ' + ( error.message || strings.failed ), feedback( form ) );
					uploading = false;
					form.querySelector( 'button' ).disabled = false;
					return;
				}
			}
			uploading = false;
			form.querySelector( 'button' ).disabled = false;
			try {
				await loadDocuments();
				message( strings.saved + ' ' + uploadMessage, feedback( form ) );
			} catch ( error ) {
				message( strings.saved + ' ' + uploadMessage + ' ' + ( error.message || strings.failed ), feedback( form ) );
			}
		} );
		$( '.ahx-edit' ).elements.document_type.addEventListener( 'change', () => {
			window.ahxDmsTypeFields.update( $( '.ahx-edit' ), state.types, session.edit );
			renderImportantFields();
		} );
		$( '.ahx-edit' ).addEventListener( 'change', () => queueMicrotask( renderImportantFields ) );
		$( '.ahx-edit' ).addEventListener( 'submit', async function ( event ) {
			event.preventDefault();
			if ( ! state.selected ) {
				return;
			}
			if ( saving ) {
				message( strings.saving, feedback( event.currentTarget ) );
				return;
			}
			const selected = state.selected;
			const form = event.currentTarget;
			const data = {};
			if ( form.elements.document_type.value !== form.elements.document_type.dataset.initialValue ) {
				data.document_type = form.elements.document_type.value;
			}
			metadata.concat( session.delete ? [ 'retention_until' ] : [] ).forEach( ( key ) => {
				const control = form.elements[ key ];
				const value = control.value;
				if ( ! control.disabled && value !== control.dataset.initialValue ) {
					data[ key ] = value;
				}
			} );
			const custom = Object.create( null );
			form.querySelectorAll( '[data-field-key]' ).forEach( ( control ) => {
				const key = control.dataset.fieldKey;
				if ( ! control.disabled && control.value !== control.dataset.initialValue ) {
					custom[ key ] = control.value;
				}
			} );
			if ( Object.keys( custom ).length ) {
				data.custom_fields = custom;
			}
			if ( ! Object.keys( data ).length ) {
				message( hasHiddenChanges( form ) ? strings.hiddenChanges : strings.saved, feedback( form ) );
				return;
			}
			if ( form.elements.document_type.value && Object.prototype.hasOwnProperty.call( state.typeRevisions, form.elements.document_type.value ) ) {
				data.expected_type_revision = state.typeRevisions[ form.elements.document_type.value ];
			}
			const titleDisabled = form.elements.title.disabled;
			const hiddenChanges = hasHiddenChanges( form );
			saving = true;
			const unfreeze = freezeDetails();
			message( strings.saving, feedback( form ) );
			try {
				const updated = await request( `documents/${ selected.id }`, json( 'PATCH', data ) );
				if ( state.selected === selected ) {
					state.selected = updated;
					$( '.ahx-details-title' ).textContent = updated.title;
					$( '.ahx-preview-title' ).textContent = updated.title;
					if ( titleDisabled ) {
						if ( form.elements.title.value === form.elements.title.dataset.initialValue ) {
							form.elements.title.value = updated.title;
						}
						form.elements.title.dataset.initialValue = updated.title;
					}
					Object.keys( data ).filter( ( key ) => key !== 'custom_fields' && key !== 'expected_type_revision' ).forEach( ( key ) => {
						const control = form.elements[ key ];
						if ( control.value === data[ key ] ) {
							control.dataset.initialValue = control.value;
						}
					} );
					form.querySelectorAll( '[data-field-key]' ).forEach( ( control ) => {
						if ( data.custom_fields && control.value === data.custom_fields[ control.dataset.fieldKey ] ) {
							control.dataset.initialValue = control.value;
						}
					} );
				}
				try {
					await loadDocuments();
					message( strings.saved + ( hiddenChanges ? ' ' + strings.hiddenChanges : '' ), feedback( form ) );
				} catch ( error ) {
					message( strings.saved + ' ' + ( error.message || strings.failed ) + ( hiddenChanges ? ' ' + strings.hiddenChanges : '' ), feedback( form ) );
				}
			} catch ( error ) {
				showError( error, feedback( form ) );
			} finally {
				saving = false;
				unfreeze();
			}
		} );
		root.querySelectorAll( '.ahx-term-edit' ).forEach( ( form ) => {
			form.addEventListener( 'submit', async function ( event ) {
				event.preventDefault();
				if ( ! state.selected || form.dataset.incomplete === 'true' ) {
					return;
				}
				if ( saving ) {
					message( strings.saving, feedback( form ) );
					return;
				}
				const selected = state.selected;
				const key = termKinds[ form.dataset.kind ];
				const ids = selectedTerms( form );
				const newInput = form.elements.new_correspondent;
				const newName = newInput ? newInput.value.trim() : '';
				const button = form.querySelector( 'button' );
				saving = true;
				syncPrimaryEnabled();
				button.disabled = true;
				form.querySelectorAll( 'input' ).forEach( ( input ) => { input.disabled = true; } );
				message( strings.saving, feedback( form ) );
				try {
					const payload = { terms: ids, expected: JSON.parse( form.dataset.expected ) };
					if ( newName ) {
						payload.new_correspondent = newName;
					}
					const result = await request( `documents/${ selected.id }/terms/${ form.dataset.kind }`, json( 'PATCH', payload ) );
					if ( result.new_term ) {
						const term = result.new_term;
						if ( ! state.terms.correspondents.some( ( item ) => item.id === term.id ) ) {
							state.terms.correspondents.push( term );
							const option = document.createElement( 'option' );
							option.value = String( term.id );
							option.textContent = term.name;
							$( '.ahx-search' ).elements.correspondent.append( option );
							addTermCheckbox( form, term, term.name );
						}
						if ( ! ids.includes( term.id ) ) {
							ids.push( term.id );
						}
					}
					if ( state.selected === selected ) {
						selected[ key ] = state.terms[ key ].filter( ( term ) => ids.includes( term.id ) );
						if ( form.dataset.kind === 'correspondent' && primaryLoaded ) {
							const primarySelect = $( '.ahx-primary-edit' ).elements.primary;
							renderPrimaryOptions( selected, primarySelect.value );
						}
						form.dataset.expected = JSON.stringify( ids );
						form.querySelectorAll( 'input[name="terms"]' ).forEach( ( input ) => { input.checked = ids.includes( Number( input.value ) ); } );
						form.dataset.initial = JSON.stringify( selectedTerms( form ) );
						if ( newInput && newInput.value.trim() === newName ) {
							newInput.value = '';
						}
					}
					try {
						await loadDocuments();
						message( strings.saved, feedback( form ) );
					} catch ( error ) {
						message( strings.saved + ' ' + ( error.message || strings.failed ), feedback( form ) );
					}
				} catch ( error ) {
					showError( error, feedback( form ) );
				} finally {
					saving = false;
					button.disabled = form.dataset.incomplete === 'true';
					form.querySelectorAll( 'input' ).forEach( ( input ) => { input.disabled = ! session.edit; } );
					syncPrimaryEnabled();
				}
			} );
		} );
		$( '.ahx-primary-edit' ).addEventListener( 'submit', async function ( event ) {
			event.preventDefault();
			if ( ! state.selected || ! primaryLoaded || saving || ! session.edit ) {
				return;
			}
			const form = event.currentTarget;
			const selected = state.selected;
			const primary = Number( form.elements.primary.value );
			const expected = form.dataset.expected;
			saving = true;
			const unfreeze = freezeDetails();
			message( strings.saving, feedback( form ) );
			try {
				const result = await request( `documents/${ selected.id }/primary-correspondent`, json( 'PATCH', { primary, expected } ) );
				if ( result.primary !== primary || result.unavailable !== false || ! /^[a-f0-9]{64}$/.test( result.revision ) ) {
					throw new Error( strings.failed );
				}
				if ( state.selected === selected ) {
					form.elements.primary.dataset.initialValue = String( primary );
					form.dataset.expected = result.revision;
				}
				message( strings.saved, feedback( form ) );
			} catch ( error ) {
				showError( error, feedback( form ) );
			} finally {
				saving = false;
				unfreeze();
			}
		} );
		$( '.ahx-link' ).addEventListener( 'click', async function () {
			if ( ! state.selected || ! $( '.ahx-target' ).value ) {
				return;
			}
			try {
				await request( `folders/${ Number( $( '.ahx-target' ).value ) }/documents/${ state.selected.id }`, { method: 'POST' } );
				if ( state.filters.folder_assignment && state.filters.folder_assignment !== 'all' ) {
					try {
						await loadDocuments();
					} catch ( error ) {
						message( strings.saved + ' ' + ( error.message || strings.failed ), feedback( $( '.ahx-assignment' ) ) );
						return;
					}
				}
				message( strings.saved, feedback( $( '.ahx-assignment' ) ) );
			} catch ( error ) {
				showError( error, feedback( $( '.ahx-assignment' ) ) );
			}
		} );
		$( '.ahx-unlink' ).addEventListener( 'click', async function () {
			if ( ! state.selected || ! state.folder ) {
				return;
			}
			if ( ! mayLeaveDocument() ) {
				return;
			}
			saving = true;
			const unfreeze = freezeDetails();
			try {
				await request( `folders/${ state.folder }/documents/${ state.selected.id }`, { method: 'DELETE' } );
				$( '.ahx-details' ).hidden = true;
				$( '.ahx-preview-nav' ).hidden = true;
				renderPreview( null );
				state.selected = null;
				await loadDocuments();
				message( strings.saved, $( '.ahx-list-feedback' ) );
			} catch ( error ) {
				showError( error );
			} finally {
				saving = false;
				unfreeze();
			}
		} );

		( async function () {
			try {
				const url = new URL( root.dataset.ajaxUrl, window.location.href );
				url.searchParams.set( 'action', 'ahx_dms_browser_session' );
				const response = await fetch( url, { credentials: 'same-origin', cache: 'no-store' } );
				const result = await response.json();
				if ( ! response.ok || ! result.success ) {
					throw new Error( result.data && result.data.message ? result.data.message : strings.failed );
				}
				session = result.data;
				$( '.ahx-folder-actions' ).hidden = ! session.edit;
				$( '.ahx-delete-folder' ).hidden = ! session.delete;
				$( '.ahx-upload-panel' ).hidden = ! session.upload;
				$( '.ahx-personal-mail' ).hidden = ! session.upload;
				$( '.ahx-assignment' ).hidden = ! session.edit;
				$( '.ahx-edit button' ).hidden = ! session.edit;
				$( '.ahx-retention' ).hidden = ! session.delete;
				$( '.ahx-edit' ).querySelectorAll( 'input, textarea' ).forEach( ( field ) => { field.readOnly = ! session.edit; } );
				root.querySelectorAll( '.ahx-term-edit' ).forEach( ( form ) => {
					if ( form.elements.new_correspondent ) {
						form.elements.new_correspondent.disabled = ! session.edit;
					}
					form.querySelector( 'button' ).hidden = ! session.edit;
				} );
				$( '.ahx-primary-edit button' ).hidden = ! session.edit;
				await loadFolders();
				await loadTerms();
				state.fields = ( await request( 'fields' ) ).fields;
				const typeData = await request( 'document-types' );
				state.types = typeData.types;
				state.typeRevisions = typeData.revisions;
				const typeSelect = $( '.ahx-edit' ).elements.document_type;
				Object.entries( state.types ).forEach( ( [ key, type ] ) => {
					const option = document.createElement( 'option' );
					option.value = key;
					option.textContent = type.label;
					typeSelect.append( option );
				} );
				typeSelect.disabled = ! session.edit;
				await loadDocuments();
				renderActiveFilters();
				$( '.ahx-dms-content' ).hidden = false;
				message( '' );
			} catch ( error ) {
				showError( error );
			}
		} )();
	} );
} )();
