<?php

namespace Lle\PdfGeneratorBundle\Tests\Library;

use Lle\PdfGeneratorBundle\Library\ModelFileChecker;
use Lle\PdfGeneratorBundle\Tests\Lib\Fixtures\DocxFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Template file sent by a user: extension, size, content. */
class ModelFileCheckerTest extends TestCase
{
    /** @return iterable<string, array{string, string, ?string}> content, name, expected message (null: accepted) */
    public static function files(): iterable
    {
        yield 'docx' => [DocxFactory::bytes(), 'bl.docx', null];
        yield 'docx in capitals' => [DocxFactory::bytes(), 'BL.DOCX', null];
        yield 'template json' => ['{"formatVersion":"1.0"}', 'f.template.json', null];
        yield 'script' => ['<?php', 'x.php', 'extension refused'];
        yield 'double extension' => [DocxFactory::bytes(), 'x.docx.php', 'extension refused'];
        yield 'old Word format' => ['x', 'x.doc', 'extension refused'];
        yield 'docx that is not a zip' => ['not a zip', 'x.docx', 'is not a valid .docx'];
        yield 'zip that is not a docx' => [self::zip(['a.txt' => 'a']), 'x.docx', 'is not a valid .docx'];
        yield 'docx with a linked image' => [DocxFactory::bytes('', ['word/_rels/document.xml.rels' => DocxFactory::relation('image', 'file:///etc/passwd')]), 'x.docx', 'external reference refused'];
        yield 'json that is not json' => ['not json', 'f.json', 'is not a valid JSON template'];
        yield 'json that is not an object' => ['[1, 2]', 'f.json', 'is not a valid JSON template'];
    }

    #[DataProvider('files')]
    public function testCheck(string $content, string $name, ?string $message): void
    {
        $file = (string)tempnam(sys_get_temp_dir(), 'model');
        file_put_contents($file, $content);

        try {
            (new ModelFileChecker())->check($file, $name);
            $this->assertNull($message, 'file accepted');
        } catch (\InvalidArgumentException $e) {
            $this->assertNotNull($message, $e->getMessage());
            $this->assertStringContainsString($message, $e->getMessage());
        } finally {
            unlink($file);
        }
    }

    /** @param array<string, string> $parts */
    private static function zip(array $parts): string
    {
        $file = (string)tempnam(sys_get_temp_dir(), 'zip');
        $zip = new \ZipArchive();
        $zip->open($file, \ZipArchive::OVERWRITE);
        foreach ($parts as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        $bytes = (string)file_get_contents($file);
        unlink($file);

        return $bytes;
    }
}
