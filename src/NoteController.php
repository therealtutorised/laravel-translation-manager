<?php

namespace HighSolutions\TranslationManager;

use HighSolutions\TranslationManager\Models\Note;
use HighSolutions\TranslationManager\Models\Translation;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;

/**
 * Writing, changing and deleting the shared notes on files, keys and texts.
 */
class NoteController extends BaseController
{

    /** The session mark that opens the notes of a file's page after a change. */
    const OPEN = 'translation-manager.notes';

    public function __construct(protected Service $service, protected Notes $notes, protected Access $access)
    {
    }

    /**
     * A new note on the file, on a key of it (`key`), or on that key's text in one language (`lang`).
     */
    public function store(Request $request)
    {
        $file = $this->service->existingGroup('notes/add/');
        $data = $request->validate([
            'key' => ['nullable', 'string', 'max:255'],
            'lang' => ['nullable', 'string', 'max:16'],
        ] + $this->bodyRule(), $this->messages());

        $key = ($data['key'] ?? '') === '' ? null : $data['key'];
        $locale = ($data['lang'] ?? '') === '' ? null : $data['lang'];

        if ($key === null) {
            // A file's note is about no text, so it names no language.
            abort_unless($locale === null, 422);
            abort_unless($this->notes->seesFile($file), 403);
        } else {
            abort_unless($this->access->canUseKey($file, $key), 403);
            // Only a language the person may see, and only a key one of those languages has.
            $locales = $this->service->allLocales();
            abort_unless($locale === null || in_array($locale, $locales, true), 403);
            abort_unless(Translation::where('group', $file)->where('key', $key)->whereIn('locale', $locales)->exists(), 404);
        }

        $body = Notes::clean($data['body']);
        if ($body === '') {
            return $this->back()->withErrors(trans('translation-tool::panel.notes.errors.empty'));
        }

        $this->notes->add($file, $key, $locale, $body);

        return $this->back();
    }

    /**
     * Change a note's text. Only its author can.
     */
    public function update(Request $request, $note)
    {
        $note = $this->visible($note);
        abort_unless($this->notes->mayChange($note), 403);

        $data = $request->validate($this->bodyRule(), $this->messages());
        $body = Notes::clean($data['body']);
        if ($body === '') {
            return $this->back()->withErrors(trans('translation-tool::panel.notes.errors.empty'));
        }

        $note->fill(['body' => $body])->save();

        return $this->back();
    }

    /**
     * Delete a note: its author, or an admin.
     */
    public function destroy($note)
    {
        $note = $this->visible($note);
        abort_unless($this->notes->mayDelete($note), 403);

        $note->delete();

        return $this->back();
    }

    /**
     * The note of this id. One the person may not read answers like one
     * that doesn't exist, so the ids tell nothing.
     */
    protected function visible($id): Note
    {
        $note = Note::findOrFail($id);
        abort_unless($this->notes->sees($note), 404);

        return $note;
    }

    protected function bodyRule(): array
    {
        return ['body' => ['required', 'string', 'max:' . Notes::MAX]];
    }

    /**
     * The tool's own texts for what a person can get wrong, and one for
     * every value the pages' own forms can't send.
     */
    protected function messages(): array
    {
        return [
            'body.required' => trans('translation-tool::panel.notes.errors.empty'),
            'body.max' => trans('translation-tool::panel.notes.errors.long', ['max' => Notes::MAX]),
        ] + array_fill_keys(['string', 'max'], trans('translation-tool::panel.notes.errors.invalid'));
    }

    /**
     * Back to the page the form was on, at its notes.
     */
    protected function back()
    {
        return redirect()->back(fallback: route('translation-manager.index'))->withFragment('tm-notes')->with(self::OPEN, true);
    }

}
