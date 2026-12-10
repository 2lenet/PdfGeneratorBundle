<?php

namespace Lle\PdfGeneratorBundle\Tests\Version;

use Lle\PdfGeneratorBundle\Entity\PdfModelInterface;
use Lle\PdfGeneratorBundle\Repository\PdfModelVersionRepository;

/** Versions repository whose next numbers can be outdated, as when another upload saves its version meanwhile. */
class StaleNumberRepository extends PdfModelVersionRepository
{
    /** @var list<int> numbers returned first by nextNumber(), before the real ones */
    public array $staleNumbers = [];

    public function nextNumber(PdfModelInterface $model): int
    {
        return array_shift($this->staleNumbers) ?? parent::nextNumber($model);
    }
}
