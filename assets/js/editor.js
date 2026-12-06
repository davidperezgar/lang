/**
 * Language rows in the post summary panel: the language of the post (with a
 * popover to change it) and one row per other site language, with the
 * translation or an "Add translation" button.
 *
 * Plain script on the wp.* globals, no build step yet.
 */
( function ( wp, settings ) {
	if ( ! settings ) {
		return;
	}

	const el = wp.element.createElement;
	const { useState, useMemo, useEffect } = wp.element;
	const { useSelect, useDispatch } = wp.data;
	const { PluginPostStatusInfo } = wp.editor;
	const { SelectControl, Button, Dropdown, Spinner } = wp.components;
	const { __ } = wp.i18n;
	const apiFetch = wp.apiFetch;
	const InspectorPopoverHeader = wp.blockEditor && wp.blockEditor.__experimentalInspectorPopoverHeader;

	const STATUSES = [ 'publish', 'future', 'draft', 'pending', 'private' ];
	const STATUS_LABELS = {
		publish: __( 'Published', 'lang' ),
		future: __( 'Scheduled', 'lang' ),
		draft: __( 'Draft', 'lang' ),
		pending: __( 'Pending', 'lang' ),
		private: __( 'Private', 'lang' ),
	};
	const POPOVER_PROPS = { placement: 'left-start', offset: 36, shift: true };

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

	const localeByTermId = {};
	const termIdByLocale = {};
	settings.languages.forEach( ( item ) => {
		localeByTermId[ item.termId ] = item.locale;
		termIdByLocale[ item.locale ] = item.termId;
	} );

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
						'aria-label': wp.i18n.sprintf( __( 'Change language: %s', 'lang' ), languageName( language ) ),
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
						label: __( 'Language of this post', 'lang' ),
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
						__( 'Changing the language keeps the linked translations.', 'lang' )
					)
				),
		} );
	}

	function LanguageRows() {
		const [ creating, setCreating ] = useState( null );
		const [ created, setCreated ] = useState( {} );
		const [ error, setError ] = useState( null );
		const [ rowAnchor, setRowAnchor ] = useState( null );

		// The language and the translation group are taxonomy terms on the post
		// record, so real-time collaboration syncs them to every collaborator.
		const { postId, postType, languageTermId, groupId, rev, isNew } = useSelect( ( select ) => {
			const editor = select( 'core/editor' );
			const terms = ( taxonomy ) => editor.getEditedPostAttribute( taxonomy ) || [];
			return {
				postId: editor.getCurrentPostId(),
				postType: editor.getCurrentPostType(),
				languageTermId: terms( 'wp_language' )[ 0 ] || 0,
				groupId: terms( 'wp_translation_group' )[ 0 ] || 0,
				rev: ( editor.getEditedPostAttribute( 'meta' ) || {} )._lang_translations_rev || '',
				isNew: editor.isEditedPostNew(),
			};
		}, [] );

		const language = localeByTermId[ languageTermId ] || settings.languages[ 0 ].locale;

		const query = useMemo(
			() =>
				groupId
					? {
							wp_translation_group: groupId,
							status: STATUSES,
							per_page: 100,
							context: 'edit',
					  }
					: null,
			[ groupId ]
		);

		const records = useSelect(
			( select ) => ( query ? select( 'core' ).getEntityRecords( 'postType', postType, query ) : [] ),
			[ postType, query ]
		);

		// A collaborator created or linked a translation: reload the list.
		const { invalidateResolution } = useDispatch( 'core' );
		useEffect( () => {
			if ( rev && query ) {
				invalidateResolution( 'getEntityRecords', [ 'postType', postType, query ] );
			}
		}, [ rev ] ); // eslint-disable-line react-hooks/exhaustive-deps

		const translations = {};
		( records || [] ).forEach( ( record ) => {
			const locale = localeByTermId[ ( record.wp_language || [] )[ 0 ] ];
			if ( record.id !== postId && locale && ! translations[ locale ] ) {
				translations[ locale ] = record.id;
			}
		} );
		Object.assign( translations, created );
		delete translations[ language ];

		const usedByOthers = Object.keys( translations );

		const { editPost } = useDispatch( 'core/editor' );

		if ( ! settings.postTypes.includes( postType ) ) {
			return null;
		}

		function createTranslation( locale ) {
			setCreating( locale );
			setError( null );

			apiFetch( { path: '/lang/v1/translations', method: 'POST', data: { post: postId, locale } } )
				.then( ( result ) => {
					setCreated( Object.assign( {}, created, { [ locale ]: result.id } ) );
					// The server linked the posts. Apply the link as an edit of this
					// post too, so it reaches the other collaborators through RTC.
					editPost( {
						wp_language: [ termIdByLocale[ language ] ],
						wp_translation_group: [ result.group ],
						meta: { _lang_translations_rev: String( Date.now() ) },
					} );
					if ( result.edit_link ) {
						window.open( result.edit_link, '_blank', 'noopener' );
					}
				} )
				.catch( ( err ) => setError( err.message ) )
				.finally( () => setCreating( null ) );
		}

		function translationControl( locale ) {
			const id = translations[ locale ];

			if ( id ) {
				const record = records ? records.find( ( item ) => item.id === id ) : null;

				if ( ! record ) {
					return el( Spinner );
				}

				return el(
					'span',
					{ className: 'lang-language__translation' },
					el(
						'a',
						{ href: 'post.php?post=' + id + '&action=edit', lang: tag( locale ) },
						record.title.raw || __( '(no title)', 'lang' )
					),
					el( 'span', { className: 'lang-language__status' }, STATUS_LABELS[ record.status ] || record.status )
				);
			}

			if ( isNew ) {
				return el( 'span', { className: 'lang-language__status' }, __( 'Save the post first', 'lang' ) );
			}

			return el(
				Button,
				{
					variant: 'link',
					icon: plusIcon,
					iconSize: 18,
					className: 'lang-language__add',
					isBusy: creating === locale,
					disabled: !! creating,
					onClick: () => createTranslation( locale ),
				},
				__( 'Add translation', 'lang' )
			);
		}

		return el(
			'div',
			{ className: 'lang-language' },
			el(
				Row,
				{ label: __( 'Language', 'lang' ), rowRef: setRowAnchor },
				el( LanguageDropdown, {
					anchor: rowAnchor,
					language,
					usedByOthers,
					onChange: ( value ) => editPost( { wp_language: [ termIdByLocale[ value ] ] } ),
				} )
			),
			settings.languages
				.filter( ( item ) => item.locale !== language )
				.map( ( item ) =>
					el(
						Row,
						{ key: item.locale, label: el( 'span', { lang: tag( item.locale ) }, item.name ), className: 'lang-language__row' },
						translationControl( item.locale )
					)
				),
			error && el( 'p', { className: 'lang-language__error', role: 'alert' }, error )
		);
	}

	wp.plugins.registerPlugin( 'lang-language', {
		render: () => el( PluginPostStatusInfo, { className: 'lang-language-info' }, el( LanguageRows ) ),
	} );
} )( window.wp, window.langEditorSettings );
