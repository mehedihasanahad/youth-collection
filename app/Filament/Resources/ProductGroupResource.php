<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\Concerns\HasResourcePermissions;
use App\Filament\Resources\ProductGroupResource\Pages;
use App\Models\Product;
use App\Models\ProductGroup;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class ProductGroupResource extends Resource
{
    use HasResourcePermissions;

    protected static string $viewPermission = 'view_product_groups';

    protected static string $createPermission = 'create_product_groups';

    protected static string $editPermission = 'edit_product_groups';

    protected static string $deletePermission = 'delete_product_groups';

    protected static ?string $model = ProductGroup::class;

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static ?string $navigationGroup = 'Catalog';

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationLabel = 'Product Groups';

    protected static ?string $modelLabel = 'Product Group';

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'slug'];
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Group Info')->schema([
                Forms\Components\TextInput::make('name')
                    ->label('Name')
                    ->required()
                    ->maxLength(191)
                    ->live(onBlur: true)
                    ->afterStateUpdated(function (string $operation, ?string $state, Set $set): void {
                        if ($operation === 'create') {
                            $set('slug', Str::slug($state ?? ''));
                        }
                    }),

                Forms\Components\TextInput::make('slug')
                    ->required()
                    ->maxLength(191)
                    ->unique(ignoreRecord: true)
                    ->helperText('Used in the shop URL: /products?group=slug'),

                Forms\Components\TextInput::make('sort_order')
                    ->numeric()->integer()->default(0)->minValue(0),

                Forms\Components\Toggle::make('is_active')
                    ->default(true)
                    ->inline(false)
                    ->helperText('Inactive groups are hidden from the shop.'),

                Forms\Components\Textarea::make('description')
                    ->rows(2)
                    ->maxLength(255)
                    ->columnSpanFull(),
            ])->columns(3),

            Forms\Components\Section::make('Products in this Group')
                ->description('Search by product name or SKU, then pick as many products as you need. The order you add them in is the order shown in the shop.')
                ->schema([
                    Forms\Components\Select::make('product_ids')
                        ->label('Products')
                        ->multiple()
                        ->searchable()
                        ->preload(false)
                        ->dehydrated(false)
                        ->searchingMessage('Searching products...')
                        ->searchPrompt('Type a product name or SKU')
                        ->noSearchResultsMessage('No matching products.')
                        ->optionsLimit(50)
                        ->helperText('Removing a product here removes it from the group. Products themselves are never deleted.')
                        ->afterStateHydrated(function (Forms\Components\Select $component, ?ProductGroup $record): void {
                            $component->state(
                                $record ? $record->products()->pluck('products.id')->all() : []
                            );
                        })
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
                        ->getOptionLabelsUsing(fn (array $values): array => static::productLabels(
                            Product::query()
                                ->whereIn('id', $values)
                                ->with(['translations' => fn ($q) => $q->where('locale', 'en')])
                                ->get()
                        ))
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('slug')
                    ->searchable()
                    ->copyable()
                    ->color('gray'),

                Tables\Columns\TextColumn::make('products_count')
                    ->label('Products')
                    ->counts('products')
                    ->badge()
                    ->color(fn (?int $state): string => ($state ?? 0) > 0 ? 'success' : 'gray')
                    ->sortable(),

                Tables\Columns\IconColumn::make('is_active')->boolean()->label('Active'),

                Tables\Columns\TextColumn::make('sort_order')->sortable(),

                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('is_active')->label('Active'),
            ])
            ->actions([
                Tables\Actions\Action::make('view_in_shop')
                    ->label('View in Shop')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->color('gray')
                    ->url(fn (ProductGroup $record): string => route('shop.category', ['group' => $record->slug]))
                    ->openUrlInNewTab(),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),

                    Tables\Actions\BulkAction::make('activate')
                        ->label('Set Active')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->action(fn (EloquentCollection $records) => $records->each->update(['is_active' => true]))
                        ->deselectRecordsAfterCompletion(),

                    Tables\Actions\BulkAction::make('deactivate')
                        ->label('Set Inactive')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->action(fn (EloquentCollection $records) => $records->each->update(['is_active' => false]))
                        ->deselectRecordsAfterCompletion(),
                ]),
            ])
            ->reorderable('sort_order')
            ->defaultSort('sort_order');
    }

    /**
     * Build "Name - SKU" option labels for a product collection.
     *
     * @param  Collection<int, Product>  $products
     * @return array<int, string>
     */
    protected static function productLabels(Collection $products): array
    {
        return $products
            ->mapWithKeys(fn (Product $product): array => [
                $product->id => ($product->getTranslation('en')?->name ?? 'Product #'.$product->id)
                    .' - '.$product->sku,
            ])
            ->all();
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProductGroups::route('/'),
            'create' => Pages\CreateProductGroup::route('/create'),
            'edit' => Pages\EditProductGroup::route('/{record}/edit'),
        ];
    }
}
