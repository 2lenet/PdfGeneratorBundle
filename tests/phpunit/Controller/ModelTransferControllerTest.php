<?php

namespace Lle\PdfGeneratorBundle\Tests\Controller;

use Lle\PdfGeneratorBundle\Controller\ModelTransferController;
use Lle\PdfGeneratorBundle\Security\PdfModelRoles;
use Lle\PdfGeneratorBundle\Tests\Controller\Fixtures\ControllerContext;
use Lle\PdfGeneratorBundle\Transfer\ModelTransfer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Export and import of the templates: role, CSRF token, file, return address. */
class ModelTransferControllerTest extends TestCase
{
    private ?string $archive = null;

    protected function tearDown(): void
    {
        if ($this->archive !== null && is_file($this->archive)) {
            unlink($this->archive);
        }
    }

    private function controller(ModelTransfer $transfer, ControllerContext $context): ModelTransferController
    {
        $controller = new ModelTransferController($transfer, new class () implements TranslatorInterface {
            public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
            {
                return $id . ' ' . json_encode($parameters);
            }

            public function getLocale(): string
            {
                return 'en';
            }
        });
        $context->install($controller);

        return $controller;
    }

    private function upload(): UploadedFile
    {
        $this->archive = (string)tempnam(sys_get_temp_dir(), 'archive');
        file_put_contents($this->archive, 'PK');

        return new UploadedFile($this->archive, 'templates.zip', null, null, true);
    }

    public function testExportNeedsTheExportRole(): void
    {
        $transfer = $this->createMock(ModelTransfer::class);
        $transfer->expects($this->never())->method('export');
        $context = new ControllerContext([PdfModelRoles::SHOW, PdfModelRoles::IMPORT]);

        $this->expectException(AccessDeniedException::class);
        $this->controller($transfer, $context)->export($context->request());
    }

    public function testImportNeedsTheImportRole(): void
    {
        $transfer = $this->createMock(ModelTransfer::class);
        $transfer->expects($this->never())->method('import');
        $context = new ControllerContext([PdfModelRoles::EXPORT]);

        $this->expectException(AccessDeniedException::class);
        $this->controller($transfer, $context)->import($context->request('POST', ['_token' => ControllerContext::TOKEN]));
    }

    public function testImportWithoutAValidTokenIsRefused(): void
    {
        if (!ModelTransfer::isAvailable()) {
            $this->markTestSkipped('ext-zip needed');
        }
        $transfer = $this->createMock(ModelTransfer::class);
        $transfer->expects($this->never())->method('import');
        $context = new ControllerContext([PdfModelRoles::IMPORT]);

        $request = $context->request('POST', ['_token' => 'forged']);
        $request->files->set('archive', $this->upload());
        $this->controller($transfer, $context)->import($request);

        $this->assertCount(1, $context->flashes('danger'));
    }

    public function testImportWithoutFileIsRefused(): void
    {
        $transfer = $this->createMock(ModelTransfer::class);
        $transfer->expects($this->never())->method('import');
        $context = new ControllerContext([PdfModelRoles::IMPORT]);

        $this->controller($transfer, $context)->import($context->request('POST', ['_token' => ControllerContext::TOKEN]));

        $this->assertCount(1, $context->flashes('danger'));
    }

    public function testImportOfAnArchiveRefusedByTheTransferShowsTheReason(): void
    {
        $transfer = $this->createMock(ModelTransfer::class);
        $transfer->expects($this->once())->method('import')->willThrowException(new \InvalidArgumentException('Archive refused: x.php'));
        $context = new ControllerContext([PdfModelRoles::IMPORT]);

        $request = $context->request('POST', ['_token' => ControllerContext::TOKEN]);
        $request->files->set('archive', $this->upload());
        $this->controller($transfer, $context)->import($request);

        $this->assertStringContainsString('Archive refused: x.php', $context->flashes('danger')[0]);
    }

    public function testImportFailureDoesNotShowTheInternalError(): void
    {
        $transfer = $this->createMock(ModelTransfer::class);
        $transfer->method('import')->willThrowException(new \RuntimeException('SQLSTATE[HY000] secret detail'));
        $context = new ControllerContext([PdfModelRoles::IMPORT]);

        $request = $context->request('POST', ['_token' => ControllerContext::TOKEN]);
        $request->files->set('archive', $this->upload());
        $this->controller($transfer, $context)->import($request);

        $flashes = $context->flashes('danger');
        $this->assertCount(1, $flashes);
        $this->assertStringNotContainsString('SQLSTATE', $flashes[0]);
    }

    public function testImportGoesBackOnlyToTheSameSite(): void
    {
        $transfer = $this->createMock(ModelTransfer::class);
        $transfer->method('import')->willReturn(['models' => 1, 'files' => 1, 'ignored' => []]);
        $context = new ControllerContext([PdfModelRoles::IMPORT]);

        $request = $context->request('POST', ['_token' => ControllerContext::TOKEN], ['HTTP_REFERER' => 'https://app.example.com/pdfmodel/']);
        $request->files->set('archive', $this->upload());
        $response = $this->controller($transfer, $context)->import($request);
        $this->assertSame('https://app.example.com/pdfmodel/', $response->getTargetUrl());
        $this->assertCount(1, $context->flashes('success'));

        $request = $context->request('POST', ['_token' => ControllerContext::TOKEN], ['HTTP_REFERER' => 'https://evil.example.net/']);
        $request->files->set('archive', $this->upload());
        $this->assertSame('/', $this->controller($transfer, $context)->import($request)->getTargetUrl());
    }
}
