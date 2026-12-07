<?php

declare(strict_types=1);

namespace App\Tests\Unit\Presentation\Twig;

use App\Presentation\Twig\ChecklistProgressExtension;
use PHPUnit\Framework\TestCase;

class ChecklistProgressExtensionTest extends TestCase
{
    private ChecklistProgressExtension $extension;

    protected function setUp(): void
    {
        $this->extension = new ChecklistProgressExtension();
    }

    public function testNullOrEmptyDescriptionHasNoItems(): void
    {
        self::assertSame(['checked' => 0, 'total' => 0], $this->extension->checklistProgress(null));
        self::assertSame(['checked' => 0, 'total' => 0], $this->extension->checklistProgress(''));
    }

    public function testDescriptionWithoutChecklist(): void
    {
        $html = '<ol><li data-list="bullet">Item</li><li data-list="ordered">Other</li></ol>';

        self::assertSame(['checked' => 0, 'total' => 0], $this->extension->checklistProgress($html));
    }

    public function testCountsCheckedAndUncheckedItems(): void
    {
        $html = '<p>Intro</p><ol>'
            . '<li data-list="checked"><span class="ql-ui" contenteditable="false"></span>Done</li>'
            . '<li data-list="unchecked"><span class="ql-ui" contenteditable="false"></span>Todo</li>'
            . '<li data-list="unchecked"><span class="ql-ui" contenteditable="false"></span>Todo 2</li>'
            . '</ol>';

        self::assertSame(['checked' => 1, 'total' => 3], $this->extension->checklistProgress($html));
    }
}
