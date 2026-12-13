# 生产构建与动态分包缓存

`npm run build:pc` 依次构建 PC、Vue3。生产入口由 `production.js` 加载现有构建引擎，再为动态 JS、CSS 设置内容哈希文件名：

```text
web/static-dist/chunks/pc/<编译配置名称或索引>/<id>.<contenthash:12>.js
web/static-dist/chunks/vue3/<编译配置名称或索引>/<id>.<contenthash:12>.css
```

两种构建均生成带哈希的动态 JS 和 CSS。Webpack 自动将对应地址写入入口运行时；动态分包内容变化后，CDN 会收到新的请求地址，无需刷新旧分包缓存。入口脚本、公共依赖及入口 CSS 的路径保持不变，继续使用现有版本参数。

## 发布

1. 使用新的发布版本号，并按现有发布流程更新版本配置。客户 CDN 的缓存键必须保留入口资源的版本参数。
2. 执行 `npm run build:pc`，检查并提交更新后的入口、公共依赖、CSS 及新增的 `web/static-dist/chunks/` 文件。
3. 保留原有动态分包，不在构建或发布时清空 `web/static-dist/`，也不将旧分包加入升级包的删除清单。仍打开旧页面的用户可能继续请求旧分包。
4. 按既有流程生成升级包，检查新哈希资源已进入 ZIP 的 `source/web/static-dist/chunks/`，并且引用它们的入口文件也已入包。
5. 在保留 CDN 旧缓存的测试站升级，检查购买协议、实名认证协议及 Vue3 动态页面。Network 中动态 JS、CSS 应请求新的哈希文件名；分别检查 Brotli、gzip 和未压缩响应是否与源站一致。

H5 已启用文件名哈希，本次不调整。固定入口资源的缓存参数被忽略、HTML 被长期缓存等 CDN 配置问题不由动态分包哈希解决。

## 隔离验证

```bash
npm run test:build
```

验证使用本地 PC、Vue3 引擎和 CSS 提取插件，将测试输入、产物以及模拟升级的 Git 仓库写入系统临时目录，不改动正式编译产物。覆盖内容哈希稳定性、JS/CSS 变更后的请求地址、多编译配置隔离、保留旧缓存的运行时加载、Git 收录及编译错误处理。
