<?php

namespace HighSolutions\TranslationManager\Tests;

use HighSolutions\TranslationManager\Importer;
use HighSolutions\TranslationManager\Sheets\SheetExporter;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SheetTest extends TestCase
{

    protected function defineEnvironment($app)
    {
        parent::defineEnvironment($app);

        $app['config']->set('translation-tool.content_groups', [
            'teacher' => ['label' => 'Teacher', 'files' => ['teacher'], 'keys' => ['mixed' => ['save']]],
            'student' => ['label' => 'Student', 'keys' => ['mixed' => ['task_*']]],
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['fi', 'en', 'de'] as $locale) {
            $this->putLang($locale, 'teacher', "<?php\n\nreturn ['title' => 'Title {$locale}', 'sum' => '=1+1'];\n");
            $this->putLang($locale, 'mixed', "<?php\n\nreturn ['save' => 'Save {$locale}', 'task_one' => 'Task {$locale}'];\n");
        }
        app(Importer::class)->importAll();
    }

    /**
     * What: a translator's download holds only the keys of their content
     * groups and the languages they may see, follows the page's filters, and
     * leaves only the language they translate open for typing.
     * Where: SheetController::download() and SheetExporter::build().
     * Why: the file leaves the tool, so it must hold exactly what the grid
     * would show that person; the hidden sheet is what an upload compares
     * against, so it may not hold more either.
     */
    public function test_a_download_holds_only_what_the_person_may_see_and_follows_the_filters()
    {
        $this->actingAsTranslator($this->translator(['en'], ['teacher']));

        $book = $this->download('/translations/sheet');
        $sheet = $book->getSheetByName(SheetExporter::SHEET);

        $this->assertSame([
            ['File', 'Key', 'fi (source)', 'en'],
            ['mixed', 'save', 'Save fi', 'Save en'],
            ['teacher', 'sum', '=1+1', '=1+1'],
            ['teacher', 'title', 'Title fi', 'Title en'],
        ], $sheet->toArray());

        // The hidden sheet repeats only the column an upload may change.
        $data = $book->getSheetByName(SheetExporter::DATA_SHEET);
        $this->assertSame(Worksheet::SHEETSTATE_HIDDEN, $data->getSheetState());
        $this->assertSame(['File', 'Key', 'en'], $data->toArray()[0]);
        $this->assertSame(['mixed', 'save', 'Save en'], $data->toArray()[1]);

        // The source column is locked, the translator's language is not.
        $this->assertTrue($sheet->getProtection()->getSheet());
        $this->assertNotSame(Protection::PROTECTION_UNPROTECTED, $sheet->getStyle('C2')->getProtection()->getLocked());
        $this->assertSame(Protection::PROTECTION_UNPROTECTED, $sheet->getStyle('D2')->getProtection()->getLocked());

        // One file with a search word, as the grid page's filters send them.
        $rows = $this->download('/translations/sheet?file=teacher&q=title')->getSheetByName(SheetExporter::SHEET)->toArray();
        $this->assertSame([['File', 'Key', 'fi (source)', 'en'], ['teacher', 'title', 'Title fi', 'Title en']], $rows);

        // Nothing to download outside the grant, and no file for a name that is not a lang file.
        $this->get('/translations/sheet?q=task_one')->assertRedirect()->assertSessionHasErrors();
        $this->get('/translations/sheet?file=' . urlencode('../teacher'))->assertNotFound();
    }

    /**
     * What: a text that starts with "=" is stored in the file as a string,
     * in the working sheet and in the hidden one.
     * Where: SheetExporter::line().
     * Why: translators can write any text, and a spreadsheet program would
     * run a formula cell on the next person's computer.
     */
    public function test_a_text_that_starts_like_a_formula_is_downloaded_as_text()
    {
        $book = $this->actingAs($this->user('admin'))->download('/translations/sheet?file=teacher&q=sum');

        foreach ([SheetExporter::SHEET, SheetExporter::DATA_SHEET] as $name) {
            $cell = $book->getSheetByName($name)->getCell('C2');

            $this->assertSame('=1+1', $cell->getValue());
            $this->assertSame(DataType::TYPE_STRING, $cell->getDataType());
            $this->assertFalse($cell->isFormula());
        }
    }

    /**
     * The spreadsheet a download answers with, read back from its bytes.
     */
    protected function download(string $url): Spreadsheet
    {
        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', SheetExporter::MIME);

        $path = $this->scratch . '/download.xlsx';
        file_put_contents($path, $response->streamedContent());

        return IOFactory::load($path);
    }

}
