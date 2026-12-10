<?php

namespace Lle\PdfGeneratorBundle\Version;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Lle\PdfGeneratorBundle\Entity\PdfModelInterface;
use Lle\PdfGeneratorBundle\Entity\PdfModelVersion;
use Lle\PdfGeneratorBundle\Repository\PdfModelVersionRepository;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * History of the files of the templates. A file is copied as soon as it is recorded; the version is saved at the next
 * flush (flush()), once the template has an id: Vich uploads during the flush of the template, where a new entity
 * cannot be persisted.
 *
 * The versions are inserted with DBAL, not by a flush of the entity manager: flush() is called by a postFlush
 * listener, where the ORM does not support a new flush (and would call the postFlush listeners again).
 */
class VersionRecorder implements ResetInterface
{
    /** Insertions of a version whose number was taken meanwhile by another upload of the same template. */
    public const MAX_ATTEMPTS = 3;

    /** @var list<array{model: PdfModelInterface, version: PdfModelVersion}> */
    private array $pending = [];

    public function __construct(
        protected VersionStorage $storage,
        protected ?TokenStorageInterface $tokenStorage = null,
    ) {
    }

    /** A new file of a template ($file, already in the templates folder), uploaded now as $originalName. */
    public function record(PdfModelInterface $model, string $file, string $originalName): void
    {
        $this->add($model, $this->copy($file, $originalName), new \DateTimeImmutable(), $this->currentUser());
    }

    /**
     * A file of a template that was not uploaded, or before the history (designer, import of an archive, existing
     * template): dated by $createdAt, its author is unknown.
     */
    public function recordExisting(PdfModelInterface $model, string $file, string $originalName, \DateTimeImmutable $createdAt): void
    {
        $this->add($model, $this->copy($file, $originalName), $createdAt, null);
    }

    /** A version put back as the current file of its template: new version sharing the stored copy. */
    public function recordRestore(PdfModelInterface $model, PdfModelVersion $restored): void
    {
        $version = (new PdfModelVersion())
            ->setStoredName($restored->getStoredName())
            ->setOriginalName($restored->getOriginalName())
            ->setSize($restored->getSize())
            ->setHash($restored->getHash())
            ->setRestoredFrom($restored->getNumber());

        $this->add($model, $version, new \DateTimeImmutable(), $this->currentUser());
    }

    /** Saves the recorded versions; does nothing when there is none. */
    public function flush(EntityManagerInterface $em): void
    {
        if ($this->pending === []) {
            return;
        }
        $pending = $this->pending;
        $this->pending = [];

        /** @var PdfModelVersionRepository $repository */
        $repository = $em->getRepository(PdfModelVersion::class);
        $metadata = $em->getClassMetadata(PdfModelVersion::class);
        $connection = $em->getConnection();
        $numbers = new \WeakMap();
        foreach ($pending as ['model' => $model, 'version' => $version]) {
            $version->setModelId($model->getId())->setModelCode($model->getCode());
            $numbers[$model] ??= $repository->nextNumber($model);
            for ($attempt = 1;; $attempt++) {
                $version->setNumber($numbers[$model]++);
                try {
                    $this->insert($connection, $metadata, $version);

                    break;
                } catch (UniqueConstraintViolationException $e) {
                    // number taken by another upload of the template since nextNumber(): unique index
                    if ($attempt >= self::MAX_ATTEMPTS) {
                        throw $e;
                    }
                    $numbers[$model] = $repository->nextNumber($model);
                }
            }
        }
    }

    /** Between two requests of a long-running process: versions of a request whose flush failed are dropped. */
    public function reset(): void
    {
        $this->pending = [];
    }

    /**
     * In a transaction of its own, or a savepoint in the transaction of the caller: a failed insertion does not abort
     * this transaction (PostgreSQL), so the next attempt can run.
     *
     * @param ClassMetadata<PdfModelVersion> $metadata
     */
    private function insert(Connection $connection, ClassMetadata $metadata, PdfModelVersion $version): void
    {
        $values = [];
        $types = [];
        foreach ($metadata->getFieldNames() as $field) {
            if ($metadata->isIdentifier($field)) {
                continue;
            }
            $column = $metadata->getColumnName($field);
            $values[$column] = $metadata->getFieldValue($version, $field);
            $types[$column] = (string)$metadata->getTypeOfField($field);
        }

        $connection->beginTransaction();
        try {
            $connection->insert($metadata->getTableName(), $values, $types);
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();

            throw $e;
        }
    }

    private function copy(string $file, string $originalName): PdfModelVersion
    {
        return (new PdfModelVersion())
            ->setStoredName($this->storage->store($file))
            ->setHash($this->storage->hash($file))
            ->setOriginalName($originalName)
            ->setSize((int)filesize($file));
    }

    private function add(PdfModelInterface $model, PdfModelVersion $version, \DateTimeImmutable $createdAt, ?string $createdBy): void
    {
        $version->setCreatedAt($createdAt)->setCreatedBy($createdBy);

        $this->pending[] = ['model' => $model, 'version' => $version];
    }

    private function currentUser(): ?string
    {
        return $this->tokenStorage?->getToken()?->getUserIdentifier();
    }
}
