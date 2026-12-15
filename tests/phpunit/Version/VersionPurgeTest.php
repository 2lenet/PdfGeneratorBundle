<?php

namespace Lle\PdfGeneratorBundle\Tests\Version;

use Lle\PdfGeneratorBundle\Entity\PdfModel;
use Lle\PdfGeneratorBundle\EventListener\PdfModelVersionListener;
use Lle\PdfGeneratorBundle\Version\VersionPurger;
use Doctrine\ORM\Events;

/** The history of a template that is deleted is deleted with it. */
class VersionPurgeTest extends VersionTestCase
{
    private function listen(): void
    {
        $listener = new PdfModelVersionListener($this->recorder(), null, new VersionPurger($this->storage()));
        $this->entityManager()->getEventManager()->addEventListener(
            [Events::preRemove, Events::postRemove, Events::postFlush],
            $listener
        );
    }

    private function savedModel(string $code): PdfModel
    {
        $model = (new PdfModel())->setCode($code)->setLibelle($code)->setPath($code . '.docx');
        $this->entityManager()->persist($model);
        $this->entityManager()->flush();

        return $model;
    }

    /** @return list<string> names of the copies in the versions folder */
    private function copies(): array
    {
        return array_values(array_diff(scandir($this->dir . '.versions') ?: [], ['.', '..']));
    }

    public function testDeletingATemplateDeletesItsVersionsAndTheirCopies(): void
    {
        $this->listen();
        $deleted = $this->savedModel('BL');
        $kept = $this->savedModel('FA');
        $this->savedVersion($deleted, 1, 'one');
        $this->savedVersion($deleted, 2, 'two');
        $this->savedVersion($kept, 1, 'other');
        $this->assertCount(3, $this->copies());

        $em = $this->entityManager();
        $em->remove($deleted);
        $em->flush();

        $versions = $this->savedVersions();
        $this->assertCount(1, $versions);
        $this->assertSame('FA', $versions[0]->getModelCode());
        $this->assertCount(1, $this->copies());
        $this->assertStringEqualsFile($this->dir . '.versions/' . $versions[0]->getStoredName(), 'other');
    }

    /** The import replaces the templates with SQL, not with the entity manager: the history is kept. */
    public function testReplacingTheTemplatesBySqlKeepsTheHistory(): void
    {
        $this->listen();
        $model = $this->savedModel('BL');
        $this->savedVersion($model, 1, 'one');

        $this->entityManager()->getConnection()->executeStatement('DELETE FROM lle_pdf_model');

        $this->assertCount(1, $this->savedVersions());
        $this->assertCount(1, $this->copies());
    }

    public function testFailedDeletionKeepsTheHistory(): void
    {
        $this->listen();
        $model = $this->savedModel('BL');
        $this->savedVersion($model, 1, 'one');
        $em = $this->entityManager();
        $em->getConnection()->executeStatement("CREATE TRIGGER no_delete BEFORE DELETE ON lle_pdf_model BEGIN SELECT RAISE(ABORT, 'locked'); END");

        $em->remove($model);
        try {
            $em->flush();
            $this->fail('the deletion should fail');
        } catch (\Throwable) {
            // expected
        }

        $this->assertCount(1, $this->savedVersions());
        $this->assertCount(1, $this->copies());
    }

    /** The purge runs in a postFlush listener: it must not flush again, which would call the postFlush listeners again. */
    public function testThePurgeDoesNotFlushAgain(): void
    {
        $this->listen();
        $model = $this->savedModel('BL');
        $this->savedVersion($model, 1, 'one');

        $probe = new class {
            public int $flushes = 0;

            public function postFlush(): void
            {
                $this->flushes++;
            }
        };
        $em = $this->entityManager();
        $em->getEventManager()->addEventListener([Events::postFlush], $probe);

        $em->remove($model);
        $em->flush();

        $this->assertSame(1, $probe->flushes);
        $this->assertCount(0, $this->savedVersions());
    }
}
