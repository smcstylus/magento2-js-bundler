<?php
/**
 * SMCstylus_JsBundler – bin/magento smcjsbundler:build.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-js-bundler
 */

declare(strict_types=1);

namespace SMCstylus\JsBundler\Console\Command;

use SMCstylus\JsBundler\Model\Builder;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class Build extends Command
{
    public function __construct(private readonly Builder $builder, ?string $name = null)
    {
        parent::__construct($name);
    }

    protected function configure(): void
    {
        $this->setName('smcjsbundler:build')
            ->setDescription('Builds the JS Bundler bundles for the deployed frontend themes and locales')
            ->addOption('theme', null, InputOption::VALUE_REQUIRED, 'Only this theme, e.g. Vendor/theme')
            ->addOption('locale', null, InputOption::VALUE_REQUIRED, 'Only this locale, e.g. fr_FR');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $theme = $input->getOption('theme');
        $locale = $input->getOption('locale');
        if (($theme !== null && !preg_match(\SMCstylus\JsBundler\Model\PageType::THEME_RE, (string)$theme))
            || ($locale !== null && !preg_match(\SMCstylus\JsBundler\Model\PageType::LOCALE_RE, (string)$locale))
        ) {
            $output->writeln('<error>Invalid --theme or --locale.</error>');
            return Command::FAILURE;
        }
        try {
            $result = $this->builder->build($theme, $locale);
        } catch (\Throwable $e) {
            $result = ['errors' => [$e->getMessage()]];
        }
        $errors = $result['errors'];
        unset($result['errors']);
        foreach ($result as $t => $locales) {
            foreach ($locales as $l => $types) {
                foreach ($types as $type => $info) {
                    $output->writeln(sprintf('%s %s %s: %d modules, %d bytes, %d skipped', $t, $l, $type,
                        $info['modules'], $info['size'], count($info['skipped'])));
                }
            }
        }
        foreach ($errors as $error) {
            $output->writeln('<error>' . $error . '</error>');
        }

        return $errors ? Command::FAILURE : Command::SUCCESS;
    }
}
