<?php

namespace Lle\PdfGeneratorBundle\Tests\Command;

use Doctrine\Persistence\ObjectRepository;
use Lle\PdfGeneratorBundle\Command\CheckTemplatesCommand;
use Lle\PdfGeneratorBundle\Entity\PdfModel;
use Lle\PdfGeneratorBundle\Generator\PdfGenerator;
use Lle\PdfGeneratorBundle\Library\ModelFileChecker;
use Lle\PdfGeneratorBundle\Tests\Lib\Fixtures\DocxFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/** The existing templates are checked before an update, with the rules of the upload. */
class CheckTemplatesCommandTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/check-templates-' . bin2hex(random_bytes(4)) . '/';
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '*') ?: []);
        rmdir($this->dir);
    }

    /** @param array<string, string> $models code => path */
    private function check(array $models, array $types = []): CommandTester
    {
        $list = [];
        foreach ($models as $code => $path) {
            $list[] = (new PdfModel())->setCode($code)->setLibelle($code)->setPath($path)->setType($types[$code] ?? null);
        }
        $repository = $this->createMock(ObjectRepository::class);
        $repository->method('findAll')->willReturn($list);
        $generator = $this->createMock(PdfGenerator::class);
        $generator->method('getDefaultGenerator')->willReturn('word_to_pdf');
        $generator->method('getPath')->willReturn($this->dir);
        $generator->method('getRepository')->willReturn($repository);

        $tester = new CommandTester(new CheckTemplatesCommand($generator, new ModelFileChecker()));
        $tester->execute([]);

        return $tester;
    }

    public function testCleanTemplates(): void
    {
        file_put_contents($this->dir . 'bl.docx', DocxFactory::bytes());
        file_put_contents($this->dir . 'report.template.json', '{"formatVersion":"1.0"}');

        // without extension, the file is found; a tcpdf class name is not a file
        $tester = $this->check(['BL' => 'bl', 'RP' => 'report', 'TC' => 'App\\Pdf\\Letter'], ['RP' => 'crudit_report', 'TC' => 'tcpdf']);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertStringContainsString('2 file(s) checked', $tester->getDisplay());
    }

    public function testTemplateWithALinkedImageIsReported(): void
    {
        file_put_contents($this->dir . 'ok.docx', DocxFactory::bytes());
        file_put_contents($this->dir . 'bad.docx', DocxFactory::bytes('', ['word/_rels/document.xml.rels' => DocxFactory::relation('image', 'http://example.com/a.png')]));

        $tester = $this->check(['OK' => 'ok.docx', 'BAD' => 'bad.docx', 'OUT' => '../etc/passwd', 'GONE' => 'gone.docx']);

        $this->assertSame(1, $tester->getStatusCode());
        $display = $tester->getDisplay();
        $this->assertStringContainsString('external reference refused', $display);
        $this->assertStringContainsString('BAD', $display);
        $this->assertStringContainsString('outside the templates folder', $display);
        $this->assertStringContainsString('file missing', $display);
        $this->assertStringContainsString('3 problem(s) in 2 file(s)', preg_replace('/\s+/', ' ', $display) ?? '');
    }
}
