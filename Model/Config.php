<?php
declare(strict_types=1);

namespace Mconnect\LogDbCleaner\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * Reads the module settings. All settings are global (default scope).
 */
class Config
{
    public const SECTION = 'mconnect_log_db_cleaner';

    /**
     * @var ScopeConfigInterface
     */
    private $scopeConfig;

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(ScopeConfigInterface $scopeConfig)
    {
        $this->scopeConfig = $scopeConfig;
    }

    /**
     * Master switch for the cron job.
     *
     * @return bool
     */
    public function isEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::SECTION . '/general/enabled');
    }

    /**
     * Seconds one run may spend deleting before it stops.
     *
     * @return int
     */
    public function getTimeBudgetSeconds(): int
    {
        $value = (int)$this->scopeConfig->getValue(self::SECTION . '/general/time_budget_seconds');
        return $value > 0 ? $value : 120;
    }

    /**
     * @param string $code
     * @return bool
     */
    public function isTargetEnabled(string $code): bool
    {
        return $this->scopeConfig->isSetFlag(self::SECTION . '/' . $code . '/enabled');
    }

    /**
     * Days of data to keep. Never less than 1.
     *
     * @param string $code
     * @return int
     */
    public function getKeepDays(string $code): int
    {
        $value = (int)$this->scopeConfig->getValue(self::SECTION . '/' . $code . '/keep_days');
        return $value > 0 ? $value : 1;
    }

    /**
     * Size in MB above which a log file gets rotated.
     *
     * @return int
     */
    public function getLogMaxMb(): int
    {
        $value = (int)$this->scopeConfig->getValue(self::SECTION . '/log_files/max_mb');
        return $value > 0 ? $value : 100;
    }
}
