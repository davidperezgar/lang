/**
 * WordPress dependencies
 */
import { __, sprintf } from '@wordpress/i18n';
import { Button, Dropdown, SelectControl } from '@wordpress/components';

/**
 * Internal dependencies
 */
import settings, { languageName, tag } from '../settings';

const POPOVER_PROPS = { placement: 'left-start', offset: 36, shift: true };

/**
 * The language of the post, with a popover to change it.
 *
 * @param {Object}                   props              Props.
 * @param {string}                   props.language     Locale of the post.
 * @param {string[]}                 props.usedByOthers Locales that other posts of the group already use.
 * @param {(locale: string) => void} props.onChange     Called with the new locale.
 * @param {Element}                  props.anchor       Element the popover is anchored to.
 * @return {Element} Dropdown.
 */
export default function LanguageDropdown( {
	language,
	usedByOthers,
	onChange,
	anchor,
} ) {
	return (
		<Dropdown
			popoverProps={ { anchor, ...POPOVER_PROPS } }
			className="lang-language__dropdown"
			contentClassName="lang-language__popover"
			focusOnMount
			renderToggle={ ( { isOpen, onToggle } ) => (
				<Button
					size="compact"
					variant="tertiary"
					className="lang-language__toggle"
					aria-expanded={ isOpen }
					aria-label={ sprintf(
						/* translators: %s: Language name. */
						__( 'Change language: %s', 'lang' ),
						languageName( language )
					) }
					onClick={ onToggle }
				>
					<span lang={ tag( language ) }>
						{ languageName( language ) }
					</span>
				</Button>
			) }
			renderContent={ () => (
				<div className="lang-language__popover-content">
					<h2 className="lang-language__popover-title">
						{ __( 'Language', 'lang' ) }
					</h2>
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Language of this post', 'lang' ) }
						value={ language }
						options={ settings.languages.map( ( item ) => ( {
							value: item.locale,
							label: item.name,
							disabled: usedByOthers.includes( item.locale ),
						} ) ) }
						onChange={ onChange }
					/>
					<p className="lang-language__help">
						{ __(
							'Changing the language keeps the linked translations.',
							'lang'
						) }
					</p>
				</div>
			) }
		/>
	);
}
