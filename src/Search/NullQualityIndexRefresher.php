<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Search;

final readonly class NullQualityIndexRefresher implements \Portadesign\DataQualityBundle\Contract\QualityIndexRefresherInterface
{
    public function refresh(\Pimcore\Model\DataObject\Concrete $object): void
    {
    }

    public function refreshIds(array $productIds): void
    {
    }
}
