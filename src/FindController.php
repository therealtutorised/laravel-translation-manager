<?php

namespace HighSolutions\TranslationManager;

use HighSolutions\TranslationManager\Find\KeyCode;
use HighSolutions\TranslationManager\Http\FindMode;
use HighSolutions\TranslationManager\Models\Translation;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;

/**
 * Find mode: the switch, what the page script needs, and the page that shows
 * the texts an application page named by their codes.
 */
class FindController extends BaseController
{

    /** The most codes one page may ask for. */
    const LIMIT = 300;

    public function __construct(protected Service $service)
    {
    }

    /**
     * Switch find mode for this session: "texts", "keys", or anything else for off.
     */
    public function mode(Request $request)
    {
        $mode = (string) $request->input('mode');

        if (in_array($mode, FindMode::MODES, true)) {
            $request->session()->put(FindMode::SESSION, $mode);
        } else {
            $request->session()->forget(FindMode::SESSION);
        }

        return $request->expectsJson() ? ['success' => true, 'mode' => FindMode::chosen($request)] : redirect()->back();
    }

    /**
     * For the page script: the mode, a token for the switch and its texts in
     * the person's own language (the page itself may show another one).
     */
    public function ui(Request $request)
    {
        return response()->json([
            'mode' => FindMode::chosen($request),
            'csrf' => csrf_token(),
            'texts' => trans('translation-tool::panel.find.page'),
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * The texts behind a list of code numbers, in the order given: one text
     * opens alone, several as a grid. Keys outside the person's content
     * groups are counted, not shown. Admins get the deleted keys by name.
     */
    public function texts(Request $request, Finder $finder, Access $access)
    {
        $codes = $request->query('codes');
        $numbers = array_values(array_unique(array_filter(array_map('intval', explode(',', is_string($codes) ? $codes : '')))));
        $numbers = array_slice($numbers, 0, self::LIMIT);

        $found = [];
        $deleted = [];
        $unknown = 0;
        $hidden = 0;

        if ($numbers !== []) {
            // Two keys can share a number, however rarely: then both are shown.
            $byNumber = [];
            foreach (Translation::query()->select('group', 'key')->distinct()->toBase()->get() as $row) {
                $byNumber[KeyCode::number($row->group . '.' . $row->key)][] = [$row->group, $row->key];
            }

            $nameless = [];
            foreach ($numbers as $number) {
                if (!isset($byNumber[$number])) {
                    $nameless[] = $number;
                    continue;
                }

                foreach ($byNumber[$number] as $pair) {
                    if ($access->canUseKey($pair[0], $pair[1])) {
                        $found[] = $pair;
                    } else {
                        $hidden++;
                    }
                }
            }

            // Only admins are told which codes name no key or a deleted one; otherwise the count would answer guesses about other groups' keys.
            if ($access->isAdmin()) {
                $deleted = $this->deleted($numbers, $byNumber);
                $unknown = count(array_diff($nameless, array_column($deleted, 'number')));
            } else {
                $hidden += count($nameless);
            }
        }

        if (count($found) === 1 && count($numbers) === 1 && $deleted === []) {
            return redirect()->route('translation-manager.text', ['group' => $found[0][0], 'key' => $found[0][1]]);
        }

        $locales = $this->service->locales();
        // One query for all of them; it may bring a few other keys of the same files, which are left out below.
        $cells = [];
        if ($found !== []) {
            $query = Translation::whereIn('group', array_unique(array_column($found, 0)))
                ->whereIn('key', array_unique(array_column($found, 1)))->whereIn('locale', $this->service->allLocales());

            foreach ($query->get() as $cell) {
                $cells[$cell->group][$cell->key][$cell->locale] = $cell;
            }
        }

        // A key is listed when a language the person may see has it; only the shown languages get a column.
        $rows = [];
        $order = [];
        foreach ($found as [$group, $key]) {
            if (isset($cells[$group][$key]) && !isset($rows[$group][$key])) {
                $rows[$group][$key] = array_intersect_key($cells[$group][$key], array_flip($locales));
                $order[] = [$group, $key];
            }
        }

        return view('translation-tool::find', $this->service->page([
            'locales' => $locales,
            'rows' => $rows,
            'order' => $order,
            'conflicts' => $finder->conflictTexts($rows),
            'shown' => count($order),
            'deleted' => $deleted,
            'unknown' => $unknown,
            'hidden' => $hidden,
        ]));
    }

    /**
     * The deleted keys behind code numbers, in the order given. A key is
     * deleted when no language has it as a text any more; it can be restored
     * while a row keeps its text, as on the deleted keys page.
     *
     * @param  int[]  $numbers
     * @param  array<int, array<int, array{0: string, 1: string}>>  $alive  By code number: the keys that are texts.
     * @return array<int, array{number: int, file: string, key: string, restorable: bool}>
     */
    protected function deleted(array $numbers, array $alive): array
    {
        $wanted = array_flip($numbers);
        $keys = [];
        $rows = Translation::withDeleted()->whereIn('status', Translation::GONE)->select('group', 'key', 'status')->distinct()->toBase()->get();

        foreach ($rows as $row) {
            $number = KeyCode::number($row->group . '.' . $row->key);

            // A key that one language still has is a text: the grid shows it.
            if (!isset($wanted[$number]) || in_array([$row->group, $row->key], $alive[$number] ?? [], true)) {
                continue;
            }

            $name = $row->group . '|' . $row->key;
            $keys[$name] ??= ['number' => $number, 'file' => (string) $row->group, 'key' => (string) $row->key, 'restorable' => false];
            $keys[$name]['restorable'] = $keys[$name]['restorable'] || $row->status === Translation::STATUS_DELETED;
        }

        usort($keys, fn ($a, $b) => [$wanted[$a['number']], $a['file'], $a['key']] <=> [$wanted[$b['number']], $b['file'], $b['key']]);

        return $keys;
    }

}
