<?php

namespace App\Domain\Currency;

use App\Domain\Currency\Exceptions\ExchangeRateUnavailableException;
use App\Domain\Settings\SettingService;
use App\Models\ExchangeRate;
use App\Support\Money;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ExchangeRateService
{
    public function __construct(
        private readonly SettingService $settingService,
    ) {}

    public function activeLocation(?string $override = null): string
    {
        $allowed = config('erp.exchange_rates.allowed_locations', ['erbil', 'sulaymaniah', 'duhok', 'baghdad', 'kirkuk']);
        $candidate = strtolower((string) ($override ?? $this->settingService->get('exchange_rate_location', config('erp.exchange_rates.default_location', 'erbil'), 'business')));

        return in_array($candidate, $allowed, true) ? $candidate : 'erbil';
    }

    /**
     * Fetch the latest USD/IQD quote from DinarLive with locking, validation, deduplication, and caching.
     */
    public function fetchLatestRate(?string $location = null, bool $force = false): ExchangeRate
    {
        $loc = $this->activeLocation($location);
        $cooldownKey = "erp.exchange_rates.cooldown.{$loc}";

        if (! $force && Cache::has($cooldownKey)) {
            $cached = $this->getLatestRate($loc, false);
            if ($cached) {
                return $cached;
            }
        }

        $lock = Cache::lock("erp.exchange_rates.lock.{$loc}", 15);

        if (! $lock->get()) {
            $existing = $this->getLatestRate($loc, false);
            if ($existing) {
                return $existing;
            }

            throw new ExchangeRateUnavailableException('Exchange rate refresh is already in progress.');
        }

        try {
            $endpoint = (string) config('erp.exchange_rates.endpoint', 'https://dinarlive.com/api/v2/get-price');
            $currencyId = (int) config('erp.exchange_rates.currency_id', 5);
            $timeout = (int) config('erp.exchange_rates.http_timeout_seconds', 8);
            $retries = (int) config('erp.exchange_rates.http_retries', 2);

            $response = Http::timeout($timeout)
                ->retry($retries, 250, throw: false)
                ->acceptJson()
                ->get($endpoint, [
                    'id' => $currencyId,
                    'location' => $loc,
                ]);

            if (! $response->successful()) {
                $this->recordFailure($loc, "HTTP {$response->status()} from DinarLive");
                throw new ExchangeRateUnavailableException("DinarLive returned HTTP {$response->status()}.");
            }

            $data = $response->json();
            if (! is_array($data) || ! isset($data['value']) || ! is_numeric($data['value'])) {
                $this->recordFailure($loc, 'Malformed response payload from DinarLive');
                throw new ExchangeRateUnavailableException('Invalid exchange rate response payload.');
            }

            $quotedValue = (int) round((float) $data['value']);
            // Sanity check: 100 USD in IQD must be realistic (never 0, negative, or 1)
            if ($quotedValue < 10000 || $quotedValue > 10000000) {
                $this->recordFailure($loc, "Out-of-bounds quoted value: {$quotedValue}");
                throw new ExchangeRateUnavailableException("Received invalid quoted value [{$quotedValue}].");
            }

            $quotedAmount = (int) config('erp.exchange_rates.quoted_amount', 100);
            $ratePerUnit = bcdiv((string) $quotedValue, (string) $quotedAmount, 4);

            $observedAt = ! empty($data['created_at'])
                ? Carbon::parse((string) $data['created_at'], 'Asia/Baghdad')
                : now('Asia/Baghdad');

            $now = now('Asia/Baghdad');

            // Prevent duplicate historical observations while preserving last successful API sync timestamp
            $rate = ExchangeRate::query()->firstOrNew([
                'provider' => 'dinarlive',
                'location' => $loc,
                'base_currency' => 'USD',
                'quote_currency' => 'IQD',
                'source_observed_at' => $observedAt,
                'quoted_value' => $quotedValue,
            ]);

            $rate->fill([
                'quoted_amount' => $quotedAmount,
                'rate_per_unit' => $ratePerUnit,
                'fetched_at' => $now,
            ]);
            $rate->save();

            $cacheTtl = now()->addMinutes((int) config('erp.exchange_rates.cache_ttl_minutes', 60));
            Cache::put($this->cacheKey($loc), $rate->id, $cacheTtl);
            Cache::put($cooldownKey, true, now()->addSeconds((int) config('erp.exchange_rates.refresh_cooldown_seconds', 60)));
            Cache::put("erp.exchange_rates.last_sync.{$loc}", $now->toIso8601String(), now()->addDays(7));
            Cache::forget("erp.exchange_rates.last_error.{$loc}");

            return $rate->fresh();
        } catch (ExchangeRateUnavailableException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            $this->recordFailure($loc, $exception->getMessage());
            throw new ExchangeRateUnavailableException("Failed to fetch exchange rate: {$exception->getMessage()}", 0, $exception);
        } finally {
            $lock->release();
        }
    }

    /**
     * Get the latest stored/cached exchange rate.
     * Automatically refreshes from DinarLive every hour (cache_ttl_minutes) without requiring
     * a separate scheduler command, while respecting locks and offline failure backoff.
     */
    public function getLatestRate(?string $location = null, bool $autoFetchIfMissing = true): ?ExchangeRate
    {
        $loc = $this->activeLocation($location);
        $ttlMinutes = max(5, (int) config('erp.exchange_rates.cache_ttl_minutes', 60));
        $cachedId = Cache::get($this->cacheKey($loc));

        if ($cachedId) {
            $cached = ExchangeRate::query()->find($cachedId);
            if ($cached) {
                return $cached;
            }
        }

        $latest = ExchangeRate::query()
            ->where('location', $loc)
            ->where('base_currency', 'USD')
            ->where('quote_currency', 'IQD')
            ->orderByDesc('source_observed_at')
            ->orderByDesc('id')
            ->first();

        $needsHourlyRefresh = $latest === null || $latest->fetched_at->lt(now()->subMinutes($ttlMinutes));
        $backoffKey = "erp.exchange_rates.fail_backoff.{$loc}";

        if ($autoFetchIfMissing && $needsHourlyRefresh && ! Cache::has($backoffKey) && ! app()->runningUnitTests()) {
            try {
                return $this->fetchLatestRate($loc, true);
            } catch (\Throwable) {
                // Short 5-minute backoff when offline so page loads stay instant
                Cache::put($backoffKey, true, now()->addMinutes(5));
            }
        }

        if ($latest) {
            Cache::put($this->cacheKey($loc), $latest->id, now()->addMinutes($ttlMinutes));

            return $latest;
        }

        if ($autoFetchIfMissing && app()->runningUnitTests()) {
            try {
                return $this->fetchLatestRate($loc, true);
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }

    /**
     * Require an acceptable exchange rate for confirming a USD transaction.
     * Blocks USD confirmation if no rate exists or if the rate exceeds freshness policy.
     */
    public function requireUsableRate(?string $location = null): ExchangeRate
    {
        $rate = $this->getLatestRate($location, true);

        if (! $rate || bccomp((string) $rate->rate_per_unit, '100', 4) <= 0) {
            throw new ExchangeRateUnavailableException(
                'No valid USD-to-IQD exchange rate is currently available. USD transactions are temporarily blocked; IQD transactions remain available.'
            );
        }

        $maxAgeHours = (int) config('erp.exchange_rates.max_age_hours_for_transactions', 72);
        if ($maxAgeHours > 0 && $rate->fetched_at->lt(now()->subHours($maxAgeHours))) {
            throw new ExchangeRateUnavailableException(
                "The cached USD-to-IQD exchange rate is older than {$maxAgeHours} hours. Please refresh the exchange rate before confirming USD transactions."
            );
        }

        return $rate;
    }

    /**
     * Convert a USD decimal amount into integer IQD using BCMath (round half up).
     *
     * @return array{usd_amount: string, iqd_amount: int, rate_per_unit: string, exchange_rate: ExchangeRate}
     */
    public function convertUsdToIqd(string|int|float $usdAmount, ?ExchangeRate $rate = null, ?string $location = null): array
    {
        $resolvedRate = $rate ?? $this->requireUsableRate($location);
        $normalizedUsd = number_format((float) $usdAmount, 2, '.', '');
        $iqdAmount = Money::multiplyToIqd($normalizedUsd, (string) $resolvedRate->rate_per_unit);

        return [
            'usd_amount' => $normalizedUsd,
            'iqd_amount' => $iqdAmount,
            'rate_per_unit' => (string) $resolvedRate->rate_per_unit,
            'exchange_rate' => $resolvedRate,
        ];
    }

    /**
     * Convert an integer IQD amount into 2-decimal USD using BCMath.
     *
     * @return array{iqd_amount: int, usd_amount: string, rate_per_unit: string, exchange_rate: ExchangeRate}
     */
    public function convertIqdToUsd(int $iqdAmount, ?ExchangeRate $rate = null, ?string $location = null): array
    {
        $resolvedRate = $rate ?? $this->requireUsableRate($location);
        $usdAmount = bcdiv((string) $iqdAmount, (string) $resolvedRate->rate_per_unit, 2);

        return [
            'iqd_amount' => $iqdAmount,
            'usd_amount' => $usdAmount,
            'rate_per_unit' => (string) $resolvedRate->rate_per_unit,
            'exchange_rate' => $resolvedRate,
        ];
    }

    public function getRateAt(CarbonInterface|string $timestamp, ?string $location = null): ?ExchangeRate
    {
        $loc = $this->activeLocation($location);
        $target = $timestamp instanceof CarbonInterface ? $timestamp : Carbon::parse($timestamp);

        return ExchangeRate::query()
            ->where('location', $loc)
            ->where('base_currency', 'USD')
            ->where('quote_currency', 'IQD')
            ->where('source_observed_at', '<=', $target)
            ->orderByDesc('source_observed_at')
            ->orderByDesc('id')
            ->first();
    }

    public function isStale(?ExchangeRate $rate = null): bool
    {
        $target = $rate ?? $this->getLatestRate(null, false);
        if (! $target) {
            return true;
        }

        $staleHours = (int) config('erp.exchange_rates.stale_after_hours', 24);

        return $target->fetched_at->lt(now()->subHours($staleHours));
    }

    /**
     * @return Collection<int, ExchangeRate>
     */
    public function getRateHistory(int $limit = 30, ?string $location = null): Collection
    {
        $loc = $this->activeLocation($location);

        return ExchangeRate::query()
            ->where('location', $loc)
            ->where('base_currency', 'USD')
            ->where('quote_currency', 'IQD')
            ->orderByDesc('source_observed_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Structured status summary for dashboard widget & forms.
     *
     * @return array<string, mixed>
     */
    public function getStatus(?string $location = null): array
    {
        $loc = $this->activeLocation($location);
        $rate = $this->getLatestRate($loc, ! app()->runningUnitTests());
        $lastError = Cache::get("erp.exchange_rates.last_error.{$loc}");

        if (! $rate) {
            return [
                'location' => $loc,
                'rate' => null,
                'previous_rate' => null,
                'change_per_100' => 0,
                'status' => 'unavailable',
                'is_stale' => true,
                'last_error' => $lastError,
            ];
        }

        $previous = ExchangeRate::query()
            ->where('location', $loc)
            ->where('id', '!=', $rate->id)
            ->where('source_observed_at', '<=', $rate->source_observed_at)
            ->orderByDesc('source_observed_at')
            ->orderByDesc('id')
            ->first();

        $isStale = $this->isStale($rate);
        $status = $isStale ? 'stale' : ($lastError ? 'cached' : 'automatic');

        return [
            'location' => $loc,
            'rate' => $rate,
            'previous_rate' => $previous,
            'change_per_100' => $previous ? ($rate->quoted_value - $previous->quoted_value) : 0,
            'status' => $status,
            'is_stale' => $isStale,
            'last_error' => $lastError,
        ];
    }

    private function cacheKey(string $location): string
    {
        return "erp.exchange_rates.latest.{$location}";
    }

    private function recordFailure(string $location, string $message): void
    {
        Cache::put("erp.exchange_rates.last_error.{$location}", $message, now()->addHours(24));
        Log::warning("ExchangeRateService [{$location}]: {$message}");
    }
}
