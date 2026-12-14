<?php

namespace Lle\PdfGeneratorBundle\Tests\Lib;

use Lle\PdfGeneratorBundle\Lib\ProcessEnvironment;
use PHPUnit\Framework\TestCase;

class ProcessEnvironmentTest extends TestCase
{
    public function testOnlyTheUsefulVariablesAreKept(): void
    {
        $env = ProcessEnvironment::minimal([
            'PATH' => '/usr/bin', 'HOME' => '/home/x', 'LANG' => 'fr_FR.UTF-8',
            'DATABASE_URL' => 'mysql://u:p@h/db', 'APP_SECRET' => 's', 'AWS_SECRET_ACCESS_KEY' => 'k',
        ]);

        $this->assertSame(['DATABASE_URL' => false, 'APP_SECRET' => false, 'AWS_SECRET_ACCESS_KEY' => false], $env);
    }

    public function testProxyVariablesAreKeptButNotTheOneAnHeaderCanSet(): void
    {
        $env = ProcessEnvironment::minimal(['HTTPS_PROXY' => 'http://proxy:3128', 'no_proxy' => 'localhost', 'SSL_CERT_FILE' => '/etc/ca.pem', 'HTTP_PROXY' => 'http://evil']);

        // HTTP_PROXY: in a CGI request, the "Proxy" header of the client (httpoxy)
        $this->assertSame(['HTTP_PROXY' => false], $env);
    }

    public function testTheVariablesOfEnvAreFilteredToo(): void
    {
        $_ENV['LLE_TEST_SECRET'] = 'x';
        try {
            $this->assertSame(false, ProcessEnvironment::minimal()['LLE_TEST_SECRET'] ?? null);
        } finally {
            unset($_ENV['LLE_TEST_SECRET']);
        }
    }
}
