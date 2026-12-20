<?php

namespace App\Providers;

use App\Enums\UserRole;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\User;
use App\Policies\ActivityPolicy;
use App\Policies\PurchasePolicy;
use App\Policies\RolePolicy;
use App\Policies\SalePolicy;
use App\Policies\UserPolicy;
use App\Support\LocaleHelper;
use Filament\Forms\Components\DateTimePicker;
use Filament\Tables\Table;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Gate::before(static function (User $user, string $ability): ?bool {
            return $user->hasRole(UserRole::SuperAdmin->value) ? true : null;
        });

        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(Activity::class, ActivityPolicy::class);
        Gate::policy(Sale::class, SalePolicy::class);
        Gate::policy(Purchase::class, PurchasePolicy::class);

        Table::configureUsing(static function (Table $table): void {
            $table
                ->defaultDateDisplayFormat(static fn (): string => LocaleHelper::dateFormat())
                ->defaultDateTimeDisplayFormat(static fn (): string => LocaleHelper::dateTimeFormat(true));
        });

        DateTimePicker::configureUsing(static function (DateTimePicker $picker): void {
            $picker
                ->defaultDateDisplayFormat(static fn (): string => LocaleHelper::dateFormat())
                ->defaultDateTimeDisplayFormat(static fn (): string => LocaleHelper::dateTimeFormat())
                ->defaultDateTimeWithSecondsDisplayFormat(static fn (): string => LocaleHelper::dateTimeFormat(true));
        });

        Event::listen(Login::class, static function (Login $event): void {
            if ($event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->save();

                activity('auth')
                    ->causedBy($event->user)
                    ->event('login')
                    ->log('User logged in');
            }
        });
    }
}
