<?php

namespace App\Console\Commands;

use App\Domain\Currency\ExchangeRateService;
use Illuminate\Console\Command;

class RefreshExchangeRatesCommand extends Command
{
    protected $signature = 'exchange-rates:refresh {--location= : Override DinarLive location} {--force : Ignore refresh cooldown}';

    protected $description = 'Fetch and cache the latest USD-to-IQD market exchange rate from DinarLive.';

    public function handle(ExchangeRateService $service): int
    {
        $location = $this->option('location') ?: null;
        $force = (bool) $this->option('force');

        try {
            $rate = $service->fetchLatestRate($location, $force);

            $this->info(sprintf(
                'Exchange rate synced [%s / %s]: 100 USD = %s IQD (1 USD = %s IQD) observed at %s',
                $rate->provider,
                $rate->location,
                number_format($rate->quoted_value),
                $rate->rate_per_unit,
                $rate->source_observed_at->format('Y-m-d H:i:s'),
            ));

            return self::SUCCESS;
        } catch (\Throwable $exception) {
            $this->error("Exchange rate refresh failed: {$exception->getMessage()}");

            return self::FAILURE;
        }
    }
}
