<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/user-center plugin.
 *
 * 插件卸载脚本（方案 §4.2）：回滚本插件写入的菜单/权限与数据表，
 * 计分业务表由 zhh/scoring 插件自行卸载。
 */

namespace Plugin\Zhh\UserCenter;

use App\Model\Permission\Menu;
use Hyperf\Context\ApplicationContext;
use Hyperf\Database\Schema\Schema;
use Hyperf\Logger\LoggerFactory;
use Throwable;

class UninstallScript
{
    /**
     * 本插件在 menu 表注册的菜单与权限码（与 Database/Seeders/MenuSeeder.php 保持一致）
     */
    private const MENU_NAMES = [
        'userCenter',
        'userCenter:member',
        'userCenter:member:index',
        'userCenter:member:update',
        'userCenter:member:delete',
        'userCenter:app',
        'userCenter:app:index',
        'userCenter:app:create',
        'userCenter:app:update',
        'userCenter:app:delete',
    ];

    /**
     * MineAdmin 文档（插件生命周期）约定的卸载入口，返回 true 才视为卸载成功。
     */
    public function handle(): bool
    {
        try {
            $this->cleanMenuPermissions();
            $this->dropTables();
            echo "zhh/user-center 插件卸载完成\n";
            return true;
        } catch (Throwable $e) {
            ApplicationContext::getContainer()
                ->get(LoggerFactory::class)
                ->get('error')
                ->error('卸载 zhh/user-center 失败：' . $e->getMessage(), ['exception' => $e]);

            return false;
        }
    }

    /**
     * 保留 mine-extension:create 生成的骨架入口，避免与框架实际调用约定（handle / __invoke）不一致导致脚本不被执行。
     */
    public function __invoke(): bool
    {
        return $this->handle();
    }

    /**
     * 清理菜单与权限码（方案 §8.3）：一次查出 id 后交给 Model::destroy 批量删除，
     * 使 Menu 模型的删除事件可以联动清理角色绑定。
     */
    protected function cleanMenuPermissions(): void
    {
        $menuIds = Menu::getModel()->newQuery()
            ->whereIn('name', self::MENU_NAMES)
            ->pluck('id')
            ->toArray();

        if ($menuIds !== []) {
            Menu::destroy($menuIds);
        }
    }

    protected function dropTables(): void
    {
        // 先删子表再删主表，避免残留引用
        Schema::dropIfExists('member_user');
        Schema::dropIfExists('member_app');

        echo "已删除数据表：member_user、member_app\n";
    }
}
