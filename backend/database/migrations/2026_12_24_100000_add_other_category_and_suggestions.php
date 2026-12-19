<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Danh mục "Khác" cho món không thuộc danh mục nào, và tên danh mục người bán đề xuất cho món đó.
 *
 * Adds the root category "Khác" (slug khac) and products.category_suggestion. down() removes the column, and the
 * category only while no product or child category uses it (an administrator has to move those first).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->string('category_suggestion', 80)->nullable()->after('category_id');
        });
        if (! DB::table('categories')->where('slug', 'khac')->exists()) {
            DB::table('categories')->insert(['parent_id' => null, 'name' => 'Khác', 'slug' => 'khac', 'status' => 'ACTIVE',
                'description' => 'Món chưa thuộc danh mục nào: người bán ghi tên danh mục mong muốn, quản trị viên xếp lại.',
                'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn('category_suggestion');
        });
        $id = DB::table('categories')->where('slug', 'khac')->value('id');
        if ($id && ! DB::table('products')->where('category_id', $id)->exists() && ! DB::table('categories')->where('parent_id', $id)->exists()) {
            DB::table('categories')->where('id', $id)->delete();
        }
    }
};
