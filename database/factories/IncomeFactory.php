<?php

namespace Database\Factories;

use App\Models\Income;
use App\Models\Company;
use App\Models\Category;
use App\Models\User;
use App\Models\BankAccount;
use App\Models\PaymentMethodType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Income>
 */
class IncomeFactory extends Factory
{
    protected $model = Income::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $subtotal = fake()->randomFloat(2, 100, 10000);
        $taxRate = 18.00;
        $taxAmount = round($subtotal * ($taxRate / 100), 2);
        $total = $subtotal + $taxAmount;

        $incomeDate = fake()->dateTimeBetween('-6 months', 'now');
        $dueDate = fake()->optional(0.3)->dateTimeBetween($incomeDate, '+30 days');

        // Si hay fecha de vencimiento y ya pasó, el status puede ser OVERDUE
        $status = 'PENDING';
        if ($dueDate && $dueDate < now()) {
            $status = fake()->randomElement(['OVERDUE', 'PAID']);
        } else {
            $status = fake()->randomElement(['PENDING', 'PAID']);
        }

        $paidDate = $status === 'PAID' ? fake()->dateTimeBetween($incomeDate, 'now') : null;

        return [
            'company_id' => Company::factory(),
            'category_id' => Category::factory(),
            'user_id' => User::factory(),
            'bank_account_id' => fake()->optional(0.7)->randomElement([1, 2, 3]),
            'payment_method_type_id' => fake()->optional(0.7)->randomElement([1, 2, 3]),
            'document_type' => fake()->randomElement(['BOLETA', 'FACTURA', 'RECIBO_HONORARIOS', 'NOTA_VENTA']),
            'document_series' => fake()->randomElement(['B001', 'F001', 'H001', 'NV01']),
            'document_number' => fake()->unique()->numerify('########'),
            'client_name' => fake()->optional(0.8)->company(),
            'client_document_type' => fake()->optional(0.8)->randomElement(['DNI', 'RUC', 'CE']),
            'client_document_number' => fake()->optional(0.8)->numerify('########'),
            'subtotal' => $subtotal,
            'tax_rate' => $taxRate,
            'tax_amount' => $taxAmount,
            'total' => $total,
            'income_date' => $incomeDate,
            'due_date' => $dueDate,
            'paid_date' => $paidDate,
            'status' => $status,
            'description' => fake()->optional(0.7)->sentence(),
            'notes' => fake()->optional(0.3)->paragraph(),
            'attachments' => fake()->optional(0.2)->randomElements(['invoice1.pdf', 'receipt.jpg'], fake()->numberBetween(1, 2)),
            'is_taxable' => true,
            'currency' => fake()->randomElement(['PEN', 'USD']),
            'exchange_rate' => fake()->optional(0.2)->randomFloat(4, 3.5, 4.0),
        ];
    }

    /**
     * Indicate that the income is paid.
     */
    public function paid(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'PAID',
            'paid_date' => fake()->dateTimeBetween($attributes['income_date'], 'now'),
        ]);
    }

    /**
     * Indicate that the income is pending.
     */
    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'PENDING',
            'paid_date' => null,
        ]);
    }

    /**
     * Indicate that the income is overdue.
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
     * Indicate that the income is not taxable.
     */
    public function notTaxable(): static
    {
        return $this->state(function (array $attributes) {
            $subtotal = $attributes['subtotal'];
            return [
                'is_taxable' => false,
                'tax_amount' => 0,
                'total' => $subtotal,
            ];
        });
    }
}
