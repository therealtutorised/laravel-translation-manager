<?php

namespace HighSolutions\TranslationManager\Find;

use Illuminate\Mail\Events\MessageSending;

/**
 * Takes key codes out of every outgoing mail: a mail written during a
 * find-mode request would otherwise carry them to its reader.
 */
class CleanMail
{

    public function handle(MessageSending $event): void
    {
        $message = $event->message;

        if (is_string($subject = $message->getSubject())) {
            $message->subject(KeyCode::strip($subject));
        }

        if (is_string($html = $message->getHtmlBody())) {
            $message->html(KeyCode::strip($html), $message->getHtmlCharset() ?? 'utf-8');
        }

        if (is_string($text = $message->getTextBody())) {
            $message->text(KeyCode::strip($text), $message->getTextCharset() ?? 'utf-8');
        }
    }

}
