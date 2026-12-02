(function () {
  'use strict';

  var cfg = window.appointdashWidget || {};
  var i18n = cfg.i18n || {};
  var features = cfg.features || {};
  // Timing trap: seconds since epoch when this page script first ran.
  var formLoadedAt = Math.floor(Date.now() / 1000);

  function spamPayload() {
    var hp = document.querySelector('.appointdash-widget__hp input[name="appointdash_company_url"]');
    return {
      appointdash_company_url: hp ? String(hp.value || '') : '',
      appointdash_form_ts: formLoadedAt,
    };
  }

  function withSpam(body) {
    var out = Object.assign({}, body || {}, spamPayload());
    return out;
  }

  var conversionFired = false;

  function fireConversionTracking(payload) {
    var html = cfg.conversionTracking || '';
    if (!html || conversionFired) {
      return;
    }
    conversionFired = true;
    payload = payload || {};

    html = html
      .replace(/\{\{\s*booking_id\s*\}\}/gi, String(payload.booking_id || ''))
      .replace(/\{\{\s*value\s*\}\}/gi, String(payload.value != null ? payload.value : ''))
      .replace(/\{\{\s*currency\s*\}\}/gi, String(payload.currency || ''));

    try {
      if (typeof window.CustomEvent === 'function') {
        window.dispatchEvent(new CustomEvent('appointdash_booking_conversion', { detail: payload }));
      }
    } catch (e) { /* ignore */ }

    var wrap = document.createElement('div');
    wrap.className = 'appointdash-conversion-tracking';
    wrap.setAttribute('aria-hidden', 'true');
    wrap.style.cssText = 'position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);';
    wrap.innerHTML = html;
    document.body.appendChild(wrap);

    var scripts = wrap.querySelectorAll('script');
    Array.prototype.forEach.call(scripts, function (oldScript) {
      var script = document.createElement('script');
      Array.prototype.forEach.call(oldScript.attributes || [], function (attr) {
        script.setAttribute(attr.name, attr.value);
      });
      script.text = oldScript.textContent || '';
      document.body.appendChild(script);
      if (oldScript.parentNode) {
        oldScript.parentNode.removeChild(oldScript);
      }
    });
  }

  function appendHoneypot(parent) {
    if (!parent || parent.querySelector('.appointdash-widget__hp')) {
      return;
    }
    var wrap = el('div', {
      className: 'appointdash-widget__hp',
      'aria-hidden': 'true',
    });
    wrap.appendChild(el('label', { text: 'Company URL' }));
    wrap.appendChild(el('input', {
      type: 'text',
      name: 'appointdash_company_url',
      autocomplete: 'off',
      tabindex: '-1',
      value: '',
    }));
    parent.appendChild(wrap);
  }

  // After sign-in the page's REST nonce belongs to the old (logged-out) session.
  // WordPress core's rest-nonce action returns one for the new session cookie.
  function refreshRestNonce() {
    if (!cfg.ajaxUrl) return Promise.resolve();
    return fetch(cfg.ajaxUrl + '?action=rest-nonce', { credentials: 'same-origin' })
      .then(function (res) { return res.ok ? res.text() : ''; })
      .then(function (text) {
        text = String(text || '').trim();
        if (/^[a-f0-9]{10}$/.test(text)) {
          cfg.nonce = text;
        }
      })
      .catch(function () {});
  }

  function isSignInPath(path) {
    return path === '/customers/login' || path === '/customers/register';
  }

  function api(path, options) {
    options = options || {};
    var headers = { 'Content-Type': 'application/json' };
    if (cfg.nonce) {
      headers['X-WP-Nonce'] = cfg.nonce;
    }
    return fetch(cfg.restUrl + path, {
      method: options.method || 'GET',
      headers: headers,
      body: options.body ? JSON.stringify(options.body) : undefined,
      credentials: 'same-origin',
    }).then(function (res) {
      var freshNonce = res.headers.get('X-WP-Nonce');
      if (freshNonce) {
        cfg.nonce = freshNonce;
      }
      return res.json().then(function (data) {
        if (data && data.nonce) {
          cfg.nonce = data.nonce;
        }
        if (!res.ok) {
          throw new Error((data && data.message) || i18n.error);
        }
        if (isSignInPath(path)) {
          return refreshRestNonce().then(function () { return data; });
        }
        return data;
      });
    });
  }


  function el(tag, attrs, children) {
    var node = document.createElement(tag);
    if (attrs) {
      Object.keys(attrs).forEach(function (key) {
        if (key === 'className') {
          node.className = attrs[key];
        } else if (key === 'text') {
          node.textContent = attrs[key];
        } else if (key === 'html') {
          node.innerHTML = attrs[key];
        } else if (key.startsWith('on') && typeof attrs[key] === 'function') {
          node.addEventListener(key.slice(2).toLowerCase(), attrs[key]);
        } else if (key === 'disabled') {
          node.disabled = !!attrs[key];
        } else if (key === 'checked') {
          node.checked = !!attrs[key];
        } else if (key === 'value') {
          node.value = attrs[key];
        } else if (attrs[key] !== undefined && attrs[key] !== null) {
          node.setAttribute(key, attrs[key]);
        }
      });
    }
    if (children) {
      children.forEach(function (child) {
        if (child) node.appendChild(child);
      });
    }
    return node;
  }

  function escapeHtml(str) {
    return String(str == null ? '' : str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  // Shared by both the booking widget and the customer portal (initBookingWidget /
  // initCustomerPortal below) — kept at this top-level scope so both can call it.
  // onError is optional: pass a function(message) to route errors into that context's own
  // message UI (e.g. the portal's setMessage); omitted, it falls back to inline text next
  // to the button. full=true charges the full remaining balance instead of a deposit, when
  // a deposit would otherwise apply (see PaymentService::describe_next_charge on the backend).
  function startPayForBooking(bookingId, gatewayId, btn, onError, full) {
    if (!bookingId) return;
    if (btn) {
      btn.disabled = true;
      btn.textContent = i18n.paying || 'Opening checkout…';
    }
    var body = {};
    if (gatewayId) body.gateway = gatewayId;
    if (full) body.full = true;
    api('/customer/bookings/' + bookingId + '/pay', {
      method: 'POST',
      body: body,
    }).then(function (res) {
      if (res && res.checkout_url) {
        window.location.href = res.checkout_url;
        return;
      }
      throw new Error(i18n.error || 'Something went wrong. Please try again.');
    }).catch(function (err) {
      if (btn) {
        btn.disabled = false;
        btn.textContent = i18n.payNow || 'Pay now';
      }
      var message = err.message || (i18n.error || 'Something went wrong. Please try again.');
      if (onError) {
        onError(message);
      } else if (btn && btn.parentNode) {
        var errNode = btn.parentNode.querySelector('.appointdash-widget__pay-error');
        if (!errNode) {
          errNode = el('div', { className: 'appointdash-widget__error appointdash-widget__pay-error' });
          btn.parentNode.appendChild(errNode);
        }
        errNode.textContent = message;
      }
    });
  }

  // One payment modal covering both "which gateway" and "deposit or pay in full" — shown
  // whenever there's an actual decision to make. gateways.length===1 skips the gateway list
  // and shows a single confirm button instead. payment (optional) is the object /bookings and
  // /customer/bookings both return (price_amount, price_currency, next_charge_amount,
  // deposit_available — see PaymentService::describe_next_charge on the backend); when
  // payment.deposit_available is true, a checkbox lets the customer switch to paying in full.
  // Appended to document.body (not a local container) so it works from any calling context.
  // payWith (optional) overrides what a chosen gateway does, so the same modal can drive
  // a checkout that has no booking id and no deposit decision. It is
  // called as payWith(gatewayId, buttonElement).
  function openPayModal(bookingId, gateways, onError, payment, payWith, payLater) {
    gateways = gateways || [];
    var full = false;
    var pay = payWith || function (gatewayId, btn) {
      startPayForBooking(bookingId, gatewayId, btn, onError, full);
    };

    var overlay = el('div', { className: 'appointdash-modal-overlay appointdash-pay-modal-overlay is-visible' });
    var card = el('div', { className: 'appointdash-modal-card appointdash-pay-modal-card' });
    card.appendChild(el('p', {
      className: 'appointdash-modal-message',
      text: i18n.choosePaymentMethod || 'Choose how you\'d like to pay:',
    }));

    var amountLine = null;
    if (payment && payment.deposit_available) {
      amountLine = el('p', { className: 'appointdash-pay-modal__amount' });
      card.appendChild(amountLine);

      var checkboxId = 'appointdash-pay-full-' + bookingId;
      var toggle = el('label', { className: 'appointdash-pay-modal__toggle', 'for': checkboxId });
      var checkbox = document.createElement('input');
      checkbox.type = 'checkbox';
      checkbox.id = checkboxId;
      checkbox.addEventListener('change', function () {
        full = checkbox.checked;
        updateAmount();
      });
      toggle.appendChild(checkbox);
      toggle.appendChild(el('span', { text: fullToggleLabel(payment) }));
      card.appendChild(toggle);
    }

    function updateAmount() {
      if (!amountLine || !payment) return;
      amountLine.textContent = full ? fullAmountLine(payment) : depositAmountLine(payment);
    }
    updateAmount();

    if (gateways.length > 1) {
      var list = el('div', { className: 'appointdash-pay-modal__list' });
      gateways.forEach(function (gw) {
        var label = (i18n.payWithGateway || 'Pay with %s').replace('%s', gw.label || gw.id);
        list.appendChild(el('button', {
          type: 'button',
          className: 'appointdash-pay-modal__option',
          html: (gw.icon || '') + '<span>' + escapeHtml(label) + '</span>',
          onClick: function (e) {
            pay(gw.id, e.currentTarget);
          },
        }));
      });
      card.appendChild(list);
    } else {
      card.appendChild(el('button', {
        type: 'button',
        className: 'appointdash-btn appointdash-btn--primary appointdash-pay-modal__confirm',
        text: i18n.confirmAndPay || 'Confirm & pay',
        onClick: function (e) {
          pay(gateways[0] ? gateways[0].id : '', e.currentTarget);
        },
      }));
    }

    // Settling later is a way of finishing, not of backing out, so it sits with the
    // payment methods rather than beside Cancel.
    if (payLater) {
      card.appendChild(el('button', {
        type: 'button',
        className: 'appointdash-btn appointdash-btn--outline appointdash-pay-modal__later',
        text: i18n.payLater || 'Pay later',
        onClick: function (e) {
          payLater(e.currentTarget);
        },
      }));
    }

    card.appendChild(el('button', {
      type: 'button',
      className: 'appointdash-btn appointdash-btn--outline appointdash-pay-modal__cancel',
      text: i18n.cancel || 'Cancel',
      onClick: close,
    }));

    overlay.appendChild(card);
    document.body.appendChild(overlay);

    function close() {
      document.removeEventListener('keydown', onKeydown);
      if (overlay.parentNode) overlay.parentNode.removeChild(overlay);
    }
    function onKeydown(e) {
      if (e.key === 'Escape') close();
    }
    overlay.addEventListener('click', function (e) {
      if (e.target === overlay) close();
    });
    document.addEventListener('keydown', onKeydown);
  }

  // Dismiss the payment modal a button lives in, so a failure message behind it is visible.
  function closePayModal(btn) {
    var overlay = btn && btn.closest ? btn.closest('.appointdash-pay-modal-overlay') : null;
    if (overlay && overlay.parentNode) overlay.parentNode.removeChild(overlay);
  }

  // Single "Pay" button — opens the modal when there's a decision to make (more than one
  // gateway, or a deposit-vs-full choice), otherwise pays directly with no extra click.
  function renderPayAction(bookingId, gateways, className, label, onError, payment) {
    gateways = gateways || [];
    var needsModal = gateways.length > 1 || !!(payment && payment.deposit_available);
    if (needsModal) {
      return el('button', {
        type: 'button',
        className: className,
        text: label,
        onClick: function () {
          openPayModal(bookingId, gateways, onError, payment);
        },
      });
    }
    return el('button', {
      type: 'button',
      className: className,
      text: label,
      onClick: function (e) {
        startPayForBooking(bookingId, gateways[0] ? gateways[0].id : '', e.currentTarget, onError, false);
      },
    });
  }

  // Amount copy for the deposit/full toggle inside openPayModal(), built from the payment
  // object returned by both /bookings (new booking) and /customer/bookings (portal list).
  function depositAmountLine(payment) {
    var deposit = formatPrice(payment.next_charge_amount, payment.price_currency);
    var total = formatPrice(payment.price_amount, payment.price_currency);
    return deposit && total
      ? (i18n.modalDepositAmount || 'Paying deposit: %1$s (of %2$s total)').replace('%1$s', deposit).replace('%2$s', total)
      : '';
  }

  function fullAmountLine(payment) {
    var total = formatPrice(payment.price_amount, payment.price_currency);
    return total ? (i18n.modalFullAmount || 'Paying in full: %s').replace('%s', total) : '';
  }

  // Copy shown above the pay button on the widget's booking-success screen (payment
  // mandatory + deposit available) — the modal itself carries the deposit/full toggle.
  function depositChoiceCopy(payment) {
    var deposit = formatPrice(payment.next_charge_amount, payment.price_currency);
    var total = formatPrice(payment.price_amount, payment.price_currency);
    return deposit && total
      ? (i18n.depositChoiceCopy || 'A deposit of %1$s (of %2$s total) is required to confirm this booking. You can also pay the full amount now.')
        .replace('%1$s', deposit).replace('%2$s', total)
      : (i18n.paymentRequiredChoose || 'Pay now to complete your booking, or pay later from your dashboard.');
  }

  function fullToggleLabel(payment) {
    var total = formatPrice(payment.price_amount, payment.price_currency);
    return total
      ? (i18n.payInFullInstead || 'Pay in full instead (%s)').replace('%s', total)
      : (i18n.payInFull || 'Pay in full instead');
  }

  function debounce(fn, ms) {
    var timer;
    return function () {
      var args = arguments;
      clearTimeout(timer);
      timer = setTimeout(function () { fn.apply(null, args); }, ms);
    };
  }

  function formatPrice(amount, currency) {
    if (amount === null || amount === undefined || amount === '') return '';
    var num = parseFloat(amount);
    if (isNaN(num)) return '';
    try {
      return new Intl.NumberFormat(undefined, {
        style: 'currency',
        currency: currency || 'USD',
        maximumFractionDigits: 2,
      }).format(num);
    } catch (e) {
      return (currency || '') + ' ' + num.toFixed(2);
    }
  }

  function initials(name) {
    if (!name) return '?';
    var parts = name.trim().split(/\s+/);
    if (parts.length === 1) return parts[0].charAt(0).toUpperCase();
    return (parts[0].charAt(0) + parts[parts.length - 1].charAt(0)).toUpperCase();
  }

  function timezoneOptions() {
    var list = cfg.timezones || [];
    if (!list.length) {
      return [{
        value: cfg.timezone || 'UTC',
        label: cfg.timezone || 'UTC',
        offset: '',
      }];
    }
    // Support both legacy string[] and {value,label,offset}[] shapes.
    return list.map(function (item) {
      if (item && typeof item === 'object') {
        return {
          value: item.value || item.id || '',
          label: item.label || item.value || '',
          offset: item.offset || '',
        };
      }
      return {
        value: String(item),
        label: String(item),
        offset: '',
      };
    }).filter(function (item) {
      return !!item.value;
    });
  }

  function timezoneLabel(value) {
    var list = timezoneOptions();
    for (var i = 0; i < list.length; i++) {
      if (list[i].value === value) {
        return list[i].label;
      }
    }
    return value || '';
  }

  function timezoneSelect(id, selected) {
    var list = timezoneOptions();
    var values = list.map(function (item) { return item.value; });
    var current = selected || cfg.timezone || 'UTC';
    if (values.indexOf(current) === -1) {
      current = cfg.timezone || values[0] || 'UTC';
      if (values.indexOf(current) === -1) {
        current = values[0] || 'UTC';
      }
    }

    return searchableSelect(id, list, current, {
      placeholder: i18n.searchTimezone || 'Search or select timezone…',
      openLabel: i18n.openTimezoneList || 'Open timezone list',
      allowEmpty: false,
    });
  }

  function countryOptions() {
    var list = cfg.countries || [];
    if (!list.length) {
      return [];
    }
    return list;
  }

  function countryLabel(value) {
    var list = countryOptions();
    for (var i = 0; i < list.length; i++) {
      if (list[i].value === value) return list[i].label;
    }
    return value || '';
  }

  function countrySelect(id, selected, placesField) {
    var list = countryOptions().slice();
    var emptyLabel = i18n.selectCountry || 'Select country…';
    list.unshift({ value: '', label: emptyLabel });
    var current = selected ? String(selected).toUpperCase() : '';
    var values = list.map(function (item) { return item.value; });
    if (current && values.indexOf(current) === -1) {
      current = '';
    }
    var wrap = searchableSelect(id, list, current, {
      placeholder: i18n.searchCountry || 'Search or select country…',
      openLabel: i18n.openCountryList || 'Open country list',
      allowEmpty: true,
    });
    var select = wrap.querySelector('select');
    if (select && placesField) {
      select.setAttribute('data-appointdash-places-field', placesField);
    }
    return wrap;
  }

  function searchableSelect(id, list, current, opts) {
    opts = opts || {};
    var wrap = el('div', {
      className: 'appointdash-timezone-picker',
      'data-appointdash-timezone-picker': '1',
    });

    var control = el('div', { className: 'appointdash-timezone-picker__control' });
    var currentLabel = '';
    for (var i = 0; i < list.length; i++) {
      if (list[i].value === current) {
        currentLabel = list[i].label;
        break;
      }
    }
    var search = el('input', {
      type: 'text',
      id: id + '_search',
      className: 'appointdash-widget__input appointdash-timezone-picker__search',
      value: currentLabel,
      placeholder: opts.placeholder || 'Search…',
      autocomplete: 'off',
      spellcheck: 'false',
      role: 'combobox',
      'aria-autocomplete': 'list',
      'aria-controls': id + '_list',
      'aria-expanded': 'false',
      'aria-haspopup': 'listbox',
    });
    var toggle = el('button', {
      type: 'button',
      className: 'appointdash-timezone-picker__toggle',
      tabindex: '-1',
      'aria-label': opts.openLabel || 'Open list',
    });
    toggle.appendChild(el('span', {
      className: 'appointdash-timezone-picker__caret',
      'aria-hidden': 'true',
    }));
    control.appendChild(search);
    control.appendChild(toggle);

    var select = el('select', {
      id: id,
      className: 'appointdash-widget__select appointdash-timezone-picker__select',
      name: id,
      tabindex: '-1',
      'aria-hidden': 'true',
    });
    list.forEach(function (item) {
      var opt = el('option', {
        value: item.value,
        text: item.label,
        'data-label': item.label,
      });
      if (item.value === current) {
        opt.selected = true;
      }
      select.appendChild(opt);
    });

    var listEl = el('ul', {
      id: id + '_list',
      className: 'appointdash-timezone-picker__list',
      role: 'listbox',
      hidden: 'hidden',
    });

    wrap.appendChild(control);
    wrap.appendChild(select);
    wrap.appendChild(listEl);
    initTimezonePicker(wrap);
    return wrap;
  }

  function initTimezonePicker(root) {
    if (!root || root.getAttribute('data-appointdash-tz-ready') === '1') {
      return;
    }
    root.setAttribute('data-appointdash-tz-ready', '1');

    var search = root.querySelector('.appointdash-timezone-picker__search');
    var select = root.querySelector('.appointdash-timezone-picker__select');
    var listEl = root.querySelector('.appointdash-timezone-picker__list');
    var toggle = root.querySelector('.appointdash-timezone-picker__toggle');
    if (!search || !select || !listEl) {
      return;
    }

    var options = Array.prototype.slice.call(select.options).map(function (opt) {
      return {
        value: opt.value,
        label: opt.getAttribute('data-label') || opt.textContent || opt.value,
      };
    });
    var isOpen = false;

    function selectedLabel() {
      for (var i = 0; i < options.length; i++) {
        if (options[i].value === select.value) {
          return options[i].label;
        }
      }
      return timezoneLabel(select.value);
    }

    function closeList() {
      isOpen = false;
      root.classList.remove('is-open');
      listEl.hidden = true;
      listEl.innerHTML = '';
      search.setAttribute('aria-expanded', 'false');
    }

    function openList(filterText, forceAll) {
      var selected = selectedLabel();
      var q = forceAll ? '' : String(filterText || '').trim().toLowerCase();
      // If the input still shows the selected label, show the full list.
      if (q && q === String(selected).trim().toLowerCase()) {
        q = '';
      }

      listEl.innerHTML = '';
      var matches = options.filter(function (opt) {
        if (!q) return true;
        return opt.label.toLowerCase().indexOf(q) !== -1 || opt.value.toLowerCase().indexOf(q) !== -1;
      }).slice(0, 100);

      if (!matches.length) {
        listEl.appendChild(el('li', {
          className: 'appointdash-timezone-picker__empty',
          text: i18n.noResults || 'No results found.',
        }));
      } else {
        matches.forEach(function (opt) {
          listEl.appendChild(el('li', {
            className: 'appointdash-timezone-picker__option' + (opt.value === select.value ? ' is-active' : ''),
            role: 'option',
            'data-value': opt.value,
            text: opt.label,
            onMouseDown: function (e) {
              e.preventDefault();
              select.value = opt.value;
              search.value = opt.label;
              closeList();
            },
          }));
        });
      }

      isOpen = true;
      root.classList.add('is-open');
      listEl.hidden = false;
      search.setAttribute('aria-expanded', 'true');

      var active = listEl.querySelector('.appointdash-timezone-picker__option.is-active');
      if (active && active.scrollIntoView) {
        active.scrollIntoView({ block: 'nearest' });
      }
    }

    function openAndSelectText() {
      openList('', true);
      try {
        search.select();
      } catch (err) {}
    }

    search.addEventListener('focus', function () {
      openAndSelectText();
    });
    search.addEventListener('click', function () {
      openAndSelectText();
    });
    search.addEventListener('input', function () {
      openList(search.value, false);
    });
    search.addEventListener('blur', function () {
      setTimeout(function () {
        search.value = selectedLabel();
        closeList();
      }, 120);
    });
    search.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') {
        search.value = selectedLabel();
        closeList();
        search.blur();
      } else if (e.key === 'ArrowDown' && !isOpen) {
        e.preventDefault();
        openAndSelectText();
      }
    });

    if (toggle) {
      toggle.addEventListener('mousedown', function (e) {
        e.preventDefault();
        if (isOpen) {
          closeList();
        } else {
          search.focus();
          openAndSelectText();
        }
      });
    }
  }

  function fieldLabel(forId, text, required) {
    var label = el('label', { for: forId });
    label.appendChild(document.createTextNode(text));
    if (required) {
      label.appendChild(el('span', {
        className: 'appointdash-widget__required',
        text: '*',
        title: i18n.required || 'Required',
        'aria-hidden': 'true',
      }));
    }
    return label;
  }

  function todayISO() {
    var d = new Date();
    return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
  }

  function pad(n) {
    return n < 10 ? '0' + n : String(n);
  }

  function toISODate(y, m, d) {
    return y + '-' + pad(m + 1) + '-' + pad(d);
  }

  function parseISODate(iso) {
    var p = (iso || '').split('-');
    return { y: parseInt(p[0], 10), m: parseInt(p[1], 10) - 1, d: parseInt(p[2], 10) };
  }

  function monthLabel(y, m) {
    try {
      return new Date(y, m, 1).toLocaleDateString(undefined, { month: 'long', year: 'numeric' });
    } catch (e) {
      return (m + 1) + '/' + y;
    }
  }

  function weekdayLabels() {
    var labels = [];
    var base = new Date(2024, 0, 7); // Sunday
    for (var i = 0; i < 7; i++) {
      var d = new Date(base);
      d.setDate(base.getDate() + i);
      try {
        labels.push(d.toLocaleDateString(undefined, { weekday: 'short' }).slice(0, 2));
      } catch (e) {
        labels.push(['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'][i]);
      }
    }
    return labels;
  }

  function checkIcon() {
    return el('span', { className: 'appointdash-widget__item-check', 'aria-hidden': 'true' });
  }

  function initBookingWidget(container) {
    var dashboardPageUrl = container.getAttribute('data-dashboard-page-url') || '';
    var state = {
      step: 0,
      durationId: 0,
      authTab: 'register',
      config: null,
      locationId: 0,
      serviceId: 0,
      staffId: 0,
      date: '',
      slot: null,
      locations: [],
      services: [],
      staff: [],
      slots: [],
      slotsLoading: false,
      slotsRequestId: 0,
      listLoading: false,
      listRequestId: 0,
      calYear: new Date().getFullYear(),
      calMonth: new Date().getMonth(),
      error: '',
      submitting: false,
      customerNote: '',
      seats: 1,
      authDraft: {
        first_name: '',
        last_name: '',
        email: '',
        phone: '',
        timezone: '',
      },
    };

    var stepLabelMap = {
      auth: i18n.stepAccount || i18n.stepDetails || 'Account',
      location: i18n.stepLocation || 'Location',
      service: i18n.stepService || 'Service',
      staff: i18n.stepStaff || 'Staff',
      datetime: i18n.stepDateTime || 'Date & Time',
      confirm: i18n.stepConfirm || 'Confirm',
    };

    function configuredStepOrder() {
      var raw = (state.config && state.config.widget_step_order) || cfg.stepOrder || ['location', 'service', 'staff', 'datetime'];
      var allowed = { location: true, service: true, staff: true, datetime: true };
      var seen = {};
      var out = [];
      (raw || []).forEach(function (key) {
        if (key === 'pick') key = 'service';
        if (!allowed[key] || seen[key]) return;
        seen[key] = true;
        out.push(key);
      });
      ['location', 'service', 'staff', 'datetime'].forEach(function (key) {
        if (!seen[key]) out.push(key);
      });
      return out;
    }

    function allStepDefs() {
      var defs = [{ key: 'auth', label: stepLabelMap.auth }];
      configuredStepOrder().forEach(function (key) {
        defs.push({ key: key, label: stepLabelMap[key] || key });
      });
      defs.push({ key: 'confirm', label: stepLabelMap.confirm });
      return defs;
    }

    function visibleSteps() {
      var steps = allStepDefs();
      // No location picker when there are none, or only one (auto-selected).
      if (state.locations.length <= 1) {
        steps = steps.filter(function (s) { return s.key !== 'location'; });
      }
      if (state.config && state.config.is_logged_in) {
        steps = steps.filter(function (s) { return s.key !== 'auth'; });
      }
      return steps;
    }

    function currentStepKey() {
      return visibleSteps()[state.step] ? visibleSteps()[state.step].key : 'service';
    }

    function goToStepKey(key) {
      var steps = visibleSteps();
      for (var i = 0; i < steps.length; i++) {
        if (steps[i].key === key) {
          state.step = i;
          onEnterStep(key);
          return;
        }
      }
    }

    function nextStepKey(afterKey) {
      var steps = visibleSteps();
      var idx = findStepIndex(afterKey);
      if (idx >= 0 && idx + 1 < steps.length) {
        return steps[idx + 1].key;
      }
      return 'confirm';
    }

    function previousStepKey(beforeKey) {
      var steps = visibleSteps();
      var idx = findStepIndex(beforeKey);
      if (idx > 0) {
        return steps[idx - 1].key;
      }
      return steps[0] ? steps[0].key : 'service';
    }

    function firstContentStepKey() {
      var steps = visibleSteps();
      for (var i = 0; i < steps.length; i++) {
        if (steps[i].key !== 'auth') {
          return steps[i].key;
        }
      }
      return 'service';
    }

    /**
     * Enter a flow step and load whichever list it needs.
     */
    function enterFlowStep(key) {
      if (key === 'service') {
        state.services = [];
        beginListLoad();
        goToStepKey('service');
        render();
        loadServices();
        return;
      }
      if (key === 'staff') {
        state.staff = [];
        beginListLoad();
        goToStepKey('staff');
        render();
        loadStaff();
        return;
      }
      goToStepKey(key);
      render();
    }

    function advanceAfter(key) {
      enterFlowStep(nextStepKey(key));
    }

    function onEnterStep(key) {
      if ('confirm' !== key) {
        return;
      }
    }

    function findStepIndex(key) {
      var steps = visibleSteps();
      for (var i = 0; i < steps.length; i++) {
        if (steps[i].key === key) return i;
      }
      return -1;
    }

    function hasSummary() {
      return !!(state.locationId || state.serviceId || state.staffId || state.date || state.slot);
    }

    function getLocation() {
      return state.locations.find(function (l) { return l.id === state.locationId; });
    }

    function getService() {
      return state.services.find(function (s) { return s.id === state.serviceId; });
    }

    function getStaff() {
      return state.staff.find(function (m) { return m.id === state.staffId; });
    }

    function render() {
      container.innerHTML = '';
      var card = el('div', { className: 'appointdash-widget__card' });

      if (state.error) {
        card.appendChild(el('div', { className: 'appointdash-widget__error', role: 'alert', text: state.error }));
      }

      card.appendChild(renderProgress());

      var layout = el('div', {
        className: 'appointdash-widget__layout' + (hasSummary() && currentStepKey() !== 'confirm' ? ' has-summary' : ''),
      });

      var main = el('div', { className: 'appointdash-widget__main appointdash-widget__body' });
      switch (currentStepKey()) {
        case 'location': renderLocation(main); break;
        case 'service': renderService(main); break;
        case 'staff': renderStaff(main); break;
        case 'datetime': renderDateTime(main); break;
        case 'auth': renderAuth(main); break;
        case 'confirm': renderConfirm(main); break;
      }
      layout.appendChild(main);

      if (hasSummary() && currentStepKey() !== 'confirm') {
        layout.appendChild(renderSummaryPanel());
      }

      card.appendChild(layout);
      container.appendChild(card);
    }

    function renderProgress() {
      var steps = visibleSteps();
      var nav = el('nav', {
        className: 'appointdash-widget__steps',
        role: 'list',
        'aria-label': i18n.bookingSteps || 'Booking steps',
      });

      steps.forEach(function (step, i) {
        var isActive = i === state.step;
        var isDone = i < state.step;
        var canClick = isDone;
        var cls = 'appointdash-widget__step';
        if (isActive) cls += ' is-active';
        if (isDone) cls += ' is-done';
        if (canClick) cls += ' is-clickable';

        var indexContent = isDone ? '✓' : String(i + 1);
        var btn = el('button', {
          className: cls,
          type: 'button',
          role: 'listitem',
          'aria-current': isActive ? 'step' : null,
          disabled: !canClick && !isActive,
          onClick: canClick ? function () {
            state.step = i;
            state.error = '';
            render();
          } : undefined,
        }, [
          el('span', { className: 'appointdash-widget__step-index', text: indexContent }),
          el('span', { className: 'appointdash-widget__step-label', text: step.label }),
          el('span', { className: 'appointdash-widget__step-track', 'aria-hidden': 'true' }),
        ]);
        nav.appendChild(btn);
      });

      return nav;
    }

    function renderSummaryPanel() {
      var panel = el('aside', { className: 'appointdash-widget__summary-panel', 'aria-label': i18n.yourSelection || 'Your selection' });
      panel.appendChild(el('div', { className: 'appointdash-widget__summary-panel-title', text: i18n.yourSelection || 'Your selection' }));

      var rows = [];
      var loc = getLocation();
      var svc = getService();
      var stf = getStaff();

      if (state.locations.length && loc) {
        rows.push([i18n.location || 'Location', loc.name]);
      }
      if (svc) rows.push([i18n.service || 'Service', svc.name]);
      if (stf) rows.push([i18n.staff || 'Staff', stf.display_name]);
      if (state.date) rows.push([i18n.date || 'Date', state.date]);
      if (state.slot) rows.push([i18n.time || 'Time', state.slot.time]);

      if (!rows.length) {
        panel.appendChild(el('div', { className: 'appointdash-widget__summary-empty', text: i18n.selectionEmpty || 'Nothing selected yet' }));
      } else {
        rows.forEach(function (row) {
          panel.appendChild(el('div', { className: 'appointdash-widget__summary-row' }, [
            el('span', { className: 'appointdash-widget__summary-label', text: row[0] }),
            el('span', { className: 'appointdash-widget__summary-value', text: row[1] }),
          ]));
        });
      }

      return panel;
    }

    function actions(buttons) {
      var row = el('div', { className: 'appointdash-widget__actions' });
      buttons.filter(Boolean).forEach(function (btn) {
        var isLoading = !!btn.loading;
        var className = 'appointdash-btn ' + (btn.primary ? 'appointdash-btn--primary' : 'appointdash-btn--outline');
        if (isLoading) {
          className += ' appointdash-btn--loading';
        }
        var attrs = {
          className: className,
          type: 'button',
          disabled: btn.disabled || isLoading || false,
          'aria-busy': isLoading ? 'true' : 'false',
          onClick: function (e) {
            if (btn.disabled || isLoading) {
              e.preventDefault();
              return;
            }
            if (btn.action) btn.action(e);
          },
        };
        if (isLoading) {
          attrs.html = '<span class="appointdash-btn__spinner" aria-hidden="true"></span><span>' +
            (btn.loadingLabel || i18n.submitting || i18n.loading || 'Please wait…') +
            '</span>';
        } else {
          attrs.text = btn.label;
        }
        row.appendChild(el('button', attrs));
      });
      return row;
    }

    function backAction(targetKey) {
      return {
        label: i18n.back || 'Back',
        action: function () {
          goToStepKey(targetKey);
          state.error = '';
          render();
        },
      };
    }

    function renderInlineLoader(container, message) {
      container.innerHTML = '';
      container.setAttribute('aria-busy', 'true');
      container.appendChild(el('div', { className: 'appointdash-widget__inline-loader' }, [
        el('div', { className: 'appointdash-widget__spinner', 'aria-hidden': 'true' }),
        el('p', { text: message || i18n.loading || 'Loading…' }),
      ]));
    }

    function beginListLoad() {
      state.listLoading = true;
      state.listRequestId += 1;
      return state.listRequestId;
    }

    function finishListLoad(requestId) {
      if (requestId !== state.listRequestId) {
        return false;
      }
      state.listLoading = false;
      return true;
    }

    /* ── Location ─────────────────────────────────────────── */

    function renderLocation(card) {
      card.appendChild(el('h2', { className: 'appointdash-widget__title', text: i18n.selectLocation || 'Select a location' }));
      card.appendChild(el('p', { className: 'appointdash-widget__subtitle', text: i18n.selectLocationHint || 'Choose where you would like to book.' }));

      var list = el('div', { className: 'appointdash-widget__list' });
      state.locations.forEach(function (loc) {
        var isSelected = state.locationId === loc.id;
        var meta = [loc.city, loc.state].filter(Boolean).join(', ');
        list.appendChild(el('button', {
          className: 'appointdash-widget__item' + (isSelected ? ' is-selected' : ''),
          type: 'button',
          onClick: function () {
            state.locationId = loc.id;
            state.serviceId = 0;
            state.staffId = 0;
            state.date = '';
            state.slot = null;
            state.slots = [];
            state.error = '';
            advanceAfter('location');
          },
        }, [
          el('div', { className: 'appointdash-widget__item-body' }, [
            el('div', { className: 'appointdash-widget__item-name', text: loc.name }),
            meta ? el('div', { className: 'appointdash-widget__item-meta', text: meta }) : null,
          ]),
          checkIcon(),
        ]));
      });
      card.appendChild(list);

      if (state.locations.length === 1 && state.locationId) {
        card.appendChild(actions([{
          label: i18n.next || 'Next',
          primary: true,
          action: function () {
            state.error = '';
            advanceAfter('location');
          },
        }]));
      }
    }

    /* ── Service step ─────────────────────────────────────── */

    function renderService(card) {
      card.appendChild(el('h2', {
        className: 'appointdash-widget__title',
        text: i18n.selectService || 'Select a service',
      }));
      card.appendChild(el('p', {
        className: 'appointdash-widget__subtitle',
        text: i18n.selectServiceHint || 'Pick the service you need.',
      }));

      var searchWrap = el('div', { className: 'appointdash-widget__search-wrap' });
      var search = el('input', {
        className: 'appointdash-widget__search',
        type: 'search',
        placeholder: i18n.search || 'Search…',
        'aria-label': i18n.search || 'Search',
        disabled: state.listLoading,
      });
      search.addEventListener('input', debounce(function () {
        loadServices(search.value);
      }, 300));
      searchWrap.appendChild(search);
      card.appendChild(searchWrap);
      var list = el('div', { className: 'appointdash-widget__list', id: 'appointdash-service-list' });
      card.appendChild(list);

      if (state.listLoading) {
        renderInlineLoader(list, i18n.loadingServices || i18n.loading || 'Loading services…');
      } else {
        renderServiceList(list);
      }

      var backBtns = [];
      var backKey = previousStepKey('service');
      if (backKey && backKey !== 'service') {
        backBtns.push(backAction(backKey));
      }
      card.appendChild(actions(backBtns));
    }

    function renderServiceList(list) {
      list.innerHTML = '';
      list.removeAttribute('aria-busy');
      var groups = state.services.map(function (s) {
        return { cat: null, items: [s] };
      });

      groups.forEach(function (group) {
        group.items.forEach(function (s) {
          var isSelected = state.serviceId === s.id;
          var price = formatPrice(s.price_amount, s.price_currency);
          var minutes = s.duration_minutes;
          var meta = (minutes || 0) + ' ' + (i18n.min || 'min');
          var children = [];
          if (s.photo_url) {
            children.push(el('img', { className: 'appointdash-widget__item-photo', src: s.photo_url, alt: '' }));
          } else {
            children.push(el('span', { className: 'appointdash-widget__item-avatar', text: initials(s.name) }));
          }
          var bodyRows = [
            el('div', { className: 'appointdash-widget__item-name', text: s.name }),
            el('div', { className: 'appointdash-widget__item-meta', text: meta }),
          ];
          children.push(el('div', { className: 'appointdash-widget__item-body' }, bodyRows));
          if (price) {
            children.push(el('div', { className: 'appointdash-widget__item-price', text: price }));
          }
          children.push(checkIcon());

          list.appendChild(el('button', {
            className: 'appointdash-widget__item appointdash-widget__item--appear' + (isSelected ? ' is-selected' : ''),
            type: 'button',
            onClick: function () {
              state.serviceId = s.id;
              state.customFields = {};
              state.error = '';
              state.date = '';
              state.slot = null;
              state.slots = [];
              advanceAfter('service');
            },
          }, children));
        });
      });

      if (!state.services.length) {
        list.appendChild(el('div', { className: 'appointdash-widget__empty' }, [
          el('div', { className: 'appointdash-widget__empty-icon', text: '—' }),
          el('p', { text: i18n.noResults || 'No results found.' }),
        ]));
      }
    }

    function renderStaffList(list) {
      list.innerHTML = '';
      list.removeAttribute('aria-busy');
      state.staff.forEach(function (m) {
        var isSelected = state.staffId === m.id;
        var children = [];
        if (m.photo_url) {
          children.push(el('img', { className: 'appointdash-widget__item-photo', src: m.photo_url, alt: '' }));
        } else {
          children.push(el('span', { className: 'appointdash-widget__item-avatar', text: initials(m.display_name) }));
        }
        children.push(el('div', { className: 'appointdash-widget__item-body' }, [
          el('div', { className: 'appointdash-widget__item-name', text: m.display_name }),
          m.bio ? el('div', { className: 'appointdash-widget__item-meta', text: String(m.bio).slice(0, 80) }) : null,
        ]));
        children.push(checkIcon());

        list.appendChild(el('button', {
          className: 'appointdash-widget__item appointdash-widget__item--appear' + (isSelected ? ' is-selected' : ''),
          type: 'button',
          onClick: function () {
            state.staffId = m.id;
            state.error = '';
            state.date = '';
            state.slot = null;
            state.slots = [];
            advanceAfter('staff');
          },
        }, children));
      });

      if (!state.staff.length) {
        list.appendChild(el('div', { className: 'appointdash-widget__empty' }, [
          el('div', { className: 'appointdash-widget__empty-icon', text: '—' }),
          el('p', { text: i18n.noResults || 'No results found.' }),
        ]));
      }
    }

    /* ── Staff step ───────────────────────────────────────── */

    function renderStaff(card) {
      card.appendChild(el('h2', { className: 'appointdash-widget__title', text: i18n.selectStaff || 'Select a staff member' }));
      card.appendChild(el('p', { className: 'appointdash-widget__subtitle', text: i18n.selectStaffHint || 'Choose who you would like to see.' }));

      var searchWrap = el('div', { className: 'appointdash-widget__search-wrap' });
      var search = el('input', {
        className: 'appointdash-widget__search',
        type: 'search',
        placeholder: i18n.search || 'Search…',
        'aria-label': i18n.search || 'Search',
        disabled: state.listLoading,
      });
      search.addEventListener('input', debounce(function () {
        loadStaff(search.value);
      }, 300));
      searchWrap.appendChild(search);
      card.appendChild(searchWrap);

      var list = el('div', { className: 'appointdash-widget__list', id: 'appointdash-staff-list' });
      if (state.listLoading) {
        renderInlineLoader(list, i18n.loadingStaff || i18n.loading || 'Loading staff…');
      } else {
        renderStaffList(list);
      }

      card.appendChild(list);
      card.appendChild(actions([backAction(previousStepKey('staff'))]));
    }

    /* ── Date & Time ──────────────────────────────────────── */

    function renderDateTime(card) {
      card.appendChild(el('h2', { className: 'appointdash-widget__title', text: i18n.selectDateTime || i18n.selectDate || 'Select date & time' }));
      card.appendChild(el('p', { className: 'appointdash-widget__subtitle', text: i18n.selectDateTimeHint || 'Pick a day, then choose an available time.' }));


      var grid = el('div', { className: 'appointdash-widget__datetime' });
      grid.appendChild(buildCalendar());
      grid.appendChild(buildSlotsPanel());
      card.appendChild(grid);

      card.appendChild(actions([
        backAction(previousStepKey('datetime')),
        {
          label: i18n.next || 'Next',
          primary: true,
          disabled: !state.slot,
          action: function () {
            state.error = '';
            goToStepKey('confirm');
            render();
          },
        },
      ]));

      if (state.date && state.slotsLoading) {
        loadSlots();
      }
    }


    function buildCalendar() {
      var wrap = el('div', { className: 'appointdash-widget__calendar' });
      var header = el('div', { className: 'appointdash-widget__cal-header' });
      header.appendChild(el('h3', { className: 'appointdash-widget__cal-month', text: monthLabel(state.calYear, state.calMonth) }));

      var nav = el('div', { className: 'appointdash-widget__cal-nav' });
      var today = new Date();
      var canPrev = state.calYear > today.getFullYear() ||
        (state.calYear === today.getFullYear() && state.calMonth > today.getMonth());

      nav.appendChild(el('button', {
        className: 'appointdash-widget__cal-nav-btn',
        type: 'button',
        'aria-label': i18n.prevMonth || 'Previous month',
        disabled: !canPrev,
        text: '‹',
        onClick: function () {
          if (state.calMonth === 0) {
            state.calMonth = 11;
            state.calYear -= 1;
          } else {
            state.calMonth -= 1;
          }
          render();
        },
      }));
      nav.appendChild(el('button', {
        className: 'appointdash-widget__cal-nav-btn',
        type: 'button',
        'aria-label': i18n.nextMonth || 'Next month',
        text: '›',
        onClick: function () {
          if (state.calMonth === 11) {
            state.calMonth = 0;
            state.calYear += 1;
          } else {
            state.calMonth += 1;
          }
          render();
        },
      }));
      header.appendChild(nav);
      wrap.appendChild(header);

      var weekdays = el('div', { className: 'appointdash-widget__cal-weekdays' });
      weekdayLabels().forEach(function (label) {
        weekdays.appendChild(el('div', { className: 'appointdash-widget__cal-weekday', text: label }));
      });
      wrap.appendChild(weekdays);

      var daysGrid = el('div', { className: 'appointdash-widget__cal-grid', role: 'grid' });
      var first = new Date(state.calYear, state.calMonth, 1);
      var startDow = first.getDay();
      var daysInMonth = new Date(state.calYear, state.calMonth + 1, 0).getDate();
      var todayStr = todayISO();

      for (var i = 0; i < startDow; i++) {
        daysGrid.appendChild(el('button', {
          className: 'appointdash-widget__cal-day is-empty',
          type: 'button',
          disabled: true,
          tabIndex: '-1',
          text: '',
        }));
      }

      for (var day = 1; day <= daysInMonth; day++) {
        var iso = toISODate(state.calYear, state.calMonth, day);
        var isPast = iso < todayStr;
        var isSelected = state.date === iso;
        var isToday = iso === todayStr;
        var cls = 'appointdash-widget__cal-day';
        if (isSelected) cls += ' is-selected';
        if (isToday) cls += ' is-today';

        daysGrid.appendChild(el('button', {
          className: cls,
          type: 'button',
          text: String(day),
          disabled: isPast,
          'aria-pressed': isSelected ? 'true' : 'false',
          'aria-label': iso,
          onClick: (function (dateIso) {
            return function () {
              if (state.date === dateIso) {
                return;
              }
              state.date = dateIso;
              state.slot = null;
              state.slots = [];
              state.slotsLoading = true;
              state.error = '';
              render();
            };
          })(iso),
        }));
      }

      wrap.appendChild(daysGrid);
      return wrap;
    }

    function buildSlotsPanel() {
      var panel = el('div', { className: 'appointdash-widget__slots-panel' });
      panel.appendChild(el('div', {
        className: 'appointdash-widget__section-label',
        text: state.date
          ? (i18n.selectTime || 'Select a time')
          : (i18n.pickDateFirst || 'Pick a date first'),
      }));

      var slotsEl = el('div', { className: 'appointdash-widget__slots', id: 'appointdash-slots' });
      panel.appendChild(slotsEl);
      renderSlots(slotsEl);
      return panel;
    }

    function renderSlots(slotsContainer) {
      slotsContainer.innerHTML = '';

      if (!state.date) {
        slotsContainer.removeAttribute('aria-busy');
        slotsContainer.appendChild(el('div', {
          className: 'appointdash-widget__empty',
          text: i18n.pickDateFirst || 'Pick a date to see available times.',
        }));
        return;
      }

      if (state.slotsLoading) {
        renderInlineLoader(slotsContainer, i18n.loadingTimes || i18n.loading || 'Finding available times…');
        return;
      }

      slotsContainer.removeAttribute('aria-busy');

      if (!state.slots.length) {
        slotsContainer.appendChild(el('div', { className: 'appointdash-widget__empty' }, [
          el('div', { className: 'appointdash-widget__empty-icon', text: '—' }),
          el('p', { text: i18n.noSlots || 'No available times for this date.' }),
        ]));
        return;
      }

      state.slots.forEach(function (slot, index) {
        var selected = state.slot && state.slot.starts_at_utc === slot.starts_at_utc;
        var btn = el('button', {
          className: 'appointdash-widget__slot appointdash-widget__slot--appear' + (selected ? ' is-selected' : '') + (slot.is_group ? ' appointdash-widget__slot--group' : ''),
          type: 'button',
          'aria-pressed': selected ? 'true' : 'false',
          style: 'animation-delay:' + Math.min(index, 10) * 28 + 'ms',
          onClick: function () {
            state.slot = slot;
            state.error = '';
            render();
          },
        }, [el('span', { className: 'appointdash-widget__slot-time', text: slot.time })]);

        // Group sessions advertise how many places are still open.
        if (slot.is_group) {
          btn.appendChild(el('span', {
            className: 'appointdash-widget__slot-seats',
            text: slot.seats_left === 1
              ? (i18n.lastPlace || 'Last place')
              : (i18n.placesLeft || '%d left').replace('%d', slot.seats_left),
          }));
        }

        slotsContainer.appendChild(btn);
      });
    }

    /* ── Auth ─────────────────────────────────────────────── */

    function continueAfterAuth() {
      state.config.is_logged_in = true;
      state.submitting = false;
      state.error = '';

      applyCustomerTimezone().then(function () {
        if (state.locations.length === 1) {
          state.locationId = state.locations[0].id;
        }
        enterFlowStep(firstContentStepKey());
      });
    }

    /**
     * Use the timezone saved on the customer profile (registration / profile edit)
     * so slot labels match what the customer expects — Bookly-style client TZ.
     */
    function applyCustomerTimezone() {
      return api('/customer/profile').then(function (profile) {
        if (profile && profile.timezone) {
          cfg.timezone = profile.timezone;
        }
        return profile;
      }).catch(function () {
        return null;
      });
    }

    function renderAuth(card) {
      card.appendChild(el('h2', { className: 'appointdash-widget__title', text: i18n.loginRequired || 'Sign in to book' }));
      card.appendChild(el('p', {
        className: 'appointdash-widget__subtitle',
        text: i18n.authHint || 'Create an account or log in before selecting your appointment.',
      }));

      var tabs = el('div', { className: 'appointdash-widget__tabs', role: 'tablist' });
      ['register', 'login'].forEach(function (tab) {
        tabs.appendChild(el('button', {
          className: 'appointdash-widget__tab' + (state.authTab === tab ? ' is-active' : ''),
          type: 'button',
          role: 'tab',
          'aria-selected': state.authTab === tab ? 'true' : 'false',
          text: tab === 'register' ? (i18n.register || 'Register') : (i18n.login || 'Log in'),
          onClick: function () {
            state.authTab = tab;
            state.error = '';
            render();
          },
        }));
      });
      card.appendChild(tabs);

      if (state.authTab === 'register') {
        var draft = state.authDraft || {};
        var form = el('div', {});
        var nameRow = el('div', { className: 'appointdash-widget__form-row' });
        ['firstName', 'lastName'].forEach(function (field) {
          var key = field === 'firstName' ? 'first_name' : 'last_name';
          var group = el('div', { className: 'appointdash-widget__form-group' });
          group.appendChild(fieldLabel('appointdash-' + key, i18n[field] || field, true));
          group.appendChild(el('input', {
            type: 'text',
            id: 'appointdash-' + key,
            autocomplete: field === 'firstName' ? 'given-name' : 'family-name',
            required: 'required',
            value: draft[key] || '',
          }));
          nameRow.appendChild(group);
        });
        form.appendChild(nameRow);

        var phoneGroup = el('div', { className: 'appointdash-widget__form-group' });
        phoneGroup.appendChild(fieldLabel('appointdash-phone', i18n.phone || 'Phone', true));
        phoneGroup.appendChild(el('input', {
          type: 'tel',
          id: 'appointdash-phone',
          autocomplete: 'tel',
          required: 'required',
          value: draft.phone || '',
        }));
        form.appendChild(phoneGroup);

        ['email', 'password'].forEach(function (field) {
          var group = el('div', { className: 'appointdash-widget__form-group' });
          group.appendChild(fieldLabel('appointdash-' + field, i18n[field] || field, true));
          group.appendChild(el('input', {
            type: field === 'password' ? 'password' : 'email',
            id: 'appointdash-' + field,
            autocomplete: field === 'password' ? 'new-password' : 'email',
            required: 'required',
            value: field === 'email' ? (draft.email || '') : '',
          }));
          form.appendChild(group);
        });

        var confirmGroup = el('div', { className: 'appointdash-widget__form-group' });
        confirmGroup.appendChild(fieldLabel(
          'appointdash-password_confirm',
          i18n.confirmPassword || 'Confirm password',
          true
        ));
        confirmGroup.appendChild(el('input', {
          type: 'password',
          id: 'appointdash-password_confirm',
          autocomplete: 'new-password',
          required: 'required',
        }));
        form.appendChild(confirmGroup);

        var tzGroup = el('div', { className: 'appointdash-widget__form-group' });
        tzGroup.appendChild(fieldLabel('appointdash-timezone', i18n.timezone || 'Timezone', true));
        tzGroup.appendChild(timezoneSelect('appointdash-timezone', draft.timezone || cfg.timezone));
        tzGroup.appendChild(el('p', {
          className: 'appointdash-widget__help',
          text: i18n.timezoneDefaultHint || 'Pre-selected from the business default timezone. Change it if you are in a different region.',
        }));
        form.appendChild(tzGroup);
        appendHoneypot(form);
        card.appendChild(form);

        card.appendChild(actions([
          {
            label: i18n.register || 'Register',
            primary: true,
            disabled: state.submitting,
            action: function () {
              state.error = '';
              var password = document.getElementById('appointdash-password').value;
              var confirm = document.getElementById('appointdash-password_confirm').value;
              var selectedTz = document.getElementById('appointdash-timezone').value || cfg.timezone;
              state.authDraft = {
                first_name: document.getElementById('appointdash-first_name').value,
                last_name: document.getElementById('appointdash-last_name').value,
                email: document.getElementById('appointdash-email').value,
                phone: document.getElementById('appointdash-phone').value,
                timezone: selectedTz,
              };
              if (password !== confirm) {
                state.error = i18n.passwordMismatch || 'Passwords do not match.';
                render();
                return;
              }
              state.submitting = true;
              api('/customers/register', {
                method: 'POST',
                body: withSpam({
                  first_name: state.authDraft.first_name,
                  last_name: state.authDraft.last_name,
                  email: state.authDraft.email,
                  phone: state.authDraft.phone,
                  password: password,
                  password_confirm: confirm,
                  timezone: selectedTz,
                }),
              }).then(function (data) {
                if (data && data.nonce) cfg.nonce = data.nonce;
                if (selectedTz) cfg.timezone = selectedTz;
                state.authDraft = { first_name: '', last_name: '', email: '', phone: '', timezone: '' };
                continueAfterAuth();
              }).catch(function (err) {
                state.submitting = false;
                state.error = err.message;
                render();
              });
            },
          },
        ]));
      } else {
        var loginForm = el('div', {});
        ['email', 'password'].forEach(function (field) {
          var group = el('div', { className: 'appointdash-widget__form-group' });
          group.appendChild(fieldLabel('appointdash-login-' + field, i18n[field] || field, true));
          group.appendChild(el('input', {
            type: field === 'password' ? 'password' : 'email',
            id: 'appointdash-login-' + field,
            autocomplete: field === 'password' ? 'current-password' : 'email',
            required: 'required',
          }));
          loginForm.appendChild(group);
        });
        if (cfg.lostPasswordUrl) {
          loginForm.appendChild(el('p', { className: 'appointdash-widget__auth-link' }, [
            el('a', {
              href: cfg.lostPasswordUrl,
              text: i18n.forgotPassword || 'Forgot password?',
            }),
          ]));
        }
        appendHoneypot(loginForm);
        card.appendChild(loginForm);
        card.appendChild(el('p', {
          className: 'appointdash-widget__subtitle',
          text: i18n.loginRedirectHint || 'Enter your email and password to continue.',
        }));
        card.appendChild(actions([
          {
            label: i18n.login || 'Log in',
            primary: true,
            disabled: state.submitting,
            action: function () {
              state.error = '';
              state.submitting = true;
              api('/customers/login', {
                method: 'POST',
                body: withSpam({
                  email: document.getElementById('appointdash-login-email').value,
                  password: document.getElementById('appointdash-login-password').value,
                }),
              }).then(function (data) {
                if (data && data.nonce) cfg.nonce = data.nonce;
                continueAfterAuth();
              }).catch(function (err) {
                state.submitting = false;
                state.error = err.message;
                render();
              });
            },
          },
        ]));
      }
    }

    /* ── Confirm ──────────────────────────────────────────── */


    /* ── Confirm step helpers ─────────────────────────────────── */

    function selectedServiceObject() {
      var list = state.services || [];
      for (var i = 0; i < list.length; i++) {
        if (String(list[i].id) === String(state.serviceId)) return list[i];
      }
      return null;
    }



    function maxSeats() {
      var service = selectedServiceObject();
      if (!service || !service.is_group) return 1;
      return Math.max(1, parseInt(service.max_per_booking, 10) || 1);
    }

    function seatsWanted() {
      return Math.max(1, Math.min(maxSeats(), parseInt(state.seats, 10) || 1));
    }


    function chosenDuration() {
      return null;
    }

    // What one place costs. A chosen length, when one is offered, replaces the service price.
    function unitPrice() {
      var option = chosenDuration();

      if (option && option.price_amount != null) return parseFloat(option.price_amount);

      var service = selectedServiceObject();
      return service && service.price_amount != null ? parseFloat(service.price_amount) : 0;
    }

    function bookingTotal() {
      var total = unitPrice() * seatsWanted();
      return total;
    }



    function bookingBody() {
      var body = withSpam({
        service_id: state.serviceId,
        staff_id: state.staffId,
        location_id: state.locationId,
        starts_at_utc: state.slot.starts_at_utc,
        timezone: cfg.timezone,
        customer_note: state.customerNote,
      });
      if (maxSeats() > 1) {
        body.seats = seatsWanted();
      }
      if (state.durationId) {
        body.duration_id = state.durationId;
      }
      return body;
    }

    function resetSelection() {
      state.durationId = 0;
      state.slot = null;
      state.date = '';
      state.slots = [];
      state.seats = 1;
      state.customerNote = '';
    }









    /**
     * Places picker for a group session. Capped by both what the service allows per
     * booking and what is actually left in the slot, so the stepper can never offer
     * more places than exist.
     */
    function renderSeats(card) {
      var limit = maxSeats();
      if (limit < 2) return;

      var available = state.slot && state.slot.seats_left ? parseInt(state.slot.seats_left, 10) : limit;
      var cap = Math.max(1, Math.min(limit, available));
      var seats = Math.max(1, Math.min(cap, seatsWanted()));

      if (seats !== state.seats) {
        state.seats = seats;
      }

      var box = el('div', { className: 'appointdash-widget__seats' });
      box.appendChild(el('h3', { className: 'appointdash-widget__seats-title', text: i18n.seatsTitle || 'How many places?' }));
      box.appendChild(el('p', {
        className: 'appointdash-widget__help',
        text: (i18n.seatsHint || 'You can book up to %d places in this session.').replace('%d', String(cap)),
      }));

      var stepper = el('div', { className: 'appointdash-widget__stepper' }, [
        el('button', {
          type: 'button',
          className: 'appointdash-widget__stepper-btn',
          disabled: state.submitting || seats <= 1,
          'aria-label': i18n.seatsDecrease || 'Fewer places',
          text: '\u2212',
          onClick: function () {
            if (state.submitting || seats <= 1) return;
            state.seats = seats - 1;
            render();
          },
        }),
        el('span', { className: 'appointdash-widget__stepper-value', 'aria-live': 'polite', text: String(seats) }),
        el('button', {
          type: 'button',
          className: 'appointdash-widget__stepper-btn',
          disabled: state.submitting || seats >= cap,
          'aria-label': i18n.seatsIncrease || 'More places',
          text: '+',
          onClick: function () {
            if (state.submitting || seats >= cap) return;
            state.seats = seats + 1;
            render();
          },
        }),
      ]);

      box.appendChild(stepper);
      card.appendChild(box);
    }











    function renderConfirm(card) {
      card.appendChild(el('h2', { className: 'appointdash-widget__title', text: i18n.confirm || 'Confirm Booking' }));
      card.appendChild(el('p', {
        className: 'appointdash-widget__subtitle',
        text: i18n.confirmHint || 'Review your details, then submit your booking request.',
      }));

      var location = getLocation();
      var service = getService();
      var staffMember = getStaff();

      var summary = el('div', { className: 'appointdash-widget__summary' });
      var summaryRows = [];
      if (location) summaryRows.push([i18n.location || 'Location', location.name]);
      summaryRows.push(
        [i18n.service || 'Service', service ? service.name : ''],
        [i18n.staff || 'Staff', staffMember ? staffMember.display_name : ''],
        [i18n.date || 'Date', state.date],
        [i18n.time || 'Time', state.slot ? state.slot.time : '']
      );
      var chosenLength = chosenDuration();
      if (chosenLength) {
        summaryRows.push([i18n.duration || 'Duration', chosenLength.label]);
      }
      if (service && unitPrice() > 0) {
        var price = formatPrice(unitPrice(), service.price_currency);
        if (price) summaryRows.push([i18n.price || 'Price', price]);
      }
      if (maxSeats() > 1) {
        summaryRows.push([i18n.places || 'Places', String(seatsWanted())]);
      }

      var showTotal = seatsWanted() > 1;
      if (showTotal) {
        var totalLabel = formatPrice(bookingTotal(), service ? service.price_currency : '');
        if (totalLabel) summaryRows.push([i18n.total || 'Total', totalLabel]);
      }
      summaryRows.forEach(function (row) {
        summary.appendChild(el('div', { className: 'appointdash-widget__summary-row' }, [
          el('span', { className: 'appointdash-widget__summary-label', text: row[0] }),
          el('span', { className: 'appointdash-widget__summary-value', text: row[1] }),
        ]));
      });
      card.appendChild(summary);

      renderSeats(card);
      var noteGroup = el('div', { className: 'appointdash-widget__form-group' });
      noteGroup.appendChild(el('label', { for: 'appointdash-note', text: i18n.note || 'Notes (optional)' }));
      var noteInput = el('textarea', {
        rows: '3',
        id: 'appointdash-note',
        placeholder: i18n.notePlaceholder || 'Anything we should know?',
        disabled: state.submitting,
        value: state.customerNote || '',
      });
      noteInput.addEventListener('input', function () {
        state.customerNote = noteInput.value;
      });
      noteGroup.appendChild(noteInput);
      card.appendChild(noteGroup);

      var backKey = 'datetime';
      var isAuto = state.config && state.config.booking_approval_mode === 'auto';
      var servicePrice = unitPrice();
      var needsPay = !!cfg.paymentRequired && servicePrice > 0.01;
      if (needsPay) {
        card.appendChild(el('p', {
          className: 'appointdash-widget__help',
          text: i18n.paymentRequiredHint || 'You can pay now on the next step, or pay later from your dashboard.',
        }));
      }
      var confirmLabel = isAuto
        ? (i18n.confirmBooking || i18n.confirm || 'Confirm booking')
        : (i18n.requestBooking || i18n.confirm || 'Request booking');
      var back = backAction(backKey);
      back.disabled = state.submitting;

      var confirmActions = [back];

      confirmActions.push(
        {
          label: confirmLabel,
          primary: true,
          disabled: state.submitting,
          loading: state.submitting,
          loadingLabel: i18n.submitting || 'Submitting…',
          action: function () {
            if (state.submitting) return;
            state.error = '';
            state.customerNote = noteInput.value;

            var body = bookingBody();

            state.submitting = true;
            render();
            api('/bookings', {
              method: 'POST',
              body: body,
            }).then(function (data) {
              state.submitting = false;
              state.customerNote = '';
              showSuccess(data && data.status === 'confirmed', data);
            }).catch(function (err) {
              state.submitting = false;
              state.error = err.message;
              render();
            });
          },
        }
      );

      card.appendChild(actions(confirmActions));
    }

    function showSuccess(confirmed, data) {
      var isConfirmed = !!confirmed || (state.config && state.config.booking_approval_mode === 'auto');
      fireConversionTracking({
        booking_id: data && data.booking_id ? data.booking_id : '',
        value: data && data.payment && data.payment.amount != null ? data.payment.amount : '',
        currency: data && data.payment && data.payment.currency ? data.payment.currency : '',
        status: isConfirmed ? 'confirmed' : 'pending',
      });
      container.innerHTML = '';
      var success = el('div', { className: 'appointdash-widget__card appointdash-widget__success' });
      success.appendChild(el('div', { className: 'appointdash-widget__success-icon', text: '✓' }));
      success.appendChild(el('h2', {
        text: isConfirmed
          ? (i18n.bookingConfirmedTitle || 'Booking confirmed')
          : (i18n.bookingSuccessTitle || 'Booking requested'),
      }));
      success.appendChild(el('p', {
        className: 'appointdash-widget__success-copy',
        text: isConfirmed
          ? (i18n.bookingConfirmed || 'Your booking has been confirmed.')
          : (i18n.bookingSuccess || 'Your booking request has been submitted and is pending approval.'),
      }));
      if (data && data.warnings && data.warnings.length) {
        success.appendChild(el('p', {
          className: 'appointdash-widget__success-copy appointdash-widget__success-copy--warn',
          text: data.warnings.join(' '),
        }));
      }
      success.appendChild(el('p', {
        className: 'appointdash-widget__success-copy',
        text: isConfirmed
          ? (i18n.bookingConfirmedNext || 'A confirmation email is on its way.')
          : (i18n.bookingSuccessNext || 'You will receive an email once it is reviewed.'),
      }));
      success.appendChild(el('span', {
        className: 'appointdash-widget__success-badge' + (isConfirmed ? ' appointdash-widget__success-badge--confirmed' : ''),
        text: isConfirmed
          ? (i18n.confirmedBadge || 'Confirmed')
          : (i18n.pendingApproval || 'Pending approval'),
      }));

      var actions = el('div', { className: 'appointdash-widget__success-actions' });
      var payment = data && data.payment ? data.payment : null;
      var canPay = !!(payment && payment.can_pay && data.booking_id);
      // "Require payment when booking" makes Pay now the highlighted choice and adds a line of
      // copy asking for it — it never removes the pay-later escape. Customers who prefer to
      // settle afterwards do so from their dashboard, so checkout is offered, never forced.
      var payEmphasised = canPay && !!(payment.must_redirect || payment.required);

      if (payEmphasised) {
        success.appendChild(el('p', {
          className: 'appointdash-widget__success-copy',
          text: payment.deposit_available
            ? depositChoiceCopy(payment)
            : (i18n.paymentRequiredChoose || 'Choose a payment method to complete your booking, or pay later from your dashboard.'),
        }));
      }

      if (canPay) {
        actions.appendChild(renderPayAction(
          data.booking_id,
          payment.gateways || [],
          'appointdash-btn appointdash-btn--primary appointdash-widget__success-btn',
          i18n.payNow || 'Pay now',
          null,
          payment
        ));
      }
      // Pay later must always be reachable, so it falls back through the shortcode's
      // dashboard_page attribute, then the After-payment link setting, and finally to a
      // plain dismiss — otherwise a site with neither configured would show Pay now alone.
      var payLaterUrl = dashboardPageUrl || cfg.dashboardUrl || '';
      var laterLabel = canPay ? (i18n.payLater || 'Pay later') : (i18n.goToDashboard || 'Go to dashboard');
      if (payLaterUrl) {
        actions.appendChild(el('a', {
          className: 'appointdash-btn appointdash-btn--outline appointdash-widget__success-btn',
          href: payLaterUrl,
          html: '<span>' + laterLabel + '</span><span class="appointdash-btn__icon appointdash-btn__icon--arrow" aria-hidden="true">→</span>',
        }));
      } else if (canPay) {
        actions.appendChild(el('button', {
          type: 'button',
          className: 'appointdash-btn appointdash-btn--outline appointdash-widget__success-btn',
          text: laterLabel,
          onClick: function () {
            actions.parentNode.removeChild(actions);
            success.appendChild(el('p', {
              className: 'appointdash-widget__success-copy',
              text: i18n.payLaterNote || 'No problem — your booking is saved. You can pay from your bookings any time before the appointment.',
            }));
          },
        }));
      }
      if (actions.childNodes.length) {
        success.appendChild(actions);
      }
      container.appendChild(success);
    }

    /* ── Data loaders ─────────────────────────────────────── */

    function loadServices(search) {
      var requestId = beginListLoad();
      var params = '?status=active';
      if (state.locationId) params += '&location_id=' + state.locationId;
      if (state.staffId) params += '&staff_id=' + state.staffId;
      if (search) params += '&search=' + encodeURIComponent(search);

      var list = document.getElementById('appointdash-service-list');
      if (list && currentStepKey() === 'service') {
        renderInlineLoader(list, i18n.loadingServices || i18n.loading || 'Loading services…');
      }

      return api('/services' + params).then(function (data) {
        if (!finishListLoad(requestId)) {
          return state.services;
        }
        state.services = data.items || [];
        var serviceList = document.getElementById('appointdash-service-list');
        if (serviceList && currentStepKey() === 'service') {
          renderServiceList(serviceList);
        } else if (currentStepKey() === 'service') {
          render();
        }
        return state.services;
      }).catch(function (err) {
        if (!finishListLoad(requestId)) {
          return [];
        }
        state.error = err.message;
        if (currentStepKey() === 'service') render();
        return [];
      });
    }









    function loadStaff(search) {
      var requestId = beginListLoad();
      var params = '?status=active';
      if (state.locationId) params += '&location_id=' + state.locationId;
      if (state.serviceId) params += '&service_id=' + state.serviceId;
      if (search) params += '&search=' + encodeURIComponent(search);

      var list = document.getElementById('appointdash-staff-list');
      if (list && currentStepKey() === 'staff') {
        renderInlineLoader(list, i18n.loadingStaff || i18n.loading || 'Loading staff…');
      }

      return api('/staff' + params).then(function (data) {
        if (!finishListLoad(requestId)) {
          return state.staff;
        }
        state.staff = data.items || [];
        var staffList = document.getElementById('appointdash-staff-list');
        if (staffList && currentStepKey() === 'staff') {
          renderStaffList(staffList);
        } else if (currentStepKey() === 'staff') {
          render();
        }
        return state.staff;
      }).catch(function (err) {
        if (!finishListLoad(requestId)) {
          return [];
        }
        state.error = err.message;
        if (currentStepKey() === 'staff') render();
        return [];
      });
    }

    function loadSlots() {
      if (!state.date || !state.serviceId || !state.staffId) return;

      state.slotsLoading = true;
      state.slotsRequestId += 1;
      var requestId = state.slotsRequestId;

      var slotsEl = document.getElementById('appointdash-slots');
      if (slotsEl) renderSlots(slotsEl);

      var params = '?service_id=' + state.serviceId +
        '&staff_id=' + state.staffId +
        '&date_from=' + state.date +
        '&timezone=' + encodeURIComponent(cfg.timezone || 'UTC');
      if (state.locationId) params += '&location_id=' + state.locationId;
      // A 60-minute choice of the same service needs a 60-minute opening, so the
      // search has to be made at the length the customer actually picked.
      if (state.durationId) params += '&duration_id=' + state.durationId;

      api('/availability' + params).then(function (data) {
        if (requestId !== state.slotsRequestId) {
          return;
        }
        state.slots = data.slots || [];
        state.slotsLoading = false;
        var elSlots = document.getElementById('appointdash-slots');
        if (elSlots) {
          renderSlots(elSlots);
        } else if (currentStepKey() === 'datetime') {
          render();
        }
      }).catch(function (err) {
        if (requestId !== state.slotsRequestId) {
          return;
        }
        state.slotsLoading = false;
        state.slots = [];
        state.error = err.message;
        var elSlots = document.getElementById('appointdash-slots');
        if (elSlots) {
          renderSlots(elSlots);
        } else if (currentStepKey() === 'datetime') {
          render();
        }
      });
    }

    /* ── Boot ─────────────────────────────────────────────── */

    container.innerHTML = '';
    container.appendChild(el('div', { className: 'appointdash-widget__card' }, [
      el('div', { className: 'appointdash-widget__loader' }, [
        el('div', { className: 'appointdash-widget__spinner' }),
        el('p', { text: i18n.loading || 'Loading…' }),
      ]),
    ]));

    api('/config').then(function (config) {
      state.config = config;
      if (config && config.timezone) {
        cfg.timezone = config.timezone;
      }
      if (config && config.timezones && config.timezones.length) {
        cfg.timezones = config.timezones;
      }
      return Promise.all([
        api('/locations'),
      ]);
    }).then(function (results) {
      state.locations = (results[0] && results[0].items) || [];

      if (!(state.config && state.config.is_logged_in)) {
        goToStepKey('auth');
        render();
        return;
      }

      return applyCustomerTimezone().then(function () {
        if (state.locations.length === 1) {
          state.locationId = state.locations[0].id;
        }
        enterFlowStep(firstContentStepKey());
      });
    }).catch(function (err) {
      container.innerHTML = '<div class="appointdash-widget__card"><div class="appointdash-widget__error">' +
        (err.message || i18n.error) + '</div></div>';
    });
  }

  function initCustomerPortal(container) {
    var portalState = {
      tab: 'home',
      profile: null,
      bookings: null,
      saving: false,
      message: '',
      error: '',
      authTab: 'login',
      submitting: false,
      authDraft: {
        first_name: '',
        last_name: '',
        email: '',
        phone: '',
        timezone: '',
      },
      reschedule: null,
      confirm: null,
      details: null,
      animatedTab: null,
    };

    var logoutUrl = container.getAttribute('data-logout-url') || cfg.logoutUrl || '';
    var lostPasswordUrl = cfg.lostPasswordUrl || '';
    var bookingPageUrl = container.getAttribute('data-booking-page-url') || '';

    function setMessage(text, isError) {
      portalState.message = isError ? '' : text;
      portalState.error = isError ? text : '';
    }

    function scrollToPortalFlash() {
      window.setTimeout(function () {
        var flash = container.querySelector('.appointdash-portal__flash');
        if (!flash) return;
        try {
          flash.scrollIntoView({ behavior: 'smooth', block: 'center' });
        } catch (e) {
          flash.scrollIntoView(true);
        }
        if (typeof flash.focus === 'function') {
          flash.setAttribute('tabindex', '-1');
          flash.focus({ preventScroll: true });
        }
      }, 40);
    }

    function renderPortalShell(contentNodes, shellClass) {
      container.innerHTML = '';
      var card = el('div', { className: 'appointdash-portal__card' + (shellClass ? ' ' + shellClass : '') });
      contentNodes.forEach(function (node) {
        if (node) card.appendChild(node);
      });
      container.appendChild(card);
    }

    function upcomingList() {
      return (portalState.bookings && portalState.bookings.upcoming) || [];
    }

    function pastList() {
      return (portalState.bookings && portalState.bookings.past) || [];
    }

    function formatMonthShort(isoDate) {
      if (!isoDate) return '';
      try {
        var p = isoDate.split('-');
        return new Date(parseInt(p[0], 10), parseInt(p[1], 10) - 1, parseInt(p[2], 10))
          .toLocaleDateString(undefined, { month: 'short' }).toUpperCase();
      } catch (e) {
        return (isoDate || '').slice(5, 7);
      }
    }

    function formatNiceDate(isoDate) {
      if (!isoDate) return '';
      try {
        var p = isoDate.split('-');
        return new Date(parseInt(p[0], 10), parseInt(p[1], 10) - 1, parseInt(p[2], 10))
          .toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric' });
      } catch (e) {
        return isoDate;
      }
    }

    // Deposit-aware balance line shown next to a booking (hero card + "Coming up" list).
    // 'partially_paid' means a deposit already went through, so this reports what's left
    // against the total rather than repeating the full price.
    // A small pill next to the status badges — same element type (<span>, not <p>) as the
    // existing status badges, so it isn't wiped by the ".appointdash-portal p" theme-reset
    // rule (that rule zeroes background/padding on every <p> for theme isolation; badges are
    // spans specifically to stay outside its reach).
    function renderBalanceInfo(b) {
      if (!b.can_pay || b.remaining_balance == null || b.remaining_balance <= 0.01) return null;
      var due = formatPrice(b.remaining_balance, b.price_currency);
      if (!due) return null;

      var text;
      if (b.deposit_available) {
        var depositDue = formatPrice(b.next_charge_amount, b.price_currency);
        text = depositDue
          ? (i18n.depositDueBadge || '%s deposit due').replace('%s', depositDue)
          : (i18n.balanceDue || 'Balance due: %s').replace('%s', due);
      } else if ('partially_paid' === b.payment_status && b.price_amount != null) {
        var total = formatPrice(b.price_amount, b.price_currency);
        text = total
          ? (i18n.balanceRemainingOfTotal || '%1$s due of %2$s total').replace('%1$s', due).replace('%2$s', total)
          : (i18n.balanceDue || 'Balance due: %s').replace('%s', due);
      } else {
        text = (i18n.balanceDue || 'Balance due: %s').replace('%s', due);
      }

      return el('span', { className: 'appointdash-portal__badge appointdash-portal__badge--balance', text: text });
    }

    function bookingActions(b) {
      var acts = el('div', { className: 'appointdash-portal__actions' });
      if (!(b.status === 'pending' || b.status === 'confirmed')) return acts;

      acts.appendChild(el('button', {
        className: 'appointdash-btn appointdash-btn--outline appointdash-portal__btn-sm',
        type: 'button',
        text: i18n.cancel || 'Cancel',
        onClick: function () {
          openConfirmModal({
            message: i18n.cancelConfirm || 'Cancel this booking?',
            busyMessage: i18n.cancellingPleaseWait || 'Please wait while we cancel your appointment.',
            onConfirm: function () {
              return api('/customer/bookings/' + b.id + '/cancel', { method: 'POST' })
                .then(function () { return bootLoggedIn(); });
            },
          });
        },
      }));


      if (features.customerReschedule && !b.reschedule_requested) {
        acts.appendChild(el('button', {
          className: 'appointdash-btn appointdash-btn--outline appointdash-portal__btn-sm',
          type: 'button',
          text: i18n.requestReschedule || 'Reschedule',
          onClick: function () {
            openReschedule(b);
          },
        }));
      }

      if (b.can_pay) {
        var bGateways = b.payment_gateways || [];
        var reportPayError = function (msg) { setMessage(msg, true); };
        var payLabel = 'partially_paid' === b.payment_status
          ? (i18n.payRemaining || i18n.payNow || 'Pay remaining balance')
          : (i18n.payNow || 'Pay now');
        acts.appendChild(renderPayAction(b.id, bGateways, 'appointdash-btn appointdash-btn--primary appointdash-portal__btn-sm appointdash-portal__pay-btn', payLabel, reportPayError, b));
      }
      return acts;
    }

    function renderRescheduleNotice(b) {
      if (!b.reschedule_requested) return null;

      var requested = '';
      if (b.proposed_date) {
        requested = formatNiceDate(b.proposed_date);
        if (b.proposed_time) {
          requested += ' · ' + b.proposed_time;
        }
      }

      var kids = [
        el('span', {
          className: 'appointdash-portal__reschedule-badge',
          text: i18n.rescheduleAwaiting || 'Reschedule pending',
        }),
      ];
      if (requested) {
        kids.push(el('span', {
          className: 'appointdash-portal__reschedule-requested',
          text: (i18n.rescheduleRequestedTo || 'Requested') + ': ' + requested,
        }));
      }

      return el('div', { className: 'appointdash-portal__reschedule-notice' }, kids);
    }

    function openConfirmModal(options) {
      portalState.confirm = {
        message: (options && options.message) || (i18n.cancelConfirm || 'Are you sure?'),
        busyMessage: (options && options.busyMessage) || (i18n.cancellingPleaseWait || 'Please wait…'),
        busy: false,
        onConfirm: options && options.onConfirm ? options.onConfirm : null,
      };
      mountConfirmModal();
    }

    function closeConfirmModal() {
      if (portalState.confirm && portalState.confirm.busy) {
        return;
      }
      portalState.confirm = null;
      var existing = container.querySelector('.appointdash-modal-overlay');
      if (existing && existing.parentNode) {
        existing.parentNode.removeChild(existing);
      }
    }

    function setConfirmBusy(busy) {
      if (!portalState.confirm) {
        return;
      }
      portalState.confirm.busy = !!busy;
      mountConfirmModal();
    }

    function mountConfirmModal() {
      var existing = container.querySelector('.appointdash-modal-overlay');
      if (existing && existing.parentNode) {
        existing.parentNode.removeChild(existing);
      }
      var modal = renderConfirmModal();
      if (modal) {
        container.appendChild(modal);
      }
    }

    function renderConfirmModal() {
      var c = portalState.confirm;
      if (!c) return null;

      var busy = !!c.busy;
      var overlay = el('div', {
        className: 'appointdash-modal-overlay is-visible' + (busy ? ' is-busy' : ''),
        onClick: function (e) {
          if (busy) return;
          if (e.target === overlay) closeConfirmModal();
        },
      });

      var card = el('div', {
        className: 'appointdash-modal-card',
        role: 'dialog',
        'aria-modal': 'true',
        'aria-busy': busy ? 'true' : 'false',
      });
      card.appendChild(el('p', {
        className: 'appointdash-modal-message',
        text: busy
          ? (c.busyMessage || i18n.cancellingPleaseWait || 'Please wait…')
          : c.message,
      }));

      if (busy) {
        card.appendChild(el('div', { className: 'appointdash-modal-busy' }, [
          el('span', { className: 'appointdash-btn__spinner appointdash-modal-busy__spinner', 'aria-hidden': 'true' }),
          el('span', { text: i18n.cancelling || 'Cancelling…' }),
        ]));
      }

      var yesBtn = el('button', {
        className: 'appointdash-btn appointdash-btn--danger' + (busy ? ' appointdash-btn--loading' : ''),
        type: 'button',
        disabled: busy,
        onClick: function () {
          if (busy || typeof c.onConfirm !== 'function') return;
          setConfirmBusy(true);
          Promise.resolve()
            .then(function () { return c.onConfirm(); })
            .then(function () {
              portalState.confirm = null;
              var existing = container.querySelector('.appointdash-modal-overlay');
              if (existing && existing.parentNode) {
                existing.parentNode.removeChild(existing);
              }
            })
            .catch(function (err) {
              portalState.confirm = null;
              var existing = container.querySelector('.appointdash-modal-overlay');
              if (existing && existing.parentNode) {
                existing.parentNode.removeChild(existing);
              }
              setMessage(err.message || i18n.error, true);
              renderDashboard();
            });
        },
      });
      if (busy) {
        yesBtn.innerHTML = '<span class="appointdash-btn__spinner" aria-hidden="true"></span><span>' +
          (i18n.cancelling || 'Cancelling…') + '</span>';
      } else {
        yesBtn.textContent = i18n.confirmYes || 'Yes';
      }

      card.appendChild(el('div', { className: 'appointdash-modal-buttons' }, [
        yesBtn,
        el('button', {
          className: 'appointdash-btn appointdash-btn--outline',
          type: 'button',
          text: i18n.cancel || 'Cancel',
          disabled: busy,
          onClick: closeConfirmModal,
        }),
      ]));

      overlay.appendChild(card);
      return overlay;
    }

    function shouldAnimatePanel() {
      if (portalState.animatedTab === portalState.tab) {
        return false;
      }
      portalState.animatedTab = portalState.tab;
      return true;
    }

    function panelClassName(enter) {
      return 'appointdash-portal__panel' + (enter ? ' appointdash-portal__panel--animate' : '');
    }

    function openReschedule(booking) {
      var now = new Date();
      portalState.reschedule = {
        booking: booking,
        calYear: now.getFullYear(),
        calMonth: now.getMonth(),
        date: '',
        slot: null,
        slots: [],
        slotsLoading: false,
        slotsRequestId: 0,
        submitting: false,
        error: '',
      };
      renderDashboard();
    }

    function closeReschedule() {
      portalState.reschedule = null;
      renderDashboard();
    }

    function loadRescheduleSlots() {
      var rs = portalState.reschedule;
      if (!rs || !rs.date || !rs.booking) return;

      rs.slotsLoading = true;
      rs.slotsRequestId += 1;
      var requestId = rs.slotsRequestId;
      renderDashboard();

      var b = rs.booking;
      var tz = b.customer_timezone || cfg.timezone || 'UTC';
      var params = '?service_id=' + b.service_id +
        '&staff_id=' + b.staff_id +
        '&date_from=' + rs.date +
        '&timezone=' + encodeURIComponent(tz) +
        '&exclude_booking_id=' + b.id +
        '&omit_excluded_start=1';
      if (b.location_id) params += '&location_id=' + b.location_id;

      api('/availability' + params).then(function (data) {
        if (!portalState.reschedule || requestId !== portalState.reschedule.slotsRequestId) return;
        var slots = data.slots || [];
        // Never offer the booking's current start time as a reschedule option.
        if (b.starts_at_utc) {
          slots = slots.filter(function (slot) {
            return slot.starts_at_utc !== b.starts_at_utc;
          });
        }
        portalState.reschedule.slots = slots;
        portalState.reschedule.slotsLoading = false;
        renderDashboard();
      }).catch(function (err) {
        if (!portalState.reschedule || requestId !== portalState.reschedule.slotsRequestId) return;
        portalState.reschedule.slotsLoading = false;
        portalState.reschedule.slots = [];
        portalState.reschedule.error = err.message;
        renderDashboard();
      });
    }

    function buildRescheduleCalendar() {
      var rs = portalState.reschedule;
      var wrap = el('div', { className: 'appointdash-widget__calendar' });
      var header = el('div', { className: 'appointdash-widget__cal-header' });
      header.appendChild(el('h3', { className: 'appointdash-widget__cal-month', text: monthLabel(rs.calYear, rs.calMonth) }));

      var nav = el('div', { className: 'appointdash-widget__cal-nav' });
      var today = new Date();
      var canPrev = rs.calYear > today.getFullYear() ||
        (rs.calYear === today.getFullYear() && rs.calMonth > today.getMonth());

      nav.appendChild(el('button', {
        className: 'appointdash-widget__cal-nav-btn',
        type: 'button',
        'aria-label': i18n.prevMonth || 'Previous month',
        disabled: !canPrev,
        text: '‹',
        onClick: function () {
          if (rs.calMonth === 0) {
            rs.calMonth = 11;
            rs.calYear -= 1;
          } else {
            rs.calMonth -= 1;
          }
          renderDashboard();
        },
      }));
      nav.appendChild(el('button', {
        className: 'appointdash-widget__cal-nav-btn',
        type: 'button',
        'aria-label': i18n.nextMonth || 'Next month',
        text: '›',
        onClick: function () {
          if (rs.calMonth === 11) {
            rs.calMonth = 0;
            rs.calYear += 1;
          } else {
            rs.calMonth += 1;
          }
          renderDashboard();
        },
      }));
      header.appendChild(nav);
      wrap.appendChild(header);

      var weekdays = el('div', { className: 'appointdash-widget__cal-weekdays' });
      weekdayLabels().forEach(function (label) {
        weekdays.appendChild(el('div', { className: 'appointdash-widget__cal-weekday', text: label }));
      });
      wrap.appendChild(weekdays);

      var daysGrid = el('div', { className: 'appointdash-widget__cal-grid', role: 'grid' });
      var first = new Date(rs.calYear, rs.calMonth, 1);
      var startDow = first.getDay();
      var daysInMonth = new Date(rs.calYear, rs.calMonth + 1, 0).getDate();
      var todayStr = todayISO();

      for (var i = 0; i < startDow; i++) {
        daysGrid.appendChild(el('button', {
          className: 'appointdash-widget__cal-day is-empty',
          type: 'button',
          disabled: true,
          tabIndex: '-1',
          text: '',
        }));
      }

      for (var day = 1; day <= daysInMonth; day++) {
        var iso = toISODate(rs.calYear, rs.calMonth, day);
        var isPast = iso < todayStr;
        var isSelected = rs.date === iso;
        var isToday = iso === todayStr;
        var cls = 'appointdash-widget__cal-day';
        if (isSelected) cls += ' is-selected';
        if (isToday) cls += ' is-today';

        daysGrid.appendChild(el('button', {
          className: cls,
          type: 'button',
          text: String(day),
          disabled: isPast,
          'aria-pressed': isSelected ? 'true' : 'false',
          'aria-label': iso,
          onClick: (function (dateIso) {
            return function () {
              if (rs.date === dateIso) return;
              rs.date = dateIso;
              rs.slot = null;
              rs.slots = [];
              rs.slotsLoading = true;
              rs.error = '';
              renderDashboard();
              loadRescheduleSlots();
            };
          })(iso),
        }));
      }

      wrap.appendChild(daysGrid);
      return wrap;
    }

    function buildRescheduleSlotsPanel() {
      var rs = portalState.reschedule;
      var panel = el('div', { className: 'appointdash-widget__slots-panel' });
      panel.appendChild(el('div', {
        className: 'appointdash-widget__section-label',
        text: rs.date
          ? (i18n.selectTime || 'Select a time')
          : (i18n.pickDateFirst || 'Pick a date first'),
      }));

      var slotsEl = el('div', { className: 'appointdash-widget__slots' });
      if (!rs.date) {
        slotsEl.appendChild(el('div', {
          className: 'appointdash-widget__empty',
          text: i18n.pickDateFirst || 'Pick a date to see available times.',
        }));
      } else if (rs.slotsLoading) {
        slotsEl.appendChild(el('div', { className: 'appointdash-widget__loader appointdash-widget__loader--inline' }, [
          el('div', { className: 'appointdash-widget__spinner' }),
          el('p', { text: i18n.loadingTimes || i18n.loading || 'Finding available times…' }),
        ]));
      } else if (!rs.slots.length) {
        slotsEl.appendChild(el('div', { className: 'appointdash-widget__empty' }, [
          el('p', { text: i18n.noSlots || 'No available times for this date.' }),
        ]));
      } else {
        rs.slots.forEach(function (slot) {
          var selected = rs.slot && rs.slot.starts_at_utc === slot.starts_at_utc;
          slotsEl.appendChild(el('button', {
            className: 'appointdash-widget__slot' + (selected ? ' is-selected' : ''),
            type: 'button',
            text: slot.time,
            'aria-pressed': selected ? 'true' : 'false',
            onClick: function () {
              rs.slot = slot;
              rs.error = '';
              renderDashboard();
            },
          }));
        });
      }

      panel.appendChild(slotsEl);
      return panel;
    }

    function renderRescheduleModal() {
      var rs = portalState.reschedule;
      if (!rs) return null;

      var overlay = el('div', {
        className: 'appointdash-portal__reschedule-overlay',
        onClick: function (e) {
          if (e.target === overlay) closeReschedule();
        },
      });

      var modal = el('div', { className: 'appointdash-portal__reschedule-modal', role: 'dialog', 'aria-modal': 'true' });
      modal.appendChild(el('div', { className: 'appointdash-portal__reschedule-head' }, [
        el('div', {}, [
          el('h3', { text: i18n.rescheduleTitle || 'Choose a new date & time' }),
          el('p', {
            className: 'appointdash-portal__reschedule-sub',
            text: (rs.booking.service_name || '') + ' · ' + (i18n.rescheduleHint || 'Pick a new slot for this appointment.'),
          }),
        ]),
        el('button', {
          className: 'appointdash-portal__reschedule-close',
          type: 'button',
          text: '×',
          'aria-label': i18n.close || 'Close',
          onClick: closeReschedule,
        }),
      ]));

      if (rs.error) {
        modal.appendChild(el('div', { className: 'appointdash-widget__error', text: rs.error }));
      }

      var grid = el('div', { className: 'appointdash-widget__datetime' });
      grid.appendChild(buildRescheduleCalendar());
      grid.appendChild(buildRescheduleSlotsPanel());
      modal.appendChild(grid);

      modal.appendChild(el('div', { className: 'appointdash-portal__reschedule-actions' }, [
        el('button', {
          className: 'appointdash-btn appointdash-btn--outline',
          type: 'button',
          text: i18n.close || 'Close',
          onClick: closeReschedule,
        }),
        el('button', {
          className: 'appointdash-btn appointdash-btn--primary',
          type: 'button',
          text: i18n.submitReschedule || 'Submit reschedule',
          disabled: !rs.slot || rs.submitting,
          onClick: function () {
            if (!rs.slot || rs.submitting) return;
            rs.submitting = true;
            rs.error = '';
            renderDashboard();
            api('/customer/bookings/' + rs.booking.id + '/request-reschedule', {
              method: 'POST',
              body: withSpam({ starts_at_utc: rs.slot.starts_at_utc }),
            }).then(function (data) {
              portalState.reschedule = null;
              setMessage(
                data && data.auto_approved
                  ? (i18n.rescheduleApproved || 'Your booking has been rescheduled.')
                  : (i18n.reschedulePending || 'Reschedule request sent for approval.')
              );
              bootLoggedIn();
            }).catch(function (err) {
              rs.submitting = false;
              rs.error = err.message;
              renderDashboard();
            });
          },
        }),
      ]));

      overlay.appendChild(modal);
      return overlay;
    }

    function renderAuthGate() {
      var nodes = [];
      nodes.push(el('div', { className: 'appointdash-portal__auth-intro' }, [
        el('p', { className: 'appointdash-portal__eyebrow', text: i18n.myDashboard || 'My appointments' }),
        el('h2', { className: 'appointdash-portal__title', text: i18n.welcomeBack || 'Welcome back' }),
        el('p', {
          className: 'appointdash-portal__subtitle',
          text: i18n.portalLoginHint || 'Sign in to see your appointments and update your profile.',
        }),
      ]));

      var authBody = el('div', { className: 'appointdash-portal__auth-body' });
      var tabs = el('div', { className: 'appointdash-widget__tabs appointdash-portal__tabs', role: 'tablist' });
      ['login', 'register'].forEach(function (tab) {
        tabs.appendChild(el('button', {
          className: 'appointdash-widget__tab' + (portalState.authTab === tab ? ' is-active' : ''),
          type: 'button',
          text: tab === 'login' ? (i18n.login || 'Log in') : (i18n.register || 'Register'),
          onClick: function () {
            portalState.authTab = tab;
            portalState.error = '';
            renderAuthGate();
          },
        }));
      });
      authBody.appendChild(tabs);

      if (portalState.error) {
        authBody.appendChild(el('div', { className: 'appointdash-widget__error', text: portalState.error }));
      }

      if (portalState.authTab === 'login') {
        var loginForm = el('div', { className: 'appointdash-portal__form' });
        ['email', 'password'].forEach(function (field) {
          var group = el('div', { className: 'appointdash-widget__form-group' });
          group.appendChild(fieldLabel('appointdash-portal-login-' + field, i18n[field] || field, true));
          group.appendChild(el('input', {
            type: field === 'password' ? 'password' : 'email',
            id: 'appointdash-portal-login-' + field,
            autocomplete: field === 'password' ? 'current-password' : 'email',
          }));
          loginForm.appendChild(group);
        });
        authBody.appendChild(loginForm);
        if (lostPasswordUrl) {
          authBody.appendChild(el('p', { className: 'appointdash-widget__auth-link' }, [
            el('a', {
              href: lostPasswordUrl,
              text: i18n.forgotPassword || 'Forgot password?',
            }),
          ]));
        }
        appendHoneypot(authBody);
        authBody.appendChild(el('div', { className: 'appointdash-widget__actions' }, [
          el('button', {
            className: 'appointdash-btn appointdash-btn--primary',
            type: 'button',
            text: i18n.login || 'Log in',
            disabled: portalState.submitting,
            onClick: function () {
              portalState.submitting = true;
              portalState.error = '';
              api('/customers/login', {
                method: 'POST',
                body: withSpam({
                  email: document.getElementById('appointdash-portal-login-email').value,
                  password: document.getElementById('appointdash-portal-login-password').value,
                }),
              }).then(function (data) {
                if (data && data.nonce) cfg.nonce = data.nonce;
                container.setAttribute('data-logged-in', '1');
                portalState.submitting = false;
                bootLoggedIn();
              }).catch(function (err) {
                portalState.submitting = false;
                portalState.error = err.message;
                renderAuthGate();
              });
            },
          }),
        ]));
      } else {
        var draft = portalState.authDraft || {};
        var regForm = el('div', { className: 'appointdash-portal__form' });
        var nameRow = el('div', { className: 'appointdash-widget__form-row' });
        ['first_name', 'last_name'].forEach(function (key) {
          var group = el('div', { className: 'appointdash-widget__form-group' });
          group.appendChild(fieldLabel(
            'appointdash-portal-' + key,
            key === 'first_name' ? (i18n.firstName || 'First name') : (i18n.lastName || 'Last name'),
            true
          ));
          group.appendChild(el('input', {
            type: 'text',
            id: 'appointdash-portal-' + key,
            value: draft[key] || '',
          }));
          nameRow.appendChild(group);
        });
        regForm.appendChild(nameRow);
        var portalPhoneGroup = el('div', { className: 'appointdash-widget__form-group' });
        portalPhoneGroup.appendChild(fieldLabel('appointdash-portal-reg-phone', i18n.phone || 'Phone', true));
        portalPhoneGroup.appendChild(el('input', {
          type: 'tel',
          id: 'appointdash-portal-reg-phone',
          autocomplete: 'tel',
          required: 'required',
          value: draft.phone || '',
        }));
        regForm.appendChild(portalPhoneGroup);
        ['email', 'password'].forEach(function (field) {
          var group = el('div', { className: 'appointdash-widget__form-group' });
          group.appendChild(fieldLabel('appointdash-portal-reg-' + field, i18n[field] || field, true));
          group.appendChild(el('input', {
            type: field === 'password' ? 'password' : 'email',
            id: 'appointdash-portal-reg-' + field,
            autocomplete: field === 'password' ? 'new-password' : 'email',
            value: field === 'email' ? (draft.email || '') : '',
          }));
          regForm.appendChild(group);
        });
        var portalConfirmGroup = el('div', { className: 'appointdash-widget__form-group' });
        portalConfirmGroup.appendChild(fieldLabel(
          'appointdash-portal-reg-password_confirm',
          i18n.confirmPassword || 'Confirm password',
          true
        ));
        portalConfirmGroup.appendChild(el('input', {
          type: 'password',
          id: 'appointdash-portal-reg-password_confirm',
          autocomplete: 'new-password',
        }));
        regForm.appendChild(portalConfirmGroup);
        var portalTzGroup = el('div', { className: 'appointdash-widget__form-group' });
        portalTzGroup.appendChild(fieldLabel('appointdash-portal-reg-timezone', i18n.timezone || 'Timezone', true));
        portalTzGroup.appendChild(timezoneSelect('appointdash-portal-reg-timezone', draft.timezone || cfg.timezone));
        portalTzGroup.appendChild(el('p', {
          className: 'appointdash-widget__help',
          text: i18n.timezoneDefaultHint || 'Pre-selected from the business default timezone. Change it if you are in a different region.',
        }));
        regForm.appendChild(portalTzGroup);
        appendHoneypot(regForm);
        authBody.appendChild(regForm);
        authBody.appendChild(el('div', { className: 'appointdash-widget__actions' }, [
          el('button', {
            className: 'appointdash-btn appointdash-btn--primary',
            type: 'button',
            text: i18n.register || 'Register',
            disabled: portalState.submitting,
            onClick: function () {
              portalState.error = '';
              var password = document.getElementById('appointdash-portal-reg-password').value;
              var confirm = document.getElementById('appointdash-portal-reg-password_confirm').value;
              var selectedTz = document.getElementById('appointdash-portal-reg-timezone').value || cfg.timezone;
              portalState.authDraft = {
                first_name: document.getElementById('appointdash-portal-first_name').value,
                last_name: document.getElementById('appointdash-portal-last_name').value,
                email: document.getElementById('appointdash-portal-reg-email').value,
                phone: document.getElementById('appointdash-portal-reg-phone').value,
                timezone: selectedTz,
              };
              if (password !== confirm) {
                portalState.submitting = false;
                portalState.error = i18n.passwordMismatch || 'Passwords do not match.';
                renderAuthGate();
                return;
              }
              portalState.submitting = true;
              api('/customers/register', {
                method: 'POST',
                body: withSpam({
                  first_name: portalState.authDraft.first_name,
                  last_name: portalState.authDraft.last_name,
                  email: portalState.authDraft.email,
                  phone: portalState.authDraft.phone,
                  password: password,
                  password_confirm: confirm,
                  timezone: selectedTz,
                }),
              }).then(function (data) {
                if (data && data.nonce) cfg.nonce = data.nonce;
                if (selectedTz) cfg.timezone = selectedTz;
                portalState.authDraft = { first_name: '', last_name: '', email: '', phone: '', timezone: '' };
                container.setAttribute('data-logged-in', '1');
                portalState.submitting = false;
                bootLoggedIn();
              }).catch(function (err) {
                portalState.submitting = false;
                portalState.error = err.message;
                renderAuthGate();
              });
            },
          }),
        ]));
      }

      nodes.push(authBody);
      renderPortalShell(nodes, 'appointdash-portal__card--auth');
    }

    function renderNextHero(next, enter) {
      if (!next) {
        var emptyKids = [
          el('p', { className: 'appointdash-portal__hero-label', text: i18n.nextAppointment || 'Your next appointment' }),
          el('h3', { className: 'appointdash-portal__hero-title', text: i18n.noNextAppointment || 'No upcoming appointment yet.' }),
          el('p', { className: 'appointdash-portal__hero-copy', text: i18n.noNextHint || 'When you book, it will show up here.' }),
        ];
        if (bookingPageUrl) {
          emptyKids.push(el('a', {
            className: 'appointdash-btn appointdash-btn--primary appointdash-portal__book-cta',
            href: bookingPageUrl,
            html: '<span class="appointdash-btn__icon" aria-hidden="true">+</span><span>' + (i18n.bookNewAppointment || 'Book new appointment') + '</span>',
          }));
        }
        return el('div', {
          className: 'appointdash-portal__hero appointdash-portal__hero--empty' + (enter ? ' is-enter' : ''),
        }, emptyKids);
      }

      var hero = el('div', {
        className: 'appointdash-portal__hero' + (enter ? ' is-enter' : ''),
      });
      hero.appendChild(el('div', { className: 'appointdash-portal__hero-top' }, [
        el('p', { className: 'appointdash-portal__hero-label', text: i18n.nextAppointment || 'Your next appointment' }),
        el('div', { className: 'appointdash-portal__hero-badges' }, [
          el('span', {
            className: 'appointdash-portal__status appointdash-portal__status--' + next.status,
            text: next.status,
          }),
          renderBalanceInfo(next),
        ].filter(Boolean)),
      ]));
      hero.appendChild(el('h3', { className: 'appointdash-portal__hero-title', text: next.service_name || '' }));
      hero.appendChild(el('p', {
        className: 'appointdash-portal__hero-meta',
        text: (i18n.withStaff || 'with') + ' ' + (next.staff_name || ''),
      }));

      hero.appendChild(el('div', { className: 'appointdash-portal__hero-when' }, [
        el('div', { className: 'appointdash-portal__hero-chip' }, [
          el('span', { className: 'appointdash-portal__hero-chip-k', text: i18n.date || 'Date' }),
          el('span', { className: 'appointdash-portal__hero-chip-v', text: formatNiceDate(next.date) }),
        ]),
        el('div', { className: 'appointdash-portal__hero-chip' }, [
          el('span', { className: 'appointdash-portal__hero-chip-k', text: i18n.time || 'Time' }),
          el('span', { className: 'appointdash-portal__hero-chip-v', text: next.time || '' }),
        ]),
      ]));

      var heroNotice = renderRescheduleNotice(next);
      if (heroNotice) hero.appendChild(heroNotice);

      var acts = bookingActions(next);
      // Same details popup as timeline rows (join link, totals, and the rest).
      acts.appendChild(el('button', {
        className: 'appointdash-btn appointdash-btn--outline appointdash-portal__btn-sm',
        type: 'button',
        text: i18n.viewDetails || 'Details',
        onClick: function () {
          portalState.details = next;
          renderDashboard();
        },
      }));
      hero.appendChild(acts);
      return hero;
    }

    function renderTimelineItem(b, isPast) {
      var item = el('div', {
        className: 'appointdash-portal__timeline-item' + (isPast ? ' is-past' : ''),
      });
      item.appendChild(el('div', { className: 'appointdash-portal__timeline-rail' }, [
        el('span', { className: 'appointdash-portal__timeline-dot' }),
      ]));

      var body = el('div', { className: 'appointdash-portal__timeline-body' });
      body.appendChild(el('div', { className: 'appointdash-portal__timeline-date' }, [
        el('strong', { text: (b.date || '').slice(8, 10) || '—' }),
        el('span', { text: formatMonthShort(b.date) }),
      ]));

      var info = el('div', { className: 'appointdash-portal__timeline-info' });
      info.appendChild(el('div', { className: 'appointdash-portal__booking-title', text: b.service_name }));
      info.appendChild(el('div', {
        className: 'appointdash-portal__booking-meta',
        text: (b.staff_name || '') + ' · ' + (b.time || ''),
      }));
      info.appendChild(el('div', { className: 'appointdash-portal__booking-badges' }, [
        el('span', {
          className: 'appointdash-portal__status appointdash-portal__status--' + b.status,
          text: b.status,
        }),
        renderBalanceInfo(b),
      ].filter(Boolean)));
      var notice = renderRescheduleNotice(b);
      if (notice) info.appendChild(notice);
      body.appendChild(info);

      var acts = isPast ? el('div', { className: 'appointdash-portal__actions' }) : bookingActions(b);
      // Details is useful after the fact too, so it is added for past bookings
      // as well — unlike cancel/reschedule.
      acts.appendChild(el('button', {
        className: 'appointdash-btn appointdash-btn--outline appointdash-portal__btn-sm',
        type: 'button',
        text: i18n.viewDetails || 'Details',
        onClick: function () {
          portalState.details = b;
          renderDashboard();
        },
      }));
      body.appendChild(acts);

      item.appendChild(body);
      return item;
    }

    /**
     * Everything the customer needs to identify one appointment: what, when, where,
     * how many places, what it cost and what is still owed.
     */
    function renderDetailsModal() {
      var b = portalState.details;
      if (!b) return null;

      function close() {
        portalState.details = null;
        renderDashboard();
      }

      var overlay = el('div', {
        className: 'appointdash-modal-overlay is-visible',
        onClick: function (e) {
          if (e.target === overlay) close();
        },
      });

      var card = el('div', {
        className: 'appointdash-modal-card appointdash-portal__details',
        role: 'dialog',
        'aria-modal': 'true',
      });

      card.appendChild(el('div', { className: 'appointdash-portal__details-head' }, [
        el('div', {}, [
          el('h3', { text: b.service_name || (i18n.bookingDetails || 'Booking details') }),
          b.reference
            ? el('p', {
                className: 'appointdash-portal__details-ref',
                text: (i18n.reference || 'Reference') + ' ' + b.reference,
              })
            : null,
        ].filter(Boolean)),
        el('button', {
          type: 'button',
          className: 'appointdash-portal__details-close',
          'aria-label': i18n.close || 'Close',
          text: '\u00d7',
          onClick: close,
        }),
      ]));

      var rows = [];
      var when = (b.date || '') + (b.time ? ' · ' + b.time : '');
      if (b.end_time) when += ' – ' + b.end_time;
      rows.push([i18n.date || 'Date', when]);
      if (b.staff_name) rows.push([i18n.staff || 'Staff', b.staff_name]);
      if (b.location_name) rows.push([i18n.location || 'Location', b.location_name]);
      if (b.duration_minutes) {
        rows.push([i18n.duration || 'Duration', (i18n.minutesShort || '%d min').replace('%d', String(b.duration_minutes))]);
      }
      if (b.seats > 1) rows.push([i18n.places || 'Places', String(b.seats)]);
      rows.push([i18n.status || 'Status', b.status]);

      var table = el('div', { className: 'appointdash-portal__details-rows' });
      rows.forEach(function (row) {
        table.appendChild(el('div', { className: 'appointdash-portal__details-row' }, [
          el('span', { className: 'appointdash-portal__details-label', text: row[0] }),
          el('span', { className: 'appointdash-portal__details-value', text: row[1] }),
        ]));
      });
      card.appendChild(table);

      if (b.price_amount !== null && b.price_amount !== undefined) {
        var money = el('div', { className: 'appointdash-portal__details-rows appointdash-portal__details-rows--total' });
        money.appendChild(el('div', { className: 'appointdash-portal__details-row' }, [
          el('span', { className: 'appointdash-portal__details-label', text: i18n.total || 'Total' }),
          el('strong', { className: 'appointdash-portal__details-value', text: formatPrice(b.price_amount, b.price_currency) || '' }),
        ]));
        if (b.remaining_balance > 0.01) {
          money.appendChild(el('div', { className: 'appointdash-portal__details-row' }, [
            el('span', { className: 'appointdash-portal__details-label', text: i18n.balanceDueLabel || 'Balance due' }),
            el('span', { className: 'appointdash-portal__details-value', text: formatPrice(b.remaining_balance, b.price_currency) || '' }),
          ]));
        }
        card.appendChild(money);
      }

      if (b.customer_note) {
        card.appendChild(el('h4', { className: 'appointdash-portal__details-subhead', text: i18n.note || 'Your note' }));
        card.appendChild(el('p', { className: 'appointdash-portal__details-note', text: b.customer_note }));
      }

      if (b.meeting_link) {
        card.appendChild(el('a', {
          className: 'appointdash-btn appointdash-btn--primary appointdash-portal__details-join',
          href: b.meeting_link,
          target: '_blank',
          rel: 'noopener',
          text: i18n.joinOnline || 'Join online session',
        }));
      }

      card.appendChild(el('div', { className: 'appointdash-modal-buttons' }, [
        el('button', {
          type: 'button',
          className: 'appointdash-btn appointdash-btn--outline',
          text: i18n.close || 'Close',
          onClick: close,
        }),
      ]));

      overlay.appendChild(card);
      return overlay;
    }

    function renderHomeSection() {
      var upcoming = upcomingList();
      var past = pastList();
      var next = upcoming[0] || null;
      var rest = upcoming.slice(1);
      var enter = shouldAnimatePanel();
      var wrap = el('div', { className: panelClassName(enter) });

      wrap.appendChild(renderNextHero(next, enter));

      if (rest.length) {
        var more = el('div', { className: 'appointdash-portal__section' });
        more.appendChild(el('div', { className: 'appointdash-portal__section-head' }, [
          el('h3', { text: i18n.upcomingBookings || 'Coming up' }),
          el('span', { className: 'appointdash-portal__count', text: String(rest.length) }),
        ]));
        var timeline = el('div', { className: 'appointdash-portal__timeline' });
        rest.forEach(function (b) { timeline.appendChild(renderTimelineItem(b, false)); });
        more.appendChild(timeline);
        wrap.appendChild(more);
      }

      if (past.length) {
        var pastSec = el('div', { className: 'appointdash-portal__section' });
        pastSec.appendChild(el('div', { className: 'appointdash-portal__section-head' }, [
          el('h3', { text: i18n.pastBookings || 'Past' }),
        ]));
        var pastTimeline = el('div', { className: 'appointdash-portal__timeline' });
        past.slice(0, 4).forEach(function (b) {
          pastTimeline.appendChild(renderTimelineItem(b, true));
        });
        pastSec.appendChild(pastTimeline);
        wrap.appendChild(pastSec);
      }

      return wrap;
    }

    function renderBookingsSection() {
      var upcoming = upcomingList();
      var past = pastList();
      var wrap = el('div', { className: panelClassName(shouldAnimatePanel()) });

      [
        { key: 'upcoming', items: upcoming, title: i18n.upcomingBookings || 'Coming up', empty: i18n.noUpcoming || 'Nothing else scheduled.', past: false },
        { key: 'past', items: past, title: i18n.pastBookings || 'Past', empty: i18n.noPast || 'No past bookings yet.', past: true },
      ].forEach(function (section) {
        var sec = el('div', { className: 'appointdash-portal__section' });
        var heading = el('div', { className: 'appointdash-portal__section-head' });
        heading.appendChild(el('h3', { text: section.title }));
        if (!section.past && section.items.length) {
          heading.appendChild(el('span', { className: 'appointdash-portal__count', text: String(section.items.length) }));
        }
        sec.appendChild(heading);

        if (!section.items.length) {
          sec.appendChild(el('div', { className: 'appointdash-portal__empty' }, [
            el('p', { text: section.empty }),
          ]));
        } else {
          var timeline = el('div', { className: 'appointdash-portal__timeline' });
          section.items.forEach(function (b) {
            timeline.appendChild(renderTimelineItem(b, section.past));
          });
          sec.appendChild(timeline);
        }
        wrap.appendChild(sec);
      });

      return wrap;
    }

    function renderProfileSection() {
      var profile = portalState.profile || {};
      var wrap = el('div', { className: panelClassName(shouldAnimatePanel()) });
      var card = el('div', { className: 'appointdash-portal__profile-card' });

      var form = el('div', { className: 'appointdash-portal__form' });
      var nameRow = el('div', { className: 'appointdash-widget__form-row' });
      [
        { key: 'first_name', label: i18n.firstName || 'First name', value: profile.first_name || '', required: true },
        { key: 'last_name', label: i18n.lastName || 'Last name', value: profile.last_name || '', required: false },
      ].forEach(function (field) {
        var group = el('div', { className: 'appointdash-widget__form-group' });
        group.appendChild(fieldLabel('appointdash-profile-' + field.key, field.label, field.required));
        group.appendChild(el('input', { type: 'text', id: 'appointdash-profile-' + field.key, value: field.value }));
        nameRow.appendChild(group);
      });
      form.appendChild(nameRow);

      [
        { key: 'email', label: i18n.email || 'Email', type: 'email', value: profile.email || '', required: true },
        { key: 'phone', label: i18n.phone || 'Phone', type: 'tel', value: profile.phone || '', required: true },
      ].forEach(function (field) {
        var group = el('div', { className: 'appointdash-widget__form-group' });
        group.appendChild(fieldLabel('appointdash-profile-' + field.key, field.label, field.required));
        var inputAttrs = { type: field.type, id: 'appointdash-profile-' + field.key, value: field.value };
        if (field.required) {
          inputAttrs.required = 'required';
        }
        group.appendChild(el('input', inputAttrs));
        form.appendChild(group);
      });

      var tzGroup = el('div', { className: 'appointdash-widget__form-group' });
      tzGroup.appendChild(fieldLabel('appointdash-profile-timezone', i18n.timezone || 'Timezone', false));
      tzGroup.appendChild(timezoneSelect('appointdash-profile-timezone', profile.timezone || cfg.timezone));
      form.appendChild(tzGroup);

      if (lostPasswordUrl) {
        var resetBlock = el('div', { className: 'appointdash-portal__password-reset' });
        resetBlock.appendChild(el('h4', {
          className: 'appointdash-portal__password-reset-title',
          text: i18n.resetPassword || 'Reset password',
        }));
        resetBlock.appendChild(el('p', {
          className: 'appointdash-widget__help',
          text: i18n.resetPasswordHint || 'We’ll email you a link to choose a new password.',
        }));
        resetBlock.appendChild(el('a', {
          className: 'appointdash-btn appointdash-btn--outline',
          href: lostPasswordUrl,
          text: i18n.resetPassword || 'Reset password',
        }));
        form.appendChild(resetBlock);
      }

      form.appendChild(el('div', { className: 'appointdash-widget__actions' }, [
        el('button', {
          className: 'appointdash-btn appointdash-btn--primary',
          type: 'button',
          text: i18n.saveProfile || 'Save changes',
          disabled: portalState.saving,
          onClick: function () {
            portalState.saving = true;
            setMessage('', false);
            var selectedTz = document.getElementById('appointdash-profile-timezone').value || cfg.timezone;
            api('/customer/profile', {
              method: 'POST',
              body: {
                first_name: document.getElementById('appointdash-profile-first_name').value,
                last_name: document.getElementById('appointdash-profile-last_name').value,
                email: document.getElementById('appointdash-profile-email').value,
                phone: document.getElementById('appointdash-profile-phone').value,
                timezone: selectedTz,
              },
            }).then(function (data) {
              portalState.profile = data;
              portalState.saving = false;
              if (selectedTz) cfg.timezone = selectedTz;
              setMessage(i18n.profileSaved || 'Profile updated.', false);
              renderDashboard();
            }).catch(function (err) {
              portalState.saving = false;
              setMessage(err.message, true);
              renderDashboard();
            });
          },
        }),
      ]));

      card.appendChild(form);
      wrap.appendChild(card);
      return wrap;
    }


    function renderDashboard() {
      var profile = portalState.profile || {};
      var name = profile.display_name || profile.first_name || (i18n.myDashboard || 'My appointments');
      var count = upcomingList().length;
      var titles = {
        home: profile.first_name
          ? ((i18n.welcomeBack || 'Welcome back') + ', ' + profile.first_name)
          : (i18n.welcomeBack || 'Welcome back'),
        bookings: i18n.bookings || 'All bookings',
        profile: i18n.accountDetails || 'Account details',
      };
      var subs = {
        home: i18n.nextAppointment || 'Your next appointment',
        bookings: i18n.upcomingBookings || 'Coming up',
        profile: i18n.profileHint || 'Keep your details up to date for confirmations.',
      };

      var nodes = [];

      var topActions = el('div', { className: 'appointdash-portal__top-actions' });
      if (bookingPageUrl) {
        topActions.appendChild(el('a', {
          className: 'appointdash-btn appointdash-btn--primary appointdash-portal__book-btn',
          href: bookingPageUrl,
          html: '<span class="appointdash-btn__icon" aria-hidden="true">+</span><span>' + (i18n.bookNewAppointment || 'Book new appointment') + '</span>',
        }));
      }
      if (logoutUrl) {
        topActions.appendChild(el('a', {
          className: 'appointdash-btn appointdash-btn--outline appointdash-portal__logout',
          href: logoutUrl,
          text: i18n.logout || 'Log out',
        }));
      }

      nodes.push(el('div', { className: 'appointdash-portal__topbar' }, [
        el('div', { className: 'appointdash-portal__identity' }, [
          el('div', { className: 'appointdash-portal__avatar', text: initials(name) }),
          el('div', { className: 'appointdash-portal__brand-text' }, [
            el('div', { className: 'appointdash-portal__brand-name', text: name }),
            profile.email ? el('div', { className: 'appointdash-portal__brand-email', text: profile.email }) : null,
          ]),
        ]),
        topActions.childNodes.length ? topActions : null,
      ]));

      var nav = el('div', { className: 'appointdash-portal__nav', role: 'tablist' });
      [
        { key: 'home', label: i18n.home || 'Home', badge: '' },
        { key: 'bookings', label: i18n.bookings || 'All bookings', badge: count > 0 ? String(count) : '' },
        { key: 'profile', label: i18n.profile || 'Profile', badge: '' },
      ].forEach(function (item) {
        var kids = [el('span', { text: item.label })];
        if (item.badge) {
          kids.push(el('span', { className: 'appointdash-portal__nav-badge', text: item.badge }));
        }
        nav.appendChild(el('button', {
          className: 'appointdash-portal__nav-btn' + (portalState.tab === item.key ? ' is-active' : ''),
          type: 'button',
          role: 'tab',
          'aria-selected': portalState.tab === item.key ? 'true' : 'false',
          onClick: function () {
            portalState.tab = item.key;
            portalState.message = '';
            portalState.error = '';
            renderDashboard();
          },
        }, kids));
      });
      nodes.push(nav);

      nodes.push(el('div', { className: 'appointdash-portal__main-head' }, [
        el('h2', { className: 'appointdash-portal__main-title', text: titles[portalState.tab] || titles.home }),
        el('p', { className: 'appointdash-portal__main-sub', text: subs[portalState.tab] || '' }),
      ]));

      if (portalState.error) {
        nodes.push(el('div', {
          className: 'appointdash-widget__error appointdash-portal__flash',
          role: 'alert',
          text: portalState.error,
        }));
      } else if (portalState.message) {
        nodes.push(el('div', {
          className: 'appointdash-portal__notice appointdash-portal__flash',
          role: 'status',
          text: portalState.message,
        }));
      }

      if (portalState.tab === 'profile') nodes.push(renderProfileSection());
      else if (portalState.tab === 'bookings') nodes.push(renderBookingsSection());
      else nodes.push(renderHomeSection());

      renderPortalShell(nodes, 'appointdash-portal__card--dash');

      if (portalState.error || portalState.message) {
        scrollToPortalFlash();
      }

      var rescheduleModal = renderRescheduleModal();
      if (rescheduleModal) {
        container.appendChild(rescheduleModal);
      }
      var confirmModal = renderConfirmModal();
      if (confirmModal) {
        container.appendChild(confirmModal);
      }
      var detailsModal = renderDetailsModal();
      if (detailsModal) {
        container.appendChild(detailsModal);
      }
    }

    function bootLoggedIn() {
      renderPortalShell([
        el('div', { className: 'appointdash-portal__loader' }, [
          el('div', { className: 'appointdash-widget__spinner' }),
          el('p', { text: i18n.loading || 'Loading…' }),
        ]),
      ]);

      return Promise.all([
        api('/customer/profile'),
        api('/customer/bookings'),
      ]).then(function (results) {
        portalState.profile = results[0] || {};
        portalState.bookings = results[1] || { upcoming: [], past: [] };
        if (portalState.profile && portalState.profile.timezone) {
          cfg.timezone = portalState.profile.timezone;
        }
        portalState.tab = portalState.tab || 'home';
        renderDashboard();
      }).catch(function (err) {
        renderPortalShell([
          el('div', { className: 'appointdash-widget__error', text: err.message || i18n.error }),
        ]);
      });
    }

    if (container.getAttribute('data-logged-in') === '1') {
      bootLoggedIn();
    } else {
      renderAuthGate();
    }
  }

  document.addEventListener('DOMContentLoaded', function () {
    var widget = document.getElementById('appointdash-booking-widget');
    if (widget) initBookingWidget(widget);

    var portal = document.getElementById('appointdash-customer-portal');
    if (portal) initCustomerPortal(portal);
  });
})();
