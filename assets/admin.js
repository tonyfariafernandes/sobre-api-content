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

	/* The paths offered by the API, sent once in the page and shared by every choice of a path: path => example. */
	const pathLists = {};
	function pathsOf(select) {
		const set = select.dataset.sobrePaths;
		if (!set) {
			return null;
		}
		if (!(set in pathLists)) {
			const data = document.getElementById('sobre-api-paths-' + set);
			pathLists[set] = data ? JSON.parse(data.textContent) : {};
		}

		return pathLists[set];
	}

	// The chosen path must be an option of the select, which only holds it (the list of the page offers the others)
	function ensureOption(select, value) {
		if (value && ![...select.options].some((option) => option.value === value)) {
			select.add(new Option(value, value));
		}
	}

	/* Lists with a search box: the select stays in the form, a text field filters the paths. */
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

		function entry(value, text, sample, typed) {
			const item = document.createElement('li');
			item.setAttribute('role', 'option');
			item.dataset.value = value;
			const path = document.createElement(value && !typed ? 'code' : 'em');
			path.textContent = text;
			item.appendChild(path);
			if (sample) {
				const example = document.createElement('span');
				example.textContent = sample;
				item.appendChild(example);
			}
			if (value === select.value && !typed) {
				item.setAttribute('aria-selected', 'true');
			}
			list.appendChild(item);
		}

		// The empty choice, then the paths of the page (or the options of a plain select) that contain the words typed;
		// a path typed that is not offered can be used as it is (an API whose example does not show it)
		function open(filter) {
			const words = filter.toLowerCase();
			const paths = pathsOf(select);
			list.innerHTML = '';
			active = -1;
			const typed = filter.trim();
			if (!words && select.options[0] && !select.options[0].value) {
				entry('', select.options[0].text, '', false);
			}
			const values = paths ? Object.entries(paths) : [...select.options].filter((option) => option.value).map((option) => [option.value, option.dataset.sample || '']);
			let shown = 0;
			for (const [value, sample] of values) {
				if (words && (value + ' ' + sample).toLowerCase().indexOf(words) === -1) {
					continue;
				}
				// A long list is cut: typing narrows it
				if (++shown > 300) {
					break;
				}
				entry(value, value, sample, false);
			}
			// Last: the path typed as it is, when the list does not offer it (Enter takes the first path found)
			if (paths && typed && !(typed in paths)) {
				entry(typed, select.dataset.use.replace('%s', typed), '', true);
			}
			list.hidden = false;
			input.setAttribute('aria-expanded', 'true');
		}

		function close() {
			list.hidden = true;
			input.setAttribute('aria-expanded', 'false');
			current();
		}

		function choose(value) {
			ensureOption(select, value);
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

	// A path that the example of the API does not have: the field and the line of the list in orange, a short tooltip
	function missing(select) {
		const paths = pathsOf(select);
		const absent = !!(select.value && paths && !(select.value in paths));
		const box = select.closest('.sobre-api-combo') || select;
		box.classList.toggle('is-missing', absent);
		const input = box.querySelector('input') || select;
		input.title = absent ? select.dataset.missingText : '';
		const panel = select.closest('.sobre-api-panel');
		const line = panel && document.querySelector(`li[data-sobre-field="${panel.id}"]`);
		if (line && /\[path\]$/.test(select.name)) {
			line.classList.toggle('is-missing', absent);
			line.querySelector('[data-sobre-path]').title = absent ? select.dataset.missingText : '';
		}
	}

	/*
	 * Languages (Polylang, every language in columns): one language shown at a time. The language of the mapping shows
	 * the whole mapping; another one only the column of the title and of each field in that language, kept in hidden
	 * inputs (an empty column: the same value in every language).
	 */
	let languageData;
	let shownLanguage = '';
	function langData() {
		if (languageData === undefined) {
			const data = document.getElementById('sobre-api-languages');
			languageData = data ? JSON.parse(data.textContent) : null;
		}

		return languageData;
	}

	function getLang(box, language) {
		const input = box.querySelector(`input[data-lang="${language}"]`);

		return input ? input.value : '';
	}

	function setLang(box, language, value) {
		let input = box.querySelector(`input[data-lang="${language}"]`);
		if (!value) {
			if (input) {
				input.remove();
			}
			return;
		}
		if (!input) {
			input = document.createElement('input');
			input.type = 'hidden';
			input.dataset.lang = language;
			input.name = box.dataset.sobreLangName + '[' + language + ']';
			box.appendChild(input);
		}
		input.value = value;
	}

	// The hidden columns and the path of the mapping that go with a language row (the row just above it)
	function langParts(row) {
		const above = row.previousElementSibling;

		return { box: above.querySelector('.sobre-api-lang-values'), source: above.querySelector('select[data-sobre-search], input[name$="[path]"], input[name$="[title_path]"]') };
	}

	function setComboValue(select, value) {
		ensureOption(select, value);
		select.value = value;
		const input = document.getElementById(select.id + '-search');
		if (input) {
			input.value = value;
		}
	}

	function refreshLanguage() {
		const data = langData();
		if (!data) {
			return;
		}
		const other = shownLanguage !== '' && shownLanguage !== data.source;
		document.body.classList.toggle('sobre-api-is-lang', other);
		const name = other ? data.languages[shownLanguage].name : '';
		let filled = 0;
		let total = 0;
		let absent = 0;
		document.querySelectorAll('.sobre-api-lang-row').forEach((row) => {
			if (row.closest('template')) {
				return;
			}
			const { box, source } = langParts(row);
			const editor = row.querySelector('[data-sobre-lang-editor]');
			row.querySelector('[data-sobre-lang-label]').textContent = name;
			row.querySelector('[data-sobre-lang-source]').textContent = source ? source.value : '';
			const value = other ? getLang(box, shownLanguage) : '';
			setComboValue(editor, value);
			missing(editor);
		});
		const paths = pathsOf(document.querySelector('select[data-sobre-paths="items"]') || document.createElement('select'));
		document.querySelectorAll('li[data-sobre-field]').forEach((item) => {
			const panel = document.getElementById(item.dataset.sobreField);
			if (!panel) {
				return;
			}
			const source = panel.querySelector('[name$="[path]"]');
			const box = panel.querySelector('.sobre-api-lang-values');
			const shown = item.querySelector('[data-sobre-path]');
			const value = other ? getLang(box, shownLanguage) : '';
			total++;
			filled += value ? 1 : 0;
			const off = !!(value && paths && !(value in paths));
			absent += off ? 1 : 0;
			shown.textContent = other ? (value || shown.dataset.same) : (source ? source.value : '');
			item.classList.toggle('is-same', other && !value);
			item.classList.toggle('is-lang-missing', other && off);
		});
		const count = document.querySelector('[data-sobre-lang-count]');
		if (count) {
			count.textContent = other ? (filled === 1 ? count.dataset.textOne : count.dataset.text).replace('%1$d', filled).replace('%2$d', total) + (absent === 0 ? '' : (absent === 1 ? count.dataset.missingOne : count.dataset.missingSome.replace('%d', absent))) : '';
		}
		// The markers: the one of the language of the mapping, then the one of the language shown
		const markers = document.querySelector('[data-sobre-markers]');
		if (markers) {
			markers.hidden = !other;
			markers.querySelectorAll('input[data-lang]').forEach((input) => {
				input.hidden = !(input.dataset.lang === data.source || input.dataset.lang === shownLanguage);
			});
			const sourceInput = markers.querySelector(`input[data-lang="${data.source}"]`);
			markers.insertBefore(sourceInput, markers.firstChild);
			let arrow = markers.querySelector('.sobre-api-markers-arrow');
			if (!arrow) {
				arrow = document.createElement('span');
				arrow.className = 'sobre-api-markers-arrow';
				arrow.setAttribute('aria-hidden', 'true');
				arrow.textContent = '→';
			}
			sourceInput.after(arrow);
		}
	}

	// The empty columns of the language shown, filled from the markers (Title - FR gives Title - EN); the filled ones stay
	function fillLanguage() {
		const data = langData();
		const marker = (language) => (document.querySelector(`[data-sobre-markers] input[data-lang="${language}"]`) || { value: '' }).value.trim();
		const from = marker(data.source);
		const to = marker(shownLanguage);
		if (!from || !to) {
			document.querySelector(`[data-sobre-markers] input[data-lang="${from ? shownLanguage : data.source}"]`).focus();
			return;
		}
		document.querySelectorAll('.sobre-api-lang-row').forEach((row) => {
			if (row.closest('template')) {
				return;
			}
			const { box, source } = langParts(row);
			if (source && source.value.includes(from) && !getLang(box, shownLanguage)) {
				setLang(box, shownLanguage, source.value.split(from).join(to));
			}
		});
		refreshLanguage();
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
		const addField = target.closest('[data-sobre-add-field]');
		if (addField) {
			const row = key();
			const group = addField.dataset.sobreAddField || '';
			groupList(group).insertAdjacentHTML('beforeend', copy('sobre-api-tpl-item', row));
			const panels = document.getElementById('sobre-api-field-panels');
			// After the other panels: the fields are saved in the order of the list
			panels.querySelector('.sobre-api-mapping-empty').insertAdjacentHTML('beforebegin', copy('sobre-api-tpl-panel', row));
			const added = document.getElementById('sobre-field-' + row);
			const select = added.querySelector('[data-sobre-group-select]');
			groupOptions(select);
			select.value = group;
			counts();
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
			counts();
			pickLabel();
			const next = document.querySelector('.sobre-api-field-item');
			show(next ? next.dataset.sobreShow : '');
			return;
		}
		// Up or down among the groups (saved in this order); the click does not fold or unfold the group
		const moveItem = target.closest('[data-sobre-move-field]');
		if (moveItem) {
			const item = moveItem.closest('li');
			const other = moveItem.dataset.sobreMoveField === 'up' ? item.previousElementSibling : item.nextElementSibling;
			if (other) {
				if (moveItem.dataset.sobreMoveField === 'up') {
					other.before(item);
				} else {
					other.after(item);
				}
				syncOrder();
				moveItem.focus();
			}
			return;
		}
		const moveGroup = target.closest('[data-sobre-move-group]');
		if (moveGroup) {
			event.preventDefault();
			const group = moveGroup.closest('.sobre-api-group');
			const other = moveGroup.dataset.sobreMoveGroup === 'up' ? group.previousElementSibling : group.nextElementSibling;
			if (other) {
				if (moveGroup.dataset.sobreMoveGroup === 'up') {
					other.before(group);
				} else {
					other.after(group);
				}
				syncOrder();
				moveGroup.focus();
			}
			return;
		}
		if (target.closest('[data-sobre-fill-lang]')) {
			fillLanguage();
			return;
		}
		if (target.closest('[data-sobre-add-group]')) {
			addGroup();
			return;
		}
		if (target.closest('[data-sobre-duplicate]')) {
			duplicatePicked();
			return;
		}
		const removeGroup = target.closest('[data-sobre-remove-group]');
		if (removeGroup) {
			dropGroup(removeGroup.dataset.sobreRemoveGroup);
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

	/* Groups of fields: only the tidying of the list, saved with the mapping and never read by the import. */
	function groupList(group) {
		return group ? document.querySelector(`#sobre-api-groups ul[data-group="${group}"]`) : document.getElementById('sobre-api-field-list');
	}

	function groupOptions(select) {
		const current = select.value;
		select.querySelectorAll('option:not([value=""])').forEach((option) => option.remove());
		document.querySelectorAll('#sobre-api-groups [data-sobre-group-name]').forEach((input) => {
			const group = input.closest('.sobre-api-group').dataset.group;
			select.add(new Option(input.value || input.closest('.sobre-api-group').querySelector('[data-sobre-group-title]').dataset.empty, group));
		});
		select.value = current;
	}

	function allGroupOptions() {
		document.querySelectorAll('[data-sobre-group-select]').forEach((select) => {
			if (!select.closest('template')) {
				groupOptions(select);
			}
		});
	}

	function counts() {
		document.querySelectorAll('#sobre-api-groups .sobre-api-group').forEach((group) => {
			const count = group.querySelector('.sobre-api-group-count');
			const n = group.querySelectorAll('ul > li').length;
			count.textContent = n === 0 ? count.dataset.none : (n === 1 ? count.dataset.one : count.dataset.some.replace('%d', n));
		});
	}

	function picked() {
		return [...document.querySelectorAll('.sobre-api-pick:checked')].map((box) => box.closest('li'));
	}

	// The button says what it will do: an empty group, or a group of the ticked fields
	function pickLabel() {
		const button = document.querySelector('[data-sobre-add-group]');
		if (!button) {
			return;
		}
		const n = picked().length;
		button.textContent = n === 0 ? button.dataset.empty : button.dataset.some.replace('%d', n);
		const copy = document.querySelector('[data-sobre-duplicate]');
		copy.hidden = n === 0;
		copy.textContent = copy.dataset.some.replace('%d', n);
	}

	/* Duplication: a copy takes the next number (card 1 gives card 2) in its label, its key and its path. */
	function bump(text, number) {
		const match = text.match(/(\d+)(?!.*\d)/);
		if (match && (number === undefined || match[1] === number)) {
			return text.slice(0, match.index) + (Number(match[1]) + 1) + text.slice(match.index + match[1].length);
		}
		return number === undefined ? null : text;
	}

	// The key of a field, as the save makes it: the one typed, else made from the label (Texte CTA gives texte_cta)
	const metaTypes = ['text', 'html', 'markdown', 'url', 'number', 'date', 'json', 'image', 'file'];
	function fieldKey(panel) {
		const type = panel.querySelector('[name$="[type]"]');
		if (!type || !metaTypes.includes(type.value)) {
			return null;
		}
		const typed = panel.querySelector('[data-sobre-key]').value.trim().toLowerCase().replace(/[^a-z0-9_-]/g, '');
		if (typed !== '') {
			return typed;
		}
		const label = panel.querySelector('[data-sobre-label-input]').value;
		return label.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^A-Za-z0-9]+/g, '_').toLowerCase().replace(/^_+|_+$/g, '');
	}

	// A key used twice in the route (or taken by the attachment ID of an Image or File field): in orange, with the other field
	function checkKeys() {
		const panels = [...document.querySelectorAll('.sobre-api-panel')].filter((panel) => panel.querySelector('[data-sobre-key]'));
		const owners = {};
		const own = (key, panel) => (owners[key] = owners[key] || []).push(panel);
		panels.forEach((panel) => {
			const key = fieldKey(panel);
			if (key) {
				own(key, panel);
				if (['image', 'file'].includes(panel.querySelector('[name$="[type]"]').value)) {
					own(key + '_attachment_id', panel);
				}
			}
		});
		panels.forEach((panel) => {
			const input = panel.querySelector('[data-sobre-key]');
			const key = fieldKey(panel);
			const other = key ? (owners[key] || []).find((owner) => owner !== panel) : null;
			input.classList.toggle('is-missing', !!other);
			input.title = other ? input.dataset.usedText.replace('%s', other.querySelector('[data-sobre-label-input]').value || fieldKey(other)) : '';
		});
	}

	function keys(except) {
		return [...document.querySelectorAll('.sobre-api-panel [name$="[key]"]')].filter((input) => input !== except).map((input) => input.value);
	}

	function duplicateField(item, group) {
		const source = document.getElementById(item.dataset.sobreField);
		const row = key();
		groupList(group).insertAdjacentHTML('beforeend', copy('sobre-api-tpl-item', row));
		const panels = document.getElementById('sobre-api-field-panels');
		panels.querySelector('.sobre-api-mapping-empty').insertAdjacentHTML('beforebegin', copy('sobre-api-tpl-panel', row));
		const added = document.getElementById('sobre-field-' + row);
		// Every setting copied by its name, the number of the row aside
		source.querySelectorAll('[name]').forEach((from) => {
			const to = added.querySelector(`[name="${from.name.replace(/\[fields\]\[[^\]]+\]/, `[fields][${row}]`)}"]`);
			if (!to) {
				return;
			}
			if (to.type === 'checkbox' || to.type === 'radio') {
				to.checked = from.checked;
			} else {
				if (to.tagName === 'SELECT' && ![...to.options].some((option) => option.value === from.value)) {
					to.add(new Option(from.value, from.value));
				}
				to.value = from.value;
			}
		});
		const label = added.querySelector('[data-sobre-label-input]');
		const keyInput = added.querySelector('[name$="[key]"]');
		const path = added.querySelector('[name$="[path]"]');
		const number = (label.value.match(/(\d+)(?!.*\d)/) || [])[1];
		label.value = number !== undefined ? bump(label.value) : (label.value ? label.value + ' 2' : '');
		// Every path of the field that carries the same number goes up too: the path, the image identifier, the parent term
		if (number !== undefined) {
			added.querySelectorAll('[name$="[path]"], [name$="[image_key]"], [name$="[parent_path]"]').forEach((input) => {
				if (!input.value) {
					return;
				}
				const next = bump(input.value, number);
				if (input.tagName === 'SELECT') {
					ensureOption(input, next);
				}
				input.value = next;
			});
		}
		if (keyInput && keyInput.value) {
			let next = bump(keyInput.value) || keyInput.value + '_2';
			while (keys(keyInput).includes(next)) {
				next = bump(next);
			}
			keyInput.value = next;
		}
		const select = added.querySelector('[data-sobre-group-select]');
		groupOptions(select);
		select.value = group;
		searches(added);
		refresh(label);
		added.querySelectorAll('select[data-sobre-search]').forEach(missing);
		checkKeys();
		// The columns of the other languages are copied too, with the next number
		const toBoxes = added.querySelectorAll('.sobre-api-lang-values');
		source.querySelectorAll('.sobre-api-lang-values').forEach((fromBox, i) => {
			if (toBoxes[i]) {
				fromBox.querySelectorAll('input[data-lang]').forEach((input) => {
					setLang(toBoxes[i], input.dataset.lang, number !== undefined ? bump(input.value, number) : input.value);
				});
			}
		});
		return added;
	}

	function duplicatePicked() {
		let last = null;
		picked().forEach((item) => {
			item.querySelector('.sobre-api-pick').checked = false;
			last = duplicateField(item, item.closest('ul').dataset.group || '');
		});
		syncOrder();
		counts();
		pickLabel();
		if (last) {
			show(last.id);
		}
	}

	// The fields are saved in the order of their panels: they follow the order of the list (fields without a group,
	// then each group in its order), so what is seen is what is saved
	function syncOrder() {
		const end = document.querySelector('#sobre-api-field-panels .sobre-api-mapping-empty');
		if (!end) {
			return;
		}
		document.querySelectorAll('#sobre-api-field-list > li, #sobre-api-groups ul > li').forEach((item) => {
			const panel = document.getElementById(item.dataset.sobreField);
			if (panel) {
				end.before(panel);
			}
		});
	}

	function moveField(item, group) {
		groupList(group).appendChild(item);
		syncOrder();
		const panel = document.getElementById(item.dataset.sobreField);
		if (panel) {
			panel.querySelector('[data-sobre-group-select]').value = group;
		}
	}

	function addGroup() {
		const group = 'g' + key();
		document.getElementById('sobre-api-groups').insertAdjacentHTML('beforeend', copy('sobre-api-tpl-group', '').split('__GROUP__').join(group));
		const details = document.querySelector(`#sobre-api-groups .sobre-api-group[data-group="${group}"]`);
		allGroupOptions();
		picked().forEach((item) => {
			item.querySelector('.sobre-api-pick').checked = false;
			moveField(item, group);
		});
		counts();
		pickLabel();
		details.open = true;
		const name = details.querySelector('[data-sobre-group-name]');
		name.value = name.closest('.sobre-api-group').querySelector('[data-sobre-group-title]').dataset.empty;
		details.querySelector('[data-sobre-group-title]').textContent = name.value;
		allGroupOptions();
		name.focus();
		name.select();
	}

	function dropGroup(group) {
		const details = document.querySelector(`#sobre-api-groups .sobre-api-group[data-group="${group}"]`);
		[...details.querySelectorAll('ul > li')].forEach((item) => moveField(item, ''));
		details.remove();
		allGroupOptions();
		counts();
	}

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

	// The mapping sent in one field: PHP drops the inputs beyond max_input_vars (1000 by default) without a word
	document.addEventListener('submit', (event) => {
		const json = event.target.querySelector('[data-sobre-mapping-json]');
		if (!json || event.defaultPrevented) {
			return;
		}
		const pairs = [];
		new FormData(event.target).forEach((value, name) => {
			if (name.startsWith('mapping[')) {
				pairs.push([name, String(value)]);
			}
		});
		json.value = JSON.stringify(pairs);
		event.target.querySelectorAll('[name^="mapping["]').forEach((input) => {
			input.disabled = true;
		});
	});
	// Back to the page from the history: the inputs disabled for the sending are usable again
	window.addEventListener('pageshow', () => {
		document.querySelectorAll('[name^="mapping["]:disabled').forEach((input) => {
			input.disabled = false;
		});
	});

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
		if (event.target.matches('[data-sobre-group-name]')) {
			const title = event.target.closest('.sobre-api-group').querySelector('[data-sobre-group-title]');
			title.textContent = event.target.value || title.dataset.empty;
			allGroupOptions();
		}
	});
	document.addEventListener('change', (event) => {
		refresh(event.target);
		pagination(event.target);
		if (event.target.matches('[data-sobre-lang-editor]')) {
			setLang(langParts(event.target.closest('tr')).box, shownLanguage, event.target.value);
			refreshLanguage();
		} else if (event.target.matches('select[data-sobre-search]')) {
			missing(event.target);
		}
		if (event.target.matches('[data-sobre-lang-view]')) {
			shownLanguage = event.target.value;
			refreshLanguage();
		}
		if (event.target.matches('.sobre-api-pick')) {
			pickLabel();
		}
		if (event.target.matches('[data-sobre-group-select]')) {
			const panel = event.target.closest('.sobre-api-panel');
			moveField(document.querySelector(`li[data-sobre-field="${panel.id}"]`), event.target.value);
			counts();
		}
	});
	// Shift + click on a box: every box between it and the last one clicked takes its state, in the order of the screen
	let lastPick = null;
	document.addEventListener('click', (event) => {
		const box = event.target.closest('.sobre-api-pick');
		if (!box) {
			return;
		}
		const boxes = [...document.querySelectorAll('.sobre-api-pick')];
		if (event.shiftKey && lastPick && boxes.includes(lastPick)) {
			const [from, to] = [boxes.indexOf(lastPick), boxes.indexOf(box)].sort((a, b) => a - b);
			boxes.slice(from, to + 1).forEach((other) => {
				other.checked = box.checked;
			});
			pickLabel();
		}
		lastPick = box;
	});
	document.addEventListener('keydown', (event) => {
		if (event.key === 'Enter' && event.target.matches('[data-sobre-group-name]')) {
			event.preventDefault();
			event.target.blur();
		}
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
		document.querySelectorAll('select[data-sobre-search]').forEach(missing);
		checkKeys();
		document.addEventListener('input', (event) => {
			if (event.target.matches('[data-sobre-key], [data-sobre-label-input]')) {
				checkKeys();
			}
		});
		document.addEventListener('change', (event) => {
			if (event.target.matches('.sobre-api-type select')) {
				checkKeys();
			}
		});
		const view = document.querySelector('[data-sobre-lang-view]');
		if (view) {
			shownLanguage = view.value;
			refreshLanguage();
		}
		counts();
		const first = document.querySelector('.sobre-api-field-item');
		if (document.getElementById('sobre-api-field-panels')) {
			show(first ? first.dataset.sobreShow : '');
		}
	});
})();
