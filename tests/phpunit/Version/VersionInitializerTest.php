<?php

namespace Lle\PdfGeneratorBundle\Tests\Version;

use Doctrine\Persistence\ObjectRepository;
use Lle\PdfGeneratorBundle\Entity\PdfModel;
use Lle\PdfGeneratorBundle\Generator\PdfGenerator;
use Lle\PdfGeneratorBundle\Version\VersionInitializer;

class VersionInitializerTest extends VersionTestCase
{
    /** @param list<PdfModel> $models */
    private function initializer(array $models): VersionInitializer
    {
        $repository = $this->createMock(ObjectRepository::class);
        $repository->method('findAll')->willReturn($models);
        $generator = $this->createMock(PdfGenerator::class);
        $generator->method('getRepository')->willReturn($repository);
        $generator->method('getPath')->willReturn($this->dir);

        return new VersionInitializer($generator, $this->storage(), $this->recorder(null), $this->entityManager());
    }

    public function testFirstVersionOfAnExistingFileIsDatedByTheTemplate(): void
    {
        $this->templateFile('bl.docx', 'existing');
        $model = $this->model(7)->setPath('bl.docx')->setUpdatedAt(new \DateTime('2025-03-04 10:20:00'));
        $initializer = $this->initializer([$model]);

        $count = $initializer->init();

        $this->assertSame(1, $count);
        $versions = $this->savedVersions();
        $this->assertCount(1, $versions);
        $version = $versions[0];
        $this->assertSame(1, $version->getNumber());
        $this->assertSame('bl.docx', $version->getOriginalName());
        $this->assertSame(hash('sha256', 'existing'), $version->getHash());
        $this->assertSame('2025-03-04 10:20:00', $version->getCreatedAt()?->format('Y-m-d H:i:s'));
        $this->assertNull($version->getCreatedBy());
        $this->assertStringEqualsFile($this->storage()->path((string)$version->getStoredName()), 'existing');
    }

    public function testTemplatesWithoutASingleFileOrAlreadyVersionedAreSkipped(): void
    {
        $this->templateFile('versioned.docx', 'v');
        $this->templateFile('a.docx', 'a');
        $this->templateFile('b.docx', 'b');
        $versioned = $this->model(1)->setPath('versioned.docx');
        $this->savedVersion($versioned, 1, 'v');
        $initializer = $this->initializer([
            $versioned,
            $this->model(2)->setPath('App\Pdf\Invoice'),
            $this->model(3)->setPath('a.docx,b.docx'),
            $this->model(4)->setPath('missing.docx'),
            $this->model(5)->setPath('../outside.docx'),
            $this->model(6),
        ]);

        $count = $initializer->init();

        $this->assertSame(0, $count);
        $this->assertCount(1, $this->savedVersions());
    }

    /** After an import, the id 1 may be another template: the versions of DEVIS are not the ones of FACTURE. */
    public function testTemplateWhoseIdHasVersionsOfAnotherCodeIsInitialized(): void
    {
        $this->templateFile('facture.docx', 'invoice');
        $this->savedVersion($this->model(1, 'DEVIS'), 1, 'quote');
        $initializer = $this->initializer([$this->model(1, 'FACTURE')->setPath('facture.docx')]);

        $count = $initializer->init();

        $this->assertSame(1, $count);
        $this->assertSame('FACTURE', $this->savedVersions()[1]->getModelCode());
    }
}
