<?php

namespace App\Models;

use App\Support\Locales;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Category extends Model
{
    protected $fillable = [
        'handle',
        'name_en_US', 'name_es_MX', 'name_pt_BR',
        'name_fr_FR', 'name_h_CN', 'name_hi_IN', 'name_ar_SA',
    ];

    public function images(): BelongsToMany
    {
        return $this->belongsToMany(Image::class);
    }

    /**
     * Get the display name for the given locale, falling back through the
     * default locale and then every supported locale before using the handle.
     */
    public function getName(string $locale): ?string
    {
        $fallbackChain = [];

        $canonical = Locales::normalize($locale);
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
            $col = Locales::categoryNameColumn($loc);
            $val = $this->getAttribute($col);
            if (! empty($val)) {
                return $val;
            }
        }

        return $this->handle;
    }
}
