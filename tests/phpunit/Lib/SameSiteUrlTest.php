<?php

namespace Lle\PdfGeneratorBundle\Tests\Lib;

use Lle\PdfGeneratorBundle\Lib\SameSiteUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

class SameSiteUrlTest extends TestCase
{
    /** @return iterable<string, array{?string, bool}> */
    public static function urls(): iterable
    {
        yield 'path' => ['/pdfmodel/?page=2', true];
        yield 'same host and port' => ['https://app.example.com/pdfmodel/', true];
        yield 'host in capitals' => ['https://APP.example.com/x', true];
        yield 'default port written' => ['https://app.example.com:443/x', true];
        yield 'null' => [null, false];
        yield 'empty' => ['', false];
        yield 'other host' => ['https://evil.example.net/x', false];
        yield 'subdomain trick' => ['https://app.example.com.evil.net/x', false];
        yield 'other port' => ['https://app.example.com:8443/x', false];
        yield 'other scheme (port 80)' => ['http://app.example.com/x', false];
        yield 'user info' => ['https://app.example.com@evil.net/x', false];
        yield 'protocol relative' => ['//evil.net/x', false];
        yield 'backslash' => ['/\\evil.net', false];
        yield 'javascript' => ['javascript:alert(1)', false];
        yield 'control character' => ["/x\r\nSet-Cookie: a=b", false];
        yield 'space' => ['https://app.example.com/ x', false];
    }

    #[DataProvider('urls')]
    public function testCheck(?string $url, bool $accepted): void
    {
        $request = Request::create('https://app.example.com/pdfmodel/archive', 'POST');

        $this->assertSame($accepted ? $url : null, SameSiteUrl::check($request, $url));
    }

    public function testBackIsTheRefererOnThisSiteOrTheHome(): void
    {
        $request = Request::create('https://app.example.com/a', 'POST', server: ['HTTP_REFERER' => 'https://app.example.com/pdfmodel/?q=1']);
        $this->assertSame('https://app.example.com/pdfmodel/?q=1', SameSiteUrl::back($request));

        $request->headers->set('referer', 'https://evil.net/');
        $this->assertSame('/', SameSiteUrl::back($request));

        $request->headers->remove('referer');
        $this->assertSame('/', SameSiteUrl::back($request));
    }
}
