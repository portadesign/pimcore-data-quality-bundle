<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Contract;

interface QualityObserverInterface
{
    public function onThresholdReached(\Portadesign\DataQualityBundle\Event\QualityThresholdCrossedEvent $event): void;

    public function onThresholdLost(\Portadesign\DataQualityBundle\Event\QualityThresholdCrossedEvent $event): void;
}
