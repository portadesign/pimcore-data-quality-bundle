<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Tests\Support;

final class PimcoreWorkflowTransitionCatalogTest extends \PHPUnit\Framework\TestCase
{
    public function testSupportCheckFailureIsTreatedAsUnsupportedRatherThanThrowing(): void
    {
        $manager = $this->createStub(\Pimcore\Workflow\Manager::class);
        $manager->method('getAllWorkflows')->willReturn(['product']);
        $manager->method('getWorkflowIfExists')->willThrowException(new \Error('uninitialized typed property'));

        $catalog = new \Portadesign\DataQualityBundle\Support\PimcoreWorkflowTransitionCatalog($manager);

        self::assertSame([], $catalog->listTransitions('Product'));
    }
}
