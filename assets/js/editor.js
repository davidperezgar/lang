/**
 * Languages in the block editor.
 *
 * - Rows in the post summary panel: the source language of the post, and one
 *   row per other site language to add or edit its translation. The title, the
 *   excerpt and the slug are registered post meta, saved with the post.
 * - `lang/variants` and `lang/variant` blocks: the content of a block in each
 *   language. Only the variant of the language being edited is visible.
 * - "Translate" button in the toolbar of the other blocks, while a
 *   translation is being edited.
 *
 * Plain script on the wp.* globals, no build step yet.
 */
( function ( wp, settings ) {
	if ( ! settings ) {
		return;
	}

	const el = wp.element.createElement;
	const { Fragment, useState } = wp.element;
	const { useSelect, useDispatch } = wp.data;
	const { PluginPostStatusInfo } = wp.editor;
	const { SelectControl, TextControl, TextareaControl, Button, Dropdown, ToolbarButton, ToolbarGroup } = wp.components;
	const { BlockControls, useBlockProps, useInnerBlocksProps } = wp.blockEditor;
	const { cloneBlock, createBlock, registerBlockType } = wp.blocks;
	const { __, sprintf } = wp.i18n;
	const InspectorPopoverHeader = wp.blockEditor.__experimentalInspectorPopoverHeader;

	const STORE = 'lang/editor';
	const FIELDS = [ 'post_title', 'post_name', 'post_excerpt' ];
	const POPOVER_PROPS = { placement: 'left-start', offset: 36, shift: true };

	// The language being edited. Empty: the source language of the post.
	wp.data.register(
		wp.data.createReduxStore( STORE, {
			reducer: ( state = { language: '' }, action ) =>
				'SET_LANGUAGE' === action.type ? { language: action.language } : state,
			actions: {
				setEditedLanguage: ( language ) => ( { type: 'SET_LANGUAGE', language } ),
			},
			selectors: {
				getEditedLanguage: ( state ) => state.language,
			},
		} )
	);

	const plusIcon = el(
		'svg',
		{ xmlns: 'http://www.w3.org/2000/svg', viewBox: '0 0 24 24', width: 24, height: 24, 'aria-hidden': true },
		el( 'path', { d: 'M11 12.5V17.5H12.5V12.5H17.5V11H12.5V6H11V11H6V12.5H11Z' } )
	);

	// "English (United States)" → "English", unless another site language shares the base name.
	const baseName = ( name ) => name.replace( /\s*\(.*\)\s*$/, '' );
	settings.languages.forEach( ( item ) => {
		const base = baseName( item.name );
		const shared = settings.languages.filter( ( other ) => baseName( other.name ) === base ).length > 1;
		item.name = shared ? item.name : base;
	} );

	const isSiteLanguage = ( locale ) => settings.languages.some( ( item ) => item.locale === locale );

	function languageName( locale ) {
		const language = settings.languages.find( ( item ) => item.locale === locale );
		return language ? language.name : locale;
	}

	function tag( locale ) {
		return locale.replace( /_/g, '-' );
	}

	function Row( { label, className, children, rowRef } ) {
		return el(
			'div',
			{ className: 'lang-language__field ' + ( className || '' ), ref: rowRef },
			el( 'div', { className: 'lang-language__label' }, label ),
			el( 'div', { className: 'lang-language__control' }, children )
		);
	}

	function LanguageDropdown( { language, usedByOthers, onChange, anchor } ) {
		return el( Dropdown, {
			popoverProps: Object.assign( { anchor }, POPOVER_PROPS ),
			className: 'lang-language__dropdown',
			contentClassName: 'lang-language__popover',
			focusOnMount: true,
			renderToggle: ( { isOpen, onToggle } ) =>
				el(
					Button,
					{
						size: 'compact',
						variant: 'tertiary',
						className: 'lang-language__toggle',
						'aria-expanded': isOpen,
						/* translators: %s: Language name. */
						'aria-label': sprintf( __( 'Change language: %s', 'lang' ), languageName( language ) ),
						onClick: onToggle,
					},
					el( 'span', { lang: tag( language ) }, languageName( language ) )
				),
			renderContent: ( { onClose } ) =>
				el(
					'div',
					{ className: 'lang-language__popover-content' },
					InspectorPopoverHeader
						? el( InspectorPopoverHeader, { title: __( 'Language', 'lang' ), onClose } )
						: el( 'h2', { className: 'lang-language__popover-title' }, __( 'Language', 'lang' ) ),
					el( SelectControl, {
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
						label: __( 'Source language of this post', 'lang' ),
						value: language,
						options: settings.languages.map( ( item ) => ( {
							value: item.locale,
							label: item.name,
							disabled: usedByOthers.includes( item.locale ),
						} ) ),
						onChange,
					} ),
					el(
						'p',
						{ className: 'lang-language__help' },
						__( 'The language of the title and the shared blocks. Translations are kept.', 'lang' )
					)
				),
		} );
	}

	const metaKey = ( locale, field ) => '_lang_' + locale + '_' + field;

	/**
	 * Returns the source language of the post and the language being edited.
	 */
	function useLanguages() {
		return useSelect( ( select ) => {
			const editor = select( 'core/editor' );
			const meta = ( editor && editor.getEditedPostAttribute( 'meta' ) ) || {};
			const stored = meta[ settings.metaKey ] || ( editor && editor.getCurrentPostAttribute( 'language' ) );
			const source = isSiteLanguage( stored ) ? stored : settings.languages[ 0 ].locale;

			return { source, edited: select( STORE ).getEditedLanguage() || source };
		}, [] );
	}

	/**
	 * Returns the variant to show of a list of `lang/variant` blocks, like the front end does.
	 */
	function pickVariant( variants, edited, source ) {
		return (
			variants.find( ( block ) => block.attributes.locale === edited ) ||
			variants.find( ( block ) => block.attributes.locale === source ) ||
			variants[ 0 ]
		);
	}

	function TranslationFields( { locale, onRemove, onClose } ) {
		const meta = useSelect( ( select ) => select( 'core/editor' ).getEditedPostAttribute( 'meta' ) || {}, [] );
		const { editPost } = useDispatch( 'core/editor' );
		const props = ( field ) => ( {
			__nextHasNoMarginBottom: true,
			value: meta[ metaKey( locale, field ) ] || '',
			onChange: ( value ) => editPost( { meta: { [ metaKey( locale, field ) ]: value } } ),
		} );

		return el(
			'div',
			{ className: 'lang-language__fields', lang: tag( locale ) },
			el( TextControl, Object.assign( { __next40pxDefaultSize: true, label: __( 'Title', 'lang' ) }, props( 'post_title' ) ) ),
			el(
				TextControl,
				Object.assign(
					{
						__next40pxDefaultSize: true,
						label: __( 'Slug', 'lang' ),
						help: __( 'Leave it empty to make it from the title.', 'lang' ),
					},
					props( 'post_name' )
				)
			),
			el( TextareaControl, Object.assign( { rows: 3, label: __( 'Excerpt', 'lang' ) }, props( 'post_excerpt' ) ) ),
			el(
				'p',
				{ className: 'lang-language__help' },
				__( 'To translate the content, select a block and choose Translate in its toolbar.', 'lang' )
			),
			el(
				'div',
				{ className: 'lang-language__actions' },
				el( Button, { size: 'compact', variant: 'secondary', onClick: onClose }, __( 'Done', 'lang' ) ),
				el( Button, { size: 'compact', variant: 'tertiary', isDestructive: true, onClick: onRemove }, __( 'Remove translation', 'lang' ) )
			)
		);
	}

	function LanguageRows() {
		const [ rowAnchor, setRowAnchor ] = useState( null );
		const { source, edited } = useLanguages();
		const { postType, meta, title } = useSelect( ( select ) => {
			const editor = select( 'core/editor' );
			return {
				postType: editor.getCurrentPostType(),
				meta: editor.getEditedPostAttribute( 'meta' ) || {},
				title: editor.getEditedPostAttribute( 'title' ) || '',
			};
		}, [] );
		const { editPost } = useDispatch( 'core/editor' );
		const { setEditedLanguage } = useDispatch( STORE );
		const { removeBlock, replaceBlock } = useDispatch( 'core/block-editor' );

		if ( ! settings.postTypes.includes( postType ) ) {
			return null;
		}

		const isTranslated = ( locale ) => FIELDS.some( ( field ) => meta[ metaKey( locale, field ) ] );

		function removeTranslation( locale ) {
			const empty = {};
			FIELDS.forEach( ( field ) => ( empty[ metaKey( locale, field ) ] = '' ) );
			editPost( { meta: empty } );

			const editor = wp.data.select( 'core/block-editor' );
			editor.getClientIdsWithDescendants().forEach( ( clientId ) => {
				if ( 'lang/variants' !== editor.getBlockName( clientId ) ) {
					return;
				}

				const variants = editor.getBlocks( clientId );
				const variant = variants.find( ( block ) => block.attributes.locale === locale );
				const others = variants.filter( ( block ) => block !== variant );

				if ( variant && 1 === others.length ) {
					// Only one language left: the blocks are shared again.
					replaceBlock( clientId, others[ 0 ].innerBlocks.map( ( block ) => cloneBlock( block ) ) );
				} else if ( variant ) {
					removeBlock( variant.clientId, false );
				}
			} );

			setEditedLanguage( '' );
		}

		return el(
			'div',
			{ className: 'lang-language' },
			el(
				Row,
				{ label: __( 'Language', 'lang' ), rowRef: setRowAnchor },
				el( LanguageDropdown, {
					anchor: rowAnchor,
					language: source,
					usedByOthers: settings.languages.map( ( item ) => item.locale ).filter( ( locale ) => locale !== source && isTranslated( locale ) ),
					onChange: ( value ) => {
						setEditedLanguage( '' );
						editPost( { meta: { [ settings.metaKey ]: value } } );
					},
				} )
			),
			settings.languages
				.filter( ( item ) => item.locale !== source )
				.map( ( item ) =>
					el(
						Fragment,
						{ key: item.locale },
						el(
							Row,
							{ label: el( 'span', { lang: tag( item.locale ) }, item.name ), className: 'lang-language__row' },
							isTranslated( item.locale )
								? el(
										Button,
										{
											size: 'compact',
											variant: 'tertiary',
											className: 'lang-language__toggle',
											'aria-expanded': edited === item.locale,
											/* translators: %s: Language name. */
											'aria-label': sprintf( __( 'Edit translation: %s', 'lang' ), item.name ),
											onClick: () => setEditedLanguage( edited === item.locale ? '' : item.locale ),
										},
										meta[ metaKey( item.locale, 'post_title' ) ] || __( '(no title)', 'lang' )
								  )
								: el(
										Button,
										{
											variant: 'link',
											icon: plusIcon,
											iconSize: 18,
											className: 'lang-language__add',
											disabled: ! title,
											accessibleWhenDisabled: true,
											onClick: () => {
												editPost( { meta: { [ metaKey( item.locale, 'post_title' ) ]: title } } );
												setEditedLanguage( item.locale );
											},
										},
										__( 'Add translation', 'lang' )
								  )
						),
						edited === item.locale &&
							el( TranslationFields, {
								locale: item.locale,
								onRemove: () => removeTranslation( item.locale ),
								onClose: () => setEditedLanguage( '' ),
							} )
					)
				)
		);
	}

	wp.plugins.registerPlugin( 'lang-language', {
		render: () => el( PluginPostStatusInfo, { className: 'lang-language-info' }, el( LanguageRows ) ),
	} );

	/**
	 * Container with one `lang/variant` block per language.
	 */
	function VariantsEdit( { clientId } ) {
		const { source, edited } = useLanguages();
		const variants = useSelect( ( select ) => select( 'core/block-editor' ).getBlocks( clientId ), [ clientId ] );
		const { insertBlock, replaceBlock } = useDispatch( 'core/block-editor' );
		const shown = pickVariant( variants, edited, source );
		const blockProps = useBlockProps();
		const { children, ...innerBlocksProps } = useInnerBlocksProps( blockProps, {
			allowedBlocks: [ 'lang/variant' ],
			renderAppender: false,
			templateLock: false,
		} );
		const copy = ( variant ) => ( variant ? variant.innerBlocks.map( ( block ) => cloneBlock( block ) ) : [] );

		return el(
			Fragment,
			null,
			el(
				BlockControls,
				null,
				el(
					ToolbarGroup,
					null,
					shown &&
						shown.attributes.locale !== edited &&
						el(
							ToolbarButton,
							{
								onClick: () =>
									insertBlock( createBlock( 'lang/variant', { locale: edited }, copy( shown ) ), variants.length, clientId, false ),
							},
							/* translators: %s: Language name. */
							sprintf( __( 'Translate into %s', 'lang' ), languageName( edited ) )
						),
					shown &&
						el(
							ToolbarButton,
							{ onClick: () => replaceBlock( clientId, copy( pickVariant( variants, source, source ) ) ) },
							__( 'Same in every language', 'lang' )
						)
				)
			),
			el( 'div', innerBlocksProps, children )
		);
	}

	/**
	 * Content in one language. Hidden while another language is edited.
	 */
	function VariantEdit( { clientId, attributes } ) {
		const { source, edited } = useLanguages();
		const isShown = useSelect(
			( select ) => {
				const editor = select( 'core/block-editor' );
				const shown = pickVariant( editor.getBlocks( editor.getBlockRootClientId( clientId ) ), edited, source );

				return ! shown || shown.clientId === clientId;
			},
			[ clientId, edited, source ]
		);
		const blockProps = useBlockProps( {
			lang: attributes.locale ? tag( attributes.locale ) : undefined,
			style: isShown ? undefined : { display: 'none' },
		} );

		return el( 'div', useInnerBlocksProps( blockProps, { templateLock: false } ) );
	}

	const save = () => el( wp.blockEditor.InnerBlocks.Content );

	// The rest of the settings come from the server.
	registerBlockType( 'lang/variants', { edit: VariantsEdit, save } );
	registerBlockType( 'lang/variant', {
		edit: VariantEdit,
		save,
		__experimentalLabel: ( { locale } ) => ( locale ? languageName( locale ) : undefined ),
	} );

	/**
	 * Adds the "Translate" button to the toolbar of the blocks that every language shares.
	 */
	function TranslateButton( { clientId } ) {
		const { source, edited } = useLanguages();
		const canTranslate = useSelect(
			( select ) => {
				const editor = select( 'core/block-editor' );
				const postType = select( 'core/editor' ).getCurrentPostType();

				return (
					edited !== source &&
					settings.postTypes.includes( postType ) &&
					! editor.getBlockParentsByBlockName( clientId, 'lang/variants' ).length &&
					! editor.getClientIdsOfDescendants( clientId ).some( ( id ) => 'lang/variants' === editor.getBlockName( id ) ) &&
					editor.canInsertBlockType( 'lang/variants', editor.getBlockRootClientId( clientId ) )
				);
			},
			[ clientId, edited, source ]
		);
		const { replaceBlock } = useDispatch( 'core/block-editor' );

		if ( ! canTranslate ) {
			return null;
		}

		return el(
			BlockControls,
			{ group: 'other' },
			el(
				ToolbarButton,
				{
					onClick: () => {
						const block = wp.data.select( 'core/block-editor' ).getBlock( clientId );
						const variants = [ source, edited ].map( ( locale ) => createBlock( 'lang/variant', { locale }, [ cloneBlock( block ) ] ) );

						replaceBlock( clientId, createBlock( 'lang/variants', {}, variants ) );
					},
				},
				/* translators: %s: Language name. */
				sprintf( __( 'Translate into %s', 'lang' ), languageName( edited ) )
			)
		);
	}

	wp.hooks.addFilter(
		'editor.BlockEdit',
		'lang/translate-button',
		wp.compose.createHigherOrderComponent(
			( BlockEdit ) => ( props ) =>
				el(
					Fragment,
					null,
					el( BlockEdit, props ),
					props.isSelected && 0 !== props.name.indexOf( 'lang/' ) && el( TranslateButton, { clientId: props.clientId } )
				),
			'withTranslateButton'
		)
	);
} )( window.wp, window.langEditorSettings );
