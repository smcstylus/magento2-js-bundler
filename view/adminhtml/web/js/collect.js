/**
 * SMCstylus_JsBundler – Collect page: drives the storefront popup and hands the lists to the admin controllers.
 *
 * Messages count only when they come from the popup window itself and from a store origin of this installation;
 * the token is appended only to addresses on those origins.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-js-bundler
 */
define([], function () {
    'use strict';

    var TYPES = ['cms', 'category', 'product', 'cart', 'checkout'],
        STEP_TIMEOUT = 90000;

    return function (config, element) {
        var $ = function (selector) {
                return element.querySelector(selector);
            },
            log = $('#smcjsb-log'),
            running = false,
            L = config.labels;

        function say(text, bad) {
            var li = document.createElement('li');

            li.textContent = text;
            if (bad) {
                li.style.color = '#b00';
            }
            log.appendChild(li);
        }

        function post(url, data) {
            var body = new URLSearchParams();

            Object.keys(data).forEach(function (k) {
                body.set(k, data[k]);
            });
            body.set('form_key', window.FORM_KEY);

            return fetch(url, {
                method: 'POST',
                body: body,
                credentials: 'same-origin',
                headers: {'X-Requested-With': 'XMLHttpRequest'}
            }).then(function (r) {
                // An ended admin session answers with a redirect to the login page or HTML instead of JSON;
                // JSON error bodies (403 etc.) stay readable for the callers.
                if (r.redirected) {
                    throw new Error(L.session);
                }

                return r.json().catch(function () {
                    throw new Error(L.session);
                });
            });
        }

        function start() {
            return post(config.startUrl, {store_id: $('#smcjsb-store').value, origin: window.location.origin});
        }

        function parseLines(text) {
            return text.split(/\r?\n/).map(function (line) {
                var m = line.trim().match(/^(\S+)\s+(\S+)$/);

                return m ? {type: m[1], url: m[2]} : null;
            }).filter(function (row) {
                return row && TYPES.indexOf(row.type) >= 0;
            });
        }

        function origin(url) {
            try {
                return new URL(url).origin;
            } catch (e) {
                return '';
            }
        }

        $('#smcjsb-propose').addEventListener('click', function () {
            start().then(function (r) {
                if (!r.ok) {
                    return say(r.error, true);
                }
                $('#smcjsb-urls').value = r.urls.map(function (u) {
                    return u.type + ' ' + u.url;
                }).join('\n');
            });
        });

        $('#smcjsb-run').addEventListener('click', function () {
            // The popup must open inside the click, before any request, or browsers block it.
            var popup, session, steps, lists = {}, quotes = {}, added = false, token;

            if (running) {
                return;
            }
            popup = window.open('about:blank', 'smcjsb', 'width=1100,height=800');
            if (!popup) {
                return say(L.blocked, true);
            }
            running = true;
            log.innerHTML = '';
            say(L.run);

            function waitFor(step, expectedType) {
                return new Promise(function (resolve) {
                    var timer, poll;

                    function end(result) {
                        clearTimeout(timer);
                        clearInterval(poll);
                        window.removeEventListener('message', onMessage);
                        resolve(result);
                    }

                    function onMessage(event) {
                        var d = event.data;

                        if (event.source !== popup || session.origins.indexOf(event.origin) < 0 || !d
                            || d.type !== 'smcjsb' || d.step !== step) {
                            return;
                        }
                        end(d);
                    }

                    window.addEventListener('message', onMessage);
                    timer = setTimeout(function () {
                        end({error: L.timeout});
                    }, STEP_TIMEOUT);
                    poll = setInterval(function () {
                        if (popup.closed) {
                            end({error: L.closed});
                        }
                    }, 500);
                });
            }

            function visit(row, index) {
                var sep = row.url.indexOf('?') >= 0 ? '&' : '?';

                popup.location.href = row.url + sep + 'smcjsb=' + encodeURIComponent(token) + '&smcjsbs=' + index;

                return waitFor(index, row.type).then(function (d) {
                    var count;

                    if (d.error) {
                        say(row.type + ' ' + row.url + ': ' + d.error, true);
                        return;
                    }
                    if (d.theme !== session.theme || d.locale !== session.locale || d.pageType !== row.type) {
                        say(row.type + ' ' + row.url + ': ' + L.mismatch, true);
                        return;
                    }
                    if (d.quote) {
                        quotes[d.quote] = true;
                    }
                    added = added || d.added;
                    if (row.type === 'product' && d.customer) {
                        say(L.customer, true);
                    }
                    if (row.type === 'cart' && !d.quote) {
                        say(row.url + ': ' + L.nocart, true);
                        return;
                    }
                    lists[row.type] = lists[row.type] || {};
                    Object.keys(d.modules).forEach(function (name) {
                        lists[row.type][name] = d.modules[name];
                    });
                    count = Object.keys(d.modules).length;
                    say(row.type + ' ' + row.url + ': ' + count);
                });
            }

            function save(type) {
                return post(config.saveUrl, {
                    token: token,
                    type: type,
                    theme: session.theme,
                    locale: session.locale,
                    modules: JSON.stringify(lists[type])
                }).then(function (r) {
                    var rejected = r.ok ? Object.keys(r.rejected) : [];

                    if (!r.ok) {
                        return say(type + ': ' + r.error, true);
                    }
                    say(type + ': ' + r.saved + ' modules saved, ' + rejected.length + ' rejected'
                        + (rejected.length ? ' (' + rejected.slice(0, 8).map(function (n) {
                            return n + ' ' + r.rejected[n];
                        }).join(', ') + (rejected.length > 8 ? ', ...' : '') + ')' : ''), r.saved === 0);
                });
            }

            start().then(function (r) {
                var rows, chain;

                if (!r.ok) {
                    throw new Error(r.error);
                }
                session = r;
                token = r.token;
                rows = parseLines($('#smcjsb-urls').value);
                steps = rows.length ? rows : r.urls;
                steps = steps.filter(function (row) {
                    var ok = session.origins.indexOf(origin(row.url)) >= 0;

                    if (!ok) {
                        say(row.url + ': ' + L.foreign, true);
                    }
                    return ok;
                });
                if (!steps.length) {
                    throw new Error(L.noneUrls);
                }
                chain = Promise.resolve();
                steps.forEach(function (row, i) {
                    chain = chain.then(function () {
                        return popup.closed ? undefined : visit(row, i);
                    });
                });
                // A product was added but no later step saw the cart: one more look so the guest cart can be deleted.
                return chain.then(function () {
                    var cart = steps.filter(function (row) {
                        return row.type === 'cart';
                    })[0] || {type: 'cart', url: steps[0].url.replace(/^(https?:\/\/[^/]+\/).*$/, '$1checkout/cart/')};

                    if (added && !Object.keys(quotes).length && !popup.closed) {
                        return visit(cart, steps.length);
                    }
                });
            }).then(function () {
                var chain = Promise.resolve();

                Object.keys(lists).forEach(function (type) {
                    if (Object.keys(lists[type]).length) {
                        chain = chain.then(function () {
                            return save(type);
                        });
                    }
                });

                return chain;
            }).catch(function (e) {
                say(String(e && e.message || e), true);
            }).then(function () {
                // Always, also after an aborted run: delete the guest cart the popup created.
                if (!token) {
                    return;
                }

                return post(config.saveUrl, {token: token, finish: 1, quotes: JSON.stringify(Object.keys(quotes))})
                    .then(function (r) {
                        say(r.ok ? r.deleted + ' test cart(s) deleted.' : r.error, !r.ok);
                    }).catch(function (e) {
                        say(String(e && e.message || e), true);
                    });
            }).then(function () {
                if (!popup.closed) {
                    popup.close();
                }
                running = false;
                say(L.done);
            });
        });
    };
});
