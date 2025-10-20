<?php

namespace App\Filament\App\Resources;

use App\Models\Income;
use Filament\Forms;
use Filament\Tables;
use Filament\Forms\Form;
use Filament\Tables\Table;
use Filament\Resources\Resource;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\BadgeColumn;
use Filament\Forms\Get;
use Filament\Support\RawJs;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;
use App\Filament\App\Resources\IncomeResource\Pages;

class IncomeResource extends Resource
{
    protected static ?string $model = Income::class;

    protected static ?string $navigationIcon = 'heroicon-o-arrow-trending-up';

    protected static ?string $navigationLabel = 'Ingresos';

    protected static ?string $navigationGroup = 'Finanzas';

    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Información del Comprobante')
                    ->schema([
                        Grid::make(3)->schema([
                            Select::make('document_type')
                                ->label('Tipo de Comprobante')
                                ->options([
                                    'BOLETA' => 'Boleta',
                                    'FACTURA' => 'Factura',
                                    'RECIBO_HONORARIOS' => 'Recibo por Honorarios',
                                    'NOTA_VENTA' => 'Nota de Venta',
                                    'OTRO' => 'Otro',
                                ])
                                ->native(false)
                                ->required(),

                            TextInput::make('document_series')
                                ->label('Serie')
                                ->placeholder('B001, F001')
                                ->maxLength(10),

                            TextInput::make('document_number')
                                ->label('Número')
                                ->placeholder('00000001')
                                ->numeric()
                                ->maxLength(20),
                        ]),

                        Grid::make(2)->schema([
                            DatePicker::make('income_date')
                                ->label('Fecha del Ingreso')
                                ->native(false)
                                ->required()
                                ->default(now())
                                ->maxDate(now()),

                            Select::make('status')
                                ->label('Estado')
                                ->options([
                                    'PENDING' => 'Pendiente',
                                    'PAID' => 'Pagado',
                                    'CANCELLED' => 'Cancelado',
                                    'OVERDUE' => 'Vencido',
                                ])
                                ->native(false)
                                ->required()
                                ->default('PENDING'),
                        ]),
                    ]),

                Section::make('Información del Cliente')
                    ->schema([
                        TextInput::make('client_name')
                            ->label('Nombre del Cliente')
                            ->maxLength(255),

                        Grid::make(2)->schema([
                            Select::make('client_document_type')
                                ->label('Tipo de Documento')
                                ->options([
                                    'DNI' => 'DNI',
                                    'RUC' => 'RUC',
                                    'CE' => 'Carnet de Extranjería',
                                ])
                                ->native(false),

                            TextInput::make('client_document_number')
                                ->label('Número de Documento')
                                ->numeric()
                                ->maxLength(20),
                        ]),
                    ])->collapsible(),

                Section::make('Montos')
                    ->schema([
                        Grid::make(3)->schema([
                            TextInput::make('subtotal')
                                ->label('Subtotal (sin IGV)')
                                ->prefix('S/.')
                                ->numeric()
                                ->required()
                                ->live(onBlur: true)
                                ->afterStateUpdated(function (Get $get, Forms\Set $set) {
                                    $subtotal = (float) $get('subtotal') ?: 0;
                                    $isTaxable = $get('is_taxable');
                                    $taxRate = (float) $get('tax_rate') ?: 18;

                                    if ($isTaxable) {
                                        $taxAmount = round($subtotal * ($taxRate / 100), 2);
                                        $set('tax_amount', $taxAmount);
                                        $set('total', $subtotal + $taxAmount);
                                    } else {
                                        $set('tax_amount', 0);
                                        $set('total', $subtotal);
                                    }
                                }),

                            Toggle::make('is_taxable')
                                ->label('Incluye IGV')
                                ->default(true)
                                ->live()
                                ->afterStateUpdated(function (Get $get, Forms\Set $set, $state) {
                                    $subtotal = (float) $get('subtotal') ?: 0;
                                    $taxRate = (float) $get('tax_rate') ?: 18;

                                    if ($state) {
                                        $taxAmount = round($subtotal * ($taxRate / 100), 2);
                                        $set('tax_amount', $taxAmount);
                                        $set('total', $subtotal + $taxAmount);
                                    } else {
                                        $set('tax_amount', 0);
                                        $set('total', $subtotal);
                                    }
                                }),

                            TextInput::make('tax_rate')
                                ->label('% IGV')
                                ->suffix('%')
                                ->numeric()
                                ->default(18)
                                ->disabled(fn (Get $get) => !$get('is_taxable'))
                                ->live(onBlur: true),
                        ]),

                        Grid::make(2)->schema([
                            TextInput::make('tax_amount')
                                ->label('Monto IGV')
                                ->prefix('S/.')
                                ->numeric()
                                ->disabled()
                                ->dehydrated(),

                            TextInput::make('total')
                                ->label('Total')
                                ->prefix('S/.')
                                ->numeric()
                                ->disabled()
                                ->dehydrated()
                                ->required(),
                        ]),

                        Grid::make(2)->schema([
                            Select::make('currency')
                                ->label('Moneda')
                                ->options([
                                    'PEN' => 'Soles (S/.)',
                                    'USD' => 'Dólares ($)',
                                ])
                                ->native(false)
                                ->default('PEN')
                                ->required()
                                ->live(),

                            TextInput::make('exchange_rate')
                                ->label('Tipo de Cambio')
                                ->numeric()
                                ->visible(fn (Get $get) => $get('currency') === 'USD')
                                ->placeholder('3.75'),
                        ]),
                    ]),

                Section::make('Información Adicional')
                    ->schema([
                        Grid::make(2)->schema([
                            Select::make('category_id')
                                ->label('Categoría')
                                ->relationship('category', 'name')
                                ->searchable()
                                ->preload()
                                ->native(false),

                            Select::make('payment_method_type_id')
                                ->label('Método de Pago')
                                ->relationship('paymentMethodType', 'name')
                                ->searchable()
                                ->preload()
                                ->native(false),
                        ]),

                        Grid::make(2)->schema([
                            Select::make('bank_account_id')
                                ->label('Cuenta Bancaria')
                                ->relationship('bankAccount', 'account_number')
                                ->searchable()
                                ->preload()
                                ->native(false),

                            DatePicker::make('paid_date')
                                ->label('Fecha de Pago')
                                ->native(false)
                                ->visible(fn (Get $get) => $get('status') === 'PAID'),
                        ]),

                        Textarea::make('description')
                            ->label('Descripción')
                            ->rows(3)
                            ->columnSpanFull(),

                        Textarea::make('notes')
                            ->label('Notas Internas')
                            ->rows(2)
                            ->columnSpanFull(),

                        FileUpload::make('attachments')
                            ->label('Archivos Adjuntos')
                            ->multiple()
                            ->maxFiles(5)
                            ->columnSpanFull(),
                    ])->collapsible(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('full_document_number')
                    ->label('Comprobante')
                    ->searchable(['document_series', 'document_number'])
                    ->sortable(),

                TextColumn::make('client_name')
                    ->label('Cliente')
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('income_date')
                    ->label('Fecha')
                    ->date('d/m/Y')
                    ->sortable(),

                TextColumn::make('category.name')
                    ->label('Categoría')
                    ->toggleable(),

                TextColumn::make('formatted_total')
                    ->label('Total')
                    ->sortable(['total']),

                Tables\Columns\BadgeColumn::make('status')
                    ->label('Estado')
                    ->colors([
                        'warning' => 'PENDING',
                        'success' => 'PAID',
                        'danger' => 'CANCELLED',
                        'danger' => 'OVERDUE',
                    ])
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'PENDING' => 'Pendiente',
                        'PAID' => 'Pagado',
                        'CANCELLED' => 'Cancelado',
                        'OVERDUE' => 'Vencido',
                        default => $state,
                    }),
            ])
            ->defaultSort('income_date', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('Estado')
                    ->options([
                        'PENDING' => 'Pendiente',
                        'PAID' => 'Pagado',
                        'CANCELLED' => 'Cancelado',
                        'OVERDUE' => 'Vencido',
                    ]),

                Tables\Filters\SelectFilter::make('category_id')
                    ->label('Categoría')
                    ->relationship('category', 'name'),

                Tables\Filters\Filter::make('income_date')
                    ->form([
                        Forms\Components\DatePicker::make('from')
                            ->label('Desde'),
                        Forms\Components\DatePicker::make('until')
                            ->label('Hasta'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['from'],
                                fn (Builder $query, $date): Builder => $query->whereDate('income_date', '>=', $date),
                            )
                            ->when(
                                $data['until'],
                                fn (Builder $query, $date): Builder => $query->whereDate('income_date', '<=', $date),
                            );
                    }),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListIncomes::route('/'),
            'create' => Pages\CreateIncome::route('/create'),
            'edit' => Pages\EditIncome::route('/{record}/edit'),
            'view' => Pages\ViewIncome::route('/{record}'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('company_id', Filament::getTenant()->id);
    }
}
