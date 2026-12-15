<?php

namespace Lle\PdfGeneratorBundle\Lib;

use PDFMerger as Base;
use setasign\Fpdi\Tcpdf\Fpdi;

class PdfMerger extends Base
{
    /** @var list<string> files made for this merge, deleted by cleanup() */
    private array $temporaryFiles = [];

    /**
     * Marks a file as made for this merge: it is deleted by cleanup(), at the latest when the merger is destroyed
     * (also when the generation fails before the merge).
     */
    public function track(string $file): void
    {
        $this->temporaryFiles[] = $file;
    }

    /** Deletes the tracked files. To call once the merge is written: the files can no longer be merged. */
    public function cleanup(): void
    {
        foreach ($this->temporaryFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        $this->temporaryFiles = [];
    }

    public function __destruct()
    {
        $this->cleanup();
    }

    public function toTcpdfFpdi(): Fpdi
    {
        $pdf = new Fpdi();

        $tmpFile = TemporaryFile::create();
        try {
            $this->merge('file', $tmpFile);
            $page = $pdf->setSourceFile($tmpFile);

            for ($p = 1; $p <= $page; $p++) {
                $pdf->AddPage('P');
                $pdf->useImportedPage($pdf->importPage($p));
            }
        } finally {
            unlink($tmpFile);
        }

        return $pdf;
    }
}
