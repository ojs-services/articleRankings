/**
 * Article Rankings — take the accent colour from the theme.
 *
 * Copyright (c) 2026 OJS Services (ojs-services.com)
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * Unless the editor fixed a colour, the accent is the theme's link colour,
 * read from a link outside the plugin. Text drawn on the accent gets black
 * or white, whichever contrasts more. Without this script the CSS falls
 * back to the browser's link colour; the page works without it.
 */
(function () {
	'use strict';

	function parse(color) {
		var m = /rgba?\(\s*(\d+)[,\s]+(\d+)[,\s]+(\d+)(?:[,\s/]+([\d.]+))?/.exec(color || '');
		if (!m) return null;
		if (m[4] !== undefined && parseFloat(m[4]) === 0) return null;
		return [parseInt(m[1], 10), parseInt(m[2], 10), parseInt(m[3], 10)];
	}

	function luminance(rgb) {
		var weights = [0.2126, 0.7152, 0.0722];
		var sum = 0;
		for (var i = 0; i < 3; i++) {
			var c = rgb[i] / 255;
			c = c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
			sum += weights[i] * c;
		}
		return sum;
	}

	function contrast(a, b) {
		var la = luminance(a), lb = luminance(b);
		return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
	}

	// The colour actually painted behind an element (first opaque ancestor).
	function backgroundOf(el) {
		for (var node = el; node && node.nodeType === 1; node = node.parentElement) {
			var style = window.getComputedStyle(node);
			var rgb = parse(style.backgroundColor);
			if (rgb && style.backgroundColor.indexOf('rgba') !== 0) return rgb;
			if (rgb && /,\s*1\)$/.test(style.backgroundColor)) return rgb;
		}
		return [255, 255, 255];
	}

	// A text link of the theme's content area: not a button-like link (own
	// background), not in the page header or footer, readable on the
	// background the rankings sit on.
	function themeLinkColor(root) {
		var background = backgroundOf(root);
		// The theme already colours our article links like its own links.
		var own = root.querySelector('a.arnk-title');
		if (own) {
			var ownRgb = parse(window.getComputedStyle(own).color);
			if (ownRgb && contrast(ownRgb, background) >= 3) return ownRgb;
		}
		var areas = ['.pkp_structure_main', 'main', '[role="main"]', '#main', '.main', 'body'];
		for (var a = 0; a < areas.length; a++) {
			var area = root.closest(areas[a]) || document.querySelector(areas[a]);
			if (!area) continue;
			var links = area.querySelectorAll('a[href]');
			for (var i = 0; i < links.length; i++) {
				var link = links[i];
				if (link.closest('.arnk') || link.closest('header, footer, nav, .pkp_structure_head, .pkp_structure_footer, .cmp_breadcrumbs')) continue;
				var style = window.getComputedStyle(link);
				if (parse(style.backgroundColor)) continue;
				var rgb = parse(style.color);
				if (rgb && contrast(rgb, background) >= 3) return rgb;
			}
		}
		return null;
	}

	// The accent is also used for text (rank numbers, badges): move it
	// towards black (or white on a dark page) until it reaches 4.5:1.
	function readable(rgb, background) {
		var target = luminance(background) > 0.18 ? [0, 0, 0] : [255, 255, 255];
		var out = rgb.slice();
		for (var step = 0; step < 20 && contrast(out, background) < 4.5; step++) {
			for (var i = 0; i < 3; i++) out[i] = Math.round(out[i] + (target[i] - out[i]) * 0.12);
		}
		return out;
	}

	// Up / down marks (editorial view, rising values) are drawn straight on
	// the page: keep them readable on tinted and dark theme backgrounds too.
	var STATUS = { '--arnk-up': [20, 83, 45], '--arnk-down': [138, 44, 14] };

	function apply(root, rgb) {
		var background = backgroundOf(root);
		for (var name in STATUS) {
			root.style.setProperty(name, 'rgb(' + readable(STATUS[name], background).join(',') + ')');
		}
		if (root.getAttribute('data-arnk-accent') === 'fixed') return;
		if (rgb === undefined) rgb = themeLinkColor(root);
		if (!rgb) return;
		rgb = readable(rgb, background);
		var lum = luminance(rgb);
		var onAccent = (1.05 / (lum + 0.05)) >= ((lum + 0.05) / 0.05) ? '#ffffff' : '#000000';
		root.style.setProperty('--arnk-accent', 'rgb(' + rgb.join(',') + ')');
		root.style.setProperty('--arnk-on-accent', onAccent);
	}

	// Some themes open their content container in their own page templates,
	// not in the header, so a plugin page would run from edge to edge.
	// Only then give the page a readable width and side gutters.
	function frame() {
		var page = document.querySelector('.page_article_rankings');
		if (!page) return;
		var box = page.getBoundingClientRect();
		if (box.left < 2 && document.documentElement.clientWidth - box.right < 2) {
			page.classList.add('arnk-page-edge');
		}
	}

	// ------------------------------------------------------------------
	//  Filters: linked, applied at once
	// ------------------------------------------------------------------

	// The period and the "year / issue" lists are linked (data-arnk-link:
	// every period, year and issue, and the years / issues with usage in
	// each period). Choosing one narrows the other; a choice that no longer
	// fits moves to the nearest one that does (an issue to its year, then
	// to all; a period to "all time"). Without this script the server does
	// the same after "Apply".
	function linkData(form) {
		try {
			return JSON.parse(form.getAttribute('data-arnk-link') || 'null');
		} catch (e) {
			return null;
		}
	}

	function fillSelect(select, options, value) {
		var keep = select.querySelector('option[value=""]');
		select.innerHTML = '';
		if (keep) select.appendChild(keep);
		for (var i = 0; i < options.length; i++) {
			var o = document.createElement('option');
			o.value = options[i].value;
			o.textContent = options[i].label;
			if (options[i].disabled) o.disabled = true;
			select.appendChild(o);
		}
		select.value = value;
	}

	function linkFilters(form, changed) {
		var data = linkData(form);
		var periodSelect = form.querySelector('select[name="period"]');
		var pubSelect = form.querySelector('select[name="pub"]');
		if (!data || !periodSelect || !pubSelect) return;
		var has = function (period, pub) {
			return pub === '' || (data.valid[period] || []).indexOf(pub) !== -1;
		};
		var yearOf = function (pub) {
			for (var i = 0; i < data.pubs.length; i++) if (data.pubs[i][0] === pub) return data.pubs[i][2];
			return '';
		};
		var period = periodSelect.value;
		var pub = pubSelect.value;
		if (changed === 'period' && !has(period, pub)) {
			var year = yearOf(pub);
			pub = year && has(period, year) ? year : '';
		} else if (changed === 'pub' && !has(period, pub)) {
			period = has('all', pub) ? 'all' : '';
			for (var p = 0; !period && p < data.periods.length; p++) {
				if (has(data.periods[p][0], pub)) period = data.periods[p][0];
			}
			if (!period) period = periodSelect.value;
		}
		var periods = [];
		for (var i = 0; i < data.periods.length; i++) {
			if (has(data.periods[i][0], pub)) periods.push({ value: data.periods[i][0], label: data.periods[i][1] });
		}
		var pubs = [];
		for (var j = 0; j < data.pubs.length; j++) {
			var entry = data.pubs[j];
			if (entry[2] === '') { // a year: listed when it or one of its issues has usage
				var issues = false;
				for (var k = j + 1; k < data.pubs.length && data.pubs[k][2] === entry[0]; k++) {
					if (has(period, data.pubs[k][0])) issues = true;
				}
				if (has(period, entry[0]) || issues) pubs.push({ value: entry[0], label: entry[1], disabled: !has(period, entry[0]) });
			} else if (has(period, entry[0])) {
				pubs.push({ value: entry[0], label: '  ' + entry[1] });
			}
		}
		fillSelect(periodSelect, periods, period);
		fillSelect(pubSelect, pubs, pub);
	}

	function setupFilters(root) {
		var form = root.querySelector('.arnk-filters');
		if (!form || !window.fetch || !window.DOMParser) return;
		root.classList.add('arnk-js');
		var timer = null;
		var controller = null;

		function load() {
			var form = root.querySelector('.arnk-filters');
			if (!form) return;
			var params = [];
			var fields = form.querySelectorAll('input[name], select[name]');
			for (var i = 0; i < fields.length; i++) {
				if (fields[i].value !== '') params.push(encodeURIComponent(fields[i].name) + '=' + encodeURIComponent(fields[i].value));
			}
			var action = form.getAttribute('action') || window.location.pathname;
			var url = action + (action.indexOf('?') === -1 ? '?' : '&') + params.join('&');
			var focused = document.activeElement && form.contains(document.activeElement) ? document.activeElement.name : '';
			if (controller && controller.abort) controller.abort();
			controller = window.AbortController ? new AbortController() : null;
			root.setAttribute('aria-busy', 'true');
			fetch(url, { credentials: 'same-origin', signal: controller ? controller.signal : undefined })
				.then(function (response) {
					if (!response.ok) throw new Error('unavailable');
					return response.text();
				})
				.then(function (html) {
					var doc = new DOMParser().parseFromString(html, 'text/html');
					var freshForm = doc.querySelector('.arnk-filters');
					var fresh = freshForm && freshForm.closest('.arnk');
					if (!fresh) throw new Error('no list');
					// Everything but the live region is replaced; the root and
					// its colours stay.
					var live = root.querySelector('[data-arnk-live]');
					var children = Array.prototype.slice.call(fresh.childNodes);
					while (root.firstChild) root.removeChild(root.firstChild);
					for (var c = 0; c < children.length; c++) {
						var node = document.importNode(children[c], true);
						if (live && node.nodeType === 1 && node.hasAttribute('data-arnk-live')) node = live;
						root.appendChild(node);
					}
					root.setAttribute('aria-busy', 'false');
					if (window.history && window.history.replaceState) window.history.replaceState(null, '', url);
					var context = root.querySelector('.arnk-context');
					var status = root.querySelector('.arnk-status');
					live = root.querySelector('[data-arnk-live]');
					if (live) live.textContent = (context ? context.textContent.replace(/\s+/g, ' ').trim() : '') + (status ? '. ' + status.textContent.trim() : '');
					if (focused) {
						var again = root.querySelector('.arnk-filters [name="' + focused + '"]');
						if (again) again.focus();
					}
				})
				.catch(function (error) {
					if (error && error.name === 'AbortError') return;
					root.setAttribute('aria-busy', 'false');
					var current = root.querySelector('.arnk-filters');
					if (current) current.submit(); // the page without the script
				});
		}

		root.addEventListener('change', function (event) {
			var field = event.target;
			if (!field || !field.name || !field.closest || !field.closest('.arnk-filters')) return;
			linkFilters(field.closest('.arnk-filters'), field.name);
			// Arrow keys on a closed list fire "change" on every step: wait a moment.
			window.clearTimeout(timer);
			timer = window.setTimeout(load, 350);
		});
	}

	function init() {
		frame();
		var roots = document.querySelectorAll('.arnk');
		for (var i = 0; i < roots.length; i++) {
			apply(roots[i]);
			setupFilters(roots[i]);
		}
	}

	window.articleRankingsAccent = { apply: apply, themeLinkColor: themeLinkColor };

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
