<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Read-only access to the dealership data: the backend team's API when
 * RIVA_API_URL is set (see Backend), otherwise the sample data in
 * resources/data. Pages only talk to this class.
 */
class Catalog
{
    public const FUEL = ['petrol' => 'Petrol', 'diesel' => 'Diesel', 'hybrid' => 'Hybrid', 'electric' => 'Electric'];

    public const GEARBOX = ['automatic' => 'Automatic', 'manual' => 'Manual'];

    public const BODY = ['suv' => 'SUV', 'estate' => 'Estate', 'hatchback' => 'Hatchback', 'saloon' => 'Saloon'];

    /** Representative finance example shown on cards and the calculator. */
    public const FINANCE = ['apr' => 6.9, 'deposit' => 20, 'months' => 60];

    public const CAR_STATUS = ['available' => 'Available', 'reserved' => 'Reserved', 'sold' => 'Sold'];

    public const SALE_STATUS = ['requested' => 'Requested', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];

    public const PAYMENT_STATUS = ['pending' => 'Pending', 'paid' => 'Paid', 'failed' => 'Failed'];

    private static ?Collection $cars = null;

    private static ?array $backoffice = null;

    /** @return Collection<int, array> */
    public static function cars(): Collection
    {
        return self::$cars ??= collect(Backend::enabled() ? self::backendCars() : require resource_path('data/cars.php'))
            ->map(fn (array $car) => self::present($car))
            ->sortByDesc('created_at')
            ->values();
    }

    /** True when the data comes from the backend team's API instead of resources/data. */
    public static function live(): bool
    {
        return Backend::enabled();
    }

    /**
     * A car by slug, or null when the stock does not have it. The backend adds the car's id
     * to its slugs (skoda-kodiaq-2026-2), so a sample slug also finds that car.
     */
    public static function find(string $slug): ?array
    {
        $prefix = self::backendSlug($slug);

        return self::cars()->firstWhere('slug', $slug)
            ?? self::cars()->first(fn ($car) => preg_match('/^'.preg_quote($prefix, '/').'-\d+$/', $car['slug']));
    }

    /**
     * The start of the backend's slug for a sample car: it names cars brand-model-year-<id>,
     * so toyota-rav4-hybrid-2021 is toyota-rav4-2021-<id> there.
     */
    public static function backendSlug(string $sampleSlug): string
    {
        $car = collect(require resource_path('data/cars.php'))->firstWhere('slug', $sampleSlug);

        return $car ? Str::slug("{$car['brand']}-{$car['model']}-{$car['production_year']}") : $sampleSlug;
    }

    /**
     * Every car the backend has (sold ones too), in the shape of resources/data/cars.php.
     * The list leaves out the specifications, so each car's detail is read as well.
     */
    private static function backendCars(): array
    {
        $slugs = array_column(Backend::get('cars.json', ['status' => 'all']) ?? [], 'slug');

        return collect(Backend::getMany(array_map(fn ($slug) => "cars/{$slug}.json", $slugs)))
            ->filter()
            ->map(fn (array $car) => self::fromApi($car))
            ->values()
            ->all();
    }

    private static function fromApi(array $car): array
    {
        $person = $car['salesperson'] ?? null;
        [$first, $last] = array_pad(explode(' ', $person['name'] ?? '', 2), 2, '');

        return [
            'id' => $car['id'],
            'slug' => $car['slug'],
            'brand' => $car['brand'],
            'model' => $car['model'],
            'variant' => $car['variant'] ?? '',
            'production_year' => $car['production_year'],
            'mileage' => $car['mileage_km'],
            'engine_type' => $car['engine_type'],
            'engine' => $car['engine'] ?? null,
            'horsepower' => $car['horsepower'] ?? null,
            'transmission' => $car['transmission'],
            'number_of_gears' => $car['number_of_gears'] ?? null,
            'drivetrain' => $car['drivetrain'] ?? null,
            'car_category' => $car['car_category'],
            'is_used' => $car['condition'] === 'used',
            'owners' => $car['previous_owners'] ?? 0,
            'colour' => $car['colour'] ?? '',
            'consumption' => $car['consumption'] ?? null,
            'price' => $car['price']['amount'],
            'status' => $car['status'],
            'vin' => $car['vin'] ?? '',
            'salesman_id' => $person['id'] ?? null,
            'created_at' => date('Y-m-d H:i', strtotime($car['listed_at'])),
            'description' => $car['description'] ?? '',
            'equipment' => $car['equipment'] ?? [],
            // The backend's own URLs; present() serves our copies of the sample photos
            'photos' => $car['images']['gallery'] ?? [],
            'cutout_url' => $car['images']['cutout'] ?? null,
            'person' => $person ? [
                'id' => $person['id'],
                'name' => trim($person['name']),
                'first_name' => $first,
                'last_name' => $last,
                'initials' => mb_strtoupper(mb_substr($first, 0, 1).mb_substr($last, 0, 1)),
            ] : null,
            'api_additions' => array_map(fn ($a) => self::additionFromApi($a), $car['additions'] ?? []),
        ];
    }

    private static function additionFromApi(array $addition): array
    {
        $sample = collect(self::backoffice('additions'))->firstWhere('name', $addition['name']);

        return [
            'id' => $addition['id'],
            'name' => $addition['name'],
            'description' => $addition['description'] ?? '',
            'price' => $addition['price']['amount'],
            // The backend has no icons for extras: reuse ours by name, or a tag
            'icon' => $sample['icon'] ?? 'tag',
            'is_active' => $addition['is_active'] ?? true,
        ];
    }

    /**
     * Photos the backend links on this site (sample photos) become local paths;
     * uploaded photos are served through /backend/uploads.
     */
    private static function localImage(string $url): string
    {
        if (preg_match('#/(images/cars/[A-Za-z0-9._/-]+)$#', $url, $m) && file_exists(public_path($m[1]))) {
            return img($m[1]);
        }
        if (preg_match('#/uploads/([A-Za-z0-9._-]+)$#', $url, $m)) {
            return img('backend/uploads/'.$m[1]);
        }

        return $url;
    }

    /** Cars a customer can still buy, newest first. */
    public static function forSale(): Collection
    {
        return self::cars()->where('status', '!=', 'sold')->values();
    }

    public static function car(string $slug): array
    {
        return self::cars()->firstWhere('slug', $slug) ?? abort(404);
    }

    public static function carById(int $id): ?array
    {
        return self::cars()->firstWhere('id', $id);
    }

    public static function similar(array $car, int $limit = 3): Collection
    {
        return self::forSale()
            ->where('slug', '!=', $car['slug'])
            ->sortBy(fn ($c) => ($c['car_category'] === $car['car_category'] ? 0 : 1) * 100000 + abs($c['price'] - $car['price']))
            ->take($limit)
            ->values();
    }

    public static function additionsFor(array $car): Collection
    {
        if (isset($car['api_additions'])) {
            return collect($car['api_additions']);
        }

        $ids = self::backoffice('car_additions')[$car['engine_type'] === 'electric' ? 'electric' : 'combustion'];

        return self::additions()->whereIn('id', $ids)->where('is_active', true)->values();
    }

    /** Every extra. From the backend only the active ones are public; admins load the rest in the browser. */
    public static function additions(): Collection
    {
        if (Backend::enabled()) {
            return collect(Backend::get('additions.json') ?? [])->map(fn ($a) => self::additionFromApi($a));
        }

        return collect(self::backoffice('additions'));
    }

    /** Sample users. With the backend, users and sales need a staff login, so the browser loads them. */
    public static function users(): Collection
    {
        if (Backend::enabled()) {
            return collect();
        }

        return collect(self::backoffice('users'))->map(fn ($u) => $u + [
            'name' => $u['first_name'].' '.$u['last_name'],
            'initials' => mb_substr($u['first_name'], 0, 1).mb_substr($u['last_name'], 0, 1),
            'role_label' => self::backoffice('roles')[$u['role']],
        ]);
    }

    public static function user(int $id): ?array
    {
        return self::users()->firstWhere('id', $id);
    }

    public static function salesTeam(): Collection
    {
        return self::users()->where('role', 'salesman')->values();
    }

    public static function sales(): Collection
    {
        if (Backend::enabled()) {
            return collect();
        }

        return collect(self::backoffice('sales'))->map(fn ($s) => $s + [
            'car' => self::carById($s['car_id']),
            'buyer' => self::user($s['buyer_id']),
            'salesman' => self::user($s['salesman_id']),
            'addition_names' => self::additions()->whereIn('id', $s['additions'])->pluck('name')->all(),
            'requested_label' => self::date($s['requested_at']),
        ])->sortByDesc('requested_at')->values();
    }

    public static function roles(): array
    {
        return self::backoffice('roles');
    }

    /** Slim car list for the browser: favourites, checkout and backoffice scripts. */
    public static function clientJson(): array
    {
        return self::cars()->map(fn ($c) => [
            'id' => $c['id'],
            'slug' => $c['slug'],
            'salesmanId' => $c['salesman_id'],
            'name' => $c['name'],
            'title' => $c['title'],
            'specs' => $c['specs_line'],
            'price' => $c['price'],
            'status' => $c['status'],
            'image' => $c['image'],
            'cutout' => $c['cutout'],
            'thumb' => $c['cutout'] ?? $c['image'],
            'url' => $c['url'],
            'extrasUrl' => page('checkout.extras', $c['slug']),
            'variant' => $c['variant'],
            'year' => $c['production_year'],
            'condition' => $c['condition_label'],
            'mileage' => $c['mileage'],
            'fuel' => $c['fuel_label'],
            'gearbox' => $c['gearbox_label'],
            'gears' => $c['number_of_gears'],
            'hp' => $c['horsepower'],
            'body' => $c['body_label'],
            'drive' => $c['drivetrain'],
            'consumption' => $c['consumption'],
            'colour' => $c['colour'],
            'owners' => $c['owners'],
            'engine' => $c['engine'],
            'monthly' => $c['monthly'],
            'additions' => self::additionsFor($c)->map(fn ($a) => ['id' => $a['id'], 'name' => $a['name'], 'price' => $a['price']])->all(),
        ])->values()->all();
    }

    /** Everything the browser scripts read, as safe inline JSON. */
    public static function pageJson(array $routes = []): string
    {
        return json_encode([
            'cars' => self::clientJson(),
            'routes' => $routes + [
                'home' => page('home'),
                'login' => page('login'),
                'account' => page('account'),
                'confirmed' => page('checkout.confirmed'),
                'sales' => page('sales.dashboard'),
                'admin' => page('admin.dashboard'),
                'compare' => page('compare'),
            ],
            // Empty: the browser simulates logins and orders. Set: it calls the backend through this site.
            'api' => Backend::browserUrl(),
            // Where the forms send "Sell your car" requests and car questions ('' = only say thanks)
            'mail' => Email::enabled() ? url('enquiries') : '',
            'vat' => config('riva.vat_rate'),
            'finance' => self::FINANCE,
            'orders' => self::sales()->map(fn ($s) => [
                'id' => $s['id'],
                'slug' => $s['car']['slug'],
                'email' => $s['buyer']['email'],
                'extras' => $s['addition_names'],
                'total' => $s['total_price'],
                'status' => $s['status'],
                'payment' => $s['payment_status'],
                'ref' => $s['payment_reference'],
                'date' => $s['requested_label'],
            ])->values(),
        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
    }

    /** Monthly payment for the representative example (or the given terms). */
    public static function monthly(int $price, ?int $depositPercent = null, ?int $months = null): int
    {
        $deposit = $depositPercent ?? self::FINANCE['deposit'];
        $months ??= self::FINANCE['months'];
        $principal = $price * (1 - $deposit / 100);
        $rate = self::FINANCE['apr'] / 100 / 12;

        return (int) round($principal * $rate / (1 - (1 + $rate) ** -$months));
    }

    public static function date(string $value, bool $time = true): string
    {
        return date($time ? 'j M Y, H:i' : 'j M Y', strtotime($value));
    }

    private static function present(array $car): array
    {
        $cutout = array_key_exists('cutout_url', $car)
            ? ($car['cutout_url'] ? self::localImage($car['cutout_url']) : null)
            : (file_exists(public_path("images/cars/{$car['slug']}/cutout.webp")) ? img("images/cars/{$car['slug']}/cutout.webp") : null);

        // Sample data counts its photos; backend cars list their URLs
        $sources = isset($car['photos'])
            ? array_map(fn ($url) => self::localImage($url), $car['photos'])
            : array_map(fn ($n) => img("images/cars/{$car['slug']}/{$n}.jpg"), range(1, $car['images']));
        $sources = $sources ?: [img('images/placeholder-car.svg')];

        $images = collect($sources)->values()->map(fn ($src, $i) => [
            'src' => $src,
            'alt' => "{$car['brand']} {$car['model']}, photo ".($i + 1),
            'studio' => false,
        ])->all();

        // The studio cut-out leads the gallery; real photos follow
        $gallery = $cutout
            ? [['src' => $cutout, 'alt' => "{$car['brand']} {$car['model']}, studio view", 'studio' => true], ...$images]
            : $images;

        return $car + [
            'name' => "{$car['brand']} {$car['model']}",
            'title' => "{$car['production_year']} {$car['brand']} {$car['model']}",
            'fuel_label' => self::FUEL[$car['engine_type']],
            'gearbox_label' => self::GEARBOX[$car['transmission']],
            'body_label' => self::BODY[$car['car_category']],
            'status_label' => self::CAR_STATUS[$car['status']],
            'condition_label' => $car['is_used'] ? 'Used' : 'New',
            'specs_line' => implode(', ', [
                $car['production_year'],
                $car['is_used'] ? km($car['mileage']) : 'New',
                self::FUEL[$car['engine_type']],
                self::GEARBOX[$car['transmission']],
            ]),
            'gallery' => $gallery,
            'image' => $images[0]['src'],
            // Studio cut-out (background removed by tools/cutout.py), if there is one
            'cutout' => $cutout,
            'url' => page('cars.show', $car['slug']),
            'monthly' => self::monthly($car['price']),
            'salesman' => array_key_exists('person', $car) ? $car['person'] : self::user($car['salesman_id']),
            'listed_label' => self::date($car['created_at'], false),
        ];
    }

    private static function backoffice(string $key): array
    {
        self::$backoffice ??= require resource_path('data/backoffice.php');

        return self::$backoffice[$key];
    }
}
