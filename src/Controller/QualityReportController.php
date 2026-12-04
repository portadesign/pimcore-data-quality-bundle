<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Controller;

/**
 * Read-only live quality report for a single Product: an "overall" score (rules scoped to no
 * particular channel/category), plus one score per channel/category the product is actually
 * assigned to, plus one readiness per category × channel combination (byProfile, see
 * ProfileReadinessService). Never persists anything — this is a separate read path from
 * ProductQualityPostUpdateListener, which is what maintains the `portadesign_quality_scores`
 * table on save.
 */
#[\Symfony\Component\Routing\Attribute\Route(path: '/pimcore-studio/api/quality-bundle', name: 'portadesign_data_quality_')]
#[\Symfony\Component\Security\Http\Attribute\IsGranted(\Portadesign\DataQualityBundle\Installer::PERMISSION_KEY)]
class QualityReportController extends \Symfony\Bundle\FrameworkBundle\Controller\AbstractController
{
    public function __construct(
        private readonly \Portadesign\DataQualityBundle\Service\QualityEvaluationService $evaluationService,
        private readonly \Portadesign\DataQualityBundle\Resolver\QualityConfigurationResolver $resolver,
        private readonly \Psr\Log\LoggerInterface $logger,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%portadesign_data_quality.channel_relation_field_name%')]
        private readonly ?string $channelRelationFieldName,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%portadesign_data_quality.category_relation_field_name%')]
        private readonly string $categoryRelationFieldName,
        private readonly \Portadesign\DataQualityBundle\Service\QualityGateEvaluator $gateEvaluator,
        private readonly \Portadesign\DataQualityBundle\Resolver\QualityProfileResolver $profileResolver,
        private readonly \Portadesign\DataQualityBundle\Service\ProfileReadinessService $profileReadinessService,
    ) {
    }

    #[\Symfony\Component\Routing\Attribute\Route('/objects/{id}/report', name: 'report', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function report(int $id): \Symfony\Component\HttpFoundation\JsonResponse
    {
        $object = \Pimcore\Model\DataObject\Concrete::getById($id);

        if (! $object instanceof \Pimcore\Model\DataObject\Product) {
            return $this->json(['error' => \sprintf('Product #%d not found', $id)], 404);
        }

        return $this->json($this->buildReport($object));
    }

    /**
     * Assembles the report payload for an already-loaded Product. Split out from report() so the
     * response-shape logic (relation traversal, name fallback, overall/byChannel/byCategory
     * assembly) is unit-testable without a booted Pimcore kernel/DB — only the thin
     * Concrete::getById() lookup above needs one.
     *
     * @return array{overall: array<string, mixed>, byChannel: list<array<string, mixed>>, byCategory: list<array<string, mixed>>, byProfile: list<array<string, mixed>>, gates: list<array<string, mixed>>}
     */
    public function buildReport(\Pimcore\Model\DataObject\Product $object): array
    {
        $activeRules = $this->resolver->loadActiveRules('Product');

        $channels = $this->getRelations($object, $this->channelRelationFieldName);
        $categories = $this->getRelations($object, $this->categoryRelationFieldName);
        $allScopeObjects = [...$channels, ...$categories];

        $overall = $this->evaluateSafely($object, $allScopeObjects, null, $activeRules, 'overall');

        $byChannel = [];

        foreach ($channels as $channel) {
            $result = $this->evaluateSafely($object, $allScopeObjects, $channel, $activeRules, 'channel');

            $byChannel[] = [
                ...$result->toArray(),
                'channelId' => $channel->getId(),
                'channelName' => $this->getRelationName($channel),
            ];
        }

        $byCategory = [];

        foreach ($categories as $category) {
            $result = $this->evaluateSafely($object, $allScopeObjects, $category, $activeRules, 'category');

            $byCategory[] = [
                ...$result->toArray(),
                'categoryId' => $category->getId(),
                'categoryName' => $this->getRelationName($category),
            ];
        }

        $byProfile = $this->profileReadinessService->evaluate(
            $object,
            $categories,
            $channels,
            $activeRules,
            $this->profileResolver->loadProfiles('Product'),
        );

        $gates = $this->evaluateGatesSafely($object);

        return [
            'overall' => $this->annotateGates([...$overall->toArray(), 'channelId' => null, 'categoryId' => null], $gates),
            'byChannel' => \array_map(fn (array $result): array => $this->annotateGates($result, $gates), $byChannel),
            'byCategory' => \array_map(fn (array $result): array => $this->annotateGates($result, $gates), $byCategory),
            'byProfile' => \array_map(fn (\Portadesign\DataQualityBundle\Dto\ProfileReadiness $readiness): array => $this->annotateGates($readiness->toArray(), $gates), $byProfile),
            'gates' => \array_map(static fn (\Portadesign\DataQualityBundle\Dto\GateResult $gate): array => $gate->toArray(), $gates),
        ];
    }

    /**
     * A single misconfigured rule must not take down the whole report; logs and degrades to a 0%
     * result instead of propagating.
     *
     * @param list<\Pimcore\Model\DataObject\Concrete>                      $allScopeObjects
     * @param list<\Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface> $activeRules
     */
    private function evaluateSafely(\Pimcore\Model\DataObject\Product $object, array $allScopeObjects, ?\Pimcore\Model\DataObject\Concrete $scopeObject, array $activeRules, string $scopeType): \Portadesign\DataQualityBundle\Dto\QualityResult
    {
        try {
            return $this->evaluationService->evaluateForScope($object, $allScopeObjects, $scopeObject, $activeRules);
        } catch (\Throwable $exception) {
            $this->logger->error('QualityReportController: failed evaluating {scopeType} scope for product {productId}: {message}', [
                'scopeType' => $scopeType,
                'productId' => $object->getId(),
                'message' => $exception->getMessage(),
                'exception' => $exception,
            ]);

            return new \Portadesign\DataQualityBundle\Dto\QualityResult(
                score: 0.0,
                mandatoryComplete: false,
                checks: [],
            );
        }
    }

    /**
     * @return list<\Portadesign\DataQualityBundle\Dto\GateResult>
     */
    private function evaluateGatesSafely(\Pimcore\Model\DataObject\Product $object): array
    {
        try {
            return $this->gateEvaluator->evaluateAll($object);
        } catch (\Throwable $exception) {
            $this->logger->error('QualityReportController: failed evaluating quality gates for product {productId}: {message}', [
                'productId' => $object->getId(),
                'message' => $exception->getMessage(),
                'exception' => $exception,
            ]);

            return [];
        }
    }

    /**
     * @param array<string, mixed> $result
     * @param list<\Portadesign\DataQualityBundle\Dto\GateResult>     $gates
     *
     * @return array<string, mixed>
     */
    private function annotateGates(array $result, array $gates): array
    {
        $result['checks'] = \array_map(static function (array $check) use ($gates): array {
            $check['gates'] = [];

            foreach ($gates as $gate) {
                if ($gate->covers($check['ruleId'])) {
                    $check['gates'][] = [
                        'workflow' => $gate->workflow,
                        'transition' => $gate->transition,
                        'label' => $gate->label,
                        'blocking' => $gate->blocks($check['ruleId']),
                    ];
                }
            }

            return $check;
        }, (array) ($result['checks'] ?? []));

        return $result;
    }

    /**
     * @return list<\Pimcore\Model\DataObject\Concrete>
     */
    private function getRelations(\Pimcore\Model\DataObject\Product $product, ?string $fieldName): array
    {
        if ($fieldName === null || $fieldName === '') {
            return [];
        }

        $getter = 'get' . \ucfirst($fieldName);

        if (! \method_exists($product, $getter)) {
            $this->logger->error('QualityReportController: Product has no {getter}() method for relation field "{field}".', [
                'getter' => $getter,
                'field' => $fieldName,
            ]);

            return [];
        }

        $relations = [];

        foreach ((array) $product->{$getter}() as $relation) {
            if ($relation instanceof \Pimcore\Model\DataObject\Concrete) {
                $relations[] = $relation;
            }
        }

        return $relations;
    }

    private function getRelationName(\Pimcore\Model\DataObject\Concrete $relation): string
    {
        if (\method_exists($relation, 'getName')) {
            $name = $relation->getName();

            if (\is_string($name) && $name !== '') {
                return $name;
            }
        }

        return (string) $relation->getKey();
    }
}
