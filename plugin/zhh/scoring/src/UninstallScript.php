<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/scoring plugin.
 *
 * 插件卸载脚本（方案 §4.2）：仅回滚本插件创建的 7 张计分表；用户中心表由 zhh/user-center 自行卸载。
 */

namespace Plugin\Zhh\Scoring;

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
        'scoring',
        'scoring:room',
        'scoring:room:index',
    ];

    /**
     * MineAdmin 文档（插件生命周期）约定的卸载入口，返回 true 才视为卸载成功。
     *
     * 卸载顺序：先子表后主表，避免残留引用；此处刻意逐条书写而不写循环
     * （方案 §1.3 硬性规范：数据库操作不得出现在循环体内）。
     */
    public function handle(): bool
    {
        try {
            $this->cleanMenuPermissions();
            Schema::dropIfExists('scoring_settle_transfer');
            Schema::dropIfExists('scoring_battle_member');
            Schema::dropIfExists('scoring_room_event');
            Schema::dropIfExists('scoring_record');
            Schema::dropIfExists('scoring_battle');
            Schema::dropIfExists('scoring_room_member');
            Schema::dropIfExists('scoring_room');

            echo "zhh/scoring 插件卸载完成\n";
            return true;
        } catch (Throwable $e) {
            ApplicationContext::getContainer()
                ->get(LoggerFactory::class)
                ->get('error')
                ->error('卸载 zhh/scoring 失败：' . $e->getMessage(), ['exception' => $e]);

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
}
