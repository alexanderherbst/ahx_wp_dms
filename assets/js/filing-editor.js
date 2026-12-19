( function () {
	'use strict';

	const editor = document.getElementById( 'ahx-filing-editor' );
	const json = document.getElementById( 'filing_rules' );
	const fallback = document.getElementById( 'ahx-filing-json' );
	if ( ! editor || ! json || ! fallback ) {
		return;
	}

	let config;
	let rules;
	try {
		config = JSON.parse( editor.dataset.config );
		rules = JSON.parse( json.value );
	} catch ( error ) {
		return;
	}
	const labels = config.labels;
	const ownKeys = ( object, allowed ) => Object.keys( object ).every( ( key ) => allowed.includes( key ) );
	const supportedLevel = ( level ) => {
		if ( ! level || typeof level !== 'object' || Array.isArray( level ) || typeof level.type !== 'string' ) {
			return false;
		}
		switch ( level.type ) {
			case 'fixed':
				return ownKeys( level, [ 'type', 'value' ] ) && typeof level.value === 'string';
			case 'year':
			case 'month':
			case 'choice':
				return ownKeys( level, [ 'type', 'source' ] ) && typeof level.source === 'string';
			case 'document_type':
				return ownKeys( level, [ 'type' ] );
			case 'correspondent':
				return ownKeys( level, [ 'type', 'mode' ] ) && ( ! Object.hasOwn( level, 'mode' ) || [ 'all', 'primary' ].includes( level.mode ) );
			case 'category':
			case 'tag':
				return ownKeys( level, [ 'type', 'mode' ] ) && ( ! Object.hasOwn( level, 'mode' ) || level.mode === 'all' );
			default:
				return false;
		}
	};
	if ( ! Array.isArray( rules ) || ! rules.every( ( rule ) =>
		rule && typeof rule === 'object' && ! Array.isArray( rule ) &&
		ownKeys( rule, [ 'id', 'root', 'levels' ] ) &&
		typeof rule.id === 'string' && Number.isSafeInteger( rule.root ) &&
		Array.isArray( rule.levels ) && rule.levels.every( supportedLevel )
	) ) {
		const notice = document.createElement( 'p' );
		notice.className = 'notice notice-error inline';
		notice.textContent = labels.failed;
		fallback.prepend( notice );
		return;
	}

	const element = ( tag, text, className ) => {
		const node = document.createElement( tag );
		if ( text !== undefined ) {
			node.textContent = text;
		}
		if ( className ) {
			node.className = className;
		}
		return node;
	};
	const button = ( text, action, disabled ) => {
		const node = element( 'button', text, 'button' );
		node.type = 'button';
		node.disabled = !! disabled;
		node.addEventListener( 'click', action );
		return node;
	};
	const sync = () => {
		json.value = JSON.stringify( rules );
	};
	const select = ( value, options, onChange ) => {
		const control = document.createElement( 'select' );
		const available = options.some( ( option ) => option.value === value );
		const placeholder = element( 'option', labels.select );
		placeholder.value = '';
		control.append( placeholder );
		options.forEach( ( item ) => {
			const option = element( 'option', item.label );
			option.value = item.value;
			control.append( option );
		} );
		if ( value && ! available ) {
			const unavailable = element( 'option', labels.unavailable );
			unavailable.value = value;
			control.append( unavailable );
		}
		control.value = value;
		control.required = true;
		control.setCustomValidity( value && ! available ? labels.unavailable : '' );
		control.addEventListener( 'change', () => {
			control.setCustomValidity( control.value && ! options.some( ( option ) => option.value === control.value ) ? labels.unavailable : '' );
			onChange( control.value );
		} );
		return control;
	};
	const field = ( title, control ) => {
		const label = element( 'label', undefined, 'ahx-filing-field' );
		label.append( element( 'span', title ), control );
		return label;
	};
	const rootLabel = ( rule ) => {
		const root = config.roots.find( ( item ) => item.value === String( rule.root ) );
		return root ? root.label : labels.unavailable;
	};
	const preview = ( rule ) => {
		const parts = [ rootLabel( rule ) ];
		rule.levels.forEach( ( level ) => {
			const type = config.types.find( ( item ) => item.value === level.type );
			let value = type ? type.label : labels.unavailable;
			if ( level.type === 'fixed' ) {
				value = level.value || labels.name;
			} else if ( [ 'year', 'month', 'choice' ].includes( level.type ) ) {
				const source = [ ...config.dates, ...config.choices ].find( ( item ) => item.value === level.source );
				value += ' (' + ( source ? source.label : labels.unavailable ) + ')';
			} else if ( level.type === 'correspondent' ) {
				value += ' (' + ( level.mode === 'primary' ? labels.primary : labels.all ) + ')';
			}
			parts.push( value );
		} );
		return parts.join( ' / ' );
	};
	const render = ( focus ) => {
		editor.replaceChildren();
		rules.forEach( ( rule, ruleIndex ) => {
			const panel = element( 'fieldset', undefined, 'ahx-filing-rule' );
			panel.append( element( 'legend', labels.rule + ' ' + ( ruleIndex + 1 ) ) );
			const summary = element( 'p', '', 'ahx-filing-preview' );
			const update = () => {
				sync();
				summary.textContent = labels.preview + ': ' + preview( rule );
			};
			panel.append( field( labels.root, select( rule.root > 0 ? String( rule.root ) : '', config.roots, ( value ) => {
				rule.root = value ? Number( value ) : 0;
				update();
			} ) ) );
			summary.textContent = labels.preview + ': ' + preview( rule );
			panel.append( summary );
			if ( ! rule.levels.length ) {
				panel.append( element( 'p', labels.empty, 'description' ) );
			}
			rule.levels.forEach( ( level, levelIndex ) => {
				const row = element( 'fieldset', undefined, 'ahx-filing-level' );
				row.append( element( 'legend', labels.level + ' ' + ( levelIndex + 1 ) ) );
				row.append( field( labels.levelType, select( level.type, config.types, ( type ) => {
					const replacement = { type };
					if ( type === 'fixed' ) {
						replacement.value = '';
					} else if ( type === 'year' || type === 'month' ) {
						replacement.source = 'doc_date';
					} else if ( type === 'choice' ) {
						replacement.source = '';
					} else if ( type === 'correspondent' ) {
						replacement.mode = 'all';
					}
					rule.levels[ levelIndex ] = replacement;
					sync();
					render( { rule: ruleIndex, level: levelIndex } );
				} ) ) );
				if ( level.type === 'fixed' ) {
					const input = document.createElement( 'input' );
					input.type = 'text';
					input.maxLength = 190;
					input.required = true;
					input.value = level.value;
					input.addEventListener( 'input', () => {
						level.value = input.value;
						update();
					} );
					row.append( field( labels.name, input ) );
				} else if ( [ 'year', 'month', 'choice' ].includes( level.type ) ) {
					const options = level.type === 'choice' ? config.choices : config.dates;
					row.append( field( labels.source, select( level.source, options, ( value ) => {
						level.source = value;
						update();
					} ) ) );
				} else if ( level.type === 'correspondent' ) {
					row.append( field( labels.mode, select( level.mode || 'all', [
						{ value: 'all', label: labels.all },
						{ value: 'primary', label: labels.primary },
					], ( value ) => {
						level.mode = value;
						update();
					} ) ) );
				}
				const actions = element( 'div', undefined, 'ahx-filing-actions' );
				actions.append(
					button( labels.up, () => {
						[ rule.levels[ levelIndex - 1 ], rule.levels[ levelIndex ] ] = [ rule.levels[ levelIndex ], rule.levels[ levelIndex - 1 ] ];
						sync();
						render( { rule: ruleIndex, level: levelIndex - 1 } );
					}, levelIndex === 0 ),
					button( labels.down, () => {
						[ rule.levels[ levelIndex + 1 ], rule.levels[ levelIndex ] ] = [ rule.levels[ levelIndex ], rule.levels[ levelIndex + 1 ] ];
						sync();
						render( { rule: ruleIndex, level: levelIndex + 1 } );
					}, levelIndex === rule.levels.length - 1 ),
					button( labels.removeLevel, () => {
						rule.levels.splice( levelIndex, 1 );
						sync();
						render( { rule: ruleIndex } );
					} )
				);
				row.append( actions );
				panel.append( row );
			} );
			const actions = element( 'div', undefined, 'ahx-filing-actions' );
			actions.append(
				button( labels.addLevel, () => {
					rule.levels.push( { type: 'year', source: 'doc_date' } );
					sync();
					render( { rule: ruleIndex, level: rule.levels.length - 1 } );
				}, rule.levels.length >= config.maxLevels ),
				button( labels.up, () => {
					[ rules[ ruleIndex - 1 ], rules[ ruleIndex ] ] = [ rules[ ruleIndex ], rules[ ruleIndex - 1 ] ];
					sync();
					render( { rule: ruleIndex - 1 } );
				}, ruleIndex === 0 ),
				button( labels.down, () => {
					[ rules[ ruleIndex + 1 ], rules[ ruleIndex ] ] = [ rules[ ruleIndex ], rules[ ruleIndex + 1 ] ];
					sync();
					render( { rule: ruleIndex + 1 } );
				}, ruleIndex === rules.length - 1 ),
				button( labels.removeRule, () => {
					rules.splice( ruleIndex, 1 );
					sync();
					render( { rule: Math.min( ruleIndex, rules.length - 1 ) } );
				} )
			);
			panel.append( actions );
			editor.append( panel );
		} );
		editor.append( button( labels.addRule, () => {
			const bytes = new Uint32Array( 2 );
			window.crypto.getRandomValues( bytes );
			const id = 'rule-' + Array.from( bytes, ( value ) => value.toString( 16 ).padStart( 8, '0' ) ).join( '' );
			if ( rules.some( ( rule ) => rule.id === id ) ) {
				throw new Error( 'Automatic filing rule ID collision.' );
			}
			rules.push( { id, root: 0, levels: [] } );
			sync();
			render( { rule: rules.length - 1 } );
		}, rules.length >= config.maxRules ) );
		if ( focus ) {
			const panels = editor.querySelectorAll( '.ahx-filing-rule' );
			const panel = panels[ focus.rule ];
			const levels = panel && panel.querySelectorAll( '.ahx-filing-level' );
			const target = levels && Number.isInteger( focus.level ) ? levels[ focus.level ] : panel;
			const control = target && target.querySelector( 'select, input, button:not([disabled])' );
			( control || editor.lastElementChild ).focus();
		}
	};
	render();
	fallback.hidden = true;
	editor.hidden = false;
}() );
