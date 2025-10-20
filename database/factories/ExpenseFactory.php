<?php

namespace Database\Factories;

use App\Models\Expense;
use App\Models\Company;
use App\Models\Category;
use App\Models\User;
use App\Models\BankAccount;
use App\Models\PaymentMethodType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Expense>
 */
class ExpenseFactory extends Factory
{
    protected $model = Expense::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $subtotal = fake()->randomFloat(2, 50, 5000);
        $taxRate = 18.00;
        $taxAmount = round($subtotal * ($taxRate / 100), 2);
        $total = $subtotal + $taxAmount;

        $hasRetention = fake()->boolean(20); // 20% probabilidad de tener retención
        $retentionAmount = $hasRetention ? round($total * 0.08, 2) : null; // 8% de retención

        $hasDetraction = fake()->boolean(15); // 15% probabilidad de tener detracción
        $detractionAmount = $hasDetraction ? round($total * 0.10, 2) : null; // 10% de detracción

        $netPayable = $total;
        if ($hasRetention && $retentionAmount) {
            $netPayable -= $retentionAmount;
        }
        if ($hasDetraction && $detractionAmount) {
            $netPayable -= $detractionAmount;
        }

        $expenseDate = fake()->dateTimeBetween('-6 months', 'now');
        $dueDate = fake()->optional(0.4)->dateTimeBetween($expenseDate, '+60 days');

        // Si hay fecha de vencimiento y ya pasó, el status puede ser OVERDUE
        $status = 'PENDING';
        if ($dueDate && $dueDate < now()) {
            $status = fake()->randomElement(['OVERDUE', 'PAID']);
        } else {
            $status = fake()->randomElement(['PENDING', 'PAID']);
        }

        $paidDate = $status === 'PAID' ? fake()->dateTimeBetween($expenseDate, 'now') : null;

        return [
            'company_id' => Company::factory(),
            'category_id' => Category::factory(),
            'user_id' => User::factory(),
            'bank_account_id' => fake()->optional(0.6)->randomElement([1, 2, 3]),
            'payment_method_type_id' => fake()->optional(0.6)->randomElement([1, 2, 3]),
            'document_type' => fake()->randomElement(['BOLETA', 'FACTURA', 'RECIBO_HONORARIOS', 'TICKET', 'NOTA_CREDITO']),
            'document_series' => fake()->randomElement(['B001', 'F001', 'H001', 'T001']),
            'document_number' => fake()->unique()->numerify('########'),
            'supplier_name' => fake()->company(),
            'supplier_document_type' => fake()->randomElement(['DNI', 'RUC']),
            'supplier_document_number' => fake()->numerify('###########'),
            'supplier_address' => fake()->optional(0.7)->address(),
            'subtotal' => $subtotal,
            'tax_rate' => $taxRate,
            'tax_amount' => $taxAmount,
            'total' => $total,
            'has_retention' => $hasRetention,
            'retention_amount' => $retentionAmount,
            'has_detraction' => $hasDetraction,
            'detraction_amount' => $detractionAmount,
            'net_payable' => $netPayable,
            'expense_date' => $expenseDate,
            'due_date' => $dueDate,
            'paid_date' => $paidDate,
            'status' => $status,
            'description' => fake()->optional(0.8)->sentence(),
            'notes' => fake()->optional(0.3)->paragraph(),
            'attachments' => fake()->optional(0.3)->randomElements(['invoice.pdf', 'receipt.jpg', 'voucher.png'], fake()->numberBetween(1, 2)),
            'is_taxable' => true,
            'is_deductible' => fake()->boolean(85), // 85% son deducibles
            'currency' => fake()->randomElement(['PEN', 'USD']),
            'exchange_rate' => fake()->optional(0.2)->randomFloat(4, 3.5, 4.0),
        ];
    }

    /**
     * Indicate that the expense is paid.
     */
    public function paid(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'PAID',
            'paid_date' => fake()->dateTimeBetween($attributes['expense_date'], 'now'),
        ]);
    }

    /**
     * Indicate that the expense is pending.
     */
    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'PENDING',
            'paid_date' => null,
        ]);
    }

    /**
     * Indicate that the expense is overdue.
     */
    public function overdue(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'OVERDUE',
            'due_date' => fake()->dateTimeBetween('-60 days', '-1 day'),
            'paid_date' => null,
        ]);
    }

    /**
     * Indicate that the expense is not taxable.
     */
    public function notTaxable(): static
    {
        return $this->state(function (array $attributes) {
            $subtotal = $attributes['subtotal'];
            return [
                'is_taxable' => false,
                'tax_amount' => 0,
                'total' => $subtotal,
                'net_payable' => $subtotal - ($attributes['retention_amount'] ?? 0) - ($attributes['detraction_amount'] ?? 0),
            ];
        });
    }

    /**
     * Indicate that the expense has retention.
     */
    public function withRetention(): static
    {
        return $this->state(function (array $attributes) {
            $retentionAmount = round($attributes['total'] * 0.08, 2);
            $netPayable = $attributes['total'] - $retentionAmount;
            if ($attributes['has_detraction'] && $attributes['detraction_amount']) {
                $netPayable -= $attributes['detraction_amount'];
            }
            return [
                'has_retention' => true,
                'retention_amount' => $retentionAmount,
                'net_payable' => $netPayable,
            ];
        });
    }

    /**
     * Indicate that the expense has detraction.
     */
    public function withDetraction(): static
    {
        return $this->state(function (array $attributes) {
            $detractionAmount = round($attributes['total'] * 0.10, 2);
            $netPayable = $attributes['total'] - $detractionAmount;
            if ($attributes['has_retention'] && $attributes['retention_amount']) {
                $netPayable -= $attributes['retention_amount'];
            }
            return [
                'has_detraction' => true,
                'detraction_amount' => $detractionAmount,
                'net_payable' => $netPayable,
            ];
        });
    }

    /**
     * Indicate that the expense is not deductible.
     */
    public function notDeductible(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_deductible' => false,
        ]);
    }
}
