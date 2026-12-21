<?php

namespace HighSolutions\TranslationManager;

use HighSolutions\TranslationManager\Files\Failures;
use HighSolutions\TranslationManager\Files\LangFiles;
use HighSolutions\TranslationManager\Manager;
use HighSolutions\TranslationManager\Models\Translation;
use Illuminate\Support\Carbon;

class Service
{

	var $manager;

	public function __construct()
	{
		$this->manager = app()->make(Manager::class);
	}

	public function getGroup($route)
	{
        // Decoded, so file names with letters like "ä" are found.
        $prefix = trim((string) config('translation-tool.route.prefix'), '/');
        $path = \Request::decodedPath();

        return substr($path, strlen(ltrim($prefix . '/' . $route, '/')));
	}

    /**
     * A file name from the request, only when such a lang file exists.
     */
    public function existingGroup($route)
    {
        $group = $this->getGroup($route);
        abort_unless(app(LangFiles::class)->groupExists($group), 404);

        return $group;
    }

    public function loadLocales()
    {
        return app(Access::class)->locales($this->manager->loadLocales(), app(LangFiles::class)->sourceLocale());
    }

    /**
     * Every language the person may see, in order: the source, the reference language, the rest.
     *
     * @return string[]
     */
    public function allLocales()
    {
        $source = app(LangFiles::class)->sourceLocale();
        $reference = app(Access::class)->grant()?->reference_locale;
        $locales = $this->loadLocales();

        usort($locales, fn ($a, $b) => [$a !== $source, $a !== $reference, $a] <=> [$b !== $source, $b !== $reference, $b]);

        return $locales;
    }

    /**
     * The languages shown, in the same order: the ones the person has
     * chosen in the top bar out of those they may see.
     *
     * @return string[]
     */
    public function locales()
    {
        return app(ShownLocales::class)->narrow($this->allLocales());
    }

    /**
     * The languages of a grid with these filters. A list of conflicts
     * shows every language the person may see, so a hidden language hides
     * no conflict.
     *
     * @return string[]
     */
    public function gridLocales(array $filters)
    {
        return $filters['status'] === Translation::STATUS_CONFLICT ? $this->allLocales() : $this->locales();
    }

    /**
     * Files by content group, only those the user may see. A file whose keys
     * sit in several groups shows up under each of them.
     *
     * @return array<string, array{label: string, files: array<int, array{file: string, label: string, in: ?string, highlight: bool}>}>  "" holds keys no group claims
     */
    public function menu()
    {
        $access = app(Access::class);
        $contentGroups = app(ContentGroups::class);
        $labels = $contentGroups->labels();
        $granted = $access->isAdmin() ? array_keys($labels) : ($access->grant()?->content_groups ?? []);

        $files = Translation::query()->select('group')->distinct()->orderBy('group');
        if ($excluded = $this->manager->getConfig('exclude_groups')) {
            $files->whereNotIn('group', $excluded);
        }

        // Files with texts that wait for a commit or a decision, per content group.
        $highlighted = [];
        foreach (Translation::where('status', '!=', Translation::STATUS_SAVED)->select('group', 'key')->distinct()->toBase()->get() as $row) {
            $highlighted[$row->group . '|' . $contentGroups->of($row->group, $row->key)] = true;
        }

        $menu = [];
        foreach ($labels as $name => $label) {
            $menu[$name] = ['label' => $label, 'files' => []];
        }
        $menu[''] = ['label' => trans('translation-tool::panel.menu.other'), 'files' => []];

        foreach ($files->pluck('group') as $file) {
            $groups = $contentGroups->inFile($file);

            // Keys no group claims are for admins only.
            if ($access->isAdmin() && ($contentGroups->ofFile($file) === null)) {
                $groups[] = '';
            }

            // A file split over several groups opens with only that group's keys.
            $mixed = count($groups) > 1;

            foreach ($groups as $group) {
                if ($group !== '' && !in_array($group, $granted, true)) {
                    continue;
                }

                $menu[$group]['files'][] = [
                    'file' => $file,
                    'label' => $this->fileLabel($file),
                    'in' => $mixed ? ($group === '' ? Finder::NO_GROUP : $group) : null,
                    'highlight' => isset($highlighted[$file . '|' . $group]),
                ];
            }
        }

        return array_filter($menu, fn ($group) => $group['files'] !== []);
    }

    /**
     * A file's readable name from the `file_labels` setting, or the file name.
     */
    public function fileLabel($file)
    {
        return $this->manager->getConfig('file_labels')[$file] ?? $file;
    }

    public function getConfig($key)
    {
    	return $this->manager->getConfig($key);
    }

    public function add($group, $keys)
    {
		$keys = array_filter(array_map('trim', explode("\n", $keys)));

        // Translators add keys only to their own content groups.
        $access = app(Access::class);
        foreach($keys as $key) {
            abort_unless($access->canUseKey($group, $key), 403);
        }

        foreach($keys as $key) {
            if($group) {
                $this->manager->missingKey('*', $group, $key);
            }
        }
    }

    /**
     * Save one text and write it into its lang file. Returns the row's status.
     *
     * @throws \HighSolutions\TranslationManager\Files\LangFileException
     */
    public function edit($group, $name, $value)
    {
		[$locale, $key] = $this->splitName($group, $name);

        return app(Saver::class)->save($locale, $group, $key, (string) $value);
    }

    /**
     * Settle a conflict by keeping the file's text or the tool's. Returns the
     * status afterwards, or null when the row is gone.
     *
     * @throws \HighSolutions\TranslationManager\Files\LangFileException
     */
    public function resolve($group, $name, $keep, $value)
    {
        [$locale, $key] = $this->splitName($group, $name);

        return app(Saver::class)->resolve($locale, $group, $key, $keep === 'file', $value === null ? null : (string) $value);
    }

    /**
     * "locale|key" from the grid, for a key the user may edit.
     */
    protected function splitName($group, $name)
    {
        $parts = explode('|', (string) $name, 2);
        abort_unless(count($parts) === 2 && app(Access::class)->canEdit($parts[0], (string) $group, $parts[1]), 403);

        return $parts;
    }

    public function import()
    {
    	return $this->manager->importTranslations();
    }

    /**
     * What every page needs: the menu, whether the user is an admin, and
     * the languages to choose from in the top bar.
     */
    public function page(array $data = [])
    {
        $all = $this->allLocales();

        $admin = $this->canManage();

        return $data + [
            'menu' => $data['menu'] ?? $this->menu(),
            'isAdmin' => $admin,
            // For admins, in the top bar of every page: what waits for a commit, and files a check failed on.
            'pending' => $admin ? $this->waitingSummary() : null,
            'failedFiles' => $admin ? app(Failures::class)->names() : [],
            'languages' => ['all' => $all, 'shown' => app(ShownLocales::class)->narrow($all)],
            'group' => null,
            'filters' => ['q' => '', 'status' => null, 'missing' => false, 'ai' => false, 'by' => null, 'in' => null],
        ];
    }

    /**
     * How many texts and deleted keys wait for a commit, and when the oldest
     * of them was changed. An application can show this beside its own link
     * to the tool.
     *
     * @return array{count: int, oldest: \Illuminate\Support\Carbon|null}
     */
    public function waitingSummary()
    {
        $row = Translation::waiting()->toBase()->selectRaw('count(*) as count, min(changed_at) as oldest')->first();

        return ['count' => (int) $row->count, 'oldest' => $row->oldest ? Carbon::parse($row->oldest) : null];
    }

    /**
     * "Name · date" under a text: who changed it last.
     */
    public function changedLine($name, $at)
    {
        return implode(' · ', array_filter([(string) $name, static::time($at)], 'strlen'));
    }

    /**
     * A time as the pages show it: in the time zone of the `timezone`
     * setting, or the application's without one. The database keeps the
     * application's time.
     *
     * @param  \DateTimeInterface|string|null  $at
     */
    public static function time($at, $format = 'd-m-Y H:i')
    {
        if (!$at) {
            return '';
        }

        return Carbon::parse($at)->setTimezone(config('translation-tool.timezone') ?: config('app.timezone'))->format($format);
    }

    /**
     * True for languages written right to left.
     */
    public static function isRtl($locale)
    {
        return in_array($locale, ['ar', 'fa', 'he', 'ur'], true);
    }

    /**
     * Every file in the menu, once.
     *
     * @return string[]
     */
    public static function menuFiles(array $menu)
    {
        return collect($menu)->pluck('files')->flatten(1)->pluck('file')->unique()->sort()->values()->all();
    }

    /**
     * True when the AI button is on: the application has set a key.
     */
    public static function aiEnabled()
    {
        return filled(config('translation-tool.ai.key'));
    }

    /**
     * True when the audio page is on: the application has named its source of clips.
     */
    public static function audioEnabled()
    {
        return filled(config('translation-tool.audio.source'));
    }

    public function canManage()
    {
        return app(Access::class)->isAdmin();
    }

}
