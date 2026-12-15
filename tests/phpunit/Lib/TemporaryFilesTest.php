<?php

namespace Lle\PdfGeneratorBundle\Tests\Lib;

use Lle\PdfGeneratorBundle\Generator\PdfGenerator;
use Lle\PdfGeneratorBundle\Generator\PdfGeneratorInterface;
use Lle\PdfGeneratorBundle\Entity\PdfModel;
use Lle\PdfGeneratorBundle\Lib\PdfMerger;
use Lle\PdfGeneratorBundle\Lib\Signature;
use Lle\PdfGeneratorBundle\Lib\TemporaryFile;
use Lle\PdfGeneratorBundle\Tests\Lib\Fixtures\FakeGenerator;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use setasign\Fpdi\Fpdi;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpKernel\KernelInterface;

/** The generation leaves nothing in the temporary folder (the PDF are documents of the application). */
class TemporaryFilesTest extends TestCase
{
    /**
     * @phpstan-impure the content of the temporary folder changes between two calls
     *
     * @return array<int, string>
     */
    private static function tmp(): array
    {
        return glob(sys_get_temp_dir() . '/tmp*') ?: [];
    }

    public function testCreateLeavesOnlyTheNamedFile(): void
    {
        $before = self::tmp();
        $file = TemporaryFile::create('pdf');

        try {
            $this->assertStringEndsWith('.pdf', $file);
            $this->assertFileExists($file);
            $this->assertSame([$file], array_values(array_diff(self::tmp(), $before)));
        } finally {
            unlink($file);
        }
    }

    public function testMergerDeletesTrackedFiles(): void
    {
        $file = TemporaryFile::create();
        $merger = new PdfMerger();
        $merger->track($file);

        $merger->cleanup();
        $this->assertFileDoesNotExist($file);
    }

    public function testMergerDeletesTrackedFilesWhenDestroyed(): void
    {
        $file = TemporaryFile::create();
        $merger = new PdfMerger();
        $merger->track($file);

        unset($merger);
        $this->assertFileDoesNotExist($file);
    }

    public function testGenerationLeavesNothingBehind(): void
    {
        $before = self::tmp();
        $generator = $this->generator(new class () extends FakeGenerator {
            public function generate(string $source, iterable $params, string $savePath, array $options = []): void
            {
                $pdf = new Fpdi();
                $pdf->AddPage();
                $pdf->Output($savePath, 'F');
            }
        });

        $path = $generator->generatePath('BL', [[]]);

        try {
            $this->assertSame([$path], array_values(array_diff(self::tmp(), $before)), 'only the PDF returned is left');
        } finally {
            unlink($path);
        }
    }

    public function testFailedGenerationLeavesNothingBehind(): void
    {
        $before = self::tmp();
        $generator = $this->generator(new class () extends FakeGenerator {
            public function generate(string $source, iterable $params, string $savePath, array $options = []): void
            {
                throw new \RuntimeException('render failed');
            }
        });

        try {
            $generator->generatePath('BL', [[]]);
            $this->fail('no exception');
        } catch (\RuntimeException) {
        }
        // the exception holds the trace, not the merger: nothing is left
        $this->assertSame([], array_values(array_diff(self::tmp(), $before)));
    }

    public function testSignatureImageIsDeletedWithTheSignature(): void
    {
        $before = self::tmp();
        $signature = (new Signature())->setPoints([[0, 0, 10, 10]]);
        $this->assertCount(1, array_diff(self::tmp(), $before));

        $signature->setPoints([[0, 0, 20, 20]]);
        $this->assertCount(1, array_diff(self::tmp(), $before), 'the first image is replaced');

        unset($signature);
        $this->assertSame([], array_values(array_diff(self::tmp(), $before)));
    }

    /** Parameters can be a generator or a collection (not only an array), and are read once. */
    public function testParametersCanBeAGenerator(): void
    {
        /** @var \ArrayObject<int, mixed> $calls */
        $calls = new \ArrayObject();
        $generator = $this->generator(new class ($calls) extends FakeGenerator {
            public function __construct(private \ArrayObject $calls)
            {
            }

            public function generate(string $source, iterable $params, string $savePath, array $options = []): void
            {
                $this->calls[] = $params;
                $pdf = new Fpdi();
                $pdf->AddPage();
                $pdf->Output($savePath, 'F');
            }
        });
        $parameters = (static function () {
            yield ['n' => 1];
            yield ['n' => 2];
        })();

        $path = $generator->generatePath('BL', $parameters);
        unlink($path);

        $this->assertSame([['n' => 1], ['n' => 2]], $calls->getArrayCopy());
    }

    public function testNoParametersGivesOneDocumentWithoutData(): void
    {
        /** @var \ArrayObject<int, mixed> $calls */
        $calls = new \ArrayObject();
        $generator = $this->generator(new class ($calls) extends FakeGenerator {
            public function __construct(private \ArrayObject $calls)
            {
            }

            public function generate(string $source, iterable $params, string $savePath, array $options = []): void
            {
                $this->calls[] = $params;
                $pdf = new Fpdi();
                $pdf->AddPage();
                $pdf->Output($savePath, 'F');
            }
        });

        unlink($generator->generatePath('BL', (static function () {
            yield from [];
        })()));

        $this->assertSame([[]], $calls->getArrayCopy());
    }

    private function generator(PdfGeneratorInterface $fake): PdfGenerator
    {
        $model = (new PdfModel())->setCode('BL')->setType('fake')->setPath('bl.fake');
        $repository = new class ($model) extends \Doctrine\ORM\EntityRepository {
            public function __construct(private PdfModel $model)
            {
            }

            public function findOneBy(array $criteria, ?array $orderBy = null): object // @phpstan-ignore impureMethod.pure
            {
                return $this->model;
            }
        };
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);
        $kernel = $this->createMock(KernelInterface::class);
        $kernel->method('getProjectDir')->willReturn('/project');
        $bag = $this->createMock(ParameterBagInterface::class);
        $bag->method('get')->willReturnMap([
            ['lle.pdf.class', PdfModel::class],
            ['lle.pdf.path', 'data/pdfmodel'],
            ['lle.pdf.default_generator', 'fake'],
        ]);

        return new PdfGenerator($em, $kernel, $bag, [$fake]);
    }
}
