<?php

namespace App\Filament\Resources;

use App\Enums\ReviewSource;
use App\Filament\Concerns\HasResourcePermissions;
use App\Filament\Resources\ReviewResource\Pages;
use App\Models\Product;
use App\Models\Review;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class ReviewResource extends Resource
{
    use HasResourcePermissions;

    protected static string $viewPermission   = 'view_reviews';
    protected static string $editPermission   = 'approve_reviews';
    protected static string $createPermission = 'create_reviews';
    protected static string $deletePermission = 'delete_reviews';

    protected static ?string $model = Review::class;
    protected static ?string $navigationIcon = 'heroicon-o-star';
    protected static ?string $navigationGroup = 'Commerce';
    protected static ?int $navigationSort = 4;

    public static function getNavigationBadge(): ?string
    {
        return (string) Review::where('is_approved', false)->count() ?: null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Reviewer')
                ->description('Use this to publish a review collected off-site (Facebook, WhatsApp, etc.) under the reviewer\'s name.')
                ->schema([
                    Forms\Components\Select::make('product_id')
                        ->label('Product')
                        ->required()
                        ->searchable()
                        ->preload(false)
                        ->optionsLimit(50)
                        ->searchPrompt('Type a product name or SKU')
                        ->noSearchResultsMessage('No matching products.')
                        ->disabled(fn (?Review $record): bool => $record?->user_id !== null)
                        ->dehydrated(fn (?Review $record): bool => $record?->user_id === null)
                        ->getSearchResultsUsing(fn (string $search): array => static::productLabels(
                            Product::query()
                                ->where(function ($query) use ($search): void {
                                    $query->where('sku', 'like', "%{$search}%")
                                        ->orWhereHas('translations', fn ($t) => $t->where('name', 'like', "%{$search}%"));
                                })
                                ->with(['translations' => fn ($q) => $q->where('locale', 'en')])
                                ->limit(50)
                                ->get()
                        ))
                        ->getOptionLabelUsing(fn ($value): ?string => static::productLabels(
                            Product::query()
                                ->whereKey($value)
                                ->with(['translations' => fn ($q) => $q->where('locale', 'en')])
                                ->get()
                        )[$value] ?? null),

                    Forms\Components\TextInput::make('author_name')
                        ->label('Reviewer Name')
                        ->required()
                        ->maxLength(191)
                        ->helperText('Shown on the product page exactly as typed.')
                        ->visible(fn (?Review $record): bool => $record?->user_id === null),

                    Forms\Components\Placeholder::make('customer_name')
                        ->label('Customer')
                        ->content(fn (?Review $record): string => $record?->user?->name ?? '-')
                        ->visible(fn (?Review $record): bool => $record?->user_id !== null),

                    Forms\Components\DateTimePicker::make('created_at')
                        ->label('Review Date')
                        ->seconds(false)
                        ->default(now())
                        ->maxDate(now())
                        ->required()
                        ->helperText('Back-date it to match when the review was originally posted.'),
                ])->columns(2),

            Forms\Components\Section::make('Review')->schema([
                Forms\Components\Select::make('rating')
                    ->options([1 => '★', 2 => '★★', 3 => '★★★', 4 => '★★★★', 5 => '★★★★★'])
                    ->default(5)
                    ->required(),
                Forms\Components\Toggle::make('is_approved')
                    ->label('Approved')
                    ->helperText('Approved reviews are visible on the storefront.')
                    ->default(true)
                    ->inline(false),
                Forms\Components\TextInput::make('title')->maxLength(191)->nullable(),
                Forms\Components\Textarea::make('body')->rows(4)->required()->columnSpanFull(),
            ])->columns(2),
        ]);
    }

    /**
     * Build "Name - SKU" option labels for a product collection.
     *
     * @param  \Illuminate\Support\Collection<int, Product>  $products
     * @return array<int, string>
     */
    protected static function productLabels(\Illuminate\Support\Collection $products): array
    {
        return $products
            ->mapWithKeys(fn (Product $product): array => [
                $product->id => ($product->getTranslation('en')?->name ?? 'Product #' . $product->id)
                    . ' - ' . $product->sku,
            ])
            ->all();
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make()->schema([
                Infolists\Components\TextEntry::make('author_display_name')->label('Reviewer'),
                Infolists\Components\TextEntry::make('source')
                    ->label('Source')
                    ->badge()
                    ->formatStateUsing(fn (ReviewSource $state): string => $state->label())
                    ->color(fn (ReviewSource $state): string => $state->color()),
                Infolists\Components\TextEntry::make('product.translations')
                    ->label('Product')
                    ->getStateUsing(fn ($record) => $record->product?->getTranslation('en')?->name ?? '—'),
                Infolists\Components\TextEntry::make('rating')
                    ->getStateUsing(fn ($record) => str_repeat('★', $record->rating)),
                Infolists\Components\IconEntry::make('is_approved')->boolean()->label('Approved'),
                Infolists\Components\TextEntry::make('title')->placeholder('—'),
                Infolists\Components\TextEntry::make('body')->columnSpanFull(),
                Infolists\Components\TextEntry::make('created_at')->dateTime(),
            ])->columns(2),
        ]);
    }

    /**
     * The reviewer name falls back to the account name, so the relationship is
     * eager-loaded to keep the list page at a constant query count.
     */
    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return parent::getEloquentQuery()->with('user');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('author_display_name')
                    ->label('Reviewer')
                    ->searchable(query: fn ($query, string $search) => $query
                        ->where('author_name', 'like', "%{$search}%")
                        ->orWhereHas('user', fn ($q) => $q->where('name', 'like', "%{$search}%"))),

                Tables\Columns\TextColumn::make('source')
                    ->label('Source')
                    ->badge()
                    ->formatStateUsing(fn (ReviewSource $state): string => $state->label())
                    ->color(fn (ReviewSource $state): string => $state->color()),

                Tables\Columns\TextColumn::make('product_name')
                    ->label('Product')
                    ->getStateUsing(fn ($record) => $record->product?->getTranslation('en')?->name ?? '—'),

                Tables\Columns\TextColumn::make('rating')
                    ->getStateUsing(fn ($record) => str_repeat('★', $record->rating))
                    ->color('warning'),

                Tables\Columns\TextColumn::make('title')->limit(40)->placeholder('—'),

                Tables\Columns\TextColumn::make('body')->limit(60)->wrap(),

                Tables\Columns\IconColumn::make('is_approved')->boolean()->label('Approved'),

                Tables\Columns\TextColumn::make('created_at')->dateTime()->sortable(),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('is_approved')->label('Approved'),
                Tables\Filters\SelectFilter::make('source')
                    ->label('Source')
                    ->options(ReviewSource::options()),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),

                Tables\Actions\Action::make('approve')
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->label('Approve')
                    ->visible(fn ($record) => ! $record->is_approved)
                    ->action(function ($record) {
                        $record->update(['is_approved' => true]);
                        Notification::make()->title('Review approved')->success()->send();
                    }),

                Tables\Actions\Action::make('reject')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->label('Delete')
                    ->requiresConfirmation()
                    ->action(function ($record) {
                        $record->delete();
                        Notification::make()->title('Review deleted')->danger()->send();
                    }),

                Tables\Actions\EditAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\BulkAction::make('approve_all')
                        ->label('Approve Selected')
                        ->icon('heroicon-o-check')
                        ->action(fn ($records) => $records->each->update(['is_approved' => true]))
                        ->deselectRecordsAfterCompletion(),
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListReviews::route('/'),
            'create' => Pages\CreateReview::route('/create'),
            'view'  => Pages\ViewReview::route('/{record}'),
            'edit'  => Pages\EditReview::route('/{record}/edit'),
        ];
    }
}
