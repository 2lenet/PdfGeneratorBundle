<?php

namespace Lle\PdfGeneratorBundle\Version;

use Doctrine\ORM\EntityManagerInterface;
use Lle\PdfGeneratorBundle\Entity\PdfModelVersion;
use Lle\PdfGeneratorBundle\Repository\PdfModelVersionRepository;
use Psr\Log\LoggerInterface;

/**
 * Deletes the history of a template that is deleted: the rows of its versions and their copies in the versions
 * folder, which would stay downloadable and take disk space for a template that no longer exists.
 *
 * Only the deletion of a template in the application (entity manager) does it: the import of an archive replaces the
 * templates and keeps the history (see PdfModelVersion).
 */
class VersionPurger
{
    public function __construct(
        protected VersionStorage $storage,
        protected ?LoggerInterface $logger = null,
    ) {
    }

    /** @return int number of versions deleted */
    public function purge(EntityManagerInterface $em, int $modelId, string $modelCode): int
    {
        /** @var PdfModelVersionRepository $repository */
        $repository = $em->getRepository(PdfModelVersion::class);
        $versions = $repository->findBy(['modelId' => $modelId, 'modelCode' => $modelCode]);

        // no flush: purge() runs in a postFlush listener, where the ORM does not support a new flush (it would call
        // the postFlush listeners again, this one included). The rows are deleted by one query, like the recorder inserts.
        if ($versions !== []) {
            $repository->deleteModel($modelId, $modelCode);
        }

        foreach ($versions as $version) {
            try {
                $file = $this->storage->path((string)$version->getStoredName());
                if (is_file($file)) {
                    unlink($file);
                }
            } catch (\Throwable $e) {
                $this->logger?->warning('PDF template ' . $modelCode . ': copy of the version ' . $version->getNumber() . ' not deleted: ' . $e->getMessage());
            }
        }

        return count($versions);
    }
}
