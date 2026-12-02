<?php

namespace HighSolutions\TranslationManager;

use Symfony\Component\HttpFoundation\Cookie;

/**
 * The languages a person has chosen to see, out of those they may see. The
 * choice only hides columns: it never shows a language the person has no
 * right to, and what they may edit doesn't depend on it. It is kept in a
 * cookie, one list per person, so people who share a browser don't share a
 * choice.
 */
class ShownLocales
{

    const COOKIE = 'translation_tool_languages';

    /** How long the browser keeps the choice: a year, in minutes. */
    const MINUTES = 525600;

    /** People one browser remembers at most, so the cookie stays small. */
    const PEOPLE = 5;

    /**
     * The languages to show out of $all, the ones the person may see: their
     * choice, or all of them without one.
     *
     * @param  string[]  $all
     * @return string[]
     */
    public function narrow(array $all): array
    {
        // Codes outside $all are dropped: a language the tool doesn't know, or one the person may not see.
        $chosen = array_values(array_intersect($all, $this->choices()[$this->person()] ?? []));

        return $chosen === [] ? array_values($all) : $chosen;
    }

    /**
     * The cookie that keeps what the person picked out of $all. Nothing
     * picked, or every language, is no choice at all, so a language added
     * later shows.
     *
     * @param  string[]  $picked
     * @param  string[]  $all
     */
    public function remember(array $picked, array $all): Cookie
    {
        $choices = $this->choices();
        unset($choices[$this->person()]);

        $shown = array_values(array_intersect($all, $picked));
        if ($shown !== [] && count($shown) < count($all)) {
            // Last in the list: the oldest choices are the first to go.
            $choices[$this->person()] = $shown;
        }

        $choices = array_slice($choices, -self::PEOPLE, null, true);

        return $choices === [] ? cookie()->forget(self::COOKIE) : cookie(self::COOKIE, json_encode($choices), self::MINUTES);
    }

    /**
     * Every choice the browser holds.
     *
     * @return array<string, string[]>  Person (Actor::key) => language codes
     */
    protected function choices(): array
    {
        $cookie = request()->cookie(self::COOKIE);
        $choices = is_string($cookie) ? json_decode($cookie, true) : null;

        // The cookie comes from the browser: only lists of codes are read.
        return array_map(
            fn ($codes) => array_values(array_filter($codes, 'is_string')),
            array_filter(is_array($choices) ? $choices : [], 'is_array'),
        );
    }

    /**
     * Who the choice belongs to: a translator account and an application user can have the same id.
     */
    protected function person(): string
    {
        $actor = Actor::current();

        return Actor::key($actor->type, (int) $actor->id);
    }

}
