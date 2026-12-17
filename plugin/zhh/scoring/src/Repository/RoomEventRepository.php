<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/scoring plugin.
 *
 * 房间系统事件数据仓库（方案 §7.3 过程时间线）。
 */

namespace Plugin\Zhh\Scoring\Repository;

use App\Repository\IRepository;
use Hyperf\Collection\Arr;
use Hyperf\Collection\Collection;
use Hyperf\Database\Model\Builder;
use Plugin\Zhh\Scoring\Model\RoomEvent;
use Plugin\Zhh\Scoring\Repository\Concerns\BatchWrites;

/**
 * Class RoomEventRepository.
 * @extends IRepository<RoomEvent>
 */
final class RoomEventRepository extends IRepository
{
    use BatchWrites;

    public function __construct(protected readonly RoomEvent $model) {}

    public function handleSearch(Builder $query, array $params): Builder
    {
        return $query
            ->when(Arr::get($params, 'room_id'), static function (Builder $query, $roomId) {
                $query->where('room_id', $roomId);
            })
            ->when(Arr::get($params, 'battle_id'), static function (Builder $query, $battleId) {
                $query->where('battle_id', $battleId);
            })
            ->when(Arr::exists($params, 'event_type'), static function (Builder $query) use ($params) {
                $query->where('event_type', Arr::get($params, 'event_type'));
            });
    }

    /**
     * 对局全部系统事件，按时间升序（与流水合并成过程时间线，方案 §7.3）。
     */
    public function listByBattle(int $battleId): Collection
    {
        return $this->getQuery()
            ->where('battle_id', $battleId)
            ->orderBy('created_at')
            ->get();
    }

    /**
     * 房间过程时间线用的事件：本对局事件 + 开局前的房间事件（battle_id 为空，如建房/首次进房）。
     *
     * 开局前写入的事件 battle_id 为 null，若只按 battle_id 过滤会漏掉，
     * 导致「XXX 进入了房间」在房间页看不到。
     */
    public function listForRoom(int $roomId, int $battleId): Collection
    {
        return $this->getQuery()
            ->where('room_id', $roomId)
            ->where(static function (Builder $query) use ($battleId) {
                $query->whereNull('battle_id');
                if ($battleId > 0) {
                    $query->orWhere('battle_id', $battleId);
                }
            })
            ->orderBy('created_at')
            ->get();
    }
}
