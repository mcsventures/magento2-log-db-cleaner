<?php
declare(strict_types=1);

namespace Mconnect\LogDbCleaner\Model\Config\Backend;

use Magento\Cron\Model\ScheduleFactory;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Registry;

/**
 * Refuses to save a cron expression Magento's cron could not parse.
 */
class CronExpr extends Value
{
    /**
     * @var ScheduleFactory
     */
    private $scheduleFactory;

    /**
     * @param Context $context
     * @param Registry $registry
     * @param ScopeConfigInterface $config
     * @param TypeListInterface $cacheTypeList
     * @param ScheduleFactory $scheduleFactory
     * @param AbstractResource|null $resource
     * @param AbstractDb|null $resourceCollection
     * @param array $data
     */
    public function __construct(
        Context $context,
        Registry $registry,
        ScopeConfigInterface $config,
        TypeListInterface $cacheTypeList,
        ScheduleFactory $scheduleFactory,
        ?AbstractResource $resource = null,
        ?AbstractDb $resourceCollection = null,
        array $data = []
    ) {
        $this->scheduleFactory = $scheduleFactory;
        parent::__construct($context, $registry, $config, $cacheTypeList, $resource, $resourceCollection, $data);
    }

    /**
     * @return $this
     * @throws LocalizedException
     */
    public function beforeSave()
    {
        $value = trim((string)$this->getValue());
        if ($value === '') {
            $value = '30 3 * * *';
        }
        $parts = preg_split('#\s+#', $value, -1, PREG_SPLIT_NO_EMPTY);
        if (count($parts) !== 5) {
            throw new LocalizedException(
                __('The cron expression must have 5 parts (minute hour day month weekday), for example 30 3 * * *.')
            );
        }
        $schedule = $this->scheduleFactory->create();
        $samples = ['30', '03', '15', '06', '1'];
        try {
            foreach ($parts as $i => $part) {
                $schedule->matchCronExpression($part, $samples[$i]);
            }
        } catch (\Exception $e) {
            throw new LocalizedException(__('Invalid cron expression "%1": %2', $value, $e->getMessage()));
        }
        $this->setValue(implode(' ', $parts));
        return parent::beforeSave();
    }
}
