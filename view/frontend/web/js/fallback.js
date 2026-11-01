/**
 * SMCstylus_JsBundler – bundle fallback (plain script, loaded right after require.js, before mixins.js).
 *
 * When a smcjsbundler/bundle-* file cannot be used (404, SRI mismatch, timeout), its modules are taken out of the
 * RequireJS bundles map and the ones still waiting are loaded one by one. Each bundle is dropped once, so each
 * module is retried at most once, and modules that are already defined (or have their definition) are left alone.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-js-bundler
 */
(function (requirejs) {
    'use strict';

    var ctx = requirejs && requirejs.s && requirejs.s.contexts && requirejs.s.contexts._,
        prefix = 'smcjsbundler/bundle-',
        prevOnError,
        prevScriptError,
        prevNodeCreated;

    if (!ctx) {
        return;
    }

    /**
     * Our bundle id that holds a module, or null.
     *
     * @param {String} id
     * @returns {String|null}
     */
    function bundleOf(id) {
        var bundles = ctx.config.bundles || {},
            name;

        for (name in bundles) {
            if (Object.prototype.hasOwnProperty.call(bundles, name) && name.indexOf(prefix) === 0
                && bundles[name].indexOf(id) !== -1
            ) {
                return name;
            }
        }

        return null;
    }

    /**
     * Stops using a bundle and loads its waiting modules individually.
     *
     * @param {String} bundle
     */
    function dropBundle(bundle) {
        var ids = ctx.config.bundles[bundle] || [],
            unmap = {},
            waiting = ids.filter(function (id) {
                var mod = ctx.registry[id];

                return mod && !mod.inited && !Object.prototype.hasOwnProperty.call(ctx.defined, id);
            });

        delete ctx.config.bundles[bundle];
        // RequireJS keeps its own reverse map of bundles; mapping the ids to '' (falsy) means "no bundle".
        unmap[''] = ids;
        ctx.configure({bundles: unmap});
        delete ctx.config.bundles[''];

        if (window.console) {
            window.console.warn('SMCstylus JsBundler: ' + bundle + ' could not be used, loading its modules one by one');
        }
        waiting.forEach(function (id) {
            // undef keeps the listeners of modules waiting for this one; skipMap avoids the mixins! rewrite.
            requirejs.undef(id);
            ctx.makeRequire(null, {skipMap: true})([id]);
        });
    }

    /**
     * True when Magento applies SRI on this page, i.e. the bundle's own config script was loaded with integrity.
     * That script has run already (it defines the mapping that led here), so this does not depend on parse order.
     *
     * @param {String} url - bundle URL (.../smcjsbundler/bundle-<type>.<hash>.js)
     * @returns {Boolean}
     */
    function sriPage(url) {
        var match = /^(.*\/smcjsbundler\/)bundle-([a-z]+)\.[0-9a-f]{8}\.js$/.exec(url.split('?')[0]),
            configPrefix = match ? match[1] + 'requirejs-config-' + match[2] + '.' : null,
            scripts = document.querySelectorAll('script[integrity][src]'),
            i;

        for (i = 0; configPrefix && i < scripts.length; i++) {
            if (scripts[i].src.split('?')[0].indexOf(configPrefix) === 0) {
                return true;
            }
        }

        return false;
    }

    // SRI pages: Magento's window.sriHashes may not exist yet when the first module (hence the common bundle) is
    // requested. The bundle hash comes with the bundle's config file (built server side, SRI-checked itself);
    // set it on the RequireJS node. Chained after Magento_Csp/js/sri.js, never overriding an integrity it set.
    prevNodeCreated = ctx.config.onNodeCreated;
    ctx.config.onNodeCreated = function (node, config, moduleName, url) {
        var bundle = bundleOf(moduleName),
            hashes = ctx.config.config && ctx.config.config.smcjsbundler && ctx.config.config.smcjsbundler.sri;

        if (prevNodeCreated) {
            prevNodeCreated.apply(this, arguments);
        }
        if (bundle && hashes && hashes[bundle] && !node.getAttribute('integrity') && sriPage(url)) {
            node.setAttribute('integrity', hashes[bundle]);
            node.setAttribute('crossorigin', 'anonymous');
        }
    };

    // Script error of a bundle file (404, blocked by SRI): handled before RequireJS reports it for one module only.
    prevScriptError = ctx.onScriptError;
    ctx.onScriptError = function (evt) {
        var node = evt && (evt.currentTarget || evt.srcElement),
            id = node && node.getAttribute && node.getAttribute('data-requiremodule'),
            bundle = id ? bundleOf(id) : null;

        if (bundle) {
            dropBundle(bundle);

            return undefined;
        }

        return prevScriptError.apply(this, arguments);
    };

    // Errors that still reach RequireJS (timeouts when waitSeconds is set, script errors from elsewhere).
    prevOnError = requirejs.onError;
    requirejs.onError = function (err) {
        var ids = err && (err.requireType === 'timeout' || err.requireType === 'scripterror') ? err.requireModules || [] : [],
            owners = ids.map(bundleOf);

        owners.filter(function (bundle, i) {
            return bundle && owners.indexOf(bundle) === i;
        }).forEach(dropBundle);

        // Anything not from our bundles keeps the previous handling.
        return !ids.length || owners.indexOf(null) !== -1 ? prevOnError.apply(this, arguments) : undefined;
    };
}(window.requirejs));
