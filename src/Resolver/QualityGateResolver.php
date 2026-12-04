<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Resolver;

class QualityGateResolver
{
    /**
     * @return list<\Portadesign\DataQualityBundle\Contract\QualityGateConfigurationInterface>
     */
    public function loadActiveGates(string $targetClassName): array
    {
        $listing = new \Pimcore\Model\DataObject\DataQualityConfiguration\Listing();
        $listing->setCondition('targetClass = ?', [$targetClassName]);

        $gates = [];

        foreach ($listing->getObjects() as $configuration) {
            if (! $configuration instanceof \Pimcore\Model\DataObject\DataQualityConfiguration) {
                continue;
            }

            foreach ($configuration->getGates() ?? [] as $gate) {
                if ($gate instanceof \Portadesign\DataQualityBundle\Contract\QualityGateConfigurationInterface && $gate->getActive() === true) {
                    $gates[] = $gate;
                }
            }
        }

        return $gates;
    }
}
