/**
 * Settings printed by lang_enqueue_editor_assets(): the site languages, the
 * meta key of the post language and the translatable post types.
 *
 * Language names are shortened ("English (United States)" → "English") unless
 * another site language shares the base name.
 */
const settings = window.langEditorSettings;

if ( settings ) {
	const baseName = ( name ) => name.replace( /\s*\(.*\)\s*$/, '' );

	settings.languages = settings.languages.map( ( item ) => {
		const base = baseName( item.name );
		const shared =
			settings.languages.filter(
				( other ) => baseName( other.name ) === base
			).length > 1;

		return { ...item, name: shared ? item.name : base };
	} );
}

export default settings;

/**
 * Whether a locale is one of the site languages.
 *
 * @param {string} locale Locale.
 * @return {boolean} Whether it is a site language.
 */
export function isSiteLanguage( locale ) {
	return settings.languages.some( ( item ) => item.locale === locale );
}

/**
 * Returns the display name of a locale.
 *
 * @param {string} locale Locale.
 * @return {string} Name, or the locale when it is not a site language.
 */
export function languageName( locale ) {
	const language = settings.languages.find(
		( item ) => item.locale === locale
	);

	return language ? language.name : locale;
}

/**
 * Converts a WordPress locale to a BCP 47 tag for `lang` attributes.
 *
 * @param {string} locale Locale, such as `es_ES`.
 * @return {string} Tag, such as `es-ES`.
 */
export function tag( locale ) {
	return locale.replace( /_/g, '-' );
}
