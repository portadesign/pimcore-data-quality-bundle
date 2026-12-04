<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Webpack;

final class WebpackEntryPointProvider implements \Pimcore\Bundle\StudioUiBundle\Webpack\WebpackEntryPointProviderInterface
{
    public function getEntryPointsJsonLocations(): array
    {
        return glob(__DIR__ . '/../../public/build/*/entrypoints.json') ?: [];
    }

    public function getEntryPoints(): array
    {
        return ['exposeRemote'];
    }

    public function getOptionalEntryPoints(): array
    {
        return [];
    }
}
