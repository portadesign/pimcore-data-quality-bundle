<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Tests\Fixture;

/**
 * Real QualityEvaluationService and real QualityConfigurationResolver::filter(); only the DB-backed
 * loaders are stubbed. Rules must use targetKey: null, otherwise label resolution hits ClassDefinition.
 */
trait CreatesQualityGateEvaluator
{
    /**
     * @param list<\Portadesign\DataQualityBundle\Contract\QualityGateConfigurationInterface> $gates
     * @param list<\Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface>     $rules
     * @param array<string, bool>                     $results
     */
    private function createGateEvaluator(array $gates, array $rules, array $results, bool $checkerSupports = true): \Portadesign\DataQualityBundle\Service\QualityGateEvaluator
    {
        $gateResolver = $this->createStub(\Portadesign\DataQualityBundle\Resolver\QualityGateResolver::class);
        $gateResolver->method('loadActiveGates')->willReturn($gates);

        $rulesResolver = $this->createPartialMock(\Portadesign\DataQualityBundle\Resolver\QualityConfigurationResolver::class, ['loadActiveRules']);
        $rulesResolver->method('loadActiveRules')->willReturn($rules);

        $keyResolver = $this->createStub(\Portadesign\DataQualityBundle\Contract\ClassificationStoreKeyResolverInterface::class);
        $keyResolver->method('listActiveKeys')->willReturn([]);

        $checker = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeRuleChecker(static fn (): bool => $checkerSupports, $results);

        return new \Portadesign\DataQualityBundle\Service\QualityGateEvaluator(
            $gateResolver,
            $rulesResolver,
            new \Portadesign\DataQualityBundle\Service\QualityEvaluationService([$checker], $rulesResolver, $keyResolver, 1),
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeWorkflowTransitionCatalog([
                ['workflow' => 'product', 'workflowLabel' => 'Product', 'transition' => 'markReady', 'label' => 'Mark Ready'],
                ['workflow' => 'product', 'workflowLabel' => 'Product', 'transition' => 'publish', 'label' => 'Publish'],
            ]),
            'categories',
        );
    }
}
