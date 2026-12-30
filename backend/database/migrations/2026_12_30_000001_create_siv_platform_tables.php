<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
	public function up(): void
	{
		Schema::create('users', function (Blueprint $table): void {
			$table->id();
			$table->string('name');
			$table->string('email')->unique();
			$table->timestamp('email_verified_at')->nullable();
			$table->string('password');
			$table->string('role')->default('participant');
			$table->rememberToken();
			$table->timestampsTz();
		});

		Schema::create('locations', function (Blueprint $table): void {
			$table->id();
			$table->foreignId('parent_id')->nullable()->constrained('locations')->restrictOnDelete();
			$table->string('level', 20);
			$table->string('code', 40)->unique();
			$table->string('name');
			$table->boolean('is_active')->default(true);
			$table->timestampsTz();
			$table->index(['parent_id', 'level', 'is_active']);
		});

		Schema::create('participants', function (Blueprint $table): void {
			$table->uuid('id')->primary();
			$table->string('siv_id', 32)->nullable()->unique();
			$table->text('full_name');
			$table->text('phone_encrypted');
			$table->char('phone_hash', 64)->unique();
			$table->text('email_encrypted')->nullable();
			$table->foreignId('location_id')->nullable()->constrained('locations')->restrictOnDelete();
			$table->string('status', 30)->default('pending_verification')->index();
			$table->string('verification_status', 30)->default('pending')->index();
			$table->timestampTz('phone_verified_at')->nullable();
			$table->timestampTz('siv_id_issued_at')->nullable();
			$table->timestampsTz();
			$table->index(['location_id', 'created_at']);
		});

		Schema::create('participant_consents', function (Blueprint $table): void {
			$table->id();
			$table->foreignUuid('participant_id')->constrained()->cascadeOnDelete();
			$table->string('consent_type', 80);
			$table->string('version', 40);
			$table->timestampTz('consented_at');
			$table->timestampTz('withdrawn_at')->nullable();
			$table->timestampsTz();
			$table->index(['participant_id', 'consent_type']);
		});

		Schema::create('clusters', function (Blueprint $table): void {
			$table->id();
			$table->string('name');
			$table->string('category', 80);
			$table->foreignId('location_id')->constrained('locations')->restrictOnDelete();
			$table->foreignId('manager_user_id')->nullable()->constrained('users')->nullOnDelete();
			$table->text('description')->nullable();
			$table->string('status', 30)->default('active');
			$table->timestampsTz();
			$table->index(['location_id', 'status']);
		});

		Schema::create('cluster_memberships', function (Blueprint $table): void {
			$table->id();
			$table->foreignUuid('participant_id')->constrained()->cascadeOnDelete();
			$table->foreignId('cluster_id')->constrained()->cascadeOnDelete();
			$table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
			$table->string('status', 30)->default('pending')->index();
			$table->text('review_reason')->nullable();
			$table->timestampTz('requested_at');
			$table->timestampTz('reviewed_at')->nullable();
			$table->timestampsTz();
			$table->unique(['participant_id', 'cluster_id']);
		});

		Schema::create('investors', function (Blueprint $table): void {
			$table->uuid('id')->primary();
			$table->string('investor_type', 60);
			$table->text('organization_name')->nullable();
			$table->text('contact_name');
			$table->text('email_encrypted')->nullable();
			$table->text('phone_encrypted');
			$table->char('phone_hash', 64)->index();
			$table->jsonb('sectors');
			$table->jsonb('preferred_location_ids');
			$table->string('capacity_band', 50)->nullable();
			$table->string('investment_type', 80);
			$table->string('location_preference', 30);
			$table->string('status', 30)->default('new')->index();
			$table->boolean('consent_given');
			$table->timestampTz('consented_at');
			$table->timestampsTz();
			$table->index(['status', 'created_at']);
		});

		Schema::create('housing_eois', function (Blueprint $table): void {
			$table->uuid('id')->primary();
			$table->foreignUuid('participant_id')->nullable()->constrained()->nullOnDelete();
			$table->foreignId('location_id')->constrained('locations')->restrictOnDelete();
			$table->string('housing_category', 40);
			$table->string('household_status', 50);
			$table->string('arrangement', 50);
			$table->unsignedSmallInteger('household_size')->nullable();
			$table->string('status', 30)->default('submitted')->index();
			$table->boolean('consent_given');
			$table->timestampTz('consented_at');
			$table->timestampsTz();
			$table->index(['location_id', 'housing_category', 'created_at']);
		});

		Schema::create('audit_events', function (Blueprint $table): void {
			$table->bigIncrements('id');
			$table->unsignedBigInteger('actor_user_id')->nullable();
			$table->string('event_type', 120)->index();
			$table->string('subject_type', 100)->nullable();
			$table->string('subject_id', 100)->nullable();
			$table->jsonb('metadata')->default('{}');
			$table->string('request_id', 36)->nullable()->index();
			$table->timestampTz('created_at')->useCurrent();
			$table->index(['subject_type', 'subject_id', 'created_at']);
		});

		if (DB::getDriverName() === 'pgsql') {
			DB::statement("CREATE OR REPLACE FUNCTION prevent_audit_event_mutation() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION 'audit_events is append-only'; END; $$");
			DB::statement('CREATE TRIGGER audit_events_append_only BEFORE UPDATE OR DELETE ON audit_events FOR EACH ROW EXECUTE FUNCTION prevent_audit_event_mutation()');
		}
	}

	public function down(): void
	{
		if (DB::getDriverName() === 'pgsql') {
			DB::statement('DROP TRIGGER IF EXISTS audit_events_append_only ON audit_events');
			DB::statement('DROP FUNCTION IF EXISTS prevent_audit_event_mutation()');
		}
		Schema::dropIfExists('audit_events');
		Schema::dropIfExists('housing_eois');
		Schema::dropIfExists('investors');
		Schema::dropIfExists('cluster_memberships');
		Schema::dropIfExists('clusters');
		Schema::dropIfExists('participant_consents');
		Schema::dropIfExists('participants');
		Schema::dropIfExists('locations');
		Schema::dropIfExists('users');
	}
};
