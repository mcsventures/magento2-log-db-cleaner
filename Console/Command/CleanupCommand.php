<?php
declare(strict_types=1);

namespace Mconnect\LogDbCleaner\Console\Command;

use Magento\Framework\Console\Cli;
use Magento\Framework\Exception\LocalizedException;
use Mconnect\LogDbCleaner\Model\Cleaner;
use Mconnect\LogDbCleaner\Model\Config;
use Mconnect\LogDbCleaner\Model\TargetPool;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * bin/magento mconnect:cleanup [--execute] [--target=code]
 *
 * Without --execute: dry run for all targets (enabled or not), nothing is changed.
 * With --execute: runs enabled targets only, or exactly the --target given even if it is disabled.
 */
class CleanupCommand extends Command
{
    private const OPTION_EXECUTE = 'execute';
    private const OPTION_TARGET = 'target';

    /**
     * @var Config
     */
    private $config;

    /**
     * @var TargetPool
     */
    private $targetPool;

    /**
     * @var Cleaner
     */
    private $cleaner;

    /**
     * @param Config $config
     * @param TargetPool $targetPool
     * @param Cleaner $cleaner
     * @param string|null $name
     */
    public function __construct(
        Config $config,
        TargetPool $targetPool,
        Cleaner $cleaner,
        ?string $name = null
    ) {
        $this->config = $config;
        $this->targetPool = $targetPool;
        $this->cleaner = $cleaner;
        parent::__construct($name);
    }

    /**
     * @inheritDoc
     */
    protected function configure(): void
    {
        $this->setName('mconnect:cleanup')
            ->setDescription('Trim old report rows and oversized log files. Dry run unless --execute is given.')
            ->addOption(
                self::OPTION_EXECUTE,
                null,
                InputOption::VALUE_NONE,
                'Really delete. Without --target only enabled targets run.'
            )
            ->addOption(
                self::OPTION_TARGET,
                null,
                InputOption::VALUE_REQUIRED,
                'Run one target only (runs even if that target is disabled in settings)'
            );
    }

    /**
     * @inheritDoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $code = (string)$input->getOption(self::OPTION_TARGET);
        $execute = (bool)$input->getOption(self::OPTION_EXECUTE);
        $all = $this->targetPool->getAll();

        if ($code !== '') {
            $target = $this->targetPool->get($code);
            if ($target === null) {
                $output->writeln('<error>Unknown target "' . $code . '". Valid targets: '
                    . implode(', ', array_keys($all)) . '</error>');
                return Cli::RETURN_FAILURE;
            }
            $targets = [$code => $target];
        } elseif ($execute) {
            $targets = [];
            foreach ($all as $targetCode => $target) {
                if ($this->config->isTargetEnabled($targetCode)) {
                    $targets[$targetCode] = $target;
                }
            }
        } else {
            $targets = $all;
        }

        if (!$execute) {
            return $this->dryRun($targets, $output);
        }

        if (!$targets) {
            $output->writeln('No targets are enabled. Turn them on under Stores > Configuration > '
                . 'M-Connect Media > Log and DB Cleaner, or name one with --target.');
            return Cli::RETURN_SUCCESS;
        }

        $output->writeln('Running: ' . implode(', ', array_keys($targets))
            . ' (time budget ' . $this->config->getTimeBudgetSeconds() . ' s)');
        try {
            $results = $this->cleaner->execute($targets, 'cli');
        } catch (LocalizedException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');
            return Cli::RETURN_FAILURE;
        }

        $rows = [];
        foreach ($targets as $targetCode => $target) {
            if (!isset($results[$targetCode])) {
                $rows[] = [$targetCode, '-', 'not started, time budget used up', ''];
                continue;
            }
            $result = $results[$targetCode];
            if (!$result['available']) {
                $status = 'skipped';
            } else {
                $status = $result['finished'] ? 'finished' : 'stopped, run again';
            }
            $rows[] = [$targetCode, $result['removed'], $status, $result['note']];
        }
        $table = new Table($output);
        $table->setHeaders(['Target', 'Removed', 'Status', 'Note']);
        $table->setRows($rows);
        $table->render();
        $output->writeln('Details are in var/log/log_db_cleaner.log');

        return Cli::RETURN_SUCCESS;
    }

    /**
     * @param array $targets
     * @param OutputInterface $output
     * @return int
     */
    private function dryRun(array $targets, OutputInterface $output): int
    {
        $output->writeln('<comment>DRY RUN: nothing is deleted. Add --execute to delete.</comment>');
        $results = $this->cleaner->preview($targets);
        $rows = [];
        foreach ($targets as $targetCode => $target) {
            $result = $results[$targetCode];
            $rows[] = [
                $targetCode,
                $this->config->isTargetEnabled($targetCode) ? 'yes' : 'no',
                $this->config->getKeepDays($targetCode),
                $result['available'] ? $result['count'] : 'skipped',
                $result['size'],
                $result['note'],
            ];
        }
        $table = new Table($output);
        $table->setHeaders(['Target', 'Enabled', 'Keep days', 'Would remove', 'Current size', 'Note']);
        $table->setRows($rows);
        $table->render();
        $output->writeln('Cron runs only when general/enabled is Yes, and only for targets with Enabled = yes.');

        return Cli::RETURN_SUCCESS;
    }
}
