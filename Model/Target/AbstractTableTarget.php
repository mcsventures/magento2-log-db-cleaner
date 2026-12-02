<?php
declare(strict_types=1);

namespace Mconnect\LogDbCleaner\Model\Target;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Mconnect\LogDbCleaner\Model\Config;

/**
 * Deletes rows older than keep_days from one table, 1,000 rows at a time by primary key.
 */
abstract class AbstractTableTarget implements TargetInterface
{
    public const BATCH_SIZE = 1000;

    /**
     * @var ResourceConnection
     */
    private $resource;

    /**
     * @var Config
     */
    private $config;

    /**
     * @var DateTime
     */
    private $date;

    /**
     * @param ResourceConnection $resource
     * @param Config $config
     * @param DateTime $date
     */
    public function __construct(
        ResourceConnection $resource,
        Config $config,
        DateTime $date
    ) {
        $this->resource = $resource;
        $this->config = $config;
        $this->date = $date;
    }

    /**
     * Table name without prefix.
     *
     * @return string
     */
    abstract protected function getTable(): string;

    /**
     * @return string
     */
    abstract protected function getIdColumn(): string;

    /**
     * Timestamp column compared against the cut-off date.
     *
     * @return string
     */
    abstract protected function getDateColumn(): string;

    /**
     * @inheritDoc
     */
    public function preview(): array
    {
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName($this->getTable());
        $missing = $this->checkSchema($connection, $table);
        if ($missing !== '') {
            return ['available' => false, 'count' => 0, 'size' => '-', 'note' => $missing];
        }
        $cutoff = $this->getCutoff();
        $select = $connection->select()
            ->from($table, ['cnt' => new \Zend_Db_Expr('COUNT(*)')])
            ->where($connection->quoteIdentifier($this->getDateColumn()) . ' < ?', $cutoff);

        return [
            'available' => true,
            'count' => (int)$connection->fetchOne($select),
            'size' => $this->formatBytes($this->getTableSize($connection, $table)),
            'note' => 'older than ' . $cutoff . ' UTC',
        ];
    }

    /**
     * @inheritDoc
     */
    public function execute(int $deadline): array
    {
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName($this->getTable());
        $missing = $this->checkSchema($connection, $table);
        if ($missing !== '') {
            return ['available' => false, 'removed' => 0, 'finished' => true, 'note' => $missing];
        }
        $cutoff = $this->getCutoff();
        $idColumn = $connection->quoteIdentifier($this->getIdColumn());
        $dateColumn = $connection->quoteIdentifier($this->getDateColumn());
        $removed = 0;
        $lastId = 0;
        $finished = false;

        while (time() < $deadline) {
            $select = $connection->select()
                ->from($table, [$this->getIdColumn()])
                ->where($idColumn . ' > ?', $lastId)
                ->where($dateColumn . ' < ?', $cutoff)
                ->order($this->getIdColumn() . ' ASC')
                ->limit(self::BATCH_SIZE);
            $ids = $connection->fetchCol($select);
            if (!$ids) {
                $finished = true;
                break;
            }
            $removed += (int)$connection->delete($table, [$idColumn . ' IN (?)' => $ids]);
            $lastId = (int)end($ids);
        }

        return [
            'available' => true,
            'removed' => $removed,
            'finished' => $finished,
            'note' => 'rows older than ' . $cutoff . ' UTC',
        ];
    }

    /**
     * Empty string when table and columns exist, otherwise the reason to skip.
     *
     * @param AdapterInterface $connection
     * @param string $table
     * @return string
     */
    private function checkSchema(AdapterInterface $connection, string $table): string
    {
        if (!$connection->isTableExists($table)) {
            return 'table ' . $table . ' does not exist, skipped';
        }
        foreach ([$this->getIdColumn(), $this->getDateColumn()] as $column) {
            if (!$connection->tableColumnExists($table, $column)) {
                return 'column ' . $table . '.' . $column . ' does not exist, skipped';
            }
        }
        return '';
    }

    /**
     * @return string
     */
    private function getCutoff(): string
    {
        $days = $this->config->getKeepDays($this->getCode());
        return $this->date->gmtDate('Y-m-d H:i:s', $this->date->gmtTimestamp() - $days * 86400);
    }

    /**
     * Data plus index size from information_schema. An estimate for InnoDB.
     *
     * @param AdapterInterface $connection
     * @param string $table
     * @return int
     */
    private function getTableSize(AdapterInterface $connection, string $table): int
    {
        return (int)$connection->fetchOne(
            'SELECT DATA_LENGTH + INDEX_LENGTH FROM information_schema.TABLES'
            . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$table]
        );
    }

    /**
     * @param int $bytes
     * @return string
     */
    protected function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $size = (float)$bytes;
        $i = 0;
        while ($size >= 1024 && $i < count($units) - 1) {
            $size /= 1024;
            $i++;
        }
        return round($size, 1) . ' ' . $units[$i];
    }
}
