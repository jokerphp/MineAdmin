<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/user-center plugin.
 *
 * 应用注册表数据仓库（方案 §6.2 校验应用合法性、§6.5.3 预热取启用应用列表）。
 */

namespace Plugin\Zhh\UserCenter\Repository;

use App\Repository\IRepository;
use Hyperf\Collection\Arr;
use Hyperf\Database\Model\Builder;
use Plugin\Zhh\UserCenter\Model\MemberApp;

/**
 * Class MemberAppRepository.
 * @extends IRepository<MemberApp>
 */
final class MemberAppRepository extends IRepository
{
    public function __construct(protected readonly MemberApp $model) {}

    public function handleSearch(Builder $query, array $params): Builder
    {
        return $query
            ->when(Arr::get($params, 'app_id'), static function (Builder $query, $appId) {
                $query->where('app_id', $appId);
            })
            ->when(Arr::get($params, 'app_name'), static function (Builder $query, $appName) {
                $query->where('app_name', 'like', '%' . $appName . '%');
            })
            ->when(Arr::exists($params, 'status'), static function (Builder $query) use ($params) {
                $query->where('status', Arr::get($params, 'status'));
            });
    }

    /**
     * 按应用标识取启用中的应用（登录时校验应用合法性，方案 §6.2）。
     */
    public function findEnabledByAppId(string $appId): ?MemberApp
    {
        // @phpstan-ignore-next-line
        return $this->getQuery()
            ->where('app_id', $appId)
            ->where('status', 1)
            ->first();
    }

    /**
     * 系统默认应用标识（首页用户数接口未传 app_id 时使用，方案 §6.5）。
     */
    public function defaultAppId(): string
    {
        return (string) $this->getQuery()
            ->where('status', 1)
            ->orderBy('id')
            ->value('app_id');
    }

    /**
     * 启用中的应用标识列表（用户数缓存定时预热用，方案 §6.5.3）。
     *
     * @return string[]
     */
    public function enabledAppIds(): array
    {
        return $this->getQuery()
            ->where('status', 1)
            ->pluck('app_id')
            ->toArray();
    }
}
