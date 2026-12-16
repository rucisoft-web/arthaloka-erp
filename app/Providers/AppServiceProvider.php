<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Database\SchemaMacros;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        SchemaMacros::register();
        $this->app->scoped(CurrentCompany::class);
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());
        Model::automaticallyEagerLoadRelationships();

        // Alias pendek untuk kolom *_type (source_type, partner_type, attachable_type, ...).
        Relation::morphMap(['user' => User::class] + config('morph_map', []));
    }
}
