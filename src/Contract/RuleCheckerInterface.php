<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Contract;

interface RuleCheckerInterface
{
    /**
     * $object is the evaluated element — checkers dispatch by testing membership (does a getter
     * for targetKey exist on $object / does targetKey resolve in $object's Classification Store)
     * rather than trusting a stored rule-level "targetType", since that field was removed.
     */
    public function supports(\Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface $rule, \Pimcore\Model\DataObject\Concrete $object): bool;

    /**
     * @throws \Portadesign\DataQualityBundle\Exception\RuleConfigurationException when the rule references a field/key that cannot be
     *                                     resolved against $object
     */
    public function check(\Pimcore\Model\DataObject\Concrete $object, \Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface $rule): bool;
}
