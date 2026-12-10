<?php

namespace Lle\PdfGeneratorBundle\Version;

use Doctrine\ORM\EntityManagerInterface;
use Lle\PdfGeneratorBundle\Entity\PdfModelInterface;
use Lle\PdfGeneratorBundle\Entity\PdfModelVersion;
use Lle\PdfGeneratorBundle\Repository\PdfModelVersionRepository;

/**
 * Versions of a template, and which one is its current file. The last version is not always the current file: the
 * designer and the import of an archive write the file without recording a version.
 */
class VersionHistory
{
    public function __construct(
        protected VersionStorage $storage,
        protected EntityManagerInterface $em,
    ) {
    }

    /** @return list<PdfModelVersion> the last one first */
    public function versions(PdfModelInterface $model): array
    {
        return $this->repository()->findByModel($model);
    }

    /** Last version with the content of the current file of the template; null if this file is not recorded. */
    public function currentVersion(PdfModelInterface $model): ?PdfModelVersion
    {
        $file = $this->storage->currentFile($model);

        return $file !== null ? $this->repository()->findLastWithHash($model, $this->storage->hash($file)) : null;
    }

    private function repository(): PdfModelVersionRepository
    {
        /** @var PdfModelVersionRepository $repository */
        $repository = $this->em->getRepository(PdfModelVersion::class);

        return $repository;
    }
}
