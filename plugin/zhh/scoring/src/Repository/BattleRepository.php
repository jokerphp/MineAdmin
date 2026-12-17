<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/scoring plugin.
 *
 * 对局/战绩主表数据仓库（方案 §7.3）。
 */

namespace Plugin\Zhh\Scoring\Repository;

use App\Repository\IRepository;
use Hyperf\Collection\Arr;
use Hyperf\Collection\Collection;
use Hyperf\Database\Model\Builder;
use Plugin\Zhh\Scoring\Model\Battle;
use Plugin\Zhh\Scoring\Repository\Concerns\BatchWrites;

/**
 * Class BattleRepository.
 * @extends IRepository<Battle>
 */
final class BattleRepository extends IRepository
{
    use BatchWrites;

    public function __construct(protected readonly Battle $model) {}

    public function handleSearch(Builder $query, array $params): Builder
    {
        return $query
            ->when(Arr::get($params, 'room_id'), static function (Builder $query, $roomId) {
                $query->where('room_id', $roomId);
            })
            ->when(Arr::get($params, 'room_no'), static function (Builder $query, $roomNo) {
                $query->where('room_no', $roomNo);
            })
            ->when(Arr::get($params, 'owner_id'), static function (Builder $query, $ownerId) {
                $query->where('owner_id', $ownerId);
            })
            ->when(Arr::exists($params, 'status'), static function (Builder $query) use ($params) {
                $query->where('status', Arr::get($params, 'status'));
            });
    }

    public function lockForUpdate(int $id): ?Battle
    {
        // @phpstan-ignore-next-line
        return $this->getQuery()->whereKey($id)->lockForUpdate()->first();
    }

    /**
     * 房间全部对局（后台房间详情聚合展示，方案 §7.4）。
     *
     * @return Collection
     */
    public function listByRoom(int $roomId): Collection
    {
        return $this->getQuery()
            ->where('room_id', $roomId)
            ->orderBy('id')
            ->get();
    }

    /**
     * 各房间的对局数（后台房间列表行内展示，一次 GROUP BY，方案 §7.4）。
     *
     * @param int[] $roomIds
     * @return array<int, int>
     */
    public function countByRoomIds(array $roomIds): array
    {
        if ($roomIds === []) {
            return [];
        }

        return $this->getQuery()
            ->whereIn('room_id', $roomIds)
            ->groupBy('room_id')
            ->selectRaw('room_id, COUNT(*) AS cnt')
            ->pluck('cnt', 'room_id')
            ->toArray();
    }

    /**
     * 按 ID 批量取对局并以 id 为键返回（我的战绩列表一次补齐，避免循环内查库）。
     *
     * @param int[] $ids
     * @return array<int, array<string, mixed>>
     */
    public function mapByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $map = [];
        $rows = $this->getQuery()
            ->whereIn('id', $ids)
            ->get(['id', 'room_id', 'room_no', 'owner_id', 'status', 'total_rounds', 'tea_fee_total', 'started_at', 'finished_at']);

        foreach ($rows as $row) {
            $map[(int) $row->id] = $row->toArray();
        }

        return $map;
    }
}
