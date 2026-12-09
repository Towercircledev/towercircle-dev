<?php

namespace App\Services\Veenix;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Thin client for Google Places API (New). Counts every request by billing SKU so a run can report its cost
 * and stop at the request cap. Field masks are kept to the minimum each step needs (that sets the price).
 */
class PlacesClient
{
    public const BASE = 'https://places.googleapis.com/v1';

    /** Fields for "what is this place" (Place Details Pro tier). */
    public const IDENTIFY_FIELDS = 'id,displayName,formattedAddress,addressComponents,location,types,primaryType,businessStatus,googleMapsUri';

    /** Contact fields, asked only for real clinics (Place Details Enterprise tier). */
    public const CONTACT_FIELDS = 'id,nationalPhoneNumber,internationalPhoneNumber,websiteUri,rating,userRatingCount';

    /** Rough USD per 1,000 above the free allowance (India list, Dec 2026). Only for the run's cost estimate. */
    public const PRICE_PER_1000 = ['search_ids' => 0, 'details_pro' => 5.10, 'details_enterprise' => 6.00];

    public const FREE_PER_MONTH = ['search_ids' => PHP_INT_MAX, 'details_pro' => 35000, 'details_enterprise' => 7000];

    public array $counts = ['search_ids' => 0, 'details_pro' => 0, 'details_enterprise' => 0];

    public function __construct(protected ?string $key = null, protected ?int $maxRequests = null)
    {
        $this->key ??= config('services.google_places.key');
        $this->maxRequests ??= (int) config('services.google_places.max_requests_per_run', 3000);
    }

    public function configured(): bool
    {
        return filled($this->key);
    }

    /** Paid requests so far (ID-only searches are free and not counted towards the cap). */
    public function paidRequests(): int
    {
        return $this->counts['details_pro'] + $this->counts['details_enterprise'];
    }

    /**
     * Text Search returning place IDs only (free), inside a rectangle. Follows pages up to Google's 60.
     *
     * @return array{ids: string[], capped: bool}
     */
    public function searchIds(string $query, array $box): array
    {
        $ids = [];
        $token = null;
        $pages = 0;
        do {
            $body = [
                'textQuery' => $query,
                'pageSize' => 20,
                'locationRestriction' => ['rectangle' => [
                    'low' => ['latitude' => $box['south'], 'longitude' => $box['west']],
                    'high' => ['latitude' => $box['north'], 'longitude' => $box['east']],
                ]],
            ] + ($token ? ['pageToken' => $token] : []);

            $res = $this->request('post', '/places:searchText', 'places.id,nextPageToken', $body, 'search_ids');
            foreach ($res['places'] ?? [] as $p) {
                $ids[] = $p['id'];
            }
            $token = $res['nextPageToken'] ?? null;
            $pages++;
        } while ($token && $pages < 3);

        // Google stops at 60 results (3 pages). If a 4th page was offered, or we got 60, there may be more.
        return ['ids' => array_values(array_unique($ids)), 'capped' => count($ids) >= 60 || (bool) $token];
    }

    public function details(string $placeId, string $fields, string $sku): array
    {
        if ($this->paidRequests() >= $this->maxRequests) {
            throw new RequestCapReached("Stopped at the request cap ({$this->maxRequests}). Run again to continue — nothing is fetched twice.");
        }

        return $this->request('get', '/places/'.rawurlencode($placeId), $fields, null, $sku);
    }

    public function estimatedCostUsd(): float
    {
        $usd = 0;
        foreach ($this->counts as $sku => $n) {
            $usd += $n / 1000 * self::PRICE_PER_1000[$sku];
        }

        return round($usd, 2);
    }

    protected function request(string $method, string $path, string $fieldMask, ?array $body, string $sku): array
    {
        if (! $this->configured()) {
            throw new RuntimeException('GOOGLE_PLACES_KEY is not set in .env');
        }
        $this->counts[$sku]++;

        $http = Http::timeout(20)->retry(3, 1500, throw: false)->withHeaders([
            'X-Goog-Api-Key' => $this->key,
            'X-Goog-FieldMask' => $fieldMask,
        ]);
        $res = $method === 'post' ? $http->post(self::BASE.$path, $body) : $http->get(self::BASE.$path, ['languageCode' => 'en']);

        if ($res->failed()) {
            $msg = $res->json('error.message') ?? $res->body();
            throw new RuntimeException('Google Places error '.$res->status().': '.mb_substr((string) $msg, 0, 300));
        }

        return $res->json() ?? [];
    }
}
