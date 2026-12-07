<?php

namespace App\Repository;

use App\Core\Database\DatabaseInterface;

class HomeSupportRepository
{
    private const DEFAULT_CONTENT = [
        'enabled' => true,
        'title' => 'Besoin d’aide pour votre location ?',
        'description' => 'Accédez au catalogue et retrouvez vos réservations en ligne.',
        'cards' => [
            [
                'icon' => 'search',
                'title' => 'Trouver du matériel',
                'description' => 'Recherchez un équipement par lieu de retrait, catégorie ou dates.',
                'label' => 'Rechercher',
                'href' => '/#catalog-location',
            ],
            [
                'icon' => 'calendar-check',
                'title' => 'Consulter mes locations',
                'description' => 'Retrouvez vos réservations et leurs dates de retrait et de retour.',
                'label' => 'Mes locations',
                'href' => '/rentals',
            ],
        ],
    ];

    public function __construct(private DatabaseInterface $db) {}

    public function get(): array
    {
        $row = $this->db->query('SELECT content FROM home_support WHERE id = 1')[0] ?? null;
        return $row === null ? self::DEFAULT_CONTENT : json_decode($row['content'], true, flags: JSON_THROW_ON_ERROR);
    }

    public function save(array $content): void
    {
        $json = json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $this->db->execute(
            'INSERT INTO home_support (id, content) VALUES (1, ?) ON DUPLICATE KEY UPDATE content = ?',
            [$json, $json]
        );
    }
}
