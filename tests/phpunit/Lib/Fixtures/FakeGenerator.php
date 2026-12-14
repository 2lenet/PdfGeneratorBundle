<?php

namespace Lle\PdfGeneratorBundle\Tests\Lib\Fixtures;

use Lle\PdfGeneratorBundle\Generator\PdfGeneratorInterface;

/** Generator of type "fake": generate() is given by the test. */
abstract class FakeGenerator implements PdfGeneratorInterface
{
    public static function getName(): string
    {
        return 'fake';
    }

    public function getRessource(string $modelRessource): string
    {
        return $modelRessource;
    }

    public function setPdfPath(string $pdfPath): void
    {
    }

    public function getVariables(string $source): array
    {
        return [];
    }
}
