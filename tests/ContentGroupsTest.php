<?php

namespace HighSolutions\TranslationManager\Tests;

use HighSolutions\TranslationManager\ContentGroups;
use PHPUnit\Framework\TestCase as BaseTestCase;

class ContentGroupsTest extends BaseTestCase
{

    /**
     * What: every key lands in exactly one content group: a key list wins
     * over its file, a file pattern claims whole files, and a key or file
     * nothing claims falls to the default group.
     * Where: ContentGroups::of() and ContentGroups::inFile().
     * Why: grants and the menu use these groups; a key with no group, or the
     * wrong one, would be hidden from its translator or shown to another.
     */
    public function test_every_key_lands_in_one_group()
    {
        $groups = new ContentGroups([
            'teacher' => ['files' => ['teacher', 'teacher_*'], 'keys' => ['mixed' => ['save', 'menu.*']]],
            'student' => ['files' => ['student'], 'keys' => ['mixed' => ['task_*']]],
        ], 'common');

        $this->assertSame('teacher', $groups->of('teacher_results', 'title'));
        $this->assertSame('teacher', $groups->of('mixed', 'menu.open'));
        $this->assertSame('student', $groups->of('mixed', 'task_12'));
        $this->assertSame('common', $groups->of('mixed', 'something_new'));
        $this->assertSame('common', $groups->of('unmapped', 'title'));
        $this->assertSame(['teacher', 'student', 'common'], $groups->inFile('mixed'));
        $this->assertSame(['teacher'], $groups->inFile('teacher'));
    }

}
