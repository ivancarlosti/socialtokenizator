<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Additional locales supported by ivancarlosti/sync:
     * fr-FR, h-CN, hi-IN, ar-SA (stored with underscore suffixes like the
     * existing en_US / es_MX / pt_BR columns).
     */
    private array $newLocales = ['fr_FR', 'h_CN', 'hi_IN', 'ar_SA'];

    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            foreach ($this->newLocales as $suffix) {
                $table->string('name_'.$suffix, 128)->nullable();
            }
        });

        Schema::table('images', function (Blueprint $table) {
            foreach ($this->newLocales as $suffix) {
                $table->string('headline_'.$suffix, 300)->nullable();
            }
            foreach ($this->newLocales as $suffix) {
                $table->mediumText('description_'.$suffix)->nullable();
            }
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            foreach ($this->newLocales as $suffix) {
                DB::statement('ALTER TABLE images ADD FULLTEXT description_'.$suffix.'_fulltext (description_'.$suffix.')');
            }
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            foreach ($this->newLocales as $suffix) {
                DB::statement('ALTER TABLE images DROP INDEX IF EXISTS description_'.$suffix.'_fulltext');
            }
        }

        Schema::table('images', function (Blueprint $table) {
            foreach ($this->newLocales as $suffix) {
                $table->dropColumn('headline_'.$suffix);
            }
            foreach ($this->newLocales as $suffix) {
                $table->dropColumn('description_'.$suffix);
            }
        });

        Schema::table('categories', function (Blueprint $table) {
            foreach ($this->newLocales as $suffix) {
                $table->dropColumn('name_'.$suffix);
            }
        });
    }
};
