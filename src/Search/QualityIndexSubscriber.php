<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Search;

final readonly class QualityIndexSubscriber implements \Symfony\Component\EventDispatcher\EventSubscriberInterface
{
    public const FIELD = 'dataQuality';

    public function __construct(
        private \Portadesign\DataQualityBundle\Contract\QualityScoreStateRepositoryInterface $stateRepository,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            \Pimcore\Bundle\GenericDataIndexBundle\Event\DataObject\UpdateIndexDataEvent::class => 'onUpdateIndexData',
            \Pimcore\Bundle\GenericDataIndexBundle\Event\DataObject\ExtractMappingEvent::class => 'onExtractMapping',
        ];
    }

    public function onUpdateIndexData(\Pimcore\Bundle\GenericDataIndexBundle\Event\DataObject\UpdateIndexDataEvent $event): void
    {
        $object = $event->getElement();

        if (! $object instanceof \Pimcore\Model\DataObject\Product) {
            return;
        }

        $customFields = $event->getCustomFields();
        $customFields[self::FIELD] = $this->indexData((int) $object->getId());
        $event->setCustomFields($customFields);
    }

    public function onExtractMapping(\Pimcore\Bundle\GenericDataIndexBundle\Event\DataObject\ExtractMappingEvent $event): void
    {
        if ($event->getClassDefinition()->getName() !== 'Product') {
            return;
        }

        $properties = [];

        foreach (\Portadesign\DataQualityBundle\Support\QualityScopeLists::fieldNames() as $fieldName) {
            $properties[$fieldName] = ['type' => 'integer'];
        }

        $mapping = $event->getCustomFieldsMapping();
        $mapping[self::FIELD] = ['properties' => $properties];
        $event->setCustomFieldsMapping($mapping);
    }

    /**
     * @return array<string, list<int>>
     */
    public function indexData(int $objectId): array
    {
        return \Portadesign\DataQualityBundle\Support\QualityScopeLists::fromStates($this->stateRepository->findStates($objectId));
    }
}
