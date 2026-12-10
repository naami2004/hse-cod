/* HSE-COD — application scripts (no build step, no dependencies). */
(function () {
    'use strict';

    var THEME_STORAGE_KEY = 'hse.theme';
    var THEME_COOKIE = 'hse_theme';
    var THEMES = ['classic', 'night', 'modern', 'mint', 'dashdark'];
    var root = document.documentElement;

    /* Cookie helpers ------------------------------------------------------- */

    function readCookie(name) {
        var match = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'));
        return match ? decodeURIComponent(match[1]) : null;
    }

    function writeCookie(name, value) {
        var maxAge = 60 * 60 * 24 * 365;
        document.cookie = name + '=' + encodeURIComponent(value) +
            '; Path=/; Max-Age=' + maxAge + '; SameSite=Lax';
    }

    function readTheme() {
        var stored = null;
        try {
            stored = window.localStorage.getItem(THEME_STORAGE_KEY);
        } catch (error) {
            stored = null;
        }
        if (THEMES.indexOf(stored) === -1) {
            stored = readCookie(THEME_COOKIE);
        }
        return THEMES.indexOf(stored) === -1 ? null : stored;
    }

    /* Theme ---------------------------------------------------------------- */

    function syncThemeButtons(theme) {
        var currentIconClass = null;
        var currentLabel = null;

        document.querySelectorAll('[data-theme-value]').forEach(function (item) {
            var active = item.dataset.themeValue === theme;
            item.setAttribute('aria-pressed', active ? 'true' : 'false');
            item.setAttribute('aria-checked', active ? 'true' : 'false');

            if (active) {
                currentLabel = item.dataset.themeLabel || null;
                var icons = item.querySelectorAll('i');
                for (var i = 0; i < icons.length; i++) {
                    if (icons[i].classList.contains('hse-theme-check')) {
                        continue;
                    }
                    for (var j = 0; j < icons[i].classList.length; j++) {
                        var token = icons[i].classList[j];
                        if (token.indexOf('bi-') === 0 && token !== 'bi-check' && token !== 'bi-check2') {
                            currentIconClass = token;
                            break;
                        }
                    }
                    if (currentIconClass) {
                        break;
                    }
                }
            }
        });

        if (currentIconClass) {
            document.querySelectorAll('[data-theme-current-icon]').forEach(function (icon) {
                icon.className = 'bi ' + currentIconClass;
                var toggle = icon.parentElement;
                if (toggle && currentLabel) {
                    toggle.setAttribute('title', currentLabel);
                }
            });
        }
    }

    function applyTheme(theme, persist) {
        if (THEMES.indexOf(theme) === -1) {
            return;
        }
        root.setAttribute('data-theme', theme);
        syncThemeButtons(theme);

        if (persist) {
            try {
                window.localStorage.setItem(THEME_STORAGE_KEY, theme);
            } catch (error) {
                /* private mode: cookie only */
            }
            writeCookie(THEME_COOKIE, theme);
            notifyThemeEndpoint(theme);
        }
    }

    function notifyThemeEndpoint(theme) {
        var holder = document.querySelector('[data-theme-endpoint]');
        var endpoint = holder ? holder.getAttribute('data-theme-endpoint') : null;
        var token = document.querySelector('meta[name="csrf-token"]');
        if (!endpoint || !token || !window.fetch) {
            return;
        }
        var body = new FormData();
        body.append('_token', token.getAttribute('content'));
        body.append('theme', theme);
        window.fetch(endpoint, {
            method: 'POST',
            body: body,
            credentials: 'same-origin',
            headers: { Accept: 'application/json' }
        }).catch(function () {
            /* Theme stays applied locally; the server sync can fail silently. */
        });
    }

    function initTheme() {
        var theme = readTheme();
        if (theme) {
            applyTheme(theme, false);
        }

        document.querySelectorAll('[data-theme-value]').forEach(function (button) {
            button.addEventListener('click', function () {
                applyTheme(button.dataset.themeValue, true);
            });
        });
    }

    /* Language ------------------------------------------------------------- */

    function initLocaleSwitchers() {
        document.querySelectorAll('[data-auto-submit-select]').forEach(function (select) {
            select.addEventListener('change', function () {
                if (select.form) {
                    select.form.requestSubmit ? select.form.requestSubmit() : select.form.submit();
                }
            });
        });
    }

    /* Sidebar -------------------------------------------------------------- */

    function initSidebar() {
        var sidebar = document.getElementById('appSidebar');
        if (!sidebar) {
            return;
        }

        sidebar.querySelectorAll('a.nav-link').forEach(function (link) {
            link.addEventListener('click', function () {
                var instance = window.bootstrap && window.bootstrap.Offcanvas
                    ? window.bootstrap.Offcanvas.getInstance(sidebar)
                    : null;
                if (instance) {
                    instance.hide();
                }
            });
        });
    }

    /* Character counter ---------------------------------------------------- */

    function initCharCounters() {
        document.querySelectorAll('[data-counter-for]').forEach(function (output) {
            var field = document.getElementById(output.dataset.counterFor);
            if (!field) {
                return;
            }
            var template = output.dataset.counterTemplate || ':count / :max';
            var max = field.getAttribute('maxlength');

            function render() {
                var count = Array.from(field.value).length;
                output.textContent = template
                    .replace(':count', String(count))
                    .replace(':max', String(max || ''));
                output.classList.toggle('is-near-limit', !!max && count > max * 0.9 && count < max);
                output.classList.toggle('is-at-limit', !!max && count >= max);
            }

            field.addEventListener('input', render);
            render();
        });
    }

    /* Forms ---------------------------------------------------------------- */

    function initSubmitOnce() {
        document.querySelectorAll('form[data-submit-once]').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                if (form.dataset.submitting === 'true') {
                    event.preventDefault();
                    return;
                }
                form.dataset.submitting = 'true';
                form.setAttribute('aria-busy', 'true');

                form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (button) {
                    button.disabled = true;
                });

                form.querySelectorAll('.spinner-border').forEach(function (spinner) {
                    spinner.classList.remove('d-none');
                });

                var label = form.getAttribute('data-submitting-label');
                var text = form.querySelector('.btn-label');
                if (label && text) {
                    text.textContent = label;
                }
            });
        });
    }

    function initErrorSummary() {
        var summary = document.querySelector('[data-error-summary]');
        if (summary) {
            summary.focus();
        }
    }

    /* AJAX helper ---------------------------------------------------------- */

    function csrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    /**
     * Calls a JSON endpoint and resolves with the parsed architecture §5.3 envelope.
     * Rejects with { status, payload } so callers can render field errors.
     */
    function ajax(url, options) {
        var settings = options || {};
        var headers = Object.assign(
            { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            settings.headers || {}
        );

        if (settings.method && settings.method !== 'GET') {
            headers['X-CSRF-TOKEN'] = csrfToken();
        }

        return window.fetch(url, {
            method: settings.method || 'GET',
            body: settings.body || null,
            credentials: 'same-origin',
            headers: headers
        }).then(function (response) {
            return response.json().catch(function () {
                return null;
            }).then(function (payload) {
                if (!response.ok) {
                    return Promise.reject({ status: response.status, payload: payload });
                }
                return payload;
            });
        });
    }

    window.hse = {
        ajax: ajax,
        applyTheme: applyTheme,
        csrfToken: csrfToken
    };

    /* Scroll restoration --------------------------------------------------- */

    var SCROLL_STORAGE_PREFIX = 'hse.scroll:';

    function initScrollRestoration() {
        var storageKey = SCROLL_STORAGE_PREFIX + window.location.pathname;
        var userInteracted = false;
        var scrollRestoreOptOut = false;
        var saveTimer = null;

        function saveScrollPosition() {
            /* An opt-out click/submit must not be undone by the throttled
               save or by beforeunload firing just after the removal. */
            if (scrollRestoreOptOut) {
                removeScrollPosition();
                return;
            }
            try {
                window.sessionStorage.setItem(storageKey, String(window.pageYOffset || 0));
            } catch (error) {
                /* Private mode / quota: restoration is best-effort only. */
            }
        }

        function removeScrollPosition() {
            scrollRestoreOptOut = true;
            try {
                window.sessionStorage.removeItem(storageKey);
            } catch (error) {
                /* Private mode / quota: nothing to clean up. */
            }
        }

        function restoreScrollPosition() {
            /* Never fight a manual scroll, an anchor target, or an error summary. */
            if (userInteracted || window.location.hash || document.querySelector('[data-error-summary]')) {
                return;
            }
            var stored = null;
            try {
                stored = window.sessionStorage.getItem(storageKey);
            } catch (error) {
                stored = null;
            }
            var y = parseInt(stored, 10);
            if (!isFinite(y) || y <= 0) {
                return;
            }
            /* The browser clamps scrollTo() to the current document height. */
            window.scrollTo(0, y);
        }

        if ('scrollRestoration' in window.history) {
            window.history.scrollRestoration = 'manual';
        }

        /* Save continuously (throttled) so the zone is known before any
           click/submit, without enumerating buttons. Query is ignored so
           ?page=N pagination restores the same zone. */
        window.addEventListener('scroll', function () {
            if (saveTimer !== null) {
                return;
            }
            saveTimer = window.setTimeout(function () {
                saveTimer = null;
                saveScrollPosition();
            }, 100);
        }, { passive: true });

        window.addEventListener('beforeunload', saveScrollPosition);

        /* Any manual interaction cancels the late (load) restore. */
        ['wheel', 'touchmove', 'keydown'].forEach(function (type) {
            window.addEventListener(type, function () {
                userInteracted = true;
            }, { passive: true });
        });

        /* Opt-out: data-no-scroll-restore on a form or link clears the
           stored position for this pathname; the next load starts at the
           top (or at the error summary on validation errors). */
        document.addEventListener('submit', function (event) {
            if (event.target && event.target.hasAttribute &&
                event.target.hasAttribute('data-no-scroll-restore')) {
                removeScrollPosition();
            }
        }, true);

        document.addEventListener('click', function (event) {
            var target = event.target;
            if (target && target.closest && target.closest('[data-no-scroll-restore]')) {
                removeScrollPosition();
            }
        }, true);

        if (window.requestAnimationFrame) {
            window.requestAnimationFrame(restoreScrollPosition);
        } else {
            restoreScrollPosition();
        }

        /* Re-apply on full load (late images/layout can shift positions),
           unless the user has scrolled in the meantime. */
        if (document.readyState !== 'complete') {
            window.addEventListener('load', restoreScrollPosition);
        }
    }

    /* Setup wizard toggles ----------------------------------------------- */

    function initWizardToggles() {
        var controls = document.querySelectorAll('[data-wizard-toggle], [data-wizard-targets]');
        if (!controls.length) {
            return;
        }

        function setPanelVisible(panel, visible) {
            panel.classList.toggle('d-none', !visible);
            if (visible) {
                panel.removeAttribute('hidden');
            } else {
                panel.setAttribute('hidden', '');
            }
        }

        function syncCheckbox(control) {
            var target = control.getAttribute('data-wizard-targets') || control.getAttribute('data-wizard-toggle');
            if (!target) {
                return;
            }
            document.querySelectorAll('[data-wizard-panel]').forEach(function (panel) {
                if (panel.getAttribute('data-wizard-panel') === target && !panel.hasAttribute('data-wizard-panel-value')) {
                    setPanelVisible(panel, control.checked);
                }
            });
        }

        function syncRadioGroup(name) {
            var checked = null;
            controls.forEach(function (control) {
                if (control.name === name && control.type === 'radio' && control.checked) {
                    checked = control;
                }
            });
            document.querySelectorAll('[data-wizard-panel]').forEach(function (panel) {
                if (panel.getAttribute('data-wizard-panel') !== name) {
                    return;
                }
                var value = panel.getAttribute('data-wizard-panel-value');
                setPanelVisible(panel, !!checked && (value === null || value === checked.value));
            });
        }

        var radioGroups = {};
        controls.forEach(function (control) {
            control.addEventListener('change', function () {
                if (control.type === 'radio') {
                    syncRadioGroup(control.name);
                } else if (control.type === 'checkbox') {
                    syncCheckbox(control);
                }
            });
            if (control.type === 'radio' && control.name) {
                radioGroups[control.name] = true;
            } else if (control.type === 'checkbox') {
                syncCheckbox(control);
            }
        });
        Object.keys(radioGroups).forEach(syncRadioGroup);
    }

    /* Boot ----------------------------------------------------------------- */

    function boot() {
        initScrollRestoration();
        initTheme();
        initLocaleSwitchers();
        initSidebar();
        initCharCounters();
        initSubmitOnce();
        initErrorSummary();
        initWizardToggles();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
