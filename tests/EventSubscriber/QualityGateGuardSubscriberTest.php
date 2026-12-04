<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Tests\EventSubscriber;

final class QualityGateGuardSubscriberTest extends \PHPUnit\Framework\TestCase
{
    use \Portadesign\DataQualityBundle\Tests\Fixture\CreatesQualityGateEvaluator;

    public function testSubscribesToGenericGuardEvent(): void
    {
        self::assertSame(['workflow.guard' => 'onGuard'], \Portadesign\DataQualityBundle\EventSubscriber\QualityGateGuardSubscriber::getSubscribedEvents());
    }

    public function testBlocksWithFailedChecksWhenGateFails(): void
    {
        $event = $this->guardEvent('publish');

        $this->subscriber($this->createGateEvaluator(
            [new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityGate('product:publish')],
            [new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 1, description: 'Brand', targetKey: null)],
            ['1' => false],
        ))->onGuard($event);

        self::assertTrue($event->isBlocked());
        $blocker = $this->firstBlocker($event);
        self::assertSame(\Portadesign\DataQualityBundle\EventSubscriber\QualityGateGuardSubscriber::BLOCKER_CODE, $blocker->getCode());
        self::assertSame('Missing: Brand.', $blocker->getMessage());
        self::assertSame('1', $blocker->getParameters()['failedChecks'][0]['ruleId']);
    }

    public function testAllowsWhenGatePasses(): void
    {
        $event = $this->guardEvent('publish');

        $this->subscriber($this->createGateEvaluator(
            [new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityGate('product:publish')],
            [new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 1, targetKey: null)],
            ['1' => true],
        ))->onGuard($event);

        self::assertFalse($event->isBlocked());
    }

    public function testAllowsTransitionWithoutGate(): void
    {
        $event = $this->guardEvent('revertToDraft');

        $this->subscriber($this->createGateEvaluator([new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityGate('product:publish')], [], []))->onGuard($event);

        self::assertFalse($event->isBlocked());
    }

    public function testBlocksWhenGateCannotBeEvaluated(): void
    {
        $event = $this->guardEvent('publish');

        $this->subscriber($this->createGateEvaluator(
            [new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityGate('product:publish')],
            [new \Portadesign\DataQualityBundle\Tests\Fixture\FakeQualityRule(id: 1, targetKey: null)],
            [],
            checkerSupports: false,
        ))->onGuard($event);

        self::assertTrue($event->isBlocked());
        self::assertSame(\Portadesign\DataQualityBundle\EventSubscriber\QualityGateGuardSubscriber::BLOCKER_CODE, $this->firstBlocker($event)->getCode());
    }

    private function subscriber(\Portadesign\DataQualityBundle\Service\QualityGateEvaluator $evaluator): \Portadesign\DataQualityBundle\EventSubscriber\QualityGateGuardSubscriber
    {
        return new \Portadesign\DataQualityBundle\EventSubscriber\QualityGateGuardSubscriber($evaluator, new \Psr\Log\NullLogger());
    }

    private function guardEvent(string $transition): \Symfony\Component\Workflow\Event\GuardEvent
    {
        $workflow = $this->createStub(\Symfony\Component\Workflow\WorkflowInterface::class);
        $workflow->method('getName')->willReturn('product');

        return new \Symfony\Component\Workflow\Event\GuardEvent(new \Portadesign\DataQualityBundle\Tests\Fixture\FakeProduct(), new \Symfony\Component\Workflow\Marking(['ready' => 1]), new \Symfony\Component\Workflow\Transition($transition, 'ready', 'live'), $workflow);
    }

    private function firstBlocker(\Symfony\Component\Workflow\Event\GuardEvent $event): \Symfony\Component\Workflow\TransitionBlocker
    {
        foreach ($event->getTransitionBlockerList() as $blocker) {
            return $blocker;
        }

        self::fail('No transition blocker was added.');
    }
}
