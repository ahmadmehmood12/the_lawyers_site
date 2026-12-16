<?php

use App\Support\Notifications\NotificationTemplateRegistry;
use App\Support\Notifications\TemplateText;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Notification templates redesign (docs/Features/Notification-Templates.md):
 *  - email_templates: name, description, preheader, rich body (template builder), layout options, publishing
 *    status (draft | published) and who changed it. Saved rows stay published and keep working.
 *  - whatsapp_templates: description, active switch, variable_map (which named placeholder each Meta {{n}} is)
 *    and who changed it. Bodies move from {{1}} … to named placeholders; the map keeps Meta's numbering.
 *  - app_notification_templates: admin wording for in-app (bell) and mobile push notifications.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_templates', function (Blueprint $table) {
            $table->string('name', 120)->nullable()->after('language');
            $table->string('description', 255)->nullable()->after('name');
            $table->string('preheader', 160)->nullable()->after('subject');
            $table->longText('body')->nullable()->after('outro')->comment('Rich HTML from the template builder; replaces intro/outro when set');
            $table->json('options')->nullable()->after('body')->comment('Layout: logo, header, footer, details table, button');
            $table->string('status', 20)->default('published')->after('is_active')->comment('draft|published');
            $table->foreignId('updated_by')->nullable()->after('status')->constrained('users')->nullOnDelete();
        });

        Schema::table('whatsapp_templates', function (Blueprint $table) {
            $table->string('description', 255)->nullable()->after('name');
            $table->json('variable_map')->nullable()->after('variable_count')->comment('Named placeholder for each Meta {{n}}, in order');
            $table->boolean('is_active')->default(true)->after('status');
            $table->foreignId('updated_by')->nullable()->after('is_active')->constrained('users')->nullOnDelete();
        });

        Schema::create('app_notification_templates', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 10)->comment('in_app|push');
            $table->string('key', 60)->comment('Notification event, e.g. hearing_reminder');
            $table->string('language', 5)->default('en');
            $table->string('name', 120)->nullable();
            $table->string('description', 255)->nullable();
            $table->string('title', 160);
            $table->text('body');
            $table->string('status', 20)->default('draft')->comment('draft|published');
            $table->boolean('is_active')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['channel', 'key', 'language']);
        });

        // Saved email wording: :name style → {{recipient.name}} style (old names still work if any remain).
        DB::table('email_templates')->orderBy('id')->each(function (object $row): void {
            $map = NotificationTemplateRegistry::legacyEmailMap($row->key);
            DB::table('email_templates')->where('id', $row->id)->update(collect(['subject', 'heading', 'intro', 'outro'])
                ->mapWithKeys(fn ($c) => [$c => $row->{$c} === null ? null : strtr($row->{$c}, $map)])->all());
        });

        // WhatsApp bodies: {{1}} … → named placeholders, remembering which name each number was.
        DB::table('whatsapp_templates')->orderBy('id')->each(function (object $row): void {
            $order = NotificationTemplateRegistry::find($row->key)['whatsapp_order'] ?? null;
            if (! $order || TemplateText::hasNamed($row->body_preview)) {
                return;
            }
            $map = array_slice($order, 0, max((int) $row->variable_count, 0));
            DB::table('whatsapp_templates')->where('id', $row->id)->update([
                'body_preview' => TemplateText::fromNumbered($row->body_preview, $order),
                'variable_map' => json_encode($map),
            ]);
        });
    }

    public function down(): void
    {
        // Named WhatsApp bodies go back to the numbered form Meta approved.
        DB::table('whatsapp_templates')->whereNotNull('variable_map')->orderBy('id')->each(function (object $row): void {
            DB::table('whatsapp_templates')->where('id', $row->id)->update(['body_preview' => TemplateText::numbered($row->body_preview, json_decode($row->variable_map, true) ?: [])]);
        });

        Schema::dropIfExists('app_notification_templates');

        Schema::table('whatsapp_templates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('updated_by');
            $table->dropColumn(['description', 'variable_map', 'is_active']);
        });

        Schema::table('email_templates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('updated_by');
            $table->dropColumn(['name', 'description', 'preheader', 'body', 'options', 'status']);
        });
    }
};
