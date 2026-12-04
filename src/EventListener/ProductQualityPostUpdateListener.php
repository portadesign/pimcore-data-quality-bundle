<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\EventListener;

/**
 * Re-evaluates a Product's quality score against every Channel/Category it is assigned to, on every
 * real save (not workflow transitions — this fires on every persist, see
 * \Pimcore\Event\DataObjectEvents::POST_ADD and ::POST_UPDATE). Never calls ->save() on any DataObject: this runs
 * inside the save transaction of the very object that triggered it.
 */
final class ProductQualityPostUpdateListener implements \Symfony\Component\EventDispatcher\EventSubscriberInterface
{
    private static bool $inProgress = false;

    public function __construct(
        private readonly \Portadesign\DataQualityBundle\Service\QualityEvaluationService $evaluationService,
        private readonly \Portadesign\DataQualityBundle\Resolver\QualityConfigurationResolver $resolver,
        private readonly \Portadesign\DataQualityBundle\Contract\QualityScoreStateRepositoryInterface $stateRepository,
        private readonly \Symfony\Contracts\EventDispatcher\EventDispatcherInterface $eventDispatcher,
        private readonly \Psr\Log\LoggerInterface $logger,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%portadesign_data_quality.channel_relation_field_name%')]
        private readonly ?string $channelRelationFieldName,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%portadesign_data_quality.category_relation_field_name%')]
        private readonly string $categoryRelationFieldName,
        private readonly ?\Portadesign\DataQualityBundle\Service\ProfileReadinessService $profileReadinessService = null,
        private readonly ?\Portadesign\DataQualityBundle\Resolver\QualityProfileResolver $profileResolver = null,
        private readonly \Portadesign\DataQualityBundle\Contract\QualityIndexRefresherInterface $indexRefresher = new \Portadesign\DataQualityBundle\Search\NullQualityIndexRefresher(),
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            \Pimcore\Event\DataObjectEvents::POST_ADD => ['onPostUpdate', 10],
            \Pimcore\Event\DataObjectEvents::POST_UPDATE => ['onPostUpdate', 10],
        ];
    }

    public function onPostUpdate(\Pimcore\Event\Model\DataObjectEvent $event): void
    {
        if (self::$inProgress) {
            return;
        }

        $arguments = $event->getArguments();

        if (($arguments['isAutoSave'] ?? false) === true || ($arguments['saveVersionOnly'] ?? false) === true) {
            return;
        }

        $product = $event->getObject();

        if (! $product instanceof \Pimcore\Model\DataObject\Product) {
            return;
        }

        self::$inProgress = true;

        try {
            \Pimcore\Model\DataObject\Service::useInheritedValues(inheritValues: true, fn: fn () => $this->evaluate($product));
        } finally {
            self::$inProgress = false;
        }
    }

    private function evaluate(\Pimcore\Model\DataObject\Product $product): void
    {
        // Hardcoded to 'Product', not derived from $product::class — this listener only fires
        // for Product (guarded above).
        $activeRules = $this->resolver->loadActiveRules('Product');

        $channels = $this->getRelations($product, $this->channelRelationFieldName);
        $categories = $this->getRelations($product, $this->categoryRelationFieldName);
        $allScopeObjects = [...$channels, ...$categories];

        foreach ($channels as $channel) {
            $this->evaluateScope($product, $channel, $allScopeObjects, \Portadesign\DataQualityBundle\Contract\QualityScoreStateRepositoryInterface::SCOPE_CHANNEL, $activeRules);
        }

        foreach ($categories as $category) {
            $this->evaluateScope($product, $category, $allScopeObjects, \Portadesign\DataQualityBundle\Contract\QualityScoreStateRepositoryInterface::SCOPE_CATEGORY, $activeRules);
        }

        $keptScopes = [
            ...\array_map(static fn (\Pimcore\Model\DataObject\Concrete $channel): array => [\Portadesign\DataQualityBundle\Contract\QualityScoreStateRepositoryInterface::SCOPE_CHANNEL, (int) $channel->getId()], $channels),
            ...\array_map(static fn (\Pimcore\Model\DataObject\Concrete $category): array => [\Portadesign\DataQualityBundle\Contract\QualityScoreStateRepositoryInterface::SCOPE_CATEGORY, (int) $category->getId()], $categories),
            ...$this->evaluateProfiles($product, $channels, $categories, $activeRules),
        ];

        $this->pruneAndRefresh($product, $keptScopes);
    }

    /**
     * @param list<\Pimcore\Model\DataObject\Concrete>                                    $channels
     * @param list<\Pimcore\Model\DataObject\Concrete>                                    $categories
     * @param list<\Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface> $activeRules
     *
     * @return list<array{0: string, 1: int}> Profile scopes whose rows must be kept.
     */
    private function evaluateProfiles(\Pimcore\Model\DataObject\Product $product, array $channels, array $categories, array $activeRules): array
    {
        if ($this->profileReadinessService === null || $this->profileResolver === null || $channels === [] || $categories === []) {
            return [];
        }

        try {
            $profiles = $this->profileResolver->loadProfiles('Product');
        } catch (\Throwable $exception) {
            $this->logger->error('ProductQualityPostUpdateListener: failed loading quality profiles for product {productId}: {message}', [
                'productId' => $product->getId(),
                'message' => $exception->getMessage(),
                'exception' => $exception,
            ]);

            return $this->storedProfileScopes($product);
        }

        $kept = [];

        foreach ($channels as $channel) {
            foreach ($categories as $category) {
                $pairIds = [(int) $category->getId(), (int) $channel->getId()];
                $exact = \array_values(\array_filter($profiles, static fn (\Portadesign\DataQualityBundle\Dto\QualityProfile $profile): bool => $profile->hasExactScope($pairIds)));

                if (\count($exact) !== 1) {
                    continue;
                }

                $profileId = $exact[0]->configurationId;
                $readiness = $this->profileReadinessService->evaluatePair($product, $category, $channel, $activeRules, $profiles);

                if ($readiness->status === \Portadesign\DataQualityBundle\Dto\ProfileReadiness::STATUS_ERROR) {
                    $kept[] = [\Portadesign\DataQualityBundle\Contract\QualityScoreStateRepositoryInterface::SCOPE_PROFILE, $profileId];

                    continue;
                }

                if (! \in_array($readiness->status, [\Portadesign\DataQualityBundle\Dto\ProfileReadiness::STATUS_READY, \Portadesign\DataQualityBundle\Dto\ProfileReadiness::STATUS_INCOMPLETE], strict: true)) {
                    continue;
                }

                $kept[] = [\Portadesign\DataQualityBundle\Contract\QualityScoreStateRepositoryInterface::SCOPE_PROFILE, $profileId];

                try {
                    $this->stateRepository->upsertState(
                        (int) $product->getId(),
                        \Portadesign\DataQualityBundle\Contract\QualityScoreStateRepositoryInterface::SCOPE_PROFILE,
                        $profileId,
                        $readiness->status === \Portadesign\DataQualityBundle\Dto\ProfileReadiness::STATUS_READY,
                        $readiness->result->score ?? 0.0,
                    );
                } catch (\Throwable $exception) {
                    $this->logger->error('ProductQualityPostUpdateListener: failed storing profile {profileId} for product {productId}: {message}', [
                        'profileId' => $profileId,
                        'productId' => $product->getId(),
                        'message' => $exception->getMessage(),
                        'exception' => $exception,
                    ]);
                }
            }
        }

        return $kept;
    }

    /**
     * @return list<array{0: string, 1: int}>
     */
    private function storedProfileScopes(\Pimcore\Model\DataObject\Product $product): array
    {
        try {
            $states = $this->stateRepository->findStates((int) $product->getId());
        } catch (\Throwable) {
            return [];
        }

        $scopes = [];

        foreach ($states as $state) {
            if ($state['scope_type'] === \Portadesign\DataQualityBundle\Contract\QualityScoreStateRepositoryInterface::SCOPE_PROFILE) {
                $scopes[] = [$state['scope_type'], $state['scope_id']];
            }
        }

        return $scopes;
    }

    /**
     * @param list<array{0: string, 1: int}> $keptScopes
     */
    private function pruneAndRefresh(\Pimcore\Model\DataObject\Product $product, array $keptScopes): void
    {
        try {
            $this->stateRepository->deleteStatesExcept((int) $product->getId(), $keptScopes);
            $this->indexRefresher->refresh($product);
        } catch (\Throwable $exception) {
            $this->logger->error('ProductQualityPostUpdateListener: failed pruning or re-indexing product {productId}: {message}', [
                'productId' => $product->getId(),
                'message' => $exception->getMessage(),
                'exception' => $exception,
            ]);
        }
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
            $this->logger->error('ProductQualityPostUpdateListener: Product has no {getter}() method for relation field "{field}".', [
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

    /**
     * @param list<\Pimcore\Model\DataObject\Concrete>                                    $allScopeObjects
     * @param list<\Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface> $activeRules
     */
    private function evaluateScope(\Pimcore\Model\DataObject\Product $product, \Pimcore\Model\DataObject\Concrete $scopeObject, array $allScopeObjects, string $scopeType, array $activeRules): void
    {
        try {
            $result = $this->evaluationService->evaluateForScope($product, $allScopeObjects, $scopeObject, $activeRules);
            $mandatoryComplete = $result->mandatoryComplete;

            $previous = $this->stateRepository->getPreviousState((int) $product->getId(), $scopeType, (int) $scopeObject->getId());

            $shouldDispatch = false;
            $direction = 'reached';

            if ($previous !== null) {
                if ($previous['mandatory_complete'] !== $mandatoryComplete) {
                    $shouldDispatch = true;
                    $direction = $mandatoryComplete ? 'reached' : 'lost';
                }
            } elseif ($mandatoryComplete) {
                // First-ever save landing incomplete does NOT dispatch; first-ever save
                // landing complete DOES dispatch "reached".
                $shouldDispatch = true;
                $direction = 'reached';
            }

            $this->stateRepository->upsertState(
                (int) $product->getId(),
                $scopeType,
                (int) $scopeObject->getId(),
                $mandatoryComplete,
                $result->score,
            );

            if ($shouldDispatch) {
                $this->eventDispatcher->dispatch(new \Portadesign\DataQualityBundle\Event\QualityThresholdCrossedEvent(
                    object: $product,
                    scopeObject: $scopeObject,
                    direction: $direction,
                    score: $result->score,
                ));
            }
        } catch (\Throwable $exception) {
            // One bad relation must never abort the others or break the actual product
            // save in flight.
            $this->logger->error('ProductQualityPostUpdateListener: failed evaluating {scopeType} scope {scopeId} for product {productId}: {message}', [
                'scopeType' => $scopeType,
                'scopeId' => $scopeObject->getId(),
                'productId' => $product->getId(),
                'message' => $exception->getMessage(),
                'exception' => $exception,
            ]);
        }
    }
}
