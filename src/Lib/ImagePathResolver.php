<?php

namespace Lle\PdfGeneratorBundle\Lib;

use Psr\Log\LoggerInterface;

/**
 * Local image named by a value of the data of a document (word_to_pdf image variable, crudit_report image parameter).
 * The value can come from a user: the file must be an image of the allowed extensions, in one of the allowed folders
 * (the project and lle_pdf_generator.image_dirs), and the path is resolved (symbolic links, "..") before being checked.
 * No URL nor stream wrapper.
 */
class ImagePathResolver
{
    public const EXTENSIONS = ['png', 'jpg', 'jpeg', 'gif', 'webp'];

    /** @var list<string> real paths of the allowed folders */
    private array $roots = [];

    /**
     * @param list<string> $roots allowed folders; none: no file is allowed
     */
    public function __construct(array $roots = [], private readonly ?LoggerInterface $logger = null)
    {
        foreach ($roots as $root) {
            $real = realpath($root);
            if ($real !== false && is_dir($real)) {
                $this->roots[] = rtrim($real, DIRECTORY_SEPARATOR);
            }
        }
    }

    /**
     * Real path of the image, or null if the value does not name an allowed image file.
     *
     * @param list<string> $extensions allowed extensions (lowercase)
     * @param string|null $base folder of the relative paths; without it, a relative path is relative to the current folder
     */
    public function resolve(string $path, array $extensions = self::EXTENSIONS, ?string $base = null): ?string
    {
        $real = $this->find($path, $extensions, $base);
        if ($real === null && $path !== '') {
            // the refusal is not visible in the document (the variable stays): leave a trace
            $this->logger?->warning('PDF generator: image refused (not an image file of an allowed folder, see lle_pdf_generator.image_dirs): ' . json_encode(mb_substr($path, 0, 200), JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES));
        }

        return $real;
    }

    /** @param list<string> $extensions */
    private function find(string $path, array $extensions, ?string $base): ?string
    {
        // empty, "\0", URL or stream wrapper (http:, phar:, file:, data:, php:…)
        if ($path === '' || str_contains($path, "\0") || preg_match('#^[a-z][a-z0-9+.\-]*:#i', $path)) {
            return null;
        }
        if ($base !== null && !str_starts_with($path, '/')) {
            $path = rtrim($base, '/') . '/' . $path;
        }

        $real = realpath($path);
        if ($real === false || !is_file($real) || !in_array(strtolower(pathinfo($real, PATHINFO_EXTENSION)), $extensions, true)) {
            return null;
        }
        foreach ($this->roots as $root) {
            if (str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
                return $real;
            }
        }

        return null;
    }
}
