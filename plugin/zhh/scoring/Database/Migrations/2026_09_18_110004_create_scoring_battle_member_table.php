<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/scoring plugin.
 *
 * 对局成员快照表（方案 §5.2 scoring_battle_member）：结算时固化，房间删除不影响战绩。
 * total_score 为分段口径（本段成绩 = 余额 + 本人上次结算以来的清算净流入），多次快照求和即全程总成绩。
 * 不设唯一约束：同一成员可有多行快照（单独结算后重入再结算）。
 */

use Hyperf\Database\Migrations\Migration;
use Hyperf\Database\Schema\Blueprint;
use Hyperf\Database\Schema\Schema;
use Hyperf\DbConnection\Db;

class CreateScoringBattleMemberTable extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 自愈：MySQL 的 DDL 不会回滚，若上次安装在「建表成功、加索引失败」时中断，
        // 会留下已建好但未被 migrations 表记录的半成品表，重跑迁移就会撞 1050（table already exists）。
        // 这里只在该表为空（安装中断、尚无业务资料）时重建；一旦有资料则中止，强制人工处理，避免误删。
        if (Schema::hasTable('scoring_battle_member')) {
            if (Db::table('scoring_battle_member')->count() > 0) {
                throw new RuntimeException('scoring_battle_member 已存在且含资料，请人工确认后再执行本迁移');
            }

            Schema::drop('scoring_battle_member');
            echo "已清理上次中断留下的空表 scoring_battle_member\n";
        }

        Schema::create('scoring_battle_member', static function (Blueprint $table) {
            $table->comment('对局成员快照表');
            $table->bigIncrements('id')->comment('主键');
            $table->bigInteger('battle_id')->comment('对局ID');
            $table->bigInteger('user_id')->comment('用户ID');
            $table->string('nickname', 30)->default('')->comment('结算时昵称快照');
            $table->string('avatar', 255)->default('')->comment('结算时头像快照');
            $table->decimal('total_score', 10, 2)->default(0)->comment('结算快照分数（分段口径）');
            $table->integer('rank')->default(0)->comment('结算时相对排名');
            $table->tinyInteger('result')->default(0)->comment('结果:1=胜,2=负,3=平');
            $table->decimal('tea_fee', 10, 2)->default(0)->comment('茶水费');
            $table->tinyInteger('settle_type')->default(1)->comment('结算类型:1=整局结算,2=单独结算');
            $table->timestamp('settled_at')->nullable()->comment('结算时间');
            $table->datetimes();

            // 索引名必须显式指定：Hyperf 自动命名规则为
            // {连接前缀}{表名}_{栏位1}_{栏位2}..._{type}，本复合索引会产生
            // `scoring_battle_member_battle_id_user_id_settle_type_settled_at_index`（68 字元，
            // 若 DB_PREFIX=zhh_ 则 72 字元），超过 MySQL 的 64 字元上限（错误 1059）。
            $table->index(['battle_id', 'user_id', 'settle_type', 'settled_at'], 'idx_bm_battle_user_settle');
            $table->index(['user_id', 'settled_at'], 'idx_bm_user_settled');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('scoring_battle_member');
    }
}
