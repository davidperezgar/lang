/**
 * Languages in the block editor: data.
 *
 * - `lang/editor` store: the language being edited.
 * - Functions to read and write the translations of a block. The markup of a
 *   block is in the source language, and its translations are in
 *   `metadata.bindings`. See includes/block-translations.php.
 *
 * Everything is in `window.langEditor` for the other scripts.
 * Plain script on the wp.* globals, no build step yet.
 */
( function ( wp, settings ) {
	if ( ! settings ) {
		return;
	}

	const { useSelect } = wp.data;
	const { getBlockType, registerBlockBindingsSource } = wp.blocks;
	const { __ } = wp.i18n;

	const STORE = 'lang/editor';
	const BLOCKS = 'core/block-editor';
	const EDITOR = 'core/editor';
	const SOURCE = 'lang/translations';
	const ALL = 'all';

	// The language being edited: '' is the source language of the post, 'all' shows every language.
	wp.data.register(
		wp.data.createReduxStore( STORE, {
			reducer( state = { language: settings.initialLanguage || '', isTranslating: false }, action ) {
				switch ( action.type ) {
					case 'SET_LANGUAGE':
						return Object.assign( {}, state, { language: action.language } );
					case 'SET_TRANSLATING':
						return Object.assign( {}, state, { isTranslating: action.isTranslating } );
				}

				return state;
			},
			actions: {
				setEditedLanguage: ( language ) => ( { type: 'SET_LANGUAGE', language } ),
				setIsTranslating: ( isTranslating ) => ( { type: 'SET_TRANSLATING', isTranslating } ),
			},
			selectors: {
				getEditedLanguage: ( state ) => state.language,
				isTranslating: ( state ) => state.isTranslating,
			},
		} )
	);

	// "English (United States)" → "English", unless another site language shares the base name.
	const baseName = ( name ) => name.replace( /\s*\(.*\)\s*$/, '' );
	const baseCode = ( locale ) => locale.split( '_' )[ 0 ];
	const isShared = ( item, base, key ) => settings.languages.filter( ( other ) => base( other[ key ] ) === base( item[ key ] ) ).length > 1;
	const languages = settings.languages.map( ( item ) => ( {
		locale: item.locale,
		name: isShared( item, baseName, 'name' ) ? item.name : baseName( item.name ),
		code: ( isShared( item, baseCode, 'locale' ) ? tag( item.locale ) : baseCode( item.locale ) ).toUpperCase(),
	} ) );

	function tag( locale ) {
		return locale.replace( /_/g, '-' );
	}

	const findLanguage = ( locale ) => languages.find( ( item ) => item.locale === locale );
	const languageName = ( locale ) => ( findLanguage( locale ) || { name: locale } ).name;
	const languageCode = ( locale ) => ( findLanguage( locale ) || { code: tag( locale ).toUpperCase() } ).code;

	/**
	 * Returns the languages of the editor.
	 *
	 * @param {Function} select Select function of the registry.
	 * @return {Object} `source`, the language of the post; `edited`, the one to read and write; `isAll`, whether every
	 *                  language is shown; `isActive`, whether the post can be translated; `hasFields`, whether it has
	 *                  translated fields, and not only blocks.
	 */
	function getLanguages( select ) {
		const editor = select( EDITOR );
		const postType = editor && editor.getCurrentPostType();
		const hasFields = settings.postTypes.includes( postType );
		const isActive = hasFields || settings.blockPostTypes.includes( postType );
		const meta = ( hasFields && editor.getEditedPostAttribute( 'meta' ) ) || {};
		const stored = meta[ settings.metaKey ] || ( hasFields ? editor.getCurrentPostAttribute( 'language' ) : settings.siteLanguage );
		const source = findLanguage( stored ) ? stored : languages[ 0 ].locale;
		const language = isActive ? select( STORE ).getEditedLanguage() : '';
		const isAll = ALL === language;

		return { source, edited: isAll || ! language ? source : language, isAll, isActive, hasFields };
	}

	const useLanguages = () => useSelect( getLanguages, [] );

	// Attributes of a block.

	const isTranslationBinding = ( binding ) => !! binding && SOURCE === binding.source;
	const toText = ( value ) => ( undefined === value || null === value ? '' : String( value ) );

	/**
	 * Returns the attributes of a block that can hold translations: without those bound to another source.
	 */
	function getTranslatableAttributes( name, attributes ) {
		const bindings = ( attributes.metadata && attributes.metadata.bindings ) || {};

		return bindings.__default
			? []
			: ( settings.blockAttributes[ name ] || [] ).filter(
					( key ) =>
						( ! bindings[ key ] || isTranslationBinding( bindings[ key ] ) ) &&
						// A menu link to a post or a term gets the URL of the language on its own.
						! ( 'url' === key && attributes.id && [ 'core/navigation-link', 'core/navigation-submenu' ].includes( name ) )
			  );
	}

	/**
	 * Whether an attribute is the text of the block: without a translation it is shown empty, with the original in gray.
	 *
	 * The caption of an image is not, because the image also has to be shown.
	 */
	function isTextAttribute( name, key ) {
		const blockType = getBlockType( name );
		const definition = ( blockType && blockType.attributes[ key ] ) || {};

		return 'caption' !== key && [ 'rich-text', 'html' ].includes( definition.source );
	}

	const getTextAttribute = ( name, attributes ) =>
		getTranslatableAttributes( name, attributes ).find( ( key ) => isTextAttribute( name, key ) );

	/**
	 * Whether an attribute is a label of a dynamic block: a text that shows the original until it is translated.
	 */
	const isLabel = ( name, key ) => ( settings.blockLabels[ name ] || [] ).includes( key );

	/**
	 * Returns the attribute with the text of a block, or its main label.
	 */
	const getMainAttribute = ( name, attributes ) =>
		getTextAttribute( name, attributes ) || getTranslatableAttributes( name, attributes ).find( ( key ) => isLabel( name, key ) );

	/**
	 * Returns the only languages of a block, or an empty array when it is in all of them.
	 */
	function getOnlyLanguages( attributes ) {
		const list = attributes.metadata && attributes.metadata.languages;

		return Array.isArray( list ) ? list : [];
	}

	function isInLanguage( attributes, locale ) {
		const only = getOnlyLanguages( attributes );

		return ! only.length || only.includes( locale );
	}

	const getMarkupLanguage = ( attributes, source ) =>
		isInLanguage( attributes, source ) ? source : getOnlyLanguages( attributes )[ 0 ];

	/**
	 * Returns how a block behaves: 'shared', 'each' (one version per language) or 'only' (in some languages).
	 */
	function getMode( name, attributes ) {
		const metadata = attributes.metadata || {};

		if ( getOnlyLanguages( attributes ).length ) {
			return 'only';
		}

		if ( 'lang/variants' === name || Object.values( metadata.bindings || {} ).some( isTranslationBinding ) ) {
			return 'each';
		}

		return false !== metadata.translatable && getMainAttribute( name, attributes ) ? 'each' : 'shared';
	}

	/**
	 * Whether what is written in a language goes to the translations of the block, not to its markup.
	 */
	function isTranslated( name, attributes, locale, source ) {
		return (
			isInLanguage( attributes, locale ) &&
			getMarkupLanguage( attributes, source ) !== locale &&
			getTranslatableAttributes( name, attributes ).length > 0 &&
			( 'only' === getMode( name, attributes ) ? !! getMainAttribute( name, attributes ) : 'each' === getMode( name, attributes ) )
		);
	}

	/**
	 * Returns the stored translation of an attribute, or undefined.
	 */
	function getStoredValue( attributes, key, locale ) {
		const binding = attributes.metadata && attributes.metadata.bindings && attributes.metadata.bindings[ key ];

		return isTranslationBinding( binding ) && binding.args && binding.args.values ? binding.args.values[ locale ] : undefined;
	}

	/**
	 * Returns the translatable attributes of a block as they are edited in a language.
	 */
	function getTranslatedAttributes( name, attributes, locale ) {
		const values = {};

		getTranslatableAttributes( name, attributes ).forEach( ( key ) => {
			const value = getStoredValue( attributes, key, locale );

			if ( undefined !== value ) {
				values[ key ] = value;
			} else {
				values[ key ] = isTextAttribute( name, key ) ? '' : attributes[ key ];
			}
		} );

		return values;
	}

	function cleanMetadata( metadata ) {
		const next = Object.assign( {}, metadata );

		if ( next.bindings && ! Object.keys( next.bindings ).length ) {
			delete next.bindings;
		}

		return Object.keys( next ).length ? next : undefined;
	}

	/**
	 * Returns a copy of the block metadata with other values for an attribute.
	 *
	 * An image keeps the binding without values: it says that the block has one version per language.
	 */
	function withValues( name, metadata, key, values ) {
		const bindings = Object.assign( {}, ( metadata || {} ).bindings );

		if ( Object.keys( values ).length || ( bindings[ key ] && ! isTextAttribute( name, key ) && ! hasText( name ) ) ) {
			bindings[ key ] = { source: SOURCE, args: { values } };
		} else {
			delete bindings[ key ];
		}

		return Object.assign( {}, metadata, { bindings } );
	}

	const hasText = ( name ) => ( settings.blockAttributes[ name ] || [] ).some( ( key ) => isTextAttribute( name, key ) || isLabel( name, key ) );

	/**
	 * Returns a copy of the stored translations of an attribute, keyed by locale.
	 */
	function getValues( metadata, key ) {
		const binding = ( ( metadata || {} ).bindings || {} )[ key ];

		return Object.assign( {}, binding && binding.args && binding.args.values );
	}

	/**
	 * Returns the attributes to update to write in a language.
	 *
	 * @param {string} name       Block name.
	 * @param {Object} attributes Stored attributes of the block.
	 * @param {string} locale     Language of the changes.
	 * @param {Object} changes    New values of translatable attributes.
	 * @return {Object} Attributes to update.
	 */
	function translateAttributes( name, attributes, locale, changes ) {
		const text = getTextAttribute( name, attributes );
		const isNew =
			text &&
			! toText( attributes[ text ] ) &&
			! getOnlyLanguages( attributes ).length &&
			! Object.values( ( attributes.metadata || {} ).bindings || {} ).some( isTranslationBinding );

		// Nobody has written in this block yet: it starts in this language only.
		if ( isNew && toText( changes[ text ] ) ) {
			return Object.assign( {}, changes, { metadata: Object.assign( {}, attributes.metadata, { languages: [ locale ] } ) } );
		}

		let metadata = attributes.metadata;
		const shared = {};

		Object.keys( changes ).forEach( ( key ) => {
			const values = getValues( metadata, key );

			// The first text of a label, in any language, is the one that the others show.
			if ( ! Object.keys( values ).length && undefined !== changes[ key ] && ! toText( attributes[ key ] ) && settings.blockLabels[ name ] ) {
				shared[ key ] = changes[ key ];
				return;
			}

			const value = 'number' === typeof changes[ key ] ? changes[ key ] : toText( changes[ key ] );
			const isSame = undefined === values[ locale ] && toText( attributes[ key ] ) === toText( value );

			if ( ! isTextAttribute( name, key ) && isSame ) {
				return;
			}

			// An empty label stays empty while it is written.
			if ( '' === value && ! isLabel( name, key ) ) {
				delete values[ locale ];
			} else {
				values[ locale ] = value;
			}

			metadata = withValues( name, metadata, key, values );
		} );

		return Object.assign( shared, { metadata: cleanMetadata( metadata ) } );
	}

	/**
	 * Moves the text of a block from the markup to the translations, and the text in another language to the markup.
	 */
	function changeMarkupLanguage( name, attributes, from, to ) {
		if ( from === to ) {
			return attributes;
		}

		const next = Object.assign( {}, attributes );

		getTranslatableAttributes( name, attributes ).forEach( ( key ) => {
			const values = getValues( next.metadata, key );

			// Without a text in the new language, the block keeps showing the one that it has.
			if ( undefined === values[ to ] ) {
				return;
			}

			if ( toText( attributes[ key ] ) ) {
				values[ from ] = 'number' === typeof attributes[ key ] ? attributes[ key ] : toText( attributes[ key ] );
			}

			next[ key ] = values[ to ];
			delete values[ to ];
			next.metadata = withValues( name, next.metadata, key, values );
		} );

		return next;
	}

	/**
	 * Removes from a block the translations into some languages.
	 */
	function removeValues( name, attributes, shouldRemove ) {
		let metadata = attributes.metadata;

		getTranslatableAttributes( name, attributes ).forEach( ( key ) => {
			const values = getValues( metadata, key );

			if ( Object.keys( values ).some( shouldRemove ) ) {
				metadata = withValues( name, metadata, key, Object.fromEntries( Object.entries( values ).filter( ( [ locale ] ) => ! shouldRemove( locale ) ) ) );
			}
		} );

		return Object.assign( {}, attributes, { metadata: cleanMetadata( metadata ) } );
	}

	/**
	 * Returns the attributes of a block in another mode.
	 *
	 * @param {string}   name       Block name.
	 * @param {Object}   attributes Stored attributes of the block.
	 * @param {string}   source     Source language of the post.
	 * @param {string}   mode       'shared', 'each' or 'only'.
	 * @param {string[]} only       Languages of the block in the mode 'only'.
	 * @return {Object} Attributes to update.
	 */
	function changeMode( name, attributes, source, mode, only ) {
		const list = 'only' === mode ? languages.map( ( item ) => item.locale ).filter( ( locale ) => only.includes( locale ) ) : [];
		const markup = ! list.length || list.includes( source ) ? source : list[ 0 ];
		let next = changeMarkupLanguage( name, attributes, getMarkupLanguage( attributes, source ), markup );

		if ( 'shared' === mode ) {
			next = removeValues( name, next, () => true );
		} else if ( 'only' === mode ) {
			next = removeValues( name, next, ( locale ) => ! list.includes( locale ) );
		}

		const metadata = Object.assign( {}, next.metadata );
		delete metadata.languages;
		delete metadata.translatable;

		if ( 'only' === mode ) {
			metadata.languages = list;
		}

		if ( hasText( name ) && 'shared' === mode ) {
			metadata.translatable = false;
		} else if ( ! hasText( name ) && 'each' !== mode ) {
			metadata.bindings = Object.fromEntries( Object.entries( metadata.bindings || {} ).filter( ( [ , binding ] ) => ! isTranslationBinding( binding ) ) );
		} else if ( ! hasText( name ) ) {
			const bindings = Object.assign( {}, metadata.bindings );

			getTranslatableAttributes( name, next ).forEach( ( key ) => {
				bindings[ key ] = bindings[ key ] || { source: SOURCE, args: { values: {} } };
			} );
			metadata.bindings = bindings;
		}

		return Object.assign( {}, next, { metadata: cleanMetadata( metadata ) } );
	}

	/**
	 * Counts the texts without a translation, in a list of blocks.
	 */
	function countMissing( blocks, locale, source ) {
		return blocks.reduce( ( total, { name, attributes, innerBlocks } ) => {
			if ( ! isInLanguage( attributes, locale ) ) {
				return total;
			}

			if ( 'lang/variants' === name ) {
				return total + ( innerBlocks.some( ( variant ) => variant.attributes.locale === locale ) ? 0 : 1 );
			}

			const text = isTranslated( name, attributes, locale, source ) && getMainAttribute( name, attributes );
			const stored = text && getStoredValue( attributes, text, locale );
			const isMissing = text && toText( attributes[ text ] ) && ( undefined === stored || ( '' === stored && isLabel( name, text ) ) );

			return total + ( isMissing ? 1 : 0 ) + countMissing( innerBlocks, locale, source );
		}, 0 );
	}

	/**
	 * Returns the texts of a list of blocks without a translation, to translate them: `{ clientId, name, key, text }`.
	 */
	function getMissingTexts( blocks, locale, source ) {
		return blocks.flatMap( ( { clientId, name, attributes, innerBlocks } ) => {
			// The other blocks of a language are not a translation, text by text.
			if ( ! isInLanguage( attributes, locale ) || 'lang/variants' === name ) {
				return [];
			}

			const keys = isTranslated( name, attributes, locale, source )
				? getTranslatableAttributes( name, attributes ).filter(
						( key ) => ! [ 'id', 'url' ].includes( key ) && toText( attributes[ key ] ).trim() && ! getStoredValue( attributes, key, locale )
				  )
				: [];

			return keys
				.map( ( key ) => ( { clientId, name, key, text: toText( attributes[ key ] ) } ) )
				.concat( getMissingTexts( innerBlocks, locale, source ) );
		} );
	}

	/**
	 * Counts the blocks that do not exist in a language.
	 */
	function countHidden( blocks, locale ) {
		return blocks.reduce(
			( total, { attributes, innerBlocks } ) =>
				total + ( isInLanguage( attributes, locale ) ? countHidden( innerBlocks, locale ) : 1 ),
			0
		);
	}

	/**
	 * Returns the variant to show of a list of `lang/variant` blocks, like the front end does.
	 */
	const pickVariant = ( variants, edited, source ) =>
		variants.find( ( block ) => block.attributes.locale === edited ) ||
		variants.find( ( block ) => block.attributes.locale === source ) ||
		variants[ 0 ];

	const isInVariant = ( select, clientId ) => select( BLOCKS ).getBlockParentsByBlockName( clientId, 'lang/variants' ).length > 0;

	/**
	 * Whether what is written now in a block goes to its translations.
	 */
	function isBlockTranslated( select, clientId ) {
		const { source, edited, isActive } = getLanguages( select );
		const name = select( BLOCKS ).getBlockName( clientId );

		return (
			isActive &&
			!! name &&
			isTranslated( name, select( BLOCKS ).getBlockAttributes( clientId ), edited, source ) &&
			! isInVariant( select, clientId )
		);
	}

	// Core reads and writes the bound attributes of a block with this.
	registerBlockBindingsSource( {
		name: SOURCE,
		label: __( 'Translations', 'lang' ),
		usesContext: [ 'postId' ],
		getValues( { select, clientId, bindings } ) {
			const block = select( BLOCKS );
			const attributes = block.getBlockAttributes( clientId ) || {};
			const values = isBlockTranslated( select, clientId )
				? getTranslatedAttributes( block.getBlockName( clientId ), attributes, getLanguages( select ).edited )
				: attributes;

			return Object.fromEntries( Object.keys( bindings ).map( ( key ) => [ key, values[ key ] ] ) );
		},
		setValues( { select, dispatch, clientId, bindings } ) {
			const block = select( BLOCKS );
			const changes = Object.fromEntries( Object.entries( bindings ).map( ( [ key, { newValue } ] ) => [ key, newValue ] ) );

			dispatch( BLOCKS ).updateBlockAttributes(
				clientId,
				isBlockTranslated( select, clientId )
					? translateAttributes( block.getBlockName( clientId ), block.getBlockAttributes( clientId ), getLanguages( select ).edited, changes )
					: changes
			);
		},
		canUserEditValue: () => true,
	} );

	// Post fields. The translations are registered post meta, saved with the post.

	const metaKey = ( locale, field ) => '_lang_' + locale + '_' + field;

	/**
	 * Returns the fields of the post that can be translated.
	 */
	function getFields( postType ) {
		return [
			{ id: 'post_title', attribute: 'title', title: __( 'Translate title', 'lang' ) },
			{ id: 'post_excerpt', attribute: 'excerpt', title: __( 'Translate excerpt', 'lang' ), isLong: true },
			{ id: 'post_name', attribute: 'slug', title: __( 'Translate slug', 'lang' ) },
		].concat( ( settings.metaFields[ postType ] || [] ).map( ( { key, label } ) => ( { id: key, label, isMeta: true } ) ) );
	}

	/**
	 * Returns the value of a field in a language.
	 */
	function getFieldValue( select, field, locale, source ) {
		const editor = select( EDITOR );
		const meta = editor.getEditedPostAttribute( 'meta' ) || {};

		if ( locale !== source ) {
			return toText( meta[ metaKey( locale, field.id ) ] );
		}

		return toText( field.isMeta ? meta[ field.id ] : editor.getEditedPostAttribute( field.attribute ) );
	}

	/**
	 * Returns the changes to the post that store the values of a field.
	 *
	 * @param {Object} field  Field.
	 * @param {Object} values Values keyed by locale.
	 * @param {string} source Source language of the post.
	 * @return {Object} Attributes of the post.
	 */
	function getFieldEdits( field, values, source ) {
		const edits = {};

		Object.keys( values ).forEach( ( locale ) => {
			if ( locale === source && ! field.isMeta ) {
				edits[ field.attribute ] = values[ locale ];
			} else {
				edits.meta = Object.assign( {}, edits.meta, { [ locale === source ? field.id : metaKey( locale, field.id ) ]: values[ locale ] } );
			}
		} );

		return edits;
	}

	window.langEditor = {
		ALL,
		BLOCKS,
		EDITOR,
		SOURCE,
		STORE,
		changeMode,
		countHidden,
		countMissing,
		findLanguage,
		getFieldEdits,
		getFields,
		getFieldValue,
		getLanguages,
		getMarkupLanguage,
		getMissingTexts,
		getMode,
		getOnlyLanguages,
		getStoredValue,
		getTextAttribute,
		getTranslatableAttributes,
		getTranslatedAttributes,
		isBlockTranslated,
		isInLanguage,
		isInVariant,
		isTranslated,
		languageCode,
		languageName,
		languages,
		metaKey,
		pickVariant,
		removeValues,
		tag,
		toText,
		translateAttributes,
		useLanguages,
	};
} )( window.wp, window.langEditorSettings );
