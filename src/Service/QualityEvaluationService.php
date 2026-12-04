<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Service;

final class QualityEvaluationService
{
    /**
     * @param iterable<\Portadesign\DataQualityBundle\Contract\RuleCheckerInterface> $ruleCheckers
     */
    public function __construct(
        #[\Symfony\Component\DependencyInjection\Attribute\TaggedIterator('quality.rule_checker')]
        private readonly iterable $ruleCheckers,
        private readonly \Portadesign\DataQualityBundle\Resolver\QualityConfigurationResolver $resolver,
        private readonly \Portadesign\DataQualityBundle\Contract\ClassificationStoreKeyResolverInterface $classificationStoreKeyResolver,
        private readonly int $classificationStoreId,
        /** @var iterable<\Portadesign\DataQualityBundle\Contract\TargetKeyOptionsContributorInterface> */
        #[\Symfony\Component\DependencyInjection\Attribute\AutowireIterator('quality.target_key_options')]
        private readonly iterable $targetKeyContributors = [],
    ) {
    }

    /**
     * Single-scope convenience, called by QualityGateEvaluator; see evaluateForScope() for the multi-scope entry point.
     *
     * @param list<\Pimcore\Model\DataObject\Concrete>                           $scopeObjects Rules with a non-empty `dependentObjects` apply only if all of them are in this list.
     * @param list<\Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface>|null $activeRules  Pre-fetched via QualityConfigurationResolver::loadActiveRules(); null resolves/queries internally.
     */
    public function evaluate(\Pimcore\Model\DataObject\Concrete $object, array $scopeObjects = [], ?array $activeRules = null): \Portadesign\DataQualityBundle\Dto\QualityResult
    {
        $rules = $activeRules !== null
            ? $this->resolver->filter($activeRules, $scopeObjects)
            : $this->resolver->resolve($scopeObjects);

        return $this->buildResult($object, $rules);
    }

    /**
     * Shared entry point for ProductQualityPostUpdateListener and QualityReportController: filters
     * $activeRules to what's applicable across $allScopeObjects, then narrows to what counts
     * toward $scopeObject specifically (see filterForScope()). $scopeObject = null evaluates the
     * unscoped "overall" score.
     *
     * @param list<\Pimcore\Model\DataObject\Concrete>                      $allScopeObjects Every scope axis object $object is linked to.
     * @param list<\Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface> $activeRules     Pre-fetched via QualityConfigurationResolver::loadActiveRules().
     */
    public function evaluateForScope(\Pimcore\Model\DataObject\Concrete $object, array $allScopeObjects, ?\Pimcore\Model\DataObject\Concrete $scopeObject, array $activeRules): \Portadesign\DataQualityBundle\Dto\QualityResult
    {
        $applicableRules = $this->resolver->filter($activeRules, $allScopeObjects);
        $rules = $this->filterForScope($applicableRules, $scopeObject);

        return $this->buildResult($object, $rules);
    }

    /**
     * A rule counts toward $scopeObject when it's among its dependentObjects, or when the rule has
     * no dependent object of $scopeObject's class at all. $scopeObject = null keeps only rules
     * with no dependent objects.
     *
     * @param list<\Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface> $rules
     *
     * @return list<\Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface>
     */
    private function filterForScope(array $rules, ?\Pimcore\Model\DataObject\Concrete $scopeObject): array
    {
        $filtered = [];

        foreach ($rules as $rule) {
            $dependentObjects = $rule->getDependentObjects();

            if ($scopeObject === null) {
                if ($dependentObjects === []) {
                    $filtered[] = $rule;
                }

                continue;
            }

            $matchesScope = false;
            $hasSameClassDependent = false;

            foreach ($dependentObjects as $dependentObject) {
                if (! $dependentObject instanceof \Pimcore\Model\DataObject\Concrete || $dependentObject->getClassName() !== $scopeObject->getClassName()) {
                    continue;
                }

                $hasSameClassDependent = true;

                if ($dependentObject->getId() === $scopeObject->getId()) {
                    $matchesScope = true;
                }
            }

            if ($matchesScope || ! $hasSameClassDependent) {
                $filtered[] = $rule;
            }
        }

        return $filtered;
    }

    /**
     * @param list<\Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface> $rules
     */
    private function buildResult(\Pimcore\Model\DataObject\Concrete $object, array $rules): \Portadesign\DataQualityBundle\Dto\QualityResult
    {
        $checks = [];
        $mandatorySatisfiedWeight = 0.0;
        $mandatoryTotalWeight = 0.0;
        $classificationStoreKeyTitles = $this->loadClassificationStoreKeyTitles();

        foreach ($rules as $rule) {
            $checker = $this->findChecker($rule, $object);
            $satisfied = $checker->check($object, $rule);
            $detail = ! $satisfied && $checker instanceof \Portadesign\DataQualityBundle\Contract\ExplainingRuleCheckerInterface ? $checker->explain($object, $rule) : null;

            $level = (string) $rule->getRequirementLevel();
            $weight = (float) $rule->getWeight();
            $ruleName = (string) $rule->getDescription();

            $checks[] = new \Portadesign\DataQualityBundle\Dto\QualityCheck(
                // getId() already returns ?string (a synthetic "objectId:index" composite for
                // field-collection-backed rules) — cast only guards against the null case.
                ruleId: (string) $rule->getId(),
                ruleName: $ruleName,
                satisfied: $satisfied,
                level: $level,
                weight: $weight,
                targetKey: $rule->getTargetKey(),
                label: $this->resolveLabel($rule->getTargetKey(), $ruleName, $object->getClassName(), $classificationStoreKeyTitles),
                detail: $detail,
            );

            if ($level === 'mandatory') {
                $mandatoryTotalWeight += $weight;

                if ($satisfied) {
                    $mandatorySatisfiedWeight += $weight;
                }
            }
        }

        $score = $mandatoryTotalWeight > 0.0
            ? \round($mandatorySatisfiedWeight / $mandatoryTotalWeight * 100, 2)
            : 100.0;

        // Exact comparison, computed before rounding: with skewed weights the rounded percentage
        // can read 100.00 while a mandatory rule is still unmet. Both sides are sums of the same
        // unrounded `weight` values, so exact float equality is safe here.
        $mandatoryComplete = $mandatoryTotalWeight <= 0.0 || $mandatorySatisfiedWeight === $mandatoryTotalWeight;

        return new \Portadesign\DataQualityBundle\Dto\QualityResult(
            score: $score,
            mandatoryComplete: $mandatoryComplete,
            checks: $checks,
            configured: $mandatoryTotalWeight > 0.0,
        );
    }

    /**
     * Resolves a check's targetKey to the human-readable title the user actually sees in the
     * editor - the class field's title, or the Classification Store key's title - falling back to
     * the rule's description (unscoped rules) or the raw key (e.g. "WEB02") when no title is
     * configured.
     *
     * @param array<string, string> $classificationStoreKeyTitles
     */
    private function resolveLabel(?string $targetKey, string $ruleName, ?string $className, array $classificationStoreKeyTitles): string
    {
        if ($targetKey === null || $targetKey === '') {
            return $ruleName;
        }

        $fieldDefinition = $className !== null && $className !== ''
            ? \Pimcore\Model\DataObject\ClassDefinition::getByName($className)?->getFieldDefinition($targetKey)
            : null;

        if ($fieldDefinition !== null) {
            return $fieldDefinition->getTitle() ?: $targetKey;
        }

        if (isset($classificationStoreKeyTitles[$targetKey]) && $classificationStoreKeyTitles[$targetKey] !== '') {
            return $classificationStoreKeyTitles[$targetKey];
        }

        foreach ($this->targetKeyContributors as $contributor) {
            foreach ($contributor->getTargetKeyOptions((string) $className, null) as $option) {
                if ($option['value'] === $targetKey) {
                    return $option['key'];
                }
            }
        }

        return $targetKey;
    }

    /**
     * @return array<string, string>
     */
    private function loadClassificationStoreKeyTitles(): array
    {
        $titles = [];

        foreach ($this->classificationStoreKeyResolver->listActiveKeys($this->classificationStoreId) as $key) {
            $titles[$key['code']] = $key['title'] ?? '';
        }

        return $titles;
    }

    private function findChecker(\Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface $rule, \Pimcore\Model\DataObject\Concrete $object): \Portadesign\DataQualityBundle\Contract\RuleCheckerInterface
    {
        foreach ($this->ruleCheckers as $checker) {
            if ($checker->supports($rule, $object)) {
                return $checker;
            }
        }

        throw new \Portadesign\DataQualityBundle\Exception\RuleConfigurationException(\sprintf(
            'No rule checker supports rule "%s" (targetKey "%s") against %s.',
            (string) $rule->getDescription(),
            (string) $rule->getTargetKey(),
            $object::class,
        ));
    }

}
