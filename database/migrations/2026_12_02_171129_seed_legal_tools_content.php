<?php

use Database\Seeders\LegalToolsSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Loads the starter Legal Tools content on deploy (the pipeline migrates but never seeds). Outside
 * local it arrives UNDER REVIEW / DRAFT and must be approved in Admin → Legal Tools before lawyers
 * see it. Create-if-missing, so it never overwrites admin edits.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new LegalToolsSeeder)->run();
    }

    public function down(): void
    {
        // Content is kept: it may have been edited and published by an admin.
    }
};
