<?php

namespace App\Filament\App\Resources;

use App\Models\Expense;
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
use App\Filament\App\Resources\ExpenseResource\Pages;

class ExpenseResource extends Resource
{
    protected static ?string $model = Expense::class;

    protected static ?string $navigationIcon = 'heroicon-o-arrow-trending-down';

    protected static ?string $navigationLabel = 'Gastos';

    protected static ?string $navigationGroup = 'Finanzas';

    protected static ?int $navigationSort = 2;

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
                                    'NOTA_CREDITO' => 'Nota de Crédito',
                                    'NOTA_DEBITO' => 'Nota de Débito',
                                    'TICKET' => 'Ticket',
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
                            DatePicker::make('expense_date')
                                ->label('Fecha del Gasto')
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

                Section::make('Información del Proveedor')
                    ->schema([
                        TextInput::make('supplier_name')
                            ->label('Nombre del Proveedor')
                            ->required()
                            ->maxLength(255),

                        Grid::make(2)->schema([
                            Select::make('supplier_document_type')
                                ->label('Tipo de Documento')
                                ->options([
                                    'DNI' => 'DNI',
                                    'RUC' => 'RUC',
                                    'CE' => 'Carnet de Extranjería',
                                ])
                                ->native(false),

                            TextInput::make('supplier_document_number')
                                ->label('Número de Documento')
                                ->numeric()
                                ->maxLength(20),
                        ]),

                        TextInput::make('supplier_address')
                            ->label('Dirección del Proveedor')
                            ->maxLength(255),
                    ])->columns(1),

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
                                        $total = $subtotal + $taxAmount;
                                        $set('total', $total);
                                    } else {
                                        $set('tax_amount', 0);
                                        $total = $subtotal;
                                        $set('total', $total);
                                    }

                                    // Recalcular neto a pagar
                                    $retentionAmount = (float) $get('retention_amount') ?: 0;
                                    $detractionAmount = (float) $get('detraction_amount') ?: 0;
                                    $netPayable = $total - $retentionAmount - $detractionAmount;
                                    $set('net_payable', $netPayable);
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
                                        $total = $subtotal + $taxAmount;
                                        $set('total', $total);
                                    } else {
                                        $set('tax_amount', 0);
                                        $total = $subtotal;
                                        $set('total', $total);
                                    }

                                    // Recalcular neto a pagar
                                    $retentionAmount = (float) $get('retention_amount') ?: 0;
                                    $detractionAmount = (float) $get('detraction_amount') ?: 0;
                                    $netPayable = $total - $retentionAmount - $detractionAmount;
                                    $set('net_payable', $netPayable);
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

                Section::make('Retenciones y Detracciones')
                    ->schema([
                        Grid::make(2)->schema([
                            Toggle::make('has_retention')
                                ->label('Tiene Retención')
                                ->live(),

                            TextInput::make('retention_amount')
                                ->label('Monto de Retención')
                                ->prefix('S/.')
                                ->numeric()
                                ->visible(fn (Get $get) => $get('has_retention'))
                                ->live(onBlur: true)
                                ->afterStateUpdated(function (Get $get, Forms\Set $set) {
                                    $total = (float) $get('total') ?: 0;
                                    $retentionAmount = (float) $get('retention_amount') ?: 0;
                                    $detractionAmount = (float) $get('detraction_amount') ?: 0;
                                    $netPayable = $total - $retentionAmount - $detractionAmount;
                                    $set('net_payable', $netPayable);
                                }),
                        ]),

                        Grid::make(2)->schema([
                            Toggle::make('has_detraction')
                                ->label('Tiene Detracción')
                                ->live(),

                            TextInput::make('detraction_amount')
                                ->label('Monto de Detracción')
                                ->prefix('S/.')
                                ->numeric()
                                ->visible(fn (Get $get) => $get('has_detraction'))
                                ->live(onBlur: true)
                                ->afterStateUpdated(function (Get $get, Forms\Set $set) {
                                    $total = (float) $get('total') ?: 0;
                                    $retentionAmount = (float) $get('retention_amount') ?: 0;
                                    $detractionAmount = (float) $get('detraction_amount') ?: 0;
                                    $netPayable = $total - $retentionAmount - $detractionAmount;
                                    $set('net_payable', $netPayable);
                                }),
                        ]),

                        TextInput::make('net_payable')
                            ->label('Neto a Pagar')
                            ->prefix('S/.')
                            ->numeric()
                            ->disabled()
                            ->dehydrated()
                            ->helperText('Total menos retenciones y detracciones'),
                    ])->collapsible(),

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

                        Toggle::make('is_deductible')
                            ->label('¿Es deducible de impuestos?')
                            ->default(true),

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

                TextColumn::make('supplier_name')
                    ->label('Proveedor')
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('expense_date')
                    ->label('Fecha')
                    ->date('d/m/Y')
                    ->sortable(),

                TextColumn::make('category.name')
                    ->label('Categoría')
                    ->toggleable(),

                TextColumn::make('formatted_total')
                    ->label('Total')
                    ->sortable(['total']),

                TextColumn::make('formatted_net_payable')
                    ->label('Neto a Pagar')
                    ->toggleable(),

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
            ->defaultSort('expense_date', 'desc')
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

                Tables\Filters\TernaryFilter::make('is_deductible')
                    ->label('Deducible')
                    ->boolean()
                    ->trueLabel('Sí')
                    ->falseLabel('No')
                    ->placeholder('Todos'),

                Tables\Filters\Filter::make('expense_date')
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
                                fn (Builder $query, $date): Builder => $query->whereDate('expense_date', '>=', $date),
                            )
                            ->when(
                                $data['until'],
                                fn (Builder $query, $date): Builder => $query->whereDate('expense_date', '<=', $date),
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
            'index' => Pages\ListExpenses::route('/'),
            'create' => Pages\CreateExpense::route('/create'),
            'edit' => Pages\EditExpense::route('/{record}/edit'),
            'view' => Pages\ViewExpense::route('/{record}'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('company_id', Filament::getTenant()->id);
    }
}
