<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/scoring plugin.
 *
 * 结算清算转账方案表（方案 §5.2 scoring_settle_transfer）。
 * 清算方案在结算事务中计算一次并持久化，之后所有展示一律读本表，保证全员看到同一份结果。
 */

use Hyperf\Database\Migrations\Migration;
use Hyperf\Database\Schema\Blueprint;
use Hyperf\Database\Schema\Schema;

class CreateScoringSettleTransferTable extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('scoring_settle_transfer', static function (Blueprint $table) {
            $table->comment('结算清算转账方案表');
            $table->bigIncrements('id')->comment('主键');
            $table->bigInteger('room_id')->comment('房间ID');
            $table->bigInteger('battle_id')->comment('对局ID');
            $table->tinyInteger('settle_type')->default(1)->comment('结算类型:1=整局结算,2=单独结算');
            $table->bigInteger('from_user_id')->comment('付款方（负分者）');
            $table->bigInteger('to_user_id')->comment('收款方（正分者）');
            $table->decimal('amount', 10, 2)->comment('清算金额');
            $table->datetimes();
            $table->index(['battle_id', 'created_at']);
            $table->index(['room_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('scoring_settle_transfer');
    }
}
