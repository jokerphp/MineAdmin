<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/scoring plugin.
 *
 * 房间表（方案 §5.2 scoring_room）。
 */

use Hyperf\Database\Migrations\Migration;
use Hyperf\Database\Schema\Blueprint;
use Hyperf\Database\Schema\Schema;

class CreateScoringRoomTable extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('scoring_room', static function (Blueprint $table) {
            $table->comment('计分房间表');
            $table->bigIncrements('id')->comment('房间ID,主键');
            $table->string('room_no', 16)->unique()->comment('房号（6~8位字母数字，对外展示）');
            $table->bigInteger('owner_id')->comment('房主（member_user.id）');
            $table->tinyInteger('status')->default(0)->comment('状态:0=等待中,1=进行中,2=已结算');
            $table->tinyInteger('member_limit')->default(8)->comment('人数上限');
            $table->integer('current_round')->default(0)->comment('当前轮次');
            $table->bigInteger('current_battle_id')->nullable()->comment('当前进行中的对局ID');
            $table->integer('score_version')->default(0)->comment('分数版本号（WebSocket 推送+断线重连校准）');
            $table->timestamp('finished_at')->nullable()->comment('结束时间');
            $table->datetimes();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('scoring_room');
    }
}
