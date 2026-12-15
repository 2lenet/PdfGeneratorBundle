<?php

namespace Lle\PdfGeneratorBundle\Lib;

use Psr\Cache\CacheItemPoolInterface;

/**
 * Limit of the previews of the admin screen per user and per minute: a preview runs LibreOffice or Typst, which a user
 * with the show role could use to saturate the server. Fixed window kept in the application cache; best effort (two
 * simultaneous requests can both pass the last place), not a replacement for the limits of the web server.
 */
class PreviewThrottle
{
    public function __construct(
        private CacheItemPoolInterface $cache,
        private int $limit = 10,
        private int $window = 60,
    ) {
    }

    /**
     * Counts a preview of $user.
     *
     * @return int seconds to wait before the next preview, 0 if it is accepted
     */
    public function hit(string $user, ?int $now = null): int
    {
        if ($this->limit <= 0) {
            return 0;
        }

        $now ??= time();
        $slot = intdiv($now, $this->window);
        $item = $this->cache->getItem('lle_pdf_preview_' . hash('xxh128', $user) . '_' . $slot);
        $count = (int)$item->get();
        if ($count >= $this->limit) {
            return ($slot + 1) * $this->window - $now;
        }

        $this->cache->save($item->set($count + 1)->expiresAfter($this->window));

        return 0;
    }
}
