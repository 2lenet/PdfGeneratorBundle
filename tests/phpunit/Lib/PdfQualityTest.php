<?php

namespace Lle\PdfGeneratorBundle\Tests\Lib;

use Lle\PdfGeneratorBundle\Lib\Pdf;
use Lle\PdfGeneratorBundle\Lib\PdfArchive;
use Lle\PdfGeneratorBundle\Lib\Signature;
use PHPUnit\Framework\TestCase;

/** Defects of the PDF classes: PDF/A identifiers, optional signature values, image crop. */
class PdfQualityTest extends TestCase
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private function archive(): string
    {
        $pdf = new PdfArchive();
        $pdf->AddPage();

        return $pdf->Output('S');
    }

    public function testArchiveIdentifiersAreEqualInANewDocumentAndDifferBetweenDocuments(): void
    {
        $this->assertSame(1, preg_match('/\/ID \[<([0-9a-f]{32})><([0-9a-f]{32})>\]/', $this->archive(), $first));
        $this->assertSame(1, preg_match('/\/ID \[<([0-9a-f]{32})><([0-9a-f]{32})>\]/', $this->archive(), $second));

        $this->assertSame($first[1], $first[2]);
        // two documents of the same second used to share their identifier
        $this->assertNotSame($first[1], $second[1]);
    }

    public function testArchiveOutputIntentUsesTheKeyOfTheStandard(): void
    {
        $method = new \ReflectionMethod(PdfArchive::class, '_putcolorprofile');
        $pdf = new PdfArchive();
        $pdf->AddPage();
        $pdf->Output('S');
        // the object is written by the profile step: read it from the buffer of a fresh document
        $reflection = new \ReflectionProperty(\setasign\Fpdi\Fpdi::class, 'buffer');
        $pdf = new PdfArchive();
        $pdf->AddPage();
        $method->invoke($pdf);

        $buffer = (string)$reflection->getValue($pdf);
        $this->assertStringContainsString('/OutputCondition (sRGB)', $buffer);
        $this->assertStringNotContainsString('OuputCondition', $buffer);
    }

    public function testSignatureWithoutPasswordNorCertificate(): void
    {
        $signature = new Signature();

        $this->assertNull($signature->getPassword());
        $this->assertNull($signature->getCertificate());
        $this->assertSame('secret', $signature->setPassword('secret')->getPassword());
    }

    public function testCroppedImageIsDrawnAndLeavesNoFile(): void
    {
        if (!extension_loaded('imagick')) {
            $this->markTestSkipped('ext-imagick needed');
        }
        $image = (string)tempnam(sys_get_temp_dir(), 'img');
        rename($image, $image .= '.png');
        file_put_contents($image, (string)base64_decode(self::PNG));
        $before = glob(sys_get_temp_dir() . '/tmp*') ?: [];

        $pdf = new class () extends Pdf {
            public function draw(string $file): bool
            {
                return $this->drawImage($file, 10, 10, 20, 20, ['crop' => true]);
            }
        };
        $pdf->AddPage();

        try {
            $this->assertTrue($pdf->draw($image));
            $this->assertSame([], array_values(array_diff(glob(sys_get_temp_dir() . '/tmp*') ?: [], $before)), 'the cropped image is deleted');
            $this->assertStringContainsString('/Subtype /Image', $pdf->Output('x.pdf', 'S'));
        } finally {
            unlink($image);
        }
    }
}
