<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Tests\EventSubscriber;

final class QualityThresholdEventSubscriberTest extends \PHPUnit\Framework\TestCase
{
    public function testAllObserversAreInvokedOnThresholdReached(): void
    {
        $first = $this->createMock(\Portadesign\DataQualityBundle\Contract\QualityObserverInterface::class);
        $first->expects(self::once())->method('onThresholdReached');
        $first->expects(self::never())->method('onThresholdLost');

        $second = $this->createMock(\Portadesign\DataQualityBundle\Contract\QualityObserverInterface::class);
        $second->expects(self::once())->method('onThresholdReached');
        $second->expects(self::never())->method('onThresholdLost');

        $logger = $this->createStub(\Psr\Log\LoggerInterface::class);

        $subscriber = new \Portadesign\DataQualityBundle\EventSubscriber\QualityThresholdEventSubscriber([$first, $second], $logger);
        $subscriber->onThresholdCrossed($this->makeEvent('reached'));
    }

    public function testAllObserversAreInvokedOnThresholdLost(): void
    {
        $first = $this->createMock(\Portadesign\DataQualityBundle\Contract\QualityObserverInterface::class);
        $first->expects(self::once())->method('onThresholdLost');
        $first->expects(self::never())->method('onThresholdReached');

        $logger = $this->createStub(\Psr\Log\LoggerInterface::class);

        $subscriber = new \Portadesign\DataQualityBundle\EventSubscriber\QualityThresholdEventSubscriber([$first], $logger);
        $subscriber->onThresholdCrossed($this->makeEvent('lost'));
    }

    public function testOneObserverThrowingDoesNotPreventOthersFromBeingCalledAndIsLogged(): void
    {
        $broken = $this->createMock(\Portadesign\DataQualityBundle\Contract\QualityObserverInterface::class);
        $broken->expects(self::once())->method('onThresholdReached')->willThrowException(new \RuntimeException('boom'));

        $healthy = $this->createMock(\Portadesign\DataQualityBundle\Contract\QualityObserverInterface::class);
        $healthy->expects(self::once())->method('onThresholdReached');

        $logger = $this->createMock(\Psr\Log\LoggerInterface::class);
        $logger->expects(self::once())->method('error');

        $subscriber = new \Portadesign\DataQualityBundle\EventSubscriber\QualityThresholdEventSubscriber([$broken, $healthy], $logger);

        // Must not bubble up into the product save path that dispatched the event.
        $subscriber->onThresholdCrossed($this->makeEvent('reached'));
    }

    private function makeEvent(string $direction): \Portadesign\DataQualityBundle\Event\QualityThresholdCrossedEvent
    {
        $product = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();
        $scopeObject = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();
        $scopeObject->setId(1);

        return new \Portadesign\DataQualityBundle\Event\QualityThresholdCrossedEvent(
            object: $product,
            scopeObject: $scopeObject,
            direction: $direction,
            score: 100.0,
        );
    }
}
