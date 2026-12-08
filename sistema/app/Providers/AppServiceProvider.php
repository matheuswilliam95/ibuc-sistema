<?php

namespace App\Providers;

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
use Illuminate\Support\Facades\Gate;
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
        Livewire::addPersistentMiddleware([EnsureStructureDemo::class, RequireAccessContext::class]);
    }
}
