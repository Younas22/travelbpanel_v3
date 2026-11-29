<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Umrah extends Model
{
    use HasFactory;

    protected $table = 'umrah';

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
        'night_in_mekkah',
        'night_in_madina',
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
    ];

    protected $casts = [
        'checkin_date' => 'date',
        'checkout_date' => 'date',
        'inclusions' => 'array',
        'exclusions' => 'array',
        'translations' => 'array',
    ];

    /** Tags allowed in the rich-text Description / Policy shown on the website. */
    public const RICH_TAGS = '<p><br><strong><b><em><i><u><a><ul><ol><li><h2><h3><h4><blockquote><table><thead><tbody><tr><th><td><figure>';

    /**
     * Description ("desc") or "policy" in the visitor's language, falling back to the
     * default-language columns. Returns sanitised HTML.
     */
    public function translated(string $field, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $value  = $this->translations[$locale][$field] ?? null;
        if (blank(strip_tags((string) $value))) {
            $value = $this->{$field};
        }
        return self::cleanHtml((string) $value);
    }

    public static function cleanHtml(string $html): string
    {
        $html = strip_tags($html, self::RICH_TAGS);
        // drop inline event handlers / javascript: links
        $html = preg_replace('/\s+on\w+\s*=\s*(".*?"|\'.*?\'|[^\s>]+)/i', '', $html);
        return preg_replace('/(href\s*=\s*["\']?)\s*javascript:/i', '$1#', $html);
    }

    /** Plain text with line breaks kept (old packages were saved as plain text). */
    public function translatedHtml(string $field): string
    {
        $html = $this->translated($field);
        return $html === strip_tags($html) ? nl2br(e($html)) : $html;
    }

    public function images()
    {
        return $this->hasMany(UmrahImage::class)->orderBy('id');
    }

    /** `loaction` stores a locations.id (older rows may hold plain text). */
    public function location()
    {
        return $this->belongsTo(Location::class, 'loaction', 'id');
    }

    public function getLocationNameAttribute(): string
    {
        if (is_numeric($this->loaction) && $loc = \App\Models\Location::find($this->loaction)) {
            return $loc->city . ', ' . $loc->country;
        }
        return (string) $this->loaction;
    }

    public function packageType()
    {
        return $this->belongsTo(UmrahPackageType::class, 'packege_type', 'packege_type');
    }
}
