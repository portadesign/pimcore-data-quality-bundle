<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\EventSubscriber;

final class WorkflowDetailsSubscriber implements \Symfony\Component\EventDispatcher\EventSubscriberInterface
{
    public const string ATTRIBUTE = 'blockedTransitions';

    private const array DATA_OBJECT_ELEMENT_TYPES = ['data-object', 'object'];

    public function __construct(
        private readonly \Pimcore\Workflow\Manager $workflowManager,
        private readonly \Symfony\Component\HttpFoundation\RequestStack $requestStack,
        private readonly \Psr\Log\LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [\Pimcore\Bundle\StudioBackendBundle\Workflow\Event\PreResponse\WorkflowDetailsEvent::EVENT_NAME => 'onWorkflowDetails'];
    }

    public function onWorkflowDetails(\Pimcore\Bundle\StudioBackendBundle\Workflow\Event\PreResponse\WorkflowDetailsEvent $event): void
    {
        $subject = $this->resolveSubject();

        if ($subject === null) {
            return;
        }

        $workflow = $this->workflowManager->getWorkflowIfExists($subject, $event->getWorkflowDetails()->getWorkflowName());

        if ($workflow === null) {
            return;
        }

        try {
            $blockedTransitions = $this->collectBlockedTransitions($workflow, $subject);
        } catch (\Throwable $exception) {
            $this->logger->error('Failed to collect blocked transitions for workflow {workflow}: {message}', [
                'workflow' => $event->getWorkflowDetails()->getWorkflowName(),
                'message' => $exception->getMessage(),
                'exception' => $exception,
            ]);

            return;
        }

        $event->addAdditionalAttribute(self::ATTRIBUTE, $blockedTransitions);
    }

    /**
     * Transitions leaving the subject's current place that are not enabled, each with every guard's blockers.
     *
     * @return list<array{name: string, label: string, blockers: list<array{code: string, message: string, parameters: array<string, mixed>}>}>
     */
    public function collectBlockedTransitions(\Symfony\Component\Workflow\WorkflowInterface $workflow, object $subject): array
    {
        $places = \array_keys($workflow->getMarking($subject)->getPlaces());
        $enabled = \array_map(static fn (\Symfony\Component\Workflow\Transition $transition): string => $transition->getName(), $workflow->getEnabledTransitions($subject));
        $blocked = [];

        foreach ($workflow->getDefinition()->getTransitions() as $transition) {
            $name = $transition->getName();

            if (isset($blocked[$name]) || \in_array($name, $enabled, true) || \array_intersect($transition->getFroms(), $places) === []) {
                continue;
            }

            $blockers = [];

            foreach ($workflow->buildTransitionBlockerList($subject, $name) as $blocker) {
                $blockers[] = [
                    'code' => $blocker->getCode(),
                    'message' => $blocker->getMessage(),
                    'parameters' => $blocker->getParameters(),
                ];
            }

            $blocked[$name] = [
                'name' => $name,
                'label' => $transition instanceof \Pimcore\Workflow\Transition ? $transition->getLabel() : $name,
                'blockers' => $blockers,
            ];
        }

        return \array_values($blocked);
    }

    private function resolveSubject(): ?\Pimcore\Model\DataObject\Concrete
    {
        $request = $this->requestStack->getCurrentRequest();

        if ($request === null || ! \in_array($request->query->get('elementType'), self::DATA_OBJECT_ELEMENT_TYPES, true)) {
            return null;
        }

        $subject = \Pimcore\Model\DataObject\Concrete::getById($request->query->getInt('elementId'));

        return $subject instanceof \Pimcore\Model\DataObject\Concrete ? $subject : null;
    }
}
