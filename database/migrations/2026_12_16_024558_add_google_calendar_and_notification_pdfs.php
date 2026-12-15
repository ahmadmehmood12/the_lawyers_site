<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Google Calendar + Meet for appointments and PDF attachments on notifications
 * (docs/Features/Notifications-Guide.md, docs/Features/Google-Calendar.md).
 *  - users: a lawyer's own Google Calendar connection (refresh token encrypted by the model cast).
 *  - appointments: the Google Calendar event made for a confirmed appointment and whose calendar holds it.
 *  - whatsapp_templates.header_type: "document" when the Meta template was approved with a PDF header.
 *  - Two new WhatsApp templates (pending): the client hearing reminder and the lawyer's daily cause list.
 */
return new class extends Migration
{
    /** @var list<array{0: string, 1: string, 2: string, 3: string, 4: int}> */
    private const TEMPLATES = [
        ['hearing_reminder_client', 'hearing_reminder_client_v1', 'en', 'Dear {{1}}, reminder: your case "{{2}}" is fixed for hearing on {{3}} at {{4}} in {{5}}. Please confirm by replying to this message and be on time: reach the court 30 minutes early with your CNIC. Your case file is attached.', 5],
        ['hearing_reminder_client', 'hearing_reminder_client_ur_v1', 'ur', 'محترم {{1}}، یاد دہانی: آپ کا مقدمہ "{{2}}" مورخہ {{3}} وقت {{4}} کو {{5}} میں سماعت کے لیے مقرر ہے۔ براہ کرم اس پیغام کا جواب دے کر تصدیق کریں اور وقت پر پہنچیں: اپنے شناختی کارڈ کے ساتھ 30 منٹ پہلے عدالت پہنچیں۔ آپ کی کیس فائل منسلک ہے۔', 5],
        ['daily_cause_list', 'daily_cause_list_v1', 'en', 'Good morning {{1}}, your cause list for {{2}}: {{3}}. The diary page with courts, times, judges and stages is attached.', 3],
        ['daily_cause_list', 'daily_cause_list_ur_v1', 'ur', 'صبح بخیر {{1}}، {{2}} کی آپ کی کاز لسٹ: {{3}}۔ عدالتوں، اوقات، ججز اور مراحل کے ساتھ ڈائری کا صفحہ منسلک ہے۔', 3],
    ];

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('google_calendar_email')->nullable()->after('fcm_token_updated_at');
            $table->text('google_calendar_token')->nullable()->after('google_calendar_email');
            $table->timestamp('google_calendar_connected_at')->nullable()->after('google_calendar_token');
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->string('google_event_id')->nullable()->after('meeting_link');
            $table->foreignId('google_calendar_user_id')->nullable()->after('google_event_id')->constrained('users')->nullOnDelete();
        });

        Schema::table('whatsapp_templates', function (Blueprint $table) {
            $table->string('header_type', 20)->default('none')->after('variable_count');
        });

        foreach (self::TEMPLATES as [$key, $name, $language, $body, $variables]) {
            DB::table('whatsapp_templates')->insertOrIgnore([
                'key' => $key, 'name' => $name, 'language' => $language, 'category' => 'utility', 'body_preview' => $body,
                'variable_count' => $variables, 'header_type' => 'document', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('whatsapp_templates')->whereIn('key', ['hearing_reminder_client', 'daily_cause_list'])->delete();

        Schema::table('whatsapp_templates', fn (Blueprint $table) => $table->dropColumn('header_type'));
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('google_calendar_user_id');
            $table->dropColumn('google_event_id');
        });
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['google_calendar_email', 'google_calendar_token', 'google_calendar_connected_at']));
    }
};
