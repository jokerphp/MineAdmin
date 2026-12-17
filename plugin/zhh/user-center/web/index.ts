/**
 * 用户中心插件前端入口（方案 §8.1）
 *
 * 【重要约定】后台菜单与路由的唯一来源 = menu 表（Database/Seeders/MenuSeeder.php）。
 * 本文件不得再声明与 menu 表重复的 views，原因：
 * web/src/store/modules/useRouteStore.ts 的 initRoutes() 会把 plugin.views 逐条经
 * toRecordRawRoute() 后 push 进 MineRootLayoutRoute.children（根层），而侧边栏
 * （useMenuStore.ts 取 routesRaw 中根路由的 children）正是遍历这个数组，
 * 结果同一页面会出现两次：一次在「用户中心」分组下（来自 menu 表），
 * 一次与「用户中心」同级（来自 views）。
 *
 * 页面组件的解析不依赖此处的 views：menuToRoutes() 以 import.meta.glob 扫描 plugins
 * 目录下的 views 文件，并拼出「plugins 前缀 + menu.component + 后缀」，
 * 故 web/views/member/index.vue、web/views/app/index.vue 保持不动即可正常加载。
 *
 * 页面 defineOptions({ name })（keepAlive 缓存用）仍与 menu 表的菜单 name 保持一致。
 */
import type { Plugin } from '#/global'

const pluginConfig: Plugin.PluginConfig = {
  install() {
    console.log('[zhh/user-center] 插件已启动')
  },
  config: {
    enable: true,
    info: {
      name: 'zhh/user-center',
      version: '1.0.0',
      author: 'zhh',
      description: '用户中心（独立应用）',
    },
  },
}

export default pluginConfig
