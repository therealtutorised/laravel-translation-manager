<?php

namespace HighSolutions\TranslationManager;

use HighSolutions\TranslationManager\Files\LangFiles;
use HighSolutions\TranslationManager\Manager;
use HighSolutions\TranslationManager\Models\Translation;

class Service
{

	var $manager;

	public function __construct()
	{
		$this->manager = app()->make(Manager::class);
	}

	public function getGroup($route)
	{
        $groups = \Request::path();
        return str_replace($route, '', $groups);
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

    public function getGroups()
    {
        $groups = Translation::select('group');
        $excludedGroups = $this->manager->getConfig('exclude_groups');
        if($excludedGroups) {
            $groups->whereNotIn('group', $excludedGroups);
        }

        $access = app(Access::class);
        $groups = array_filter($groups->pluck('group', 'group')->all(), fn ($group) => $access->canSeeFile($group));
        return $this->treeGroups($groups);
    }

    protected function treeGroups($groups, $delimiter = '/') 
    {
        $list = [];

        foreach($groups as $group) {
            $this->stringToArray($list, $group, $delimiter);
        }

        return $list;
    }

    protected function stringToArray(&$arr, $path, $separator = '.') 
    {
        $keys = explode($separator, $path);

        foreach ($keys as $key) {
            if(isset($arr[$key]) && !is_array($arr[$key])) // remove key if it's a string and the same key has array
                unset($arr[$key]);
                
            $arr = &$arr[$key];
        }

        $arr = $path;
    }

    public function getHighlighted() 
    {
        // Files with texts that wait for a commit, a decision or a first text.
        $access = app(Access::class);

        return Translation::where('status', '!=', Translation::STATUS_SAVED)
            ->distinct()
            ->pluck('group')
            ->filter(fn ($group) => $access->canSeeFile($group))
            ->values()
            ->all();
    }

    public function getTranslations($group)
    {
        $access = app(Access::class);
    	$allTranslations = Translation::where('group', $group)->whereIn('locale', $this->loadLocales())->orderBy('key', 'asc')->get();
        $translations = [];
        foreach($allTranslations as $translation) {
            if ($access->canUseKey($group, $translation->key)) {
                $translations[$translation->key][$translation->locale] = $translation;
            }
        }

        return $this->treeKeys($translations);
    }

    protected function treeKeys($keys, $delimiter = '.') {
        $list = [];
        $array = [];
        foreach($keys as $key => $value)
            $array[$key] = $key;

        foreach($array as $key) {
            $this->stringToArray($array, $key, $delimiter);
        }

        foreach($array as $key => $value) {
            if(strpos($key, '.') > -1)
                continue;
            $list[$key] = $value;
        }
        unset($array);

        array_walk_recursive($list, function(&$value, $key, $original) {
            $value = $original[$value];
        }, $keys);

        ksort($list);

        return $list;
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

    public function getDeleteParams($groups)
    {
    	return [
    		array_shift($groups),
    		implode('/', $groups)
    	];
    }

    public function remove($group, $key)
    {
        Translation::where('group', $group)->where('key', $key)->delete();
    }

    public function import()
    {
    	return $this->manager->importTranslations();
    }

    public function canManage()
    {
        return app(Access::class)->isAdmin();
    }

}
