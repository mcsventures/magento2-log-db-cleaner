<?php
declare(strict_types=1);

namespace Mconnect\LogDbCleaner\Model\Target;

/**
 * Report events (report_event)
 */
class ReportEvent extends AbstractTableTarget
{
    /**
     * @inheritDoc
     */
    public function getCode(): string
    {
        return 'report_event';
    }

    /**
     * @inheritDoc
     */
    public function getLabel(): string
    {
        return 'Report events (report_event)';
    }

    /**
     * @inheritDoc
     */
    protected function getTable(): string
    {
        return 'report_event';
    }

    /**
     * @inheritDoc
     */
    protected function getIdColumn(): string
    {
        return 'event_id';
    }

    /**
     * @inheritDoc
     */
    protected function getDateColumn(): string
    {
        return 'logged_at';
    }
}
