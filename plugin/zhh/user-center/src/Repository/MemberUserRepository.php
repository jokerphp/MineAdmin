<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/user-center plugin.
 *
 * 会员用户数据仓库（方案 §6.2 登录查/建会员、§6.4 后台列表筛选、§6.5 用户数统计）。
 */

namespace Plugin\Zhh\UserCenter\Repository;

use App\Repository\IRepository;
use Hyperf\Collection\Arr;
use Hyperf\Database\Model\Builder;
use Plugin\Zhh\UserCenter\Model\MemberUser;

/**
 * Class MemberUserRepository.
 * @extends IRepository<MemberUser>
 */
final class MemberUserRepository extends IRepository
{
    public function __construct(protected readonly MemberUser $model) {}

    public function handleSearch(Builder $query, array $params): Builder
    {
        return $query
            ->when(Arr::get($params, 'app_id'), static function (Builder $query, $appId) {
                $query->where('app_id', $appId);
            })
            ->when(Arr::get($params, 'openid'), static function (Builder $query, $openid) {
                $query->where('openid', $openid);
            })
            ->when(Arr::get($params, 'nickname'), static function (Builder $query, $nickname) {
                $query->where('nickname', 'like', '%' . $nickname . '%');
            })
            ->when(Arr::exists($params, 'status'), static function (Builder $query) use ($params) {
                $query->where('status', Arr::get($params, 'status'));
            })
            ->when(Arr::get($params, 'created_at'), static function (Builder $query, $createdAt) {
                $query->whereBetween('created_at', [
                    $createdAt[0] . ' 00:00:00',
                    $createdAt[1] . ' 23:59:59',
                ]);
            });
    }

    /**
     * 按 (应用, openid) 取会员（同一 openid 不重复建号，方案 §6.2）。
     */
    public function findByOpenid(string $appId, string $openid): ?MemberUser
    {
        // @phpstan-ignore-next-line
        return $this->getQuery()
            ->where('app_id', $appId)
            ->where('openid', $openid)
            ->first();
    }

    /**
     * 批量删除前取涉及到的应用标识（用于逐应用失效用户数缓存，方案 §6.5.2）。
     *
     * @param int[] $ids
     * @return string[]
     */
    public function findAppIdsByIds(array $ids): array
    {
        return $this->getQuery()
            ->whereIn('id', $ids)
            ->distinct()
            ->pluck('app_id')
            ->toArray();
    }

    /**
     * 首页用户数统计：按 app_id 过滤 + 排除停用会员（方案 §6.5.4 统计口径）。
     */
    public function countEnabledByApp(string $appId): int
    {
        return $this->getQuery()
            ->where('app_id', $appId)
            ->where('status', 1)
            ->count();
    }

    /**
     * 定时预热用：一次 GROUP BY 聚合查出各应用人数（方案 §6.5.3，禁止在循环内逐应用 count()）。
     *
     * @param string[] $appIds
     * @return array<string, int|string>
     */
    public function countEnabledGroupByApp(array $appIds): array
    {
        if ($appIds === []) {
            return [];
        }

        return $this->getQuery()
            ->whereIn('app_id', $appIds)
            ->where('status', 1)
            ->groupBy('app_id')
            ->selectRaw('app_id, COUNT(*) AS cnt')
            ->pluck('cnt', 'app_id')
            ->toArray();
    }
}
