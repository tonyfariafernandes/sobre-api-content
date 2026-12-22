/**
 * Sobre API Content, admin page only, no library: lines added and removed (routes, parameters), the two columns of
 * the field mapping, the lists with a search box and the choice of a fallback image in the Media Library.
 */
(function () {
	'use strict';

	function key() {
		return Math.random().toString(36).slice(2, 12);
	}

	function copy(templateId, row, route) {
		var html = document.getElementById(templateId).innerHTML;

		return html.split('__ROW__').join(row).split('__ROUTE__').join(route || row);
	}

	/* Lists with a search box: the select stays in the form, a text field filters its options. */
	function search(select) {
		if (select.dataset.sobreReady) {
			return;
		}
		select.dataset.sobreReady = '1';
		var box = document.createElement('div');
		var input = document.createElement('input');
		var list = document.createElement('ul');
		var active = -1;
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
		var label = document.querySelector('label[for="' + select.id + '"]');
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
			var words = filter.toLowerCase();
			list.innerHTML = '';
			active = -1;
			Array.prototype.forEach.call(select.options, function (option) {
				var sample = option.dataset.sample || '';
				if (words && (option.value + ' ' + sample).toLowerCase().indexOf(words) === -1) {
					return;
				}
				var item = document.createElement('li');
				item.setAttribute('role', 'option');
				item.dataset.value = option.value;
				var path = document.createElement(option.value ? 'code' : 'em');
				path.textContent = option.text;
				item.appendChild(path);
				if (sample) {
					var example = document.createElement('span');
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
			var items = list.querySelectorAll('li');
			if (!items.length) {
				return;
			}
			active = (active + step + items.length) % items.length;
			items.forEach(function (item, i) {
				item.classList.toggle('is-active', i === active);
			});
			items[active].scrollIntoView({ block: 'nearest' });
		}

		current();
		input.addEventListener('focus', function () {
			input.select();
			open('');
		});
		input.addEventListener('input', function () {
			open(input.value);
		});
		input.addEventListener('blur', function () {
			setTimeout(close, 150);
		});
		input.addEventListener('keydown', function (event) {
			if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
				event.preventDefault();
				if (list.hidden) {
					open('');
				}
				move(event.key === 'ArrowDown' ? 1 : -1);
			} else if (event.key === 'Enter') {
				event.preventDefault();
				var item = list.querySelectorAll('li')[active < 0 ? 0 : active];
				if (!list.hidden && item) {
					choose(item.dataset.value);
				}
			} else if (event.key === 'Escape') {
				close();
			}
		});
		list.addEventListener('mousedown', function (event) {
			var item = event.target.closest('li');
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
		document.querySelectorAll('.sobre-api-panel').forEach(function (panel) {
			panel.hidden = panel.id !== id;
		});
		document.querySelectorAll('.sobre-api-field-item').forEach(function (item) {
			item.setAttribute('aria-current', item.dataset.sobreShow === id ? 'true' : 'false');
		});
		var panels = document.getElementById('sobre-api-field-panels');
		if (panels) {
			panels.classList.toggle('has-panel', !!document.getElementById(id));
		}
	}

	function entry(panel) {
		var button = document.querySelector('[data-sobre-show="' + panel.id + '"]');

		return button;
	}

	document.addEventListener('click', function (event) {
		var target = event.target;
		var add = target.closest('[data-sobre-add]');
		if (add) {
			var container = document.getElementById(add.dataset.sobreTarget);
			container.insertAdjacentHTML('beforeend', copy(add.dataset.sobreAdd, key(), add.dataset.route));
			searches(container.lastElementChild);
			var first = container.lastElementChild.querySelector('input:not([type=hidden]):not([type=checkbox]):not([type=radio]), select');
			if (first) {
				first.focus();
			}
			return;
		}
		var remove = target.closest('[data-sobre-remove]');
		if (remove) {
			if (!remove.dataset.confirm || window.confirm(remove.dataset.confirm)) {
				remove.closest(remove.dataset.sobreRemove).remove();
			}
			return;
		}
		if (target.closest('[data-sobre-add-field]')) {
			var row = key();
			document.getElementById('sobre-api-field-list').insertAdjacentHTML('beforeend', copy('sobre-api-tpl-item', row));
			var panels = document.getElementById('sobre-api-field-panels');
			// After the other panels: the fields are saved in the order of the list
			panels.querySelector('.sobre-api-mapping-empty').insertAdjacentHTML('beforebegin', copy('sobre-api-tpl-panel', row));
			var added = document.getElementById('sobre-field-' + row);
			searches(added);
			show(added.id);
			var path = added.querySelector('input, select');
			if (path) {
				path.focus();
			}
			return;
		}
		var item = target.closest('[data-sobre-show]');
		if (item) {
			show(item.dataset.sobreShow);
			// Back up to the settings, which may be far above with many fields
			var heading = document.getElementById('sobre-api-other-fields');
			if (heading && heading.getBoundingClientRect().top < 0) {
				heading.scrollIntoView({ behavior: 'smooth', block: 'start' });
			}
			return;
		}
		var drop = target.closest('[data-sobre-remove-field]');
		if (drop && (!drop.dataset.confirm || window.confirm(drop.dataset.confirm))) {
			var panel = document.getElementById(drop.dataset.sobreRemoveField);
			entry(panel).closest('li').remove();
			panel.remove();
			var next = document.querySelector('.sobre-api-field-item');
			show(next ? next.dataset.sobreShow : '');
			return;
		}
		var media = target.closest('[data-sobre-media]');
		if (media && window.wp && wp.media) {
			var frame = wp.media({ title: media.dataset.title, library: { type: 'image' }, multiple: false });
			frame.on('select', function () {
				var image = frame.state().get('selection').first().toJSON();
				document.getElementById(media.dataset.sobreMedia).value = image.id;
				var preview = document.getElementById(media.dataset.preview);
				var url = image.sizes && image.sizes.thumbnail ? image.sizes.thumbnail.url : image.url;
				preview.innerHTML = '';
				var img = document.createElement('img');
				img.src = url;
				img.alt = '';
				img.width = 60;
				preview.appendChild(img);
			});
			frame.open();
			return;
		}
		var clear = target.closest('[data-sobre-media-clear]');
		if (clear) {
			document.getElementById(clear.dataset.sobreMediaClear).value = '';
			document.getElementById(clear.dataset.preview).innerHTML = '';
		}
	});

	/* A long action (import, reading the API): a spinner and a message, and no second click. */
	function busy(element) {
		var spinner = document.createElement('span');
		var message = document.createElement('span');
		spinner.className = 'spinner is-active sobre-api-busy';
		message.className = 'description';
		message.setAttribute('role', 'status');
		message.textContent = element.dataset.sobreBusy;
		element.setAttribute('aria-disabled', 'true');
		element.classList.add('disabled');
		element.after(spinner, message);
	}

	document.addEventListener('submit', function (event) {
		var button = event.submitter;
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

	document.addEventListener('click', function (event) {
		var link = event.target.closest('a[data-sobre-busy]');
		if (link && !link.getAttribute('aria-disabled')) {
			busy(link);
		}
	});

	/* What is typed shows in the summary of its route or in its entry of the list of fields. */
	function refresh(element) {
		if (element.matches('[data-sobre-name]')) {
			var summary = element.closest('details').querySelector('summary strong');
			summary.textContent = element.value || summary.dataset.empty;
		}
		var panel = element.closest('.sobre-api-panel');
		if (!panel) {
			return;
		}
		var button = entry(panel);
		var label = panel.querySelector('[data-sobre-label-input]').value;
		var path = panel.querySelector('[name$="[path]"]').value;
		var type = panel.querySelector('[name$="[type]"]');
		button.querySelector('[data-sobre-path]').textContent = path;
		button.querySelector('[data-sobre-type]').textContent = type.options[type.selectedIndex].text;
		var strong = button.querySelector('[data-sobre-label]');
		strong.textContent = label || path || strong.dataset.empty;
	}

	document.addEventListener('input', function (event) {
		refresh(event.target);
	});
	document.addEventListener('change', function (event) {
		refresh(event.target);
		pagination(event.target);
	});

	// Usual name of the parameter for the chosen pagination: page for a page number, offset for a token (Airtable)
	function pagination(radio) {
		if (radio.type !== 'radio' || !/\[pagination\]\[type\]$/.test(radio.name)) {
			return;
		}
		var param = radio.closest('table').querySelector('input[name$="[pagination][param]"]');
		var usual = { page: 'page', token: 'offset' };
		if (param && usual[radio.value] && (param.value === '' || param.value === 'page' || param.value === 'offset')) {
			param.value = usual[radio.value];
		}
	}

	document.addEventListener('DOMContentLoaded', function () {
		// An import runs in the background: its state is read again until it is finished
		var refresh = document.querySelector('[data-sobre-refresh]');
		if (refresh) {
			setTimeout(function () {
				var url = new URL(window.location.href);
				url.searchParams.delete('sobre-api-message');
				window.location.replace(url.toString());
			}, refresh.dataset.sobreRefresh * 1000);
		}
		searches(document);
		var first = document.querySelector('.sobre-api-field-item');
		if (document.getElementById('sobre-api-field-panels')) {
			show(first ? first.dataset.sobreShow : '');
		}
	});
}());
