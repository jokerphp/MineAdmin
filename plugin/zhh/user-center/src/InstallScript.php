<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/user-center plugin.
 *
 * 插件安装脚本（方案 §4.2）：按官方规范「不使用 ConfigProvider 的 publish」，
 * 数据库迁移与初始化数据统一在安装脚本中执行（Database/Migrations、Database/Seeders 均不会自动执行）。
 */

namespace Plugin\Zhh\UserCenter;

use Hyperf\Contract\ApplicationInterface;
use Hyperf\Context\ApplicationContext;
use Hyperf\Database\Seeders\Seed;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Throwable;

class InstallScript
{
    /**
     * MineAdmin 文档（插件生命周期）约定的安装入口，返回 true 才会生成 install.lock。
     */
    public function handle(): bool
    {
        if (! $this->checkEnvironment()) {
            echo "安装失败：环境不满足要求\n";
            return false;
        }

        if (! $this->runMigrations()) {
            echo "安装失败：数据库迁移未通过\n";
            return false;
        }

        if (! $this->seedData()) {
            echo "安装失败：初始化数据未通过\n";
            return false;
        }

        echo "zhh/user-center 插件安装完成\n";
        return true;
    }

    /**
     * 保留 mine-extension:create 生成的骨架入口，避免与框架实际调用约定（handle / __invoke）不一致导致脚本不被执行。
     */
    public function __invoke(): bool
    {
        return $this->handle();
    }

    protected function checkEnvironment(): bool
    {
        if (version_compare(PHP_VERSION, '8.2.0', '<')) {
            echo '需要 PHP >= 8.2，当前版本：' . PHP_VERSION . "\n";
            return false;
        }

        return true;
    }

    /**
     * 执行插件自带的迁移文件（Database/Migrations/*.php）。
     *
     * 注：这些迁移不会被框架自动执行，必须在此显式触发（官方文档给出的方式为控制台 migrate --path）。
     */
    protected function runMigrations(): bool
    {
        $migrationPath = dirname(__DIR__) . '/Database/Migrations';
        if (! is_dir($migrationPath)) {
            return true;
        }

        /** @var Application $application 容器绑定的是 Hyperf\Framework\Application（继承 Symfony Console Application） */
        $application = ApplicationContext::getContainer()->get(ApplicationInterface::class);
        $application->setAutoExit(false);

        $output = new BufferedOutput();
        $exitCode = $application->run(new ArrayInput([
            'command' => 'migrate',
            '--path' => $migrationPath,
        ]), $output);

        if ($exitCode !== 0) {
            echo $output->fetch();
            return false;
        }

        echo "数据库迁移完成\n";
        return true;
    }

    /**
     * 执行插件自带的 Seeder（Database/Seeders/*.php，菜单与权限初始化，方案 §8.3）。
     * 目录为空时直接跳过，不报错。
     *
     * 【为何不用 `db:seed --path=...`】SeedCommand 会把框架预设 seeder 目录
     * （BASE_PATH/databases/seeders）一并纳入执行，其中：
     *   - menu_seeder_20240926.php 首行就是 Menu::truncate()（清空整张 menu 表）
     *   - user_seeder_20240926.php 会 User::truncate() + Role::truncate()
     * 造成的实际后果是：每次安装插件都会清空菜单（含其他插件已注册的菜单）。
     * 因此改为直接呼叫 Hyperf 的 Seed 服务，只扫描本插件目录，完全不碰 app 自带 seeder。
     */
    protected function seedData(): bool
    {
        $seederPath = dirname(__DIR__) . '/Database/Seeders';
        if (! is_dir($seederPath) || glob($seederPath . '/*.php') === []) {
            return true;
        }

        try {
            ApplicationContext::getContainer()->get(Seed::class)->run([$seederPath]);
        } catch (Throwable $e) {
            echo '初始化数据失败：' . $e->getMessage() . "\n";
            return false;
        }

        echo "初始化数据完成\n";
        return true;
    }
}
