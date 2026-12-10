<?php

namespace Lle\PdfGeneratorBundle\Tests\Credential;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Lle\CredentialBundle\Entity\Credential;
use Lle\CredentialBundle\Factory\CredentialFactory;
use Lle\PdfGeneratorBundle\Credential\PdfModelCredentialWarmup;
use Lle\PdfGeneratorBundle\Security\PdfModelRoles;
use PHPUnit\Framework\TestCase;

/** The roles that are not the role of a Crudit action are registered by lle:credential:warmup too. */
class PdfModelCredentialWarmupTest extends TestCase
{
    public function testRestoreRoleIsCreatedInTheSectionOfTheScreen(): void
    {
        $repository = $this->createMock(EntityRepository::class);
        $repository->method('findOneBy')->with(['role' => PdfModelRoles::RESTORE])->willReturn(null);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->with(Credential::class)->willReturn($repository);
        $factory = $this->createMock(CredentialFactory::class);
        $factory->expects($this->once())->method('create')->with(
            PdfModelRoles::RESTORE,
            PdfModelRoles::SECTION,
            PdfModelCredentialWarmup::RESTORE_LABEL,
            null,
            true,
            PdfModelCredentialWarmup::TYPE_ITEM_ACTION,
        );
        $warmup = new PdfModelCredentialWarmup($em, $factory);

        $warmup->warmUp();
    }

    public function testExistingRestoreRoleIsUpdated(): void
    {
        $credential = new Credential();
        $repository = $this->createMock(EntityRepository::class);
        $repository->method('findOneBy')->willReturn($credential);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);
        $factory = $this->createMock(CredentialFactory::class);
        $factory->expects($this->never())->method('create');
        $factory->expects($this->once())->method('update')->with($credential, PdfModelRoles::SECTION);
        $warmup = new PdfModelCredentialWarmup($em, $factory);

        $warmup->warmUp();
    }
}
