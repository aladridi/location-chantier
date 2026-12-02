<?php
namespace App\Observer;

use App\Entity\Rental;

class RentalNotification
{
    public function onRentalCreated(array $data): void
    {
        $rental = $data['rental'] ?? null;
        if (!$rental instanceof Rental) {
            return;
        }

        // Simulation d'envoi d'email ou notification
        $message = sprintf(
            "📧 Nouvelle location créée :\n" .
            "Client: %s\n" .
            "Équipement: %s\n" .
            "Période: %s\n" .
            "Prix total: %.*f %s\n" .
            "Statut: %s",
            $rental->getRenterName(),
            $rental->getEquipment()->getName(),
            $rental->getFormattedDateRange(),
            $rental->getCurrency()->decimals(),
            $rental->getTotalPrice(),
            $rental->getCurrency()->value,
            $rental->getStatusLabel()
        );

        error_log($message);
    }

    public function onRentalReturned(array $data): void
    {
        $rental = $data['rental'] ?? null;
        if (!$rental instanceof Rental) {
            return;
        }

        $message = sprintf(
            "📦 Location retournée :\n" .
            "ID: %d\n" .
            "Client: %s\n" .
            "Équipement: %s\n" .
            "Durée: %d jours\n" .
            "Pénalités: %.*f %s",
            $rental->getId(),
            $rental->getRenterName(),
            $rental->getEquipment()->getName(),
            $rental->getDurationInDays(),
            $rental->getCurrency()->decimals(),
            $rental->getPenaltyAmount(),
            $rental->getCurrency()->value
        );

        error_log($message);
    }
}