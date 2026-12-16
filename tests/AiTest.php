<?php

namespace HighSolutions\TranslationManager\Tests;

use HighSolutions\TranslationManager\Ai\AiException;
use HighSolutions\TranslationManager\Ai\Budget;
use HighSolutions\TranslationManager\Ai\ClaudeProvider;
use HighSolutions\TranslationManager\Ai\TranslationProvider;
use HighSolutions\TranslationManager\Importer;
use HighSolutions\TranslationManager\Models\Change;
use HighSolutions\TranslationManager\Models\Translation;
use HighSolutions\TranslationManager\Saver;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

class AiTest extends TestCase
{

    /** @var object  The fake provider: answers from $answers, keeps what it was sent in $sent. */
    protected $provider;

    protected function defineEnvironment($app)
    {
        parent::defineEnvironment($app);

        $app['config']->set('translation-tool.ai.key', 'test');
        $app['config']->set('translation-tool.content_groups', [
            'teacher' => ['files' => ['teacher']],
        ]);
        $app['config']->set('translation-tool.default_content_group', 'common');
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->putLang('fi', 'app', "<?php\n\nreturn ['hello' => 'Hei :name', 'bye' => 'Heippa', 'bold' => '<b>Moi</b>'];\n");
        $this->putLang('en', 'app', "<?php\n\nreturn ['hello' => 'Hello :name'];\n");
        $this->putLang('de', 'app', "<?php\n\nreturn [];\n");
        $this->putLang('fi', 'teacher', "<?php\n\nreturn ['title' => 'Otsikko'];\n");
        $this->putLang('en', 'teacher', "<?php\n\nreturn [];\n");
        $this->putLang('de', 'teacher', "<?php\n\nreturn [];\n");
        app(Importer::class)->importAll();

        $this->provider = new class implements TranslationProvider {
            public array $answers = [];
            public array $sent = [];

            public function translate(array $items, string $sourceLanguage, array $languageNames): array
            {
                $out = [];
                foreach ($items as $id => $item) {
                    $this->sent[] = $item;
                    foreach ($item['targets'] as $locale) {
                        if (isset($this->answers[$locale][$item['source']])) {
                            $out[$id][$locale] = $this->answers[$locale][$item['source']];
                        }
                    }
                }

                return $out;
            }
        };
        app()->instance(TranslationProvider::class, $this->provider);
    }

    /**
     * What: the AI button fills only texts that are missing, writes them into
     * the lang files at once with the AI mark and logs each one under the
     * person who ran it. A result that fails the translator checks is
     * refused and not written, also for an admin.
     * Where: POST /translations/ai/{file}, AiFiller and Saver::saveMany() with $ai.
     * Why: AI must never overwrite a person's translation, and machine
     * output must keep the source's placeholders and markup.
     */
    public function test_ai_fills_only_missing_texts_and_checks_them()
    {
        $this->provider->answers = [
            'en' => ['Hei :name' => 'Hi :name', 'Heippa' => 'Bye', '<b>Moi</b>' => '<b>Hi</b>'],
            'de' => ['Hei :name' => 'Hallo', 'Heippa' => 'Tschüss', '<b>Moi</b>' => '<b>Hallo</b>'],
        ];

        $response = $this->actingAs($this->user('admin'))->postJson('/translations/ai/app', ['locales' => ['en', 'de']]);

        $response->assertJson(['success' => true, 'filled' => 4, 'failed' => [], 'left' => 0]);
        $this->assertSame(['de|hello'], array_column($response->json('refused'), 'name'));

        // The existing English text was never sent, and stays.
        $this->assertSame(['de'], collect($this->provider->sent)->firstWhere('source', 'Hei :name')['targets']);
        $this->assertStringContainsString("'hello' => 'Hello :name'", $this->lang('en', 'app'));
        $this->assertStringContainsString("'bye' => 'Bye'", $this->lang('en', 'app'));
        $this->assertStringNotContainsString("'hello'", $this->lang('de', 'app'));

        $row = Translation::where('locale', 'de')->where('key', 'bye')->first();
        $this->assertTrue($row->ai);
        $this->assertSame(Translation::STATUS_PUBLISHED, $row->status);
        $this->assertSame(4, Change::where('action', Change::ACTION_AI)->where('user_name', 'Admin')->count());

        // A text written while the model was busy is left alone.
        $this->assertSame([], app(Saver::class)->saveMany('en', 'app', ['hello' => 'Hey :name'], null, true));
        $this->assertStringContainsString("'hello' => 'Hello :name'", $this->lang('en', 'app'));
    }

    /**
     * What: confirming clears the AI mark and logs it; editing an AI text
     * clears the mark too.
     * Where: POST /translations/confirm/{file} (Saver::confirm()) and POST /translations/edit/{file}.
     * Why: the mark tells everyone, and the developer committing the texts,
     * which machine translations nobody has read yet.
     */
    public function test_confirming_or_editing_clears_the_ai_mark()
    {
        $this->provider->answers = ['de' => ['Heippa' => 'Tschüss', 'Hei :name' => 'Hallo :name']];
        $this->actingAs($this->user('admin'));
        $this->postJson('/translations/ai/app', ['locales' => ['de'], 'keys' => ['bye', 'hello']])->assertJson(['filled' => 2]);

        // The grid marks the AI texts and offers Confirm; the filter finds them.
        $this->get('/translations/view/app')->assertOk()->assertSee('data-ai-name="de|bye"', false);
        $this->get('/translations/search?ai=1')->assertOk()->assertSee('data-ai-name="de|hello"', false);

        $this->postJson('/translations/confirm/app', ['names' => ['de|bye']])->assertJson(['success' => true, 'confirmed' => 1]);
        $this->post('/translations/edit/app', ['name' => 'de|hello', 'value' => 'Hallo, :name'])->assertJson(['success' => true]);

        $this->assertSame(0, Translation::where('ai', true)->count());
        $this->assertSame(1, Change::where('action', Change::ACTION_CONFIRM)->count());
        $this->assertSame('Tschüss', Translation::where('locale', 'de')->where('key', 'bye')->value('value'));
    }

    /**
     * What: an AI request and a confirm that lack their lists are refused
     * with the tool's own text, in the language of the pages.
     * Where: AiController::fill(), ::confirm() and ::messages().
     * Why: the application may have no validation lang file in that
     * language; the answer would then be a key such as
     * "validation.required".
     */
    public function test_a_bad_ai_request_is_answered_in_the_tools_own_words()
    {
        $this->actingAs($this->user('admin'));
        $text = trans('translation-tool::panel.grid.error');

        $this->postJson('/translations/ai/app', ['locales' => 'de'])->assertStatus(422)->assertJsonPath('errors.locales.0', $text);
        $this->postJson('/translations/confirm/app', [])->assertStatus(422)->assertJsonPath('errors.names.0', $text);
    }

    /**
     * What: a translator's AI run fills only their languages and content
     * groups, and they can't confirm outside them.
     * Where: AiFiller::pending() through Access::canEdit(), and AiController::confirm().
     * Why: grants decide what a translator changes; AI is one more way to change texts.
     */
    public function test_a_translator_fills_and_confirms_only_within_their_grant()
    {
        $this->provider->answers = ['en' => ['Otsikko' => 'Title', 'Heippa' => 'Bye'], 'de' => ['Otsikko' => 'Titel']];

        $this->actingAsTranslator($this->translator());
        $this->postJson('/translations/ai/teacher', ['locales' => ['en', 'de']])->assertJson(['filled' => 1]);
        $this->postJson('/translations/ai/app', ['locales' => ['en']])->assertJson(['filled' => 0]);

        $this->assertSame([['en', 'teacher', 'title']], Translation::where('ai', true)->get()->map(fn ($row) => [$row->locale, $row->group, $row->key])->all());

        Translation::create(['locale' => 'de', 'group' => 'teacher', 'key' => 'title', 'value' => 'Titel', 'ai' => true, 'status' => Translation::STATUS_PUBLISHED]);
        $this->postJson('/translations/confirm/teacher', ['names' => ['de|title']])->assertForbidden();
    }

    /**
     * What: when the model declines a whole batch, its texts come back as
     * refused, so the page skips them and goes on with the rest.
     * Where: AiFiller::fill() catching a batch AiException.
     * Why: otherwise one declined text would block its column on every click.
     */
    public function test_a_declined_batch_is_skipped_not_stuck()
    {
        app()->instance(TranslationProvider::class, new class implements TranslationProvider {
            public function translate(array $items, string $sourceLanguage, array $languageNames): array
            {
                throw new AiException('declined', batch: true);
            }
        });

        $response = $this->actingAs($this->user('admin'))->postJson('/translations/ai/app', ['locales' => ['de'], 'keys' => ['bye', 'bye']]);

        $response->assertJson(['success' => true, 'filled' => 0, 'refused' => [['name' => 'de|bye', 'msg' => 'declined']], 'left' => 0]);
        $this->assertSame(0, Translation::where('ai', true)->count());
    }

    /**
     * What: the Claude provider sends the model from the config, structured
     * output and the refusal fallback, and keeps only the pairs it asked for;
     * a declined batch becomes an error for the person, not a written text.
     * Where: ClaudeProvider::translate(), against a faked Messages API.
     * Why: beta changes the model in .env, and a stray or extra answer from
     * the model must never reach a lang file.
     */
    public function test_the_claude_provider_request_and_answer()
    {
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push(['stop_reason' => 'end_turn', 'content' => [
                ['type' => 'thinking', 'thinking' => ''],
                ['type' => 'text', 'text' => json_encode(['translations' => [
                    ['id' => 'k0', 'locale' => 'de', 'text' => 'Tschüss'],
                    ['id' => 'k0', 'locale' => 'fr', 'text' => 'Salut'],
                    ['id' => 'k9', 'locale' => 'de', 'text' => 'Extra'],
                ]])],
            ]])
            ->push(['stop_reason' => 'refusal', 'content' => []]),
        ]);
        $provider = new ClaudeProvider('key', 'some-model', 'A school app.');
        $items = ['k0' => ['source' => 'Heippa', 'context' => 'Bye', 'targets' => ['de']]];

        $this->assertSame(['k0' => ['de' => 'Tschüss']], $provider->translate($items, 'Finnish', ['de' => 'German']));

        Http::assertSent(fn (Request $request) => $request->hasHeader('x-api-key', 'key')
            && $request->hasHeader('anthropic-version', ClaudeProvider::API_VERSION)
            && $request->hasHeader('anthropic-beta', ClaudeProvider::FALLBACK_BETA)
            && $request['model'] === 'some-model'
            && $request['fallbacks'] === 'default'
            && $request['output_config']['format']['type'] === 'json_schema'
            && str_contains($request['system'][0]['text'], 'A school app.'));

        $this->expectException(AiException::class);
        $provider->translate($items, 'Finnish', ['de' => 'German']);
    }

    /**
     * The spending cap (Ai\Budget, used by ClaudeProvider): each answer's cost
     * is worked out from its token counts and added up, and once the day's
     * cap is used up the next request is refused without calling the API.
     */
    public function test_the_budget_refuses_once_the_day_is_spent()
    {
        Http::fake(['api.anthropic.com/*' => Http::response([
            'stop_reason' => 'end_turn',
            'usage' => ['input_tokens' => 100_000, 'output_tokens' => 50_000, 'cache_read_input_tokens' => 1_000_000],
            'content' => [['type' => 'text', 'text' => json_encode(['translations' => []])]],
        ])]);
        $budget = new Budget(config('translation-tool.storage_path'), 1.5, null, ['input' => 4, 'output' => 20, 'cache_read' => 0.2]);
        $provider = new ClaudeProvider('key', 'some-model', '', 150, $budget);
        $items = ['k0' => ['source' => 'Heippa', 'context' => null, 'targets' => ['de']]];

        $provider->translate($items, 'Finnish', ['de' => 'German']);
        $this->assertEqualsWithDelta(1.6, $budget->spent()['day'], 0.0001);

        try {
            $provider->translate($items, 'Finnish', ['de' => 'German']);
            $this->fail('The second request should be refused.');
        } catch (AiException $e) {
            $this->assertStringContainsString('1.5', $e->getMessage());
        }
        Http::assertSentCount(1);
    }

}
