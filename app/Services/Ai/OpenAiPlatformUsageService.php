<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\AiSetting;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pulls org-wide OpenAI Usage + Costs (Admin API) for comparison with Lamzya Zyra telemetry.
 */
class OpenAiPlatformUsageService
{
    private const COMPLETIONS_URL = 'https://api.openai.com/v1/organization/usage/completions';

    private const MODERATIONS_URL = 'https://api.openai.com/v1/organization/usage/moderations';

    private const COSTS_URL = 'https://api.openai.com/v1/organization/costs';

    private const MAX_PAGES = 8;

    public function __construct(
        private readonly AiSettingService $settings,
    ) {}

    /**
     * @return array{
     *     available: bool,
     *     reason?: string,
     *     message?: string,
     *     summary?: array<string, mixed>,
     *     daily?: list<array<string, mixed>>,
     *     source?: string
     * }
     */
    public function snapshot(string $startDate, string $endDate, string $timezone): array
    {
        $adminKey = $this->resolveAdminApiKey();

        if ($adminKey === null) {
            return [
                'available' => false,
                'reason' => 'admin_key_required',
                'message' => 'Add an OpenAI Admin API key (Settings → AI, or OPENAI_ADMIN_API_KEY) to sync org-wide usage from OpenAI.',
            ];
        }

        $startTime = Carbon::parse($startDate, $timezone)->startOfDay()->timestamp;
        // API end_time is exclusive.
        $endTime = Carbon::parse($endDate, $timezone)->addDay()->startOfDay()->timestamp;
        $dayCount = max(1, (int) Carbon::parse($startDate, $timezone)->diffInDays(Carbon::parse($endDate, $timezone)) + 1);
        $bucketLimit = min(31, max(1, $dayCount));

        try {
            $completions = $this->fetchUsageBuckets(
                self::COMPLETIONS_URL,
                $adminKey,
                $startTime,
                $endTime,
                $bucketLimit,
            );
            $moderations = $this->fetchUsageBuckets(
                self::MODERATIONS_URL,
                $adminKey,
                $startTime,
                $endTime,
                $bucketLimit,
            );
            $costs = $this->fetchCostBuckets(
                $adminKey,
                $startTime,
                $endTime,
                min(180, max(1, $dayCount)),
            );
        } catch (Throwable $e) {
            Log::warning('OpenAI platform usage fetch failed', [
                'message' => $e->getMessage(),
            ]);

            return [
                'available' => false,
                'reason' => 'fetch_failed',
                'message' => $e->getMessage() !== ''
                    ? $e->getMessage()
                    : 'Unable to load OpenAI organization usage.',
            ];
        }

        $dailyMap = [];

        foreach ($completions as $bucket) {
            $date = $this->bucketDate((int) ($bucket['start_time'] ?? 0), $timezone);
            if ($date === null) {
                continue;
            }
            $row = $dailyMap[$date] ?? $this->emptyDaily($date);
            foreach (($bucket['results'] ?? []) as $result) {
                if (! is_array($result)) {
                    continue;
                }
                $input = (int) ($result['input_tokens'] ?? 0);
                $output = (int) ($result['output_tokens'] ?? 0);
                $row['requests'] += (int) ($result['num_model_requests'] ?? 0);
                $row['input_tokens'] += $input;
                $row['output_tokens'] += $output;
                $row['total_tokens'] += $input + $output;
                $row['completions_requests'] += (int) ($result['num_model_requests'] ?? 0);
            }
            $dailyMap[$date] = $row;
        }

        foreach ($moderations as $bucket) {
            $date = $this->bucketDate((int) ($bucket['start_time'] ?? 0), $timezone);
            if ($date === null) {
                continue;
            }
            $row = $dailyMap[$date] ?? $this->emptyDaily($date);
            foreach (($bucket['results'] ?? []) as $result) {
                if (! is_array($result)) {
                    continue;
                }
                $input = (int) ($result['input_tokens'] ?? 0);
                $row['requests'] += (int) ($result['num_model_requests'] ?? 0);
                $row['input_tokens'] += $input;
                $row['total_tokens'] += $input;
                $row['moderation_requests'] += (int) ($result['num_model_requests'] ?? 0);
            }
            $dailyMap[$date] = $row;
        }

        foreach ($costs as $bucket) {
            $date = $this->bucketDate((int) ($bucket['start_time'] ?? 0), $timezone);
            if ($date === null) {
                continue;
            }
            $row = $dailyMap[$date] ?? $this->emptyDaily($date);
            foreach (($bucket['results'] ?? []) as $result) {
                if (! is_array($result)) {
                    continue;
                }
                $amount = data_get($result, 'amount.value');
                if (is_numeric($amount)) {
                    $row['spend_usd'] = round($row['spend_usd'] + (float) $amount, 6);
                }
            }
            $dailyMap[$date] = $row;
        }

        $daily = $this->fillPlatformDaily($dailyMap, $startDate, $endDate, $timezone);

        $summary = [
            'requests' => 0,
            'input_tokens' => 0,
            'output_tokens' => 0,
            'total_tokens' => 0,
            'spend_usd' => 0.0,
            'completions_requests' => 0,
            'moderation_requests' => 0,
        ];

        foreach ($daily as $row) {
            $summary['requests'] += (int) $row['requests'];
            $summary['input_tokens'] += (int) $row['input_tokens'];
            $summary['output_tokens'] += (int) $row['output_tokens'];
            $summary['total_tokens'] += (int) $row['total_tokens'];
            $summary['spend_usd'] = round($summary['spend_usd'] + (float) $row['spend_usd'], 6);
            $summary['completions_requests'] += (int) $row['completions_requests'];
            $summary['moderation_requests'] += (int) $row['moderation_requests'];
        }

        return [
            'available' => true,
            'source' => 'openai_organization_api',
            'summary' => $summary,
            'daily' => $daily,
            'message' => 'Org-wide OpenAI Usage + Costs for this API organization (includes non-Zyra activity).',
        ];
    }

    public function resolveAdminApiKey(): ?string
    {
        $fromEnv = trim((string) config('ai.openai_admin_api_key', ''));
        if ($fromEnv !== '') {
            return $fromEnv;
        }

        $settings = $this->settings->get();
        $fromDb = $settings->admin_api_key;

        if (is_string($fromDb) && trim($fromDb) !== '') {
            return trim($fromDb);
        }

        return null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchUsageBuckets(
        string $url,
        string $adminKey,
        int $startTime,
        int $endTime,
        int $limit,
    ): array {
        return $this->paginate($url, $adminKey, [
            'start_time' => $startTime,
            'end_time' => $endTime,
            'bucket_width' => '1d',
            'limit' => $limit,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchCostBuckets(
        string $adminKey,
        int $startTime,
        int $endTime,
        int $limit,
    ): array {
        return $this->paginate(self::COSTS_URL, $adminKey, [
            'start_time' => $startTime,
            'end_time' => $endTime,
            'bucket_width' => '1d',
            'limit' => $limit,
        ]);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>>
     */
    private function paginate(string $url, string $adminKey, array $query): array
    {
        $buckets = [];
        $page = null;

        for ($i = 0; $i < self::MAX_PAGES; $i++) {
            $params = $query;
            if ($page !== null) {
                $params['page'] = $page;
            }

            try {
                $response = Http::withToken($adminKey)
                    ->acceptJson()
                    ->timeout(45)
                    ->get($url, $params);
            } catch (ConnectionException $e) {
                throw new \RuntimeException('Unable to reach OpenAI usage API.', 0, $e);
            }

            if ($response->status() === 401 || $response->status() === 403) {
                throw new \RuntimeException(
                    'OpenAI rejected the Admin API key. Create an Admin key in the OpenAI dashboard (Organization → Admin keys).',
                );
            }

            if ($response->failed()) {
                $errorMessage = data_get($response->json(), 'error.message');
                $fallback = 'OpenAI usage API failed (HTTP '.$response->status().').';
                throw new \RuntimeException(
                    is_string($errorMessage) && $errorMessage !== '' ? $errorMessage : $fallback,
                );
            }

            $data = $response->json('data');
            if (is_array($data)) {
                foreach ($data as $bucket) {
                    if (is_array($bucket)) {
                        $buckets[] = $bucket;
                    }
                }
            }

            $hasMore = (bool) $response->json('has_more');
            $next = $response->json('next_page');
            if (! $hasMore || ! is_string($next) || $next === '') {
                break;
            }
            $page = $next;
        }

        return $buckets;
    }

    private function bucketDate(int $startTime, string $timezone): ?string
    {
        if ($startTime <= 0) {
            return null;
        }

        return Carbon::createFromTimestamp($startTime, $timezone)->toDateString();
    }

    /**
     * @return array<string, float|int|string>
     */
    private function emptyDaily(string $date): array
    {
        return [
            'date' => $date,
            'requests' => 0,
            'input_tokens' => 0,
            'output_tokens' => 0,
            'total_tokens' => 0,
            'spend_usd' => 0.0,
            'completions_requests' => 0,
            'moderation_requests' => 0,
        ];
    }

    /**
     * @param  array<string, array<string, float|int|string>>  $dailyMap
     * @return list<array<string, float|int|string>>
     */
    private function fillPlatformDaily(array $dailyMap, string $startDate, string $endDate, string $timezone): array
    {
        $series = [];
        $cursor = Carbon::parse($startDate, $timezone)->startOfDay();
        $last = Carbon::parse($endDate, $timezone)->startOfDay();

        while ($cursor->lte($last)) {
            $key = $cursor->toDateString();
            $series[] = $dailyMap[$key] ?? $this->emptyDaily($key);
            $cursor->addDay();
        }

        return $series;
    }
}
