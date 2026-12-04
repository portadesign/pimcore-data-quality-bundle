<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Service;

final class QualityGateEvaluator
{
    private const array LEVELS = [
        'mandatory' => ['mandatory'],
        'mandatory_recommended' => ['mandatory', 'recommended'],
    ];

    public function __construct(
        private readonly \Portadesign\DataQualityBundle\Resolver\QualityGateResolver $gateResolver,
        private readonly \Portadesign\DataQualityBundle\Resolver\QualityConfigurationResolver $rulesResolver,
        private readonly \Portadesign\DataQualityBundle\Service\QualityEvaluationService $evaluationService,
        private readonly \Portadesign\DataQualityBundle\Contract\WorkflowTransitionCatalogInterface $transitionCatalog,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%portadesign_data_quality.category_relation_field_name%')]
        private readonly string $categoryRelationFieldName,
    ) {
    }

    public function evaluate(\Pimcore\Model\DataObject\Concrete $object, string $workflow, string $transition): ?\Portadesign\DataQualityBundle\Dto\GateResult
    {
        $key = $workflow . ':' . $transition;

        foreach ($this->loadGates($object) as $gate) {
            if ($gate->getTransition() === $key) {
                return $this->buildResult($gate, $this->evaluateGateScope($object));
            }
        }

        return null;
    }

    /**
     * @return list<\Portadesign\DataQualityBundle\Dto\GateResult>
     */
    public function evaluateAll(\Pimcore\Model\DataObject\Concrete $object): array
    {
        $gates = $this->loadGates($object);

        if ($gates === []) {
            return [];
        }

        $quality = $this->evaluateGateScope($object);

        return \array_map(fn (\Portadesign\DataQualityBundle\Contract\QualityGateConfigurationInterface $gate): \Portadesign\DataQualityBundle\Dto\GateResult => $this->buildResult($gate, $quality), $gates);
    }

    /**
     * @return list<\Portadesign\DataQualityBundle\Contract\QualityGateConfigurationInterface>
     */
    private function loadGates(\Pimcore\Model\DataObject\Concrete $object): array
    {
        $className = $object->getClassName();

        if ($className === null || $className === '') {
            return [];
        }

        return \array_values(\array_filter(
            $this->gateResolver->loadActiveGates($className),
            static fn (\Portadesign\DataQualityBundle\Contract\QualityGateConfigurationInterface $gate): bool => \str_contains((string) $gate->getTransition(), ':'),
        ));
    }

    private function evaluateGateScope(\Pimcore\Model\DataObject\Concrete $object): \Portadesign\DataQualityBundle\Dto\QualityResult
    {
        return $this->evaluationService->evaluate(
            $object,
            $this->loadCategories($object),
            $this->rulesResolver->loadActiveRules((string) $object->getClassName()),
        );
    }

    private function buildResult(\Portadesign\DataQualityBundle\Contract\QualityGateConfigurationInterface $gate, \Portadesign\DataQualityBundle\Dto\QualityResult $quality): \Portadesign\DataQualityBundle\Dto\GateResult
    {
        [$workflow, $transition] = \explode(':', (string) $gate->getTransition(), 2);
        $requiredLevel = (string) $gate->getRequiredLevel();
        $levels = self::LEVELS[$requiredLevel] ?? self::LEVELS['mandatory'];

        return new \Portadesign\DataQualityBundle\Dto\GateResult(
            workflow: $workflow,
            transition: $transition,
            label: $this->transitionCatalog->getTransitionLabel($workflow, $transition),
            requiredLevel: $requiredLevel,
            checks: \array_values(\array_filter(
                $quality->checks,
                static fn (\Portadesign\DataQualityBundle\Dto\QualityCheck $check): bool => \in_array($check->level, $levels, true),
            )),
        );
    }

    /**
     * @return list<\Pimcore\Model\DataObject\Concrete>
     */
    private function loadCategories(\Pimcore\Model\DataObject\Concrete $object): array
    {
        $getter = 'get' . \ucfirst($this->categoryRelationFieldName);

        if (! \method_exists($object, $getter)) {
            return [];
        }

        $categories = [];

        foreach ((array) $object->{$getter}() as $category) {
            if ($category instanceof \Pimcore\Model\DataObject\Concrete) {
                $categories[] = $category;
            }
        }

        return $categories;
    }
}
