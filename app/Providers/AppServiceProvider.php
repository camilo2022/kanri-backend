<?php

namespace App\Providers;

use App\Mcp\ActorResolver;
use App\Models\MovementDetail;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderDetail;
use App\Models\Report;
use App\Models\TechnicalSheet;
use App\Models\TechnicalSheetDetail;
use App\Observers\MovementDetailObserver;
use App\Observers\NotificationObserver;
use App\Policies\ReportPolicy;
use App\Services\ActiveHeadquarter;
use App\Services\AssistantTurnClock;
use App\Services\NotificationRecorder;
use App\Support\ApiValidator;
use App\Support\ValidationMessages;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        Passport::ignoreRoutes();

        $this->app->singleton(NotificationRecorder::class);

        // La sede con la que trabaja el usuario en la petición (la fija el middleware ResolveHeadquarter)
        $this->app->scoped(ActiveHeadquarter::class);

        // Un reloj por job: el worker reutiliza el contenedor y `scoped` se limpia entre jobs
        $this->app->scoped(AssistantTurnClock::class);
    }

    public function boot(): void
    {
        // Mensajes de validación en español (lang/es). Se fija en código para no depender de APP_LOCALE ni de la caché de configuración
        $this->app->setLocale('es');

        // Un solo texto por regla estándar en todos los formularios (ver App\Support\ValidationMessages)
        Validator::resolver(function ($translator, $data, $rules, $messages, $attributes) {
            return new ApiValidator($translator, $data, $rules, ValidationMessages::clean($messages), $attributes);
        });

        Gate::policy(Report::class, ReportPolicy::class);
        MovementDetail::observe(MovementDetailObserver::class);

        // Un solo observer genérico para las notificaciones: cada modelo que genera eventos (ver NotificationEvent) se registra aquí
        foreach ([TechnicalSheet::class, TechnicalSheetDetail::class, ProductionOrder::class, ProductionOrderDetail::class, MovementDetail::class] as $model) {
            $model::observe(NotificationObserver::class);
        }

        // La llave de IA (token ai_token) solo la acepta el asistente (ActorResolver); la API normal la trata como inexistente.
        // Se reconoce también por su única habilidad, para que un token con el nombre anterior (ai_key) tampoco sirva
        Sanctum::authenticateAccessTokensUsing(
            fn ($access_token, bool $is_valid) => $is_valid
                && $access_token->name !== ActorResolver::KEY_NAME
                && $access_token->abilities !== [ActorResolver::KEY_ABILITY]
        );

        Passport::authorizationView('oauth.authorize');
        Passport::tokensCan(['mcp:use' => 'Usar el asistente de Kanri']);
        Passport::tokensExpireIn(now()->addYears(config('assistant.mcp_token_years')));
        Passport::refreshTokensExpireIn(now()->addYears(config('assistant.mcp_token_years')));

        RateLimiter::for('mcp', fn (Request $request) => Limit::perMinute(config('assistant.requests_per_minute'))
            ->by($request->user('mcp')?->id ?: $request->ip()));
    }
}
