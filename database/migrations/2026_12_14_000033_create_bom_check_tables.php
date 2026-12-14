<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BOM Check: uploaded BOQ / BOM sheets, their lines (with the catalog item each was matched
 * to), and the descriptions people matched by hand so the next upload matches them itself.
 * Stock is never stored here; availability is read live from items when a check is shown.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bom_imports', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->string('subtitle')->nullable();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('original_name');
            $table->string('stored_path')->nullable();
            $table->string('sheet_name')->nullable();
            $table->unsignedInteger('header_row');
            $table->json('headers');
            $table->json('columns');
            $table->json('preamble');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('bom_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bom_import_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->unsignedInteger('source_row');
            $table->string('kind', 10);
            $table->string('section')->nullable();
            $table->string('item_no', 40)->nullable();
            $table->text('description')->nullable();
            $table->decimal('quantity', 14, 3)->nullable();
            $table->string('unit', 40)->nullable();
            $table->string('brand')->nullable();
            $table->string('supplier')->nullable();
            $table->json('cells');
            $table->foreignId('item_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('match_score')->default(0);
            $table->string('match_source', 10)->default('auto');
            $table->timestamps();

            $table->index(['bom_import_id', 'position']);
        });

        Schema::create('bom_aliases', function (Blueprint $table): void {
            $table->id();
            $table->string('description_key', 191)->unique();
            $table->string('description');
            $table->foreignId('item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bom_aliases');
        Schema::dropIfExists('bom_lines');
        Schema::dropIfExists('bom_imports');
    }
};
