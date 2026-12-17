<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/user-center plugin.
 *
 * 应用（小程序/程序）注册表（方案 §5.1 member_app）：多程序复用的关键，
 * 未来对接不同程序（另一小程序/H5/App）只需新增一条记录，用户表无需改动。
 */

use Hyperf\Database\Migrations\Migration;
use Hyperf\Database\Schema\Blueprint;
use Hyperf\Database\Schema\Schema;

class CreateMemberAppTable extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('member_app', static function (Blueprint $table) {
            $table->comment('应用（小程序/程序）注册表');
            $table->bigIncrements('id')->comment('应用ID,主键');
            $table->string('app_id', 50)->unique()->comment('应用唯一标识，对外暴露');
            $table->string('app_name', 100)->comment('应用名称');
            $table->string('app_type', 20)->comment('应用类型:wechat_mini_program/other');
            $table->string('wechat_appid', 64)->default('')->comment('微信小程序appid');
            $table->string('wechat_secret', 128)->default('')->comment('微信小程序secret（密文或环境变量引用）');
            $table->tinyInteger('status')->default(1)->comment('状态:1=启用,2=停用');
            $table->string('remark', 255)->default('')->comment('备注');
            $table->datetimes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('member_app');
    }
}
