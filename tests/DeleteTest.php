<?php

namespace HighSolutions\TranslationManager\Tests;

use HighSolutions\TranslationManager\Deleter;
use HighSolutions\TranslationManager\Files\LangFileException;
use HighSolutions\TranslationManager\Files\LangFiles;
use HighSolutions\TranslationManager\Importer;
use HighSolutions\TranslationManager\Models\Change;
use HighSolutions\TranslationManager\Models\Translation;
use HighSolutions\TranslationManager\Saver;
use Illuminate\Foundation\Auth\User;

class DeleteTest extends TestCase
{

    const FI = "<?php\n\nreturn [\n    // Greetings\n    'hello' => 'Hei',\n    'bye' => 'Heippa',\n];\n";
    const EN = "<?php\n\nreturn [\n    // Greetings\n    'hello' => 'Hello',\n    'bye' => 'Bye',\n];\n";

    protected function defineEnvironment($app)
    {
        parent::defineEnvironment($app);

        $app['config']->set('translation-tool.content_groups', ['teacher' => ['files' => ['app']]]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->putLang('fi', 'app', self::FI);
        $this->putLang('en', 'app', self::EN);
        app(Importer::class)->importAll();

        // One text waits for a commit; the others are as version control has them.
        app(Saver::class)->save('en', 'app', 'hello', 'Hi');
    }

    protected function without(string $code): string
    {
        return preg_replace("/^    'hello' => .*\n/m", '', $code);
    }

    /**
     * What: a deleted key leaves every language's lang file and the grid; a
     * deploy that brings it back gets it removed again on the next request;
     * a deploy without it means the removal is in version control, and a
     * key of that name in a later deploy is a new key that stays.
     * Where: Deleter::delete() and the Importer's rules for deleted rows,
     * through the RestoreTranslations middleware.
     * Why: version control holds the key until someone commits the removal,
     * so without this a deleted key would return with every deploy.
     */
    public function test_a_deleted_key_stays_gone_after_a_deploy()
    {
        app(Deleter::class)->delete('app', 'hello');

        $this->assertSame($this->without(self::FI), $this->lang('fi', 'app'));
        $this->assertSame($this->without(self::EN), $this->lang('en', 'app'));
        $this->assertSame(0, Translation::where('key', 'hello')->count());
        $this->assertSame(['en' => 'Hi', 'fi' => 'Hei'], Change::where('action', Change::ACTION_DELETE)->orderBy('locale')->pluck('old_value', 'locale')->all());

        // A deploy resets both files to what version control holds.
        $this->putLang('fi', 'app', self::FI);
        $this->putLang('en', 'app', self::EN);
        $this->actingAs(new User)->get('/translations');

        $this->assertSame($this->without(self::FI), $this->lang('fi', 'app'));
        $this->assertSame($this->without(self::EN), $this->lang('en', 'app'));
        $this->assertSame(0, Translation::where('key', 'hello')->count());
        $this->assertSame(2, Change::where('action', Change::ACTION_REMOVE)->count());

        // The next deploy brings the Finnish file without the key.
        $this->putLang('fi', 'app', $this->without(self::FI));
        $this->get('/translations');

        $waiting = Translation::onlyDeleted()->whereNotNull('base_value')->pluck('base_value', 'locale')->all();
        $this->assertSame(['en' => 'Hello'], $waiting);

        // After that, a key of that name in a deploy is a developer's new key, and it stays.
        $this->putLang('fi', 'app', str_replace("'Hei'", "'Terve'", self::FI));
        $this->get('/translations');

        $this->assertSame('Terve', app(LangFiles::class)->read('fi', 'app')['hello']);
        $this->assertSame(Translation::STATUS_SAVED, Translation::where('locale', 'fi')->where('key', 'hello')->value('status'));
    }

    /**
     * What: when a deploy brings a file without a deleted key, the change
     * log calls the line a removal in version control; a text that reached
     * version control keeps its own label.
     * Where: Change::labelKey() and the change log rows.
     * Why: the removal is logged with no new text, so under the label of a
     * committed text it reads as a text that the tool emptied.
     */
    public function test_the_change_log_names_a_removal_that_reached_version_control()
    {
        app(Deleter::class)->delete('app', 'hello');

        // A deploy brings the Finnish file without the key.
        $this->putLang('fi', 'app', $this->without(self::FI));
        $this->actingAs($this->user('admin'))->get('/translations');

        $removal = Change::where('action', Change::ACTION_COMMITTED)->sole();
        $this->assertSame(['fi', 'Hei', null], [$removal->locale, $removal->old_value, $removal->new_value]);
        $this->assertSame('committedRemoval', $removal->labelKey());
        $this->assertSame('committed', (new Change(['action' => Change::ACTION_COMMITTED, 'old_value' => 'Hei', 'new_value' => 'Hei']))->labelKey());

        // The tool wrote that line by itself, so the change log lists it when asked.
        $this->get('/translations/changes?all=1')->assertOk()->assertSee(trans('translation-tool::panel.actions.committedRemoval'));
    }

    /**
     * What: a restored key gets its text back in every language's file; a
     * text that waited for a commit waits again, an untouched one is saved.
     * Where: Deleter::restore().
     * Why: restoring is the only way back from a wrong delete, and a text
     * marked saved by mistake would be lost at the next deploy.
     */
    public function test_a_restored_key_gets_its_texts_back()
    {
        $deleter = app(Deleter::class);
        $deleter->delete('app', 'hello');
        $deleter->restore('app', 'hello');

        $files = app(LangFiles::class);
        $this->assertSame('Hei', $files->read('fi', 'app')['hello']);
        $this->assertSame('Hi', $files->read('en', 'app')['hello']);
        $this->assertStringContainsString('// Greetings', $this->lang('fi', 'app'));

        $rows = Translation::where('key', 'hello')->get()->keyBy('locale');
        $this->assertSame([Translation::STATUS_SAVED, null], [$rows['fi']->status, $rows['fi']->base_value]);
        $this->assertSame([Translation::STATUS_PUBLISHED, 'Hello'], [$rows['en']->status, $rows['en']->base_value]);
        $this->assertSame(0, Translation::onlyDeleted()->count());

        // The text that waits survives a deploy, like any other edit.
        $this->putLang('en', 'app', self::EN);
        $this->actingAs(new User)->get('/translations');
        $this->assertSame('Hi', $files->read('en', 'app')['hello']);
    }

    /**
     * What: a key deleted for good leaves the deleted keys and can't be
     * restored, yet a deploy that still brings it gets it removed again; its
     * last trace goes when a deploy comes without it.
     * Where: Deleter::purge() and the Importer's rules for purged rows.
     * Why: version control may still hold the key, and without a marker the
     * next deploy would bring a key back that an admin removed for good.
     */
    public function test_a_key_deleted_for_good_stays_gone_while_version_control_has_it()
    {
        $deleter = app(Deleter::class);
        $deleter->delete('app', 'hello');
        $deleter->purge('app', 'hello');

        $this->assertSame(0, Translation::onlyDeleted()->count());
        $this->assertSame(0, Translation::withDeleted()->where('key', 'hello')->whereNotNull('value')->count());

        try {
            $deleter->restore('app', 'hello');
            $this->fail('A key deleted for good was restored.');
        } catch (LangFileException $e) {
            $this->assertArrayNotHasKey('hello', app(LangFiles::class)->read('fi', 'app'));
        }

        // A deploy resets the Finnish file, then the next one brings it without the key.
        $this->putLang('fi', 'app', self::FI);
        $this->actingAs(new User)->get('/translations');
        $this->assertSame($this->without(self::FI), $this->lang('fi', 'app'));
        $this->assertSame(0, Translation::where('key', 'hello')->count());

        $this->putLang('fi', 'app', $this->without(self::FI));
        $this->get('/translations');
        $this->assertSame(['en'], Translation::withDeleted()->where('key', 'hello')->pluck('locale')->all());
    }

    /**
     * What: a translator who may edit the key can't delete it, open the
     * deleted keys or restore one, and nobody saves a text for a deleted key.
     * Where: the delete, deleted and undelete routes, and Saver::saveMany().
     * Why: a delete takes a text off every page that uses the key, and a
     * save from a page opened before the delete would bring half the key back.
     */
    public function test_only_admins_delete_and_restore()
    {
        $translator = $this->translator();

        $this->actingAsTranslator($translator)->postJson('/translations/delete/app', ['key' => 'bye'])->assertForbidden();
        $this->get('/translations/deleted')->assertForbidden();
        $this->assertSame(self::FI, $this->lang('fi', 'app'));

        $this->actingAsTranslator(null)->actingAs($this->user('admin'))
            ->postJson('/translations/delete/app', ['key' => 'bye'])->assertOk()->assertJson(['success' => true]);
        $this->get('/translations/deleted')->assertOk()->assertSee('Heippa');

        $this->actingAsTranslator($translator)->postJson('/translations/edit/app', ['name' => 'en|bye', 'value' => 'Goodbye'])
            ->assertJson(['success' => false, 'msg' => trans('translation-tool::panel.errors.deleted', ['key' => 'bye'])]);
        $this->post('/translations/undelete/app', ['key' => 'bye'])->assertForbidden();
        $this->post('/translations/purge/app', ['key' => 'bye'])->assertForbidden();
        $this->assertArrayNotHasKey('bye', app(LangFiles::class)->read('en', 'app'));
        $this->assertSame(2, Translation::onlyDeleted()->where('key', 'bye')->count());
    }

}
