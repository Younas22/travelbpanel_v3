<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\View;
use App\Models\Language;
use App\View\NovaAdminViewFinder;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Transparently serves resources/views/admin-nova/* in place of
        // admin/* when the current admin's Design Style is "nova" — see
        // NovaAdminViewFinder's docblock. Controllers/routes are never
        // touched; this is the only place the swap happens. The agent panel
        // has a single (Classic) design, so it needs no finder.
        $this->app->extend('view.finder', function ($finder) {
            return new NovaAdminViewFinder($finder);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        \Event::listen(RequestHandled::class, function (RequestHandled $event) {
            if (isset($event->response->exception) && 
                $event->response->exception instanceof \Illuminate\Session\TokenMismatchException) {
                \Log::error('CSRF Token Mismatch', [
                    'url' => $event->request->url(),
                    'token' => $event->request->input('_token'),
                    'session_token' => $event->request->session()->token(),
                    'referrer' => $event->request->header('referer'),
                    'user_agent' => $event->request->header('User-Agent')
                ]);
            }
        });

        $this->registerHelpers();
        $this->registerReportLogs();

        // Share active languages with all views
        View::composer('*', function ($view) {
            $view->with('activeLanguages', Language::getActive());
        });
    }

    /**
     * Admin reports: booking events (created / status / payment / PNR / ticket / cancel),
     * sign-in activity and admin changes → activity_logs (App\Services\ActivityLogger).
     */
    private function registerReportLogs(): void
    {
        $bookings = [
            'flight' => \App\Models\FlightBooking::class,
            'hotel'  => \App\Models\HotelBooking::class,
            'tour'   => \App\Models\TourBooking::class,
            'umrah'  => \App\Models\UmrahBooking::class,
        ];
        foreach ($bookings as $type => $model) {
            $model::created(fn ($b) => \App\Services\ActivityLogger::booking($b, $type, 'created'));
            $model::updated(fn ($b) => \App\Services\ActivityLogger::booking($b, $type, 'updated'));
            $model::deleted(fn ($b) => \App\Services\ActivityLogger::booking($b, $type, 'deleted'));
        }

        $who = fn ($u) => trim(($u->first_name ?? '') . ' ' . ($u->last_name ?? '')) ?: ($u->email ?? 'User');
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Login::class, function ($e) use ($who) {
            \App\Services\ActivityLogger::log('auth', 'login', $who($e->user) . ' signed in', ['type' => 'user', 'id' => $e->user->id ?? null, 'ref' => $e->user->email ?? null]);
        });
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Logout::class, function ($e) use ($who) {
            if ($e->user) \App\Services\ActivityLogger::log('auth', 'logout', $who($e->user) . ' signed out', ['type' => 'user', 'id' => $e->user->id ?? null, 'ref' => $e->user->email ?? null]);
        });
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Failed::class, function ($e) {
            $email = is_array($e->credentials ?? null) ? ($e->credentials['email'] ?? null) : null; // the password is never logged
            \App\Services\ActivityLogger::log('auth', 'login_failed', 'Failed sign-in' . ($email ? ' for ' . $email : ''), ['type' => 'user', 'ref' => $email]);
        });
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Registered::class, function ($e) use ($who) {
            \App\Services\ActivityLogger::log('user', 'registered', $who($e->user) . ' registered', ['type' => 'user', 'id' => $e->user->id ?? null, 'ref' => $e->user->email ?? null]);
        });

        // Admin panel changes (create / update / delete): action + page only, never the form values
        \Illuminate\Support\Facades\Event::listen(RequestHandled::class, function (RequestHandled $event) {
            $r = $event->request;
            if (in_array($r->method(), ['GET', 'HEAD', 'OPTIONS'], true) || !$r->user() || $r->user()->user_type !== 'admin') return;
            $route = $r->route();
            $name = $route ? (string) $route->getName() : '';
            if (!str_starts_with($name, 'admin.') || str_contains($name, 'logout') || $event->response->getStatusCode() >= 400) return;
            $verb = ['POST' => 'created', 'PUT' => 'updated', 'PATCH' => 'updated', 'DELETE' => 'deleted'][$r->method()] ?? strtolower($r->method());
            $area = ucwords(str_replace(['admin.', '.', '-', '_'], ['', ' › ', ' ', ' '], $name));
            $params = collect($route->parameters())->map(fn ($v) => is_object($v) ? ($v->id ?? null) : $v)->filter(fn ($v) => is_scalar($v))->all();
            \App\Services\ActivityLogger::log('admin', $verb, $area . ($params ? ' (#' . implode(', ', $params) . ')' : ''), ['type' => 'route', 'ref' => $name], ['url' => $r->path()]);
        });
    }

    public function registerHelpers()
    {
        require_once app_path('Helpers/TranslationHelper.php');
    }
}