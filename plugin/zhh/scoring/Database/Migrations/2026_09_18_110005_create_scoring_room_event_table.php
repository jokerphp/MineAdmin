<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/scoring plugin.
 *
 * 房间系统事件表（方案 §5.2 scoring_room_event）：非金额类事件（进/离房、房主接管、单独结算、整局结算），
 * 供过程时间线与系统消息还原；金额类事件走 scoring_record。
 */

use Hyperf\Database\Migrations\Migration;
use Hyperf\Database\Schema\Blueprint;
use Hyperf\Database\Schema\Schema;

class CreateScoringRoomEventTable extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('scoring_room_event', static function (Blueprint $table) {
            $table->comment('房间系统事件表');
            $table->bigIncrements('id')->comment('主键');
            $table->bigInteger('room_id')->comment('房间ID');
            $table->string('room_no', 16)->default('')->comment('房号冗余');
            $table->bigInteger('battle_id')->nullable()->comment('所属对局ID（对局开始前为空）');
            $table->tinyInteger('event_type')->comment('类型:1=进入,2=离开,3=房主接管,4=单独结算,5=整局结算');
            $table->bigInteger('user_id')->comment('主体（进/离者、被接管者、被结算者）');
            $table->string('nickname', 30)->default('')->comment('主体昵称快照');
            $table->bigInteger('target_user_id')->nullable()->comment('对象（接管=新房主）');
            $table->string('target_nickname', 30)->nullable()->comment('对象昵称快照');
            $table->string('remark', 255)->default('')->comment('备注');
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
        Schema::dropIfExists('scoring_room_event');
    }
}
