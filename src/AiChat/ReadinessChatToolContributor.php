<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\AiChat;

final readonly class ReadinessChatToolContributor implements \Portadesign\AiBundle\Contract\ChatMcpToolAllowlistContributorInterface
{
    public const string TOOL_NAME = 'get_data_quality_readiness';

    /**
     * @return list<string>
     */
    public function chatMcpToolNames(): array
    {
        return [self::TOOL_NAME];
    }
}
