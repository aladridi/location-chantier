<?php

namespace App\Repository;

use App\Core\Database\DatabaseInterface;
use App\Entity\RentalPeriod;

class CatalogRepository
{
    private const PUBLIC_LISTING = '
        SELECT e.id, e.name, e.daily_rate, e.currency, c.slug AS category, c.name AS category_label,
               l.pickup_location, l.description
        FROM equipment_listings l
        JOIN equipment e ON e.id = l.equipment_id
        JOIN categories c ON c.id = e.category_id
        WHERE l.published = 1 AND e.owner_id IS NOT NULL AND c.is_active = 1';

    private const NO_RENTAL_OVERLAP = "NOT EXISTS (
        SELECT 1 FROM rentals r WHERE r.equipment_id = e.id
        AND r.status IN ('pending', 'active', 'overdue')
        AND (r.status <> 'pending' OR r.test_payment_expires_at IS NULL OR r.test_payment_expires_at > UTC_TIMESTAMP())
        AND r.start_date < ? AND r.end_date > ?
    )";

    private const NO_BLOCK_OVERLAP = 'NOT EXISTS (
        SELECT 1 FROM equipment_unavailability u WHERE u.equipment_id = e.id
        AND u.start_date < ? AND u.end_date > ?
    )';

    public function __construct(private DatabaseInterface $db) {}

    public function findPublic(int $equipmentId): ?array
    {
        return $this->db->query(self::PUBLIC_LISTING . ' AND e.id = ?', [$equipmentId])[0] ?? null;
    }

    public function search(string $location, string $category, ?RentalPeriod $period, int $limit, int $offset): array
    {
        $sql = self::PUBLIC_LISTING;
        $params = [];
        if ($location !== '') {
            $sql .= " AND l.pickup_location LIKE ? ESCAPE '!'";
            $params[] = '%' . strtr($location, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        }
        if ($category !== '') {
            $sql .= ' AND c.slug = ?';
            $params[] = $category;
        }
        if ($period) {
            $sql .= ' AND e.available = 1 AND e.last_maintenance IS NOT NULL
                AND ABS(TIMESTAMPDIFF(DAY, e.last_maintenance, CURRENT_TIMESTAMP)) <= IF(c.requires_maintenance, 60, 90)
                AND ' . self::NO_RENTAL_OVERLAP . ' AND ' . self::NO_BLOCK_OVERLAP;
            $params = [...$params, ...$this->bounds($period), ...$this->bounds($period)];
        }

        return $this->db->query($sql . " ORDER BY e.name, e.id LIMIT $limit OFFSET $offset", $params);
    }

    public function getListing(int $equipmentId): array
    {
        $listing = $this->db->query(
            'SELECT pickup_location, description, published FROM equipment_listings WHERE equipment_id = ?',
            [$equipmentId]
        )[0] ?? ['pickup_location' => '', 'description' => '', 'published' => false];

        $listing['published'] = (bool) $listing['published'];
        $listing['unavailable_periods'] = $this->db->query(
            'SELECT start_date, end_date FROM equipment_unavailability WHERE equipment_id = ? ORDER BY start_date, end_date',
            [$equipmentId]
        );

        return $listing;
    }

    /** Called while holding the equipment row lock. */
    public function saveListing(int $equipmentId, string $location, string $description, bool $published, array $periods): void
    {
        $this->db->execute(
            'INSERT INTO equipment_listings (equipment_id, pickup_location, description, published) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE pickup_location = VALUES(pickup_location), description = VALUES(description), published = VALUES(published)',
            [$equipmentId, $location, $description, $published]
        );
        $this->db->execute('DELETE FROM equipment_unavailability WHERE equipment_id = ?', [$equipmentId]);
        foreach ($periods as $period) {
            $this->db->execute(
                'INSERT INTO equipment_unavailability (equipment_id, start_date, end_date) VALUES (?, ?, ?)',
                [$equipmentId, $period->start->format('Y-m-d'), $period->end->format('Y-m-d')]
            );
        }
    }

    public function hasRentalOverlap(int $equipmentId, RentalPeriod $period): bool
    {
        return !$this->db->query(
            'SELECT e.id FROM equipment e WHERE e.id = ? AND ' . self::NO_RENTAL_OVERLAP,
            [$equipmentId, ...$this->bounds($period)]
        );
    }

    public function hasBlockOverlap(int $equipmentId, RentalPeriod $period): bool
    {
        return !$this->db->query(
            'SELECT e.id FROM equipment e WHERE e.id = ? AND ' . self::NO_BLOCK_OVERLAP,
            [$equipmentId, ...$this->bounds($period)]
        );
    }

    private function bounds(RentalPeriod $period): array
    {
        return [$period->end->format('Y-m-d H:i:s'), $period->start->format('Y-m-d H:i:s')];
    }
}
