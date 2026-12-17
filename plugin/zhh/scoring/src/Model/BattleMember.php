<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/scoring plugin.
 *
 * 对局成员快照模型（方案 §5.2 scoring_battle_member）。
 * total_score 为分段口径，多次快照求和即该成员全程总成绩。
 */

namespace Plugin\Zhh\Scoring\Model;

use Carbon\Carbon;
use Hyperf\DbConnection\Model\Model;

/**
 * @property int $id 主键
 * @property int $battle_id 对局ID
 * @property int $user_id 用户ID
 * @property string $nickname 结算时昵称快照
 * @property string $avatar 结算时头像快照
 * @property string $total_score 结算快照分数
 * @property int $rank 结算时相对排名
 * @property int $result 结果:1=胜,2=负,3=平
 * @property string $tea_fee 茶水费
 * @property int $settle_type 结算类型:1=整局结算,2=单独结算
 * @property null|Carbon $settled_at 结算时间
 */
final class BattleMember extends Model
{
    protected ?string $table = 'scoring_battle_member';

    /**
     * @var string[]
     */
    protected array $fillable = [
        'id',
        'battle_id',
        'user_id',
        'nickname',
        'avatar',
        'total_score',
        'rank',
        'result',
        'tea_fee',
        'settle_type',
        'settled_at',
        'created_at',
        'updated_at',
    ];

    /**
     * @var array<string, string>
     */
    protected array $casts = [
        'id' => 'integer',
        'battle_id' => 'integer',
        'user_id' => 'integer',
        'rank' => 'integer',
        'result' => 'integer',
        'settle_type' => 'integer',
        'settled_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
