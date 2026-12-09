<?php

namespace HighSolutions\TranslationManager\Tests;

use HighSolutions\TranslationManager\Deleter;
use HighSolutions\TranslationManager\Importer;
use HighSolutions\TranslationManager\Models\Change;
use HighSolutions\TranslationManager\Models\Translation;
use HighSolutions\TranslationManager\Saver;
use HighSolutions\TranslationManager\Sheets\SheetExporter;
use HighSolutions\TranslationManager\Sheets\SheetPlan;
use HighSolutions\TranslationManager\Sheets\SheetReader;
use HighSolutions\TranslationManager\Sheets\SheetRejected;
use HighSolutions\TranslationManager\Sheets\SheetStore;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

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
            $this->putLang($locale, 'teacher', "<?php\n\nreturn ['title' => 'Title {$locale}', 'sum' => '=1+1', 'greet' => 'Greet {$locale} :name'];\n");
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
            ['teacher', 'greet', 'Greet fi :name', 'Greet en :name'],
            ['teacher', 'sum', '=1+1', '=1+1'],
            ['teacher', 'title', 'Title fi', 'Title en'],
        ], $sheet->toArray());

        // The hidden sheet repeats the same texts and nothing more.
        $data = $book->getSheetByName(SheetExporter::DATA_SHEET);
        $this->assertSame(Worksheet::SHEETSTATE_HIDDEN, $data->getSheetState());
        $this->assertSame(['File', 'Key', 'fi', 'en'], $data->toArray()[0]);
        $this->assertSame(array_slice($sheet->toArray(), 1), array_slice($data->toArray(), 1));

        // The source column is locked, the translator's language is not.
        $this->assertTrue($sheet->getProtection()->getSheet());
        $this->assertNotSame(Protection::PROTECTION_UNPROTECTED, $sheet->getStyle('C2')->getProtection()->getLocked());
        $this->assertSame(Protection::PROTECTION_UNPROTECTED, $sheet->getStyle('D2')->getProtection()->getLocked());

        // One file with a search word, as the grid page's filters send them.
        $rows = $this->download('/translations/sheet?file=teacher&q=title')->getSheetByName(SheetExporter::SHEET)->toArray();
        $this->assertSame([['File', 'Key', 'fi (source)', 'en'], ['teacher', 'title', 'Title fi', 'Title en']], $rows);

        // The file's name says what it holds: a lang file, a search, or everything.
        $today = date('Y-m-d');
        $this->get('/translations/sheet?file=teacher&q=title')->assertDownload("translations_teacher_{$today}.xlsx");
        $this->get('/translations/sheet?q=title')->assertDownload("translations_search_{$today}.xlsx");
        $this->get('/translations/sheet')->assertDownload("translations_all_{$today}.xlsx");

        // Nothing to download outside the grant, and no file for a name that is not a lang file.
        $this->get('/translations/sheet?q=task_one')->assertRedirect()->assertSessionHasErrors();
        $this->get('/translations/sheet?file=' . urlencode('../teacher'))->assertNotFound();
    }

    /**
     * What: a text that starts with "=" is stored in the file as a string,
     * in the working sheet and in the hidden one, and an uploaded cell that
     * holds a real formula or an error value is refused.
     * Where: SheetExporter::line(), SheetReader::rows() and SheetPlan::make().
     * Why: translators can write any text, and a spreadsheet program would
     * run a formula cell on the next person's computer; a formula's result
     * is not a text anyone wrote.
     */
    public function test_a_formula_like_text_is_downloaded_as_text_and_a_formula_cell_is_refused()
    {
        $book = $this->actingAs($this->user('admin'))->download('/translations/sheet?file=teacher&q=sum');

        foreach ([SheetExporter::SHEET, SheetExporter::DATA_SHEET] as $name) {
            $cell = $book->getSheetByName($name)->getCell('C2');

            $this->assertSame('=1+1', $cell->getValue());
            $this->assertSame(DataType::TYPE_STRING, $cell->getDataType());
            $this->assertFalse($cell->isFormula());
        }

        // A formula, and the error value a broken formula leaves when it is pasted as a value.
        $upload = $this->upload('/translations/sheet', function ($sheet) {
            $sheet->setCellValueExplicit($this->at($sheet, 'teacher', 'title', 'en'), '=1+1', DataType::TYPE_FORMULA);
            $sheet->setCellValueExplicit($this->at($sheet, 'teacher', 'greet', 'en'), '#REF!', DataType::TYPE_ERROR);
        });
        $result = app(SheetPlan::class)->apply($upload);

        // The "=1+1" texts came back as the texts they are; only the two cells that are no texts are listed.
        $this->assertEqualsCanonicalizing([['title', SheetPlan::REFUSED, 'formula'], ['greet', SheetPlan::REFUSED, 'formula']], $this->listed($result['plan']));
        $this->assertSame(0, $result['saved']);
        $this->assertSame(['Title en', 'Greet en :name'], [$this->text('en', 'teacher', 'title'), $this->text('en', 'teacher', 'greet')]);
    }

    /**
     * What: a downloaded file with one changed cell saves only that text: in
     * the table, in the lang file and in the change log; uploading the same
     * file again changes nothing.
     * Where: SheetReader::read() and SheetPlan::apply(), through Saver::saveMany().
     * Why: this is the whole point of the spreadsheet, and a round trip that
     * touched any other text would overwrite work done in the tool.
     */
    public function test_an_upload_saves_only_the_cell_that_was_changed()
    {
        $this->actingAs($this->user('admin'));
        $files = [$this->lang('en', 'mixed'), $this->lang('fi', 'teacher'), $this->lang('de', 'teacher')];

        $upload = $this->upload('/translations/sheet', fn ($sheet) => $sheet->setCellValueExplicit($this->at($sheet, 'teacher', 'title', 'en'), 'New title', DataType::TYPE_STRING));
        $result = app(SheetPlan::class)->apply($upload);

        $this->assertSame([['title', SheetPlan::CHANGE, null]], $this->listed($result['plan']));
        $this->assertSame(1, $result['saved']);
        $this->assertSame('New title', $this->text('en', 'teacher', 'title'));
        $this->assertStringContainsString("'title' => 'New title'", $this->lang('en', 'teacher'));
        $this->assertStringContainsString("'greet' => 'Greet en :name'", $this->lang('en', 'teacher'));
        $this->assertSame($files, [$this->lang('en', 'mixed'), $this->lang('fi', 'teacher'), $this->lang('de', 'teacher')]);
        $this->assertSame([['en', 'title', 'Title en', 'New title', 'Admin']], Change::where('action', Change::ACTION_EDIT)->get()->map(fn ($c) => [$c->locale, $c->key, $c->old_value, $c->new_value, $c->user_name])->all());

        $again = app(SheetPlan::class)->apply($upload);
        $this->assertSame([[], 0], [$again['plan']['entries'], $again['saved']]);
    }

    /**
     * What: when the tool's text changed after the download, the changed
     * cell is not saved until the person chooses it; a choice counts only
     * for the tool's text the person saw; a cell the person never touched
     * keeps the tool's newer text without being listed.
     * Where: SheetPlan::make() and ::apply().
     * Why: a file can be out for days while others edit in the tool, and an
     * upload must never silently put an old text back.
     */
    public function test_a_text_both_sides_changed_waits_for_a_choice()
    {
        $this->actingAs($this->user('admin'));
        $upload = $this->upload('/translations/sheet', fn ($sheet) => $sheet->setCellValueExplicit($this->at($sheet, 'teacher', 'title', 'en'), 'My title', DataType::TYPE_STRING));

        // After the download the tool's texts move on, also a source text and one the person never touched.
        app(Saver::class)->save('en', 'teacher', 'title', 'Tool title');
        app(Saver::class)->save('en', 'mixed', 'save', 'Tool save');
        app(Saver::class)->save('fi', 'mixed', 'save', 'Tool save fi');

        $plan = app(SheetPlan::class)->make($upload);
        $this->assertSame([['title', SheetPlan::BOTH, null]], $this->listed($plan));
        $this->assertSame(['My title', 'Tool title'], [$plan['entries'][0]['mine'], $plan['entries'][0]['tool']]);
        $seen = $plan['entries'][0]['id'];

        // No choice, or the tool's text chosen: the tool's text stays.
        $this->assertSame([0, 1], array_values(array_intersect_key(app(SheetPlan::class)->apply($upload), ['saved' => 0, 'unchosen' => 0])));
        $this->assertSame([0, 1], array_values(array_intersect_key(app(SheetPlan::class)->apply($upload, [$seen => SheetPlan::TOOL]), ['saved' => 0, 'kept' => 0])));
        $this->assertSame('Tool title', $this->text('en', 'teacher', 'title'));

        // The tool's text changes once more: the choice made for the old one no longer counts.
        app(Saver::class)->save('en', 'teacher', 'title', 'Newer tool title');
        $this->assertSame(0, app(SheetPlan::class)->apply($upload, [$seen => SheetPlan::MINE])['saved']);
        $this->assertSame('Newer tool title', $this->text('en', 'teacher', 'title'));

        $now = app(SheetPlan::class)->make($upload)['entries'][0]['id'];
        $this->assertSame(1, app(SheetPlan::class)->apply($upload, [$now => SheetPlan::MINE])['saved']);
        $this->assertSame(['My title', 'Tool save'], [$this->text('en', 'teacher', 'title'), $this->text('en', 'mixed', 'save')]);
    }

    /**
     * What: a translator's upload saves nothing in the source language, in
     * a language outside their grant or for a key of another content group,
     * also when the hidden sheet is forged to claim those cells were
     * downloaded.
     * Where: SheetPlan::make().
     * Why: the file is edited outside the tool, so anything can be in it;
     * the person's own access must decide, never the file.
     */
    public function test_an_upload_never_saves_outside_the_persons_access()
    {
        $this->actingAsTranslator($this->translator(['en'], ['teacher']));
        $files = [$this->lang('fi', 'teacher'), $this->lang('de', 'teacher'), $this->lang('en', 'mixed')];

        $upload = $this->upload('/translations/sheet', function ($sheet, $data) {
            $title = $this->at($sheet, 'teacher', 'title', 'fi (source)');
            $row = (int) preg_replace('/\D/', '', $title);
            $last = $sheet->getHighestRow() + 1;

            // The source language, a language outside the grant, and a key of another content group.
            $sheet->setCellValue($title, 'Hacked fi');
            $sheet->fromArray([['de']], null, 'E1')->setCellValue("E{$row}", 'Hacked de');
            $sheet->fromArray([['mixed', 'task_one', 'Task fi', 'Hacked task']], null, "A{$last}");

            // The hidden sheet claims all three were downloaded with the tool's present texts.
            $data->fromArray([['de']], null, 'E1')->setCellValue("E{$row}", 'Title de');
            $data->fromArray([['mixed', 'task_one', 'Task fi', 'Task en']], null, "A{$last}");
        });
        $result = app(SheetPlan::class)->apply($upload);

        // Both cells of the other group's key are listed: a cell the person may not see is never compared with the tool's text.
        $this->assertEqualsCanonicalizing(
            [['title', SheetPlan::LEFT, 'source'], ['title', SheetPlan::LEFT, 'access'], ['task_one', SheetPlan::LEFT, 'access'], ['task_one', SheetPlan::LEFT, 'access']],
            $this->listed($result['plan']),
        );
        $this->assertSame(0, $result['saved']);
        $this->assertSame(['Title fi', 'Title de', 'Task en'], [$this->text('fi', 'teacher', 'title'), $this->text('de', 'teacher', 'title'), $this->text('en', 'mixed', 'task_one')]);
        $this->assertSame($files, [$this->lang('fi', 'teacher'), $this->lang('de', 'teacher'), $this->lang('en', 'mixed')]);
        $this->assertSame(0, Change::where('action', Change::ACTION_EDIT)->count());
    }

    /**
     * What: an uploaded text that drops the source text's placeholder is
     * refused with the reason, while another text of the same lang file is
     * saved; this holds for an admin's upload too.
     * Where: SheetPlan::make() and Saver::saveMany() with the strict checks.
     * Why: a missing placeholder breaks the page that fills it in, and an
     * admin usually uploads a file a translator filled in; one bad cell
     * must not throw away the rest of the work.
     */
    public function test_a_text_that_fails_the_checks_is_refused_and_the_rest_is_saved()
    {
        $this->actingAs($this->user('admin'));

        $upload = $this->upload('/translations/sheet', function ($sheet) {
            $sheet->setCellValueExplicit($this->at($sheet, 'teacher', 'greet', 'en'), 'Hello there', DataType::TYPE_STRING);
            $sheet->setCellValueExplicit($this->at($sheet, 'teacher', 'title', 'en'), 'Good title', DataType::TYPE_STRING);
        });
        $result = app(SheetPlan::class)->apply($upload);

        $this->assertEqualsCanonicalizing([['greet', SheetPlan::REFUSED, 'check'], ['title', SheetPlan::CHANGE, null]], $this->listed($result['plan']));
        $this->assertStringContainsString(':name', collect($result['plan']['entries'])->firstWhere('key', 'greet')['message']);
        $this->assertSame(1, $result['saved']);
        $this->assertSame(['Greet en :name', 'Good title'], [$this->text('en', 'teacher', 'greet'), $this->text('en', 'teacher', 'title')]);
        $this->assertStringContainsString("'greet' => 'Greet en :name'", $this->lang('en', 'teacher'));
    }

    /**
     * What: a file that is not a spreadsheet, a sheet without the File and
     * Key columns, and a sheet with more rows than the limit are refused
     * before any of their cells is looked at.
     * Where: SheetReader::read() and ::guard().
     * Why: the upload is the one place where the tool opens a file that
     * came from outside, and these checks are what keeps a wrong or huge
     * file from being parsed or half-imported.
     */
    public function test_a_file_that_is_not_a_readable_spreadsheet_is_refused()
    {
        $this->actingAs($this->user('admin'));
        $refusal = function (string $path) {
            try {
                app(SheetReader::class)->read($path);
            } catch (SheetRejected $e) {
                return $e->text();
            }

            return null;
        };

        file_put_contents($this->scratch . '/not.xlsx', "<?php\n\nreturn [];\n");
        $this->assertSame(trans('translation-tool::panel.sheet.errors.unreadable'), $refusal($this->scratch . '/not.xlsx'));

        $renamed = $this->edited('/translations/sheet', fn ($sheet) => $sheet->setCellValue('B1', 'Avain'));
        $this->assertSame(trans('translation-tool::panel.sheet.errors.headers'), $refusal($renamed));

        // Five keys and the header are more than three rows.
        $whole = $this->edited('/translations/sheet', fn () => null);
        config(['translation-tool.sheet.max_rows' => 3]);
        $this->assertSame(trans('translation-tool::panel.sheet.errors.rows', ['max' => 3]), $refusal($whole));
    }

    /**
     * What: an uploaded file changes nothing until its preview is confirmed;
     * only the person who uploaded it can open or confirm it; the confirm
     * saves only the rows the preview listed, and of the texts both sides
     * changed the ones the person chose; after that the upload is gone.
     * Where: SheetController::upload(), ::preview() and ::confirm(), with SheetStore.
     * Why: the preview is the person's only chance to see what a file from
     * outside would overwrite, and a kept upload holds one person's texts
     * and choices, so no one else may reach it by its address.
     */
    public function test_an_upload_is_saved_only_by_its_confirm_and_only_for_the_person_who_uploaded_it()
    {
        $this->actingAs($this->user('admin'));
        $path = $this->edited('/translations/sheet', function ($sheet) {
            $sheet->setCellValueExplicit($this->at($sheet, 'teacher', 'title', 'en'), 'New title', DataType::TYPE_STRING);
            $sheet->setCellValueExplicit($this->at($sheet, 'teacher', 'greet', 'en'), 'Hi :name', DataType::TYPE_STRING);
        });
        // The tool's text moves on after the download, so this row needs a choice.
        app(Saver::class)->save('en', 'teacher', 'greet', 'Tool hi :name');

        $response = $this->post('/translations/sheet', ['sheet' => new UploadedFile($path, 'filled.xlsx', SheetExporter::MIME, null, true)]);
        $response->assertRedirect()->assertSessionHasNoErrors();
        $preview = $response->headers->get('Location');
        $token = basename($preview);

        $this->get($preview)->assertOk()->assertSee('New title')->assertSee('Tool hi :name')->assertSee('name="rest"', false);
        $this->assertSame(['Title en', 'Tool hi :name'], [$this->text('en', 'teacher', 'title'), $this->text('en', 'teacher', 'greet')]);

        // Another admin has the address, but it is not their upload.
        $this->actingAs($this->user('admin', 2));
        $this->get($preview)->assertRedirect()->assertSessionHasErrors();
        $this->post($preview, ['rest' => SheetPlan::MINE])->assertRedirect()->assertSessionHasErrors();
        $this->assertSame('Title en', $this->text('en', 'teacher', 'title'));

        // The uploader confirms a list that showed only the row both sides changed: the change it did not show is not saved, and the upload stays.
        $this->actingAs($this->user('admin'));
        $ids = collect(app(SheetPlan::class)->make(app(SheetStore::class)->get($token))['entries'])->pluck('id', 'case');
        $this->post($preview, ['rest' => SheetPlan::MINE, 'seen' => $ids[SheetPlan::BOTH]])->assertOk()->assertSee(trans_choice('translation-tool::panel.sheet.result.unseen', 1));
        $this->assertSame(['Title en', 'Hi :name'], [$this->text('en', 'teacher', 'title'), $this->text('en', 'teacher', 'greet')]);

        // With the change in the list it is saved.
        $this->post($preview, ['seen' => $ids[SheetPlan::CHANGE]])->assertOk()->assertSee(trans_choice('translation-tool::panel.sheet.result.saved', 1));
        $this->assertSame('New title', $this->text('en', 'teacher', 'title'));
        $this->assertStringContainsString("'title' => 'New title'", $this->lang('en', 'teacher'));

        // Confirmed once: the kept file is removed, so a second confirm has nothing to save.
        $this->assertSame([], glob($this->scratch . '/storage/sheets/*.json'));
        $this->post($preview)->assertRedirect()->assertSessionHasErrors();
    }

    /**
     * What: an uploaded text for a deleted key is left out, also when the
     * delete stopped halfway and one language still has the key, while
     * another text of the same lang file is saved.
     * Where: SheetPlan::rows() and ::apply().
     * Why: a file can be downloaded before a key is deleted and uploaded
     * after; it must not bring the key back, and a save for a deleted key
     * is refused for its whole lang file, which would lose the other texts.
     */
    public function test_an_upload_does_not_bring_back_a_deleted_key()
    {
        $this->actingAs($this->user('admin'));
        $upload = $this->upload('/translations/sheet', function ($sheet) {
            $sheet->setCellValueExplicit($this->at($sheet, 'teacher', 'title', 'en'), 'New title', DataType::TYPE_STRING);
            $sheet->setCellValueExplicit($this->at($sheet, 'teacher', 'greet', 'en'), 'Hi :name', DataType::TYPE_STRING);
        });

        // Deleted after the download; in one language the delete is as if it never finished.
        app(Deleter::class)->delete('teacher', 'title');
        Translation::withDeleted()->where('locale', 'de')->where('group', 'teacher')->where('key', 'title')->update(['status' => Translation::STATUS_SAVED]);

        $result = app(SheetPlan::class)->apply($upload);

        $this->assertSame(['unknown'], array_values(array_unique(array_column(array_filter($result['plan']['entries'], fn ($entry) => $entry['key'] === 'title'), 'reason'))));
        $this->assertSame([1, []], [$result['saved'], $result['failed']]);
        $this->assertSame('Hi :name', $this->text('en', 'teacher', 'greet'));
        $this->assertSame(Translation::STATUS_DELETED, Translation::withDeleted()->where('locale', 'en')->where('group', 'teacher')->where('key', 'title')->value('status'));
        $this->assertStringNotContainsString("'title'", $this->lang('en', 'teacher'));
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

    /**
     * What the signed-in person downloads, changed by $edit as a spreadsheet program would, and read back as an upload.
     *
     * @param  callable(Worksheet, Worksheet): mixed  $edit  Gets the working sheet and the hidden one.
     */
    protected function upload(string $url, callable $edit): array
    {
        return app(SheetReader::class)->read($this->edited($url, $edit));
    }

    /**
     * The path of a downloaded file after $edit has changed it.
     */
    protected function edited(string $url, callable $edit): string
    {
        $book = $this->download($url);
        $edit($book->getSheetByName(SheetExporter::SHEET), $book->getSheetByName(SheetExporter::DATA_SHEET));

        $path = $this->scratch . '/upload.xlsx';
        (new Xlsx($book))->save($path);

        return $path;
    }

    /**
     * The cell of a key in the column with this header, such as "D4".
     */
    protected function at(Worksheet $sheet, string $file, string $key, string $header): string
    {
        $rows = $sheet->toArray(null, false, false, true);
        $column = array_search($header, $rows[1], true);

        foreach ($rows as $line => $row) {
            if ($row['A'] === $file && $row['B'] === $key) {
                return $column . $line;
            }
        }

        $this->fail("No row for {$file}.{$key}.");
    }

    /**
     * What a plan lists, in short: [key, case, reason] of every entry.
     */
    protected function listed(array $plan): array
    {
        return array_map(fn ($entry) => [$entry['key'], $entry['case'], $entry['reason']], $plan['entries']);
    }

    protected function text(string $locale, string $file, string $key): ?string
    {
        return Translation::where('locale', $locale)->where('group', $file)->where('key', $key)->value('value');
    }

}
