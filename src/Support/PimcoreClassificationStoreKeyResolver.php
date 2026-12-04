<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Support;

final class PimcoreClassificationStoreKeyResolver implements \Portadesign\DataQualityBundle\Contract\ClassificationStoreKeyResolverInterface
{
    public function resolveKeyId(string $keyCode, int $storeId): ?int
    {
        $keyConfig = \Pimcore\Model\DataObject\Classificationstore\KeyConfig::getByName($keyCode, $storeId);

        return $keyConfig instanceof \Pimcore\Model\DataObject\Classificationstore\KeyConfig ? $keyConfig->getId() : null;
    }

    public function listActiveKeys(int $storeId): array
    {
        $listing = new \Pimcore\Model\DataObject\Classificationstore\KeyConfig\Listing();
        $listing->setCondition('storeId = ? AND enabled = 1', [$storeId]);
        $listing->setOrderKey('name');
        $listing->setOrder('ASC');

        return \array_map(
            static fn (\Pimcore\Model\DataObject\Classificationstore\KeyConfig $keyConfig): array => ['code' => $keyConfig->getName(), 'title' => $keyConfig->getTitle()],
            $listing->getList(),
        );
    }
}
