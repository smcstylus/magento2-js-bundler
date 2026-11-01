<?php
/**
 * SMCstylus_JsBundler – writes Subresource Integrity hashes into Magento's SRI store.
 *
 * Same format as Magento\Csp HashGenerator (sha256-<base64>), saved per area through the SRI repository pool, so
 * Magento_Csp emits the integrity attribute for these paths.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-js-bundler
 */

declare(strict_types=1);

namespace SMCstylus\JsBundler\Model\Sri;

use Magento\Csp\Model\SubresourceIntegrity\HashGenerator;
use Magento\Csp\Model\SubresourceIntegrityFactory;
use Magento\Csp\Model\SubresourceIntegrityRepositoryPool;

class Writer
{
    public function __construct(
        private readonly SubresourceIntegrityRepositoryPool $pool,
        private readonly SubresourceIntegrityFactory $integrityFactory,
        private readonly HashGenerator $hashGenerator
    ) {
    }

    /** "sha256-<base64>" of the content, as Magento_Csp computes it. */
    public function hashFor(string $content): string
    {
        return $this->hashGenerator->generate($content);
    }

    /**
     * @param string $area frontend|adminhtml
     * @param array<string, string> $relativeToHashBase64 path relative to pub/static => "sha256-<base64>"
     */
    public function write(string $area, array $relativeToHashBase64): bool
    {
        $bunch = [];
        foreach ($relativeToHashBase64 as $path => $hash) {
            $bunch[] = $this->integrityFactory->create(['data' => ['path' => (string)$path, 'hash' => $hash]]);
        }
        return $this->pool->get($area)->saveBunch($bunch);
    }
}
