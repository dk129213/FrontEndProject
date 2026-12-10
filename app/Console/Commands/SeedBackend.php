<?php

namespace App\Console\Commands;

use App\Support\Catalog;
use Illuminate\Console\Command;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Fills an empty backend with this site's sample data (resources/data), using only the
 * backend's public API, the way a person in the back office would:
 * the admin adds the extras, the sales team and the customers; each salesperson adds their
 * cars with photos; customers check out; the sales team completes or cancels those sales.
 * Does nothing when the backend already has cars. Run by Docker (compose.yaml).
 */
class SeedBackend extends Command
{
    protected $signature = 'riva:seed-backend';

    protected $description = 'Put the sample cars, extras, staff and customers into an empty backend';

    /** A card the backend's simulated payment accepts. */
    private const TEST_CARD = ['card_number' => '4242424242424242', 'exp_month' => 12, 'exp_year' => 2030, 'cvc' => '123'];

    /** Login tokens by email. */
    private array $tokens = [];

    public function handle(): int
    {
        $api = rtrim((string) config('riva.api_url'), '/');
        $password = (string) env('RIVA_DEMO_PASSWORD', '');
        $adminEmail = (string) env('RIVA_ADMIN_EMAIL', 'admin@rivamotors.example');
        if ($api === '' || strlen($password) < 12) {
            $this->error('Set RIVA_API_URL and RIVA_DEMO_PASSWORD (at least 12 characters).');

            return self::FAILURE;
        }

        // Every step adds only what is missing, so a run that stopped half way can simply run again
        $data = require resource_path('data/backoffice.php');
        $cars = require resource_path('data/cars.php');
        $users = collect($data['users'])->keyBy('id');
        $admin = $this->login($api, $adminEmail, $password);

        if ($this->apiCall('GET', $api, 'sales.json', $admin)->json('data')) {
            $this->info('The backend already has the sample data. Nothing to do.');

            return self::SUCCESS;
        }

        // Extras, by sample id
        $additionIds = [];
        $existingExtras = collect($this->apiCall('GET', $api, 'additions/all.json', $admin)->json('data'))->keyBy('name');
        foreach ($data['additions'] as $addition) {
            $made = $existingExtras[$addition['name']] ?? $this->apiCall('POST', $api, 'additions', $admin, [
                'name' => $addition['name'],
                'description' => $addition['description'],
                'price' => $addition['price'],
                'is_active' => $addition['is_active'],
            ])->json('data');
            $additionIds[$addition['id']] = $made['id'];
        }
        $this->line('Extras: '.count($additionIds));

        // Sales team and customers (the admin account already exists)
        $existingEmails = collect($this->apiCall('GET', $api, 'users.json', $admin)->json('data'))->pluck('email')->map(fn ($e) => strtolower($e));
        foreach ($users as $user) {
            if ($user['role'] === 'admin' || $existingEmails->contains(strtolower($user['email']))) {
                continue;
            }
            $this->apiCall('POST', $api, 'users', $admin, [
                'first_name' => $user['first_name'],
                'last_name' => $user['last_name'],
                'email' => $user['email'],
                'phone' => $user['phone'],
                'password' => $password,
                'role' => $user['role'] === 'customer' ? 'user' : $user['role'],
            ]);
        }
        $this->line('Users: '.($users->count() - 1));

        // Cars, added by their salesperson, with extras and photos. Oldest first, as they were listed.
        // The backend names a car brand-model-year-<id>, so a car added earlier is found by that start
        $carIds = [];
        $slugs = [];
        $existingCars = collect($this->apiCall('GET', $api, 'cars.json?status=all')->json('data'));
        foreach (collect($cars)->sortBy('created_at') as $car) {
            $token = $this->login($api, $users[$car['salesman_id']]['email'], $password);
            $folder = public_path("images/cars/{$car['slug']}");
            $made = $existingCars->first(fn ($c) => preg_match('/^'.preg_quote(Catalog::backendSlug($car['slug']), '/').'-\d+$/', $c['slug']))
                ?? $this->apiCall('POST', $api, 'cars', $token, [
                    'brand' => $car['brand'],
                    'model' => $car['model'],
                    'variant' => $car['variant'],
                    'production_year' => $car['production_year'],
                    'mileage' => $car['mileage'],
                    'transmission' => $car['transmission'],
                    'horsepower' => $car['horsepower'],
                    'is_used' => $car['is_used'],
                    'car_category' => $car['car_category'],
                    'engine_type' => $car['engine_type'],
                    'number_of_gears' => $car['number_of_gears'],
                    'price' => $car['price'],
                    'description' => $car['description'],
                    'vin' => $car['vin'],
                    'colour' => $car['colour'],
                    'engine' => $car['engine'],
                    'drivetrain' => $car['drivetrain'],
                    'previous_owners' => $car['owners'],
                    'consumption' => $car['consumption'],
                    'cutout_url' => file_exists("$folder/cutout.webp") ? "images/cars/{$car['slug']}/cutout.webp" : null,
                    'equipment' => $car['equipment'],
                ])->json('data');
            $carIds[$car['id']] = $made['id'];
            $slugs[$car['id']] = $made['slug'];

            $offered = $data['car_additions'][$car['engine_type'] === 'electric' ? 'electric' : 'combustion'];
            $this->apiCall('POST', $api, "cars/{$made['id']}/additions", $token, [
                'addition_ids' => array_map(fn ($id) => $additionIds[$id], $offered),
            ]);

            // Photos it does not have yet (a run that stopped half way may have added some)
            $have = count($this->apiCall('GET', $api, "cars/{$made['id']}/images.json", $token)->json('data') ?? []);
            for ($n = $have + 1; $n <= $car['images']; $n++) {
                $this->upload($api, $token, $made['id'], "$folder/$n.jpg", $n === 1);
            }
            $this->line("Car: {$made['slug']}");
        }

        // Past sales: the customer checks out, then the salesperson completes or cancels it
        foreach ($data['sales'] as $sale) {
            $buyer = $users[$sale['buyer_id']];
            $made = $this->apiCall('POST', $api, 'sales', null, [
                'car' => $slugs[$sale['car_id']],
                'buyer' => [
                    'first_name' => $buyer['first_name'],
                    'last_name' => $buyer['last_name'],
                    'email' => $buyer['email'],
                    'phone' => $buyer['phone'],
                ],
                'additions' => array_map(fn ($id) => $additionIds[$id], $sale['additions']),
                'payment' => self::TEST_CARD,
            ])->json('data');
            if ($sale['status'] !== 'requested') {
                $token = $this->login($api, $users[$sale['salesman_id']]['email'], $password);
                $action = $sale['status'] === 'completed' ? 'complete' : 'cancel';
                $this->apiCall('POST', $api, "sales/{$made['id']}/$action", $token);
            }
            $this->line("Sale: {$made['id']} ({$sale['status']})");
        }

        $this->info('The backend now has the sample data.');

        return self::SUCCESS;
    }

    private function login(string $api, string $email, string $password): string
    {
        return $this->tokens[$email] ??= $this->apiCall('POST', $api, 'login', null, [
            'email' => $email,
            'password' => $password,
        ])->json('data.token');
    }

    private function upload(string $api, string $token, int $carId, string $file, bool $primary): void
    {
        $response = Http::acceptJson()->withToken($token)->timeout(60)
            ->attach('image', file_get_contents($file), basename($file))
            ->post("$api/cars/$carId/images", ['is_primary' => $primary ? '1' : '0']);
        $this->check($response, "cars/$carId/images");
    }

    /** One API call; stops the seeding with the backend's message when it fails. */
    private function apiCall(string $method, string $api, string $path, ?string $token = null, ?array $body = null): Response
    {
        $request = Http::acceptJson()->timeout(30);
        if ($token) {
            $request = $request->withToken($token);
        }

        $response = $this->send($request, $method, "$api/$path", $body);
        // The backend allows 10 logins a minute: when that is used up, wait and try again
        for ($try = 1; $response->status() === 429 && $try <= 3; $try++) {
            $wait = min(65, max(1, (int) $response->header('Retry-After') ?: 60));
            $this->line("The backend asks to wait {$wait} seconds before logging in again.");
            sleep($wait);
            $response = $this->send($request, $method, "$api/$path", $body);
        }

        return $this->check($response, $path);
    }

    private function send(PendingRequest $request, string $method, string $url, ?array $body): Response
    {
        return $method === 'GET' ? $request->get($url) : $request->asJson()->post($url, $body ?? (object) []);
    }

    private function check(Response $response, string $path): Response
    {
        if (! $response->successful()) {
            throw new RuntimeException("The backend refused $path ({$response->status()}): ".$response->body());
        }

        return $response;
    }
}
