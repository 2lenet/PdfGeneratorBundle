<?php

namespace Lle\PdfGeneratorBundle\Tests\Lib\Fixtures;

/** Minimal .docx files for the tests. */
final class DocxFactory
{
    public const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    public const REL = 'http://schemas.openxmlformats.org/package/2006/relationships';

    /**
     * @param string $body content of w:body
     * @param array<string, string> $parts other parts of the package (name → content), replacing those of the same name
     *
     * @return string content of the .docx
     */
    public static function bytes(string $body = '<w:p><w:r><w:t>Hello ${name}</w:t></w:r></w:p>', array $parts = []): string
    {
        $parts += [
            '[Content_Types].xml' => '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>',
            '_rels/.rels' => '<?xml version="1.0"?><Relationships xmlns="' . self::REL . '"/>',
            'word/document.xml' => '<?xml version="1.0"?><w:document xmlns:w="' . self::W . '"><w:body>' . $body . '</w:body></w:document>',
        ];

        $file = tempnam(sys_get_temp_dir(), 'docx');
        $zip = new \ZipArchive();
        $zip->open((string)$file, \ZipArchive::OVERWRITE);
        foreach ($parts as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        $bytes = (string)file_get_contents((string)$file);
        unlink((string)$file);

        return $bytes;
    }

    /** Relationships part with one relationship. */
    public static function relation(string $type, string $target, bool $external = true): string
    {
        return '<?xml version="1.0"?><Relationships xmlns="' . self::REL . '"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/'
            . $type . '" Target="' . $target . '"' . ($external ? ' TargetMode="External"' : '') . '/></Relationships>';
    }
}
