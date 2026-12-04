<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Mcp;

final readonly class GetDataQualityReadinessTool
{
    private const MAX_PRODUCT_IDS = 200;

    public function __construct(
        private \Portadesign\DataQualityBundle\Contract\QualityScoreStateRepositoryInterface $stateRepository,
        private \Symfony\Bundle\SecurityBundle\Security $security,
    ) {
    }

    /**
     * @param list<mixed>|null $productIds
     */
    #[\Mcp\Capability\Attribute\McpTool(
        name: 'get_data_quality_readiness',
        description: 'Data quality readiness of Products: per Channel and per quality profile, how many products are ready (all mandatory quality rules met) and how many are incomplete; with "productIds", the ready and incomplete Channel, Category and profile ids of each of those products. Profile ids are DataQualityConfiguration object ids (profiles scoped to exactly one Category and one Channel). '
            . 'To keep only quality-passing products in a Feed Configuration, write a PQL filter on the indexed fields dataQuality.readyChannelIds and dataQuality.readyProfileIds, e.g. `dataQuality.readyChannelIds = 470` or `dataQuality.readyProfileIds = 18605`; on these list fields `=` means "contains" and `!=` excludes products whose list contains the id (also usable with incompleteChannelIds, readyCategoryIds, incompleteCategoryIds, incompleteProfileIds). '
            . 'Requires the "portadesign_data_quality_report" permission, like the Data Quality report. The counts cover all products, unpublished ones and ones outside the user\'s workspaces included, exactly as the report does; per-product results leave out products the user may not view. Read-only.',
        annotations: new \Mcp\Schema\ToolAnnotations(readOnlyHint: true, openWorldHint: false),
    )]
    public function execute(
        #[\Mcp\Capability\Attribute\Schema(definition: ['type' => ['integer', 'string'], 'description' => 'Only this Channel object id. Omit for every Channel.'])]
        int|string|null $channelId = null,
        #[\Mcp\Capability\Attribute\Schema(definition: ['type' => ['integer', 'string'], 'description' => 'Only this quality profile (DataQualityConfiguration object id). Omit for every profile.'])]
        int|string|null $profileId = null,
        #[\Mcp\Capability\Attribute\Schema(definition: ['type' => 'array', 'items' => ['type' => ['integer', 'string']], 'description' => 'Product object ids (at most 200) to return per-product readiness for. Omit for counts only.'])]
        ?array $productIds = null,
    ): \Mcp\Schema\Result\CallToolResult {
        $user = $this->currentUser();

        if ($user === null) {
            return $this->error('No authenticated user.');
        }

        if (! $user->isAllowed(\Portadesign\DataQualityBundle\Installer::PERMISSION_KEY)) {
            return $this->error('Not allowed to read data quality results: the "' . \Portadesign\DataQualityBundle\Installer::PERMISSION_KEY . '" permission is missing.');
        }

        $channel = self::positiveId($channelId);
        $profile = self::positiveId($profileId);

        if ($channel === false) {
            return $this->error('"channelId" must be a positive integer object id.');
        }

        if ($profile === false) {
            return $this->error('"profileId" must be a positive integer object id.');
        }

        $products = $productIds === null ? [] : self::positiveIds($productIds);

        if ($products === null) {
            return $this->error('"productIds" must be a list of at most ' . self::MAX_PRODUCT_IDS . ' positive integer object ids.');
        }

        $onlyProfile = $profile !== null && $channel === null;
        $onlyChannel = $channel !== null && $profile === null;

        $result = [
            'channels' => $onlyProfile ? [] : $this->counts(\Portadesign\DataQualityBundle\Contract\QualityScoreStateRepositoryInterface::SCOPE_CHANNEL, $channel, 'channelId'),
            'profiles' => $onlyChannel ? [] : $this->counts(\Portadesign\DataQualityBundle\Contract\QualityScoreStateRepositoryInterface::SCOPE_PROFILE, $profile, 'profileId'),
        ];

        if ($productIds !== null) {
            $result['products'] = $this->products($products, $user);
        }

        return new \Mcp\Schema\Result\CallToolResult(content: [
            new \Mcp\Schema\Content\TextContent(text: \json_encode($result, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE)),
        ]);
    }

    /**
     * @return list<array<string, int|string>>
     */
    private function counts(string $scopeType, ?int $scopeId, string $idKey): array
    {
        return \array_map(fn (array $row): array => [
            $idKey => $row['scope_id'],
            'name' => $this->scopeName($row['scope_id']),
            'ready' => $row['ready'],
            'incomplete' => $row['incomplete'],
            'readyPublished' => $row['ready_published'],
        ], $this->stateRepository->countByScope($scopeType, $scopeId));
    }

    /**
     * @param list<int> $productIds
     *
     * @return list<array<string, mixed>>
     */
    private function products(array $productIds, \Pimcore\Model\User $user): array
    {
        $products = [];

        foreach ($productIds as $productId) {
            $product = \Pimcore\Model\DataObject::getById($productId);

            if (! $product instanceof \Pimcore\Model\DataObject\Product || ! $product->isAllowed('view', $user)) {
                continue;
            }

            $products[] = [
                'productId' => $productId,
                'path' => $product->getRealFullPath(),
                'published' => $product->isPublished(),
                ...\Portadesign\DataQualityBundle\Support\QualityScopeLists::fromStates($this->stateRepository->findStates($productId)),
            ];
        }

        return $products;
    }

    private function scopeName(int $objectId): string
    {
        $object = \Pimcore\Model\DataObject::getById($objectId);

        if (! $object instanceof \Pimcore\Model\DataObject\Concrete) {
            return '';
        }

        if (\method_exists($object, 'getName')) {
            $name = $object->getName();

            if (\is_string($name) && $name !== '') {
                return $name;
            }
        }

        return (string) $object->getKey();
    }

    private function currentUser(): ?\Pimcore\Model\User
    {
        $user = $this->security->getUser();

        return $user instanceof \Pimcore\Security\User\User ? $user->getUser() : null;
    }

    private static function positiveId(int|string|null $value): int|false|null
    {
        if ($value === null) {
            return null;
        }

        if (\is_string($value)) {
            if (\preg_match('/^[1-9][0-9]{0,9}$/', $value) !== 1) {
                return false;
            }

            $value = (int) $value;
        }

        return $value > 0 && $value <= 4294967295 ? $value : false;
    }

    /**
     * @param array<mixed> $values
     *
     * @return list<int>|null
     */
    private static function positiveIds(array $values): ?array
    {
        if (\count($values) > self::MAX_PRODUCT_IDS) {
            return null;
        }

        $ids = [];

        foreach ($values as $value) {
            $id = \is_int($value) || \is_string($value) ? self::positiveId($value) : false;

            if (! \is_int($id)) {
                return null;
            }

            $ids[$id] = $id;
        }

        return \array_values($ids);
    }

    private function error(string $message): \Mcp\Schema\Result\CallToolResult
    {
        return new \Mcp\Schema\Result\CallToolResult(
            content: [new \Mcp\Schema\Content\TextContent(text: \json_encode(['error' => $message], \JSON_THROW_ON_ERROR))],
            isError: true,
        );
    }
}
