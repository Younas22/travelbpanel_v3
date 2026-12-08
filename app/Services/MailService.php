<?php

namespace App\Services;

use App\Models\Setting;
use Resend;

/**
 * Every email the site sends goes through here, using only Admin → Settings →
 * Email (Resend API key, sender name, sender email). Nothing is read from .env.
 */
class MailService
{
    /** Resend API key, sender name and sender email, as saved in Admin → Settings → Email. */
    public static function settings(): array
    {
        return [
            'key'   => trim((string) Setting::getValue('resend_api_key', 'email')),
            'name'  => trim((string) Setting::getValue('sender_name', 'email')),
            'email' => trim((string) Setting::getValue('sender_email', 'email')),
        ];
    }

    /** "Sender Name <sender@email>" from the email settings. */
    public static function from(): string
    {
        $s = self::settings();

        return $s['name'] !== '' ? "{$s['name']} <{$s['email']}>" : $s['email'];
    }

    /**
     * Send an email through Resend with the saved settings.
     * $params: to (string|array), subject, html, optional reply_to / cc / bcc.
     * Any "from" passed in is replaced by the sender from the settings.
     *
     * @throws \RuntimeException when the email settings are not filled in
     */
    public static function send(array $params)
    {
        $s = self::settings();
        if ($s['key'] === '' || $s['email'] === '') {
            throw new \RuntimeException('Email is not set up: add the Resend API key and sender email in Admin → Settings → Email.');
        }

        $params['from'] = self::from();
        $params['to'] = array_values(array_filter((array) $params['to']));

        return Resend::client($s['key'])->emails->send($params);
    }
}
