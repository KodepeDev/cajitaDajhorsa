<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Income extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<string>
     */
    protected $fillable = [
        'company_id',
        'category_id',
        'user_id',
        'bank_account_id',
        'payment_method_type_id',
        'document_type',
        'document_series',
        'document_number',
        'client_name',
        'client_document_type',
        'client_document_number',
        'subtotal',
        'tax_rate',
        'tax_amount',
        'total',
        'income_date',
        'due_date',
        'paid_date',
        'status',
        'description',
        'notes',
        'attachments',
        'is_taxable',
        'currency',
        'exchange_rate',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'income_date' => 'date',
        'due_date' => 'date',
        'paid_date' => 'date',
        'subtotal' => 'decimal:2',
        'tax_rate' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'total' => 'decimal:2',
        'exchange_rate' => 'decimal:4',
        'is_taxable' => 'boolean',
        'attachments' => 'array',
    ];

    /**
     * Relación con Company (Empresa)
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Relación con Category (Categoría)
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Relación con User (Usuario que registra)
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Relación con BankAccount (Cuenta bancaria)
     */
    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    /**
     * Relación con PaymentMethodType (Método de pago)
     */
    public function paymentMethodType(): BelongsTo
    {
        return $this->belongsTo(PaymentMethodType::class);
    }

    /**
     * Scope para filtrar por empresa (tenant)
     */
    public function scopeForCompany(Builder $query, $companyId): Builder
    {
        return $query->where('company_id', $companyId);
    }

    /**
     * Scope para filtrar por estado
     */
    public function scopeByStatus(Builder $query, string $status): Builder
    {
        return $query->where('status', $status);
    }

    /**
     * Scope para ingresos pagados
     */
    public function scopePaid(Builder $query): Builder
    {
        return $query->where('status', 'PAID');
    }

    /**
     * Scope para ingresos pendientes
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'PENDING');
    }

    /**
     * Scope para ingresos vencidos
     */
    public function scopeOverdue(Builder $query): Builder
    {
        return $query->where('status', 'OVERDUE')
            ->orWhere(function ($q) {
                $q->where('status', 'PENDING')
                    ->whereNotNull('due_date')
                    ->where('due_date', '<', now());
            });
    }

    /**
     * Scope para filtrar por rango de fechas
     */
    public function scopeBetweenDates(Builder $query, $startDate, $endDate): Builder
    {
        return $query->whereBetween('income_date', [$startDate, $endDate]);
    }

    /**
     * Scope para ingresos del mes actual
     */
    public function scopeCurrentMonth(Builder $query): Builder
    {
        return $query->whereMonth('income_date', now()->month)
            ->whereYear('income_date', now()->year);
    }

    /**
     * Accessor para obtener el número completo del documento
     */
    public function getFullDocumentNumberAttribute(): string
    {
        if ($this->document_series && $this->document_number) {
            return "{$this->document_series}-{$this->document_number}";
        }
        return $this->document_number ?? 'N/A';
    }

    /**
     * Accessor para obtener el monto en formato moneda
     */
    public function getFormattedTotalAttribute(): string
    {
        $symbol = $this->currency === 'USD' ? '$' : 'S/';
        return "{$symbol} " . number_format($this->total, 2);
    }

    /**
     * Calcular el IGV automáticamente
     */
    public function calculateTax(): void
    {
        if ($this->is_taxable && $this->subtotal) {
            $this->tax_amount = round($this->subtotal * ($this->tax_rate / 100), 2);
            $this->total = $this->subtotal + $this->tax_amount;
        } else {
            $this->tax_amount = 0;
            $this->total = $this->subtotal;
        }
    }

    /**
     * Boot method para eventos del modelo
     */
    protected static function boot()
    {
        parent::boot();

        // Calcular automáticamente el IGV antes de guardar
        static::saving(function ($income) {
            if ($income->isDirty(['subtotal', 'tax_rate', 'is_taxable'])) {
                $income->calculateTax();
            }
        });
    }
}
