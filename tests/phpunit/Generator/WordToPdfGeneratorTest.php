<?php

namespace Lle\PdfGeneratorBundle\Tests\Generator;

use Lle\PdfGeneratorBundle\Generator\WordToPdfGenerator;
use Lle\PdfGeneratorBundle\Lib\ImagePathResolver;
use Lle\PdfGeneratorBundle\Tests\Lib\Fixtures\DocxFactory;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\TemplateProcessor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\PropertyAccess\PropertyAccess;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Values written in a Word template. */
class WordToPdfGeneratorTest extends TestCase
{
    private string $file;

    private bool $escaping;

    protected function setUp(): void
    {
        $this->escaping = Settings::isOutputEscapingEnabled();
        $this->file = (string)tempnam(sys_get_temp_dir(), 'docx');
        file_put_contents($this->file, DocxFactory::bytes('<w:p><w:r><w:t>${name}</w:t></w:r></w:p>'));
    }

    protected function tearDown(): void
    {
        Settings::setOutputEscapingEnabled($this->escaping);
        unlink($this->file);
    }

    /** @param array<string, mixed> $data */
    private function write(array $data, string $variable = 'name'): string
    {
        $generator = new WordToPdfGenerator(
            PropertyAccess::createPropertyAccessor(),
            $this->createStub(HttpClientInterface::class),
            new ParameterBag(),
            new ImagePathResolver(),
        );
        $processor = new TemplateProcessor($this->file);

        $setVar = new \ReflectionMethod($generator, 'setVar');
        $setVar->invoke($generator, $processor, $variable, $data, '[' . $variable . ']', null);

        $out = (string)tempnam(sys_get_temp_dir(), 'docx');
        $processor->saveAs($out);
        $zip = new \ZipArchive();
        $zip->open($out);
        $xml = (string)$zip->getFromName('word/document.xml');
        $zip->close();
        unlink($out);

        return $xml;
    }

    public function testTextIsEscapedAndLineBreaksAreWordBreaks(): void
    {
        $xml = $this->write(['name' => "a<b>&\"c\"\nline 2"]);

        $this->assertStringContainsString('a&lt;b&gt;&amp;&quot;c&quot;</w:t><w:br/><w:t>line 2', $xml);
        $this->assertStringNotContainsString('<b>', $xml);
    }

    public function testScalarsAndNull(): void
    {
        $this->assertStringContainsString('<w:t>42</w:t>', $this->write(['name' => 42]));
        $this->assertStringContainsString('<w:t></w:t>', $this->write(['name' => null]));
        $this->assertStringContainsString('<w:t>1</w:t>', $this->write(['name' => true]));
    }

    /** @return iterable<string, array{bool}> */
    public static function settings(): iterable
    {
        yield 'escaping enabled' => [true];
        yield 'escaping disabled (default of PhpWord)' => [false];
    }

    /** The setting of PhpWord is shared by the whole process: it is put back as it was. */
    #[DataProvider('settings')]
    public function testSettingIsPutBack(bool $enabled): void
    {
        Settings::setOutputEscapingEnabled($enabled);

        $this->write(['name' => 'x']);

        $this->assertSame($enabled, Settings::isOutputEscapingEnabled());
    }

    public function testValueThatIsNotATextIsRefusedAndTheSettingIsKept(): void
    {
        Settings::setOutputEscapingEnabled(true);

        try {
            $this->write(['name' => ['a', 'b']]);
            $this->fail('array accepted');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('array cannot be written as a text', $e->getMessage());
        }

        $this->assertTrue(Settings::isOutputEscapingEnabled());
    }
}
