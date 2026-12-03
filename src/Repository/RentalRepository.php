<?php
namespace App\Repository;

use App\Entity\Rental;
use App\Entity\Enum\RentalStatus;
use App\Entity\Enum\Currency;
use App\Core\Repository\AbstractRepository;
use App\Core\Repository\Criteria\Criteria;

class RentalRepository extends AbstractRepository implements RentalRepositoryInterface
{
    private const CONFIRMED_STATUSES = "('active', 'overdue', 'returned', 'damaged')";
    private const CONFIRMED_CURRENCY = 'status IN ' . self::CONFIRMED_STATUSES . ' AND currency = selected_currency';
    private const COMMISSION_MINOR = 'ROUND(total_price * unit * commission_basis_points / 10000, 0)';
    private const BOOKING_AMOUNTS = 'COUNT(CASE WHEN ' . self::CONFIRMED_CURRENCY . ' THEN 1 END) AS confirmed_bookings,
        COUNT(CASE WHEN ' . self::CONFIRMED_CURRENCY . ' AND commission_basis_points IS NULL THEN 1 END) AS bookings_without_commission,
        COALESCE(SUM(CASE WHEN ' . self::CONFIRMED_CURRENCY . ' THEN total_price * unit END), 0) AS booking_amount_minor,
        COALESCE(SUM(CASE WHEN ' . self::CONFIRMED_CURRENCY . ' THEN ' . self::COMMISSION_MINOR . ' END), 0) AS platform_commission_minor,
        COALESCE(SUM(CASE WHEN ' . self::CONFIRMED_CURRENCY . ' THEN total_price * unit - ' . self::COMMISSION_MINOR . ' END), 0) AS owner_share_minor';

    protected function initialize(): void
    {
        $this->tableName = 'rentals';
        $this->entityClass = Rental::class;
    }

    /**
     * Trouve les locations actives (pending, active, overdue)
     */
    public function findForUser(int $userId): array
    {
        $rows = $this->db->query('SELECT r.* FROM rentals r
            JOIN equipment e ON e.id = r.equipment_id
            WHERE r.renter_id = ? OR (r.renter_id IS NOT NULL AND e.owner_id = ?)
            ORDER BY r.created_at DESC', [$userId, $userId]);
        return $this->hydrateMultiple($rows);
    }

    public function hasOpenRental(int $equipmentId, bool $immediateOnly = false): bool
    {
        $sql = "SELECT id FROM rentals WHERE equipment_id = ? AND status IN ('pending', 'active', 'overdue')";
        if ($immediateOnly) {
            $sql .= ' AND is_scheduled = 0';
        }

        return (bool) $this->db->query($sql . ' LIMIT 1', [$equipmentId]);
    }

    protected function mapPropertyToField(string $property): string
    {
        return match ($property) {
            'client', 'renter', 'equipment' => $property . '_id',
            default => parent::mapPropertyToField($property),
        };
    }

    public function findActive(): array
    {
        $sql = "SELECT * FROM {$this->tableName} 
                WHERE status IN ('pending', 'active', 'overdue')
                ORDER BY start_date";

        $results = $this->db->query($sql);
        return $this->hydrateMultiple($results);
    }

    public function findEndingSoon(\DateTimeImmutable $now): array
    {
        $today = $now->setTime(0, 0);

        return $this->db->query(
            "SELECT r.id, e.name AS equipment_name, DATE(r.end_date) AS end_date
             FROM rentals r
             JOIN equipment e ON e.id = r.equipment_id
             WHERE r.status = 'active'
               AND r.start_date <= :now
               AND r.end_date >= :today
               AND r.end_date < :cutoff
             ORDER BY r.end_date ASC, r.id ASC",
            [
                'now' => $now->format('Y-m-d H:i:s'),
                'today' => $today->format('Y-m-d H:i:s'),
                'cutoff' => $today->modify('+4 days')->format('Y-m-d H:i:s'),
            ]
        );
    }

    /**
     * Trouve les locations en retard (statut 'overdue')
     */
    public function findOverdue(): array
    {
        $sql = "SELECT * FROM {$this->tableName} 
                WHERE status = 'overdue'
                ORDER BY end_date";

        $results = $this->db->query($sql);
        return $this->hydrateMultiple($results);
    }

    /**
     * Trouve les locations retournées
     */
    public function findReturned(): array
    {
        $sql = "SELECT * FROM {$this->tableName} 
                WHERE status = 'returned'
                ORDER BY returned_at DESC";

        $results = $this->db->query($sql);
        return $this->hydrateMultiple($results);
    }

    /**
     * Trouve les locations par statut
     */
    public function findByStatus(RentalStatus $status): array
    {
        $sql = "SELECT * FROM {$this->tableName} 
                WHERE status = :status 
                ORDER BY start_date DESC";

        $results = $this->db->query($sql, ['status' => $status->value]);
        return $this->hydrateMultiple($results);
    }

    /**
     * Trouve les locations par client
     */
    public function findByClient(int $clientId): array
    {
        $sql = "SELECT * FROM {$this->tableName} 
                WHERE client_id = :client_id 
                ORDER BY start_date DESC";

        $results = $this->db->query($sql, ['client_id' => $clientId]);
        return $this->hydrateMultiple($results);
    }

    /**
     * Trouve les locations par équipement
     */
    public function findByEquipment(int $equipmentId): array
    {
        $sql = "SELECT * FROM {$this->tableName} 
                WHERE equipment_id = :equipment_id 
                ORDER BY start_date DESC";

        $results = $this->db->query($sql, ['equipment_id' => $equipmentId]);
        return $this->hydrateMultiple($results);
    }

    /**
     * Trouve les locations dans une période
     */
    public function findByPeriod(\DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        $sql = "SELECT * FROM {$this->tableName} 
                WHERE (
                    (start_date BETWEEN :start AND :end)
                    OR (end_date BETWEEN :start AND :end)
                    OR (start_date <= :start AND end_date >= :end)
                )
                ORDER BY start_date";

        $results = $this->db->query($sql, [
            'start' => $start->format('Y-m-d H:i:s'),
            'end' => $end->format('Y-m-d H:i:s'),
        ]);

        return $this->hydrateMultiple($results);
    }

    /**
     * Trouve les locations d'un client dans une période
     */
    public function findByClientAndPeriod(int $clientId, \DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        $sql = "SELECT * FROM {$this->tableName} 
                WHERE client_id = :client_id
                AND (
                    (start_date BETWEEN :start AND :end)
                    OR (end_date BETWEEN :start AND :end)
                    OR (start_date <= :start AND end_date >= :end)
                )
                ORDER BY start_date";

        $results = $this->db->query($sql, [
            'client_id' => $clientId,
            'start' => $start->format('Y-m-d H:i:s'),
            'end' => $end->format('Y-m-d H:i:s'),
        ]);

        return $this->hydrateMultiple($results);
    }

    /**
     * Recherche avancée de locations
     */
    public function search(array $criteria, ?Criteria $pagination = null): array
    {
        $sql = "SELECT r.*, 
                c.first_name, c.last_name, c.email,
                e.name as equipment_name
                FROM {$this->tableName} r
                LEFT JOIN clients c ON c.id = r.client_id
                LEFT JOIN equipment e ON e.id = r.equipment_id";

        $params = [];
        $conditions = [];

        if (!empty($criteria['client_id'])) {
            $conditions[] = "r.client_id = ?";
            $params[] = $criteria['client_id'];
        }

        if (!empty($criteria['equipment_id'])) {
            $conditions[] = "r.equipment_id = ?";
            $params[] = $criteria['equipment_id'];
        }

        if (!empty($criteria['status'])) {
            if (is_array($criteria['status'])) {
                $placeholders = implode(',', array_fill(0, count($criteria['status']), '?'));
                $conditions[] = "r.status IN ({$placeholders})";
                $params = array_merge($params, $criteria['status']);
            } else {
                $conditions[] = "r.status = ?";
                $params[] = $criteria['status'];
            }
        }

        if (!empty($criteria['start_date_from'])) {
            $conditions[] = "r.start_date >= ?";
            $params[] = $criteria['start_date_from']->format('Y-m-d H:i:s');
        }

        if (!empty($criteria['start_date_to'])) {
            $conditions[] = "r.start_date <= ?";
            $params[] = $criteria['start_date_to']->format('Y-m-d H:i:s');
        }

        if (!empty($criteria['end_date_from'])) {
            $conditions[] = "r.end_date >= ?";
            $params[] = $criteria['end_date_from']->format('Y-m-d H:i:s');
        }

        if (!empty($criteria['end_date_to'])) {
            $conditions[] = "r.end_date <= ?";
            $params[] = $criteria['end_date_to']->format('Y-m-d H:i:s');
        }

        if (isset($criteria['min_price'])) {
            $conditions[] = "r.total_price >= ?";
            $params[] = $criteria['min_price'];
        }

        if (isset($criteria['max_price'])) {
            $conditions[] = "r.total_price <= ?";
            $params[] = $criteria['max_price'];
        }

        if (!empty($criteria['client_name'])) {
            $conditions[] = "(c.first_name LIKE ? OR c.last_name LIKE ?)";
            $search = "%{$criteria['client_name']}%";
            $params[] = $search;
            $params[] = $search;
        }

        if (!empty($criteria['equipment_name'])) {
            $conditions[] = "e.name LIKE ?";
            $params[] = "%{$criteria['equipment_name']}%";
        }

        if (!empty($conditions)) {
            $sql .= " WHERE " . implode(' AND ', $conditions);
        }

        if ($pagination) {
            if ($pagination->getOrder()) {
                $orderClauses = [];
                foreach ($pagination->getOrder() as $field => $direction) {
                    $orderClauses[] = "r.{$field} {$direction}";
                }
                $sql .= " ORDER BY " . implode(', ', $orderClauses);
            } else {
                $sql .= " ORDER BY r.start_date DESC";
            }

            if ($pagination->getLimit() !== null) {
                $sql .= " LIMIT " . $pagination->getLimit();
                if ($pagination->getOffset() !== null) {
                    $sql .= " OFFSET " . $pagination->getOffset();
                }
            }
        }

        $results = $this->db->query($sql, $params);
        return $this->hydrateMultiple($results);
    }

    /**
     * Statistiques des locations avec le champ status
     */
    public function getStatistics(Currency $currency = Currency::EUR): array
    {
        $sql = "SELECT 
                    COUNT(*) as total_rentals,
                    COUNT(DISTINCT client_id) as unique_clients,
                    COUNT(DISTINCT equipment_id) as unique_equipment,
                    SUM(CASE WHEN currency = selected_currency THEN total_price END) as total_revenue,
                    " . self::BOOKING_AMOUNTS . ",
                    AVG(CASE WHEN currency = selected_currency THEN total_price END) as avg_rental_price,
                    AVG(DATEDIFF(end_date, start_date)) as avg_duration_days,
                    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
                    SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active,
                    SUM(CASE WHEN status = 'overdue' THEN 1 ELSE 0 END) as overdue,
                    SUM(CASE WHEN status = 'returned' THEN 1 ELSE 0 END) as returned,
                    SUM(CASE WHEN status = 'damaged' THEN 1 ELSE 0 END) as damaged
                FROM {$this->tableName}
                CROSS JOIN (SELECT ? AS selected_currency, CAST(? AS UNSIGNED) AS unit) cfg";

        $result = $this->db->query($sql, [$currency->value, $currency->minorPerUnit()]);
        $stats = $result[0] ?? [
            'total_rentals' => 0,
            'unique_clients' => 0,
            'unique_equipment' => 0,
            'total_revenue' => 0,
            'confirmed_bookings' => 0,
            'bookings_without_commission' => 0,
            'booking_amount_minor' => 0,
            'platform_commission_minor' => 0,
            'owner_share_minor' => 0,
            'avg_rental_price' => 0,
            'avg_duration_days' => 0,
            'pending' => 0,
            'active' => 0,
            'overdue' => 0,
            'returned' => 0,
            'damaged' => 0,
        ];

        return $this->moneyFields($stats, $currency);
    }

    /**
     * Revenus par mois (uniquement les locations terminées)
     */
    public function getMonthlyRevenue(int $months = 12): array
    {
        $sql = "SELECT 
                    DATE_FORMAT(start_date, '%Y-%m') as month,
                    COUNT(*) as rentals_count,
                    SUM(total_price) as revenue,
                    AVG(total_price) as avg_revenue
                FROM {$this->tableName}
                WHERE status IN ('returned', 'damaged')
                AND currency = 'EUR' AND start_date >= DATE_SUB(NOW(), INTERVAL :months MONTH)
                GROUP BY DATE_FORMAT(start_date, '%Y-%m')
                ORDER BY month DESC";

        return $this->db->query($sql, ['months' => $months]);
    }

    public function getMonthlyBookingAmounts(int $months = 12, Currency $currency = Currency::EUR): array
    {
        $months = min(24, max(1, $months));
        $current = new \DateTimeImmutable('first day of this month midnight');
        $start = $current->modify('-' . ($months - 1) . ' months');
        $end = $current->modify('+1 month');
        $rows = $this->db->query(
            "SELECT DATE_FORMAT(created_at, '%Y-%m') AS month, " . self::BOOKING_AMOUNTS . "
             FROM {$this->tableName}
             CROSS JOIN (SELECT ? AS selected_currency, CAST(? AS UNSIGNED) AS unit) cfg
             WHERE currency = selected_currency AND created_at >= ? AND created_at < ? AND status IN " . self::CONFIRMED_STATUSES . "
             GROUP BY DATE_FORMAT(created_at, '%Y-%m')",
            [$currency->value, $currency->minorPerUnit(), $start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s')]
        );

        $byMonth = array_column($rows, null, 'month');
        $result = [];
        for ($date = $start; $date < $end; $date = $date->modify('+1 month')) {
            $month = $date->format('Y-m');
            $result[] = $this->moneyFields($byMonth[$month] ?? [
                'month' => $month,
                'confirmed_bookings' => 0,
                'bookings_without_commission' => 0,
                'booking_amount_minor' => 0,
                'platform_commission_minor' => 0,
                'owner_share_minor' => 0,
            ], $currency);
        }

        return $result;
    }

    private function moneyFields(array $row, Currency $currency): array
    {
        $row['currency'] = $currency->value;
        foreach (['booking_amount', 'platform_commission', 'owner_share'] as $key) {
            $row[$key . '_minor'] = (int) $row[$key . '_minor'];
            if ($currency === Currency::EUR) {
                $row[$key . '_cents'] = $row[$key . '_minor'];
            }
        }

        return $row;
    }

    /**
     * Top équipements loués
     */
    public function getTopEquipment(int $limit = 10): array
    {
        $sql = "SELECT
                e.id,
                e.name,
                c.name AS category,
                COUNT(r.id) AS rentals_count,
                SUM(r.total_price) AS total_revenue,
                AVG(r.total_price) AS avg_revenue
            FROM equipment e
            JOIN rentals r ON r.equipment_id = e.id
            LEFT JOIN categories c ON c.id = e.category_id
            GROUP BY e.id, e.name, c.name
            ORDER BY rentals_count DESC
            LIMIT :limit";

        return $this->db->query($sql, ['limit' => $limit]);
    }

    /**
     * Vérifie les conflits de disponibilité (exclut les locations retournées)
     */
    public function hasAvailabilityConflict(int $equipmentId, \DateTimeImmutable $start, \DateTimeImmutable $end, ?int $excludeRentalId = null): bool
    {
        $sql = "SELECT COUNT(*) as count 
                FROM {$this->tableName} 
                WHERE equipment_id = :equipment_id
                AND status IN ('pending', 'active', 'overdue')
                AND (
                    (start_date <= :start AND end_date >= :start)
                    OR (start_date <= :end AND end_date >= :end)
                    OR (start_date >= :start AND end_date <= :end)
                )";

        $params = [
            'equipment_id' => $equipmentId,
            'start' => $start->format('Y-m-d H:i:s'),
            'end' => $end->format('Y-m-d H:i:s'),
        ];

        if ($excludeRentalId) {
            $sql .= " AND id != :exclude_id";
            $params['exclude_id'] = $excludeRentalId;
        }

        $result = $this->db->query($sql, $params);
        return (int) ($result[0]['count'] ?? 0) > 0;
    }

    /**
     * Met à jour les statuts en retard (active -> overdue)
     */
    public function updateOverdueStatus(): int
    {
        $sql = "UPDATE {$this->tableName} 
                SET status = 'overdue' 
                WHERE status = 'active' 
                AND end_date < NOW()";

        return $this->db->execute($sql);
    }

    /**
     * Récupère toutes les locations avec pagination
     */
    public function findAllWithPagination(int $limit = 20, int $offset = 0): array
    {
        $sql = "SELECT * FROM {$this->tableName} 
                ORDER BY created_at DESC 
                LIMIT :limit OFFSET :offset";

        $results = $this->db->query($sql, [
            'limit' => $limit,
            'offset' => $offset
        ]);
        return $this->hydrateMultiple($results);
    }

    /**
     * Compte le nombre total de locations
     */
    public function countAll(): int
    {
        $sql = "SELECT COUNT(*) as total FROM {$this->tableName}";
        $result = $this->db->query($sql);
        return (int) ($result[0]['total'] ?? 0);
    }

    /**
     * Compte les locations par statut
     */
    public function countByStatus(RentalStatus $status): int
    {
        $sql = "SELECT COUNT(*) as total FROM {$this->tableName} WHERE status = :status";
        $result = $this->db->query($sql, ['status' => $status->value]);
        return (int) ($result[0]['total'] ?? 0);
    }
}
