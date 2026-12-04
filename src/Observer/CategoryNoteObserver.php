<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Observer;

#[\Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag('quality.observer')]
final class CategoryNoteObserver extends \Portadesign\DataQualityBundle\Observer\AbstractQualityNoteObserver
{
    private const string CLASS_NAME = 'Category';

    protected function getScope(\Portadesign\DataQualityBundle\Event\QualityThresholdCrossedEvent $event): ?\Pimcore\Model\DataObject\Concrete
    {
        $scopeObject = $event->getScopeObject();

        return $scopeObject->getClassName() === self::CLASS_NAME ? $scopeObject : null;
    }

    protected function getScopeLabel(): string
    {
        return 'category';
    }
}
