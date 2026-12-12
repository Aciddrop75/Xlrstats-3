/**
 * XLRstats colour theme: Light, Dark or System (follows the operating system).
 *
 * Load this file in the <head>, before the style sheets are applied to the body, and without async or defer: it sets
 * data-theme="light|dark" on <html> before the page is drawn, so a dark page never flashes white on load.
 *
 * The visitor's choice is kept in localStorage ("xlrstats-theme": light, dark or system; no cookie, nothing is sent to
 * the server). Buttons with a data-theme-set="light|dark|system" attribute change it; the element with
 * data-theme-current shows the active choice. Other scripts can listen for the "xlrstats:themechange" event on document.
 */
(function (window, document) {
	'use strict';

	var KEY = 'xlrstats-theme';
	var CHOICES = { light: 1, dark: 1, system: 1 };
	var root = document.documentElement;
	var media = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;

	function stored() {
		var value = null;
		try {
			value = window.localStorage.getItem(KEY);
		} catch (e) {
			// Storage blocked (private mode, strict cookie settings): fall back to System.
		}
		return CHOICES[value] ? value : 'system';
	}

	function resolve(choice) {
		if (choice === 'system') {
			return media && media.matches ? 'dark' : 'light';
		}
		return choice;
	}

	function markButtons(choice) {
		if (!document.querySelectorAll) {
			return;
		}
		var buttons = document.querySelectorAll('[data-theme-set]');
		for (var i = 0; i < buttons.length; i++) {
			var active = buttons[i].getAttribute('data-theme-set') === choice;
			buttons[i].setAttribute('aria-checked', active ? 'true' : 'false');
			var item = buttons[i].parentNode;
			if (item && item.tagName === 'LI') {
				item.className = (' ' + item.className + ' ').replace(' active ', ' ').replace(/^\s+|\s+$/g, '') + (active ? ' active' : '');
			}
		}
		var labels = document.querySelectorAll('[data-theme-current]');
		for (var j = 0; j < labels.length; j++) {
			labels[j].setAttribute('data-theme-current', choice);
		}
	}

	function apply(choice, notify) {
		var theme = resolve(choice);
		var changed = root.getAttribute('data-theme') !== theme;
		root.setAttribute('data-theme', theme);
		root.setAttribute('data-theme-choice', choice);
		root.style.colorScheme = theme;
		markButtons(choice);
		if (notify && changed) {
			var event;
			try {
				event = new CustomEvent('xlrstats:themechange', { detail: { theme: theme, choice: choice } });
			} catch (e) {
				event = document.createEvent('CustomEvent');
				event.initCustomEvent('xlrstats:themechange', false, false, { theme: theme, choice: choice });
			}
			document.dispatchEvent(event);
		}
	}

	function choose(choice) {
		if (!CHOICES[choice]) {
			return;
		}
		try {
			window.localStorage.setItem(KEY, choice);
		} catch (e) {
			// Not stored: the choice still applies to this page.
		}
		apply(choice, true);
	}

	// Before the first paint.
	apply(stored(), false);

	// System choice: follow the operating system when it switches between light and dark.
	if (media) {
		var onSystemChange = function () {
			if (stored() === 'system') {
				apply('system', true);
			}
		};
		if (media.addEventListener) {
			media.addEventListener('change', onSystemChange);
		} else if (media.addListener) {
			media.addListener(onSystemChange);
		}
	}

	// Another tab changed the choice.
	window.addEventListener('storage', function (e) {
		if (e.key === KEY) {
			apply(stored(), true);
		}
	});

	document.addEventListener('click', function (e) {
		var target = e.target;
		while (target && target !== document) {
			if (target.getAttribute && target.getAttribute('data-theme-set')) {
				e.preventDefault();
				choose(target.getAttribute('data-theme-set'));
				return;
			}
			target = target.parentNode;
		}
	});

	/**
	 * Charts (Highcharts 3): a transparent background and greys that read on both themes, so a chart drawn in one
	 * theme still looks right after a switch. Runs before the pages build their charts (jQuery ready comes later).
	 */
	function themeCharts() {
		var Highcharts = window.Highcharts;
		if (!Highcharts || !Highcharts.setOptions) {
			return;
		}
		var text = '#8b96a7';
		var grid = 'rgba(139, 150, 167, .25)';
		Highcharts.setOptions({
			colors: ['#2f7ed8', '#f5a711', '#8bbc21', '#c42525', '#1aadce', '#7e57c2', '#f28f43', '#77a1e5', '#4caf50', '#a6c96a'],
			chart: { backgroundColor: 'transparent', plotBackgroundColor: null },
			title: { style: { color: text } },
			subtitle: { style: { color: text } },
			xAxis: { labels: { style: { color: text } }, title: { style: { color: text } }, lineColor: grid, tickColor: grid, gridLineColor: grid },
			yAxis: { labels: { style: { color: text } }, title: { style: { color: text } }, lineColor: grid, tickColor: grid, gridLineColor: grid },
			legend: { itemStyle: { color: text }, itemHoverStyle: { color: '#f5a711' } },
			plotOptions: { pie: { borderColor: 'rgba(128, 128, 128, .35)', dataLabels: { color: text } } }
		});
	}

	document.addEventListener('DOMContentLoaded', function () {
		markButtons(stored());
		themeCharts();
	});

	window.XlrTheme = {
		get: function () { return root.getAttribute('data-theme'); },
		choice: stored,
		set: choose
	};
})(window, document);
