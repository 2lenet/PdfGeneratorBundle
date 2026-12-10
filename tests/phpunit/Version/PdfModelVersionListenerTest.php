<?php

namespace Lle\PdfGeneratorBundle\Tests\Version;

use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Events;
use Lle\PdfGeneratorBundle\Entity\PdfModel;
use Lle\PdfGeneratorBundle\EventListener\PdfModelVersionListener;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Vich\UploaderBundle\Event\Event;
use Vich\UploaderBundle\Mapping\PropertyMapping;

class PdfModelVersionListenerTest extends VersionTestCase
{
    private function mapping(): PropertyMapping
    {
        $mapping = new PropertyMapping('file', 'path');
        $mapping->setMapping(['upload_destination' => rtrim($this->dir, '/')]);

        return $mapping;
    }

    public function testUploadOfATemplateIsRecordedWithTheClientName(): void
    {
        $listener = new PdfModelVersionListener($this->recorder());
        $file = $this->templateFile('65a1b2.docx', 'uploaded');
        $model = $this->model(3);
        $model->setFile(new UploadedFile($file, 'Bon livraison 2026.docx', null, null, true));
        $mapping = $this->mapping();

        $listener->onPreUpload(new Event($model, $mapping));
        // Vich moves the file, names it, then replaces the UploadedFile by a File (FileInjector)
        $model->setPath('65a1b2.docx')->setFile(new File($file));
        $listener->onPostUpload(new Event($model, $mapping));
        $listener->postFlush(new PostFlushEventArgs($this->entityManager()));

        $versions = $this->savedVersions();
        $this->assertCount(1, $versions);
        $this->assertSame('Bon livraison 2026.docx', $versions[0]->getOriginalName());
        $this->assertSame(8, $versions[0]->getSize());
    }

    public function testUploadOfAnotherEntityIsIgnored(): void
    {
        $listener = new PdfModelVersionListener($this->recorder());
        $event = new Event(new \stdClass(), $this->mapping());

        $listener->onPostUpload($event);
        $listener->postFlush(new PostFlushEventArgs($this->entityManager()));

        $this->assertSame([], $this->savedVersions());
    }

    /**
     * Vich has already deleted the previous file when the upload is recorded: a failure of the history must not
     * cancel the flush of the template, which would point to a deleted file. It is logged, the upload goes on.
     */
    public function testFailureOfTheHistoryDoesNotStopTheUpload(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error');
        $listener = new PdfModelVersionListener($this->recorder(), $logger);
        $model = $this->model(3)->setPath('missing.docx');
        $event = new Event($model, $this->mapping());

        $listener->onPostUpload($event);
        $listener->postFlush(new PostFlushEventArgs($this->entityManager()));

        $this->assertSame([], $this->savedVersions());
    }

    /** The history is linked to the id and the code of the template: it follows a change of code. */
    public function testChangeOfCodeKeepsTheHistoryOfTheTemplate(): void
    {
        $em = $this->entityManager();
        $em->getEventManager()->addEventListener([Events::preUpdate, Events::postFlush], new PdfModelVersionListener($this->recorder()));
        $model = (new PdfModel())->setCode('BL')->setLibelle('Delivery')->setPath('bl.docx');
        $em->persist($model);
        $em->flush();
        $this->savedVersion($model, 1, 'first');
        $this->savedVersion($this->model(99, 'BL'), 1, 'another template with the old code');

        $model->setCode('BON_LIVRAISON');
        $em->flush();

        $this->assertSame(['BON_LIVRAISON', 'BL'], array_map(fn ($version): ?string => $version->getModelCode(), $this->savedVersions()));
    }

    /**
     * After an import, the id may already have a history under the new code: the two histories are not mixed (their
     * numbers would collide), the template is renamed and the old history stays under its code.
     */
    public function testChangeToACodeAlreadyInTheHistoryOfTheIdKeepsTheHistoriesApart(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning');
        $em = $this->entityManager();
        $em->getEventManager()->addEventListener([Events::preUpdate, Events::postFlush], new PdfModelVersionListener($this->recorder(), $logger));
        $model = (new PdfModel())->setCode('FACTURE')->setLibelle('Invoice')->setPath('facture.docx');
        $em->persist($model);
        $em->flush();
        $this->savedVersion($this->model((int)$model->getId(), 'DEVIS'), 1, 'old quote of this id');
        $this->savedVersion($model, 1, 'invoice');

        $model->setCode('DEVIS');
        $em->flush();

        $this->assertSame(['DEVIS', 'FACTURE'], array_map(fn ($version): ?string => $version->getModelCode(), $this->savedVersions()));
        $em->clear();
        $this->assertSame('DEVIS', $em->find(PdfModel::class, $model->getId())?->getCode());
    }
}
