<?php

namespace HighSolutions\TranslationManager;

use HighSolutions\TranslationManager\Http\PageLanguage;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;

/**
 * A person's choice of the language the tool's own pages are shown in.
 * Open to everyone: the sign-in page offers it too.
 */
class PageLanguageController extends BaseController
{

    /**
     * Keep the picked language and go back to the page the person was on.
     * A code that is not offered changes nothing.
     */
    public function store(Request $request)
    {
        $code = $request->input('language');
        $back = redirect()->back(fallback: route('translation-manager.index'));

        return is_string($code) && PageLanguage::offers($code) ? $back->withCookie(PageLanguage::remember($code)) : $back;
    }

}
