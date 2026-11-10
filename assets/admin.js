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
	var noSave = ['dashboard', 'assets'];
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
				if (res.data.stats && res.data.stats.queue !== undefined) { setQueue(res.data.stats.queue); }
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

	/* ---------- Preload: keep it moving while the dashboard is open ---------- */
	var preloadBox = wrap.querySelector('.gsso-preload-status');
	var preloadBusy = false;
	function setQueue(n) {
		n = parseInt(n, 10) || 0;
		if (!preloadBox) { return; }
		preloadBox.setAttribute('data-remaining', n);
		preloadBox.hidden = n < 1;
		var el = preloadBox.querySelector('[data-stat="queue"]');
		if (el) { el.textContent = n.toLocaleString(); }
		if (n > 0) { setTimeout(preloadTick, 4000); }
	}
	function preloadTick() {
		if (preloadBusy || !preloadBox || !cfg.ajax || document.hidden || activeTab !== 'dashboard') {
			if (preloadBox && parseInt(preloadBox.getAttribute('data-remaining'), 10) > 0) { setTimeout(preloadTick, 5000); }
			return;
		}
		if (!(parseInt(preloadBox.getAttribute('data-remaining'), 10) > 0)) { return; }
		preloadBusy = true;
		var data = new FormData();
		data.append('action', 'gsso_preload_tick');
		data.append('nonce', cfg.nonce);
		post(data).then(function (res) {
			preloadBusy = false;
			if (!res || !res.success) { return; }
			var pages = wrap.querySelector('[data-stat="pages"]');
			if (pages) { pages.textContent = res.data.pages; }
			var size = wrap.querySelector('[data-stat="pages_size"]');
			if (size) { size.textContent = res.data.size; }
			setQueue(res.data.remaining);
		}).catch(function () { preloadBusy = false; setTimeout(preloadTick, 15000); });
	}
	if (preloadBox) { setQueue(preloadBox.getAttribute('data-remaining')); }

	/* ---------- Asset Manager ---------- */
	var rulesBox = document.getElementById('gsso-rules');
	if (rulesBox) {
		var rules = Array.isArray(cfg.rules) ? cfg.rules.map(function (r) { return { type: r.type, handle: r.handle, mode: r.mode, paths: (r.paths || []).slice() }; }) : [];
		var locked = cfg.locked || [];
		var rulesStatus = document.getElementById('gsso-rules-status');
		var lastScan = null;
		var unsaved = false;

		var el = function (tag, attrs, text) {
			var n = document.createElement(tag);
			Object.keys(attrs || {}).forEach(function (k) { n.setAttribute(k, attrs[k]); });
			if (text !== undefined) { n.textContent = text; }
			return n;
		};
		var find = function (type, handle) {
			for (var i = 0; i < rules.length; i++) { if (rules[i].type === type && rules[i].handle === handle) { return i; } }
			return -1;
		};
		var markUnsaved = function () {
			unsaved = true;
			if (rulesStatus) { rulesStatus.textContent = 'You have unsaved rule changes'; rulesStatus.classList.add('is-dirty'); }
		};
		var matches = function (path, pattern) {
			pattern = String(pattern).trim();
			if (!pattern) { return false; }
			if (/^https?:\/\//i.test(pattern)) { try { pattern = new URL(pattern).pathname; } catch (e) { return false; } }
			var esc = ('/' + pattern.replace(/^\/+/, '')).replace(/[.+?^${}()|[\]\\]/g, '\\$&').replace(/\*/g, '.*');
			var re = new RegExp('^' + esc + '$', 'i');
			var p = '/' + path.replace(/^\/+/, '');
			return re.test(p) || re.test(p.replace(/\/+$/, '') + '/') || re.test(p.replace(/\/+$/, ''));
		};
		// load: loads here (no rule) | page: unloaded here by a page rule |
		// except: loads here, unloaded elsewhere | except-off: unloaded here by an everywhere-except rule.
		var stateFor = function (type, handle, path) {
			var i = find(type, handle);
			if (i < 0) { return 'load'; }
			var hit = rules[i].paths.some(function (p) { return matches(path, p); });
			if (rules[i].mode === 'page') { return hit ? 'page' : 'load'; }
			return hit ? 'except' : 'except-off';
		};
		var setState = function (type, handle, path, state) {
			var i = find(type, handle);
			var rule = i >= 0 ? rules[i] : null;
			if (state === 'except-off') { return; }
			if (state === 'load') {
				if (!rule) { return; }
				if (rule.mode === 'page') {
					rule.paths = rule.paths.filter(function (p) { return !matches(path, p); });
					if (!rule.paths.length) { rules.splice(i, 1); }
				} else {
					rules.splice(i, 1); // Load normally everywhere.
				}
			} else {
				if (rule && rule.mode === state) {
					if (!rule.paths.some(function (p) { return matches(path, p); })) { rule.paths.push(path); }
				} else {
					if (rule) { rules.splice(i, 1); }
					rules.push({ type: type, handle: handle, mode: state, paths: [path] });
				}
			}
			markUnsaved();
			renderRules();
		};

		var renderRules = function () {
			rulesBox.innerHTML = '';
			if (!rules.length) {
				rulesBox.appendChild(el('p', { 'class': 'gsso-muted' }, 'No rules yet. Scan a page to add some.'));
				return;
			}
			var table = el('table', { 'class': 'widefat striped gsso-asset-table' });
			var head = el('tr');
			['File', 'Rule', 'Pages', ''].forEach(function (t) { head.appendChild(el('th', {}, t)); });
			table.appendChild(el('thead')).appendChild(head);
			var body = el('tbody');
			rules.forEach(function (rule, idx) {
				var tr = el('tr');
				var name = el('td');
				name.appendChild(el('span', { 'class': 'gsso-type gsso-type-' + rule.type }, rule.type.toUpperCase()));
				name.appendChild(el('code', {}, rule.handle));
				tr.appendChild(name);

				var modeCell = el('td');
				var sel = el('select', { 'aria-label': 'Rule for ' + rule.handle });
				[['page', 'Unload on these pages'], ['except', 'Load only on these pages']].forEach(function (o) {
					var opt = el('option', { value: o[0] }, o[1]);
					if (rule.mode === o[0]) { opt.selected = true; }
					sel.appendChild(opt);
				});
				sel.addEventListener('change', function () { rule.mode = sel.value; markUnsaved(); });
				modeCell.appendChild(sel);
				tr.appendChild(modeCell);

				var pathCell = el('td');
				var ta = el('textarea', { rows: String(Math.min(6, Math.max(2, rule.paths.length))), 'class': 'code', spellcheck: 'false', 'aria-label': 'Pages for ' + rule.handle, placeholder: rule.mode === 'except' ? '(none: unload on every page)' : '/page-path/' });
				ta.value = rule.paths.join('\n');
				ta.addEventListener('input', function () {
					rule.paths = ta.value.split(/\r?\n/).map(function (p) { return p.trim(); }).filter(Boolean);
					markUnsaved();
				});
				pathCell.appendChild(ta);
				tr.appendChild(pathCell);

				var del = el('td');
				var btn = el('button', { type: 'button', 'class': 'gsso-btn gsso-btn-ghost gsso-btn-sm' }, 'Remove');
				btn.addEventListener('click', function () { rules.splice(idx, 1); markUnsaved(); renderRules(); renderScan(); });
				del.appendChild(btn);
				tr.appendChild(del);
				body.appendChild(tr);
			});
			table.appendChild(body);
			rulesBox.appendChild(table);
		};

		var scanBox = document.getElementById('gsso-scan-results');
		var renderScan = function () {
			if (!lastScan) { return; }
			scanBox.innerHTML = '';
			var path = lastScan.path;
			var summary = el('p', { 'class': 'gsso-scan-summary' });
			var css = lastScan.assets.filter(function (a) { return a.type === 'css'; }).length;
			summary.textContent = path + ' loads ' + css + ' stylesheet' + (css === 1 ? '' : 's') + ' and ' + (lastScan.assets.length - css) + ' script' + (lastScan.assets.length - css === 1 ? '' : 's') + '.';
			scanBox.appendChild(summary);
			var table = el('table', { 'class': 'widefat striped gsso-asset-table' });
			var head = el('tr');
			['File', 'Size', 'On this page'].forEach(function (t) { head.appendChild(el('th', {}, t)); });
			table.appendChild(el('thead')).appendChild(head);
			var body = el('tbody');
			lastScan.assets.forEach(function (a) {
				var tr = el('tr');
				var name = el('td');
				name.appendChild(el('span', { 'class': 'gsso-type gsso-type-' + a.type }, a.type.toUpperCase()));
				name.appendChild(el('code', {}, a.handle));
				name.appendChild(el('div', { 'class': 'gsso-src' }, a.src + (a.external ? '  (external)' : '')));
				if (/^\/wp-includes\//.test(a.src)) {
					name.appendChild(el('div', { 'class': 'gsso-src gsso-warn-text' }, 'WordPress core file: unload only if you are sure this page doesn\'t use it.'));
				}
				if (a.requiredBy.length) {
					name.appendChild(el('div', { 'class': 'gsso-src gsso-warn-text' }, 'Needed by: ' + a.requiredBy.join(', ') + ' (stays loaded while those load)'));
				}
				tr.appendChild(name);
				tr.appendChild(el('td', { 'class': 'gsso-num' }, a.size || '–'));
				var cell = el('td');
				if (a.protected || locked.indexOf(a.handle) !== -1) {
					cell.appendChild(el('span', { 'class': 'gsso-muted' }, 'Always loaded'));
				} else {
					var sel = el('select', { 'aria-label': 'Load ' + a.handle + ' on this page?' });
					var state = stateFor(a.type, a.handle, path);
					var opts = [['load', 'Load normally'], ['page', 'Unload on this page'], ['except', 'Load only here (unload elsewhere)']];
					if (state === 'except-off') { opts.push(['except-off', 'Unloaded here (load-only-on rule)']); }
					opts.forEach(function (o) {
						var opt = el('option', { value: o[0] }, o[1]);
						if (state === o[0]) { opt.selected = true; }
						sel.appendChild(opt);
					});
					sel.addEventListener('change', function () {
						setState(a.type, a.handle, path, sel.value);
						renderScan();
					});
					cell.appendChild(sel);
				}
				var st = stateFor(a.type, a.handle, path);
				tr.classList.toggle('is-unloaded', st === 'page' || st === 'except-off');
				tr.appendChild(cell);
				body.appendChild(tr);
			});
			table.appendChild(body);
			scanBox.appendChild(table);
		};

		document.getElementById('gsso-scan-btn').addEventListener('click', function () {
			var btn = this;
			var url = document.getElementById('gsso-scan-url').value.trim() || cfg.home;
			btn.disabled = true; btn.classList.add('is-busy'); btn.textContent = 'Scanning…';
			scanBox.innerHTML = '';
			var data = new FormData();
			data.append('action', 'gsso_asset_scan');
			data.append('nonce', cfg.nonce);
			data.append('url', url);
			post(data).then(function (res) {
				if (!res || !res.success) { throw new Error(res && res.data && res.data.message ? res.data.message : 'Scan failed.'); }
				lastScan = res.data;
				renderScan();
			}).catch(function (err) {
				scanBox.appendChild(el('div', { 'class': 'gsso-callout gsso-callout-warn' }, err.message === 'bad-response' ? 'Scan failed. Please try again.' : err.message));
			}).then(function () {
				btn.disabled = false; btn.classList.remove('is-busy'); btn.textContent = 'Scan page';
			});
		});
		document.getElementById('gsso-scan-url').addEventListener('keydown', function (e) {
			if (e.key === 'Enter') { e.preventDefault(); document.getElementById('gsso-scan-btn').click(); }
		});

		document.getElementById('gsso-rules-save').addEventListener('click', function () {
			var btn = this;
			btn.disabled = true; btn.classList.add('is-busy');
			var data = new FormData();
			data.append('action', 'gsso_asset_rules');
			data.append('nonce', cfg.nonce);
			data.append('rules', JSON.stringify(rules));
			post(data).then(function (res) {
				if (!res || !res.success) { throw new Error(res && res.data && res.data.message ? res.data.message : 'Could not save rules.'); }
				rules = res.data.rules;
				unsaved = false;
				if (rulesStatus) { rulesStatus.textContent = ''; rulesStatus.classList.remove('is-dirty'); }
				renderRules(); renderScan();
				toast(res.data.message);
			}).catch(function (err) {
				toast(err.message === 'bad-response' ? 'Could not save rules. Please try again.' : err.message, 'error');
			}).then(function () {
				btn.disabled = false; btn.classList.remove('is-busy');
			});
		});

		window.addEventListener('beforeunload', function (e) {
			if (unsaved) { e.preventDefault(); e.returnValue = ''; }
		});
		renderRules();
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
