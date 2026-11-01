<?php
/**
 * SMCstylus_JsBundler – Bundle planner.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-js-bundler
 */

declare(strict_types=1);

namespace SMCstylus\JsBundler\Model;

class Planner
{
    private const CHECKOUT = 'checkout';

    public function __construct(private readonly Config $config)
    {
    }

    /**
     * Splits the per-type lists into one common bundle and one bundle per type, no module twice.
     * A module is common when at least $threshold enabled non-checkout types use it (0 = all of them); checkout never
     * contributes to or receives the common set by usage, but its bundle drops modules the common bundle already has.
     *
     * @param array<string, array<string,string>> $typeLists page type => {name: path}
     * @param string[] $enabledTypes
     * @param int $threshold
     * @return array<string, array<string,string>> 'common' plus one entry per enabled type with a list
     */
    public function plan(array $typeLists, array $enabledTypes, int $threshold): array
    {
        $types = array_values(array_filter($enabledTypes, static fn($t) => isset($typeLists[$t])));
        $counting = array_values(array_diff($types, [self::CHECKOUT]));
        $need = $threshold > 0 ? $threshold : count($counting);

        $count = $paths = [];
        foreach ($counting as $t) {
            foreach ($typeLists[$t] as $name => $path) {
                $count[$name] = ($count[$name] ?? 0) + 1;
                $paths[$name] ??= $path;
            }
        }
        $common = [];
        foreach ($count as $name => $n) {
            if ($need > 0 && $n >= $need) {
                $common[$name] = $paths[$name];
            }
        }
        // Includes need a known path: taken from any collected list, unknown names are skipped.
        foreach ($this->config->includes() as $name) {
            $path = $paths[$name] ?? null;
            foreach ($typeLists as $list) {
                $path ??= $list[$name] ?? null;
            }
            if ($path !== null) {
                $common[$name] = $path;
            }
        }

        $plan = ['common' => $common];
        foreach ($types as $t) {
            $plan[$t] = array_diff_key($typeLists[$t], $common);
        }
        return $plan;
    }
}
