<?php

namespace Lle\PdfGeneratorBundle\Tests\Version;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Repository\RepositoryFactory;
use Doctrine\ORM\Tools\SchemaTool;
use Lle\PdfGeneratorBundle\Entity\PdfModel;
use Lle\PdfGeneratorBundle\Entity\PdfModelVersion;
use Lle\PdfGeneratorBundle\Generator\PdfGenerator;
use Lle\PdfGeneratorBundle\Version\VersionHistory;
use Lle\PdfGeneratorBundle\Version\VersionRecorder;
use Lle\PdfGeneratorBundle\Version\VersionStorage;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

/** Templates folder in a temporary directory, and an entity manager on an in-memory SQLite database. */
abstract class VersionTestCase extends TestCase
{
    protected const USER = 'alice@example.com';

    protected string $dir;

    private ?EntityManagerInterface $em = null;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/version-test-' . uniqid() . '/';
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        $this->em?->close();
        $this->em = null;

        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->dir);
    }

    protected function storage(): VersionStorage
    {
        $generator = $this->createMock(PdfGenerator::class);
        $generator->method('getPath')->willReturn($this->dir);

        return new VersionStorage($generator);
    }

    protected function recorder(?string $user = self::USER): VersionRecorder
    {
        $tokenStorage = new TokenStorage();
        if ($user !== null) {
            $tokenStorage->setToken(new UsernamePasswordToken(new InMemoryUser($user, null), 'main'));
        }

        return new VersionRecorder($this->storage(), $tokenStorage);
    }

    protected function history(): VersionHistory
    {
        return new VersionHistory($this->storage(), $this->entityManager());
    }

    protected function entityManager(): EntityManagerInterface
    {
        if ($this->em === null) {
            $config = ORMSetup::createAttributeMetadataConfig([dirname(__DIR__, 3) . '/src/Entity'], true);
            $config->enableNativeLazyObjects(true);
            $config->setRepositoryFactory(new class () implements RepositoryFactory {
                /** @var array<string, EntityRepository<object>> */
                private array $repositories = [];

                public function getRepository(EntityManagerInterface $entityManager, string $entityName): EntityRepository
                {
                    $metadata = $entityManager->getClassMetadata($entityName);
                    $class = $metadata->getName() === PdfModelVersion::class ? StaleNumberRepository::class : EntityRepository::class;

                    return $this->repositories[$metadata->getName()] ??= new $class($entityManager, $metadata);
                }
            });
            $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config);
            $this->em = new EntityManager($connection, $config);
            (new SchemaTool($this->em))->createSchema([
                $this->em->getClassMetadata(PdfModel::class),
                $this->em->getClassMetadata(PdfModelVersion::class),
            ]);
        }

        return $this->em;
    }

    protected function versionRepository(): StaleNumberRepository
    {
        /** @var StaleNumberRepository $repository */
        $repository = $this->entityManager()->getRepository(PdfModelVersion::class);

        return $repository;
    }

    /**
     * Versions saved in the database, in the order of their insertion.
     *
     * @return list<PdfModelVersion>
     */
    protected function savedVersions(): array
    {
        $this->entityManager()->clear();

        return $this->versionRepository()->findBy([], ['id' => 'ASC']);
    }

    /** Makes the next insertions of versions fail, as a database error would. */
    protected function failInsertions(): void
    {
        $this->entityManager()->getConnection()->executeStatement(
            "CREATE TRIGGER fail_version BEFORE INSERT ON lle_pdf_model_version BEGIN SELECT RAISE(ABORT, 'disk full'); END"
        );
    }

    /** A template that is not saved (id given), as most tests need. */
    protected function model(int $id, string $code = 'BL'): PdfModel
    {
        return (new PdfModel())->setId($id)->setCode($code);
    }

    /** A template file in the templates folder, as Vich leaves it after the upload. */
    protected function templateFile(string $name, string $content): string
    {
        file_put_contents($this->dir . $name, $content);

        return $this->dir . $name;
    }

    /** A version already saved for a template, with its copy in the versions folder. */
    protected function savedVersion(PdfModel $model, int $number, string $content): PdfModelVersion
    {
        $storage = $this->storage();
        $file = $this->templateFile('saved-' . uniqid() . '.docx', $content);
        $version = (new PdfModelVersion())
            ->setModelId($model->getId())
            ->setModelCode($model->getCode())
            ->setNumber($number)
            ->setStoredName($storage->store($file))
            ->setHash($storage->hash($file))
            ->setOriginalName('bl-v' . $number . '.docx')
            ->setSize(strlen($content))
            ->setCreatedAt(new \DateTimeImmutable('2026-01-0' . min($number, 9)));
        unlink($file);

        $em = $this->entityManager();
        $em->persist($version);
        $em->flush();

        return $version;
    }
}
