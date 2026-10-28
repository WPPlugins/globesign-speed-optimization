(function () {
	'use strict';

	var cfg = window.GSSO || {};
	var wrap = document.querySelector('.gsso-wrap');
	if (!wrap) { return; }

	var tabs = wrap.querySelectorAll('.gsso-tab');
	var panels = wrap.querySelectorAll('.gsso-panel');
	var savebar = wrap.querySelector('.gsso-savebar');
	var status = wrap.querySelector('.gsso-save-status');
	var statusDefault = status ? status.textContent : '';
	var current = document.getElementById('gsso-current-tab');
	var settings = document.getElementById('gsso-settings-form');
	var noSave = ['dashboard'];
	var activeTab = 'dashboard';
	var dbLoaded = false;

	/* ---------- Toast ---------- */
	var toastEl = wrap.querySelector('.gsso-toast');
	var toastTimer;
	function toast(message, type, list) {
		if (!toastEl) { return; }
		toastEl.className = 'gsso-toast' + (type ? ' is-' + type : '');
		toastEl.textContent = message;
		if (list && list.length) {
			var ul = document.createElement('ul');
			list.forEach(function (item) {
				var li = document.createElement('li');
				li.textContent = item;
				ul.appendChild(li);
			});
			toastEl.appendChild(ul);
		}
		toastEl.hidden = false;
		clearTimeout(toastTimer);
		toastTimer = setTimeout(function () { toastEl.hidden = true; }, list && list.length ? 9000 : 4000);
	}

	function post(data) {
		return fetch(cfg.ajax, { method: 'POST', credentials: 'same-origin', body: data })
			.then(function (r) {
				return r.json().catch(function () { throw new Error('bad-response'); });
			});
	}

	/* ---------- Tabs ---------- */
	function show(id) {
		var found = false;
		tabs.forEach(function (tab) {
			var active = tab.getAttribute('data-tab') === id;
			tab.classList.toggle('is-active', active);
			tab.setAttribute('aria-selected', active ? 'true' : 'false');
			if (active) { found = true; }
		});
		if (!found) { return show('dashboard'); }
		activeTab = id;
		panels.forEach(function (panel) {
			panel.classList.toggle('is-active', panel.getAttribute('data-panel') === id);
		});
		if (savebar) { savebar.classList.toggle('is-hidden', noSave.indexOf(id) !== -1); }
		if (current) { current.value = id; }
		if (id === 'database') { loadDbCounts(); }
		if (id === 'dashboard' || id === 'cache') { loadHostCache(); }
	}

	/* ---------- Hosting server cache status (lazy, loopback request on the server) ---------- */
	var hostLoaded = false;
	function loadHostCache() {
		if (hostLoaded || !cfg.ajax || !wrap.querySelector('[data-host-cache]')) { return; }
		hostLoaded = true;
		var data = new FormData();
		data.append('action', 'gsso_host_cache');
		data.append('nonce', cfg.nonce);
		post(data).then(function (res) {
			var html = res && res.success ? res.data.html : '';
			wrap.querySelectorAll('[data-host-cache]').forEach(function (box) {
				if (html) {
					box.innerHTML = html; // Built and escaped server-side.
				} else if (box.closest('[data-panel="cache"]')) {
					box.innerHTML = '<p class="gsso-help">No hosting page cache detected in front of WordPress.</p>';
				} else {
					box.innerHTML = '';
				}
			});
		}).catch(function () {
			hostLoaded = false;
			wrap.querySelectorAll('[data-panel="cache"] [data-host-cache]').forEach(function (box) { box.innerHTML = ''; });
		});
	}

	tabs.forEach(function (tab) {
		tab.addEventListener('click', function (e) {
			e.preventDefault();
			clearSearch();
			var id = tab.getAttribute('data-tab');
			history.replaceState(null, '', '#' + id);
			show(id);
		});
	});

	if (tabs.length) { show((location.hash || '#dashboard').slice(1)); }

	/* ---------- Database counts (lazy) ---------- */
	function loadDbCounts() {
		if (dbLoaded || !cfg.ajax) { return; }
		dbLoaded = true;
		var data = new FormData();
		data.append('action', 'gsso_db_counts');
		data.append('nonce', cfg.nonce);
		post(data).then(function (res) {
			if (!res || !res.success) { throw new Error('failed'); }
			Object.keys(res.data).forEach(function (key) {
				var cell = wrap.querySelector('[data-count="' + key + '"]');
				if (cell) { cell.textContent = res.data[key].label; }
				var box = wrap.querySelector('input[name="gsso_db[]"][value="' + key + '"]');
				if (box && box.getAttribute('data-autocheck') === '1' && res.data[key].count > 0) { box.checked = true; }
			});
		}).catch(function () {
			dbLoaded = false;
			wrap.querySelectorAll('[data-count]').forEach(function (cell) { cell.textContent = '–'; });
		});
	}

	/* ---------- Settings search ---------- */
	var search = document.getElementById('gsso-search');
	var empty = wrap.querySelector('.gsso-search-empty');

	function unmark(root) {
		root.querySelectorAll('mark.gsso-hit').forEach(function (m) {
			m.replaceWith(document.createTextNode(m.textContent));
		});
		root.normalize();
	}

	function mark(el, q) {
		var walker = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
		var nodes = [];
		while (walker.nextNode()) { nodes.push(walker.currentNode); }
		nodes.forEach(function (node) {
			var i = node.nodeValue.toLowerCase().indexOf(q);
			if (i === -1) { return; }
			var hit = node.splitText(i);
			hit.splitText(q.length);
			var m = document.createElement('mark');
			m.className = 'gsso-hit';
			m.textContent = hit.nodeValue;
			hit.replaceWith(m);
		});
	}

	function runSearch() {
		var q = (search.value || '').trim().toLowerCase();
		unmark(wrap.querySelector('.gsso-main'));
		if (q.length < 2) { return clearSearch(true); }

		wrap.classList.add('is-searching');
		var hits = 0;
		panels.forEach(function (panel) {
			var isDash = panel.getAttribute('data-panel') === 'dashboard';
			var panelHits = 0;
			panel.querySelectorAll('.gsso-box').forEach(function (box) {
				var fields = box.querySelectorAll('.gsso-field');
				var boxHits = 0;
				var titleHit = !!box.querySelector('h2') && box.querySelector('h2').textContent.toLowerCase().indexOf(q) !== -1;
				fields.forEach(function (field) {
					var match = titleHit || field.textContent.toLowerCase().indexOf(q) !== -1;
					field.hidden = !match;
					if (match) { boxHits++; var lbl = field.querySelector('.gsso-label'); if (lbl) { mark(lbl, q); } }
				});
				var visible = !isDash && (boxHits > 0 || (titleHit && !fields.length));
				box.hidden = !visible;
				if (visible) { panelHits++; }
			});
			panel.querySelectorAll('.gsso-callout').forEach(function (c) { c.hidden = true; });
			panel.classList.toggle('is-active', panelHits > 0);
			hits += panelHits;
		});
		if (empty) { empty.hidden = hits > 0; }
		if (savebar) { savebar.classList.toggle('is-hidden', hits === 0); }
	}

	function clearSearch(keepValue) {
		if (!wrap.classList.contains('is-searching')) { return; }
		wrap.classList.remove('is-searching');
		if (!keepValue && search) { search.value = ''; }
		unmark(wrap.querySelector('.gsso-main'));
		wrap.querySelectorAll('.gsso-field, .gsso-box, .gsso-callout').forEach(function (el) { el.hidden = false; });
		if (empty) { empty.hidden = true; }
		show(activeTab);
	}

	if (search) {
		var t;
		search.addEventListener('input', function () { clearTimeout(t); t = setTimeout(runSearch, 120); });
		search.addEventListener('keydown', function (e) { if (e.key === 'Escape') { clearSearch(); search.blur(); } });
		document.addEventListener('keydown', function (e) {
			if (e.key === '/' && !/INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName)) { e.preventDefault(); search.focus(); }
		});
	}

	/* ---------- Confirmation for destructive actions ---------- */
	wrap.querySelectorAll('form[data-confirm]').forEach(function (form) {
		form.addEventListener('submit', function (e) {
			if (!window.confirm(form.getAttribute('data-confirm'))) {
				e.preventDefault();
				e.stopImmediatePropagation();
			}
		});
	});

	/* ---------- Quick actions without reload ---------- */
	wrap.querySelectorAll('form[data-ajax]').forEach(function (form) {
		form.addEventListener('submit', function (e) {
			if (!cfg.ajax || !window.fetch) { return; }
			e.preventDefault();
			var btn = form.querySelector('button');
			btn.disabled = true; btn.classList.add('is-busy');
			var data = new FormData(form);
			data.set('action', 'gsso_action');
			data.append('nonce', cfg.nonce);
			post(data).then(function (res) {
				if (!res || !res.success) { throw new Error(res && res.data && res.data.message ? res.data.message : 'failed'); }
				toast(res.data.message || 'Done.');
				Object.keys(res.data.stats || {}).forEach(function (k) {
					var el = wrap.querySelector('[data-stat="' + k + '"]');
					if (el) { el.textContent = res.data.stats[k]; }
				});
			}).catch(function () {
				form.submit(); // Fall back to the classic request.
			}).then(function () {
				btn.disabled = false; btn.classList.remove('is-busy');
			});
		});
	});

	/* ---------- Save without reload + unsaved-changes indicator ---------- */
	if (settings) {
		var dirty = false;
		var setDirty = function (on) {
			dirty = on;
			if (savebar) { savebar.classList.toggle('is-dirty', on); }
			if (status) { status.textContent = on ? 'You have unsaved changes' : statusDefault; }
		};
		settings.addEventListener('change', function () { setDirty(true); });
		settings.addEventListener('input', function (e) { if (e.target.tagName === 'TEXTAREA') { setDirty(true); } });

		settings.addEventListener('submit', function (e) {
			if (!cfg.ajax || !window.fetch) { dirty = false; return; }
			e.preventDefault();
			var btn = document.getElementById('gsso-save');
			btn.disabled = true; btn.classList.add('is-busy'); btn.textContent = 'Saving…';
			post(new FormData(settings)).then(function (res) {
				if (!res || !res.success) {
					toast(res && res.data && res.data.message ? res.data.message : 'Could not save. Please try again.', 'error');
					return;
				}
				setDirty(false);
				if (res.data.problems && res.data.problems.length) {
					toast(res.data.message, 'warning', res.data.problems);
				} else {
					toast(res.data.message);
				}
			}).catch(function () {
				// Network/parse issue: fall back to the normal POST so nothing is lost.
				dirty = false;
				HTMLFormElement.prototype.submit.call(settings);
			}).then(function () {
				btn.disabled = false; btn.classList.remove('is-busy'); btn.textContent = 'Save changes';
			});
		});

		window.addEventListener('beforeunload', function (e) {
			if (dirty) { e.preventDefault(); e.returnValue = ''; }
		});

		document.addEventListener('keydown', function (e) {
			if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's' && savebar && !savebar.classList.contains('is-hidden')) {
				e.preventDefault();
				settings.requestSubmit ? settings.requestSubmit() : settings.dispatchEvent(new Event('submit', { cancelable: true }));
			}
		});
	}

	/* ---------- Care Plans: collapse per user ---------- */
	var plans = wrap.querySelector('.gsso-plans');
	if (plans) {
		var toggle = plans.querySelector('.gsso-plans-toggle');
		toggle.addEventListener('click', function () {
			var hide = plans.getAttribute('data-collapsed') !== '1';
			plans.setAttribute('data-collapsed', hide ? '1' : '0');
			toggle.setAttribute('aria-expanded', hide ? 'false' : 'true');
			if (cfg.ajax) {
				var data = new FormData();
				data.append('action', 'gsso_toggle_plans');
				data.append('nonce', cfg.nonce);
				data.append('hide', hide ? '1' : '');
				post(data).catch(function () {});
			}
		});
	}
})();
