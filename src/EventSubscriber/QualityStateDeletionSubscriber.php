<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\EventSubscriber;

final readonly class QualityStateDeletionSubscriber implements \Symfony\Component\EventDispatcher\EventSubscriberInterface
{
    public function __construct(
        private \Portadesign\DataQualityBundle\Contract\QualityScoreStateRepositoryInterface $stateRepository,
        private \Portadesign\DataQualityBundle\Contract\QualityIndexRefresherInterface $indexRefresher,
        private \Psr\Log\LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            \Pimcore\Event\DataObjectEvents::POST_DELETE => ['onPostDelete', 10],
        ];
    }

    public function onPostDelete(\Pimcore\Event\Model\DataObjectEvent $event): void
    {
        $objectId = (int) $event->getObject()->getId();

        if ($objectId <= 0) {
            return;
        }

        try {
            $this->indexRefresher->refreshIds($this->stateRepository->deleteStatesOfObject($objectId));
        } catch (\Throwable $exception) {
            $this->logger->error('QualityStateDeletionSubscriber: failed deleting quality rows of deleted object {objectId} or re-indexing the products using it: {message}', [
                'objectId' => $objectId,
                'message' => $exception->getMessage(),
                'exception' => $exception,
            ]);
        }
    }
}
