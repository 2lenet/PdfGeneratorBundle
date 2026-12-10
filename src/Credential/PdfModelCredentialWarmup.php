<?php

namespace Lle\PdfGeneratorBundle\Credential;

use Doctrine\ORM\EntityManagerInterface;
use Lle\CredentialBundle\Contracts\CredentialWarmupInterface;
use Lle\CredentialBundle\Factory\CredentialFactory;
use Lle\CredentialBundle\Service\CredentialWarmupTrait;
use Lle\PdfGeneratorBundle\Security\PdfModelRoles;

/**
 * Registers in lle:credential:warmup the roles of the templates that are not the role of a Crudit action, so the
 * projects do not have to declare them. Loaded by LlePdfGeneratorExtension only when CredentialBundle is installed.
 */
class PdfModelCredentialWarmup implements CredentialWarmupInterface
{
    use CredentialWarmupTrait;

    /** Label of the restore button of the history (translation domain PdfGeneratorBundle). */
    public const RESTORE_LABEL = 'action.pdfmodel_version_restore';

    /** Type given by CruditPlatformBundle to the roles of the item actions. */
    public const TYPE_ITEM_ACTION = 'credential.action.item';

    public function __construct(
        protected EntityManagerInterface $entityManager,
        protected CredentialFactory $credentialFactory,
    ) {
    }

    public function warmUp(): void
    {
        $this->checkAndCreateCredential(
            PdfModelRoles::RESTORE,
            PdfModelRoles::SECTION,
            self::RESTORE_LABEL,
            type: self::TYPE_ITEM_ACTION,
        );
    }
}
