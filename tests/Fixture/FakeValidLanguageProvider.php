<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Tests\Fixture;

final class FakeValidLanguageProvider implements \Portadesign\DataQualityBundle\Contract\ValidLanguageProviderInterface
{
    /**
     * @param list<string> $languages
     */
    public function __construct(
        private readonly array $languages = ['en', 'cs'],
    ) {
    }

    public function getValidLanguages(): array
    {
        return $this->languages;
    }
}
