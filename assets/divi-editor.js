/**
 * Skit Consent — Divi 5 Visual Builder module registration.
 *
 * window.dkConsentDivi.modules (localized from PHP) carries each module's
 * module.json metadata, default attrs, style attrs, css class and canvas
 * preview kind. The edit renderers are lightweight structural previews —
 * the real markup renders server-side on the front end.
 *
 * Element decoration (button/font/border groups) flows through Divi's own
 * styleComponents per style attr — same mechanism the PHP module_styles
 * uses on the front end.
 */
(function () {
	'use strict';

	if (!window.divi || !window.divi.moduleLibrary) {
		return;
	}

	var registerModule = window.divi.moduleLibrary.registerModule;
	var ModuleContainer = window.divi.module && window.divi.module.ModuleContainer;
	var React = window.vendor && window.vendor.React ? window.vendor.React : window.React;

	if (!registerModule || !ModuleContainer || !React || !React.createElement) {
		return;
	}

	var ce = React.createElement;
	var payload = window.dkConsentDivi || {};
	var modules = payload.modules || [];

	// Read a module setting: attrs.<settingsAttr>.decoration.<name>.desktop.value
	function sv(props, settingsAttr, name, fallback) {
		var attrs = props && props.attrs;
		var v = attrs && attrs[settingsAttr] && attrs[settingsAttr].decoration
			&& attrs[settingsAttr].decoration[name];
		v = v && v.desktop && v.desktop.value;
		return (v === undefined || v === null || v === '') ? fallback : v;
	}

	// -------------------------------------------------------------------
	// Canvas previews
	// -------------------------------------------------------------------

	function box(title, note) {
		return ce('div', { className: 'dkcd-preview' },
			ce('span', { className: 'dkcd-preview-title' }, title),
			note ? ce('span', { className: 'dkcd-preview-note' }, note) : null
		);
	}

	var PREVIEWS = {
		box: function (props, m) {
			return box(m.metadata.title, m.previewNote);
		},

		button: function (props, m) {
			var a = m.settingsAttr;
			var label = sv(props, a, 'label', '') || (window.dkConsentDivi && window.dkConsentDivi.fallbackLabel) || 'Cookie settings';
			var style = sv(props, a, 'buttonStyle', 'ghost');
			return ce('div', { className: 'dkcd-button-preview' },
				ce('span', { className: 'dkcd-btn dkcd-btn-' + style }, label),
				m.previewNote ? ce('span', { className: 'dkcd-preview-note' }, m.previewNote) : null
			);
		}
	};

	// -------------------------------------------------------------------
	// Registration
	// -------------------------------------------------------------------

	function makeEdit(m) {
		var previewFn = PREVIEWS[m.preview] || PREVIEWS.box;
		var styleAttrs = m.styleAttrs || ['module'];

		return function (props) {
			var styleComponents = styleAttrs.map(function (attrName) {
				return props.elements.styleComponents({ attrName: attrName });
			});

			return ce(ModuleContainer, {
				attrs: props.attrs,
				id: props.id,
				name: props.name,
				elements: props.elements,
				isFirst: props.isFirst,
				isLast: props.isLast,
				classnamesFunction: function (args) {
					args.classnamesInstance.add(m.cssClass);
				}
			}, styleComponents.concat([previewFn(props, m)]));
		};
	}

	var maxRetries = 50;

	function registerWithRetry(metadata, config) {
		var attempt = 0;
		function tryRegister() {
			attempt++;
			try {
				registerModule(metadata, config);
			} catch (e) {
				if (attempt < maxRetries && e.message && e.message.indexOf('addModule') !== -1) {
					setTimeout(tryRegister, 100);
				}
			}
		}
		tryRegister();
	}

	modules.forEach(function (m) {
		if (!m || !m.metadata || !m.metadata.name) {
			return;
		}
		registerWithRetry(m.metadata, {
			renderers: { edit: makeEdit(m) },
			defaultAttrs: m.defaults || {},
			placeholderContent: m.defaults || {}
		});
	});
})();
