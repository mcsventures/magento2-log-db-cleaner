<?php
declare(strict_types=1);

namespace Mconnect\LogDbCleaner\Model\Target;

/**
 * Recently viewed products (report_viewed_product_index)
 */
class ViewedProductIndex extends AbstractTableTarget
{
    /**
     * @inheritDoc
     */
    public function getCode(): string
    {
        return 'report_viewed_product_index';
    }

    /**
     * @inheritDoc
     */
    public function getLabel(): string
    {
        return 'Recently viewed products (report_viewed_product_index)';
    }

    /**
     * @inheritDoc
     */
    protected function getTable(): string
    {
        return 'report_viewed_product_index';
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
