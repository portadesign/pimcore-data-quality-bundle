<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Tests\EventSubscriber;

final class WorkflowDetailsSubscriberTest extends \PHPUnit\Framework\TestCase
{
    public function testListsOnlyBlockedTransitionsLeavingCurrentPlace(): void
    {
        $dispatcher = new \Symfony\Component\EventDispatcher\EventDispatcher();
        $dispatcher->addListener('workflow.product.guard.markReady', static function (\Symfony\Component\Workflow\Event\GuardEvent $event): void {
            $event->addTransitionBlocker(new \Symfony\Component\Workflow\TransitionBlocker('Missing: Brand.', 'dq_gate', ['failedChecks' => []]));
        });
        $dispatcher->addListener('workflow.product.guard.proposeChange', static function (\Symfony\Component\Workflow\Event\GuardEvent $event): void {
            $event->setBlocked(true, 'Proposing a change requires the Sales Manager role.');
        });

        $workflow = new \Symfony\Component\Workflow\StateMachine(
            new \Symfony\Component\Workflow\Definition(
                ['draft', 'enriched', 'ready', 'changeRequested'],
                [
                    new \Symfony\Component\Workflow\Transition('startEnrichment', 'draft', 'enriched'),
                    new \Symfony\Component\Workflow\Transition('markReady', 'enriched', 'ready'),
                    new \Symfony\Component\Workflow\Transition('revertToDraft', 'enriched', 'draft'),
                    new \Symfony\Component\Workflow\Transition('revertToDraft', 'ready', 'draft'),
                    new \Symfony\Component\Workflow\Transition('proposeChange', 'enriched', 'changeRequested'),
                ],
            ),
            new \Symfony\Component\Workflow\MarkingStore\MethodMarkingStore(true, 'workflowState'),
            $dispatcher,
            'product',
        );

        $blocked = $this->subscriber()->collectBlockedTransitions($workflow, new \Portadesign\DataQualityBundle\Tests\Fixture\FakeWorkflowSubject('enriched'));

        self::assertSame(['markReady', 'proposeChange'], \array_column($blocked, 'name'));
        self::assertSame('dq_gate', $blocked[0]['blockers'][0]['code']);
        self::assertSame('Missing: Brand.', $blocked[0]['blockers'][0]['message']);
        self::assertSame('Proposing a change requires the Sales Manager role.', $blocked[1]['blockers'][0]['message']);
    }

    private function subscriber(): \Portadesign\DataQualityBundle\EventSubscriber\WorkflowDetailsSubscriber
    {
        return new \Portadesign\DataQualityBundle\EventSubscriber\WorkflowDetailsSubscriber($this->createStub(\Pimcore\Workflow\Manager::class), new \Symfony\Component\HttpFoundation\RequestStack(), new \Psr\Log\NullLogger());
    }
}
