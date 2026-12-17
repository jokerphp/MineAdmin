<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/scoring plugin.
 *
 * 对局/战绩主表（方案 §5.2 scoring_battle）。
 */

use Hyperf\Database\Migrations\Migration;
use Hyperf\Database\Schema\Blueprint;
use Hyperf\Database\Schema\Schema;

class CreateScoringBattleTable extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('scoring_battle', static function (Blueprint $table) {
            $table->comment('对局/战绩主表');
            $table->bigIncrements('id')->comment('主键');
            $table->bigInteger('room_id')->comment('来源房间ID');
            $table->string('room_no', 16)->default('')->comment('房号冗余');
            $table->bigInteger('owner_id')->comment('房主（member_user.id）');
            $table->tinyInteger('status')->default(0)->comment('状态:0=进行中,1=已结束,2=异常作废');
            $table->integer('total_rounds')->default(0)->comment('总轮次（整局结算时回填）');
            $table->decimal('tea_fee_total', 10, 2)->default(0)->comment('茶水费合计（整局结算时回填）');
            $table->timestamp('started_at')->nullable()->comment('开始时间（首笔计分时记）');
            $table->timestamp('finished_at')->nullable()->comment('结束时间（整局结算时记）');
            $table->datetimes();
            $table->index(['room_id']);
            $table->index(['owner_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('scoring_battle');
    }
}
