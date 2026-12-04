<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Support;

final class PimcoreValidLanguageProvider implements \Portadesign\DataQualityBundle\Contract\ValidLanguageProviderInterface
{
    /**
     * @return list<string>
     */
    public function getValidLanguages(): array
    {
        return \Pimcore\Tool::getValidLanguages();
    }
}
