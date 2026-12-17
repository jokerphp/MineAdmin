<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/scoring plugin.
 *
 * 房间成员表（方案 §5.2 scoring_room_member）。
 * score 语义＝当前未清算余额：计分累加，结算清算时同步增减，结算后归零。
 */

use Hyperf\Database\Migrations\Migration;
use Hyperf\Database\Schema\Blueprint;
use Hyperf\Database\Schema\Schema;

class CreateScoringRoomMemberTable extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('scoring_room_member', static function (Blueprint $table) {
            $table->comment('计分房间成员表');
            $table->bigIncrements('id')->comment('主键');
            $table->bigInteger('room_id')->comment('房间ID');
            $table->bigInteger('user_id')->comment('用户ID（member_user.id）');
            $table->string('nickname', 30)->default('')->comment('进房时昵称快照');
            $table->string('avatar', 255)->default('')->comment('进房时头像快照');
            $table->decimal('score', 10, 2)->default(0)->comment('当前未清算余额');
            $table->tinyInteger('role')->default(0)->comment('角色:0=普通成员,1=房主');
            $table->tinyInteger('status')->default(0)->comment('状态:0=在房,1=已退出,2=已单独结算');
            $table->timestamp('settled_at')->nullable()->comment('单独结算时间');
            $table->timestamp('joined_at')->nullable()->comment('进房时间（接管顺序以此为准）');
            $table->timestamp('left_at')->nullable()->comment('离开时间');
            $table->datetimes();
            $table->unique(['room_id', 'user_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('scoring_room_member');
    }
}
