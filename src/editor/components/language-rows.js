/**
 * WordPress dependencies
 */
import { __ } from '@wordpress/i18n';
import { useState, useMemo, useEffect } from '@wordpress/element';
import { useSelect, useDispatch } from '@wordpress/data';
import { store as coreStore } from '@wordpress/core-data';
import { store as editorStore } from '@wordpress/editor';
import { Button, Spinner } from '@wordpress/components';
import { plus } from '@wordpress/icons';
import apiFetch from '@wordpress/api-fetch';

/**
 * Internal dependencies
 */
import settings, { isSiteLanguage, tag } from '../settings';
import LanguageDropdown from './language-dropdown';
import Row from './row';

const STATUSES = [ 'publish', 'future', 'draft', 'pending', 'private' ];

const STATUS_LABELS = {
	publish: __( 'Published', 'lang' ),
	future: __( 'Scheduled', 'lang' ),
	draft: __( 'Draft', 'lang' ),
	pending: __( 'Pending', 'lang' ),
	private: __( 'Private', 'lang' ),
};

/**
 * The language row and one row per other site language.
 *
 * @return {?Element} Rows, or null for post types without languages.
 */
export default function LanguageRows() {
	const [ creating, setCreating ] = useState( null );
	const [ created, setCreated ] = useState( {} );
	const [ error, setError ] = useState( null );
	const [ rowAnchor, setRowAnchor ] = useState( null );

	// The language (registered meta, stored in the post_locale column) and the
	// translation group (a taxonomy term) are on the post record, so
	// real-time collaboration syncs them to every collaborator.
	const { postId, postType, storedLanguage, groupId, rev, isNew } = useSelect(
		( select ) => {
			const editor = select( editorStore );
			const meta = editor.getEditedPostAttribute( 'meta' ) || {};

			return {
				postId: editor.getCurrentPostId(),
				postType: editor.getCurrentPostType(),
				storedLanguage: meta[ settings.metaKey ] || '',
				groupId:
					( editor.getEditedPostAttribute( 'wp_translation_group' ) ||
						[] )[ 0 ] || 0,
				rev: meta._lang_translations_rev || '',
				isNew: editor.isEditedPostNew(),
			};
		},
		[]
	);

	const language = isSiteLanguage( storedLanguage )
		? storedLanguage
		: settings.languages[ 0 ].locale;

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
		( select ) =>
			query
				? select( coreStore ).getEntityRecords(
						'postType',
						postType,
						query
					)
				: [],
		[ postType, query ]
	);

	// A collaborator created or linked a translation: reload the list.
	const { invalidateResolution } = useDispatch( coreStore );
	useEffect( () => {
		if ( rev && query ) {
			invalidateResolution( 'getEntityRecords', [
				'postType',
				postType,
				query,
			] );
		}
	}, [ rev ] ); // eslint-disable-line react-hooks/exhaustive-deps

	const { editPost } = useDispatch( editorStore );

	if ( ! settings.postTypes.includes( postType ) ) {
		return null;
	}

	const translations = {};
	( records || [] ).forEach( ( record ) => {
		if (
			record.id !== postId &&
			record.language &&
			! translations[ record.language ]
		) {
			translations[ record.language ] = record.id;
		}
	} );
	Object.assign( translations, created );
	delete translations[ language ];

	const usedByOthers = Object.keys( translations );

	function createTranslation( locale ) {
		setCreating( locale );
		setError( null );

		apiFetch( {
			path: '/lang/v1/translations',
			method: 'POST',
			data: { post: postId, locale },
		} )
			.then( ( result ) => {
				setCreated( { ...created, [ locale ]: result.id } );
				// The server linked the posts. Apply the link as an edit of this
				// post too, so it reaches the other collaborators through RTC.
				editPost( {
					wp_translation_group: [ result.group ],
					meta: {
						[ settings.metaKey ]: language,
						_lang_translations_rev: String( Date.now() ),
					},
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
			const record = records
				? records.find( ( item ) => item.id === id )
				: null;

			if ( ! record ) {
				return <Spinner />;
			}

			return (
				<span className="lang-language__translation">
					<a
						href={ 'post.php?post=' + id + '&action=edit' }
						lang={ tag( locale ) }
					>
						{ record.title.raw || __( '(no title)', 'lang' ) }
					</a>
					<span className="lang-language__status">
						{ STATUS_LABELS[ record.status ] || record.status }
					</span>
				</span>
			);
		}

		if ( isNew ) {
			return (
				<span className="lang-language__status">
					{ __( 'Save the post first', 'lang' ) }
				</span>
			);
		}

		return (
			<Button
				variant="link"
				icon={ plus }
				iconSize={ 18 }
				className="lang-language__add"
				isBusy={ creating === locale }
				disabled={ !! creating }
				onClick={ () => createTranslation( locale ) }
			>
				{ __( 'Add translation', 'lang' ) }
			</Button>
		);
	}

	return (
		<div className="lang-language">
			<Row label={ __( 'Language', 'lang' ) } rowRef={ setRowAnchor }>
				<LanguageDropdown
					anchor={ rowAnchor }
					language={ language }
					usedByOthers={ usedByOthers }
					onChange={ ( value ) =>
						editPost( { meta: { [ settings.metaKey ]: value } } )
					}
				/>
			</Row>
			{ settings.languages
				.filter( ( item ) => item.locale !== language )
				.map( ( item ) => (
					<Row
						key={ item.locale }
						label={
							<span lang={ tag( item.locale ) }>
								{ item.name }
							</span>
						}
						className="lang-language__row"
					>
						{ translationControl( item.locale ) }
					</Row>
				) ) }
			{ error && (
				<p className="lang-language__error" role="alert">
					{ error }
				</p>
			) }
		</div>
	);
}
