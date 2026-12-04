<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Contract;

interface QualityIndexRefresherInterface
{
    public function refresh(\Pimcore\Model\DataObject\Concrete $object): void;

    /**
     * Requests re-indexing of Products by id; may complete asynchronously, the index may not be updated on return.
     *
     * @param list<int> $productIds
     */
    public function refreshIds(array $productIds): void;
}
