<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Search;

/**
 * Generic Data Index offers no public API to re-index one element without saving it; this is the
 * only class touching its @internal queue services, so a breaking upgrade surfaces here.
 */
final readonly class GenericDataIndexQualityRefresher implements \Portadesign\DataQualityBundle\Contract\QualityIndexRefresherInterface
{
    private const BATCH_SIZE = 1000;

    private const PRODUCT_INDEX = 'Product';

    public function __construct(
        private \Pimcore\Bundle\GenericDataIndexBundle\Service\SearchIndex\IndexQueueServiceInterface $indexQueueService,
        private \Pimcore\Bundle\GenericDataIndexBundle\Repository\IndexQueueRepository $indexQueueRepository,
        private \Pimcore\Bundle\GenericDataIndexBundle\Service\SearchIndex\IndexQueue\QueueMessagesDispatcher $queueMessagesDispatcher,
        private \Pimcore\Bundle\GenericDataIndexBundle\Service\SearchIndex\IndexQueue\SynchronousProcessingServiceInterface $synchronousProcessing,
    ) {
    }

    public function refresh(\Pimcore\Model\DataObject\Concrete $object): void
    {
        \Pimcore\Model\DataObject\Service::useInheritedValues(
            inheritValues: true,
            fn: fn () => $this->indexQueueService
                ->updateIndexQueue(
                    $object,
                    \Pimcore\Bundle\GenericDataIndexBundle\Enum\SearchIndex\IndexQueueOperation::UPDATE->value,
                    processSynchronously: $this->synchronousProcessing->isEnabled(),
                    enqueueRelatedItems: false,
                )
                ->commit(),
        );

        $this->queueMessagesDispatcher->dispatchQueueMessages();
    }

    /**
     * Only queues the ids, in batches, without loading the products; a messenger worker indexes them.
     */
    public function refreshIds(array $productIds): void
    {
        $productIds = \array_values(\array_unique($productIds));

        if ($productIds === []) {
            return;
        }

        foreach (\array_chunk($productIds, self::BATCH_SIZE) as $batch) {
            $this->indexQueueRepository->enqueueByItemList(
                \array_map(static fn (int $id): \Pimcore\Bundle\GenericDataIndexBundle\Model\SearchIndex\HitData => new \Pimcore\Bundle\GenericDataIndexBundle\Model\SearchIndex\HitData(
                    id: (string) $id,
                    elementType: \Pimcore\Bundle\GenericDataIndexBundle\Enum\SearchIndex\ElementType::DATA_OBJECT->value,
                    index: self::PRODUCT_INDEX,
                ), $batch),
                \Pimcore\Bundle\GenericDataIndexBundle\Enum\SearchIndex\IndexQueueOperation::UPDATE,
                (int) \floor(\microtime(as_float: true) * 1000),
            );
        }

        $this->queueMessagesDispatcher->dispatchQueueMessages();
    }
}
