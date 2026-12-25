/**
 * WordPress dependencies.
 */
import { safeHTML } from '@wordpress/dom';
import { RawHTML, WPElement } from '@wordpress/element';
import { decodeEntities } from '@wordpress/html-entities';

/**
 * Field value component.
 *
 * Strings are rendered as text. Only fields that set `allow_html` render
 * HTML, which the server already passed through `wp_kses_post()`.
 *
 * @param {object} props Component props.
 * @param {any} props.value Value to render.
 * @param {boolean} props.allowHtml Whether the value can contain HTML.
 * @returns {WPElement} Value component.
 */
export default ({ value, allowHtml = false }) => {
	if (typeof value === 'object') {
		const json = JSON.stringify(value, null, 2);

		return <pre>{json}</pre>;
	}

	if (typeof value === 'string') {
		if (value.indexOf('{') === 0) {
			try {
				const data = JSON.parse(value);
				const json = JSON.stringify(data, null, 2);

				return <pre>{json}</pre>;
			} catch (e) {
				return <pre>{value}</pre>;
			}
		}

		if (allowHtml) {
			return <RawHTML>{safeHTML(value)}</RawHTML>;
		}

		// Some values are escaped on the server for the old HTML rendering.
		const text = decodeEntities(value);

		return text.indexOf('\n') !== -1 ? <pre>{text}</pre> : text;
	}

	return value.toString();
};
