( function () {
	'use strict';

	function update( form, types, editable ) {
		form.ahxTypeState = { types, editable };
		if ( ! form.dataset.typeInvalidHandler ) {
			form.addEventListener( 'invalid', ( event ) => {
				const details = event.target.closest( 'details' );
				if ( details ) {
					details.open = true;
				}
			}, true );
			form.dataset.typeInvalidHandler = 'yes';
		}
		if ( ! form.dataset.typeChangeHandler ) {
			form.addEventListener( 'change', ( event ) => {
				if ( event.target.closest( '[data-type-field]' ) ) {
					update( form, form.ahxTypeState.types, form.ahxTypeState.editable );
				}
			} );
			form.dataset.typeChangeHandler = 'yes';
		}
		const select = form.elements.document_type;
		const type = select && select.value && Object.prototype.hasOwnProperty.call( types, select.value ) ? types[ select.value ] : null;
		const condition = type && type.conditional_required;
		const wrappers = Array.from( form.querySelectorAll( '[data-type-field]' ) );
		const source = condition && wrappers.find( ( wrapper ) => wrapper.dataset.typeField === condition.source );
		const sourceControl = source && source.querySelector( 'select' );
		const conditionValues = condition && ( Array.isArray( condition.values ) ? condition.values : [ condition.value ] );
		const conditionMet = sourceControl && conditionValues.includes( sourceControl.value );
		wrappers.forEach( ( wrapper ) => {
			const key = wrapper.dataset.typeField;
			const mode = key === 'title' && type && type.title_template ? 'hidden' : ( type && type.fields[ key ] ? type.fields[ key ] : 'optional' );
			wrapper.hidden = mode === 'hidden';
			const label = wrapper.matches( 'label' ) ? wrapper : wrapper.querySelector( 'label' );
			wrapper.querySelectorAll( 'input, select, textarea' ).forEach( ( control ) => {
				if ( ! control.dataset.typeInitialRequired ) {
					control.dataset.typeInitialRequired = control.required ? 'yes' : 'no';
				}
				const required = ! wrapper.hidden && ( mode === 'required' || ( conditionMet && condition.field === key ) || ( ! type && control.dataset.typeInitialRequired === 'yes' ) );
				control.disabled = ! editable || wrapper.hidden;
				control.required = editable && required;
				if ( required ) {
					control.setAttribute( 'aria-required', 'true' );
				} else {
					control.removeAttribute( 'aria-required' );
				}
				if ( label ) {
					let marker = label.querySelector( '.ahx-required-marker' );
					if ( ! marker ) {
						marker = document.createElement( 'span' );
						marker.className = 'ahx-required-marker';
						marker.setAttribute( 'aria-hidden', 'true' );
						marker.textContent = ' *';
						label.insertBefore( marker, label.contains( control ) ? control : null );
					}
					marker.hidden = ! required;
				}
			} );
			const panel = form.querySelector( '.ahx-custom-fields-panel' );
			if ( panel ) {
				const summary = panel.querySelector( 'summary' );
				let marker = summary.querySelector( '.ahx-required-marker' );
				if ( ! marker ) {
					marker = document.createElement( 'span' );
					marker.className = 'ahx-required-marker';
					marker.setAttribute( 'aria-hidden', 'true' );
					marker.textContent = ' *';
					summary.append( marker );
				}
				marker.hidden = ! panel.querySelector( '[aria-required="true"]' );
			}
		} );
		const automatic = form.querySelector( '.ahx-type-automatic-title' );
		if ( automatic ) {
			automatic.hidden = ! type || ! type.title_template;
		}
	}

	window.ahxDmsTypeFields = { update };
}() );
