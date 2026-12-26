<?php

namespace App\Models;

use App\Support\Locales;
use App\Support\ObjectStorage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class Image extends Model
{
    protected $fillable = [
        'uuid',
        'short_id',
        'author_id',
        'r2_key',
        'og_image_key',
        'original_filename',
        'mime_type',
        'width',
        'height',
        'headline_en_US',
        'headline_es_MX',
        'headline_pt_BR',
        'headline_fr_FR',
        'headline_h_CN',
        'headline_hi_IN',
        'headline_ar_SA',
        'description_en_US',
        'description_es_MX',
        'description_pt_BR',
        'description_fr_FR',
        'description_h_CN',
        'description_hi_IN',
        'description_ar_SA',
    ];

    protected static function booted(): void
    {
        static::creating(function (Image $image) {
            if (empty($image->uuid)) {
                $image->uuid = (string) Str::uuid();
            }

            if (empty($image->short_id)) {
                $image->short_id = \App\Support\ShortId::unique();
            }
        });

        // Invalidate web-standards caches whenever a post changes
        static::created(function (Image $image) {
            Cache::forget('web_standards.llms_txt');
            Cache::forget('web_standards.llms_full_txt');
            Cache::forget('web_standards.sitemap_xml');
        });

        static::updated(function (Image $image) {
            Cache::forget('web_standards.llms_txt');
            Cache::forget('web_standards.llms_full_txt');
            Cache::forget('web_standards.sitemap_xml');
        });

        static::deleted(function (Image $image) {
            Cache::forget('web_standards.llms_txt');
            Cache::forget('web_standards.llms_full_txt');
            Cache::forget('web_standards.sitemap_xml');
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class);
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }

    public function sources(): HasMany
    {
        return $this->hasMany(Source::class)->orderBy('position');
    }

    /**
     * Get the headline for the given locale with fallback.
     */
    public function getHeadline(string $locale): ?string
    {
        return $this->getLocalizedField('headline', $locale);
    }

    /**
     * Get the description for the given locale with fallback.
     */
    public function getDescription(string $locale): ?string
    {
        return $this->getLocalizedField('description', $locale);
    }

    /**
     * Raw headline stored for exactly this locale (no fallback).
     */
    public function getRawHeadline(string $locale): ?string
    {
        $value = $this->getAttribute(Locales::headlineColumn($locale));
        return ($value !== null && trim((string) $value) !== '') ? (string) $value : null;
    }

    /**
     * Raw description stored for exactly this locale (no fallback).
     */
    public function getRawDescription(string $locale): ?string
    {
        $value = $this->getAttribute(Locales::descriptionColumn($locale));
        return ($value !== null && trim((string) $value) !== '') ? (string) $value : null;
    }

    /**
     * True when the post has content in the requested locale without falling back.
     */
    public function hasTranslation(string $locale): bool
    {
        return $this->getRawHeadline($locale) !== null || $this->getRawDescription($locale) !== null;
    }

    /**
     * Get a localized field using a fallback chain:
     * requested locale → default locale → any other available locale.
     */
    protected function getLocalizedField(string $field, string $locale): ?string
    {
        $canonical = Locales::normalize($locale);

        $fallbackChain = [];
        if ($canonical !== null) {
            $fallbackChain[] = $canonical;
        }

        foreach ([Locales::defaultForRequest(), Locales::default()] as $default) {
            if (! in_array($default, $fallbackChain, true)) {
                $fallbackChain[] = $default;
            }
        }

        foreach (Locales::codes() as $code) {
            if (! in_array($code, $fallbackChain, true)) {
                $fallbackChain[] = $code;
            }
        }

        foreach ($fallbackChain as $loc) {
            $col = $field . '_' . Locales::columnSuffix($loc);
            $val = $this->getAttribute($col);
            if (! empty($val)) {
                return $val;
            }
        }

        return null;
    }

    public function getPublicUrlAttribute(): string
    {
        return ObjectStorage::url($this->r2_key) ?? '';
    }

    /**
     * Public URL for the generated OpenGraph/feed thumbnail.
     *
     * Falls back to the original full-size image when no thumbnail exists.
     */
    public function getOgImageUrlAttribute(): string
    {
        if (! empty($this->og_image_key)) {
            return ObjectStorage::url($this->og_image_key) ?? '';
        }

        return $this->public_url;
    }
}
