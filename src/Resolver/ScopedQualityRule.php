<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Resolver;

/**
 * A rule of a scoped DataQualityConfiguration (a quality profile): the configuration's scope
 * objects are added to the rule's own dependent objects, so every downstream consumer (subset
 * filter, per-scope narrowing, workflow gates) sees the effective scope without knowing about
 * profiles. Everything else delegates to the stored rule, including its id.
 */
final class ScopedQualityRule implements \Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface
{
    /**
     * @param list<\Pimcore\Model\Element\AbstractElement> $scopeObjects
     */
    public function __construct(
        private readonly \Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface $rule,
        private readonly array $scopeObjects,
    ) {
    }

    public function getId(): ?string
    {
        return $this->rule->getId();
    }

    public function getDescription(): ?string
    {
        return $this->rule->getDescription();
    }

    /**
     * @return list<\Pimcore\Model\Element\AbstractElement>
     */
    public function getDependentObjects(): array
    {
        $merged = [];

        foreach ([...$this->scopeObjects, ...$this->rule->getDependentObjects()] as $object) {
            $merged[(int) $object->getId()] = $object;
        }

        return \array_values($merged);
    }

    public function getTargetKey(): ?string
    {
        return $this->rule->getTargetKey();
    }

    public function getRequirementLevel(): ?string
    {
        return $this->rule->getRequirementLevel();
    }

    public function getWeight(): ?float
    {
        return $this->rule->getWeight();
    }

    public function getActive(): ?bool
    {
        return $this->rule->getActive();
    }

    public function getMaxLength(): ?int
    {
        return \Portadesign\DataQualityBundle\Support\RuleConstraints::maxLength($this->rule);
    }
}
