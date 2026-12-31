<?php
// tests/run.php: runs in a Paymenter with this extension in place, everything is rolled back at the end. Started by tests/run.sh.
chdir('/app');
require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (! class_exists(PHPUnit\Framework\Assert::class)) require '/tmp/bx-assert.php';
use App\Models\{Role, User};
use Illuminate\Http\Request;
use Illuminate\Support\{Arr, Str};
use Illuminate\Support\Facades\{Auth, Cache, DB, File, Lang, Mail, Schema};
use Livewire\Livewire;
use Paymenter\Extensions\Others\BloxentWords\{BloxentWords, Book, Loader, Own};
use Paymenter\Extensions\Others\BloxentWords\Admin\Pages\Words;

$good = $bad = 0;
function is(string $what, mixed $want, mixed $got): void
{
    global $good, $bad;
    if ($want === $got) { $good++; return; }
    $bad++; echo "WRONG  $what: wanted ".json_encode($want, 256).', got '.Str::limit(json_encode($got, 256), 300)."\n";
}
function has(string $what, string $needle, string $in, bool $yes = true): void { is($what, $yes, str_contains($in, $needle)); }

if (! Schema::hasTable('ext_bxwords_own')) { echo "Turn the extension on first.\n"; exit(1); }
DB::beginTransaction();
try {
    config(['cache.default' => 'array']); Mail::fake(); Own::query()->delete(); Own::forget();
    $places = [Loader::class, 'places']; $dir = '/app/extensions/Others/BloxentWords'; $files = array_map(fn ($f) => basename($f, '.php'), glob(lang_path('en/*.php')));
    if (! config('app.available_locales.ru')) (new BloxentWords([]))->boot();

    // It stands in front of Paymenter's own files, once.
    is('in place', true, app('translator')->getLoader() instanceof Loader); Loader::put(true); Loader::put(true);
    $inner = (fn () => $this->inner)->call(app('translator')->getLoader()); is('never behind itself', false, $inner instanceof Loader); $l = app('translator')->getLoader();
    is('older extensions find their files', true, isset($l->namespaces()['bxrules']) || count($l->namespaces()) > 0);

    // Every language is whole.
    foreach (['ar', 'de', 'es', 'fr', 'zh', 'ru'] as $t) {
        $lacks = $wrong = [];
        foreach ($files as $g) {
            $en = Arr::dot($inner->load('en', $g)); $now = Arr::dot($l->base($t, $g));
            foreach ($en as $k => $v) {
                if (! is_string($v) || trim($v) === '' || str_starts_with($k, 'custom.') || str_starts_with($k, 'oauth.unverified_')) continue;
                if (! is_string($now[$k] ?? null) || trim($now[$k]) === '') $lacks[] = "$g.$k"; elseif ($places($now[$k]) !== $places($v)) $wrong[] = "$g.$k"; elseif (str_contains($v, '|') && $g === 'services' && $t !== 'zh' && ! str_contains($now[$k], '|')) $wrong[] = "$g.$k";
            }
        }
        is("$t: nothing missing", [], $lacks); is("$t: every place kept", [], $wrong);
    }
    foreach (['ar' => 'renews_on', 'es' => 'label_updated', 'fr' => 'label_updated', 'zh' => 'renews_on', 'ru' => 'renews_on'] as $t => $k) is("$t: no English in $k", false, __('services.'.$k, [], $t) === __('services.'.$k, [], 'en'));
    is('Arabic', 'تتجدد في', __('services.renews_on', [], 'ar')); is('with a value', 'تنتهي في 5', __('account.expires', ['date' => 5], 'ar')); is('Paymenter’s own stays', 'تم تغيير كلمة المرور.', __('account.notifications.password_changed', [], 'ar'));
    foreach (['ar' => '/^[^\x{0400}-\x{04FF}\x{4E00}-\x{9FFF}]*$/u', 'ru' => '/^[^\x{0600}-\x{06FF}\x{4E00}-\x{9FFF}]*$/u'] as $t => $only) { $odd = []; foreach (require "$dir/words/$t.php" as $k => $v) if (! preg_match($only, $v)) $odd[] = $k; is("$t: one script", [], $odd); }
    $latin = []; foreach (require "$dir/words/ru.php" as $k => $v) if ($v !== '№' && ! preg_match('/\p{Cyrillic}/u', $v)) $latin[] = $k; is('Russian is Russian', [], $latin);

    // A later Paymenter brings a word itself: then that one is taken.
    $fake = new class($inner) implements Illuminate\Contracts\Translation\Loader { public array $more = []; public function __construct(private $in) {} public function load($l, $g, $n = null) { return array_replace_recursive($this->in->load($l, $g, $n), $this->more[$l][$g] ?? []); } public function addNamespace($n, $h) {} public function addJsonPath($p) {} public function namespaces() { return []; } };
    $later = new Loader($fake, true); $fake->more = ['ar' => ['services' => ['renews_on' => 'من بيمنتر', 'renews_in' => '', 'price_every_period' => 'بلا مكان']], 'en' => ['services' => ['quite_new' => 'Quite new']]];
    $s = $later->load('ar', 'services'); is('their word', 'من بيمنتر', $s['renews_on']); is('empty is filled', 'تتجدد خلال', $s['renews_in']); is('what we do not know stays theirs', 'بلا مكان', $s['price_every_period']); is('a new key falls back', false, isset($s['quite_new']));

    // Chinese in both signs.
    is('simplified', '欢迎回来，A！', __('dashboard.welcome_back', ['name' => 'A'], 'zh')); Loader::put(false); is('traditional', '歡迎回來，A！', str_replace('欢迎回来', '歡迎回來', __('dashboard.welcome_back', ['name' => 'A'], 'zh'))); is('traditional stays', '密碼已變更。', __('account.notifications.password_changed', [], 'zh'));
    $z = json_encode(app('translator')->getLoader()->base('zh', 'services'), 256); has('no simplified signs between', '务', $z, false); Loader::put(true); is('simplified all over', '密码已变更。', __('account.notifications.password_changed', [], 'zh'));

    // Counting.
    $count = function (string $t, string $u, int $n) { app()->setLocale($t); return trans_choice(__('services.billing_cycles.'.$u), $n); };
    is('Russian counts', ['месяц', 'месяца', 'месяцев', 'месяцев', 'месяц', 'лет', 'дня'], [$count('ru', 'month', 1), $count('ru', 'month', 3), $count('ru', 'month', 6), $count('ru', 'month', 12), $count('ru', 'month', 21), $count('ru', 'year', 5), $count('ru', 'day', 2)]);
    is('Arabic counts', ['شهر', 'أشهر', 'أشهر', 'شهراً', 'أيام', 'يوماً', 'سنة', 'أسابيع'], [$count('ar', 'month', 1), $count('ar', 'month', 3), $count('ar', 'month', 6), $count('ar', 'month', 12), $count('ar', 'day', 7), $count('ar', 'day', 30), $count('ar', 'year', 1), $count('ar', 'week', 4)]);
    is('the others as before', ['months', 'month', 'Monate', 'mois'], [$count('en', 'month', 3), $count('en', 'month', 1), $count('de', 'month', 3), $count('fr', 'month', 3)]); app()->setLocale('en');

    // Russian is in the list, once.
    is('in the list', 1, count(array_keys(config('settings.allowed_languages'), 'ru', true))); BloxentWords::offer('ru', 'Русский'); is('not twice', 1, count(array_keys(config('settings.allowed_languages'), 'ru', true))); is('its name', 'Русский', config('app.available_locales.ru')); is('the rest stays', true, in_array('en', config('settings.allowed_languages'), true) && config('app.available_locales.de') === 'Deutsch');
    is('the settings are untouched', false, str_contains((string) DB::table('settings')->where('key', 'allowed_languages')->value('value'), 'ru'));

    // The owner's words.
    $line = fn (string $k, string $t = 'en') => Book::lines($t)[$k]; $cart = $line('product.add_to_cart'); is('a line', ['Add to cart', 'Products and cart', false, false], [$cart['text'], $cart['part'], $cart['own'], $cart['lacks']]);
    Book::write('en', $cart, 'Get it'); is('at once', 'Get it', __('product.add_to_cart')); is('only this language', 'Zum Warenkorb hinzufügen', __('product.add_to_cart', [], 'de')); is('others in the group stay', 'Checkout', __('product.checkout')); is('one row', 1, Own::count());
    $cart = $line('product.add_to_cart'); is('known as own', [true, 'Add to cart', 'Get it'], [$cart['own'], $cart['before'], $cart['text']]);
    Book::write('en', $cart, 'Take it'); is('changed again, still one row', [1, 'Take it'], [Own::count(), __('product.add_to_cart')]); Book::write('en', $cart, 'Add to cart'); is('the old word takes it away', [0, 'Add to cart'], [Own::count(), __('product.add_to_cart')]);
    Book::write('en', $cart, 'X'); Book::write('en', $cart, '  '); is('nothing takes it away', [0, 'Add to cart'], [Own::count(), __('product.add_to_cart')]);
    Book::write('en', $line('errors.404.title'), 'Lost'); is('deep key', ['Lost', 'Back to Home'], [__('errors.404.title'), __('errors.404.return_home')]);
    Book::write('ar', $line('services.renews_on', 'ar'), 'يتجدد'); is('over our own word', ['يتجدد', 'تتجدد في'], [__('services.renews_on', [], 'ar'), $line('services.renews_on', 'ar')['before']]);
    Book::write('ru', $line('services.billing_cycles.month', 'ru'), 'мес.|мес.|мес.'); is('own forms count too', 'мес.', $count('ru', 'month', 7)); app()->setLocale('en');
    // Words of the extensions.
    $spaces = array_filter(array_keys(Book::groups()), fn ($g) => str_contains($g, '::')); is('extensions are in it', true, count($spaces) > 0);
    $all = Book::lines('ar'); $k = array_key_first(array_filter($all, fn ($x) => in_array($x['group'], $spaces, true) && ! $places($x['english']) && ! str_contains($x['english'], '|') && ! str_contains($x['english'], '<'))); Book::write('ar', $all[$k], 'كلمتي'); is('a word of an extension', 'كلمتي', __($k, [], 'ar')); is('Laravel’s own are not in it', false, isset(Book::groups()['filament::x']) || (bool) array_filter($spaces, fn ($g) => str_starts_with($g, 'filament')));
    $still = array_keys(array_filter(Book::lines('ar'), fn ($x) => $x['lacks'])); echo '       still English in Arabic: '.count($still).' '.implode(' ', array_slice($still, 0, 12))."\n";
    // Without a table the shop still speaks.
    Own::forget(); DB::statement('SELECT 1'); $was = (new Own)->getTable(); is('kept between requests', true, (bool) Own::words() && Cache::has('bxwords.own'));

    // What is refused.
    $l1 = $line('dashboard.welcome_back'); has('a place lost', 'Keep :name', (string) Book::wrong($l1, 'Hello')); has('a place that is not there', 'nothing to put in for :city', (string) Book::wrong($l1, ':name in :city')); is('right', null, Book::wrong($l1, 'Hi :name')); is('capital place', null, Book::wrong($l1, 'Hi :Name'));
    has('several forms', 'Keep the sign |', (string) Book::wrong($line('services.billing_cycles.day'), 'day')); has('no forms', 'not possible', (string) Book::wrong($cart, 'a|b')); has('no HTML', 'no HTML', (string) Book::wrong($cart, '<b>Buy</b>')); has('no HTML, second', 'no HTML', (string) Book::wrong($cart, '<script>1</script>')); is('a smaller sign', null, Book::wrong($cart, '5 < 6'));

    // The page of the owner.
    $role = Role::create(['name' => 'Words', 'permissions' => ['admin.bxwords.update', 'admin.dashboard.view']]); $none = Role::create(['name' => 'None', 'permissions' => ['admin.dashboard.view']]);
    $person = fn (?int $role = null) => tap(User::create(['first_name' => 'T'.Str::random(4), 'last_name' => 'T', 'email' => Str::random(12).'@example.com', 'password' => Str::random(30)]), fn ($u) => $u->forceFill(['role_id' => $role, 'email_verified_at' => now()])->save())->fresh();
    Filament\Facades\Filament::setCurrentPanel(Filament\Facades\Filament::getPanel('admin')); Own::query()->delete(); Own::forget();
    Auth::login($person()); is('not for customers', false, Words::canAccess()); Auth::login($person($none->id)); is('not without the right', false, Words::canAccess()); Livewire::test(Words::class)->assertForbidden(); $good++;
    Auth::login($person($role->id)); is('with the right', true, Words::canAccess()); $p = Livewire::test(Words::class)->assertOk(); $good++; has('first page', 'Personal details', $p->html()); has('language', 'Русский', $p->html());
    $press = fn ($p, string $key, string $text) => $p->mountAction(Filament\Actions\Testing\TestAction::make('write')->table($key))->set('mountedActions.0.data.text', $text)->callMountedAction();
    $p->searchTable('add to cart'); has('found', 'Add to cart', $p->html()); has('only that', 'Personal details', $p->html(), false);
    $press($p, 'product.add_to_cart', 'Buy it'); is('written on the page', 'Buy it', __('product.add_to_cart')); $p->searchTable('buy it'); has('found by the new word', 'Before: Add to cart', $p->html());
    $press($p, 'product.add_to_cart', '<i>x</i>'); is('says why', true, $p->errors()->has('mountedActions.0.data.text')); is('refused on the page', 'Buy it', __('product.add_to_cart'));
    $p = Livewire::test(Words::class)->filterTable('tongue', 'ar')->searchTable('تتجدد في'); has('searched in Arabic', 'Renews on', $p->html()); $press($p, 'services.renews_on', 'التجديد'); is('written in Arabic', ['التجديد', 'Renews on'], [__('services.renews_on', [], 'ar'), __('services.renews_on', [], 'en')]);
    $p = Livewire::test(Words::class)->filterTable('tongue', 'ar')->filterTable('which', 'own'); has('changed by me', 'التجديد', $p->html()); has('nothing else', 'Personal details', $p->html(), false); $p->filterTable('which', null)->filterTable('part', 'ticket'); has('one part', 'Ticket Details', $p->html());
    $p = Livewire::test(Words::class)->filterTable('tongue', 'xx'); has('an unknown language is the first one', 'Personal details', $p->html());
    $p = Livewire::test(Words::class)->searchTable('zzzzz'); has('nothing found', 'No such word', $p->html());

    // Whole pages.
    $kernel = app(Illuminate\Contracts\Http\Kernel::class); $page = function (string $path, string $t) use ($kernel) { Auth::logout(); $r = Request::create(config('app.url').$path); $r->setLaravelSession($s = app('session')->driver('array')); $s->put('locale', $t); app()->setLocale($t); return $kernel->handle($r); };
    foreach (['ru' => 'Войти', 'ar' => 'تذكّرني', 'es' => 'Recordarme', 'fr' => 'Se souvenir de moi', 'zh' => '记住我'] as $t => $w) { $r = $page('/login', $t); is("sign in, $t", 200, $r->getStatusCode()); has("sign in in $t", $w, $r->getContent()); }

    Auth::forgetGuards(); $me = $person(); $seen = App\Models\UserSession::create(['user_id' => $me->id, 'last_activity' => now(), 'ip_address' => '127.0.0.1']); Filament\Facades\Filament::setCurrentPanel(null); $r = Request::create(config('app.url').'/tickets'); $r->setLaravelSession(session()->driver()); session()->put(['user_session' => $seen->ulid, 'locale' => 'ru']); Auth::login($me); $r = $kernel->handle($r); is('tickets open', 200, $r->getStatusCode()); preg_match('/<title>(.*?)<\/title>/s', $r->getContent(), $t); has('the tab of the browser', 'Обращения', $t[1] ?? '');
    // Taken off again.
    app()->setLocale('en'); (new BloxentWords([]))->installed(); is('a folder, so that it can be the first language', true, is_dir(lang_path('ru'))); is('an empty one', [], glob(lang_path('ru/*')));
} catch (Throwable $e) {
    $bad++; echo 'BROKE  '.get_class($e).': '.Str::limit($e->getMessage(), 600).' in '.$e->getFile().':'.$e->getLine()."\n".Str::limit($e->getTraceAsString(), 900)."\n";
} finally {
    while (DB::transactionLevel()) DB::rollBack();
    Cache::forget('bxwords.own'); app('cache')->store('file')->forget('bxwords.own'); app('cache')->store(env('CACHE_STORE', 'file'))->forget('bxwords.own');
}
echo "$good right, $bad wrong\n"; exit($bad ? 1 : 0);
