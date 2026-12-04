<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Tests\Fixture;

final class FakeObjectWithAttributes extends \Pimcore\Model\DataObject\Concrete
{
    private ?\Pimcore\Model\DataObject\Classificationstore $attributes = null;

    public function setAttributes(?\Pimcore\Model\DataObject\Classificationstore $attributes): void
    {
        $this->attributes = $attributes;
    }

    public function getAttributes(): ?\Pimcore\Model\DataObject\Classificationstore
    {
        return $this->attributes;
    }
}
