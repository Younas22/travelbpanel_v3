<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Tour extends Model
{
    use HasFactory;

    protected $table = 'tours';

    protected $fillable = [
        'agent_id',
        'added_by',
        'name',
        'packege_type',
        'currceny',
        'price',
        'duration',
        'loaction',
        'leaving_from',
        'going_to',
        'checkin_date',
        'checkout_date',
        'days',
        'nights',
        'class',
        'desc',
        'inclusions',
        'exclusions',
        'policy',
        'featured',
        'status',
        'stars',
        'rating',
        'adults',
        'childs',
        'infants',
        'approval_status',
        'translations',
        'availability_type',
        'availability_start_date',
        'availability_end_date',
        'available_days',
        'departure_time',
        'daily_capacity',
        'min_participants',
    ];

    protected $casts = [
        'checkin_date' => 'date',
        'checkout_date' => 'date',
        'inclusions' => 'array',
        'exclusions' => 'array',
        'translations' => 'array',
        'availability_start_date' => 'date',
        'availability_end_date' => 'date',
        'available_days' => 'array',
        'departure_time' => 'array',
    ];

    public const WEEKDAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    /** Open Date (daily available) tour: the customer picks the travel date. */
    public function isOpenDate(): bool
    {
        return $this->availability_type === 'open';
    }

    /** ISO weekdays (1 = Mon … 7 = Sun) the tour runs; none saved = every day. */
    public function weekdays(): array
    {
        $days = array_values(array_unique(array_map('intval', (array) $this->available_days)));
        return $days ?: array_keys(self::WEEKDAYS);
    }

    /** Departure times (HH:MM) the admin set, empty when none. */
    public function departureTimes(): array
    {
        return array_values(array_filter((array) $this->departure_time));
    }

    /** First date a customer can book: tomorrow, or the period start if later. */
    public function firstBookableDate(): \Carbon\Carbon
    {
        $first = now()->startOfDay()->addDay();
        $start = $this->availability_start_date;
        return $start && $start->gt($first) ? $start->copy()->startOfDay() : $first;
    }

    /** Travellers already booked (not cancelled) on one date. */
    public function bookedOn(string $date): int
    {
        return (int) \DB::table('tours_booking')
            ->where('tour_id', $this->id)->whereDate('departure_date', $date)
            ->where('booking_status_flag', '!=', 'cancelled')
            ->sum(\DB::raw('booking_adult_count + booking_child_count'));
    }

    /** Seats left on a date, null when capacity isn't managed. */
    public function remainingOn(string $date): ?int
    {
        return $this->daily_capacity ? max(0, $this->daily_capacity - $this->bookedOn($date)) : null;
    }

    /** Booked travellers per date (Y-m-d => count) from today on, for the calendar. */
    public function bookedPerDate(): array
    {
        return \DB::table('tours_booking')
            ->where('tour_id', $this->id)->where('departure_date', '>=', now()->toDateString())
            ->where('booking_status_flag', '!=', 'cancelled')
            ->groupBy('departure_date')
            ->selectRaw('departure_date d, SUM(booking_adult_count + booking_child_count) n')
            ->pluck('n', 'd')->map(fn ($n) => (int) $n)->all();
    }

    /**
     * Why an Open Date tour can't be booked on $date for $pax travellers at
     * $time, or null when it can. Fixed Date tours are never checked here.
     */
    public function openDateError(?string $date, int $pax = 1, ?string $time = null): ?string
    {
        if (!$this->isOpenDate()) return null;
        try {
            $day = \Carbon\Carbon::createFromFormat('Y-m-d', (string) $date)->startOfDay();
        } catch (\Throwable $e) {
            return 'Please select a valid travel date.';
        }
        if ($day->format('Y-m-d') !== $date) return 'Please select a valid travel date.';
        if ($day->lt($this->firstBookableDate())) return 'This date is no longer available. Please select a later date.';
        if ($this->availability_end_date && $day->gt($this->availability_end_date)) return 'This tour is only available until ' . $this->availability_end_date->format('d M Y') . '.';
        if (!in_array($day->isoWeekday(), $this->weekdays(), true)) return 'This tour does not operate on ' . $day->format('l') . 's.';
        $times = $this->departureTimes();
        if ($times && !in_array($time, $times, true)) return 'Please select a departure time.';
        if ($this->min_participants && $pax < $this->min_participants) return 'This tour needs at least ' . $this->min_participants . ' participants.';
        $left = $this->remainingOn($day->toDateString());
        if ($left !== null && $pax > $left) {
            return $left > 0 ? "Only {$left} seat(s) left on " . $day->format('d M Y') . '.' : 'This tour is fully booked on ' . $day->format('d M Y') . '.';
        }
        return null;
    }

    /**
     * First date between $from and $to (Y-m-d, inclusive) an Open Date tour can
     * be booked for $pax travellers, or null. Looks at most a year ahead.
     */
    public function nextOpenDate(string $from, ?string $to = null, int $pax = 1): ?string
    {
        $day = \Carbon\Carbon::parse($from)->startOfDay()->max($this->firstBookableDate());
        $last = \Carbon\Carbon::parse($to ?: $from)->startOfDay()->min($day->copy()->addYear());
        $time = $this->departureTimes()[0] ?? null;
        for (; $day->lte($last); $day->addDay()) {
            if (!$this->openDateError($day->toDateString(), $pax, $time)) return $day->toDateString();
        }
        return null;
    }

    /** Return date of an Open Date booking that starts on $date. */
    public function openReturnDate(string $date): string
    {
        $extra = (int) $this->nights ?: max(0, (int) $this->days - 1);
        return \Carbon\Carbon::parse($date)->addDays($extra)->toDateString();
    }

    /** Description ("desc") or "policy" in the visitor's language, else the default columns. Sanitised HTML. */
    public function translated(string $field, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $value  = $this->translations[$locale][$field] ?? null;
        if (blank(strip_tags((string) $value))) {
            $value = $this->{$field};
        }
        return Umrah::cleanHtml((string) $value);
    }

    /** Plain text with line breaks kept (older tours were saved as plain text). */
    public function translatedHtml(string $field): string
    {
        $html = $this->translated($field);
        return $html === strip_tags($html) ? nl2br(e($html)) : $html;
    }

    public function images()
    {
        return $this->hasMany(TourImage::class);
    }

    public function packageType()
    {
        return $this->belongsTo(TourPackageType::class, 'packege_type', 'packege_type');
    }

    public function location()
    {
        return $this->belongsTo(Location::class, 'loaction', 'id');
    }

    public function getLocationNameAttribute()
    {
        if ($this->loaction) {
            $location = \DB::table('locations')->find($this->loaction);
            return $location ? $location->city . ', ' . $location->country : 'Unknown Location';
        }
        return 'Unknown Location';
    }

    public function getHighlightsAttribute()
    {
        if ($this->inclusions && is_array($this->inclusions)) {
            $allInclusions = \DB::table('tour_inclusions')->pluck('name', 'id')->toArray();
            return collect($this->inclusions)->map(function ($id) use ($allInclusions) {
                return $allInclusions[$id] ?? null;
            })->filter()->values()->toArray();
        }
        return [];
    }
}
