<?php

namespace Lle\PdfGeneratorBundle\Tests\Controller;

use Doctrine\Persistence\ObjectRepository;
use Lle\PdfGeneratorBundle\Controller\PdfGenController;
use Lle\PdfGeneratorBundle\Entity\PdfModel;
use Lle\PdfGeneratorBundle\Generator\PdfGenerator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

class PdfGenControllerTest extends TestCase
{
    private function controller(PdfGenerator $generator, bool $granted = true): PdfGenController
    {
        $checker = $this->createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturn($granted);

        $controller = new PdfGenController($generator);
        $controller->setContainer(new ServiceLocator(['security.authorization_checker' => fn () => $checker]));

        return $controller;
    }

    /** The preview is the template of the id: two templates can have the same code (a template per tenant). */
    public function testPreviewRendersTheTemplateOfTheId(): void
    {
        $model = (new PdfModel())->setId(7)->setCode('BL');
        $repository = $this->createMock(ObjectRepository::class);
        $repository->expects($this->once())->method('find')->with(7)->willReturn($model);

        $response = $this->createStub(BinaryFileResponse::class);
        $generator = $this->createMock(PdfGenerator::class);
        $generator->method('getRepository')->willReturn($repository);
        $generator->expects($this->once())->method('generateByModelResponse')->with($model, [[]])->willReturn($response);
        $generator->expects($this->never())->method('generateResponse');

        $this->assertSame($response, $this->controller($generator)->showModele(7));
    }

    public function testPreviewNeedsTheRole(): void
    {
        $generator = $this->createMock(PdfGenerator::class);
        $generator->expects($this->never())->method('generateByModelResponse');

        $this->expectException(AccessDeniedException::class);
        $this->controller($generator, false)->showModele(7);
    }
}
