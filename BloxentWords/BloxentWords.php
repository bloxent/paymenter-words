<?php

namespace Paymenter\Extensions\Others\BloxentWords;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Extension;
use App\Helpers\ExtensionHelper;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;

#[ExtensionMeta(
    name: 'Words',
    description: 'Every word of your shop in your own way, in every language. Fills what Paymenter leaves in English, and brings Russian.',
    version: '1.0.0',
    author: 'Bloxent by Zrzur',
    url: 'https://github.com/bloxent/paymenter-words',
    icon: 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAxMjggMTI4IiBmaWxsPSJub25lIj48bWFzayBpZD0iZyI+PHJlY3Qgd2lkdGg9IjEyOCIgaGVpZ2h0PSIxMjgiIGZpbGw9IiNmZmYiLz48cmVjdCB4PSI0MSIgeT0iNDciIHdpZHRoPSI5MCIgaGVpZ2h0PSI2NiIgcng9IjIyIiBmaWxsPSIjMDAwIi8+PC9tYXNrPjxnIG1hc2s9InVybCgjZykiPjxyZWN0IHg9IjgiIHk9IjEyIiB3aWR0aD0iNzQiIGhlaWdodD0iNjIiIHJ4PSIxNiIgZmlsbD0iI0YyQUI2MiIvPjxwYXRoIGQ9Ik0yMiA3MFY4OEw0MCA3MloiIGZpbGw9IiNGMkFCNjIiIHN0cm9rZT0iI0YyQUI2MiIgc3Ryb2tlLXdpZHRoPSI0IiBzdHJva2UtbGluZWpvaW49InJvdW5kIi8+PHBhdGggZD0iTTMwIDU4TDQzIDI2TDUyIDQ2TTM1IDQ3SDQ5IiBzdHJva2U9IiNGRkYxRTAiIHN0cm9rZS13aWR0aD0iNyIgc3Ryb2tlLWxpbmVjYXA9InJvdW5kIiBzdHJva2UtbGluZWpvaW49InJvdW5kIiBmaWxsPSJub25lIi8+PC9nPjxyZWN0IHg9IjQ4IiB5PSI1NCIgd2lkdGg9IjcyIiBoZWlnaHQ9IjU0IiByeD0iMTYiIGZpbGw9IiM4RTg3RTAiLz48cGF0aCBkPSJNMTA2IDEwNFYxMjBMODggMTA2WiIgZmlsbD0iIzhFODdFMCIgc3Ryb2tlPSIjOEU4N0UwIiBzdHJva2Utd2lkdGg9IjQiIHN0cm9rZS1saW5lam9pbj0icm91bmQiLz48cGF0aCBkPSJNOTEgNjdDODEgNjIgNzMgNjkgNzcgNzZDODAgODAgODcgNzkgOTMgNzdDNzkgNzggNzIgODUgNzUgOTNDNzggMTAwIDkwIDEwMCA5NyA5NiIgc3Ryb2tlPSIjRUFFNkZDIiBzdHJva2Utd2lkdGg9IjciIHN0cm9rZS1saW5lY2FwPSJyb3VuZCIgc3Ryb2tlLWxpbmVqb2luPSJyb3VuZCIgZmlsbD0ibm9uZSIvPjwvc3ZnPg==',
)]
class BloxentWords extends Extension
{
    private const string PATH = 'extensions/Others/BloxentWords/database/migrations';

    public function getConfig($values = []): array
    {
        return [
            ['name' => 'russian', 'type' => 'checkbox', 'label' => 'Offer Russian', 'default' => true, 'required' => false, 'description' => 'Paymenter has no Russian of its own. This adds it to the languages your customers can choose.'],
            ['name' => 'simple', 'type' => 'checkbox', 'label' => 'Chinese in simplified signs', 'default' => true, 'required' => false, 'description' => 'Paymenter writes Chinese in traditional signs. Turn this off to keep them.'],
        ];
    }

    public function boot(): void
    {
        Event::listen('permissions', fn (): array => ['admin.bxwords.update' => 'Change the words of the shop']);
        Loader::put($this->yes('simple'));
        View::composer('layouts.app', function ($view): void {
            $title = $view->getData()['title'] ?? null;
            if (is_string($title) && isset(self::TITLES[$title])) {
                $view->with('title', __(self::TITLES[$title]));
            }
        });
        if ($this->yes('russian')) {
            self::offer('ru', 'Русский');
        }
    }

    /** Titles in the tab of the browser that Paymenter wrote into its code in English. */
    private const array TITLES = ['Services' => 'services.services', 'Upgrade Service' => 'services.upgrade_service', 'Add Credits' => 'account.add_credit', 'Payment Methods' => 'account.payment_methods', 'Account' => 'account.account', 'Security' => 'account.security', 'Notifications' => 'navigation.notifications', 'Home' => 'navigation.home', 'Tickets' => 'ticket.tickets', 'Create Ticket' => 'ticket.create_ticket'];

    private function yes(string $name): bool
    {
        $value = $this->config($name);

        return $value === null || filter_var($value, FILTER_VALIDATE_BOOL);
    }

    /** One more language in the list of the shop, for this request only: nothing in the settings changes. */
    public static function offer(string $locale, string $name): void
    {
        config(['app.available_locales.'.$locale => $name]);
        $all = config('settings.allowed_languages');
        if (! is_array($all) || in_array($locale, $all, true)) {
            return;
        }
        $settings = config('settings');
        if ($settings instanceof Collection) {
            $settings->put('allowed_languages', [...$all, $locale]);
        } else {
            config(['settings.allowed_languages' => [...$all, $locale]]);
        }
    }

    public function installed(): void
    {
        ExtensionHelper::runMigrations(self::PATH);
        // Paymenter offers a language as the first one of the shop when it has a folder.
        if (! is_dir(lang_path('ru'))) {
            @mkdir(lang_path('ru'));
        }
    }

    public function upgraded($old = null): void
    {
        $this->installed();
    }

    public function uninstalled(): void
    {
        ExtensionHelper::rollbackMigrations(self::PATH);
        // Only goes when it is empty.
        if (is_dir(lang_path('ru'))) {
            @rmdir(lang_path('ru'));
        }
    }
}
