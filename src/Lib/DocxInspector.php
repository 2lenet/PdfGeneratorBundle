<?php

namespace Lle\PdfGeneratorBundle\Lib;

/**
 * References of a .docx that make the converter (LibreOffice, by unoserver) read a file or call an address: linked
 * image or object, external sub-document, fields that include another document (INCLUDETEXT, INCLUDEPICTURE, LINK,
 * IMPORT, DDE, DATABASE), embedded chunk (altChunk). A template has none: its images are inside the file.
 *
 * Hyperlinks are allowed (they are not read by the conversion), and so is the template attached by Word
 * (attachedTemplate, not loaded by LibreOffice).
 *
 * This is a safety net for the files that users send, not a sandbox: the conversion service must not reach the
 * network nor the files of the application either.
 */
final class DocxInspector
{
    private const WORD = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private const RELATIONSHIPS = 'http://schemas.openxmlformats.org/package/2006/relationships';

    /** Largest XML part read, in bytes. */
    public const MAX_PART_SIZE = 10 << 20;

    /** Results kept, by content of the file. */
    private const CACHE_SIZE = 64;

    /** @var array<string, list<string>> */
    private static array $inspected = [];

    /** Types of relationship allowed when the target is external. */
    private const ALLOWED_EXTERNAL = ['hyperlink', 'attachedTemplate'];

    private const FIELDS = '/^\s*"?(INCLUDETEXT|INCLUDEPICTURE|IMPORT|LINK|DDE|DDEAUTO|DATABASE)\b/i';

    /**
     * @return list<string> the references found, empty for a clean file
     *
     * @throws \InvalidArgumentException not a readable zip archive
     */
    public static function externalReferences(string $file): array
    {
        // a batch generates many documents from one template: a file is inspected once. The key is the content (a
        // date and a size are not enough: a file replaced within the same second keeps both)
        $hash = @hash_file('sha256', $file); // not MD5: two different files can be made with the same
        $key = $hash === false ? null : $hash;
        if ($key !== null && isset(self::$inspected[$key])) {
            return self::$inspected[$key];
        }

        $found = self::inspect($file);
        if ($key !== null) {
            if (count(self::$inspected) >= self::CACHE_SIZE) {
                array_shift(self::$inspected);
            }
            self::$inspected[$key] = $found;
        }

        return $found;
    }

    /** @return list<string> */
    private static function inspect(string $file): array
    {
        $zip = new \ZipArchive();
        if ($zip->open($file, \ZipArchive::RDONLY) !== true) {
            throw new \InvalidArgumentException('Not a readable .docx (zip archive)');
        }

        $found = [];
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string)$zip->getNameIndex($i);
                $rels = str_ends_with($name, '.rels');
                if (!$rels && !preg_match('#^word/[^/]+\.xml$#', $name)) {
                    continue;
                }
                $document = self::part($zip, $i, $name, $found);
                array_push($found, ...($rels ? self::relationships($name, $document) : self::fields($name, $document)));
            }
        } finally {
            $zip->close();
        }

        return array_values(array_unique($found));
    }

    /**
     * XML of a part, null if it is too big, has a DTD or is not XML (reported in $found: a document that cannot be
     * read cannot be said clean).
     *
     * @param list<string> $found
     */
    private static function part(\ZipArchive $zip, int $index, string $name, array &$found): ?\DOMDocument
    {
        $stream = $zip->getStreamIndex($index);
        $xml = $stream ? (string)stream_get_contents($stream, self::MAX_PART_SIZE + 1) : '';
        if ($stream) {
            fclose($stream);
        }

        // Word never writes a DTD: no entity to expand
        $document = null;
        if ($xml !== '' && strlen($xml) <= self::MAX_PART_SIZE && !preg_match('/<!(DOCTYPE|ENTITY)/i', $xml)) {
            $previous = libxml_use_internal_errors(true);
            try {
                $document = new \DOMDocument();
                if (!$document->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
                    $document = null;
                }
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($previous);
            }
        }
        if ($document === null && $xml !== '') {
            $found[] = $name . ': part that cannot be read (too big, DTD or invalid XML)';
        }

        return $document;
    }

    /** @return list<string> */
    private static function relationships(string $name, ?\DOMDocument $document): array
    {
        $found = [];
        foreach ($document?->getElementsByTagNameNS(self::RELATIONSHIPS, 'Relationship') ?? [] as $relation) {
            /** @var \DOMElement $relation */
            // a target with a scheme (file:, http:…) is external even if the mode is not said
            $external = strcasecmp($relation->getAttribute('TargetMode'), 'External') === 0
                || preg_match('#^\s*[a-z][a-z0-9+.\-]*:#i', $relation->getAttribute('Target')) === 1;
            if (!$external) {
                continue;
            }
            $type = basename(str_replace('\\', '/', $relation->getAttribute('Type')));
            if (!in_array($type, self::ALLOWED_EXTERNAL, true)) {
                $found[] = $name . ': external ' . $type . ' "' . mb_substr($relation->getAttribute('Target'), 0, 80) . '"';
            }
        }

        return $found;
    }

    /**
     * Fields and embedded chunks of a part of the document. The code of a field is rebuilt from all its pieces (a
     * name split in several runs, like INCLU + DETEXT, is the same field).
     *
     * @return list<string>
     */
    private static function fields(string $name, ?\DOMDocument $document): array
    {
        if ($document === null) {
            return [];
        }

        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('w', self::WORD);
        $found = [];

        if ($xpath->evaluate('count(//w:altChunk)') > 0) {
            $found[] = $name . ': embedded chunk (altChunk)';
        }

        // fields, in document order; $codes: code of the open fields (null: the code is complete)
        $codes = [];
        foreach ($xpath->query('//w:fldChar | //w:instrText | //w:fldSimple') ?: [] as $node) {
            /** @var \DOMElement $node */
            switch ($node->localName) {
                case 'fldSimple':
                    self::checkField($name, $node->getAttributeNS(self::WORD, 'instr'), $found);
                    break;
                case 'instrText':
                    if ($codes === []) {
                        self::checkField($name, (string)$node->textContent, $found);
                    } elseif (end($codes) !== null) {
                        $codes[array_key_last($codes)] .= $node->textContent;
                    }
                    break;
                default:
                    $type = $node->getAttributeNS(self::WORD, 'fldCharType');
                    if ($type === 'begin') {
                        $codes[] = '';
                    } elseif (($type === 'separate' || $type === 'end') && $codes !== []) {
                        $last = array_key_last($codes);
                        if ($codes[$last] !== null) {
                            self::checkField($name, $codes[$last], $found);
                            $codes[$last] = null;
                        }
                        if ($type === 'end') {
                            array_pop($codes);
                        }
                    }
            }
        }

        return $found;
    }

    /** @param list<string> $found */
    private static function checkField(string $name, string $code, array &$found): void
    {
        if (preg_match(self::FIELDS, $code, $matches)) {
            $found[] = $name . ': field ' . strtoupper($matches[1]);
        }
    }
}
