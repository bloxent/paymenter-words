<?php

namespace Paymenter\Extensions\Others\BloxentWords;

use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/** Every word there is, in one language: Paymenter's and those of the extensions. */
class Book
{
    private const array NAMES = ['account' => 'Account', 'admin' => 'Admin area', 'auth' => 'Sign in', 'common' => 'Everywhere', 'dashboard' => 'Dashboard', 'errors' => 'Error pages', 'general' => 'Forms and footer', 'invoices' => 'Invoices', 'navigation' => 'Menu', 'pagination' => 'Page numbers', 'passwords' => 'Lost password', 'product' => 'Products and cart', 'services' => 'Services', 'ticket' => 'Tickets', 'validation' => 'Wrong input'];

    private static function loader(): Loader
    {
        return app('translator')->getLoader();
    }

    /** @return array<string, string> the group and what people call it */
    public static function groups(): array
    {
        $all = [];
        foreach (glob(lang_path('en/*.php')) ?: [] as $file) {
            $name = basename($file, '.php');
            $all[$name] = self::NAMES[$name] ?? Str::headline($name);
        }
        $home = str_replace('\\', '/', base_path('extensions')).'/';
        foreach (self::loader()->namespaces() as $space => $path) {
            $path = str_replace('\\', '/', $path);
            if (! str_starts_with($path, $home)) {
                continue;
            }
            $files = glob($path.'/en/*.php') ?: [];
            foreach ($files as $file) {
                $title = Str::headline(preg_replace('/^Bloxent/', '', basename(dirname($path))));
                $all[$space.'::'.basename($file, '.php')] = $title.(count($files) > 1 ? ', '.Str::headline(basename($file, '.php')) : '');
            }
        }

        return $all;
    }

    /** @return array<string, array{__key: string, group: string, name: string, part: string, english: string, before: string, text: string, own: bool, lacks: bool}> */
    public static function lines(string $locale, ?string $only = null): array
    {
        $lines = [];
        foreach (self::groups() as $group => $part) {
            if ($only !== null && $only !== $group) {
                continue;
            }
            [$space, $file] = str_contains($group, '::') ? explode('::', $group, 2) : [null, $group];
            $english = Arr::dot(self::loader()->base('en', $file, $space));
            $now = Arr::dot(self::loader()->base($locale, $file, $space));
            $own = Own::words()[$locale][$group] ?? [];
            foreach ($english as $name => $text) {
                if (! is_string($text) || trim($text) === '') {
                    continue;
                }
                $before = is_string($now[$name] ?? null) && $now[$name] !== '' ? $now[$name] : $text;
                $key = $group.'.'.$name;
                $lines[$key] = ['__key' => $key, 'group' => $group, 'name' => (string) $name, 'part' => $part, 'english' => $text, 'before' => $before, 'text' => $own[$name] ?? $before, 'own' => isset($own[$name]), 'lacks' => $locale !== 'en' && ! isset($own[$name]) && $before === $text && preg_match('/\p{L}{3}/u', preg_replace('/:[a-z_]+/i', '', $text)) === 1];
            }
        }

        return $lines;
    }

    /** What is wrong with a new word, or null. */
    public static function wrong(array $line, string $text): ?string
    {
        if ($more = array_diff(Loader::places($text), Loader::places($line['english']))) {
            return 'The shop has nothing to put in for :'.implode(', :', $more).'.';
        }
        if ($less = array_diff(Loader::places($line['english']), Loader::places($text))) {
            return 'Keep :'.implode(', :', $less).'. The shop writes the real value there.';
        }
        if (str_contains($line['before'], '|') !== str_contains($text, '|')) {
            return str_contains($text, '|') ? 'The sign | is not possible here.' : 'Keep the sign | between one and several, as in "day|days".';
        }
        if (preg_match('/<[a-z!\/]/i', $text) && ! preg_match('/<[a-z!\/]/i', $line['english'])) {
            return 'Only words, no HTML.';
        }

        return null;
    }

    /** The owner's word. Nothing, or the word that was there before, takes the own one away. */
    public static function write(string $locale, array $line, ?string $text): void
    {
        $text = trim((string) $text);
        $which = ['locale' => $locale, 'group' => $line['group'], 'name' => $line['name']];
        if ($text === '' || $text === $line['before']) {
            Own::where($which)->get()->each->delete();

            return;
        }
        Own::updateOrCreate($which, ['text' => $text]);
    }
}
