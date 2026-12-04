<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Contract;

/**
 * A checker that can say why a check failed (e.g. "1,245 / 1,000 characters in cs"), shown next
 * to the check in the report. Called only after check() returned false.
 */
interface ExplainingRuleCheckerInterface extends \Portadesign\DataQualityBundle\Contract\RuleCheckerInterface
{
    public function explain(\Pimcore\Model\DataObject\Concrete $object, \Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface $rule): ?string;
}
