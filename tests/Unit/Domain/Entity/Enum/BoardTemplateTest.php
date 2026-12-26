<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Entity\Enum;

use App\Domain\Entity\Enum\BoardTemplate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BoardTemplateTest extends TestCase
{
    /**
     * @param list<string> $expected
     */
    #[DataProvider('provideColumnNames')]
    public function testColumnNames(BoardTemplate $template, array $expected): void
    {
        self::assertSame($expected, $template->columnNames());
    }

    /**
     * @return iterable<string, array{BoardTemplate, list<string>}>
     */
    public static function provideColumnNames(): iterable
    {
        yield 'development' => [
            BoardTemplate::DEVELOPMENT,
            ['Backlog', 'To Do', 'In Progress', 'Review', 'Done'],
        ];
        yield 'sales' => [
            BoardTemplate::SALES,
            ['À contacter', 'Contacté', 'À relancer', 'En discussion', 'Terminé'],
        ];
        yield 'support' => [
            BoardTemplate::SUPPORT,
            ['Nouvelle demande', 'En cours', 'En attente', 'Résolu'],
        ];
        yield 'technical' => [
            BoardTemplate::TECHNICAL,
            ['À planifier', 'Planifié', 'En cours', 'À vérifier', 'Terminé'],
        ];
        yield 'empty' => [BoardTemplate::EMPTY, []];
    }
}
