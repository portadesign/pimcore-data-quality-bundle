<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle;

class PortadesignDataQualityBundle extends \Pimcore\Extension\Bundle\AbstractPimcoreBundle
{
    /**
     * Must override: the default Bundle::getPath() resolves to src/ (this file's directory), not
     * the bundle root, so `assets:install` would look for src/public instead of public/ and
     * silently skip this bundle.
     */
    public function getPath(): string
    {
        return \dirname(__DIR__);
    }

    public function getInstaller(): ?\Pimcore\Extension\Bundle\Installer\InstallerInterface
    {
        /** @var \Pimcore\Extension\Bundle\Installer\InstallerInterface|null $installer */
        $installer = $this->container?->get(\Portadesign\DataQualityBundle\Installer::class);

        return $installer;
    }
}
