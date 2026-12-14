<?php

namespace Lle\PdfGeneratorBundle\Tests\DependencyInjection;

use Lle\CredentialBundle\LleCredentialBundle;
use Lle\CruditBundle\LleCruditBundle;
use Lle\PdfGeneratorBundle\Credential\PdfModelCredentialWarmup;
use Lle\PdfGeneratorBundle\Crudit\Config\PdfModelCrudConfig;
use Lle\PdfGeneratorBundle\Controller\Crudit\PdfModelController;
use Lle\PdfGeneratorBundle\DependencyInjection\LlePdfGeneratorExtension;
use Lle\PdfGeneratorBundle\Form\Crudit\PdfModelType;
use Lle\PdfGeneratorBundle\Generator\CruditReportGenerator;
use Lle\PdfGeneratorBundle\Routing\CruditRouteLoader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/** The Crudit templates screen is loaded only if crudit-bundle is installed and the screen is not disabled. */
class CruditScreensTest extends TestCase
{
    /**
     * @param array<string, class-string> $bundles
     * @param array<string, mixed> $config
     */
    /** Images given by path: the project, and the folders of the configuration (relative to the project). */
    public function testImageRoots(): void
    {
        $container = $this->container([], ['image_dirs' => ['data/uploads', '/mnt/shared']]);

        $this->assertSame(['/project', '/project/data/pdfmodel', '/project/data/uploads', '/mnt/shared'], $container->getParameter('lle.pdf.image_roots'));
    }

    private function container(array $bundles, array $config = []): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', $bundles);
        $container->setParameter('kernel.project_dir', '/project');
        (new LlePdfGeneratorExtension())->load([$config], $container);

        return $container;
    }

    public function testWithoutCruditNothingIsLoaded(): void
    {
        $container = $this->container([]);

        $this->assertFalse($container->getParameter('lle.pdf.screens.enabled'));
        $this->assertFalse($container->hasDefinition(PdfModelCrudConfig::class));
        $this->assertFalse($container->hasDefinition(PdfModelController::class));
        $this->assertFalse($container->hasDefinition(PdfModelType::class));
        $this->assertTrue($container->hasDefinition(CruditRouteLoader::class));
        $this->assertCount(0, (new CruditRouteLoader(false))->load('.', CruditRouteLoader::TYPE));
    }

    public function testScreensCanBeDisabled(): void
    {
        $container = $this->container(['LleCruditBundle' => 'Lle\CruditBundle\LleCruditBundle'], ['screens' => ['enabled' => false]]);

        $this->assertFalse($container->getParameter('lle.pdf.screens.enabled'));
        $this->assertFalse($container->hasDefinition(PdfModelCrudConfig::class));
    }

    public function testWithCruditTheScreenIsLoaded(): void
    {
        if (!class_exists(LleCruditBundle::class)) {
            $this->markTestSkipped('crudit-bundle not installed');
        }

        $container = $this->container(['LleCruditBundle' => LleCruditBundle::class]);

        $this->assertTrue($container->getParameter('lle.pdf.screens.enabled'));
        $this->assertTrue($container->hasDefinition(PdfModelCrudConfig::class));
        $this->assertTrue($container->hasDefinition(PdfModelType::class));
        $this->assertTrue($container->getDefinition(PdfModelController::class)->hasTag('controller.service_arguments'));
    }

    public function testCruditReportIsDisabledByDefault(): void
    {
        $container = $this->container([]);

        $this->assertFalse($container->getParameter('lle.pdf.crudit.enabled'));
        $generator = $container->getDefinition(CruditReportGenerator::class);
        $this->assertFalse($generator->hasTag('lle.pdf.generator'));
        $this->assertFalse($generator->isAutoconfigured());
        $this->assertCount(0, (new CruditRouteLoader(false, false))->load('.', CruditRouteLoader::TYPE));
    }

    public function testCruditReportCanBeEnabled(): void
    {
        $container = $this->container([], ['crudit' => ['enabled' => true]]);

        $this->assertTrue($container->getParameter('lle.pdf.crudit.enabled'));
        $this->assertTrue($container->getDefinition(CruditReportGenerator::class)->hasTag('lle.pdf.generator'));
    }

    public function testWithoutCredentialBundleTheRolesAreNotRegistered(): void
    {
        $container = $this->container([]);

        $this->assertFalse($container->hasDefinition(PdfModelCredentialWarmup::class));
    }

    public function testWithCredentialBundleTheWarmupRegistersTheRoles(): void
    {
        $container = $this->container(['LleCredentialBundle' => LleCredentialBundle::class]);

        $this->assertTrue($container->getDefinition(PdfModelCredentialWarmup::class)->hasTag('credential.warmup'));
    }
}
