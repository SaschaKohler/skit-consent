/**
 * Skit Consent — Divi 5 module picker icon.
 *
 * Divi resolves a module's `moduleIcon` through the filterable
 * `divi.iconLibrary.icon.map` (vendored wp.hooks). Each entry is
 * { component } — the component renders the SVG contents; a nested
 * <svg viewBox="0 0 24 24"> re-establishes our coordinate system under
 * whatever outer viewBox the caller chose.
 */
(function () {
	'use strict';

	var hooks = window.vendor && window.vendor.wp && window.vendor.wp.hooks;
	var React = window.vendor && window.vendor.React ? window.vendor.React : window.React;

	if (!hooks || !hooks.addFilter || !React) {
		return;
	}

	var ce = React.createElement;

	// Cookie with a shield — consent.
	var ConsentIcon = function () {
		return ce('svg', {
			width: '100%', height: '100%', viewBox: '0 0 24 24',
			fill: 'none', stroke: 'currentColor', strokeWidth: 1.8,
			strokeLinecap: 'round', strokeLinejoin: 'round',
			'aria-hidden': 'true'
		}, [
			ce('path', { key: 'a', d: 'M12 2a10 10 0 1 0 10 10 4 4 0 0 1-5-5 4 4 0 0 1-5-5' }),
			ce('path', { key: 'b', d: 'M8.5 8.5v.01 M12 12v.01 M11 17v.01' })
		]);
	};

	hooks.addFilter(
		'divi.iconLibrary.icon.map',
		'skit-consent/module-icons',
		function (map) {
			return Object.assign({}, map, {
				'dkc/consent': { component: ConsentIcon }
			});
		}
	);
})();
