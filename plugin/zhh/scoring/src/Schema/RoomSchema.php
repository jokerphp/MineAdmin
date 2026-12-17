<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/scoring plugin.
 *
 * 房间 Swagger Schema（方案 §7.1）——仅用于接口文档。
 */

namespace Plugin\Zhh\Scoring\Schema;

use Hyperf\Swagger\Annotation as OA;

#[
    OA\Schema(
        description: '房间资料',
        example: '{"id":1,"room_no":"AB23CD","owner_id":2,"status":1,"member_limit":8,"current_round":3,"current_battle_id":5,"score_version":12}'
    )
]
final class RoomSchema
{
    #[OA\Property(property: 'id', description: '房间ID', type: 'integer', example: 1)]
    public int $id;

    #[OA\Property(property: 'room_no', description: '房号', type: 'string', example: 'AB23CD')]
    public string $room_no;

    #[OA\Property(property: 'owner_id', description: '房主用户ID', type: 'integer', example: 2)]
    public int $owner_id;

    #[OA\Property(property: 'status', description: '状态:0=等待中,1=进行中,2=已结算', type: 'integer', example: 1)]
    public int $status;

    #[OA\Property(property: 'member_limit', description: '人数上限', type: 'integer', example: 8)]
    public int $member_limit;

    #[OA\Property(property: 'current_round', description: '当前轮次', type: 'integer', example: 3)]
    public int $current_round;

    #[OA\Property(property: 'current_battle_id', description: '当前进行中的对局ID', type: 'integer', nullable: true)]
    public ?int $current_battle_id;

    #[OA\Property(property: 'score_version', description: '分数版本号（断线重连校准用）', type: 'integer', example: 12)]
    public int $score_version;
}
