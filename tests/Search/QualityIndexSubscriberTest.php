<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Tests\Search;

final class QualityIndexSubscriberTest extends \PHPUnit\Framework\TestCase
{
    private const int PRODUCT_ID = 5;

    private const string EMPTY_LISTS_JSON = '{"readyChannelIds":[],"incompleteChannelIds":[],"readyCategoryIds":[],"incompleteCategoryIds":[],"readyProfileIds":[],"incompleteProfileIds":[]}';

    private \Portadesign\DataQualityBundle\Tests\Fixture\InMemoryQualityScoreStateRepository $repository;

    private \Portadesign\DataQualityBundle\Search\QualityIndexSubscriber $subscriber;

    protected function setUp(): void
    {
        $this->repository = new \Portadesign\DataQualityBundle\Tests\Fixture\InMemoryQualityScoreStateRepository();
        $this->subscriber = new \Portadesign\DataQualityBundle\Search\QualityIndexSubscriber($this->repository);
    }

    public function testProductWithoutAnyRowGetsAllSixListsAsEmptyArrays(): void
    {
        self::assertSame(self::EMPTY_LISTS_JSON, json_encode($this->subscriber->indexData(self::PRODUCT_ID), JSON_THROW_ON_ERROR));
    }

    public function testRowsAreSplitByScopeTypeAndCompleteness(): void
    {
        $this->repository->seed(self::PRODUCT_ID, 'channel', 470, mandatoryComplete: true);
        $this->repository->seed(self::PRODUCT_ID, 'channel', 12, mandatoryComplete: false);
        $this->repository->seed(self::PRODUCT_ID, 'category', 30, mandatoryComplete: true);
        $this->repository->seed(self::PRODUCT_ID, 'category', 31, mandatoryComplete: false);
        $this->repository->seed(self::PRODUCT_ID, 'profile', 700, mandatoryComplete: true);
        $this->repository->seed(self::PRODUCT_ID, 'profile', 701, mandatoryComplete: false);
        $this->repository->seed(6, 'channel', 999, mandatoryComplete: true);

        self::assertSame(
            [
                'readyChannelIds' => [470],
                'incompleteChannelIds' => [12],
                'readyCategoryIds' => [30],
                'incompleteCategoryIds' => [31],
                'readyProfileIds' => [700],
                'incompleteProfileIds' => [701],
            ],
            $this->subscriber->indexData(self::PRODUCT_ID),
        );
    }

    public function testRowOfAnUnknownScopeTypeIsIgnored(): void
    {
        $this->repository->seed(self::PRODUCT_ID, 'warehouse', 9, mandatoryComplete: true);

        self::assertSame(self::EMPTY_LISTS_JSON, json_encode($this->subscriber->indexData(self::PRODUCT_ID), JSON_THROW_ON_ERROR));
    }

    public function testListsStayJsonArraysAfterDeduplicatingIds(): void
    {
        $repository = $this->createStub(\Portadesign\DataQualityBundle\Contract\QualityScoreStateRepositoryInterface::class);
        $repository->method('findStates')->willReturn([
            ['scope_type' => 'channel', 'scope_id' => 470, 'mandatory_complete' => true, 'score' => 100.0],
            ['scope_type' => 'channel', 'scope_id' => 470, 'mandatory_complete' => true, 'score' => 100.0],
            ['scope_type' => 'channel', 'scope_id' => 12, 'mandatory_complete' => true, 'score' => 100.0],
        ]);

        $readyChannelIds = (new \Portadesign\DataQualityBundle\Search\QualityIndexSubscriber($repository))->indexData(self::PRODUCT_ID)['readyChannelIds'];

        self::assertSame('[470,12]', json_encode($readyChannelIds, JSON_THROW_ON_ERROR));
    }

    public function testUpdateEventForAProductAddsDataQualityAndKeepsOtherCustomFields(): void
    {
        $this->repository->seed(self::PRODUCT_ID, 'channel', 470, mandatoryComplete: true);
        $product = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeProduct();
        $product->setId(self::PRODUCT_ID);
        $event = new \Pimcore\Bundle\GenericDataIndexBundle\Event\DataObject\UpdateIndexDataEvent($product, ['other' => ['x' => 1]]);

        $this->subscriber->onUpdateIndexData($event);

        self::assertSame(
            [
                'other' => ['x' => 1],
                'dataQuality' => [
                    'readyChannelIds' => [470],
                    'incompleteChannelIds' => [],
                    'readyCategoryIds' => [],
                    'incompleteCategoryIds' => [],
                    'readyProfileIds' => [],
                    'incompleteProfileIds' => [],
                ],
            ],
            $event->getCustomFields(),
        );
    }

    public function testUpdateEventForANonProductIsLeftAlone(): void
    {
        $this->repository->seed(self::PRODUCT_ID, 'channel', 470, mandatoryComplete: true);
        $object = new \Portadesign\DataQualityBundle\Tests\Fixture\FakeCoreFieldObject();
        $object->setId(self::PRODUCT_ID);
        $event = new \Pimcore\Bundle\GenericDataIndexBundle\Event\DataObject\UpdateIndexDataEvent($object, ['other' => 1]);

        $this->subscriber->onUpdateIndexData($event);

        self::assertSame(['other' => 1], $event->getCustomFields());
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function mappingClasses(): iterable
    {
        yield 'Product gets the mapping' => ['Product', true];
        yield 'another class does not' => ['Brand', false];
        yield 'class name is matched exactly' => ['product', false];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('mappingClasses')]
    public function testMappingDeclaresSixIntegerFieldsForProductOnly(string $className, bool $expectsMapping): void
    {
        $classDefinition = $this->createStub(\Pimcore\Model\DataObject\ClassDefinitionInterface::class);
        $classDefinition->method('getName')->willReturn($className);
        $event = new \Pimcore\Bundle\GenericDataIndexBundle\Event\DataObject\ExtractMappingEvent($classDefinition, ['existing' => ['type' => 'keyword']]);

        $this->subscriber->onExtractMapping($event);

        $expected = ['existing' => ['type' => 'keyword']];

        if ($expectsMapping) {
            $expected['dataQuality'] = ['properties' => array_fill_keys(
                ['readyChannelIds', 'incompleteChannelIds', 'readyCategoryIds', 'incompleteCategoryIds', 'readyProfileIds', 'incompleteProfileIds'],
                ['type' => 'integer'],
            )];
        }

        self::assertSame($expected, $event->getCustomFieldsMapping());
    }
}
