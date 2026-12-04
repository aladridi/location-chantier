<?php

use App\Core\Container\Container;
use App\Core\Database\Database;
use App\Core\Upload\ImageUpload;
use App\Repository\EquipmentImageRepository;
use App\Repository\UserRepository;
use App\Service\Auth\PasswordHasher;

require __DIR__ . '/../../vendor/autoload.php';

$database = getenv('CATALOG_TEST_DB');
$baseUrl = getenv('CATALOG_TEST_URL');
if (!$database || !preg_match('/^[a-z0-9_]*_(?:test|demo)(?:_[a-z0-9_]+)?$/D', $database)
    || !$baseUrl || !preg_match('#^http://(?:localhost|127\.0\.0\.1):[0-9]+$#D', $baseUrl)
) {
    throw new RuntimeException('Set CATALOG_TEST_DB to a dedicated test or demo schema and CATALOG_TEST_URL to a local PHP server with at least two workers.');
}

$_ENV['DB_NAME'] = $database;
Dotenv\Dotenv::createImmutable(__DIR__ . '/../..')->load();
$makeContainer = static function (): Container {
    $container = new Container();
    (require __DIR__ . '/../../config/services.php')($container);
    return $container;
};
$container = $makeContainer();
$db = $container->get(Database::class);
$monitor = $makeContainer()->get(Database::class);
if ($db->query('SELECT DATABASE() AS name')[0]['name'] !== $database
    || !$db->query("SELECT version FROM schema_migrations WHERE version = '0003_catalog_reservations.php'")
) {
    throw new RuntimeException('The test server needs the migrated test schema.');
}

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function makeRequest(string $url, string $path, string $method = 'GET', ?array $data = null, string $cookie = ''): CurlHandle
{
    $curl = curl_init($url . $path);
    curl_setopt_array($curl, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_COOKIE => $cookie,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_TIMEOUT => 12,
    ]);
    if ($data !== null) {
        if (array_filter($data, static fn ($value) => $value instanceof CURLFile)) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, $data);
        } else {
            curl_setopt($curl, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($data, JSON_THROW_ON_ERROR));
        }
    }
    return $curl;
}

function getResult(CurlHandle $request, string|false|null $result): array
{
    check(is_string($result), 'HTTP request failed: ' . curl_error($request));
    $headerSize = curl_getinfo($request, CURLINFO_HEADER_SIZE);
    $headers = substr($result, 0, $headerSize);
    $body = substr($result, $headerSize);
    preg_match('/^Set-Cookie: ([^;\r\n]+)/im', $headers, $cookie);
    return [curl_getinfo($request, CURLINFO_RESPONSE_CODE), json_decode($body, true), $cookie[1] ?? '', $body];
}

$send = static function (string $path, int $expected, string $method = 'GET', ?array $data = null, string $cookie = '') use ($baseUrl): array {
    $request = makeRequest($baseUrl, $path, $method, $data, $cookie);
    [$status, $json, $session, $body] = getResult($request, curl_exec($request));
    check($status === $expected, "$method $path returned $status, expected $expected: " . substr($body, 0, 350));
    return [$json['data'] ?? null, $session, $body];
};

$name = 'Catalogue ' . bin2hex(random_bytes(8));
$password = bin2hex(random_bytes(16));
$testUsers = [];
$equipmentIds = [];
$photoFile = null;
try {
    $users = $container->get(UserRepository::class);
    $hasher = $container->get(PasswordHasher::class);
    $passwordHash = $hasher->hash($password);
    $cookies = [];
    foreach (['owner', 'first', 'second', 'admin'] as $role) {
        $username = "$role-" . substr($name, -16);
        $roles = $role === 'admin' ? ['ROLE_USER', 'ROLE_ADMIN'] : ['ROLE_USER'];
        $user = $users->createUser($username, "$username@example.test", $passwordHash, $roles);
        $testUsers[$role] = $user->getId();
        [$info, $cookies[$role]] = $send('/api/auth/login', 200, 'POST', ['identifier' => $username, 'password' => $password]);
        check($info['user']['id'] === $user->getId() && $cookies[$role] !== '', 'Test server must use the test schema.');
    }
    $signupName = 'inscrit-' . substr($name, -16);
    [$signup] = $send('/api/auth/register', 201, 'POST', [
        'username' => $signupName,
        'email' => "$signupName@example.test",
        'password' => $password,
        'password_confirm' => $password,
    ]);
    $testUsers['signup'] = $signup['user']['id'];
    $send('/api/clients/accounts', 401);
    $send('/api/clients/accounts', 403, cookie: $cookies['first']);
    $send('/api/clients/accounts?offset=-1', 400, cookie: $cookies['admin']);
    [$registeredClients] = $send('/api/clients/accounts?search=' . rawurlencode($signupName), 200, cookie: $cookies['admin']);
    check(count($registeredClients) === 1 && $registeredClients[0]['id'] === $testUsers['signup']
        && $registeredClients[0]['email'] === "$signupName@example.test", 'A new registration must be visible to administrators.');
    check(array_keys($registeredClients[0]) === ['id', 'username', 'email', 'active', 'created_at'], 'The account list must expose only directory fields.');
    [$adminClients] = $send('/api/clients/accounts?search=' . rawurlencode('admin-' . substr($name, -16)), 200, cookie: $cookies['admin']);
    check($adminClients === [], 'Administrators must be excluded from the list of registered clients.');
    [$statsBefore] = $send('/api/rentals/stats', 200, cookie: $cookies['admin']);
    $send('/api/rentals/monthly-bookings', 401);
    $send('/api/rentals/monthly-bookings', 403, cookie: $cookies['first']);
    $send('/api/rentals/monthly-bookings?months=0', 400, cookie: $cookies['admin']);
    [$monthsBefore] = $send('/api/rentals/monthly-bookings', 200, cookie: $cookies['admin']);

    $send('/api/catalog', 200);
    $category = 'terrassement';
    [$equipment] = $send('/api/equipment', 201, 'POST', [
        'name' => $name, 'category' => $category, 'daily_rate' => 100, 'currency' => 'EUR', 'serial_number' => 'PRIVATE-SERIAL',
    ], $cookies['owner']);
    $equipmentId = $equipment['id'];
    $equipmentIds[] = $equipmentId;

    $send('/api/owners', 401);
    $send('/api/owners', 403, cookie: $cookies['owner']);
    $send('/api/owners', 403, cookie: $cookies['first']);
    $send('/api/owners?offset=-1', 400, cookie: $cookies['admin']);
    [$owners] = $send('/api/owners', 200, cookie: $cookies['admin']);
    $ownersById = array_column($owners, null, 'id');
    $listedOwner = $ownersById[$testUsers['owner']] ?? null;
    check(($listedOwner['equipment_count'] ?? null) === 1 && $listedOwner['active'] === true, 'Accounts with owned equipment must appear before publication.');
    check(array_keys($listedOwner) === ['id', 'username', 'email', 'active', 'equipment_count', 'commission_basis_points'], 'The list must expose only the owner fields.');
    check(!isset($ownersById[$testUsers['first']]) && !isset($ownersById[$testUsers['second']]) && !isset($ownersById[$testUsers['admin']]), 'Accounts without equipment are excluded.');
    check($listedOwner['commission_basis_points'] === null, 'Owners start without a configured commission.');
    $commissionPath = '/api/owners/' . $testUsers['owner'] . '/commission';
    $commissionBody = static fn (?int $rate): array => ['commission_basis_points' => $rate];
    $send($commissionPath, 401, 'PUT', $commissionBody(2125));
    $send($commissionPath, 403, 'PUT', $commissionBody(2125), $cookies['owner']);
    $send($commissionPath, 403, 'PUT', $commissionBody(2125), $cookies['first']);
    $send($commissionPath, 400, 'PUT', [], $cookies['admin']);
    $send($commissionPath, 400, 'PUT', $commissionBody(-1), $cookies['admin']);
    $send($commissionPath, 400, 'PUT', $commissionBody(10001), $cookies['admin']);
    $send('/api/owners/' . $testUsers['first'] . '/commission', 404, 'PUT', $commissionBody(2125), $cookies['admin']);
    [$newRate] = $send($commissionPath, 200, 'PUT', $commissionBody(2125), $cookies['admin']);
    check($newRate === $commissionBody(2125), 'An administrator can set a rate with two decimal places.');
    [$owners] = $send('/api/owners', 200, cookie: $cookies['admin']);
    check(array_column($owners, 'commission_basis_points', 'id')[$testUsers['owner']] === 2125, 'The owner list must return the saved rate.');

    $listingPath = "/api/equipment/$equipmentId/listing";
    $publicPath = "/api/catalog/$equipmentId";
    $send($publicPath, 404);
    $send($listingPath, 404, cookie: $cookies['first']);
    [$draftListing] = $send($listingPath, 200, cookie: $cookies['owner']);
    check($draftListing['pickup_address'] === '' && $draftListing['pickup_point'] === null
        && $draftListing['publish_pickup_point'] === false, 'Drafts start without a pickup address or public pin.');

    [$rentable] = $send('/api/equipment?scope=rentable', 200, cookie: $cookies['first']);
    check(!in_array($equipmentId, array_column($rentable, 'id'), true), 'The authenticated equipment list must hide drafts.');
    $send("/api/rentals/estimate?equipment_id=$equipmentId&days=2", 404, cookie: $cookies['first']);
    $send('/api/rentals', 400, 'POST', ['equipment_id' => $equipmentId, 'days' => 2], $cookies['first']);

    $photoFile = tempnam(sys_get_temp_dir(), 'catalog-photo-');
    imagepng(imagecreatetruecolor(32, 32), $photoFile);
    $send("/api/equipment/$equipmentId/images", 201, 'POST', ['image' => new CURLFile($photoFile, 'image/png', 'catalog.png')], $cookies['owner']);

    $day = static fn (int $offset): string => (new DateTimeImmutable('today'))->modify("+$offset days")->format('Y-m-d');
    $period = static fn (int $start, int $end): array => ['start_date' => $day($start), 'end_date' => $day($end)];
    $listing = ['pickup_location' => $name, 'description' => 'Description publique', 'published' => true, 'unavailable_periods' => [$period(5, 7)]];
    $send($listingPath, 404, 'PUT', $listing, $cookies['first']);
    $send($listingPath, 400, 'PUT', $listing + ['pickup_point' => ['latitude' => 91, 'longitude' => 0]], $cookies['owner']);
    $pickup = ['pickup_address' => '14 Avenue de Paris, Tunis', 'pickup_point' => ['latitude' => 36.8012345, 'longitude' => 10.1823456]];
    $send($listingPath, 200, 'PUT', $listing + $pickup, $cookies['owner']);
    $send($listingPath, 200, 'PUT', $listing, $cookies['owner']);
    [$storedListing] = $send($listingPath, 200, cookie: $cookies['owner']);
    check(array_intersect_key($storedListing, $pickup) === $pickup, 'The saved pickup must survive a legacy listing update.');
    [$rentable] = $send('/api/equipment?scope=rentable', 200, cookie: $cookies['first']);
    check(in_array($equipmentId, array_column($rentable, 'id'), true), 'The authenticated equipment list must include published equipment.');


    [$public] = $send($publicPath, 200);
    $allowed = ['id', 'name', 'daily_rate', 'category', 'category_label', 'pickup_location', 'description', 'photos', 'currency'];
    check(array_diff(array_keys($public), $allowed) === [] && count($public['photos']) === 1, 'Unexpected public fields or missing photo.');
    $send($listingPath, 400, 'PUT', $listing + ['publish_pickup_point' => true], $cookies['owner']);
    $send($listingPath, 200, 'PUT', $listing + $pickup + ['publish_pickup_point' => true], $cookies['owner']);
    [$publicWithPin] = $send($publicPath, 200);
    check($publicWithPin['pickup_point'] === $pickup['pickup_point'] && !array_key_exists('pickup_address', $publicWithPin),
        'The public detail may include the opted-in pin while keeping the private address out of the response.');
    [$clearedListing] = $send($listingPath, 200, 'PUT', $listing + ['pickup_point' => null], $cookies['owner']);
    check($clearedListing['pickup_point'] === null && $clearedListing['publish_pickup_point'] === false
        && $clearedListing['pickup_address'] === $pickup['pickup_address'], 'Removing the pin must stop sharing and preserve the address.');
    [$publicWithoutPin] = $send($publicPath, 200);
    check(!array_key_exists('pickup_point', $publicWithoutPin), 'The public detail must drop the removed pin.');
    [, , $photo] = $send($public['photos'][0], 200);
    check(str_starts_with($photo, "\x89PNG"), 'The public photo response must contain the uploaded image.');

    $filter = static fn (array $query): string => '/api/catalog?' . http_build_query($query);
    $matching = ['location' => $name, 'category' => $category];
    [$available] = $send($filter($matching + $period(3, 5)), 200);
    check(array_column($available['items'], 'id') === [$equipmentId] && $available['items'][0]['image_url'] !== null, 'Catalog filters must return the matching equipment with its photo.');
    [$blocked] = $send($filter($matching + $period(4, 6)), 200);
    [$wrongCity] = $send($filter(['location' => 'Other ' . $name]), 200);
    [$wrongCategory] = $send($filter(['location' => $name, 'category' => 'missing-' . $category]), 200);
    check($blocked['items'] === [] && $wrongCity['items'] === [] && $wrongCategory['items'] === [], 'Catalog must filter by period, city and category.');

    $quotePath = "$publicPath/quote";
    $bookingPath = "$publicPath/reservations";
    $send($quotePath, 401, 'POST', $period(8, 10));
    $send($quotePath, 409, 'POST', $period(8, 10), $cookies['owner']);
    $send($quotePath, 400, 'POST', ['start_date' => '2030-02-30', 'end_date' => '2030-03-05'], $cookies['first']);
    $send($quotePath, 409, 'POST', $period(5, 6), $cookies['first']);
    [$quote] = $send($quotePath, 200, 'POST', $period(8, 10), $cookies['first']);
    check($quote['days'] === 2 && $quote['price_cents'] > 0, 'The server quote must include the duration and price.');
    $send($bookingPath, 409, 'POST', $period(8, 10) + ['price_cents' => $quote['price_cents'] + 1], $cookies['first']);

    $slot = $period(8, 10) + ['price_cents' => $quote['price_cents']];
    $concurrent = curl_multi_init();
    $requests = [
        makeRequest($baseUrl, $bookingPath, 'POST', $slot, $cookies['first']),
        makeRequest($baseUrl, $bookingPath, 'POST', $slot, $cookies['second']),
    ];
    foreach ($requests as $request) {
        curl_multi_add_handle($concurrent, $request);
    }

    $db->beginTransaction();
    try {
        $db->query('SELECT id FROM equipment WHERE id = ? FOR UPDATE', [$equipmentId]);
        $deadline = microtime(true) + 5;
        do {
            curl_multi_exec($concurrent, $running);
            $waiting = array_filter($monitor->query('SHOW FULL PROCESSLIST'), static function (array $process) use ($database, $equipmentId): bool {
                $sql = $process['Info'] ?? '';
                return $process['db'] === $database && preg_match("/^SELECT \* FROM equipment WHERE id = '?$equipmentId'? FOR UPDATE$/", $sql);
            });
            if (count($waiting) === 2) {
                break;
            }
            usleep(20000);
        } while ($running > 0 && microtime(true) < $deadline);
        check(count($waiting) === 2, 'Both HTTP requests must reach the equipment lock concurrently.');
    } finally {
        $db->rollback();
    }

    do {
        curl_multi_exec($concurrent, $running);
        if ($running > 0) {
            curl_multi_select($concurrent, 0.2);
        }
    } while ($running > 0);
    $results = [];
    foreach ($requests as $request) {
        $results[] = getResult($request, curl_multi_getcontent($request));
        curl_multi_remove_handle($concurrent, $request);
    }
    $statuses = array_column($results, 0);
    sort($statuses);
    check($statuses === [201, 409], 'Concurrent bookings must produce one 201 and one 409: ' . json_encode($results));

    $winner = $results[0][0] === 201 ? $results[0][1]['data'] : $results[1][1]['data'];
    $winnerRole = $results[0][0] === 201 ? 'first' : 'second';
    $loserRole = $winnerRole === 'first' ? 'second' : 'first';
    check((float) $winner['total_price'] === (float) $quote['total_price'], 'The final price must match the quote.');
    check($winner['test_payment'] === false, 'A euro booking must not open the test checkout.');
    [$ownerRental] = $send('/api/rentals/' . $winner['id'], 200, cookie: $cookies['owner']);
    [$renterRental] = $send('/api/rentals/' . $winner['id'], 200, cookie: $cookies[$winnerRole]);
    [$adminRental] = $send('/api/rentals/' . $winner['id'], 200, cookie: $cookies['admin']);
    $expectedCommission = (int) round($quote['price_cents'] * 0.2125);
    check($ownerRental['commission'] === [
        'rate_basis_points' => 2125,
        'platform_amount_minor' => $expectedCommission,
        'owner_amount_minor' => $quote['price_cents'] - $expectedCommission,
        'platform_amount_cents' => $expectedCommission,
        'owner_amount_cents' => $quote['price_cents'] - $expectedCommission,
    ], 'The commission must split the original quote between the owner and platform.');
    check($adminRental['commission'] === $ownerRental['commission'] && !array_key_exists('commission', $renterRental), 'Only the owner and administrators can see the split.');
    $send('/api/rentals/' . $winner['id'], 404, cookie: $cookies[$loserRole]);
    check($ownerRental['status_label'] === 'Réservée' && !$ownerRental['can_return'], 'Future bookings cannot be returned before pickup.');

    $send($commissionPath, 200, 'PUT', $commissionBody(0), $cookies['admin']);
    [$previous] = $send('/api/rentals/' . $winner['id'], 200, cookie: $cookies['admin']);
    check($previous['commission'] === $ownerRental['commission'], 'Changing the rate must leave existing bookings intact.');

    [$nextQuote] = $send($quotePath, 200, 'POST', $period(10, 12), $cookies[$loserRole]);
    [$nextBooking] = $send($bookingPath, 201, 'POST', $period(10, 12) + ['price_cents' => $nextQuote['price_cents']], $cookies[$loserRole]);
    [$nextRental] = $send('/api/rentals/' . $nextBooking['id'], 200, cookie: $cookies['owner']);
    check($nextRental['commission'] === [
        'rate_basis_points' => 0,
        'platform_amount_minor' => 0,
        'owner_amount_minor' => $nextQuote['price_cents'],
        'platform_amount_cents' => 0,
        'owner_amount_cents' => $nextQuote['price_cents'],
    ], 'A zero rate is a configured commission.');
    $count = $db->query('SELECT COUNT(*) AS total FROM rentals WHERE equipment_id = ?', [$equipmentId])[0]['total'];
    check((int) $count === 2, 'Only the two consecutive bookings should have persisted.');

    $summer = new DateTimeImmutable('first day of July this year midnight');
    if ($summer <= new DateTimeImmutable('+20 days')) {
        $summer = $summer->modify('+1 year');
    }
    $datedQuotes = [
        1 => 10000,
        6 => 51000,
        7 => 53550,
        8 => 68000,
        13 => 104000,
        14 => 106400,
        30 => 213750,
        31 => 220875,
        60 => 427500,
        61 => 434625,
        90 => 636250,
        91 => 648375,
    ];
    foreach ($datedQuotes as $duration => $expectedCents) {
        $dates = [
            'start_date' => $summer->format('Y-m-d'),
            'end_date' => $summer->modify("+$duration days")->format('Y-m-d'),
        ];
        [$daysQuote] = $send($quotePath, 200, 'POST', $dates, $cookies['first']);
        check($daysQuote['days'] === $duration && $daysQuote['price_cents'] === $expectedCents, "Unexpected quote for $duration days: " . json_encode($daysQuote));
        if ($duration === 90) {
            $monthlyDates = $dates;
        }
    }
    $send($commissionPath, 200, 'PUT', $commissionBody(null), $cookies['admin']);
    [$monthly] = $send($bookingPath, 201, 'POST', $monthlyDates + ['price_cents' => $datedQuotes[90]], $cookies['first']);
    [$monthlyRental] = $send('/api/rentals/' . $monthly['id'], 200, cookie: $cookies['first']);
    check((float) $monthlyRental['total_price'] === 6362.5, 'The confirmed monthly booking price must match the quote.');
    [$unconfigured] = $send('/api/rentals/' . $monthly['id'], 200, cookie: $cookies['admin']);
    check(array_key_exists('commission', $unconfigured) && $unconfigured['commission'] === null, 'An unset rate must be distinguishable from zero.');

    $send($commissionPath, 200, 'PUT', $commissionBody(10000), $cookies['admin']);
    [$immediate] = $send('/api/rentals', 201, 'POST', ['equipment_id' => $equipmentId, 'days' => 1], $cookies['first']);
    [$immediateAsOwner] = $send('/api/rentals/' . $immediate['rental']['id'], 200, cookie: $cookies['owner']);
    check($immediateAsOwner['commission']['rate_basis_points'] === 10000
        && $immediateAsOwner['commission']['owner_amount_cents'] === 0, 'Immediate rentals also retain the configured rate.');


    $immediateCents = $immediateAsOwner['commission']['platform_amount_cents'];
    $testBookingCents = $quote['price_cents'] + $nextQuote['price_cents'] + $datedQuotes[90] + $immediateCents;
    $amountDeltas = [
        'confirmed_bookings' => 4,
        'bookings_without_commission' => 1,
        'booking_amount_cents' => $testBookingCents,
        'platform_commission_cents' => $expectedCommission + $immediateCents,
        'owner_share_cents' => $quote['price_cents'] - $expectedCommission + $nextQuote['price_cents'],
    ];

    $db->execute('UPDATE rentals SET penalty_amount = ? WHERE id = ?', [25, $winner['id']]);
    [$statsAfter] = $send('/api/rentals/stats', 200, cookie: $cookies['admin']);
    [$monthsAfter] = $send('/api/rentals/monthly-bookings', 200, cookie: $cookies['admin']);
    check(count($monthsAfter) === 12 && $monthsAfter[11]['month'] === date('Y-m'), 'The dashboard must include the current and previous eleven calendar months.');
    foreach ($amountDeltas as $metric => $delta) {
        check((int) $statsAfter[$metric] - (int) $statsBefore[$metric] === $delta, "Unexpected dashboard total for $metric.");
        check((int) $monthsAfter[11][$metric] - (int) $monthsBefore[11][$metric] === $delta, "Unexpected month-of-booking total for $metric.");
    }

    $db->execute("UPDATE rentals SET status = 'pending' WHERE id = ?", [$monthly['id']]);
    [$afterPending] = $send('/api/rentals/stats', 200, cookie: $cookies['admin']);
    check((int) $statsAfter['booking_amount_cents'] - (int) $afterPending['booking_amount_cents'] === $datedQuotes[90]
        && (int) $statsAfter['bookings_without_commission'] - (int) $afterPending['bookings_without_commission'] === 1,
        'Pending rentals must be excluded from booked volume and missing-rate counts.');
    $db->execute("UPDATE rentals SET status = 'active' WHERE id = ?", [$monthly['id']]);

    $overlap = array_replace($listing, ['unavailable_periods' => [$period(9, 11)]]);
    $send($listingPath, 409, 'PUT', $overlap, $cookies['owner']);
    $listing['published'] = false;
    $send($listingPath, 200, 'PUT', $listing, $cookies['owner']);
    $send($publicPath, 404);
    $send($public['photos'][0], 404);
    $send($bookingPath, 404, 'POST', $slot, $cookies['first']);

    [$dinarBefore] = $send('/api/rentals/stats?currency=TND', 200, cookie: $cookies['admin']);
    [$euroBefore] = $send('/api/rentals/stats?currency=EUR', 200, cookie: $cookies['admin']);
    [$dinarEquipment] = $send('/api/equipment', 201, 'POST', [
        'name' => $name . ' TND', 'category' => $category, 'daily_rate' => 52.347,
    ], $cookies['owner']);
    $dinarId = $dinarEquipment['id'];
    $equipmentIds[] = $dinarId;
    check($dinarEquipment['currency'] === 'TND' && (float) $dinarEquipment['daily_rate'] === 52.347, 'New Tunisian equipment accepts prices to the millime.');
    $listing['published'] = true;
    $send("/api/equipment/$dinarId/listing", 200, 'PUT', $listing, $cookies['owner']);
    $send($commissionPath, 200, 'PUT', $commissionBody(2125), $cookies['admin']);
    $dinarDates = ['start_date' => $summer->format('Y-m-d'), 'end_date' => $summer->modify('+1 day')->format('Y-m-d')];
    [$dinarQuote] = $send("/api/catalog/$dinarId/quote", 200, 'POST', $dinarDates, $cookies['first']);
    check($dinarQuote['currency'] === 'TND' && $dinarQuote['amount_minor'] === 52347
        && !array_key_exists('price_cents', $dinarQuote), 'The Tunisian quote is expressed in millimes.');
    $send("/api/catalog/$dinarId/reservations", 409, 'POST', $dinarDates + ['amount_minor' => 52347, 'currency' => 'EUR'], $cookies['first']);
    [$dinarBooking] = $send("/api/catalog/$dinarId/reservations", 201, 'POST', $dinarDates + ['amount_minor' => 52347, 'currency' => 'TND'], $cookies['first']);
    $send("/api/equipment/$dinarId", 200, 'PUT', ['daily_rate' => 52.34, 'currency' => 'EUR'], $cookies['owner']);
    [$dinarRental] = $send('/api/rentals/' . $dinarBooking['id'], 200, cookie: $cookies['admin']);
    check($dinarRental['currency'] === 'TND' && (float) $dinarRental['total_price'] === 52.347
        && $dinarRental['commission']['platform_amount_minor'] === 11124 && $dinarRental['commission']['owner_amount_minor'] === 41223,
        'A booking keeps its original currency, amount and rounded commission after a listing edit.');
    [$dinarAfter] = $send('/api/rentals/stats?currency=TND', 200, cookie: $cookies['admin']);
    [$euroAfter] = $send('/api/rentals/stats?currency=EUR', 200, cookie: $cookies['admin']);
    check($dinarAfter['booking_amount_minor'] - $dinarBefore['booking_amount_minor'] === 52347
        && $dinarAfter['platform_commission_minor'] - $dinarBefore['platform_commission_minor'] === 11124
        && $euroAfter['booking_amount_minor'] === $euroBefore['booking_amount_minor'],
        'The dashboard must keep amounts and commissions separate by currency.');

    echo "Public catalog, owner permissions, photo, filters, quote and rental visibility verified.\n";
    echo "Owner commission permissions, validation, split, and historical rate verified.\n";
    echo "Dashboard totals, missing rates and month of booking verified.\n";
    echo "12 dated quotes and the confirmed monthly price verified.\n";
    echo "Dinar quotes, commission, currency retention and separated totals verified.\n";
    echo "Two simultaneous requests: HTTP 201 and 409. Two adjacent bookings persisted.\n";
} finally {
    foreach ($equipmentIds as $equipmentId) {
        $images = $container->get(EquipmentImageRepository::class);
        $uploader = $container->get(ImageUpload::class);
        foreach ($images->findByEquipment($equipmentId) as $image) {
            $uploader->delete($image->getFilename(), 'equipment');
        }
        $db->execute('DELETE FROM equipment_images WHERE equipment_id = ?', [$equipmentId]);
        $db->execute('DELETE FROM rentals WHERE equipment_id = ?', [$equipmentId]);
        $db->execute('DELETE FROM equipment WHERE id = ?', [$equipmentId]);
    }
    foreach ($testUsers as $userId) {
        $db->execute('DELETE FROM users WHERE id = ?', [$userId]);
    }
    if (is_string($photoFile)) {
        unlink($photoFile);
    }
}
