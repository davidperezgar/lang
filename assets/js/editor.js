/**
 * "Language" panel in the post sidebar: the language of the post and its translations.
 *
 * Plain script on the wp.* globals, no build step yet.
 */
( function ( wp, settings ) {
	if ( ! settings ) {
		return;
	}

	const el = wp.element.createElement;
	const { useState } = wp.element;
	const { useSelect, useDispatch } = wp.data;
	const { PluginDocumentSettingPanel } = wp.editor;
	const { SelectControl, Button, ExternalLink, Notice, Spinner } = wp.components;
	const { __, sprintf } = wp.i18n;
	const apiFetch = wp.apiFetch;

	const STATUSES = [ 'publish', 'future', 'draft', 'pending', 'private' ];

	function languageName( locale ) {
		const language = settings.languages.find( ( item ) => item.locale === locale );
		return language ? language.name : locale;
	}

	function LanguagePanel() {
		const [ creating, setCreating ] = useState( null );
		const [ created, setCreated ] = useState( {} );
		const [ error, setError ] = useState( null );

		const { postId, postType, language, savedTranslations, isNew } = useSelect( ( select ) => {
			const editor = select( 'core/editor' );
			return {
				postId: editor.getCurrentPostId(),
				postType: editor.getCurrentPostType(),
				language: editor.getEditedPostAttribute( 'language' ),
				savedTranslations: editor.getEditedPostAttribute( 'translations' ) || {},
				isNew: editor.isEditedPostNew(),
			};
		}, [] );

		const translations = Object.assign( {}, savedTranslations, created );
		const otherIds = Object.keys( translations )
			.filter( ( locale ) => translations[ locale ] !== postId )
			.map( ( locale ) => translations[ locale ] );

		const records = useSelect(
			( select ) =>
				otherIds.length
					? select( 'core' ).getEntityRecords( 'postType', postType, {
							include: otherIds,
							status: STATUSES,
							per_page: otherIds.length,
							context: 'edit',
					  } )
					: [],
			[ postType, otherIds.join( ',' ) ]
		);

		const { editPost } = useDispatch( 'core/editor' );

		if ( ! settings.postTypes.includes( postType ) || ! language ) {
			return null;
		}

		function createTranslation( locale ) {
			setCreating( locale );
			setError( null );

			apiFetch( {
				path: '/lang/v1/translations',
				method: 'POST',
				data: { post: postId, locale },
			} )
				.then( ( result ) => {
					setCreated( Object.assign( {}, created, { [ locale ]: result.id } ) );
					if ( result.edit_link ) {
						window.open( result.edit_link, '_blank', 'noopener' );
					}
				} )
				.catch( ( err ) => setError( err.message ) )
				.finally( () => setCreating( null ) );
		}

		const usedByOthers = Object.keys( translations ).filter(
			( locale ) => translations[ locale ] !== postId
		);

		const rows = settings.languages
			.filter( ( item ) => item.locale !== language )
			.map( ( item ) => {
				const id = translations[ item.locale ];
				const record = id && records ? records.find( ( r ) => r.id === id ) : null;
				let action;

				if ( id ) {
					action = record
						? el(
								ExternalLink,
								{ href: 'post.php?post=' + id + '&action=edit' },
								record.title.raw || __( '(no title)', 'lang' ),
								' · ',
								record.status
						  )
						: el( Spinner );
				} else if ( isNew ) {
					action = el( 'span', { className: 'description' }, __( 'Save the post first.', 'lang' ) );
				} else {
					action = el(
						Button,
						{
							variant: 'secondary',
							size: 'small',
							isBusy: creating === item.locale,
							disabled: !! creating,
							onClick: () => createTranslation( item.locale ),
						},
						__( 'Add translation', 'lang' )
					);
				}

				return el(
					'li',
					{ key: item.locale, style: { display: 'flex', justifyContent: 'space-between', gap: '8px', alignItems: 'center', marginBottom: '8px' } },
					el( 'span', { lang: item.locale.replace( '_', '-' ) }, item.name ),
					action
				);
			} );

		return el(
			PluginDocumentSettingPanel,
			{ name: 'lang-language', title: __( 'Language', 'lang' ), className: 'lang-language-panel' },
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
				onChange: ( value ) => editPost( { language: value } ),
			} ),
			settings.languages.length > 1 &&
				el(
					'div',
					{ style: { marginTop: '16px' } },
					el( 'h3', { style: { fontSize: '11px', textTransform: 'uppercase', fontWeight: 500 } }, __( 'Translations', 'lang' ) ),
					el( 'ul', { style: { margin: 0 } }, rows )
				),
			settings.languages.length < 2 &&
				el(
					'p',
					{ className: 'description' },
					/* translators: %s: Language name. */
					sprintf( __( 'Add more content languages in Settings → General to translate this post from %s.', 'lang' ), languageName( language ) )
				),
			error && el( Notice, { status: 'error', isDismissible: false }, error )
		);
	}

	wp.plugins.registerPlugin( 'lang-language', { render: LanguagePanel } );
} )( window.wp, window.langEditorSettings );
