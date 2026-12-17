<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/user-center plugin.
 *
 * 用户中心插件菜单与权限初始化（方案 §8.3）：安装时写入 menu 表，保证「安装即用」。
 *
 * 注意 `component` 的写法：web/src/store/modules/useRouteStore.ts 用 import.meta.glob
 * 扫描 plugins 目录下的 views 文件，并拼成 `../../plugins/${component}${meta.componentSuffix ?? '.vue'}`，
 * 因此这里必须写成 `zhh/user-center/views/xxx/index`（不带 plugins/ 前缀、不带 .vue 后缀）。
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
                'name' => 'userCenter',
                'path' => '/user-center',
                'meta' => new Meta([
                    'title' => '用户中心',
                    'icon' => 'solar:users-group-rounded-bold',
                    'type' => 'M',
                    'hidden' => 0,
                    'breadcrumbEnable' => 1,
                    'copyright' => 1,
                    'cache' => 1,
                    'affix' => 0,
                ]),
                'children' => [
                    [
                        'name' => 'userCenter:member',
                        'path' => '/user-center/member',
                        'component' => 'zhh/user-center/views/member/index',
                        'meta' => new Meta([
                            'title' => '会员管理',
                            'icon' => 'solar:users-group-rounded-bold',
                            'type' => 'M',
                            'hidden' => 0,
                            'breadcrumbEnable' => 1,
                            'copyright' => 1,
                            'cache' => 1,
                            'affix' => 0,
                        ]),
                        'children' => [
                            [
                                'name' => 'userCenter:member:index',
                                'meta' => new Meta(['title' => '会员列表', 'type' => 'B']),
                            ],
                            [
                                'name' => 'userCenter:member:update',
                                'meta' => new Meta(['title' => '更新会员', 'type' => 'B']),
                            ],
                            [
                                'name' => 'userCenter:member:delete',
                                'meta' => new Meta(['title' => '删除会员', 'type' => 'B']),
                            ],
                        ],
                    ],
                    [
                        'name' => 'userCenter:app',
                        'path' => '/user-center/app',
                        'component' => 'zhh/user-center/views/app/index',
                        'meta' => new Meta([
                            'title' => '应用管理',
                            'icon' => 'solar:widget-bold',
                            'type' => 'M',
                            'hidden' => 0,
                            'breadcrumbEnable' => 1,
                            'copyright' => 1,
                            'cache' => 1,
                            'affix' => 0,
                        ]),
                        'children' => [
                            [
                                'name' => 'userCenter:app:index',
                                'meta' => new Meta(['title' => '应用列表', 'type' => 'B']),
                            ],
                            [
                                'name' => 'userCenter:app:create',
                                'meta' => new Meta(['title' => '创建应用', 'type' => 'B']),
                            ],
                            [
                                'name' => 'userCenter:app:update',
                                'meta' => new Meta(['title' => '更新应用', 'type' => 'B']),
                            ],
                            [
                                'name' => 'userCenter:app:delete',
                                'meta' => new Meta(['title' => '删除应用', 'type' => 'B']),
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
            $menu = Menu::getModel()->newQuery()->where('name', $_v['name'])->first();
            if ($menu === null) {
                $menu = Menu::create(array_merge(self::BASE_DATA, $_v));
            }

            if (isset($v['children']) && count($v['children'])) {
                $this->create($v['children'], (int) $menu->id);
            }
        }
    }
}
