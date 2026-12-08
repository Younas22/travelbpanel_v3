<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Resend\Laravel\Facades\Resend;

class EmailServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    /**
     * Mail settings come only from Admin → Settings → Email (not .env), for
     * App\Services\MailService and for Laravel's own mailer alike.
     */
    public function boot(): void
    {
        try {
            if (!\Schema::hasTable('settings')) {
                return;
            }
            $mail = \App\Services\MailService::settings();
        } catch (\Throwable $e) {
            return; // no database yet (install / CLI)
        }

        config([
            'services.resend.key' => $mail['key'] ?: null,
            'mail.default'        => 'resend',
            'mail.from.address'   => $mail['email'] ?: null,
            'mail.from.name'      => $mail['name'] ?: null,
        ]);
    }

}