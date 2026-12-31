<?php

namespace Paymenter\Extensions\Others\BloxentWords;

use Closure;
use Illuminate\Contracts\Translation\Loader as Contract;
use Illuminate\Support\Arr;
use Illuminate\Translation\Translator;

/** Stands in front of the files with the words: Paymenter's first, then what is missing there, then the owner's own. */
class Loader implements Contract
{
    /** One word of Arabic has more forms than Paymenter gives it. */
    private const array ARABIC = [
        'يوم|أيام' => 'يوم|يوم|يوم|أيام|يوماً|يوم',
        'أسبوع|أسابيع' => 'أسبوع|أسبوع|أسبوع|أسابيع|أسبوعاً|أسبوع',
        'شهر|شهور' => 'شهر|شهر|شهر|أشهر|شهراً|شهر',
        'سنة|سنوات' => 'سنة|سنة|سنة|سنوات|سنة|سنة',
    ];

    private array $packs = [];

    private array $english = [];

    public function __construct(private readonly Contract $inner, public bool $simple) {}

    /** The translator keeps the loader it was born with, so it is exchanged there. */
    public static function put(bool $simple): self
    {
        $translator = app('translator');
        $now = $translator->getLoader();
        $new = new self($now instanceof self ? $now->inner : $now, $simple);
        Closure::bind(function () use ($new): void {
            $this->loader = $new;
            $this->loaded = [];
        }, $translator, Translator::class)();

        return $new;
    }

    public function load($locale, $group, $namespace = null): array
    {
        $lines = $this->base($locale, $group, $namespace);
        if ($group === '*') {
            return $lines;
        }
        foreach (Own::words()[$locale][self::name($group, $namespace)] ?? [] as $key => $text) {
            Arr::set($lines, $key, $text);
        }

        return $lines;
    }

    /** The words without the owner's own. */
    public function base(string $locale, string $group, ?string $namespace = null): array
    {
        $lines = $this->inner->load($locale, $group, $namespace);
        if ($namespace !== null && $namespace !== '*') {
            return $lines;
        }

        return $group === '*' ? $lines + $this->counts($locale) : $this->fill($lines, $locale, $group);
    }

    public static function name(string $group, ?string $namespace): string
    {
        return ($namespace === null || $namespace === '*' ? '' : $namespace.'::').$group;
    }

    private function fill(array $lines, string $locale, string $group): array
    {
        $simple = $locale === 'zh' && $this->simple;
        $pack = $this->pack($simple ? 'zh-simple' : $locale)[$group] ?? [];
        if (! $pack) {
            return $lines;
        }
        $english = $this->english[$group] ??= $this->inner->load('en', $group);
        foreach ($pack as $key => $text) {
            $was = Arr::get($english, $key);
            if (! is_string($was)) {
                continue;
            }
            $now = Arr::get($lines, $key);
            // A later Paymenter may bring the word itself: then its own stays.
            if ($simple || ! is_string($now) || trim($now) === '' || $now === $was || self::places($now) !== self::places($was)) {
                Arr::set($lines, $key, $text);
            }
        }

        return $lines;
    }

    private function pack(string $name): array
    {
        if (! isset($this->packs[$name])) {
            $this->packs[$name] = [];
            $file = __DIR__.'/words/'.$name.'.php';
            foreach (preg_match('/^[a-z-]+$/i', $name) && is_file($file) ? require $file : [] as $key => $text) {
                [$group, $rest] = explode('.', $key, 2);
                $this->packs[$name][$group][$rest] = $text;
            }
        }

        return $this->packs[$name];
    }

    /** Laravel counts in English when it is handed the forms themselves. A line of their own makes it count in the right language. */
    private function counts(string $locale): array
    {
        if ($locale !== 'ru' && $locale !== 'ar') {
            return [];
        }
        $lines = [];
        foreach ((array) Arr::get($this->load($locale, 'services'), 'billing_cycles', []) as $forms) {
            if (! is_string($forms)) {
                continue;
            }
            $all = $locale === 'ar' ? self::ARABIC[$forms] ?? null : (substr_count($forms, '|') === 2 ? $forms : null);
            if ($all) {
                $lines[$forms] = '{-1}'.$all;
            }
        }

        return $lines;
    }

    /** What the shop puts in later: ":name" and the like. */
    public static function places(string $text): array
    {
        preg_match_all('/:([a-z_]+)/i', $text, $found);
        $all = array_unique(array_map('strtolower', $found[1]));
        sort($all);

        return $all;
    }

    public function addNamespace($namespace, $hint): void
    {
        $this->inner->addNamespace($namespace, $hint);
    }

    public function addJsonPath($path): void
    {
        $this->inner->addJsonPath($path);
    }

    public function namespaces(): array
    {
        return $this->inner->namespaces();
    }

    public function __call(string $name, array $with): mixed
    {
        return $this->inner->{$name}(...$with);
    }
}
