<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Tests\Fixture;

final class RecordingQualityIndexRefresher implements \Portadesign\DataQualityBundle\Contract\QualityIndexRefresherInterface
{
    /**
     * @var list<int>
     */
    public array $refreshedIds = [];

    /**
     * @var list<int>
     */
    public array $refreshedByIdIds = [];

    public function refreshIds(array $productIds): void
    {
        array_push($this->refreshedByIdIds, ...$productIds);
    }

    public function refresh(\Pimcore\Model\DataObject\Concrete $object): void
    {
        $this->refreshedIds[] = (int) $object->getId();
    }
}
