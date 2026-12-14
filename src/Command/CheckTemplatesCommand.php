<?php

namespace Lle\PdfGeneratorBundle\Command;

use Lle\PdfGeneratorBundle\Entity\PdfModelInterface;
use Lle\PdfGeneratorBundle\Generator\CruditReportGenerator;
use Lle\PdfGeneratorBundle\Generator\PdfGenerator;
use Lle\PdfGeneratorBundle\Generator\TcpdfGenerator;
use Lle\PdfGeneratorBundle\Library\ModelFileChecker;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Checks the files of the existing templates with the rules of the upload (ModelFileChecker): extension, content, no
 * external reference. A template that fails would be refused at its next generation: run it before an update, and
 * after having removed the links (linked images, INCLUDEPICTURE fields…) from the documents.
 */
#[AsCommand(name: 'lle:pdf-generator:check-templates', description: 'Check the files of the existing templates (external references, content)')]
final class CheckTemplatesCommand extends Command
{
    public function __construct(
        protected PdfGenerator $pdfGenerator,
        protected ModelFileChecker $checker,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $folder = $this->pdfGenerator->getPath();

        $checked = 0;
        $problems = [];
        /** @var PdfModelInterface $model */
        foreach ($this->pdfGenerator->getRepository()->findAll() as $model) {
            $types = explode(',', (string)$model->getType());
            foreach (PdfGenerator::paths((string)$model->getPath()) as $k => $resource) {
                if (!PdfGenerator::isRelativePath($resource)) {
                    $problems[] = [$model->getCode(), $resource, 'path outside the templates folder'];

                    continue;
                }
                // only the files: the resource of a tcpdf template is a class name; the extension can be left out
                // (".docx" of word_to_pdf, ".template.json" of crudit_report)
                $file = $folder . $resource;
                foreach (['.docx', CruditReportGenerator::EXTENSION] as $extension) {
                    if (!is_file($file) && is_file($file . $extension)) {
                        $file .= $extension;
                    }
                }
                if (!is_file($file)) {
                    // the resource of a tcpdf template is a class name; any other type reads a file
                    $type = trim($types[$k] ?? $types[0]) ?: $this->pdfGenerator->getDefaultGenerator();
                    if ($type !== TcpdfGenerator::getName()) {
                        $problems[] = [$model->getCode(), $resource, 'file missing'];
                    }

                    continue;
                }

                $checked++;
                try {
                    $this->checker->check($file, basename($file));
                } catch (\InvalidArgumentException $e) {
                    $problems[] = [$model->getCode(), $resource, $e->getMessage()];
                }
            }
        }

        if ($problems === []) {
            $io->success($checked . ' file(s) checked, no problem.');

            return Command::SUCCESS;
        }

        $io->table(['Template', 'File', 'Problem'], $problems);
        $io->error(count($problems) . ' problem(s) in ' . $checked . ' file(s) checked.');

        return Command::FAILURE;
    }
}
