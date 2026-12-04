<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Tests\EventListener;

final class ProductQualityPostUpdateListenerIndexRowsTest extends \PHPUnit\Framework\TestCase
{
    private const int PRODUCT_ID = 1;
    private const int CHANNEL_ID = 20;
    private const int OTHER_CHANNEL_ID = 21;
    private const int CATEGORY_ID = 10;
    private const int PROFILE_ID = 700;

    private \Portadesign\DataQualityBundle\Tests\Fixture\InMemoryQualityScoreStateRepository $repository;

    private \Portadesign\DataQualityBundle\Tests\Fixture\RecordingQualityIndexRefresher $refresher;

    protected function setUp(): void
    {
        $this->repository = new \Portadesign\DataQualityBundle\Tests\Fixture\InMemoryQualityScoreStateRepository();
        $this->refresher = new \Portadesign\DataQualityBundle\Tests\Fixture\RecordingQualityIndexRefresher();
    }

    public function testRowsOfScopesTheProductNoLongerHasAreDeletedAndTheRemainingOnesKept(): void
    {
        $this->repository->seed(self::PRODUCT_ID, 'channel', self::CHANNEL_ID, mandatoryComplete: false);
        $this->repository->seed(self::PRODUCT_ID, 'channel', self::OTHER_CHANNEL_ID, mandatoryComplete: true);
        $this->repository->seed(self::PRODUCT_ID, 'category', 99, mandatoryComplete: true);
        $this->repository->seed(self::PRODUCT_ID, 'profile', 555, mandatoryComplete: true);
        $this->repository->seed(2, 'channel', self::OTHER_CHANNEL_ID, mandatoryComplete: true);

        $this->listener(['global' => true])->onPostUpdate(new \Pimcore\Event\Model\DataObjectEvent($this->product([$this->scope(self::CHANNEL_ID)], [$this->scope(self::CATEGORY_ID)])));

        self::assertSame(
            ['category:' . self::CATEGORY_ID => true, 'channel:' . self::CHANNEL_ID => true],
            $this->repository->completeness(self::PRODUCT_ID),
        );
        self::assertSame(['channel:' . self::OTHER_CHANNEL_ID => true], $this->repository->completeness(2));
    }

    public function testProductThatLostEveryChannelAndCategoryLosesAllRowsAndStillGetsReindexed(): void
    {
        $this->repository->seed(self::PRODUCT_ID, 'channel', self::CHANNEL_ID, mandatoryComplete: true);
        $this->repository->seed(self::PRODUCT_ID, 'category', self::CATEGORY_ID, mandatoryComplete: true);
        $this->repository->seed(self::PRODUCT_ID, 'profile', self::PROFILE_ID, mandatoryComplete: true);

        $this->listener(['global' => true])->onPostUpdate(new \Pimcore\Event\Model\DataObjectEvent($this->product([], [])));

        self::assertSame([], $this->repository->completeness(self::PRODUCT_ID));
        self::assertSame([self::PRODUCT_ID], $this->refresher->refreshedIds);
    }

    /**
     * @return iterable<string, array{array<string, bool>}>
     */
    public static function versionOnlyArguments(): iterable
    {
        yield 'autosave' => [['isAutoSave' => true]];
        yield 'saved as a version only' => [['saveVersionOnly' => true]];
    }

    /**
     * @param array<string, bool> $arguments
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('versionOnlyArguments')]
    public function testSavesThatOnlyCreateAVersionLeaveRowsAndIndexUntouched(array $arguments): void
    {
        $this->repository->seed(self::PRODUCT_ID, 'channel', self::OTHER_CHANNEL_ID, mandatoryComplete: true);

        $this->listener(['global' => true])->onPostUpdate(new \Pimcore\Event\Model\DataObjectEvent($this->product([], []), $arguments));

        self::assertSame(['channel:' . self::OTHER_CHANNEL_ID => true], $this->repository->completeness(self::PRODUCT_ID));
        self::assertSame([], $this->refresher->refreshedIds);
    }

    /**
     * @return iterable<string, array{array<string, bool>, bool}>
     */
    public static function profileResults(): iterable
    {
        yield 'every mandatory rule satisfied' => [['global' => true, 'profileRule' => true], true];
        yield 'profile rule missing' => [['global' => true, 'profileRule' => false], false];
        yield 'global rule missing' => [['global' => false, 'profileRule' => true], false];
    }

    /**
     * @param array<string, bool> $results
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('profileResults')]
    public function testExactScopeProfileGetsOneRowKeyedByItsConfigurationId(array $results, bool $expectedReady): void
    {
        $category = $this->scope(self::CATEGORY_ID);
        $channel = $this->scope(self::CHANNEL_ID);
        $profile = new \Portadesign\DataQualityBundle\Dto\QualityProfile(self::PROFILE_ID, 'Profile', [$category, $channel], [], ['profileRule']);

        $this->listener($results, [$profile], [$this->scopedRule('profileRule', [$category, $channel])])
            ->onPostUpdate(new \Pimcore\Event\Model\DataObjectEvent($this->product([$channel], [$category])));

        $completeness = $this->repository->completeness(self::PRODUCT_ID);
        self::assertSame($expectedReady, $completeness['profile:' . self::PROFILE_ID] ?? null);
        self::assertCount(1, array_filter(array_keys($completeness), static fn (string $key): bool => str_starts_with($key, 'profile:')));
    }

    public function testAmbiguousChannelWideAndRecommendedOnlyProfilesNeverGetARow(): void
    {
        $category = $this->scope(self::CATEGORY_ID);
        $channel = $this->scope(self::CHANNEL_ID);
        $profiles = [
            new \Portadesign\DataQualityBundle\Dto\QualityProfile(701, 'Twin A', [$category, $channel], [], ['profileRule']),
            new \Portadesign\DataQualityBundle\Dto\QualityProfile(702, 'Twin B', [$category, $channel], [], ['profileRule']),
            new \Portadesign\DataQualityBundle\Dto\QualityProfile(703, 'Channel wide', [$channel], [], ['profileRule']),
        ];
        $this->repository->seed(self::PRODUCT_ID, 'profile', 701, mandatoryComplete: true);

        $this->listener(['global' => true, 'profileRule' => true], $profiles, [$this->scopedRule('profileRule', [$category, $channel])])
            ->onPostUpdate(new \Pimcore\Event\Model\DataObjectEvent($this->product([$channel], [$category])));

        self::assertSame(
            ['category:' . self::CATEGORY_ID => true, 'channel:' . self::CHANNEL_ID => true],
            $this->repository->completeness(self::PRODUCT_ID),
        );
    }

    public function testProfileWithoutMandatoryRequirementGetsNoRow(): void
    {
        $category = $this->scope(self::CATEGORY_ID);
        $channel = $this->scope(self::CHANNEL_ID);
        $profile = new \Portadesign\DataQualityBundle\Dto\QualityProfile(self::PROFILE_ID, 'Recommended only', [$category, $channel], [], []);

        $this->listener(['global' => true, 'profileRule' => true], [$profile], [$this->scopedRule('profileRule', [$category, $channel], 'recommended')])
            ->onPostUpdate(new \Pimcore\Event\Model\DataObjectEvent($this->product([$channel], [$category])));

        self::assertArrayNotHasKey('profile:' . self::PROFILE_ID, $this->repository->completeness(self::PRODUCT_ID));
    }

    public function testProfileScopedToAPairTheProductDoesNotHaveGetsNoRowAndAnOldOneIsDeleted(): void
    {
        $channel = $this->scope(self::CHANNEL_ID);
        $category = $this->scope(self::CATEGORY_ID);
        $foreignCategory = $this->scope(11);
        $profile = new \Portadesign\DataQualityBundle\Dto\QualityProfile(self::PROFILE_ID, 'Foreign', [$foreignCategory, $channel], [], ['profileRule']);
        $this->repository->seed(self::PRODUCT_ID, 'profile', self::PROFILE_ID, mandatoryComplete: true);

        $this->listener(['global' => true, 'profileRule' => true], [$profile], [$this->scopedRule('profileRule', [$foreignCategory, $channel])])
            ->onPostUpdate(new \Pimcore\Event\Model\DataObjectEvent($this->product([$channel], [$category])));

        self::assertArrayNotHasKey('profile:' . self::PROFILE_ID, $this->repository->completeness(self::PRODUCT_ID));
    }

    public function testProfilesThatCannotBeLoadedKeepTheExistingProfileRowsAndStillReindex(): void
    {
        $category = $this->scope(self::CATEGORY_ID);
        $channel = $this->scope(self::CHANNEL_ID);
        $this->repository->seed(self::PRODUCT_ID, 'profile', self::PROFILE_ID, mandatoryComplete: true);

        $this->listener(['global' => true], failingProfileResolver: true)
            ->onPostUpdate(new \Pimcore\Event\Model\DataObjectEvent($this->product([$channel], [$category])));

        self::assertSame(
            [
                'category:' . self::CATEGORY_ID => true,
                'channel:' . self::CHANNEL_ID => true,
                'profile:' . self::PROFILE_ID => true,
            ],
            $this->repository->completeness(self::PRODUCT_ID),
        );
        self::assertSame([self::PRODUCT_ID], $this->refresher->refreshedIds);
    }

    public function testProfileWhoseEvaluationFailsKeepsItsExistingRowUnchanged(): void
    {
        $category = $this->scope(self::CATEGORY_ID);
        $channel = $this->scope(self::CHANNEL_ID);
        $profile = new \Portadesign\DataQualityBundle\Dto\QualityProfile(self::PROFILE_ID, 'Broken', [$category, $channel], [], ['profileRule']);
        $this->repository->seed(self::PRODUCT_ID, 'profile', self::PROFILE_ID, mandatoryComplete: true);

        $this->listener([], [$profile], [$this->scopedRule('profileRule', [$category, $channel])], throwingRuleId: 'profileRule')
            ->onPostUpdate(new \Pimcore\Event\Model\DataObjectEvent($this->product([$channel], [$category])));

        self::assertTrue($this->repository->completeness(self::PRODUCT_ID)['profile:' . self::PROFILE_ID] ?? null);
    }

    /**
     * @param array<string, bool>                                                                $results
     * @param list<\Portadesign\DataQualityBundle\Dto\QualityProfile>                            $profiles
     * @param list<\Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface> $scopedRules
     */
    private function listener(array $results, array $profiles = [], array $scopedRules = [], bool $failingProfileResolver = false, ?string $throwingRuleId = null): \Portadesign\DataQualityBundle\EventListener\ProductQualityPostUpdateListener
    {
        $activeRules = [new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 'global', targetKey: null), ...$scopedRules];

        $resolver = new class($activeRules) extends \Portadesign\DataQualityBundle\Resolver\QualityConfigurationResolver {
            /**
             * @param list<\Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface> $rules
             */
            public function __construct(private readonly array $rules)
            {
            }

            public function loadActiveRules(string $targetClassName): array
            {
                return $this->rules;
            }
        };

        $profileResolver = new class($profiles, $failingProfileResolver) extends \Portadesign\DataQualityBundle\Resolver\QualityProfileResolver {
            /**
             * @param list<\Portadesign\DataQualityBundle\Dto\QualityProfile> $profiles
             */
            public function __construct(private readonly array $profiles, private readonly bool $failing)
            {
            }

            public function loadProfiles(string $targetClassName): array
            {
                return $this->failing ? throw new \RuntimeException('profiles unavailable') : $this->profiles;
            }
        };

        $keyResolver = $this->createStub(\Portadesign\DataQualityBundle\Contract\ClassificationStoreKeyResolverInterface::class);
        $keyResolver->method('listActiveKeys')->willReturn([]);

        $checker = $throwingRuleId === null
            ? new \Portadesign\DataQualityBundle\Tests\Fixture\FakeRuleChecker(static fn (): bool => true, $results)
            : new class($throwingRuleId) implements \Portadesign\DataQualityBundle\Contract\RuleCheckerInterface {
                public function __construct(private readonly string $throwingRuleId)
                {
                }

                public function supports(\Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface $rule, \Pimcore\Model\DataObject\Concrete $object): bool
                {
                    return true;
                }

                public function check(\Pimcore\Model\DataObject\Concrete $object, \Portadesign\DataQualityBundle\Contract\QualityConfigurationInterface $rule): bool
                {
                    return (string) $rule->getId() === $this->throwingRuleId ? throw new \RuntimeException('checker failed') : true;
                }
            };

        $evaluationService = new \Portadesign\DataQualityBundle\Service\QualityEvaluationService(
            [$checker],
            $resolver,
            $keyResolver,
            classificationStoreId: 1,
        );

        return new \Portadesign\DataQualityBundle\EventListener\ProductQualityPostUpdateListener(
            $evaluationService,
            $resolver,
            $this->repository,
            new \Symfony\Component\EventDispatcher\EventDispatcher(),
            new \Psr\Log\NullLogger(),
            'channels',
            'categories',
            new \Portadesign\DataQualityBundle\Service\ProfileReadinessService($evaluationService, new \Psr\Log\NullLogger()),
            $profileResolver,
            $this->refresher,
        );
    }

    /**
     * @param list<\Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject> $scope
     */
    private function scopedRule(string $id, array $scope, string $requirementLevel = 'mandatory'): \Portadesign\DataQualityBundle\Resolver\ScopedQualityRule
    {
        return new \Portadesign\DataQualityBundle\Resolver\ScopedQualityRule(
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: $id, targetKey: null, requirementLevel: $requirementLevel),
            $scope,
        );
    }

    /**
     * @param list<\Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject> $channels
     * @param list<\Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject> $categories
     */
    private function product(array $channels, array $categories): \Portadesign\DataQualityBundle\Tests\Fixture\FakeProduct
    {
        $product = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeProduct();
        $product->setId(self::PRODUCT_ID);
        $product->setKey('test-product');
        $product->setFakeChannels($channels);
        $product->setFakeCategories($categories);

        return $product;
    }

    private function scope(int $id): \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject
    {
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();
        $object->setId($id);

        return $object;
    }
}
