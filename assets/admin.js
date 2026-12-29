/**
 * Sobre API Content, admin page only, no library: lines added and removed (routes, parameters), the two columns of
 * the field mapping, the lists with a search box and the choice of a fallback image in the Media Library.
 */
(() => {
	'use strict';

	function key() {
		return Math.random().toString(36).slice(2, 12);
	}

	function copy(templateId, row, route) {
		const html = document.getElementById(templateId).innerHTML;

		return html.split('__ROW__').join(row).split('__ROUTE__').join(route || row);
	}

	/* Lists with a search box: the select stays in the form, a text field filters its options. */
	function search(select) {
		if (select.dataset.sobreReady) {
			return;
		}
		select.dataset.sobreReady = '1';
		const box = document.createElement('div');
		const input = document.createElement('input');
		const list = document.createElement('ul');
		let active = -1;
		box.className = 'sobre-api-combo';
		input.type = 'text';
		input.className = 'regular-text code';
		input.id = select.id + '-search';
		input.autocomplete = 'off';
		input.setAttribute('role', 'combobox');
		input.setAttribute('aria-expanded', 'false');
		input.setAttribute('aria-controls', select.id + '-options');
		input.placeholder = select.options[0] ? select.options[0].text : '';
		list.id = select.id + '-options';
		list.setAttribute('role', 'listbox');
		list.hidden = true;
		const label = document.querySelector('label[for="' + select.id + '"]');
		if (label) {
			label.htmlFor = input.id;
		}
		// A hidden required select would block the form without saying why: the search box carries it
		if (select.required) {
			select.required = false;
			input.required = true;
		}
		select.hidden = true;
		select.parentNode.insertBefore(box, select);
		box.appendChild(input);
		box.appendChild(list);
		box.appendChild(select);

		function current() {
			input.value = select.value;
		}

		function open(filter) {
			const words = filter.toLowerCase();
			list.innerHTML = '';
			active = -1;
			Array.from(select.options).forEach((option) => {
				const sample = option.dataset.sample || '';
				if (words && (option.value + ' ' + sample).toLowerCase().indexOf(words) === -1) {
					return;
				}
				const item = document.createElement('li');
				item.setAttribute('role', 'option');
				item.dataset.value = option.value;
				const path = document.createElement(option.value ? 'code' : 'em');
				path.textContent = option.text;
				item.appendChild(path);
				if (sample) {
					const example = document.createElement('span');
					example.textContent = sample;
					item.appendChild(example);
				}
				if (option.value === select.value) {
					item.setAttribute('aria-selected', 'true');
				}
				list.appendChild(item);
			});
			list.hidden = false;
			input.setAttribute('aria-expanded', 'true');
		}

		function close() {
			list.hidden = true;
			input.setAttribute('aria-expanded', 'false');
			current();
		}

		function choose(value) {
			select.value = value;
			select.dispatchEvent(new Event('change', { bubbles: true }));
			close();
		}

		function move(step) {
			const items = list.querySelectorAll('li');
			if (!items.length) {
				return;
			}
			active = (active + step + items.length) % items.length;
			items.forEach((item, i) => {
				item.classList.toggle('is-active', i === active);
			});
			items[active].scrollIntoView({ block: 'nearest' });
		}

		current();
		input.addEventListener('focus', () => {
			input.select();
			open('');
		});
		input.addEventListener('input', () => {
			open(input.value);
		});
		input.addEventListener('blur', () => {
			setTimeout(close, 150);
		});
		input.addEventListener('keydown', (event) => {
			if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
				event.preventDefault();
				if (list.hidden) {
					open('');
				}
				move(event.key === 'ArrowDown' ? 1 : -1);
			} else if (event.key === 'Enter') {
				event.preventDefault();
				const item = list.querySelectorAll('li')[active < 0 ? 0 : active];
				if (!list.hidden && item) {
					choose(item.dataset.value);
				}
			} else if (event.key === 'Escape') {
				close();
			}
		});
		list.addEventListener('mousedown', (event) => {
			const item = event.target.closest('li');
			if (item) {
				event.preventDefault();
				choose(item.dataset.value);
			}
		});
	}

	function searches(root) {
		root.querySelectorAll('select[data-sobre-search]').forEach(search);
	}

	/* Field mapping: one panel shown at a time, its entry marked in the list. */
	function show(id) {
		document.querySelectorAll('.sobre-api-panel').forEach((panel) => {
			panel.hidden = panel.id !== id;
		});
		document.querySelectorAll('.sobre-api-field-item').forEach((item) => {
			item.setAttribute('aria-current', item.dataset.sobreShow === id ? 'true' : 'false');
		});
		const panels = document.getElementById('sobre-api-field-panels');
		if (panels) {
			panels.classList.toggle('has-panel', !!document.getElementById(id));
		}
	}

	function entry(panel) {
		return document.querySelector(`[data-sobre-show="${panel.id}"]`);
	}

	document.addEventListener('click', (event) => {
		const target = event.target;
		const add = target.closest('[data-sobre-add]');
		if (add) {
			const container = document.getElementById(add.dataset.sobreTarget);
			container.insertAdjacentHTML('beforeend', copy(add.dataset.sobreAdd, key(), add.dataset.route));
			searches(container.lastElementChild);
			const first = container.lastElementChild.querySelector('input:not([type=hidden]):not([type=checkbox]):not([type=radio]), select');
			if (first) {
				first.focus();
			}
			return;
		}
		const copyButton = target.closest('[data-sobre-copy]');
		if (copyButton) {
			const field = document.getElementById(copyButton.dataset.sobreCopy);
			field.select();
			navigator.clipboard?.writeText(field.value).then(() => {
				const label = copyButton.textContent;
				copyButton.textContent = copyButton.dataset.done;
				setTimeout(() => {
					copyButton.textContent = label;
				}, 2000);
			});
			return;
		}
		const remove = target.closest('[data-sobre-remove]');
		if (remove) {
			if (!remove.dataset.confirm || window.confirm(remove.dataset.confirm)) {
				remove.closest(remove.dataset.sobreRemove).remove();
			}
			return;
		}
		if (target.closest('[data-sobre-add-field]')) {
			const row = key();
			document.getElementById('sobre-api-field-list').insertAdjacentHTML('beforeend', copy('sobre-api-tpl-item', row));
			const panels = document.getElementById('sobre-api-field-panels');
			// After the other panels: the fields are saved in the order of the list
			panels.querySelector('.sobre-api-mapping-empty').insertAdjacentHTML('beforebegin', copy('sobre-api-tpl-panel', row));
			const added = document.getElementById('sobre-field-' + row);
			searches(added);
			show(added.id);
			const path = added.querySelector('input, select');
			if (path) {
				path.focus();
			}
			return;
		}
		const item = target.closest('[data-sobre-show]');
		if (item) {
			show(item.dataset.sobreShow);
			// Back up to the settings, which may be far above with many fields
			const heading = document.getElementById('sobre-api-other-fields');
			if (heading && heading.getBoundingClientRect().top < 0) {
				heading.scrollIntoView({ behavior: 'smooth', block: 'start' });
			}
			return;
		}
		const drop = target.closest('[data-sobre-remove-field]');
		if (drop && (!drop.dataset.confirm || window.confirm(drop.dataset.confirm))) {
			const panel = document.getElementById(drop.dataset.sobreRemoveField);
			entry(panel).closest('li').remove();
			panel.remove();
			const next = document.querySelector('.sobre-api-field-item');
			show(next ? next.dataset.sobreShow : '');
			return;
		}
		const media = target.closest('[data-sobre-media]');
		if (media && window.wp && wp.media) {
			const frame = wp.media({ title: media.dataset.title, library: { type: 'image' }, multiple: false });
			frame.on('select', () => {
				const image = frame.state().get('selection').first().toJSON();
				document.getElementById(media.dataset.sobreMedia).value = image.id;
				const preview = document.getElementById(media.dataset.preview);
				const url = image.sizes && image.sizes.thumbnail ? image.sizes.thumbnail.url : image.url;
				preview.innerHTML = '';
				const img = document.createElement('img');
				img.src = url;
				img.alt = '';
				img.width = 60;
				preview.appendChild(img);
			});
			frame.open();
			return;
		}
		const clear = target.closest('[data-sobre-media-clear]');
		if (clear) {
			document.getElementById(clear.dataset.sobreMediaClear).value = '';
			document.getElementById(clear.dataset.preview).innerHTML = '';
		}
	});

	/* A long action (import, reading the API): a spinner and a message, and no second click. */
	function busy(element) {
		const spinner = document.createElement('span');
		const message = document.createElement('span');
		spinner.className = 'spinner is-active sobre-api-busy';
		message.className = 'description';
		message.setAttribute('role', 'status');
		message.textContent = element.dataset.sobreBusy;
		element.setAttribute('aria-disabled', 'true');
		element.classList.add('disabled');
		element.after(spinner, message);
	}

	document.addEventListener('submit', (event) => {
		const button = event.submitter;
		if (!button || !button.dataset.sobreBusy) {
			return;
		}
		// The button stays enabled, so that its value is sent; the form refuses a second sending
		if (event.target.dataset.sobreSent) {
			event.preventDefault();
			return;
		}
		event.target.dataset.sobreSent = '1';
		busy(button);
	});

	document.addEventListener('click', (event) => {
		const link = event.target.closest('a[data-sobre-busy]');
		if (link && !link.getAttribute('aria-disabled')) {
			busy(link);
		}
	});

	/* What is typed shows in the summary of its route or in its entry of the list of fields. */
	function refresh(element) {
		if (element.matches('[data-sobre-name]')) {
			const summary = element.closest('details').querySelector('summary strong');
			summary.textContent = element.value || summary.dataset.empty;
		}
		const panel = element.closest('.sobre-api-panel');
		if (!panel) {
			return;
		}
		const button = entry(panel);
		const label = panel.querySelector('[data-sobre-label-input]').value;
		const path = panel.querySelector('[name$="[path]"]').value;
		const type = panel.querySelector('[name$="[type]"]');
		button.querySelector('[data-sobre-path]').textContent = path;
		button.querySelector('[data-sobre-type]').textContent = type.options[type.selectedIndex].text;
		const strong = button.querySelector('[data-sobre-label]');
		strong.textContent = label || path || strong.dataset.empty;
	}

	document.addEventListener('input', (event) => {
		refresh(event.target);
	});
	document.addEventListener('change', (event) => {
		refresh(event.target);
		pagination(event.target);
	});

	// Usual name of the parameter for the chosen pagination: page for a page number, offset for a token (Airtable)
	function pagination(radio) {
		if (radio.type !== 'radio' || !/\[pagination\]\[type\]$/.test(radio.name)) {
			return;
		}
		const param = radio.closest('table').querySelector('input[name$="[pagination][param]"]');
		const usual = { page: 'page', token: 'offset' };
		if (param && usual[radio.value] && (param.value === '' || param.value === 'page' || param.value === 'offset')) {
			param.value = usual[radio.value];
		}
	}

	document.addEventListener('DOMContentLoaded', () => {
		// An import runs in the background: its state is read again until it is finished
		const refresh = document.querySelector('[data-sobre-refresh]');
		if (refresh) {
			setTimeout(() => {
				const url = new URL(window.location.href);
				url.searchParams.delete('sobre-api-message');
				window.location.replace(url.toString());
			}, refresh.dataset.sobreRefresh * 1000);
		}
		searches(document);
		const first = document.querySelector('.sobre-api-field-item');
		if (document.getElementById('sobre-api-field-panels')) {
			show(first ? first.dataset.sobreShow : '');
		}
	});
})();
