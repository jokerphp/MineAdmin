<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/scoring plugin.
 *
 * 插件发布/更新辅助命令（方案 §4.5 已安装插件的更新操作）。
 *
 * 背景：MineAdmin 插件系统（mineadmin/app-store）只有 install / uninstall 两个生命周期，
 * 没有 update 流程——官方文档 doc.mineadmin.com/v3/plugin/api.html#update 所述的
 * Plugin::update() 为未实现的蓝图（vendor 源码中无该方法，同页 HTTP API / HookManager
 * 亦未落地），且 uninstall 会 drop 插件数据表、install 对已安装插件直接拒绝。
 * 因此已安装插件更新代码后，需手工处理两类「数据态」残留，本命令将其固化为幂等操作：
 *
 *  1. 清理废弃菜单/权限码节点：代码中已删除的菜单（如 scoring:room:delete）此前已写入
 *     服务器 menu 表，MenuSeeder 幂等只复用不删除 → 经 Model::destroy 删除，触发
 *     Menu::deleting 事件 roles()->detach() 联动清理 role_belongs_menu；
 *     节点不存在时自动跳过，可反复执行。
 *
 *  2. 同步前端发布副本：等价于 install 时的前端文件发布
 *     （vendor/mineadmin/app-store/src/Plugin.php：plugin/{name}/web/** →
 *     web/src/plugins/{name}/**，前端构建扫描的是副本目录）。
 *
 * 执行后的手工步骤（常驻内存与前端构建，命令无法代劳）：
 *  rm -rf runtime/container 并重启 Hyperf 进程；cd web && pnpm build。
 */

namespace Plugin\Zhh\Scoring\Command;

use App\Model\Permission\Menu;
use Hyperf\Command\Command as HyperfCommand;
use Symfony\Component\Finder\Finder;

final class PublishCommand extends HyperfCommand
{
    /**
     * 已废弃的菜单/权限码清单：代码中已删除、但已安装环境 menu 表可能仍残留的节点。
     * 维护约定：删除菜单代码（MenuSeeder 节点）时，同步把 name 加入此处。
     */
    private const DEPRECATED_MENU_NAMES = ['scoring:room:delete'];

    protected ?string $name = 'scoring:publish';

    public function configure(): void
    {
        parent::configure();
        $this->setDescription('zhh/scoring 已安装插件更新辅助：清理废弃菜单节点 + 同步前端发布副本（幂等，可反复执行）');
    }

    public function handle(): void
    {
        // 未安装环境（纯开发机，无 install.lock）不碰 menu 表，仅同步前端副本
        if (file_exists($this->installLockPath())) {
            $this->cleanDeprecatedMenus();
        } else {
            $this->output->writeln('  <comment>检测到插件未安装（无 install.lock），跳过菜单清理</comment>');
        }

        $this->publishFrontend();

        $this->output->success('发布完成，请执行后续手工步骤：');
        $this->output->writeln([
            '  1. rm -rf runtime/container 并重启 Hyperf 进程（常驻内存需重启加载新代码）',
            '  2. 前端构建：cd web && pnpm build',
        ]);
    }

    /**
     * 清理废弃菜单节点：一次查询 + 一次 destroy（方案 §1.3 禁止循环内操作数据库）。
     */
    private function cleanDeprecatedMenus(): void
    {
        $menuIds = Menu::query()
            ->whereIn('name', self::DEPRECATED_MENU_NAMES)
            ->pluck('id')
            ->toArray();
        if ($menuIds === []) {
            $this->output->writeln('  <info>菜单清理：无废弃节点，跳过</info>');
            return;
        }

        // Model::destroy 触发 Menu::deleting（app/Model/Permission/Menu.php deleting 钩子）
        // → roles()->detach() 联动清理 role_belongs_menu，与后台 UI 删除菜单行为一致
        Menu::destroy($menuIds);
        $this->output->success(sprintf(
            '菜单清理：已移除 %d 个废弃节点（%s）',
            count($menuIds),
            implode(', ', self::DEPRECATED_MENU_NAMES)
        ));
    }

    /**
     * 同步前端发布副本：plugin/zhh/scoring/web/** → web/src/plugins/zhh/scoring/**。
     * 文件复制不属于数据库操作，不在「禁止循环内操作数据库」限制范围（方案 §1.3）。
     */
    private function publishFrontend(): void
    {
        $pluginWebPath = $this->pluginWebPath();
        if (! is_dir($pluginWebPath)) {
            $this->output->writeln('  <info>前端同步：插件无 web 目录，跳过</info>');
            return;
        }

        $targetPath = $this->frontTargetPath();
        if (! is_dir($targetPath) && ! mkdir($targetPath, 0755, true) && ! is_dir($targetPath)) {
            throw new \RuntimeException(sprintf('无法创建前端插件目录：%s', $targetPath));
        }

        $count = 0;
        foreach (Finder::create()->files()->in($pluginWebPath) as $file) {
            $target = $targetPath . DIRECTORY_SEPARATOR . $file->getRelativePathname();
            $dir = dirname($target);
            if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
                throw new \RuntimeException(sprintf('无法创建目录：%s', $dir));
            }
            copy($file->getPathname(), $target);
            ++$count;
        }

        $this->output->success(sprintf(
            '前端同步：%d 个文件 → web/src/plugins/zhh/scoring',
            $count
        ));
    }

    private function installLockPath(): string
    {
        return BASE_PATH . '/plugin/zhh/scoring/install.lock';
    }

    private function pluginWebPath(): string
    {
        return BASE_PATH . '/plugin/zhh/scoring/web';
    }

    private function frontTargetPath(): string
    {
        return BASE_PATH . '/web/src/plugins/zhh/scoring';
    }
}
