<?php

namespace Lle\PdfGeneratorBundle\Tests\Controller;

use Doctrine\Persistence\ObjectRepository;
use Lle\PdfGeneratorBundle\Controller\PdfGenController;
use Lle\PdfGeneratorBundle\Entity\PdfModel;
use Lle\PdfGeneratorBundle\Generator\PdfGenerator;
use Lle\PdfGeneratorBundle\Lib\PreviewThrottle;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

class PdfGenControllerTest extends TestCase
{
    private function controller(PdfGenerator $generator, bool $granted = true, int $limit = 10): PdfGenController
    {
        $checker = $this->createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturn($granted);

        $controller = new PdfGenController($generator, new PreviewThrottle(new ArrayAdapter(), $limit));
        $controller->setContainer(new ServiceLocator([
            'security.authorization_checker' => fn () => $checker,
            'security.token_storage' => fn () => new TokenStorage(),
        ]));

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

    public function testTooManyPreviewsAreRefused(): void
    {
        $model = (new PdfModel())->setId(7)->setCode('BL');
        $repository = $this->createStub(ObjectRepository::class);
        $repository->method('find')->willReturn($model);
        $generator = $this->createMock(PdfGenerator::class);
        $generator->method('getRepository')->willReturn($repository);
        $generator->expects($this->exactly(2))->method('generateByModelResponse')->willReturn($this->createStub(BinaryFileResponse::class));

        $controller = $this->controller($generator, true, 2);
        $controller->showModele(7);
        $controller->showModele(7);

        $this->expectException(TooManyRequestsHttpException::class);
        $controller->showModele(7);
    }
}
