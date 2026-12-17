<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/scoring plugin.
 *
 * 插件启动配置：把插件 src/ 目录纳入注解扫描（路由、中间件、权限码、Crontab、WebSocket 均依赖注解）。
 * 全局 config/autoload/annotations.php 只扫描 app 与 kernel，插件路径必须由本类返回合并（方案 §4.4）。
 */

namespace Plugin\Zhh\Scoring;

class ConfigProvider
{
    public function __invoke(): array
    {
        return [
            // 合并到 config/autoload/annotations.php 的 scan.paths
            'annotations' => [
                'scan' => [
                    'paths' => [
                        __DIR__,
                    ],
                ],
            ],
            // 注册插件命令行命令（bin/hyperf.php scoring:publish，方案 §4.5）
            'commands' => [
                Command\PublishCommand::class,
            ],
        ];
    }
}
