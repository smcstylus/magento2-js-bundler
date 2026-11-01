<?php
/**
 * SMCstylus_JsBundler – page type of a frontend action.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-js-bundler
 */

declare(strict_types=1);

namespace SMCstylus\JsBundler\Model;

class PageType
{
    /** Theme path (Vendor/theme) and locale shapes accepted everywhere a pair is read or written. */
    public const THEME_RE = '#^[A-Za-z0-9_\-]+/[A-Za-z0-9_\-]+$#';
    public const LOCALE_RE = '/^[a-z]{2}_[A-Z]{2}$/';

    private const MAP = [
        'cms_index_index' => 'cms',
        'cms_page_view' => 'cms',
        'catalog_category_view' => 'category',
        'catalog_product_view' => 'product',
        'checkout_cart_index' => 'cart',
        'checkout_index_index' => 'checkout',
    ];

    /** Page type of a full action name; null for every other page (common bundle only). */
    public static function fromAction(string $fullActionName): ?string
    {
        return self::MAP[$fullActionName] ?? null;
    }
}
