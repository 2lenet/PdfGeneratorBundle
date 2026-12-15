<?php

namespace Lle\PdfGeneratorBundle\Tests\Controller;

use Lle\PdfGeneratorBundle\Controller\PdfModelVersionController;
use Lle\PdfGeneratorBundle\Entity\PdfModel;
use Lle\PdfGeneratorBundle\Entity\PdfModelVersion;
use Lle\PdfGeneratorBundle\Generator\PdfGenerator;
use Lle\PdfGeneratorBundle\Security\PdfModelRoles;
use Lle\PdfGeneratorBundle\Tests\Controller\Fixtures\ControllerContext;
use Lle\PdfGeneratorBundle\Tests\Version\VersionTestCase;
use Lle\PdfGeneratorBundle\Version\VersionRestorer;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/** Download and restoration of a version: role, template that exists, CSRF token, return address. */
class PdfModelVersionControllerTest extends VersionTestCase
{
    private PdfModel $model;

    private PdfModelVersion $version;

    protected function setUp(): void
    {
        parent::setUp();
        $em = $this->entityManager();
        $this->model = (new PdfModel())->setCode('BL')->setLibelle('BL')->setPath('bl.docx');
        $em->persist($this->model);
        $em->flush();
        $this->version = $this->savedVersion($this->model, 1, 'content of the version');
    }

    private function controller(ControllerContext $context, ?VersionRestorer $restorer = null): PdfModelVersionController
    {
        $generator = $this->createMock(PdfGenerator::class);
        $generator->method('getPath')->willReturn($this->dir);
        $generator->method('getRepository')->willReturn($this->entityManager()->getRepository(PdfModel::class));

        $controller = new PdfModelVersionController(
            $this->entityManager(),
            $generator,
            $this->storage(),
            $restorer ?? $this->createMock(VersionRestorer::class),
            $this->history(),
        );
        $context->install($controller);

        return $controller;
    }

    public function testDownloadNeedsTheShowRole(): void
    {
        $this->expectException(AccessDeniedException::class);
        $this->controller(new ControllerContext([PdfModelRoles::RESTORE]))->download((int)$this->version->getId());
    }

    public function testDownloadOfAVersion(): void
    {
        $response = $this->controller(new ControllerContext([PdfModelRoles::SHOW]))->download((int)$this->version->getId());

        $this->assertStringContainsString('attachment', (string)$response->headers->get('Content-Disposition'));
        $this->assertStringEqualsFile($response->getFile()->getPathname(), 'content of the version');
    }

    public function testDownloadOfTheVersionOfADeletedTemplateIsNotFound(): void
    {
        $em = $this->entityManager();
        $em->getConnection()->executeStatement('DELETE FROM lle_pdf_model');
        $em->clear();

        $this->expectException(NotFoundHttpException::class);
        $this->controller(new ControllerContext([PdfModelRoles::SHOW]))->download((int)$this->version->getId());
    }

    public function testDownloadOfTheVersionOfAnotherTemplateWithTheSameIdIsNotFound(): void
    {
        // after an import, the id belongs to another template: its code differs
        $this->entityManager()->getConnection()->executeStatement("UPDATE lle_pdf_model SET code = 'OTHER'");
        $this->entityManager()->clear();

        $this->expectException(NotFoundHttpException::class);
        $this->controller(new ControllerContext([PdfModelRoles::SHOW]))->download((int)$this->version->getId());
    }

    public function testRestoreNeedsTheRestoreRole(): void
    {
        $restorer = $this->createMock(VersionRestorer::class);
        $restorer->expects($this->never())->method('restore');
        $context = new ControllerContext([PdfModelRoles::SHOW]);

        $this->expectException(AccessDeniedException::class);
        $this->controller($context, $restorer)->restore($context->request('POST', ['_token' => ControllerContext::TOKEN]), (int)$this->version->getId());
    }

    public function testRestoreWithoutAValidTokenDoesNothing(): void
    {
        $restorer = $this->createMock(VersionRestorer::class);
        $restorer->expects($this->never())->method('restore');
        $context = new ControllerContext([PdfModelRoles::RESTORE]);

        $this->controller($context, $restorer)->restore($context->request('POST', ['_token' => 'forged']), (int)$this->version->getId());

        $this->assertCount(1, $context->flashes('danger'));
    }

    public function testRestoreWithAValidToken(): void
    {
        $restorer = $this->createMock(VersionRestorer::class);
        $restorer->expects($this->once())->method('restore');
        $context = new ControllerContext([PdfModelRoles::RESTORE]);

        $this->controller($context, $restorer)->restore($context->request('POST', ['_token' => ControllerContext::TOKEN]), (int)$this->version->getId());

        $this->assertCount(1, $context->flashes('success'));
    }

    public function testRestoreOfAnUnknownVersionIsNotFound(): void
    {
        $context = new ControllerContext([PdfModelRoles::RESTORE]);

        $this->expectException(NotFoundHttpException::class);
        $this->controller($context)->restore($context->request('POST', ['_token' => ControllerContext::TOKEN]), 9999);
    }

    public function testRestoreGoesBackOnlyToTheSameSite(): void
    {
        $context = new ControllerContext([PdfModelRoles::RESTORE]);
        $id = (int)$this->version->getId();

        $request = $context->request('POST', ['_token' => ControllerContext::TOKEN], ['HTTP_REFERER' => 'https://app.example.com:8443/pdfmodel/']);
        $this->assertSame('/', $this->controller($context)->restore($request, $id)->getTargetUrl());

        $request = $context->request('POST', ['_token' => ControllerContext::TOKEN], ['HTTP_REFERER' => 'https://app.example.com/pdfmodel/show/1']);
        $this->assertSame('https://app.example.com/pdfmodel/show/1', $this->controller($context)->restore($request, $id)->getTargetUrl());
    }
}
