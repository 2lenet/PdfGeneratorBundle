<?php

namespace Lle\PdfGeneratorBundle\Tests\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Lle\PdfGeneratorBundle\Controller\CruditDesignerController;
use Lle\PdfGeneratorBundle\Generator\CruditReportGenerator;
use Lle\PdfGeneratorBundle\Generator\PdfGenerator;
use Lle\PdfGeneratorBundle\Library\TemplateLibrary;
use Lle\PdfGeneratorBundle\Security\PdfModelRoles;
use Lle\PdfGeneratorBundle\Tests\Controller\Fixtures\ControllerContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/** Library of images and fonts served and fed by the designer: role, path, extension, upload. */
class CruditDesignerLibraryTest extends TestCase
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private string $dir;

    private string $outside;

    protected function setUp(): void
    {
        $base = sys_get_temp_dir() . '/lib-' . uniqid();
        $this->dir = $base . '/templates/';
        $this->outside = $base . '/secret.png';
        mkdir($this->dir . 'assets', 0o777, true);
        file_put_contents($this->dir . 'assets/logo.png', (string)base64_decode(self::PNG));
        file_put_contents($this->dir . 'assets/notes.txt', 'text');
        file_put_contents($this->dir . 'assets/.hidden.png', 'x');
        file_put_contents($this->outside, 'secret');
    }

    protected function tearDown(): void
    {
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname($this->dir), \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir(dirname($this->dir));
    }

    private function controller(ControllerContext $context): CruditDesignerController
    {
        $generator = $this->createStub(PdfGenerator::class);
        $generator->method('getPath')->willReturn($this->dir);

        $controller = new CruditDesignerController(
            $this->createStub(EntityManagerInterface::class),
            $generator,
            $this->createStub(CruditReportGenerator::class),
            new TemplateLibrary(),
            new ParameterBag(),
        );
        $context->install($controller);

        return $controller;
    }

    private function designer(): ControllerContext
    {
        return new ControllerContext([PdfModelRoles::DESIGNER]);
    }

    public function testLibraryFileIsServedWithProtectiveHeaders(): void
    {
        $response = $this->controller($this->designer())->library('assets/logo.png');

        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('sandbox', (string)$response->headers->get('Content-Security-Policy'));
    }

    public function testLibraryNeedsTheDesignerRole(): void
    {
        $this->expectException(AccessDeniedException::class);
        $this->controller(new ControllerContext([PdfModelRoles::SHOW]))->library('assets/logo.png');
    }

    /** @return iterable<string, array{string}> */
    public static function refusedPaths(): iterable
    {
        yield 'parent folder' => ['../secret.png'];
        yield 'parent folder through a subfolder' => ['assets/../../secret.png'];
        yield 'extension not of the library' => ['assets/notes.txt'];
        yield 'hidden file' => ['assets/.hidden.png'];
        yield 'folder' => ['assets'];
        yield 'missing' => ['assets/missing.png'];
    }

    #[DataProvider('refusedPaths')]
    public function testLibraryRefusesWhatIsNotAFileOfTheLibrary(string $path): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->controller($this->designer())->library($path);
    }

    public function testUploadNeedsTheDesignerRole(): void
    {
        $context = new ControllerContext([PdfModelRoles::SHOW]);

        $this->expectException(AccessDeniedException::class);
        $this->controller($context)->upload($context->request('POST'));
    }

    /** A form of another site cannot send a file: only the designer sets X-Requested-With. */
    public function testUploadWithoutTheAjaxHeaderIsRefused(): void
    {
        $context = $this->designer();
        $request = $context->request('POST');
        $request->files->set('file', $this->png());

        $this->assertSame(400, $this->controller($context)->upload($request)->getStatusCode());
        $this->assertFileDoesNotExist($this->dir . 'logo2.png');
    }

    public function testUploadOfAnImage(): void
    {
        $context = $this->designer();
        $request = $context->request('POST', [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        $request->files->set('file', $this->png());

        $response = $this->controller($context)->upload($request);

        $this->assertSame(201, $response->getStatusCode());
        $this->assertFileExists($this->dir . 'assets/logo2.png');
    }

    public function testUploadOfAScriptIsRefused(): void
    {
        $context = $this->designer();
        $request = $context->request('POST', [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        $script = (string)tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($script, '<?php echo 1;');
        $request->files->set('file', new UploadedFile($script, 'shell.php', null, null, true));

        $response = $this->controller($context)->upload($request);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertFileDoesNotExist($this->dir . 'shell.php');
        $this->assertFileDoesNotExist($this->dir . 'assets/shell.php');
    }

    private function png(): UploadedFile
    {
        $file = (string)tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($file, (string)base64_decode(self::PNG));

        return new UploadedFile($file, 'assets/logo2.png', null, null, true);
    }
}
