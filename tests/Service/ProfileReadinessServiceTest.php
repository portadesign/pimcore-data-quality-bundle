<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Tests\Service;

final class ProfileReadinessServiceTest extends \PHPUnit\Framework\TestCase
{
    private \Portadesign\DataQualityBundle\Tests\Fixture\FakeNamedScopeObject $showerEnclosures;

    private \Portadesign\DataQualityBundle\Tests\Fixture\FakeNamedScopeObject $installation;

    private \Portadesign\DataQualityBundle\Tests\Fixture\FakeNamedScopeObject $siko;

    private \Portadesign\DataQualityBundle\Tests\Fixture\FakeNamedScopeObject $leroyMerlin;

    protected function setUp(): void
    {
        $this->showerEnclosures = $this->scopeObject(10, 'Shower enclosures');
        $this->installation = $this->scopeObject(11, 'Installation');
        $this->siko = $this->scopeObject(20, 'siko.cz');
        $this->leroyMerlin = $this->scopeObject(21, 'Leroy Merlin');
    }

    public function testCombinationWithoutProfileIsNotConfigured(): void
    {
        $readiness = $this->service([])->evaluatePair(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject(), $this->installation, $this->siko, [], []);

        self::assertSame(\Portadesign\DataQualityBundle\Dto\ProfileReadiness::STATUS_NOT_CONFIGURED, $readiness->status);
        self::assertNull($readiness->result);
        self::assertFalse($readiness->isReady());
    }

    public function testProfileWithOnlyRecommendedRequirementsIsNotConfiguredRatherThanReady(): void
    {
        $profile = $this->profile(1, [$this->showerEnclosures, $this->siko]);
        $rules = [
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 'global'),
            new \Portadesign\DataQualityBundle\Resolver\ScopedQualityRule(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 'r', requirementLevel: 'recommended'), $profile->scopeObjects),
        ];

        $readiness = $this->service(['global' => true, 'r' => true])->evaluatePair(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject(), $this->showerEnclosures, $this->siko, $rules, [$profile]);

        self::assertSame(\Portadesign\DataQualityBundle\Dto\ProfileReadiness::STATUS_NOT_CONFIGURED, $readiness->status);
        self::assertSame(1, $readiness->profileId);
    }

    public function testProfileReadinessCountsOwnCategoryAndChannelRulesOnly(): void
    {
        $siko = $this->profile(1, [$this->showerEnclosures, $this->siko], ['sikoOnly']);
        $leroyMerlin = $this->profile(2, [$this->showerEnclosures, $this->leroyMerlin], ['leroyMerlinOnly']);
        $rules = [
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 'global'),
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 'category', dependentObjects: [$this->showerEnclosures]),
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 'otherCategory', dependentObjects: [$this->installation]),
            new \Portadesign\DataQualityBundle\Resolver\ScopedQualityRule(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 'sikoOnly'), $siko->scopeObjects),
            new \Portadesign\DataQualityBundle\Resolver\ScopedQualityRule(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 'leroyMerlinOnly'), $leroyMerlin->scopeObjects),
        ];
        $service = $this->service(['global' => true, 'category' => true, 'otherCategory' => false, 'sikoOnly' => true, 'leroyMerlinOnly' => false]);

        $readiness = $service->evaluate(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject(), [$this->showerEnclosures], [$this->siko, $this->leroyMerlin], $rules, [$siko, $leroyMerlin]);

        self::assertCount(2, $readiness);
        self::assertSame(\Portadesign\DataQualityBundle\Dto\ProfileReadiness::STATUS_READY, $readiness[0]->status);
        self::assertSame(['global', 'category', 'sikoOnly'], $this->ruleIds($readiness[0]));
        self::assertSame(\Portadesign\DataQualityBundle\Dto\ProfileReadiness::STATUS_INCOMPLETE, $readiness[1]->status);
        self::assertSame(['global', 'category', 'leroyMerlinOnly'], $this->ruleIds($readiness[1]));
    }

    public function testChannelWideProfileConfiguresEveryCategoryOnThatChannel(): void
    {
        $channelWide = $this->profile(3, [$this->leroyMerlin], ['length']);
        $pair = $this->profile(2, [$this->showerEnclosures, $this->leroyMerlin], ['pairOnly']);
        $rules = [
            new \Portadesign\DataQualityBundle\Resolver\ScopedQualityRule(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 'length'), $channelWide->scopeObjects),
            new \Portadesign\DataQualityBundle\Resolver\ScopedQualityRule(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 'pairOnly'), $pair->scopeObjects),
        ];
        $service = $this->service(['length' => false, 'pairOnly' => true]);

        $installation = $service->evaluatePair(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject(), $this->installation, $this->leroyMerlin, $rules, [$channelWide, $pair]);
        $showerEnclosures = $service->evaluatePair(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject(), $this->showerEnclosures, $this->leroyMerlin, $rules, [$channelWide, $pair]);

        self::assertSame(\Portadesign\DataQualityBundle\Dto\ProfileReadiness::STATUS_INCOMPLETE, $installation->status);
        self::assertSame(['length'], $this->ruleIds($installation));
        self::assertSame(3, $installation->profileId);
        self::assertSame(['length', 'pairOnly'], $this->ruleIds($showerEnclosures));
        self::assertSame(2, $showerEnclosures->profileId);
        self::assertSame('Profile 2 + Profile 3', $showerEnclosures->profileName);
    }

    public function testTwoProfilesWithTheSameScopeAreAmbiguous(): void
    {
        $profiles = [
            $this->profile(1, [$this->showerEnclosures, $this->siko]),
            $this->profile(2, [$this->siko, $this->showerEnclosures]),
        ];

        $readiness = $this->service([])->evaluatePair(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject(), $this->showerEnclosures, $this->siko, [], $profiles);

        self::assertSame(\Portadesign\DataQualityBundle\Dto\ProfileReadiness::STATUS_AMBIGUOUS, $readiness->status);
    }

    public function testProfileScopedBeyondTheCombinationOrToAnotherChannelDoesNotConfigureIt(): void
    {
        $brand = $this->scopeObject(30, 'Brand');
        $profiles = [
            $this->profile(1, [$this->showerEnclosures, $this->siko, $brand]),
            $this->profile(2, [$this->showerEnclosures, $this->leroyMerlin]),
        ];

        $readiness = $this->service([])->evaluatePair(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject(), $this->showerEnclosures, $this->siko, [], $profiles);

        self::assertSame(\Portadesign\DataQualityBundle\Dto\ProfileReadiness::STATUS_NOT_CONFIGURED, $readiness->status);
        self::assertNull($readiness->profileId);
        self::assertNull($readiness->profileName);
    }

    public function testFailingEvaluationIsReportedAsErrorForTheProfileAndLogged(): void
    {
        $profile = $this->profile(4, [$this->showerEnclosures, $this->siko], ['sikoOnly']);
        $rules = [new \Portadesign\DataQualityBundle\Resolver\ScopedQualityRule(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 'sikoOnly'), $profile->scopeObjects)];
        $logger = new class extends \Psr\Log\AbstractLogger {
            /** @var list<string> */
            public array $errors = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                if ($level === 'error') {
                    $this->errors[] = (string) $message;
                }
            }
        };

        $readiness = $this->service([], $logger, checkerSupportsRules: false)->evaluatePair(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject(), $this->showerEnclosures, $this->siko, $rules, [$profile]);

        self::assertSame(\Portadesign\DataQualityBundle\Dto\ProfileReadiness::STATUS_ERROR, $readiness->status);
        self::assertSame(4, $readiness->profileId);
        self::assertNull($readiness->result);
        self::assertFalse($readiness->isReady());
        self::assertCount(1, $logger->errors);
    }

    public function testScopedRuleMergesConfigurationScopeWithOwnDependents(): void
    {
        $rule = new \Portadesign\DataQualityBundle\Resolver\ScopedQualityRule(
            new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 'r', dependentObjects: [$this->siko, $this->installation]),
            [$this->showerEnclosures, $this->siko],
        );

        self::assertSame([10, 20, 11], \array_map(static fn (\Pimcore\Model\DataObject\Concrete $object): ?int => $object->getId(), $rule->getDependentObjects()));
        self::assertSame('r', $rule->getId());
    }

    /**
     * @param array<string, bool> $resultsByRuleId
     */
    private function service(array $resultsByRuleId, ?\Psr\Log\LoggerInterface $logger = null, bool $checkerSupportsRules = true): \Portadesign\DataQualityBundle\Service\ProfileReadinessService
    {
        $keyResolver = $this->createStub(\Portadesign\DataQualityBundle\Contract\ClassificationStoreKeyResolverInterface::class);
        $keyResolver->method('listActiveKeys')->willReturn([]);

        $evaluationService = new \Portadesign\DataQualityBundle\Service\QualityEvaluationService(
            [new \Portadesign\DataQualityBundle\Tests\Fixture\FakeRuleChecker(static fn (): bool => $checkerSupportsRules, $resultsByRuleId)],
            new \Portadesign\DataQualityBundle\Resolver\QualityConfigurationResolver(),
            $keyResolver,
            1,
        );

        return new \Portadesign\DataQualityBundle\Service\ProfileReadinessService($evaluationService, $logger ?? new \Psr\Log\NullLogger());
    }

    /**
     * @param list<\Pimcore\Model\DataObject\Concrete> $scopeObjects
     * @param list<string>   $mandatoryRuleIds
     */
    private function profile(int $id, array $scopeObjects, array $mandatoryRuleIds = []): \Portadesign\DataQualityBundle\Dto\QualityProfile
    {
        return new \Portadesign\DataQualityBundle\Dto\QualityProfile($id, 'Profile ' . $id, $scopeObjects, [], $mandatoryRuleIds);
    }

    private function scopeObject(int $id, string $name): \Portadesign\DataQualityBundle\Tests\Fixture\FakeNamedScopeObject
    {
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeNamedScopeObject();
        $object->setId($id);
        $object->setName($name);

        return $object;
    }

    /**
     * @return list<string>
     */
    private function ruleIds(\Portadesign\DataQualityBundle\Dto\ProfileReadiness $readiness): array
    {
        return \array_map(static fn (array $check): string => $check['ruleId'], $readiness->toArray()['checks']);
    }
}
