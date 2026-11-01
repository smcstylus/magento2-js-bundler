/**
 * SMCstylus_JsBundler – module list collector (storefront side).
 *
 * The tag is printed only when the URL carries a valid signed collect token. When the page has settled it reports
 * the RequireJS modules defined on it to the admin window that opened this popup.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-js-bundler
 */
(function () {
    'use strict';

    var tag = document.currentScript,
        cfg = tag && tag.dataset,
        QUIET = 2000,
        LIMIT = 45000,
        started = Date.now(),
        lastScript = Date.now();

    if (!cfg || !cfg.origin || !window.opener || window.opener === window) {
        return;
    }

    new MutationObserver(function (records) {
        records.forEach(function (r) {
            Array.prototype.forEach.call(r.addedNodes, function (n) {
                if (n.nodeName === 'SCRIPT') {
                    lastScript = Date.now();
                    n.addEventListener('load', function () {
                        lastScript = Date.now();
                    });
                }
            });
        });
    }).observe(document, {childList: true, subtree: true});

    function context() {
        return window.require && window.require.s && window.require.s.contexts && window.require.s.contexts._;
    }

    // Static URL of a module as a path relative to frontend/<theme>/<locale>/; anything else is sent as is and
    // refused by the server.
    function relative(url) {
        var marker = '/frontend/' + cfg.theme + '/' + cfg.locale + '/',
            at = url.indexOf(marker);

        return at >= 0 && url.indexOf('/static/') >= 0 ? url.slice(at + marker.length).split(/[?#]/)[0] : url;
    }

    function modules() {
        var ctx = context(), out = {};

        Object.keys(ctx ? ctx.defined : {}).forEach(function (name) {
            var text = name.indexOf('text!') === 0;

            if (!/^(text!)?[A-Za-z0-9_\-.\/]+$/.test(name) || name.indexOf('..') >= 0) {
                return;
            }
            try {
                out[name] = relative(window.require.toUrl(text ? name.slice(5) : name + '.js'));
            } catch (e) {
                // a name RequireJS cannot turn into a URL is not a file
            }
        });

        return out;
    }

    // Guest add to cart on product pages (no variant is chosen, so a configurable product simply fails to add).
    function addToCart() {
        var form = document.getElementById('product_addtocart_form'), data, key, url;

        if (cfg.pageType !== 'product' || cfg.customer === '1' || !form) {
            return Promise.resolve(false);
        }
        data = new FormData(form);
        if (!data.get('form_key')) {
            key = document.cookie.match(/(?:^|; )form_key=([^;]+)/);
            if (key) {
                data.set('form_key', decodeURIComponent(key[1]));
            }
        }

        // The page URL carries the collect token: sending it along keeps tracking modules silent for this request too.
        url = new URL(form.action, location.href);
        url.searchParams.set('smcjsb', new URLSearchParams(location.search).get('smcjsb') || '');

        return fetch(url.href, {
            method: 'POST',
            body: data,
            credentials: 'same-origin',
            headers: {'X-Requested-With': 'XMLHttpRequest'}
        }).then(function (r) {
            return r.ok;
        }, function () {
            return false;
        });
    }

    function report(added, snapshot) {
        window.opener.postMessage({
            type: 'smcjsb',
            step: parseInt(new URLSearchParams(location.search).get('smcjsbs'), 10),
            pageType: cfg.pageType,
            theme: cfg.theme,
            locale: cfg.locale,
            customer: cfg.customer === '1',
            quote: cfg.quote,
            added: added,
            modules: snapshot
        }, cfg.origin);
    }

    // Settled: page loaded, no new script for QUIET ms and nothing still loading in RequireJS.
    function wait() {
        var ctx = context(), pending = ctx ? Object.keys(ctx.registry).length : 0;

        if (document.readyState === 'complete' && Date.now() - lastScript >= QUIET
            && (!pending || Date.now() - started > LIMIT)
        ) {
            return finish();
        }
        setTimeout(wait, 250);
    }

    function finish() {
        var snapshot = modules();

        addToCart().then(function (added) {
            report(added, snapshot);
        });
    }

    setTimeout(wait, 250);
}());
