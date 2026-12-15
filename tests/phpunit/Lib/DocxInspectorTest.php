<?php

namespace Lle\PdfGeneratorBundle\Tests\Lib;

use Lle\PdfGeneratorBundle\Lib\DocxInspector;
use Lle\PdfGeneratorBundle\Tests\Lib\Fixtures\DocxFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** A .docx that makes LibreOffice read a file or call an address is found. */
class DocxInspectorTest extends TestCase
{
    /** @return list<string> */
    private function inspect(string $body = '', array $parts = []): array
    {
        $file = (string)tempnam(sys_get_temp_dir(), 'docx');
        file_put_contents($file, DocxFactory::bytes($body, $parts));

        try {
            return DocxInspector::externalReferences($file);
        } finally {
            unlink($file);
        }
    }

    private static function field(string ...$codes): string
    {
        $runs = '';
        foreach ($codes as $code) {
            $runs .= '<w:r><w:instrText>' . $code . '</w:instrText></w:r>';
        }

        return '<w:p><w:r><w:fldChar w:fldCharType="begin"/></w:r>' . $runs
            . '<w:r><w:fldChar w:fldCharType="separate"/></w:r><w:r><w:t>x</w:t></w:r><w:r><w:fldChar w:fldCharType="end"/></w:r></w:p>';
    }

    public function testCleanDocument(): void
    {
        $this->assertSame([], $this->inspect());
    }

    public function testHyperlinksAndFieldsOfTheTemplateAreAllowed(): void
    {
        $this->assertSame([], $this->inspect(
            self::field(' HYPERLINK "https://example.com" ') . self::field(' MERGEFIELD import ') . self::field(' PAGE '),
            ['word/_rels/document.xml.rels' => DocxFactory::relation('hyperlink', 'https://example.com')]
        ));
        $this->assertSame([], $this->inspect('', ['word/_rels/document.xml.rels' => DocxFactory::relation('attachedTemplate', 'file:///C:/Normal.dotm')]));
        // internal relationship: an image inside the file
        $this->assertSame([], $this->inspect('', ['word/_rels/document.xml.rels' => DocxFactory::relation('image', 'media/logo.png', false)]));
    }

    /** @return iterable<string, array{string}> */
    public static function externalRelations(): iterable
    {
        yield 'linked image' => ['image'];
        yield 'linked object' => ['oleObject'];
        yield 'sub document' => ['subDocument'];
        yield 'frame' => ['frame'];
    }

    #[DataProvider('externalRelations')]
    public function testExternalRelationsAreFound(string $type): void
    {
        $found = $this->inspect('', ['word/_rels/document.xml.rels' => DocxFactory::relation($type, 'file:///etc/passwd')]);

        $this->assertCount(1, $found);
        $this->assertStringContainsString('external ' . $type, $found[0]);
        $this->assertStringContainsString('file:///etc/passwd', $found[0]);
    }

    /** @return iterable<string, array{string, string}> */
    public static function fields(): iterable
    {
        yield 'INCLUDETEXT' => [self::field(' INCLUDETEXT "/etc/passwd" '), 'INCLUDETEXT'];
        yield 'INCLUDEPICTURE' => [self::field(' INCLUDEPICTURE "file:///etc/hostname" '), 'INCLUDEPICTURE'];
        yield 'name split in runs' => [self::field(' INCLU', 'DETEXT ', '"/etc/passwd"'), 'INCLUDETEXT'];
        yield 'lowercase' => [self::field('includetext "x"'), 'INCLUDETEXT'];
        yield 'LINK' => [self::field(' LINK Excel.Sheet.12 "x.xlsx" '), 'LINK'];
        yield 'DDEAUTO' => [self::field(' DDEAUTO c:\\\\windows\\\\system32\\\\cmd.exe '), 'DDEAUTO'];
        yield 'simple field' => ['<w:p><w:fldSimple w:instr=" INCLUDETEXT &quot;x&quot; "/></w:p>', 'INCLUDETEXT'];
        yield 'other namespace prefix' => ['<w:p xmlns:x="' . DocxFactory::W . '"><x:r><x:fldChar x:fldCharType="begin"/><x:instrText> IMPORT x </x:instrText><x:fldChar x:fldCharType="end"/></x:r></w:p>', 'IMPORT'];
        yield 'nested field' => ['<w:p><w:r><w:fldChar w:fldCharType="begin"/></w:r><w:r><w:instrText> IF 1 = 1 </w:instrText></w:r><w:r><w:fldChar w:fldCharType="begin"/></w:r><w:r><w:instrText> INCLUDETEXT "x" </w:instrText></w:r><w:r><w:fldChar w:fldCharType="end"/></w:r><w:r><w:fldChar w:fldCharType="end"/></w:r></w:p>', 'INCLUDETEXT'];
    }

    #[DataProvider('fields')]
    public function testFieldsAreFound(string $body, string $field): void
    {
        $found = $this->inspect($body);

        $this->assertCount(1, $found);
        $this->assertStringContainsString('field ' . $field, $found[0]);
    }

    public function testFieldInAHeaderIsFound(): void
    {
        $header = '<?xml version="1.0"?><w:hdr xmlns:w="' . DocxFactory::W . '">' . self::field(' INCLUDETEXT "x" ') . '</w:hdr>';

        $this->assertStringContainsString('word/header1.xml', $this->inspect('', ['word/header1.xml' => $header])[0]);
    }

    public function testAltChunkIsFound(): void
    {
        $this->assertStringContainsString('altChunk', $this->inspect('<w:altChunk/>')[0]);
    }

    public function testDocumentThatCannotBeReadIsNotClean(): void
    {
        $this->assertNotSame([], $this->inspect('', ['word/document.xml' => '<w:document']));
        $this->assertNotSame([], $this->inspect('', ['word/document.xml' => '<?xml version="1.0"?><!DOCTYPE d [<!ENTITY a "aaaa">]><d>&a;</d>']));
    }

    public function testNotAZipArchive(): void
    {
        $file = (string)tempnam(sys_get_temp_dir(), 'docx');
        file_put_contents($file, 'not a zip');

        try {
            $this->expectException(\InvalidArgumentException::class);
            DocxInspector::externalReferences($file);
        } finally {
            unlink($file);
        }
    }

    public function testTargetWithASchemeIsRefusedEvenWithoutTheExternalMode(): void
    {
        $found = $this->inspect('', ['word/_rels/document.xml.rels' => DocxFactory::relation('image', 'file:///etc/passwd', false)]);

        $this->assertNotSame([], $found);
        $this->assertStringContainsString('image', $found[0]);
    }

    public function testAFileReplacedByAnotherOfTheSameSizeIsInspectedAgain(): void
    {
        $file = (string)tempnam(sys_get_temp_dir(), 'docx');
        try {
            file_put_contents($file, DocxFactory::bytes());
            $this->assertSame([], DocxInspector::externalReferences($file));

            // same path, same second: the result of the first file must not be reused
            file_put_contents($file, DocxFactory::bytes(self::field(' INCLUDETEXT "x" ')));
            $this->assertNotSame([], DocxInspector::externalReferences($file));
        } finally {
            unlink($file);
        }
    }
}
