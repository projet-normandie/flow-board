<?php

declare(strict_types=1);

namespace App\Domain\Entity\Enum;

/**
 * Set of columns a new board starts with. Only used at creation: it is not
 * stored on the board, whose columns stay freely editable afterwards.
 */
enum BoardTemplate: string
{
    case DEVELOPMENT = 'development';
    case SALES = 'sales';
    case SUPPORT = 'support';
    case TECHNICAL = 'technical';
    case EMPTY = 'empty';

    /**
     * @return list<string>
     */
    public function columnNames(): array
    {
        return match ($this) {
            self::DEVELOPMENT => ['Backlog', 'To Do', 'In Progress', 'Review', 'Done'],
            self::SALES => ['À contacter', 'Contacté', 'À relancer', 'En discussion', 'Terminé'],
            self::SUPPORT => ['Nouvelle demande', 'En cours', 'En attente', 'Résolu'],
            self::TECHNICAL => ['À planifier', 'Planifié', 'En cours', 'À vérifier', 'Terminé'],
            self::EMPTY => [],
        };
    }
}
