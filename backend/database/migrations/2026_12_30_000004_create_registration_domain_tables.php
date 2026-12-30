<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
	public function up(): void
	{
		Schema::create('participant_identities', function (Blueprint $table): void {
			$table->id();
			$table->foreignUuid('participant_id')->constrained()->cascadeOnDelete();
			$table->string('document_type', 30);
			$table->text('document_number_encrypted');
			$table->char('document_number_hash', 64);
			$table->string('verification_status', 30)->default('pending');
			$table->string('provider_reference')->nullable();
			$table->timestampTz('verified_at')->nullable();
			$table->timestampsTz();
			$table->unique(['document_type', 'document_number_hash']);
			$table->index(['verification_status', 'created_at']);
		});
		Schema::create('taxonomies', function (Blueprint $table): void {
			$table->id();
			$table->string('type', 40);
			$table->string('code', 80);
			$table->string('label', 160);
			$table->boolean('is_active')->default(true);
			$table->timestampsTz();
			$table->unique(['type', 'code']);
		});
		Schema::create('participant_taxonomies', function (Blueprint $table): void {
			$table->id();
			$table->foreignUuid('participant_id')->constrained()->cascadeOnDelete();
			$table->foreignId('taxonomy_id')->constrained()->cascadeOnDelete();
			$table->timestampsTz();
			$table->unique(['participant_id', 'taxonomy_id']);
			$table->index(['taxonomy_id', 'participant_id']);
		});
		Schema::create('participant_profiles', function (Blueprint $table): void {
			$table->id();
			$table->foreignUuid('participant_id')->unique()->constrained()->cascadeOnDelete();
			$table->text('education_level')->nullable();
			$table->text('occupation')->nullable();
			$table->text('employment_status')->nullable();
			$table->jsonb('community_needs')->default('[]');
			$table->timestampsTz();
		});
		Schema::create('cluster_needs_resources', function (Blueprint $table): void {
			$table->id();
			$table->foreignId('cluster_id')->constrained()->cascadeOnDelete();
			$table->string('kind', 20);
			$table->string('title', 160);
			$table->text('description')->nullable();
			$table->string('status', 30)->default('open');
			$table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
			$table->timestampsTz();
			$table->index(['cluster_id', 'kind', 'status']);
		});

		Schema::create('roles', function (Blueprint $table): void {
			$table->bigIncrements('id');
			$table->string('name');
			$table->string('guard_name');
			$table->timestampsTz();
			$table->unique(['name', 'guard_name']);
		});
		Schema::create('permissions', function (Blueprint $table): void {
			$table->bigIncrements('id');
			$table->string('name');
			$table->string('guard_name');
			$table->timestampsTz();
			$table->unique(['name', 'guard_name']);
		});
		Schema::create('model_has_roles', function (Blueprint $table): void {
			$table->foreignId('role_id')->constrained()->cascadeOnDelete();
			$table->string('model_type');
			$table->unsignedBigInteger('model_id');
			$table->index(['model_id', 'model_type']);
			$table->primary(['role_id', 'model_id', 'model_type']);
		});
		Schema::create('model_has_permissions', function (Blueprint $table): void {
			$table->foreignId('permission_id')->constrained()->cascadeOnDelete();
			$table->string('model_type');
			$table->unsignedBigInteger('model_id');
			$table->index(['model_id', 'model_type']);
			$table->primary(['permission_id', 'model_id', 'model_type']);
		});
		Schema::create('role_has_permissions', function (Blueprint $table): void {
			$table->foreignId('permission_id')->constrained()->cascadeOnDelete();
			$table->foreignId('role_id')->constrained()->cascadeOnDelete();
			$table->primary(['permission_id', 'role_id']);
		});
	}

	public function down(): void
	{
		Schema::dropIfExists('role_has_permissions');
		Schema::dropIfExists('model_has_permissions');
		Schema::dropIfExists('model_has_roles');
		Schema::dropIfExists('permissions');
		Schema::dropIfExists('roles');
		Schema::dropIfExists('cluster_needs_resources');
		Schema::dropIfExists('participant_profiles');
		Schema::dropIfExists('participant_taxonomies');
		Schema::dropIfExists('taxonomies');
		Schema::dropIfExists('participant_identities');
	}
};
