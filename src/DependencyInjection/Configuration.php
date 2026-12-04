<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\DependencyInjection;

class Configuration implements \Symfony\Component\Config\Definition\ConfigurationInterface
{
    public function getConfigTreeBuilder(): \Symfony\Component\Config\Definition\Builder\TreeBuilder
    {
        $treeBuilder = new \Symfony\Component\Config\Definition\Builder\TreeBuilder('portadesign_data_quality');

        /** @var \Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition $root */
        $root = $treeBuilder->getRootNode();
        $root->children()
            ->integerNode('classification_store_id')
                ->defaultValue(1)
                ->info('Classification Store ID that classificationStoreKey-typed QualityConfiguration rules are resolved against.')
            ->end()
            ->scalarNode('channel_relation_field_name')
                ->defaultValue('channels')
                ->info('Field key expected on target DataObject classes: the relation field holding the object\'s Channel(s). Set to null when the host has no channels, which disables channel scopes.')
            ->end()
            ->scalarNode('category_relation_field_name')
                ->defaultValue('categories')
                ->info('Field key expected on target DataObject classes: the relation field holding the object\'s Category/Categories.')
            ->end()
            ->integerNode('note_author_user_id')
                ->defaultValue(1)
                ->info('Backend user id used as the author of Notes written by quality observers (defaults to Pimcore\'s bootstrap "admin" user).')
            ->end()
        ->end();

        return $treeBuilder;
    }
}
