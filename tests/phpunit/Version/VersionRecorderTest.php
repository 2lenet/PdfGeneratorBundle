<?php

namespace Lle\PdfGeneratorBundle\Tests\Version;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Events;

class VersionRecorderTest extends VersionTestCase
{
    public function testUploadRecordsAVersionWithItsAuthorAndACopyOfTheFile(): void
    {
        $recorder = $this->recorder();
        $model = $this->model(7, 'BL');
        $file = $this->templateFile('abc.docx', 'first');

        $recorder->record($model, $file, 'Bon de livraison.docx');
        $recorder->flush($this->entityManager());

        $versions = $this->savedVersions();
        $this->assertCount(1, $versions);
        $version = $versions[0];
        $this->assertSame(7, $version->getModelId());
        $this->assertSame('BL', $version->getModelCode());
        $this->assertSame(1, $version->getNumber());
        $this->assertSame(self::USER, $version->getCreatedBy());
        $this->assertSame('Bon de livraison.docx', $version->getOriginalName());
        $this->assertSame(5, $version->getSize());
        $this->assertSame(hash('sha256', 'first'), $version->getHash());
        $this->assertNull($version->getRestoredFrom());

        // the copy survives the deletion of the current file by Vich at the next upload
        unlink($file);
        $this->assertStringEqualsFile($this->storage()->path((string)$version->getStoredName()), 'first');
    }

    public function testNextUploadGetsTheNextNumber(): void
    {
        $recorder = $this->recorder();
        $model = $this->model(7);
        $this->savedVersion($model, 2, 'second');

        $recorder->record($model, $this->templateFile('abc.docx', 'third'), 'bl.docx');
        $recorder->flush($this->entityManager());

        $this->assertSame(3, $this->savedVersions()[1]->getNumber());
    }

    /** After an import, the id of a template may be the one of another template on this platform. */
    public function testNumberIsCountedForTheTemplateIdAndCode(): void
    {
        $recorder = $this->recorder();
        $this->savedVersion($this->model(7, 'DEVIS'), 4, 'quote');

        $recorder->record($this->model(7, 'FACTURE'), $this->templateFile('abc.docx', 'invoice'), 'facture.docx');
        $recorder->flush($this->entityManager());

        $this->assertSame(1, $this->savedVersions()[1]->getNumber());
    }

    public function testTwoUploadsOfTheSameTemplateInOneFlushGetTwoNumbers(): void
    {
        $recorder = $this->recorder();
        $model = $this->model(7);

        $recorder->record($model, $this->templateFile('a.docx', 'a'), 'a.docx');
        $recorder->record($model, $this->templateFile('b.docx', 'b'), 'b.docx');
        $recorder->flush($this->entityManager());

        $this->assertSame([1, 2], array_map(fn ($version): int => (int)$version->getNumber(), $this->savedVersions()));
    }

    public function testIdOfANewTemplateIsReadAtFlush(): void
    {
        $recorder = $this->recorder();
        $model = $this->model(0)->setId(null);

        $recorder->record($model, $this->templateFile('abc.docx', 'new'), 'new.docx');
        $model->setId(12); // id given by the flush of the template
        $recorder->flush($this->entityManager());

        $this->assertSame(12, $this->savedVersions()[0]->getModelId());
    }

    public function testWithoutUserTheAuthorIsUnknown(): void
    {
        $recorder = $this->recorder(null);

        $recorder->record($this->model(7), $this->templateFile('abc.docx', 'cli'), 'cli.docx');
        $recorder->flush($this->entityManager());

        $this->assertNull($this->savedVersions()[0]->getCreatedBy());
    }

    /** A file that was not uploaded (designer, import, before the history): its author is not the current user. */
    public function testExistingFileIsRecordedWithItsDateAndWithoutAuthor(): void
    {
        $recorder = $this->recorder();

        $recorder->recordExisting(
            $this->model(7),
            $this->templateFile('abc.docx', 'designer'),
            'abc.docx',
            new \DateTimeImmutable('2026-05-06 07:08:09'),
        );
        $recorder->flush($this->entityManager());

        $version = $this->savedVersions()[0];
        $this->assertNull($version->getCreatedBy());
        $this->assertSame('2026-05-06 07:08:09', $version->getCreatedAt()?->format('Y-m-d H:i:s'));
        $this->assertSame(hash('sha256', 'designer'), $version->getHash());
    }

    public function testFlushWithoutUploadDoesNothing(): void
    {
        $recorder = $this->recorder();
        $em = $this->entityManager();

        $recorder->record($this->model(7), $this->templateFile('abc.docx', 'once'), 'once.docx');
        $recorder->flush($em);
        $recorder->flush($em); // flush of the versions themselves: nothing left

        $this->assertCount(1, $this->savedVersions());
    }

    /** Two uploads of the same template at the same time: the second one takes the next free number. */
    public function testNumberTakenMeanwhileByAnotherUploadIsComputedAgain(): void
    {
        $recorder = $this->recorder();
        $model = $this->model(7);
        $this->savedVersion($model, 1, 'concurrent upload');
        $this->versionRepository()->staleNumbers = [1];

        $recorder->record($model, $this->templateFile('abc.docx', 'mine'), 'bl.docx');
        $recorder->flush($this->entityManager());

        $this->assertSame([1, 2], array_map(fn ($version): int => (int)$version->getNumber(), $this->savedVersions()));
    }

    public function testNumberAlwaysTakenGivesUpAfterSomeAttempts(): void
    {
        $recorder = $this->recorder();
        $model = $this->model(7);
        $em = $this->entityManager();
        $this->savedVersion($model, 1, 'concurrent upload');
        $this->versionRepository()->staleNumbers = [1, 1, 1, 1];
        $recorder->record($model, $this->templateFile('abc.docx', 'mine'), 'bl.docx');

        $this->expectException(UniqueConstraintViolationException::class);

        $recorder->flush($em);
    }

    /**
     * In the transaction of the caller (restoration), a failed insertion can abort this transaction (PostgreSQL, or
     * DBAL 3 without savepoints): no other attempt, the error goes up.
     */
    public function testNumberTakenMeanwhileInATransactionIsNotTriedAgain(): void
    {
        $recorder = $this->recorder();
        $model = $this->model(7);
        $em = $this->entityManager();
        $this->savedVersion($model, 1, 'concurrent upload');
        $this->versionRepository()->staleNumbers = [1];
        $recorder->record($model, $this->templateFile('abc.docx', 'mine'), 'bl.docx');
        $em->getConnection()->beginTransaction();

        $this->expectException(UniqueConstraintViolationException::class);

        $recorder->flush($em);
    }

    /**
     * The versions are inserted without a flush of the entity manager: no flush in a postFlush listener, so the
     * postFlush listeners of the application are not called again.
     */
    public function testVersionsAreSavedWithoutAnotherFlush(): void
    {
        $recorder = $this->recorder();
        $em = $this->entityManager();
        $flushes = 0;
        $em->getEventManager()->addEventListener(Events::postFlush, new class ($flushes) {
            public function __construct(private int &$flushes)
            {
            }

            public function postFlush(PostFlushEventArgs $args): void
            {
                $this->flushes++;
            }
        });

        $recorder->record($this->model(7), $this->templateFile('abc.docx', 'first'), 'bl.docx');
        $recorder->flush($em);

        $this->assertSame(0, $flushes);
        $this->assertCount(1, $this->savedVersions());
    }
}
