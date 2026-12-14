<?php

namespace Lle\PdfGeneratorBundle\Tests\Form;

use Lle\CruditBundle\Form\Type\FileType;
use Lle\PdfGeneratorBundle\DataModel\DataModelRegistry;
use Lle\PdfGeneratorBundle\Entity\PdfModel;
use Lle\PdfGeneratorBundle\Form\Crudit\PdfModelType;
use Lle\PdfGeneratorBundle\Generator\CruditReportGenerator;
use Lle\PdfGeneratorBundle\Generator\PdfGenerator;
use Lle\PdfGeneratorBundle\Tests\Lib\Fixtures\DocxFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\AbstractExtension;
use Symfony\Component\Form\Extension\HttpFoundation\HttpFoundationExtension;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * The file of a template sent with the form is checked: the form receives an UploadedFile from the Crudit field
 * (based on VichFileType), and an error keeps the template from being saved.
 */
class PdfModelTypeTest extends TestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        array_map('unlink', $this->files);
    }

    private function factory(): FormFactoryInterface
    {
        $generator = $this->createMock(PdfGenerator::class);
        $generator->method('getTypes')->willReturn(['word_to_pdf']);
        $generator->method('getDefaultGenerator')->willReturn('word_to_pdf');
        $registry = $this->createMock(DataModelRegistry::class);
        $registry->method('getChoices')->willReturn([]);

        // the Crudit field (VichFileType) without its services: the compound field and its transformer are the real ones
        $file = new class () extends FileType {
            public function __construct()
            {
            }

            protected function buildDeleteField(FormBuilderInterface $builder, array $options): void
            {
            }
        };
        $type = new PdfModelType($generator, $this->createMock(CruditReportGenerator::class), $registry);

        return Forms::createFormFactoryBuilder()
            ->addExtension(new HttpFoundationExtension())
            ->addExtension(new class ($type, $file) extends AbstractExtension {
                public function __construct(private PdfModelType $type, private FileType $file)
                {
                }

                public function hasType(string $name): bool
                {
                    return in_array($name, [PdfModelType::class, FileType::class], true);
                }

                public function getType(string $name): FormTypeInterface
                {
                    return $name === FileType::class ? $this->file : $this->type;
                }
            })
            ->getFormFactory();
    }

    private function upload(string $content, string $name): UploadedFile
    {
        $path = (string)tempnam(sys_get_temp_dir(), 'upload');
        file_put_contents($path, $content);
        $this->files[] = $path;

        return new UploadedFile($path, $name, null, null, true);
    }

    /** @return array{\Symfony\Component\Form\FormInterface<PdfModel|null>, PdfModel} */
    private function submit(UploadedFile $file): array
    {
        $model = new PdfModel();
        $form = $this->factory()->create(PdfModelType::class, $model);
        $form->submit(['code' => 'BL', 'libelle' => 'Delivery', 'file' => ['file' => $file]]);

        return [$form, $model];
    }

    public function testValidFileIsAccepted(): void
    {
        [$form, $model] = $this->submit($this->upload(DocxFactory::bytes(), 'bl.docx'));

        $this->assertTrue($form->isValid(), (string)$form->getErrors(true));
        $this->assertInstanceOf(UploadedFile::class, $model->getFile());
    }

    public function testRefusedExtensionIsAnErrorOfTheFileField(): void
    {
        [$form] = $this->submit($this->upload('<?php system($_GET[0]);', 'shell.php'));

        $this->assertFalse($form->isValid());
        $this->assertCount(1, $form->get('file')->getErrors());
        $this->assertStringContainsString('extension refused', $form->get('file')->getErrors()[0]->getMessage());
    }

    public function testDocxWithAnExternalReferenceIsAnErrorOfTheFileField(): void
    {
        $docx = DocxFactory::bytes('', ['word/_rels/document.xml.rels' => DocxFactory::relation('image', 'file:///etc/passwd')]);

        [$form] = $this->submit($this->upload($docx, 'bl.docx'));

        $this->assertFalse($form->isValid());
        $this->assertStringContainsString('external reference refused', $form->get('file')->getErrors()[0]->getMessage());
    }
}
