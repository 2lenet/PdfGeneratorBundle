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

    private string $dir;

    /** @return array{PdfGenController, PdfModel} */
    private function downloadController(string $path, bool $granted = true): array
    {
        $this->dir = sys_get_temp_dir() . '/dl-' . uniqid() . '/';
        mkdir($this->dir . 'sub', 0o777, true);
        file_put_contents($this->dir . 'bl.docx', 'template');
        file_put_contents(dirname($this->dir) . '/dl-secret.txt', 'secret');
        $model = (new PdfModel())->setId(3)->setCode('BL')->setPath($path);
        $repository = $this->createStub(ObjectRepository::class);
        $repository->method('find')->willReturn($model);
        $generator = $this->createStub(PdfGenerator::class);
        $generator->method('getRepository')->willReturn($repository);
        $generator->method('getPath')->willReturn($this->dir);

        return [$this->controller($generator, $granted), $model];
    }

    protected function tearDown(): void
    {
        if (isset($this->dir)) {
            @unlink($this->dir . 'bl.docx');
            @rmdir($this->dir . 'sub');
            @rmdir($this->dir);
            @unlink(dirname($this->dir) . '/dl-secret.txt');
        }
    }

    public function testDownloadOfATemplateFile(): void
    {
        [$controller] = $this->downloadController('bl.docx');

        $response = $controller->downloadModele(3);

        $this->assertStringContainsString('attachment; filename=bl.docx', (string)$response->headers->get('Content-Disposition'));
    }

    public function testDownloadNeedsTheShowRole(): void
    {
        [$controller] = $this->downloadController('bl.docx', false);

        $this->expectException(AccessDeniedException::class);
        $controller->downloadModele(3);
    }

    /** @return iterable<string, array{string}> */
    public static function refusedPaths(): iterable
    {
        yield 'parent folder' => ['../dl-secret.txt'];
        yield 'parent folder through a subfolder' => ['sub/../../dl-secret.txt'];
        yield 'absolute path' => ['/etc/passwd'];
        yield 'folder' => ['sub'];
        yield 'missing' => ['missing.docx'];
        yield 'empty' => [''];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('refusedPaths')]
    public function testDownloadOfAFileOutsideTheTemplatesFolderIsNotFound(string $path): void
    {
        [$controller] = $this->downloadController($path);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
        $controller->downloadModele(3);
    }
}
