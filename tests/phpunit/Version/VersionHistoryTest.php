<?php

namespace Lle\PdfGeneratorBundle\Tests\Version;

class VersionHistoryTest extends VersionTestCase
{
    public function testVersionsOfATemplateTheLastOneFirst(): void
    {
        $history = $this->history();
        $model = $this->model(7);
        $this->savedVersion($model, 1, 'first');
        $this->savedVersion($model, 2, 'second');
        $this->savedVersion($this->model(8), 1, 'other template');

        $versions = $history->versions($model);

        $this->assertSame([2, 1], array_map(fn ($version): int => (int)$version->getNumber(), $versions));
    }

    /** After an import, the id 7 may be another template: its history is not the one of this template. */
    public function testVersionsOfAnotherCodeWithTheSameIdAreNotShown(): void
    {
        $history = $this->history();
        $this->savedVersion($this->model(7, 'DEVIS'), 1, 'quote');

        $versions = $history->versions($this->model(7, 'FACTURE'));

        $this->assertSame([], $versions);
    }

    public function testCurrentVersionIsTheLastOneWithTheContentOfTheCurrentFile(): void
    {
        $history = $this->history();
        $model = $this->model(7)->setPath('bl.docx');
        $this->savedVersion($model, 1, 'first');
        $this->savedVersion($model, 2, 'second');
        $restored = $this->savedVersion($model, 3, 'first');
        $this->templateFile('bl.docx', 'first');

        $current = $history->currentVersion($model);

        $this->assertSame($restored->getId(), $current?->getId());
    }

    /** File saved by the designer, or brought by an import: no version is the current file. */
    public function testNoCurrentVersionWhenTheCurrentFileIsNotRecorded(): void
    {
        $history = $this->history();
        $model = $this->model(7)->setPath('bl.docx');
        $this->savedVersion($model, 1, 'uploaded');
        $this->templateFile('bl.docx', 'edited in the designer');

        $current = $history->currentVersion($model);

        $this->assertNull($current);
    }

    public function testNoCurrentVersionWithoutACurrentFile(): void
    {
        $history = $this->history();
        $model = $this->model(7)->setPath('App\Pdf\Invoice');
        $this->savedVersion($model, 1, 'uploaded');

        $current = $history->currentVersion($model);

        $this->assertNull($current);
    }
}
