<?php
declare(strict_types=1);

namespace Mconnect\LogDbCleaner\Model\Target;

/**
 * Recently compared products (report_compared_product_index)
 */
class ComparedProductIndex extends AbstractTableTarget
{
    /**
     * @inheritDoc
     */
    public function getCode(): string
    {
        return 'report_compared_product_index';
    }

    /**
     * @inheritDoc
     */
    public function getLabel(): string
    {
        return 'Recently compared products (report_compared_product_index)';
    }

    /**
     * @inheritDoc
     */
    protected function getTable(): string
    {
        return 'report_compared_product_index';
    }

    /**
     * @inheritDoc
     */
    protected function getIdColumn(): string
    {
        return 'index_id';
    }

    /**
     * @inheritDoc
     */
    protected function getDateColumn(): string
    {
        return 'added_at';
    }
}
