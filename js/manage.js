/**
 * Article Rankings — management page: live preview.
 *
 * Copyright (c) 2026 OJS Services (ojs-services.com)
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * The backend mounts a Vue app over the page after this file runs, which
 * recreates the DOM. Everything here therefore works through delegated
 * listeners on document and looks elements up when an event happens.
 */
(function () {
	'use strict';

	var timer = null;
	var pending = null;

	function form() {
		return document.getElementById('arnk-manage-form');
	}

	function previewBox() {
		return document.getElementById('arnk-preview');
	}

	function query() {
		var params = new URLSearchParams();
		var f = form();
		if (f) {
			var data = new FormData(f);
			data.forEach(function (value, key) {
				if (key !== 'csrfToken') params.append(key, value);
			});
		}
		var controls = document.querySelectorAll('[data-arnk-preview]');
		for (var i = 0; i < controls.length; i++) {
			params.set(controls[i].getAttribute('data-arnk-preview'), controls[i].value);
		}
		return params.toString();
	}

	function refresh() {
		var box = previewBox();
		if (!box || !box.getAttribute('data-url')) return;
		if (pending && pending.abort) pending.abort();
		var controller = window.AbortController ? new AbortController() : null;
		pending = controller;
		box.setAttribute('aria-busy', 'true');
		box.classList.add('is-loading');
		var url = box.getAttribute('data-url');
		url += (url.indexOf('?') === -1 ? '?' : '&') + query();
		fetch(url, { credentials: 'same-origin', signal: controller ? controller.signal : undefined })
			.then(function (response) {
				// An expired session answers with the login page: never show it here.
				if (!response.ok || response.redirected) throw new Error('unavailable');
				return response.text();
			})
			.then(function (html) {
				var target = previewBox();
				if (!target) return;
				target.innerHTML = html;
				target.setAttribute('aria-busy', 'false');
				target.classList.remove('is-loading');
				applyAccent(target);
				fit();
			})
			.catch(function (error) {
				if (error && error.name === 'AbortError') return;
				var target = previewBox();
				if (target) {
					var note = document.createElement('p');
					note.className = 'arnk-manage-empty';
					note.textContent = target.getAttribute('data-error') || '';
					target.innerHTML = '';
					target.appendChild(note);
					target.setAttribute('aria-busy', 'false');
					target.classList.remove('is-loading');
				}
			});
	}

	function schedule() {
		window.clearTimeout(timer);
		timer = window.setTimeout(refresh, 250);
	}

	// The theme's link colour is not known in the backend: "from the theme"
	// is previewed with the OJS interface colour.
	function applyAccent(scope) {
		var roots = (scope || document).querySelectorAll('.arnk');
		for (var i = 0; i < roots.length; i++) {
			if (roots[i].getAttribute('data-arnk-accent') === 'fixed') continue;
			roots[i].style.setProperty('--arnk-accent', '#006798');
			roots[i].style.setProperty('--arnk-on-accent', '#ffffff');
		}
	}

	// Draw the preview at a real page width and zoom it to the column.
	function fit() {
		var stage = previewBox();
		if (!stage) return;
		var select = document.querySelector('[data-arnk-width]');
		var width = select ? parseInt(select.value, 10) || 1000 : 1000;
		stage.classList.toggle('is-phone', width === 375);
		var available = stage.parentElement ? stage.parentElement.clientWidth - 24 : width;
		stage.style.zoom = Math.min(1, Math.max(0.3, available / width)).toFixed(3);
	}

	function isSetting(target) {
		return target && target.closest && (target.closest('#arnk-manage-form') || target.hasAttribute('data-arnk-preview'));
	}

	document.addEventListener('change', function (event) {
		if (event.target && event.target.hasAttribute && event.target.hasAttribute('data-arnk-width')) {
			fit();
			return;
		}
		if (!isSetting(event.target)) return;
		// Choosing a colour switches the accent to "custom".
		if (event.target.type === 'color') {
			var custom = form() && form().querySelector('input[name="s[accentMode]"][value="custom"]');
			if (custom) custom.checked = true;
		}
		schedule();
	});

	document.addEventListener('input', function (event) {
		if (!isSetting(event.target)) return;
		if (event.target.type === 'text' || event.target.type === 'number') return; // titles do not change the list
		schedule();
	});

	// Previews are not links: keep clicks inside the preview harmless.
	document.addEventListener('click', function (event) {
		var link = event.target.closest && event.target.closest('#arnk-preview a');
		if (link) event.preventDefault();
	});

	// "Refresh the cache now" builds after its response: follow the build
	// and show its result in the notice (a live region) without a reload.
	var follow = { busy: false, done: false, start: 0, timer: null };

	function notice() {
		return document.querySelector('[data-arnk-status-url]');
	}

	function followRefresh(fromTimer) {
		var box = notice();
		if (!box || follow.busy || follow.done || (follow.timer && !fromTimer)) return;
		follow.timer = null;
		follow.busy = true;
		if (!follow.start) follow.start = Date.now();
		var url = box.getAttribute('data-arnk-status-url');
		url += (url.indexOf('?') === -1 ? '?' : '&') + 'since=' + encodeURIComponent(box.getAttribute('data-arnk-since') || '0');
		fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
			.then(function (response) {
				// An expired session answers with the login page.
				if (!response.ok || response.redirected) throw new Error('unavailable');
				return response.text();
			})
			.then(function (text) {
				var data = JSON.parse(text);
				var target = notice();
				follow.busy = false;
				if (!target) return;
				if (data.message) target.textContent = data.message;
				if (data.running) {
					// Every 3 s for a minute, then every 10 s; give up after 15 minutes.
					var elapsed = Date.now() - follow.start;
					if (elapsed > 900000) throw new Error('too long');
					follow.timer = window.setTimeout(function () { followRefresh(true); }, elapsed < 60000 ? 3000 : 10000);
					return;
				}
				follow.done = true;
				if (target.getAttribute('data-arnk-reload') && !data.error) {
					window.location.reload(); // the first figures: the page needs its period choices
					return;
				}
				target.removeAttribute('data-arnk-status-url');
				target.classList.add(data.error ? 'is-error' : 'is-done');
				var line = document.querySelector('.arnk-m-status');
				if (line && data.status) line.textContent = data.status;
				if (!data.error) refresh(); // the preview with the new figures
			})
			.catch(function () {
				follow.busy = false;
				follow.done = true;
				var target = notice();
				if (!target) return;
				target.removeAttribute('data-arnk-status-url');
				target.textContent = target.getAttribute('data-arnk-unknown') || '';
			});
	}

	function init() {
		applyAccent(document);
		fit();
		followRefresh();
	}

	window.addEventListener('resize', function () {
		window.clearTimeout(window.__arnkFit);
		window.__arnkFit = window.setTimeout(fit, 100);
	});

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
	// After the backend Vue app has mounted and recreated the markup.
	window.addEventListener('load', function () {
		window.setTimeout(function () { applyAccent(document); fit(); followRefresh(); }, 50);
	});
})();
