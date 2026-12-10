<?php

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * The backend team's API, as this server sees it (RIVA_API_URL, see config/riva.php).
 * The browser never calls it directly: it goes through BackendProxyController at /backend.
 */
class Backend
{
    /** Answers already fetched during this request. */
    private static array $cache = [];

    public static function enabled(): bool
    {
        return config('riva.api_url') !== '';
    }

    /** Address of an API path, like cars.json. */
    public static function url(string $path = ''): string
    {
        return config('riva.api_url').'/'.ltrim($path, '/');
    }

    /** The backend's own address without /api/v1, for its uploaded photos. */
    public static function origin(): string
    {
        $parts = parse_url(config('riva.api_url'));

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    /** What the browser uses instead: the API through this site. */
    public static function browserUrl(): string
    {
        return self::enabled() ? img('backend/api/v1') : '';
    }

    /**
     * The "data" of a GET answer, or null for a 404.
     *
     * @throws HttpException 503 when the backend cannot be reached or answers with an error
     */
    public static function get(string $path, array $query = []): ?array
    {
        $key = $path.'?'.http_build_query($query);
        if (array_key_exists($key, self::$cache)) {
            return self::$cache[$key];
        }

        try {
            $response = Http::acceptJson()->timeout(10)->get(self::url($path), $query);
        } catch (ConnectionException) {
            throw new HttpException(503, 'The backend API is not reachable. Start it with "docker compose up", or clear RIVA_API_URL to use the sample data.');
        }

        if ($response->status() === 404) {
            return self::$cache[$key] = null;
        }
        if (! $response->successful()) {
            throw new HttpException(503, "The backend API answered {$response->status()} for {$path}.");
        }

        return self::$cache[$key] = $response->json('data');
    }

    /**
     * Several reads at once, sent in parallel. Returns the data of each path, in order
     * (null where the backend answered 404).
     *
     * @param  list<string>  $paths
     * @return list<array|null>
     */
    public static function getMany(array $paths): array
    {
        $missing = array_values(array_filter($paths, fn ($path) => ! array_key_exists($path.'?', self::$cache)));
        if ($missing) {
            $responses = Http::pool(fn (Pool $pool) => array_map(
                fn ($path) => $pool->acceptJson()->timeout(10)->get(self::url($path)),
                $missing,
            ));
            foreach ($missing as $i => $path) {
                $response = $responses[$i];
                if ($response instanceof Throwable) {
                    throw new HttpException(503, 'The backend API is not reachable. Start it with "docker compose up", or clear RIVA_API_URL to use the sample data.');
                }
                if ($response->status() !== 404 && ! $response->successful()) {
                    throw new HttpException(503, "The backend API answered {$response->status()} for {$path}.");
                }
                self::$cache[$path.'?'] = $response->status() === 404 ? null : $response->json('data');
            }
        }

        return array_map(fn ($path) => self::$cache[$path.'?'], $paths);
    }
}
