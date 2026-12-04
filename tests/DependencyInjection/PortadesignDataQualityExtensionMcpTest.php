<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Tests\DependencyInjection;

final class PortadesignDataQualityExtensionMcpTest extends \PHPUnit\Framework\TestCase
{
    private const SYMFONY_MCP = 'Symfony\\AI\\McpBundle\\McpBundle';
    private const PORTADESIGN_MCP = 'Portadesign\\PimcoreMcpBundle\\PimcoreMcpBundle';
    private const PORTADESIGN_AI = 'Portadesign\\AiBundle\\PortadesignAiBundle';

    /**
     * @return iterable<string, array{list<string>, bool, bool}>
     */
    public static function bundleSets(): iterable
    {
        yield 'no bundles' => [[], false, false];
        yield 'only Symfony MCP bundle' => [[self::SYMFONY_MCP], false, false];
        yield 'Symfony MCP bundle and the AI bundle' => [[self::SYMFONY_MCP, self::PORTADESIGN_AI], false, false];
        yield 'only Portadesign MCP bundle' => [[self::PORTADESIGN_MCP], true, false];
        yield 'Portadesign MCP bundle with Symfony MCP bundle' => [[self::SYMFONY_MCP, self::PORTADESIGN_MCP], true, false];
        yield 'Portadesign MCP bundle and the AI bundle' => [[self::PORTADESIGN_MCP, self::PORTADESIGN_AI], true, true];
        yield 'AI bundle without MCP' => [[self::PORTADESIGN_AI], false, false];
    }

    /**
     * @param list<string> $bundles
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('bundleSets')]
    public function testMcpToolAndAllowlistContributorLoadOnlyWithTheirBundles(array $bundles, bool $toolLoaded, bool $contributorLoaded): void
    {
        $container = self::loaded($bundles, mcpAttributeExists: true, aiInterfaceExists: true);

        self::assertSame($toolLoaded, $container->hasDefinition(\Portadesign\DataQualityBundle\Mcp\GetDataQualityReadinessTool::class));
        self::assertSame($contributorLoaded, $container->hasDefinition(\Portadesign\DataQualityBundle\AiChat\ReadinessChatToolContributor::class));
    }

    public function testTheUnmodifiedExtensionLoadsToolAndContributorWhenBothBundlesAreInstalled(): void
    {
        if (! \class_exists(\Mcp\Capability\Attribute\McpTool::class)) {
            self::markTestSkipped('The MCP SDK is not installed.');
        }

        if (! \interface_exists('Portadesign\\AiBundle\\Contract\\ChatMcpToolAllowlistContributorInterface')) {
            self::markTestSkipped('The installed AI bundle does not ship the contributor interface.');
        }

        $container = new \Symfony\Component\DependencyInjection\ContainerBuilder();
        $container->setParameter('kernel.bundles', [self::PORTADESIGN_MCP => self::PORTADESIGN_MCP, self::PORTADESIGN_AI => self::PORTADESIGN_AI]);
        (new \Portadesign\DataQualityBundle\DependencyInjection\PortadesignDataQualityExtension())->load([], $container);

        self::assertTrue($container->hasDefinition(\Portadesign\DataQualityBundle\Mcp\GetDataQualityReadinessTool::class));
        self::assertTrue($container->hasDefinition(\Portadesign\DataQualityBundle\AiChat\ReadinessChatToolContributor::class));
    }

    public function testWithoutTheMcpToolAttributeNeitherTheToolNorTheContributorLoads(): void
    {
        $container = self::loaded([self::PORTADESIGN_MCP, self::PORTADESIGN_AI], mcpAttributeExists: false, aiInterfaceExists: true);

        self::assertFalse($container->hasDefinition(\Portadesign\DataQualityBundle\Mcp\GetDataQualityReadinessTool::class));
        self::assertFalse($container->hasDefinition(\Portadesign\DataQualityBundle\AiChat\ReadinessChatToolContributor::class));
    }

    public function testWithoutTheAiInterfaceOnlyTheToolLoads(): void
    {
        $container = self::loaded([self::PORTADESIGN_MCP, self::PORTADESIGN_AI], mcpAttributeExists: true, aiInterfaceExists: false);

        self::assertTrue($container->hasDefinition(\Portadesign\DataQualityBundle\Mcp\GetDataQualityReadinessTool::class));
        self::assertFalse($container->hasDefinition(\Portadesign\DataQualityBundle\AiChat\ReadinessChatToolContributor::class));
    }

    public function testTheContributorOffersExactlyTheReadinessTool(): void
    {
        if (! \interface_exists('Portadesign\\AiBundle\\Contract\\ChatMcpToolAllowlistContributorInterface')) {
            self::markTestSkipped('The installed AI bundle does not ship the contributor interface.');
        }

        self::assertSame(['get_data_quality_readiness'], (new \Portadesign\DataQualityBundle\AiChat\ReadinessChatToolContributor())->chatMcpToolNames());
    }

    public function testTheContributedNameIsTheNameTheMcpToolRegisters(): void
    {
        if (! \interface_exists('Portadesign\\AiBundle\\Contract\\ChatMcpToolAllowlistContributorInterface')) {
            self::markTestSkipped('The installed AI bundle does not ship the contributor interface.');
        }

        $attributes = (new \ReflectionMethod(\Portadesign\DataQualityBundle\Mcp\GetDataQualityReadinessTool::class, 'execute'))
            ->getAttributes(\Mcp\Capability\Attribute\McpTool::class);

        self::assertCount(1, $attributes);
        self::assertSame(
            (new \Portadesign\DataQualityBundle\AiChat\ReadinessChatToolContributor())->chatMcpToolNames(),
            [$attributes[0]->newInstance()->name],
        );
    }

    /**
     * @param list<string> $bundles
     */
    private static function loaded(array $bundles, bool $mcpAttributeExists, bool $aiInterfaceExists): \Symfony\Component\DependencyInjection\ContainerBuilder
    {
        $container = new \Symfony\Component\DependencyInjection\ContainerBuilder();
        $container->setParameter('kernel.bundles', \array_combine($bundles, $bundles));

        $extension = new class($mcpAttributeExists, $aiInterfaceExists) extends \Portadesign\DataQualityBundle\DependencyInjection\PortadesignDataQualityExtension {
            public function __construct(private readonly bool $mcpAttributeExists, private readonly bool $aiInterfaceExists)
            {
            }

            protected function mcpToolAttributeExists(): bool
            {
                return $this->mcpAttributeExists;
            }

            protected function aiChatAllowlistContributorInterfaceExists(): bool
            {
                return $this->aiInterfaceExists;
            }
        };
        $extension->load([], $container);

        return $container;
    }
}
