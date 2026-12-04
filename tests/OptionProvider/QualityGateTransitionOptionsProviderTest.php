<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Tests\OptionProvider;

final class QualityGateTransitionOptionsProviderTest extends \PHPUnit\Framework\TestCase
{
    public function testOptionsAreWorkflowTransitionPairsOfTheTargetClass(): void
    {
        $catalog = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeWorkflowTransitionCatalog([
            ['workflow' => 'product', 'workflowLabel' => 'Product', 'transition' => 'publish', 'label' => 'Publish'],
        ]);
        $owner = new class () {
            public function getTargetClass(): string
            {
                return 'Product';
            }
        };

        $options = (new \Portadesign\DataQualityBundle\OptionProvider\QualityGateTransitionOptionsProvider($catalog))->getOptions(['object' => $owner], new \Pimcore\Model\DataObject\ClassDefinition\Data\Select());

        self::assertSame([['key' => 'Product › Publish', 'value' => 'product:publish']], $options);
        self::assertSame(['Product'], $catalog->requestedClassNames);
    }

    public function testListsAllWorkflowsWithoutTargetClass(): void
    {
        $catalog = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeWorkflowTransitionCatalog();

        (new \Portadesign\DataQualityBundle\OptionProvider\QualityGateTransitionOptionsProvider($catalog))->getOptions([], new \Pimcore\Model\DataObject\ClassDefinition\Data\Select());

        self::assertSame([null], $catalog->requestedClassNames);
    }
}
