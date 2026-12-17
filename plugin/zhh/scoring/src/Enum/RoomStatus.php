<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/scoring plugin.
 *
 * 房间状态（方案 §5.2 scoring_room.status）。
 */

namespace Plugin\Zhh\Scoring\Enum;

final class RoomStatus
{
    /**
     * 等待中（已建房，尚无对局）
     */
    public const WAITING = 0;

    /**
     * 进行中（首次计分后）
     */
    public const PLAYING = 1;

    /**
     * 已结算
     */
    public const SETTLED = 2;
}
