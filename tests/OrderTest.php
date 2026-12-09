<?php

namespace HighSolutions\TranslationManager\Tests;

use HighSolutions\TranslationManager\Deleter;
use HighSolutions\TranslationManager\Finder;
use HighSolutions\TranslationManager\Importer;
use HighSolutions\TranslationManager\KeyOrder;
use HighSolutions\TranslationManager\Models\Change;
use HighSolutions\TranslationManager\Models\KeyPosition;
use HighSolutions\TranslationManager\Models\Translation;
use HighSolutions\TranslationManager\Saver;

class OrderTest extends TestCase
{

    protected function defineEnvironment($app)
    {
        parent::defineEnvironment($app);

        $app['config']->set('translation-tool.content_groups', ['teacher' => ['files' => ['app']]]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->putLang('fi', 'app', $this->code('fi'));
        $this->putLang('en', 'app', $this->code('en'));
        app(Importer::class)->importAll();
    }

    /**
     * A lang file with numbered keys, which sort badly by their characters.
     */
    protected function code(string $locale, array $more = []): string
    {
        $lines = '';
        foreach ([1, 2, 9, 10, 11, ...$more] as $name) {
            $key = is_int($name) ? 'dictation_' . $name : $name;
            $lines .= "    '{$key}' => 'Text {$name} {$locale}',\n";
        }

        return "<?php\n\nreturn [\n{$lines}];\n";
    }

    /**
     * The file's keys as the grid lists them.
     *
     * @return string[]
     */
    protected function shown(): array
    {
        $filters = ['q' => '', 'status' => null, 'missing' => false, 'ai' => false, 'by' => null, 'in' => null];

        return array_map('strval', array_keys(app(Finder::class)->find(['fi', 'en'], ['fi', 'en'], $filters, 'app')['rows']['app'] ?? []));
    }

    /**
     * What: a file nobody has ordered lists its keys in natural order
     * (2 before 10); keys moved by hand stay where they were put; a key that
     * is added or comes with a deploy goes last; a deleted key leaves the
     * list and a restored one is back beside the same neighbour. None of it
     * touches a lang file, the texts waiting for a commit or the change log.
     * Where: KeyOrder::move() and KeyOrder::sort(), read through Finder::find().
     * Why: numbered keys must read in order without any hand work, and the
     * hand-made order is kept only in the database, so a deploy, a new key
     * or a delete must not scramble it, and saving it must leave nothing to
     * commit.
     */
    public function test_keys_list_in_natural_order_until_moved_and_new_keys_go_last()
    {
        $this->actingAs($this->user('admin'));
        $order = app(KeyOrder::class);
        $changes = Change::count();

        // Nobody has ordered the file: by name, the numbers read as numbers (by characters 10 and 11 would follow 1).
        $this->assertSame(['dictation_1', 'dictation_2', 'dictation_9', 'dictation_10', 'dictation_11'], $this->shown());

        $this->assertFalse($order->ordered('app'));
        $this->assertTrue($order->move('app', 'dictation_10', 'dictation_1'));
        $this->assertTrue($order->move('app', 'dictation_11', null));
        $this->assertTrue($order->ordered('app'));
        $this->assertSame(['dictation_11', 'dictation_1', 'dictation_10', 'dictation_2', 'dictation_9'], $this->shown());

        $this->assertSame($this->code('fi'), $this->lang('fi', 'app'));
        $this->assertSame($this->code('en'), $this->lang('en', 'app'));
        $this->assertSame(0, Translation::waiting()->count());
        $this->assertSame($changes, Change::count());

        // A key added in the tool and one a deploy brings: both after the placed keys, in natural order.
        app(Saver::class)->addKeys('app', ['new_10'], ['fi', 'en']);
        $this->putLang('fi', 'app', $this->code('fi', ['new_2']));
        $this->get('/translations');
        $this->assertSame(['dictation_11', 'dictation_1', 'dictation_10', 'dictation_2', 'dictation_9', 'new_2', 'new_10'], $this->shown());

        // A key that is not in the file, or a place after itself, moves nothing.
        $this->assertFalse($order->move('app', 'unknown', 'dictation_1'));
        $this->assertFalse($order->move('app', 'dictation_1', 'dictation_1'));

        // Deleted, the key is out of the list; the others can still be moved around it.
        app(Deleter::class)->delete('app', 'dictation_9');
        $this->assertTrue($order->move('app', 'dictation_1', 'dictation_2'));
        $this->assertSame(['dictation_11', 'dictation_10', 'dictation_2', 'dictation_1', 'new_2', 'new_10'], $this->shown());

        app(Deleter::class)->restore('app', 'dictation_9');
        $this->assertSame(['dictation_11', 'dictation_10', 'dictation_2', 'dictation_1', 'dictation_9', 'new_2', 'new_10'], $this->shown());

        // Back to the default: every key in natural order again.
        $order->reset('app');
        $this->assertSame(['dictation_1', 'dictation_2', 'dictation_9', 'dictation_10', 'dictation_11', 'new_2', 'new_10'], $this->shown());
    }

    /**
     * What: a translator sees the order an admin saved, gets no drag handle
     * and can't move a key or reset the order; a filtered page has no handle
     * for an admin either; an admin's reset brings the default order back.
     * Where: the routes POST and DELETE /order/{file}, and the file page.
     * Why: the order is shared by everyone who opens the file, so one
     * translator must not be able to rearrange it for all the others.
     */
    public function test_only_admins_change_the_order()
    {
        $admin = $this->user('admin');
        $saved = ['>dictation_2<', '>dictation_9<', '>dictation_1<', '>dictation_10<'];
        $default = ['>dictation_1<', '>dictation_2<', '>dictation_9<', '>dictation_10<'];

        $this->actingAs($admin)->postJson('/translations/order/app', ['key' => 'dictation_1', 'after' => 'dictation_9'])
            ->assertOk()->assertJson(['success' => true]);
        // A list in place of a key name is refused, not taken for "first".
        $this->postJson('/translations/order/app', ['key' => 'dictation_2', 'after' => ['dictation_9']])->assertStatus(422);
        $this->get('/translations/view/app')->assertOk()->assertSee('tm-move', false)->assertSeeInOrder($saved, false);
        $this->get('/translations/view/app?status=saved')->assertOk()->assertDontSee('tm-move', false)->assertSeeInOrder($saved, false);

        $this->actingAsTranslator($this->translator());
        $this->get('/translations/view/app')->assertOk()->assertDontSee('tm-move', false)->assertSeeInOrder($saved, false);
        $this->postJson('/translations/order/app', ['key' => 'dictation_2', 'after' => 'dictation_11'])->assertForbidden();
        $this->delete('/translations/order/app')->assertForbidden();
        $this->assertSame(['dictation_2', 'dictation_9', 'dictation_1', 'dictation_10', 'dictation_11'], KeyPosition::orderBy('position')->pluck('key')->all());

        $this->actingAsTranslator(null)->actingAs($admin)->delete('/translations/order/app')->assertRedirect();
        $this->assertSame(0, KeyPosition::count());
        $this->get('/translations/view/app')->assertOk()->assertSeeInOrder($default, false);
    }

    /**
     * What: each key shows its place in its file as a number from 1; the
     * number follows a move, has no gap for a deleted key, and stays the
     * same on a page that shows only some of the file's keys, for a
     * translator too.
     * Where: KeyOrder::numbers(), the file page and the search.
     * Why: people point at a row by its number, so an admin and a
     * translator must see the same number whatever filter each has on.
     */
    public function test_each_key_shows_its_place_in_the_file_as_a_number()
    {
        $this->actingAs($this->user('admin'));
        $order = app(KeyOrder::class);
        $cell = fn (int $number) => '<td class="tm-number" data-file="app">' . $number . '</td>';

        $this->assertSame(
            ['app|dictation_1' => 1, 'app|dictation_2' => 2, 'app|dictation_9' => 3, 'app|dictation_10' => 4, 'app|dictation_11' => 5],
            $order->numbers(['app']),
        );

        // Alone in a search, the key still has its number from the whole file.
        $this->get('/translations/search?q=dictation_10')->assertOk()->assertSee($cell(4), false)->assertDontSee($cell(1), false);

        $order->move('app', 'dictation_11', null);
        app(Deleter::class)->delete('app', 'dictation_2');
        $this->assertSame(
            ['app|dictation_11' => 1, 'app|dictation_1' => 2, 'app|dictation_9' => 3, 'app|dictation_10' => 4],
            $order->numbers(['app']),
        );

        $this->actingAsTranslator($this->translator());
        $this->get('/translations/view/app')->assertOk()->assertSeeInOrder([$cell(1), '>dictation_11<', $cell(2), '>dictation_1<', $cell(4), '>dictation_10<'], false);
    }

}
