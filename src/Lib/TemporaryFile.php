<?php

namespace Lle\PdfGeneratorBundle\Lib;

/** Temporary files of the generation. */
final class TemporaryFile
{
    /**
     * Creates an empty file with an extension in the temporary folder and returns its path. The file is the one made
     * by tempnam() (unique, mode 0600) renamed: nothing is left behind under the name without extension.
     * The caller deletes it.
     */
    public static function create(string $extension = 'pdf'): string
    {
        $base = tempnam(sys_get_temp_dir(), 'tmp');
        if ($base === false) {
            throw new \RuntimeException('Cannot create a temporary file');
        }

        $file = $base . '.' . $extension;
        if (!@rename($base, $file)) {
            @unlink($base);

            throw new \RuntimeException('Cannot create a temporary file');
        }

        return $file;
    }
}
