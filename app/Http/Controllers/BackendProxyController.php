<?php

namespace App\Http\Controllers;

use App\Support\Backend;
use App\Support\Email;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;

/**
 * Passes the browser's API calls on to the backend, which has no address of its own outside Docker.
 * Only the JSON API (/backend/api/v1/...) and uploaded photos (/backend/uploads/...) get through;
 * nothing else of the backend can be reached from the browser.
 */
class BackendProxyController extends Controller
{
    /** Request headers the API needs; cookies and the rest stay here. */
    private const FORWARD = ['Accept', 'Authorization', 'Content-Type'];

    public function api(Request $request, string $path): Response
    {
        // No stepping out of /api/v1 with ../ (the route only allows letters, digits, . _ - and /)
        abort_if(str_contains($path, '..') || str_contains($path, '//'), 404);

        return $this->forward($request, Backend::url($path));
    }

    public function upload(Request $request, string $file): Response
    {
        abort_if(str_contains($file, '..'), 404);

        return $this->forward($request, Backend::origin().'/uploads/'.$file);
    }

    private function forward(Request $request, string $url): Response
    {
        abort_unless(Backend::enabled(), 404);

        // The visitor's own address, so the backend's login limit counts each visitor on their own
        // (the backend trusts it because only this site can reach it: TRUSTED_PROXIES in compose.yaml)
        $headers = ['X-Forwarded-For' => $request->ip()];
        foreach (self::FORWARD as $name) {
            if ($request->headers->has($name)) {
                $headers[$name] = $request->header($name);
            }
        }

        try {
            $client = Http::withHeaders($headers)->timeout(30)->withOptions(['allow_redirects' => false]);
            if ($request->isMethod('GET')) {
                $response = $client->get($url, $request->query());
            } elseif (str_starts_with((string) $request->header('Content-Type'), 'multipart/form-data')) {
                // PHP has already unpacked an upload, so it is packed again: the files, then the fields
                unset($headers['Content-Type']);
                $client = Http::withHeaders($headers)->timeout(60)->withOptions(['allow_redirects' => false])->asMultipart();
                foreach ($request->allFiles() as $name => $file) {
                    $client = $client->attach($name, file_get_contents($file->getRealPath()), $file->getClientOriginalName());
                }
                $response = $client->post($url, $request->post());
            } else {
                $response = $client->withBody($request->getContent(), $request->header('Content-Type', 'application/json'))
                    ->send($request->method(), $url.($request->getQueryString() ? '?'.$request->getQueryString() : ''));
            }
        } catch (ConnectionException) {
            return response(['error' => ['code' => 'backend_unreachable', 'message' => 'The server could not be reached. Try again in a moment.']], 503);
        }

        // A sale the backend accepted: the buyer gets a receipt and the dealership a copy
        if ($url === Backend::url('sales') && $request->isMethod('POST') && $response->status() === 201) {
            Email::orderPlaced($response->json('data') ?? []);
        }

        $out = response($response->body(), $response->status());
        foreach (['Content-Type', 'Location', 'Retry-After', 'X-Request-ID'] as $name) {
            if ($response->header($name) !== '') {
                $out->header($name, $response->header($name));
            }
        }

        return $out;
    }
}
