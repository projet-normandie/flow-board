<?php

declare(strict_types=1);

namespace App\Presentation\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Counts the Quill checklist items (<li data-list="checked|unchecked">) found in a rich-text HTML string.
 */
class ChecklistProgressExtension extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [
            new TwigFunction('checklist_progress', $this->checklistProgress(...)),
        ];
    }

    /**
     * @return array{checked: int, total: int}
     */
    public function checklistProgress(?string $html): array
    {
        if ($html === null || $html === '') {
            return ['checked' => 0, 'total' => 0];
        }

        $checked = preg_match_all('/data-list=["\']checked["\']/', $html);
        $unchecked = preg_match_all('/data-list=["\']unchecked["\']/', $html);

        return [
            'checked' => (int) $checked,
            'total' => (int) $checked + (int) $unchecked,
        ];
    }
}
