<?php

namespace Lle\PdfGeneratorBundle\Tests\Version;

use Lle\PdfGeneratorBundle\Entity\PdfModel;
use Lle\PdfGeneratorBundle\Version\VersionRecorder;
use Lle\PdfGeneratorBundle\Version\VersionRestorer;

class VersionRestorerTest extends VersionTestCase
{
    private function restorer(VersionRecorder $recorder): VersionRestorer
    {
        return new VersionRestorer($this->storage(), $recorder, $this->history(), $this->entityManager());
    }

    public function testRestorePutsTheVersionBackAsCurrentFileAndRecordsIt(): void
    {
        $restorer = $this->restorer($this->recorder());
        $model = $this->model(7)->setPath('current.docx');
        $version = $this->savedVersion($model, 1, 'first');
        $this->savedVersion($model, 2, 'second');
        $this->templateFile('current.docx', 'second');

        $restorer->restore($model, $version);

        $this->assertNotSame('current.docx', $model->getPath());
        $this->assertStringEndsWith('.docx', (string)$model->getPath());
        $this->assertStringEqualsFile($this->dir . $model->getPath(), 'first');
        $this->assertFileDoesNotExist($this->dir . 'current.docx', 'its copy is in the versions folder');
        $this->assertNotNull($model->getUpdatedAt());

        $versions = $this->savedVersions();
        $this->assertCount(3, $versions);
        $restored = $versions[2];
        $this->assertSame(3, $restored->getNumber());
        $this->assertSame(1, $restored->getRestoredFrom());
        $this->assertSame($version->getStoredName(), $restored->getStoredName());
        $this->assertSame($version->getHash(), $restored->getHash());
        $this->assertSame('bl-v1.docx', $restored->getOriginalName());
        $this->assertSame(self::USER, $restored->getCreatedBy());
    }

    /**
     * The current file was saved by the designer (or brought by an import, or uploaded before the history): it has no
     * copy, so it is recorded before being replaced.
     */
    public function testCurrentFileWithoutVersionIsRecordedBeforeTheRestoration(): void
    {
        $restorer = $this->restorer($this->recorder());
        $model = $this->model(7)->setPath('current.docx');
        $version = $this->savedVersion($model, 1, 'first');
        $this->savedVersion($model, 2, 'second');
        $this->templateFile('current.docx', 'two hours in the designer');
        touch($this->dir . 'current.docx', (new \DateTimeImmutable('2026-06-07 08:09:10'))->getTimestamp());

        $restorer->restore($model, $version);

        $versions = $this->savedVersions();
        $this->assertCount(4, $versions);
        [, , $kept, $restored] = $versions;
        $this->assertSame(3, $kept->getNumber());
        $this->assertNull($kept->getRestoredFrom());
        $this->assertNull($kept->getCreatedBy(), 'the author of the designer changes is unknown');
        $this->assertSame('2026-06-07 08:09:10', $kept->getCreatedAt()?->format('Y-m-d H:i:s'));
        $this->assertStringEqualsFile($this->storage()->path((string)$kept->getStoredName()), 'two hours in the designer');
        $this->assertSame(4, $restored->getNumber());
        $this->assertSame(1, $restored->getRestoredFrom());
        $this->assertFileDoesNotExist($this->dir . 'current.docx');
    }

    public function testRestoreOfAVersionOfAnotherTemplateIsRefused(): void
    {
        $restorer = $this->restorer($this->recorder());
        $version = $this->savedVersion($this->model(8), 1, 'other');
        $this->templateFile('current.docx', 'current');
        $model = $this->model(7)->setPath('current.docx');

        $caught = null;
        try {
            $restorer->restore($model, $version);
        } catch (\InvalidArgumentException $exception) {
            $caught = $exception;
        }

        $this->assertNotNull($caught);
        $this->assertSame('current.docx', $model->getPath());
        $this->assertFileExists($this->dir . 'current.docx');
    }

    /** After an import, the id 7 may be another template: the version of DEVIS is not put in FACTURE. */
    public function testRestoreOfAVersionOfAnotherCodeWithTheSameIdIsRefused(): void
    {
        $restorer = $this->restorer($this->recorder());
        $version = $this->savedVersion($this->model(7, 'DEVIS'), 1, 'quote');
        $this->templateFile('current.docx', 'invoice');
        $model = $this->model(7, 'FACTURE')->setPath('current.docx');

        $caught = null;
        try {
            $restorer->restore($model, $version);
        } catch (\InvalidArgumentException $exception) {
            $caught = $exception;
        }

        $this->assertNotNull($caught);
        $this->assertSame('current.docx', $model->getPath());
        $this->assertCount(1, $this->savedVersions());
    }

    public function testRestoreKeepsACurrentPathOutsideTheTemplatesFolder(): void
    {
        $restorer = $this->restorer($this->recorder());
        $outside = $this->templateFile('outside.docx', 'outside');
        $model = $this->model(7)->setPath('../' . basename(rtrim($this->dir, '/')) . '/outside.docx');
        $version = $this->savedVersion($model, 1, 'first');

        $restorer->restore($model, $version);

        $this->assertFileExists($outside, 'a path leaving the templates folder is never deleted');
    }

    public function testRestorationSavesTheTemplateWithItsVersions(): void
    {
        $restorer = $this->restorer($this->recorder());
        $em = $this->entityManager();
        $model = (new PdfModel())->setCode('BL')->setLibelle('Delivery')->setPath('current.docx');
        $em->persist($model);
        $em->flush();
        $version = $this->savedVersion($model, 1, 'first');
        $this->templateFile('current.docx', 'first edited');

        $restorer->restore($model, $version);

        $em->clear();
        $saved = $em->find(PdfModel::class, $model->getId());
        $this->assertSame($model->getPath(), $saved?->getPath());
        $this->assertCount(3, $this->savedVersions());
    }

    /** A database error: the template keeps its file, the copy put in the templates folder is removed. */
    public function testFailureToSaveTheRestorationLeavesTheTemplateUnchanged(): void
    {
        $restorer = $this->restorer($this->recorder());
        $model = $this->model(7)->setPath('current.docx');
        $version = $this->savedVersion($model, 1, 'first');
        $this->templateFile('current.docx', 'designer');
        $this->failInsertions();

        $caught = null;
        try {
            $restorer->restore($model, $version);
        } catch (\Throwable $exception) {
            $caught = $exception;
        }

        $this->assertNotNull($caught);
        $this->assertSame('current.docx', $model->getPath());
        $this->assertStringEqualsFile($this->dir . 'current.docx', 'designer');
        $this->assertSame(['.versions', 'current.docx'], array_values(array_diff(scandir($this->dir) ?: [], ['.', '..'])));
        $this->assertCount(1, array_diff(scandir($this->dir . '.versions') ?: [], ['.', '..']), 'no copy without its version');
    }
}
