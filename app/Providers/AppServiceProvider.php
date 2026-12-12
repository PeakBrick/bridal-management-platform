<?php

namespace App\Providers;

use App\Models\Comment;
use App\Models\Customer;
use App\Models\HireDetail;
use App\Models\Order;
use App\Models\Product;
use App\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        Relation::enforceMorphMap([
            Comment::MORPH_ALIAS => Comment::class,
            Customer::MORPH_ALIAS => Customer::class,
            HireDetail::MORPH_ALIAS => HireDetail::class,
            Order::MORPH_ALIAS => Order::class,
            Product::MORPH_ALIAS => Product::class,
            Task::MORPH_ALIAS => Task::class,
        ]);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        Number::useCurrency(config('app.currency'));

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
