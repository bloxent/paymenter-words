<?php

namespace Paymenter\Extensions\Others\BloxentWords\Admin\Pages;

use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Paymenter\Extensions\Others\BloxentWords\Book;

class Words extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-translate-2';

    protected static ?string $title = 'Words';

    protected static ?string $slug = 'bloxent-words';

    protected static ?int $navigationSort = 90;

    protected ?string $subheading = 'Type what you read in the shop, and write it your own way.';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission('admin.bxwords.update');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    /** @return array<string, string> the languages of the shop, English first */
    private static function tongues(): array
    {
        $names = config('app.available_locales', []);
        $all = array_unique(['en', ...(array) config('settings.allowed_languages', [])]);

        return array_combine($all, array_map(fn (string $one): string => $names[$one] ?? strtoupper($one), $all));
    }

    private function tongue(): string
    {
        $one = (string) ($this->getTableFilterState('tongue')['value'] ?? '');

        return isset(self::tongues()[$one]) ? $one : self::first();
    }

    private static function first(): string
    {
        $now = app()->getLocale();

        return isset(self::tongues()[$now]) ? $now : 'en';
    }

    private function lines(array $filters, ?string $search): array
    {
        $which = $filters['which']['value'] ?? null;
        $search = Str::lower(trim((string) $search));

        return array_filter(Book::lines($this->tongue(), ($filters['part']['value'] ?? null) ?: null), fn (array $line): bool => match ($which) {
            'own' => $line['own'],
            'lacks' => $line['lacks'],
            default => true,
        } && ($search === '' || str_contains(Str::lower($line['text']."\n".$line['before']."\n".$line['english']."\n".$line['__key']), $search)));
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function (array $filters, ?string $search, int|string $page, int|string $recordsPerPage): LengthAwarePaginator {
                $all = $this->lines($filters, $search);
                $each = $recordsPerPage === 'all' ? max(1, count($all)) : (int) $recordsPerPage;

                return new LengthAwarePaginator(array_slice($all, ((int) $page - 1) * $each, $each, true), count($all), $each, (int) $page);
            })
            ->columns([
                TextColumn::make('text')->label('In the shop')->wrap()->searchable()->weight(fn (array $record): string => $record['own'] ? 'bold' : 'normal')->description(fn (array $record): ?string => $record['own'] ? 'Before: '.$record['before'] : null),
                TextColumn::make('english')->label('English')->visible(fn (): bool => $this->tongue() !== 'en')->wrap()->color('gray'),
                TextColumn::make('part')->label('Where')->color('gray'),
            ])
            ->filters([
                SelectFilter::make('tongue')->label('Language')->options(self::tongues())->default(self::first())->selectablePlaceholder(false)->indicateUsing(fn (): array => []),
                SelectFilter::make('part')->label('Where')->options(Book::groups())->searchable()->placeholder('Everywhere'),
                SelectFilter::make('which')->label('Which')->options(['own' => 'Changed by you', 'lacks' => 'Still in English'])->placeholder('All'),
            ], FiltersLayout::AboveContent)->filtersFormColumns(3)->deferFilters(false)
            ->paginated([25, 50, 100])->defaultPaginationPageOption(25)
            ->emptyStateHeading('No such word')->emptyStateDescription('Names of products, news and letters are written where you made them.')
            ->recordActions([
                Action::make('write')->label('Change')->modalHeading('Change this word')->modalWidth('lg')->modalSubmitActionLabel('Save')
                    ->modalDescription(fn (array $record): string => $record['english'])
                    ->fillForm(fn (array $record): array => ['text' => $record['text']])
                    ->schema(fn (array $record): array => [
                        Textarea::make('text')->hiddenLabel()->autosize()->maxLength(2000)
                            ->helperText('Leave it empty to get the word back that was there before.')
                            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                                if (trim((string) $value) !== '' && $wrong = Book::wrong($record, (string) $value)) {
                                    $fail($wrong);
                                }
                            }),
                    ])
                    ->action(function (array $record, array $data): void {
                        abort_unless(self::canAccess(), 403);
                        Book::write($this->tongue(), $record, $data['text'] ?? null);
                        Notification::make()->title('Saved')->success()->send();
                    }),
            ]);
    }
}
