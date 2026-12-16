<?php

namespace HighSolutions\TranslationManager\Tests;

use HighSolutions\TranslationManager\Http\PageLanguage;

class PageLanguageTest extends TestCase
{

    protected function defineEnvironment($app)
    {
        parent::defineEnvironment($app);

        // The setting as the package ships it; the other tests follow the application's language.
        $app['config']->set('translation-tool.page_language', (require __DIR__ . '/../config/translation-tool.php')['page_language']);
    }

    /**
     * What: the tool's pages are in English whatever language the
     * application set; a language picked on the sign-in page is kept in a
     * cookie and used from then on; a language that is not offered is not
     * kept, and a cookie written by hand that names one is not used.
     * Where: Http\PageLanguage, PageLanguageController::store(), the
     * `page-language` route and the sign-in page.
     * Why: translators are not users of the application, so the choice has
     * to work before anyone is signed in. The cookie comes from the
     * browser: a code the tool has no texts for would show raw keys.
     */
    public function test_the_pages_are_english_until_a_person_picks_a_language()
    {
        $signIn = fn (string $locale) => trans('translation-tool::panel.login.username', [], $locale);

        $this->get('/translations/login')->assertOk()->assertSee($signIn('en'))->assertDontSee($signIn('fi'));

        $cookie = $this->from('/translations/login')->post('/translations/page-language', ['language' => 'fi'])
            ->assertRedirect('/translations/login')->getCookie(PageLanguage::COOKIE);
        $this->withCookie(PageLanguage::COOKIE, $cookie->getValue());
        $this->get('/translations/login')->assertOk()->assertSee($signIn('fi'))->assertDontSee($signIn('en'));

        // German is not offered: the choice stays as it was.
        $this->post('/translations/page-language', ['language' => 'de'])->assertRedirect()->assertCookieMissing(PageLanguage::COOKIE);
        $this->withCookie(PageLanguage::COOKIE, 'de');
        $this->get('/translations/login')->assertOk()->assertSee($signIn('en'));
    }

    /**
     * What: with Swedish picked, a signed-in admin's pages are in Swedish
     * and the menu marks it, while the application's locale and the
     * languages the tool lists stay what they were, and the translator has
     * the application's language again once the page is made.
     * Where: Http\PageLanguage::handle() and the top bar of super_layout.
     * Why: the tool reads the application's locale as the application's
     * own language (the source language falls back to it, and it is added
     * to the language list). A page language that changed it would add a
     * language to the grid or move the source language. A choice left on
     * the translator would reach what runs after the response.
     */
    public function test_a_picked_language_changes_the_texts_and_not_the_applications_locale()
    {
        $this->putLang('fi', 'teacher', "<?php\n\nreturn ['title' => 'Otsikko'];\n");
        $this->actingAs($this->user('admin'))->withCookie(PageLanguage::COOKIE, 'sv');

        $this->get('/translations/view/teacher')->assertOk()
            ->assertSee(trans('translation-tool::panel.nav.changes', [], 'sv'))
            ->assertSee('<html lang="sv">', false)
            ->assertSee('value="sv" class="btn btn-link tm-current"', false)
            ->assertSee('data-locale="fi"', false)
            ->assertDontSee('data-locale="sv"', false);

        $this->assertSame('fi', app()->getLocale());
        $this->assertSame('fi', app('translator')->getLocale());
    }

}
