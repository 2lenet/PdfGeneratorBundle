<?php

namespace Lle\PdfGeneratorBundle\Library;

use Lle\PdfGeneratorBundle\Lib\DocxInspector;

/**
 * Rules of a template file sent by a user (form of the admin screen) or brought by an archive: .docx (word_to_pdf) or
 * .json (.template.json of crudit_report), 20 MB at most, with a content that matches the extension. A .docx has no
 * external reference (see DocxInspector): its conversion by LibreOffice would read them.
 */
class ModelFileChecker
{
    public const EXTENSIONS = ['docx', 'json'];

    public const MAX_SIZE = 20 << 20;

    /**
     * @param string $file file to check
     * @param string $name name to show in the messages, whose extension is checked
     *
     * @throws \InvalidArgumentException extension refused, file too big or content that does not match
     */
    public function check(string $file, string $name): void
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($extension, self::EXTENSIONS, true)) {
            throw new \InvalidArgumentException($name . ': extension refused (' . implode(', ', self::EXTENSIONS) . ')');
        }
        if (filesize($file) > self::MAX_SIZE) {
            throw new \InvalidArgumentException($name . ': file too big (' . (self::MAX_SIZE >> 20) . ' MB max)');
        }

        if ($extension === 'json') {
            if (!(json_decode((string)file_get_contents($file)) instanceof \stdClass)) {
                throw new \InvalidArgumentException($name . ': is not a valid JSON template (object expected)');
            }

            return;
        }

        $zip = new \ZipArchive();
        $valid = $zip->open($file, \ZipArchive::RDONLY) === true;
        $document = $valid && $zip->locateName('word/document.xml') !== false;
        if ($valid) {
            $zip->close();
        }
        if (!$document) {
            throw new \InvalidArgumentException($name . ': is not a valid .docx document');
        }

        $references = DocxInspector::externalReferences($file);
        if ($references !== []) {
            throw new \InvalidArgumentException($name . ': external reference refused (' . implode('; ', $references) . ')');
        }
    }
}
