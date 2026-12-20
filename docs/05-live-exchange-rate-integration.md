# Live USD-to-IQD Exchange Rate Integration (DinarLive)

## 1. Provider & Endpoint
- **Provider**: DinarLive (`https://dinarlive.com/en/documentation`)
- **Primary Endpoint**: `GET https://dinarlive.com/api/v2/get-price?id=5&location=erbil` (no API key required)
- **Supported Locations**: `erbil` (default), `sulaymaniah`, `duhok`, `baghdad`, `kirkuk` (configurable via `DINARLIVE_LOCATION` or business settings)
- **Rate Normalization**: DinarLive returns the IQD value of **100 USD**. `ExchangeRateService` computes `rate_per_unit = bcdiv((string) $quotedValue, '100', 4)` using BCMath (zero floating-point arithmetic).

## 2. Caching, Locking & Scheduler
- **Artisan Command**: `php artisan exchange-rates:refresh` (supports `--location=` and `--force`)
- **Scheduler**: Registered in `routes/console.php` to run `hourly()->withoutOverlapping()->runInBackground()` (well within DinarLive's 10 req/min IP limit).
- **Centralized Cache & Lock**:
  - Latest rate cached in `erp.exchange_rates.latest.{location}` (default 60 minutes).
  - Concurrent refresh lock: `Cache::lock("erp.exchange_rates.lock.{$location}", 15)`.
  - Manual dashboard refresh cooldown: 60 seconds (`EXCHANGE_RATE_REFRESH_COOLDOWN`).
- **Deduplication**: Unique constraint `uq_exchange_rate_obs` on `(provider, location, base_currency, quote_currency, source_observed_at, quoted_value)` prevents duplicate observations during market closures/weekends while still updating `fetched_at` (last API sync).

### Running the Scheduler
- **Local Development**: Run `php artisan schedule:work` alongside `php artisan serve` in `erp/`.
- **Production (Linux/macOS Cron)**:
  ```cron
  * * * * * cd /path/to/erp && php artisan schedule:run >> /dev/null 2>&1
  ```

## 3. Offline & Stale-Rate Handling
- **Stale threshold**: `EXCHANGE_RATE_STALE_HOURS` (default `24` hours) → dashboard widget displays an amber **Stale** warning badge.
- **Transaction max age**: `EXCHANGE_RATE_MAX_AGE_HOURS` (default `72` hours) → if no valid rate exists or the cached rate exceeds max age, `ExchangeRateService::requireUsableRate()` throws `ExchangeRateUnavailableException` and blocks USD transaction confirmation.
- **Safety Guarantees**:
  - Never replaces a failed/malformed rate with `0` or `1`.
  - IQD transactions continue operating normally during internet outages.
  - Confirmed historical transactions permanently store `applied_exchange_rate`, `exchange_rate_id`, `exchange_rate_source`, and `exchange_rate_observed_at` and are never recalculated when newer rates arrive.
