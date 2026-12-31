<?php

namespace Paymenter\Extensions\Others\BloxentWords;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** A word the owner wrote. */
class Own extends Model
{
    private const string KEPT = 'bxwords.own';

    protected $table = 'ext_bxwords_own';

    protected $guarded = [];

    protected static function booted(): void
    {
        static::saved(fn () => self::forget());
        static::deleted(fn () => self::forget());
    }

    public static function forget(): void
    {
        Cache::forget(self::KEPT);
        app()->forgetInstance(self::KEPT);
        app('translator')->setLoaded([]);
    }

    /** Language, group, key. Asked once for each request. */
    public static function words(): array
    {
        if (! app()->bound(self::KEPT)) {
            try {
                $all = Cache::rememberForever(self::KEPT, function (): array {
                    $all = [];
                    foreach (static::query()->get() as $one) {
                        $all[$one->locale][$one->group][$one->name] = $one->text;
                    }

                    return $all;
                });
            } catch (Throwable) {
                // No table yet, or no database: the shop still speaks.
                $all = [];
            }
            app()->instance(self::KEPT, $all);
        }

        return app(self::KEPT);
    }
}
