<?php

namespace Lle\PdfGeneratorBundle\Generator;

use Lle\PdfGeneratorBundle\Lib\DocxInspector;
use Lle\PdfGeneratorBundle\Lib\ImagePathResolver;
use Lle\PdfGeneratorBundle\Lib\PdfIterable;
use Lle\PdfGeneratorBundle\Exception\ModelNotFoundException;
use PhpOffice\PhpWord\Element\AbstractElement;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\TemplateProcessor;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\PropertyAccess\PropertyPathInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class WordToPdfGenerator extends AbstractPdfGenerator
{
    /** Largest PDF accepted from the conversion service, in bytes. */
    public const MAX_PDF_SIZE = 200 << 20;

    public function __construct(
        private PropertyAccessorInterface $propertyAccess,
        private HttpClientInterface $httpClient,
        private ParameterBagInterface $parameterBag,
        private ImagePathResolver $images,
    ) {
    }

    private function compile(iterable $params, TemplateProcessor $templateProcessor, array $options): void
    {
        $duplicate = [];

        foreach ($templateProcessor->getVariables() as $variable) {
            try {
                [$exp, $root, $var, $img] = $this->getPathVar($variable);

                if (isset($params[$exp[0]]) && $params[$exp[0]] instanceof PdfIterable) {
                    $iterator = $params[$exp[0]];

                    if (!isset($duplicate[$exp[0]])) {
                        $templateProcessor->cloneRow($variable, count($iterator));
                        $duplicate[$exp[0]] = true;
                    }

                    $i = 0;
                    foreach ($iterator as $item) {
                        if ($this->isImgPath($variable, $matches)) {
                            $iteratedVariable = '@img[' . $matches[1] . ']#' . ++$i . ($matches[2] ?? '');
                        } else {
                            $iteratedVariable = $variable . '#' . ++$i;
                        }
                        $this->setVar($templateProcessor, $iteratedVariable, $item, $var, $img);
                    }
                } else {
                    $this->setVar($templateProcessor, $variable, $params, ($var) ? $root . '.' . $var : $root, $img);
                }
            } catch (\Exception $e) {
                if (isset($options[PdfGenerator::OPTION_EMPTY_NOTFOUND_VALUE]) && $options[PdfGenerator::OPTION_EMPTY_NOTFOUND_VALUE]) {
                    $templateProcessor->setValue($variable, $params[$variable] ?? '');
                } else {
                    $templateProcessor->setValue($variable, $params[$variable] ?? $variable);
                }
            }
        }
    }

    private function wordToPdf(string $source, iterable $params, string $savePath, array $options): void
    {
        // the template, which a user may have sent, must not make LibreOffice read a file or call an address
        $references = DocxInspector::externalReferences($source);
        if ($references !== []) {
            throw new \RuntimeException('PDF GENERATOR ERROR: ' . basename($source) . ': external reference refused (' . implode('; ', $references) . ')');
        }

        $templateProcessor = new TemplateProcessor($source);

        $tmpFile = tempnam(sys_get_temp_dir(), 'tmp');
        if ($tmpFile === false) {
            throw new \RuntimeException('Cannot create a temporary file');
        }

        try {
            $this->compile($params, $templateProcessor, $options);
            $templateProcessor->saveAs($tmpFile);

            $response = $this->httpClient->request(
                'POST',
                $this->parameterBag->get('lle.pdf.unoserver'),
                [
                    'body' => file_get_contents($tmpFile),
                    'timeout' => 60,
                    'max_duration' => 300,
                    // a service that answers more than a document is cut
                    'on_progress' => static function (int $downloaded): void {
                        if ($downloaded > self::MAX_PDF_SIZE) {
                            throw new \RuntimeException('PDF GENERATOR ERROR: the conversion service answers more than ' . (self::MAX_PDF_SIZE >> 20) . ' MB');
                        }
                    },
                ]
            );
            $pdf = $response->getContent();
            if (!str_starts_with($pdf, '%PDF-')) {
                throw new \RuntimeException('PDF GENERATOR ERROR: the conversion service did not answer a PDF');
            }
            file_put_contents($savePath, $pdf);
        } finally {
            @unlink($tmpFile);
        }
    }

    public function getVariables(string $source): array
    {
        $templateProcessor = new TemplateProcessor($source);

        $res = [];

        foreach ($templateProcessor->getVariables() as $variable) {
            if (array_key_exists($variable, $res)) {
                $res[$variable]++;
            } else {
                $res[$variable] = 1;
            }
        }

        return $res;
    }

    public function generate(string $source, iterable $params, string $savePath, array $options = []): void
    {
        if (!file_exists($source)) {
            if (!file_exists($source . '.docx')) {
                throw new ModelNotFoundException($source . '(.docx) not found');
            } else {
                $source = $source . '.docx';
            }
        }

        $this->wordToPdf($source, $params, $savePath, $options);
    }

    public static function getName(): string
    {
        return 'word_to_pdf';
    }

    private function getPathVar(string $variable): array
    {
        if ($this->isImgPath($variable, $matches)) {
            $variable = $matches[1];
        }

        $exp = explode('.', $variable, 2);
        $root = '[' . $exp[0] . ']';
        $var = $exp[1] ?? null;

        return [$exp, $root, $var, null];
    }

    private function getImg(object|array $root, string|PropertyPathInterface $var, ?array $match): array
    {
        $value = (string)$this->propertyAccess->getValue($root, $var);

        // relative: in the templates folder; absolute: in the project or lle_pdf_generator.image_dirs
        $path = $this->images->resolve($value, [...ImagePathResolver::EXTENSIONS, 'bmp', 'tif', 'tiff'], $this->pdfPath);
        if ($path === null) {
            throw new \InvalidArgumentException('Image refused: not an image file of the templates folder, the project or lle_pdf_generator.image_dirs');
        }
        $img = ['path' => $path];

        if (isset($match[2])) {
            $img['width'] = $match[3];
            $img['height'] = $match[4];
        }

        return $img;
    }

    private function getValue(object|array $root, string|PropertyPathInterface $var): mixed
    {
        $value = null;

        if ($var) {
            $value = $this->propertyAccess->getValue($root, $var);
        }

        if ($value instanceof \DateTime) {
            $value = $value->format('d/m/Y');
        }

        return $value;
    }

    private function setVar(
        TemplateProcessor $templateProcessor,
        string $variable,
        array|object $root,
        string|PropertyPathInterface $var,
        ?array $match,
    ): void {
        if (mb_substr($variable, 0, 4, "UTF-8") === '@img') {
            $img = $this->getImg($root, $var, $match);

            $templateProcessor->setImageValue($variable, $img);
        } else {
            $value = $this->getValue($root, $var);


            if ($value instanceof AbstractElement) {
                $templateProcessor->setComplexBlock($variable, $value);
            } else {
                if (Settings::isOutputEscapingEnabled()) {
                    //Disabled to allow raw XML tags without double escpaing
                    Settings::setOutputEscapingEnabled(false);
                    $value1 = str_replace("\n", '</w:t><w:br/><w:t>', htmlspecialchars($value));
                    $templateProcessor->setValue($variable, $value1);
                    //Re-enable escaping so other values remain properly escaped
                    Settings::setOutputEscapingEnabled(true);
                } else {
                    $value1 = str_replace("\n", '</w:t><w:br/><w:t>', htmlspecialchars($value));
                    $templateProcessor->setValue($variable, $value1);
                }
            }
        }
    }

    private function isImgPath(string $path, ?array &$matches): false|int
    {
        return preg_match('#^@img\[([A-Za-z0-9\.\[\]]+)\](:(\d+)x(\d+))?$#', $path, $matches);
    }
}
