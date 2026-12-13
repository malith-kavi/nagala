<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    public const CACHE_KEY = 'site_settings';

    public const DEFAULTS = [
        'site_name' => 'Nagala Eco Cottage',
        'tagline' => 'A Peaceful Getaway in Nature\'s Embrace',
        'phone' => '+94 77 123 4567',
        'whatsapp' => '94771234567',
        'email' => 'info@nagalaecocottage.lk',
        'address' => 'Nagala, Sri Lanka',
        'map_embed_url' => 'https://www.google.com/maps?q=Yapahuwa,Sri+Lanka&output=embed',
        'map_url' => 'https://maps.app.goo.gl/HRgS4ws1QYaRLMxr9',
        'facebook_url' => '',
        'instagram_url' => '',
        'youtube_url' => '',
        'video_url' => '',
        'hero_image' => '',
        'hero_image_dark' => '',
        'banner_image' => '',
        'check_in_time' => '2:00 PM',
        'check_out_time' => '12:00 PM',
        // Printed bills and invoices.
        'service_charge_percent' => '10',
        'bill_phones' => '074 064 7191 | 076 747 4166',
        'bill_bank_details' => "4630561\nHMRS Indrajith\nBank Of Ceylon\nPolpithigama Branch",
    ];

    /** Image settings stored as uploaded paths. */
    public const IMAGE_KEYS = ['hero_image', 'hero_image_dark', 'banner_image'];

    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    public static function allValues(): array
    {
        // Only the stored values are cached, so a default added in a later release shows up
        // without clearing the cache.
        $stored = Cache::rememberForever(self::CACHE_KEY.':stored', function () {
            return array_filter(static::query()->pluck('value', 'key')->all(), fn ($v) => $v !== null);
        });

        return array_merge(self::DEFAULTS, $stored);
    }

    /** Service charge for new bills, as a whole percentage. */
    public static function serviceChargeRate(): int
    {
        return max(0, min(100, (int) static::get('service_charge_percent', 0)));
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return static::allValues()[$key] ?? $default;
    }

    public static function put(array $values): void
    {
        foreach ($values as $key => $value) {
            static::updateOrCreate(['key' => $key], ['value' => $value]);
        }

        Cache::forget(self::CACHE_KEY.':stored');
    }

    /** Settings for the frontend, with image paths resolved to URLs. */
    public static function forFrontend(): array
    {
        $values = static::allValues();

        foreach (self::IMAGE_KEYS as $key) {
            $values[$key.'_url'] = Cottage::publicUrl($values[$key] ?: null);
        }

        return $values;
    }
}
