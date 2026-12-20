/**
 * One row of the post summary panel: a label and a control.
 *
 * @param {Object}                          props           Props.
 * @param {Element}                         props.label     Label.
 * @param {string}                          props.className Extra class name.
 * @param {Element}                         props.children  Control.
 * @param {(element: ?HTMLElement) => void} props.rowRef    Ref callback, used to anchor the popover.
 * @return {Element} Row.
 */
export default function Row( { label, className, children, rowRef } ) {
	return (
		<div
			className={ 'lang-language__field ' + ( className || '' ) }
			ref={ rowRef }
		>
			<div className="lang-language__label">{ label }</div>
			<div className="lang-language__control">{ children }</div>
		</div>
	);
}
