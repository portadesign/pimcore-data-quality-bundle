<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Observer;

/**
 * Shared write-a-Note-on-threshold-crossed logic for ChannelNoteObserver/CategoryNoteObserver, so
 * the two axes can't drift out of sync: subclasses only supply which element to target and the
 * scope label used in the note wording.
 */
abstract class AbstractQualityNoteObserver implements \Portadesign\DataQualityBundle\Contract\QualityObserverInterface
{
    public function __construct(
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%portadesign_data_quality.note_author_user_id%')]
        private readonly int $noteAuthorUserId,
    ) {
    }

    public function onThresholdReached(\Portadesign\DataQualityBundle\Event\QualityThresholdCrossedEvent $event): void
    {
        $this->writeNote($event, reached: true);
    }

    public function onThresholdLost(\Portadesign\DataQualityBundle\Event\QualityThresholdCrossedEvent $event): void
    {
        $this->writeNote($event, reached: false);
    }

    abstract protected function getScope(\Portadesign\DataQualityBundle\Event\QualityThresholdCrossedEvent $event): ?\Pimcore\Model\DataObject\Concrete;

    /**
     * Lowercase noun used in the note wording, e.g. "channel" or "category".
     */
    abstract protected function getScopeLabel(): string;

    private function writeNote(\Portadesign\DataQualityBundle\Event\QualityThresholdCrossedEvent $event, bool $reached): void
    {
        $scope = $this->getScope($event);

        if ($scope === null) {
            return;
        }

        $product = $event->getObject();
        $score = $event->getScore();
        $label = $this->getScopeLabel();

        $note = new \Pimcore\Model\Element\Note();
        $note->setElement($scope);
        $note->setType('Quality threshold');
        $note->setTitle($reached
            ? \sprintf('%s — quality complete for this %s', $product->getKey(), $label)
            : \sprintf('%s — no longer meets mandatory requirements for this %s', $product->getKey(), $label));
        $note->setDescription($reached
            ? \sprintf('Product "%s" now satisfies all mandatory quality rules for this %s (score: %.2f).', $product->getKey(), $label, $score)
            : \sprintf('Product "%s" no longer satisfies all mandatory quality rules for this %s (score: %.2f).', $product->getKey(), $label, $score));
        $note->setDate(\time());
        $note->setUser($this->noteAuthorUserId);
        $note->save();
    }
}
