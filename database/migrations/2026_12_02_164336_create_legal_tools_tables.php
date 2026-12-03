<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Legal Tools & Resources (docs/Modules/Legal-Tools.md):
 * - legal_rules: admin-maintained calculator rules (court fees, transfer charges, land standards,
 *   limitation and notice periods) per jurisdiction with effective dates. Never hard-coded.
 * - legal_terms / legal_guides / legal_acts / legal_sections: dictionary, guides and statute library.
 * - legal_revisions: who changed what and when (amendment history) for every item above.
 * - saved_calculations: a member's saved calculator inputs and result (encrypted at rest).
 * - legal_tool_visits: per-user recently and frequently used tools / viewed terms and sections.
 * Every content table carries the publishing workflow: draft, under_review, published, archived.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_rules', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 40);
            $table->string('jurisdiction', 20)->default('federal');
            $table->string('code', 120);
            $table->string('name');
            $table->string('name_ur')->nullable();
            $table->string('category', 60)->nullable();
            $table->string('court_type', 60)->nullable();
            $table->json('config');
            $table->string('legal_provision')->nullable();
            $table->string('schedule_reference')->nullable();
            $table->text('source_reference')->nullable();
            $table->string('source_url', 1000)->nullable();
            $table->text('notes')->nullable();
            $table->text('notes_ur')->nullable();
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->date('review_due_on')->nullable();
            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('sort_order')->default(0);
            $this->workflowColumns($table);
            $table->timestamps();
            $table->index(['kind', 'jurisdiction', 'status']);
            $table->index(['kind', 'code']);
        });

        Schema::create('legal_terms', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 160)->unique();
            $table->string('term');
            $table->string('term_ur')->nullable();
            $table->string('category', 40);
            $table->text('summary');
            $table->text('summary_ur')->nullable();
            $table->text('definition')->nullable();
            $table->text('definition_ur')->nullable();
            $table->string('provision', 500)->nullable();
            $table->text('example')->nullable();
            $table->text('example_ur')->nullable();
            $table->json('related_terms')->nullable();
            $table->json('related_topics')->nullable();
            $table->text('source_reference')->nullable();
            $table->date('review_due_on')->nullable();
            $table->string('status', 20)->default('draft');
            $this->workflowColumns($table);
            $table->timestamps();
            $table->index(['status', 'category', 'term']);
        });

        Schema::create('legal_guides', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 160)->unique();
            $table->string('category', 40);
            $table->string('title');
            $table->string('title_ur')->nullable();
            $table->text('summary');
            $table->text('summary_ur')->nullable();
            $table->json('sections');
            $table->json('faqs')->nullable();
            $table->json('references')->nullable();
            $table->string('jurisdiction', 20)->default('federal');
            $table->string('icon', 40)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->text('source_reference')->nullable();
            $table->date('review_due_on')->nullable();
            $table->string('status', 20)->default('draft');
            $this->workflowColumns($table);
            $table->timestamps();
            $table->index(['status', 'category']);
        });

        Schema::create('legal_acts', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 160)->unique();
            $table->string('title');
            $table->string('title_ur')->nullable();
            $table->string('short_title', 60)->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('jurisdiction', 20)->default('federal');
            $table->string('category', 40);
            $table->text('description')->nullable();
            $table->text('description_ur')->nullable();
            $table->string('source_url', 1000)->nullable();
            $table->text('source_reference')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->date('review_due_on')->nullable();
            $table->string('status', 20)->default('draft');
            $this->workflowColumns($table);
            $table->timestamps();
            $table->index(['status', 'category']);
        });

        Schema::create('legal_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('legal_act_id')->constrained()->cascadeOnDelete();
            $table->string('number', 40);
            $table->unsignedInteger('sort_key')->default(0);
            $table->string('heading');
            $table->string('heading_ur')->nullable();
            $table->text('explanation');
            $table->text('explanation_ur')->nullable();
            $table->json('related_sections')->nullable();
            $table->json('case_law')->nullable();
            $table->string('keywords', 500)->nullable();
            $table->text('source_reference')->nullable();
            $table->date('review_due_on')->nullable();
            $table->string('status', 20)->default('draft');
            $this->workflowColumns($table);
            $table->timestamps();
            $table->unique(['legal_act_id', 'number']);
            $table->index(['status', 'number']);
        });

        Schema::create('legal_revisions', function (Blueprint $table) {
            $table->id();
            $table->morphs('revisable');
            $table->string('action', 30);
            $table->string('status_from', 20)->nullable();
            $table->string('status_to', 20)->nullable();
            $table->json('changes')->nullable();
            $table->string('note', 1000)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('saved_calculations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('tool', 60);
            $table->string('title');
            $table->text('reference')->nullable();
            $table->longText('inputs');
            $table->longText('result');
            $table->string('result_status', 20)->default('ok');
            $table->timestamps();
            $table->index(['organization_id', 'user_id', 'tool']);
            $table->index(['user_id', 'updated_at']);
        });

        Schema::create('legal_tool_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('key', 160);
            $table->unsignedInteger('hits')->default(1);
            $table->timestamp('last_visited_at');
            $table->unique(['user_id', 'kind', 'key']);
            $table->index(['user_id', 'kind', 'last_visited_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_tool_visits');
        Schema::dropIfExists('saved_calculations');
        Schema::dropIfExists('legal_revisions');
        Schema::dropIfExists('legal_sections');
        Schema::dropIfExists('legal_acts');
        Schema::dropIfExists('legal_guides');
        Schema::dropIfExists('legal_terms');
        Schema::dropIfExists('legal_rules');
    }

    /** Who wrote, last changed, reviewed and published an item, and when. */
    private function workflowColumns(Blueprint $table): void
    {
        $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
        $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
        $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
        $table->timestamp('reviewed_at')->nullable();
        $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
        $table->timestamp('published_at')->nullable();
    }
};
