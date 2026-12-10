<?php

namespace Lle\PdfGeneratorBundle\Version;

use Doctrine\ORM\EntityManagerInterface;
use Lle\PdfGeneratorBundle\Entity\PdfModelInterface;
use Lle\PdfGeneratorBundle\Entity\PdfModelVersion;

/**
 * Puts a version back as the current file of its template: the copy becomes a new file of the templates folder, the
 * old current file is deleted and a new version records the restoration.
 *
 * On failure (database error), the template keeps its file in the database and in the templates folder, and the copies
 * made by the restoration are removed. The entity manager is then closed (wrapInTransaction): the caller can no longer
 * use it in this request.
 *
 * The old current file is never deleted without a copy: when no version has its content (file saved by the designer,
 * brought by an import, or uploaded before the history), it is recorded first.
 */
class VersionRestorer
{
    public function __construct(
        protected VersionStorage $storage,
        protected VersionRecorder $recorder,
        protected VersionHistory $history,
        protected EntityManagerInterface $em,
    ) {
    }

    /** Whether a version belongs to a template: same id and same code (after an import, an id can change hands). */
    public static function isVersionOf(PdfModelVersion $version, PdfModelInterface $model): bool
    {
        return $model->getId() !== null
            && $version->getModelId() === $model->getId()
            && $version->getModelCode() === $model->getCode();
    }

    public function restore(PdfModelInterface $model, PdfModelVersion $version): void
    {
        if (!self::isVersionOf($version, $model)) {
            throw new \InvalidArgumentException('The version ' . $version->getId() . ' is not a version of the template ' . $model->getCode());
        }

        $copy = $this->storage->path((string)$version->getStoredName());
        if (!is_file($copy)) {
            throw new \RuntimeException('File of the version ' . $version->getNumber() . ' of the template ' . $model->getCode() . ' not found');
        }

        $current = $this->storage->currentFile($model);
        $kept = null;
        if ($current !== null && $this->history->currentVersion($model) === null) {
            $kept = $this->recorder->recordExisting(
                $model,
                $current,
                basename($current),
                (new \DateTimeImmutable())->setTimestamp((int)filemtime($current)),
            );
        }

        $dir = $this->storage->templatesDir();
        $extension = pathinfo($copy, PATHINFO_EXTENSION);
        $name = bin2hex(random_bytes(12)) . ($extension !== '' ? '.' . $extension : '');
        $path = $model->getPath();
        $updatedAt = $model->getUpdatedAt();
        try {
            if (!@copy($copy, $dir . '/' . $name)) {
                throw new \RuntimeException('Cannot copy the version ' . $version->getNumber() . ' to the templates folder');
            }
            $model->setPath($name)->setUpdatedAt(new \DateTime());
            $this->recorder->recordRestore($model, $version);
            // the versions then the template, together; errors included (the listener of postFlush only logs them)
            $this->em->wrapInTransaction(fn () => $this->recorder->flush($this->em));
        } catch (\Throwable $e) {
            // nothing saved: no new file, no copy without its version; the template object is put back too, but
            // wrapInTransaction has closed the entity manager, which can no longer be used in this request
            $this->recorder->reset();
            @unlink($dir . '/' . $name);
            if ($kept !== null) {
                @unlink($this->storage->path((string)$kept->getStoredName()));
            }
            $model->setPath($path)->setUpdatedAt($updatedAt);

            throw $e;
        }

        if ($current !== null) {
            unlink($current);
        }
    }
}
