<?php

namespace HighSolutions\TranslationManager;

use HighSolutions\TranslationManager\Models\Note;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The shared notes on files, keys and single texts, and who may read and
 * change them.
 *
 * A note is read by everyone who sees what it is about: a file's note by
 * those who see the file, a key's note by those who see the key, and the
 * note of a text also needs its language. Its author changes it; the author
 * and admins delete it. Notes live only in the database: they never reach a
 * lang file, wait for no commit and are not in the change log. The notes of
 * a deleted key stay for a restore and go when the key is deleted for good.
 */
class Notes
{

    /** Characters a note can have. */
    const MAX = 2000;

    /** Characters of a key's notes that the grid shows on its mark. */
    const PEEK = 300;

    public function __construct(protected Access $access, protected ContentGroups $contentGroups, protected Service $service)
    {
    }

    /**
     * The notes on a file, newest first; none for a person who doesn't see the file.
     *
     * @return Collection<int, Note>
     */
    public function ofFile(string $file): Collection
    {
        if (!$this->seesFile($file)) {
            return new Collection;
        }

        return Note::where('group', $file)->whereNull('key')->orderByDesc('id')->get();
    }

    /**
     * The notes on a key and on its texts in the person's languages, newest
     * first; none for a person who doesn't see the key.
     *
     * @return Collection<int, Note>
     */
    public function ofKey(string $file, string $key): Collection
    {
        if (!$this->access->canUseKey($file, $key)) {
            return new Collection;
        }

        return $this->inLanguages(Note::where('group', $file)->where('key', $key), $this->service->allLocales())->orderByDesc('id')->get();
    }

    /**
     * What the grid marks: per key ("file|key") and per text
     * ("file|key|language") how many notes there are and how they begin.
     * The rows are those the person may see.
     *
     * @param  array<string, array<string, mixed>>  $rows  file => key => anything
     * @param  string[]  $locales  The languages shown.
     * @return array<string, array{count: int, peek: string}>
     */
    public function marks(array $rows, array $locales): array
    {
        if ($rows === []) {
            return [];
        }

        // As strings: a file name like "404" must not reach the query as a number.
        $notes = $this->inLanguages(Note::whereIn('group', array_map('strval', array_keys($rows)))->whereNotNull('key'), $locales)
            ->orderByDesc('id')->toBase()->get(['group', 'key', 'locale', 'body', 'user_name']);

        $marks = [];
        foreach ($notes as $note) {
            if (!isset($rows[$note->group][$note->key])) {
                continue;
            }

            $name = $note->group . '|' . $note->key . ($note->locale === null ? '' : '|' . $note->locale);
            $marks[$name]['count'] = ($marks[$name]['count'] ?? 0) + 1;
            $marks[$name]['peek'] = ltrim(($marks[$name]['peek'] ?? '') . "\n" . implode(': ', array_filter([$note->user_name, $note->body], fn ($part) => $part !== null && $part !== '')));
        }

        return array_map(fn ($mark) => ['count' => $mark['count'], 'peek' => Str::limit($mark['peek'], self::PEEK)], $marks);
    }

    /**
     * Narrow a query on the texts to keys with a note the person can read
     * in these languages: for the grid's filter.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query  On the texts' table.
     * @param  string[]  $locales
     */
    public function onlyNoted($query, array $locales): void
    {
        $texts = $query->getModel()->getTable();
        $notes = (new Note)->getTable();

        $query->whereExists($this->inLanguages(
            Note::query()->selectRaw('1')->whereColumn($notes . '.group', $texts . '.group')->whereColumn($notes . '.key', $texts . '.key'),
            $locales,
        ));
    }

    /**
     * @throws \InvalidArgumentException  A language without a key: a file's note is about no text.
     */
    public function add(string $file, ?string $key, ?string $locale, string $body, ?Actor $actor = null): Note
    {
        if ($key === null && $locale !== null) {
            throw new \InvalidArgumentException('A note on a file has no language.');
        }

        $actor ??= Actor::current();

        return Note::create([
            'group' => $file,
            'key' => $key,
            'locale' => $locale,
            'body' => self::clean($body),
            'user_id' => $actor->id,
            'user_type' => $actor->type,
            'user_name' => $actor->name,
        ]);
    }

    /**
     * A note's text as it is kept: one kind of line break, no space around it.
     */
    public static function clean(string $body): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", $body));
    }

    /**
     * True when the person may read the note.
     */
    public function sees(Note $note): bool
    {
        if ($note->key === null) {
            return $this->seesFile($note->group);
        }

        return $this->access->canUseKey($note->group, $note->key)
            && ($note->locale === null || in_array($note->locale, $this->service->allLocales(), true));
    }

    /**
     * True when the person sees the file: an admin, or a translator with
     * one of the content groups that have keys in it.
     */
    public function seesFile(string $file): bool
    {
        return $this->access->isAdmin()
            || array_intersect($this->contentGroups->inFile($file), $this->access->grant()?->content_groups ?? []) !== [];
    }

    /**
     * True when the person wrote the note. A translator account and an
     * application user can have the same id, so the type counts too.
     */
    public function wrote(Note $note, ?Actor $actor = null): bool
    {
        $actor ??= Actor::current();

        return $actor->id !== null && (int) $note->user_id === $actor->id && $note->user_type === $actor->type;
    }

    /**
     * True when the person may delete the note: its author and admins.
     */
    public function mayDelete(Note $note): bool
    {
        return $this->sees($note) && ($this->access->isAdmin() || $this->wrote($note));
    }

    /**
     * True when the person may change the note's text: only its author.
     */
    public function mayChange(Note $note): bool
    {
        return $this->sees($note) && $this->wrote($note);
    }

    /**
     * Notes on a key in every language, and those on its text in one of these.
     */
    protected function inLanguages($query, array $locales)
    {
        return $query->where(function ($query) use ($locales) {
            $query->whereNull('locale')->orWhereIn('locale', $locales);
        });
    }

}
