<?php
// app/Models/TravelPartner.php

namespace App\Models;

use App\Casts\SafeEncrypted;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Casts\Attribute;

class TravelPartner extends Model
{
    use HasFactory;

    protected $fillable = [
        'module_id',
        'supplier_type',
        'company_name',
        'profile_image',
        'api_type',
        'partner_tier',
        'status',
        'commission_rate',
        'commission_type',
        'discount_rate',
        'discount_type',
        'b2c_markup',
        'b2c_markup_type',
        'b2b_markup',
        'b2b_markup_type',
        'monthly_revenue',
        'integration_date',
        'contract_end_date',
        'api_credential_1',
        'api_credential_2',
        'api_credential_3',
        'api_credential_4',
        'api_credential_5',
        'api_credential_6',
        'payment_card',
        'sandbox_card',
        'db_host',
        'db_port',
        'db_database',
        'db_username',
        'db_password',
        'last_api_test_status',
        'last_api_test_message',
        'last_api_test_at',
        'last_db_test_status',
        'last_db_test_message',
        'last_db_test_at',
        'development_mode',
        'currency_support',
        'payment_integration',
        'custom_pnr_format',
        'api_uptime',
        'total_bookings',
        'total_revenue',
        'revenue_growth',
        'admin_notes',
        'contract_details',
        'contact_email',
        'contact_phone',
        'contact_person',
        'supported_currencies',
        'supported_countries',
        'last_api_call',
        'last_revenue_update',
        'created_by',
        'updated_by'
    ];

    protected $casts = [
        'integration_date' => 'date',
        'contract_end_date' => 'date',
        'commission_rate' => 'decimal:2',
        'monthly_revenue' => 'decimal:2',
        'total_revenue' => 'decimal:2',
        'revenue_growth' => 'decimal:2',
        'api_uptime' => 'decimal:2',
        'total_bookings' => 'integer',
        'development_mode' => 'boolean',
        'currency_support' => 'boolean',
        'payment_integration' => 'boolean',
        'custom_pnr_format' => 'boolean',
        'supported_currencies' => 'array',
        'supported_countries' => 'array',
        'last_api_call' => 'datetime',
        'last_revenue_update' => 'datetime',
        'api_credential_1' => SafeEncrypted::class,
        'api_credential_2' => SafeEncrypted::class,
        'api_credential_3' => SafeEncrypted::class,
        'api_credential_4' => SafeEncrypted::class,
        'api_credential_5' => SafeEncrypted::class,
        'api_credential_6' => SafeEncrypted::class,
        'payment_card' => SafeEncrypted::class,
        'sandbox_card' => SafeEncrypted::class,
        'db_password' => SafeEncrypted::class,
        'last_api_test_at' => 'datetime',
        'last_db_test_at' => 'datetime',
    ];

    protected $hidden = [
        'api_credential_1', // Hide API credentials
        'api_credential_2',
        'api_credential_3',
        'api_credential_4',
        'api_credential_5',
        'api_credential_6',
        'payment_card',
        'sandbox_card',
        'db_password', // Hide database credentials
    ];

        /**
     * Saved payment card (WebBeds live bookings): ['cardName', 'cardNumber', 'expiryMonth', 'expiryYear', 'securityCode']
     * in the shape rezpayments_tokenize() takes, or null when none is saved / it can't be decrypted.
     */
    public function paymentCard(): ?array
    {
        $card = json_decode((string) $this->payment_card, true);

        return is_array($card) && !empty($card['cardNumber']) ? $card : null;
    }

    /** Card for WebBeds sandbox bookings, as saved in admin (Payment Details), or null when none. */
    public function sandboxCard(): ?array
    {
        $card = json_decode((string) $this->sandbox_card, true);

        return is_array($card) && !empty($card['cardNumber']) ? $card : null;
    }

    /** Safe summary for the admin UI — never the full number or the security code. */
    public function paymentCardSummary(): ?array
    {
        $card = $this->paymentCard();

        return $card ? [
            'name'   => $card['cardName'] ?? '',
            'last4'  => substr((string) $card['cardNumber'], -4),
            'expiry' => sprintf('%02d/%s', (int) ($card['expiryMonth'] ?? 0), $card['expiryYear'] ?? ''),
        ] : null;
    }

    /** API environment sent to the supplier controllers: Development mode on → "dev" (test API), off → "pro" (live API). */
    /** API route prefix for this supplier: "amadeus_quick_connect_(AQC)" → "amadeus_quick_connect". */
    public function apiSlug(): string
    {
        $slug = strtolower(preg_replace('/\s*\(.*?\)\s*/', '', (string) $this->company_name));
        return trim(preg_replace('/[^a-z0-9_]+/', '_', $slug), '_');
    }

    public function apiEnv(): string
    {
        return $this->development_mode ? 'dev' : 'pro';
    }

    public function module()
    {
        return $this->belongsTo(Module::class, 'module_id');
    }

    /**
     * Featured hotels / tours / umrah packages are shown on the website only when
     * the module is active AND its Manual supplier (Admin → Suppliers) is active.
     */
    public static function featuredEnabled(string $moduleSlug): bool
    {
        static $known = [];

        return $known[$moduleSlug] ??= (bool) getActiveModule($moduleSlug)
            && static::where('supplier_type', 'manual')
                ->where('status', 'active')
                ->whereHas('module', fn ($q) => $q->where('slug', $moduleSlug))
                ->exists();
    }


    // Relationships
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class, 'partner_id');
    }

    public function imports()
    {
        return $this->hasMany(TravelPartnerImport::class);
    }

    // Scopes
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeSuspended($query)
    {
        return $query->where('status', 'suspended');
    }

    public function scopeByTier($query, $tier)
    {
        return $query->where('partner_tier', $tier);
    }

    public function scopeEnterprise($query)
    {
        return $query->where('partner_tier', 'enterprise');
    }

    public function scopePremium($query)
    {
        return $query->where('partner_tier', 'premium');
    }

    public function scopeExpiringSoon($query, $days = 30)
    {
        return $query->where('contract_end_date', '<=', now()->addDays($days));
    }

    // Accessors
    public function getIntegrationAgeAttribute()
    {
        return $this->integration_date ? $this->integration_date->diffForHumans() : null;
    }

    public function getContractStatusAttribute()
    {
        if (!$this->contract_end_date) return 'No end date';

        if ($this->contract_end_date->isPast()) {
            return 'Expired';
        } elseif ($this->contract_end_date->diffInDays() <= 30) {
            return 'Expiring Soon';
        } else {
            return 'Active';
        }
    }

    public function getRevenueGrowthTextAttribute()
    {
        $growth = $this->revenue_growth;
        if ($growth > 0) {
            return "+{$growth}% this month";
        } elseif ($growth < 0) {
            return "{$growth}% this month";
        } else {
            return "No change";
        }
    }

    public function getApiHealthStatusAttribute()
    {
        $uptime = $this->api_uptime;
        if ($uptime >= 95) return 'excellent';
        if ($uptime >= 85) return 'good';
        return 'poor';
    }

    public function getPartnerLogoAttribute()
    {
        // Generate initials from company name
        $words = explode(' ', $this->company_name);
        $initials = '';
        foreach ($words as $word) {
            $initials .= strtoupper(substr($word, 0, 1));
            if (strlen($initials) >= 2) break;
        }
        return $initials ?: strtoupper(substr($this->company_name, 0, 2));
    }

    public function getMonthlyRevenueFormattedAttribute()
    {
        return '$' . number_format($this->monthly_revenue);
    }

    public function getTotalRevenueFormattedAttribute()
    {
        return '$' . number_format($this->total_revenue);
    }

    // Mutators
    public function setCompanyNameAttribute($value)
    {
        $this->attributes['company_name'] = $value;
    }

    // Methods
    public function activate()
    {
        $this->update(['status' => 'active']);
    }

    public function suspend()
    {
        $this->update(['status' => 'suspended']);
    }

    public function updateRevenue($amount)
    {
        $oldRevenue = $this->monthly_revenue;
        $this->update([
            'monthly_revenue' => $amount,
            'revenue_growth' => $oldRevenue > 0 ? (($amount - $oldRevenue) / $oldRevenue) * 100 : 0,
            'last_revenue_update' => now()
        ]);
    }

    public function incrementBookings()
    {
        $this->increment('total_bookings');
    }

    public function updateApiUptime($uptime)
    {
        $this->update([
            'api_uptime' => $uptime,
            'last_api_call' => now()
        ]);
    }

    public function isContractExpiring($days = 30)
    {
        return $this->contract_end_date &&
               $this->contract_end_date->diffInDays() <= $days &&
               !$this->contract_end_date->isPast();
    }

    public function isContractExpired()
    {
        return $this->contract_end_date && $this->contract_end_date->isPast();
    }

    public function getCommissionAmount($bookingAmount)
    {
        return ($bookingAmount * $this->commission_rate) / 100;
    }

    // Static methods
    public static function getActivePartnersCount()
    {
        return self::active()->count();
    }

    public static function getTotalMonthlyRevenue()
    {
        return self::active()->sum('monthly_revenue');
    }

    public static function getAverageCommission()
    {
        return self::active()->avg('commission_rate');
    }
}
