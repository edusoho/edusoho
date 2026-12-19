# EduSoho 26.4.6 安装与升级

[下载 v26.4.6](https://github.com/edusoho/edusoho/releases/tag/v26.4.6) · [查看更新内容](../CHANGELOG)

Release 中的 `edusoho-26.4.6.tar.gz` 用于新站安装，`edusoho-26.4.6-update.patch` 用于从 `v26.4.5` 源码升级。在同一目录下载两个文件和 `SHA256SUMS`，可执行 `shasum -a 256 -c SHA256SUMS` 核对文件。

## 新站安装

本版验证环境为 PHP 7.4.33 和 MySQL 8.0.46。PHP 7.4 已结束官方安全支持，部署到公网时应使用仍提供安全补丁的运行环境。PHP CLI 与 Web 进程应使用一致的 PHP 版本，并启用 PDO MySQL、mbstring、curl、GD、XML 和 ZIP。[PHP 支持状态](https://www.php.net/eol.php)

1. 将发布包解压到一个新目录，或检出本仓库的 `v26.4.6` 标签。在 MySQL 中新建一个使用 `utf8mb4` 的空数据库，为站点账号授予该数据库的建表及读写权限。
2. 在项目根目录准备配置。填写 `app/config/parameters.yml` 中的数据库连接参数，并把 `secret` 设置为此站点独有的随机值，可用 `openssl rand -hex 32` 生成。将配置文件仅对部署账号和 PHP 运行账号开放读取权限。

   ```sh
   cp app/config/parameters.yml.dist app/config/parameters.yml
   mkdir -p app/cache app/logs app/data web/files
   ```

3. 用有权创建静态资源链接且与 PHP Web 进程共享文件权限的部署账号执行以下命令。请在私有终端运行初始化，输出中包含初始管理员账号和随机密码。登录后修改密码。

   ```sh
   SYMFONY_ENV=prod php bin/phpmig migrate
   php app/console system:init --env=prod
   php -d memory_limit=3G app/console cache:clear --env=prod --no-debug
   ```

4. 将 Web 服务器的站点根目录设置为项目的 `web/`，动态请求转到 `app.php`。使用 [Nginx 站点配置示例](nginx-site.conf) 时，将域名、两个目录路径和 PHP-FPM 地址改为本站值，运行 `nginx -t` 后重载 Nginx。示例使用 HTTP，可在前置代理或 Nginx 配置本站 HTTPS。PHP 进程需要读写缓存、日志、上传目录及业务所需的数据目录。只在完成初始化后开放站点。
5. 访问首页，用初始管理员登录并进入管理后台，确认后台显示版本号为 `26.4.6`。可新建课程和图文课时、发布课程、添加一位测试学员，再用学员账号完成课时，在学习记录中核对进度。开通教育云的站点可在此后单独配置云服务。

## 更新已有 26.4.5 站点

本节以本仓库的 `v26.4.5` 标签（提交 `b43bc7cf2ab`）为基线。更新后，后台版本号显示 26.4.6，可通过 `cloud_app` 主程序版本、Git 提交号或发布包校验值确认更新。

仍运行 `v25.4.2` 的站点不能直接应用 `edusoho-26.4.6-update.patch`。请先按 `v26.4.5` 发布包升级到 `v26.4.5`，再应用本次补丁；也可以直接下载 `v26.4.6` 完整包并重新合并定制代码。

升级前进入维护状态，暂停队列和定时任务，备份数据库、代码、`app/config`、`app/data` 和 `web/files`。有定制改动的站点请先在备份副本中合并并验证。

如使用自定义 `media_parser.item`，升级前请确认解析器类实现 `MediaPageParser` 接口，并在配置中为每个解析器声明精确的 HTTPS 域名白名单。旧式解析器配置会在导入时被拒绝。

**Git 安装的站点**在当前部署分支执行。先确认工作树干净且当前提交是上述基线。快进合并会在有分歧时停止。

```sh
git fetch origin tag v26.4.6
git merge --ff-only v26.4.6
```

**源码包安装的站点**可下载本次 Release 的 `edusoho-26.4.6-update.patch`。将补丁放在站点目录之外，在站点根目录使用 Git 的补丁工具。两条命令都可用于没有 `.git` 的目录。若检查报冲突，请先核对基线和定制代码。

```sh
git apply --check /path/to/edusoho-26.4.6-update.patch
git apply /path/to/edusoho-26.4.6-update.patch
```

更新文件后，用部署账号执行以下命令。迁移会将主程序记录更新为 26.4.6，保留学员及课程数据。仅在新建站点时运行 `system:init`。生产缓存会编译内置主题模板，建议给 CLI 进程至少 3 GB 内存，该限制不会改变 PHP-FPM 的内存配置。

```sh
SYMFONY_ENV=prod php bin/phpmig migrate
php -d memory_limit=3G app/console cache:clear --env=prod --no-debug
```

若启用了不自动检测文件变更的 OPcache，重载本机 PHP-FPM，使所有进程加载新代码。使用反向代理或 CDN 时，确认 Cookie、`Range` 请求和 `206 Partial Content` 响应正常透传，且带用户上下文的附件响应不会被公共缓存。

升级后请检查以下内容：

1. 管理后台版本号和 `cloud_app` 表中 `code = 'MAIN'` 的记录均为 `26.4.6`。
2. 课程、班级讨论及题库附件的预览和下载正常，未登录或越权访问被拒绝。
3. 题库导入中的远程图片、公式图片和自定义媒体解析器工作正常。
4. 学员、教师和不同管理员角色访问成员名单、考试报告及作业报告时，权限符合预期，公开课程仅展示脱敏后的最新学员卡片。
5. 教师批阅、评语修改和填空题纠错在成功与失败场景下均表现正常，失败时保留已输入内容并支持重试。
6. 旧版移动端播放直播回放时，具备学习权限的账号可正常播放，失去权限的账号被拒绝。

检查后台版本和登录，再用原有学员打开课程并核对升级前的学习进度。验证通过后恢复流量、队列和定时任务。需要回退时，在维护状态下恢复同一时间点的代码和数据库备份。
