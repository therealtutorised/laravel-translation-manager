<?php

namespace HighSolutions\TranslationManager\Tests;

use HighSolutions\TranslationManager\Files\Signatures;
use HighSolutions\TranslationManager\Importer;
use HighSolutions\TranslationManager\Models\Change;
use HighSolutions\TranslationManager\Models\Translation;
use HighSolutions\TranslationManager\Saver;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\DB;

class RestoreTest extends TestCase
{

    const GIT = "<?php\n\nreturn [\n    'hello' => 'Hei',\n    'bye' => 'Heippa',\n];\n";

    protected function setUp(): void
    {
        parent::setUp();

        $this->putLang('fi', 'app', self::GIT);
        app(Importer::class)->importAll();
        app(Saver::class)->save('fi', 'app', 'hello', 'Moi');
    }

    /**
     * What: after a deploy resets a lang file, the next request writes the
     * tool's text back and leaves the other lines alone.
     * Where: the RestoreTranslations middleware, on any request.
     * Why: texts that are not committed yet would otherwise vanish from the
     * site with every deploy.
     */
    public function test_a_reset_file_gets_the_tools_text_back_on_the_next_request()
    {
        $this->putLang('fi', 'app', self::GIT);

        $this->actingAs(new User)->get('/translations');

        $this->assertSame(str_replace("'Hei'", "'Moi'", self::GIT), $this->lang('fi', 'app'));
        $this->assertSame(Translation::STATUS_PUBLISHED, Translation::where('key', 'hello')->first()->status);
        $this->assertSame(1, Change::where('action', Change::ACTION_RESTORE)->count());
    }

    /**
     * What: when a deploy brings the tool's own text, the row is marked
     * saved; a later reset to the old text is then a developer's change.
     * Where: the RestoreTranslations middleware.
     * Why: this is how the tool learns that a text was committed, with no
     * button for a person to press too early.
     */
    public function test_a_deploy_that_brings_the_tools_text_marks_it_saved()
    {
        $this->putLang('fi', 'app', str_replace("'Hei'", "'Moi'", self::GIT));

        $this->actingAs(new User)->get('/translations');

        $row = Translation::where('key', 'hello')->first();
        $this->assertSame(Translation::STATUS_SAVED, $row->status);
        $this->assertNull($row->base_value);
    }

    /**
     * What: when another tool on the server rewrites a file that still holds
     * the tool's text, the row stays waiting for a commit.
     * Where: Importer::importChanged(deploy: false), which an application
     * calls after such a rewrite.
     * Why: read as a deploy, the rewrite would mark the text committed, and
     * the next real deploy would then lose it.
     */
    public function test_a_rewrite_that_is_not_a_deploy_keeps_the_text_waiting()
    {
        $this->putLang('fi', 'app', "<?php\n\nreturn array (\n  'bye' => 'Heippa',\n  'hello' => 'Moi',\n);\n");

        app(Importer::class)->importChanged(deploy: false);

        $row = Translation::where('key', 'hello')->first();
        $this->assertSame(Translation::STATUS_PUBLISHED, $row->status);
        $this->assertSame('Hei', $row->base_value);
        $this->assertSame(0, Change::where('action', Change::ACTION_COMMITTED)->count());
    }

    /**
     * What: a request with no changed lang file runs no query and writes no file.
     * Where: Importer::importChanged(), the check that runs on every request.
     * Why: it runs before every page of the application, so the idle case
     * must cost next to nothing.
     */
    public function test_an_unchanged_folder_costs_no_queries()
    {
        $before = $this->lang('fi', 'app');
        $modified = filemtime($this->scratch . '/lang/fi/app.php');

        DB::enableQueryLog();
        $count = app(Importer::class)->importChanged();

        $this->assertSame(0, $count);
        $this->assertSame([], DB::getQueryLog());
        $this->assertSame($before, $this->lang('fi', 'app'));
        $this->assertSame($modified, filemtime($this->scratch . '/lang/fi/app.php'));
    }

    /**
     * What: when the write-back after a deploy fails, admins see which file
     * failed on every page, the waiting list marks the text as not written,
     * and a request a minute later writes it once the file can be written.
     * Where: Importer::importChanged() with Files\Failures, the layout and
     * PageController::waiting().
     * Why: a failed write-back showed only in the server log and was not
     * tried again, while the waiting list still called the text written. A
     * copy of the files to version control then missed it.
     */
    public function test_a_failed_write_back_is_shown_and_tried_again()
    {
        $folder = $this->scratch . '/lang/fi';
        $stuck = trans('translation-tool::panel.import.stuck', ['files' => 'fi/app']);
        $mark = trans('translation-tool::panel.waiting.notWritten');
        $this->putLang('fi', 'app', self::GIT);
        chmod($folder, 0555);

        try {
            if (is_writable($folder)) {
                $this->markTestSkipped('This user writes to a read-only folder.');
            }

            $this->actingAs($this->user('admin'))->get('/translations')->assertOk()->assertSee($stuck);
            $this->get('/translations/waiting')->assertOk()->assertSee($mark);
            $this->assertSame(self::GIT, $this->lang('fi', 'app'));
        } finally {
            chmod($folder, 0777);
        }

        // Within the minute the file is left alone, so a file that stays broken costs little.
        $this->get('/translations')->assertSee($stuck);
        $this->assertSame(self::GIT, $this->lang('fi', 'app'));

        $this->travel(2)->minutes();
        $this->get('/translations')->assertOk()->assertDontSee($stuck);

        $this->assertSame(str_replace("'Hei'", "'Moi'", self::GIT), $this->lang('fi', 'app'));
        $this->assertSame(Translation::STATUS_PUBLISHED, Translation::where('key', 'hello')->first()->status);
        $this->get('/translations/waiting')->assertSee('Moi')->assertDontSee($mark);
    }

    /**
     * What: when the check of a file that a deploy rewrote fails before it
     * starts, the next try still treats the file as rewritten, so a text the
     * deploy brought is marked saved.
     * Where: Importer::importFiles(), which keeps the signature of a file
     * it could not check.
     * Why: tried again as an unchanged file, the text would wait for a commit
     * for good, though version control holds it.
     */
    public function test_a_file_that_could_not_be_read_is_still_a_deploy_on_the_next_try()
    {
        $path = $this->putLang('fi', 'app', str_replace("'Hei'", "'Moi'", self::GIT));
        chmod($path, 0000);

        try {
            if (is_readable($path)) {
                $this->markTestSkipped('This user reads a file without read permission.');
            }

            $this->actingAs($this->user('admin'))->get('/translations')->assertOk();
            $this->assertSame(Translation::STATUS_PUBLISHED, Translation::where('key', 'hello')->first()->status);
        } finally {
            chmod($path, 0644);
        }

        $this->travel(2)->minutes();
        $this->get('/translations')->assertOk();

        $row = Translation::where('key', 'hello')->first();
        $this->assertSame(Translation::STATUS_SAVED, $row->status);
        $this->assertSame(1, Change::where('action', Change::ACTION_COMMITTED)->count());
    }

    /**
     * What: opening the waiting list writes a waiting text into a file that
     * lacks it, also when the tool has no note of a change or a failure for
     * that file.
     * Where: PageController::waiting() and Importer::check().
     * Why: people copy the lang files to version control by this list, so
     * what it lists must be in the files at that moment.
     */
    public function test_the_waiting_list_checks_its_files_before_it_lists_them()
    {
        $path = $this->putLang('fi', 'app', self::GIT);
        $signatures = app(Signatures::class);
        $signatures->set('fi/app', Signatures::of($path));
        $signatures->save();

        $this->actingAs($this->user('admin'))->get('/translations');
        $this->assertSame(self::GIT, $this->lang('fi', 'app'));

        $this->get('/translations/waiting')->assertOk()->assertSee('Moi')->assertDontSee(trans('translation-tool::panel.waiting.notWritten'));
        $this->assertSame(str_replace("'Hei'", "'Moi'", self::GIT), $this->lang('fi', 'app'));
    }

}
