# EduSoho 网络课堂

这是 EduSoho 网络课堂的官方代码仓库。EduSoho 由杭州阔知网络科技有限公司开发，支持在自己的服务器上管理课程、班级、教师和学员，安排学习任务并查看学习记录。

[下载最新版本](https://github.com/edusoho/edusoho/releases/latest) · [安装与升级](docs/installation.md) · [版本更新记录](CHANGELOG) · [反馈问题](https://github.com/edusoho/edusoho/issues)

## 这个版本可以做什么

| 场景 | 使用条件 |
| --- | --- |
| 建课、发布图文课时、管理学员、记录学习进度 | 可使用本地数据库和文件存储。首次安装后可以用这条流程检查站点。 |
| 创建班级、题库、作业和考试 | 仓库包含这些模块的代码。涉及云附件或第三方服务时，需要配置相应服务。 |
| 云视频转码、云直播、云短信 | 需要接入 EduSoho 教育云，并开通对应服务。 |
| 商业插件、定制移动应用和商业技术支持 | 根据购买的产品和授权提供，具体范围可通过[官网](https://www.edusoho.com/)查询。 |

## 部署和开发

建站用户可下载发布包，按[安装与升级指南](docs/installation.md)配置数据库、初始化管理员，并将网站运行目录指向 `web/`。发布包带有 PHP 依赖和已编译的前端资源。

二次开发可从对应版本标签检出源码。[EduSoho 开发指南](https://developer.edusoho.com/)包含开发环境、前端构建、主题和插件扩展文档。

## 反馈和授权

使用问题或功能缺陷可在 [GitHub Issues](https://github.com/edusoho/edusoho/issues) 提交，请注明 EduSoho 版本号、运行环境和实际现象。涉及个人资料、访问凭据或未公开的安全问题，请通过[官方联系渠道](https://www.edusoho.com/)私下联系维护方。

本仓库适用 EduSoho V1.0 授权条款。非商业用途可在遵守协议的前提下免费使用，商业使用需要另行授权，修改和分发受协议约束。详见 [EduSoho V1.0 协议](https://github.com/edusoho/edusoho/wiki/EduSoho开源协议V1.0版本)和[安装时展示的条款](web/install/templates/step-0.html.twig)。随包的第三方组件按各自许可证使用。
