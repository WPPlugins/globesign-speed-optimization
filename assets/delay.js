(function () {
	'use strict';
	var timeout = __GSSO_TIMEOUT__;
	var events = ['keydown', 'mousedown', 'mousemove', 'touchstart', 'touchmove', 'wheel', 'scroll'];
	var started = false;
	var opts = { passive: true };

	function start() {
		if (started) { return; }
		started = true;
		for (var i = 0; i < events.length; i++) {
			window.removeEventListener(events[i], start, opts);
		}
		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', run);
		} else {
			run();
		}
	}

	for (var i = 0; i < events.length; i++) {
		window.addEventListener(events[i], start, opts);
	}
	if (timeout > 0) {
		// Count from the end of page load, so delayed scripts never compete with it.
		if (document.readyState === 'complete') {
			setTimeout(start, timeout);
		} else {
			window.addEventListener('load', function () { setTimeout(start, timeout); }, opts);
		}
	}

	function call(listener, target, evt) {
		try {
			if (typeof listener === 'function') {
				listener.call(target, evt);
			} else if (listener && typeof listener.handleEvent === 'function') {
				listener.handleEvent(evt);
			}
		} catch (err) {
			if (window.console) { console.error(err); }
		}
	}

	function run() {
		// Delayed scripts often wait for DOMContentLoaded / load, which have
		// already fired. Capture listeners they add and fire them once at the
		// end, without re-firing listeners that other scripts already ran.
		var ready = [];
		var loaded = [];
		var docAdd = document.addEventListener;
		var winAdd = window.addEventListener;

		document.addEventListener = function (type, listener, options) {
			if (type === 'DOMContentLoaded' || type === 'readystatechange') {
				ready.push(listener);
				return;
			}
			return docAdd.call(document, type, listener, options);
		};
		window.addEventListener = function (type, listener, options) {
			if (type === 'load') {
				loaded.push(listener);
				return;
			}
			if (type === 'DOMContentLoaded') {
				ready.push(listener);
				return;
			}
			return winAdd.call(window, type, listener, options);
		};

		var queue = Array.prototype.slice.call(document.querySelectorAll('script[type="gsso/delay"]'));

		function finish() {
			document.addEventListener = docAdd;
			window.addEventListener = winAdd;
			var i;
			var readyEvt = new Event('DOMContentLoaded');
			for (i = 0; i < ready.length; i++) { call(ready[i], document, readyEvt); }
			var loadEvt = new Event('load');
			for (i = 0; i < loaded.length; i++) { call(loaded[i], window, loadEvt); }
		}

		function next() {
			var old = queue.shift();
			if (!old) {
				finish();
				return;
			}
			var script = document.createElement('script');
			for (var a = 0; a < old.attributes.length; a++) {
				var attr = old.attributes[a];
				if (attr.name !== 'type' && attr.name !== 'data-gsso-src') {
					script.setAttribute(attr.name, attr.value);
				}
			}
			var src = old.getAttribute('data-gsso-src');
			if (src) {
				var done = false;
				var proceed = function () {
					if (done) { return; }
					done = true;
					next();
				};
				script.onload = proceed;
				script.onerror = proceed;
				// Never stall the queue on a hung third-party script.
				setTimeout(proceed, 5000);
				script.src = src;
				old.parentNode.replaceChild(script, old);
			} else {
				script.text = old.text;
				old.parentNode.replaceChild(script, old);
				next();
			}
		}

		next();
	}
})();
