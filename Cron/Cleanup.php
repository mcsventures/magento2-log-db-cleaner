<?php
declare(strict_types=1);

namespace Mconnect\LogDbCleaner\Cron;

use Magento\Framework\Exception\LocalizedException;
use Mconnect\LogDbCleaner\Model\Cleaner;
use Mconnect\LogDbCleaner\Model\Config;
use Mconnect\LogDbCleaner\Model\TargetPool;
use Psr\Log\LoggerInterface;

/**
 * Daily cleanup. Does nothing unless general/enabled is on, and runs only enabled targets.
 */
class Cleanup
{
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
     * @var LoggerInterface
     */
    private $logger;

    /**
     * @param Config $config
     * @param TargetPool $targetPool
     * @param Cleaner $cleaner
     * @param LoggerInterface $logger
     */
    public function __construct(
        Config $config,
        TargetPool $targetPool,
        Cleaner $cleaner,
        LoggerInterface $logger
    ) {
        $this->config = $config;
        $this->targetPool = $targetPool;
        $this->cleaner = $cleaner;
        $this->logger = $logger;
    }

    /**
     * @return void
     */
    public function execute(): void
    {
        if (!$this->config->isEnabled()) {
            return;
        }
        $targets = [];
        foreach ($this->targetPool->getAll() as $code => $target) {
            if ($this->config->isTargetEnabled($code)) {
                $targets[$code] = $target;
            }
        }
        if (!$targets) {
            return;
        }
        try {
            $this->cleaner->execute($targets, 'cron');
        } catch (LocalizedException $e) {
            $this->logger->info('[cron] skipped: ' . $e->getMessage());
        }
    }
}
