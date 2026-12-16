<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The platform brand is now "Munsifi" (approved 2026-12-16; docs/Features/Branding.md).
 *  - Settings that still hold an old brand name (site name, mobile app name, mail from name, WhatsApp
 *    display name) become "Munsifi". Values an admin set to something else are left alone.
 *  - Website pages and FAQs: "Da Barrister" / "Wakeel Diary" (and the Urdu spellings) become "Munsifi" / "منصفی".
 */
return new class extends Migration
{
    private const OldNames = ['Da Barrister', 'DaBarrister', 'Wakeel Diary', 'WakeelDiary'];

    /** @var array<string, string> */
    private const Text = ['Da Barrister' => 'Munsifi', 'Wakeel Diary' => 'Munsifi', 'WakeelDiary' => 'Munsifi', 'دا بیرسٹر' => 'منصفی', 'وکیل ڈائری' => 'منصفی'];

    public function up(): void
    {
        DB::table('settings')->whereIn('key', ['site_name', 'mobile_app_name', 'mail_from_name', 'whatsapp_display_name'])
            ->whereIn('value', self::OldNames)->update(['value' => 'Munsifi', 'updated_at' => now()]);

        foreach (['pages' => ['title', 'title_ur', 'body', 'body_ur', 'meta_description'], 'faqs' => ['question', 'question_ur', 'answer', 'answer_ur']] as $table => $columns) {
            DB::table($table)->orderBy('id')->each(function (object $row) use ($table, $columns): void {
                $changes = [];
                foreach ($columns as $column) {
                    if (is_string($row->{$column} ?? null) && ($new = strtr($row->{$column}, self::Text)) !== $row->{$column}) {
                        $changes[$column] = $new;
                    }
                }
                if ($changes) {
                    DB::table($table)->where('id', $row->id)->update($changes);
                }
            });
        }

        Cache::forget('platform-settings');
    }

    public function down(): void
    {
        // Brand text changes are not reversed automatically.
    }
};
