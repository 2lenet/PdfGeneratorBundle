<?php

namespace Lle\PdfGeneratorBundle\Tests\Lib;

use Lle\PdfGeneratorBundle\Lib\ImagePathResolver;
use PHPUnit\Framework\TestCase;

/** An image given by path (data of a document) stays in the allowed folders. */
class ImagePathResolverTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = (string)realpath(sys_get_temp_dir()) . '/image-path-' . uniqid();
        mkdir($this->dir . '/allowed/sub', 0o777, true);
        mkdir($this->dir . '/outside', 0o777, true);
        file_put_contents($this->dir . '/allowed/logo.png', 'png');
        file_put_contents($this->dir . '/allowed/sub/logo.PNG', 'png');
        file_put_contents($this->dir . '/allowed/notes.txt', 'text');
        file_put_contents($this->dir . '/outside/secret.png', 'png');
    }

    protected function tearDown(): void
    {
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($files as $file) {
            $file->isDir() && !$file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->dir);
    }

    private function resolver(): ImagePathResolver
    {
        return new ImagePathResolver([$this->dir . '/allowed']);
    }

    public function testImageOfAnAllowedFolder(): void
    {
        $this->assertSame($this->dir . '/allowed/logo.png', $this->resolver()->resolve($this->dir . '/allowed/logo.png'));
        $this->assertSame($this->dir . '/allowed/sub/logo.PNG', $this->resolver()->resolve($this->dir . '/allowed/sub/logo.PNG'));
    }

    public function testRelativePathIsRelativeToTheBase(): void
    {
        $this->assertSame($this->dir . '/allowed/sub/logo.PNG', $this->resolver()->resolve('sub/logo.PNG', ImagePathResolver::EXTENSIONS, $this->dir . '/allowed/'));
        $this->assertNull($this->resolver()->resolve('../outside/secret.png', ImagePathResolver::EXTENSIONS, $this->dir . '/allowed/'));
    }

    /** @return iterable<string, array{string}> */
    public static function refused(): iterable
    {
        yield 'outside the allowed folders' => ['outside/secret.png'];
        yield 'parent folder' => ['allowed/../outside/secret.png'];
        yield 'other folder of the disk' => ['/etc/passwd'];
        yield 'extension not allowed' => ['allowed/notes.txt'];
        yield 'missing file' => ['allowed/missing.png'];
        yield 'folder' => ['allowed/sub'];
        yield 'prefix of an allowed folder' => ['allowed-too/logo.png'];
    }

    /** @dataProvider refused */
    #[\PHPUnit\Framework\Attributes\DataProvider('refused')]
    public function testRefused(string $path): void
    {
        $path = str_starts_with($path, '/') ? $path : $this->dir . '/' . $path;
        // the folder allowed-too holds a real image: only its name looks like the allowed folder
        @mkdir($this->dir . '/allowed-too');
        file_put_contents($this->dir . '/allowed-too/logo.png', 'png');

        $this->assertNull($this->resolver()->resolve($path));
    }

    public function testSymbolicLinkToOutsideIsRefused(): void
    {
        symlink($this->dir . '/outside/secret.png', $this->dir . '/allowed/link.png');
        symlink($this->dir . '/outside', $this->dir . '/allowed/dir');

        $this->assertNull($this->resolver()->resolve($this->dir . '/allowed/link.png'));
        $this->assertNull($this->resolver()->resolve($this->dir . '/allowed/dir/secret.png'));
    }

    /** @return iterable<string, array{string}> */
    public static function wrappers(): iterable
    {
        yield 'file' => ['file://%s/allowed/logo.png'];
        yield 'http' => ['http://example.com/logo.png'];
        yield 'phar' => ['phar://%s/allowed/logo.png'];
        yield 'data' => ['data:image/png;base64,AAAA'];
        yield 'null byte' => ["%s/allowed/logo.png\0.txt"];
        yield 'empty' => [''];
    }

    /** @dataProvider wrappers */
    #[\PHPUnit\Framework\Attributes\DataProvider('wrappers')]
    public function testWrappersAreRefused(string $path): void
    {
        $this->assertNull($this->resolver()->resolve(str_replace('%s', $this->dir, $path)));
    }

    public function testWithoutFolderNothingIsAllowed(): void
    {
        $this->assertNull((new ImagePathResolver())->resolve($this->dir . '/allowed/logo.png'));
    }

    public function testExtensionsOfTheCaller(): void
    {
        file_put_contents($this->dir . '/allowed/logo.svg', '<svg/>');

        $this->assertNull($this->resolver()->resolve($this->dir . '/allowed/logo.svg'));
        $this->assertSame($this->dir . '/allowed/logo.svg', $this->resolver()->resolve($this->dir . '/allowed/logo.svg', ['svg']));
    }

    /** Deployer, Capistrano: the shared folders are links to a folder outside the release. */
    public function testFolderThatIsALinkToAnotherPlaceIsAllowedAsItIsResolved(): void
    {
        symlink($this->dir . '/outside', $this->dir . '/allowed/shared');
        $resolver = new ImagePathResolver([$this->dir . '/allowed/shared']);

        $this->assertSame($this->dir . '/outside/secret.png', $resolver->resolve($this->dir . '/allowed/shared/secret.png'));
        // only this folder, not what is around it
        $this->assertNull($resolver->resolve($this->dir . '/allowed/logo.png'));
    }

    public function testARefusalIsLogged(): void
    {
        $logger = new class () extends \Psr\Log\AbstractLogger {
            /** @var list<string> */
            public array $messages = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->messages[] = $level . ': ' . $message;
            }
        };
        $resolver = new ImagePathResolver([$this->dir . '/allowed'], $logger);

        $this->assertNotNull($resolver->resolve($this->dir . '/allowed/logo.png'));
        $this->assertNull($resolver->resolve($this->dir . '/outside/secret.png'));

        $this->assertCount(1, $logger->messages);
        $this->assertStringContainsString('warning: PDF generator: image refused', $logger->messages[0]);
        $this->assertStringContainsString('outside/secret.png', $logger->messages[0]);
    }
}
