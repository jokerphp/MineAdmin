<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/scoring plugin.
 *
 * 计分业务插件菜单与权限初始化（方案 §8.3）。
 *
 * 注意 `component` 的写法：web/src/store/modules/useRouteStore.ts 用 import.meta.glob
 * 扫描 plugins 目录下的 views 文件，并拼成 `../../plugins/${component}${meta.componentSuffix ?? '.vue'}`，
 * 因此这里必须写成 `zhh/scoring/views/room/index`（不带 plugins/ 前缀、不带 .vue 后缀）。
 */

use App\Model\Permission\Menu;
use App\Model\Permission\Meta;
use Hyperf\Database\Seeders\Seeder;

class MenuSeeder extends Seeder
{
    public const BASE_DATA = [
        'name' => '',
        'path' => '',
        'component' => '',
        'redirect' => '',
        'created_by' => 0,
        'updated_by' => 0,
        'remark' => '',
    ];

    public function run(): void
    {
        $this->create($this->data());
    }

    public function data(): array
    {
        return [
            [
                'name' => 'scoring',
                'path' => '/scoring',
                'meta' => new Meta([
                    'title' => '打牌记账',
                    'icon' => 'solar:home-smile-bold',
                    'type' => 'M',
                    'hidden' => 0,
                    'breadcrumbEnable' => 1,
                    'copyright' => 1,
                    'cache' => 1,
                    'affix' => 0,
                ]),
                'children' => [
                    [
                        'name' => 'scoring:room',
                        'path' => '/scoring/room',
                        'component' => 'zhh/scoring/views/room/index',
                        'meta' => new Meta([
                            'title' => '房间管理',
                            'icon' => 'solar:home-smile-bold',
                            'type' => 'M',
                            'hidden' => 0,
                            'breadcrumbEnable' => 1,
                            'copyright' => 1,
                            'cache' => 1,
                            'affix' => 0,
                        ]),
                        'children' => [
                            [
                                'name' => 'scoring:room:index',
                                'meta' => new Meta(['title' => '房间列表', 'type' => 'B']),
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    public function create(array $data, int $parent_id = 0): void
    {
        foreach ($data as $v) {
            $_v = $v;
            if (isset($v['children'])) {
                unset($_v['children']);
            }
            $_v['parent_id'] = $parent_id;

            // 幂等：同名菜单已存在则复用，避免重复安装产生重复菜单
            $menu = Menu::query()->where('name', $_v['name'])->first();
            if ($menu === null) {
                $menu = Menu::create(array_merge(self::BASE_DATA, $_v));
            }

            if (isset($v['children']) && count($v['children'])) {
                $this->create($v['children'], (int) $menu->id);
            }
        }
    }
}
