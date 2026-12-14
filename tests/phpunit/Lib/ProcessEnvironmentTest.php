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
}
