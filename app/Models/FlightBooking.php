<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class FlightBooking extends Model
{
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'flights_booking';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'booking_code_ref',
        'booking_status_flag',
        'booking_air_pnr',
        'booking_order_id',
        'booking_ticket_numbers',
        'booking_ticket_response',
        'booking_ticketed_at',
        'booking_fare_base',
        'agent_fee',
        'booking_adult_count',
        'booking_child_count',
        'booking_infant_count',
        'booking_currency_origin',
        'booking_data',
        'booking_response_json',
        'booking_response_error',
        'booking_payment_state',
        'booking_supplier_name',
        'booking_txn_id',
        'booking_user_data',
        'booking_guest',
        'booking_nationality_code',
        'booking_flight_segment',
        'booking_payment_gateway',
        'agent_id',
        'user_id',
        'booked_via',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'booking_data' => 'array',
        'booking_response_json' => 'array',
        'booking_guest' => 'array',
        'booking_flight_segment' => 'array',
        'booking_user_data' => 'array',
        'booking_ticket_numbers' => 'array',
        'booking_ticket_response' => 'array',
        'booking_ticketed_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * The agent who made this booking, when booked_via is "agent".
     */
    public function agent()
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    /**
     * Get the customer name from user data or guest data
     */
    public function getCustomerNameAttribute()
    {
        $userData = is_array($this->booking_user_data) ? $this->booking_user_data : json_decode($this->booking_user_data, true);
        
        if (!empty($userData['first_name']) || !empty($userData['last_name'])) {
            return trim(($userData['first_name'] ?? '') . ' ' . ($userData['last_name'] ?? ''));
        }

        $guestData = is_array($this->booking_guest) ? $this->booking_guest : json_decode($this->booking_guest, true);
        if (!empty($guestData) && is_array($guestData)) {
            $firstGuest = $guestData[0] ?? [];
            return trim(($firstGuest['first_name'] ?? '') . ' ' . ($firstGuest['last_name'] ?? ''));
        }

        return 'N/A';
    }

    /**
     * Get the customer email
     */
    public function getCustomerEmailAttribute()
    {
        $userData = is_array($this->booking_user_data) ? $this->booking_user_data : json_decode($this->booking_user_data, true);
        
        if (!empty($userData['user_email'])) {
            return $userData['user_email'];
        }

        $guestData = is_array($this->booking_guest) ? $this->booking_guest : json_decode($this->booking_guest, true);
        if (!empty($guestData) && is_array($guestData)) {
            $firstGuest = $guestData[0] ?? [];
            return $firstGuest['email'] ?? 'N/A';
        }

        return 'N/A';
    }

    /**
     * Get flight route information
     */
    public function getFlightRouteAttribute()
    {
        $segmentData = is_array($this->booking_flight_segment) ? $this->booking_flight_segment : json_decode($this->booking_flight_segment, true);
        
        if (!empty($segmentData['segments']) && is_array($segmentData['segments'])) {
            $segments = $segmentData['segments'];
            
            if (!empty($segments[0]) && is_array($segments[0])) {
                $firstSegment = $segments[0][0] ?? $segments[0];
                $lastSegment = end($segments[0]);
                
                $departure = $firstSegment['departure']['airport'] ?? 'N/A';
                $arrival = $lastSegment['arrival']['airport'] ?? 'N/A';
                
                $stopCount = count($segments[0]) - 1;
                $stopText = $stopCount === 0 ? 'Non-stop' : $stopCount . ' Stop' . ($stopCount > 1 ? 's' : '');
                
                return [
                    'route' => $departure . ' → ' . $arrival,
                    'stops' => $stopText
                ];
            }
        }

        return [
            'route' => 'N/A → N/A',
            'stops' => 'N/A'
        ];
    }

    /**
     * Get flight details (airline and flight number)
     */
    public function getFlightDetailsAttribute()
    {
        $segmentData = is_array($this->booking_flight_segment) ? $this->booking_flight_segment : json_decode($this->booking_flight_segment, true);
        
        if (!empty($segmentData['segments']) && is_array($segmentData['segments'])) {
            $segments = $segmentData['segments'];
            
            if (!empty($segments[0]) && is_array($segments[0])) {
                $firstSegment = $segments[0][0] ?? $segments[0];
                
                return [
                    'flight_number' => $firstSegment['flight_number'] ?? 'N/A',
                    'airline' => $firstSegment['airline_name'] ?? 'N/A'
                ];
            }
        }

        return [
            'flight_number' => 'N/A',
            'airline' => 'N/A'
        ];
    }

    /**
     * Get travel date information
     */
    public function getTravelDateAttribute()
    {
        $segmentData = is_array($this->booking_flight_segment) ? $this->booking_flight_segment : json_decode($this->booking_flight_segment, true);
        
        if (!empty($segmentData['segments']) && is_array($segmentData['segments'])) {
            $segments = $segmentData['segments'];
            
            if (!empty($segments[0]) && is_array($segments[0])) {
                $firstSegment = $segments[0][0] ?? $segments[0];
                
                // Some suppliers (e.g. Duffel) store only departure.booking_time, not departure.date.
                $departureDate = $firstSegment['departure']['date'] ?? $firstSegment['departure']['booking_time'] ?? null;
                if (!empty($departureDate)) {
                    $date = Carbon::parse($departureDate);
                    $time = $firstSegment['departure']['time'] ?? '';
                    
                    return [
                        'date' => $date->format('M j, Y'),
                        'time' => $time
                    ];
                }
            }
        }

        return [
            'date' => 'N/A',
            'time' => 'N/A'
        ];
    }

    /**
     * Get passenger count information
     */
    public function getPassengerCountAttribute()
    {
        $adults = $this->booking_adult_count ?? 0;
        $children = $this->booking_child_count ?? 0;
        $infants = $this->booking_infant_count ?? 0;

        $parts = [];
        if ($adults > 0) $parts[] = $adults . ' Adult' . ($adults > 1 ? 's' : '');
        if ($children > 0) $parts[] = $children . ' Child' . ($children > 1 ? 'ren' : '');
        if ($infants > 0) $parts[] = $infants . ' Infant' . ($infants > 1 ? 's' : '');

        return !empty($parts) ? implode(', ', $parts) : '0 Passengers';
    }

    /**
     * Ticket fare, the agent's own fee and fare + fee, in $currency
     * (null = the booking's own currency). The fee is what the agent
     * charges their client; the wallet only pays the fare.
     */
    public function amountsIn(?string $currency = null): array
    {
        $from = $this->booking_currency_origin ?: 'USD';
        $to   = $currency ?: $from;
        $conv = fn ($v) => $from === $to ? (float) $v : (float) convertCurrency((float) $v, $from, $to);

        $fare = $conv(str_replace([',', ' '], '', (string) ($this->booking_fare_base ?? 0)));
        $fee  = $conv($this->agent_fee ?? 0);

        return ['currency' => $to, 'fare' => round($fare, 2), 'fee' => round($fee, 2), 'total' => round($fare + $fee, 2)];
    }

    /**
     * Get formatted amount
     */
    public function getFormattedAmountAttribute()
    {
        $currency = $this->booking_currency_origin ?? 'USD';
        $amount = $this->booking_fare_base ?? '0';
        
        // Remove commas and spaces from amount
        $cleanAmount = str_replace([',', ' '], '', $amount);
        
        return $currency . ' ' . number_format((float)$cleanAmount, 0);
    }

    /**
     * Get status badge class
     */
    public function getStatusBadgeClassAttribute()
    {
        switch ($this->booking_status_flag) {
            case 'confirmed':
                return 'status-confirmed';
            case 'pending':
                return 'status-pending';
            case 'cancelled':
                return 'status-cancelled';
            default:
                return 'status-pending';
        }
    }

    /**
     * Get payment status badge class
     */
    public function getPaymentStatusBadgeClassAttribute()
    {
        switch ($this->booking_payment_state) {
            case 'paid':
                return 'status-confirmed';
            case 'unpaid':
                return 'status-pending';
            case 'refunded':
                return 'status-refunded';
            default:
                return 'status-pending';
        }
    }

    /**
     * Scope for filtering by status
     */
    public function scopeByStatus($query, $status)
    {
        return $query->where('booking_status_flag', $status);
    }

    /**
     * Scope for filtering by payment state
     */
    public function scopeByPaymentState($query, $paymentState)
    {
        return $query->where('booking_payment_state', $paymentState);
    }

    /**
     * Scope for searching bookings
     */
    public function scopeSearch($query, $search)
    {
        return $query->where(function ($query) use ($search) {
            $query->where('booking_code_ref', 'like', "%{$search}%")
                  ->orWhere('booking_air_pnr', 'like', "%{$search}%")
                  ->orWhere('booking_user_data', 'like', "%{$search}%")
                  ->orWhere('booking_guest', 'like', "%{$search}%");
        });
    }

    /**
     * Scope for date range filtering
     */
    public function scopeByDateRange($query, $startDate, $endDate)
    {
        if ($startDate && $endDate) {
            return $query->whereBetween('created_at', [$startDate, $endDate]);
        } elseif ($startDate) {
            return $query->where('created_at', '>=', $startDate);
        } elseif ($endDate) {
            return $query->where('created_at', '<=', $endDate);
        }
        
        return $query;
    }

    /** PNR created but not paid yet (Reserve button): pay → ticket is issued. */
    /** Reserve / Issue Ticket flow is only for Amadeus Quick Connect. */
    public static function supportsReserve(?string $supplier): bool
    {
        return str_contains(preg_replace('/[^a-z]/', '', strtolower((string) $supplier)), 'amadeusquickconnect');
    }

    /**
     * AQC: last moment the ticket can be issued at this fare (= price guarantee).
     * Order's ticketingAgreement dateTime first, else the offer's lastTicketingDate.
     */
    public function ticketTimeLimit(): ?\Carbon\Carbon
    {
        if (!self::supportsReserve($this->booking_supplier_name)) {
            return null;
        }
        $dec = function ($v) { while (is_string($v)) { $v = json_decode($v, true); } return is_array($v) ? $v : []; };
        $order = $dec($this->booking_response_json)['data'] ?? [];
        $offer = $dec($this->booking_data);
        $value = $order['ticketingAgreement']['dateTime']
            ?? $order['flightOffers'][0]['lastTicketingDateTime']
            ?? $order['flightOffers'][0]['lastTicketingDate']
            ?? $offer['lastTicketingDateTime']
            ?? $offer['lastTicketingDate']
            ?? null;
        try {
            if (!$value) return null;
            $dt = \Carbon\Carbon::parse($value);
            return preg_match('/T\d{2}:\d{2}/', (string) $value) ? $dt : $dt->endOfDay();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * "31 Dec 2026, 23:59". The airline time when the API sends one; a date-only
     * lastTicketingDate runs to the end of that day.
     */
    public static function limitText($value): ?string
    {
        if (!$value) {
            return null;
        }
        $dt = $value instanceof \Carbon\Carbon ? $value : \Carbon\Carbon::parse($value);
        $hasTime = is_string($value) ? (bool) preg_match('/T\d{2}:\d{2}/', $value) : $dt->format('H:i:s') !== '00:00:00';
        return $hasTime ? $dt->format('d M Y, H:i') : $dt->format('d M Y') . ', 23:59';
    }

    /**
     * AQC values exactly as the API returned them (no formatting):
     * price_until = offer lastTicketingDate(Time); ticket_limit = order ticketingAgreement dateTime / lastTicketingDate(Time).
     */
    public function aqcLimits(): array
    {
        if (!self::supportsReserve($this->booking_supplier_name)) {
            return ['price_until' => null, 'ticket_limit' => null];
        }
        $dec = function ($v) { while (is_string($v)) { $v = json_decode($v, true); } return is_array($v) ? $v : []; };
        $order = $dec($this->booking_response_json)['data'] ?? [];
        $offer = $dec($this->booking_data);
        $oOffer = $order['flightOffers'][0] ?? [];
        return [
            'price_until'  => $offer['lastTicketingDateTime'] ?? $offer['lastTicketingDate'] ?? $oOffer['lastTicketingDateTime'] ?? $oOffer['lastTicketingDate'] ?? null,
            'ticket_limit' => $order['ticketingAgreement']['dateTime'] ?? $oOffer['lastTicketingDateTime'] ?? $oOffer['lastTicketingDate'] ?? null,
        ];
    }

    /** AQC reservation cancelled through the cancel API (invoice or admin). */
    public function isReservationCancelled(): bool
    {
        $r = $this->booking_ticket_response;
        while (is_string($r)) { $r = json_decode($r, true); }
        return $this->booking_status_flag === 'cancelled' && is_array($r) && !empty($r['cancel']);
    }

    /** Suppliers whose unticketed order (PNR) can be cancelled online through api/{slug}/cancel_order. */
    public static function supportsCancel(?string $supplier): bool
    {
        return self::supportsReserve($supplier)
            || str_contains(preg_replace('/[^a-z]/', '', strtolower((string) $supplier)), 'pkfare');
    }

    /** Booking has a PNR with the supplier, no ticket yet, not cancelled: it can be cancelled online. */
    public function canSupplierCancel(): bool
    {
        if ($this->isReserved()) {
            return empty($this->booking_ticket_numbers);
        }
        return self::supportsCancel($this->booking_supplier_name)
            && !self::supportsReserve($this->booking_supplier_name)
            && !empty($this->booking_air_pnr)
            && !empty($this->booking_order_id)
            && empty($this->booking_ticket_numbers)
            && !$this->ticketPending() // already paid to the supplier for ticketing
            && $this->booking_status_flag !== 'cancelled';
    }

    /**
     * Can the e-ticket be viewed / printed? AQC: only once the ticket is issued
     * (ticket numbers from the API or added by the admin). Other suppliers (PKFARE):
     * once the ticket numbers are in.
     */
    public function ticketAvailable(): bool
    {
        if (!self::supportsReserve($this->booking_supplier_name)) {
            // PKFARE and others: only once the supplier has sent the ticket numbers
            return !empty($this->booking_ticket_numbers);
        }
        return !empty($this->booking_ticket_numbers) || !empty($this->booking_ticketed_at);
    }

    /** Ticketing sent and paid with the supplier (PKFARE), ticket numbers not received yet. */
    public function ticketPending(): bool
    {
        if (!empty($this->booking_ticket_numbers) || $this->booking_status_flag === 'cancelled') {
            return false;
        }
        $r = $this->booking_ticket_response;
        while (is_string($r)) { $r = json_decode($r, true); }
        return is_array($r) && !empty($r['data']['pending']);
    }

    public function isReserved(): bool
    {
        return self::supportsReserve($this->booking_supplier_name)
            && !empty($this->booking_air_pnr)
            && $this->booking_payment_state !== 'paid'
            && $this->booking_status_flag !== 'cancelled';
    }
}
