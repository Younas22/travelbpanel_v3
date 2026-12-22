<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Writes the admin report logs (search_logs, activity_logs).
 * Logging must never break a page: every write is wrapped and failures are ignored.
 * Only search form values are logged — never supplier results — and never passwords / card data.
 */
class ActivityLogger
{
    /** Fields that never go into a log, whatever the model / request. */
    private const SECRET = ['password', 'own_password', 'remember_token', 'card', 'card_number', 'cvv', 'cvc', 'payment_card',
        'sandbox_card', 'api_credential_1', 'api_credential_2', 'api_credential_3', 'api_credential_4', 'api_credential_5',
        'api_credential_6', 'db_password', 'token', '_token'];

    /** Booking status / payment fields worth a "booking log" line when they change. */
    private const BOOKING_FIELDS = ['booking_status_flag', 'booking_payment_state', 'booking_air_pnr', 'booking_hotel_pnr',
        'booking_pnr', 'booking_ticketed_at', 'booking_payment_gateway'];

    public static function search(string $module, array $data): void
    {
        try {
            $user = auth()->user();
            $int = fn ($v) => max(0, min(99, (int) $v));
            DB::table('search_logs')->insert([
                'module'      => $module,
                'origin'      => self::cut($data['origin'] ?? null, 120),
                'destination' => self::cut($data['destination'] ?? null, 120),
                'date_from'   => self::date($data['date_from'] ?? null),
                'date_to'     => self::date($data['date_to'] ?? null),
                'trip_type'   => self::cut($data['trip_type'] ?? null, 20),
                'cabin'       => self::cut($data['cabin'] ?? null, 30),
                'adults'      => $int($data['adults'] ?? 0),
                'children'    => $int($data['children'] ?? 0),
                'infants'     => $int($data['infants'] ?? 0),
                'params'      => !empty($data['params']) ? json_encode(self::clean((array) $data['params'])) : null,
                'user_id'     => $user->id ?? null,
                'user_type'   => self::userType($user),
                'ip_address'  => request()->ip(),
                'user_agent'  => self::cut(request()->userAgent(), 255),
                'created_at'  => now(),
            ]);
        } catch (\Throwable $e) {
            // never break the search page
        }
    }

    public static function log(string $category, string $action, ?string $description = null, array $subject = [], array $properties = []): void
    {
        try {
            $user = auth()->user();
            DB::table('activity_logs')->insert([
                'category'     => $category,
                'action'       => self::cut($action, 60),
                'description'  => self::cut($description, 500),
                'subject_type' => self::cut($subject['type'] ?? null, 30),
                'subject_id'   => $subject['id'] ?? null,
                'subject_ref'  => self::cut($subject['ref'] ?? null, 80),
                'properties'   => $properties ? json_encode(self::clean($properties)) : null,
                'user_id'      => $user->id ?? null,
                'user_type'    => $user ? self::userType($user) : (app()->runningInConsole() ? 'system' : 'guest'),
                'user_name'    => $user ? self::cut(trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')) ?: ($user->email ?? null), 150) : null,
                'ip_address'   => app()->runningInConsole() ? null : request()->ip(),
                'user_agent'   => app()->runningInConsole() ? null : self::cut(request()->userAgent(), 255),
                'created_at'   => now(),
            ]);
        } catch (\Throwable $e) {
            // never break the page
        }
    }

    /** Booking model events (see BookingLogObserver). */
    public static function booking(Model $booking, string $type, string $event): void
    {
        $ref = $booking->booking_code_ref ?? $booking->id;
        $subject = ['type' => $type, 'id' => $booking->id, 'ref' => (string) $ref];
        if ($event === 'created') {
            self::log('booking', 'created', ucfirst($type) . " booking {$ref} created", $subject, [
                'status'   => $booking->booking_status_flag ?? null,
                'payment'  => $booking->booking_payment_state ?? null,
                'amount'   => $booking->booking_fare_base ?? null,
                'currency' => $booking->booking_currency_origin ?? null,
                'supplier' => $booking->booking_supplier_name ?? null,
                'via'      => $booking->booked_via ?? null,
            ]);
            return;
        }
        if ($event === 'deleted') {
            self::log('booking', 'deleted', ucfirst($type) . " booking {$ref} deleted", $subject);
            return;
        }
        $changes = [];
        foreach (self::BOOKING_FIELDS as $f) {
            if ($booking->isDirty($f) || $booking->wasChanged($f)) {
                $old = $booking->getOriginal($f);
                $new = $booking->getAttribute($f);
                if ((string) $old === (string) $new) continue;
                $changes[$f] = ['from' => $old instanceof \DateTimeInterface ? $old->format('Y-m-d H:i') : $old,
                                'to'   => $new instanceof \DateTimeInterface ? $new->format('Y-m-d H:i') : $new];
            }
        }
        if (!$changes) return;
        $action = match (true) {
            isset($changes['booking_status_flag']) && $changes['booking_status_flag']['to'] === 'cancelled' => 'cancelled',
            isset($changes['booking_ticketed_at']) && !empty($changes['booking_ticketed_at']['to']) => 'ticketed',
            isset($changes['booking_payment_state']) && $changes['booking_payment_state']['to'] === 'paid' => 'paid',
            isset($changes['booking_payment_state']) && $changes['booking_payment_state']['to'] === 'refunded' => 'refunded',
            isset($changes['booking_status_flag']) && $changes['booking_status_flag']['to'] === 'confirmed' => 'confirmed',
            isset($changes['booking_air_pnr']) || isset($changes['booking_hotel_pnr']) || isset($changes['booking_pnr']) => 'pnr_created',
            isset($changes['booking_status_flag']) => 'status_changed',
            default => 'updated',
        };
        $label = ['booking_status_flag' => 'Status', 'booking_payment_state' => 'Payment', 'booking_air_pnr' => 'PNR', 'booking_hotel_pnr' => 'PNR',
            'booking_pnr' => 'PNR', 'booking_ticketed_at' => 'Ticketed', 'booking_payment_gateway' => 'Gateway'];
        $text = collect($changes)->map(fn ($c, $f) => ($label[$f] ?? $f) . ': ' . ($c['from'] ?: '—') . ' → ' . ($c['to'] ?: '—'))->implode(', ');
        self::log('booking', $action, ucfirst($type) . " booking {$ref} — {$text}", $subject, $changes);
    }

    public static function userType($user): string
    {
        if (!$user) return 'guest';
        $t = strtolower((string) ($user->user_type ?? ''));
        if ($t === 'user' || $t === 'customer') return 'customer';
        return in_array($t, ['admin', 'agent'], true) ? $t : ($t ?: 'customer');
    }

    private static function clean(array $data): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            if (in_array(strtolower((string) $k), self::SECRET, true) || preg_match('/pass(word)?|card|cvv|secret|token/i', (string) $k)) continue;
            $out[$k] = is_array($v) ? self::clean($v) : (is_string($v) ? self::cut($v, 300) : $v);
        }
        return $out;
    }

    private static function cut($v, int $len): ?string
    {
        if ($v === null || $v === '') return null;
        return mb_substr((string) $v, 0, $len);
    }

    private static function date($v): ?string
    {
        if (!$v) return null;
        try {
            return \Carbon\Carbon::parse(str_replace('/', '-', (string) $v))->toDateString();
        } catch (\Throwable $e) {
            return null;
        }
    }
}
