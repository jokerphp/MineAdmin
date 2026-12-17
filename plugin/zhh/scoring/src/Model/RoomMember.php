<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/scoring plugin.
 *
 * 房间成员模型（方案 §5.2 scoring_room_member）。
 * score 不做 cast：decimal 栏位由驱动返回字符串，结算金额计算统一用 bcmath（bcadd/bcsub），避免浮点误差。
 */

namespace Plugin\Zhh\Scoring\Model;

use Carbon\Carbon;
use Hyperf\DbConnection\Model\Model;

/**
 * @property int $id 主键
 * @property int $room_id 房间ID
 * @property int $user_id 用户ID
 * @property string $nickname 进房时昵称快照
 * @property string $avatar 进房时头像快照
 * @property string $score 当前未清算余额
 * @property int $role 角色:0=普通成员,1=房主
 * @property int $status 状态:0=在房,1=已退出,2=已单独结算
 * @property null|Carbon $settled_at 单独结算时间
 * @property null|Carbon $joined_at 进房时间
 * @property null|Carbon $left_at 离开时间
 */
final class RoomMember extends Model
{
    protected ?string $table = 'scoring_room_member';

    /**
     * @var string[]
     */
    protected array $fillable = [
        'id',
        'room_id',
        'user_id',
        'nickname',
        'avatar',
        'score',
        'role',
        'status',
        'settled_at',
        'joined_at',
        'left_at',
        'created_at',
        'updated_at',
    ];

    /**
     * @var array<string, string>
     */
    protected array $casts = [
        'id' => 'integer',
        'room_id' => 'integer',
        'user_id' => 'integer',
        'role' => 'integer',
        'status' => 'integer',
        'settled_at' => 'datetime',
        'joined_at' => 'datetime',
        'left_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
