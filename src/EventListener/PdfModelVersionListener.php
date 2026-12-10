<?php

namespace Lle\PdfGeneratorBundle\EventListener;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Doctrine\ORM\Events as DoctrineEvents;
use Lle\PdfGeneratorBundle\Entity\PdfModelInterface;
use Lle\PdfGeneratorBundle\Entity\PdfModelVersion;
use Lle\PdfGeneratorBundle\Repository\PdfModelVersionRepository;
use Lle\PdfGeneratorBundle\Version\VersionRecorder;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Vich\UploaderBundle\Event\Event;
use Vich\UploaderBundle\Event\Events as VichEvents;

/**
 * Records a version at each upload of a template file (Vich), saved after the flush of the template, and keeps the
 * code of the versions up to date when the code of their template changes.
 *
 * A failure of the history is logged and does not stop the upload: Vich has already deleted the previous file, so
 * cancelling the flush would leave the template pointing to a deleted file.
 */
#[AsEventListener(event: VichEvents::PRE_UPLOAD, method: 'onPreUpload')]
#[AsEventListener(event: VichEvents::POST_UPLOAD, method: 'onPostUpload')]
#[AsDoctrineListener(event: DoctrineEvents::preUpdate)]
#[AsDoctrineListener(event: DoctrineEvents::postFlush)]
class PdfModelVersionListener
{
    /** @var \WeakMap<PdfModelInterface, string> name of the uploaded file, read before Vich replaces the UploadedFile */
    private \WeakMap $originalNames;

    public function __construct(
        protected VersionRecorder $recorder,
        protected ?LoggerInterface $logger = null,
    ) {
        $this->originalNames = new \WeakMap();
    }

    public function onPreUpload(Event $event): void
    {
        $model = $event->getObject();
        $uploaded = $event->getMapping()->getFile($model);
        if ($model instanceof PdfModelInterface && $uploaded instanceof UploadedFile) {
            $this->originalNames[$model] = $uploaded->getClientOriginalName();
        }
    }

    public function onPostUpload(Event $event): void
    {
        $model = $event->getObject();
        if (!$model instanceof PdfModelInterface) {
            return;
        }

        $mapping = $event->getMapping();
        $dir = $mapping->getUploadDir($model);
        $file = $mapping->getUploadDestination() . '/' . ($dir ? $dir . '/' : '') . $mapping->getFileName($model);
        $originalName = $this->originalNames[$model] ?? basename($file);
        unset($this->originalNames[$model]);

        try {
            $this->recorder->record($model, $file, $originalName);
        } catch (\Throwable $e) {
            $this->logger?->error('PDF template ' . $model->getCode() . ': file uploaded without its version: ' . $e->getMessage(), ['exception' => $e]);
        }
    }

    /**
     * In the transaction of the flush: the template and its versions change code together.
     *
     * When the id already has versions under the new code (history of another template, before an import), the two
     * histories are not mixed: their numbers would collide. The versions of the old code stay under it.
     */
    public function preUpdate(PreUpdateEventArgs $args): void
    {
        $model = $args->getObject();
        if (!$model instanceof PdfModelInterface || $model->getId() === null || !$args->hasChangedField('code')) {
            return;
        }
        $oldCode = (string)$args->getOldValue('code');
        $newCode = (string)$args->getNewValue('code');

        /** @var PdfModelVersionRepository $repository */
        $repository = $args->getObjectManager()->getRepository(PdfModelVersion::class);
        try {
            if ($repository->hasVersions($model)) { // id and new code
                $this->logger?->warning('PDF template ' . $oldCode . ' renamed ' . $newCode . ': its history stays under ' . $oldCode . ', the id ' . $model->getId() . ' already has versions under ' . $newCode);

                return;
            }
            $repository->renameModel($model->getId(), $oldCode, $newCode);
        } catch (\Throwable $e) {
            $this->logger?->error('PDF template ' . $oldCode . ' renamed ' . $newCode . ': history not renamed: ' . $e->getMessage(), ['exception' => $e]);
        }
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        try {
            $this->recorder->flush($args->getObjectManager());
        } catch (\Throwable $e) {
            $this->logger?->error('PDF templates: versions not saved: ' . $e->getMessage(), ['exception' => $e]);
        }
    }
}
