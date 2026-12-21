<?php

namespace App\Providers;

use App\Accounts\AccountInput;
use App\Http\Middleware\EnsureCommunityAccount;
use App\Http\Middleware\EnsureStructureDemo;
use App\Http\Middleware\RequireAccessContext;
use App\Models\Classroom;
use App\Models\CurriculumEdition;
use App\Models\CurriculumModule;
use App\Models\Level;
use App\Models\LocalUnit;
use App\Models\ModuleOffering;
use App\Models\PedagogicalRule;
use App\Models\Person;
use App\Models\Region;
use App\Policies\PersonPolicy;
use App\Policies\StructurePolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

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
        foreach ([Region::class, LocalUnit::class, Classroom::class, ModuleOffering::class, CurriculumEdition::class, CurriculumModule::class, Level::class, PedagogicalRule::class] as $model) {
            Gate::policy($model, StructurePolicy::class);
        }
        Gate::policy(Person::class, PersonPolicy::class);
        Livewire::addPersistentMiddleware([EnsureStructureDemo::class, EnsureCommunityAccount::class, RequireAccessContext::class]);

        RateLimiter::for('accounts.login', fn (Request $request) => [
            Limit::perMinute(30)->by('ip:'.$request->ip()),
            Limit::perMinute(5)->by('address:'.hash('sha256', AccountInput::email($request->input('email')))),
        ]);
        RateLimiter::for('homologation.login', function (Request $request) {
            $identifier = AccountInput::email($request->input('homologation_user'));

            return str_contains($identifier, '@') ? [
                Limit::perMinute(30)->by('ip:'.$request->ip()),
                Limit::perMinute(5)->by('address:'.hash('sha256', $identifier)),
            ] : Limit::perMinute(8)->by('environment:'.$request->ip());
        });
        RateLimiter::for('accounts.links', fn (Request $request) => [
            Limit::perMinute(45)->by('ip:'.$request->ip()),
            Limit::perMinute(8)->by($request->route()->getName().':'.($request->user()?->id ?? $request->ip())),
        ]);
        RateLimiter::for('accounts.mfa', fn (Request $request) => [
            Limit::perMinute(20)->by('ip:'.$request->ip()),
            Limit::perMinute(5)->by('account:'.$request->user()?->id),
        ]);
    }
}
