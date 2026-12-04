<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\EventSubscriber;

final class QualityThresholdEventSubscriber implements \Symfony\Component\EventDispatcher\EventSubscriberInterface
{
    /**
     * @param iterable<\Portadesign\DataQualityBundle\Contract\QualityObserverInterface> $observers
     */
    public function __construct(
        #[\Symfony\Component\DependencyInjection\Attribute\TaggedIterator('quality.observer')]
        private readonly iterable $observers,
        private readonly \Psr\Log\LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            \Portadesign\DataQualityBundle\Event\QualityThresholdCrossedEvent::class => 'onThresholdCrossed',
        ];
    }

    public function onThresholdCrossed(\Portadesign\DataQualityBundle\Event\QualityThresholdCrossedEvent $event): void
    {
        foreach ($this->observers as $observer) {
            try {
                match ($event->getDirection()) {
                    'reached' => $observer->onThresholdReached($event),
                    'lost' => $observer->onThresholdLost($event),
                    default => null,
                };
            } catch (\Throwable $exception) {
                // One broken observer must never stop the others or bubble up into the
                // product save path.
                $this->logger->error('Quality observer {observer} failed while handling a threshold-{direction} event: {message}', [
                    'observer' => $observer::class,
                    'direction' => $event->getDirection(),
                    'message' => $exception->getMessage(),
                    'exception' => $exception,
                ]);
            }
        }
    }
}
