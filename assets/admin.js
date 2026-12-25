/* Skit Consent — settings page live preview.
   Renders a non-interactive copy of the banner markup that mirrors
   skit-consent.php's skit_consent_render_banner() output. */
(function ($) {
  'use strict';

  var OPT = 'skit_consent_options';
  var D = DKC_ADMIN.defaults;
  var T = DKC_ADMIN.i18n;

  function collectOptions() {
    function val(name) {
      var $f = $('[name="' + OPT + '[' + name + ']"]');
      if ($f.is(':radio')) return (($f.filter(':checked').val()) || '').trim();
      return ($f.val() || '').trim();
    }
    function checked(name) { return $('[name="' + OPT + '[' + name + ']"]').is(':checked'); }
    function pick(name, allowed, fallback) { var v = val(name); return allowed.indexOf(v) >= 0 ? v : fallback; }

    var avatarUrl = $('#dkc-fab-avatar-field .dkc-fab-avatar-preview img').attr('src') || '';
    return {
      policyUrl: val('policy_url') || '#',
      imprintUrl: val('imprint_url') || '#',
      i18n: {
        title: val('txt_title') || D.txt_title,
        text: val('txt_text') || D.txt_text,
        btnAcceptAll: val('txt_btn_accept_all') || D.txt_btn_accept_all,
        btnRejectAll: val('txt_btn_reject_all') || D.txt_btn_reject_all,
        btnSave: val('txt_btn_save') || D.txt_btn_save,
        btnCustomize: val('txt_btn_customize') || D.txt_btn_customize,
        txtBack: val('txt_back') || D.txt_back,
        linkPolicy: val('txt_link_policy') || D.txt_link_policy,
        linkImprint: val('txt_link_imprint') || D.txt_link_imprint,
        categories: {
          necessary: val('lbl_necessary') || D.lbl_necessary,
          analytics: val('lbl_analytics') || D.lbl_analytics,
          marketing: val('lbl_marketing') || D.lbl_marketing,
          functional: val('lbl_functional') || D.lbl_functional,
          exempt: val('lbl_exempt') || D.lbl_exempt
        },
        desc: {
          necessary: val('desc_necessary') || D.desc_necessary,
          analytics: val('desc_analytics') || D.desc_analytics,
          marketing: val('desc_marketing') || D.desc_marketing,
          functional: val('desc_functional') || D.desc_functional,
          exempt: val('desc_exempt') || D.desc_exempt
        }
      },
      ui: {
        template: pick('ui_template', ['bar', 'card', 'modal', 'corner'], 'card'),
        position: pick('ui_position', ['bottom', 'top'], 'bottom'),
        scheme: pick('ui_scheme', ['light', 'dark', 'auto'], 'auto'),
        primaryColor: val('ui_primary_color') || '#1d4ed8',
        textColor: val('ui_text_color') || '#111827',
        backgroundColor: val('ui_background_color') || '#ffffff'
      },
      fab: {
        show: checked('show_fab'),
        label: val('fab_label') || D.fab_label,
        position: pick('fab_position', ['left', 'right'], 'left'),
        style: pick('fab_style', ['icon', 'text'], 'icon'),
        color: val('fab_color'),
        avatar: avatarUrl
      },
      showFooterLink: checked('show_footer_link'),
      showBranding: checked('show_branding')
    };
  }

  function el(tag, attrs, children) {
    var n = document.createElement(tag);
    if (attrs) Object.keys(attrs).forEach(function (k) {
      if (k === 'class') n.className = attrs[k];
      else if (k === 'for') n.htmlFor = attrs[k];
      else n.setAttribute(k, attrs[k]);
    });
    (children || []).forEach(function (c) {
      if (typeof c === 'string') n.appendChild(document.createTextNode(c));
      else if (c) n.appendChild(c);
    });
    return n;
  }

  function switchEl(key, labelId, checkedState, disabled, attr) {
    var a = { type: 'checkbox', 'aria-labelledby': labelId };
    a[attr || 'data-dkc-cat'] = key;
    var input = el('input', a);
    input.checked = checkedState;
    input.disabled = disabled;
    return el('label', { 'class': 'dkc-switch' + (attr ? ' dkc-switch-sm' : '') }, [input, el('span', { 'class': 'dkc-switch-track', 'aria-hidden': 'true' })]);
  }

  function cookieIcon() {
    var s = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    s.setAttribute('viewBox', '0 0 24 24'); s.setAttribute('width', '18'); s.setAttribute('height', '18');
    s.setAttribute('fill', 'none'); s.setAttribute('stroke', 'currentColor');
    s.setAttribute('stroke-width', '1.8'); s.setAttribute('stroke-linecap', 'round');
    s.innerHTML = '<path d="M12 2a10 10 0 1 0 10 10 4 4 0 0 1-5-5 4 4 0 0 1-5-5"/><path d="M8.5 8.5v.01"/><path d="M16 15.5v.01"/><path d="M12 12v.01"/><path d="M11 17v.01"/><path d="M7 14v.01"/>';
    return s;
  }

  // Mirrors skit_consent_contrast_color() — light bg → dark text.
  function contrastText(hex) {
    var h = String(hex || '').replace('#', '');
    if (h.length !== 6) return '#ffffff';
    var lum = (0.2126 * parseInt(h.substr(0, 2), 16) +
               0.7152 * parseInt(h.substr(2, 2), 16) +
               0.0722 * parseInt(h.substr(4, 2), 16)) / 255;
    return lum > 0.6 ? '#111827' : '#ffffff';
  }

  function chevronIcon() {
    var s = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    s.setAttribute('viewBox', '0 0 16 16'); s.setAttribute('width', '12'); s.setAttribute('height', '12');
    s.setAttribute('fill', 'none'); s.setAttribute('stroke', 'currentColor');
    s.setAttribute('stroke-width', '2'); s.setAttribute('stroke-linecap', 'round');
    s.setAttribute('class', 'dkc-cat-chevron'); s.setAttribute('aria-hidden', 'true');
    s.innerHTML = '<path d="M4 6l4 4 4-4"/>';
    return s;
  }

  function catEl(key, label, desc, checkedState, disabled, services) {
    var labelId = 'dkc-lbl-' + key;
    // services: {id: label} map from DKC_ADMIN.servicesByCat
    var svcIds = services ? Object.keys(services) : [];
    var headChildren = [];
    if (svcIds.length) {
      headChildren.push(el('button', {
        'class': 'dkc-cat-expand', type: 'button',
        'aria-expanded': 'false', 'aria-controls': 'dkc-panel-' + key
      }, [
        chevronIcon(),
        el('span', { 'class': 'dkc-cat-label', id: labelId }, [label]),
        el('span', { 'class': 'dkc-cat-count' }, [String(svcIds.length)])
      ]));
    } else {
      headChildren.push(el('span', { 'class': 'dkc-cat-label', id: labelId }, [label]));
    }
    if (disabled) headChildren.push(el('span', { 'class': 'dkc-cat-badge' }, [T.alwaysActive]));
    else headChildren.push(switchEl(key, labelId, checkedState, false));
    var children = [
      el('div', { 'class': 'dkc-cat-head' }, headChildren),
      el('p', { 'class': 'dkc-cat-desc' }, [desc])
    ];
    if (svcIds.length) {
      var list = el('div', { 'class': 'dkc-service-list' });
      svcIds.forEach(function (id) {
        // Locked rows (Notwendig / Ohne Einwilligung) list read-only.
        var row = [el('span', { 'class': 'dkc-service-label' }, [services[id]])];
        if (!disabled) row.push(switchEl(id, 'dkc-svc-' + id, checkedState, false, 'data-dkc-service'));
        list.appendChild(el('div', { 'class': 'dkc-service' + (disabled ? ' dkc-service-locked' : '') }, row));
      });
      // Expanded in the (non-interactive) preview so services stay visible.
      children.push(el('div', { 'class': 'dkc-cat-panel', id: 'dkc-panel-' + key }, [list]));
    }
    return el('div', { 'class': 'dkc-cat' + (disabled ? ' dkc-cat-locked' : '') }, children);
  }

  function renderPreview() {
    var settings = collectOptions();
    var holder = document.getElementById('skit-consent-admin-preview');
    if (!holder) return;
    holder.innerHTML = '';

    // Preview wrapper — dialog rendered in-flow, not fixed.
    var root = el('div', { id: 'dkc-banner-root', 'class': 'dkc-scheme-' + settings.ui.scheme });
    root.style.setProperty('--dkc-primary', settings.ui.primaryColor);
    if (settings.ui.scheme === 'light') {
      root.style.setProperty('--dkc-text', settings.ui.textColor);
      root.style.setProperty('--dkc-bg', settings.ui.backgroundColor);
    }

    var dialog = el('div', {
      'class': 'dkc-dialog dkc-tpl-' + settings.ui.template + (settings.ui.position === 'top' ? ' top' : ''),
      role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'dkc-title', 'aria-describedby': 'dkc-text',
      style: 'position:relative;left:auto;right:auto;top:auto;bottom:auto;transform:none;margin:0 auto;max-height:none;'
    });

    dialog.appendChild(el('div', { 'class': 'dkc-inner' }, [
      el('div', { 'class': 'dkc-head' }, [
        el('span', { 'class': 'dkc-head-icon', 'aria-hidden': 'true' }, [cookieIcon()]),
        el('h2', { id: 'dkc-title', 'class': 'dkc-title' }, [settings.i18n.title])
      ]),
      el('div', { 'class': 'dkc-body' }, [
        // View 1: main decision layer
        el('div', { 'class': 'dkc-view dkc-view-main' }, [
          el('p', { id: 'dkc-text', 'class': 'dkc-text' }, [settings.i18n.text])
        ]),
        el('p', { 'class': 'description', style: 'margin:14px 0 4px;text-align:center;opacity:.6;' },
          [T.detailView.replace('%s', settings.i18n.btnCustomize)]),
        // View 2: preferences layer
        el('div', { 'class': 'dkc-view dkc-view-prefs' }, [
          el('button', { 'class': 'dkc-back', type: 'button' }, ['← ' + settings.i18n.txtBack]),
          el('div', { 'class': 'dkc-categories' }, (function () {
            // Mirror skit_consent_used_categories() — the preview shows only
            // categories that will actually appear in the banner.
            var shown = (window.DKC_ADMIN && DKC_ADMIN.categories) ||
              ['necessary', 'functional', 'analytics', 'marketing'];
            var byCat = (window.DKC_ADMIN && DKC_ADMIN.servicesByCat) || {};
            var defaults = { necessary: [true, true], exempt: [true, true], functional: [true, false], analytics: [false, false], marketing: [false, false] };
            return shown.map(function (key) {
              var d = defaults[key] || [false, false];
              return catEl(key, settings.i18n.categories[key], settings.i18n.desc[key], d[0], d[1], byCat[key]);
            });
          })())
        ])
      ]),
      // Pinned action foot — both per-layer rows shown in the preview.
      el('div', { 'class': 'dkc-foot' }, [
        el('div', { 'class': 'dkc-actions dkc-actions-main' }, [
          el('button', { 'class': 'dkc-btn dkc-btn-ghost', type: 'button' }, [settings.i18n.btnRejectAll]),
          el('button', { 'class': 'dkc-btn dkc-btn-secondary', type: 'button' }, [settings.i18n.btnCustomize]),
          el('button', { 'class': 'dkc-btn dkc-btn-primary', type: 'button' }, [settings.i18n.btnAcceptAll])
        ]),
        el('div', { 'class': 'dkc-actions dkc-actions-prefs', style: 'margin-top:8px;' }, [
          el('button', { 'class': 'dkc-btn dkc-btn-ghost', type: 'button' }, [settings.i18n.btnRejectAll]),
          el('button', { 'class': 'dkc-btn dkc-btn-secondary', type: 'button' }, [settings.i18n.btnSave]),
          el('button', { 'class': 'dkc-btn dkc-btn-primary', type: 'button' }, [settings.i18n.btnAcceptAll])
        ]),
        el('div', { 'class': 'dkc-links' }, [
          el('a', { href: settings.policyUrl, target: '_blank', rel: 'noopener' }, [settings.i18n.linkPolicy]),
          document.createTextNode(' · '),
          el('a', { href: settings.imprintUrl, target: '_blank', rel: 'noopener' }, [settings.i18n.linkImprint])
        ]),
        settings.showBranding ? el('p', { 'class': 'dkc-branding' }, [
          document.createTextNode(T.productBy.replace('%s', '')),
          el('a', { href: 'https://diviskit.com', target: '_blank', rel: 'noopener' }, ['diviskit.com'])
        ]) : null
      ])
    ]));

    root.appendChild(dialog);
    holder.appendChild(root);

    if (settings.fab.show) {
      var isIcon = settings.fab.style === 'icon';
      var fabChildren = [];
      if (settings.fab.avatar) {
        fabChildren.push(el('img', { 'class': 'dkc-fab-avatar', src: settings.fab.avatar, alt: '' }));
        if (!isIcon) fabChildren.push(document.createTextNode(' '));
      }
      if (isIcon && !settings.fab.avatar) {
        fabChildren.push(el('span', { 'class': 'dkc-fab-icon-placeholder', style: 'display:inline-flex;' }, [
          (function(){ var s = document.createElementNS('http://www.w3.org/2000/svg','svg');
            s.setAttribute('viewBox','0 0 24 24'); s.setAttribute('width','18'); s.setAttribute('height','18');
            s.setAttribute('fill','none'); s.setAttribute('stroke','currentColor'); s.setAttribute('stroke-width','2'); s.setAttribute('stroke-linecap','round');
            s.innerHTML = '<path d="M12 2a10 10 0 1 0 10 10 4 4 0 0 1-5-5 4 4 0 0 1-5-5"/><path d="M8.5 8.5v.01"/><path d="M16 15.5v.01"/><path d="M12 12v.01"/><path d="M11 17v.01"/><path d="M7 14v.01"/>';
            return s; })()
        ]));
      } else if (!isIcon) {
        fabChildren.push(document.createTextNode(settings.fab.label));
      }
      // .dkc-fab sits outside #dkc-banner-root, so the color vars are
      // resolved inline — same as the frontend render_fab() fallback.
      var fabColor = settings.fab.color || settings.ui.primaryColor;
      var fabWrap = el('div', { 'class': 'dkc-fab ' + (settings.fab.position === 'right' ? 'dkc-fab-right' : 'dkc-fab-left'), style: 'position:absolute;' }, [
        el('button', { 'class': 'dkc-fab-btn' + (isIcon ? ' dkc-fab-icon-btn' : ''), type: 'button' }, fabChildren)
      ]);
      fabWrap.style.setProperty('--dkc-fab-color', fabColor);
      fabWrap.style.setProperty('--dkc-fab-text', contrastText(fabColor));
      holder.appendChild(fabWrap);
    }
  }

  function bindLivePreview() {
    var deb;
    function queue() { clearTimeout(deb); deb = setTimeout(renderPreview, 50); }
    $(document).on('input change', '[name^="' + OPT + '["]', queue);
    if (typeof $.fn.wpColorPicker === 'function') {
      $('.dkc-color').wpColorPicker({
        change: function () { queue(); },
        clear: function () { queue(); }
      });
    }
  }

  // Anchor nav: jump links across the settings sections.
  function buildAnchorNav() {
    var $form = $('.dkc-settings-form');
    if (!$form.length) return;
    var $heads = $form.find('h2');
    if ($heads.length < 2) return;
    var nav = el('nav', { 'class': 'dkc-anchor-nav', 'aria-label': 'Abschnitte' });
    $heads.each(function (i) {
      var id = 'dkc-sec-' + i;
      this.id = id;
      nav.appendChild(el('a', { href: '#' + id, 'class': 'dkc-anchor-link' }, [$(this).text()]));
    });
    $form.prepend(nav);
  }

  $(function () {
    bindLivePreview();
    renderPreview();
    buildAnchorNav();

    var frame;
    $(document).on('click', '.dkc-upload-avatar', function (e) {
      e.preventDefault();
      if (frame) { frame.open(); return; }
      frame = wp.media({
        title: T.chooseAvatar,
        button: { text: T.use },
        multiple: false
      });
      frame.on('select', function () {
        var attachment = frame.state().get('selection').first().toJSON();
        var url = (attachment.sizes && attachment.sizes.thumbnail ? attachment.sizes.thumbnail.url : attachment.url);
        var holder = $('#dkc-fab-avatar-field');
        holder.find('input[type="hidden"]').val(attachment.id);
        holder.find('.dkc-fab-avatar-preview').html('<img src="' + url + '" alt="" style="width:48px;height:48px;border-radius:50%;object-fit:cover;border:1px solid #ccc;" />');
        holder.find('.dkc-remove-avatar').prop('disabled', false);
        renderPreview();
      });
      frame.open();
    });

    $(document).on('click', '.dkc-remove-avatar', function (e) {
      e.preventDefault();
      var holder = $('#dkc-fab-avatar-field');
      holder.find('input[type="hidden"]').val('');
      holder.find('.dkc-fab-avatar-preview').html('<span style="display:inline-block;width:48px;height:48px;border-radius:50%;background:#eee;border:1px dashed #ccc;"></span>');
      $(this).prop('disabled', true);
      renderPreview();
    });
  });
})(jQuery);
