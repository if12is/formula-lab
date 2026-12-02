<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * G-07 + G-08: Formula Lab's own record of a shipment of materials, for the landed ("delivered") cost.
 *
 * A shipment is a header (supplier as text, the document it comes from, the invoice currency and the dated exchange rate of the shipment
 * day, the input VAT choice), its lines (a material, a quantity and an invoice unit price) and its charges (freight, duty, clearance,
 * financing, insurance, port, other), each charge allocated over the lines by its own basis. The purchase itself lives in Sanad: the header may
 * hold its id as a plain uuid (no foreign key, nothing is read from Sanad). Every figure comes with its source and confidence. Every table is
 * audited through its model (config/quality.php); the engine (packages/engine/src/landed) does all the arithmetic.
 */
return new class extends Migration
{
    private const CONFIDENCES = "'L1_coa_batch','L2_supplier_tds','L3_standard','L4_regulatory_db','L5_reference','L6_community','L7_estimate'";

    public function up(): void
    {
        Schema::create('shipments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained('tenants');
            $table->string('reference', 100);
            $table->string('supplier_name')->nullable();
            $table->string('supplier_ref', 100)->nullable();
            $table->uuid('sanad_purchase_uuid')->nullable();
            $table->date('shipment_date');
            $table->string('currency', 3);
            $table->string('fx_mode', 10)->default('table');
            $table->decimal('fx_rate', 18, 8)->nullable();
            $table->date('fx_rate_date')->nullable();
            $table->foreignUuid('fx_source_id')->nullable()->constrained('sources');
            $table->string('fx_confidence')->nullable();
            $table->foreignUuid('source_id')->constrained('sources');
            $table->string('vat_mode', 10)->nullable();
            $table->decimal('vat_rate_pct', 7, 4)->nullable();
            $table->boolean('vat_recoverable')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index('shipment_date');
        });

        Schema::create('shipment_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained('tenants');
            $table->foreignUuid('shipment_id')->constrained('shipments')->cascadeOnDelete();
            $table->foreignUuid('trade_material_id')->constrained('trade_materials');
            $table->decimal('quantity', 18, 6);
            $table->string('unit', 5)->default('kg');
            $table->decimal('unit_price', 18, 6);
            $table->decimal('volume', 18, 6)->nullable();
            $table->string('volume_unit', 5)->nullable();
            $table->decimal('packages', 18, 6)->nullable();
            $table->decimal('duty_rate_pct', 9, 4)->nullable();
            $table->foreignUuid('duty_source_id')->nullable()->constrained('sources');
            $table->string('duty_confidence')->nullable();
            $table->foreignUuid('source_id')->nullable()->constrained('sources');
            $table->string('confidence');
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('shipment_charges', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained('tenants');
            $table->foreignUuid('shipment_id')->constrained('shipments')->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('mode', 12)->default('amount');
            $table->decimal('amount', 18, 6)->nullable();
            $table->string('currency', 3);
            $table->string('allocation_basis', 10);
            $table->boolean('vat_base')->default(false);
            $table->foreignUuid('source_id')->nullable()->constrained('sources');
            $table->string('confidence');
            $table->string('note')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        $currencies = "'".implode("','", array_keys(config('currencies.supported')))."'";
        DB::statement("alter table shipments add constraint shipments_currency_check check (currency in ({$currencies}))");
        DB::statement("alter table shipments add constraint shipments_fx_mode_check check (fx_mode in ('table','manual'))");
        DB::statement('alter table shipments add constraint shipments_fx_manual_check check ((fx_mode = \'table\' and fx_rate is null and fx_rate_date is null and fx_source_id is null and fx_confidence is null) or (fx_mode = \'manual\' and fx_rate > 0 and fx_rate_date is not null and fx_rate_date <= shipment_date and fx_source_id is not null and fx_confidence is not null))');
        DB::statement('alter table shipments add constraint shipments_fx_confidence_check check (fx_confidence is null or fx_confidence in ('.self::CONFIDENCES.'))');
        DB::statement("alter table shipments add constraint shipments_vat_check check ((vat_mode is null and vat_rate_pct is null) or (vat_mode = 'disabled' and vat_rate_pct is null) or (vat_mode = 'rate' and vat_rate_pct >= 0 and vat_rate_pct <= 100))");

        DB::statement("alter table shipment_lines add constraint shipment_lines_unit_check check (unit in ('kg','g','mg'))");
        DB::statement('alter table shipment_lines add constraint shipment_lines_quantity_check check (quantity > 0 and unit_price >= 0)');
        DB::statement("alter table shipment_lines add constraint shipment_lines_volume_check check ((volume is null and volume_unit is null) or (volume > 0 and volume_unit in ('L','mL')))");
        DB::statement('alter table shipment_lines add constraint shipment_lines_packages_check check (packages is null or packages > 0)');
        DB::statement('alter table shipment_lines add constraint shipment_lines_duty_check check ((duty_rate_pct is null and duty_source_id is null and duty_confidence is null) or (duty_rate_pct >= 0 and duty_rate_pct <= 1000 and duty_source_id is not null and duty_confidence in ('.self::CONFIDENCES.')))');
        DB::statement('alter table shipment_lines add constraint shipment_lines_confidence_check check (confidence in ('.self::CONFIDENCES.'))');

        DB::statement("alter table shipment_charges add constraint shipment_charges_type_check check (type in ('freight','duty','clearance','financing','insurance','port','other'))");
        DB::statement("alter table shipment_charges add constraint shipment_charges_mode_check check ((mode = 'amount' and amount is not null and amount >= 0) or (mode = 'line_rates' and type = 'duty' and amount is null))");
        DB::statement("alter table shipment_charges add constraint shipment_charges_basis_check check (allocation_basis in ('value','weight','volume','quantity'))");
        DB::statement("alter table shipment_charges add constraint shipment_charges_currency_check check (currency in ({$currencies}))");
        DB::statement('alter table shipment_charges add constraint shipment_charges_confidence_check check (confidence in ('.self::CONFIDENCES.'))');
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_charges');
        Schema::dropIfExists('shipment_lines');
        Schema::dropIfExists('shipments');
    }
};
