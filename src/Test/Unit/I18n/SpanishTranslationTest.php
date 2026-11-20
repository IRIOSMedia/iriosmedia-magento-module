<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\I18n;

use PHPUnit\Framework\TestCase;

/**
 * The Spanish storefront (i18n/es_ES.csv): every text the storefront shows (ViewModel\Storefront) has its translation.
 * The development store and the end-to-end tests run in English, so this is what keeps the Spanish one covered.
 */
class SpanishTranslationTest extends TestCase
{
    private const MODULE = __DIR__ . '/../../..';

    /** @return array<string, string> source text => translation */
    private function translations(): array
    {
        $handle = fopen(self::MODULE . '/i18n/es_ES.csv', 'rb');
        $this->assertNotFalse($handle);
        $rows = [];
        while (($row = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
            if ($row === [null]) {
                continue;
            }
            $this->assertCount(2, $row, 'Each line is "source","translation": ' . implode(',', $row));
            $this->assertArrayNotHasKey($row[0], $rows, 'Translated twice: ' . $row[0]);
            $rows[$row[0]] = $row[1];
        }
        fclose($handle);
        return $rows;
    }

    /** @return list<string> the texts the storefront passes through __() */
    private function storefrontTexts(): array
    {
        $code = (string) file_get_contents(self::MODULE . '/ViewModel/Storefront.php');
        preg_match_all("/__\\('((?:[^'\\\\]|\\\\.)*)'\\)/u", $code, $matches);
        return array_map('stripslashes', $matches[1]);
    }

    public function testEveryStorefrontTextIsTranslated(): void
    {
        $translations = $this->translations();
        $texts = $this->storefrontTexts();
        $this->assertNotEmpty($texts);
        foreach ($texts as $text) {
            $this->assertArrayHasKey($text, $translations, 'No Spanish translation for: ' . $text);
            $this->assertNotSame('', trim($translations[$text]), 'Empty Spanish translation for: ' . $text);
            $this->assertNotSame($text, $translations[$text], 'Not translated: ' . $text);
        }
    }

    public function testTheLabelAndTheAdInformationDialogInSpanish(): void
    {
        $translations = $this->translations();
        $this->assertSame('Patrocinado', $translations['Sponsored']);
        $this->assertSame('Acerca de este anuncio', $translations['About this ad']);
        $this->assertSame('He entendido', $translations['Got it']);
    }

    public function testNoTranslationIsLeftOverFromATextTheStorefrontNoLongerShows(): void
    {
        $this->assertSame([], array_values(array_diff(array_keys($this->translations()), $this->storefrontTexts())));
    }
}
