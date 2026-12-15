<?php

namespace Lle\PdfGeneratorBundle\Repository;

use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Lle\PdfGeneratorBundle\Entity\PdfModelInterface;
use Lle\PdfGeneratorBundle\Entity\PdfModelVersion;

/**
 * The versions of a template are those of its id and its code: after the import of an archive, an id can be the one
 * of another template of this platform (PdfModelVersion).
 *
 * @extends EntityRepository<PdfModelVersion>
 */
class PdfModelVersionRepository extends EntityRepository
{
    /** Number of the next version of a template: 1 for its first file. */
    public function nextNumber(PdfModelInterface $model): int
    {
        $max = $this->ofModel($model)
            ->select('MAX(version.number)')
            ->getQuery()
            ->getSingleScalarResult();

        return (int)$max + 1;
    }

    public function hasVersions(PdfModelInterface $model): bool
    {
        return $this->count(['modelId' => $model->getId() ?? 0, 'modelCode' => (string)$model->getCode()]) > 0;
    }

    /**
     * Versions of a template, the last one first.
     *
     * @return list<PdfModelVersion>
     */
    public function findByModel(PdfModelInterface $model): array
    {
        /** @var list<PdfModelVersion> $versions */
        $versions = $this->ofModel($model)
            ->orderBy('version.number', 'DESC')
            ->getQuery()
            ->getResult();

        return $versions;
    }

    /** Last version of a template with this content. */
    public function findLastWithHash(PdfModelInterface $model, string $hash): ?PdfModelVersion
    {
        /** @var ?PdfModelVersion $version */
        $version = $this->ofModel($model)
            ->andWhere('version.hash = :hash')
            ->setParameter('hash', $hash)
            ->orderBy('version.number', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $version;
    }

    /** The code of a template changed: its versions follow it. */
    public function renameModel(int $modelId, string $oldCode, string $newCode): void
    {
        $this->createQueryBuilder('version')
            ->update()
            ->set('version.modelCode', ':newCode')
            ->where('version.modelId = :modelId')
            ->andWhere('version.modelCode = :oldCode')
            ->setParameter('newCode', $newCode)
            ->setParameter('modelId', $modelId)
            ->setParameter('oldCode', $oldCode)
            ->getQuery()
            ->execute();
    }

    /**
     * Stored copies and numbers of the versions of a template, read without loading the entities (they are deleted by
     * deleteModel(), which does not go through the entity manager).
     *
     * @return list<array{storedName: string|null, number: int}>
     */
    public function copiesOf(int $modelId, string $modelCode): array
    {
        /** @var list<array{storedName: string|null, number: int}> $rows */
        $rows = $this->createQueryBuilder('version')
            ->select('version.storedName AS storedName', 'version.number AS number')
            ->where('version.modelId = :modelId')
            ->andWhere('version.modelCode = :modelCode')
            ->setParameter('modelId', $modelId)
            ->setParameter('modelCode', $modelCode)
            ->getQuery()
            ->getArrayResult();

        return $rows;
    }

    /**
     * The template is deleted: its versions go with it. One DELETE query, no flush of the entity manager (called by a
     * postFlush listener: see VersionPurger).
     */
    public function deleteModel(int $modelId, string $modelCode): int
    {
        return (int)$this->createQueryBuilder('version')
            ->delete()
            ->where('version.modelId = :modelId')
            ->andWhere('version.modelCode = :modelCode')
            ->setParameter('modelId', $modelId)
            ->setParameter('modelCode', $modelCode)
            ->getQuery()
            ->execute();
    }

    private function ofModel(PdfModelInterface $model): QueryBuilder
    {
        // a template not saved yet (no id) has no version
        return $this->createQueryBuilder('version')
            ->where('version.modelId = :modelId')
            ->andWhere('version.modelCode = :modelCode')
            ->setParameter('modelId', $model->getId() ?? 0)
            ->setParameter('modelCode', (string)$model->getCode());
    }
}
