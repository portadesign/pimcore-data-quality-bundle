<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Tests\EventSubscriber;

final class QualityStateDeletionSubscriberTest extends \PHPUnit\Framework\TestCase
{
    private \Portadesign\DataQualityBundle\Tests\Fixture\InMemoryQualityScoreStateRepository $repository;

    private \Portadesign\DataQualityBundle\Tests\Fixture\RecordingQualityIndexRefresher $refresher;

    protected function setUp(): void
    {
        $this->repository = new \Portadesign\DataQualityBundle\Tests\Fixture\InMemoryQualityScoreStateRepository();
        $this->refresher = new \Portadesign\DataQualityBundle\Tests\Fixture\RecordingQualityIndexRefresher();
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function unsavedObjectIds(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-1];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('unsavedObjectIds')]
    public function testDeletedObjectWithoutAPositiveIdTouchesNeitherRowsNorIndex(int $objectId): void
    {
        $this->repository->seed(7, 'channel', $objectId, mandatoryComplete: true);

        $this->subscriber($this->repository)->onPostDelete($this->event($objectId));

        self::assertSame([], $this->refresher->refreshedByIdIds);
        self::assertSame(['channel:' . $objectId => true], $this->repository->completeness(7));
    }

    public function testProductsThatUsedTheDeletedObjectAreReindexedAndOnlyItsRowsAreDeleted(): void
    {
        $this->repository->seed(7, 'channel', 500, mandatoryComplete: true);
        $this->repository->seed(8, 'channel', 500, mandatoryComplete: false);
        $this->repository->seed(8, 'channel', 501, mandatoryComplete: true);
        $this->repository->seed(9, 'channel', 501, mandatoryComplete: true);

        $this->subscriber($this->repository)->onPostDelete($this->event(500));

        self::assertSame([7, 8], $this->refresher->refreshedByIdIds);
        self::assertSame([], $this->repository->completeness(7));
        self::assertSame(['channel:501' => true], $this->repository->completeness(8));
        self::assertSame(['channel:501' => true], $this->repository->completeness(9));
    }

    public function testRepositoryFailureIsLoggedWithTheObjectIdAndNotPropagated(): void
    {
        $failure = new \RuntimeException('database gone');
        $repository = $this->createStub(\Portadesign\DataQualityBundle\Contract\QualityScoreStateRepositoryInterface::class);
        $repository->method('deleteStatesOfObject')->willThrowException($failure);

        $logger = $this->createMock(\Psr\Log\LoggerInterface::class);
        $logger->expects(self::once())
            ->method('error')
            ->with(
                self::anything(),
                self::identicalTo(['objectId' => 500, 'message' => 'database gone', 'exception' => $failure]),
            );

        $this->subscriber($repository, $logger)->onPostDelete($this->event(500));

        self::assertSame([], $this->refresher->refreshedByIdIds);
    }

    public function testIndexRefresherFailureIsLoggedAndNotPropagated(): void
    {
        $this->repository->seed(7, 'channel', 500, mandatoryComplete: true);
        $failure = new \RuntimeException('queue down');
        $refresher = $this->createStub(\Portadesign\DataQualityBundle\Contract\QualityIndexRefresherInterface::class);
        $refresher->method('refreshIds')->willThrowException($failure);

        $logger = $this->createMock(\Psr\Log\LoggerInterface::class);
        $logger->expects(self::once())->method('error');

        $subscriber = new \Portadesign\DataQualityBundle\EventSubscriber\QualityStateDeletionSubscriber($this->repository, $refresher, $logger);
        $subscriber->onPostDelete($this->event(500));

        self::assertSame([], $this->repository->completeness(7));
    }

    private function subscriber(
        \Portadesign\DataQualityBundle\Contract\QualityScoreStateRepositoryInterface $repository,
        ?\Psr\Log\LoggerInterface $logger = null,
    ): \Portadesign\DataQualityBundle\EventSubscriber\QualityStateDeletionSubscriber {
        return new \Portadesign\DataQualityBundle\EventSubscriber\QualityStateDeletionSubscriber(
            $repository,
            $this->refresher,
            $logger ?? $this->createStub(\Psr\Log\LoggerInterface::class),
        );
    }

    private function event(int $objectId): \Pimcore\Event\Model\DataObjectEvent
    {
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();
        $object->setId($objectId);

        return new \Pimcore\Event\Model\DataObjectEvent($object);
    }
}
