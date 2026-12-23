<?php

namespace HighSolutions\TranslationManager;

use HighSolutions\TranslationManager\Audio\Archive;
use HighSolutions\TranslationManager\Audio\AudioSource;
use HighSolutions\TranslationManager\Audio\Clip;
use HighSolutions\TranslationManager\Audio\Waiting;
use HighSolutions\TranslationManager\Files\LangFiles;
use HighSolutions\TranslationManager\Models\Change;
use HighSolutions\TranslationManager\Models\Translation;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Str;

/**
 * The audio page: the application's clips folder by folder, one column per
 * language, with play, change, download and delete. The clips and their
 * files are the application's (AudioSource); this class checks who may do
 * what and writes the change log.
 */
class AudioController extends BaseController
{

    /** The page: the folders, and the clips of the chosen one. For admins and accounts with the Audio group. */
    public function index(Request $request, Service $service, Access $access, LangFiles $files)
    {
        $source = $this->source($access);
        $data = $request->validate(['folder' => ['nullable', 'string', 'max:90']], $this->messages());

        $folders = $source->folders();
        $folder = (string) ($data['folder'] ?? '');
        abort_unless($folder === '' || array_key_exists($folder, $folders), 404);

        $locales = $service->locales();
        $under = [];
        $clips = $folder === '' ? [] : $this->ordered($source->clips($folder, $locales), $under);

        return view('translation-tool::audio', $service->page([
            'folders' => $folders,
            'unreachable' => array_map('strval', $source->unreachableFolders()),
            // For admins: they are the ones who can ask a developer to look.
            'stale' => $access->isAdmin() && $source->reachabilityStale(),
            'folder' => $folder,
            'locales' => $locales,
            'clips' => $clips,
            // Clip id => the clip it is listed under: those rows are folded away until asked for.
            'under' => $under,
            'texts' => $this->texts($clips, $locales, $access),
            'access' => $access,
            'source' => $files->sourceLocale(),
            'reference' => $access->grant()?->reference_locale,
            // For admins: how many files wait to be moved to the other server.
            'waiting' => $access->isAdmin() ? count(app(Waiting::class)->lines()) : null,
            'canZip' => $access->isAdmin() && Archive::available(),
        ]));
    }

    /**
     * Puts an uploaded file to a clip in one language and, when asked, to the
     * clip's versions too. Answers with the new state of every clip it touched.
     */
    public function store(Request $request, Service $service, Access $access)
    {
        $source = $this->source($access);
        [$folder, $locale, $clip, $clips] = $this->target($request, $source, $service, fn ($locale) => $access->canChangeAudio($locale));

        $request->validate([
            'audio' => ['required', 'file', 'mimes:mp3,mpga', 'max:' . $this->maxKb()],
        ], $this->messages());

        $targets = [$clip];
        if ($request->boolean('versions')) {
            array_push($targets, ...$this->versionsOf($clip, $clips));
        }

        $file = $request->file('audio');
        $note = Str::limit($file->getClientOriginalName(), 150) . ' · ' . max(1, (int) ceil($file->getSize() / 1024)) . ' kB';

        foreach ($targets as $target) {
            $source->put($folder, $target->id, $locale, $file);
            $this->log(Change::ACTION_AUDIO, $folder, $target->id, $locale, $note);
        }

        return $this->state($source, $folder, $locale, $clip);
    }

    /**
     * Every file of one folder as a zip, in every language of the tool and
     * at its place in the servers' folder layout: for copying a folder to
     * another server as it is now. Admins only (the route says so).
     */
    public function zip(Request $request, Service $service, Access $access, Archive $archive)
    {
        $source = $this->source($access);
        $data = $request->validate(['folder' => ['required', 'string', 'max:90']], $this->messages());
        abort_unless(array_key_exists($data['folder'], $source->folders()), 404);

        $files = [];
        // Every language, also the ones the person has hidden from the pages.
        foreach ($source->clips($data['folder'], $service->allLocales()) as $clip) {
            foreach (array_keys(array_filter($clip->urls)) as $locale) {
                $file = $source->path($data['folder'], $clip->id, (string) $locale);

                if ($file !== null && $file->isPlain() && is_file($file->local)) {
                    $files[$file->path] = $file->local;
                }
            }
        }

        return $archive->download($files, 'audio-' . preg_replace('/[^\pL\pN._-]+/u', '_', $data['folder']) . '.zip');
    }

    /** Removes a clip's file in one language. Admins only. */
    public function destroy(Request $request, Service $service, Access $access)
    {
        $source = $this->source($access);
        [$folder, $locale, $clip] = $this->target($request, $source, $service, fn () => $access->canDeleteAudio());

        $source->delete($folder, $clip->id, $locale);
        $this->log(Change::ACTION_AUDIO_DELETE, $folder, $clip->id, $locale, null);

        return $this->state($source, $folder, $locale, $clip);
    }

    /**
     * The application's source, only where audio is switched on and for
     * people who may open the audio page.
     */
    protected function source(Access $access): AudioSource
    {
        abort_unless(Service::audioEnabled(), 404);
        abort_unless($access->hasAudio(), 403);

        return app(AudioSource::class);
    }

    /**
     * The folder, language and clip a request names, checked: the person may
     * do this in that language, the tool knows the language, and the source
     * lists the folder and the clip.
     *
     * @param  callable(string): bool  $allowed  Asked with the language.
     * @return array{0: string, 1: string, 2: Clip, 3: Clip[]}  Folder id, language, the clip, every clip of the folder.
     */
    protected function target(Request $request, AudioSource $source, Service $service, callable $allowed): array
    {
        $data = $request->validate([
            'folder' => ['required', 'string', 'max:90'],
            'clip' => ['required', 'string', 'max:255'],
            'locale' => ['required', 'string', 'max:16'],
        ], $this->messages());

        abort_unless($allowed($data['locale']), 403);
        abort_unless(in_array($data['locale'], $service->allLocales(), true), 404);
        abort_unless(array_key_exists($data['folder'], $source->folders()), 404);

        $clips = $source->clips($data['folder'], [$data['locale']]);
        $clip = collect($clips)->first(fn (Clip $clip) => $clip->id === $data['clip']);
        abort_if($clip === null, 404);

        return [$data['folder'], $data['locale'], $clip, $clips];
    }

    /**
     * What the page's cells need after a change: the address of the clip's
     * file and of its versions' files, and whether each version now differs.
     */
    protected function state(AudioSource $source, string $folder, string $locale, Clip $changed)
    {
        $state = [];
        foreach ($source->clips($folder, [$locale]) as $clip) {
            if ($clip->id === $changed->id || $clip->versionOf === $changed->id) {
                $state[$clip->id] = ['url' => $clip->urls[$locale] ?? null, 'differs' => in_array($locale, $clip->differs, true)];
            }
        }

        // A clip that was listed only for its files is gone with its last one: its cell is told so.
        $state += [$changed->id => ['url' => null, 'differs' => false]];

        return ['success' => true, 'clips' => $state];
    }

    /**
     * The clips in the source's order, each followed by its versions.
     *
     * @param  Clip[]  $clips
     * @param  array<string, string>  $under  Filled with: clip id => the id of the clip it is listed under, for every clip that follows another here. A version of a version is under the first of them.
     * @return Clip[]
     */
    protected function ordered(array $clips, array &$under = []): array
    {
        $byBase = [];
        foreach ($clips as $clip) {
            $byBase[$clip->versionOf ?? ''][] = $clip;
        }

        $ids = array_flip(array_map(fn (Clip $clip) => $clip->id, $clips));
        $rows = [];
        $under = [];
        $add = function (Clip $clip, ?string $top = null) use (&$add, &$rows, &$under, $byBase) {
            // A clip listed once: a source that names two clips as each other's versions must not loop.
            if (isset($rows[$clip->id])) {
                return;
            }
            $rows[$clip->id] = $clip;
            if ($top !== null) {
                $under[$clip->id] = $top;
            }
            foreach ($byBase[$clip->id] ?? [] as $version) {
                $add($version, $top ?? $clip->id);
            }
        };

        foreach ($clips as $clip) {
            // A version whose clip the folder lacks stands on its own.
            if ($clip->versionOf === null || !isset($ids[$clip->versionOf])) {
                $add($clip);
            }
        }
        foreach ($clips as $clip) {
            $add($clip);
        }

        return array_values($rows);
    }

    /**
     * @param  Clip[]  $clips
     * @return Clip[]  The clips that are a version of this one.
     */
    protected function versionsOf(Clip $clip, array $clips): array
    {
        return array_values(array_filter($clips, fn (Clip $other) => $other->versionOf === $clip->id && $other->id !== $clip->id));
    }

    /**
     * The texts of the clips whose text is in a lang file, for keys the
     * person may see.
     *
     * @param  Clip[]  $clips
     * @param  string[]  $locales
     * @return array<string, array<string, array<string, string|null>>>  File => key => language => text.
     */
    protected function texts(array $clips, array $locales, Access $access): array
    {
        $keys = [];
        foreach ($clips as $clip) {
            if ($clip->file !== null && $clip->key !== null && $access->canUseKey($clip->file, $clip->key)) {
                $keys[$clip->file][$clip->key] = true;
            }
        }

        $texts = [];
        foreach ($keys as $file => $wanted) {
            $texts[$file] = array_fill_keys(array_map('strval', array_keys($wanted)), []);

            $rows = Translation::where('group', $file)->whereIn('key', array_map('strval', array_keys($wanted)))->whereIn('locale', $locales)
                ->toBase()->get(['locale', 'key', 'value']);
            foreach ($rows as $row) {
                $texts[$file][$row->key][$row->locale] = $row->value;
            }
        }

        return $texts;
    }

    protected function log(string $action, string $folder, string $clip, string $locale, ?string $note): void
    {
        $actor = Actor::current();

        Change::create([
            'app' => config('translation-tool.app'),
            'locale' => $locale,
            'group' => Change::AUDIO_PREFIX . $folder,
            'key' => $clip,
            'action' => $action,
            'old_value' => null,
            'new_value' => $note,
            'user_id' => $actor->id,
            'user_type' => $actor->type,
            'user_name' => $actor->name,
        ]);
    }

    protected function maxKb(): int
    {
        return max(1, (int) config('translation-tool.audio.max_kb', 10240));
    }

    /**
     * The tool's own texts for a refused upload, so no answer depends on the
     * application's validation lang file.
     *
     * @return array<string, string>
     */
    protected function messages(): array
    {
        $size = trans('translation-tool::panel.audio.errors.size', ['max' => round($this->maxKb() / 1024, 1)]);

        return [
            'audio.mimes' => trans('translation-tool::panel.audio.errors.type'),
            'audio.max' => $size,
            // PHP's own upload limit stopped the file before the tool saw it.
            'audio.uploaded' => $size,
            'audio.required' => trans('translation-tool::panel.audio.errors.file'),
            'audio.file' => trans('translation-tool::panel.audio.errors.file'),
        ] + array_fill_keys(['required', 'string', 'max'], trans('translation-tool::panel.grid.error'));
    }

}
