<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('incomes', function (Blueprint $table) {
            $table->id();

            // Relaciones
            $table->foreignUuid('company_id')->constrained()->onDelete('cascade');
            $table->foreignId('category_id')->nullable()->constrained()->onDelete('set null');
            $table->foreignUuid('user_id')->constrained()->onDelete('cascade'); // Usuario que registra
            $table->foreignId('bank_account_id')->nullable()->constrained()->onDelete('set null');
            $table->foreignId('payment_method_type_id')->nullable()->constrained()->onDelete('set null');

            // Información del comprobante
            $table->enum('document_type', [
                'BOLETA',
                'FACTURA',
                'RECIBO_HONORARIOS',
                'NOTA_VENTA',
                'OTRO'
            ])->default('BOLETA');
            $table->string('document_series', 10)->nullable(); // Ej: B001, F001
            $table->string('document_number', 20)->nullable(); // Número correlativo

            // Información del cliente/pagador
            $table->string('client_name')->nullable();
            $table->string('client_document_type', 20)->nullable(); // DNI, RUC, CE
            $table->string('client_document_number', 20)->nullable();

            // Montos
            $table->decimal('subtotal', 12, 2); // Monto sin IGV
            $table->decimal('tax_rate', 5, 2)->default(18.00); // % IGV (18%)
            $table->decimal('tax_amount', 12, 2)->default(0); // Monto del IGV
            $table->decimal('total', 12, 2); // Total con IGV

            // Fechas
            $table->date('income_date'); // Fecha del ingreso
            $table->date('due_date')->nullable(); // Fecha de vencimiento (si aplica)
            $table->date('paid_date')->nullable(); // Fecha de pago

            // Estado y descripción
            $table->enum('status', ['PENDING', 'PAID', 'CANCELLED', 'OVERDUE'])->default('PENDING');
            $table->text('description')->nullable();
            $table->text('notes')->nullable(); // Notas internas

            // Archivos adjuntos
            $table->json('attachments')->nullable(); // Array de rutas de archivos

            // Información adicional
            $table->boolean('is_taxable')->default(true); // Si aplica IGV
            $table->string('currency', 3)->default('PEN'); // PEN, USD
            $table->decimal('exchange_rate', 8, 4)->nullable(); // Tipo de cambio si es USD

            $table->timestamps();
            $table->softDeletes();

            // Índices
            $table->index('company_id');
            $table->index('income_date');
            $table->index('status');
            $table->index(['document_type', 'document_series', 'document_number']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('incomes');
    }
};
