<?php

declare(strict_types=1);

namespace Portadesign\DataQualityBundle\Tests\Service;

final class RuleProblemTranslatorTest extends \PHPUnit\Framework\TestCase
{
    public function testFallsBackToEnglishWithoutTranslator(): void
    {
        $translator = new \Portadesign\DataQualityBundle\Service\RuleProblemTranslator();

        self::assertSame('missing', $translator->missing());
        self::assertSame('missing (cs)', $translator->missing('cs'));
        self::assertSame('1,245 / 1,000 characters', $translator->tooLong(1245, 1000));
        self::assertSame('1,245 / 1,000 characters (cs)', $translator->tooLong(1245, 1000, 'cs'));
    }

    public function testDelegatesToTheStudioDomainWithParameters(): void
    {
        $symfonyTranslator = $this->createMock(\Symfony\Contracts\Translation\TranslatorInterface::class);
        $symfonyTranslator->expects(self::once())
            ->method('trans')
            ->with('portadesign_data_quality.problem.too_long_in', ['%length%' => '12', '%max%' => '5', '%language%' => 'cs'], 'studio', null)
            ->willReturn('12 / 5 znaků (cs)');

        self::assertSame('12 / 5 znaků (cs)', (new \Portadesign\DataQualityBundle\Service\RuleProblemTranslator($symfonyTranslator))->tooLong(12, 5, 'cs'));
    }

    public function testReturnsTheFallbackWhenTheKeyHasNoTranslation(): void
    {
        $symfonyTranslator = $this->createStub(\Symfony\Contracts\Translation\TranslatorInterface::class);
        $symfonyTranslator->method('trans')->willReturnArgument(0);

        $translator = new \Portadesign\DataQualityBundle\Service\RuleProblemTranslator($symfonyTranslator);

        self::assertSame('missing (cs)', $translator->missing('cs'));
        self::assertSame('1 / 0 characters', $translator->tooLong(1, 0));
        self::assertSame('custom fallback', $translator->translate('channel_content.unknown', 'custom fallback'));
    }
}
