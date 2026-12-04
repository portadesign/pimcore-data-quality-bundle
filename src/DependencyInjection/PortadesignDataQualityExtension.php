<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\DependencyInjection;

class PortadesignDataQualityExtension extends \Symfony\Component\HttpKernel\DependencyInjection\Extension implements \Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface
{
    public function prepend(\Symfony\Component\DependencyInjection\ContainerBuilder $container): void
    {
        if (! $container->hasExtension('doctrine_migrations')) {
            return;
        }

        $container->prependExtensionConfig('doctrine_migrations', [
            'migrations_paths' => [
                'Portadesign\\DataQualityBundle\\Migrations' => \dirname(__DIR__) . '/Migrations',
            ],
        ]);
    }

    public function load(array $configs, \Symfony\Component\DependencyInjection\ContainerBuilder $container): void
    {
        $configuration = new \Portadesign\DataQualityBundle\DependencyInjection\Configuration();
        /** @var array{classification_store_id: int, channel_relation_field_name: ?string, category_relation_field_name: string, note_author_user_id: int} $config */
        $config = $this->processConfiguration($configuration, $configs);

        $container->setParameter('portadesign_data_quality.classification_store_id', $config['classification_store_id']);
        $container->setParameter('portadesign_data_quality.channel_relation_field_name', $config['channel_relation_field_name']);
        $container->setParameter('portadesign_data_quality.category_relation_field_name', $config['category_relation_field_name']);
        $container->setParameter('portadesign_data_quality.note_author_user_id', $config['note_author_user_id']);

        $loader = new \Symfony\Component\DependencyInjection\Loader\YamlFileLoader(
            $container,
            new \Symfony\Component\Config\FileLocator(\dirname(__DIR__, 2) . '/Resources/config'),
        );

        $loader->load('services.yaml');

        $bundles = $container->hasParameter('kernel.bundles') ? $container->getParameter('kernel.bundles') : [];
        $bundles = \is_array($bundles) ? $bundles : [];

        if (\in_array(\Pimcore\Bundle\GenericDataIndexBundle\PimcoreGenericDataIndexBundle::class, $bundles, strict: true)) {
            $loader->load('services_generic_data_index.yaml');
        }

        $mcpToolLoaded = \in_array('Portadesign\\PimcoreMcpBundle\\PimcoreMcpBundle', $bundles, strict: true)
            && $this->mcpToolAttributeExists();

        if ($mcpToolLoaded) {
            $loader->load('services_mcp.yaml');
        }

        if (
            $mcpToolLoaded
            && \in_array('Portadesign\\AiBundle\\PortadesignAiBundle', $bundles, strict: true)
            && $this->aiChatAllowlistContributorInterfaceExists()
        ) {
            $loader->load('services_ai_chat.yaml');
        }

        $container->registerForAutoconfiguration(\Portadesign\DataQualityBundle\Contract\TargetKeyOptionsContributorInterface::class)
            ->addTag('quality.target_key_options');
    }

    protected function mcpToolAttributeExists(): bool
    {
        return \class_exists(\Mcp\Capability\Attribute\McpTool::class);
    }

    protected function aiChatAllowlistContributorInterfaceExists(): bool
    {
        return \interface_exists('Portadesign\\AiBundle\\Contract\\ChatMcpToolAllowlistContributorInterface');
    }
}
