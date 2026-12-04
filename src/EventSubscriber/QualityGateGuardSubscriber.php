<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\EventSubscriber;

final class QualityGateGuardSubscriber implements \Symfony\Component\EventDispatcher\EventSubscriberInterface
{
    public const string BLOCKER_CODE = 'dq_gate';

    public function __construct(
        private readonly \Portadesign\DataQualityBundle\Service\QualityGateEvaluator $gateEvaluator,
        private readonly \Psr\Log\LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return ['workflow.guard' => 'onGuard'];
    }

    public function onGuard(\Symfony\Component\Workflow\Event\GuardEvent $event): void
    {
        $subject = $event->getSubject();

        if (! $subject instanceof \Pimcore\Model\DataObject\Concrete) {
            return;
        }

        try {
            $result = $this->gateEvaluator->evaluate($subject, $event->getWorkflowName(), $event->getTransition()->getName());
        } catch (\Throwable $exception) {
            $this->logger->error('QualityGateGuardSubscriber: failed evaluating gate {workflow}:{transition} for object {objectId}: {message}', [
                'workflow' => $event->getWorkflowName(),
                'transition' => $event->getTransition()->getName(),
                'objectId' => $subject->getId(),
                'message' => $exception->getMessage(),
                'exception' => $exception,
            ]);
            $event->addTransitionBlocker(new \Symfony\Component\Workflow\TransitionBlocker('Quality gate could not be evaluated.', self::BLOCKER_CODE, ['failedChecks' => []]));

            return;
        }

        if ($result === null || $result->passed()) {
            return;
        }

        $failedChecks = $result->failedChecks();

        $event->addTransitionBlocker(new \Symfony\Component\Workflow\TransitionBlocker(
            \sprintf('Missing: %s.', \implode(', ', \array_map(
                static fn (\Portadesign\DataQualityBundle\Dto\QualityCheck $check): string => $check->label !== '' ? $check->label : $check->ruleName,
                $failedChecks,
            ))),
            self::BLOCKER_CODE,
            ['failedChecks' => \array_map(static fn (\Portadesign\DataQualityBundle\Dto\QualityCheck $check): array => $check->toArray(), $failedChecks)],
        ));
    }
}
