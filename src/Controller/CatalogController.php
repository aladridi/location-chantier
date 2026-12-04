<?php

namespace App\Controller;

use App\Core\Database\DatabaseInterface;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Entity\EquipmentImage;
use App\Entity\Enum\Currency;
use App\Entity\RentalPeriod;
use App\Repository\CatalogRepository;
use App\Repository\CategoryRepository;
use App\Repository\EquipmentImageRepository;
use App\Repository\EquipmentRepository;
use App\Service\RentalService;
use App\Service\Payment\IpayTestMode;

class CatalogController
{
    private const PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    public function __construct(
        private CatalogRepository $catalog,
        private CategoryRepository $categories,
        private EquipmentRepository $equipment,
        private EquipmentImageRepository $images,
        private RentalService $rentals,
        private DatabaseInterface $db
    ) {}

    public function list(Request $request): Response
    {
        try {
            $location = $this->text($request->get('location', ''), 160);
            $category = $this->text($request->get('category', ''), 100);
            $start = $request->get('start_date', '');
            $end = $request->get('end_date', '');
            $period = $start === '' && $end === '' ? null : RentalPeriod::fromDates($start, $end);
            $this->validateBookingDates($period);
            $offset = filter_var($request->get('offset', 0), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($offset === false) {
                throw new \InvalidArgumentException('Page invalide.');
            }
        } catch (\InvalidArgumentException $error) {
            return $this->error($error->getMessage(), 400);
        }

        $limit = 24;
        $items = $this->catalog->search($location, $category, $period, $limit + 1, $offset);
        $hasMore = count($items) > $limit;
        $items = array_slice($items, 0, $limit);
        $images = $this->images->findMainImagesForEquipment(array_column($items, 'id'));
        foreach ($items as &$item) {
            $image = $images[$item['id']] ?? null;
            $item['image_url'] = $image && in_array($image->getMimeType(), self::PHOTO_TYPES, true)
                ? $this->photoUrl($image)
                : null;
        }
        unset($item);

        return $this->success([
            'items' => $items,
            'has_more' => $hasMore,
            'page_size' => $limit,
            'categories' => array_map(static fn ($category) => [
                'slug' => $category->getSlug(),
                'name' => $category->getName(),
            ], $this->categories->findActive()),
        ]);
    }

    public function show(Request $request, string $id): Response
    {
        $id = $this->equipmentId($id);
        $listing = $id ? $this->catalog->findPublic($id) : null;
        if (!$listing) {
            return $this->error('Annonce introuvable.', 404);
        }

        $photos = array_filter(
            $this->images->findByEquipment($id),
            static fn (EquipmentImage $image) => in_array($image->getMimeType(), self::PHOTO_TYPES, true)
        );
        $listing['photos'] = array_values(array_map($this->photoUrl(...), $photos));
        return $this->success($listing);
    }

    public function photo(Request $request, string $id, string $photoId): Response
    {
        $id = $this->equipmentId($id);
        $photoId = $this->equipmentId($photoId);
        $image = $id && $photoId && $this->catalog->findPublic($id) ? $this->images->find($photoId) : null;
        if (!$image || !$image->isActive() || $image->getEquipmentId() !== $id
            || !in_array($image->getMimeType(), self::PHOTO_TYPES, true)
        ) {
            return $this->error('Photo introuvable.', 404);
        }

        $file = __DIR__ . '/../../public/uploads/equipment/large/' . basename($image->getFilename());
        $content = is_file($file) ? file_get_contents($file) : false;
        if ($content === false) {
            return $this->error('Photo introuvable.', 404);
        }

        return (new Response($content))
            ->setHeader('Content-Type', $image->getMimeType())
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setHeader('Cache-Control', 'no-store');
    }

    private function photoUrl(EquipmentImage $image): string
    {
        return '/api/catalog/' . $image->getEquipmentId() . '/photos/' . $image->getId();
    }

    public function ownerListing(Request $request, string $id): Response
    {
        $id = $this->equipmentId($id);
        $equipment = $id ? $this->equipment->find($id) : null;
        if (!$equipment || $equipment->getOwnerId() !== $request->getUser()->getId()) {
            return $this->error('Équipement introuvable.', 404);
        }

        return $this->success($this->catalog->getListing($id));
    }

    public function saveOwnerListing(Request $request, string $id): Response
    {
        $id = $this->equipmentId($id);
        if (!$id) {
            return $this->error('Équipement introuvable.', 404);
        }

        try {
            $data = $request->toArray();
            $location = $this->text($data['pickup_location'] ?? '', 160);
            $pickupAddress = array_key_exists('pickup_address', $data) ? $this->text($data['pickup_address'], 255) : null;
            $pickupPoint = $this->pickupPoint($data['pickup_point'] ?? null);
            $updatePickupPoint = array_key_exists('pickup_point', $data);
            $publishPickupPoint = $data['publish_pickup_point'] ?? null;
            if (array_key_exists('publish_pickup_point', $data) && !is_bool($publishPickupPoint)) {
                throw new \InvalidArgumentException('Le réglage de visibilité du repère est invalide.');
            }
            if ($publishPickupPoint === true && $pickupPoint === null) {
                throw new \InvalidArgumentException('Placez un repère sur la carte avant de le publier.');
            }
            if ($updatePickupPoint && $pickupPoint === null) {
                $publishPickupPoint = false;
            }
            $description = $this->text($data['description'] ?? '', 5000);
            $published = $data['published'] ?? null;
            $unavailable = $data['unavailable_periods'] ?? [];
            if (!is_bool($published) || !is_array($unavailable) || !array_is_list($unavailable)) {
                throw new \InvalidArgumentException('Paramètres de publication invalides.');
            }
            if ($published && $location === '') {
                throw new \InvalidArgumentException('Renseigne la ville ou le secteur de retrait avant de publier.');
            }
            $periods = array_map(
                static fn ($range) => RentalPeriod::fromDates($range['start_date'] ?? null, $range['end_date'] ?? null),
                $unavailable
            );
        } catch (\InvalidArgumentException $error) {
            return $this->error($error->getMessage(), 400);
        }

        $this->db->beginTransaction();
        try {
            $equipment = $this->equipment->lockForRental($id);
            if (!$equipment || $equipment->getOwnerId() !== $request->getUser()->getId()) {
                $this->db->rollback();
                return $this->error('Équipement introuvable.', 404);
            }
            foreach ($periods as $period) {
                if ($this->catalog->hasRentalOverlap($id, $period)) {
                    $this->db->rollback();
                    return $this->error('Une période indisponible chevauche une location existante.', 409);
                }
            }
            $this->catalog->saveListing(
                $id, $location, $description, $published, $periods,
                $pickupAddress, $pickupPoint, $updatePickupPoint, $publishPickupPoint
            );
            $listing = $this->catalog->getListing($id);
            $this->db->commit();
        } catch (\Throwable $error) {
            $this->db->rollback();
            throw $error;
        }

        return $this->success($listing);
    }

    public function quote(Request $request, string $id): Response
    {
        return $this->bookingRequest($request, $id, false);
    }

    public function reserve(Request $request, string $id): Response
    {
        return $this->bookingRequest($request, $id, true);
    }

    private function bookingRequest(Request $request, string $id, bool $confirm): Response
    {
        $id = $this->equipmentId($id);
        if (!$id) {
            return $this->error('Annonce introuvable.', 404);
        }

        try {
            $data = $request->toArray();
            $period = RentalPeriod::fromDates($data['start_date'] ?? null, $data['end_date'] ?? null);
            $this->validateBookingDates($period);
            $user = $request->getUser();
            if (!$confirm) {
                $quote = $this->rentals->quoteReservation($user, $id, $period);
                $quote['test_payment'] = IpayTestMode::enabledFor($request)
                    && $quote['currency'] === Currency::TND->value && $quote['amount_minor'] > 0;
                return $this->success($quote);
            }

            $hasMinorAmount = array_key_exists('amount_minor', $data);
            $price = $hasMinorAmount
                ? $data['amount_minor']
                : filter_var($data['price_cents'] ?? null, FILTER_VALIDATE_INT);
            $requestedCurrency = $data['currency'] ?? ($hasMinorAmount ? null : Currency::EUR->value);
            $currency = is_string($requestedCurrency) ? Currency::tryFrom($requestedCurrency) : null;
            if (!is_int($price) || $price < 0 || $currency === null || (!$hasMinorAmount && $currency !== Currency::EUR)) {
                throw new \InvalidArgumentException('Calcule le prix avant de confirmer la réservation.');
            }
            $rental = $this->rentals->reserveForDates($user, $id, $period, $price, $currency, IpayTestMode::enabledFor($request));
            return $this->success([
                'id' => $rental->getId(),
                'total_price' => $rental->getTotalPrice(),
                'currency' => $rental->getCurrency()->value,
                'test_payment' => $rental->getTestPaymentStatus() !== null,
            ], 201);
        } catch (\InvalidArgumentException $error) {
            return $this->error($error->getMessage(), 400);
        } catch (\OutOfBoundsException $error) {
            return $this->error($error->getMessage(), 404);
        } catch (\DomainException $error) {
            return $this->error($error->getMessage(), 409);
        }
    }

    private function validateBookingDates(?RentalPeriod $period): void
    {
        if ($period && $period->start < new \DateTimeImmutable('today')) {
            throw new \InvalidArgumentException('La date de retrait ne peut pas être passée.');
        }
    }

    private function pickupPoint(mixed $value): ?array
    {
        if ($value === null) {
            return null;
        }

        $latitude = $value['latitude'] ?? null;
        $longitude = $value['longitude'] ?? null;
        if ((!is_int($latitude) && !is_float($latitude)) || !is_finite($latitude) || abs($latitude) > 90
            || (!is_int($longitude) && !is_float($longitude)) || !is_finite($longitude) || abs($longitude) > 180) {
            throw new \InvalidArgumentException('Le point de retrait doit contenir des coordonnées valides.');
        }

        return ['latitude' => $latitude, 'longitude' => $longitude];
    }

    private function text(mixed $value, int $maxLength): string
    {
        if (!is_string($value) || mb_strlen(trim($value)) > $maxLength) {
            throw new \InvalidArgumentException("Le texte doit contenir au maximum $maxLength caractères.");
        }
        return trim($value);
    }

    private function equipmentId(string $id): int|false
    {
        return filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    }

    private function success(array $data, int $status = 200): Response
    {
        return (new Response())->json(['success' => true, 'data' => $data], $status);
    }

    private function error(string $message, int $status): Response
    {
        return (new Response())->json(['error' => $message], $status);
    }
}
