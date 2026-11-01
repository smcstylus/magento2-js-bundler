<?php
/**
 * SMCstylus_JsBundler – builds the bundles at the end of setup:static-content:deploy; never fails the deploy.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-js-bundler
 */

declare(strict_types=1);

namespace SMCstylus\JsBundler\Plugin;

use Magento\Deploy\Service\DeployStaticContent;
use Psr\Log\LoggerInterface;
use SMCstylus\JsBundler\Model\Builder;
use SMCstylus\JsBundler\Model\Staleness;
use Symfony\Component\Console\Output\ConsoleOutput;

class AfterStaticDeploy
{
    public function __construct(
        private readonly Builder $builder,
        private readonly Staleness $staleness,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @param DeployStaticContent $subject
     * @param mixed $result
     * @param array $options
     * @return mixed the untouched result of the deploy
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterDeploy(DeployStaticContent $subject, $result, array $options = [])
    {
        if (!empty($options['refresh-content-version-only'])) {
            return $result;
        }
        try {
            $errors = $this->builder->build()['errors'];
            $problem = $errors ? implode('; ', $errors) : null;
        } catch (\Throwable $e) {
            $problem = $e->getMessage();
        }
        if ($problem !== null) {
            $message = 'JS Bundler: bundles were not built (' . $problem . '). Pages load without bundles; run '
                . 'bin/magento smcjsbundler:build.';
            // Each report is independent: a failing console or log write must not suppress the admin notice.
            foreach ([
                fn () => $this->staleness->notice(Staleness::TITLE_FAILED, $message),
                fn () => $this->logger->warning($message),
                fn () => (new ConsoleOutput())->getErrorOutput()->writeln('<comment>' . $message . '</comment>'),
            ] as $report) {
                try {
                    $report();
                } catch (\Throwable $e) {
                    // Reporting must not fail the deploy either.
                }
            }
        }
        try {
            if ($problem === null) {
                $this->staleness->clear(Staleness::TITLE_FAILED);
            }
            $this->staleness->notify();
        } catch (\Throwable $e) {
            // Reporting must not fail the deploy either.
        }

        return $result;
    }
}
