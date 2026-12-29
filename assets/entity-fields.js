/**
 * API field of the post summary (Entity Fields API, WordPress 7.2+): shown for imported posts only, and its popover
 * (the panel layout gives the pencil and the native popover): where the fields come from, and the links to the imports
 * and to the mapping, each under a label. The texts come translated from the REST API. Native components only.
 */
const { createElement: el, Fragment } = window.wp.element;
const { BaseControl, ExternalLink } = window.wp.components;

const Edit = ({ data }) => {
	const panel = data.sobre_api_panel;
	if (!panel) {
		return null;
	}
	return el(
		Fragment,
		null,
		el('span', null, panel.description),
		panel.links.map((link, i) => {
			const id = 'sobre-api-link-' + i;
			return el(
				'p',
				{ key: link.url },
				el(BaseControl.VisualLabel, { id }, link.label),
				el(ExternalLink, { href: link.url, 'aria-describedby': id }, link.text)
			);
		})
	);
};

export default {
	sobre_api_source: {
		Edit,
		isVisible: (item) => !!item.sobre_api_source,
	},
};
