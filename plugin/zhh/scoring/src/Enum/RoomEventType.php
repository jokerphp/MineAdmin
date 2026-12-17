<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/scoring plugin.
 *
 * 房间系统事件类型（方案 §5.2 scoring_room_event.event_type）。
 */

namespace Plugin\Zhh\Scoring\Enum;

final class RoomEventType
{
    /**
     * 进入房间
     */
    public const JOIN = 1;

    /**
     * 离开房间
     */
    public const LEAVE = 2;

    /**
     * 房主接管
     */
    public const OWNER_TRANSFER = 3;

    /**
     * 单独结算
     */
    public const MEMBER_SETTLED = 4;

    /**
     * 整局结算
     */
    public const BATTLE_SETTLED = 5;
}
