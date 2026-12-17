<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/scoring plugin.
 *
 * 房间系统事件模型（方案 §5.2 scoring_room_event）：过程时间线还原用，只增不改。
 */

namespace Plugin\Zhh\Scoring\Model;

use Carbon\Carbon;
use Hyperf\DbConnection\Model\Model;

/**
 * @property int $id 主键
 * @property int $room_id 房间ID
 * @property string $room_no 房号冗余
 * @property null|int $battle_id 所属对局ID
 * @property int $event_type 类型:1=进入,2=离开,3=房主接管,4=单独结算,5=整局结算
 * @property int $user_id 主体
 * @property string $nickname 主体昵称快照
 * @property null|int $target_user_id 对象
 * @property null|string $target_nickname 对象昵称快照
 * @property string $remark 备注
 * @property Carbon $created_at 事件时间
 */
final class RoomEvent extends Model
{
    protected ?string $table = 'scoring_room_event';

    /**
     * @var string[]
     */
    protected array $fillable = [
        'id',
        'room_id',
        'room_no',
        'battle_id',
        'event_type',
        'user_id',
        'nickname',
        'target_user_id',
        'target_nickname',
        'remark',
        'created_at',
        'updated_at',
    ];

    /**
     * @var array<string, string>
     */
    protected array $casts = [
        'id' => 'integer',
        'room_id' => 'integer',
        'battle_id' => 'integer',
        'event_type' => 'integer',
        'user_id' => 'integer',
        'target_user_id' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
