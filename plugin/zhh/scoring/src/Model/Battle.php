<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/scoring plugin.
 *
 * 对局/战绩主表模型（方案 §5.2 scoring_battle）。
 */

namespace Plugin\Zhh\Scoring\Model;

use Carbon\Carbon;
use Hyperf\DbConnection\Model\Model;

/**
 * @property int $id 主键
 * @property int $room_id 来源房间ID
 * @property string $room_no 房号冗余
 * @property int $owner_id 房主
 * @property int $status 状态:0=进行中,1=已结束,2=异常作废
 * @property int $total_rounds 总轮次
 * @property string $tea_fee_total 茶水费合计
 * @property null|Carbon $started_at 开始时间
 * @property null|Carbon $finished_at 结束时间
 */
final class Battle extends Model
{
    protected ?string $table = 'scoring_battle';

    /**
     * @var string[]
     */
    protected array $fillable = [
        'id',
        'room_id',
        'room_no',
        'owner_id',
        'status',
        'total_rounds',
        'tea_fee_total',
        'started_at',
        'finished_at',
        'created_at',
        'updated_at',
    ];

    /**
     * @var array<string, string>
     */
    protected array $casts = [
        'id' => 'integer',
        'room_id' => 'integer',
        'owner_id' => 'integer',
        'status' => 'integer',
        'total_rounds' => 'integer',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
