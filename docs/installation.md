# EduSoho 26.4.7 安装与升级

[查看更新内容](../CHANGELOG) · [查看已发布的安装包](https://github.com/edusoho/edusoho/releases)

安装前请阅读所用版本随附的授权协议。当前源码适用 [EduSoho 授权协议 V1.1](../LICENSE)，商业使用须取得商业授权。第二章第 7 条规定了针对 Anthropic 的特别授权限制（No Claude）。此前已取得的授权按原约定执行。

开始前请确认源码版本。本文适用于 26.4.7。使用主分支源码时，请记录当前提交号。使用发布包时，请核对版本号，避免误用其他版本的安装包或升级补丁。

## 新站安装

本版验证环境为 PHP 7.4.33 和 MySQL 8.0.46。PHP 7.4 已结束官方安全支持，部署到公网时应使用仍提供安全补丁的运行环境。PHP CLI 与 Web 进程应使用一致的 PHP 版本，并启用 PDO MySQL、mbstring、curl、GD、XML 和 ZIP。[PHP 支持状态](https://www.php.net/eol.php)

1. 将 26.4.7 完整源码解压到一个新目录，或检出本仓库的 26.4.7 源码。在 MySQL 中新建一个使用 `utf8mb4` 的空数据库，为站点账号授予该数据库的建表及读写权限。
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
5. 访问首页，用初始管理员登录并进入管理后台，确认后台显示版本号为 `26.4.7`。可新建课程和图文课时、发布课程、添加一位测试学员，再用学员账号完成课时，在学习记录中核对进度。开通教育云的站点可在此后单独配置云服务。

## 更新已有 26.4.6 站点

本节以本仓库的 `v26.4.6` 标签（提交 `7a9b012b796`）为基线。更新后，后台版本号显示 26.4.7，可通过 `cloud_app` 主程序版本、Git 提交号或发布包校验值确认更新。

增量补丁只适用于未经修改的社区版 `v26.4.6`。使用 26.4.5 或更早版本的站点应先按对应版本的升级指南逐版更新。不要将补丁直接应用于其他版本。

升级前进入维护状态，暂停队列和定时任务，备份数据库、代码、`app/config`、`app/data` 和 `web/files`。有定制改动的站点请先在备份副本中合并并验证。

**Git 安装的站点**在当前部署分支执行以下操作。确认工作树干净且当前提交为 `7a9b012b796`。获取主分支后，核对目标版本再快进合并。若版本不符或分支有分歧，请停止升级。

```sh
git fetch origin master
git show FETCH_HEAD:app/config/parameters_version.yml | grep -Fx '  app_version: 26.4.7' &&
  git merge --ff-only FETCH_HEAD
```

**源码包安装的站点**请在 [Releases](https://github.com/edusoho/edusoho/releases) 确认 26.4.7 的补丁已发布后，再下载 `edusoho-26.4.7-update.patch`。将补丁放在站点目录之外，按同版 `SHA256SUMS` 校验后在站点根目录执行。若检查报冲突，请先核对基线和定制代码。

```sh
git apply --check /path/to/edusoho-26.4.7-update.patch &&
  git apply /path/to/edusoho-26.4.7-update.patch
```

更新文件后，用部署账号执行以下命令。迁移只更新已有的 26.4.6 主程序版本记录，不改动学员及课程数据。仅在新建站点时运行 `system:init`。生产缓存会编译内置主题模板，建议给 CLI 进程至少 3 GB 内存，该限制不会改变 PHP-FPM 的内存配置。

```sh
SYMFONY_ENV=prod php bin/phpmig migrate
php -d memory_limit=3G app/console cache:clear --env=prod --no-debug
```

若启用了不自动检测文件变更的 OPcache，重载本机 PHP-FPM，使所有进程加载新代码。使用反向代理或 CDN 时，确认 Cookie、`Range` 请求和 `206 Partial Content` 响应正常透传，且带用户上下文的附件响应不会被公共缓存。

升级后请检查以下项目。

1. 后台显示 26.4.7。若 `cloud_app` 表中已有 `code = 'MAIN'` 的主程序记录，确认其版本也已更新。
2. 后台导航和微网校首页正常加载，课程、班级和课时目录按配置展示清晰度标签。使用 CDN 时同步更新静态文件，清理旧的入口页缓存。
3. 按学员名单导出直播统计，核对有效观看时长和任务完成状态。使用人脸核验的站点还需单独确认插件版本。

检查后台版本和登录，再用原有学员打开课程并核对升级前的学习进度。验证通过后恢复流量、队列和定时任务。需要回退时，在维护状态下恢复同一时间点的代码和数据库备份。
