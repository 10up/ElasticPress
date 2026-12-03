/**
 * WordPress dependencies.
 */
import { removeInvalidHTML } from '@wordpress/dom';
import { applyFilters } from '@wordpress/hooks';

/**
 * Internal dependencies.
 */
import { escapeRegExp } from './helpers';

/**
 * Helpers to display post titles that come from the index.
 *
 * Titles are indexed as saved, so they can have HTML. WordPress displays titles as HTML, so
 * formatting such as `<em>` is kept, but only the tags and attributes of the schema below.
 * Everything is done on a DOM in an inert document and serialized back, never with string
 * replacements, so the HTML cannot be turned into something else (e.g. an attribute value
 * becoming new attributes).
 *
 * @since 5.3.7
 */

/**
 * Inline formatting tags allowed in titles, and the attributes allowed in each of them.
 *
 * Links and media are not allowed: titles are shown inside links.
 */
const ALLOWED_TAGS = {
	abbr: ['title'],
	b: [],
	cite: [],
	code: [],
	del: [],
	em: [],
	i: [],
	ins: [],
	mark: [],
	q: [],
	s: [],
	small: [],
	span: [],
	strong: [],
	sub: [],
	sup: [],
	u: [],
};

/**
 * Matches any class name.
 *
 * The `removeInvalidHTML()` of older WordPress versions, like 6.2, does not accept `*` for
 * classes and removes all of them, so a RegExp is used.
 */
const ANY_CLASS = /.*/;

/**
 * Replace `*` in the allowed classes of a schema with a RegExp, which all WordPress versions
 * support.
 *
 * @param {object}  schema  Schema, in the format of `removeInvalidHTML()`.
 * @param {WeakSet} visited Schemas already handled, as children can point back to a parent.
 */
const normalizeClasses = (schema, visited = new WeakSet()) => {
	if (!schema || typeof schema !== 'object' || visited.has(schema)) {
		return;
	}
	visited.add(schema);

	Object.values(schema).forEach((settings) => {
		if (!settings || typeof settings !== 'object') {
			return;
		}
		if (Array.isArray(settings.classes)) {
			settings.classes = settings.classes.map((item) => (item === '*' ? ANY_CLASS : item));
		}
		normalizeClasses(settings.children, visited);
	});
};

/**
 * Get the schema of the HTML allowed in titles, in the format of `removeInvalidHTML()`.
 *
 * @returns {object} Schema.
 */
export const getTitleSchema = () => {
	const schema = { '#text': {} };

	Object.entries(ALLOWED_TAGS).forEach(([tag, attributes]) => {
		schema[tag] = { attributes, classes: [ANY_CLASS] };
	});

	// Allowed tags can contain each other.
	Object.keys(ALLOWED_TAGS).forEach((tag) => {
		schema[tag].children = schema;
	});

	/**
	 * Filter the HTML allowed in post titles shown by Autosuggest and Instant Results.
	 *
	 * Uses the schema format of `removeInvalidHTML()` from `@wordpress/dom`: tag names as keys,
	 * with the allowed `attributes`, `classes` (names, RegExps, or `*`), and `children`.
	 * Text nodes need the `#text` key.
	 *
	 * @filter ep.titleAllowedHTML
	 * @since 5.3.7
	 *
	 * @param {object} schema Schema.
	 * @returns {object} New schema.
	 */
	const filteredSchema = applyFilters('ep.titleAllowedHTML', schema);

	normalizeClasses(filteredSchema);

	return filteredSchema;
};

/**
 * Remove the HTML not allowed in titles. Text inside removed tags is kept.
 *
 * @param {string} title Title HTML.
 * @returns {string} Safe title HTML.
 */
export const sanitizeTitle = (title) => removeInvalidHTML(String(title ?? ''), getTitleSchema());

/**
 * Parse HTML into the body of an inert document: no scripts run and nothing is loaded.
 *
 * @param {string} html HTML.
 * @returns {HTMLElement} Body element.
 */
const parse = (html) => {
	const doc = document.implementation.createHTMLDocument('');
	doc.body.innerHTML = html;

	return doc.body;
};

/**
 * Get the text of a title, without tags and with entities decoded.
 *
 * @param {string} title Title HTML.
 * @returns {string} Text.
 */
export const getTitleText = (title) => parse(String(title ?? '')).textContent;

/**
 * Wrap the search terms found in the text of an HTML string with a highlight element.
 *
 * Only text nodes are changed, so terms found in tags or attributes are not touched.
 *
 * @param {string}   html      Safe HTML (see `sanitizeTitle()`).
 * @param {string[]} terms     Search terms. Matched at the start of words, ignoring case.
 * @param {string}   tag       Highlight element name, e.g. `mark`.
 * @param {string}   className Optional class of the highlight element.
 * @returns {string} HTML.
 */
export const highlightHTML = (html, terms, tag, className = '') => {
	const parts = terms.map((term) => term.trim()).filter(Boolean);

	if (!tag || !parts.length) {
		return html;
	}

	const body = parse(html);
	const doc = body.ownerDocument;
	const regex = new RegExp(`\\b(${parts.map(escapeRegExp).join('|')})`, 'gi');

	const createHighlight = (text) => {
		let element;

		try {
			element = doc.createElement(tag);
		} catch (e) {
			element = doc.createElement('mark');
		}

		if (className) {
			element.className = className;
		}

		element.textContent = text;

		return element;
	};

	const walker = doc.createTreeWalker(body, window.NodeFilter.SHOW_TEXT);
	const textNodes = [];

	while (walker.nextNode()) {
		textNodes.push(walker.currentNode);
	}

	textNodes.forEach((node) => {
		// With a capturing group, odd items are the matches.
		const pieces = node.nodeValue.split(regex);

		if (pieces.length < 2) {
			return;
		}

		const fragment = doc.createDocumentFragment();

		pieces.forEach((piece, index) => {
			if (index % 2) {
				fragment.appendChild(createHighlight(piece));
			} else if (piece) {
				fragment.appendChild(doc.createTextNode(piece));
			}
		});

		node.replaceWith(fragment);
	});

	return body.innerHTML;
};
