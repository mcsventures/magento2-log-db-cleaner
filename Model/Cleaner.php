<?php
declare(strict_types=1);

namespace Mconnect\LogDbCleaner\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Lock\LockManagerInterface;
use Mconnect\LogDbCleaner\Model\Target\TargetInterface;
use Psr\Log\LoggerInterface;

/**
 * Runs targets in preview (dry run) or execute mode. Execute mode shares one time budget
 * across all targets of the run and holds a lock so cron and CLI never run at the same time.
 */
class Cleaner
{
    private const LOCK_NAME = 'mconnect_log_db_cleaner';

    /**
     * @var Config
     */
    private $config;

    /**
     * @var LockManagerInterface
     */
    private $lockManager;

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * @param Config $config
     * @param LockManagerInterface $lockManager
     * @param LoggerInterface $logger
     */
    public function __construct(
        Config $config,
        LockManagerInterface $lockManager,
        LoggerInterface $logger
    ) {
        $this->config = $config;
        $this->lockManager = $lockManager;
        $this->logger = $logger;
    }

    /**
     * @param TargetInterface[] $targets
     * @return array code => preview result
     */
    public function preview(array $targets): array
    {
        $results = [];
        foreach ($targets as $target) {
            $results[$target->getCode()] = $target->preview();
        }
        return $results;
    }

    /**
     * @param TargetInterface[] $targets
     * @param string $source "cron" or "cli", written to the log
     * @return array code => execute result; targets not reached before the deadline are left out
     * @throws LocalizedException when another run holds the lock
     */
    public function execute(array $targets, string $source): array
    {
        if (!$this->lockManager->lock(self::LOCK_NAME, 0)) {
            throw new LocalizedException(__('Another cleanup run is in progress.'));
        }
        $results = [];
        try {
            $deadline = time() + $this->config->getTimeBudgetSeconds();
            foreach ($targets as $target) {
                $code = $target->getCode();
                if (time() >= $deadline) {
                    $this->logger->info(sprintf('[%s] %s: not started, time budget used up', $source, $code));
                    continue;
                }
                try {
                    $result = $target->execute($deadline);
                } catch (\Throwable $e) {
                    $this->logger->error(sprintf('[%s] %s: failed: %s', $source, $code, $e->getMessage()));
                    $result = [
                        'available' => true,
                        'removed' => 0,
                        'finished' => false,
                        'note' => 'error: ' . $e->getMessage(),
                    ];
                    $results[$code] = $result;
                    continue;
                }
                $results[$code] = $result;
                $this->logger->info(sprintf(
                    '[%s] %s: removed %d, %s, %s',
                    $source,
                    $code,
                    $result['removed'],
                    $result['finished'] ? 'finished' : 'stopped at time budget',
                    $result['note']
                ));
            }
        } finally {
            $this->lockManager->unlock(self::LOCK_NAME);
        }
        return $results;
    }
}
