<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/user-center plugin.
 *
 * 插件启动配置：把插件 src/ 目录纳入注解扫描（路由、中间件、权限码、Crontab 均依赖注解）。
 * 全局 config/autoload/annotations.php 只扫描 app 与 kernel，插件路径必须由本类返回合并（方案 §4.4）。
 */

namespace Plugin\Zhh\UserCenter;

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
        ];
    }
}
