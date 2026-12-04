<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Tests\EventListener;

/**
 * Covers the dual-axis dispatch truth table in ProductQualityPostUpdateListener::evaluateScope():
 * whether a QualityThresholdCrossedEvent is dispatched (and in which direction) depending on the
 * previously persisted state vs. the freshly evaluated mandatoryComplete flag, exercised
 * independently for the channel and the category axis.
 *
 * QualityEvaluationService is used as a real instance rather than mocked (it's final, so PHPUnit
 * can't double it) — its behaviour is made deterministic via a single mandatory rule and a
 * mocked (non-final) QualityConfigurationResolver, giving the same control over the resulting
 * score/mandatoryComplete without needing to touch the class's finality.
 */
final class ProductQualityPostUpdateListenerTest extends \PHPUnit\Framework\TestCase
{
    private const int PRODUCT_ID = 1;
    private const int SCOPE_ID = 99;

    /**
     * @return iterable<string, array{0: string, 1: array{mandatory_complete: bool, score: float}|null, 2: bool, 3: ?string}>
     */
    public static function truthTableProvider(): iterable
    {
        foreach (['channel', 'category'] as $scopeType) {
            yield "{$scopeType}: no prior state, lands incomplete -> no dispatch" => [$scopeType, null, false, null];
            yield "{$scopeType}: no prior state, lands complete -> dispatch reached" => [$scopeType, null, true, 'reached'];
            yield "{$scopeType}: prior incomplete, now complete -> dispatch reached" => [
                $scopeType,
                ['mandatory_complete' => false, 'score' => 0.0],
                true,
                'reached',
            ];
            yield "{$scopeType}: prior complete, now incomplete -> dispatch lost" => [
                $scopeType,
                ['mandatory_complete' => true, 'score' => 100.0],
                false,
                'lost',
            ];
            yield "{$scopeType}: no change (complete -> complete) -> no dispatch, state still persisted" => [
                $scopeType,
                ['mandatory_complete' => true, 'score' => 100.0],
                true,
                null,
            ];
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('truthTableProvider')]
    public function testDispatchTruthTable(string $scopeType, ?array $previousState, bool $satisfied, ?string $expectedDirection): void
    {
        $expectedScore = $satisfied ? 100.0 : 0.0;

        $rule = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 1, targetKey: null);
        $checker = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeRuleChecker(static fn (): bool => true, ['1' => $satisfied]);

        $resolver = $this->createStub(\Portadesign\DataQualityBundle\Resolver\QualityConfigurationResolver::class);
        $resolver->method('loadActiveRules')->willReturn([$rule]);
        $resolver->method('filter')->willReturn([$rule]);

        $keyResolver = $this->createStub(\Portadesign\DataQualityBundle\Contract\ClassificationStoreKeyResolverInterface::class);
        $keyResolver->method('listActiveKeys')->willReturn([]);

        $evaluationService = new \Portadesign\DataQualityBundle\Service\QualityEvaluationService([$checker], $resolver, $keyResolver, 1);

        $stateRepository = $this->createMock(\Portadesign\DataQualityBundle\Contract\QualityScoreStateRepositoryInterface::class);
        $stateRepository->expects(self::once())
            ->method('getPreviousState')
            ->with(self::PRODUCT_ID, $scopeType, self::SCOPE_ID)
            ->willReturn($previousState);
        $stateRepository->expects(self::once())
            ->method('upsertState')
            ->with(self::PRODUCT_ID, $scopeType, self::SCOPE_ID, $satisfied, $expectedScore);

        $eventDispatcher = $this->createMock(\Symfony\Contracts\EventDispatcher\EventDispatcherInterface::class);

        if ($expectedDirection !== null) {
            $eventDispatcher->expects(self::once())
                ->method('dispatch')
                ->with(self::callback(function (\Portadesign\DataQualityBundle\Event\QualityThresholdCrossedEvent $event) use ($expectedDirection, $expectedScore): bool {
                    self::assertSame($expectedDirection, $event->getDirection());
                    self::assertSame($expectedScore, $event->getScore());

                    return true;
                }))
                ->willReturnArgument(0);
        } else {
            $eventDispatcher->expects(self::never())->method('dispatch');
        }

        $logger = $this->createMock(\Psr\Log\LoggerInterface::class);
        $logger->expects(self::never())->method('error');

        $listener = new \Portadesign\DataQualityBundle\EventListener\ProductQualityPostUpdateListener(
            $evaluationService,
            $resolver,
            $stateRepository,
            $eventDispatcher,
            $logger,
            'channels',
            'categories',
        );

        $scopeElement = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();
        $scopeElement->setId(self::SCOPE_ID);

        $product = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeProduct();
        $product->setId(self::PRODUCT_ID);
        $product->setKey('test-product');
        $product->setFakeChannels($scopeType === 'channel' ? [$scopeElement] : []);
        $product->setFakeCategories($scopeType === 'category' ? [$scopeElement] : []);

        $listener->onPostUpdate(new \Pimcore\Event\Model\DataObjectEvent($product));
    }

    public function testAutoSaveIsIgnored(): void
    {
        $resolver = $this->createMock(\Portadesign\DataQualityBundle\Resolver\QualityConfigurationResolver::class);
        $resolver->expects(self::never())->method('loadActiveRules');

        $keyResolver = $this->createStub(\Portadesign\DataQualityBundle\Contract\ClassificationStoreKeyResolverInterface::class);
        $keyResolver->method('listActiveKeys')->willReturn([]);

        $evaluationService = new \Portadesign\DataQualityBundle\Service\QualityEvaluationService([], $resolver, $keyResolver, 1);

        $stateRepository = $this->createMock(\Portadesign\DataQualityBundle\Contract\QualityScoreStateRepositoryInterface::class);
        $stateRepository->expects(self::never())->method('getPreviousState');
        $stateRepository->expects(self::never())->method('upsertState');

        $eventDispatcher = $this->createMock(\Symfony\Contracts\EventDispatcher\EventDispatcherInterface::class);
        $eventDispatcher->expects(self::never())->method('dispatch');

        $logger = $this->createStub(\Psr\Log\LoggerInterface::class);

        $listener = new \Portadesign\DataQualityBundle\EventListener\ProductQualityPostUpdateListener(
            $evaluationService,
            $resolver,
            $stateRepository,
            $eventDispatcher,
            $logger,
            'channels',
            'categories',
        );

        $product = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeProduct();
        $product->setId(self::PRODUCT_ID);

        $listener->onPostUpdate(new \Pimcore\Event\Model\DataObjectEvent($product, ['isAutoSave' => true]));
    }

    public function testSubscribesToPostAddAndPostUpdateAtPriorityTenSoItRunsBeforeGenericDataIndex(): void
    {
        self::assertSame(
            [
                \Pimcore\Event\DataObjectEvents::POST_ADD => ['onPostUpdate', 10],
                \Pimcore\Event\DataObjectEvents::POST_UPDATE => ['onPostUpdate', 10],
            ],
            \Portadesign\DataQualityBundle\EventListener\ProductQualityPostUpdateListener::getSubscribedEvents(),
        );
    }

    public function testNullChannelFieldSkipsChannelScopesWithoutLoggingAnError(): void
    {
        $rule = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 1, targetKey: null);
        $checker = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeRuleChecker(static fn (): bool => true, ['1' => true]);

        $resolver = $this->createStub(\Portadesign\DataQualityBundle\Resolver\QualityConfigurationResolver::class);
        $resolver->method('loadActiveRules')->willReturn([$rule]);
        $resolver->method('filter')->willReturn([$rule]);

        $keyResolver = $this->createStub(\Portadesign\DataQualityBundle\Contract\ClassificationStoreKeyResolverInterface::class);
        $keyResolver->method('listActiveKeys')->willReturn([]);

        $evaluationService = new \Portadesign\DataQualityBundle\Service\QualityEvaluationService([$checker], $resolver, $keyResolver, 1);

        $stateRepository = $this->createMock(\Portadesign\DataQualityBundle\Contract\QualityScoreStateRepositoryInterface::class);
        $stateRepository->method('getPreviousState')->willReturn(null);
        $stateRepository->expects(self::once())
            ->method('upsertState')
            ->with(self::PRODUCT_ID, 'category', self::SCOPE_ID, true, 100.0);

        $eventDispatcher = $this->createStub(\Symfony\Contracts\EventDispatcher\EventDispatcherInterface::class);
        $eventDispatcher->method('dispatch')->willReturnArgument(0);

        $logger = $this->createMock(\Psr\Log\LoggerInterface::class);
        $logger->expects(self::never())->method('error');

        $listener = new \Portadesign\DataQualityBundle\EventListener\ProductQualityPostUpdateListener(
            $evaluationService,
            $resolver,
            $stateRepository,
            $eventDispatcher,
            $logger,
            null,
            'categories',
        );

        $channel = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();
        $channel->setId(self::SCOPE_ID + 1);
        $category = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();
        $category->setId(self::SCOPE_ID);

        $product = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeProduct();
        $product->setId(self::PRODUCT_ID);
        $product->setKey('test-product');
        $product->setFakeChannels([$channel]);
        $product->setFakeCategories([$category]);

        $listener->onPostUpdate(new \Pimcore\Event\Model\DataObjectEvent($product));
    }

    public function testNonProductObjectIsIgnored(): void
    {
        $resolver = $this->createMock(\Portadesign\DataQualityBundle\Resolver\QualityConfigurationResolver::class);
        $resolver->expects(self::never())->method('loadActiveRules');

        $keyResolver = $this->createStub(\Portadesign\DataQualityBundle\Contract\ClassificationStoreKeyResolverInterface::class);
        $keyResolver->method('listActiveKeys')->willReturn([]);

        $evaluationService = new \Portadesign\DataQualityBundle\Service\QualityEvaluationService([], $resolver, $keyResolver, 1);

        $stateRepository = $this->createMock(\Portadesign\DataQualityBundle\Contract\QualityScoreStateRepositoryInterface::class);
        $stateRepository->expects(self::never())->method('getPreviousState');

        $eventDispatcher = $this->createMock(\Symfony\Contracts\EventDispatcher\EventDispatcherInterface::class);
        $eventDispatcher->expects(self::never())->method('dispatch');

        $logger = $this->createStub(\Psr\Log\LoggerInterface::class);

        $listener = new \Portadesign\DataQualityBundle\EventListener\ProductQualityPostUpdateListener(
            $evaluationService,
            $resolver,
            $stateRepository,
            $eventDispatcher,
            $logger,
            'channels',
            'categories',
        );

        $listener->onPostUpdate(new \Pimcore\Event\Model\DataObjectEvent(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject()));
    }
}
