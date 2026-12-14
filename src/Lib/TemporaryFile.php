<?php

namespace Lle\PdfGeneratorBundle\Lib;

/** Temporary files of the generation. */
final class TemporaryFile
{
    /**
     * Creates an empty file (mode 0600) with an extension in the temporary folder and returns its path. Nothing is
     * left behind under the name without extension. The caller deletes it.
     */
    public static function create(string $extension = 'pdf'): string
    {
        // the file with the extension is created exclusively (never replaces a file), then the one of tempnam() is
        // deleted; if another process got the same base name meanwhile, its file exists and we try again
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $base = tempnam(sys_get_temp_dir(), 'tmp');
            if ($base === false) {
                break;
            }

            $file = $base . '.' . $extension;
            $handle = @fopen($file, 'x');
            @unlink($base);
            if ($handle !== false) {
                fclose($handle);
                @chmod($file, 0600);

                return $file;
            }
        }

        throw new \RuntimeException('Cannot create a temporary file');
    }
}
