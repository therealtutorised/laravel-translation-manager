<?php

namespace HighSolutions\TranslationManager;

use HighSolutions\TranslationManager\Audio\Archive;
use HighSolutions\TranslationManager\Audio\AudioSource;
use HighSolutions\TranslationManager\Audio\Waiting;
use HighSolutions\TranslationManager\Audio\WaitingFile;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;

/**
 * "Audio waiting to be moved": the audio files changed or deleted in the
 * tool since they were last moved to the other server, as a page, as file
 * lists for a copy command and as a zip. Admins only (the routes say so).
 *
 * The tool moves nothing itself: people copy the files by these lists and
 * then mark them as moved.
 */
class AudioWaitingController extends BaseController
{

    /** The page: the waiting files by folder and language. */
    public function index(Service $service)
    {
        $waiting = $this->waiting();
        $files = $waiting->files();

        return view('translation-tool::audio_waiting', $service->page([
            'files' => $files,
            'folders' => app(AudioSource::class)->folders(),
            'counts' => array_count_values(array_map(fn (WaitingFile $file) => $file->kind, $files)),
            // The mark covers what this page shows, not what changes while it is open.
            'upTo' => $files ? max(array_map(fn (WaitingFile $file) => $file->change->id, $files)) : 0,
            'lastMark' => $waiting->lastMark(),
            'hint' => config('translation-tool.audio.move_hint'),
            'canZip' => Archive::available(),
        ]));
    }

    /** The files to copy, one path per line: a file list for a copy command. */
    public function changed()
    {
        return $this->paths(WaitingFile::CHANGED, 'audio-changed.txt');
    }

    /** The files to remove from the other server, one path per line. */
    public function deleted()
    {
        return $this->paths(WaitingFile::DELETED, 'audio-deleted.txt');
    }

    /** The files to copy as one zip, each at its place in the servers' folder layout. */
    public function zip(Archive $archive)
    {
        $files = [];
        foreach ($this->of(WaitingFile::CHANGED) as $file) {
            $files[$file->path] = $file->local;
        }

        return $archive->download($files, 'audio-changed.zip');
    }

    /** Takes the files the page showed off the list. */
    public function moved(Request $request)
    {
        $data = $request->validate(['up_to' => ['required', 'integer', 'min:1']]);
        $count = $this->waiting()->markMoved((int) $data['up_to']);

        if ($count) {
            $request->session()->flash('translation-manager.status', trans_choice('translation-tool::panel.audioWaiting.marked', $count));
        }

        return redirect()->route('translation-manager.audio.waiting');
    }

    /** The list, only where audio is switched on. */
    protected function waiting(): Waiting
    {
        abort_unless(Service::audioEnabled(), 404);

        return app(Waiting::class);
    }

    /**
     * @return WaitingFile[]  The waiting files of one kind.
     */
    protected function of(string $kind): array
    {
        return array_values(array_filter($this->waiting()->files(), fn (WaitingFile $file) => $file->kind === $kind));
    }

    protected function paths(string $kind, string $name)
    {
        $lines = array_map(fn (WaitingFile $file) => $file->path . "\n", $this->of($kind));

        return response(implode('', $lines), 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $name . '"',
        ]);
    }

}
